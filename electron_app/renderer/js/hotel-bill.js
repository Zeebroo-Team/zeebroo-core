'use strict';

// Hotel: the guest's bill. Rooms, package, extra charges, discount and what is left to pay, with
// the history of changes. Opened from the front desk, a booking and check-out.
// Server side: Modules/Hotel BillApiController. Load after hotel-bookings.js.
window.HotelBill = (() => {
  const { errorOf, plural, today, nightsBetween, niceDate } = window.HotelTab;
  const { balanceOf, METHODS, roomsText } = window.HotelBookings;
  const SHORT = { day: 'numeric', month: 'short' };
  const win = $('#hbl-window');
  let w = null;    // { bill, step, onClose, charge, type }
  let busy = false;

  const r2 = v => Math.round((Number(v) || 0) * 100) / 100;
  const val = id => $(id)?.value.trim() ?? '';
  const pct = v => `${r2(v)}%`;
  const row = (label, value, cls = '') => `<div class="hbk-sum-row ${cls}"><span>${escHtml(label)}</span><b>${escHtml(value)}</b></div>`;
  const top = (icon, name, big, small = '') => `<div class="hbk-sum-top"><span class="htl-card-ico"><i class="fa ${icon}"></i></span>
    <div class="hbk-sum-name">${escHtml(name)}</div><div class="hbk-sum-price">${escHtml(big)}</div>${small ? `<div class="hbl-sub">${escHtml(small)}</div>` : ''}</div>`;
  const req = label => `<span>${label} <span class="mac-required">*</span></span>`;
  /** A reason to type, with common ones to click. */
  const reasonHtml = (value, ideas) => `<label class="mac-field">${req('Reason')}<input type="text" class="po-field-input" id="hbl-reason" maxlength="200" value="${escAttr(value)}"></label>
    <div class="htl-chips hbl-chips">${ideas.map(r => `<button type="button" class="htl-chip" data-reason="${escAttr(r)}">${escHtml(r)}</button>`).join('')}</div>`;
  const subtotal = () => r2(w.bill.booking.total + w.bill.booking.charges_total);

  // ── Steps ───────────────────────────────────────────────────────────────
  const STEPS = {
    bill: {
      title: () => `Bill ${w.bill.booking.reference}`, size: 'is-view',
      html: () => {
        const { booking: b, charges, history, open } = w.bill;
        const nights = plural(nightsBetween(b.check_in, b.check_out), 'night');
        const due = balanceOf(b), closed = ['cancelled', 'no_show'].includes(b.status);
        const rooms = b.stays.length ? `${b.stays.length === 1 ? 'Room' : 'Rooms'} ${roomsText(b)} · ` : '';
        return `${top('fa-receipt', b.guest.name, formatMoney(b.bill_total), `${rooms}${niceDate(b.check_in, SHORT)} - ${niceDate(b.check_out, SHORT)}`)}
          <div class="hbk-group">${b.lines.map(l => row(`${l.rooms} x ${l.type_name}, ${nights}`, formatMoney(l.total))).join('')}
            ${b.package_name ? row(b.package_name, formatMoney(b.package_total)) : ''}</div>
          <div class="hbk-head">Extra charges</div>
          <div class="hbk-group">${charges.map(c => `<div class="hbk-sum-row hbl-charge"><div class="htl-info"><div>${escHtml(c.name)}</div>
            <small>${escHtml([c.quantity === 1 ? '' : `${c.quantity} x ${formatMoney(c.price)}`, c.room_name ? `Room ${c.room_name}` : '', niceDate(c.charged_on, SHORT)].filter(Boolean).join(' · '))}</small></div>
            <b>${escHtml(formatMoney(c.total))}</b>${open ? `<button type="button" class="hbl-remove" data-remove="${c.id}" title="Remove" aria-label="Remove ${escAttr(c.name)}"><i class="fa fa-circle-minus"></i></button>` : ''}</div>`).join('')
            || '<div class="hbk-sum-row"><span>None yet</span></div>'}</div>
          <div class="hbk-group">${charges.length || b.discount ? row('Subtotal', formatMoney(subtotal())) : ''}
            ${b.discount ? row(`Discount${b.discount.type === 'percent' ? ` (${pct(b.discount.value)})` : ''} · ${b.discount.reason}`, `- ${formatMoney(b.discount.amount)}`) : ''}
            ${row('Total', formatMoney(b.bill_total), 'is-strong')}
            ${b.advance_amount ? row(`Advance (${METHODS[b.advance_method] || 'Other'})`, `- ${formatMoney(b.advance_amount)}`) : ''}
            ${b.paid_amount ? row(`Paid at check-out (${METHODS[b.paid_method] || 'Other'})`, `- ${formatMoney(b.paid_amount)}`) : ''}
            ${closed ? '' : row(due < 0 ? 'To give back' : 'To pay', formatMoney(Math.abs(due)), 'is-strong')}</div>
          ${open ? '' : `<p class="htl-hint">${closed ? 'This booking is closed' : 'The guest is checked out'}, so the bill cannot change.</p>`}
          ${history.length ? `<details class="hbl-history"><summary>History</summary><div class="hbk-group">${history.map(h => `<div class="hbk-sum-row hbl-charge"><div class="htl-info"><div>${escHtml(h.text)}</div>
            <small>${escHtml([h.reason, h.by, h.at ? new Date(h.at).toLocaleString('en-GB', { ...SHORT, hour: '2-digit', minute: '2-digit' }) : ''].filter(Boolean).join(' · '))}</small></div></div>`).join('')}</div></details>` : ''}`;
      },
      footer: () => btn('close', 'Close', w.bill.open ? undefined : 'po-btn-primary') + (w.bill.open
        ? (hasMemberPerm('hotel_discount') ? btn('discount', w.bill.booking.discount ? 'Change discount' : 'Discount') : '') + btn('charge', 'Add charge', 'po-btn-primary') : ''),
    },

    charge: {
      title: () => 'Add Charge', focus: () => w.bill.items.length ? '' : '#hbl-name',
      html: () => {
        const { items, booking: b } = w.bill;
        return `${items.length ? `<div class="hbk-head">Price list</div><div class="hbk-packs hbl-items">${items.map(i => `<button type="button" class="hbk-pack" aria-pressed="false" data-item="${i.id}">
            <i class="fa fa-circle"></i><b>${escHtml(i.name)}</b><small>${escHtml(formatMoney(i.price))}</small></button>`).join('')}</div>` : ''}
          <div class="rst-pow-grid"><label class="mac-field rst-pow-full">${req(items.length ? 'Charge, or type another one' : 'Charge')}<input type="text" class="po-field-input" id="hbl-name" maxlength="80" autocomplete="off" placeholder="Laundry, minibar, airport pickup..."></label>
          <label class="mac-field">${req('Price')}<input type="number" class="po-field-input" id="hbl-price" min="0" step="0.01" placeholder="0.00" data-wheel-blur></label>
          <label class="mac-field">${req('Quantity')}<input type="number" class="po-field-input" id="hbl-qty" min="0.01" step="any" value="1" data-wheel-blur></label>
          ${b.stays.length > 1 ? `<label class="mac-field rst-pow-full">For<select class="po-field-input" id="hbl-stay"><option value="">The whole booking</option>${b.stays.map(s => `<option value="${s.id}">Room ${escHtml(s.room_name)}</option>`).join('')}</select></label>` : ''}</div>
          ${items.length ? '' : '<p class="htl-hint">Add charges you use often in Rooms &amp; Rates, Extra charges. You can then pick them here.</p>'}`;
      },
      live: () => {
        const name = val('#hbl-name').toLowerCase();
        $$('#hbl-form [data-item]').forEach(t => {
          const on = w.bill.items.find(i => i.id === Number(t.dataset.item)).name.toLowerCase() === name;
          t.classList.toggle('is-on', on);
          t.setAttribute('aria-pressed', on);
          t.querySelector('i').className = `fa ${on ? 'fa-circle-check' : 'fa-circle'}`;
        });
        const total = r2(val('#hbl-price') * val('#hbl-qty'));
        $('#hbl-info').textContent = total > 0 ? `Total ${formatMoney(total)}` : '';
      },
      footer: () => btn('back', 'Back') + btn('save', 'Add to bill', 'po-btn-primary'),
      check: () => !val('#hbl-name') ? 'Choose or type a charge.' : val('#hbl-price') === '' || val('#hbl-price') < 0 ? 'Enter the price. Use 0 when it is free.'
        : !(val('#hbl-qty') > 0) ? 'Enter the quantity.' : '',
      send: b => API.hotelAddCharge(b.id, { name: val('#hbl-name'), price: Number(val('#hbl-price')), quantity: Number(val('#hbl-qty')), stay_id: Number(val('#hbl-stay')) || null, today: today() }),
      done: () => 'Charge added',
    },

    remove: {
      title: () => 'Remove Charge', size: 'is-narrow', focus: () => '#hbl-reason',
      html: () => top('fa-circle-minus', w.charge.name, formatMoney(w.charge.total)) + reasonHtml('', ['Entered by mistake', 'Guest did not use it', 'Complaint'])
        + '<p class="htl-hint">The reason is kept in the bill history.</p>',
      footer: () => btn('back', 'Back') + btn('save', 'Remove', 'po-btn-primary'),
      check: () => val('#hbl-reason') ? '' : 'Enter a reason.',
      send: b => API.hotelRemoveCharge(b.id, w.charge.id, { reason: val('#hbl-reason'), today: today() }),
      done: () => 'Charge removed',
    },

    discount: {
      title: () => 'Discount', size: 'is-narrow', focus: () => '#hbl-value',
      html: () => {
        const d = w.bill.booking.discount;
        return `<div class="htl-seg hbl-seg" role="group" aria-label="Discount as">${[['percent', 'Percent'], ['amount', 'Amount']].map(([k, v]) => `<button type="button" class="htl-seg-btn" data-type="${k}">${v}</button>`).join('')}</div>
          <label class="mac-field"><span id="hbl-value-label"></span><input type="number" class="po-field-input" id="hbl-value" min="0" step="0.01" value="${escAttr(d?.value ?? '')}" data-wheel-blur></label>
          <div class="htl-chips hbl-chips" id="hbl-quick">${[5, 10, 15, 20].map(n => `<button type="button" class="htl-chip" data-pct="${n}">${n}%</button>`).join('')}</div>
          ${reasonHtml(d?.reason ?? '', ['Regular guest', 'Long stay', 'Complaint', "Owner's guest"])}
          <div class="hbk-group">${row('Bill', formatMoney(subtotal()))}${row('Discount', '-', 'hbl-off')}${row('New total', '', 'is-strong hbl-new')}</div>
          <p class="htl-hint" id="hbl-note"></p>`;
      },
      live: () => {
        const percent = w.type === 'percent';
        $$('#hbl-form [data-type]').forEach(t => { t.classList.toggle('active', t.dataset.type === w.type); t.setAttribute('aria-pressed', t.dataset.type === w.type); });
        $('#hbl-value-label').innerHTML = req(percent ? 'Percent' : 'Amount');
        $('#hbl-quick').style.display = percent ? '' : 'none';
        $('#hbl-note').textContent = percent ? 'Charges added later get the same percent off.' : 'The amount stays the same when more charges are added.';
        const off = typedOff();
        $('#hbl-form .hbl-off b').textContent = off > 0 ? `- ${formatMoney(off)}` : '-';
        $('#hbl-form .hbl-new b').textContent = formatMoney(Math.max(0, r2(subtotal() - Math.max(0, off))));
      },
      footer: () => (w.bill.booking.discount ? btn('no_discount', 'Remove discount', 'po-btn-ghost hbk-danger') : '') + btn('back', 'Back') + btn('save', 'Save', 'po-btn-primary'),
      check: () => !(val('#hbl-value') > 0) ? 'Enter the discount.' : w.type === 'percent' && val('#hbl-value') > 100 ? 'The discount cannot be more than 100%.'
        : typedOff() > subtotal() ? 'The discount cannot be more than the bill.' : val('#hbl-reason') ? '' : 'Enter a reason.',
      send: b => API.hotelSetDiscount(b.id, { type: w.type, value: Number(val('#hbl-value')), reason: val('#hbl-reason'), today: today() }),
      done: () => 'Discount saved',
    },
  };
  const btn = (act, text, cls = 'po-btn-ghost') => `<button type="button" class="${cls}" data-hbl-act="${act}">${text}</button>`;
  /** What the typed discount takes off. */
  const typedOff = () => r2(w.type === 'percent' ? subtotal() * val('#hbl-value') / 100 : val('#hbl-value'));

  function draw(step, slide = '') {
    const s = STEPS[step];
    const change = () => {
      w.step = step;
      win.className = `mac-window rst-pow-window hbk-window ${s.size || ''}`;
      $('#hbl-title').textContent = s.title();
      const box = $('#hbl-form');
      box.className = '';
      box.innerHTML = s.html();
      void box.offsetWidth; // restart the slide
      box.className = slide;
      $('#hbl-footer').innerHTML = `<span class="hbk-info" id="hbl-info" aria-live="polite"></span>${s.footer()}`;
      s.live?.();
      showError('');
    };
    if (slide) { macGlideSize(win, change); win.querySelector('.mac-scroll').scrollTop = 0; } else change();
    const focus = s.focus?.();
    if (focus) setTimeout(() => $(focus)?.focus({ preventScroll: true }), 60);
  }

  function showError(msg) {
    const el = $('#hbl-err');
    el.textContent = msg || '';
    el.style.display = msg ? '' : 'none';
    if (msg) el.scrollIntoView({ block: 'nearest' });
  }

  /** Send a change; the answer is the new bill. */
  async function send(button, task, done) {
    busy = true;
    const restore = _rstPoBtnBusy(button, 'Saving...');
    let res;
    try { res = await task(); } finally { busy = false; restore(); }
    if (res.status !== 200) return showError(errorOf(res, 'Could not save. Try again.'));
    w.bill = res.body.data;
    draw('bill', 'htl-slide-back');
    toast(done, 'success');
    window.HotelTab.refresh();
  }

  function save() {
    const s = STEPS[w.step];
    if (busy || !s.send) return;
    const problem = s.check();
    showError(problem);
    if (!problem) send($('#hbl-footer [data-hbl-act="save"]'), () => s.send(w.bill.booking), s.done());
  }

  // ── Opening and closing ─────────────────────────────────────────────────
  /** btn shows a spinner while the bill loads. onClose gets the booking as it is then. */
  async function open(booking, { btn: from = null, onClose = null } = {}) {
    if (busy || !booking) return false;
    busy = true;
    const icon = from?.querySelector('i');
    const was = icon?.className;
    const restore = from && !icon ? _rstPoBtnBusy(from, 'Loading...') : null;
    if (icon) icon.className = 'fa fa-spinner fa-spin';
    let res;
    try { res = await API.hotelBill(booking.id, today()); } finally {
      busy = false;
      restore?.();
      if (icon) icon.className = was;
    }
    if (res.status !== 200) { toast(errorOf(res, 'Could not load the bill'), 'error'); return false; }
    w = { bill: res.body.data, step: 'bill', onClose, charge: null, type: 'percent' };
    draw('bill');
    _rstPoWinShow($('#hbl-modal'));
    return true;
  }

  function close() {
    if (busy) return;
    _rstPoWinHide($('#hbl-modal'));
    const { onClose, bill } = w;
    w.onClose = null; // once, also when Esc is pressed twice
    onClose?.(bill.booking);
  }

  // ── Wiring ──────────────────────────────────────────────────────────────
  $('#hbl-close').addEventListener('click', close);
  // Something half typed is not lost by a click beside the window
  $('#hbl-modal').addEventListener('mousedown', e => { if (e.target.id === 'hbl-modal' && w.step === 'bill') close(); });
  $('#hbl-footer').addEventListener('click', e => {
    const b = e.target.closest('[data-hbl-act]');
    if (!b || busy) return;
    const act = b.dataset.hblAct;
    if (act === 'close') close();
    else if (act === 'save') save();
    else if (act === 'back') draw('bill', 'htl-slide-back');
    else if (act === 'no_discount') send(b, () => API.hotelRemoveDiscount(w.bill.booking.id, today()), 'Discount removed');
    else {
      if (act === 'discount') w.type = w.bill.booking.discount?.type || 'percent';
      draw(act, 'htl-slide-next');
    }
  });
  const form = $('#hbl-form');
  form.addEventListener('click', e => {
    if (busy) return;
    const hit = key => e.target.closest(`[data-${key}]`)?.dataset[key];
    if (hit('remove')) {
      w.charge = w.bill.charges.find(c => c.id === Number(hit('remove')));
      draw('remove', 'htl-slide-next');
    } else if (hit('item')) {
      const item = w.bill.items.find(i => i.id === Number(hit('item')));
      $('#hbl-name').value = item.name;
      $('#hbl-price').value = item.price;
    } else if (hit('reason')) $('#hbl-reason').value = hit('reason');
    else if (hit('pct')) $('#hbl-value').value = hit('pct');
    else if (hit('type')) {
      if (hit('type') !== w.type) $('#hbl-value').value = ''; // 10% is not 10 rupees
      w.type = hit('type');
      $('#hbl-value').focus();
    } else return;
    showError('');
    STEPS[w.step].live?.();
  });
  form.addEventListener('dblclick', e => { if (e.target.closest('[data-item]')) save(); });
  form.addEventListener('input', () => { showError(''); STEPS[w.step].live?.(); });
  form.addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.tagName === 'INPUT') { e.preventDefault(); save(); } });

  return { open };
})();
