'use strict';

const grid = document.getElementById('product-grid');
const searchInput = document.getElementById('search-input');
const chipRowEl = document.getElementById('chip-row');
const cartItemsEl = document.getElementById('cart-items');
const sumItemsEl = document.getElementById('sum-items');
const sumTotalEl = document.getElementById('sum-total');
const discountRow = document.getElementById('discount-row');
const discountInput = document.getElementById('discount-input');
const discountTypeToggle = document.getElementById('discount-type-toggle');
const discountTypeFlatBtn = document.getElementById('discount-type-flat-btn');
let discountType = 'percent'; // 'percent' | 'flat' — which unit discount-input's value is in
const checkoutBtn = document.getElementById('checkout-btn');
const toastEl = document.getElementById('toast');

// Add Product modal
const addProductBtn = document.getElementById('add-product-btn');
const addProductModal = document.getElementById('add-product-modal');
const apNameInput = document.getElementById('ap-name');
const apSkuInput = document.getElementById('ap-sku');
const apSkuGenBtn = document.getElementById('ap-sku-gen');
const apStockInput = document.getElementById('ap-stock');
const apCostInput = document.getElementById('ap-cost');
const apPriceInput = document.getElementById('ap-price');
const apErrorEl = document.getElementById('ap-error');
const apSaveBtn = document.getElementById('ap-save-btn');

// Quick setup modal (price + opening stock for an unpriced product)
const quickSetupModal = document.getElementById('quick-setup-modal');
const qsNameEl = document.getElementById('qs-name');
const qsPriceInput = document.getElementById('qs-price');
const qsCostInput = document.getElementById('qs-cost');
const qsStockInput = document.getElementById('qs-stock');
const qsErrorEl = document.getElementById('qs-error');
const qsSaveBtn = document.getElementById('qs-save-btn');

// Customer select (lives inside the customer-picker modal)
const customerPickerModal = document.getElementById('customer-picker-modal');
const customerChipEl = document.getElementById('customer-chip');
const customerChipLabelEl = document.getElementById('customer-chip-label');
const customerClearBtn = document.getElementById('customer-clear');
const customerSearchWrapEl = document.getElementById('customer-search-wrap');
const customerSearchInputEl = document.getElementById('customer-search-input');
const customerDropdownEl = document.getElementById('customer-dropdown');
const customerQuickaddEl = document.getElementById('customer-quickadd');
const qaNameInput = document.getElementById('qa-name');
const qaPhoneInput = document.getElementById('qa-phone');
const qaCancelBtn = document.getElementById('qa-cancel');
const qaSaveBtn = document.getElementById('qa-save');

// Checkout modal
const checkoutModal = document.getElementById('checkout-modal');
const coSubtotalEl = document.getElementById('co-subtotal');
const coItemDiscountRowEl = document.getElementById('co-item-discount-row');
const coItemDiscountEl = document.getElementById('co-item-discount');
const coSaveRowEl = document.getElementById('co-save-row');
const coSaveEl = document.getElementById('co-save');
const coGrandTotalEl = document.getElementById('co-grand-total');
const coItemCountEl = document.getElementById('co-item-count');
const orderItemsBodyEl = document.getElementById('order-items-body');
const coSubtotalFootEl = document.getElementById('co-subtotal-foot');
const checkoutCustomerEmptyEl = document.getElementById('checkout-customer-empty');
const checkoutCustomerChipEl = document.getElementById('checkout-customer-chip');
const checkoutCustomerChipLabelEl = document.getElementById('checkout-customer-chip-label');
const checkoutCustomerSelectBtn = document.getElementById('checkout-customer-select-btn');
const checkoutCustomerChangeBtn = document.getElementById('checkout-customer-change-btn');
const checkoutCustomerRemoveBtn = document.getElementById('checkout-customer-remove-btn');
const cartCustomerEmptyEl = document.getElementById('cart-customer-empty');
const cartCustomerChipEl = document.getElementById('cart-customer-chip');
const cartCustomerChipLabelEl = document.getElementById('cart-customer-chip-label');
const cartCustomerSelectBtn = document.getElementById('cart-customer-select-btn');
const cartCustomerChangeBtn = document.getElementById('cart-customer-change-btn');
const cartCustomerRemoveBtn = document.getElementById('cart-customer-remove-btn');
const tenderSection = document.getElementById('tender-section');
const amountReceivedInput = document.getElementById('amount-received-input');
const coAmountDueEl = document.getElementById('co-amount-due');
const coChangeEl = document.getElementById('co-change');
const numpadEl = document.getElementById('numpad');
const exactAmountBtn = document.getElementById('exact-amount-btn');
const clearAmountBtn = document.getElementById('clear-amount-btn');
const checkoutNoteInput = document.getElementById('checkout-note-input');
const checkoutCompleteBtn = document.getElementById('checkout-complete-btn');

// Rental picker
const rentalModal = document.getElementById('rental-modal');
const rentalSubtitleEl = document.getElementById('rental-subtitle');
const rentalDateInput = document.getElementById('rental-date-input');
const rentalDaysLabel = document.getElementById('rental-days-label');
const rentalTotalLabel = document.getElementById('rental-total-label');
const rentalErrorEl = document.getElementById('rental-error');
const rentalConfirmBtn = document.getElementById('rental-confirm-btn');

// Sale-completed receipt/invoice modal
const receiptModal = document.getElementById('receipt-modal');
const receiptSaleNumberEl = document.getElementById('receipt-sale-number');
const receiptPreviewEl = document.getElementById('receipt-preview');
const receiptPrintBtn = document.getElementById('receipt-print-btn');
const receiptDownloadBtn = document.getElementById('receipt-download-btn');
const receiptWhatsappBtn = document.getElementById('receipt-whatsapp-btn');

// Dynamic pricing picker
const dynamicModal = document.getElementById('dynamic-modal');
const dynamicSubtitleEl = document.getElementById('dynamic-subtitle');
const dynamicLabelEl = document.getElementById('dynamic-input-label');
const dynamicAmountInput = document.getElementById('dynamic-amount-input');
const dynamicHintEl = document.getElementById('dynamic-hint');
const dynamicErrorEl = document.getElementById('dynamic-error');
const dynamicConfirmBtn = document.getElementById('dynamic-confirm-btn');

// Return & Refund
const returnRefundBtn = document.getElementById('return-refund-btn');
const refundModal = document.getElementById('refund-modal');
const rfndSearchInput = document.getElementById('rfnd-search');
const rfndSaleListEl = document.getElementById('rfnd-sale-list');
const rfndDetailEmptyEl = document.getElementById('rfnd-detail-empty');
const rfndDetailViewEl = document.getElementById('rfnd-detail-view');
const rfndSaleSummaryEl = document.getElementById('rfnd-sale-summary');
const rfndSelectAllInput = document.getElementById('rfnd-select-all');
const rfndItemsListEl = document.getElementById('rfnd-items-list');
const rfndAccountRow = document.getElementById('rfnd-account-row');
const rfndAccountSelect = document.getElementById('rfnd-account-select');
const rfndReasonSelect = document.getElementById('rfnd-reason');
const rfndTotalDisplayEl = document.getElementById('rfnd-total-display');
const rfndAlertEl = document.getElementById('rfnd-alert');
const rfndSubmitBtn = document.getElementById('rfnd-submit');

// Cash Drawer: Open Shift / End of Day / Withdraw Cash
const endOfDayBtn = document.getElementById('end-of-day-btn');
const shiftOpenModal = document.getElementById('shift-open-modal');
const shiftOpenAmountInput = document.getElementById('shift-open-amount');
const shiftOpenErrorEl = document.getElementById('shift-open-error');
const shiftOpenSkipBtn = document.getElementById('shift-open-skip-btn');
const shiftOpenConfirmBtn = document.getElementById('shift-open-confirm-btn');
const eodModal = document.getElementById('eod-modal');
const eodModalBodyEl = document.getElementById('eod-modal-body');
const cashWithdrawModal = document.getElementById('cash-withdraw-modal');
const cashWithdrawBalanceHintEl = document.getElementById('cash-withdraw-balance-hint');
const cashWithdrawAmountInput = document.getElementById('cash-withdraw-amount');
const cashWithdrawNoteInput = document.getElementById('cash-withdraw-note');
const cashWithdrawErrorEl = document.getElementById('cash-withdraw-error');
const cashWithdrawConfirmBtn = document.getElementById('cash-withdraw-confirm-btn');
const cashWithdrawAllBtn = document.getElementById('cash-withdraw-all-btn');
const passwordConfirmModal = document.getElementById('password-confirm-modal');
const passwordConfirmInput = document.getElementById('password-confirm-input');
const passwordConfirmErrorEl = document.getElementById('password-confirm-error');
const passwordConfirmBtn = document.getElementById('password-confirm-btn');

let products = [];
let cart = []; // { cartKey, product_id, name, price, customPrice, qty, stock, isRental?, isDynamic?, ... }
let paymentMethod = 'cash';
let creditInfo = { customerId: null, data: null }; // the selected customer's credit summary (credit checkout)
let searchDebounce = null;
let posSettings = {}; // POS/Sale settings from the General tab (Settings → General)
// Receipt Layout Editor saved (js/navbar.js) — next receipt uses the new layout/language
window.addEventListener('receipt-layout-saved', (e) => { posSettings = { ...posSettings, ...e.detail }; });
let posInvoiceSetup = {}; // Template/paper/margins/accent color/custom data from Settings → Invoice Setup
// Invoice Setup saved (js/navbar.js) — next invoice prints with the new setup
window.addEventListener('invoice-setup-saved', (e) => { posInvoiceSetup = e.detail || {}; });

let currentMode = 'products'; // 'products' | 'rental' | 'dynamic'
let categories = [];
let currentCategoryId = '';

let selectedCustomer = null; // { id, label }
let customerSearchDebounce = null;
let customerFocusedIndex = -1;
let lastCustomerResults = [];

function money(n) {
  const amount = (Number(n) || 0).toFixed(2);
  const currency = (posSettings.currency || 'LKR').toUpperCase();
  return posSettings.currency_position === 'before' ? `${currency} ${amount}` : `${amount} ${currency}`;
}

