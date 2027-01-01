'use strict';

// Hotel: tours and taxis that guests ask for on the guest page (the QR code in the room). One window: who wants what,
// the price, who takes the money, and Accept or Decline. Accept makes a booking in Tours & Taxi.
// It opens from the pop-up, from Guest Requests, and from the From Rooms button in Tours & Taxi.
// Server side: Modules/Hotel TourRequestApiController. Load after hotel-requests.js and before hotel-guest-page.js.
window.HotelTourAsk = (() => {
  const { errorOf, today } = window.HotelTab;
  const PAY = { room: ['On the room bill', 'The hotel takes the money'], direct: ['To the provider', 'The guest pays the provider'] };
  let list = [];   // the requests that wait, the oldest first
  let at = 0;      // the one on screen
  let typed = {};  // request id: { price, pay_by }, kept while looking at another one
  let busy = false;
  let isOpen = false;
  let after = null; // runs when the window closes

  const when = iso => iso ? new Date(iso).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' }) : '';
  const button = (act, text, main) => `<button type="button" class="${main ? 'po-btn-primary' : 'po-btn-ghost'}" data-hta="${act}">${text}</button>`;
  const row = (left, right) => right ? `<div class="hbk-sum-row"><span>${escHtml(left)}</span><b>${escHtml(right)}</b></div>` : '';

  /** The red number in Tours & Taxi. */
  function count(n) {
    const btn = $('#hta-btn');
    btn.style.display = n ? '' : 'none';
    btn.querySelector('b').textContent = n;
  }

  function showError(msg) {
    $('#hta-err').textContent = msg;
    $('#hta-err').style.display = msg ? '' : 'none';
    if (msg) $('#hta-err').scrollIntoView({ block: 'nearest' });
  }

  /** Why it cannot be accepted, or ''. */
  const problem = o => !o.company ? 'This service was deleted. Decline this request and call the guest.'
    : o.safety.status === 'blocked' ? 'This provider is blocked. Decline this request and call the guest.'
    : o.service_date < today() ? 'The day of this request has passed. Decline it and call the guest.' : '';

  function draw() {
    const o = list[at];
    showError('');
    if (!o) {
      $('#hta-form').innerHTML = '<p class="htl-hint hfo-none">No tours or taxis are waiting. Somebody may have answered already.</p>';
      $('#hta-footer').innerHTML = button('close', 'Close', true);
      return;
    }
    const t = typed[o.id] ??= { price: String(o.price), pay_by: 'room' }, stop = problem(o);
    $('#hta-form').innerHTML = `<div class="hbk-sum-top"><span class="htl-card-ico"><i class="fa ${o.kind === 'taxi' ? 'fa-taxi' : 'fa-map-location-dot'}"></i></span>
        <div class="hbk-sum-name">${escHtml(o.name)}</div><div class="hbl-sub">Room ${escHtml(o.room_name)} - ${escHtml(o.guest)} - asked at ${escHtml(when(o.asked_at))}</div></div>
      ${list.length > 1 ? `<div class="hfo-step"><button type="button" class="htl-btn" data-hta="prev" title="The request before this one"${at ? '' : ' disabled'}><i class="fa fa-chevron-left"></i></button>
        <span>Request ${at + 1} of ${list.length}</span><button type="button" class="htl-btn" data-hta="next" title="The next request"${at < list.length - 1 ? '' : ' disabled'}><i class="fa fa-chevron-right"></i></button></div>` : ''}
      <div class="hbk-group hfo-items">${row('When', window.HotelTours.whenOf(o))}${row('People', String(o.people))}${row('Pickup', o.pickup || 'Not written')}${row('Note', o.note)}${row('Provider', o.company)}${row('Provider phone', o.company_phone)}</div>
      ${stop ? `<p class="htl-hint hfo-warn"><i class="fa fa-triangle-exclamation"></i> ${stop}</p>` : `${window.HotelTours.warn(o.safety, o.service_date)}
      <div class="hbk-head">How the guest pays</div><div class="hbk-packs" role="radiogroup" aria-label="How the guest pays">${Object.entries(PAY).map(([k, [name, text]]) => `<button type="button" class="hbk-pack${k === t.pay_by ? ' is-on' : ''}" role="radio" aria-checked="${k === t.pay_by}" data-pay="${k}" title="${text}">
        <i class="fa ${k === t.pay_by ? 'fa-circle-check' : 'fa-circle'}"></i><b>${name}</b><small>${text}</small></button>`).join('')}</div>
      <label class="mac-field">Price for ${o.people === 1 ? '1 person' : `${o.people} people`}<input type="number" class="po-field-input" id="hta-price" min="0" step="0.01" value="${escAttr(t.price)}" data-wheel-blur></label>
      <p class="htl-hint">The guest saw ${escHtml(formatMoney(o.price))}. Call the provider first, then click Accept. You can add the driver in Tours &amp; Taxi, and the guest sees it on the phone.</p>`}`;
    $('#hta-footer').innerHTML = button('close', 'Close') + button('decline', 'Decline', !!stop) + (stop ? '' : button('accept', 'Accept', true));
  }

  /** id: the request to show first. then: runs when the window closes. */
  async function open(id = null, then = null) {
    if (busy || isOpen) return;
    busy = true;
    const res = await API.hotelTourRequests().catch(() => ({ status: 0 }));
    busy = false;
    if (res.status !== 200 || res.offline || !res.body?.data) { toast(errorOf(res, 'Could not load the requests'), 'error'); then?.(); return; }
    after = then;
    typed = {};
    take(res.body.data.waiting, id);
    draw();
    isOpen = true;
    _rstPoWinShow($('#hta-modal'));
  }

  function take(waiting, id = null) {
    list = waiting;
    const found = list.findIndex(o => o.id === id);
    at = found >= 0 ? found : Math.min(at, Math.max(0, list.length - 1));
    count(list.length);
  }

  function close() {
    if (busy || !isOpen) return;
    isOpen = false;
    _rstPoWinHide($('#hta-modal'));
    const run = after;
    after = null;
    run?.();
  }

  async function answer(what, btn) {
    const o = list[at], t = typed[o.id];
    if (what === 'accept' && (t.price === '' || !(Number(t.price) >= 0))) return showError('Enter the price. Use 0 when it is free.');
    if (what === 'decline' && !await _rstAsk(`Decline ${o.name} for room ${o.room_name}?`, 'The guest sees that it is not possible and is asked to call reception.', 'Decline')) return;
    if (busy || !isOpen || list[at] !== o) return;
    busy = true;
    showError('');
    const restore = _rstPoBtnBusy(btn, 'Please wait...');
    let res;
    try { res = await API.hotelTourRequestDo(o.id, what, what === 'accept' ? { price: Number(t.price), pay_by: t.pay_by, today: today() } : {}); } catch { res = { status: 0 }; } finally { busy = false; restore(); }
    if (res.status !== 200) {
      const msg = errorOf(res, 'This did not work. Try again.');
      const now = await API.hotelTourRequests().catch(() => ({ status: 0 })); // somebody else may have answered
      if (now.status === 200 && !now.offline && isOpen) { take(now.body.data.waiting, o.id); draw(); }
      showError(msg);
      return;
    }
    take(res.body.data.waiting);
    if (list.length) draw(); else close();
    window.HotelTab.refreshAlerts();
    window.HotelRequests.refresh();
    const seesTours = hasMemberPerm('hotel_tours');
    if (seesTours && $('#panel-hotel').classList.contains('active') && $('#hotel-tours-view').style.display !== 'none') window.HotelTours.load();
    if (what === 'accept') toast(`Room ${o.room_name}: ${o.name} is booked.${seesTours ? ' Click to add the driver' : ''}`, 'info', seesTours ? () => window.HotelTab.go('tours') : undefined);
  }

  // ── Wiring ──────────────────────────────────────────────────────────────
  $('#hta-btn').addEventListener('click', () => open());
  $('#hta-close').addEventListener('click', close);
  $('#hta-modal').addEventListener('mousedown', e => { if (e.target.id === 'hta-modal') close(); });
  $('#hta-form').addEventListener('input', e => { if (e.target.id === 'hta-price') { typed[list[at].id].price = e.target.value; showError(''); } });
  $('#hta-window').addEventListener('click', e => {
    if (busy) return;
    const pay = e.target.closest('[data-pay]'), b = e.target.closest('[data-hta]');
    if (pay) { typed[list[at].id].pay_by = pay.dataset.pay; draw(); $(`#hta-form [data-pay="${pay.dataset.pay}"]`).focus({ preventScroll: true }); return; }
    if (!b) return;
    const what = b.dataset.hta;
    if (what === 'close') close();
    else if (what === 'prev' || what === 'next') { at += what === 'next' ? 1 : -1; draw(); }
    else answer(what, b);
  });

  return { open, count };
})();
