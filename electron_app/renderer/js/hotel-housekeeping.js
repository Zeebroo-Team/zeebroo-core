'use strict';

// Hotel > Housekeeping: the rooms to clean today, who cleans them, start and finish.
// Server side: Modules/Hotel HousekeepingApiController. Every answer is the whole list, without
// guest names or prices. Cleaners also use this on a phone, so it has big buttons and one column.
window.HotelHousekeeping = (() => {
  const { errorOf, plural, today } = window.HotelTab;
  const LIVE_MS = 30000;
  const GROUPS = [
    { key: 'first',    title: 'Clean first', text: 'Guests arrive today and need these rooms' },
    { key: 'to_clean', title: 'To clean',    text: 'Other dirty rooms' },
    { key: 'daily',    title: 'Daily clean', text: 'The guest stays another night' },
    { key: 'done',     title: 'Done today',  text: '' },
  ];

  const st = { rooms: [], staff: [], me: null, daily: true, who: 'all', picked: new Set(), loaded: false, shown: '', seq: 0, timer: null, loading: false };
  let busy = false;
  let w = null; // the assign window: { rooms, q, name } - name: undefined not chosen, null nobody

  const same = (a, b) => !!a && !!b && a.toLowerCase() === b.toLowerCase();
  const isOpen = r => r.group !== 'done';
  const clock = iso => new Date(iso).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
  const FILTERS = { all: () => true, mine: r => same(r.staff, st.me), none: r => !r.staff && isOpen(r) };
  const inFilter = r => (FILTERS[st.who] || (x => same(x.staff, st.who.slice(5))))(r); // 'name:Kamal'

  // ── Loading ─────────────────────────────────────────────────────────────
  /** quiet: the automatic refresh, which must not disturb what is on screen. */
  async function load(quiet = false) {
    const seq = ++st.seq;
    if (!quiet) {
      clearInterval(st.timer);
      st.timer = setInterval(tick, LIVE_MS);
      if (!st.loaded) $('#hhk-list').innerHTML = '<div class="finance-loading"><i class="fa fa-spinner fa-spin"></i> Loading...</div>';
    }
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

  function tick() {
    if (!$('#panel-hotel').classList.contains('active') || $('#hotel-housekeeping-view').style.display === 'none') {
      clearInterval(st.timer);
      return;
    }
    if (!document.hidden && !st.loading && !busy) load(true);
  }

  function show(data) {
    st.seq++; // a list that was asked for before this one is old now
    st.loading = false;
    Object.assign(st, data, { loaded: true });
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
    $('#hhk-daily-wrap').hidden = true;
  }

  /** Another business: forget its rooms. */
  function reset() {
    st.seq++;
    clearInterval(st.timer);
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

  function cardHtml(r) {
    const done = r.group === 'done', on = st.picked.has(r.id);
    const [tone, stage] = done ? ['is-ready', 'Clean'] : r.started_at ? ['', 'Being cleaned'] : ['is-dirty', 'To clean'];
    const row = (label, value) => `<div class="htl-card-row"><span>${label}</span><b>${value}</b></div>`;
    return `<div class="htl-card hhk-card${on ? ' is-on' : ''}${done ? ' is-done' : ''}" data-id="${r.id}">
      <div class="htl-card-top"><span class="htl-card-ico"><i class="fa ${done ? 'fa-check' : 'fa-broom'}"></i></span>
        <div class="htl-info"><div class="htl-card-name">${escHtml(r.name)}</div>
          <div class="htl-card-sub">${escHtml([r.floor && `Floor: ${r.floor}`, r.type_name].filter(Boolean).join(' - ') || 'Room')}</div></div>
        <span class="hbk-stage ${tone}">${stage}</span>
        ${done ? '' : `<button type="button" class="hhk-check" data-hhk="pick" aria-pressed="${on}" aria-label="Select room ${escAttr(r.name)}"><i class="fa ${on ? 'fa-circle-check' : 'fa-circle'}"></i></button>`}
      </div>
      <div class="htl-card-group">
        ${row('Why', escHtml(r.reason))}
        ${done ? row('Cleaned by', escHtml(r.staff || '-')) + row('At', escHtml(clock(r.done_at)))
          : row('Cleaner', `<button type="button" class="hhk-who" data-hhk="who">${escHtml(r.staff || 'Choose')} <i class="fa fa-chevron-right"></i></button>`)
            + (r.started_at ? row('Started', escHtml(clock(r.started_at))) : '')}
      </div>
      <div class="htl-card-acts">${done ? '<button type="button" class="htl-btn" data-hhk="undo"><i class="fa fa-rotate-left"></i> Undo</button>'
        : `${r.started_at ? '' : '<button type="button" class="htl-btn" data-hhk="start"><i class="fa fa-play"></i> Start cleaning</button>'}
          <button type="button" class="htl-btn is-main" data-hhk="finish"><i class="fa fa-check"></i> Clean</button>`}</div>
    </div>`;
  }

  function render() {
    renderTabs();
    const rooms = st.rooms.filter(inFilter);
    $('#hhk-list').innerHTML = GROUPS.map(g => {
      const mine = rooms.filter(r => r.group === g.key);
      return mine.length ? `<section class="htl-floor"><div class="htl-floor-head">${g.title}<span>${[plural(mine.length, 'room'), g.text].filter(Boolean).join(' - ')}</span>
        ${g.key === 'done' ? '' : `<button type="button" class="hhk-link" data-hhk="group" data-group="${g.key}">Select all</button>`}</div>
        <div class="htl-cards">${mine.map(cardHtml).join('')}</div></section>` : '';
    }).join('') || `<div class="finance-empty"><div class="finance-empty-icon"><i class="fa fa-broom"></i></div>
      ${st.rooms.length ? '<p>No rooms here</p><span>Choose All to see every room.</span>'
        : '<p>Nothing to clean now</p><span>Rooms show here after check-out, and each day while a guest stays.</span>'}</div>`;
    $('#hhk-daily').checked = st.daily;
    $('#hhk-daily-wrap').hidden = !hasMemberPerm('hotel_rooms');
    renderBar();
  }

  function renderBar() {
    const n = st.picked.size, left = st.rooms.filter(isOpen).length;
    $('#hhk-bar').classList.toggle('is-on', n > 0);
    $('#hhk-bar').innerHTML = n ? `<b>${plural(n, 'room')} selected</b>
      <button type="button" class="htl-btn" data-hhk="clear">Clear</button>
      <button type="button" class="htl-btn is-main" data-hhk="assign"><i class="fa fa-user"></i> Choose cleaner</button>`
      : `<span>${left} to clean, ${st.rooms.length - left} done today</span>`;
  }

  /** Only the card changes, so the list does not jump. */
  function setPicked(ids, on) {
    ids.forEach(id => {
      st.picked[on ? 'add' : 'delete'](id);
      const card = $(`#hhk-list .hhk-card[data-id="${id}"]`);
      const check = card?.querySelector('.hhk-check');
      if (!check) return;
      card.classList.toggle('is-on', on);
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
      load(true); // somebody else may have changed it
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
    if (what === 'retry') { load(); return; }
    if (busy) return;
    if (what === 'group') {
      const ids = st.rooms.filter(r => r.group === btn.dataset.group && inFilter(r)).map(r => r.id);
      setPicked(ids, !ids.every(id => st.picked.has(id)));
      return;
    }
    const room = st.rooms.find(r => r.id === Number(e.target.closest('[data-id]')?.dataset.id));
    if (!room) return;
    if (what === 'who') openAssign([room.id]);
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

  return { load, reset };
})();
