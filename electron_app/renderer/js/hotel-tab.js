'use strict';

// Hotel tab: switches between Front Desk, Calendar, Reservations, Housekeeping,
// Rooms & Rates and Reports, and holds the small helpers they share. Load before the other hotel-*.js files.
window.HotelTab = (() => {
  const VIEWS = {
    desk:     { perm: 'hotel_front_desk', part: () => window.HotelFrontDesk },
    calendar: { perm: 'hotel_bookings', part: () => window.HotelCalendar },
    bookings: { perm: 'hotel_bookings', part: () => window.HotelBookings },
    housekeeping: { perm: 'hotel_housekeeping', part: () => window.HotelHousekeeping },
    rooms:    { perm: 'hotel_rooms',    part: () => window.HotelRooms },
    reports:  { perm: 'hotel_reports',  part: () => window.HotelReports },
  };
  let view = null;
  let businessId = null;

  // ── Shared helpers ──────────────────────────────────────────────────────
  const isOffline = res => res.offline || [0, 502, 503, 504].includes(res.status);
  const errorOf = (res, fallback) => isOffline(res)
    ? 'The hotel needs an internet connection. Try again when you are back online.'
    : Object.values(res.body?.errors || {}).flat()[0] || res.body?.message || fallback;
  const plural = (n, word) => `${n} ${word}${n === 1 ? '' : 's'}`;

  // Dates are 'YYYY-MM-DD' strings in the hotel's own time, so they compare as text
  const iso = d => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
  const today = () => iso(new Date());
  const addDays = (date, n) => { const [y, m, d] = date.split('-').map(Number); return iso(new Date(y, m - 1, d + n)); };
  const nightsBetween = (from, to) => { const utc = s => Date.UTC(...s.split('-').map((v, i) => i === 1 ? v - 1 : +v)); return Math.round((utc(to) - utc(from)) / 864e5); };
  const niceDate = (date, opts = { day: 'numeric', month: 'short', year: 'numeric' }) => new Date(`${date}T00:00:00`).toLocaleDateString('en-GB', opts);

  /**
   * Service charge and taxes on an amount, for a price that is not saved yet. The server does the
   * same in HotelBooking::addOns() and its answer is what counts.
   */
  function addOns(base, rates) {
    const r2 = v => Math.round((v + Number.EPSILON) * 100) / 100;
    const service = r2(base * (rates?.service_percent || 0) / 100);
    return [
      { name: `Service charge (${rates?.service_percent}%)`, amount: service },
      ...(rates?.tax_lines || []).map(t => t.type === 'flat' ? { name: t.name, amount: base > 0 ? t.value : 0 }
        : { name: `${t.name} (${t.value}%)`, amount: r2((base + service) * t.value / 100) }),
    ].filter(l => l.amount > 0);
  }
  const withAddOns = (base, rates) => Math.round((base + addOns(base, rates).reduce((n, l) => n + l.amount, 0)) * 100) / 100;

  // ── Views ───────────────────────────────────────────────────────────────
  const allowed = v => hasMemberPerm(VIEWS[v].perm);

  /** Runs each time the Hotel tab opens. */
  function open() {
    const id = state.config?.business_id ?? null;
    if (id !== businessId) { // never show the last business while loading
      businessId = id;
      Object.values(VIEWS).forEach(v => v.part().reset());
    }
    if (!view || !allowed(view)) view = Object.keys(VIEWS).find(allowed);
    if (!view) return;
    $('#panel-hotel').dataset.view = view;
    $$('#panel-hotel .fin-subnav-btn[data-hotel]').forEach(b => {
      b.classList.toggle('active', b.dataset.hotel === view);
      b.style.display = allowed(b.dataset.hotel) ? '' : 'none';
    });
    Object.keys(VIEWS).forEach(v => { $(`#hotel-${v}-view`).style.display = v === view ? 'flex' : 'none'; });
    _sbSync();
    VIEWS[view].part().load();
  }

  /** Open the Hotel tab on one view, from anywhere. */
  function go(v) {
    view = v;
    activateTab('hotel'); // calls open()
  }

  /** Reload what is on screen, e.g. after a booking was saved. */
  const refresh = () => { if (view) VIEWS[view].part().load(); };

  $$('#panel-hotel .fin-subnav-btn[data-hotel]').forEach(b => b.addEventListener('click', () => { view = b.dataset.hotel; open(); }));
  $('#rb-hotel-desk')?.addEventListener('click', () => go('desk'));
  $('#rb-hotel-walkin')?.addEventListener('click', () => { go('desk'); window.HotelBookings.create({ walkIn: true }); });
  $('#rb-hotel-calendar')?.addEventListener('click', () => go('calendar'));
  $('#rb-hotel-bookings')?.addEventListener('click', () => go('bookings'));
  $('#rb-hotel-cleaning')?.addEventListener('click', () => go('housekeeping'));
  $('#rb-hotel-reports')?.addEventListener('click', () => go('reports'));
  $('#rb-hotel-refresh')?.addEventListener('click', refresh);
  $('#rb-hotel-add-booking')?.addEventListener('click', () => {
    if (!$('#panel-hotel').classList.contains('active') || !['calendar', 'bookings'].includes(view)) go('bookings');
    window.HotelBookings.create();
  });

  return { open, go, refresh, errorOf, plural, today, addDays, nightsBetween, niceDate, addOns, withAddOns };
})();
