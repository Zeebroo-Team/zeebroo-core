/* ══════════════════════════════════════════════════════════════════════════
   Hotel guide - the text and the example pictures of the Hotel tab guide.
   The window itself (steps, Back / Next, opening) is js/restaurant-guide.js, which
   reads window.HotelGuide. Load before it. Styles: css/hotel-guide.css.

   The pictures are not images: they use the HTML classes of the real hotel pages, so they look the
   same and follow the theme and the currency. Nothing in them can be clicked.
   When the HTML or a text of a hotel page changes, change it here too.
   ══════════════════════════════════════════════════════════════════════════ */
window.HotelGuide = (() => {
  'use strict';

  // ── Parts of the pictures ─────────────────────────────────────────────────
  // The screens use the same HTML classes as the real hotel pages (hotel-*.js), so they get the
  // same look. They are only made smaller (.hgd-zoom) and locked with inert.
  const money = n => formatMoney(n);
  const day = (n, opts = { day: 'numeric', month: 'short' }) => HotelTab.niceDate(HotelTab.addDays(HotelTab.today(), n), opts);
  const num = n => `<span class="hgd-n">${n}</span>`;
  const row = (label, value, cls = '') => `<div class="hgd-row ${cls}"><span>${label}</span><b>${value}</b></div>`;
  const block = (title, sub, html) => `<div class="rgd-block"><div class="rgd-block-title">${title}</div>${sub ? `<p class="rgd-block-sub">${sub}</p>` : ''}${html}</div>`;
  /** A part of a real page. */
  const screen = html => `<div class="hgd-screen" inert><div class="hgd-zoom">${html}</div></div>`;
  /** A real window. */
  const macWin = (cls, icon, title, body, foot, ownBody = false) => `<div class="hgd-screen is-window" inert><div class="hgd-zoom"><div class="mac-window rst-pow-window hbk-window ${cls}">
      <div class="mac-titlebar"><div class="mac-title"><span class="mac-title-icon"><i class="fa ${icon}"></i></span><div class="mac-title-main">${title}</div></div><div class="mac-win-btns" style="margin-left:auto"><button type="button" class="mac-close-btn mac-zoom-btn"><i class="fa fa-expand"></i></button><button type="button" class="mac-close-btn"><i class="fa fa-xmark"></i></button></div></div>
      ${ownBody ? body : `<div class="mac-scroll">${body}</div>`}<div class="po-aim-footer mac-footer">${foot}</div></div></div></div>`;
  const ghost = text => `<button type="button" class="po-btn-ghost">${text}</button>`;
  const blue = text => `<button type="button" class="po-btn-primary">${text}</button>`;
  const btn = (icon, text = '', cls = '') => `<button type="button" class="htl-btn ${text ? cls : 'is-icon'}"><i class="fa ${icon}"></i>${text ? ` ${text}` : ''}</button>`;
  const pill = (tone, text) => `<span class="htl-pill is-${tone}">${text}</span>`;
  const two = (main, small = '') => `<b>${main}</b>${small ? `<small>${small}</small>` : ''}`;
  const create = (icon, text) => `<button type="button" class="finance-create-btn"><i class="fa ${icon}"></i> <span>${text}</span></button>`;
  const search = text => `<div class="finance-search-wrap"><i class="fa fa-magnifying-glass"></i><input type="text" placeholder="${text}"></div>`;
  /** Left open on purpose: a number can follow the last tab. Close it with </div>. */
  const tabs = list => `<div class="rst-status-tabs">${list.map(([text, n = ''], i) => `<button type="button" class="rst-status-tab${i ? '' : ' active'}">${text} <span class="rst-tab-cnt">${n}</span></button>`).join('')}`;
  const seg = list => `<div class="htl-seg">${list.map(([icon, text], i) => `<button type="button" class="htl-seg-btn${i ? '' : ' active'}">${icon ? `<i class="fa ${icon}"></i> ` : ''}${text}</button>`).join('')}</div>`;
  const table = (heads, rows, cls = 'hhk-table') => `<div class="hgd-pad"><div class="htl-rooms"><table class="htl-table ${cls}"><thead><tr>${heads.map(h => `<th${h[0] === '#' ? ' class="num"' : ''}>${h.replace('#', '')}</th>`).join('')}</tr></thead>${rows}</table></div></div>`;
  const stepper = n => `<span class="hbk-stepper"><button type="button"${n ? '' : ' disabled'}><i class="fa fa-minus"></i></button><b>${n}</b><button type="button"><i class="fa fa-plus"></i></button></span>`;
  /** What the numbers in a picture mean. */
  const parts = list => `<div class="rgd-parts">${list.map(([title, text], i) => `<div class="rgd-part"><span class="rgd-part-num">${i + 1}</span><div><b>${title}</b><span>${text}</span></div></div>`).join('')}</div>`;
  /** One small line: what comes after what. */
  const path = list => `<ol class="hgd-steps">${list.map(([icon, title, must]) => `<li${must ? ' class="is-must"' : ''}><i class="fa ${icon}"></i>${title}</li>`).join('')}</ol>`;
  const chips = list => `<div class="rgd-chips">${list.map(([icon, title, text]) => `<div class="rgd-chip"><i class="fa ${icon}"></i><div><b>${title}</b><span>${text}</span></div></div>`).join('')}</div>`;

  // ── Pictures ──────────────────────────────────────────────────────────────
  // Front desk card: deskCard() in hotel-front-desk.js
  const guestCard = (tone, status, from, rooms, acts, toPay, code = '') => {
    const week = { weekday: 'short', day: 'numeric', month: 'short' };
    const line = (label, value) => `<div class="htl-card-row"><span>${label}</span><b>${value}</b></div>`;
    return `<div class="htl-card hfd-card is-${tone}"><div class="htl-card-top"><span class="htl-card-ico">NP</span>
        <div class="htl-info"><div class="htl-card-name">Nimal Perera</div><div class="htl-card-sub">BK-0012 · 0771234567</div></div><span class="hbk-stage is-${tone}">${status}</span></div>
      <div class="hcl-tip-stay"><div><small>Arrives</small><b>${day(from, week)}</b></div><span>2 nights</span><div><small>Leaves</small><b>${day(from + 2, week)}</b></div></div>
      <div class="hfd-facts">${tone === 'ready' ? line('Room', `<em class="hbk-room-no"><i class="fa fa-bed"></i>${rooms}</em>`) : line('Rooms', rooms)}${line('Guests', '2')}<div class="htl-card-row is-due"><span>To pay</span><b>${money(toPay)}</b></div>${code}</div>
      <div class="htl-card-acts">${acts}</div></div>`;
  };

  const deskScreen = () => block('The parts of the screen', '', screen(`
      <div class="fin-subnav">${[['fa-gauge-high', 'Overview'], ['fa-bell-concierge', 'Front Desk'], ['fa-table-cells', 'Calendar'], ['fa-calendar-check', 'Reservations'], ['fa-broom', 'Housekeeping'], ['fa-hand-holding', 'Guest Requests'], ['fa-taxi', 'Tours &amp; Taxi'],
        ['fa-building', 'Agents &amp; Companies'], ['fa-bed', 'Rooms &amp; Rates'], ['fa-chart-column', 'Reports']].map(([icon, text], i) =>
        `<button type="button" class="fin-subnav-btn${i === 1 ? ' active has-rb-count' : ''}"><i class="fa ${icon}"></i> ${text}${i === 1 ? '<span class="rb-btn-count">1</span>' : ''}</button>`).join('')}${num(1)}</div>
      <div class="finance-toolbar htl-toolbar">${tabs([['Arrivals', 1], ['Departures today'], ['In house', 1]]).replace('rst-status-tabs', 'rst-status-tabs hfd-tabs')}</div>${num(2)}${search('Search guest, room, phone, booking number...')}${num(3)}<span class="hgd-push"></span>${create('fa-plus', 'Walk-in')}${num(4)}</div>
      <div class="hgd-pad hgd-desk hfd-page">${guestCard('next', 'Arrives today', 0, '1 x Deluxe', btn('fa-key', 'Check in', 'is-wide is-main'), 20000)}${num(5)}</div>`)
    + parts([
      ['Tabs', 'Each part of the hotel. A red number means work is waiting.'],
      ['Lists', 'Who arrives, who leaves today, who is here now.'],
      ['Search', 'By guest, room, phone or booking number.'],
      ['Walk-in', 'For a guest without a booking.'],
      ['Guest card', 'The stay, what is left to pay and the next button.'],
    ]));

  // drawing() in hotel-overview.js
  const guestDrawing = () => {
    const room = (id, name, floor, booking_id = null, condition = 'clean') => ({ id, name, floor, booking_id, condition, type_name: 'Deluxe' });
    const guest = (booking_id, name, room_id, guests) => ({ booking_id, name, guests, rooms: [{ room_id, guests }] });
    return block('Who is in the hotel', 'Overview, then click Guests in the hotel now. Lit rooms have guests.', screen(`<div class="hgd-pad">${window.HotelOverview.drawing(
      [room(1, '101', '1', 1), room(2, '102', '1'), room(3, '103', '1', null, 'dirty'), room(4, '201', '2', 2), room(5, '202', '2', null, 'out_of_order'), room(6, '203', '2', 3)],
      [guest(1, 'Nimal Perera', 1, 2), guest(2, 'Anna Schmidt', 4, 4), guest(3, 'Kamal Silva', 6, 1)], { chosen: new Set([1]) })}</div>`));
  };

  // writeHtml() in hotel-guest-mail.js
  const guestEmail = () => {
    const to = (name, room, email) => `<label class="htm-to"><span><b>${name}</b><small>Room ${room}</small></span><input type="email" class="po-field-input" placeholder="No email - add it here" value="${email}"></label>`;
    return block('One email to all guests', 'Choose the guests, or click Select all, then Send email. Each guest gets a separate email.', macWin('', 'fa-users', 'Email to 3 guests',
      `<div class="htm-cols"><section><div class="hbk-head">To ${num(1)}</div><div class="hbk-group">${to('Nimal Perera', '101', 'nimal@example.com')}${to('Anna Schmidt', '201', 'anna@example.com')}${to('Kamal Silva', '203', '')}</div></section>
        <section class="htm-text"><label class="mac-field">Subject<input type="text" class="po-field-input" value="Pool closed tomorrow"></label>
          <label class="mac-field"><span>Message ${num(2)}</span><textarea class="po-field-input" rows="5">Hello {name},\n\nThe pool is closed tomorrow from 8 AM to 11 AM.</textarea></label></section></div>`,
      `<span class="hbk-info">1 guest without email will be skipped</span>${ghost('Back')}${blue('Send to 2 guests')}${num(3)}`)
      + parts([
        ['Who gets it', 'Add a missing email here. An empty one is skipped.'],
        ['Message', '{name} and {room} are filled in for each guest.'],
        ['Send', 'You see who got it. Click Send again for the ones that failed.'],
      ]));
  };

  const dayPath = () => block('A guest, from start to end', '', path([
    ['fa-calendar-plus', 'Book'], ['fa-key', 'Check in'], ['fa-receipt', 'Add to the bill'], ['fa-right-from-bracket', 'Check out'], ['fa-broom', 'Clean']]));

  // HotelNotificationService.php decides when an alert comes and who sees it
  const bellAlerts = () => {
    const list = [
      ['fa-calendar-plus', 'New booking', 'Another person booked a room.', ['hotel_bookings']],
      ['fa-user-clock', 'Late guest', 'Did not arrive, or should have left the day before.', ['hotel_bookings', 'hotel_front_desk']],
      ['fa-taxi', 'Taxi or tour', 'A new one, 1 hour before it starts, no driver yet, or not marked as done.', ['hotel_tours']],
    ].filter(([, , , perm]) => can(perm));
    return list.length ? block('Alerts in the bell', 'A small message also pops up. Click it to open the booking.', chips(list)) : '';
  };

  const setupPath = () => block('Do it in this order', 'You only need the blue ones to start.', path([
    ['fa-layer-group', 'Room types', true], ['fa-bed', 'Rooms', true], ['fa-mug-saucer', 'Packages'], ['fa-calendar-days', 'Seasons'], ['fa-bell-concierge', 'Services & Items'], ['fa-percent', 'Bill']]));

  const priceExample = () => block('How the price is made', 'One night in December for 2 guests with breakfast.', `<div class="hgd-sum">
      ${row('Room type: Deluxe', `<s>${money(10000)}</s>`)}${row('Season: replaces the normal price', money(14000))}
      ${row(`Package: Bed & Breakfast, 2 x ${money(1500)}`, `+ ${money(3000)}`)}${row('Service charge (10%), when you set one', `+ ${money(1700)}`)}${row('The guest pays', money(18700), 'is-strong')}</div>`);

  const extraGuestExample = () => block('When one more guest sleeps in the room', 'Example: 2 guests are in the price of a Deluxe room. You set the price of one more in Room Types.', `<div class="hgd-sum">
      ${row('Deluxe, 1 night, 2 guests', money(10000))}${row('1 extra guest', `+ ${money(2000)}`)}${row('The guest pays', money(12000), 'is-strong')}</div>`);

  // roomRow() in hotel-rooms.js
  const roomsScreen = () => {
    const cond = (on, taken) => `<div class="htl-cond">${[['clean', 'Clean'], ['dirty', 'Dirty'], ['out_of_order', 'Out of order']].map(([k, t]) => `<button type="button" class="is-${k}" aria-pressed="${k === on}"${taken && k === 'out_of_order' ? ' disabled' : ''}><i></i>${t}</button>`).join('')}</div>`;
    const none = '<span class="htl-none">-</span>';
    const line = (no, type, status, guest, price, on) => `<tr><td class="htl-col-room"><div><span class="htl-room-no">${no}</span><span>${two(type, '2 guests')}</span></div></td><td class="htl-col-floor"><span>Floor ${no[0]}</span></td>
      <td>${status}</td><td class="htl-col-guest">${guest || none}</td><td class="num">${two(money(price))}</td><td>${cond(on, !!guest)}</td>
      <td class="htl-col-acts">${btn('fa-pen')}${btn('fa-trash')}</td></tr>`;
    return block('Your rooms in one list', 'Click Clean, Dirty or Out of order in the row to change a room.', screen(
      `${tabs([['All', 3], ['Vacant', 1], ['Occupied', 1], ['Clean', 1], ['Dirty', 1], ['Out of order', 1]])}</div>`
      + table(['Room', 'Floor', 'Status', 'Guest', '#Tonight', 'Room condition', ''], `<tbody>${line('101', 'Deluxe', pill('occupied', 'Occupied'), two('Nimal Perera', `Leaves ${day(1)}`), 10000, 'clean')}
        ${line('102', 'Deluxe', pill('vacant', 'Vacant'), '', 10000, 'dirty')}${line('201', 'Twin', pill('ooo', 'Out of order'), '', 8000, 'out_of_order')}</tbody>`, '')));
  };

  // HTML.rooms in hotel-bookings.js
  // The Beach template: guest-page.blade.php and the room card in hotel-guest-page.js
  const guestPagePhone = () => {
    const { size, svg } = window.MenuDesigner.drawQr('Example', { color: '#111111', shape: 'square' });
    const head = small => `<div class="hgd-ph-head"><small>Your hotel</small><b>Room 101</b>${small ? `<small>${small}</small>` : ''}</div>`;
    return block('The page on the phone of the guest', 'The guest scans the card in the room. No app and no sign-in.', `<div class="hgd-phones" inert>
        <div>${num(1)}<div class="hgd-ph is-card">${head('')}<svg viewBox="0 0 ${size} ${size}" aria-hidden="true">${svg}</svg><b>Scan with your phone camera</b><small>Your 4-digit code: ask reception</small></div></div>
        <div>${num(2)}<div class="hgd-ph">${head('')}<div class="hgd-ph-box"><b>Enter your 4-digit code</b><em>4 8 2 7</em><u>Continue</u></div><div class="hgd-ph-box">${row('Breakfast', '7 to 10 AM')}${row('Check-out', '11:00 AM')}</div></div></div>
        <div>${num(3)}<div class="hgd-ph">${head('')}<div class="hgd-ph-box">${row('Wi-Fi', 'SeaView')}${row('Password', '12345678')}</div><div class="hgd-ph-items">${[['fa-bell-concierge', 'Ask for something'], ['fa-utensils', 'Order food'], ['fa-taxi', 'Tour or taxi'], ['fa-receipt', 'My bill']].map(([i, t]) => `<div class="hgd-ph-item is-tile"><i class="fa ${i}"></i><b>${t}</b></div>`).join('')}</div></div></div></div>`
      + parts([
        ['Card in the room', 'Print it once. The QR code stays the same for every guest.'],
        ['The code', 'Every guest gets a new one at check-in, never the code of the last guest. It stops working at check-out.'],
        ['The page', 'Wi-Fi, and a button for requests, food, taxis, the bill and problems. They ring at your desk.'],
      ]));
  };

  // Some of TEMPLATES in GuestPageCatalog.php. bg, card, text, main colour, and the photo at the top as a colour
  const guestPageTemplates = () => block('Ready designs for the guest page', 'Click Guest Page, then Template. Some have a photo: change it to your own in Photo, and move or zoom it there. The card in the room gets the same design.', `<div class="hgd-tpls" inert>${[
    ['Grand', '#0f131b', '#171a21', '#f4ecdc', '#d4af6a', 'linear-gradient(#c9a77c, #0f131b)'], ['Ocean', '#e2f3f9', '#ffffff', '#0d3b4f', '#08789c', 'linear-gradient(#2f6fb5, #2fa9a5)'], ['Hills', '#eee8dc', '#fffefa', '#2c3a2b', '#3f6b35', 'linear-gradient(#aeb9bd, #4d8a3a)'],
    ['Mac', 'linear-gradient(160deg, #ffd3b0, #f3b4d6, #9fc9ff)', '#ffffff', '#1d1d1f', '#0068da'], ['Zeebroo', '#e8effc', '#ffffff', '#0f172a', '#2563eb', '#2563eb'], ['Simple', '#ffffff', '#f3f6f5', '#1f2937', '#0d7a5f'], ['Spa', '#f5f1e8', '#fffdf9', '#45443b', '#5d6f52'], ['Night', '#15181c', '#23272e', '#f3f4f6', '#5eb1ff'],
  ].map(([name, bg, p, t, a, top]) => `<div><span class="hgd-tpl" style="background:${bg};--p:${p};--t:${t};--a:${a}"><em style="background:${top || 'none'}"></em><s></s><u>${'<i></i>'.repeat(6)}</u></span>${name}</div>`).join('')}</div>`);

  const bookingWindow = () => {
    const step = (label, n, off) => `<label>${label} <span class="hbk-stepper"><button type="button"${off ? ' disabled' : ''}><i class="fa fa-minus"></i></button><b>${n}</b><button type="button"${off ? ' disabled' : ''}><i class="fa fa-plus"></i></button></span></label>`;
    const type = (name, info, price, steps, full) => `<div class="hbk-type${full ? ' is-full' : ''}"><div class="htl-info"><div class="hbk-type-name">${name}</div><small>${info} · up to 2 guests each</small></div>
      <div class="hbk-type-price">${money(price)}<small>2 nights, 1 room</small></div><div class="hbk-type-steps">${steps}</div></div>`;
    const pack = (on, name, text) => `<button type="button" class="hbk-pack${on ? ' is-on' : ''}"><i class="fa ${on ? 'fa-circle-check' : 'fa-circle'}"></i><b>${name}</b><small>${text}</small></button>`;
    return block('Make a booking in 4 short steps', 'New Booking opens one window. This is step 2.', path([['fa-calendar', 'Dates'], ['fa-bed', 'Choose rooms', true], ['fa-user', 'Guest'], ['fa-check', 'Confirm']])
      + macWin('is-wide', 'fa-calendar-check', 'Choose Rooms', `<div class="hbk-group">${type('Deluxe', '3 of 5 free', 20000, step('Rooms', 1) + step('Guests', 2))}${type('Twin', 'Full on these dates', 16000, step('Rooms', 0, true), true)}</div>
        <div class="hbk-head">Package</div><div class="hbk-packs">${pack(true, 'No package', 'Only the room')}${pack(false, 'Bed & Breakfast', `+ ${money(1500)} per person, per night`)}</div>`,
      `<span class="hbk-info">Total ${money(20000)}</span>${ghost('Back')}${blue('Continue')}`));
  };

  // The window in index.html (#hpc-modal), with typeHtml(), paintExtras() and cardLine() in hotel-price-check.js
  const priceCheck = () => {
    const field = (label, value) => `<label class="mac-field">${label}<input type="text" class="po-field-input" value="${value}"></label>`;
    const type = (name, free, price, rooms, guests) => `<div class="hbk-type"><div class="htl-info"><div class="hbk-type-name">${name}</div><small>${free} free · up to 2 guests each</small></div>
      <div class="hbk-type-price">${money(price)}<small>2 nights, 1 room</small></div><div class="hbk-type-steps"><label>Rooms ${stepper(rooms)}</label>${rooms ? `<label>Guests ${stepper(guests)}</label>` : ''}</div></div>`;
    const pack = (on, name, text) => `<button type="button" class="hbk-pack${on ? ' is-on' : ''}"><i class="fa ${on ? 'fa-circle-check' : 'fa-circle'}"></i><b>${name}</b><small>${text}</small></button>`;
    const item = (name, small, qty) => `<div class="hpc-item${qty ? ' is-on' : ''}"><div class="htl-info"><b>${name}</b><small>${small}</small></div>${stepper(qty)}</div>`;
    const line = (name, how, price) => `<div class="hpc-line"><div class="htl-info"><span>${name}</span><small>${how}</small></div><b>${money(price)}</b><span class="hpc-x"><i class="fa fa-xmark"></i></span></div>`;
    const tours = hasMemberPerm('hotel_tours');
    const taxi = tours ? 10000 : 0;
    return block('A customer calls and asks for a price', 'Price Check shows the final price while you talk. Nothing is saved until you book.', macWin('hpc-window', 'fa-calculator', 'Price Check', `<div class="hpc-body">
        <div class="hpc-left"><div class="hpc-top">${field('Arrival', day(7))}${field('Departure', day(9))}</div>
          <div class="hbk-head">Rooms ${num(1)}</div><div class="hbk-group">${type('Deluxe', '3 of 5', 20000, 1, 2)}${type('Twin', '2 of 3', 16000, 0, 0)}</div>
          <div class="hbk-head">Package</div><div class="hbk-packs">${pack(false, 'No package', 'Only the room')}${pack(true, 'Bed & Breakfast', `+ ${money(1500)} per person, per night`)}</div>
          <div class="hbk-head">Services &amp; Items ${num(2)}</div><div class="hpc-items">${item('Laundry', `${money(500)} each`, 1)}${item('Extra bed', `${money(2000)} each`, 0)}</div>
          ${tours ? `<div class="hbk-head">Tours &amp; Taxi</div><div class="hpc-items">${item('Airport taxi', `${money(10000)} per trip`, 1)}${item('City tour', `${money(15000)} per trip`, 0)}</div>` : ''}</div>
        <aside class="hpc-card"><div class="hpc-card-head"><b>Direct guest</b><small>${day(7)} - ${day(9)} · 2 nights · 2 guests</small></div>
          <div class="hpc-lines">${line('1 x Deluxe', `1 room x 2 nights x ${money(10000)}`, 20000)}${line('Bed & Breakfast', `2 guests x 2 nights x ${money(1500)}`, 6000)}${line('Laundry', `1 x ${money(500)}`, 500)}${tours ? line('Airport taxi', `1 trip x ${money(10000)}`, 10000) : ''}</div>
          <div class="hpc-foot"><div class="hpc-off">${num(3)}<label>Discount</label><input type="text" class="po-field-input" value="10"><div class="htl-seg"><button type="button" class="htl-seg-btn active">%</button><button type="button" class="htl-seg-btn">Amount</button></div></div>
            ${tours ? '<p class="hpc-off-note">Tours and taxis do not get this discount.</p>' : ''}<div class="hbk-sum-row"><span>Discount</span><b>- ${money(2650)}</b></div>
            <div class="hpc-total"><span>Final price ${num(4)}</span><b>${money(23850 + taxi)}</b></div></div></aside></div>`,
      `<span class="hbk-info">Nothing is saved until you book</span>${ghost('Clear')}${ghost('Close')}${blue('Book')}${num(5)}`, true)
      + parts([
        ['Rooms and package', 'What the customer wants, and for how many guests.'],
        ['Services', tours ? 'Laundry, a taxi or a tour. Click + to add one.' : 'Laundry or an extra bed. Click + to add one.'],
        ['Discount', 'Everyone can try one. To book with it you need permission and a reason.'],
        ['Final price', 'Tell the customer this price.'],
        ['Book', 'The customer wants it? Enter the guest and save.'],
      ]));
  };

  // STEPS.view in hotel-bookings.js
  const savedBooking = () => {
    const link = (title, small) => `<button type="button" class="hbk-sum-row hbl-charge hbl-meal"><span class="htl-info"><span>${title}</span><small>${small}</small></span><i class="fa fa-chevron-right"></i></button>`;
    const list = [
      hasMemberPerm('hotel_tours') && ['fa-taxi', 'Add taxi or tour', 'Airport pickup, city tour', 'It is saved with this booking.'],
      ['fa-globe', 'Booking source', 'Booking.com', 'Where the guest booked, and what is paid there.'],
      ['fa-envelope', 'Messages to the guest', 'Email or WhatsApp', 'Send the confirmation or another message. The text is ready.'],
      ['fa-id-card', 'Registration card', 'Print it for the guest to sign', 'Name, ID and stay on one A4 page.'],
    ].filter(Boolean);
    return block('What you can do in a saved booking', 'Click a booking in Reservations to open it. These rows are at the bottom.', `<div class="hgd-cols">
      ${screen(`<div class="hgd-pad"><div class="hbk-group">${list.map(([, title, small]) => link(title, small)).join('')}</div></div>`)}
      <div class="hgd-one">${chips(list.map(([icon, title, , text]) => [icon, title, text]))}</div></div>`);
  };

  // STEPS.rooms in hotel-import.js
  const importRooms = () => {
    const line = (name, n, type, how) => `<tr><td class="him-name">${two(name, n)}</td><td class="him-arrow"><i class="fa fa-arrow-right"></i></td><td><input type="text" class="po-field-input" value="${type}"></td><td class="him-how">${how}</td></tr>`;
    return block('Many bookings from one file', 'Import CSV reads a CSV or Excel file. This is step 2.', path([['fa-file-arrow-up', 'Choose file'], ['fa-bed', 'Match rooms', true], ['fa-list-check', 'Check the list'], ['fa-check', 'Add bookings']])
      + macWin('is-wide', 'fa-file-arrow-up', 'Match Rooms', `<p class="htl-hint">bookings.xlsx has 12 bookings. Choose your room type for each room name in the file.</p>
        <table class="rst-pow-table him-rooms"><thead><tr><th>Room in the file</th><th></th><th>Your room type</th><th></th></tr></thead><tbody>${line('Deluxe', '8 bookings', 'Deluxe', 'Same name')}${line('Twin Room with View', '4 bookings', 'Twin', 'As last time')}</tbody></table>`,
      ghost('Back') + blue('Continue')));
  };

  // render() and typeRow() in hotel-calendar.js. Starts yesterday, like the real one.
  const calendarScreen = () => {
    const days = Array.from({ length: 10 }, (_, i) => i - 1);
    const mark = n => `${n === 0 ? ' is-today' : ''}${/^S/.test(day(n, { weekday: 'short' })) ? ' is-weekend' : ''}`;
    const bar = (tone, ini, text, start, nights) => `<button type="button" class="hcl-bar is-${tone}" style="--left:${start + .5};--span:${nights};--lane:0"><i>${ini}</i><span>${text}</span><small>${nights} nights</small></button>`;
    const line = (name, rooms, free, bars, lanes) => `<div class="hcl-row"><div class="hcl-label"><i class="fa fa-bed"></i><div><b>${name}</b><small>${rooms} rooms</small></div></div><div class="hcl-area" style="--lanes:${lanes}"><div class="hcl-cells">
      ${days.map((n, i) => `<button type="button" class="hcl-cell${mark(n)}${free[i] ? '' : ' is-full'}"${n < 0 || !free[i] ? ' disabled' : ''}><span>${free[i] || 'Full'}</span></button>`).join('')}</div>${bars}</div></div>`;
    return block('How to read the calendar', '', screen(`<div class="hcl-grid" style="--days:${days.length}">
        <div class="hcl-row hcl-head"><div class="hcl-label">Room type</div><div class="hcl-area"><div class="hcl-cells">${days.map(n => `<div class="hcl-day${mark(n)}"><small>${day(n, { weekday: 'short' })}</small><b>${day(n, { day: 'numeric' })}</b></div>`).join('')}</div></div></div>
        ${line('Deluxe', 5, [4, 4, 3, 0, 0, 2, 3, 3, 3, 4], bar('now', 'NP', 'Nimal Perera · 101', 0, 2) + bar('next', 'RS', 'Ruwan Silva', 4, 3), 1)}${line('Twin', 3, [2, 2, 2, 2, 1, 1, 2, 2, 2, 3], '', 0)}</div>`)
      + chips([
        ['fa-hashtag', 'Number', 'Rooms free that night. Click it to book.'],
        ['fa-grip-lines', 'Coloured bar', 'A booking. Green is here now, blue is coming.'],
        ['fa-ban', 'Full', 'No room of that type is free.'],
        ['fa-circle hgd-purple', 'Purple dot', 'That night has a special price.'],
      ]));
  };

  // Source.fieldsHtml() in hotel-source.js
  const websiteBooking = () => {
    const row = (k, v, strong) => `<div class="hbk-sum-row${strong ? ' is-strong' : ''}"><span>${k}</span><b>${v}</b></div>`;
    const way = (title, rows) => `<div class="hgd-pad"><div class="hbk-head">${title}</div><div class="hbk-group">${rows}</div></div>`;
    return block('Guests from Booking.com, Agoda and other websites', 'In the Guest step, choose where the guest booked and who takes the money.', `<div class="hgd-cols is-even">
      ${screen(way('Already paid on the website', row('Total', money(20000)) + row('Paid to Booking.com', `- ${money(20000)}`) + row('Guest pays you', money(0), true)))}
      ${screen(way('Guest pays at the hotel', row('Total', money(20000)) + row('Paid to Booking.com', money(0)) + row('Guest pays you', money(20000), true)))}</div>`);
  };

  // sumHtml() in hotel-websites.js
  const websiteMoney = () => block('Money that a website owes you', 'The guest paid on the website. The website sends you the money later and keeps its commission.', path([
      ['fa-right-from-bracket', 'Check the guest out'], ['fa-building-columns', 'The money is in your bank'], ['fa-globe', 'Agents & Companies, then Websites'], ['fa-check', 'Mark as received'],
    ]) + `<div class="hgd-sum">${row('Guests paid on Booking.com', money(20000))}${row('You received in the bank', `- ${money(17000)}`)}${row('Website commission (15%)', money(3000), 'is-strong')}</div>`);

  // cardHtml() in hotel-companies.js
  const companyPrices = () => {
    const line = (label, value) => `<div class="htl-card-row"><span>${label}</span><b>${value}</b></div>`;
    const card = (name, sub, rows) => `<div class="htl-card"><div class="htl-card-top"><span class="htl-card-ico"><i class="fa fa-building"></i></span><div class="htl-info"><div class="htl-card-name">${name}</div><div class="htl-card-sub">${sub}</div></div></div><div class="htl-card-group">${rows}</div></div>`;
    return block('Special prices for agents and companies', `Example: a Deluxe room costs ${money(10000)} for one night.`, `<div class="hgd-cols is-even">
      ${screen(`<div class="hgd-pad">${card('Lanka Travels', 'Travel agent', line('Discount', '10%') + line('Deluxe', money(9000)))}</div>`)}
      ${screen(`<div class="hgd-pad">${card('ABC Holdings', 'Company', line('Fixed prices', '1 room type') + line('Deluxe', money(8500)))}</div>`)}</div>`);
  };

  // rowHtml() in hotel-invoices.js
  const companyInvoice = () => block('Monthly invoice for a company', 'The company pays later. You send one invoice for the whole month.', path([
      ['fa-user-check', 'Choose who pays in the booking'], ['fa-right-from-bracket', 'Check the guest out'], ['fa-file-invoice', 'Make Invoice'], ['fa-envelope', 'Email it'], ['fa-money-bill', 'Save the payment'],
    ]) + screen(table(['Company', 'Invoice', 'Status', '#Total', '#To pay'], `<tbody>${[
      ['Lanka Travels', '4 stays', 'INV-0002', 'next', 'Unpaid', 72000, 72000], ['ABC Holdings', '2 stays', 'INV-0001', 'dirty', 'Part paid', 34000, 14000],
    ].map(([name, stays, ref, tone, text, total, left]) => `<tr><td>${two(name, stays)}</td><td>${two(ref)}</td><td>${pill(tone, text)}</td><td class="num">${money(total)}</td><td class="num">${money(left)}</td></tr>`).join('')}</tbody>`)));

  const inHouse = () => block('The guest card during the stay', 'After check-in the card is under In house.', `<div class="hgd-cols">
      ${screen(`<div class="hgd-pad">${guestCard('ready', 'In house', -1, '101', btn('fa-right-from-bracket', 'Check out', 'is-wide') + num(1) + ['fa-arrow-right-arrow-left', 'fa-user-plus', 'fa-bed', 'fa-calendar-day', 'fa-receipt', 'fa-hand-holding'].map((icon, i) => `<span class="hgd-pair">${btn(icon)}${num(i + 2)}</span>`).join(''), 14485,
        `<div class="htl-card-row"><span>Guest page code</span><div class="hfd-codes"><button type="button" class="hfd-code">4827</button>${num(8)}</div></div>`)}</div>`)}
      <div class="hgd-one">${parts([
        ['Check out', 'Take the last payment and end the stay.'],
        ['Change room', 'Move the guest. Keep the price or charge the new room price.'],
        ['Change guests', 'One more person, or fewer. Charge the extra guest or make it free.'],
        ['Add room', 'One more room on the same bill, from today.'],
        ['Change departure', 'Stay longer or leave earlier.'],
        ['Bill', 'Add charges, discount, payment or print.'],
        ['New guest request', 'The guest wants laundry, a towel or an iron.'],
        ['Guest page code', 'Give it to the guest for the QR page. Click it to make a new one. Shows when the Guest Page is on.'],
      ])}</div></div>`);

  // The window in index.html (#rrs-modal), with cards() in restaurant-room-service.js
  const roomService = () => {
    if (!hasFeature('restaurant')) return '';
    const card = (on, name, guest) => `<button type="button" class="rrm-card${on ? ' is-on' : ''}"><i class="fa ${on ? 'fa-circle-check' : 'fa-circle'}"></i><b>${name}</b><small>${guest}</small></button>`;
    return block('Food in the room', 'A guest calls and wants food. This is done in the Restaurant POS, not in the Hotel tab.', `<div class="hgd-cols is-even">
      ${macWin('rrs-window', 'fa-bell-concierge', 'Room Service', `<div class="rrm-cards">${card(true, 'Room 101', 'Nimal Perera')}${card(false, 'Room 203', 'Ruwan Silva')}</div>`, ghost('Cancel') + blue('Continue'))}
      <div class="hgd-one">${parts([
        ['Click Room Service', 'In the ribbon of the Restaurant POS.'],
        ['Choose the room', 'Only guests who are checked in show here.'],
        ['Send it to the kitchen', 'Add the food. The kitchen sees the room number.'],
        ['Charge it to the room', 'In the payment window choose Room. The guest pays at check-out.'],
      ])}</div></div>`);
  };

  // STEPS.bill in hotel-bill.js
  const billScreen = () => {
    const line = (label, value, cls = '') => `<div class="hbk-sum-row ${cls}"><span>${label}</span><b>${value}</b></div>`;
    const item = (name, small, value, end = '') => `<div class="hbk-sum-row hbl-charge"><div class="htl-info"><div>${name}</div><small>${small}</small></div><b>${value}</b>${end}</div>`;
    return block('How the bill adds up', 'What the guest used is on the left. Totals and payments are on the right.', macWin('is-booking', 'fa-receipt', 'Bill BK-0012', `
        <div class="hbk-sum-top"><span class="htl-card-ico"><i class="fa fa-receipt"></i></span><div class="hbk-sum-name">Nimal Perera</div><div class="hbk-sum-price">${money(24485)}</div><div class="hbl-sub">Room 101 · ${day(-1)} - ${day(1)}</div></div>
        <div class="hbk-cols"><div><div class="hbk-group">${line('1 x Deluxe, 2 nights', money(20000))}</div>
          <div class="hbk-head">Extra charges</div><div class="hbk-group">${item('Laundry', `Room 101 · ${day(0)}`, money(1500), '<button type="button" class="hbl-remove"><i class="fa fa-circle-minus"></i></button>')}</div>
          <div class="hbk-head">Restaurant</div><div class="hbk-group">${item('Restaurant order', `T2 · Room 101 · ${day(0)}`, money(3200), '<i class="fa fa-chevron-right"></i>')}</div></div>
        <div><div class="hbk-group">${line('Subtotal', money(21500))}${line('Discount (10%) · Regular guest', `- ${money(2150)}`)}${line('Service charge (10%)', money(1935))}${line('Restaurant', money(3200))}${line('Total', money(24485), 'is-strong')}</div>
          <div class="hbk-head">Payments</div><div class="hbk-group">${item('Paid (Cash)', day(-1), `- ${money(10000)}`)}${line('To pay', money(14485), 'is-strong')}</div></div></div>`,
      ghost('Print') + ghost('Discount') + ghost('Add charge') + blue('Payment'))
      + chips([
        ['fa-tag', 'Discount', 'Needs a reason. Not for restaurant, tours and taxis.'],
        ['fa-utensils', 'Restaurant', 'Comes here when the cashier charges the room.'],
        ['fa-money-bill', 'Payment', 'Take it any day of the stay.'],
      ]));
  };

  // STEPS.pay in hotel-bill.js with HotelCurrency.html()
  const usdPayment = () => {
    const line = (label, value, cls = '') => `<div class="hbk-sum-row ${cls}"><span>${label}</span><b>${value}</b></div>`;
    const usd = n => formatMoney(n, { currency: 'USD' });
    return block('Payment in USD or EUR', 'First enter the rate in Rooms & Rates, under USD and EUR. Then the buttons show.', `<div class="hgd-cols">
      ${macWin('is-narrow', 'fa-receipt', 'Payment', `<div class="hbk-group">${line('Total', money(24485))}${line('Paid', money(10000))}${line('To pay', money(14485), 'is-strong')}</div>
        <div class="hcu"><div class="htl-seg hbl-seg">${[HotelCurrency.own(), 'USD', 'EUR'].map(c => `<button type="button" class="htl-seg-btn${c === 'USD' ? ' active' : ''}">${escHtml(c)}</button>`).join('')}</div><p class="htl-hint hcu-note">${HotelCurrency.rateText('USD', { USD: 300 })}. This is ${money(14485)}.</p></div>
        <div class="rst-pow-grid"><label class="mac-field">Amount<input type="text" class="po-field-input" value="48.28"></label><label class="mac-field">Paid by<input type="text" class="po-field-input" value="Cash"></label></div>`, ghost('Back') + blue('Take payment'))}
      <div class="hgd-one">${parts([
        ['Choose the currency', 'The amount changes by itself.'],
        ['A bigger note?', 'Enter what the guest gives. You see the change.'],
        ['Give money back', 'It uses the rate the guest paid with.'],
        ['Print the bill', `Choose USD to print it like ${usd(81.62)}.`],
        ['Close the day', 'USD and EUR notes are on their own lines.'],
      ])}</div></div>`);
  };

  const cleanPath = () => block('From dirty to ready', 'After check-out the room goes on the list by itself.', path([
    ['fa-right-from-bracket', 'Guest leaves'], ['fa-play', 'Start cleaning'], ['fa-check', 'Clean']]));

  // rowHtml() in hotel-housekeeping.js
  const cleaningList = () => {
    const group = (title, text) => `<tr class="hhk-group"><th colspan="7" scope="rowgroup"><div class="htl-floor-head">${title}<span>1 room - ${text}</span><button type="button" class="hhk-link">Select all</button></div></th></tr>`;
    const line = (no, tone, status, why, who, started) => `<tr><td class="hhk-col-check"><button type="button" class="hhk-check" aria-pressed="false"><i class="fa fa-circle"></i></button></td>
      <td class="htl-col-room"><div><span class="htl-room-no">${no}</span><span>${two('Deluxe')}</span></div></td><td class="hhk-col-status">${pill(tone, status)}</td><td class="hhk-col-why"><div>${two(why)}</div></td>
      <td class="hhk-col-who"><button type="button" class="hhk-who"><span>${who}</span> <i class="fa fa-chevron-right"></i></button></td><td class="hhk-col-time"><div>${started ? two(started, 'Started') : '<span class="htl-none">-</span>'}</div></td>
      <td class="hhk-acts"><div>${started ? '' : btn('fa-play', 'Start cleaning')}${btn('fa-check', 'Clean', 'is-main')}${btn('fa-screwdriver-wrench')}</div></td></tr>`;
    return block('The cleaning list', 'Start with the rooms under Clean first. Guests need them today.', screen(
      `<div class="finance-toolbar htl-toolbar">${seg([['fa-broom', 'Cleaning'], ['fa-screwdriver-wrench', 'Problems'], ['fa-clock-rotate-left', 'History']])}<span class="hgd-push">${create('fa-screwdriver-wrench', 'Report Problem')}</span></div>`
      + table(['', 'Room', 'Status', 'Why', 'Cleaner', 'Time', ''], `<tbody>${group('Clean first', 'Guests arrive today and need these rooms')}${line('102', 'dirty', 'To clean', 'Guest arriving today', 'Kamala')}</tbody>
        <tbody>${group('Daily clean', 'The guest stays another night')}${line('101', 'cleaning', 'Being cleaned', 'Guest stays another night', 'Sunil', '9:30 AM')}</tbody>`)));
  };

  // rowHtml() in hotel-requests.js
  const requestList = () => {
    const line = (no, guest, item, note, price, small, act) => `<tr><td class="htl-col-room"><div><span class="htl-room-no">${no}</span><span>${two(guest, 'Floor 1')}</span></div></td><td class="hhk-col-status">${pill('dirty', 'Waiting')}</td>
      <td class="hrq-item"><div>${two(item, note)}</div></td><td><div>${two(price, small)}</div></td><td class="hpb-col-who"><div>${two(`${day(0)}, 9:30 AM`, 'Kamala')}</div></td><td class="hhk-acts"><div>${btn('fa-xmark', 'Cancel')}${act}</div></td></tr>`;
    return block('When a guest calls from the room', 'Laundry goes on the bill, a towel is free, and an iron must come back.', screen(
      `<div class="finance-toolbar htl-toolbar">${search('Search room, guest, item...')}${create('fa-plus', 'New Request')}</div>${tabs([['Waiting', 3], ['With guest'], ['Done']])}</div>`
      + table(['Room', 'Status', 'Item', 'Price', 'Asked', ''], `<tbody>${line('101', 'Nimal Perera', 'Laundry', 'Before 6 PM', money(500), 'Goes on the bill when done', btn('fa-check', 'Done', 'is-main'))}
        ${line('101', 'Nimal Perera', 'Towel x 2', '', 'Free', '', btn('fa-check', 'Done', 'is-main'))}${line('102', 'Ruwan Silva', 'Iron', '', 'Free', 'To give back', btn('fa-hand-holding', 'Given', 'is-main'))}</tbody>`)));
  };

  const badges = () => block('What the red numbers mean', 'Work that is waiting. The number goes away when it is done.', `<div class="hgd-badges">${[
    ['fa-bell-concierge', 'Front Desk', 'Guests to check in or out.', 'hotel_front_desk'],
    ['fa-calendar-check', 'Reservations', 'Guests who have not arrived.', 'hotel_bookings'],
    ['fa-broom', 'Housekeeping', 'Rooms to clean and open problems.', 'hotel_housekeeping'],
    ['fa-hand-holding', 'Guest Requests', 'Requests that nobody has done yet.', 'hotel_front_desk'],
  ].filter(([, , , perm]) => hasMemberPerm(perm)).map(([icon, name, text]) => `<div><span class="hgd-badge"><i class="fa ${icon}"></i><em>2</em></span><div><b>${name}</b><span>${text}</span></div></div>`).join('')}</div>`);

  const tourMoney = () => {
    const way = (title, lines) => `<div class="hgd-sum"><div class="hgd-sum-title">${title}</div>${lines.map(([label, n]) => row(label, money(n))).join('')}</div>`;
    return block('Two ways the guest can pay', `Example: a taxi for ${money(10000)} with 10% commission.`, `<div class="hgd-cols is-even">
      ${way('On the room bill', [['Guest pays the hotel', 10000], ['Hotel keeps', 1000], ['Hotel owes the provider', 9000]])}
      ${way('To the provider', [['Guest pays the provider', 10000], ['Provider keeps', 9000], ['Provider owes the hotel', 1000]])}</div>`);
  };

  // loadBookings() in hotel-tours.js
  const tourList = () => {
    const long = { weekday: 'short', day: 'numeric', month: 'short' };
    const line = (name, room, service, company, when, time, tone, status, pickup, paid, price, com) => `<tr><td class="htl-col-room hbk-col-guest"><div><span>${two(name, room)}</span></div></td><td><div>${two(service, company)}</div></td><td class="hbk-col-stay"><div>${two(when, time)}</div></td>
      <td class="hhk-col-status">${pill(tone, status)}</td><td class="hbk-col-rooms"><div>${two(pickup)}</div></td><td><div>${two(paid)}</div></td><td class="num"><div>${two(money(price))}</div></td><td class="num"><div>${two(money(com))}</div></td></tr>`;
    return block('The list of bookings', 'Orange means nobody marked it as done. Click the row, then Mark as done.', screen(
      `<div class="finance-toolbar htl-toolbar">${seg([['fa-taxi', 'Bookings'], ['fa-list', 'Services'], ['fa-handshake', 'Service Providers']])}<span class="hgd-push">${create('fa-plus', 'Book for Guest')}</span></div>`
      + table(['Guest', 'Service', 'When', 'Status', 'Pickup', 'Paid', '#Price', '#Commission'], `<tbody>${line('Nimal Perera', 'Room 101', 'Airport taxi', 'City Cabs', day(0, long), '4:00 PM', 'next', 'Today', 'Hotel lobby', 'On the room bill', 10000, 1000)}
        ${line('Ruwan Silva', 'Room 203', 'City tour', 'Lanka Tours', day(-1, long), '9:00 AM', 'dirty', 'Not marked done', 'Hotel lobby', 'To the provider', 15000, 1500)}</tbody>`, 'hhk-table hbk-table')));
  };

  const tourSafety = () => block('Is the provider safe for your guests?', 'Set a status for each one under Service Providers.', chips([
    ['fa-circle-check', 'Approved', 'You checked the provider.'],
    ['fa-circle-question', 'Not checked', 'You can book, but check it first.'],
    ['fa-ban', 'Blocked', 'Nobody can make a new booking.'],
  ]));

  // Drawn by the same code as the real report
  const reportScreen = () => {
    const { tilesHtml, chartHtml } = window.RstReports.parts;
    const values = [40, 55, 48, 70, 62, 88, 95, 60, 52, 66, 74, 90].map(n => n * 1000);
    const total = values.reduce((a, b) => a + b, 0);
    return block('What a report looks like', '', screen(`<div class="finance-toolbar rrp-toolbar"><div class="rrp-pages">${['Overview', 'Occupancy', 'Income', 'Room Types', 'Payments'].map((t, i) => `<button type="button" class="${i ? '' : 'active'}">${t}</button>`).join('')}</div>${num(1)}
        <select class="rst-order-type-sel"><option>This month</option></select>${num(2)}<button type="button" class="rsv-btn"><i class="fa fa-download"></i> Download</button>${num(3)}</div>
      <div class="rrp-body">${tilesHtml({ tiles: [{ label: 'Rooms full', value: 72, type: 'pct', before: 65 }, { label: 'Income', value: total, type: 'money', before: total - 90000 },
        { label: 'Average room price', value: 10000, type: 'money', before: 9800 }, { label: 'Still to collect', value: 14485, type: 'money', sub: 'now, from 1 guest' }] })}
        ${chartHtml({ kind: 'time', title: 'Income', type: 'money', points: values.map((value, i) => ({ label: day(i - 11), value })) })}</div>`)
      + parts([
        ['Report', 'Pick what you want to see.'],
        ['Dates', 'Today, this month or your own dates.'],
        ['Download', 'Save it as PDF or CSV (opens in Excel).'],
      ]));
  };

  const reportList = () => block('Which report answers my question?', '', chips([
    ['fa-gauge', 'Overview', 'How is the hotel doing?'],
    ['fa-bed', 'Occupancy', 'How many rooms were full each day?'],
    ['fa-coins', 'Income', 'Where does the money come from?'],
    ['fa-layer-group', 'Room Types', 'Which rooms sell best?'],
    ['fa-money-bill', 'Payments', 'What was paid, and who still has to pay?'],
    ['fa-calendar-check', 'Bookings', 'How many new, cancelled and missed bookings?'],
    ['fa-tag', 'Discounts', 'How much did we take off, and why?'],
    ['fa-taxi', 'Tours & Taxi', 'How much commission did we earn?'],
    ['fa-globe', 'Booking Sources', 'Where did guests book, and what did the websites keep?'],
  ]));

  // ── Steps ─────────────────────────────────────────────────────────────────
  // perm: only staff with one of these permissions see the step or the button.
  const STEPS = [
    {
      label: 'Welcome', icon: 'fa-hotel', title: 'Welcome to your Hotel',
      lead: 'Book rooms, check guests in and out, make the bill and keep rooms clean, all in one place. This is only a guide - nothing here changes your data.',
      mock: () => dayPath() + deskScreen() + bellAlerts(),
      aside: {
        icon: 'fa-book-open', title: 'How to use this guide', lead: 'Each step is about one part of the hotel. Click a step at the top to jump to it.',
        points: [
          { icon: 'fa-image', b: 'Pictures', s: 'They show an example. You cannot click them.' },
          { icon: 'fa-hand-pointer', b: 'Buttons', s: 'Click a button name in the guide to see how to use it.' },
          { icon: 'fa-wifi', b: 'Internet', s: 'Without it you can still look at bookings, rooms and bills. Changes need internet.' },
        ],
        tip: 'Open this guide again any time with the round ? button on the right of the tabs, or Guide in the ribbon.',
      },
    },
    {
      label: 'Set up', icon: 'fa-sliders', perm: ['hotel_rooms'], group: 'Rates', title: 'Set up your hotel',
      lead: 'Do this once before the first booking. You can change everything later.',
      mock: () => setupPath() + priceExample() + extraGuestExample() + roomsScreen() + guestPagePhone() + guestPageTemplates(),
      items: [
        { id: 'rb-hotel-types', icon: 'fa-layer-group', name: 'Room Types', what: 'Kinds of rooms with the same price, such as Deluxe or Twin.',
          how: ['Click Room Types, then Add Room Type.', 'Enter the name, the number of guests and the price per night.', 'To charge for extra guests, enter how many guests are in the price and the price of one more. Leave it empty when they are free.', 'Click Save.'], next: 'You can choose this type when you add a room. All its rooms use this price.' },
        { id: 'rb-hotel-add-room', icon: 'fa-plus', group: 'Rooms', name: 'Add Room', what: 'Adds one real room, such as 101.',
          how: ['Click Add Room.', 'Enter the room number, the floor and the room type.', 'Click Save. Do the same for each room.'], next: 'The room shows in the Rooms list and can be booked.' },
        { id: 'rb-hotel-rooms', icon: 'fa-bed', group: 'Rooms', name: 'Rooms', what: 'Shows all rooms, who is in them and if they are clean.',
          how: ['Use the search or the buttons on top, such as Vacant or Dirty.', 'Click Clean, Dirty or Out of order in the row to change a room.', 'Click a row to edit the room.'], next: 'The front desk and Housekeeping see the change too.' },
        { id: 'rb-hotel-packages', icon: 'fa-mug-saucer', name: 'Packages', what: 'What comes with the room, such as Bed & Breakfast or Half Board.',
          how: ['Click Packages, then Add Package.', 'Enter the extra price per night. Use 0 when it is free.', 'Choose if the price is for each person or the whole room.'], next: 'You can choose the package when you make a booking.' },
        { id: 'rb-hotel-seasons', icon: 'fa-calendar-days', name: 'Seasonal Rates', what: 'Other room prices between two dates, such as December.',
          how: ['Click Seasonal Rates, then Add Season.', 'Choose the first and last night.', 'Enter the season price for each room type. Leave it empty to keep the normal price.'], next: 'New bookings on those nights use the season price. Old bookings keep their price.' },
        { id: 'rb-hotel-extras', icon: 'fa-bell-concierge', name: 'Services & Items', what: 'What guests can ask for, such as laundry, a towel or an iron.',
          how: ['Click Services & Items, then Add Item.', 'Choose the kind: a paid service, a free item, or a borrowed item that must come back.', 'Enter the name and the price. For a borrowed item it is the price if it is lost.', 'For things you can count, such as umbrellas, turn on Track stock and enter how many are in the hotel now.', 'Click Save.', 'When you buy new ones, click Buy items on top. Choose the items, and enter how many and the cost of one. The stock goes up by itself.', 'The supplier is optional. Without one it is saved as paid. With one you can pay later, and send bad items back.', 'Click Stock on the card to see the history, count, or remove damaged ones. Use Add stock for items you did not buy.'], next: 'Pick it in Guest Requests. A paid service is also in the list of Add charge on a guest\'s bill. What you bought is also in Inventory, under Goods Receive.' },
        { id: 'rb-hotel-billing', icon: 'fa-percent', name: 'Bill Settings', what: 'Service charge, taxes and the text printed on the bill.',
          how: ['Click Bill Settings.', 'Enter the service charge and tick the taxes to add.', 'Add your tax number and a thank you text if you want.'], next: 'New bookings use these settings. Bookings you already have keep their price.' },
        { id: 'rb-hotel-currency', icon: 'fa-money-bill-transfer', name: 'USD and EUR', what: 'Take payments in USD or EUR, and print the bill in it.',
          how: ['Click USD and EUR.', 'Enter what 1 USD and 1 EUR cost today. Leave one empty when you do not use it.', 'Click Save. Change it when the rate changes.'], next: 'Payment, Advance and Check out show buttons to choose the currency. Old payments keep their rate.' },
        { id: 'rb-hotel-guest-page', icon: 'fa-qrcode', name: 'Guest Page', what: 'A page for the phone of the guest: Wi-Fi password, hotel information, requests, food orders, tours and taxis, the bill, and problems. The guest scans the QR code in the room.',
          how: ['Click Guest Page and pick a template. The preview shows the page on a phone.', 'Under Guest services choose what guests can ask for, and which quick buttons they see, such as Late check-out. You can add your own, such as Extra pillow. Under Hotel information enter the Wi-Fi and the reception phone.', 'With a restaurant, tick Order food. Guests see the menus that are made for Room Service, or all dishes when there is none.', 'Tick Book a tour or taxi to show your list from Tours & Taxi. Tick My bill when guests may see their bill. They cannot pay or change it there.', 'Under Publish turn on Guest page is on, then click Save changes.', 'Under QR codes choose the rooms, the colour and the shape of the code, then click Print. Put each card in its room.', 'At check-in, give the guest the 4-digit code you see on the screen. You find it again on the guest card under In house.'], next: 'What a guest sends rings and shows in Guest Requests, or under Problems in Housekeeping. The code stops working at check-out, and the next guest gets a different one. The QR card stays in the room.' },
        { id: 'rb-hotel-messages', icon: 'fa-envelope', name: 'Message Settings', what: 'Texts for the emails and WhatsApp messages to guests, check-in times and hotel rules.',
          how: ['Click Message Settings.', 'Set the check-in and check-out times and write the hotel rules.', 'Change the message texts if you want.'], next: 'The texts are filled in for you when you send a message from a booking.' },
      ],
      aside: {
        icon: 'fa-lightbulb', title: 'Good to know', lead: 'A small hotel is ready in a few minutes.',
        points: [
          { icon: 'fa-layer-group', b: 'Type first, then room', s: 'A room takes its price from its room type.' },
          { icon: 'fa-lock', b: 'Old bookings are safe', s: 'When you change a price, bookings you already have do not change.' },
          { icon: 'fa-receipt', b: 'Taxes', s: 'Taxes come from the POS settings, under Tax. Add them there first.' },
        ],
        tip: 'Start with one room type and one room, then make a test booking to see how it works.',
      },
    },
    {
      label: 'Bookings', icon: 'fa-calendar-check', perm: ['hotel_bookings', 'hotel_rooms', 'hotel_companies'], group: 'Bookings', title: 'Take bookings',
      lead: 'Book a room for a later date, see free rooms and find a booking again.',
      mock: () => bookingWindow() + (can('hotel_bookings') ? priceCheck() + savedBooking() : '') + calendarScreen() + (can('hotel_bookings') ? importRooms() : '') + websiteBooking() + websiteMoney() + companyPrices() + companyInvoice(),
      items: [
        { id: 'rb-hotel-add-booking', perm: 'hotel_bookings', icon: 'fa-calendar-plus', name: 'New Booking', what: 'Books one or more rooms for a guest.',
          how: ['Choose the arrival and departure dates.', 'Choose the room type, how many rooms and the package. Choose the company too, if one sent the guest.', 'Enter the guest, where the guest booked and any advance payment. For a website, enter the price there and what is paid already.', 'Check everything and click Book.'], next: 'The rooms are held for the guest. You choose the room number at check-in. You can then send a confirmation by email or WhatsApp.' },
        { id: 'rb-hotel-price', perm: 'hotel_bookings', icon: 'fa-calculator', name: 'Price Check', what: 'For a customer who calls and asks for a price. You can book from the same window.',
          how: ['Choose the dates. For a travel agent, choose the company under Price for.', 'Choose the rooms, guests and package on the left.', 'Add services, a taxi or a tour, and a discount if you give one.', 'Tell the customer the final price on the right.', 'The customer wants it? Click Book, enter the guest and click Save booking.'], next: 'The rooms, package, services, taxi and discount are saved together. No booking? Click Clear for the next caller, nothing is saved.' },
        { id: 'rb-hotel-import', perm: 'hotel_bookings', icon: 'fa-file-arrow-up', name: 'Import CSV', what: 'Adds many bookings at once from a CSV or Excel file.',
          how: ['Click Import CSV, then Download sample. Fill it in, one row for each booking.', 'Choose your file.', 'Match each room name in the file to your room type. The app remembers it for the next file.', 'Check the list, then click Add bookings.'], next: 'Rows with a problem are not added. Download them, correct them and upload them again.' },
        { id: 'rb-hotel-calendar', perm: 'hotel_bookings', icon: 'fa-table-cells', name: 'Calendar', what: 'Shows free rooms and bookings for 2 weeks or a month.',
          how: ['Use the arrows to move to other weeks. Today brings you back.', 'Click a free number to book that day.', 'Keep the mouse on a free number or a coloured bar to see a short overview. Click it to open the booking.'], next: 'The booking window opens with the date and room type filled in.' },
        { id: 'rb-hotel-bookings', perm: 'hotel_bookings', icon: 'fa-calendar-check', name: 'Reservations', what: 'The list of all bookings: current and upcoming, ended and cancelled.',
          how: ['Search by guest, phone or booking number, or choose a source such as Booking.com.', 'Click a booking to open it.', 'Use Change to edit it, Cancel booking to cancel, or Did not come when the guest never arrived. If the guest paid on a website, choose if the website still pays you.', 'With more than 20 bookings, use the page numbers at the bottom. Show changes how many are on a page.'], next: 'When you cancel, the rooms are free again for other guests.' },
        { id: 'rb-hotel-empty', perm: 'hotel_rooms', icon: 'fa-tag', group: 'Rates', name: 'Empty Nights', what: 'Finds nights with free rooms and suggests a lower price to help you sell them.',
          how: ['Choose the next 14, 30 or 60 days.', 'Choose the empty nights and look at the suggested price.', 'Keep the price or type your own, then click Use this price.'], next: 'New bookings for those nights get the special price. Bookings you already have do not change.' },
        { id: 'rb-hotel-companies', perm: 'hotel_companies', icon: 'fa-building', group: 'Agents', name: 'Agents & Companies', what: 'Travel agents and companies that send you guests, with their own room prices, credit and monthly invoices. Also the money that booking websites owe you.',
          how: ['Click Add Agent or Company and enter the name and contact.', 'Enter a discount or fixed prices, the credit limit and the days to pay. Click Save.', 'Choose the company in a new booking, above the rooms, and who pays.', 'After check-out, open Invoices and click Make Invoice.', 'When Booking.com or another website sends you money, open Websites and click Mark as received.'], next: 'The room prices change by themselves. What the company has to pay stays on its credit until you save the payment on the invoice.' },
      ],
      legend: { title: 'What the colours in Reservations mean', rows: [
        { color: '#4e8ef7', name: 'Confirmed', text: 'Booked. The guest comes later or today.' },
        { color: '#ff9500', name: 'Not arrived', text: 'The arrival date is over and the guest is not here.' },
        { color: '#34c759', name: 'In house', text: 'The guest is staying in the hotel now.' },
        { color: '#ff3b30', name: 'Should have left', text: 'The departure date is over, but there is no check-out yet.' },
        { color: '#8e8e93', name: 'Ended', text: 'The guest checked out or did not come.' },
        { color: '#af52de', name: 'Cancelled', text: 'The booking was cancelled. The rooms are free for other guests.' },
      ] },
      aside: {
        icon: 'fa-lightbulb', title: 'Good to know', lead: 'You cannot sell the same room twice.',
        points: [
          { icon: 'fa-shield-halved', b: 'No double booking', s: 'Only free rooms can be booked. Full nights are shown as Full.' },
          { icon: 'fa-right-left', b: 'Same day is fine', s: 'A new guest can arrive on the day another guest leaves.' },
          { icon: 'fa-people-group', b: 'Groups', s: 'Put several rooms in one booking. They are checked in together.' },
        ],
        tip: 'A guest is standing at the desk now? Use Walk-in instead of New Booking.',
      },
    },
    {
      label: 'Front Desk', icon: 'fa-bell-concierge', perm: ['hotel_front_desk'], group: 'Front Desk', title: 'Front Desk: check in, bill, check out',
      lead: 'This is the screen to keep open during the day.',
      howtoTitle: 'Check a guest in and out',
      howto: [
        { icon: 'fa-key', title: 'Check in', text: 'Find the guest under Arrivals and click Check in. Choose a clean room, print the registration card for the guest to sign, then click Check in again.' },
        { icon: 'fa-receipt', title: 'During the stay', text: 'Click the bill button on the card to add charges or take a payment.' },
        { icon: 'fa-right-from-bracket', title: 'Check out', text: 'Find the guest under Departures today or In house and click Check out. Enter what the guest pays now.' },
        { icon: 'fa-print', title: 'Print the bill', text: 'After check-out the print window opens. Print on A4 or a receipt printer, save a PDF or send it.' },
      ],
      mock: () => guestDrawing() + guestEmail() + inHouse() + requestList() + roomService() + billScreen() + usdPayment(),
      items: [
        { id: 'rb-hotel-overview', icon: 'fa-gauge-high', group: 'Now', name: 'Overview', what: 'The hotel right now: guests, free rooms, who arrives, who leaves and what still has to be paid.',
          how: ['Look at the numbers. Click one to open its list.', 'Click Guests in the hotel now to see the rooms and who is in them.', 'Click a lit room to see the name, phone and email. Click List to see all guests in a list.', 'To write to guests, choose them one by one or click Select all, then click Send email.'], next: 'Each guest gets a separate email. You find it again in the booking, under Messages.' },
        { id: 'rb-hotel-desk', icon: 'fa-bell-concierge', name: 'Front Desk', what: 'Shows who arrives, who leaves today and who is in the hotel.',
          how: ['Click Arrivals, Departures today or In house.', 'Use the search to find a guest fast.', 'Click a card to see the whole booking.'], next: 'The numbers go down as you check guests in and out.' },
        { id: 'rb-hotel-walkin', icon: 'fa-person-walking-luggage', name: 'Walk-in', what: 'For a guest who comes without a booking and wants a room now.',
          how: ['Click Walk-in and choose the departure date.', 'Choose the room and enter the guest.', 'Click Book and choose room.', 'Choose a clean room and click Check in.'], next: 'The guest is checked in and shows under In house.' },
        { id: 'rb-hotel-requests', icon: 'fa-hand-holding', name: 'Guest Requests', what: 'For a guest in a room who calls for laundry, a towel, an iron or something else.',
          how: ['Click Guest Requests, then New Request.', 'Choose the room, then click + next to each item the guest wants.', 'Click Done when it is finished. For an iron, click Given, and Returned when it is back. If it does not come back, click Lost.', 'New from room means the guest sent it with the QR code. Click Accept or Decline, and the guest sees your answer.', 'For a food order, click See order, then Accept. It goes to the kitchen as a Room Service order. The Restaurant POS shows a red Room Orders button for it too.', 'For a tour or taxi, click See request. Call the provider, check the price, choose how the guest pays, then click Accept. It goes to Tours & Taxi.'], next: 'The stock changes by itself: Given and Done take it out, Returned puts it back, and a lost one is gone. A paid service goes on the guest\'s bill when you click Done. Free and borrowed items are not charged. Check out shows what is still open.' },
      ],
      legend: { title: 'What the colours mean', rows: [
        { color: '#4e8ef7', name: 'Arrives today', text: 'Get the room ready and wait for the guest.' },
        { color: '#ff9500', name: 'Not arrived', text: 'The guest should be here already. Call them.' },
        { color: '#34c759', name: 'In house', text: 'The guest is staying in the hotel now.' },
        { color: '#ff3b30', name: 'Should have left', text: 'Check the guest out, or change the departure date.' },
      ] },
      aside: {
        icon: 'fa-lightbulb', title: 'Good to know', lead: 'Answers to common questions at the desk.',
        points: [
          { icon: 'fa-broom', b: 'I cannot choose a room', s: 'A dirty room must be cleaned first. See Housekeeping.' },
          { icon: 'fa-hand-holding-dollar', b: 'The guest cannot pay it all', s: 'Enter what is paid now. The rest goes on the guest\'s customer credit.' },
          { icon: 'fa-calendar-minus', b: 'The guest leaves early', s: 'Change the departure date first if you want to charge fewer nights.' },
          { icon: 'fa-rotate-left', b: 'Wrong check-in', s: 'Open the booking and click Undo check-in. This works on the same day.' },
          { icon: 'fa-qrcode', b: 'Guest page code', s: 'Each room has its own code on the guest card. It moves with the guest to another room. Somebody else knows it? Click the code to make a new one.' },
        ],
        tip: 'After check-out the bill is saved as a sale and the room goes on the cleaning list by itself.',
      },
    },
    {
      label: 'Housekeeping', icon: 'fa-broom', perm: ['hotel_housekeeping'], group: 'Rooms', title: 'Keep the rooms clean',
      lead: 'Cleaners see which rooms to clean, and report things that are broken.',
      mock: () => cleanPath() + cleaningList() + badges(),
      items: [
        { id: 'rb-hotel-cleaning', icon: 'fa-broom', name: 'Clean a room', what: 'The Cleaning list shows every room that needs cleaning today.',
          how: ['Click Choose under Cleaner and pick who cleans the room.', 'The cleaner clicks Start cleaning.', 'When the room is ready, click Clean.'], next: 'The front desk can give the room to a guest. Click Undo if it was a mistake.' },
        { icon: 'fa-screwdriver-wrench', name: 'Report Problem', what: 'Tells the team that something in a room is broken.',
          how: ['Click Report Problem and choose the room.', 'Write what is wrong, or click one of the ready texts.', 'Turn on Mark out of order if nobody should sleep there.', 'Click Report.'], next: 'It shows under Problems. When it is repaired, click Fixed there.' },
        { perm: 'hotel_rooms', icon: 'fa-clock-rotate-left', name: 'History', what: 'Shows who cleaned which room and how long it took.',
          how: ['Click History.', 'Choose the dates.', 'Click By cleaner to see the total of each person.'], next: 'Only staff who manage rooms can see this. Cleaners cannot.' },
      ],
      aside: {
        icon: 'fa-lightbulb', title: 'Good to know', lead: 'Made simple for the cleaning team.',
        points: [
          { icon: 'fa-mobile-screen', b: 'Works on a phone', s: 'Cleaners can open the app in the browser of a phone and use big buttons.' },
          { icon: 'fa-user-shield', b: 'Private', s: 'The cleaning list has no guest names and no prices.' },
          { icon: 'fa-repeat', b: 'Daily cleaning', s: 'Rooms of guests who stay are on the list each day. A manager can turn this off.' },
        ],
        tip: 'Tick several rooms and click Choose cleaner to give them all to one person.',
      },
    },
    {
      label: 'Tours', icon: 'fa-taxi', perm: ['hotel_tours'], group: 'Tours', title: 'Tours & Taxi',
      lead: 'Book a taxi or a tour from an outside provider for your guest, and earn a commission.',
      howtoTitle: 'Book a taxi for a guest',
      howto: [
        { icon: 'fa-list', title: 'Add the service (once)', text: 'Under Services, click Add Service. Enter the service provider, the guest price and your commission.' },
        { icon: 'fa-user', title: 'Choose the guest', text: 'Under Bookings, click Book for Guest. No room booked yet? Click New hotel booking there.' },
        { icon: 'fa-clock', title: 'Enter the details', text: 'Date, time, pickup place, driver and how the guest pays. Then click Book.' },
        { icon: 'fa-check', title: 'Mark as done', text: 'After the trip, open it and click Mark as done. Only then your commission counts.' },
      ],
      mock: () => tourMoney() + tourList() + tourSafety(),
      items: [
        { id: 'rb-hotel-tours', icon: 'fa-taxi', name: 'Tours & Taxi', what: 'Has three parts: Bookings, Services and Service Providers.',
          how: ['Bookings: what you booked for guests.', 'Services: what you offer, such as an airport taxi.', 'Service Providers: who drives, their papers and who owes money.'], next: 'Open a provider and click Record payment when you pay it or get your commission.' },
      ],
      aside: {
        icon: 'fa-lightbulb', title: 'Good to know', lead: 'The app keeps count of who owes money.',
        points: [
          { icon: 'fa-calendar-plus', b: 'Together with a room', s: 'On the last step of New Booking, or in a saved booking, click Add taxi or tour.' },
          { icon: 'fa-qrcode', b: 'Asked from the room', s: 'Guests can ask for a taxi or tour with the QR code. Click the red From Rooms button to accept or decline.' },
          { icon: 'fa-bell', b: 'Alerts in the bell', s: 'About 1 hour before a trip, when it has no driver, and when it is not marked as done.' },
          { icon: 'fa-receipt', b: 'No extra tax', s: 'Tours on the room bill get no service charge, tax or discount.' },
          { icon: 'fa-phone', b: 'Call the provider yourself', s: 'The app does not send a message to the driver or the provider.' },
          { icon: 'fa-triangle-exclamation', b: 'Old papers', s: 'You get a warning when a licence or insurance has expired.' },
        ],
        tip: 'Write down the driver name, phone and vehicle number, so you can help the guest if something goes wrong.',
      },
    },
    {
      label: 'Reports', icon: 'fa-chart-column', perm: ['hotel_reports'], group: 'Reports', title: 'See how the hotel is doing',
      lead: 'Pick a report, choose the dates and read the answer. You cannot break anything here.',
      mock: () => reportScreen() + reportList(),
      items: [
        { id: 'rb-hotel-reports', icon: 'fa-chart-column', name: 'Reports', what: 'Rooms sold, income, payments, bookings, discounts, commission, where your guests booked, and items you bought or lost.',
          how: ['Click Reports and choose one on top.', 'Choose the dates.', 'Click Download to save it as PDF or CSV.'], next: 'The numbers update by themselves about every minute.' },
        { id: 'rb-hotel-refresh', icon: 'fa-arrows-rotate', group: 'Data', name: 'Refresh', what: 'Loads the open hotel page again.',
          how: ['Click Refresh when another person changed something and you do not see it yet.'], next: 'The page and the red numbers show the newest data.' },
      ],
      aside: {
        icon: 'fa-lightbulb', title: 'Why are the numbers different?', lead: 'Hotel reports and the Sales tab count on different days.',
        points: [
          { icon: 'fa-moon', b: 'Hotel reports', s: 'Count the room price on each night of the stay.' },
          { icon: 'fa-receipt', b: 'Sales tab', s: 'Counts the whole bill on the day of check-out.' },
          { icon: 'fa-money-bill', b: 'Payments report', s: 'Counts money on the day it was taken.' },
        ],
        tip: 'You are ready! Need this again? Click the round ? button on the right of the hotel tabs.',
      },
    },
  ];

  const can = perm => !perm || [].concat(perm).some(p => hasMemberPerm(p));

  return {
    title: 'Hotel Guide',
    brandIcon: 'fa-hotel',
    /** Only what this person can open: a cleaner does not need to read about bills. */
    get steps() {
      return STEPS.filter(s => can(s.perm)).map(s => ({ ...s, fold: true, items: s.items?.filter(it => can(it.perm)) }));
    },
  };
})();
