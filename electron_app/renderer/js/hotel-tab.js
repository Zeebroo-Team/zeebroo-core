'use strict';

// Hotel tab: switches between Overview, Front Desk, Calendar, Reservations, Housekeeping, Guest Requests,
// Tours & Taxi, Companies, Rooms & Rates and Reports, and holds the small helpers they share. Load before the other hotel-*.js files.
window.HotelTab = (() => {
  const VIEWS = { // perm: one of them is enough
    overview: { perm: ['hotel_front_desk', 'hotel_bookings', 'hotel_housekeeping', 'hotel_rooms'], part: () => window.HotelOverview },
    desk:     { perm: 'hotel_front_desk', part: () => window.HotelFrontDesk },
    calendar: { perm: 'hotel_bookings', part: () => window.HotelCalendar },
    bookings: { perm: 'hotel_bookings', part: () => window.HotelBookings },
    housekeeping: { perm: 'hotel_housekeeping', part: () => window.HotelHousekeeping },
    requests: { perm: 'hotel_front_desk', part: () => window.HotelRequests },
    tours:    { perm: 'hotel_tours',    part: () => window.HotelTours },
    companies: { perm: 'hotel_companies', part: () => window.HotelCompanies },
    rooms:    { perm: 'hotel_rooms',    part: () => window.HotelRooms },
    reports:  { perm: 'hotel_reports',  part: () => window.HotelReports },
  };
  let view = null;
  let businessId = null;

  // ── Shared helpers ──────────────────────────────────────────────────────
  const isOffline = res => res.offline || [0, 502, 503, 504].includes(res.status);
  const errorOf = (res, fallback) => isOffline(res)
    ? 'This needs an internet connection. Try again when you are back online.'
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

  /** Give the dropdowns of a window the look of the app. A long list also gets a search box. */
  const pickers = root => window.SearchSelect?.enhanceAll(root);

  // ── Lists of rooms ──────────────────────────────────────────────────────
  const isGround = f => /^(g|ground)( floor)?$/i.test(f);
  /** "1", "1 floor", "1st floor" and "Floor 1" are all typed by hand and all mean "Floor 1". */
  function floorLabel(room) {
    const f = String(room.floor ?? '').trim();
    if (!f) return '';
    if (isGround(f)) return 'Ground floor';
    const n = f.match(/^(?:floor\s*)?(\d+)(?:st|nd|rd|th)?(?:\s*floor)?$/i);
    if (n) return `Floor ${Number(n[1])}`;
    return /floor/i.test(f) ? f : /^\d/.test(f) ? `Floor ${f}` : `${f} floor`;
  }
  // Ground floor first, then 1, 2, 10... Rooms without a floor go last.
  const floorRank = label => !label ? 2 : isGround(label) ? 0 : 1;
  const natural = (a, b) => String(a).localeCompare(String(b), undefined, { numeric: true });
  function byFloor(a, b) {
    const x = floorLabel(a), y = floorLabel(b);
    return floorRank(x) - floorRank(y) || natural(x, y) || natural(a.name, b.name);
  }
  /** Table cell: a bold line, and a grey one under it. */
  const twoLines = (main, small) => `<b title="${escAttr(main)}">${escHtml(main)}</b>${small ? `<small title="${escAttr(small)}">${escHtml(small)}</small>` : ''}`;

  // ── Red numbers ─────────────────────────────────────────────────────────
  // What is waiting for somebody, on the tab and its ribbon button.
  const ALERTS = {
    desk:         { btn: '#rb-hotel-desk',     words: a => [[a.check_in, 'to check in'], [a.check_out, 'to check out']] },
    bookings:     { btn: '#rb-hotel-bookings', words: a => [[a.late, a.late === 1 ? 'guest has not arrived' : 'guests have not arrived']] },
    housekeeping: { btn: '#rb-hotel-cleaning', words: a => [[a.to_clean, a.to_clean === 1 ? 'room to clean' : 'rooms to clean'], [a.problems, a.problems === 1 ? 'open problem' : 'open problems']] },
    requests:     { btn: '#rb-hotel-requests', words: a => [[a.waiting, a.waiting === 1 ? 'guest request is waiting' : 'guest requests are waiting']] },
  };
  let alertSeq = 0;
  let alertsOf = null; // the business whose numbers are on screen
  // The hover text of each button; what is waiting comes after it
  const hints = new Map([...$$('#panel-hotel .fin-subnav-btn, .ribbon-page[data-page="hotel"] button')].map(b => [b, b.title]));

  function setCount(el, n, title) {
    if (!el) return;
    let badge = el.querySelector(':scope > .rb-btn-count');
    el.classList.toggle('has-rb-count', n > 0);
    if (!n) {
      if (badge) { badge.remove(); el.title = hints.get(el) || ''; }
      return;
    }
    if (!badge) {
      badge = document.createElement('span');
      badge.className = 'rb-btn-count';
      el.appendChild(badge);
    }
    badge.textContent = n > 99 ? '99+' : n;
    el.title = [hints.get(el), title].filter(Boolean).join('\n');
  }

  function paintAlerts(data) {
    Object.entries(ALERTS).forEach(([v, { btn, words }]) => {
      const parts = data[v] ? words(data[v]).filter(([n]) => n > 0) : [];
      const n = parts.reduce((sum, [count]) => sum + count, 0);
      const title = parts.map(([count, text]) => `${count} ${text}`).join(', ');
      setCount($(`#panel-hotel .fin-subnav-btn[data-hotel="${v}"]`), n, title);
      setCount($(btn), n, title);
    });
    movePill(); // a number makes its tab wider
    _sbSync(); // copies the numbers to the sidebar
  }

  /** Any answer but a fresh one hides the numbers, so nobody acts on old ones. Runs again once the plan's features are loaded (app.js). */
  async function refreshAlerts() {
    const seq = ++alertSeq;
    const id = state.config?.business_id ?? null;
    if (id !== alertsOf) { alertsOf = id; paintAlerts({}); }
    if (!id || !_feat.applied || !hasFeature('hotel_management') || !Object.keys(ALERTS).some(allowed)) { paintAlerts({}); return; }
    const res = await API.hotelAlerts(today()).catch(() => ({ status: 0 }));
    if (seq === alertSeq) paintAlerts(res.status === 200 && !res.offline ? res.body?.data || {} : {});
  }
  window.addEventListener('api-hotel-changed', refreshAlerts);

  // ── Offline ─────────────────────────────────────────────────────────────
  // Without internet the hotel can be looked at, not changed: say so, and how old the copy is.
  const offlineBar = $('#htl-offline');
  window.addEventListener('api-hotel-read', e => {
    const { offline, at } = e.detail;
    offlineBar.hidden = !offline;
    if (!offline) return;
    const when = at ? new Date(at) : null;
    const time = when?.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
    const day  = when && iso(when) !== today() ? `${niceDate(iso(when), { day: 'numeric', month: 'short' })}, ` : '';
    offlineBar.querySelector('span').textContent = `You are offline. This is how it was${when ? ` at ${day}${time}` : ' when last online'} - you can look, but changes need internet.`;
  });
  /** The internet is back: replace the old copy on screen. */
  function online() {
    if (offlineBar.hidden) return;
    offlineBar.hidden = true;
    if ($('#panel-hotel').classList.contains('active')) refresh();
  }

  // ── Highlight under the open tab ────────────────────────────────────────
  function movePill(instant = false) {
    const pill = $('#htl-subnav-pill');
    const btn = $('#htl-subnav-track .fin-subnav-btn.active');
    if (btn?.offsetWidth) { // the tabs can wrap to a second line
      pill.style.top = `${btn.offsetTop}px`;
      pill.style.height = `${btn.offsetHeight}px`;
    }
    _slideTabPill(pill, btn, instant);
  }
  // The panel starts hidden: place it without sliding when the panel is shown or resized
  new ResizeObserver(() => movePill(true)).observe($('#htl-subnav-track').parentElement);

  // ── Views ───────────────────────────────────────────────────────────────
  const allowed = v => [VIEWS[v].perm].flat().some(hasMemberPerm);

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
    movePill();
    if (PHONE_SCREEN.matches) $('#htl-subnav-track .fin-subnav-btn.active').scrollIntoView({ inline: 'center', block: 'nearest' }); // also when opened from an alert
    Object.keys(VIEWS).forEach(v => { $(`#hotel-${v}-view`).style.display = v === view ? 'flex' : 'none'; });
    _sbSync();
    VIEWS[view].part().load();
    refreshAlerts();
  }

  /** Open the Hotel tab on one view, from anywhere. */
  function go(v) {
    view = v;
    activateTab('hotel'); // calls open()
  }

  /** Reload what is on screen, e.g. after a booking was saved. */
  const refresh = () => { if (view) VIEWS[view].part().load(); refreshAlerts(); };

  $$('#panel-hotel .fin-subnav-btn[data-hotel]').forEach(b => b.addEventListener('click', () => { view = b.dataset.hotel; open(); }));
  $('#rb-hotel-desk')?.addEventListener('click', () => go('desk'));
  $('#rb-hotel-walkin')?.addEventListener('click', () => { go('desk'); window.HotelBookings.create({ walkIn: true }); });
  $('#rb-hotel-calendar')?.addEventListener('click', () => go('calendar'));
  $('#rb-hotel-bookings')?.addEventListener('click', () => go('bookings'));
  $('#rb-hotel-cleaning')?.addEventListener('click', () => go('housekeeping'));
  $('#rb-hotel-requests')?.addEventListener('click', () => go('requests'));
  $('#rb-hotel-reports')?.addEventListener('click', () => go('reports'));
  $('#rb-hotel-refresh')?.addEventListener('click', refresh);
  $('#rb-hotel-add-booking')?.addEventListener('click', () => {
    if (!$('#panel-hotel').classList.contains('active') || !['calendar', 'bookings'].includes(view)) go('bookings');
    window.HotelBookings.create();
  });

  return { open, go, refresh, online, refreshAlerts, errorOf, plural, today, addDays, nightsBetween, niceDate, addOns, withAddOns, floorLabel, byFloor, twoLines, pickers };
})();
