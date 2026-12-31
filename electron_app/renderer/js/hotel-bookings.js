'use strict';

// Hotel > Reservations: the list of bookings and the booking window (dates, rooms, guest,
// confirm), also used by the calendar. Server side: Modules/Hotel BookingApiController.
window.HotelBookings = (() => {
  const Pager = window.HotelPager;
  const Source = window.HotelSource;
  const Currency = window.HotelCurrency;
  const { errorOf, plural, today, addDays, nightsBetween, niceDate, addOns, withAddOns, twoLines } = window.HotelTab;
  const METHODS = { cash: 'Cash', card: 'Card', bank: 'Bank transfer', other: 'Other' };
  const DAY = { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' };
  const st = { view: 'upcoming', q: '', source: '', page: 1, rows: [], loaded: false, seq: 0 };

  // ── List ────────────────────────────────────────────────────────────────
  async function load() {
    const seq = ++st.seq;
    const list = $('#hbk-list');
    if (!st.loaded) list.innerHTML = '<div class="finance-loading"><i class="fa fa-spinner fa-spin"></i> Loading reservations...</div>';
    const res = await API.hotelBookings({ view: st.view, q: st.q, source: st.source, page: st.page, per_page: Pager.size(), today: today() });
    if (seq !== st.seq) return; // a newer search is on its way
    if (res.status !== 200) {
      st.loaded = false;
      Pager.paint($('#hbk-pager'), null);
      list.innerHTML = `<div class="finance-empty"><div class="finance-empty-icon"><i class="fa fa-triangle-exclamation"></i></div>
        <p>${escHtml(errorOf(res, 'Could not load reservations'))}</p><button type="button" class="htl-btn" data-hbk-retry>Try again</button></div>`;
      return;
    }
    const { data, meta } = res.body;
    st.page = meta.current_page; // the page before it when the last one became empty
    st.rows = data;
    st.loaded = true;
    render(meta);
  }

  function reset() {
    Object.assign(st, { view: 'upcoming', q: '', source: '', page: 1, rows: [], loaded: false });
    st.seq++;
    $('#hbk-search').value = $('#hbk-source').value = '';
  }

  function render(meta) {
    $$('#hbk-tabs .rst-status-tab').forEach(b => {
      b.classList.toggle('active', b.dataset.view === st.view);
      b.querySelector('.rst-tab-cnt').textContent = meta.counts[b.dataset.view] || '';
    });
    Pager.paint($('#hbk-pager'), meta, ['reservation', 'reservations']);

    if (!st.rows.length) {
      const [title, text] = st.q || st.source ? ['No reservations found', st.source ? 'Try another name, or show all sources.' : 'Try another name, phone or booking number.']
        : st.view === 'upcoming' ? ['No upcoming reservations', 'Click New Booking to book a room for a guest.']
        : ['Nothing here yet', 'Bookings appear here when there are any.'];
      $('#hbk-list').innerHTML = `<div class="finance-empty"><div class="finance-empty-icon"><i class="fa fa-calendar-check"></i></div><p>${title}</p><span>${text}</span></div>`;
      return;
    }
    // Upcoming bookings by how soon they matter; the other lists have no headings
    const now = today(), tomorrow = addDays(now, 1);
    const groups = st.view !== 'upcoming' ? [['', () => true]] : [
      ['Staying now',       b => b.status === 'checked_in'],
      ['Not arrived yet',   b => b.status === 'confirmed' && b.check_in < now],
      ['Arriving today',    b => b.status === 'confirmed' && b.check_in === now],
      ['Arriving tomorrow', b => b.check_in === tomorrow],
      ['Later',             b => b.check_in > tomorrow],
    ];
    const heads = ['Guest', 'Booking', 'Status', 'Stay', 'Guests', 'Rooms', '#Total', st.view === 'cancelled' ? '#Paid' : '#To pay'];
    $('#hbk-list').innerHTML = `<div class="htl-rooms"><table class="htl-table hhk-table hbk-table">
      <thead><tr>${heads.map(h => `<th${h.startsWith('#') ? ' class="num"' : ''}>${h.replace('#', '')}</th>`).join('')}</tr></thead>
      ${groups.map(([title, only]) => {
        const rows = st.rows.filter(only);
        return rows.length ? `<tbody>${title ? `<tr class="hhk-group"><th colspan="${heads.length}" scope="rowgroup"><div class="htl-floor-head">${title}<span>${plural(rows.length, 'booking')}</span></div></th></tr>` : ''}
          ${rows.map(listRow).join('')}</tbody>` : '';
      }).join('')}</table></div>`;
  }

  const cardRow = (label, value, long = false) => `<div class="htl-card-row"><span>${label}</span>${long ? `<em title="${value}">${value}</em>` : `<b>${value}</b>`}</div>`;
  const sum = (lines, key) => lines.reduce((n, l) => n + l[key], 0);
  /** Room numbers after check-in, before that what was booked. */
  const roomsText = b => b.stays?.length ? b.stays.map(s => s.room_name).join(', ') : b.lines.map(l => `${l.rooms} x ${l.type_name}`).join(', ');
  /** The room numbers as blue labels, so they are found at a glance. Only after check-in. */
  const roomLabel = name => `<em class="hbk-room-no"><i class="fa fa-bed"></i>${escHtml(name)}</em>`;
  const roomLabels = b => `<b class="hbk-room-nos">${b.stays.map(s => roomLabel(s.room_name)).join('')}</b>`;
  /** For the middle of the title bar: two rooms fit there, the rest is a number. */
  function titleRooms(b) {
    const names = (b?.stays || []).map(s => s.room_name), more = names.length - 2;
    return names.slice(0, 2).map(roomLabel).join('') + (more > 0 ? `<span title="${escAttr(names.join(', '))}">+${more}</span>` : '');
  }
  const roomRow = b => b.stays?.length ? `<div class="hbk-sum-row is-room"><span>${b.stays.length === 1 ? 'Room' : 'Rooms'}</span>${roomLabels(b)}</div>` : '';
  /** What the guest has left to pay, without the company's part and what a website was paid. Below zero: money to give back. */
  const balanceOf = b => Math.round(((b.guest_total ?? b.bill_total) - b.paid_total) * 100) / 100;
  /** Who pays a booking of a company. */
  const BILL_TO = { guest: 'The guest pays everything', stay: 'Company pays rooms and package', all: 'Company pays everything' };
  /** What the company pays, for a price that is not saved yet. The same as HotelBooking::companyPart() on the server. */
  function companyPart(b, billTo, rates) {
    if (billTo === 'guest') return 0;
    if (billTo === 'all') return b.bill_total;
    const r2 = v => Math.round((v + Number.EPSILON) * 100) / 100;
    const subtotal = b.total + (b.charges_total || 0);
    return Math.min(b.bill_total, withAddOns(subtotal > 0 ? r2(b.total - (b.discount?.amount || 0) * b.total / subtotal) : 0, rates));
  }

  /** [colour, words] for where the booking is now. */
  function stage(b) {
    const now = today();
    if (b.status === 'cancelled') return ['called-off', 'Cancelled']; // not is-cancelled: restaurant-waste.css styles that class everywhere
    if (b.status === 'no_show') return ['past', 'Did not come'];
    if (b.status === 'checked_out') return ['past', 'Checked out'];
    if (b.status === 'checked_in') return b.check_out < now ? ['ooo', 'Should have left'] : ['ready', b.check_out === now ? 'Leaves today' : 'In house'];
    if (b.check_in < now) return ['dirty', 'Not arrived'];
    return ['next', b.check_in === now ? 'Arrives today' : 'Confirmed'];
  }

  /** Two letters at most: 'Nimal Perera' is NP. */
  const initials = name => (name.match(/[\p{L}\p{N}]+/gu) || ['?']).slice(0, 2).map(w => [...w][0]).join('').toUpperCase();

  /** Card of a booking with the given content and buttons, for the front desk. */
  function cardHtml(b, body, acts = '') {
    const [tone, words] = stage(b);
    return `<div class="htl-card hfd-card is-${tone}" data-id="${b.id}" role="button" tabindex="0">
      <div class="htl-card-top">
        <span class="htl-card-ico">${escHtml(initials(b.guest.name))}</span>
        <div class="htl-info">
          <div class="htl-card-name" title="${escAttr(b.guest.name)}">${escHtml(b.guest.name)}</div>
          <div class="htl-card-sub">${b.reference}${b.guest.phone ? ` · ${escHtml(b.guest.phone)}` : ''}</div>
        </div>
        <span class="hbk-stage is-${tone}">${words}</span>
      </div>
      ${body}
      ${acts ? `<div class="htl-card-acts">${acts}</div>` : ''}</div>`;
  }

  /** One line per booking, like Rooms & Rates; a click opens it. data-label: the name of the value on a phone. */
  function listRow(b) {
    const [tone, words] = stage(b), short = { day: 'numeric', month: 'short' };
    const closed = ['cancelled', 'no_show'].includes(b.status);
    const cell = (label, name, main, small) => `<td class="${name}" data-label="${label}"><div>${twoLines(main, small)}</div></td>`;
    return `<tr data-id="${b.id}" tabindex="0">
      <td class="htl-col-room hbk-col-guest"><div><span>${twoLines(b.guest.name, b.guest.phone)}</span></div></td>
      ${cell('Booking', 'hbk-col-ref', b.reference, b.company?.name || b.source?.name)}
      <td class="hhk-col-status"><span class="htl-pill is-${tone}">${words}</span></td>
      ${cell('Stay', 'hbk-col-stay', `${niceDate(b.check_in, short)} - ${niceDate(b.check_out, short)}`, plural(nightsBetween(b.check_in, b.check_out), 'night'))}
      ${cell('Guests', 'hbk-col-stay', plural(sum(b.lines, 'guests'), 'guest'))}
      ${b.stays?.length ? `<td class="hbk-col-rooms" data-label="${b.stays.length === 1 ? 'Room' : 'Rooms'}"><div>${roomLabels(b)}${b.package_name ? `<small title="${escAttr(b.package_name)}">${escHtml(b.package_name)}</small>` : ''}</div></td>` : cell('Rooms', 'hbk-col-rooms', roomsText(b), b.package_name)}
      ${cell('Total', 'num', formatMoney(b.bill_total))}
      ${closed ? cell('Paid', 'num', formatMoney(b.paid_total + b.website_total), b.website_total > 0 ? 'Kept' : b.sale_number ? 'Advance kept' : 'Paid') : cell('To pay', 'num', formatMoney(balanceOf(b)))}
    </tr>`;
  }

  // ── Booking window ──────────────────────────────────────────────────────
  const STEPS = ['dates', 'rooms', 'guest', 'confirm'];
  const win = $('#hbk-window');
  let w = null;     // the booking being made, changed or viewed
  let busy = false;
  let guestSeq = 0;

  const nights = () => nightsBetween(w.check_in, w.check_out);
  const typeById = id => w.offer?.types.find(t => t.id === id);
  const chosen = () => Object.entries(w.rooms).filter(([, l]) => l.rooms > 0).map(([id, l]) => ({ room_type_id: Number(id), rooms: l.rooms, guests: l.guests, charge_extra: chargesExtra(Number(id)) }));

  // Guests that the room price does not include. The server does the same: HotelRoomType::extraGuests()
  const extraGuests = (t, l) => t?.extra_guest_price > 0 ? Math.max(0, l.guests - l.rooms * t.included_guests) : 0;
  /** A saved booking keeps its choice of charged or free, until the user makes another one. */
  function chargedBefore(id) {
    const l = w.booking?.lines.find(b => b.room_type_id === id);
    return !l || l.extra_per_night > 0 || !extraGuests(typeById(id), l);
  }
  const chargesExtra = id => w.rooms[id]?.charge ?? chargedBefore(id);
  const clamp = (n, min, max) => Math.min(max, Math.max(min, n));

  /** True while dates, company, rooms and package are as they were booked: the agreed price stays. */
  function stayUnchanged() {
    const b = w.booking;
    if (!b || b.check_in !== w.check_in || b.check_out !== w.check_out || (b.package_id ?? null) !== w.package_id || (b.company?.id ?? null) !== w.company_id) return false;
    const key = lines => lines.map(l => `${l.room_type_id}:${l.rooms}:${l.guests}`).sort().join();
    return key(b.lines) === key(chosen()) && chosen().every(l => l.charge_extra === chargedBefore(l.room_type_id));
  }

  /** Room lines, package and total to show and to send. A website has its own price. */
  function price() {
    const own = ownPrice();
    return Source.isWeb(w.src) ? Source.withPrice(own, Source.priceOf(w.src, ownFull())) : own;
  }

  const ratesOf = () => w.booking ? w.booking.rates : w.offer?.rates;
  /** The hotel's own price of the stay, with service charge and tax. */
  const ownFull = () => withAddOns(ownPrice().total, ratesOf());

  /** Rooms, extra guests and package for n nights, with the prices of an offer. The Price Check window uses it too, so both say the same price. */
  function priceStay(offer, wanted, packageId, n) {
    const lines = wanted.map(l => {
      const t = offer?.types.find(x => x.id === l.room_type_id), extra_per_night = l.charge_extra ? Math.round(extraGuests(t, l) * (t?.extra_guest_price || 0) * 100) / 100 : 0;
      return { ...l, type_name: t?.name || '', extra_per_night, extra_guests: extraGuests(t, l), total: (t?.stay_price || 0) * l.rooms + extra_per_night * n,
        normal_total: (t?.normal_price ?? NaN) * l.rooms + extra_per_night * n }; // NaN: an older server does not send it
    });
    const pack = offer?.packages.find(p => p.id === packageId);
    const package_total = pack ? pack.price * sum(lines, pack.charge_per === 'person' ? 'guests' : 'rooms') * n : 0;
    const total = Math.round((sum(lines, 'total') + package_total) * 100) / 100;
    return { lines, package_name: pack?.name || null, package_per: pack?.charge_per, package_total, total };
  }

  /** Rooms and package at the price of the hotel, or of the chosen company. */
  function ownPrice() {
    const b = w.booking;
    if (stayUnchanged()) {
      const lines = b.source ? b.lines.map(l => ({ ...l, total: l.own_total ?? l.total })) : b.lines;
      const package_total = b.source ? b.source.own_package_total : b.package_total;
      return { lines, package_name: b.package_name, package_per: b.package_per, package_total, total: b.source ? Math.round((sum(lines, 'total') + package_total) * 100) / 100 : b.total };
    }
    return priceStay(w.offer, chosen(), w.package_id, nights());
  }

  /** Taxis and tours added to a new booking that go on the room bill. */
  const toursTotal = () => (w.tours || []).reduce((n, t) => n + (t.body.pay_by === 'room' ? t.body.price : 0), 0);

  /** wholeBill() and who pays which part of it. */
  function priceWithBill() {
    const p = wholeBill();
    const company_total = w.company_id ? companyPart(p, w.bill_to, ratesOf()) : 0;
    const web = Source.isWeb(w.src);
    const website_total = web ? Math.min(p.bill_total, Source.paidOf(w.src, ownFull())) : 0;
    return { ...p, company_total, website_total, guest_total: Math.round((p.bill_total - company_total - website_total) * 100) / 100,
      source: web ? { name: Source.nameOf(w.src), ref: w.src.ref } : null };
  }

  /** price() with service charge and tax, and the extra charges and discount that are on the bill already. */
  function wholeBill() {
    const p = price(), b = w.booking, web = Source.isWeb(w.src);
    if (!b) { const { add_ons, sum: bill_total } = Source.sums(p, 0, ratesOf(), web); const tours_total = toursTotal(); return { ...p, add_ons, tours_total, bill_total: Math.round((bill_total + tours_total) * 100) / 100 }; }
    const { charges_total, discount, add_ons, bill_total, restaurant_total, tours_total } = b;
    if (stayUnchanged() && !web && !b.source) return { ...p, charges_total, discount, add_ons, bill_total, restaurant_total, tours_total };
    const subtotal = p.total + charges_total;
    const amount = !discount ? 0 : discount.type === 'percent' ? Math.round(subtotal * discount.value) / 100 : Math.min(subtotal, discount.value);
    const bill = Source.sums({ total: p.total, charges_total }, amount, b.rates, web);
    return { ...p, charges_total, discount: discount && { ...discount, amount }, add_ons: bill.add_ons, restaurant_total, tours_total,
      bill_total: Math.round((bill.sum + restaurant_total + tours_total) * 100) / 100 };
  }

  /** Most rooms of a type this booking can have. It may keep the ones it already holds. */
  function maxRooms(type) {
    const b = w.booking;
    const inside = b && w.check_in >= b.check_in && w.check_out <= b.check_out;
    const held = inside ? b.lines.find(l => l.room_type_id === type.id)?.rooms || 0 : 0;
    return Math.max(type.free, held);
  }

  /** The company whose prices are used, or null. */
  const companyOf = () => w.offer?.companies?.find(c => c.id === w.company_id) || null;

  const req = label => `<span>${label} <span class="mac-required">*</span></span>`;
  const stepper = (id, what, value, min, max, label) => `<span class="hbk-stepper" role="group" aria-label="${escAttr(label)}">
    <button type="button" data-step-id="${id}" data-what="${what}" data-by="-1"${value <= min ? ' disabled' : ''} aria-label="Less"><i class="fa fa-minus"></i></button>
    <b>${value}</b>
    <button type="button" data-step-id="${id}" data-what="${what}" data-by="1"${value >= max ? ' disabled' : ''} aria-label="More"><i class="fa fa-plus"></i></button></span>`;

  /** Everything about the guest except the name. */
  function guestFields() {
    const g = w.guest;
    return `<label class="mac-field">Phone<input type="tel" class="po-field-input" id="hbk-phone" maxlength="40" value="${escAttr(g.phone ?? '')}"></label>
        <label class="mac-field">ID or passport number<input type="text" class="po-field-input" id="hbk-idno" maxlength="60" value="${escAttr(g.id_number ?? '')}"></label>
        <label class="mac-field rst-pow-full">Email<input type="email" class="po-field-input" id="hbk-email" maxlength="160" value="${escAttr(g.email ?? '')}"></label>
        <div class="hbk-head rst-pow-full hbk-more">For the registration card (optional)</div>
        <label class="mac-field">Nationality<input type="text" class="po-field-input" id="hbk-nation" maxlength="80" value="${escAttr(g.nationality ?? '')}"></label>
        <label class="mac-field">Date of birth<input type="date" class="po-field-input" id="hbk-birth" min="1900-01-02" max="${today()}" value="${escAttr(g.birth_date ?? '')}"></label>
        <label class="mac-field">Address<input type="text" class="po-field-input" id="hbk-address" maxlength="255" value="${escAttr(g.address ?? '')}"></label>
        <label class="mac-field">Vehicle number<input type="text" class="po-field-input" id="hbk-vehicle" maxlength="40" value="${escAttr(w.vehicle_number ?? '')}"></label>
        <label class="mac-field rst-pow-full">Notes<textarea class="po-field-input" id="hbk-notes" rows="2" maxlength="1000" placeholder="Late arrival, extra bed, airport pickup...">${escHtml(w.notes ?? '')}</textarea></label>`;
  }

  const HTML = {
    dates: () => `${w.walkIn ? '<p class="htl-hint">The guest arrives now. Choose the departure date.</p>' : ''}<div class="rst-pow-grid">
        <label class="mac-field">${req('Arrival')}<input type="date" class="po-field-input" id="hbk-in" value="${w.check_in}"${w.booking ? '' : ` min="${today()}"`}${w.walkIn ? ' disabled' : ''}></label>
        <label class="mac-field">${req('Departure')}<input type="date" class="po-field-input" id="hbk-out" value="${w.check_out}" min="${addDays(w.check_in, 1)}"></label>
      </div>
      <div class="htl-chips hbk-nights">${[1, 2, 3, 5, 7].map(n => `<button type="button" class="htl-chip" data-nights="${n}">${plural(n, 'night')}</button>`).join('')}</div>`,

    rooms: () => {
      if (!w.offer.types.length) return '<p class="htl-hint">No rooms yet. Add your rooms in Rooms &amp; Rates first.</p>';
      const none = { id: null, name: 'No package', price: 0, description: 'Only the room' };
      const packs = w.offer.packages;
      const firms = w.offer.companies || [];
      return `${firms.length ? `<div class="rst-pow-grid hbk-company"><div class="mac-field${w.company_id ? '' : ' rst-pow-full'}"><label for="hbk-company">Company or travel agent</label><select class="po-field-input" id="hbk-company">
        <option value="">None - normal prices</option>${firms.map(c => `<option value="${c.id}"${c.id === w.company_id ? ' selected' : ''}>${escHtml(c.name)}</option>`).join('')}</select></div>
        ${w.company_id ? `<div class="mac-field"><label for="hbk-billto">Who pays</label><select class="po-field-input" id="hbk-billto">${Object.entries(BILL_TO).map(([k, v]) => `<option value="${k}"${k === w.bill_to ? ' selected' : ''}>${v}</option>`).join('')}</select></div>` : ''}</div>` : ''}
      <div class="hbk-group">${w.offer.types.map(t => {
        const l = w.rooms[t.id] || { rooms: 0, guests: 0 };
        const max = maxRooms(t);
        return `<div class="hbk-type${max ? '' : ' is-full'}">
          <div class="htl-info"><div class="hbk-type-name">${escHtml(t.name)}</div>
            <small>${max ? `${t.free} of ${t.rooms} free` : t.rooms ? 'Full on these dates' : 'No rooms of this type'} · up to ${plural(t.max_guests, 'guest')} each</small>${t.extra_guest_price > 0 && t.included_guests < t.max_guests ? `<small>${plural(t.included_guests, 'guest')} in the price, extra guest + ${escHtml(formatMoney(t.extra_guest_price))} per night</small>` : ''}</div>
          <div class="hbk-type-price">${escHtml(formatMoney(t.stay_price))}<small>${plural(nights(), 'night')}, 1 room</small>${t.is_special || t.is_company ? `<small class="hbk-special">${t.is_special ? 'Special price' : 'Company price'}</small>` : ''}</div>
          <div class="hbk-type-steps">
            <label>Rooms ${stepper(t.id, 'rooms', l.rooms, 0, max, `${t.name}: rooms`)}</label>
            ${l.rooms ? `<label>Guests ${stepper(t.id, 'guests', l.guests, l.rooms, l.rooms * t.max_guests, `${t.name}: guests in all rooms`)}</label>` : ''}
          </div>
          ${l.rooms && extraGuests(t, l) ? `<div class="hbk-extra" role="group" aria-label="${escAttr(t.name)}: extra guests"><span>${plural(extraGuests(t, l), 'extra guest')}</span>${[[true, `Charge ${formatMoney(extraGuests(t, l) * t.extra_guest_price)} per night`], [false, 'Free']].map(([on, text]) =>
            `<button type="button" class="htl-chip${chargesExtra(t.id) === on ? ' is-on' : ''}" aria-pressed="${chargesExtra(t.id) === on}" data-extra="${on ? 1 : ''}" data-extra-type="${t.id}">${escHtml(text)}</button>`).join('')}</div>` : ''}</div>`;
      }).join('')}</div>
      ${packs.length ? `<div class="hbk-head">Package</div><div class="hbk-packs" role="radiogroup" aria-label="Package">${[none, ...packs].map(p => {
        const on = p.id === w.package_id;
        return `<button type="button" class="hbk-pack${on ? ' is-on' : ''}" role="radio" aria-checked="${on}" data-pack="${p.id ?? ''}">
          <i class="fa ${on ? 'fa-circle-check' : 'fa-circle'}"></i><b>${escHtml(p.name)}</b>
          <small>${p.price > 0 ? `+ ${escHtml(formatMoney(p.price))} per ${p.charge_per === 'person' ? 'person' : 'room'}, per night` : escHtml(p.description || 'No extra charge')}</small></button>`;
      }).join('')}</div>` : ''}`;
    },

    guest: () => {
      const g = w.guest, saved = !!g.customer_id;
      return `<div class="hbk-guest"><div class="rst-pow-grid">
        <div class="mac-field rst-pow-full hbk-guest-name"><label for="hbk-name">${req('Guest name')}</label>
          <input type="text" class="po-field-input" id="hbk-name" maxlength="120" autocomplete="off" placeholder="Type a name, phone or ID to find a saved guest" value="${escAttr(g.name)}"${saved ? ' readonly' : ''}>
          ${saved ? '<button type="button" class="hbk-link" data-guest-clear>Choose another guest</button>' : ''}
          <div class="hbk-found" id="hbk-found" style="display:none"></div></div>
        ${guestFields()}</div>
        <div class="rst-pow-grid hbk-guest-pay">${sourceFields()}
        ${w.booking || priceWithBill().guest_total <= 0 ? '' : `${advanceCurrency()}<label class="mac-field">Advance paid<input type="number" class="po-field-input" id="hbk-adv" min="0" step="0.01" placeholder="0.00" value="${escAttr(w.advance_typed || '')}" data-wheel-blur></label>
        <div class="mac-field"><label for="hbk-method">Paid by</label><select class="po-field-input" id="hbk-method">${Object.entries(METHODS).map(([k, v]) => `<option value="${k}"${k === w.advance_method ? ' selected' : ''}>${v}</option>`).join('')}</select></div><div class="rst-pow-full hcu-given-row">${Currency.givenHtml('#hbk-method', w.advance_given)}</div>`}
        <div class="rst-pow-full"><div class="hbk-head">Payment details</div>
          <div class="hbk-group hbk-pay" id="hbk-pay-box">${payBox()}</div></div></div></div>
        <p class="htl-hint">The guest is saved in Customers. ${w.booking ? 'To take a payment, open the bill of this booking.' : priceWithBill().guest_total <= 0 ? (w.company_id ? 'The company pays after the stay, so there is no advance.' : 'The guest has paid the website, so there is no advance. Extras are paid at check-out.') : 'The advance is counted in the cash drawer today when it is paid in cash. It becomes income at check-out.'}</p>`;
    },

    /** Correct where the guest booked, also after check-in. */
    source: () => `<div class="rst-pow-grid">${sourceFields()}</div><div class="hbk-group" id="hbk-pay-box">${payBox()}</div>
        <p class="htl-hint">The change is kept in the bill history.</p>`,

    /** Correct the guest of a saved booking, also after check-in. */
    details: () => `<div class="rst-pow-grid">
        <label class="mac-field rst-pow-full">${req('Guest name')}<input type="text" class="po-field-input" id="hbk-name" maxlength="120" autocomplete="off" value="${escAttr(w.guest.name)}"></label>
        ${guestFields()}</div>
        <p class="htl-hint">The name, contact and ID details are also changed in Customers and on other bookings of this guest.</p>`,

    confirm: () => summaryHtml({ ...w, ...priceWithBill(), rates: ratesOf(), company: companyOf(), paid_total: w.booking ? w.booking.paid_total : w.advance_amount, reference: w.booking?.reference, status: 'confirmed' }) + newToursHtml(),
    view: () => {
      const link = (key, title, small) => `<button type="button" class="hbk-sum-row hbl-charge hbl-meal" data-hbk-open="${key}"><span class="htl-info"><span>${title}</span><small id="hbk-${key}-note">${small}</small></span><i class="fa fa-chevron-right"></i></button>`;
      const edit = canEditGuest();
      const { guest: g, vehicle_number, notes } = w.booking;
      const empty = ![g.phone, g.email, g.id_number, g.nationality, g.birth_date, g.address, vehicle_number, notes].some(Boolean);
      return `${summaryHtml(w.booking, edit)}<div id="hbk-tours">${bookedToursHtml()}</div><div class="hbk-group">${canAddTour(w.booking) ? link('tour', 'Add taxi or tour', 'Airport pickup, city tour') : ''}${edit && empty ? link('guest', 'Add guest details', 'Phone, email, ID and address') : ''}${canEditSource() ? link('source', 'Booking source', escHtml(sourceText(w.booking))) : ''}${link('messages', 'Messages to the guest', w.messages ? escHtml(window.HotelMessages.lastText(w.messages.history)) : 'Email or WhatsApp')}
        ${['confirmed', 'checked_in'].includes(w.booking.status) ? link('card', 'Registration card', 'Print it for the guest to sign') : ''}</div>`;
    },

    /** A booking with payments is cancelled: what happens to the money. */
    money: () => {
      const b = w.booking;
      const card = (key, title, text) => `<button type="button" class="hbk-pack${w.advance === key ? ' is-on' : ''}" role="radio" aria-checked="${w.advance === key}" data-advance="${key}">
        <i class="fa ${w.advance === key ? 'fa-circle-check' : 'fa-circle'}"></i><b>${title}</b><small>${text}</small></button>`;
      const web = b.website_total > 0;
      const site = (pays, title, text) => `<button type="button" class="hbk-pack${w.web_pays === pays ? ' is-on' : ''}" role="radio" aria-checked="${w.web_pays === pays}" data-web-pays="${pays ? 1 : ''}">
        <i class="fa ${w.web_pays === pays ? 'fa-circle-check' : 'fa-circle'}"></i><b>${title}</b><small>${text}</small></button>`;
      const website = !web ? '' : `<div class="hbk-head">Paid on ${escHtml(b.source.name)}: ${escHtml(formatMoney(b.website_total))}</div>
        <div class="hbk-packs" role="radiogroup" aria-label="What happens to the money on the website">${site(false, 'Guest gets it back', 'The website returns it')}${site(true, 'Website pays the hotel', 'Counted as income today')}</div>
        ${w.web_pays ? `<label class="mac-field hin-field"><span>Amount for the hotel, before commission <span class="mac-required">*</span></span><input type="number" class="po-field-input" id="hbk-web-kept" min="0" step="0.01" value="${escAttr(w.web_kept)}" data-wheel-blur></label>
          <p class="htl-hint">For a no-show or a booking without refund. When the money arrives, mark it as received in Agents & Companies, under Websites.</p>` : `<p class="htl-hint">Close the booking on ${escHtml(b.source.name)} too.</p>`}`;
      const top = `<div class="hbk-sum-top"><span class="htl-card-ico"><i class="fa fa-money-bill-wave"></i></span>
          <div class="hbk-sum-name">${escHtml(b.guest.name)} has paid</div><div class="hbk-sum-price">${escHtml(formatMoney(b.paid_total + b.website_total))}</div></div>`;
      if (b.paid_total <= 0) return top + website;
      return `${top}${web ? `${website}<div class="hbk-head">Paid at the hotel: ${escHtml(formatMoney(b.paid_total))}</div>` : ''}
        <div class="hbk-packs" role="radiogroup" aria-label="What to do with the payment">${card('give_back', 'Give it back', 'Not counted as income')}${card('keep', 'Keep it', 'Counted as income today')}</div>
        ${w.advance === 'give_back' ? `<div class="mac-field"><label for="hbk-back-method">Given back by</label><select class="po-field-input" id="hbk-back-method">${Object.entries(METHODS).map(([k, v]) => `<option value="${k}">${v}</option>`).join('')}</select></div>${Currency.html({ refund: b.paid_total, held: b.foreign_paid })}` : ''}
        <p class="htl-hint">To give back only a part, open the bill first and give that part back. Then cancel and keep the rest.</p>`;
    },
  };

  // ── Taxis and tours (the steps to fill one in are in hotel-tours.js) ─────
  const canAddTour = b => hasMemberPerm('hotel_tours') && (['confirmed', 'checked_in'].includes(b.status) || b.bill_reopened);
  const tourInfo = (t, name, small) => `<span class="htl-info"><span>${escHtml(name)}</span><small>${escHtml([window.HotelTours.whenOf(t), ...small].filter(Boolean).join(' · '))}</small></span><b>${escHtml(formatMoney(t.price))}</b>`;

  /** Added to a booking that is not saved yet. */
  const newToursHtml = () => !w.tours?.length ? '' : `<div class="hbk-head">Taxis and tours</div><div class="hbk-group">${w.tours.map(({ service, body }, i) => `<div class="hbk-sum-row hbl-charge">
      <button type="button" class="hbl-meal hbk-tour" data-tour-edit="${i}" title="Change">${tourInfo(body, service.name, [body.pickup, body.pay_by === 'direct' && 'Paid to the provider'])}</button>
      <button type="button" class="htl-btn is-icon is-danger" data-tour-remove="${i}" title="Remove" aria-label="Remove ${escAttr(service.name)}"><i class="fa fa-trash"></i></button></div>`).join('')}</div>`;

  /** Of a saved booking; loaded after the window is open. */
  const bookedToursHtml = () => !w.booked?.length ? '' : `<div class="hbk-head">Taxis and tours</div><div class="hbk-group">${w.booked.map(t => `<button type="button" class="hbk-sum-row hbl-charge hbl-meal" data-booked-tour="${t.id}">
      ${tourInfo(t, t.name, [t.pickup, t.pay_by === 'direct' && 'Paid to the provider', window.HotelTours.stage(t)[1]])}<i class="fa fa-chevron-right"></i></button>`).join('')}</div>`;

  async function loadTours() {
    const mine = w;
    if (!hasMemberPerm('hotel_tours')) return;
    const res = await API.hotelToursOf(w.booking.id).catch(() => ({ status: 0 }));
    if (res.status !== 200 || w !== mine) return;
    w.booked = res.body.data;
    if (w.step === 'view' && $('#hbk-tours') && (w.booked.length || $('#hbk-tours').innerHTML)) macGlideSize(win, () => { $('#hbk-tours').innerHTML = bookedToursHtml(); });
  }

  /** The guest as the tour desk shows one: TourApiController::guest(). */
  const tourGuest = b => ({ id: b.id, reference: b.reference, name: b.guest.name, phone: b.guest.phone, rooms: (b.stays || []).map(s => s.room_name).join(', '),
    guests: sum(b.lines, 'guests'), status: b.status, check_in: b.check_in, check_out: b.check_out });

  /** Choose a taxi or tour in this window. index: change one that was added already. */
  async function pickTour(btn, index = null) {
    const b = w.booking, from = w.step;
    const problem = await (btn.dataset.hbkAct ? working(btn, 'Loading...', window.HotelTours.ready) : spinning(btn, window.HotelTours.ready));
    if (problem) return showError(problem);
    w.step = 'tour';
    window.HotelTours.pickIn({
      guest: b ? tourGuest(b) : { name: w.guest.name, guests: sum(chosen(), 'guests'), check_in: w.check_in, rooms: '' },
      item: index === null ? null : w.tours[index],
      saveText: b ? 'Book' : index === null ? 'Add to booking' : 'Save',
      onLeave: () => draw(from, 'htl-slide-back'),
      onSave: b ? bookTour : async (item, body) => {
        w.tours.splice(index ?? w.tours.length, 1, { ...item, body, stay: [w.check_in, w.check_out] });
        draw('confirm', 'htl-slide-back');
        return '';
      },
    });
  }

  /** On a saved booking it is booked right away. */
  async function bookTour(item, body, btn) {
    const res = await working(btn, 'Saving...', () => API.hotelTourCreate({ ...body, booking_id: w.booking.id }));
    if (res.status !== 201) return errorOf(res, 'Could not book this. Try again.');
    await working(btn, 'Saving...', async () => { w.booking = await fresh(w.booking); });
    draw('view', 'htl-slide-back');
    toast(`${item.service.name} is booked`, 'success');
    loadTours();
    window.HotelTab.refresh();
    return '';
  }

  /** The booking as it is now on the server, or as it was when that fails. */
  async function fresh(b) {
    const res = await API.hotelBooking(b.id, today()).catch(() => ({ status: 0 }));
    return res.status === 200 ? res.body.data : b;
  }

  /** One that is booked takes the place of this window, and comes back to it with the changes. */
  function openTour(id) {
    const b = w.booking;
    window.HotelTours.openTour(w.booked.find(t => t.id === id), async () => {
      const now = await fresh(b);
      window.HotelTab.refresh();
      setTimeout(() => view(now), 200);
    });
    close();
  }

  function removeTour(index) {
    w.tours.splice(index, 1);
    if (priceWithBill().guest_total <= 0) noAdvance();
    macGlideSize(win, () => draw('confirm'));
  }

  /** Other dates for the stay: a pickup on the arrival day or the departure day moves with it. */
  function moveTours() {
    (w.tours || []).forEach(t => {
      const day = t.body.service_date === t.stay[0] ? w.check_in : t.body.service_date === t.stay[1] ? w.check_out : t.body.service_date;
      t.body.service_date = t.draft.service_date = day;
      t.stay = [w.check_in, w.check_out];
    });
  }

  const advanceCurrency = () => {
    const box = Currency.html({ field: '#hbk-adv', due: priceWithBill().guest_total, rates: w.offer?.currencies }, w.advance_currency || '', w.advance_typed);
    return box && `<div class="rst-pow-full">${box}</div>`;
  };
  /** No field for it: the company or the website pays everything. */
  const noAdvance = () => Object.assign(w, { advance_amount: 0, advance_typed: 0, advance_currency: null, advance_text: '', advance_given: null, advance_change: null, advance_problem: '' });

  const line = (label, value, strong) => value ? `<div class="hbk-sum-row${strong ? ' is-strong' : ''}"><span>${escHtml(label)}</span><b>${escHtml(value)}</b></div>` : '';

  /** A room row. The normal price is shown too when a company or special price changed it. */
  const roomLine = (l, after = '', money = formatMoney) => {
    const changed = l.normal_total != null && Math.abs(l.normal_total - l.total) >= 0.01;
    return `<div class="hbk-sum-row"><span>${escHtml(`${l.rooms} x ${l.type_name}${after}`)}${l.how ? `<small class="hbk-with-extra">${escHtml(l.how)}</small>` : ''}${changed ? `<small class="hbk-changed">Normal price ${escHtml(money(l.normal_total))}</small>` : ''}${l.extra_per_night > 0 ? `<small class="hbk-with-extra">With ${escHtml(money(l.extra_per_night))} per night for extra guests</small>` : ''}</span><b>${escHtml(money(l.total))}</b></div>`;
  };

  /** A row with the calculation in small text under its name. */
  const sumLine = (label, how, value) => `<div class="hbk-sum-row"><span>${escHtml(label)}${how ? `<small class="hbk-with-extra">${escHtml(how)}</small>` : ''}</span><b>${escHtml(value)}</b></div>`;

  /**
   * The rooms, extra guests and package, each with how it is calculated, for the windows and the printed
   * bill. The emailed bill does the same: HotelBooking::stayItems(). The price of a website, and a stay
   * that was changed after check-in, do not split up by night, so those have their total only.
   *
   * @returns {{ name: string, how: string, qty: number, total: number, line?: object }[]} line: of a room, to show its normal price
   */
  function stayItems(b, money = formatMoney) {
    const n = nightsBetween(b.check_in, b.check_out), nightText = plural(n, 'night');
    const items = b.lines.flatMap(l => {
      const room = { name: `${l.type_name}, ${nightText}`, qty: l.rooms };
      if (b.source || l.is_changed) {
        const line = b.source ? { ...l, extra_per_night: 0 } : l;
        return [{ ...room, how: line.extra_per_night > 0 ? `With ${money(line.extra_per_night)} per night for extra guests` : '', total: l.total, line }];
      }
      const extra = l.extra_per_night > 0 ? l.extra_per_night * n : 0;
      const total = Math.round((l.total - extra) * 100) / 100;
      const how = `${plural(l.rooms, 'room')} x ${nightText} x ${money(total / (l.rooms * n))}${n > 1 ? ' on average' : ''}`;
      const line = { ...l, total, normal_total: l.normal_total == null ? null : l.normal_total - extra, extra_per_night: 0, how };
      return [{ ...room, how, total, line }, ...(extra ? [{ name: 'Extra guests', qty: l.extra_guests || 1, total: extra,
        title: l.extra_guests ? plural(l.extra_guests, 'extra guest') : 'Extra guests',
        how: l.extra_guests ? `${l.extra_guests} x ${nightText} x ${money(l.extra_per_night / l.extra_guests)}` : `${nightText} x ${money(l.extra_per_night)}` }] : [])];
    });
    if (!b.package_name) return items;
    const count = b.source || !b.package_per ? 0 : sum(b.lines, b.package_per === 'person' ? 'guests' : 'rooms');
    return [...items, { name: b.package_name, qty: 1, total: b.package_total,
      how: count && b.package_total ? `${plural(count, b.package_per === 'person' ? 'guest' : 'room')} x ${nightText} x ${money(b.package_total / (count * n))}` : '' }];
  }

  const stayRows = (b, money = formatMoney) => stayItems(b, money)
    .map(i => i.line ? roomLine(i.line, i.line.how ? '' : i.name.slice(i.line.type_name.length), money) : sumLine(i.title || i.name, i.how, money(i.total))).join('');

  /** Service charge and taxes, with the amount they are taken from. A website price has them inside, so there they have no calculation. */
  function addOnItems(b, money = formatMoney) {
    const base = Math.round((b.total + (b.charges_total || 0) - (b.discount?.amount || 0)) * 100) / 100;
    const service = b.rates?.service_percent > 0 ? b.add_ons[0]?.amount || 0 : 0;
    return b.add_ons.map((a, i) => {
      const percent = a.name.match(/\(([\d.]+)%\)$/)?.[1];
      return { name: a.name, amount: a.amount, how: !b.source && b.rates && percent ? `${percent}% of ${money(i === 0 && service ? base : base + service)}` : '' };
    });
  }
  const addOnRows = b => addOnItems(b).map(a => sumLine(a.name, a.how, formatMoney(a.amount))).join('');

  /** What the stay costs, row by row. */
  const costRows = b => `${stayRows(b)}
        ${b.charges_total ? line('Extra charges', formatMoney(b.charges_total)) : ''}
        ${b.discount ? line('Discount', `- ${formatMoney(b.discount.amount)}`) : ''}
        ${addOnRows(b)}
        ${b.restaurant_total ? line('Restaurant', formatMoney(b.restaurant_total)) : ''}
        ${b.tours_total ? line('Tours and taxis', formatMoney(b.tours_total)) : ''}`;

  /** The part of the bill that the guest does not pay at the hotel: what a company pays, or what a website was paid. */
  const payerRow = (b, company = b.company, money = formatMoney) => (b.company_total > 0 ? line(`${company?.name || 'The company'} pays`, `- ${money(b.company_total)}`) : '')
    + (b.website_total > 0 ? line(['cancelled', 'no_show'].includes(b.status) ? `${b.source.name} still pays` : `Paid to ${b.source.name}`, `- ${money(b.website_total)}`) : '');

  // ── Booked from ─────────────────────────────────────────────────────────
  const sourceText = b => !b.source ? 'Direct' : [b.source.name, b.source.ref, b.website_total > 0 ? `${formatMoney(b.website_total)} paid there` : 'Guest pays at the hotel'].filter(Boolean).join(' · ');
  /** It changes the price, so it needs more than the front desk permission. A company has its own prices. */
  const canEditSource = () => hasMemberPerm('hotel_bookings') && !w.booking.company && (['confirmed', 'checked_in'].includes(w.booking.status) || w.booking.bill_reopened);
  const sourceFields = () => !hasMemberPerm('hotel_bookings') ? ''
    : w.company_id ? `<p class="htl-hint rst-pow-full">Booked by ${escHtml(companyOf()?.name || w.booking?.company?.name || 'a company')}. To choose a website, go back and set the company to None.</p>`
    : Source.fieldsHtml(w.src, ownFull());
  const payBox = () => { const b = { ...priceWithBill(), check_in: w.check_in, check_out: w.check_out, rates: ratesOf() }; return `${costRows(b)}<div id="hbk-pay-rows">${guestPayRows()}</div>`; };

  /** Total, paid and left to pay on the guest step. Follows the advance while it is typed. */
  function guestPayRows() {
    const b = { ...priceWithBill(), paid_total: w.booking ? w.booking.paid_total : Math.max(0, w.advance_amount) };
    const left = balanceOf(b);
    return `${line('Total', formatMoney(b.bill_total), true)}${payerRow(b, companyOf())}
      ${!w.booking && b.guest_total <= 0 ? '' : line(w.booking ? 'Paid' : `Advance (${[METHODS[w.advance_method], w.advance_amount && w.advance_text].filter(Boolean).join(', ')})`, b.paid_total ? `- ${formatMoney(b.paid_total)}` : formatMoney(0))}
      ${line(left >= 0 ? 'To pay' : w.booking ? 'To give back' : 'More than the total', formatMoney(Math.abs(left)), true)}`;
  }

  const canEditGuest = () => ['confirmed', 'checked_in', 'checked_out'].includes(w.booking.status) && (hasMemberPerm('hotel_bookings') || hasMemberPerm('hotel_front_desk'));

  function summaryHtml(b, edit = false) {
    const g = b.guest;
    const [tone, words] = stage(b);
    const closed = ['cancelled', 'no_show'].includes(b.status);
    const details = [['Phone', g.phone], ['Email', g.email], ['ID or passport', g.id_number], ['Nationality', g.nationality], ['Date of birth', g.birth_date && niceDate(g.birth_date)],
      ['Address', g.address], ['Vehicle number', b.vehicle_number], ['Notes', b.notes]].map(([k, v]) => line(k, v)).join('');
    return `<div class="hbk-sum-top"><span class="htl-card-ico"><i class="fa fa-calendar-check"></i></span>
        <div class="hbk-sum-name">${escHtml(g.name)}</div><div class="hbk-sum-price">${escHtml(formatMoney(b.bill_total))}</div>
        ${b.reference ? `<span class="hbk-stage is-${tone}">${words}</span>` : ''}</div>
      <div class="hbk-cols"><div class="hbk-group">${line('Arrival', niceDate(b.check_in, DAY))}${line('Departure', niceDate(b.check_out, DAY))}
        ${line('Nights', String(nightsBetween(b.check_in, b.check_out)))}${line('Guests', String(sum(b.lines, 'guests')))}
        ${roomRow(b)}${line('Company', b.company?.name)}${line('Booked from', b.source?.name)}${line('Their booking number', b.source?.ref)}${line('Bill number', b.sale_number)}</div>
      <div class="hbk-group">${costRows(b)}${payerRow(b)}
        ${b.paid_total ? line(b.booking === null ? `Advance (${[METHODS[b.advance_method], b.advance_text].filter(Boolean).join(', ')})` : b.sale_number && closed ? 'Advance kept' : 'Paid', `- ${formatMoney(b.paid_total)}`) : ''}${b.advance_change > 0 ? line('Change to give', formatMoney(b.advance_change)) : ''}
        ${closed ? '' : line(balanceOf(b) < 0 ? 'To give back' : 'To pay', formatMoney(Math.abs(balanceOf(b))), true)}</div></div>
      ${details ? `${edit ? '<div class="hbk-head hbk-head-edit"><span>Guest details</span><button type="button" class="hbk-link" data-hbk-open="guest" aria-label="Edit guest details">Edit</button></div>' : ''}<div class="hbk-group hbk-details">${details}</div>` : ''}`;
  }

  const NO_GUEST = { customer_id: null, name: '', phone: null, email: null, id_number: null, nationality: null, birth_date: null, address: null };
  const SIZE = { dates: 'is-narrow', rooms: 'is-wide', guest: 'is-guest', details: 'is-wide', source: '', confirm: 'is-booking', view: 'is-booking', money: '' };

  /** refocus: the field to go back to when only this step is drawn again. */
  function draw(step, slide = '', message = '', refocus = '') {
    const change = () => {
      w.step = step;
      const zoomed = win.classList.contains('mac-zoomed'); // full screen stays on from step to step
      win.className = `mac-window rst-pow-window hbk-window ${SIZE[step]}${zoomed ? ' mac-zoomed' : ''}`;
      $('#hbk-title').textContent = step === 'view' ? w.booking.reference
        : { dates: w.booking ? 'Change Booking' : w.walkIn ? 'Walk-in Guest' : 'New Booking', rooms: 'Choose Rooms', guest: 'Guest', details: 'Guest Details', source: 'Booked From', confirm: 'Confirm Booking', money: w.closeAs === 'no_show' ? 'Did Not Come' : 'Cancel Booking' }[step];
      $('#hbk-title-room').innerHTML = titleRooms(w.booking);
      const box = $('#hbk-form');
      box.className = '';
      box.innerHTML = HTML[step]();
      window.SearchSelect?.enhance($('#hbk-company'), { search: true, searchText: 'Search companies...', emptyText: 'No companies found' });
      window.SearchSelect?.enhance($('#hbk-src'), { search: true, searchText: 'Search websites...', emptyText: 'No websites found' });
      window.HotelTab.pickers(box);
      Currency.ready(win); // Back with an advance in USD or EUR
      void box.offsetWidth; // restart the slide
      box.className = slide;
      drawFooter();
      showError(message);
    };
    if (slide) macGlideSize(win, change); else change();
    if (slide) win.querySelector('.mac-scroll').scrollTop = 0;
    const focus = refocus || { dates: w.walkIn ? '#hbk-out' : '#hbk-in', guest: w.guest.customer_id ? '#hbk-phone' : '#hbk-name', details: '#hbk-name', source: '#hbk-src-ss' }[step];
    if (focus) setTimeout(() => $(focus)?.focus({ preventScroll: true }), 60);
  }

  function drawFooter() {
    const btn = (act, text, cls = 'po-btn-ghost') => `<button type="button" class="${cls}" data-hbk-act="${act}">${text}</button>`;
    const i = STEPS.indexOf(w.step);
    let info = '', buttons;
    if (w.step === 'view') {
      const b = w.booking;
      const book = hasMemberPerm('hotel_bookings'), desk = hasMemberPerm('hotel_front_desk');
      const due = b.check_in <= today() && b.check_out > today() && desk; // can be checked in now
      buttons = btn('bill', 'Bill') + ({
        confirmed: () => (book ? btn('cancel', 'Cancel booking', 'po-btn-ghost hbk-danger') + (b.check_in <= today() ? btn('no_show', 'Did not come') : '')
          + btn('edit', 'Change', due ? 'po-btn-ghost' : 'po-btn-primary') : '') + (due ? btn('check_in', 'Check in', 'po-btn-primary') : ''),
        checked_in: () => desk ? (b.stays.every(s => s.arrived_on === today()) ? btn('undo', 'Undo check-in') : '') + btn('check_out', 'Check out', 'po-btn-primary') : btn('close', 'Close'),
        checked_out: () => btn('close', 'Close'),
      }[b.status]?.() ?? btn('close', 'Close') + (book ? btn('restore', 'Restore booking', 'po-btn-primary') : ''));
    } else if (w.step === 'details' || w.step === 'source') {
      buttons = btn('view', 'Back') + btn('next', 'Save', 'po-btn-primary');
    } else if (w.step === 'money') {
      buttons = btn('view', 'Back') + btn('close_booking', w.closeAs === 'no_show' ? 'Close booking' : 'Cancel booking', 'po-btn-primary');
    } else {
      if (w.step === 'dates') info = plural(nights(), 'night');
      if (w.step === 'rooms' && chosen().length) info = `Total ${formatMoney(priceWithBill().bill_total)}`;
      buttons = (i ? btn('back', 'Back') : btn('close', 'Cancel'))
        + (w.step === 'confirm' && !w.booking && hasMemberPerm('hotel_tours') && w.tours.length < 20 ? btn('tour', 'Add taxi or tour') : '')
        + btn('next', w.step === 'confirm' ? (w.booking ? 'Save changes' : w.walkIn ? 'Book and choose room' : 'Book') : 'Continue', 'po-btn-primary');
    }
    $('#hbk-footer').innerHTML = `<span class="hbk-info" aria-live="polite">${escHtml(info)}</span>${buttons}`;
  }

  function showError(msg) {
    const el = $('#hbk-err');
    el.textContent = msg || '';
    el.style.display = msg ? '' : 'none';
    if (msg) el.scrollIntoView({ block: 'nearest' });
  }

  /** Keep what is typed on this step, so Back and Continue lose nothing. */
  function capture() {
    if (w.step === 'guest' || w.step === 'source') Source.capture(w.src, ownFull());
    if (w.step !== 'guest' && w.step !== 'details') return;
    const val = id => $(id).value.trim();
    Object.assign(w.guest, { name: val('#hbk-name'), phone: val('#hbk-phone') || null, id_number: val('#hbk-idno') || null, email: val('#hbk-email') || null,
      nationality: val('#hbk-nation') || null, birth_date: val('#hbk-birth') || null, address: val('#hbk-address') || null });
    w.vehicle_number = val('#hbk-vehicle') || null;
    if (!w.booking && $('#hbk-adv')) {
      const paid = Currency.read($('#hbk-form'), '#hbk-adv', priceWithBill().guest_total);
      Object.assign(w, { advance_amount: paid.value, advance_typed: paid.amount, advance_currency: paid.currency, advance_rate: paid.rate, advance_text: paid.text,
        advance_given: paid.given, advance_change: paid.change, advance_problem: paid.givenProblem, advance_hint: Currency.noteHint(paid) });
      w.advance_method = val('#hbk-method');
    }
    w.notes = val('#hbk-notes') || null;
  }

  /** Free rooms and prices for the chosen dates. Returns an error message, or ''. */
  async function loadOffer() {
    const mine = w;
    const res = await API.hotelAvailability({ check_in: w.check_in, check_out: w.check_out, today: today(), company_id: w.company_id ?? '', ...(w.booking ? { except: w.booking.id } : {}) });
    if (res.status !== 200) return errorOf(res, 'Could not load the free rooms. Try again.');
    mine.offer = res.body.data;
    mine.company_id = mine.offer.company_id ?? null; // null when it was removed meanwhile
    if (mine.want) { // the room type clicked in the calendar
      mine.rooms[mine.want] = { rooms: 1, guests: Math.min(2, typeById(mine.want)?.max_guests || 1) };
      mine.want = null;
    }
    // Other dates can have fewer free rooms, and a type may be gone
    mine.rooms = Object.fromEntries(mine.offer.types.map(t => {
      const l = mine.rooms[t.id] || { rooms: 0, guests: 0 };
      const rooms = Math.min(l.rooms, maxRooms(t));
      return [t.id, { charge: l.charge, rooms, guests: rooms ? clamp(l.guests, rooms, rooms * t.max_guests) : 0 }];
    }));
    if (!stayUnchanged() && !mine.offer.packages.some(p => p.id === mine.package_id)) mine.package_id = null;
    return '';
  }

  /** Another company has other prices. */
  async function changeCompany(select) {
    const before = w.company_id, src = w.src;
    w.company_id = Number(select.value) || null;
    if (w.company_id) w.src = Source.blank(); // a website or a company, not both
    showError('');
    busy = true;
    select.disabled = true;
    $('#hbk-footer .po-btn-primary').disabled = true; // the prices on screen are the old ones
    let problem;
    try { problem = await loadOffer(); } catch { problem = 'Could not load the prices. Try again.'; } finally { busy = false; }
    if (problem) Object.assign(w, { company_id: before, src: src });
    draw('rooms', '', problem);
    $('#hbk-company-ss')?.focus({ preventScroll: true });
  }

  /** Run a request with a spinner in the clicked button and the window locked. */
  async function working(btn, text, task) {
    busy = true;
    const done = _rstPoBtnBusy(btn, text);
    try { return await task(); } finally { busy = false; done(); }
  }

  /** The same for a row of the window, with the spinner in its icon. */
  async function spinning(row, task) {
    const icon = row.querySelector('i'), was = icon?.className;
    busy = true;
    if (icon) icon.className = 'fa fa-spinner fa-spin';
    try { return await task(); } finally { busy = false; if (icon) icon.className = was; }
  }

  async function next(btn) {
    capture();
    showError('');
    if (w.step === 'dates') {
      const n = w.check_in && w.check_out ? nights() : 0;
      if (!(n > 0)) return showError('The departure must be after the arrival.');
      if (n > 365) return showError('A stay can be 365 nights at most.');
      if (w.check_in < today() && w.check_in !== w.booking?.check_in) return showError('The arrival date has passed. Choose today or a later date.');
      const problem = await working(btn, 'Checking...', loadOffer);
      if (problem) return showError(problem);
      moveTours();
      return draw('rooms', 'htl-slide-next');
    }
    if (w.step === 'rooms') {
      if (!chosen().length) return showError('Choose at least one room.');
      if (priceWithBill().guest_total <= 0) noAdvance();
      return draw('guest', 'htl-slide-next');
    }
    if (w.step === 'source') {
      const wrong = Source.problem(w.src, ownFull());
      return wrong ? showError(wrong) : saveSource(btn);
    }
    if (w.step === 'guest' || w.step === 'details') {
      if (!w.guest.name) return showError('Enter the guest name.');
      if (!$('#hbk-email').checkValidity()) return showError('Check the email address.');
      if (!$('#hbk-birth').checkValidity()) return showError('Check the date of birth.');
      if (w.step === 'details') return saveGuest(btn);
      const wrong = Source.problem(w.src, ownFull());
      if (wrong) return showError(wrong);
      if (w.advance_problem) return showError(w.advance_problem);
      if (w.advance_amount < 0) return showError('The advance cannot be below zero.');
      if (w.advance_amount > priceWithBill().guest_total) return showError(w.advance_amount > priceWithBill().bill_total ? `The advance cannot be more than the total.${w.advance_hint || ''}`
        : priceWithBill().website_total > 0 ? 'The advance cannot be more than what the guest still has to pay. The rest is paid on the website.' : 'The advance cannot be more than what the guest pays. The company pays the rest.');
      return draw('confirm', 'htl-slide-next');
    }
    return save(btn);
  }

  /** Back always leaves the booking as it was saved. */
  function resetGuest() {
    const b = w.booking;
    Object.assign(w, { guest: { ...b.guest }, notes: b.notes, vehicle_number: b.vehicle_number ?? null, src: Source.of(b) });
  }

  async function saveSource(btn) {
    const res = await working(btn, 'Saving...', () => API.hotelSetSource(w.booking.id, { source: Source.body(w.src, ownFull()), today: today() }));
    if (res.status !== 200) return showError(errorOf(res, 'Could not save. Try again.'));
    w.booking = res.body.data.booking;
    resetGuest();
    draw('view', 'htl-slide-back');
    toast('Saved', 'success');
    window.HotelTab.refresh();
  }

  async function saveGuest(btn) {
    const res = await working(btn, 'Saving...', () => API.hotelUpdateGuest(w.booking.id,
      { today: today(), guest: w.guest, notes: w.notes, vehicle_number: w.vehicle_number }));
    if (res.status !== 200) return showError(errorOf(res, 'Could not save the guest details. Try again.'));
    w.booking = res.body.data;
    resetGuest();
    draw('view', 'htl-slide-back');
    toast('Guest details are saved', 'success');
    window.HotelTab.refresh();
  }

  async function save(btn) {
    const body = {
      today: today(), check_in: w.check_in, check_out: w.check_out, lines: stayUnchanged() ? chosen().map(({ charge_extra, ...l }) => l) : chosen(), package_id: w.package_id, company_id: w.company_id, bill_to: w.company_id ? w.bill_to : 'guest', source: Source.body(w.src, ownFull()), total: price().total,
      ...(w.booking ? {} : { bill_total: priceWithBill().bill_total, tours: w.tours.map(t => t.body) }),
      guest: w.guest, advance_amount: w.advance_typed || 0, advance_method: w.advance_amount ? w.advance_method : null,
      ...(w.advance_amount && w.advance_currency ? { advance_currency: w.advance_currency, rate: w.advance_rate, given: w.advance_given, change: w.advance_change } : {}), notes: w.notes, vehicle_number: w.vehicle_number,
    };
    const res = await working(btn, 'Saving...', async () => {
      const r = await (w.booking ? API.hotelUpdateBooking(w.booking.id, body) : API.hotelCreateBooking(body));
      // Someone took a room or changed a price: show the rooms again as they are now
      if (r.status === 422 && (r.body?.errors?.lines || r.body?.errors?.total || r.body?.errors?.company_id || r.body?.errors?.rate)) await loadOffer();
      return r;
    });
    if (res.status === 200 || res.status === 201) {
      const b = res.body.data;
      close();
      toast(w.booking ? `${b.reference} is saved` : `${b.reference} is booked for ${b.guest.name}`, 'success');
      window.HotelTab.refresh();
      if (w.walkIn) window.HotelFrontDesk.checkIn(b); // the booking is safe already if this is closed
      else if (w.thenTour && !w.tours.length) window.HotelTours.bookFor(tourGuest(b), () => setTimeout(() => window.HotelMessages.offer(b), 200));
      else if (!w.booking) window.HotelMessages.offer(b);
      return;
    }
    const message = errorOf(res, 'Could not save the booking. Try again.');
    const field = Object.keys(res.body?.errors || {})[0] || '';
    const step = /^(lines|total|package|company)/.test(field) ? 'rooms' : /^check_/.test(field) ? 'dates' : /^(guest|advance|rate|given|notes|source)/.test(field) ? 'guest' : '';
    if (step) draw(step, 'htl-slide-back', message); else showError(message);
  }

  /** The booking is closed with the money as chosen in HTML.money. */
  function closeBooking(btn) {
    const b = w.booking;
    keepWebAmount();
    const kept = w.web_pays && b.website_total > 0 ? Number(w.web_kept) : 0;
    if (w.web_pays && b.website_total > 0 && !(kept > 0)) return showError('Enter the amount that the website pays.');
    if (kept > b.website_total) return showError('The website cannot pay more than the guest paid there.');
    const advance = b.paid_total > 0 ? { advance: w.advance, advance_method: $('#hbk-back-method')?.value ?? null, advance_currency: w.advance === 'give_back' ? Currency.read($('#hbk-form')).currency : null, paid_total: b.paid_total } : {};
    setStatus(w.closeAs, btn, { ...advance, website_kept: kept });
  }
  const keepWebAmount = () => { if ($('#hbk-web-kept')) w.web_kept = $('#hbk-web-kept').value; };

  async function setStatus(status, btn, money = null) {
    const b = w.booking;
    if (status !== 'confirmed' && (b.paid_total > 0 || b.website_total > 0) && !b.sale_number && !money) {
      // A website mostly pays for a guest who did not come, and returns the money of a cancelled booking
      Object.assign(w, { closeAs: status, advance: 'give_back', web_pays: status === 'no_show', web_kept: b.website_total });
      return draw('money', 'htl-slide-next');
    }
    const ask = {
      cancelled: [`Cancel the booking for ${b.guest.name}?`, 'The rooms are free for other guests. You can still find the booking under Cancelled.', 'Cancel booking'],
      no_show:   [`${b.guest.name} did not come?`, 'The booking is closed and the rooms are free for other guests.', 'Did not come'],
    }[status];
    if (ask && !money && !await _rstAsk(...ask)) return;
    const res = await working(btn, 'Saving...', () => API.hotelBookingStatus(b.id, { status, today: today(), ...money }));
    if (res.status !== 200) return showError(errorOf(res, 'Could not change the booking. Try again.'));
    close();
    toast({ cancelled: `${b.reference} is cancelled`, no_show: `${b.reference} is closed`, confirmed: `${b.reference} is restored` }[status], 'success');
    window.HotelTab.refresh();
  }

  /** The bill takes the place of this window, and comes back to it with the changes. */
  async function openBill(btn) {
    if (await window.HotelBill.open(w.booking, { btn, onClose: b => setTimeout(() => view(b), 200) })) close();
  }

  /** What was sent last, under Messages. The window does not wait for it. */
  async function loadMessages() {
    const mine = w;
    const res = await API.hotelMessages(w.booking.id).catch(() => ({ status: 0 }));
    if (res.status !== 200 || w !== mine) return;
    w.messages = res.body.data;
    if ($('#hbk-messages-note')) $('#hbk-messages-note').textContent = window.HotelMessages.lastText(w.messages.history);
  }

  /** Messages take the place of this window, and come back to it. */
  async function openMessages(btn) {
    if (await window.HotelMessages.open(w.booking, { btn, onClose: b => setTimeout(() => view(b), 200) })) close();
  }

  async function printCard(btn) {
    const icon = btn.querySelector('i'), was = icon.className;
    busy = true;
    icon.className = 'fa fa-spinner fa-spin';
    try {
      await window.HotelPrint.card(w.booking);
    } catch (err) {
      showError(`Could not print the card. ${err?.message || 'Try again.'}`);
    } finally { busy = false; icon.className = was; }
  }

  async function undoCheckIn(btn) {
    const b = w.booking;
    if (!await _rstAsk(`Undo the check-in of ${b.guest.name}?`, 'The guest is back in the arrivals and the room is vacant.', 'Undo check-in', false)) return;
    const res = await working(btn, 'Saving...', () => API.hotelUndoCheckIn(b.id, { today: today() }));
    if (res.status !== 200) return showError(errorOf(res, 'Could not undo the check-in. Try again.'));
    close();
    toast(`${b.reference} is back in the arrivals`, 'success');
    window.HotelTab.refresh();
  }

  // ── Opening and closing ─────────────────────────────────────────────────
  const isOpen = () => { const m = $('#hbk-modal'); return m.style.display !== 'none' && !m.classList.contains('mac-out'); };

  /** A new booking. The calendar passes the clicked date and room type; walkIn goes on to check-in, thenTour to a taxi or tour. */
  function create({ check_in = today(), type = null, walkIn = false, thenTour = false } = {}) {
    if (busy || isOpen()) return;
    w = { booking: null, walkIn, thenTour, tours: [], check_in, check_out: addDays(check_in, 1), rooms: {}, want: type, package_id: null, company_id: null, bill_to: 'guest', src: Source.blank(), offer: null,
      guest: { ...NO_GUEST }, advance_amount: 0, advance_method: 'cash', notes: null, vehicle_number: null };
    draw('dates');
    _rstPoWinShow($('#hbk-modal'));
  }

  function view(booking) {
    if (!booking || busy || isOpen()) return;
    w = { booking, check_in: booking.check_in, check_out: booking.check_out, package_id: booking.package_id ?? null, company_id: booking.company?.id ?? null, bill_to: booking.bill_to || 'guest', src: Source.of(booking), offer: null, want: null,
      rooms: Object.fromEntries(booking.lines.map(l => [l.room_type_id, { rooms: l.rooms, guests: l.guests }])),
      guest: { ...booking.guest }, advance_amount: 0, advance_method: 'cash', notes: booking.notes, vehicle_number: booking.vehicle_number ?? null };
    draw('view');
    _rstPoWinShow($('#hbk-modal'));
    loadMessages();
    loadTours();
  }

  function close() {
    if (busy) return;
    guestSeq++;
    _rstPoWinHide($('#hbk-modal'));
  }

  // ── Guest search ────────────────────────────────────────────────────────
  let guestTimer = null;
  let found = [];
  function searchGuests(q) {
    clearTimeout(guestTimer);
    const seq = ++guestSeq;
    const box = $('#hbk-found');
    if (q.length < 2) { box.style.display = 'none'; return; }
    guestTimer = setTimeout(async () => {
      const res = await API.hotelGuests(q);
      if (seq !== guestSeq || !box.isConnected) return;
      found = res.status === 200 ? res.body.data : [];
      box.style.display = found.length ? '' : 'none';
      box.innerHTML = found.map((g, i) => `<button type="button" data-guest="${i}"><b>${escHtml(g.name)}</b><small>${escHtml([g.phone, g.id_number].filter(Boolean).join(' · '))}</small></button>`).join('');
    }, 250);
  }

  // ── Wiring ──────────────────────────────────────────────────────────────
  let searchTimer = null;
  $('#hbk-search').addEventListener('input', e => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => { st.q = e.target.value.trim(); st.page = 1; load(); }, 250);
  });
  $('#hbk-source').innerHTML = `<option value="">All sources</option>${Object.entries(Source.LIST).map(([k, v]) => `<option value="${k}">${v}</option>`).join('')}`;
  window.SearchSelect?.enhance($('#hbk-source'), { search: true, searchText: 'Search websites...', emptyText: 'No websites found' });
  $('#hbk-source').addEventListener('change', e => { st.source = e.target.value; st.page = 1; load(); });
  $('#hbk-tabs').addEventListener('click', e => {
    const b = e.target.closest('[data-view]');
    if (b) { st.view = b.dataset.view; st.page = 1; load(); }
  });
  Pager.mount($('#hbk-pager'), page => { st.page = page; load(); }, $('#hbk-list'));
  $('#hbk-add').addEventListener('click', () => create());
  const openRow = e => {
    if (e.target.closest('[data-hbk-retry]')) { load(); return; }
    const id = Number(e.target.closest('[data-id]')?.dataset.id);
    if (id) view(st.rows.find(b => b.id === id));
  };
  $('#hbk-list').addEventListener('click', openRow);
  $('#hbk-list').addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.matches('[data-id]')) { e.preventDefault(); openRow(e); } });

  $('#hbk-close').addEventListener('click', close);
  // A half-filled booking is not lost by a click beside the window
  $('#hbk-modal').addEventListener('mousedown', e => { if (e.target.id === 'hbk-modal' && w.step === 'view') close(); });
  $('#hbk-footer').addEventListener('click', e => {
    const btn = e.target.closest('[data-hbk-act]');
    if (!btn || busy) return;
    const act = btn.dataset.hbkAct;
    if (act === 'close') close();
    else if (act === 'next') next(btn);
    else if (act === 'check_in' || act === 'check_out') { close(); window.HotelFrontDesk[act === 'check_in' ? 'checkIn' : 'checkOut'](w.booking); }
    else if (act === 'bill') openBill(btn);
    else if (act === 'tour') pickTour(btn);
    else if (act === 'view') { resetGuest(); draw('view', 'htl-slide-back'); }
    else if (act === 'close_booking') closeBooking(btn);
    else if (act === 'undo') undoCheckIn(btn);
    else if (act === 'edit') draw('dates', 'htl-slide-next');
    else if (act === 'back') { capture(); draw(STEPS[STEPS.indexOf(w.step) - 1], 'htl-slide-back'); }
    else setStatus({ cancel: 'cancelled', no_show: 'no_show', restore: 'confirmed' }[act], btn);
  });

  const form = $('#hbk-form');
  form.addEventListener('keydown', e => {
    if (e.key !== 'Enter' || e.target.tagName !== 'INPUT' || busy || w.step === 'tour') return; // a taxi or tour: hotel-tours.js
    e.preventDefault();
    if (w.step === 'money') closeBooking($('#hbk-footer [data-hbk-act="close_booking"]'));
    else next($('#hbk-footer [data-hbk-act="next"]'));
  });
  form.addEventListener('change', e => {
    if (busy) return;
    if (e.target.id === 'hbk-company') { changeCompany(e.target); return; }
    if (e.target.id === 'hbk-billto') { w.bill_to = e.target.value; return; }
    if (e.target.id === 'hbk-src' || e.target.id === 'hbk-src-pay') { // other fields are shown
      capture();
      if (e.target.id === 'hbk-src' && !Source.isWeb(w.src)) w.src = Source.blank();
      if (!w.booking && priceWithBill().guest_total <= 0) noAdvance();
      macGlideSize(win, () => draw(w.step, '', '', `#${e.target.id}-ss`));
      return;
    }
    if (!e.target.value) return;
    if (e.target.id === 'hbk-in') {
      const n = Math.max(1, nights());
      w.check_in = e.target.value;
      w.check_out = addDays(w.check_in, n); // the length of the stay is kept
      $('#hbk-out').value = w.check_out;
      $('#hbk-out').min = addDays(w.check_in, 1);
    } else if (e.target.id === 'hbk-out') {
      w.check_out = e.target.value;
    } else return;
    drawFooter();
  });
  form.addEventListener('input', e => {
    if (e.target.id === 'hbk-name' && w.step === 'guest' && !w.guest.customer_id) searchGuests(e.target.value.trim());
    if (e.target.id === 'hbk-web-kept') showError('');
    if (['hbk-adv', 'hbk-method', 'hbk-src-price', 'hbk-src-paid', 'hbk-src-name'].includes(e.target.id)) {
      capture();
      showError('');
      $('#hbk-pay-box').innerHTML = payBox();
    }
  });
  form.addEventListener('click', e => {
    if (busy || w.step === 'tour') return;
    const t = sel => e.target.closest(sel);
    if (t('[data-hbk-open="guest"]')) { resetGuest(); draw('details', 'htl-slide-next'); }
    else if (t('[data-hbk-open="source"]')) { resetGuest(); draw('source', 'htl-slide-next'); }
    else if (t('[data-hbk-open="tour"]')) pickTour(t('[data-hbk-open]'));
    else if (t('[data-booked-tour]')) openTour(Number(t('[data-booked-tour]').dataset.bookedTour));
    else if (t('[data-tour-edit]')) pickTour(t('[data-tour-edit]'), Number(t('[data-tour-edit]').dataset.tourEdit));
    else if (t('[data-tour-remove]')) removeTour(Number(t('[data-tour-remove]').dataset.tourRemove));
    else if (t('[data-hbk-open]')) (t('[data-hbk-open]').dataset.hbkOpen === 'card' ? printCard : openMessages)(t('[data-hbk-open]'));
    else if (t('[data-nights]')) {
      w.check_out = addDays(w.check_in, Number(t('[data-nights]').dataset.nights));
      $('#hbk-out').value = w.check_out;
      drawFooter();
    } else if (t('[data-by]')) {
      const { stepId, what, by } = t('[data-by]').dataset;
      const type = typeById(Number(stepId));
      const l = w.rooms[type.id];
      if (what === 'rooms') {
        l.rooms = clamp(l.rooms + Number(by), 0, maxRooms(type));
        if (by > 0) l.guests += Math.min(2, type.max_guests);
      } else l.guests += Number(by);
      l.guests = l.rooms ? clamp(l.guests, l.rooms, l.rooms * type.max_guests) : 0;
      draw('rooms');
      const again = form.querySelector(`[data-step-id="${stepId}"][data-what="${what}"][data-by="${by}"]`);
      (again?.disabled ? again.parentElement.querySelector('button:not(:disabled)') : again)?.focus({ preventScroll: true });
    } else if (t('[data-extra-type]')) {
      const { extraType, extra } = t('[data-extra-type]').dataset;
      w.rooms[extraType].charge = !!extra;
      draw('rooms');
      form.querySelector(`[data-extra-type="${extraType}"][data-extra="${extra}"]`)?.focus({ preventScroll: true });
    } else if (t('[data-pack]')) {
      w.package_id = Number(t('[data-pack]').dataset.pack) || null;
      draw('rooms');
      form.querySelector('.hbk-pack.is-on')?.focus({ preventScroll: true });
    } else if (t('[data-advance]')) {
      keepWebAmount();
      w.advance = t('[data-advance]').dataset.advance;
      macGlideSize(win, () => draw('money'));
      form.querySelector('[data-advance].is-on')?.focus({ preventScroll: true });
    } else if (t('[data-web-pays]')) {
      keepWebAmount();
      w.web_pays = !!t('[data-web-pays]').dataset.webPays;
      macGlideSize(win, () => draw('money'));
      form.querySelector('[data-web-pays].is-on')?.focus({ preventScroll: true });
    } else if (t('[data-guest]')) {
      capture();
      w.guest = { ...found[Number(t('[data-guest]').dataset.guest)] };
      guestSeq++;
      draw('guest');
    } else if (t('[data-guest-clear]')) {
      capture();
      w.guest = { ...NO_GUEST };
      draw('guest');
    }
  });

  return { load, reset, create, view, stage, balanceOf, initials, METHODS, cardHtml, cardRow, roomsText, roomLabels, roomRow, stayRows, stayItems, addOnItems, BILL_TO, payerRow, priceStay, extraGuests, stepper, companyPart };
})();
