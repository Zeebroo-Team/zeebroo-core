'use strict';

const $ = (sel) => document.querySelector(sel);
const $$ = (sel) => Array.from(document.querySelectorAll(sel));

const toastEl = document.getElementById('toast');

function showToast(message, type = '') {
  toastEl.textContent = message;
  toastEl.className = `toast show ${type}`;
  clearTimeout(showToast._t);
  showToast._t = setTimeout(() => { toastEl.className = 'toast'; }, 3000);
}

function esc(s) {
  return (s ?? '').toString().replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

let posSettings = {};

function money(n) {
  const amount = (Number(n) || 0).toFixed(2);
  const currency = (posSettings.currency || 'LKR').toUpperCase();
  return posSettings.currency_position === 'before' ? `${currency} ${amount}` : `${amount} ${currency}`;
}

function firstErrorMessage(res, fallback) {
  const firstKey = res.body?.errors ? Object.keys(res.body.errors)[0] : null;
  return t(firstKey ? res.body.errors[firstKey][0] : (res.body?.message || fallback));
}

// ── Header (back button; account menu lives in js/navbar.js) ──────────────
document.getElementById('back-btn').addEventListener('click', () => { window.location.href = 'dashboard.html'; });


// ── Modal helpers ───────────────────────────────────────────────────────
function openModal(id) { document.getElementById(id).classList.add('show'); }
function closeModal(id) { document.getElementById(id).classList.remove('show'); }

document.querySelectorAll('[data-close]').forEach((btn) => {
  btn.addEventListener('click', () => closeModal(btn.dataset.close));
});
document.querySelectorAll('.modal-backdrop').forEach((bg) => {
  bg.addEventListener('click', (e) => { if (e.target === bg) closeModal(bg.id); });
});

// ── Sub-nav panel switching ────────────────────────────────────────────
const subnavCards = document.querySelectorAll('.subnav-card');
subnavCards.forEach((card) => {
  card.addEventListener('click', () => {
    subnavCards.forEach((c) => c.classList.remove('active'));
    card.classList.add('active');
    document.querySelectorAll('.panel').forEach((p) => p.classList.remove('active'));
    document.getElementById(`panel-${card.dataset.panel}`).classList.add('active');
  });
});

// ── Shared caches ───────────────────────────────────────────────────────
let categories = [];    // current page of the Categories table
let allCategories = []; // full flat list, used by pickers (filter dropdown, parent select)
let brands = [];
let units = [];
let products = [];

function selectOptions(list) {
  return list.map((item) => `<option value="${item.id}">${esc(item.name)}</option>`).join('');
}

function refreshPickers() {
  const catFilter = document.getElementById('product-category-filter');
  const cParent = document.getElementById('c-parent');

  const prevFilter = catFilter.value;

  catFilter.innerHTML = `<option value="">${t('All categories')}</option>` + selectOptions(allCategories);
  cParent.innerHTML = `<option value="">${t('None')}</option>` + selectOptions(allCategories);

  catFilter.value = prevFilter;
}

async function loadAllCategories() {
  const res = await API.categoryParentOpts();
  if (res.status !== 200) return;
  allCategories = (res.body.data || []).map((c) => ({ id: c.id, name: c.name || (c.label || '').trim() }));
  refreshPickers();
}

// ── Pagination helper (shared by Products / Categories / Brands / Units) ──
function renderPaginationUI(prefix, page, lastPage, total) {
  const wrap = document.getElementById(`${prefix}-pagination`);
  const info = document.getElementById(`${prefix}-page-info`);
  const prevBtn = document.getElementById(`${prefix}-page-prev`);
  const nextBtn = document.getElementById(`${prefix}-page-next`);
  if (!total || lastPage <= 1) { wrap.style.display = 'none'; return; }
  wrap.style.display = 'flex';
  info.textContent = `${t('Page {page} of {last}', { page, last: lastPage })} · ${t(total === 1 ? '{n} item' : '{n} items', { n: total })}`;
  prevBtn.disabled = page <= 1;
  nextBtn.disabled = page >= lastPage;
}

// ── Categories ──────────────────────────────────────────────────────────
const CATEGORIES_PER_PAGE = 10;
let categoriesPage = 1;
let categoriesMeta = { current_page: 1, last_page: 1, total: 0 };

async function loadCategories() {
  const res = await API.productCategories(document.getElementById('category-search').value.trim(), categoriesPage, CATEGORIES_PER_PAGE);
  if (res.status !== 200) { showToast(t(res.body?.message || 'Could not load categories.'), 'error'); return; }
  categories = res.body.data || [];
  categoriesMeta = res.body.meta || { current_page: 1, last_page: 1, total: categories.length };
  categoriesPage = categoriesMeta.current_page;
  refreshPickers();
  renderCategoryRows();
  renderPaginationUI('category', categoriesMeta.current_page, categoriesMeta.last_page, categoriesMeta.total);
}

function renderCategoryRows() {
  const rowsEl = document.getElementById('category-rows');
  const total = categoriesMeta.total ?? categories.length;
  document.getElementById('category-count-pill').textContent = t(total === 1 ? '{n} category' : '{n} categories', { n: total });
  if (!categories.length) {
    rowsEl.innerHTML = `<tr><td colspan="5" class="empty-state">${t('No categories yet.')}</td></tr>`;
    return;
  }
  rowsEl.innerHTML = categories.map((c) => `
    <tr data-id="${c.id}">
      <td class="row-title">${esc(c.name)}</td>
      <td>${esc(c.parent_name) || '—'}</td>
      <td>${c.products_count ?? 0}</td>
      <td><span class="status-badge ${c.is_active ? 'active' : 'inactive'}">${c.is_active ? t('Active') : t('Inactive')}</span></td>
      <td><div class="row-actions"><button data-action="delete" class="danger" title="${t('Delete')}"><i class="fa-solid fa-trash"></i></button></div></td>
    </tr>`).join('');

  rowsEl.querySelectorAll('tr[data-id]').forEach((tr) => {
    const id = Number(tr.dataset.id);
    tr.querySelector('[data-action="delete"]').addEventListener('click', () => deleteCategory(id));
  });
}

document.getElementById('add-category-btn').addEventListener('click', () => {
  document.getElementById('c-name').value = '';
  document.getElementById('c-description').value = '';
  document.getElementById('c-parent').value = '';
  document.getElementById('c-active').checked = true;
  document.getElementById('category-error').classList.remove('show');
  openModal('category-modal');
  document.getElementById('c-name').focus();
});

document.getElementById('category-save-btn').addEventListener('click', async () => {
  const name = document.getElementById('c-name').value.trim();
  const errEl = document.getElementById('category-error');
  errEl.classList.remove('show');
  if (!name) {
    errEl.textContent = t('Category name is required.');
    errEl.classList.add('show');
    return;
  }

  const payload = {
    name,
    description: document.getElementById('c-description').value.trim() || null,
    parent_id: document.getElementById('c-parent').value || null,
    is_active: document.getElementById('c-active').checked,
  };

  const btn = document.getElementById('category-save-btn');
  btn.disabled = true; btn.textContent = t('Saving…');
  try {
    const res = await API.createProductCategory(payload);
    if (res.status !== 201) {
      errEl.textContent = firstErrorMessage(res, 'Could not save category.');
      errEl.classList.add('show');
      return;
    }
    closeModal('category-modal');
    showToast(t('{name} added.', { name: res.body.data.name }), 'success');
    await Promise.all([loadCategories(), loadAllCategories()]);
  } finally {
    btn.disabled = false; btn.textContent = t('Save Category');
  }
});

async function deleteCategory(id) {
  const cat = categories.find((c) => c.id === id);
  if (!await zeebrooConfirm(t('Delete {name}?', { name: cat ? cat.name : t('this category') }), { okText: t('Delete'), tone: 'danger' })) return;
  const res = await API.deleteProductCategory(id);
  if (res.status !== 200) { showToast(t(res.body?.message || 'Could not delete category.'), 'error'); return; }
  showToast(t('Category deleted.'), 'success');
  if (categories.length === 1 && categoriesPage > 1) categoriesPage--;
  loadCategories();
  loadAllCategories();
}

document.getElementById('category-search').addEventListener('input', debounce(() => { categoriesPage = 1; loadCategories(); }));
document.getElementById('category-page-prev').addEventListener('click', () => { if (categoriesPage > 1) { categoriesPage--; loadCategories(); } });
document.getElementById('category-page-next').addEventListener('click', () => { if (categoriesPage < categoriesMeta.last_page) { categoriesPage++; loadCategories(); } });

// ── Brands ──────────────────────────────────────────────────────────────
const BRANDS_PER_PAGE = 10;
let brandsPage = 1;
let brandsMeta = { current_page: 1, last_page: 1, total: 0 };

async function loadBrands() {
  const res = await API.productBrands(document.getElementById('brand-search').value.trim(), '', brandsPage, BRANDS_PER_PAGE);
  if (res.status !== 200) { showToast(t(res.body?.message || 'Could not load brands.'), 'error'); return; }
  brands = res.body.data || [];
  brandsMeta = res.body.meta || { current_page: 1, last_page: 1, total: brands.length };
  brandsPage = brandsMeta.current_page;
  refreshPickers();
  renderBrandRows();
  renderPaginationUI('brand', brandsMeta.current_page, brandsMeta.last_page, brandsMeta.total);
}

function renderBrandRows() {
  const rowsEl = document.getElementById('brand-rows');
  const total = brandsMeta.total ?? brands.length;
  document.getElementById('brand-count-pill').textContent = t(total === 1 ? '{n} brand' : '{n} brands', { n: total });
  if (!brands.length) {
    rowsEl.innerHTML = `<tr><td colspan="5" class="empty-state">${t('No brands yet.')}</td></tr>`;
    return;
  }
  rowsEl.innerHTML = brands.map((b) => `
    <tr data-id="${b.id}">
      <td class="row-title">${esc(b.name)}</td>
      <td>${b.website ? `<a href="${esc(b.website)}" target="_blank" rel="noopener">${esc(b.website)}</a>` : '—'}</td>
      <td>${b.products_count ?? 0}</td>
      <td><span class="status-badge ${b.is_active ? 'active' : 'inactive'}">${b.is_active ? t('Active') : t('Inactive')}</span></td>
      <td><div class="row-actions"><button data-action="delete" class="danger" title="${t('Delete')}"><i class="fa-solid fa-trash"></i></button></div></td>
    </tr>`).join('');

  rowsEl.querySelectorAll('tr[data-id]').forEach((tr) => {
    const id = Number(tr.dataset.id);
    tr.querySelector('[data-action="delete"]').addEventListener('click', () => deleteBrand(id));
  });
}

document.getElementById('add-brand-btn').addEventListener('click', () => {
  document.getElementById('b-name').value = '';
  document.getElementById('b-website').value = '';
  document.getElementById('b-description').value = '';
  document.getElementById('b-active').checked = true;
  document.getElementById('brand-error').classList.remove('show');
  openModal('brand-modal');
  document.getElementById('b-name').focus();
});

document.getElementById('brand-save-btn').addEventListener('click', async () => {
  const name = document.getElementById('b-name').value.trim();
  const errEl = document.getElementById('brand-error');
  errEl.classList.remove('show');
  if (!name) {
    errEl.textContent = t('Brand name is required.');
    errEl.classList.add('show');
    return;
  }

  const payload = {
    name,
    website: document.getElementById('b-website').value.trim() || null,
    description: document.getElementById('b-description').value.trim() || null,
    is_active: document.getElementById('b-active').checked,
  };

  const btn = document.getElementById('brand-save-btn');
  btn.disabled = true; btn.textContent = t('Saving…');
  try {
    const res = await API.createProductBrand(payload);
    if (res.status !== 201) {
      errEl.textContent = firstErrorMessage(res, 'Could not save brand.');
      errEl.classList.add('show');
      return;
    }
    closeModal('brand-modal');
    showToast(t('{name} added.', { name: res.body.data.name }), 'success');
    await loadBrands();
  } finally {
    btn.disabled = false; btn.textContent = t('Save Brand');
  }
});

async function deleteBrand(id) {
  const brand = brands.find((b) => b.id === id);
  if (!await zeebrooConfirm(t('Delete {name}?', { name: brand ? brand.name : t('this brand') }), { okText: t('Delete'), tone: 'danger' })) return;
  const res = await API.deleteProductBrand(id);
  if (res.status !== 200) { showToast(t(res.body?.message || 'Could not delete brand.'), 'error'); return; }
  showToast(t('Brand deleted.'), 'success');
  if (brands.length === 1 && brandsPage > 1) brandsPage--;
  loadBrands();
}

document.getElementById('brand-search').addEventListener('input', debounce(() => { brandsPage = 1; loadBrands(); }));
document.getElementById('brand-page-prev').addEventListener('click', () => { if (brandsPage > 1) { brandsPage--; loadBrands(); } });
document.getElementById('brand-page-next').addEventListener('click', () => { if (brandsPage < brandsMeta.last_page) { brandsPage++; loadBrands(); } });

// ── Units ───────────────────────────────────────────────────────────────
// The full unit list is fetched once (it also backs the Unit picker in the
// product form), then filtered and paginated entirely client-side.
const UNITS_PER_PAGE = 10;
let unitsPage = 1;

async function loadUnits() {
  const res = await API.productUnits(document.getElementById('unit-search').value.trim());
  if (res.status !== 200) { showToast(t(res.body?.message || 'Could not load units.'), 'error'); return; }
  units = res.body.data || [];
  refreshPickers();
  renderUnitRows();
}

function renderUnitRows() {
  const rowsEl = document.getElementById('unit-rows');
  const search = document.getElementById('unit-search').value.trim().toLowerCase();
  const filtered = search
    ? units.filter((u) => u.name.toLowerCase().includes(search) || (u.abbreviation || '').toLowerCase().includes(search))
    : units;
  document.getElementById('unit-count-pill').textContent = t(filtered.length === 1 ? '{n} unit' : '{n} units', { n: filtered.length });

  const lastPage = Math.max(1, Math.ceil(filtered.length / UNITS_PER_PAGE));
  if (unitsPage > lastPage) unitsPage = lastPage;
  const visible = filtered.slice((unitsPage - 1) * UNITS_PER_PAGE, unitsPage * UNITS_PER_PAGE);

  renderPaginationUI('unit', unitsPage, lastPage, filtered.length);

  if (!visible.length) {
    rowsEl.innerHTML = `<tr><td colspan="5" class="empty-state">${t('No units yet.')}</td></tr>`;
    return;
  }
  rowsEl.innerHTML = visible.map((u) => `
    <tr data-id="${u.id}">
      <td class="row-title">${esc(u.name)}</td>
      <td>${esc(u.abbreviation) || '—'}</td>
      <td>${u.products_count ?? 0}</td>
      <td><span class="status-badge ${u.is_active ? 'active' : 'inactive'}">${u.is_active ? t('Active') : t('Inactive')}</span></td>
      <td><div class="row-actions"><button data-action="delete" class="danger" title="${t('Delete')}"><i class="fa-solid fa-trash"></i></button></div></td>
    </tr>`).join('');

  rowsEl.querySelectorAll('tr[data-id]').forEach((tr) => {
    const id = Number(tr.dataset.id);
    tr.querySelector('[data-action="delete"]').addEventListener('click', () => deleteUnit(id));
  });
}

document.getElementById('add-unit-btn').addEventListener('click', () => {
  document.getElementById('u-name').value = '';
  document.getElementById('u-abbr').value = '';
  document.getElementById('u-active').checked = true;
  document.getElementById('unit-error').classList.remove('show');
  openModal('unit-modal');
  document.getElementById('u-name').focus();
});

document.getElementById('unit-save-btn').addEventListener('click', async () => {
  const name = document.getElementById('u-name').value.trim();
  const errEl = document.getElementById('unit-error');
  errEl.classList.remove('show');
  if (!name) {
    errEl.textContent = t('Unit name is required.');
    errEl.classList.add('show');
    return;
  }

  const payload = {
    name,
    abbreviation: document.getElementById('u-abbr').value.trim() || null,
    is_active: document.getElementById('u-active').checked,
  };

  const btn = document.getElementById('unit-save-btn');
  btn.disabled = true; btn.textContent = t('Saving…');
  try {
    const res = await API.createProductUnit(payload);
    if (res.status !== 201) {
      errEl.textContent = firstErrorMessage(res, 'Could not save unit.');
      errEl.classList.add('show');
      return;
    }
    closeModal('unit-modal');
    showToast(t('{name} added.', { name: res.body.data.name }), 'success');
    await loadUnits();
    const prodUnitSel = document.getElementById('prod-f-unit');
    if (prodUnitSel) {
      const u = res.body.data;
      const opt = document.createElement('option');
      opt.value = String(u.id);
      opt.textContent = u.abbreviation ? `${u.name} (${u.abbreviation})` : u.name;
      prodUnitSel.appendChild(opt);
      prodUnitSel.value = String(u.id);
    }
  } finally {
    btn.disabled = false; btn.textContent = t('Save Unit');
  }
});

async function deleteUnit(id) {
  const unit = units.find((u) => u.id === id);
  if (!await zeebrooConfirm(t('Delete {name}?', { name: unit ? unit.name : t('this unit') }), { okText: t('Delete'), tone: 'danger' })) return;
  const res = await API.deleteProductUnit(id);
  if (res.status !== 200) { showToast(t(res.body?.message || 'Could not delete unit.'), 'error'); return; }
  showToast(t('Unit deleted.'), 'success');
  loadUnits();
}

document.getElementById('unit-search').addEventListener('input', debounce(() => { unitsPage = 1; renderUnitRows(); }, 150));
document.getElementById('unit-page-prev').addEventListener('click', () => { if (unitsPage > 1) { unitsPage--; renderUnitRows(); } });
document.getElementById('unit-page-next').addEventListener('click', () => { unitsPage++; renderUnitRows(); });

// ── Quick-add "+" button inside the product form (Unit picker) ────────
document.querySelectorAll('.mini-add-btn').forEach((btn) => {
  btn.addEventListener('click', () => {
    if (btn.dataset.quick === 'unit') document.getElementById('add-unit-btn').click();
  });
});

// ── Product modal tabs ─────────────────────────────────────────────────
function switchProductTab(tab) {
  document.querySelectorAll('#product-tabs .modal-tab').forEach((t) => t.classList.toggle('active', t.dataset.tab === tab));
  document.querySelectorAll('.tab-pane').forEach((p) => p.classList.toggle('active', p.dataset.pane === tab));
  document.querySelector('.modal-body-tabs').scrollTop = 0;
}
document.querySelectorAll('#product-tabs .modal-tab').forEach((btn) => {
  btn.addEventListener('click', () => switchProductTab(btn.dataset.tab));
});

// ── Products ────────────────────────────────────────────────────────────
function categoryName(ids) {
  if (!ids || !ids.length) return '—';
  const cat = allCategories.find((c) => c.id === ids[0]);
  return cat ? cat.name : '—';
}

function renderProductRows() {
  const rowsEl = document.getElementById('product-rows');
  const total = productsMeta.total ?? products.length;
  document.getElementById('product-count-pill').textContent = t(total === 1 ? '{n} product' : '{n} products', { n: total });
  if (!products.length) {
    rowsEl.innerHTML = `<tr><td colspan="7" class="empty-state">${t('No products found.')}</td></tr>`;
    return;
  }
  rowsEl.innerHTML = products.map((p) => {
    const stock = Number(p.stock_quantity) || 0;
    const stockClass = stock <= 0 ? 'out' : (stock <= 5 ? 'low' : 'active');
    const stockLabel = t(stock <= 0 ? 'Out of stock' : (stock <= 5 ? 'Low stock' : 'In stock'));
    const badges = [
      p.has_warranty ? `<span class="row-flag" title="${t('Warranty')}"><i class="fa-solid fa-shield-halved"></i></span>` : '',
      p.is_rental ? `<span class="row-flag" title="${t('Rental')}"><i class="fa-solid fa-key"></i></span>` : '',
      p.is_subscription ? `<span class="row-flag" title="${t('Subscription')}"><i class="fa-solid fa-repeat"></i></span>` : '',
      p.is_bundle ? `<span class="row-flag" title="${t('Bundle')}"><i class="fa-solid fa-cubes"></i></span>` : '',
    ].join('');
    const priceText = p.has_variants && window.Variants
      ? Variants.priceRangeText(p, money)
      : money(p.discounted_sell_price ?? p.unit_sell_price);
    return `
    <tr data-id="${p.id}">
      <td>
        <div class="row-title">${esc(p.name)} ${badges}${window.Variants ? Variants.badgeHtml(p) : ''}</div>
        ${p.sku ? `<div class="row-sub">${esc(p.sku)}</div>` : ''}
      </td>
      <td>${esc(categoryName(p.category_ids))}</td>
      <td>${esc(p.unit) || '—'}</td>
      <td>${priceText}</td>
      <td>${Math.floor(stock)}</td>
      <td><span class="status-badge ${stockClass}">${stockLabel}</span></td>
      <td>
        <div class="row-actions">
          <button data-action="edit" title="${t('Edit')}"><i class="fa-solid fa-pen"></i></button>
          <button data-action="delete" class="danger" title="${t('Delete')}"><i class="fa-solid fa-trash"></i></button>
        </div>
      </td>
    </tr>`;
  }).join('');

  rowsEl.querySelectorAll('tr[data-id]').forEach((tr) => {
    const id = Number(tr.dataset.id);
    const p = products.find((x) => x.id === id);
    tr.style.cursor = 'pointer';
    tr.addEventListener('click', (e) => { if (!e.target.closest('.row-actions')) openProductDetail(id, p?.name); });
    tr.querySelector('[data-action="edit"]').addEventListener('click', (e) => { e.stopPropagation(); openEditProduct(id); });
    tr.querySelector('[data-action="delete"]').addEventListener('click', (e) => { e.stopPropagation(); deleteProductRow(id); });
  });
}

const PRODUCTS_PER_PAGE = 20;
let productsPage = 1;
let productsMeta = { current_page: 1, last_page: 1, total: 0 };

async function loadProducts() {
  document.getElementById('product-rows').innerHTML = `<tr><td colspan="7" class="loading-state">${t('Loading products…')}</td></tr>`;
  const res = await API.productList({
    q: document.getElementById('product-search').value.trim(),
    categoryId: document.getElementById('product-category-filter').value,
    page: productsPage,
    perPage: PRODUCTS_PER_PAGE,
    grouped: true, // a product with variants is one row (its variants are in the detail view)
  });
  if (res.status !== 200) {
    document.getElementById('product-rows').innerHTML =
      `<tr><td colspan="7" class="empty-state">${t('Could not load products ({reason}).', { reason: t(res.body?.message) || res.status })}</td></tr>`;
    return;
  }
  products = res.body.data || [];
  productsMeta = res.body.meta || { current_page: 1, last_page: 1, total: products.length };
  productsPage = productsMeta.current_page;
  renderProductRows();
  renderPaginationUI('product', productsMeta.current_page, productsMeta.last_page, productsMeta.total);
}

async function deleteProductRow(id) {
  const p = products.find((x) => x.id === id);
  if (!await zeebrooConfirm(t('Delete {name}? This cannot be undone.', { name: p ? p.name : t('this product') }), { okText: t('Delete'), tone: 'danger' })) return;
  const res = await API.deleteProduct(id);
  if (res.status !== 200) { showToast(t(res.body?.message || 'Could not delete product.'), 'error'); return; }
  showToast(t('Product deleted.'), 'success');
  if (products.length === 1 && productsPage > 1) productsPage--;
  loadProducts();
}

document.getElementById('product-search').addEventListener('input', debounce(() => { productsPage = 1; loadProducts(); }));
document.getElementById('product-category-filter').addEventListener('change', () => { productsPage = 1; loadProducts(); });
document.getElementById('product-page-prev').addEventListener('click', () => { if (productsPage > 1) { productsPage--; loadProducts(); } });
document.getElementById('product-page-next').addEventListener('click', () => { if (productsPage < productsMeta.last_page) { productsPage++; loadProducts(); } });

// ── Add / Edit product modal ───────────────────────────────────────────
const _DELIVERY_PARTNERS_META = {
  dhl:     { name: 'DHL Express',  icon: 'fa-earth-americas', desc: 'International express courier with time-definite delivery worldwide.' },
  fedex:   { name: 'FedEx',        icon: 'fa-box-open',       desc: 'Fast and reliable global shipping with real-time package tracking.' },
  uber:    { name: 'Uber',         icon: 'fa-car-side',       desc: 'On-demand local delivery via the Uber courier network.' },
  pickme:  { name: 'PickMe',       icon: 'fa-motorcycle',     desc: "Sri Lanka's leading ride-hailing platform with parcel delivery." },
  koobiyo: { name: 'Koobiyo',      icon: 'fa-bicycle',        desc: 'Last-mile e-commerce delivery built for Sri Lanka businesses.' },
  pronto:  { name: 'Pronto Lanka', icon: 'fa-truck-fast',     desc: 'Scheduled and same-day delivery across Sri Lanka.' },
};

const _prod = {
  editingId:      null,
  _optionsLoaded: false,
  _nextTempId:    -1,
  catOptions:     [],
  brandOptions:   [],
  selectedCats:   [],
  selectedBrands: [],
  tags:           [],
  imageFileId:        null,
  bundleItems:        [],
  _bundleSearchWired: false,
  batches:            [],
  batchPricing:       false,
};

// ── SKU generator ──────────────────────────────────────────────────────
function _prodGenerateSku() {
  const chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
  let s = 'PRD-';
  for (let i = 0; i < 8; i++) s += chars[Math.floor(Math.random() * chars.length)];
  $('#prod-f-sku').value = s;
  if (!_prod.editingId) _prodBatchRender();
}
$('#prod-sku-gen')?.addEventListener('click', _prodGenerateSku);
$('#prod-f-sku')?.addEventListener('input', () => { if (!_prod.editingId) _prodBatchRender(); });

// ── Image picker (upload or browse the online file manager) ───────────
const _imgPicker = { _pendingFilePath: null, _folderId: null, _onPick: null };

// onPick(fileId, url) receives the chosen image instead of the main product
// image (used by the variant rows).
function _imgPickerOpen(onPick) {
  _imgPicker._onPick = typeof onPick === 'function' ? onPick : null;
  openModal('img-picker-modal');
  _imgPickerTabSwitch('upload');
}
function _imgPickerSelected(fileId, url) {
  if (_imgPicker._onPick) _imgPicker._onPick(fileId, url);
  else _prodSetImage(fileId, url);
  _imgPickerClose();
}
window.openProductImagePicker = (onPick) => _imgPickerOpen(onPick);
function _imgPickerClose() {
  closeModal('img-picker-modal');
  _imgPicker._pendingFilePath = null;
  _imgPicker._onPick = null;
  $('#img-upload-preview').style.display = 'none';
  $('#img-upload-drop').style.display = 'block';
}
function _imgPickerTabSwitch(tab) {
  $$('.img-tab-btn').forEach((b) => b.classList.toggle('active', b.dataset.tab === tab));
  $('#img-tab-upload').style.display = tab === 'upload' ? 'block' : 'none';
  $('#img-tab-fm').style.display = tab === 'fm' ? 'block' : 'none';
  if (tab === 'fm') _imgPickerLoadFm(null);
}
async function _imgPickerBrowseFile() {
  const result = await window.electronAPI.showOpenDialog({
    title: t('Select Image'),
    filters: [{ name: t('Images'), extensions: ['jpg', 'jpeg', 'png', 'gif', 'webp'] }],
    properties: ['openFile'],
  });
  if (result.canceled || !result.filePaths.length) return;
  const fp = result.filePaths[0];
  _imgPicker._pendingFilePath = fp;
  const name = fp.split(/[\\/]/).pop();
  $('#img-upload-preview-name').textContent = name;
  $('#img-upload-preview-img').src = 'file://' + fp;
  $('#img-upload-preview').style.display = 'block';
  $('#img-upload-drop').style.display = 'none';
}
async function _imgPickerUploadAndUse() {
  if (!_imgPicker._pendingFilePath) return;
  const btn = $('#img-upload-confirm');
  btn.disabled = true;
  btn.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> ${t('Uploading…')}`;
  const res = await window.electronAPI.apiUpload('/online/file-manager/upload', _imgPicker._pendingFilePath);
  btn.disabled = false;
  btn.innerHTML = `<i class="fa-solid fa-upload"></i> ${esc(t('Upload & Use'))}`;
  if (res.status === 201 && res.body?.data?.length) {
    const file = res.body.data[0];
    _imgPickerSelected(file.id, file.url);
  } else {
    showToast(t(res.body?.message || 'Upload failed'), 'error');
  }
}
async function _imgPickerLoadFm(folderId) {
  _imgPicker._folderId = folderId;
  $('#img-fm-grid').innerHTML = '<div class="img-fm-loading"><i class="fa-solid fa-spinner fa-spin"></i></div>';
  const res = await API.fileManagerBrowse(folderId, true);
  if (res.status !== 200) { $('#img-fm-grid').innerHTML = `<div class="img-fm-loading">${t('Failed to load')}</div>`; return; }
  const { folders, files, breadcrumbs } = res.body;
  const bcParts = [{ id: null, name: t('Root') }, ...(breadcrumbs || [])];
  $('#img-fm-breadcrumb').innerHTML = bcParts.map((b, i) =>
    i < bcParts.length - 1
      ? `<button class="img-fm-bc-btn" data-folder="${b.id ?? ''}">${esc(b.name)}</button><i class="fa-solid fa-chevron-right" style="font-size:9px"></i>`
      : `<span>${esc(b.name)}</span>`
  ).join('');
  $('#img-fm-breadcrumb').querySelectorAll('.img-fm-bc-btn').forEach((btn) => {
    btn.addEventListener('click', () => _imgPickerLoadFm(btn.dataset.folder ? parseInt(btn.dataset.folder) : null));
  });
  const folderHtml = (folders || []).map((f) =>
    `<div class="img-fm-folder" data-folder-id="${f.id}"><i class="fa-solid fa-folder" style="font-size:24px;color:#f39c12"></i><span class="img-fm-file-name">${esc(f.name)}</span></div>`
  ).join('');
  const fileHtml = (files || []).map((f) =>
    `<div class="img-fm-file" data-file-id="${f.id}" data-url="${esc(f.url)}"><img src="${esc(f.url)}" alt="" loading="lazy"><span class="img-fm-file-name">${esc(f.name)}</span></div>`
  ).join('');
  $('#img-fm-grid').innerHTML = folderHtml + fileHtml || `<div class="img-fm-loading" style="color:var(--muted)">${t('No images found')}</div>`;
  $('#img-fm-grid').querySelectorAll('.img-fm-folder').forEach((el) => {
    el.addEventListener('click', () => _imgPickerLoadFm(parseInt(el.dataset.folderId)));
  });
  $('#img-fm-grid').querySelectorAll('.img-fm-file').forEach((el) => {
    el.addEventListener('click', () => _imgPickerSelected(parseInt(el.dataset.fileId), el.dataset.url));
  });
}
function _prodSetImage(fileId, url) {
  _prod.imageFileId = fileId;
  const thumb = $('#prod-img-thumb');
  thumb.innerHTML = url ? `<img src="${esc(url)}" alt="">` : '<i class="fa-regular fa-image" style="font-size:22px;color:var(--text-muted)"></i>';
  $('#prod-img-remove').style.display = url ? 'inline-flex' : 'none';
}
$('#prod-img-choose')?.addEventListener('click', _imgPickerOpen);
$('#prod-img-remove')?.addEventListener('click', () => _prodSetImage(null, null));
$('#img-upload-drop')?.addEventListener('click', _imgPickerBrowseFile);
$('#img-upload-confirm')?.addEventListener('click', _imgPickerUploadAndUse);
$$('.img-tab-btn').forEach((btn) => btn.addEventListener('click', () => _imgPickerTabSwitch(btn.dataset.tab)));

// ── Opening stock batches (create mode) ────────────────────────────────
function _prodBatchRender() {
  const wrap = $('#prod-batch-wrap');
  if (!wrap) return;
  const sku = ($('#prod-f-sku')?.value || '').trim();
  const pricing = _prod.batchPricing;
  if (!_prod.batches.length) {
    wrap.innerHTML = `<div class="prod-batch-empty"><i class="fa-solid fa-inbox"></i> ${t('No batches yet — click "Add Batch" to start')}</div>`;
    return;
  }
  wrap.innerHTML = `<table class="prod-batch-table">
    <thead><tr>
      <th class="prod-batch-num">#</th>
      <th>${t('Batch SKU')}</th>
      <th style="width:110px">${t('Quantity')}</th>
      ${pricing ? `
      <th style="width:120px">${t('Cost Price')}</th>
      <th style="width:120px">${t('Selling Price')}</th>
      <th style="width:120px">${t('Wholesale Price')}</th>
      ` : ''}
      <th style="width:36px"></th>
    </tr></thead>
    <tbody>${_prod.batches.map((b, i) => {
      const num = String(i + 1).padStart(2, '0');
      const batchSku = sku ? `${sku}-${num}` : '—';
      return `<tr>
        <td class="prod-batch-num">${num}</td>
        <td class="prod-batch-sku-cell">${esc(batchSku)}</td>
        <td><input type="number" class="prod-batch-qty po-field-input" data-idx="${i}" value="${esc(String(b.qty))}" min="0" step="0.001" placeholder="0"></td>
        ${pricing ? `
        <td><input type="number" class="prod-batch-cost po-field-input" data-idx="${i}" value="${esc(String(b.cost))}" min="0" step="0.01" placeholder="0.00"></td>
        <td><input type="number" class="prod-batch-selling po-field-input" data-idx="${i}" value="${esc(String(b.selling))}" min="0" step="0.01" placeholder="0.00"></td>
        <td><input type="number" class="prod-batch-wholesale po-field-input" data-idx="${i}" value="${esc(String(b.wholesale))}" min="0" step="0.01" placeholder="${t('optional')}"></td>
        ` : ''}
        <td><button type="button" class="prod-batch-del" data-idx="${i}"><i class="fa-solid fa-trash"></i></button></td>
      </tr>`;
    }).join('')}</tbody>
  </table>`;
  wrap.querySelectorAll('.prod-batch-qty').forEach((inp) => inp.addEventListener('input', () => { _prod.batches[+inp.dataset.idx].qty = inp.value; }));
  wrap.querySelectorAll('.prod-batch-cost').forEach((inp) => inp.addEventListener('input', () => { _prod.batches[+inp.dataset.idx].cost = inp.value; }));
  wrap.querySelectorAll('.prod-batch-selling').forEach((inp) => inp.addEventListener('input', () => { _prod.batches[+inp.dataset.idx].selling = inp.value; }));
  wrap.querySelectorAll('.prod-batch-wholesale').forEach((inp) => inp.addEventListener('input', () => { _prod.batches[+inp.dataset.idx].wholesale = inp.value; }));
  wrap.querySelectorAll('.prod-batch-del').forEach((btn) => btn.addEventListener('click', () => { _prod.batches.splice(+btn.dataset.idx, 1); _prodBatchRender(); }));
}
$('#prod-batch-add-btn')?.addEventListener('click', () => { _prod.batches.push({ qty: '', cost: '', selling: '', wholesale: '' }); _prodBatchRender(); });
$('#prod-batch-pricing-chk')?.addEventListener('change', function () { _prod.batchPricing = this.checked; _prodBatchRender(); });

// ── Bundle items ────────────────────────────────────────────────────────
function _prodBundleRender() {
  const list = $('#prod-bundle-items');
  const count = _prod.bundleItems.length;
  const countEl = $('#prod-bundle-count');
  if (countEl) countEl.textContent = t(count === 1 ? '{n} item in bundle' : '{n} items in bundle', { n: count });

  if (!count) {
    list.innerHTML = `<div class="prod-bundle-empty"><i class="fa-solid fa-box-open"></i> ${t('No items yet — search above to add products')}</div>`;
    return;
  }
  list.innerHTML = _prod.bundleItems.map((item, i) => `
    <div class="prod-bundle-item" data-idx="${i}">
      <span class="prod-bundle-item-idx">${i + 1}</span>
      <span class="prod-bundle-item-name" title="${esc(item.name)}">${esc(item.name)}</span>
      <div class="prod-bundle-qty-ctrl">
        <button class="prod-bundle-qty-btn" data-idx="${i}" data-action="dec" type="button">−</button>
        <input type="number" class="prod-bundle-item-qty" min="0.001" step="1" value="${item.quantity}" data-idx="${i}">
        <button class="prod-bundle-qty-btn" data-idx="${i}" data-action="inc" type="button">+</button>
      </div>
      <button class="prod-bundle-item-rm" data-idx="${i}" type="button" title="${t('Remove')}"><i class="fa-solid fa-xmark"></i></button>
    </div>`).join('');

  list.querySelectorAll('.prod-bundle-item-qty').forEach((inp) => {
    inp.addEventListener('change', () => {
      const idx = parseInt(inp.dataset.idx);
      if (_prod.bundleItems[idx]) {
        const v = parseFloat(inp.value);
        _prod.bundleItems[idx].quantity = v > 0 ? v : 1;
        inp.value = _prod.bundleItems[idx].quantity;
      }
    });
  });
  list.querySelectorAll('.prod-bundle-qty-btn').forEach((btn) => {
    btn.addEventListener('click', () => {
      const idx = parseInt(btn.dataset.idx);
      const item = _prod.bundleItems[idx];
      if (!item) return;
      const step = btn.dataset.action === 'inc' ? 1 : -1;
      item.quantity = Math.max(1, Math.round((item.quantity + step) * 1000) / 1000);
      const qtyInp = list.querySelector(`.prod-bundle-item-qty[data-idx="${idx}"]`);
      if (qtyInp) qtyInp.value = item.quantity;
    });
  });
  list.querySelectorAll('.prod-bundle-item-rm').forEach((btn) => {
    btn.addEventListener('click', () => {
      _prod.bundleItems.splice(parseInt(btn.dataset.idx), 1);
      _prodBundleRender();
      const inp = $('#prod-bundle-search');
      if (inp && inp.value.trim()) inp.dispatchEvent(new Event('input'));
    });
  });
}
function _prodBundleAddItem(id, name) {
  const existing = _prod.bundleItems.find((b) => b.product_id === id);
  if (existing) { existing.quantity += 1; _prodBundleRender(); }
  else { _prod.bundleItems.push({ product_id: id, name, quantity: 1 }); _prodBundleRender(); }
}
function _prodBundleWireSearch() {
  const inp = $('#prod-bundle-search');
  const dd = $('#prod-bundle-dd');
  if (!inp || !dd) return;
  const hide = () => { dd.style.display = 'none'; };
  let _timer = null;
  const refresh = async () => {
    const q = inp.value.trim();
    if (!q) { hide(); return; }
    const res = await API.productSearch(q, 20);
    if (res.status !== 200) { hide(); return; }
    if (inp.value.trim() !== q) return;
    const found = res.body?.data || [];
    if (!found.length) {
      _tagPositionDd(inp, dd);
      dd.innerHTML = `<div class="tag-dd-empty">${t('No products found')}</div>`;
      dd.style.display = 'block';
      return;
    }
    const addedIds = new Set(_prod.bundleItems.map((b) => b.product_id));
    dd.innerHTML = found.map((p, i) => {
      const added = addedIds.has(p.id);
      return `<div class="bundle-dd-item${i === 0 && !added ? ' focused' : ''}" data-id="${p.id}" data-name="${esc(p.name)}">
        <span class="bundle-dd-item-name">${esc(p.name)}</span>
        ${added ? `<span class="bundle-dd-item-added"><i class="fa-solid fa-check"></i> ${t('Added')}</span>` : `<button class="bundle-add-btn" type="button"><i class="fa-solid fa-plus"></i> ${t('Add')}</button>`}
      </div>`;
    }).join('');
    _tagPositionDd(inp, dd);
    dd.querySelectorAll('.bundle-dd-item').forEach((item) => {
      const addBtn = item.querySelector('.bundle-add-btn');
      if (addBtn) {
        addBtn.addEventListener('mousedown', (e) => {
          e.preventDefault();
          _prodBundleAddItem(parseInt(item.dataset.id), item.dataset.name);
          inp.dispatchEvent(new Event('input'));
          inp.focus();
        });
      }
    });
    dd.style.display = 'block';
  };
  inp.addEventListener('input', () => { clearTimeout(_timer); _timer = setTimeout(refresh, 250); });
  inp.addEventListener('focus', refresh);
  inp.addEventListener('blur', () => setTimeout(hide, 200));
  const scrollParent = inp.closest('.modal-body-tabs');
  if (scrollParent) scrollParent.addEventListener('scroll', hide, { passive: true });
}
$('#prod-f-bundle')?.addEventListener('change', function () {
  const on = this.checked;
  const sec = $('#prod-bundle-section');
  sec.style.display = on ? 'flex' : 'none';
  if (on) {
    if (!_prod._bundleSearchWired) { _prodBundleWireSearch(); _prod._bundleSearchWired = true; }
    setTimeout(() => { sec.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); $('#prod-bundle-search')?.focus(); }, 50);
  }
});

// ── Tag-input helpers (used for free-form tags, categories, brands) ────
function _tagRender(tagsId, selected, onRemove) {
  const el = $(`#${tagsId}`);
  el.innerHTML = selected.map((item) => {
    const display = item.label || item.name;
    return `<span class="tag-chip" title="${esc(display)}">
      <span style="overflow:hidden;text-overflow:ellipsis;max-width:160px">${esc(display)}</span>
      <button class="tag-chip-x" data-id="${item.id}" type="button"><i class="fa-solid fa-xmark"></i></button>
    </span>`;
  }).join('');
  el.querySelectorAll('.tag-chip-x').forEach((btn) => {
    btn.addEventListener('click', (e) => { e.stopPropagation(); onRemove(parseInt(btn.dataset.id)); });
  });
}
function _tagPositionDd(inputEl, ddEl) {
  const wrap = inputEl.closest('.tag-input-wrap, .prod-bundle-search-wrap') || inputEl;
  const r = wrap.getBoundingClientRect();
  ddEl.style.top = `${r.bottom + 3}px`;
  ddEl.style.left = `${r.left}px`;
  ddEl.style.width = `${r.width}px`;
}
function _tagShowDd(inputEl, ddEl, options, selectedIds, onSelect, onCreate) {
  const q = inputEl.value.trim();
  const qLower = q.toLowerCase();
  const filtered = options.filter((o) => !selectedIds.includes(o.id) && ((o.label || o.name).toLowerCase().includes(qLower) || o.name.toLowerCase().includes(qLower)));
  const rows = filtered.slice(0, 30).map((o, i) => {
    const display = o.label || o.name;
    return `<div class="tag-dd-item${i === 0 ? ' focused' : ''}" data-id="${o.id}" data-name="${esc(o.name)}" data-label="${esc(display)}">${esc(display)}</div>`;
  });
  const hasExact = options.some((o) => o.name.toLowerCase() === qLower);
  if (q && !hasExact && onCreate) {
    rows.push(`<div class="tag-dd-item tag-dd-create" data-create="${esc(q)}"><i class="fa-solid fa-plus"></i> ${t('Create "{name}"', { name: esc(q) })}</div>`);
  }
  _tagPositionDd(inputEl, ddEl);
  if (!rows.length) {
    ddEl.innerHTML = `<div class="tag-dd-empty">${q ? t('No matches') : t('Type to search…')}</div>`;
    ddEl.style.display = 'block';
    return;
  }
  ddEl.innerHTML = rows.join('');
  ddEl.querySelectorAll('.tag-dd-item:not(.tag-dd-create)').forEach((item) => {
    item.addEventListener('mousedown', (e) => {
      e.preventDefault();
      onSelect({ id: parseInt(item.dataset.id), name: item.dataset.name, label: item.dataset.label });
      inputEl.value = '';
      ddEl.style.display = 'none';
    });
  });
  if (onCreate) {
    ddEl.querySelector('.tag-dd-create')?.addEventListener('mousedown', (e) => {
      e.preventDefault();
      onCreate(q);
      inputEl.value = '';
      ddEl.style.display = 'none';
    });
  }
  ddEl.style.display = 'block';
}
function _tagWireInput(inputId, ddId, getOptions, getSelected, onSelect, onCreate) {
  const inputEl = $(`#${inputId}`);
  const ddEl = $(`#${ddId}`);
  if (!inputEl || !ddEl) return;
  const hide = () => { ddEl.style.display = 'none'; };
  const refresh = () => _tagShowDd(inputEl, ddEl, getOptions(), getSelected().map((x) => x.id), onSelect, onCreate);
  inputEl.addEventListener('focus', refresh);
  inputEl.addEventListener('input', refresh);
  inputEl.addEventListener('blur', () => setTimeout(hide, 200));
  inputEl.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') { hide(); inputEl.blur(); return; }
    if (e.key === 'Enter') {
      e.preventDefault();
      const first = ddEl.querySelector('.tag-dd-item');
      if (first) first.dispatchEvent(new MouseEvent('mousedown', { bubbles: true }));
    }
  });
  const scrollParent = inputEl.closest('.modal-body-tabs');
  if (scrollParent) scrollParent.addEventListener('scroll', hide, { passive: true });
  window.addEventListener('resize', hide, { passive: true });
}