function esc(s) {
  return (s ?? '').toString().replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

function showToast(message, type = '') {
  toastEl.textContent = message;
  toastEl.className = `toast show ${type}`;
  clearTimeout(showToast._t);
  showToast._t = setTimeout(() => { toastEl.className = 'toast'; }, 3200);
}

// ── Header (account menu lives in js/navbar.js) ─────────────────────────
document.getElementById('back-btn').addEventListener('click', () => {
  window.location.href = 'dashboard.html';
});

// ── Mode tabs (Products / Rental / Dynamic) ─────────────────────────────
document.querySelectorAll('.mode-tab').forEach((btn) => {
  btn.addEventListener('click', () => {
    if (btn.classList.contains('active')) return;
    document.querySelectorAll('.mode-tab').forEach((b) => b.classList.remove('active'));
    btn.classList.add('active');
    currentMode = btn.dataset.mode;
    // Installments mode swaps the product grid for the plans list (js/installment-collect.js)
    const instEl = document.getElementById('pos-installments-section');
    const inInstallments = currentMode === 'installments';
    document.querySelector('.products-pane')?.classList.toggle('mode-installments', inInstallments);
    if (instEl) instEl.style.display = inInstallments ? '' : 'none';
    if (inInstallments) {
      window.InstallmentCollect?.mountPos(instEl);
      return;
    }
    loadProducts(searchInput.value.trim());
    focusSearch();
  });
});
// An installment sale took stock: refresh the cards
window.addEventListener('installments:sold', () => { if (currentMode !== 'installments') loadProducts(searchInput.value.trim()); });

// ── Category chips ──────────────────────────────────────────────────────
async function loadCategories() {
  const res = await API.posCategories();
  if (res.status !== 200) return;
  categories = res.body.data || [];
  renderChips();
}

function renderChips() {
  const chips = [`<button class="chip ${currentCategoryId === '' ? 'active' : ''}" data-category="">${t('All')}</button>`]
    .concat(categories.map((c) => `<button class="chip ${String(currentCategoryId) === String(c.id) ? 'active' : ''}" data-category="${c.id}">${esc(c.name)}</button>`));
  chipRowEl.innerHTML = chips.join('');
  chipRowEl.querySelectorAll('.chip').forEach((btn) => {
    btn.addEventListener('click', () => {
      currentCategoryId = btn.dataset.category || '';
      renderChips();
      loadProducts(searchInput.value.trim());
    });
  });
  updateChipArrows();
}

// Lets mouse users scroll the category row sideways (vertical wheel + click-drag),
// since touch already scrolls it natively.
function enableHorizontalScroll(el) {
  el.addEventListener('wheel', (e) => {
    if (e.deltaY === 0) return;
    el.scrollLeft += e.deltaY;
    e.preventDefault();
  }, { passive: false });

  let isDown = false;
  let dragMoved = false;
  let startX = 0;
  let startScrollLeft = 0;
  let capturedPointerId = null;

  el.addEventListener('pointerdown', (e) => {
    if (e.pointerType === 'touch') return;
    isDown = true;
    dragMoved = false;
    startX = e.clientX;
    startScrollLeft = el.scrollLeft;
  });
  el.addEventListener('pointermove', (e) => {
    if (!isDown) return;
    const dx = e.clientX - startX;
    if (!dragMoved && Math.abs(dx) > 3) {
      // Only start capturing once real dragging begins — capturing on every
      // pointerdown (even plain clicks) redirects the click to `el` instead
      // of the chip button, breaking category selection.
      dragMoved = true;
      capturedPointerId = e.pointerId;
      el.setPointerCapture(capturedPointerId);
    }
    if (dragMoved) el.scrollLeft = startScrollLeft - dx;
  });
  const endDrag = (e) => {
    if (!isDown) return;
    isDown = false;
    if (capturedPointerId !== null) {
      el.releasePointerCapture(capturedPointerId);
      capturedPointerId = null;
    }
    if (dragMoved) {
      // Suppress the click that follows a drag so it doesn't switch category.
      const suppressClick = (ev) => { ev.stopPropagation(); ev.preventDefault(); el.removeEventListener('click', suppressClick, true); };
      el.addEventListener('click', suppressClick, true);
    }
  };
  el.addEventListener('pointerup', endDrag);
  el.addEventListener('pointercancel', endDrag);
}
enableHorizontalScroll(chipRowEl);

// Left/right arrow buttons for scrolling the category row.
const chipArrowLeftEl = document.getElementById('chip-arrow-left');
const chipArrowRightEl = document.getElementById('chip-arrow-right');
function updateChipArrows() {
  const maxScroll = chipRowEl.scrollWidth - chipRowEl.clientWidth;
  chipArrowLeftEl.disabled = chipRowEl.scrollLeft <= 1;
  chipArrowRightEl.disabled = chipRowEl.scrollLeft >= maxScroll - 1;
}
chipArrowLeftEl.addEventListener('click', () => {
  chipRowEl.scrollBy({ left: -160, behavior: 'smooth' });
});
chipArrowRightEl.addEventListener('click', () => {
  chipRowEl.scrollBy({ left: 160, behavior: 'smooth' });
});
chipRowEl.addEventListener('scroll', updateChipArrows);
window.addEventListener('resize', updateChipArrows);
const chipRowResizeObserver = new ResizeObserver(updateChipArrows);
chipRowResizeObserver.observe(chipRowEl);
updateChipArrows();

// ── Add Product modal (quick-add without leaving the register) ─────────
function openAddProductModal() {
  apNameInput.value = '';
  apSkuInput.value = '';
  apStockInput.value = '';
  apCostInput.value = '';
  apPriceInput.value = '';
  apErrorEl.classList.remove('show');
  addProductModal.classList.add('show');
  apNameInput.focus();
}
function closeAddProductModal() {
  addProductModal.classList.remove('show');
}
addProductBtn.addEventListener('click', openAddProductModal);
apSkuGenBtn.addEventListener('click', () => {
  const chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
  let s = 'PRD-';
  for (let i = 0; i < 8; i++) s += chars[Math.floor(Math.random() * chars.length)];
  apSkuInput.value = s;
});

async function saveAddProduct() {
  const name = apNameInput.value.trim();
  const price = parseFloat(apPriceInput.value);
  const cost = parseFloat(apCostInput.value);
  const stock = parseFloat(apStockInput.value);

  apErrorEl.classList.remove('show');
  if (!name) {
    apErrorEl.textContent = t('Product name is required.');
    apErrorEl.classList.add('show');
    return;
  }
  if (isNaN(price) || price < 0) {
    apErrorEl.textContent = t('Selling price must be 0 or more.');
    apErrorEl.classList.add('show');
    return;
  }

  const payload = {
    name,
    sku: apSkuInput.value.trim() || null,
    unit_price: price,
    cost_price: isNaN(cost) ? null : cost,
    stock_quantity: isNaN(stock) || stock < 0 ? 0 : stock,
  };

  apSaveBtn.disabled = true;
  try {
    const res = await API.createProduct(payload);
    if (res.status !== 200 && res.status !== 201) {
      const firstKey = res.body?.errors ? Object.keys(res.body.errors)[0] : null;
      apErrorEl.textContent = t(firstKey ? res.body.errors[firstKey][0] : (res.body?.message || 'Could not save product.'));
      apErrorEl.classList.add('show');
      return;
    }
    closeAddProductModal();
    showToast(t('{name} added.', { name: res.body.data?.name || name }), 'success');
    loadProducts(searchInput.value.trim());
  } finally {
    apSaveBtn.disabled = false;
  }
}
apSaveBtn.addEventListener('click', saveAddProduct);

// ── Quick setup: unpriced, unstocked product (e.g. from the SQL dump import) ──
// Clicking it asks for a selling price + opening stock, saves, then adds it to the cart.
function needsQuickSetup(p) {
  return !p.has_variants && !p.is_dynamic_pricing && !p.is_bundle && !p.is_rental && !p.is_subscription
    && (Number(p.unit_sell_price) || 0) <= 0
    && (Number(p.stock_quantity) || 0) <= 0;
}

let quickSetupProduct = null;

function openQuickSetupModal(product) {
  quickSetupProduct = product;
  qsNameEl.textContent = product.name;
  qsPriceInput.value = '';
  qsCostInput.value = '';
  qsStockInput.value = '';
  qsErrorEl.classList.remove('show');
  quickSetupModal.classList.add('show');
  qsPriceInput.focus();
}
function closeQuickSetupModal() {
  quickSetupModal.classList.remove('show');
  quickSetupProduct = null;
  focusSearch();
}

async function saveQuickSetup() {
  const product = quickSetupProduct;
  if (!product) return;
  const price = parseFloat(qsPriceInput.value);
  const cost = parseFloat(qsCostInput.value);
  const stock = parseFloat(qsStockInput.value);

  qsErrorEl.classList.remove('show');
  const fail = (msg, input) => {
    qsErrorEl.textContent = msg;
    qsErrorEl.classList.add('show');
    input?.focus();
  };
  if (!(price > 0)) return fail(t('Enter a selling price greater than 0.'), qsPriceInput);
  if (!(stock > 0)) return fail(t('Enter a starting stock greater than 0.'), qsStockInput);

  qsSaveBtn.disabled = true;
  try {
    const res = await API.quickSetupProduct(product.id, {
      unit_price: price,
      cost_price: isNaN(cost) ? null : cost,
      stock_quantity: stock,
    });
    if (res.status !== 200 || !res.body?.data) {
      const firstKey = res.body?.errors ? Object.keys(res.body.errors)[0] : null;
      return fail(t(firstKey ? res.body.errors[firstKey][0] : (res.body?.message || 'Could not set up product.')));
    }

    const updated = res.body.data;
    const idx = products.findIndex((p) => p.id === product.id);
    if (idx >= 0) products[idx] = updated; else products.push(updated);
    renderProducts();
    // The grid was re-rendered — point the fly-to-cart animation at the new card
    const newCard = grid.querySelector(`.product-card[data-id="${updated.id}"]`);
    if (newCard && flySrc?.productId === updated.id) flySrc.card = newCard;

    closeQuickSetupModal();
    showToast(t('{name} is ready to sell.', { name: updated.name }), 'success');
    if (!needsQuickSetup(updated)) routeAddToCart(updated.id);
  } finally {
    qsSaveBtn.disabled = false;
  }
}
qsSaveBtn.addEventListener('click', saveQuickSetup);
quickSetupModal.addEventListener('keydown', (e) => {
  if (e.key === 'Enter') { e.preventDefault(); saveQuickSetup(); }
});

// ── Products ────────────────────────────────────────────────────────────
function unitPrice(p) {
  return p.discounted_sell_price !== null && p.discounted_sell_price !== undefined
    ? p.discounted_sell_price
    : p.unit_sell_price;
}

function priceLabel(p) {
  if (p.has_variants && window.Variants) return Variants.priceRangeText(p, money);
  if (p.is_rental) return `${money(p.rental_daily_rate)}/${t('day')}`;
  if (p.is_dynamic_pricing) return p.dynamic_price_qty_linked ? t('Enter amount') : t('Set price');
  return money(unitPrice(p));
}

// Resolves a configured warranty duration string (e.g. "1 Year", "30 Days", "Lifetime")
// into a { type, date } pair — mirrors the web app's posResolveWarrantyFromDuration
// (Modules/Pos/resources/views/partials/pos-cart-layers-script.blade.php).
function resolveWarrantyFromDuration(duration) {
  const d = String(duration || '').trim();
  if (!d || d.toLowerCase() === 'lifetime') return { type: 'lifetime', date: null };
  const m = d.match(/^(\d+(?:\.\d+)?)\s*(day|days|week|weeks|month|months|year|years)$/i);
  if (m) {
    const n = parseFloat(m[1]);
    const unit = m[2].toLowerCase();
    const exp = new Date();
    if (unit.startsWith('day')) exp.setDate(exp.getDate() + Math.round(n));
    else if (unit.startsWith('week')) exp.setDate(exp.getDate() + Math.round(n * 7));
    else if (unit.startsWith('month')) exp.setMonth(exp.getMonth() + Math.round(n));
    else if (unit.startsWith('year')) exp.setFullYear(exp.getFullYear() + Math.round(n));
    return { type: 'date', date: exp.toISOString().slice(0, 10) };
  }
  return { type: 'lifetime', date: null };
}

function emptyProductsMessage() {
  if (currentMode === 'rental') return t('No rental products found.');
  if (currentMode === 'dynamic') return t('No dynamic-priced products found.');
  return t('No products found.');
}

function renderProducts() {
  // The grid lists main products only. Variant cards in `products` came from the
  // variant picker or a barcode scan and are kept just so they can be added to the cart.
  const shown = products.filter((p) => !p.parent_product_id);
  if (!shown.length) {
    grid.innerHTML = `<div class="empty-state">${emptyProductsMessage()}</div>`;
    return;
  }

  grid.innerHTML = shown.map((p) => {
    const needsSetup = needsQuickSetup(p);
    const outOfStock = !needsSetup && Number(p.stock_quantity) <= 0;
    const stockLabel = needsSetup
      ? `<i class="fa-solid fa-tag"></i> ${t('Set price & stock')}`
      : outOfStock ? t('Out of stock') : t('{n} left', { n: Math.floor(p.stock_quantity) });
    const thumb = p.image_url
      ? `<img src="${p.image_url}" alt="">`
      : '<i class="fa-solid fa-box"></i>';
    const variantCount = Number(p.variant_count) || 0;
    const badge = p.has_variants
      ? `<span class="product-badge variants" style="background:var(--accent);color:#fff">${esc(t(variantCount === 1 ? '{n} variant' : '{n} variants', { n: variantCount }))}</span>`
      : p.is_rental
        ? `<span class="product-badge rental">${t('Rental')}</span>`
        : p.is_dynamic_pricing
          ? `<span class="product-badge dynamic">${t('Dynamic')}</span>`
          : window.Installments?.sellable(p)
            ? `<span class="product-badge" style="background:#0f766e;color:#fff">${t('Installments')}</span>`
            : '';

    const tags = [];
    if (p.has_warranty) {
      const resolved = resolveWarrantyFromDuration(p.warranty_duration);
      const durationLabel = p.warranty_duration || t('Lifetime');
      const tooltip = resolved.type === 'date'
        ? t('Valid until {date}', { date: resolved.date })
        : t('Lifetime warranty');
      tags.push(`<span class="tag-pill warranty" title="${esc(tooltip)}"><i class="fa-solid fa-shield-halved"></i> ${esc(durationLabel)}</span>`);
    }
    if (p.is_rental) {
      const rate = money(p.rental_daily_rate);
      const maxDays = p.rental_max_days ? t('max {n}d', { n: p.rental_max_days }) : '';
      tags.push(`<span class="tag-pill rental-info" title="${esc(t('Rental: {rate}/day', { rate }))}"><i class="fa-solid fa-calendar-days"></i> ${esc(rate)}/${t('day')}${maxDays ? ' · ' + esc(maxDays) : ''}</span>`);
    }
    const tagsRow = tags.length ? `<div class="product-tags">${tags.join('')}</div>` : '';

    return `
      <div class="product-card ${outOfStock ? 'out-of-stock' : ''} ${needsSetup ? 'needs-setup' : ''}" data-id="${p.id}">
        ${badge}
        <div class="product-thumb">${thumb}</div>
        <div class="product-name">${p.name}</div>
        ${tagsRow}
        <div class="product-meta">
          <span class="product-price">${priceLabel(p)}</span>
          <span class="product-stock">${stockLabel}</span>
        </div>
      </div>`;
  }).join('');

  grid.querySelectorAll('.product-card:not(.out-of-stock)').forEach((card) => {
    card.addEventListener('click', () => {
      setFlySource(card);
      routeAddToCart(Number(card.dataset.id));
    });
  });
}

let loadProductsSeq = 0;
async function loadProducts(query = '') {
  const seq = ++loadProductsSeq;
  grid.innerHTML = `<div class="loading-state">${t('Loading products…')}</div>`;
  const filter = currentMode === 'rental' ? 'rental' : currentMode === 'dynamic' ? 'dynamic' : null;
  // grouped: a product with variants is one card; its variants are chosen in a picker
  const res = await API.products(query, { filter, categoryId: currentCategoryId || null, grouped: true });
  // A newer request (e.g. the reset after a barcode scan) superseded this one
  if (seq !== loadProductsSeq) return;
  if (res.status !== 200) {
    grid.innerHTML = `<div class="empty-state">${t('Could not load products ({reason}).', { reason: t(res.body?.message) || res.status })}</div>`;
    return;
  }
  products = res.body.data || [];
  renderProducts();
}

// ── Barcode scan: exact product SKU or batch SKU (e.g. 32423-011) ───────
let scanIdleTimer = null;

function findScanMatch(code) {
  const lower = code.toLowerCase();
  return products.find((p) =>
    (p.sku && p.sku.toLowerCase() === lower) ||
    (p.layers || []).some((l) => (l.batch_sku || '').toLowerCase() === lower)
  ) || null;
}

function clearSearchAfterScan() {
  clearTimeout(searchDebounce);
  clearTimeout(scanIdleTimer);
  searchInput.value = '';
  loadProducts('');
}

// Returns true when the code resolved to a product and was routed to the cart.
async function addByScan(code, { remote = true } = {}) {
  if (!code) return false;
  let product = findScanMatch(code);
  let scannedSerial = null;
  if (!product && remote) {
    // The server also matches the in-stock serial number of a serial-tracked unit
    const res = await API.productBySku(code);
    const card = res.status === 200 ? (res.body?.data || null) : null;
    if (card && card.id) {
      product = products.find((p) => p.id === card.id) || card;
      if (!products.includes(product)) products.push(product);
      scannedSerial = card.matched_serial || null;
    }
  }
  if (!product) return false;
  if (scannedSerial) {
    // That exact unit goes to the cart
    routeAddToCart(product.id, { serial: scannedSerial });
    clearSearchAfterScan();
    return true;
  }
  if (Number(product.stock_quantity) <= 0 && !product.is_rental && !product.is_dynamic_pricing && !needsQuickSetup(product)) {
    showToast(t('{name} is out of stock', { name: product.name }), 'error');
    clearSearchAfterScan();
    return true;
  }
  routeAddToCart(product.id);
  clearSearchAfterScan();
  return true;
}

searchInput.addEventListener('input', () => {
  clearTimeout(searchDebounce);
  searchDebounce = setTimeout(() => loadProducts(searchInput.value.trim()), 300);
  // Scanners without an Enter suffix: add an exact match once typing pauses.
  // Waiting avoids adding SKU "32423" while "32423-011" is still being typed.
  clearTimeout(scanIdleTimer);
  const q = searchInput.value.trim();
  if (q) {
    scanIdleTimer = setTimeout(() => {
      if (searchInput.value.trim() === q) addByScan(q, { remote: false });
    }, 250);
  }
});

searchInput.addEventListener('keydown', async (e) => {
  if (e.key !== 'Enter') return;
  e.preventDefault();
  clearTimeout(scanIdleTimer);
  const q = searchInput.value.trim();
  if (!q) return;
  if (await addByScan(q)) return;
  // No exact code — add the single search hit if there is exactly one
  clearTimeout(searchDebounce);
  await loadProducts(q);
  if (products.length === 1) { routeAddToCart(products[0].id); clearSearchAfterScan(); }
  else if (!products.length) showToast(t('No product found for "{code}"', { code: q }), 'error');
});

// Keep the search box focused so barcode scans always land there
function focusSearch() {
  setTimeout(() => {
    if (!isAnyPosModalOpen() && searchInput.offsetParent !== null) searchInput.focus();
  }, 60);
}

// ── Add-to-cart routing (plain product vs. rental vs. dynamic pricing) ──
// opts.serial: a scanned serial number (passed on to addToCart)
function routeAddToCart(productId, opts = {}) {
  const product = products.find((p) => p.id === productId);
  if (!product) return;
  if (product.has_variants) return void pickVariantAndAdd(product);
  if (needsQuickSetup(product)) return void openQuickSetupModal(product);
  // Installment product: full payment (normal cart) or pay in installments (js/installment-sale.js)
  if (!opts.full && window.InstallmentSale && window.Installments?.sellable(product)) return void chooseInstallment(product, opts);
  if (product.is_rental) return void addRentalToCart(product);
  if (product.is_dynamic_pricing) return void addDynamicToCart(product);
  return addToCart(productId, opts);
}

// Installment product: ask how the customer pays. Installments open the sale
// window (its own bill, no cart); full payment adds it to the cart as usual.
let installmentChoiceBusy = false;
async function chooseInstallment(product, opts = {}) {
  if (installmentChoiceBusy) return;
  installmentChoiceBusy = true;
  try {
    const how = await InstallmentSale.choose(product);
    if (how === 'full') routeAddToCart(product.id, { ...opts, full: true });
    else if (how === 'installment') await InstallmentSale.open(product);
    else focusSearch();
  } finally {
    installmentChoiceBusy = false;
  }
}

// A main product with variants: choose the variant, then add it like any product.
let variantPickBusy = false;
async function pickVariantAndAdd(parent) {
  if (!window.Variants || variantPickBusy) return;
  variantPickBusy = true;
  // Keep the clicked card for the fly-to-cart animation, aimed at the chosen variant
  const fly = flySrc && flySrc.productId === parent.id ? flySrc : null;
  try {
    const variant = await Variants.pickVariant(parent, { money });
    if (!variant) { focusSearch(); return; }
    const idx = products.findIndex((p) => p.id === variant.id);
    if (idx >= 0) products[idx] = variant; else products.push(variant);
    if (fly) flySrc = { ...fly, productId: variant.id, at: Date.now() };
    routeAddToCart(variant.id);
  } finally {
    variantPickBusy = false;
  }
}

// ── Cart: plain products ─────────────────────────────────────────────────
const _beep = new Audio('sounds/beep.wav');
function playBeep() {
  _beep.currentTime = 0;
  _beep.play().catch(() => {});
}

// ── Fly-to-cart animation ────────────────────────────────────────────────
// The clicked card is remembered so the animation plays once the item is
// actually added (after any price / rental / dynamic-price prompts resolve).
let flySrc = null;
let flyInFlight = 0;
let flyPendingDiff = 0;

function setFlySource(card) {
  flySrc = { card, productId: Number(card.dataset.id), at: Date.now() };
}

function flyToCart(productId) {
  const src = flySrc;
  flySrc = null;
  if (!src || src.productId !== productId || !src.card.isConnected) return;
  if (Date.now() - src.at > 60000) return;
  if (window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) return;

  const target = document.getElementById('cart-icon');
  const visual = src.card.querySelector('.product-thumb');
  if (!target || !visual) return;

  const from = visual.getBoundingClientRect();
  const to = target.getBoundingClientRect();
  if (!from.width || !to.width) return;

  src.card.classList.remove('fly-press');
  void src.card.offsetWidth;
  src.card.classList.add('fly-press');

  const ghost = document.createElement('div');
  ghost.className = 'fly-to-cart';
  ghost.innerHTML = visual.innerHTML;
  Object.assign(ghost.style, {
    left: from.left + 'px', top: from.top + 'px',
    width: from.width + 'px', height: from.height + 'px',
  });
  document.body.appendChild(ghost);

  // Parabolic "jump" path: rises above the start, then drops into the cart icon
  const dx = (to.left + to.width / 2) - (from.left + from.width / 2);
  const dy = (to.top + to.height / 2) - (from.top + from.height / 2);
  const jump = Math.max(90, Math.abs(dx) * 0.25);
  const endScale = Math.max(0.08, 28 / from.width);
  const steps = 14;
  const frames = [];
  for (let i = 0; i <= steps; i++) {
    const p = i / steps;
    const x = dx * p;
    const y = dy * p - jump * 4 * p * (1 - p);
    const s = 1 + (endScale - 1) * p * p;
    frames.push({
      transform: `translate(${x}px, ${y}px) scale(${s}) rotate(${25 * p}deg)`,
      opacity: p > 0.85 ? 1 - (p - 0.85) / 0.15 * 0.6 : 1,
      offset: p,
    });
  }

  flyInFlight++;
  const anim = ghost.animate(frames, { duration: 700, easing: 'cubic-bezier(.45,.05,.55,.95)', fill: 'forwards' });
  anim.onfinish = anim.oncancel = () => {
    ghost.remove();
    flyInFlight = Math.max(0, flyInFlight - 1);
    if (!flyInFlight && flyPendingDiff > 0) {
      popCartBadge(flyPendingDiff);
      flyPendingDiff = 0;
    }
    const icon = document.getElementById('cart-icon');
    if (!icon) return;
    icon.classList.remove('cart-bump');
    void icon.offsetWidth;
    icon.classList.add('cart-bump');
    icon.addEventListener('animationend', () => icon.classList.remove('cart-bump'), { once: true });
  };
}

// ── Cart icon counter — pops and shows "+N" when the count goes up ───────
let cartBadgeCount = 0;

function updateCartBadge() {
  const badge = document.getElementById('cart-count-badge');
  if (!badge) return;
  const count = cart.reduce((s, c) => s + (Number(c.qty) || 0), 0);
  const diff = count - cartBadgeCount;
  cartBadgeCount = count;

  badge.textContent = count > 999 ? '999+' : String(+count.toFixed(2));
  badge.style.display = count > 0 ? '' : 'none';
  if (diff <= 0) return;
  // A product is mid-flight — pop when it lands in the cart instead
  if (flyInFlight) { flyPendingDiff += diff; return; }
  popCartBadge(diff);
}

function popCartBadge(diff) {
  const badge = document.getElementById('cart-count-badge');
  if (!badge || diff <= 0 || badge.style.display === 'none') return;
  badge.classList.remove('count-pop');
  void badge.offsetWidth;
  badge.classList.add('count-pop');

  const plus = document.createElement('span');
  plus.className = 'cart-count-plus';
  plus.textContent = `+${+diff.toFixed(2)}`;
  badge.parentNode.appendChild(plus);
  plus.addEventListener('animationend', () => plus.remove(), { once: true });
}

// Serials of a product already in the cart (a unit can't be sold twice)
function serialsInCart(productId) {
  return cart.filter((c) => c.product_id === productId && c.serialNumber).map((c) => c.serialNumber);
}

// opts.serial: preset by a serial-number scan (that exact unit goes to the cart)
async function addToCart(productId, opts = {}) {
  const product = products.find((p) => p.id === productId);
  if (!product) return;

  // Serial-tracked product: ask which unit is sold. Each unit is its own cart line.
  let serialNumber = null;
  if (product.track_serial && window.Serials) {
    const inCart = serialsInCart(productId);
    if (opts.serial) {
      serialNumber = Serials.normalize(opts.serial);
      if (inCart.includes(serialNumber)) { showToast(t('{serial} is already in the cart.', { serial: serialNumber }), 'error'); return; }
    } else {
      if (inCart.length >= (Number(product.stock_quantity) || 0)) { showToast(t('No more stock available for this item.'), 'error'); return; }
      const picked = await Serials.pick(product, { exclude: inCart });
      if (!picked) { focusSearch(); return; }
      serialNumber = picked.serial;
    }
  }

  // Changeable-price products: cashier confirms / edits the selling price first
  let changeablePrice = null;
  if (product.is_changeable_price) {
    const result = await pickDynamicPrice(product, { prefill: unitPrice(product) });
    if (!result) return;
    changeablePrice = Math.round(result.amount * 100) / 100;
  }

  // Changeable-price items merge only with lines sold at the same price;
  // a serial line never merges (one unit, one serial)
  const cartKey = serialNumber
    ? `p-${productId}-sn-${serialNumber}`
    : changeablePrice != null ? `p-${productId}-cp-${changeablePrice}` : `p-${productId}`;
  const existing = cart.find((c) => c.cartKey === cartKey);
  if (existing) {
    playBeep();
    if (existing.qty < product.stock_quantity) {
      existing.qty += 1;
      flyToCart(productId);
    } else showToast(t('No more stock available for this item.'), 'error');
    renderCart();
    return;
  }

  let price = changeablePrice ?? unitPrice(product);
  let customPrice = changeablePrice;
  if (changeablePrice == null && posSettings.choose_price) {
    // "Set price at checkout": the in-app price dialog, not a native prompt
    const result = await pickDynamicPrice({ ...product, dynamic_price_qty_linked: false }, { prefill: price });
    if (!result) return; // cashier cancelled - don't add the item
    price = Math.round(result.amount * 100) / 100;
    customPrice = price;
  }

  playBeep();

  let hasWarranty = false;
  let warrantyType = null;
  let warrantyDate = null;
  if (product.has_warranty) {
    const resolved = resolveWarrantyFromDuration(product.warranty_duration);
    hasWarranty = true;
    warrantyType = resolved.type;
    warrantyDate = resolved.date;
  }

  cart.push({
    cartKey,
    product_id: product.id,
    name: product.name,
    price,
    customPrice,
    qty: 1,
    stock: product.stock_quantity,
    hasWarranty,
    warrantyType,
    warrantyDate,
    itemDiscountPercent: 0,
    serialNumber,
  });
  flyToCart(productId);
  renderCart();
}

// ── Cart: rental products ────────────────────────────────────────────────
function requireCustomerForFlow(message) {
  if (selectedCustomer) return true;
  showToast(message, 'error');
  openCustomerPickerModal();
  return false;
}

async function addRentalToCart(product) {
  if (!requireCustomerForFlow(t('Select a customer before renting a product.'))) return;

  const result = await pickRentalDetails(product);
  if (!result) return;

  playBeep();

  const dailyRate = Number(product.rental_daily_rate) || 0;
  const cartKey = `rental-${product.id}-${result.returnDate}`;
  const existing = cart.find((c) => c.cartKey === cartKey);

  if (existing) {
    if (existing.qty < product.stock_quantity) {
      existing.qty += 1;
      flyToCart(product.id);
    } else showToast(t('No more stock available for this rental.'), 'error');
  } else {
    flyToCart(product.id);
    cart.push({
      cartKey,
      product_id: product.id,
      name: product.name,
      price: Math.round(dailyRate * result.days * 100) / 100,
      customPrice: null,
      qty: 1,
      stock: product.stock_quantity,
      isRental: true,
      rentalReturnDate: result.returnDate,
      rentalDays: result.days,
      itemDiscountPercent: 0,
    });
  }
  renderCart();
}

// ── Cart: dynamic-pricing products ───────────────────────────────────────
async function addDynamicToCart(product) {
  const linked = !!product.dynamic_price_qty_linked;
  const result = await pickDynamicPrice(product);
  if (!result) return;

  playBeep();

  cart.push({
    cartKey: `dyn-${product.id}-${Date.now()}`,
    product_id: product.id,
    name: product.name,
    price: linked ? 1 : result.amount,
    customPrice: null,
    qty: linked ? result.amount : 1,
    stock: product.stock_quantity,
    isDynamic: true,
    dynamicLinked: linked,
    customUnitPrice: linked ? null : result.amount,
    itemDiscountPercent: 0,
  });
  flyToCart(product.id);
  renderCart();
}

function changeQty(cartKey, delta) {
  const item = cart.find((c) => c.cartKey === cartKey);
  if (!item) return;
  // A serial line is one unit: + adds the next unit as its own line (after
  // asking for its serial), - removes this unit
  if (item.serialNumber) {
    if (delta > 0) addToCart(item.product_id);
    else removeFromCart(cartKey);
    return;
  }
  item.qty += delta;
  if (item.qty <= 0) cart = cart.filter((c) => c.cartKey !== cartKey);
  else if (item.qty > item.stock) item.qty = item.stock;
  renderCart();
}

function removeFromCart(cartKey) {
  cart = cart.filter((c) => c.cartKey !== cartKey);
  renderCart();
}

document.getElementById('clear-cart').addEventListener('click', () => {
  cart = [];
  renderCart();
});

function itemDiscountPercent(c) {
  return Math.min(100, Math.max(0, Number(c.itemDiscountPercent) || 0));
}

function lineTotal(c) {
  return c.price * c.qty * (1 - itemDiscountPercent(c) / 100);
}

function renderCart() {
  updateCartBadge();
  if (!cart.length) {
    cartItemsEl.innerHTML = `<div class="cart-empty">${t('Cart is empty. Click a product to add it.')}</div>`;
  } else {
    cartItemsEl.innerHTML = cart.map((c) => {
      let sub = `${money(c.price)} × ${c.qty} = ${money(lineTotal(c))}`;
      if (c.isRental) sub += ` · ${t('Return')} ${c.rentalReturnDate} (${c.rentalDays}d)`;
      if (c.isDynamic) sub += ` · ${t('Dynamic')}`;
      if (itemDiscountPercent(c) > 0) sub += ` · ${t('{pct}% off', { pct: itemDiscountPercent(c) })}`;
      return `
      <div class="cart-item" data-key="${c.cartKey}">
        <div class="cart-item-info">
          <div class="cart-item-name">${c.name}</div>
          <div class="cart-item-price">${sub}</div>
          ${c.serialNumber && window.Serials ? Serials.lineHtml(c.serialNumber) : ''}
        </div>
        <div class="qty-stepper">
          <button data-action="dec">−</button>
          <span>${c.qty}</span>
          <button data-action="inc">+</button>
        </div>
        <div class="cart-item-total">${money(lineTotal(c))}</div>
        <div class="cart-item-remove" data-action="remove"><i class="fa-solid fa-trash"></i></div>
      </div>`;
    }).join('');

    cartItemsEl.querySelectorAll('.cart-item').forEach((row) => {
      const key = row.dataset.key;
      row.querySelector('[data-action="inc"]').addEventListener('click', () => changeQty(key, 1));
      row.querySelector('[data-action="dec"]').addEventListener('click', () => changeQty(key, -1));
      row.querySelector('[data-action="remove"]').addEventListener('click', () => removeFromCart(key));
    });
  }

  const itemCount = cart.reduce((sum, c) => sum + c.qty, 0);
  const subtotal = cart.reduce((sum, c) => sum + lineTotal(c), 0);
  const total = subtotal - discountAmountFor(subtotal);
  sumItemsEl.textContent = itemCount;
  sumTotalEl.textContent = money(total);
  checkoutBtn.disabled = cart.length === 0;
  window.tposRefresh?.(); // Touch layout Pay tile (js/touch-pos.js)
}

// Order-level discount, entered either as a % of the subtotal or as a flat
// currency amount — discountType tracks which one discount-input's value means.
function discountAmountFor(subtotal) {
  if (!posSettings.discount_field_enabled) return 0;
  const raw = Math.max(0, Number(discountInput.value) || 0);
  if (discountType === 'flat') return Math.min(subtotal, raw);
  return subtotal * Math.min(100, raw) / 100;
}

discountTypeToggle.addEventListener('click', (e) => {
  const btn = e.target.closest('.discount-type-btn');
  if (!btn || btn.classList.contains('active')) return;
  discountType = btn.dataset.type;
  discountTypeToggle.querySelectorAll('.discount-type-btn').forEach((b) => b.classList.toggle('active', b === btn));
  if (discountType === 'percent') {
    discountInput.setAttribute('max', '100');
    discountInput.value = Math.min(100, Math.max(0, Number(discountInput.value) || 0));
  } else {
    discountInput.removeAttribute('max');
  }
  renderCart();
  refreshCheckoutSummary();
});

// ── Payment method ──────────────────────────────────────────────────────
document.querySelectorAll('.pm-btn').forEach((btn) => {
  btn.addEventListener('click', () => {
    document.querySelectorAll('.pm-btn').forEach((b) => b.classList.remove('active'));
    btn.classList.add('active');
    paymentMethod = btn.dataset.method;
    tenderSection.style.display = paymentMethod === 'cash' ? '' : 'none';
    syncChequeSection();
    updateCheckoutTender();
    if (paymentMethod === 'cheque' && selectedCustomer) document.getElementById('cheque-number-input').focus();
  });
});

// ── Cheque payment ───────────────────────────────────────────────────────
// A cheque sale needs a customer, the cheque number and the date on the cheque.
// The money reaches an account only when the cheque is claimed (Sales → Cheques).
function syncChequeSection() {
  document.getElementById('cheque-section').hidden = paymentMethod !== 'cheque';
  document.getElementById('cheque-customer-notice').hidden = paymentMethod !== 'cheque' || !!selectedCustomer;
  syncCreditSection();
}

// ── Credit payment ───────────────────────────────────────────────────────
// A credit sale needs a customer and can't take them past their credit limit
// (the server checks this too). The money is received later — Sales → Pending
// Credits, or the customer's Credit / Due tab in Contacts.

function syncCreditSection() {
  const isCredit = paymentMethod === 'credit';
  document.getElementById('credit-section').hidden = !isCredit;
  document.getElementById('credit-customer-notice').hidden = !isCredit || !!selectedCustomer;
  renderCreditLimitBox();
}

// How much this sale would go past the customer's available credit (0 = fits, or no limit)
function creditOverBy() {
  const info = creditInfo.data;
  if (!selectedCustomer || creditInfo.customerId !== selectedCustomer.id || !info || info.credit_limit == null) return 0;
  const over = Math.round((amountDueAfterGiftCard() - Number(info.credit_available || 0)) * 100) / 100;
  return over > 0.005 ? over : 0;
}

function renderCreditLimitBox() {
  const box = document.getElementById('credit-limit-box');
  if (paymentMethod !== 'credit' || !selectedCustomer) { box.hidden = true; return; }

  const custId = selectedCustomer.id;
  if (creditInfo.customerId !== custId) {
    creditInfo = { customerId: custId, data: null };
    box.className = 'co-credit-box';
    box.innerHTML = `<span><i class="fa-solid fa-spinner fa-spin"></i> ${t('Checking credit limit…')}</span>`;
    box.hidden = false;
    API.customer(custId).then((res) => {
      if (creditInfo.customerId !== custId) return;
      creditInfo.data = res.status === 200 ? res.body.data : { credit_limit: null, credit_outstanding: 0 };
      renderCreditLimitBox();
      updateCheckoutTender();
    });
    return;
  }
  const info = creditInfo.data;
  if (!info) return; // still loading

  const owed = Number(info.credit_outstanding) || 0;
  const row = (label, val, cls = '') => `<div class="co-credit-row ${cls}"><span>${label}</span><strong>${val}</strong></div>`;
  if (info.credit_limit == null) {
    box.className = 'co-credit-box';
    box.innerHTML = row(t('Credit limit'), t('No limit')) + row(t('Outstanding'), money(owed));
    box.hidden = false;
    return;
  }

  const over = creditOverBy();
  box.className = `co-credit-box${over > 0 ? ' is-over' : ''}`;
  box.innerHTML = row(t('Credit limit'), money(info.credit_limit))
    + row(t('Outstanding'), money(owed))
    + row(t('Available'), money(info.credit_available), 'avail')
    + (over > 0 ? `<div class="co-credit-warn"><i class="fa-solid fa-triangle-exclamation"></i> ${t('This sale ({total}) is {over} over the available credit.', { total: money(amountDueAfterGiftCard()), over: money(over) })}</div>` : '');
  box.hidden = false;
}

function resetChequeFields() {
  document.getElementById('cheque-number-input').value = '';
  document.getElementById('cheque-bank-input').value = '';
  // Defaults to today — most cheques aren't post-dated
  const d = new Date();
  document.getElementById('cheque-date-input').value =
    `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

// ── Customer select ──────────────────────────────────────────────────────
function refreshCheckoutCustomerBox() {
  if (selectedCustomer) {
    checkoutCustomerChipLabelEl.textContent = selectedCustomer.label;
    checkoutCustomerChipEl.hidden = false;
    checkoutCustomerEmptyEl.hidden = true;
    cartCustomerChipLabelEl.textContent = selectedCustomer.label;
    cartCustomerChipEl.hidden = false;
    cartCustomerEmptyEl.hidden = true;
  } else {
    checkoutCustomerChipEl.hidden = true;
    checkoutCustomerEmptyEl.hidden = false;
    cartCustomerChipEl.hidden = true;
    cartCustomerEmptyEl.hidden = false;
  }
  syncChequeSection();
  window.tposRefresh?.(); // Touch layout customer card
}

function selectCustomer(customer) {
  selectedCustomer = {
    id: customer.id,
    label: customer.name + (customer.phone ? ` · ${customer.phone}` : ''),
    name: customer.name,
    phone: customer.phone || '',
  };
  customerChipLabelEl.textContent = selectedCustomer.label;
  customerChipEl.hidden = false;
  customerSearchWrapEl.hidden = true;
  customerDropdownEl.hidden = true;
  customerDropdownEl.innerHTML = '';
  customerQuickaddEl.hidden = true;
  customerSearchInputEl.value = '';
  refreshCheckoutCustomerBox();
  closeCustomerPickerModal();
}

function clearCustomerSelection() {
  selectedCustomer = null;
  customerChipEl.hidden = true;
  customerChipLabelEl.textContent = '';
  customerSearchWrapEl.hidden = false;
  customerSearchInputEl.value = '';
  customerDropdownEl.hidden = true;
  customerDropdownEl.innerHTML = '';
  customerQuickaddEl.hidden = true;
  refreshCheckoutCustomerBox();
}

// ── Customer picker modal ───────────────────────────────────────────────
function openCustomerPickerModal() {
  customerPickerModal.classList.add('show');
  setTimeout(() => customerSearchInputEl?.focus(), 50);
}

function closeCustomerPickerModal() {
  customerPickerModal.classList.remove('show');
}

checkoutCustomerSelectBtn.addEventListener('click', openCustomerPickerModal);
checkoutCustomerChangeBtn.addEventListener('click', openCustomerPickerModal);
checkoutCustomerRemoveBtn.addEventListener('click', clearCustomerSelection);
cartCustomerSelectBtn.addEventListener('click', openCustomerPickerModal);
cartCustomerChangeBtn.addEventListener('click', openCustomerPickerModal);
cartCustomerRemoveBtn.addEventListener('click', clearCustomerSelection);

function openCustomerQuickAdd(prefillName) {
  customerDropdownEl.hidden = true;
  qaNameInput.value = prefillName || '';
  qaPhoneInput.value = '';
  customerQuickaddEl.hidden = false;
  qaNameInput.focus();
}

function renderCustomerDropdown(items, query) {
  lastCustomerResults = items;
  customerFocusedIndex = -1;

  const rows = items.map((c) => `
    <div class="customer-option" data-id="${c.id}">
      <div class="customer-option-name">${esc(c.name)}</div>
      ${(c.phone || c.email) ? `<div class="customer-option-sub">${esc(c.phone || '')}${c.phone && c.email ? ' · ' : ''}${esc(c.email || '')}</div>` : ''}
    </div>`).join('');
  const addRow = `<div class="customer-option add" data-add="1"><i class="fa-solid fa-plus"></i> ${t('Add customer')}${query ? ': ' + esc(query) : ''}</div>`;

  customerDropdownEl.innerHTML = rows + addRow;
  customerDropdownEl.hidden = false;

  customerDropdownEl.querySelectorAll('.customer-option[data-id]').forEach((el) => {
    el.addEventListener('mousedown', (e) => {
      e.preventDefault();
      const c = items.find((x) => String(x.id) === el.dataset.id);
      if (c) selectCustomer(c);
    });
  });
  customerDropdownEl.querySelector('[data-add]')?.addEventListener('mousedown', (e) => {
    e.preventDefault();
    openCustomerQuickAdd(query);
  });
}

async function fetchCustomers(q) {
  const res = await API.customers({ q });
  if (res.status !== 200) return;
  renderCustomerDropdown(res.body.data || [], q);
}

customerSearchInputEl.addEventListener('input', () => {
  clearTimeout(customerSearchDebounce);
  const q = customerSearchInputEl.value.trim();
  customerSearchDebounce = setTimeout(() => fetchCustomers(q), 250);
});

customerSearchInputEl.addEventListener('focus', () => fetchCustomers(customerSearchInputEl.value.trim()));

customerSearchInputEl.addEventListener('keydown', (e) => {
  if (customerDropdownEl.hidden) return;
  const opts = customerDropdownEl.querySelectorAll('.customer-option');
  if (e.key === 'ArrowDown') {
    e.preventDefault();
    customerFocusedIndex = Math.min(customerFocusedIndex + 1, opts.length - 1);
    opts.forEach((o, i) => o.classList.toggle('focused', i === customerFocusedIndex));
  } else if (e.key === 'ArrowUp') {
    e.preventDefault();
    customerFocusedIndex = Math.max(customerFocusedIndex - 1, 0);
    opts.forEach((o, i) => o.classList.toggle('focused', i === customerFocusedIndex));
  } else if (e.key === 'Enter') {
    e.preventDefault();
    const opt = opts[customerFocusedIndex];
    if (!opt) return;
    if (opt.dataset.add) openCustomerQuickAdd(customerSearchInputEl.value.trim());
    else {
      const c = lastCustomerResults.find((x) => String(x.id) === opt.dataset.id);
      if (c) selectCustomer(c);
    }
  } else if (e.key === 'Escape') {
    customerDropdownEl.hidden = true;
  }
});

customerClearBtn.addEventListener('click', clearCustomerSelection);

qaCancelBtn.addEventListener('click', () => { customerQuickaddEl.hidden = true; });

qaSaveBtn.addEventListener('click', async () => {
  const name = qaNameInput.value.trim();
  if (!name) { qaNameInput.focus(); return; }
  const phone = qaPhoneInput.value.trim();

  qaSaveBtn.disabled = true;
  try {
    const res = await API.createCustomer({ name, phone: phone || null });
    if (res.status !== 201) {
      showToast(t(res.body?.message || 'Could not save customer.'), 'error');
      return;
    }
    selectCustomer(res.body.data);
  } finally {
    qaSaveBtn.disabled = false;
  }
});

document.addEventListener('click', (e) => {
  if (customerDropdownEl.hidden) return;
  if (!customerSearchWrapEl.contains(e.target)) customerDropdownEl.hidden = true;
});

// ── Rental details picker (modal) ────────────────────────────────────────
let pendingRentalResolve = null;
let currentRentalProduct = null;

function rentalDaysBetween(dateStr) {
  const today = new Date();
  today.setHours(0, 0, 0, 0);
  const target = new Date(dateStr + 'T00:00:00');
  return Math.max(1, Math.round((target - today) / 86400000));
}

function updateRentalHint() {
  if (!rentalDateInput.value) {
    rentalDaysLabel.textContent = '—';
    rentalTotalLabel.textContent = money(0);
    return;
  }
  const days = rentalDaysBetween(rentalDateInput.value);
  const rate = currentRentalProduct ? Number(currentRentalProduct.rental_daily_rate) || 0 : 0;
  rentalDaysLabel.textContent = days === 1 ? t('1 day') : t('{n} days', { n: days });
  rentalTotalLabel.textContent = money(rate * days);
  rentalErrorEl.classList.remove('show');
}

rentalDateInput.addEventListener('input', updateRentalHint);

function closeRentalModal() {
  rentalModal.classList.remove('show');
  if (pendingRentalResolve) {
    const resolve = pendingRentalResolve;
    pendingRentalResolve = null;
    resolve(null);
  }
}

rentalConfirmBtn.addEventListener('click', () => {
  if (!currentRentalProduct) return;
  const maxDays = Number(currentRentalProduct.rental_max_days) || 1;
  if (!rentalDateInput.value) {
    rentalErrorEl.textContent = t('Choose a return date.');
    rentalErrorEl.classList.add('show');
    return;
  }
  const days = rentalDaysBetween(rentalDateInput.value);
  if (days > maxDays) {
    rentalErrorEl.textContent = t('Return date exceeds the maximum rental period ({n} days).', { n: maxDays });
    rentalErrorEl.classList.add('show');
    return;
  }
  const resolve = pendingRentalResolve;
  pendingRentalResolve = null;
  rentalModal.classList.remove('show');
  resolve({ returnDate: rentalDateInput.value, days });
});

function pickRentalDetails(product) {
  return new Promise((resolve) => {
    currentRentalProduct = product;
    const dailyRate = Number(product.rental_daily_rate) || 0;
    const maxDays = Number(product.rental_max_days) || 1;
    rentalSubtitleEl.textContent = `${product.name} — ${money(dailyRate)}/${t('day')} · ${t('max {n} days', { n: maxDays })}`;

    const today = new Date();
    const minStr = today.toISOString().slice(0, 10);
    const maxDate = new Date(today);
    maxDate.setDate(maxDate.getDate() + maxDays);
    rentalDateInput.min = minStr;
    rentalDateInput.max = maxDate.toISOString().slice(0, 10);
    rentalDateInput.value = minStr;
    rentalErrorEl.classList.remove('show');
    updateRentalHint();

    pendingRentalResolve = resolve;
    rentalModal.classList.add('show');
  });
}

// ── Dynamic price picker (modal) ─────────────────────────────────────────
let pendingDynamicResolve = null;
let currentDynamicProduct = null;

function updateDynamicHint() {
  dynamicErrorEl.classList.remove('show');
  const amount = parseFloat(dynamicAmountInput.value);
  if (!Number.isFinite(amount) || amount <= 0) {
    dynamicHintEl.textContent = currentDynamicProduct?.dynamic_price_qty_linked
      ? t('Enter the amount sold — deducts that many units from stock.')
      : t('Enter the price to charge for 1 unit.');
    return;
  }
  if (currentDynamicProduct?.dynamic_price_qty_linked) {
    const stock = Number(currentDynamicProduct.stock_quantity) || 0;
    dynamicHintEl.textContent = t('{amount} units deducted · balance after: {balance}', {
      amount: amount.toFixed(2),
      balance: Math.max(0, stock - amount).toFixed(2),
    });
  } else {
    dynamicHintEl.textContent = t('Sell 1 × {price}', { price: money(amount) });
  }
}

dynamicAmountInput.addEventListener('input', updateDynamicHint);

function closeDynamicModal() {
  dynamicModal.classList.remove('show');
  if (pendingDynamicResolve) {
    const resolve = pendingDynamicResolve;
    pendingDynamicResolve = null;
    resolve(null);
  }
}

dynamicConfirmBtn.addEventListener('click', () => {
  const amount = parseFloat(dynamicAmountInput.value);
  if (!Number.isFinite(amount) || amount <= 0) {
    dynamicErrorEl.textContent = t('Enter an amount greater than zero.');
    dynamicErrorEl.classList.add('show');
    return;
  }
  if (currentDynamicProduct?.dynamic_price_qty_linked && amount > (Number(currentDynamicProduct.stock_quantity) || 0)) {
    dynamicErrorEl.textContent = t('Amount exceeds available stock.');
    dynamicErrorEl.classList.add('show');
    return;
  }
  const resolve = pendingDynamicResolve;
  pendingDynamicResolve = null;
  dynamicModal.classList.remove('show');
  resolve({ amount });
});

// Also used by changeable-price products, with the catalog price as `prefill`.
function pickDynamicPrice(product, { prefill = null } = {}) {
  return new Promise((resolve) => {
    currentDynamicProduct = product;
    dynamicSubtitleEl.textContent = product.name || '';
    dynamicLabelEl.textContent = product.dynamic_price_qty_linked ? t('Amount') : t('Price');
    dynamicAmountInput.value = prefill != null ? Number(prefill).toFixed(2) : '';
    dynamicErrorEl.classList.remove('show');
    updateDynamicHint();

    pendingDynamicResolve = resolve;
    dynamicModal.classList.add('show');
    setTimeout(() => { dynamicAmountInput.focus(); dynamicAmountInput.select(); }, 50);
  });
}

// ── Shared modal chrome (close button / backdrop click / Escape) ───────────
document.querySelectorAll('.modal-backdrop [data-close]').forEach((btn) => {
  btn.addEventListener('click', () => {
    if (btn.dataset.close === 'rental-modal') closeRentalModal();
    if (btn.dataset.close === 'dynamic-modal') closeDynamicModal();
    if (btn.dataset.close === 'receipt-modal') closeReceiptModal();
    if (btn.dataset.close === 'add-product-modal') closeAddProductModal();
    if (btn.dataset.close === 'quick-setup-modal') closeQuickSetupModal();
    if (btn.dataset.close === 'customer-picker-modal') closeCustomerPickerModal();
    if (btn.dataset.close === 'checkout-modal') closeCheckoutModal();
    if (btn.dataset.close === 'refund-modal') closeRefundModal();
    if (btn.dataset.close === 'eod-modal') closeEodModal();
    if (btn.dataset.close === 'cash-withdraw-modal') closeCashWithdrawModal();
    if (btn.dataset.close === 'password-confirm-modal') closePasswordConfirmModal();
  });
});
[rentalModal, dynamicModal, receiptModal, addProductModal, quickSetupModal, customerPickerModal, checkoutModal, refundModal, eodModal, cashWithdrawModal, passwordConfirmModal].forEach((bg) => {
  bg.addEventListener('click', (e) => {
    if (e.target !== bg) return;
    if (bg === rentalModal) closeRentalModal();
    else if (bg === dynamicModal) closeDynamicModal();
    else if (bg === addProductModal) closeAddProductModal();
    else if (bg === quickSetupModal) closeQuickSetupModal();
    else if (bg === customerPickerModal) closeCustomerPickerModal();
    else if (bg === checkoutModal) closeCheckoutModal();
    else if (bg === refundModal) closeRefundModal();
    else if (bg === eodModal) closeEodModal();
    else if (bg === cashWithdrawModal) closeCashWithdrawModal();
    else if (bg === passwordConfirmModal) closePasswordConfirmModal();
    else closeReceiptModal();
  });
});
document.addEventListener('keydown', (e) => {
  if (e.key !== 'Escape') return;
  const giftCheck = document.getElementById('gift-check-modal');
  const couponCheck = document.getElementById('coupon-check-modal');
  if (couponCheck.classList.contains('show')) couponCheck.classList.remove('show');
  else if (giftCheck.classList.contains('show')) giftCheck.classList.remove('show');
  else if (quickSetupModal.classList.contains('show')) closeQuickSetupModal();
  else if (rentalModal.classList.contains('show')) closeRentalModal();
  else if (dynamicModal.classList.contains('show')) closeDynamicModal();
  else if (customerPickerModal.classList.contains('show')) closeCustomerPickerModal();
  else if (checkoutModal.classList.contains('show')) closeCheckoutModal();
  else if (refundModal.classList.contains('show')) closeRefundModal();
  else if (receiptModal.classList.contains('show')) closeReceiptModal();
  else if (passwordConfirmModal.classList.contains('show')) closePasswordConfirmModal();
  else if (cashWithdrawModal.classList.contains('show')) closeCashWithdrawModal();
  else if (eodModal.classList.contains('show')) closeEodModal();
});

// ── Return & Refund modal ───────────────────────────────────────────────
// Opened from the cart header's Return button (or F9). Search a past sale,
// pick returnable items and a refund method, then post to the same
// /sales/{id}/return endpoint the full desktop app uses.
const _rfnd = {
  q: '', list: [], activeSaleId: null, activeSale: null,
  accountsLoaded: false, reasonsLoaded: false,
};
let _rfndSearchTimer;

function openRefundModal() {
  refundModal.classList.add('show');
  _rfnd.q = '';
  _rfnd.activeSaleId = null;
  _rfnd.activeSale = null;
  rfndSearchInput.value = '';
  rfndReasonSelect.value = '';
  const cashOpt = document.querySelector('input[name="rfnd-method"][value="cash"]');
  if (cashOpt) cashOpt.checked = true;
  rfndAccountRow.hidden = true;
  _rfndShowDetail(false);
  _rfndLoadSales();
  _rfndLoadAccounts();
  _rfndLoadReasons();
  setTimeout(() => rfndSearchInput.focus(), 80);
}

function closeRefundModal() {
  refundModal.classList.remove('show');
  _rfnd.activeSaleId = null;
  _rfnd.activeSale = null;
}

async function _rfndLoadAccounts() {
  if (_rfnd.accountsLoaded) return;
  const res = await API.accounts();
  if (res.status !== 200) return;
  const list = res.body?.data || res.body || [];
  rfndAccountSelect.innerHTML = list.map((a) => `<option value="${a.id}">${esc(a.name)}</option>`).join('');
  _rfnd.accountsLoaded = true;
}

async function _rfndLoadReasons() {
  if (_rfnd.reasonsLoaded) return;
  const res = await API.returnReasons();
  if (res.status !== 200) return;
  const list = res.body?.data || [];
  rfndReasonSelect.innerHTML = `<option value="">${t('— Select a reason —')}</option>` +
    list.map((r) => `<option value="${esc(r.key)}">${esc(t(r.label))}</option>`).join('');
  _rfnd.reasonsLoaded = true;
}

async function _rfndLoadSales(replace = true) {
  if (replace) rfndSaleListEl.innerHTML = '<div class="rfnd-placeholder"><i class="fa-solid fa-spinner fa-spin"></i></div>';
  const res = await API.sales({ q: _rfnd.q, limit: 10 });
  if (res.status !== 200) {
    rfndSaleListEl.innerHTML = '<div class="rfnd-placeholder"><i class="fa-solid fa-triangle-exclamation"></i></div>';
    return;
  }
  const items = res.body?.data || res.body || [];
  _rfnd.list = Array.isArray(items) ? items : [];
  _rfndRenderList();
}

function _rfndRenderList() {
  if (!_rfnd.list.length) {
    rfndSaleListEl.innerHTML = `<div class="rfnd-placeholder" style="font-size:12px;padding:24px 10px">${t('No sales found')}</div>`;
    return;
  }
  rfndSaleListEl.innerHTML = _rfnd.list.map((s) => {
    const date = s.sold_at ? s.sold_at.substring(0, 10) : '';
    const num = s.sale_number || `#${s.id}`;
    const total = parseFloat(s.total || 0);
    const active = s.id === _rfnd.activeSaleId ? ' active' : '';
    return `<div class="rfnd-sale-item${active}" data-id="${s.id}">
      <div class="rfnd-si-num">${esc(num)} <span class="rfnd-si-total">${money(total)}</span></div>
      <div class="rfnd-si-meta">${esc(date)} &bull; ${esc(s.customer_name || t('Walk-in'))}</div>
    </div>`;
  }).join('');
  rfndSaleListEl.querySelectorAll('.rfnd-sale-item').forEach((row) => {
    row.addEventListener('click', () => _rfndSelectSale(parseInt(row.dataset.id, 10)));
  });
}

