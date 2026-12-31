/* ══════════════════════════════════════════════════════════════════════════
   Restaurant - bookings on the tables.

   A free table with a booking shows "reserved" from one hour before, until the
   booking's time is over. That is worked out here, on this PC's clock (booking
   times are the restaurant's clock time), so it is right offline too. The
   server only keeps what really happened: seated guests occupy the table.

   window.RstBookings
     due(tableId)       the booking that holds this table now, or null
     status(table)      the table's status as staff should see it
     seat(booking)      guests arrived; true when saved
     openOrder(booking) opens their table in the Restaurant POS
   ══════════════════════════════════════════════════════════════════════════ */
(function () {
  'use strict';

  const BEFORE = 60 * 60000; // reserved from an hour before
  const EVERY  = 15000;

  let bookings = [];
  let loading  = null;
  let shown    = '';
  let busy     = false;

  const startOf = b => new Date(b.reserved_at).getTime();
  const endOf   = b => startOf(b) + b.duration_minutes * 60000;
  const time    = b => new Date(b.reserved_at).toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' });
  const guests  = b => `${b.party_size} guest${b.party_size === 1 ? '' : 's'}`;
  const isLate  = b => startOf(b) <= Date.now();
  const isSoon  = b => startOf(b) - BEFORE <= Date.now() && endOf(b) > Date.now();

  const due    = tableId => bookings.find(b => b.table?.id === Number(tableId) && isSoon(b)) || null;
  /** Dishes sent from this till: occupied, even when the saved copy of the tables is old. */
  const hasSent = id => Object.values(_rstPos.carts[String(id)]?.cart || {}).some(i => i.status === 'ordered');
  const status = t => (hasSent(t.id) ? 'occupied' : t.status === 'available' && due(t.id) ? 'reserved' : t.status);
  /** "7:00 PM Nimal", for a table that is reserved; '' otherwise. */
  const label  = t => { const b = status(t) === 'reserved' && due(t.id); return b ? `${time(b)} ${b.customer_name}` : ''; };

  const errorOf = res => Object.values(res.body?.errors || {}).flat()[0] || res.body?.message || 'Could not update the reservation';

  // ── Reading ──────────────────────────────────────────────────────────────
  function load() {
    loading ||= read().finally(() => { loading = null; });
    return loading;
  }

  async function read() {
    const d   = new Date();
    const pad = n => String(n).padStart(2, '0');
    const res = await API.rstTableBoard(`${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`);
    if (res.status !== 200 || !Array.isArray(res.body?.data?.bookings)) return;
    bookings = res.body.data.bookings;
    // Offline it is an old copy: this PC knows its own tables better
    if (!res.offline) takeStatuses(res.body.data.tables || []);
    draw();
  }

  /** Tables taken or freed on another till. A table with sent dishes here is left to RstOpenOrders. */
  function takeStatuses(rows) {
    const now = new Map(rows.map(t => [t.id, t.status]));
    _rst.tables.forEach(t => {
      if (!hasSent(t.id) && now.has(t.id)) t.status = now.get(t.id);
    });
    _rstTbl.tables.forEach(t => { if (now.has(t.id)) t.status = now.get(t.id); });
  }

  /** Redraw only when a table looks different from last time. */
  function draw(force = false) {
    const next = JSON.stringify([..._rst.tables, ..._rstTbl.tables].map(t => [t.id, status(t), due(t.id)?.id, due(t.id) && isLate(due(t.id))]));
    if (!force && next === shown) return;
    shown = next;
    if ($('#rst-tbl-tabs-scroll')?.offsetParent) { _rstPosRenderTabBar(); _rstPosTableBadge(); banner(); }
    if ($('#rst-tables-view')?.offsetParent && !_rstTbl.editMode) _rstTblRender();
  }

  // ── In the POS: who the open table is kept for ───────────────────────────
  function banner() {
    const el = $('#rst-pos-booking');
    if (!el) return;
    const b = _rstPosIsTableTab(_rstPos.activeTab) ? due(_rstPos.activeTab) : null;
    el.style.display = b ? '' : 'none';
    if (!b) { el.innerHTML = ''; el._html = ''; return; }
    const html = `<i class="fa fa-calendar-check"></i>
      <span class="rbk-text"><b>Reserved ${escHtml(time(b))}</b><small>${escHtml(b.customer_name)}, ${guests(b)}</small></span>
      ${isLate(b) ? '<button type="button" class="rsv-btn" data-rbk="no_show" title="The guests did not come">No-show</button>' : ''}
      <button type="button" class="rsv-btn primary" data-rbk="seat" title="The guests are here">Seat</button>`;
    if (el._html !== html) { el._html = html; el.innerHTML = html; }
  }

  $('#rst-pos-booking')?.addEventListener('click', async e => {
    const btn = e.target.closest('[data-rbk]');
    const b   = btn && due(_rstPos.activeTab);
    if (!b || busy) return;
    const label = btn.innerHTML;
    btn.disabled  = true;
    btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i>';
    const ok = btn.dataset.rbk === 'seat' ? await seat(b) : await noShow(b);
    btn.disabled  = false;
    btn.innerHTML = label;
    if (ok && btn.dataset.rbk === 'seat') openOrder(b);
  });

  // ── Guests arrived, or did not ───────────────────────────────────────────
  async function change(b, to, opts) {
    const res = await API.rstReservationStatus(b.id, to, opts);
    if (res.status === 200) {
      bookings = bookings.filter(x => x.id !== b.id);
      draw(true);
      load();
    }
    return res;
  }

  async function seat(b) {
    if (busy) return false;
    busy = true;
    try {
      let res = await change(b, 'seated', { check_table: true });
      if (res.status === 409 && res.body?.code === 'table_busy') {
        const ok = await _rstAsk(`${b.table?.name || 'This table'} still has an unpaid order`,
          'If those guests have left, take their payment first. New dishes would go on the same bill.', 'Seat anyway', false);
        if (!ok) return false;
        res = await change(b, 'seated');
      }
      if (res.status !== 200) { toast(errorOf(res), 'error'); return false; }
      return true;
    } finally {
      busy = false;
    }
  }

  async function noShow(b) {
    if (busy) return false;
    busy = true;
    try {
      if (!await _rstAsk(`${b.customer_name} did not come?`, 'The booking is marked as a no-show and the table is free for other guests.', 'No-show')) return false;
      const res = await change(b, 'no_show');
      if (res.status !== 200) { toast(errorOf(res), 'error'); return false; }
      return true;
    } finally {
      busy = false;
    }
  }

  /** Open the guests' table in the POS with their name filled in. */
  async function openOrder(b) {
    if (!b.table || !hasMemberPerm('rst_pos')) { toast(`${b.customer_name} is seated`, 'success'); return; }
    await _rstPosLoadSetup();
    _rstPos.currency ||= _rst.currency;
    const table = _rst.tables.find(t => t.id === b.table.id);
    if (!table) { toast(`${b.customer_name} is seated`, 'success'); return; }
    table.status = 'occupied';

    if (_rstPosTabKey(_rstPos.activeTab) !== String(table.id)) _rstPosSwitchTab(table.id);
    const c = _rstPosGetCart(table.id);
    c.custName  ||= b.customer_name || '';
    c.custPhone ||= b.customer_phone || '';
    _rstPosFillFields();
    if (!$('#rst-pos-cart').offsetParent) activateTab('rst-pos');
    _rstPosRenderTabBar();
    _rstPosTableBadge();
    banner();
    toast(`${b.customer_name} is seated at ${table.name}`, 'success');
  }

  setInterval(() => { if (_rstPos.pollTimer || $('#rst-tables-view')?.offsetParent) load(); }, EVERY);

  window.RstBookings = { load, due, status, label, time, isSoon, isLate, seat, noShow, openOrder, banner };
})();
