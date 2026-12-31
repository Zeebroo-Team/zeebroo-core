'use strict';

// Restaurant > Menus: Breakfast, Lunch, Delivery. Each menu has its own dishes,
// days, hours, order types and prices. Also works out which menus the
// Restaurant POS shows now. Server side: Modules/Restaurant MenuApiController.
// A business with no menus sells every dish all day, as before.
window.RstMenus = (() => {
  const DAYS  = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun']; // day number = index + 1
  const TYPES = { dine_in: 'Dine in', takeaway: 'Takeaway', delivery: 'Delivery', room_service: 'Room service' };

  const st = { rows: [], q: '', seq: 0, busy: false };
  // The window: the menu being edited (null = new), all dishes, and the picked ones in menu order
  const ed = { menu: null, cats: [], items: [], byId: new Map(), picked: [], days: new Set(), pane: 'choose', q: '', currency: '' };
  let saving = false, opening = false;

  // Restaurant POS: a menu picked by hand per order type, and what is on screen
  let manual = {};
  let shownKey = null;

  const errorOf = (res, fallback) =>
    Object.values(res.body?.errors || {}).flat()[0] || res.body?.message || fallback;

  // ── When a menu runs (this PC's clock) ──────────────────────────────────
  function isRunning(m, now = new Date()) {
    if (!m.is_active) return false;
    const today = now.getDay() || 7;
    const onDay = d => !m.days?.length || m.days.includes(d);
    if (!m.start_time) return onDay(today);
    const t = `${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}`;
    if (m.start_time < m.end_time) return onDay(today) && t >= m.start_time && t < m.end_time;
    // Past midnight: tonight's part, or the rest of last night's
    return (onDay(today) && t >= m.start_time) || (onDay(today === 1 ? 7 : today - 1) && t < m.end_time);
  }

  function clock(hm) {
    const [h, m] = hm.split(':').map(Number);
    return `${h % 12 || 12}:${String(m).padStart(2, '0')} ${h < 12 ? 'AM' : 'PM'}`;
  }

  // "Mon - Fri", "Sat, Sun", "Every day"
  function daysText(days) {
    if (!days?.length) return 'Every day';
    const runs = [];
    days.forEach(d => {
      const last = runs[runs.length - 1];
      if (last && last[1] === d - 1) last[1] = d; else runs.push([d, d]);
    });
    return runs.map(([a, b]) => (b - a > 1 ? `${DAYS[a - 1]} - ${DAYS[b - 1]}` : DAYS.slice(a - 1, b).join(', '))).join(', ');
  }

  const hoursText = m => (m.start_time ? `${clock(m.start_time)} - ${clock(m.end_time)}` : 'All day');

  // ── List ────────────────────────────────────────────────────────────────
  async function load() {
    const seq = ++st.seq;
    if (!st.rows.length) $('#rmn-area').innerHTML = '<div class="finance-loading"><i class="fa fa-spinner fa-spin"></i> Loading…</div>';
    const res = await API.rstMenus();
    if (seq !== st.seq) return;
    if (res.status !== 200) {
      st.rows = [];
      $('#rmn-footer').textContent = '';
      $('#rmn-area').innerHTML = `<div class="finance-empty"><div class="finance-empty-icon"><i class="fa fa-triangle-exclamation"></i></div>
        <p>${escHtml(errorOf(res, 'Could not load menus'))}</p>
        <button type="button" class="rsv-btn" data-rmn-act="retry">Try again</button></div>`;
      return;
    }
    st.rows = res.body?.data || [];
    render();
  }

  function render() {
    const q    = st.q.toLowerCase();
    const rows = st.rows.filter(m => !q || m.name.toLowerCase().includes(q));
    const n    = st.rows.length;
    $('#rmn-footer').textContent = n
      ? `${n} menu${n === 1 ? '' : 's'}${n > 1 ? ' · If an item is on two running menus, the higher one sets its price' : ''}` : '';

    if (!rows.length) {
      $('#rmn-area').innerHTML = `<div class="finance-empty"><div class="finance-empty-icon"><i class="fa fa-book-open"></i></div>
        <p>${n ? 'No menus found' : 'No menus yet'}</p>
        <span>${n ? 'Try another search.' : 'Every item is sold all day. Click Add Menu to sell different items or prices at breakfast, lunch or for delivery.'}</span></div>`;
      return;
    }
    $('#rmn-area').innerHTML = rows.map(m => rowHtml(m, !q)).join('');
  }

  function rowHtml(m, canMove) {
    const i = st.rows.indexOf(m);
    const [cls, label] = !m.is_active ? ['off', 'Off'] : isRunning(m) ? ['now', 'Running now'] : ['later', 'Scheduled'];
    const move = canMove && st.rows.length > 1 ? `
        <button type="button" class="rsv-btn icon" data-rmn-act="up" title="Move up" ${i === 0 ? 'disabled' : ''}><i class="fa fa-arrow-up"></i></button>
        <button type="button" class="rsv-btn icon" data-rmn-act="down" title="Move down" ${i === st.rows.length - 1 ? 'disabled' : ''}><i class="fa fa-arrow-down"></i></button>` : '';
    return `<div class="rsv-row" data-rmn-id="${m.id}">
      <div class="rsv-info">
        <div class="rsv-name">${escHtml(m.name)}</div>
        <div class="rsv-meta">
          <span><i class="fa fa-calendar"></i>${daysText(m.days)}</span>
          <span><i class="fa fa-clock"></i>${hoursText(m)}</span>
          <span><i class="fa fa-receipt"></i>${m.order_types.filter(t => t !== 'room_service' || hasFeature('hotel_management')).map(t => TYPES[t]).join(', ')}</span>
          <span><i class="fa fa-utensils"></i>${m.items.length} item${m.items.length === 1 ? '' : 's'}</span>
        </div>
        ${m.description ? `<div class="rsv-notes" title="${escAttr(m.description)}">${escHtml(m.description)}</div>` : ''}
      </div>
      <span class="rmn-badge ${cls}">${label}</span>
      <div class="rsv-acts">${move}
        <button type="button" class="rsv-btn" data-rmn-act="toggle" title="${m.is_active ? 'Stop using this menu for now' : 'Use this menu again'}">${m.is_active ? 'Turn off' : 'Turn on'}</button>
        <button type="button" class="rsv-btn" data-rmn-act="design" title="Online page, QR code and printed menu">Design</button>
        <button type="button" class="rsv-btn icon" data-rmn-act="edit" title="Edit"><i class="fa fa-pen"></i></button>
        <button type="button" class="rsv-btn icon" data-rmn-act="copy" title="Duplicate"><i class="fa fa-copy"></i></button>
        <button type="button" class="rsv-btn icon danger" data-rmn-act="delete" title="Delete"><i class="fa fa-trash"></i></button>
      </div>
    </div>`;
  }

  async function act(action, m, btn) {
    if (action === 'edit') return openWindow(m);
    if (action === 'design') return MenuDesigner.open(m.id);
    if (st.busy) return;
    st.busy = true;
    try {
      if (action === 'delete' && !await _rstAsk(`Delete the ${m.name} menu?`, 'Its items stay in Menu Items.', 'Delete')) return;
      btn.disabled = true;
      btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i>';

      let res;
      if (action === 'delete')      res = await API.rstDeleteMenu(m.id);
      else if (action === 'copy')   res = await API.rstDuplicateMenu(m.id);
      else if (action === 'toggle') res = await API.rstMenuActive(m.id, !m.is_active);
      else {
        const ids  = st.rows.map(x => x.id);
        const from = ids.indexOf(m.id);
        const to   = from + (action === 'up' ? -1 : 1);
        [ids[from], ids[to]] = [ids[to], ids[from]];
        res = await API.rstReorderMenus(ids);
      }
      if (res.status !== 200 && res.status !== 201) {
        toast(errorOf(res, 'Could not update the menu'), 'error');
        render();
        return;
      }
      if (action === 'copy') toast(`"${res.body.data.name}" added. It is off until you turn it on.`, 'success');
      _rst.bootstrapLoaded = false; // the POS reloads its menus next time it opens
      await load();
    } finally {
      st.busy = false;
    }
  }

  // ── Add / Edit window ───────────────────────────────────────────────────
  function showError(msg) { $('#rmn-err').textContent = msg || ''; }

  async function openWindow(m = null) {
    if (opening || saving) return;
    opening = true;
    let res;
    try { res = await API.rstMenuChoices(); } finally { opening = false; }
    if (res.status !== 200) { toast(errorOf(res, 'Could not load the menu items'), 'error'); return; }

    const d = res.body?.data || {};
    if (!d.items?.length) {
      await appAlert({ title: 'Add menu items first', message: 'A menu is made of your menu items. Add them in Menu Items, then create the menu.' });
      return;
    }
    ed.menu     = m;
    ed.items    = d.items;
    ed.cats     = d.categories || [];
    ed.currency = d.currency || '';
    ed.byId     = new Map(d.items.map(i => [i.id, i]));
    ed.picked   = (m?.items || []).filter(i => ed.byId.has(i.id)).map(i => ({ id: i.id, price: i.price ?? '' }));
    ed.days     = new Set(m?.days?.length ? m.days : [1, 2, 3, 4, 5, 6, 7]);
    ed.q        = '';

    $('#rmn-title').textContent = m ? 'Edit Menu' : 'New Menu';
    $('#rmn-name').value        = m?.name ?? '';
    $('#rmn-desc').value        = m?.description ?? '';
    $('#rmn-active').checked    = m ? m.is_active : true;
    $('#rmn-allday').checked    = !m?.start_time;
    $('#rmn-start').value       = m?.start_time ?? '07:00';
    $('#rmn-end').value         = m?.end_time ?? '11:00';
    $('#rmn-item-search').value = '';
    $$('#rmn-types input').forEach(i => { i.checked = m ? m.order_types.includes(i.value) : true; });
    renderDays();
    renderTimes();
    showPane('choose');
    showError('');
    _rstPoWinShow($('#rst-menu-modal'));
    setTimeout(() => $('#rmn-name').focus(), 60);
  }

  function closeWindow() {
    if (!saving) _rstPoWinHide($('#rst-menu-modal'));
  }

  function renderDays() {
    $('#rmn-days').innerHTML = DAYS.map((d, i) =>
      `<button type="button" data-day="${i + 1}" class="${ed.days.has(i + 1) ? 'on' : ''}" aria-pressed="${ed.days.has(i + 1)}">${d}</button>`).join('');
  }

  function renderTimes() {
    const allDay = $('#rmn-allday').checked;
    const start  = $('#rmn-start').value, end = $('#rmn-end').value;
    $('#rmn-times').style.display     = allDay ? 'none' : '';
    $('#rmn-overnight').style.display = !allDay && start && end && end < start ? '' : 'none';
  }

  function showPane(pane) {
    ed.pane = pane;
    $$('#rst-menu-modal [data-rmn-pane]').forEach(b => {
      b.classList.toggle('active', b.dataset.rmnPane === pane);
      b.setAttribute('aria-selected', b.dataset.rmnPane === pane);
    });
    $('#rmn-item-search').style.visibility = pane === 'choose' ? '' : 'hidden';
    renderList();
    $('#rmn-list').scrollTop = 0;
  }

  // Dishes by category for ticking. A dish in two categories shows in both.
  function groups() {
    const q     = ed.q.toLowerCase();
    const items = ed.items.filter(i => !q || i.name.toLowerCase().includes(q));
    return [...ed.cats, { id: 0, name: 'No category' }]
      .map(c => ({ ...c, items: items.filter(i => (c.id ? i.category_ids.includes(c.id) : !i.category_ids.length)) }))
      .filter(g => g.items.length);
  }

  function renderList() {
    $('#rmn-count').textContent = ed.picked.length ? `(${ed.picked.length})` : '';
    const list = $('#rmn-list');
    if (ed.pane === 'order') {
      list.innerHTML = ed.picked.length ? ed.picked.map(p => {
        const i = ed.byId.get(p.id);
        return `<div class="rmn-item" data-id="${p.id}">
          <button type="button" class="rmn-grip" title="Drag to move, or press the up and down keys" aria-label="Move ${escAttr(i.name)}"><i class="fa fa-grip-vertical"></i></button>
          <span class="rmn-item-name">${escHtml(i.name)}</span>
          <input type="number" class="po-field-input" min="0.01" step="0.01" data-wheel-blur value="${p.price}" placeholder="${i.price.toFixed(2)}" title="Price on this menu. Leave blank for the normal price." aria-label="Price of ${escAttr(i.name)}">
          <button type="button" class="rst-poi-del" data-rmn-drop title="Take off this menu"><i class="fa fa-xmark"></i></button>
        </div>`;
      }).join('') + '<p class="rss-note rmn-hint">Leave a price blank to use the normal price.</p>'
        : '<div class="rmn-none">No items chosen yet. Tick them under Choose items.</div>';
      return;
    }

    const on  = new Set(ed.picked.map(p => p.id));
    const gs  = groups();
    const cnt = g => g.items.filter(i => on.has(i.id)).length;
    list.innerHTML = gs.map(g => `
      <label class="rmn-cat"><input type="checkbox" data-cat="${g.id}"> ${escHtml(g.name)} <span>${cnt(g)} of ${g.items.length}</span></label>
      ${g.items.map(i => `<label class="rmn-item">
        <input type="checkbox" data-item="${i.id}" ${on.has(i.id) ? 'checked' : ''}>
        <span class="rmn-item-name">${escHtml(i.name)}${i.is_available ? '' : ' <small>Unavailable</small>'}</span>
        <span class="rmn-item-price">${formatMoney(i.price, { currency: ed.currency })}</span>
      </label>`).join('')}`).join('') || '<div class="rmn-none">No items found.</div>';

    gs.forEach(g => {
      const box = list.querySelector(`[data-cat="${g.id}"]`);
      box.checked       = cnt(g) === g.items.length;
      box.indeterminate = cnt(g) > 0 && cnt(g) < g.items.length;
    });
  }

  function redrawInPlace() {
    const list = $('#rmn-list'), top = list.scrollTop;
    renderList();
    list.scrollTop = top;
  }

  function pick(ids, on) {
    if (on) {
      const have = new Set(ed.picked.map(p => p.id));
      ids.filter(id => !have.has(id)).forEach(id => ed.picked.push({ id, price: '' }));
    } else {
      ed.picked = ed.picked.filter(p => !ids.includes(p.id));
    }
    redrawInPlace();
  }

  function movePicked(from, to) {
    if (to < 0 || to >= ed.picked.length) return;
    ed.picked.splice(to, 0, ...ed.picked.splice(from, 1));
    redrawInPlace();
    $$('#rmn-list .rmn-grip')[to]?.focus();
  }

  async function save() {
    if (saving) return;
    const allDay = $('#rmn-allday').checked;
    const body = {
      name:        $('#rmn-name').value.trim(),
      description: $('#rmn-desc').value.trim() || null,
      is_active:   $('#rmn-active').checked,
      days:        [...ed.days].sort(),
      start_time:  allDay ? null : $('#rmn-start').value,
      end_time:    allDay ? null : $('#rmn-end').value,
      order_types: [...$$('#rmn-types input')].filter(i => i.checked).map(i => i.value),
      items:       ed.picked.map(p => ({ id: p.id, price: p.price === '' ? null : Number(p.price) })),
    };
    if (!body.name)               return showError('Enter a name for the menu.');
    if (!body.days.length)        return showError('Choose at least one day.');
    if (!allDay && (!body.start_time || !body.end_time)) return showError('Enter the start and end time.');
    if (!allDay && body.start_time === body.end_time)    return showError('The start and end time cannot be the same.');
    if (!body.order_types.length) return showError('Choose at least one order type.');
    if (!body.items.length)       return showError('Choose at least one item for the menu.');
    if (body.items.some(i => i.price !== null && !(i.price >= 0.01))) {
      showPane('order');
      return showError('A menu price must be more than 0. Leave it blank to use the normal price.');
    }
    showError('');

    saving = true;
    const done = _rstPoBtnBusy($('#rmn-save'), 'Saving…');
    let res;
    try {
      res = ed.menu ? await API.rstUpdateMenu(ed.menu.id, body) : await API.rstCreateMenu(body);
    } finally {
      saving = false;
      done();
    }
    if (res.status !== 200 && res.status !== 201) return showError(errorOf(res, 'Could not save the menu.'));
    _rst.bootstrapLoaded = false; // the POS reloads its menus next time it opens
    closeWindow();
    load();
  }

  // ── Restaurant POS: what to sell now ────────────────────────────────────
  const posType    = () => _rstPosOrderType(_rstPos.activeTab);
  const menusFor   = type => (_rst.menus || []).filter(m => m.is_active && m.order_types.includes(type));
  const runningKey = () => (_rst.menus || []).filter(m => isRunning(m)).map(m => m.id).join(',');

  const ALL = 'all'; // picker value: every dish, whatever menus run

  // menuId: a menu picked by hand, or null for whatever runs now
  function showing(type, menuId) {
    const all    = menusFor(type);
    const picked = all.find(m => m.id === menuId);
    return picked ? [picked] : all.filter(m => isRunning(m));
  }

  /** {items, cats} to sell from, or null for every dish: no menu is set up for this order type, or 'All items' is picked. */
  function view(type, menuId) {
    if (menuId === ALL || !menusFor(type).length) return null;

    const dishes = new Map();
    _rst.menuCats.forEach(c => (c.items || []).forEach(i => dishes.set(i.id, { ...i, catId: c.id, catName: c.name })));
    (_rst.looseItems || []).forEach(i => dishes.set(i.id, { ...i, catId: 0, catName: '' }));

    const items = new Map();
    showing(type, menuId).forEach(m => m.items.forEach(e => {
      const dish = dishes.get(e.id); // missing = switched off in Menu Items
      if (dish && !items.has(e.id)) items.set(e.id, { ...dish, price: e.price ?? dish.price, menuId: m.id });
    }));
    const list = [...items.values()];
    return { items: list, cats: _rst.menuCats.filter(c => list.some(i => i.catId === c.id)) };
  }

  function posView(type) {
    shownKey = runningKey();
    fillPicker($('#rst-pos-menu'), type, manual[type]);
    return view(type, manual[type]);
  }

  function fillPicker(sel, type, menuId) {
    const all = menusFor(type);
    const now = all.filter(m => isRunning(m)).map(m => m.name).join(', ');
    sel.style.display = all.length ? '' : 'none';
    sel.innerHTML = `<option value="">Now: ${escHtml(now || 'no menu running')}</option>` +
      `<option value="${ALL}">All items</option>` +
      all.map(m => `<option value="${m.id}">${escHtml(m.name)}</option>`).join('');
    sel.value = menuId === ALL ? ALL : all.some(m => m.id === menuId) ? String(menuId) : '';
  }

  /** Picker value to what view() takes: a menu id, ALL, or null for what runs now. */
  const pickValue = id => (id === ALL ? ALL : Number(id) || null);

  function choose(id) {
    manual[posType()] = pickValue(id);
    _rstPosShowMenu();
  }

  /** Grid message when the menus for this order type have nothing to show; null when it has no menus. */
  function emptyState(type = posType(), menuId = manual[type]) {
    const all = menusFor(type);
    if (!all.length || menuId === ALL) return null;
    if (showing(type, menuId).length) {
      return { icon: 'fa-book-open', title: 'Nothing to sell on this menu', sub: 'Its items are switched off in Menu Items.', btn: '' };
    }
    return {
      icon: 'fa-clock', title: 'No menu is running now', sub: 'Choose a menu to sell from it anyway.',
      btn: `<div class="rmn-choices">${all.map(m => `<button type="button" class="rst-pos-grid-empty-btn" data-rmn-pick="${m.id}">${escHtml(m.name)}</button>`).join('')}</div>`,
    };
  }

  /** Called every few seconds by the POS: when a menu starts or ends, go back to what runs now. */
  function tick() {
    if (shownKey === null || shownKey === runningKey()) return;
    manual = {};
    _rstPosShowMenu();
    const names = showing(posType(), manual[posType()]).map(m => m.name).join(', ');
    if (names) toast(`Menu now: ${names}`, 'info');
  }

  // ── Events ──────────────────────────────────────────────────────────────
  $('#rmn-search').addEventListener('input', e => { st.q = e.target.value.trim(); render(); });
  $('#rmn-add').addEventListener('click', () => openWindow());
  $('#rmn-area').addEventListener('click', e => {
    const btn = e.target.closest('[data-rmn-act]');
    if (btn?.dataset.rmnAct === 'retry') { load(); return; }
    const row = e.target.closest('[data-rmn-id]');
    const m   = row && st.rows.find(x => x.id === Number(row.dataset.rmnId));
    if (m) act(btn ? btn.dataset.rmnAct : 'edit', m, btn);
  });

  $('#rmn-close').addEventListener('click', closeWindow);
  $('#rmn-cancel').addEventListener('click', closeWindow);
  $('#rmn-save').addEventListener('click', save);
  $('#rmn-days').addEventListener('click', e => {
    const day = Number(e.target.closest('[data-day]')?.dataset.day);
    if (!day) return;
    if (!ed.days.delete(day)) ed.days.add(day);
    renderDays();
    $(`#rmn-days [data-day="${day}"]`).focus();
  });
  ['#rmn-allday', '#rmn-start', '#rmn-end'].forEach(s => $(s).addEventListener('change', renderTimes));
  $$('#rst-menu-modal [data-rmn-pane]').forEach(b => b.addEventListener('click', () => showPane(b.dataset.rmnPane)));
  $('#rmn-item-search').addEventListener('input', e => { ed.q = e.target.value.trim(); renderList(); });

  const list = $('#rmn-list');
  const indexOfRow = row => ed.picked.findIndex(p => p.id === Number(row.dataset.id));
  list.addEventListener('change', e => {
    const { item, cat } = e.target.dataset;
    if (item) pick([Number(item)], e.target.checked);
    else if (cat) pick(groups().find(g => g.id === Number(cat)).items.map(i => i.id), e.target.checked);
  });
  list.addEventListener('input', e => {
    if (e.target.type === 'number') ed.picked[indexOfRow(e.target.closest('.rmn-item'))].price = e.target.value;
  });
  list.addEventListener('click', e => {
    const drop = e.target.closest('[data-rmn-drop]');
    if (drop) pick([Number(drop.closest('.rmn-item').dataset.id)], false);
  });
  list.addEventListener('keydown', e => {
    if (!e.target.closest('.rmn-grip') || !['ArrowUp', 'ArrowDown'].includes(e.key)) return;
    e.preventDefault();
    const from = indexOfRow(e.target.closest('.rmn-item'));
    movePicked(from, from + (e.key === 'ArrowUp' ? -1 : 1));
  });
  // Drag by the grip only, so text in the price box can still be selected.
  // Pointer events, not HTML drag and drop, so it works on touch screens too.
  let dragId = null;
  list.addEventListener('pointerdown', e => {
    const grip = e.target.closest('.rmn-grip');
    if (!grip || e.button !== 0) return;
    e.preventDefault();
    grip.focus();
    dragId = Number(grip.closest('.rmn-item').dataset.id);
    list.setPointerCapture(e.pointerId);
    grip.closest('.rmn-item').classList.add('is-dragging');
  });
  list.addEventListener('pointermove', e => {
    if (dragId === null) return;
    const box = list.getBoundingClientRect();
    if (e.clientY < box.top + 24) list.scrollTop -= 10;
    if (e.clientY > box.bottom - 24) list.scrollTop += 10;
    const row  = list.querySelector(`.rmn-item[data-id="${dragId}"]`);
    const next = [...list.querySelectorAll('.rmn-item[data-id]')].filter(r => r !== row)
      .find(r => { const b = r.getBoundingClientRect(); return e.clientY < b.top + b.height / 2; });
    const before = next || list.querySelector('.rmn-hint');
    if (row.nextElementSibling !== before) list.insertBefore(row, before);
  });
  const endDrag = () => {
    if (dragId === null) return;
    dragId = null;
    list.querySelector('.is-dragging')?.classList.remove('is-dragging');
    const order = [...list.querySelectorAll('.rmn-item[data-id]')].map(r => Number(r.dataset.id));
    ed.picked.sort((a, b) => order.indexOf(a.id) - order.indexOf(b.id));
  };
  list.addEventListener('pointerup', endDrag);
  list.addEventListener('pointercancel', endDrag);

  window.SearchSelect?.enhance($('#rst-pos-menu'), { search: true, searchText: 'Search menus…', emptyText: 'No menus found', minWidth: 320 });
  $('#rst-pos-menu').addEventListener('change', e => choose(e.target.value));
  $('#rst-pos-grid').addEventListener('click', e => {
    const btn = e.target.closest('[data-rmn-pick]');
    if (btn) choose(btn.dataset.rmnPick);
  });

  return { load, view, posView, fillPicker, pickValue, emptyState, tick, isRunning, daysText };
})();