// ── Free-form product tags ─────────────────────────────────────────────
function _prodTagsRender() {
  const el = $('#prod-tags-tags');
  if (!el) return;
  el.innerHTML = _prod.tags.map((t, i) => `
    <span class="tag-chip" title="${esc(t)}">
      <span style="overflow:hidden;text-overflow:ellipsis;max-width:160px">${esc(t)}</span>
      <button class="tag-chip-x" data-idx="${i}" type="button"><i class="fa-solid fa-xmark"></i></button>
    </span>`).join('');
  el.querySelectorAll('.tag-chip-x').forEach((btn) => {
    btn.addEventListener('click', (e) => { e.stopPropagation(); _prod.tags.splice(parseInt(btn.dataset.idx), 1); _prodTagsRender(); });
  });
}
function _prodTagsAdd(raw) {
  const val = String(raw || '').trim();
  if (!val) return;
  if (_prod.tags.some((t) => t.toLowerCase() === val.toLowerCase())) return;
  _prod.tags.push(val);
  _prodTagsRender();
}
function _prodRemoveCat(id) {
  _prod.selectedCats = _prod.selectedCats.filter((x) => x.id !== id);
  _tagRender('prod-cat-tags', _prod.selectedCats, _prodRemoveCat);
}
function _prodRemoveBrand(id) {
  _prod.selectedBrands = _prod.selectedBrands.filter((x) => x.id !== id);
  _tagRender('prod-brand-tags', _prod.selectedBrands, _prodRemoveBrand);
}
async function _prodLoadFormOptions() {
  const [unitRes, catRes, brandRes] = await Promise.all([
    API.productUnits(''),
    API.categoryParentOpts(),
    API.productBrands('', ''),
  ]);

  if (unitRes.status === 200) {
    const list = unitRes.body?.data || [];
    $('#prod-f-unit').innerHTML = `<option value="">${t('— No unit —')}</option>` +
      list.map((u) => `<option value="${u.id}">${esc(u.name)}${u.abbreviation ? ` (${esc(u.abbreviation)})` : ''}</option>`).join('');
  }
  if (catRes.status === 200) {
    _prod.catOptions = (catRes.body?.data || []).map((c) => ({ id: c.id, name: c.name || (c.label || '').trim(), label: c.label }));
  }
  if (brandRes.status === 200) {
    _prod.brandOptions = (brandRes.body?.data || []).map((b) => ({ id: b.id, name: b.name }));
  }

  if (_prod._optionsLoaded) return;
  _prod._optionsLoaded = true;

  _tagWireInput(
    'prod-cat-input', 'prod-cat-dd',
    () => _prod.catOptions,
    () => _prod.selectedCats,
    (item) => { if (!_prod.selectedCats.find((x) => x.id === item.id)) { _prod.selectedCats.push(item); _tagRender('prod-cat-tags', _prod.selectedCats, _prodRemoveCat); } },
    (name) => {
      if (_prod.selectedCats.find((x) => x.name.toLowerCase() === name.toLowerCase())) return;
      _prod.selectedCats.push({ id: _prod._nextTempId--, name, label: name, _new: true });
      _tagRender('prod-cat-tags', _prod.selectedCats, _prodRemoveCat);
    },
  );
  _tagWireInput(
    'prod-brand-input', 'prod-brand-dd',
    () => _prod.brandOptions,
    () => _prod.selectedBrands,
    (item) => { if (!_prod.selectedBrands.find((x) => x.id === item.id)) { _prod.selectedBrands.push(item); _tagRender('prod-brand-tags', _prod.selectedBrands, _prodRemoveBrand); } },
    (name) => {
      if (_prod.selectedBrands.find((x) => x.name.toLowerCase() === name.toLowerCase())) return;
      _prod.selectedBrands.push({ id: _prod._nextTempId--, name, _new: true });
      _tagRender('prod-brand-tags', _prod.selectedBrands, _prodRemoveBrand);
    },
  );

  const tagsInput = $('#prod-tags-input');
  if (tagsInput) {
    tagsInput.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' || e.key === ',') {
        e.preventDefault();
        _prodTagsAdd(tagsInput.value);
        tagsInput.value = '';
      } else if (e.key === 'Backspace' && !tagsInput.value && _prod.tags.length) {
        _prod.tags.pop();
        _prodTagsRender();
      }
    });
    tagsInput.addEventListener('blur', () => { if (tagsInput.value.trim()) { _prodTagsAdd(tagsInput.value); tagsInput.value = ''; } });
  }
}

