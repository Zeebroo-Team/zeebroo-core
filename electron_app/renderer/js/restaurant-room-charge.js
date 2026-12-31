'use strict';

// Restaurant payment window: "Room". The bill goes to a hotel guest who is in the hotel now and is
// paid at check-out. Only for a business with Hotel Management, for whole table and takeaway bills.
// Server side: RoomChargeApiController. The window itself is _rstPay in app.js. Load after app.js.
window.RstRoom = (() => {
  const box = $('#rst-pay-rooms');
  let rooms = null;  // [{ stay_id, room_name, guest }], null = not loaded yet
  let picked = null; // stay_id
  let own = null;    // the room this food was ordered for: first in the list
  let error = '';
  let query = '';
  let ask = 0;       // an answer for a window that was closed is dropped

  const nameOf = r => /^room\b/i.test(r.room_name) ? r.room_name : `Room ${r.room_name}`;
  const chosen = () => rooms?.find(r => r.stay_id === picked) || null;

  /** Not for a split bill, and not for a delivery. */
  const allowed = bill => hasFeature('hotel_management') && _rstPay.mode === 'all' && !(bill.paid > 0)
    && bill.orders.length > 0 && bill.orders.every(o => o.order_type !== 'delivery');

  /** A new bill is opened in the payment window. Returns the room of a room service bill: it is chosen already. */
  function reset(orders = []) {
    ask++;
    rooms = null; error = ''; query = '';
    const stay = orders[0]?.stay_id || null;
    picked = own = stay && orders.every(o => o.order_type === 'room_service' && o.stay_id === stay) ? stay : null;
    return own;
  }

  async function load() {
    const mine = ++ask;
    rooms = null; error = '';
    draw();
    const res = await API.rstRooms();
    if (mine !== ask) return;
    if (res.offline || [0, 502, 503, 504].includes(res.status)) error = 'Charging to a room needs an internet connection.';
    else if (res.status !== 200) error = res.body?.message || 'Could not load the rooms.';
    else rooms = (res.body?.data || []).sort((a, b) => (b.stay_id === own) - (a.stay_id === own));
    if (!chosen()) picked = null;
    draw();
  }

  const cards = () => {
    const q = query.trim().toLowerCase();
    const list = rooms.filter(r => !q || `${r.room_name} ${r.guest}`.toLowerCase().includes(q));
    return list.map(r => {
      const on = r.stay_id === picked;
      return `<button type="button" class="rrm-card${on ? ' is-on' : ''}" role="radio" aria-checked="${on}" data-stay="${r.stay_id}">
        <i class="fa ${on ? 'fa-circle-check' : 'fa-circle'}"></i><b>${escHtml(nameOf(r))}</b><small>${escHtml(r.guest)}</small></button>`;
    }).join('') || '<p class="rrm-note">No room or guest with this name.</p>';
  };

  function draw() {
    if (error) box.innerHTML = `<p class="rrm-note">${escHtml(error)}</p><button type="button" class="rst-pay-quick-btn rrm-again" data-again>Try again</button>`;
    else if (!rooms) box.innerHTML = '<p class="rrm-note"><i class="fa fa-spinner fa-spin"></i> Loading rooms</p>';
    else if (!rooms.length) box.innerHTML = '<p class="rrm-note">No guest is checked in now.</p>';
    else {
      box.innerHTML = `<div class="rst-pay-recv-lbl">Charge to</div>
        ${rooms.length > 8 ? `<input type="search" class="rrm-find" placeholder="Room or guest" aria-label="Find a room or guest" value="${escAttr(query)}">` : ''}
        <div class="rrm-cards" role="radiogroup" aria-label="Room">${cards()}</div>
        <p class="rrm-note">The guest pays at check-out.</p>`;
    }
    label();
  }

  function label() {
    const btn = $('#rst-pay-confirm');
    if (btn.disabled) return;
    const r = chosen();
    btn.innerHTML = `<i class="fa fa-bed"></i> ${r ? `Charge to ${escHtml(nameOf(r))}` : 'Charge to room'}`;
  }

  /** Runs after the payment window is drawn: shows Room when this bill can use it, and the list when it is chosen. */
  function sync() {
    const can = allowed(_rstPayBill());
    $('#rst-pay-room').style.display = can ? '' : 'none';
    if (_rstPay.method === 'room' && !can) {
      _rstPay.method = 'cash';
      $$('#rst-pay-modal .rst-pay-method-btn').forEach(b => b.classList.toggle('active', b.dataset.method === 'cash'));
      $('#rst-pay-cash-section').style.display = '';
    }
    const on = _rstPay.method === 'room';
    box.style.display = on ? '' : 'none';
    if (!on) return;
    if (rooms) draw(); else load();
  }

  /** The confirm button, when Room is chosen. */
  async function charge(bill) {
    const room = chosen();
    if (!room) { toast(rooms?.length ? 'Choose a room' : 'There is no room to charge', 'warning'); return; }
    const btn = $('#rst-pay-confirm');
    btn.disabled = true;
    btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Charging…';
    let res;
    try {
      res = await API.rstChargeToRoom({ order_ids: bill.orders.map(o => o.id), stay_id: room.stay_id, total: bill.total, today: window.HotelTab.today() });
    } finally { btn.disabled = false; }
    if (res.status !== 200) {
      const errors = res.body?.errors || {};
      toast(res.offline || [0, 502, 503, 504].includes(res.status) ? 'Charging to a room needs an internet connection.'
        : Object.values(errors).flat()[0] || res.body?.message || 'Could not charge the room', 'error');
      if (errors.stay_id) load(); else label(); // the guest left meanwhile
      return;
    }
    $('#rst-pay-modal').style.display = 'none';
    toast(`Charged to ${nameOf(room)}, ${room.guest}`, 'success');
    // Before the tab is cleared. Not awaited: the bill is charged, also when the printer fails
    window.rstReceiptRoomSlip(bill.orders, { room: nameOf(room), guest: room.guest, by: res.body?.data?.by });
    _rstPosFinishBill(_rstPay.tabKey);
    _rstPay.onPaid?.();
  }

  box.addEventListener('click', e => {
    if ($('#rst-pay-confirm').disabled) return;
    if (e.target.closest('[data-again]')) { load(); return; }
    const card = e.target.closest('[data-stay]');
    if (!card) return;
    picked = Number(card.dataset.stay);
    // Changed in place: a card that is drawn again would lose the double-click
    box.querySelectorAll('.rrm-card').forEach(c => {
      const on = c === card;
      c.classList.toggle('is-on', on);
      c.setAttribute('aria-checked', on);
      c.querySelector('i').className = `fa ${on ? 'fa-circle-check' : 'fa-circle'}`;
    });
    label();
  });
  box.addEventListener('dblclick', e => { if (e.target.closest('[data-stay]')) $('#rst-pay-confirm').click(); });
  box.addEventListener('input', e => {
    if (!e.target.matches('.rrm-find')) return;
    query = e.target.value;
    box.querySelector('.rrm-cards').innerHTML = cards();
  });

  return { reset, sync, charge, nameOf };
})();
