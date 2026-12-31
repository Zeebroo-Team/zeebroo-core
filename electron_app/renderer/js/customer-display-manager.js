/*
 * Customer Display (POS ribbon → Configure → Customer Display).
 *
 * 1. The manager: a macOS-style window (same look as Business Profile) to
 *    - pick the monitor the display opens on, identify monitors, open / close it
 *    - pick the mode: normal (customer sees the cart) or self order (customer orders)
 *    - design the theme, the cart screen, the welcome / thank you / next customer
 *      screens (designed, or an uploaded picture) and the idle slideshow
 *      (photos and videos), with a live preview of the real display page
 * 2. The bridge: keeps the display window (customer-display.html) in step with
 *    the POS - the cart on every change, the thank-you screen after a sale - and
 *    turns orders placed on the self order screen into new POS sessions.
 * 3. Restaurant POS (same window and design): on its tab the display shows the
 *    open table or order with its kitchen steps and charges, thanks the guest
 *    when the bill is paid and calls takeaway orders once the kitchen has them
 *    ready (rstTick, every 5 s while the Restaurant POS tab is open).
 *
 * Server: GET / PUT /customer-display, POST /customer-display/media (Modules/Pos).
 * This PC only (desktop config `customer_display`): monitor, open on start, full screen.
 *
 * Uses globals from app.js / api.js: API, $, escHtml, toast, formatMoney, state,
 * activeTab, renderCart, renderPosTabBar, currencyPosition.
 */
