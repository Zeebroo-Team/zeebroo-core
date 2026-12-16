'use strict';

/*
 * Selling in installments at the POS (POS Lite). Needs js/installments.js and
 * js/installment-collect.js first. Same flow as the main desktop app
 * (electron_app/renderer/js/installment-sale.js), online only:
 *
 *  InstallmentSale.choose(product)  Full payment or installments? Resolves 'full', 'installment' or null.
 *  InstallmentSale.open(product)    The sale window: plan cards, schedule with due dates,
 *                                   customer, customer details form (with uploads), down
 *                                   payment (cash / card), notes. Complete sale saves the plan
 *                                   and its bill (POST /installments) and prints the agreement.
 *
 * No discounts on installment sales; the product is sold on its own bill.
 */
(function () {
  const I = window.Installments;
  if (!I) return;
  const { esc, r2, numOrNull, errMsg, uuid, money, unit, planLabel, fmtDate } = I;

  let S = null; // the open sale

  // ── Full payment or installments ─────────────────────────────────────────
  function choose(product) {
    return new Promise((resolve) => {
      let done = false;
      const finish = (v) => { if (done) return; done = true; window.removeEventListener('keydown', onKey, true); win.close(); resolve(v); };
      const win = I.overlay({ icon: 'fa-calendar-days', title: esc(product.name), size: 'narrow', onDismiss: () => finish(null) });
      const plans = I.plansOf(product);
      const freq = product.installment_settings?.frequency;
      const from = plans.length ? planLabel(plans[0], freq) : '';
      const to = plans.length > 1 ? planLabel(plans[plans.length - 1], freq) : '';
      win.render({
        title: esc(product.name),
        sub: esc(t('How does the customer pay?')),
        body: `
          <div class="ins-choice">
            <button type="button" data-v="full"><i class="fa-solid fa-cart-plus"></i><b>${esc(t('Full payment'))}</b><small>${esc(t('Add to the cart and pay now'))}</small><kbd>1</kbd></button>
            <button type="button" data-v="installment"><i class="fa-solid fa-calendar-days"></i><b>${esc(t('Pay in installments'))}</b><small>${esc(to ? t('{from} to {to}', { from, to }) : from)}</small><kbd>2</kbd></button>
          </div>`,
      });
      win.qa('[data-v]').forEach((b) => b.addEventListener('click', () => finish(b.dataset.v)));
      function onKey(e) {
        if (document.querySelectorAll('.ins-overlay')[document.querySelectorAll('.ins-overlay').length - 1] !== win.el) return;
        if (e.key === '1') { e.preventDefault(); e.stopImmediatePropagation(); finish('full'); }
        if (e.key === '2') { e.preventDefault(); e.stopImmediatePropagation(); finish('installment'); }
      }
      window.addEventListener('keydown', onKey, true);
      setTimeout(() => win.q('[data-v="installment"]')?.focus(), 30);
    });
  }

  // ── Sale window ───────────────────────────────────────────────────────────
  async function open(product) {
    if (S) return;
    await I.loadSettings();
    const plans = I.plansOf(product);
    if (!plans.length) { I.toast(t('This product has no installment plans.'), 'error'); return; }
    const settings = I.readSettings(product.installment_settings);
    S = {
      product,
      settings: product.installment_settings || {},
      freq: settings.frequency,
      plans,
      n: plans.includes(12) ? 12 : plans[0],
      price: I.priceOf(product),
      customer: null,
      method: 'cash',
      tendered: '',
      notes: '',
      print: true,
      layout: undefined, // undefined = loading, [] = none, [...] = sections
      layoutError: '',
      entries: {},
      uuid: uuid(),
      busy: false,
    };
    S.win = I.overlay({
      icon: 'fa-calendar-days',
      title: esc(t('Installment sale')),
      size: 'wide',
      onDismiss: tryClose,
      busy: () => !!S?.busy,
    });
    render();
    loadLayout();
  }

  async function tryClose() {
    if (!S || S.busy) return;
    const typed = S.customer || Object.values(S.entries).some((list) => list.some((e) => !isEmptyEntry(e)));
    if (typed && !(await zeebrooConfirm(t('Close the installment sale? Nothing has been saved.'), { title: t('Close sale'), okText: t('Close'), cancelText: t('Keep selling'), tone: 'warning' }))) return;
    S?.win.close();
    S = null;
  }

  function render() {
    const p = S.product;
    S.win.render({
      title: esc(t('Installment sale')),
      sub: `${esc(p.name)}${p.sku ? ` · ${esc(p.sku)}` : ''}`,
      size: 'wide',
      body: `
        <div class="ins-err" id="isl-err"></div>
        <div style="display:grid;grid-template-columns:minmax(0,1.55fr) minmax(260px,1fr);gap:16px;align-items:start">
          <div style="display:flex;flex-direction:column;gap:12px;min-width:0">
            <div class="ins-sec-title">${esc(t('Plan'))}</div>
            <div class="ins-chips" id="isl-plans"></div>
            <div id="isl-schedule"></div>
            <div class="ins-sec-title">${esc(t('Customer'))}</div>
            <div id="isl-customer"></div>
            <div id="isl-details-sec" style="display:none;flex-direction:column;gap:10px">
              <div class="ins-sec-title">${esc(t('Customer details'))}</div>
              <div id="isl-details" style="display:flex;flex-direction:column;gap:10px"></div>
            </div>
            <div>
              <label class="ins-label">${esc(t('Notes'))} <span class="ins-muted" style="font-weight:400">(${esc(t('optional'))})</span></label>
              <textarea class="ins-input" id="isl-notes" rows="2" maxlength="1000">${esc(S.notes)}</textarea>
            </div>
          </div>
          <div style="position:sticky;top:0;display:flex;flex-direction:column;gap:12px;border:1px solid var(--border, #e6e8ee);border-radius:12px;padding:14px" id="isl-summary"></div>
        </div>`,
      foot: `
        <label class="ins-hint" style="display:inline-flex;align-items:center;gap:6px;cursor:pointer"><input type="checkbox" id="isl-print"${S.print ? ' checked' : ''} style="accent-color:var(--accent, #16a34a)"> ${esc(t('Print agreement'))}</label>
        <span class="ins-grow"></span>
        <button type="button" class="ins-btn" data-act="dismiss">${esc(t('Cancel'))}</button>
        <button type="button" class="ins-btn primary" id="isl-complete"><i class="fa-solid fa-check"></i> ${esc(t('Complete sale'))}</button>`,
    });
    S.win.q('#isl-notes').addEventListener('input', (e) => { S.notes = e.target.value; });
    S.win.q('#isl-print').addEventListener('change', (e) => { S.print = e.target.checked; });
    S.win.q('#isl-complete').addEventListener('click', complete);
    wireDetails();
    renderPlans();
    renderSchedule();
    renderSummary();
    renderCustomer();
    renderDetails();
  }

  function sched() { return I.buildSchedule(S.price, S.settings, S.n); }

  function renderPlans() {
    const box = S.win.q('#isl-plans');
    if (!box) return;
    const u = unit(S.freq);
    box.innerHTML = S.plans.map((n) => {
      const sc = I.buildSchedule(S.price, S.settings, n);
      return `<button type="button" class="ins-chip${n === S.n ? ' active' : ''}" data-n="${n}" style="flex-direction:column;align-items:flex-start;border-radius:10px;padding:8px 14px;gap:1px">
        <b style="font-size:13px">${esc(planLabel(n, S.freq))}</b>
        <span style="font-size:12px">${money(sc.per_installment)} / ${esc(t(u.per))}</span>
      </button>`;
    }).join('');
    box.querySelectorAll('[data-n]').forEach((b) => b.addEventListener('click', () => {
      S.n = Number(b.dataset.n);
      renderPlans();
      renderSchedule();
      renderSummary();
    }));
  }

  function renderSchedule() {
    const box = S.win.q('#isl-schedule');
    if (!box) return;
    const sc = sched();
    const dates = I.dueDates(new Date(), S.freq, S.n);
    const hasInt = sc.total_interest > 0;
    box.innerHTML = `
      <div class="ins-tbl-wrap">
        <table class="ins-tbl">
          <thead><tr><th>#</th><th>${esc(t('Due date'))}</th>${hasInt ? `<th class="r">${esc(t('Price part'))}</th><th class="r">${esc(t('Interest'))}</th>` : ''}<th class="r">${esc(t('Amount'))}</th><th class="r">${esc(t('Balance after'))}</th></tr></thead>
          <tbody>
            ${sc.down_payment > 0 ? `<tr class="down"><td><i class="fa-solid fa-hand-holding-dollar"></i></td><td><b>${esc(t('Today'))}</b> <span class="ins-muted">${esc(t('down payment'))}</span></td>${hasInt ? `<td class="r">${money(sc.down_payment)}</td><td class="r">-</td>` : ''}<td class="r"><b>${money(sc.down_payment)}</b></td><td class="r">${money(sc.total_payable - sc.down_payment)}</td></tr>` : ''}
            ${sc.rows.map((r, i) => `<tr><td>${r.no}</td><td>${esc(fmtDate(dates[i]))}</td>${hasInt ? `<td class="r">${money(r.principal)}</td><td class="r">${money(r.interest)}</td>` : ''}<td class="r"><b>${money(r.amount)}</b></td><td class="r">${money(r.balance)}</td></tr>`).join('')}
          </tbody>
        </table>
      </div>
      <div class="ins-hint" style="margin-top:6px">${esc(t('Paying more than one installment at a time is fine: the extra goes to the next installments.'))}</div>`;
  }

  function renderSummary() {
    const box = S.win.q('#isl-summary');
    if (!box) return;
    const sc = sched();
    const u = unit(S.freq);
    const dates = I.dueDates(new Date(), S.freq, S.n);
    const down = sc.down_payment;
    box.innerHTML = `
      <div class="ins-sec-title">${esc(t('Summary'))}</div>
      <div style="text-align:center;padding:6px 0 2px">
        <div class="ins-hint">${esc(planLabel(S.n, S.freq))} · ${esc(t(u.every).toLowerCase())}</div>
        <div style="font-size:24px;font-weight:800;color:var(--accent, #16a34a)">${money(sc.per_installment)}</div>
        <div class="ins-hint">${esc(t(S.n === 1 ? 'a {unit}, {n} payment' : 'a {unit}, {n} payments', { unit: t(u.per), n: S.n }))}</div>
      </div>
      <div class="ins-sum">
        <div class="ins-sum-row"><span>${esc(t('Price'))}</span><b>${money(sc.price)}</b></div>
        <div class="ins-sum-row"><span>${esc(t('Down payment'))}</span><b>${down > 0 ? money(down) : '-'}</b></div>
        <div class="ins-sum-row"><span>${esc(t('Paid over time'))}</span><b>${money(sc.financed)}</b></div>
        <div class="ins-sum-row"><span>${esc(t('Interest'))}</span><b>${sc.total_interest > 0 ? money(sc.total_interest) : '-'}</b></div>
        <div class="ins-sum-row total"><span>${esc(t('Total to pay'))}</span><b>${money(sc.total_payable)}</b></div>
        <div class="ins-sum-row"><span>${esc(t('First payment'))}</span><b>${esc(fmtDate(dates[0]))}</b></div>
        <div class="ins-sum-row"><span>${esc(t('Last payment'))}</span><b>${esc(fmtDate(dates[dates.length - 1]))}</b></div>
      </div>
      ${down > 0 ? `
        <div style="border-top:1px solid var(--border, #e6e8ee);padding-top:10px;display:flex;flex-direction:column;gap:8px">
          <div class="ins-sum-row total" style="border:0;padding:0;margin:0"><span>${esc(t('Pay now'))}</span><b>${money(down)}</b></div>
          <div class="ins-seg" id="isl-method" style="align-self:flex-start">
            <button type="button" data-m="cash" class="${S.method === 'cash' ? 'active' : ''}"><i class="fa-solid fa-money-bill-wave"></i> ${esc(t('Cash'))}</button>
            <button type="button" data-m="card" class="${S.method === 'card' ? 'active' : ''}"><i class="fa-solid fa-credit-card"></i> ${esc(t('Card'))}</button>
          </div>
          ${S.method === 'cash' ? `
            <div><label class="ins-label">${esc(t('Amount received'))}</label>
              <input type="number" min="0" step="0.01" id="isl-tendered" class="ins-input" value="${esc(S.tendered)}" placeholder="${r2(down).toFixed(2)}"></div>
            <div class="ins-sum-row" id="isl-change"></div>` : ''}
        </div>`
        : `<div class="ins-banner"><i class="fa-solid fa-circle-info"></i><span>${esc(t('No down payment on this product. Nothing to pay today.'))}</span></div>`}
      <div class="ins-hint"><i class="fa-solid fa-ban"></i> ${esc(t('No discounts on installment sales.'))}</div>`;
    box.querySelectorAll('#isl-method [data-m]').forEach((b) => b.addEventListener('click', () => { S.method = b.dataset.m; renderSummary(); }));
    const tIn = box.querySelector('#isl-tendered');
    if (tIn) {
      tIn.addEventListener('input', () => { S.tendered = tIn.value; syncChange(); });
      tIn.addEventListener('keydown', (e) => { if (e.key === 'Enter') complete(); });
      syncChange();
    }
  }

  function syncChange() {
    const el = S?.win.q('#isl-change');
    if (!el) return;
    const down = sched().down_payment;
    const change = r2((numOrNull(S.tendered) ?? down) - down);
    el.innerHTML = change < 0
      ? `<span style="color:#b91c1c">${esc(t('Still needed'))}</span><b style="color:#b91c1c">${money(-change)}</b>`
      : `<span>${esc(t('Change'))}</span><b>${money(change)}</b>`;
  }

  // ── Customer ──────────────────────────────────────────────────────────────
  function renderCustomer() {
    const box = S.win.q('#isl-customer');
    if (!box) return;
    const c = S.customer;
    if (c) {
      box.innerHTML = `
        <div style="display:flex;align-items:center;gap:10px;border:1px solid var(--border, #e6e8ee);border-radius:10px;padding:9px 12px">
          <i class="fa-solid fa-user" style="color:var(--accent, #16a34a)"></i>
          <div style="min-width:0;flex:1"><b>${esc(c.name)}</b><div class="ins-hint">${[c.phone, c.email].filter(Boolean).map(esc).join(' · ') || esc(t('No phone'))}</div></div>
          <button type="button" class="ins-btn sm" id="isl-cust-change"><i class="fa-solid fa-arrows-rotate"></i> ${esc(t('Change'))}</button>
        </div>`;
      box.querySelector('#isl-cust-change').addEventListener('click', () => { S.customer = null; renderCustomer(); box.querySelector('#isl-cust-q')?.focus(); });
      return;
    }
    box.innerHTML = `
      <div style="position:relative">
        <div style="display:flex;gap:6px">
          <input type="text" id="isl-cust-q" class="ins-input" placeholder="${esc(t('Search customer by name or phone…'))}" autocomplete="off">
          <button type="button" class="ins-btn" id="isl-cust-new"><i class="fa-solid fa-user-plus"></i> ${esc(t('New customer'))}</button>
        </div>
        <div id="isl-cust-results" style="display:none;position:absolute;left:0;right:0;top:40px;z-index:5;background:#fff;border:1px solid var(--border, #e6e8ee);border-radius:10px;box-shadow:0 10px 24px rgba(0,0,0,.12);max-height:240px;overflow:auto"></div>
      </div>`;
    const input = box.querySelector('#isl-cust-q');
    const results = box.querySelector('#isl-cust-results');
    let timer = null;
    let seq = 0;
    input.addEventListener('input', () => {
      clearTimeout(timer);
      const q = input.value.trim();
      if (q.length < 2) { results.style.display = 'none'; return; }
      timer = setTimeout(async () => {
        const my = ++seq;
        const res = await API.customers({ q }).catch(() => null);
        if (my !== seq || !S) return;
        const list = (res?.status === 200 ? (res.body?.data || []) : []).filter((c) => Number(c.id) > 0).slice(0, 8);
        results.innerHTML = list.length
          ? list.map((c) => `<div data-id="${c.id}" style="padding:8px 12px;cursor:pointer;display:flex;justify-content:space-between;gap:10px;font-size:13px;border-bottom:1px solid #f1f5f9"><b>${esc(c.name)}</b><span class="ins-muted">${esc(c.phone || '')}</span></div>`).join('')
          : `<div data-none style="padding:10px 12px;cursor:pointer;font-size:13px" class="ins-muted"><i class="fa-solid fa-user-plus"></i> ${esc(t('No customer found. Click to add "{q}" as a new customer.', { q }))}</div>`;
        results.style.display = '';
        results.querySelectorAll('[data-id]').forEach((row) => {
          row.addEventListener('mouseenter', () => { row.style.background = '#f8fafc'; });
          row.addEventListener('mouseleave', () => { row.style.background = ''; });
          row.addEventListener('mousedown', () => { const c = list.find((x) => x.id === Number(row.dataset.id)); if (c) pickCustomer(c); });
        });
        results.querySelector('[data-none]')?.addEventListener('mousedown', () => newCustomer(q));
      }, 280);
    });
    input.addEventListener('blur', () => setTimeout(() => { results.style.display = 'none'; }, 180));
    box.querySelector('#isl-cust-new').addEventListener('click', () => newCustomer(input.value.trim()));
  }

  function pickCustomer(c) {
    if (!S) return;
    S.customer = c;
    renderCustomer();
    prefillFromCustomer(c);
    renderDetails();
  }

  function newCustomer(prefill = '') {
    const isPhone = /^[\d\s+()-]+$/.test(prefill);
    let busy = false;
    const win = I.overlay({ icon: 'fa-user-plus', title: esc(t('New customer')), size: 'narrow', onDismiss: () => win.close(), busy: () => busy });
    win.render({
      sub: esc(t('Saved to your customers list')),
      body: `
        <div class="ins-err" data-r="err"></div>
        <div><label class="ins-label">${esc(t('Name'))} <span class="ins-req">*</span></label><input class="ins-input" data-r="name" maxlength="150" value="${isPhone ? '' : esc(prefill)}"></div>
        <div><label class="ins-label">${esc(t('Phone'))}</label><input class="ins-input" data-r="phone" maxlength="40" value="${isPhone ? esc(prefill) : ''}"></div>
        <div><label class="ins-label">${esc(t('Email'))}</label><input class="ins-input" type="email" data-r="email" maxlength="191"></div>
        <div><label class="ins-label">${esc(t('Address'))}</label><input class="ins-input" data-r="address" maxlength="255"></div>`,
      foot: `<button type="button" class="ins-btn" data-act="dismiss">${esc(t('Cancel'))}</button>
        <button type="button" class="ins-btn primary" data-r="save"><i class="fa-solid fa-check"></i> ${esc(t('Save customer'))}</button>`,
    });
    const v = (r) => win.q(`[data-r="${r}"]`).value.trim();
    const save = async () => {
      if (busy) return;
      const errEl = win.q('[data-r="err"]');
      const name = v('name');
      const email = v('email');
      if (!name) { I.showErr(errEl, t('Enter the customer name.')); return; }
      if (email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) { I.showErr(errEl, t('Enter a valid email address.')); return; }
      const btn = win.q('[data-r="save"]');
      busy = true;
      btn.disabled = true;
      btn.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> ${esc(t('Saving…'))}`;
      const res = await API.createCustomer({ name, phone: v('phone') || null, email: email || null, address: v('address') || null }).catch(() => ({ status: 0 }));
      busy = false;
      btn.disabled = false;
      btn.innerHTML = `<i class="fa-solid fa-check"></i> ${esc(t('Save customer'))}`;
      const c = res.body?.data;
      if ((res.status !== 201 && res.status !== 200) || !c) { I.showErr(errEl, res.status === 0 ? t('No internet connection.') : errMsg(res, 'Could not save customer.')); return; }
      win.close();
      pickCustomer(c);
    };
    win.q('[data-r="save"]').addEventListener('click', save);
    win.qa('input').forEach((i) => i.addEventListener('keydown', (e) => { if (e.key === 'Enter') save(); }));
    setTimeout(() => win.q(isPhone ? '[data-r="name"]' : prefill ? '[data-r="phone"]' : '[data-r="name"]')?.focus(), 30);
  }

  /** Fills empty name / phone / email / address fields of the first section from the customer. */
  function prefillFromCustomer(c) {
    const sec = S?.layout?.[0];
    if (!sec) return;
    const entry = S.entries[sec.id]?.[0];
    if (!entry) return;
    for (const f of sec.fields || []) {
      if (entry[f.key] !== undefined && entry[f.key] !== '') continue;
      const k = `${f.key} ${f.label}`.toLowerCase();
      if (/guarantor|father|mother|spouse|company|employer|business/.test(k)) continue;
      let v = null;
      if (f.type === 'phone' || /phone|mobile|contact/.test(k)) v = c.phone;
      else if (f.type === 'email' || /e-?mail/.test(k)) v = c.email;
      else if (/address/.test(k) && ['text', 'textarea'].includes(f.type)) v = c.address;
      else if (/name/.test(k) && f.type === 'text') v = c.name;
      if (v) entry[f.key] = v;
    }
  }

  // ── Customer details form ─────────────────────────────────────────────────
  async function loadLayout() {
    const cfg = S.settings?.customer_details;
    const my = S;
    if (!cfg?.enabled) { S.layout = []; renderDetails(); return; }
    if (cfg.source === 'fields') {
      setLayout([{ id: 'details', title: t('Customer details'), fields: cfg.fields || [] }]);
      return;
    }
    const res = await API.customForm(cfg.form_id).catch(() => ({ status: 0 }));
    if (S !== my) return;
    if (res.status !== 200 || !res.body?.data) {
      S.layout = [];
      S.layoutError = res.status === 0
        ? t('No internet connection - the customer details form could not be loaded.')
        : t('The customer details form of this product could not be loaded. Check the product settings.');
      renderDetails();
      return;
    }
    setLayout(res.body.data.sections || []);
  }

  function setLayout(sections) {
    S.layout = sections.filter((s) => (s.fields || []).some((f) => f.type !== 'heading'));
    S.entries = {};
    for (const s of S.layout) {
      const min = s.repeat ? Math.max(1, Number(s.min) || 0) : 1;
      S.entries[s.id] = Array.from({ length: min }, () => ({}));
    }
    if (S.customer) prefillFromCustomer(S.customer);
    renderDetails();
  }

  const isEmptyVal = (v) => v === undefined || v === null || v === '' || (Array.isArray(v) && !v.length);
  const isEmptyEntry = (e) => Object.values(e || {}).every(isEmptyVal);
  const FILE_TYPES = ['file', 'id_copy', 'signature'];

  function fieldHtml(sec, i, f, value) {
    if (f.type === 'heading') return `<div style="grid-column:1 / -1;font-weight:700;font-size:13px;margin-top:4px">${esc(f.label)}</div>`;
    const span = f.width === 'full' || ['textarea', ...FILE_TYPES].includes(f.type) ? 'grid-column:1 / -1;' : '';
    const attrs = `data-sec="${esc(sec.id)}" data-i="${i}" data-key="${esc(f.key)}"`;
    const label = `<label class="ins-label">${esc(f.label)}${f.required ? ' <span class="ins-req">*</span>' : ''}</label>`;
    const help = f.help ? `<div class="ins-hint">${esc(f.help)}</div>` : '';
    const ph = f.placeholder ? ` placeholder="${esc(f.placeholder)}"` : '';
    const v = value ?? '';
    let input;
    switch (f.type) {
      case 'textarea':
        input = `<textarea class="ins-input isl-df" ${attrs} rows="2"${ph}>${esc(v)}</textarea>`;
        break;
      case 'select':
        input = `<select class="ins-input isl-df" ${attrs}><option value="">${esc(t('Select…'))}</option>${(f.options || []).map((o) => `<option${o === v ? ' selected' : ''}>${esc(o)}</option>`).join('')}</select>`;
        break;
      case 'radio':
        input = `<div style="display:flex;flex-wrap:wrap;gap:10px;font-size:13px">${(f.options || []).map((o) => `<label style="display:inline-flex;gap:5px;align-items:center"><input type="radio" class="isl-df" name="isl_${esc(sec.id)}_${i}_${esc(f.key)}" ${attrs} value="${esc(o)}"${o === v ? ' checked' : ''}> ${esc(o)}</label>`).join('')}</div>`;
        break;
      case 'checkbox': {
        const list = Array.isArray(v) ? v : [];
        input = `<div style="display:flex;flex-wrap:wrap;gap:10px;font-size:13px">${(f.options || []).map((o) => `<label style="display:inline-flex;gap:5px;align-items:center"><input type="checkbox" class="isl-df isl-df-multi" ${attrs} value="${esc(o)}"${list.includes(o) ? ' checked' : ''}> ${esc(o)}</label>`).join('')}</div>`;
        break;
      }
      case 'yesno':
        input = `<div class="ins-seg">${['Yes', 'No'].map((o) => `<button type="button" class="${v === o ? 'active' : ''}" data-yesno="${o}" ${attrs}>${esc(t(o))}</button>`).join('')}</div>`;
        break;
      case 'file':
      case 'id_copy':
      case 'signature': {
        const files = Array.isArray(v) ? v : (v ? [v] : []);
        const hint = f.type === 'id_copy' ? t('Front and back') : f.type === 'signature' ? t('Photo of the signature') : '';
        input = `<div style="display:flex;flex-wrap:wrap;gap:6px;align-items:center">
          ${files.map((u, n) => `<span style="display:inline-flex;align-items:center;gap:6px;border:1px solid var(--border, #e6e8ee);border-radius:8px;padding:3px 4px 3px 6px;font-size:12px;max-width:240px">
            ${/\.(png|jpe?g|gif|webp|bmp)(\?|$)/i.test(u) ? `<img src="${esc(u)}" alt="" style="width:26px;height:26px;object-fit:cover;border-radius:4px">` : '<i class="fa-solid fa-file"></i>'}
            <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${esc(decodeURIComponent(String(u).split('/').pop().split('?')[0]))}</span>
            <button type="button" class="ins-icon-btn" data-rmfile="${n}" ${attrs} title="${esc(t('Remove'))}"><i class="fa-solid fa-xmark"></i></button></span>`).join('')}
          ${files.length < 10 ? `<button type="button" class="ins-btn sm" data-upload="${esc(f.type)}" data-accept="${esc(f.accept || (f.type === 'file' ? 'any' : 'image'))}" ${attrs}><i class="fa-solid fa-arrow-up-from-bracket"></i> ${esc(files.length ? t('Add file') : t('Upload'))}${hint ? ` <span class="ins-muted" style="font-weight:400">(${esc(hint)})</span>` : ''}</button>` : ''}
        </div>`;
        break;
      }
      default: {
        const type = f.type === 'email' ? 'email' : f.type === 'date' ? 'date' : ['number', 'amount'].includes(f.type) ? 'number' : f.type === 'phone' ? 'tel' : 'text';
        input = `<input type="${type}" class="ins-input isl-df" ${attrs} value="${esc(v)}"${type === 'number' ? ' step="any"' : ''}${ph}>`;
      }
    }
    return `<div style="${span}min-width:0">${label}${input}${help}</div>`;
  }

  function renderDetails() {
    const sec = S?.win.q('#isl-details-sec');
    const box = S?.win.q('#isl-details');
    if (!sec || !box) return;
    if (S.layoutError) {
      sec.style.display = 'flex';
      box.innerHTML = `<div class="ins-banner warn"><i class="fa-solid fa-triangle-exclamation"></i><span>${esc(S.layoutError)}</span></div>`;
      return;
    }
    if (S.layout === undefined) {
      sec.style.display = S.settings?.customer_details?.enabled ? 'flex' : 'none';
      box.innerHTML = `<div class="ins-hint"><i class="fa-solid fa-spinner fa-spin"></i> ${esc(t('Loading the form…'))}</div>`;
      return;
    }
    if (!S.layout.length) { sec.style.display = 'none'; box.innerHTML = ''; return; }
    sec.style.display = 'flex';
    box.innerHTML = S.layout.map((s) => {
      const entries = S.entries[s.id] || [];
      const min = s.repeat ? Math.max(0, Number(s.min) || 0) : 1;
      const max = s.repeat ? Math.max(min, Number(s.max) || 1) : 1;
      return `<div style="display:flex;flex-direction:column;gap:8px">
        ${S.layout.length > 1 || s.repeat ? `<div style="font-weight:700;font-size:13px">${esc(s.title)}</div>` : ''}
        ${s.description ? `<div class="ins-hint">${esc(s.description)}</div>` : ''}
        ${entries.map((entry, i) => `
          <div style="${s.repeat ? 'border:1px solid var(--border, #e6e8ee);border-radius:10px;padding:10px 12px;' : ''}">
            ${s.repeat ? `<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:6px;font-size:12.5px;font-weight:600"><span>${esc(s.title)} ${i + 1}</span>${entries.length > Math.max(1, min) ? `<button type="button" class="ins-btn sm" data-del-entry="${i}" data-sec="${esc(s.id)}"><i class="fa-solid fa-trash"></i> ${esc(t('Remove'))}</button>` : ''}</div>` : ''}
            <div class="ins-grid2">${(s.fields || []).map((f) => fieldHtml(s, i, f, entry[f.key])).join('')}</div>
          </div>`).join('')}
        ${s.repeat && entries.length < max ? `<div><button type="button" class="ins-btn sm" data-add-entry="${esc(s.id)}"><i class="fa-solid fa-plus"></i> ${esc(s.add_label || t('Add another'))}</button></div>` : ''}
      </div>`;
    }).join('');
  }

  function entryOf(el) {
    const list = S?.entries[el.dataset.sec];
    return list ? list[Number(el.dataset.i)] : null;
  }

  function wireDetails() {
    const box = S.win.q('#isl-details');
    const onChange = (e) => {
      const el = e.target.closest('.isl-df');
      if (!el) return;
      const entry = entryOf(el);
      if (!entry) return;
      if (el.classList.contains('isl-df-multi')) {
        entry[el.dataset.key] = [...box.querySelectorAll(`.isl-df-multi[data-sec="${CSS.escape(el.dataset.sec)}"][data-i="${el.dataset.i}"][data-key="${CSS.escape(el.dataset.key)}"]:checked`)].map((x) => x.value);
      } else {
        entry[el.dataset.key] = el.value;
      }
    };
    box.addEventListener('input', onChange);
    box.addEventListener('change', onChange);
    box.addEventListener('click', async (e) => {
      if (!S) return;
      const yn = e.target.closest('[data-yesno]');
      if (yn) {
        const entry = entryOf(yn);
        if (entry) entry[yn.dataset.key] = entry[yn.dataset.key] === yn.dataset.yesno ? '' : yn.dataset.yesno;
        renderDetails();
        return;
      }
      const add = e.target.closest('[data-add-entry]');
      if (add) { S.entries[add.dataset.addEntry].push({}); renderDetails(); return; }
      const del = e.target.closest('[data-del-entry]');
      if (del) { S.entries[del.dataset.sec].splice(Number(del.dataset.delEntry), 1); renderDetails(); return; }
      const rm = e.target.closest('[data-rmfile]');
      if (rm) {
        const entry = entryOf(rm);
        if (entry && Array.isArray(entry[rm.dataset.key])) entry[rm.dataset.key].splice(Number(rm.dataset.rmfile), 1);
        renderDetails();
        return;
      }
      const up = e.target.closest('[data-upload]');
      if (up) await upload(up);
    });
  }

  async function upload(btn) {
    const api = window.electronAPI;
    if (!api?.showOpenDialog || !api?.apiUpload) return;
    const images = btn.dataset.accept === 'image';
    const pick = await api.showOpenDialog({
      properties: ['openFile'],
      filters: images
        ? [{ name: t('Images'), extensions: ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp'] }]
        : [{ name: t('Files'), extensions: ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'txt'] }],
    }).catch(() => null);
    if (!pick || pick.canceled || !pick.filePaths?.length) return;
    const html = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> ${esc(t('Uploading…'))}`;
    const res = await api.apiUpload('/online/file-manager/upload', pick.filePaths[0]).catch(() => ({ status: 0 }));
    if (!S) return;
    btn.disabled = false;
    btn.innerHTML = html;
    const url = res?.body?.data?.[0]?.url;
    if ((res.status !== 201 && res.status !== 200) || !url) { I.toast(res.status === 0 ? t('No internet connection.') : errMsg(res, 'Upload failed.'), 'error'); return; }
    const entry = entryOf(btn);
    if (!entry) return;
    const cur = entry[btn.dataset.key];
    entry[btn.dataset.key] = [...(Array.isArray(cur) ? cur : (cur ? [cur] : [])), url];
    renderDetails();
  }

  /** The first problem in the customer details, else ''. */
  function detailsMissing() {
    for (const s of S.layout || []) {
      const all = S.entries[s.id] || [];
      const entries = s.repeat ? all.filter((e) => !isEmptyEntry(e)) : all;
      if (s.repeat && entries.length < (Number(s.min) || 0)) return t('Add at least {n} in "{title}".', { n: Number(s.min), title: s.title });
      for (const entry of entries) {
        for (const f of s.fields || []) {
          if (!f.required || ['heading', 'yesno', 'checkbox'].includes(f.type)) continue;
          if (isEmptyVal(entry[f.key])) return t('Fill in "{label}" in the customer details.', { label: f.label });
        }
      }
    }
    return '';
  }

  function detailsPayload() {
    if (!S.layout?.length) return null;
    return {
      sections: S.layout.map((s) => {
        const all = S.entries[s.id] || [];
        return { id: s.id, entries: s.repeat ? all.filter((e) => !isEmptyEntry(e)) : all };
      }),
    };
  }

  // ── Complete ──────────────────────────────────────────────────────────────
  async function complete() {
    if (!S || S.busy) return;
    const errEl = S.win.q('#isl-err');
    I.showErr(errEl, '');
    if (S.layout === undefined) return I.showErr(errEl, t('The customer details form is still loading.'));
    if (S.layoutError) return I.showErr(errEl, S.layoutError);
    if (!S.customer) { I.showErr(errEl, t('Pick the customer. Installment sales need a customer.')); S.win.q('#isl-cust-q')?.focus(); return; }
    const missing = detailsMissing();
    if (missing) return I.showErr(errEl, missing);
    const sc = sched();
    const down = sc.down_payment;
    let tendered = null;
    if (down > 0 && S.method === 'cash') {
      tendered = numOrNull(S.tendered) ?? down;
      if (tendered + 0.005 < down) return I.showErr(errEl, t('Amount received is less than the down payment.'));
    }

    const btn = S.win.q('#isl-complete');
    S.busy = true;
    btn.disabled = true;
    btn.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> ${esc(t('Saving…'))}`;
    const my = S;
    const res = await API.installmentSell({
      product_id: S.product.id,
      installments: S.n,
      pos_customer_id: S.customer.id,
      payment_method: down > 0 ? S.method : 'cash',
      amount_tendered: tendered,
      expected_price: S.price,
      customer_details: detailsPayload(),
      notes: S.notes.trim() || null,
      client_uuid: S.uuid,
    }).catch(() => ({ status: 0 }));
    if (S !== my) return;
    S.busy = false;
    btn.disabled = false;
    btn.innerHTML = `<i class="fa-solid fa-check"></i> ${esc(t('Complete sale'))}`;

    if (res.status === 0) return I.showErr(errEl, t('No internet connection - nothing was saved. Installment sales need the internet.'));
    if (res.status !== 201 && res.status !== 200) {
      const priceErr = res.body?.errors?.expected_price;
      const m = priceErr && String(Array.isArray(priceErr) ? priceErr[0] : priceErr).match(/is now ([\d,]+\.\d{2})/);
      if (m) {
        // The price changed since the products loaded: show the new amounts before selling
        S.price = r2(parseFloat(m[1].replace(/,/g, '')));
        renderPlans();
        renderSchedule();
        renderSummary();
        return I.showErr(errEl, t('The price is now {price}. The plans show the new amounts - check them with the customer, then press Complete sale again.', { price: money(S.price) }));
      }
      return I.showErr(errEl, errMsg(res, 'Could not save the installment sale.'));
    }

    const plan = res.body?.data;
    const print = S.print;
    S.win.close();
    S = null;
    window.dispatchEvent(new CustomEvent('installments:changed'));
    window.dispatchEvent(new CustomEvent('installments:sold', { detail: plan }));
    if (!plan) return;
    I.toast(t('Sale complete · {no}', { no: plan.plan_number }), 'success');
    const C = window.InstallmentCollect;
    if (C) {
      C.openDetail(plan.id, { done: true, plan });
      if (print) C.printAgreement(plan);
    }
  }

  window.InstallmentSale = {
    choose,
    open,
    isOpen: () => !!S || I.isOpen(),
  };
})();
