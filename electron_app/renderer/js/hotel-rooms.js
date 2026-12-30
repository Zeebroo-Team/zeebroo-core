'use strict';

// Hotel > Rooms: the room list, with add, edit and delete.
// Server side: Modules/Hotel RoomApiController. Changes need the internet.
window.HotelRooms = (() => {
  const TYPES = { single: 'Single', double: 'Double', twin: 'Twin', family: 'Family', suite: 'Suite' };
  const STATUSES = { available: 'Available', occupied: 'Occupied', cleaning: 'Cleaning', maintenance: 'Maintenance' };

  const st = { rows: [], q: '', status: 'all', loaded: false, seq: 0, saving: false, editing: null };

  const isOffline = res => res.offline || [0, 502, 503, 504].includes(res.status);
  const errorOf = (res, fallback) => isOffline(res)
    ? 'Hotel rooms need an internet connection. Try again when you are back online.'
    : Object.values(res.body?.errors || {}).flat()[0] || res.body?.message || fallback;

  // ── List ────────────────────────────────────────────────────────────────
  async function load() {
    const seq = ++st.seq;
    if (!st.loaded) $('#htl-list').innerHTML = '<div class="finance-loading"><i class="fa fa-spinner fa-spin"></i> Loading rooms...</div>';
    const res = await API.hotelRooms();
    if (seq !== st.seq) return; // a newer load is on its way
    if (res.status !== 200) {
      st.rows = [];
      st.loaded = false;
      renderCounts();
      $('#htl-footer').textContent = '';
      $('#htl-list').innerHTML = `<div class="finance-empty"><div class="finance-empty-icon"><i class="fa fa-triangle-exclamation"></i></div>
        <p>${escHtml(errorOf(res, 'Could not load rooms'))}</p>
        <button type="button" class="htl-btn" data-htl-act="retry">Try again</button></div>`;
      return;
    }
    st.rows = res.body?.data || [];
    st.loaded = true;
    render();
  }

  function renderCounts() {
    $$('#htl-status-tabs .rst-status-tab').forEach(b => {
      const s = b.dataset.status;
      b.classList.toggle('active', s === st.status);
      b.querySelector('.rst-tab-cnt').textContent = (s === 'all' ? st.rows.length : st.rows.filter(r => r.status === s).length) || '';
    });
  }

  function render() {
    renderCounts();
    const q = st.q.toLowerCase();
    const rows = st.rows.filter(r => (st.status === 'all' || r.status === st.status)
      && (!q || [r.name, TYPES[r.type], r.floor, r.notes].some(v => String(v ?? '').toLowerCase().includes(q))));

    $('#htl-footer').textContent = st.rows.length
      ? (rows.length === st.rows.length ? '' : `${rows.length} of `) + `${st.rows.length} room${st.rows.length === 1 ? '' : 's'}` : '';
    $('#htl-list').innerHTML = rows.length ? rows.map(rowHtml).join('') : `
      <div class="finance-empty"><div class="finance-empty-icon"><i class="fa fa-bed"></i></div>
        <p>${st.rows.length ? 'No rooms found' : 'No rooms yet'}</p>
        <span>${st.rows.length ? 'Try another search or status.' : 'Click Add Room to add the first room of your hotel.'}</span></div>`;
  }

  function rowHtml(r) {
    return `<div class="htl-row" data-id="${r.id}">
      <span class="htl-ico"><i class="fa fa-bed"></i></span>
      <div class="htl-info">
        <div class="htl-name">${escHtml(r.name)}</div>
        <div class="htl-meta">
          <span>${escHtml(TYPES[r.type] || r.type)}</span>
          ${r.floor ? `<span><i class="fa fa-stairs"></i>Floor ${escHtml(r.floor)}</span>` : ''}
          <span><i class="fa fa-user"></i>${r.max_guests} guest${r.max_guests === 1 ? '' : 's'}</span>
        </div>
        ${r.notes ? `<div class="htl-notes" title="${escAttr(r.notes)}">${escHtml(r.notes)}</div>` : ''}
      </div>
      <div class="htl-price">${escHtml(formatMoney(r.price_per_night))}<small>per night</small></div>
      <span class="htl-status is-${escAttr(r.status)}">${escHtml(STATUSES[r.status] || r.status)}</span>
      <button type="button" class="htl-btn is-icon" data-htl-act="edit" title="Edit" aria-label="Edit room"><i class="fa fa-pen"></i></button>
      <button type="button" class="htl-btn is-icon is-danger" data-htl-act="delete" title="Delete" aria-label="Delete room"><i class="fa fa-trash"></i></button>
    </div>`;
  }

  async function remove(room, btn) {
    if (!await _rstAsk(`Delete room ${room.name}?`, 'This cannot be undone.', 'Delete')) return;
    btn.disabled = true;
    btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i>';
    const res = await API.hotelDeleteRoom(room.id);
    // 404: already deleted on another PC, so just refresh the list
    if (res.status !== 200 && res.status !== 404) {
      btn.disabled = false;
      btn.innerHTML = '<i class="fa fa-trash"></i>';
      toast(errorOf(res, 'Could not delete the room'), 'error');
      return;
    }
    load();
  }

  // ── Add / Edit window ───────────────────────────────────────────────────
  function showError(msg) {
    const el = $('#htl-err');
    el.textContent = msg || '';
    el.style.display = msg ? '' : 'none';
    if (msg) el.scrollIntoView({ block: 'nearest' });
  }

  function openWindow(room = null) {
    if (st.saving) return;
    st.editing = room;
    $('#htl-title').textContent = room ? 'Edit Room' : 'Add Room';
    $('#htl-name').value   = room?.name ?? '';
    $('#htl-type').value   = room?.type ?? 'double';
    $('#htl-floor').value  = room?.floor ?? '';
    $('#htl-guests').value = room?.max_guests ?? 2;
    $('#htl-price').value  = room?.price_per_night ?? '';
    $('#htl-status').value = room?.status ?? 'available';
    $('#htl-notes').value  = room?.notes ?? '';
    showError('');
    _rstPoWinShow($('#htl-room-modal'));
    setTimeout(() => $('#htl-name').focus(), 60);
  }

  function closeWindow() {
    if (!st.saving) _rstPoWinHide($('#htl-room-modal'));
  }

  async function save() {
    if (st.saving) return;
    const body = {
      name:            $('#htl-name').value.trim(),
      type:            $('#htl-type').value,
      floor:           $('#htl-floor').value.trim() || null,
      max_guests:      Number($('#htl-guests').value),
      price_per_night: $('#htl-price').value === '' ? null : Number($('#htl-price').value),
      status:          $('#htl-status').value,
      notes:           $('#htl-notes').value.trim() || null,
    };
    if (!body.name) return showError('Enter the room number or name.');
    if (!Number.isInteger(body.max_guests) || body.max_guests < 1) return showError('Enter the number of guests.');
    if (body.price_per_night === null || body.price_per_night < 0) return showError('Enter the price per night.');
    showError('');

    st.saving = true;
    const done = _rstPoBtnBusy($('#htl-save'), 'Saving...');
    let res;
    try {
      res = await (st.editing ? API.hotelUpdateRoom(st.editing.id, body) : API.hotelCreateRoom(body));
    } finally {
      st.saving = false;
      done();
    }
    if (res.status !== 200 && res.status !== 201) return showError(errorOf(res, 'Could not save the room.'));
    closeWindow();
    load();
  }

  // ── Wiring ──────────────────────────────────────────────────────────────
  const options = map => Object.entries(map).map(([v, l]) => `<option value="${v}">${l}</option>`).join('');
  $('#htl-type').innerHTML = options(TYPES);
  $('#htl-status').innerHTML = options(STATUSES);

  $('#htl-search').addEventListener('input', e => { st.q = e.target.value.trim(); if (st.loaded) render(); });
  $('#htl-status-tabs').addEventListener('click', e => {
    const b = e.target.closest('[data-status]');
    if (!b) return;
    st.status = b.dataset.status;
    if (st.loaded) render(); else renderCounts();
  });
  $('#htl-list').addEventListener('click', e => {
    const btn = e.target.closest('[data-htl-act]');
    if (btn?.dataset.htlAct === 'retry') { load(); return; }
    const room = st.rows.find(r => String(r.id) === e.target.closest('.htl-row')?.dataset.id);
    if (!room) return;
    if (btn?.dataset.htlAct === 'delete') remove(room, btn);
    else openWindow(room);
  });
  $('#htl-add').addEventListener('click', () => openWindow());
  $('#htl-close').addEventListener('click', closeWindow);
  $('#htl-cancel').addEventListener('click', closeWindow);
  $('#htl-save').addEventListener('click', save);
  $('#htl-room-modal').addEventListener('mousedown', e => { if (e.target.id === 'htl-room-modal') closeWindow(); });
  $('#htl-room-modal').addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.tagName === 'INPUT') { e.preventDefault(); save(); } });
  $('#rb-hotel-rooms')?.addEventListener('click', () => activateTab('hotel'));
  $('#rb-hotel-add-room')?.addEventListener('click', () => { activateTab('hotel'); openWindow(); });

  // A switch to another business must not show the last one's rooms while loading
  let businessId = null;
  function open() {
    const id = state.config?.business_id ?? null;
    if (id !== businessId) { businessId = id; st.rows = []; st.loaded = false; renderCounts(); }
    load();
  }

  return { open, load };
})();
