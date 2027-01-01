'use strict';

// Keeps the open tab and the unfinished POS carts through a page refresh.
// Loaded before app.js, which calls it: restore() when a business opens, save() each time a
// cart is drawn, forget() on sign out.
//
// Browser: sessionStorage, so two browser tabs never share (or sell) the same cart, and nothing
// stays on the computer once the tab is closed. Desktop app: localStorage, so held sales also
// survive closing the app. Carts are kept per sign-in, business and branch.
window.SessionKeep = (() => {
  const CARTS = 'zb_open_carts';
  const PLACE = 'zb_open_place';
  const CHECK_MS = 15000;     // never block the payment longer than this
  const PRODUCTS_AT_ONCE = 100; // limit of /online/products/by-ids
  // What marks a sub-tab button, per ribbon tab (the buttons are listed in _sbSubNavs, app.js)
  const SUB_KEYS = ['homeView', 'salView', 'invView', 'fin', 'hr', 'svc', 'ds', 'rst', 'hotel', 'mail', 'crmsub', 'pmsub', 'mpsub', 'evtview', 'ecomview', 'mode'];

  let login = null;   // null = nobody is signed in, so nothing is saved
  let cartKey = null; // business:branch of the carts in memory (the config can already be on the next one)
  let pendingSub = null;
  let checking = 0;
  let checkRun = 0;

  // ── Storage ─────────────────────────────────────────────────────────────
  const cartStore = () => (window.electronAPI?.platform === 'web' ? sessionStorage : localStorage);
  function read(store, name) {
    try { return JSON.parse(store.getItem(name) || 'null'); } catch (_) { return null; }
  }
  function write(store, name, value) {
    try { value ? store.setItem(name, JSON.stringify(value)) : store.removeItem(name); } catch (_) { /* storage full or blocked */ }
  }

  /** Keep a value for this sign-in, business and branch. null = nothing to keep. */
  function put(name, value) {
    if (!login) return;
    const all = read(cartStore(), name);
    const carts = all?.login === login ? all.carts : {};
    if (value) carts[cartKey] = value;
    else delete carts[cartKey];
    write(cartStore(), name, Object.keys(carts).length ? { login, carts } : null);
  }

  /** What was kept for this sign-in, business and branch, or null. */
  function take(name) {
    const all = read(cartStore(), name);
    if (all && all.login !== login) write(cartStore(), name, null); // somebody else's
    return (all?.login === login && all.carts?.[cartKey]) || null;
  }
  const drop = name => write(cartStore(), name, null);

  // ── Carts ───────────────────────────────────────────────────────────────
  function save() {
    if (!login) return;
    window.RstOrderKeep?.save();
    state.posTabs.forEach(t => { if (!t.cart.length) t._paying = false; }); // paid or cleared
    const any = state.parkedSales.length || state.posTabs.some(t => t.cart.length || t._customer);
    put(CARTS, any ? { tabs: state.posTabs, active: state.activePosTabId, parked: state.parkedSales } : null);
  }

  /** Put back the carts of the business and branch that is open now. Leaves no cart when there are none. */
  function restore() {
    save(); // the carts on screen, before they make place for the others
    const [business, signIn] = _featCacheTag().split(':');
    login = signIn;
    cartKey = `${business}:${state.config?.branch_id || 0}`;
    const kept = take(CARTS);
    window.RstOrderKeep?.restore();

    state.parkedSales   = kept?.parked || [];
    state._nextParkedId = Math.max(0, ...state.parkedSales.map(p => p.id)) + 1;
    state.posTabs        = kept?.tabs || [];
    state.activePosTabId = kept?.active ?? null;
    state._nextPosTabId  = Math.max(0, ...state.posTabs.map(t => t.id)) + 1;
    checkRun++;
    if (!state.posTabs.length) return;

    renderPosTabBar();
    renderCart();
    renderCartCustomer();
    check(state.posTabs.filter(t => t._paying));
  }

  /** Sign out: the next person must not see these carts or this page. */
  function forget() {
    login = cartKey = pendingSub = null;
    checkRun++;
    checking = 0;
    state.parkedSales = [];
    drop(CARTS);
    write(sessionStorage, PLACE, null);
    window.RstOrderKeep?.forget();
  }

  // ── Prices and stock may have changed ───────────────────────────────────
  const near = (a, b) => Math.abs(a - b) < 0.005;
  const cents = n => Math.round((n + Number.EPSILON) * 100) / 100;

  /** Gives a product line today's price. The server charges that price too, so the cart must show it. */
  function refreshLine(line, product, customer) {
    const layers = product.layers || [];
    const batch = line.layerId != null
      ? layers.find(l => l.id === line.layerId)
      : layers.find(l => parseFloat(l.quantity_remaining) > 0) || layers[0];
    line.stock = line.layerId != null
      ? (batch ? parseFloat(batch.quantity_remaining) : 0)
      : (product.stock_quantity != null ? parseFloat(product.stock_quantity) : null);
    // The cashier typed these prices, or they come from the dates
    if (line._isDynamic || line._isRental || line._changeablePrice || line._retailPrice == null) return;
    if (line.layerId != null && !batch) return;

    const off = 1 - (line._discountPct > 0 ? line._discountPct : 0) / 100;
    // A % on the line counts from the list price, or from the customer's price (_applyCustomerPricing)
    const ways = [p => cents(p.unit * off), p => cents((p.loyalty ?? p.list) * off)];
    const before = _cartLinePrices(line, customer);
    const way = ways.find(w => near(w(before), line.price));
    if (!way) return; // a price typed by the cashier

    const fromGrid = line._originalPrice != null; // a scanned line only knows its own price
    line._retailPrice = parseFloat(batch?.unit_sell_price ?? product.discounted_sell_price ?? product.unit_sell_price ?? line._retailPrice);
    if (fromGrid) {
      line._originalPrice  = product.unit_sell_price != null ? parseFloat(product.unit_sell_price) : line._retailPrice;
      line._wholesalePrice = product.wholesale_price != null ? parseFloat(product.wholesale_price) : null;
      line._loyalty        = _loyaltyFromProduct(product);
    }
    const now = _cartLinePrices(line, customer);
    line.price           = way(now);
    line._basePrice      = now.list;
    line._custPrice      = now.loyalty;
    line._loyaltyApplied = now.loyalty != null;
  }

  async function fetchProducts(ids) {
    const found = new Map();
    for (let i = 0; i < ids.length; i += PRODUCTS_AT_ONCE) {
      const res = await API.productsByIds(ids.slice(i, i + PRODUCTS_AT_ONCE));
      if (res.status !== 200) return null;
      (res.body?.data || []).forEach(p => found.set(Number(p.id), p));
    }
    return found;
  }

  async function check(unsure) {
    const run = checkRun;
    const carts = [
      ...state.posTabs.map(t => ({ name: t.name, lines: t.cart, customer: t._customer || null })),
      ...state.parkedSales.map(p => ({ name: p.label, lines: p.cart, customer: p.customer || null })),
    ].filter(c => c.lines.length);
    const lines = carts.flatMap(c => c.lines);
    const isProduct = l => l._type !== 'service' && l._type !== 'job';
    const notes = [];
    let failed = false;

    if (lines.length) {
      checking = Date.now();
      try {
        const products = await fetchProducts([...new Set(lines.filter(isProduct).map(l => Number(l.id)))]);
        const services = new Map();
        for (const l of lines.filter(x => x._type === 'service')) {
          if (services.has(l.id)) continue;
          const res = await API.servicePosCatalog(l.name, '', 1, 50);
          if (res.status !== 200) { failed = true; break; }
          const hit = (res.body?.data?.services || res.body?.data || []);
          services.set(l.id, Array.isArray(hit) ? hit.find(s => s.id === l.id) : null);
        }
        const jobs = new Map();
        for (const l of lines.filter(x => x._type === 'job')) {
          const res = await API.jobOrder(l.id);
          if (res.status === 200) jobs.set(l.id, res.body?.data);
          else if (res.status === 404) jobs.set(l.id, null);
          else failed = true;
        }
        if (run !== checkRun) return; // signed out, or another business was opened
        failed = failed || !products;

        carts.forEach(cart => {
          const where = carts.length > 1 ? `${cart.name}: ` : '';
          const count = new Map(); // one product can be on several lines (batches, serial numbers)
          cart.lines.forEach(l => {
            const key = `${l.id}:${l.layerId ?? ''}`;
            if (isProduct(l)) count.set(key, (count.get(key) || 0) + Number(l.qty));
          });
          const told = new Set();
          cart.lines.forEach(l => {
            const price = l.price, stock = l.stock;
            if (l._type === 'service') {
              const s = services.get(l.id);
              if (!s) return;
              const list = parseFloat(s.price) || 0;
              if (!near(list, l._basePrice)) {
                l.price = cents(list * (1 - (l._discountPct > 0 ? l._discountPct : 0) / 100));
                l._basePrice = list;
              }
            } else if (l._type === 'job') {
              if (!jobs.has(l.id)) return;
              const j = jobs.get(l.id);
              if (!j || j.is_issued || j.status?.is_cancelled) {
                notes.push(`${where}${l.name} was already handed over or cancelled. Remove it from the cart.`);
                return;
              }
              l._jobAdvance = Number(j.advance_amount) || 0;
              if (j.selling_price != null) l.price = l._basePrice = cents(Number(j.selling_price));
            } else if (isProduct(l) && products) {
              const p = products.get(Number(l.id));
              const key = `${l.id}:${l.layerId ?? ''}`;
              if (!p) {
                if (!told.has(key)) notes.push(`${where}${l.name} is not for sale any more. Remove it from the cart.`);
                told.add(key);
                return;
              }
              refreshLine(l, p, cart.customer);
              if (l.stock != null && l.stock !== stock && count.get(key) > l.stock && !told.has(key)) {
                notes.push(`${where}${l.name} has only ${+Number(l.stock).toFixed(3)} left. The cart has ${+count.get(key).toFixed(3)}.`);
                told.add(key);
              }
            }
            if (!near(price, l.price)) notes.push(`${where}${l.name} was ${formatMoney(price)}, now ${formatMoney(l.price)}.`);
          });
        });
        renderCart();
        renderPosTabBar();
      } catch (_) {
        failed = true;
      } finally {
        if (run === checkRun) checking = 0;
      }
      if (run !== checkRun) return;
    }

    if (failed) toast('Could not check the prices in your saved cart. Check them before you take the payment.', 'warning');
    await tell(unsure, notes, run);
  }

  async function tell(unsure, notes, run) {
    const messages = [];
    if (unsure.length) {
      messages.push({
        title: 'Was this sale paid?',
        message: `The page was closed while the payment of ${unsure.map(t => t.name).join(', ')} was being saved. Look in Sales first. If the sale is there, clear this cart. If not, take the payment again.`,
        seen: () => { unsure.forEach(t => { t._paying = false; }); save(); }, // until then it is asked again after another refresh
      });
    }
    if (notes.length) {
      const more = notes.length - 6;
      messages.push({ title: 'Your saved cart has changes', message: notes.slice(0, 6).join('\n') + (more > 0 ? `\nAnd ${more} more.` : '') });
    }
    for (const { seen, ...m } of messages) {
      while ($('#app-confirm-modal').style.display === 'flex') await new Promise(r => setTimeout(r, 400)); // another question is open
      if (run !== checkRun) return;
      await appAlert({ ...m, icon: 'fa-cart-shopping' });
      seen?.();
    }
  }

  // ── Open tab ────────────────────────────────────────────────────────────
  function subButtons(tab) {
    if (tab === 'pos') return [...$$('#panel-pos .pos-mode-btn')];
    const list = _sbSubNavs[tab]?.tabs;
    return list ? [...$$(list)] : [];
  }
  const subOf = btn => btn?.dataset[SUB_KEYS.find(k => k in btn.dataset)];
  // Only the button itself: the sidebar layout hides the whole row
  const isOffered = btn => !btn.disabled && getComputedStyle(btn).display !== 'none';

  function savePlace() {
    if (!login) return;
    const tab = _activeTab();
    if (!tab) return;
    write(sessionStorage, PLACE, { tag: _featCacheTag(), tab, sub: subOf(subButtons(tab).find(b => b.classList.contains('active'))) ?? null });
  }

  function openSub() {
    const { tab, sub } = pendingSub;
    const btn = subButtons(tab).find(b => subOf(b) === sub);
    if (!btn || !isOffered(btn)) return false;
    if (!btn.classList.contains('active')) btn.click();
    return true;
  }

  /** The tab that was open before the refresh, or Home. */
  let placed = Promise.resolve();
  function openPlace() {
    placed = (async () => {
      const place = read(sessionStorage, PLACE);
      const tab = place?.tag === _featCacheTag() && $(`.ribbon-tab[data-tab="${CSS.escape(place.tab)}"]`) ? place.tab : 'home';
      // Most tabs have their own file, and those come after app.js
      if (tab !== 'home' && document.readyState === 'loading') {
        await new Promise(r => document.addEventListener('DOMContentLoaded', r, { once: true }));
      }
      if (login) open(tab, place);
    })();
  }

  function open(tab, place) {
    activateTab(tab);
    if (tab !== place?.tab || !place.sub || _activeTab() !== tab) return;
    pendingSub = place;
    if (openSub()) pendingSub = null;
  }

  /** The plan and permissions are known now: leave a tab this person may no longer open, show a sub-tab that was still hidden. */
  async function confirmPlace() {
    await placed;
    const tab = _activeTab();
    if (state._tabFeatures?.[tab] === false && !state.cashierMode) activateTab('home'); // picks the first allowed tab
    if (pendingSub && _activeTab() === pendingSub.tab) openSub();
    pendingSub = null;
  }

  // The user went somewhere else meanwhile
  document.addEventListener('pointerdown', () => { pendingSub = null; }, true);
  window.addEventListener('pagehide', () => { save(); savePlace(); });

  return {
    save, restore, forget, openPlace, confirmPlace,
    put, take, drop, // for js/restaurant-order-keep.js
    isChecking: () => checking > 0 && Date.now() - checking < CHECK_MS,
  };
})();
