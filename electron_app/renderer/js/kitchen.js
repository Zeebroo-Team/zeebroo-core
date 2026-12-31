'use strict';

/*
 * Kitchen Display window (kitchen.html).
 *
 * Business settings (look, tickets, order types, timer, refresh) come from
 * GET /restaurant/kitchen-display. Station, sound and monitor are this PC's own
 * (desktop config `kitchen_display`). Both are edited in Kitchen Display
 * Settings (js/kitchen-display-manager.js), which sends changes here at once.
 *
 * ?preview=1: the live preview inside that window. No server calls; settings and
 * sample orders arrive by postMessage.
 */

// ── Helpers ───────────────────────────────────────────────────────────────────
const $ = id => document.getElementById(id);
function esc(str) {
  return String(str ?? '').replace(/[&<>"']/g, c =>
    ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[c])
  );
}

const PREVIEW = new URLSearchParams(location.search).has('preview');
const CONFIG_REFRESH_MS = 5 * 60 * 1000; // settings changed on another computer
const REPEAT_SOUND_MS   = 10000;

// Until the server answers. Mirrors KitchenDisplayService::defaults().
const DEFAULT_SETTINGS = {
  theme:   { style: 'dark', accent: '#f59e0b', font_scale: 100 },
  tickets: { size: 'medium', sort: 'newest', show_type: true, show_table: true, show_customer: true, show_notes: true, show_totals: false },
  orders:  { types: ['dine_in', 'takeaway', 'delivery', 'room_service'], show_ready: true },
  timer:   { enabled: true, warn: 8, urgent: 15 },
  refresh: 30,
};
const DEFAULT_LOCAL = { station_id: '', sound: true, sound_name: 'bell', volume: 70, repeat: false };

// ── State ─────────────────────────────────────────────────────────────────────
const kds = {
  all:           [],        // open orders as the server sent them
  orders:        [],        // what this screen shows (types, station, ready, sorted)
  settings:      DEFAULT_SETTINGS,
  local:         DEFAULT_LOCAL,
  stations:      [],
  filterStatus:  'open',
  refreshTimer:  null,
  known:         null,      // item ids seen so far; null until the first load
  busy:          new Set(), // orders whose status is being saved
  changes:       0,         // counts status changes, to drop answers from before them
  fetching:      false,
};

// ── API helper ────────────────────────────────────────────────────────────────
async function api(method, path, body = null) {
  try {
    return await window.electronAPI.apiRequest(method, path, body);
  } catch (e) {
    return { status: 0, body: null };
  }
}

// ── Settings ──────────────────────────────────────────────────────────────────
function kdsApplySettings({ settings, stations, local } = {}) {
  if (settings) {
    kds.settings = Object.fromEntries(Object.entries(DEFAULT_SETTINGS).map(([k, d]) =>
      [k, typeof d === 'object' ? { ...d, ...(settings[k] || {}) } : (settings[k] ?? d)]));
  }
  if (stations) kds.stations = stations;
  if (local) kds.local = { ...DEFAULT_LOCAL, ...local };

  const { theme, tickets } = kds.settings;
  const root = document.documentElement;
  root.dataset.style = theme.style;
  root.dataset.size  = tickets.size;
  root.style.setProperty('--accent', theme.accent);
  root.style.setProperty('--on-accent', kdsTextOn(theme.accent));
  root.style.setProperty('--fs', String(theme.font_scale / 100));

  const station = kdsStation();
  $('kds-title').textContent = station ? `Kitchen Display - ${station.name}` : 'Kitchen Display';
  if (!PREVIEW) kdsSchedule();
}

// Dark or white text, whichever reads better on the accent colour
function kdsTextOn(hex) {
  const n = parseInt(String(hex).slice(1), 16) || 0;
  return ((n >> 16) * 299 + ((n >> 8) & 255) * 587 + (n & 255) * 114) / 1000 > 145 ? '#111827' : '#ffffff';
}

// The station this screen is limited to. A station that was deleted counts as "all".
function kdsStation() {
  return kds.stations.find(s => s.id === kds.local.station_id) || null;
}

async function kdsLoadConfig() {
  const [cfg, res] = await Promise.all([
    window.electronAPI.getConfig().catch(() => null),
    api('GET', '/restaurant/kitchen-display'),
  ]);
  kdsApplySettings({
    local: cfg?.kitchen_display || {},
    ...(res.status === 200 ? { settings: res.body?.data?.settings, stations: res.body?.data?.stations } : {}),
  });
}