function _rfndShowDetail(show) {
  rfndDetailEmptyEl.style.display = show ? 'none' : 'flex';
  rfndDetailViewEl.classList.toggle('show', show);
  if (!show) {
    rfndItemsListEl.innerHTML = '';
    rfndSaleSummaryEl.innerHTML = '';
    rfndTotalDisplayEl.textContent = '0.00';
    rfndAlertEl.classList.remove('show');
    rfndSelectAllInput.checked = false;
  }
}

async function _rfndSelectSale(id) {
  _rfnd.activeSaleId = id;
  _rfndRenderList();
  _rfndShowDetail(false);
  rfndDetailEmptyEl.innerHTML = '<i class="fa-solid fa-spinner fa-spin" style="font-size:28px;opacity:.4"></i>';
  rfndDetailEmptyEl.style.display = 'flex';

  const res = await API.sale(id);
  if (res.status !== 200) { showToast(t('Failed to load sale'), 'error'); return; }
  const sale = res.body?.data || res.body;
  _rfnd.activeSale = sale;
  _rfndRenderDetail(sale);
  _rfndShowDetail(true);
}

function _rfndRenderDetail(sale) {
  const num = sale.sale_number || `#${sale.id}`;
  const date = (sale.sold_at || '').substring(0, 10);

  rfndSaleSummaryEl.innerHTML = `
    <div><div class="rfnd-sum-label">${t('Sale')}</div><div class="rfnd-sum-val">${esc(num)}</div></div>
    <div><div class="rfnd-sum-label">${t('Date')}</div><div class="rfnd-sum-val">${esc(date)}</div></div>
    <div><div class="rfnd-sum-label">${t('Total')}</div><div class="rfnd-sum-val amount">${money(parseFloat(sale.total || 0))}</div></div>
    <div><div class="rfnd-sum-label">${t('Customer')}</div><div class="rfnd-sum-val">${esc(sale.customer_name || t('Walk-in'))}</div></div>
    <div><div class="rfnd-sum-label">${t('Payment')}</div><div class="rfnd-sum-val">${esc(sale.payment_method_label || sale.payment_method || '—')}</div></div>
    <div><div class="rfnd-sum-label">${t('Status')}</div><div class="rfnd-sum-val">${esc(sale.status || '—')}</div></div>
  `;

  const items = sale.items || [];
  if (!items.length) {
    rfndItemsListEl.innerHTML = `<div style="color:var(--muted);font-size:12px;padding:10px 0">${t('No line items found')}</div>`;
    _rfndCalcTotal();
    return;
  }

  rfndItemsListEl.innerHTML = items.map((it) => {
    const returnable = (it.quantity || 0) - (it.returned_quantity || 0);
    const exhausted = returnable <= 0 ? ' exhausted' : '';
    const price = money(parseFloat(it.unit_sell_price || 0));
    return `<div class="rfnd-item-row${exhausted}" data-id="${it.id}" data-max="${returnable}" data-price="${it.unit_sell_price || 0}">
      <input type="checkbox" class="rfnd-item-check" ${returnable <= 0 ? 'disabled' : ''}>
      <div style="flex:1;min-width:0">
        <div class="rfnd-item-name">${esc(it.product_name || t('Item'))}</div>
        <div class="rfnd-item-meta">${t('Qty')}: ${fmtQty(it.quantity)}  ${t('Returned')}: ${fmtQty(it.returned_quantity || 0)}  ${t('Available')}: ${fmtQty(returnable > 0 ? returnable : 0)}</div>
        ${it.serial_number ? `<div class="rfnd-item-meta" style="font-family:ui-monospace,Consolas,monospace" title="${esc(t('Returning this unit puts its serial back in stock'))}"><i class="fa-solid fa-barcode"></i> S/N ${esc(it.serial_number)}</div>` : ''}
      </div>
      <div class="rfnd-item-qty-wrap">
        <span class="rfnd-item-qty-label">${t('Qty')}</span>
        <input type="number" class="rfnd-item-qty" value="${returnable > 0 ? 1 : 0}" min="1" max="${returnable}" ${returnable <= 0 ? 'disabled' : ''}>
      </div>
      <div class="rfnd-item-price">${price}</div>
    </div>`;
  }).join('');

  rfndItemsListEl.querySelectorAll('.rfnd-item-row').forEach((row) => {
    const cb = row.querySelector('.rfnd-item-check');
    const qty = row.querySelector('.rfnd-item-qty');
    cb.addEventListener('change', () => { row.classList.toggle('selected', cb.checked); _rfndCalcTotal(); });
    qty.addEventListener('input', () => { if (cb.checked) _rfndCalcTotal(); });
    qty.addEventListener('change', () => {
      const max = parseInt(row.dataset.max, 10);
      const v = parseInt(qty.value, 10) || 1;
      qty.value = Math.min(max, Math.max(1, v));
      if (cb.checked) _rfndCalcTotal();
    });
  });

  _rfndCalcTotal();
}

