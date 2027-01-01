'use strict';

// Restaurant delivery services: Own Delivery, Uber Eats, PickMe Food and the ones
// a business adds. The settings window, the prices of a menu item per service, and
// the service / price type pickers of the Restaurant POS and New Order window.
// Server side: Modules/Restaurant DeliveryServiceCatalog (same price rules).
window.RstDelivery = (() => {
  const OWN = 'own';
  const BUILT_IN = [
    { id: OWN, name: 'Own Delivery' },
    { id: 'uber_eats', name: 'Uber Eats' },
    { id: 'pickme_food', name: 'PickMe Food' },
  ].map(s => ({ ...s, built_in: true, is_active: true, is_default: s.id === OWN, file_manager_file_id: null, image_url: null }));
  const IMAGES = { uber_eats: 'img/delivery/uber-eats.webp', pickme_food: 'img/delivery/pickme-food.webp' };

  let list = BUILT_IN;
  let loaded = false;

  const r2 = v => Math.round((Number(v) || 0) * 100) / 100;
  const errorOf = (res, fallback) => Object.values(res.body?.errors || {}).flat()[0] || res.body?.message || fallback;

  /** Keep the services from a bootstrap response. */
  function take(d) {
    if (!Array.isArray(d?.delivery_services)) return;
    list   = d.delivery_services;
    loaded = true;
  }

  const active    = () => list.filter(s => s.is_active);
  const byId      = id => list.find(s => s.id === id) || null;
  const defaultId = () => (active().find(s => s.is_default) || active()[0])?.id || OWN;
  // Uber Eats and PickMe Food bring their own riders and collect the fee themselves
  const isMarket  = id => id === 'uber_eats' || id === 'pickme_food';

  function logo(s) {
    const src = IMAGES[s.id] || s.image_url;
    return `<span class="rds-logo${s.id === 'pickme_food' ? ' rds-logo-pickme' : ''}">${src
      ? `<img src="${escAttr(src)}" alt="">`
      : `<i class="fa ${s.id === OWN ? 'fa-motorcycle' : 'fa-truck-fast'}"></i>`}</span>`;
  }

  // ── Prices ───────────────────────────────────────────────────────────────
  /** What a dish costs through a service or at wholesale; normal = its menu or normal price. */
  function priceOf(dish, normal, service, type) {
    const own = (service && dish?.service_prices?.[service]) || {};
    let price = own.price ?? null;
    if (type === 'wholesale') price = own.wholesale ?? price ?? dish?.wholesale_price ?? null;
    return price === null ? normal : Number(price);
  }

  const priced = (items, service, type) =>
    items.map(i => ({ ...i, listPrice: i.price, price: priceOf(i, i.price, service, type) }));

  const dishes = () => new Map([..._rst.menuCats.flatMap(c => c.items || []), ...(_rst.looseItems || [])].map(i => [i.id, i]));

  /** Give lines that are not sent yet the prices of this service. idKey: where the line keeps its dish id. */
  function repriceLines(lines, idKey, service, type) {
    const all = dishes();
    lines.forEach(l => {
      const dish = l[idKey] && all.get(l[idKey]);
      if (!dish) return;
      const base = priceOf(dish, l.listPrice ?? l.basePrice, service, type);
      l.price     = r2(l.price + base - l.basePrice);
      l.basePrice = base;
    });
  }

  /** Is there a wholesale price anywhere? Without one the switch stays hidden. */
  const hasWholesale = () => [...dishes().values()].some(d =>
    d.wholesale_price != null || Object.values(d.service_prices || {}).some(p => p.wholesale != null));

  // ── Pickers (POS cart and New Order window) ──────────────────────────────
  const cardsHtml = picked => active().map(s => `
    <button type="button" role="radio" class="rds-card${s.id === picked ? ' on' : ''}" data-rds-pick="${escAttr(s.id)}" aria-checked="${s.id === picked}" title="${escAttr(s.name)}">
      ${logo(s)}<span>${escHtml(s.name)}</span></button>`).join('');

  const typeHtml = type => [['', 'Normal'], ['wholesale', 'Wholesale']].map(([v, l]) =>
    `<button type="button" role="radio" data-rds-type="${v}" class="${v === (type || '') ? 'active' : ''}" aria-checked="${v === (type || '')}">${l}</button>`).join('');

  /** Only write what changed: the cart is redrawn often, and focus has to stay. */
  function put(el, html) {
    if (el && el._html !== html) { el._html = html; el.innerHTML = html; }
  }

  const show = (el, on) => { if (el) el.style.display = on ? '' : 'none'; };

  // ── Restaurant POS ───────────────────────────────────────────────────────
  // Sent orders keep their service and prices, and so does what is added to the bill later
  const locked = c => c.orders.length > 0 || Object.values(c.cart).some(i => i.status === 'ordered');

  function serviceOf(c) {
    if (c.service && (locked(c) || byId(c.service)?.is_active)) return c.service;
    return locked(c) ? OWN : defaultId();
  }
  const nameOf   = c => (c.service && c.serviceName) || byId(serviceOf(c))?.name || 'Delivery';
  const isMarketCart = c => isMarket(serviceOf(c));

  /** The service and price type the open tab sells at. */
  function posPricing() {
    const c = _rstPosGetCart();
    return [_rstPosOrderType(_rstPos.activeTab) === 'delivery' ? serviceOf(c) : null, c.priceType || ''];
  }

  let shownFor = '';
  const posKey = () => `${_rstPosOrderType(_rstPos.activeTab)}|${posPricing().join('|')}`;

  function posItems(items) {
    shownFor = posKey();
    return priced(items, ...posPricing());
  }

  function repriceCart(c, delivery) {
    repriceLines(Object.values(c.cart).filter(i => i.status === 'new' && !i.productId), 'id', delivery ? serviceOf(c) : null, c.priceType || '');
  }

  let seen = { key: null, lines: 0 };

  /** The delivery fields push the items down on a short screen, so bring a line that was just added into view. */
  function showNewLine(c) {
    const lines = Object.values(c.cart).filter(i => i.status === 'new').length;
    const added = seen.key === _rstPos.activeTab && lines > seen.lines;
    seen = { key: _rstPos.activeTab, lines };
    if (added) requestAnimationFrame(() => { const el = $('#rst-pos-cart'); if (el) el.scrollTop = el.scrollHeight; });
  }

  /** Runs on every redraw of the cart: the pickers, the fields that fit the service, and the grid's prices. */
  function sync() {
    const c        = _rstPosGetCart();
    const delivery = _rstPosOrderType(_rstPos.activeTab) === 'delivery';
    const fixed    = locked(c);
    if (delivery) {
      showNewLine(c);
      const id     = serviceOf(c);
      const market = isMarket(id);
      put($('#rds-pos-pick'), fixed
        ? `<div class="rds-fixed">${logo(byId(id) || { id, name: nameOf(c) })}<span>${escHtml(nameOf(c))}</span></div>`
        : cardsHtml(id));
      show($('#rds-pos-ref-row'), id !== OWN);
      ['#rst-pos-del-address', '#rst-pos-del-fee'].forEach(s => show($(s)?.closest('.rst-pos-field-row'), !market));
      const addr = $('#rst-pos-del-address');
      if (addr) addr.placeholder = id === OWN ? 'Delivery address' : 'Delivery address (optional)';
    }
    const wholesale = c.priceType === 'wholesale';
    show($('#rds-pos-type-row'), wholesale || (!fixed && hasWholesale()));
    put($('#rds-pos-type'), fixed ? '<span class="rds-type-fixed">Wholesale</span>' : typeHtml(c.priceType));
    if (shownFor && shownFor !== posKey()) _rstPosShowMenu();
  }

  function posPick(change) {
    const c = _rstPosGetCart();
    if (locked(c)) return;
    Object.assign(c, change);
    repriceCart(c, _rstPosOrderType(_rstPos.activeTab) === 'delivery');
    _rstPosRenderCart(); // redraws the pickers and the grid too (sync)
  }

  /** What a new order from this cart is sent with. */
  function orderFields(c, delivery) {
    const id = serviceOf(c);
    return {
      ...(c.priceType === 'wholesale' ? { price_type: 'wholesale' } : {}),
      ...(delivery ? {
        delivery_service: id, delivery_service_name: nameOf(c),
        delivery_ref: id === OWN ? null : (c.delRef.trim() || null),
      } : {}),
    };
  }

  /** The service and price type of a bill, from its first order. */
  function fromOrder(c, order, delivery) {
    const service = delivery ? order.delivery_service || OWN : '';
    const type    = order.price_type || '';
    const moved   = c.service !== service || c.priceType !== type;
    Object.assign(c, { service, serviceName: order.delivery_service_name || '', priceType: type });
    if (moved) repriceCart(c, delivery);
  }

  /** Orders paid through the app, e.g. "Uber Eats"; '' when the restaurant takes the money itself. */
  function appOf(orders) {
    const o = orders[0];
    return o && orders.every(x => x.order_type === 'delivery' && x.delivery_service && x.delivery_service !== OWN)
      ? o.delivery_service_name || 'Delivery app' : '';
  }

  // ── New Order window ─────────────────────────────────────────────────────
  const om = { service: '', type: '', ref: '' };
  const omPricing = () => [_rstOmType() === 'delivery' ? omService() : null, om.type];
  function omService() { return om.service && byId(om.service)?.is_active ? om.service : defaultId(); }

  function omReset() {
    Object.assign(om, { service: '', type: '' });
    $('#rst-om-del-ref').value = '';
  }

  function omSync() {
    const id = omService();
    put($('#rds-om-pick'), cardsHtml(id));
    show($('#rds-om-ref-row'), id !== OWN);
    ['#rst-om-del-address', '#rst-om-del-fee', '#rst-om-del-rider'].forEach(s => show($(s).closest('.rom-row'), !isMarket(id)));
    $('#rst-om-del-address').placeholder = id === OWN ? 'Delivery address' : 'Delivery address (optional)';
    show($('#rds-om-type-wrap'), hasWholesale());
    put($('#rds-om-type'), typeHtml(om.type));
  }

  function omPick(change) {
    Object.assign(om, change);
    repriceLines(_rst.lines, 'menuItemId', ...omPricing());
    _rstOmShowMenu();
    _rstRenderLines();
  }

  function omFields() {
    const id = omService(), delivery = _rstOmType() === 'delivery';
    return {
      ...(om.type ? { price_type: om.type } : {}),
      ...(delivery ? {
        delivery_service: id, delivery_service_name: byId(id)?.name || null,
        delivery_ref: id === OWN ? null : ($('#rst-om-del-ref').value.trim() || null),
      } : {}),
    };
  }

  // ── Menu item window: Prices tab ─────────────────────────────────────────
  const mi = { wholesale: '', prices: {}, ready: false, seq: 0 };

  async function miLoad(item) {
    const seq = ++mi.seq;
    mi.wholesale = item?.wholesale_price ?? '';
    mi.prices    = JSON.parse(JSON.stringify(item?.service_prices || {}));
    mi.ready     = loaded;
    if (!loaded) {
      $('#rds-mi-body').innerHTML = '<div class="finance-loading"><i class="fa fa-spinner fa-spin"></i> Loading…</div>';
      const res = await API.rstDeliveryServices();
      if (seq !== mi.seq) return;
      if (res.status === 200) take({ delivery_services: res.body?.data });
      mi.ready = res.status === 200;
    }
    miRender();
  }

  /** What wholesale costs through a service while its own box is empty (same rule as priceOf). */
  const miWholesaleHint = id => String(mi.prices[id]?.price || mi.wholesale || 'None');

  function miRender() {
    const normal = $('#rst-mi-price').value;
    const box = (service, kind, value, hint, label) => `<input type="number" class="rt-form-input" min="0.01" step="0.01" data-wheel-blur
      data-rds-price="${escAttr(service)}" data-kind="${kind}" value="${escAttr(value ?? '')}" placeholder="${escAttr(hint)}" aria-label="${escAttr(label)}">`;
    $('#rds-mi-body').innerHTML = `
      <div class="rds-prices">
        <div class="rds-prices-head"><span></span><span>Price</span><span>Wholesale</span></div>
        <div class="rds-prices-row">
          <span class="rds-prices-name"><span class="rds-logo"><i class="fa fa-utensils"></i></span><span>Normal</span></span>
          <span class="rds-prices-normal" id="rds-mi-normal">${escHtml(normal || '0.00')}</span>
          ${box('', 'wholesale', mi.wholesale, 'None', 'Normal wholesale price')}
        </div>
        ${(mi.ready ? active() : []).map(s => `
        <div class="rds-prices-row">
          <span class="rds-prices-name">${logo(s)}<span title="${escAttr(s.name)}">${escHtml(s.name)}</span></span>
          ${box(s.id, 'price', mi.prices[s.id]?.price, normal || '0.00', `${s.name} price`)}
          ${box(s.id, 'wholesale', mi.prices[s.id]?.wholesale, miWholesaleHint(s.id), `${s.name} wholesale price`)}
        </div>`).join('')}
      </div>
      <p class="rds-hint">${mi.ready
        ? 'Leave a box empty to use the grey price. Wholesale is optional.'
        : 'The delivery services could not be loaded, so their prices stay as they are.'}</p>`;
  }

  /** {body} to save with the dish, or {error}. */
  function miCollect() {
    const bad = v => v !== '' && v != null && !(Number(v) >= 0.01);
    const num = v => (v === '' || v == null ? null : r2(v));
    if (bad(mi.wholesale) || Object.values(mi.prices).some(p => bad(p.price) || bad(p.wholesale))
      || [...$$('#rds-mi-body input')].some(i => i.validity.badInput)) {
      return { error: 'Prices must be more than 0. Leave a price empty if you do not need it.' };
    }
    const body = { wholesale_price: num(mi.wholesale) };
    if (mi.ready) {
      body.service_prices = Object.fromEntries(Object.entries(mi.prices).map(([id, p]) => [id, { price: num(p.price), wholesale: num(p.wholesale) }]));
    }
    return { body };
  }

  // ── Settings window ──────────────────────────────────────────────────────
  const ID = 'rst-delivery-modal';
  const w = { rows: [], start: '', edit: null, busy: false, opening: false };
  const overlay = () => document.getElementById(ID);
  const calm    = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const snapshot = () => JSON.stringify(w.rows);

  function build() {
    const el = document.createElement('div');
    el.id = ID;
    el.className = 'modal-overlay mac-overlay';
    el.style.display = 'none';
    el.innerHTML = `
      <div class="mac-window rss-window rds-window" role="dialog" aria-modal="true" aria-labelledby="rds-title" tabindex="-1" data-mac-glide>
        <div class="mac-titlebar">
          <div class="mac-title">
            <span class="mac-title-icon"><i class="fa fa-motorcycle"></i></span>
            <div style="min-width:0"><div class="mac-title-main" id="rds-title"></div></div>
          </div>
          <div class="mac-win-btns" style="margin-left:auto">
            <button type="button" class="mac-close-btn mac-zoom-btn" data-mac-zoom title="Full screen"><i class="fa fa-expand"></i></button>
            <button type="button" class="mac-close-btn" data-rds="close" data-mac-close title="Close (Esc)"><i class="fa fa-xmark"></i></button>
          </div>
        </div>
        <div class="mac-scroll rss-body" id="rds-body"></div>
        <div class="po-aim-footer mac-footer" id="rds-foot"></div>
      </div>`;
    document.body.appendChild(el);
    el.addEventListener('mousedown', e => { if (e.target === el) close(); });
    el.addEventListener('click', onClick);
    el.addEventListener('change', onChange);
    el.addEventListener('keydown', e => {
      if (e.key === 'Enter' && e.target.id === 'rds-name') { e.preventDefault(); applyEdit(); }
    });
    return el;
  }

  function draw(dir = 0) {
    const win = overlay().querySelector('.mac-window');
    const paint = () => {
      $('#rds-title').textContent = !w.edit ? 'Food delivery services' : w.edit.isNew ? 'Add delivery service' : 'Edit delivery service';
      $('#rds-body').innerHTML = `<div class="rss-alert mac-alert" id="rds-alert" role="alert" style="display:none"></div>${w.edit ? editHtml() : listHtml()}`;
      window.SearchSelect?.enhanceAll($('#rds-body'));
      $('#rds-foot').innerHTML = w.edit
        ? `<button type="button" class="po-btn-ghost" data-rds="back">Back</button>
           <button type="button" class="po-btn-primary" data-rds="apply">${w.edit.isNew ? 'Add' : 'Done'}</button>`
        : `<button type="button" class="po-btn-ghost" data-rds="close">Cancel</button>
           <button type="button" class="po-btn-primary" data-rds="save"><i class="fa fa-check"></i> Save</button>`;
      if (dir) $('#rds-body').scrollTop = 0;
    };
    if (!dir) { paint(); return; }
    macGlideSize(win, paint);
    if (!calm()) {
      $('#rds-body').animate([{ opacity: 0, transform: `translateX(${dir * 28}px)` }, { opacity: 1, transform: 'none' }],
        { duration: 300, easing: 'cubic-bezier(.2,.8,.2,1)' });
    }
    if (w.edit) setTimeout(() => $('#rds-name')?.focus(), 60);
  }

  function listHtml() {
    return `
      <div class="rss-group rds-list">
        ${w.rows.map((s, i) => `
          <div class="rss-row">
            <span class="rss-row-lbl">${logo(s)}<span class="rds-name">${escHtml(s.name)}</span></span>
            <span class="rds-row-acts">
              ${s.built_in ? '' : `<button type="button" class="rds-icon-btn" data-rds="edit" data-i="${i}" title="Edit" aria-label="Edit ${escAttr(s.name)}"><i class="fa fa-pen"></i></button>
                <button type="button" class="rds-icon-btn rds-icon-del" data-rds="delete" data-i="${i}" title="Delete" aria-label="Delete ${escAttr(s.name)}"><i class="fa fa-trash"></i></button>`}
              <input type="checkbox" role="switch" class="mac-switch" data-rds-on="${i}" aria-label="${escAttr(s.name)} on or off"${s.is_active ? ' checked' : ''}>
            </span>
          </div>`).join('')}
        <button type="button" class="rss-row rds-add" data-rds="add"><i class="fa fa-plus"></i> Add delivery service</button>
      </div>
      <div class="rss-group">
        <label class="rss-row"><span class="rss-row-lbl">Selected first</span>
          <select class="rss-select" id="rds-default">
            ${w.rows.map((s, i) => (s.is_active ? `<option value="${i}"${s.is_default ? ' selected' : ''}>${escHtml(s.name)}</option>` : '')).join('')}
          </select></label>
      </div>
      <p class="rss-note">Set the price of a dish for each service in Menu Items, under Prices.</p>`;
  }

  function editHtml() {
    const e = w.edit;
    return `
      <div class="rds-edit-top">
        ${logo(e.row)}
        <button type="button" class="po-btn-ghost" data-rds="image">${e.row.image_url ? 'Change image' : 'Choose image'}</button>
        ${e.row.image_url ? '<button type="button" class="po-btn-ghost" data-rds="noimage">Remove</button>' : ''}
      </div>
      <div class="rss-group">
        <label class="rss-row"><span class="rss-row-lbl">Name</span>
          <input type="text" class="rds-input" id="rds-name" maxlength="40" placeholder="Service name" value="${escAttr(e.row.name)}"></label>
      </div>
      ${e.isNew ? '' : '<div class="rss-group"><button type="button" class="rss-row rds-delete" data-rds="delete">Delete this service</button></div>'}`;
  }

  function fail(msg) {
    const a = $('#rds-alert');
    a.textContent = msg;
    a.style.display = '';
    a.scrollIntoView({ block: 'nearest' });
  }

  function applyEdit() {
    const e = w.edit;
    const name = $('#rds-name').value.trim();
    if (!name) return fail('Enter a name.');
    if (w.rows.some((s, i) => i !== e.index && s.name.toLowerCase() === name.toLowerCase())) return fail(`There is already a service called ${name}.`);
    const row = { ...e.row, name };
    if (e.isNew) w.rows.push(row); else w.rows[e.index] = row;
    w.edit = null;
    draw(-1);
  }

  /** The default has to be one that is on. */
  function fixDefault() {
    if (!w.rows.some(s => s.is_default && s.is_active)) {
      const first = w.rows.find(s => s.is_active);
      w.rows.forEach(s => { s.is_default = s === first; });
    }
  }

  async function save(btn) {
    if (w.busy) return;
    if (!w.rows.some(s => s.is_active)) return fail('Keep at least one delivery service on.');
    w.busy = true;
    const done = _rstPoBtnBusy(btn, 'Saving');
    // New ones have no id yet, so the default travels by place when it is one of them
    const def = w.rows.findIndex(s => s.is_default);
    const services = w.rows.map(({ id, name, is_active, file_manager_file_id }) => ({ id: id || null, name, is_active, file_manager_file_id }));
    let res;
    try {
      res = await API.rstSaveDeliveryServices({ services, default_id: w.rows[def]?.id || null });
      if (res.status === 200 && !w.rows[def]?.id) {
        const now = res.body?.data || [];
        const id  = now.find(s => s.name === w.rows[def].name)?.id;
        res = await API.rstSaveDeliveryServices({ services: now, default_id: id });
      }
    } finally {
      w.busy = false;
      done();
    }
    if (res.status !== 200) return fail(errorOf(res, 'Could not save the delivery services.'));
    take({ delivery_services: res.body?.data });
    _rst.bootstrapLoaded = false; // the POS reads the setup again
    w.start = snapshot();
    toast('Delivery services saved', 'success');
    close();
  }

  async function onClick(ev) {
    const btn = ev.target.closest('[data-rds]');
    if (!btn || w.busy) return;
    const act = btn.dataset.rds;
    if (act === 'close') close();
    else if (act === 'save') save(btn);
    else if (act === 'add') {
      w.edit = { isNew: true, index: -1, row: { id: null, name: '', built_in: false, is_active: true, is_default: false, file_manager_file_id: null, image_url: null } };
      draw(1);
    } else if (act === 'edit') {
      const index = Number(btn.dataset.i);
      w.edit = { isNew: false, index, row: { ...w.rows[index] } };
      draw(1);
    } else if (act === 'back') { w.edit = null; draw(-1); }
    else if (act === 'apply') applyEdit();
    else if (act === 'image') {
      openImgPicker((fileId, url) => {
        if (!w.edit) return;
        Object.assign(w.edit.row, { file_manager_file_id: fileId, image_url: url, name: $('#rds-name').value });
        draw();
      });
    } else if (act === 'noimage') {
      Object.assign(w.edit.row, { file_manager_file_id: null, image_url: null, name: $('#rds-name').value });
      draw();
    } else if (act === 'delete') {
      // From the bin on a row, or from the edit screen
      const editing = !!w.edit;
      const index = editing ? w.edit.index : Number(btn.dataset.i);
      const row = w.rows[index];
      if (!w.rows.some(s => s !== row && s.is_active)) return fail('Keep at least one delivery service on.');
      if (!await _rstAsk(`Delete ${row.name}?`, 'It is removed when you press Save, and the prices set for it are lost. Past orders keep its name.', 'Delete')) return;
      w.rows.splice(index, 1);
      fixDefault();
      w.edit = null;
      draw(editing ? -1 : 0);
    }
  }

  function onChange(ev) {
    const i = ev.target.dataset.rdsOn;
    if (i !== undefined) {
      if (!ev.target.checked && w.rows.filter(s => s.is_active).length === 1) {
        ev.target.checked = true;
        fail('Keep at least one delivery service on.');
        return;
      }
      w.rows[i].is_active = ev.target.checked;
      fixDefault();
      draw();
      overlay().querySelector(`[data-rds-on="${i}"]`)?.focus();
    } else if (ev.target.id === 'rds-default') {
      w.rows.forEach((s, n) => { s.is_default = n === Number(ev.target.value); });
    }
  }

  async function close() {
    const el = overlay();
    if (!el || el.style.display === 'none' || w.busy) return;
    if ((w.edit || snapshot() !== w.start)
      && !await _rstAsk('Close without saving?', 'Your changes to the delivery services will be lost.', 'Discard')) return;
    _rstPoWinHide(el);
  }

  async function open() {
    if (w.opening) return;
    w.opening = true;
    let res;
    try { res = await API.rstDeliveryServices(); } finally { w.opening = false; }
    if (res.status !== 200) { toast(errorOf(res, 'Could not load the delivery services'), 'error'); return; }
    take({ delivery_services: res.body?.data });
    w.rows  = list.map(s => ({ ...s }));
    w.start = snapshot();
    w.edit  = null;
    const el = overlay() || build();
    draw();
    _rstPoWinShow(el);
    el.querySelector('.mac-window').focus();
  }

  // ── Events ───────────────────────────────────────────────────────────────
  $('#rb-rst-delivery')?.addEventListener('click', open);

  const onPick = (el, fn) => el?.addEventListener('click', e => {
    const card = e.target.closest('[data-rds-pick]'), type = e.target.closest('[data-rds-type]');
    if (card) fn({ service: card.dataset.rdsPick });
    else if (type) fn(type.dataset.rdsType);
    if (card || type) el.querySelector('[aria-checked="true"]')?.focus();
  });
  onPick($('#rds-pos-pick'), posPick);
  onPick($('#rds-pos-type'), v => posPick({ priceType: v }));
  onPick($('#rds-om-pick'), omPick);
  onPick($('#rds-om-type'), v => omPick({ type: v }));

  $('#rds-mi-body')?.addEventListener('input', e => {
    const { rdsPrice: id, kind } = e.target.dataset;
    if (id === undefined) return;
    if (!id) mi.wholesale = e.target.value;
    else (mi.prices[id] ||= {})[kind] = e.target.value;
    $$('#rds-mi-body [data-kind="wholesale"]').forEach(i => {
      if (i.dataset.rdsPrice) i.placeholder = miWholesaleHint(i.dataset.rdsPrice);
    });
  });
  $('#rst-mi-price')?.addEventListener('input', () => {
    const normal = $('#rst-mi-price').value || '0.00';
    if ($('#rds-mi-normal')) $('#rds-mi-normal').textContent = normal;
    $$('#rds-mi-body [data-kind="price"]').forEach(i => { i.placeholder = normal; });
  });
  $('#rds-mi-open')?.addEventListener('click', () => $('.rst-mi-right-tab[data-tab="prices"]')?.click());

  return {
    OWN, take, open, priceOf, priced, posItems, sync, repriceCart, orderFields, fromOrder, serviceOf, isMarketCart, appOf,
    omReset, omSync, omPricing, omService, omFields, repriceLines, isMarket,
    editor: { load: miLoad, collect: miCollect },
  };
})();