// ── Warranty duration chips + reset-on-uncheck for Advanced toggles ────
function _prodSyncWarrantyChips() {
  const val = ($('#prod-f-warranty-duration')?.value || '').trim().toLowerCase();
  $$('#prod-warranty-duration-row .warranty-chip').forEach((c) => c.classList.toggle('active', c.dataset.val.toLowerCase() === val));
}
$('#prod-f-warranty-duration')?.addEventListener('input', _prodSyncWarrantyChips);
$$('#prod-warranty-duration-row .warranty-chip').forEach((chip) => {
  chip.addEventListener('click', () => { $('#prod-f-warranty-duration').value = chip.dataset.val; _prodSyncWarrantyChips(); });
});
$('#prod-f-warranty')?.addEventListener('change', function () {
  if (!this.checked) { $('#prod-f-warranty-duration').value = ''; $$('#prod-warranty-duration-row .warranty-chip').forEach((c) => c.classList.remove('active')); }
});
$('#prod-f-expiry')?.addEventListener('change', function () { if (!this.checked) $('#prod-f-exp-date').value = ''; });
$('#prod-f-rental')?.addEventListener('change', function () {
  if (!this.checked) {
    $('#prod-f-rental-daily-rate').value = '';
    $('#prod-f-rental-max-days').value = '';
    $('#prod-f-rental-late-fee-multiplier').value = '';
    $('#prod-f-rental-needs-cleaning').checked = false;
  }
});
$('#prod-f-subscription')?.addEventListener('change', function () {
  if (!this.checked) { $('#prod-f-subscription-period').value = 'monthly'; $('#prod-f-subscription-free-trial').checked = false; }
});
$('#prod-f-dynamic-pricing')?.addEventListener('change', function () {
  if (!this.checked) $('#prod-f-dynamic-linked').checked = false;
  // Dynamic pricing already asks for the price — the two options are exclusive
  else $('#prod-f-changeable-price').checked = false;
});
$('#prod-f-changeable-price')?.addEventListener('change', function () {
  if (this.checked) { $('#prod-f-dynamic-pricing').checked = false; $('#prod-f-dynamic-linked').checked = false; }
});

// ── Delivery tab (dynamic partner cards from business settings) ────────
function _prodRenderDeliveryTab(deliveryEnabled, enabledKeys, selectedMethods) {
  const disabledBox = $('#prod-delivery-disabled-msg');
  const partnersBox = $('#prod-delivery-partners');
  const titleEl = $('#prod-delivery-disabled-title');
  const textEl = $('#prod-delivery-disabled-text');
  const selectedByKey = {};
  (Array.isArray(selectedMethods) ? selectedMethods : []).forEach((m) => { if (m && m.key) selectedByKey[m.key] = m; });

  if (!deliveryEnabled || !enabledKeys.length) {
    disabledBox.style.display = 'flex';
    partnersBox.style.display = 'none';
    partnersBox.innerHTML = '';
    if (!deliveryEnabled) {
      titleEl.textContent = t('Delivery methods are turned off');
      textEl.textContent = t('Enable delivery methods from the Zeebroo web dashboard to offer courier delivery for this product.');
    } else {
      titleEl.textContent = t('No delivery partners enabled');
      textEl.textContent = t('Enable at least one delivery partner from the Zeebroo web dashboard to offer courier delivery for this product.');
    }
    return;
  }

  disabledBox.style.display = 'none';
  partnersBox.style.display = 'flex';
  partnersBox.innerHTML = enabledKeys.map((key) => {
    const meta = _DELIVERY_PARTNERS_META[key] || { name: key, icon: 'fa-truck', desc: '' };
    const sel = selectedByKey[key];
    const price = sel && sel.price != null ? sel.price : '';
    return `
      <div class="prod-adv-card">
        <input type="checkbox" id="prod-delivery-chk-${key}" class="prod-adv-card-chk" data-delivery-key="${key}"${sel ? ' checked' : ''}>
        <label class="prod-adv-card-top" for="prod-delivery-chk-${key}">
          <div class="prod-adv-card-icon"><i class="fa-solid ${meta.icon}"></i></div>
          <div class="prod-adv-card-text">
            <span class="prod-adv-card-name">${esc(meta.name)}</span>
            <span class="prod-adv-card-desc">${esc(t(meta.desc))}</span>
          </div>
          <div class="prod-adv-card-sw"><div class="prod-adv-card-knob"></div></div>
        </label>
        <div class="prod-adv-card-fields">
          <div class="po-field-label" style="margin-bottom:6px"><i class="fa-solid fa-money-bill-wave" style="color:var(--accent);margin-right:4px"></i> ${t('Island Wide Delivery Price')}</div>
          <input type="number" min="0" step="0.01" id="prod-delivery-price-${key}" class="po-field-input" style="max-width:220px" placeholder="0.00" value="${price}">
        </div>
      </div>`;
  }).join('');
}

// ── Open modal (create or edit) ─────────────────────────────────────────
async function _prodOpenModal(editId) {
  _prod.editingId = editId || null;
  const isEdit = !!editId;
  document.getElementById('product-modal-title').innerHTML = `<i class="fa-solid fa-box"></i> ${t(isEdit ? 'Edit Product' : 'Add Product')}`;

  // Reset fields
  ['prod-f-name', 'prod-f-sku', 'prod-f-model-no', 'prod-f-size', 'prod-f-mfg-date', 'prod-f-cost-price', 'prod-f-price', 'prod-f-wholesale-price', 'prod-f-stock', 'prod-f-description']
    .forEach((id) => { $(`#${id}`).value = ''; });
  _prod.tags = [];
  _prodTagsRender();
  $('#prod-tags-input').value = '';
  $('#prod-f-active').checked = true;
  $('#prod-f-unit').value = '';
  $('#prod-f-bundle').checked = false;
  $('#prod-bundle-section').style.display = 'none';
  $('#prod-f-warranty').checked = false;
  $('#prod-f-warranty-duration').value = '';
  $$('#prod-warranty-duration-row .warranty-chip').forEach((c) => c.classList.remove('active'));
  $('#prod-f-expiry').checked = false;
  $('#prod-f-track-serial').checked = false;
  $('#prod-f-exp-date').value = '';
  $('#prod-f-loyalty').checked = false;
  $('#prod-f-customer-required').checked = false;
  $('#prod-f-rental').checked = false;
  $('#prod-f-rental-daily-rate').value = '';
  $('#prod-f-rental-max-days').value = '';
  $('#prod-f-rental-late-fee-multiplier').value = '';
  $('#prod-f-rental-needs-cleaning').checked = false;
  $('#prod-f-subscription').checked = false;
  $('#prod-f-subscription-period').value = 'monthly';
  $('#prod-f-subscription-free-trial').checked = false;
  $('#prod-f-dynamic-pricing').checked = false;
  $('#prod-f-dynamic-linked').checked = false;
  $('#prod-f-changeable-price').checked = false;
  $('#prod-f-item-tax').checked = false;
  $('#prod-f-item-discount').checked = false;

  _prod.imageFileId = null;
  _prodSetImage(null, null);

  _prod.bundleItems = [];
  _prodBundleRender();

  _prod.batches = [];
  _prod.batchPricing = false;
  const batchPricingChk = $('#prod-batch-pricing-chk');
  if (batchPricingChk) batchPricingChk.checked = false;

  _prod._nextTempId = -1;
  _prod.selectedCats = [];
  _prod.selectedBrands = [];
  _tagRender('prod-cat-tags', [], _prodRemoveCat);
  _tagRender('prod-brand-tags', [], _prodRemoveBrand);
  $('#prod-cat-input').value = '';
  $('#prod-brand-input').value = '';

  document.getElementById('product-error').classList.remove('show');
  switchProductTab('basic');
  openModal('product-modal');
  $('#prod-f-name').focus();

  await _prodLoadFormOptions();

  // Business delivery settings (global enable + enabled partner keys)
  let deliveryEnabled = false;
  let deliveryEnabledKeys = [];
  let editData = null;
  try {
    const sRes = await API.settingsGet();
    if (sRes.status === 200) {
      const s = sRes.body?.data ?? {};
      deliveryEnabled = !!s.delivery_enabled;
      deliveryEnabledKeys = Array.isArray(s.delivery_methods) ? s.delivery_methods : [];
    }
  } catch (_) { /* leave delivery tab in the disabled state */ }

  if (isEdit) {
    const res = await API.product(editId);
    if (res.status !== 200) {
      showToast(t(res.body?.message || 'Could not load product.'), 'error');
      closeModal('product-modal');
      return;
    }
    editData = res.body.data;
  }

  _prodRenderDeliveryTab(deliveryEnabled, deliveryEnabledKeys, isEdit && editData ? editData.delivery_methods : []);

  if (isEdit && editData) {
    const p = editData;
    $('#prod-f-name').value = p.name || '';
    $('#prod-f-sku').value = p.sku || '';
    $('#prod-f-cost-price').value = p.cost_price != null ? p.cost_price : '';
    $('#prod-f-price').value = p.unit_price ?? p.price ?? '';
    $('#prod-f-wholesale-price').value = p.wholesale_price != null ? p.wholesale_price : '';
    $('#prod-f-stock').value = p.stock_quantity ?? p.total_stock ?? '';
    $('#prod-f-description').value = p.description || '';
    _prod.tags = Array.isArray(p.tags) ? p.tags.slice() : [];
    _prodTagsRender();
    $('#prod-f-active').checked = p.is_active !== false;
    if (p.product_unit_id) $('#prod-f-unit').value = p.product_unit_id;
    $('#prod-f-warranty').checked = !!p.has_warranty;
    $('#prod-f-warranty-duration').value = p.warranty_duration || '';
    _prodSyncWarrantyChips();
    $('#prod-f-expiry').checked = !!p.track_expiry;
    $('#prod-f-track-serial').checked = !!p.track_serial;
    $('#prod-f-exp-date').value = p.exp_date || '';
    $('#prod-f-loyalty').checked = !!p.loyalty_redeemable;
    $('#prod-f-model-no').value = p.model_no || '';
    $('#prod-f-size').value = p.size || '';
    $('#prod-f-mfg-date').value = p.mfg_date || '';
    $('#prod-f-customer-required').checked = !!p.is_customer_required;
    $('#prod-f-rental').checked = !!p.is_rental;
    $('#prod-f-rental-daily-rate').value = p.rental_daily_rate != null ? p.rental_daily_rate : '';
    $('#prod-f-rental-max-days').value = p.rental_max_days != null ? p.rental_max_days : '';
    $('#prod-f-rental-late-fee-multiplier').value = p.rental_late_fee_multiplier != null ? p.rental_late_fee_multiplier : '';
    $('#prod-f-rental-needs-cleaning').checked = !!p.rental_needs_cleaning;
    $('#prod-f-subscription').checked = !!p.is_subscription;
    $('#prod-f-subscription-period').value = p.subscription_recurring_period || 'monthly';
    $('#prod-f-subscription-free-trial').checked = !!p.subscription_free_trial;
    $('#prod-f-dynamic-pricing').checked = !!p.is_dynamic_pricing;
    $('#prod-f-dynamic-linked').checked = !!p.dynamic_price_qty_linked;
    $('#prod-f-changeable-price').checked = !!p.is_changeable_price;
    $('#prod-f-item-tax').checked = !!p.item_wise_tax;
    $('#prod-f-item-discount').checked = !!p.item_wise_discount;

    if (p.file_manager_file_id) {
      const imgUrl = p.image_url || p.images?.[0]?.url || null;
      _prodSetImage(p.file_manager_file_id, imgUrl);
    }

    if (p.is_bundle && p.bundle_items?.length) {
      $('#prod-f-bundle').checked = true;
      $('#prod-bundle-section').style.display = 'flex';
      _prod.bundleItems = p.bundle_items.map((bi) => ({ product_id: bi.product_id, name: bi.name, quantity: bi.quantity }));
      _prodBundleRender();
      if (!_prod._bundleSearchWired) { _prodBundleWireSearch(); _prod._bundleSearchWired = true; }
    }

    const catIds = p.category_ids || [];
    const brandIds = p.brand_ids || [];
    _prod.selectedCats = _prod.catOptions.filter((o) => catIds.includes(o.id));
    _prod.selectedBrands = _prod.brandOptions.filter((o) => brandIds.includes(o.id));
    _tagRender('prod-cat-tags', _prod.selectedCats, _prodRemoveCat);
    _tagRender('prod-brand-tags', _prod.selectedBrands, _prodRemoveBrand);
  }

  const saveNewBtn = $('#prod-modal-save-new');
  if (isEdit) {
    $('#prod-stock-field').style.display = '';
    $('#prod-batch-section').style.display = 'none';
    if (saveNewBtn) saveNewBtn.style.display = 'none';
  } else {
    $('#prod-stock-field').style.display = 'none';
    $('#prod-batch-section').style.display = '';
    if (saveNewBtn) saveNewBtn.style.display = '';
    _prod.batches.push({ qty: '', cost: '', selling: '', wholesale: '' });
    _prodBatchRender();
  }

  // Variants section on the Pricing & Stock tab (hides the single price / stock
  // fields while the product has variants)
  if (window.Variants) await Variants.onProductModalOpen(isEdit ? editData : null);
  // Advanced "Pay as Installment" switch + its Installment tab (js/installments.js)
  if (window.Installments) await Installments.onProductModalOpen(isEdit ? editData : null);
}

document.getElementById('add-product-btn').addEventListener('click', () => _prodOpenModal(null));
document.getElementById('inv-variants-btn')?.addEventListener('click', () => { if (window.Variants) Variants.onManageClick(); });
document.getElementById('inv-serial-lookup-btn')?.addEventListener('click', () => { if (window.Serials) Serials.lookup(); });

// Serial Number Tracking card: the product's serials (js/serials.js). A new
// product is saved first, so its serials have something to belong to.
$('#prod-serial-manage')?.addEventListener('click', () => {
  if (!window.Serials) return;
  if (!_prod.editingId) { showToast(t('Save the product first, then add its serial numbers.'), 'error'); return; }
  Serials.manage({ id: _prod.editingId, name: $('#prod-f-name').value.trim() || t('Product') });
});
async function openEditProduct(id) { await _prodOpenModal(id); }

// ── Save ──────────────────────────────────────────────────────────────
async function _prodSave(andNew) {
  const name = $('#prod-f-name').value.trim();
  const withVariants = !!(window.Variants && Variants.formActive());
  // With variants the main product's price follows its lowest variant price
  const price = withVariants ? Variants.formMinPrice() : parseFloat($('#prod-f-price').value);
  const errEl = document.getElementById('product-error');
  errEl.classList.remove('show');
  if (!name) { errEl.textContent = t('Product name is required.'); errEl.classList.add('show'); return; }
  if (withVariants) {
    const problem = Variants.formProblem();
    if (problem) { errEl.textContent = problem; errEl.classList.add('show'); switchProductTab('pricing'); return; }
  } else if (isNaN(price) || price < 0) { errEl.textContent = t('Selling price must be 0 or more.'); errEl.classList.add('show'); return; }
  const installmentProblem = window.Installments ? Installments.formProblem() : '';
  if (installmentProblem) { errEl.textContent = installmentProblem; errEl.classList.add('show'); switchProductTab('installment'); return; }

  const btn = $('#prod-modal-save') || document.getElementById('product-save-btn');
  const btnNew = $('#prod-modal-save-new');
  btn.disabled = true;
  if (btnNew) btnNew.disabled = true;

  // Create any pending new categories/brands first (typed "create new" entries)
  const catIds = [];
  for (const cat of _prod.selectedCats) {
    if (cat._new) {
      const res = await API.createProductCategory({ name: cat.name, is_active: true });
      if (res.status !== 201) {
        errEl.textContent = firstErrorMessage(res, t('Failed to create category "{name}".', { name: cat.name }));
        errEl.classList.add('show');
        btn.disabled = false; if (btnNew) btnNew.disabled = false;
        return;
      }
      catIds.push(res.body.data.id);
    } else catIds.push(cat.id);
  }
  const brandIds = [];
  for (const brand of _prod.selectedBrands) {
    if (brand._new) {
      const res = await API.createProductBrand({ name: brand.name, is_active: true });
      if (res.status !== 201) {
        errEl.textContent = firstErrorMessage(res, t('Failed to create brand "{name}".', { name: brand.name }));
        errEl.classList.add('show');
        btn.disabled = false; if (btnNew) btnNew.disabled = false;
        return;
      }
      brandIds.push(res.body.data.id);
    } else brandIds.push(brand.id);
  }

  const isBundle = $('#prod-f-bundle').checked;
  const bundleItems = _prod.bundleItems.map((b) => ({ product_id: b.product_id, quantity: b.quantity }));
  if (isBundle && !bundleItems.length) {
    errEl.textContent = t('Add at least one product to the bundle.');
    errEl.classList.add('show');
    btn.disabled = false; if (btnNew) btnNew.disabled = false;
    return;
  }

  const payload = {
    name,
    sku: $('#prod-f-sku').value.trim() || null,
    unit_price: price,
    cost_price: parseFloat($('#prod-f-cost-price').value) || null,
    wholesale_price: parseFloat($('#prod-f-wholesale-price').value) || null,
    stock_quantity: _prod.editingId ? (parseFloat($('#prod-f-stock').value) || 0) : 0,
    description: $('#prod-f-description').value.trim() || null,
    tags: _prod.tags.slice(),
    product_unit_id: parseInt($('#prod-f-unit').value) || null,
    product_category_ids: catIds,
    product_brand_ids: brandIds,
    is_active: $('#prod-f-active').checked,
    is_bundle: isBundle,
    bundle_items: bundleItems,
    has_warranty: $('#prod-f-warranty').checked,
    warranty_duration: $('#prod-f-warranty').checked ? ($('#prod-f-warranty-duration').value.trim() || null) : null,
    track_expiry: $('#prod-f-expiry').checked,
    track_serial: $('#prod-f-track-serial').checked,
    delivery_methods: $$('#prod-delivery-partners [data-delivery-key]')
      .filter((chk) => chk.checked)
      .map((chk) => ({ key: chk.dataset.deliveryKey, price: parseFloat($(`#prod-delivery-price-${chk.dataset.deliveryKey}`).value) || 0 })),
    loyalty_redeemable: $('#prod-f-loyalty').checked,
    model_no: $('#prod-f-model-no').value.trim() || null,
    size: $('#prod-f-size').value.trim() || null,
    mfg_date: $('#prod-f-mfg-date').value || null,
    exp_date: $('#prod-f-exp-date').value || null,
    is_customer_required: $('#prod-f-customer-required').checked,
    is_rental: $('#prod-f-rental').checked,
    rental_daily_rate: $('#prod-f-rental').checked ? (parseFloat($('#prod-f-rental-daily-rate').value) || null) : null,
    rental_max_days: $('#prod-f-rental').checked ? (parseInt($('#prod-f-rental-max-days').value, 10) || null) : null,
    rental_late_fee_multiplier: $('#prod-f-rental').checked ? (parseFloat($('#prod-f-rental-late-fee-multiplier').value) || null) : null,
    rental_needs_cleaning: $('#prod-f-rental').checked ? $('#prod-f-rental-needs-cleaning').checked : false,
    is_subscription: $('#prod-f-subscription').checked,
    subscription_recurring_period: $('#prod-f-subscription').checked ? $('#prod-f-subscription-period').value : null,
    subscription_free_trial: $('#prod-f-subscription').checked ? $('#prod-f-subscription-free-trial').checked : false,
    is_dynamic_pricing: $('#prod-f-dynamic-pricing').checked,
    dynamic_price_qty_linked: $('#prod-f-dynamic-pricing').checked ? $('#prod-f-dynamic-linked').checked : false,
    is_changeable_price: !$('#prod-f-dynamic-pricing').checked && $('#prod-f-changeable-price').checked,
    item_wise_tax: $('#prod-f-item-tax').checked,
    item_wise_discount: $('#prod-f-item-discount').checked,
  };
  if (_prod.imageFileId) payload.file_manager_file_ids = [_prod.imageFileId];
  if (window.Installments) Object.assign(payload, Installments.payload());
  if (!_prod.editingId) {
    payload.opening_batches = _prod.batches
      .filter((b) => parseFloat(b.qty) > 0)
      .map((b) => ({
        quantity: parseFloat(b.qty),
        cost_price: _prod.batchPricing ? (parseFloat(b.cost) || null) : null,
        selling_price: _prod.batchPricing ? (parseFloat(b.selling) || null) : null,
        wholesale_price: _prod.batchPricing ? (parseFloat(b.wholesale) || null) : null,
      }));
  }
  if (withVariants) {
    // Stock lives on the variants: the main product keeps none
    delete payload.stock_quantity;
    payload.opening_batches = [];
    payload.cost_price = null;
    payload.wholesale_price = null;
  }

  try {
    const res = _prod.editingId
      ? await API.updateProduct(_prod.editingId, payload)
      : await API.createProduct(payload);

    if (res.status !== 200 && res.status !== 201) {
      errEl.textContent = firstErrorMessage(res, 'Could not save product.');
      errEl.classList.add('show');
      return;
    }
    if (withVariants) {
      const productId = _prod.editingId || res.body?.data?.id;
      if (!(await Variants.saveForm(productId))) {
        // The product is saved; keep the form open as an edit so the variants can be fixed and saved again
        if (!_prod.editingId && productId) {
          _prod.editingId = productId;
          document.getElementById('product-modal-title').innerHTML = `<i class="fa-solid fa-box"></i> ${t('Edit Product')}`;
          const saveNewBtn = $('#prod-modal-save-new');
          if (saveNewBtn) saveNewBtn.style.display = 'none';
        }
        loadProducts();
        return;
      }
    }
    showToast(t(_prod.editingId ? '{name} updated.' : '{name} added.', { name: res.body.data?.name || name }), 'success');
    // New serial-tracked product with opening stock: record the units' serials now
    const saved = res.body?.data;
    const openingQty = (payload.opening_batches || []).reduce((s, b) => s + (Number(b.quantity) || 0), 0);
    if (!_prod.editingId && payload.track_serial && !withVariants && saved?.id && openingQty > 0 && window.Serials) {
      Serials.manage({ id: saved.id, name: saved.name || name }, { expected: openingQty });
    }
    if (andNew && !_prod.editingId) {
      loadProducts();
      _prodOpenModal(null);
    } else if (_prod.editingId && _prodActiveId === _prod.editingId) {
      closeModal('product-modal');
      loadProducts();
      openProductDetail(_prod.editingId, res.body.data?.name || name);
    } else {
      closeModal('product-modal');
      loadProducts();
    }
  } finally {
    btn.disabled = false;
    if (btnNew) btnNew.disabled = false;
  }
}
document.getElementById('product-save-btn').addEventListener('click', () => _prodSave(false));
$('#prod-modal-save-new')?.addEventListener('click', () => _prodSave(true));

// ── Product Form Settings (gear icon: Tab/Single view + per-field show/hide) ──
const _PROD_VIEW_KEY = 'prod_modal_view';
const _PROD_FIELDS_KEY = 'prod_modal_fields';
let _prodViewMode = 'tab'; // 'tab' | 'single'
let _prodFieldHide = {};   // { 'field-id': true } → hidden

const _PROD_PANE_META = {
  basic: { label: 'Basic', icon: 'fa-circle-info' },
  pricing: { label: 'Pricing & Stock', icon: 'fa-tag' },
  media: { label: 'Media', icon: 'fa-image' },
  advanced: { label: 'Advanced', icon: 'fa-sliders' },
  delivery: { label: 'Delivery', icon: 'fa-truck' },
  installment: { label: 'Installment', icon: 'fa-calendar-days' },
};