// ── Init ──────────────────────────────────────────────────────────────────────
async function kdsInit() {
  await kdsLoadConfig();
  await kdsFetch();
  setInterval(kdsTickTimers, 15000);
  setInterval(async () => { await kdsLoadConfig(); kdsRefreshView(); }, CONFIG_REFRESH_MS);
  setInterval(() => {
    if (kds.local.repeat && kds.orders.some(o => o.status === 'pending')) kdsPlaySound();
  }, REPEAT_SOUND_MS);
}

function kdsSchedule() {
  clearInterval(kds.refreshTimer);
  kds.refreshTimer = setInterval(() => kdsFetch(), Math.max(5, Number(kds.settings.refresh) || 30) * 1000);
}

// ── Fetch open orders ─────────────────────────────────────────────────────────
async function kdsFetch({ manual = false } = {}) {
  if (kds.fetching) return;
  kds.fetching = true;
  const btn = $('btn-refresh');
  if (manual) { btn.innerHTML = '<i class="fa fa-rotate-right fa-spin"></i>'; btn.disabled = true; }

  const changes = kds.changes;
  const res = await api('GET', '/restaurant/orders?status=open&per_page=100&stations=1');

  kds.fetching = false;
  if (manual) { btn.innerHTML = '<i class="fa fa-rotate-right"></i>'; btn.disabled = false; }

  const ok = res.status === 200;
  kdsSetLive(ok && !res.offline);
  if (!ok) {
    // First load failed: say so instead of spinning forever
    if (kds.known === null) {
      $('kds-loading').innerHTML = '<i class="fa fa-triangle-exclamation"></i><p>Could not load the orders. Trying again...</p>';
    }
    return;
  }
  // A status was changed here while this was loading: the answer may be older than the change.
  if (changes !== kds.changes || kds.busy.size) { setTimeout(() => kdsFetch(), 1000); return; }

  kds.all = res.body?.data || [];
  kdsRefreshView();
  kdsAnnounceNew();

  if (!res.offline) {
    $('kds-last-update').textContent = 'Updated ' + new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
  }
}

function kdsSetLive(live) {
  const el = $('kds-live');
  el.classList.toggle('off', !live);
  el.querySelector('span').textContent = live ? 'Live' : 'No connection';
}

// ── What this screen shows ────────────────────────────────────────────────────
function kdsRefreshView() {
  const { orders: rules, tickets } = kds.settings;
  const station = kdsStation();
  const dir = tickets.sort === 'oldest' ? 1 : -1;

  // A station sees its own dishes, and how far it got with them (not the order's status)
  kds.orders = kds.all
    .filter(o => rules.types.includes(o.order_type))
    .map(o => {
      if (!station) return { ...o, items: kdsFlat(o.items) };
      const items = kdsFlat(o.items).filter(i => i.station_id === station.id && i.status !== 'cancelled');
      return { ...o, items, order_status: o.status, status: items.length ? kdsLowest(items) : 'served' };
    })
    .filter(o => o.status !== 'served' && (rules.show_ready || o.status !== 'ready'))
    .sort((a, b) => dir * (new Date(a.created_at) - new Date(b.created_at) || a.id - b.id));

  document.querySelector('.kds-filter-tab[data-status="ready"]').style.display = rules.show_ready ? '' : 'none';
  if (!rules.show_ready && kds.filterStatus === 'ready') kdsSetFilter('open');

  kdsUpdateCounts();
  kdsRenderTotals();
  kdsRender();
}

// ── New order sound ───────────────────────────────────────────────────────────
function kdsAnnounceNew() {
  // By item, so food added to an order already on the screen rings too
  const ids = kds.orders.filter(o => o.status === 'pending').flatMap(o => (o.items || []).map(i => i.id));
  const isNew = kds.known !== null && ids.some(id => !kds.known.has(id));
  kds.known = new Set([...(kds.known || []), ...ids]);
  if (isNew) kdsPlaySound();
}

function kdsPlaySound() {
  if (!kds.local.sound) return;
  const a = new Audio(kds.local.sound_name === 'beep' ? 'sounds/beep.wav' : 'sounds/bell_kitchen.mp3');
  a.volume = Math.min(1, Math.max(0, (Number(kds.local.volume) || 0) / 100));
  a.play().catch(() => { /* no sound device */ });
}

