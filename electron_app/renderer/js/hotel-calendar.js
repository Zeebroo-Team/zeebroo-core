'use strict';

// Hotel > Calendar: free rooms per type and night, with every booking as a bar from the
// middle of its arrival day to the middle of its departure day.
// Server side: Modules/Hotel BookingApiController::calendar.
window.HotelCalendar = (() => {
  const { errorOf, plural, today, addDays, nightsBetween, niceDate } = window.HotelTab;
  const st = { from: null, days: 14, data: null, seq: 0 };

  async function load() {
    st.from ??= addDays(today(), -1); // yesterday too, for guests who leave today
    const seq = ++st.seq;
    renderHead();
    if (!st.data) $('#hcl-body').innerHTML = '<div class="finance-loading"><i class="fa fa-spinner fa-spin"></i> Loading calendar...</div>';
    const res = await API.hotelCalendar(st.from, st.days, today());
    if (seq !== st.seq) return; // moved on to other dates
    $('#hcl-body').classList.remove('is-loading');
    if (res.status !== 200) {
      st.data = null;
      $('#hcl-body').innerHTML = `<div class="finance-empty"><div class="finance-empty-icon"><i class="fa fa-triangle-exclamation"></i></div>
        <p>${escHtml(errorOf(res, 'Could not load the calendar'))}</p><button type="button" class="htl-btn" data-hcl-retry>Try again</button></div>`;
      return;
    }
    st.data = res.body.data;
    render();
  }

  function reset() {
    hideCard();
    Object.assign(st, { from: null, data: null });
    st.seq++;
  }

  function renderHead() {
    const last = addDays(st.from, st.days - 1);
    const sameYear = st.from.slice(0, 4) === last.slice(0, 4);
    $('#hcl-title').textContent = `${niceDate(st.from, { day: 'numeric', month: 'short', ...(sameYear ? {} : { year: 'numeric' }) })} - ${niceDate(last)}`;
    $$('#hcl-days button').forEach(b => {
      const on = Number(b.dataset.days) === st.days;
      b.classList.toggle('active', on);
      b.setAttribute('aria-pressed', on);
    });
  }

  function render() {
    hideCard(); // its bar is about to be replaced
    const { types, bookings } = st.data;
    if (!types.length) {
      $('#hcl-body').innerHTML = `<div class="finance-empty"><div class="finance-empty-icon"><i class="fa fa-bed"></i></div>
        <p>No rooms yet</p><span>Add your rooms in Rooms &amp; Rates. Then you can take bookings here.</span></div>`;
      return;
    }
    const now = today();
    const dates = Array.from({ length: st.days }, (_, i) => addDays(st.from, i));
    const dayClass = d => `${d === now ? ' is-today' : ''}${[0, 6].includes(new Date(`${d}T00:00:00`).getDay()) ? ' is-weekend' : ''}`;
    $('#hcl-body').innerHTML = `<div class="hcl-grid" style="--days:${st.days}">
      <div class="hcl-row hcl-head"><div class="hcl-label">Room type</div><div class="hcl-area"><div class="hcl-cells">
        ${dates.map(d => `<div class="hcl-day${dayClass(d)}"><small>${niceDate(d, { weekday: 'short' })}</small><b>${niceDate(d, { day: 'numeric' })}</b></div>`).join('')}</div></div></div>
      ${types.map(t => typeRow(t, bookings, dates, now, dayClass)).join('')}</div>`;
  }

  /** One bar per room type of a booking. After check-in it shows the room numbers, under the type of the real room. */
  function barsOf(b, typeId) {
    if (b.stays.length) {
      const names = b.stays.filter(s => s.room_type_id === typeId).map(s => s.room_name);
      return names.length ? [names.join(', ')] : [];
    }
    return b.lines.filter(l => l.room_type_id === typeId).map(l => l.rooms > 1 ? plural(l.rooms, 'room') : '');
  }

  function typeRow(type, bookings, dates, now, dayClass) {
    const lanes = []; // the day each lane is free again
    const bars = bookings.flatMap(b => barsOf(b, type.id).map(names => {
      const start = nightsBetween(st.from, b.check_in);
      const end = nightsBetween(st.from, b.until);
      if (end <= start || end + .5 <= 0) return ''; // left on the arrival day, or before the first day shown
      let lane = lanes.findIndex(free => free <= start);
      if (lane < 0) lane = lanes.length;
      lanes[lane] = end;
      const left = Math.max(0, start + .5);
      const right = Math.min(st.days, end + .5);
      const tone = b.status === 'checked_in' ? 'now' : b.status === 'checked_out' || b.check_out < now ? 'past' : 'next';
      const text = `${b.guest.name}${names ? ` · ${names}` : ''}`;
      const about = `${text}, ${plural(b.lines.reduce((n, l) => n + l.guests, 0), 'guest')}, ${niceDate(b.check_in)} to ${niceDate(b.check_out)}`;
      return `<button type="button" class="hcl-bar is-${tone}${start < 0 ? ' from-before' : ''}${end >= st.days ? ' goes-on' : ''}" data-booking="${b.id}"
        style="--left:${left};--span:${right - left};--lane:${lane}" title="${escAttr(about)}" aria-label="${escAttr(about)}"><strong class="hcl-who"><i>${escHtml(window.HotelBookings.initials(b.guest.name))}</i><span>${escHtml(text)}</span></strong><small>${plural(nightsBetween(b.check_in, b.check_out), 'night')}</small></button>`;
    })).join('');
    const cells = dates.map((d, i) => {
      const free = type.free[i];
      const open = d >= now && free > 0;
      const special = d >= now ? type.special?.[i] ?? null : null;
      const text = `${type.name}, ${niceDate(d)}: ${free > 0 ? `${free} free` : 'full'}${special !== null ? `, special price ${formatMoney(special)}` : ''}`;
      const label = escAttr(open ? `${text}. Click to book.` : text);
      return `<button type="button" class="hcl-cell${dayClass(d)}${free <= 0 ? ' is-full' : ''}${special !== null ? ' is-special' : ''}" data-type="${type.id}" data-date="${d}"${open ? '' : ' disabled'} title="${label}" aria-label="${label}"><span>${free > 0 ? free : type.rooms ? 'Full' : '-'}</span></button>`;
    }).join('');
    return `<div class="hcl-row"><div class="hcl-label"><i class="fa fa-bed"></i><div><b title="${escAttr(type.name)}">${escHtml(type.name)}</b><small>${plural(type.rooms, 'room')}</small></div></div>
      <div class="hcl-area" style="--lanes:${lanes.length}"><div class="hcl-cells">${cells}</div>${bars}</div></div>`;
  }

  // ── Small overview card while the mouse is on a booking or a free room number ──
  const tip = document.createElement('div');
  tip.className = 'hcl-tip';
  tip.setAttribute('aria-hidden', 'true'); // the bar or number has the same in its aria-label
  document.body.appendChild(tip);
  let tipBar = null, tipTimer = 0, mouseX = 0;

  function bookingCard(b) {
    const { stage, balanceOf, roomsText } = window.HotelBookings;
    const [tone, words] = stage(b), short = { weekday: 'short', day: 'numeric', month: 'short' };
    const row = (label, value, name = '') => value ? `<div class="hcl-tip-row${name}"><span>${label}</span><b>${escHtml(value)}</b></div>` : '';
    const due = balanceOf(b);
    const from = b.company?.name || b.source?.name;
    return `<div class="hcl-tip-top"><div><b>${escHtml(b.guest.name)}</b><small>${escHtml([b.reference, b.guest.phone].filter(Boolean).join(' · '))}</small></div>
        <span class="hbk-stage is-${tone}">${words}</span></div>
      <div class="hcl-tip-stay"><div><small>Arrives</small><b>${niceDate(b.check_in, short)}</b></div>
        <span>${plural(nightsBetween(b.check_in, b.check_out), 'night')}</span><div><small>Leaves</small><b>${niceDate(b.check_out, short)}</b></div></div>
      ${row(b.stays.length === 1 ? 'Room' : 'Rooms', roomsText(b))}
      ${row('Guests', String(b.lines.reduce((n, l) => n + l.guests, 0)))}
      ${row('Package', b.package_name)}
      ${row(b.company ? 'Company' : 'Booked from', from)}
      ${row('Total', formatMoney(b.bill_total))}
      ${due < 0 ? row('To give back', formatMoney(-due), ' is-due') : due > 0 ? row('To pay', formatMoney(due), ' is-due') : row('To pay', 'Nothing', ' is-paid')}
      ${b.notes ? `<p class="hcl-tip-note">${escHtml(b.notes)}</p>` : ''}`;
  }

  /** Free rooms of one type on one night. */
  function nightCard(cell) {
    const type = st.data.types.find(t => t.id === Number(cell.dataset.type)), date = cell.dataset.date;
    const i = nightsBetween(st.from, date), free = Math.max(0, type.free[i]), past = date < today();
    const special = past ? null : type.special?.[i] ?? null;
    const [tone, words] = past ? ['past', 'Past day'] : !type.rooms ? ['past', 'No rooms'] : free ? ['ready', 'Free'] : ['ooo', 'Full'];
    return `<div class="hcl-tip-top"><div><b>${escHtml(type.name)}</b><small>${niceDate(date, { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' })}</small></div>
        <span class="hbk-stage is-${tone}">${words}</span></div>
      <div class="hcl-tip-rows"><div class="hcl-tip-row"><span>Free rooms</span><b>${free} of ${type.rooms}</b></div>
      ${special !== null ? `<div class="hcl-tip-row is-special"><span>Special price</span><b>${escHtml(formatMoney(special))}</b></div>` : ''}</div>
      ${cell.disabled ? '' : '<p class="hcl-tip-note">Click to book this day</p>'}`;
  }

  /** Below a bar and above a number, so the bookings under the number stay visible. The other side when there is no space. */
  function showCard() {
    if (!tipBar?.isConnected || !st.data) return;
    const night = tipBar.matches('.hcl-cell');
    const b = night ? null : st.data.bookings.find(x => x.id === Number(tipBar.dataset.booking));
    if (!night && !b) return;
    tip.classList.toggle('is-night', night);
    tip.innerHTML = night ? nightCard(tipBar) : bookingCard(b);
    const bar = (night ? tipBar.firstElementChild : tipBar).getBoundingClientRect(), gap = 8;
    const { offsetWidth: width, offsetHeight: height } = tip;
    const fitsAbove = bar.top - gap - height >= gap;
    const above = fitsAbove && (night || bar.bottom + gap + height > window.innerHeight - gap);
    const x = (!night && mouseX || bar.left + bar.width / 2) - width / 2;
    tip.style.left = `${Math.max(gap, Math.min(x, window.innerWidth - width - gap))}px`;
    tip.style.top = `${above ? bar.top - gap - height : Math.max(gap, Math.min(bar.bottom + gap, window.innerHeight - height - gap))}px`;
    tip.classList.toggle('is-above', above);
    tip.classList.add('is-open');
  }

  function hideCard() {
    clearTimeout(tipTimer);
    tipBar = null;
    tip.classList.remove('is-open');
  }

  function pointAt(bar, x) {
    if (bar === tipBar) return;
    hideCard();
    if (!bar) return;
    tipBar = bar;
    mouseX = x;
    tipTimer = setTimeout(showCard, 180); // not while the mouse only passes over
  }

  function move(from) {
    hideCard();
    st.from = from;
    if (st.data) $('#hcl-body').classList.add('is-loading'); // keep the old grid until the new one is here
    load();
  }

  $('#hcl-prev').addEventListener('click', () => move(addDays(st.from ?? today(), -7)));
  $('#hcl-next').addEventListener('click', () => move(addDays(st.from ?? today(), 7)));
  $('#hcl-today').addEventListener('click', () => { $('#hcl-body').scrollLeft = 0; move(null); });
  $('#hcl-days').addEventListener('click', e => {
    const b = e.target.closest('[data-days]');
    if (!b) return;
    st.days = Number(b.dataset.days);
    move(st.from);
  });
  $('#hcl-add').addEventListener('click', () => window.HotelBookings.create());
  // Touch has no hover: a tap opens the booking
  $('#hcl-body').addEventListener('pointerover', e => { if (e.pointerType !== 'touch') pointAt(e.target.closest('.hcl-bar, .hcl-cell'), e.clientX); });
  $('#hcl-body').addEventListener('pointermove', e => { if (!tip.classList.contains('is-open')) mouseX = e.clientX; });
  $('#hcl-body').addEventListener('pointerleave', hideCard);
  $('#hcl-body').addEventListener('focusin', e => { if (e.target.matches(':is(.hcl-bar, .hcl-cell):focus-visible')) pointAt(e.target, 0); });
  $('#hcl-body').addEventListener('focusout', hideCard);
  $('#hcl-body').addEventListener('scroll', hideCard, { passive: true });
  document.addEventListener('keydown', e => { if (e.key === 'Escape') hideCard(); });
  $('#hcl-body').addEventListener('click', e => {
    hideCard();
    if (e.target.closest('[data-hcl-retry]')) { load(); return; }
    const bar = e.target.closest('[data-booking]');
    if (bar) { window.HotelBookings.view(st.data.bookings.find(b => b.id === Number(bar.dataset.booking))); return; }
    const cell = e.target.closest('.hcl-cell');
    if (cell) window.HotelBookings.create({ check_in: cell.dataset.date, type: Number(cell.dataset.type) });
  });

  return { load, reset };
})();
