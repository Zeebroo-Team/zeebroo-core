'use strict';

// Sale Campaigns - an in-page modal dialog, opened by calling
// window.openCampaignsModal() (see the "Sale Campaigns" tile in js/stock.js).
// Same .salm-modal-* shell and .qf-* form pieces as js/coupons.js; the
// product picker and type toggle come from js/discounts.js (.dsc-* rules in
// css/discounts.css) and the campaign-only bits are .scm-* in css/campaigns.css.
// Talks to the same /sale-campaigns endpoints the full desktop app uses.
//
// A campaign is either:
//   storewide  - one % or fixed discount on every product ("Full campaign")
//   individual - a list of products, each with its own % or fixed discount
// It runs between two dates, or "long term" with no end date. When a product
// has both a discount and a live campaign, the server sells at the lower price.
// The campaign image (main app's file manager) is not offered in Lite.
//
// Views swapped inside the dialog body:
//   list - every campaign with its type, discount and period
//   form - new campaign / edit campaign
// A single campaign's detail (its products) is a popup layered on top.
(function () {
  let bodyEl, detailView, detailTitleEl, detailBody, detailFoot, toastEl;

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

  function todayStr() {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
  }

  const STATUS = {
    active:    { label: 'Active',    badge: 'green' },
    scheduled: { label: 'Scheduled', badge: 'blue' },
    expired:   { label: 'Expired',   badge: 'amber' },
    inactive:  { label: 'Inactive',  badge: 'gray' },
  };

  function statusOf(c) {
    if (!c.is_active) return 'inactive';
    if (c.is_currently_active) return 'active';
    if (c.is_expired) return 'expired';
    return 'scheduled';
  }

  function statusBadge(status) {
    const s = STATUS[status] || STATUS.inactive;
    return `<span class="salm-badge ${s.badge}">${t(s.label)}</span>`;
  }

  function offText(type, value) {
    return type === 'percentage'
      ? t('{pct}% OFF', { pct: Number(value) })
      : t('{amount} OFF', { amount: money(value) });
  }

  function discountSummary(c) {
    if (c.mode === 'storewide') {
      if (c.discount_type == null || c.discount_value == null) return t('No discount set');
      return t('{off} on everything', { off: offText(c.discount_type, c.discount_value) });
    }
    const n = c.item_count ?? c.items?.length ?? 0;
    return n === 1 ? t('1 product') : t('{n} products', { n });
  }

  function periodText(c) {
    if (c.is_long_term) return c.starts_at ? t('From {date} · long term', { date: c.starts_at }) : t('Long term');
    if (c.starts_at && c.ends_at) return `${c.starts_at} → ${c.ends_at}`;
    if (c.ends_at) return t('Until {date}', { date: c.ends_at });
    if (c.starts_at) return t('From {date}', { date: c.starts_at });
    return t('No dates set');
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
    closeDetail();
    bodyEl.innerHTML = `
      <div class="salm-toolbar">
        <div class="salm-search"><i class="fa-solid fa-magnifying-glass"></i><input id="scm-search" type="text" placeholder="${t('Search campaigns…')}" value="${esc(state.q)}"></div>
        <select class="salm-select" id="scm-status">
          <option value="">${t('All campaigns')}</option>
          <option value="active" ${state.status === 'active' ? 'selected' : ''}>${t('Active')}</option>
          <option value="inactive" ${state.status === 'inactive' ? 'selected' : ''}>${t('Inactive')}</option>
        </select>
        <button class="salm-icon-btn" id="scm-refresh"><i class="fa-solid fa-arrows-rotate"></i> ${t('Refresh')}</button>
        <span class="salm-count-pill" id="scm-count"></span>
        <button class="salm-btn-primary" id="scm-new" type="button"><i class="fa-solid fa-plus"></i> ${t('New Campaign')}</button>
      </div>
      <div id="scm-list"><div class="salm-loading">${t('Loading campaigns…')}</div></div>`;

    document.getElementById('scm-search').addEventListener('input', debounce((e) => { state.q = e.target.value.trim(); loadList(); }, 300));
    document.getElementById('scm-status').addEventListener('change', (e) => { state.status = e.target.value; loadList(); });
    document.getElementById('scm-refresh').addEventListener('click', loadList);
    document.getElementById('scm-new').addEventListener('click', () => renderForm());
    loadList();
  }

  async function loadList() {
    const wrap = document.getElementById('scm-list');
    if (!wrap) return;
    await loadSettings();
    const res = await API.saleCampaigns(state.q, state.status);
    if (!document.getElementById('scm-list')) return; // view changed while loading
    if (res.status !== 200) {
      wrap.innerHTML = `<div class="salm-empty">${t('Could not load campaigns ({reason}).', { reason: t(res.body?.message) || res.status })}</div>`;
      return;
    }
    state.list = res.body.data || [];
    paintList();
  }

  function paintList() {
    const wrap = document.getElementById('scm-list');
    document.getElementById('scm-count').textContent = state.list.length ? t('{n} campaigns', { n: state.list.length }) : '';

    if (!state.list.length) {
      wrap.innerHTML = `
        <div class="gcm-empty scm-empty">
          <i class="fa-solid fa-bullhorn"></i>
          <div>${state.q || state.status ? t('No campaigns match your search.') : t('No campaigns yet.')}</div>
          ${state.q || state.status ? '' : `<p>${t('Run a sale like "Avurudu Sale" - a discount on everything, or on the products you pick.')}</p>`}
        </div>`;
      return;
    }

    wrap.innerHTML = `
      <div class="salm-table-card"><table class="salm-table">
        <thead><tr><th>${t('Campaign')}</th><th>${t('Type')}</th><th>${t('Discount')}</th><th>${t('Period')}</th><th>${t('Status')}</th></tr></thead>
        <tbody>${state.list.map((c) => `
          <tr data-id="${c.id}">
            <td><strong>${esc(c.name)}</strong>${c.description ? `<div class="scm-sub">${esc(c.description)}</div>` : ''}</td>
            <td>${c.mode === 'storewide' ? t('Full campaign') : t('Selected products')}</td>
            <td><span class="scm-off">${esc(discountSummary(c))}</span></td>
            <td class="salm-muted-cell">${esc(periodText(c))}</td>
            <td>${statusBadge(statusOf(c))}</td>
          </tr>`).join('')}
        </tbody>
      </table></div>`;

    wrap.querySelectorAll('tr[data-id]').forEach((tr) => tr.addEventListener('click', () => openCampaign(Number(tr.dataset.id))));
  }

  // ════════════════════════════════════════════════════════════════════════
  // Form - new campaign or edit an existing one
  // ════════════════════════════════════════════════════════════════════════
  async function renderForm(record = null) {
    closeDetail();
    await loadSettings();
    const title = record ? t('Edit campaign') : t('New Campaign');

    let mode = record?.mode || 'storewide';
    // storewide: the campaign's discount. individual: the optional default new rows start with.
    let swType = (record?.mode === 'storewide' && record.discount_type) || 'percentage';
    let defType = (record?.mode === 'individual' && record.discount_type) || 'percentage';
    const items = (record?.items || []).map((it) => ({
      product_id: it.product_id,
      name: it.product_name,
      price: Number(it.product_price) || 0,
      product_selling_unit_id: it.product_selling_unit_id || null,
      discount_type: it.discount_type,
      discount_value: Number(it.discount_value) || null,
    }));

    bodyEl.innerHTML = `
      <div class="inv-detail-header qf-form-header">
        <button class="inv-back-btn" id="scf-back"><i class="fa-solid fa-arrow-left"></i> ${t('Back')}</button>
        <span class="inv-detail-breadcrumb">${esc(title)}</span>
      </div>

      <div class="qf-card">
        <div class="qf-card-title"><i class="fa-solid fa-bullhorn"></i> ${t('Campaign Details')}</div>
        <div class="qf-grid">
          <label class="qf-field gcf-span2"><span>${t('Campaign name')} *</span>
            <input type="text" id="scf-name" maxlength="191" placeholder="${t('e.g. Avurudu Sale')}" value="${esc(record?.name || '')}">
          </label>
          <div class="qf-field gcf-span2"><span>${t('Campaign type')} *</span>
            <div class="cpf-type dsc-type" id="scf-mode">
              <button type="button" data-mode="storewide"><i class="fa-solid fa-store"></i> ${t('Full campaign')}</button>
              <button type="button" data-mode="individual"><i class="fa-solid fa-list-check"></i> ${t('Selected products')}</button>
            </div>
          </div>
          <label class="qf-field gcf-span2"><span>${t('Description')}</span>
            <textarea id="scf-desc" rows="2" maxlength="2000" placeholder="${t('What is this sale about? (optional)')}">${esc(record?.description || '')}</textarea>
          </label>
          <label class="qf-field"><span>${t('Starts on')}</span>
            <input type="date" id="scf-from" value="${esc(record ? (record.starts_at || '') : todayStr())}">
          </label>
          <label class="qf-field" id="scf-to-wrap"><span>${t('Ends on')} *</span>
            <input type="date" id="scf-to" value="${esc(record?.ends_at || '')}">
          </label>
          <label class="gcf-check"><input type="checkbox" id="scf-long" ${record?.is_long_term ? 'checked' : ''}> ${t('Long term (no end date)')}</label>
          <label class="gcf-check"><input type="checkbox" id="scf-active" ${!record || record.is_active ? 'checked' : ''}> ${t('Active')}</label>
        </div>
      </div>

      <div class="qf-card" id="scf-sw-card">
        <div class="qf-card-title"><i class="fa-solid fa-store"></i> ${t('Discount on everything')}</div>
        <div class="qf-grid">
          <div class="qf-field"><span>${t('Discount type')} *</span>
            <div class="cpf-type dsc-type" id="scf-sw-type">
              <button type="button" data-type="percentage">${t('Percentage %')}</button>
              <button type="button" data-type="flat">${t('Flat amount')}</button>
            </div>
          </div>
          <label class="qf-field"><span id="scf-sw-label">${t('Discount')} *</span>
            <input type="number" id="scf-sw-value" min="0.01" step="0.01" value="${record?.mode === 'storewide' ? (record.discount_value ?? '') : ''}" data-wheel-blur>
          </label>
        </div>
        <div class="dsc-preview"><i class="fa-solid fa-circle-info"></i> ${t('Every product sells at this discount while the campaign runs.')}</div>
      </div>

      <div class="qf-card" id="scf-ind-card">
        <div class="qf-card-title"><i class="fa-solid fa-list-check"></i> ${t('Products in this campaign')} <span class="salm-count-pill" id="scf-items-count"></span></div>
        <div class="qf-grid">
          <div class="qf-field"><span>${t('Default discount')}</span>
            <div class="cpf-type dsc-type" id="scf-def-type">
              <button type="button" data-type="percentage">%</button>
              <button type="button" data-type="flat">${t('Amount')}</button>
            </div>
          </div>
          <label class="qf-field"><span>${t('Default value')}</span>
            <input type="number" id="scf-def-value" min="0.01" step="0.01" placeholder="${t('Optional')}" value="${record?.mode === 'individual' ? (record.discount_value ?? '') : ''}" data-wheel-blur>
          </label>
          <div class="qf-field gcf-span2"><span>${t('Add product')}</span>
            <div class="dsc-pick">
              <div class="dsc-pick-search">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="text" id="scf-product-q" placeholder="${t('Search products to add…')}" autocomplete="off">
              </div>
              <div class="dsc-dd" id="scf-dd"></div>
            </div>
          </div>
        </div>
        <div class="scm-items" id="scf-items"></div>
      </div>

      <div class="qf-actions">
        <button class="salm-btn-ghost" id="scf-cancel" type="button">${t('Cancel')}</button>
        <button class="salm-btn-primary" id="scf-save" type="button"><i class="fa-solid fa-check"></i> ${t('Save Campaign')}</button>
      </div>`;

    const back = () => { renderList(); if (record) openCampaign(record.id); };
    document.getElementById('scf-back').addEventListener('click', back);
    document.getElementById('scf-cancel').addEventListener('click', back);

    // ── Mode ──
    const setMode = (next) => {
      mode = next;
      bodyEl.querySelectorAll('#scf-mode button').forEach((b) => b.classList.toggle('active', b.dataset.mode === mode));
      document.getElementById('scf-sw-card').style.display = mode === 'storewide' ? '' : 'none';
      document.getElementById('scf-ind-card').style.display = mode === 'individual' ? '' : 'none';
    };
    bodyEl.querySelectorAll('#scf-mode button').forEach((b) => b.addEventListener('click', () => setMode(b.dataset.mode)));

    // ── Storewide discount type ──
    const swValue = document.getElementById('scf-sw-value');
    const setSwType = (next) => {
      swType = next;
      bodyEl.querySelectorAll('#scf-sw-type button').forEach((b) => b.classList.toggle('active', b.dataset.type === swType));
      document.getElementById('scf-sw-label').textContent = `${swType === 'percentage' ? t('Discount %') : t('Discount amount')} *`;
      swValue.placeholder = swType === 'percentage' ? '10' : '500';
      if (swType === 'percentage') swValue.max = '100'; else swValue.removeAttribute('max');
    };
    bodyEl.querySelectorAll('#scf-sw-type button').forEach((b) => b.addEventListener('click', () => setSwType(b.dataset.type)));

    // ── Default discount for new rows ──
    const defValue = document.getElementById('scf-def-value');
    const setDefType = (next) => {
      defType = next;
      bodyEl.querySelectorAll('#scf-def-type button').forEach((b) => b.classList.toggle('active', b.dataset.type === defType));
    };
    bodyEl.querySelectorAll('#scf-def-type button').forEach((b) => b.addEventListener('click', () => setDefType(b.dataset.type)));

    // ── Long term hides the end date ──
    const longEl = document.getElementById('scf-long');
    const syncLong = () => {
      document.getElementById('scf-to-wrap').style.display = longEl.checked ? 'none' : '';
      if (longEl.checked) document.getElementById('scf-to').value = '';
    };
    longEl.addEventListener('change', syncLong);

    // ── Product rows ──
    const itemsEl = document.getElementById('scf-items');
    const finalLabel = (it) => {
      const fin = finalPrice(it.price, it.discount_type, it.discount_value);
      if (fin != null) return `→ ${money(fin)}`;
      return it.price ? t('Set a discount') : '';
    };
    const renderItems = () => {
      document.getElementById('scf-items-count').textContent = items.length === 1 ? t('1 product') : t('{n} products', { n: items.length });
      if (!items.length) {
        itemsEl.innerHTML = `<div class="qf-line-empty"><i class="fa-solid fa-box-open"></i> ${t('No products yet - search above to add products.')}</div>`;
        return;
      }
      itemsEl.innerHTML = items.map((it, i) => `
        <div class="scm-item" data-i="${i}">
          <span class="scm-item-idx">${i + 1}</span>
          <span class="scm-item-name" title="${esc(it.name)}">${esc(it.name)}</span>
          <span class="scm-item-price">${it.price ? money(it.price) : ''}</span>
          <div class="cpf-type dsc-type scm-item-type">
            <button type="button" data-type="percentage" class="${it.discount_type === 'percentage' ? 'active' : ''}">%</button>
            <button type="button" data-type="flat" class="${it.discount_type === 'flat' ? 'active' : ''}">${t('Amount')}</button>
          </div>
          <input type="number" class="scm-item-value${it.discount_value ? '' : ' empty'}" min="0.01" step="0.01" placeholder="10" value="${it.discount_value ?? ''}" data-wheel-blur>
          <span class="scm-item-final${finalPrice(it.price, it.discount_type, it.discount_value) == null ? ' empty' : ''}">${esc(finalLabel(it))}</span>
          <button type="button" class="qf-line-remove scm-item-rm" title="${t('Remove')}"><i class="fa-solid fa-xmark"></i></button>
        </div>`).join('');

      itemsEl.querySelectorAll('.scm-item').forEach((row) => {
        const it = items[Number(row.dataset.i)];
        row.querySelectorAll('.scm-item-type button').forEach((b) => b.addEventListener('click', () => { it.discount_type = b.dataset.type; renderItems(); }));
        const inp = row.querySelector('.scm-item-value');
        const fin = row.querySelector('.scm-item-final');
        inp.addEventListener('input', () => {
          const v = parseFloat(inp.value);
          it.discount_value = v > 0 ? v : null;
          inp.classList.toggle('empty', !it.discount_value);
          fin.textContent = finalLabel(it);
          fin.classList.toggle('empty', finalPrice(it.price, it.discount_type, it.discount_value) == null);
        });
        row.querySelector('.scm-item-rm').addEventListener('click', () => { items.splice(Number(row.dataset.i), 1); renderItems(); });
      });
    };

    // ── Product search ──
    const qEl = document.getElementById('scf-product-q');
    const dd = document.getElementById('scf-dd');
    let options = [];
    const addOption = (o) => {
      if (items.some((it) => it.product_id === o.id)) { showToast(t('That product is already in this campaign.'), 'error'); return; }
      const def = parseFloat(defValue.value);
      items.push({
        product_id: o.id,
        name: o.name,
        price: Number(o.selling_price) || 0,
        product_selling_unit_id: null,
        discount_type: def > 0 ? defType : 'percentage',
        discount_value: def > 0 ? def : null,
      });
      qEl.value = '';
      dd.classList.remove('open');
      renderItems();
      qEl.focus();
    };
    const search = debounce(async () => {
      const q = qEl.value.trim();
      if (!q) { dd.classList.remove('open'); return; }
      const res = await API.discountProductOpts(q, true);
      if (qEl.value.trim() !== q) return;
      options = res.status === 200 ? (res.body.data || []) : [];
      dd.innerHTML = options.length
        ? options.map((o, i) => {
          const added = items.some((it) => it.product_id === o.id);
          return `
            <button type="button" class="dsc-dd-row${added ? ' added' : ''}" data-i="${i}">
              <i class="fa-solid ${added ? 'fa-check' : (o.is_main ? 'fa-layer-group' : 'fa-box')}"></i>
              <span class="dsc-dd-name">${esc(o.name)}${o.sku ? ` <small>${esc(o.sku)}</small>` : ''}</span>
              <span class="dsc-dd-price">${money(o.selling_price)}</span>
            </button>`;
        }).join('')
        : `<div class="dsc-dd-empty">${t('No products found.')}</div>`;
      dd.classList.add('open');
      dd.querySelectorAll('.dsc-dd-row').forEach((b) => b.addEventListener('mousedown', (e) => { e.preventDefault(); addOption(options[Number(b.dataset.i)]); }));
    }, 250);
    qEl.addEventListener('input', search);
    qEl.addEventListener('blur', () => setTimeout(() => dd.classList.remove('open'), 150));
    qEl.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' && options.length && dd.classList.contains('open')) { e.preventDefault(); addOption(options[0]); }
    });

    setMode(mode);
    setSwType(swType);
    setDefType(defType);
    syncLong();
    renderItems();

    document.getElementById('scf-save').addEventListener('click', () => submitForm(record, { mode, swType, defType, items }));
    setTimeout(() => document.getElementById('scf-name')?.focus(), 60);
  }

  let saving = false;
  async function submitForm(record, s) {
    if (saving) return;
    const val = (id) => document.getElementById(id)?.value ?? '';
    const name = val('scf-name').trim();
    const longTerm = document.getElementById('scf-long').checked;
    const from = val('scf-from') || null;
    const to = longTerm ? null : (val('scf-to') || null);

    if (!name) { showToast(t('Campaign name is required.'), 'error'); return; }
    if (!longTerm && !to) { showToast(t('Set an "Ends on" date, or tick "Long term".'), 'error'); return; }
    if (from && to && to < from) { showToast(t('"Ends on" must be on or after "Starts on".'), 'error'); return; }

    const payload = {
      name,
      description: val('scf-desc').trim() || null,
      mode: s.mode,
      is_long_term: longTerm,
      starts_at: from,
      ends_at: to,
      is_active: document.getElementById('scf-active').checked,
    };
    // Keep an image the main app set; Lite does not change it.
    if (record?.file_manager_file_id) payload.file_manager_file_id = record.file_manager_file_id;

    if (s.mode === 'storewide') {
      const v = parseFloat(val('scf-sw-value'));
      if (!(v > 0)) { showToast(t('Discount must be greater than 0.'), 'error'); return; }
      if (s.swType === 'percentage' && v > 100) { showToast(t('A percentage discount can be at most 100%.'), 'error'); return; }
      payload.discount_type = s.swType;
      payload.discount_value = v;
    } else {
      if (!s.items.length) { showToast(t('Add at least one product.'), 'error'); return; }
      const missing = s.items.find((it) => !(it.discount_value > 0));
      if (missing) { showToast(t('Set a discount for {name}.', { name: missing.name }), 'error'); return; }
      const tooBig = s.items.find((it) => it.discount_type === 'percentage' && it.discount_value > 100);
      if (tooBig) { showToast(t('A percentage discount can be at most 100%.'), 'error'); return; }
      const def = parseFloat(val('scf-def-value'));
      payload.discount_type = def > 0 ? s.defType : null;
      payload.discount_value = def > 0 ? def : null;
      payload.items = s.items.map((it) => ({
        product_id: it.product_id,
        product_selling_unit_id: it.product_selling_unit_id || null,
        discount_type: it.discount_type,
        discount_value: it.discount_value,
      }));
    }

    const btn = document.getElementById('scf-save');
    saving = true;
    btn.disabled = true;
    const res = record ? await API.updateSaleCampaign(record.id, payload) : await API.createSaleCampaign(payload);
    saving = false;
    if (btn.isConnected) btn.disabled = false;

    if (res.status !== 200 && res.status !== 201) { showToast(firstError(res, 'Could not save campaign.'), 'error'); return; }
    showToast(t(res.body?.message || 'Saved.'), 'success');
    renderList();
    openCampaign(res.body.data.id);
  }

  // ════════════════════════════════════════════════════════════════════════
  // Campaign detail popup
  // ════════════════════════════════════════════════════════════════════════
  async function openCampaign(id) {
    openDetail({ title: t('Loading…'), bodyHtml: `<div class="salm-loading">${t('Loading…')}</div>` });
    await loadSettings();
    const res = await API.saleCampaign(id);
    if (res.status !== 200) {
      openDetail({ title: t('Campaign'), bodyHtml: `<div class="salm-empty">${firstError(res, 'Could not load campaign.')}</div>` });
      return;
    }
    const c = res.body.data;
    const status = statusOf(c);
    const items = c.items || [];

    const bodyHtml = `
      <div class="gcm-hero scm-hero${status === 'active' ? '' : ' off'}">
        <div class="gcm-hero-top"><span>${c.mode === 'storewide' ? t('Full campaign') : t('Selected products')}</span>${statusBadge(status)}</div>
        <div class="gcm-hero-label">${t('Discount')}</div>
        <div class="gcm-hero-bal">${esc(discountSummary(c))}</div>
        <div class="gcm-hero-foot"><span>${esc(periodText(c))}</span></div>
      </div>
      ${c.description ? `<div class="salm-view-row"><span>${t('Description')}</span><span>${esc(c.description)}</span></div>` : ''}
      ${c.mode === 'individual' && c.discount_value != null ? `<div class="salm-view-row"><span>${t('Default discount')}</span><span>${esc(offText(c.discount_type, c.discount_value))}</span></div>` : ''}
      ${c.mode === 'individual' ? `
        <div class="salm-section-label">${t('Products in this campaign')}</div>
        <div class="salm-item-list scm-detail-items">
          ${items.map((it) => {
            const fin = finalPrice(it.product_price, it.discount_type, it.discount_value);
            return `
            <div class="salm-item-row">
              <div>
                <div class="salm-item-name">${esc(it.product_name)}</div>
                <div class="salm-item-meta">${esc(offText(it.discount_type, it.discount_value))}</div>
              </div>
              <div class="scm-detail-price">${it.product_price ? `<s>${money(it.product_price)}</s>` : ''} ${fin != null ? `<strong>${money(fin)}</strong>` : ''}</div>
            </div>`;
          }).join('') || `<div class="salm-item-row"><span class="salm-item-meta">${t('No products added.')}</span></div>`}
        </div>` : ''}`;

    const footHtml = `
      <button class="salm-btn-ghost danger" id="scd-delete" type="button"><i class="fa-solid fa-trash"></i> ${t('Delete')}</button>
      <button class="salm-btn-primary" id="scd-edit" type="button"><i class="fa-solid fa-pen"></i> ${t('Edit')}</button>`;

    openDetail({ title: c.name, bodyHtml, footHtml });
    document.getElementById('scd-edit').addEventListener('click', () => renderForm(c));
    let deleting = false;
    document.getElementById('scd-delete').addEventListener('click', async () => {
      if (deleting) return;
      deleting = true;
      const ok = await zeebrooConfirm(t('Delete campaign "{name}"?', { name: c.name }), { okText: t('Delete'), tone: 'danger' });
      if (!ok) { deleting = false; return; }
      const del = await API.deleteSaleCampaign(c.id);
      deleting = false;
      if (del.status !== 200) { showToast(firstError(del, 'Could not delete campaign.'), 'error'); return; }
      showToast(t('Campaign deleted.'), 'success');
      renderList();
    });
  }

  function openDetail({ title, bodyHtml, footHtml }) {
    detailTitleEl.textContent = title;
    detailBody.innerHTML = bodyHtml;
    detailFoot.innerHTML = footHtml || '';
    detailView.classList.add('open');
  }

  function closeDetail() {
    detailView?.classList.remove('open');
  }

  // ── Dialog shell: build the DOM, wire close handlers, show it ───────────
  function openCampaignsModal() {
    if (document.getElementById('scm-modal-backdrop')) return;

    const returnFocusTo = document.activeElement;

    const el = document.createElement('div');
    el.className = 'salm-modal-backdrop';
    el.id = 'scm-modal-backdrop';
    el.setAttribute('role', 'dialog');
    el.setAttribute('aria-modal', 'true');
    el.setAttribute('aria-labelledby', 'scm-modal-title');
    el.innerHTML = `
      <div class="salm-modal-card salm-modal-card--wide">
        <div class="salm-modal-head">
          <span class="salm-modal-head-icon scm-head-icon"><i class="fa-solid fa-bullhorn"></i></span>
          <div class="salm-modal-head-text">
            <h2 id="scm-modal-title">${t('Sale Campaigns')}</h2>
            <p>${t('Run a store-wide sale, or discount the products you pick, between two dates.')}</p>
          </div>
          <button class="salm-modal-close" type="button" aria-label="${t('Close')}"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div class="salm-modal-body"><div id="scm-body"></div></div>

        <div class="salm-detail-popup" id="scm-detail-view">
          <div class="salm-detail-popup-card" role="dialog" aria-labelledby="scm-detail-title">
            <div class="salm-detail-popup-head">
              <span class="salm-detail-popup-title" id="scm-detail-title"></span>
              <button class="salm-modal-close" id="scm-detail-back" type="button" aria-label="${t('Close')}"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <div id="scm-detail-body" class="gcm-detail-body"></div>
            <div class="salm-detail-foot" id="scm-detail-foot"></div>
          </div>
        </div>
      </div>
      <div class="salm-toast" id="scm-toast"></div>`;
    document.body.appendChild(el);

    bodyEl = document.getElementById('scm-body');
    detailView = document.getElementById('scm-detail-view');
    detailTitleEl = document.getElementById('scm-detail-title');
    detailBody = document.getElementById('scm-detail-body');
    detailFoot = document.getElementById('scm-detail-foot');
    toastEl = document.getElementById('scm-toast');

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
      if (detailView.classList.contains('open')) { closeDetail(); return; }
      if (document.getElementById('scf-back')) { renderList(); return; } // form open: back to the list first
      close();
    }

    el.querySelector('.salm-modal-close').addEventListener('click', close);
    el.addEventListener('mousedown', (e) => { if (e.target === el) close(); });
    document.addEventListener('keydown', onKey, true);
    document.getElementById('scm-detail-back').addEventListener('click', closeDetail);
    detailView.addEventListener('mousedown', (e) => { if (e.target === detailView) closeDetail(); });

    state.q = ''; state.status = '';
    requestAnimationFrame(() => el.classList.add('open'));
    renderList();
  }

  window.openCampaignsModal = openCampaignsModal;
})();
