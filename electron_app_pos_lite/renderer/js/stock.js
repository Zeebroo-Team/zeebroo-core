'use strict';

// Stock — an in-page modal dialog, opened by calling window.openStockModal()
// (see the dashboard's "Stock" tile in js/dashboard.js). Mirrors js/sales.js
// exactly: builds its own DOM on open and tears it down on close, reuses the
// same .salm-* / .qf-* CSS classes from css/sales.css (they were written
// generically, not "sales"-specific), and talks to the same Laravel POS API
// (Modules/Pos/routes/api.php, prefix /api/v1/pos) via js/api.js.
//
// Inside the dialog: a card-grid home (Purchase Orders / Goods Receive /
// Cheques / Stock Transfer) and each section's own list — see
// #stk-home-view / #stk-section-view below. A single record's detail
// (#stk-detail-view) is a popup layered on top of whichever is active.
(function () {
  let cardEl, homeView, sectionView, detailView;
  let sectionTitleEl, sectionDescEl, sectionBody;
  let detailTitleEl, detailBody, detailFoot;
  let toastEl;
  let closeModal = null;

  let posSettings = {};
  let settingsLoaded = false;

  const SECTIONS = [
    { key: 'purchase-orders', icon: 'fa-file-invoice', title: 'Purchase Orders', desc: 'Create and track supplier purchase orders.', accent: '#2563eb' },
    { key: 'goods-receive', icon: 'fa-dolly', title: 'Goods Receive', desc: 'Record incoming stock and supplier payments.', accent: '#059669' },
    { key: 'cheques', icon: 'fa-money-check-dollar', title: 'Cheques', desc: 'Track supplier cheque payments and due dates.', accent: '#d97706' },
    { key: 'stock-transfers', icon: 'fa-right-left', title: 'Stock Transfer', desc: 'Move stock between branches.', accent: '#7c3aed' },
    { key: 'stock-audits', icon: 'fa-clipboard-check', title: 'Stock Audit', desc: 'Count what is on the shelf and correct the stock.', accent: '#0891b2' },
    // Lives in its own dialog (js/giftcards.js) — this tile hands off to it.
    { key: 'giftcards', icon: 'fa-gift', title: 'Gift Cards', desc: 'Create gift cards, track balances, and usage.', accent: '#db2777', modal: 'openGiftCardsModal' },
    { key: 'coupons', icon: 'fa-ticket', title: 'Coupons', desc: 'Create discount coupons with one shared code.', accent: '#0d9488', modal: 'openCouponsModal' },
    { key: 'discounts', icon: 'fa-tag', title: 'Discounts', desc: 'Set a % or fixed discount on a product, with start and end dates.', accent: '#ea580c', modal: 'openDiscountsModal' },
    { key: 'campaigns', icon: 'fa-bullhorn', title: 'Sale Campaigns', desc: 'Run a store-wide sale or discount chosen products.', accent: '#7c3aed', modal: 'openCampaignsModal' },
  ];

  // ── Small shared helpers (same as js/sales.js) ──────────────────────────
  function esc(s) {
    return (s ?? '').toString().replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  }

  function rgb(hex) {
    const n = parseInt(hex.slice(1), 16);
    return [(n >> 16) & 255, (n >> 8) & 255, n & 255];
  }
  function glow(hex, alpha) { const [r, g, b] = rgb(hex); return `rgba(${r}, ${g}, ${b}, ${alpha})`; }
  function lighten(hex, amount) {
    const [r, g, b] = rgb(hex).map((c) => Math.round(c + (255 - c) * amount));
    return `rgb(${r}, ${g}, ${b})`;
  }

  function money(n) {
    const amount = (Number(n) || 0).toFixed(2);
    const currency = (posSettings.currency || 'LKR').toUpperCase();
    return posSettings.currency_position === 'before' ? `${currency} ${amount}` : `${amount} ${currency}`;
  }

  function fmtDate(dateStr) {
    if (!dateStr) return '—';
    const d = new Date(dateStr);
    if (isNaN(d.getTime())) return '—';
    return d.toLocaleDateString(i18n.locale, { month: 'short', day: 'numeric', year: 'numeric' });
  }

  // Fills a <select> with this business's branches and defaults it to the
  // given branch (e.g. a PO's own branch) or, failing that, the currently
  // active branch picked in the top navbar switcher.
  async function populateBranchSelect(selectEl, presetBranchId) {
    if (!selectEl) return;
    const res = await API.branches();
    const branches = res.status === 200 ? (res.body.data || []) : [];
    if (branches.length) {
      selectEl.insertAdjacentHTML('beforeend', branches.map((b) => `<option value="${b.id}">${esc(b.name)}</option>`).join(''));
    }
    let branchId = presetBranchId || null;
    if (!branchId) {
      try {
        const cfg = await window.electronAPI.getConfig();
        branchId = cfg.branch_id || null;
      } catch (_) { /* no active branch configured */ }
    }
    if (branchId && branches.some((b) => b.id === branchId)) {
      selectEl.value = String(branchId);
    }
  }

  function fmtDateTime(iso) {
    if (!iso) return '—';
    const d = new Date(iso);
    if (isNaN(d.getTime())) return '—';
    return d.toLocaleString(i18n.locale, { month: 'short', day: 'numeric', year: 'numeric', hour: '2-digit', minute: '2-digit' });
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

  const BADGE_CLASS = {
    completed: 'green', accepted: 'green', active: 'green', returned: 'green', received: 'green', approved: 'green', paid_full: 'green', cleared: 'green',
    void: 'red', rejected: 'red', cancelled: 'red', overdue: 'red',
    sent: 'blue', trial: 'blue', ordered: 'blue', in_transit: 'blue',
    draft: 'gray', paused: 'gray', pending: 'gray', no_amount: 'gray',
    expired: 'amber', partially_received: 'amber', paid_partial: 'amber', due: 'amber',
  };
  function badgeClass(status) { return BADGE_CLASS[status] || 'gray'; }

  // Some relations (`transferredBy`, `receivedBy`, `cancelledBy`) share a
  // snake-cased key with a plain `*_id`/`*_by` column on StockTransfer; when
  // Eloquent serializes both, the loaded relation object wins in the JSON.
  // Guard so a still-raw id doesn't get treated as a name.
  function personName(v) { return v && typeof v === 'object' ? (v.name || null) : null; }

  function renderPagination(el, meta, onPage) {
    if (!meta || meta.last_page <= 1) { el.innerHTML = ''; return; }
    el.innerHTML = `
      <button type="button" data-page="${meta.current_page - 1}" ${meta.current_page <= 1 ? 'disabled' : ''}><i class="fa-solid fa-chevron-left"></i></button>
      <span>${t('Page {p} of {n}', { p: meta.current_page, n: meta.last_page })}</span>
      <button type="button" data-page="${meta.current_page + 1}" ${meta.current_page >= meta.last_page ? 'disabled' : ''}><i class="fa-solid fa-chevron-right"></i></button>`;
    el.querySelectorAll('button[data-page]').forEach((b) => b.addEventListener('click', () => onPage(Number(b.dataset.page))));
  }

  async function loadSettings() {
    if (settingsLoaded) return;
    const res = await API.settingsGet();
    if (res.status === 200) posSettings = res.body?.data || {};
    settingsLoaded = true;
  }

  // ── View switching (home ↔ section list) ────────────────────────────────
  function showView(name) {
    homeView.style.display = name === 'home' ? '' : 'none';
    sectionView.style.display = name === 'section' ? '' : 'none';
    cardEl.classList.toggle('salm-modal-card--wide', name === 'section');
    window.scrollTo(0, 0);
  }

  function goHome() {
    closeDetail();
    document.getElementById('stk-grid').innerHTML = SECTIONS.map((s) => `
      <button class="salm-tile" data-key="${s.key}" style="--tile-accent:${s.accent};--tile-accent-2:${lighten(s.accent, 0.35)};--tile-glow:${glow(s.accent, 0.25)}">
        <div class="salm-tile-icon"><i class="fa-solid ${s.icon}"></i></div>
        <div class="salm-tile-title">${t(s.title)}</div>
        <p class="salm-tile-desc">${t(s.desc)}</p>
        <span class="salm-tile-open">${t('Open')} <i class="fa-solid fa-arrow-right"></i></span>
      </button>`).join('');

    document.querySelectorAll('#stk-grid .salm-tile').forEach((el) => {
      el.addEventListener('click', () => openSection(el.dataset.key));
    });

    showView('home');
  }

  const VIEWS = {
    'purchase-orders': renderPurchaseOrders,
    'goods-receive': renderGoodsReceive,
    cheques: renderCheques,
    'stock-transfers': renderStockTransfers,
    'stock-audits': renderStockAudits,
  };

  function openSection(key) {
    closeDetail();
    const meta = SECTIONS.find((s) => s.key === key);
    if (meta.modal) {
      if (closeModal) closeModal();
      window[meta.modal]();
      return;
    }
    sectionTitleEl.textContent = t(meta.title);
    sectionDescEl.textContent = t(meta.desc);
    VIEWS[key]();
    showView('section');
  }

  function openDetail({ title, bodyHtml, footHtml }) {
    detailTitleEl.textContent = title;
    detailBody.innerHTML = bodyHtml;
    detailFoot.innerHTML = footHtml || '';
    detailView.classList.add('open');
  }

  function closeDetail() {
    detailView.classList.remove('open');
  }

  // ── Shared: payment fields block (used by GRN creation + Record Payment) ─
  function paymentFieldsHtml(prefix) {
    return `
      <div class="qf-card">
        <div class="qf-card-title"><i class="fa-solid fa-credit-card"></i> ${t('Payment')}</div>
        <div class="qf-grid">
          <label class="qf-field"><span>${t('Payment Method')}</span>
            <select id="${prefix}-method">
              <option value="cash">${t('Cash')}</option>
              <option value="credit">${t('Credit')}</option>
              <option value="cheque">${t('Cheque')}</option>
            </select>
          </label>
          <label class="qf-field" id="${prefix}-option-wrap"><span>${t('Amount')}</span>
            <select id="${prefix}-option">
              <option value="full">${t('Pay in full')}</option>
              <option value="partial">${t('Partial payment')}</option>
            </select>
          </label>
          <label class="qf-field" id="${prefix}-payamt-wrap" style="display:none"><span>${t('Pay Amount')}</span>
            <input type="number" id="${prefix}-payamt" min="0" step="0.01">
          </label>
          <label class="qf-field" id="${prefix}-account-wrap"><span>${t('Deduct From Account')}</span>
            <select id="${prefix}-account"><option value="">${t('— Select account —')}</option></select>
          </label>
          <label class="qf-field" id="${prefix}-terms-wrap" style="display:none"><span>${t('Credit Terms (days)')}</span>
            <input type="number" id="${prefix}-terms" min="1" step="1" value="30">
          </label>
          <label class="qf-field" id="${prefix}-chequedate-wrap" style="display:none"><span>${t('Cheque Due Date')}</span>
            <input type="date" id="${prefix}-chequedate">
          </label>
          <label class="qf-field"><span>${t('Payment Reference')}</span>
            <input type="text" id="${prefix}-ref" placeholder="${t('Optional reference / cheque no.')}">
          </label>
        </div>
      </div>`;
  }

  function wirePaymentFields(prefix) {
    const methodSel = document.getElementById(`${prefix}-method`);
    const optionSel = document.getElementById(`${prefix}-option`);
    // The business's Settings > Accounts "Default Pay From" decides whether a
    // cash GRN payment needs an account or is logged as a plain business
    // expense — there's no per-transaction override. Cheques always need a
    // real account regardless of that setting.
    function sync() {
      const method = methodSel.value;
      const option = optionSel.value;
      const needsAccount = method === 'cheque' || (posSettings.grn_payment_source || 'account') !== 'expense';
      document.getElementById(`${prefix}-terms-wrap`).style.display = method === 'credit' ? '' : 'none';
      document.getElementById(`${prefix}-chequedate-wrap`).style.display = method === 'cheque' ? '' : 'none';
      document.getElementById(`${prefix}-option-wrap`).style.display = method === 'credit' ? 'none' : '';
      document.getElementById(`${prefix}-account-wrap`).style.display = (method === 'credit' || !needsAccount) ? 'none' : '';
      document.getElementById(`${prefix}-payamt-wrap`).style.display = (method !== 'credit' && option === 'partial') ? '' : 'none';
    }
    methodSel.addEventListener('change', sync);
    optionSel.addEventListener('change', sync);
    sync();
    API.accounts().then((res) => {
      if (res.status !== 200) return;
      const sel = document.getElementById(`${prefix}-account`);
      if (sel) sel.insertAdjacentHTML('beforeend', (res.body.data || []).map((a) => `<option value="${a.id}">${esc(a.account_name)}${a.bank_name ? ' · ' + esc(a.bank_name) : ''}</option>`).join(''));
    });
  }

  function readPaymentFields(prefix) {
    const method = document.getElementById(`${prefix}-method`).value;
    const payload = {
      payment_method: method,
      payment_reference: document.getElementById(`${prefix}-ref`).value.trim() || null,
    };
    if (method === 'credit') {
      payload.payment_terms_days = parseInt(document.getElementById(`${prefix}-terms`).value, 10) || 30;
    } else {
      const option = document.getElementById(`${prefix}-option`).value;
      const needsAccount = document.getElementById(`${prefix}-account-wrap`).style.display !== 'none';
      const accountVal = document.getElementById(`${prefix}-account`).value;
      payload.payment_option = option;
      payload.deduct_account_id = needsAccount && accountVal ? Number(accountVal) : null;
      if (option === 'partial') payload.pay_amount = parseFloat(document.getElementById(`${prefix}-payamt`).value) || 0;
      if (method === 'cheque') payload.cheque_due_date = document.getElementById(`${prefix}-chequedate`).value || null;
    }
    return payload;
  }

  // ── Shared: product picker (mirrors js/sales.js's Quotation "Add Product"
  // dialog, generalised with a callback instead of a hard-coded target list)
  function openProductPicker(onPick) {
    if (document.getElementById('stk-picker-backdrop')) return;

    const el = document.createElement('div');
    el.className = 'qf-picker-backdrop';
    el.id = 'stk-picker-backdrop';
    el.setAttribute('role', 'dialog');
    el.setAttribute('aria-modal', 'true');
    el.innerHTML = `
      <div class="qf-picker-card">
        <div class="qf-picker-head">
          <span class="qf-picker-head-icon"><i class="fa-solid fa-box"></i></span>
          <span class="qf-picker-title">${t('Add Product')}</span>
          <button class="salm-modal-close" id="stk-picker-close" type="button" aria-label="${t('Close')}"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div class="qf-picker-search"><i class="fa-solid fa-magnifying-glass"></i><input type="text" id="stk-picker-input" placeholder="${t('Search products…')}"></div>
        <div class="qf-picker-list" id="stk-picker-list"><div class="salm-loading">${t('Loading…')}</div></div>
        <div class="qf-picker-foot"><button class="salm-btn-ghost" id="stk-picker-cancel" type="button">${t('Cancel')}</button></div>
      </div>`;
    document.body.appendChild(el);

    function close() { el.remove(); }
    document.getElementById('stk-picker-close').addEventListener('click', close);
    document.getElementById('stk-picker-cancel').addEventListener('click', close);
    el.addEventListener('mousedown', (e) => { if (e.target === el) close(); });

    let lastResults = [];
    async function search(q) {
      const listEl = document.getElementById('stk-picker-list');
      listEl.innerHTML = `<div class="salm-loading">${t('Loading…')}</div>`;
      const res = await API.products(q);
      if (res.status !== 200) { listEl.innerHTML = `<div class="salm-empty">${t('Could not load products.')}</div>`; return; }
      lastResults = res.body.data || [];
      if (!lastResults.length) { listEl.innerHTML = `<div class="salm-empty">${t('No products found.')}</div>`; return; }

      listEl.innerHTML = lastResults.map((p) => {
        const outOfStock = Number(p.stock_quantity) <= 0;
        const stockBadge = outOfStock
          ? `<span class="qf-picker-badge red">${t('Out of stock')}</span>`
          : `<span class="qf-picker-badge green">${t('{n} in stock', { n: Math.floor(p.stock_quantity) })}</span>`;
        const thumb = p.image_url ? `<img src="${p.image_url}" alt="">` : '<i class="fa-solid fa-box"></i>';
        return `
          <div class="qf-picker-row" data-id="${p.id}">
            <div class="qf-picker-thumb">${thumb}</div>
            <div class="qf-picker-info">
              <div class="qf-picker-name">${esc(p.name)}</div>
              <div class="qf-picker-sub">${p.sku ? esc(p.sku) + ' · ' : ''}${stockBadge}</div>
            </div>
            <div class="qf-picker-price">${money(p.unit_sell_price)}</div>
          </div>`;
      }).join('');

      listEl.querySelectorAll('.qf-picker-row').forEach((row) => {
        row.addEventListener('click', () => {
          const p = lastResults.find((x) => String(x.id) === row.dataset.id);
          if (!p) return;
          onPick(p);
          close();
        });
      });
    }

    const input = document.getElementById('stk-picker-input');
    let debounceTimer;
    input.addEventListener('input', () => { clearTimeout(debounceTimer); debounceTimer = setTimeout(() => search(input.value.trim()), 300); });
    search('');
    setTimeout(() => input.focus(), 30);
  }

  // ── Shared: "New X" chooser popup (used by Goods Receive: From PO / Direct)
  function openChoicePopup(title, choices) {
    if (document.getElementById('stk-choice-backdrop')) return;
    const el = document.createElement('div');
    el.className = 'qf-picker-backdrop';
    el.id = 'stk-choice-backdrop';
    el.innerHTML = `
      <div class="qf-picker-card" style="max-width:420px">
        <div class="qf-picker-head">
          <span class="qf-picker-head-icon"><i class="fa-solid fa-dolly"></i></span>
          <span class="qf-picker-title">${esc(title)}</span>
          <button class="salm-modal-close" id="stk-choice-close" type="button" aria-label="${t('Close')}"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div style="padding:6px 18px 18px;display:flex;flex-direction:column;gap:10px;">
          ${choices.map((c, i) => `
            <button type="button" class="salm-tile" data-i="${i}" style="width:100%;min-height:auto;flex-direction:row;text-align:left;gap:12px;padding:14px 16px;--tile-accent:${c.accent || '#2563eb'};--tile-accent-2:${lighten(c.accent || '#2563eb', 0.35)};--tile-glow:${glow(c.accent || '#2563eb', 0.25)}">
              <div class="salm-tile-icon" style="flex-shrink:0"><i class="fa-solid ${c.icon}"></i></div>
              <div style="text-align:left">
                <div class="salm-tile-title">${esc(c.label)}</div>
                <p class="salm-tile-desc" style="margin:2px 0 0">${esc(c.desc || '')}</p>
              </div>
            </button>`).join('')}
        </div>
      </div>`;
    document.body.appendChild(el);
    function close() { el.remove(); }
    document.getElementById('stk-choice-close').addEventListener('click', close);
    el.addEventListener('mousedown', (e) => { if (e.target === el) close(); });
    el.querySelectorAll('button[data-i]').forEach((btn) => {
      btn.addEventListener('click', () => { close(); choices[Number(btn.dataset.i)].onSelect(); });
    });
  }

  // ════════════════════════════════════════════════════════════════════════
  // Purchase Orders
  // ════════════════════════════════════════════════════════════════════════
  function renderPurchaseOrders() {
    sectionBody.innerHTML = `
      <div class="salm-toolbar">
        <div class="salm-search"><i class="fa-solid fa-magnifying-glass"></i><input id="po-search" type="text" placeholder="${t('Search PO #, supplier…')}"></div>
        <select class="salm-select" id="po-status">
          <option value="all">${t('All statuses')}</option>
          <option value="draft">${t('Draft')}</option>
          <option value="ordered">${t('Ordered')}</option>
          <option value="partially_received">${t('Partially Received')}</option>
          <option value="received">${t('Received')}</option>
          <option value="cancelled">${t('Cancelled')}</option>
        </select>
        <button class="salm-icon-btn" id="po-refresh"><i class="fa-solid fa-arrows-rotate"></i> ${t('Refresh')}</button>
        <button class="salm-btn-primary" id="po-new-btn" type="button"><i class="fa-solid fa-plus"></i> ${t('New Purchase Order')}</button>
        <span class="salm-count-pill" id="po-count"></span>
      </div>
      <div class="salm-table-card"><table class="salm-table">
        <thead><tr><th>${t('PO #')}</th><th>${t('Supplier')}</th><th>${t('Purchase Date')}</th><th>${t('Expected Delivery')}</th><th>${t('Items')}</th><th>${t('Status')}</th><th style="text-align:right">${t('Total')}</th><th></th></tr></thead>
        <tbody id="po-rows"><tr><td colspan="8" class="salm-loading">${t('Loading…')}</td></tr></tbody>
      </table></div>`;

    document.getElementById('po-search').addEventListener('input', debounce(loadPurchaseOrders, 300));
    document.getElementById('po-status').addEventListener('change', loadPurchaseOrders);
    document.getElementById('po-refresh').addEventListener('click', loadPurchaseOrders);
    document.getElementById('po-new-btn').addEventListener('click', renderPurchaseOrderForm);
    loadPurchaseOrders();
  }

  async function loadPurchaseOrders() {
    document.getElementById('po-rows').innerHTML = `<tr><td colspan="8" class="salm-loading">${t('Loading…')}</td></tr>`;
    await loadSettings();
    const status = document.getElementById('po-status').value;
    const res = await API.purchaseOrders({ q: document.getElementById('po-search').value.trim(), status: status === 'all' ? '' : status });
    if (res.status !== 200) {
      document.getElementById('po-rows').innerHTML = `<tr><td colspan="8" class="salm-empty">${t('Could not load purchase orders ({reason}).', { reason: t(res.body?.message) || res.status })}</td></tr>`;
      return;
    }
    const list = res.body.data || [];
    document.getElementById('po-count').textContent = list.length ? t(list.length === 1 ? '{n} purchase order' : '{n} purchase orders', { n: list.length }) : t('No purchase orders');

    const rowsEl = document.getElementById('po-rows');
    if (!list.length) {
      rowsEl.innerHTML = `<tr><td colspan="8" class="salm-empty">${t('No purchase orders found.')}</td></tr>`;
      return;
    }
    rowsEl.innerHTML = list.map((p) => `
      <tr data-id="${p.id}">
        <td class="salm-ref"><i class="fa-solid fa-file-invoice"></i>${esc(p.po_number)}</td>
        <td class="salm-muted-cell">${esc(p.supplier_name) || '—'}</td>
        <td class="salm-muted-cell">${fmtDate(p.purchase_date)}</td>
        <td class="salm-muted-cell">${fmtDate(p.expected_delivery_date)}</td>
        <td class="salm-muted-cell">${p.items_count ?? 0}</td>
        <td><span class="salm-badge ${badgeClass(p.status)}">${esc(p.status_label || p.status)}</span></td>
        <td class="salm-amt-cell">${money(p.total)}</td>
        <td><div class="salm-row-actions"><button data-view title="${t('View')}"><i class="fa-solid fa-eye"></i></button></div></td>
      </tr>`).join('');
    rowsEl.querySelectorAll('tr[data-id]').forEach((tr) => tr.addEventListener('click', () => openPurchaseOrderDetail(Number(tr.dataset.id))));
  }

  async function openPurchaseOrderDetail(id) {
    openDetail({ title: t('Loading…'), bodyHtml: `<div class="salm-loading">${t('Loading…')}</div>` });
    const res = await API.purchaseOrder(id);
    if (res.status !== 200) {
      openDetail({ title: t('Purchase Order'), bodyHtml: `<div class="salm-empty">${t('Could not load purchase order ({reason}).', { reason: t(res.body?.message) || res.status })}</div>` });
      return;
    }
    const p = res.body.data;

    const itemsHtml = (p.items || []).map((it) => `
      <div class="salm-item-row">
        <div><div class="salm-item-name">${esc(it.product_name)}</div><div class="salm-item-meta">${it.quantity} × ${money(it.unit_cost)}</div></div>
        <div class="salm-item-total">${money(it.line_total)}</div>
      </div>`).join('') || `<div class="salm-item-row"><span class="salm-item-meta">${t('No items.')}</span></div>`;

    const bodyHtml = `
      <div class="salm-view-row"><span>${t('Status')}</span><span><span class="salm-badge ${badgeClass(p.status)}">${esc(p.status_label || p.status)}</span></span></div>
      <div class="salm-view-row"><span>${t('Supplier')}</span><span>${esc(p.supplier_name) || '—'}</span></div>
      <div class="salm-view-row"><span>${t('Purchase date')}</span><span>${fmtDate(p.purchase_date)}</span></div>
      <div class="salm-view-row"><span>${t('Expected delivery')}</span><span>${fmtDate(p.expected_delivery_date)}</span></div>
      ${p.notes ? `<div class="salm-view-row"><span>${t('Notes')}</span><span>${esc(p.notes)}</span></div>` : ''}
      <div class="salm-section-label">${t('Items')}</div>
      <div class="salm-item-list">${itemsHtml}</div>
      <div class="salm-totals">
        <div class="salm-view-row"><span>${t('Subtotal')}</span><span>${money(p.subtotal)}</span></div>
        <div class="salm-view-row grand"><span>${t('Total')}</span><span>${money(p.total)}</span></div>
      </div>`;

    const actions = [`<button class="salm-btn-ghost" id="po-print-btn" type="button"><i class="fa-solid fa-print"></i> ${t('Print')}</button>`];
    if (p.status === 'draft') {
      actions.push(`<button class="salm-btn-ghost danger" id="po-cancel-btn" type="button"><i class="fa-solid fa-ban"></i> ${t('Cancel')}</button>`);
      actions.push(`<button class="salm-btn-primary" id="po-place-btn" type="button"><i class="fa-solid fa-paper-plane"></i> ${t('Place Order')}</button>`);
    } else if (p.status === 'ordered' || p.status === 'partially_received') {
      actions.push(`<button class="salm-btn-ghost danger" id="po-cancel-btn" type="button"><i class="fa-solid fa-ban"></i> ${t('Cancel')}</button>`);
    }

    openDetail({ title: p.po_number, bodyHtml, footHtml: actions.join('') });

    document.getElementById('po-print-btn')?.addEventListener('click', (e) => window.DocPrint.withButton(e.currentTarget, () => window.DocPrint.purchaseOrder(p), showToast));

    document.getElementById('po-place-btn')?.addEventListener('click', async () => {
      const res2 = await API.placePurchaseOrder(id);
      if (res2.status !== 200) { showToast(t(res2.body?.message || 'Could not place order.'), 'error'); return; }
      closeDetail();
      showToast(t('{label} has been placed.', { label: p.po_number }), 'success');
      loadPurchaseOrders();
    });
    document.getElementById('po-cancel-btn')?.addEventListener('click', async () => {
      if (!await zeebrooConfirm(t('Cancel {label}? This cannot be undone.', { label: p.po_number }), { okText: t('Cancel Order'), tone: 'danger' })) return;
      const res2 = await API.cancelPurchaseOrder(id);
      if (res2.status !== 200) { showToast(t(res2.body?.message || 'Could not cancel order.'), 'error'); return; }
      closeDetail();
      showToast(t('{label} has been cancelled.', { label: p.po_number }), 'success');
      loadPurchaseOrders();
    });
  }

  // ── New Purchase Order form ──────────────────────────────────────────────
  let poLines = [];

  function renderPoLines() {
    const rowsEl = document.getElementById('po-line-rows');
    if (!poLines.length) {
      rowsEl.innerHTML = `<div class="qf-line-empty">${t('No items yet — add a line to include products.')}</div>`;
      return;
    }
    rowsEl.innerHTML = poLines.map((line, idx) => `
      <div class="qf-line-row" data-idx="${idx}">
        <div class="qf-line-desc-wrap">
          <input type="text" class="qf-line-desc" value="${esc(line.name)}" disabled>
        </div>
        <input type="number" class="qf-line-qty" min="0.001" step="0.001" value="${line.quantity}">
        <input type="number" class="qf-line-price" min="0" step="0.01" value="${line.unit_cost}">
        <span class="qf-line-total">${money(line.quantity * line.unit_cost)}</span>
        <button type="button" class="qf-line-remove" title="${t('Remove')}"><i class="fa-solid fa-trash"></i></button>
      </div>`).join('');

    rowsEl.querySelectorAll('.qf-line-row').forEach((row) => {
      const idx = Number(row.dataset.idx);
      row.querySelector('.qf-line-qty').addEventListener('input', (e) => {
        poLines[idx].quantity = parseFloat(e.target.value) || 0;
        row.querySelector('.qf-line-total').textContent = money(poLines[idx].quantity * poLines[idx].unit_cost);
        recalcPoTotal();
      });
      row.querySelector('.qf-line-price').addEventListener('input', (e) => {
        poLines[idx].unit_cost = parseFloat(e.target.value) || 0;
        row.querySelector('.qf-line-total').textContent = money(poLines[idx].quantity * poLines[idx].unit_cost);
        recalcPoTotal();
      });
      row.querySelector('.qf-line-remove').addEventListener('click', () => { poLines.splice(idx, 1); renderPoLines(); recalcPoTotal(); });
    });
  }

  function recalcPoTotal() {
    const total = poLines.reduce((sum, l) => sum + (l.quantity * l.unit_cost), 0);
    const el = document.getElementById('po-total');
    if (el) el.textContent = money(total);
  }

  async function renderPurchaseOrderForm() {
    closeDetail();
    poLines = [];
    const today = new Date().toISOString().slice(0, 10);

    sectionBody.innerHTML = `
      <div class="inv-detail-header qf-form-header">
        <button class="inv-back-btn" id="po-form-back"><i class="fa-solid fa-arrow-left"></i> ${t('Back')}</button>
        <span class="inv-detail-breadcrumb">${t('New Purchase Order')}</span>
      </div>

      <div class="qf-card">
        <div class="qf-card-title"><i class="fa-solid fa-circle-info"></i> ${t('Order Details')}</div>
        <div class="qf-grid">
          <label class="qf-field"><span>${t('Supplier')}</span>
            <div class="qf-field-with-btn">
              <select id="po-supplier"><option value="">${t('— No supplier —')}</option></select>
              <button type="button" class="qf-field-add-btn" id="po-supplier-add" title="${t('Add new supplier')}" aria-label="${t('Add new supplier')}"><i class="fa-solid fa-plus"></i></button>
            </div>
          </label>
          <label class="qf-field"><span>${t('Branch')}</span>
            <select id="po-branch"><option value="">${t('— Unassigned —')}</option></select>
          </label>
          <label class="qf-field"><span>${t('Reference')}</span>
            <input type="text" id="po-reference" placeholder="${t('e.g. REQ-123')}">
          </label>
          <label class="qf-field"><span>${t('Purchase Date')}</span>
            <input type="date" id="po-date" value="${today}">
          </label>
          <label class="qf-field"><span>${t('Expected Delivery')}</span>
            <input type="date" id="po-expected">
          </label>
          <label class="qf-field"><span>${t('Save As')}</span>
            <select id="po-save-status">
              <option value="draft">${t('Draft')}</option>
              <option value="ordered">${t('Ordered (sent to supplier)')}</option>
            </select>
          </label>
        </div>
      </div>

      <div class="qf-card">
        <div class="qf-card-title"><i class="fa-solid fa-list"></i> ${t('Line Items')}</div>
        <div class="qf-line-table">
          <div class="qf-line-head"><span>${t('Product')}</span><span>${t('Qty')}</span><span>${t('Unit Cost')}</span><span>${t('Total')}</span><span></span></div>
          <div id="po-line-rows"></div>
        </div>
        <div class="qf-add-line-row">
          <button class="qf-add-line" id="po-add-line" type="button"><i class="fa-solid fa-plus"></i> ${t('Add Product')}</button>
        </div>
      </div>

      <div class="qf-bottom">
        <div class="qf-card qf-notes-card">
          <div class="qf-card-title"><i class="fa-solid fa-note-sticky"></i> ${t('Notes')}</div>
          <textarea id="po-notes" placeholder="${t('Notes for this purchase order…')}"></textarea>
        </div>
        <div class="qf-card qf-summary-card">
          <div class="qf-card-title"><i class="fa-solid fa-receipt"></i> ${t('Summary')}</div>
          <div class="qf-summary-row qf-total"><span>${t('Total')}</span><span id="po-total">0.00</span></div>
        </div>
      </div>

      <div class="qf-actions">
        <button class="salm-btn-ghost" id="po-cancel-form" type="button">${t('Cancel')}</button>
        <button class="salm-btn-primary" id="po-save" type="button"><i class="fa-solid fa-check"></i> ${t('Save Purchase Order')}</button>
      </div>`;

    document.getElementById('po-form-back').addEventListener('click', renderPurchaseOrders);
    document.getElementById('po-cancel-form').addEventListener('click', renderPurchaseOrders);
    document.getElementById('po-add-line').addEventListener('click', () => openProductPicker((p) => {
      poLines.push({ product_id: p.id, name: p.name, quantity: 1, unit_cost: p.cost_price ?? p.unit_sell_price ?? 0 });
      renderPoLines();
      recalcPoTotal();
    }));
    document.getElementById('po-save').addEventListener('click', submitPurchaseOrderForm);
    document.getElementById('po-supplier-add').addEventListener('click', () => {
      openQuickAddSupplierModal((supplier) => {
        const sel = document.getElementById('po-supplier');
        if (!sel) return;
        sel.insertAdjacentHTML('beforeend', `<option value="${supplier.id}">${esc(supplier.name)}</option>`);
        sel.value = String(supplier.id);
      });
    });

    renderPoLines();
    await loadSettings();
    recalcPoTotal();

    await populateSupplierSelect(document.getElementById('po-supplier'));
    await populateBranchSelect(document.getElementById('po-branch'));
  }

  async function populateSupplierSelect(sel, selectedId = null) {
    if (!sel) return;
    const supRes = await API.suppliers();
    if (supRes.status === 200) {
      sel.insertAdjacentHTML('beforeend', (supRes.body.data || []).map((s) => `<option value="${s.id}">${esc(s.name)}</option>`).join(''));
      if (selectedId) sel.value = String(selectedId);
    }
  }

  // ── Shared: quick "Add Supplier" dialog (mirrors openProductPicker's modal
  // shell, but with a short form instead of a search list) ────────────────
  function openQuickAddSupplierModal(onCreated) {
    if (document.getElementById('stk-supadd-backdrop')) return;

    const el = document.createElement('div');
    el.className = 'qf-picker-backdrop';
    el.id = 'stk-supadd-backdrop';
    el.setAttribute('role', 'dialog');
    el.setAttribute('aria-modal', 'true');
    el.innerHTML = `
      <div class="qf-picker-card" style="max-width:480px">
        <div class="qf-picker-head">
          <span class="qf-picker-head-icon"><i class="fa-solid fa-truck-field"></i></span>
          <span class="qf-picker-title">${t('Add Supplier')}</span>
          <button class="salm-modal-close" id="stk-supadd-close" type="button" aria-label="${t('Close')}"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div class="qf-picker-form">
          <div class="qf-picker-form-error" id="stk-supadd-error"></div>
          <div class="qf-grid">
            <label class="qf-field" style="grid-column:1 / -1"><span>${t('Supplier Name')}</span>
              <input type="text" id="stk-supadd-name" placeholder="${t('e.g. ABC Solutions')}">
            </label>
            <label class="qf-field"><span>${t('Contact Person')}</span>
              <input type="text" id="stk-supadd-contact">
            </label>
            <label class="qf-field"><span>${t('Phone')}</span>
              <input type="text" id="stk-supadd-phone">
            </label>
            <label class="qf-field" style="grid-column:1 / -1"><span>${t('Email')}</span>
              <input type="email" id="stk-supadd-email">
            </label>
          </div>
        </div>
        <div class="qf-picker-foot">
          <button class="salm-btn-ghost" id="stk-supadd-cancel" type="button">${t('Cancel')}</button>
          <button class="salm-btn-primary" id="stk-supadd-save" type="button"><i class="fa-solid fa-check"></i> ${t('Save Supplier')}</button>
        </div>
      </div>`;
    document.body.appendChild(el);

    function close() { el.remove(); }
    document.getElementById('stk-supadd-close').addEventListener('click', close);
    document.getElementById('stk-supadd-cancel').addEventListener('click', close);
    el.addEventListener('mousedown', (e) => { if (e.target === el) close(); });

    const nameInput = document.getElementById('stk-supadd-name');
    const errorEl = document.getElementById('stk-supadd-error');
    const saveBtn = document.getElementById('stk-supadd-save');

    saveBtn.addEventListener('click', async () => {
      const name = nameInput.value.trim();
      if (!name) {
        errorEl.textContent = t('Supplier name is required.');
        errorEl.classList.add('show');
        nameInput.focus();
        return;
      }
      const payload = {
        name,
        contact_name: document.getElementById('stk-supadd-contact').value.trim() || null,
        phone: document.getElementById('stk-supadd-phone').value.trim() || null,
        email: document.getElementById('stk-supadd-email').value.trim() || null,
      };
      saveBtn.disabled = true;
      saveBtn.textContent = t('Saving…');
      const res = await API.createSupplier(payload);
      saveBtn.disabled = false;
      saveBtn.innerHTML = `<i class="fa-solid fa-check"></i> ${t('Save Supplier')}`;
      if (res.status !== 201) {
        errorEl.textContent = res.body?.errors ? Object.values(res.body.errors)[0]?.[0] : t(res.body?.message || 'Could not save supplier.');
        errorEl.classList.add('show');
        return;
      }
      close();
      onCreated(res.body.data);
    });

    setTimeout(() => nameInput.focus(), 30);
  }

  async function submitPurchaseOrderForm() {
    const purchaseDate = document.getElementById('po-date').value;
    if (!purchaseDate) { await zeebrooAlert(t('Purchase date is required.'), { tone: 'warning', title: t('Missing information') }); return; }
    if (!poLines.length) { await zeebrooAlert(t('Add at least one line item.'), { tone: 'warning', title: t('Missing information') }); return; }

    const supplierId = document.getElementById('po-supplier').value;
    const payload = {
      supplier_id: supplierId ? Number(supplierId) : null,
      branch_id: Number(document.getElementById('po-branch').value) || null,
      reference: document.getElementById('po-reference').value.trim() || null,
      purchase_date: purchaseDate,
      expected_delivery_date: document.getElementById('po-expected').value || null,
      status: document.getElementById('po-save-status').value,
      notes: document.getElementById('po-notes').value.trim() || null,
      items: poLines.filter((l) => l.quantity > 0).map((l) => ({ product_id: l.product_id, quantity: l.quantity, unit_cost: l.unit_cost })),
    };

    const saveBtn = document.getElementById('po-save');
    saveBtn.disabled = true;
    const res = await API.createPurchaseOrder(payload);
    saveBtn.disabled = false;

    if (res.status !== 201) {
      const firstError = res.body?.errors ? Object.values(res.body.errors)[0]?.[0] : null;
      await zeebrooAlert(t(firstError || res.body?.message || 'Could not create purchase order.'), { tone: 'danger', title: t('Could not save order') });
      return;
    }
    await zeebrooAlert(t(res.body?.message || 'Purchase order created.'), { tone: 'success', title: t('Purchase order saved') });
    renderPurchaseOrders();
  }

  // ════════════════════════════════════════════════════════════════════════
  // Goods Receive (GRNs)
  // ════════════════════════════════════════════════════════════════════════
  function renderGoodsReceive() {
    sectionBody.innerHTML = `
      <div class="salm-toolbar">
        <div class="salm-search"><i class="fa-solid fa-magnifying-glass"></i><input id="grn-search" type="text" placeholder="${t('Search GRN #, PO #, supplier…')}"></div>
        <select class="salm-select" id="grn-payment">
          <option value="all">${t('All payment statuses')}</option>
          <option value="pending">${t('Payment pending')}</option>
          <option value="paid_partial">${t('Partially paid')}</option>
          <option value="paid_full">${t('Paid in full')}</option>
          <option value="no_amount">${t('No amount')}</option>
        </select>
        <button class="salm-icon-btn" id="grn-refresh"><i class="fa-solid fa-arrows-rotate"></i> ${t('Refresh')}</button>
        <button class="salm-btn-primary" id="grn-new-btn" type="button"><i class="fa-solid fa-plus"></i> ${t('New Goods Receive')}</button>
        <span class="salm-count-pill" id="grn-count"></span>
      </div>
      <div class="salm-table-card"><table class="salm-table">
        <thead><tr><th>${t('GRN #')}</th><th>${t('PO #')}</th><th>${t('Supplier')}</th><th>${t('Received')}</th><th>${t('Approval')}</th><th>${t('Payment')}</th><th style="text-align:right">${t('Total')}</th><th></th></tr></thead>
        <tbody id="grn-rows"><tr><td colspan="8" class="salm-loading">${t('Loading…')}</td></tr></tbody>
      </table></div>`;

    document.getElementById('grn-search').addEventListener('input', debounce(loadGrns, 300));
    document.getElementById('grn-payment').addEventListener('change', loadGrns);
    document.getElementById('grn-refresh').addEventListener('click', loadGrns);
    document.getElementById('grn-new-btn').addEventListener('click', openNewGrnChoice);
    loadGrns();
  }

  async function loadGrns() {
    document.getElementById('grn-rows').innerHTML = `<tr><td colspan="8" class="salm-loading">${t('Loading…')}</td></tr>`;
    await loadSettings();
    const payment = document.getElementById('grn-payment').value;
    const res = await API.grns({ q: document.getElementById('grn-search').value.trim(), payment: payment === 'all' ? '' : payment });
    if (res.status !== 200) {
      document.getElementById('grn-rows').innerHTML = `<tr><td colspan="8" class="salm-empty">${t('Could not load goods receive notes ({reason}).', { reason: t(res.body?.message) || res.status })}</td></tr>`;
      return;
    }
    const list = res.body.data || [];
    document.getElementById('grn-count').textContent = list.length ? t(list.length === 1 ? '{n} goods receive note' : '{n} goods receive notes', { n: list.length }) : t('No goods receive notes');

    const rowsEl = document.getElementById('grn-rows');
    if (!list.length) {
      rowsEl.innerHTML = `<tr><td colspan="8" class="salm-empty">${t('No goods receive notes found.')}</td></tr>`;
      return;
    }
    rowsEl.innerHTML = list.map((g) => `
      <tr data-id="${g.id}">
        <td class="salm-ref"><i class="fa-solid fa-dolly"></i>${esc(g.grn_number)}</td>
        <td class="salm-muted-cell">${esc(g.po_number) || '—'}</td>
        <td class="salm-muted-cell">${esc(g.supplier_name) || '—'}</td>
        <td class="salm-muted-cell">${fmtDate(g.received_date)}</td>
        <td><span class="salm-badge ${badgeClass(g.approval_status)}">${esc(g.approval_status_label || g.approval_status)}</span></td>
        <td><span class="salm-badge ${badgeClass(g.payment_status)}">${esc(g.payment_status_label || g.payment_status)}</span></td>
        <td class="salm-amt-cell">${money(g.total)}</td>
        <td><div class="salm-row-actions"><button data-view title="${t('View')}"><i class="fa-solid fa-eye"></i></button></div></td>
      </tr>`).join('');
    rowsEl.querySelectorAll('tr[data-id]').forEach((tr) => tr.addEventListener('click', () => openGrnDetail(Number(tr.dataset.id))));
  }

  async function openGrnDetail(id) {
    openDetail({ title: t('Loading…'), bodyHtml: `<div class="salm-loading">${t('Loading…')}</div>` });
    const res = await API.grn(id);
    if (res.status !== 200) {
      openDetail({ title: t('Goods Receive Note'), bodyHtml: `<div class="salm-empty">${t('Could not load GRN ({reason}).', { reason: t(res.body?.message) || res.status })}</div>` });
      return;
    }
    const g = res.body.data;

    const itemsHtml = (g.items || []).map((it) => `
      <div class="salm-item-row">
        <div><div class="salm-item-name">${esc(it.product_name)}</div><div class="salm-item-meta">${it.quantity_received} × ${money(it.unit_cost)}</div></div>
        <div class="salm-item-total">${money(it.line_total)}</div>
      </div>`).join('') || `<div class="salm-item-row"><span class="salm-item-meta">${t('No items.')}</span></div>`;

    const paymentsHtml = (g.payments || []).map((p) => `
      <div class="salm-item-row">
        <div><div class="salm-item-name">${esc(p.account) || (p.is_expense ? t('Business Expense') : t('Payment'))}</div><div class="salm-item-meta">${fmtDate(p.date)}</div></div>
        <div class="salm-item-total">${money(p.amount)}</div>
      </div>`).join('');

    const bodyHtml = `
      <div class="salm-view-row"><span>${t('Approval')}</span><span><span class="salm-badge ${badgeClass(g.approval_status)}">${esc(g.approval_status_label || g.approval_status)}</span></span></div>
      <div class="salm-view-row"><span>${t('Payment status')}</span><span><span class="salm-badge ${badgeClass(g.payment_status)}">${esc(g.payment_status_label || g.payment_status)}</span></span></div>
      <div class="salm-view-row"><span>${t('Supplier')}</span><span>${esc(g.supplier_name) || '—'}</span></div>
      <div class="salm-view-row"><span>${t('Received date')}</span><span>${fmtDate(g.received_date)}</span></div>
      ${g.po_number ? `<div class="salm-view-row"><span>${t('Purchase order')}</span><span>${esc(g.po_number)}</span></div>` : ''}
      ${g.reference ? `<div class="salm-view-row"><span>${t('Reference')}</span><span>${esc(g.reference)}</span></div>` : ''}
      ${g.notes ? `<div class="salm-view-row"><span>${t('Notes')}</span><span>${esc(g.notes)}</span></div>` : ''}
      <div class="salm-section-label">${t('Items')}</div>
      <div class="salm-item-list">${itemsHtml}</div>
      <div class="salm-totals">
        <div class="salm-view-row"><span>${t('Subtotal')}</span><span>${money(g.subtotal)}</span></div>
        <div class="salm-view-row grand"><span>${t('Total')}</span><span>${money(g.total)}</span></div>
        <div class="salm-view-row"><span>${t('Amount paid')}</span><span>${money(g.amount_paid)}</span></div>
        <div class="salm-view-row"><span>${t('Outstanding')}</span><span>${money(g.amount_outstanding)}</span></div>
      </div>
      ${paymentsHtml ? `<div class="salm-section-label">${t('Payments')}</div><div class="salm-item-list">${paymentsHtml}</div>` : ''}
      <div id="grn-pay-form"></div>`;

    const actions = [`<button class="salm-btn-ghost" id="grn-print-btn" type="button"><i class="fa-solid fa-print"></i> ${t('Print')}</button>`];
    if (g.approval_status === 'pending') {
      actions.push(`<button class="salm-btn-ghost danger" id="grn-reject-btn" type="button"><i class="fa-solid fa-xmark"></i> ${t('Reject')}</button>`);
      actions.push(`<button class="salm-btn-primary" id="grn-approve-btn" type="button"><i class="fa-solid fa-check"></i> ${t('Approve')}</button>`);
    }
    if ((g.amount_outstanding || 0) > 0.005) {
      actions.push(`<button class="salm-btn-primary" id="grn-pay-btn" type="button"><i class="fa-solid fa-money-bill-wave"></i> ${t('Record Payment')}</button>`);
    }

    openDetail({ title: g.grn_number, bodyHtml, footHtml: actions.join('') });

    document.getElementById('grn-print-btn')?.addEventListener('click', (e) => window.DocPrint.withButton(e.currentTarget, () => window.DocPrint.grn(g), showToast));

    document.getElementById('grn-approve-btn')?.addEventListener('click', async () => {
      const res2 = await API.approveGrn(id);
      if (res2.status !== 200) { showToast(t(res2.body?.message || 'Could not approve GRN.'), 'error'); return; }
      closeDetail();
      showToast(t('{label} approved — stock has been applied.', { label: g.grn_number }), 'success');
      loadGrns();
    });
    document.getElementById('grn-reject-btn')?.addEventListener('click', async () => {
      if (!await zeebrooConfirm(t('Reject {label}?', { label: g.grn_number }), { okText: t('Reject'), tone: 'danger' })) return;
      const res2 = await API.rejectGrn(id);
      if (res2.status !== 200) { showToast(t(res2.body?.message || 'Could not reject GRN.'), 'error'); return; }
      closeDetail();
      showToast(t('{label} rejected.', { label: g.grn_number }), 'success');
      loadGrns();
    });
    document.getElementById('grn-pay-btn')?.addEventListener('click', () => {
      const wrap = document.getElementById('grn-pay-form');
      wrap.innerHTML = `
        ${paymentFieldsHtml('paygrn')}
        <div class="qf-actions"><button class="salm-btn-primary" id="paygrn-submit" type="button"><i class="fa-solid fa-check"></i> ${t('Confirm Payment')}</button></div>`;
      document.getElementById('paygrn-method').innerHTML = `<option value="cash">${t('Cash')}</option><option value="cheque">${t('Cheque')}</option>`;
      wirePaymentFields('paygrn');
      document.getElementById('grn-pay-btn').disabled = true;
      document.getElementById('paygrn-submit').addEventListener('click', async () => {
        const payload = readPaymentFields('paygrn');
        const needsAccount = document.getElementById('paygrn-account-wrap').style.display !== 'none';
        if (needsAccount && !payload.deduct_account_id) { await zeebrooAlert(t('Select an account to deduct from.'), { tone: 'warning', title: t('Missing information') }); return; }
        const res2 = await API.payGrn(id, payload);
        if (res2.status !== 200) { showToast(t(res2.body?.message || 'Could not record payment.'), 'error'); return; }
        closeDetail();
        showToast(t('Payment recorded.'), 'success');
        loadGrns();
      });
    });
  }

  // ── New Goods Receive: choose flow ───────────────────────────────────────
  function openNewGrnChoice() {
    openChoicePopup(t('New Goods Receive'), [
      { icon: 'fa-file-invoice', accent: '#2563eb', label: t('From Purchase Order'), desc: t('Receive goods against an existing placed order.'), onSelect: openGrnPoPicker },
      { icon: 'fa-dolly', accent: '#059669', label: t('Direct (No PO)'), desc: t('Record stock received without a purchase order.'), onSelect: renderGrnDirectForm },
    ]);
  }

  async function openGrnPoPicker() {
    if (document.getElementById('stk-picker-backdrop')) return;
    const el = document.createElement('div');
    el.className = 'qf-picker-backdrop';
    el.id = 'stk-picker-backdrop';
    el.innerHTML = `
      <div class="qf-picker-card">
        <div class="qf-picker-head">
          <span class="qf-picker-head-icon"><i class="fa-solid fa-file-invoice"></i></span>
          <span class="qf-picker-title">${t('Select Purchase Order')}</span>
          <button class="salm-modal-close" id="stk-picker-close" type="button" aria-label="${t('Close')}"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div class="qf-picker-search"><i class="fa-solid fa-magnifying-glass"></i><input type="text" id="stk-po-picker-input" placeholder="${t('Search by PO number or supplier…')}"></div>
        <div class="qf-picker-list" id="stk-po-picker-list"><div class="salm-loading">${t('Loading…')}</div></div>
        <div class="qf-picker-foot"><button class="salm-btn-ghost" id="stk-picker-cancel" type="button">${t('Cancel')}</button></div>
      </div>`;
    document.body.appendChild(el);
    function close() { el.remove(); }
    document.getElementById('stk-picker-close').addEventListener('click', close);
    document.getElementById('stk-picker-cancel').addEventListener('click', close);
    el.addEventListener('mousedown', (e) => { if (e.target === el) close(); });

    const listEl = document.getElementById('stk-po-picker-list');
    let lastResults = [];

    async function search(q) {
      listEl.innerHTML = `<div class="salm-loading">${t('Loading…')}</div>`;
      const res = await API.purchaseOrders({ q });
      if (res.status !== 200) { listEl.innerHTML = `<div class="salm-empty">${t('Could not load purchase orders.')}</div>`; return; }
      const receivable = (res.body.data || []).filter((p) => p.status === 'ordered' || p.status === 'partially_received');
      // Newest-created first, so a freshly placed order always surfaces at the top.
      receivable.sort((a, b) => new Date(b.created_at || 0) - new Date(a.created_at || 0) || b.id - a.id);
      lastResults = receivable;
      if (!receivable.length) {
        listEl.innerHTML = `<div class="salm-empty">${t('No purchase orders are ready to receive. Place an order first.')}</div>`;
        return;
      }
      const newestId = receivable[0].id;
      const isRecent = (p) => {
        if (p.id !== newestId || !p.created_at) return false;
        return (Date.now() - new Date(p.created_at).getTime()) < 24 * 60 * 60 * 1000;
      };
      listEl.innerHTML = receivable.map((p) => {
        const highlight = isRecent(p);
        return `
      <div class="qf-picker-row${highlight ? ' qf-picker-row-new' : ''}" data-id="${p.id}">
        <div class="qf-picker-thumb"><i class="fa-solid fa-file-invoice"></i></div>
        <div class="qf-picker-info">
          <div class="qf-picker-name">${esc(p.po_number)} ${highlight ? `<span class="qf-picker-badge new">${t('New')}</span>` : ''}</div>
          <div class="qf-picker-sub">${esc(p.supplier_name) || t('No supplier')} · ${esc(p.status_label || p.status)}</div>
        </div>
        <div class="qf-picker-price">${money(p.total)}</div>
      </div>`;
      }).join('');
      listEl.querySelectorAll('.qf-picker-row').forEach((row) => {
        row.addEventListener('click', () => {
          const p = lastResults.find((x) => String(x.id) === row.dataset.id);
          if (!p) return;
          close();
          renderGrnFromPoForm(p.id);
        });
      });
    }

    const input = document.getElementById('stk-po-picker-input');
    let debounceTimer;
    input.addEventListener('input', () => { clearTimeout(debounceTimer); debounceTimer = setTimeout(() => search(input.value.trim()), 300); });
    search('');
    setTimeout(() => input.focus(), 30);
  }

  async function renderGrnFromPoForm(purchaseId) {
    closeDetail();
    sectionBody.innerHTML = `<div class="salm-loading">${t('Loading…')}</div>`;
    const res = await API.grnFormForPurchase(purchaseId);
    if (res.status !== 200) {
      sectionBody.innerHTML = `<div class="salm-empty">${t('Could not load purchase order ({reason}).', { reason: t(res.body?.message) || res.status })}</div>`;
      return;
    }
    const { purchase, items } = res.body.data;
    const today = new Date().toISOString().slice(0, 10);

    sectionBody.innerHTML = `
      <div class="inv-detail-header qf-form-header">
        <button class="inv-back-btn" id="grnpo-back"><i class="fa-solid fa-arrow-left"></i> ${t('Back')}</button>
        <span class="inv-detail-breadcrumb">${t('Receive Goods — {po}', { po: purchase.po_number })}</span>
      </div>

      <div class="qf-card">
        <div class="qf-card-title"><i class="fa-solid fa-circle-info"></i> ${t('Receipt Details')}</div>
        <div class="qf-grid">
          <label class="qf-field"><span>${t('Supplier')}</span><input type="text" value="${esc(purchase.supplier_name) || '—'}" disabled></label>
          <label class="qf-field"><span>${t('Branch')}</span><select id="grnpo-branch"><option value="">${t('— Unassigned —')}</option></select></label>
          <label class="qf-field"><span>${t('Received Date')}</span><input type="date" id="grnpo-date" value="${today}"></label>
          <label class="qf-field"><span>${t('Reference')}</span><input type="text" id="grnpo-reference"></label>
        </div>
      </div>

      <div class="qf-card">
        <div class="qf-card-title"><i class="fa-solid fa-list"></i> ${t('Items to Receive')}</div>
        <div class="qf-line-table">
          <div class="qf-line-head"><span>${t('Product')}</span><span>${t('Qty to Receive')}</span><span>${t('Unit Cost')}</span><span>${t('Total')}</span><span></span></div>
          <div id="grnpo-line-rows"></div>
        </div>
      </div>

      <div class="qf-bottom">
        <div class="qf-card qf-notes-card">
          <div class="qf-card-title"><i class="fa-solid fa-note-sticky"></i> ${t('Notes')}</div>
          <textarea id="grnpo-notes"></textarea>
        </div>
        <div class="qf-card qf-summary-card">
          <div class="qf-card-title"><i class="fa-solid fa-receipt"></i> ${t('Summary')}</div>
          <div class="qf-summary-row qf-total"><span>${t('Total')}</span><span id="grnpo-total">0.00</span></div>
        </div>
      </div>

      ${paymentFieldsHtml('grnpo-pay')}

      <div class="qf-actions">
        <button class="salm-btn-ghost" id="grnpo-cancel" type="button">${t('Cancel')}</button>
        <button class="salm-btn-primary" id="grnpo-save" type="button"><i class="fa-solid fa-check"></i> ${t('Save Goods Receive')}</button>
      </div>`;

    function recalc() {
      let total = 0;
      document.querySelectorAll('#grnpo-line-rows .qf-line-row').forEach((row) => {
        const qty = parseFloat(row.querySelector('.qf-line-qty').value) || 0;
        const cost = parseFloat(row.querySelector('.qf-line-price').value) || 0;
        row.querySelector('.qf-line-total').textContent = money(qty * cost);
        total += qty * cost;
      });
      document.getElementById('grnpo-total').textContent = money(total);
    }

    // Serial-numbered products: serials of the units received, per purchase item
    const poSerials = new Map();

    document.getElementById('grnpo-line-rows').innerHTML = items.map((it) => `
      <div class="qf-line-row" data-purchase-item-id="${it.id}">
        <div class="qf-line-desc-wrap"><input type="text" class="qf-line-desc" value="${esc(it.product_name)} (${t('{n} remaining', { n: it.quantity_remaining })})" disabled>${it.track_serial ? serialLineBtn(0) : ''}</div>
        <input type="number" class="qf-line-qty" min="0" max="${it.quantity_remaining}" step="0.001" value="${it.quantity_remaining}">
        <input type="number" class="qf-line-price" min="0" step="0.01" value="${it.unit_cost}">
        <span class="qf-line-total">${money(it.quantity_remaining * it.unit_cost)}</span>
        <span></span>
      </div>`).join('');

    document.querySelectorAll('#grnpo-line-rows .qf-line-qty, #grnpo-line-rows .qf-line-price').forEach((inp) => inp.addEventListener('input', recalc));
    recalc();
    document.querySelectorAll('#grnpo-line-rows .qf-sn-btn').forEach((btn) => btn.addEventListener('click', async () => {
      const row = btn.closest('.qf-line-row');
      const itemId = Number(row.dataset.purchaseItemId);
      const it = items.find((x) => x.id === itemId);
      const max = parseFloat(row.querySelector('.qf-line-qty').value) || 0;
      if (!it || !window.Serials) return;
      if (max <= 0) { showToast(t('Enter the quantity received first.'), 'error'); return; }
      const list = await Serials.multi({ id: it.product_id, name: it.product_name }, { mode: 'receive', max, initial: poSerials.get(itemId) || [] });
      if (!list) return;
      poSerials.set(itemId, list);
      btn.innerHTML = serialLineLabel(list.length);
    }));

    document.getElementById('grnpo-back').addEventListener('click', renderGoodsReceive);
    document.getElementById('grnpo-cancel').addEventListener('click', renderGoodsReceive);
    document.getElementById('grnpo-pay-method').innerHTML = `<option value="cash">${t('Cash')}</option><option value="credit">${t('Credit')}</option><option value="cheque">${t('Cheque')}</option>`;
    wirePaymentFields('grnpo-pay');
    await populateBranchSelect(document.getElementById('grnpo-branch'), purchase.branch_id);

    document.getElementById('grnpo-save').addEventListener('click', async () => {
      const lines = [...document.querySelectorAll('#grnpo-line-rows .qf-line-row')].map((row) => {
        const itemId = Number(row.dataset.purchaseItemId);
        const serials = poSerials.get(itemId) || [];
        return {
          purchase_item_id: itemId,
          quantity_received: parseFloat(row.querySelector('.qf-line-qty').value) || 0,
          ...(serials.length ? { serial_numbers: serials } : {}),
        };
      }).filter((l) => l.quantity_received > 0);

      if (!lines.length) { await zeebrooAlert(t('Enter a quantity for at least one item.'), { tone: 'warning', title: t('Missing information') }); return; }
      const tooMany = lines.find((l) => (l.serial_numbers || []).length > l.quantity_received);
      if (tooMany) {
        const it = items.find((x) => x.id === tooMany.purchase_item_id);
        await zeebrooAlert(t('{name} has more serial numbers than units received. Remove some serials or raise the quantity.', { name: it?.product_name || '' }), { tone: 'warning', title: t('Missing information') });
        return;
      }

      const payload = {
        received_date: document.getElementById('grnpo-date').value,
        branch_id: Number(document.getElementById('grnpo-branch').value) || null,
        reference: document.getElementById('grnpo-reference').value.trim() || null,
        notes: document.getElementById('grnpo-notes').value.trim() || null,
        items: lines,
        ...readPaymentFields('grnpo-pay'),
      };

      const saveBtn = document.getElementById('grnpo-save');
      saveBtn.disabled = true;
      const res2 = await API.createGrnForPurchase(purchaseId, payload);
      saveBtn.disabled = false;

      if (res2.status !== 201) {
        const firstError = res2.body?.errors ? Object.values(res2.body.errors)[0]?.[0] : null;
        await zeebrooAlert(t(firstError || res2.body?.message || 'Could not save goods receive.'), { tone: 'danger', title: t('Could not save') });
        return;
      }
      await zeebrooAlert(t(res2.body?.message || 'Goods receive note recorded.'), { tone: 'success', title: t('Saved') });
      renderGoodsReceive();
    });
  }

  // ── Direct Goods Receive (no PO) form ────────────────────────────────────
  let grnDirectLines = [];

  function renderGrnDirectLines() {
    const rowsEl = document.getElementById('grndirect-line-rows');
    if (!grnDirectLines.length) {
      rowsEl.innerHTML = `<div class="qf-line-empty">${t('No items yet — add a line to include products.')}</div>`;
      return;
    }
    rowsEl.innerHTML = grnDirectLines.map((line, idx) => `
      <div class="qf-line-row" data-idx="${idx}">
        <div class="qf-line-desc-wrap"><input type="text" class="qf-line-desc" value="${esc(line.name)}" disabled>${line.track_serial ? serialLineBtn((line.serials || []).length) : ''}</div>
        <input type="number" class="qf-line-qty" min="0.001" step="0.001" value="${line.quantity}">
        <input type="number" class="qf-line-price" min="0" step="0.01" value="${line.unit_cost}">
        <span class="qf-line-total">${money(line.quantity * line.unit_cost)}</span>
        <button type="button" class="qf-line-remove" title="${t('Remove')}"><i class="fa-solid fa-trash"></i></button>
      </div>`).join('');

    rowsEl.querySelectorAll('.qf-line-row').forEach((row) => {
      const idx = Number(row.dataset.idx);
      row.querySelector('.qf-line-qty').addEventListener('input', (e) => {
        grnDirectLines[idx].quantity = parseFloat(e.target.value) || 0;
        row.querySelector('.qf-line-total').textContent = money(grnDirectLines[idx].quantity * grnDirectLines[idx].unit_cost);
        recalcGrnDirectTotal();
      });
      row.querySelector('.qf-line-price').addEventListener('input', (e) => {
        grnDirectLines[idx].unit_cost = parseFloat(e.target.value) || 0;
        row.querySelector('.qf-line-total').textContent = money(grnDirectLines[idx].quantity * grnDirectLines[idx].unit_cost);
        recalcGrnDirectTotal();
      });
      row.querySelector('.qf-line-remove').addEventListener('click', () => { grnDirectLines.splice(idx, 1); renderGrnDirectLines(); recalcGrnDirectTotal(); });
      // Serial-numbered product: serials of the units received on this line
      const snBtn = row.querySelector('.qf-sn-btn');
      snBtn?.addEventListener('click', async () => {
        const line = grnDirectLines[idx];
        if (!line || !window.Serials) return;
        if (!(line.quantity > 0)) { showToast(t('Enter the quantity received first.'), 'error'); return; }
        const list = await Serials.multi({ id: line.product_id, name: line.name }, { mode: 'receive', max: line.quantity, initial: line.serials || [] });
        if (!list) return;
        line.serials = list;
        snBtn.innerHTML = serialLineLabel(list.length);
      });
    });
  }

  // ── Serial-numbered lines (Goods Receive, Stock Transfer; js/serials.js) ──
  function serialLineLabel(count, need = null) {
    const text = need != null
      ? t('{n} of {need} serials', { n: count, need })
      : count ? t(count === 1 ? '{n} serial' : '{n} serials', { n: count }) : t('Add serials');
    return `<i class="fa-solid fa-barcode"></i> ${esc(text)}`;
  }
  function serialLineBtn(count, need = null) {
    const short = need != null && count !== need;
    return `<button type="button" class="salm-btn-ghost qf-sn-btn" style="height:24px;padding:0 9px;font-size:11px;margin-top:4px${short ? ';color:#b45309' : ''}">${serialLineLabel(count, need)}</button>`;
  }

  function recalcGrnDirectTotal() {
    const total = grnDirectLines.reduce((sum, l) => sum + (l.quantity * l.unit_cost), 0);
    const el = document.getElementById('grndirect-total');
    if (el) el.textContent = money(total);
  }

  async function renderGrnDirectForm() {
    closeDetail();
    grnDirectLines = [];
    const today = new Date().toISOString().slice(0, 10);

    sectionBody.innerHTML = `
      <div class="inv-detail-header qf-form-header">
        <button class="inv-back-btn" id="grndirect-back"><i class="fa-solid fa-arrow-left"></i> ${t('Back')}</button>
        <span class="inv-detail-breadcrumb">${t('New Goods Receive (Direct)')}</span>
      </div>

      <div class="qf-card">
        <div class="qf-card-title"><i class="fa-solid fa-circle-info"></i> ${t('Receipt Details')}</div>
        <div class="qf-grid">
          <label class="qf-field"><span>${t('Supplier')}</span>
            <div class="qf-field-with-btn">
              <select id="grndirect-supplier"><option value="">${t('— No supplier —')}</option></select>
              <button type="button" class="qf-field-add-btn" id="grndirect-supplier-add" title="${t('Add new supplier')}" aria-label="${t('Add new supplier')}"><i class="fa-solid fa-plus"></i></button>
            </div>
          </label>
          <label class="qf-field"><span>${t('Branch')}</span><select id="grndirect-branch"><option value="">${t('— Unassigned —')}</option></select></label>
          <label class="qf-field"><span>${t('Received Date')}</span><input type="date" id="grndirect-date" value="${today}"></label>
          <label class="qf-field"><span>${t('Reference')}</span><input type="text" id="grndirect-reference"></label>
        </div>
      </div>

      <div class="qf-card">
        <div class="qf-card-title"><i class="fa-solid fa-list"></i> ${t('Line Items')}</div>
        <div class="qf-line-table">
          <div class="qf-line-head"><span>${t('Product')}</span><span>${t('Qty')}</span><span>${t('Unit Cost')}</span><span>${t('Total')}</span><span></span></div>
          <div id="grndirect-line-rows"></div>
        </div>
        <div class="qf-add-line-row">
          <button class="qf-add-line" id="grndirect-add-line" type="button"><i class="fa-solid fa-plus"></i> ${t('Add Product')}</button>
        </div>
      </div>

      <div class="qf-bottom">
        <div class="qf-card qf-notes-card">
          <div class="qf-card-title"><i class="fa-solid fa-note-sticky"></i> ${t('Notes')}</div>
          <textarea id="grndirect-notes"></textarea>
        </div>
        <div class="qf-card qf-summary-card">
          <div class="qf-card-title"><i class="fa-solid fa-receipt"></i> ${t('Summary')}</div>
          <div class="qf-summary-row qf-total"><span>${t('Total')}</span><span id="grndirect-total">0.00</span></div>
        </div>
      </div>

      ${paymentFieldsHtml('grndirect-pay')}

      <div class="qf-actions">
        <button class="salm-btn-ghost" id="grndirect-cancel" type="button">${t('Cancel')}</button>
        <button class="salm-btn-primary" id="grndirect-save" type="button"><i class="fa-solid fa-check"></i> ${t('Save Goods Receive')}</button>
      </div>`;

    document.getElementById('grndirect-back').addEventListener('click', renderGoodsReceive);
    document.getElementById('grndirect-cancel').addEventListener('click', renderGoodsReceive);
    document.getElementById('grndirect-add-line').addEventListener('click', () => openProductPicker((p) => {
      grnDirectLines.push({ product_id: p.id, name: p.name, quantity: 1, unit_cost: p.cost_price ?? p.unit_sell_price ?? 0, track_serial: !!p.track_serial, serials: [] });
      renderGrnDirectLines();
      recalcGrnDirectTotal();
    }));
    document.getElementById('grndirect-pay-method').innerHTML = `<option value="cash">${t('Cash')}</option><option value="credit">${t('Credit')}</option><option value="cheque">${t('Cheque')}</option>`;
    wirePaymentFields('grndirect-pay');
    document.getElementById('grndirect-save').addEventListener('click', submitGrnDirectForm);
    document.getElementById('grndirect-supplier-add').addEventListener('click', () => {
      openQuickAddSupplierModal((supplier) => {
        const sel = document.getElementById('grndirect-supplier');
        if (!sel) return;
        sel.insertAdjacentHTML('beforeend', `<option value="${supplier.id}">${esc(supplier.name)}</option>`);
        sel.value = String(supplier.id);
      });
    });

    renderGrnDirectLines();
    await loadSettings();
    recalcGrnDirectTotal();

    await populateSupplierSelect(document.getElementById('grndirect-supplier'));
    await populateBranchSelect(document.getElementById('grndirect-branch'));
  }

  async function submitGrnDirectForm() {
    if (!grnDirectLines.length) { await zeebrooAlert(t('Add at least one line item.'), { tone: 'warning', title: t('Missing information') }); return; }
    const tooMany = grnDirectLines.find((l) => (l.serials || []).length > l.quantity);
    if (tooMany) {
      await zeebrooAlert(t('{name} has more serial numbers than units received. Remove some serials or raise the quantity.', { name: tooMany.name }), { tone: 'warning', title: t('Missing information') });
      return;
    }

    const supplierId = document.getElementById('grndirect-supplier').value;
    const payload = {
      supplier_id: supplierId ? Number(supplierId) : null,
      branch_id: Number(document.getElementById('grndirect-branch').value) || null,
      received_date: document.getElementById('grndirect-date').value,
      reference: document.getElementById('grndirect-reference').value.trim() || null,
      notes: document.getElementById('grndirect-notes').value.trim() || null,
      items: grnDirectLines.filter((l) => l.quantity > 0).map((l) => ({
        product_id: l.product_id, quantity_received: l.quantity, unit_cost: l.unit_cost,
        ...(l.track_serial && l.serials?.length ? { serial_numbers: l.serials } : {}),
      })),
      ...readPaymentFields('grndirect-pay'),
    };

    const saveBtn = document.getElementById('grndirect-save');
    saveBtn.disabled = true;
    const res = await API.createGrnDirect(payload);
    saveBtn.disabled = false;

    if (res.status !== 201) {
      const firstError = res.body?.errors ? Object.values(res.body.errors)[0]?.[0] : null;
      await zeebrooAlert(t(firstError || res.body?.message || 'Could not save goods receive.'), { tone: 'danger', title: t('Could not save') });
      return;
    }
    await zeebrooAlert(t(res.body?.message || 'Goods receive note recorded.'), { tone: 'success', title: t('Saved') });
    renderGoodsReceive();
  }

  // ════════════════════════════════════════════════════════════════════════
  // Cheques
  // ════════════════════════════════════════════════════════════════════════
  function renderCheques() {
    sectionBody.innerHTML = `
      <div class="salm-toolbar">
        <select class="salm-select" id="chq-filter">
          <option value="all">${t('All cheques')}</option>
          <option value="pending">${t('Pending')}</option>
          <option value="due">${t('Due')}</option>
          <option value="overdue">${t('Overdue')}</option>
          <option value="cleared">${t('Cleared')}</option>
        </select>
        <button class="salm-icon-btn" id="chq-refresh"><i class="fa-solid fa-arrows-rotate"></i> ${t('Refresh')}</button>
        <span class="salm-count-pill" id="chq-count"></span>
      </div>
      <div class="salm-kpi-bar" id="chq-kpi" style="display:none">
        <div class="salm-kpi-item"><span class="salm-kpi-label">${t('Pending')}</span><span class="salm-kpi-val" id="chq-kpi-pending">0</span></div>
        <div class="salm-kpi-item"><span class="salm-kpi-label">${t('Overdue')}</span><span class="salm-kpi-val" id="chq-kpi-overdue">0</span></div>
        <div class="salm-kpi-item"><span class="salm-kpi-label">${t('Cleared')}</span><span class="salm-kpi-val" id="chq-kpi-cleared">0</span></div>
        <div class="salm-kpi-item"><span class="salm-kpi-label">${t('Outstanding Amount')}</span><span class="salm-kpi-val accent" id="chq-kpi-amount">0.00</span></div>
      </div>
      <div class="salm-table-card"><table class="salm-table">
        <thead><tr><th>${t('Cheque #')}</th><th>${t('Due Date')}</th><th>${t('Supplier')}</th><th>${t('GRN #')}</th><th style="text-align:right">${t('Amount')}</th><th>${t('Status')}</th><th></th></tr></thead>
        <tbody id="chq-rows"><tr><td colspan="7" class="salm-loading">${t('Loading…')}</td></tr></tbody>
      </table></div>`;

    document.getElementById('chq-filter').addEventListener('change', loadCheques);
    document.getElementById('chq-refresh').addEventListener('click', loadCheques);
    loadCheques();
  }

  let chqCache = [];

  async function loadCheques() {
    document.getElementById('chq-rows').innerHTML = `<tr><td colspan="7" class="salm-loading">${t('Loading…')}</td></tr>`;
    document.getElementById('chq-kpi').style.display = 'none';
    await loadSettings();
    const filter = document.getElementById('chq-filter').value;
    const res = await API.cheques(filter);
    if (res.status !== 200) {
      document.getElementById('chq-rows').innerHTML = `<tr><td colspan="7" class="salm-empty">${t('Could not load cheques ({reason}).', { reason: t(res.body?.message) || res.status })}</td></tr>`;
      return;
    }
    chqCache = res.body.data || [];
    const summary = res.body.summary || {};
    const kpi = document.getElementById('chq-kpi');
    kpi.style.display = '';
    document.getElementById('chq-kpi-pending').textContent = summary.pending ?? 0;
    document.getElementById('chq-kpi-overdue').textContent = summary.overdue ?? 0;
    document.getElementById('chq-kpi-cleared').textContent = summary.cleared ?? 0;
    document.getElementById('chq-kpi-amount').textContent = money(summary.pending_amount);

    document.getElementById('chq-count').textContent = chqCache.length ? t(chqCache.length === 1 ? '{n} cheque' : '{n} cheques', { n: chqCache.length }) : t('No cheques');

    const rowsEl = document.getElementById('chq-rows');
    if (!chqCache.length) {
      rowsEl.innerHTML = `<tr><td colspan="7" class="salm-empty">${t('No cheques found.')}</td></tr>`;
      return;
    }
    rowsEl.innerHTML = chqCache.map((c) => `
      <tr data-id="${c.id}">
        <td class="salm-ref"><i class="fa-solid fa-money-check-dollar"></i>${esc(c.cheque_number)}</td>
        <td class="salm-muted-cell">${fmtDate(c.due_date)}</td>
        <td class="salm-muted-cell">${esc(c.supplier_name) || '—'}</td>
        <td class="salm-muted-cell">${esc(c.grn_number) || '—'}</td>
        <td class="salm-amt-cell">${money(c.amount)}</td>
        <td><span class="salm-badge ${badgeClass(c.status)}">${esc(c.status_label || c.status)}</span></td>
        <td><div class="salm-row-actions"><button data-view title="${t('View')}"><i class="fa-solid fa-eye"></i></button></div></td>
      </tr>`).join('');
    rowsEl.querySelectorAll('tr[data-id]').forEach((tr) => tr.addEventListener('click', () => openChequeDetail(Number(tr.dataset.id))));
  }

  function openChequeDetail(id) {
    const c = chqCache.find((x) => x.id === id);
    if (!c) return;

    const bodyHtml = `
      <div class="salm-view-row"><span>${t('Status')}</span><span><span class="salm-badge ${badgeClass(c.status)}">${esc(c.status_label || c.status)}</span></span></div>
      <div class="salm-view-row"><span>${t('Due date')}</span><span>${fmtDate(c.due_date)}</span></div>
      <div class="salm-view-row"><span>${t('Amount')}</span><span>${money(c.amount)}</span></div>
      <div class="salm-view-row"><span>${t('Supplier')}</span><span>${esc(c.supplier_name) || '—'}</span></div>
      ${c.po_number ? `<div class="salm-view-row"><span>${t('Purchase order')}</span><span>${esc(c.po_number)}</span></div>` : ''}
      ${c.grn_number ? `<div class="salm-view-row"><span>${t('Goods receive note')}</span><span>${esc(c.grn_number)}</span></div>` : ''}
      ${c.account ? `<div class="salm-view-row"><span>${t('Account')}</span><span>${esc(c.account)}</span></div>` : ''}
      ${c.cleared_at ? `<div class="salm-view-row"><span>${t('Cleared on')}</span><span>${fmtDate(c.cleared_at)}</span></div>` : ''}
      <div id="chq-clear-form"></div>`;

    const footHtml = c.status !== 'cleared'
      ? `<button class="salm-btn-primary" id="chq-clear-btn" type="button"><i class="fa-solid fa-check"></i> ${t('Clear Cheque')}</button>`
      : '';

    openDetail({ title: c.cheque_number, bodyHtml, footHtml });

    document.getElementById('chq-clear-btn')?.addEventListener('click', () => {
      const wrap = document.getElementById('chq-clear-form');
      wrap.innerHTML = `
        <div class="qf-card">
          <div class="qf-card-title"><i class="fa-solid fa-credit-card"></i> ${t('Deduct From Account')}</div>
          <label class="qf-field"><select id="chq-clear-account"><option value="">${t('— Select account —')}</option></select></label>
        </div>
        <div class="qf-actions"><button class="salm-btn-primary" id="chq-clear-confirm" type="button"><i class="fa-solid fa-check"></i> ${t('Confirm')}</button></div>`;
      API.accounts().then((res) => {
        if (res.status !== 200) return;
        const sel = document.getElementById('chq-clear-account');
        if (sel) sel.insertAdjacentHTML('beforeend', (res.body.data || []).map((a) => `<option value="${a.id}">${esc(a.account_name)}${a.bank_name ? ' · ' + esc(a.bank_name) : ''}</option>`).join(''));
      });
      document.getElementById('chq-clear-btn').disabled = true;
      document.getElementById('chq-clear-confirm').addEventListener('click', async () => {
        const accountVal = document.getElementById('chq-clear-account').value;
        const res2 = await API.clearCheque(id, { deduct_account_id: accountVal ? Number(accountVal) : null });
        if (res2.status !== 200) { showToast(t(res2.body?.message || 'Could not clear cheque.'), 'error'); return; }
        closeDetail();
        showToast(t('{label} cleared.', { label: c.cheque_number }), 'success');
        loadCheques();
      });
    });
  }

  // ════════════════════════════════════════════════════════════════════════
  // Stock Transfers
  // ════════════════════════════════════════════════════════════════════════
  let transferPage = 1;

  function renderStockTransfers() {
    sectionBody.innerHTML = `
      <div class="salm-toolbar">
        <div class="salm-search"><i class="fa-solid fa-magnifying-glass"></i><input id="tr-search" type="text" placeholder="${t('Search transfer #…')}"></div>
        <button class="salm-icon-btn" id="tr-refresh"><i class="fa-solid fa-arrows-rotate"></i> ${t('Refresh')}</button>
        <button class="salm-btn-primary" id="tr-new-btn" type="button"><i class="fa-solid fa-plus"></i> ${t('New Stock Transfer')}</button>
        <span class="salm-count-pill" id="tr-count"></span>
      </div>
      <div class="salm-table-card"><table class="salm-table">
        <thead><tr><th>${t('Transfer #')}</th><th>${t('From')}</th><th>${t('To')}</th><th>${t('Lines')}</th><th>${t('Status')}</th><th>${t('Transferred')}</th><th></th></tr></thead>
        <tbody id="tr-rows"><tr><td colspan="7" class="salm-loading">${t('Loading…')}</td></tr></tbody>
      </table></div>
      <div class="salm-pagination" id="tr-pagination"></div>`;

    document.getElementById('tr-search').addEventListener('input', debounce(() => loadStockTransfers(1), 350));
    document.getElementById('tr-refresh').addEventListener('click', () => loadStockTransfers(transferPage));
    document.getElementById('tr-new-btn').addEventListener('click', renderStockTransferForm);
    loadStockTransfers(1);
  }

  async function loadStockTransfers(page) {
    transferPage = page;
    document.getElementById('tr-rows').innerHTML = `<tr><td colspan="7" class="salm-loading">${t('Loading…')}</td></tr>`;
    const res = await API.stockTransfers({ q: document.getElementById('tr-search').value.trim(), page });
    if (res.status !== 200) {
      document.getElementById('tr-rows').innerHTML = `<tr><td colspan="7" class="salm-empty">${t('Could not load stock transfers ({reason}).', { reason: t(res.body?.message) || res.status })}</td></tr>`;
      document.getElementById('tr-pagination').innerHTML = '';
      return;
    }
    const list = res.body.data || [];
    document.getElementById('tr-count').textContent = list.length ? t(list.length === 1 ? '{n} transfer' : '{n} transfers', { n: list.length }) : t('No transfers');

    const rowsEl = document.getElementById('tr-rows');
    if (!list.length) {
      rowsEl.innerHTML = `<tr><td colspan="7" class="salm-empty">${t('No stock transfers found.')}</td></tr>`;
    } else {
      rowsEl.innerHTML = list.map((tr) => `
        <tr data-id="${tr.id}">
          <td class="salm-ref"><i class="fa-solid fa-right-left"></i>${esc(tr.transfer_number)}</td>
          <td class="salm-muted-cell">${esc(tr.from_branch?.name) || '—'}</td>
          <td class="salm-muted-cell">${esc(tr.to_branch?.name) || '—'}</td>
          <td class="salm-muted-cell">${tr.lines_count ?? 0}</td>
          <td><span class="salm-badge ${badgeClass(tr.status)}">${esc(statusLabelForTransfer(tr.status))}</span></td>
          <td class="salm-muted-cell">${fmtDateTime(tr.transferred_at)}</td>
          <td><div class="salm-row-actions"><button data-view title="${t('View')}"><i class="fa-solid fa-eye"></i></button></div></td>
        </tr>`).join('');
      rowsEl.querySelectorAll('tr[data-id]').forEach((tr2) => tr2.addEventListener('click', () => openStockTransferDetail(Number(tr2.dataset.id))));
    }
    renderPagination(document.getElementById('tr-pagination'), res.body.meta, loadStockTransfers);
  }

  function statusLabelForTransfer(status) {
    if (status === 'completed') return t('Completed');
    if (status === 'cancelled') return t('Cancelled');
    return t('In Transit');
  }

  async function openStockTransferDetail(id) {
    openDetail({ title: t('Loading…'), bodyHtml: `<div class="salm-loading">${t('Loading…')}</div>` });
    const res = await API.stockTransfer(id);
    if (res.status !== 200) {
      openDetail({ title: t('Stock Transfer'), bodyHtml: `<div class="salm-empty">${t('Could not load transfer ({reason}).', { reason: t(res.body?.message) || res.status })}</div>` });
      return;
    }
    const tr = res.body.data;

    const linesHtml = (tr.lines || []).map((l) => `
      <div class="salm-item-row">
        <div><div class="salm-item-name">${esc(l.product_name)}</div><div class="salm-item-meta">${esc(l.sku) || ''}</div>
          ${(l.serial_numbers || []).length ? `<div class="salm-item-meta" style="font-family:ui-monospace,Consolas,monospace;white-space:normal"><i class="fa-solid fa-barcode"></i> ${l.serial_numbers.map(esc).join(', ')}</div>` : ''}</div>
        <div class="salm-item-total">${l.quantity}</div>
      </div>`).join('') || `<div class="salm-item-row"><span class="salm-item-meta">${t('No items.')}</span></div>`;

    const bodyHtml = `
      <div class="salm-view-row"><span>${t('Status')}</span><span><span class="salm-badge ${badgeClass(tr.status)}">${esc(statusLabelForTransfer(tr.status))}</span></span></div>
      <div class="salm-view-row"><span>${t('From branch')}</span><span>${esc(tr.from_branch?.name) || '—'}</span></div>
      <div class="salm-view-row"><span>${t('To branch')}</span><span>${esc(tr.to_branch?.name) || '—'}</span></div>
      <div class="salm-view-row"><span>${t('Transferred by')}</span><span>${esc(personName(tr.transferred_by)) || '—'}</span></div>
      <div class="salm-view-row"><span>${t('Transferred at')}</span><span>${fmtDateTime(tr.transferred_at)}</span></div>
      ${tr.received_at ? `<div class="salm-view-row"><span>${t('Received by')}</span><span>${esc(personName(tr.received_by)) || '—'}</span></div>` : ''}
      ${tr.received_at ? `<div class="salm-view-row"><span>${t('Received at')}</span><span>${fmtDateTime(tr.received_at)}</span></div>` : ''}
      ${tr.cancelled_at ? `<div class="salm-view-row"><span>${t('Cancelled at')}</span><span>${fmtDateTime(tr.cancelled_at)}</span></div>` : ''}
      ${tr.notes ? `<div class="salm-view-row"><span>${t('Notes')}</span><span>${esc(tr.notes)}</span></div>` : ''}
      <div class="salm-section-label">${t('Items')}</div>
      <div class="salm-item-list">${linesHtml}</div>`;

    const actions = [];
    if (tr.status === 'in_transit') {
      actions.push(`<button class="salm-btn-ghost danger" id="tr-cancel-btn" type="button"><i class="fa-solid fa-ban"></i> ${t('Cancel')}</button>`);
      actions.push(`<button class="salm-btn-primary" id="tr-receive-btn" type="button"><i class="fa-solid fa-check"></i> ${t('Mark Received')}</button>`);
    }

    openDetail({ title: tr.transfer_number, bodyHtml, footHtml: actions.join('') });

    document.getElementById('tr-receive-btn')?.addEventListener('click', async () => {
      const res2 = await API.receiveStockTransfer(id);
      if (res2.status !== 200) { showToast(t(res2.body?.message || 'Could not mark as received.'), 'error'); return; }
      closeDetail();
      showToast(t('{label} marked as received.', { label: tr.transfer_number }), 'success');
      loadStockTransfers(transferPage);
    });
    document.getElementById('tr-cancel-btn')?.addEventListener('click', async () => {
      if (!await zeebrooConfirm(t('Cancel {label}?', { label: tr.transfer_number }), { okText: t('Cancel Transfer'), tone: 'danger' })) return;
      const res2 = await API.cancelStockTransfer(id);
      if (res2.status !== 200) { showToast(t(res2.body?.message || 'Could not cancel transfer.'), 'error'); return; }
      closeDetail();
      showToast(t('{label} cancelled.', { label: tr.transfer_number }), 'success');
      loadStockTransfers(transferPage);
    });
  }

  // ── New Stock Transfer form ──────────────────────────────────────────────
  let trLines = [];

  function renderTrLines() {
    const rowsEl = document.getElementById('tr-line-rows');
    if (!trLines.length) {
      rowsEl.innerHTML = `<div class="qf-line-empty">${t('No items yet — add a line to include products.')}</div>`;
      return;
    }
    rowsEl.innerHTML = trLines.map((line, idx) => `
      <div class="qf-line-row" data-idx="${idx}" style="grid-template-columns:1fr 120px 40px">
        <div class="qf-line-desc-wrap"><input type="text" class="qf-line-desc" value="${esc(line.name)}" disabled>${line.track_serial ? serialLineBtn((line.serials || []).length, line.quantity) : ''}</div>
        <input type="number" class="qf-line-qty" min="${line.track_serial ? 1 : 0.001}" step="${line.track_serial ? 1 : 0.001}" value="${line.quantity}">
        <button type="button" class="qf-line-remove" title="${t('Remove')}"><i class="fa-solid fa-trash"></i></button>
      </div>`).join('');

    rowsEl.querySelectorAll('.qf-line-row').forEach((row) => {
      const idx = Number(row.dataset.idx);
      const snBtn = row.querySelector('.qf-sn-btn');
      const paintSn = () => {
        if (!snBtn) return;
        const l = trLines[idx];
        snBtn.innerHTML = serialLineLabel((l.serials || []).length, l.quantity);
        snBtn.style.color = (l.serials || []).length !== l.quantity ? '#b45309' : '';
      };
      row.querySelector('.qf-line-qty').addEventListener('input', (e) => { trLines[idx].quantity = parseFloat(e.target.value) || 0; paintSn(); });
      row.querySelector('.qf-line-remove').addEventListener('click', () => { trLines.splice(idx, 1); renderTrLines(); });
      snBtn?.addEventListener('click', async () => { await pickTransferSerials(trLines[idx]); paintSn(); });
    });
  }

  // Serial-numbered product: tick which units go on the transfer (one per unit)
  async function pickTransferSerials(line) {
    if (!line || !window.Serials) return false;
    if (!Number.isInteger(line.quantity) || line.quantity < 1) {
      showToast(t('This product has serial numbers - enter a whole quantity.'), 'error');
      return false;
    }
    const fromId = document.getElementById('tr-from')?.value;
    if (!fromId) { showToast(t('Select the source branch first.'), 'error'); return false; }
    const list = await Serials.multi({ id: line.product_id, name: line.name }, {
      mode: 'send', max: line.quantity, initial: (line.serials || []).slice(0, line.quantity), branchId: Number(fromId),
    });
    if (!list) return false;
    line.serials = list;
    return true;
  }

  async function renderStockTransferForm() {
    closeDetail();
    trLines = [];

    sectionBody.innerHTML = `
      <div class="inv-detail-header qf-form-header">
        <button class="inv-back-btn" id="tr-form-back"><i class="fa-solid fa-arrow-left"></i> ${t('Back')}</button>
        <span class="inv-detail-breadcrumb">${t('New Stock Transfer')}</span>
      </div>

      <div class="qf-card">
        <div class="qf-card-title"><i class="fa-solid fa-circle-info"></i> ${t('Transfer Details')}</div>
        <div class="qf-grid">
          <label class="qf-field"><span>${t('From Branch')}</span><select id="tr-from"><option value="">${t('— Select —')}</option></select></label>
          <label class="qf-field"><span>${t('To Branch')}</span><select id="tr-to"><option value="">${t('— Select —')}</option></select></label>
        </div>
      </div>

      <div class="qf-card">
        <div class="qf-card-title"><i class="fa-solid fa-list"></i> ${t('Items')}</div>
        <div class="qf-line-table">
          <div class="qf-line-head" style="grid-template-columns:1fr 120px 40px"><span>${t('Product')}</span><span>${t('Qty')}</span><span></span></div>
          <div id="tr-line-rows"></div>
        </div>
        <div class="qf-add-line-row">
          <button class="qf-add-line" id="tr-add-line" type="button"><i class="fa-solid fa-plus"></i> ${t('Add Product')}</button>
        </div>
      </div>

      <div class="qf-card qf-notes-card">
        <div class="qf-card-title"><i class="fa-solid fa-note-sticky"></i> ${t('Notes')}</div>
        <textarea id="tr-notes"></textarea>
      </div>

      <div class="qf-actions">
        <button class="salm-btn-ghost" id="tr-form-cancel" type="button">${t('Cancel')}</button>
        <button class="salm-btn-primary" id="tr-save" type="button"><i class="fa-solid fa-check"></i> ${t('Save Transfer')}</button>
      </div>`;

    document.getElementById('tr-form-back').addEventListener('click', renderStockTransfers);
    document.getElementById('tr-form-cancel').addEventListener('click', renderStockTransfers);
    document.getElementById('tr-add-line').addEventListener('click', () => openProductPicker((p) => {
      const line = { product_id: p.id, name: p.name, quantity: 1, track_serial: !!p.track_serial, serials: [] };
      trLines.push(line);
      renderTrLines();
      // Serial-numbered product: pick the unit now (the branch must be chosen first)
      if (line.track_serial && document.getElementById('tr-from')?.value) pickTransferSerials(line).then(renderTrLines);
    }));
    // Serials are per branch: a different source branch means picking them again
    document.getElementById('tr-from').addEventListener('change', () => {
      if (trLines.some((l) => l.serials?.length)) {
        trLines.forEach((l) => { l.serials = []; });
        renderTrLines();
        showToast(t('Source branch changed - pick the serial numbers again.'), 'error');
      }
    });
    document.getElementById('tr-save').addEventListener('click', submitStockTransferForm);

    renderTrLines();

    const branchRes = await API.branches();
    if (branchRes.status === 200) {
      const opts = (branchRes.body.data || []).map((b) => `<option value="${b.id}">${esc(b.name)}</option>`).join('');
      document.getElementById('tr-from').insertAdjacentHTML('beforeend', opts);
      document.getElementById('tr-to').insertAdjacentHTML('beforeend', opts);
    }
  }

  async function submitStockTransferForm() {
    const fromId = document.getElementById('tr-from').value;
    const toId = document.getElementById('tr-to').value;
    if (!fromId || !toId) { await zeebrooAlert(t('Select both a source and destination branch.'), { tone: 'warning', title: t('Missing information') }); return; }
    if (fromId === toId) { await zeebrooAlert(t('The destination branch must be different from the source branch.'), { tone: 'warning', title: t('Invalid selection') }); return; }
    if (!trLines.length) { await zeebrooAlert(t('Add at least one line item.'), { tone: 'warning', title: t('Missing information') }); return; }
    // Serial-numbered products move unit by unit, with their serials
    const short = trLines.find((l) => l.track_serial && l.quantity > 0 && (l.serials || []).length !== l.quantity);
    if (short) {
      await zeebrooAlert(t('Tick {n} serial numbers for {name}.', { n: short.quantity, name: short.name }), { tone: 'warning', title: t('Missing information') });
      if (await pickTransferSerials(short)) renderTrLines();
      return;
    }

    const payload = {
      from_branch_id: Number(fromId),
      to_branch_id: Number(toId),
      notes: document.getElementById('tr-notes').value.trim() || null,
      lines: trLines.filter((l) => l.quantity > 0).map((l) => ({
        product_id: l.product_id, quantity: l.quantity,
        ...(l.track_serial ? { serial_numbers: l.serials || [] } : {}),
      })),
    };

    const saveBtn = document.getElementById('tr-save');
    saveBtn.disabled = true;
    const res = await API.createStockTransfer(payload);
    saveBtn.disabled = false;

    if (res.status !== 201) {
      const firstError = res.body?.errors ? Object.values(res.body.errors)[0]?.[0] : null;
      await zeebrooAlert(t(firstError || res.body?.message || 'Could not create stock transfer.'), { tone: 'danger', title: t('Could not save transfer') });
      return;
    }
    await zeebrooAlert(t('Stock transfer created.'), { tone: 'success', title: t('Saved') });
    renderStockTransfers();
  }

  // ════════════════════════════════════════════════════════════════════════
  // Stock Audit — PosStockAuditApiController. Creating an audit snapshots
  // every active product's stock (expected_qty); the count sheet fills in
  // counted_qty; finalizing writes the counted figures back to stock.
  // ════════════════════════════════════════════════════════════════════════
  let auditPage = 1;
  // The open count sheet: { audit, dirty: Map<lineId, {counted_qty, notes}>, filter, q }
  let auditSheet = null;

  function fmtQty(v) {
    if (v === null || v === undefined || v === '') return '';
    const n = Number(v);
    if (!isFinite(n)) return '';
    return String(Math.round(n * 1000) / 1000);
  }

  function auditVariance(line) {
    if (line.counted_qty === null || line.counted_qty === undefined || line.counted_qty === '') return null;
    return Math.round((Number(line.counted_qty) - Number(line.expected_qty)) * 1000) / 1000;
  }

  function auditStatusBadge(status) {
    return status === 'finalized'
      ? `<span class="salm-badge green">${t('Finalized')}</span>`
      : `<span class="salm-badge blue">${t('Open')}</span>`;
  }

  // Unsaved counts on the sheet? Ask before leaving it. Resolves true when it's OK to leave.
  let auditLeaveAsking = false;
  async function confirmLeaveAudit() {
    if (!auditSheet || !auditSheet.dirty.size) return true;
    if (auditLeaveAsking) return false;
    auditLeaveAsking = true;
    const ok = await zeebrooConfirm(t('You have unsaved counts. Leave without saving?'), { okText: t('Leave'), tone: 'danger' });
    auditLeaveAsking = false;
    if (ok) auditSheet = null;
    return ok;
  }

  function renderStockAudits() {
    auditSheet = null;
    sectionBody.innerHTML = `
      <div class="salm-toolbar">
        <button class="salm-icon-btn" id="aud-refresh"><i class="fa-solid fa-arrows-rotate"></i> ${t('Refresh')}</button>
        <span class="salm-count-pill" id="aud-count"></span>
        <button class="salm-btn-primary" id="aud-new-btn" type="button"><i class="fa-solid fa-plus"></i> ${t('New Audit')}</button>
      </div>
      <div class="salm-table-card"><table class="salm-table">
        <thead><tr><th>${t('Audit #')}</th><th>${t('Date')}</th><th>${t('Products')}</th><th>${t('Status')}</th><th>${t('Notes')}</th><th></th></tr></thead>
        <tbody id="aud-rows"><tr><td colspan="6" class="salm-loading">${t('Loading…')}</td></tr></tbody>
      </table></div>
      <div class="salm-pagination" id="aud-pagination"></div>`;

    document.getElementById('aud-refresh').addEventListener('click', () => loadStockAudits(auditPage));
    document.getElementById('aud-new-btn').addEventListener('click', openNewAuditForm);
    loadStockAudits(1);
  }

  async function loadStockAudits(page) {
    auditPage = page;
    const rowsEl = document.getElementById('aud-rows');
    if (!rowsEl) return;
    rowsEl.innerHTML = `<tr><td colspan="6" class="salm-loading">${t('Loading…')}</td></tr>`;
    const res = await API.stockAudits(page);
    if (!document.getElementById('aud-rows')) return; // view changed while loading
    if (res.status !== 200) {
      rowsEl.innerHTML = `<tr><td colspan="6" class="salm-empty">${t('Could not load stock audits ({reason}).', { reason: t(res.body?.message) || res.status })}</td></tr>`;
      document.getElementById('aud-pagination').innerHTML = '';
      return;
    }
    const list = res.body.data || [];
    const total = res.body.meta?.total ?? list.length;
    document.getElementById('aud-count').textContent = total ? t(total === 1 ? '{n} audit' : '{n} audits', { n: total }) : t('No audits');

    if (!list.length) {
      rowsEl.innerHTML = `<tr><td colspan="6" class="salm-empty">${t('No stock audits yet. Start one to count what is on the shelf.')}</td></tr>`;
    } else {
      rowsEl.innerHTML = list.map((a) => `
        <tr data-id="${a.id}">
          <td class="salm-ref"><i class="fa-solid fa-clipboard-check"></i>${esc(a.audit_number)}</td>
          <td class="salm-muted-cell">${fmtDate(a.audit_date)}</td>
          <td class="salm-muted-cell">${a.lines_count ?? 0}</td>
          <td>${auditStatusBadge(a.status)}</td>
          <td class="salm-muted-cell">${esc(a.notes || '-')}</td>
          <td><div class="salm-row-actions"><button title="${t('Open')}"><i class="fa-solid fa-${a.status === 'finalized' ? 'eye' : 'pen'}"></i></button></div></td>
        </tr>`).join('');
      rowsEl.querySelectorAll('tr[data-id]').forEach((tr) => tr.addEventListener('click', () => openAuditSheet(Number(tr.dataset.id))));
    }
    renderPagination(document.getElementById('aud-pagination'), res.body.meta, loadStockAudits);
  }

  function openNewAuditForm() {
    const today = new Date();
    const ymd = `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}-${String(today.getDate()).padStart(2, '0')}`;
    openDetail({
      title: t('New Stock Audit'),
      bodyHtml: `
        <p class="aud-hint">${t('Starting an audit takes a snapshot of the current stock of every active product. You then count each product and enter what you find.')}</p>
        <div class="qf-grid aud-new-grid">
          <label class="qf-field"><span>${t('Audit date')} *</span><input type="date" id="aud-new-date" value="${ymd}"></label>
          <label class="qf-field aud-span2"><span>${t('Notes')}</span><textarea id="aud-new-notes" rows="2" maxlength="2000" placeholder="${t('e.g. Month-end count (optional)')}"></textarea></label>
        </div>`,
      footHtml: `
        <button class="salm-btn-ghost" id="aud-new-cancel" type="button">${t('Cancel')}</button>
        <button class="salm-btn-primary" id="aud-new-save" type="button"><i class="fa-solid fa-play"></i> ${t('Start Audit')}</button>`,
    });
    document.getElementById('aud-new-cancel').addEventListener('click', closeDetail);
    document.getElementById('aud-new-save').addEventListener('click', async () => {
      const date = document.getElementById('aud-new-date').value;
      if (!date) { showToast(t('Pick the audit date.'), 'error'); return; }
      const btn = document.getElementById('aud-new-save');
      btn.disabled = true;
      btn.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> ${t('Starting…')}`;
      const res = await API.createStockAudit({ audit_date: date, notes: document.getElementById('aud-new-notes').value.trim() || null });
      if (res.status !== 201 && res.status !== 200) {
        btn.disabled = false;
        btn.innerHTML = `<i class="fa-solid fa-play"></i> ${t('Start Audit')}`;
        const first = res.body?.errors ? Object.values(res.body.errors)[0]?.[0] : null;
        showToast(t(first || res.body?.message || 'Could not start the audit.'), 'error');
        return;
      }
      closeDetail();
      showToast(t('{label} started.', { label: res.body.data.audit_number }), 'success');
      openAuditSheet(res.body.data.id, res.body.data);
    });
    setTimeout(() => document.getElementById('aud-new-date')?.focus(), 60);
  }

  // ── Count sheet ─────────────────────────────────────────────────────────
  async function openAuditSheet(id, preloaded = null) {
    closeDetail();
    sectionBody.innerHTML = `<div class="salm-loading">${t('Loading…')}</div>`;
    let audit = preloaded && Array.isArray(preloaded.lines) ? preloaded : null;
    if (!audit) {
      const res = await API.stockAudit(id);
      if (res.status !== 200) {
        sectionBody.innerHTML = `<div class="salm-empty">${t('Could not load the audit ({reason}).', { reason: t(res.body?.message) || res.status })}</div>`;
        return;
      }
      audit = res.body.data;
    }
    auditSheet = { audit, dirty: new Map(), filter: 'all', q: '' };
    paintAuditSheet();
  }

  function paintAuditSheet() {
    const { audit } = auditSheet;
    const locked = audit.status === 'finalized';

    sectionBody.innerHTML = `
      <div class="inv-detail-header qf-form-header">
        <button class="inv-back-btn" id="aud-back"><i class="fa-solid fa-arrow-left"></i> ${t('All audits')}</button>
        <span class="inv-detail-breadcrumb">${esc(audit.audit_number)} · ${fmtDate(audit.audit_date)}</span>
        ${auditStatusBadge(audit.status)}
      </div>
      ${audit.notes ? `<p class="aud-hint">${esc(audit.notes)}</p>` : ''}
      <div class="salm-kpi-bar" id="aud-kpis"></div>
      <div class="salm-toolbar">
        <div class="salm-search"><i class="fa-solid fa-barcode"></i><input id="aud-search" type="text" placeholder="${t('Scan a barcode or search a product…')}" autocomplete="off"></div>
        <div class="aud-filter" id="aud-filter">
          <button type="button" data-f="all" class="active">${t('All')}</button>
          <button type="button" data-f="uncounted">${t('Not counted')}</button>
          <button type="button" data-f="variance">${t('With difference')}</button>
        </div>
      </div>
      <div class="salm-table-card aud-table-card"><table class="salm-table aud-table">
        <thead><tr><th>${t('Product')}</th><th>${t('SKU')}</th><th class="aud-num">${t('Expected')}</th><th class="aud-num">${t('Counted')}</th><th class="aud-num">${t('Difference')}</th><th>${t('Note')}</th></tr></thead>
        <tbody id="aud-lines"></tbody>
      </table></div>
      <div class="qf-actions">
        ${locked ? '' : `
          <button class="salm-btn-ghost danger" id="aud-delete" type="button"><i class="fa-solid fa-trash"></i> ${t('Delete')}</button>
          <button class="salm-btn-ghost" id="aud-save" type="button"><i class="fa-solid fa-floppy-disk"></i> ${t('Save')}</button>
          <button class="salm-btn-primary" id="aud-finalize" type="button"><i class="fa-solid fa-check-double"></i> ${t('Finalize')}</button>`}
      </div>`;

    document.getElementById('aud-back').addEventListener('click', async () => {
      if (await confirmLeaveAudit()) renderStockAudits();
    });

    const searchEl = document.getElementById('aud-search');
    searchEl.addEventListener('input', debounce(() => { auditSheet.q = searchEl.value.trim(); paintAuditLines(); }, 200));
    // Enter (a barcode scanner sends one) jumps to the exact SKU match, or the only match.
    searchEl.addEventListener('keydown', (e) => {
      if (e.key !== 'Enter') return;
      e.preventDefault();
      const code = searchEl.value.trim().toLowerCase();
      if (!code) return;
      const lines = auditSheet.audit.lines || [];
      let hit = lines.find((l) => (l.sku || '').toLowerCase() === code);
      if (!hit) {
        const matches = lines.filter((l) => (l.product_name || '').toLowerCase().includes(code) || (l.sku || '').toLowerCase().includes(code));
        if (matches.length === 1) hit = matches[0];
      }
      if (!hit) { showToast(t('No product matches "{code}".', { code: searchEl.value.trim() }), 'error'); return; }
      auditSheet.q = ''; searchEl.value = '';
      if (auditSheet.filter !== 'all') setAuditFilter('all'); else paintAuditLines();
      const input = sectionBody.querySelector(`.aud-count-input[data-id="${hit.id}"]`);
      if (input) { input.scrollIntoView({ block: 'center' }); input.focus(); input.select(); }
    });

    document.querySelectorAll('#aud-filter button').forEach((b) => b.addEventListener('click', () => setAuditFilter(b.dataset.f)));

    if (!locked) {
      document.getElementById('aud-save').addEventListener('click', () => saveAuditLines());
      document.getElementById('aud-finalize').addEventListener('click', finalizeAudit);
      document.getElementById('aud-delete').addEventListener('click', deleteAudit);
    }

    paintAuditLines();
    paintAuditKpis();
    if (!locked) setTimeout(() => searchEl.focus(), 60);
  }

  function setAuditFilter(f) {
    auditSheet.filter = f;
    document.querySelectorAll('#aud-filter button').forEach((b) => b.classList.toggle('active', b.dataset.f === f));
    paintAuditLines();
  }

  function visibleAuditLines() {
    const { audit, filter, q } = auditSheet;
    const needle = q.toLowerCase();
    return (audit.lines || []).filter((l) => {
      if (needle && !(l.product_name || '').toLowerCase().includes(needle) && !(l.sku || '').toLowerCase().includes(needle)) return false;
      const v = auditVariance(l);
      if (filter === 'uncounted') return v === null;
      if (filter === 'variance') return v !== null && v !== 0;
      return true;
    });
  }

  function varianceCell(line) {
    const v = auditVariance(line);
    if (v === null) return '<span class="aud-var">-</span>';
    if (v === 0) return '<span class="aud-var ok"><i class="fa-solid fa-check"></i></span>';
    return `<span class="aud-var ${v > 0 ? 'up' : 'down'}">${v > 0 ? '+' : ''}${fmtQty(v)}</span>`;
  }

  function paintAuditLines() {
    const tbody = document.getElementById('aud-lines');
    if (!tbody) return;
    const locked = auditSheet.audit.status === 'finalized';
    const lines = visibleAuditLines();

    if (!lines.length) {
      tbody.innerHTML = `<tr><td colspan="6" class="salm-empty">${(auditSheet.audit.lines || []).length ? t('No products match.') : t('This audit has no products.')}</td></tr>`;
      return;
    }

    tbody.innerHTML = lines.map((l) => `
      <tr data-line="${l.id}">
        <td><strong>${esc(l.product_name)}</strong>${l.unit ? ` <small class="gcm-muted">${esc(l.unit)}</small>` : ''}</td>
        <td class="salm-muted-cell">${esc(l.sku || '-')}</td>
        <td class="aud-num">${fmtQty(l.expected_qty)}</td>
        <td class="aud-num">${locked
          ? (fmtQty(l.counted_qty) || '-')
          : `<input type="number" class="aud-count-input" data-id="${l.id}" min="0" step="any" value="${fmtQty(l.counted_qty)}" placeholder="-">`}</td>
        <td class="aud-num" data-var>${varianceCell(l)}</td>
        <td>${locked
          ? `<span class="salm-muted-cell">${esc(l.notes || '')}</span>`
          : `<input type="text" class="aud-note-input" data-id="${l.id}" maxlength="500" value="${esc(l.notes || '')}">`}</td>
      </tr>`).join('');

    if (locked) return;

    const byId = (id) => (auditSheet.audit.lines || []).find((x) => x.id === id);
    const markDirty = (line) => auditSheet.dirty.set(line.id, { counted_qty: line.counted_qty === '' ? null : line.counted_qty, notes: line.notes || null });

    tbody.querySelectorAll('.aud-count-input').forEach((input) => {
      input.addEventListener('input', () => {
        const line = byId(Number(input.dataset.id));
        const raw = input.value.trim();
        line.counted_qty = raw === '' ? null : Math.max(0, Number(raw));
        markDirty(line);
        input.closest('tr').querySelector('[data-var]').innerHTML = varianceCell(line);
        paintAuditKpis();
      });
      // Enter moves to the next product's count box, like a spreadsheet.
      input.addEventListener('keydown', (e) => {
        if (e.key !== 'Enter') return;
        e.preventDefault();
        const all = [...tbody.querySelectorAll('.aud-count-input')];
        const next = all[all.indexOf(input) + 1];
        if (next) { next.focus(); next.select(); } else document.getElementById('aud-search')?.focus();
      });
    });
    tbody.querySelectorAll('.aud-note-input').forEach((input) => {
      input.addEventListener('input', () => {
        const line = byId(Number(input.dataset.id));
        line.notes = input.value;
        markDirty(line);
        paintAuditKpis();
      });
    });
  }

  function paintAuditKpis() {
    const el = document.getElementById('aud-kpis');
    if (!el) return;
    const lines = auditSheet.audit.lines || [];
    let counted = 0; let diff = 0; let up = 0; let down = 0;
    lines.forEach((l) => {
      const v = auditVariance(l);
      if (v === null) return;
      counted++;
      if (v !== 0) diff++;
      if (v > 0) up += v; else down += v;
    });
    const unsaved = auditSheet.dirty.size;
    el.innerHTML = `
      <div class="salm-kpi-item"><span class="salm-kpi-label">${t('Counted')}</span><span class="salm-kpi-val">${counted} / ${lines.length}</span></div>
      <div class="salm-kpi-item"><span class="salm-kpi-label">${t('With difference')}</span><span class="salm-kpi-val">${diff}</span></div>
      <div class="salm-kpi-item"><span class="salm-kpi-label">${t('Extra found')}</span><span class="salm-kpi-val aud-var up">+${fmtQty(up)}</span></div>
      <div class="salm-kpi-item"><span class="salm-kpi-label">${t('Missing')}</span><span class="salm-kpi-val aud-var down">${fmtQty(down)}</span></div>
      ${unsaved ? `<div class="salm-kpi-item"><span class="salm-kpi-label">${t('Unsaved')}</span><span class="salm-kpi-val aud-unsaved">${unsaved}</span></div>` : ''}`;
  }

  // Sends only the changed lines. Returns true when everything is saved.
  async function saveAuditLines({ quiet = false } = {}) {
    if (!auditSheet) return false;
    if (!auditSheet.dirty.size) { if (!quiet) showToast(t('Nothing to save.')); return true; }
    const btn = document.getElementById('aud-save');
    if (btn) { btn.disabled = true; btn.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> ${t('Saving…')}`; }
    const payload = Object.fromEntries(auditSheet.dirty);
    const res = await API.saveStockAuditLines(auditSheet.audit.id, payload);
    if (btn) { btn.disabled = false; btn.innerHTML = `<i class="fa-solid fa-floppy-disk"></i> ${t('Save')}`; }
    if (res.status !== 200) {
      const first = res.body?.errors ? Object.values(res.body.errors)[0]?.[0] : null;
      showToast(t(first || res.body?.message || 'Could not save the counts.'), 'error');
      return false;
    }
    auditSheet.dirty.clear();
    if (res.body?.data?.lines) auditSheet.audit.lines = res.body.data.lines;
    paintAuditKpis();
    if (!quiet) showToast(t('Counts saved.'), 'success');
    return true;
  }

  let auditFinalizing = false;
  async function finalizeAudit() {
    if (auditFinalizing) return;
    const lines = auditSheet.audit.lines || [];
    const counted = lines.filter((l) => auditVariance(l) !== null);
    if (!counted.length) {
      await zeebrooAlert(t('Enter the counted quantity for at least one product before finalizing.'), { tone: 'warning', title: t('Nothing counted') });
      return;
    }
    const diff = counted.filter((l) => auditVariance(l) !== 0).length;
    const msg = t('Finalize {label}? The stock of {n} products with a difference will be set to the counted quantity. Products you did not count stay as they are. This cannot be undone.', { label: auditSheet.audit.audit_number, n: diff });
    auditFinalizing = true;
    try {
      if (!await zeebrooConfirm(msg, { okText: t('Finalize'), tone: 'primary' })) return;
      if (!await saveAuditLines({ quiet: true })) return;
      const btn = document.getElementById('aud-finalize');
      if (btn) { btn.disabled = true; btn.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> ${t('Finalizing…')}`; }
      const res = await API.finalizeStockAudit(auditSheet.audit.id);
      if (res.status !== 200) {
        if (btn) { btn.disabled = false; btn.innerHTML = `<i class="fa-solid fa-check-double"></i> ${t('Finalize')}`; }
        showToast(t(res.body?.message || 'Could not finalize the audit.'), 'error');
        return;
      }
      showToast(t('{label} finalized. Stock updated.', { label: auditSheet.audit.audit_number }), 'success');
      openAuditSheet(auditSheet.audit.id);
    } finally {
      auditFinalizing = false;
    }
  }

  async function deleteAudit() {
    const label = auditSheet.audit.audit_number;
    if (!await zeebrooConfirm(t('Delete {label}? The counts entered so far will be lost.', { label }), { okText: t('Delete'), tone: 'danger' })) return;
    const res = await API.deleteStockAudit(auditSheet.audit.id);
    if (res.status !== 200) { showToast(t(res.body?.message || 'Could not delete the audit.'), 'error'); return; }
    auditSheet = null;
    showToast(t('{label} deleted.', { label }), 'success');
    renderStockAudits();
  }

  // ── Dialog shell: build the DOM, wire close/back handlers, show it ──────
  // opts (optional, used by the notification bell, js/notifications.js):
  //   { section: 'purchase-orders' | 'cheques' | ..., purchaseId } opens that
  //   section, then that purchase order's detail on top.
  function openStockModal(opts) {
    if (document.getElementById('stkm-modal-backdrop')) return;
    const jump = opts && typeof opts === 'object' && !(opts instanceof Event) ? opts : {};

    const returnFocusTo = document.activeElement;

    const el = document.createElement('div');
    el.className = 'salm-modal-backdrop';
    el.id = 'stkm-modal-backdrop';
    el.setAttribute('role', 'dialog');
    el.setAttribute('aria-modal', 'true');
    el.setAttribute('aria-labelledby', 'stkm-modal-title');
    el.innerHTML = `
      <div class="salm-modal-card">
        <div class="salm-modal-head">
          <span class="salm-modal-head-icon"><i class="fa-solid fa-warehouse"></i></span>
          <div class="salm-modal-head-text">
            <h2 id="stkm-modal-title">${t('Stock')}</h2>
            <p>${t('Track stock levels, batches, and adjustments.')}</p>
          </div>
          <button class="salm-modal-close" type="button" aria-label="${t('Close')}"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div class="salm-modal-body">
          <div id="stk-home-view">
            <div class="salm-grid" id="stk-grid"></div>
          </div>

          <div id="stk-section-view" style="display:none">
            <div class="inv-detail-header">
              <button class="inv-back-btn" id="stk-section-back"><i class="fa-solid fa-arrow-left"></i> ${t('Stock')}</button>
              <span class="inv-detail-breadcrumb" id="stk-section-title"></span>
            </div>
            <p class="sales-section-desc" id="stk-section-desc"></p>
            <div id="stk-section-body"></div>
          </div>
        </div>

        <div class="salm-detail-popup" id="stk-detail-view">
          <div class="salm-detail-popup-card" role="dialog" aria-labelledby="stk-detail-title">
            <div class="salm-detail-popup-head">
              <span class="salm-detail-popup-title" id="stk-detail-title"></span>
              <button class="salm-modal-close" id="stk-detail-back" type="button" aria-label="${t('Close')}"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <div id="stk-detail-body"></div>
            <div class="salm-detail-foot" id="stk-detail-foot"></div>
          </div>
        </div>
      </div>
      <div class="salm-toast" id="stkm-toast"></div>`;
    document.body.appendChild(el);

    cardEl = el.querySelector('.salm-modal-card');
    homeView = document.getElementById('stk-home-view');
    sectionView = document.getElementById('stk-section-view');
    detailView = document.getElementById('stk-detail-view');
    sectionTitleEl = document.getElementById('stk-section-title');
    sectionDescEl = document.getElementById('stk-section-desc');
    sectionBody = document.getElementById('stk-section-body');
    detailTitleEl = document.getElementById('stk-detail-title');
    detailBody = document.getElementById('stk-detail-body');
    detailFoot = document.getElementById('stk-detail-foot');
    toastEl = document.getElementById('stkm-toast');

    function close() {
      document.removeEventListener('keydown', onKey, true);
      el.classList.remove('open');
      setTimeout(() => el.remove(), 200);
      if (returnFocusTo && returnFocusTo.focus) returnFocusTo.focus();
      closeModal = null;
      auditSheet = null;
    }
    closeModal = close;

    // An open Stock Audit count sheet with unsaved counts asks first.
    async function tryClose() {
      if (await confirmLeaveAudit()) close();
    }

    function onKey(e) {
      if (e.key !== 'Escape') return;
      if (document.querySelector('.zc-backdrop.open, .zc-overlay.open')) return; // let a confirm dialog handle it
      if (document.getElementById('dpp-backdrop')) return; // the print preview (js/doc-print.js) closes first
      e.preventDefault();
      e.stopPropagation();
      if (detailView.classList.contains('open')) { closeDetail(); return; }
      tryClose();
    }

    el.querySelector('.salm-modal-close').addEventListener('click', tryClose);
    el.addEventListener('mousedown', (e) => { if (e.target === el) tryClose(); });
    document.addEventListener('keydown', onKey, true);

    document.getElementById('stk-section-back').addEventListener('click', async () => {
      if (await confirmLeaveAudit()) goHome();
    });
    document.getElementById('stk-detail-back').addEventListener('click', closeDetail);
    detailView.addEventListener('mousedown', (e) => { if (e.target === detailView) closeDetail(); });

    requestAnimationFrame(() => el.classList.add('open'));
    goHome();
    if (jump.section && VIEWS[jump.section]) openSection(jump.section);
    if (jump.purchaseId) openPurchaseOrderDetail(Number(jump.purchaseId));
  }

  window.openStockModal = openStockModal;
  // Called by the Settings dialog after saving, so a changed "Default Pay
  // From" (or currency, etc.) takes effect next time Stock is opened,
  // instead of staying cached for the rest of the app session.
  window.invalidateStockSettingsCache = () => { settingsLoaded = false; };
})();
