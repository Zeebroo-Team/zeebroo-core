'use strict';

// ── Touch POS tile layout (POS Lite) ───────────────────────────────────────
// Ported from the main desktop app (electron_app/renderer/js/touch-pos.js).
// With POS Layout = Touch (body.touch-layout, css/touch.css) the till turns into
// a tile screen: customer card, cart and totals on the left; category tiles,
// product tiles, action tiles and a Pay bar on the right.
//
// The layout is a per-device setting: config.json `pos_layout` ('default' |
// 'touch'), set in Settings > General or the account menu (js/navbar.js).
//
// Every tile runs an action the till already has (the functions and buttons
// pos.js wires up), so there is nothing new on the server side. A tile's
// data-src names the button it stands in for: when that button is hidden
// (e.g. Add Product for cashiers, see role-guard.js), the tile is hidden too.
//
// pos.js calls window.tposRefresh() after the cart or the customer changes.
// Loaded after pos.js, so its top-level state (cart, selectedCustomer) and
// functions are in scope here.

(() => {
  const $ = (sel) => document.querySelector(sel);
  const isTouch = () => document.body.classList.contains('touch-layout');

  // ── Layout switch ──
  window.applyPosLayout = function applyPosLayout(layout) {
    document.body.classList.toggle('touch-layout', layout === 'touch');
    window.tposRefresh();
    window.dispatchEvent(new Event('resize')); // category arrows re-measure the chip row
  };

  // ── Actions ──
  const ACTIONS = {
    'customer':     () => openCustomerPickerModal(),
    'add-customer': () => { openCustomerPickerModal(); openCustomerQuickAdd(''); },
    'return':       () => openRefundModal(),
    'eod':          () => $('#end-of-day-btn')?.click(),
    'gift-card':    () => openGiftCheckModal(),
    'coupon':       () => openCouponCheckModal(),
    'scan':         () => { searchInput.focus(); searchInput.select(); },
    'add-product':  () => $('#add-product-btn')?.click(),
    'last-receipt': () => showLastReceipt(),
    'refresh':      () => { loadCategories(); loadProducts(searchInput.value.trim()); },
    'fullscreen':   () => window.electronAPI.toggleFullscreen?.(),
    'clear':        () => clearSale(),
    'pay':          () => pay(),
    'cust-purchases': () => { cust.showPurchases = !cust.showPurchases; renderCustomerCard(); },
    'cust-remove':  () => clearCustomerSelection(),
  };

  function showLastReceipt() {
    if (!window._tposLastSale) { showToast(t('No sale has been completed on this till yet')); return; }
    showReceiptModal(window._tposLastSale);
  }

  function pay() {
    if (!cart.length) { showToast(t('Add an item to the cart first')); return; }
    openCheckoutModal();
  }

  // The Clear sale tile is a large target, so it asks first when the cart has items.
  let clearAsking = false;
  async function clearSale() {
    const count = cart.reduce((s, c) => s + (Number(c.qty) || 0), 0);
    if (!count) { showToast(t('Cart is already empty')); return; }
    if (clearAsking) return;
    clearAsking = true;
    try {
      const ok = await window.zeebrooConfirm(
        t('{n} item(s) will be removed from the cart.', { n: +count.toFixed(2) }),
        { title: t('Clear this sale?'), okText: t('Clear sale'), tone: 'danger' },
      );
      if (!ok) return;
      cart = [];
      renderCart();
    } finally {
      clearAsking = false;
    }
  }

  document.querySelector('.body')?.addEventListener('click', (e) => {
    const el = e.target.closest('[data-tpos]');
    if (!el || el.disabled) return;
    const run = ACTIONS[el.dataset.tpos];
    if (run) run();
  });

  // ── Permission mirroring ──
  function sourceHidden(sel) {
    const el = document.querySelector(sel);
    return !el || getComputedStyle(el).display === 'none';
  }

  function syncTiles() {
    document.querySelectorAll('.body [data-src]').forEach((tile) => {
      const hidden = tile.dataset.src.split('|').some((sel) => sourceHidden(sel.trim()));
      tile.style.display = hidden ? 'none' : '';
    });
  }

  // ── Customer card ──
  // Visits and credit come from GET /customers/{id} (sales_count, credit_*,
  // recent_sales), fetched once per selected customer and only in Touch layout.
  let cust = { id: null, status: 'idle', data: null, showPurchases: false };

  async function loadCustomer(id) {
    cust = { id, status: 'loading', data: null, showPurchases: false };
    let res = null;
    try { res = await API.customer(id); } catch { res = null; }
    if (cust.id !== id) return;
    cust.status = res && res.status === 200 ? 'ok' : 'error';
    cust.data = res?.body?.data || null;
    renderCustomerCard();
  }

  const amount = (v) => (v === null || v === undefined || v === '') ? '-' : money(v);

  function initials(name) {
    const parts = String(name || '').trim().split(/\s+/).filter(Boolean);
    if (!parts.length) return '?';
    return ((parts[0][0] || '') + (parts.length > 1 ? parts[parts.length - 1][0] : '')).toUpperCase();
  }

  function renderCustomerCard() {
    const card = $('#tpos-cust-card');
    if (!card) return;
    const c = selectedCustomer;

    if (!c) {
      if (cust.id !== null) cust = { id: null, status: 'idle', data: null, showPurchases: false };
      card.className = 'tpos-cust is-empty';
      card.innerHTML = `
        <div class="tpos-cust-top">
          <div class="tpos-cust-avatar"><i class="fa-solid fa-user"></i></div>
          <div class="tpos-cust-id">
            <div class="tpos-cust-name">${esc(t('Walk-in customer'))}</div>
            <div class="tpos-cust-sub">${esc(t('No customer on this sale'))}</div>
          </div>
          <button type="button" class="tpos-cust-pick" data-tpos="customer"><i class="fa-solid fa-user-plus"></i> ${esc(t('Select'))}</button>
        </div>`;
      return;
    }

    if (cust.id !== c.id && isTouch()) loadCustomer(c.id);
    const mine = cust.id === c.id ? cust : null;
    const d = mine?.status === 'ok' ? mine.data : null;
    const loading = !mine || mine.status === 'loading';
    const stat = (v) => loading ? '<i class="fa-solid fa-spinner fa-spin"></i>' : esc(v);
    const name = c.name || c.label || '';

    const sub = [c.phone, d?.category_name].filter(Boolean).map(esc).join(' · ') || esc(t('Customer'));

    let purchases = '';
    if (mine?.showPurchases) {
      const sales = d?.recent_sales || [];
      purchases = `<div class="tpos-cust-purchases">${
        loading ? '<div class="tpos-cust-pempty"><i class="fa-solid fa-spinner fa-spin"></i></div>'
        : mine.status === 'error' ? `<div class="tpos-cust-pempty">${esc(t('Could not load purchases'))}</div>`
        : !sales.length ? `<div class="tpos-cust-pempty">${esc(t('No purchases yet'))}</div>`
        : sales.map((s) => `
          <div class="tpos-cust-prow">
            <span class="tpos-cust-pno">${esc(s.sale_number || `#${s.id}`)}</span>
            <span class="tpos-cust-pdate">${esc(String(s.sold_at || '').slice(0, 10))}</span>
            <span class="tpos-cust-ptotal">${esc(money(s.total))}</span>
          </div>`).join('')
      }</div>`;
    }

    card.className = 'tpos-cust';
    card.innerHTML = `
      <div class="tpos-cust-top">
        <div class="tpos-cust-avatar">${esc(initials(name))}</div>
        <div class="tpos-cust-id">
          <div class="tpos-cust-name">${esc(name)}</div>
          <div class="tpos-cust-sub">${sub}</div>
        </div>
        <button type="button" class="tpos-cust-x" data-tpos="cust-remove" title="${esc(t('Remove customer'))}"><i class="fa-solid fa-xmark"></i></button>
      </div>
      <div class="tpos-cust-stats">
        <div><span>${esc(t('Visits'))}</span><strong>${stat(d ? (d.sales_count ?? 0) : '-')}</strong></div>
        <div><span>${esc(t('Credit due'))}</span><strong>${stat(amount(d?.credit_outstanding))}</strong></div>
        <div><span>${esc(t('Credit left'))}</span><strong>${stat(d && d.credit_limit === null ? t('No limit') : amount(d?.credit_available))}</strong></div>
      </div>
      <div class="tpos-cust-btns">
        <button type="button" class="tpos-cust-btn tpos-cust-btn--change" data-tpos="customer">${esc(t('Change'))}</button>
        <button type="button" class="tpos-cust-btn tpos-cust-btn--purch${mine?.showPurchases ? ' is-on' : ''}" data-tpos="cust-purchases">${esc(t('Purchases'))}</button>
      </div>
      ${purchases}`;
  }

  // ── Pay bar ──
  function renderPayBar() {
    const subtotal = cart.reduce((s, c) => s + lineTotal(c), 0);
    const total = subtotal - discountAmountFor(subtotal);
    $('#tpos-pay')?.classList.toggle('is-empty', !cart.length);
    const amt = $('#tpos-pay-total');
    if (amt) amt.textContent = money(total);
  }

  window.tposRefresh = function tposRefresh() {
    if (!isTouch()) return;
    syncTiles();
    renderPayBar();
    renderCustomerCard();
  };

  // Apply the saved layout for this device
  window.electronAPI.getConfig()
    .then((cfg) => window.applyPosLayout(cfg?.pos_layout === 'touch' ? 'touch' : 'default'))
    .catch(() => {});
  // role-guard.js adds body.cashier-mode after reading the config: re-check the tiles
  new MutationObserver(() => window.tposRefresh())
    .observe(document.body, { attributes: true, attributeFilter: ['class'] });
})();