function _rfndCalcTotal() {
  let total = 0;
  rfndItemsListEl.querySelectorAll('.rfnd-item-row').forEach((row) => {
    const cb = row.querySelector('.rfnd-item-check');
    const qty = row.querySelector('.rfnd-item-qty');
    if (cb && cb.checked) {
      const price = parseFloat(row.dataset.price || 0);
      const q = parseInt(qty?.value, 10) || 1;
      total += price * q;
    }
  });
  rfndTotalDisplayEl.textContent = money(total);
  rfndSubmitBtn.disabled = total <= 0;
}

function _rfndGetSelectedItems() {
  const result = [];
  rfndItemsListEl.querySelectorAll('.rfnd-item-row').forEach((row) => {
    const cb = row.querySelector('.rfnd-item-check');
    const qty = row.querySelector('.rfnd-item-qty');
    if (cb && cb.checked) {
      result.push({ sale_item_id: parseInt(row.dataset.id, 10), quantity: parseInt(qty?.value, 10) || 1 });
    }
  });
  return result;
}

async function _rfndSubmit() {
  const items = _rfndGetSelectedItems();
  if (!items.length) { _rfndShowAlert(t('Select at least one item to return.')); return; }

  const method = document.querySelector('input[name="rfnd-method"]:checked')?.value || 'cash';
  const creditAccId = method === 'credit' ? (parseInt(rfndAccountSelect.value, 10) || null) : null;
  const reason = rfndReasonSelect.value.trim();

  const body = { items, refund_method: method, refund_reason: reason || null };
  if (creditAccId) body.credit_account_id = creditAccId;

  rfndSubmitBtn.disabled = true;
  rfndSubmitBtn.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> ${t('Processing…')}`;

  const res = await API.processReturn(_rfnd.activeSaleId, body);

  rfndSubmitBtn.innerHTML = `<i class="fa-solid fa-rotate-left"></i> ${t('Process Return')}`;

  if (res.status === 200 || res.status === 201) {
    showToast(t('Return processed successfully'), 'success');
    closeRefundModal();
  } else {
    const msg = res.body?.message || res.body?.error || t('Return failed');
    _rfndShowAlert(msg);
    _rfndCalcTotal();
  }
}

function _rfndShowAlert(msg) {
  rfndAlertEl.textContent = msg;
  rfndAlertEl.classList.add('show');
  setTimeout(() => { if (rfndAlertEl.textContent === msg) rfndAlertEl.classList.remove('show'); }, 4000);
}

returnRefundBtn.addEventListener('click', openRefundModal);
rfndSubmitBtn.addEventListener('click', _rfndSubmit);

rfndSelectAllInput.addEventListener('change', (e) => {
  rfndItemsListEl.querySelectorAll('.rfnd-item-row:not(.exhausted) .rfnd-item-check').forEach((cb) => {
    cb.checked = e.target.checked;
    cb.closest('.rfnd-item-row').classList.toggle('selected', e.target.checked);
  });
  _rfndCalcTotal();
});

document.querySelectorAll('input[name="rfnd-method"]').forEach((r) => {
  r.addEventListener('change', () => {
    rfndAccountRow.hidden = !(r.value === 'credit' && r.checked);
  });
});

rfndSearchInput.addEventListener('input', (e) => {
  clearTimeout(_rfndSearchTimer);
  _rfnd.q = e.target.value.trim();
  _rfndSearchTimer = setTimeout(() => _rfndLoadSales(), 350);
});

// ── Sale-completed receipt/invoice preview + print/download ─────────────
function fmtQty(n) {
  return (Number(n) || 0).toFixed(3).replace(/\.?0+$/, '');
}

// Printed-receipt labels follow the Receipt Layout Editor's print language
// (POS setting receipt_language), not the app UI language — js/navbar.js ReceiptLabels.
function receiptLang() {
  return window.ReceiptLabels ? window.ReceiptLabels.langFrom(posSettings) : 'en';
}

function receiptT() {
  return window.ReceiptLabels ? window.ReceiptLabels.forLang(receiptLang()) : tReceipt;
}

function warrantyLabel(item, rt) {
  if (!item.warranty_type) return null;
  if (item.warranty_type === 'lifetime') return rt('Lifetime warranty');
  return item.warranty_expires_at ? rt('Warranty until {date}', { date: item.warranty_expires_at }) : rt('Warranty');
}

function rentalLabel(item, rt) {
  if (!item.rental_return_date) return null;
  let s = rt('Return {date}', { date: item.rental_return_date }) + ' · ' + rt('Daily {rate}', { rate: money(item.rental_daily_rate) });
  if (item.rental_late_fee_multiplier > 0) s += ' · ' + rt('Late {mult}× rate/day', { mult: item.rental_late_fee_multiplier });
  return s;
}

// The API returns the per-unit discount amount and the already-discounted
// unit price — back out the percentage for display (receipt/invoice only;
// the checkout modal already knows the percentage the cashier typed).
function itemDiscountPctFromSale(item) {
  const perUnitDiscount = Number(item.discount_amount) || 0;
  if (perUnitDiscount <= 0.001) return 0;
  const original = Number(item.unit_sell_price) + perUnitDiscount;
  return original > 0 ? (perUnitDiscount / original) * 100 : 0;
}

function fmtPct(pct) {
  return pct % 1 === 0 ? String(pct) : pct.toFixed(1);
}

function buildReceiptData(sale) {
  const rt = receiptT();
  const soldAtDate = sale.sold_at ? new Date(sale.sold_at) : null;
  return {
    saleNumber: sale.sale_number,
    soldAt: soldAtDate ? soldAtDate.toLocaleString() : '',
    soldAtDate: soldAtDate ? soldAtDate.toLocaleDateString() : '',
    paymentLabel: rt(sale.payment_method_label || sale.payment_method || ''),
    customerName: sale.customer_name || '',
    cashierName: sale.cashier?.name || '',
    notes: sale.notes || '',
    subtotal: sale.subtotal,
    discountPercent: sale.discount_percent,
    discountAmount: sale.discount_amount,
    couponDiscount: Number(sale.coupon_discount) || 0,
    couponCode: sale.coupon?.code || '',
    total: sale.total,
    amountPaid: sale.amount_paid,
    amountTendered: sale.amount_tendered,
    changeAmount: sale.change_amount,
    giftCardAmount: Number(sale.gift_card_amount) || 0,
    giftCardCode: sale.gift_card?.code || '',
    giftCardBalance: sale.gift_card ? Number(sale.gift_card.balance) : null,
    items: (sale.items || []).map((it) => ({
      name: it.product_name,
      sku: it.sku,
      qty: it.quantity,
      unit: it.unit_sell_price,
      line: it.line_total,
      discountPct: itemDiscountPctFromSale(it),
      warranty: warrantyLabel(it, rt),
      rental: rentalLabel(it, rt),
      serial: it.serial_number || null,
    })),
  };
}

function renderBillHtml(data) {
  const rt = receiptT();
  const showName = posSettings.show_business_name !== false;
  const showAddr = !!posSettings.show_business_address;
  const businessName = posSettings.business_name || '';
  const addr = posSettings.receipt_address_line || '';
  const header = posSettings.receipt_header || '';
  const footer = posSettings.receipt_footer || rt('Thank you for your purchase!');
  const logoUrl = posSettings.receipt_logo_url || '';
  const logoGap = window.ReceiptPrinter.logoGapFrom(posSettings);
  const logoStyle = window.ReceiptPrinter.logoImgStyle(posSettings.receipt_logo_size);

  const rows = data.items.map((it) => {
    let row = `<tr>
      <td><div class="rd-item-name">${esc(it.name)}</div>${it.sku ? `<div class="rd-item-sub">${esc(it.sku)}</div>` : ''}</td>
      <td class="rd-center-col">${esc(fmtQty(it.qty))}</td>
      <td class="rd-right rd-col-price">${esc(money(it.unit))}</td>
      <td class="rd-center-col rd-col-disc${it.discountPct > 0.05 ? ' rd-discount' : ''}">${it.discountPct > 0.05 ? esc(fmtPct(it.discountPct)) + '%' : '—'}</td>
      <td class="rd-right"><strong>${esc(money(it.line))}</strong></td>
    </tr>`;
    if (it.serial) row += `<tr><td colspan="5" class="rd-note">S/N: ${esc(it.serial)}</td></tr>`;
    if (it.warranty) row += `<tr><td colspan="5" class="rd-note rd-warranty">${esc(it.warranty)}</td></tr>`;
    if (it.rental) row += `<tr><td colspan="5" class="rd-note rd-rental">${esc(it.rental)}</td></tr>`;
    return row;
  }).join('');

  let totals = `<div class="rd-row"><span>${esc(rt('Subtotal'))}</span><span>${esc(money(data.subtotal))}</span></div>`;
  if (data.discountAmount > 0.001) {
    const pctLabel = data.discountPercent ? ` (${data.discountPercent}%)` : '';
    totals += `<div class="rd-row"><span>${esc(rt('Discount'))}${pctLabel}</span><span>&minus;${esc(money(data.discountAmount))}</span></div>`;
  }
  if (data.couponDiscount > 0.001) {
    totals += `<div class="rd-row"><span>${esc(rt('Coupon'))}${data.couponCode ? ` ${esc(data.couponCode)}` : ''}</span><span>&minus;${esc(money(data.couponDiscount))}</span></div>`;
  }
  totals += `<div class="rd-row rd-total"><span>${esc(rt('Total'))}</span><span>${esc(money(data.total))}</span></div>`;
  if (data.giftCardAmount > 0.001) {
    totals += `<div class="rd-row"><span>${esc(rt('Gift card'))}${data.giftCardCode ? ` ${esc(data.giftCardCode)}` : ''}</span><span>&minus;${esc(money(data.giftCardAmount))}</span></div>`;
    if (data.giftCardBalance != null) totals += `<div class="rd-row"><span>${esc(rt('Gift card balance'))}</span><span>${esc(money(data.giftCardBalance))}</span></div>`;
  }
  if (data.amountTendered != null) {
    totals += `<div class="rd-row"><span>${esc(rt('Cash Received'))}</span><span>${esc(money(data.amountTendered))}</span></div>`;
  } else {
    const paidVia = data.giftCardAmount > 0.001 ? Math.max(0, Number(data.total) - data.giftCardAmount) : (data.amountPaid ?? data.total);
    totals += `<div class="rd-row"><span>${esc(rt('Paid'))}${data.paymentLabel ? ` (${esc(data.paymentLabel)})` : ''}</span><span>${esc(money(paidVia))}</span></div>`;
  }
  if (data.amountTendered != null || Number(data.changeAmount) > 0.005) {
    totals += `<div class="rd-row"><span>${esc(rt('Change'))}</span><span>${esc(money(data.changeAmount || 0))}</span></div>`;
  }

  return `
    <div class="rd-center">
      ${logoUrl ? `<div style="margin-bottom:${logoGap}mm"><img src="${esc(logoUrl)}" alt="" style="${logoStyle};display:block;margin:0 auto"></div>` : ''}
      ${showName ? `<div class="rd-business">${esc(businessName)}</div>` : ''}
      ${showAddr && addr ? `<div class="rd-meta">${esc(addr)}</div>` : ''}
      ${header ? `<div class="rd-meta" style="font-style:italic">${esc(header)}</div>` : ''}
    </div>
    <hr>
    <div class="rd-row"><span>${esc(rt('Receipt #'))}</span><strong>${esc(data.saleNumber)}</strong></div>
    <div class="rd-row"><span>${esc(rt('Date & Time'))}</span><strong>${esc(data.soldAt)}</strong></div>
    <div class="rd-row"><span>${esc(rt('Payment'))}</span><strong>${esc(data.paymentLabel)}</strong></div>
    ${data.customerName ? `<div class="rd-row"><span>${esc(rt('Customer'))}</span><strong>${esc(data.customerName)}</strong></div>` : ''}
    ${data.cashierName ? `<div class="rd-row"><span>${esc(rt('Cashier'))}</span><strong>${esc(data.cashierName)}</strong></div>` : ''}
    <hr>
    <table>
      <thead><tr><th>${esc(rt('Item'))}</th><th class="rd-center-col">${esc(rt('Qty'))}</th><th class="rd-right rd-col-price">${esc(rt('Price'))}</th><th class="rd-center-col rd-col-disc">${esc(rt('Disc'))}</th><th class="rd-right">${esc(rt('Amount'))}</th></tr></thead>
      <tbody>${rows}</tbody>
    </table>
    <hr>
    ${totals}
    ${data.notes ? `<hr><div class="rd-note">${esc(rt('Notes'))}: ${esc(data.notes)}</div>` : ''}
    ${receiptQrHtml()}
    <hr>
    <div class="rd-footer">${esc(footer)}</div>
  `;
}

// Paper width comes from Settings → Printer (local, per device — js/navbar.js ReceiptPrinter)
function buildFullReceiptDocument(data, paperWidth = 80) {
  return `<!DOCTYPE html><html><head><meta charset="utf-8"><title>${esc(data.saleNumber || '')}</title><style>${window.ReceiptPrinter.docStyles(paperWidth)}</style></head><body>${renderBillHtml(data)}</body></html>`;
}

// Flat receipt data for ESC/POS printing (main.js _escposBuffer)
function buildEscposReceiptData(data) {
  return {
    logoUrl: posSettings.receipt_logo_url || '',
    logoGap: window.ReceiptPrinter.logoGapFrom(posSettings),
    logoSize: window.ReceiptPrinter.logoSizeFrom(posSettings),
    businessName: posSettings.show_business_name !== false ? (posSettings.business_name || '') : '',
    address: posSettings.show_business_address ? (posSettings.receipt_address_line || '') : '',
    header: posSettings.receipt_header || '',
    footer: posSettings.receipt_footer || 'Thank you for your purchase!',
    lang: receiptLang(),
    currency: (posSettings.currency || 'LKR').toUpperCase(),
    currencyPosition: posSettings.currency_position === 'before' ? 'before' : 'after',
    saleNumber: data.saleNumber || '',
    date: data.soldAt || '',
    customer: data.customerName || '',
    cashier: data.cashierName || '',
    items: data.items.map((it) => {
      const gross = (Number(it.unit) || 0) * (Number(it.qty) || 0);
      return {
        name: it.name || '',
        qty: Number(it.qty) || 0,
        price: Number(it.unit) || 0,
        total: Number(it.line) || 0,
        discount: Math.max(0, Math.round((gross - (Number(it.line) || 0)) * 100) / 100), // unit is pre-discount
        serial: it.serial || '',
      };
    }),
    subtotal: Number(data.subtotal) || 0,
    discount: Number(data.discountAmount) || 0,
    discountPct: data.discountPercent || '',
    couponDiscount: data.couponDiscount,
    couponCode: data.couponCode,
    total: Number(data.total) || 0,
    giftCardAmount: data.giftCardAmount,
    giftCardCode: data.giftCardCode,
    giftCardBalance: data.giftCardBalance,
    paid: Number(data.amountPaid ?? data.total) || 0,
    tendered: data.amountTendered != null ? Number(data.amountTendered) : null,
    change: Number(data.changeAmount) || 0,
    paymentMethod: data.paymentLabel || '',
    notes: data.notes || '',
    // QR code above the thank-you line (Receipt Layout Editor → QR Code; js/share.js)
    qr: window.ReceiptQR ? window.ReceiptQR.escpos(window.ReceiptQR.resolve(posSettings)) : null,
  };
}

// QR code on the HTML bill (Receipt Layout Editor → QR Code; js/share.js)
function receiptQrHtml() {
  return window.ReceiptQR ? window.ReceiptQR.html(window.ReceiptQR.resolve(posSettings)) : '';
}

// Builds the "Invoice" mode document using the SAME 5 real templates (Classic /
// Bold Banner / Minimal / Compact / Executive) and paper/margin/accent-color
// settings as the Settings → Invoice Setup wizard (window.InvoiceTemplates,
// exported from js/navbar.js) — fed with this sale's real data instead of that
// wizard's own hard-coded demo content. Returns null if the template engine
// isn't available (navbar.js failed to load), so callers can fall back to the
// thermal-receipt layout.
function buildInvoiceDocument(data) {
  const IT = window.InvoiceTemplates;
  if (!IT) return null;

  const setup = posInvoiceSetup || {};
  const template = (IT.templates || []).some((tp) => tp.id === setup.template) ? setup.template : 'classic';
  const tplMeta = IT.byId(template);
  const accent = setup.accent_color || tplMeta.accent;
  const paperSize = ['a4', 'a5', 'letter', 'legal'].includes(setup.paper_size) ? setup.paper_size : 'a4';
  const orientation = setup.orientation === 'landscape' ? 'landscape' : 'portrait';
  const geom = IT.geom(paperSize, orientation);
  const mg = {
    top: Number.isFinite(setup.margin_top) ? setup.margin_top : 20,
    bot: Number.isFinite(setup.margin_bottom) ? setup.margin_bottom : 20,
    left: Number.isFinite(setup.margin_left) ? setup.margin_left : 15,
    right: Number.isFinite(setup.margin_right) ? setup.margin_right : 15,
  };
  const headerLayout = ['num-left', 'num-right', 'num-center'].includes(setup.header_layout) ? setup.header_layout : 'num-left';

  const items = data.items.map((it) => ({
    name: esc(it.name),
    desc: esc([it.sku, it.serial ? `S/N ${it.serial}` : null, it.discountPct > 0.05 ? t('{pct}% off', { pct: fmtPct(it.discountPct) }) : null, it.warranty, it.rental].filter(Boolean).join(' · ')),
    qty: esc(fmtQty(it.qty)),
    price: esc(money(it.unit)),
    total: esc(money(it.line)),
  }));

  const totalsLines = [{ label: esc(tReceipt('Subtotal')), value: esc(money(data.subtotal)) }];
  if (data.discountAmount > 0.001) {
    const pctLabel = data.discountPercent ? ` (${data.discountPercent}%)` : '';
    totalsLines.push({ label: esc(tReceipt('Discount') + pctLabel), value: '−' + esc(money(data.discountAmount)), color: '#ef4444' });
  }
  if (data.couponDiscount > 0.001) {
    totalsLines.push({ label: esc(`${t('Coupon')} ${data.couponCode}`.trim()), value: '−' + esc(money(data.couponDiscount)), color: '#ef4444' });
  }
  if (data.giftCardAmount > 0.001) {
    totalsLines.push({ label: esc(`${t('Paid by gift card')} ${data.giftCardCode}`.trim()), value: esc(money(data.giftCardAmount)) });
  }

  const build = (IT.builders || {})[template];
  if (!build) return null;

  const ctx = {
    a: accent,
    mg,
    biz: posSettings.business_name || '',
    addr: posSettings.receipt_address_line || '',
    bizContact: '',
    geomW: geom.wPx,
    geomMinH: `min-height:${geom.hPx}px;`,
    hdrCss: IT.hdrCss(headerLayout) + IT.pageAtCss(geom),
    invoiceNumber: esc(`${posSettings.invoice_prefix || 'INV'}-${data.saleNumber}`),
    issueDate: esc(data.soldAtDate),
    dueDate: esc(data.soldAtDate),
    statusLabel: esc(t('Paid')),
    billToName: esc(data.customerName || t('Walk-in Customer')),
    billToLines: '',
    items,
    totalsLines,
    grandLabel: esc(tReceipt('Total')),
    grandValue: esc(money(data.total)),
    notesHtml: data.notes ? esc(data.notes) : '',
    footerRight: '',
  };

  // A "Custom HTML" layout gets the sale as plain document data; then the
  // custom data blocks (bank details, terms...) go on either layout.
  const inv = {
    kind: 'invoice',
    invoice_number: `${posSettings.invoice_prefix || 'INV'}-${data.saleNumber}`,
    issue_date: data.soldAtDate,
    due_date: data.soldAtDate,
    status: 'paid',
    status_label: t('Paid'),
    customer_name: data.customerName || t('Walk-in Customer'),
    notes: data.notes || '',
    items: data.items.map((it) => {
      const gross = (Number(it.unit) || 0) * (Number(it.qty) || 0);
      return {
        description: [it.name, [it.sku, it.serial ? `S/N ${it.serial}` : null, it.warranty, it.rental].filter(Boolean).join(' · ')].filter(Boolean).join('\n'),
        quantity: Number(it.qty) || 0,
        unit_price: Number(it.unit) || 0,
        discount_amount: Math.max(0, gross - (Number(it.line) || 0)),
        tax_amount: 0,
      };
    }),
    subtotal: Number(data.subtotal) || 0,
    discount_amount: (Number(data.discountAmount) || 0) + (Number(data.couponDiscount) || 0),
    tax_amount: 0,
    total: Number(data.total) || 0,
  };
  const biz = {
    name: posSettings.business_name || '',
    address: posSettings.receipt_address_line || '',
    logoUrl: posSettings.business_logo_url || posSettings.receipt_logo_url || '',
    currency: (posSettings.currency || '').toUpperCase(),
  };
  const html = IT.finish ? IT.finish(setup, build(ctx), inv, biz) : build(ctx);

  return { html, width: geom.wPx, height: geom.hPx };
}

let currentReceiptDoc = null; // { mode, data, html } for the open receipt modal

function renderInvoicePreview(built) {
  const maxW = 400; // preview column budget inside the modal
  const scale = Math.min(1, maxW / built.width);
  const w = Math.round(built.width * scale);
  const h = Math.round(built.height * scale);
  receiptPreviewEl.innerHTML = `<div class="receipt-invoice-frame-wrap" style="width:${w}px;height:${h}px;"><iframe class="receipt-invoice-frame" style="width:${built.width}px;height:${built.height}px;transform:scale(${scale});" scrolling="no"></iframe></div>`;
  receiptPreviewEl.querySelector('iframe').srcdoc = built.html;
}

// afterSale: called from checkout — honours Settings → Printer "Show receipt
// preview after sale"; when that is off the bill prints straight away, no popup.
async function showReceiptModal(sale, { afterSale = false } = {}) {
  const mode = posSettings.receipt_mode === 'invoice' ? 'invoice' : 'bill';
  const data = buildReceiptData(sale);
  const printerCfg = await window.electronAPI.getPrinterConfig().catch(() => null) || {};
  const paperWidth = printerCfg.paperWidth === 58 ? 58 : 80;
  receiptSaleNumberEl.textContent = sale.sale_number || '';

  const built = mode === 'invoice' ? buildInvoiceDocument(data) : null;
  if (built) {
    renderInvoicePreview(built);
    currentReceiptDoc = { mode: 'invoice', data, html: built.html, sale };
  } else {
    receiptPreviewEl.innerHTML = `<div class="receipt-doc receipt-doc--bill" data-paper="${paperWidth}" style="max-width:${window.ReceiptPrinter.previewWidthPx(paperWidth)}px">${renderBillHtml(data)}</div>`;
    currentReceiptDoc = { mode: 'bill', data, html: buildFullReceiptDocument(data, paperWidth), sale };

    if (afterSale && printerCfg.showPreview === false) {
      const res = await window.ReceiptPrinter.print({
        html: currentReceiptDoc.html, escpos: buildEscposReceiptData(data), cfg: printerCfg, auto: true,
      });
      if (!res.ok) showToast(res.message, 'error');
      currentReceiptDoc = null;
      return;
    }
  }
  receiptModal.classList.add('show');
}

function closeReceiptModal() {
  receiptModal.classList.remove('show');
  currentReceiptDoc = null;
}

receiptPrintBtn.addEventListener('click', async () => {
  if (!currentReceiptDoc) return;
  receiptPrintBtn.disabled = true;
  try {
    if (currentReceiptDoc.mode === 'bill') {
      // Thermal bill → configured printer (ESC/POS / silent), or true-size PDF preview when none is set
      const res = await window.ReceiptPrinter.print({
        html: currentReceiptDoc.html, escpos: buildEscposReceiptData(currentReceiptDoc.data),
      });
      if (!res.ok && !res.cancelled) showToast(res.message, 'error');
    } else {
      await window.electronAPI.printHtml(currentReceiptDoc.html); // A4/A5 invoice → system print dialog
    }
  } catch (err) {
    showToast(err.message, 'error');
  } finally {
    receiptPrintBtn.disabled = false;
  }
});

// Send the bill on WhatsApp as text (js/share.js), to the customer's number when the
// sale has a customer with a phone; otherwise WhatsApp asks who to send it to.
receiptWhatsappBtn?.addEventListener('click', async () => {
  if (!currentReceiptDoc || !window.Share) return;
  const { data, sale } = currentReceiptDoc;
  receiptWhatsappBtn.disabled = true;
  try {
    let phone = sale?.customer_phone || sale?.customer?.phone || '';
    const custId = sale?.pos_customer_id || sale?.customer_id || sale?.customer?.id;
    if (!phone && custId) {
      const res = await API.customer(custId).catch(() => null);
      if (res?.status === 200) phone = res.body?.data?.phone || '';
    }
    const text = Share.billText({
      businessName: posSettings.business_name || '',
      saleNumber: data.saleNumber,
      date: data.soldAt,
      customerName: data.customerName,
      items: data.items,
      subtotal: data.subtotal,
      discount: data.discountAmount,
      coupon: data.couponDiscount,
      total: data.total,
      paidLabel: data.paymentLabel,
      paid: data.amountPaid ?? data.total,
      tendered: data.amountTendered != null ? data.amountTendered : null,
      change: data.changeAmount,
      footer: posSettings.receipt_footer || t('Thank you for your purchase!'),
    }, money);
    Share.whatsapp(phone, text);
  } finally {
    receiptWhatsappBtn.disabled = false;
  }
});

receiptDownloadBtn.addEventListener('click', async () => {
  if (!currentReceiptDoc) return;
  receiptDownloadBtn.disabled = true;
  try {
    const filename = `${currentReceiptDoc.data.saleNumber || 'receipt'}.pdf`;
    const res = await window.electronAPI.savePdf(currentReceiptDoc.html, filename);
    if (res.status === 200) showToast(t('Saved to {path}', { path: res.savedPath }), 'success');
    else if (!res.canceled) showToast(res.message || t('Could not save PDF.'), 'error');
  } catch (err) {
    showToast(err.message, 'error');
  } finally {
    receiptDownloadBtn.disabled = false;
  }
});

// ── Checkout modal ───────────────────────────────────────────────────────
function currentOrderTotals() {
  const itemCount = cart.reduce((sum, c) => sum + c.qty, 0);
  const rawSubtotal = cart.reduce((sum, c) => sum + c.price * c.qty, 0);
  const subtotal = cart.reduce((sum, c) => sum + lineTotal(c), 0); // net of per-item discounts
  const itemDiscountTotal = rawSubtotal - subtotal;
  const discountAmount = discountAmountFor(subtotal);
  const discountValue = Math.max(0, Number(discountInput.value) || 0);
  const couponAmount = couponDiscountFor(subtotal - discountAmount);
  const total = subtotal - discountAmount - couponAmount;
  return { itemCount, rawSubtotal, subtotal, itemDiscountTotal, discountType, discountValue, discountAmount, couponAmount, total };
}

// ── Coupon at checkout ───────────────────────────────────────────────────
// One shared code per coupon; it takes a % or flat amount off the bill after
// the order discount. The server works the discount out again and uses up one
// of the coupon's uses (Modules/Pos CouponService::redeemForSale).
let checkoutCoupon = null; // { code, name, discount_type, discount_value }

function couponDiscountFor(amount) {
  if (!checkoutCoupon) return 0;
  const base = Math.max(0, amount);
  const v = Number(checkoutCoupon.discount_value) || 0;
  const d = checkoutCoupon.discount_type === 'percent' ? base * Math.min(100, Math.max(0, v)) / 100 : v;
  return Math.round(Math.min(base, Math.max(0, d)) * 100) / 100;
}

function couponOffText(c) {
  return c.discount_type === 'percent' ? t('{pct}% off', { pct: Number(c.discount_value) }) : t('{amount} off', { amount: money(c.discount_value) });
}

function couponBlockedReason(c) {
  return {
    expired: t('expired on {date}', { date: c.expires_at }),
    scheduled: t('is not valid until {date}', { date: c.valid_from }),
    used: t('has been fully used — no uses left'),
    disabled: t('is disabled'),
  }[c.status] || t('cannot be used');
}

function renderCheckoutCoupon() {
  const { couponAmount } = currentOrderTotals();
  const entryOpen = !document.getElementById('co-cp-entry').hidden;
  document.getElementById('co-cp-toggle').hidden = !!checkoutCoupon || entryOpen;
  document.getElementById('co-cp-applied').hidden = !checkoutCoupon;
  if (!checkoutCoupon) return;
  document.getElementById('co-cp-applied-code').textContent = checkoutCoupon.code;
  document.getElementById('co-cp-applied-sub').textContent = `${checkoutCoupon.name} · ${couponOffText(checkoutCoupon)}`;
  document.getElementById('co-cp-applied-amt').textContent = `−${money(couponAmount)}`;
}

function showCouponEntry(show) {
  document.getElementById('co-cp-entry').hidden = !show;
  if (show) {
    document.getElementById('co-cp-code').value = '';
    setTimeout(() => document.getElementById('co-cp-code').focus(), 30);
  }
  renderCheckoutCoupon();
}

function applyCouponToCheckout(c) {
  checkoutCoupon = { code: c.code, name: c.name, discount_type: c.discount_type, discount_value: Number(c.discount_value) };
  document.getElementById('co-cp-entry').hidden = true;
  refreshCheckoutSummary();
  amountReceivedInput.value = amountDueAfterGiftCard().toFixed(2);
  updateCheckoutTender();
}

async function submitCouponCode() {
  const input = document.getElementById('co-cp-code');
  const code = input.value.trim();
  if (!code) { input.focus(); return; }
  const btn = document.getElementById('co-cp-apply');
  btn.disabled = true;
  btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i>';
  const res = await API.couponLookup(code);
  btn.disabled = false;
  btn.textContent = t('Apply');
  if (res.status !== 200) { showToast(t(res.body?.message || 'Coupon not found.'), 'error'); return; }
  const c = res.body.data;
  if (!c.is_redeemable) { showToast(t('Coupon {code} {reason}.', { code: c.code, reason: couponBlockedReason(c) }), 'error'); return; }
  applyCouponToCheckout(c);
  showToast(t('Coupon applied — {amount} off', { amount: money(currentOrderTotals().couponAmount) }), 'success');
}

document.getElementById('co-cp-toggle').addEventListener('click', () => showCouponEntry(true));
document.getElementById('co-cp-cancel').addEventListener('click', () => showCouponEntry(false));
document.getElementById('co-cp-apply').addEventListener('click', submitCouponCode);
document.getElementById('co-cp-code').addEventListener('keydown', (e) => {
  if (e.key === 'Enter') { e.preventDefault(); submitCouponCode(); }
  if (e.key === 'Escape') { e.stopPropagation(); showCouponEntry(false); }
});
document.getElementById('co-cp-remove').addEventListener('click', () => {
  checkoutCoupon = null;
  refreshCheckoutSummary();
  amountReceivedInput.value = amountDueAfterGiftCard().toFixed(2);
  updateCheckoutTender();
});

function renderOrderItemsTable() {
  orderItemsBodyEl.innerHTML = cart.map((c) => {
    let sub = '';
    if (c.isRental) sub = `${t('Return')} ${c.rentalReturnDate} (${c.rentalDays}d)`;
    else if (c.isDynamic) sub = t('Dynamic');
    return `
      <tr data-key="${c.cartKey}">
        <td>
          <div class="oi-name">${esc(c.name)}</div>
          ${sub ? `<div class="oi-sub">${esc(sub)}</div>` : ''}
          ${c.serialNumber ? `<div class="oi-sub" style="font-family:ui-monospace,Consolas,monospace">S/N ${esc(c.serialNumber)}</div>` : ''}
        </td>
        <td>${c.qty}</td>
        <td class="oi-right">${money(c.price)}</td>
        <td class="oi-disc"><input type="number" class="oi-disc-input" data-key="${c.cartKey}" min="0" max="100" step="0.1" value="${itemDiscountPercent(c)}">%</td>
        <td class="oi-right"><strong class="oi-total-value">${money(lineTotal(c))}</strong></td>
      </tr>`;
  }).join('');
}

orderItemsBodyEl.addEventListener('input', (e) => {
  const input = e.target.closest('.oi-disc-input');
  if (!input) return;
  const item = cart.find((c) => c.cartKey === input.dataset.key);
  if (!item) return;
  item.itemDiscountPercent = Math.min(100, Math.max(0, parseFloat(input.value) || 0));
  const row = input.closest('tr');
  row.querySelector('.oi-total-value').textContent = money(lineTotal(item));
  refreshCheckoutSummary();
});

function refreshCheckoutSummary() {
  const { itemCount, rawSubtotal, subtotal, itemDiscountTotal, discountAmount, total } = currentOrderTotals();
  coSubtotalEl.textContent = money(rawSubtotal);
  coSubtotalFootEl.textContent = money(subtotal);
  coItemCountEl.textContent = itemCount;
  coGrandTotalEl.textContent = money(total);
  if (itemDiscountTotal > 0.001) {
    coItemDiscountRowEl.style.display = '';
    coItemDiscountEl.textContent = `−${money(itemDiscountTotal)}`;
  } else {
    coItemDiscountRowEl.style.display = 'none';
  }
  if (discountAmount > 0.001) {
    coSaveRowEl.style.display = '';
    coSaveEl.textContent = `−${money(discountAmount)}`;
  } else {
    coSaveRowEl.style.display = 'none';
  }
  sumItemsEl.textContent = itemCount;
  sumTotalEl.textContent = money(total);
  checkoutBtn.disabled = cart.length === 0;
  updateCheckoutTender();
}

// ── Gift card at checkout ────────────────────────────────────────────────
// Applied on top of any payment method: the card covers up to its balance,
// the selected method pays what's left. The server re-checks and locks the
// card when the sale is submitted (Modules/Pos GiftCardService::redeemForSale).
let checkoutGiftCard = null; // { code, name, balance }

function giftCardApplied(total) {
  if (!checkoutGiftCard) return 0;
  return Math.round(Math.min(checkoutGiftCard.balance, total) * 100) / 100;
}

function amountDueAfterGiftCard() {
  const { total } = currentOrderTotals();
  return Math.max(0, Math.round((total - giftCardApplied(total)) * 100) / 100);
}

function renderCheckoutGiftCard() {
  const { total } = currentOrderTotals();
  const applied = giftCardApplied(total);
  const entryOpen = !document.getElementById('co-gc-entry').hidden;
  document.getElementById('co-gc-toggle').hidden = !!checkoutGiftCard || entryOpen;
  document.getElementById('co-gc-applied').hidden = !checkoutGiftCard;
  if (!checkoutGiftCard) return;
  document.getElementById('co-gc-applied-code').textContent = checkoutGiftCard.code;
  document.getElementById('co-gc-applied-sub').textContent = t('Balance {from} → {to} left', {
    from: money(checkoutGiftCard.balance),
    to: money(Math.max(0, checkoutGiftCard.balance - applied)),
  });
  document.getElementById('co-gc-applied-amt').textContent = `−${money(applied)}`;
}

function showGiftCardEntry(show) {
  const entry = document.getElementById('co-gc-entry');
  entry.hidden = !show;
  if (show) {
    document.getElementById('co-gc-code').value = '';
    setTimeout(() => document.getElementById('co-gc-code').focus(), 30);
  }
  renderCheckoutGiftCard();
}

// Reason text for a card the server says can't be redeemed right now.
function giftCardBlockedReason(c) {
  return {
    expired: t('expired on {date}', { date: c.expires_at }),
    scheduled: t('is not valid until {date}', { date: c.valid_from }),
    used: t('has no remaining balance'),
    disabled: t('is disabled'),
  }[c.status] || t('cannot be used');
}

function applyGiftCardToCheckout(c) {
  checkoutGiftCard = { code: c.code, name: c.name, balance: Number(c.balance) };
  document.getElementById('co-gc-entry').hidden = true;
  amountReceivedInput.value = amountDueAfterGiftCard().toFixed(2);
  updateCheckoutTender();
}

async function submitGiftCardCode() {
  const input = document.getElementById('co-gc-code');
  const code = input.value.trim();
  if (!code) { input.focus(); return; }
  const btn = document.getElementById('co-gc-apply');
  btn.disabled = true;
  btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i>';
  const res = await API.giftCardLookup(code);
  btn.disabled = false;
  btn.textContent = t('Apply');
  if (res.status !== 200) { showToast(t(res.body?.message || 'Gift card not found.'), 'error'); return; }
  const c = res.body.data;
  if (!c.is_redeemable) { showToast(t('Gift card {code} {reason}.', { code: c.code, reason: giftCardBlockedReason(c) }), 'error'); return; }
  applyGiftCardToCheckout(c);
  showToast(t('Gift card applied — {amount} covered', { amount: money(giftCardApplied(currentOrderTotals().total)) }), 'success');
}

document.getElementById('co-gc-toggle').addEventListener('click', () => showGiftCardEntry(true));
document.getElementById('co-gc-cancel').addEventListener('click', () => showGiftCardEntry(false));
document.getElementById('co-gc-apply').addEventListener('click', submitGiftCardCode);
document.getElementById('co-gc-code').addEventListener('keydown', (e) => {
  if (e.key === 'Enter') { e.preventDefault(); submitGiftCardCode(); }
  if (e.key === 'Escape') { e.stopPropagation(); showGiftCardEntry(false); }
});
document.getElementById('co-gc-remove').addEventListener('click', () => {
  checkoutGiftCard = null;
  amountReceivedInput.value = amountDueAfterGiftCard().toFixed(2);
  updateCheckoutTender();
});

function updateCheckoutTender() {
  const total = amountDueAfterGiftCard();
  coAmountDueEl.textContent = money(total);
  document.getElementById('cheque-amount').textContent = money(total);
  renderCheckoutCoupon();
  renderCheckoutGiftCard();

  const received = parseFloat(amountReceivedInput.value) || 0;
  const change = received - total;
  coChangeEl.textContent = money(Math.abs(change));
  coChangeEl.classList.toggle('negative', change < 0);

  const insufficientCash = paymentMethod === 'cash' && change < -0.001;
  if (paymentMethod === 'credit') renderCreditLimitBox(); // the due changes with coupons / gift cards
  checkoutCompleteBtn.disabled = cart.length === 0 || insufficientCash || creditOverBy() > 0;
}

discountInput.addEventListener('input', () => { renderCart(); refreshCheckoutSummary(); });

numpadEl.addEventListener('click', (e) => {
  const btn = e.target.closest('button[data-key]');
  if (!btn) return;
  const key = btn.dataset.key;
  let val = amountReceivedInput.value;
  // Amount still holds the auto-filled due → the next digit/dot starts a fresh entry
  const isPrefilled = val === amountDueAfterGiftCard().toFixed(2);
  if (key === 'back') val = val.slice(0, -1);
  else if (key === '.') { if (isPrefilled) val = '0.'; else if (!val.includes('.')) val += '.'; }
  else {
    val = (isPrefilled || val === '0' || val === '') ? key : val + key;
    // Max 2 decimal places
    const parts = val.split('.');
    if (parts[1] && parts[1].length > 2) val = parts[0] + '.' + parts[1].slice(0, 2);
  }
  amountReceivedInput.value = val;
  updateCheckoutTender();
});

amountReceivedInput.addEventListener('input', updateCheckoutTender);

exactAmountBtn.addEventListener('click', () => {
  amountReceivedInput.value = amountDueAfterGiftCard().toFixed(2);
  updateCheckoutTender();
});

clearAmountBtn.addEventListener('click', () => {
  amountReceivedInput.value = '';
  updateCheckoutTender();
});

function openCheckoutModal() {
  if (!cart.length) return;
  if (!selectedCustomer && cart.some((c) => c.isRental)) {
    showToast(t('Select a customer before completing a sale with rental products.'), 'error');
    openCustomerPickerModal();
    return;
  }

  document.querySelectorAll('#checkout-payment-methods .pm-btn').forEach((b) => b.classList.remove('active'));
  document.querySelector('#checkout-payment-methods .pm-btn[data-method="cash"]').classList.add('active');
  paymentMethod = 'cash';
  tenderSection.style.display = '';
  resetChequeFields();
  document.getElementById('credit-due-date-input').value = '';
  creditInfo = { customerId: null, data: null }; // re-check the limit — dues may have changed since
  syncChequeSection();
  checkoutNoteInput.value = '';
  checkoutGiftCard = null;
  document.getElementById('co-gc-entry').hidden = true;
  checkoutCoupon = null;
  document.getElementById('co-cp-entry').hidden = true;

  renderOrderItemsTable();
  refreshCheckoutCustomerBox();
  refreshCheckoutSummary();
  amountReceivedInput.value = amountDueAfterGiftCard().toFixed(2);
  updateCheckoutTender();

  checkoutModal.classList.add('show');
  return true;
}

function closeCheckoutModal() {
  checkoutModal.classList.remove('show');
  // A coupon only lives for one checkout — drop it so the cart total goes back to normal.
  if (checkoutCoupon) {
    checkoutCoupon = null;
    refreshCheckoutSummary();
  }
}

checkoutBtn.addEventListener('click', openCheckoutModal);

checkoutCompleteBtn.addEventListener('click', async () => {
  if (!cart.length) return;

  if (!selectedCustomer && cart.some((c) => c.isRental)) {
    showToast(t('Select a customer before completing a sale with rental products.'), 'error');
    openCustomerPickerModal();
    return;
  }
  if (paymentMethod === 'credit' && !selectedCustomer) {
    showToast(t('Select a customer for credit payment.'), 'error');
    openCustomerPickerModal();
    return;
  }
  if (paymentMethod === 'credit' && creditOverBy() > 0) {
    showToast(t('Credit limit exceeded for {name}: available {available}, this sale {total}. Reduce the bill, or receive a payment on their dues first.', {
      name: selectedCustomer.label,
      available: money(creditInfo.data.credit_available),
      total: money(amountDueAfterGiftCard()),
    }), 'error');
    return;
  }
  const creditDueDate = document.getElementById('credit-due-date-input').value;

  const chequeNumber = document.getElementById('cheque-number-input').value.trim();
  const chequeDate = document.getElementById('cheque-date-input').value;
  const chequeBank = document.getElementById('cheque-bank-input').value.trim();
  if (paymentMethod === 'cheque') {
    if (!selectedCustomer) {
      showToast(t('Select a customer for cheque payment.'), 'error');
      openCustomerPickerModal();
      return;
    }
    if (!chequeNumber) {
      showToast(t('Enter the cheque number.'), 'error');
      document.getElementById('cheque-number-input').focus();
      return;
    }
    if (!chequeDate) {
      showToast(t('Enter the date written on the cheque.'), 'error');
      document.getElementById('cheque-date-input').focus();
      return;
    }
  }

  const {
    discountType: orderDiscountType, discountValue: orderDiscountValue, total: orderTotal,
    subtotal: orderSubtotal, discountAmount: orderDiscountAmount, couponAmount: orderCouponAmount,
  } = currentOrderTotals();
  const giftAmount = giftCardApplied(orderTotal);
  const notes = checkoutNoteInput.value.trim();
  const amountTendered = parseFloat(amountReceivedInput.value) || 0;

  checkoutCompleteBtn.disabled = true;
  checkoutCompleteBtn.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> ${t('Processing…')}`;
  try {
    const cashierName = (await window.electronAPI.getConfig().catch(() => null))?.user?.name || null;
    const res = await API.checkout({
      items: cart.map((c) => {
        const item = {
          item_type: 'product',
          product_id: c.product_id,
          quantity: c.qty,
        };
        if (c.customPrice != null) item.custom_unit_price = c.customPrice;
        if (c.isDynamic && !c.dynamicLinked && c.customUnitPrice != null) item.custom_unit_price = c.customUnitPrice;
        if (c.isRental && c.rentalReturnDate) item.rental_return_date = c.rentalReturnDate;
        if (c.hasWarranty) {
          item.warranty_type = c.warrantyType;
          if (c.warrantyType === 'date' && c.warrantyDate) item.warranty_date = c.warrantyDate;
        }
        if (itemDiscountPercent(c) > 0) item.item_discount_percent = itemDiscountPercent(c);
        if (c.serialNumber) item.serial_number = c.serialNumber; // one unit, sold with its serial
        // Offline mode only (stripped in offline.js before sending): the price the
        // customer pays is kept when the sale is uploaded later, and the receipt name.
        item.offline_unit_price = c.price;
        item.offline_name = c.name;
        return item;
      }),
      // Offline mode only: totals for the receipt printed before the sale is uploaded
      offline_summary: {
        subtotal: Math.round(orderSubtotal * 100) / 100,
        discount_amount: Math.round(orderDiscountAmount * 100) / 100,
        coupon_discount: Math.round(orderCouponAmount * 100) / 100,
        gift_card_amount: checkoutGiftCard && giftAmount > 0 ? giftAmount : 0,
        total: Math.round(orderTotal * 100) / 100,
        cashier_name: cashierName,
      },
      payment_method: paymentMethod,
      ...(orderDiscountValue > 0 && orderDiscountType === 'flat' ? { discount_flat: orderDiscountValue } : {}),
      ...(orderDiscountValue > 0 && orderDiscountType === 'percent' ? { discount_percent: orderDiscountValue } : {}),
      ...(selectedCustomer ? { pos_customer_id: selectedCustomer.id } : {}),
      ...(paymentMethod === 'cash' ? { amount_tendered: amountTendered } : {}),
      ...(paymentMethod === 'credit' && creditDueDate ? { credit_due_date: creditDueDate } : {}),
      ...(paymentMethod === 'cheque' ? { cheque_number: chequeNumber, cheque_date: chequeDate, ...(chequeBank ? { cheque_bank: chequeBank } : {}) } : {}),
      ...(checkoutGiftCard && giftAmount > 0 ? { gift_card_code: checkoutGiftCard.code, gift_card_amount: giftAmount } : {}),
      ...(checkoutCoupon ? { coupon_code: checkoutCoupon.code } : {}),
      ...(notes ? { notes } : {}),
    });

    if (res.status !== 201) {
      showToast(t(res.body?.message || 'Checkout failed.'), 'error');
      return;
    }

    const sale = res.body.data;
    if (sale.offline) {
      // No internet: saved on this PC (offline.js), uploads by itself when the internet is back
      showToast(t('No internet - sale saved on this PC as {ref}. It will upload automatically.', { ref: sale.offline_ref }), 'warning');
    } else {
      showToast(t('Sale {number} completed — total {total}', { number: sale.sale_number, total: money(sale.total) }), 'success');
    }
    cart = [];
    renderCart();
    clearCustomerSelection();
    loadProducts(searchInput.value.trim()); // refresh stock counts
    closeCheckoutModal();
    window._tposLastSale = sale; // Touch layout "Last receipt" tile
    await showReceiptModal(sale, { afterSale: true });
  } catch (err) {
    showToast(err.message, 'error');
  } finally {
    checkoutCompleteBtn.innerHTML = `<i class="fa-solid fa-circle-check"></i> ${t('Complete Sale')}`;
    checkoutCompleteBtn.disabled = cart.length === 0;
  }
});

