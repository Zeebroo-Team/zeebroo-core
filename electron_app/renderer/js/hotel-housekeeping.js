'use strict';

// Hotel > Housekeeping: the rooms to clean today, who cleans them, start and finish. It also
// switches to Problems (hotel-problems.js) and History (hotel-cleaning-history.js).
// Server side: Modules/Hotel HousekeepingApiController. Every answer is the whole list, without
// guest names or prices. Cleaners also use this on a phone, where each row becomes a card with big buttons.
window.HotelHousekeeping = (() => {
  const { errorOf, plural, today, floorLabel, byFloor, twoLines } = window.HotelTab;
  const LIVE_MS = 30000;
  const GROUPS = [
    { key: 'first',    title: 'Clean first', text: 'Guests arrive today and need these rooms' },
    { key: 'to_clean', title: 'To clean',    text: 'Other dirty rooms' },
    { key: 'daily',    title: 'Daily clean', text: 'The guest stays another night' },
    { key: 'done',     title: 'Done today',  text: '' },
  ];

  const st = { rooms: [], staff: [], me: null, daily: true, who: 'all', picked: new Set(), loaded: false, shown: '', seq: 0, timer: null, loading: false };
  let busy = false;
  const PARTS = {
    cleaning: { load: quiet => loadList(quiet), reset: () => resetList() },
    problems: window.HotelProblems,
    history:  window.HotelCleaningHistory,
  };
  let part = 'cleaning';
  let w = null; // the assign window: { rooms, q, name } - name: undefined not chosen, null nobody

  const same = (a, b) => !!a && !!b && a.toLowerCase() === b.toLowerCase();
  const isOpen = r => r.group !== 'done';
  const clock = iso => new Date(iso).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
  const FILTERS = { all: () => true, mine: r => same(r.staff, st.me), none: r => !r.staff && isOpen(r) };
  const inFilter = r => (FILTERS[st.who] || (x => same(x.staff, st.who.slice(5))))(r); // 'name:Kamal'

  // ── Parts ───────────────────────────────────────────────────────────────
  const canManage = () => hasMemberPerm('hotel_rooms');

  /** Runs each time Housekeeping opens, and when another part is chosen. */
  function load() {
    if (part === 'history' && !canManage()) part = 'cleaning';
    $$('#hhk-seg [data-part]').forEach(b => {
      const on = b.dataset.part === part;
      b.classList.toggle('active', on);
      b.setAttribute('aria-pressed', String(on));
      b.hidden = b.dataset.part === 'history' && !canManage();
    });
    $$('#hotel-housekeeping-view [data-on]').forEach(el => { el.hidden = !el.dataset.on.split(' ').includes(part); });
    $('#panel-hotel .htl-legend[data-for="housekeeping"]').hidden = part !== 'cleaning';
    paintDaily();
    clearInterval(st.timer);
    st.timer = setInterval(tick, LIVE_MS);
    PARTS[part].load();
  }

  function tick() {
    if (!$('#panel-hotel').classList.contains('active') || $('#hotel-housekeeping-view').style.display === 'none') {
      clearInterval(st.timer);
      return;
    }
    if (!document.hidden && !st.loading && !busy) PARTS[part].load(true);
  }

  function reset() {
    clearInterval(st.timer);
    part = 'cleaning';
    countProblems(0);
    Object.values(PARTS).forEach(p => p.reset());
  }

  const countProblems = n => { $('#hhk-problems').textContent = n || ''; };
  /** A problem was reported or fixed: its room may be off or on the cleaning list now. */
  const changed = () => { if (part === 'cleaning') loadList(true); };

  // ── Loading ─────────────────────────────────────────────────────────────
  /** quiet: the automatic refresh, which must not disturb what is on screen. */
  async function loadList(quiet = false) {
    const seq = ++st.seq;
    if (!quiet && !st.loaded) $('#hhk-list').innerHTML = '<div class="finance-loading"><i class="fa fa-spinner fa-spin"></i> Loading...</div>';
    st.loading = true;
    const res = await API.hotelHousekeeping(today()).catch(() => ({ status: 0 }));
    if (seq !== st.seq) return; // a newer list is here already
    st.loading = false;
    if (res.status === 200 && res.body?.data) return show(res.body.data);
    if (quiet && st.loaded) return; // keep the last list on screen
    clear();
    $('#hhk-list').innerHTML = `<div class="finance-empty"><div class="finance-empty-icon"><i class="fa fa-triangle-exclamation"></i></div>
      <p>${escHtml(errorOf(res, 'Could not load the rooms'))}</p>
      <button type="button" class="htl-btn" data-hhk="retry">Try again</button></div>`;
  }

  function show(data) {
    st.seq++; // a list that was asked for before this one is old now
    st.loading = false;
    Object.assign(st, data, { loaded: true });
    countProblems(data.open_problems);
    const open = new Set(st.rooms.filter(isOpen).map(r => r.id));
    st.picked.forEach(id => { if (!open.has(id)) st.picked.delete(id); });
    const key = JSON.stringify(data);
    if (key === st.shown) return;
    st.shown = key;
    render();
  }

  function clear() {
    Object.assign(st, { rooms: [], staff: [], me: null, loaded: false, shown: '' });
    st.picked.clear();
    ['#hhk-tabs', '#hhk-list', '#hhk-bar'].forEach(id => { $(id).innerHTML = ''; });
    paintDaily();
  }

  function paintDaily() {
    $('#hhk-daily').checked = st.daily;
    $('#hhk-daily-wrap').hidden = part !== 'cleaning' || !st.loaded || !canManage();
  }

  /** Another business: forget its rooms. */
  function resetList() {
    st.seq++;
    st.who = 'all';
    st.loading = false;
    clear();
    if (w && !busy) close();
  }

  // ── Drawing ─────────────────────────────────────────────────────────────
  function renderTabs() {
    const names = [...new Map(st.rooms.filter(r => r.staff && !same(r.staff, st.me)).map(r => [r.staff.toLowerCase(), r.staff])).values()].sort((a, b) => a.localeCompare(b));
    const tabs = [['all', 'All'], ...(st.me ? [['mine', 'My rooms']] : []), ['none', 'Not assigned'], ...names.map(n => [`name:${n}`, n])];
    if (!tabs.some(([key]) => key === st.who)) st.who = 'all'; // that person has no rooms any more
    const chosen = st.who;
    $('#hhk-tabs').innerHTML = tabs.map(([key, label]) => {
      st.who = key;
      const n = st.rooms.filter(r => isOpen(r) && inFilter(r)).length;
      return `<button type="button" class="rst-status-tab${key === chosen ? ' active' : ''}" aria-pressed="${key === chosen}" data-who="${escAttr(key)}">${escHtml(label)} <span class="rst-tab-cnt">${n || ''}</span></button>`;
    }).join('');
    st.who = chosen;
  }

  /** One line per room, like Rooms & Rates. data-label: the name of the value on a phone. */
  function rowHtml(r, withCheck) {
    const done = r.group === 'done', on = st.picked.has(r.id), name = escAttr(r.name);
    const [tone, stage] = done ? ['clean', 'Clean'] : r.started_at ? ['cleaning', 'Being cleaned'] : ['dirty', 'To clean'];
    const floor = floorLabel(r), time = done ? r.done_at : r.started_at;
    const none = '<span class="htl-none">-</span>';
    const problems = r.problems.join(', ');
    return `<tr class="${on ? 'is-on' : ''}${done ? ' is-done' : ''}" data-id="${r.id}">
      ${withCheck ? `<td class="hhk-col-check">${done ? '' : `<button type="button" class="hhk-check" data-hhk="pick" title="Select this room" aria-pressed="${on}" aria-label="Select room ${name}"><i class="fa ${on ? 'fa-circle-check' : 'fa-circle'}"></i></button>`}</td>` : ''}
      <td class="htl-col-room"><div><span class="htl-room-no" title="${name}">${escHtml(r.name)}</span><span>${twoLines(r.type_name || 'No room type')}</span></div></td>
      <td class="htl-col-floor${floor ? '' : ' is-none'}" data-label="Floor">${floor ? `<span title="${escAttr(floor)}">${escHtml(floor)}</span>` : none}</td>
      <td class="hhk-col-status"><span class="htl-pill is-${tone}">${stage}</span></td>
      <td class="hhk-col-why" data-label="Why"><div>${twoLines(r.reason)}${problems ? `<small class="hhk-problem" title="${escAttr(problems)}"><i class="fa fa-screwdriver-wrench"></i> ${escHtml(problems)}</small>` : ''}</div></td>
      <td class="hhk-col-who" data-label="${done ? 'Cleaned by' : 'Cleaner'}">${done ? (r.staff ? twoLines(r.staff) : none)
        : `<button type="button" class="hhk-who" data-hhk="who" title="${escAttr(r.staff || 'Choose cleaner')}"><span>${escHtml(r.staff || 'Choose')}</span> <i class="fa fa-chevron-right"></i></button>`}</td>
      <td class="hhk-col-time${time ? '' : ' is-none'}" data-label="Time"><div>${time ? twoLines(clock(time), done ? 'Finished' : 'Started') : none}</div></td>
      <td class="hhk-acts"><div>${done ? '<button type="button" class="htl-btn" data-hhk="undo" title="Put the room back on the list"><i class="fa fa-rotate-left"></i> Undo</button>'
        : `${r.started_at ? '' : '<button type="button" class="htl-btn" data-hhk="start" title="Somebody is cleaning this room now"><i class="fa fa-play"></i> Start cleaning</button>'}
          <button type="button" class="htl-btn is-main" data-hhk="finish" title="The room is clean now"><i class="fa fa-check"></i> Clean</button>`}
        <button type="button" class="htl-btn is-icon" data-hhk="problem" title="Report a problem" aria-label="Report a problem in room ${name}"><i class="fa fa-screwdriver-wrench"></i></button></div></td>
    </tr>`;
  }

  function tableHtml(rooms) {
    const withCheck = rooms.some(isOpen);
    const groups = GROUPS.map(g => {
      const mine = rooms.filter(r => r.group === g.key).sort(byFloor);
      return mine.length ? `<tbody><tr class="hhk-group"><th colspan="${withCheck ? 8 : 7}" scope="rowgroup"><div class="htl-floor-head">${g.title}<span>${[plural(mine.length, 'room'), g.text].filter(Boolean).join(' - ')}</span>
        ${g.key === 'done' ? '' : `<button type="button" class="hhk-link" data-hhk="group" title="Select all rooms in this group" data-group="${g.key}">Select all</button>`}</div></th></tr>
        ${mine.map(r => rowHtml(r, withCheck)).join('')}</tbody>` : '';
    }).join('');
    return `<div class="htl-rooms"><table class="htl-table hhk-table"><thead><tr>${withCheck ? '<th></th>' : ''}<th>Room</th><th>Floor</th><th>Status</th><th>Why</th><th>Cleaner</th><th>Time</th><th></th></tr></thead>${groups}</table></div>`;
  }

  function render() {
    renderTabs();
    const rooms = st.rooms.filter(inFilter);
    $('#hhk-list').innerHTML = rooms.length ? tableHtml(rooms) : `<div class="finance-empty"><div class="finance-empty-icon"><i class="fa fa-broom"></i></div>
      ${st.rooms.length ? '<p>No rooms here</p><span>Choose All to see every room.</span>'
        : '<p>Nothing to clean now</p><span>Rooms show here after check-out, and each day while a guest stays.</span>'}</div>`;
    paintDaily();
    renderBar();
  }

  function renderBar() {
    const n = st.picked.size, left = st.rooms.filter(isOpen).length;
    $('#hhk-bar').classList.toggle('is-on', n > 0);
    $('#hhk-bar').innerHTML = n ? `<b>${plural(n, 'room')} selected</b>
      <button type="button" class="htl-btn" data-hhk="clear" title="Select no rooms">Clear</button>
      <button type="button" class="htl-btn is-main" data-hhk="assign" title="Choose who cleans the selected rooms"><i class="fa fa-user"></i> Choose cleaner</button>`
      : `<span>${left} to clean, ${st.rooms.length - left} done today</span>`;
  }

  /** Only the row changes, so the list does not jump. */
  function setPicked(ids, on) {
    ids.forEach(id => {
      st.picked[on ? 'add' : 'delete'](id);
      const row = $(`#hhk-list tr[data-id="${id}"]`);
      const check = row?.querySelector('.hhk-check');
      if (!check) return;
      row.classList.toggle('is-on', on);
      check.setAttribute('aria-pressed', String(on));
      check.firstElementChild.className = `fa ${on ? 'fa-circle-check' : 'fa-circle'}`;
    });
    renderBar();
  }

  // ── Actions ─────────────────────────────────────────────────────────────
  const DONE = { start: r => `Room ${r.name}: cleaning started`, finish: r => `Room ${r.name} is clean`, undo: r => `Room ${r.name} is back on the list` };

  async function act(what, room, btn) {
    if (busy) return;
    busy = true;
    btn.disabled = true;
    btn.querySelector('i').className = 'fa fa-spinner fa-spin';
    let res;
    try { res = await API.hotelHousekeepingDo(room.id, what, { today: today() }); } catch { res = { status: 0 }; } finally { busy = false; }
    if (res.status === 200) {
      toast(DONE[what](room), 'success');
      st.shown = ''; // always redraw: the button still shows a spinner
      show(res.body.data);
    } else {
      toast(errorOf(res, 'Could not save. Try again.'), 'error');
      render();
      loadList(true); // somebody else may have changed it
    }
  }

  async function setDaily(on) {
    if (busy) { $('#hhk-daily').checked = !on; return; }
    busy = true;
    $('#hhk-daily').disabled = true;
    let res;
    try { res = await API.hotelHousekeepingSettings({ daily: on, today: today() }); } catch { res = { status: 0 }; } finally { busy = false; $('#hhk-daily').disabled = false; }
    if (res.status === 200) {
      toast(on ? 'Daily cleaning is on' : 'Daily cleaning is off', 'success');
      show(res.body.data);
    } else {
      $('#hhk-daily').checked = !on;
      toast(errorOf(res, 'Could not save. Try again.'), 'error');
    }
  }

  // ── Assign window ───────────────────────────────────────────────────────
  const names = () => [...(st.me ? [st.me] : []), ...st.staff.filter(n => !same(n, st.me))];

  function drawNames() {
    const q = w.q.toLowerCase();
    const found = names().filter(n => n.toLowerCase().includes(q));
    const isNew = w.q && !names().some(n => same(n, w.q));
    const tile = (value, title, small, attr) => {
      const on = w.name === value;
      return `<button type="button" class="hbk-pack${on ? ' is-on' : ''}" aria-pressed="${on}" ${attr}><i class="fa ${on ? 'fa-circle-check' : 'fa-circle'}"></i><b>${escHtml(title)}</b>${small ? `<small>${small}</small>` : ''}</button>`;
    };
    $('#hhk-names').innerHTML = found.map(n => tile(n, n, same(n, st.me) ? 'You' : '', `data-name="${escAttr(n)}"`)).join('')
      + (isNew ? tile(w.q, w.q, 'New name', `data-name="${escAttr(w.q)}"`) : '')
      + (!w.q && w.rooms.some(r => r.staff) ? tile(null, 'Nobody', 'Take the cleaner off', 'data-nobody') : '');
  }

  function openAssign(ids) {
    if (busy) return;
    const rooms = st.rooms.filter(r => ids.includes(r.id) && isOpen(r));
    if (!rooms.length) return;
    const now = rooms[0].staff;
    w = { rooms, q: '', name: now && rooms.every(r => same(r.staff, now)) ? names().find(n => same(n, now)) : undefined };
    $('#hhk-title').textContent = rooms.length === 1 ? `Cleaner for Room ${rooms[0].name}` : `Cleaner for ${rooms.length} Rooms`;
    $('#hhk-name').value = '';
    showError('');
    drawNames();
    _rstPoWinShow($('#hhk-modal'));
    if (matchMedia('(hover: hover)').matches) $('#hhk-name').focus(); // on a phone the keyboard would hide the names
  }

  function close() {
    if (busy) return;
    _rstPoWinHide($('#hhk-modal'));
    w = null;
  }

  function showError(msg) {
    $('#hhk-err').textContent = msg;
    $('#hhk-err').style.display = msg ? '' : 'none';
  }

  function choose(name) {
    w.name = name;
    showError('');
    drawNames();
    $('#hhk-names .is-on')?.focus({ preventScroll: true });
  }

  async function save() {
    if (busy || !w) return;
    if (w.name === undefined) return showError('Choose who will clean, or type a name.');
    busy = true;
    const { rooms, name } = w;
    const done = _rstPoBtnBusy($('#hhk-save'), 'Saving...');
    let res;
    try { res = await API.hotelHousekeepingAssign({ rooms: rooms.map(r => r.id), staff: name, today: today() }); } catch { res = { status: 0 }; } finally { busy = false; done(); }
    if (res.status !== 200) return showError(errorOf(res, 'Could not save. Try again.'));
    close();
    toast(name === null ? 'The cleaner is taken off' : `${name} cleans ${rooms.length === 1 ? `room ${rooms[0].name}` : plural(rooms.length, 'room')}`, 'success');
    st.picked.clear();
    st.shown = '';
    show(res.body.data);
  }

  // ── Wiring ──────────────────────────────────────────────────────────────
  $('#hhk-seg').addEventListener('click', e => {
    const b = e.target.closest('[data-part]');
    if (!b || busy || b.dataset.part === part) return;
    part = b.dataset.part;
    load();
  });
  $('#hhk-tabs').addEventListener('click', e => {
    const tab = e.target.closest('[data-who]');
    if (!tab || busy) return;
    st.who = tab.dataset.who;
    st.picked.clear(); // never assign a room that is not on screen
    render();
  });
  $('#hhk-list').addEventListener('click', e => {
    const btn = e.target.closest('[data-hhk]');
    const what = btn?.dataset.hhk;
    if (what === 'retry') { loadList(); return; }
    if (busy) return;
    if (what === 'group') {
      const ids = st.rooms.filter(r => r.group === btn.dataset.group && inFilter(r)).map(r => r.id);
      setPicked(ids, !ids.every(id => st.picked.has(id)));
      return;
    }
    const room = st.rooms.find(r => r.id === Number(e.target.closest('[data-id]')?.dataset.id));
    if (!room) return;
    if (what === 'who') openAssign([room.id]);
    else if (what === 'problem') window.HotelProblems.report(room);
    else if (DONE[what]) act(what, room, btn);
    else if (isOpen(room)) setPicked([room.id], !st.picked.has(room.id));
  });
  $('#hhk-bar').addEventListener('click', e => {
    const what = e.target.closest('[data-hhk]')?.dataset.hhk;
    if (what === 'clear') setPicked([...st.picked], false);
    else if (what === 'assign') openAssign([...st.picked]);
  });
  $('#hhk-daily').addEventListener('change', e => setDaily(e.target.checked));
  $('#hhk-name').addEventListener('input', e => {
    w.q = e.target.value.trim();
    const found = names().filter(n => n.toLowerCase().includes(w.q.toLowerCase()));
    // Chosen while typing when it is clear who is meant
    w.name = !w.q ? undefined : names().find(n => same(n, w.q)) ?? (found.length ? (found.length === 1 ? found[0] : undefined) : w.q);
    showError('');
    drawNames();
  });
  $('#hhk-name').addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); save(); } });
  $('#hhk-names').addEventListener('click', e => {
    const tile = e.target.closest('.hbk-pack');
    if (tile && !busy) choose('nobody' in tile.dataset ? null : tile.dataset.name);
  });
  $('#hhk-names').addEventListener('dblclick', e => { if (e.target.closest('.hbk-pack')) save(); });
  $('#hhk-save').addEventListener('click', save);
  ['#hhk-cancel', '#hhk-close'].forEach(id => $(id).addEventListener('click', close));
  $('#hhk-modal').addEventListener('mousedown', e => { if (e.target.id === 'hhk-modal') close(); });

  return { load, reset, countProblems, changed };
})();
