'use strict';

// Hotel > Rooms & Rates: a list of rooms, room types, seasonal rates, packages and the
// services and items guests can ask for. The bill settings (service charge, tax) and the USD and EUR rates open from here too.
// Server side: Modules/Hotel RoomApiController + RateApiController. Changes need the internet.
window.HotelRooms = (() => {
  const { errorOf, plural, today, niceDate, floorLabel, byFloor, twoLines: two } = window.HotelTab;
  const VIEWS = {
    rooms:    { add: 'Add Room',      form: 'room', hint: 'Add one room, such as 101' },
    types:    { add: 'Add Room Type', form: 'type', hint: 'Add a kind of room with its price, such as Deluxe' },
    seasons:  { add: 'Add Season',    form: 'season', hint: 'Set other room prices between two dates' },
    packages: { add: 'Add Package',   form: 'package', hint: 'Add what comes with the room, such as breakfast' },
    extras:   { add: 'Add Item',      form: 'extra', hint: 'Add something guests can ask for' },
  };
  const CONDITION_HINTS = { clean: 'Ready for a guest', dirty: 'Needs cleaning', out_of_order: 'Cannot be used now, for example for repairs' };
  const FILTERS = {
    all:          () => true,
    vacant:       r => !r.is_occupied && r.condition !== 'out_of_order',
    occupied:     r => r.is_occupied,
    clean:        r => r.condition === 'clean',
    dirty:        r => r.condition === 'dirty',
    out_of_order: r => r.condition === 'out_of_order',
  };

  const st = { view: 'rooms', rooms: [], types: [], seasons: [], packages: [], extras: [], tonight: [], billing: null, currency: null, q: '', status: 'all', loaded: false, seq: 0 };
  // The open window: which form, the item being edited, and the room form to go back to
  const win = { kind: null, item: null, back: null, saving: false };

  const typeOf = room => st.types.find(t => t.id === room.room_type_id);

  /** Price of a room type tonight, and what changes it: a season or a special price (if any). */
  function tonight(type) {
    const d = today();
    const season = st.seasons.find(s => s.start_date <= d && s.end_date >= d);
    const seasonal = season?.prices.find(p => p.room_type_id === type.id);
    const normal = seasonal ? { price: seasonal.price_per_night, season: season.name } : { price: type.price_per_night, season: '' };
    const special = st.tonight.find(p => p.room_type_id === type.id);
    return special && special.price < normal.price ? { price: special.price, season: 'Special price' } : normal;
  }

  // ── Loading ─────────────────────────────────────────────────────────────
  async function load() {
    const seq = ++st.seq;
    if (!st.loaded) $('#htl-list').innerHTML = '<div class="finance-loading"><i class="fa fa-spinner fa-spin"></i> Loading rooms...</div>';
    const [rooms, rates] = await Promise.all([API.hotelRooms(), API.hotelRates(today())]);
    if (seq !== st.seq) return; // a newer load is on its way
    const failed = [rooms, rates].find(r => r.status !== 200);
    if (failed) {
      clear();
      $('#htl-list').innerHTML = `<div class="finance-empty"><div class="finance-empty-icon"><i class="fa fa-triangle-exclamation"></i></div>
        <p>${escHtml(errorOf(failed, 'Could not load rooms'))}</p>
        <button type="button" class="htl-btn" data-htl-act="retry">Try again</button></div>`;
      return;
    }
    st.rooms = rooms.body?.data || [];
    Object.assign(st, { types: [], seasons: [], packages: [], extras: [], tonight: [] }, rates.body?.data);
    st.loaded = true;
    render();
  }

  function clear() {
    Object.assign(st, { rooms: [], types: [], seasons: [], packages: [], extras: [], tonight: [], billing: null, currency: null, loaded: false });
    renderCounts();
    $('#htl-footer').textContent = '';
  }

  function show(view) {
    st.view = view;
    $$('.htl-seg-btn').forEach(b => {
      b.classList.toggle('active', b.dataset.htlView === view);
      b.setAttribute('aria-pressed', b.dataset.htlView === view);
    });
    $('#htl-search-wrap').style.display = view === 'rooms' ? '' : 'none';
    $('#htl-buy').style.display = view === 'extras' ? '' : 'none';
    $('#htl-status-tabs').style.display = view === 'rooms' ? '' : 'none';
    $('#panel-hotel .htl-legend[data-for="rooms"]').hidden = view !== 'rooms';
    $('#htl-add-label').textContent = VIEWS[view].add;
    $('#htl-add').title = VIEWS[view].hint;
    if (st.loaded) render();
    _sbSync(); // lights the matching ribbon button
  }

  // ── Lists ───────────────────────────────────────────────────────────────
  function renderCounts() {
    $$('#htl-status-tabs .rst-status-tab').forEach(b => {
      b.classList.toggle('active', b.dataset.status === st.status);
      b.querySelector('.rst-tab-cnt').textContent = st.rooms.filter(FILTERS[b.dataset.status]).length || '';
    });
  }

  const emptyHtml = (icon, title, text) => `<div class="finance-empty"><div class="finance-empty-icon"><i class="fa ${icon}"></i></div>
    <p>${title}</p><span>${text}</span></div>`;

  function render() {
    renderCounts();
    const list = $('#htl-list');
    if (st.view === 'rooms') { renderRooms(list); return; }
    const rows = st[st.view];
    const [word, icon, title, text, row] = {
      types:    ['room type', 'fa-layer-group', 'No room types yet', 'A room type sets the price and guest limit for its rooms, such as Deluxe or Sea View.', typeCard],
      seasons:  ['season', 'fa-calendar-days', 'No seasonal rates yet', 'Add a season to change prices between two dates, such as December or Easter.', seasonCard],
      packages: ['package', 'fa-mug-saucer', 'No packages yet', 'Add what guests can take with the room, such as Bed & Breakfast or Half Board.', packageCard],
      extras:   ['item', 'fa-bell-concierge', 'No services or items yet', 'Add what guests can ask for, such as laundry, a towel or an iron. You then pick it in Guest Requests.', extraCard],
    }[st.view];
    const low = st.view === 'extras' ? rows.filter(x => x.is_low).length : 0;
    $('#htl-footer').textContent = rows.length ? plural(rows.length, word) + (low ? ` · ${low} low on stock` : '') : '';
    list.innerHTML = rows.length ? `<div class="htl-cards">${rows.map(row).join('')}</div>` : emptyHtml(icon, title, escHtml(text));
  }

  function renderRooms(list) {
    const q = st.q.toLowerCase();
    const rows = st.rooms.filter(r => FILTERS[st.status](r)
      && (!q || [r.name, typeOf(r)?.name, r.floor, floorLabel(r), r.notes, r.guest?.name].some(v => String(v ?? '').toLowerCase().includes(q))));
    $('#htl-footer').textContent = st.rooms.length
      ? (rows.length === st.rooms.length ? '' : `${rows.length} of `) + plural(st.rooms.length, 'room') : '';
    if (!rows.length) {
      list.innerHTML = st.rooms.length
        ? emptyHtml('fa-bed', 'No rooms found', 'Try another search or status.')
        : emptyHtml('fa-bed', 'No rooms yet', 'Click Add Room to add the first room of your hotel.');
      return;
    }

    list.innerHTML = `<div class="htl-rooms"><table class="htl-table">
      <thead><tr><th>Room</th><th>Floor</th><th>Status</th><th>Guest</th><th class="num">Tonight</th><th>Room condition</th><th class="htl-col-notes">Notes</th><th></th></tr></thead>
      <tbody>${rows.sort(byFloor).map(roomRow).join('')}</tbody></table></div>`;
  }

  const cardRow = (label, value) => `<div class="htl-card-row"><span>${label}</span>${value}</div>`;
  const cardText = (label, text) => text ? cardRow(label, `<em title="${escAttr(text)}">${escHtml(text)}</em>`) : '';
  const state = (key, label) => `<b class="htl-state is-${escAttr(key)}">${label}</b>`;

  /** One card: icon, name and subtitle, a grouped list of rows, then optional buttons. */
  function cardHtml(item, tone, icon, sub, rows, acts = '') {
    return `<div class="htl-card is-${tone}" data-id="${item.id}">
      <div class="htl-card-top">
        <span class="htl-card-ico"><i class="fa ${icon}"></i></span>
        <div class="htl-info">
          <div class="htl-card-name" title="${escAttr(item.name)}">${escHtml(item.name)}</div>
          <div class="htl-card-sub">${sub}</div>
        </div>
        <button type="button" class="htl-btn is-icon" data-htl-act="edit" title="Edit" aria-label="Edit ${escAttr(item.name)}"><i class="fa fa-pen"></i></button>
        <button type="button" class="htl-btn is-icon is-danger" data-htl-act="delete" title="Delete" aria-label="Delete ${escAttr(item.name)}"><i class="fa fa-trash"></i></button>
      </div>
      <div class="htl-card-group">${rows}</div>
      ${acts ? `<div class="htl-card-acts">${acts}</div>` : ''}
    </div>`;
  }

  /** One line per room. The condition is set right in the row; clicking the row opens the form. */
  function roomRow(r) {
    const type = typeOf(r);
    const rate = type && tonight(type);
    const [key, label] = r.condition === 'out_of_order' ? ['ooo', 'Out of order'] : r.is_occupied ? ['occupied', 'Occupied'] : ['vacant', 'Vacant'];
    const name = escAttr(r.name);
    const none = '<span class="htl-none">-</span>';
    const choice = (condition, text) => {
      const on = r.condition === condition, blocked = condition === 'out_of_order' && r.is_occupied;
      return `<button type="button" class="is-${condition}" data-htl-act="status" data-set="${condition}" aria-pressed="${on}"${blocked ? ' disabled' : ''} title="${blocked ? 'A guest is in this room' : CONDITION_HINTS[condition]}"><i></i>${text}</button>`;
    };
    return `<tr data-id="${r.id}">
      <td class="htl-col-room"><div><span class="htl-room-no" title="${name}">${escHtml(r.name)}</span>
        <span>${two(type ? type.name : 'No room type', type && plural(type.max_guests, 'guest'))}</span></div></td>
      <td class="htl-col-floor">${floorLabel(r) ? `<span title="${escAttr(floorLabel(r))}">${escHtml(floorLabel(r))}</span>` : none}</td>
      <td><span class="htl-pill is-${key}">${label}</span></td>
      <td class="htl-col-guest">${r.guest ? two(r.guest.name, `Leaves ${niceDate(r.guest.check_out)}`) : none}</td>
      <td class="num">${rate ? two(formatMoney(rate.price), rate.season) : none}</td>
      <td><div class="htl-cond" role="group" aria-label="Condition of room ${name}">${choice('clean', 'Clean')}${choice('dirty', 'Dirty')}${choice('out_of_order', 'Out of order')}</div></td>
      <td class="htl-col-notes">${r.notes ? `<span title="${escAttr(r.notes)}">${escHtml(r.notes)}</span>` : none}</td>
      <td class="htl-col-acts"><button type="button" class="htl-btn is-icon" data-htl-act="edit" title="Edit" aria-label="Edit room ${name}"><i class="fa fa-pen"></i></button>
        <button type="button" class="htl-btn is-icon is-danger" data-htl-act="delete" title="Delete" aria-label="Delete room ${name}"><i class="fa fa-trash"></i></button></td>
    </tr>`;
  }

  const typeCard = t => cardHtml(t, 'type', 'fa-layer-group', `Up to ${plural(t.max_guests, 'guest')}`,
    cardRow('Per night', `<b>${escHtml(formatMoney(t.price_per_night))}</b>`)
    + (t.extra_guest_price > 0 ? cardRow('Extra guest', `<b>+ ${escHtml(formatMoney(t.extra_guest_price))} after ${t.included_guests ?? t.max_guests}</b>`) : '')
    + cardRow('Rooms', `<b>${st.rooms.filter(r => r.room_type_id === t.id).length}</b>`)
    + cardText('Details', t.description));

  function seasonCard(s) {
    const d = today();
    const [key, label] = s.end_date < d ? ['past', 'Ended'] : s.start_date <= d ? ['active', 'Active now'] : ['next', 'Upcoming'];
    const prices = s.prices.map(p => {
      const t = st.types.find(x => x.id === p.room_type_id);
      return t ? cardRow(escHtml(t.name), `<b>${escHtml(formatMoney(p.price_per_night))}</b>`) : '';
    }).join('');
    return cardHtml(s, key, 'fa-calendar-days', `${niceDate(s.start_date)} to ${niceDate(s.end_date)}`, cardRow('Status', state(key, label)) + prices);
  }

  const packageCard = p => cardHtml(p, 'package', 'fa-mug-saucer',
    p.price > 0 ? `Per ${p.charge_per === 'person' ? 'person' : 'room'}, per night` : 'Comes with the room',
    cardRow('Extra charge', `<b>${p.price > 0 ? `+ ${escHtml(formatMoney(p.price))}` : 'None'}</b>`)
    + cardText('Includes', p.description));

  const KINDS = {
    paid: { icon: 'fa-bell-concierge', name: 'Paid service', small: 'Goes on the bill', card: 'Goes on the bill when it is done', ideas: ['Laundry', 'Minibar', 'Airport pickup', 'Extra bed', 'Late check-out'] },
    free: { icon: 'fa-gift', name: 'Free item', small: 'The guest keeps it', card: 'Free for the guest', ideas: ['Towel', 'Soap', 'Water', 'Pillow', 'Blanket'] },
    lend: { icon: 'fa-hand-holding', name: 'Borrowed item', small: 'Must come back', card: 'Free, the guest gives it back', ideas: ['Iron', 'Hair dryer', 'Adapter', 'Umbrella'] },
  };
  const kindOf = x => KINDS[x.kind] || KINDS.paid;
  const stockRow = x => cardRow('Stock', `<b class="htl-state ${x.is_low ? 'is-low' : 'is-ok'}">${x.stock ? `${x.stock} in hotel` : 'None left'}${x.with_guests ? `, ${x.with_guests} with guests` : ''}</b>`);
  const stockActs = () => `<button type="button" class="htl-btn" data-htl-act="stock-add" title="New items came to the hotel"><i class="fa fa-plus"></i> Add stock</button>
    <button type="button" class="htl-btn" data-htl-act="stock-view" title="History, count, and remove damaged items"><i class="fa fa-boxes-stacked"></i> Stock</button>`;
  const extraCard = x => cardHtml(x, 'extra', kindOf(x).icon, kindOf(x).card, cardRow(x.kind === 'lend' ? 'If lost or damaged' : 'Price', `<b>${x.price > 0 ? escHtml(formatMoney(x.price)) : x.kind === 'lend' ? 'No price set' : 'Free'}</b>`)
    + (x.track_stock ? stockRow(x) : ''), x.track_stock ? stockActs() : '');

  // ── Card actions ────────────────────────────────────────────────────────
  async function setStatus(room, btn) {
    const condition = btn.dataset.set;
    if (condition === room.condition) return;
    const buttons = [...btn.closest('[data-id]').querySelectorAll('button')];
    buttons.forEach(b => { b.disabled = true; });
    btn.querySelector('i').className = 'fa fa-spinner fa-spin';
    const res = await API.hotelRoomStatus(room.id, { condition, today: today() });
    const i = st.rooms.findIndex(r => r.id === room.id);
    if (res.status === 200 && i >= 0) st.rooms[i] = res.body.data;
    else if (res.status !== 200) toast(errorOf(res, 'Could not change the room'), 'error');
    if (res.status === 404) load(); // deleted on another PC
    else if (st.loaded) render();
  }

  async function remove(kind, item, btn) {
    const what = kind === 'room' ? `room ${item.name}` : item.name;
    if (!await _rstAsk(`Delete ${what}?`, 'This cannot be undone.', 'Delete')) return;
    const label = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i>';
    const res = await FORMS[kind].remove(item.id);
    // 404: already deleted on another PC, so just refresh the list
    if (res.status !== 200 && res.status !== 404) {
      btn.disabled = false;
      btn.innerHTML = label;
      toast(errorOf(res, `Could not delete ${what}`), 'error');
      return;
    }
    load();
  }

  // ── Window: one shell, one form per kind ────────────────────────────────
  const val = id => $(`#${id}`).value.trim();
  const num = id => val(id) === '' ? null : Number(val(id));
  const req = label => `<span>${label} <span class="mac-required">*</span></span>`;
  const chips = names => `<div class="htl-chips rst-pow-full">${names.map(n => `<button type="button" class="htl-chip" data-htl-chip="${escAttr(n)}">${escHtml(n)}</button>`).join('')}</div>`;
  const TYPE_IDEAS = { Single: 1, Double: 2, Twin: 2, Family: 4, Suite: 2, Deluxe: 2 };
  const priceField = (label, v) => `<label class="mac-field">${req(label)}
    <input type="number" class="po-field-input" id="htl-f-price" min="0" step="0.01" placeholder="0.00" value="${escAttr(v ?? '')}" data-wheel-blur></label>`;
  const nameField = (label, v, max, hint, full = true) => `<label class="mac-field${full ? ' rst-pow-full' : ''}">${req(label)}
    <input type="text" class="po-field-input" id="htl-f-name" maxlength="${max}" placeholder="${hint}" value="${escAttr(v ?? '')}"></label>`;
  const textField = (label, v, hint) => `<label class="mac-field rst-pow-full">${label}
    <textarea class="po-field-input" id="htl-f-text" rows="2" maxlength="1000" placeholder="${hint}">${escHtml(v ?? '')}</textarea></label>`;

  const FORMS = {
    room: {
      title: 'Room', icon: 'fa-bed',
      create: b => API.hotelCreateRoom(b), update: (id, b) => API.hotelUpdateRoom(id, b), remove: id => API.hotelDeleteRoom(id),
      html: d => `<div class="rst-pow-grid">
        ${nameField('Room number or name', d.name, 60, 'e.g. 101', false)}
        <label class="mac-field">Floor
          <input type="text" class="po-field-input" id="htl-f-floor" maxlength="30" placeholder="e.g. 1 or Ground" value="${escAttr(d.floor ?? '')}"></label>
        <div class="mac-field rst-pow-full"><label for="htl-f-type">${req('Room type')}</label>
          <select class="po-field-input" id="htl-f-type">
            ${d.room_type_id ? '' : '<option value="">Choose a room type</option>'}
            ${st.types.map(t => `<option value="${t.id}"${t.id === d.room_type_id ? ' selected' : ''}>${escHtml(`${t.name} - ${plural(t.max_guests, 'guest')} - ${formatMoney(t.price_per_night)}`)}</option>`).join('')}
            <option value="new" data-keep>+ New room type...</option>
          </select></div>
        ${textField('Notes', d.notes, 'Sea view, balcony, air conditioning...')}</div>`,
      read: () => ({ name: val('htl-f-name'), floor: val('htl-f-floor') || null, room_type_id: Number(val('htl-f-type')) || null, notes: val('htl-f-text') || null }),
      check: b => !b.name ? 'Enter the room number or name.' : !b.room_type_id ? 'Choose a room type.' : '',
    },
    type: {
      title: 'Room Type', icon: 'fa-layer-group',
      create: b => API.hotelCreateRoomType(b), update: (id, b) => API.hotelUpdateRoomType(id, b), remove: id => API.hotelDeleteRoomType(id),
      html: d => `${win.back?.first ? '<p class="htl-hint">First add a room type. Every room takes its price and guest limit from its type.</p>' : ''}<div class="rst-pow-grid">
        ${nameField('Name', d.name, 60, 'e.g. Deluxe')}
        ${d.id ? '' : chips(Object.keys(TYPE_IDEAS).filter(n => !st.types.some(t => t.name.toLowerCase() === n.toLowerCase())))}
        <label class="mac-field">${req('Number of guests')}
          <input type="number" class="po-field-input" id="htl-f-guests" min="1" max="100" step="1" value="${escAttr(d.max_guests ?? 2)}" data-wheel-blur></label>
        ${priceField('Price per night', d.price_per_night)}
        <label class="mac-field">Guests in this price
          <input type="number" class="po-field-input" id="htl-f-included" min="1" max="100" step="1" placeholder="All" value="${escAttr(d.included_guests ?? '')}" data-wheel-blur></label>
        <label class="mac-field">Extra guest, per night
          <input type="number" class="po-field-input" id="htl-f-extra" min="0" step="0.01" placeholder="Free" value="${escAttr(d.extra_guest_price ?? '')}" data-wheel-blur></label>
        <p class="htl-hint rst-pow-full">Example: 1 guest in this price and 1000 for an extra guest. Two guests then pay 1000 more per night. Leave both empty when extra guests are free.</p>
        ${textField('Description', d.description, 'King bed, balcony, bathtub...')}</div>`,
      read: () => ({ name: val('htl-f-name'), max_guests: num('htl-f-guests'), price_per_night: num('htl-f-price'),
        included_guests: num('htl-f-included'), extra_guest_price: num('htl-f-extra'), description: val('htl-f-text') || null }),
      check: b => !b.name ? 'Enter a name for the room type.'
        : !Number.isInteger(b.max_guests) || b.max_guests < 1 ? 'Enter the number of guests.'
        : b.price_per_night === null || b.price_per_night < 0 ? 'Enter the price per night.'
        : b.included_guests !== null && (!Number.isInteger(b.included_guests) || b.included_guests < 1 || b.included_guests > b.max_guests) ? `Guests in this price must be from 1 to ${b.max_guests}.`
        : b.extra_guest_price < 0 ? 'A price cannot be below zero.'
        : b.extra_guest_price > 0 && (b.included_guests ?? b.max_guests) >= b.max_guests ? 'Guests in this price must be fewer than the number of guests, or nobody is an extra guest.' : '',
    },
    season: {
      title: 'Season', icon: 'fa-calendar-days',
      create: b => API.hotelCreateSeason(b), update: (id, b) => API.hotelUpdateSeason(id, b), remove: id => API.hotelDeleteSeason(id),
      html: d => `<div class="rst-pow-grid">
        ${nameField('Name', d.name, 80, 'e.g. December season')}
        <label class="mac-field">${req('First night')}<input type="date" class="po-field-input" id="htl-f-from" value="${escAttr(d.start_date ?? '')}"></label>
        <label class="mac-field">${req('Last night')}<input type="date" class="po-field-input" id="htl-f-to" value="${escAttr(d.end_date ?? '')}"></label></div>
        <table class="rst-pow-table"><thead><tr><th>Room type</th><th class="num">Normal price</th><th class="num">Season price</th></tr></thead><tbody>
        ${st.types.map(t => `<tr><td>${escHtml(t.name)}</td><td class="num">${escHtml(formatMoney(t.price_per_night))}</td>
          <td class="htl-season-price"><input type="number" class="po-field-input" data-type="${t.id}" min="0" step="0.01" placeholder="Same" aria-label="Season price for ${escAttr(t.name)}"
            value="${escAttr(d.prices?.find(p => p.room_type_id === t.id)?.price_per_night ?? '')}" data-wheel-blur></td></tr>`).join('')}</tbody></table>
        <p class="htl-hint">Leave a price empty to keep the normal price for that room type.</p>`,
      read: () => ({
        name: val('htl-f-name'), start_date: val('htl-f-from'), end_date: val('htl-f-to'),
        prices: [...$$('#htl-form [data-type]')].filter(i => i.value !== '').map(i => ({ room_type_id: Number(i.dataset.type), price_per_night: Number(i.value) })),
      }),
      check: b => !b.name ? 'Enter a name for the season.' : !b.start_date || !b.end_date ? 'Choose the first and last night.'
        : b.end_date < b.start_date ? 'The last night cannot be before the first night.'
        : !b.prices.length ? 'Enter a season price for at least one room type.'
        : b.prices.some(p => p.price_per_night < 0) ? 'A price cannot be below zero.' : '',
    },
    package: {
      title: 'Package', icon: 'fa-mug-saucer',
      create: b => API.hotelCreatePackage(b), update: (id, b) => API.hotelUpdatePackage(id, b), remove: id => API.hotelDeletePackage(id),
      html: d => `<div class="rst-pow-grid">
        ${nameField('Name', d.name, 80, 'e.g. Bed & Breakfast')}
        ${d.id ? '' : chips(['Room only', 'Bed & Breakfast', 'Half Board', 'Full Board'].filter(n => !st.packages.some(p => p.name.toLowerCase() === n.toLowerCase())))}
        ${priceField('Extra price per night', d.price)}
        <div class="mac-field"><label for="htl-f-per">Charged for</label>
          <select class="po-field-input" id="htl-f-per">
            <option value="person"${d.charge_per === 'room' ? '' : ' selected'}>Each person</option>
            <option value="room"${d.charge_per === 'room' ? ' selected' : ''}>The whole room</option>
          </select></div>
        ${textField('What is included', d.description, 'Breakfast from 7 to 10 AM...')}</div>`,
      read: () => ({ name: val('htl-f-name'), price: num('htl-f-price'), charge_per: val('htl-f-per'), description: val('htl-f-text') || null }),
      check: b => !b.name ? 'Enter a name for the package.' : b.price === null || b.price < 0 ? 'Enter the extra price. Use 0 when it is free.' : '',
    },
    extra: {
      title: 'Service or Item', icon: 'fa-bell-concierge',
      create: b => API.hotelCreateExtra(b), update: (id, b) => API.hotelUpdateExtra(id, b), remove: id => API.hotelDeleteExtra(id),
      html: d => {
        const kind = d.kind || 'paid';
        return `<div class="hbk-packs hrq-kinds" role="group" aria-label="Kind">${Object.entries(KINDS).map(([key, k]) => `<button type="button" class="hbk-pack${key === kind ? ' is-on' : ''}" aria-pressed="${key === kind}" data-kind="${key}">
          <i class="fa ${key === kind ? 'fa-circle-check' : 'fa-circle'}"></i><b>${k.name}</b><small>${k.small}</small></button>`).join('')}</div>
        <div class="rst-pow-grid hrq-item-grid">${nameField('Name', d.name, 80, `e.g. ${KINDS[kind].ideas[0]}`)}
        ${win.item ? '' : chips(KINDS[kind].ideas.filter(n => !st.extras.some(x => x.name.toLowerCase() === n.toLowerCase())))}
        ${kind === 'paid' ? priceField('Price', d.price) : kind === 'lend' ? `<label class="mac-field rst-pow-full">Price if lost or damaged (optional)
          <input type="number" class="po-field-input" id="htl-f-price" min="0" step="0.01" placeholder="0.00" value="${escAttr(d.price || '')}" data-wheel-blur></label>` : ''}</div>
        <div class="rss-group"><label class="rss-row rss-check"><span class="rss-row-lbl">Track stock</span><input type="checkbox" id="htl-f-track"${d.track_stock ? ' checked' : ''}></label></div>
        ${d.track_stock ? `<div class="rst-pow-grid hrq-item-grid">${win.item?.track_stock ? '' : `<label class="mac-field">${req('In the hotel now')}
            <input type="number" class="po-field-input" id="htl-f-stock" min="0" max="99999" step="1" placeholder="0" value="${escAttr(d.stock ?? '')}" data-wheel-blur></label>`}
          <label class="mac-field">Low stock at (optional)
            <input type="number" class="po-field-input" id="htl-f-low" min="0" max="99999" step="1" placeholder="e.g. 2" value="${escAttr(d.low_stock ?? '')}" data-wheel-blur></label></div>
          <p class="htl-hint">${win.item?.track_stock ? 'To change the number, use Add stock or Stock on the card.' : 'Do not count what guests have now.'}</p>` : '<p class="htl-hint">For things you can count, such as umbrellas, towels or soft drinks. Not for a service such as laundry.</p>'}
        ${win.item ? '<p class="htl-hint">Bills and requests you already have do not change.</p>' : ''}`;
      },
      read: () => {
        const kind = $('#htl-form [data-kind].is-on').dataset.kind;
        const track = $('#htl-f-track').checked;
        return { name: val('htl-f-name'), kind, price: kind === 'paid' ? num('htl-f-price') : kind === 'lend' ? num('htl-f-price') ?? 0 : 0,
          track_stock: track, low_stock: $('#htl-f-low') ? num('htl-f-low') : win.item?.low_stock ?? null, ...($('#htl-f-stock') ? { stock: num('htl-f-stock') } : {}) };
      },
      check: b => !b.name ? 'Enter a name.' : b.price === null || b.price < 0 ? 'Enter the price. Use 0 when it is free.'
        : b.track_stock && 'stock' in b && !(Number.isInteger(b.stock) && b.stock >= 0) ? 'Enter how many are in the hotel now, as a whole number.'
        : b.low_stock !== null && !(Number.isInteger(b.low_stock) && b.low_stock >= 0) ? 'Low stock must be a whole number.' : '',
    },
    billing: {
      title: 'Bill Settings', icon: 'fa-percent', narrow: true, focus: '#htl-f-service',
      update: (_, b) => API.hotelSaveBilling(b),
      html: d => `<div class="rss-group-title">Added to the bill</div>
        <div class="rss-group"><label class="rss-row"><span class="rss-row-lbl">Service charge</span>
            <span class="rss-pct"><input type="number" id="htl-f-service" min="0" max="100" step="0.01" value="${escAttr(d.service_percent)}" data-wheel-blur><span>%</span></span></label>
          ${d.tax_rules.map(r => `<label class="rss-row rss-check"><span class="rss-row-lbl">${escHtml(r.name)} <span class="rss-dim">${r.type === 'flat' ? `${escHtml(formatMoney(r.value))} per bill` : `${r.value}%`}</span></span>
            <input type="checkbox" data-tax="${escAttr(r.id)}"${d.tax_rule_ids.includes(r.id) ? ' checked' : ''}></label>`).join('')
            || '<div class="rss-row rss-empty">No taxes yet. Add them in the POS settings, under Tax.</div>'}</div>
        <p class="htl-hint">For new bookings. Bookings you already have keep their price. Tax is counted after the discount and service charge.</p>
        <div class="rss-group-title">Printed on the bill</div>
        <div class="rst-pow-grid"><label class="mac-field rst-pow-full">Tax number<input type="text" class="po-field-input" id="htl-f-taxno" maxlength="60" placeholder="e.g. your VAT number" value="${escAttr(d.tax_number ?? '')}"></label>
        <label class="mac-field rst-pow-full">Text at the bottom<input type="text" class="po-field-input" id="htl-f-note" maxlength="200" placeholder="Thank you for staying with us." value="${escAttr(d.note ?? '')}"></label></div>`,
      read: () => ({ service_percent: num('htl-f-service') ?? 0, tax_rule_ids: [...$$('#htl-form [data-tax]:checked')].map(i => i.dataset.tax), tax_number: val('htl-f-taxno') || null, note: val('htl-f-note') || null }),
      check: b => b.service_percent >= 0 && b.service_percent <= 100 ? '' : 'The service charge must be from 0 to 100%.',
      done: 'Bill settings saved',
    },
    currency: {
      title: 'USD and EUR', icon: 'fa-money-bill-transfer', narrow: true, focus: '#htl-form [data-rate]',
      update: (_, b) => API.hotelSaveCurrencies(b),
      html: d => `<div class="rss-group-title">Rate today</div>
        <div class="rss-group">${d.codes.map(c => `<label class="rss-row"><span class="rss-row-lbl">1 ${c} =</span>
          <span class="rss-pct hcu-rate"><input type="number" data-rate="${c}" min="0" step="any" placeholder="Not used" value="${escAttr(d.rates[c] ?? '')}" data-wheel-blur><span>${escHtml(window.HotelCurrency.own())}</span></span></label>`).join('')}</div>
        <p class="htl-hint">Guests can then pay in this currency, and you can show and print the bill in it. Leave a rate empty to stop using it.</p>
        <p class="htl-hint">Payments already taken keep their rate. Room prices and reports stay in ${escHtml(window.HotelCurrency.own().replace('Own', 'your own'))}.</p>`,
      read: () => ({ rates: Object.fromEntries([...$$('#htl-form [data-rate]')].map(i => [i.dataset.rate, i.value.trim() === '' && i.validity.valid ? null : Number(i.value)])) }),
      check: b => Object.values(b.rates).some(v => v !== null && !(v > 0)) ? 'A rate must be above zero. Leave it empty when you do not use it.' : '',
      done: 'Rates saved',
    },
  };

  function showError(msg) {
    const el = $('#htl-err');
    el.textContent = msg || '';
    el.style.display = msg ? '' : 'none';
    if (msg) el.scrollIntoView({ block: 'nearest' });
  }

  function fillWindow(kind, item, values, slide = '') {
    win.kind = kind;
    win.item = item;
    const form = FORMS[kind];
    const draw = () => {
      $('#htl-window').classList.toggle('is-narrow', !!form.narrow);
      $('#htl-title').textContent = !form.create ? form.title : `${item ? 'Edit' : 'Add'} ${form.title}`;
      $('#htl-title-icon').className = `fa ${form.icon}`;
      $('#htl-back').style.display = win.back && !win.back.first ? '' : 'none';
      $('#htl-save').textContent = win.back ? 'Continue' : 'Save';
      const box = $('#htl-form');
      box.innerHTML = form.html(values);
      window.SearchSelect?.enhance($('#htl-f-type'), { search: true, searchText: 'Search room types...', emptyText: 'No room types found' });
      window.HotelTab.pickers(box);
      box.className = '';
      void box.offsetWidth; // restart the slide
      box.className = slide;
      showError('');
    };
    if (slide) macGlideSize($('#htl-window'), draw); else draw();
    setTimeout(() => $(form.focus || '#htl-f-name')?.focus({ preventScroll: true }), 60);
  }

  function openWindow(kind, item = null) {
    if (win.saving || !st.loaded) return;
    win.back = null;
    if (!st.types.length && kind === 'season') {
      toast('Add a room type first. A season changes the price of your room types.', 'info');
      return;
    }
    if (!st.types.length && kind === 'room' && !item) {
      win.back = { item: null, draft: {}, first: true };
      kind = 'type';
    }
    fillWindow(kind, item, item || (kind === 'room' && st.types.length === 1 ? { room_type_id: st.types[0].id } : {}));
    _rstPoWinShow($('#htl-modal'));
  }

  function closeWindow() {
    if (!win.saving) _rstPoWinHide($('#htl-modal'));
  }

  function backToRoom(typeId) {
    const { item, draft } = win.back;
    win.back = null;
    fillWindow('room', item, { ...draft, room_type_id: typeId ?? draft.room_type_id }, typeId ? 'htl-slide-next' : 'htl-slide-back');
  }

  async function save() {
    if (win.saving) return;
    const form = FORMS[win.kind];
    const body = form.read();
    const problem = form.check(body);
    showError(problem);
    if (problem) return;

    win.saving = true;
    const done = _rstPoBtnBusy($('#htl-save'), 'Saving...');
    let res;
    try {
      res = await (win.item ? form.update(win.item.id, body) : form.create(body));
    } finally {
      win.saving = false;
      done();
    }
    if (res.status !== 200 && res.status !== 201) return showError(errorOf(res, 'Could not save. Try again.'));
    if (win.back) {
      st.types.push(res.body.data);
      backToRoom(res.body.data.id);
    } else {
      closeWindow();
      if (form.done) toast(form.done, 'success');
    }
    load();
  }

  // ── Wiring ──────────────────────────────────────────────────────────────
  $('#htl-seg').addEventListener('click', e => {
    const b = e.target.closest('[data-htl-view]');
    if (b) show(b.dataset.htlView);
  });
  $('#htl-search').addEventListener('input', e => { st.q = e.target.value.trim(); if (st.loaded) render(); });
  $('#htl-status-tabs').addEventListener('click', e => {
    const b = e.target.closest('[data-status]');
    if (!b) return;
    st.status = b.dataset.status;
    if (st.loaded) render(); else renderCounts();
  });
  $('#htl-list').addEventListener('click', e => {
    const btn = e.target.closest('button');
    const act = btn?.dataset.htlAct;
    if (act === 'retry') { load(); return; }
    const id = e.target.closest('[data-id]')?.dataset.id;
    const item = st[st.view].find(r => String(r.id) === id);
    if (!item || btn?.disabled) return;
    if (act === 'delete') remove(VIEWS[st.view].form, item, btn);
    else if (act === 'status') setStatus(item, btn);
    else if (act === 'stock-add' || act === 'stock-view') window.HotelStock.open(item.id, act === 'stock-add' ? 'add' : 'view', btn, load);
    else if (!e.target.closest('.htl-cond')) openWindow(VIEWS[st.view].form, item);
  });
  $('#htl-buy').addEventListener('click', () => window.HotelPurchases.open());
  $('#htl-billing').addEventListener('click', () => { if (st.billing) openWindow('billing', st.billing); });
  $('#htl-currency').addEventListener('click', () => { if (st.currency) openWindow('currency', st.currency); });
  $('#htl-add').addEventListener('click', () => openWindow(VIEWS[st.view].form));
  $('#htl-close').addEventListener('click', closeWindow);
  $('#htl-cancel').addEventListener('click', closeWindow);
  $('#htl-back').addEventListener('click', () => { if (!win.saving) backToRoom(); });
  $('#htl-save').addEventListener('click', save);
  $('#htl-modal').addEventListener('mousedown', e => { if (e.target.id === 'htl-modal') closeWindow(); });
  $('#htl-form').addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.tagName === 'INPUT') { e.preventDefault(); save(); } });
  $('#htl-form').addEventListener('click', e => {
    const kind = e.target.closest('[data-kind]')?.dataset.kind;
    if (kind) { // the price field comes and goes, what was typed stays
      const now = FORMS.extra.read();
      macGlideSize($('#htl-window'), () => { $('#htl-form').innerHTML = FORMS.extra.html({ ...now, kind, price: now.kind === 'paid' ? now.price : null }); });
      $(`#htl-form [data-kind="${kind}"]`).focus({ preventScroll: true });
      showError('');
      return;
    }
    const name = e.target.closest('[data-htl-chip]')?.dataset.htlChip;
    if (!name) return;
    $('#htl-f-name').value = name;
    if (win.kind === 'type') $('#htl-f-guests').value = TYPE_IDEAS[name];
    if (name === 'Room only') $('#htl-f-price').value = 0;
    $('#htl-f-price')?.focus();
  });
  $('#htl-form').addEventListener('change', e => {
    if (e.target.id === 'htl-f-track') { // the stock fields come and go, what was typed stays
      const now = FORMS.extra.read();
      macGlideSize($('#htl-window'), () => { $('#htl-form').innerHTML = FORMS.extra.html(now); });
      ($('#htl-f-stock') || $('#htl-f-track')).focus({ preventScroll: true });
      showError('');
      return;
    }
    if (e.target.id !== 'htl-f-type' || e.target.value !== 'new') return;
    win.back = { item: win.item, draft: { ...FORMS.room.read(), room_type_id: win.item?.room_type_id ?? null } };
    fillWindow('type', null, {}, 'htl-slide-next');
  });

  const ribbon = { 'rb-hotel-rooms': 'rooms', 'rb-hotel-types': 'types', 'rb-hotel-seasons': 'seasons', 'rb-hotel-packages': 'packages', 'rb-hotel-extras': 'extras' };
  Object.entries(ribbon).forEach(([id, view]) => $(`#${id}`)?.addEventListener('click', () => { window.HotelTab.go('rooms'); show(view); }));
  $('#rb-hotel-add-room')?.addEventListener('click', async () => {
    window.HotelTab.go('rooms');
    show('rooms');
    if (!st.loaded) await load(); // the window needs the room types
    openWindow('room');
  });
  $('#rb-hotel-billing')?.addEventListener('click', async () => {
    window.HotelTab.go('rooms');
    if (!st.loaded) await load();
    if (st.billing) openWindow('billing', st.billing);
  });

  $('#rb-hotel-currency')?.addEventListener('click', async () => {
    window.HotelTab.go('rooms');
    if (!st.loaded) await load();
    if (st.currency) openWindow('currency', st.currency);
  });

  return { load, reset: clear };
})();
