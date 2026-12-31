'use strict';

// Hotel > Overview: the hotel right now, and the window with the guests who are in it, as a drawing
// of the hotel (floors, rooms and the people in them) or as a list. The chosen guests can get an
// email: js/hotel-guest-mail.js.
// Server side: Modules/Hotel OverviewApiController. Load after hotel-bookings.js and hotel-guest-mail.js.
window.HotelOverview = (() => {
  const { errorOf, plural, today, niceDate, floorLabel, byFloor, twoLines } = window.HotelTab;
  const { stage } = window.HotelBookings;
  const Mail = window.HotelGuestMail;
  const POLL = 60000;
  const MAX_PEOPLE = 4; // drawn in one room, then a number
  const SHORT = { day: 'numeric', month: 'short' };
  const st = { data: null, shown: '', seq: 0 };
  const page = $('#htv-page'), modal = $('#htv-modal'), form = $('#htv-form'), win = $('#htv-window'), footer = $('#htv-footer');
  let w = null; // the window: { step: guests | mail, view, q, chosen: booking ids, draft }
  let opening = false, asking = false;

  const onScreen = () => $('#panel-hotel').classList.contains('active') && $('#panel-hotel').dataset.view === 'overview';
  const windowOpen = () => modal.style.display !== 'none';

  // ── Page ────────────────────────────────────────────────────────────────
  async function load() {
    const seq = ++st.seq;
    if (!st.data) page.innerHTML = '<div class="finance-loading"><i class="fa fa-spinner fa-spin"></i> Loading overview...</div>';
    const res = await API.hotelOverview(today()).catch(() => ({ status: 0 }));
    if (seq !== st.seq) return;
    if (res.status !== 200) {
      st.data = null;
      st.shown = '';
      page.innerHTML = `<div class="finance-empty"><div class="finance-empty-icon"><i class="fa fa-triangle-exclamation"></i></div>
        <p>${escHtml(errorOf(res, 'Could not load the overview'))}</p><button type="button" class="htl-btn" data-htv="retry">Try again</button></div>`;
      return;
    }
    st.data = res.body.data;
    render();
  }

  function reset() {
    st.seq++;
    st.data = null;
    st.shown = '';
    page.innerHTML = '';
    if (windowOpen()) hide();
  }

  const clock = () => new Date().toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
  const greeting = () => { const h = new Date().getHours(); return h < 12 ? 'Good morning' : h < 17 ? 'Good afternoon' : 'Good evening'; };

  /** act: where a click goes. Without it, or without the permission, it is only a number. */
  function card(icon, tone, value, label, small, act = '', hint = '') {
    const inside = `<span class="htv-ico is-${tone}"><i class="fa ${icon}"></i></span><span class="htv-card-text"><b>${value}</b><span>${label}</span><small>${small}</small></span>`;
    return act ? `<button type="button" class="htv-card" data-htv="${act}" title="${hint}">${inside}<i class="fa fa-chevron-right htv-go"></i></button>` : `<div class="htv-card">${inside}</div>`;
  }

  function moveList(title, rows, none, dateOf) {
    return `<section class="htv-panel"><h3>${title}</h3>${rows.length ? rows.map(b => {
      const [tone, words] = stage(b);
      return `<button type="button" class="htv-move" data-booking="${b.id}" title="Open this booking"><span class="htl-info"><b>${escHtml(b.name)}</b><small>${escHtml(b.rooms)} · ${plural(b.guests, 'guest')}</small></span>
        <span class="htv-when">${niceDate(dateOf(b), SHORT)}<small class="htl-state is-${tone}">${words}</small></span></button>`;
    }).join('') : `<p class="htv-none">${none}</p>`}</section>`;
  }

  function render() {
    const { rooms, guests, moves, housekeeping, desk } = st.data;
    const can = hasMemberPerm;
    const full = rooms.total ? Math.round(rooms.occupied / rooms.total * 100) : 0;
    const hero = `<span class="htv-hero-ico"><i class="fa fa-users"></i></span><span class="htv-hero-text"><span>Guests in the hotel now</span><b>${guests.people}</b>
        <small>${guests.people ? `In ${plural(rooms.occupied, 'room')}, ${plural(guests.bookings, 'booking')}` : 'Guests appear here after check-in'}</small></span>`;
    const html = `
      <header class="htv-head"><div><h2>${greeting()}</h2><p>${niceDate(today(), { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })}</p></div>
        <div class="htv-clock" id="htv-clock" aria-label="Time now"></div></header>
      <div class="htv-top">
        ${desk ? `<button type="button" class="htv-hero" data-htv="guests" title="See who is in each room">${hero}<span class="htv-hero-go">See guests <i class="fa fa-chevron-right"></i></span></button>` : `<div class="htv-hero">${hero}</div>`}
        <section class="htv-panel htv-full"><h3>Rooms now</h3><div class="htv-full-line"><b>${full}%</b><span>occupied, ${rooms.occupied} of ${plural(rooms.total, 'room')}</span></div>
          <div class="htv-bar" role="img" aria-label="${rooms.occupied} occupied, ${rooms.free} free, ${rooms.out_of_order} out of order">${[['on', rooms.occupied], ['free', rooms.free], ['ooo', rooms.out_of_order]].map(([k, n]) => n ? `<i class="is-${k}" style="flex-grow:${n}"></i>` : '').join('')}</div>
          <div class="htv-key"><span><i class="is-on"></i>${rooms.occupied} occupied</span><span><i class="is-free"></i>${rooms.free} free</span><span><i class="is-ooo"></i>${rooms.out_of_order} out of order</span></div></section>
      </div>
      <div class="htv-cards">
        ${moves ? card('fa-key', 'blue', moves.check_in, 'To check in', 'Today, late guests too', can('hotel_front_desk') ? 'arrivals' : 'bookings', 'Open the guests to check in') : ''}
        ${moves ? card('fa-right-from-bracket', 'orange', moves.check_out, 'To check out', 'Today, late guests too', can('hotel_front_desk') ? 'leaving' : 'bookings', 'Open the guests who leave') : ''}
        ${card('fa-bed', 'green', rooms.free, 'Free rooms', rooms.free === rooms.ready ? 'All clean' : `${rooms.ready} clean, ${rooms.free - rooms.ready} to clean`, can('hotel_rooms') ? 'rooms' : '', 'Open the list of rooms')}
        ${housekeeping ? card('fa-broom', 'orange', housekeeping.to_clean, 'Rooms to clean', 'On the cleaning list', 'housekeeping', 'Open Housekeeping') : ''}
        ${housekeeping ? card('fa-screwdriver-wrench', 'red', housekeeping.problems, 'Room problems', 'Not fixed yet', 'housekeeping', 'Open Housekeeping') : ''}
        ${desk ? card('fa-hand-holding', 'blue', desk.requests, 'Guest requests', 'Waiting', 'requests', 'Open Guest Requests') : ''}
        ${desk ? card('fa-coins', 'green', escHtml(formatMoney(desk.to_pay)), 'Still to pay', 'By guests in the hotel', 'in_house', 'Open the guests in the hotel') : ''}
      </div>
      ${moves ? `<div class="htv-lists">${moveList('Next to arrive', moves.arriving, 'No bookings are waiting to arrive.', b => b.check_in)}${moveList('Next to leave', moves.leaving, 'There are no guests in the hotel.', b => b.check_out)}</div>` : ''}`;
    if (html !== st.shown) { // the same numbers: keep the focus and the hover text
      st.shown = html;
      page.innerHTML = html;
    }
    tick();
  }

  function tick() {
    const el = $('#htv-clock');
    if (el && el.textContent !== clock()) el.textContent = clock();
  }
  setInterval(() => { if (onScreen()) tick(); }, 1000);
  setInterval(() => { if (onScreen() && st.data && !document.hidden && !windowOpen()) load(); }, POLL);

  /** The list only has a few details, the booking window needs all. */
  async function openBooking(id, button) {
    if (opening) return;
    opening = true;
    const done = button?.closest('.mac-footer') ? _rstPoBtnBusy(button, 'Opening...') : null;
    try {
      const res = await API.hotelBooking(id, today()).catch(() => ({ status: 0 }));
      if (res.status !== 200) return void toast(errorOf(res, 'Could not open the booking. Try again.'), 'error');
      if (windowOpen()) hide();
      window.HotelBookings.view(res.body.data);
    } finally { opening = false; done?.(); }
  }

  page.addEventListener('click', e => {
    const booking = e.target.closest('[data-booking]');
    if (booking) return void openBooking(Number(booking.dataset.booking));
    const act = e.target.closest('[data-htv]')?.dataset.htv;
    if (!act) return;
    if (act === 'retry') load();
    else if (act === 'guests') open();
    else if (['arrivals', 'leaving', 'in_house'].includes(act)) window.HotelFrontDesk.show(act);
    else window.HotelTab.go(act);
  });

  // ── The drawing ─────────────────────────────────────────────────────────
  const PERSON = '<svg class="htv-person" viewBox="0 0 20 34" aria-hidden="true"><circle cx="10" cy="7" r="5.5"/><path d="M1.5 34V22a8.5 8 0 0 1 17 0v12z"/></svg>';
  const TREE = '<svg class="htv-tree" viewBox="0 0 80 130" aria-hidden="true"><path class="is-trunk" d="M37 70h6v60h-6z"/><circle cx="40" cy="38" r="30"/><circle cx="22" cy="58" r="20"/><circle cx="58" cy="58" r="20"/><circle class="is-light" cx="31" cy="32" r="14"/></svg>';
  const EMPTY_ROOM = { clean: ['free', 'fa-bed', 'Free'], dirty: ['dirty', 'fa-broom', 'Dirty'], out_of_order: ['ooo', 'fa-screwdriver-wrench', 'Out of order'] };

  function roomHtml(room, guest, chosenIds, dim) {
    const type = room.type_name ? `\n${room.type_name}` : '';
    if (!guest) {
      const [tone, icon, words] = EMPTY_ROOM[room.condition] || EMPTY_ROOM.clean;
      return `<div class="htv-room is-${tone}${dim ? ' is-dim' : ''}" title="${escAttr(`Room ${room.name} - ${words}${type}`)}"><span class="htv-window-pane"><i class="fa ${icon}"></i></span><b>${escHtml(room.name)}</b><small>${words}</small></div>`;
    }
    const n = guest.rooms.find(r => r.room_id === room.id)?.guests ?? null; // null: the booking has more rooms, and does not say who sleeps where
    const people = n === null ? `${plural(guest.guests, 'guest')} in ${plural(guest.rooms.length, 'room')}` : plural(n, 'guest');
    const drawn = Math.min(Math.max(n ?? 1, 1), MAX_PEOPLE);
    const on = chosenIds.has(guest.booking_id);
    return `<button type="button" class="htv-room is-on${on ? ' is-picked' : ''}${dim ? ' is-dim' : ''}" data-guest="${guest.booking_id}" data-room="${room.id}" aria-pressed="${on}" title="${escAttr(`Room ${room.name} - ${guest.name}\n${people}${type}${guest.email === null ? '\nNo email' : ''}`)}">
      <span class="htv-window-pane">${on ? '<i class="fa fa-circle-check htv-check"></i>' : ''}${PERSON.repeat(drawn)}${n > MAX_PEOPLE ? `<em>+${n - MAX_PEOPLE}</em>` : ''}</span><b>${escHtml(room.name)}</b><small>${escHtml(guest.name)}</small></button>`;
  }

  /** The hotel from the front: the top floor first. Also used by the guide. */
  function drawing(rooms, guests, { chosen: ids = new Set(), match = null } = {}) {
    const floors = new Map();
    [...rooms].sort(byFloor).forEach(r => { const f = floorLabel(r); floors.set(f, [...(floors.get(f) || []), r]); });
    const of = new Map(guests.map(g => [g.booking_id, g]));
    return `<div class="htv-scene"><i class="htv-sun" aria-hidden="true"></i><i class="htv-cloud" aria-hidden="true"></i><i class="htv-cloud" aria-hidden="true"></i>
      <div class="htv-site">${TREE}<div class="htv-hotel" style="--rooms:${Math.min(8, Math.max(...[...floors.values()].map(f => f.length)))}"><div class="htv-roof"><span>${escHtml(state._bizName || 'Hotel')}</span></div>
      <div class="htv-walls">${[...floors].reverse().map(([floor, list]) => `<div class="htv-floor"><span class="htv-floor-name">${escHtml(floor || (floors.size > 1 ? 'Other' : 'Rooms'))}</span>
        <div class="htv-rooms">${list.map(r => { const g = of.get(r.booking_id); return roomHtml(r, g, ids, !!match && !(g && match(g))); }).join('')}</div></div>`).join('')}
        <div class="htv-lobby" aria-hidden="true"><em></em><em></em><div class="htv-door"><i></i><i></i></div><em></em><em></em></div></div></div>${TREE}</div><div class="htv-ground" aria-hidden="true"></div></div>`;
  }

  // ── Window: the guests in the hotel ─────────────────────────────────────
  const guests = () => st.data?.desk?.guests || [];
  const chosen = () => guests().filter(g => w.chosen.has(g.booking_id));
  const roomNames = g => g.rooms.map(r => r.name).join(', ') || '-';
  const matches = g => !w.q || [g.name, g.email, g.phone, g.reference, ...g.rooms.map(r => r.name)].some(v => String(v ?? '').toLowerCase().includes(w.q.toLowerCase()));

  const noEmail = '<span class="htv-no-mail">No email</span>';

  function detailHtml() {
    const list = chosen();
    if (!list.length) return '<div class="htv-pick"><i class="fa fa-hand-pointer"></i><p>Click a room with a guest to see who is in it. Click more rooms to email several guests.</p></div>';
    if (list.length > 1) return `<div class="hbk-head">${list.length} chosen</div><div class="hbk-group">${list.map(g => `<div class="hbk-sum-row htv-chosen"><div class="htl-info"><b title="${escAttr(g.name)}">${escHtml(g.name)}</b><small>${escHtml(`${g.rooms.length === 1 ? 'Room' : 'Rooms'} ${roomNames(g)}`)}${g.email ? '' : ` · ${noEmail}`}</small></div>
      <button type="button" class="htl-btn is-icon" data-drop="${g.booking_id}" title="Remove from the chosen guests" aria-label="Remove ${escAttr(g.name)}"><i class="fa fa-xmark"></i></button></div>`).join('')}</div>`;
    const [g] = list;
    const line = (label, value) => `<div class="hbk-sum-row"><span>${label}</span><b>${escHtml(value || '-')}</b></div>`;
    return `<div class="hbk-sum-top"><span class="htl-card-ico"><i class="fa fa-user"></i></span><div class="hbk-sum-name">${escHtml(g.name)}</div><div class="hbl-sub">${escHtml(g.reference)}</div></div>
      <div class="hbk-group">${line(g.rooms.length === 1 ? 'Room' : 'Rooms', roomNames(g))}${line('Guests', String(g.guests))}${line('Phone', g.phone)}${g.email ? line('Email', g.email) : `<div class="hbk-sum-row"><span>Email</span>${noEmail}</div>`}
        ${line('Arrived', niceDate(g.check_in, SHORT))}${line('Leaves', niceDate(g.check_out, SHORT))}</div>`;
  }

  function listHtml() {
    const rows = guests().filter(matches);
    if (!rows.length) return `<div class="htv-pick"><i class="fa fa-magnifying-glass"></i><p>${guests().length ? 'No guests found. Try another name, phone, email or room.' : 'There are no guests in the hotel.'}</p></div>`;
    const cell = v => v ? `<span title="${escAttr(v)}">${escHtml(v)}</span>` : '<span class="htl-none">-</span>';
    return `<div class="htv-table"><table><thead><tr><th></th><th>Guest</th><th>Email</th><th>Phone</th><th>Room</th><th>Leaves</th></tr></thead><tbody>${rows.map(g => `<tr data-guest="${g.booking_id}" tabindex="0" aria-selected="${w.chosen.has(g.booking_id)}">
      <td><i class="fa ${w.chosen.has(g.booking_id) ? 'fa-circle-check' : 'fa-circle'}"></i></td><td>${twoLines(g.name, plural(g.guests, 'guest'))}</td><td>${g.email ? cell(g.email) : noEmail}</td><td>${cell(g.phone)}</td><td><b title="${escAttr(roomNames(g))}">${escHtml(roomNames(g))}</b></td><td>${niceDate(g.check_out, SHORT)}</td></tr>`).join('')}</tbody></table></div>`;
  }

  /** The part under the search. Keeps the scroll position when only the choice changes. */
  function drawBody() {
    const box = $('#htv-body');
    const at = box.querySelector('.htv-scroll')?.scrollTop || 0;
    const { rooms } = st.data.desk;
    box.className = `htv-body is-${w.view}`;
    box.innerHTML = w.view === 'list' ? `<div class="htv-scroll">${listHtml()}</div>`
      : `<div class="htv-scroll">${rooms.length ? drawing(rooms, guests(), { chosen: w.chosen, match: w.q ? matches : null }) : '<div class="htv-pick"><i class="fa fa-bed"></i><p>There are no rooms yet. Add them in Rooms & Rates.</p></div>'}</div><aside class="htv-side">${detailHtml()}</aside>`;
    box.querySelector('.htv-scroll').scrollTop = at;
    form.querySelectorAll('[data-view]').forEach(b => { const on = b.dataset.view === w.view; b.classList.toggle('active', on); b.setAttribute('aria-pressed', on); });
    const list = chosen(), missing = list.filter(g => !g.email).length;
    const shown = guests().filter(matches), all = shown.length > 0 && shown.every(g => w.chosen.has(g.booking_id));
    const button = $('#htv-all');
    button.disabled = !shown.length;
    button.innerHTML = all ? '<i class="fa fa-xmark"></i> Clear' : '<i class="fa fa-check-double"></i> Select all';
    footer.innerHTML = `<span class="hbk-info" id="htv-info">${list.length ? `${list.length} chosen${missing ? `, ${missing} without email` : ''}` : ''}</span>
      <button type="button" class="po-btn-ghost" data-act="close">Close</button><button type="button" class="po-btn-ghost" data-act="open"${list.length === 1 ? '' : ' disabled'}>Open booking</button>
      <button type="button" class="po-btn-primary" data-act="mail"${list.length ? '' : ' disabled'}>Send email</button>`;
  }

  /** From the guests to the email and back, in the same window. */
  function show(step) {
    const change = () => {
      w.step = step;
      win.classList.toggle('is-mail', step === 'mail');
      form.hidden = step === 'mail';
      $('#htv-mail-box').hidden = step !== 'mail';
      if (step === 'guests') { setTitle(); drawBody(); }
    };
    if (modal.style.display === 'none') { change(); return; }
    macGlideSize(win, change);
    if (step === 'guests') { form.classList.remove('htl-slide-back'); void form.offsetWidth; form.classList.add('htl-slide-back'); }
  }

  function setTitle() {
    const { rooms, guests: count } = st.data;
    $('#htv-title').textContent = `Guests in the Hotel - ${plural(count.people, 'guest')} in ${plural(rooms.occupied, 'room')}`;
  }

  function open() {
    if (!st.data?.desk) return;
    w = { step: 'guests', view: 'rooms', q: '', chosen: new Set(), draft: null };
    $('#htv-search').value = '';
    form.classList.remove('htl-slide-back');
    show('guests');
    _rstPoWinShow(modal);
  }

  function hide() {
    Mail.end();
    _rstPoWinHide(modal);
  }

  /** Not while emails are sent, and a written message is not thrown away without asking. */
  async function close() {
    if (asking) return;
    if (Mail.sending()) return void toast('The emails are being sent. Click Stop first.', 'info');
    if (w.step === 'mail' && Mail.unsaved()) {
      asking = true;
      try {
        if (!await appConfirm({ minimal: true, danger: true, title: 'Discard the message?', message: 'The email was not sent. What you wrote will be lost.', confirmText: 'Discard', cancelText: 'Cancel' })) return;
      } finally { asking = false; }
    }
    hide();
  }

  function write() {
    show('mail');
    Mail.start(chosen(), w.draft, {
      onBack: draft => { w.draft = draft; Mail.end(); show('guests'); },
      onDone: () => { hide(); load(); },
      onSaved: (id, email) => { const g = guests().find(x => x.booking_id === id); if (g) g.email ||= email; }, // the server does the same
    });
  }

  function toggle(id, room = null) {
    if (!w.chosen.delete(id)) w.chosen.add(id);
    drawBody();
    form.querySelector(room ? `.htv-room[data-room="${room}"]` : `tr[data-guest="${id}"]`)?.focus({ preventScroll: true });
  }

  form.addEventListener('click', e => {
    const view = e.target.closest('[data-view]'), drop = e.target.closest('[data-drop]');
    if (view) { w.view = view.dataset.view; drawBody(); return; }
    if (drop) { toggle(Number(drop.dataset.drop)); return; }
    if (e.target.closest('#htv-all')) {
      const shown = guests().filter(matches), all = shown.every(g => w.chosen.has(g.booking_id));
      shown.forEach(g => { if (all) w.chosen.delete(g.booking_id); else w.chosen.add(g.booking_id); });
      drawBody();
      return;
    }
    const row = e.target.closest('[data-guest]');
    if (row && e.detail < 2) toggle(Number(row.dataset.guest), row.dataset.room); // the second click of a double click
  });
  form.addEventListener('dblclick', e => {
    const row = e.target.closest('[data-guest]');
    if (row && w.chosen.size < 2) openBooking(Number(row.dataset.guest), footer.querySelector('[data-act="open"]')); // several chosen: do not lose them
  });
  form.addEventListener('keydown', e => {
    if (e.target.matches('tr[data-guest]') && ['Enter', ' '].includes(e.key)) { e.preventDefault(); toggle(Number(e.target.dataset.guest)); }
  });
  $('#htv-search').addEventListener('input', e => { w.q = e.target.value.trim(); drawBody(); });
  footer.addEventListener('click', e => {
    const button = e.target.closest('[data-act]');
    if (!button) return;
    if (button.dataset.act === 'close') close();
    else if (button.dataset.act === 'open') openBooking([...w.chosen][0], button);
    else write();
  });
  $('#htv-close').addEventListener('click', close);
  modal.addEventListener('mousedown', e => { if (e.target === modal) close(); });
  $('#rb-hotel-overview')?.addEventListener('click', () => window.HotelTab.go('overview'));

  return { load, reset, drawing };
})();
