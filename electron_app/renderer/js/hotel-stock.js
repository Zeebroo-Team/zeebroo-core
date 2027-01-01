'use strict';

// Hotel > Rooms & Rates > Services & Items: the stock window of one item. It shows what is in the hotel and with guests,
// the history, and has Add stock, Remove and Count. Giving, returning and losing an item changes the stock by itself.
// Server side: Modules/Hotel StockApiController. Opened from a card in js/hotel-rooms.js. Load after hotel-pager.js.
window.HotelStock = (() => {
  const Pager = window.HotelPager;
  const { errorOf } = window.HotelTab;
  const WORDS = {
    start: ['Started', 1], add: ['Added', 1], remove: ['Removed', -1], count: ['Counted', 0], give: ['Given to a guest', -1], return: ['Returned', 1],
    lost: ['Lost or damaged by a guest', 0], use: ['Given to a guest, to keep', -1], bill: ['On the bill of a guest', -1], bill_undo: ['Taken off a bill', 1],
    buy: ['Bought', 1], sent_back: ['Sent back to the supplier', -1],
  };
  const REASONS = ['Damaged', 'Lost', 'Expired', 'Used by the hotel'];

  let w = null; // the window: { id, item, history, meta, step, direct (opened on this step), after }
  let busy = false;
  let opening = false;

  const when = iso => iso ? new Date(iso).toLocaleString([], { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' }) : '-';
  const num = id => $(id).value.trim() === '' ? NaN : Number($(id).value);
  const row = (label, value, cls = '') => `<div class="hbk-sum-row ${cls}"><span>${label}</span><b>${escHtml(String(value))}</b></div>`;
  const button = (act, text, main) => `<button type="button" class="${main ? 'po-btn-primary' : 'po-btn-ghost'}" data-hst="${act}">${text}</button>`;
  const back = () => button(w.direct ? 'close' : 'back', w.direct ? 'Cancel' : 'Back');
  const top = small => `<div class="hbk-sum-top"><span class="htl-card-ico"><i class="fa fa-boxes-stacked"></i></span>
    <div class="hbk-sum-name">${escHtml(w.item.name)}</div><div class="hbl-sub">${escHtml(small)}</div></div>`;
  const quantity = (label, min) => `<label class="mac-field"><span>${label} <span class="mac-required">*</span></span>
    <input type="number" class="po-field-input" id="hst-qty" min="${min}" max="99999" step="1" placeholder="0" data-wheel-blur></label>`;
  const note = (label, hint) => `<label class="mac-field"><span>${label}</span><input type="text" class="po-field-input" id="hst-reason" maxlength="200" autocomplete="off" placeholder="${hint}"></label>`;
  const after = () => `<div class="hbk-group">${row('In the hotel now', w.item.stock)}<div class="hbk-sum-row is-strong"><span>After this</span><b id="hst-after">-</b></div></div>`;

  function moveHtml(m) {
    const [text, sign] = WORDS[m.type] || ['Changed', Math.sign(m.change)];
    const n = m.type === 'count' ? m.change : sign * m.quantity;
    const small = [when(m.at), m.room_name && `Room ${m.room_name}`, m.by, m.reason].filter(Boolean).join(' · ');
    return `<div class="hbk-sum-row hst-move"><div class="htl-info"><b>${m.type === 'lost' ? `${m.quantity} lost or damaged by a guest` : text}</b><small>${escHtml(small)}</small></div>
      <div class="hst-n"><b class="${n > 0 ? 'is-in' : n < 0 ? 'is-out' : ''}">${n > 0 ? `+${n}` : n || '-'}</b><small>${m.stock_after} in hotel</small></div></div>`;
  }

  const STEPS = {
    view: {
      title: 'Stock',
      html: () => {
        const i = w.item;
        return `${top(i.is_low ? (i.stock ? 'Low stock' : 'Nothing left') : 'Stock of this item')}
          <div class="hbk-group">${row('In the hotel', i.stock)}${i.kind === 'lend' || i.with_guests ? row('With guests', i.with_guests) + row('All together', i.stock + i.with_guests, 'is-strong') : ''}</div>
          <div class="hbk-head">History</div><div class="hbk-group">${w.history.map(moveHtml).join('')}</div><div class="htl-pager hst-pager" id="hst-pager"></div>`;
      },
      foot: () => button('close', 'Close') + button('remove', 'Remove') + button('count', 'Count') + button('add', 'Add stock', true),
      ready: () => Pager.paint($('#hst-pager'), w.meta, ['change', 'changes'], { fixed: true }),
    },
    add: {
      title: 'Add Stock', narrow: true, save: 'Add stock', least: 1, next: n => w.item.stock + n,
      html: () => `${top('New items that came to the hotel')}${quantity('How many came', 1)}${note('Note (optional)', 'e.g. found in the store room')}${after()}
        <p class="htl-hint">Did you pay for them? Use Buy items, so the cost is saved too.</p>`,
      done: n => `${n} x ${w.item.name} added`,
    },
    remove: {
      title: 'Remove Stock', narrow: true, save: 'Remove', least: 1, next: n => w.item.stock - n,
      html: () => `${top('Broken, lost or used by the hotel')}${quantity('How many', 1)}${note('Reason <span class="mac-required">*</span>', 'Why is it gone?')}
        <div class="htl-chips hst-chips">${REASONS.map(r => `<button type="button" class="htl-chip" data-reason="${r}">${r}</button>`).join('')}</div>${after()}
        <p class="htl-hint">A guest lost it? Use Lost in Guest Requests, so it can go on the bill.</p>`,
      check: n => n > w.item.stock ? `Only ${w.item.stock} in the hotel.` : !$('#hst-reason').value.trim() ? 'Enter a reason.' : '',
      done: n => `${n} x ${w.item.name} removed`,
    },
    count: {
      title: 'Count Stock', narrow: true, save: 'Save count', least: 0, next: n => n,
      html: () => `${top(w.item.with_guests ? `Do not count the ${w.item.with_guests} with guests` : 'Count what is in the hotel')}${quantity('How many did you count', 0)}${note('Note (optional)', 'e.g. monthly count')}${after()}`,
      done: () => `${w.item.name}: count saved`,
    },
  };

  function showError(msg) {
    $('#hst-err').textContent = msg;
    $('#hst-err').style.display = msg ? '' : 'none';
    if (msg) $('#hst-err').scrollIntoView({ block: 'nearest' });
  }

  function draw(step, slide = '') {
    const s = STEPS[w.step = step];
    $('#hst-window').classList.toggle('is-narrow', !!s.narrow);
    $('#hst-title').textContent = s.title;
    $('#hst-form').className = slide;
    $('#hst-form').innerHTML = s.html();
    $('#hst-footer').innerHTML = s.foot ? s.foot() : back() + button('save', s.save, true);
    s.ready?.();
    showError('');
  }

  function go(step, slide) {
    macGlideSize($('#hst-window'), () => draw(step, slide));
    $('#hst-qty')?.focus({ preventScroll: true });
  }

  function paintAfter() {
    const s = STEPS[w.step], n = num('#hst-qty');
    if (!s.next) return;
    const to = Number.isInteger(n) && n >= s.least ? s.next(n) : null, diff = to - w.item.stock;
    $('#hst-after').textContent = to === null || to < 0 ? '-' : w.step === 'count' && diff ? `${to} (${diff > 0 ? '+' : ''}${diff})` : to;
  }

  const ask = page => API.hotelStock(w.id, { page, per_page: Pager.size() }).catch(() => ({ status: 0 }));

  /** step: view, or straight to add from the card. after runs when something was changed. */
  async function open(id, step, btn, after) {
    if (opening || busy) return;
    opening = true;
    const icon = btn.querySelector('i'), was = icon.className;
    icon.className = 'fa fa-spinner fa-spin';
    btn.disabled = true;
    w = { id, direct: step !== 'view', after };
    const res = await ask(1);
    opening = false;
    icon.className = was;
    btn.disabled = false;
    if (res.status !== 200) { w = null; toast(errorOf(res, 'Could not load the stock'), 'error'); return; }
    Object.assign(w, res.body.data);
    draw(step);
    _rstPoWinShow($('#hst-modal'));
    $('#hst-qty')?.focus({ preventScroll: true });
  }

  function close() {
    if (busy || !w) return;
    _rstPoWinHide($('#hst-modal'));
    w = null;
  }

  async function page(n) {
    if (busy) return;
    const mine = w, res = await ask(n);
    if (w !== mine || w.step !== 'view') return;
    if (res.status !== 200) return showError(errorOf(res, 'Could not load the history'));
    Object.assign(w, res.body.data);
    draw('view');
  }

  async function save() {
    if (busy || !w || w.step === 'view') return;
    const s = STEPS[w.step], n = num('#hst-qty');
    const problem = !Number.isInteger(n) || n < s.least ? 'Enter how many, as a whole number.' : s.check?.(n) || '';
    showError(problem);
    if (problem) return;
    busy = true;
    const restore = _rstPoBtnBusy($('#hst-footer .po-btn-primary'), 'Saving...');
    let res;
    try {
      res = await API.hotelStockChange(w.id, { type: w.step, quantity: n, reason: $('#hst-reason').value.trim() || null, per_page: Pager.size() });
    } catch { res = { status: 0 }; } finally { busy = false; restore(); }
    if (res.status !== 200) return showError(errorOf(res, 'Could not save. Try again.'));
    toast(s.done(n), 'success');
    w.after?.();
    if (w.direct) return close();
    Object.assign(w, res.body.data);
    go('view', 'htl-slide-back');
  }

  // ── Wiring ──────────────────────────────────────────────────────────────
  $('#hst-footer').addEventListener('click', e => {
    const act = e.target.closest('[data-hst]')?.dataset.hst;
    if (!act || busy || !w) return;
    if (act === 'close') close();
    else if (act === 'save') save();
    else if (act === 'back') go('view', 'htl-slide-back');
    else go(act, 'htl-slide-next');
  });
  $('#hst-close').addEventListener('click', close);
  $('#hst-modal').addEventListener('mousedown', e => { if (e.target.id === 'hst-modal') close(); });
  $('#hst-form').addEventListener('input', () => { showError(''); paintAfter(); });
  $('#hst-form').addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.tagName === 'INPUT') { e.preventDefault(); save(); } });
  $('#hst-form').addEventListener('click', e => {
    const reason = e.target.closest('[data-reason]')?.dataset.reason;
    if (reason) { $('#hst-reason').value = reason; showError(''); }
  });
  Pager.mount($('#hst-form'), page); // the bar is drawn again with every page, so the box listens

  return { open };
})();
