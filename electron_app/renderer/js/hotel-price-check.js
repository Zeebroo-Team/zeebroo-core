'use strict';

// Hotel > Price Check: a caller asks for a price. Everything that can be sold is on the left, the price
// card on the right follows each click. Nothing is saved until the guest wants it: Book asks for the guest
// and saves rooms, package, services, tours and discount in one call. Rooms, extra guests and package are
// priced by HotelBookings.priceStay(), so the price said on the phone is the price of the booking.
// Server side: BookingApiController availability(), priceItems() and store(). Load after hotel-bookings.js.
window.HotelPriceCheck = (() => {
  const { errorOf, plural, today, addDays, nightsBetween, niceDate } = window.HotelTab;
  const { priceStay, extraGuests, stepper, stayItems, addOnItems, companyPart, BILL_TO } = window.HotelBookings;
  const Currency = window.HotelCurrency;
  const r2 = v => Math.round((v + Number.EPSILON) * 100) / 100;
  const clamp = (n, min, max) => Math.min(max, Math.max(min, n));
  const MOST = 99; // of one service or tour
  const MOST_TOURS = 20; // in one booking, the same as on the server
  const SHORT = { day: 'numeric', month: 'short' };
  const modal = $('#hpc-modal');
  const left = $('#hpc-left');
  const card = $('#hpc-card');
  const guestBox = $('#hpc-guest');

  let w = null;   // what the caller asks for
  let list = { items: [], tours: [], problem: '' }; // services, and tours and taxis
  let busy = false; // checking the price again, or saving
  let offerSeq = 0;
  let listSeq = 0;

  const blank = () => ({ check_in: today(), check_out: addDays(today(), 1), company_id: null, offer: null, loading: true, problem: '', notice: '',
    rooms: {}, package_id: null, items: {}, tours: {}, off: { type: 'percent', value: 0 },
    step: 'choose', guest: noGuest(), notes: '', reason: '', bill_to: 'guest', trips: {}, trips_for: '' });
  const noGuest = () => ({ customer_id: null, name: '', phone: null, email: null });
  const nights = () => nightsBetween(w.check_in, w.check_out);
  const typeById = id => w.offer?.types.find(t => t.id === id);
  const lines = () => Object.entries(w.rooms).filter(([, l]) => l.rooms > 0)
    .map(([id, l]) => ({ room_type_id: Number(id), rooms: l.rooms, guests: l.guests, charge_extra: l.charge !== false }));
  const guests = () => lines().reduce((n, l) => n + l.guests, 0);
  const isOpen = () => modal.style.display !== 'none' && !modal.classList.contains('mac-out');

  // ── Loading ─────────────────────────────────────────────────────────────
  /** Free rooms and prices for the dates and company. What was chosen stays, as far as it is still free. */
  async function loadOffer() {
    const seq = ++offerSeq;
    Object.assign(w, { loading: true, problem: '', notice: '' });
    if (w.check_in < today()) Object.assign(w, { loading: false, offer: null, problem: 'The arrival date has passed. Choose today or a later date.' });
    paint();
    if (!w.loading) return;
    const res = await API.hotelAvailability({ check_in: w.check_in, check_out: w.check_out, today: today(), company_id: w.company_id ?? '' }).catch(() => ({ status: 0 }));
    if (seq !== offerSeq) return; // other dates were chosen meanwhile
    w.loading = false;
    if (res.status !== 200) {
      w.offer = null;
      w.problem = errorOf(res, 'Could not load the prices. Try again.');
      paint();
      return;
    }
    w.offer = res.body.data;
    w.company_id = w.offer.company_id ?? null; // null when it was removed meanwhile
    const less = [];
    w.rooms = Object.fromEntries(w.offer.types.map(t => {
      const l = w.rooms[t.id] || { rooms: 0, guests: 0 };
      const rooms = Math.min(l.rooms, t.free);
      if (rooms < l.rooms) less.push(`${t.name}: ${rooms ? `only ${plural(rooms, 'room')} free` : 'full'} on these dates.`);
      return [t.id, { charge: l.charge, rooms, guests: rooms ? clamp(l.guests, rooms, rooms * t.max_guests) : 0 }];
    }));
    w.notice = less.join(' ');
    if (!w.offer.packages.some(p => p.id === w.package_id)) w.package_id = null;
    followGuests();
    paint();
  }

  /** The services and tours do not depend on the dates, so they are loaded when the window opens, and again before booking. */
  async function loadList() {
    const seq = ++listSeq;
    const failed = () => ({ status: 0 });
    const [items, tours] = await Promise.all([API.hotelPriceItems().catch(failed), hasMemberPerm('hotel_tours') ? API.hotelTourServices().catch(failed) : null]);
    if (seq !== listSeq) return;
    list = { items: items.status === 200 ? items.body.data : [], tours: tours?.status === 200 ? tours.body.data.services : [],
      problem: items.status !== 200 || (tours && tours.status !== 200) ? 'Could not load all services and tours.' : '' };
    paintExtras();
    paintCard();
  }

  /** A tour with a price per person is for all guests, until another number is chosen. */
  function followGuests() {
    list.tours.forEach(t => {
      const mine = w.tours[t.id];
      if (mine?.qty && !mine.typed && t.charge_per === 'person') mine.qty = clamp(guests(), 1, MOST);
    });
  }

  // ── Sums ────────────────────────────────────────────────────────────────
  /** The same shape as a booking, so the rows of the booking window can show it. */
  function sums() {
    const stay = priceStay(w.offer, lines(), lines().length ? w.package_id : null, nights());
    const items = list.items.filter(i => w.items[i.id] > 0).map(i => ({ ...i, qty: w.items[i.id], total: r2(i.price * w.items[i.id]) }));
    const tours = list.tours.filter(t => w.tours[t.id]?.qty > 0).map(t => ({ ...t, qty: w.tours[t.id].qty, total: r2(t.price * w.tours[t.id].qty) }));
    const add = rows => r2(rows.reduce((n, r) => n + r.total, 0));
    const charges_total = add(items), subtotal = r2(stay.total + charges_total);
    const { type, value } = w.off;
    const off = type === 'percent' ? Math.round(subtotal * Math.min(100, value)) / 100 : Math.min(subtotal, value);
    const bill = window.HotelSource.sums({ total: stay.total, charges_total }, off, w.offer?.rates, false);
    return { ...stay, check_in: w.check_in, check_out: w.check_out, rates: w.offer?.rates, charges_total, discount: off > 0 ? { amount: off } : null, add_ons: bill.add_ons,
      items, tours, bill_total: r2(bill.sum + add(tours)), too_much: type === 'percent' ? value > 100 : subtotal > 0 && value > subtotal };
  }

  // ── Left: what can be sold ──────────────────────────────────────────────
  const NONE = { id: null, name: 'No package', price: 0, description: 'Only the room' };

  function typeHtml(t) {
    const l = w.rooms[t.id], extra = extraGuests(t, l);
    const tag = t.is_special ? 'Special price' : t.is_company ? 'Company price' : t.seasons?.length ? t.seasons.join(', ') : '';
    const changed = t.normal_price != null && Math.abs(t.normal_price - t.stay_price) >= 0.01;
    return `<div class="hbk-type${t.free ? '' : ' is-full'}">
      <div class="htl-info"><div class="hbk-type-name">${escHtml(t.name)}</div>
        <small>${t.free ? `${t.free} of ${t.rooms} free` : t.rooms ? 'Full on these dates' : 'No rooms of this type'} · up to ${plural(t.max_guests, 'guest')} each</small>
        ${t.extra_guest_price > 0 && t.included_guests < t.max_guests ? `<small>${plural(t.included_guests, 'guest')} in the price, extra guest + ${escHtml(formatMoney(t.extra_guest_price))} per night</small>` : ''}</div>
      <div class="hbk-type-price">${escHtml(formatMoney(t.stay_price))}<small>${plural(nights(), 'night')}, 1 room</small>
        ${tag ? `<small class="hbk-special">${escHtml(tag)}</small>` : ''}${changed ? `<small>Normal ${escHtml(formatMoney(t.normal_price))}</small>` : ''}</div>
      <div class="hbk-type-steps"><label>Rooms ${stepper(t.id, 'rooms', l.rooms, 0, t.free, `${t.name}: rooms`)}</label>
        ${l.rooms ? `<label>Guests ${stepper(t.id, 'guests', l.guests, l.rooms, l.rooms * t.max_guests, `${t.name}: guests in all rooms`)}</label>` : ''}</div>
      ${extra ? `<div class="hbk-extra" role="group" aria-label="${escAttr(t.name)}: extra guests"><span>${plural(extra, 'extra guest')}</span>${[[true, `Charge ${formatMoney(extra * t.extra_guest_price)} per night`], [false, 'Free']].map(([on, text]) =>
        `<button type="button" class="htl-chip${(l.charge !== false) === on ? ' is-on' : ''}" aria-pressed="${(l.charge !== false) === on}" data-extra="${on ? 1 : ''}" data-extra-type="${t.id}">${escHtml(text)}</button>`).join('')}</div>` : ''}</div>`;
  }

  function packsHtml() {
    return `<div class="hbk-head">Package</div><div class="hbk-packs" role="radiogroup" aria-label="Package">${[NONE, ...w.offer.packages].map(p => {
      const on = p.id === w.package_id;
      return `<button type="button" class="hbk-pack${on ? ' is-on' : ''}" role="radio" aria-checked="${on}" data-pack="${p.id ?? ''}"><i class="fa ${on ? 'fa-circle-check' : 'fa-circle'}"></i><b>${escHtml(p.name)}</b>
        <small>${p.price > 0 ? `+ ${escHtml(formatMoney(p.price))} per ${p.charge_per === 'person' ? 'person' : 'room'}, per night` : escHtml(p.description || 'No extra charge')}</small></button>`;
    }).join('')}</div>`;
  }

  function paintDates() {
    const n = nights();
    $('#hpc-in').value = w.check_in;
    $('#hpc-in').min = today();
    $('#hpc-out').value = w.check_out;
    $('#hpc-out').min = addDays(w.check_in, 1);
    $('#hpc-nights').innerHTML = [1, 2, 3, 5, 7].map(d => `<button type="button" class="htl-chip${d === n ? ' is-on' : ''}" aria-pressed="${d === n}" data-nights="${d}">${plural(d, 'night')}</button>`).join('');
  }

  function paintCompany() {
    const firms = w.offer?.companies || [];
    $('#hpc-firm').innerHTML = !firms.length ? '' : `<div class="mac-field"><label for="hpc-company">Price for</label><select class="po-field-input" id="hpc-company">
      <option value="">Direct guest - normal prices</option>${firms.map(c => `<option value="${c.id}"${c.id === w.company_id ? ' selected' : ''}>${escHtml(c.name)}</option>`).join('')}</select></div>`;
    window.SearchSelect?.enhance($('#hpc-company'), { search: true, searchText: 'Search companies...', emptyText: 'No companies found' });
  }

  function paintRooms() {
    const box = $('#hpc-rooms');
    box.classList.toggle('is-loading', w.loading);
    $('#hpc-notice').textContent = w.notice;
    $('#hpc-notice').style.display = w.notice ? '' : 'none';
    if (w.problem) {
      box.innerHTML = `<div class="hpc-state"><i class="fa fa-triangle-exclamation"></i><p role="alert">${escHtml(w.problem)}</p><button type="button" class="po-btn-ghost" data-retry>Try again</button></div>`;
    } else if (!w.offer) {
      box.innerHTML = '<div class="hpc-state"><i class="fa fa-spinner fa-spin"></i><p>Loading prices...</p></div>';
    } else {
      box.innerHTML = `<div class="hbk-head">Rooms</div>${w.offer.types.length ? `<div class="hbk-group">${w.offer.types.map(typeHtml).join('')}</div>`
        : '<p class="htl-hint">No rooms yet. Add your rooms in Rooms &amp; Rates first.</p>'}${w.offer.packages.length ? packsHtml() : ''}`;
    }
  }

  function paintExtras() {
    const row = (what, id, name, small, qty, max) => `<div class="hpc-item${qty ? ' is-on' : ''}"><div class="htl-info"><b title="${escAttr(name)}">${escHtml(name)}</b><small>${escHtml(small)}</small></div>
      ${stepper(id, what, qty, 0, max, name)}</div>`;
    const group = (title, rows) => rows.length ? `<div class="hbk-head">${title}</div><div class="hpc-items">${rows.join('')}</div>` : '';
    $('#hpc-extras').innerHTML = group('Services &amp; Items', list.items.map(i => row('item', i.id, i.name, `${formatMoney(i.price)} each`, w.items[i.id] || 0, MOST)))
      + group('Tours &amp; Taxi', list.tours.map(t => {
        const blocked = t.safety?.status === 'blocked'; // it cannot be booked either
        return row('tour', t.id, t.name, blocked ? `${t.company} · Blocked` : `${formatMoney(t.price)} per ${t.charge_per === 'person' ? 'person' : 'trip'}`, w.tours[t.id]?.qty || 0, blocked ? 0 : MOST);
      })) + (list.problem ? `<p class="htl-hint">${list.problem} <button type="button" class="hbk-link" data-retry-list>Try again</button></p>` : '');
  }

  // ── Right: the price card ───────────────────────────────────────────────
  function cardLine(name, how, amount, remove = '', note = '') {
    return `<div class="hpc-line"><div class="htl-info"><span>${escHtml(name)}</span>${how ? `<small>${escHtml(how)}</small>` : ''}${note ? `<small class="hbk-changed">${escHtml(note)}</small>` : ''}</div><b>${escHtml(amount)}</b>
      ${remove ? `<button type="button" class="hpc-x" data-remove="${remove}" aria-label="Remove ${escAttr(name)}" title="Remove"><i class="fa fa-xmark"></i></button>` : '<span class="hpc-x"></span>'}</div>`;
  }

  function paintCard() {
    const b = sums(), ready = !!w.offer && !w.loading;
    const company = w.offer?.companies?.find(c => c.id === w.company_id);
    card.classList.toggle('is-loading', w.loading);
    card.classList.toggle('is-booking', w.step === 'guest');
    $('#hpc-stay').textContent = `${niceDate(w.check_in, SHORT)} - ${niceDate(w.check_out, SHORT)} · ${plural(nights(), 'night')}${guests() ? ` · ${plural(guests(), 'guest')}` : ''}`;
    $('#hpc-for').textContent = company?.name || 'Direct guest';

    const stay = stayItems(b);
    const rows = stay.map((i, n) => {
      if (i.line) {
        const normal = i.line.normal_total;
        return cardLine(`${i.line.rooms} x ${i.line.type_name}`, i.how, formatMoney(i.total), `room:${i.line.room_type_id}`,
          normal != null && Math.abs(normal - i.total) >= 0.01 ? `Normal price ${formatMoney(normal)}` : '');
      }
      return cardLine(i.title || i.name, i.how, formatMoney(i.total), b.package_name && n === stay.length - 1 ? 'pack:' : '');
    });
    b.items.forEach(i => rows.push(cardLine(i.name, `${i.qty} x ${formatMoney(i.price)}`, formatMoney(i.total), `item:${i.id}`)));
    b.tours.forEach(t => rows.push(cardLine(t.name, `${plural(t.qty, t.charge_per === 'person' ? 'person' : 'trip').replace('persons', 'people')} x ${formatMoney(t.price)}`, formatMoney(t.total), `tour:${t.id}`)));
    $('#hpc-lines').innerHTML = rows.join('') || '<div class="hpc-state"><i class="fa fa-receipt"></i><p>Choose rooms on the left to see the price.</p></div>';

    $('#hpc-off-note').textContent = b.too_much ? (w.off.type === 'percent' ? 'The discount cannot be more than 100%.' : 'The discount cannot be more than the price.')
      : b.discount && b.tours.length ? 'Tours and taxis do not get this discount.' : '';
    const sum = (name, how, amount) => `<div class="hbk-sum-row"><span>${escHtml(name)}${how ? `<small class="hbk-with-extra">${escHtml(how)}</small>` : ''}</span><b>${escHtml(amount)}</b></div>`;
    $('#hpc-sums').innerHTML = (b.discount ? sum('Discount', '', `- ${formatMoney(b.discount.amount)}`) : '') + addOnItems(b).map(a => sum(a.name, a.how, formatMoney(a.amount))).join('');
    $('#hpc-total').textContent = ready ? formatMoney(b.bill_total) : '-'; // never an old price while a new one loads
    $('#hpc-foreign').textContent = ready && b.bill_total > 0 ? Object.keys(w.offer.currencies || {}).map(c => Currency.show(b.bill_total, c, w.offer.currencies)).join('  ·  ') : '';
    const firm = company && w.step === 'guest' ? companyPart(b, w.bill_to, b.rates) : 0;
    $('#hpc-payer').innerHTML = firm > 0 ? sum(`${company.name} pays`, '', formatMoney(firm)) + sum('Guest pays', '', formatMoney(r2(b.bill_total - firm))) : '';
  }

  function paint() { paintDates(); paintCompany(); paintRooms(); paintExtras(); paintCard(); }

  // ── Booking ─────────────────────────────────────────────────────────────
  function showError(msg) {
    $('#hpc-err').textContent = msg || '';
    $('#hpc-err').style.display = msg ? '' : 'none';
  }

  /** The taxis and tours to book. Each trip has its own day, such as a pickup and a drop. */
  function trips() {
    const stay = `${w.check_in} ${w.check_out}`;
    if (w.trips_for !== stay) { // other dates: the days are chosen again
      Object.values(w.trips).forEach(t => { t.date = w.check_in; });
      w.trips_for = stay;
    }
    return sums().tours.flatMap(t => Array.from({ length: t.charge_per === 'person' ? 1 : t.qty }, (_, i) => {
      const key = `${t.id}-${i}`;
      w.trips[key] ??= { date: w.check_in, time: '', pickup: '' };
      return { key, service: t, details: w.trips[key], no: t.charge_per !== 'person' && t.qty > 1 ? i + 1 : 0,
        people: t.charge_per === 'person' ? t.qty : Math.max(1, guests()), price: t.charge_per === 'person' ? t.total : t.price };
    }));
  }

  function guestHtml() {
    const g = w.guest, saved = !!g.customer_id, b = sums(), list = trips();
    const must = '<span class="mac-required">*</span>';
    return `<div class="rst-pow-grid">
        <div class="mac-field rst-pow-full hbk-guest-name"><label for="hpc-name">Guest name ${must}</label>
          <input type="text" class="po-field-input" id="hpc-name" maxlength="120" autocomplete="off" placeholder="Type a name, phone or ID to find a saved guest" value="${escAttr(g.name)}"${saved ? ' readonly' : ''}>
          ${saved ? '<button type="button" class="hbk-link" data-guest-clear>Choose another guest</button>' : ''}
          <div class="hbk-found" id="hpc-found" style="display:none"></div></div>
        <label class="mac-field">Phone<input type="tel" class="po-field-input" id="hpc-phone" maxlength="40" value="${escAttr(g.phone ?? '')}"></label>
        <label class="mac-field">Email<input type="email" class="po-field-input" id="hpc-email" maxlength="160" value="${escAttr(g.email ?? '')}"></label>
        ${w.company_id ? `<div class="mac-field rst-pow-full"><label for="hpc-billto">Who pays</label><select class="po-field-input" id="hpc-billto">${Object.entries(BILL_TO).map(([k, v]) => `<option value="${k}"${k === w.bill_to ? ' selected' : ''}>${v}</option>`).join('')}</select></div>` : ''}
        ${b.discount ? `<label class="mac-field rst-pow-full"><span>Reason for the discount ${must}</span><input type="text" class="po-field-input" id="hpc-reason" maxlength="200" placeholder="Regular guest, long stay..." value="${escAttr(w.reason)}"></label>` : ''}
        <label class="mac-field rst-pow-full">Notes<textarea class="po-field-input" id="hpc-notes" rows="2" maxlength="1000" placeholder="Late arrival, extra bed...">${escHtml(w.notes)}</textarea></label></div>
      ${list.length ? `<div class="hbk-head">Tours &amp; Taxi</div>${list.map(t => `<div class="hpc-trip" data-trip="${t.key}">
        <div class="hpc-trip-head"><span>${escHtml(t.service.name)}${t.no ? ` ${t.no}` : ''}<small>${escHtml(t.service.company)} · ${t.people} ${t.people === 1 ? 'person' : 'people'}</small></span><span>${escHtml(formatMoney(t.price))}</span></div>
        <div class="rst-pow-grid"><label class="mac-field"><span>Date ${must}</span><input type="date" class="po-field-input" data-of="date" min="${today()}" value="${escAttr(t.details.date)}"></label>
          <label class="mac-field">Time<input type="time" class="po-field-input" data-of="time" value="${escAttr(t.details.time)}"></label>
          <label class="mac-field">Pickup place<input type="text" class="po-field-input" data-of="pickup" maxlength="150" placeholder="Airport, hotel lobby..." value="${escAttr(t.details.pickup)}"></label></div>
        <div data-warn>${window.HotelTours.warn(t.service.safety, t.details.date || today())}</div></div>`).join('')}` : ''}
      <p class="htl-hint">The guest is saved in Customers.${list.length ? ' Tours and taxis go on the room bill. Add the driver later in the booking.' : ''} To take an advance, open the bill of the booking.</p>`;
  }

  /** Keep what is typed, so Back loses nothing. */
  function capture() {
    if (w.step !== 'guest') return;
    const val = id => $(id)?.value.trim() ?? '';
    Object.assign(w.guest, { name: val('#hpc-name'), phone: val('#hpc-phone') || null, email: val('#hpc-email') || null });
    w.notes = val('#hpc-notes');
    if ($('#hpc-reason')) w.reason = val('#hpc-reason');
    guestBox.querySelectorAll('[data-trip]').forEach(el => el.querySelectorAll('[data-of]').forEach(i => { w.trips[el.dataset.trip][i.dataset.of] = i.value.trim(); }));
  }

  function drawGuest() {
    guestSeq++; // a search for the form before this one
    guestBox.innerHTML = guestHtml();
    window.HotelTab.pickers(guestBox);
  }

  /** Go to a step of the same window. slide: '' without the movement. */
  function show(step, slide = '') {
    w.step = step;
    const guest = step === 'guest';
    $('#hpc-title').textContent = guest ? 'Guest Details' : 'Price Check';
    $('#hpc-info').textContent = guest ? '' : 'Nothing is saved until you book';
    $('#hpc-choose').style.display = guest ? 'none' : '';
    guestBox.style.display = guest ? '' : 'none';
    modal.querySelectorAll('[data-hpc-step]').forEach(b => { b.style.display = b.dataset.hpcStep === step ? '' : 'none'; });
    if (guest) drawGuest(); else guestBox.innerHTML = '';
    const box = guest ? guestBox : $('#hpc-choose');
    box.className = '';
    void box.offsetWidth; // restart the slide
    box.className = slide;
    left.scrollTop = 0;
    showError('');
    paintCard();
    if (guest) setTimeout(() => $(w.guest.customer_id ? '#hpc-phone' : '#hpc-name')?.focus({ preventScroll: true }), 60);
  }

  /** Run a request with a spinner in the clicked button and the window locked. */
  async function working(btn, text, task) {
    busy = true;
    $('#hpc-body').inert = true;
    const done = _rstPoBtnBusy(btn, text);
    try { return await task(); } finally { busy = false; $('#hpc-body').inert = false; done(); }
  }

  /** The call may have taken a while: check the rooms and prices again before the guest is asked for anything. */
  async function book(btn) {
    showError('');
    if (w.loading || !w.offer) return showError(w.problem || 'Wait for the prices to load.');
    if (!lines().length) return showError('Choose at least one room.');
    const said = sums();
    if (said.too_much) return showError(w.off.type === 'percent' ? 'The discount cannot be more than 100%.' : 'The discount cannot be more than the price.');
    if (said.discount && !hasMemberPerm('hotel_discount')) return showError('You do not have permission to save a discount. Remove the discount, or ask a manager to book this.');
    if (trips().length > MOST_TOURS) return showError(`One booking can have ${MOST_TOURS} tours and taxis at most.`);
    await working(btn, 'Checking...', () => Promise.all([loadOffer(), loadList()]));
    const now = sums();
    if (w.problem || w.notice) return showError(w.problem || w.notice);
    if (list.problem && (said.items.length || said.tours.length)) return showError(`${list.problem} Try again.`);
    if (Math.abs(now.bill_total - said.bill_total) >= 0.01) return showError(`The price has changed from ${formatMoney(said.bill_total)} to ${formatMoney(now.bill_total)}. Tell the customer, then click Book again.`);
    show('guest', 'htl-slide-next');
  }

  async function save(btn) {
    capture();
    showError('');
    const b = sums(), booked = trips();
    if (!w.guest.name) return showError('Enter the guest name.');
    if (!$('#hpc-email').checkValidity()) return showError('Check the email address.');
    if (b.discount && !w.reason) return showError('Enter a reason for the discount.');
    if (booked.some(t => !t.details.date)) return showError('Choose the date of each tour and taxi.');
    if (booked.some(t => t.details.date < today())) return showError('The date of a tour or taxi has passed.');
    const body = {
      today: today(), check_in: w.check_in, check_out: w.check_out, lines: lines(), package_id: w.package_id, company_id: w.company_id, bill_to: w.company_id ? w.bill_to : 'guest',
      total: b.total, bill_total: b.bill_total, guest: w.guest, notes: w.notes || null,
      charges: b.items.map(i => ({ item_id: i.id, quantity: i.qty })),
      tours: booked.map(t => ({ service_id: t.service.id, service_date: t.details.date, service_time: t.details.time || null, pickup: t.details.pickup || null, people: t.people, price: t.price, pay_by: 'room' })),
      ...(b.discount ? { discount: { type: w.off.type, value: w.off.value, reason: w.reason } } : {}),
    };
    let moved = false; // a room was taken or a price changed
    const res = await working(btn, 'Saving...', async () => {
      const r = await API.hotelCreateBooking(body).catch(() => ({ status: 0 }));
      moved = r.status === 422 && Object.keys(r.body?.errors || {}).some(f => /^(lines|total|package|company|charges|check_|service_id|value|discount\.value)/.test(f));
      if (moved) await Promise.all([loadOffer(), loadList()]);
      return r;
    });
    if (res.status === 200 || res.status === 201) {
      const made = res.body.data;
      close();
      toast(`${made.reference} is booked for ${made.guest.name}`, 'success');
      window.HotelTab.refresh();
      window.HotelMessages.offer(made);
      return;
    }
    if (moved) show('choose', 'htl-slide-back');
    showError(errorOf(res, 'Could not save the booking. Try again.'));
  }

  // Saved customers that match what is typed as the guest
  let guestTimer = null;
  let guestSeq = 0;
  let found = [];
  function searchGuests(q) {
    clearTimeout(guestTimer);
    const seq = ++guestSeq, box = $('#hpc-found');
    if (q.length < 2) { box.style.display = 'none'; return; }
    guestTimer = setTimeout(async () => {
      const res = await API.hotelGuests(q).catch(() => ({ status: 0 }));
      if (seq !== guestSeq || !box.isConnected) return;
      found = res.status === 200 ? res.body.data : [];
      box.style.display = found.length ? '' : 'none';
      box.innerHTML = found.map((g, i) => `<button type="button" data-guest="${i}"><b>${escHtml(g.name)}</b><small>${escHtml([g.phone, g.id_number].filter(Boolean).join(' · '))}</small></button>`).join('');
    }, 250);
  }

  // ── Opening and closing ─────────────────────────────────────────────────
  function start() {
    w = blank();
    show('choose');
    $('#hpc-off').value = '';
    paintOffType();
    loadOffer();
  }

  function open() {
    if (isOpen()) return;
    list = { items: [], tours: [], problem: '' };
    start();
    loadList();
    _rstPoWinShow(modal);
    setTimeout(() => $('#hpc-in').focus({ preventScroll: true }), 60);
  }

  function close() {
    if (busy) return;
    guestSeq++;
    offerSeq++;
    listSeq++;
    _rstPoWinHide(modal);
  }

  function paintOffType() {
    card.querySelectorAll('[data-off]').forEach(b => {
      const on = b.dataset.off === w.off.type;
      b.classList.toggle('active', on);
      b.setAttribute('aria-pressed', on);
    });
  }

  // ── Wiring ──────────────────────────────────────────────────────────────
  /** Draw again after a click, with the focus back on the same button, or beside it when that one is off now. */
  function redraw(selector, ...parts) {
    parts.forEach(p => p());
    paintCard();
    const again = left.querySelector(selector);
    (again?.disabled ? again.parentElement.querySelector('button:not(:disabled)') : again)?.focus({ preventScroll: true });
  }

  function step({ stepId, what, by }) {
    const id = Number(stepId), n = Number(by);
    if (what === 'rooms' || what === 'guests') {
      const t = typeById(id), l = w.rooms[id];
      if (what === 'rooms') {
        l.rooms = clamp(l.rooms + n, 0, t.free);
        if (n > 0) l.guests += Math.min(2, t.max_guests);
      } else l.guests += n;
      l.guests = l.rooms ? clamp(l.guests, l.rooms, l.rooms * t.max_guests) : 0;
      w.notice = '';
      followGuests();
    } else if (what === 'item') {
      w.items[id] = clamp((w.items[id] || 0) + n, 0, MOST);
    } else {
      const mine = w.tours[id] || { qty: 0 }, t = list.tours.find(s => s.id === id);
      const first = !mine.qty && n > 0; // starts with all the guests
      w.tours[id] = { qty: first && t.charge_per === 'person' ? clamp(guests(), 1, MOST) : clamp(mine.qty + n, 0, MOST), typed: !first };
    }
    redraw(`[data-step-id="${stepId}"][data-what="${what}"][data-by="${by}"]`, ...(what === 'rooms' || what === 'guests' ? [paintRooms, paintExtras] : [paintExtras]));
  }

  left.addEventListener('click', e => {
    if (w.step === 'guest') return; // it has its own
    if (e.target.closest('button')) showError('');
    const t = sel => e.target.closest(sel);
    if (t('[data-retry]')) loadOffer();
    else if (t('[data-retry-list]')) loadList();
    else if (t('[data-nights]')) { w.check_out = addDays(w.check_in, Number(t('[data-nights]').dataset.nights)); loadOffer(); }
    else if (w.loading && t('#hpc-rooms')) return; // the prices on screen are the old ones
    else if (t('[data-by]')) step(t('[data-by]').dataset);
    else if (t('[data-extra-type]')) {
      const { extraType, extra } = t('[data-extra-type]').dataset;
      w.rooms[extraType].charge = !!extra;
      redraw(`[data-extra-type="${extraType}"][data-extra="${extra}"]`, paintRooms);
    } else if (t('[data-pack]')) {
      w.package_id = Number(t('[data-pack]').dataset.pack) || null;
      redraw('.hbk-pack.is-on', paintRooms);
    }
  });
  left.addEventListener('change', e => {
    const { id, value } = e.target;
    if (id === 'hpc-company') {
      w.company_id = Number(value) || null;
      loadOffer().then(() => $('#hpc-company-ss')?.focus({ preventScroll: true }));
      return;
    }
    if (id !== 'hpc-in' && id !== 'hpc-out') return;
    if (!value) { paintDates(); return; } // cleared: the last date comes back
    if (id === 'hpc-in') {
      const n = Math.max(1, nights());
      w.check_in = value;
      w.check_out = addDays(value, n); // the length of the stay is kept
    } else w.check_out = value > w.check_in ? value : addDays(w.check_in, 1);
    loadOffer();
  });

  card.addEventListener('click', e => {
    const type = e.target.closest('[data-off]')?.dataset.off;
    if (type) { w.off.type = type; paintOffType(); paintCard(); $('#hpc-off').focus(); return; }
    const x = e.target.closest('[data-remove]')?.dataset.remove;
    if (!x || w.loading || w.step === 'guest') return;
    showError('');
    const [what, id] = x.split(':');
    if (what === 'room') { Object.assign(w.rooms[id], { rooms: 0, guests: 0, charge: undefined }); followGuests(); }
    else if (what === 'pack') w.package_id = null;
    else if (what === 'item') w.items[id] = 0;
    else w.tours[id] = { qty: 0 };
    paintRooms();
    paintExtras();
    paintCard();
  });
  $('#hpc-off').addEventListener('input', e => { w.off.value = Math.max(0, r2(Number(e.target.value) || 0)); showError(''); paintCard(); });
  $('#hpc-clear').addEventListener('click', () => { if (busy) return; start(); $('#hpc-in').focus({ preventScroll: true }); });
  $('#hpc-close').addEventListener('click', close);
  $('#hpc-done').addEventListener('click', close);
  $('#hpc-book').addEventListener('click', e => { if (!busy) book(e.currentTarget); });
  $('#hpc-save').addEventListener('click', e => { if (!busy) save(e.currentTarget); });
  $('#hpc-back').addEventListener('click', () => { if (!busy) { capture(); show('choose', 'htl-slide-back'); } });

  guestBox.addEventListener('input', e => {
    showError('');
    if (e.target.id === 'hpc-name' && !w.guest.customer_id) searchGuests(e.target.value.trim());
  });
  guestBox.addEventListener('change', e => {
    if (e.target.id === 'hpc-billto') { w.bill_to = e.target.value; paintCard(); return; }
    const trip = e.target.dataset.of === 'date' && e.target.closest('[data-trip]');
    if (trip) trip.querySelector('[data-warn]').innerHTML = window.HotelTours.warn(list.tours.find(t => t.id === Number(trip.dataset.trip.split('-')[0]))?.safety || {}, e.target.value || today());
  });
  guestBox.addEventListener('click', e => {
    const pick = e.target.closest('[data-guest]');
    if (!pick && !e.target.closest('[data-guest-clear]')) return;
    capture();
    w.guest = pick ? { ...found[Number(pick.dataset.guest)] } : noGuest();
    drawGuest();
    $(pick ? '#hpc-phone' : '#hpc-name').focus({ preventScroll: true });
  });
  $('#rb-hotel-price')?.addEventListener('click', open);

  return { open };
})();