(function () {
  'use strict';

  const MODAL_ID = 'cdm-modal';
  const E = window.electronAPI || {};

  // Used until the server answers (first start offline). Mirrors PosCustomerDisplayService::defaults().
  const DEFAULTS = {
    mode: 'normal',
    theme: { style: 'dark', accent: '#2563eb', show_logo: true, business_name: null, font_scale: 100, show_copyright: true, copyright_text: null },
    cart: { style: 'standard', layout: 'split', show_images: true, show_savings: true, side_media: true, header_text: 'Your order', footer_text: 'Thank you for shopping with us' },
    screens: {
      welcome: { enabled: true, design: 'template', template: 'classic', image_url: null, title: 'Welcome', message: 'We are happy to see you. Your items will show here.', bg_color: '#0f172a', text_color: '#ffffff', show_logo: true, in_slideshow: true, duration: 8 },
      thanks: { enabled: true, design: 'template', template: 'classic', image_url: null, title: 'Thank you!', message: 'Please come again.', bg_color: '#14532d', text_color: '#ffffff', show_logo: true, show_totals: true, duration: 6 },
      next: { enabled: true, design: 'template', template: 'classic', image_url: null, title: 'Next customer, please', message: 'This counter is ready for you.', bg_color: '#1e3a8a', text_color: '#ffffff', show_logo: true, duration: 5 },
      ready: { enabled: true, design: 'template', template: 'classic', image_url: null, title: 'Your order is ready', message: 'Please collect it at the counter.', bg_color: '#7c2d12', text_color: '#ffffff', show_logo: true, sound: true, for_takeaway: true, for_delivery: true, for_dine_in: true, duration: 10 },
    },
    slideshow: { enabled: true, interval: 8, transition: 'fade', mute: true, items: [] },
    idle: { template: 'fullscreen', overlay: 'none', title: 'Welcome', message: "Ask us about today's offers.", bg_color: '#0f172a', text_color: '#ffffff' },
    self_order: { title: 'Order here', start_text: 'Touch the screen to start your order', show_out_of_stock: false, ask_name: true, require_name: false, category_ids: [], placed_title: 'Order sent!', placed_message: 'Please pay at the counter. Show your order number to the cashier.', inactivity_reset: 90 },
    restaurant: { show_order_label: true, show_kitchen_status: true, show_charges: true },
  };
  const LOCAL_DEFAULTS = { display_id: null, auto_open: false, fullscreen: true };

  const C = {
    live: null,          // saved design (what the real display shows)
    work: null,          // working copy in the manager
    saved: '',           // JSON of `live` (dirty check)
    business: {},
    limits: { max_slides: 30, max_image_mb: 10, max_video_mb: 100 },
    local: { ...LOCAL_DEFAULTS },
    status: { open: false, displayId: null, displays: [] },
    media: {},           // web address -> copy on this PC
    loaded: false,
    loading: null,
    tab: 'monitor',
    preview: null,       // screen pinned in the preview (null = the tab's own)
    saving: false,
    flash: false,
    flashTimer: null,
    uploading: 0,
    cartTimer: null,
    testTimer: null,
    pendingSale: null,
    source: 'pos',       // whose cart the display shows: 'pos' or 'rst' (Restaurant POS)
    rstReady: new Map(), // bill or table key -> its dishes were all ready at the last check
    rstSeeded: false,    // first check done: bills already ready then are not called
  };

  const clone = o => JSON.parse(JSON.stringify(o));
  const esc = s => escHtml(String(s ?? ''));
  const merge = (base, over) => {
    const out = clone(base);
    Object.keys(over || {}).forEach(k => {
      out[k] = over[k] && typeof over[k] === 'object' && !Array.isArray(over[k]) && base[k] && typeof base[k] === 'object' && !Array.isArray(base[k])
        ? merge(base[k], over[k]) : clone(over[k]);
    });
    return out;
  };
  const firstError = (res, fallback) => {
    const errors = res?.body?.errors;
    const first = errors ? Object.values(errors)[0] : null;
    return (Array.isArray(first) ? first[0] : first) || res?.body?.message || fallback;
  };

  // ── Data ──────────────────────────────────────────────────────────────────
  function applyData(d) {
    C.live = merge(DEFAULTS, d?.settings || {});
    C.business = d?.business || C.business;
    C.limits = d?.limits || C.limits;
    C.saved = JSON.stringify(C.live);
    C.work = clone(C.live);
    C.loaded = true;
  }

  function fallbackBusiness() {
    return {
      name: state?._bizName || '',
      logo_url: null,
      currency: state?.currency || '',
      currency_position: typeof currencyPosition === 'function' ? currencyPosition() : 'after',
    };
  }

  async function load(force = false) {
    if (C.loaded && !force) return true;
    if (C.loading) return C.loading;
    C.loading = (async () => {
      const res = await API.customerDisplay().catch(() => ({ status: 0 }));
      if (res.status === 200 && res.body?.data) {
        applyData(res.body.data);
      } else if (!C.loaded) {
        applyData({ settings: {}, business: fallbackBusiness() });
        C.loaded = false; // try the server again next time
      }
      C.loading = null;
      return res.status === 200;
    })();
    return C.loading;
  }

  async function loadLocal() {
    try {
      const cfg = await E.getConfig?.();
      C.local = { ...LOCAL_DEFAULTS, ...(cfg?.customer_display || {}) };
    } catch (_) { /* defaults */ }
  }

  async function saveLocal(patch) {
    C.local = { ...C.local, ...patch };
    try { await E.setConfig?.({ customer_display: C.local }); } catch (_) { /* kept in memory */ }
  }

  async function refreshStatus() {
    try { C.status = (await E.cdStatus?.()) || C.status; } catch (_) { /* keep */ }
    syncRibbon();
    return C.status;
  }

  function mediaUrls(s = C.live) {
    if (!s) return [];
    const urls = (s.slideshow?.items || []).map(i => i.url);
    Object.values(s.screens || {}).forEach(sc => { if (sc.image_url) urls.push(sc.image_url); });
    if (C.business.logo_url) urls.push(C.business.logo_url);
    return urls.filter(Boolean);
  }

  // Copies the pictures and videos to this PC, then tells the display where they are
  async function cacheMedia() {
    if (!E.cdCacheMedia) return;
    try {
      C.media = (await E.cdCacheMedia(mediaUrls())) || {};
      if (C.status.open) sendConfig();
    } catch (_) { /* played from the web */ }
  }

  // ── Bridge: POS -> display ────────────────────────────────────────────────
  function send(msg) {
    if (C.status.open && E.cdSend) E.cdSend(msg);
  }

  function sendConfig() {
    if (!C.live) return;
    send({ type: 'config', settings: C.live, business: C.business, media: C.media });
  }

  const productImages = new Map();
  function imageFor(item) {
    if (item.image_url) return item.image_url;
    if (productImages.has(item.id)) return productImages.get(item.id);
    const p = (state?.products || []).find(x => x.id === item.id);
    if (p?.image_url) productImages.set(item.id, p.image_url);
    return p?.image_url || null;
  }

  function cartSnapshot(tab = typeof activeTab === 'function' ? activeTab() : null) {
    const cart = tab?.cart || [];
    const items = cart.map(i => ({
      key: String(i._key ?? i.id),
      name: i.name,
      qty: Number(i.qty) || 0,
      price: Number(i.price) || 0,
      base: Number(i._basePrice ?? i.price) || 0,
      image: imageFor(i),
      variant: i.variant_label || null,
    }));
    const subtotal = items.reduce((s, i) => s + i.base * i.qty, 0);
    const total = items.reduce((s, i) => s + i.price * i.qty, 0);
    return {
      items,
      count: items.reduce((s, i) => s + i.qty, 0),
      subtotal,
      discount: Math.max(0, subtotal - total),
      total,
      customer: tab?._customer?.name || null,
    };
  }

  // ── Restaurant POS bill (globals from app.js: _rstPos, _rst, _rstPos* helpers) ──
  const rstLoaded = () => typeof _rstPos !== 'undefined' && typeof _rstPosBillFigures === 'function';
  const rstImages = new Map();
  function rstImage(i) {
    const key = i.productId ? `p${i.productId}` : `m${i.id}`;
    if (rstImages.has(key)) return rstImages.get(key);
    const src = i.productId
      ? (state?.products || []).find(p => p.id === i.productId)
      : (_rstPos.allItems || []).find(m => m.id === i.id);
    const url = src?.image_url || null;
    if (url) rstImages.set(key, url);
    return url;
  }

  function rstLabel(tab, c) {
    if (_rstPosIsTableTab(tab)) {
      const name = (_rst?.tables || []).find(t => String(t.id) === String(tab))?.name || '';
      return /^table\b/i.test(name) ? name : `Table ${name}`.trim();
    }
    const type = _rstPosBaseTab(tab);
    const num = c.orders?.length ? c.orders[c.orders.length - 1].order_number : null;
    return `${{ delivery: 'Delivery', room_service: 'Room Service' }[type] || 'Takeaway'}${num ? ` - ${num}` : ''}`;
  }

  const EMPTY_CART = { items: [], count: 0, subtotal: 0, discount: 0, total: 0, customer: null };

  // The open table or order on the Restaurant POS, with the same figures as its cart panel
  function rstSnapshot() {
    if (!rstLoaded()) return EMPTY_CART;
    // The list of open takeaway / delivery orders is showing, not a bill
    if (document.getElementById('rst-pos-cart')?.classList.contains('roo-open')) return EMPTY_CART;
    const tab = _rstPos.activeTab;
    const c = _rstPos.carts[_rstPosTabKey(tab)];
    if (!c || !Object.keys(c.cart).length) return EMPTY_CART;
    const f = _rstPosBillFigures(c, tab);
    const items = Object.entries(c.cart).map(([key, i]) => ({
      key,
      name: i.name,
      qty: Number(i.qty) || 0,
      price: Number(i.price) || 0,
      base: Number(i.price) || 0,
      image: rstImage(i),
      variant: i.optionsLabel || null,
      note: i.notes || null,
      // Not sent yet: no kitchen step. A product never goes to the kitchen.
      kitchen: i.status === 'ordered' && !i.productId ? (i.kitchenStatus || 'pending') : null,
    }));
    const charges = [];
    if (f.disc) charges.push({ label: f.disc.label || 'Discount', amount: -f.off, kind: 'save' });
    if (f.est.service > 0) charges.push({ label: `Service charge (${f.est.pct}%)`, amount: f.est.service });
    f.est.lines.forEach(l => charges.push({ label: l.label, amount: l.amount }));
    if (f.fee > 0) charges.push({ label: 'Delivery fee', amount: f.fee });
    if (c.paidAmount > 0) charges.push({ label: 'Paid so far', amount: -c.paidAmount, kind: 'paid' });
    return {
      items,
      count: items.reduce((s, i) => s + i.qty, 0),
      subtotal: f.total,
      discount: 0,
      total: f.due,
      customer: c.custName || null,
      rst: { label: rstLabel(tab, c), charges },
    };
  }

  const liveSnapshot = () => (C.source === 'rst' ? rstSnapshot() : cartSnapshot());

  function sendCart() {
    if (!C.status.open || C.live?.mode !== 'normal') return;
    send({ type: 'cart', cart: liveSnapshot() });
  }

  // Called by renderCart() in app.js on every cart change (and tab switch)
  function cartChanged() {
    clearTimeout(C.cartTimer);
    C.cartTimer = setTimeout(() => {
      sendCart();
      if (isOpen() && previewScreen() === 'cart') pushPreview();
    }, 60);
  }

  // Called by the checkout in app.js just before the cart is cleared
  function saleCompleted(sale, tab) {
    if (!sale) return;
    const info = {
      number: sale.sale_number || sale.id || null,
      total: parseFloat(sale.total || 0),
      paid: sale.amount_tendered != null ? parseFloat(sale.amount_tendered) : parseFloat(sale.amount_paid || 0),
      change: parseFloat(sale.change_amount || 0),
    };
    const selfOrder = tab?._selfOrderNo;
    if (selfOrder) {
      // The checkout redraws the tab bar right after this
      delete tab._selfOrderNo;
      tab.name = `Session ${tab.id}`;
    }
    if (!C.status.open || !C.live) return;
    if (C.live.mode === 'self_order') { if (selfOrder) send({ type: 'so-paid', sale: { ...info, order: selfOrder } }); }
    else send({ type: 'sale', sale: info });
  }

  // ── Restaurant POS hooks (called from app.js) ─────────────────────────────
  // activateTab(): the display follows the Restaurant POS bill on its tab and the
  // POS cart on the POS tab; any other tab keeps the last one.
  function sourceChanged(tabName) {
    const next = tabName === 'rst-pos' ? 'rst' : tabName === 'pos' ? 'pos' : C.source;
    if (next === C.source) return;
    C.source = next;
    cartChanged();
  }

  // _rstPosRenderCart(): the open bill changed (items, kitchen step, charges, tab)
  function rstCartChanged() {
    if (C.source === 'rst') cartChanged();
  }

  const normalOpen = () => C.status.open && C.live?.mode === 'normal';
  const saleInfo = s => ({ number: s?.number || null, total: Number(s?.total) || 0, paid: Number(s?.paid) || 0, change: Number(s?.change) || 0 });

  // The whole bill is paid: thank you screen (sent before the tab is cleared)
  function rstPaid(sale) {
    if (normalOpen()) send({ type: 'sale', sale: saleInfo(sale) });
  }

  // One part of a split bill: a note over the bill, or thank you after the last part
  function rstPartPaid(sale, left) {
    if (!(left > 0.005)) { rstPaid(sale); return; }
    if (normalOpen()) send({ type: 'notice', notice: { kind: 'part', paid: saleInfo(sale).total, left: Number(left) } });
  }

  // Every 5 s on the Restaurant POS: call orders whose dishes just became ready.
  // Takeaway and delivery bills are 'takeaway:<id>' / 'delivery:<id>'; a table's cart is its id.
  // The plain 'takeaway' / 'delivery' cart is the order being typed, not sent yet.
  function rstCall(key, c) {
    if (_rstPosIsTableTab(key)) {
      const name = (_rst?.tables || []).find(t => String(t.id) === String(key))?.name || '';
      return { type: 'dine_in', table: name.replace(/^table\s+/i, '') || name, number: null, name: c.custName || null };
    }
    const type = _rstPosBaseTab(key);
    return {
      type,
      number: c.orders?.[c.orders.length - 1]?.order_number || null,
      name: c.custName || null,
      rider: type === 'delivery' ? (c.delRider || null) : null,
    };
  }

  function rstTick() {
    if (!rstLoaded()) return;
    const sc = C.live?.screens?.ready || {};
    const wanted = { takeaway: sc.for_takeaway !== false, delivery: sc.for_delivery !== false, dine_in: sc.for_dine_in !== false };
    const seen = new Set();
    const called = [];
    Object.keys(_rstPos.carts).forEach(key => {
      if (key === 'takeaway' || key === 'delivery') return;
      const c = _rstPos.carts[key];
      const dishes = Object.values(c.cart).filter(i => i.status === 'ordered' && !i.productId);
      if (!dishes.length) return;
      seen.add(key);
      const ready = dishes.every(i => i.kitchenStatus === 'ready' || i.kitchenStatus === 'served');
      const before = C.rstReady.get(key);
      C.rstReady.set(key, ready);
      if (!ready || before !== false || !C.rstSeeded) return;
      const call = rstCall(key, c);
      if (wanted[call.type]) called.push(call);
    });
    [...C.rstReady.keys()].forEach(k => { if (!seen.has(k)) C.rstReady.delete(k); });
    C.rstSeeded = true;
    if (called.length && normalOpen() && sc.enabled) send({ type: 'ready-order', orders: called });
  }

  // ── Bridge: display -> POS ────────────────────────────────────────────────
  function onFromDisplay(msg) {
    if (!msg || typeof msg !== 'object') return;
    if (msg.type === 'ready') {
      sendConfig();
      sendCart();
      cacheMedia();
    } else if (msg.type === 'self-order') {
      importSelfOrder(msg.order);
    }
  }

  // An order placed on the self order screen becomes its own POS session, ready to check out
  function importSelfOrder(order) {
    if (!order || !Array.isArray(order.items) || !order.items.length || !state?.posTabs) return;
    const lines = [];
    order.items.forEach(it => {
      const p = it.product || {};
      const qty = Math.max(1, Number(it.qty) || 1);
      const price = parseFloat(p.discounted_sell_price ?? p.unit_sell_price ?? it.price ?? 0) || 0;
      const original = p.unit_sell_price != null ? parseFloat(p.unit_sell_price) : price;
      const stock = p.stock_quantity != null ? parseFloat(p.stock_quantity) : null;
      lines.push({
        id: p.id ?? it.id, layerId: null, layerLabel: null,
        name: p.name || it.name, price, stock,
        _retailPrice: price, _wholesalePrice: p.wholesale_price != null ? parseFloat(p.wholesale_price) : null,
        _originalPrice: original, _basePrice: original, _sku: p.sku || null,
        qty, _key: String(p.id ?? it.id), _discountPct: null, _note: null,
        image_url: p.image_url || null,
      });
    });
    const id = state._nextPosTabId++;
    const name = `Self order ${order.no || ''}${order.name ? ' - ' + String(order.name).slice(0, 30) : ''}`.trim();
    state.posTabs.push({ id, name, cart: lines, _selfOrderNo: order.no || String(id) });
    // Switch to it only when the cashier is not in the middle of another sale
    const cur = activeTab();
    if (!cur || !cur.cart.length) state.activePosTabId = id;
    renderPosTabBar();
    renderCart();
    try { const a = new Audio('sounds/bell_kitchen.mp3'); a.volume = .7; a.play().catch(() => {}); } catch (_) { /* no sound */ }
    const total = formatMoney(order.total ?? lines.reduce((s, l) => s + l.price * l.qty, 0));
    toast(`New self order ${order.no || ''}${order.name ? ` from ${order.name}` : ''} - ${lines.length} item${lines.length === 1 ? '' : 's'}, ${total}. Open "${name}" to take the payment.`, 'info');
  }

  // ── Open / close the display ──────────────────────────────────────────────
  async function openDisplay({ quiet = false } = {}) {
    if (!E.cdOpen) { toast('The customer display needs the desktop app.', 'error'); return; }
    await load();
    const res = await E.cdOpen({ displayId: C.local.display_id, fullscreen: C.local.fullscreen });
    C.status = { ...C.status, ...res, open: true };
    syncRibbon();
    if (!quiet && res?.onMain && (res.displays || []).length < 2) {
      toast('Only one monitor is connected - the customer display opened in a window on this screen.', 'info');
    }
    if (isOpen()) renderSection();
  }

  async function closeDisplay() {
    await E.cdClose?.();
    C.status = { ...C.status, open: false, displayId: null };
    syncRibbon();
    if (isOpen()) renderSection();
  }

  function syncRibbon() {
    const btn = document.getElementById('rb-customer-display');
    if (btn) {
      btn.classList.toggle('cd-on', !!C.status.open);
      btn.title = C.status.open ? 'Customer Display - showing on the second monitor' : 'Customer Display - second monitor for customers';
    }
    const rst = document.getElementById('rb-rst-pos-customer-display');
    if (rst) {
      rst.classList.toggle('cd-on', !!C.status.open);
      rst.title = C.status.open ? 'Customer Display - showing the bill on the second monitor' : 'Customer Display - second monitor that shows the bill and calls ready orders';
    }
  }

  // ── Manager window ────────────────────────────────────────────────────────
  const ALL_NAV = [
    ['Display', [
      ['monitor', 'fa-display', 'Monitor', 'Which screen, open and close'],
      ['mode', 'fa-shuffle', 'Display mode', 'Show the cart or let customers order'],
    ]],
    ['Look', [
      ['theme', 'fa-palette', 'Theme & colours', 'Colours, logo and text size'],
      ['cart', 'fa-cart-shopping', 'Cart screen', 'What customers see while you bill'],
    ]],
    ['Screens', [
      ['idle', 'fa-tv', 'Idle screen', 'While nobody is at the till'],
      ['welcome', 'fa-hand-sparkles', 'Welcome', 'Greets customers when idle'],
      ['thanks', 'fa-heart', 'Thank you', 'After the sale - come again'],
      ['next', 'fa-person-walking-arrow-right', 'Next customer', 'Calls the next customer'],
    ]],
    ['Restaurant', [
      ['restaurant', 'fa-utensils', 'Restaurant POS', 'Table, kitchen status, charges'],
      ['ready', 'fa-bell-concierge', 'Order ready', 'Calls ready orders and tables'],
    ]],
    ['Media', [
      ['slideshow', 'fa-photo-film', 'Photos & videos', 'Shown while no customer is served'],
    ]],
    ['Self order', [
      ['selforder', 'fa-hand-pointer', 'Self order screen', 'Texts, categories, time out'],
    ]],
  ];
  // The Restaurant group only for a business that uses the Restaurant POS
  const rstOn = () => C.source === 'rst' || !!state?._tabFeatures?.['rst-pos'];
  const nav = () => ALL_NAV.filter(([group]) => group !== 'Restaurant' || rstOn());
  const navFlat = () => nav().flatMap(([, items]) => items);

  const PREVIEWS_NORMAL = [['idle', 'Idle'], ['cart', 'Cart'], ['welcome', 'Welcome'], ['thanks', 'Thank you'], ['next', 'Next']];
  const PREVIEWS_RST = [...PREVIEWS_NORMAL, ['ready', 'Ready']];
  const PREVIEWS_SO = [['so-start', 'Start'], ['so-shop', 'Shop'], ['so-review', 'Review'], ['so-placed', 'Sent'], ['thanks', 'Thank you'], ['next', 'Next']];

  function overlay() {
    let el = document.getElementById(MODAL_ID);
    if (!el) {
      el = document.createElement('div');
      el.id = MODAL_ID;
      el.className = 'modal-overlay mac-overlay';
      el.style.display = 'none';
      el.addEventListener('mousedown', e => { if (e.target === el) requestClose(); });
      document.body.appendChild(el);
    }
    return el;
  }

  const isOpen = () => {
    const el = document.getElementById(MODAL_ID);
    return !!el && el.style.display === 'flex' && !el.classList.contains('mac-out');
  };
  const isDirty = () => !!C.work && JSON.stringify(C.work) !== C.saved;

  async function open(tab) {
    if (typeof tab === 'string' && navFlat().some(n => n[0] === tab)) C.tab = tab;
    C.preview = null;
    const el = overlay();
    el.innerHTML = `<div class="mac-window jt-window bp-window cdm-window">${titlebar()}
      <div class="bp-loading"><i class="fa fa-spinner fa-spin"></i><span>Loading the customer display...</span></div></div>`;
    el.querySelector('[data-mac-close]').addEventListener('click', requestClose);
    el.classList.remove('mac-out');
    el.style.display = 'flex';
    el.classList.remove('mac-in');
    void el.offsetWidth;
    el.classList.add('mac-in');
    await Promise.all([load(true), loadLocal(), refreshStatus()]);
    C.work = clone(C.live);
    renderShell();
  }

  function closeWindow() {
    const el = document.getElementById(MODAL_ID);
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
    if (C.saving) return;
    if (isDirty()) {
      const choice = await askUnsaved();
      if (choice === 'cancel') return;
      if (choice === 'save' && !(await save())) return;
      if (choice === 'discard') C.work = clone(C.live);
    }
    closeWindow();
  }

  function askUnsaved() {
    const win = document.querySelector(`#${MODAL_ID} .mac-window`);
    if (!win) return Promise.resolve('discard');
    win.querySelector('.bp-sheet-wrap')?.remove();
    return new Promise(resolve => {
      const wrap = document.createElement('div');
      wrap.className = 'bp-sheet-wrap';
      wrap.innerHTML = `
        <div class="bp-sheet" role="dialog" aria-modal="true">
          <span class="bp-sheet-icon"><i class="fa fa-floppy-disk"></i></span>
          <h4>Save your changes?</h4>
          <p>You changed the customer display design and have not saved it yet.</p>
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
        if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); done('cancel'); }
        else if (e.key === 'Enter') { e.preventDefault(); e.stopPropagation(); done('save'); }
      };
      wrap.addEventListener('mousedown', e => { if (e.target === wrap) done('cancel'); });
      wrap.querySelectorAll('[data-choice]').forEach(b => b.addEventListener('click', () => done(b.dataset.choice)));
      document.addEventListener('keydown', onKey, true);
      win.appendChild(wrap);
      setTimeout(() => wrap.querySelector('[data-choice="save"]')?.focus(), 30);
    });
  }

  function titlebar() {
    const on = C.status.open;
    return `
      <div class="mac-titlebar">
        <div class="mac-title">
          <span class="mac-title-icon"><i class="fa fa-display"></i></span>
          <div style="min-width:0">
            <div class="mac-title-main">Customer Display</div>
            <div class="mac-title-sub" id="cdm-title-sub">${on ? '<span class="bp-live-pill"><i class="fa fa-circle"></i> Showing</span> on the customer monitor' : '<span class="bp-live-pill draft">Closed</span> second monitor for your customers'}</div>
          </div>
        </div>
        <div class="mac-win-btns" style="margin-left:auto">
          <button type="button" class="mac-close-btn" id="cdm-toggle-btn" title="${on ? 'Close the customer display' : 'Open the customer display'}"><i class="fa ${on ? 'fa-power-off' : 'fa-play'}"></i></button>
          <button type="button" class="mac-close-btn mac-zoom-btn" data-mac-zoom title="Full screen"><i class="fa fa-expand"></i></button>
          <button type="button" class="mac-close-btn" data-mac-close title="Close (Esc)"><i class="fa fa-xmark"></i></button>
        </div>
      </div>`;
  }

  // The window frame is drawn once; sections swap inside it so the preview frame stays loaded
  function renderShell() {
    const win = document.querySelector(`#${MODAL_ID} .mac-window`);
    if (!win) return;
    const zoomed = win.classList.contains('mac-zoomed');
    win.innerHTML = `${titlebar()}
      <div class="mac-split">
        <aside class="mac-sidebar crm-rep-side jt-side">
          <div class="crm-rep-side-scroll" id="cdm-side"></div>
        </aside>
        <div class="cdm-main">
          <div class="mac-detail jt-content bp-content cdm-content" id="cdm-content"></div>
          <aside class="cdm-aside" id="cdm-aside">
            <div class="cdm-prev-head">
              <div class="cdm-prev-head-row">
                <b><i class="fa fa-eye"></i> Live preview</b>
                <button type="button" class="cdm-prev-big-btn" id="cdm-prev-big" title="Open a big preview"><i class="fa fa-up-right-and-down-left-from-center"></i> Big preview</button>
              </div>
              <small id="cdm-prev-note">Unsaved changes show here first</small>
            </div>
            <div class="cdm-prev-chips" id="cdm-prev-chips"></div>
            <div class="cdm-monitor">
              <div class="cdm-monitor-screen" id="cdm-prev-box">
                <iframe id="cdm-frame" src="customer-display.html?preview=1" title="Customer display preview" tabindex="-1"></iframe>
              </div>
              <div class="cdm-monitor-neck"></div><div class="cdm-monitor-foot"></div>
            </div>
            <button type="button" class="po-btn-ghost cdm-test-btn" id="cdm-test"><i class="fa fa-tv"></i> Show this on the customer monitor</button>
            <small class="bp-help cdm-test-help">Shows the saved design of this screen on the real display for 6 seconds.</small>
          </aside>
        </div>
      </div>
      <div class="po-aim-footer mac-footer jt-footer">
        <span class="jt-foot-note bp-foot-note" id="cdm-foot-note"></span>
        <button type="button" class="po-btn-ghost" data-cdm-cancel>Close</button>
        <button type="button" class="po-btn-primary bp-save-btn" id="cdm-save" title="Save (Ctrl+S)"><i class="fa fa-check"></i> Save changes</button>
      </div>`;
    if (zoomed) {
      const zb = win.querySelector('[data-mac-zoom]');
      if (zb) { zb.title = 'Exit full screen'; zb.innerHTML = '<i class="fa fa-compress"></i>'; }
    }
    win.querySelectorAll('[data-mac-close], [data-cdm-cancel]').forEach(b => b.addEventListener('click', requestClose));
    win.querySelector('#cdm-save').addEventListener('click', save);
    win.querySelector('#cdm-toggle-btn').addEventListener('click', () => (C.status.open ? closeDisplay() : openDisplay()));
    win.querySelector('#cdm-test').addEventListener('click', testOnDisplay);
    win.querySelector('#cdm-prev-big').addEventListener('click', openBigPreview);
    win.querySelector('.cdm-monitor-screen').addEventListener('dblclick', openBigPreview);
    const frame = win.querySelector('#cdm-frame');
    frame.addEventListener('load', () => { sizeFrame(); pushPreview(true); });
    new ResizeObserver(sizeFrame).observe(win.querySelector('#cdm-prev-box'));
    win.querySelector('#cdm-prev-chips').addEventListener('click', e => {
      const b = e.target.closest('[data-prev]');
      if (!b) return;
      C.preview = b.dataset.prev;
      renderChips();
      pushPreview();
    });
    renderSection();
  }

  function sizeFrame() {
    const box = document.getElementById('cdm-prev-box');
    const frame = document.getElementById('cdm-frame');
    if (!box || !frame) return;
    // Fit both ways so the border never crops the bottom of the page
    frame.style.transform = `scale(${Math.min(box.clientWidth / 1920, box.clientHeight / 1080)})`;
  }

  function refreshTitlebar() {
    const win = document.querySelector(`#${MODAL_ID} .mac-window`);
    const bar = win?.querySelector('.mac-titlebar');
    if (!bar) return;
    const sub = bar.querySelector('#cdm-title-sub');
    const tmp = document.createElement('div');
    tmp.innerHTML = titlebar();
    sub.innerHTML = tmp.querySelector('#cdm-title-sub').innerHTML;
    const tb = bar.querySelector('#cdm-toggle-btn');
    const ntb = tmp.querySelector('#cdm-toggle-btn');
    tb.title = ntb.title;
    tb.innerHTML = ntb.innerHTML;
  }

  function renderSection() {
    const content = document.getElementById('cdm-content');
    if (!content) return;
    const side = document.getElementById('cdm-side');
    const sideScroll = side.scrollTop;
    const scroll = content.scrollTop;
    side.innerHTML = `
      <div class="bp-side-card">
        <div class="bp-side-logo">${C.business.logo_url ? `<img src="${esc(C.business.logo_url)}" alt="">` : '<i class="fa fa-display"></i>'}</div>
        <div style="min-width:0">
          <b>${C.work.mode === 'self_order' ? 'Self order' : 'Normal display'}</b>
          <small><span class="bp-dot ${C.status.open ? 'on' : ''}"></span>${C.status.open ? 'Showing now' : 'Not open'}</small>
        </div>
      </div>
      ${nav().map(([group, items]) => `
        <div class="crm-rep-side-title">${group}</div>
        <div class="crm-rep-groups">
          ${items.map(([sec, icon, title, sub]) => `
            <button type="button" class="crm-rep-group-btn jt-nav-item${sec === C.tab ? ' active' : ''}" data-sec="${sec}">
              <i class="fa ${icon}"></i>
              <span style="min-width:0;flex:1">${title}<small>${sub}</small></span>
              ${sec === 'selforder' && C.work.mode === 'self_order' ? '<span class="cdm-nav-on">On</span>' : ''}
            </button>`).join('')}
        </div>`).join('')}`;
    side.scrollTop = sideScroll;
    side.querySelectorAll('[data-sec]').forEach(b => b.addEventListener('click', () => {
      if (C.tab === b.dataset.sec) return;
      C.tab = b.dataset.sec;
      C.preview = null;
      renderSection();
      document.getElementById('cdm-content').scrollTop = 0;
    }));

    const fn = {
      monitor: secMonitor, mode: secMode, theme: secTheme, cart: secCart,
      idle: secIdle, welcome: () => secScreen('welcome'), thanks: () => secScreen('thanks'), next: () => secScreen('next'),
      restaurant: secRestaurant, ready: () => secScreen('ready'),
      slideshow: secSlideshow, selforder: secSelfOrder,
    }[C.tab] || secMonitor;
    content.innerHTML = `<div class="svc-form-alert" id="cdm-alert" style="display:none"></div>${fn()}${pager()}`;
    content.scrollTop = scroll;
    bind(content);
    refreshTitlebar();
    renderChips();
    markDirty();
    pushPreview();
  }

  function pager() {
    const flat = navFlat();
    const i = flat.findIndex(n => n[0] === C.tab);
    const prev = flat[i - 1];
    const next = flat[i + 1];
    return `
      <div class="bp-pager">
        ${prev ? `<button type="button" class="po-btn-ghost" data-go="${prev[0]}"><i class="fa fa-chevron-left"></i> ${prev[2]}</button>` : '<span></span>'}
        ${next ? `<button type="button" class="po-btn-ghost" data-go="${next[0]}">${next[2]} <i class="fa fa-chevron-right"></i></button>` : ''}
      </div>`;
  }

  function secHead(icon, title, sub, extra = '') {
    return `
      <div class="jt-sec-head">
        <span class="jt-sec-icon"><i class="fa ${icon}"></i></span>
        <div style="flex:1;min-width:0"><h4>${title}</h4><p>${sub}</p></div>
        ${extra}
      </div>`;
  }

  // Small field builders. data-k is a dotted path into the working copy.
  const get = path => path.split('.').reduce((o, k) => (o == null ? o : o[k]), C.work);
  function set(path, val) {
    const keys = path.split('.');
    let o = C.work;
    keys.slice(0, -1).forEach(k => { o = o[k]; });
    o[keys[keys.length - 1]] = val;
  }

  const toggle = (path, title, sub = '', extra = '') => `
    <label class="jt-toggle-row cdm-toggle">
      <span><b>${title}</b>${sub ? `<small>${sub}</small>` : ''}</span>
      <input type="checkbox" class="mac-switch" data-k="${path}"${get(path) ? ' checked' : ''}${extra}>
    </label>`;

  const text = (path, label, max, placeholder = '', help = '') => `
    <div class="svc-form-group">
      <label class="svc-form-label">${label}</label>
      <input type="text" class="svc-form-input" data-k="${path}" maxlength="${max}" placeholder="${esc(placeholder)}" value="${esc(get(path) ?? '')}">
      ${help ? `<small class="bp-help">${help}</small>` : ''}
    </div>`;

  const seg = (path, label, choices, rerender = false) => `
    <div class="jt-toggle-row cdm-toggle">
      <span><b>${label}</b></span>
      <div class="crm-rep-ranges bp-seg" role="group" aria-label="${esc(label)}">
        ${choices.map(([v, l]) => `<button type="button" data-seg="${path}" data-val="${esc(v)}"${rerender ? ' data-rerender="1"' : ''} class="${String(get(path)) === String(v) ? 'active' : ''}">${l}</button>`).join('')}
      </div>
    </div>`;

  const range = (path, label, min, max, unit, step = 1) => `
    <div class="jt-toggle-row cdm-toggle cdm-range">
      <span><b>${label}</b></span>
      <input type="range" min="${min}" max="${max}" step="${step}" data-k="${path}" data-num="1" value="${esc(get(path) ?? min)}">
      <output data-out="${path}">${esc(get(path))}${unit}</output>
    </div>`;

  const SWATCHES = ['#2563eb', '#7c3aed', '#db2777', '#dc2626', '#ea580c', '#ca8a04', '#16a34a', '#0d9488', '#0891b2', '#0f172a'];
  const color = (path, label) => `
    <div class="svc-form-group">
      <label class="svc-form-label">${label}</label>
      <div class="cdm-color">
        <input type="color" data-k="${path}" value="${esc(get(path) || '#000000')}">
        <span class="cdm-swatches">${SWATCHES.map(c => `<button type="button" class="cdm-sw${(get(path) || '').toLowerCase() === c ? ' on' : ''}" style="background:${c}" data-color="${path}" data-val="${c}" title="${c}"></button>`).join('')}</span>
      </div>
    </div>`;

  // ── Sections ──────────────────────────────────────────────────────────────
  function secMonitor() {
    const ds = C.status.displays || [];
    const chosen = ds.find(d => String(d.id) === String(C.local.display_id)) || ds.find(d => !d.primary) || ds[0];
    const showing = ds.find(d => String(d.id) === String(C.status.displayId));
    // Draw the monitors where they sit, like Windows display settings
    const minX = Math.min(...ds.map(d => d.x), 0);
    const minY = Math.min(...ds.map(d => d.y), 0);
    const maxX = Math.max(...ds.map(d => d.x + d.width), 1);
    const maxY = Math.max(...ds.map(d => d.y + d.height), 1);
    const W = maxX - minX;
    const H = maxY - minY;
    const pct = (v, t) => `${(v / t) * 100}%`;
    return `
      <section class="jt-sec">
        ${secHead('fa-display', 'Monitor', 'Pick the screen that faces your customers. This is saved for this computer only.',
          `<button type="button" class="po-btn-ghost" id="cdm-identify" title="Show each monitor's number on it"><i class="fa fa-hashtag"></i> Identify</button>`)}
        <div class="cdm-status ${C.status.open ? 'on' : ''}">
          <span class="cdm-status-ic"><i class="fa ${C.status.open ? 'fa-tv' : 'fa-power-off'}"></i></span>
          <div>
            <b>${C.status.open ? `Showing on ${esc(showing ? `monitor ${showing.index}` : 'a monitor')}` : 'The customer display is closed'}</b>
            <small>${C.status.open
              ? (showing?.primary ? 'It is on your main screen. Pick the customer monitor below and press Move.' : 'Customers can see it now.')
              : 'Open it to show it on the monitor you pick below.'}</small>
          </div>
          <span style="margin-left:auto;display:flex;gap:8px">
            ${C.status.open && chosen && String(chosen.id) !== String(C.status.displayId) ? '<button type="button" class="po-btn-ghost" data-act="open"><i class="fa fa-right-left"></i> Move here</button>' : ''}
            ${C.status.open
              ? '<button type="button" class="po-btn-ghost bp-danger-ghost" data-act="close"><i class="fa fa-power-off"></i> Close display</button>'
              : '<button type="button" class="po-btn-primary" data-act="open"><i class="fa fa-play"></i> Open display</button>'}
          </span>
        </div>
        ${ds.length < 2 ? `
          <div class="cdm-note"><i class="fa fa-circle-info"></i>
            <span>Only one monitor is connected. Plug in the customer monitor (HDMI or USB) and it shows up here. Until then the display opens in a window on this screen so you can try it.</span>
          </div>` : ''}
        <div class="cdm-layout" style="aspect-ratio:${Math.max(1.6, W / H)}">
          ${ds.map(d => `
            <button type="button" class="cdm-mon${chosen && d.id === chosen.id ? ' on' : ''}${String(d.id) === String(C.status.displayId) ? ' live' : ''}" data-mon="${d.id}"
              style="left:${pct(d.x - minX, W)};top:${pct(d.y - minY, H)};width:${pct(d.width, W)};height:${pct(d.height, H)}">
              <b>${d.index}</b>
              <small>${esc(d.label)}</small>
              <small>${d.width} x ${d.height}${d.touch ? ' · touch' : ''}</small>
              ${d.primary ? '<em>Main screen</em>' : ''}
              ${String(d.id) === String(C.status.displayId) ? '<i class="fa fa-circle cdm-mon-live" title="Showing now"></i>' : ''}
            </button>`).join('') || '<div class="cdm-note">Could not read the monitors.</div>'}
        </div>
        <small class="bp-help"><i class="fa fa-circle-info"></i> Click a monitor to use it for customers. ${chosen?.primary && ds.length > 1 ? '<b>The main screen is picked - customers usually use the second one.</b>' : ''}</small>
        <div class="cdm-group">
          <label class="jt-toggle-row cdm-toggle">
            <span><b>Open when the POS starts</b><small>The display comes up by itself on this computer.</small></span>
            <input type="checkbox" class="mac-switch" data-local="auto_open"${C.local.auto_open ? ' checked' : ''}>
          </label>
          <label class="jt-toggle-row cdm-toggle">
            <span><b>Full screen on the customer monitor</b><small>No window borders. Turn off to move or size it yourself.</small></span>
            <input type="checkbox" class="mac-switch" data-local="fullscreen"${C.local.fullscreen ? ' checked' : ''}>
          </label>
        </div>
      </section>`;
  }

  function secMode() {
    const m = C.work.mode;
    const touch = (C.status.displays || []).some(d => d.touch && !d.primary);
    const card = (key, icon, title, desc, steps, art) => `
      <button type="button" class="cdm-mode${m === key ? ' on' : ''}" data-mode="${key}">
        <span class="cdm-mode-check"><i class="fa fa-check"></i></span>
        <div class="cdm-mode-art">${art}</div>
        <b><i class="fa ${icon}"></i> ${title}</b>
        <p>${desc}</p>
        <ol>${steps.map(s => `<li>${s}</li>`).join('')}</ol>
      </button>`;
    return `
      <section class="jt-sec">
        ${secHead('fa-shuffle', 'Display mode', 'Choose how the customer monitor is used. Saved for every till of the business.')}
        <div class="cdm-modes">
          ${card('normal', 'fa-cart-shopping', 'Normal display', 'The customer watches you bill: each item, its quantity and the total.',
            ['Photos and videos play while nobody is at the till', 'Items show as you scan them', 'Thank you, then next customer'],
            '<div class="art-n"><div class="art-list"><i></i><i></i><i></i><i></i></div><div class="art-tot"><span></span><b></b></div></div>')}
          ${card('self_order', 'fa-hand-pointer', 'Self order screen', 'Customers pick products on a touch monitor and send the order to your till.',
            ['Customer taps Start and adds products', 'Checkout sends the order to the POS as a new session', 'You take the payment, they see the thank you screen'],
            '<div class="art-s"><div class="art-grid"><i></i><i></i><i></i><i></i><i></i><i></i></div><div class="art-cart"><span></span><span></span><b></b></div></div>')}
        </div>
        ${m === 'self_order' ? `
          <div class="cdm-note ${touch ? 'ok' : ''}"><i class="fa ${touch ? 'fa-circle-check' : 'fa-hand-pointer'}"></i>
            <span>${touch ? 'A touch monitor is connected.' : 'Self order works best on a touch monitor. A mouse works too.'}
            Orders arrive as a new session named "Self order S001" with a sound. Set the texts in <a href="#" data-go="selforder">Self order screen</a>.</span>
          </div>` : ''}
      </section>`;
  }

  function secTheme() {
    return `
      <section class="jt-sec">
        ${secHead('fa-palette', 'Theme & colours', 'Colours, logo and name used on every screen.')}
        ${seg('theme.style', 'Background', [['dark', '<i class="fa fa-moon"></i> Dark'], ['light', '<i class="fa fa-sun"></i> Light']])}
        ${color('theme.accent', 'Brand colour (totals, buttons, highlights)')}
        <div class="job-grid-2">
          ${text('theme.business_name', 'Name on the display', 80, C.business.name || 'Your business', 'Leave empty to use your business name.')}
          <div class="svc-form-group">
            <label class="svc-form-label">Logo</label>
            <div class="cdm-logo-row">
              <span class="bp-side-logo">${C.business.logo_url ? `<img src="${esc(C.business.logo_url)}" alt="">` : '<i class="fa fa-store"></i>'}</span>
              <small class="bp-help">${C.business.logo_url ? 'Your business logo.' : 'No logo yet - the first letter of your name is shown.'} Change it in POS Settings.</small>
            </div>
          </div>
        </div>
        ${toggle('theme.show_logo', 'Show the logo', 'On the top bar and the screens.')}
        ${range('theme.font_scale', 'Text size', 80, 140, '%', 5)}
        <div class="cdm-group">
          ${toggle('theme.show_copyright', 'Copyright line in the footer', 'Bottom left of every screen.', ' data-rerender="1"')}
        </div>
        ${C.work.theme.show_copyright ? text('theme.copyright_text', 'Copyright text', 120,
          `© ${new Date().getFullYear()} ${C.work.theme.business_name || C.business.name || 'Your business'}. All rights reserved.`,
          'Leave empty to use the text shown here.') : ''}
        <div class="cdm-credit-note">
          <img src="img/logo.png" alt="Zeebroo">
          <span>The footer also shows <b>Powered by Zeebroo</b> - zeebroo.com, bottom right.</span>
        </div>
      </section>`;
  }

  function secCart() {
    const hasMedia = (C.work.slideshow.items || []).length > 0;
    return `
      <section class="jt-sec">
        ${secHead('fa-cart-shopping', 'Cart screen', 'What the customer sees while you add items (normal mode).')}
        <div class="svc-form-group">
          <label class="svc-form-label">Style</label>
          <div class="cdm-tps cdm-tps-cart">
            ${CART_STYLES.map(([k, t, d]) => `
              <button type="button" class="cdm-tp${(C.work.cart.style || 'standard') === k ? ' on' : ''}" data-seg="cart.style" data-val="${k}" data-rerender="1">
                <span class="cdm-tp-art csa csa-${k} ${C.work.theme.style === 'light' ? 'is-light' : ''}"><span class="csa-top"></span><span class="csa-list"><i></i><i></i><i></i></span><span class="csa-tot"><b></b></span></span>
                <b>${t}</b><small>${d}</small>
              </button>`).join('')}
          </div>
        </div>
        <label class="svc-form-label">Layout</label>
        <div class="cdm-layouts">
          ${[['split', 'Cart and side panel', 'Items on the left, total and photos on the right.', '<div class="art-n"><div class="art-list"><i></i><i></i><i></i></div><div class="art-tot"><span></span><b></b></div></div>'],
            ['full', 'Full width list', 'More room for long bills, total at the bottom.', '<div class="art-f"><div class="art-list"><i></i><i></i><i></i></div><div class="art-bar"><b></b></div></div>']]
            .map(([k, t, d, art]) => `
            <button type="button" class="cdm-mode cdm-mode-sm${C.work.cart.layout === k ? ' on' : ''}" data-seg="cart.layout" data-val="${k}" data-rerender="1">
              <span class="cdm-mode-check"><i class="fa fa-check"></i></span>
              <div class="cdm-mode-art">${art}</div><b>${t}</b><p>${d}</p>
            </button>`).join('')}
        </div>
        <div class="cdm-group">
          ${toggle('cart.show_images', 'Product pictures', 'A small picture beside each item.')}
          ${toggle('cart.show_savings', 'Show savings', 'Old price and "You save" for discounted items.')}
          ${C.work.cart.layout === 'split' ? toggle('cart.side_media', 'Photos and videos in the side panel', hasMedia ? 'Plays your slideshow beside the cart.' : 'Add some in Photos & videos - until then your logo shows.') : ''}
        </div>
        <div class="job-grid-2">
          ${text('cart.header_text', 'Title on the top bar', 60, 'Your order')}
          ${text('cart.footer_text', 'Message at the bottom', 160, 'Thank you for shopping with us', 'Leave empty to hide it.')}
        </div>
      </section>`;
  }

  function secRestaurant() {
    return `
      <section class="jt-sec">
        ${secHead('fa-utensils', 'Restaurant POS', 'What the bill shows while you take an order on the Restaurant POS tab. On the POS tab the display shows the POS cart as before.')}
        <div class="cdm-group">
          ${toggle('restaurant.show_order_label', 'Table or order number', 'On the top bar, like "Table T3" or "Takeaway - ORD-261224-005".')}
          ${toggle('restaurant.show_kitchen_status', 'Kitchen status', 'Sent to kitchen, Preparing or Ready under each dish already sent.')}
          ${toggle('restaurant.show_charges', 'Charges above the total', 'Subtotal, discount, service charge, tax, delivery fee and what was paid of a split bill. Off: only the total.')}
        </div>
        <div class="cdm-note"><i class="fa fa-circle-info"></i>
          <span>Style, layout and pictures come from <a href="#" data-go="cart">Cart screen</a>. Ready orders and tables are called on <a href="#" data-go="ready">Order ready</a>.</span>
        </div>
      </section>`;
  }

  const SCREEN_META = {
    welcome: ['fa-hand-sparkles', 'Welcome', 'Greets customers while nobody is at the till.'],
    thanks: ['fa-heart', 'Thank you', 'Shown for a few seconds after each sale - ask them to come again.'],
    next: ['fa-person-walking-arrow-right', 'Next customer', 'Shown after the thank you screen to call the next customer.'],
    ready: ['fa-bell-concierge', 'Order ready', 'Restaurant POS: calls an order on the display when the kitchen has it ready - the order number, or the table for dine in.'],
  };
  // Keep in step with PosCustomerDisplayService::SCREEN_TEMPLATES
  const SCREEN_TEMPLATES = [
    ['classic', 'Classic', 'Centred, soft moving glow'],
    ['minimal', 'Minimal', 'Clean, thin text, lots of space'],
    ['split', 'Split', 'Brand panel and your words'],
    ['card', 'Card', 'Floating glass card'],
    ['bold', 'Bold', 'Huge text, brand colour band'],
    ['elegant', 'Elegant', 'Framed, serif, calm'],
    ['clock', 'Clock', 'Big time and date'],
    ['spotlight', 'Spotlight', 'Centred badge, totals as tiles'],
    ['banner', 'Banner', 'Brand colour bar on top'],
  ];
  const CART_STYLES = [
    ['standard', 'Standard', 'Rounded panels, clear totals.'],
    ['minimal', 'Minimal', 'No boxes - fine lines and a light big total.'],
    ['receipt', 'Receipt', 'Items on a paper slip, like the printed bill.'],
    ['bold', 'Bold', 'Brand colour top bar and total panel.'],
  ];
  const SCREEN_PRESETS = [
    ['#0f172a', '#ffffff'], ['#1e3a8a', '#ffffff'], ['#14532d', '#ffffff'], ['#7f1d1d', '#ffffff'],
    ['#581c87', '#ffffff'], ['#f8fafc', '#0f172a'], ['#fef3c7', '#78350f'], ['#000000', '#facc15'],
  ];

  function secScreen(key) {
    const [icon, title, sub] = SCREEN_META[key];
    const p = `screens.${key}`;
    const sc = C.work.screens[key];
    const img = sc.design === 'image';
    return `
      <section class="jt-sec">
        ${secHead(icon, title, sub, `<label class="bp-mini-switch" title="Use this screen"><input type="checkbox" class="mac-switch" data-k="${p}.enabled" data-rerender="1"${sc.enabled ? ' checked' : ''}> ${sc.enabled ? 'On' : 'Off'}</label>`)}
        ${!sc.enabled ? `<div class="cdm-note"><i class="fa fa-eye-slash"></i><span>${key === 'welcome' ? 'Off: only your photos and videos play while idle.' : key === 'ready' ? 'Off: ready orders are not called on the display.' : 'Off: this screen is skipped.'}</span></div>` : ''}
        ${key === 'ready' && sc.enabled ? `<div class="cdm-note"><i class="fa fa-circle-info"></i>
          <span>Shown full screen while nobody is being served. While you take the next order it shows as a bar at the bottom of the bill. Works while the Restaurant POS tab is open.</span></div>
          <div class="cdm-group">
            <label class="svc-form-label">Call ready orders for</label>
            ${toggle(`${p}.for_takeaway`, 'Takeaway', 'The order number, like 005, and the customer name.')}
            ${toggle(`${p}.for_delivery`, 'Delivery', 'The order number with the rider name, so the rider knows it can be picked up.')}
            ${toggle(`${p}.for_dine_in`, 'Dine in', 'The table, like T3. Guests at tables may not see the counter monitor - helps the staff at the counter.')}
          </div>` : ''}
        <div class="cdm-layouts">
          ${[['template', 'fa-wand-magic-sparkles', 'Designed screen', 'Your words and colours, with your logo.'], ['image', 'fa-image', 'My own picture', 'Upload a full screen picture (1920 x 1080).']].map(([k, ic, t, d]) => `
            <button type="button" class="cdm-mode cdm-mode-sm cdm-mode-row${sc.design === k ? ' on' : ''}" data-seg="${p}.design" data-val="${k}" data-rerender="1">
              <span class="cdm-mode-check"><i class="fa fa-check"></i></span>
              <i class="fa ${ic} cdm-mode-ic"></i><span><b>${t}</b><p>${d}</p></span>
            </button>`).join('')}
        </div>
        ${img ? `
          <div class="bp-img-pick wide cdm-img-pick">
            <div class="bp-img-box cdm-img-box">${sc.image_url ? `<img src="${esc(sc.image_url)}" alt="">` : '<span><i class="fa fa-panorama"></i>No picture yet</span>'}</div>
            <div class="bp-img-actions">
              <b>Screen picture</b>
              <small>Wide PNG or JPG, 1920 x 1080 is best (up to ${C.limits.max_image_mb} MB). It fills the whole monitor.</small>
              <span>
                <button type="button" class="po-btn-ghost" data-upload-screen="${key}"><i class="fa fa-upload"></i> ${sc.image_url ? 'Change' : 'Upload'}</button>
                ${sc.image_url ? `<button type="button" class="po-btn-ghost bp-danger-ghost" data-remove-screen="${key}"><i class="fa fa-trash"></i> Remove</button>` : ''}
              </span>
            </div>
          </div>
          ${!sc.image_url ? '<small class="bp-help"><i class="fa fa-circle-info"></i> Until a picture is uploaded the designed screen is used.</small>' : ''}` : `
          <div class="svc-form-group">
            <label class="svc-form-label">Template</label>
            <div class="cdm-tps">
              ${SCREEN_TEMPLATES.map(([k, t, d]) => `
                <button type="button" class="cdm-tp${(sc.template || 'classic') === k ? ' on' : ''}" data-seg="${p}.template" data-val="${k}" data-rerender="1" title="${esc(d)}">
                  <span class="cdm-tp-art tpa-${k}" style="--a-bg:${esc(sc.bg_color)};--a-fg:${esc(sc.text_color)}"><i></i><i></i><i></i><em></em></span>
                  <b>${t}</b><small>${d}</small>
                </button>`).join('')}
            </div>
          </div>
          <div class="job-grid-2">
            ${text(`${p}.title`, 'Title', 80, SCREEN_META[key][1])}
            ${text(`${p}.message`, 'Message', 240, '', 'Leave empty for just the title.')}
          </div>
          <div class="svc-form-group">
            <label class="svc-form-label">Colours</label>
            <div class="cdm-presets">
              ${SCREEN_PRESETS.map(([bg, fg]) => `<button type="button" class="cdm-preset${sc.bg_color === bg && sc.text_color === fg ? ' on' : ''}" data-preset="${key}" data-bg="${bg}" data-fg="${fg}" style="background:${bg};color:${fg}">Aa</button>`).join('')}
            </div>
          </div>
          <div class="job-grid-2">
            ${color(`${p}.bg_color`, 'Background')}
            ${color(`${p}.text_color`, 'Text')}
          </div>
          ${toggle(`${p}.show_logo`, 'Show the logo and name', 'Otherwise a large icon is shown.')}`}
        <div class="cdm-group">
          ${key === 'thanks' ? toggle(`${p}.show_totals`, 'Show the bill total, paid and change', img ? 'Shown in a box over your picture.' : '') : ''}
          ${key === 'welcome' ? toggle(`${p}.in_slideshow`, 'Show between photos and videos', 'Plays as one slide of the idle slideshow. Off: shown only when there are no photos.') : ''}
          ${key === 'ready' ? toggle(`${p}.sound`, 'Play a chime', 'A bell on the customer monitor speakers when an order is called.') : ''}
          ${range(`${p}.duration`, key === 'welcome' ? 'Time on screen (in the slideshow)' : 'Time on screen', 2, 60, ' s')}
        </div>
      </section>`;
  }

  // Keep in step with PosCustomerDisplayService::IDLE_TEMPLATES
  const IDLE_TEMPLATES = [
    ['fullscreen', 'Full screen', 'Photos and videos fill the screen', true],
    ['ticker', 'News ticker', 'Photos with a running message bar', true],
    ['showcase', 'Showcase', 'Photos with a brand side panel', true],
    ['framed', 'Framed', 'Photos in a frame, title and message', true],
    ['brand', 'Brand', 'Moving colours, logo and name', false],
    ['clock', 'Clock', 'Big time and date', false],
    ['minimal', 'Minimal', 'Plain colour, thin big text', false],
  ];

  function secIdle() {
    const idle = C.work.idle;
    const tpl = IDLE_TEMPLATES.find(t => t[0] === idle.template) || IDLE_TEMPLATES[0];
    const photos = tpl[3];
    const count = (C.work.slideshow.items || []).filter(i => i.enabled !== false).length;
    const usesText = idle.template !== 'fullscreen' || idle.overlay !== 'none';
    const usesColours = !['fullscreen', 'ticker'].includes(idle.template);
    return `
      <section class="jt-sec">
        ${secHead('fa-tv', 'Idle screen', 'What customers see while nobody is at the till.')}
        <div class="svc-form-group">
          <label class="svc-form-label">Template</label>
          <div class="cdm-tps">
            ${IDLE_TEMPLATES.map(([k, t, d, media]) => `
              <button type="button" class="cdm-tp${tpl[0] === k ? ' on' : ''}" data-seg="idle.template" data-val="${k}" data-rerender="1" title="${esc(d)}">
                <span class="cdm-tp-art ida ida-${k}" style="--a-bg:${esc(idle.bg_color)};--a-fg:${esc(idle.text_color)}"><span class="ida-media"></span><span class="ida-side"><i></i><i></i><i></i></span><em></em></span>
                <b>${t}${media ? ' <i class="fa fa-photo-film cdm-tp-tag" title="Uses your photos and videos"></i>' : ''}</b><small>${d}</small>
              </button>`).join('')}
          </div>
        </div>
        ${photos ? `
          <div class="cdm-note ${count ? 'ok' : ''}"><i class="fa ${count ? 'fa-circle-check' : 'fa-images'}"></i>
            <span>${count ? `Plays your ${count} photo${count === 1 ? '' : 's'} and video${count === 1 ? '' : 's'}.` : 'No photos or videos yet - your logo or the welcome screen shows until you add some.'}
            <a href="#" data-go="slideshow">Photos &amp; videos</a></span>
          </div>` : ''}
        ${idle.template === 'fullscreen' ? `
          <div class="cdm-group">
            ${seg('idle.overlay', 'Over the photos', [['none', 'Nothing'], ['badge', '<i class="fa fa-id-badge"></i> Logo and clock'], ['bar', '<i class="fa fa-grip-lines"></i> Bottom bar']], true)}
          </div>` : ''}
        ${usesText ? `
          <div class="job-grid-2">
            ${idle.template === 'fullscreen' || idle.template === 'ticker' ? '' : text('idle.title', 'Title', 80, 'Welcome')}
            ${text('idle.message', idle.template === 'ticker' ? 'Running message' : 'Message', 200, 'Open every day 8 am - 10 pm', 'Leave empty to hide it.')}
          </div>` : ''}
        ${usesColours ? `
          <div class="svc-form-group">
            <label class="svc-form-label">Colours${idle.template === 'showcase' ? ' (side panel)' : ''}</label>
            <div class="cdm-presets">
              ${SCREEN_PRESETS.map(([bg, fg]) => `<button type="button" class="cdm-preset${idle.bg_color === bg && idle.text_color === fg ? ' on' : ''}" data-preset="idle" data-bg="${bg}" data-fg="${fg}" style="background:${bg};color:${fg}">Aa</button>`).join('')}
            </div>
          </div>
          <div class="job-grid-2">
            ${color('idle.bg_color', 'Background')}
            ${color('idle.text_color', 'Text')}
          </div>` : ''}
        <small class="bp-help"><i class="fa fa-circle-info"></i> ${idle.template === 'fullscreen' || idle.template === 'ticker'
          ? 'The welcome screen plays between the photos - set it in <a href="#" data-go="welcome">Welcome</a>.'
          : 'In self order mode the start button shows on this screen.'}</small>
      </section>`;
  }

  function secSlideshow() {
    const ss = C.work.slideshow;
    const items = ss.items || [];
    const max = C.limits.max_slides;
    return `
      <section class="jt-sec">
        ${secHead('fa-photo-film', 'Photos & videos', 'Played on the idle screen while nobody is at the till - offers, new arrivals, your shop. Pick the layout in <a href="#" data-go="idle">Idle screen</a>.',
          `<label class="bp-mini-switch"><input type="checkbox" class="mac-switch" data-k="slideshow.enabled" data-rerender="1"${ss.enabled ? ' checked' : ''}> ${ss.enabled ? 'On' : 'Off'}</label>`)}
        <div class="cdm-drop" id="cdm-drop">
          <i class="fa fa-cloud-arrow-up"></i>
          <div>
            <b>Add photos or videos</b>
            <small>JPG, PNG, WEBP, GIF up to ${C.limits.max_image_mb} MB · MP4, WEBM up to ${C.limits.max_video_mb} MB · ${items.length} / ${max} used. Wide 1920 x 1080 looks best.</small>
          </div>
          <button type="button" class="po-btn-primary" id="cdm-add-media"${items.length >= max ? ' disabled' : ''}><i class="fa fa-plus"></i> Choose files</button>
        </div>
        ${items.length ? `
          <div class="cdm-slides" id="cdm-slides">
            ${items.map((it, i) => `
              <div class="cdm-slide${it.enabled === false ? ' off' : ''}" draggable="true" data-idx="${i}">
                <span class="cdm-slide-no">${i + 1}</span>
                <div class="cdm-slide-thumb">
                  ${it.type === 'video' ? `<video src="${esc(C.media[it.url] || it.url)}" muted preload="metadata"></video><span class="cdm-slide-type"><i class="fa fa-video"></i> Video</span>` : `<img src="${esc(it.url)}" alt="" loading="lazy">`}
                </div>
                <div class="cdm-slide-info">
                  <b title="${esc(it.name || '')}">${esc(it.name || (it.type === 'video' ? 'Video' : 'Picture'))}</b>
                  ${it.type === 'video'
                    ? '<small>Plays to the end</small>'
                    : `<label class="cdm-slide-dur">Seconds <input type="number" min="2" max="120" placeholder="${ss.interval}" value="${esc(it.duration ?? '')}" data-slide-dur="${i}"></label>`}
                </div>
                <div class="cdm-slide-acts">
                  <button type="button" class="job-icon-btn" data-slide-move="${i}" data-dir="-1" title="Move earlier"${i === 0 ? ' disabled' : ''}><i class="fa fa-arrow-up"></i></button>
                  <button type="button" class="job-icon-btn" data-slide-move="${i}" data-dir="1" title="Move later"${i === items.length - 1 ? ' disabled' : ''}><i class="fa fa-arrow-down"></i></button>
                  <button type="button" class="job-icon-btn" data-slide-toggle="${i}" title="${it.enabled === false ? 'Show this one' : 'Hide this one'}"><i class="fa ${it.enabled === false ? 'fa-eye-slash' : 'fa-eye'}"></i></button>
                  <button type="button" class="job-icon-btn danger" data-slide-del="${i}" title="Remove"><i class="fa fa-trash"></i></button>
                </div>
              </div>`).join('')}
          </div>
          <small class="bp-help"><i class="fa fa-up-down-left-right"></i> Drag to change the order. Removed files are deleted from the server when you save.</small>` : `
          <div class="cdm-empty"><i class="fa fa-images"></i><b>No photos or videos yet</b><small>Until you add some, the welcome screen shows while idle.</small></div>`}
        <div class="cdm-group">
          ${range('slideshow.interval', 'Seconds per photo', 3, 60, ' s')}
          ${seg('slideshow.transition', 'Change effect', [['fade', 'Fade'], ['slide', 'Slide'], ['zoom', 'Zoom'], ['none', 'None']])}
          ${toggle('slideshow.mute', 'Videos without sound', 'Recommended at the till.')}
        </div>
      </section>`;
  }

  function secSelfOrder() {
    const so = C.work.self_order;
    const cats = state?.categories || [];
    return `
      <section class="jt-sec">
        ${secHead('fa-hand-pointer', 'Self order screen', 'Customers browse and order on the customer monitor, then pay at the till.')}
        ${C.work.mode !== 'self_order' ? `
          <div class="cdm-note"><i class="fa fa-circle-info"></i>
            <span>The display is in normal mode. <a href="#" data-mode-set="self_order">Switch to self order</a> to use this screen.</span>
          </div>` : ''}
        <div class="job-grid-2">
          ${text('self_order.title', 'Start button title', 60, 'Order here')}
          ${text('self_order.start_text', 'Start button text', 120, 'Touch the screen to start your order')}
        </div>
        <div class="cdm-group">
          ${toggle('self_order.ask_name', 'Ask for the customer\'s name', 'Shown on the POS session so you can call them.', ' data-rerender="1"')}
          ${so.ask_name ? toggle('self_order.require_name', 'Name is required') : ''}
          ${toggle('self_order.show_out_of_stock', 'Show out of stock products', 'Greyed out and cannot be added.')}
          ${range('self_order.inactivity_reset', 'Clear the order after no touch for', 20, 600, ' s', 10)}
        </div>
        <div class="svc-form-group">
          <label class="svc-form-label">Categories customers can browse</label>
          <div class="cdm-cats">
            <button type="button" class="cdm-cat${!so.category_ids.length ? ' on' : ''}" data-cat-all="1"><i class="fa fa-border-all"></i> All categories</button>
            ${cats.map(c => `<button type="button" class="cdm-cat${so.category_ids.includes(Number(c.id)) ? ' on' : ''}" data-cat="${Number(c.id)}">${esc(c.name)}</button>`).join('')}
          </div>
          <small class="bp-help">${cats.length ? 'Pick some to show only those. Products with options, a price set at the till or no price never show.' : 'Open the POS product list once to load your categories.'}</small>
        </div>
        <div class="job-grid-2">
          ${text('self_order.placed_title', 'Order sent title', 60, 'Order sent!')}
          ${text('self_order.placed_message', 'Order sent message', 200, 'Please pay at the counter.')}
        </div>
      </section>`;
  }

  // ── Events ────────────────────────────────────────────────────────────────
  function bind(el) {
    el.querySelectorAll('[data-go]').forEach(b => b.addEventListener('click', e => {
      e.preventDefault();
      C.tab = b.dataset.go;
      C.preview = null;
      renderSection();
      document.getElementById('cdm-content').scrollTop = 0;
    }));

    el.querySelectorAll('input[data-k]').forEach(inp => {
      const path = inp.dataset.k;
      const ev = inp.type === 'checkbox' ? 'change' : 'input';
      inp.addEventListener(ev, () => {
        let v;
        if (inp.type === 'checkbox') v = inp.checked;
        else if (inp.dataset.num || inp.type === 'range') v = Number(inp.value);
        else v = inp.value;
        set(path, v);
        if (path === 'self_order.ask_name' && !v) set('self_order.require_name', false);
        const out = el.querySelector(`[data-out="${path}"]`);
        if (out) out.textContent = `${v}${out.textContent.replace(/^[\d.]+/, '')}`;
        if (inp.type === 'color') el.querySelectorAll(`[data-color="${path}"]`).forEach(s => s.classList.toggle('on', s.dataset.val === String(v).toLowerCase()));
        if (inp.dataset.rerender) { renderSection(); return; }
        markDirty();
        pushPreview();
      });
    });

    el.querySelectorAll('[data-seg]').forEach(b => b.addEventListener('click', () => {
      set(b.dataset.seg, b.dataset.val);
      if (b.dataset.rerender) { renderSection(); return; }
      b.parentElement.querySelectorAll('[data-seg]').forEach(x => x.classList.toggle('active', x === b));
      markDirty();
      pushPreview();
    }));

    el.querySelectorAll('[data-color]').forEach(b => b.addEventListener('click', () => {
      set(b.dataset.color, b.dataset.val);
      const inp = el.querySelector(`input[type="color"][data-k="${b.dataset.color}"]`);
      if (inp) inp.value = b.dataset.val;
      el.querySelectorAll(`[data-color="${b.dataset.color}"]`).forEach(s => s.classList.toggle('on', s === b));
      markDirty();
      pushPreview();
    }));

    el.querySelectorAll('[data-preset]').forEach(b => b.addEventListener('click', () => {
      const base = b.dataset.preset === 'idle' ? 'idle' : `screens.${b.dataset.preset}`;
      set(`${base}.bg_color`, b.dataset.bg);
      set(`${base}.text_color`, b.dataset.fg);
      renderSection();
    }));

    el.querySelectorAll('[data-mode]').forEach(b => b.addEventListener('click', () => {
      C.work.mode = b.dataset.mode;
      C.preview = null;
      renderSection();
    }));
    el.querySelectorAll('[data-mode-set]').forEach(b => b.addEventListener('click', e => {
      e.preventDefault();
      C.work.mode = b.dataset.modeSet;
      renderSection();
    }));

    // Monitor
    el.querySelectorAll('[data-mon]').forEach(b => b.addEventListener('click', async () => {
      await saveLocal({ display_id: Number(b.dataset.mon) });
      renderSection();
    }));
    el.querySelectorAll('[data-local]').forEach(inp => inp.addEventListener('change', async () => {
      await saveLocal({ [inp.dataset.local]: inp.checked });
      if (inp.dataset.local === 'fullscreen' && C.status.open) await openDisplay({ quiet: true });
    }));
    el.querySelector('#cdm-identify')?.addEventListener('click', () => E.cdIdentify?.());
    el.querySelectorAll('[data-act="open"]').forEach(b => b.addEventListener('click', () => openDisplay()));
    el.querySelectorAll('[data-act="close"]').forEach(b => b.addEventListener('click', closeDisplay));

    // Screens
    el.querySelectorAll('[data-upload-screen]').forEach(b => b.addEventListener('click', async () => {
      const key = b.dataset.uploadScreen;
      const files = await pickFiles(['image'], false);
      if (!files.length) return;
      const up = await upload(b, files[0]);
      if (up) { C.work.screens[key].image_url = up.url; C.work.screens[key].design = 'image'; renderSection(); }
    }));
    el.querySelectorAll('[data-remove-screen]').forEach(b => b.addEventListener('click', () => {
      C.work.screens[b.dataset.removeScreen].image_url = null;
      renderSection();
    }));

    // Slideshow
    el.querySelector('#cdm-add-media')?.addEventListener('click', e => addMedia(e.currentTarget));
    el.querySelectorAll('[data-slide-del]').forEach(b => b.addEventListener('click', () => {
      C.work.slideshow.items.splice(+b.dataset.slideDel, 1);
      renderSection();
    }));
    el.querySelectorAll('[data-slide-toggle]').forEach(b => b.addEventListener('click', () => {
      const it = C.work.slideshow.items[+b.dataset.slideToggle];
      it.enabled = it.enabled === false;
      renderSection();
    }));
    el.querySelectorAll('[data-slide-move]').forEach(b => b.addEventListener('click', () => {
      moveSlide(+b.dataset.slideMove, +b.dataset.slideMove + Number(b.dataset.dir));
    }));
    el.querySelectorAll('[data-slide-dur]').forEach(inp => inp.addEventListener('input', () => {
      const it = C.work.slideshow.items[+inp.dataset.slideDur];
      it.duration = inp.value === '' ? null : Math.max(2, Math.min(120, Number(inp.value) || 2));
      markDirty();
      pushPreview();
    }));
    bindSlideDrag(el);
    bindDrop(el);

    // Self order categories
    el.querySelectorAll('[data-cat]').forEach(b => b.addEventListener('click', () => {
      const id = Number(b.dataset.cat);
      const ids = C.work.self_order.category_ids;
      C.work.self_order.category_ids = ids.includes(id) ? ids.filter(x => x !== id) : [...ids, id];
      renderSection();
    }));
    el.querySelector('[data-cat-all]')?.addEventListener('click', () => {
      C.work.self_order.category_ids = [];
      renderSection();
    });
  }

  function moveSlide(from, to) {
    const items = C.work.slideshow.items;
    if (to < 0 || to >= items.length || from === to) return;
    const [it] = items.splice(from, 1);
    items.splice(to, 0, it);
    renderSection();
  }

  function bindSlideDrag(el) {
    let from = null;
    el.querySelectorAll('.cdm-slide').forEach(row => {
      row.addEventListener('dragstart', e => { from = +row.dataset.idx; row.classList.add('dragging'); e.dataTransfer.effectAllowed = 'move'; });
      row.addEventListener('dragend', () => { row.classList.remove('dragging'); from = null; });
      row.addEventListener('dragover', e => { if (from !== null) e.preventDefault(); });
      row.addEventListener('drop', e => {
        if (from === null) return;
        e.preventDefault();
        const f = from;
        from = null;
        moveSlide(f, +row.dataset.idx);
      });
    });
  }

  // Files dropped from Explorer onto the upload box
  function bindDrop(el) {
    const drop = el.querySelector('#cdm-drop');
    if (!drop) return;
    drop.addEventListener('dragover', e => { if (e.dataTransfer?.types?.includes('Files')) { e.preventDefault(); drop.classList.add('over'); } });
    drop.addEventListener('dragleave', () => drop.classList.remove('over'));
    drop.addEventListener('drop', async e => {
      e.preventDefault();
      drop.classList.remove('over');
      const paths = [...(e.dataTransfer?.files || [])].map(f => E.pathForFile?.(f)).filter(Boolean);
      if (paths.length) await addMedia(el.querySelector('#cdm-add-media'), paths);
    });
  }

  // ── Uploads ───────────────────────────────────────────────────────────────
  const IMG_EXT = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
  const VID_EXT = ['mp4', 'webm'];

  async function pickFiles(kinds, multi) {
    const exts = [...(kinds.includes('image') ? IMG_EXT : []), ...(kinds.includes('video') ? VID_EXT : [])];
    const pick = await E.showOpenDialog?.({
      title: kinds.includes('video') ? 'Choose photos or videos' : 'Choose a picture',
      filters: [{ name: kinds.includes('video') ? 'Photos and videos' : 'Pictures', extensions: exts }],
      properties: multi ? ['openFile', 'multiSelections'] : ['openFile'],
    });
    if (!pick || pick.canceled) return [];
    return pick.filePaths || [];
  }

  async function upload(btn, filePath) {
    const html = btn?.innerHTML;
    if (btn) { btn.disabled = true; btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Uploading...'; }
    C.uploading++;
    const res = await E.apiUpload(API.customerDisplayMediaPath(), filePath).catch(() => ({ status: 0 }));
    C.uploading--;
    if (btn && btn.isConnected) { btn.disabled = false; btn.innerHTML = html; }
    if (res.status === 201 && res.body?.data?.url) return res.body.data;
    toast(res.status === 0 ? 'You are offline. Connect to the internet to upload.' : (res.status === 413 ? 'The file is too large for the server.' : firstError(res, 'Upload failed.')), 'error');
    return null;
  }

  async function addMedia(btn, paths) {
    const items = C.work.slideshow.items;
    const room = C.limits.max_slides - items.length;
    if (room <= 0) { toast(`The slideshow can hold up to ${C.limits.max_slides} photos and videos.`, 'error'); return; }
    let files = paths || await pickFiles(['image', 'video'], true);
    files = files.filter(f => [...IMG_EXT, ...VID_EXT].includes(String(f).split('.').pop().toLowerCase()));
    if (!files.length) { if (paths) toast('Use JPG, PNG, WEBP, GIF, MP4 or WEBM files.', 'error'); return; }
    if (files.length > room) { toast(`Only ${room} more can be added.`, 'info'); files = files.slice(0, room); }
    let added = 0;
    for (let i = 0; i < files.length; i++) {
      if (btn) btn.dataset.progress = `${i + 1}/${files.length}`;
      const up = await upload(btn, files[i]);
      if (up) {
        C.work.slideshow.items.push({ id: up.id, type: up.type, url: up.url, name: up.name, duration: null, enabled: true });
        added++;
      }
    }
    if (added) {
      if (!C.work.slideshow.enabled) C.work.slideshow.enabled = true;
      renderSection();
      toast(`${added} added. Save to show ${added === 1 ? 'it' : 'them'} on the display.`, 'info');
    }
  }

  // ── Preview ───────────────────────────────────────────────────────────────
  function previewScreen() {
    if (C.preview) return C.preview;
    const so = C.work?.mode === 'self_order';
    return {
      monitor: so ? 'so-start' : 'cart', mode: so ? 'so-shop' : 'cart', theme: so ? 'so-shop' : 'cart', cart: 'cart',
      idle: so ? 'so-start' : 'idle', welcome: 'welcome', thanks: 'thanks', next: 'next', slideshow: so ? 'so-start' : 'idle', selforder: 'so-shop',
      restaurant: 'cart', ready: 'ready',
    }[C.tab] || 'cart';
  }

  function renderChips() {
    const list = C.work.mode === 'self_order' ? PREVIEWS_SO : rstOn() ? PREVIEWS_RST : PREVIEWS_NORMAL;
    const cur = previewScreen();
    const html = list.map(([k, l]) => `<button type="button" class="cdm-chip${k === cur ? ' on' : ''}" data-prev="${k}">${l}</button>`).join('');
    ['cdm-prev-chips', 'cdm-big-chips'].forEach(id => {
      const box = document.getElementById(id);
      if (box) box.innerHTML = html;
    });
  }

  // Big preview: the same live preview at about 80% of the screen
  const BIG_ID = 'cdm-big-preview';

  function openBigPreview() {
    if (document.getElementById(BIG_ID)) return;
    const wrap = document.createElement('div');
    wrap.id = BIG_ID;
    wrap.className = 'cdm-big-wrap';
    wrap.innerHTML = `
      <div class="cdm-big-panel" role="dialog" aria-label="Big preview">
        <div class="cdm-big-head">
          <div class="cdm-big-title">
            <b><i class="fa fa-eye"></i> Live preview</b>
            <small id="cdm-big-note"></small>
          </div>
          <div class="cdm-prev-chips cdm-big-chips" id="cdm-big-chips"></div>
          <button type="button" class="mac-close-btn" data-big-close title="Close (Esc)"><i class="fa fa-xmark"></i></button>
        </div>
        <div class="cdm-big-stage" id="cdm-big-stage">
          <div class="cdm-monitor-screen cdm-big-screen" id="cdm-big-box">
            <iframe id="cdm-big-frame" src="customer-display.html?preview=1" title="Customer display big preview" tabindex="-1"></iframe>
          </div>
        </div>
      </div>`;
    document.body.appendChild(wrap);

    const box = wrap.querySelector('#cdm-big-box');
    const stage = wrap.querySelector('#cdm-big-stage');
    const frame = wrap.querySelector('#cdm-big-frame');
    // Fit a 16:9 screen inside the stage, then scale the 1920 x 1080 page into it
    const fit = () => {
      // Inner screen area is exactly 16:9; the 7px frame border sits outside it
      const w = Math.floor(Math.min(stage.clientWidth - 14, (stage.clientHeight - 14) * 16 / 9));
      box.style.width = `${w}px`;
      box.style.height = `${Math.round(w * 9 / 16)}px`;
      frame.style.transform = `scale(${w / 1920})`;
    };
    C.bigObserver = new ResizeObserver(fit);
    C.bigObserver.observe(stage);
    frame.addEventListener('load', () => { fit(); pushPreview(true); });

    wrap.addEventListener('mousedown', e => { if (e.target === wrap) closeBigPreview(); });
    wrap.querySelector('[data-big-close]').addEventListener('click', closeBigPreview);
    wrap.querySelector('#cdm-big-chips').addEventListener('click', e => {
      const b = e.target.closest('[data-prev]');
      if (!b) return;
      C.preview = b.dataset.prev;
      renderChips();
      pushPreview();
    });
    C.bigKey = e => {
      if (e.key !== 'Escape') return;
      e.preventDefault();
      e.stopPropagation();
      closeBigPreview();
    };
    document.addEventListener('keydown', C.bigKey, true);
    renderChips();
    requestAnimationFrame(() => wrap.classList.add('in'));
  }

  function closeBigPreview() {
    const wrap = document.getElementById(BIG_ID);
    if (!wrap) return;
    C.bigObserver?.disconnect();
    C.bigObserver = null;
    if (C.bigKey) document.removeEventListener('keydown', C.bigKey, true);
    C.bigKey = null;
    wrap.remove();
  }

  // A made up Restaurant POS bill for the preview, from the menu when it is loaded
  function rstSample() {
    const menu = (rstLoaded() ? _rstPos.allItems || [] : []).filter(m => Number(m.price) > 0).slice(0, 3);
    const rows = menu.length ? menu.map(m => [m.name, Number(m.price), m.image_url || null])
      : [['Chicken Kottu', 900, null], ['Seafood Fried Rice', 1300, null], ['Lime Juice', 300, null]];
    const steps = ['preparing', 'ready', null];
    const items = rows.map(([name, price, image], i) => ({
      key: 'r' + i, name, qty: i === 0 ? 2 : 1, price, base: price, image,
      variant: i === 0 ? 'Extra cheese' : null, note: i === 1 ? 'Less spicy' : null, kitchen: steps[i],
    }));
    const subtotal = items.reduce((s, i) => s + i.price * i.qty, 0);
    const service = Math.round(subtotal * 10) / 100;
    return {
      items, count: items.reduce((s, i) => s + i.qty, 0), subtotal, discount: 0, total: subtotal + service, customer: null,
      rst: { label: 'Table T3', charges: [{ label: 'Service charge (10%)', amount: service }] },
    };
  }

  function sampleCart() {
    const real = liveSnapshot();
    if (real.items.length) return real;
    if (C.source === 'rst' || C.tab === 'restaurant' || C.tab === 'ready') return rstSample();
    const prods = (state?.products || []).filter(p => !p.has_variants && parseFloat(p.unit_sell_price) > 0).slice(0, 4);
    const items = prods.length ? prods.map((p, i) => {
      const price = parseFloat(p.discounted_sell_price ?? p.unit_sell_price) || 0;
      return { key: `s${i}`, name: p.name, qty: i === 0 ? 2 : 1, price, base: parseFloat(p.unit_sell_price) || price, image: p.image_url || null };
    }) : [
      { key: 's1', name: 'Wireless mouse', qty: 2, price: 2500, base: 2500, image: null },
      { key: 's2', name: 'USB-C charger 20W', qty: 1, price: 4687.5, base: 6250, image: null },
      { key: 's3', name: 'HDMI cable 2m', qty: 1, price: 1200, base: 1200, image: null },
    ];
    const subtotal = items.reduce((s, i) => s + i.base * i.qty, 0);
    const total = items.reduce((s, i) => s + i.price * i.qty, 0);
    return { items, count: items.reduce((s, i) => s + i.qty, 0), subtotal, discount: subtotal - total, total, customer: null };
  }

  function pushPreview(full = false) {
    const wins = ['cdm-frame', 'cdm-big-frame'].map(id => document.getElementById(id)?.contentWindow).filter(Boolean);
    if (!wins.length || !C.work) return;
    const post = msg => wins.forEach(w => w.postMessage({ __cd: true, msg }, '*'));
    post({ type: 'config', settings: C.work, business: C.business, media: C.media });
    const screen = previewScreen();
    if (full || screen.startsWith('so-')) {
      post({ type: 'products', products: (state?.products || []).slice(0, 24), categories: state?.categories || [] });
    }
    post({ type: 'cart', cart: sampleCart() });
    const soCart = (state?.products || []).filter(p => !p.has_variants && parseFloat(p.unit_sell_price) > 0).slice(0, 2)
      .map((p, i) => ({ id: p.id, name: p.name, price: parseFloat(p.discounted_sell_price ?? p.unit_sell_price) || 0, qty: i + 1, image: p.image_url || null }));
    post({ type: 'show', screen, soCart });
    const noteText = isDirty() ? 'Showing your unsaved changes' : 'Same as the customer monitor';
    ['cdm-prev-note', 'cdm-big-note'].forEach(id => {
      const note = document.getElementById(id);
      if (note) note.textContent = noteText;
    });
  }

  // The saved design of the screen in the preview, on the real display for a moment
  async function testOnDisplay() {
    if (!C.status.open) {
      await openDisplay();
      if (!C.status.open) return;
      await new Promise(r => setTimeout(r, 900));
    }
    if (isDirty()) toast('The customer monitor shows the saved design. Save to see your changes there.', 'info');
    clearTimeout(C.testTimer);
    send({ type: 'show', screen: previewScreen() });
    C.testTimer = setTimeout(() => send({ type: 'show', screen: null }), 6000);
  }

  // ── Save ──────────────────────────────────────────────────────────────────
  function markDirty() {
    const note = document.getElementById('cdm-foot-note');
    const dirty = isDirty();
    if (note) {
      note.classList.toggle('dirty', dirty);
      note.innerHTML = C.uploading ? '<i class="fa fa-spinner fa-spin"></i> Uploading...'
        : dirty ? '<i class="fa fa-circle"></i> Unsaved changes <kbd>Ctrl</kbd>+<kbd>S</kbd> to save'
          : `<i class="fa fa-circle-check"></i> All changes saved${C.status.open ? ' - showing on the customer monitor' : ''}`;
    }
    const btn = document.getElementById('cdm-save');
    if (!btn) return;
    let st;
    let html;
    if (C.saving) { st = 'saving'; html = '<span class="bp-save-spin"></span> Saving...'; }
    else if (C.flash && !dirty) { st = 'saved'; html = '<i class="fa fa-circle-check"></i> Saved'; }
    else if (dirty) { st = 'ready'; html = '<i class="fa fa-check"></i> Save changes'; }
    else { st = 'idle'; html = '<i class="fa fa-check"></i> Saved'; }
    btn.className = `po-btn-primary bp-save-btn is-${st}`;
    btn.innerHTML = html;
    btn.disabled = st !== 'ready';
  }

  function showError(msg) {
    const a = document.getElementById('cdm-alert');
    if (!a) { toast(msg, 'error'); return; }
    a.textContent = msg;
    a.style.display = '';
    document.getElementById('cdm-content').scrollTop = 0;
  }

  async function save() {
    if (C.saving || !isDirty()) return true;
    if (C.uploading) { toast('Wait for the upload to finish.', 'info'); return false; }
    C.saving = true;
    clearTimeout(C.flashTimer);
    C.flash = false;
    markDirty();
    const [res] = await Promise.all([API.customerDisplayUpdate(C.work), new Promise(r => setTimeout(r, 450))]);
    C.saving = false;
    if (res.status === 200 && res.body?.data) {
      applyData(res.body.data);
      if (res.offline) toast('No internet - display design saved on this PC. It uploads when the internet is back.', 'info');
      C.flash = true;
      C.flashTimer = setTimeout(() => { C.flash = false; markDirty(); }, 2200);
      if (isOpen()) renderSection();
      sendConfig();
      sendCart();
      if (C.live.mode === 'self_order') send({ type: 'refresh-products' });
      cacheMedia();
      return true;
    }
    markDirty();
    showError(res.status === 0 ? 'You are offline. Connect to the internet to save the customer display.' : firstError(res, 'Could not save the customer display.'));
    return false;
  }

  // ── Wiring ────────────────────────────────────────────────────────────────
  E.onCdFromDisplay?.(onFromDisplay);
  E.onCdClosed?.(st => {
    C.status = { ...C.status, ...(st || {}), open: false };
    syncRibbon();
    if (isOpen()) renderSection();
  });
  E.onCdDisplaysChanged?.(st => {
    C.status = { ...C.status, ...(st || {}) };
    syncRibbon();
    if (isOpen()) renderSection();
  });

  // Delegated: the ribbon can be redrawn (ribbon.json, ribbon customise)
  document.addEventListener('click', e => {
    if (e.target.closest('#rb-customer-display')) open();
    // From the Restaurant POS: its own page once the monitor is set up
    else if (e.target.closest('#rb-rst-pos-customer-display')) open(C.status.open ? 'restaurant' : 'monitor');
  });

  document.addEventListener('keydown', e => {
    if (!(e.ctrlKey || e.metaKey) || e.key.toLowerCase() !== 's' || !isOpen()) return;
    if (document.querySelector(`#${MODAL_ID} .bp-sheet-wrap`)) return;
    e.preventDefault();
    save();
  });

  // Called by showApp() in app.js once the user is signed in
  async function onAppReady() {
    await loadLocal();
    await refreshStatus();
    await load();
    if (C.local.auto_open && !C.status.open) openDisplay({ quiet: true });
  }

  window.CustomerDisplay = {
    open, openDisplay, closeDisplay, cartChanged, saleCompleted, onAppReady,
    sourceChanged, rstCartChanged, rstPaid, rstPartPaid, rstTick,
  };
})();
