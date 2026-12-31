'use strict';

// Hotel > Tours & Taxi: outside services booked for guests, the list of services, and the companies
// with what they and the hotel owe each other. One window for all of it. The booking window shows
// the steps to book a taxi inside itself: pickIn().
// Server side: Modules/Hotel TourApiController. Load after hotel-bookings.js.
window.HotelTours = (() => {
  const Pager = window.HotelPager;
  const { errorOf, plural, today, niceDate, twoLines } = window.HotelTab;
  const { METHODS } = window.HotelBookings;
  const KINDS = { taxi: ['Taxi', 'fa-taxi'], tour: ['Tour', 'fa-map-location-dot'], other: ['Other', 'fa-ticket'] };
  const PAY = { room: ['On the room bill', 'The hotel takes the money'], direct: ['To the provider', 'The guest pays the provider'] };
  const PARTS = {
    bookings:  { add: 'Book for Guest', load: loadBookings, hint: 'Book a taxi or tour for a guest' },
    services:  { add: 'Add Service',    load: loadServices, hint: 'Add a taxi or tour you offer' },
    companies: { add: 'Add Provider',   load: loadCompanies, hint: 'Add who drives or guides your guests' },
  };
  const DAY = { weekday: 'short', day: 'numeric', month: 'short' };
  const st = { part: 'bookings', view: 'booked', q: '', page: 1, companyPage: 1, rows: [], services: [], names: [], companies: [], seq: 0 };
  /** The window that the steps are drawn in: this one, or the booking window. */
  const hostOf = (id, act) => ({ win: $(`#${id}-window`), title: $(`#${id}-title`), form: $(`#${id}-form`), footer: $(`#${id}-footer`), err: $(`#${id}-err`) });
  const OWN = hostOf('hto'), BOOKING = hostOf('hbk');
  let host = OWN;
  const list = $('#hto-list');
  let w = null; // the open window: { step, tour, booking, service, guests, draft, item, company, side, direction, onClose, embed: see pickIn() }
  let busy = false;
  let guestTimer = null, guestSeq = 0;

  const r2 = v => Math.round((Number(v) || 0) * 100) / 100;
  const val = id => $(id)?.value.trim() ?? '';
  const iconOf = kind => (KINDS[kind] || KINDS.other)[1];
  const timeText = t => t ? new Date(`2000-01-01T${t}`).toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' }) : '';
  const whenOf = t => [niceDate(t.service_date, DAY), timeText(t.service_time)].filter(Boolean).join(', ');
  const placeOf = b => b.rooms ? `Room ${b.rooms}` : `Arrives ${niceDate(b.check_in, { day: 'numeric', month: 'short' })}`;
  const ruleText = s => s.commission_type === 'percent' ? `${r2(s.commission_value)}%` : `${formatMoney(s.commission_value)}${s.charge_per === 'person' ? ' per person' : ''}`;
  const balanceText = b => b > 0 ? 'You owe the provider' : b < 0 ? 'The provider owes you' : 'Nothing to pay';
  /** The server works it out the same way: HotelTour::workOutCommission(). */
  const commissionOf = (s, price, people) => r2(Math.min(price, s.commission_type === 'percent' ? price * s.commission_value / 100 : s.commission_value * (s.charge_per === 'person' ? people : 1)));

  // ── Safety of a company: s is { status, licence_expires_on, insurance_expires_on } ──
  const STATUSES = { approved: 'Approved', unchecked: 'Not checked', blocked: 'Blocked' };
  const PAPERS = ['licence', 'insurance'];
  const daysTo = date => Math.round((new Date(date) - new Date(today())) / 864e5);

  /** One label for the lists: the worst thing first. */
  function safetyLabel(s) {
    if (s.status === 'blocked') return ['ooo', 'Blocked'];
    const dates = PAPERS.map(name => [name, s[`${name}_expires_on`]]);
    const soonest = dates.filter(([, d]) => d).sort((a, b) => a[1].localeCompare(b[1]))[0];
    const left = soonest ? daysTo(soonest[1]) : null;
    const word = soonest && soonest[0][0].toUpperCase() + soonest[0].slice(1);
    if (soonest && left < 0) return ['ooo', `${word} expired`];
    if (soonest && left <= 30) return ['dirty', left ? `${word} expires in ${plural(left, 'day')}` : `${word} expires today`];
    if (s.status === 'unchecked') return ['past', 'Not checked'];
    return dates.some(([, d]) => !d) ? ['dirty', 'Papers missing'] : ['ready', 'Approved'];
  }

  /** What to tell the staff before a guest goes on this date. Only a warning: they can still book. */
  function warnings(s, date) {
    const out = [];
    if (s.status === 'blocked') out.push([true, 'This provider is blocked.']);
    if (s.status === 'unchecked') out.push([false, 'This provider is not checked yet.']);
    PAPERS.forEach(name => {
      const until = s[`${name}_expires_on`];
      if (!until) out.push([false, `No ${name} expiry date is saved for this provider.`]);
      else if (until < today()) out.push([true, `The provider's ${name} expired on ${niceDate(until)}.`]);
      else if (until < date) out.push([true, `The provider's ${name} expires on ${niceDate(until)}, before this trip.`]);
    });
    return out;
  }
  const warnHtml = list => list.length ? `<div class="hto-warn${list.some(([bad]) => bad) ? ' is-bad' : ''}" role="status"><i class="fa fa-triangle-exclamation"></i><div>${list.map(([, text]) => `<div>${escHtml(text)}</div>`).join('')}</div></div>` : '';

  // ── Lists ───────────────────────────────────────────────────────────────
  const emptyHtml = (icon, title, text) => `<div class="finance-empty"><div class="finance-empty-icon"><i class="fa ${icon}"></i></div><p>${title}</p><span>${text}</span></div>`;

  /** Get a list; null when it failed (the reason is on screen) or another list was opened meanwhile. */
  async function fetchList(task) {
    const seq = ++st.seq;
    const res = await task().catch(() => ({ status: 0 }));
    if (seq !== st.seq) return null;
    if (res.status === 200) return res.body;
    Pager.paint($('#hto-pager'), null);
    list.innerHTML = `<div class="finance-empty"><div class="finance-empty-icon"><i class="fa fa-triangle-exclamation"></i></div>
      <p>${escHtml(errorOf(res, 'Could not load this list'))}</p><button type="button" class="htl-btn" data-retry>Try again</button></div>`;
    return null;
  }

  async function loadBookings() {
    const body = await fetchList(() => API.hotelTours({ view: st.view, q: st.q, page: st.page, per_page: Pager.size() }));
    if (!body) return;
    st.page = body.meta.current_page;
    st.rows = body.data;
    $$('#hto-tabs .rst-status-tab').forEach(b => {
      b.classList.toggle('active', b.dataset.view === st.view);
      b.querySelector('.rst-tab-cnt').textContent = body.meta.counts[b.dataset.view] || '';
    });
    Pager.paint($('#hto-pager'), body.meta, ['booking', 'bookings']);
    if (!st.rows.length) {
      const [title, text] = st.q ? ['Nothing found', 'Try another guest, room, service or provider.']
        : st.view === 'booked' ? ['No tours or taxis booked', 'Click Book for Guest to book one.'] : ['Nothing here yet', 'Tours and taxis appear here when there are any.'];
      list.innerHTML = emptyHtml('fa-taxi', title, text);
      return;
    }
    const cell = (label, main, small = '', cls = '') => `<td class="${cls}" data-label="${label}"><div>${twoLines(main, small)}</div></td>`;
    list.innerHTML = `<div class="htl-rooms"><table class="htl-table hhk-table hbk-table"><thead><tr>${['Guest', 'Service', 'When', 'Status', 'Pickup', 'Paid'].map(h => `<th>${h}</th>`).join('')}<th class="num">Price</th><th class="num">Commission</th></tr></thead>
      <tbody>${st.rows.map(t => {
        const [tone, words] = stage(t);
        return `<tr data-id="${t.id}" tabindex="0"><td class="htl-col-room hbk-col-guest"><div><span>${twoLines(t.booking.name, placeOf(t.booking))}</span></div></td>
          ${cell('Service', t.name, t.company)}${cell('When', niceDate(t.service_date, DAY), timeText(t.service_time), 'hbk-col-stay')}
          <td class="hhk-col-status"><span class="htl-pill is-${tone}">${words}</span></td>
          ${cell('Pickup', t.pickup || '-', [t.driver, t.vehicle_number].filter(Boolean).join(' · '), 'hbk-col-rooms')}${cell('Paid', PAY[t.pay_by][0])}
          ${cell('Price', formatMoney(t.price), '', 'num')}${cell('Commission', formatMoney(t.commission), '', 'num')}</tr>`;
      }).join('')}</tbody></table></div>`;
  }

  function stage(t) {
    if (t.status === 'done') return ['ready', 'Done'];
    if (t.status === 'cancelled') return ['called-off', 'Cancelled'];
    return t.service_date < today() ? ['dirty', 'Not marked done'] : ['next', t.service_date === today() ? 'Today' : 'Booked'];
  }

  const cardRow = (label, value) => `<div class="htl-card-row"><span>${escHtml(label)}</span><b>${escHtml(value)}</b></div>`;
  const cardPill = (label, [tone, words]) => `<div class="htl-card-row"><span>${label}</span><span class="htl-pill is-${tone}">${escHtml(words)}</span></div>`;
  const cardHtml = (id, icon, name, sub, rows, acts) => `<div class="htl-card" data-id="${id}" role="button" tabindex="0"><div class="htl-card-top"><span class="htl-card-ico"><i class="fa ${icon}"></i></span>
    <div class="htl-info"><div class="htl-card-name" title="${escAttr(name)}">${escHtml(name)}</div><div class="htl-card-sub">${escHtml(sub)}</div></div>${acts}</div><div class="htl-card-group">${rows}</div></div>`;
  const deleteBtn = name => `<button type="button" class="htl-btn is-icon is-danger" data-delete title="Delete" aria-label="Delete ${escAttr(name)}"><i class="fa fa-trash"></i></button>`;

  async function loadServices() {
    const body = await fetchList(() => API.hotelTourServices());
    if (!body) return;
    Object.assign(st, { services: body.data.services, names: body.data.companies });
    Pager.paint($('#hto-pager'), Pager.all(st.services.length), ['service', 'services'], { fixed: true });
    list.innerHTML = st.services.length ? `<div class="htl-cards">${st.services.map(s => cardHtml(s.id, iconOf(s.kind), s.name, s.company,
      cardRow('Guest price', `${formatMoney(s.price)}${s.charge_per === 'person' ? ' per person' : ''}`) + cardRow('Commission', ruleText(s)) + (s.safety.status === 'blocked' ? cardPill('Provider', safetyLabel(s.safety)) : ''), deleteBtn(s.name))).join('')}</div>`
      : emptyHtml('fa-taxi', 'No services yet', 'Add what you book for guests, such as an airport taxi or a city tour.');
  }

  async function loadCompanies() {
    const body = await fetchList(() => API.hotelTourCompanies());
    if (!body) return;
    st.companies = body.data;
    renderCompanies();
  }

  function renderCompanies() {
    const { rows, meta } = Pager.slice(st.companies, st.companyPage);
    st.companyPage = meta.current_page;
    Pager.paint($('#hto-pager'), meta, ['provider', 'providers']);
    list.innerHTML = rows.length ? `<p class="htl-hint">Businesses that serve your guests, like taxis and tours. You pay them.</p><div class="htl-cards">${rows.map(c => cardHtml(c.id, 'fa-handshake', c.name, c.phone || 'No phone number',
      cardPill('Safety', safetyLabel(c)) + cardRow('Services', String(c.services)) + cardRow(balanceText(c.balance), formatMoney(Math.abs(c.balance))), deleteBtn(c.name))).join('')}</div>`
      : emptyHtml('fa-handshake', 'No service providers yet', 'Click Add Provider to add who drives or guides your guests.');
  }

  function paintPart() {
    $$('#hto-seg [data-part]').forEach(b => { b.classList.toggle('active', b.dataset.part === st.part); b.setAttribute('aria-pressed', b.dataset.part === st.part); });
    const bookings = st.part === 'bookings';
    $('#hto-search-wrap').style.display = $('#hto-tabs').style.display = bookings ? '' : 'none';
    $('#hto-add').style.display = PARTS[st.part].add ? '' : 'none';
    $('#hto-add-label').textContent = PARTS[st.part].add;
    $('#hto-add').title = PARTS[st.part].hint;
  }

  function load() {
    paintPart();
    if (!list.innerHTML) list.innerHTML = '<div class="finance-loading"><i class="fa fa-spinner fa-spin"></i> Loading...</div>';
    PARTS[st.part].load();
  }

  function show(part) {
    if (part !== st.part) { list.innerHTML = ''; Pager.paint($('#hto-pager'), null); }
    st.part = part;
    load();
  }

  function reset() {
    Object.assign(st, { part: 'bookings', view: 'booked', q: '', page: 1, companyPage: 1, rows: [], services: [], names: [], companies: [] });
    st.seq++;
    $('#hto-search').value = '';
    list.innerHTML = '';
  }

  // ── Window parts ────────────────────────────────────────────────────────
  const btn = (act, text, cls = 'po-btn-ghost', off = false) => `<button type="button" class="${cls}" data-act="${act}"${off ? ' disabled' : ''}>${text}</button>`;
  const main = (act, text, off) => btn(act, text, 'po-btn-primary', off);
  const danger = (act, text) => btn(act, text, 'po-btn-ghost hbk-danger hen-left');
  const req = label => `<span>${label} <span class="mac-required">*</span></span>`;
  const row = (label, value, cls = '') => `<div class="hbk-sum-row ${cls}"><span>${escHtml(label)}</span><b>${escHtml(value)}</b></div>`;
  const rowIf = (label, value) => value ? row(label, value) : '';
  const top = (icon, name, big, small) => `<div class="hbk-sum-top"><span class="htl-card-ico"><i class="fa ${icon}"></i></span><div class="hbk-sum-name">${escHtml(name)}</div>
    ${big ? `<div class="hbk-sum-price">${escHtml(big)}</div>` : ''}${small ? `<div class="hbl-sub">${escHtml(small)}</div>` : ''}</div>`;
  const field = (label, id, attrs, value = '', full = false) => `<label class="mac-field${full ? ' rst-pow-full' : ''}">${label}<input class="po-field-input" id="${id}" ${attrs} value="${escAttr(value ?? '')}"></label>`;
  const select = (label, id, options, value) => `<div class="mac-field"><label for="${id}">${label}</label><select class="po-field-input" id="${id}">${Object.entries(options).map(([k, v]) => `<option value="${k}"${k === value ? ' selected' : ''}>${escHtml(v)}</option>`).join('')}</select></div>`;
  const money = 'type="number" min="0" step="0.01" placeholder="0.00" data-wheel-blur';
  /** A line to choose, with a check mark. */
  const pick = (key, id, on, name, small, right = '', rightSmall = '', off = false) => `<button type="button"${off ? ' disabled' : ''} class="hbk-pack hen-gap${on ? ' is-on' : ''}" role="radio" aria-checked="${on}" data-${key}="${id}"><i class="fa ${on ? 'fa-circle-check' : 'fa-circle'}"></i>
    <span class="htl-info"><b>${escHtml(name)}</b><small>${escHtml(small)}</small></span>${right ? `<span class="hen-price"><b>${escHtml(right)}</b><small>${escHtml(rightSmall)}</small></span>` : ''}</button>`;
  const segment = (key, options, value, label) => `<div class="htl-seg hbl-seg" role="group" aria-label="${label}">${Object.entries(options).map(([k, v]) => `<button type="button" class="htl-seg-btn${k === value ? ' active' : ''}" aria-pressed="${k === value}" data-${key}="${k}">${v}</button>`).join('')}</div>`;

  const guestsHtml = () => w.guests.length ? w.guests.map(b => pick('guest', b.id, b.id === w.booking?.id, b.name, [b.reference, b.phone].filter(Boolean).join(' · '), placeOf(b), b.status === 'checked_in' ? 'In house' : 'Coming')).join('')
    : '<p class="htl-hint hen-none">No guests found. Only guests in the hotel and coming guests are here.</p>';

  // ── Steps ───────────────────────────────────────────────────────────────
  const STEPS = {
    guest: {
      title: () => 'Choose the Guest', size: 'is-booking', focus: '#hto-guest-q',
      html: () => `<label class="mac-field">Search<input type="text" class="po-field-input" id="hto-guest-q" maxlength="120" autocomplete="off" placeholder="Guest, room, phone or booking number" value="${escAttr(w.q)}"></label>
        <div class="hen-gaps hto-picks" id="hto-guests" role="radiogroup" aria-label="Guests">${guestsHtml()}</div>`,
      footer: () => (hasMemberPerm('hotel_bookings') ? btn('new-booking', 'New hotel booking', 'po-btn-ghost hen-left') : '') + btn('close', 'Cancel') + main('to-service', 'Continue', !w.booking),
    },

    service: {
      title: () => 'Choose the Service', size: 'is-booking',
      html: () => `<div class="hen-gaps hto-picks" role="radiogroup" aria-label="Services">${st.services.map(s => pick('service', s.id, s.id === w.service?.id, s.name, s.safety.status === 'blocked' ? `${s.company} · Blocked` : s.company, formatMoney(s.price), s.charge_per === 'person' ? 'per person' : 'per trip', s.safety.status === 'blocked')).join('')}</div>`,
      footer: () => btn(w.embed ? 'leave' : 'to-guest', 'Back') + main('to-details', 'Continue', !w.service),
    },

    details: {
      title: () => w.embed ? 'Taxi or Tour' : w.tour ? 'Edit Booking' : 'Book for Guest', size: 'is-booking',
      html: () => {
        const d = w.draft, s = w.service;
        return `${top(iconOf(s.kind), s.name, '', `${w.booking.name} · ${placeOf(w.booking)} · ${s.company}`)}
          <div id="hto-warn"></div>
          <div class="hbk-cols"><div class="rst-pow-grid hms-fields">
            ${field(req('Date'), 'hto-date', 'type="date"', d.service_date)}${field('Time', 'hto-time', 'type="time"', d.service_time)}
            ${field('Pickup place', 'hto-pickup', 'type="text" maxlength="150" placeholder="Hotel lobby, airport..."', d.pickup, true)}
            ${field('Driver name', 'hto-driver', 'type="text" maxlength="200"', d.driver)}${field('Driver phone', 'hto-driver-phone', 'type="tel" maxlength="40"', d.driver_phone)}
            ${field('Vehicle number', 'hto-vehicle', 'type="text" maxlength="40"', d.vehicle_number)}${field('Notes', 'hto-notes', 'type="text" maxlength="500" placeholder="Optional"', d.notes)}</div>
          <div><div class="hbk-head">How the guest pays</div><div class="hbk-packs" role="radiogroup" aria-label="How the guest pays">${Object.entries(PAY).map(([k, [name, text]]) => `<button type="button" class="hbk-pack${k === d.pay_by ? ' is-on' : ''}" role="radio" aria-checked="${k === d.pay_by}" data-pay="${k}">
              <i class="fa ${k === d.pay_by ? 'fa-circle-check' : 'fa-circle'}"></i><b>${name}</b><small title="${text}">${text}</small></button>`).join('')}</div>
            <div class="rst-pow-grid hms-fields">${field(req('People'), 'hto-people', 'type="number" min="1" max="500" step="1" data-wheel-blur', d.people)}${field(req('Price for all'), 'hto-price', money, d.price)}</div>
            <div class="hbk-group">${row(`Commission (${ruleText(s)})`, '', 'hto-com')}${row('For the provider', '', 'hto-rest')}</div>
            <p class="htl-hint" id="hto-pay-note"></p></div></div>`;
      },
      live: () => {
        const price = Number(val('#hto-price')) || 0, com = commissionOf(w.service, price, Number(val('#hto-people')) || 1);
        host.form.querySelector('.hto-com b').textContent = formatMoney(com);
        host.form.querySelector('.hto-rest b').textContent = formatMoney(r2(price - com));
        $('#hto-warn').innerHTML = warnHtml(warnings(w.service.safety, val('#hto-date') || today()));
        $('#hto-pay-note').textContent = w.draft.pay_by === 'room' ? 'Added to the guest\'s bill, without service charge, tax or discount.' : 'Not on the guest\'s bill. The provider owes you the commission.';
      },
      footer: () => (w.tour ? btn('to-view', 'Back') : btn('to-service', 'Back')) + main('save', w.embed?.saveText || (w.tour ? 'Save' : 'Book')),
    },

    view: {
      title: () => 'Tour or Taxi', size: 'is-booking',
      html: () => {
        const t = w.tour;
        return `${top(iconOf(t.kind), t.name, formatMoney(t.price), t.company)}
          <div class="hbk-cols"><div><div class="hbk-group">${row('Status', stage(t)[1])}${rowIf('Reason', t.cancel_reason)}${row('Guest', t.booking.name)}${rowIf('Phone', t.booking.phone)}${row(t.booking.rooms ? 'Room' : 'Booking', t.booking.rooms || t.booking.reference)}</div>
          <div class="hbk-group">${row('Paid', PAY[t.pay_by][0])}${row('Commission', formatMoney(t.commission))}${rowIf('Booked by', t.by)}</div></div>
          <div class="hbk-group">${row('When', whenOf(t))}${row('People', String(t.people))}${rowIf('Pickup', t.pickup)}${rowIf('Driver', t.driver)}${rowIf('Driver phone', t.driver_phone)}${rowIf('Vehicle', t.vehicle_number)}${rowIf('Provider phone', t.company_phone)}${rowIf('Emergency phone', t.safety.emergency_phone)}${rowIf('Notes', t.notes)}</div></div>`;
      },
      footer: () => w.tour.status === 'cancelled' ? main('close', 'Close')
        : w.tour.status === 'done' ? btn('undo', 'Not done') + main('close', 'Close')
        : danger('to-cancel', 'Cancel booking') + btn('edit', 'Edit') + main('done', 'Mark as done', w.tour.service_date > today()),
    },

    cancel: {
      title: () => 'Cancel Booking', size: 'is-booking', focus: '#hto-reason',
      html: () => `${top(iconOf(w.tour.kind), w.tour.name, formatMoney(w.tour.price), `${w.tour.booking.name} · ${whenOf(w.tour)}`)}
        <label class="mac-field">${req('Reason')}<input type="text" class="po-field-input" id="hto-reason" maxlength="200"></label>
        <div class="htl-chips hbl-chips">${['Guest changed plans', 'Provider cancelled', 'Bad weather', 'Entered by mistake'].map(r => `<button type="button" class="htl-chip" data-reason="${r}">${r}</button>`).join('')}</div>
        <p class="htl-hint">${w.tour.pay_by === 'room' ? 'It is taken off the guest\'s bill. ' : ''}Tell the provider yourself.</p>`,
      footer: () => btn('to-view', 'Back') + main('save-cancel', 'Cancel booking'),
    },

    service_form: {
      title: () => w.item ? 'Edit Service' : 'Add Service', size: 'is-booking', focus: '#hto-s-name',
      html: () => {
        const s = w.item || { kind: 'taxi', charge_per: 'trip', commission_type: 'percent' };
        return `<div class="hbk-cols"><div class="rst-pow-grid hms-fields">${field(req('Name'), 'hto-s-name', 'type="text" maxlength="80" placeholder="e.g. Airport taxi"', s.name, true)}
          ${select('Type', 'hto-s-kind', Object.fromEntries(Object.entries(KINDS).map(([k, [name]]) => [k, name])), s.kind)}
          ${field(req('Service provider'), 'hto-s-company', 'type="text" maxlength="100" list="hto-s-names" autocomplete="off" placeholder="Choose or type a new one"', s.company)}<datalist id="hto-s-names">${st.names.map(n => `<option value="${escAttr(n)}">`).join('')}</datalist></div>
          <div class="rst-pow-grid hms-fields">${field(req('Guest price'), 'hto-s-price', money, s.price)}${select('Price is for', 'hto-s-per', { trip: 'The whole trip', person: 'Each person' }, s.charge_per)}
          ${field(req('Commission'), 'hto-s-com', money, s.commission_value)}${select('Commission is', 'hto-s-type', { percent: 'Percent of the price', amount: 'Fixed amount' }, s.commission_type)}</div></div>
          ${w.item ? '<p class="htl-hint">What is already booked keeps its price and commission.</p>' : ''}`;
      },
      footer: () => btn('close', 'Cancel') + main('save-service', 'Save'),
    },

    company: {
      title: () => w.company.name, size: 'is-booking',
      html: () => {
        const c = w.company, day = d => d ? niceDate(d) : 'Not added';
        const head = `${top('fa-handshake', c.name, formatMoney(Math.abs(c.balance)), balanceText(c.balance))}${segment('side', { details: 'Details', money: 'Balance and payments' }, w.side, 'Service provider')}`;
        if (w.side === 'details') {
          return `${head}${warnHtml(warnings(c, today()))}
            <div class="hbk-cols"><div><div class="hbk-head">Contact</div><div class="hbk-group">${row('Phone', c.phone || 'Not added')}${row('Emergency phone', c.emergency_phone || 'Not added')}${rowIf('Contact person', c.contact_person)}${rowIf('WhatsApp', c.whatsapp)}${rowIf('Email', c.email)}${rowIf('Address', c.address)}${rowIf('Bank details', c.bank_details)}</div></div>
            <div><div class="hbk-head">Safety</div><div class="hbk-group">${row('Status', STATUSES[c.status])}${rowIf('Business registration', c.registration_number)}${rowIf('Tourism licence', c.licence_number)}${row('Licence expires', day(c.licence_expires_on))}${rowIf('Insurance company', c.insurance_company)}${rowIf('Policy number', c.insurance_number)}${row('Insurance expires', day(c.insurance_expires_on))}${rowIf('Notes', c.notes)}</div></div></div>`;
        }
        return `${head}
          <div class="hbk-cols"><div><div class="hbk-head">Balance</div><div class="hbk-group">${row('Provider\'s part of room bills', formatMoney(c.to_pay))}${row('Paid to the provider', `- ${formatMoney(c.paid)}`)}${row('Commission from guests who paid the provider', `- ${formatMoney(c.to_get)}`)}${row('Commission received', formatMoney(c.received))}
            ${row(balanceText(c.balance), formatMoney(Math.abs(c.balance)), 'is-strong')}</div>
          <p class="htl-hint">Only tours and taxis marked as done count.</p></div>
          <div><div class="hbk-head">Payments</div>${c.payments.length ? `<div class="hbk-group">${c.payments.map(p => `<div class="hbk-sum-row hbl-charge"><div class="htl-info"><div>${p.amount > 0 ? 'Paid to the provider' : 'Commission received'} (${METHODS[p.method] || 'Other'})</div>
            <small>${escHtml([p.note, p.by, p.at && new Date(p.at).toLocaleString('en-GB', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })].filter(Boolean).join(' · '))}</small></div><b>${escHtml(formatMoney(Math.abs(p.amount)))}</b></div>`).join('')}</div>${c.payments_meta.last_page > 1 ? `<div class="htl-pager" id="hto-payments-pager">${Pager.html(c.payments_meta, ['payment', 'payments'], { fixed: true })}</div>` : ''}` : '<p class="htl-hint">No payments yet.</p>'}</div></div>`;
      },
      footer: () => btn('to-company-form', 'Edit') + btn('close', 'Close') + main('to-pay', 'Record payment'),
    },

    company_form: {
      title: () => w.company ? 'Edit Provider' : 'Add Provider', size: 'is-booking', focus: '#hto-c-name',
      html: () => {
        const c = w.company || { status: 'unchecked' };
        const text = (label, key, max, full = false, type = 'text') => field(label, `hto-c-${key}`, `type="${type}" maxlength="${max}" data-company="${key}"`, c[key], full);
        const date = (label, key) => field(label, `hto-c-${key}`, `type="date" data-company="${key}"`, c[key]);
        return `<div class="hbk-cols"><div><div class="hbk-head">Contact</div><div class="rst-pow-grid hms-fields">
            ${text(req('Name'), 'name', 100)}${text(req('Phone number'), 'phone', 40, false, 'tel')}
            ${text('24-hour emergency phone', 'emergency_phone', 40, false, 'tel')}${text('WhatsApp', 'whatsapp', 40, false, 'tel')}
            ${text('Contact person', 'contact_person', 100)}${text('Email', 'email', 150, false, 'email')}
            ${text('Address', 'address', 255, true)}${text('Bank details', 'bank_details', 500, true)}</div></div>
          <div><div class="hbk-head">Safety</div><div class="rst-pow-grid hms-fields">
            ${select('Status', 'hto-c-status', STATUSES, c.status)}${text('Business registration number', 'registration_number', 60)}
            ${text('Tourism licence number', 'licence_number', 60)}${date('Licence expires on', 'licence_expires_on')}
            ${text('Insurance company', 'insurance_company', 100, true)}
            ${text('Policy number', 'insurance_number', 60)}${date('Insurance expires on', 'insurance_expires_on')}
            ${text('Notes', 'notes', 500, true)}</div></div></div>
          <p class="htl-hint">A blocked provider cannot be booked for guests. What is already booked stays.</p>`;
      },
      footer: () => (w.company ? btn('to-company', 'Back') : btn('close', 'Cancel')) + main('save-company', 'Save'),
    },

    pay: {
      title: () => 'Record Payment', size: 'is-booking', focus: '#hto-p-amount',
      html: () => {
        const c = w.company, owed = w.direction === 'paid' ? c.balance : -c.balance;
        return `<div class="hbk-cols"><div>${segment('direction', { paid: 'Pay provider', received: 'Get commission' }, w.direction, 'Payment')}
          <div class="hbk-group">${row('Provider', c.name)}${row(balanceText(c.balance), formatMoney(Math.abs(c.balance)), 'is-strong')}</div></div>
          <div><div class="rst-pow-grid">${field(req('Amount'), 'hto-p-amount', money, owed > 0 ? owed.toFixed(2) : '')}${select('Paid by', 'hto-p-method', METHODS, 'cash')}
          ${field('Note', 'hto-p-note', 'type="text" maxlength="200" placeholder="Optional"', '', true)}</div>
          <p class="htl-hint">Cash ${w.direction === 'paid' ? 'comes out of' : 'goes into'} today's cash drawer.</p></div></div>`;
      },
      footer: () => btn('to-company', 'Back') + main('save-pay', 'Save payment'),
    },
  };

  function draw(step, slide = '') {
    const s = STEPS[step];
    const change = () => {
      w.step = step;
      const zoomed = host.win.classList.contains('mac-zoomed'); // the booking window can be full screen
      host.win.className = `mac-window rst-pow-window hbk-window hto-host ${s.size || ''}${zoomed ? ' mac-zoomed' : ''}`;
      host.title.textContent = s.title();
      const box = host.form;
      box.className = '';
      box.innerHTML = s.html();
      window.HotelTab.pickers(box);
      void box.offsetWidth; // restart the slide
      box.className = slide;
      host.footer.innerHTML = s.footer();
      s.live?.();
      showError('');
    };
    if (slide) { macGlideSize(host.win, change); host.win.querySelector('.mac-scroll').scrollTop = 0; } else change();
    if (s.focus) setTimeout(() => $(s.focus)?.focus({ preventScroll: true }), 60);
  }
  const next = step => draw(step, 'htl-slide-next');
  const back = step => draw(step, 'htl-slide-back');

  function showError(msg) {
    const el = host.err;
    el.textContent = msg || '';
    el.style.display = msg ? '' : 'none';
    if (msg) el.scrollIntoView({ block: 'nearest' });
  }

  function openWin(data, step) {
    if (BOOKING.win.classList.contains('hto-host')) BOOKING.form.innerHTML = ''; // closed in the middle of a step: its fields have the same ids
    host = OWN;
    w = data;
    draw(step);
    _rstPoWinShow($('#hto-modal'));
  }

  function close() {
    if (busy) return;
    clearTimeout(guestTimer);
    guestSeq++;
    _rstPoWinHide($('#hto-modal'));
    const done = w.onClose;
    w.onClose = null;
    done?.();
  }

  /**
   * Choose and fill in a taxi or tour inside the booking window.
   *
   * @param {object} o guest: { name, guests, check_in, rooms }, item: { service, draft } to change one,
   *   saveText, onSave(item, body, button): resolves '' or what is wrong, onLeave(): Back from the first step
   */
  function pickIn({ guest, item = null, saveText, onSave, onLeave }) {
    OWN.form.innerHTML = ''; // its fields have the same ids
    host = BOOKING;
    w = { booking: guest, service: item && (st.services.find(s => s.id === item.service.id) || null), draft: item ? { ...item.draft } : null, tour: null, embed: { saveText, onSave, onLeave } };
    next(w.service && item ? 'details' : 'service');
  }

  /** The services to choose from. The answer of the server. */
  async function fetchServices() {
    const res = await API.hotelTourServices();
    if (res.status === 200) Object.assign(st, { services: res.body.data.services, names: res.body.data.companies });
    return res;
  }

  /** The same for the booking window: '' or what is wrong. */
  async function ready() {
    const res = await fetchServices().catch(() => ({ status: 0 }));
    return res.status !== 200 ? errorOf(res, 'Could not load the services. Try again.')
      : st.services.length ? '' : 'There are no services yet. Add one first in Tours & Taxi, under Services.';
  }

  /** The tour window with this guest chosen already. */
  async function bookFor(guest, onClose) {
    const problem = await ready();
    if (problem) { toast(problem, 'error'); onClose?.(); return; }
    openWin({ q: guest.reference, guests: [guest], booking: guest, service: null, tour: null, draft: null, onClose }, 'service');
  }

  /** One that is booked already, from the booking window. */
  const openTour = (tour, onClose) => openWin({ tour, onClose }, 'view');

  /** No room booked yet: book it first, then come back here with that guest. */
  function newBooking() {
    if (busy) return;
    w.onClose = null;
    close();
    setTimeout(() => window.HotelBookings.create({ thenTour: true }), 200);
  }

  /** Run a request with a spinner in the clicked button and the window locked. The data, or null when it failed. */
  async function send(button, text, task, failed = showError) {
    if (busy) return null;
    busy = true;
    const icon = button?.querySelector('i.fa'), was = icon?.className;
    const restore = button && !icon ? _rstPoBtnBusy(button, text) : null;
    if (icon) icon.className = 'fa fa-spinner fa-spin';
    let res;
    try { res = await task(); } catch { res = { status: 0 }; } finally {
      busy = false;
      restore?.();
      if (icon) icon.className = was;
    }
    if (res.status === 200 || res.status === 201) return res.body.data ?? true;
    failed(errorOf(res, 'Could not do this. Try again.'));
    return null;
  }

  // ── Booking for a guest ─────────────────────────────────────────────────
  async function create(button) {
    const data = await send(button, 'Loading...', async () => {
      const [services, guests] = await Promise.all([fetchServices(), API.hotelTourGuests('')]);
      return services.status !== 200 ? services : guests;
    }, msg => toast(msg, 'error'));
    if (!data) return;
    if (!st.services.length) {
      show('services');
      toast('Add a service first, such as an airport taxi.', 'info');
      openWin({ item: null }, 'service_form');
      return;
    }
    openWin({ q: '', guests: data, booking: null, service: null, tour: null, draft: null }, 'guest');
  }

  function searchGuests() {
    w.q = val('#hto-guest-q');
    clearTimeout(guestTimer);
    const seq = ++guestSeq;
    guestTimer = setTimeout(async () => {
      const res = await API.hotelTourGuests(w.q).catch(() => ({ status: 0 }));
      if (seq !== guestSeq || w.step !== 'guest') return;
      if (res.status !== 200) return showError(errorOf(res, 'Could not search. Try again.'));
      w.guests = res.body.data;
      if (!w.guests.some(b => b.id === w.booking?.id)) w.booking = null;
      $('#hto-guests').innerHTML = guestsHtml();
      $('#hto-footer .po-btn-primary').disabled = !w.booking;
    }, 250);
  }

  function capture() {
    if (w.step !== 'details') return;
    Object.assign(w.draft, { service_date: val('#hto-date'), service_time: val('#hto-time') || null, people: Number(val('#hto-people')), pickup: val('#hto-pickup') || null,
      driver: val('#hto-driver') || null, driver_phone: val('#hto-driver-phone') || null, vehicle_number: val('#hto-vehicle') || null, notes: val('#hto-notes') || null, price: val('#hto-price') });
  }

  /** The details of a new booking start from the service; what was typed stays when the service is the same. */
  function toDetails() {
    if (w.draft?.service !== w.service.id) {
      const people = Math.max(1, w.booking.guests), unit = w.service.price;
      w.draft = { ...w.draft, service: w.service.id, unit, typed: false, people, pay_by: w.draft?.pay_by || 'room', price: r2(unit * (w.service.charge_per === 'person' ? people : 1)),
        service_date: w.draft?.service_date || (w.booking.check_in > today() ? w.booking.check_in : today()) };
    }
    next('details');
  }

  function edit() {
    const t = w.tour;
    Object.assign(w, { booking: t.booking, service: t, draft: { ...t, unit: t.charge_per === 'person' ? t.price / t.people : t.price, typed: false } });
    next('details');
  }

  async function saveTour(button) {
    capture();
    const { service_date, service_time, people, pickup, driver, driver_phone, vehicle_number, notes, price, pay_by } = w.draft;
    if (!service_date) return showError('Choose the date.');
    if (!Number.isInteger(people) || people < 1) return showError('Enter the number of people.');
    if (price === '' || !(Number(price) >= 0)) return showError('Enter the price. Use 0 when it is free.');
    const body = { service_date, service_time, people, pickup, driver, driver_phone, vehicle_number, notes, price: Number(price), pay_by };
    if (w.embed) {
      const { embed, service, draft } = w;
      busy = true;
      let problem;
      try { problem = await embed.onSave({ service, draft: { ...draft } }, { ...body, service_id: service.id }, button); } catch { problem = 'Could not do this. Try again.'; } finally { busy = false; }
      if (problem) showError(problem);
      return;
    }
    const data = await send(button, 'Saving...', () => w.tour ? API.hotelTourUpdate(w.tour.id, body) : API.hotelTourCreate({ ...body, booking_id: w.booking.id, service_id: w.service.id }));
    if (!data) return;
    if (w.tour) { w.tour = data; back('view'); } else { close(); st.view = 'booked'; toast('Booked', 'success'); }
    load();
  }

  async function setStatus(button, status, reason = null) {
    const data = await send(button, 'Saving...', () => API.hotelTourStatus(w.tour.id, { status, reason, today: today() }));
    if (!data) return;
    w.tour = data;
    if (status === 'booked') draw('view'); else close();
    if (status !== 'booked') toast(status === 'done' ? 'Marked as done' : 'Booking cancelled', 'success');
    load();
  }

  // ── Services and companies ──────────────────────────────────────────────
  async function saveService(button) {
    const body = { name: val('#hto-s-name'), kind: val('#hto-s-kind'), company: val('#hto-s-company'), price: val('#hto-s-price'), charge_per: val('#hto-s-per'), commission_value: val('#hto-s-com'), commission_type: val('#hto-s-type') };
    const percent = body.commission_type === 'percent', com = Number(body.commission_value), price = Number(body.price);
    const problem = !body.name ? 'Enter a name for the service.' : !body.company ? 'Enter the service provider.' : body.price === '' || !(price >= 0) ? 'Enter the guest price.'
      : body.commission_value === '' || !(com >= 0) ? 'Enter the commission. Use 0 when there is none.' : percent && com > 100 ? 'The commission cannot be more than 100%.' : !percent && com > price ? 'The commission cannot be more than the price.' : '';
    if (problem) return showError(problem);
    Object.assign(body, { price, commission_value: com });
    if (!await send(button, 'Saving...', () => w.item ? API.hotelTourServiceUpdate(w.item.id, body) : API.hotelTourServiceCreate(body))) return;
    close();
    load();
  }

  async function openCompany(id, card) {
    const data = await send(card, '', () => API.hotelTourCompany(id), msg => { toast(msg, 'error'); load(); });
    if (data) openWin({ company: data, side: 'details' }, 'company');
  }

  /** Another page of the payments in the window. */
  async function pagePayments(page) {
    const { company } = w;
    if (busy || !company?.payments_meta) return;
    busy = true;
    const res = await API.hotelTourPayments(company.id, { page, per_page: company.payments_meta.per_page }).catch(() => ({ status: 0 }));
    busy = false;
    if (res.status !== 200) return showError(errorOf(res, 'Could not load the payments. Try again.'));
    Object.assign(company, { payments: res.body.data, payments_meta: res.body.meta });
    draw('company');
    $('#hto-payments-pager .is-on')?.focus({ preventScroll: true });
  }

  async function saveCompany(button) {
    const body = { status: val('#hto-c-status') };
    $$('#hto-form [data-company]').forEach(el => { body[el.dataset.company] = el.value.trim() || null; });
    if (!body.name) return showError('Enter the name.');
    if (!body.phone) return showError('Enter the phone number.');
    if ([...$$('#hto-form input[type="date"]')].some(el => el.validity.badInput)) return showError('Check the expiry dates.');
    const data = await send(button, 'Saving...', () => w.company ? API.hotelTourCompanyUpdate(w.company.id, body) : API.hotelTourCompanyCreate(body));
    if (!data) return;
    if (w.company) { Object.assign(w, { company: data, side: 'details' }); back('company'); } else { close(); toast('Provider added', 'success'); }
    load();
  }

  async function savePayment(button) {
    const amount = Number(val('#hto-p-amount'));
    if (!(amount > 0)) return showError('Enter the amount.');
    const data = await send(button, 'Saving...', () => API.hotelTourPay(w.company.id, { direction: w.direction, amount, method: val('#hto-p-method'), note: val('#hto-p-note') || null, balance: w.company.balance, today: today() }));
    if (!data) return;
    Object.assign(w, { company: data, side: 'money' });
    back('company');
    toast('Payment saved', 'success');
    load();
  }

  async function remove(item, button) {
    if (!await _rstAsk(`Delete ${item.name}?`, st.part === 'services' ? 'What is already booked stays.' : 'This cannot be undone.', 'Delete')) return;
    if (await send(button, '', () => st.part === 'services' ? API.hotelTourServiceDelete(item.id) : API.hotelTourCompanyDelete(item.id), msg => toast(msg, 'error'))) load();
  }

  const ACTS = {
    close, edit, save: saveTour, 'new-booking': newBooking, leave: () => w.embed.onLeave(), 'to-details': toDetails,
    'to-guest': () => back('guest'), 'to-view': () => back('view'), 'to-company': () => back('company'),
    'to-service': () => { const from = w.step; capture(); from === 'guest' ? next('service') : back('service'); },
    'to-cancel': () => next('cancel'), 'to-company-form': () => next('company_form'),
    'to-pay': () => { w.direction = w.company.balance < 0 ? 'received' : 'paid'; next('pay'); },
    done: b => setStatus(b, 'done'), undo: b => setStatus(b, 'booked'),
    'save-cancel': b => val('#hto-reason') ? setStatus(b, 'cancelled', val('#hto-reason')) : showError('Enter a reason.'),
    'save-service': saveService, 'save-company': saveCompany, 'save-pay': savePayment,
  };
  const act = button => { if (button && !button.disabled && !busy) ACTS[button.dataset.act](button); };

  // ── Wiring ──────────────────────────────────────────────────────────────
  $('#hto-seg').addEventListener('click', e => { const b = e.target.closest('[data-part]'); if (b) show(b.dataset.part); });
  $('#hto-tabs').addEventListener('click', e => { const b = e.target.closest('[data-view]'); if (b) { Object.assign(st, { view: b.dataset.view, page: 1 }); load(); } });
  Pager.mount($('#hto-pager'), page => {
    if (st.part === 'companies') { st.companyPage = page; renderCompanies(); } else { st.page = page; load(); }
  }, list);
  let searchTimer = null;
  $('#hto-search').addEventListener('input', e => { clearTimeout(searchTimer); searchTimer = setTimeout(() => { Object.assign(st, { q: e.target.value.trim(), page: 1 }); load(); }, 250); });
  $('#hto-add').addEventListener('click', async e => {
    const button = e.currentTarget;
    if (st.part === 'bookings') create(button);
    else if (!busy) st.part === 'companies' ? openWin({ company: null }, 'company_form') : openWin({ item: null }, 'service_form');
  });
  function openRow(target) {
    const el = target.closest('[data-id]');
    if (!el || busy) return;
    const id = Number(el.dataset.id);
    if (st.part === 'bookings') openWin({ tour: st.rows.find(t => t.id === id) }, 'view');
    else if (st.part === 'services') openWin({ item: st.services.find(s => s.id === id) }, 'service_form');
    else openCompany(id, el);
  }
  list.addEventListener('click', e => {
    if (e.target.closest('[data-retry]')) { load(); return; }
    const del = e.target.closest('[data-delete]');
    if (del) remove(st[st.part].find(x => x.id === Number(del.closest('[data-id]').dataset.id)), del);
    else openRow(e.target);
  });
  list.addEventListener('keydown', e => { if (['Enter', ' '].includes(e.key) && e.target.matches('[data-id]')) { e.preventDefault(); openRow(e.target); } });
  $('#hto-close').addEventListener('click', close);
  $('#hto-modal').addEventListener('mousedown', e => { if (e.target.id === 'hto-modal' && ['view', 'company'].includes(w.step)) close(); }); // else something typed would be lost

  /** Move the check mark without a new list, so a double click still works. */
  function mark(button) {
    button.parentElement.querySelectorAll('.hbk-pack').forEach(b => {
      const on = b === button;
      b.classList.toggle('is-on', on);
      b.setAttribute('aria-checked', on);
      b.querySelector('i').className = `fa ${on ? 'fa-circle-check' : 'fa-circle'}`;
    });
    host.footer.querySelector('.po-btn-primary').disabled = false;
  }
  Pager.mount(OWN.form, pagePayments);
  [OWN, BOOKING].forEach(h => {
    const { form, footer } = h;
    // The booking window has its own steps too: those are not ours
    const ours = () => h === host && h.win.classList.contains('hto-host');
    footer.addEventListener('click', e => act(e.target.closest('[data-act]')));
    form.addEventListener('click', e => {
      if (busy || !ours()) return;
      const hit = key => e.target.closest(`[data-${key}]`);
      if (hit('guest')) { w.booking = w.guests.find(b => b.id === Number(hit('guest').dataset.guest)); mark(hit('guest')); }
      else if (hit('service')) { w.service = st.services.find(s => s.id === Number(hit('service').dataset.service)); mark(hit('service')); }
      else if (hit('pay')) { w.draft.pay_by = hit('pay').dataset.pay; mark(hit('pay')); STEPS.details.live(); }
      else if (hit('reason')) $('#hto-reason').value = hit('reason').dataset.reason;
      else if (hit('side')) { w.side = hit('side').dataset.side; draw('company'); }
      else if (hit('direction')) { w.direction = hit('direction').dataset.direction; draw('pay'); }
    });
    form.addEventListener('dblclick', e => { if (ours() && e.target.closest('[data-guest], [data-service]')) act(footer.querySelector('.po-btn-primary')); });
    form.addEventListener('input', e => {
      if (!ours()) return;
      showError('');
      if (e.target.id === 'hto-guest-q') { searchGuests(); return; }
      if (e.target.id === 'hto-price') w.draft.typed = true;
      // More people cost more, until a price is typed by hand
      if (e.target.id === 'hto-people' && w.service.charge_per === 'person' && !w.draft.typed) $('#hto-price').value = r2(w.draft.unit * (Number(e.target.value) || 1));
      STEPS[w.step].live?.();
    });
    form.addEventListener('keydown', e => { if (ours() && e.key === 'Enter' && e.target.tagName === 'INPUT') { e.preventDefault(); act(footer.querySelector('.po-btn-primary')); } });
  });
  $('#rb-hotel-tours')?.addEventListener('click', () => window.HotelTab.go('tours'));

  /** What to know about a tour company on the day of the trip, as HTML; '' when all is fine. */
  const warn = (safety, date) => warnHtml(warnings(safety, date));

  return { load, reset, ready, warn, pickIn, bookFor, openTour, whenOf, stage };
})();