// ── Gift card balance check (cart header button) ─────────────────────────
const giftCheckModal = document.getElementById('gift-check-modal');
const giftCheckCodeInput = document.getElementById('gift-check-code');
const giftCheckResultEl = document.getElementById('gift-check-result');
const giftCheckRunBtn = document.getElementById('gift-check-run');

function openGiftCheckModal() {
  giftCheckCodeInput.value = '';
  giftCheckResultEl.innerHTML = '';
  giftCheckModal.classList.add('show');
  setTimeout(() => giftCheckCodeInput.focus(), 60);
}

function closeGiftCheckModal() {
  giftCheckModal.classList.remove('show');
}

function giftDaysFromToday(ymd) {
  const today = new Date(); today.setHours(0, 0, 0, 0);
  return Math.round((new Date(`${ymd}T00:00:00`) - today) / 86400000);
}

function fmtGiftDateTime(iso) {
  const d = iso ? new Date(iso) : null;
  return d && !isNaN(d.getTime())
    ? d.toLocaleString(i18n.locale, { month: 'short', day: 'numeric', year: 'numeric', hour: '2-digit', minute: '2-digit' })
    : '—';
}

function renderGiftCheckResult(c) {
  let until = t('No expiry');
  if (c.expires_at) {
    const days = giftDaysFromToday(c.expires_at);
    const rel = days > 0 ? t(days === 1 ? '{n} day left' : '{n} days left', { n: days })
      : days === 0 ? t('last day today')
      : t(days === -1 ? '{n} day ago' : '{n} days ago', { n: -days });
    until = `${esc(c.expires_at)} <small>(${esc(rel)})</small>`;
  }
  const txns = c.transactions || [];
  const redeems = txns.filter((x) => x.type === 'redeem');
  const canApply = c.is_redeemable && cart.length > 0;
  const typeLabel = { issue: t('Issued'), redeem: t('Used'), refund: t('Refunded'), adjust: t('Adjusted') };

  const rows = [
    [t('Gift card'), esc(c.name)],
    [t('Code'), `<span class="gc-mono">${esc(c.code)}</span>`],
    [t('Value'), esc(money(c.initial_value))],
    [t('Used'), esc(money(c.used_amount))],
    [t('Valid from'), c.valid_from ? esc(c.valid_from) : '—'],
    [t('Valid until'), until],
    [t('Times used'), String(redeems.length)],
    [t('Last used'), redeems.length ? esc(fmtGiftDateTime(redeems[0].created_at)) : t('Never')],
  ];
  if (c.customer_name) rows.push([t('Customer'), esc(c.customer_name)]);

  giftCheckResultEl.innerHTML = `
    <div class="gc-verdict ${c.is_redeemable ? 'ok' : 'bad'}">
      <i class="fa-solid ${c.is_redeemable ? 'fa-circle-check' : 'fa-circle-xmark'}"></i>
      <div class="gc-verdict-body">
        <div class="gc-verdict-title">${c.is_redeemable ? t('Valid — can be used') : t('Cannot be used')}</div>
        <div class="gc-verdict-sub">${c.is_redeemable ? t('Available balance') : esc(t('This gift card {reason}.', { reason: giftCardBlockedReason(c) }))}</div>
      </div>
      <div class="gc-verdict-amt">${esc(money(c.balance))}</div>
    </div>
    <div class="gc-check-grid">
      ${rows.map(([k, v]) => `<div class="gc-check-k">${k}</div><div class="gc-check-v">${v}</div>`).join('')}
    </div>
    <details class="gc-check-history">
      <summary><i class="fa-solid fa-clock-rotate-left"></i> ${t('Usage history')} (${txns.length})</summary>
      ${txns.map((x) => `
        <div class="gc-hist-row">
          <span>${esc(typeLabel[x.type] || x.type)}${x.sale_number ? ` · ${esc(x.sale_number)}` : ''}<small>${esc(fmtGiftDateTime(x.created_at))}</small></span>
          <span class="${x.amount < 0 ? 'neg' : 'pos'}">${x.amount < 0 ? '−' : '+'}${esc(money(Math.abs(x.amount)))}</span>
        </div>`).join('')}
    </details>
    ${canApply ? `<button type="button" class="checkout-btn gc-use-btn" id="gift-check-use"><i class="fa-solid fa-cash-register"></i> ${t('Use for this sale')}</button>` : ''}`;

  document.getElementById('gift-check-use')?.addEventListener('click', () => {
    closeGiftCheckModal();
    if (openCheckoutModal()) applyGiftCardToCheckout(c);
  });
}