const _PROD_FIELD_MAP = [
  { id: 'sku', label: 'SKU / Barcode', icon: 'fa-barcode', section: 'Basic', getEl() { return document.getElementById('prod-f-sku')?.closest('.po-field'); } },
  { id: 'model-no', label: 'Model No', icon: 'fa-hashtag', section: 'Basic', getEl() { return document.getElementById('prod-f-model-no')?.closest('.po-field'); } },
  { id: 'size', label: 'Size', icon: 'fa-ruler', section: 'Basic', getEl() { return document.getElementById('prod-f-size')?.closest('.po-field'); } },
  { id: 'mfg-date', label: 'Mfg Date', icon: 'fa-calendar', section: 'Basic', getEl() { return document.getElementById('prod-f-mfg-date')?.closest('.po-field'); } },
  { id: 'description', label: 'Description', icon: 'fa-align-left', section: 'Basic', getEl() { return document.getElementById('prod-f-description')?.closest('.po-field'); } },
  { id: 'tags', label: 'Tags', icon: 'fa-tags', section: 'Basic', getEl() { return document.getElementById('prod-tags-wrap')?.closest('.po-field'); } },
  { id: 'active', label: 'Active flag', icon: 'fa-toggle-on', section: 'Basic', getEl() { return document.getElementById('prod-f-active')?.closest('.po-field'); } },
  { id: 'cost-price', label: 'Cost Price', icon: 'fa-coins', section: 'Pricing & Stock', getEl() { return document.getElementById('prod-f-cost-price')?.closest('.po-field'); } },
  { id: 'wholesale-price', label: 'Wholesale Price', icon: 'fa-tags', section: 'Pricing & Stock', getEl() { return document.getElementById('prod-f-wholesale-price')?.closest('.po-field'); } },
  { id: 'unit', label: 'Unit', icon: 'fa-weight-scale', section: 'Pricing & Stock', getEl() { return document.getElementById('prod-f-unit')?.closest('.po-field'); } },
  { id: 'opening-stock', label: 'Opening Stock', icon: 'fa-layer-group', section: 'Pricing & Stock', getEl() { return document.getElementById('prod-batch-section'); } },
  { id: 'image', label: 'Image', icon: 'fa-image', section: 'Media', getEl() { return document.getElementById('prod-img-thumb')?.closest('.po-field'); } },
  { id: 'categories', label: 'Categories', icon: 'fa-folder', section: 'Media', getEl() { return document.getElementById('prod-cat-wrap')?.closest('.po-field'); } },
  { id: 'brands', label: 'Brands', icon: 'fa-trademark', section: 'Media', getEl() { return document.getElementById('prod-brand-wrap')?.closest('.po-field'); } },
  { id: 'bundle', label: 'Bundle Product', icon: 'fa-cubes', section: 'Advanced', getEl() { return document.querySelector('#product-modal .prod-bundle-toggle-row'); } },
  { id: 'warranty', label: 'Warranty', icon: 'fa-shield-halved', section: 'Advanced', getEl() { return document.getElementById('prod-f-warranty')?.closest('.prod-adv-card'); } },
  { id: 'track-serial', label: 'Serial Number Tracking', icon: 'fa-barcode', section: 'Advanced', getEl() { return document.getElementById('prod-f-track-serial')?.closest('.prod-adv-card'); } },
  { id: 'installment', label: 'Pay as Installment', icon: 'fa-calendar-days', section: 'Advanced', getEl() { return document.getElementById('prod-f-installment')?.closest('.prod-adv-card'); } },
  { id: 'expiry', label: 'Expiration', icon: 'fa-calendar-xmark', section: 'Advanced', getEl() { return document.getElementById('prod-f-expiry')?.closest('.prod-adv-card'); } },
  { id: 'loyalty', label: 'Loyalty Redeemable', icon: 'fa-star', section: 'Advanced', getEl() { return document.getElementById('prod-f-loyalty')?.closest('.prod-adv-card'); } },
  { id: 'customer-required', label: 'Customer Required', icon: 'fa-user-check', section: 'Advanced', getEl() { return document.getElementById('prod-f-customer-required')?.closest('.prod-adv-card'); } },
  { id: 'rental', label: 'Rental', icon: 'fa-key', section: 'Advanced', getEl() { return document.getElementById('prod-f-rental')?.closest('.prod-adv-card'); } },
  { id: 'subscription', label: 'Subscription', icon: 'fa-repeat', section: 'Advanced', getEl() { return document.getElementById('prod-f-subscription')?.closest('.prod-adv-card'); } },
  { id: 'dynamic-pricing', label: 'Dynamic Pricing', icon: 'fa-wand-magic-sparkles', section: 'Advanced', getEl() { return document.getElementById('prod-f-dynamic-pricing')?.closest('.prod-adv-card'); } },
  { id: 'changeable-price', label: 'Changeable Selling Price', icon: 'fa-pen-to-square', section: 'Advanced', getEl() { return document.getElementById('prod-f-changeable-price')?.closest('.prod-adv-card'); } },
  { id: 'item-tax', label: 'Item Wise Tax', icon: 'fa-percent', section: 'Advanced', getEl() { return document.getElementById('prod-f-item-tax')?.closest('.prod-adv-card'); } },
  { id: 'item-discount', label: 'Item Wise Discount', icon: 'fa-tag', section: 'Advanced', getEl() { return document.getElementById('prod-f-item-discount')?.closest('.prod-adv-card'); } },
];

function _applyProdTabPrefs() {
  const modal = $('#product-modal');
  if (!modal) return;
  const isSingle = _prodViewMode === 'single';
  modal.classList.toggle('prod-view-single', isSingle);
  $$('#product-modal .tab-pane[data-pane]').forEach((pane) => {
    const existing = pane.querySelector('.prod-pane-section-hd');
    if (isSingle) {
      if (!existing) {
        const meta = _PROD_PANE_META[pane.dataset.pane] || {};
        const hd = document.createElement('div');
        hd.className = 'prod-pane-section-hd';
        hd.innerHTML = `<i class="fa-solid ${meta.icon || 'fa-layer-group'}"></i>&ensp;${esc(t(meta.label || pane.dataset.pane))}`;
        pane.insertBefore(hd, pane.firstChild);
      }
    } else {
      existing?.remove();
    }
  });
  _PROD_FIELD_MAP.forEach((f) => {
    const el = f.getEl();
    if (!el) return;
    el.style.display = _prodFieldHide[f.id] ? 'none' : '';
  });
}

let _pfsActiveOuter = 'general';
let _pfsPickedView = 'tab';
let _pfsPickedHide = {};

function _openProdViewSettings() {
  let ov = document.getElementById('prod-settings-overlay');

  if (!ov) {
    ov = document.createElement('div');
    ov.id = 'prod-settings-overlay';
    ov.className = 'modal-backdrop';
    ov.style.zIndex = '60';

    const genPanel = document.createElement('div');
    genPanel.className = 'pfs-panel pfs-gen-body';
    genPanel.id = 'pfs-panel-general';
    genPanel.innerHTML = `
      <div class="pfs-section-label">${t('Display Mode')}</div>
      <div class="pfs-view-rows">
        <div class="pfs-view-row" data-view="tab">
          <div class="pfs-view-row-icon"><i class="fa-solid fa-table-columns"></i></div>
          <div class="pfs-view-row-body">
            <div class="pfs-view-row-title">${t('Tab View')}</div>
            <div class="pfs-view-row-desc">${esc(t('Fields organized into sections — Basic, Pricing & Stock, Media, and Advanced. Click the tabs to navigate.'))}</div>
          </div>
          <i class="fa-solid fa-circle-check pfs-view-row-chk"></i>
        </div>
        <div class="pfs-view-row" data-view="single">
          <div class="pfs-view-row-icon"><i class="fa-solid fa-bars"></i></div>
          <div class="pfs-view-row-body">
            <div class="pfs-view-row-title">${t('Single View')}</div>
            <div class="pfs-view-row-desc">${t('All fields in one continuous scrollable form with section headings.')}</div>
          </div>
          <i class="fa-solid fa-circle-check pfs-view-row-chk"></i>
        </div>
      </div>`;

    const fieldsPanel = document.createElement('div');
    fieldsPanel.className = 'pfs-panel pfs-fields-body';
    fieldsPanel.id = 'pfs-panel-fields';
    fieldsPanel.style.display = 'none';

    const sectionOrder = [];
    const sectionMap = {};
    _PROD_FIELD_MAP.forEach((f) => {
      if (!sectionMap[f.section]) { sectionMap[f.section] = []; sectionOrder.push(f.section); }
      sectionMap[f.section].push(f);
    });
    sectionOrder.forEach((sec) => {
      const hd = document.createElement('div');
      hd.className = 'pfs-fields-sec-hd';
      hd.textContent = t(sec);
      fieldsPanel.appendChild(hd);
      sectionMap[sec].forEach((f) => {
        const row = document.createElement('div');
        row.className = 'pfs-field-row';
        row.dataset.fieldId = f.id;
        row.innerHTML = `
          <div class="pfs-field-icon"><i class="fa-solid ${f.icon}"></i></div>
          <span class="pfs-field-label">${esc(t(f.label))}</span>
          <label class="pfs-sw" title="${t('Show / hide field')}">
            <input type="checkbox" class="pfs-sw-input" data-field="${f.id}" checked>
            <span class="pfs-sw-track"><span class="pfs-sw-knob"></span></span>
          </label>`;
        fieldsPanel.appendChild(row);
        row.querySelector('.pfs-sw-input').addEventListener('change', function () {
          if (this.checked) delete _pfsPickedHide[this.dataset.field];
          else _pfsPickedHide[this.dataset.field] = true;
          row.classList.toggle('pfs-field-hidden', !this.checked);
        });
      });
    });

    ov.innerHTML = `
      <div class="modal">
        <div class="modal-head">
          <h2><i class="fa-solid fa-gear"></i> ${t('Product Form Settings')}</h2>
          <button class="modal-close" id="prod-settings-close"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div class="modal-tabs" id="pfs-outer-nav">
          <button type="button" class="modal-tab active" data-outer="general"><i class="fa-solid fa-sliders"></i> ${t('General')}</button>
          <button type="button" class="modal-tab" data-outer="fields"><i class="fa-solid fa-list-check"></i> ${t('Fields')}</button>
        </div>
        <div class="modal-body" id="pfs-panels" style="padding:0"></div>
        <div class="modal-foot">
          <button class="ghost-btn" id="prod-settings-cancel">${t('Cancel')}</button>
          <button class="primary-btn" id="prod-settings-apply"><i class="fa-solid fa-check"></i> ${t('Apply')}</button>
        </div>
      </div>`;

    const panelsHost = ov.querySelector('#pfs-panels');
    panelsHost.appendChild(genPanel);
    panelsHost.appendChild(fieldsPanel);
    document.body.appendChild(ov);

    ov.addEventListener('mousedown', (e) => { if (e.target === ov) ov.classList.remove('show'); });
    ov.querySelector('#prod-settings-close').addEventListener('click', () => ov.classList.remove('show'));
    ov.querySelector('#prod-settings-cancel').addEventListener('click', () => ov.classList.remove('show'));

    ov.querySelector('#pfs-outer-nav').addEventListener('click', (e) => {
      const btn = e.target.closest('.modal-tab[data-outer]');
      if (!btn) return;
      _pfsActiveOuter = btn.dataset.outer;
      _syncPfsOuter(ov);
    });

    genPanel.addEventListener('click', (e) => {
      const row = e.target.closest('.pfs-view-row[data-view]');
      if (!row) return;
      _pfsPickedView = row.dataset.view;
      _syncPfsGeneral(genPanel);
    });

    ov.querySelector('#prod-settings-apply').addEventListener('click', async () => {
      _prodViewMode = _pfsPickedView;
      _prodFieldHide = Object.assign({}, _pfsPickedHide);
      ov.classList.remove('show');
      _applyProdTabPrefs();
      try {
        await window.electronAPI?.setConfig?.({ [_PROD_VIEW_KEY]: _prodViewMode, [_PROD_FIELDS_KEY]: _prodFieldHide });
      } catch (_) { /* ignore */ }
    });
  }

  _pfsActiveOuter = 'general';
  _pfsPickedView = _prodViewMode;
  _pfsPickedHide = Object.assign({}, _prodFieldHide);
  _syncPfsOuter(ov);
  _syncPfsGeneral(ov.querySelector('#pfs-panel-general'));
  _syncPfsFields(ov.querySelector('#pfs-panel-fields'));
  ov.classList.add('show');
}

function _syncPfsOuter(ov) {
  ov.querySelectorAll('#pfs-outer-nav .modal-tab').forEach((btn) => btn.classList.toggle('active', btn.dataset.outer === _pfsActiveOuter));
  const gp = ov.querySelector('#pfs-panel-general');
  const fp = ov.querySelector('#pfs-panel-fields');
  if (gp) gp.style.display = _pfsActiveOuter === 'general' ? '' : 'none';
  if (fp) fp.style.display = _pfsActiveOuter === 'fields' ? '' : 'none';
}
function _syncPfsGeneral(panel) {
  if (!panel) return;
  panel.querySelectorAll('.pfs-view-row[data-view]').forEach((row) => row.classList.toggle('selected', row.dataset.view === _pfsPickedView));
}
function _syncPfsFields(panel) {
  if (!panel) return;
  panel.querySelectorAll('.pfs-sw-input[data-field]').forEach((inp) => {
    const hidden = !!_pfsPickedHide[inp.dataset.field];
    inp.checked = !hidden;
    inp.closest('.pfs-field-row')?.classList.toggle('pfs-field-hidden', hidden);
  });
}

document.getElementById('prod-modal-settings-btn')?.addEventListener('click', (e) => { e.stopPropagation(); _openProdViewSettings(); });

// Load saved form-settings prefs on startup
(async () => {
  try {
    const cfg = await window.electronAPI.getConfig();
    const sv = cfg?.[_PROD_VIEW_KEY];
    if (sv === 'tab' || sv === 'single') _prodViewMode = sv;
    const sf = cfg?.[_PROD_FIELDS_KEY];
    if (sf && typeof sf === 'object') _prodFieldHide = sf;
  } catch (_) { /* ignore */ }
  _applyProdTabPrefs();
})();

// ── Product Detail view ─────────────────────────────────────────────────
let _prodActiveId = null;
let _prodActiveData = null;

async function openProductDetail(productId, productName) {
  _prodActiveId = productId;
  _prodActiveData = null;
  $('#product-list-view').style.display = 'none';
  $('#product-detail-view').style.display = 'block';
  $('#inv-detail-breadcrumb').textContent = productName || t('Product Detail');

  $$('#inv-tabs .inv-tab').forEach((t) => t.classList.remove('active'));
  $('#inv-tabs .inv-tab[data-tab="overview"]').classList.add('active');
  $$('.inv-tab-pane').forEach((p) => p.classList.remove('active'));
  $('#inv-pane-overview').classList.add('active');

  $('#inv-hero-name').textContent = productName || '…';
  $('#inv-hero-meta').innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i>';
  $('#inv-hero-badges').innerHTML = '';
  $('#inv-hero-img').innerHTML = '<div class="inv-thumb-ph inv-thumb-lg"><i class="fa-solid fa-box"></i></div>';
  $('#inv-tab-delivery').style.display = 'none';
  $('#inv-tab-rental').style.display = 'none';
  $('#inv-tab-serials').style.display = 'none';
  ['overview', 'pricing', 'stock', 'images', 'variants', 'serials', 'delivery', 'rental'].forEach((t) => {
    $(`#inv-pane-${t}`).innerHTML = `<div class="inv-pane-loading"><i class="fa-solid fa-spinner fa-spin"></i> ${window.t('Loading…')}</div>`;
  });

  const [res, histRes] = await Promise.all([
    API.product(productId),
    API.productStockHistory(productId),
  ]);
  const p = res.body?.data || res.body || null;
  if (!p || res.status !== 200) {
    $('#inv-hero-meta').innerHTML = `<span style="color:var(--danger)">${t('Failed to load product')}</span>`;
    return;
  }
  const stockHistory = histRes.status === 200 ? (histRes.body?.data || []) : [];
  renderProductDetail(p, stockHistory);
}

// ── Stock receive history (per-batch editable barcode / cost / selling / wholesale) ──
// Each field maps to a PATCH /online/products/{id}/stock-layers/{layerId}/... endpoint.
const STOCK_LAYER_FIELDS = {
  barcode: { save: (pid, lid, v) => API.updateLayerBarcode(pid, lid, v), parse: (v) => String(v ?? '').trim() || null, errKey: 'batch_sku' },
  cost: { save: (pid, lid, v) => API.updateLayerCostPrice(pid, lid, v), parse: (v) => (v === '' ? 0 : parseFloat(v)), errKey: 'unit_cost' },
  sell: { save: (pid, lid, v) => API.updateLayerSellingPrice(pid, lid, v), parse: (v) => (v === '' ? null : parseFloat(v)), errKey: 'selling_unit_price' },
  ws: { save: (pid, lid, v) => API.updateLayerWholesalePrice(pid, lid, v), parse: (v) => (v === '' ? null : parseFloat(v)), errKey: 'wholesale_unit_price' },
};

function renderStockReceiveHistory(stockHistory) {
  if (!stockHistory.length) {
    return `<div class="inv-section srh-section"><div class="inv-section-title"><i class="fa-solid fa-truck-ramp-box"></i> ${t('Stock Receive History')}</div>
      <div class="inv-pane-empty" style="padding:20px 0"><i class="fa-solid fa-inbox"></i><p>${t('No stock receive records yet')}</p></div></div>`;
  }
  const fmtQty = (n) => (n % 1 === 0 ? n : n.toFixed(2));
  const chip = (cls, icon, text) => (text ? `<span class="srh-ref-chip ${cls}"><i class="fa-solid ${icon}"></i> ${esc(text)}</span>` : '');
  const field = (kind, h, { label, value, type = 'number', extraCls = '', title }) => `
    <div class="srh-inline-field srh-inline-field--${kind}">
      <span class="srh-inline-label">${label}</span>
      <div class="srh-price-input-wrap">
        <input type="${type}" class="srh-price-input ${extraCls}" data-field="${kind}" data-layer-id="${h.id}" value="${esc(value)}"
          ${type === 'number' ? 'min="0" step="0.01" placeholder="0.00"' : `maxlength="150" placeholder="${esc(t('Barcode'))}"`}>
        <button type="button" class="srh-price-btn srh-price-btn--${kind}" data-field="${kind}" data-layer-id="${h.id}" title="${esc(title)}"><i class="fa-solid fa-check"></i></button>
      </div>
      <span class="srh-price-status" data-field="${kind}" data-layer-id="${h.id}"></span>
    </div>`;
  const price = (v) => (v != null ? parseFloat(v).toFixed(2) : '');

  const rows = stockHistory.map((h) => {
    const src = h.source_type || (h.grn_number ? 'grn' : 'opening');
    const date = h.received_at ? i18n.formatShortDate(new Date(h.received_at)) : '—';
    const qtyIn = parseFloat(h.quantity_received || 0);
    const qtyLeft = parseFloat(h.quantity_remaining || 0);
    const pct = qtyIn > 0 ? Math.max(0, Math.min(100, (qtyLeft / qtyIn) * 100)) : 0;
    const state = qtyLeft <= 0 ? 'depleted' : qtyLeft < qtyIn ? 'partial' : 'full';

    let badge, refs;
    if (src === 'opening') {
      badge = `<span class="inv-src-badge inv-src-opening"><i class="fa-solid fa-box-open"></i> ${t('Opening Stock')}</span>`;
      refs = '';
    } else if (src === 'po') {
      badge = `<span class="inv-src-badge inv-src-po"><i class="fa-solid fa-file-invoice"></i> ${t('Purchase Order')}</span>`;
      refs = chip('srh-ref-po', 'fa-file-invoice', h.po_number) + chip('srh-ref-grn', 'fa-truck-ramp-box', h.grn_number) + chip('srh-ref-sup', 'fa-building-user', h.supplier_name);
    } else if (src === 'transfer') {
      badge = `<span class="inv-src-badge inv-src-transfer"><i class="fa-solid fa-right-left"></i> ${t('Stock Transfer')}</span>`;
      refs = chip('srh-ref-grn', 'fa-hashtag', h.transfer_number) + chip('srh-ref-ref', 'fa-right-from-bracket', h.from_branch_name) + chip('srh-ref-sup', 'fa-user', h.transferred_by_name);
    } else {
      badge = `<span class="inv-src-badge inv-src-grn"><i class="fa-solid fa-truck-ramp-box"></i> ${t('Goods Receive')}</span>`;
      refs = chip('srh-ref-grn', 'fa-hashtag', h.grn_number) + chip('srh-ref-ref', 'fa-tag', h.grn_reference) + chip('srh-ref-sup', 'fa-building-user', h.supplier_name);
    }

    return `<div class="srh-row">
      <div class="srh-row-info">
        ${badge}${refs}
        <span class="srh-qty-pill srh-qty-${state}">
          <span class="srh-qty-mini-bar"><span class="srh-qty-mini-fill srh-bar-${state}" style="width:${pct.toFixed(1)}%"></span></span>
          ${fmtQty(qtyLeft)} / ${fmtQty(qtyIn)}
        </span>
        <span class="srh-date"><i class="fa-solid fa-calendar-day"></i> ${esc(date)}</span>
      </div>
      <div class="srh-row-prices">
        ${field('barcode', h, { label: '<i class="fa-solid fa-barcode"></i>', value: h.batch_sku || '', type: 'text', extraCls: 'srh-barcode-input', title: t('Save barcode') })}
        ${field('cost', h, { label: t('Cost'), value: price(h.unit_cost), title: t('Save cost price') })}
        ${field('sell', h, { label: t('Selling'), value: price(h.selling_unit_price), title: t('Save selling price') })}
        ${field('ws', h, { label: t('Wholesale'), value: price(h.wholesale_unit_price), title: t('Save wholesale price') })}
      </div>
    </div>`;
  }).join('');

  const n = stockHistory.length;
  return `<div class="inv-section srh-section">
    <div class="srh-section-header">
      <span class="inv-section-title" style="margin:0"><i class="fa-solid fa-layer-group"></i> ${t('Stock Receive History')}</span>
      <span class="srh-count-badge">${n === 1 ? t('1 batch') : t('{n} batches', { n })}</span>
    </div>
    <div class="srh-cards">${rows}</div>
  </div>`;
}

async function saveStockLayerField(productId, kind, layerId) {
  const pane = $('#inv-pane-stock');
  const sel = `[data-field="${kind}"][data-layer-id="${layerId}"]`;
  const input = pane.querySelector(`input${sel}`);
  const btn = pane.querySelector(`button${sel}`);
  const status = pane.querySelector(`.srh-price-status${sel}`);
  const cfg = STOCK_LAYER_FIELDS[kind];
  if (!input || !cfg || btn.disabled) return;

  const val = cfg.parse(input.value);
  if (typeof val === 'number' && (isNaN(val) || val < 0)) {
    status.textContent = t('Invalid');
    status.className = 'srh-price-status srh-status-err';
    return;
  }

  btn.disabled = true;
  btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i>';
  status.textContent = '';
  const res = await cfg.save(productId, layerId, val);
  btn.disabled = false;
  btn.innerHTML = '<i class="fa-solid fa-check"></i>';

  if (res.status === 200) {
    status.textContent = t('Saved');
    status.className = 'srh-price-status srh-status-ok';
    setTimeout(() => { status.textContent = ''; status.className = 'srh-price-status'; }, 2000);
  } else {
    status.textContent = res.body?.errors?.[cfg.errKey]?.[0] || res.body?.message || t('Error');
    status.className = 'srh-price-status srh-status-err';
  }
}

function bindStockLayerEditors(productId) {
  const pane = $('#inv-pane-stock');
  pane.querySelectorAll('button.srh-price-btn').forEach((btn) => {
    btn.addEventListener('click', () => saveStockLayerField(productId, btn.dataset.field, btn.dataset.layerId));
  });
  pane.querySelectorAll('input.srh-price-input').forEach((input) => {
    input.addEventListener('keydown', (e) => {
      if (e.key !== 'Enter') return;
      e.preventDefault();
      saveStockLayerField(productId, input.dataset.field, input.dataset.layerId);
    });
  });
}

