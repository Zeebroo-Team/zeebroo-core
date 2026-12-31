'use strict';

// Restaurant POS: Room Service. Food for a hotel guest who is in the hotel now. The room is chosen
// before the order is sent; the kitchen sees it and the payment window has it chosen already.
// Only for a business with Hotel Management. The open orders are in js/restaurant-open-orders.js.
// Server side: OrderService::roomFields. Load after app.js and restaurant-room-charge.js.
window.RstRoomService = (() => {
  const TAB  = 'room_service';
  const over = $('#rrs-modal');
  const list = $('#rrs-list');
  const save = $('#rrs-save');
  let rooms = null;  // [{ stay_id, room_name, guest }], null = loading
  let picked = null; // stay_id
  let error = '';
  let query = '';
  let ask = 0;       // an answer for a window that was closed is dropped
  let cart = null;   // the order the room is for
  let answer = null; // ends the promise of pick()
  let waiting = null;

  const nameOf = name => window.RstRoom.nameOf({ room_name: name });
  const chosen = () => rooms?.find(r => r.stay_id === picked) || null;

  const cards = () => {
    const q = query.trim().toLowerCase();
    return rooms.filter(r => !q || `${r.room_name} ${r.guest}`.toLowerCase().includes(q)).map(r => {
      const on = r.stay_id === picked;
      return `<button type="button" class="rrm-card${on ? ' is-on' : ''}" role="radio" aria-checked="${on}" data-stay="${r.stay_id}">
        <i class="fa ${on ? 'fa-circle-check' : 'fa-circle'}"></i><b>${escHtml(nameOf(r.room_name))}</b><small>${escHtml(r.guest)}</small></button>`;
    }).join('') || '<p class="rrm-note">No room or guest with this name.</p>';
  };

  function drawList() {
    save.disabled = !chosen();
    if (error) list.innerHTML = `<p class="rrm-note">${escHtml(error)}</p><button type="button" class="rst-pay-quick-btn rrm-again" data-again>Try again</button>`;
    else if (!rooms) list.innerHTML = '<p class="rrm-note"><i class="fa fa-spinner fa-spin"></i> Loading rooms</p>';
    else if (!rooms.length) list.innerHTML = '<p class="rrm-note">No guest is checked in now. Check the guest in at Hotel, Front Desk first.</p>';
    else {
      list.innerHTML = `${rooms.length > 8 ? `<input type="search" class="rrm-find" placeholder="Room or guest" aria-label="Find a room or guest" value="${escAttr(query)}">` : ''}
        <div class="rrm-cards" role="radiogroup" aria-label="Room">${cards()}</div>`;
    }
  }

  async function load() {
    const mine = ++ask;
    rooms = null; error = '';
    drawList();
    const res = await API.rstRooms();
    if (mine !== ask) return;
    if (res.offline || [0, 502, 503, 504].includes(res.status)) error = 'Room service needs an internet connection.';
    else if (res.status !== 200) error = res.body?.message || 'Could not load the rooms.';
    else rooms = res.body?.data || [];
    if (!chosen()) picked = null;
    drawList();
    (list.querySelector('.rrm-find') || list.querySelector('.rrm-card'))?.focus({ preventScroll: true });
  }

  /** Ask for the room of the order being typed. Resolves to true once it has one. */
  function pick() {
    if (waiting) return waiting;
    cart   = _rstPosGetCart();
    picked = cart.stayId;
    query  = '';
    waiting = new Promise(resolve => { answer = resolve; });
    _rstPoWinShow(over);
    load();
    return waiting;
  }

  function close(ok) {
    if (!waiting) return;
    ask++;
    waiting = null;
    _rstPoWinHide(over);
    answer(ok);
  }

  function take() {
    const room = chosen();
    if (!room) return;
    // The guest of the room is the customer, unless another name was typed
    if (!cart.custName || cart.custName === cart.roomGuest) cart.custName = room.guest;
    Object.assign(cart, { stayId: room.stay_id, roomName: room.room_name, roomGuest: room.guest });
    if (_rstPosGetCart() === cart) { _rstPosFillFields(); _rstPosRenderCart(); }
    close(true);
  }

  /** Room Service or New order was clicked: a new order starts with the room. */
  function start() {
    const listed = $('#rst-pos-cart').classList.contains('roo-open');
    if (_rstPos.activeTab === TAB && !listed && !_rstPosGetCart().stayId) pick();
  }

  /** The Room line of the order panel. Once the order is sent only the hotel can change the room. */
  function draw() {
    const on = _rstPosOrderType(_rstPos.activeTab) === TAB;
    $('#rst-pos-room-row').style.display = on ? '' : 'none';
    if (!on) return;
    const c = _rstPosGetCart();
    const btn = $('#rst-pos-room');
    btn.textContent = c.roomName ? nameOf(c.roomName) : 'Choose room';
    btn.disabled = !!window.RstOpenOrders.billId(_rstPos.activeTab);
    btn.classList.toggle('is-empty', !c.roomName);
  }

  /** The guest left before the order was sent: ask again. */
  function forget(c) {
    Object.assign(c, { stayId: null, roomName: '', roomGuest: '' });
    draw();
  }

  $('#rst-pos-room').addEventListener('click', pick);
  $('#rrs-close').addEventListener('click', () => close(false));
  $('#rrs-cancel').addEventListener('click', () => close(false));
  save.addEventListener('click', take);
  over.addEventListener('mousedown', e => { if (e.target === over) close(false); });
  list.addEventListener('click', e => {
    if (e.target.closest('[data-again]')) { load(); return; }
    const card = e.target.closest('[data-stay]');
    if (!card) return;
    picked = Number(card.dataset.stay);
    // Changed in place: a card that is drawn again would lose the double-click
    list.querySelectorAll('.rrm-card').forEach(c => {
      const on = c === card;
      c.classList.toggle('is-on', on);
      c.setAttribute('aria-checked', on);
      c.querySelector('i').className = `fa ${on ? 'fa-circle-check' : 'fa-circle'}`;
    });
    save.disabled = false;
  });
  list.addEventListener('dblclick', e => { if (e.target.closest('[data-stay]')) take(); });
  list.addEventListener('input', e => {
    if (!e.target.matches('.rrm-find')) return;
    query = e.target.value;
    list.querySelector('.rrm-cards').innerHTML = cards();
  });

  return { TAB, pick, start, draw, forget, nameOf };
})();