// ── Count badges ──────────────────────────────────────────────────────────────
function kdsUpdateCounts() {
  const c = { pending: 0, preparing: 0, ready: 0 };
  kds.orders.forEach(o => { if (c[o.status] !== undefined) c[o.status]++; });
  ['pending','preparing','ready'].forEach(s => {
    const el = $(`cnt-${s}`);
    el.textContent   = c[s] || '';
    el.style.display = c[s] ? '' : 'none';
  });
}

// "7 Chicken Kottu": everything still to cook, added up over all orders
function kdsRenderTotals() {
  const box = $('kds-totals');
  const sums = new Map();
  if (kds.settings.tickets.show_totals) {
    kds.orders.filter(o => o.status !== 'ready').forEach(o => (o.items || []).forEach(i => {
      if (['ready', 'served', 'cancelled'].includes(i.status)) return; // done, or packaged
      const key = i.options_label ? `${i.name} (${i.options_label})` : i.name;
      sums.set(key, (sums.get(key) || 0) + (Number(i.quantity) || 0));
    }));
  }
  box.style.display = sums.size ? '' : 'none';
  box.innerHTML = '<b>To cook</b>' + [...sums].sort((a, b) => b[1] - a[1])
    .map(([name, qty]) => `<span><em>${qty}</em> ${esc(name)}</span>`).join('');
}

// ── Render tickets ────────────────────────────────────────────────────────────
function kdsRender() {
  const grid    = $('kds-grid');
  const loading = $('kds-loading');

  grid.querySelectorAll('.kds-ticket').forEach(el => el.remove());

  const status = kds.filterStatus;
  const orders = status === 'open'
    ? kds.orders
    : kds.orders.filter(o => o.status === status);

  if (!orders.length) {
    loading.style.display = '';
    loading.innerHTML = `
      <i class="fa fa-check-circle" style="color:#22c55e"></i>
      <p>All clear - no active orders</p>`;
    return;
  }

  loading.style.display = 'none';
  orders.forEach(o => grid.appendChild(kdsTicket(o)));
}

// '' | 'warn' | 'urgent'
function kdsUrgency(mins) {
  const { enabled, warn, urgent } = kds.settings.timer;
  if (!enabled) return '';
  return mins >= urgent ? 'urgent' : mins >= warn ? 'warn' : '';
}

const KDS_FLOW = ['pending', 'preparing', 'ready', 'served'];

// A combo (set meal) is made as its dishes, each at its own station
function kdsFlat(items) {
  // Inventory products (a soda bottle) are not made in the kitchen
  return (items || []).filter(i => !i.product_id).flatMap(i => (i.combo_items?.length
    ? i.combo_items.map(p => ({ ...p, combo_name: i.name, notes: p.notes || i.notes || null }))
    : [i])).filter(i => !i.no_kitchen); // nor are outsourced dishes that go straight to the customer
}

// The step the slowest of these dishes is at
function kdsLowest(items) {
  return KDS_FLOW[Math.min(...items.map(i => Math.max(0, KDS_FLOW.indexOf(i.status || 'pending'))))];
}

// "Grill Ready · Bar Preparing": how the other stations are doing with this order
function kdsStationChips(order) {
  if (kds.stations.length < 2) return '';
  const mine = kdsStation()?.id;
  const all  = kds.all.find(o => o.id === order.id) || order;
  const by   = new Map();
  kdsFlat(all.items).forEach(i => {
    if (i.status === 'cancelled' || !i.station_id) return;
    if (!by.has(i.station_id)) by.set(i.station_id, []);
    by.get(i.station_id).push(i);
  });
  if (by.size < 2) return '';
  // All stations at the same step: the ticket's own status already says it
  if (!mine && new Set([...by.values()].map(kdsLowest)).size < 2) return '';
  const label = { pending: 'Waiting', preparing: 'Preparing', ready: 'Ready', served: 'Served' };
  const chips = kds.stations.filter(s => s.id !== mine && by.has(s.id)).map(s => {
    const st = kdsLowest(by.get(s.id));
    return `<span class="kds-chip ${st}">${st === 'ready' || st === 'served' ? '<i class="fa fa-check"></i> ' : ''}${esc(s.name)} ${label[st]}</span>`;
  }).join('');
  return chips ? `<div class="kds-chips">${chips}</div>` : '';
}