function renderProductDetail(p, stockHistory = []) {
  _prodActiveData = p;

  const images = p.images || p.product_images || (p.image ? [{ url: p.image }] : []);
  const firstImg = images[0]?.url || images[0]?.image_url || p.image_url || p.image || null;
  $('#inv-hero-img').innerHTML = firstImg
    ? `<img src="${esc(firstImg)}" class="inv-hero-img-el" alt="${esc(p.name)}">`
    : '<div class="inv-thumb-ph inv-thumb-lg"><i class="fa-solid fa-box"></i></div>';

  $('#inv-hero-name').textContent = p.name || '—';

  const metaParts = [];
  if (p.sku) metaParts.push(`<span><i class="fa-solid fa-barcode"></i> ${esc(p.sku)}</span>`);
  if (p.category?.name) metaParts.push(`<span><i class="fa-solid fa-tag"></i> ${esc(p.category.name)}</span>`);
  $('#inv-hero-meta').innerHTML = metaParts.join('<span class="inv-sep">·</span>');

  const stock = p.stock_quantity;
  const badges = [];
  badges.push(p.is_active === false ? `<span class="inv-badge inv-badge-gray">${t('Inactive')}</span>` : `<span class="inv-badge inv-badge-green">${t('Active')}</span>`);
  if (stock != null) {
    if (stock <= 0) badges.push(`<span class="inv-badge inv-badge-red">${t('Out of stock')}</span>`);
    else if (stock <= 5) badges.push(`<span class="inv-badge inv-badge-amber">${t('Low stock')}</span>`);
    else badges.push(`<span class="inv-badge inv-badge-blue">${t('In stock')}</span>`);
  }
  if (p.is_bundle) badges.push(`<span class="inv-badge inv-badge-purple"><i class="fa-solid fa-cubes"></i> ${t('Bundle')}</span>`);
  if (p.has_warranty) badges.push(`<span class="inv-badge inv-badge-blue"><i class="fa-solid fa-shield-halved"></i> ${t('Warranty')}</span>`);
  if (p.track_serial) badges.push(`<span class="inv-badge inv-badge-gray"><i class="fa-solid fa-barcode"></i> ${t('Serial numbers')}</span>`);
  if (p.is_installment) badges.push(`<span class="inv-badge inv-badge-green"><i class="fa-solid fa-calendar-days"></i> ${t('Installments')}</span>`);
  if (p.track_expiry) badges.push(`<span class="inv-badge inv-badge-amber"><i class="fa-solid fa-calendar-xmark"></i> ${t('Expiry')}</span>`);
  if (p.courier_delivery || p.delivery_methods?.length) badges.push(`<span class="inv-badge inv-badge-purple"><i class="fa-solid fa-truck"></i> ${t('Courier')}</span>`);
  if (p.loyalty_redeemable) badges.push(`<span class="inv-badge inv-badge-green"><i class="fa-solid fa-star"></i> ${t('Loyalty')}</span>`);
  if (p.is_rental) badges.push(`<span class="inv-badge inv-badge-blue"><i class="fa-solid fa-key"></i> ${t('Rental')}</span>`);
  if (p.is_subscription) badges.push(`<span class="inv-badge inv-badge-purple"><i class="fa-solid fa-repeat"></i> ${t('Subscription')}</span>`);
  $('#inv-hero-badges').innerHTML = badges.join('');

  // ── Overview tab ──
  const statusLabel = t(p.is_active === false ? 'Inactive' : 'Active');
  const statusClass = p.is_active === false ? 'inv-badge-gray' : 'inv-badge-green';
  const typeLabel = t(p.is_bundle ? 'Bundle' : 'Single');

  const cats = p.category ? [p.category] : (Array.isArray(p.category_ids) ? p.category_ids.map((id) => allCategories.find((c) => c.id === id) || { id, name: String(id) }) : []);
  const catChips = cats.length ? cats.map((c) => `<span class="inv-detail-chip">${esc(c.name)}</span>`).join('') : '<span class="inv-detail-none">—</span>';
  const brandName = p.brand?.name || p.brand_name || null;
  const brandChip = brandName ? `<span class="inv-detail-chip">${esc(brandName)}</span>` : '<span class="inv-detail-none">—</span>';
  const unitName = p.unit_name || p.unit?.name || p.unit || null;
  const tagChips = Array.isArray(p.tags) && p.tags.length ? p.tags.map((t) => `<span class="inv-detail-chip">${esc(t)}</span>`).join('') : '<span class="inv-detail-none">—</span>';

  const detailCells = [
    { label: t('SKU'), value: p.sku ? esc(p.sku) : '<span class="inv-detail-none">—</span>' },
    { label: t('STATUS'), value: `<span class="inv-badge ${statusClass}">${statusLabel}</span>` },
    { label: t('TYPE'), value: `<strong>${typeLabel}</strong>` },
    { label: t('CATEGORIES'), value: catChips },
    { label: t('BRANDS'), value: brandChip },
    { label: t('TAGS'), value: tagChips },
    { label: t('UNIT'), value: unitName ? esc(unitName) : '<span class="inv-detail-none">—</span>' },
  ];

  const descHtml = p.description
    ? `<div class="inv-section" style="margin-top:0"><div class="inv-section-title"><i class="fa-solid fa-align-left"></i> ${t('Description')}</div><div class="inv-desc-body">${esc(p.description)}</div></div>`
    : '';
  const metaHtml = (p.created_at || p.updated_at)
    ? `<div class="inv-detail-meta-row">
        ${p.created_at ? `<span><i class="fa-solid fa-calendar-plus"></i> ${t('Created {date}', { date: new Date(p.created_at).toLocaleDateString(i18n.locale) })}</span>` : ''}
        ${p.updated_at ? `<span><i class="fa-solid fa-calendar-check"></i> ${t('Updated {date}', { date: new Date(p.updated_at).toLocaleDateString(i18n.locale) })}</span>` : ''}
       </div>`
    : '';

  $('#inv-pane-overview').innerHTML = `
    <div class="inv-section">
      <div class="inv-chart-header">
        <div class="inv-chart-title"><i class="fa-solid fa-chart-column"></i> ${t('Units sold')}</div>
        <div class="inv-chart-periods">
          <button class="inv-chart-period" data-period="daily">${t('Daily')}</button>
          <button class="inv-chart-period active" data-period="weekly">${t('Weekly')}</button>
          <button class="inv-chart-period" data-period="monthly">${t('Monthly')}</button>
        </div>
      </div>
      <div id="inv-chart-container"></div>
    </div>
    <div class="inv-section">
      <div class="inv-section-title"><i class="fa-solid fa-circle-info"></i> ${t('Details')}</div>
      <div class="inv-detail-grid">
        ${detailCells.map((c) => `<div><div class="inv-detail-cell-label">${c.label}</div><div class="inv-detail-cell-value">${c.value}</div></div>`).join('')}
      </div>
    </div>
    ${descHtml}
    ${metaHtml}`;

  loadAndRenderChart(p.id, 'weekly');
  $('#inv-pane-overview').addEventListener('click', (e) => {
    const btn = e.target.closest('.inv-chart-period');
    if (btn) loadAndRenderChart(p.id, btn.dataset.period);
  });

  // ── Pricing tab ──
  const sellingPrice = p.unit_price != null ? parseFloat(p.unit_price) : (p.unit_sell_price != null ? parseFloat(p.unit_sell_price) : null);
  const costPrice = p.cost_price != null ? parseFloat(p.cost_price) : null;
  const wholesalePrice = p.wholesale_price != null ? parseFloat(p.wholesale_price) : null;
  const profit = (sellingPrice != null && costPrice != null) ? (sellingPrice - costPrice) : null;
  const marginPct = (profit != null && costPrice > 0) ? ((profit / costPrice) * 100).toFixed(1) : null;

  const priceRows = [
    [t('Cost Price'), costPrice != null ? `<strong style="font-size:16px">${money(costPrice)}</strong>` : '<span class="inv-detail-none">—</span>'],
    [t('Selling Price'), sellingPrice != null ? `<strong style="font-size:18px;color:var(--accent)">${money(sellingPrice)}</strong>` : '<span class="inv-detail-none">—</span>'],
    [t('Wholesale Price'), wholesalePrice != null ? `<span style="color:#d97706;font-weight:600"><i class="fa-solid fa-tags"></i> ${money(wholesalePrice)}</span>` : '<span class="inv-detail-none">—</span>'],
    [t('Profit'), profit != null
      ? `<span style="font-weight:700;color:${profit >= 0 ? 'var(--accent)' : 'var(--danger)'}">${profit >= 0 ? '+' : ''}${money(profit)}${marginPct != null ? ` <span style="font-size:11px;opacity:.8">(${marginPct >= 0 ? '+' : ''}${t('{pct}% margin', { pct: marginPct })})</span>` : ''}</span>`
      : `<span class="inv-detail-none">${esc(t('— set cost & selling price'))}</span>`],
  ];
  // Product with variants: each variant has its own prices, so show the ranges
  // and a per-variant table instead of the main product's (unused) prices.
  let variantPricingHtml = '';
  const pricedVariants = (p.variants || []).filter((v) => v.is_active !== false);
  if (p.has_variants && pricedVariants.length) {
    const num = (v) => (v == null || v === '' || isNaN(v) ? null : Number(v));
    const range = (vals, style) => {
      const nums = vals.map(num).filter((v) => v != null);
      if (!nums.length) return '<span class="inv-detail-none">-</span>';
      const lo = Math.min(...nums), hi = Math.max(...nums);
      return `<span style="${style}">${money(lo)}${hi - lo > 0.004 ? ` - ${money(hi)}` : ''}</span>`;
    };
    const profitOf = (v) => (num(v.unit_price) != null && num(v.cost_price) != null ? num(v.unit_price) - num(v.cost_price) : null);
    const profits = pricedVariants.map(profitOf).filter((v) => v != null);
    priceRows.length = 0;
    priceRows.push(
      [t('Cost Price'), range(pricedVariants.map((v) => v.cost_price), 'font-weight:700;font-size:16px')],
      [t('Selling Price'), range(pricedVariants.map((v) => v.unit_price), 'font-weight:700;font-size:18px;color:var(--accent)')],
      [t('Wholesale Price'), range(pricedVariants.map((v) => v.wholesale_price), 'color:#d97706;font-weight:600')],
      [t('Profit'), profits.length
        ? range(profits, 'font-weight:700;color:var(--accent)')
        : `<span class="inv-detail-none">${esc(t('- set cost & selling price on the variants'))}</span>`],
    );
    const cell = (v) => (num(v) != null ? money(num(v)) : '-');
    variantPricingHtml = `
      <div class="inv-section" style="margin-top:14px">
        <div class="inv-section-title"><i class="fa-solid fa-swatchbook"></i> ${t('Variant Prices ({n})', { n: pricedVariants.length })}</div>
        <div class="inv-variant-price-wrap">
          <table class="inv-detail-table inv-variant-price-table">
            <thead><tr><th style="text-align:left">${t('Variant')}</th><th>${t('Cost')}</th><th>${t('Selling')}</th><th>${t('Wholesale')}</th><th>${t('Profit')}</th></tr></thead>
            <tbody>${pricedVariants.map((v) => {
              const pr = profitOf(v);
              return `<tr>
                <td class="inv-dt-label">${esc(v.name || v.variant_label || '-')}</td>
                <td>${cell(v.cost_price)}</td>
                <td style="font-weight:600;color:var(--accent)">${cell(v.unit_price)}</td>
                <td>${cell(v.wholesale_price)}</td>
                <td style="font-weight:600;color:${pr == null ? 'inherit' : pr >= 0 ? 'var(--accent)' : 'var(--danger)'}">${pr != null ? money(pr) : '-'}</td>
              </tr>`;
            }).join('')}</tbody>
          </table>
        </div>
      </div>`;
  }

  $('#inv-pane-pricing').innerHTML = `<div class="inv-section"><div class="inv-section-title"><i class="fa-solid fa-tag"></i> ${t('Pricing')}</div>
    <table class="inv-detail-table">${priceRows.map(([l, v]) => `<tr><td class="inv-dt-label">${l}</td><td class="inv-dt-val">${v}</td></tr>`).join('')}</table></div>
    ${variantPricingHtml}`;

  // ── Stock tab ──
  const totalReceived = stockHistory.reduce((s, h) => s + parseFloat(h.quantity_received || 0), 0);
  const grnRemaining = stockHistory.reduce((s, h) => s + parseFloat(h.quantity_remaining || 0), 0);
  const displayStock = stock ?? '—';
  const stockRows = [
    [t('Available Stock'), displayStock !== '—' ? `<strong style="font-size:15px;color:var(--accent)">${Number(displayStock) % 1 === 0 ? Number(displayStock) : Number(displayStock).toFixed(3)}</strong>` : '—'],
    [t('Low Stock Alert'), p.low_stock_threshold ?? p.alert_quantity ?? '—'],
    [t('Manage Stock'), p.manage_stock != null ? t(p.manage_stock ? 'Yes' : 'No') : '—'],
    [t('Allow Backorder'), p.allow_backorder != null ? t(p.allow_backorder ? 'Yes' : 'No') : '—'],
  ].filter(([, v]) => v != null);

  const stockNum = stock != null ? Number(stock) : null;
  const threshold = p.low_stock_threshold ?? p.alert_quantity ?? 5;
  const stockKpiClass = stockNum == null ? '' : stockNum <= 0 ? ' inv-stock-kpi--red' : stockNum <= threshold ? ' inv-stock-kpi--amber' : ' inv-stock-kpi--green';
  const stockDisp = stockNum != null ? (stockNum % 1 === 0 ? stockNum : stockNum.toFixed(3)) : '—';
  const stockSummaryHtml = `
    <div class="inv-stock-summary">
      <div class="inv-stock-kpi${stockKpiClass}"><div class="inv-stock-kpi-val">${stockDisp}</div><div class="inv-stock-kpi-label">${t('Available Stock')}</div></div>
      <div class="inv-stock-kpi inv-stock-kpi--blue"><div class="inv-stock-kpi-val">${totalReceived % 1 === 0 ? totalReceived : totalReceived.toFixed(3)}</div><div class="inv-stock-kpi-label">${t('Total Received (GRN)')}</div></div>
      <div class="inv-stock-kpi inv-stock-kpi--gray"><div class="inv-stock-kpi-val">${grnRemaining % 1 === 0 ? grnRemaining : grnRemaining.toFixed(3)}</div><div class="inv-stock-kpi-label">${t('GRN Remaining')}</div></div>
    </div>`;

  $('#inv-pane-stock').innerHTML = `
    <div class="inv-section"><div class="inv-section-title"><i class="fa-solid fa-boxes-stacked"></i> ${t('Stock Information')}</div>
      <table class="inv-detail-table">${stockRows.map(([l, v]) => `<tr><td class="inv-dt-label">${esc(t(String(l)))}</td><td class="inv-dt-val">${v}</td></tr>`).join('')}</table>
    </div>
    ${stockHistory.length ? stockSummaryHtml : ''}
    ${renderStockReceiveHistory(stockHistory)}`;
  bindStockLayerEditors(p.id);

  // ── Images tab ──
  $('#inv-pane-images').innerHTML = images.length
    ? `<div class="inv-section"><div class="inv-section-title"><i class="fa-solid fa-images"></i> ${t('Product Images ({n})', { n: images.length })}</div>
        <div class="inv-images-grid">${images.map((img) => `<div class="inv-img-card"><img src="${esc(img.url || img.image_url || img)}" alt="${esc(t('Product image'))}" loading="lazy"></div>`).join('')}</div></div>`
    : `<div class="inv-pane-empty"><i class="fa-regular fa-image"></i><p>${t('No images uploaded')}</p></div>`;

  // ── Variants tab ──
  const variants = p.variants || p.product_variants || [];
  $('#inv-pane-variants').innerHTML = variants.length
    ? `<div class="inv-section"><div class="inv-section-title"><i class="fa-solid fa-layer-group"></i> ${t('Variants ({n})', { n: variants.length })}</div>
        <table class="inv-detail-table inv-variants-table"><thead><tr><th class="inv-dt-label">${t('Variant')}</th><th class="inv-dt-val">${t('SKU')}</th><th class="inv-dt-val">${t('Price')}</th><th class="inv-dt-val">${t('Stock')}</th><th class="inv-dt-val">${t('Status')}</th></tr></thead>
        <tbody>${variants.map((v) => `<tr><td class="inv-dt-label">${esc(v.name || v.variant_name || '—')}</td><td class="inv-dt-val">${esc(v.sku || '—')}</td><td class="inv-dt-val">${v.price != null ? money(v.price) : '—'}</td><td class="inv-dt-val">${v.stock_quantity ?? v.stock ?? '—'}</td><td class="inv-dt-val"><span class="inv-badge ${v.is_active !== false ? 'inv-badge-green' : 'inv-badge-gray'}">${v.is_active !== false ? t('Active') : t('Inactive')}</span></td></tr>`).join('')}</tbody></table></div>`
    : `<div class="inv-pane-empty"><i class="fa-solid fa-layer-group"></i><p>${t('No variants for this product')}</p></div>`;

  // ── Serial Numbers tab (Serial Number Tracking on). A main product with
  // variants holds no stock: each variant has its own serials. ──
  const showSerials = !!p.track_serial && !p.has_variants && !!window.Serials;
  $('#inv-tab-serials').style.display = showSerials ? '' : 'none';
  if (showSerials) Serials.renderTab($('#inv-pane-serials'), p);

  // ── Delivery tab ──
  const deliveryMethods = Array.isArray(p.delivery_methods) ? p.delivery_methods : [];
  const deliveryTabBtn = $('#inv-tab-delivery');
  deliveryTabBtn.style.display = deliveryMethods.length ? '' : 'none';
  $('#inv-pane-delivery').innerHTML = deliveryMethods.length
    ? `<div class="inv-section"><div class="inv-section-title"><i class="fa-solid fa-truck"></i> ${t('Delivery Partners ({n})', { n: deliveryMethods.length })}</div>
        <div class="inv-delivery-list">${deliveryMethods.map((m) => {
          const meta = _DELIVERY_PARTNERS_META[m.key] || { name: m.key, icon: 'fa-truck' };
          return `<div class="inv-delivery-row"><div class="inv-delivery-row-icon"><i class="fa-solid ${meta.icon}"></i></div><div class="inv-delivery-row-name">${esc(meta.name)}</div><div class="inv-delivery-row-price">${m.price != null ? money(m.price) : '—'}</div></div>`;
        }).join('')}</div></div>`
    : `<div class="inv-pane-empty"><i class="fa-solid fa-truck"></i><p>${t('Courier delivery is not enabled for this product')}</p></div>`;

  // ── Rental tab ──
  const rentalTabBtn = $('#inv-tab-rental');
  if (p.is_rental) {
    rentalTabBtn.style.display = '';
    const dailyRate = p.rental_daily_rate != null ? parseFloat(p.rental_daily_rate) : null;
    const maxDays = p.rental_max_days ?? null;
    const lateFeeMul = p.rental_late_fee_multiplier != null ? parseFloat(p.rental_late_fee_multiplier) : null;
    let lateFeeVal = '<span class="inv-detail-none">—</span>';
    if (lateFeeMul != null) {
      lateFeeVal = t('{n}× daily rate', { n: lateFeeMul });
      if (dailyRate != null) lateFeeVal += ` <span style="color:var(--text-muted);font-size:12px">${t('({amount} per late day)', { amount: (dailyRate * lateFeeMul).toFixed(2) })}</span>`;
    }
    const rentalRows = [
      [t('Daily Rate'), dailyRate != null ? money(dailyRate) : '<span class="inv-detail-none">—</span>'],
      [t('Max Rental Days'), maxDays != null ? maxDays : '<span class="inv-detail-none">—</span>'],
      [t('Late Fee'), lateFeeVal],
      [t('Cleaning Required'), p.rental_needs_cleaning ? `<span class="inv-badge inv-badge-amber"><i class="fa-solid fa-broom"></i> ${t('Required before next rental')}</span>` : `<span class="inv-badge inv-badge-green">${t('Not required')}</span>`],
    ];
    $('#inv-pane-rental').innerHTML = `<div class="inv-section"><div class="inv-section-title"><i class="fa-solid fa-key"></i> ${t('Rental Terms')}</div>
      <table class="inv-detail-table">${rentalRows.map(([l, v]) => `<tr><td class="inv-dt-label">${l}</td><td class="inv-dt-val">${v}</td></tr>`).join('')}</table></div>`;
  } else {
    rentalTabBtn.style.display = 'none';
  }
}

function drawSalesChart(canvasId, labels, series) {
  const canvas = document.getElementById(canvasId);
  if (!canvas) return;
  const ctx = canvas.getContext('2d');
  const dpr = window.devicePixelRatio || 1;
  canvas.width = canvas.offsetWidth * dpr;
  canvas.height = canvas.offsetHeight * dpr;
  ctx.scale(dpr, dpr);
  const w = canvas.offsetWidth;
  const h = canvas.offsetHeight;

  const PAD = { top: 20, right: 12, bottom: 28, left: 40 };
  const chartW = w - PAD.left - PAD.right;
  const chartH = h - PAD.top - PAD.bottom;
  const colBar = 'rgba(22,163,74,0.65)';
  const colGrid = 'rgba(0,0,0,.07)';
  const colText = 'rgba(0,0,0,.4)';

  ctx.clearRect(0, 0, w, h);
  const maxVal = Math.max(...series, 1);
  const nice = (v) => (v === Math.floor(v) ? String(v) : v.toFixed(1));

  const yTicks = 4;
  ctx.font = '11px system-ui';
  ctx.textAlign = 'right';
  for (let i = 0; i <= yTicks; i++) {
    const val = (maxVal / yTicks) * i;
    const y = PAD.top + chartH - (chartH * i / yTicks);
    ctx.strokeStyle = colGrid;
    ctx.lineWidth = 1;
    ctx.beginPath(); ctx.moveTo(PAD.left, y); ctx.lineTo(PAD.left + chartW, y); ctx.stroke();
    ctx.fillStyle = colText;
    ctx.fillText(nice(val), PAD.left - 6, y + 4);
  }

  const n = labels.length || 1;
  const barW = Math.max(4, (chartW / n) * 0.55);
  const gap = chartW / n;
  series.forEach((val, i) => {
    const barH = chartH * (val / maxVal);
    const x = PAD.left + gap * i + (gap - barW) / 2;
    const y = PAD.top + chartH - barH;
    const r = Math.min(4, barW / 2);
    ctx.fillStyle = colBar;
    ctx.beginPath();
    ctx.moveTo(x + r, y);
    ctx.lineTo(x + barW - r, y);
    ctx.quadraticCurveTo(x + barW, y, x + barW, y + r);
    ctx.lineTo(x + barW, y + barH);
    ctx.lineTo(x, y + barH);
    ctx.lineTo(x, y + r);
    ctx.quadraticCurveTo(x, y, x + r, y);
    ctx.closePath();
    ctx.fill();
  });

  const step = Math.ceil(n / 8);
  ctx.fillStyle = colText;
  ctx.textAlign = 'center';
  ctx.font = '10px system-ui';
  labels.forEach((lbl, i) => {
    if (i % step !== 0 && i !== n - 1) return;
    const x = PAD.left + gap * i + gap / 2;
    ctx.fillText(lbl, x, h - PAD.bottom + 16);
  });
}

async function loadAndRenderChart(productId, period) {
  const container = $('#inv-chart-container');
  if (!container) return;
  $$('.inv-chart-period').forEach((b) => b.classList.toggle('active', b.dataset.period === period));
  container.innerHTML = '<div class="inv-chart-loading"><i class="fa-solid fa-spinner fa-spin"></i></div>';

  const res = await API.productSalesChart(productId, period);
  if (res.status !== 200) { container.innerHTML = ''; return; }
  const { labels = [], series = [], total = 0, subtitle = '' } = res.body?.data || {};
  container.innerHTML = `
    <div class="inv-chart-summary"><span class="inv-chart-total">${t('{n} units in this period', { n: `<strong>${total % 1 === 0 ? total : total.toFixed(3)}</strong>` })}</span><span>${esc(t(subtitle))}</span></div>
    <div class="inv-chart-wrap"><canvas id="inv-sales-canvas"></canvas></div>`;
  requestAnimationFrame(() => drawSalesChart('inv-sales-canvas', labels, series));
}

$('#inv-tabs')?.addEventListener('click', (e) => {
  const tab = e.target.closest('.inv-tab');
  if (!tab) return;
  $$('#inv-tabs .inv-tab').forEach((t) => t.classList.remove('active'));
  tab.classList.add('active');
  $$('.inv-tab-pane').forEach((p) => p.classList.remove('active'));
  $(`#inv-pane-${tab.dataset.tab}`).classList.add('active');
});

function closeProductDetail() {
  $('#product-detail-view').style.display = 'none';
  $('#product-list-view').style.display = 'block';
  _prodActiveId = null;
  _prodActiveData = null;
}
$('#inv-back-btn')?.addEventListener('click', closeProductDetail);
$('#prod-edit-btn')?.addEventListener('click', () => { if (_prodActiveId) _prodOpenModal(_prodActiveId); });
$('#prod-delete-btn')?.addEventListener('click', async () => {
  if (!_prodActiveId) return;
  const name = _prodActiveData?.name || t('this product');
  if (!await zeebrooConfirm(t('Delete "{name}"? This cannot be undone.', { name }), { okText: t('Delete'), tone: 'danger' })) return;
  const res = await API.deleteProduct(_prodActiveId);
  if (res.status !== 200) { showToast(t(res.body?.message || 'Could not delete product.'), 'error'); return; }
  showToast(t('Product deleted.'), 'success');
  closeProductDetail();
  loadProducts();
});

