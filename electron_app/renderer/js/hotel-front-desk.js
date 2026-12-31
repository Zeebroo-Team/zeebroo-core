'use strict';

// Hotel > Front Desk: arrivals, guests leaving today and guests in the hotel, with check-in,
// check-out, room change, more or fewer guests, one more room and a new departure date.
// Server side: Modules/Hotel FrontDeskApiController.
window.HotelFrontDesk = (() => {
  const { errorOf, plural, today, addDays, nightsBetween, niceDate } = window.HotelTab;
  const { stage, balanceOf, cardHtml, cardRow, roomsText, roomLabels, roomRow, payerRow } = window.HotelBookings;
  const { settle } = window.HotelBill;
  const DAY = { weekday: 'short', day: 'numeric', month: 'short' };
  const st = { list: 'arrivals', q: '', arrivals: [], in_house: [], guest_page: false, loaded: false, seq: 0 };
  const LISTS = {
    arrivals: () => st.arrivals,
    leaving:  () => st.in_house.filter(b => b.check_out <= today()),
    in_house: () => st.in_house,
  };
  const EMPTY = {
    arrivals: ['No guests to check in', 'Bookings that start today appear here. For a guest without a booking, click Walk-in.'],
    leaving:  ['Nobody leaves today', 'Guests whose departure is today appear here.'],
    in_house: ['No guests in the hotel', 'Guests appear here after check-in.'],
  };

  // ── Lists ───────────────────────────────────────────────────────────────
  async function load() {
    const seq = ++st.seq;
    if (!st.loaded) $('#hfd-list').innerHTML = '<div class="finance-loading"><i class="fa fa-spinner fa-spin"></i> Loading front desk...</div>';
    const res = await API.hotelFrontDesk(today());
    if (seq !== st.seq) return;
    st.loaded = res.status === 200;
    if (!st.loaded) {
      Object.assign(st, { arrivals: [], in_house: [] });
      renderCounts();
      $('#hfd-list').innerHTML = `<div class="finance-empty"><div class="finance-empty-icon"><i class="fa fa-triangle-exclamation"></i></div>
        <p>${escHtml(errorOf(res, 'Could not load the front desk'))}</p><button type="button" class="htl-btn" data-hfd="retry">Try again</button></div>`;
      return;
    }
    Object.assign(st, res.body.data);
    render();
  }

  function reset() {
    Object.assign(st, { list: 'arrivals', q: '', arrivals: [], in_house: [], loaded: false });
    st.seq++;
    $('#hfd-search').value = '';
  }

  function renderCounts() {
    $$('#hfd-tabs .rst-status-tab').forEach(b => {
      b.classList.toggle('active', b.dataset.list === st.list);
      b.querySelector('.rst-tab-cnt').textContent = LISTS[b.dataset.list]().length || '';
    });
  }

  function render() {
    renderCounts();
    const q = st.q.toLowerCase();
    const all = LISTS[st.list]();
    const rows = all.filter(b => !q || [b.guest.name, b.guest.phone, b.reference, ...b.stays.map(s => s.room_name)].some(v => String(v ?? '').toLowerCase().includes(q)));
    const [title, text] = all.length ? ['No guests found', 'Try another name, phone, room or booking number.'] : EMPTY[st.list];
    $('#hfd-list').innerHTML = rows.length ? `<div class="htl-cards">${rows.map(deskCard).join('')}</div>`
      : `<div class="finance-empty"><div class="finance-empty-icon"><i class="fa fa-bell-concierge"></i></div><p>${title}</p><span>${text}</span></div>`;
  }

  /** The code each room needs for the page behind its QR code (js/hotel-guest-page.js). */
  const codesHtml = b => `<div class="htl-card-row"><span>Guest page code</span><div class="hfd-codes">${b.stays.filter(s => s.guest_code).map(s =>
    `<button type="button" class="hfd-code" data-hfd="code" data-stay="${s.id}" title="Click to make a new code for room ${escAttr(s.room_name)}">${b.stays.length > 1 ? `<small>${escHtml(s.room_name)}</small>` : ''}${s.guest_code}</button>`).join('')}</div></div>`;

  function deskCard(b) {
    const inside = b.status === 'checked_in';
    const btn = (act, icon, label, hint, main) => `<button type="button" class="htl-btn is-wide${main ? ' is-main' : ''}" data-hfd="${act}" title="${hint}"><i class="fa ${icon}"></i> ${label}</button>`;
    const iconBtn = (act, icon, label) => `<button type="button" class="htl-btn is-icon" data-hfd="${act}" title="${label}" aria-label="${label}"><i class="fa ${icon}"></i></button>`;
    const acts = inside
      ? btn('checkOut', 'fa-right-from-bracket', 'Check out', 'Take the last payment and close the stay', b.check_out <= today()) + iconBtn('move', 'fa-arrow-right-arrow-left', 'Change room') + iconBtn('guests', 'fa-user-plus', 'Change guests') + iconBtn('addRoom', 'fa-bed', 'Add room') + iconBtn('departure', 'fa-calendar-day', 'Change departure') + iconBtn('bill', 'fa-receipt', 'Bill') + iconBtn('request', 'fa-hand-holding', 'New guest request')
      : btn('checkIn', 'fa-key', 'Check in', 'Choose the room and let the guest in', true);
    const due = balanceOf(b);
    const pay = (label, value, tone) => `<div class="htl-card-row is-${tone}"><span>${label}</span><b>${escHtml(value)}</b></div>`;
    return cardHtml(b, `<div class="hcl-tip-stay"><div><small>Arrives</small><b>${niceDate(b.check_in, DAY)}</b></div>
        <span>${plural(nightsBetween(b.check_in, b.check_out), 'night')}</span><div><small>Leaves</small><b>${niceDate(b.check_out, DAY)}</b></div></div>
      <div class="hfd-facts">${[
      b.stays.length ? `<div class="htl-card-row"><span>${b.stays.length === 1 ? 'Room' : 'Rooms'}</span>${roomLabels(b)}</div>` : cardRow('Rooms', escHtml(roomsText(b)), true),
      cardRow('Guests', String(b.lines.reduce((n, l) => n + l.guests, 0))),
      due < 0 ? pay('To give back', formatMoney(-due), 'due') : due > 0 ? pay('To pay', formatMoney(due), 'due') : pay('To pay', 'Nothing', 'paid'),
      inside && st.guest_page ? codesHtml(b) : '',
    ].join('')}</div>`, acts);
  }

  // ── Window: one shell for the six jobs ─────────────────────────────────
  let w = null; // { job, booking, rooms, picked, stay, date, quote, requests, counts, guests, charge, offer, asking }
  let busy = false;
  const line = (label, value, strong) => `<div class="hbk-sum-row${strong ? ' is-strong' : ''}"><span>${escHtml(label)}</span><b>${escHtml(value)}</b></div>`;
  const top = (icon, big) => `<div class="hbk-sum-top"><span class="htl-card-ico"><i class="fa ${icon}"></i></span>
    <div class="hbk-sum-name">${escHtml(w.booking.guest.name)}</div>${big ? `<div class="hbk-sum-price">${escHtml(big)}</div>` : ''}</div>`;

  /** Rooms to choose from. A dirty room can be marked clean right here. */
  const tiles = (rooms, none) => rooms.length ? `<div class="hfd-tiles">${rooms.map(r => {
    const on = w.picked.includes(r.id), dirty = r.condition === 'dirty';
    const cleaning = r.cleaning_by == null ? 'Dirty. Click to mark clean' : r.cleaning_by ? `${r.cleaning_by} is cleaning` : 'Being cleaned';
    return `<button type="button" class="hbk-pack${on ? ' is-on' : ''}${dirty ? ' is-dirty' : ''}" aria-pressed="${on}" data-room="${r.id}"${dirty ? ' title="Click to mark clean"' : ''}>
      ${dirty ? '' : `<i class="fa ${on ? 'fa-circle-check' : 'fa-circle'}"></i>`}<b>${escHtml(r.name)}</b>
      <small>${escHtml(dirty ? cleaning : r.floor ? `Floor: ${r.floor}` : 'Clean')}</small></button>`;
  }).join('')}</div>` : `<p class="htl-hint">${none}</p>`;
  /** Two choices for the price, the chosen one ticked. */
  const priceChoice = (title, options) => `<div class="hbk-head">${title}</div><div class="hbk-packs" role="radiogroup" aria-label="${title}">${options.map(([on, name, text]) =>
    `<button type="button" class="hbk-pack${w.charge === on ? ' is-on' : ''}" role="radio" aria-checked="${w.charge === on}" data-charge="${on ? 1 : ''}">
      <i class="fa ${w.charge === on ? 'fa-circle-check' : 'fa-circle'}"></i><b>${name}</b><small>${escHtml(text)}</small></button>`).join('')}</div>`;
  const vacant = typeId => w.rooms.filter(r => r.room_type_id === typeId && !r.is_occupied && r.condition !== 'out_of_order')
    .sort((a, b) => (a.condition === 'dirty') - (b.condition === 'dirty')); // ready rooms first

  /** What the guest still waits for or has to give back. Nothing can be charged after check-out. */
  function requestsHtml() {
    if (!w.requests) return '<p class="htl-hint">Could not check the guest requests. Look in Guest Requests before the guest leaves.</p>';
    return w.requests.length ? `<div class="hbk-head hfd-warn"><i class="fa fa-triangle-exclamation"></i> Finish these before the guest leaves</div>
      <div class="hbk-group">${w.requests.map(r => `<div class="hbk-sum-row hfd-request" data-request="${r.id}"><div class="htl-info"><b>${escHtml(window.HotelRequests.label(r))}</b>
        <small>Room ${escHtml(r.room_name)} - ${r.status === 'given' ? 'the guest still has it' : r.kind === 'paid' ? 'not done, not on the bill' : 'the guest is waiting for it'}</small></div>
        <div class="hhk-acts"><div>${window.HotelRequests.buttonsHtml(r)}</div></div></div>`).join('')}</div>` : '';
  }

  async function doRequest(what, r, btn) {
    const mine = w;
    if (window.HotelRequests.needsWindow(what, r)) { // it changes the bill, so check-out opens again with the new total
      close();
      window.HotelRequests.run(what, r, btn, () => { load(); openJob('checkOut', mine.booking); });
      return;
    }
    busy = true;
    try { await window.HotelRequests.run(what, r, btn); } finally { busy = false; }
    await reloadRequests(mine);
  }

  /** Only this part is drawn again, so a typed payment stays. */
  async function reloadRequests(mine) {
    const rows = await window.HotelRequests.openOf(mine.booking.id);
    if (w !== mine) return;
    w.requests = rows ?? w.requests;
    $('#hfd-requests').innerHTML = requestsHtml();
  }

  const JOBS = {
    checkIn: {
      title: 'Check In', save: 'Check in', done: b => `${b.guest.name} is checked in`, needsRooms: true,
      html: () => `${top('fa-key', '')}${w.booking.lines.map(l => `<div class="hbk-head">${escHtml(l.type_name)}: choose ${plural(l.rooms, 'room')}</div>
        ${tiles(vacant(l.room_type_id), 'No room of this type is free right now. Check out the guest who is in it, or change the booking.')}`).join('')}
        ${!w.booking.guest.id_number ? '<p class="htl-hint">No ID or passport number is saved for this guest.</p>' : ''}`,
      check: () => w.picked.length === w.booking.lines.reduce((n, l) => n + l.rooms, 0) ? '' : 'Choose a room for every booked room.',
      send: () => API.hotelCheckIn(w.booking.id, { rooms: w.picked, today: today() }),
    },
    checkOut: {
      title: 'Check Out', wide: true, save: 'Check out', done: b => `${b.guest.name} is checked out`,
      html: () => {
        const b = w.booking, due = balanceOf(b), early = nightsBetween(today(), b.check_out);
        return `${top('fa-right-from-bracket', formatMoney(Math.abs(due)))}<div id="hfd-requests">${requestsHtml()}</div>
          <div class="hbk-cols"><div class="hbk-group">${roomRow(b)}${line('Rooms and package', formatMoney(b.total))}
            ${b.charges_total ? line('Extra charges', formatMoney(b.charges_total)) : ''}${b.discount ? line('Discount', `- ${formatMoney(b.discount.amount)}`) : ''}
            ${b.add_ons.map(a => line(a.name, formatMoney(a.amount))).join('')}${b.restaurant_total ? line('Restaurant', formatMoney(b.restaurant_total)) : ''}${b.tours_total ? line('Tours and taxis', formatMoney(b.tours_total)) : ''}</div>
          <div><div class="hbk-group">${b.company_total > 0 || b.website_total > 0 ? line('Total', formatMoney(b.bill_total)) + payerRow(b) : ''}${b.paid_total ? line('Paid', `- ${formatMoney(b.paid_total)}`) : ''}${line(due < 0 ? 'To give back' : 'To pay', formatMoney(Math.abs(due)), true)}</div>
          ${settle.html(b, 'hfd-settle')}
          <p class="htl-hint">${early > 0 ? `The guest leaves ${plural(early, 'night')} early and the price stays the same. To charge fewer nights, change the departure date first.`
            : 'The room becomes vacant and dirty, and the bill is saved as a sale.'}</p></div></div>`;
      },
      live: () => settle.live($('#hfd-form'), w.booking),
      check: () => settle.check($('#hfd-form'), w.booking),
      confirm: () => !w.requests?.length || _rstAsk('Check out with open requests?',
        `Still open: ${w.requests.map(window.HotelRequests.label).join(', ')}. After check-out nothing can go on the bill.`, 'Check out anyway'),
      send: () => API.hotelCheckOut(w.booking.id, { ...settle.body($('#hfd-form'), w.booking), ...(w.requests ? { open_requests: w.requests.map(r => r.id) } : {}) }),
    },
    move: {
      title: 'Change Room', save: 'Move guest', done: () => 'The guest is in the new room', needsRooms: true,
      html: () => {
        const stays = w.booking.stays;
        const types = new Map(w.rooms.filter(r => r.room_type_id).map(r => [r.room_type_id, r.type_name]));
        const own = w.stay.room_type_id;
        const groups = [...types].sort(([a], [b]) => (b === own) - (a === own)).filter(([id]) => vacant(id).length);
        return `${top('fa-arrow-right-arrow-left', '')}
          ${stays.length > 1 ? `<div class="hbk-head">Room to leave</div><div class="hfd-tiles">${stays.map(s => `<button type="button" class="hbk-pack${s === w.stay ? ' is-on' : ''}" aria-pressed="${s === w.stay}" data-stay="${s.id}">
            <i class="fa ${s === w.stay ? 'fa-circle-check' : 'fa-circle'}"></i><b>${escHtml(s.room_name)}</b></button>`).join('')}</div>` : `<div class="hbk-group">${line('Room now', w.stay.room_name)}</div>`}
          ${groups.length ? groups.map(([id, name]) => `<div class="hbk-head">${escHtml(name)}</div>${tiles(vacant(id), '')}`).join('') : '<p class="htl-hint">No other room is free right now.</p>'}
          ${w.offer ? `${priceChoice('Price', [[false, 'Keep the price', formatMoney(w.booking.total)], [true, 'New room price', formatMoney(w.offer.total)]])}
            <p class="htl-hint">The new room price is for the ${plural(w.offer.nights, 'night')} from today. Nights that have passed keep their price.${w.booking.add_ons.length ? ' Service charge and tax are added on the bill.' : ''}</p>` : ''}
          <p class="htl-hint">The old room becomes dirty.</p>`;
      },
      check: () => !w.picked.length ? 'Choose the new room.' : w.asking ? 'Wait for the price of the new room.' : '',
      send: () => API.hotelMoveStay(w.stay.id, { room_id: w.picked[0], today: today(), ...(w.offer && w.charge ? { charge: true, total: w.offer.total } : {}) }),
    },
    guests: {
      title: 'Change Guests', save: 'Save', done: b => `${b.guest.name}: ${plural(b.lines.reduce((n, l) => n + l.guests, 0), 'guest')} now`,
      html: () => `${top('fa-user-plus', '')}
        <div class="hbk-group">${w.offer.lines.map(l => {
          const n = w.counts[l.id], step = (by, off, icon, label) => `<button type="button" data-count="${l.id}" data-by="${by}"${off ? ' disabled' : ''} aria-label="${label}"><i class="fa ${icon}"></i></button>`;
          return `<div class="hbk-sum-row hfd-count"><div class="htl-info"><b>${escHtml(`${l.rooms} x ${l.type_name}`)}</b><small>Now ${plural(l.guests, 'guest')}, up to ${l.max}</small></div>
            <span class="hbk-stepper" role="group" aria-label="${escAttr(l.type_name)}: guests">${step(-1, n <= l.rooms, 'fa-minus', 'Less')}<b>${n}</b>${step(1, n >= l.max, 'fa-plus', 'More')}</span></div>`;
        }).join('')}</div>
        ${w.offer.extra > 0 && w.offer.nights ? priceChoice('Extra guests', [[true, 'Charge', `+ ${formatMoney(w.offer.extra)} per night`], [false, 'Free', 'No extra guest charge']]) : ''}
        <div class="hbk-group">${line('Stay price now', formatMoney(w.booking.total))}${line('New stay price', w.asking ? '...' : formatMoney(w.offer.total), true)}</div>
        <p class="htl-hint">${w.offer.nights ? `The price changes for the ${plural(w.offer.nights, 'night')} from today. A package per person is counted for every guest.` : 'No nights are left, so the price stays the same.'}${w.booking.add_ons.length ? ' Service charge and tax are added on the bill.' : ''}</p>`,
      check: () => w.offer.lines.every(l => w.counts[l.id] === l.guests) ? 'Change the number of guests first.' : w.asking ? 'Wait for the new price.' : w.offer.failed || '',
      send: () => API.hotelChangeGuests(w.booking.id, { guests: w.counts, charge: w.charge, total: w.offer.total, today: today() }),
    },
    addRoom: {
      title: 'Add Room', save: 'Add room', done: b => `The room is added to ${b.reference}`, needsRooms: true,
      html: () => {
        const types = new Map(w.rooms.filter(r => r.room_type_id && vacant(r.room_type_id).length).map(r => [r.room_type_id, r.type_name]));
        const room = w.rooms.find(r => r.id === w.picked[0]);
        const step = (by, off, icon, label) => `<button type="button" data-guests-by="${by}"${off ? ' disabled' : ''} aria-label="${label}"><i class="fa ${icon}"></i></button>`;
        return `${top('fa-bed', '')}
          ${types.size ? [...types].map(([id, name]) => `<div class="hbk-head">${escHtml(name)}</div>${tiles(vacant(id), '')}`).join('') : '<p class="htl-hint">No other room is free right now.</p>'}
          ${room && w.offer ? `<div class="hbk-group"><div class="hbk-sum-row hfd-count"><div class="htl-info"><b>Guests in room ${escHtml(room.name)}</b><small>Up to ${w.offer.max}</small></div>
              <span class="hbk-stepper" role="group" aria-label="Guests in the new room">${step(-1, w.guests <= 1, 'fa-minus', 'Less')}<b>${w.guests}</b>${step(1, w.guests >= w.offer.max, 'fa-plus', 'More')}</span></div></div>
            ${w.offer.extra > 0 ? priceChoice('Extra guests', [[true, 'Charge', `+ ${formatMoney(w.offer.extra)} per night`], [false, 'Free', 'No extra guest charge']]) : ''}
            <div class="hbk-group">${line('Stay price now', formatMoney(w.booking.total))}${line('New stay price', w.asking ? '...' : formatMoney(w.offer.total), true)}</div>
            <p class="htl-hint">The room is on the same bill for the ${plural(w.offer.nights, 'night')} from today until ${niceDate(w.booking.check_out)}.${w.booking.add_ons.length ? ' Service charge and tax are added on the bill.' : ''} If a guest moves here from the first room, lower the number there with Change guests.</p>` : ''}`;
      },
      check: () => !w.picked.length ? 'Choose the room to add.' : w.asking ? 'Wait for the new price.' : !w.offer ? 'This room cannot be added. Choose another room.' : w.offer.failed || '',
      send: () => API.hotelAddRoom(w.booking.id, { room_id: w.picked[0], guests: w.guests, charge: w.charge, total: w.offer.total, today: today() }),
    },
    departure: {
      title: 'Change Departure', save: 'Save', done: b => `Departure is now ${niceDate(b.check_out)}`,
      html: () => `${top('fa-calendar-day', '')}
        <label class="mac-field hfd-date">New departure<input type="date" class="po-field-input" id="hfd-date" min="${today()}" value="${w.date}"></label>
        <div class="htl-chips hbk-nights">${[1, 2, 3, 7].map(n => `<button type="button" class="htl-chip" data-more="${n}">+ ${plural(n, 'night')}</button>`).join('')}</div>
        <div class="hbk-group">${line('Departure now', niceDate(w.booking.check_out, DAY))}${line('Stay price now', formatMoney(w.booking.total))}
          ${w.quote === null ? '' : line('New stay price', formatMoney(w.quote), true)}</div>
        <p class="htl-hint">Added nights are charged at the current price for those dates. A shorter stay takes off the average night price.${w.booking.add_ons.length ? ' Service charge and tax are added on the bill.' : ''}</p>`,
      check: () => w.date === w.booking.check_out ? 'Choose another departure date.' : w.quote === null ? 'Wait for the new total, or choose another date.' : '',
      send: () => API.hotelChangeDeparture(w.booking.id, { check_out: w.date, total: w.quote, today: today() }),
    },
  };

  function draw() {
    const job = JOBS[w.job];
    $('#hfd-window').classList.toggle('is-booking', !!job.wide);
    $('#hfd-window').classList.toggle('is-narrow', !job.wide);
    $('#hfd-title').textContent = job.title;
    $('#hfd-form').innerHTML = job.html();
    window.HotelTab.pickers($('#hfd-form'));
    $('#hfd-save').textContent = job.save;
    job.live?.();
    $('#hfd-bill').style.display = w.job === 'checkOut' ? '' : 'none';
    $('#hfd-card').style.display = w.job === 'checkIn' ? '' : 'none';
  }

  function showError(msg) {
    const el = $('#hfd-err');
    el.textContent = msg || '';
    el.style.display = msg ? '' : 'none';
    if (msg) el.scrollIntoView({ block: 'nearest' });
  }

  /** The first ready rooms are chosen already, so the usual check-in is one click. */
  const suggest = () => w.booking.lines.flatMap(l => vacant(l.room_type_id).filter(r => r.condition === 'clean').slice(0, l.rooms).map(r => r.id));

  let opening = false;
  async function openJob(job, booking, btn) {
    if (opening || busy || !booking) return;
    opening = true;
    const icon = btn?.querySelector('i');
    const was = icon?.className;
    if (icon) icon.className = 'fa fa-spinner fa-spin';
    try {
      const next = { job, booking, rooms: [], picked: [], stay: booking.stays[0], date: booking.check_out, quote: null, requests: [], counts: {}, guests: 1, charge: job !== 'move', offer: null, asking: false };
      if (JOBS[job].needsRooms) {
        const res = await API.hotelDeskRooms(today());
        if (res.status !== 200) { toast(errorOf(res, 'Could not load the rooms'), 'error'); return; }
        next.rooms = res.body.data;
      }
      if (job === 'guests') {
        const res = await API.hotelQuoteGuests(booking.id, {}, true, today());
        if (res.status !== 200) { toast(errorOf(res, 'Could not load the guests'), 'error'); return; }
        next.offer = res.body.data;
        next.counts = Object.fromEntries(next.offer.lines.map(l => [l.id, l.guests]));
      }
      if (job === 'checkOut') { // charges may have been added on another PC
        const [res, requests] = await Promise.all([API.hotelBill(booking.id, today()), window.HotelRequests.openOf(booking.id)]);
        if (res.status !== 200) { toast(errorOf(res, 'Could not load the bill'), 'error'); return; }
        next.booking = res.body.data.booking;
        next.requests = requests;
      }
      w = next;
      if (job === 'checkIn') w.picked = suggest();
      draw();
      showError('');
      _rstPoWinShow($('#hfd-modal'));
    } finally {
      opening = false;
      if (icon) icon.className = was;
    }
  }

  function close() {
    if (busy) return;
    quoteSeq++;
    _rstPoWinHide($('#hfd-modal'));
  }

  async function save() {
    if (busy) return;
    const job = JOBS[w.job];
    const problem = job.check();
    showError(problem);
    if (problem) return;
    if (job.confirm && !await job.confirm()) return;
    if (busy) return;
    busy = true;
    const done = _rstPoBtnBusy($('#hfd-save'), 'Saving...');
    let res;
    try { res = await job.send(); } finally { busy = false; done(); }
    if (res.body?.errors?.rate) { // show the bill with the new rate
      const fresh = await API.hotelBill(w.booking.id, today());
      if (fresh.status === 200) { w.booking = fresh.body.data.booking; draw(); }
    }
    if (res.body?.errors?.requests) await reloadRequests(w); // added on another PC
    if (res.status !== 200) return showError(errorOf(res, 'Could not save. Try again.'));
    close();
    toast(job.done(res.body.data), 'success');
    window.HotelTab.refresh();
    if (w.job === 'checkOut') window.HotelBill.open(res.body.data, { print: true }); // the guest is waiting for the bill
    // The guest needs the code of the room that was just given
    const codes = !st.guest_page ? [] : w.job === 'checkIn' ? res.body.data.stays : w.job === 'addRoom' ? res.body.data.stays.filter(s => !w.booking.stays.some(o => o.id === s.id)) : [];
    if (codes.length) window.HotelGuestPage.tell(codes);
  }

  function pick(id) {
    const room = w.rooms.find(r => r.id === id);
    if (room.condition === 'dirty') return clean(room);
    if (w.job === 'move') { w.picked = [id]; askMove(`[data-room="${id}"]`); return; }
    if (w.job === 'addRoom') { // another room can have another limit and price
      Object.assign(w, { picked: [id], guests: 1, charge: true, offer: null });
      askRoom(`[data-room="${id}"]`);
      return;
    }
    else if (w.picked.includes(id)) w.picked = w.picked.filter(p => p !== id);
    else {
      // Enough rooms of this type already: the first one makes place
      const same = w.picked.filter(p => w.rooms.find(r => r.id === p).room_type_id === room.room_type_id);
      const need = w.booking.lines.find(l => l.room_type_id === room.room_type_id).rooms;
      if (same.length >= need) w.picked = w.picked.filter(p => p !== same[0]);
      w.picked = [...w.picked, id];
    }
    redraw(`[data-room="${id}"]`);
  }

  async function clean(room) {
    busy = true;
    const mine = w;
    $(`#hfd-form [data-room="${room.id}"] small`).innerHTML = '<i class="fa fa-spinner fa-spin hfd-spin"></i> Saving...';
    let res;
    try { res = await API.hotelRoomStatus(room.id, { condition: 'clean', today: today() }); } finally { busy = false; }
    if (w !== mine) return;
    if (res.status === 200) { room.condition = 'clean'; pick(room.id); } else { draw(); showError(errorOf(res, 'Could not change the room')); }
  }

  function redraw(focus) {
    draw();
    showError('');
    $(`#hfd-form ${focus}`)?.focus({ preventScroll: true });
  }

  let quoteSeq = 0;
  /** Get a new price; the window can be used meanwhile. Null when another one was asked after it. */
  async function ask(focus, request) {
    const seq = ++quoteSeq, mine = w;
    w.asking = true;
    redraw(focus);
    let res;
    try { res = await request(); } catch { res = { status: 0 }; }
    if (seq !== quoteSeq || w !== mine) return null;
    w.asking = false;
    return res;
  }

  /** The price of the new room is offered when it differs from what the guest pays now. */
  async function askMove(focus) {
    Object.assign(w, { offer: null, charge: false });
    const res = await ask(focus, () => API.hotelQuoteMove(w.stay.id, w.picked[0], today()));
    if (!res) return;
    if (res.status === 200 && Math.abs(res.body.data.total - w.booking.total) >= 0.01) w.offer = res.body.data;
    redraw(focus);
    if (res.status !== 200) showError(errorOf(res, 'Could not get the price of the new room. You can still move the guest at the same price.'));
  }

  async function askRoom(focus) {
    const res = await ask(focus, () => API.hotelQuoteRoom(w.booking.id, { room_id: w.picked[0], guests: w.guests, charge: w.charge ? 1 : 0, today: today() }));
    if (!res) return;
    const problem = res.status === 200 ? '' : errorOf(res, 'Could not get the new price. Try again.');
    if (!problem) w.offer = res.body.data;
    else if (w.offer) w.offer.failed = problem;
    redraw(focus);
    showError(problem);
  }

  async function askGuests(focus) {
    const res = await ask(focus, () => API.hotelQuoteGuests(w.booking.id, w.counts, w.charge, today()));
    if (!res) return;
    if (res.status === 200) w.offer = res.body.data;
    else w.offer.failed = errorOf(res, 'Could not get the new price. Try again.');
    redraw(focus);
    if (res.status !== 200) showError(w.offer.failed);
  }

  async function setDate(date) {
    const seq = ++quoteSeq;
    const mine = w;
    w.date = date;
    w.quote = null;
    redraw('#hfd-date');
    if (date === w.booking.check_out) return;
    const res = await API.hotelQuoteDeparture(w.booking.id, date, today());
    if (seq !== quoteSeq || w !== mine) return;
    if (res.status !== 200) return showError(errorOf(res, 'Could not get the new price. Try again.'));
    w.quote = res.body.data.total;
    redraw('#hfd-date');
  }

  // ── Wiring ──────────────────────────────────────────────────────────────
  $('#hfd-search').addEventListener('input', e => { st.q = e.target.value.trim(); if (st.loaded) render(); });
  $('#hfd-tabs').addEventListener('click', e => {
    const b = e.target.closest('[data-list]');
    if (!b) return;
    st.list = b.dataset.list;
    if (st.loaded) render(); else renderCounts();
  });
  $('#hfd-walkin').addEventListener('click', () => window.HotelBookings.create({ walkIn: true }));
  const onCard = e => {
    const btn = e.target.closest('[data-hfd]');
    if (btn?.dataset.hfd === 'retry') { load(); return; }
    const id = Number(e.target.closest('[data-id]')?.dataset.id);
    const booking = [...st.arrivals, ...st.in_house].find(b => b.id === id);
    if (!booking) return;
    if (btn?.dataset.hfd === 'code') window.HotelGuestPage.newCode(booking.stays.find(s => s.id === Number(btn.dataset.stay))).then(changed => { if (changed) load(); });
    else if (btn?.dataset.hfd === 'request') window.HotelRequests.create(btn, booking.id);
    else if (btn?.dataset.hfd === 'bill') window.HotelBill.open(booking, { btn });
    else if (btn) openJob(btn.dataset.hfd, booking, btn); else window.HotelBookings.view(booking);
  };
  $('#hfd-list').addEventListener('click', onCard);
  $('#hfd-list').addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.matches('[data-id]')) { e.preventDefault(); onCard(e); } });
  $('#hfd-close').addEventListener('click', close);
  $('#hfd-cancel').addEventListener('click', close);
  $('#hfd-save').addEventListener('click', save);
  // Last extras before the guest leaves: closing the bill comes back to check-out
  $('#hfd-bill').addEventListener('click', async e => {
    if (busy) return;
    const { booking } = w;
    if (await window.HotelBill.open(booking, { btn: e.currentTarget, onClose: b => openJob('checkOut', b) })) close();
  });
  // The guest signs it at the desk, with the rooms chosen here
  $('#hfd-card').addEventListener('click', async e => {
    if (busy) return;
    busy = true;
    const done = _rstPoBtnBusy(e.currentTarget, 'Printing...');
    try {
      await window.HotelPrint.card(w.booking, w.picked.map(id => w.rooms.find(r => r.id === id).name));
    } catch (err) {
      showError(`Could not print the card. ${err?.message || 'Try again.'}`);
    } finally { busy = false; done(); }
  });
  $('#hfd-modal').addEventListener('mousedown', e => { if (e.target.id === 'hfd-modal') close(); });
  $('#hfd-form').addEventListener('click', e => {
    if (busy) return;
    const t = sel => e.target.closest(sel);
    if (t('[data-hrq]')) {
      const request = w.requests.find(r => r.id === Number(t('[data-request]').dataset.request));
      if (request) doRequest(t('[data-hrq]').dataset.hrq, request, t('[data-hrq]'));
    } else if (t('[data-room]')) pick(Number(t('[data-room]').dataset.room));
    else if (t('[data-stay]')) {
      w.stay = w.booking.stays.find(s => s.id === Number(t('[data-stay]').dataset.stay));
      const focus = `[data-stay="${w.stay.id}"]`;
      if (w.picked.length) askMove(focus); else redraw(focus);
    } else if (t('[data-count]')) {
      const { count, by } = t('[data-count]').dataset;
      w.counts[count] += Number(by);
      askGuests(`[data-count="${count}"][data-by="${by}"]`);
    } else if (t('[data-guests-by]')) {
      w.guests += Number(t('[data-guests-by]').dataset.guestsBy);
      askRoom(`[data-guests-by="${t('[data-guests-by]').dataset.guestsBy}"]`);
    } else if (t('[data-charge]')) {
      w.charge = !!t('[data-charge]').dataset.charge;
      const focus = `[data-charge="${w.charge ? 1 : ''}"]`;
      if (w.job === 'guests') askGuests(focus); else if (w.job === 'addRoom') askRoom(focus); else redraw(focus);
    }
    else if (t('[data-more]')) setDate(addDays(w.booking.check_out < today() ? today() : w.booking.check_out, Number(t('[data-more]').dataset.more)));
  });
  $('#hfd-form').addEventListener('input', () => { if (JOBS[w.job].live) { showError(''); JOBS[w.job].live(); } });
  $('#hfd-form').addEventListener('change', e => { if (e.target.id === 'hfd-date' && e.target.value) setDate(e.target.value); });
  $('#hfd-form').addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.tagName === 'INPUT' && e.target.type !== 'date') { e.preventDefault(); save(); } });

  /** Open the Front Desk on one of its lists, from the Overview. */
  function show(list) {
    window.HotelTab.go('desk');
    Object.assign(st, { list, q: '' }); // after go(): another business starts again at Arrivals
    $('#hfd-search').value = '';
    if (st.loaded) render();
  }

  return { load, reset, show, checkIn: b => openJob('checkIn', b), checkOut: b => openJob('checkOut', b) };
})();
