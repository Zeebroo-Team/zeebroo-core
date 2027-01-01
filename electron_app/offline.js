'use strict';

// ── Offline mode ──────────────────────────────────────────────────────────
// Sits between the renderer and the API (main.js routes every 'api-request'
// through handle()). While the server is reachable it is a pass-through that
// also keeps a local copy of what the POS needs. When the internet drops:
//
//   - GETs are answered from disk: the full product catalog (searched and
//     paginated locally), customers, and the screens of every tab (downloaded
//     in the background, plus every screen the user opened), searched and
//     filtered locally;
//   - POST /online/checkout is saved to an outbox on disk and a local receipt
//     is returned, so the cashier keeps selling;
//   - any other change (bills, employees, invoices, service requests,
//     settings, …) is kept on this PC, shown at once, and uploaded in order;
//   - a background worker uploads the outbox when the server is back. Every
//     sale carries a client_uuid, so a retry can never create a duplicate.
//
// Everything lives in <userData>/offline/<business>-<branch>/ as JSON files
// written atomically, so it survives the PC being switched off. The server
// accepts offline sales up to 7 days old (PosOfflineSaleApiController::MAX_AGE_DAYS).

const fs     = require('fs');
const path   = require('path');
const crypto = require('crypto');

const MAX_OFFLINE_DAYS   = 7;
const PROBE_INTERVAL_MS  = 15 * 1000;        // how often to check while offline
const CATALOG_REFRESH_MS = 15 * 60 * 1000;   // background catalog refresh while online
const PRODUCT_REFRESH_MS = 3 * 60 * 1000;    // changed products only (prices / stock from other tills)
const OUTBOX_RETRY_MS    = 60 * 1000;        // retry pending sales after a server error
const CACHE_MAX_ENTRIES  = 2500;
const CACHE_MAX_BYTES    = 6 * 1024 * 1024;  // skip caching single responses bigger than this
const INST_COPY_MAX_BYTES = 16 * 1024 * 1024; // GET /installments/offline: every active plan in one answer
// The screen cache is split over this many files, so saving one screen
// rewrites a small file instead of every screen at once.
const CACHE_SHARDS       = 32;
const SYNCED_KEEP_MS     = 3 * 24 * 3600 * 1000;
const BY_IDS_CHUNK       = 100;
// Signing in offline reuses the last online sign-in on this PC, for this long.
const OFFLINE_LOGIN_DAYS = 30;

// POS screens downloaded with the catalog so they open offline even if the
// user never visited them since the last restart. Paths must match api.js exactly.
const WARM_PATHS = [
  '/auth/me', '/me', '/businesses', '/online/branches', '/online/settings', '/online/features',
  '/online/invoice-setup', '/accounts', '/banks', '/bank-types', '/counters', '/customer-categories',
  '/cash-drawer', '/today-summary', '/eod', '/sales?q=', '/online/return-reasons', '/sale-reverts/reasons',
  '/online/sale-campaigns/products', '/service/pos/catalog?q=&category=',
  '/gift-cards?q=&status=', '/coupons?q=&status=',
  // Sales → Rental asks for up to 100 rows (per_page=100)
  '/product-rentals?q=&status=all&per_page=100', '/product-rentals?q=&status=active&per_page=100', '/product-rentals?q=&status=overdue&per_page=100',
  // Repair jobs (POS → Jobs, Services → Jobs)
  '/jobs/statuses', '/jobs/templates', '/jobs/orders?q=&status=ready&page=1', '/jobs/orders?q=&status=open&page=1', '/jobs/orders?q=&status=&page=1',
  // The forms an installment sale asks, and the customer display design
  '/custom-forms', '/customer-display',
  // Home dashboard
  '/finance/flow', '/finance/overview', '/business-flow/summary', '/expenses/overview', '/expenses/bills',
  '/hr/employees', '/hr/departments', '/hr/payroll/cycles', '/crm/projects', '/notifications/settings',
];
// Every other tab (Home, Sales, Inventory, Finance, HR, Services, Settings):
// list screens downloaded too, refreshed less often than the POS ones.
const MODULE_WARM_PATHS = [
  // Sales
  '/invoices?q=&status=all', '/quotations?q=&status=all', '/sales-orders?q=&status=all',
  '/subscriptions?q=&status=all&per_page=100', '/sales/pending-credits', '/sale-reverts?page=1', '/sale-cheques?page=1',
  // Inventory
  '/categories?q=&status=&page=1', '/categories/parent-options', '/brands?q=&status=', '/product-countries?q=&status=', '/discounts?q=&status=',
  '/sale-campaigns?q=&status=', '/gift-card-groups?q=&status=', '/stock-audits?page=1', '/stock-transfers?page=1&q=',
  '/cheques?filter=all', '/grns?q=&payment=all', '/grn-permissions', '/purchase-orders?q=&status=',
  '/suppliers?q=&page=1', '/supplier-categories', '/units', '/online/barcodes/products',
  // Finance
  '/loans', '/rentals', '/properties', '/expenses/rentals', '/expenses/modifications', '/expenses/investments',
  '/budgets', '/profit-report?period=30', '/payroll-overview', '/expenses/bill-assignment-targets',
  // HR
  '/hr/job-titles', '/hr/leave-requests', '/hr/leave-requests?status=pending', '/hr/leave-policies', '/hr/settings',
  '/hr/allowance-types', '/hr/payroll/rule-sets', '/hr/payroll/templates',
  // Services
  '/service/requests?q=&status=', '/service/catalog?q=', '/service/categories',
  // Installment plans with schedules (POS → Installments, Sales → Installments):
  // a big download, so every 30 minutes, or straight after this PC's own uploads
  '/installments/offline',
  // Settings, notifications, Home CRM card
  '/users', '/roles', '/branches', '/cashiers', '/mail/settings',
  '/notifications?limit=5', '/notifications?limit=1', '/notifications?status=all&limit=100', '/crm/overview',
];
const MODULE_WARM_MS = 30 * 60 * 1000;
// Lists whose most recent records are also downloaded in full (GET <list>/<id>),
// so their detail screens open offline.
const DETAIL_WARM_LISTS = [
  '/hr/employees', '/hr/departments', '/hr/payroll/cycles', '/hr/payroll/rule-sets',
  '/expenses/bills', '/loans', '/rentals', '/expenses/modifications', '/expenses/investments', '/budgets',
  '/invoices?q=&status=all', '/quotations?q=&status=all', '/sales-orders?q=&status=all',
  '/purchase-orders?q=&status=', '/grns?q=&payment=all', '/suppliers?q=&page=1',
  '/stock-audits?page=1', '/stock-transfers?page=1&q=', '/service/catalog?q=',
  '/jobs/orders?q=&status=open&page=1',
];
const DETAIL_WARM_MAX = 25;
// Restaurant: only for businesses with the restaurant feature. The menu, tables and
// open orders come with every refresh; the other screens every 30 minutes.
const RST_LIVE_PATHS = [
  '/restaurant/orders/bootstrap', '/restaurant/tables', '/restaurant/sold-out',
  '/restaurant/orders?q=&status=all&page=1&type=all&per_page=100',
  '/restaurant/orders?status=unpaid&type=dine_in&per_page=100',
  '/restaurant/orders?status=unpaid&type=takeaway,delivery,room_service&per_page=100&page=1',
  '/restaurant/orders?status=open&per_page=100&stations=1',
];
const RST_WARM_PATHS = [
  '/restaurant/menu-items?q=&status=all&page=1&per_page=100', '/restaurant/menu-categories?q=', '/restaurant/menus',
  '/restaurant/ingredients?q=', '/restaurant/settings', '/restaurant/kitchen-display', '/restaurant/delivery-services',
  '/restaurant/outsource/items',
];
const DETAIL_WARM_MS  = 6 * 3600 * 1000;
// Hotel: only for businesses with the hotel feature, to look things up offline (changes
// always need the server). Who is here and what is booked come with every refresh, the
// rest every 30 minutes. The paths carry the date, so they are made when needed.
const HOTEL_LIST = '&page=1&per_page=100';
const hotelLivePaths = (today, yesterday) => [
  `/hotel/overview?today=${today}`, `/hotel/front-desk?today=${today}`, `/hotel/front-desk/rooms?today=${today}`, '/hotel/rooms',
  `/hotel/calendar?from=${yesterday}&days=62&today=${today}`,
  `/hotel/bookings?view=upcoming&q=&source=${HOTEL_LIST}&today=${today}`,
  `/hotel/housekeeping?today=${today}`, '/hotel/housekeeping/problems?page=1&per_page=20', '/hotel/requests?page=1&per_page=20&q=',
  `/hotel/tours?view=booked&q=${HOTEL_LIST}`,
];
const hotelWarmPaths = today => [
  ...['past', 'cancelled', 'all'].map(v => `/hotel/bookings?view=${v}&q=&source=${HOTEL_LIST}&today=${today}`),
  ...['done', 'cancelled'].map(v => `/hotel/tours?view=${v}&q=${HOTEL_LIST}`),
  `/hotel/rates?today=${today}`, '/hotel/tours/services', '/hotel/tours/companies', '/hotel/companies', '/hotel/message-settings',
];
const HOTEL_BILL_MAX = 40; // bills of the guests in the hotel
// Free rooms and prices are only true at the moment they are asked: never from an old copy.
const HOTEL_ASK_NOW = /^\/hotel\/(availability|empty-nights|price-items|alerts|alerts\/guest|guest-page|food-orders|tour-requests|bookings\/\d+\/(departure|guest-count|rooms)|stays\/\d+\/move)$/;
// CRM: fetched only for businesses that can read /crm/projects. Paths must match api.js exactly.
const CRM_WARM_PATHS = [
  '/crm/permissions/me', '/crm/contacts?q=', '/crm/tasks?filter=open', '/crm/tasks?filter=overdue', '/crm/tasks?filter=completed',
  ...['mine', 'team'].flatMap(scope => ['pending', 'overdue', 'today', 'done', 'all'].map(status => `/crm/follow-ups?scope=${scope}&status=${status}`)),
  '/crm/inbox?filter=all&q=', '/crm/quotation-approvals', '/crm/statuses', '/crm/lost-reasons', '/crm/lead-sources',
  '/crm/custom-statuses', '/crm/form-templates', '/crm/settings', '/crm/notification-preferences', '/crm/org', '/crm/permissions',
];
// Each relation's own screens, and the screens of its most recently worked leads.
const CRM_BOARD_SCREENS = ['pipeline', 'stages', 'forms', 'custom-fields', 'custom-data-leads', 'contacts?q=&stage_id=&source='];
const CRM_LEAD_SCREENS  = ['workspace', 'summary', 'timeline', 'messages', 'attachments', 'tasks', 'quotations', 'follow-ups', 'history', 'assignees', 'close-options'];
const CRM_PROJECT_MAX   = 30;
const CRM_LEAD_WARM_MAX = 40;
const CRM_QUOTATION_WARM_MAX = 5;
// The collection of every CRM change queued offline: one write can touch a
// board, a lead's tabs and the task lists, so they are refreshed together.
const CRM_SCOPE = '/crm';
// Screens the user opened (with their own dates and filters) are refreshed too.
const LEARNED_WARM_MAX  = 200;
const LEARNED_WARM_MS   = 60 * 60 * 1000;
const LEARNED_KEEP_MS   = 14 * 24 * 3600 * 1000;
// A screen the server refused (403: the role or plan doesn't allow it) is not
// asked for again by the background refresh for this long. Without this, every
// 15-minute run re-requested ~30 CRM screens a cashier can't open.
const DENIED_RETRY_MS   = 6 * 3600 * 1000;
// How many of the most recent sales to keep in full (for returns / voids offline).
const WARM_SALE_DETAILS = 30;
// Per-user (not per-business) reads — also kept in the signed-in user's own cache,
// because they are read before a business is picked.
const USER_PATHS = ['/auth/me', '/me', '/businesses'];

// Keys the renderer adds to a checkout body only for offline use; never sent to the server.
const OFFLINE_ONLY_ITEM_KEYS = ['offline_unit_price', 'offline_name'];
const OFFLINE_ONLY_BODY_KEYS = ['offline_summary'];

function isUnreachable(status) {
  return status === 0 || status === 502 || status === 503 || status === 504;
}

function splitPath(p) {
  const i = p.indexOf('?');
  return i < 0 ? [p, new URLSearchParams()] : [p.slice(0, i), new URLSearchParams(p.slice(i + 1))];
}

function readJson(file, fallback) {
  try {
    if (fs.existsSync(file)) return JSON.parse(fs.readFileSync(file, 'utf8'));
  } catch (err) {
    console.error('[offline] could not read', file, err.message);
  }
  return fallback;
}

// Write to a temp file, flush it to disk, then rename over the old file — a
// power cut mid-write leaves the previous version intact instead of a half file.
function writeJsonAtomic(file, data) {
  const tmp = file + '.tmp';
  const fd = fs.openSync(tmp, 'w');
  try {
    fs.writeSync(fd, JSON.stringify(data));
    fs.fsyncSync(fd);
  } finally {
    fs.closeSync(fd);
  }
  fs.renameSync(tmp, file);
}

async function writeJsonAtomicAsync(file, data) {
  const tmp = `${file}.${process.pid}-${Date.now()}.tmp`;
  const fh = await fs.promises.open(tmp, 'w');
  try {
    await fh.writeFile(JSON.stringify(data));
    await fh.sync();
  } finally {
    await fh.close();
  }
  await fs.promises.rename(tmp, file);
}

const sleep = ms => new Promise(r => setTimeout(r, ms));

function tokenKey(token) {
  return token ? crypto.createHash('sha256').update(String(token)).digest('hex').slice(0, 24) : null;
}

function passwordHash(password, salt) {
  return crypto.scryptSync(String(password), salt, 32).toString('hex');
}

function passwordMatches(password, entry) {
  const a = Buffer.from(passwordHash(password, entry.salt), 'hex');
  const b = Buffer.from(entry.hash, 'hex');
  return a.length === b.length && crypto.timingSafeEqual(a, b);
}

const CUSTOMER_FIELDS = ['name', 'phone', 'email', 'address', 'notes', 'customer_type', 'customer_category_id'];

function pick(obj, keys) {
  const out = {};
  keys.forEach(k => { if (obj && obj[k] !== undefined) out[k] = obj[k]; });
  return out;
}

function shardOf(key) {
  let h = 0;
  for (let i = 0; i < key.length; i += 1) h = (h * 31 + key.charCodeAt(i)) | 0;
  return Math.abs(h) % CACHE_SHARDS;
}

// The screen cache, oldest first (the order evictions go by). Reads the
// shard files plus the single cache.json older versions wrote.
function loadCache(dir) {
  const entries = Object.entries(readJson(path.join(dir, 'cache.json'), {}));
  const shardDir = path.join(dir, 'cache');
  if (fs.existsSync(shardDir)) {
    for (const f of fs.readdirSync(shardDir)) {
      if (/^shard-\d+\.json$/.test(f)) entries.push(...Object.entries(readJson(path.join(shardDir, f), {})));
    }
  }
  entries.sort((a, b) => (a[1]?.at || 0) - (b[1]?.at || 0));
  return Object.fromEntries(entries);
}

// ── Generic offline changes (every tab other than the POS screens) ──────
// Ids made on this PC for records added offline: negative and far below any
// real number a form sends, so they can be found and swapped once uploaded.
const TEMP_ID_MAX = -1e11;
const isTempId = v => (typeof v === 'number' && v <= TEMP_ID_MAX) || (typeof v === 'string' && /^-\d{12,}$/.test(v));
const TEMP_ID_IN_PATH = /\/-\d{12,}(?=\/|$|\?)/;

// Writes that only make sense with the server there (AI, e-mail, sign-in,
// backups, imports that report per-row results, …): answered "needs internet".
const ONLINE_ONLY_WRITES = new RegExp([
  '^/(auth|backup|guide|businesses|developers|online/barcodes)(/|$)',
  // Product variants: created with real ids, SKU checks and batch barcodes on the server
  '^/(product-attributes|online/products/\\d+/variants)(/|$)',
  // Table bookings: the server checks for clashes with other bookings
  '^/restaurant/reservations(/|$)',
  // Restaurant menus: the server checks the dishes, and every till reads them
  '^/restaurant/(menus|menu-designer)(/|$)',
  // Delivery services: new ones get their id on the server, and every till reads them
  '^/restaurant/delivery-services$',
  // Taking a dish off a sent order: the server checks what the kitchen and other tills did
  '^/restaurant/orders/-?\\d+/items/-?\\d+/remove$',
  // Kitchen stations: the server works out the order's status from every station
  '^/restaurant/orders/-?\\d+/station-status$',
  // Bill discounts: checked against the bill every till shares
  '^/restaurant/orders/discount$',
  // Charging a bill to a hotel room: the server checks that the guest is still there
  '^/restaurant/orders/charge-to-room$',
  // Moving or merging tables: the server checks what the other tills did
  '^/restaurant/tables/-?\\d+/move$',
  // Waste, expiry dates and stock counts: checked against the stock every till shares
  '^/restaurant/(ingredients/-?\\d+/(waste|expiry(/\\d+/waste)?)|stock-counts)$',
  // Outsourced dishes (GRNs, returns, waste): checked against the stock every till shares
  '^/restaurant/outsource(/|$)',
  // Sold out dishes: the other tills and the kitchen have to be told
  '^/restaurant/sold-out(/|$)',
  // The food cost limit: the reports that use it are worked out on the server
  '^/restaurant/reports(/|$)',
  // Purchase order / GRN print design: one per business, read by every PC
  '^/purchase-print-setup$',
  // Hotel rooms: room numbers are checked on the server, and every PC reads them
  '^/hotel(/|$)',
  '^/mail/(send|sync|test|verify-credentials)$',
  '/(generate-ai|ai-chat|ai-content|ai-fill|scan|preview|stock-check|generate-skus|check-skus|enable-share|notify|import|install|force-delete)$',
  // "Write with AI" drafts (Website Design / Store Setup): never queued
  '/ai/',
].join('|'));

// POSTs to a collection that are actions, not "add a record".
const COLLECTION_ACTIONS = /^(read-all|clear-all|reorder|positions|actions|resolve|sync|send|test)$/;

// Status a record shows right away after an action taken offline.
const ACTION_STATUS = {
  'mark-sent': 'sent', 'mark-paid': 'paid', 'mark-overdue': 'overdue', cancel: 'cancelled',
  accept: 'accepted', reject: 'rejected', confirm: 'confirmed', complete: 'completed', approve: 'approved',
};

// Which record a write is about: /hr/employees/12/access → collection
// /hr/employees, id 12, rest ['access'].
function parseTarget(method, pathname) {
  const segs = pathname.split('/').filter(Boolean);
  let idx = -1;
  for (let i = segs.length - 1; i >= 0; i -= 1) {
    if (/^-?\d+$/.test(segs[i])) { idx = i; break; }
  }
  if (idx < 0) {
    return { collection: `/${segs.join('/')}`, id: null, rest: [], create: method === 'POST' && !COLLECTION_ACTIONS.test(segs[segs.length - 1] || '') };
  }
  return { collection: `/${segs.slice(0, idx).join('/')}`, id: Number(segs[idx]), rest: segs.slice(idx + 1), create: false };
}

const isRows = a => Array.isArray(a) && (a.length === 0 || (a[0] !== null && typeof a[0] === 'object'));

// Where a list response keeps its rows: { data: [...] }, { data: { data: [...] } },
// { data: { employees: [...], stats } }, …
function findRows(body) {
  if (!body || typeof body !== 'object') return null;
  const names = ['items', 'rows', 'list', 'records', 'results'];
  if (isRows(body.data)) return { holder: body, key: 'data' };
  const d = body.data && typeof body.data === 'object' && !Array.isArray(body.data) ? body.data : null;
  if (d) {
    if (isRows(d.data)) return { holder: d, key: 'data' };
    for (const k of names) if (isRows(d[k])) return { holder: d, key: k };
    const withIds = Object.keys(d).filter(k => isRows(d[k]) && d[k].length && d[k][0].id !== undefined);
    if (withIds.length === 1) return { holder: d, key: withIds[0] };
  }
  for (const k of names) if (isRows(body[k])) return { holder: body, key: k };
  return null;
}

// Empty values shaped like an existing row, so a screen drawing a record
// added offline finds every field it expects.
function blankLike(sample, depth = 0) {
  const out = {};
  if (!sample || typeof sample !== 'object' || Array.isArray(sample)) return out;
  for (const [k, v] of Object.entries(sample)) {
    if (typeof v === 'number') out[k] = 0;
    else if (typeof v === 'string') out[k] = '';
    else if (typeof v === 'boolean') out[k] = false;
    else if (Array.isArray(v)) out[k] = [];
    else if (v && typeof v === 'object') out[k] = depth < 2 ? blankLike(v, depth + 1) : null;
    else out[k] = null;
  }
  return out;
}

function primitiveFields(body) {
  const out = {};
  for (const [k, v] of Object.entries(body || {})) {
    if (v === null || ['string', 'number', 'boolean'].includes(typeof v)) out[k] = v;
  }
  return out;
}

function deepMap(value, fn) {
  if (Array.isArray(value)) return value.map(v => deepMap(v, fn));
  if (value && typeof value === 'object') return Object.fromEntries(Object.entries(value).map(([k, v]) => [k, deepMap(v, fn)]));
  return fn(value);
}

// Text a row can be searched by: its own values and those one level down.
function rowText(row, depth = 0) {
  if (row === null || row === undefined) return '';
  if (typeof row !== 'object') return String(row);
  if (depth > 1) return '';
  return Object.values(row).map(v => rowText(v, depth + 1)).join(' ');
}

function genericLabel(method, t, body) {
  const noun = (t.collection.split('/').filter(Boolean).pop() || 'record')
    .replace(/-/g, ' ').replace(/ies$/, 'y').replace(/(ss)es$/, '$1').replace(/([^s])s$/, '$1');
  let verb;
  if (t.create) verb = `New ${noun}`;
  else if (!t.rest.length) verb = method === 'DELETE' ? `Delete ${noun}` : `Edit ${noun}`;
  else verb = `${t.rest.join(' ').replace(/-/g, ' ').replace(/^./, c => c.toUpperCase())} (${noun})`;
  const name = body?.name || body?.title || body?.full_name || body?.bill_name || body?.subject || '';
  if (name) return `${verb}: ${name}`;
  return t.id > 0 ? `${verb} #${t.id}` : verb;
}

const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
function randomCode(len) {
  let out = '';
  for (let i = 0; i < len; i += 1) out += CODE_ALPHABET[crypto.randomInt(CODE_ALPHABET.length)];
  return out;
}