// ══════════════════════════════════════════════════════════════════════════
// CSV PRODUCT IMPORT
// ══════════════════════════════════════════════════════════════════════════
const _CSV_SAMPLE = [
  'name,sku,cost,price,wholesale_price,stock,category,brand,description',
  'Apple iPhone 15,IPH15-128,820.00,999.99,850.00,50,Electronics,Apple,Apple flagship smartphone',
  'Samsung Galaxy S24,SAM-S24-256,700.00,849.99,720.00,30,Electronics,Samsung,Samsung flagship phone',
  'Wireless Headphones,WH-BT-001,,149.99,,100,Electronics,,Bluetooth over-ear headphones',
  'Coffee Beans 500g,CB-ARABICA-500,9.00,12.50,10.00,200,Food & Beverages,Lavazza,Premium arabica coffee beans',
  'Office Chair,CHAIR-ERG-01,,299.00,,15,Furniture,,Ergonomic adjustable office chair',
].join('\n');

// "Products with variants" tab: one row per variant, each option in its own
// column (Color, Size...). main_sku is the main product's SKU (same on every row
// of one product); variant_sku is the variant's own SKU (blank = TEE-1001-RED-S).
// Kept in step with electron_app/renderer/js/app.js.
const _CSV_VARIANT_SAMPLE = [
  'product_name,main_sku,category,brand,description,Color,Size,variant_sku,cost,price,wholesale_price,stock',
  'Polo T-Shirt,TEE-1001,Clothing,Acme,Cotton polo t-shirt,Red,S,TEE-1001-RED-S,2000.00,3000.00,2500.00,10',
  'Polo T-Shirt,TEE-1001,Clothing,Acme,Cotton polo t-shirt,Red,M,TEE-1001-RED-M,2100.00,3100.00,2600.00,10',
  'Polo T-Shirt,TEE-1001,Clothing,Acme,Cotton polo t-shirt,Red,L,TEE-1001-RED-L,2200.00,3200.00,2700.00,10',
  'Polo T-Shirt,TEE-1001,Clothing,Acme,Cotton polo t-shirt,Blue,S,TEE-1001-BLU-S,2200.00,3200.00,2700.00,8',
  'Polo T-Shirt,TEE-1001,Clothing,Acme,Cotton polo t-shirt,Blue,M,TEE-1001-BLU-M,2300.00,3300.00,2800.00,8',
  'Running Shoe,RUN-100,Footwear,Stride,Light running shoe,Black,40,RUN-100-BLK-40,,8500.00,,4',
  'Running Shoe,RUN-100,Footwear,Stride,Light running shoe,Black,41,RUN-100-BLK-41,,8500.00,,6',
  'Running Shoe,RUN-100,Footwear,Stride,Light running shoe,White,41,RUN-100-WHT-41,,8900.00,,3',
].join('\n');

// One sample per kind of shop for the "Download sample" menu. A row with no
// options is imported as a normal product, so a shop can keep everything in one file.
const _CSV_VARIANT_SAMPLES = {
  clothing: { label: 'Clothing & footwear', file: 'variants-sample-clothing.csv', csv: _CSV_VARIANT_SAMPLE },
  pharmacy: { label: 'Pharmacy', file: 'variants-sample-pharmacy.csv', csv: [
    'product_name,main_sku,category,brand,description,Dosage,Pack Size,Flavor,variant_sku,cost,price,wholesale_price,stock',
    'Paracetamol Tablets,PH-4001,Pharmacy,HealWell,Pain and fever relief,500mg,10 tabs,,PH-4001-500-10,40.00,60.00,52.00,120',
    'Paracetamol Tablets,PH-4001,Pharmacy,HealWell,Pain and fever relief,500mg,100 tabs,,PH-4001-500-100,350.00,520.00,460.00,20',
    'Paracetamol Tablets,PH-4001,Pharmacy,HealWell,Pain and fever relief,650mg,10 tabs,,PH-4001-650-10,48.00,73.00,63.00,80',
    'Cough Syrup,PH-4002,Pharmacy,HealWell,Herbal cough syrup,,100ml,Honey,PH-4002-100-HON,340.00,510.00,442.00,12',
    'Cough Syrup,PH-4002,Pharmacy,HealWell,Herbal cough syrup,,100ml,Menthol,PH-4002-100-MEN,340.00,510.00,442.00,12',
    'Cough Syrup,PH-4002,Pharmacy,HealWell,Herbal cough syrup,,200ml,Honey,PH-4002-200-HON,430.00,645.00,559.00,8',
    'Digital Thermometer,PH-4003,Medical Devices,HealWell,Fast read digital thermometer,,,,,900.00,1350.00,1170.00,10',
  ].join('\n') },
  hardware: { label: 'Hardware & paint', file: 'variants-sample-hardware.csv', csv: [
    'product_name,main_sku,category,brand,description,Material,Length,Thread Type,Color,Capacity,Finish,variant_sku,cost,price,wholesale_price,stock',
    'Hex Bolt,HW-1001,Hardware,BoltPro,Zinc plated hex bolt,Steel,20mm,M6,,,,HW-1001-STL-20-M6,8.00,12.00,10.40,200',
    'Hex Bolt,HW-1001,Hardware,BoltPro,Zinc plated hex bolt,Steel,40mm,M8,,,,HW-1001-STL-40-M8,8.40,12.60,10.90,150',
    'Hex Bolt,HW-1001,Hardware,BoltPro,Zinc plated hex bolt,Stainless,40mm,M8,,,,HW-1001-SS-40-M8,9.20,13.80,12.00,100',
    'Emulsion Paint,PNT-3001,Paint,ColourKing,Interior wall paint,,,,White,4L,Matt,PNT-3001-WHT-4L-MAT,1150.00,1730.00,1500.00,20',
    'Emulsion Paint,PNT-3001,Paint,ColourKing,Interior wall paint,,,,White,4L,Silk,PNT-3001-WHT-4L-SLK,1180.00,1770.00,1530.00,15',
    'Emulsion Paint,PNT-3001,Paint,ColourKing,Interior wall paint,,,,Cream,10L,Matt,PNT-3001-CRM-10L-MAT,1360.00,2050.00,1770.00,6',
    'Tool Box,HW-9001,Hardware,ToughTools,Heavy duty tool box,,,,,,,,6500.00,9750.00,8450.00,4',
  ].join('\n') },
  computers: { label: 'Computers & phones', file: 'variants-sample-computers.csv', csv: [
    'product_name,main_sku,category,brand,description,Processor,RAM,Storage,Screen,Color,variant_sku,cost,price,wholesale_price,stock',
    'ProBook 15 Laptop,LAP-2001,Laptops,Nova,15 inch business laptop,Core i5,8GB,512GB SSD,FHD,Silver,LAP-2001-I5-8-512-FHD-SLV,165000.00,195000.00,185000.00,3',
    'ProBook 15 Laptop,LAP-2001,Laptops,Nova,15 inch business laptop,Core i5,16GB,512GB SSD,FHD,Silver,LAP-2001-I5-16-512-FHD-SLV,180000.00,212000.00,201000.00,2',
    'ProBook 15 Laptop,LAP-2001,Laptops,Nova,15 inch business laptop,Core i7,16GB,1TB SSD,QHD,Space Grey,LAP-2001-I7-16-1TB-QHD-GRY,235000.00,275000.00,262000.00,1',
    'Galaxy Smartphone,PHN-3001,Phones,Orbit,6.5 inch smartphone,,8GB,128GB,,Black,PHN-3001-8-128-BLK,82000.00,98000.00,93000.00,5',
    'Galaxy Smartphone,PHN-3001,Phones,Orbit,6.5 inch smartphone,,8GB,256GB,,Blue,PHN-3001-8-256-BLU,90000.00,108000.00,102000.00,4',
    'USB-C Charger,ACC-4001,Accessories,VoltSafe,25W fast charger,,,,,,,2200.00,3500.00,3000.00,30',
  ].join('\n') },
  grocery: { label: 'Grocery & food', file: 'variants-sample-grocery.csv', csv: [
    'product_name,main_sku,category,brand,description,Weight,Flavor,Pack Size,variant_sku,cost,price,wholesale_price,stock',
    'Basmati Rice,GR-5001,Grocery,GoldGrain,Premium aged basmati rice,1kg,,,GR-5001-1KG,420.00,546.00,495.00,60',
    'Basmati Rice,GR-5001,Grocery,GoldGrain,Premium aged basmati rice,5kg,,,GR-5001-5KG,2000.00,2600.00,2400.00,20',
    'Instant Coffee,GR-5002,Grocery,BeanBox,Freeze dried instant coffee,100g,Original,,GR-5002-100-ORG,680.00,1020.00,884.00,25',
    'Instant Coffee,GR-5002,Grocery,BeanBox,Freeze dried instant coffee,100g,Vanilla,,GR-5002-100-VAN,740.00,1110.00,962.00,12',
    'Mineral Water 1L,GR-5003,Beverages,PureSpring,Bottled mineral water,,,Single,GR-5003-1,47.00,60.00,55.00,120',
    'Mineral Water 1L,GR-5003,Beverages,PureSpring,Bottled mineral water,,,6 pack,GR-5003-6,270.00,340.00,315.00,40',
    'White Sugar 1kg,GR-5004,Grocery,SweetCo,Refined white sugar,,,,,240.00,290.00,275.00,100',
  ].join('\n') },
  pairs: { label: 'Any shop - Option name / value columns', file: 'variants-sample-option-pairs.csv', csv: [
    'product_name,main_sku,category,brand,Option1 Name,Option1 Value,Option2 Name,Option2 Value,Option3 Name,Option3 Value,variant_sku,cost,price,wholesale_price,stock',
    'Polo T-Shirt,TEE-1001,Clothing,Acme,Color,Red,Size,M,,,TEE-1001-RED-M,2100.00,3100.00,2600.00,10',
    'Polo T-Shirt,TEE-1001,Clothing,Acme,Color,Blue,Size,L,,,TEE-1001-BLU-L,2200.00,3200.00,2700.00,8',
    'LED Bulb,EL-2001,Electrical,Lumio,Color,Warm White,Voltage,220V,Capacity,9W,EL-2001-WW-9W,245.00,367.00,318.00,40',
    'LED Bulb,EL-2001,Electrical,Lumio,Color,Daylight,Voltage,220V,Capacity,12W,EL-2001-DL-12W,353.00,529.00,459.00,25',
    'Paracetamol Tablets,PH-4001,Pharmacy,HealWell,Dosage,500mg,Pack Size,10 tabs,,,PH-4001-500-10,40.00,60.00,52.00,120',
    'Tool Box,HW-9001,Hardware,ToughTools,,,,,,,,6500.00,9750.00,8450.00,4',
  ].join('\n') },
};

// Variant tab columns; any other column is an option (Color, Size, Material...).
const _CSV_VAR_COL_MAP = {
  'product_name': 'product_name', 'product name': 'product_name', 'product': 'product_name', 'name': 'product_name',
  'item': 'product_name', 'item name': 'product_name',
  'product_sku': 'product_sku', 'product sku': 'product_sku', 'main sku': 'product_sku', 'main_sku': 'product_sku',
  'parent_sku': 'product_sku', 'parent sku': 'product_sku',
  'main_product_sku': 'product_sku', 'main product sku': 'product_sku',
  'sku': 'sku', 'variant_sku': 'sku', 'variant sku': 'sku', 'barcode': 'sku', 'code': 'sku',
  'price': 'unit_price', 'unit_price': 'unit_price', 'unit price': 'unit_price', 'selling_price': 'unit_price',
  'selling price': 'unit_price', 'sell_price': 'unit_price', 'sell price': 'unit_price',
  'cost': 'cost_price', 'cost_price': 'cost_price', 'cost price': 'cost_price', 'cost price (avg)': 'cost_price',
  'wholesale_price': 'wholesale_price', 'wholesale price': 'wholesale_price', 'wholesale': 'wholesale_price',
  'stock': 'stock_quantity', 'stock_quantity': 'stock_quantity', 'quantity': 'stock_quantity', 'qty': 'stock_quantity',
  'opening stock': 'stock_quantity', 'opening_stock': 'stock_quantity',
  'category': 'category', 'brand': 'brand', 'description': 'description',
};
const _CSV_VAR_MAX_OPTIONS = 5;
// "Option1 Name" / "Option1 Value" (also option_1_name, Option 1 Value...):
// the option's name is in the cell, so a file of many kinds of products needs
// only a few columns.
const _CSV_VAR_PAIR_RE = /^option[\s_-]*(\d+)[\s_-]*(name|value)$/i;

// Column name aliases → canonical key
const _CSV_COL_MAP = {
  'name': 'name', 'product': 'name', 'product name': 'name', 'item': 'name', 'item name': 'name',
  'sku': 'sku', 'code': 'sku', 'barcode': 'sku', 'product code': 'sku',
  'price': 'unit_price', 'unit_price': 'unit_price', 'sell_price': 'unit_price',
  'selling_price': 'unit_price', 'unit price': 'unit_price', 'sell price': 'unit_price',
  'cost': 'cost_price', 'cost_price': 'cost_price', 'cost price': 'cost_price', 'cost price (avg)': 'cost_price',
  'stock': 'stock_quantity', 'stock_quantity': 'stock_quantity', 'quantity': 'stock_quantity',
  'qty': 'stock_quantity', 'opening stock': 'stock_quantity', 'opening_stock': 'stock_quantity',
  'wholesale_price': 'wholesale_price', 'wholesale price': 'wholesale_price', 'trade price': 'wholesale_price',
  'category': 'category', 'categories': 'category', 'product category': 'category',
  'brand': 'brand', 'brand name': 'brand',
  'description': 'description', 'desc': 'description', 'notes': 'description',
};

function _csvParseLine(line) {
  const cells = [];
  let cur = '', inQ = false;
  for (let i = 0; i < line.length; i++) {
    const ch = line[i];
    if (ch === '"') {
      if (inQ && line[i + 1] === '"') { cur += '"'; i++; }
      else inQ = !inQ;
    } else if (ch === ',' && !inQ) { cells.push(cur); cur = ''; }
    else cur += ch;
  }
  cells.push(cur);
  return cells;
}

let _csvParsedRows = [];
let _csvValidRows  = [];

function _csvParseFile(text) {
  const lines = text.replace(/\r\n/g, '\n').replace(/\r/g, '\n').split('\n').filter((l) => l.trim());
  if (lines.length < 2) return { rows: [], error: t('File must have a header row and at least one data row.') };

  const headers = _csvParseLine(lines[0]).map((h) => h.trim().toLowerCase());
  const colMap  = {};
  headers.forEach((h, i) => { if (_CSV_COL_MAP[h]) colMap[_CSV_COL_MAP[h]] = i; });

  if (colMap['name'] === undefined) {
    return { rows: [], error: t('Missing required column: "name" (or "product", "item").') };
  }
  if (colMap['unit_price'] === undefined) {
    return { rows: [], error: t('Missing required column: "price" (or "unit_price", "sell_price").') };
  }

  const rows = [];
  for (let i = 1; i < lines.length; i++) {
    const cells = _csvParseLine(lines[i]);
    const row   = {};
    Object.entries(colMap).forEach(([key, ci]) => { row[key] = (cells[ci] || '').trim(); });
    row._rowNum = i + 1;

    row._errors = [];
    if (!row.name) row._errors.push(t('Name is required'));
    const p = parseFloat(row.unit_price);
    if (isNaN(p) || p < 0) row._errors.push(t('Invalid price'));
    else row.unit_price = p;
    if (row.stock_quantity !== undefined && row.stock_quantity !== '') {
      const s = parseFloat(row.stock_quantity);
      row.stock_quantity = isNaN(s) ? 0 : Math.max(0, s);
    } else { row.stock_quantity = 0; }
    if (row.wholesale_price !== undefined && row.wholesale_price !== '') {
      const wp = parseFloat(row.wholesale_price);
      row.wholesale_price = isNaN(wp) ? null : Math.max(0, wp);
    } else { row.wholesale_price = null; }
    row.cost_price = _csvParseCost(row.cost_price, row._errors);

    rows.push(row);
  }
  return { rows, error: null };
}

// Optional cost: blank -> null, bad text -> row error.
function _csvParseCost(raw, errors) {
  const v = String(raw ?? '').trim();
  if (v === '') return null;
  const n = parseFloat(v);
  if (isNaN(n) || n < 0) { errors.push(t('Invalid cost')); return null; }
  return n;
}

// ── "Products with variants" tab ──────────────────────────────────────────
let _csvMode = 'simple';          // 'simple' | 'variant'
let _csvVariantsOn = null;        // null = not checked yet
let _csvExistingUnchecked = false; // the existing-SKU check could not reach the server
let _csvChecking = false;          // existing-SKU check in flight (ignore a second file)

function _csvMainSkuFor(name) {
  const letters = String(name || '').toUpperCase().replace(/[^A-Z]/g, '');
  const head = (letters.replace(/[AEIOU]/g, '').slice(0, 3) || letters.slice(0, 3) || 'PRD').padEnd(3, 'X');
  return `${head}-${Math.floor(10000 + Math.random() * 90000)}`;
}

/**
 * One row per variant, options in their own columns. Returns the products
 * (for the preview) and the rows to send, in the parent_sku / variant_options
 * shape the import endpoint reads.
 */
function _csvParseVariantFile(text) {
  const lines = text.replace(/\r\n/g, '\n').replace(/\r/g, '\n').split('\n').filter((l) => l.trim());
  if (lines.length < 2) return { error: t('File must have a header row and at least one data row.') };

  const rawHeaders = _csvParseLine(lines[0]).map((h) => h.trim());
  const colMap = {};
  const optionCols = [];   // [{ name, index }] - one column per option (Color, Size...)
  const pairMap = {};      // n => { name, value }: indexes of "Option n Name" / "Option n Value"
  rawHeaders.forEach((h, i) => {
    if (!h) return;
    const pair = h.match(_CSV_VAR_PAIR_RE);
    if (pair) {
      const n = parseInt(pair[1], 10);
      pairMap[n] ??= {};
      pairMap[n][pair[2].toLowerCase()] ??= i;
      return;
    }
    const key = _CSV_VAR_COL_MAP[h.toLowerCase()];
    if (key) { if (colMap[key] === undefined) colMap[key] = i; }
    else optionCols.push({ name: h.replace(/\s+/g, ' '), index: i });
  });
  const pairCols = Object.keys(pairMap).map(Number).sort((a, b) => a - b).map((n) => ({ n, ...pairMap[n] }));

  if (colMap.product_name === undefined) return { error: t('Missing required column: "product_name".') };
  if (colMap.unit_price === undefined)   return { error: t('Missing required column: "price".') };
  const halfPair = pairCols.find((pc) => pc.name === undefined || pc.value === undefined);
  if (halfPair) return { error: t('Add both "Option{n} Name" and "Option{n} Value" columns.', { n: halfPair.n }) };
  if (!optionCols.length && !pairCols.length) {
    return { error: t('Add at least one option column, for example "Color" or "Size" (or "Option1 Name" and "Option1 Value").') };
  }
  // The file may hold many option columns (Color, Voltage, Dosage...); the
  // limit is checked per product below, on the options its rows fill in.
  const badHeader = optionCols.find((o) => /[=;]/.test(o.name));
  if (badHeader) return { error: t('Option column "{name}" cannot contain "=" or ";".', { name: badHeader.name }) };

  const groups = [];
  const bySku = new Map(), byName = new Map();
  for (let i = 1; i < lines.length; i++) {
    const cells = _csvParseLine(lines[i]);
    const get = (k) => colMap[k] === undefined ? '' : String(cells[colMap[k]] ?? '').trim();
    const row = { _rowNum: i + 1, _errors: [] };
    row.product_name = get('product_name');
    row.product_sku  = get('product_sku');
    row.sku          = get('sku');
    row.category     = get('category');
    row.brand        = get('brand');
    row.description  = get('description');

    if (!row.product_name) row._errors.push(t('product_name is required'));
    const p = parseFloat(get('unit_price'));
    if (isNaN(p) || p < 0) row._errors.push(t('Invalid price')); else row.unit_price = p;
    row.cost_price = _csvParseCost(get('cost_price'), row._errors);
    const wp = get('wholesale_price');
    row.wholesale_price = wp === '' ? null : (isNaN(parseFloat(wp)) ? null : Math.max(0, parseFloat(wp)));
    const s = parseFloat(get('stock_quantity'));
    row.stock_quantity = isNaN(s) ? 0 : Math.max(0, s);

    // Options this row fills in: option columns in column order, then the
    // "Option n Name / Option n Value" pairs. A row with none is a normal product.
    row.options = [];
    const cell = (idx) => String(cells[idx] ?? '').trim().replace(/\s+/g, ' ');
    const addOption = (name, value) => {
      if (/[=;]/.test(name)) row._errors.push(t('Option name "{name}" cannot contain "=" or ";"', { name }));
      if (/[=;]/.test(value)) row._errors.push(t('{name} cannot contain "=" or ";"', { name }));
      if (row.options.some((o) => o.name.toLowerCase() === name.toLowerCase())) {
        row._errors.push(t('{name} is given twice', { name }));
        return;
      }
      row.options.push({ name, value });
    };
    optionCols.forEach((o) => { const v = cell(o.index); if (v) addOption(o.name, v); });
    pairCols.forEach((pc) => {
      const name = cell(pc.name), value = cell(pc.value);
      if (!value) return;
      if (!name) { row._errors.push(t('Option{n} Value "{value}" has no Option{n} Name', { n: pc.n, value })); return; }
      addOption(name, value);
    });

    // Find this row's product: by main_sku, else by product_name
    const skuKey = row.product_sku.toLowerCase();
    const nameKey = row.product_name.toLowerCase();
    let g = skuKey ? bySku.get(skuKey) : null;
    if (!g && nameKey) {
      const named = byName.get(nameKey);
      if (named && (!skuKey || !named.skuGiven)) g = named;
    }
    if (!g) {
      g = { name: row.product_name, sku: row.product_sku, skuGiven: !!row.product_sku, rows: [], first: row };
      groups.push(g);
      if (nameKey && !byName.has(nameKey)) byName.set(nameKey, g);
    }
    if (skuKey && !g.skuGiven) { g.sku = row.product_sku; g.skuGiven = true; }
    if (skuKey) bySku.set(skuKey, g);
    g.rows.push(row);
  }

  // Per product checks: same options on every row, no repeated combination
  groups.forEach((g) => {
    const names = g.rows.find((r) => r.options.length)?.options.map((o) => o.name) || [];
    g.optionNames = names;

    // No options on any row: a normal product (a tool box), not a variant product
    if (!names.length) {
      if (g.rows.length === 1) {
        g.simple = true;
        g.sku = g.skuGiven ? g.sku : g.rows[0].sku;
      } else {
        g.rows.forEach((r) => r._errors.push(t('{n} rows of {name} have no options. Fill in the options (like Color or Size) or give each row its own product_name.', { n: g.rows.length, name: g.name || t('this product') })));
      }
      g.bad = g.rows.some((r) => r._errors.length);
      return;
    }

    if (!g.sku) g.sku = _csvMainSkuFor(g.name);
    if (names.length > _CSV_VAR_MAX_OPTIONS) {
      g.rows.forEach((r) => r._errors.push(t('{name} uses {count} options ({list}). A product can have at most {n}.', { name: g.name || t('This product'), count: names.length, list: names.join(', '), n: _CSV_VAR_MAX_OPTIONS })));
      g.bad = true;
      return;
    }
    const lcNames = names.map((n) => n.toLowerCase()).join('|');
    const seen = new Set();
    g.rows.forEach((r) => {
      if (!r.options.length) {
        r._errors.push(t('Fill in the options of this variant ({list})', { list: names.join(', ') }));
        return;
      }
      if (r.options.map((o) => o.name.toLowerCase()).join('|') !== lcNames) {
        r._errors.push(t('Every row of {name} needs the same options ({list})', { name: g.name || t('this product'), list: names.join(', ') }));
        return;
      }
      // Same spelling of the option names on every row (color / Color)
      r.options = r.options.map((o, i) => ({ name: names[i], value: o.value }));
      const combo = r.options.map((o) => o.value.toLowerCase()).join('|');
      if (seen.has(combo)) r._errors.push(t('This option combination is listed twice'));
      seen.add(combo);
    });
    g.bad = g.rows.some((r) => r._errors.length);
  });

  return { groups, rowCount: lines.length - 1 };
}

/** Ask the server which product / variant SKUs of the file already exist. Null when it can't be reached. */
async function _csvFetchExisting(groups) {
  const skus = new Set();
  groups.forEach((g) => {
    if (g.skuGiven) skus.add(g.sku);
    g.rows.forEach((r) => { if (r.sku) skus.add(r.sku); });
  });
  if (!skus.size) return {};
  try {
    const res = await API.importCheckSkus([...skus]);
    return res.status === 200 && res.body?.data && typeof res.body.data === 'object' ? res.body.data : null;
  } catch (_) { return null; }
}