async function runGiftCheck() {
  const code = giftCheckCodeInput.value.trim();
  if (!code) { giftCheckCodeInput.focus(); return; }
  giftCheckRunBtn.disabled = true;
  giftCheckResultEl.innerHTML = `<div class="gc-check-msg"><i class="fa-solid fa-spinner fa-spin"></i> ${t('Checking…')}</div>`;
  const res = await API.giftCardLookup(code);
  giftCheckRunBtn.disabled = false;
  if (res.status !== 200) {
    giftCheckResultEl.innerHTML = `<div class="gc-check-msg err"><i class="fa-solid fa-circle-exclamation"></i> ${esc(t(res.body?.message || 'Gift card not found.'))}</div>`;
    return;
  }
  renderGiftCheckResult(res.body.data);
}

document.getElementById('gift-check-btn').addEventListener('click', openGiftCheckModal);
giftCheckRunBtn.addEventListener('click', runGiftCheck);
giftCheckCodeInput.addEventListener('keydown', (e) => { if (e.key === 'Enter') runGiftCheck(); });
giftCheckModal.querySelector('[data-close="gift-check-modal"]').addEventListener('click', closeGiftCheckModal);
giftCheckModal.addEventListener('mousedown', (e) => { if (e.target === giftCheckModal) closeGiftCheckModal(); });

