'use strict';

// Hotel > Guest Requests: what guests in the rooms ask for (laundry, a towel, an iron), and the window to write it down.
// A paid service goes on the bill when Done is clicked. A borrowed item stays under With guest until it is back.
// Server side: Modules/Hotel GuestRequestApiController. Every answer is the whole list.
window.HotelRequests = (() => {
  const { errorOf, plural, today, floorLabel, twoLines } = window.HotelTab;
  const LIVE_MS = 20000;
  const SEARCH_FROM = 9; // a shorter list of items needs no search box
  const KIND = {
    paid: i => formatMoney(i.price),
    free: () => 'Free',
    lend: () => 'Free - the guest gives it back',
  };
  const EMPTY = {
    waiting: ['No open requests', 'When a guest calls for laundry, a towel or an iron, click New Request.'],
    given:   ['Nothing is with a guest', 'Items that guests must give back, such as an iron, show here.'],
    done:    ['Nothing done yet', 'Finished and cancelled requests show here.'],
  };

  const st = { waiting: [], given: [], done: [], rooms: [], items: [], list: 'waiting', q: '', loaded: false, shown: '', seq: 0, timer: null, loading: false };
  let busy = false;
  let opening = false;
  let w = null; // the window: { step, picked (stay id), q, find, qty: { item id: n }, note, request }

  const when = iso => iso ? new Date(iso).toLocaleString([], { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' }) : '-';
  const r2 = v => Math.round((v + Number.EPSILON) * 100) / 100;
  const label = r => r.quantity > 1 ? `${r.name} x ${r.quantity}` : r.name;

  // ── Loading ─────────────────────────────────────────────────────────────
  /** Runs each time Guest Requests opens. */
  function load() {
    clearInterval(st.timer);
    st.timer = setInterval(tick, LIVE_MS);
    loadList();
  }

  function tick() {
    if (!$('#panel-hotel').classList.contains('active') || $('#hotel-requests-view').style.display === 'none') {
      clearInterval(st.timer);
      return;
    }
    if (!document.hidden && !st.loading && !busy) loadList(true);
  }

  /** quiet: the automatic refresh, which must not disturb what is on screen. */
  async function loadList(quiet = false) {
    const seq = ++st.seq;
    if (!quiet && !st.loaded) $('#hrq-list').innerHTML = '<div class="finance-loading"><i class="fa fa-spinner fa-spin"></i> Loading...</div>';
    st.loading = true;
    const res = await API.hotelRequests().catch(() => ({ status: 0 }));
    if (seq !== st.seq) return true; // a newer list is here already
    st.loading = false;
    if (res.status === 200 && res.body?.data) {
      if (st.loaded && res.body.data.waiting.length !== st.waiting.length) window.HotelTab.refreshAlerts(); // changed on another PC
      show(res.body.data);
      return true;
    }
    if (quiet) return false; // keep the last list on screen
    clear();
    $('#hrq-list').innerHTML = `<div class="finance-empty"><div class="finance-empty-icon"><i class="fa fa-triangle-exclamation"></i></div>
      <p>${escHtml(errorOf(res, 'Could not load the requests'))}</p>
      <button type="button" class="htl-btn" data-hrq="retry">Try again</button></div>`;
    return false;
  }

  function show(data) {
    st.seq++; // a list that was asked for before this one is old now
    st.loading = false;
    Object.assign(st, data, { loaded: true });
    const key = JSON.stringify(data);
    if (key === st.shown) return;
    st.shown = key;
    render();
  }

  function clear() {
    Object.assign(st, { waiting: [], given: [], done: [], rooms: [], items: [], loaded: false, loading: false, shown: '' });
    $('#hrq-list').innerHTML = '';
    paintTabs();
  }

  function reset() {
    clearInterval(st.timer);
    st.seq++;
    st.list = 'waiting';
    st.q = $('#hrq-search').value = '';
    clear();
    if (w && !busy) close();
  }

  // ── List ────────────────────────────────────────────────────────────────
  function paintTabs() {
    $$('#hrq-tabs [data-list]').forEach(b => {
      const on = b.dataset.list === st.list;
      b.classList.toggle('active', on);
      b.setAttribute('aria-pressed', String(on));
      if (b.dataset.list !== 'done') b.querySelector('.rst-tab-cnt').textContent = st[b.dataset.list].length || '';
    });
  }

  const STAGE = { waiting: ['dirty', 'Waiting'], given: ['next', 'With guest'], done: ['clean', 'Done'], cancelled: ['past', 'Cancelled'] };

  /** What it costs the guest: on the bill already, or when it is done. */
  function moneyHtml(r) {
    if (r.kind !== 'paid') return twoLines('Free', r.kind === 'lend' && r.status !== 'done' && r.status !== 'cancelled' ? 'To give back' : '');
    if (r.status === 'cancelled') return twoLines('Not charged', '');
    if (r.status === 'done') return r.charged > 0 ? twoLines(formatMoney(r.charged), 'On the bill') : twoLines('Free', '');
    return twoLines(formatMoney(r2(r.price * r.quantity)), 'Goes on the bill when done');
  }

  function rowHtml(r) {
    const [tone, stage] = STAGE[r.status];
    const isDone = ['done', 'cancelled'].includes(r.status);
    const who = (title, name, at) => `<td class="hpb-col-who" data-label="${title}"><div>${twoLines(when(at), name || '')}</div></td>`;
    const btn = (what, icon, text, main = false) => `<button type="button" class="htl-btn${main ? ' is-main' : ''}" data-hrq="${what}"><i class="fa ${icon}"></i> ${text}</button>`;
    const floor = floorLabel(r);
    return `<tr class="is-done" data-id="${r.id}">
      <td class="htl-col-room"><div><span class="htl-room-no" title="${escAttr(r.room_name)}">${escHtml(r.room_name)}</span><span>${twoLines(r.guest, r.guest_left && !isDone ? 'Guest has left' : floor)}</span></div></td>
      <td class="hhk-col-status"><span class="htl-pill is-${tone}">${stage}</span></td>
      <td class="hrq-item" data-label="Item"><div><b title="${escAttr(label(r))}">${escHtml(label(r))}</b>${r.note ? `<small class="hrq-note">${escHtml(r.note)}</small>` : ''}</div></td>
      <td data-label="Price"><div>${moneyHtml(r)}</div></td>
      ${who('Asked', r.asked_by, r.asked_at)}
      ${st.list === 'given' ? who('Given', r.given_by, r.given_at) : ''}
      ${st.list === 'done' ? who('Finished', r.closed_by, r.closed_at) : `<td class="hhk-acts"><div>${r.status === 'given' ? btn('finish', 'fa-rotate-left', 'Returned', true)
        : `${btn('cancel', 'fa-xmark', 'Cancel')}${r.kind === 'lend' ? btn('give', 'fa-hand-holding', 'Given', true) : btn('finish', 'fa-check', 'Done', true)}`}</div></td>`}
    </tr>`;
  }

  function render() {
    paintTabs();
    const q = st.q.toLowerCase();
    const rows = st[st.list].filter(r => !q || [r.room_name, r.guest, r.name, r.note].some(v => String(v ?? '').toLowerCase().includes(q)));
    const heads = ['Room', 'Status', 'Item', 'Price', 'Asked', { waiting: '', given: 'Given', done: 'Finished' }[st.list], ...(st.list === 'given' ? [''] : [])];
    const [title, text] = st[st.list].length ? ['No requests found', 'Try another search.'] : EMPTY[st.list];
    $('#hrq-list').innerHTML = rows.length ? `<div class="htl-rooms"><table class="htl-table hhk-table"><thead><tr>${heads.map(h => `<th>${h}</th>`).join('')}</tr></thead><tbody>${rows.map(rowHtml).join('')}</tbody></table></div>
      ${st.list === 'done' && st.done.length >= 100 ? '<p class="hpb-more">Only the last 100 are shown.</p>' : ''}`
      : `<div class="finance-empty"><div class="finance-empty-icon"><i class="fa fa-hand-holding"></i></div><p>${title}</p><span>${text}</span></div>`;
  }

  // ── Window ──────────────────────────────────────────────────────────────
  const top = (title, small) => `<div class="hbk-sum-top"><span class="htl-card-ico"><i class="fa fa-hand-holding"></i></span>
    <div class="hbk-sum-name">${escHtml(title)}</div><div class="hbl-sub">${escHtml(small)}</div></div>`;
  const button = (act, text, main) => `<button type="button" class="${main ? 'po-btn-primary' : 'po-btn-ghost'}" data-hrq-act="${act}">${text}</button>`;

  const roomTiles = () => {
    const q = w.q.toLowerCase();
    return st.rooms.filter(r => `${r.name} ${r.floor || ''} ${r.guest}`.toLowerCase().includes(q)).map(r => {
      const on = w.picked === r.stay_id;
      return `<button type="button" class="hbk-pack${on ? ' is-on' : ''}" aria-pressed="${on}" data-stay="${r.stay_id}"><i class="fa ${on ? 'fa-circle-check' : 'fa-circle'}"></i><b>${escHtml(r.name)}</b><small>${escHtml(r.guest)}</small></button>`;
    }).join('') || `<p class="htl-hint">${st.rooms.length ? 'No room found.' : 'No guest is checked in now.'}</p>`;
  };

  const itemRows = () => {
    const q = w.find.toLowerCase();
    return st.items.filter(i => i.name.toLowerCase().includes(q)).map(i => {
      const n = w.qty[i.id] || 0, name = escAttr(i.name);
      return `<div class="hbk-sum-row hrq-pick${n ? ' is-on' : ''}"><div class="htl-info"><b>${escHtml(i.name)}</b><small>${escHtml(KIND[i.kind](i))}</small></div>
        <div class="hbk-stepper"><button type="button" data-item="${i.id}" data-step="-1" aria-label="Less ${name}"${n ? '' : ' disabled'}><i class="fa fa-minus"></i></button><b aria-live="polite">${n}</b>
          <button type="button" data-item="${i.id}" data-step="1" aria-label="More ${name}"${n >= 999 ? ' disabled' : ''}><i class="fa fa-plus"></i></button></div></div>`;
    }).join('') || '<div class="hbk-sum-row"><span>No item found</span></div>';
  };

  const STEPS = {
    room: {
      title: 'New Request',
      html: () => `<input type="text" class="po-field-input" id="hrq-room" autocomplete="off" placeholder="Search room or guest..." aria-label="Search room or guest" value="${escAttr(w.q)}">
        <div class="hbk-packs hpb-packs" id="hrq-rooms">${roomTiles()}</div>`,
      foot: () => button('close', 'Cancel') + (st.rooms.length ? button('next', 'Continue', true) : ''),
    },
    items: {
      title: 'New Request',
      html: () => {
        const room = st.rooms.find(r => r.stay_id === w.picked);
        return `${top(`Room ${room?.name ?? ''}`, room?.guest ?? '')}
          ${st.items.length ? `${st.items.length >= SEARCH_FROM ? `<input type="text" class="po-field-input hrq-find" id="hrq-find" autocomplete="off" placeholder="Search item..." aria-label="Search item" value="${escAttr(w.find)}">` : ''}
          <div class="hbk-head">What does the guest want?</div><div class="hbk-group" id="hrq-items">${itemRows()}</div>
          <label class="mac-field">Note (optional)<textarea class="po-field-input" id="hrq-note" rows="2" maxlength="300" placeholder="e.g. before 6 PM">${escHtml(w.note)}</textarea></label>`
            : '<p class="htl-hint">There are no items yet. Add laundry, towels or an iron in Rooms &amp; Rates, under Services &amp; Items.</p>'}`;
      },
      foot: () => button('back', 'Back') + (st.items.length ? button('add', 'Add Request', true) : ''),
    },
    // Only for a paid service: the last look before it goes on the bill
    charge: {
      title: 'Request Done',
      html: () => `${top(w.request.name, `Room ${w.request.room_name} - ${w.request.guest}`)}
        <div class="rst-pow-grid"><label class="mac-field">Price<input type="number" class="po-field-input" id="hrq-price" min="0" step="0.01" value="${escAttr(w.request.price)}" data-wheel-blur></label>
        <label class="mac-field">Quantity<input type="number" class="po-field-input" id="hrq-qty" min="1" max="999" step="1" value="${escAttr(w.request.quantity)}" data-wheel-blur></label></div>
        <div class="hbk-group"><div class="hbk-sum-row is-strong"><span>Goes on the bill</span><b id="hrq-total"></b></div></div>`,
      foot: () => button('close', 'Cancel') + button('charge', 'Add to bill', true),
      ready: () => paintTotal(),
    },
  };

  function paintTotal() {
    const total = r2(Number($('#hrq-price').value) * Number($('#hrq-qty').value));
    $('#hrq-total').textContent = total > 0 ? formatMoney(total) : 'Nothing, it is free';
  }

  function draw(slide = '') {
    const step = STEPS[w.step];
    $('#hrq-title').textContent = step.title;
    $('#hrq-form').className = slide;
    $('#hrq-form').innerHTML = step.html();
    $('#hrq-footer').innerHTML = step.foot();
    step.ready?.();
    showError('');
  }

  /** Same window, new step: it glides to the new size. */
  function go(step, slide) {
    w.step = step;
    macGlideSize($('#hrq-window'), () => draw(slide));
    focusFirst();
  }

  // On a phone the keyboard would hide half of the window
  const focusFirst = () => { if (matchMedia('(hover: hover)').matches) $('#hrq-form input')?.focus({ preventScroll: true }); };

  function open(next) {
    w = { picked: null, q: '', find: '', qty: {}, note: '', ...next };
    draw();
    _rstPoWinShow($('#hrq-modal'));
    focusFirst();
  }

  function close() {
    if (busy) return;
    _rstPoWinHide($('#hrq-modal'));
    w = null;
  }

  function showError(msg) {
    $('#hrq-err').textContent = msg;
    $('#hrq-err').style.display = msg ? '' : 'none';
    if (msg) $('#hrq-err').scrollIntoView({ block: 'nearest' });
  }

  async function create(btn) {
    if (opening || busy) return;
    opening = true;
    const icon = btn.querySelector('i'), was = icon.className;
    icon.className = 'fa fa-spinner fa-spin';
    btn.disabled = true;
    const ok = await loadList(true); // who is in the rooms now
    opening = false;
    btn.disabled = false;
    icon.className = was;
    if (ok && st.loaded) open({ step: 'room' });
    else toast('Could not load the rooms. Check the internet and try again.', 'error');
  }

  function next() {
    if (!st.rooms.some(r => r.stay_id === w.picked)) return showError('Choose the room.');
    go('items', 'htl-slide-next');
  }

  /** From the window: an error stays in it, so nothing typed is lost. */
  async function send(btn, call, done) {
    busy = true;
    const restore = _rstPoBtnBusy(btn, 'Saving...');
    let res;
    try { res = await call(); } catch { res = { status: 0 }; } finally { busy = false; restore(); }
    if (res.status !== 200) {
      showError(errorOf(res, 'Could not save. Try again.'));
      loadList(true); // somebody else may have changed it
      return;
    }
    close();
    toast(done, 'success');
    show(res.body.data);
  }

  function act(what, btn) {
    if (busy || !w) return;
    if (what === 'close') close();
    else if (what === 'next') next();
    else if (what === 'back') go('room', 'htl-slide-back');
    else if (what === 'add') {
      const items = st.items.filter(i => w.qty[i.id] > 0).map(i => ({ item_id: i.id, quantity: w.qty[i.id] }));
      if (!items.length) return showError('Choose what the guest wants. Click + next to the item.');
      const room = st.rooms.find(r => r.stay_id === w.picked);
      send(btn, () => API.hotelRequestAdd({ stay_id: w.picked, items, note: w.note.trim() || null }), `Room ${room?.name ?? ''}: ${plural(items.length, 'item')} added`);
    } else if (what === 'charge') {
      const { request } = w, price = $('#hrq-price').value === '' ? NaN : Number($('#hrq-price').value), quantity = Number($('#hrq-qty').value);
      if (!(price >= 0)) return showError('Enter the price. Use 0 when it is free.');
      if (!Number.isInteger(quantity) || quantity < 1) return showError('Enter the quantity.');
      send(btn, () => API.hotelRequestDo(request.id, 'finish', { price, quantity, today: today() }), price > 0 ? `${request.name} is on the bill of room ${request.room_name}` : `${request.name} is done`);
    }
  }

  // ── Buttons in the list ─────────────────────────────────────────────────
  async function run(what, r, btn) {
    if (busy) return;
    if (what === 'finish' && r.kind === 'paid') return open({ step: 'charge', request: r });
    if (what === 'cancel' && !await _rstAsk(`Cancel ${label(r)}?`, `Room ${r.room_name} will not get it, and nothing goes on the bill.`, 'Cancel request')) return;
    if (busy) return;
    busy = true;
    btn.disabled = true;
    btn.querySelector('i').className = 'fa fa-spinner fa-spin';
    let res;
    try { res = await API.hotelRequestDo(r.id, what, { today: today() }); } catch { res = { status: 0 }; } finally { busy = false; }
    st.shown = ''; // always redraw: the button still shows a spinner
    if (res.status === 200) {
      toast(`Room ${r.room_name}: ${r.name} ${what === 'give' ? 'is with the guest' : what === 'cancel' ? 'is cancelled' : r.kind === 'lend' ? 'is back' : 'is done'}`, 'success');
      show(res.body.data);
    } else {
      toast(errorOf(res, 'Could not save. Try again.'), 'error');
      render();
      loadList(true); // somebody else may have changed it
    }
  }

  // ── Wiring ──────────────────────────────────────────────────────────────
  $('#hrq-tabs').addEventListener('click', e => {
    const tab = e.target.closest('[data-list]');
    if (!tab || busy) return;
    st.list = tab.dataset.list;
    if (st.loaded) render(); else paintTabs();
  });
  $('#hrq-search').addEventListener('input', e => { st.q = e.target.value.trim(); if (st.loaded && !busy) render(); });
  $('#hrq-list').addEventListener('click', e => {
    const btn = e.target.closest('[data-hrq]');
    if (!btn) return;
    if (btn.dataset.hrq === 'retry') { loadList(); return; }
    const request = st[st.list].find(r => r.id === Number(btn.closest('[data-id]').dataset.id));
    if (request) run(btn.dataset.hrq, request, btn);
  });
  $('#hrq-new').addEventListener('click', e => create(e.currentTarget));
  $('#hrq-footer').addEventListener('click', e => { const b = e.target.closest('[data-hrq-act]'); if (b) act(b.dataset.hrqAct, b); });
  $('#hrq-close').addEventListener('click', close);
  $('#hrq-modal').addEventListener('mousedown', e => { if (e.target.id === 'hrq-modal') close(); });
  $('#hrq-form').addEventListener('input', e => {
    const { id, value } = e.target;
    if (id === 'hrq-room') { w.q = value.trim(); $('#hrq-rooms').innerHTML = roomTiles(); }
    else if (id === 'hrq-find') { w.find = value.trim(); $('#hrq-items').innerHTML = itemRows(); }
    else if (id === 'hrq-note') w.note = value;
    else paintTotal();
    showError('');
  });
  $('#hrq-form').addEventListener('click', e => {
    if (busy) return;
    const tile = e.target.closest('[data-stay]'), step = e.target.closest('[data-step]');
    if (tile) {
      w.picked = Number(tile.dataset.stay);
      $('#hrq-rooms').innerHTML = roomTiles();
      $('#hrq-rooms .is-on').focus({ preventScroll: true });
      showError('');
    } else if (step) {
      const { item, step: by } = step.dataset;
      w.qty[item] = Math.min(999, Math.max(0, (w.qty[item] || 0) + Number(by)));
      $('#hrq-items').innerHTML = itemRows();
      const again = $(`#hrq-items [data-item="${item}"][data-step="${by}"]`);
      (again.disabled ? $(`#hrq-items [data-item="${item}"]:not(:disabled)`) : again)?.focus({ preventScroll: true });
      showError('');
    }
  });
  $('#hrq-form').addEventListener('dblclick', e => { if (e.target.closest('[data-stay]') && !busy) next(); });
  $('#hrq-form').addEventListener('keydown', e => {
    if (e.key !== 'Enter' || e.target.tagName !== 'INPUT') return;
    e.preventDefault();
    if (busy) return;
    if (e.target.id === 'hrq-room') {
      const found = $$('#hrq-rooms [data-stay]');
      if (found.length === 1) w.picked = Number(found[0].dataset.stay); // typed the whole number
      next();
    } else if (w.step === 'charge') act('charge', $('#hrq-footer .po-btn-primary'));
  });

  return { load, reset };
})();
