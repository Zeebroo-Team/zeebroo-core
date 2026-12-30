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
      return `<button type="button" class="hcl-bar is-${tone}${start < 0 ? ' from-before' : ''}${end >= st.days ? ' goes-on' : ''}" data-booking="${b.id}"
        style="--left:${left};--span:${right - left};--lane:${lane}" title="${escAttr(`${text}, ${niceDate(b.check_in)} to ${niceDate(b.check_out)}`)}"><span>${escHtml(text)}</span></button>`;
    })).join('');
    const cells = dates.map((d, i) => {
      const free = type.free[i];
      const open = d >= now && free > 0;
      const special = d >= now ? type.special?.[i] ?? null : null;
      const label = `${type.name}, ${niceDate(d)}: ${free > 0 ? `${free} free` : 'full'}${special !== null ? `, special price ${formatMoney(special)}` : ''}`;
      return `<button type="button" class="hcl-cell${dayClass(d)}${free <= 0 ? ' is-full' : ''}${special !== null ? ' is-special' : ''}" data-type="${type.id}" data-date="${d}"${open ? '' : ' disabled'}
        title="${escAttr(open ? `${label}. Click to book.` : label)}" aria-label="${escAttr(label)}"><span>${free > 0 ? free : type.rooms ? 'Full' : '-'}</span></button>`;
    }).join('');
    return `<div class="hcl-row"><div class="hcl-label"><b title="${escAttr(type.name)}">${escHtml(type.name)}</b><small>${plural(type.rooms, 'room')}</small></div>
      <div class="hcl-area" style="--lanes:${lanes.length}"><div class="hcl-cells">${cells}</div>${bars}</div></div>`;
  }

  function move(from) {
    st.from = from;
    if (st.data) $('#hcl-body').classList.add('is-loading'); // keep the old grid until the new one is here
    load();
  }

  $('#hcl-prev').addEventListener('click', () => move(addDays(st.from ?? today(), -7)));
  $('#hcl-next').addEventListener('click', () => move(addDays(st.from ?? today(), 7)));
  $('#hcl-today').addEventListener('click', () => move(null));
  $('#hcl-days').addEventListener('click', e => {
    const b = e.target.closest('[data-days]');
    if (!b) return;
    st.days = Number(b.dataset.days);
    move(st.from);
  });
  $('#hcl-add').addEventListener('click', () => window.HotelBookings.create());
  $('#hcl-body').addEventListener('click', e => {
    if (e.target.closest('[data-hcl-retry]')) { load(); return; }
    const bar = e.target.closest('[data-booking]');
    if (bar) { window.HotelBookings.view(st.data.bookings.find(b => b.id === Number(bar.dataset.booking))); return; }
    const cell = e.target.closest('.hcl-cell');
    if (cell) window.HotelBookings.create({ check_in: cell.dataset.date, type: Number(cell.dataset.type) });
  });

  return { load, reset };
})();