// ── Coupon check (cart header button) ────────────────────────────────────
const couponCheckModal = document.getElementById('coupon-check-modal');
const couponCheckCodeInput = document.getElementById('coupon-check-code');
const couponCheckResultEl = document.getElementById('coupon-check-result');
const couponCheckRunBtn = document.getElementById('coupon-check-run');

function openCouponCheckModal() {
  couponCheckCodeInput.value = '';
  couponCheckResultEl.innerHTML = '';
  couponCheckModal.classList.add('show');
  setTimeout(() => couponCheckCodeInput.focus(), 60);
}

function closeCouponCheckModal() {
  couponCheckModal.classList.remove('show');
}

function renderCouponCheckResult(c) {
  let until = t('No expiry');
  if (c.expires_at) {
    const days = giftDaysFromToday(c.expires_at);
    const rel = days > 0 ? t(days === 1 ? '{n} day left' : '{n} days left', { n: days })
      : days === 0 ? t('last day today')
      : t(days === -1 ? '{n} day ago' : '{n} days ago', { n: -days });
    until = `${esc(c.expires_at)} <small>(${esc(rel)})</small>`;
  }
  const uses = c.redemptions || [];
  const canApply = c.is_redeemable && cart.length > 0;

  const rows = [
    [t('Coupon'), esc(c.name)],
    [t('Code'), `<span class="gc-mono">${esc(c.code)}</span>`],
    [t('Discount'), esc(couponOffText(c))],
    [t('Uses left'), `${c.remaining} <small>${esc(t('of {n}', { n: c.quantity }))}</small>`],
    [t('Valid from'), c.valid_from ? esc(c.valid_from) : '—'],
    [t('Valid until'), until],
  ];

  couponCheckResultEl.innerHTML = `
    <div class="gc-verdict ${c.is_redeemable ? 'ok' : 'bad'}">
      <i class="fa-solid ${c.is_redeemable ? 'fa-circle-check' : 'fa-circle-xmark'}"></i>
      <div class="gc-verdict-body">
        <div class="gc-verdict-title">${c.is_redeemable ? t('Valid — can be used') : t('Cannot be used')}</div>
        <div class="gc-verdict-sub">${c.is_redeemable ? t('Discount on this bill') : esc(t('This coupon {reason}.', { reason: couponBlockedReason(c) }))}</div>
      </div>
      <div class="gc-verdict-amt">${esc(couponOffText(c))}</div>
    </div>
    <div class="gc-check-grid">
      ${rows.map(([k, v]) => `<div class="gc-check-k">${k}</div><div class="gc-check-v">${v}</div>`).join('')}
    </div>
    <details class="gc-check-history">
      <summary><i class="fa-solid fa-clock-rotate-left"></i> ${t('Usage history')} (${uses.length})</summary>
      ${uses.map((x) => `
        <div class="gc-hist-row">
          <span>${esc(x.sale_number || t('Sale'))}${x.reversed ? ` · ${t('voided')}` : ''}<small>${esc(fmtGiftDateTime(x.created_at))}</small></span>
          <span class="${x.reversed ? 'pos' : 'neg'}">${x.reversed ? '' : '−'}${esc(money(x.discount_amount))}</span>
        </div>`).join('')}
    </details>
    ${canApply ? `<button type="button" class="checkout-btn gc-use-btn cp-use-btn" id="coupon-check-use"><i class="fa-solid fa-cash-register"></i> ${t('Use for this sale')}</button>` : ''}`;

  document.getElementById('coupon-check-use')?.addEventListener('click', () => {
    closeCouponCheckModal();
    if (openCheckoutModal()) applyCouponToCheckout(c);
  });
}