// status now: [next status, button style, icon, label]
const KDS_ACTIONS = {
  pending:   ['preparing', 'start',  'fa-fire',         'Start Preparing'],
  preparing: ['ready',     'ready',  'fa-bell',         'Mark Ready'],
  ready:     ['served',    'served', 'fa-circle-check', 'Served'],
};

// ── Build one ticket element ──────────────────────────────────────────────────
function kdsTicket(order) {
  const show = kds.settings.tickets;
  const el   = document.createElement('div');
  const mins = kdsAge(order.created_at);
  const urg  = kdsUrgency(mins);
  el.className = `kds-ticket status-${order.status} ${urg ? `urg-${urg}` : ''}`.trim();

  const typeLabel = order.order_type === 'dine_in' ? 'Dine In'
    : order.order_type === 'takeaway' ? 'Takeaway'
    : order.order_type === 'room_service' ? 'Room Service'
    : (order.delivery_service && order.delivery_service !== 'own' && order.delivery_service_name) || 'Delivery';

  const metaHtml =
    // Always shown: without it nobody knows where the food goes
    (order.room_name ? `<div class="kds-meta"><i class="fa fa-bed"></i> ${esc(/^room\b/i.test(order.room_name) ? order.room_name : `Room ${order.room_name}`)}</div>` : '') +
    (show.show_table && order.table ? `<div class="kds-meta"><i class="fa fa-table-cells-large"></i> ${esc(order.table.name)}</div>` : '') +
    (show.show_customer && order.customer_name ? `<div class="kds-meta"><i class="fa fa-user"></i> ${esc(order.customer_name)}</div>` : '') +
    (show.show_notes && order.notes ? `<div class="kds-meta kds-meta-note"><i class="fa fa-note-sticky"></i> ${esc(order.notes)}</div>` : '');

  // All stations: dishes a station already finished are ticked
  const itemsHtml = (order.items || []).filter(i => i.status !== 'cancelled').map(i =>
    `<div class="kds-item${!kdsStation() && order.status !== 'ready' && (i.status === 'ready' || i.status === 'served') ? ' done' : ''}">
       <span class="kds-qty">×${esc(i.quantity)}</span>
       <span class="kds-name">${esc(i.name)}</span>
     </div>${i.combo_name ? `<div class="kds-note">${esc(i.combo_name)}</div>` : ''}${i.options_label ? `<div class="kds-note kds-opt">${esc(i.options_label)}</div>` : ''}${show.show_notes && i.notes ? `<div class="kds-note">${esc(i.notes)}</div>` : ''}`
  ).join('');

  const action = KDS_ACTIONS[order.status];
  const busy   = kds.busy.has(order.id);
  const actionHtml = action
    ? `<button class="kds-action ${action[1]}" data-id="${order.id}" data-next="${action[0]}"${busy ? ' disabled' : ''}>${
        busy ? '<i class="fa fa-spinner fa-spin"></i>' : `<i class="fa ${action[2]}"></i> ${action[3]}`}</button>`
    : '';

  el.innerHTML = `
    <div class="kds-ticket-hdr">
      <span class="kds-order-num">${esc(order.order_number)}</span>
      ${show.show_type ? `<span class="kds-type-badge ${esc(order.order_type)}">${esc(typeLabel)}</span>` : ''}
      <span class="kds-timer ${urg || 'ok'}" data-created="${esc(order.created_at||'')}">${mins}m</span>
    </div>
    ${metaHtml}
    ${kdsStationChips(order)}
    <div class="kds-items">${itemsHtml}</div>
    <div class="kds-footer">${actionHtml}</div>`;

  return el;
}

function kdsAge(createdAt) {
  if (!createdAt) return 0;
  return Math.max(0, Math.floor((Date.now() - new Date(createdAt).getTime()) / 60000));
}

// ── Tick timers in-place (no network) ────────────────────────────────────────
function kdsTickTimers() {
  document.querySelectorAll('#kds-grid .kds-timer').forEach(el => {
    const mins = kdsAge(el.dataset.created);
    const urg  = kdsUrgency(mins);
    el.textContent = `${mins}m`;
    el.className   = `kds-timer ${urg || 'ok'}`;
    const ticket = el.closest('.kds-ticket');
    ticket.classList.toggle('urg-warn', urg === 'warn');
    ticket.classList.toggle('urg-urgent', urg === 'urgent');
  });
}