/**
 * Mark products that already exist: an existing main product is updated
 * (matching variants get the new prices, their stock is not changed; new
 * options are added with their stock). Cases the import would refuse are
 * turned into row errors here. Kept in step with electron_app/renderer/js/app.js.
 */
function _csvApplyExisting(groups, found) {
  if (!found) return;
  const lc = (s) => String(s || '').toLowerCase();
  groups.forEach((g) => {
    const ex = found[lc(g.sku)];
    // A normal product (no options): its SKU must be free
    if (g.simple) {
      if (ex) g.rows[0]._errors.push(t('SKU {sku} is already used by {name}', { sku: g.sku, name: ex.name }));
      g.bad = g.rows.some((r) => r._errors.length);
      return;
    }
    if (ex && g.skuGiven) {
      g.existing = ex;
      if (ex.kind === 'variant') {
        g.rows.forEach((r) => r._errors.push(t('{sku} is a variant of another product. Use the main product SKU.', { sku: g.sku })));
      } else if (ex.kind === 'product' && ex.has_stock) {
        g.rows.forEach((r) => r._errors.push(t('{sku} ({name}) already exists and has stock, so it cannot get variants. Use a new main_sku.', { sku: g.sku, name: ex.name })));
      } else if (ex.kind === 'main') {
        const exNames = Object.keys(ex.variants[0]?.options || {}).sort().join('|');
        const ourNames = g.optionNames.map(lc).sort().join('|');
        if (exNames && exNames !== ourNames) {
          const shown = Object.keys(ex.variants[0].options).join(', ');
          g.rows.forEach((r) => r._errors.push(t('{sku} already has the options {list}. Use the same option columns.', { sku: g.sku, list: shown })));
        }
      }
    }
    g.rows.forEach((r) => {
      const match = g.existing?.kind === 'main'
        ? g.existing.variants.find((v) => r.options.length === Object.keys(v.options).length
            && r.options.every((o) => v.options[lc(o.name)] === lc(o.value)))
        : null;
      r.existingVariant = match || null;
      const own = r.sku ? found[lc(r.sku)] : null;
      if (own && !(match && lc(match.sku) === lc(r.sku))) {
        r._errors.push(t('SKU {sku} is already used by {name}', { sku: r.sku, name: own.name }));
      }
    });
    g.bad = g.rows.some((r) => r._errors.length);
  });
}

/** Rows for the import endpoint: each good product's main row, then its variants. */
function _csvBuildVariantPayload(groups) {
  const payloadRows = [];
  groups.filter((g) => !g.bad).forEach((g) => {
    const f = g.first;
    if (g.simple) {
      payloadRows.push({
        _rowNum: f._rowNum,
        name: g.name, sku: g.sku || '',
        unit_price: f.unit_price, cost_price: f.cost_price,
        wholesale_price: f.wholesale_price, stock_quantity: f.stock_quantity,
        category: f.category, brand: f.brand, description: f.description,
      });
      return;
    }
    payloadRows.push({
      _rowNum: f._rowNum, _isMain: true,
      name: g.name, sku: g.sku,
      unit_price: Math.min(...g.rows.map((r) => r.unit_price)),
      cost_price: null, wholesale_price: null, stock_quantity: 0,
      category: f.category, brand: f.brand, description: f.description,
    });
    g.rows.forEach((r) => payloadRows.push({
      _rowNum: r._rowNum,
      name: `${g.name} - ${r.options.map((o) => o.value).join(' / ')}`,
      sku: r.sku,
      unit_price: r.unit_price, cost_price: r.cost_price,
      wholesale_price: r.wholesale_price, stock_quantity: r.stock_quantity,
      parent_sku: g.sku,
      variant_options: r.options.map((o) => `${o.name}=${o.value}`).join(';'),
    }));
  });
  return payloadRows;
}

function _csvSetImportLabel(text, disabled) {
  $('#csv-import-label').textContent = text;
  $('#csv-import-btn').disabled = disabled;
}

function _csvShowVariantPreview(groups, payloadRows, rowCount) {
  _csvValidRows = payloadRows;
  const okGroups  = groups.filter((g) => !g.bad && !g.simple);
  const okSimple  = groups.filter((g) => !g.bad && g.simple).length;
  const okVariant = okGroups.reduce((n, g) => n + g.rows.length, 0);
  const badRows   = groups.reduce((n, g) => n + g.rows.filter((r) => r._errors.length).length, 0);
  const exGroups  = okGroups.filter((g) => g.existing).length;
  const money = (v) => (v === null || v === undefined || isNaN(v)) ? '-' : parseFloat(v).toFixed(2);

  $('#csv-preview-summary').innerHTML = `
    <b>${t('{n} rows found', { n: rowCount })}</b>
    <span class="csv-preview-badge ok"><i class="fa-solid fa-layer-group"></i> ${t('{p} products, {v} variants', { p: okGroups.length, v: okVariant })}</span>
    ${okSimple ? `<span class="csv-preview-badge ok"><i class="fa-solid fa-box"></i> ${t('{n} normal products', { n: okSimple })}</span>` : ''}
    ${exGroups ? `<span class="csv-preview-badge warn"><i class="fa-solid fa-circle-exclamation"></i> ${t('{n} already exist - will be updated', { n: exGroups })}</span>` : ''}
    ${badRows ? `<span class="csv-preview-badge error"><i class="fa-solid fa-triangle-exclamation"></i> ${t('{n} with errors', { n: badRows })}</span>` : ''}
    ${_csvExistingUnchecked ? `<span class="csv-preview-badge warn"><i class="fa-solid fa-wifi"></i> ${t('Could not check for existing products')}</span>` : ''}`;

  $('#csv-preview-thead').innerHTML = `<tr>
    <th>#</th><th>${t('Variant')}</th><th>${t('SKU')}</th><th>${t('Cost')}</th><th>${t('Selling')}</th><th>${t('Wholesale')}</th><th>${t('Stock')}</th><th>${t('Status')}</th>
  </tr>`;

  const html = [];
  groups.forEach((g) => {
    if (g.simple) { html.push(_csvSimpleGroupRows(g, money)); return; }
    const meta = [t('Main SKU {sku}', { sku: g.sku }), g.first.category, g.first.brand].filter(Boolean).map(esc).join(' · ');
    html.push(`<tr class="csv-var-product"><td></td><td colspan="7">
      <i class="fa-solid fa-layer-group" style="color:var(--accent)"></i> ${esc(g.name || '-')}
      <span style="color:var(--text-muted);font-weight:400;font-size:11px;margin-left:6px">${meta}${meta ? ' · ' : ''}${t('{n} variants', { n: g.rows.length })}${g.optionNames.length ? ' · ' + g.optionNames.map(esc).join(' / ') : ''}</span>
    </td></tr>`);
    if (g.existing && !g.bad) {
      const ex = g.existing;
      const msg = ex.kind === 'main'
        ? t('{sku} already exists as "{name}". Variants that are already there get the new prices - their stock is not changed (use Goods Receive to add stock). New variants are added with their stock. The product\'s name, category and brand stay as they are.', { sku: ex.sku, name: ex.name })
        : t('{sku} already exists as "{name}" without variants. It will be turned into a product with these variants.', { sku: ex.sku, name: ex.name });
      html.push(`<tr class="csv-var-notice"><td></td><td colspan="7"><i class="fa-solid fa-circle-exclamation"></i> ${esc(msg)}</td></tr>`);
    }

    // With 2+ options, group the rows under their first option (Red, Blue...)
    const split = g.optionNames.length > 1;
    let lastHead = null;
    g.rows.forEach((r) => {
      const head = split ? (r.options[0]?.value || '') : null;
      if (split && head.toLowerCase() !== (lastHead ?? '').toLowerCase()) {
        lastHead = head;
        const n = g.rows.filter((x) => (x.options[0]?.value || '').toLowerCase() === head.toLowerCase()).length;
        html.push(`<tr class="csv-var-group"><td></td><td colspan="7" class="csv-var-indent"><b>${esc(head || '-')}</b>${t('{n} variants', { n })}</td></tr>`);
      }
      const label = (split ? r.options.slice(1) : r.options).map((o) => o.value).join(' / ') || '-';
      const isErr = r._errors.length > 0;
      const status = isErr
        ? `<span class="csv-row-error-msg"><i class="fa-solid fa-triangle-exclamation"></i> ${esc(r._errors.join('; '))}</span>`
        : g.bad
          ? `<span style="color:var(--text-muted);font-size:11px">${t('Not imported - fix the other rows of this product')}</span>`
          : r.existingVariant
            ? `<span class="csv-var-exists"><i class="fa-solid fa-arrows-rotate"></i> ${r.stock_quantity > 0 ? t('Exists - prices updated, stock not added') : t('Exists - prices updated')}</span>`
            : g.existing
              ? `<span style="color:#10b981;font-size:11px"><i class="fa-solid fa-plus"></i> ${t('New variant')}</span>`
              : `<span style="color:#10b981;font-size:11px"><i class="fa-solid fa-circle-check"></i> ${t('OK')}</span>`;
      html.push(`<tr class="${isErr ? 'csv-row-error' : ''}">
        <td style="color:var(--text-muted)">${r._rowNum}</td>
        <td class="${split ? 'csv-var-indent' : ''}"><strong>${esc(label)}</strong></td>
        <td>${r.sku ? esc(r.sku) : `<span class="csv-var-auto">${t('auto')}</span>`}</td>
        <td>${money(r.cost_price)}</td>
        <td>${money(r.unit_price)}</td>
        <td style="color:#d97706">${money(r.wholesale_price)}</td>
        <td>${r.existingVariant && r.stock_quantity > 0 && !g.bad ? `<s style="color:var(--text-muted)">${r.stock_quantity}</s>` : (r.stock_quantity || 0)}</td>
        <td>${status}</td>
      </tr>`);
    });
  });
  $('#csv-preview-tbody').innerHTML = html.join('');

  const label = !okSimple
    ? t('Import {v} variants of {p} products', { v: okVariant, p: okGroups.length })
    : !okGroups.length
      ? t('Import {n} normal products', { n: okSimple })
      : t('Import {v} variants of {p} products + {n} normal products', { v: okVariant, p: okGroups.length, n: okSimple });
  _csvSetImportLabel(label, !okGroups.length && !okSimple);
  _csvSetStep(2);
}

/** Preview rows of a normal product (a row with no options) in the variant file. */
function _csvSimpleGroupRows(g, money) {
  const r = g.rows[0];
  const isErr = r._errors.length > 0;
  const meta = [g.first.category, g.first.brand].filter(Boolean).map(esc).join(' · ');
  const status = isErr
    ? `<span class="csv-row-error-msg"><i class="fa-solid fa-triangle-exclamation"></i> ${esc(r._errors.join('; '))}</span>`
    : `<span style="color:#10b981;font-size:11px"><i class="fa-solid fa-circle-check"></i> ${t('OK')}</span>`;
  return `<tr class="csv-var-product"><td></td><td colspan="7">
      <i class="fa-solid fa-box" style="color:var(--text-muted)"></i> ${esc(g.name || '-')}
      <span style="color:var(--text-muted);font-weight:400;font-size:11px;margin-left:6px">${meta}${meta ? ' · ' : ''}${t('Normal product - no options')}</span>
    </td></tr>
    <tr class="${isErr ? 'csv-row-error' : ''}">
      <td style="color:var(--text-muted)">${r._rowNum}</td>
      <td style="color:var(--text-muted)">-</td>
      <td>${g.sku ? esc(g.sku) : `<span class="csv-var-auto">${t('auto')}</span>`}</td>
      <td>${money(r.cost_price)}</td>
      <td>${money(r.unit_price)}</td>
      <td style="color:#d97706">${money(r.wholesale_price)}</td>
      <td>${r.stock_quantity || 0}</td>
      <td>${status}</td>
    </tr>`;
}

async function _csvSetMode(mode) {
  _csvMode = mode === 'variant' ? 'variant' : 'simple';
  document.querySelectorAll('#csv-import-modal .csv-type-tab').forEach((b) => {
    const on = b.dataset.csvType === _csvMode;
    b.classList.toggle('active', on);
    b.setAttribute('aria-selected', on ? 'true' : 'false');
  });
  document.querySelectorAll('#csv-step-1 [data-csv-pane]').forEach((el) => {
    el.style.display = el.dataset.csvPane === _csvMode ? '' : 'none';
  });
  _csvSyncSampleBtn();
  if (_csvMode === 'variant' && window.Variants?.loadEnabled) {
    _csvVariantsOn = await window.Variants.loadEnabled(true);
    const off = $('#csv-variant-off');
    if (off && _csvMode === 'variant') off.style.display = _csvVariantsOn ? 'none' : '';
  }
}

function _csvSyncSampleBtn() {
  const onUpload = $('#csv-step-1').style.display !== 'none';
  $('#csv-download-sample').style.display         = onUpload && _csvMode === 'simple'  ? '' : 'none';
  $('#csv-variant-sample-group').style.display   = onUpload && _csvMode === 'variant' ? '' : 'none';
}

function _csvSetStep(n) {
  [1, 2, 3].forEach((i) => {
    const body = $(`#csv-step-${i}`);
    const ind  = $(`#csv-step-ind-${i}`);
    if (body) body.style.display = i === n ? 'flex' : 'none';
    if (ind) { ind.classList.toggle('active', i === n); ind.classList.toggle('done', i < n); }
  });
  _csvSyncSampleBtn();
  $('#csv-back-btn').style.display        = n === 2 ? '' : 'none';
  $('#csv-import-btn').style.display      = n === 2 ? '' : 'none';
  $('#csv-done-btn').style.display        = n === 3 ? '' : 'none';
  $('#csv-import-more-btn').style.display = n === 3 ? '' : 'none';
}

function _csvShowPreview(rows) {
  const valid = rows.filter((r) => !r._errors.length);
  const bad   = rows.filter((r) => r._errors.length);
  _csvValidRows = valid;

  $('#csv-preview-summary').innerHTML = `
    <b>${t('{n} rows found', { n: rows.length })}</b>
    <span class="csv-preview-badge ok"><i class="fa-solid fa-circle-check"></i> ${t('{n} valid', { n: valid.length })}</span>
    ${bad.length ? `<span class="csv-preview-badge error"><i class="fa-solid fa-triangle-exclamation"></i> ${t('{n} with errors', { n: bad.length })}</span>` : ''}
    ${rows.length > 100 ? `<span class="csv-preview-badge warn"><i class="fa-solid fa-eye"></i> ${t('Showing first 100 rows')}</span>` : ''}`;

  const display = rows.slice(0, 100);
  $('#csv-preview-thead').innerHTML = `<tr>
    <th>#</th><th>${t('Name')}</th><th>${t('SKU')}</th><th>${t('Cost')}</th><th>${t('Price')}</th><th>${t('Wholesale')}</th><th>${t('Stock')}</th>
    <th>${t('Category')}</th><th>${t('Brand')}</th><th>${t('Status')}</th>
  </tr>`;
  $('#csv-preview-tbody').innerHTML = display.map((r) => {
    const isErr = r._errors.length > 0;
    const status = isErr
      ? `<span class="csv-row-error-msg"><i class="fa-solid fa-triangle-exclamation"></i> ${esc(r._errors.join('; '))}</span>`
      : `<span style="color:#10b981;font-size:11px"><i class="fa-solid fa-circle-check"></i> ${t('OK')}</span>`;
    return `<tr class="${isErr ? 'csv-row-error' : ''}">
      <td style="color:var(--text-muted)">${r._rowNum}</td>
      <td><strong>${esc(r.name || '—')}</strong></td>
      <td style="color:var(--text-muted)">${esc(r.sku || '—')}</td>
      <td>${r.cost_price != null ? parseFloat(r.cost_price).toFixed(2) : '-'}</td>
      <td>${r.unit_price !== undefined && !isNaN(r.unit_price) ? parseFloat(r.unit_price).toFixed(2) : '—'}</td>
      <td style="color:#d97706">${r.wholesale_price != null ? parseFloat(r.wholesale_price).toFixed(2) : '—'}</td>
      <td>${r.stock_quantity || 0}</td>
      <td>${esc(r.category || '—')}</td>
      <td>${esc(r.brand || '—')}</td>
      <td>${status}</td>
    </tr>`;
  }).join('');

  _csvSetImportLabel(t('Import {n} Products', { n: valid.length }), valid.length === 0);
  _csvSetStep(2);
}

function _csvReset() {
  _csvParsedRows = [];
  _csvValidRows  = [];
  $('#csv-file-input').value = '';
  _csvSetStep(1);
}

function _csvOpenModal() { _csvReset(); _csvSetMode('simple'); openModal('csv-import-modal'); }
function _csvCloseModal() { closeModal('csv-import-modal'); _csvReset(); }

