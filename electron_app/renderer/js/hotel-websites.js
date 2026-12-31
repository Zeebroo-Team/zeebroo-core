'use strict';

// Hotel > Companies > Websites: what Booking.com and other websites owe for guests who paid there, and the money that arrived.
// Server side: Modules/Hotel WebsitePayoutApiController. Load after hotel-bookings.js and hotel-companies.js, which switches to this list.
window.HotelWebsites = (() => {
  const Pager = window.HotelPager;
  const { errorOf, plural, today, niceDate, twoLines } = window.HotelTab;
  const { cash: _cash, ...METHODS } = window.HotelBookings.METHODS; // websites do not pay in cash
  const SHORT = { day: 'numeric', month: 'short' };
  const st = { waiting: [], rows: [], q: '', page: 1, meta: null, loaded: false, seq: 0 };
  const list = $('#hwp-list');
  const win = $('#hwp-window');
  const form = $('#hwp-form');
  let w = null; // { step, site, off, payout }. off: ids of bookings that are not ticked
  let busy = false;
  let typing = null;

  const r2 = v => Math.round((v + Number.EPSILON) * 100) / 100;
  const val = id => $(id)?.value.trim() ?? '';
  const row = (label, value, cls = '') => value ? `<div class="hbk-sum-row ${cls}"><span>${escHtml(label)}</span><b>${escHtml(value)}</b></div>` : '';
  const req = label => `<span>${label} <span class="mac-required">*</span></span>`;
  const percent = (part, whole) => whole > 0 ? ` (${Math.round(part / whole * 1000) / 10}%)` : '';
  const pill = p => `<span class="htl-pill is-${p.undone_at ? 'past' : 'ready'}">${p.undone_at ? 'Undone' : 'Received'}</span>`;

  // ── List ────────────────────────────────────────────────────────────────
  async function load() {
    const seq = ++st.seq;
    if (!st.loaded) list.innerHTML = '<div class="finance-loading"><i class="fa fa-spinner fa-spin"></i> Loading websites...</div>';
    const res = await API.hotelWebsites({ q: st.q, page: st.page, per_page: Pager.size() }).catch(() => ({ status: 0 }));
    if (seq !== st.seq) return;
    st.loaded = res.status === 200;
    if (!st.loaded) {
      Pager.paint($('#hwp-pager'), null);
      list.innerHTML = `<div class="finance-empty"><div class="finance-empty-icon"><i class="fa fa-triangle-exclamation"></i></div>
        <p>${escHtml(errorOf(res, 'Could not load the websites'))}</p><button type="button" class="htl-btn" data-retry>Try again</button></div>`;
      return;
    }
    const { waiting, payouts, meta } = res.body.data;
    Object.assign(st, { waiting, rows: payouts, meta, page: meta.current_page });
    render();
  }

  function reset() {
    Object.assign(st, { waiting: [], rows: [], q: '', page: 1, meta: null, loaded: false });
    st.seq++;
    clearTimeout(typing);
    $('#hwp-search').value = '';
    list.innerHTML = '';
  }

  function rowHtml(p) {
    const cell = (label, name, main, small) => `<td class="${name}" data-label="${label}"><div>${twoLines(main, small)}</div></td>`;
    return `<tr data-id="${p.id}" tabindex="0">
      <td class="htl-col-room hbk-col-guest"><div><span>${twoLines(p.name, plural(p.bookings, 'booking'))}</span></div></td>
      ${cell('Date', 'hbk-col-stay', niceDate(p.paid_on), METHODS[p.method])}<td class="hhk-col-status">${pill(p)}</td>
      ${cell('Guests paid', 'num', formatMoney(p.owed))}${cell('Commission', 'num', formatMoney(p.commission), percent(p.commission, p.owed).replace(/[ ()]/g, ''))}${cell('Received', 'num', formatMoney(p.amount))}</tr>`;
  }

  function render() {
    const q = st.q.toLowerCase();
    const hit = (...texts) => !q || texts.join(' ').toLowerCase().includes(q);
    const sites = st.waiting.filter(s => hit(s.name, ...s.bookings.flatMap(b => [b.guest, b.reference, b.ref ?? ''])));
    const { rows } = st; // searched by the server
    const owed = r2(sites.reduce((n, s) => n + s.total, 0));
    Pager.paint($('#hwp-pager'), st.meta, ['payment', 'payments'], { extra: owed > 0 ? `${formatMoney(owed)} to receive` : '' });
    const cards = sites.map(s => `<button type="button" class="hin-ready" data-site="${escAttr(s.key)}"><i class="fa fa-globe"></i><span><b>${escHtml(s.name)} owes you ${escHtml(formatMoney(s.total))}</b>
      <small>${plural(s.bookings.length, 'booking')}</small></span><span class="hwp-go">Mark as received</span><i class="fa fa-chevron-right"></i></button>`).join('');
    const [title, text] = q ? ['Nothing found', 'Try another website, guest or booking number.']
      : ['No money from websites yet', 'When a guest has paid on Booking.com or another website, the money shows here after check-out.'];
    list.innerHTML = cards + (rows.length ? `<div class="htl-rooms"><table class="htl-table hhk-table hbk-table"><thead><tr>${['Website', 'Date', 'Status', '#Guests paid', '#Commission', '#Received']
      .map(h => `<th${h[0] === '#' ? ' class="num"' : ''}>${h.replace('#', '')}</th>`).join('')}</tr></thead><tbody>${rows.map(rowHtml).join('')}</tbody></table></div>`
      : cards ? '' : `<div class="finance-empty"><div class="finance-empty-icon"><i class="fa fa-globe"></i></div><p>${title}</p><span>${text}</span></div>`);
  }

  // ── Window ──────────────────────────────────────────────────────────────
  const btn = (act, text, cls = 'po-btn-ghost') => `<button type="button" class="${cls}" data-hwp-act="${act}">${text}</button>`;
  const about = b => [b.reference, b.ref && `No. ${b.ref}`, `${niceDate(b.check_in, SHORT)} - ${niceDate(b.check_out, SHORT)}`, { no_show: 'Did not come', cancelled: 'Cancelled' }[b.status]].filter(Boolean).join(' · ');
  const picked = () => w.site.bookings.filter(b => !w.off.has(b.id));
  const owedNow = () => r2(picked().reduce((n, b) => n + b.owed, 0));

  /** What the website keeps, worked out while the amount is typed. */
  function sumHtml() {
    const owed = owedNow(), got = r2(Number(w.amount) || 0), kept = r2(owed - got);
    return `${row('Guests paid there', formatMoney(owed))}${row('You received', got > 0 ? `- ${formatMoney(got)}` : '-')}
      ${row('Website commission', got > 0 && kept >= 0 ? `${formatMoney(kept)}${percent(kept, owed)}` : '-', 'is-strong')}`;
  }

  const STEPS = {
    receive: {
      title: () => 'Mark as Received', size: 'is-booking', focus: '#hwp-amount',
      html: () => `<div class="hbk-cols"><div><div class="hbk-head hbk-head-edit"><span>${escHtml(w.site.name)}: bookings in this payment</span>${w.site.bookings.length > 1 ? `<button type="button" class="hbk-link" data-all>${w.off.size ? 'Choose all' : 'Choose none'}</button>` : ''}</div>
          <div class="hbk-packs hin-picks">${w.site.bookings.map(b => {
            const on = !w.off.has(b.id);
            return `<button type="button" class="hbk-pack hwp-pick${on ? ' is-on' : ''}" role="checkbox" aria-checked="${on}" data-booking="${b.id}"><i class="fa ${on ? 'fa-circle-check' : 'fa-circle'}"></i>
              <b>${escHtml(b.guest)}</b><small title="${escAttr(about(b))}">${escHtml(about(b))}</small><strong>${escHtml(formatMoney(b.owed))}</strong></button>`;
          }).join('')}</div></div>
        <div><div class="hbk-head">Money that arrived</div><div class="rst-pow-grid hms-fields">
          <label class="mac-field rst-pow-full">${req('Amount you received')}<input type="number" class="po-field-input" id="hwp-amount" min="0" step="0.01" placeholder="0.00" value="${escAttr(w.amount)}" data-wheel-blur></label>
          <label class="mac-field">${req('Date')}<input type="date" class="po-field-input" id="hwp-date" max="${today()}" value="${escAttr(w.date)}"></label>
          <div class="mac-field"><label for="hwp-method">Received by</label><select class="po-field-input" id="hwp-method">${Object.entries(METHODS).map(([k, v]) => `<option value="${k}"${k === w.method ? ' selected' : ''}>${v}</option>`).join('')}</select></div>
          <label class="mac-field rst-pow-full">Note<input type="text" class="po-field-input" id="hwp-note" maxlength="200" placeholder="Optional" value="${escAttr(w.note)}"></label></div>
          <div class="hbk-group" id="hwp-sum">${sumHtml()}</div></div></div>
        <p class="htl-hint">Enter the amount in your bank. What is missing is saved as the commission of the website. The income was counted already at check-out.</p>`,
      footer: () => btn('close', 'Cancel') + btn('save', 'Save', 'po-btn-primary'),
      check: () => !picked().length ? 'Choose at least one booking.' : !(Number(w.amount) > 0) ? 'Enter the amount you received.'
        : r2(Number(w.amount)) > owedNow() ? 'The amount cannot be more than what the guests paid there.' : !w.date ? 'Enter the date.' : w.date > today() ? 'The date cannot be after today.' : '',
      send: () => API.hotelWebsitePayout({ booking_ids: picked().map(b => b.id), owed: owedNow(), amount: r2(Number(w.amount)), method: w.method, paid_on: w.date, note: w.note || null, today: today() }),
      done: 'Payment saved',
    },

    view: {
      title: () => 'Website Payment', size: 'is-booking',
      html: () => {
        const p = w.payout;
        return `<div class="hbk-sum-top"><span class="htl-card-ico"><i class="fa fa-globe"></i></span><div class="hbk-sum-name">${escHtml(p.name)}</div><div class="hbk-sum-price">${escHtml(formatMoney(p.amount))}</div>${pill(p)}</div>
          <div class="hbk-cols"><div><div class="hbk-head">${plural(p.lines.length, 'booking')}</div><div class="hbk-group hin-stays">${p.lines.map(b => `<div class="hbk-sum-row hbl-charge"><div class="htl-info"><div>${escHtml(b.guest)}</div>
            <small>${escHtml(about(b))}</small></div><b>${escHtml(formatMoney(b.received))}</b></div>`).join('')}</div></div>
          <div><div class="hbk-head">Payment</div><div class="hbk-group">${row('Date', niceDate(p.paid_on))}${row('Received by', METHODS[p.method])}${row('Saved by', p.by)}${row('Note', p.note)}${row('Undone because', p.undo_reason)}</div>
            <div class="hbk-group">${row('Guests paid there', formatMoney(p.owed))}${row('Website commission', `- ${formatMoney(p.commission)}${percent(p.commission, p.owed)}`)}${row('You received', formatMoney(p.amount), 'is-strong')}</div></div></div>`;
      },
      footer: () => (w.payout.undone_at ? '' : btn('undo', 'Undo', 'po-btn-ghost hbk-danger')) + btn('close', 'Close', 'po-btn-primary'),
    },

    undo: {
      title: () => 'Undo Payment', size: 'is-narrow', focus: '#hwp-reason',
      html: () => `<div class="hbk-group">${row('Website', w.payout.name)}${row('Received', formatMoney(w.payout.amount), 'is-strong')}</div>
        <label class="mac-field">${req('Reason')}<input type="text" class="po-field-input" id="hwp-reason" maxlength="200"></label>
        <div class="htl-chips hbl-chips">${['Wrong amount', 'Wrong booking', 'Not received'].map(r => `<button type="button" class="htl-chip" data-reason="${r}">${r}</button>`).join('')}</div>
        <p class="htl-hint">The bookings wait for their money again. You can then save the right payment.</p>`,
      footer: () => btn('back', 'Back') + btn('save', 'Undo payment', 'po-btn-primary'),
      check: () => val('#hwp-reason') ? '' : 'Enter a reason.',
      send: () => API.hotelUndoWebsitePayout(w.payout.id, { reason: val('#hwp-reason'), today: today() }),
      done: 'Payment undone',
    },
  };

  function draw(step, slide = '') {
    const s = STEPS[step];
    const change = () => {
      w.step = step;
      const zoomed = win.classList.contains('mac-zoomed'); // full screen stays on from step to step
      win.className = `mac-window rst-pow-window hbk-window ${s.size}${zoomed ? ' mac-zoomed' : ''}`;
      $('#hwp-title').textContent = s.title();
      form.className = '';
      form.innerHTML = s.html();
      window.HotelTab.pickers(form);
      void form.offsetWidth; // restart the slide
      form.className = slide;
      $('#hwp-footer').innerHTML = s.footer();
      showError('');
    };
    if (slide) { macGlideSize(win, change); win.querySelector('.mac-scroll').scrollTop = 0; } else change();
    if (s.focus) setTimeout(() => $(s.focus)?.focus({ preventScroll: true }), 60);
  }

  function showError(msg) {
    const el = $('#hwp-err');
    el.textContent = msg || '';
    el.style.display = msg ? '' : 'none';
    if (msg) el.scrollIntoView({ block: 'nearest' });
  }

  function receive(key) {
    const site = st.waiting.find(s => s.key === key);
    if (busy || !site) return;
    w = { step: 'receive', site, off: new Set(), payout: null, amount: '', date: today(), method: 'bank', note: '' };
    draw('receive');
    _rstPoWinShow($('#hwp-modal'));
  }

  async function open(id) {
    if (busy) return;
    busy = true;
    let res;
    try { res = await API.hotelWebsitePayoutShow(id); } catch { res = { status: 0 }; } finally { busy = false; }
    if (res.status !== 200) { toast(errorOf(res, 'Could not load the payment'), 'error'); return; }
    w = { step: 'view', payout: res.body.data };
    draw('view');
    _rstPoWinShow($('#hwp-modal'));
  }

  const close = () => { if (!busy) _rstPoWinHide($('#hwp-modal')); };

  async function save() {
    const s = STEPS[w.step];
    if (busy || !s.send) return;
    capture();
    const problem = s.check();
    showError(problem);
    if (problem) return;
    busy = true;
    const restore = _rstPoBtnBusy($('#hwp-footer [data-hwp-act="save"]'), 'Saving...');
    let res;
    try { res = await s.send(); } catch { res = { status: 0 }; } finally { busy = false; restore(); }
    if (res.status === 200 || res.status === 201) {
      const from = w.step;
      w.payout = res.body.data;
      draw('view', from === 'receive' ? 'htl-slide-next' : 'htl-slide-back');
      toast(s.done, 'success');
      load();
      return;
    }
    const message = errorOf(res, 'Could not save. Try again.');
    // Changed on another PC, or saved already before the connection dropped: show it as it is now
    if (w.step === 'receive' && res.body?.errors?.owed) {
      await load();
      const site = st.waiting.find(x => x.key === w.site.key);
      if (!site) { close(); toast(message, 'error'); return; }
      Object.assign(w, { site, off: new Set() });
      draw('receive');
    } else if (w.step === 'undo' && res.body?.errors?.status) {
      close();
      load();
      toast(message, 'error');
      return;
    }
    showError(message);
  }

  /** Keep what is typed, so ticking a booking loses nothing. */
  function capture() {
    if (w.step === 'receive') Object.assign(w, { amount: val('#hwp-amount'), date: val('#hwp-date'), method: val('#hwp-method'), note: val('#hwp-note') });
  }

  function repick(focus) {
    const box = form.querySelector('.hin-picks'), top = box.scrollTop;
    form.className = '';
    form.innerHTML = STEPS.receive.html();
    window.HotelTab.pickers(form);
    form.querySelector('.hin-picks').scrollTop = top;
    form.querySelector(focus)?.focus({ preventScroll: true });
    showError('');
  }

  // ── Wiring ──────────────────────────────────────────────────────────────
  $('#hwp-search').addEventListener('input', e => { clearTimeout(typing); typing = setTimeout(() => { Object.assign(st, { q: e.target.value.trim(), page: 1 }); load(); }, 250); });
  Pager.mount($('#hwp-pager'), page => { st.page = page; load(); }, list);
  const act = e => {
    const site = e.target.closest('[data-site]');
    if (e.target.closest('[data-retry]')) load();
    else if (site) receive(site.dataset.site);
    else { const id = Number(e.target.closest('[data-id]')?.dataset.id); if (id) open(id); }
  };
  list.addEventListener('click', act);
  list.addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.matches('[data-id]')) { e.preventDefault(); act(e); } });
  $('#hwp-close').addEventListener('click', close);
  $('#hwp-modal').addEventListener('mousedown', e => { if (e.target.id === 'hwp-modal' && w.step === 'view') close(); });
  $('#hwp-footer').addEventListener('click', e => {
    const b = e.target.closest('[data-hwp-act]');
    if (!b || busy) return;
    const what = b.dataset.hwpAct;
    if (what === 'close') close();
    else if (what === 'save') save();
    else if (what === 'back') draw('view', 'htl-slide-back');
    else draw(what, 'htl-slide-next');
  });
  form.addEventListener('click', e => {
    if (busy) return;
    const pick = e.target.closest('[data-booking]'), reason = e.target.closest('[data-reason]');
    if (reason) { $('#hwp-reason').value = reason.dataset.reason; showError(''); }
    if (pick) {
      const id = Number(pick.dataset.booking);
      capture();
      if (!w.off.delete(id)) w.off.add(id);
      repick(`[data-booking="${id}"]`);
    } else if (e.target.closest('[data-all]')) {
      capture();
      w.off = new Set(w.off.size ? [] : w.site.bookings.map(b => b.id));
      repick('[data-all]');
    }
  });
  form.addEventListener('input', e => {
    showError('');
    if (e.target.id === 'hwp-amount') { capture(); $('#hwp-sum').innerHTML = sumHtml(); }
  });
  form.addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.tagName === 'INPUT') { e.preventDefault(); save(); } });

  return { load, reset };
})();
