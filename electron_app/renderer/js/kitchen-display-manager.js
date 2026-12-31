/*
 * Kitchen Display Settings (Restaurant and Restaurant POS ribbons).
 *
 * A macOS-style window, same look as Customer Display: sections on the left,
 * options in the middle, a live preview of the real kitchen.html on the right.
 *
 * Business settings: GET / PUT /restaurant/kitchen-display (Modules/Restaurant).
 *   Look, tickets, order types, timer colours, refresh. Saved with Save changes.
 * This PC only (desktop config `kitchen_display`), saved at once: monitor, full
 *   screen, open on start, keep awake, station, sound. main.js reads them too and
 *   passes them on to an open kitchen screen.
 *
 * Shares the cdm- / bp- / jt- styles with customer-display-manager.js.
 * Uses globals from app.js / api.js: API, escHtml, toast, hasFeature, hasMemberPerm.
 */
(function () {
  'use strict';

  const MODAL_ID = 'kdm-modal';
  const BIG_ID = 'kdm-big-preview';
  const E = window.electronAPI || {};
  const FRAME_W = 1280; // the preview page is drawn at 1280 x 720 and scaled down
  const FRAME_H = 720;

  // Used until the server answers. Mirrors KitchenDisplayService::defaults().
  const DEFAULTS = {
    theme: { style: 'dark', accent: '#f59e0b', font_scale: 100 },
    tickets: { size: 'medium', sort: 'newest', show_type: true, show_table: true, show_customer: true, show_notes: true, show_totals: false },
    orders: { types: ['dine_in', 'takeaway', 'delivery', 'room_service'], show_ready: true },
    timer: { enabled: true, warn: 8, urgent: 15 },
    refresh: 30,
  };
  const LOCAL_DEFAULTS = {
    display_id: null, fullscreen: true, auto_open: false, keep_awake: true,
    station_id: '', sound: true, sound_name: 'bell', volume: 70, repeat: false,
  };
  const TYPES = [
    ['dine_in', 'fa-table-cells-large', 'Dine in'],
    ['takeaway', 'fa-bag-shopping', 'Takeaway'],
    ['delivery', 'fa-motorcycle', 'Delivery'],
    ['room_service', 'fa-bell-concierge', 'Room service'],
  ];

  // Theme templates: key, name, for whom, suggested highlight colour, then the colours of the
  // small picture (background, top bar, ticket, line). The real look is in css/kitchen.css.
  const THEME_GROUPS = [
    ['Professional', [
      ['dark',    'Classic dark',  'Easy on the eyes',         '#f59e0b', '#0f172a', '#0a1122', '#1e293b', '#475569'],
      ['light',   'Classic light', 'Bright kitchens',          '#2563eb', '#eef1f5', '#ffffff', '#ffffff', '#cbd5e1'],
      ['minimal', 'Minimal',       'Clean, modern, no extras', '#111111', '#ffffff', '#ffffff', '#ffffff', '#cfcfcf'],
      ['executive', 'Executive',   'Hotels and banquets',    '#d8b978', 'linear-gradient(160deg, #1a2843, #0c1424 60%)', '#090f1c', '#162136', '#4a5a78'],
      ['fine',      'Fine dining', 'Elegant restaurants',    '#8a6421', '#f2ede3', '#17140f', '#fffefb', '#d3c6ae'],
      ['corporate', 'Corporate',   'Chains and franchises',  '#1d4ed8', '#e9edf3', '#12264a', '#ffffff', '#bccadd'],
      ['steel',     'Steel',       'Large, busy kitchens',   '#0f5e9c', 'linear-gradient(115deg, #d9dde2, #bfc5cd 45%, #d6dadf)', '#eef0f3', 'linear-gradient(#323c49 22%, #ffffff 22%)', '#a5aeba'],
      ['graphite',  'Graphite',    'Modern and neutral',     '#5cc8f5', '#17191c', '#101214', '#25282d', '#555b65'],
    ]],
    ['By type of restaurant', [
      ['coffee',    'Coffee house', 'Cafes and brunch',      '#8b4f1f', '#ece2d4', '#2f1f16', '#fffaf3', '#d2bb9e'],
      ['wine',      'Wine cellar', 'Steak and wine bars',    '#e8b8a0', 'radial-gradient(90% 90% at 50% 0%, #4a1a29, #1c0a10 80%)', '#14070b', '#32151e', '#7a4452'],
      ['zen',       'Zen',         'Japanese and Asian',     '#b0321e', 'radial-gradient(circle at 84% 88%, transparent 15%, #e2d6c2 16% 20%, transparent 21%), #f6f1e7', '#fbf8f1', '#fffdf8', '#cfc2ac'],
      ['calm',    'Calm nature',   'Garden and wellness',      '#3f7a3a', 'linear-gradient(#edf3e8 62%, #d9e6d0 62% 80%, #c5d8ba 80%)', '#f8fbf5', '#fcfdfa', '#bccdb1'],
      ['forest',  'Forest',        'Lodges and eco places',    '#a3d977', 'linear-gradient(#0e1f16 66%, #1f4a30)', '#0a1710', '#1b3225', '#4a6f58'],
      ['beach',   'Beach',         'Seaside and seafood',      '#0b7285', 'linear-gradient(#e4f5f9 58%, #8fd3df 58% 72%, #5bbccd 72% 84%, #f3dfb4 84%)', '#fffdf6', '#fffefb', '#bcd7dc'],
      ['club',    'Club',          'Bars, pubs and nightlife', '#e879f9', 'radial-gradient(circle at 10% 110%, #7a2f86, transparent 60%), radial-gradient(circle at 95% 110%, #14606f, transparent 55%), #0a0612', '#0d0718', '#180f29', '#7c4fc0'],
      ['rustic',  'Rustic',        'Grill, pizza and bakery',  '#a8480a', 'repeating-linear-gradient(#2c1c12 0 11px, #1d120b 11px 12px)', '#f4e7cd', '#fbf3e2', '#cdb48a'],
    ]],
  ];
  const THEMES = THEME_GROUPS.flatMap(g => g[1]);

  const clone = o => JSON.parse(JSON.stringify(o));
  const esc = s => escHtml(String(s ?? ''));
  const withDefaults = s => Object.fromEntries(Object.entries(DEFAULTS).map(([k, d]) =>
    [k, typeof d === 'object' ? { ...clone(d), ...clone(s?.[k] || {}) } : (s?.[k] ?? d)]));

  const C = {
    live: withDefaults(null), // saved settings
    work: withDefaults(null), // working copy in the window
    loaded: false,
    stations: [],
    local: { ...LOCAL_DEFAULTS },
    status: { open: false, displayId: null, targetId: null, displays: [] },
    tab: 'monitor',
    filter: 'open',           // what the preview shows
    saving: false,
    flash: false,
    flashTimer: null,
    bigObserver: null,
    bigKey: null,
  };

  // ── Data ──────────────────────────────────────────────────────────────────
  function applyData(data) {
    C.live = withDefaults(data?.settings);
    if (Array.isArray(data?.stations)) C.stations = data.stations;
  }

  async function load(force = false) {
    if (C.loaded && !force) return true;
    const res = await API.rstKitchenDisplay().catch(() => ({ status: 0 }));
    if (res.status !== 200 || !res.body?.data) return false;
    applyData(res.body.data);
    C.loaded = true;
    return true;
  }

  async function loadLocal() {
    const cfg = await E.getConfig?.().catch(() => null);
    C.local = { ...LOCAL_DEFAULTS, ...(cfg?.kitchen_display || {}) };
  }

  // main.js applies it and passes it on to an open kitchen screen
  async function saveLocal(patch) {
    C.local = { ...C.local, ...patch };
    await E.setConfig?.({ kitchen_display: C.local });
  }

  async function refreshStatus() {
    const st = await E.kdsStatus?.().catch(() => null);
    if (st) C.status = st;
    syncRibbon();
  }

  function syncRibbon() {
    ['rb-rst-kitchen', 'rb-rst-pos-kds'].forEach(id => {
      document.getElementById(id)?.classList.toggle('kd-on', !!C.status.open);
    });
  }

  function firstError(res, fallback) {
    const first = res?.body?.errors ? Object.values(res.body.errors).flat()[0] : null;
    return first || res?.body?.message || fallback;
  }

  // ── Kitchen screen ────────────────────────────────────────────────────────
  function sendConfig() {
    E.kdsSend?.({ type: 'config', settings: C.live, stations: C.stations });
  }

  async function openDisplay() {
    if (!E.openKds) { toast('The kitchen display needs the desktop app.', 'error'); return; }
    // quiet: with a second monitor the focus stays here; on one monitor it would hide behind the POS
    const quiet = (C.status.displays || []).length > 1;
    C.status = (await E.openKds({ move: true, quiet })) || C.status;
    statusChanged();
  }

  async function closeDisplay() {
    await E.kdsCloseWindow?.(); // onKdsStatus redraws
  }

  function statusChanged() {
    syncRibbon();
    if (!isOpen()) return;
    if (C.tab === 'monitor') renderSection();
    else { refreshTitlebar(); markDirty(); }
  }

  // ── Window ────────────────────────────────────────────────────────────────
  const NAV = [
    ['Screen', [
      ['monitor', 'fa-display', 'Monitor', 'Which screen, open and close'],
      ['station', 'fa-kitchen-set', 'Station', 'Kitchen, bar or everything'],
    ]],
    ['Look', [
      ['theme', 'fa-palette', 'Theme & text', 'Templates, colours, text size'],
      ['tickets', 'fa-receipt', 'Tickets', 'What each order shows'],
    ]],
    ['Orders', [
      ['orders', 'fa-layer-group', 'Orders shown', 'Order types and ready orders'],
      ['timer', 'fa-stopwatch', 'Timer colours', 'When an order turns yellow and red'],
    ]],
    ['Alerts', [
      ['sound', 'fa-bell', 'Sound & refresh', 'New order sound, how often it updates'],
    ]],
  ];
  const NAV_FLAT = NAV.flatMap(([, items]) => items);
  const FILTERS = [['open', 'All active'], ['pending', 'Pending'], ['preparing', 'Preparing'], ['ready', 'Ready'], ['empty', 'No orders']];

  const win = () => document.querySelector(`#${MODAL_ID} .mac-window`);
  const byId = id => document.getElementById(id);
  const isOpen = () => {
    const el = byId(MODAL_ID);
    return !!el && el.style.display === 'flex' && !el.classList.contains('mac-out');
  };
  const isDirty = () => JSON.stringify(C.work) !== JSON.stringify(C.live);

  async function open(tab) {
    if (isOpen()) return;
    if (NAV_FLAT.some(n => n[0] === tab)) C.tab = tab;
    C.filter = 'open';
    let el = byId(MODAL_ID);
    if (!el) {
      el = document.createElement('div');
      el.id = MODAL_ID;
      el.className = 'modal-overlay mac-overlay';
      el.addEventListener('mousedown', e => { if (e.target === el) requestClose(); });
      document.body.appendChild(el);
    }
    el.innerHTML = `<div class="mac-window jt-window bp-window cdm-window kdm-window">${titlebar()}
      <div class="bp-loading"><i class="fa fa-spinner fa-spin"></i><span>Loading the kitchen display settings...</span></div></div>`;
    el.querySelector('[data-mac-close]').addEventListener('click', requestClose);
    el.classList.remove('mac-out', 'mac-in');
    el.style.display = 'flex';
    void el.offsetWidth;
    el.classList.add('mac-in');

    const [ok] = await Promise.all([load(true), loadLocal(), refreshStatus()]);
    C.work = clone(C.live);
    if (!isOpen()) return; // closed while loading
    renderShell();
    if (!ok) showError('Could not load the saved settings. Check the internet, then open this window again before changing anything.');
  }

  function closeWindow() {
    const el = byId(MODAL_ID);
    if (!el || el.style.display === 'none') return;
    closeBigPreview();
    clearTimeout(C.flashTimer);
    C.flash = false;
    el.classList.remove('mac-in');
    el.classList.add('mac-out');
    setTimeout(() => {
      if (!el.classList.contains('mac-out')) return;
      el.classList.remove('mac-out');
      el.style.display = 'none';
      el.innerHTML = '';
    }, 190);
  }

  async function requestClose() {
    if (C.saving || win()?.querySelector('.bp-sheet-wrap')) return;
    if (isDirty()) {
      const choice = await askUnsaved();
      if (choice === 'cancel') return;
      if (choice === 'save' && !(await save())) return;
      C.work = clone(C.live);
    }
    closeWindow();
  }

  function askUnsaved() {
    return new Promise(resolve => {
      const wrap = document.createElement('div');
      wrap.className = 'bp-sheet-wrap';
      wrap.innerHTML = `
        <div class="bp-sheet" role="dialog" aria-modal="true">
          <span class="bp-sheet-icon"><i class="fa fa-floppy-disk"></i></span>
          <h4>Save your changes?</h4>
          <p>You changed the kitchen display and have not saved it yet.</p>
          <div class="bp-sheet-btns">
            <button type="button" class="po-btn-primary bp-btn-green" data-choice="save"><i class="fa fa-check"></i> Save and close</button>
            <button type="button" class="po-btn-ghost bp-danger-ghost" data-choice="discard"><i class="fa fa-trash"></i> Discard changes</button>
            <button type="button" class="po-btn-ghost" data-choice="cancel">Keep editing</button>
          </div>
        </div>`;
      const done = choice => {
        document.removeEventListener('keydown', onKey, true);
        wrap.remove();
        resolve(choice);
      };
      const onKey = e => {
        if (e.key !== 'Escape') return;
        e.preventDefault();
        e.stopPropagation();
        done('cancel');
      };
      wrap.addEventListener('mousedown', e => { if (e.target === wrap) done('cancel'); });
      wrap.querySelectorAll('[data-choice]').forEach(b => b.addEventListener('click', () => done(b.dataset.choice)));
      document.addEventListener('keydown', onKey, true);
      win().appendChild(wrap);
      setTimeout(() => wrap.querySelector('[data-choice="save"]')?.focus(), 30);
    });
  }

  const subTitle = () => (C.status.open
    ? '<span class="bp-live-pill"><i class="fa fa-circle"></i> Showing</span> on the kitchen monitor'
    : '<span class="bp-live-pill draft">Closed</span> order screen for your kitchen');

  function titlebar() {
    return `
      <div class="mac-titlebar">
        <div class="mac-title">
          <span class="mac-title-icon"><i class="fa fa-fire-burner"></i></span>
          <div style="min-width:0">
            <div class="mac-title-main">Kitchen Display Settings</div>
            <div class="mac-title-sub" id="kdm-title-sub">${subTitle()}</div>
          </div>
        </div>
        <div class="mac-win-btns" style="margin-left:auto">
          <button type="button" class="mac-close-btn" id="kdm-toggle-btn"></button>
          <button type="button" class="mac-close-btn mac-zoom-btn" data-mac-zoom title="Full screen"><i class="fa fa-expand"></i></button>
          <button type="button" class="mac-close-btn" data-mac-close title="Close (Esc)"><i class="fa fa-xmark"></i></button>
        </div>
      </div>`;
  }

  function refreshTitlebar() {
    const tb = byId('kdm-toggle-btn');
    if (!tb) return;
    byId('kdm-title-sub').innerHTML = subTitle();
    tb.title = C.status.open ? 'Close the kitchen display' : 'Open the kitchen display';
    tb.innerHTML = `<i class="fa ${C.status.open ? 'fa-power-off' : 'fa-play'}"></i>`;
  }

  // The frame is drawn once; sections swap inside it so the preview stays loaded
  function renderShell() {
    const w = win();
    const zoomed = w.classList.contains('mac-zoomed');
    w.innerHTML = `${titlebar()}
      <div class="mac-split">
        <aside class="mac-sidebar crm-rep-side jt-side">
          <div class="crm-rep-side-scroll" id="kdm-side"></div>
        </aside>
        <div class="cdm-main">
          <div class="mac-detail jt-content bp-content cdm-content" id="kdm-content"></div>
          <aside class="cdm-aside">
            <div class="cdm-prev-head">
              <div class="cdm-prev-head-row">
                <b><i class="fa fa-eye"></i> Live preview</b>
                <button type="button" class="cdm-prev-big-btn" id="kdm-prev-big"><i class="fa fa-up-right-and-down-left-from-center"></i> Big preview</button>
              </div>
              <small data-kdm-note></small>
            </div>
            <div class="cdm-prev-chips" data-kdm-chips></div>
            <div class="cdm-monitor">
              <div class="cdm-monitor-screen kdm-screen" id="kdm-prev-box">
                <iframe id="kdm-frame" src="kitchen.html?preview=1" title="Kitchen display preview" tabindex="-1"></iframe>
              </div>
              <div class="cdm-monitor-neck"></div><div class="cdm-monitor-foot"></div>
            </div>
            <small class="bp-help cdm-test-help">Sample orders. Your real orders show on the kitchen display.</small>
          </aside>
        </div>
      </div>
      <div class="po-aim-footer mac-footer jt-footer">
        <span class="jt-foot-note bp-foot-note" id="kdm-foot-note"></span>
        <button type="button" class="po-btn-ghost" data-kdm-cancel>Close</button>
        <button type="button" class="po-btn-primary bp-save-btn" id="kdm-save" title="Save (Ctrl+S)"></button>
      </div>`;
    if (zoomed) {
      const zb = w.querySelector('[data-mac-zoom]');
      zb.title = 'Exit full screen';
      zb.innerHTML = '<i class="fa fa-compress"></i>';
    }
    w.querySelectorAll('[data-mac-close], [data-kdm-cancel]').forEach(b => b.addEventListener('click', requestClose));
    byId('kdm-save').addEventListener('click', save);
    byId('kdm-toggle-btn').addEventListener('click', () => (C.status.open ? closeDisplay() : openDisplay()));
    byId('kdm-prev-big').addEventListener('click', openBigPreview);
    const box = byId('kdm-prev-box');
    const frame = byId('kdm-frame');
    box.addEventListener('dblclick', openBigPreview);
    const fit = () => { frame.style.transform = `scale(${box.clientWidth / FRAME_W}, ${box.clientHeight / FRAME_H})`; };
    frame.addEventListener('load', () => { fit(); pushPreview(); });
    new ResizeObserver(fit).observe(box);
    bindChips(w.querySelector('[data-kdm-chips]'));
    renderSection();
  }

  function goTo(tab) {
    if (C.tab === tab) return;
    C.tab = tab;
    renderSection();
    byId('kdm-content').scrollTop = 0;
  }

  function renderSection() {
    const content = byId('kdm-content');
    if (!content) return;
    const station = C.stations.find(s => s.id === C.local.station_id);
    byId('kdm-side').innerHTML = `
      <div class="bp-side-card">
        <div class="bp-side-logo"><i class="fa fa-fire-burner"></i></div>
        <div style="min-width:0">
          <b>${esc(station ? station.name : 'All stations')}</b>
          <small><span class="bp-dot ${C.status.open ? 'on' : ''}"></span>${C.status.open ? 'Showing now' : 'Not open'}</small>
        </div>
      </div>
      ${NAV.map(([group, items]) => `
        <div class="crm-rep-side-title">${group}</div>
        <div class="crm-rep-groups">
          ${items.map(([sec, icon, title, sub]) => `
            <button type="button" class="crm-rep-group-btn jt-nav-item${sec === C.tab ? ' active' : ''}" data-go="${sec}">
              <i class="fa ${icon}"></i>
              <span style="min-width:0;flex:1">${title}<small>${sub}</small></span>
            </button>`).join('')}
        </div>`).join('')}`;

    const sections = { monitor: secMonitor, station: secStation, theme: secTheme, tickets: secTickets, orders: secOrders, timer: secTimer, sound: secSound };
    const scroll = content.scrollTop;
    content.innerHTML = `<div class="svc-form-alert mac-alert" id="kdm-alert" style="display:none"></div>${sections[C.tab]()}${pager()}`;
    content.scrollTop = scroll;
    bind(content);
    win().querySelectorAll('[data-go]').forEach(b => b.addEventListener('click', () => goTo(b.dataset.go)));
    refreshTitlebar();
    changed();
  }

  function pager() {
    const i = NAV_FLAT.findIndex(n => n[0] === C.tab);
    const prev = NAV_FLAT[i - 1];
    const next = NAV_FLAT[i + 1];
    return `
      <div class="bp-pager">
        ${prev ? `<button type="button" class="po-btn-ghost" data-go="${prev[0]}"><i class="fa fa-chevron-left"></i> ${prev[2]}</button>` : '<span></span>'}
        ${next ? `<button type="button" class="po-btn-ghost" data-go="${next[0]}">${next[2]} <i class="fa fa-chevron-right"></i></button>` : ''}
      </div>`;
  }

  // ── Field builders ────────────────────────────────────────────────────────
  // data-k: a dotted path into the working copy. data-local: a key of this PC's own settings.
  const get = path => path.split('.').reduce((o, k) => o[k], C.work);
  function set(path, val) {
    const keys = path.split('.');
    const last = keys.pop();
    keys.reduce((o, k) => o[k], C.work)[last] = val;
  }

  const PC_ONLY = '<span class="kdm-tag"><i class="fa fa-desktop"></i> This computer only</span>';
  const secHead = (icon, title, sub, extra = '') => `
    <div class="jt-sec-head">
      <span class="jt-sec-icon"><i class="fa ${icon}"></i></span>
      <div style="flex:1;min-width:0"><h4>${title}</h4><p>${sub}</p></div>
      ${extra}
    </div>`;

  const switchRow = (attr, on, title, sub) => `
    <label class="jt-toggle-row cdm-toggle">
      <span><b>${title}</b>${sub ? `<small>${sub}</small>` : ''}</span>
      <input type="checkbox" class="mac-switch" ${attr}${on ? ' checked' : ''}>
    </label>`;
  const toggle = (path, title, sub = '') => switchRow(`data-k="${path}"`, get(path), title, sub);
  const localToggle = (key, title, sub = '') => switchRow(`data-local="${key}"`, C.local[key], title, sub);

  const segRow = (attr, cur, label, choices) => `
    <div class="jt-toggle-row cdm-toggle">
      <span><b>${label}</b></span>
      <div class="crm-rep-ranges bp-seg" role="group" aria-label="${esc(label)}">
        ${choices.map(([v, l]) => `<button type="button" ${attr} data-val="${v}" class="${cur === v ? 'active' : ''}">${l}</button>`).join('')}
      </div>
    </div>`;
  const seg = (path, label, choices) => segRow(`data-seg="${path}"`, get(path), label, choices);

  const rangeRow = (attr, val, label, min, max, unit, step) => `
    <div class="jt-toggle-row cdm-toggle cdm-range">
      <span><b>${label}</b></span>
      <input type="range" min="${min}" max="${max}" step="${step}" ${attr} data-unit="${unit}" value="${val}" aria-label="${esc(label)}">
      <output>${val}${unit}</output>
    </div>`;
  const range = (path, label, min, max, unit, step = 1) => rangeRow(`data-k="${path}"`, get(path), label, min, max, unit, step);

  const SWATCHES = ['#f59e0b', '#ea580c', '#dc2626', '#db2777', '#7c3aed', '#2563eb', '#0891b2', '#0d9488', '#16a34a', '#64748b'];

  // ── Sections ──────────────────────────────────────────────────────────────
  function secMonitor() {
    const ds = C.status.displays || [];
    const chosen = ds.find(d => d.id === C.status.targetId);
    const showing = ds.find(d => d.id === C.status.displayId);
    // Draw the monitors where they sit, like Windows display settings
    const minX = Math.min(...ds.map(d => d.x), 0);
    const minY = Math.min(...ds.map(d => d.y), 0);
    const W = Math.max(...ds.map(d => d.x + d.width), 1) - minX;
    const H = Math.max(...ds.map(d => d.y + d.height), 1) - minY;
    const pct = (v, t) => `${(v / t) * 100}%`;
    const on = C.status.open;
    return `
      <section class="jt-sec">
        ${secHead('fa-display', 'Monitor', 'Pick the screen in your kitchen. This is saved for this computer only.',
          '<button type="button" class="po-btn-ghost" id="kdm-identify" title="Show each monitor\'s number on it"><i class="fa fa-hashtag"></i> Identify</button>')}
        <div class="cdm-status ${on ? 'on' : ''}">
          <span class="cdm-status-ic"><i class="fa ${on ? 'fa-tv' : 'fa-power-off'}"></i></span>
          <div>
            <b>${on ? `Showing on ${showing ? `monitor ${showing.index}` : 'a monitor'}` : 'The kitchen display is closed'}</b>
            <small>${on ? 'The kitchen sees new orders on it.' : 'Open it to show it on the monitor you pick below.'}</small>
          </div>
          <span style="margin-left:auto;display:flex;gap:8px">
            ${on && chosen && chosen !== showing ? '<button type="button" class="po-btn-ghost" data-act="open"><i class="fa fa-right-left"></i> Move here</button>' : ''}
            ${on
              ? '<button type="button" class="po-btn-ghost bp-danger-ghost" data-act="close"><i class="fa fa-power-off"></i> Close display</button>'
              : '<button type="button" class="po-btn-primary" data-act="open"><i class="fa fa-play"></i> Open display</button>'}
          </span>
        </div>
        ${ds.length < 2 ? `
          <div class="cdm-note"><i class="fa fa-circle-info"></i>
            <span>Only one monitor is connected. Plug in the kitchen monitor and it shows up here. Until then the display opens in a window on this screen. In a kitchen with its own computer, that is all you need.</span>
          </div>` : ''}
        <div class="cdm-layout" style="aspect-ratio:${Math.max(1.6, W / H)}">
          ${ds.map(d => `
            <button type="button" class="cdm-mon${d === chosen ? ' on' : ''}" data-mon="${d.id}"
              style="left:${pct(d.x - minX, W)};top:${pct(d.y - minY, H)};width:${pct(d.width, W)};height:${pct(d.height, H)}">
              <b>${d.index}</b>
              <small>${esc(d.label)}</small>
              <small>${d.width} x ${d.height}${d.touch ? ' · touch' : ''}</small>
              ${d.primary ? '<em>Main screen</em>' : ''}
              ${d === showing ? '<i class="fa fa-circle cdm-mon-live" title="Showing now"></i>' : ''}
            </button>`).join('')}
        </div>
        <small class="bp-help"><i class="fa fa-circle-info"></i> Click a monitor to use it for the kitchen.</small>
        <div class="cdm-group">
          ${localToggle('auto_open', 'Open when the app starts', 'The kitchen display comes up by itself on this computer.')}
          ${localToggle('fullscreen', 'Full screen on the kitchen monitor', 'Used on a second monitor. Turn off to move or size it yourself.')}
          ${localToggle('keep_awake', 'Keep the screen on', 'The screen does not go to sleep while the kitchen display is open.')}
        </div>
      </section>`;
  }

  function secStation() {
    const cur = C.stations.some(s => s.id === C.local.station_id) ? C.local.station_id : '';
    const card = (id, icon, name, sub) => `
      <button type="button" class="cdm-mode cdm-mode-row${cur === id ? ' on' : ''}" data-station="${esc(id)}">
        <span class="cdm-mode-check"><i class="fa fa-check"></i></span>
        <span class="cdm-mode-ic"><i class="fa ${icon}" style="margin:0"></i></span>
        <span><b>${esc(name)}</b><p>${sub}</p></span>
      </button>`;
    return `
      <section class="jt-sec">
        ${secHead('fa-kitchen-set', 'Station', 'Show only the food this screen has to make.', PC_ONLY)}
        <div class="cdm-modes">
          ${card('', 'fa-layer-group', 'All stations', 'Every item of every order')}
          ${C.stations.map(s => card(s.id, 'fa-utensils', s.name, 'Only items made here')).join('')}
        </div>
        <div class="cdm-note"><i class="fa fa-circle-info"></i>
          <span>Start Preparing, Mark Ready and Served change the whole order, for every station.</span>
        </div>
        <div class="jt-toggle-row cdm-toggle" style="cursor:default">
          <span><b>Set up stations</b><small>Stations and their menu categories are the ones used by Kitchen Printers.</small></span>
          <button type="button" class="po-btn-ghost" id="kdm-stations"><i class="fa fa-pen"></i> Edit stations</button>
        </div>
      </section>`;
  }

  function secTheme() {
    const accent = get('theme.accent');
    return `
      <section class="jt-sec">
        ${secHead('fa-palette', 'Theme & text', 'Used on every kitchen screen of the business.')}
        <div class="svc-form-group">
          <label class="svc-form-label">Template</label>
          ${THEME_GROUPS.map(([title, list]) => `
          <div class="kdm-tp-group">${title}</div>
          <div class="cdm-tps">
            ${list.map(([key, name, sub, acc, bg, bar, card, line]) => `
              <button type="button" class="cdm-tp${get('theme.style') === key ? ' on' : ''}" data-theme-tpl="${key}" aria-pressed="${get('theme.style') === key}">
                <span class="kdm-art" style="--a-page:${bg};--a-bar:${bar};--a-card:${card};--a-line:${line};--a-hi:${acc}">
                  <em></em><i></i><i></i><i></i>
                </span>
                <b>${name}</b><small>${sub}</small>
              </button>`).join('')}
          </div>`).join('')}
          <small class="bp-help">Picking a template also sets its highlight colour. You can change that below.</small>
        </div>
        ${range('theme.font_scale', 'Text size', 80, 180, '%', 5)}
        <div class="svc-form-group">
          <label class="svc-form-label">Highlight colour (quantities and buttons at the top)</label>
          <div class="cdm-color">
            <input type="color" data-k="theme.accent" value="${esc(accent)}">
            <span class="cdm-swatches">${SWATCHES.map(c => `<button type="button" class="cdm-sw${accent === c ? ' on' : ''}" style="background:${c}" data-swatch="${c}" title="${c}"></button>`).join('')}</span>
          </div>
        </div>
      </section>`;
  }

  function secTickets() {
    return `
      <section class="jt-sec">
        ${secHead('fa-receipt', 'Tickets', 'What cooks see on each order.')}
        ${seg('tickets.size', 'Ticket width', [['small', 'Small'], ['medium', 'Medium'], ['large', 'Large']])}
        ${seg('tickets.sort', 'Show first', [['oldest', 'Oldest order'], ['newest', 'Newest order']])}
        <div class="cdm-group">
          ${toggle('tickets.show_table', 'Table')}
          ${toggle('tickets.show_customer', 'Customer name')}
          ${toggle('tickets.show_type', 'Order type', 'Dine in, takeaway, delivery or room service.')}
          ${toggle('tickets.show_notes', 'Notes', 'Notes on the order and on each item. Picked options always show.')}
          ${toggle('tickets.show_totals', 'Items to cook', 'A bar at the top that adds up the same item over all orders.')}
        </div>
      </section>`;
  }

  function secOrders() {
    const on = C.work.orders.types;
    return `
      <section class="jt-sec">
        ${secHead('fa-layer-group', 'Orders shown', 'Used on every kitchen screen of the business.')}
        <div class="svc-form-group">
          <label class="svc-form-label">Order types</label>
          <div class="cdm-cats">
            ${TYPES.filter(([k]) => k !== 'room_service' || hasFeature('hotel_management')).map(([k, icon, l]) => `<button type="button" class="cdm-cat${on.includes(k) ? ' on' : ''}" data-type="${k}" aria-pressed="${on.includes(k)}"><i class="fa ${icon}"></i> ${l}</button>`).join('')}
          </div>
          <small class="bp-help">At least one stays on.</small>
        </div>
        ${toggle('orders.show_ready', 'Keep ready orders on the screen', 'Off: an order leaves the kitchen display when it is marked ready. Mark it served in the Orders list.')}
      </section>`;
  }

  function secTimer() {
    return `
      <section class="jt-sec">
        ${secHead('fa-stopwatch', 'Timer colours', 'Each ticket shows how long the customer has been waiting.')}
        ${toggle('timer.enabled', 'Colour late orders', 'Off: the minutes still show, without colours.')}
        ${C.work.timer.enabled ? `
          ${range('timer.warn', '<i class="fa fa-circle" style="color:#f59e0b"></i> Yellow after', 1, 60, ' min')}
          ${range('timer.urgent', '<i class="fa fa-circle" style="color:#ef4444"></i> Red after', 2, 90, ' min')}` : ''}
      </section>`;
  }

  function secSound() {
    return `
      <section class="jt-sec">
        ${secHead('fa-bell', 'New order sound', 'Plays when a new order or an added item reaches this screen.', PC_ONLY)}
        ${localToggle('sound', 'Play a sound')}
        ${C.local.sound ? `
          ${segRow('data-local-seg="sound_name"', C.local.sound_name, 'Sound', [['bell', 'Kitchen bell'], ['beep', 'Beep']])}
          ${rangeRow('data-local-range="volume"', C.local.volume, 'Volume', 10, 100, '%', 5)}
          ${localToggle('repeat', 'Repeat until someone starts', 'Rings every 10 seconds while an order is waiting.')}
          <div><button type="button" class="po-btn-ghost" id="kdm-test-sound"><i class="fa fa-volume-high"></i> Test sound</button></div>` : ''}
      </section>
      <section class="jt-sec">
        ${secHead('fa-rotate', 'Refresh', 'How often the kitchen display looks for new orders. Used on every kitchen screen.')}
        ${range('refresh', 'Check every', 5, 120, ' s', 5)}
      </section>`;
  }

  // ── Events ────────────────────────────────────────────────────────────────
  function bind(el) {
    el.querySelectorAll('input[data-k]').forEach(inp => {
      const path = inp.dataset.k;
      inp.addEventListener(inp.type === 'checkbox' ? 'change' : 'input', () => {
        set(path, inp.type === 'checkbox' ? inp.checked : inp.type === 'range' ? Number(inp.value) : inp.value);
        if (path === 'timer.enabled') { renderSection(); return; }
        if (inp.type === 'range') showRange(inp);
        if (path === 'theme.accent') markSwatch(el);
        if (path.startsWith('timer.')) keepTimerOrder(el, path);
        changed();
      });
    });
    el.querySelectorAll('[data-seg]').forEach(b => b.addEventListener('click', () => {
      set(b.dataset.seg, b.dataset.val);
      b.parentElement.querySelectorAll('[data-seg]').forEach(x => x.classList.toggle('active', x === b));
      changed();
    }));
    el.querySelectorAll('[data-theme-tpl]').forEach(b => b.addEventListener('click', () => {
      const tpl = THEMES.find(t => t[0] === b.dataset.themeTpl);
      if (get('theme.style') === tpl[0]) return; // keep a highlight colour picked by hand
      set('theme.style', tpl[0]);
      set('theme.accent', tpl[3]);
      renderSection();
    }));
    el.querySelectorAll('[data-swatch]').forEach(b => b.addEventListener('click', () => {
      set('theme.accent', b.dataset.swatch);
      el.querySelector('input[data-k="theme.accent"]').value = b.dataset.swatch;
      markSwatch(el);
      changed();
    }));
    el.querySelectorAll('[data-type]').forEach(b => b.addEventListener('click', () => {
      const cur = C.work.orders.types;
      const next = TYPES.map(t => t[0]).filter(k => (k === b.dataset.type ? !cur.includes(k) : cur.includes(k)));
      if (!next.length) { toast('Keep at least one order type on.', 'info'); return; }
      C.work.orders.types = next;
      renderSection();
    }));

    // This PC
    el.querySelectorAll('[data-local]').forEach(inp => inp.addEventListener('change', async () => {
      const key = inp.dataset.local;
      await saveLocal({ [key]: inp.checked });
      if (key === 'fullscreen' && C.status.open) await openDisplay();
      if (key === 'sound') renderSection();
    }));
    el.querySelectorAll('[data-local-seg]').forEach(b => b.addEventListener('click', async () => {
      await saveLocal({ [b.dataset.localSeg]: b.dataset.val });
      b.parentElement.querySelectorAll('[data-local-seg]').forEach(x => x.classList.toggle('active', x === b));
      playSound();
    }));
    el.querySelectorAll('[data-local-range]').forEach(inp => {
      inp.addEventListener('input', () => showRange(inp));
      inp.addEventListener('change', async () => { await saveLocal({ [inp.dataset.localRange]: Number(inp.value) }); playSound(); });
    });
    el.querySelector('#kdm-test-sound')?.addEventListener('click', playSound);
    el.querySelectorAll('[data-station]').forEach(b => b.addEventListener('click', async () => {
      await saveLocal({ station_id: b.dataset.station });
      renderSection();
    }));
    el.querySelector('#kdm-stations')?.addEventListener('click', () => window.openKitchenPrinters?.());

    // Monitor
    el.querySelectorAll('[data-mon]').forEach(b => b.addEventListener('click', async () => {
      await saveLocal({ display_id: Number(b.dataset.mon) });
      await refreshStatus();
      renderSection();
    }));
    el.querySelector('#kdm-identify')?.addEventListener('click', () => E.cdIdentify?.());
    el.querySelectorAll('[data-act]').forEach(b => b.addEventListener('click', () => (b.dataset.act === 'open' ? openDisplay() : closeDisplay())));
  }

  const showRange = inp => { inp.parentElement.querySelector('output').textContent = `${inp.value}${inp.dataset.unit}`; };
  const markSwatch = el => el.querySelectorAll('[data-swatch]').forEach(s => s.classList.toggle('on', s.dataset.swatch === get('theme.accent')));

  // Red always comes after yellow: moving one past the other pushes it along
  function keepTimerOrder(el, moved) {
    const t = C.work.timer;
    if (t.urgent > t.warn) return;
    const other = moved === 'timer.warn' ? 'timer.urgent' : 'timer.warn';
    set(other, moved === 'timer.warn' ? t.warn + 1 : t.urgent - 1);
    const inp = el.querySelector(`input[data-k="${other}"]`);
    inp.value = get(other);
    showRange(inp);
  }

  function playSound() {
    const a = new Audio(C.local.sound_name === 'beep' ? 'sounds/beep.wav' : 'sounds/bell_kitchen.mp3');
    a.volume = C.local.volume / 100;
    a.play().catch(() => toast('This computer could not play the sound.', 'error'));
  }

  // ── Preview ───────────────────────────────────────────────────────────────
  function changed() {
    markDirty();
    pushPreview();
  }

  function renderChips() {
    const list = FILTERS.filter(([k]) => k !== 'ready' || C.work.orders.show_ready);
    if (!list.some(([k]) => k === C.filter)) C.filter = 'open';
    const html = list.map(([k, l]) => `<button type="button" class="cdm-chip${k === C.filter ? ' on' : ''}" data-filter="${k}">${l}</button>`).join('');
    document.querySelectorAll('[data-kdm-chips]').forEach(box => { box.innerHTML = html; });
  }

  function bindChips(box) {
    box.addEventListener('click', e => {
      const b = e.target.closest('[data-filter]');
      if (!b) return;
      C.filter = b.dataset.filter;
      pushPreview();
    });
  }

  // One fresh, one yellow and one red order at least, whatever the timer is set to
  function sampleOrders() {
    const { warn, urgent } = C.work.timer;
    const stations = C.stations.length ? C.stations : [{ id: '' }];
    let n = 0;
    const item = (quantity, name, options_label = '', notes = '') => ({ id: ++n, quantity, name, options_label, notes, station_id: stations[(n - 1) % stations.length].id });
    const order = (id, order_type, status, mins, table, customer_name, notes, items) => ({
      id, order_number: `ORD-${1000 + id}`, order_type, status, table: table ? { name: table } : null, customer_name, notes, items,
      created_at: new Date(Date.now() - mins * 60000 - 5000).toISOString(),
    });
    return [
      order(1, 'dine_in', 'preparing', urgent + 2, 'T1', '', '', [item(2, 'Chicken Kottu', 'Large', 'Less spicy'), item(1, 'Lime Juice'), item(1, 'Fried Rice')]),
      order(2, 'delivery', 'ready', warn, '', 'Nimal', 'Call on arrival', [item(1, 'Pizza', 'Medium, Extra cheese'), item(2, 'Iced Coffee')]),
      order(3, 'takeaway', 'pending', warn, '', 'Sara', '', [item(1, 'Chicken Kottu', 'Regular'), item(3, 'Spring Rolls')]),
      order(4, 'dine_in', 'pending', 1, 'T3', 'Family of 4', 'Birthday - bring the cake last', [item(2, 'Pizza', 'Large'), item(1, 'Garden Salad', '', 'No onions'), item(4, 'Lime Juice')]),
      order(5, 'takeaway', 'pending', 0, '', '', '', [item(1, 'Iced Coffee'), item(1, 'Fried Rice', '', 'No egg')]),
    ];
  }

  function pushPreview() {
    renderChips();
    const note = isDirty() ? 'Showing your unsaved changes' : 'Same as the kitchen monitor';
    document.querySelectorAll('[data-kdm-note]').forEach(el => { el.textContent = note; });
    const msg = {
      __kds: true, settings: C.work, stations: C.stations, local: C.local,
      orders: C.filter === 'empty' ? [] : sampleOrders(), filter: C.filter === 'empty' ? 'open' : C.filter,
    };
    ['kdm-frame', 'kdm-big-frame'].forEach(id => byId(id)?.contentWindow?.postMessage(clone(msg), '*'));
  }

  function openBigPreview() {
    if (byId(BIG_ID)) return;
    const wrap = document.createElement('div');
    wrap.id = BIG_ID;
    wrap.className = 'cdm-big-wrap';
    wrap.innerHTML = `
      <div class="cdm-big-panel" role="dialog" aria-label="Big preview">
        <div class="cdm-big-head">
          <div class="cdm-big-title"><b><i class="fa fa-eye"></i> Live preview</b><small data-kdm-note></small></div>
          <div class="cdm-prev-chips cdm-big-chips" data-kdm-chips></div>
          <button type="button" class="mac-close-btn" data-big-close title="Close (Esc)"><i class="fa fa-xmark"></i></button>
        </div>
        <div class="cdm-big-stage">
          <div class="cdm-monitor-screen cdm-big-screen kdm-screen">
            <iframe id="kdm-big-frame" src="kitchen.html?preview=1" title="Kitchen display big preview" tabindex="-1"></iframe>
          </div>
        </div>
      </div>`;
    document.body.appendChild(wrap);
    const box = wrap.querySelector('.kdm-screen');
    const stage = wrap.querySelector('.cdm-big-stage');
    const frame = wrap.querySelector('iframe');
    const fit = () => {
      const w = Math.floor(Math.min(stage.clientWidth - 14, (stage.clientHeight - 14) * FRAME_W / FRAME_H));
      box.style.width = `${w}px`;
      box.style.height = `${Math.round(w * FRAME_H / FRAME_W)}px`;
      frame.style.transform = `scale(${w / FRAME_W})`;
    };
    C.bigObserver = new ResizeObserver(fit);
    C.bigObserver.observe(stage);
    frame.addEventListener('load', () => { fit(); pushPreview(); });
    wrap.addEventListener('mousedown', e => { if (e.target === wrap) closeBigPreview(); });
    wrap.querySelector('[data-big-close]').addEventListener('click', closeBigPreview);
    bindChips(wrap.querySelector('[data-kdm-chips]'));
    C.bigKey = e => {
      if (e.key !== 'Escape') return;
      e.preventDefault();
      e.stopPropagation();
      closeBigPreview();
    };
    document.addEventListener('keydown', C.bigKey, true);
    pushPreview();
    requestAnimationFrame(() => wrap.classList.add('in'));
  }

  function closeBigPreview() {
    const wrap = byId(BIG_ID);
    if (!wrap) return;
    C.bigObserver.disconnect();
    document.removeEventListener('keydown', C.bigKey, true);
    wrap.remove();
  }

  // ── Save ──────────────────────────────────────────────────────────────────
  function markDirty() {
    const btn = byId('kdm-save');
    if (!btn) return;
    const dirty = isDirty();
    const note = byId('kdm-foot-note');
    note.classList.toggle('dirty', dirty);
    note.innerHTML = dirty
      ? '<i class="fa fa-circle"></i> Unsaved changes <kbd>Ctrl</kbd>+<kbd>S</kbd> to save'
      : `<i class="fa fa-circle-check"></i> All changes saved${C.status.open ? ' - showing on the kitchen monitor' : ''}`;
    const [st, html] = C.saving ? ['saving', '<span class="bp-save-spin"></span> Saving...']
      : dirty ? ['ready', '<i class="fa fa-check"></i> Save changes']
        : C.flash ? ['saved', '<i class="fa fa-circle-check"></i> Saved']
          : ['idle', '<i class="fa fa-check"></i> Saved'];
    btn.className = `po-btn-primary bp-save-btn is-${st}`;
    btn.innerHTML = html;
    btn.disabled = st !== 'ready';
  }

  function showError(msg) {
    const a = byId('kdm-alert');
    if (!a) { toast(msg, 'error'); return; }
    a.textContent = msg;
    a.style.display = '';
    byId('kdm-content').scrollTop = 0;
  }

  async function save() {
    if (C.saving) return false;
    if (!isDirty()) return true;
    C.saving = true;
    clearTimeout(C.flashTimer);
    C.flash = false;
    markDirty();
    const sent = clone(C.work);
    const res = await API.rstKitchenDisplayUpdate(sent).catch(() => ({ status: 0 }));
    C.saving = false;
    if (res.status !== 200) {
      markDirty();
      showError(res.status === 0 ? 'You are offline. Connect to the internet to save the kitchen display.' : firstError(res, 'Could not save the kitchen display.'));
      return false;
    }
    const untouched = JSON.stringify(C.work) === JSON.stringify(sent);
    applyData(res.body?.data?.settings ? res.body.data : { settings: sent });
    if (untouched) C.work = clone(C.live); // else keep what was changed while saving
    if (res.offline) toast('No internet - kitchen display settings saved on this PC. They upload when the internet is back.', 'info');
    C.flash = true;
    C.flashTimer = setTimeout(() => { C.flash = false; markDirty(); }, 2200);
    if (isOpen()) renderSection();
    sendConfig();
    return true;
  }

  // ── Wiring ────────────────────────────────────────────────────────────────
  E.onKdsStatus?.(st => { C.status = st; statusChanged(); });

  // Delegated: the ribbon can be redrawn (ribbon.json, ribbon customise)
  document.addEventListener('click', e => {
    if (e.target.closest('#rb-rst-kitchen-settings, #rb-rst-pos-kds-settings')) open();
  });

  document.addEventListener('keydown', e => {
    if (!(e.ctrlKey || e.metaKey) || e.key.toLowerCase() !== 's' || !isOpen()) return;
    if (win().querySelector('.bp-sheet-wrap')) return;
    e.preventDefault();
    save();
  });

  // Called by showApp() in app.js once the user is signed in and features are known
  async function onAppReady() {
    C.loaded = false; // may be another business now
    if (!hasFeature('restaurant') || !hasMemberPerm('rst_kitchen')) return;
    await loadLocal();
    await refreshStatus();
    if (C.local.auto_open && !C.status.open) await E.openKds?.({ quiet: C.status.displays.length > 1 });
  }

  // Kitchen Printers saved its stations
  function stationsChanged(stations) {
    C.stations = (stations || []).map(s => ({ id: s.id, name: s.name }));
    sendConfig();
    if (isOpen()) renderSection();
  }

  // For the Kitchen Display view inside the app: the business rules, without this PC's station
  function arrange(orders) {
    const { orders: rules, tickets } = C.live;
    const dir = tickets.sort === 'oldest' ? 1 : -1;
    return orders
      .filter(o => rules.types.includes(o.order_type) && (rules.show_ready || o.status !== 'ready'))
      .sort((a, b) => dir * (new Date(a.created_at) - new Date(b.created_at) || a.id - b.id));
  }

  window.KitchenDisplay = { open, load, onAppReady, stationsChanged, arrange, settings: () => C.live, stations: () => C.stations };
})();