async function runCouponCheck() {
  const code = couponCheckCodeInput.value.trim();
  if (!code) { couponCheckCodeInput.focus(); return; }
  couponCheckRunBtn.disabled = true;
  couponCheckResultEl.innerHTML = `<div class="gc-check-msg"><i class="fa-solid fa-spinner fa-spin"></i> ${t('Checking…')}</div>`;
  const res = await API.couponLookup(code);
  couponCheckRunBtn.disabled = false;
  if (res.status !== 200) {
    couponCheckResultEl.innerHTML = `<div class="gc-check-msg err"><i class="fa-solid fa-circle-exclamation"></i> ${esc(t(res.body?.message || 'Coupon not found.'))}</div>`;
    return;
  }
  renderCouponCheckResult(res.body.data);
}

document.getElementById('coupon-check-btn').addEventListener('click', openCouponCheckModal);
couponCheckRunBtn.addEventListener('click', runCouponCheck);
couponCheckCodeInput.addEventListener('keydown', (e) => { if (e.key === 'Enter') runCouponCheck(); });
couponCheckModal.querySelector('[data-close="coupon-check-modal"]').addEventListener('click', closeCouponCheckModal);
couponCheckModal.addEventListener('mousedown', (e) => { if (e.target === couponCheckModal) closeCouponCheckModal(); });

// ── Cash Drawer: Open Shift ──────────────────────────────────────────────
// Checked once when the POS screen loads. If today's opening float hasn't
// been recorded yet, prompt for it; cashiers can also skip (e.g. businesses
// that don't track a cash drawer). Talks to the same /cash-drawer endpoints
// the full desktop app uses.
async function _checkShiftOpen() {
  const res = await API.cashDrawer();
  if (res.status !== 200) return; // fail open — don't block POS use
  const d = res.body?.data || {};
  if (d.is_opened) return;

  shiftOpenAmountInput.value = '';
  shiftOpenErrorEl.classList.remove('show');
  shiftOpenModal.classList.add('show');
  setTimeout(() => shiftOpenAmountInput.focus(), 80);
}

shiftOpenConfirmBtn.addEventListener('click', async () => {
  const amount = parseFloat(shiftOpenAmountInput.value);
  if (isNaN(amount) || amount < 0) {
    shiftOpenErrorEl.textContent = t('Enter a valid opening amount.');
    shiftOpenErrorEl.classList.add('show');
    return;
  }
  shiftOpenErrorEl.classList.remove('show');
  shiftOpenConfirmBtn.disabled = true;
  shiftOpenConfirmBtn.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i>`;

  const res = await API.cashDrawerOpen(amount);
  shiftOpenConfirmBtn.disabled = false;
  shiftOpenConfirmBtn.innerHTML = `<i class="fa-solid fa-check"></i> ${t('Start Shift')}`;

  if (res.status === 200) {
    shiftOpenModal.classList.remove('show');
    showToast(t('Shift started — opening float {amount}.', { amount: money(amount) }), 'success');
  } else {
    shiftOpenErrorEl.textContent = t(res.body?.message || 'Failed to start shift.');
    shiftOpenErrorEl.classList.add('show');
  }
});

shiftOpenSkipBtn.addEventListener('click', () => {
  shiftOpenModal.classList.remove('show');
});

// ── Cash Drawer: End of Day ───────────────────────────────────────────────
// Opened from the topbar's "End of Day" button. Combines /today-summary
// (sales totals + payment split) with /cash-drawer (opening float, cash
// sales, withdrawals, running balance) into one read-only overview, plus the
// Withdraw Cash action (password-gated — see below).
function methodLabel(method) {
  return { cash: t('Cash'), card: t('Card'), credit: t('Credit'), cheque: t('Cheque') }[method] || esc(method);
}

function openEodModal() {
  eodModal.classList.add('show');
  eodModalBodyEl.innerHTML = `<div class="eod-loading"><i class="fa-solid fa-spinner fa-spin"></i></div>`;
  _loadEodData();
}

function closeEodModal() {
  eodModal.classList.remove('show');
}

let _eodDrawer = null; // last-loaded /cash-drawer response, so the withdraw modal knows the balance

async function _loadEodData() {
  const [summaryRes, drawerRes] = await Promise.all([API.todaySummary(), API.cashDrawer()]);

  if (summaryRes.status !== 200) {
    eodModalBodyEl.innerHTML = `<div class="eod-empty">${t('Could not load today’s summary.')}</div>`;
    return;
  }

  const sales = summaryRes.body?.data?.sales || {};
  const drawer = drawerRes.status === 200 ? (drawerRes.body?.data || null) : null;
  _eodDrawer = drawer;

  const byMethod = sales.by_method || {};
  const methodTabs = ['cash', 'card', 'credit', 'cheque'].map((m) => {
    const entry = byMethod[m] || { count: 0, total: 0 };
    return `<div class="eod-method-tab">
      <div class="eod-method-name">${esc(methodLabel(m))}</div>
      <div class="eod-method-meta">${t('{n} sales', { n: entry.count })} · ${money(entry.total)}</div>
    </div>`;
  }).join('');

  let drawerHtml;
  if (!drawer || !drawer.is_opened) {
    drawerHtml = `
      <p class="eod-empty">${t('Shift not started yet — start it to track opening float and withdrawals.')}</p>
      <div class="eod-actions"><button type="button" class="ghost-btn primary" id="eod-start-shift-btn"><i class="fa-solid fa-cash-register"></i> ${t('Start Shift')}</button></div>`;
  } else {
    const withdrawalsHtml = (drawer.withdrawals || []).length
      ? drawer.withdrawals.map((w) => `
        <div class="eod-withdraw-row">
          <div>
            <div>${esc(w.note || t('Cash withdrawal'))}</div>
            <div class="eod-withdraw-time">${new Date(w.time).toLocaleTimeString(i18n.locale, { hour: '2-digit', minute: '2-digit' })}</div>
          </div>
          <div class="eod-withdraw-amt">−${money(w.amount)}</div>
        </div>`).join('')
      : `<div class="eod-empty">${t('No withdrawals yet today.')}</div>`;

    drawerHtml = `
      <div class="eod-stat-grid">
        <div class="eod-stat"><div class="eod-stat-label">${t('Opening Float')}</div><div class="eod-stat-value">${money(drawer.opening_float)}</div></div>
        <div class="eod-stat"><div class="eod-stat-label">${t('Withdrawals')}</div><div class="eod-stat-value neg">${money(drawer.total_withdrawals)}</div></div>
        <div class="eod-stat accent"><div class="eod-stat-label">${t('Cash Balance')}</div><div class="eod-stat-value pos">${money(drawer.balance)}</div></div>
      </div>
      <div class="eod-section-label">${t('Withdrawals')}</div>
      ${withdrawalsHtml}
      <div class="eod-actions"><button type="button" class="ghost-btn primary" id="eod-withdraw-btn"><i class="fa-solid fa-arrow-up-from-bracket"></i> ${t('Withdraw Cash')}</button></div>`;
  }

  eodModalBodyEl.innerHTML = `
    <div class="eod-section-label">${t("Today's Sales Summary")}</div>
    <div class="eod-stat-grid">
      <div class="eod-stat"><div class="eod-stat-label">${t('Sales')}</div><div class="eod-stat-value">${sales.count ?? 0}</div></div>
      <div class="eod-stat accent"><div class="eod-stat-label">${t('Total Revenue')}</div><div class="eod-stat-value">${money(sales.revenue)}</div></div>
      <div class="eod-stat"><div class="eod-stat-label">${t('Gross Profit')}</div><div class="eod-stat-value">${money(sales.gross_profit)}</div></div>
    </div>
    <div class="eod-section-label">${t('Sales by Payment Method')}</div>
    <div class="eod-method-row">${methodTabs}</div>
    <div class="eod-section-label">${t('Cash Drawer')}</div>
    ${drawerHtml}`;

  const withdrawBtn = document.getElementById('eod-withdraw-btn');
  if (withdrawBtn) withdrawBtn.addEventListener('click', () => openCashWithdrawModal(drawer?.balance ?? null));

  const startShiftBtn = document.getElementById('eod-start-shift-btn');
  if (startShiftBtn) startShiftBtn.addEventListener('click', () => { closeEodModal(); _checkShiftOpen(); });
}

endOfDayBtn.addEventListener('click', openEodModal);

// ── Cash Drawer: Withdraw Cash (password-gated) ──────────────────────────
function openCashWithdrawModal(balance) {
  cashWithdrawAmountInput.value = '';
  cashWithdrawNoteInput.value = '';
  cashWithdrawErrorEl.classList.remove('show');
  cashWithdrawBalanceHintEl.textContent = balance !== null
    ? t('Available balance: {amount}', { amount: money(balance) })
    : '';
  cashWithdrawModal.classList.add('show');
  setTimeout(() => cashWithdrawAmountInput.focus(), 80);
}

function closeCashWithdrawModal() {
  cashWithdrawModal.classList.remove('show');
}

cashWithdrawAllBtn.addEventListener('click', () => {
  const balance = _eodDrawer?.balance ?? null;
  if (balance === null || balance <= 0) return;
  cashWithdrawAmountInput.value = balance.toFixed(2);
  cashWithdrawErrorEl.classList.remove('show');
});

cashWithdrawConfirmBtn.addEventListener('click', () => {
  const amount = parseFloat(cashWithdrawAmountInput.value);
  const balance = _eodDrawer?.balance ?? null;

  if (isNaN(amount) || amount <= 0) {
    cashWithdrawErrorEl.textContent = t('Enter a valid amount.');
    cashWithdrawErrorEl.classList.add('show');
    return;
  }
  if (balance !== null && amount > balance) {
    cashWithdrawErrorEl.textContent = t('Amount exceeds the available cash balance.');
    cashWithdrawErrorEl.classList.add('show');
    return;
  }
  cashWithdrawErrorEl.classList.remove('show');

  const note = cashWithdrawNoteInput.value.trim() || null;
  openPasswordConfirmModal(t('Enter your password to confirm this cash withdrawal.'), async () => {
    const res = await API.cashDrawerWithdraw(amount, note);
    if (res.status === 200) {
      closeCashWithdrawModal();
      showToast(t('Withdrawal of {amount} recorded.', { amount: money(amount) }), 'success');
      _loadEodData();
    } else {
      cashWithdrawErrorEl.textContent = t(res.body?.message || 'Failed to record withdrawal.');
      cashWithdrawErrorEl.classList.add('show');
    }
  });
});

// ── Generic password confirmation gate ────────────────────────────────────
// Reusable for any sensitive action — currently just cash withdrawal.
// Verifies against the logged-in account's own password via /verify-password.
let _passwordConfirmAction = null;

function openPasswordConfirmModal(subtitle, onConfirmed) {
  _passwordConfirmAction = onConfirmed;
  document.getElementById('password-confirm-subtitle').textContent = subtitle;
  passwordConfirmInput.value = '';
  passwordConfirmErrorEl.classList.remove('show');
  passwordConfirmModal.classList.add('show');
  setTimeout(() => passwordConfirmInput.focus(), 80);
}

function closePasswordConfirmModal() {
  passwordConfirmModal.classList.remove('show');
  passwordConfirmInput.value = '';
  _passwordConfirmAction = null;
}

passwordConfirmBtn.addEventListener('click', async () => {
  const password = passwordConfirmInput.value;
  if (!password) {
    passwordConfirmErrorEl.textContent = t('Enter your password.');
    passwordConfirmErrorEl.classList.add('show');
    return;
  }

  passwordConfirmBtn.disabled = true;
  passwordConfirmBtn.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i>`;
  const res = await API.verifyPassword(password);
  passwordConfirmBtn.disabled = false;
  passwordConfirmBtn.innerHTML = `<i class="fa-solid fa-check"></i> ${t('Confirm')}`;

  if (res.status !== 200) {
    passwordConfirmErrorEl.textContent = t(res.body?.message || 'Incorrect password.');
    passwordConfirmErrorEl.classList.add('show');
    passwordConfirmInput.value = '';
    passwordConfirmInput.focus();
    return;
  }

  const action = _passwordConfirmAction;
  passwordConfirmModal.classList.remove('show');
  passwordConfirmInput.value = '';
  _passwordConfirmAction = null;
  if (action) await action();
});

passwordConfirmInput.addEventListener('keydown', (e) => {
  if (e.key === 'Enter') { e.preventDefault(); passwordConfirmBtn.click(); }
});

// ── Settings ────────────────────────────────────────────────────────────
async function loadSettings() {
  const [settingsRes, invoiceSetupRes] = await Promise.all([API.settingsGet(), API.invoiceSetupGet()]);
  if (settingsRes.status === 200) posSettings = settingsRes.body?.data || {};
  if (invoiceSetupRes.status === 200) posInvoiceSetup = invoiceSetupRes.body?.data || {};
  // Installments tab (Alt+4): Settings "Enable installment sales" (on unless turned off)
  const instTab = document.querySelector('.mode-tab[data-mode="installments"]');
  if (instTab) instTab.style.display = window.InstallmentCollect && posSettings.installments_enabled !== false ? '' : 'none';
  discountRow.style.display = posSettings.discount_field_enabled ? '' : 'none';
  discountTypeFlatBtn.textContent = (posSettings.currency || 'LKR').toUpperCase();
  renderProducts();
  renderCart();
}

// ── Keyboard shortcuts (see js/navbar.js for the app-wide F1/F11 ones) ──
function isAnyPosModalOpen() {
  if (window.Variants?.isPickerOpen() || window.Serials?.isOpen() || window.Installments?.isOpen()) return true;
  return [rentalModal, dynamicModal, customerPickerModal, checkoutModal, receiptModal, refundModal,
    shiftOpenModal, eodModal, cashWithdrawModal, passwordConfirmModal, addProductModal, quickSetupModal,
    giftCheckModal, couponCheckModal]
    .some((m) => m.classList.contains('show'));
}

document.addEventListener('keydown', (e) => {
  if (isAnyPosModalOpen()) return;
  const mod = e.ctrlKey || e.metaKey;

  // Ctrl+G gift card balance, Ctrl+K coupon check
  if (mod && !e.shiftKey && !e.altKey) {
    const k = e.key.toLowerCase();
    if (k === 'g') { e.preventDefault(); openGiftCheckModal(); return; }
    if (k === 'k') { e.preventDefault(); openCouponCheckModal(); return; }
  }

  // Alt+1…4 switch Products / Rental / Dynamic / Installments mode tabs
  if (e.altKey && !mod && !e.shiftKey) {
    const mode = { '1': 'products', '2': 'rental', '3': 'dynamic', '4': 'installments' }[e.key];
    const tab = mode && document.querySelector(`.mode-tab[data-mode="${mode}"]`);
    if (tab) {
      e.preventDefault();
      if (tab.style.display !== 'none') tab.click();
      return;
    }
  }

  switch (e.key) {
    case 'F2':
      e.preventDefault();
      if (currentMode === 'installments') { document.getElementById('insc-q')?.select(); break; }
      searchInput.focus();
      searchInput.select();
      break;
    case 'F5':
      e.preventDefault();
      if (currentMode === 'installments') { window.InstallmentCollect?.refreshPos(); break; }
      loadCategories();
      loadProducts(searchInput.value.trim());
      break;
    case 'F8':
      e.preventDefault();
      cart = [];
      renderCart();
      break;
    case 'F9':
      e.preventDefault();
      openRefundModal();
      break;
    case 'F10':
      e.preventDefault();
      openCustomerPickerModal();
      break;
    case 'F12':
      e.preventDefault();
      openCheckoutModal();
      break;
    default: {
      // Barcode scanner capture: route stray typing (focus on a card/button/body) into the search
      const el = document.activeElement;
      const editable = el && (['INPUT', 'TEXTAREA', 'SELECT'].includes(el.tagName) || el.isContentEditable);
      if (editable || mod || e.altKey || e.key.length !== 1) return;
      e.preventDefault();
      // Installments mode: typing / a scanned agreement goes to the plans search
      const target = currentMode === 'installments' ? (document.getElementById('insc-q') || searchInput) : searchInput;
      target.focus();
      target.value += e.key;
      target.dispatchEvent(new Event('input', { bubbles: true }));
    }
  }
});

// ── Init ────────────────────────────────────────────────────────────────
loadSettings();
loadCategories();
loadProducts();
_checkShiftOpen();
renderCart();
focusSearch();