function _csvHandleFile(file) {
  if (!file || !file.name.match(/\.csv$/i)) { showToast(t('Please select a .csv file'), 'error'); return; }
  if (_csvMode === 'variant' && _csvVariantsOn === false) {
    showToast(t('Product variants are turned off. Turn them on in Settings first.'), 'error');
    $('#csv-file-input').value = '';
    return;
  }
  if (_csvChecking) return;
  const reader = new FileReader();
  reader.onload = async (e) => {
    if (_csvMode === 'variant') {
      const res = _csvParseVariantFile(e.target.result);
      $('#csv-file-input').value = '';
      if (res.error) { showToast(res.error, 'error'); return; }
      if (res.rowCount > 500) { showToast(t('CSV has {n} rows. Import up to 500 rows at a time.', { n: res.rowCount }), 'error'); return; }
      // Look up products that already exist, with a spinner in the drop zone
      const txt = $('#csv-dropzone .csv-dropzone-text');
      const txtHtml = txt?.innerHTML;
      _csvChecking = true;
      if (txt) txt.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> ${t('Checking for existing products...')}`;
      const found = await _csvFetchExisting(res.groups);
      _csvChecking = false;
      if (txt) txt.innerHTML = txtHtml;
      _csvExistingUnchecked = found === null;
      _csvApplyExisting(res.groups, found);
      _csvShowVariantPreview(res.groups, _csvBuildVariantPayload(res.groups), res.rowCount);
      return;
    }
    const { rows, error } = _csvParseFile(e.target.result);
    if (error) { showToast(error, 'error'); return; }
    if (rows.length > 500) showToast(t('CSV has {n} rows. Only the first 500 will be imported.', { n: rows.length }), 'error');
    _csvParsedRows = rows.slice(0, 500);
    _csvShowPreview(_csvParsedRows);
  };
  reader.readAsText(file);
}

const _csvDz = $('#csv-dropzone');
if (_csvDz) {
  _csvDz.addEventListener('dragover',  (e) => { e.preventDefault(); _csvDz.classList.add('drag-over'); });
  _csvDz.addEventListener('dragleave', () => _csvDz.classList.remove('drag-over'));
  _csvDz.addEventListener('drop', (e) => {
    e.preventDefault(); _csvDz.classList.remove('drag-over');
    _csvHandleFile(e.dataTransfer.files[0]);
  });
}
$('#csv-file-input')?.addEventListener('change', (e) => _csvHandleFile(e.target.files[0]));
function _csvDownloadSample(content, filename) {
  const blob = new Blob([content], { type: 'text/csv' });
  const url  = URL.createObjectURL(blob);
  const a    = document.createElement('a');
  a.href = url; a.download = filename; a.click();
  URL.revokeObjectURL(url);
}
$('#csv-download-sample')?.addEventListener('click', () => _csvDownloadSample(_CSV_SAMPLE, 'products-sample.csv'));
$('#csv-download-variant-sample')?.addEventListener('click', () => {
  const s = _CSV_VARIANT_SAMPLES[$('#csv-variant-sample-type')?.value] || _CSV_VARIANT_SAMPLES.clothing;
  _csvDownloadSample(s.csv, s.file);
});
document.querySelectorAll('#csv-import-modal .csv-type-tab').forEach((b) =>
  b.addEventListener('click', () => _csvSetMode(b.dataset.csvType)));
$('#csv-back-btn')?.addEventListener('click', _csvReset);
$('#csv-done-btn')?.addEventListener('click', _csvCloseModal);
$('#csv-import-more-btn')?.addEventListener('click', _csvReset);
$('#inv-import-csv-btn')?.addEventListener('click', _csvOpenModal);

$('#csv-import-btn')?.addEventListener('click', async () => {
  if (!_csvValidRows.length) return;
  const btn = $('#csv-import-btn');
  const btnHtml = btn.innerHTML;
  btn.disabled = true;
  btn.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> ${t('Importing…')}`;

  const payload = _csvValidRows.map((r) => ({
    name:             r.name,
    sku:              r.sku || undefined,
    unit_price:       parseFloat(r.unit_price),
    cost_price:       r.cost_price != null ? r.cost_price : undefined,
    wholesale_price:  r.wholesale_price != null ? r.wholesale_price : undefined,
    stock_quantity:   parseFloat(r.stock_quantity) || 0,
    category:         r.category || undefined,
    brand:            r.brand || undefined,
    description:      r.description || undefined,
    // Product variants ("Products with variants" tab only)
    parent_sku:       r.parent_sku || undefined,
    variant_options:  r.variant_options || undefined,
  }));

  const res = await API.importProducts(payload);
  btn.disabled = false;
  btn.innerHTML = btnHtml;

  if (res.status !== 200) { showToast(t(res.body?.message || 'Import failed'), 'error'); return; }

  const { imported, skipped, errors } = res.body;
  $('#csv-result-summary').innerHTML = `
    <div class="csv-result-stat">
      <div class="csv-result-stat-num green">${imported}</div>
      <div class="csv-result-stat-label"><i class="fa-solid fa-circle-check"></i> ${t('Products imported')}</div>
    </div>
    <div class="csv-result-stat">
      <div class="csv-result-stat-num ${skipped > 0 ? 'red' : ''}">${skipped}</div>
      <div class="csv-result-stat-label"><i class="fa-solid fa-triangle-exclamation"></i> ${t('Rows skipped')}</div>
    </div>`;

  // The server numbers rows by their place in the request; show the CSV line
  // instead (one line per message - a product's main row shares its first line).
  const sent = _csvValidRows;
  const seenErr = new Set();
  const shown = (errors || []).map((e) => ({ ...e, row: sent[e.row - 1]?._rowNum ?? e.row }))
    .filter((e) => { const k = `${e.row}|${e.message}`; if (seenErr.has(k)) return false; seenErr.add(k); return true; });
  const errWrap = $('#csv-result-errors');
  if (shown.length) {
    errWrap.style.display = '';
    $('#csv-result-errors-list').innerHTML = shown.map((e) =>
      `<div class="csv-result-error-row"><b>${t('Row {n}', { n: e.row })}${e.name ? ' - ' + esc(e.name) : ''}:</b><span>${esc(e.message)}</span></div>`
    ).join('');
  } else {
    errWrap.style.display = 'none';
  }

  _csvSetStep(3);
  if (imported > 0) loadProducts();
});
// ── End CSV Product Import ─────────────────────────────────────────────

// ══════════════════════════════════════════════════════════════════════════
// CSV CATEGORY IMPORT
// ══════════════════════════════════════════════════════════════════════════
const _CAT_CSV_SAMPLE = `name,description,parent_name\nElectronics,Electronic products,\nMobiles,Mobile phones,Electronics\nLaptops,Laptop computers,Electronics\nClothing,Clothing and apparel,\nFootwear,Shoes and sandals,Clothing\n`;

let _catCsvRows = [], _catCsvValid = [];

function _catCsvSetStep(n) {
  [1, 2, 3].forEach((i) => {
    const body = $(`#cat-csv-step-${i}`);
    const ind  = $(`#cat-csv-ind-${i}`);
    if (body) body.style.display = i === n ? 'flex' : 'none';
    if (ind) { ind.classList.toggle('active', i === n); ind.classList.toggle('done', i < n); }
  });
  $('#cat-csv-download-sample').style.display = n === 1 ? '' : 'none';
  $('#cat-csv-back-btn').style.display        = n === 2 ? '' : 'none';
  $('#cat-csv-import-btn').style.display      = n === 2 ? '' : 'none';
  $('#cat-csv-done-btn').style.display        = n === 3 ? '' : 'none';
  $('#cat-csv-more-btn').style.display        = n === 3 ? '' : 'none';
}

function _catCsvParseFile(text) {
  const lines = text.split(/\r?\n/).filter((l) => l.trim());
  if (!lines.length) return { rows: [], error: t('File is empty') };
  const headers = _csvParseLine(lines[0]).map((h) => h.trim().toLowerCase());
  const nameIdx = headers.indexOf('name');
  if (nameIdx === -1) return { rows: [], error: t('CSV must have a "name" column header') };
  const descIdx   = headers.indexOf('description');
  const parentIdx = headers.indexOf('parent_name');
  const rows = [];
  for (let i = 1; i < lines.length; i++) {
    const cells = _csvParseLine(lines[i]);
    const name  = (cells[nameIdx] || '').trim();
    const row   = {
      _rowNum:     i + 1,
      _errors:     [],
      name,
      description: descIdx   >= 0 ? (cells[descIdx]   || '').trim() || null : null,
      parent_name: parentIdx >= 0 ? (cells[parentIdx] || '').trim() || null : null,
    };
    if (!name) row._errors.push(t('Name is required'));
    rows.push(row);
  }
  return { rows, error: null };
}

function _catCsvShowPreview(rows) {
  const valid = rows.filter((r) => !r._errors.length);
  const bad   = rows.filter((r) => r._errors.length);
  _catCsvValid = valid;

  $('#cat-csv-preview-summary').innerHTML =
    `<b>${t('{n} rows found', { n: rows.length })}</b>
     <span class="csv-preview-badge ok"><i class="fa-solid fa-circle-check"></i> ${t('{n} valid', { n: valid.length })}</span>
     ${bad.length ? `<span class="csv-preview-badge error"><i class="fa-solid fa-triangle-exclamation"></i> ${t('{n} with errors', { n: bad.length })}</span>` : ''}`;

  $('#cat-csv-preview-thead').innerHTML = `<tr><th>#</th><th>${t('Name')}</th><th>${t('Description')}</th><th>${t('Parent')}</th><th>${t('Status')}</th></tr>`;
  $('#cat-csv-preview-tbody').innerHTML = rows.slice(0, 100).map((r) => {
    const isErr  = r._errors.length > 0;
    const status = isErr
      ? `<span class="csv-row-error-msg"><i class="fa-solid fa-triangle-exclamation"></i> ${esc(r._errors.join('; '))}</span>`
      : `<span style="color:#10b981;font-size:11px"><i class="fa-solid fa-circle-check"></i> ${t('OK')}</span>`;
    return `<tr class="${isErr ? 'csv-row-error' : ''}">
      <td style="color:var(--text-muted)">${r._rowNum}</td>
      <td><strong>${esc(r.name || '—')}</strong></td>
      <td style="color:var(--text-muted)">${esc(r.description || '—')}</td>
      <td>${esc(r.parent_name || '—')}</td>
      <td>${status}</td>
    </tr>`;
  }).join('');

  $('#cat-csv-import-count').textContent = valid.length;
  $('#cat-csv-import-btn').disabled      = valid.length === 0;
  _catCsvSetStep(2);
}

function _catCsvReset() {
  _catCsvRows = []; _catCsvValid = [];
  $('#cat-csv-file-input').value = '';
  _catCsvSetStep(1);
}

function _catCsvOpen() { _catCsvReset(); openModal('cat-csv-import-modal'); }
function _catCsvClose() { closeModal('cat-csv-import-modal'); _catCsvReset(); }

function _catCsvHandleFile(file) {
  if (!file || !file.name.match(/\.csv$/i)) { showToast(t('Please select a .csv file'), 'error'); return; }
  const reader = new FileReader();
  reader.onload = (e) => {
    const { rows, error } = _catCsvParseFile(e.target.result);
    if (error) { showToast(error, 'error'); return; }
    _catCsvRows = rows.slice(0, 500);
    _catCsvShowPreview(_catCsvRows);
  };
  reader.readAsText(file);
}

const _catCsvDz = $('#cat-csv-dropzone');
if (_catCsvDz) {
  _catCsvDz.addEventListener('dragover',  (e) => { e.preventDefault(); _catCsvDz.classList.add('drag-over'); });
  _catCsvDz.addEventListener('dragleave', () => _catCsvDz.classList.remove('drag-over'));
  _catCsvDz.addEventListener('drop', (e) => { e.preventDefault(); _catCsvDz.classList.remove('drag-over'); _catCsvHandleFile(e.dataTransfer.files[0]); });
}
$('#cat-csv-file-input')?.addEventListener('change', (e) => _catCsvHandleFile(e.target.files[0]));
$('#cat-csv-back-btn')?.addEventListener('click', _catCsvReset);
$('#cat-csv-done-btn')?.addEventListener('click', _catCsvClose);
$('#cat-csv-more-btn')?.addEventListener('click', _catCsvReset);
$('#cat-import-csv-btn')?.addEventListener('click', _catCsvOpen);
$('#cat-csv-download-sample')?.addEventListener('click', () => {
  const blob = new Blob([_CAT_CSV_SAMPLE], { type: 'text/csv' });
  const url  = URL.createObjectURL(blob);
  const a    = document.createElement('a');
  a.href = url; a.download = 'categories-sample.csv'; a.click();
  URL.revokeObjectURL(url);
});

$('#cat-csv-import-btn')?.addEventListener('click', async () => {
  if (!_catCsvValid.length) return;
  const btn = $('#cat-csv-import-btn');
  btn.disabled = true;
  btn.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> ${t('Importing…')}`;

  // First pass: create parent-less categories; second pass: create children.
  // Build a name→id map from the existing (unpaginated) category list.
  const existRes = await API.categoryParentOpts();
  const nameToId = {};
  (existRes.body?.data || []).forEach((c) => { nameToId[c.name || (c.label || '').trim()] = c.id; });

  let imported = 0, failed = 0;
  const errors = [];

  const sorted = [..._catCsvValid].sort((a, b) => (a.parent_name ? 1 : 0) - (b.parent_name ? 1 : 0));

  for (const row of sorted) {
    const body = { name: row.name, description: row.description || null, is_active: true };
    if (row.parent_name) {
      const pid = nameToId[row.parent_name];
      if (pid) body.parent_id = pid;
      else { errors.push({ name: row.name, message: t('Parent "{name}" not found', { name: row.parent_name }) }); failed++; continue; }
    }
    const res = await API.createProductCategory(body);
    if (res.status === 200 || res.status === 201) {
      imported++;
      nameToId[row.name] = res.body?.data?.id || res.body?.id;
    } else {
      failed++;
      const msg = res.body?.errors ? Object.values(res.body.errors).flat()[0] : (res.body?.message || `Error ${res.status}`);
      errors.push({ name: row.name, message: msg });
    }
  }

  btn.disabled = false;
  btn.innerHTML = `<i class="fa-solid fa-file-import"></i> ${t('Import')} <span id="cat-csv-import-count">${_catCsvValid.length}</span> ${t('Categories')}`;

  $('#cat-csv-result-summary').innerHTML = `
    <div class="csv-result-stat">
      <div class="csv-result-stat-num green">${imported}</div>
      <div class="csv-result-stat-label"><i class="fa-solid fa-circle-check"></i> ${t('Categories imported')}</div>
    </div>
    <div class="csv-result-stat">
      <div class="csv-result-stat-num ${failed > 0 ? 'red' : ''}">${failed}</div>
      <div class="csv-result-stat-label"><i class="fa-solid fa-triangle-exclamation"></i> ${t('Rows failed')}</div>
    </div>`;

  const errWrap = $('#cat-csv-result-errors');
  if (errors.length) {
    errWrap.style.display = '';
    $('#cat-csv-result-errors-list').innerHTML = errors.map((e) =>
      `<div class="csv-result-error-row"><b>${esc(e.name)}:</b><span>${esc(e.message)}</span></div>`
    ).join('');
  } else { errWrap.style.display = 'none'; }

  _catCsvSetStep(3);
  if (imported > 0) { await Promise.all([loadCategories(), loadAllCategories()]); }
});
// ── End CSV Category Import ────────────────────────────────────────────

// ══════════════════════════════════════════════════════════════════════════
// SQL DUMP PRODUCT IMPORT — heuristic MySQL backup parser
// ══════════════════════════════════════════════════════════════════════════
(function () {
  const _dim = {
    step: 1,
    fileText: '',
    tables: {},
    chosenTable: null,
    columnMap: {},
    mapped: [],
    imported: 0,
    failed: 0,
  };

  const PROD_FIELDS = [
    { value: '',                label: t('— Skip —') },
    { value: 'name',            label: t('Product Name *') },
    { value: 'sku',             label: t('SKU / Barcode') },
    { value: 'unit_price',      label: t('Selling Price') },
    { value: 'cost_price',      label: t('Cost Price') },
    { value: 'wholesale_price', label: t('Wholesale Price') },
    { value: 'stock_quantity',  label: t('Stock Qty') },
    { value: 'description',     label: t('Description') },
    { value: 'model_no',        label: t('Model No.') },
    { value: 'size',            label: t('Size') },
  ];

  const COL_HINTS = [
    [/^(product_?)?name$/i,               'name'],
    [/^(product_?)?title$/i,              'name'],
    [/^(item_?)?name$/i,                  'name'],
    [/^(product_?)?sku$/i,                'sku'],
    [/^barcode$/i,                         'sku'],
    [/^code$/i,                            'sku'],
    [/^(selling_?|unit_?|sale_?)?price$/i, 'unit_price'],
    [/^retail_price$/i,                    'unit_price'],
    [/^(cost_?|purchase_?)?price$/i,       'cost_price'],
    [/^wholesale_price$/i,                 'wholesale_price'],
    [/^(stock_?|qty|quantity|on_hand)$/i,  'stock_quantity'],
    [/^(description|details|about)$/i,     'description'],
    [/^model(_no)?$/i,                     'model_no'],
    [/^size$/i,                            'size'],
  ];

  function suggestField(col) {
    for (const [re, field] of COL_HINTS) if (re.test(col)) return field;
    return '';
  }

  function parseDump(sql) {
    const tables = {};

    const createRe = /CREATE TABLE\s+`?(\w+)`?\s*\(([\s\S]*?)\)\s*(?:ENGINE|;)/gi;
    let m;
    while ((m = createRe.exec(sql)) !== null) {
      const tName = m[1];
      const colDefs = m[2];
      const cols = [];
      const colRe = /^\s*`?(\w+)`?\s+(?:int|varchar|text|decimal|float|double|tinyint|bigint|mediumint|smallint|char|longtext|datetime|date|timestamp|json|enum)/gim;
      let cm;
      while ((cm = colRe.exec(colDefs)) !== null) cols.push(cm[1]);
      if (cols.length) tables[tName] = { columns: cols, rows: [] };
    }

    const insertRe = /INSERT INTO\s+`?(\w+)`?\s*(?:\(([^)]+)\))?\s*VALUES\s*([\s\S]*?);/gi;
    while ((m = insertRe.exec(sql)) !== null) {
      const tName = m[1];
      const colList = m[2] ? m[2].split(',').map((c) => c.trim().replace(/`/g, '')) : null;
      const valueBlock = m[3];

      if (!tables[tName]) tables[tName] = { columns: colList || [], rows: [] };
      if (colList && !tables[tName].columns.length) tables[tName].columns = colList;

      for (const raw of splitSqlRows(valueBlock)) {
        tables[tName].rows.push(splitSqlValues(raw));
      }
    }

    return tables;
  }

  // Split "(…),(…)" into row bodies, ignoring parentheses inside quoted strings
  // (e.g. 'Milk (Vanilla) 1L' or 'St.Clair\'S (Black)').
  function splitSqlRows(block) {
    const rows = [];
    let cur = '', depth = 0, inStr = false, esc = false;
    for (let i = 0; i < block.length; i++) {
      const c = block[i];
      if (depth > 0) cur += c;
      if (esc) { esc = false; continue; }
      if (inStr) {
        if (c === '\\') esc = true;
        else if (c === "'") inStr = false;
        continue;
      }
      if (c === "'") { inStr = true; continue; }
      if (c === '(') { if (depth === 0) cur = ''; depth++; continue; }
      if (c === ')' && depth > 0) {
        depth--;
        if (depth === 0) rows.push(cur.slice(0, -1));
      }
    }
    return rows;
  }

  function splitSqlValues(str) {
    const vals = [];
    let cur = '', inStr = false, esc2 = false;
    for (let i = 0; i < str.length; i++) {
      const c = str[i];
      if (esc2) { cur += c; esc2 = false; continue; }
      if (c === '\\') { esc2 = true; continue; }
      if (c === "'" && !inStr) { inStr = true; continue; }
      if (c === "'" && inStr)  { inStr = false; continue; }
      if (c === ',' && !inStr) { vals.push(cur.trim()); cur = ''; continue; }
      cur += c;
    }
    vals.push(cur.trim());
    return vals.map((v) => v === 'NULL' ? '' : v);
  }

  function tableScore(name, { columns }) {
    let s = 0;
    if (/product|item|goods|inventory|stock|merchandise/i.test(name)) s += 10;
    for (const c of columns) {
      if (/^(product_?)?name$/i.test(c)) s += 5;
      if (/price|cost/i.test(c)) s += 3;
      if (/sku|barcode/i.test(c)) s += 3;
      if (/stock|qty|quantity/i.test(c)) s += 2;
    }
    return s;
  }

  const ov  = () => document.getElementById('dump-import-modal');
  const D   = (id) => document.getElementById(id);
  const log = (msg) => {
    const el = D('dim-analyse-log');
    if (el) { el.innerHTML += `<div>• ${esc(msg)}</div>`; el.scrollTop = el.scrollHeight; }
  };
  function tick(ms) { return new Promise((r) => setTimeout(r, ms)); }

  function dimSetStep(n) {
    _dim.step = n;
    for (let i = 1; i <= 5; i++) {
      const s = D(`dim-st-${i}`);
      if (!s) continue;
      s.className = i < n ? 'dim-step done' : i === n ? 'dim-step active' : 'dim-step';
      const p = D(`dim-panel-${i}`);
      if (p) p.style.display = i === n ? '' : 'none';
    }
    D('dim-btn-back').style.display   = n > 1 && n < 5 ? '' : 'none';
    D('dim-btn-next').style.display   = (n === 1 || n === 3) ? '' : 'none';
    D('dim-btn-import').style.display = n === 4 ? '' : 'none';
    D('dim-btn-done').style.display   = n === 5 && (_dim.imported + _dim.failed) >= _dim.mapped.length ? '' : 'none';
    D('dim-btn-next').disabled        = n === 1 && !_dim.fileText;
  }

  function dimOpen() {
    Object.assign(_dim, { step: 1, fileText: '', tables: {}, chosenTable: null, columnMap: {}, mapped: [], imported: 0, failed: 0 });
    D('dim-file-name').style.display = 'none';
    D('dim-alert-1').style.display   = 'none';
    D('dim-analyse-log').innerHTML   = '';
    D('dim-analyse-fill').style.width = '0%';
    dimSetStep(1);
    openModal('dump-import-modal');
  }
  function dimClose() { closeModal('dump-import-modal'); }

  function onFileChosen(file) {
    if (!file) return;
    D('dim-file-name').textContent = `${file.name}  (${(file.size / 1024).toFixed(1)} KB)`;
    D('dim-file-name').style.display = '';
    D('dim-alert-1').style.display = 'none';
    const reader = new FileReader();
    reader.onload = (e) => {
      _dim.fileText = e.target.result;
      D('dim-btn-next').disabled = false;
    };
    reader.readAsText(file);
  }

  async function dimAnalyse() {
    dimSetStep(2);
    D('dim-analyse-fill').style.width = '0%';
    D('dim-analyse-log').innerHTML = '';

    await tick(80);
    log(t('Reading MySQL dump…'));
    D('dim-analyse-fill').style.width = '20%';
    await tick(200);

    _dim.tables = parseDump(_dim.fileText);
    const tNames = Object.keys(_dim.tables);
    log(t('Found {n} table(s): {list}', { n: tNames.length, list: tNames.slice(0, 6).join(', ') + (tNames.length > 6 ? '…' : '') }));
    D('dim-analyse-fill').style.width = '55%';
    await tick(300);

    let best = null, bestScore = -1;
    for (const [name, tbl] of Object.entries(_dim.tables)) {
      const sc = tableScore(name, tbl);
      if (sc > bestScore) { best = name; bestScore = sc; }
    }
    _dim.chosenTable = best;
    if (best) {
      log(t('Selected table: "{name}" ({n} rows)', { name: best, n: _dim.tables[best].rows.length }));
    } else {
      log(t('No obvious product table found — picking largest table.'));
      _dim.chosenTable = tNames.sort((a, b) => _dim.tables[b].rows.length - _dim.tables[a].rows.length)[0];
    }
    D('dim-analyse-fill').style.width = '80%';
    await tick(300);

    const cols = _dim.tables[_dim.chosenTable]?.columns || [];
    _dim.columnMap = {};
    for (const c of cols) {
      const sf = suggestField(c);
      if (sf) _dim.columnMap[c] = sf;
    }
    log(t('Column auto-map: {list}', { list: Object.entries(_dim.columnMap).map(([k, v]) => `${k}→${v}`).join(', ') || t('none detected') }));
    D('dim-analyse-fill').style.width = '100%';
    D('dim-analyse-title').textContent = t('Analysis complete!');
    await tick(400);

    buildMapGrid();
    dimSetStep(3);
  }

  function buildMapGrid() {
    const tbl = _dim.tables[_dim.chosenTable];
    if (!tbl) return;
    D('dim-rows-count').textContent  = tbl.rows.length;
    D('dim-table-name').textContent  = _dim.chosenTable;
    const cols = tbl.columns;
    const grid = D('dim-map-grid');
    grid.innerHTML = cols.map((col) => {
      const suggested = _dim.columnMap[col] || '';
      const opts = PROD_FIELDS.map((f) =>
        `<option value="${f.value}" ${f.value === suggested ? 'selected' : ''}>${esc(f.label)}</option>`
      ).join('');
      return `<div class="dim-map-col-name" title="${esc(col)}">${esc(col)}</div>
        <div class="dim-map-arrow"><i class="fa-solid fa-arrow-right"></i></div>
        <select class="dim-map-select ${suggested ? 'mapped' : ''}" data-col="${esc(col)}">${opts}</select>`;
    }).join('');
    grid.querySelectorAll('select').forEach((sel) => {
      sel.addEventListener('change', () => {
        sel.classList.toggle('mapped', !!sel.value);
        _dim.columnMap[sel.dataset.col] = sel.value;
      });
    });
  }

  function buildPreview() {
    const tbl = _dim.tables[_dim.chosenTable];
    if (!tbl) return false;
    const nameCol = Object.entries(_dim.columnMap).find(([, v]) => v === 'name')?.[0];
    if (!nameCol) {
      D('dim-alert-3').textContent = t('Please map at least the "Product Name" column before continuing.');
      D('dim-alert-3').style.display = '';
      return false;
    }
    D('dim-alert-3').style.display = 'none';

    const colIdx = {};
    tbl.columns.forEach((c, i) => { colIdx[c] = i; });
    _dim.mapped = tbl.rows.map((row) => {
      // unit_price is required by the API — dumps with only names (or blank prices) default to 0
      const prod = { name: '', sku: null, unit_price: 0, cost_price: null, wholesale_price: null, stock_quantity: 0, description: null, model_no: null, size: null };
      for (const [col, field] of Object.entries(_dim.columnMap)) {
        if (!field) continue;
        const val = row[colIdx[col]] ?? '';
        if (field === 'unit_price') {
          prod[field] = parseFloat(val) || 0;
        } else if (field === 'cost_price' || field === 'wholesale_price') {
          prod[field] = parseFloat(val) || null;
        } else if (field === 'stock_quantity') {
          prod[field] = parseInt(val) || 0;
        } else {
          prod[field] = val || null;
        }
      }
      return prod;
    }).filter((p) => p.name);

    const preview = _dim.mapped.slice(0, 10);
    const shownFields = ['name', 'sku', 'unit_price', 'cost_price', 'stock_quantity', 'description'];
    const labels = { name: t('Name'), sku: t('SKU'), unit_price: t('Price'), cost_price: t('Cost'), stock_quantity: t('Stock'), description: t('Description') };

    D('dim-preview-count').textContent = preview.length;
    D('dim-total-count').textContent   = _dim.mapped.length;
    D('dim-preview-thead').innerHTML   = `<tr>${shownFields.map((f) => `<th>${esc(labels[f])}</th>`).join('')}</tr>`;
    D('dim-preview-tbody').innerHTML   = preview.map((p) =>
      `<tr>${shownFields.map((f) => `<td title="${esc(String(p[f] ?? ''))}">${esc(String(p[f] ?? '—').slice(0, 40))}</td>`).join('')}</tr>`
    ).join('');
    return true;
  }

  async function dimImport() {
    dimSetStep(5);
    _dim.imported = 0; _dim.failed = 0;
    const total = _dim.mapped.length;
    const results = [];
    D('dim-import-fill').style.width = '0%';
    D('dim-import-results').style.display = 'none';
    D('dim-btn-done').style.display = 'none';

    for (let i = 0; i < total; i++) {
      const prod = _dim.mapped[i];
      D('dim-import-status').textContent  = t('Importing: {name}', { name: prod.name });
      D('dim-import-counter').textContent = `${i + 1} / ${total}`;
      D('dim-import-fill').style.width    = `${Math.round((i + 1) / total * 100)}%`;

      const body = { ...prod, is_active: true };
      if (body.stock_quantity > 0) {
        body.opening_batches = [{ quantity: body.stock_quantity, cost_price: body.cost_price, selling_price: body.unit_price }];
      }
      const res = await API.createProduct(body);
      if (res.status === 200 || res.status === 201) {
        _dim.imported++;
        results.push(`<span style="color:#10b981">✓</span> ${esc(prod.name)}`);
      } else {
        _dim.failed++;
        const err = res.body?.errors ? Object.values(res.body.errors).flat()[0] : (res.body?.message || `Error ${res.status}`);
        results.push(`<span style="color:#ef4444">✗</span> ${esc(prod.name)} — ${esc(err)}`);
      }
      await tick(30);
    }

    D('dim-import-icon').innerHTML   = `<i class="fa-solid fa-circle-check" style="color:#10b981"></i>`;
    D('dim-import-status').textContent  = t('Done! {imported} imported, {failed} failed.', { imported: _dim.imported, failed: _dim.failed });
    D('dim-import-counter').textContent = '';
    D('dim-import-results').innerHTML   = results.join('<br>');
    D('dim-import-results').style.display = '';
    D('dim-btn-done').style.display = '';

    loadProducts();
  }

  D('inv-dump-import-btn')?.addEventListener('click', dimOpen);
  D('dim-close')?.addEventListener('click', dimClose);

  D('dim-file-input')?.addEventListener('change', (e) => onFileChosen(e.target.files[0]));

  const dz = D('dim-dropzone');
  if (dz) {
    dz.addEventListener('dragover', (e) => { e.preventDefault(); dz.classList.add('drag-over'); });
    dz.addEventListener('dragleave', () => dz.classList.remove('drag-over'));
    dz.addEventListener('drop', (e) => {
      e.preventDefault(); dz.classList.remove('drag-over');
      onFileChosen(e.dataTransfer.files[0]);
    });
    dz.addEventListener('click', (e) => { if (!e.target.closest('label')) D('dim-file-input').click(); });
  }

  D('dim-btn-next')?.addEventListener('click', async () => {
    if (_dim.step === 1) {
      if (!_dim.fileText) { D('dim-alert-1').textContent = t('Please choose a file first.'); D('dim-alert-1').style.display = ''; return; }
      await dimAnalyse();
    } else if (_dim.step === 3) {
      D('dim-map-grid')?.querySelectorAll('select').forEach((s) => { _dim.columnMap[s.dataset.col] = s.value; });
      if (buildPreview()) dimSetStep(4);
    }
  });

  D('dim-btn-import')?.addEventListener('click', async () => {
    D('dim-map-grid')?.querySelectorAll('select').forEach((s) => { _dim.columnMap[s.dataset.col] = s.value; });
    await dimImport();
  });

  D('dim-btn-back')?.addEventListener('click', () => {
    if (_dim.step === 4) { buildMapGrid(); dimSetStep(3); }
    else dimSetStep(1);
  });

  D('dim-btn-done')?.addEventListener('click', dimClose);
})();
// ── End SQL Dump Product Import ──────────────────────────────────────────

// ── Utils ───────────────────────────────────────────────────────────────
function debounce(fn, wait = 300) {
  let t;
  return () => { clearTimeout(t); t = setTimeout(fn, wait); };
}

// ── Init ────────────────────────────────────────────────────────────────
(async () => {
  const settingsRes = await API.settingsGet();
  if (settingsRes.status === 200) posSettings = settingsRes.body?.data || {};
  await Promise.all([loadCategories(), loadAllCategories(), loadBrands(), loadUnits()]);
  loadProducts();
})();
