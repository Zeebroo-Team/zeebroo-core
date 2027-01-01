'use strict';

// Hotel alerts of the bell: a small pop-up for each new one, and what opens when one is clicked.
// The alerts themselves: Modules/Hotel HotelNotificationService. app.js calls check() every minute.
window.HotelAlerts = (() => {
  const TYPES = ['hotel_booking_new', 'hotel_arrival_late', 'hotel_checkout_late', 'hotel_tour_new', 'hotel_tour_soon', 'hotel_tour_no_driver', 'hotel_tour_not_done'];
  const SEEN = 'hotel_alerts_seen', KEEP = 500;
  let checking = false;

  /** The date is part of it: a taxi moved to another time is announced again. */
  const keyOf = n => [state.config?.business_id, n.type, n.reference_id, n.payload?.on].join(':');
  function seen() {
    try { return JSON.parse(localStorage.getItem(SEEN)) || []; } catch { return []; }
  }

  /** Each alert pops up once on this PC. It stays in the bell. */
  async function check() {
    if (checking || !state.config?.business_id || !hasFeature('hotel_management')) return;
    checking = true;
    try {
      const business = state.config.business_id;
      const res = await API.notifications({ status: 'unread', limit: 50, types: TYPES }).catch(() => ({ status: 0 }));
      if (res.status !== 200 || res.offline || business !== state.config?.business_id) return;
      const old = seen();
      const fresh = (res.body?.data || []).filter(n => TYPES.includes(n.type) && !old.includes(keyOf(n)));
      if (!fresh.length) return;
      localStorage.setItem(SEEN, JSON.stringify([...old, ...fresh.map(keyOf)].slice(-KEEP)));
      const news = fresh.filter(n => !n.mine); // not what this user just booked
      // The most urgent first, and never a wall of pop-ups
      news.sort((a, b) => (b.type === 'hotel_tour_soon') - (a.type === 'hotel_tour_soon'));
      const show = PHONE_SCREEN.matches ? 1 : 3; // three of them cover half a phone screen
      news.slice(0, show).forEach(n => toast(`${n.title} - ${n.message}`, 'info', () => _notifOpenFromRow(n.id, [n])));
      if (news.length > show) toast(`${news.length - show} more hotel alerts - click to see all`, 'info', openNotificationsModal);
    } finally { checking = false; }
  }

  /** A half-filled window is never replaced. */
  const windowOpen = () => [...document.querySelectorAll('.mac-overlay')].some(m => m.getClientRects().length && !m.classList.contains('mac-out'));

  async function open(n) {
    const { booking_id, tour_id } = n.payload || {};
    const blocked = () => windowOpen() && (toast('Close the open window first. The alert is still in the bell.', 'info'), true);
    if (!booking_id || blocked()) return;
    const res = await (tour_id ? API.hotelToursOf(booking_id) : API.hotelBooking(booking_id, window.HotelTab.today())).catch(() => ({ status: 0 }));
    if (res.status !== 200) { toast(window.HotelTab.errorOf(res, 'Could not open this. Try again.'), 'error'); return; }
    const item = tour_id ? res.body.data.find(t => t.id === tour_id) : res.body.data;
    if (blocked()) return; // opened while this was loading
    window.HotelTab.go(tour_id ? 'tours' : 'bookings');
    if (!item) toast('This tour or taxi was cancelled.', 'info');
    else if (tour_id) window.HotelTours.openTour(item);
    else window.HotelBookings.view(item);
  }

  return { check, open };
})();
