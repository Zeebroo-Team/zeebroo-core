/*
 * Installment sales at the POS (desktop app).
 *
 *  - Clicking a "Pay as Installment" product asks first: Full payment (normal
 *    cart sale) or Pay in installments.
 *  - Installments opens a big window: full product details to explain to the
 *    customer, every plan with its payment schedule, the customer, the
 *    customer details form set on the product, and the down payment taken now.
 *    No discounts: the plan uses the product's own price.
 *  - Complete saves the sale + plan and prints the installment agreement.
 *
 * Server: POST /installments (Modules/Pos/routes/api.php ->
 * PosInstallmentApiController -> PosInstallmentService). Online only.
 *
 * Uses globals from app.js / api.js: API, $, $$, escHtml, toast, formatMoney,
 * showAlert, activeTab, state, loadProducts, currencyPosition, _rcptMargins,
 * _isVirtualPrinter, _rcptLogoGap, _rcptLogoSize, _rcptApplyMarginVars,
 * JsBarcode, window.Installments (buildSchedule).
 */
(function () {
  'use strict';

  const UNITS = {
    daily:   { one: 'day',   many: 'days',   per: 'day',   every: 'Every day' },
    weekly:  { one: 'week',  many: 'weeks',  per: 'week',  every: 'Every week' },
    monthly: { one: 'month', many: 'months', per: 'month', every: 'Every month' },
    yearly:  { one: 'year',  many: 'years',  per: 'year',  every: 'Every year' },
  };

  const I = { sale: null };
  const closers = {};

  // ── Helpers ───────────────────────────────────────────────────────────────
  const esc = s => escHtml(s ?? '');
  const r2 = n => Math.round((Number(n) || 0) * 100) / 100;
  const money = v => formatMoney(Number(v) || 0);
  const unit = f => UNITS[f] || UNITS.monthly;
  const planLabel = (n, f) => `${n} ${Number(n) === 1 ? unit(f).one : unit(f).many}`;
  const numOrNull = v => (v === '' || v === null || v === undefined || isNaN(parseFloat(v))) ? null : parseFloat(v);
  // The connection state the status bar shows (app.js, _offline)
  const isOffline = () => typeof _offline !== 'undefined' && !!_offline && _offline.online === false;

  function uuid() {
    if (window.crypto?.randomUUID) return window.crypto.randomUUID();
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, c => {
      const r = Math.random() * 16 | 0;
      return (c === 'x' ? r : (r & 0x3 | 0x8)).toString(16);
    });
  }

  function firstError(res, fallback) {
    const errors = res?.body?.errors;
    const first = errors ? Object.values(errors)[0] : null;
    return (Array.isArray(first) ? first[0] : first) || res?.body?.message || fallback;
  }

  function toDate(iso) {
    if (!iso) return null;
    const d = /^\d{4}-\d{2}-\d{2}$/.test(iso) ? new Date(iso + 'T00:00:00') : new Date(iso);
    return isNaN(d) ? null : d;
  }

  function fmtDate(iso, withTime = false) {
    const d = toDate(iso);
    if (!d) return '-';
    return withTime
      ? d.toLocaleString([], { dateStyle: 'medium', timeStyle: 'short' })
      : d.toLocaleDateString([], { day: 'numeric', month: 'short', year: 'numeric' });
  }

  function ymd(d) {
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
  }

  /** Same rule as PosInstallmentService::dueDates(): one period after the sale, no month overflow. */
  function dueDates(from, freq, n) {
    const y = from.getFullYear(), m = from.getMonth(), d = from.getDate();
    const out = [];
    for (let i = 1; i <= n; i++) {
      let dt;
      if (freq === 'daily') dt = new Date(y, m, d + i);
      else if (freq === 'weekly') dt = new Date(y, m, d + 7 * i);
      else {
        const ty = freq === 'yearly' ? y + i : y;
        const tm = freq === 'yearly' ? m : m + i;
        dt = new Date(ty, tm, Math.min(d, new Date(ty, tm + 1, 0).getDate()));
      }
      out.push(ymd(dt));
    }
    return out;
  }

  function plansOf(p) {
    const s = p?.installment_settings || {};
    return [...new Set((s.plans || [])
      .map(x => Number(typeof x === 'object' && x ? x.installments : x))
      .filter(n => n > 0))].sort((a, b) => a - b);
  }

  /** The price the server charges: first sellable batch, else the catalog price (never a discount). */
  function priceOf(p) {
    const layer = (p.layers || []).find(l => parseFloat(l.quantity_remaining) > 0) || (p.layers || [])[0];
    return r2(parseFloat(layer?.unit_sell_price ?? p.unit_sell_price) || 0);
  }

  function schedule(price, settings, n) {
    return window.Installments.buildSchedule(price, settings, n);
  }

  // ── Mac-style windows (same shell as js/jobs.js) ──────────────────────────
  function macModal(id, html, cls = '', { animate = true, onClose = null } = {}) {
    let el = document.getElementById(id);
    if (!el) {
      el = document.createElement('div');
      el.id = id;
      el.className = 'modal-overlay mac-overlay';
      el.style.display = 'none';
      el.addEventListener('mousedown', e => { if (e.target === el) closeModal(id); });
    }
    const isOpen = el.style.display !== 'none' && !el.classList.contains('mac-out');
    const bindClose = () => el.querySelectorAll('[data-mac-close], [data-mac-cancel]').forEach(b => b.addEventListener('click', () => closeModal(id)));
    const win = el.querySelector('.mac-window');
    if (!animate && isOpen && win) {
      const zoomed = win.classList.contains('mac-zoomed');
      win.className = `mac-window ${cls}${zoomed ? ' mac-zoomed' : ''}`;
      win.innerHTML = html;
      bindClose();
      return el;
    }
    // Opened last = on top (Esc closes the front-most window)
    document.body.appendChild(el);
    closers[id] = onClose;
    el.innerHTML = `<div class="mac-window ${cls}">${html}</div>`;
    bindClose();
    el.classList.remove('mac-out');
    el.style.display = 'flex';
    el.classList.remove('mac-in');
    void el.offsetWidth;
    el.classList.add('mac-in');
    return el;
  }

  function closeModal(id) {
    const el = document.getElementById(id);
    if (!el || el.style.display === 'none') return;
    const cb = closers[id];
    closers[id] = null;
    el.classList.remove('mac-in');
    el.classList.add('mac-out');
    setTimeout(() => {
      if (!el.classList.contains('mac-out')) return;
      el.classList.remove('mac-out');
      el.style.display = 'none';
    }, 190);
    if (typeof cb === 'function') cb();
  }

  function titlebar(icon, main, sub, { zoom = true } = {}) {
    return `
      <div class="mac-titlebar">
        <div class="mac-title">
          <span class="mac-title-icon"><i class="fa ${icon}"></i></span>
          <div style="min-width:0">
            <div class="mac-title-main">${main}</div>
            ${sub ? `<div class="mac-title-sub">${sub}</div>` : ''}
          </div>
        </div>
        <div class="mac-win-btns" style="margin-left:auto">
          ${zoom ? '<button type="button" class="mac-close-btn mac-zoom-btn" data-mac-zoom title="Full screen"><i class="fa fa-expand"></i></button>' : ''}
          <button type="button" class="mac-close-btn" data-mac-close title="Close (Esc)"><i class="fa fa-xmark"></i></button>
        </div>
      </div>`;
  }

  function secHead(icon, title, sub, extra = '') {
    return `
      <div class="jt-sec-head">
        <span class="jt-sec-icon"><i class="fa ${icon}"></i></span>
        <div style="flex:1;min-width:0"><h4>${title}</h4><p>${sub}</p></div>
        ${extra}
      </div>`;
  }

  // ══ 1. Full payment or installments ════════════════════════════════════════
  /**
   * Resolves 'full' to sell the normal way, or null when the cashier picked
   * installments (the sale window takes over) or closed the dialog.
   */
  function choose(p) {
    const plans = plansOf(p);
    if (!plans.length || !window.Installments) return Promise.resolve('full');

    return new Promise(resolve => {
      let done = false;
      const finish = v => { if (!done) { done = true; resolve(v); } };
      const settings = p.installment_settings || {};
      const price = priceOf(p);
      const longest = price > 0 ? schedule(price, settings, plans[plans.length - 1]) : null;
      const u = unit(settings.frequency);
      const online = navigator.onLine !== false;
      const instOk = online && price > 0;
      const note = !online ? 'Installment sales need an internet connection.'
        : price <= 0 ? 'Set a selling price for this product to sell it on installments.' : '';

      const el = macModal('isl-choice-modal', `
        ${titlebar('fa-calendar-check', esc(p.name), `Price ${money(price)} - how does the customer want to pay?`, { zoom: false })}
        <div class="isl-choice">
          <button type="button" class="isl-choice-btn" data-pick="full">
            <kbd>1</kbd>
            <span class="isl-choice-ic"><i class="fa fa-money-bill-wave"></i></span>
            <b>Full payment</b>
            <small>Pay ${money(price)} now. Goes to the cart like any other product.</small>
          </button>
          <button type="button" class="isl-choice-btn accent" data-pick="inst"${instOk ? '' : ' disabled'}>
            <kbd>2</kbd>
            <span class="isl-choice-ic"><i class="fa fa-calendar-days"></i></span>
            <b>Pay in installments</b>
            <small>${longest ? `From ${money(longest.per_installment)} a ${u.per}` : 'Pay over time'} · ${plans.length} plan${plans.length === 1 ? '' : 's'}${longest?.down_payment > 0 ? ' · down payment needed' : ''}</small>
          </button>
        </div>
        ${note ? `<div class="isl-choice-note"><i class="fa fa-circle-info"></i> ${note}</div>` : ''}`,
      'isl-choice-window', { onClose: () => finish(null) });

      const pickFull = () => { finish('full'); closeModal('isl-choice-modal'); };
      const pickInst = () => {
        if (!instOk) return;
        finish(null);
        closeModal('isl-choice-modal');
        openSale(p);
      };
      el.querySelector('[data-pick="full"]').addEventListener('click', pickFull);
      el.querySelector('[data-pick="inst"]').addEventListener('click', pickInst);
      el.querySelector('.mac-window').addEventListener('keydown', e => {
        if (e.key === '1') { e.preventDefault(); pickFull(); }
        if (e.key === '2') { e.preventDefault(); pickInst(); }
      });
      el.querySelector('.mac-window').tabIndex = -1;
      setTimeout(() => el.querySelector(instOk ? '[data-pick="inst"]' : '[data-pick="full"]')?.focus(), 40);
    });
  }

  // ══ 2. Installment sale window ═════════════════════════════════════════════
  async function openSale(p) {
    const settings = p.installment_settings || {};
    const plans = plansOf(p);
    const cartCust = activeTab()?._customer;
    I.sale = {
      p, settings, plans,
      price: priceOf(p),
      n: plans[0],
      customer: cartCust && Number(cartCust.id) > 0 ? cartCust : null,
      method: 'cash',
      tendered: '',
      notes: '',
      detail: null,
      layout: null,       // customer details sections, [] when not asked
      layoutError: '',
      entries: {},        // { sectionId: [ { key: value } ] }
      uuid: uuid(),
      busy: false,
      imgIdx: 0,
    };
    const S = I.sale;

    macModal('isl-sale-modal', `
      ${titlebar('fa-calendar-days', 'Sell on installments', esc(p.name))}
      <div class="isl-body">
        <aside class="isl-col isl-product" id="isl-product"></aside>
        <div class="isl-col isl-main mac-detail jt-content">
          <div class="svc-form-alert" id="isl-alert" style="display:none"></div>
          ${isOffline() ? `<div class="job-banner warn" style="margin-bottom:12px"><i class="fa fa-wifi"></i><span><b>You are offline.</b> This sale is saved on this PC and uploads when the internet is back. Stock on other tills is not checked, so make sure the item is here. NIC copies and other files cannot be added until you are online.</span></div>` : ''}
          <section class="jt-sec">
            ${secHead('fa-list-ol', '1. Choose a plan', 'Explain each plan to the customer, then pick the one they want.')}
            <div class="isl-plans" id="isl-plans"></div>
          </section>
          <section class="jt-sec">
            ${secHead('fa-calendar-days', 'Payment schedule', 'What the customer pays and when, for the chosen plan.')}
            <div id="isl-schedule"></div>
          </section>
          <section class="jt-sec" id="isl-cust-sec">
            ${secHead('fa-user', '2. Customer', 'Who is buying. Installments are always linked to a customer.')}
            <div id="isl-customer"></div>
          </section>
          <section class="jt-sec" id="isl-details-sec" style="display:none">
            ${secHead('fa-id-card', '3. Customer details', 'Asked for this product. Fields marked * are required.')}
            <div id="isl-details"></div>
          </section>
          <section class="jt-sec">
            ${secHead('fa-note-sticky', 'Notes', 'Optional. Shown on the plan.')}
            <textarea id="isl-notes" class="svc-form-input svc-form-textarea" rows="2" maxlength="1000" style="height:auto;padding:8px 11px" placeholder="e.g. Customer will pay on the 5th of every month"></textarea>
          </section>
        </div>
        <aside class="isl-col isl-summary" id="isl-summary"></aside>
      </div>
      <div class="po-aim-footer mac-footer jt-footer">
        <label class="ji-print"><input type="checkbox" id="isl-print" checked> Print the installment agreement</label>
        <button type="button" class="po-btn-ghost" data-mac-cancel>Cancel</button>
        <button type="button" class="po-btn-primary" id="isl-complete"><i class="fa fa-check"></i> Complete sale</button>
      </div>`, 'jt-window isl-window', { onClose: () => { I.sale = null; } });

    $('#isl-notes').addEventListener('input', e => { S.notes = e.target.value; });
    $('#isl-complete').addEventListener('click', complete);
    renderProduct();
    renderPlans();
    renderSchedule();
    renderCustomer();
    renderSummary();
    wireDetails();

    // Full product details + the details form, in parallel
    const cfg = settings.customer_details || {};
    const [detailRes, layout] = await Promise.all([
      API.product(p.id).catch(() => null),
      loadLayout(cfg),
    ]);
    if (I.sale !== S) return;
    S.detail = detailRes?.status === 200 ? (detailRes.body?.data || null) : null;
    S.layout = layout.sections;
    S.layoutError = layout.error;
    S.layout.forEach(sec => {
      const min = sec.repeat ? Math.max(1, Number(sec.min) || 0) : 1;
      S.entries[sec.id] = Array.from({ length: min }, () => ({}));
    });
    if (S.customer) prefillFromCustomer(S.customer);
    renderProduct();
    renderDetails();
  }

  async function loadLayout(cfg) {
    if (!cfg?.enabled) return { sections: [], error: '' };
    if (cfg.source === 'fields') {
      return {
        sections: [{
          id: 'details', title: 'Customer details', repeat: false, min: 1, max: 1,
          fields: (cfg.fields || []).map(f => ({ ...f, width: ['textarea', 'file'].includes(f.type) ? 'full' : 'half' })),
        }],
        error: '',
      };
    }
    const res = await API.customForm(cfg.form_id).catch(() => null);
    if (res?.status !== 200 || !res.body?.data) {
      return { sections: [], error: 'The customer details form set on this product could not be loaded. Pick another form in the product\'s Installment tab.' };
    }
    return { sections: (res.body.data.sections || []).filter(s => s && s.id), error: '' };
  }

  // ── Product panel ─────────────────────────────────────────────────────────
  function renderProduct() {
    const S = I.sale;
    const box = $('#isl-product');
    if (!S || !box) return;
    const p = S.p;
    const d = S.detail || {};
    const images = [...new Set([...(d.images || []).map(x => x?.url).filter(Boolean), p.image_url].filter(Boolean))];
    const img = images[S.imgIdx] || images[0];
    const kv = [
      ['Brand', d.brand?.name], ['Category', d.category?.name || p.category_name], ['Model', d.model_no],
      ['Size', d.size], ['Made in', d.origin_country],
      ['Warranty', (d.has_warranty ?? p.has_warranty) ? (d.warranty_duration || p.warranty_duration || 'Yes') : null],
      ['In stock', d.total_stock != null ? `${Number(d.total_stock)}${d.unit_name ? ' ' + d.unit_name : ''}` : (p.stock_quantity != null ? String(Number(p.stock_quantity)) : null)],
    ].filter(([, v]) => v !== null && v !== undefined && v !== '');

    box.innerHTML = `
      <div class="isl-prod-img">${img ? `<img src="${esc(img)}" alt="">` : '<i class="fa fa-box-open"></i>'}</div>
      ${images.length > 1 ? `<div class="isl-thumbs">${images.map((u, i) => `<button type="button" data-img="${i}" class="${u === img ? 'active' : ''}"><img src="${esc(u)}" alt=""></button>`).join('')}</div>` : ''}
      <div>
        <div class="isl-prod-name">${esc(p.name)}</div>
        ${p.sku ? `<div class="isl-prod-sku">SKU ${esc(p.sku)}</div>` : ''}
      </div>
      <div class="isl-prod-price">${money(S.price)}<small>Cash price, no discounts on installments</small></div>
      ${kv.length ? `<dl class="isl-kv">${kv.map(([k, v]) => `<dt>${esc(k)}</dt><dd>${esc(v)}</dd>`).join('')}</dl>` : ''}
      ${d.description ? `<div><div class="isl-prod-desc-title">About this product</div><div class="isl-prod-desc">${esc(d.description)}</div></div>` : ''}
      ${!S.detail ? '<div class="isl-loading"><i class="fa fa-spinner fa-spin"></i> Loading details…</div>' : ''}`;
    box.querySelectorAll('[data-img]').forEach(b => b.addEventListener('click', () => { S.imgIdx = Number(b.dataset.img); renderProduct(); }));
  }

  // ── Plans + schedule ──────────────────────────────────────────────────────
  function renderPlans() {
    const S = I.sale;
    const box = $('#isl-plans');
    if (!S || !box) return;
    const u = unit(S.settings.frequency);
    box.innerHTML = S.plans.map(n => {
      const sc = schedule(S.price, S.settings, n);
      const last = sc.rows[sc.rows.length - 1]?.amount;
      return `<button type="button" class="isl-plan${n === S.n ? ' active' : ''}" data-n="${n}">
        <i class="fa fa-circle-check isl-plan-check"></i>
        <span class="isl-plan-len">${planLabel(n, S.settings.frequency)}</span>
        <span class="isl-plan-per">${money(sc.per_installment)}</span>
        <small>a ${u.per}${last !== sc.per_installment && n > 1 ? `, last ${money(last)}` : ''}</small>
        <span class="isl-plan-meta">
          ${sc.down_payment > 0 ? `<span>Down payment <b>${money(sc.down_payment)}</b></span>` : '<span>No down payment</span>'}
          <span>${sc.total_interest > 0 ? `Interest <b>${money(sc.total_interest)}</b>` : 'No interest'}</span>
          <span>Total <b>${money(sc.total_payable)}</b></span>
        </span>
      </button>`;
    }).join('');
    box.querySelectorAll('.isl-plan').forEach(b => b.addEventListener('click', () => {
      S.n = Number(b.dataset.n);
      renderPlans();
      renderSchedule();
      renderSummary();
    }));
  }

  function renderSchedule() {
    const S = I.sale;
    const box = $('#isl-schedule');
    if (!S || !box) return;
    const sc = schedule(S.price, S.settings, S.n);
    const dates = dueDates(new Date(), S.settings.frequency, S.n);
    const hasInterest = sc.total_interest > 0;
    box.innerHTML = `
      <div class="isl-tbl-wrap">
        <table class="isl-tbl">
          <thead><tr>
            <th>#</th><th>Due date</th>
            ${hasInterest ? '<th class="r">Price part</th><th class="r">Interest</th>' : ''}
            <th class="r">Amount</th><th class="r">Balance after</th>
          </tr></thead>
          <tbody>
            ${sc.down_payment > 0 ? `<tr class="isl-row-down">
              <td><i class="fa fa-hand-holding-dollar"></i></td><td><b>Today</b> <span class="isl-muted">down payment</span></td>
              ${hasInterest ? `<td class="r">${money(sc.down_payment)}</td><td class="r">-</td>` : ''}
              <td class="r"><b>${money(sc.down_payment)}</b></td><td class="r">${money(sc.total_payable - sc.down_payment)}</td>
            </tr>` : ''}
            ${sc.rows.map((r, i) => `<tr>
              <td>${r.no}</td><td>${fmtDate(dates[i])}</td>
              ${hasInterest ? `<td class="r">${money(r.principal)}</td><td class="r">${money(r.interest)}</td>` : ''}
              <td class="r"><b>${money(r.amount)}</b></td><td class="r">${money(r.balance)}</td>
            </tr>`).join('')}
          </tbody>
        </table>
      </div>
      <div class="job-help">Paying more than one installment at a time is fine: the extra goes to the next installments.</div>`;
  }

  // ── Summary + down payment ────────────────────────────────────────────────
  function renderSummary() {
    const S = I.sale;
    const box = $('#isl-summary');
    if (!S || !box) return;
    const sc = schedule(S.price, S.settings, S.n);
    const u = unit(S.settings.frequency);
    const dates = dueDates(new Date(), S.settings.frequency, S.n);
    const down = sc.down_payment;

    box.innerHTML = `
      <div class="isl-sum-title">Summary</div>
      <div class="isl-sum-big">
        <span>${esc(planLabel(S.n, S.settings.frequency))} · ${u.every.toLowerCase()}</span>
        <b>${money(sc.per_installment)}</b>
        <small>a ${u.per}, ${S.n} payment${S.n === 1 ? '' : 's'}</small>
      </div>
      <div class="isl-sum-rows">
        <div class="isl-sum-row"><span>Price</span><b>${money(sc.price)}</b></div>
        <div class="isl-sum-row"><span>Down payment</span><b>${down > 0 ? money(down) : '-'}</b></div>
        <div class="isl-sum-row"><span>Paid over time</span><b>${money(sc.financed)}</b></div>
        <div class="isl-sum-row"><span>Interest</span><b>${sc.total_interest > 0 ? money(sc.total_interest) : '-'}</b></div>
        <div class="isl-sum-row total"><span>Total to pay</span><b>${money(sc.total_payable)}</b></div>
        <div class="isl-sum-row"><span>First payment</span><b>${fmtDate(dates[0])}</b></div>
        <div class="isl-sum-row"><span>Last payment</span><b>${fmtDate(dates[dates.length - 1])}</b></div>
      </div>
      ${down > 0 ? `
      <div class="isl-paynow">
        <div class="isl-paynow-head"><span>Pay now</span><b>${money(down)}</b></div>
        <div class="job-seg" id="isl-method">
          <button type="button" data-m="cash" class="${S.method === 'cash' ? 'active' : ''}"><i class="fa fa-money-bill-wave"></i> Cash</button>
          <button type="button" data-m="card" class="${S.method === 'card' ? 'active' : ''}"><i class="fa fa-credit-card"></i> Card</button>
        </div>
        ${S.method === 'cash' ? `
        <div class="svc-form-group">
          <label class="svc-form-label">Amount received</label>
          <input type="number" min="0" step="0.01" id="isl-tendered" class="svc-form-input" value="${esc(S.tendered)}" placeholder="${r2(down).toFixed(2)}">
        </div>
        <div class="isl-change" id="isl-change"></div>` : ''}
      </div>` : '<div class="isl-nothing-now"><i class="fa fa-circle-info"></i> No down payment on this product. Nothing to pay today.</div>'}
      <div class="isl-rules">
        <span><i class="fa fa-ban"></i> No discounts on installment sales.</span>
        <span><i class="fa fa-layer-group"></i> Extra paid later goes to the next installments.</span>
      </div>`;

    box.querySelectorAll('#isl-method [data-m]').forEach(b => b.addEventListener('click', () => { S.method = b.dataset.m; renderSummary(); }));
    const t = $('#isl-tendered');
    if (t) {
      t.addEventListener('input', () => { S.tendered = t.value; syncChange(); });
      t.addEventListener('keydown', e => { if (e.key === 'Enter') complete(); });
      syncChange();
    }
  }

  function syncChange() {
    const S = I.sale;
    const el = $('#isl-change');
    if (!S || !el) return;
    const down = schedule(S.price, S.settings, S.n).down_payment;
    const tendered = numOrNull(S.tendered) ?? down;
    const change = r2(tendered - down);
    el.classList.toggle('bad', change < 0);
    el.innerHTML = change < 0
      ? `<span>Still needed</span><b>${money(-change)}</b>`
      : `<span>Change</span><b>${money(change)}</b>`;
  }

  // ── Customer ──────────────────────────────────────────────────────────────
  function renderCustomer() {
    const S = I.sale;
    const box = $('#isl-customer');
    if (!S || !box) return;
    const c = S.customer;
    if (c) {
      box.innerHTML = `
        <div class="isl-cust-card">
          <i class="fa fa-user"></i>
          <div><b>${esc(c.name)}</b><small>${[c.phone, c.email].filter(Boolean).map(esc).join(' · ') || 'No phone'}</small></div>
          <button type="button" class="po-btn-ghost" id="isl-cust-change"><i class="fa fa-arrows-rotate"></i> Change</button>
        </div>`;
      $('#isl-cust-change').addEventListener('click', () => { S.customer = null; renderCustomer(); $('#isl-cust-q')?.focus(); });
      return;
    }
    box.innerHTML = `
      <div class="job-cust-wrap">
        <div class="ji-cust-search">
          <input type="text" id="isl-cust-q" class="svc-form-input" placeholder="Search customer by name or phone…" autocomplete="off">
          <button type="button" class="ji-link-btn" id="isl-cust-new"><i class="fa fa-user-plus"></i> New customer</button>
        </div>
        <div class="job-cust-results" id="isl-cust-results" style="display:none"></div>
      </div>`;
    const input = $('#isl-cust-q');
    const results = $('#isl-cust-results');
    let timer = null;
    input.addEventListener('input', () => {
      clearTimeout(timer);
      const q = input.value.trim();
      if (q.length < 2) { results.style.display = 'none'; return; }
      timer = setTimeout(async () => {
        const res = await API.customers(q, 1);
        const list = (res.status === 200 ? (res.body?.data || []) : []).filter(c => Number(c.id) > 0).slice(0, 8);
        results.innerHTML = list.length
          ? list.map(c => `<div class="job-cust-item" data-id="${c.id}"><b>${esc(c.name)}</b><span>${esc(c.phone || '')}</span></div>`).join('')
          : `<div class="job-cust-item" data-none><span><i class="fa fa-user-plus"></i> No customer found. Click to add "${esc(q)}" as a new customer.</span></div>`;
        results.style.display = '';
        results.querySelectorAll('[data-id]').forEach(row => row.addEventListener('mousedown', () => {
          const c = list.find(x => x.id === Number(row.dataset.id));
          if (c) pickCustomer(c);
        }));
        results.querySelector('[data-none]')?.addEventListener('mousedown', () => openNewCustomer(q));
      }, 300);
    });
    input.addEventListener('blur', () => setTimeout(() => { results.style.display = 'none'; }, 200));
    $('#isl-cust-new').addEventListener('click', () => openNewCustomer(input.value.trim()));
  }

  function pickCustomer(c) {
    const S = I.sale;
    if (!S) return;
    S.customer = c;
    renderCustomer();
    prefillFromCustomer(c);
    renderDetails();
  }

  async function openNewCustomer(prefill = '') {
    const sRes = await API.settingsGet().catch(() => null);
    const s = sRes?.body?.data || {};
    const req = { phone: !!s.customer_require_phone, email: !!s.customer_require_email, address: !!s.customer_require_address };
    const isPhone = /^[\d\s+()-]+$/.test(prefill);
    const star = '<span class="job-req">*</span>';
    const opt = '<span class="job-sub">(optional)</span>';

    macModal('isl-newcust-modal', `
      ${titlebar('fa-user-plus', 'New customer', 'Saved to your customers list', { zoom: false })}
      <div class="mac-scroll" style="padding:16px 18px;display:flex;flex-direction:column;gap:12px">
        <div class="svc-form-alert" id="isl-nc-alert" style="display:none"></div>
        <div class="svc-form-group"><label class="svc-form-label">Name ${star}</label>
          <input type="text" id="isl-nc-name" class="svc-form-input" maxlength="150" value="${isPhone ? '' : esc(prefill)}"></div>
        <div class="svc-form-group"><label class="svc-form-label">Phone ${req.phone ? star : opt}</label>
          <input type="text" id="isl-nc-phone" class="svc-form-input" maxlength="40" value="${isPhone ? esc(prefill) : ''}"></div>
        <div class="svc-form-group"><label class="svc-form-label">Email ${req.email ? star : opt}</label>
          <input type="email" id="isl-nc-email" class="svc-form-input" maxlength="191"></div>
        <div class="svc-form-group"><label class="svc-form-label">Address ${req.address ? star : opt}</label>
          <input type="text" id="isl-nc-address" class="svc-form-input" maxlength="255"></div>
      </div>
      <div class="po-aim-footer mac-footer jt-footer">
        <button type="button" class="po-btn-ghost" data-mac-cancel>Cancel</button>
        <button type="button" class="po-btn-primary" id="isl-nc-save"><i class="fa fa-check"></i> Save customer</button>
      </div>`, 'jt-window', {});
    const win = $('#isl-newcust-modal .mac-window');
    win.style.width = '460px';
    win.style.height = 'auto';

    const save = async () => {
      const alertEl = $('#isl-nc-alert');
      const name = $('#isl-nc-name').value.trim();
      const phone = $('#isl-nc-phone').value.trim();
      const email = $('#isl-nc-email').value.trim();
      const address = $('#isl-nc-address').value.trim();
      if (!name) { showAlert(alertEl, 'Enter the customer name.'); return; }
      if (req.phone && !phone) { showAlert(alertEl, 'Enter the phone number.'); return; }
      if (req.email && !email) { showAlert(alertEl, 'Enter the email address.'); return; }
      if (email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) { showAlert(alertEl, 'Enter a valid email address.'); return; }
      if (req.address && !address) { showAlert(alertEl, 'Enter the address.'); return; }
      const btn = $('#isl-nc-save');
      btn.disabled = true;
      const res = await API.createCustomer({ name, phone: phone || null, email: email || null, address: address || null, customer_type: 'retail' });
      btn.disabled = false;
      const c = res.body?.data;
      if ((res.status !== 201 && res.status !== 200) || !c) { showAlert(alertEl, firstError(res, 'Could not save the customer.')); return; }
      if (!(Number(c.id) > 0)) { showAlert(alertEl, 'The customer was saved offline. Installment sales need the internet - try again when you are back online.'); return; }
      closeModal('isl-newcust-modal');
      pickCustomer(c);
    };
    $('#isl-nc-save').addEventListener('click', save);
    $$('#isl-newcust-modal input').forEach(i => i.addEventListener('keydown', e => { if (e.key === 'Enter') save(); }));
    setTimeout(() => (isPhone ? $('#isl-nc-name') : prefill ? $('#isl-nc-phone') : $('#isl-nc-name'))?.focus(), 40);
  }

  /** Fills empty name / phone / email / address fields of the first section from the customer. */
  function prefillFromCustomer(c) {
    const S = I.sale;
    const sec = S?.layout?.[0];
    if (!sec) return;
    const entry = S.entries[sec.id]?.[0];
    if (!entry) return;
    for (const f of sec.fields || []) {
      if (entry[f.key] !== undefined && entry[f.key] !== '') continue;
      const k = `${f.key} ${f.label}`.toLowerCase();
      let v = null;
      if (/guarantor|father|mother|spouse|company|employer|business/.test(k)) continue;
      if (f.type === 'phone' || /phone|mobile|contact/.test(k)) v = c.phone;
      else if (f.type === 'email' || /e-?mail/.test(k)) v = c.email;
      else if (/address/.test(k) && ['text', 'textarea'].includes(f.type)) v = c.address;
      else if (/name/.test(k) && f.type === 'text') v = c.name;
      if (v) entry[f.key] = v;
    }
  }

  // ── Customer details form ─────────────────────────────────────────────────
  function fieldHtml(sec, i, f, value) {
    const width = f.type === 'heading' ? 'w-full' : `w-${['full', 'half', 'third'].includes(f.width) ? f.width : 'half'}`;
    if (f.type === 'heading') return `<div class="isl-dhead">${esc(f.label)}</div>`;
    const attrs = `data-sec="${esc(sec.id)}" data-i="${i}" data-key="${esc(f.key)}"`;
    const label = `<label class="svc-form-label">${esc(f.label)}${f.required ? ' <span class="job-req">*</span>' : ''}</label>`;
    const help = f.help ? `<div class="job-help">${esc(f.help)}</div>` : '';
    const ph = f.placeholder ? ` placeholder="${esc(f.placeholder)}"` : '';
    const v = value ?? '';
    let input;
    switch (f.type) {
      case 'textarea':
        input = `<textarea class="svc-form-input isl-df" ${attrs} rows="2" style="height:auto;padding:8px 11px"${ph}>${esc(v)}</textarea>`;
        break;
      case 'select':
        input = `<select class="svc-form-input isl-df" ${attrs}><option value="">Select…</option>${(f.options || []).map(o => `<option${o === v ? ' selected' : ''}>${esc(o)}</option>`).join('')}</select>`;
        break;
      case 'radio':
        input = `<div class="isl-pills">${(f.options || []).map(o => `<label><input type="radio" class="isl-df" name="isl_${esc(sec.id)}_${i}_${esc(f.key)}" ${attrs} value="${esc(o)}"${o === v ? ' checked' : ''}> ${esc(o)}</label>`).join('')}</div>`;
        break;
      case 'checkbox': {
        const list = Array.isArray(v) ? v : [];
        input = `<div class="isl-pills">${(f.options || []).map(o => `<label><input type="checkbox" class="isl-df isl-df-multi" ${attrs} value="${esc(o)}"${list.includes(o) ? ' checked' : ''}> ${esc(o)}</label>`).join('')}</div>`;
        break;
      }
      case 'yesno':
        input = `<div class="job-seg" style="width:auto;display:inline-flex">${['Yes', 'No'].map(o => `<button type="button" class="${v === o ? 'active' : ''}" data-yesno="${o}" ${attrs}>${o}</button>`).join('')}</div>`;
        break;
      case 'file':
      case 'id_copy':
      case 'signature': {
        const files = Array.isArray(v) ? v : (v ? [v] : []);
        const hint = f.type === 'id_copy' ? 'Front and back' : f.type === 'signature' ? 'Photo of the signature' : '';
        input = `<div class="isl-files">
          ${files.map((u, n) => `<span class="isl-file">${/\.(png|jpe?g|gif|webp|bmp)(\?|$)/i.test(u) ? `<img src="${esc(u)}" alt="">` : '<span class="isl-file-ic"><i class="fa fa-file"></i></span>'}<span>${esc(decodeURIComponent(u.split('/').pop().split('?')[0]))}</span><button type="button" title="Remove" data-rmfile="${n}" ${attrs}><i class="fa fa-xmark"></i></button></span>`).join('')}
          ${files.length < 10 ? `<button type="button" class="isl-upload-btn" data-upload="${esc(f.type)}" data-accept="${esc(f.accept || (f.type === 'file' ? 'any' : 'image'))}" ${attrs}><i class="fa fa-arrow-up-from-bracket"></i> ${files.length ? 'Add file' : 'Upload'}${hint ? ` <span class="isl-muted">(${hint})</span>` : ''}</button>` : ''}
        </div>`;
        break;
      }
      default: {
        const type = f.type === 'email' ? 'email' : f.type === 'date' ? 'date' : ['number', 'amount'].includes(f.type) ? 'number' : f.type === 'phone' ? 'tel' : 'text';
        input = `<input type="${type}" class="svc-form-input isl-df" ${attrs} value="${esc(v)}"${type === 'number' ? ' step="any"' : ''}${ph}>`;
      }
    }
    return `<div class="svc-form-group ${width}">${label}${input}${help}</div>`;
  }

  function renderDetails() {
    const S = I.sale;
    const sec = $('#isl-details-sec');
    const box = $('#isl-details');
    if (!S || !box) return;
    if (S.layoutError) {
      sec.style.display = '';
      box.innerHTML = `<div class="job-banner warn"><i class="fa fa-triangle-exclamation"></i> ${esc(S.layoutError)}</div>`;
      return;
    }
    if (!S.layout?.length) { sec.style.display = S.layout ? 'none' : ''; box.innerHTML = S.layout ? '' : '<div class="isl-loading"><i class="fa fa-spinner fa-spin"></i> Loading the form…</div>'; return; }
    sec.style.display = '';
    box.innerHTML = S.layout.map(s => {
      const entries = S.entries[s.id] || [];
      const min = s.repeat ? Math.max(0, Number(s.min) || 0) : 1;
      const max = s.repeat ? Math.max(min, Number(s.max) || 1) : 1;
      return `<div class="isl-dsec">
        ${S.layout.length > 1 || s.repeat ? `<div class="isl-dsec-title">${esc(s.title)}</div>` : ''}
        ${s.description ? `<div class="job-help" style="margin-top:-6px">${esc(s.description)}</div>` : ''}
        ${entries.map((entry, i) => `
          <div class="isl-dentry${s.repeat ? ' repeat' : ''}">
            ${s.repeat ? `<div class="isl-dentry-head"><span>${esc(s.title)} ${i + 1}</span>${entries.length > Math.max(1, min) ? `<button type="button" class="po-btn-ghost" data-del-entry="${i}" data-sec="${esc(s.id)}"><i class="fa fa-trash"></i> Remove</button>` : ''}</div>` : ''}
            <div class="isl-dgrid">${(s.fields || []).map(f => fieldHtml(s, i, f, entry[f.key])).join('')}</div>
          </div>`).join('')}
        ${s.repeat && entries.length < max ? `<div><button type="button" class="po-btn-ghost" data-add-entry="${esc(s.id)}"><i class="fa fa-plus"></i> ${esc(s.add_label || 'Add another')}</button></div>` : ''}
      </div>`;
    }).join('');
  }

  function entryOf(el) {
    const S = I.sale;
    const list = S?.entries[el.dataset.sec];
    return list ? list[Number(el.dataset.i)] : null;
  }

  function wireDetails() {
    const box = $('#isl-details');
    const onChange = e => {
      const el = e.target.closest('.isl-df');
      if (!el) return;
      const entry = entryOf(el);
      if (!entry) return;
      if (el.classList.contains('isl-df-multi')) {
        entry[el.dataset.key] = [...box.querySelectorAll(`.isl-df-multi[data-sec="${CSS.escape(el.dataset.sec)}"][data-i="${el.dataset.i}"][data-key="${CSS.escape(el.dataset.key)}"]:checked`)].map(x => x.value);
      } else {
        entry[el.dataset.key] = el.value;
      }
    };
    box.addEventListener('input', onChange);
    box.addEventListener('change', onChange);
    box.addEventListener('click', async e => {
      const S = I.sale;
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
    if (!api?.showOpenDialog || !api?.apiUpload) { toast('File upload is not available here.', 'error'); return; }
    const accept = btn.dataset.accept;
    const filters = accept === 'image' ? [{ name: 'Images', extensions: ['png', 'jpg', 'jpeg', 'webp', 'gif'] }]
      : accept === 'document' ? [{ name: 'Documents', extensions: ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'txt'] }]
      : [{ name: 'Images and documents', extensions: ['png', 'jpg', 'jpeg', 'webp', 'gif', 'pdf', 'doc', 'docx'] }];
    const pick = await api.showOpenDialog({ title: 'Choose a file', filters, properties: ['openFile', 'multiSelections'] });
    if (pick?.canceled || !pick?.filePaths?.length) return;
    const entry = entryOf(btn);
    if (!entry) return;
    const key = btn.dataset.key;
    btn.disabled = true;
    btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Uploading…';
    for (const path of pick.filePaths.slice(0, 10)) {
      const res = await api.apiUpload(API.fileManagerUploadPath(), path);
      if (res?.status === 201 && res.body?.data?.length) {
        const list = Array.isArray(entry[key]) ? entry[key] : (entry[key] ? [entry[key]] : []);
        list.push(res.body.data[0].url);
        entry[key] = list.slice(0, 10);
      } else {
        toast(!res || res.status === 0 || res.offline
          ? 'No internet connection. Files such as NIC copies need the internet to upload.'
          : firstError(res, 'Upload failed.'), 'error');
        break;
      }
    }
    renderDetails();
  }

  /** Same rules as PosInstallmentService::customerDetails(). */
  function detailsMissing() {
    const S = I.sale;
    const filled = v => Array.isArray(v) ? v.some(filled) : String(v ?? '').trim() !== '';
    const missing = [];
    for (const s of S.layout || []) {
      const min = s.repeat ? Math.max(0, Number(s.min) || 0) : 1;
      let entries = S.entries[s.id] || [];
      if (s.repeat) entries = entries.filter(e => Object.values(e).some(filled));
      else if (!entries.length) entries = [{}];
      if (entries.length < min) missing.push(`${s.title} (${min} needed)`);
      entries.forEach((e, n) => (s.fields || []).forEach(f => {
        if (f.type === 'heading' || !f.required || ['yesno', 'checkbox'].includes(f.type)) return;
        if (!filled(e[f.key])) missing.push(`${s.repeat ? `${s.title} ${n + 1} - ` : ''}${f.label}`);
      }));
    }
    return missing;
  }

  function detailsPayload() {
    const S = I.sale;
    if (!S.layout?.length) return null;
    const filled = v => Array.isArray(v) ? v.some(filled) : String(v ?? '').trim() !== '';
    return {
      sections: S.layout.map(s => ({
        id: s.id,
        entries: (S.entries[s.id] || []).filter(e => !s.repeat || Object.values(e).some(filled)),
      })),
    };
  }

  /** The plan as shown in this window, with the answers labelled the way the server keeps them. */
  function offlinePreview(sc) {
    const S = I.sale;
    const dates = dueDates(new Date(), S.settings.frequency, S.n);
    const c = S.customer || {};
    const cfg = S.settings.customer_details || {};
    const payload = detailsPayload();
    const sections = (S.layout || []).map(sec => {
      const posted = (payload?.sections || []).find(x => x.id === sec.id);
      return {
        id: sec.id, title: sec.title || 'Details', repeat: !!sec.repeat,
        entries: (posted?.entries || []).map(e => (sec.fields || [])
          .filter(f => f.type !== 'heading' && f.key)
          .map(f => ({ key: f.key, label: f.label || f.key, type: f.type || 'text', value: e[f.key] ?? null }))),
      };
    });
    return {
      price: S.price,
      down_payment: sc.down_payment,
      financed: sc.financed,
      total_interest: sc.total_interest,
      total_payable: sc.total_payable,
      per_installment: sc.per_installment,
      frequency: S.settings.frequency || 'monthly',
      rows: sc.rows.map((r, i) => ({ no: r.no, principal: r.principal, interest: r.interest, amount: r.amount, due_date: dates[i] })),
      product: { name: S.p.name || '', sku: S.p.sku ?? null, image_url: S.p.image_url ?? null },
      customer: { id: c.id, name: c.name || '', phone: c.phone ?? null, email: c.email ?? null, address: c.address ?? null },
      settings: S.settings,
      customer_details: sections.length ? { source: cfg.source === 'fields' ? 'fields' : 'form', form_id: cfg.source === 'fields' ? null : (cfg.form_id ?? null), form_name: null, sections } : null,
    };
  }

  // ── Complete ──────────────────────────────────────────────────────────────
  async function complete() {
    const S = I.sale;
    if (!S || S.busy) return;
    const alertEl = $('#isl-alert');
    alertEl.style.display = 'none';
    const fail = (msg, target) => {
      showAlert(alertEl, msg);
      (target || alertEl).scrollIntoView({ behavior: 'smooth', block: 'center' });
    };

    if (S.layout === null) return fail('Still loading the product details. Try again in a moment.');
    if (S.layoutError) return fail(S.layoutError);
    if (!S.customer) return fail('Pick the customer who is buying.', $('#isl-cust-sec'));
    const missing = detailsMissing();
    if (missing.length) return fail(`Fill in: ${missing.slice(0, 8).join(', ')}${missing.length > 8 ? ' and more' : ''}.`, $('#isl-details-sec'));

    const sc = schedule(S.price, S.settings, S.n);
    let tendered = null;
    if (sc.down_payment > 0 && S.method === 'cash') {
      tendered = numOrNull(S.tendered) ?? sc.down_payment;
      if (tendered + 0.005 < sc.down_payment) return fail(`Amount received must be at least the down payment (${money(sc.down_payment)}).`);
    }

    const btn = $('#isl-complete');
    S.busy = true;
    btn.disabled = true;
    btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Saving…';
    const res = await API.installmentSell({
      product_id: S.p.id,
      installments: S.n,
      pos_customer_id: S.customer.id,
      payment_method: sc.down_payment > 0 ? S.method : 'cash',
      amount_tendered: tendered,
      expected_price: S.price,
      customer_details: detailsPayload(),
      notes: S.notes.trim() || null,
      branch_id: state.config?.branch_id ?? null,
      pos_counter_id: state.posCounterId ?? null,
      client_uuid: S.uuid,
      // Offline mode only (offline.js keeps it on this PC, never uploads it):
      // the plan as this window worked it out, shown until the server has it.
      offline_preview: offlinePreview(sc),
    }).catch(() => ({ status: 0 }));
    if (I.sale !== S) return;
    S.busy = false;
    btn.disabled = false;
    btn.innerHTML = '<i class="fa fa-check"></i> Complete sale';

    if (res.status === 0) return fail('No internet connection and this PC has no offline copy yet - nothing was saved.');
    if (res.status !== 201 && res.status !== 200) {
      const priceErr = res.body?.errors?.expected_price;
      const m = priceErr && String(Array.isArray(priceErr) ? priceErr[0] : priceErr).match(/is now ([\d,]+\.\d{2})/);
      if (m) {
        // Price changed since the catalog loaded: show the new amounts before selling
        S.price = r2(parseFloat(m[1].replace(/,/g, '')));
        renderProduct();
        renderPlans();
        renderSchedule();
        renderSummary();
        return fail(`The price is now ${money(S.price)}. The plans below show the new amounts - check them with the customer, then press Complete sale again.`);
      }
      return fail(firstError(res, 'Could not save the installment sale.'));
    }

    const plan = res.body?.data;
    const print = $('#isl-print')?.checked;
    closeModal('isl-sale-modal');
    if (res.offline) toast(`No internet - sale ${plan?.plan_number || ''} saved on this PC. It uploads when the internet is back.`, 'info');
    if (typeof loadProducts === 'function' && state.posMode === 'products') loadProducts(state.searchQuery, state.activeCategory);
    window.dispatchEvent(new CustomEvent('installments:changed'));
    if (plan) {
      showDone(plan);
      if (print) printAgreement(plan);
    }
  }

  // Short confirmation after the sale. The full plan view (POS → Installments)
  // replaces this when available.
  function showDone(plan) {
    if (window.InstallmentSale.openDetail) { window.InstallmentSale.openDetail(plan.id, { done: true, plan }); return; }
    const u = unit(plan.frequency);
    const el = macModal('isl-done-modal', `
      ${titlebar('fa-circle-check', `Sale complete · ${esc(plan.plan_number)}`, `${esc(plan.customer?.name || '')} · ${esc(plan.product?.name || '')}`, { zoom: false })}
      <div style="padding:18px;display:flex;flex-direction:column;gap:12px">
        <div class="job-banner"><i class="fa fa-circle-check"></i> Saved on bill ${esc(plan.sale?.sale_number || '')}.${Number(plan.down_payment) > 0 ? ` Down payment ${money(plan.down_payment)} received.` : ''}</div>
        <div class="isl-sum-rows">
          <div class="isl-sum-row"><span>Plan</span><b>${esc(planLabel(plan.installments, plan.frequency))}</b></div>
          <div class="isl-sum-row"><span>Per ${u.per}</span><b>${money(plan.per_installment)}</b></div>
          <div class="isl-sum-row"><span>First payment</span><b>${fmtDate(plan.first_due_date)}</b></div>
          <div class="isl-sum-row total"><span>Balance</span><b>${money(plan.balance)}</b></div>
        </div>
      </div>
      <div class="po-aim-footer mac-footer jt-footer">
        <button type="button" class="po-btn-ghost" id="isl-done-print"><i class="fa fa-print"></i> Print agreement</button>
        <button type="button" class="po-btn-primary" data-mac-cancel>Done</button>
      </div>`, 'jt-window');
    const win = el.querySelector('.mac-window');
    win.style.width = '480px';
    win.style.height = 'auto';
    $('#isl-done-print').addEventListener('click', () => printAgreement(plan));
  }

  // ══ Printing ═══════════════════════════════════════════════════════════════
  function barcodeSvg(text) {
    try {
      if (typeof JsBarcode !== 'function') return '';
      const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
      JsBarcode(svg, text, { format: 'CODE128', width: 1.6, height: 40, displayValue: false, margin: 0 });
      svg.setAttribute('style', 'display:block;margin:4px auto 0;max-width:100%');
      return svg.outerHTML;
    } catch (_) {
      return '';
    }
  }

  function rcptHead() {
    const s = state.receiptSettings || {};
    const bizName = s.show_business_name !== false ? (state._bizName || '') : '';
    const addr = s.show_business_address && s.receipt_address_line
      ? s.receipt_address_line.split('\n').map(l => `<div class="rcpt-biz-sub">${esc(l)}</div>`).join('') : '';
    const logoGap = typeof _rcptLogoGap === 'function' ? _rcptLogoGap(s) : 2;
    const logoScale = (typeof _rcptLogoSize === 'function' ? _rcptLogoSize(s) : 100) / 100;
    return `
      ${s.receipt_logo_url ? `<div class="rcpt-logo-wrap" style="margin-bottom:${logoGap}mm;--rcpt-logo-scale:${logoScale}"><img class="rcpt-logo-img" src="${esc(s.receipt_logo_url)}" alt=""></div>` : ''}
      ${bizName ? `<div class="rcpt-biz-name">${esc(bizName)}</div>` : ''}
      ${addr}
      ${s.receipt_header ? `<div class="rcpt-biz-sub">${esc(s.receipt_header)}</div>` : ''}`;
  }

  function escposBase(footer) {
    const s = state.receiptSettings || {};
    return {
      businessName: s.show_business_name !== false ? (state._bizName || '') : '',
      logoUrl: s.receipt_logo_url || '',
      logoGap: typeof _rcptLogoGap === 'function' ? _rcptLogoGap(s) : 2,
      logoSize: typeof _rcptLogoSize === 'function' ? _rcptLogoSize(s) : 100,
      address: s.show_business_address ? (s.receipt_address_line || '') : '',
      header: s.receipt_header || '',
      footer,
      currency: state.currency || '',
      currencyPosition: typeof currencyPosition === 'function' ? currencyPosition() : 'after',
      ticket: true,
    };
  }

  /** Schedule rows for printing: from the saved plan, or worked out from its settings. */
  function planRows(plan) {
    if (Array.isArray(plan.schedule) && plan.schedule.length) return plan.schedule;
    return [];
  }

  const meta = (l, v) => `<div class="rcpt-meta"><span>${esc(l)}</span><span>${esc(v)}</span></div>`;
  const AGREEMENT_FOOT = 'Please pay each installment on or before its due date. Keep this agreement safe.';

  function agreementInner(plan) {
    const rows = planRows(plan);
    return `
      ${rcptHead()}
      <hr class="rcpt-divider">
      <div style="text-align:center;font-weight:700;font-size:9pt;letter-spacing:.06em">INSTALLMENT AGREEMENT</div>
      <div style="text-align:center;font-weight:700;font-size:15pt;margin:2px 0">${esc(plan.plan_number)}</div>
      ${barcodeSvg(plan.plan_number)}
      <hr class="rcpt-divider">
      ${meta('Date', fmtDate(plan.sale?.sold_at || plan.created_at, true))}
      ${plan.sale?.sale_number ? meta('Bill No.', plan.sale.sale_number) : ''}
      ${meta('Customer', plan.customer?.name || '-')}
      ${plan.customer?.phone ? meta('Phone', plan.customer.phone) : ''}
      ${meta('Product', plan.product?.name || '-')}
      ${plan.product?.sku ? meta('SKU', plan.product.sku) : ''}
      ${meta('Plan', `${planLabel(plan.installments, plan.frequency)} (${unit(plan.frequency).every.toLowerCase()})`)}
      ${plan.sold_by ? meta('Sold by', plan.sold_by) : ''}
      <hr class="rcpt-divider">
      <div class="rcpt-totals">
        <div class="rcpt-total-row"><span>Price</span><span>${formatMoney(plan.price)}</span></div>
        ${Number(plan.interest_total) > 0 ? `<div class="rcpt-total-row"><span>Interest</span><span>${formatMoney(plan.interest_total)}</span></div>` : ''}
        <div class="rcpt-total-row"><span>Total to pay</span><span>${formatMoney(plan.total_payable)}</span></div>
        ${Number(plan.down_payment) > 0 ? `<div class="rcpt-total-row"><span>Down payment paid</span><span>${formatMoney(plan.down_payment)}</span></div>` : ''}
        ${Number(plan.amount_paid) > Number(plan.down_payment) + 0.005 ? `<div class="rcpt-total-row"><span>Paid so far</span><span>${formatMoney(plan.amount_paid)}</span></div>` : ''}
        <div class="rcpt-total-row grand"><span>Balance</span><span>${formatMoney(plan.balance)}</span></div>
      </div>
      ${rows.length ? `
      <hr class="rcpt-divider">
      <div style="text-align:center;font-weight:700;font-size:8.5pt;letter-spacing:.05em;margin-bottom:2px">PAYMENT SCHEDULE</div>
      ${rows.map(r => meta(`${r.no}. ${fmtDate(r.due_date)}${r.status === 'paid' ? ' (paid)' : ''}`, formatMoney(r.amount))).join('')}` : ''}
      ${plan.notes ? `<div class="rcpt-note"><b>Notes:</b> ${esc(plan.notes)}</div>` : ''}
      <div class="rcpt-thank" style="font-size:8.5pt;font-weight:600">${AGREEMENT_FOOT}</div>
      <div style="margin-top:22px;display:flex;justify-content:space-between;gap:12px;font-size:8pt">
        <span style="flex:1;border-top:1px dotted #000;padding-top:3px;text-align:center">Customer signature</span>
        <span style="flex:1;border-top:1px dotted #000;padding-top:3px;text-align:center">Cashier</span>
      </div>`;
  }

  function agreementEscpos(plan) {
    const totals = [['Price', Number(plan.price)]];
    if (Number(plan.interest_total) > 0) totals.push(['Interest', Number(plan.interest_total)]);
    totals.push(['Total to pay', Number(plan.total_payable)]);
    if (Number(plan.down_payment) > 0) totals.push(['Down payment paid', Number(plan.down_payment)]);
    if (Number(plan.amount_paid) > Number(plan.down_payment) + 0.005) totals.push(['Paid so far', Number(plan.amount_paid)]);
    totals.push(['Balance', Number(plan.balance), true]);
    const rows = planRows(plan);
    return {
      ...escposBase(AGREEMENT_FOOT),
      title: 'INSTALLMENT AGREEMENT',
      numberLabel: 'Plan No.:',
      saleNumber: plan.plan_number,
      date: fmtDate(plan.sale?.sold_at || plan.created_at, true),
      customer: plan.customer?.name || '',
      cashier: plan.sold_by || '',
      extraRows: [
        ...(plan.sale?.sale_number ? [['Bill No.', plan.sale.sale_number]] : []),
        ...(plan.customer?.phone ? [['Phone', plan.customer.phone]] : []),
        ['Product', plan.product?.name || '-'],
        ['Plan', planLabel(plan.installments, plan.frequency)],
        ...(rows.length ? [['PAYMENT SCHEDULE', '']] : []),
        ...rows.map(r => [`${r.no}. ${fmtDate(r.due_date)}${r.status === 'paid' ? ' (paid)' : ''}`, formatMoney(r.amount)]),
      ],
      ticketLines: [
        ...(plan.notes ? [`Notes: ${plan.notes}`] : []),
        '',
        'Customer signature: ________________',
      ],
      ticketTotals: totals,
      barcode: plan.plan_number,
    };
  }

  async function printAgreement(plan) {
    // Make sure the schedule is there (lists send plans without it)
    if (!planRows(plan).length && plan.id) {
      const res = await API.installmentPlan(plan.id).catch(() => null);
      if (res?.status === 200 && res.body?.data) plan = res.body.data;
    }
    await printDoc(`Installment agreement · ${plan.plan_number}`, [{ inner: agreementInner(plan), escpos: agreementEscpos(plan) }]);
  }

  // Settings → Printer decides: silent print on → straight to the printer;
  // silent print off (or no printer chosen) → the receipt is shown first.
  async function printDoc(title, docs) {
    const api = window.electronAPI;
    if (!api) return;
    const cfg = await api.getPrinterConfig().catch(() => null);
    if (!cfg?.name || cfg.silent === false) { showPreview(title, docs, cfg); return; }
    await sendDocs(docs, cfg);
  }

  function showPreview(title, docs, cfg) {
    const paper = cfg?.paperWidth === 58 ? '58' : '80';
    let el = document.getElementById('isl-rcpt-modal');
    if (!el) {
      el = document.createElement('div');
      el.id = 'isl-rcpt-modal';
      el.className = 'modal-overlay';
      el.addEventListener('mousedown', e => { if (e.target === el) el.style.display = 'none'; });
    }
    document.body.appendChild(el); // on top of the window that opened it
    el.innerHTML = `<div class="rcpt-shell job-ticket-shell">
      <div class="rcpt-toolbar">
        <span class="rcpt-toolbar-title"><i class="fa fa-receipt"></i> ${esc(title)}</span>
        <div class="rcpt-toolbar-actions">
          <button class="rcpt-btn-print" data-print><i class="fa fa-print"></i> Print</button>
          <button class="rcpt-btn-close" data-close><i class="fa fa-xmark"></i> Close</button>
        </div>
      </div>
      <div class="rcpt-preview-wrap job-ticket-wrap">${docs.map(d => `<div class="rcpt-paper job-ticket-paper" data-lang="en" data-paper="${paper}">${d.inner}</div>`).join('')}</div>
    </div>`;
    if (typeof _rcptApplyMarginVars === 'function') el.querySelectorAll('.job-ticket-paper').forEach(p => _rcptApplyMarginVars(p));
    el.querySelector('[data-close]').addEventListener('click', () => { el.style.display = 'none'; });
    el.querySelector('[data-print]').addEventListener('click', async e => {
      const b = e.currentTarget;
      b.disabled = true;
      await sendDocs(docs, cfg);
      b.disabled = false;
    });
    el.style.display = 'flex';
  }

  async function sendDocs(docs, cfg) {
    const api = window.electronAPI;
    const paperWidth = cfg?.paperWidth || 80;
    const margins = typeof _rcptMargins === 'function' ? _rcptMargins() : {};
    const virtual = typeof _isVirtualPrinter === 'function' ? _isVirtualPrinter(cfg?.name) : false;
    const html = d => `<div class="rcpt-paper" data-lang="en">${d.inner}</div>`;
    try {
      if (cfg?.name && cfg?.mode !== 'html' && !virtual) {
        for (const d of docs) {
          const res = await api.printReceiptEscpos({ receipt: d.escpos, name: cfg.name, paperWidth, margins });
          if (res && !res.success) { toast(res.error || 'Print failed', 'error'); return; }
        }
      } else if (cfg?.name) {
        for (let i = 0; i < docs.length; i++) {
          const silent = i > 0 ? true : cfg.silent !== false;
          const res = await api.printReceiptThermal({ html: html(docs[i]), name: cfg.name, silent, paperWidth, margins });
          if (res?.cancelled) return;
          if (res && !res.success) { toast(res.error || 'Print failed', 'error'); return; }
        }
      } else {
        const res = await api.previewReceiptPdf({ html: docs.map(html).join('<div style="border-top:1px dashed #000;margin:14px 0 10px"></div>'), paperWidth, margins });
        if (res && !res.success) toast(res.error || 'Could not open the print preview', 'error');
      }
    } catch (err) {
      toast(`Print failed: ${err?.message || err}`, 'error');
    }
  }

  window.InstallmentSale = {
    choose,
    openSale,
    printAgreement,
    // Shared with the collecting screens (POS → Installments, Sales → Installments)
    _: { I, esc, r2, money, unit, planLabel, numOrNull, uuid, firstError, fmtDate, toDate, macModal, closeModal, titlebar, secHead, printDoc, meta, rcptHead, escposBase, barcodeSvg },
  };
})();
