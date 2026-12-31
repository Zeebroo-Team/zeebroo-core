'use strict';

// Restaurant > Reservations: list, add / edit window and quick status actions.
// Server side: Modules/Restaurant ReservationApiController. Needs internet: the
// server checks each booking against the others on the same table.
window.RstReservations = (() => {
  // The one-click step from each status
  const NEXT = {
    pending:   { to: 'confirmed', label: 'Confirm' },
    confirmed: { to: 'seated',    label: 'Seat' },
    seated:    { to: 'completed', label: 'Complete' },
  };

  /** Guests of an unconfirmed booking can arrive too. */
  const nextOf = r => (r.status === 'pending' && window.RstBookings.isSoon(r) ? NEXT.confirmed : NEXT[r.status]);

  const st = { q: '', status: 'all', range: 'upcoming', page: 1, last: 1, rows: [], seq: 0, timer: null };
  let editing = null;   // the reservation in the window, null for a new one
  let saving  = false;
  let opening = false;

  const pad = n => String(n).padStart(2, '0');
  const isoDate = d => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
  const fmtTime = d => d.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' });
  const fmtDate = d => d.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });

  function dayLabel(d) {
    const tomorrow = new Date();
    tomorrow.setDate(tomorrow.getDate() + 1);
    if (isoDate(d) === isoDate(new Date())) return 'Today';
    if (isoDate(d) === isoDate(tomorrow)) return 'Tomorrow';
    return fmtDate(d);
  }

  const errorOf = (res, fallback) =>
    Object.values(res.body?.errors || {}).flat()[0] || res.body?.message || fallback;

  // ── List ────────────────────────────────────────────────────────────────
  async function load(page = 1) {
    const area = $('#rst-reservations-area');
    const seq  = ++st.seq;
    st.page = page;
    if (!st.rows.length) area.innerHTML = '<div class="finance-loading"><i class="fa fa-spinner fa-spin"></i> Loading…</div>';

    const res = await API.rstReservations({ q: st.q, status: st.status, range: st.range, page, today: isoDate(new Date()) });
    if (seq !== st.seq) return; // a newer search or filter is on its way

    if (res.status !== 200) {
      st.rows = [];
      area.innerHTML = `<div class="finance-empty"><div class="finance-empty-icon"><i class="fa fa-triangle-exclamation"></i></div>
        <p>${escHtml(errorOf(res, 'Could not load reservations'))}</p>
        <button type="button" class="rsv-btn" data-rsv-act="retry">Try again</button></div>`;
      $('#rst-reservations-footer').textContent = '';
      $('#rst-reservations-pager').style.display = 'none';
      return;
    }

    const { data = [], meta = {}, status_counts: counts = {} } = res.body;
    st.last = meta.last_page || 1;
    // The last row of the last page was deleted or moved to another status
    if (!data.length && page > st.last) return load(st.last);
    st.rows = data;
    render(meta, counts);
  }

  function render(meta, counts) {
    const all = Object.values(counts).reduce((sum, n) => sum + n, 0);
    $$('#rst-reservation-tabs .rst-status-tab').forEach(b => {
      b.classList.toggle('active', b.dataset.status === st.status);
      b.querySelector('.rst-tab-cnt').textContent = (b.dataset.status === 'all' ? all : counts[b.dataset.status]) || '';
    });

    const total = meta.total || 0;
    $('#rst-reservations-footer').textContent = total
      ? `${total} reservation${total === 1 ? '' : 's'}${st.last > 1 ? ` · Page ${meta.current_page} of ${st.last}` : ''}` : '';
    $('#rst-reservations-pager').style.display = st.last > 1 ? '' : 'none';
    $('#rst-reservations-pager [data-rsv-page="-1"]').disabled = st.page <= 1;
    $('#rst-reservations-pager [data-rsv-page="1"]').disabled  = st.page >= st.last;

    $('#rst-reservations-area').innerHTML = st.rows.length ? st.rows.map(rowHtml).join('') : emptyHtml();
  }

  function emptyHtml() {
    let title = 'No reservations yet', hint = 'Click Add Reservation to book a table for a guest.';
    if (st.q || st.status !== 'all') {
      title = 'No reservations found';
      hint  = 'Try another search or status.';
    } else if (st.range !== 'all') {
      title = st.range === 'today' ? 'No reservations today' : 'No upcoming reservations';
      hint  = 'Click Add Reservation to book a table, or choose All dates to see past bookings.';
    }
    return `<div class="finance-empty"><div class="finance-empty-icon"><i class="fa fa-calendar-check"></i></div><p>${title}</p><span>${hint}</span></div>`;
  }

  function rowHtml(r) {
    const at   = new Date(r.reserved_at);
    const next = nextOf(r);
    const late = ['pending', 'confirmed'].includes(r.status) && window.RstBookings.isLate(r);
    const meta = [
      `<span><i class="fa fa-users"></i>${r.party_size} guest${r.party_size === 1 ? '' : 's'}</span>`,
      `<span><i class="fa fa-chair"></i>${r.table ? escHtml(r.table.name) : 'No table'}</span>`,
      `<span><i class="fa fa-clock"></i>${r.duration_minutes} min</span>`,
      r.customer_phone ? `<span><i class="fa fa-phone"></i>${escHtml(r.customer_phone)}</span>` : '',
      r.customer_email ? `<span><i class="fa fa-envelope"></i>${escHtml(r.customer_email)}</span>` : '',
    ].join('');
    return `<div class="rsv-row" data-rsv-id="${r.id}">
      <div class="rsv-when"><div class="rsv-time">${fmtTime(at)}</div><div class="rsv-date">${dayLabel(at)}</div></div>
      <div class="rsv-info">
        <div class="rsv-name">${escHtml(r.customer_name)}</div>
        <div class="rsv-meta">${meta}</div>
        ${r.notes ? `<div class="rsv-notes" title="${escAttr(r.notes)}">${escHtml(r.notes)}</div>` : ''}
      </div>
      <span class="rst-status-badge" style="background:${r.status_color}">${escHtml(r.status_label)}</span>
      <div class="rsv-acts">
        ${next ? `<button type="button" class="rsv-btn primary" data-rsv-act="next">${next.label}</button>
        ${late ? '<button type="button" class="rsv-btn" data-rsv-act="no_show">No-show</button>' : ''}
        <button type="button" class="rsv-btn danger" data-rsv-act="cancel">Cancel</button>` : ''}
        <button type="button" class="rsv-btn icon" data-rsv-act="edit" title="Edit"><i class="fa fa-pen"></i></button>
        <button type="button" class="rsv-btn icon danger" data-rsv-act="delete" title="Delete"><i class="fa fa-trash"></i></button>
      </div>
    </div>`;
  }

  async function act(action, r, btn) {
    if (action === 'edit') return openWindow(r);
    const seating = action === 'next' && nextOf(r).to === 'seated';
    if (seating && !r.table) return openWindow(r, true);
    if (action === 'cancel' && !await _rstAsk(`Cancel the booking for ${r.customer_name}?`, 'It stays in the list as Cancelled and the table is free for other bookings.', 'Cancel booking')) return;
    if (action === 'delete' && !await _rstAsk(`Delete the booking for ${r.customer_name}?`, 'This cannot be undone.', 'Delete')) return;

    const html = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i>';
    if (seating || action === 'no_show') {
      const ok = await (seating ? window.RstBookings.seat(r) : window.RstBookings.noShow(r));
      btn.disabled = false;
      btn.innerHTML = html;
      if (!ok) return;
      load(st.page);
      if (seating) window.RstBookings.openOrder(r);
      return;
    }
    const res = action === 'delete'
      ? await API.rstDeleteReservation(r.id)
      : await API.rstReservationStatus(r.id, action === 'cancel' ? 'cancelled' : nextOf(r).to);
    if (res.status !== 200) {
      btn.disabled = false;
      btn.innerHTML = html;
      toast(errorOf(res, 'Could not update the reservation'), 'error');
      return;
    }
    load(st.page);
  }

  // ── Add / Edit window ───────────────────────────────────────────────────
  function showError(msg) {
    const el = $('#rsv-err');
    el.textContent = msg || '';
    el.style.display = msg ? '' : 'none';
    if (msg) el.scrollIntoView({ block: 'nearest' });
  }

  // Next half hour, as a datetime-local value
  function defaultTime() {
    const d = new Date();
    d.setMinutes(d.getMinutes() < 30 ? 30 : 60, 0, 0);
    return `${isoDate(d)}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
  }

  /** seating: the guests are here but have no table yet. */
  async function openWindow(r = null, seating = false) {
    if (opening || saving) return;
    opening = true;
    let res;
    try { res = await API.rstTables(); } finally { opening = false; }
    if (res.status !== 200) { toast(errorOf(res, 'Could not load tables'), 'error'); return; }

    // Inactive tables are left out, unless this booking already has one
    const tables = (res.body?.data || []).filter(t => t.status !== 'inactive' || t.id === r?.table?.id);
    const sel = $('#rsv-table');
    sel.innerHTML = '<option value="">No table yet</option>' +
      tables.map(t => `<option value="${t.id}">${escHtml(t.name)} (${t.capacity} seats)</option>`).join('');
    window.SearchSelect?.enhance(sel, { placeholder: 'No table yet', searchText: 'Search tables…', emptyText: 'No tables found' });

    editing = r;
    $('#rsv-title').textContent = r ? 'Edit Reservation' : 'New Reservation';
    $('#rsv-name').value     = r?.customer_name ?? '';
    $('#rsv-phone').value    = r?.customer_phone ?? '';
    $('#rsv-email').value    = r?.customer_email ?? '';
    $('#rsv-at').value       = r?.reserved_at ?? defaultTime();
    $('#rsv-duration').value = r?.duration_minutes ?? 90;
    $('#rsv-party').value    = r?.party_size ?? 2;
    $('#rsv-notes').value    = r?.notes ?? '';
    $('#rsv-status').value   = seating ? 'seated' : r?.status ?? 'pending';
    $('#rsv-status-wrap').style.display = r ? '' : 'none';
    sel.value = r?.table?.id ?? '';
    showError(seating ? 'Choose the table for these guests, then save.' : '');
    _rstPoWinShow($('#rst-reservation-modal'));
    setTimeout(() => $('#rsv-name').focus(), 60);
  }

  function closeWindow() {
    if (!saving) _rstPoWinHide($('#rst-reservation-modal'));
  }

  function clashText(conflicts) {
    const c     = conflicts[0];
    const start = new Date(c.reserved_at);
    const end   = new Date(start.getTime() + c.duration_minutes * 60000);
    const more  = conflicts.length > 1 ? ` There ${conflicts.length === 2 ? 'is 1 more booking' : `are ${conflicts.length - 1} more bookings`} at that time.` : '';
    return `${c.customer_name} has this table on ${fmtDate(start)}, ${fmtTime(start)} - ${fmtTime(end)}.${more} Do you still want to save this booking?`;
  }

  async function save() {
    if (saving) return;
    const body = {
      customer_name:    $('#rsv-name').value.trim(),
      customer_phone:   $('#rsv-phone').value.trim() || null,
      customer_email:   $('#rsv-email').value.trim() || null,
      reserved_at:      $('#rsv-at').value,
      duration_minutes: +$('#rsv-duration').value || 90,
      party_size:       +$('#rsv-party').value,
      table_id:         +$('#rsv-table').value || null,
      notes:            $('#rsv-notes').value.trim() || null,
    };
    if (editing) body.status = $('#rsv-status').value;

    if (!body.customer_name)    return showError('Enter the guest name.');
    if (!body.reserved_at)      return showError('Choose the date and time.');
    if (!(body.party_size > 0)) return showError('Enter the number of guests.');
    showError('');

    const send = () => editing ? API.rstUpdateReservation(editing.id, body) : API.rstCreateReservation(body);
    saving = true;
    const done = _rstPoBtnBusy($('#rsv-save'), 'Saving…');
    let res;
    try {
      res = await send();
      if (res.status === 409 && res.body?.code === 'table_booked') {
        const table = res.body.conflicts[0].table?.name || 'This table';
        if (!await _rstAsk(`${table} is already booked`, clashText(res.body.conflicts), 'Save anyway', false)) return;
        body.allow_overlap = true;
        res = await send();
      }
    } finally {
      saving = false;
      done();
    }

    if (res.status !== 200 && res.status !== 201) return showError(errorOf(res, 'Could not save the reservation.'));
    closeWindow();
    load(editing ? st.page : 1);
    if (editing && editing.status !== 'seated' && body.status === 'seated' && body.table_id) window.RstBookings.openOrder(res.body.data);
  }

  // ── Events ──────────────────────────────────────────────────────────────
  $('#rst-add-reservation-btn').addEventListener('click', () => openWindow());
  $('#rsv-close').addEventListener('click', closeWindow);
  $('#rsv-cancel').addEventListener('click', closeWindow);
  $('#rsv-save').addEventListener('click', save);
  $('#rst-reservation-modal').addEventListener('keydown', e => {
    if (e.key === 'Enter' && e.target.matches('input.po-field-input')) { e.preventDefault(); save(); }
  });

  $('#rst-reservation-search').addEventListener('input', e => {
    clearTimeout(st.timer);
    st.timer = setTimeout(() => { st.q = e.target.value.trim(); load(); }, 300);
  });
  ['#rst-reservation-range', '#rsv-status'].forEach(id => window.SearchSelect?.enhance($(id), { search: false }));
  $('#rst-reservation-range').addEventListener('change', e => { st.range = e.target.value; load(); });
  $('#rst-reservation-tabs').addEventListener('click', e => {
    const tab = e.target.closest('[data-status]');
    if (tab) { st.status = tab.dataset.status; load(); }
  });
  $('#rst-reservations-pager').addEventListener('click', e => {
    const btn = e.target.closest('[data-rsv-page]');
    if (btn) load(st.page + Number(btn.dataset.rsvPage));
  });
  $('#rst-reservations-area').addEventListener('click', e => {
    const btn = e.target.closest('[data-rsv-act]');
    if (btn?.dataset.rsvAct === 'retry') { load(st.page); return; }
    const row = e.target.closest('[data-rsv-id]');
    const r   = row && st.rows.find(x => x.id === Number(row.dataset.rsvId));
    if (r) act(btn ? btn.dataset.rsvAct : 'edit', r, btn);
  });

  return { load: () => load() };
})();
