/* ══════════════════════════════════════════════════════════════════════════
   Restaurant POS: the open (unpaid) takeaway, delivery and room service orders.

   Each open bill has its own cart in _rstPos.carts under 'takeaway:<bill>' or
   'delivery:<bill>', where <bill> is the id of its first order. Dishes added
   after the kitchen started become another order on the same bill
   (bill_order_id). The plain 'takeaway' / 'delivery' cart is the new order
   being typed.

   The server's list is read when the POS opens and every 15 seconds, so orders
   come back after a restart and show on every till. The orders of a table are read
   the same way (loadTable) while its tab is open.
   ══════════════════════════════════════════════════════════════════════════ */
(function () {
  'use strict';

  const OPEN    = ['pending', 'preparing', 'ready', 'served'];
  const STATUS  = { pending: 'Pending', preparing: 'Preparing', ready: 'Ready', served: 'Served' };
  const LABEL   = { takeaway: 'Takeaway', delivery: 'Delivery', room_service: 'Room Service' };
  const FIELDS  = { custName: 'customer_name', custPhone: 'customer_phone', delAddress: 'delivery_address', delRider: 'rider_name', delRef: 'delivery_ref' };
  const MAX_PAGES = 5; // of 100 orders

  let listOpen  = false; // the list is showing instead of the new order
  let firstLoad = true;
  let ticks     = 0;
  let loading   = null;
  // A list asked for before a send or a payment is out of date when it arrives
  let holds = 0, version = 0;
  let era = 0; // counts reset()
  const paidHere = new Set(); // order ids, so an old offline copy does not bring them back

  const cents     = v => Math.round((Number(v) || 0) * 100) / 100;
  const isCounter = tab => !_rstPosIsTableTab(tab);
  const billId    = tab => (isCounter(tab) && Number(String(tab).split(':')[1])) || null;
  const billKeys  = type => Object.keys(_rstPos.carts).filter(k => k.startsWith(`${type}:`));
  const linesOf   = (c, status) => Object.values(c.cart).filter(i => i.status === status);
  const paying    = () => { const m = $('#rst-pay-modal'); return !!m && m.style.display !== 'none'; };
  // Newest first. Orders taken offline have negative ids: they are newer than any uploaded one.
  const rank      = o => (o.id > 0 ? o.id : 1e15 - o.id);
  const newest    = orders => orders.sort((a, b) => rank(b) - rank(a));

  /** Keep the server's list out until the returned function is called. */
  function hold() {
    holds++; version++;
    let done = false;
    return () => { if (!done) { done = true; holds--; version++; } };
  }

  /** Another business, or signed out. Lists still on their way are for the old one: dropped (see version). */
  function reset() {
    version++;
    era++;
    listOpen  = false;
    firstLoad = true;
    loading   = null;
    tablesLoading.clear();
    paidHere.clear();
  }

  // ── Reading the server's list ────────────────────────────────────────────
  function load() {
    if (!loading) {
      const mine = readList().finally(() => { if (loading === mine) loading = null; });
      loading = mine;
    }
    return loading;
  }

  async function readList() {
    const started = era;
    for (let attempt = 0; attempt < 3; attempt++) {
      if (holds || paying()) return;
      const at = version;
      await findUploaded();
      const list = await fetchAll();
      if (!list || started !== era) return;
      if (holds || paying()) return;
      if (at === version) { apply(list); return; }
    }
  }

  async function fetchAll() {
    const rows = new Map();
    for (let page = 1; page <= MAX_PAGES; page++) {
      const res = await API.rstOpenOrders(page);
      if (res.status !== 200) return null;
      (res.body?.data || []).forEach(o => rows.set(o.id, o));
      const last = page >= (res.body?.meta?.last_page || 1);
      if (last || res.offline) return { orders: [...rows.values()], offline: !!res.offline, complete: last };
    }
    return { orders: [...rows.values()], offline: false, complete: false };
  }

  /** Orders taken offline that have uploaded since: switch to the ids the server gave them. */
  async function findUploaded() {
    for (const key of Object.keys(_rstPos.carts)) {
      const cartObj = _rstPos.carts[key];
      const temp = [...new Set([billId(key), ...linesOf(cartObj, 'ordered').map(i => i.orderId)])].filter(id => id < 0);
      const real = {};
      for (const id of temp) {
        const res = await API.rstOrder(id);
        if (res.status === 200 && !res.offline && res.body?.data?.id > 0) real[id] = res.body.data.id;
      }
      if (!Object.keys(real).length || _rstPos.carts[key] !== cartObj) continue;

      const to = id => real[id] || id;
      Object.values(cartObj.cart).forEach(i => { i.orderId = to(i.orderId); });
      cartObj.orders.forEach(o => { o.id = to(o.id); });
      cartObj.feeOrderId = to(cartObj.feeOrderId);
      if (!billId(key)) continue; // a table keeps its tab
      const newKey = `${_rstPosBaseTab(key)}:${to(billId(key))}`;
      if (newKey === key) continue;
      _rstPos.carts[newKey]        = cartObj;
      _rstPos.activeOrders[newKey] = _rstPos.activeOrders[key];
      delete _rstPos.carts[key];
      delete _rstPos.activeOrders[key];
      if (_rstPos.activeTab === key) _rstPos.activeTab = newKey;
    }
  }

  const tablesLoading = new Set();

  /** Read a table's unpaid orders into its tab. */
  async function loadTable(id) {
    const key = String(id);
    if (tablesLoading.has(key)) return;
    tablesLoading.add(key);
    const started = era;
    try {
      for (let attempt = 0; attempt < 3; attempt++) {
        if (holds || paying()) return;
        const at = version;
        await findUploaded();
        const res = await API.rstTableOrders(id);
        if (res.status !== 200 || started !== era || holds || paying()) return;
        if (at === version) { applyTable(key, res); return; }
      }
    } finally {
      if (started === era) tablesLoading.delete(key);
    }
  }

  function applyTable(key, res) {
    const c      = _rstPosGetCart(key);
    const lines  = linesOf(c, 'ordered');
    const table  = _rst.tables.find(t => String(t.id) === key);
    const live   = newest((res.body?.data || []).filter(o => OPEN.includes(o.status)));
    const here   = _rstPosTabKey(_rstPos.activeTab) === key;
    if (res.offline && lines.length) return; // this PC's copy: we already know more
    if (!live.length) {
      if (!lines.length) { _rstPos.activeOrders[key] = null; return; }
      if (lines.some(i => i.orderId < 0)) return; // not uploaded yet
      _rstPosFinishBill(key);
      if (here) sayWhereItWent(key, lines[0].orderId);
      return;
    }

    const changed = syncBill(key, live);
    if (table && table.status !== 'occupied') {
      table.status = 'occupied';
      _rstPosTableBadge();
    }
    if (changed && here) { _rstPosFillFields(true); _rstPosRenderCart(); }
    _rstPosRenderTabBar();
  }

  /** The open table's order is gone: moved to another table, or paid or cancelled. */
  async function sayWhereItWent(key, orderId) {
    const res = await API.rstOrder(orderId);
    const o   = res.status === 200 ? res.body?.data : null;
    const to  = o && OPEN.includes(o.status) && o.table && String(o.table.id) !== key ? o.table.name : '';
    toast(to ? `The order on this table was moved to ${to}.` : 'The order on this table was paid or cancelled.', 'info');
  }

  function apply({ orders, offline, complete }) {
    const bills = new Map();
    orders.forEach(o => {
      if (!LABEL[o.order_type] || !OPEN.includes(o.status)) return;
      if (offline && paidHere.has(o.id)) return;
      const key = `${o.order_type}:${o.bill_order_id || o.id}`;
      bills.set(key, [...(bills.get(key) || []), o]);
    });

    let redraw = false;
    bills.forEach((list, key) => {
      // Offline the list is this PC's copy: only good for orders we don't have yet
      if (offline && _rstPos.carts[key]) return;
      const changed = syncBill(key, newest(list));
      if (changed && _rstPos.activeTab === key) redraw = true;
    });

    // No longer on the server's list: paid or cancelled on another screen
    if (!offline && complete) {
      Object.keys(LABEL).flatMap(billKeys).forEach(key => {
        if (bills.has(key)) return;
        if (linesOf(_rstPos.carts[key], 'ordered').some(i => i.orderId < 0)) return; // not uploaded yet
        closeBill(key, true);
      });
    }

    if (firstLoad) {
      firstLoad = false;
      const draft = isCounter(_rstPos.activeTab) && !billId(_rstPos.activeTab) ? _rstPosGetCart() : null;
      if (draft && !Object.keys(draft.cart).length && !draft.custName && !draft.custPhone && !draft.delAddress && !draft.stayId) {
        opened(_rstPos.activeTab, false);
      }
    }
    if (redraw) { _rstPosFillFields(true); _rstPosRenderCart(); } else render();
    _rstPosRenderTabBar();
  }

  /** Bring a bill's cart in line with the server; lines not sent yet stay. True when something changed. */
  function syncBill(key, live) {
    const c      = _rstPosGetCart(key);
    const before = signature(c);
    const closed = Object.values(c.closed).filter(o => !live.some(l => l.id === o.id));
    const local  = c.orders.filter(o => o.id < 0); // still uploading
    const orders = newest([...live, ...closed, ...local]);

    Object.keys(c.cart).forEach(k => { if (c.cart[k].status === 'ordered' && !(c.cart[k].orderId < 0)) delete c.cart[k]; });
    [...live, ...closed].reverse().forEach(o => (o.items || []).forEach(i => {
      if (i.status !== 'cancelled') c.cart[`db_${i.id}`] = _rstPosSentLine(i, o.id, STATUS[o.status] ? o.status : 'served');
    }));

    c.orders     = orders;
    c.scWaived   = orders.some(o => o.service_charge_waived);
    c.paidAmount = cents(orders.reduce((s, o) => s + (Number(o.paid_amount) || 0), 0));
    _rstPos.activeOrders[key] = orders.find(o => o.status !== 'paid') || null;

    // Details: take the server's unless they were changed here and not saved
    const first  = orders[orders.length - 1];
    const fee    = orders.find(o => Number(o.delivery_fee) > 0);
    c.feeOrderId = (fee || first).id;
    window.RstDelivery.fromOrder(c, first, first.order_type === 'delivery');
    Object.assign(c, { stayId: first.stay_id || null, roomName: first.room_name || '' }); // the hotel can move the guest
    const server = { delFee: fee ? String(Number(fee.delivery_fee)) : '' };
    Object.entries(FIELDS).forEach(([f, col]) => { server[f] = String((fee || first)[col] || ''); });
    Object.entries(server).forEach(([f, value]) => {
      if (c[f] === (c.saved[f] ?? '')) c[f] = value;
      c.saved[f] = value;
    });
    return signature(c) !== before;
  }

  const signature = c => JSON.stringify([
    linesOf(c, 'ordered'), c.scWaived, c.paidAmount, c.orders.map(o => [o.discount_amount, o.discount_label, o.discount_type]), c.custName, c.custPhone, c.delAddress, c.delFee, c.delRider, c.delRef, c.service, c.priceType, c.roomName,
  ]);

  /** The details in this cart are now on the server. */
  function markSaved(c) {
    ['delFee', ...Object.keys(FIELDS)].forEach(f => { c.saved[f] = c[f]; });
  }

  // ── Changes made on this till ────────────────────────────────────────────
  /** Dishes were sent from this tab. order: the new order, or null when they joined one that was waiting. */
  function sent(tabKey, order) {
    const c = _rstPos.carts[tabKey];
    if (!order) {
      const id = _rstPos.activeOrders[tabKey]?.id;
      c.orders.forEach(o => { if (o.id === id) o.total = null; }); // out of date until the list is read again
      load();
      return;
    }

    c.orders.unshift(order);
    window.RstDelivery.fromOrder(c, order, order.order_type === 'delivery');
    markSaved(c);
    const key = `${_rstPosBaseTab(tabKey)}:${order.bill_order_id || order.id}`;
    if (key !== tabKey) {
      let target = c;
      if (billId(tabKey)) {
        // The bill was paid on another till a moment ago: these dishes are on a bill of their own
        target = Object.assign(_rstPosNewCart(), {
          custName: c.custName, custPhone: c.custPhone, delAddress: c.delAddress, delRider: c.delRider, delRef: c.delRef,
          service: c.service, serviceName: c.serviceName, priceType: c.priceType, stayId: c.stayId, roomName: c.roomName,
          delFee: Number(order.delivery_fee) > 0 ? String(order.delivery_fee) : '', feeOrderId: order.id, scWaived: c.scWaived, orders: [order],
        });
        Object.entries(c.cart).forEach(([k, i]) => { if (i.status === 'new' || i.orderId === order.id) target.cart[k] = i; });
        markSaved(target);
      }
      _rstPos.carts[key]        = target;
      _rstPos.activeOrders[key] = order;
      delete _rstPos.carts[tabKey];
      delete _rstPos.activeOrders[tabKey];
      if (_rstPos.activeTab === tabKey) {
        _rstPos.activeTab = key;
        listOpen = false;
        _rstPosFillFields();
      }
    }
    load();
  }

  /** The bill is paid or cancelled. Dishes on it that were never sent go back to the new order. */
  function closeBill(key, elsewhere = false) {
    version++;
    const type = _rstPosBaseTab(key);
    const old  = _rstPos.carts[key];
    const here = _rstPos.activeTab === key;
    if (!elsewhere) [...(old?.orders || []), ...(_rstPay.tabKey === key ? _rstPay.orders : [])].forEach(o => paidHere.add(o.id));
    delete _rstPos.carts[key];
    delete _rstPos.activeOrders[key];

    const unsent = old ? Object.entries(old.cart).filter(([, i]) => i.status === 'new') : [];
    if (unsent.length) {
      const draft = _rstPosGetCart(type).cart;
      unsent.forEach(([k, i]) => { draft[draft[k] ? `${k}_${Date.now()}` : k] = i; });
      window.RstDelivery.repriceCart(_rstPosGetCart(type), type === 'delivery'); // the new order may be for another service
    }
    if (here) {
      _rstPos.activeTab = type;
      _rstPosFillFields();
      _rstPosSwitchTab(type, { compose: unsent.length > 0 });
    } else {
      render();
    }
    _rstPosRenderTabBar();

    if (elsewhere && (here || unsent.length)) {
      toast(`This order was paid or cancelled.${unsent.length ? ' Dishes you had not sent are in the new order.' : ''}`, 'info');
    }
    if (!elsewhere) load();
  }

  /** Orders of this tab changed here (a discount): take the server's copies, then read the bill again. */
  function ordersChanged(tabKey, list) {
    const c = _rstPos.carts[tabKey];
    if (c && list.length) {
      version++;
      const by = new Map(list.map(o => [o.id, o]));
      c.orders = c.orders.some(o => by.has(o.id)) ? c.orders.map(o => by.get(o.id) || o) : newest([...list, ...c.orders]);
      const active = _rstPos.activeOrders[tabKey];
      if (active && by.has(active.id)) _rstPos.activeOrders[tabKey] = by.get(active.id);
      if (_rstPosTabKey(_rstPos.activeTab) === tabKey) _rstPosRenderCart(); else render();
    }
    refresh(tabKey);
  }

  /** Read this tab's bill from the server again. */
  function refresh(tabKey) {
    if (isCounter(tabKey)) load(); else loadTable(tabKey);
  }

  /** A dish was taken off an order here. order: as the server has it now, null = just read it again. */
  function itemRemoved(tabKey, order) {
    const c = _rstPos.carts[tabKey];
    if (c && order) {
      version++;
      const gone = order.status === 'cancelled';
      Object.keys(c.cart).forEach(k => { if (c.cart[k].status === 'ordered' && c.cart[k].orderId === order.id) delete c.cart[k]; });
      if (!gone) (order.items || []).forEach(i => { c.cart[`db_${i.id}`] = _rstPosSentLine(i, order.id, order.status); });
      c.orders = c.orders.flatMap(o => (o.id !== order.id ? [o] : gone ? [] : [order]));
      if (_rstPos.activeOrders[tabKey]?.id === order.id) _rstPos.activeOrders[tabKey] = gone ? (c.orders.find(o => o.status !== 'paid') || null) : order;
      if (!linesOf(c, 'ordered').length) { _rstPosFinishBill(tabKey); return; }
      if (_rstPosTabKey(_rstPos.activeTab) === tabKey) _rstPosRenderCart();
      _rstPosRenderTabBar();
    }
    if (isCounter(tabKey)) load(); else loadTable(tabKey);
  }

  // ── What is showing ──────────────────────────────────────────────────────
  function opened(tab, compose) {
    listOpen = !compose && isCounter(tab) && !billId(tab) && billKeys(tab).length > 0;
  }

  function beforeAdd() {
    if (listOpen) _rstPosSwitchTab(_rstPos.activeTab, { compose: true });
  }

  /** For the tab bar: open orders of this type, or 1 when only a new one is being typed. */
  function summary(type) {
    const keys  = billKeys(type);
    const draft = Object.keys(_rstPos.carts[type]?.cart || {}).length ? 1 : 0;
    return { count: keys.length || draft, partPaid: keys.some(k => _rstPos.carts[k].paidAmount > 0) };
  }

  function billTotal(type, c) {
    if (c.orders.length && c.orders.every(o => o.total != null)) {
      return cents(c.orders.reduce((s, o) => s + Number(o.total), 0));
    }
    const sub = linesOf(c, 'ordered').reduce((s, i) => s + i.price * i.qty, 0);
    const off = window.RstDiscount.of(c, sub)?.amount || 0;
    const est = _rstEstimateCharges(sub, type, c.scWaived, off);
    return cents(sub - off + est.service + est.tax + (type === 'delivery' ? _rstPosDeliveryFee(c) : 0));
  }

  const numberOf = c => c.orders[c.orders.length - 1]?.order_number || 'Not uploaded yet';

  function rowHtml(type, key) {
    const c      = _rstPos.carts[key];
    const money  = v => formatMoney(v, { currency: _rstPos.currency });
    // The bill is only as far as its slowest dish
    const status = OPEN[Math.min(...linesOf(c, 'ordered').map(i => Math.max(0, OPEN.indexOf(i.kitchenStatus))), 3)];
    const unsent = linesOf(c, 'new').reduce((s, i) => s + i.qty, 0);
    const more   = c.orders.length - 1;
    const total  = billTotal(type, c);
    return `<button type="button" class="roo-row" data-key="${escHtml(key)}">
      <span class="roo-line">
        <strong class="roo-num">${escHtml(numberOf(c))}</strong>
        ${more > 0 ? `<span class="roo-more" title="${more} more order${more > 1 ? 's' : ''} on this bill">+${more}</span>` : ''}
        <strong class="roo-total">${escHtml(money(Math.max(0, total - c.paidAmount)))}</strong>
      </span>
      <span class="roo-line roo-sub">
        <span class="roo-cust">${escHtml([c.roomName && window.RstRoomService.nameOf(c.roomName), c.custName || c.custPhone || (c.roomName ? '' : 'No name')].filter(Boolean).join(' · '))}</span>
        <span>${escHtml(_rstTimeAgo(c.orders[c.orders.length - 1]?.created_at))}</span>
      </span>
      ${type === 'delivery' && c.delAddress ? `<span class="roo-line roo-sub"><span class="roo-cust">${escHtml(c.delAddress)}</span></span>` : ''}
      <span class="roo-line">
        <span class="rst-poi-status-badge ${status}">${STATUS[status]}</span>
        ${window.RstDelivery.appOf(c.orders) ? `<span class="roo-service">${escHtml(window.RstDelivery.appOf(c.orders))}${c.delRef ? ` ${escHtml(c.delRef)}` : ''}</span>` : ''}
        ${c.paidAmount > 0 ? '<span class="rst-tbl-part">Part paid</span>' : ''}
        ${unsent ? `<span class="roo-unsent">${unsent} not sent</span>` : ''}
      </span>
    </button>`;
  }

  /** The panel's header and, when it is showing, the list. Runs on every cart redraw. */
  function render() {
    const tab  = _rstPos.activeTab;
    const pane = $('#rst-pos-cart');
    const list = $('#roo-list');
    if (!pane || !list) return;
    window.RstRoomService.draw();

    const type = isCounter(tab) ? _rstPosBaseTab(tab) : null;
    const bill = billId(tab);
    const keys = type ? billKeys(type) : [];
    if (!type || bill || !keys.length) listOpen = false;
    pane.classList.toggle('roo-open', listOpen);
    pane.classList.toggle('roo-bill', !!bill);
    $('#roo-back').style.display = type && !listOpen && keys.length ? '' : 'none';
    $('#roo-new').style.display  = bill ? '' : 'none';
    if (!type) return;

    const c = _rstPosGetCart(tab);
    $('#rst-pos-hdr-name').textContent = bill
      ? numberOf(c) + (c.orders.length > 1 ? ` +${c.orders.length - 1}` : '')
      : listOpen ? LABEL[type] : 'New order';
    const badge = $('#rst-pos-hdr-badge');
    badge.className     = `rst-pos-hdr-badge ${type}`;
    badge.textContent   = listOpen ? `${keys.length} open` : LABEL[type];
    badge.style.display = '';
    if (!listOpen) return;

    const typed = Object.values(_rstPosGetCart(type).cart).reduce((s, i) => s + i.qty, 0);
    const born  = k => { const o = _rstPos.carts[k].orders; return o.length ? rank(o[o.length - 1]) : 0; };
    const html  = `<button type="button" class="roo-new-btn" data-new><i class="fa fa-plus"></i> ${typed ? `Continue new order (${typed} item${typed > 1 ? 's' : ''})` : 'New order'}</button>`
      + keys.sort((a, b) => born(b) - born(a)).map(k => rowHtml(type, k)).join('');
    // Redrawn every few seconds: leave it alone when nothing changed, so focus and hover stay
    if (list._html !== html) { list._html = html; list.innerHTML = html; }
  }

  function tick() {
    if (++ticks % 3 === 0) {
      load();
      if (!isCounter(_rstPos.activeTab)) loadTable(_rstPos.activeTab);
    }
    else if (listOpen) render();
  }

  // ── Take payment from the Orders screen ──────────────────────────────────
  /** Opens the payment window for the whole bill this order is on. */
  async function takePayment(order, btn) {
    if (btn.disabled) return;
    const label = btn.innerHTML;
    btn.disabled  = true;
    btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Loading';
    const fail = msg => {
      const a = $('#rst-od-alert');
      a.textContent = msg;
      a.style.display = '';
    };
    try {
      await _rstPosLoadSetup();
      _rstPos.currency ||= _rst.currency;

      const bill = order.bill_order_id || order.id;
      let res    = order.table ? await API.rstTableOrders(order.table.id) : await API.rstBillOrders(bill);
      let orders = res.status === 200 ? (res.body?.data || []) : [];
      if (!order.table) orders = orders.filter(o => (o.bill_order_id || o.id) === bill);
      if (res.offline || res.status !== 200) {
        // This PC may not have that list: take the order on its own
        if (!orders.some(o => o.id === order.id)) {
          res = await API.rstOrder(order.id);
          if (res.status !== 200) { fail(res.body?.message || 'Could not load the bill'); return; }
          orders = [res.body.data];
        }
      }
      orders = orders.filter(o => OPEN.includes(o.status));
      if (!orders.length) { fail('This bill is already paid or cancelled.'); return; }
      const cooking = orders.find(o => ['pending', 'preparing'].includes(o.status));
      if (cooking) {
        fail(`${cooking.order_number || 'Another order'} on this bill is still in the kitchen. Take payment when it is ready.`);
        return;
      }

      orders.sort((a, b) => a.id - b.id);
      const tabKey = order.table ? String(order.table.id)
        : LABEL[order.order_type] ? `${order.order_type}:${bill}` : null;
      const items = orders.flatMap(o => (o.items || []).filter(i => i.status !== 'cancelled')
        .map(i => _rstPosSentLine(i, o.id, 'served')));
      const cust = _rstPos.carts[tabKey] || {
        custName: orders[0].customer_name || '', custPhone: orders[0].customer_phone || '', delAddress: orders[0].delivery_address || '',
      };
      $('#rst-od-modal').style.display = 'none';
      _rstPosOpenPayment(orders.map(o => o.id), items, orders, { tabKey, cust, onPaid: () => rstLoadOrders() });
    } finally {
      btn.disabled  = false;
      btn.innerHTML = label;
    }
  }

  function compose(tab) {
    _rstPosSwitchTab(tab, { compose: true });
    window.RstRoomService.start();
  }

  $('#roo-list')?.addEventListener('click', e => {
    const row = e.target.closest('[data-key]');
    if (row) _rstPosSwitchTab(row.dataset.key);
    else if (e.target.closest('[data-new]')) compose(_rstPos.activeTab);
  });
  $('#roo-back')?.addEventListener('click', () => _rstPosSwitchTab(_rstPosBaseTab(_rstPos.activeTab)));
  $('#roo-new')?.addEventListener('click', () => compose(_rstPosBaseTab(_rstPos.activeTab)));

  window.RstOpenOrders = {
    load, loadTable, reset, tick, render, itemRemoved, ordersChanged, refresh, hold, opened, beforeAdd, summary, billId, sent, closeBill, markSaved, takePayment,
  };
})();
