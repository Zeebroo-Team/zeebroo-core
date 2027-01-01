'use strict';

// Hotel: food that guests order on the guest page (the QR code in the room). One window: who ordered what, and
// Accept or Decline. Accept makes a Room Service order and prints the kitchen tickets of this PC.
// It opens from the pop-up, from Guest Requests, and from the Room Orders button in the Restaurant POS.
// Server side: Modules/Hotel FoodOrderApiController. Load after hotel-requests.js and before hotel-guest-page.js.
window.HotelFood = (() => {
  const { errorOf } = window.HotelTab;
  let list = [];   // the orders that wait, the oldest first
  let at = 0;      // the one on screen
  let busy = false;
  let isOpen = false;
  let after = null; // runs when the window closes
  let noPrinter = false;

  const when = iso => iso ? new Date(iso).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' }) : '';
  const button = (act, text, main) => `<button type="button" class="${main ? 'po-btn-primary' : 'po-btn-ghost'}" data-hfo="${act}">${text}</button>`;

  /** The red number in the Restaurant POS. */
  function count(n) {
    const btn = $('#hfo-pos');
    btn.style.display = n ? '' : 'none';
    btn.querySelector('b').textContent = n;
  }

  function showError(msg) {
    $('#hfo-err').textContent = msg;
    $('#hfo-err').style.display = msg ? '' : 'none';
    if (msg) $('#hfo-err').scrollIntoView({ block: 'nearest' });
  }

  function draw() {
    const o = list[at];
    showError('');
    if (!o) {
      $('#hfo-form').innerHTML = '<p class="htl-hint hfo-none">No food orders are waiting. Somebody may have answered already.</p>';
      $('#hfo-footer').innerHTML = button('close', 'Close', true);
      return;
    }
    const row = (left, right, small = '', strong = false) => `<div class="hbk-sum-row${strong ? ' is-strong' : ''}"><span>${escHtml(left)}${small ? `<small>${escHtml(small)}</small>` : ''}</span><b>${escHtml(right)}</b></div>`;
    $('#hfo-form').innerHTML = `<div class="hbk-sum-top"><span class="htl-card-ico"><i class="fa fa-utensils"></i></span>
        <div class="hbk-sum-name">Room ${escHtml(o.room_name)}</div><div class="hbl-sub">${escHtml(o.guest)} - ${escHtml(when(o.asked_at))}</div></div>
      ${list.length > 1 ? `<div class="hfo-step"><button type="button" class="htl-btn" data-hfo="prev" title="The order before this one"${at ? '' : ' disabled'}><i class="fa fa-chevron-left"></i></button>
        <span>Order ${at + 1} of ${list.length}</span><button type="button" class="htl-btn" data-hfo="next" title="The next order"${at < list.length - 1 ? '' : ' disabled'}><i class="fa fa-chevron-right"></i></button></div>` : ''}
      <div class="hbk-group hfo-items">${o.items.map(i => row(`${i.quantity} x ${i.name}`, formatMoney(i.amount), i.options)).join('')}${row('Total', formatMoney(o.total), 'Before service charge and tax', true)}</div>
      ${o.note ? `<div class="hbk-group"><div class="hbk-sum-row"><span>Note: ${escHtml(o.note)}</span></div></div>` : ''}
      ${o.sold_out.length ? `<p class="htl-hint hfo-warn"><i class="fa fa-triangle-exclamation"></i> Sold out now: ${escHtml(o.sold_out.join(', '))}. Ask the kitchen first.</p>` : ''}
      ${noPrinter ? '<p class="htl-hint">This PC has no kitchen printer. The order shows on the Kitchen Display. For a printed ticket, accept it on the PC in the restaurant.</p>' : ''}`;
    $('#hfo-footer').innerHTML = button('close', 'Close') + button('decline', 'Decline') + button('accept', 'Accept', true);
  }

  /** id: the order to show first. then: runs when the window closes. */
  async function open(id = null, then = null) {
    if (busy || isOpen) return;
    busy = true;
    const [res, printers] = await Promise.all([API.hotelFoodOrders().catch(() => ({ status: 0 })), kitchenPrinters()]);
    busy = false;
    if (res.status !== 200 || res.offline || !res.body?.data) { toast(errorOf(res, 'Could not load the food orders'), 'error'); then?.(); return; }
    after = then;
    noPrinter = !printers;
    take(res.body.data.waiting, id);
    draw();
    isOpen = true;
    _rstPoWinShow($('#hfo-modal'));
  }

  function take(waiting, id = null) {
    list = waiting;
    const found = list.findIndex(o => o.id === id);
    at = found >= 0 ? found : Math.min(at, Math.max(0, list.length - 1));
    count(list.length);
  }

  /** Does this PC print kitchen tickets? In a browser it never does. */
  async function kitchenPrinters() {
    if (!window.electronAPI?.printKitchenTicket) return false;
    try { return Object.values(await window.electronAPI.getKitchenPrinters() || {}).some(p => p?.name); } catch { return false; }
  }

  function close() {
    if (busy || !isOpen) return;
    isOpen = false;
    _rstPoWinHide($('#hfo-modal'));
    const run = after;
    after = null;
    run?.();
  }

  async function answer(what, btn) {
    const o = list[at];
    if (what === 'decline' && !await _rstAsk(`Decline the food order of room ${o.room_name}?`, 'The guest sees that it is not possible and is asked to call reception.', 'Decline')) return;
    if (busy || !isOpen || list[at] !== o) return;
    busy = true;
    showError('');
    const restore = _rstPoBtnBusy(btn, 'Please wait...');
    let res;
    try { res = await API.hotelFoodOrderDo(o.id, what); } catch { res = { status: 0 }; } finally { busy = false; restore(); }
    if (res.status !== 200) {
      const msg = errorOf(res, 'This did not work. Try again.');
      const now = await API.hotelFoodOrders().catch(() => ({ status: 0 })); // somebody else may have answered
      if (now.status === 200 && !now.offline && isOpen) { take(now.body.data.waiting, o.id); draw(); }
      showError(msg);
      return;
    }
    const { waiting, ticket } = res.body.data;
    take(waiting);
    if (list.length) draw(); else close();
    window.HotelTab.refreshAlerts();
    window.HotelRequests.refresh();
    if (!ticket) return;
    toast(`Room ${ticket.room_name}: order ${ticket.order_number} is sent to the kitchen`, 'info');
    // With the ticket preview on, this waits until it is closed
    try { await window.rstKitchenPrint?.(ticket, ticket.items); }
    catch (err) { toast(`Kitchen ticket not printed: ${err?.message || err}. Print it from the order in Restaurant.`, 'error'); }
  }

  // ── Wiring ──────────────────────────────────────────────────────────────
  $('#hfo-pos').addEventListener('click', () => open());
  $('#hfo-close').addEventListener('click', close);
  $('#hfo-modal').addEventListener('mousedown', e => { if (e.target.id === 'hfo-modal') close(); });
  $('#hfo-window').addEventListener('click', e => {
    const b = e.target.closest('[data-hfo]');
    if (!b || busy) return;
    const what = b.dataset.hfo;
    if (what === 'close') close();
    else if (what === 'prev' || what === 'next') { at += what === 'next' ? 1 : -1; draw(); }
    else answer(what, b);
  });

  return { open, count };
})();
