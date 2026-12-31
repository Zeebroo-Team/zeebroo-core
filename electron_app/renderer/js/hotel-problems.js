'use strict';

// Hotel > Housekeeping > Problems: what is broken in the rooms, and the window to report and fix it.
// Server side: Modules/Hotel RoomProblemApiController. Every answer has
// all open problems and one page of the fixed ones.
// js/hotel-housekeeping.js switches between the parts and refreshes the open one.
window.HotelProblems = (() => {
  const Pager = window.HotelPager;
  const { errorOf, today, floorLabel, twoLines } = window.HotelTab;
  const IDEAS = ['Tap leaks', 'No hot water', 'Light does not work', 'Air conditioner does not work', 'TV does not work', 'Something is missing'];
  const AFTER = [
    ['dirty', 'Needs cleaning', 'Goes on the cleaning list'],
    ['clean', 'Clean', 'Ready for a guest'],
    ['out_of_order', 'Still out of order', 'Nobody can check in'],
  ];

  const st = { open: [], fixed: [], fixed_meta: null, rooms: [], list: 'open', page: 1, loaded: false, shown: '', seq: 0 };
  let busy = false;
  let w = null; // the window: { step, room, picked, q, note, block, problem, after, own }

  const when = iso => iso ? new Date(iso).toLocaleString([], { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' }) : '-';

  const paging = () => ({ page: st.page, per_page: Pager.size() }); // of the fixed ones

  // ── Loading ─────────────────────────────────────────────────────────────
  async function load(quiet = false) {
    const seq = ++st.seq;
    if (!quiet && !st.loaded) $('#hpb-list').innerHTML = '<div class="finance-loading"><i class="fa fa-spinner fa-spin"></i> Loading...</div>';
    const res = await API.hotelProblems(paging()).catch(() => ({ status: 0 }));
    if (seq !== st.seq) return true;
    if (res.status === 200 && res.body?.data) { show(res.body.data); return true; }
    if (quiet) return false; // keep the last list on screen
    clear();
    $('#hpb-list').innerHTML = `<div class="finance-empty"><div class="finance-empty-icon"><i class="fa fa-triangle-exclamation"></i></div>
      <p>${escHtml(errorOf(res, 'Could not load the problems'))}</p>
      <button type="button" class="htl-btn" data-hpb="retry">Try again</button></div>`;
    return false;
  }

  function show(data) {
    st.seq++;
    Object.assign(st, data, { loaded: true, page: data.fixed_meta.current_page });
    window.HotelHousekeeping.countProblems(st.open.length);
    const key = JSON.stringify(data);
    if (key === st.shown) return;
    st.shown = key;
    render();
  }

  function clear() {
    Object.assign(st, { open: [], fixed: [], fixed_meta: null, rooms: [], loaded: false, shown: '' });
    $('#hpb-list').innerHTML = '';
    paintTabs();
  }

  function reset() {
    st.seq++;
    st.list = 'open';
    st.page = 1;
    clear();
    if (w && !busy) close();
  }

  // ── List ────────────────────────────────────────────────────────────────
  function paintTabs() {
    $$('#hpb-tabs [data-list]').forEach(b => {
      const on = b.dataset.list === st.list;
      b.classList.toggle('active', on);
      b.setAttribute('aria-pressed', String(on));
    });
    $('#hpb-tabs [data-list="open"] .rst-tab-cnt').textContent = st.open.length || '';
    const fixed = st.list === 'fixed';
    Pager.paint($('#hpb-pager'), !st.loaded ? null : fixed ? st.fixed_meta : Pager.all(st.open.length), fixed ? ['fixed problem', 'fixed problems'] : ['open problem', 'open problems'], { fixed: !fixed });
  }

  /** One line per problem. The fixed list also shows who fixed it and what was done. */
  function rowHtml(p) {
    const [tone, stage] = p.fixed_at ? ['clean', 'Fixed'] : p.is_out_of_order ? ['ooo', 'Out of order'] : ['dirty', 'Open'];
    const floor = floorLabel(p), none = '<span class="htl-none">-</span>';
    const who = (label, name, at) => `<td class="hpb-col-who" data-label="${label}"><div>${twoLines(name || '-', when(at))}</div></td>`;
    return `<tr class="is-done" data-id="${p.id}">
      <td class="htl-col-room"><div><span class="htl-room-no" title="${escAttr(p.room_name)}">${escHtml(p.room_name)}</span></div></td>
      <td class="htl-col-floor${floor ? '' : ' is-none'}" data-label="Floor">${floor ? `<span title="${escAttr(floor)}">${escHtml(floor)}</span>` : none}</td>
      <td class="hhk-col-status"><span class="htl-pill is-${tone}">${stage}</span></td>
      <td class="hpb-note" data-label="Problem"><div>${escHtml(p.note)}</div></td>
      ${who('Reported by', p.reported_by, p.reported_at)}
      ${p.fixed_at ? `${who('Fixed by', p.fixed_by, p.fixed_at)}<td class="hpb-note${p.fix_note ? '' : ' is-none'}" data-label="What was done">${p.fix_note ? `<div>${escHtml(p.fix_note)}</div>` : none}</td>` : ''}
      <td class="hhk-acts"><div>${p.fixed_at ? '<button type="button" class="htl-btn" data-hpb="reopen" title="It is not fixed after all"><i class="fa fa-rotate-left"></i> Open again</button>'
        : '<button type="button" class="htl-btn is-main" data-hpb="fix" title="Mark this problem as fixed"><i class="fa fa-check"></i> Fixed</button>'}</div></td>
    </tr>`;
  }

  function render() {
    paintTabs();
    const rows = st[st.list];
    const heads = ['Room', 'Floor', 'Status', 'Problem', 'Reported by', ...(st.list === 'fixed' ? ['Fixed by', 'What was done'] : []), ''];
    $('#hpb-list').innerHTML = rows.length ? `<div class="htl-rooms"><table class="htl-table hhk-table"><thead><tr>${heads.map(h => `<th>${h}</th>`).join('')}</tr></thead><tbody>${rows.map(rowHtml).join('')}</tbody></table></div>`
      : `<div class="finance-empty"><div class="finance-empty-icon"><i class="fa fa-screwdriver-wrench"></i></div>
        ${st.list === 'open' ? '<p>No open problems</p><span>Click Report Problem when something in a room is broken.</span>' : '<p>Nothing fixed yet</p><span>Fixed problems show here.</span>'}</div>`;
  }

  // ── Window ──────────────────────────────────────────────────────────────
  const tile = (on, attr, title, small) => `<button type="button" class="hbk-pack${on ? ' is-on' : ''}" aria-pressed="${on}" ${attr}>
    <i class="fa ${on ? 'fa-circle-check' : 'fa-circle'}"></i><b>${escHtml(title)}</b>${small ? `<small>${escHtml(small)}</small>` : ''}</button>`;
  const top = (icon, name, small) => `<div class="hbk-sum-top"><span class="htl-card-ico"><i class="fa ${icon}"></i></span>
    <div class="hbk-sum-name">Room ${escHtml(name)}</div>${small ? `<div class="hbl-sub">${escHtml(small)}</div>` : ''}</div>`;
  const button = (act, text, main) => `<button type="button" class="${main ? 'po-btn-primary' : 'po-btn-ghost'}" data-hpb-act="${act}">${text}</button>`;

  const roomTiles = () => {
    const q = w.q.toLowerCase();
    const found = st.rooms.filter(r => `${r.name} ${r.floor || ''}`.toLowerCase().includes(q));
    return found.map(r => tile(w.picked === r.id, `data-room="${r.id}"`, r.name, [r.floor && `Floor: ${r.floor}`, r.is_out_of_order && 'Out of order'].filter(Boolean).join(' - '))).join('')
      || `<p class="htl-hint">${st.rooms.length ? 'No room found.' : 'Add your rooms in Rooms & Rates first.'}</p>`;
  };

  const STEPS = {
    room: {
      title: 'Report a Problem',
      html: () => `<input type="text" class="po-field-input" id="hpb-find" autocomplete="off" placeholder="Search room or floor..." aria-label="Search room or floor" value="${escAttr(w.q)}">
        <div class="hbk-packs hpb-packs" id="hpb-rooms">${roomTiles()}</div>`,
      foot: () => button('close', 'Cancel') + button('next', 'Continue', true),
    },
    problem: {
      title: 'Report a Problem',
      html: () => `${top('fa-screwdriver-wrench', w.room.name, '')}
        <label class="mac-field"><span>What is wrong? <span class="mac-required">*</span></span><textarea class="po-field-input" id="hpb-note" rows="3" maxlength="500">${escHtml(w.note)}</textarea></label>
        <div class="htl-chips hpb-ideas">${IDEAS.map(t => `<button type="button" class="htl-chip" data-idea="${escAttr(t)}">${escHtml(t)}</button>`).join('')}</div>
        <label class="hbk-group hpb-switch"><span><b>Mark out of order</b><small>${w.room.is_occupied ? 'A guest is in this room, so it stays in use'
          : w.room.is_out_of_order ? 'This room is out of order already' : 'Nobody can check in until it is fixed'}</small></span>
          <input type="checkbox" class="mac-switch" id="hpb-block" role="switch"${w.block || w.room.is_out_of_order ? ' checked' : ''}${w.room.is_occupied || w.room.is_out_of_order ? ' disabled' : ''}></label>`,
      foot: () => (w.own ? button('close', 'Cancel') : button('back', 'Back')) + button('report', 'Report', true),
    },
    fix: {
      title: 'Problem Fixed',
      html: () => `${top('fa-check', w.problem.room_name, w.problem.note)}
        ${w.problem.is_out_of_order ? `<div class="hbk-head">The room is now</div><div class="hbk-packs hpb-packs">${AFTER.map(([key, title, small]) => tile(w.after === key, `data-after="${key}"`, title, small)).join('')}</div>` : ''}
        <label class="mac-field">What was done (optional)<textarea class="po-field-input" id="hpb-done" rows="2" maxlength="500">${escHtml(w.note)}</textarea></label>`,
      foot: () => button('close', 'Cancel') + button('fix', 'Fixed', true),
    },
  };

  function draw(slide = '') {
    const step = STEPS[w.step];
    $('#hpb-title').textContent = step.title;
    $('#hpb-form').className = slide;
    $('#hpb-form').innerHTML = step.html();
    $('#hpb-footer').innerHTML = step.foot();
    showError('');
  }

  /** Same window, new step: it glides to the new size. */
  function go(step, slide) {
    w.step = step;
    macGlideSize($('#hpb-window'), () => draw(slide));
    focusFirst();
  }

  // On a phone the keyboard would hide half of the window
  const focusFirst = () => { if (matchMedia('(hover: hover)').matches) $('#hpb-form input[type=text], #hpb-form textarea')?.focus({ preventScroll: true }); };

  function open(next) {
    w = { picked: null, q: '', note: '', block: false, ...next };
    draw();
    _rstPoWinShow($('#hpb-modal'));
    focusFirst();
  }

  function close() {
    if (busy) return;
    _rstPoWinHide($('#hpb-modal'));
    w = null;
  }

  function showError(msg) {
    $('#hpb-err').textContent = msg;
    $('#hpb-err').style.display = msg ? '' : 'none';
    if (msg) $('#hpb-err').scrollIntoView({ block: 'nearest' });
  }

  /** room: from a row of the cleaning list; without it the first step asks for the room. */
  let opening = false;
  async function report(room, btn) {
    if (opening || busy) return;
    if (room) return open({ step: 'problem', room, own: true });
    opening = true;
    const icon = btn.querySelector('i'), was = icon.className;
    icon.className = 'fa fa-spinner fa-spin';
    btn.disabled = true;
    const ok = await load(true); // the rooms, and who is in them now
    opening = false;
    btn.disabled = false;
    icon.className = was;
    if (ok && st.loaded) open({ step: 'room' });
    else toast('Could not load the rooms. Check the internet and try again.', 'error');
  }

  function next() {
    const room = st.rooms.find(r => r.id === w.picked);
    if (!room) return showError('Choose the room.');
    w.room = room;
    w.block = w.block && !room.is_occupied;
    go('problem', 'htl-slide-next');
  }

  async function send(btn, call, done) {
    busy = true;
    const restore = _rstPoBtnBusy(btn, 'Saving...');
    let res;
    try { res = await call(); } catch { res = { status: 0 }; } finally { busy = false; restore(); }
    if (res.status !== 200) {
      showError(errorOf(res, 'Could not save. Try again.'));
      load(true); // somebody else may have changed it
      return;
    }
    close();
    toast(done, 'success');
    show(res.body.data);
    window.HotelHousekeeping.changed();
  }

  function act(what, btn) {
    if (busy) return;
    if (what === 'close') close();
    else if (what === 'next') next();
    else if (what === 'back') go('room', 'htl-slide-back');
    else if (what === 'report') {
      const { room } = w, note = w.note.trim(), block = w.block && !room.is_occupied && !room.is_out_of_order;
      if (!note) { showError('Write what is wrong.'); $('#hpb-note').focus(); return; }
      send(btn, () => API.hotelProblemReport({ room_id: room.id, note, out_of_order: block, today: today(), ...paging() }), `Problem reported for room ${room.name}`);
    } else if (what === 'fix') {
      const { problem } = w;
      send(btn, () => API.hotelProblemDo(problem.id, 'fix', { condition: problem.is_out_of_order ? w.after : null, fix_note: w.note.trim() || null, today: today(), ...paging() }), `Room ${problem.room_name}: problem fixed`);
    }
  }

  async function reopen(problem, btn) {
    if (busy) return;
    busy = true;
    btn.disabled = true;
    btn.querySelector('i').className = 'fa fa-spinner fa-spin';
    let res;
    try { res = await API.hotelProblemDo(problem.id, 'reopen', paging()); } catch { res = { status: 0 }; } finally { busy = false; }
    if (res.status !== 200) { toast(errorOf(res, 'Could not save. Try again.'), 'error'); render(); return; }
    toast(`Room ${problem.room_name}: problem is open again`, 'success');
    st.shown = '';
    show(res.body.data);
  }

  // ── Wiring ──────────────────────────────────────────────────────────────
  $('#hpb-tabs').addEventListener('click', e => {
    const tab = e.target.closest('[data-list]');
    if (!tab || busy) return;
    st.list = tab.dataset.list;
    if (st.loaded) render(); else paintTabs();
  });
  Pager.mount($('#hpb-pager'), page => { st.page = page; load(); }, $('#hpb-list'));
  $('#hpb-list').addEventListener('click', e => {
    const btn = e.target.closest('[data-hpb]');
    if (!btn) return;
    if (btn.dataset.hpb === 'retry') { load(); return; }
    const id = Number(btn.closest('[data-id]').dataset.id);
    const problem = [...st.open, ...st.fixed].find(p => p.id === id);
    if (!problem || busy) return;
    if (btn.dataset.hpb === 'reopen') { reopen(problem, btn); return; }
    // Another open problem in the same room: it is probably still out of order
    const more = st.open.some(p => p.id !== id && p.room_id === problem.room_id);
    open({ step: 'fix', problem, after: more ? 'out_of_order' : 'dirty' });
  });
  $('#hpb-report').addEventListener('click', e => report(null, e.currentTarget));
  $('#hpb-footer').addEventListener('click', e => { const b = e.target.closest('[data-hpb-act]'); if (b) act(b.dataset.hpbAct, b); });
  $('#hpb-close').addEventListener('click', close);
  $('#hpb-modal').addEventListener('mousedown', e => { if (e.target.id === 'hpb-modal') close(); });
  $('#hpb-form').addEventListener('input', e => {
    if (e.target.id === 'hpb-find') {
      w.q = e.target.value.trim();
      $('#hpb-rooms').innerHTML = roomTiles();
    } else if (e.target.id === 'hpb-block') w.block = e.target.checked;
    else w.note = e.target.value;
    showError('');
  });
  $('#hpb-form').addEventListener('click', e => {
    if (busy) return;
    const hit = key => e.target.closest(`[data-${key}]`)?.dataset[key];
    if (hit('room')) {
      w.picked = Number(hit('room'));
      $('#hpb-rooms').innerHTML = roomTiles();
      $('#hpb-rooms .is-on').focus({ preventScroll: true });
      showError('');
    } else if (hit('after')) {
      w.after = hit('after');
      draw();
      $('#hpb-form .hbk-pack.is-on').focus({ preventScroll: true });
    } else if (hit('idea')) {
      w.note = (w.note.trim() ? `${w.note.trim()}, ${hit('idea')}` : hit('idea')).slice(0, 500);
      $('#hpb-note').value = w.note;
      showError('');
    }
  });
  $('#hpb-form').addEventListener('dblclick', e => { if (e.target.closest('[data-room]') && !busy) next(); });
  $('#hpb-form').addEventListener('keydown', e => {
    if (e.key !== 'Enter' || e.target.id !== 'hpb-find') return;
    e.preventDefault();
    const found = $$('#hpb-rooms [data-room]');
    if (found.length === 1) w.picked = Number(found[0].dataset.room); // typed the whole number
    next();
  });

  return { load, reset, report };
})();
