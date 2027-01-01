'use strict';

// Keeps Restaurant POS orders that were not sent yet through a page refresh: the dishes, the typed
// details and the open table or order. Stored by js/session-keep.js, which also says when:
// per sign-in, business and branch. Loaded before app.js.
//
// A cart is kept whole when it has something the server does not know. Its sent dishes are replaced
// by the server's as soon as js/restaurant-open-orders.js has read them.
window.RstOrderKeep = (() => {
  const ORDERS   = 'zb_open_orders';
  const DETAILS  = ['custName', 'custPhone', 'delAddress', 'delFee', 'delRider', 'delRef'];
  const NAMES    = { takeaway: 'Takeaway', delivery: 'Delivery', room_service: 'Room Service' };
  const CHECK_MS = 15000; // never block Send to Kitchen longer than this
  const LOOK_AGAIN_MS = 3000; // the server can still be saving the order when the page is back
  const MAX_PAGES = 5;
  const PRODUCTS_AT_ONCE = 100; // limit of /online/products/by-ids

  let pending = false; // orders came back and were not checked yet: waits for the menu
  let checking = 0;
  let run = 0;
  let moved = [];      // dishes of a table that is gone

  const unsent = c => Object.values(c.cart).filter(i => i.status === 'new');
  const money  = v => formatMoney(v, { currency: _rstPos.currency });
  const r2     = v => Math.round((Number(v) || 0) * 100) / 100;
  const sleep  = ms => new Promise(r => setTimeout(r, ms));

  /** Is there something in this cart that the server does not have? */
  const isOpen = c => unsent(c).length > 0
    || DETAILS.some(f => String(c[f] || '') !== String(c.saved[f] || ''))
    || (!c.orders.length && !!(c.stayId || c.service || c.priceType || c.discount || c.scWaived));

  // ── Save and put back ───────────────────────────────────────────────────
  function save() {
    const carts = {};
    Object.entries(_rstPos.carts).forEach(([key, c]) => {
      if (!unsent(c).length) c.sending = null; // sent or cleared
      if (isOpen(c)) carts[key] = c;
    });
    const tab = _rstPos.activeTab;
    SessionKeep.put(ORDERS, Object.keys(carts).length || tab !== 'takeaway' ? { carts, tab } : null);
  }

  /** Nothing of the last person or business may stay: orders, tables, menu. */
  function reset() {
    run++;
    pending = false;
    checking = 0;
    moved = [];
    _rstPosStopPoll();
    Object.assign(_rstPos, { carts: {}, activeOrders: {}, activeTab: 'takeaway', allItems: [], cats: [], activeCatId: 0 });
    Object.assign(_rst, { run: (_rst.run || 0) + 1, tables: [], menuCats: [], menus: [], looseItems: [], charges: null, stations: null, receipt: null, bootstrapLoaded: false });
    window.RstOpenOrders?.reset();
    _rstPosFillFields();
  }

  function restore() {
    reset();
    const kept = SessionKeep.take(ORDERS);
    if (!kept) return;
    Object.entries(kept.carts).forEach(([key, c]) => {
      _rstPos.carts[key] = Object.assign(_rstPosNewCart(), c);
      _rstPos.activeOrders[key] = c.orders.find(o => o.status !== 'paid') || null;
    });
    _rstPos.activeTab = kept.tab;
    pending = Object.keys(kept.carts).length > 0;
    _rstPosFillFields(); // switching tabs reads the inputs back into the cart
  }

  function forget() {
    SessionKeep.drop(ORDERS);
    reset();
  }

  /** The tables are known: dishes of a table that was deleted go to the takeaway order, where they can be seen. */
  function fitTables() {
    if (!_rst.bootstrapLoaded) return;
    const gone = key => _rstPosIsTableTab(key) && !_rst.tables.some(t => String(t.id) === String(key));
    Object.keys(_rstPos.carts).filter(gone).forEach(key => {
      const lines = Object.entries(_rstPos.carts[key].cart).filter(([, i]) => i.status === 'new');
      delete _rstPos.carts[key];
      delete _rstPos.activeOrders[key];
      if (!lines.length) return;
      const draft = _rstPosGetCart('takeaway').cart;
      lines.forEach(([k, i]) => { draft[draft[k] ? `${k}_${Date.now()}` : k] = i; });
      moved.push(`The table of ${lines.map(([, i]) => i.name).join(', ')} was removed. You find the dishes in Takeaway.`);
      pending = true;
    });
    if (gone(_rstPos.activeTab)) {
      _rstPos.activeTab = 'takeaway';
      _rstPosFillFields();
    }
  }

  // ── Send to Kitchen ─────────────────────────────────────────────────────
  const signOf = (dish, product, qty, notes) => [dish || 0, product || 0, Number(qty), notes || ''].join('|');

  /** Just before the request: what goes out, and what the server had until now. */
  function sending(c, entries, added) {
    const carts = Object.values(_rstPos.carts);
    c.sending = {
      added,
      lines: entries.map(([key, i]) => ({ key, qty: i.qty, sign: signOf(i.id, i.productId, i.qty, i.notes) })),
      items: carts.flatMap(x => Object.values(x.cart).map(i => i.dbId)).filter(Boolean),
    };
    save();
  }

  /** The server answered. No answer (a refresh looks the same) or a crash: the order can be there. */
  function answered(c, res) {
    if (res.status && res.status < 500) c.sending = null;
    save();
  }

  /** The order on the server with exactly these dishes: { order, items }, null = not there, undefined = could not look. */
  async function findSent(key, sent) {
    const orders = [];
    const table = _rstPosIsTableTab(key);
    for (let page = 1; page <= MAX_PAGES; page++) {
      const res = table ? await API.rstTableOrders(key) : await API.rstOpenOrders(page);
      if (res.status !== 200 || res.offline) return undefined;
      orders.push(...(res.body?.data || []));
      if (table || page >= (res.body?.meta?.last_page || 1)) break;
    }
    const want  = sent.lines.map(l => l.sign).sort().join('\n');
    const known = new Set(sent.items);
    for (const order of orders.filter(o => o.order_type === _rstPosOrderType(key)).sort((a, b) => b.id - a.id)) {
      const items = (order.items || []).filter(i => i.status !== 'cancelled' && !known.has(i.id));
      if (items.map(i => signOf(i.menu_item_id, i.product_id, i.quantity, i.notes)).sort().join('\n') === want) return { order, items };
    }
    return null;
  }

  function nameOf(key) {
    if (_rstPosIsTableTab(key)) return _rst.tables.find(t => String(t.id) === String(key))?.name || 'the table';
    const c = _rstPos.carts[key];
    const number = window.RstOpenOrders.billId(key) ? c?.orders[c.orders.length - 1]?.order_number : '';
    return NAMES[_rstPosBaseTab(key)] + (number ? ` ${number}` : '');
  }

  /** Wait until no other question is open. False = signed out or another business meanwhile. */
  async function freeToAsk(mine) {
    while ($('#app-confirm-modal').style.display === 'flex') await sleep(400);
    return mine === run;
  }

  async function askIfSent(mine) {
    for (const key of Object.keys(_rstPos.carts)) {
      const c = _rstPos.carts[key];
      if (!c?.sending) continue;
      const sent = c.sending;
      let found = await findSent(key, sent);
      if (found === null) {
        await sleep(LOOK_AGAIN_MS);
        found = await findSent(key, sent);
      }
      if (!(await freeToAsk(mine))) return;
      if (_rstPos.carts[key] !== c || c.sending !== sent) continue; // settled meanwhile

      const start = `The page was closed while the dishes for ${nameOf(key)} were being sent.`;
      let yes = false;
      if (found === null) {
        await appAlert({ title: 'This order was not sent', message: `${start} The order is not on the server. The dishes are still here, so please send them again.`, icon: 'fa-utensils' });
      } else {
        const list = found?.items.slice(0, 6).map(i => `${i.quantity} x ${i.name}`).join('\n') + (found?.items.length > 6 ? '\n...' : '');
        yes = await appConfirm({
          minimal: true,
          title: 'Was this order sent?',
          message: found
            ? `${start} Order ${found.order.order_number || ''} has the same dishes:\n${list}\n\nIf it is the same order, the dishes are removed here, so the kitchen does not cook twice.`
            : `${start} The app could not check it. Ask the kitchen, or look in Orders.`,
          confirmText: 'Yes, it was sent', cancelText: 'No, keep the dishes',
        });
      }
      if (mine !== run) return;
      c.sending = null;
      if (yes) await takeOff(key, c, sent, found);
      save();
    }
  }

  /** These dishes are on the server's order: take them out of the cart. */
  async function takeOff(key, c, sent, found) {
    sent.lines.forEach(({ key: k, qty }) => {
      const line = c.cart[k];
      if (line?.status !== 'new') return;
      if (line.qty > qty) line.qty -= qty; else delete c.cart[k];
    });
    if (!unsent(c).length) {
      if (NAMES[key]) _rstPos.carts[key] = _rstPosNewCart(); // the details went with the order
      else c.discount = null;
    }
    const here = _rstPosTabKey(_rstPos.activeTab) === key;
    if (here) { _rstPosFillFields(); _rstPosRenderCart(); }
    _rstPosRenderTabBar();
    window.RstOpenOrders.refresh(key);
    // The page closed before the kitchen ticket was printed
    if (!found) return;
    try { await window.rstKitchenPrint?.(found.order, found.items, { added: sent.added }); }
    catch (err) { toast(`Kitchen ticket not printed: ${err?.message || err}`, 'error'); }
  }

  // ── Prices and dishes may have changed ──────────────────────────────────
  async function fetchProducts(ids) {
    const found = new Map();
    for (let i = 0; i < ids.length; i += PRODUCTS_AT_ONCE) {
      const res = await API.productsByIds(ids.slice(i, i + PRODUCTS_AT_ONCE));
      if (res.status !== 200) return null;
      (res.body?.data || []).forEach(p => found.set(Number(p.id), p));
    }
    return found;
  }

  /** What the picked options or combo dishes add to the price. null = they are not on the menu like that any more. */
  function extraOf(line, dish) {
    let sum = 0;
    for (const g of dish.combo_groups || []) {
      const pick = line.comboPicks?.find(p => String(p.group_id) === String(g.id))?.menu_item_id;
      const choice = pick == null && g.choices.length === 1 ? g.choices[0] : g.choices.find(c => c.menu_item_id === pick);
      if (!choice) return null;
      sum += Number(choice.price) || 0;
    }
    if ((dish.combo_groups || []).length) return sum;
    let left = line.optionIds?.length || 0;
    for (const g of dish.option_groups || []) {
      const on = g.options.filter(o => line.optionIds?.includes(o.id));
      if (on.length < (g.min || 0) || (g.max && on.length > g.max)) return null;
      left -= on.length;
      on.forEach(o => { sum += Number(o.price) || 0; });
    }
    return left ? null : sum;
  }

  /** Gives a dish today's price, the same way the server does. Returns what to tell, or ''. */
  function refreshDish(line, dish, c, type) {
    if (!dish) return `${line.name} is not on the menu any more. Remove it from the order.`;
    let list = Number(dish.price) || 0;
    if (line.menuId) {
      const menu  = _rst.menus.find(m => m.id === line.menuId);
      const entry = menu?.order_types.includes(type) && menu.items.find(i => i.id === line.id);
      if (!entry) return `${line.name} is not on this menu any more. Remove it and add it again.`;
      list = Number(entry.price ?? dish.price) || 0;
    }
    const extra = extraOf(line, dish);
    if (extra === null) return `The choices of ${line.name} were changed. Remove it and add it again.`;
    const base = window.RstDelivery.priceOf(dish, list, type === 'delivery' ? window.RstDelivery.serviceOf(c) : null, c.priceType || '');
    Object.assign(line, { listPrice: list, basePrice: base, price: Math.max(0, r2(base + extra)) });
    return '';
  }

  function refreshProduct(line, product) {
    if (!product) return `${line.name} is not for sale any more. Remove it from the order.`;
    line.stock = product.stock_quantity == null ? null : Number(product.stock_quantity);
    line.price = line.basePrice = Number(product.discounted_sell_price ?? product.unit_sell_price ?? 0);
    return line.stock != null && line.qty > line.stock ? `${line.name} has only ${+line.stock.toFixed(3)} left. The order has ${line.qty}.` : '';
  }

  async function refreshLines(mine) {
    const ids = [...new Set(Object.values(_rstPos.carts).flatMap(unsent).map(l => l.productId).filter(Boolean))];
    const products = await fetchProducts(ids);
    if (mine !== run) return [];
    if (!products) toast('Could not check the product prices in your saved order. Check them before you send it.', 'warning');

    const dishes = new Map([..._rst.menuCats.flatMap(c => c.items || []), ..._rst.looseItems].map(i => [i.id, i]));
    const open = Object.entries(_rstPos.carts).filter(([, c]) => unsent(c).length);
    const notes = [];
    open.forEach(([key, c]) => unsent(c).forEach(l => {
      if (l.productId && !products) return;
      const before = l.price;
      const where = open.length > 1 ? `${nameOf(key)}: ` : '';
      const note = l.productId ? refreshProduct(l, products.get(Number(l.productId))) : refreshDish(l, dishes.get(l.id), c, _rstPosOrderType(key));
      if (note) notes.push(where + note);
      if (Math.abs(before - l.price) >= 0.005) notes.push(`${where}${l.name} was ${money(before)}, now ${money(l.price)}.`);
      if (!l.productId && [l.id, ...(l.comboPicks || []).map(p => p.menu_item_id)].some(id => window.RstSoldOut.isSold(id))) {
        notes.push(`${where}${l.name} is sold out.`);
      }
    }));
    return notes;
  }

  /** Once after the orders came back, when the POS has its menu. soldOut: the promise of RstSoldOut.load(). */
  async function check(soldOut) {
    if (!pending || !_rst.bootstrapLoaded) return;
    pending = false;
    const mine = ++run;
    checking = Date.now();
    try {
      await soldOut;
      await askIfSent(mine);
      if (mine !== run) return;
      const notes = [...moved, ...await refreshLines(mine)];
      if (mine !== run) return;
      moved = [];
      _rstPosRenderCart();
      _rstPosRenderTabBar();
      if (!notes.length || !(await freeToAsk(mine))) return;
      const more = notes.length - 6;
      checking = 0;
      await appAlert({
        title: 'Your saved order has changes', icon: 'fa-utensils',
        message: notes.slice(0, 6).join('\n') + (more > 0 ? `\nAnd ${more} more.` : ''),
      });
    } finally {
      if (mine === run) checking = 0;
    }
  }

  // Notes and details are typed without a redraw of the cart
  document.addEventListener('change', e => { if (e.target.closest?.('#rst-pos-cart')) save(); });

  return {
    save, restore, forget, fitTables, check, sending, answered,
    isChecking: () => pending || (checking > 0 && Date.now() - checking < CHECK_MS),
  };
})();
