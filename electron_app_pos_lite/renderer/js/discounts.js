'use strict';

// Product Discounts - an in-page modal dialog, opened by calling
// window.openDiscountsModal() (see the "Discounts" tile in js/stock.js).
// Same .salm-modal-* shell and .qf-* form pieces as js/coupons.js, plus the
// .dsc-* rules in css/discounts.css. Talks to the same /discounts endpoints
// the full desktop app uses (Modules/Pos/routes/api.php).
//
// A discount lowers one product's price (or one selling unit's price) by a %
// or a fixed amount, optionally between two dates. A discount on a main
// product ("Polo (all variants)") applies to every variant. The till already
// sells at the discounted price: product cards carry `discounted_sell_price`,
// and the server picks the best of any discount or live sale campaign.
//
// Views swapped inside the dialog body:
//   list - every discount with its product, price before/after and status
//   form - new discount / edit discount (delete lives in the edit form)
(function () {
  let bodyEl, toastEl;

  let posSettings = {};
  let settingsLoaded = false;

  const state = { q: '', status: '', list: [] };

  // ── Small shared helpers (same as js/coupons.js) ────────────────────────
  function esc(s) {
    return (s ?? '').toString().replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  }

  function money(n) {
    const amount = (Number(n) || 0).toFixed(2);
    const currency = (posSettings.currency || 'LKR').toUpperCase();
    return posSettings.currency_position === 'before' ? `${currency} ${amount}` : `${amount} ${currency}`;
  }

  function debounce(fn, ms) {
    let timer;
    return (...args) => { clearTimeout(timer); timer = setTimeout(() => fn(...args), ms); };
  }

  function showToast(message, type = '') {
    toastEl.textContent = message;
    toastEl.className = `salm-toast show ${type}`;
    clearTimeout(showToast._t);
    showToast._t = setTimeout(() => { toastEl.className = 'salm-toast'; }, 3000);
  }

  function firstError(res, fallback) {
    const errors = res.body?.errors;
    const first = errors ? Object.values(errors)[0]?.[0] : null;
    return t(first || res.body?.message || fallback);
  }

  async function loadSettings() {
    if (settingsLoaded) return;
    const res = await API.settingsGet();
    if (res.status === 200) posSettings = res.body?.data || {};
    settingsLoaded = true;
  }

  // Local YYYY-MM-DD (toISOString would give the UTC date).
  function todayStr() {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
  }

  // The server only knows on/off; scheduled and expired come from the dates.
  function statusOf(d) {
    if (!d.is_active) return 'inactive';
    if (d.is_currently_active) return 'active';
    const today = todayStr();
    if (d.ends_at && d.ends_at < today) return 'expired';
    return 'scheduled';
  }

  const STATUS = {
    active:    { label: 'Active',    badge: 'green' },
    scheduled: { label: 'Scheduled', badge: 'blue' },
    expired:   { label: 'Expired',   badge: 'amber' },
    inactive:  { label: 'Inactive',  badge: 'gray' },
  };

  function statusBadge(status) {
    const s = STATUS[status] || STATUS.inactive;
    return `<span class="salm-badge ${s.badge}">${t(s.label)}</span>`;
  }

  function periodText(d) {
    if (d.starts_at && d.ends_at) return `${d.starts_at} → ${d.ends_at}`;
    if (d.ends_at) return t('Until {date}', { date: d.ends_at });
    if (d.starts_at) return t('From {date} · no end date', { date: d.starts_at });
    return t('No end date');
  }

  function offText(type, value) {
    return type === 'percentage'
      ? t('{pct}% OFF', { pct: Number(value) })
      : t('{amount} OFF', { amount: money(value) });
  }

  function finalPrice(price, type, value) {
    const p = Number(price) || 0;
    const v = Number(value) || 0;
    if (!p || !v) return null;
    return Math.max(0, type === 'percentage' ? p - (p * v) / 100 : p - v);
  }

  // ════════════════════════════════════════════════════════════════════════
  // List view
  // ════════════════════════════════════════════════════════════════════════
  function renderList() {
    bodyEl.innerHTML = `
      <div class="salm-toolbar">
        <div class="salm-search"><i class="fa-solid fa-magnifying-glass"></i><input id="dsc-search" type="text" placeholder="${t('Search by name or product…')}" value="${esc(state.q)}"></div>
        <select class="salm-select" id="dsc-status">
          <option value="">${t('All discounts')}</option>
          <option value="active" ${state.status === 'active' ? 'selected' : ''}>${t('Active')}</option>
          <option value="inactive" ${state.status === 'inactive' ? 'selected' : ''}>${t('Inactive')}</option>
        </select>
        <button class="salm-icon-btn" id="dsc-refresh"><i class="fa-solid fa-arrows-rotate"></i> ${t('Refresh')}</button>
        <span class="salm-count-pill" id="dsc-count"></span>
        <button class="salm-btn-primary" id="dsc-new" type="button"><i class="fa-solid fa-plus"></i> ${t('New Discount')}</button>
      </div>
      <div id="dsc-list"><div class="salm-loading">${t('Loading discounts…')}</div></div>`;

    document.getElementById('dsc-search').addEventListener('input', debounce((e) => { state.q = e.target.value.trim(); loadList(); }, 300));
    document.getElementById('dsc-status').addEventListener('change', (e) => { state.status = e.target.value; loadList(); });
    document.getElementById('dsc-refresh').addEventListener('click', loadList);
    document.getElementById('dsc-new').addEventListener('click', () => renderForm());
    loadList();
  }

  async function loadList() {
    const wrap = document.getElementById('dsc-list');
    if (!wrap) return;
    await loadSettings();
    const res = await API.discounts(state.q, state.status);
    if (!document.getElementById('dsc-list')) return; // view changed while loading
    if (res.status !== 200) {
      wrap.innerHTML = `<div class="salm-empty">${t('Could not load discounts ({reason}).', { reason: t(res.body?.message) || res.status })}</div>`;
      return;
    }
    state.list = res.body.data || [];
    paintList();
  }

  function paintList() {
    const wrap = document.getElementById('dsc-list');
    document.getElementById('dsc-count').textContent = state.list.length ? t('{n} discounts', { n: state.list.length }) : '';

    if (!state.list.length) {
      wrap.innerHTML = `
        <div class="gcm-empty dsc-empty">
          <i class="fa-solid fa-tag"></i>
          <div>${state.q || state.status ? t('No discounts match your search.') : t('No discounts yet.')}</div>
          ${state.q || state.status ? '' : `<p>${t('Take a % or a fixed amount off a product. The till sells it at the lower price while the discount is on.')}</p>`}
        </div>`;
      return;
    }

    wrap.innerHTML = `
      <div class="salm-table-card"><table class="salm-table">
        <thead><tr><th>${t('Discount')}</th><th>${t('Product')}</th><th>${t('Off')}</th><th>${t('Price')}</th><th>${t('Period')}</th><th>${t('Status')}</th></tr></thead>
        <tbody>${state.list.map((d) => `
          <tr data-id="${d.id}">
            <td><strong>${esc(d.name)}</strong></td>
            <td>${esc(d.product_name)}${d.selling_unit_label ? ` <small class="gcm-muted">· ${esc(d.selling_unit_label)}</small>` : ''}</td>
            <td><span class="dsc-off">${esc(offText(d.discount_type, d.discount_value))}</span></td>
            <td class="dsc-price-cell">${d.original_price ? `<s>${money(d.original_price)}</s> <strong>${money(d.final_price)}</strong>` : '-'}</td>
            <td class="salm-muted-cell">${esc(periodText(d))}</td>
            <td>${statusBadge(statusOf(d))}</td>
          </tr>`).join('')}
        </tbody>
      </table></div>`;

    wrap.querySelectorAll('tr[data-id]').forEach((tr) => tr.addEventListener('click', () => {
      const rec = state.list.find((x) => x.id === Number(tr.dataset.id));
      if (rec) renderForm(rec);
    }));
  }

  // ════════════════════════════════════════════════════════════════════════
  // Form - new discount or edit an existing one
  // ════════════════════════════════════════════════════════════════════════
  async function renderForm(record = null) {
    await loadSettings();
    const title = record ? t('Edit discount') : t('New Discount');
    let type = record?.discount_type || 'percentage';
    // The picked product: { id, name, price, is_main, units: [{id,label,selling_price}] }
    let product = record ? {
      id: record.product_id,
      name: record.product_name,
      price: record.original_price,
      is_main: /\(all variants\)$/.test(record.product_name || ''),
      units: [],
    } : null;
    let unitId = record?.product_selling_unit_id || null;

    bodyEl.innerHTML = `
      <div class="inv-detail-header qf-form-header">
        <button class="inv-back-btn" id="dsf-back"><i class="fa-solid fa-arrow-left"></i> ${t('Back')}</button>
        <span class="inv-detail-breadcrumb">${esc(title)}</span>
      </div>

      <div class="qf-card">
        <div class="qf-card-title"><i class="fa-solid fa-tag"></i> ${t('Discount Details')}</div>
        <div class="qf-grid">
          <label class="qf-field gcf-span2"><span>${t('Discount name')} *</span>
            <input type="text" id="dsf-name" maxlength="191" placeholder="${t('e.g. Weekend deal')}" value="${esc(record?.name || '')}">
          </label>
          <div class="qf-field gcf-span2"><span>${t('Product')} *</span>
            <div class="dsc-pick" id="dsf-pick">
              <div class="dsc-pick-chosen" id="dsf-chosen" style="display:none"></div>
              <div class="dsc-pick-search" id="dsf-search-wrap">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="text" id="dsf-product-q" placeholder="${t('Search products…')}" autocomplete="off">
              </div>
              <div class="dsc-dd" id="dsf-dd"></div>
            </div>
          </div>
          <label class="qf-field gcf-span2" id="dsf-unit-wrap" style="display:none"><span>${t('Selling unit')}</span>
            <select id="dsf-unit"></select>
          </label>
          <div class="qf-field"><span>${t('Discount type')} *</span>
            <div class="cpf-type dsc-type">
              <button type="button" data-type="percentage">${t('Percentage %')}</button>
              <button type="button" data-type="flat">${t('Flat amount')}</button>
            </div>
          </div>
          <label class="qf-field"><span id="dsf-value-label">${t('Discount')} *</span>
            <input type="number" id="dsf-value" min="0.01" step="0.01" value="${record?.discount_value ?? ''}" data-wheel-blur>
          </label>
          <label class="qf-field"><span>${t('Starts on')}</span>
            <input type="date" id="dsf-from" value="${esc(record ? (record.starts_at || '') : todayStr())}">
          </label>
          <label class="qf-field"><span>${t('Ends on')}</span>
            <input type="date" id="dsf-to" value="${esc(record?.ends_at || '')}">
          </label>
          <label class="gcf-check gcf-span2"><input type="checkbox" id="dsf-active" ${!record || record.is_active ? 'checked' : ''}> ${t('Active')}</label>
        </div>
        <div class="dsc-preview" id="dsf-preview"></div>
      </div>

      <div class="qf-actions">
        ${record ? `<button class="salm-btn-ghost danger" id="dsf-delete" type="button" style="margin-right:auto"><i class="fa-solid fa-trash"></i> ${t('Delete')}</button>` : ''}
        <button class="salm-btn-ghost" id="dsf-cancel" type="button">${t('Cancel')}</button>
        <button class="salm-btn-primary" id="dsf-save" type="button"><i class="fa-solid fa-check"></i> ${t('Save Discount')}</button>
      </div>`;

    document.getElementById('dsf-back').addEventListener('click', renderList);
    document.getElementById('dsf-cancel').addEventListener('click', renderList);

    const valueEl = document.getElementById('dsf-value');
    const previewEl = document.getElementById('dsf-preview');
    const unitWrap = document.getElementById('dsf-unit-wrap');
    const unitSel = document.getElementById('dsf-unit');

    // Price the discount applies to: the chosen unit's, else the base price.
    const basePrice = () => {
      if (!product) return 0;
      const u = unitId ? product.units.find((x) => x.id === unitId) : null;
      return u ? u.selling_price : product.price;
    };

    const syncPreview = () => {
      const v = parseFloat(valueEl.value);
      const price = basePrice();
      const fin = finalPrice(price, type, v);
      if (!product) { previewEl.innerHTML = `<i class="fa-solid fa-circle-info"></i> ${t('Pick a product to see the new price.')}`; return; }
      if (fin == null) { previewEl.innerHTML = `<i class="fa-solid fa-circle-info"></i> ${t('Price now')}: <strong>${money(price)}</strong>`; return; }
      previewEl.innerHTML = `<i class="fa-solid fa-tag"></i> <s>${money(price)}</s> → <strong>${money(fin)}</strong>
        ${product.is_main ? `<span class="dsc-preview-note">${t('Applies to every variant\'s own price.')}</span>` : ''}`;
    };

    const setType = (next) => {
      type = next;
      bodyEl.querySelectorAll('.dsc-type button').forEach((b) => b.classList.toggle('active', b.dataset.type === type));
      document.getElementById('dsf-value-label').textContent = `${type === 'percentage' ? t('Discount %') : t('Discount amount')} *`;
      valueEl.placeholder = type === 'percentage' ? '10' : '500';
      if (type === 'percentage') valueEl.max = '100'; else valueEl.removeAttribute('max');
      syncPreview();
    };
    bodyEl.querySelectorAll('.dsc-type button').forEach((b) => b.addEventListener('click', () => setType(b.dataset.type)));
    valueEl.addEventListener('input', syncPreview);

    const renderUnits = () => {
      const units = product && !product.is_main ? product.units : [];
      unitWrap.style.display = units.length ? '' : 'none';
      if (!units.length) { unitId = null; return; }
      unitSel.innerHTML = `<option value="">${t('Base unit')} (${money(product.price)})</option>` +
        units.map((u) => `<option value="${u.id}" ${u.id === unitId ? 'selected' : ''}>${esc(u.label)} (${money(u.selling_price)})</option>`).join('');
    };
    unitSel.addEventListener('change', () => { unitId = unitSel.value ? Number(unitSel.value) : null; syncPreview(); });

    // ── Product picker ──
    const chosenEl = document.getElementById('dsf-chosen');
    const searchWrap = document.getElementById('dsf-search-wrap');
    const qEl = document.getElementById('dsf-product-q');
    const dd = document.getElementById('dsf-dd');
    let options = [];

    const showChosen = () => {
      chosenEl.style.display = product ? '' : 'none';
      searchWrap.style.display = product ? 'none' : '';
      if (product) {
        chosenEl.innerHTML = `
          <i class="fa-solid ${product.is_main ? 'fa-layer-group' : 'fa-box'}"></i>
          <span class="dsc-pick-name">${esc(product.name)}</span>
          <span class="dsc-pick-price">${money(product.price)}</span>
          <button type="button" class="dsc-pick-change" id="dsf-change">${t('Change')}</button>`;
        document.getElementById('dsf-change').addEventListener('click', () => {
          product = null; unitId = null;
          renderUnits(); showChosen(); syncPreview();
          qEl.value = ''; qEl.focus();
        });
      }
    };

    const pick = (o) => {
      product = { id: o.id, name: o.name, price: Number(o.selling_price) || 0, is_main: !!o.is_main, units: (o.selling_units || []).map((u) => ({ id: u.id, label: u.label, selling_price: Number(u.selling_price) || 0 })) };
      unitId = null;
      dd.classList.remove('open');
      renderUnits(); showChosen(); syncPreview();
      valueEl.focus();
    };

    const search = debounce(async () => {
      const q = qEl.value.trim();
      if (!q) { dd.classList.remove('open'); return; }
      const res = await API.discountProductOpts(q, true);
      if (qEl.value.trim() !== q) return; // a newer search is on its way
      options = res.status === 200 ? (res.body.data || []) : [];
      dd.innerHTML = options.length
        ? options.map((o, i) => `
            <button type="button" class="dsc-dd-row" data-i="${i}">
              <i class="fa-solid ${o.is_main ? 'fa-layer-group' : 'fa-box'}"></i>
              <span class="dsc-dd-name">${esc(o.name)}${o.sku ? ` <small>${esc(o.sku)}</small>` : ''}</span>
              <span class="dsc-dd-price">${money(o.selling_price)}</span>
            </button>`).join('')
        : `<div class="dsc-dd-empty">${t('No products found.')}</div>`;
      dd.classList.add('open');
      dd.querySelectorAll('.dsc-dd-row').forEach((b) => b.addEventListener('mousedown', (e) => { e.preventDefault(); pick(options[Number(b.dataset.i)]); }));
    }, 250);
    qEl.addEventListener('input', search);
    qEl.addEventListener('blur', () => setTimeout(() => dd.classList.remove('open'), 150));
    qEl.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' && options.length && dd.classList.contains('open')) { e.preventDefault(); pick(options[0]); }
    });

    // Editing: fetch the product's selling units so the unit list can show.
    if (record && product) {
      const plain = (product.name || '').replace(/\s*\(all variants\)$/, '');
      const res = await API.discountProductOpts(plain, true);
      const match = res.status === 200 ? (res.body.data || []).find((o) => o.id === product.id) : null;
      if (match) {
        product.units = (match.selling_units || []).map((u) => ({ id: u.id, label: u.label, selling_price: Number(u.selling_price) || 0 }));
        product.price = Number(match.selling_price) || product.price;
        product.is_main = !!match.is_main;
      }
      if (!document.getElementById('dsf-unit')) return; // view changed while loading
    }

    renderUnits();
    showChosen();
    setType(type);

    if (record) {
      document.getElementById('dsf-delete').addEventListener('click', async () => {
        if (!await zeebrooConfirm(t('Delete discount "{name}"?', { name: record.name }), { okText: t('Delete'), tone: 'danger' })) return;
        const del = await API.deleteDiscount(record.id);
        if (del.status !== 200) { showToast(firstError(del, 'Could not delete discount.'), 'error'); return; }
        showToast(t('Discount deleted.'), 'success');
        renderList();
      });
    }

    document.getElementById('dsf-save').addEventListener('click', () => submitForm(record, type, product, unitId));
    setTimeout(() => document.getElementById('dsf-name')?.focus(), 60);
  }

  let saving = false;
  async function submitForm(record, type, product, unitId) {
    if (saving) return;
    const val = (id) => document.getElementById(id)?.value ?? '';
    const name = val('dsf-name').trim();
    const value = parseFloat(val('dsf-value'));
    const from = val('dsf-from') || null;
    const to = val('dsf-to') || null;

    if (!name) { showToast(t('Discount name is required.'), 'error'); return; }
    if (!product) { showToast(t('Pick a product.'), 'error'); return; }
    if (!(value > 0)) { showToast(t('Discount must be greater than 0.'), 'error'); return; }
    if (type === 'percentage' && value > 100) { showToast(t('A percentage discount can be at most 100%.'), 'error'); return; }
    if (from && to && to < from) { showToast(t('"Ends on" must be on or after "Starts on".'), 'error'); return; }

    const payload = {
      name,
      product_id: product.id,
      product_selling_unit_id: unitId || null,
      discount_type: type,
      discount_value: value,
      starts_at: from,
      ends_at: to,
      is_active: document.getElementById('dsf-active').checked,
    };

    const btn = document.getElementById('dsf-save');
    saving = true;
    btn.disabled = true;
    const res = record ? await API.updateDiscount(record.id, payload) : await API.createDiscount(payload);
    saving = false;
    if (btn.isConnected) btn.disabled = false;

    if (res.status !== 200 && res.status !== 201) { showToast(firstError(res, 'Could not save discount.'), 'error'); return; }
    showToast(t(res.body?.message || 'Saved.'), 'success');
    renderList();
  }

  // ── Dialog shell: build the DOM, wire close handlers, show it ───────────
  function openDiscountsModal() {
    if (document.getElementById('dsc-modal-backdrop')) return;

    const returnFocusTo = document.activeElement;

    const el = document.createElement('div');
    el.className = 'salm-modal-backdrop';
    el.id = 'dsc-modal-backdrop';
    el.setAttribute('role', 'dialog');
    el.setAttribute('aria-modal', 'true');
    el.setAttribute('aria-labelledby', 'dsc-modal-title');
    el.innerHTML = `
      <div class="salm-modal-card salm-modal-card--wide">
        <div class="salm-modal-head">
          <span class="salm-modal-head-icon dsc-head-icon"><i class="fa-solid fa-tag"></i></span>
          <div class="salm-modal-head-text">
            <h2 id="dsc-modal-title">${t('Discounts')}</h2>
            <p>${t('Take a % or a fixed amount off a product, for a set time or until you turn it off.')}</p>
          </div>
          <button class="salm-modal-close" type="button" aria-label="${t('Close')}"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div class="salm-modal-body"><div id="dsc-body"></div></div>
      </div>
      <div class="salm-toast" id="dsc-toast"></div>`;
    document.body.appendChild(el);

    bodyEl = document.getElementById('dsc-body');
    toastEl = document.getElementById('dsc-toast');

    function close() {
      document.removeEventListener('keydown', onKey, true);
      el.classList.remove('open');
      setTimeout(() => el.remove(), 200);
      if (returnFocusTo && returnFocusTo.focus) returnFocusTo.focus();
    }

    function onKey(e) {
      if (e.key !== 'Escape') return;
      if (document.querySelector('.zc-backdrop.open, .zc-overlay.open')) return; // let a confirm dialog handle it
      e.preventDefault();
      e.stopPropagation();
      if (document.getElementById('dsf-back')) { renderList(); return; } // form open: back to the list first
      close();
    }

    el.querySelector('.salm-modal-close').addEventListener('click', close);
    el.addEventListener('mousedown', (e) => { if (e.target === el) close(); });
    document.addEventListener('keydown', onKey, true);

    state.q = ''; state.status = '';
    requestAnimationFrame(() => el.classList.add('open'));
    renderList();
  }

  window.openDiscountsModal = openDiscountsModal;
})();
