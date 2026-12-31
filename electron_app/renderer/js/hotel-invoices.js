'use strict';

// Hotel > Companies > Invoices: one invoice per company and month with every stay the company pays, and its payments.
// Server side: Modules/Hotel InvoiceApiController. Load after hotel-print.js and hotel-companies.js, which switches to this list.
window.HotelInvoices = (() => {
  const Pager = window.HotelPager;
  const { errorOf, plural, today, niceDate, twoLines } = window.HotelTab;
  const { METHODS } = window.HotelBookings;
  const SHORT = { day: 'numeric', month: 'short' };
  const STATUS = { unpaid: ['next', 'Unpaid'], part: ['dirty', 'Part paid'], overdue: ['ooo', 'Overdue'], paid: ['ready', 'Paid'], cancelled: ['past', 'Cancelled'] };
  const st = { rows: [], ready: [], tab: 'all', q: '', page: 1, meta: null, loaded: false, seq: 0 };
  const list = $('#hin-list');
  const win = $('#hin-window');
  const form = $('#hin-form');
  let w = null; // { step, invoice, pick }
  let busy = false;
  let typing = null;

  const val = id => $(id)?.value.trim() ?? '';
  const monthName = m => niceDate(`${m}-01`, { month: 'long', year: 'numeric' });
  const when = at => at ? new Date(at).toLocaleString('en-GB', { ...SHORT, hour: '2-digit', minute: '2-digit' }) : '';
  const row = (label, value, cls = '') => value ? `<div class="hbk-sum-row ${cls}"><span>${escHtml(label)}</span><b>${escHtml(value)}</b></div>` : '';
  const pill = status => `<span class="htl-pill is-${STATUS[status][0]}">${STATUS[status][1]}</span>`;
  const req = label => `<span>${label} <span class="mac-required">*</span></span>`;

  // ── List ────────────────────────────────────────────────────────────────
  async function load() {
    const seq = ++st.seq;
    if (!st.loaded) list.innerHTML = '<div class="finance-loading"><i class="fa fa-spinner fa-spin"></i> Loading invoices...</div>';
    const res = await API.hotelInvoices({ tab: st.tab, q: st.q, page: st.page, per_page: Pager.size(), today: today() }).catch(() => ({ status: 0 }));
    if (seq !== st.seq) return;
    st.loaded = res.status === 200;
    if (!st.loaded) {
      Pager.paint($('#hin-pager'), null);
      list.innerHTML = `<div class="finance-empty"><div class="finance-empty-icon"><i class="fa fa-triangle-exclamation"></i></div>
        <p>${escHtml(errorOf(res, 'Could not load the invoices'))}</p><button type="button" class="htl-btn" data-retry>Try again</button></div>`;
      return;
    }
    const { invoices, ready, meta } = res.body.data;
    Object.assign(st, { rows: invoices, ready, meta, page: meta.current_page });
    render();
  }

  function reset() {
    Object.assign(st, { rows: [], ready: [], tab: 'all', q: '', page: 1, meta: null, loaded: false });
    st.seq++;
    clearTimeout(typing);
    $('#hin-search').value = '';
    list.innerHTML = '';
  }

  function rowHtml(i) {
    const cell = (label, name, main, small) => `<td class="${name}" data-label="${label}"><div>${twoLines(main, small)}</div></td>`;
    return `<tr data-id="${i.id}" tabindex="0">
      <td class="htl-col-room hbk-col-guest"><div><span>${twoLines(i.company, plural(i.stays, 'stay'))}</span></div></td>
      ${cell('Invoice', 'hbk-col-ref', i.reference, niceDate(i.issued_on, SHORT))}
      <td class="hhk-col-status">${pill(i.status)}</td>
      ${cell('Month', 'hbk-col-stay', monthName(i.month))}${cell('Pay before', 'hbk-col-stay', niceDate(i.due_on))}
      ${cell('Total', 'num', formatMoney(i.total))}${cell('To pay', 'num', formatMoney(i.left))}</tr>`;
  }

  function render() {
    const { rows, meta } = st;
    $$('#hin-tabs [data-tab]').forEach(t => {
      const on = t.dataset.tab === st.tab;
      t.classList.toggle('active', on);
      t.setAttribute('aria-pressed', on);
      t.querySelector('.rst-tab-cnt').textContent = meta.counts[t.dataset.tab] || '';
    });
    Pager.paint($('#hin-pager'), meta, ['invoice', 'invoices'], { extra: meta.left > 0 ? `${formatMoney(meta.left)} to pay` : '' });
    const waiting = st.ready.reduce((n, r) => n + r.stays.length, 0);
    const note = waiting ? `<button type="button" class="hin-ready" data-make><i class="fa fa-file-invoice"></i><span><b>${plural(waiting, 'stay')} not on an invoice yet</b>
      <small>${escHtml(formatMoney(st.ready.reduce((n, r) => n + r.total, 0)))} from ${escHtml([...new Set(st.ready.map(r => r.company))].join(', '))}</small></span><i class="fa fa-chevron-right"></i></button>` : '';
    const [title, text] = st.q || st.tab !== 'all' ? ['No invoices found', 'Try another search or tab.']
      : ['No invoices yet', 'When a company pays a booking, check the guest out. The stay can then go on an invoice.'];
    list.innerHTML = note + (rows.length ? `<div class="htl-rooms"><table class="htl-table hhk-table hbk-table"><thead><tr>${['Company', 'Invoice', 'Status', 'Month', 'Pay before', '#Total', '#To pay']
      .map(h => `<th${h[0] === '#' ? ' class="num"' : ''}>${h.replace('#', '')}</th>`).join('')}</tr></thead><tbody>${rows.map(rowHtml).join('')}</tbody></table></div>`
      : `<div class="finance-empty"><div class="finance-empty-icon"><i class="fa fa-file-invoice"></i></div><p>${title}</p><span>${text}</span></div>`);
  }

  // ── Window ──────────────────────────────────────────────────────────────
  const btn = (act, text, cls = 'po-btn-ghost') => `<button type="button" class="${cls}" data-hin-act="${act}">${text}</button>`;
  const top = (i, big = formatMoney(i.total)) => `<div class="hbk-sum-top"><span class="htl-card-ico"><i class="fa fa-file-invoice"></i></span>
    <div class="hbk-sum-name">${escHtml(i.company)}</div><div class="hbk-sum-price">${escHtml(big)}</div><div class="hbl-sub">${escHtml(monthName(i.month))}</div>${pill(i.status)}</div>`;
  const stays = rows => `<div class="hbk-group hin-stays">${rows.map(s => `<div class="hbk-sum-row hbl-charge"><div class="htl-info"><div>${escHtml(s.guest)}</div>
    <small>${escHtml([s.booking, `${niceDate(s.check_in, SHORT)} - ${niceDate(s.check_out, SHORT)}`, s.rooms && `Room ${s.rooms}`, s.covers === 'stay' && 'Rooms and package'].filter(Boolean).join(' · '))}</small></div>
    <b>${escHtml(formatMoney(s.amount))}</b></div>`).join('')}</div>`;

  const STEPS = {
    pick: {
      title: () => 'Make Invoice', size: 'is-booking',
      html: () => `<div class="hbk-cols"><div><div class="hbk-head">Company and month</div><div class="hbk-packs hin-picks" role="radiogroup" aria-label="Company and month">${st.ready.map((r, n) => {
        const on = n === w.pick;
        return `<button type="button" class="hbk-pack${on ? ' is-on' : ''}" role="radio" aria-checked="${on}" data-pick="${n}"><i class="fa ${on ? 'fa-circle-check' : 'fa-circle'}"></i>
          <b>${escHtml(r.company)}</b><small>${escHtml(monthName(r.month))} · ${plural(r.stays.length, 'stay')} · ${escHtml(formatMoney(r.total))}</small></button>`;
      }).join('')}</div></div><div><div class="hbk-head">Stays on this invoice</div>${stays(st.ready[w.pick].stays)}
        <div class="hbk-group">${row('Total', formatMoney(st.ready[w.pick].total), 'is-strong')}</div></div></div>
        <p class="htl-hint">A stay belongs to the month the guest left. Guests who leave later in this month go on another invoice.</p>`,
      footer: () => btn('close', 'Cancel') + btn('save', 'Make invoice', 'po-btn-primary'),
      send: () => { const r = st.ready[w.pick]; return API.hotelMakeInvoice({ company_id: r.company_id, month: r.month, total: r.total, today: today() }); },
      done: i => `${i.reference} is made`,
    },

    view: {
      title: () => w.invoice.reference, size: 'is-booking',
      html: () => {
        const i = w.invoice;
        return `${top(i)}<div class="hbk-cols"><div><div class="hbk-head">${plural(i.lines.length, 'stay')}</div>${stays(i.lines)}</div>
          <div><div class="hbk-group">${row('Date', niceDate(i.issued_on))}${row('Pay before', niceDate(i.due_on))}${row('Emailed', i.sent_at && `${when(i.sent_at)}`)}${row('Sent to', i.sent_at && i.sent_to)}
            ${row('Reason', i.cancel_reason)}</div>
          ${i.payments.length ? '<div class="hbk-head">Payments</div>' : ''}<div class="hbk-group">${row('Total', formatMoney(i.total))}${i.payments.map(p => `<div class="hbk-sum-row hbl-charge"><div class="htl-info"><div>Paid (${METHODS[p.method] || 'Other'})</div>
            <small>${escHtml([p.by, when(p.at)].filter(Boolean).join(' · '))}</small></div><b>- ${escHtml(formatMoney(p.amount))}</b></div>`).join('')}
            ${row('To pay', formatMoney(i.left), 'is-strong')}</div></div></div>`;
      },
      footer: () => {
        const i = w.invoice;
        if (i.status === 'cancelled') return btn('close', 'Close', 'po-btn-primary');
        const paid = i.left <= 0;
        return (i.paid > 0 ? '' : btn('cancel', 'Cancel invoice', 'po-btn-ghost hbk-danger')) + btn('pdf', 'Save PDF') + btn('print', 'Print') + btn('email', 'Email', paid ? 'po-btn-primary' : undefined)
          + (paid ? '' : btn('pay', 'Payment', 'po-btn-primary'));
      },
    },

    pay: {
      title: () => 'Payment', size: 'is-narrow', focus: '#hin-amount',
      html: () => `<div class="hbk-group">${row('Company', w.invoice.company)}${row('Invoice', w.invoice.reference)}${row('To pay', formatMoney(w.invoice.left), 'is-strong')}</div>
        <div class="rst-pow-grid"><label class="mac-field">${req('Amount')}<input type="number" class="po-field-input" id="hin-amount" min="0" step="0.01" value="${w.invoice.left.toFixed(2)}" data-wheel-blur></label>
          <div class="mac-field"><label for="hin-method">Paid by</label><select class="po-field-input" id="hin-method">${Object.entries(METHODS).map(([k, v]) => `<option value="${k}"${k === 'bank' ? ' selected' : ''}>${v}</option>`).join('')}</select></div></div>
        <p class="htl-hint">The company can pay a part now and the rest later. Cash is counted in the cash drawer today.</p>`,
      footer: () => btn('back', 'Back') + btn('save', 'Save payment', 'po-btn-primary'),
      check: () => !(Number(val('#hin-amount')) > 0) ? 'Enter the amount.' : Number(val('#hin-amount')) > w.invoice.left ? 'The payment cannot be more than what is left to pay.' : '',
      send: () => API.hotelInvoiceDo(w.invoice.id, 'payments', { amount: Number(val('#hin-amount')), method: val('#hin-method'), left: w.invoice.left, today: today() }),
      done: i => i.left > 0 ? 'Payment saved' : `${i.reference} is paid`,
    },

    email: {
      title: () => 'Email Invoice', size: '', focus: '#hin-to',
      html: () => {
        const m = w.invoice.email;
        return `<label class="mac-field hin-field">${req('To')}<input type="email" class="po-field-input" id="hin-to" maxlength="150" value="${escAttr(m.to ?? '')}"></label>
          <label class="mac-field hin-field">${req('Subject')}<input type="text" class="po-field-input" id="hin-subject" maxlength="200" value="${escAttr(m.subject)}"></label>
          <label class="mac-field hin-field">${req('Message')}<textarea class="po-field-input" id="hin-text" rows="11" maxlength="5000">${escHtml(m.text)}</textarea></label>
          <p class="htl-hint">The invoice goes with the email as a PDF.</p>`;
      },
      footer: () => btn('back', 'Back') + btn('save', 'Send', 'po-btn-primary'),
      check: () => !val('#hin-to') || !$('#hin-to').checkValidity() ? 'Enter the email address.' : !val('#hin-subject') ? 'Enter the subject.' : val('#hin-text') ? '' : 'Enter the message.',
      send: () => API.hotelInvoiceDo(w.invoice.id, 'email', { to: val('#hin-to'), subject: val('#hin-subject'), text: val('#hin-text'), today: today() }),
      busy: 'Sending...', done: i => `Sent to ${i.sent_to}`,
    },

    cancel: {
      title: () => 'Cancel Invoice', size: 'is-narrow', focus: '#hin-reason',
      html: () => `${top(w.invoice)}<label class="mac-field">${req('Reason')}<input type="text" class="po-field-input" id="hin-reason" maxlength="200"></label>
        <div class="htl-chips hbl-chips">${['Wrong amount', 'Wrong stay', 'Made too early'].map(r => `<button type="button" class="htl-chip" data-reason="${r}">${r}</button>`).join('')}</div>
        <p class="htl-hint">The number is not used again. The stays can go on a new invoice.</p>`,
      footer: () => btn('back', 'Back') + btn('save', 'Cancel invoice', 'po-btn-primary'),
      check: () => val('#hin-reason') ? '' : 'Enter a reason.',
      send: () => API.hotelInvoiceDo(w.invoice.id, 'cancel', { reason: val('#hin-reason'), today: today() }),
      done: i => `${i.reference} is cancelled`,
    },
  };

  function draw(step, slide = '') {
    const s = STEPS[step];
    const change = () => {
      w.step = step;
      const zoomed = win.classList.contains('mac-zoomed'); // full screen stays on from step to step
      win.className = `mac-window rst-pow-window hbk-window ${s.size}${zoomed ? ' mac-zoomed' : ''}`;
      $('#hin-title').textContent = s.title();
      form.className = '';
      form.innerHTML = s.html();
      window.HotelTab.pickers(form);
      void form.offsetWidth; // restart the slide
      form.className = slide;
      $('#hin-footer').innerHTML = s.footer();
      showError('');
    };
    if (slide) { macGlideSize(win, change); win.querySelector('.mac-scroll').scrollTop = 0; } else change();
    if (s.focus) setTimeout(() => $(s.focus)?.focus({ preventScroll: true }), 60);
  }

  function showError(msg) {
    const el = $('#hin-err');
    el.textContent = msg || '';
    el.style.display = msg ? '' : 'none';
    if (msg) el.scrollIntoView({ block: 'nearest' });
  }

  function make() {
    if (busy || !st.loaded) return;
    if (!st.ready.length) { toast('No stays are waiting for an invoice', 'info'); return; }
    w = { step: 'pick', invoice: null, pick: 0 };
    draw('pick');
    _rstPoWinShow($('#hin-modal'));
  }

  async function open(id) {
    if (busy) return;
    busy = true;
    let res;
    try { res = await API.hotelInvoice(id, today()); } catch { res = { status: 0 }; } finally { busy = false; }
    if (res.status !== 200) { toast(errorOf(res, 'Could not load the invoice'), 'error'); return; }
    w = { step: 'view', invoice: res.body.data, pick: 0 };
    draw('view');
    _rstPoWinShow($('#hin-modal'));
  }

  const close = () => { if (!busy) _rstPoWinHide($('#hin-modal')); };

  async function save() {
    const s = STEPS[w.step];
    if (busy || !s.send) return;
    const problem = s.check?.() || '';
    showError(problem);
    if (problem) return;
    busy = true;
    const restore = _rstPoBtnBusy($('#hin-footer [data-hin-act="save"]'), s.busy || 'Saving...');
    let res;
    try { res = await s.send(); } catch { res = { status: 0 }; } finally { busy = false; restore(); }
    if (res.status === 200 || res.status === 201) {
      w.invoice = res.body.data;
      draw('view', w.step === 'pick' ? 'htl-slide-next' : 'htl-slide-back');
      toast(s.done(w.invoice), 'success');
      load();
      return;
    }
    const message = errorOf(res, 'Could not save. Try again.');
    // Changed on another PC, or saved already before the connection dropped: show it as it is now
    if (w.step === 'pick' && res.body?.errors?.total) {
      await load();
      if (st.ready.length) { w.pick = 0; draw('pick'); } else { close(); toast(message, 'error'); return; }
    } else if (res.body?.errors?.left || res.body?.errors?.status) {
      const fresh = await API.hotelInvoice(w.invoice.id, today()).catch(() => ({ status: 0 }));
      if (fresh.status === 200) { w.invoice = fresh.body.data; draw('view', 'htl-slide-back'); load(); }
    }
    showError(message);
  }

  async function print(button, as) {
    busy = true;
    const restore = _rstPoBtnBusy(button, as === 'pdf' ? 'Saving...' : 'Printing...');
    try { await window.HotelPrint.invoice(w.invoice, as); } catch (err) {
      showError(`Could not ${as === 'pdf' ? 'save' : 'print'} the invoice. ${err?.message || 'Try again.'}`);
    } finally { busy = false; restore(); }
  }

  // ── Wiring ──────────────────────────────────────────────────────────────
  $('#hin-search').addEventListener('input', e => { clearTimeout(typing); typing = setTimeout(() => { Object.assign(st, { q: e.target.value.trim(), page: 1 }); load(); }, 250); });
  Pager.mount($('#hin-pager'), page => { st.page = page; load(); }, list);
  $('#hin-tabs').addEventListener('click', e => { const t = e.target.closest('[data-tab]'); if (t) { Object.assign(st, { tab: t.dataset.tab, page: 1 }); load(); } });
  $('#hin-make').addEventListener('click', make);
  const act = e => {
    if (e.target.closest('[data-retry]')) load();
    else if (e.target.closest('[data-make]')) make();
    else { const id = Number(e.target.closest('[data-id]')?.dataset.id); if (id) open(id); }
  };
  list.addEventListener('click', act);
  list.addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.matches('[data-id]')) { e.preventDefault(); act(e); } });
  $('#hin-close').addEventListener('click', close);
  $('#hin-modal').addEventListener('mousedown', e => { if (e.target.id === 'hin-modal' && w.step === 'view') close(); });
  $('#hin-footer').addEventListener('click', e => {
    const b = e.target.closest('[data-hin-act]');
    if (!b || busy) return;
    const what = b.dataset.hinAct;
    if (what === 'close') close();
    else if (what === 'save') save();
    else if (what === 'back') draw('view', 'htl-slide-back');
    else if (what === 'pdf' || what === 'print') print(b, what);
    else draw(what, 'htl-slide-next');
  });
  form.addEventListener('click', e => {
    const pick = e.target.closest('[data-pick]'), reason = e.target.closest('[data-reason]');
    if (busy) return;
    if (reason) $('#hin-reason').value = reason.dataset.reason;
    if (!pick || Number(pick.dataset.pick) === w.pick) return;
    w.pick = Number(pick.dataset.pick);
    macGlideSize(win, () => draw('pick'));
    form.querySelector('.hbk-pack.is-on').focus({ preventScroll: true });
  });
  form.addEventListener('dblclick', e => { if (e.target.closest('[data-pick]')) save(); });
  form.addEventListener('input', () => showError(''));
  form.addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.tagName === 'INPUT') { e.preventDefault(); save(); } });

  return { load, reset };
})();