// backgroundGapMs: pause between background requests, so the server and this
// PC stay free for the user (tests pass 0).
function createOffline({ userDataDir, getConfig, request, notify, backgroundGapMs = 250 }) {
  const st = {
    online: true,
    // Screens the server answered 403 for: { key: business-branch|token, paths: Map<path, time> }.
    denied: { key: null, paths: new Map() },
    userInFlight: 0,
    lastOnlineAt: null,
    probeTimer: null,
    catalogTimer: null,
    outboxTimer: null,
    syncingOutbox: false,
    syncingCatalog: false,
    catalogProgress: null,
    lastError: null,
    dirKey: null,
    store: null,
    cacheWriteTimer: null,
    // Collections changed by uploaded offline writes: refreshed on the next download.
    refreshCollections: new Set(),
  };

  // ── Storage (one folder per business + branch) ─────────────────────────
  function scope() {
    const cfg = getConfig();
    if (!cfg.business_id) return null;
    return { businessId: cfg.business_id, branchId: cfg.branch_id || null };
  }

  function dirFor(businessId, branchId) {
    const dir = path.join(userDataDir, 'offline', `${businessId}-${branchId || 0}`);
    fs.mkdirSync(dir, { recursive: true });
    return dir;
  }

  function store() {
    const s = scope();
    if (!s) return null;
    const key = `${s.businessId}-${s.branchId || 0}`;
    if (st.dirKey === key && st.store) return st.store;
    flushCache();
    const dir = dirFor(s.businessId, s.branchId);
    st.dirKey = key;
    st.store = {
      dir,
      scope: s,
      catalog:   readJson(path.join(dir, 'catalog.json'),   { version: null, synced_at: null, products: {}, fp: {} }),
      meta:      readJson(path.join(dir, 'meta.json'),      { bootstrap: null, synced_at: null }),
      customers: readJson(path.join(dir, 'customers.json'), { synced_at: null, items: [], id_map: {} }),
      cache:     loadCache(dir),
      // Cache shard files changed since the last save; an old single
      // cache.json is rewritten as shards on the first save.
      cacheDirty: new Set(),
      legacyCache: fs.existsSync(path.join(dir, 'cache.json')),
      outbox:    readJson(path.join(dir, 'outbox.json'),    []),
      // Settings / customer changes made offline, uploaded before the sales.
      writes:    readJson(path.join(dir, 'writes.json'),    []),
    };
    return st.store;
  }

  // ── Signed-in user's own cache (reads made before a business is picked) ─
  const gst = { cache: null, timer: null };
  const globalCacheFile = () => path.join(userDataDir, 'offline', '_global', 'cache.json');

  function globalCache() {
    if (!gst.cache) gst.cache = readJson(globalCacheFile(), {});
    return gst.cache;
  }

  function rememberGlobal(p, body) {
    const tk = tokenKey(getConfig().token);
    if (!tk) return;
    const cache = globalCache();
    const key = `${tk}|${p}`;
    delete cache[key];
    cache[key] = { at: Date.now(), body };
    const keys = Object.keys(cache);
    if (keys.length > 200) keys.slice(0, keys.length - 200).forEach(k => delete cache[k]);
    if (gst.timer) return;
    gst.timer = setTimeout(() => {
      gst.timer = null;
      try {
        fs.mkdirSync(path.dirname(globalCacheFile()), { recursive: true });
        writeJsonAtomic(globalCacheFile(), globalCache());
      } catch (err) { console.error('[offline] global cache write', err.message); }
    }, 1000);
  }

  function globalGet(p) {
    const tk = tokenKey(getConfig().token);
    const hit = tk ? globalCache()[`${tk}|${p}`] : null;
    return hit ? { status: 200, offline: true, cachedAt: hit.at, body: hit.body } : null;
  }

  // ── Offline sign-in: a salted scrypt hash of the password from the last
  // successful online sign-in, plus that sign-in's response (the token).
  // Signing out only forgets the token in config.json; it is not revoked on
  // the server, so the remembered one still works once the internet is back.
  // ── Sync activity log (shown in the sync panel): connection changes,
  // uploads, downloads and failures, newest last, kept across restarts.
  const EVENTS_KEEP = 300;
  const eventsFile = () => path.join(userDataDir, 'offline', '_events.json');
  let events = null;
  function logEvent(type, text, extra = {}) {
    if (!events) events = readJson(eventsFile(), []);
    events.push({ at: new Date().toISOString(), type, text, business_id: getConfig().business_id || null, ...extra });
    if (events.length > EVENTS_KEEP) events = events.slice(-EVENTS_KEEP);
    try {
      fs.mkdirSync(path.dirname(eventsFile()), { recursive: true });
      writeJsonAtomic(eventsFile(), events);
    } catch (err) { console.error('[offline] events write', err.message); }
  }
  function listEvents() {
    if (!events) events = readJson(eventsFile(), []);
    return [...events].reverse();
  }

  const authFile = () => path.join(userDataDir, 'offline', '_auth.json');
  const loadAuth = () => readJson(authFile(), { entries: {} });
  function saveAuth(auth) {
    fs.mkdirSync(path.dirname(authFile()), { recursive: true });
    writeJsonAtomic(authFile(), auth);
  }

  // The product catalog and the screen cache can be many MB: they are written
  // in the background, a moment after the last change, so the app never
  // freezes while saving. Everything that must survive a power cut (queued
  // sales and changes, customers, receipt numbering) is still written at once.
  const BIG_FILES = ['catalog', 'cache'];
  const pendingBig = new Map();

  // save('cache') rewrites every shard; saveCacheKeys() only the ones holding those screens.
  function save(name) {
    const s = st.store;
    if (!s) return;
    if (name === 'cache') {
      for (let i = 0; i < CACHE_SHARDS; i += 1) s.cacheDirty.add(i);
      return saveLater(s, name);
    }
    if (BIG_FILES.includes(name)) return saveLater(s, name);
    writeJsonAtomic(path.join(s.dir, `${name}.json`), s[name]);
  }

  function saveCacheKeys(keys) {
    const s = st.store;
    if (!s) return;
    keys.forEach(k => s.cacheDirty.add(shardOf(k)));
    if (s.legacyCache) for (let i = 0; i < CACHE_SHARDS; i += 1) s.cacheDirty.add(i);
    saveLater(s, 'cache');
  }

  // The dirty shards' contents, taken now (later changes mark them dirty again).
  function takeCacheShards(s) {
    const shards = new Map([...s.cacheDirty].map(i => [i, {}]));
    s.cacheDirty.clear();
    for (const [k, v] of Object.entries(s.cache)) {
      const shard = shards.get(shardOf(k));
      if (shard) shard[k] = v;
    }
    return shards;
  }

  function dropLegacyCache(s) {
    if (!s.legacyCache) return;
    s.legacyCache = false;
    try { fs.unlinkSync(path.join(s.dir, 'cache.json')); } catch (_) {}
  }

  function writeCacheNow(s) {
    const dir = path.join(s.dir, 'cache');
    fs.mkdirSync(dir, { recursive: true });
    for (const [i, data] of takeCacheShards(s)) writeJsonAtomic(path.join(dir, `shard-${i}.json`), data);
    dropLegacyCache(s);
  }

  // One cache write at a time, so an older copy can never land after a newer one.
  function writeCacheLater(s) {
    s.cacheWriting = (s.cacheWriting || Promise.resolve()).then(async () => {
      const shards = takeCacheShards(s);
      if (!shards.size) return;
      const dir = path.join(s.dir, 'cache');
      await fs.promises.mkdir(dir, { recursive: true });
      try {
        for (const [i, data] of shards) await writeJsonAtomicAsync(path.join(dir, `shard-${i}.json`), data);
        dropLegacyCache(s);
      } catch (err) {
        shards.forEach((_, i) => s.cacheDirty.add(i));
        throw err;
      }
    }).catch(err => console.error('[offline] write cache', err.message));
  }

  function saveLater(s, name) {
    const key = `${s.dir}|${name}`;
    if (pendingBig.has(key)) return;
    pendingBig.set(key, {
      s, name,
      timer: setTimeout(() => {
        pendingBig.delete(key);
        if (name === 'cache') return writeCacheLater(s);
        writeJsonAtomicAsync(path.join(s.dir, `${name}.json`), s[name])
          .catch(err => console.error('[offline] write', name, err.message));
      }, 1500),
    });
  }

  // On quit / business switch: write what is still waiting, right now.
  function flushCache() {
    for (const [key, job] of pendingBig) {
      clearTimeout(job.timer);
      pendingBig.delete(key);
      try {
        if (job.name === 'cache') writeCacheNow(job.s);
        else writeJsonAtomic(path.join(job.s.dir, `${job.name}.json`), job.s[job.name]);
      } catch (err) { console.error('[offline] write', job.name, err.message); }
    }
  }

  // Outboxes of every business on this PC — a sale queued under business A
  // must still upload after the user switches to business B.
  function allOutboxes() {
    store(); // load the current folder first so its outbox is the in-memory copy
    const root = path.join(userDataDir, 'offline');
    if (!fs.existsSync(root)) return [];
    return fs.readdirSync(root).filter(key => /^\d+-\d+$/.test(key)).map(key => {
      const [businessId, branchId] = key.split('-').map(Number);
      const isCurrent = !!(st.dirKey === key && st.store);
      return {
        key,
        dir: path.join(root, key),
        businessId,
        branchId: branchId || null,
        outbox: isCurrent ? st.store.outbox : readJson(path.join(root, key, 'outbox.json'), []),
        writes: isCurrent ? st.store.writes : readJson(path.join(root, key, 'writes.json'), []),
        isCurrent,
      };
    });
  }

  function saveOutbox(box) {
    if (box.isCurrent) { st.store.outbox = box.outbox; st.store.writes = box.writes; save('outbox'); save('writes'); return; }
    writeJsonAtomic(path.join(box.dir, 'outbox.json'), box.outbox);
    writeJsonAtomic(path.join(box.dir, 'writes.json'), box.writes);
  }

  // ── Status pushed to the renderer ──────────────────────────────────────
  function status() {
    let pending = 0, failed = 0;
    for (const box of allOutboxes()) {
      for (const e of [...box.outbox, ...box.writes]) {
        if (e.status === 'pending') pending += 1;
        if (e.status === 'failed')  failed  += 1;
      }
    }
    const s = st.store;
    return {
      online:          st.online,
      lastOnlineAt:    st.lastOnlineAt,
      pending,
      failed,
      syncing:         st.syncingOutbox || st.syncingCatalog,
      catalogProgress: st.catalogProgress,
      productCount:    s ? Object.keys(s.catalog.products).length : 0,
      customerCount:   s ? s.customers.items.length : 0,
      screenCount:     s ? Object.keys(s.cache).length : 0,
      catalogSyncedAt: s ? s.catalog.synced_at : null,
      lastError:       st.lastError,
      maxOfflineDays:  MAX_OFFLINE_DAYS,
    };
  }

  function emit() {
    try { notify(status()); } catch (_) {}
  }

  function setOnline(flag) {
    if (flag) st.lastOnlineAt = new Date().toISOString();
    if (st.online === flag) return;
    st.online = flag;
    logEvent(flag ? 'online' : 'offline', flag ? 'Internet is back' : 'Internet connection lost - working offline');
    emit();
    if (flag) {
      stopProbe();
      syncOutbox().then(() => syncCatalog());
    } else {
      startProbe();
    }
  }

  // ── Network helpers ────────────────────────────────────────────────────
  async function net(method, p, body, opts = {}) {
    try {
      return await request(method, p, body, opts);
    } catch (err) {
      return { status: 0, body: { message: err.message } };
    }
  }

  // Background work (catalog download, uploads) always gives way to the
  // user: it waits while any screen is loading, then goes one request at a time.
  async function bgNet(method, p, body, opts = {}) {
    const since = Date.now();
    while (st.userInFlight > 0 && Date.now() - since < 60000) await sleep(200);
    if (backgroundGapMs) await sleep(backgroundGapMs);
    return net(method, p, body, opts);
  }

  function startProbe() {
    if (st.probeTimer) return;
    st.probeTimer = setInterval(async () => {
      if (!getConfig().token) return;
      const res = await net('GET', '/auth/me', null, { timeout: 8000 });
      if (!isUnreachable(res.status)) setOnline(true);
    }, PROBE_INTERVAL_MS);
  }

  // One quick check of the server itself (same call as the probe): true when it cannot be reached.
  async function serverUnreachable() {
    const res = await net('GET', '/auth/me', null, { timeout: 8000 });
    return isUnreachable(res.status);
  }

  function stopProbe() {
    if (st.probeTimer) { clearInterval(st.probeTimer); st.probeTimer = null; }
  }

  // The raw network error (e.g. "getaddrinfo ENOTFOUND …") is kept for logs
  // only — the user sees a plain message.
  function offlineResponse(netBody = {}) {
    return {
      status: 0,
      offline: true,
      body: {
        message: 'No internet connection. This one needs to be online - everything else keeps working offline and syncs automatically.',
        network_error: netBody?.message || null,
      },
    };
  }

  // ── Remembering responses while online ─────────────────────────────────
  // byUser: opened on a screen (not a background refresh) — such screens are
  // kept fresh in the background too (warmLearned).
  function remember(p, body, byUser = false) {
    if (body == null) return;
    if (USER_PATHS.includes(p) || !scope()) rememberGlobal(p, body);
    const s = store();
    if (!s) return;
    const [pathname] = splitPath(p);

    if (pathname === '/online/settings' && s.meta.bootstrap && body.data) {
      s.meta.bootstrap.settings = body.data;
      save('meta');
    }

    if (pathname === '/online/bootstrap') {
      const data = body.data || body;
      const { products = [], products_meta, ...meta } = data;
      s.meta.bootstrap = meta;
      s.meta.synced_at = new Date().toISOString();
      save('meta');
      // Fresh cards from the grid are newer than the cached ones; keep the
      // sync-only batch barcodes, which bootstrap cards don't carry.
      let changed = false;
      for (const card of products) {
        const old = s.catalog.products[card.id];
        s.catalog.products[card.id] = { ...card, batch_skus: old?.batch_skus || [] };
        changed = true;
      }
      if (changed) save('catalog');
      return;
    }

    let json;
    try { json = JSON.stringify(body); } catch (_) { return; }
    // The installment plans come as one download: a bigger limit, and said
    // out loud in Sync activity when even that is too much (never silently).
    if (json.length > (p === INST_COPY ? INST_COPY_MAX_BYTES : CACHE_MAX_BYTES)) {
      if (p === INST_COPY) logEvent('failed', 'Too many installment plans to keep on this PC. Installments need the internet until some plans are finished.');
      return;
    }
    const used = byUser ? Date.now() : s.cache[p]?.used;
    delete s.cache[p];
    s.cache[p] = used ? { at: Date.now(), used, body } : { at: Date.now(), body };
    const touched = [p];
    const keys = Object.keys(s.cache);
    if (keys.length > CACHE_MAX_ENTRIES) {
      keys.slice(0, keys.length - CACHE_MAX_ENTRIES).forEach(k => { delete s.cache[k]; touched.push(k); });
    }
    saveCacheKeys(touched);
  }

  // ── Answering GETs from disk ───────────────────────────────────────────
  function matchesWords(card, words) {
    if (!words.length) return true;
    const hay = [
      card.name, card.sku,
      ...(card.batch_skus || []).map(b => b.sku),
      ...(card.layers || []).map(l => l.batch_sku),
    ].filter(Boolean).join(' ').toLowerCase();
    return words.every(w => hay.includes(w));
  }

  function sortCards(list, sort, lastSold) {
    const byName = (a, b) => String(a.name || '').localeCompare(String(b.name || ''));
    const price  = c => Number(c.discounted_sell_price ?? c.unit_sell_price ?? 0);
    const stock  = c => Number(c.stock_quantity ?? 0);
    const cmp = {
      name_desc:    (a, b) => byName(b, a),
      price_asc:    (a, b) => price(a) - price(b) || byName(a, b),
      price_desc:   (a, b) => price(b) - price(a) || byName(a, b),
      stock_asc:    (a, b) => stock(a) - stock(b) || byName(a, b),
      stock_desc:   (a, b) => stock(b) - stock(a) || byName(a, b),
      recent_sales: (a, b) => (lastSold[b.id] || 0) - (lastSold[a.id] || 0) || byName(a, b),
    }[sort] || byName;
    return list.sort(cmp);
  }

  // Product variants - same rules as the server (PosCatalogService):
  //  ?parent=ID     -> the variants of one main product
  //  ?variants=group -> main products only (a main product also matches a
  //                    search through its variants' names / SKUs / barcodes)
  //  default (flat)  -> variants as normal products, main products hidden
  function variantView(s, params, words) {
    const parent = Number(params.get('parent')) || 0;
    if (parent) return { keep: c => Number(c.parent_product_id) === parent, match: c => matchesWords(c, words) };
    if (params.get('variants') === 'group') {
      const viaVariant = new Set();
      if (words.length) {
        for (const c of Object.values(s.catalog.products)) {
          if (c.parent_product_id && matchesWords(c, words)) viaVariant.add(Number(c.parent_product_id));
        }
      }
      return { keep: c => !c.parent_product_id, match: c => matchesWords(c, words) || viaVariant.has(Number(c.id)) };
    }
    return { keep: c => !c.has_variants, match: c => matchesWords(c, words) };
  }

  function localBootstrap(s, params) {
    if (!s.meta.bootstrap || !Object.keys(s.catalog.products).length) return null;
    const words    = (params.get('q') || '').toLowerCase().split(/\s+/).filter(Boolean);
    const category = Number(params.get('category')) || 0;
    const perPage  = Math.max(1, Math.min(100, Number(params.get('per_page')) || 40));
    const stockSt  = params.get('stock_status');
    const lastSold = s.meta.last_sold || {};
    const view     = variantView(s, params, words);

    // Discount filter, grouped view: a main product also shows when any of its
    // variants is discounted (same as PosCatalogService on the server).
    const discountOnly = params.get('discount_only') === '1';
    const discountedParents = new Set();
    if (discountOnly && params.get('variants') === 'group') {
      for (const c of Object.values(s.catalog.products)) {
        if (c.parent_product_id && c.discount) discountedParents.add(Number(c.parent_product_id));
      }
    }

    let list = Object.values(s.catalog.products).filter(c =>
      view.keep(c) && view.match(c) &&
      (!category || (c.category_ids || []).includes(category)) &&
      (!discountOnly || c.discount || discountedParents.has(Number(c.id))) &&
      (params.get('rental_only')   !== '1' || c.is_rental) &&
      (params.get('dynamic_only')  !== '1' || c.is_dynamic_pricing) &&
      (params.get('recent_sales')  !== '1' || lastSold[c.id]) &&
      (stockSt !== 'in_stock'     || Number(c.stock_quantity) > 5) &&
      (stockSt !== 'low_stock'    || (Number(c.stock_quantity) > 0 && Number(c.stock_quantity) <= 5)) &&
      (stockSt !== 'out_of_stock' || Number(c.stock_quantity) <= 0)
    );
    list = sortCards(list, params.get('sort') || 'name_asc', lastSold);

    const total    = list.length;
    const lastPage = Math.max(1, Math.ceil(total / perPage));
    const page     = Math.min(Math.max(1, Number(params.get('page')) || 1), lastPage);
    return {
      status: 200,
      offline: true,
      body: {
        data: {
          ...s.meta.bootstrap,
          products: list.slice((page - 1) * perPage, page * perPage),
          products_meta: { current_page: page, last_page: lastPage, per_page: perPage, total },
        },
      },
    };
  }

  function localProductBySku(s, sku) {
    const needle = String(sku).trim().toLowerCase();
    const cards = Object.values(s.catalog.products);
    const exact = cards.find(c => String(c.sku || '').toLowerCase() === needle);
    if (exact) return { status: 200, offline: true, body: { data: exact } };
    for (const c of cards) {
      const hit = (c.batch_skus || []).find(b => String(b.sku).toLowerCase() === needle)
        || (c.layers || []).filter(l => l.batch_sku).map(l => ({ layer_id: l.id, sku: l.batch_sku }))
          .find(b => String(b.sku).toLowerCase() === needle);
      if (hit) {
        const layer = (c.layers || []).find(l => l.id === hit.layer_id);
        return {
          status: 200,
          offline: true,
          body: {
            data: {
              ...c,
              matched_layer_id: hit.layer_id,
              matched_batch_sku: hit.sku,
              layer_qty_remaining: layer ? Number(layer.quantity_remaining) : Number(c.stock_quantity || 0),
            },
          },
        };
      }
    }
    // A scanned serial number: the product it belongs to, with that unit preset
    const serial = normSerial(sku);
    for (const [pid, list] of Object.entries(s.catalog.serials || {})) {
      if (!list.includes(serial)) continue;
      const card = s.catalog.products[pid];
      if (card) return { status: 200, offline: true, body: { data: { ...card, matched_serial: serial } } };
    }
    return { status: 404, offline: true, body: { message: `No product found for SKU: ${sku}` } };
  }

  // ── Serial numbers in stock (downloaded copy) ──────────────────────────
  // Same rule as the server: trim, single spaces, upper case.
  const normSerial = v => String(v || '').trim().replace(/\s+/g, ' ').toUpperCase();

  function takeSerial(s, productId, serial) {
    const list = s.catalog.serials?.[productId];
    if (!list) return;
    const sn = normSerial(serial);
    s.catalog.serials[productId] = list.filter(x => x !== sn);
  }

  // GET /online/products/{id}/serials?status=in_stock while offline
  function localProductSerials(s, productId, params) {
    if (!s.catalog.serials) return null;
    const status = params.get('status') || '';
    if (status && status !== 'in_stock') return null;
    const q = normSerial(params.get('q'));
    const list = (s.catalog.serials[productId] || []).filter(x => !q || x.includes(q));
    const card = s.catalog.products[productId];
    return {
      status: 200,
      offline: true,
      body: {
        data: list.map((sn, k) => ({ id: -(k + 1), serial_number: sn, status: 'in_stock', status_label: 'In stock' })),
        meta: {
          in_stock: list.length,
          counts: { in_stock: list.length },
          stock: card ? Number(card.stock_quantity || 0) : null,
          track_serial: !!card?.track_serial,
        },
      },
    };
  }

  // Download the in-stock serial list; units in sales still waiting to upload stay out of it
  async function syncSerials(s) {
    const res = await bgNet('GET', '/online/serials/in-stock', null, { timeout: 120000 });
    if (isUnreachable(res.status)) return false;
    if (res.status !== 200) return true; // older server: no serial list, nothing to keep
    const branchId = s.scope?.branchId || null;
    const sold = new Set();
    for (const e of s.outbox || []) {
      if (e.status === 'synced') continue;
      for (const i of e.body?.items || []) if (i.serial_number) sold.add(`${i.product_id}:${normSerial(i.serial_number)}`);
    }
    const map = {};
    for (const r of res.body?.data || []) {
      if (branchId && r.b != null && Number(r.b) !== Number(branchId)) continue;
      if (sold.has(`${r.p}:${r.s}`)) continue;
      (map[r.p] = map[r.p] || []).push(r.s);
    }
    s.catalog.serials = map;
    return true;
  }

  function localProductSearch(s, params) {
    const words   = (params.get('q') || '').toLowerCase().split(/\s+/).filter(Boolean);
    const perPage = Math.max(1, Math.min(100, Number(params.get('per_page')) || 20));
    const view    = variantView(s, params, words);
    const list = sortCards(Object.values(s.catalog.products).filter(c => view.keep(c) && view.match(c)), 'name_asc', {});
    // Variants just created on this PC may not be in the local copy yet: let
    // the server answer the POS variant picker instead of showing none.
    if (Number(params.get('parent')) && !list.length) return null;
    return {
      status: 200,
      offline: true,
      body: {
        data: list.slice(0, perPage),
        meta: { current_page: 1, last_page: 1, per_page: perPage, total: Math.min(list.length, perPage) },
      },
    };
  }

  function localCustomers(s, params) {
    if (!s.customers.synced_at) return null;
    const q        = (params.get('q') || '').toLowerCase().trim();
    const category = params.get('category_id');
    const type     = params.get('customer_type');
    const list = s.customers.items
      .filter(c => !q || [c.name, c.phone, c.email].some(v => String(v || '').toLowerCase().includes(q)))
      .filter(c => !category || String(c.customer_category_id) === String(category))
      .filter(c => !type || c.customer_type === type)
      .sort((a, b) => String(a.name || '').localeCompare(String(b.name || '')));
    const perPage  = 50;
    const lastPage = Math.max(1, Math.ceil(list.length / perPage));
    const page     = Math.min(Math.max(1, Number(params.get('page')) || 1), lastPage);
    return {
      status: 200,
      offline: true,
      body: {
        data: list.slice((page - 1) * perPage, page * perPage),
        meta: { total: list.length, current_page: page, last_page: lastPage },
      },
    };
  }

  // Last online "today" numbers plus the sales made offline since then.
  function localTodaySummary(s, hit) {
    const body = JSON.parse(JSON.stringify(hit.body));
    const sales = body?.data?.sales;
    if (!sales) return { status: 200, offline: true, body };
    const today = new Date().toDateString();
    if (new Date(hit.at).toDateString() !== today) {
      Object.assign(sales, { count: 0, revenue: 0, cogs: 0, gross_profit: 0, items_sold: 0, by_method: {} });
      sales.hourly = Array.from({ length: 24 }, () => ({ count: 0, revenue: 0 }));
    }
    const round = v => Math.round(v * 100) / 100;
    const made = [
      ...s.outbox.filter(e => !e.voided).map(e => ({
        e, soldAt: new Date(e.sold_at), total: Number(e.receipt?.total || 0), m: e.body?.payment_method || 'cash',
        items: (e.body?.items || []).reduce((a, i) => a + Number(i.quantity || 0), 0),
      })),
      // Restaurant orders paid offline. A transfer or the delivery app is a card sale, as in OrderService::recordSale
      ...s.writes.filter(w => RST_PAID.test(splitPath(w.path || '')[0])).map(w => ({
        e: w, soldAt: new Date(w.created_at), total: Number(w.amount ?? w.body?.amount_tendered ?? 0),
        m: ['transfer', 'app'].includes(w.body?.payment_method) ? 'card' : w.body?.payment_method || 'cash', items: Number(w.item_count || 0),
      })),
    ];
    for (const { e, soldAt, total, m, items } of made) {
      if (soldAt.toDateString() !== today) continue;
      // Already counted by the cached server numbers?
      if (e.status === 'synced' && new Date(e.synced_at).getTime() <= hit.at) continue;
      sales.count = (sales.count || 0) + 1;
      sales.revenue = round((sales.revenue || 0) + total);
      sales.items_sold = (sales.items_sold || 0) + items;
      sales.by_method = sales.by_method || {};
      const bm = sales.by_method[m] || { count: 0, total: 0 };
      sales.by_method[m] = { count: bm.count + 1, total: round(bm.total + total) };
      if (Array.isArray(sales.hourly) && sales.hourly[soldAt.getHours()]) {
        const h = sales.hourly[soldAt.getHours()];
        h.count += 1;
        h.revenue = round(h.revenue + total);
      }
    }
    return { status: 200, offline: true, cachedAt: hit.at, body };
  }

  // Service POS search: filter the cached full service list.
  function localServiceCatalog(s, params) {
    const base = s.cache['/service/pos/catalog?q=&category='];
    if (!base) return null;
    const body = JSON.parse(JSON.stringify(base.body));
    const holder = body.data && Array.isArray(body.data.services) ? body.data : body;
    if (!Array.isArray(holder.services)) return { status: 200, offline: true, body };
    const q = (params.get('q') || '').toLowerCase().trim();
    const cat = Number(params.get('category')) || 0;
    const all = holder.services.filter(sv =>
      (!q || String(sv.name || '').toLowerCase().includes(q)) &&
      (!cat || (sv.categories || []).some(c => Number(c.id) === cat)));
    // Page it the same way the server does when per_page is sent
    const perPage = Math.max(1, Math.min(100, Number(params.get('per_page')) || all.length || 1));
    const lastPage = Math.max(1, Math.ceil(all.length / perPage));
    const page = Math.min(lastPage, Math.max(1, Number(params.get('page')) || 1));
    const start = (page - 1) * perPage;
    holder.services = all.slice(start, start + perPage);
    holder.meta = {
      current_page: page, last_page: lastPage, per_page: perPage, total: all.length,
      from: holder.services.length ? start + 1 : null,
      to: holder.services.length ? start + holder.services.length : null,
    };
    return { status: 200, offline: true, body };
  }

  // Offline sales not on the server yet, as sales-list rows (formatSaleList shape).
  function offlineSaleRows(s, q) {
    const needle = String(q || '').toLowerCase().trim();
    return s.outbox
      .filter(e => e.status !== 'synced' && e.receipt)
      .map(e => ({
        id: e.local_id, sale_number: e.offline_ref, status: e.voided ? 'void' : 'completed',
        payment_method: e.body?.payment_method, channel: 'online', total: e.receipt.total,
        cost: null, profit: null, missing_cost: false, items_count: (e.receipt.items || []).length,
        sold_at: e.sold_at, customer_name: e.receipt.customer_name, pos_customer_id: e.receipt.pos_customer_id,
        amount_paid: e.receipt.amount_paid, due_amount: e.receipt.due_amount, credit_due_date: e.receipt.credit_due_date,
        is_overdue: false, cheque_status: null, offline: true,
      }))
      .filter(r => !needle || [r.sale_number, r.customer_name].some(v => String(v || '').toLowerCase().includes(needle)))
      .sort((a, b) => String(b.sold_at).localeCompare(String(a.sold_at)));
  }

  function withOfflineSales(s, p, res) {
    const [pathname, params] = splitPath(p);
    if (!['/sales', '/sales/history'].includes(pathname) || !Array.isArray(res?.body?.data)) return res;
    if (Number(params.get('page') || 1) > 1) return res;
    const rows = offlineSaleRows(s, params.get('q'));
    if (!rows.length) return res;
    const known = new Set(res.body.data.map(r => r.sale_number));
    return { ...res, body: { ...res.body, data: [...rows.filter(r => !known.has(r.sale_number)), ...res.body.data] } };
  }

  // Sales list search while offline: filter the last downloaded list.
  function localSalesList(s, p, params) {
    const hit = s.cache[p] || s.cache['/sales?q='];
    if (!hit) return null;
    const needle = String(params.get('q') || '').toLowerCase().trim();
    const body = JSON.parse(JSON.stringify(hit.body));
    if (!s.cache[p] && Array.isArray(body.data) && needle) {
      body.data = body.data.filter(r => [r.sale_number, r.offline_ref, r.customer_name].some(v => String(v || '').toLowerCase().includes(needle)));
    }
    const limit = Number(params.get('limit')) || 0;
    if (limit && Array.isArray(body.data)) body.data = body.data.slice(0, limit);
    return { status: 200, offline: true, cachedAt: hit.at, body };
  }

  function localCodeList(s, listPath, params, view) {
    const hit = s.cache[listPath];
    if (!hit || !Array.isArray(hit.body?.data)) return null;
    const q = String(params.get('q') || '').toLowerCase().trim();
    const status = params.get('status') || '';
    const data = hit.body.data.map(view).filter(x =>
      (!q || [x.name, x.code].some(v => String(v || '').toLowerCase().includes(q))) && (!status || x.status === status));
    return { status: 200, offline: true, cachedAt: hit.at, body: { data } };
  }

  // ── Any list screen, searched / filtered offline ───────────────────────
  // A list opened with a search or filter this PC never downloaded is answered
  // from a downloaded copy of the same list: rows matching the search words,
  // and rows whose field of the same name equals each filter (status=paid, …).
  // Dates, periods and grouping change what the server adds up, so those must
  // match a downloaded copy exactly; later pages are never made up.
  const EXACT_PARAMS = /^(date_from|date_to|from|to|period|month|year|start|end|start_date|end_date|group_by|branch_id|counter_id|box|scope|type|export)$/;
  const PAGING_PARAMS = ['page', 'per_page', 'limit'];
  const isWildcard = v => v === '' || v === 'all';

  function localListFallback(s, pathname, params) {
    if (Number(params.get('page') || 1) > 1) return null;
    let best = null;
    for (const [key, hit] of Object.entries(s.cache)) {
      const [kPath, kParams] = splitPath(key);
      if (kPath !== pathname || !findRows(hit.body)) continue;
      if (Number(kParams.get('page') || 1) !== 1) continue;
      let ok = true, score = 0;
      // Every filter the downloaded copy has, the request has too…
      for (const [k, v] of kParams) {
        if (PAGING_PARAMS.includes(k) || isWildcard(v)) continue;
        if (params.get(k) !== v) { ok = false; break; }
        score += 1;
      }
      // …and the same dates / grouping.
      for (const [k, v] of params) {
        if (ok && EXACT_PARAMS.test(k) && !isWildcard(v) && kParams.get(k) !== v) ok = false;
      }
      if (ok && (!best || score > best.score || (score === best.score && hit.at > best.hit.at))) best = { hit, score, kParams };
    }
    if (!best) return null;

    const body = JSON.parse(JSON.stringify(best.hit.body));
    const { holder, key } = findRows(body);
    const before = holder[key].length;
    const words = String(params.get('q') || params.get('search') || '').toLowerCase().split(/\s+/).filter(Boolean);
    let rows = holder[key];
    if (words.length && !best.kParams.get('q')) {
      rows = rows.filter(r => { const hay = rowText(r).toLowerCase(); return words.every(w => hay.includes(w)); });
    }
    for (const [k, v] of params) {
      if (k === 'q' || k === 'search' || PAGING_PARAMS.includes(k) || EXACT_PARAMS.test(k) || isWildcard(v)) continue;
      if (best.kParams.get(k) === v || !rows.some(r => r && r[k] !== undefined)) continue;
      rows = rows.filter(r => String(r?.[k]) === v);
    }
    holder[key] = rows;
    const meta = body.meta || (holder !== body ? holder.meta : null);
    if (meta && rows.length !== before) Object.assign(meta, { total: rows.length, current_page: 1, last_page: 1 });
    return { status: 200, offline: true, cachedAt: best.hit.at, body };
  }

  // ── Sales tabs: date bar and extra filters offline ─────────────────────
  // Sales → Quotations, Invoices, Sales Orders, Recurring Sales, Rental,
  // Reverted Bills and Cheques send date_from / date_to (and validity,
  // date_field, period). The downloaded copy is the unfiltered list, so its
  // rows are filtered here the way the server's services do. These screens add
  // up their totals from the rows, except Reverted Bills and Cheques, whose
  // summary is worked out again below. Those two download only their first
  // page, so offline they show what that page holds.
  const salesDay = v => (v ? localYmd(new Date(String(v).length <= 10 ? `${v}T00:00:00` : v)) : '');
  const SALES_DATE_LISTS = {
    '/quotations': {
      day: () => r => r.quote_date,
      validity: (r, v, today) => (v === 'valid' ? (!r.expiry_date || r.expiry_date >= today) : (!!r.expiry_date && r.expiry_date < today)),
    },
    '/invoices':        { day: p => (p.get('date_field') === 'due' ? r => r.due_date : r => r.issue_date) },
    '/sales-orders':    { day: () => r => r.order_date },
    '/subscriptions':   { day: () => r => r.started_at, period: (r, v) => r.recurring_period === v },
    '/product-rentals': { day: () => r => r.rented_at },
    '/sale-reverts': {
      day: () => r => r.reverted_at,
      summary: rows => ({
        count: rows.length,
        sale_total: instR2(rows.reduce((a, r) => a + Number(r.sale_total || 0), 0)),
        amount_refunded: instR2(rows.reduce((a, r) => a + Number(r.amount_refunded || 0), 0)),
        account_reversed: instR2(rows.reduce((a, r) => a + Number(r.account_reversed || 0), 0)),
        stock_restored_qty: Math.round(rows.reduce((a, r) => a + Number(r.stock_restored_qty || 0), 0) * 1000) / 1000,
      }),
    },
    '/sale-cheques': {
      day: () => r => r.cheque_date,
      summary: (rows, today) => {
        const sum = list => instR2(list.reduce((a, r) => a + Number(r.amount || 0), 0));
        const pending = rows.filter(r => r.status === 'pending');
        const due = pending.filter(r => r.cheque_date && r.cheque_date <= today);
        const cleared = rows.filter(r => r.status === 'cleared');
        const bounced = rows.filter(r => r.status === 'bounced');
        return {
          pending_count: pending.length, pending_total: sum(pending), due_count: due.length, due_total: sum(due),
          cleared_count: cleared.length, cleared_total: sum(cleared), bounced_count: bounced.length, bounced_total: sum(bounced),
        };
      },
    },
  };
  const SALES_FILTER_PARAMS = ['date_from', 'date_to', 'date_field', 'validity', 'period'];

  function localSalesDateList(s, pathname, params) {
    const cfg = SALES_DATE_LISTS[pathname];
    if (!cfg || !SALES_FILTER_PARAMS.some(k => params.get(k))) return null;
    const base = new URLSearchParams(params);
    SALES_FILTER_PARAMS.forEach(k => base.delete(k));
    const res = localListFallback(s, pathname, base);
    const found = res && findRows(res.body);
    if (!found) return null;

    const today = localYmd();
    const from = params.get('date_from') || '';
    const to = params.get('date_to') || '';
    const dayOf = cfg.day(params);
    let rows = found.holder[found.key];
    if (from || to) {
      rows = rows.filter(r => {
        const day = salesDay(dayOf(r));
        return !!day && (!from || day >= from) && (!to || day <= to);
      });
    }
    ['validity', 'period'].forEach(k => {
      const v = params.get(k);
      if (v && cfg[k]) rows = rows.filter(r => cfg[k](r, v, today));
    });
    found.holder[found.key] = rows;
    const meta = res.body.meta;
    if (meta) Object.assign(meta, { total: rows.length, current_page: 1, last_page: 1 });
    if (cfg.summary && res.body.summary) res.body.summary = cfg.summary(rows, today);
    return res;
  }

  // ── Repair jobs offline ────────────────────────────────────────────────
  // Every job this PC knows (all downloaded lists + opened jobs + jobs taken
  // in offline), searched and filtered the way JobOrderService::list() does.
  const JOBS = '/jobs/orders';
  const jobR2 = v => Math.round((Number(v) || 0) * 100) / 100;

  function jobStatusBrief(st) {
    return st ? { id: st.id, name: st.name, color: st.color, can_issue: !!st.can_issue, is_closed: !!st.is_closed, is_cancelled: !!st.is_cancelled } : null;
  }

  function knownJobs(s) {
    const byId = new Map();
    for (const [key, hit] of Object.entries(s.cache)) {
      const [kPath] = splitPath(key);
      if (kPath === JOBS) {
        const found = findRows(hit.body);
        (found ? found.holder[found.key] : []).forEach(r => {
          const prev = byId.get(String(r.id));
          if (!prev || (hit.at || 0) >= prev.at) byId.set(String(r.id), { row: r, at: hit.at || 0 });
        });
      } else if (new RegExp(`^${JOBS}/-?\\d+$`).test(kPath) && hit.body?.data?.id != null) {
        // An opened job is the most complete copy
        byId.set(String(hit.body.data.id), { row: hit.body.data, at: Number.MAX_SAFE_INTEGER });
      }
    }
    return [...byId.values()].map(x => x.row);
  }

  function localJobsList(s, params) {
    const q = String(params.get('q') || '').toLowerCase().trim();
    const digits = q.replace(/\D+/g, '');
    const status = params.get('status') || '';
    let rows = knownJobs(s);
    if (q) {
      rows = rows.filter(j => {
        const hay = [j.job_number, j.offline_ref, j.customer_name, j.customer_phone, j.title].map(v => String(v || '').toLowerCase()).join(' ');
        if (hay.includes(q)) return true;
        return digits.length >= 4 && String(j.customer_phone || '').replace(/\D+/g, '').includes(digits);
      });
    }
    const counts = { all: 0, open: 0, ready: 0 };
    rows.forEach(j => {
      counts.all += 1;
      if (!j.status?.is_closed) counts.open += 1;
      if (j.status?.can_issue && !j.is_issued) counts.ready += 1;
      const k = String(j.job_status_id ?? 'none');
      counts[k] = (counts[k] || 0) + 1;
    });
    if (status === 'open') rows = rows.filter(j => !j.status?.is_closed);
    else if (status === 'ready') rows = rows.filter(j => j.status?.can_issue && !j.is_issued);
    else if (status === 'closed') rows = rows.filter(j => j.status?.is_closed);
    else if (/^\d+$/.test(status)) rows = rows.filter(j => String(j.job_status_id) === status);
    rows.sort((a, b) => String(b.received_at || '').localeCompare(String(a.received_at || '')));
    const canSeeCost = Object.entries(s.cache).find(([k]) => splitPath(k)[0] === JOBS)?.[1]?.body?.can_see_cost ?? false;
    // Paged like the server when per_page is sent (POS → Jobs); otherwise the first 200
    const perPage = Number(params.get('per_page')) || 0;
    if (perPage > 0) {
      const size = Math.min(200, perPage);
      const lastPage = Math.max(1, Math.ceil(rows.length / size));
      const page = Math.min(lastPage, Math.max(1, Number(params.get('page')) || 1));
      return {
        status: 200, offline: true,
        body: { data: rows.slice((page - 1) * size, page * size), meta: { total: rows.length, page, last_page: lastPage }, counts, can_see_cost: canSeeCost },
      };
    }
    return {
      status: 200, offline: true,
      body: { data: rows.slice(0, 200), meta: { total: rows.length, page: 1, last_page: 1 }, counts, can_see_cost: canSeeCost },
    };
  }

  function localJobDetail(s, id) {
    const row = knownJobs(s).find(j => String(j.id) === String(id));
    return row ? { status: 200, offline: true, body: { data: { payments: [], logs: [], ...row } } } : null;
  }

  // Status / advance changes made offline, shown on every downloaded copy of the job.
  function jobLocalEffect(s, t, body) {
    const action = t.rest[0] || null;
    if (action && action !== 'status' && action !== 'payments') return null;
    const statuses = s.cache['/jobs/statuses']?.body?.data || [];
    const now = new Date().toISOString();
    const detailKey = `${JOBS}/${t.id}`;
    const hasDetail = !!(s.cache[detailKey]?.body?.data && typeof s.cache[detailKey].body.data === 'object');
    const apply = (r, isDetail) => {
      if (!action) {
        // Edit (PUT): the bill and the asked details are lists, which the plain
        // field copy leaves out. Kept on the opened copy, or on the list row
        // when the job was never opened, so the job shows its new bill offline.
        if (Array.isArray(body.field_values)) r.field_values = body.field_values;
        if (Array.isArray(body.lines) && (isDetail || !hasDetail)) {
          const before = new Map((Array.isArray(r.lines) ? r.lines : []).map(l => [String(l.uid), l]));
          r.lines = body.lines.map(l => {
            const prev = before.get(String(l.uid));
            const out = { id: null, unit_cost: null, ...(prev || {}), ...l };
            out.stock_taken = l.line_type === 'product' && l.take_stock_now !== false;
            return out;
          });
        }
      } else if (action === 'status') {
        const to = statuses.find(x => Number(x.id) === Number(body.job_status_id));
        if (!to) return;
        const fromName = r.status?.name || null;
        r.job_status_id = to.id;
        r.status = jobStatusBrief(to);
        if (Array.isArray(r.logs)) r.logs.push({ id: null, from_name: fromName, to_name: to.name, note: body.note || null, user: null, at: now });
        if (to.is_cancelled && body.refund_advance && Number(r.advance_amount) > 0) {
          if (Array.isArray(r.payments)) r.payments.push({ id: null, type: 'refund', amount: Number(r.advance_amount), payment_method: body.refund_method || 'cash', note: 'Advance refunded: job cancelled', paid_at: now, received_by: null });
          r.advance_amount = 0;
        }
      } else if (action === 'payments') {
        const amount = Number(body.amount) || 0;
        const sign = body.type === 'refund' ? -1 : 1;
        r.advance_amount = Math.max(0, jobR2(Number(r.advance_amount || 0) + sign * amount));
        if (Array.isArray(r.payments)) r.payments.push({ id: null, type: body.type, amount, payment_method: body.payment_method || 'cash', note: body.note || null, paid_at: now, received_by: null });
      }
      r.balance_due = r.selling_price != null && r.selling_price !== '' ? jobR2(Number(r.selling_price) - Number(r.advance_amount || 0)) : null;
    };
    let view = null;
    const keys = eachCachedList(s, JOBS, rows => {
      const r = rows.find(x => String(x.id) === String(t.id));
      if (!r) return false;
      apply(r, false);
      view = view || r;
    });
    const detail = s.cache[detailKey]?.body?.data;
    if (hasDetail) { apply(detail, true); keys.push(detailKey); view = detail; }
    return { keys, view: view ? JSON.parse(JSON.stringify(view)) : null };
  }

  // A job taken in offline: the number on its printed ticket, its start status and advance.
  function jobCreateExtras(body, s) {
    const statuses = s.cache['/jobs/statuses']?.body?.data || [];
    const templates = s.cache['/jobs/templates']?.body?.data || [];
    const tpl = templates.find(t => Number(t.id) === Number(body.job_template_id)) || null;
    const start = statuses.find(x => tpl?.initial_status_id && Number(x.id) === Number(tpl.initial_status_id))
      || statuses.find(x => x.is_initial && x.is_active)
      || statuses.find(x => x.is_active && !x.is_closed) || null;
    const customer = body.pos_customer_id != null ? s.customers.items.find(c => String(c.id) === String(body.pos_customer_id)) : null;
    const advance = jobR2(body.advance_amount);
    const price = body.selling_price != null && body.selling_price !== '' ? Number(body.selling_price) : (tpl?.default_price ?? null);
    const now = body.occurred_at || new Date().toISOString();
    const row = {
      job_number: body.offline_ref, offline_ref: body.offline_ref,
      template_name: tpl?.name ?? null, job_status_id: start?.id ?? null, status: jobStatusBrief(start),
      issue_status: tpl?.issue_status ?? null,
      customer_name: body.customer_name || customer?.name || null, customer_phone: body.customer_phone || customer?.phone || null,
      customer_email: body.customer_email || customer?.email || null,
      field_values: body.field_values || [], estimate_min: body.estimate_min ?? tpl?.estimate_min ?? null, estimate_max: body.estimate_max ?? tpl?.estimate_max ?? null,
      advance_amount: advance, selling_price: price, cost_amount: null,
      balance_due: price != null ? jobR2(price - advance) : null,
      warranty_days: tpl?.warranty_days ?? null,
      received_at: now, promised_at: body.promised_at || null, completed_at: null, issued_at: null,
      is_issued: false, sale: null, received_by: null,
    };
    return {
      row,
      detail: {
        payments: advance > 0 ? [{ id: null, type: 'advance', amount: advance, payment_method: body.advance_method || 'cash', note: 'Advance at intake', paid_at: now, received_by: null }] : [],
        logs: [{ id: null, from_name: null, to_name: start?.name || null, note: 'Job received', user: null, at: now }],
      },
    };
  }

  // Jobs on a sale saved offline are handed over on this PC straight away.
  function markJobsIssued(s, body, entry) {
    const ids = (body.items || []).filter(i => i.item_type === 'job').map(i => String(i.job_order_id));
    if (!ids.length) return;
    const statuses = s.cache['/jobs/statuses']?.body?.data || [];
    const closed = statuses.find(x => x.is_active && x.is_closed && !x.is_cancelled) || null;
    const issue = r => {
      const to = r.issue_status || jobStatusBrief(closed) || r.status;
      r.is_issued = true;
      r.issued_at = entry.sold_at;
      r.sale = { id: entry.local_id, sale_number: entry.offline_ref };
      if (to) { r.status = to; r.job_status_id = to.id; }
    };
    const keys = eachCachedList(s, JOBS, rows => {
      let hit = false;
      rows.forEach(r => { if (ids.includes(String(r.id))) { issue(r); hit = true; } });
      return hit;
    });
    ids.forEach(id => {
      const d = s.cache[`${JOBS}/${id}`]?.body?.data;
      if (d) { issue(d); keys.push(`${JOBS}/${id}`); }
    });
    if (keys.length) saveCacheKeys(keys);
  }

  // ── Service requests offline ───────────────────────────────────────────
  // Same labels / colours as ServiceRequest::statusLabel() / statusColor().
  const SVC_REQ = '/service/requests';
  const SVC_STATUS = {
    pending:     ['Pending', '#f59e0b'],
    in_progress: ['In Progress', '#3b82f6'],
    completed:   ['Completed', '#10b981'],
    cancelled:   ['Cancelled', '#94a3b8'],
  };

  function svcStatusView(status) {
    const known = SVC_STATUS[status];
    return {
      status,
      status_label: known ? known[0] : String(status || '').charAt(0).toUpperCase() + String(status || '').slice(1),
      status_color: known ? known[1] : '#64748b',
    };
  }

  // A service from the downloaded Services → Catalog list (has the price
  // rules), or else the POS service grid.
  function svcCatalogItem(s, id) {
    if (id == null || id === '') return null;
    const mgmt = s.cache['/service/catalog?q=']?.body?.data;
    const hit = Array.isArray(mgmt) ? mgmt.find(x => String(x.id) === String(id)) : null;
    if (hit) return hit;
    const pos = s.cache['/service/pos/catalog?q=&category=']?.body?.data?.services;
    return Array.isArray(pos) ? pos.find(x => String(x.id) === String(id)) || null : null;
  }

  // A request added offline: what PosServiceApiController::formatRequest() would show.
  function serviceRequestExtras(body, s) {
    const item = svcCatalogItem(s, body.service_item_id);
    const given = body.total_price !== undefined && body.total_price !== null && body.total_price !== '';
    let price = given ? Number(body.total_price) : null;
    // The server keeps the catalog price unless the service allows a custom amount.
    if (item && item.allow_price_adjustment === false) price = Number(item.price);
    if (price !== null && !Number.isFinite(price)) price = null;
    const customer = body.customer_id != null && body.customer_id !== ''
      ? s.customers.items.find(c => String(c.id) === String(body.customer_id)) : null;
    return {
      row: {
        request_number: 'Waiting to upload', title: body.title || '', ...svcStatusView('pending'),
        total_price: price, scheduled_at: body.scheduled_at || null, notes: body.notes || null,
        customer: customer ? { id: customer.id, name: customer.name } : null,
        service_item: item ? { id: item.id, name: item.name } : null,
        project: null, project_id: body.project_id || null,
      },
      detail: {},
    };
  }

  // Service requests a POS sale saved on this PC will create once it uploads
  // (one per unit, like SaleService). Shown in Services → Requests until then.
  function offlineServiceRequestRows(s) {
    const rows = [];
    for (const e of s.outbox) {
      if (e.status === 'synced' || e.voided) continue;
      (e.body?.items || []).forEach((i, idx) => {
        if (i.item_type !== 'service') return;
        const line = e.receipt?.items?.[idx];
        const item = svcCatalogItem(s, i.service_item_id);
        const units = Math.max(1, Math.round(Number(i.quantity) || 1));
        const name = line?.product_name || item?.name || 'Service';
        for (let u = 0; u < units; u += 1) {
          rows.push({
            // Never sent to the server: these rows have no actions.
            id: e.local_id * 1000 - idx * 100 - u,
            request_number: e.offline_ref, title: name, ...svcStatusView('pending'),
            total_price: line ? Number(line.unit_sell_price) : (item ? Number(item.price) : null),
            scheduled_at: e.body?.scheduled_at || null, notes: e.body?.notes || null,
            customer: e.receipt?.pos_customer_id ? { id: e.receipt.pos_customer_id, name: e.receipt.customer_name || '' } : null,
            service_item: { id: i.service_item_id, name },
            project: null, project_id: null, created_at: e.sold_at,
            offline: true, from_offline_sale: true,
          });
        }
      });
    }
    return rows;
  }

  // Adds them on top of a requests list (never changes the stored copy).
  function withOfflineServiceRequests(s, p, res) {
    const [pathname, params] = splitPath(p);
    if (pathname !== SVC_REQ) return res;
    const q = String(params.get('q') || '').toLowerCase().trim();
    const status = params.get('status') || '';
    const extra = offlineServiceRequestRows(s).filter(r =>
      (!status || r.status === status) &&
      (!q || [r.request_number, r.title, r.customer?.name].some(v => String(v || '').toLowerCase().includes(q))));
    if (!extra.length) return res;
    if (!res) return { status: 200, offline: true, body: { data: extra } };
    if (res.status !== 200 || !Array.isArray(res.body?.data)) return res;
    return { ...res, body: { ...res.body, data: [...extra, ...res.body.data] } };
  }

  // ── Installment plans offline ──────────────────────────────────────────
  // The plans come down in full (GET /installments/offline: schedules and
  // payments), so POS → Installments and Sales → Installments are searched,
  // filtered and paged here the way PosInstallmentService::list() does, and a
  // payment is spread over the schedule like PosInstallmentService::allocate().
  // A plan sold offline is built from the amounts the sale window worked out
  // (body.offline_preview, never uploaded) and keeps its OFF-INS- number on
  // the server too (offline_ref), so its printed agreement still scans.
  const INST = '/installments';
  const INST_COPY = '/installments/offline';
  const INST_DETAIL = /^\/installments\/(-?\d+)$/;
  const INST_PAY = /^\/installments\/(-?\d+)\/payments$/;
  const INST_TOL = 0.005;
  const instR2 = v => Math.round((Number(v) || 0) * 100) / 100;

  function localYmd(d = new Date()) {
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
  }

  function signedInName(s) {
    const me = s.cache['/auth/me']?.body?.data || globalGet('/auth/me')?.body?.data || {};
    return me.name || me.user?.name || null;
  }

  // Every plan this PC knows: the downloaded copy, list pages and opened
  // plans, oldest first so the newest copy of each field wins.
  function knownPlans(s) {
    const copies = [];
    for (const [key, hit] of Object.entries(s.cache)) {
      const kPath = splitPath(key)[0];
      if ((kPath === INST || kPath === INST_COPY) && Array.isArray(hit.body?.data)) copies.push({ at: hit.at || 0, rows: hit.body.data });
      else if (INST_DETAIL.test(kPath) && hit.body?.data?.id != null) copies.push({ at: hit.at || 0, rows: [hit.body.data] });
    }
    if (!copies.length) return null;
    copies.sort((a, b) => a.at - b.at);
    // A plan sold on this PC is shown while its sale waits to upload (or failed); once discarded it goes.
    const waiting = new Set(s.writes.filter(w => w.collection === INST && w.temp_id != null && w.status !== 'synced').map(w => String(w.temp_id)));
    const byId = new Map();
    for (const c of copies) {
      for (const r of c.rows) {
        if (!r || r.id == null || (Number(r.id) < 0 && !waiting.has(String(r.id)))) continue;
        byId.set(String(r.id), { ...(byId.get(String(r.id)) || {}), ...r });
      }
    }
    return [...byId.values()];
  }

  // The figures that change with the date (PosInstallmentService::present()):
  // worked out again from the schedule, so a plan falls overdue offline too.
  function planView(plan, today = localYmd()) {
    const v = JSON.parse(JSON.stringify(plan));
    v.balance = instR2(Math.max(0, Number(v.total_payable) - Number(v.amount_paid)));
    const rows = Array.isArray(v.schedule) ? v.schedule : null;
    if (!rows) return v;
    const active = v.status === 'active';
    rows.forEach(r => {
      r.left = instR2(Math.max(0, Number(r.amount) - Number(r.paid_amount || 0)));
      if (r.left <= INST_TOL) r.status = 'paid';
      else if (!active) r.status = v.status;
      else if (String(r.due_date) < today) r.status = 'overdue';
      else r.status = Number(r.paid_amount) > INST_TOL ? 'partial' : 'due';
    });
    const open = rows.filter(r => r.left > INST_TOL);
    const overdue = active ? open.filter(r => String(r.due_date) < today) : [];
    const next = active ? open[0] : null;
    v.paid_count = rows.length - open.length;
    v.is_overdue = overdue.length > 0;
    v.overdue_count = overdue.length;
    v.overdue_amount = instR2(overdue.reduce((a, r) => a + r.left, 0));
    v.next_due = next ? { no: next.no, due_date: next.due_date, amount: Number(next.amount), left: next.left } : null;
    if (rows.length) v.last_due_date = rows[rows.length - 1].due_date;
    return v;
  }

  // A list row (present(full: false)): no schedule, payments or answers.
  function planListRow(v) {
    const { schedule, payments, settings, customer_details, notes, sold_by, ...row } = v;
    return row;
  }

  // Same rules as PosInstallmentService::applyStatus().
  function planHasStatus(v, status, today, soon) {
    if (status === 'active' || status === 'completed' || status === 'cancelled') return v.status === status;
    if (v.status !== 'active') return status !== 'due' && status !== 'overdue';
    if (status === 'overdue') return !!v.is_overdue;
    if (status === 'due') {
      if (Array.isArray(v.schedule)) return v.schedule.some(r => r.left > INST_TOL && String(r.due_date) <= soon);
      return !!v.is_overdue || (!!v.next_due && String(v.next_due.due_date) <= soon);
    }
    return true;
  }

  function localInstallmentsList(s, params) {
    const plans = knownPlans(s);
    if (!plans) return null;
    const today = localYmd();
    const soonDate = new Date();
    soonDate.setDate(soonDate.getDate() + 7);
    const soon = localYmd(soonDate);
    let rows = plans.map(p => planView(p, today));
    // Sales → Installments date bar: plans whose sale falls in the range. Like the
    // server, the counts and money below follow it.
    const dateFrom = params.get('date_from') || '';
    const dateTo = params.get('date_to') || '';
    if (dateFrom || dateTo) {
      rows = rows.filter(v => {
        if (!v.sale?.sold_at) return false;
        const day = localYmd(new Date(v.sale.sold_at));
        return (!dateFrom || day >= dateFrom) && (!dateTo || day <= dateTo);
      });
    }

    // Counts and money cover every plan, like the server (not just this search)
    const counts = { all: rows.length };
    ['due', 'overdue', 'active', 'completed', 'cancelled'].forEach(k => { counts[k] = rows.filter(v => planHasStatus(v, k, today, soon)).length; });
    const live = rows.filter(v => v.status === 'active');
    const summary = {
      outstanding: instR2(live.reduce((a, v) => a + v.balance, 0)),
      overdue: instR2(live.reduce((a, v) => a + Number(v.overdue_amount || 0), 0)),
      collected: instR2(rows.filter(v => v.status !== 'cancelled').reduce((a, v) => a + Number(v.amount_paid || 0), 0)),
      active: live.length,
    };

    const q = String(params.get('q') || '').toLowerCase().trim();
    if (q) {
      rows = rows.filter(v => [v.plan_number, v.offline_ref, v.product?.name, v.sale?.sale_number, v.customer?.name, v.customer?.phone]
        .some(x => String(x || '').toLowerCase().includes(q)));
    }
    const customerId = params.get('customer_id');
    if (customerId) rows = rows.filter(v => String(v.customer?.id) === String(customerId));
    const status = params.get('status') || 'all';
    if (status !== 'all') rows = rows.filter(v => planHasStatus(v, status, today, soon));

    // Active first (overdue ones on top), then finished, then cancelled; newest first.
    // Plans sold offline have the newest (negative) ids.
    const rank = v => (v.status === 'active' ? 0 : v.status === 'completed' ? 1 : 2);
    const newest = v => (Number(v.id) < 0 ? 1e15 - Number(v.id) : Number(v.id));
    rows.sort((a, b) => rank(a) - rank(b) || (rank(a) === 0 ? Number(b.is_overdue) - Number(a.is_overdue) : 0) || newest(b) - newest(a));

    const perPage = Math.max(1, Math.min(100, Number(params.get('per_page')) || 30));
    const lastPage = Math.max(1, Math.ceil(rows.length / perPage));
    const page = Math.max(1, Number(params.get('page')) || 1);
    const slice = rows.slice((page - 1) * perPage, page * perPage);
    return {
      status: 200, offline: true,
      body: {
        data: slice.map(planListRow),
        meta: {
          total: rows.length, page, last_page: lastPage, per_page: perPage,
          from: slice.length ? (page - 1) * perPage + 1 : null, to: slice.length ? (page - 1) * perPage + slice.length : null,
        },
        counts, summary,
      },
    };
  }

  function localInstallmentDetail(s, id) {
    const plan = (knownPlans(s) || []).find(p => String(p.id) === String(id));
    return plan ? { status: 200, offline: true, body: { data: planView(plan) } } : null;
  }

  // Keeps a plan on every downloaded copy: the offline download, list pages
  // and its own screen. `oldId`: the id it had on this PC before upload.
  function storePlan(s, plan, oldId = plan?.id) {
    if (!plan || plan.id == null) return;
    const same = r => r && (String(r.id) === String(oldId) || String(r.id) === String(plan.id));
    const keys = [INST_COPY];
    let copy = s.cache[INST_COPY];
    // at 0: never mistaken for a fresh download
    if (!Array.isArray(copy?.body?.data)) copy = s.cache[INST_COPY] = { at: 0, body: { data: [] } };
    const i = copy.body.data.findIndex(same);
    if (i >= 0) copy.body.data[i] = plan; else copy.body.data.unshift(plan);
    for (const [key, hit] of Object.entries(s.cache)) {
      if (splitPath(key)[0] !== INST || !Array.isArray(hit.body?.data)) continue;
      const j = hit.body.data.findIndex(same);
      if (j >= 0) { hit.body.data[j] = planListRow(planView(plan)); keys.push(key); }
    }
    const oldKey = `${INST}/${oldId}`;
    const newKey = `${INST}/${plan.id}`;
    if (oldKey !== newKey && s.cache[oldKey]) { delete s.cache[oldKey]; keys.push(oldKey); }
    if (s.cache[newKey] || oldKey !== newKey || Array.isArray(plan.schedule)) {
      s.cache[newKey] = { at: Date.now(), body: { data: plan } };
      keys.push(newKey);
    }
    saveCacheKeys(keys);
  }

  // A plan sold on this PC, shaped like PosInstallmentService::present().
  function offlinePlan(s, tempId, ref, body, pv, now) {
    const down = instR2(pv.down_payment);
    const total = instR2(pv.total_payable);
    const method = body.payment_method === 'card' ? 'card' : 'cash';
    const tendered = down > INST_TOL && method === 'cash' ? instR2(body.amount_tendered ?? down) : null;
    const customer = pv.customer || s.customers.items.find(c => String(c.id) === String(body.pos_customer_id)) || null;
    const rows = (pv.rows || []).map(r => ({
      no: r.no, due_date: r.due_date, principal: Number(r.principal), interest: Number(r.interest || 0),
      amount: Number(r.amount), paid_amount: 0, left: Number(r.amount), paid_at: null, status: 'due',
    }));
    const soldBy = signedInName(s);
    return {
      id: tempId, plan_number: ref, offline_ref: ref, status: 'active', offline: true, is_overdue: false,
      sale: { id: null, sale_number: ref, sold_at: now, status: 'completed' },
      customer: customer ? { id: customer.id, name: customer.name, phone: customer.phone ?? null, email: customer.email ?? null, address: customer.address ?? null } : null,
      product: { id: body.product_id, name: pv.product?.name || '', sku: pv.product?.sku ?? null, image_url: pv.product?.image_url ?? null },
      frequency: pv.frequency || 'monthly', installments: Number(body.installments),
      price: instR2(pv.price), down_payment: down, financed: instR2(pv.financed), interest_total: instR2(pv.total_interest),
      total_payable: total, per_installment: instR2(pv.per_installment), amount_paid: down,
      first_due_date: rows[0]?.due_date || null, last_due_date: rows[rows.length - 1]?.due_date || null,
      created_at: now, completed_at: null, cancelled_at: null,
      settings: pv.settings || null, customer_details: pv.customer_details || null, notes: body.notes || null, sold_by: soldBy,
      schedule: rows,
      payments: down > INST_TOL ? [{
        id: null, receipt_number: ref, kind: 'down_payment', amount: down, payment_method: method,
        amount_tendered: tendered, change_amount: tendered !== null ? instR2(tendered - down) : null,
        balance_after: instR2(total - down), allocations: [], notes: null, paid_at: now, received_by: soldBy,
      }] : [],
    };
  }

  // Sell on installments / take a payment: the server when it is there,
  // otherwise kept on this PC and uploaded in order.
  async function installmentWrite(m, p, body, s) {
    const key = crypto.randomUUID();
    const { offline_preview: preview, ...clean } = body;
    const r = resolveGeneric(p, clean, tempIdMap(s.outbox, s.customers.id_map, s.meta), s.outbox, s.writes);
    if (r.error) return { status: 422, offline: true, body: { message: r.error } };
    if (!r.waitFor && st.online) {
      const res = await net(m, r.path, r.body, { timeout: 30000, idempotencyKey: key });
      if (!isUnreachable(res.status)) {
        setOnline(true);
        // Kept here too, so it is there if the internet drops a moment later
        if (res.status < 300 && res.body?.data?.id) storePlan(s, res.body.data);
        if (res.status < 300 && splitPath(p)[0] === INST) catalogChanged();
        return res;
      }
      setOnline(false);
    }
    return queueInstallment(p, clean, preview, s, key);
  }

  function queueInstallment(p, body, preview, s, key) {
    const pathname = splitPath(p)[0];
    const now = new Date().toISOString();
    const fail = (message, status = 422) => ({ status, offline: true, body: { message, errors: { amount: [message] } } });

    if (pathname === INST) {
      if (!preview || !Array.isArray(preview.rows) || !preview.rows.length) {
        return fail('No internet connection. Open the sale again and retry.', 503);
      }
      const tempId = newTempId();
      const ref = body.offline_ref || `OFF-INS-${randomCode(6)}`;
      const replay = { ...body, offline_ref: ref, occurred_at: now };
      const plan = offlinePlan(s, tempId, ref, replay, preview, now);
      addWrite(s, {
        id: key, kind: 'generic', method: 'POST', path: p, body: replay, temp_id: tempId, collection: INST,
        label: `Installment sale: ${ref} · ${plan.customer?.name || ''} · ${plan.product.name}`,
      });
      storePlan(s, plan);
      consumeLocalStock(s, { items: [{ product_id: body.product_id, quantity: 1 }] });
      return { status: 201, offline: true, body: { message: SAVED_OFFLINE_MSG, data: planView(plan) } };
    }

    const id = pathname.match(INST_PAY)?.[1];
    const plan = (knownPlans(s) || []).find(x => String(x.id) === String(id));
    if (!plan) return fail('This plan is not on this PC. Connect to the internet to take this payment.', 404);
    if (!Array.isArray(plan.schedule)) return fail('The payment table of this plan is not on this PC yet. Connect to the internet to take this payment.');
    if (plan.status === 'cancelled') return fail('This plan was cancelled (its bill was reverted).');
    const view = planView(plan);
    const amount = instR2(body.amount);
    if (amount <= INST_TOL) return fail('Enter an amount greater than zero.');
    if (view.balance <= INST_TOL) return fail('This plan is fully paid.');
    if (amount > view.balance + INST_TOL) return fail(`The customer owes only ${view.balance.toFixed(2)} on this plan.`);
    const method = body.payment_method === 'card' ? 'card' : 'cash';
    let tendered = null;
    if (method === 'cash') {
      tendered = body.amount_tendered != null && body.amount_tendered !== '' ? instR2(body.amount_tendered) : amount;
      if (tendered + INST_TOL < amount) return fail('Amount received must be at least the payment.');
    }

    // Oldest open installment first (PosInstallmentService::allocate)
    let left = amount;
    const allocations = [];
    for (const row of plan.schedule) {
      if (left <= INST_TOL) break;
      const open = instR2(Number(row.amount) - Number(row.paid_amount || 0));
      if (open <= INST_TOL) continue;
      const share = instR2(Math.min(open, left));
      left = instR2(left - share);
      const cleared = share + INST_TOL >= open;
      row.paid_amount = instR2(Number(row.paid_amount || 0) + share);
      if (cleared) row.paid_at = now;
      allocations.push({ no: row.no, due_date: row.due_date, amount: share, cleared });
    }
    plan.amount_paid = instR2(Number(plan.amount_paid) + amount);
    if (plan.amount_paid + INST_TOL >= Number(plan.total_payable)) { plan.status = 'completed'; plan.completed_at = now; }
    const payment = {
      id: null, receipt_number: `OFF-IP-${randomCode(6)}`, kind: 'installment', amount, payment_method: method,
      amount_tendered: tendered, change_amount: tendered !== null ? instR2(tendered - amount) : null,
      balance_after: instR2(Math.max(0, Number(plan.total_payable) - plan.amount_paid)), allocations,
      notes: body.notes ? String(body.notes).slice(0, 500) : null, paid_at: now, received_by: signedInName(s),
    };
    plan.payments = [...(Array.isArray(plan.payments) ? plan.payments : []), payment];
    addWrite(s, {
      id: key, kind: 'generic', method: 'POST', path: p, body: { ...body, occurred_at: now }, temp_id: null, collection: INST,
      label: `Installment payment: ${plan.plan_number} · ${amount.toFixed(2)}`,
    });
    storePlan(s, plan);
    return { status: 201, offline: true, body: { message: SAVED_OFFLINE_MSG, data: planView(plan), payment } };
  }

  // ── Custom forms offline ───────────────────────────────────────────────
  // GET /custom-forms holds every form with its sections, so a form opens
  // offline (the installment sale's customer details) and the Custom Form
  // Manager keeps working: changes follow PosCustomFormService (one default
  // per purpose, templates, copies) and upload in order.
  const FORMS = '/custom-forms';
  const FORM_DETAIL = /^\/custom-forms\/(-?\d+)$/;

  function formsData(s) {
    const d = s.cache[FORMS]?.body?.data;
    return d && Array.isArray(d.forms) ? d : null;
  }

  const formInputs = sections => (Array.isArray(sections) ? sections : [])
    .reduce((a, sec) => a + (Array.isArray(sec?.fields) ? sec.fields.filter(f => f?.type !== 'heading').length : 0), 0);

  function localFormDetail(s, id) {
    const form = formsData(s)?.forms.find(f => String(f.id) === String(id));
    return form ? { status: 200, offline: true, body: { data: JSON.parse(JSON.stringify(form)) } } : null;
  }

  // keepOneDefault() / ensureDefault() of PosCustomFormService.
  function formDefaults(forms, changed, oldPurpose) {
    if (changed?.is_default) forms.forEach(f => { if (f !== changed && f.purpose === changed.purpose) f.is_default = false; });
    const purposes = new Set([changed?.purpose, oldPurpose].filter(Boolean));
    purposes.forEach(purpose => {
      const same = forms.filter(f => f.purpose === purpose);
      if (!same.length || same.some(f => f.is_default)) return;
      // The oldest active form: real ids count up; ids made on this PC count down
      const age = f => (Number(f.id) > 0 ? Number(f.id) : 1e15 - Number(f.id));
      const next = same.filter(f => f.is_active !== false).sort((a, b) => age(a) - age(b))[0];
      if (next) next.is_default = true;
    });
  }

  function saveForms(s, extraKeys = []) {
    const d = formsData(s);
    // Default first, then purpose and name (PosCustomFormService::forms())
    d.forms.sort((a, b) => Number(b.is_default) - Number(a.is_default) || String(a.purpose).localeCompare(String(b.purpose)) || String(a.name).localeCompare(String(b.name)));
    const keys = [FORMS, ...extraKeys];
    d.forms.forEach(f => { if (s.cache[`${FORMS}/${f.id}`]) { s.cache[`${FORMS}/${f.id}`].body = { data: JSON.parse(JSON.stringify(f)) }; keys.push(`${FORMS}/${f.id}`); } });
    saveCacheKeys(keys);
  }

  async function formWrite(m, p, body, s) {
    const key = crypto.randomUUID();
    const r = resolveGeneric(p, body, tempIdMap(s.outbox, s.customers.id_map, s.meta), s.outbox, s.writes);
    if (r.error) return { status: 422, offline: true, body: { message: r.error } };
    if (!r.waitFor && st.online) {
      const res = await net(m, r.path, r.body, { timeout: 30000, idempotencyKey: key });
      if (!isUnreachable(res.status)) { setOnline(true); return res; }
      setOnline(false);
    }
    return formsData(s) ? queueForm(m, p, body, s, key) : queueGeneric(m, p, body, s, key);
  }

  function queueForm(m, p, body, s, key) {
    const d = formsData(s);
    const pathname = splitPath(p)[0];
    const now = new Date().toISOString();
    const find = id => d.forms.find(f => String(f.id) === String(id));
    const invalid = (message, field = 'name') => ({ status: 422, offline: true, body: { message, errors: { [field]: [message] } } });

    const create = (data, presetKey, path, replay) => {
      if (d.limits?.max_forms && d.forms.length >= d.limits.max_forms) {
        return invalid(`You can keep up to ${d.limits.max_forms} forms. Delete one you no longer use first.`);
      }
      const name = String(data.name || '').trim();
      if (!name) return invalid('Give the form a name.');
      const purpose = data.purpose || 'general';
      const tempId = newTempId();
      const sections = Array.isArray(data.sections) ? data.sections : [{ title: 'Details', fields: [] }];
      const form = {
        id: tempId, name: name.slice(0, 120), description: data.description ?? null, purpose, preset_key: presetKey,
        is_default: !!data.is_default || !d.forms.some(f => f.purpose === purpose), is_active: data.is_active !== false,
        settings: data.settings || {}, sections, field_count: formInputs(sections), created_at: now, updated_at: now, offline: true,
      };
      addWrite(s, { id: key, kind: 'generic', method: 'POST', path, body: replay, temp_id: tempId, collection: FORMS, label: `New form: ${form.name}` });
      d.forms.push(form);
      formDefaults(d.forms, form);
      s.cache[`${FORMS}/${tempId}`] = { at: Date.now(), body: { data: form } };
      saveForms(s);
      return { status: 201, offline: true, body: { message: SAVED_OFFLINE_MSG, data: JSON.parse(JSON.stringify(form)) } };
    };

    if (pathname === FORMS && m === 'POST') {
      if (!body.preset) return create(body, null, p, body);
      const preset = (d.presets || []).find(x => x.key === body.preset);
      if (!preset) return invalid('That template does not exist.', 'preset');
      const given = Object.fromEntries(Object.entries(body).filter(([, v]) => v !== null && v !== ''));
      const data = {
        description: preset.description, purpose: preset.purpose, settings: preset.settings, sections: preset.sections,
        ...given, name: String(body.name || '').trim() ? body.name : preset.name,
      };
      return create(data, body.preset, p, body);
    }

    const t = parseTarget(m, pathname);
    const form = t.id !== null ? find(t.id) : null;
    if (!form) return queueGeneric(m, p, body, s, key);

    // A copy is uploaded as a new form with the same layout (PosCustomFormService::duplicate)
    if (m === 'POST' && t.rest[0] === 'duplicate') {
      const copy = {
        name: `${form.name} (copy)`.slice(0, 120), description: form.description, purpose: form.purpose,
        settings: form.settings || {}, sections: JSON.parse(JSON.stringify(form.sections || [])), is_default: false,
      };
      return create(copy, null, FORMS, copy);
    }

    if (m === 'PUT' && !t.rest.length) {
      if (body.name !== undefined && !String(body.name || '').trim()) return invalid('Give the form a name.');
      const oldPurpose = form.purpose;
      ['name', 'description', 'purpose', 'is_active', 'settings', 'sections'].forEach(k => { if (body[k] !== undefined) form[k] = body[k]; });
      if (body.is_default !== undefined) form.is_default = !!body.is_default;
      else if (oldPurpose !== form.purpose) form.is_default = false;
      if (form.is_active === false) form.is_default = false;
      form.field_count = formInputs(form.sections);
      form.updated_at = now;
      addWrite(s, { id: key, kind: 'generic', method: m, path: p, body, collection: FORMS, label: `Edit form: ${form.name}` });
      formDefaults(d.forms, form, oldPurpose);
      saveForms(s);
      return { status: 200, offline: true, body: { message: SAVED_OFFLINE_MSG, data: JSON.parse(JSON.stringify(form)) } };
    }

    if (m === 'DELETE' && !t.rest.length) {
      d.forms = d.forms.filter(f => f !== form);
      addWrite(s, { id: key, kind: 'generic', method: m, path: p, body, collection: FORMS, label: `Delete form: ${form.name}` });
      formDefaults(d.forms, null, form.purpose);
      const detailKey = `${FORMS}/${form.id}`;
      if (s.cache[detailKey]) delete s.cache[detailKey];
      saveForms(s, [detailKey]);
      return { status: 200, offline: true, body: { message: SAVED_OFFLINE_MSG } };
    }

    return queueGeneric(m, p, body, s, key);
  }

  // Gift card / coupon "Generate" offline: same format as the server, not
  // already in the downloaded list (the server re-checks on upload).
  function localCode(s, pathname) {
    const isGift = pathname.startsWith('/gift-cards');
    const taken = new Set((s.cache[isGift ? GIFT_LIST : COUPON_LIST]?.body?.data || []).map(x => normCode(x.code)));
    let code;
    do {
      code = isGift ? `GC-${randomCode(4)}-${randomCode(4)}-${randomCode(4)}` : `CP-${randomCode(6)}`;
    } while (taken.has(code));
    return { status: 200, offline: true, body: { data: { code } } };
  }

  function localGet(p) {
    const s = store();
    if (!s) return globalGet(p);
    const [pathname, params] = splitPath(p);

    if (pathname === '/gift-cards/generate-code' || pathname === '/coupons/generate-code') return localCode(s, pathname);

    const offlineSale = pathname.match(/^\/sales\/(-\d+)$/);
    if (offlineSale) {
      const sale = knownSale(s, Number(offlineSale[1]));
      return sale ? { status: 200, offline: true, body: { data: sale } } : { status: 404, offline: true, body: { message: 'Sale not found.' } };
    }
    if (pathname === '/sales' || pathname === '/sales/history') {
      const local = localSalesList(s, p, params);
      if (local) return withOfflineSales(s, p, local);
      return { status: 200, offline: true, body: { data: offlineSaleRows(s, params.get('q')), meta: { current_page: 1, last_page: 1, total: 0 } } };
    }
    if (pathname === '/gift-cards/lookup' || pathname === '/coupons/lookup') {
      const isGift = pathname === '/gift-cards/lookup';
      const { list, hit } = findCode(s, isGift ? GIFT_LIST : COUPON_LIST, params.get('code'));
      if (!list) return null;
      if (!hit) return { status: 404, offline: true, body: { message: isGift ? 'Gift card not found.' : 'Coupon not found.' } };
      return { status: 200, offline: true, body: { data: isGift ? giftCardView(hit) : couponView(hit) } };
    }
    if (pathname === '/gift-cards') { const l = localCodeList(s, GIFT_LIST, params, giftCardView); if (l) return l; }
    if (pathname === '/coupons')    { const l = localCodeList(s, COUPON_LIST, params, couponView); if (l) return l; }
    if (pathname === '/cash-drawer') return { status: 200, offline: true, body: { data: localCashDrawer(s) } };
    if (pathname === '/eod' && s.cache['/eod']) return localEod(s, s.cache['/eod']);

    if (pathname.startsWith('/hotel/')) return localHotel(s, pathname, params);
    if (pathname === RST_ORDERS) return localRstOrders(s, params);
    if (pathname === RST_ITEMS) return localRstMenuItems(s, params);
    const rstMatch = pathname.match(/^\/restaurant\/orders\/(-?\d+)$/);
    if (rstMatch) return localRstOrder(s, rstMatch[1]);

    if (pathname === JOBS) return localJobsList(s, params);
    const jobMatch = pathname.match(/^\/jobs\/orders\/(-?\d+)$/);
    if (jobMatch && !s.cache[p]) { const local = localJobDetail(s, jobMatch[1]); if (local) return local; }

    if (pathname === INST) { const l = localInstallmentsList(s, params); if (l) return l; }
    const instMatch = pathname.match(INST_DETAIL);
    if (instMatch) { const d = localInstallmentDetail(s, instMatch[1]); if (d) return d; }
    const formMatch = pathname.match(FORM_DETAIL);
    if (formMatch) { const d = localFormDetail(s, formMatch[1]); if (d) return d; }

    if (pathname === SVC_REQ) {
      const svcHit = s.cache[p];
      const base = svcHit ? { status: 200, offline: true, cachedAt: svcHit.at, body: svcHit.body } : localListFallback(s, pathname, params);
      return withOfflineServiceRequests(s, p, base);
    }

    if (pathname === '/today-summary' && s.cache[p]) return localTodaySummary(s, s.cache[p]);
    // Paged requests always come from the full cached list, so pages stay consistent
    if (pathname === '/service/pos/catalog' && (!s.cache[p] || params.has('per_page'))) {
      const local = localServiceCatalog(s, params);
      if (local) return local;
    }

    if (pathname === '/online/bootstrap') return localBootstrap(s, params);
    const serialsMatch = pathname.match(/^\/online\/products\/(-?\d+)\/serials$/);
    if (serialsMatch) { const l = localProductSerials(s, Number(serialsMatch[1]), params); if (l) return l; }
    if (pathname.startsWith('/online/products/sku/')) {
      if (!Object.keys(s.catalog.products).length) return null;
      return localProductBySku(s, decodeURIComponent(pathname.slice('/online/products/sku/'.length)));
    }
    if (pathname === '/online/products' && Object.keys(s.catalog.products).length) {
      return localProductSearch(s, params);
    }
    const productMatch = pathname.match(/^\/online\/products\/(\d+)$/);
    if (productMatch && !s.cache[p]) {
      const card = s.catalog.products[productMatch[1]];
      if (card) return { status: 200, offline: true, body: { data: card } };
    }
    if (pathname === '/customers') {
      const local = localCustomers(s, params);
      if (local) return local;
    }
    const customerMatch = pathname.match(/^\/customers\/(-?\d+)$/);
    if (customerMatch && !s.cache[p]) {
      const c = s.customers.items.find(x => String(x.id) === customerMatch[1]);
      if (c) return { status: 200, offline: true, body: { data: c } };
    }

    // Sales tabs with a date bar / extra filter never downloaded: filter the saved list
    if (!s.cache[p]) { const l = localSalesDateList(s, pathname, params); if (l) return l; }

    const hit = s.cache[p];
    if (hit) return { status: 200, offline: true, cachedAt: hit.at, body: hit.body };
    if (USER_PATHS.includes(p)) return globalGet(p);
    return localListFallback(s, pathname, params);
  }

  // ── Checkout (online, or queued) ───────────────────────────────────────
  function stripOfflineKeys(body) {
    const out = { ...body };
    OFFLINE_ONLY_BODY_KEYS.forEach(k => delete out[k]);
    out.items = (body.items || []).map(i => {
      const copy = { ...i };
      OFFLINE_ONLY_ITEM_KEYS.forEach(k => delete copy[k]);
      return copy;
    });
    return out;
  }

  // ── Gift cards and coupons from the downloaded lists ───────────────────
  const GIFT_LIST   = '/gift-cards?q=&status=';
  const COUPON_LIST = '/coupons?q=&status=';
  const normCode = c => String(c || '').replace(/\s+/g, '').toUpperCase();
  const todayYmd = () => {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
  };

  // Same rules as GiftCard::status() / Coupon::status(), judged today on this PC.
  function codeStatus(x, used) {
    const today = todayYmd();
    if (!x.is_active) return 'disabled';
    if (x.expires_at && x.expires_at < today) return 'expired';
    if (x.valid_from && x.valid_from > today) return 'scheduled';
    if (used) return 'used';
    return 'active';
  }

  function giftCardView(card) {
    const status = codeStatus(card, Number(card.balance) <= 0.005);
    return { ...card, status, is_redeemable: status === 'active', transactions: card.transactions || [] };
  }

  function couponView(c) {
    const remaining = Math.max(0, Number(c.quantity || 0) - Number(c.used_count || 0));
    const status = codeStatus(c, remaining <= 0);
    return { ...c, remaining, status, is_redeemable: status === 'active', redemptions: c.redemptions || [] };
  }

  function findCode(s, listPath, code) {
    const list = s.cache[listPath]?.body?.data;
    if (!Array.isArray(list)) return { list: null, hit: null };
    return { list, hit: list.find(x => normCode(x.code) === normCode(code)) || null };
  }

  function offlineBlockReason(body, s) {
    if (body.gift_card_code) {
      const { list, hit } = findCode(s, GIFT_LIST, body.gift_card_code);
      if (!list) return 'The gift card list has not been downloaded to this PC yet. Connect to the internet once, then gift cards work offline.';
      if (!hit) return 'Gift card not found.';
      const view = giftCardView(hit);
      if (!view.is_redeemable) return `Gift card ${hit.code} cannot be used (${view.status}).`;
      if (Number(body.gift_card_amount || 0) > Number(hit.balance) + 0.005) return `Gift card balance is only ${Number(hit.balance).toFixed(2)}.`;
    }
    if (body.coupon_code) {
      const { list, hit } = findCode(s, COUPON_LIST, body.coupon_code);
      if (!list) return 'The coupon list has not been downloaded to this PC yet. Connect to the internet once, then coupons work offline.';
      if (!hit) return 'Coupon not found.';
      const view = couponView(hit);
      if (!view.is_redeemable) return `Coupon ${hit.code} cannot be used (${view.status}).`;
    }
    if (body.pos_customer_id && !s.customers.items.some(c => c.id === body.pos_customer_id)) {
      // A customer created during this offline session would not exist on the server yet.
      return 'This customer is not in the offline customer list. Pick an existing customer, or sell without one.';
    }
    return null;
  }

  function nextOfflineRef(s) {
    const d = new Date();
    const ymd = `${String(d.getFullYear()).slice(2)}${String(d.getMonth() + 1).padStart(2, '0')}${String(d.getDate()).padStart(2, '0')}`;
    const device = crypto.createHash('md5').update(String(getConfig().device_name || 'pos')).digest('hex').slice(0, 4).toUpperCase();
    s.meta.offline_seq = (s.meta.offline_seq || 0) + 1;
    save('meta');
    return `OFF-${device}-${ymd}-${String(s.meta.offline_seq).padStart(4, '0')}`;
  }

  // The receipt shown right away for a queued sale, shaped like
  // PosOnlineApiService::formatSale() so the receipt screen just works.
  function localSale(body, entry, s) {
    const summary = body.offline_summary || {};
    const customer = body.pos_customer_id ? s.customers.items.find(c => c.id === body.pos_customer_id) : null;
    const items = (body.items || []).map((i, idx) => {
      const card = i.product_id ? s.catalog.products[i.product_id] : null;
      const unit = Number(i.custom_unit_price ?? i.offline_unit_price ?? 0);
      const pct  = Number(i.item_discount_percent || 0);
      const sell = Math.round(unit * (1 - pct / 100) * 100) / 100;
      return {
        id: -(idx + 1),
        product_id: i.product_id || null,
        job_order_id: i.item_type === 'job' ? i.job_order_id : null,
        product_stock_layer_id: i.product_stock_layer_id || null,
        product_name: i.offline_name || card?.name || 'Item',
        sku: card?.sku || null,
        quantity: Number(i.quantity),
        unit_cost: null,
        discount_amount: Math.round((unit - sell) * 100) / 100,
        unit_sell_price: sell,
        line_total: Math.round(sell * Number(i.quantity) * 100) / 100,
        returned_quantity: 0,
        serial_number: i.serial_number || null,
        warranty_type: i.warranty_type || null,
        warranty_days: null,
        warranty_expires_at: i.warranty_date || null,
        custom_requirement_values: i.custom_requirement_values || [],
      };
    });
    const subtotal = summary.subtotal ?? items.reduce((a, l) => a + l.line_total, 0);
    const total    = summary.total ?? subtotal;
    const paid     = Number(body.amount_paid ?? total);
    const tendered = body.amount_tendered != null ? Number(body.amount_tendered) : null;
    const giftAmt  = body.gift_card_code ? Number(summary.gift_card_amount ?? body.gift_card_amount ?? 0) : 0;
    const gift     = body.gift_card_code ? findCode(s, GIFT_LIST, body.gift_card_code).hit : null;
    const coupon   = body.coupon_code ? findCode(s, COUPON_LIST, body.coupon_code).hit : null;
    return {
      // Negative = only on this PC; void / return / revert of it wait for the upload.
      id: entry.local_id,
      offline: true,
      client_uuid: entry.client_uuid,
      offline_ref: entry.offline_ref,
      sale_number: entry.offline_ref,
      status: 'completed',
      payment_method: body.payment_method,
      payment_method_label: { cash: 'Cash', card: 'Card', credit: 'Credit', cheque: 'Cheque' }[body.payment_method] || body.payment_method,
      channel: 'online',
      channel_label: 'POS',
      branch: null,
      subtotal: Math.round(subtotal * 100) / 100,
      discount_percent: body.discount_percent ?? null,
      discount_amount: Math.round((summary.discount_amount ?? 0) * 100) / 100,
      total: Math.round(total * 100) / 100,
      amount_paid: Math.round(paid * 100) / 100,
      gift_card_amount: Math.round(giftAmt * 100) / 100,
      // Repair job advances paid when the jobs came in
      job_advance_amount: Math.round(Number(summary.job_advance_amount || 0) * 100) / 100,
      gift_card: gift ? { id: gift.id, code: gift.code, name: gift.name, balance: Math.max(0, Math.round((Number(gift.balance) - giftAmt) * 100) / 100) } : null,
      coupon_discount: Math.round(Number(summary.coupon_discount || 0) * 100) / 100,
      coupon: coupon ? { id: coupon.id, code: coupon.code, name: coupon.name, discount_type: coupon.discount_type, discount_value: Number(coupon.discount_value) } : null,
      amount_tendered: tendered,
      // Change is worked out on what was still due after a job advance
      change_amount: tendered != null ? Math.max(0, Math.round((tendered - (total - Number(summary.job_advance_amount || 0))) * 100) / 100) : null,
      notes: body.notes || null,
      customer_name: customer?.name || null,
      pos_customer_id: body.pos_customer_id || null,
      due_amount: body.payment_method === 'credit' ? Math.max(0, Math.round((total - paid) * 100) / 100) : 0,
      credit_due_date: body.credit_due_date || null,
      is_overdue: false,
      credit_payments: [],
      sold_at: entry.sold_at,
      revert: null,
      cheque: null,
      credit_account: null,
      cashier: summary.cashier_name ? { id: null, name: summary.cashier_name } : null,
      items,
    };
  }

  // Take the sold quantity off the local cards so the grid shows the right
  // stock (and stops overselling) until the next catalog refresh.
  function consumeLocalStock(s, body) {
    s.meta.last_sold = s.meta.last_sold || {};
    for (const i of body.items || []) {
      const card = i.product_id ? s.catalog.products[i.product_id] : null;
      if (!card) continue;
      let qty = Number(i.quantity) || 0;
      s.meta.last_sold[card.id] = Date.now();
      card.stock_quantity = Math.round((Number(card.stock_quantity || 0) - qty) * 1000) / 1000;
      if (card.available_stock != null) card.available_stock = Math.max(0, Math.round((Number(card.available_stock) - qty) * 1000) / 1000);
      const layers = card.layers || [];
      const ordered = i.product_stock_layer_id
        ? [...layers.filter(l => l.id === i.product_stock_layer_id), ...layers.filter(l => l.id !== i.product_stock_layer_id)]
        : layers;
      for (const l of ordered) {
        if (qty <= 0) break;
        const take = Math.min(qty, Number(l.quantity_remaining || 0));
        l.quantity_remaining = Math.round((Number(l.quantity_remaining) - take) * 1000) / 1000;
        qty -= take;
      }
      card.layers = layers.filter(l => Number(l.quantity_remaining) > 0);
      card.layer_count = card.layers.length;
      card.has_layers = card.layers.length > 0;
      // A serial-numbered unit leaves this PC's in-stock list too
      if (i.serial_number) takeSerial(s, card.id, i.serial_number);
    }
    save('catalog');
    save('meta');
  }

  function queueSale(body, s) {
    const blocked = offlineBlockReason(body, s);
    if (blocked) return { status: 422, offline: true, body: { message: blocked } };

    const entry = {
      client_uuid: body.client_uuid,
      local_id: -Date.now(),
      offline_ref: nextOfflineRef(s),
      sold_at: new Date().toISOString(),
      created_at: new Date().toISOString(),
      business_id: s.scope.businessId,
      branch_id: s.scope.branchId,
      status: 'pending',
      attempts: 0,
      error: null,
      sale_number: null,
      body: null,
      receipt: null,
    };

    // The replayed request: same body, plus when it happened and the unit
    // price the customer actually paid (the server keeps it even if the
    // catalog price changes before the upload).
    const replay = stripOfflineKeys(body);
    replay.sold_at = entry.sold_at;
    replay.offline_ref = entry.offline_ref;
    replay.items = replay.items.map((i, idx) => {
      const src = body.items[idx];
      // Services and repair jobs are priced on the server (a job from its own selling price)
      if (i.item_type === 'service' || i.item_type === 'job' || i.custom_unit_price != null || src.offline_unit_price == null) return i;
      return { ...i, custom_unit_price: Number(src.offline_unit_price) };
    });
    entry.body = replay;
    entry.receipt = localSale(body, entry, s);

    s.outbox.push(entry);
    save('outbox');
    markJobsIssued(s, body, entry);
    logEvent('saved', `Sale saved on this PC: ${entry.offline_ref} · ${Number(entry.receipt.total || 0).toFixed(2)}`, { ref: entry.client_uuid });
    consumeLocalStock(s, body);
    // Spend the gift card / coupon on this PC's copy too, so it can't be
    // used past its balance while still offline.
    const gift = body.gift_card_code && findCode(s, GIFT_LIST, body.gift_card_code).hit;
    if (gift) gift.balance = Math.max(0, Math.round((Number(gift.balance) - Number(entry.receipt.gift_card_amount)) * 100) / 100);
    const coupon = body.coupon_code && findCode(s, COUPON_LIST, body.coupon_code).hit;
    if (coupon) coupon.used_count = Number(coupon.used_count || 0) + 1;
    if (gift || coupon) save('cache');
    emit();

    return {
      status: 201,
      offline: true,
      body: {
        message: `Saved offline as ${entry.offline_ref}. It will sync automatically when the internet is back.`,
        offline: true,
        data: entry.receipt,
      },
    };
  }

  async function checkout(body) {
    const s = store();
    body = { ...body, client_uuid: body.client_uuid || crypto.randomUUID() };
    if (!s) return net('POST', '/online/checkout', stripOfflineKeys(body));

    // A customer added offline: use its real id once uploaded; until then the
    // sale waits in the outbox and uploads right after the customer.
    if (body.pos_customer_id < 0) {
      const realId = s.customers.id_map?.[body.pos_customer_id];
      if (realId) body.pos_customer_id = realId;
      else return queueSale(body, s);
    }
    // Same for a product added offline.
    const productMap = s.meta.product_id_map || {};
    body.items = (body.items || []).map(i => {
      if (!(i.product_id < 0) || !productMap[i.product_id]) return i;
      const { product_stock_layer_id, ...rest } = i;
      return { ...rest, product_id: productMap[i.product_id] };
    });
    if (body.items.some(i => i.product_id < 0)) return queueSale(body, s);
    // And a repair job taken in offline.
    const jobMap = s.meta.generic_id_map || {};
    body.items = body.items.map(i => (i.item_type === 'job' && i.job_order_id < 0 && jobMap[i.job_order_id]
      ? { ...i, job_order_id: jobMap[i.job_order_id] } : i));
    if (body.items.some(i => i.item_type === 'job' && i.job_order_id < 0)) return queueSale(body, s);

    if (st.online) {
      const res = await net('POST', '/online/checkout', stripOfflineKeys(body), { timeout: 30000 });
      if (!isUnreachable(res.status)) {
        setOnline(true);
        if (res.status === 200 || res.status === 201) consumeLocalStock(s, body);
        return res;
      }
      setOnline(false);
    }
    // Unreachable (or a timeout — the server may even have saved it; the
    // client_uuid makes the later upload return that same sale).
    return queueSale(body, s);
  }

  // ── Changes made offline (settings, customers) ─────────────────────────
  const SAVED_OFFLINE_MSG = 'No internet - saved on this PC. It will upload automatically when the internet is back.';

  function addWrite(s, write) {
    s.writes.push({
      id: write.id || crypto.randomUUID(),
      status: 'pending',
      attempts: 0,
      error: null,
      created_at: new Date().toISOString(),
      ...write,
    });
    save('writes');
    logEvent('saved', `Saved on this PC: ${write.label || write.kind}`, { ref: s.writes[s.writes.length - 1].id });
    emit();
  }

  function queueSettings(method, body, s) {
    const current = s.cache['/online/settings']?.body?.data || s.meta.bootstrap?.settings || {};
    const merged = { ...current, ...body };
    s.cache['/online/settings'] = { at: Date.now(), body: { data: merged } };
    save('cache');
    if (s.meta.bootstrap) {
      s.meta.bootstrap.settings = { ...(s.meta.bootstrap.settings || {}), ...body };
      save('meta');
    }
    addWrite(s, { kind: 'settings', method, path: '/online/settings', body, label: 'POS / receipt settings change' });
    return { status: 200, offline: true, body: { message: SAVED_OFFLINE_MSG, data: merged } };
  }

  function queueCustomerCreate(body, s) {
    const fields = pick(body || {}, CUSTOMER_FIELDS);
    if (!String(fields.name || '').trim()) {
      return { status: 422, offline: true, body: { message: 'Customer name is required.', errors: { name: ['Customer name is required.'] } } };
    }
    const uuid = crypto.randomUUID();
    // Negative ids never clash with server ids; replaced when the customer uploads.
    const tempId = -Date.now();
    const row = {
      id: tempId, name: fields.name, phone: fields.phone ?? null, email: fields.email ?? null,
      address: fields.address ?? null, notes: fields.notes ?? null,
      customer_type: fields.customer_type || 'retail', customer_category_id: fields.customer_category_id ?? null,
      category_name: null, sales_count: 0, credit_limit: null, credit_outstanding: 0, credit_available: null,
      client_uuid: uuid, offline: true,
    };
    s.customers.items.push(row);
    save('customers');
    const replay = { client_uuid: uuid };
    Object.entries(fields).forEach(([k, v]) => { if (v !== null && v !== '') replay[k] = v; });
    addWrite(s, { id: uuid, kind: 'customer_create', method: 'POST', path: '/customers/offline', body: replay, temp_id: tempId, label: `New customer: ${fields.name}` });
    return { status: 201, offline: true, body: { message: SAVED_OFFLINE_MSG, data: row } };
  }

  function queueCustomerUpdate(id, body, s) {
    const fields = pick(body || {}, CUSTOMER_FIELDS);
    const row = s.customers.items.find(c => c.id === id);
    if (row) { Object.assign(row, fields); save('customers'); }
    const pendingCreate = id < 0 && s.writes.find(w => w.temp_id === id && w.status !== 'synced');
    if (pendingCreate) {
      Object.entries(fields).forEach(([k, v]) => { if (v === null || v === '') delete pendingCreate.body[k]; else pendingCreate.body[k] = v; });
      save('writes');
    } else {
      addWrite(s, { kind: 'customer_update', method: 'PATCH', path: `/customers/${id}`, body, label: `Customer change: ${row?.name || id}` });
    }
    return { status: 200, offline: true, body: { message: SAVED_OFFLINE_MSG, data: row || { id, ...fields } } };
  }

  // ── New product offline: sellable right away; uploads before its sales ──
  function queueProductCreate(body, s) {
    const name = String(body?.name || '').trim();
    const price = Number(body?.unit_price);
    if (!name) return { status: 422, offline: true, body: { message: 'Product name is required.', errors: { name: ['Product name is required.'] } } };
    if (!(price >= 0) || body.unit_price === null || body.unit_price === '') {
      return { status: 422, offline: true, body: { message: 'Selling price is required.', errors: { unit_price: ['Selling price is required.'] } } };
    }
    if (body.sku && Object.values(s.catalog.products).some(c => String(c.sku || '').toLowerCase() === String(body.sku).toLowerCase())) {
      return { status: 422, offline: true, body: { message: 'This SKU is already used by another product.', errors: { sku: ['This SKU is already used by another product.'] } } };
    }
    const tempId = -Date.now();
    const layers = (body.opening_batches || []).filter(b => Number(b.quantity) > 0).map((b, i) => ({
      id: tempId * 100 - i, // negative: replaced by real batches after upload
      batch_sku: null,
      label: 'Opening stock',
      quantity_remaining: Number(b.quantity),
      unit_cost: Number(b.cost_price ?? body.cost_price ?? 0),
      unit_sell_price: Number(b.selling_price ?? price),
      received_at: todayYmd(),
    }));
    const stock = layers.reduce((a, l) => a + l.quantity_remaining, 0);
    const prices = new Set(layers.map(l => l.unit_sell_price.toFixed(2)));
    const card = {
      id: tempId, name, sku: body.sku || null, unit: null, image_url: null,
      unit_sell_price: price, discounted_sell_price: null, discount: null,
      stock_quantity: stock, available_stock: stock, has_layers: layers.length > 0, layer_count: layers.length,
      requires_layer_pick: layers.length > 1 && prices.size > 1, has_multiple_prices: prices.size > 1,
      layers, selling_units: [], batch_skus: [], category_ids: body.product_category_ids || [],
      wholesale_price: body.wholesale_price ?? null, has_warranty: !!body.has_warranty, warranty_duration: body.warranty_duration ?? null,
      track_expiry: !!body.track_expiry, courier_delivery: false, loyalty_redeemable: !!body.loyalty_redeemable,
      loyalty_price: body.loyalty_price ?? null, loyalty_wholesale_price: body.loyalty_wholesale_price ?? null,
      loyalty_offer_type: body.loyalty_offer_type ?? null, loyalty_offer_value: body.loyalty_offer_value ?? null,
      is_subscription: !!body.is_subscription, subscription_recurring_period: body.subscription_recurring_period ?? null,
      subscription_free_trial: !!body.subscription_free_trial,
      is_rental: !!body.is_rental, rental_daily_rate: body.rental_daily_rate ?? null, rental_max_days: body.rental_max_days ?? null,
      rental_late_fee_multiplier: body.rental_late_fee_multiplier ?? null, rental_needs_cleaning: !!body.rental_needs_cleaning,
      is_dynamic_pricing: !!body.is_dynamic_pricing, dynamic_price_qty_linked: !!body.dynamic_price_qty_linked,
      is_changeable_price: !!body.is_changeable_price, offline: true,
    };
    // Bundles never show in the POS grid, so they only wait for the upload.
    if (!body.is_bundle && body.is_active !== false) {
      s.catalog.products[tempId] = card;
      save('catalog');
    }
    addWrite(s, { kind: 'product_create', method: 'POST', path: '/online/products', body, temp_id: tempId, label: `New product: ${name}` });
    return { status: 201, offline: true, body: { message: SAVED_OFFLINE_MSG, data: { ...card, batches_on_other_price: [] } } };
  }

  // A product created offline got its real id: fix the sales that sold it.
  function mapProduct(box, tempId, realId) {
    if (!tempId || !realId) return;
    const fix = items => (items || []).forEach(i => {
      if (i.product_id === tempId) {
        i.product_id = realId;
        // Its offline "opening stock" batch ids don't exist on the server — sell FIFO.
        if (i.product_stock_layer_id < 0) delete i.product_stock_layer_id;
      }
    });
    for (const e of box.outbox) { fix(e.body?.items); fix(e.receipt?.items); }
    if (box.isCurrent) {
      st.store.meta.product_id_map = { ...(st.store.meta.product_id_map || {}), [tempId]: realId };
      delete st.store.catalog.products[tempId];
      save('meta');
      save('catalog');
    } else {
      const metaFile = path.join(box.dir, 'meta.json');
      const meta = readJson(metaFile, {});
      meta.product_id_map = { ...(meta.product_id_map || {}), [tempId]: realId };
      writeJsonAtomic(metaFile, meta);
    }
  }

  // ── Customer CSV import offline: each row becomes an offline customer ───
  // (phone matches are linked to the existing customer on upload, as with
  // POST customers/offline from the mobile app).
  function customerImportPlan(s, rows, mode) {
    const cats = s.cache['/customer-categories']?.body?.data || [];
    const seen = new Set();
    return (rows || []).map((r, idx) => {
      const key = [String(r.phone || '').trim(), String(r.email || '').trim().toLowerCase()];
      const existing = s.customers.items.find(c =>
        (key[0] && String(c.phone || '').trim() === key[0]) || (key[1] && String(c.email || '').trim().toLowerCase() === key[1]));
      const dupInFile = key.some(k => k && seen.has(k));
      key.forEach(k => { if (k) seen.add(k); });
      const category = r.category ? cats.find(c => String(c.name).toLowerCase() === String(r.category).toLowerCase()) : null;
      let status = 'create', reason = null;
      if (!String(r.name || '').trim()) { status = 'error'; reason = 'Name is required.'; }
      else if (dupInFile) { status = 'skip'; reason = 'Repeated in this file.'; }
      else if (existing) { status = mode === 'update' ? 'update' : 'skip'; reason = mode === 'update' ? null : `Already a customer: ${existing.name}`; }
      return {
        row: idx + 1, name: r.name || null, phone: r.phone || null, email: r.email || null,
        status, reason, customer_id: existing?.id ?? null,
        fields: { ...pick(r, CUSTOMER_FIELDS), customer_category_id: category?.id ?? null },
      };
    });
  }

  function customerImportResponse(plan, preview) {
    const totals = { create: 0, update: 0, skip: 0, error: 0 };
    plan.forEach(p => { totals[p.status] += 1; });
    const notImported = plan.filter(p => p.status === 'skip' || p.status === 'error');
    return {
      status: 200,
      offline: true,
      body: {
        message: preview ? 'Checked on this PC (offline).' : SAVED_OFFLINE_MSG,
        imported: preview ? 0 : totals.create,
        updated: preview ? 0 : totals.update,
        skipped: totals.skip + totals.error,
        errors: notImported.map(p => ({ row: p.row, name: p.name || '', message: p.reason, type: p.status === 'skip' ? 'duplicate' : 'error' })),
        preview,
        totals,
        rows: plan.map(({ fields, ...row }) => row),
      },
    };
  }

  function queueCustomerImport(body, s) {
    const plan = customerImportPlan(s, body?.rows, body?.duplicates || 'skip');
    for (const p of plan) {
      if (p.status === 'create') queueCustomerCreate(p.fields, s);
      if (p.status === 'update') queueCustomerUpdate(p.customer_id, p.fields, s);
    }
    return customerImportResponse(plan, false);
  }

  // Try the server first; when it can't be reached, keep the change on this PC.
  async function writeOrQueue(method, p, body, queue) {
    if (st.online) {
      const res = await net(method, p, body, { timeout: 30000 });
      if (!isUnreachable(res.status)) {
        setOnline(true);
        return { res, queued: false };
      }
      setOnline(false);
    }
    return { res: queue(), queued: true };
  }

  function boxIdMap(box) {
    if (box.isCurrent) return st.store.customers.id_map || {};
    return readJson(path.join(box.dir, 'customers.json'), {}).id_map || {};
  }

  // A customer created offline got its real id: point everything at it.
  function mapCustomer(box, tempId, realId) {
    if (!tempId || !realId) return;
    for (const e of box.outbox) {
      if (e.body?.pos_customer_id === tempId) e.body.pos_customer_id = realId;
      if (e.receipt?.pos_customer_id === tempId) e.receipt.pos_customer_id = realId;
    }
    for (const w of box.writes) {
      if (w.path === `/customers/${tempId}`) w.path = `/customers/${realId}`;
    }
    const customers = box.isCurrent ? st.store.customers : readJson(path.join(box.dir, 'customers.json'), { items: [] });
    customers.id_map = { ...(customers.id_map || {}), [tempId]: realId };
    const row = customers.items.find(c => c.id === tempId);
    if (row) { row.id = realId; delete row.offline; }
    if (box.isCurrent) save('customers');
    else writeJsonAtomic(path.join(box.dir, 'customers.json'), customers);
  }

  // ── Sign-in and register-lock password, online or offline ──────────────
  function loginKey(pathname, body) {
    return pathname === '/cashier/login'
      ? `cashier:${String(body.slug || '').toLowerCase()}:${String(body.username || '').toLowerCase()}`
      : `user:${String(body.email || '').trim().toLowerCase()}`;
  }

  function loginToken(pathname, body) {
    return pathname === '/cashier/login'
      ? body?.data?.token
      : (body?.token || body?.data?.token || body?.access_token);
  }

  async function login(pathname, body = {}) {
    const key = loginKey(pathname, body);
    const res = await net('POST', pathname, body, { timeout: 20000 });
    if (!isUnreachable(res.status)) {
      st.online = true;
      if ((res.status === 200 || res.status === 201) && body.password && loginToken(pathname, res.body)) {
        const auth = loadAuth();
        const salt = crypto.randomBytes(16).toString('hex');
        auth.entries[key] = {
          salt,
          hash: passwordHash(body.password, salt),
          saved_at: new Date().toISOString(),
          token_key: tokenKey(loginToken(pathname, res.body)),
          response: res.body,
        };
        saveAuth(auth);
      }
      emit();
      return res;
    }

    setOnline(false);
    const entry = loadAuth().entries[key];
    if (!entry) {
      return { status: 503, offline: true, body: { message: 'No internet connection. The first sign-in on this PC needs internet - after that you can also sign in offline.' } };
    }
    if (Date.now() - new Date(entry.saved_at).getTime() > OFFLINE_LOGIN_DAYS * 24 * 3600 * 1000) {
      return { status: 503, offline: true, body: { message: `No internet connection, and your last online sign-in on this PC was more than ${OFFLINE_LOGIN_DAYS} days ago. Connect to the internet to sign in.` } };
    }
    if (!passwordMatches(body.password || '', entry)) {
      return { status: 422, offline: true, body: { message: 'Incorrect password.' } };
    }
    return { status: 200, offline: true, body: { ...entry.response, offline: true } };
  }

  async function verifyPassword(body = {}) {
    const tk = tokenKey(getConfig().token);
    if (st.online) {
      const res = await net('POST', '/verify-password', body, { timeout: 20000 });
      if (!isUnreachable(res.status)) {
        st.online = true;
        if (res.status === 200 && body.password && tk) {
          const auth = loadAuth();
          const salt = crypto.randomBytes(16).toString('hex');
          auth.entries[`token:${tk}`] = { salt, hash: passwordHash(body.password, salt), saved_at: new Date().toISOString(), token_key: tk };
          saveAuth(auth);
        }
        return res;
      }
      setOnline(false);
    }
    const entry = Object.values(loadAuth().entries)
      .filter(e => tk && e.token_key === tk)
      .sort((a, b) => String(b.saved_at).localeCompare(String(a.saved_at)))[0];
    if (!entry) {
      return { status: 503, offline: true, body: { message: 'No internet connection, and this password has not been checked on this PC yet. Connect to the internet to continue.' } };
    }
    return passwordMatches(body.password || '', entry)
      ? { status: 200, offline: true, body: { message: 'Password verified.' } }
      : { status: 422, offline: true, body: { message: 'Incorrect password.' } };
  }

  // ── POS actions: void / return / revert / end of day / cash drawer / … ──
  // Sent with an Idempotency-Key (the queued item's id) and, when queued,
  // occurred_at — the server runs each exactly once, dated when it happened.
  const POS_ACTIONS = [
    { kind: 'void',           re: /^\/sales\/(-?\d+)\/void$/,                  label: 'Void sale' },
    { kind: 'return',         re: /^\/sales\/(-?\d+)\/return$/,                label: 'Sale return' },
    { kind: 'revert',         re: /^\/sales\/(-?\d+)\/revert$/,                label: 'Revert bill' },
    { kind: 'eod',            re: /^\/eod\/settle$/,                           label: 'End-of-day settle' },
    { kind: 'cash_open',      re: /^\/cash-drawer\/open$/,                     label: 'Opening cash' },
    { kind: 'cash_withdraw',  re: /^\/cash-drawer\/withdraw$/,                 label: 'Cash withdrawal' },
    { kind: 'rental_return',  re: /^\/product-rentals\/(-?\d+)\/return$/,      label: 'Rental returned' },
    { kind: 'credit_payment', re: /^\/customers\/(-?\d+)\/credit-payments$/,   label: 'Credit payment received' },
  ];
  const SALE_REF_KINDS = ['void', 'return', 'revert'];

  function matchAction(method, pathname) {
    if (method !== 'POST') return null;
    for (const a of POS_ACTIONS) {
      const m = pathname.match(a.re);
      if (m) return { ...a, refId: m[1] !== undefined ? Number(m[1]) : null };
    }
    return null;
  }

  // Server ids for anything still pointing at a local (negative) sale or
  // customer. { waitFor } = not uploaded yet; { error } = can never upload.
  function resolveRefs(outbox, idMap, writes, kind, p, body) {
    const action = matchAction('POST', splitPath(p)[0]);
    const id = action?.refId;
    if (id == null || id >= 0) return { path: p, body };

    if (SALE_REF_KINDS.includes(kind)) {
      const sale = outbox.find(e => e.local_id === id);
      if (!sale) return { error: 'The offline sale this belongs to was discarded.' };
      if (sale.status === 'failed') return { error: `Its sale ${sale.offline_ref} could not upload.` };
      if (sale.status !== 'synced' || !sale.server_id) return { waitFor: sale.client_uuid };
      const out = { path: p.replace(`/sales/${id}/`, `/sales/${sale.server_id}/`), body: { ...body } };
      if (kind === 'return') {
        const mapped = mapReturnItems(sale, body.items || []);
        if (mapped.error) return { error: mapped.error };
        out.body.items = mapped.items;
      }
      return out;
    }
    if (kind === 'credit_payment') {
      if (idMap?.[id]) return { path: p.replace(`/customers/${id}/`, `/customers/${idMap[id]}/`), body };
      const create = writes.find(w => w.temp_id === id);
      if (!create || create.status === 'failed') return { error: 'Its new customer could not upload.' };
      return { waitFor: create.id };
    }
    return { error: 'This was created offline and has not uploaded yet.' };
  }

  // A return made against an offline receipt names its local line ids; the
  // server merged / split those lines by stock batch, so match by product.
  function mapReturnItems(sale, items) {
    const pool = (sale.server_items || []).map(i => ({ ...i, left: Number(i.quantity) }));
    const out = [];
    for (const line of items) {
      if (Number(line.sale_item_id) > 0) { out.push(line); continue; }
      const local = (sale.receipt?.items || []).find(i => i.id === Number(line.sale_item_id));
      if (!local) return { error: 'A returned line is not on the original receipt.' };
      let qty = Number(line.quantity);
      const candidates = pool
        .filter(i => i.product_id === local.product_id && i.left > 0)
        .sort((a, b) => (b.layer === local.product_stock_layer_id) - (a.layer === local.product_stock_layer_id));
      for (const c of candidates) {
        if (qty <= 0) break;
        const take = Math.min(qty, c.left);
        out.push({ sale_item_id: c.id, quantity: Math.round(take * 1000) / 1000 });
        c.left -= take;
        qty -= take;
      }
      if (qty > 0.0005) return { error: `Could not match the returned quantity of ${local.product_name}.` };
    }
    return { items: out };
  }

  // Sale detail as this PC knows it: an offline receipt, or the cached server copy.
  function knownSale(s, id) {
    if (id < 0) return s.outbox.find(e => e.local_id === id)?.receipt || null;
    return s.cache[`/sales/${id}`]?.body?.data || null;
  }

  function setKnownSaleStatus(s, id, status) {
    if (id < 0) {
      const e = s.outbox.find(x => x.local_id === id);
      if (e) { e.voided = status === 'void'; e.receipt.status = status; save('outbox'); }
      return;
    }
    const hit = s.cache[`/sales/${id}`];
    if (hit?.body?.data) hit.body.data.status = status;
    for (const [k, v] of Object.entries(s.cache)) {
      if (!/^\/sales(\/history)?\?/.test(k) || !Array.isArray(v.body?.data)) continue;
      v.body.data.forEach(r => { if (r.id === id) r.status = status; });
    }
    save('cache');
  }

  function restoreLocalStock(s, lines) {
    for (const l of lines) {
      const card = l.product_id ? s.catalog.products[l.product_id] : null;
      if (!card) continue;
      const qty = Number(l.quantity) || 0;
      card.stock_quantity = Math.round((Number(card.stock_quantity || 0) + qty) * 1000) / 1000;
      if (card.available_stock != null) card.available_stock = Math.round((Number(card.available_stock) + qty) * 1000) / 1000;
      const layer = (card.layers || []).find(x => x.id === l.product_stock_layer_id) || (card.layers || [])[0];
      if (layer) layer.quantity_remaining = Math.round((Number(layer.quantity_remaining) + qty) * 1000) / 1000;
    }
    save('catalog');
  }

  function settlementDeferred(s) {
    const settings = s.cache['/online/settings']?.body?.data || s.meta.bootstrap?.settings || {};
    return settings.payment_settlement_mode === 'end_of_day';
  }

  // Offline sales the server's cached numbers don't include yet.
  function unsyncedSince(s, at, filter = () => true) {
    const today = new Date().toDateString();
    return s.outbox.filter(e => !e.voided
      && new Date(e.sold_at).toDateString() === today
      && (e.status !== 'synced' || new Date(e.synced_at).getTime() > at)
      && filter(e));
  }

  function localCashDrawer(s) {
    const hit = s.cache['/cash-drawer'];
    const today = todayYmd();
    let data = hit?.body?.data ? JSON.parse(JSON.stringify(hit.body.data)) : null;
    if (!data || data.date !== today) {
      data = { date: today, is_opened: false, opening_float: null, cash_sales: 0, total_withdrawals: 0, balance: null, withdrawals: [] };
    }
    // A job advance on an offline sale was already counted the day it was taken
    let extra = unsyncedSince(s, hit?.at || 0, e => e.body?.payment_method === 'cash')
      .reduce((a, e) => a + Number(e.receipt?.total || 0) - Number(e.receipt?.job_advance_amount || 0), 0);
    // Cash advances for repair jobs taken (or refunded) offline today
    const at = hit?.at || 0;
    const todayStr = new Date().toDateString();
    for (const w of s.writes) {
      if (w.method !== 'POST' || new Date(w.created_at).toDateString() !== todayStr) continue;
      if (!(w.status !== 'synced' || new Date(w.synced_at).getTime() > at)) continue;
      const path = splitPath(w.path || '')[0];
      const b = w.body || {};
      if (path === JOBS && (b.advance_method || 'cash') === 'cash') extra += Number(b.advance_amount || 0);
      // Restaurant orders paid in cash
      else if (RST_PAID.test(path) && b.payment_method === 'cash') extra += Number(w.amount ?? b.amount_tendered ?? 0);
      else if (/^\/jobs\/orders\/-?\d+\/payments$/.test(path) && (b.payment_method || 'cash') === 'cash') extra += (b.type === 'refund' ? -1 : 1) * Number(b.amount || 0);
    }
    data.cash_sales = Math.round((Number(data.cash_sales || 0) + extra) * 100) / 100;
    data.balance = data.opening_float != null
      ? Math.round((Number(data.opening_float) + data.cash_sales - Number(data.total_withdrawals || 0)) * 100) / 100
      : null;
    return data;
  }

  // Changes the cached drawer (without the offline-sales overlay, which is added on read).
  function editCashDrawer(s, fn) {
    const today = todayYmd();
    const hit = s.cache['/cash-drawer'];
    let base = hit?.body?.data;
    if (!base || base.date !== today) {
      base = { date: today, is_opened: false, opening_float: null, cash_sales: 0, total_withdrawals: 0, balance: null, withdrawals: [] };
    }
    fn(base);
    s.cache['/cash-drawer'] = { at: hit && hit.body?.data?.date === today ? hit.at : Date.now(), body: { data: base } };
    save('cache');
    return localCashDrawer(s);
  }

  function localEod(s, hit) {
    const body = JSON.parse(JSON.stringify(hit.body));
    if (!settlementDeferred(s)) return { status: 200, offline: true, body };
    const rows = s.outbox.filter(e => !e.voided && !e.eod_local && e.status !== 'synced'
      && ['cash', 'card'].includes(e.body?.payment_method));
    body.unsettled = body.unsettled || [];
    body.summary = body.summary || { total_count: 0, total_amount: 0, by_method: {} };
    body.summary.by_method = body.summary.by_method || {};
    for (const e of rows) {
      const net = Math.round((Number(e.receipt.total) - Number(e.receipt.gift_card_amount || 0) - Number(e.receipt.job_advance_amount || 0)) * 100) / 100;
      body.unsettled.unshift({ id: e.local_id, sale_number: e.offline_ref, payment_method: e.body.payment_method, total: net, sold_at: e.sold_at, account_label: null });
      body.summary.total_count += 1;
      body.summary.total_amount = Math.round((body.summary.total_amount + net) * 100) / 100;
      const bm = body.summary.by_method[e.body.payment_method] || { count: 0, total: 0 };
      body.summary.by_method[e.body.payment_method] = { count: bm.count + 1, total: Math.round((bm.total + net) * 100) / 100 };
    }
    return { status: 200, offline: true, body };
  }

  function applyLocalEffect(action, body, s) {
    const ok = (data, status = 200, extra = {}) => ({ status, offline: true, body: { message: SAVED_OFFLINE_MSG, data, ...extra } });
    switch (action.kind) {
      case 'void':
      case 'revert': {
        const sale = knownSale(s, action.refId);
        if (sale) restoreLocalStock(s, sale.items || []);
        setKnownSaleStatus(s, action.refId, 'void');
        const saleView = sale ? { ...sale, status: 'void' } : { id: action.refId, status: 'void' };
        if (action.kind === 'void') return ok(saleView);
        return ok({
          revert: { revert_number: 'Waiting to upload', reason_label: body.reason, notes: body.notes || null, amount_refunded: Number(sale?.amount_paid || 0), reverted_at: new Date().toISOString() },
          sale: saleView,
        }, 201);
      }
      case 'return': {
        const sale = knownSale(s, action.refId);
        const lines = (body.items || []).map(l => {
          const it = (sale?.items || []).find(i => i.id === Number(l.sale_item_id));
          return it ? { product_id: it.product_id, product_stock_layer_id: it.product_stock_layer_id, quantity: Number(l.quantity), price: Number(it.unit_sell_price) } : null;
        }).filter(Boolean);
        restoreLocalStock(s, lines);
        if (sale) {
          for (const l of body.items || []) {
            const it = sale.items.find(i => i.id === Number(l.sale_item_id));
            if (it) it.returned_quantity = Math.round((Number(it.returned_quantity || 0) + Number(l.quantity)) * 1000) / 1000;
          }
          action.refId < 0 ? save('outbox') : save('cache');
        }
        const total = Math.round(lines.reduce((a, l) => a + l.price * l.quantity, 0) * 100) / 100;
        return ok({ return_number: 'Waiting to upload', total, sale }, 201);
      }
      case 'eod': {
        const pending = s.outbox.filter(e => !e.voided && !e.eod_local && e.status !== 'synced' && ['cash', 'card'].includes(e.body?.payment_method));
        pending.forEach(e => { e.eod_local = true; });
        save('outbox');
        const hit = s.cache['/eod'];
        let settled = pending.length;
        if (hit?.body) {
          settled += Number(hit.body.summary?.total_count || 0);
          const amount = Number(hit.body.summary?.total_amount || 0) + pending.reduce((a, e) => a + Number(e.receipt.total) - Number(e.receipt.gift_card_amount || 0) - Number(e.receipt.job_advance_amount || 0), 0);
          hit.body.history = [{ date: todayYmd(), sale_count: settled, total: Math.round(amount * 100) / 100 }, ...(hit.body.history || [])];
          hit.body.unsettled = [];
          hit.body.summary = { total_count: 0, total_amount: 0, by_method: { cash: { count: 0, total: 0 }, card: { count: 0, total: 0 } } };
          save('cache');
        }
        return { status: 200, offline: true, body: { message: `${settled} sale${settled === 1 ? '' : 's'} will settle to bank when the internet is back.`, settled, errors: [] } };
      }
      case 'cash_open':
        return ok(editCashDrawer(s, d => { d.is_opened = true; d.opening_float = Math.max(0, Number(body.opening_float) || 0); }));
      case 'cash_withdraw':
        return ok(editCashDrawer(s, d => {
          const amount = Math.max(0, Number(body.amount) || 0);
          d.withdrawals = [...(d.withdrawals || []), { id: null, amount, note: body.note || null, time: new Date().toISOString() }];
          d.total_withdrawals = Math.round((Number(d.total_withdrawals || 0) + amount) * 100) / 100;
        }));
      case 'rental_return': {
        let row = null;
        for (const [k, v] of Object.entries(s.cache)) {
          if (!k.startsWith('/product-rentals') || !Array.isArray(v.body?.data)) continue;
          v.body.data.forEach(r => { if (r.id === action.refId) { r.status = 'returned'; r.returned_at = todayYmd(); row = r; } });
        }
        save('cache');
        if (row) restoreLocalStock(s, [{ product_id: row.product_id, quantity: row.quantity }]);
        return ok(row || { id: action.refId, status: 'returned' });
      }
      case 'credit_payment': {
        const c = s.customers.items.find(x => x.id === action.refId);
        const amount = Number(body.amount) || 0;
        if (c) {
          c.credit_outstanding = Math.max(0, Math.round((Number(c.credit_outstanding || 0) - amount) * 100) / 100);
          if (c.credit_available != null) c.credit_available = Math.round((Number(c.credit_available) + amount) * 100) / 100;
          save('customers');
        }
        return ok({ amount });
      }
      default:
        return ok(null);
    }
  }

  async function performAction(action, method, p, body, s) {
    const key = crypto.randomUUID();
    const occurredAt = new Date().toISOString();
    const r = resolveRefs(s.outbox, s.customers.id_map, s.writes, action.kind, p, body);
    if (r.error) return { status: 422, offline: true, body: { message: r.error } };

    if (!r.waitFor && st.online) {
      const res = await net(method, r.path, r.body, { timeout: 30000, idempotencyKey: key });
      if (!isUnreachable(res.status)) {
        setOnline(true);
        return res;
      }
      setOnline(false);
      // Timed out: it may even have run — the same key on upload gets that answer back.
    }
    addWrite(s, { id: key, kind: action.kind, method, path: p, body: { ...body, occurred_at: occurredAt }, label: action.label, created_at: occurredAt });
    return applyLocalEffect(action, body, s);
  }

  // ── Every other change (bills, employees, invoices, service requests, …) ─
  // Tried online first; without internet it is kept on this PC, shown at once
  // in the downloaded lists, and uploaded in order with an Idempotency-Key.
  // A record added offline gets a temporary id; later changes that use it
  // (in the URL or the form) wait for it and then use its real id.
  function boxMeta(box) {
    return box.isCurrent ? st.store.meta : readJson(path.join(box.dir, 'meta.json'), {});
  }

  // Temporary id → server id, for everything this PC added offline.
  function tempIdMap(outbox, customerMap, meta) {
    const map = { ...(customerMap || {}), ...(meta?.product_id_map || {}), ...(meta?.generic_id_map || {}) };
    for (const e of outbox) if (e.server_id) map[e.local_id] = e.server_id;
    return map;
  }

  // { path, body } with real ids, or { waitFor } / { error } like resolveRefs.
  function resolveGeneric(p, body, map, outbox, writes) {
    let missing = null;
    const swap = v => {
      if (!isTempId(v)) return v;
      const real = map[String(Number(v))];
      if (real != null) return typeof v === 'string' ? String(real) : real;
      if (missing === null) missing = Number(v);
      return v;
    };
    const [pathname, query] = [splitPath(p)[0], p.includes('?') ? p.slice(p.indexOf('?')) : ''];
    const realPath = pathname.split('/').map(seg => (isTempId(seg) ? String(swap(seg)) : seg)).join('/') + query;
    const realBody = deepMap(body, swap);
    if (missing === null) return { path: realPath, body: realBody };
    const create = writes.find(w => w.temp_id === missing) || outbox.find(e => e.local_id === missing);
    if (!create) return { error: 'It uses a record added offline that was then discarded.' };
    if (create.status === 'failed') return { error: 'It uses a record added offline that could not upload.' };
    // Uploaded, but the server gave no id back (a lead sent to the Marketing inbox): nothing to wait for.
    if (create.status === 'synced') return { error: 'It uses a record added offline that this user can no longer open.' };
    return { waitFor: create.id || create.client_uuid };
  }

  // Cached lists of a collection (any search / filter / page of it).
  function eachCachedList(s, collection, fn) {
    const keys = [];
    for (const [key, hit] of Object.entries(s.cache)) {
      if (splitPath(key)[0] !== collection) continue;
      const found = findRows(hit.body);
      if (found && fn(found.holder[found.key], found) !== false) keys.push(key);
    }
    return keys;
  }

  function cachedDetailSample(s, collection) {
    const re = new RegExp(`^${collection.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}/\\d+$`);
    const key = Object.keys(s.cache).find(k => re.test(k));
    const data = key ? s.cache[key].body?.data : null;
    return data && typeof data === 'object' && !Array.isArray(data) ? data : null;
  }

  function applyGenericEffect(m, t, body, s, tempId) {
    const ok = (data, status = 200) => ({ status, offline: true, body: { message: SAVED_OFFLINE_MSG, data } });
    if (t.collection === RST_ORDERS && t.id !== null) return ok(rstOrderEffect(m, t, body, s));
    const fields = primitiveFields(body);
    const now = new Date().toISOString();
    let touched = [];
    let row = null;

    if (tempId != null) {
      // New record: on top of every downloaded list of its collection.
      const extras = offlineRecordExtras(t.collection, body, s);
      touched = eachCachedList(s, t.collection, rows => {
        const r = { ...blankLike(rows[0]), ...fields, ...extras.row, id: tempId, offline: true };
        if ('created_at' in r) r.created_at = now;
        rows.unshift(r);
        row = row || r;
      });
      row = row || { ...fields, ...extras.row, id: tempId, offline: true, created_at: now };
      const detailKey = `${t.collection}/${tempId}`;
      const detail = { ...blankLike(cachedDetailSample(s, t.collection)), ...row, ...extras.detail };
      s.cache[detailKey] = { at: Date.now(), body: { data: detail } };
      saveCacheKeys([...touched, detailKey]);
      if (t.collection === RST_ORDERS) rstSyncTable(s, detail.table?.id);
      return ok(JSON.parse(JSON.stringify(detail)), 201);
    }

    if (t.id === null) {
      // A single settings-like record (PUT /hr/settings, PATCH /mail/settings, …).
      const hit = s.cache[t.collection];
      // Customer / kitchen display: the design is nested (theme, screens, tickets…) and
      // is saved whole, so it replaces the stored one instead of a field copy.
      if (['/customer-display', '/restaurant/kitchen-display'].includes(t.collection) && m === 'PUT') {
        const data = hit?.body?.data && typeof hit.body.data === 'object' ? hit.body.data : {};
        data.settings = { ...(data.settings || {}), ...JSON.parse(JSON.stringify(body || {})) };
        s.cache[t.collection] = { at: Date.now(), body: { ...(hit?.body || {}), data } };
        saveCacheKeys([t.collection]);
        return ok(JSON.parse(JSON.stringify(data)));
      }
      if ((m === 'PUT' || m === 'PATCH') && hit?.body?.data && typeof hit.body.data === 'object' && !Array.isArray(hit.body.data)) {
        Object.assign(hit.body.data, fields);
        saveCacheKeys([t.collection]);
        return ok(hit.body.data);
      }
      return ok(null);
    }

    const detailKey = `${t.collection}/${t.id}`;
    const detail = s.cache[detailKey]?.body?.data;
    const status = t.rest[0] === 'status' && typeof body?.status === 'string' ? body.status
      : (m === 'POST' && t.rest.length === 1 ? ACTION_STATUS[t.rest[0]] : null);
    // Restaurant → Menu Items: a dish switched on or off
    const rstToggle = t.collection === RST_ITEMS && t.rest[0] === 'toggle';
    const change = r => {
      if (!t.rest.length) Object.assign(r, fields);
      else if (rstToggle) r.is_available = !r.is_available;
      else if (status && t.collection === SVC_REQ) Object.assign(r, svcStatusView(status));
      else if (status) {
        r.status = status;
        if ('status_label' in r) r.status_label = status.charAt(0).toUpperCase() + status.slice(1);
      }
    };
    if (!t.rest.length && m === 'DELETE') {
      touched = eachCachedList(s, t.collection, (rows, found) => {
        const left = rows.filter(r => String(r.id) !== String(t.id));
        if (left.length === rows.length) return false;
        found.holder[found.key] = left;
      });
      if (s.cache[detailKey]) { delete s.cache[detailKey]; touched.push(detailKey); }
    } else if (!t.rest.length || status || rstToggle) {
      touched = eachCachedList(s, t.collection, rows => {
        const r = rows.find(x => String(x.id) === String(t.id));
        if (!r) return false;
        change(r);
        row = row || r;
      });
      if (detail && typeof detail === 'object') { change(detail); touched.push(detailKey); }
    }

    // Customers are listed from their own full copy, not the screen cache.
    if (t.collection === '/customers' && !t.rest.length && m === 'DELETE') {
      s.customers.items = s.customers.items.filter(c => String(c.id) !== String(t.id));
      save('customers');
    }
    // A product edited or deleted in Inventory: the POS grid follows at once.
    if (t.collection === '/online/products' && !t.rest.length && s.catalog.products[t.id]) {
      const card = s.catalog.products[t.id];
      if (m === 'DELETE' || body?.is_active === false) delete s.catalog.products[t.id];
      else {
        if (body?.name) card.name = body.name;
        if (body?.sku !== undefined) card.sku = body.sku;
        if (body?.unit_price != null && body.unit_price !== '') card.unit_sell_price = Number(body.unit_price);
      }
      save('catalog');
    }
    // Repair jobs: what the server would work out for a status change or an advance
    if (t.collection === JOBS && t.id !== null) {
      const job = jobLocalEffect(s, t, body);
      if (job) {
        saveCacheKeys([...touched, ...job.keys]);
        return ok(job.view || { id: t.id, ...fields });
      }
    }
    if (touched.length) saveCacheKeys(touched);
    return ok(row || (detail && typeof detail === 'object' ? detail : { id: t.id, ...fields }));
  }

  // ── Hotel, to look things up offline ─────────────────────────────────
  // The newest copy that answers the same question. The day it was asked does not
  // count (the screen says how old it is), so the hotel stays readable after midnight.
  function hotelCopy(s, pathname, params, test = null) {
    const skip = ['today', 'per_page'];
    const same = (a, b) => [...a].every(([k, v]) => skip.includes(k) || (b.get(k) ?? '') === v);
    let best = null;
    for (const [key, hit] of Object.entries(s.cache)) {
      if (!key.startsWith(pathname) || (best && hit.at <= best.at)) continue;
      const [kPath, kParams] = splitPath(key);
      if (kPath === pathname && (test ? test(kParams, hit) : same(kParams, params) && same(params, kParams))) best = hit;
    }
    return best;
  }

  function localHotel(s, pathname, params) {
    if (HOTEL_ASK_NOW.test(pathname)) return null;
    const answer = (hit, body = hit.body) => ({ status: 200, offline: true, cachedAt: hit.at, body: JSON.parse(JSON.stringify(body)) });
    if (pathname === '/hotel/bookings' || pathname === '/hotel/tours') return localHotelList(s, pathname, params, answer);
    if (pathname === '/hotel/calendar') return localHotelCalendar(s, pathname, params, answer);
    const hit = hotelCopy(s, pathname, params);
    if (hit) return answer(hit);
    // Guest Requests: the search is for the finished ones
    if (pathname === '/hotel/requests' && params.get('q')) {
      const all = hotelCopy(s, pathname, new URLSearchParams({ page: 1, q: '' }));
      if (!all) return null;
      const res = answer(all);
      const d = res.body.data;
      d.done = (d.done || []).filter(hasWords(params.get('q')));
      if (d.done_meta) Object.assign(d.done_meta, { total: d.done.length, current_page: 1, last_page: 1 });
      return res;
    }
    // One booking: from any list it is on
    const id = pathname.match(/^\/hotel\/bookings\/(\d+)$/)?.[1];
    if (!id) return null;
    let found = null;
    for (const [key, h] of Object.entries(s.cache)) {
      if (!/^\/hotel\/(bookings|front-desk|calendar)\?/.test(key) || (found && h.at <= found.hit.at)) continue;
      const d = h.body?.data;
      const row = (Array.isArray(d) ? d : [...(d?.arrivals || []), ...(d?.in_house || []), ...(d?.bookings || [])]).find(b => String(b.id) === id);
      if (row) found = { hit: h, row };
    }
    return found ? answer(found.hit, { data: found.row }) : null;
  }

  const hasWords = text => {
    const words = String(text || '').toLowerCase().split(/\s+/).filter(Boolean);
    return row => { const hay = rowText(row).toLowerCase(); return words.every(w => hay.includes(w)); };
  };

  // Reservations and Tours & Taxi: any search, source or page, from the downloaded list of that view
  function localHotelList(s, pathname, params, answer) {
    const wide = view => hotelCopy(s, pathname, params, (k, hit) => k.get('view') === view && !k.get('q') && !k.get('source')
      && Number(k.get('page') || 1) === 1 && (Number(k.get('per_page')) === 100 || hit.body?.meta?.last_page === 1));
    const q = params.get('q'), source = params.get('source');
    const has  = hasWords(q);
    // A booking is searched by what the server looks in: name, phone, number, website and company
    const text = b => (pathname === '/hotel/bookings' ? [b.reference, b.guest?.name, b.guest?.phone, b.source?.name, b.source?.ref, b.company?.name] : b);
    const keep = b => (!source || (b.source?.key || 'direct') === source) && has(text(b)); // no source: booked directly
    const base = wide(params.get('view'));
    const own  = hotelCopy(s, pathname, params);
    // This very page was opened later than the download, e.g. after a new booking
    if (own && (!base || own.at > base.at)) return answer(own);
    if (!base) return null;
    const rows = (base.body.data || []).filter(keep);
    const size = Math.max(1, Number(params.get('per_page')) || 20);
    const last = Math.max(1, Math.ceil(rows.length / size));
    const page = Math.min(last, Math.max(1, Number(params.get('page')) || 1));
    const counts = { ...(base.body.meta?.counts || {}) };
    if (q || source) Object.keys(counts).forEach(v => { counts[v] = (wide(v)?.body.data || []).filter(keep).length; });
    return answer(base, {
      data: rows.slice((page - 1) * size, page * size),
      meta: { ...base.body.meta, total: rows.length, current_page: page, last_page: last, per_page: size, counts },
    });
  }

  // Any dates inside a downloaded calendar
  function localHotelCalendar(s, pathname, params, answer) {
    const utc  = d => Date.parse(`${d}T00:00:00Z`);
    const from = params.get('from'), days = Number(params.get('days'));
    const skip = k => Math.round((utc(from) - utc(k.get('from'))) / 864e5);
    let start = 0;
    const hit = hotelCopy(s, pathname, params, k => {
      const n = skip(k);
      if (!(n >= 0) || n + days > Number(k.get('days'))) return false;
      start = n;
      return true;
    });
    if (!hit) return null;
    const to = new Date(utc(from) + days * 864e5).toISOString().slice(0, 10);
    const d  = hit.body.data || {};
    return answer(hit, { data: {
      ...d,
      types: (d.types || []).map(t => ({ ...t, free: t.free.slice(start, start + days), special: t.special.slice(start, start + days) })),
      bookings: (d.bookings || []).filter(b => b.check_in < to && (b.check_out > from || b.status === 'checked_in')), // HotelBooking::staysBetween
    } });
  }

  // Restaurant orders taken offline: dishes and totals, so the order can be
  // opened, printed and paid before it uploads. The server works out the real
  // figures (OrderService::recalculate).
  const RST_ORDERS = '/restaurant/orders';
  const RST_ITEMS  = '/restaurant/menu-items';
  const RST_PAID   = /^\/restaurant\/orders\/-?\d+\/complete$/;
  const RST_FLOW   = ['pending', 'preparing', 'ready', 'served'];
  const RST_COLORS = { pending: '#f59e0b', preparing: '#3b82f6', ready: '#8b5cf6', served: '#22c55e', paid: '#6b7280', cancelled: '#ef4444' };
  const rstOpen    = o => !['paid', 'cancelled'].includes(o.status);

  // Does this order belong on this list? The same rules as OrderApiController::index.
  function rstOnList(o, params) {
    const status = params.get('status') || 'all';
    if (status === 'open' ? !rstOpen(o) || o.status === 'served'
      : status === 'unpaid' ? !rstOpen(o)
      : status !== 'all' && o.status !== status) return false;
    const type = params.get('type') || 'all';
    if (type !== 'all' && !type.split(',').includes(o.order_type)) return false;
    if (params.get('table_id') && String(o.table?.id) !== params.get('table_id')) return false;
    const bill = params.get('bill');
    return !bill || String(o.id) === bill || String(o.bill_order_id) === bill;
  }

  // Every order this PC knows, each in its newest copy. Reads the downloaded lists
  // oldest first: an order missing from a later full list it should be on was paid,
  // moved or cancelled on another till, so its old copy goes. Changes made here
  // (offline_at) stand until a list from after their upload.
  function rstKnownOrders(s) {
    const known   = new Map();
    const waiting = new Set(s.writes.filter(w => w.collection === RST_ORDERS && w.status === 'pending')
      .map(w => parseTarget(w.method, splitPath(w.path)[0]).id).filter(id => id !== null));
    const ours    = (o, at) => o.id < 0 || waiting.has(o.id) || (o.offline_at || 0) > at;
    const put     = (o, at) => {
      const have = known.get(o.id);
      if (have?.offline_at && !(o.offline_at >= have.offline_at) && ours(have, at)) return;
      known.set(o.id, o);
    };
    const copies = Object.entries(s.cache).filter(([k]) => k.startsWith(RST_ORDERS)).sort((a, b) => a[1].at - b[1].at);
    let counts = null, countsAt = 0;
    for (const [key, hit] of copies) {
      const [pathname, params] = splitPath(key);
      const data = hit.body?.data;
      if (pathname === RST_ORDERS && Array.isArray(data)) {
        const whole = !params.get('q') && Number(params.get('page') || 1) === 1 && (hit.body.meta?.last_page || 1) === 1;
        if (whole) {
          const here = new Set(data.map(o => o.id));
          known.forEach((o, id) => { if (!here.has(id) && !ours(o, hit.at) && rstOnList(o, params)) known.delete(id); });
        }
        data.forEach(o => put(o, hit.at));
        if (hit.body.status_counts) { counts = hit.body.status_counts; countsAt = hit.at; }
      } else if (/^\/restaurant\/orders\/-?\d+$/.test(pathname) && data?.id) put(data, hit.at);
    }
    // The server's counts, plus what was done here since
    counts = { ...(counts || {}) };
    known.forEach(o => {
      if (!o.offline_at || !ours(o, countsAt)) return;
      if (o.offline_from) counts[o.offline_from] = Math.max(0, (counts[o.offline_from] || 0) - 1);
      counts[o.status] = (counts[o.status] || 0) + 1;
    });
    return { orders: [...known.values()], counts };
  }

  // The order lists offline (Orders, tables, open bills, kitchen), whatever filter was picked.
  function localRstOrders(s, params) {
    const lists = Object.entries(s.cache).filter(([k]) => splitPath(k)[0] === RST_ORDERS).map(([, hit]) => hit);
    const { orders, counts } = rstKnownOrders(s);
    if (!lists.length && !orders.length) return null;
    const words = String(params.get('q') || '').toLowerCase().trim();
    let rows = orders.filter(o => rstOnList(o, params)
      && (!words || [o.order_number, o.customer_name, o.room_name, o.customer_phone, o.delivery_address].some(v => String(v || '').toLowerCase().includes(words))));
    const rank = o => (o.id > 0 ? o.id : 1e15 - o.id);
    rows.sort((a, b) => new Date(b.created_at) - new Date(a.created_at) || rank(b) - rank(a));
    const total   = rows.length;
    const kitchen = params.get('stations') === '1';
    const size    = kitchen ? Math.max(1, total) : Math.min(100, Math.max(1, Number(params.get('per_page')) || 25));
    const last    = Math.max(1, Math.ceil(total / size));
    const page    = kitchen ? 1 : Math.min(last, Math.max(1, Number(params.get('page')) || 1));
    rows = JSON.parse(JSON.stringify(rows.slice((page - 1) * size, page * size)));
    if (kitchen) rstTagStations(rows, s);
    const newest = lists.reduce((a, h) => (!a || h.at > a.at ? h : a), null);
    return {
      status: 200, offline: true, cachedAt: newest?.at,
      body: {
        data: rows,
        meta: { current_page: page, last_page: last, per_page: size, total, from: rows.length ? (page - 1) * size + 1 : null, to: rows.length ? (page - 1) * size + rows.length : null },
        status_counts: counts, currency: newest?.body?.currency || rstSetup(s).currency || '',
      },
    };
  }

  // Which station makes each dish (OrderApiController::withStations)
  function rstTagStations(rows, s) {
    const { stations = [], categories = [] } = rstSetup(s);
    if (!stations?.length) return;
    const byDish = {};
    categories.forEach(c => {
      const station = stations.find(x => (x.category_ids || []).map(Number).includes(Number(c.id)));
      if (station) (c.items || []).forEach(i => { byDish[i.id] = station.id; });
    });
    const tag = i => { i.station_id = byDish[i.menu_item_id] || i.station_id || stations[0].id; };
    rows.forEach(o => (o.items || []).forEach(i => { tag(i); (i.combo_items || []).forEach(tag); }));
  }

  function localRstOrder(s, id) {
    const order = rstKnownOrders(s).orders.find(o => String(o.id) === String(id));
    return order ? { status: 200, offline: true, body: { data: JSON.parse(JSON.stringify(order)) } } : null;
  }

  // Menu Items offline: availability and category filters, as on the server
  function localRstMenuItems(s, params) {
    const status = params.get('status'), category = params.get('category');
    params = new URLSearchParams(params);
    params.delete('category');
    params.set('status', 'all');
    const res = localListFallback(s, RST_ITEMS, params);
    if (!res || (!category && !['available', 'unavailable'].includes(status))) return res;
    res.body.data = res.body.data.filter(i => (!category || (i.categories || []).some(c => String(c.id) === category))
      && (status !== 'available' || i.is_available) && (status !== 'unavailable' || !i.is_available));
    Object.assign(res.body.meta || {}, { total: res.body.data.length, current_page: 1, last_page: 1 });
    return res;
  }

  // Occupied while an unpaid order is on it, free after the last one (TableStatusService)
  function rstSyncTable(s, tableId) {
    if (!tableId) return;
    const busy = rstKnownOrders(s).orders.some(o => rstOpen(o) && o.table?.id === tableId);
    const keys = [];
    [[`${RST_ORDERS}/bootstrap`, d => d?.tables], ['/restaurant/tables', d => d]].forEach(([key, pickRows]) => {
      const rows = pickRows(s.cache[key]?.body?.data);
      const table = Array.isArray(rows) ? rows.find(x => x.id === tableId) : null;
      if (!table) return;
      if (busy) table.status = 'occupied';
      else if (table.status === 'occupied') table.status = 'available';
      keys.push(key);
    });
    if (keys.length) saveCacheKeys(keys);
  }

  // A change to an order while offline, made to every copy of it on this PC. Returns the answer's data.
  function rstOrderEffect(m, t, body, s) {
    const action = t.rest.join('/');
    const added  = action === 'items' && m === 'POST' ? rstOfflineItems(body?.items, s) : null;
    const status = !t.rest.length && m === 'DELETE' ? 'cancelled'
      : action === 'complete' ? 'paid'
      : action === 'status' ? body?.status : null;
    const at     = Date.now();
    const raise  = i => (i.status !== 'cancelled' && RST_FLOW.indexOf(i.status || 'pending') < RST_FLOW.indexOf(status) ? { ...i, status } : i);
    const change = o => {
      if (!o.offline_at && o.id > 0) o.offline_from = o.status;
      o.offline_at = at;
      if (added) o.items = [...(o.items || []), ...added.map(i => ({ ...i }))];
      if (action === 'delivery') {
        ['delivery_address', 'delivery_fee', 'rider_name', 'delivery_ref', 'customer_name', 'customer_phone']
          .forEach(k => { if (body?.[k] !== undefined) o[k] = body[k]; });
      }
      if (action === 'charges') o.service_charge_waived = !!body?.service_charge_waived;
      if (added || ['delivery', 'charges'].includes(action)) {
        const paid = Number(o.paid_amount) || 0;
        const discount = o.discount || (o.discount_type ? { type: o.discount_type, value: o.discount_value, reason: o.discount_reason } : null);
        const sums = rstOfflineTotals({ ...o, discount }, s);
        Object.assign(o, sums, { paid_amount: paid, balance: Math.round((sums.total - paid) * 100) / 100, parts_paid: o.parts_paid || 0, split_mode: o.split_mode || null });
      }
      if (status) {
        o.status = status;
        o.status_color = RST_COLORS[status] || o.status_color;
        o.items = (o.items || []).map(i => (i.combo_items ? { ...raise(i), combo_items: i.combo_items.map(raise) } : raise(i)));
        if (status === 'paid') Object.assign(o, { paid_amount: o.total, balance: 0 });
      }
    };
    const touched = eachCachedList(s, RST_ORDERS, rows => {
      const o = rows.find(x => String(x.id) === String(t.id));
      if (!o) return false;
      change(o);
    });
    const detailKey = `${RST_ORDERS}/${t.id}`;
    if (s.cache[detailKey]?.body?.data) { change(s.cache[detailKey].body.data); touched.push(detailKey); }
    if (touched.length) saveCacheKeys(touched);
    const order = localRstOrder(s, t.id)?.body.data;
    if (status) rstSyncTable(s, order?.table?.id);
    return added ? { items: added, table: order?.table || null } : order || { id: t.id };
  }

  // The sale the server will make of a paid order: its total, and how many items are on it
  // (the discount and each charge are lines of their own, see OrderService::complete).
  function rstPaidFigures(order) {
    if (!order) return {};
    const dishes = (order.items || []).reduce((a, i) => a + Number(i.quantity || 0), 0);
    return { amount: order.total, item_count: dishes + (order.discount_amount > 0 ? 1 : 0) + (order.charge_lines || []).length };
  }

  // What Sync history calls a restaurant change
  function rstLabel(m, t, body, s) {
    const order = t.id === null ? null : localRstOrder(s, t.id)?.body.data;
    const table = order?.table || (rstSetup(s).tables || []).find(x => x.id === body?.table_id);
    const where = [order?.order_number, table?.name || order?.type_label || { takeaway: 'Takeaway', delivery: 'Delivery' }[body?.order_type]].filter(Boolean).join(' - ');
    const what  = t.create ? 'New restaurant order' : {
      items: 'Dishes added to order', complete: 'Restaurant order paid', delivery: 'Order delivery details', charges: 'Order service charge',
      status: body?.status === 'cancelled' ? 'Order cancelled' : `Order ${body?.status}`,
    }[t.rest.join('/')] || genericLabel(m, t, body);
    return where ? `${what}: ${where}` : what;
  }

  const rstSetup = s => s.cache[`${RST_ORDERS}/bootstrap`]?.body?.data || {};

  function rstOfflineItems(lines, s) {
    const setup  = rstSetup(s);
    const dishes = [...(setup.categories || []).flatMap(c => c.items || []), ...(setup.loose_items || [])];
    // An outsourced dish that skips the kitchen is served right away (OutsourceStockService::sell)
    const step   = id => (dishes.find(d => d.id === id)?.outsourced?.kitchen === false ? { no_kitchen: true, status: 'served' } : { no_kitchen: false, status: 'pending' });
    return (lines || []).map(l => {
      const dish   = dishes.find(d => d.id === l.menu_item_id);
      // A combo: the picked dishes, each its own line at no price (as on the server)
      const combo  = (dish?.combo_groups || []).map(g => {
        const id = (l.combo_picks || []).find(p => p.group_id === g.id)?.menu_item_id ?? (g.choices.length === 1 ? g.choices[0].menu_item_id : null);
        const c  = g.choices.find(x => x.menu_item_id === id);
        return c ? { group: g.name, name: c.name, price: Number(c.price) || 0, menu_item_id: c.menu_item_id } : null;
      }).filter(Boolean);
      if (combo.length) {
        const price = Math.round((Number(l.unit_price) + combo.reduce((a, o) => a + o.price, 0)) * 100) / 100;
        return {
          id: newTempId(), menu_item_id: l.menu_item_id, name: l.name, quantity: l.quantity, unit_price: price,
          line_total: Math.round(price * l.quantity * 100) / 100, notes: l.notes ?? null,
          options: combo.map(({ group, name, price }) => ({ group, name, price })),
          options_label: combo.map(o => o.name).join(', '), no_kitchen: false, status: combo.every(o => step(o.menu_item_id).no_kitchen) ? 'served' : 'pending', paid_quantity: 0,
          combo_items: combo.map(o => ({
            id: newTempId(), menu_item_id: o.menu_item_id, name: o.name, quantity: l.quantity, unit_price: 0, line_total: 0,
            notes: null, options: [], options_label: '', ...step(o.menu_item_id), paid_quantity: 0,
          })),
        };
      }
      const groups  = dish?.option_groups || [];
      const options = groups.flatMap(g => (g.options || []).filter(o => (l.option_ids || []).includes(o.id))
        .map(o => ({ group: g.name, name: o.name, price: Number(o.price) || 0 })));
      const price = Math.round((Number(l.unit_price) + options.reduce((a, o) => a + o.price, 0)) * 100) / 100;
      return {
        id: newTempId(), menu_item_id: l.menu_item_id ?? null, name: l.name, quantity: l.quantity, unit_price: price,
        line_total: Math.round(price * l.quantity * 100) / 100, notes: l.notes ?? null, options,
        options_label: options.map(o => o.name).join(', '), ...step(l.menu_item_id), paid_quantity: 0,
      };
    });
  }

  function rstTaxLine(t, base) {
    const value = Number(t.value) || 0;
    return t.type === 'flat'
      ? { label: t.name, amount: base > 0 ? value : 0 }
      : { label: `${t.name} (${value}%)`, amount: Math.round(base * value) / 100 };
  }

  function rstOfflineTotals(order, s) {
    const r2  = v => Math.round(v * 100) / 100;
    const set = rstSetup(s).charges || {};
    const subtotal = r2(order.items.reduce((a, i) => a + i.line_total, 0));
    const pct      = Number(set.service_charge?.[order.order_type]) || 0;
    const d        = order.discount?.type && Number(order.discount.value) > 0 ? order.discount : null;
    const discount = !d ? 0 : d.type === 'percent' ? r2(subtotal * Math.min(100, Number(d.value)) / 100) : Math.min(subtotal, r2(d.value));
    const base     = r2(subtotal - discount);
    const service  = order.service_charge_waived ? 0 : r2(base * pct / 100);
    const fee      = Number(order.delivery_fee) || 0;
    const taxes    = (set.tax_lines || []).map(t => rstTaxLine(t, r2(base + service)));
    const tax      = r2(taxes.reduce((a, l) => a + l.amount, 0));
    const total    = r2(base + service + tax + fee);
    return {
      subtotal, discount_amount: discount,
      ...(d ? { discount_type: d.type, discount_value: Number(d.value), discount_reason: d.reason, discount_label: `Discount${d.type === 'percent' ? ` (${Number(d.value)}%)` : ''} - ${d.reason}` } : {}), service_charge_percent: pct, service_charge: service, tax_amount: tax, delivery_fee: fee, total,
      charge_lines: [...(service ? [{ label: `Service charge (${pct}%)`, amount: service }] : []), ...taxes.filter(l => l.amount), ...(fee ? [{ label: 'Delivery fee', amount: fee }] : [])],
      paid_amount: 0, balance: total, parts_paid: 0, split_mode: null,
    };
  }

  function rstOrderExtras(body, s) {
    const items = rstOfflineItems(body.items, s);
    const table = (rstSetup(s).tables || []).find(t => t.id === body.table_id);
    const row = {
      ...(items.length && items.every(i => i.status === 'served') ? { status: 'served', status_color: '#22c55e' } : { status: 'pending', status_color: '#f59e0b' }), order_number: '', bill_order_id: body.bill_order_id ?? null,
      type_label: body.order_type === 'delivery' && body.delivery_service && body.delivery_service !== 'own' ? `Delivery - ${body.delivery_service_name}`
        : { dine_in: 'Dine In', takeaway: 'Takeaway', delivery: 'Delivery', room_service: 'Room Service' }[body.order_type] || '',
      table: table ? { id: table.id, name: table.name } : null, items,
      offline_at: Date.now(), created_at: new Date().toISOString(),
    };
    return { row: { ...row, ...rstOfflineTotals({ ...body, items }, s) }, detail: {} };
  }

  // Records added offline that a screen shows in full straight away — an
  // invoice printed after an offline sale: the fields the server works out
  // (ModulesSalesServicesInvoiceService::recalculateTotals). Its number is
  // the offline sale's until the server gives it a real one on upload.
  function offlineRecordExtras(collection, body, s) {
    if (collection === JOBS) return jobCreateExtras(body, s);
    if (collection === SVC_REQ) return serviceRequestExtras(body, s);
    if (collection === RST_ORDERS) return rstOrderExtras(body, s);
    if (collection !== '/invoices') return { row: {}, detail: {} };
    const r2 = v => Math.round(v * 100) / 100;
    const items = (body.items || []).map((i, idx) => {
      const quantity = Number(i.quantity) || 0;
      const unitPrice = Number(i.unit_price) || 0;
      return {
        id: -(idx + 1), product_id: i.product_id ?? null, item_type: i.item_type || 'custom', is_subscription: false,
        description: i.description || '', quantity, unit_price: unitPrice,
        discount_type: 'pct', discount_value: 0, tax_pct: 0, tax_type: 'pct', line_total: r2(quantity * unitPrice),
      };
    });
    const subtotal = r2(items.reduce((a, i) => a + i.line_total, 0));
    const discount = Number(body.discount_amount) || 0;
    const tax = Number(body.tax_amount) || 0;
    const customer = body.customer_id != null ? s.customers.items.find(c => String(c.id) === String(body.customer_id)) : null;
    return {
      row: {
        invoice_number: body.invoice_number || body.reference || 'Waiting to upload', status: 'draft', status_label: 'Draft',
        customer_name: customer?.name ?? null, reference: body.reference ?? null, issue_date: body.issue_date ?? null,
        due_date: body.due_date ?? null, is_overdue: false, total: r2(Math.max(0, subtotal - discount + tax)),
      },
      detail: {
        subtotal, discount_amount: r2(discount), tax_amount: r2(tax), notes: body.notes ?? null,
        customer_id: body.customer_id ?? null, is_editable: false, share_token: null, share_url: null, items,
      },
    };
  }

  function queueGeneric(m, p, body, s, key) {
    const t = parseTarget(m, splitPath(p)[0]);
    const tempId = t.create ? newTempId() : null;
    // Repair jobs: dated when they happened (cash drawer, history); a job taken
    // in offline gets the number printed on its ticket, kept by the server too.
    if (t.collection === JOBS) {
      body = { ...body, occurred_at: body.occurred_at || new Date().toISOString() };
      if (t.create) body.offline_ref = body.offline_ref || `OFF-JOB-${randomCode(6)}`;
    }
    addWrite(s, {
      id: key, kind: 'generic', method: m, path: p, body,
      temp_id: tempId, collection: t.collection,
      // Restaurant payments: what the order came to, for the cash drawer and today's summary
      ...(RST_PAID.test(splitPath(p)[0]) ? rstPaidFigures(localRstOrder(s, t.id)?.body.data) : {}),
      label: t.collection === JOBS && t.create ? `New job: ${body.offline_ref} · ${body.customer_name || body.title || ''}`
        : t.collection === RST_ORDERS ? rstLabel(m, t, body, s) : genericLabel(m, t, body),
    });
    const res = applyGenericEffect(m, t, body, s, tempId);
    // A new job is not ready to collect yet: keep it off the "ready" lists
    if (t.collection === JOBS && tempId != null) {
      const keys = Object.keys(s.cache).filter(k => splitPath(k)[0] === JOBS && ['ready', 'closed'].includes(splitPath(k)[1].get('status')));
      keys.forEach(k => {
        const found = findRows(s.cache[k].body);
        if (found) found.holder[found.key] = found.holder[found.key].filter(r => r.id !== tempId);
      });
      if (keys.length) saveCacheKeys(keys);
    }
    return res;
  }

  let lastTempId = 0;
  function newTempId() {
    let id = -Date.now();
    if (id >= lastTempId) id = lastTempId - 1;
    lastTempId = id;
    return id;
  }

  async function genericWrite(m, p, body, s) {
    const key = crypto.randomUUID();
    const r = resolveGeneric(p, body, tempIdMap(s.outbox, s.customers.id_map, s.meta), s.outbox, s.writes);
    if (r.error) return { status: 422, offline: true, body: { message: r.error } };
    if (!r.waitFor && st.online) {
      // Same key as a later upload: if this times out after the server saved
      // it, the upload gets that answer back instead of saving it twice.
      const res = await net(m, r.path, r.body, { timeout: 30000, idempotencyKey: key });
      if (!isUnreachable(res.status)) {
        setOnline(true);
        if (res.status < 300 && CATALOG_WRITES.test(splitPath(p)[0])) catalogChanged();
        return res;
      }
      setOnline(false);
    }
    return queueGeneric(m, p, body, s, key);
  }

  // A record added offline got its real id.
  function mapGeneric(box, item, realId) {
    if (!item.temp_id || realId == null) return;
    const meta = boxMeta(box);
    meta.generic_id_map = { ...(meta.generic_id_map || {}), [item.temp_id]: realId };
    if (!box.isCurrent) { writeJsonAtomic(path.join(box.dir, 'meta.json'), meta); return; }
    save('meta');
    const s = st.store;
    if (item.collection === CRM_SCOPE) return mapCrm(s, item.temp_id, realId);
    const touched = eachCachedList(s, item.collection, rows => {
      const r = rows.find(x => x.id === item.temp_id);
      if (!r) return false;
      r.id = realId;
      delete r.offline;
    });
    const oldKey = `${item.collection}/${item.temp_id}`;
    if (s.cache[oldKey]) {
      const hit = s.cache[oldKey];
      delete s.cache[oldKey];
      if (hit.body?.data) { hit.body.data.id = realId; delete hit.body.data.offline; }
      s.cache[`${item.collection}/${realId}`] = hit;
      touched.push(oldKey, `${item.collection}/${realId}`);
    }
    saveCacheKeys(touched);
  }

  // ── CRM ────────────────────────────────────────────────────────────────
  // Working leads carries on offline: adding and editing them, moving them
  // through the stages, follow-ups, tasks and messages. Each change below is
  // shown at once on the downloaded screens, with the answer the screen expects
  // from the server. Setup (stages, forms, permissions) and anything the server
  // must work out or send (quotations, the Marketing inbox, e-mail) stays online.
  const crmCopy = v => JSON.parse(JSON.stringify(v));
  const crmNow  = () => new Date().toISOString();
  const CRM_PIPELINE_KEY = /^\/crm\/projects\/-?\d+\/pipeline$/;
  const CRM_LEAD_FIELDS  = ['name', 'company', 'email', 'phone', 'source', 'source_id', 'score', 'division_id', 'notes', 'expected_close_date', 'product_interest_note'];

  function crmMe(s) {
    const user = s.cache['/auth/me']?.body?.data || globalGet('/auth/me')?.body?.data || {};
    return { id: user.id ?? null, name: user.name || 'You' };
  }

  const crmBoard = (s, projectId) => s.cache[`/crm/projects/${projectId}/pipeline`]?.body?.data || null;

  // A lead on a downloaded board: its card, column and board.
  function crmFindLead(s, leadId) {
    for (const [key, hit] of Object.entries(s.cache)) {
      if (!CRM_PIPELINE_KEY.test(key)) continue;
      for (const column of hit.body?.data?.columns || []) {
        const lead = (column.leads || []).find(l => String(l.id) === String(leadId));
        if (lead) return { key, board: hit.body.data, column, lead };
      }
    }
    return null;
  }

  function crmRecount(column) {
    column.leads_count = column.leads.length;
    column.value_total = column.leads.reduce((a, l) => a + Number(l.deal_value || 0), 0);
  }

  function crmAdjustWorkspace(s, leadId, name, delta) {
    const key = `/crm/leads/${leadId}/workspace`;
    const counts = s.cache[key]?.body?.data?.counts;
    if (!counts) return;
    counts[name] = Math.max(0, Number(counts[name] || 0) + delta);
    saveCacheKeys([key]);
  }

  function crmAdjustOpenTasks(s, delta) {
    const data = s.cache['/crm/overview']?.body?.data;
    if (!data || data.open_tasks == null) return;
    data.open_tasks = Math.max(0, Number(data.open_tasks) + delta);
    saveCacheKeys(['/crm/overview']);
  }

  function crmAdjustProjectLeads(s, projectId, delta) {
    const row = (s.cache['/crm/projects']?.body?.data || []).find(p => String(p.id) === String(projectId));
    if (!row) return;
    row.leads_count = Math.max(0, Number(row.leads_count || 0) + delta);
    saveCacheKeys(['/crm/projects']);
  }

  function crmMoveCard(s, hit, stageId, changes = {}) {
    const to = hit.board.columns.find(c => Number(c.id) === Number(stageId));
    if (to && to !== hit.column) {
      const now = crmNow();
      hit.column.leads = hit.column.leads.filter(l => l !== hit.lead);
      to.leads = [hit.lead, ...(to.leads || [])];
      Object.assign(hit.lead, { stage_id: to.id, stage_entered_at: now, updated_at: now, pending_move: null, closed_at: to.is_won || to.is_lost ? now : null });
      crmRecount(hit.column);
      hit.column = to;
    }
    Object.assign(hit.lead, changes);
    crmRecount(hit.column);
    saveCacheKeys([hit.key]);
  }

  // Goes to the stage, or asks for it when only the head may move leads there.
  function crmGoToStage(s, hit, stageId, changes = {}) {
    const to = hit.board.columns.find(c => Number(c.id) === Number(stageId));
    if (!to?.needs_approval || hit.lead.can?.approve) {
      crmMoveCard(s, hit, stageId, changes);
      return { to, pending: null };
    }
    const me = crmMe(s);
    const pending = { id: null, to_stage_id: to.id, to_stage_name: to.name, requested_by_name: me.name, requested_at: crmNow() };
    hit.lead.pending_move = pending;
    saveCacheKeys([hit.key]);
    return { to, pending };
  }

  function crmPatchLead(s, hit, body) {
    const lead = hit.lead;
    const estimate = lead.estimated_value;
    Object.assign(lead, pick(body, CRM_LEAD_FIELDS), { updated_at: crmNow() });
    if (body.custom_fields) lead.custom_fields = { ...(lead.custom_fields || {}), ...body.custom_fields };
    if (body.estimated_value !== undefined) {
      lead.estimated_value = body.estimated_value;
      // The card shows the estimate until a quotation is accepted.
      if (Number(lead.deal_value || 0) === Number(estimate || 0)) lead.deal_value = body.estimated_value === null ? null : Number(body.estimated_value);
    }
    if (Array.isArray(body.products)) {
      lead.product_items = body.products.map(p => {
        const card = s.catalog.products[p.product_id];
        const old = (lead.product_items || []).find(i => i.id === p.product_id);
        return { id: p.product_id, name: card?.name ?? old?.name ?? '', quantity: p.quantity ?? null, sku: card?.sku ?? old?.sku ?? null, unit_price: card?.unit_sell_price ?? old?.unit_price ?? null };
      });
    }
    if (body.assigned_to !== undefined) {
      lead.assigned_to = body.assigned_to;
      lead.assigned_to_name = (hit.board.assignable_users || []).find(u => u.id === body.assigned_to)?.name ?? null;
    }
    crmRecount(hit.column);
    saveCacheKeys([hit.key]);
  }

  function crmSetCloseStatus(s, leadId, status) {
    const key = `/crm/leads/${leadId}/close-options`;
    const data = s.cache[key]?.body?.data;
    if (!data) return;
    data.status = status;
    data.can = { ...data.can, win: status !== 'lost', lose: status === 'open', reopen: status !== 'open' };
    saveCacheKeys([key]);
  }

  // A sibling lead's copy of a screen: what a screen for a brand new lead looks like.
  function crmSample(s, screen) {
    const re = new RegExp(`^/crm/leads/\\d+/${screen}$`);
    const key = Object.keys(s.cache).find(k => re.test(k));
    return key ? crmCopy(s.cache[key].body) : null;
  }

  // The lead window of a lead added offline opens on empty tabs, ready to use.
  function crmSeedLead(s, leadId) {
    const keys = [];
    const put = (screen, body) => {
      const key = `/crm/leads/${leadId}/${screen}`;
      s.cache[key] = { at: Date.now(), body };
      keys.push(key);
    };
    for (const tab of ['timeline', 'messages', 'attachments', 'tasks', 'quotations', 'follow-ups', 'history']) {
      const meta = crmSample(s, tab)?.meta || {};
      put(tab, { data: [], meta: { ...meta, can_post: true, can_add: true, can_work: true, can_complete: true, can_delete: true } });
    }
    const workspace = crmSample(s, 'workspace')?.data;
    if (workspace) {
      put('workspace', { data: {
        ...workspace, lead_id: leadId, assignees: [], unread_types: {}, can_add_tasks: true, follow_ups_overdue: 0,
        can: { ...workspace.can, can_work: true, can_edit: true, can_move: true, can_close: true, can_contribute: true },
        counts: { messages: 0, files: 0, tasks: 0, follow_ups: 0 },
      } });
    }
    const close = crmSample(s, 'close-options')?.data;
    if (close) put('close-options', { data: { ...close, status: 'open', quotations: [], documents: [], can: { win: true, lose: true, reopen: false } } });
    saveCacheKeys(keys);
  }

  function crmNewLead(s, [projectId, formId], body, tempId) {
    const form = s.cache[`/crm/projects/${projectId}/forms/${formId}`]?.body?.data;
    const core = {}, customFields = {}, errors = {};
    let firstText = '';
    (form?.blocks || []).forEach((block, idx) => {
      if (block.type !== 'field') return;
      const field = String(block.field || '');
      const value = String(body[idx] ?? '').trim();
      if (block.required && !value) errors[idx] = [`${block.label || field} is required.`];
      if (field.startsWith('custom:')) { if (value) customFields[field.slice(7)] = value; }
      else core[field] = value || null;
      firstText = firstText || value;
    });
    if (Object.keys(errors).length) return { status: 422, message: Object.values(errors)[0][0], extra: { errors } };

    // Same fallbacks as LeadFormService::submit().
    const name = core.name || firstText || 'Website inquiry';
    const label = `New lead: ${name}`;
    const board = crmBoard(s, projectId);
    crmSeedLead(s, tempId);
    if (!board) return { label, data: { id: tempId, name, project_id: projectId }, extra: { intake: null } };

    const stageId = form?.default_stage_id ?? board.default_form?.default_stage_id;
    const column = board.columns.find(c => Number(c.id) === Number(stageId))
      || board.columns.find(c => !c.is_won && !c.is_lost && !c.is_on_hold) || board.columns[0];
    const me = crmMe(s);
    const now = crmNow();
    const estimate = body.estimated_value ?? null;
    const lead = {
      id: tempId, project_id: projectId, department_id: board.project?.department_id ?? null, division_id: null, stage_id: column.id, form_id: formId,
      name, company: core.company ?? null, email: core.email ?? null, phone: core.phone ?? null, source: body.source || 'manual', source_id: null,
      estimated_value: estimate, score: null, expected_close_date: null, notes: null, product_interest_note: null, lost_reason_id: null, lost_reason: null,
      on_hold_from_stage_id: null, closed_at: null, assigned_to: null, created_by: me.id, created_at: now, updated_at: now, needs_review: false,
      review_reason: null, verified_at: null, forwarded_at: null, customer_id: null, converted_at: null, checklist_done: [], is_customer: false,
      custom_fields: customFields, created_by_name: me.name, assigned_to_name: null, assignee_list: [], product_items: [], follow_up: null,
      suggested_score: null, stage_entered_at: now, deal_value: estimate === null ? null : Number(estimate), pending_move: null, unread: null,
      // The server checks these again when the lead uploads.
      can: {
        edit: true, move: true, delete: true, assign: !!(board.assignable_users || []).length, approve: false,
        forward: false, contribute: true, convert: true, close: true, reopen: false,
      },
    };
    column.leads = [lead, ...(column.leads || [])];
    crmRecount(column);
    saveCacheKeys([`/crm/projects/${projectId}/pipeline`]);
    crmAdjustProjectLeads(s, projectId, 1);
    return { label, data: lead, extra: { intake: null } };
  }

  function crmEditLead(s, [leadId], body) {
    const hit = crmFindLead(s, leadId);
    const label = `Edit lead: ${body.name || hit?.lead.name || `#${leadId}`}`;
    if (!hit) return { label, data: { id: leadId, ...primitiveFields(body) } };
    crmPatchLead(s, hit, body);
    const stageId = Number(body.stage_id);
    if (!stageId || stageId === Number(hit.column.id)) return { label, data: hit.lead };
    const { to, pending } = crmGoToStage(s, hit, stageId);
    if (!pending) return { label, data: hit.lead };
    return { label, data: hit.lead, message: `Saved on this PC. Moving to "${to.name}" needs approval - the head is asked once this uploads.`, extra: { pending_move: pending } };
  }

  // A lead still waiting to upload is simply taken back, with what was done to it.
  // Uploading then deleting could delete a real lead the new one turned out to match.
  function crmDropNewLead(s, leadId) {
    const create = s.writes.find(w => w.temp_id === leadId && w.status !== 'synced');
    if (!create) return false;
    s.writes = s.writes.filter(w => w !== create && !w.path.includes(`/${leadId}`) && !JSON.stringify(w.body ?? null).includes(String(leadId)));
    save('writes');
    emit();
    return true;
  }

  function crmDeleteLead(s, [leadId]) {
    const hit = crmFindLead(s, leadId);
    if (hit) {
      hit.column.leads = hit.column.leads.filter(l => l !== hit.lead);
      crmRecount(hit.column);
      saveCacheKeys([hit.key]);
      crmAdjustProjectLeads(s, hit.lead.project_id, -1);
    }
    const screens = Object.keys(s.cache).filter(k => k.startsWith(`/crm/leads/${leadId}/`));
    screens.forEach(k => delete s.cache[k]);
    saveCacheKeys(screens);
    const queue = !(isTempId(leadId) && crmDropNewLead(s, leadId));
    return { label: `Delete lead: ${hit?.lead.name || `#${leadId}`}`, queue };
  }

  function crmMoveLead(s, [leadId], body) {
    const hit = crmFindLead(s, leadId);
    if (!hit) return { label: `Move lead #${leadId}`, data: { id: leadId, stage_id: body.stage_id } };
    const changes = pick(body, ['lost_reason_id', 'lost_reason', 'expected_close_date']);
    if (body.estimated_value !== undefined) crmPatchLead(s, hit, { estimated_value: body.estimated_value });
    const { to, pending } = crmGoToStage(s, hit, body.stage_id, changes);
    const label = `Move lead: ${hit.lead.name} → ${to?.name || `stage #${body.stage_id}`}`;
    if (pending) return { label, status: 202, message: `Moving to "${to.name}" needs approval - the head is asked once this uploads.`, extra: { pending_move: pending } };
    return { label, data: hit.lead };
  }

  function crmHoldLead(s, [leadId]) {
    const hit = crmFindLead(s, leadId);
    const to = hit?.board.columns.find(c => c.is_on_hold);
    if (to) crmMoveCard(s, hit, to.id, { on_hold_from_stage_id: hit.column.id });
    return { label: `Put on hold: ${hit?.lead.name || `#${leadId}`}`, data: hit?.lead || { id: leadId } };
  }

  function crmResumeLead(s, [leadId]) {
    const hit = crmFindLead(s, leadId);
    if (hit?.lead.on_hold_from_stage_id) crmMoveCard(s, hit, hit.lead.on_hold_from_stage_id, { on_hold_from_stage_id: null });
    return { label: `Resume lead: ${hit?.lead.name || `#${leadId}`}`, data: hit?.lead || { id: leadId } };
  }

  function crmWonLead(s, [leadId]) {
    const hit = crmFindLead(s, leadId);
    const to = hit?.board.columns.find(c => c.is_won);
    if (to) crmMoveCard(s, hit, to.id, { is_customer: true });
    crmSetCloseStatus(s, leadId, 'won');
    const lead = hit?.lead || { id: leadId };
    return { label: `Lead won: ${lead.name || `#${leadId}`}`, data: { lead, customer: null, document: null, document_created: false, documents: [] } };
  }

  function crmLostLead(s, [leadId], body) {
    const hit = crmFindLead(s, leadId);
    const to = hit?.board.columns.find(c => c.is_lost);
    const reason = (hit?.board.lost_reasons || []).find(r => r.id === body.lost_reason_id);
    if (to) crmMoveCard(s, hit, to.id, { lost_reason_id: body.lost_reason_id, lost_reason: body.note || reason?.name || null, follow_up: null });
    crmSetCloseStatus(s, leadId, 'lost');
    const lead = hit?.lead || { id: leadId };
    return { label: `Lead lost: ${lead.name || `#${leadId}`}`, data: { lead } };
  }

  function crmReopenLead(s, [leadId]) {
    const hit = crmFindLead(s, leadId);
    const to = hit?.board.columns.find(c => !c.is_won && !c.is_lost && !c.is_on_hold);
    if (to) crmMoveCard(s, hit, to.id, { lost_reason_id: null, lost_reason: null });
    crmSetCloseStatus(s, leadId, 'open');
    const lead = hit?.lead || { id: leadId };
    return { label: `Reopen lead: ${lead.name || `#${leadId}`}`, data: { lead } };
  }

  function crmChecklist(s, [leadId], body) {
    const hit = crmFindLead(s, leadId);
    const done = new Set(hit?.lead.checklist_done || []);
    if (body.done) done.add(body.item); else done.delete(body.item);
    if (hit) { hit.lead.checklist_done = [...done]; saveCacheKeys([hit.key]); }
    return { label: `Checklist: ${body.item}`, data: { checklist_done: [...done] } };
  }

  function crmAssignees(s, [leadId], body) {
    const hit = crmFindLead(s, leadId);
    const workspaceKey = `/crm/leads/${leadId}/workspace`;
    const assigneesKey = `/crm/leads/${leadId}/assignees`;
    const workspace = s.cache[workspaceKey]?.body?.data;
    const cached = s.cache[assigneesKey]?.body?.data;
    const people = [...(cached?.assignable_users || []), ...(workspace?.assignable_users || []), ...(hit?.board.assignable_users || []), ...(hit?.lead.assignee_list || [])];
    const ids = (body.user_ids || []).map(Number);
    const primary = ids.includes(Number(body.primary_user_id)) ? Number(body.primary_user_id) : ids[0] ?? null;
    const now = crmNow();
    const assignees = ids.map(id => ({ id, name: people.find(u => Number(u.id) === id)?.name || `User #${id}`, is_primary: id === primary, assigned_at: now }));
    const touched = [];
    if (hit) {
      Object.assign(hit.lead, { assignee_list: assignees, assigned_to: primary, assigned_to_name: assignees.find(a => a.is_primary)?.name ?? null });
      touched.push(hit.key);
    }
    if (workspace) { workspace.assignees = assignees; touched.push(workspaceKey); }
    if (cached) { Object.assign(cached, { assignees, assigned_to: primary }); touched.push(assigneesKey); }
    saveCacheKeys(touched);
    return {
      label: `Assignees: ${hit?.lead.name || `#${leadId}`}`,
      data: { assignees, assigned_to: primary, status_key: null, stage_id: hit?.column.id ?? null, can_assign: true, assignable_users: people, history: cached?.history || [] },
    };
  }

  // ── CRM follow-ups ──
  // Every downloaded list: the lead tabs (no status: they hold all of them) and My / Team Follow-ups.
  function crmFollowUpLists(s) {
    const lists = [];
    for (const [key, hit] of Object.entries(s.cache)) {
      const tab = key.match(/^\/crm\/leads\/(-?\d+)\/follow-ups$/);
      if (tab) lists.push({ key, hit, leadId: Number(tab[1]) });
      else if (key.startsWith('/crm/follow-ups?')) {
        const params = splitPath(key)[1];
        lists.push({ key, hit, scope: params.get('scope'), status: params.get('status') });
      }
    }
    return lists.filter(l => Array.isArray(l.hit.body?.data));
  }

  function crmFindFollowUp(s, id) {
    for (const list of crmFollowUpLists(s)) {
      const row = list.hit.body.data.find(f => String(f.id) === String(id));
      if (row) return row;
    }
    return null;
  }

  const crmChoice = (s, kind, key) => crmFollowUpLists(s).map(l => l.hit.body.meta?.[kind] || []).flat().find(c => c.key === key)?.label ?? null;

  function crmFollowUpFits(list, row, me) {
    if (list.scope === 'mine' && row.user?.id !== me.id) return false;
    if (list.status === 'pending') return row.status === 'pending';
    if (list.status === 'overdue') return row.status === 'pending' && row.is_overdue;
    if (list.status === 'today')   return row.status === 'pending' && row.is_due_today;
    if (list.status === 'done')    return row.status === 'done';
    return true;
  }

  // Puts a new or changed follow-up on each list it now belongs to, and off the others.
  function crmPlaceFollowUp(s, row) {
    const me = crmMe(s);
    const lists = crmFollowUpLists(s);
    for (const list of lists) {
      const rows = list.hit.body.data;
      if (list.leadId !== undefined) {
        if (String(list.leadId) !== String(row.lead_id)) continue;
        const i = rows.findIndex(f => f.id === row.id);
        if (i >= 0) rows[i] = row; else rows.unshift(row);
      } else {
        const kept = rows.filter(f => f.id !== row.id);
        list.hit.body.data = crmFollowUpFits(list, row, me) ? [row, ...kept] : kept;
      }
    }
    const count = status => lists.find(l => l.scope === 'mine' && l.status === status)?.hit.body.data.length;
    for (const list of lists) {
      const counts = list.hit.body.meta?.counts;
      if (counts) Object.assign(counts, { mine_pending: count('pending') ?? counts.mine_pending, mine_overdue: count('overdue') ?? counts.mine_overdue });
    }
    saveCacheKeys(lists.map(l => l.key));
    crmSyncFollowUpBadge(s, row.lead_id);
  }

  // The card's follow-up badge and the lead window's count, from the lead's own list.
  function crmSyncFollowUpBadge(s, leadId) {
    const rows = s.cache[`/crm/leads/${leadId}/follow-ups`]?.body?.data;
    if (!rows) return;
    const pending = rows.filter(f => f.status === 'pending');
    const overdue = pending.filter(f => f.is_overdue).length;
    const hit = crmFindLead(s, leadId);
    if (hit) {
      hit.lead.follow_up = pending.length
        ? { next_due_at: pending.map(f => f.due_at).sort()[0], pending: pending.length, overdue }
        : null;
      saveCacheKeys([hit.key]);
    }
    const key = `/crm/leads/${leadId}/workspace`;
    const workspace = s.cache[key]?.body?.data;
    if (workspace?.counts) {
      workspace.counts.follow_ups = pending.length;
      workspace.follow_ups_overdue = overdue;
      saveCacheKeys([key]);
    }
  }

  function crmFollowUpRow(s, id, leadId, hit, user, fields) {
    const due = new Date(fields.due_at);
    const today = new Date();
    today.setHours(0, 0, 0, 0);
    return {
      id, lead_id: leadId, status: 'pending', done_at: null, cancelled_at: null,
      is_overdue: due < today, is_due_today: due.toDateString() === new Date().toDateString(),
      channel_label: crmChoice(s, 'channels', fields.channel), outcome: null, outcome_label: null, next_follow_up_at: null, user, quotation: null,
      lead: hit ? {
        id: leadId, name: hit.lead.name, company: hit.lead.company, phone: hit.lead.phone, project_id: hit.lead.project_id,
        project_name: hit.board.project?.name ?? null, stage_name: hit.column.name, stage_color: hit.column.color,
      } : null,
      can_log: true, ...fields,
    };
  }

  function crmNewFollowUp(s, [leadId], body, tempId) {
    const hit = crmFindLead(s, leadId);
    const meta = s.cache[`/crm/leads/${leadId}/follow-ups`]?.body?.meta;
    const me = crmMe(s);
    const userIds = [...new Set((body.user_ids || []).map(Number))];
    if (!userIds.length) userIds.push(body.user_id ?? meta?.default_user_id ?? me.id);
    const rows = userIds.map((userId, i) => {
      const person = [...(meta?.assignees || []), me].find(u => u.id === userId);
      // Only the first has an id the upload gives back, so the others wait for the refresh.
      return crmFollowUpRow(s, i === 0 ? tempId : newTempId(), leadId, hit, { id: userId, name: person?.name || `User #${userId}` }, {
        due_at: body.due_at, channel: body.channel ?? null, notes: body.notes ?? null, ...(i > 0 ? { can_log: false } : {}),
      });
    });
    rows.forEach(row => crmPlaceFollowUp(s, row));
    return { label: `Follow-up: ${hit?.lead.name || `#${leadId}`}`, data: rows.length > 1 ? rows : rows[0], message: SAVED_OFFLINE_MSG };
  }

  function crmLogFollowUp(s, [id], body) {
    const row = crmFindFollowUp(s, id);
    const label = `Follow-up logged${row?.lead?.name ? `: ${row.lead.name}` : ''}`;
    if (!row) return { label, data: { follow_up: { id }, next: null } };
    Object.assign(row, {
      status: 'done', done_at: crmNow(), outcome: body.outcome, outcome_label: crmChoice(s, 'outcomes', body.outcome),
      channel: body.channel ?? row.channel, channel_label: crmChoice(s, 'channels', body.channel ?? row.channel),
      notes: body.notes ?? row.notes, next_follow_up_at: body.next_follow_up_at ?? null, is_overdue: false, can_log: false,
    });
    crmPlaceFollowUp(s, row);
    let next = null;
    if (body.next_follow_up_at) {
      // The server plans this one itself on upload: shown, but nothing can be done to it until then.
      next = crmFollowUpRow(s, newTempId(), row.lead_id, crmFindLead(s, row.lead_id), row.user, {
        due_at: body.next_follow_up_at, channel: row.channel, notes: null, can_log: false,
      });
      if (!next.lead) next.lead = row.lead;
      crmPlaceFollowUp(s, next);
    }
    return { label, data: { follow_up: row, next } };
  }

  function crmCancelFollowUp(s, [id]) {
    const row = crmFindFollowUp(s, id);
    if (row) {
      Object.assign(row, { status: 'cancelled', cancelled_at: crmNow(), is_overdue: false, can_log: false });
      crmPlaceFollowUp(s, row);
    }
    return { label: `Follow-up cancelled${row?.lead?.name ? `: ${row.lead.name}` : ''}` };
  }

  // ── CRM tasks ──
  // Every downloaded list: the lead tabs (all of a lead's tasks) and the Tasks screen's filters.
  function crmTaskLists(s) {
    const lists = [];
    for (const [key, hit] of Object.entries(s.cache)) {
      const tab = key.match(/^\/crm\/leads\/(-?\d+)\/tasks$/);
      if (tab) lists.push({ key, hit, leadId: Number(tab[1]) });
      else if (key.startsWith('/crm/tasks?')) lists.push({ key, hit, filter: splitPath(key)[1].get('filter') });
    }
    return lists.filter(l => Array.isArray(l.hit.body?.data));
  }

  const crmTaskFits = (filter, row) => (row.status === 'completed' ? filter === 'completed' : filter === 'open' || (filter === 'overdue' && row.is_overdue));

  function crmNewTask(s, leadId, body, tempId) {
    const hit = leadId === null ? null : crmFindLead(s, leadId);
    const people = s.cache[`/crm/leads/${leadId}/workspace`]?.body?.data?.task_assignees || [];
    const row = {
      id: tempId, title: body.title, description: body.description ?? null, due_at: body.due_at ?? null, status: 'pending',
      is_overdue: !!body.due_at && new Date(body.due_at) < new Date(), assigned_to: body.assigned_to ?? null,
      assigned_to_name: people.find(u => u.id === body.assigned_to)?.name ?? null, completed_at: null,
      subject_type: null, subject_id: leadId, subject_label: hit?.lead.name ?? null,
    };
    const lists = crmTaskLists(s).filter(l => (l.leadId === undefined ? crmTaskFits(l.filter, row) : l.leadId === leadId));
    lists.forEach(l => l.hit.body.data.unshift({ ...row }));
    saveCacheKeys(lists.map(l => l.key));
    if (leadId !== null) crmAdjustWorkspace(s, leadId, 'tasks', 1);
    crmAdjustOpenTasks(s, 1);
    return { label: `New task: ${body.title}`, data: row, message: SAVED_OFFLINE_MSG };
  }

  function crmSetTask(s, id, status) {
    const lists = crmTaskLists(s);
    const found = lists.flatMap(l => l.hit.body.data).find(t => String(t.id) === String(id));
    if (!found) return null;
    const changed = found.status !== status;
    const done = status === 'completed';
    const row = {
      ...found, status, completed_at: done ? crmNow() : null,
      is_overdue: !done && !!found.due_at && new Date(found.due_at) < new Date(),
    };
    for (const list of lists) {
      const rows = list.hit.body.data;
      const i = rows.findIndex(t => String(t.id) === String(id));
      if (list.leadId !== undefined) {
        if (i < 0) continue;
        rows[i] = { ...rows[i], status: row.status, completed_at: row.completed_at, is_overdue: row.is_overdue };
        if (changed) crmAdjustWorkspace(s, list.leadId, 'tasks', done ? -1 : 1);
      } else {
        const kept = rows.filter(t => String(t.id) !== String(id));
        list.hit.body.data = crmTaskFits(list.filter, row) ? [row, ...kept] : kept;
      }
    }
    saveCacheKeys(lists.map(l => l.key));
    if (changed) crmAdjustOpenTasks(s, done ? -1 : 1);
    return row;
  }

  function crmDeleteTask(s, [id]) {
    const lists = crmTaskLists(s);
    const found = lists.flatMap(l => l.hit.body.data).find(t => String(t.id) === String(id));
    for (const list of lists) {
      const rows = list.hit.body.data;
      list.hit.body.data = rows.filter(t => String(t.id) !== String(id));
      if (found?.status === 'pending' && list.leadId !== undefined && list.hit.body.data.length !== rows.length) crmAdjustWorkspace(s, list.leadId, 'tasks', -1);
    }
    saveCacheKeys(lists.map(l => l.key));
    if (found?.status === 'pending') crmAdjustOpenTasks(s, -1);
    return { label: `Delete task: ${found?.title || `#${id}`}` };
  }

  // ── CRM messages ──
  function crmNewMessage(s, [leadId], body, tempId) {
    if ((body.attachment_ids || []).length) return { status: 422, message: 'Sharing files in a message needs internet. Send the text on its own, or try again when you are back online.' };
    const key = `/crm/leads/${leadId}/messages`;
    const row = {
      id: tempId, parent_id: body.parent_id ?? null, body: body.body ?? null, mentions: body.mentions || [], attachments: [],
      user: crmMe(s), created_at: crmNow(), edited_at: null, can_edit: true, can_delete: true,
    };
    const rows = s.cache[key]?.body?.data;
    if (Array.isArray(rows)) { rows.push(row); saveCacheKeys([key]); }
    crmAdjustWorkspace(s, leadId, 'messages', 1);
    return { label: `Lead message: ${String(body.body || '').slice(0, 40)}`, data: row, message: SAVED_OFFLINE_MSG };
  }

  function crmEditMessage(s, [leadId, id], body) {
    const key = `/crm/leads/${leadId}/messages`;
    const row = (s.cache[key]?.body?.data || []).find(x => String(x.id) === String(id));
    if (row) {
      Object.assign(row, { body: body.body, mentions: body.mentions || [], edited_at: crmNow() });
      saveCacheKeys([key]);
    }
    return { label: 'Edit lead message', data: row || { id, body: body.body } };
  }

  function crmDeleteMessage(s, [leadId, id]) {
    const key = `/crm/leads/${leadId}/messages`;
    const hit = s.cache[key];
    if (Array.isArray(hit?.body?.data)) {
      const before = hit.body.data.length;
      // Replies go with the message, as on the server.
      hit.body.data = hit.body.data.filter(x => String(x.id) !== String(id) && String(x.parent_id) !== String(id));
      crmAdjustWorkspace(s, leadId, 'messages', hit.body.data.length - before);
      saveCacheKeys([key]);
    }
    return { label: 'Delete lead message' };
  }

  // What can be done offline; every other /crm write needs the server.
  const CRM_LEAD_PATH = '^/crm/leads/(-?\\d+)';
  const crmLeadRoute = rest => new RegExp(`${CRM_LEAD_PATH}${rest}$`);
  const CRM_ACTIONS = [
    { method: 'POST',   re: /^\/crm\/projects\/(-?\d+)\/forms\/(-?\d+)\/submit-lead$/, create: true, apply: crmNewLead },
    { method: 'PUT',    re: crmLeadRoute(''), apply: crmEditLead },
    { method: 'DELETE', re: crmLeadRoute(''), apply: crmDeleteLead },
    { method: 'POST',   re: crmLeadRoute('/move-stage'), apply: crmMoveLead },
    { method: 'POST',   re: crmLeadRoute('/hold'),       apply: crmHoldLead },
    { method: 'POST',   re: crmLeadRoute('/resume'),     apply: crmResumeLead },
    { method: 'POST',   re: crmLeadRoute('/won'),        apply: crmWonLead },
    { method: 'POST',   re: crmLeadRoute('/lost'),       apply: crmLostLead },
    { method: 'POST',   re: crmLeadRoute('/reopen'),     apply: crmReopenLead },
    { method: 'POST',   re: crmLeadRoute('/checklist'),  apply: crmChecklist },
    { method: 'PUT',    re: crmLeadRoute('/assignees'),  apply: crmAssignees },
    // Read marks are not worth a place in the upload queue: the dot simply comes back until the next time online.
    { method: 'POST',   re: crmLeadRoute('/notifications/read'), apply: () => ({ queue: false, quiet: true }) },
    { method: 'POST',   re: crmLeadRoute('/follow-ups'), create: true, apply: crmNewFollowUp },
    { method: 'POST',   re: /^\/crm\/follow-ups\/(-?\d+)\/log$/,    apply: crmLogFollowUp },
    { method: 'POST',   re: /^\/crm\/follow-ups\/(-?\d+)\/cancel$/, apply: crmCancelFollowUp },
    { method: 'POST',   re: crmLeadRoute('/messages'), create: true, apply: crmNewMessage },
    { method: 'PUT',    re: crmLeadRoute('/messages/(-?\\d+)'), apply: crmEditMessage },
    { method: 'DELETE', re: crmLeadRoute('/messages/(-?\\d+)'), apply: crmDeleteMessage },
    { method: 'POST',   re: crmLeadRoute('/tasks'), create: true, apply: (s, [leadId], body, tempId) => crmNewTask(s, leadId, body, tempId) },
    { method: 'POST',   re: /^\/crm\/tasks$/,       create: true, apply: (s, ids, body, tempId) => crmNewTask(s, null, body, tempId) },
    { method: 'POST',   re: /^\/crm\/tasks\/(-?\d+)\/complete$/, apply: (s, [id]) => { const t = crmSetTask(s, id, 'completed'); return { label: `Task done: ${t?.title || `#${id}`}` }; } },
    { method: 'POST',   re: /^\/crm\/tasks\/(-?\d+)\/reopen$/,   apply: (s, [id]) => { const t = crmSetTask(s, id, 'pending');   return { label: `Task reopened: ${t?.title || `#${id}`}` }; } },
    { method: 'DELETE', re: /^\/crm\/tasks\/(-?\d+)$/, apply: crmDeleteTask },
  ];

  function crmAction(m, p) {
    const pathname = splitPath(p)[0];
    for (const action of CRM_ACTIONS) {
      const match = action.method === m && pathname.match(action.re);
      if (match) return { action, ids: match.slice(1).map(Number) };
    }
    return null;
  }

  function queueCrm({ action, ids }, m, p, body, s, key) {
    const tempId = action.create ? newTempId() : null;
    const out = action.apply(s, ids, body, tempId);
    const res = {
      status: out.status || (action.create ? 201 : 200),
      offline: !out.quiet,
      body: { message: out.message || SAVED_OFFLINE_MSG, data: out.data ?? null, ...out.extra },
    };
    if (res.status >= 300 || out.queue === false) return res;
    addWrite(s, { id: key, kind: 'generic', method: m, path: p, body, temp_id: tempId, collection: CRM_SCOPE, label: out.label });
    return res;
  }

  async function crmWrite(m, p, body, s) {
    const key = crypto.randomUUID();
    const r = resolveGeneric(p, body, tempIdMap(s.outbox, s.customers.id_map, s.meta), s.outbox, s.writes);
    if (r.error) return { status: 422, offline: true, body: { message: r.error } };
    const target = r.path || p;
    const known = crmAction(m, target);
    if (!r.waitFor && st.online) {
      // Same key as a later upload, so a timed-out request can't run twice.
      const res = await net(m, target, r.body, known ? { timeout: 30000, idempotencyKey: key } : { idempotencyKey: key });
      if (!isUnreachable(res.status)) {
        setOnline(true);
        return res;
      }
      setOnline(false);
    }
    if (known) return queueCrm(known, m, target, r.body || body, s, key);
    if (r.waitFor) return { status: 422, offline: true, body: { message: 'This lead has not uploaded yet. Try again once it has.' } };
    return offlineResponse();
  }

  // A record added offline got its real id: swap it everywhere on this PC, so
  // the lead keeps working until the refresh brings the server's copy.
  function mapCrm(s, tempId, realId) {
    const touched = [];
    for (const key of Object.keys(s.cache)) {
      if (!key.startsWith(`${CRM_SCOPE}/`)) continue;
      const hit = s.cache[key];
      hit.body = deepMap(hit.body, v => (v === tempId ? realId : v));
      touched.push(key);
      const newKey = key.split('/').map(seg => (seg === String(tempId) ? String(realId) : seg)).join('/');
      if (newKey === key) continue;
      delete s.cache[key];
      if (!s.cache[newKey]) s.cache[newKey] = hit;
      touched.push(newKey);
    }
    saveCacheKeys(touched);
  }

  // Screens downloaded for the CRM, in the order their lists become available.
  function crmBoardPaths(s) {
    return (s.cache['/crm/projects']?.body?.data || [])
      .filter(p => Number(p.id) > 0).slice(0, CRM_PROJECT_MAX)
      .flatMap(p => CRM_BOARD_SCREENS.map(screen => `/crm/projects/${p.id}/${screen}`));
  }

  // Open leads first, then by the latest change.
  function crmRecentLeads(s) {
    const leads = [];
    for (const [key, hit] of Object.entries(s.cache)) {
      if (!CRM_PIPELINE_KEY.test(key)) continue;
      for (const column of hit.body?.data?.columns || []) leads.push(...(column.leads || []).filter(l => l.id > 0));
    }
    return leads
      .sort((a, b) => !!a.closed_at - !!b.closed_at || String(b.updated_at).localeCompare(String(a.updated_at)))
      .slice(0, CRM_LEAD_WARM_MAX);
  }

  function crmRecordPaths(s, leads) {
    const paths = [];
    for (const [key, hit] of Object.entries(s.cache)) {
      const forms = key.match(/^\/crm\/projects\/(\d+)\/forms$/);
      if (forms) (hit.body?.data || []).forEach(f => paths.push(`/crm/projects/${forms[1]}/forms/${f.id}`));
    }
    const contacts = s.cache['/crm/contacts?q=']?.body?.data;
    (Array.isArray(contacts) ? contacts : []).slice(0, DETAIL_WARM_MAX).forEach(c => paths.push(`/crm/customers/${c.id}`));
    leads.forEach(l => CRM_LEAD_SCREENS.forEach(screen => paths.push(`/crm/leads/${l.id}/${screen}`)));
    return paths;
  }

  function crmQuotationPaths(s, leads) {
    return leads.flatMap(l => (s.cache[`/crm/leads/${l.id}/quotations`]?.body?.data || [])
      .slice(0, CRM_QUOTATION_WARM_MAX)
      .map(q => `/crm/leads/${l.id}/quotations/${q.id}`));
  }

  // ── Outbox upload ──────────────────────────────────────────────────────
  let outboxRun = null;
  function syncOutbox() {
    if (!outboxRun) outboxRun = runOutboxSync().finally(() => { outboxRun = null; });
    return outboxRun;
  }

  async function runOutboxSync() {
    if (!getConfig().token) return;
    st.syncingOutbox = true;
    emit();
    let uploaded = 0;
    const failedEvent = entry => logEvent('failed', `Not accepted: ${entry.label || entry.offline_ref} - ${entry.error}`, { ref: entry.client_uuid || entry.id, title: `Not accepted: ${entry.label || entry.offline_ref}`, detail: entry.error });

    // Uploads one queued item. Returns false when syncing must stop for now.
    async function upload(box, entry, method, p, body, idempotencyKey) {
      const res = await bgNet(method, p, body, { timeout: 60000, businessId: box.businessId, branchId: box.branchId, idempotencyKey });
      entry.attempts = (entry.attempts || 0) + 1;
      entry.last_attempt_at = new Date().toISOString();
      if (isUnreachable(res.status)) {
        setOnline(false);
        saveOutbox(box);
        return { stop: true };
      }
      st.online = true;
      if (res.status >= 200 && res.status < 300) {
        entry.status = 'synced';
        entry.synced_at = new Date().toISOString();
        entry.error = null;
        uploaded += 1;
        return { res };
      }
      // An offline change this user may not make: only that change fails.
      if (res.status === 403 && entry.kind === 'generic') {
        entry.status = 'failed';
        entry.error = res.body?.message || 'You do not have permission for this.';
        failedEvent(entry);
        return {};
      }
      if (res.status === 401 || res.status === 402 || res.status === 403) {
        // Signed out / subscription / permission — nothing to retry until the user acts.
        entry.error = res.body?.message || `Server refused the upload (${res.status}).`;
        st.lastError = entry.error;
        saveOutbox(box);
        return { stop: true };
      }
      if (res.status === 422 || res.status === 404) {
        entry.status = 'failed';
        entry.error = res.body?.message || 'The server rejected this.';
        failedEvent(entry);
        return {};
      }
      entry.error = res.body?.message || `Server error (${res.status}). Will retry.`;
      st.lastError = entry.error;
      saveOutbox(box);
      scheduleOutboxRetry();
      return { stop: true };
    }

    try {
      for (const box of allOutboxes()) {
        const cutoff = Date.now() - SYNCED_KEEP_MS;
        // Also drops writes queued before their path became online-only (e.g. an AI draft): never uploaded.
        const keep = e => (e.status !== 'synced' || new Date(e.synced_at).getTime() > cutoff)
          && !(e.kind === 'generic' && e.status === 'pending' && ONLINE_ONLY_WRITES.test(splitPath(String(e.path || ''))[0]));
        const before = box.outbox.length + box.writes.length;
        box.outbox = box.outbox.filter(keep);
        box.writes = box.writes.filter(keep);
        if (box.outbox.length + box.writes.length !== before) saveOutbox(box);

        // Everything in the order it happened: a customer before the sale to
        // them, a sale before its return, sales before the end-of-day settle.
        const queue = [
          ...box.writes.map(item => ({ type: 'write', item, at: item.created_at })),
          ...box.outbox.map(item => ({ type: 'sale', item, at: item.created_at })),
        ].sort((a, b) => String(a.at).localeCompare(String(b.at)));

        for (const { type, item } of queue) {
          if (item.status !== 'pending') continue;

          if (type === 'sale') {
            if (item.body?.pos_customer_id < 0) {
              const create = box.writes.find(w => w.temp_id === item.body.pos_customer_id);
              if (!create || create.status === 'failed') {
                item.status = 'failed';
                item.error = 'Its new customer could not upload.';
              } else {
                item.error = 'Waiting for its new customer to upload first.';
              }
              continue;
            }
            // A repair job taken in offline: its real id once uploaded (it was queued first)
            const tempJobs = (item.body?.items || []).filter(i => i.item_type === 'job' && i.job_order_id < 0);
            if (tempJobs.length) {
              const jobMap = boxMeta(box).generic_id_map || {};
              const waiting = tempJobs.filter(i => !jobMap[i.job_order_id]);
              if (waiting.length) {
                const create = box.writes.find(w => w.temp_id === waiting[0].job_order_id);
                if (!create || create.status === 'failed') {
                  item.status = 'failed';
                  item.error = 'A job on this sale could not upload.';
                } else {
                  item.error = 'Waiting for its job to upload first.';
                }
                continue;
              }
              item.body.items = item.body.items.map(i => (i.item_type === 'job' && jobMap[i.job_order_id] ? { ...i, job_order_id: jobMap[i.job_order_id] } : i));
              saveOutbox(box);
            }
            const newProduct = (item.body?.items || []).find(i => i.product_id < 0);
            if (newProduct) {
              const create = box.writes.find(w => w.temp_id === newProduct.product_id && w.kind === 'product_create');
              if (!create || create.status === 'failed') {
                item.status = 'failed';
                item.error = 'A new product on this sale could not upload.';
              } else {
                item.error = 'Waiting for its new product to upload first.';
              }
              continue;
            }
            const r = await upload(box, item, 'POST', '/online/checkout', item.body);
            if (r.stop) return;
            if (r.res) {
              const data = r.res.body?.data || {};
              item.sale_number = data.sale_number || null;
              item.server_id = data.id || null;
              // For returns made against the offline receipt (mapReturnItems)
              item.server_items = (data.items || []).map(i => ({ id: i.id, product_id: i.product_id, layer: i.product_stock_layer_id, quantity: i.quantity }));
              // Its service requests now exist on the server: download them on the next refresh.
              if (box.isCurrent && (item.body?.items || []).some(i => i.item_type === 'service')) st.refreshCollections.add(SVC_REQ);
            }
          } else {
            const resolved = item.kind === 'generic'
              ? resolveGeneric(item.path, item.body, tempIdMap(box.outbox, boxIdMap(box), boxMeta(box)), box.outbox, box.writes)
              : resolveRefs(box.outbox, boxIdMap(box), box.writes, item.kind, item.path, item.body);
            if (resolved.error) {
              item.status = 'failed';
              item.error = resolved.error;
              failedEvent(item);
            } else if (resolved.waitFor) {
              item.error = 'Waiting for its sale or customer to upload first.';
              continue;
            } else {
              // A restaurant payment counts on the day it was taken, not the day it uploads
              const sendBody = RST_PAID.test(splitPath(item.path)[0]) ? { ...resolved.body, occurred_at: item.created_at } : resolved.body;
              const r = await upload(box, item, item.method, resolved.path, sendBody, item.id);
              if (r.stop) return;
              if (r.res && item.kind === 'customer_create') mapCustomer(box, item.temp_id, r.res.body?.data?.id);
              if (r.res && item.kind === 'product_create') mapProduct(box, item.temp_id, r.res.body?.data?.id);
              if (r.res && item.kind === 'generic') {
                // Follow-ups planned for several people come back as a list; the first is the one kept on this PC.
                mapGeneric(box, item, r.res.body?.data?.id ?? r.res.body?.data?.[0]?.id ?? r.res.body?.id ?? null);
                // An installment plan comes back in full: the server's copy replaces this PC's at once.
                if (item.collection === INST && box.isCurrent && r.res.body?.data?.id) storePlan(st.store, r.res.body.data, item.temp_id ?? r.res.body.data.id);
                // Its screens come back from the server on the next refresh.
                if (box.isCurrent) st.refreshCollections.add(item.collection);
                // A lead that joined an existing one, or went to Marketing, leaves the board on that refresh.
                const intake = r.res.body?.intake;
                if (intake?.duplicate || intake?.routed_to_intake) logEvent('uploaded', r.res.body.message, { ref: item.id });
              }
            }
          }
          saveOutbox(box);
          emit();
        }
      }
      st.lastError = null;
    } finally {
      st.syncingOutbox = false;
      if (uploaded > 0) logEvent('uploaded', `Uploaded ${uploaded} item${uploaded === 1 ? '' : 's'} saved offline`, { count: uploaded });
      emit();
    }
    if (uploaded > 0) syncCatalog();
  }

  function scheduleOutboxRetry() {
    if (st.outboxTimer) return;
    st.outboxTimer = setTimeout(() => { st.outboxTimer = null; syncOutbox(); }, OUTBOX_RETRY_MS);
  }

  // Sales are keyed by client_uuid, queued changes by id.
  function findEntry(id) {
    for (const box of allOutboxes()) {
      const sale = box.outbox.find(e => e.client_uuid === id);
      if (sale) return { box, entry: sale, list: 'outbox' };
      const write = box.writes.find(w => w.id === id);
      if (write) return { box, entry: write, list: 'writes' };
    }
    return null;
  }

  function retryEntry(id) {
    const hit = findEntry(id);
    if (!hit || hit.entry.status === 'synced') return false;
    hit.entry.status = 'pending';
    hit.entry.error = null;
    saveOutbox(hit.box);
    logEvent('retry', `Retrying: ${hit.entry.label || hit.entry.offline_ref}`, { ref: id });
    emit();
    syncOutbox();
    return true;
  }

  function discardEntry(id) {
    const hit = findEntry(id);
    if (!hit || hit.entry.status === 'synced') return false;
    hit.box[hit.list] = hit.box[hit.list].filter(e => (hit.list === 'outbox' ? e.client_uuid : e.id) !== id);
    saveOutbox(hit.box);
    // Its screens still show the change made on this PC: take the server's again.
    if (hit.entry.kind === 'generic' && hit.box.isCurrent) st.refreshCollections.add(hit.entry.collection);
    logEvent('discarded', `Discarded: ${hit.entry.label || hit.entry.offline_ref}`);
    emit();
    return true;
  }

  function listOutbox() {
    const changes = allOutboxes().flatMap(box => box.writes.map(w => ({
      kind: w.kind,
      client_uuid: w.id,
      offline_ref: w.label,
      sold_at: w.created_at,
      status: w.status,
      error: w.error,
      attempts: w.attempts,
      business_id: box.businessId,
      method: w.method || null,
      path: w.path || null,
      created_at: w.created_at,
      last_attempt_at: w.last_attempt_at || null,
      synced_at: w.synced_at || null,
    })));
    return [...changes, ...allOutboxes().flatMap(box => box.outbox.map(e => ({
      kind: 'sale',
      client_uuid: e.client_uuid,
      offline_ref: e.offline_ref,
      sold_at: e.sold_at,
      status: e.status,
      error: e.error,
      attempts: e.attempts,
      sale_number: e.sale_number,
      total: e.receipt?.total ?? null,
      payment_method: e.body?.payment_method,
      item_count: (e.body?.items || []).length,
      business_id: e.business_id,
      receipt: e.receipt,
      method: 'POST',
      path: '/online/checkout',
      customer_name: e.receipt?.customer_name || null,
      created_at: e.created_at,
      last_attempt_at: e.last_attempt_at || null,
      synced_at: e.synced_at || null,
    })))].sort((a, b) => String(b.sold_at).localeCompare(String(a.sold_at)));
  }

  // ── Catalog download (products, customers, POS settings) ───────────────
  // A run already in progress is shared, so "Sync now" waits for it to finish.
  let catalogRun = null;
  function syncCatalog(opts) {
    if (!catalogRun) catalogRun = runCatalogSync(opts).finally(() => { catalogRun = null; });
    return catalogRun;
  }

  // POS settings/categories (one tiny bootstrap page) + only the products
  // whose fingerprint changed. Returns false when the connection dropped.
  async function syncProducts(s, full = false) {
    const boot = await bgNet('GET', '/online/bootstrap?q=&category=&page=1&per_page=1', null, { timeout: 60000 });
    if (isUnreachable(boot.status)) { setOnline(false); return false; }
    if (boot.status === 200) remember('/online/bootstrap', boot.body);

    // variants=group: main products are cached too, so the POS can group
    // variants under them (and pick one) while offline.
    const idx = await bgNet('GET', '/online/products/sync-index?variants=group', null, { timeout: 120000 });
    if (isUnreachable(idx.status)) { setOnline(false); return false; }
    if (idx.status !== 200) throw new Error(idx.body?.message || `sync-index failed (${idx.status})`);
    const { version, items = [] } = idx.body.data || {};
    if (full || version !== s.catalog.version) {
      s.catalog.fp = {};
      s.catalog.version = version;
    }
    const live = new Set(items.map(i => String(i.id)));
    for (const id of Object.keys(s.catalog.products)) {
      // Products added offline (negative ids) stay until they upload.
      if (!live.has(id) && Number(id) > 0) { delete s.catalog.products[id]; delete s.catalog.fp[id]; }
    }
    const changed = items.filter(i => s.catalog.fp[i.id] !== i.fp || !s.catalog.products[i.id]);
    st.productChanges = changed.length;
    st.catalogProgress = { step: 'products', done: 0, total: changed.length };
    emit();
    for (let k = 0; k < changed.length; k += BY_IDS_CHUNK) {
      const chunk = changed.slice(k, k + BY_IDS_CHUNK);
      const res = await bgNet('GET', `/online/products/by-ids?variants=group&ids=${chunk.map(i => i.id).join(',')}`, null, { timeout: 120000 });
      if (isUnreachable(res.status)) { save('catalog'); setOnline(false); return false; }
      if (res.status !== 200) throw new Error(res.body?.message || `by-ids failed (${res.status})`);
      const fps = Object.fromEntries(chunk.map(i => [i.id, i.fp]));
      for (const card of res.body.data || []) {
        s.catalog.products[card.id] = card;
        s.catalog.fp[card.id] = fps[card.id];
      }
      st.catalogProgress = { step: 'products', done: Math.min(k + BY_IDS_CHUNK, changed.length), total: changed.length };
      emit();
    }
    if (!(await syncSerials(s))) { save('catalog'); setOnline(false); return false; }
    s.catalog.synced_at = new Date().toISOString();
    save('catalog');
    return true;
  }

  // Quick product-only refresh (every few minutes, and soon after this PC
  // changes products or stock) — keeps the instant local search current.
  let productRun = null;
  let productSoonTimer = null;
  function syncProductsQuick() {
    const s = store();
    if (catalogRun || productRun || !s || !st.online || !getConfig().token) return catalogRun || productRun || Promise.resolve();
    productRun = syncProducts(s)
      .catch(err => console.error('[offline] product refresh', err.message))
      .finally(() => { productRun = null; st.catalogProgress = null; emit(); });
    return productRun;
  }
  function syncProductsSoon() {
    clearTimeout(productSoonTimer);
    productSoonTimer = setTimeout(() => { productSoonTimer = null; syncProductsQuick(); }, 3000);
  }

  async function runCatalogSync({ full = false } = {}) {
    const s = store();
    if (!s || !st.online || !getConfig().token) return;
    if (productRun) await productRun;
    st.syncingCatalog = true;
    st.catalogProgress = { step: 'products', done: 0, total: 0 };
    emit();
    try {
      if (!(await syncProducts(s, full))) return;

      // Customers (full list — they are small)
      st.catalogProgress = { step: 'customers', done: 0, total: 0 };
      emit();
      const customers = [];
      for (let page = 1, last = 1; page <= last; page += 1) {
        const res = await bgNet('GET', `/customers/offline-sync?page=${page}&per_page=500`, null, { timeout: 120000 });
        if (isUnreachable(res.status)) { setOnline(false); return; }
        if (res.status !== 200) throw new Error(res.body?.message || `customers failed (${res.status})`);
        customers.push(...(res.body.data || []));
        last = res.body.meta?.last_page || 1;
        st.catalogProgress = { step: 'customers', done: page, total: last };
        emit();
      }
      // Keep customers added offline that have not uploaded yet.
      const notUploaded = s.customers.items.filter(c => c.id < 0);
      s.customers = { synced_at: new Date().toISOString(), items: [...customers, ...notUploaded], id_map: s.customers.id_map || {} };
      save('customers');

      // POS screens — cached so they open offline, even right after a restart.
      st.catalogProgress = { step: 'screens', done: 0, total: WARM_PATHS.length };
      // Don't overwrite this PC's copy while its offline changes are still waiting to upload.
      const waiting = kinds => s.writes.some(w => kinds.includes(w.kind) && w.status !== 'synced');
      const salesWaiting = test => s.outbox.some(e => e.status !== 'synced' && test(e));
      const keepLocal = {
        '/online/settings':        () => waiting(['settings']),
        '/cash-drawer':            () => waiting(['cash_open', 'cash_withdraw']),
        '/eod':                    () => waiting(['eod']),
        '/gift-cards?q=&status=':  () => salesWaiting(e => e.body?.gift_card_code),
        '/coupons?q=&status=':     () => salesWaiting(e => e.body?.coupon_code),
      };
      // …nor the screens of a collection with offline changes waiting.
      // (A failed CRM change doesn't hold back every CRM screen: it stays in History to retry or discard.)
      const pendingCollections = s.writes
        // Nor does a failed installment change: other tills' payments must keep coming in
        // (a plan sold here that failed still shows from its own copy until discarded).
        // The same for restaurant orders: the kitchen must keep seeing the other tills' orders.
        .filter(w => w.kind === 'generic' && w.status !== 'synced' && !([CRM_SCOPE, INST, RST_ORDERS].includes(w.collection) && w.status === 'failed'))
        .map(w => w.collection);
      const under = (p, cols) => { const pn = splitPath(p)[0]; return cols.some(c => pn === c || pn.startsWith(`${c}/`)); };
      const refreshed = [...st.refreshCollections];
      // Fetches one screen; false once the connection is gone.
      let reachable = true;
      // Forget refused screens when the business, branch or signed-in user changes.
      const deniedKey = `${st.dirKey}|${getConfig().token || ''}`;
      if (st.denied.key !== deniedKey) st.denied = { key: deniedKey, paths: new Map() };
      const denied = st.denied.paths;
      const fetchScreen = async (p, maxAgeMs = 0) => {
        if (!reachable || under(p, pendingCollections)) return reachable;
        // A manual full refresh asks again, so a permission just granted shows up.
        if (!full && Date.now() - (denied.get(p) || 0) < DENIED_RETRY_MS) return true;
        const hit = s.cache[p];
        if (!full && maxAgeMs && hit && Date.now() - hit.at < maxAgeMs && !under(p, refreshed)) return true;
        const res = await bgNet('GET', p, null, { timeout: 30000 });
        if (isUnreachable(res.status)) { reachable = false; return false; }
        if (res.status === 403) denied.set(p, Date.now());
        else denied.delete(p);
        if (res.status === 200) remember(p, res.body);
        return true;
      };

      for (const p of WARM_PATHS) {
        if (keepLocal[p]?.()) continue;
        if (p.startsWith('/product-rentals') && waiting(['rental_return'])) continue;
        if (!(await fetchScreen(p))) break;
      }
      const recent = Array.isArray(s.cache['/sales?q=']?.body?.data) ? s.cache['/sales?q='].body.data.slice(0, WARM_SALE_DETAILS) : [];
      for (const row of recent) {
        if (!(row.id > 0) || waiting(['void', 'return', 'revert'])) break;
        if (!(await fetchScreen(`/sales/${row.id}`))) break;
      }

      // Every other tab: its lists, the screens this PC opened, recent records in full.
      const hasCrm = !!s.cache['/crm/projects'];
      const features = s.cache['/online/features']?.body?.data;
      const hasRst = Array.isArray(features) && features.includes('restaurant');
      const hasHotel = Array.isArray(features) && features.includes('hotel_management');
      const warmed = new Set([...WARM_PATHS, ...MODULE_WARM_PATHS, ...(hasCrm ? CRM_WARM_PATHS : []), ...RST_LIVE_PATHS, ...RST_WARM_PATHS]);
      const learned = Object.entries(s.cache)
        .filter(([k, v]) => v.used && Date.now() - v.used < LEARNED_KEEP_MS && !warmed.has(k) && learnable(k))
        .sort((a, b) => b[1].used - a[1].used)
        .slice(0, LEARNED_WARM_MAX)
        .map(([k]) => k);
      const runSteps = async (step, paths, maxAgeMs) => {
        st.catalogProgress = { step, done: 0, total: paths.length };
        emit();
        for (let i = 0; i < paths.length && reachable; i += 1) {
          await fetchScreen(paths[i], maxAgeMs);
          if (i % 10 === 9) { st.catalogProgress = { step, done: i + 1, total: paths.length }; emit(); }
        }
      };
      if (hasRst) {
        await runSteps('screens', RST_LIVE_PATHS, 0);
        await runSteps('screens', RST_WARM_PATHS, MODULE_WARM_MS);
      }
      if (hasHotel) {
        const today = localYmd(new Date());
        const yesterday = new Date();
        yesterday.setDate(yesterday.getDate() - 1);
        // The paths carry the date, so old days pile up: drop the ones older than 14 days
        const old = Object.keys(s.cache).filter(k => k.startsWith('/hotel/') && s.cache[k].at < Date.now() - LEARNED_KEEP_MS);
        old.forEach(k => { delete s.cache[k]; });
        if (old.length) saveCacheKeys(old);
        await runSteps('screens', hotelLivePaths(today, localYmd(yesterday)), 0);
        await runSteps('screens', hotelWarmPaths(today), MODULE_WARM_MS);
        const guests = s.cache[`/hotel/front-desk?today=${today}`]?.body?.data?.in_house || [];
        await runSteps('records', guests.slice(0, HOTEL_BILL_MAX).map(b => `/hotel/bookings/${b.id}/bill?today=${today}`), MODULE_WARM_MS);
      }
      await runSteps('screens', MODULE_WARM_PATHS, MODULE_WARM_MS);
      if (hasCrm) await runSteps('screens', [...CRM_WARM_PATHS, ...crmBoardPaths(s)], MODULE_WARM_MS);
      await runSteps('screens', learned, LEARNED_WARM_MS);
      // Records in full, now that their lists are in.
      const details = [];
      for (const list of DETAIL_WARM_LISTS) {
        const found = findRows(s.cache[list]?.body);
        const base = splitPath(list)[0];
        (found ? found.holder[found.key] : [])
          .filter(r => Number(r?.id) > 0).slice(0, DETAIL_WARM_MAX)
          .forEach(r => details.push(`${base}/${r.id}`));
      }
      await runSteps('records', details, DETAIL_WARM_MS);
      if (hasCrm) {
        const leads = crmRecentLeads(s);
        await runSteps('records', crmRecordPaths(s, leads), DETAIL_WARM_MS);
        await runSteps('records', crmQuotationPaths(s, leads), DETAIL_WARM_MS);
      }
      if (reachable) refreshed.forEach(c => st.refreshCollections.delete(c));
      flushCache();
      logEvent('downloaded', `Offline data refreshed - ${st.productChanges || 0} product${st.productChanges === 1 ? '' : 's'} updated, ${customers.length} customers, ${Object.keys(s.cache).length} screens`, {
        complete: reachable,
        title: 'Offline data refreshed',
        stats: { products: st.productChanges || 0, customers: customers.length, screens: Object.keys(s.cache).length },
      });
      st.lastError = null;
    } catch (err) {
      st.lastError = `Offline data refresh failed: ${err.message}`;
      logEvent('failed', st.lastError);
      console.error('[offline]', st.lastError);
    } finally {
      st.syncingCatalog = false;
      st.catalogProgress = null;
      emit();
    }
  }

  // How long a screen waits before falling back to this PC's copy. A dead or
  // half-dead connection must never leave a spinner up for minutes.
  const LONG_GETS = /export|report|backup|download|statement|pdf/i;

  // Screens worth refreshing in the background once the user has opened them:
  // not files, not one-off codes, not ids made on this PC, and not the
  // product grid / customer list (those come from the full local copies).
  function learnable(p) {
    const pathname = splitPath(p)[0];
    if (/export|backup|download|pdf|generate-code|next-ref/i.test(pathname) || /\/-\d+(\/|$)/.test(pathname)) return false;
    if (/^\/(online\/bootstrap|online\/products|customers)$/.test(pathname) || pathname.startsWith('/online/products/sku/')) return false;
    // The hotel has its own list above; only the reports somebody opened are added to it.
    if (pathname.startsWith('/hotel/') && !pathname.startsWith('/hotel/reports/')) return false;
    // POS screens changed by offline sales / returns are refreshed by their own rules above.
    if (/^\/(sales\/\d+|product-rentals|gift-cards|coupons|cash-drawer|eod)(\/|$)/.test(pathname)) return false;
    return !USER_PATHS.includes(p);
  }
  function getTimeout(pathname) {
    if (!st.online) return 4000; // already offline: just a quick "is it back?" try
    if (/^\/(online\/bootstrap|online\/products(\/sku\/.*)?|customers)$/.test(pathname)) return 15000;
    return LONG_GETS.test(pathname) ? 120000 : 30000;
  }

  // ── Entry point for every renderer API call ────────────────────────────
  // Counted while in flight so background work waits (bgNet).
  // opts.idempotencyKey: the screen's own key for an online-only write (hotel actions)
  async function handle(method, p, body, opts = {}) {
    st.userInFlight += 1;
    try {
      return await handleRequest(method, p, body, opts);
    } finally {
      st.userInFlight -= 1;
    }
  }

  async function handleRequest(method, p, body, opts = {}) {
    const m = String(method || 'GET').toUpperCase();
    const [pathname] = splitPath(p);

    if (m === 'POST' && pathname === '/online/checkout') return checkout(body || {});
    if (m === 'POST' && (pathname === '/auth/token' || pathname === '/cashier/login')) return login(pathname, body || {});
    if (m === 'POST' && pathname === '/verify-password') return verifyPassword(body || {});

    const s = store();
    if (s && (m === 'PATCH' || m === 'PUT') && pathname === '/online/settings') {
      const { res, queued } = await writeOrQueue(m, p, body, () => queueSettings(m, body || {}, s));
      if (!queued && res.status === 200) remember('/online/settings', res.body);
      return res;
    }
    if (s && m === 'POST' && pathname === '/customers') {
      const { res, queued } = await writeOrQueue(m, p, body, () => queueCustomerCreate(body, s));
      if (!queued && (res.status === 200 || res.status === 201) && res.body?.data?.id) {
        s.customers.items.push(res.body.data);
        save('customers');
      }
      return res;
    }
    if (s && m === 'POST' && pathname === '/online/products') {
      const { res, queued } = await writeOrQueue(m, p, body, () => queueProductCreate(body || {}, s));
      if (!queued && res.status < 300) catalogChanged();
      return res;
    }
    if (s && m === 'POST' && pathname === '/customers/import/preview') {
      return (await writeOrQueue(m, p, body, () => customerImportResponse(customerImportPlan(s, body?.rows, body?.duplicates || 'skip'), true))).res;
    }
    if (s && m === 'POST' && pathname === '/customers/import') {
      return (await writeOrQueue(m, p, body, () => queueCustomerImport(body || {}, s))).res;
    }
    const customerEdit = pathname.match(/^\/customers\/(-?\d+)$/);
    if (s && m === 'PATCH' && customerEdit) {
      let id = Number(customerEdit[1]);
      if (id < 0) {
        // Created offline: edit the queued copy, or the real one once uploaded.
        if (!s.customers.id_map?.[id]) return queueCustomerUpdate(id, body, s);
        id = s.customers.id_map[id];
      }
      const { res, queued } = await writeOrQueue(m, `/customers/${id}`, body, () => queueCustomerUpdate(id, body, s));
      if (!queued && res.status === 200 && res.body?.data) {
        const i = s.customers.items.findIndex(c => c.id === id);
        if (i >= 0) { s.customers.items[i] = { ...s.customers.items[i], ...res.body.data }; save('customers'); }
      }
      return res;
    }

    const action = s && matchAction(m, pathname);
    if (action) return performAction(action, m, p, body || {}, s);

    if (m === 'GET') {
      // Customers created offline only exist on this PC until they upload.
      if (/^\/customers\/-\d+/.test(pathname)) return localGet(p) || { status: 404, offline: true, body: { message: 'This customer was added offline and has not uploaded yet.' } };
      // Sales made offline: answered here until uploaded, then by their server id.
      const localSaleId = pathname.match(/^\/sales\/(-\d+)$/);
      if (s && localSaleId) {
        const e = s.outbox.find(x => x.local_id === Number(localSaleId[1]));
        if (!(e?.status === 'synced' && e.server_id && st.online)) return localGet(p);
        p = `/sales/${e.server_id}`;
      }
      // Any other record added offline: this PC's copy until it uploads, then its real id.
      if (s && TEMP_ID_IN_PATH.test(p)) {
        const map = tempIdMap(s.outbox, s.customers.id_map, s.meta);
        const real = p.replace(new RegExp(TEMP_ID_IN_PATH.source, 'g'), seg => (map[seg.slice(1)] != null ? `/${map[seg.slice(1)]}` : seg));
        if (!st.online || TEMP_ID_IN_PATH.test(real)) {
          return localGet(p) || { status: 404, offline: true, body: { message: 'This was added offline and has not uploaded yet.' } };
        }
        p = real;
      }
      // Product grid / search / barcode: answered from this PC's catalog even
      // while online — instant, instead of a server round trip per keystroke.
      if (s && st.online && localFirst(s, pathname, splitPath(p)[1])) {
        const local = localGet(p);
        if (local && local.status === 200) return { ...local, offline: false, fromLocalCatalog: true };
      }
      // Known offline: answer from disk at once instead of waiting on a dead connection.
      if (!st.online) {
        const local = localGet(p);
        if (local) return local;
      }
      const res = await net(m, p, body, { timeout: getTimeout(pathname) });
      if (isUnreachable(res.status)) {
        setOnline(false);
        return localGet(p) || offlineResponse(res.body);
      }
      setOnline(true);
      if (res.status === 200 && !/generate-code$/.test(pathname)) remember(p, res.body, true);
      return s && res.status === 200 ? withOfflineServiceRequests(s, p, withOfflineSales(s, p, res)) : res;
    }

    if (s && pathname.startsWith(`${CRM_SCOPE}/`)) return crmWrite(m, p, body || {}, s);
    if (s && m === 'POST' && (pathname === INST || INST_PAY.test(pathname))) return installmentWrite(m, p, body || {}, s);
    if (s && (pathname === FORMS || pathname.startsWith(`${FORMS}/`))) return formWrite(m, p, body || {}, s);
    // Room service: the server checks that the guest is still in the room
    const roomService = pathname === '/restaurant/orders' && body?.order_type === 'room_service';
    // Part of a split bill: the server works out what is left. Not in ONLINE_ONLY_WRITES, which
    // would also throw away parts an older version of the app still has waiting to upload.
    const payPart = pathname === '/restaurant/orders/pay-part';
    if (s && !roomService && !payPart && !ONLINE_ONLY_WRITES.test(pathname)) return genericWrite(m, p, body || {}, s);

    const res = await net(m, p, body, opts.idempotencyKey ? { idempotencyKey: opts.idempotencyKey } : {});
    if (isUnreachable(res.status)) {
      // The server answered 502/503/504 itself (e.g. its AI service is out of credits):
      // still online - pass the answer on instead of switching the whole app offline.
      if (res.status !== 0 && !(await serverUnreachable())) {
        setOnline(true);
        return res;
      }
      setOnline(false);
      return offlineResponse(res.body);
    }
    setOnline(true);
    if (res.status < 300 && CATALOG_WRITES.test(pathname)) catalogChanged();
    return res;
  }

  // Writes that change product cards (price, stock, categories, discounts…).
  const CATALOG_WRITES = /^\/(online\/products|online\/barcodes|grns|purchase-orders|stock-transfers|stock-audits|categories|brands|discounts|sale-campaigns|units)(\/|$)/;
  // Right after this PC changes products, the grid reads from the server for
  // a moment (so the change shows at once) while the local copy catches up.
  const SERVER_FIRST_MS = 20000;
  function catalogChanged() {
    st.serverFirstUntil = Date.now() + SERVER_FIRST_MS;
    syncProductsSoon();
  }

  function localFirst(s, pathname, params) {
    if (Date.now() < (st.serverFirstUntil || 0)) return false;
    if (!s.catalog.synced_at || !s.meta.bootstrap || !Object.keys(s.catalog.products).length) return false;
    if (pathname === '/online/bootstrap') {
      // "Recent" ordering and brand filters need the server's sales/brand data.
      return !params.get('brand_id') && params.get('recent_sales') !== '1' && params.get('sort') !== 'recent_sales';
    }
    return pathname === '/online/products' || pathname.startsWith('/online/products/sku/');
  }

  function start() {
    st.catalogTimer = setInterval(() => {
      if (st.online) { syncOutbox().then(() => syncCatalog()); }
    }, CATALOG_REFRESH_MS);
    // Products (price / stock) refresh more often, so the instant local search stays current.
    st.productTimer = setInterval(() => { if (st.online) syncProductsQuick(); }, PRODUCT_REFRESH_MS);
    // First refresh once the app has finished opening (it waits for the user anyway).
    setTimeout(() => { syncOutbox().then(() => syncCatalog()); }, 20000);
  }

  function stop() {
    stopProbe();
    if (st.catalogTimer) clearInterval(st.catalogTimer);
    if (st.productTimer) clearInterval(st.productTimer);
    if (st.outboxTimer) clearTimeout(st.outboxTimer);
    flushCache();
    if (gst.timer) {
      clearTimeout(gst.timer);
      gst.timer = null;
      try {
        fs.mkdirSync(path.dirname(globalCacheFile()), { recursive: true });
        writeJsonAtomic(globalCacheFile(), globalCache());
      } catch (_) {}
    }
  }

  return {
    handle,
    start,
    stop,
    status,
    listOutbox,
    listEvents,
    retryEntry,
    discardEntry,
    syncNow: async ({ full = false } = {}) => {
      // A manual "Sync now" also re-checks connectivity right away.
      if (!st.online) {
        const res = await net('GET', '/auth/me', null, { timeout: 8000 });
        if (isUnreachable(res.status)) return status();
        st.online = true;
        logEvent('online', 'Internet is back');
        stopProbe();
      }
      await syncOutbox();
      await syncCatalog({ full });
      return status();
    },
  };
}

module.exports = { createOffline, MAX_OFFLINE_DAYS };