// ── Status transition (delegated) ────────────────────────────────────────────
$('kds-grid').addEventListener('click', async e => {
  const btn = e.target.closest('[data-next]');
  if (!btn || PREVIEW) return;

  const orderId   = Number(btn.dataset.id);
  const newStatus = btn.dataset.next;
  if (kds.busy.has(orderId)) return;

  // A station screen moves only its own dishes; the server works out the order's status
  const station = kdsStation();
  kds.busy.add(orderId);
  kdsRender();
  const res = station
    ? await api('PATCH', `/restaurant/orders/${orderId}/station-status`, { station_id: station.id, status: newStatus })
    : await api('PATCH', `/restaurant/orders/${orderId}/status`, { status: newStatus });
  kds.busy.delete(orderId);
  kds.changes++;

  if (res.status === 200 && station && res.body?.data) {
    const fresh = res.body.data;
    kds.all = fresh.status === 'served'
      ? kds.all.filter(o => o.id !== orderId)
      : kds.all.map(o => (o.id === orderId ? fresh : o));
  } else if (res.status === 200) {
    if (newStatus === 'served') kds.all = kds.all.filter(o => o.id !== orderId);
    else kds.all.filter(o => o.id === orderId).forEach(o => {
      o.status = newStatus;
      // Every dish comes along, as on the server
      (o.items || []).flatMap(i => [i, ...(i.combo_items || [])]).forEach(i => {
        if (i.status !== 'cancelled' && KDS_FLOW.indexOf(i.status || 'pending') < KDS_FLOW.indexOf(newStatus)) i.status = newStatus;
      });
    });
  } else {
    $('kds-last-update').textContent = 'Could not update the order';
    kdsFetch(); // changed or cancelled somewhere else: show how it is now
  }
  kdsRefreshView();
});

// ── Filter tabs ───────────────────────────────────────────────────────────────
function kdsSetFilter(status) {
  kds.filterStatus = status;
  document.querySelectorAll('.kds-filter-tab').forEach(b => b.classList.toggle('active', b.dataset.status === status));
}
document.querySelectorAll('.kds-filter-tab').forEach(btn => {
  btn.addEventListener('click', () => { kdsSetFilter(btn.dataset.status); kdsRender(); });
});

// ── Start ─────────────────────────────────────────────────────────────────────
if (PREVIEW) {
  window.addEventListener('message', e => {
    if (e.source !== window.parent || !e.data?.__kds) return;
    const { settings, stations, local, orders, filter } = e.data;
    kdsApplySettings({ settings, stations, local });
    kds.all = orders || [];
    kdsSetFilter(filter || 'open');
    kdsRefreshView();
  });
} else {
  $('btn-refresh').addEventListener('click', () => { kdsFetch({ manual: true }); RstSoldOut.tick(); });
  // Dishes that ran out (js/restaurant-sold-out.js)
  $('btn-soldout').addEventListener('click', () => RstSoldOut.open());
  window.addEventListener('rst-sold-out', () => {
    const n = RstSoldOut.count();
    $('cnt-soldout').textContent   = n;
    $('cnt-soldout').style.display = n ? '' : 'none';
  });
  RstSoldOut.load();
  setInterval(() => RstSoldOut.tick(), 15000);
  $('btn-minimize').addEventListener('click', () => window.electronAPI.kdsMinimize());
  $('btn-close').addEventListener('click', () => window.electronAPI.kdsClose());

  // It can open in full screen, so ask instead of assuming
  $('btn-fullscreen').addEventListener('click', async () => {
    window.electronAPI.kdsFullscreen(!(await window.electronAPI.kdsIsFullScreen()));
  });
  window.addEventListener('resize', async () => {
    $('fs-icon').className = (await window.electronAPI.kdsIsFullScreen()) ? 'fa fa-compress' : 'fa fa-expand';
  });

  window.electronAPI.onKdsMessage(msg => {
    if (msg?.type !== 'config' && msg?.type !== 'local') return;
    kdsApplySettings(msg);
    if (kds.known === null) return; // still loading: the first load draws it
    kdsRefreshView();
    // Orders another station or order type brings in are not new: no sound for them
    kds.all.forEach(o => (o.items || []).forEach(i => kds.known.add(i.id)));
  });
  kdsInit();
}
