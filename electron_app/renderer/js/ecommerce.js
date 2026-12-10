'use strict';

// ── E-Commerce tab: online store back office ────────────────────────────────
// Dashboard · Web Orders · Online Products, plus two windows from the ribbon:
// Store Setup (store settings + payment options) and Website Design
// (website builder + homepage slider).
// Server side: Modules/Ecommerce (routes/api.php → /api/v1/pos/ecom/*), public
// storefront at /shop/{slug}. Relies on app.js globals ($, $$, API, escHtml,
// formatMoney, toast, activateTab).
const Ecom = (() => {
  const STATUS = {
    pending:    { label: 'Pending',    icon: 'fa-hourglass-half' },
    confirmed:  { label: 'Confirmed',  icon: 'fa-circle-check' },
    processing: { label: 'Processing', icon: 'fa-gears' },
    shipped:    { label: 'Shipped',    icon: 'fa-truck-fast' },
    delivered:  { label: 'Delivered',  icon: 'fa-box-open' },
    cancelled:  { label: 'Cancelled',  icon: 'fa-ban' },
  };
  const PAY_STATUS = {
    unpaid:   { label: 'Unpaid',   icon: 'fa-clock' },
    paid:     { label: 'Paid',     icon: 'fa-check' },
    refunded: { label: 'Refunded', icon: 'fa-rotate-left' },
  };
  const PAY_METHOD = { cod: 'Cash on delivery', bank_transfer: 'Bank transfer', stripe: 'Stripe (card)', payhere: 'PayHere' };
  const SWATCHES   = ['#7c3aed', '#2563eb', '#0891b2', '#059669', '#ca8a04', '#ea580c', '#dc2626', '#db2777', '#111827'];
  const GW_HELP    = {
    stripe:  { url: 'https://dashboard.stripe.com/apikeys', text: 'Find your keys in Stripe Dashboard → Developers → API keys.' },
    payhere: { url: 'https://www.payhere.lk/merchant/', text: 'Merchant ID & secret: PayHere → Settings → Domains & Credentials (add your store domain).' },
  };

  const s = {
    view: 'dashboard',
    store: null,
    ordQ: '', ordStatus: '', ordPage: 1,
    lstQ: '', lstState: '', lstCat: '', listings: [], categories: [],
    candidates: [], picked: new Set(),
    order: null,
    logoUrl: null, bannerUrl: null,
    dz: { cat: null, saved: null, draft: null }, // website builder: catalog + saved/draft {template, layout, theme_color}
    slides: [], slideImg: null,
    gateways: [],
    setupSec: 'website',   // section shown in the Store Setup window
    designSec: 'style',    // section shown in the Website Design window
    settingsSaved: null,   // JSON of the store settings as last loaded/saved (dirty check)
  };

  // ── Helpers ───────────────────────────────────────────────────────────────
  const esc   = v => escHtml(v ?? '');
  const money = n => formatMoney(n, { currency: s.store?.currency || state.currency });
  const debounce = (fn, ms = 300) => { let t; return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); }; };
  const fmtDate = iso => {
    if (!iso) return '-';
    const d = new Date(iso);
    return d.toLocaleDateString(undefined, { month: 'short', day: 'numeric' }) + ' ' +
           d.toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' });
  };
  const pill = (map, key) => {
    const m = map[key] || { label: key, icon: 'fa-circle' };
    return `<span class="ecom-st ecom-st-${esc(key)}"><i class="fa ${m.icon}"></i> ${esc(m.label)}</span>`;
  };
  const errMsg = (res, fallback) => {
    const errs = res.body?.errors;
    return (errs && Object.values(errs)[0]?.[0]) || res.body?.message || fallback;
  };
  function alertEl(sel, msg, ok) {
    const el = $(sel);
    if (!el) return;
    el.textContent   = msg || '';
    el.style.display = msg ? '' : 'none';
    el.style.color   = ok ? '#10b981' : '#ef4444';
  }
  const numOrNull = sel => { const v = ($(sel).value || '').trim(); return v === '' ? null : Number(v); };
  const strOrNull = sel => ($(sel).value || '').trim() || null;

  // ── Store header (status pill, website link) ────────────────────────────
  function applyStore(store) {
    s.store = store;
    const pillEl = $('#ecom-status-pill');
    if (pillEl) {
      pillEl.classList.toggle('live', !!store?.is_published);
      pillEl.innerHTML = `<span class="ecom-site-dot"></span>${store?.is_published ? 'Live' : 'Offline'}`;
    }
    const pub = $('#ecom-hero-publish');
    if (pub) {
      pub.innerHTML = store?.is_published ? '<i class="fa fa-eye-slash"></i> Take Offline' : '<i class="fa fa-rocket"></i> Publish Store';
      pub.classList.toggle('svc-form-btn--primary', !store?.is_published);
    }
    if ($('#ecom-hero-name'))    $('#ecom-hero-name').textContent    = store?.name || 'Your online store';
    if ($('#ecom-hero-tagline')) $('#ecom-hero-tagline').textContent = store?.tagline || 'Sell your catalog products on your own website and manage every web order from here.';
    if ($('#ecom-hero-url'))     $('#ecom-hero-url').textContent     = store?.url || '';

    // Store Setup and Website Design windows: sidebar status card + title bar
    ['setup', 'design'].forEach(w => {
      if (!$(`#ecom-${w}-live`)) return;
      const live = !!store?.is_published;
      const url  = store?.url || '';
      $(`#ecom-${w}-live`).checked      = live;
      $(`#ecom-${w}-live`).closest('.ecom-side-live').classList.toggle('is-live', live);
      $(`#ecom-${w}-state`).textContent = live ? 'Store is live' : 'Store is offline';
      $(`#ecom-${w}-hint`).textContent  = live ? 'Customers can browse and order' : 'Only you can see it';
      $(`#ecom-${w}-url`).textContent   = url ? url.replace(/^https?:\/\//, '') : '-';
      $(`#ecom-${w}-url`).title         = url;
      $(`#ecom-${w}-sub`).innerHTML     = `${live ? '<span class="bp-live-pill"><i class="fa fa-circle"></i> Live</span>' : '<span class="bp-live-pill draft">Offline</span>'} ${esc(url.replace(/^https?:\/\//, ''))}`;
    });
  }

  // Sidebar switch in either window: publish / take offline straight away.
  // Keeps the Website section's "Store is live" box (and its saved copy) in step
  // so it doesn't show as an unsaved change.
  async function setLive(cb) {
    const want  = cb.checked;
    const label = cb.closest('.ecom-side-live');
    label?.classList.add('busy');
    const res = await API.ecomStoreUpdate({ is_published: want });
    label?.classList.remove('busy');
    if (res.status !== 200) { cb.checked = !want; toast(errMsg(res, 'Could not update the store.'), 'error'); return; }
    applyStore(res.body.data);
    const live = !!res.body.data.is_published;
    $('#ecom-s-published').checked = live;
    if (s.settingsSaved) {
      const snap = JSON.parse(s.settingsSaved);
      snap.is_published = live;
      s.settingsSaved = JSON.stringify(snap);
    }
    syncSetupNote();
    toast(live ? 'Your store is now live.' : 'Your store is now offline.', 'info');
  }

  async function ensureStore() {
    if (s.store) return s.store;
    const res = await API.ecomStore();
    if (res.status === 200) applyStore(res.body.data);
    return s.store;
  }

  async function visitWebsite() {
    const store = await ensureStore();
    if (!store?.url) { toast('Store website is not available yet.', 'error'); return; }
    if (!store.is_published) toast('Your store is offline - visitors will see a "coming soon" page until you publish it.', 'info');
    window.electronAPI.openExternal(store.url);
  }

  async function copyLink() {
    const store = await ensureStore();
    if (!store?.url) return;
    await window.electronAPI.copyToClipboard(store.url);
    toast('Store link copied to clipboard.', 'info');
  }

  async function togglePublish() {
    const store = await ensureStore();
    if (!store) return;
    const res = await API.ecomStoreUpdate({ is_published: !store.is_published });
    if (res.status !== 200) { toast(errMsg(res, 'Could not update the store.'), 'error'); return; }
    applyStore(res.body.data);
    toast(res.body.data.is_published ? 'Your store is now live.' : 'Your store is now offline.', 'info');
  }

  // ── View switching ────────────────────────────────────────────────────────
  const VIEWS = { dashboard: '#ecom-dashboard-view', orders: '#ecom-orders-view', products: '#ecom-products-view' };
  // Old tab names that now open a section of the Store Setup / Website Design window
  const SETUP_VIEWS  = { settings: 'website', payments: 'offline' };
  const DESIGN_VIEWS = { template: 'style', design: 'style', slider: 'slider' };

  function switchView(view) {
    if (SETUP_VIEWS[view])  { openSetup(SETUP_VIEWS[view]); return; }
    if (DESIGN_VIEWS[view]) { openDesign(DESIGN_VIEWS[view]); return; }
    if (!VIEWS[view]) view = 'dashboard';
    s.view = view;
    Object.entries(VIEWS).forEach(([k, sel]) => $(sel)?.classList.toggle('active', k === view));
    $$('[data-ecomview]').forEach(b => b.classList.toggle('active', b.dataset.ecomview === view));
    if (view === 'dashboard') loadDashboard();
    if (view === 'orders')    loadOrders();
    if (view === 'products')  loadListings();
  }

  // ── mac-style window open / close (shared by Store Setup and Website Design)
  const macIsOpen = sel => { const o = $(sel); return !!o && o.style.display === 'flex' && !o.classList.contains('mac-out'); };
  function macShow(o) {
    o.classList.remove('mac-out', 'mac-in');
    o.style.display = 'flex';
    void o.offsetWidth;
    o.classList.add('mac-in');
  }
  function macHide(o) {
    if (!o || o.style.display === 'none') return;
    o.classList.remove('mac-in');
    o.classList.add('mac-out');
    setTimeout(() => {
      if (!o.classList.contains('mac-out')) return; // reopened meanwhile
      o.classList.remove('mac-out');
      o.style.display = 'none';
    }, 190);
  }

  // ═══════════════════════════ STORE SETUP WINDOW ══════════════════════════
  // Ribbon → Store Setup. Sidebar on the left, one section at a time on the
  // right. Store settings sections share the footer Save button; payment
  // sections save from their own buttons.
  const SETUP_SECS = ['website', 'branding', 'contact', 'checkout', 'seo', 'pages', 'offline', 'gateways'];
  // Social link inputs: API key → input id. Policy pages: API key → textarea id.
  const SOCIAL_INPUTS = { facebook: 'fb', instagram: 'ig', tiktok: 'tt', youtube: 'yt', 'x-twitter': 'x', linkedin: 'li', pinterest: 'pin', telegram: 'tg' };
  const PAGE_KEYS     = ['shipping', 'returns', 'privacy', 'terms'];
  const OWN_SAVE   = {
    offline:  '<i class="fa fa-circle-info"></i> Each payment option has its own Save button',
    gateways: '<i class="fa fa-circle-info"></i> Each payment option has its own Save button',
  };

  const setupOpen = () => macIsOpen('#ecom-setup-modal');

  function setupSection(sec) {
    if (!SETUP_SECS.includes(sec)) sec = 'website';
    s.setupSec = sec;
    $$('#ecom-setup-modal [data-esec]').forEach(el => el.classList.toggle('active', el.dataset.esec === sec));
    $('#ecom-s-save').style.display = OWN_SAVE[sec] ? 'none' : '';
    const c = $('#ecom-setup-content');
    if (c) c.scrollTop = 0;
    $('#ecom-setup-modal .jt-nav-item.active')?.scrollIntoView({ block: 'nearest' });
    syncSetupNote();
  }

  const settingsDirty = () => !!s.settingsSaved && JSON.stringify(settingsBody()) !== s.settingsSaved;

  function syncSetupNote() {
    const note = $('#ecom-setup-note');
    if (!note) return;
    const dirty = settingsDirty();
    note.classList.toggle('dirty', dirty);
    note.innerHTML = dirty
      ? '<i class="fa fa-circle"></i> Unsaved store settings'
      : OWN_SAVE[s.setupSec]
        ? OWN_SAVE[s.setupSec]
        : `<i class="fa fa-circle-check"></i> All changes saved${s.store?.is_published ? ' - your store is live' : ''}`;
    const btn = $('#ecom-s-save');
    if (btn && !btn.dataset.busy) btn.disabled = !dirty;
  }

  async function openSetup(sec) {
    const o = $('#ecom-setup-modal');
    if (!o) return;
    const wasOpen = setupOpen();
    if (!wasOpen) macShow(o);
    setupSection(typeof sec === 'string' ? sec : (wasOpen ? s.setupSec : 'website'));
    if (!wasOpen) await loadSetup();
  }

  async function loadSetup() {
    s.settingsSaved = null;
    syncSetupNote();
    await Promise.all([loadSettings(), loadGateways()]);
    syncSetupNote();
  }

  // Minimal in-app confirm (never the native confirm() box). Resolves true/false.
  const ask = (title, message, confirmText, danger = true) =>
    appConfirm({ minimal: true, danger, title, message, confirmText, cancelText: 'Cancel' });
  const askDiscard = what => ask('Discard changes?', `Your ${what} are not saved yet. If you continue they will be lost.`, 'Discard');

  async function closeSetup() {
    if (settingsDirty() && !(await askDiscard('store settings'))) return;
    macHide($('#ecom-setup-modal'));
    s.settingsSaved = null;
  }

  // ═══════════════════════════ WEBSITE DESIGN WINDOW ═══════════════════════
  // Ribbon → Website Design. Website builder (look + colour + one variant per
  // part: navbar, hero, slide design, product card, shop, product page, cart,
  // checkout, footer) and the homepage slider. Builder changes are a draft until "Save design".
  const BUILD_SECS = ['style', 'header', 'hero', 'slide', 'card', 'shop', 'product', 'cart', 'checkout', 'footer', 'blocks'];

  const designOpen = () => macIsOpen('#ecom-design-modal');

  function designSection(sec) {
    if (sec === 'template') sec = 'style'; // old name
    if (!BUILD_SECS.includes(sec) && sec !== 'slider') sec = 'style';
    s.designSec = sec;
    $$('#ecom-design-modal .jt-nav-item[data-dsec]').forEach(el => el.classList.toggle('active', el.dataset.dsec === sec));
    const pane = sec === 'slider' ? 'slider' : 'build';
    $$('#ecom-design-modal [data-dpane]').forEach(el => el.classList.toggle('active', el.dataset.dpane === pane));
    const c = $('#ecom-design-content');
    if (c) c.scrollTop = 0;
    $('#ecom-design-modal .jt-nav-item.active')?.scrollIntoView({ block: 'nearest' });
    renderBuilder();
    syncDesignNote();
  }

  const designDirty = () => !!s.dz.saved && JSON.stringify(s.dz.draft) !== JSON.stringify(s.dz.saved);

  function syncDesignNote() {
    const note = $('#ecom-design-note');
    if (!note) return;
    const dirty = designDirty();
    note.classList.toggle('dirty', dirty);
    note.innerHTML = dirty
      ? '<i class="fa fa-circle"></i> Unsaved design changes'
      : s.designSec === 'slider'
        ? '<i class="fa fa-circle-info"></i> Slide changes save straight away'
        : '<i class="fa fa-circle-check"></i> Your website shows this design';
    const btn = $('#ecom-tpl-save');
    if (btn && !btn.dataset.busy) btn.disabled = !dirty;
    const reset = $('#ecom-design-reset');
    if (reset) reset.style.display = dirty ? '' : 'none';
  }

  async function openDesign(sec) {
    const o = $('#ecom-design-modal');
    if (!o) return;
    const wasOpen = designOpen();
    if (!wasOpen) macShow(o);
    designSection(typeof sec === 'string' ? sec : (wasOpen ? s.designSec : 'style'));
    if (!wasOpen) { PV.key = null; await loadDesign(); }
  }

  const loadDesign  = () => Promise.all([ensureStore(), loadTemplates(), loadSlides()]);
  async function closeDesign() {
    if (designDirty() && !(await askDiscard('design changes'))) return;
    macHide($('#ecom-design-modal'));
    clearTimeout(PV.timer);
    if (s.dz.saved) s.dz.draft = structuredClone(s.dz.saved);
  }

  function open(view, extra) {
    activateTab('ecommerce');
    switchView(view);
    extra?.();
  }

  // ═══════════════════════════ DASHBOARD ═══════════════════════════════════
  async function loadDashboard() {
    const res = await API.ecomDashboard();
    if (res.status !== 200) {
      $('#ecom-recent-body').innerHTML = `<tr><td colspan="5" class="ecom-empty" style="color:#ef4444">${esc(errMsg(res, 'Failed to load the store dashboard.'))}</td></tr>`;
      return;
    }
    const d = res.body.data;
    applyStore(d.store);
    $('#ecom-kpi-rev30').textContent   = money(d.revenue_30d);
    $('#ecom-kpi-rev').textContent     = money(d.revenue_total);
    $('#ecom-kpi-today').textContent   = d.orders_today;
    $('#ecom-kpi-pending').textContent = d.pending_orders;
    $('#ecom-kpi-listed').textContent  = d.listed_products;
    setPendingBadge(d.pending_orders);

    renderChart(d.series || []);

    $('#ecom-status-list').innerHTML = Object.keys(STATUS).map(k =>
      `<div class="ecom-status-row">${pill(STATUS, k)}<strong>${d.status_counts?.[k] ?? 0}</strong></div>`).join('');

    const top = d.top_products || [];
    $('#ecom-top-list').innerHTML = top.length
      ? top.map((p, i) => `<div class="ecom-status-row"><span>${i + 1}. ${esc(p.name)} <span style="color:var(--text-muted)">× ${+p.quantity}</span></span><strong>${money(p.revenue)}</strong></div>`).join('')
      : '<div class="ecom-empty" style="padding:12px">No sales yet.</div>';

    const recent = d.recent_orders || [];
    const tbody  = $('#ecom-recent-body');
    tbody.innerHTML = recent.length
      ? recent.map(o => `
        <tr data-order="${o.id}" style="cursor:pointer">
          <td style="font-weight:600;font-size:12px">${esc(o.order_no)}</td>
          <td style="font-size:12px">${esc(o.customer_name)}</td>
          <td>${pill(STATUS, o.status)}</td>
          <td style="font-size:12px;color:var(--text-muted)">${fmtDate(o.placed_at)}</td>
          <td class="ecom-num" style="font-weight:600">${money(o.total)}</td>
        </tr>`).join('')
      : `<tr><td colspan="5" class="ecom-empty">${d.store?.is_published ? 'No web orders yet - share your store link to get your first sale.' : 'Publish your store and add products to start taking orders.'}</td></tr>`;
    tbody.querySelectorAll('[data-order]').forEach(tr => tr.addEventListener('click', () => openOrder(tr.dataset.order)));
  }

  function renderChart(series) {
    const chart = $('#ecom-chart');
    const tip   = $('#ecom-tip');
    const max   = Math.max(0, ...series.map(p => p.revenue));
    chart.querySelectorAll('.ecom-bar-hit').forEach(el => el.remove());
    series.forEach(p => {
      const hit = document.createElement('div');
      hit.className = 'ecom-bar-hit';
      const pct = max > 0 ? Math.max(2, (p.revenue / max) * 100) : 0;
      hit.innerHTML = `<div class="ecom-bar${p.revenue > 0 ? '' : ' zero'}" style="height:${pct}%"></div>`;
      hit.addEventListener('mouseenter', () => {
        const date = new Date(p.date + 'T00:00:00').toLocaleDateString(undefined, { weekday: 'short', month: 'short', day: 'numeric' });
        tip.innerHTML = `<b>${money(p.revenue)}</b>${date} · ${p.orders} order${p.orders === 1 ? '' : 's'}`;
        const r = hit.getBoundingClientRect(), c = chart.getBoundingClientRect();
        tip.style.left = (r.left - c.left + r.width / 2) + 'px';
        tip.style.top  = '0px';
        tip.style.display = 'block';
      });
      hit.addEventListener('mouseleave', () => { tip.style.display = 'none'; });
      chart.appendChild(hit);
    });
    const fmt = iso => iso ? new Date(iso + 'T00:00:00').toLocaleDateString(undefined, { month: 'short', day: 'numeric' }) : '';
    $('#ecom-axis-start').textContent = fmt(series[0]?.date);
    $('#ecom-axis-end').textContent   = fmt(series[series.length - 1]?.date);
    $('#ecom-chart-sum').textContent  = `${series.reduce((a, p) => a + p.orders, 0)} orders`;
  }

  function setPendingBadge(n) {
    const b = $('#ecom-pending-badge');
    if (!b) return;
    b.textContent   = n;
    b.style.display = n > 0 ? '' : 'none';
  }

  // ═══════════════════════════ ORDERS ══════════════════════════════════════
  async function loadOrders() {
    const tbody = $('#ecom-ord-body');
    tbody.innerHTML = '<tr><td colspan="10" class="ecom-empty">Loading…</td></tr>';
    $$('#ecom-ord-chips .ecom-chip').forEach(c => c.classList.toggle('active', c.dataset.status === s.ordStatus));

    const res = await API.ecomOrders(s.ordQ, s.ordStatus, s.ordPage);
    if (res.status !== 200) {
      tbody.innerHTML = `<tr><td colspan="10" class="ecom-empty" style="color:#ef4444">${esc(errMsg(res, 'Failed to load orders.'))}</td></tr>`;
      return;
    }
    const rows = res.body.data || [];
    const meta = res.body.meta || {};
    tbody.innerHTML = rows.length
      ? rows.map(o => `
        <tr>
          <td style="font-weight:600;font-size:12px">${esc(o.order_no)}</td>
          <td style="font-size:12px">${esc(o.customer_name)}${o.shipping_city ? `<div style="color:var(--text-muted);font-size:11px">${esc(o.shipping_city)}</div>` : ''}</td>
          <td style="font-size:12px;color:var(--text-muted)">${esc(o.customer_phone)}</td>
          <td style="font-size:12px">${o.items_count ?? '-'}</td>
          <td style="font-size:12px">${esc(PAY_METHOD[o.payment_method] || o.payment_method)}<div style="margin-top:2px">${pill(PAY_STATUS, o.payment_status)}</div></td>
          <td>${pill(STATUS, o.status)}</td>
          <td style="font-size:12px;color:var(--text-muted)">${fmtDate(o.placed_at)}</td>
          <td class="ecom-num" style="font-weight:600">${money(o.total)}</td>
          <td style="text-align:right"><button class="crm-card-btn" data-open="${o.id}" title="Open order"><i class="fa fa-eye"></i></button></td>
        </tr>`).join('')
      : `<tr><td colspan="10" class="ecom-empty">No ${s.ordStatus ? esc(STATUS[s.ordStatus]?.label.toLowerCase()) + ' ' : ''}orders found.</td></tr>`;
    tbody.querySelectorAll('[data-open]').forEach(b => b.addEventListener('click', () => openOrder(b.dataset.open)));

    const pager = $('#ecom-ord-pager');
    pager.innerHTML = (meta.last_page || 1) > 1
      ? `<span>Page ${meta.current_page} of ${meta.last_page} · ${meta.total} orders</span>
         <button class="svc-form-btn" data-pg="-1" ${meta.current_page <= 1 ? 'disabled' : ''} style="padding:3px 9px"><i class="fa fa-chevron-left"></i></button>
         <button class="svc-form-btn" data-pg="1" ${meta.current_page >= meta.last_page ? 'disabled' : ''} style="padding:3px 9px"><i class="fa fa-chevron-right"></i></button>`
      : (meta.total ? `<span>${meta.total} order${meta.total === 1 ? '' : 's'}</span>` : '');
    pager.querySelectorAll('[data-pg]').forEach(b => b.addEventListener('click', () => { s.ordPage += Number(b.dataset.pg); loadOrders(); }));
  }

  async function openOrder(id) {
    const modal = $('#ecom-order-modal');
    alertEl('#ecom-om-alert', '');
    $('#ecom-om-title').textContent = 'Loading…';
    $('#ecom-om-items').innerHTML = '';
    modal.style.display = '';
    const res = await API.ecomOrder(id);
    if (res.status !== 200) { alertEl('#ecom-om-alert', errMsg(res, 'Failed to load order.')); return; }
    fillOrder(res.body.data);
  }

  function fillOrder(o) {
    s.order = o;
    $('#ecom-om-title').innerHTML = `Order ${esc(o.order_no)} &nbsp;${pill(STATUS, o.status)}`;
    const field = (label, val, full) => `<div class="po-field${full ? ' full' : ''}"><label class="po-field-label">${label}</label><div style="font-size:12px;color:var(--text)">${val || '-'}</div></div>`;
    $('#ecom-om-customer').innerHTML =
      field('Customer', esc(o.customer_name)) +
      field('Placed', fmtDate(o.placed_at)) +
      field('Phone', esc(o.customer_phone)) +
      field('Email', o.customer_email ? `<a href="#" data-mail="${esc(o.customer_email)}">${esc(o.customer_email)}</a>` : '') +
      field('Delivery Address', esc([o.shipping_address, o.shipping_city].filter(Boolean).join(', ')), true) +
      field('Payment', esc(PAY_METHOD[o.payment_method] || o.payment_method) + ' ' + pill(PAY_STATUS, o.payment_status) +
        (o.payment_reference ? `<div style="color:var(--text-muted);font-size:11px;margin-top:2px">Ref: ${esc(o.payment_reference)}</div>` : '')) +
      (o.notes ? field('Customer Note', esc(o.notes)) : '');
    $('#ecom-om-customer').querySelector('[data-mail]')?.addEventListener('click', e => {
      e.preventDefault();
      window.electronAPI.openExternal('mailto:' + e.currentTarget.dataset.mail + '?subject=' + encodeURIComponent('Your order ' + o.order_no));
    });
    $('#ecom-om-items').innerHTML = (o.items || []).map(i => `
      <tr><td style="font-size:12px">${esc(i.name)}</td><td style="font-size:12px;color:var(--text-muted)">${esc(i.sku || '-')}</td>
      <td class="ecom-num">${money(i.unit_price)}</td><td class="ecom-num">${+i.quantity}</td><td class="ecom-num" style="font-weight:600">${money(i.line_total)}</td></tr>`).join('');
    $('#ecom-om-totals').innerHTML = `
      <div class="ecom-status-row"><span>Subtotal</span><span>${money(o.subtotal)}</span></div>
      <div class="ecom-status-row"><span>Shipping</span><span>${o.shipping_fee ? money(o.shipping_fee) : 'Free'}</span></div>
      <div class="ecom-status-row" style="font-size:14px;font-weight:800;border-top:1px solid var(--border-light);margin-top:4px;padding-top:6px"><span>Total</span><span>${money(o.total)}</span></div>`;
    $('#ecom-om-status').value   = o.status;
    $('#ecom-om-pay').value      = o.payment_status;
    $('#ecom-om-tracking').value = o.tracking_no || '';
    $('#ecom-om-note').value     = o.internal_note || '';
  }

  async function saveOrder() {
    if (!s.order) return;
    const btn = $('#ecom-om-save');
    btn.disabled = true;
    const res = await API.ecomOrderUpdate(s.order.id, {
      status:         $('#ecom-om-status').value,
      payment_status: $('#ecom-om-pay').value,
      tracking_no:    strOrNull('#ecom-om-tracking'),
      internal_note:  strOrNull('#ecom-om-note'),
    });
    btn.disabled = false;
    if (res.status !== 200) { alertEl('#ecom-om-alert', errMsg(res, 'Update failed.')); return; }
    fillOrder(res.body.data);
    alertEl('#ecom-om-alert', 'Order updated.', true);
    if (s.view === 'orders') loadOrders(); else if (s.view === 'dashboard') loadDashboard();
  }

  const closeOrder = () => { $('#ecom-order-modal').style.display = 'none'; s.order = null; };

  // ═══════════════════════════ ONLINE PRODUCTS ═════════════════════════════
  const catChips = cats => (cats && cats.length)
    ? cats.map(c => `<span class="ecom-cat-chip">${esc(c.name)}</span>`).join('')
    : '<span style="font-size:12px;color:var(--text-muted)">-</span>';

  // Categories are read live from the catalog (Inventory), so both dropdowns stay in sync with it.
  async function loadCategories() {
    const res = await API.ecomListingCategories();
    if (res.status !== 200) return;
    s.categories = res.body.data || [];
    const fill = (sel, current, countKey) => {
      const el = $(sel);
      if (!el) return;
      el.innerHTML = '<option value="">All categories</option>' + s.categories.map(c => {
        const label = c.parent_id ? `  ${c.name}` : c.name;
        return `<option value="${c.id}">${esc(label)} (${c[countKey]})</option>`;
      }).join('');
      el.value = s.categories.some(c => String(c.id) === String(current)) ? String(current) : '';
    };
    fill('#ecom-lst-cat', s.lstCat, 'online');
    fill('#ecom-add-cat', $('#ecom-add-cat')?.value || '', 'not_online');
  }

  async function loadListings() {
    const tbody = $('#ecom-lst-body');
    tbody.innerHTML = '<tr><td colspan="10" class="ecom-empty">Loading…</td></tr>';
    await ensureStore();
    loadCategories();
    const res = await API.ecomListings(s.lstQ, s.lstState, s.lstCat);
    if (res.status !== 200) {
      tbody.innerHTML = `<tr><td colspan="10" class="ecom-empty" style="color:#ef4444">${esc(errMsg(res, 'Failed to load online products.'))}</td></tr>`;
      return;
    }
    s.listings = res.body.data || [];
    if (!s.listings.length) {
      tbody.innerHTML = `<tr><td colspan="10" class="ecom-empty">${s.lstQ || s.lstState || s.lstCat ? 'No matching online products.' : 'No products on your website yet. Click <strong>Add Products</strong> to publish items from your catalog.'}</td></tr>`;
      return;
    }
    tbody.innerHTML = s.listings.map(l => `
      <tr>
        <td>${l.image_url ? `<img class="ecom-thumb" src="${esc(l.image_url)}" alt="">` : '<span class="ecom-thumb"><i class="fa fa-image"></i></span>'}</td>
        <td style="font-size:12px;font-weight:600">${esc(l.title)}${l.custom_title ? `<div style="font-weight:400;color:var(--text-muted);font-size:11px">${esc(l.product_name)}</div>` : ''}${l.product_active ? '' : '<div style="color:#ef4444;font-size:11px"><i class="fa fa-triangle-exclamation"></i> Product inactive - hidden on website</div>'}</td>
        <td style="font-size:12px;color:var(--text-muted)">${esc(l.sku || '-')}</td>
        <td>${catChips(l.categories)}</td>
        <td class="ecom-num" style="font-size:12px;color:var(--text-muted)">${money(l.base_price)}</td>
        <td class="ecom-num" style="font-size:12px;font-weight:600">${money(l.price)}${l.compare_at_price ? `<div style="font-weight:400;color:var(--text-muted);text-decoration:line-through;font-size:11px">${money(l.compare_at_price)}</div>` : ''}</td>
        <td class="ecom-num" style="font-size:12px;${l.stock_quantity > 0 ? '' : 'color:#ef4444'}">${+l.stock_quantity}</td>
        <td style="text-align:center"><label class="ecom-switch"><input type="checkbox" data-toggle="is_published" data-id="${l.id}" ${l.is_published ? 'checked' : ''}><span></span></label></td>
        <td style="text-align:center"><label class="ecom-switch"><input type="checkbox" data-toggle="is_featured" data-id="${l.id}" ${l.is_featured ? 'checked' : ''}><span></span></label></td>
        <td style="text-align:right;white-space:nowrap">
          <button class="crm-card-btn" data-edit="${l.id}" title="Edit"><i class="fa fa-pencil"></i></button>
          <button class="crm-card-btn" style="color:#ef4444" data-remove="${l.id}" title="Remove from website"><i class="fa fa-trash"></i></button>
        </td>
      </tr>`).join('');

    tbody.querySelectorAll('[data-toggle]').forEach(cb => cb.addEventListener('change', async () => {
      const res = await API.ecomListingUpdate(cb.dataset.id, { [cb.dataset.toggle]: cb.checked });
      if (res.status !== 200) { cb.checked = !cb.checked; toast(errMsg(res, 'Update failed.'), 'error'); }
    }));
    tbody.querySelectorAll('[data-edit]').forEach(b => b.addEventListener('click', () => openListing(s.listings.find(l => String(l.id) === b.dataset.edit))));
    tbody.querySelectorAll('[data-remove]').forEach(b => b.addEventListener('click', async () => {
      if (!(await ask('Remove from website?', 'This product will no longer show on your website. It stays in your catalog.', 'Remove'))) return;
      const res = await API.ecomListingDelete(b.dataset.remove);
      if (res.status === 200) loadListings(); else toast(errMsg(res, 'Remove failed.'), 'error');
    }));
  }

  function openListing(l) {
    if (!l) return;
    $('#ecom-lm-id').value         = l.id;
    $('#ecom-lm-product').innerHTML = `Catalog product: <strong>${esc(l.product_name)}</strong> · catalog price ${money(l.base_price)}`;
    $('#ecom-lm-title').value      = l.custom_title || '';
    $('#ecom-lm-price').value      = l.online_price ?? '';
    $('#ecom-lm-compare').value    = l.compare_at_price ?? '';
    $('#ecom-lm-desc').value       = l.description || '';
    $('#ecom-lm-published').checked = l.is_published;
    $('#ecom-lm-featured').checked  = l.is_featured;
    alertEl('#ecom-lm-alert', '');
    $('#ecom-lst-modal').style.display = '';
    setTimeout(() => $('#ecom-lm-price')?.focus(), 80);
  }

  async function saveListing() {
    const id   = $('#ecom-lm-id').value;
    const body = {
      title:            strOrNull('#ecom-lm-title'),
      online_price:     numOrNull('#ecom-lm-price'),
      compare_at_price: numOrNull('#ecom-lm-compare'),
      description:      strOrNull('#ecom-lm-desc'),
      is_published:     $('#ecom-lm-published').checked,
      is_featured:      $('#ecom-lm-featured').checked,
    };
    const effective = body.online_price ?? s.listings.find(l => String(l.id) === id)?.base_price ?? 0;
    if (body.compare_at_price !== null && body.compare_at_price <= effective) {
      alertEl('#ecom-lm-alert', 'Compare-at price should be higher than the web price.');
      return;
    }
    const btn = $('#ecom-lm-save');
    btn.disabled = true;
    const res = await API.ecomListingUpdate(id, body);
    btn.disabled = false;
    if (res.status !== 200) { alertEl('#ecom-lm-alert', errMsg(res, 'Save failed.')); return; }
    $('#ecom-lst-modal').style.display = 'none';
    loadListings();
  }

  // ── Add products picker ──────────────────────────────────────────────────
  function openAdd() {
    s.picked = new Set();
    $('#ecom-add-search').value = '';
    $('#ecom-add-cat').value    = '';
    $('#ecom-add-all').checked  = false;
    alertEl('#ecom-add-alert', '');
    updateAddBtn();
    $('#ecom-add-modal').style.display = '';
    loadCategories();
    loadCandidates();
    setTimeout(() => $('#ecom-add-search')?.focus(), 80);
  }

  async function loadCandidates() {
    const list = $('#ecom-add-list');
    list.innerHTML = '<div class="ecom-empty">Loading…</div>';
    const catId = $('#ecom-add-cat').value;
    const res = await API.ecomListingCandidates($('#ecom-add-search').value.trim(), catId);
    if (res.status !== 200) { list.innerHTML = `<div class="ecom-empty" style="color:#ef4444">${esc(errMsg(res, 'Failed to load products.'))}</div>`; return; }
    s.candidates = res.body.data || [];
    const cat = s.categories.find(c => String(c.id) === catId);
    $('#ecom-add-all-lbl').textContent = cat ? `Select all in "${cat.name}" (${s.candidates.length})` : 'Select all shown';
    $('#ecom-add-all').checked = s.candidates.length > 0 && s.candidates.every(p => s.picked.has(p.id));
    list.innerHTML = s.candidates.length
      ? s.candidates.map(p => `
        <label class="ecom-pick-row">
          <input type="checkbox" data-pick="${p.id}" ${s.picked.has(p.id) ? 'checked' : ''}>
          ${p.image_url ? `<img class="ecom-thumb" src="${esc(p.image_url)}" alt="">` : '<span class="ecom-thumb"><i class="fa fa-image"></i></span>'}
          <span style="flex:1;min-width:0">${esc(p.name)}<div style="color:var(--text-muted);font-size:11px">${esc(p.sku || 'No SKU')} · stock ${+p.stock_quantity}${(p.categories || []).length ? ' · ' + esc(p.categories.map(c => c.name).join(', ')) : ''}</div></span>
          <strong class="ecom-num">${money(p.unit_price)}</strong>
        </label>`).join('')
      : `<div class="ecom-empty">${catId ? 'Every active product in this category is already on your website.' : 'All active catalog products are already on your website.'}</div>`;
    list.querySelectorAll('[data-pick]').forEach(cb => cb.addEventListener('change', () => {
      const id = Number(cb.dataset.pick);
      cb.checked ? s.picked.add(id) : s.picked.delete(id);
      updateAddBtn();
    }));
  }

  function updateAddBtn() {
    const btn = $('#ecom-add-save');
    btn.disabled  = s.picked.size === 0;
    btn.innerHTML = `<i class="fa fa-cloud-arrow-up"></i> Publish ${s.picked.size} Product${s.picked.size === 1 ? '' : 's'}`;
  }

  async function saveAdd() {
    if (!s.picked.size) return;
    const btn = $('#ecom-add-save');
    btn.disabled = true;
    const res = await API.ecomListingsAdd([...s.picked]);
    btn.disabled = false;
    if (res.status !== 201) { alertEl('#ecom-add-alert', errMsg(res, 'Could not add products.')); return; }
    $('#ecom-add-modal').style.display = 'none';
    toast(`${res.body.data.added} product${res.body.data.added === 1 ? '' : 's'} published to your website.`, 'info');
    if (s.view === 'products') loadListings(); else open('products');
  }

  // ═══════════════════════════ STORE SETTINGS ══════════════════════════════
  async function loadSettings() {
    alertEl('#ecom-s-alert', '');
    const res = await API.ecomStore();
    if (res.status !== 200) { alertEl('#ecom-s-alert', errMsg(res, 'Failed to load store settings.')); return; }
    applyStore(res.body.data);
    fillSettings(res.body.data);
  }

  function setImage(kind, url) {
    if (kind === 'logo') s.logoUrl = url; else s.bannerUrl = url;
    const prev = $(`#ecom-s-${kind}-prev`);
    prev.style.backgroundImage = url ? `url("${url.replace(/"/g, '%22')}")` : '';
    prev.innerHTML = url ? '' : `<i class="fa ${kind === 'logo' ? 'fa-image' : 'fa-panorama'}"></i>`;
    syncSetupNote();
  }

  function fillSettings(st) {
    $('#ecom-s-published').checked = !!st.is_published;
    $('#ecom-s-name').value        = st.name || '';
    $('#ecom-s-slug').value        = st.slug || '';
    const prefix = (st.url || '').replace(/[^/]+$/, '') || '/shop/';
    $('#ecom-s-slug-prefix').textContent = prefix.replace(/^https?:\/\//, '');
    $('#ecom-s-slug-prefix').title = prefix;
    $('#ecom-s-tagline').value     = st.tagline || '';
    $('#ecom-s-about').value       = st.about || '';
    $('#ecom-s-announcement').value = st.announcement || '';
    $('#ecom-s-color').value       = st.theme_color || '#7c3aed';
    $('#ecom-s-color-hex').textContent = $('#ecom-s-color').value;
    setImage('logo', st.logo_url);
    setImage('banner', st.banner_url);
    $('#ecom-s-email').value       = st.contact_email || '';
    $('#ecom-s-phone').value       = st.contact_phone || '';
    $('#ecom-s-wa').value          = st.whatsapp_number || '';
    $('#ecom-s-wa-chat').checked   = st.whatsapp_chat !== false;
    $('#ecom-s-address').value     = st.address || '';
    $('#ecom-s-hours').value       = st.business_hours || '';
    $('#ecom-s-map').value         = st.map_url || '';
    PAGE_KEYS.forEach(k => { const ta = $(`#ecom-s-pg-${k}`); ta.value = st.pages?.[k] || ''; RichText.refresh(ta); });
    renderOwnPages(st.pages?.custom || []);
    $('#ecom-s-currency').value    = st.currency || '';
    $('#ecom-s-min').value         = st.min_order_amount ?? '';
    $('#ecom-s-ship').value        = st.shipping_flat_rate ?? 0;
    $('#ecom-s-free').value        = st.free_shipping_over ?? '';
    $('#ecom-s-seo-title').value   = st.seo_title || '';
    $('#ecom-s-seo-desc').value    = st.seo_description || '';
    const soc = st.social_links || {};
    Object.entries(SOCIAL_INPUTS).forEach(([k, id]) => { $(`#ecom-s-${id}`).value = soc[k] || ''; });
    s.settingsSaved = JSON.stringify(settingsBody());
    syncSetupNote();
  }

  async function uploadImage(kind) {
    const pick = await window.electronAPI.showOpenDialog({
      title: kind === 'logo' ? 'Choose store logo' : 'Choose store banner',
      filters: [{ name: 'Images', extensions: ['png', 'jpg', 'jpeg', 'webp', 'gif'] }],
      properties: ['openFile'],
    });
    if (pick?.canceled || !pick?.filePaths?.length) return;
    const btn = $(`#ecom-s-${kind}-up`);
    btn.disabled = true;
    btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Uploading…';
    const res = await window.electronAPI.apiUpload(API.ecomImageUploadPath, pick.filePaths[0]);
    btn.disabled = false;
    btn.innerHTML = '<i class="fa fa-upload"></i> Upload';
    if (res.status === 201 && res.body?.data?.length) setImage(kind, res.body.data[0].url);
    else toast(errMsg(res, 'Upload failed.'), 'error');
  }

  // ── Store pages: sample text ──────────────────────────────────────────────
  // A starter page built from the store details in the form (saved or not):
  // name, delivery charges, contact details and payment options. Common
  // defaults (7 day returns, 2 - 5 day delivery) are easy to edit afterwards.
  function pageSampleFacts() {
    const val  = sel => ($(sel)?.value || '').trim();
    const num  = sel => { const n = parseFloat(val(sel)); return Number.isFinite(n) ? n : null; };
    const cur  = val('#ecom-s-currency').toUpperCase() || s.store?.currency || state.currency;
    const amt  = n => formatMoney(n, { currency: cur });
    const card = (s.gateways || []).some(g => g.is_enabled && g.configured);
    const pay  = [
      s.store?.cod_enabled && 'cash on delivery',
      s.store?.bank_transfer_enabled && 'bank transfer',
      card && 'card payment online',
    ].filter(Boolean);
    const contact = [
      val('#ecom-s-phone') && `<li><strong>Phone:</strong> ${esc(val('#ecom-s-phone'))}</li>`,
      val('#ecom-s-wa') && `<li><strong>WhatsApp:</strong> ${esc(val('#ecom-s-wa'))}</li>`,
      val('#ecom-s-email') && `<li><strong>Email:</strong> <a href="mailto:${esc(val('#ecom-s-email'))}">${esc(val('#ecom-s-email'))}</a></li>`,
      val('#ecom-s-address') && `<li><strong>Address:</strong> ${esc(val('#ecom-s-address'))}</li>`,
      val('#ecom-s-hours') && `<li><strong>Opening hours:</strong> ${esc(val('#ecom-s-hours'))}</li>`,
    ].filter(Boolean);
    return {
      name: esc(val('#ecom-s-name') || s.store?.name || 'our store'),
      ship: num('#ecom-s-ship') || 0,
      free: num('#ecom-s-free'),
      min: num('#ecom-s-min'),
      amt, card,
      pay: pay.length ? pay.join(', ').replace(/, ([^,]*)$/, ' or $1') : null,
      contactHtml: contact.length ? `<ul>${contact.join('')}</ul>` : '<p>Use the details on our Contact page to reach us.</p>',
    };
  }

  function pageSample(key) {
    const f = pageSampleFacts();
    const samples = {
      shipping: () => `
        <p>Thank you for shopping with ${f.name}. This page explains where we deliver, how long it takes and what it costs.</p>
        <h2>Where we deliver</h2>
        <p>We deliver to home and office addresses across the country. If we cannot reach your area, we will contact you before sending your order.</p>
        <h2>Delivery times</h2>
        <ul>
          <li>Orders placed before 2 PM on a working day are packed the same day.</li>
          <li>Most orders arrive within 2 - 5 working days.</li>
          <li>Remote areas and public holidays can add a few extra days.</li>
        </ul>
        <h2>Delivery charges</h2>
        <ul>
          ${f.ship > 0 ? `<li>Delivery costs <strong>${f.amt(f.ship)}</strong> per order.</li>` : '<li><strong>Delivery is free</strong> on every order.</li>'}
          ${f.ship > 0 && f.free ? `<li>Orders over <strong>${f.amt(f.free)}</strong> get <strong>free delivery</strong>.</li>` : ''}
          ${f.min ? `<li>The minimum order value is <strong>${f.amt(f.min)}</strong>.</li>` : ''}
          <li>The delivery charge is shown at checkout before you place your order.</li>
        </ul>
        <h2>Tracking your order</h2>
        <p>After checkout you get an order number. Use the <strong>Track order</strong> page with that number to see the status of your order at any time.</p>
        <h2>Questions about delivery</h2>
        ${f.contactHtml}`,

      returns: () => `
        <p>We want you to be happy with every order from ${f.name}. If something is not right, we will help you return it.</p>
        <h2>Returns</h2>
        <ul>
          <li>You can ask for a return within <strong>7 days</strong> of receiving your order.</li>
          <li>Items must be unused, in their original packaging and with all tags and accessories.</li>
          <li>Please keep your order number, as we need it to find your order.</li>
        </ul>
        <h2>Items we cannot take back</h2>
        <ul>
          <li>Items that were used, washed or damaged after delivery.</li>
          <li>Perishable goods, personal care items and items made to order.</li>
          <li>Gift cards and items bought on clearance sale.</li>
        </ul>
        <h2>Damaged or wrong items</h2>
        <p>If your order arrives damaged or you received the wrong item, contact us within <strong>48 hours</strong> with your order number and a photo. We will send a replacement or give you a full refund, including the delivery charge.</p>
        <h2>Refunds</h2>
        <p>Once we receive and check the returned item, we will tell you if your refund is approved. Approved refunds are made within <strong>7 working days</strong>${f.card ? '. Card payments are refunded to the same card' : ''}. Orders paid in cash are refunded by bank transfer. Delivery charges are not refunded unless the item was damaged or wrong.</p>
        <h2>How to start a return</h2>
        <p>Contact us with your order number and the reason for the return:</p>
        ${f.contactHtml}`,

      privacy: () => `
        <p>${f.name} respects your privacy. This page explains what information we collect when you shop with us, why we need it and how we keep it safe.</p>
        <h2>What we collect</h2>
        <ul>
          <li>Your name, phone number and email address.</li>
          <li>Your delivery address.</li>
          <li>The items you order and your order history.</li>
          <li>Messages you send us.</li>
        </ul>
        <h2>Why we use it</h2>
        <ul>
          <li>To process, deliver and support your orders.</li>
          <li>To contact you about your order, for example to confirm it or arrange delivery.</li>
          <li>To answer your questions and handle returns.</li>
          <li>To improve our store and the products we offer.</li>
        </ul>
        <h2>Who we share it with</h2>
        <p>We only share the details needed to complete your order with delivery partners${f.card ? ' and payment providers' : ''}. ${f.card ? 'Card details are entered on the payment provider\'s secure page and are never stored by us. ' : ''}We never sell your information to anyone.</p>
        <h2>How long we keep it</h2>
        <p>We keep order records for as long as the law requires for tax and accounting. You can ask us to delete your other details at any time.</p>
        <h2>Your choices</h2>
        <p>You can ask to see, correct or delete the information we hold about you. Contact us and we will help:</p>
        ${f.contactHtml}`,

      terms: () => `
        <p>These terms apply to every order placed on the ${f.name} online store. By placing an order you agree to them.</p>
        <h2>Orders</h2>
        <ul>
          <li>After you place an order you get an order number. Your order is accepted once we confirm it.</li>
          <li>We may cancel an order if an item is out of stock, a price was shown by mistake or we cannot deliver to your address. If you already paid, you get a full refund.</li>
          ${f.min ? `<li>The minimum order value is ${f.amt(f.min)}.</li>` : ''}
        </ul>
        <h2>Prices and payment</h2>
        <ul>
          <li>All prices are shown in the store currency and include any taxes that apply.</li>
          <li>Prices and offers can change at any time, but the price you see at checkout is the price you pay.</li>
          ${f.pay ? `<li>You can pay by ${f.pay}.</li>` : ''}
        </ul>
        <h2>Delivery</h2>
        <p>Delivery times and charges are explained on our Shipping &amp; delivery page. Delivery times are estimates and can change because of weather, holidays or courier delays.</p>
        <h2>Returns and refunds</h2>
        <p>You can return items as explained on our Returns &amp; refunds page.</p>
        <h2>Product information</h2>
        <p>We do our best to show products accurately. Colours on screen can look slightly different from the real item.</p>
        <h2>Changes to these terms</h2>
        <p>We may update these terms from time to time. The version on this page when you place your order is the one that applies.</p>
        <h2>Contact us</h2>
        ${f.contactHtml}`,
    };
    return (samples[key]?.() || '').replace(/\n\s*/g, '');
  }

  // ── Store pages: the store's own extra pages (title + rich text) ─────────
  // Saved with the store settings as pages.custom = [{ id, title, body }].
  // The id (web address #page-{id}) comes from the server and is kept on the row.
  const MAX_OWN_PAGES = 10;

  function ownPageRow(p = {}) {
    const row = document.createElement('div');
    row.className = 'ecom-own-page';
    if (p.id) row.dataset.id = p.id;
    row.innerHTML = `
      <div class="ecom-own-page-head">
        <i class="fa fa-file-lines"></i>
        <input type="text" class="po-field-input ecom-op-title" maxlength="80" placeholder="Page title, e.g. Warranty" value="${esc(p.title || '')}">
        <button type="button" class="ecom-blk-btn danger" data-op-del title="Remove page"><i class="fa fa-trash"></i></button>
      </div>
      <textarea class="po-field-input ecom-op-body" rows="4" placeholder="What this page says..."></textarea>`;
    const ta = row.querySelector('textarea');
    ta.value = p.body || '';
    return row;
  }

  function mountOwnPage(row) {
    RichText.mount(row.querySelector('textarea'), { max: 10000 });
  }

  function renderOwnPages(list) {
    const box = $('#ecom-own-pages');
    if (!box) return;
    box.innerHTML = '';
    list.forEach(p => { const row = ownPageRow(p); box.append(row); mountOwnPage(row); });
    syncOwnPagesUi();
  }

  function syncOwnPagesUi() {
    const box = $('#ecom-own-pages');
    if (!box) return;
    const n = box.querySelectorAll('.ecom-own-page').length;
    box.querySelector('.ecom-empty')?.remove();
    if (!n) box.insertAdjacentHTML('beforeend', '<div class="ecom-empty" style="padding:14px">No extra pages yet. Click <b>Add page</b> to write one.</div>');
    const add = $('#ecom-pg-add');
    if (add) { add.disabled = n >= MAX_OWN_PAGES; add.title = n >= MAX_OWN_PAGES ? `You can add up to ${MAX_OWN_PAGES} pages` : ''; }
  }

  function addOwnPage() {
    const box = $('#ecom-own-pages');
    if (!box || box.querySelectorAll('.ecom-own-page').length >= MAX_OWN_PAGES) return;
    const row = ownPageRow({ title: '' });
    box.append(row);
    mountOwnPage(row);
    syncOwnPagesUi();
    row.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    row.querySelector('.ecom-op-title').focus();
    syncSetupNote();
  }

  async function removeOwnPage(btn) {
    const row = btn.closest('.ecom-own-page');
    if (!row) return;
    const hasText = !RichText.isEmpty(row.querySelector('textarea')) || row.querySelector('.ecom-op-title').value.trim();
    if (hasText && !(await ask('Remove this page?', 'The page and its text will be removed from your website when you save.', 'Remove'))) return;
    row.remove();
    syncOwnPagesUi();
    syncSetupNote();
  }

  // Rows with neither a title nor text are skipped; a page with text but no title gets one.
  function ownPagesBody() {
    return [...$$('#ecom-own-pages .ecom-own-page')].map(row => {
      const title = row.querySelector('.ecom-op-title').value.trim();
      const body  = (row.querySelector('textarea').value || '').trim();
      if (!title && !body) return null;
      return { id: row.dataset.id || null, title: title || 'Untitled page', body: body || null };
    }).filter(Boolean);
  }

  async function fillPageSample(key) {
    const ta = $(`#ecom-s-pg-${key}`);
    if (!ta) return;
    if (!RichText.isEmpty(ta) && !(await ask('Replace this page?', 'The sample text will replace what you have written on this page.', 'Replace'))) return;
    RichText.set(ta, pageSample(key));
    toast('Sample added - check the details and change anything that does not match how you work.', 'success');
  }

  function settingsBody() {
    const social = {};
    Object.entries(SOCIAL_INPUTS).forEach(([k, id]) => { const v = strOrNull(`#ecom-s-${id}`); if (v) social[k] = v; });
    const pages = Object.fromEntries(PAGE_KEYS.map(k => [k, strOrNull(`#ecom-s-pg-${k}`)]));
    pages.custom = ownPagesBody();

    return {
      is_published:          $('#ecom-s-published').checked,
      name:                  ($('#ecom-s-name').value || '').trim(),
      slug:                  ($('#ecom-s-slug').value || '').trim().toLowerCase(),
      tagline:               strOrNull('#ecom-s-tagline'),
      about:                 strOrNull('#ecom-s-about'),
      announcement:          strOrNull('#ecom-s-announcement'),
      theme_color:           $('#ecom-s-color').value,
      logo_url:              s.logoUrl || null,
      banner_url:            s.bannerUrl || null,
      contact_email:         strOrNull('#ecom-s-email'),
      contact_phone:         strOrNull('#ecom-s-phone'),
      whatsapp_number:       strOrNull('#ecom-s-wa'),
      whatsapp_chat:         $('#ecom-s-wa-chat').checked,
      address:               strOrNull('#ecom-s-address'),
      business_hours:        strOrNull('#ecom-s-hours'),
      map_url:               strOrNull('#ecom-s-map'),
      pages,
      currency:              strOrNull('#ecom-s-currency')?.toUpperCase() ?? null,
      min_order_amount:      numOrNull('#ecom-s-min'),
      shipping_flat_rate:    numOrNull('#ecom-s-ship') ?? 0,
      free_shipping_over:    numOrNull('#ecom-s-free'),
      seo_title:             strOrNull('#ecom-s-seo-title'),
      seo_description:       strOrNull('#ecom-s-seo-desc'),
      social_links:          social,
    };
  }

  // Which Store Setup section holds a field, so a validation error can show it
  const FIELD_SEC = {
    name: 'website', slug: 'website', contact_email: 'contact', whatsapp_number: 'contact', map_url: 'contact', business_hours: 'contact',
    seo_title: 'seo', seo_description: 'seo', social_links: 'seo', pages: 'pages', currency: 'checkout',
  };

  async function saveSettings() {
    const body = settingsBody();
    const fail = (msg, field) => {
      if (FIELD_SEC[field]) setupSection(FIELD_SEC[field]);
      alertEl('#ecom-s-alert', msg);
      if (field) setTimeout(() => $(`#ecom-s-${field}`)?.focus(), 30);
      return false;
    };
    if (!body.name) return fail('Store name is required.', 'name');
    if (!/^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(body.slug)) return fail('Web address may only contain lowercase letters, numbers and single dashes.', 'slug');

    const btn = $('#ecom-s-save');
    clearTimeout(btn._savedT);
    btn.classList.remove('ecom-btn-saved');
    btn.dataset.busy = '1';
    btn.disabled = true;
    btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Saving...';
    const res = await API.ecomStoreUpdate(body);
    delete btn.dataset.busy;
    btn.innerHTML = '<i class="fa fa-check"></i> Save store settings';
    if (res.status !== 200) {
      const field = Object.keys(res.body?.errors || {})[0]?.split('.')[0];
      if (FIELD_SEC[field]) setupSection(FIELD_SEC[field]);
      alertEl('#ecom-s-alert', errMsg(res, 'Save failed.'));
      syncSetupNote();
      return false;
    }
    // Success: show a green "Saved" state on the button instead of an alert box
    alertEl('#ecom-s-alert', '');
    btn.dataset.busy = '1';
    btn.classList.remove('ecom-btn-saved');
    void btn.offsetWidth; // restart the animation on back-to-back saves
    btn.classList.add('ecom-btn-saved');
    btn.innerHTML = '<i class="fa fa-check ecom-saved-ic"></i> Saved';
    applyStore(res.body.data);
    fillSettings(res.body.data);
    invalidatePreview(); // name, logo, contact details or pages may have changed
    if (res.body.data.theme_color) syncThemeColor(res.body.data.theme_color);
    clearTimeout(btn._savedT);
    btn._savedT = setTimeout(() => {
      btn.classList.remove('ecom-btn-saved');
      btn.innerHTML = '<i class="fa fa-check"></i> Save store settings';
      delete btn.dataset.busy;
      syncSetupNote();
    }, 1800);
    return true;
  }

  // ═══════════════════════════ WEBSITE BUILDER ═════════════════════════════
  // Catalog (looks/presets + parts and their variants) comes from GET ecom/templates;
  // saved with PATCH ecom/store { template, layout, theme_color }.
  async function loadTemplates() {
    alertEl('#ecom-tpl-alert', '');
    const main = $('#ecom-bld-main');
    const [res] = await Promise.all([API.ecomTemplates(), ensureStore()]);
    if (res.status !== 200 || !res.body?.data?.sections) {
      main.innerHTML = `<div class="ecom-empty" style="color:#ef4444">${esc(errMsg(res, 'Failed to load the website builder.'))}</div>`;
      return;
    }
    const d = res.body.data;
    s.dz.cat = {
      templates: d.templates,
      sections:  d.sections,
      byKey:     Object.fromEntries(d.sections.map(x => [x.key, x])),
      blockTypes: d.block_types || [],
      byBlock:   Object.fromEntries((d.block_types || []).map(x => [x.key, x])),
      icons:     d.feature_icons || [],
      categories: d.categories || [],
    };
    s.dz.saved = { template: d.current, layout: { ...d.layout }, theme_color: s.store?.theme_color || '#7c3aed', sections: structuredClone(d.blocks || []) };
    s.dz.draft = structuredClone(s.dz.saved);
    s.dz.openBlk = -1;
    renderBuilder();
    syncDesignNote();
  }

  // ── Wireframes: tiny CSS drawings of each part (no network, works offline)
  const WF_CARDS = n => `<div class="wf-cards">${'<div class="wf-card"><span></span><b></b><s></s><u></u></div>'.repeat(n)}</div>`;
  const WF_PD    = '<span class="wf-img"></span><div class="wf-lines"><b></b><s></s><s></s><s class="short"></s><u></u></div>';
  const WF_CO    = '<div class="wf-form"><b></b><i></i><i></i><i></i><u></u></div><div class="wf-sum"><s></s><s></s><s></s><b></b></div>';
  const WF_DOTS  = '<span class="wf-dots"><i></i><i></i><i></i></span>';
  const WF_CBAR  = v => `<div class="wf-cbar v-${v}"><i class="wf-cbar-all"></i><span class="wf-links"><i></i><i></i><i></i><i></i><i></i></span></div>`;
  const WF_LINKS = n => `<span class="wf-links">${'<i></i>'.repeat(n)}</span>`;
  const WF = {
    header:   v => (['store', 'pills', 'promo'].includes(v) ? `<div class="wf-top v-${v}"><i></i>${v === 'promo' ? '<i class="mid"></i>' : ''}<i></i></div>` : '')
                 + `<div class="wf-hd v-${v}">`
                 + (v === 'overlay' ? `${WF_LINKS(3)}<i class="wf-logo"></i><i class="wf-cart"></i>`
                   : `<i class="wf-logo"></i>${v === 'inline' ? WF_LINKS(5) : v === 'promo' ? WF_LINKS(4) : v === 'links' || v === 'centered' ? WF_LINKS(3) : ''}<i class="wf-srch"></i><i class="wf-cart"></i>`)
                 + '</div>'
                 + (v === 'market' || v === 'store' ? WF_CBAR(v) : '')
                 + (v === 'pills' ? `<div class="wf-pills">${'<i></i>'.repeat(6)}</div>` : ''),
    hero:     v => v === 'none'    ? '<div class="wf-hero v-none"><span>No hero</span></div>'
                 : v === 'split' || v === 'promo' ? `<div class="wf-hero v-${v}"><div class="wf-copy"><b></b><s></s><u></u></div><div class="wf-img"></div></div>`
                 : v === 'sidebar' ? '<div class="wf-hero v-sidebar"><div class="wf-hcats"><i></i><i></i><i></i><i></i><i></i></div><div class="wf-img"><b></b><s></s></div></div>'
                 : `<div class="wf-hero v-${v}"><b></b><s></s></div>`,
    slide:    v => `<div class="wf-sl v-${v}"><span class="wf-sl-photo"></span>`
                 + (v === 'photo' ? '<span class="wf-sl-ad"><b></b><u></u></span>' : '<div class="wf-sl-txt"><b></b><s></s><u></u></div>')
                 + `<span class="wf-sl-dots"><i class="on"></i><i></i><i></i></span>${v === 'split' ? '' : '<i class="wf-sl-arr l"></i><i class="wf-sl-arr r"></i>'}</div>`,
    card:     v => `<div class="wf-grid v-${v}">${WF_CARDS(v === 'market' ? 4 : 3)}</div>`,
    cart:     v => {
      const line  = '<div class="wf-cl"><span></span><div><b></b><s></s></div><i></i></div>';
      const lines = n => line.repeat(n);
      if (v === 'page') return `<div class="wf-cartpg"><div class="wf-cartpg-list"><b class="h"></b>${lines(3)}</div><div class="wf-sum"><s></s><s></s><s></s><b></b><u></u></div></div>`;
      const panel = `<div class="wf-cartp v-${v}"><b class="h"></b><span class="wf-free"><i></i></span>${lines(v === 'mini' ? 2 : 3)}<span class="wf-cfoot"><s></s><u></u></span></div>`;
      return `<div class="wf-dim wf-cart-dim v-${v}"><div class="wf-cart-top"><i class="wf-logo"></i><i class="wf-cart"></i></div><div class="wf-grid">${WF_CARDS(3)}</div>${panel}</div>`;
    },
    shop:     v => `<div class="wf-shop v-${v}">${v === 'sidebar'
                    ? '<div class="wf-side"><b></b><s></s><s></s><s></s><b></b><s></s><s></s></div>'
                    : ''}<div class="wf-shop-main">${v === 'top' ? '<div class="wf-chips"><i></i><i></i><i></i><i></i></div>' : ''}<div class="wf-tool"><s></s><i></i></div><div class="wf-grid">${WF_CARDS(3)}</div></div></div>`,
    product:  v => v === 'off'   ? `<div class="wf-pd v-off"><div class="wf-grid">${WF_CARDS(3)}</div><em><i class="fa fa-ban"></i> No product page</em></div>`
                 : v === 'popup' ? `<div class="wf-dim"><div class="wf-grid">${WF_CARDS(3)}</div><div class="wf-pop wf-pd">${WF_PD}</div></div>`
                 : v === 'full'  ? `<div class="wf-pd v-full">${WF_PD}<div class="wf-box"><s></s><s></s><s></s><s class="short"></s></div></div>`
                 : `<div class="wf-pd v-${v}">${WF_PD}</div>`,
    checkout: v => v === 'drawer' ? `<div class="wf-dim"><div class="wf-grid">${WF_CARDS(3)}</div><div class="wf-drawer"><b></b><s></s><s></s><i></i><i></i><u></u></div></div>`
                 : v === 'popup'  ? `<div class="wf-dim"><div class="wf-grid">${WF_CARDS(3)}</div><div class="wf-pop wf-co">${WF_CO}</div></div>`
                 : `<div class="wf-co v-page">${WF_CO}</div>`,
    footer:   v => v === 'simple'  ? `<div class="wf-ft v-simple">${WF_DOTS}<s></s></div>`
                 : v === 'minimal' ? `<div class="wf-ft v-minimal"><s></s>${WF_DOTS}</div>`
                 : `<div class="wf-ft v-${v}"><div><b></b><s></s><s></s></div><div><b></b><s></s><s></s></div><div><b></b>${WF_DOTS}</div></div>`,
  };
  const wfRoot  = (inner, look, color, cls = '') => `<div class="wf wf-look-${esc(look)} ${cls}" style="--c:${esc(color)}">${inner}</div>`;
  // One part shown in context: navbar on top of a faint page, footer at the bottom, etc.
  function wfFrame(part, v, look, color) {
    const fill = '<div class="wf-fill"></div>';
    const inner = part === 'header' ? WF.header(v) + fill
                : part === 'footer' ? fill + WF.footer(v)
                : part === 'card'   ? `<div class="wf-pad">${WF.card(v)}</div>`
                : part === 'hero'   ? `<div class="wf-pad">${WF.hero(v)}</div>`
                : part === 'slide'  ? `<div class="wf-pad">${WF.slide(v)}</div>`
                : WF[part](v);
    return wfRoot(inner, look, color, `wf-frame wf-frame-${part}`);
  }

  // ── Quick start mock-ups: a small drawing of each industry template's homepage
  // (strip, navbar, hero, category circles, product cards) in its suggested colour.
  const TPL_ICONS = {
    sleek:     ['fa-headphones', 'fa-clock', 'fa-camera', 'fa-shirt', 'fa-gift'],
    clean:     ['fa-shirt', 'fa-glasses', 'fa-bag-shopping', 'fa-clock', 'fa-mug-hot'],
    pro:       ['fa-laptop', 'fa-print', 'fa-briefcase', 'fa-box', 'fa-chair'],
    editorial: ['fa-book-open', 'fa-camera-retro', 'fa-shirt', 'fa-mug-hot', 'fa-glasses'],
    nordic:    ['fa-mug-saucer', 'fa-couch', 'fa-leaf', 'fa-lightbulb', 'fa-rug'],
    noir:      ['fa-gem', 'fa-clock', 'fa-wine-glass', 'fa-crown', 'fa-spray-can-sparkles'],
    vibrant:   ['fa-headphones', 'fa-shoe-prints', 'fa-ice-cream', 'fa-gamepad', 'fa-shirt'],
    organic:   ['fa-seedling', 'fa-leaf', 'fa-jar', 'fa-lemon', 'fa-mortar-pestle'],
    sport:     ['fa-dumbbell', 'fa-futbol', 'fa-person-running', 'fa-bicycle', 'fa-volleyball'],
    gifts:     ['fa-gift', 'fa-fan', 'fa-cake-candles', 'fa-heart', 'fa-champagne-glasses'],
    tech:     ['fa-laptop', 'fa-headphones', 'fa-computer-mouse', 'fa-keyboard', 'fa-desktop'],
    modern:   ['fa-mobile-screen', 'fa-headphones', 'fa-clock', 'fa-battery-full', 'fa-tablet-screen-button'],
    fresh:    ['fa-apple-whole', 'fa-carrot', 'fa-bottle-water', 'fa-cheese', 'fa-fish'],
    pharmacy: ['fa-pills', 'fa-prescription-bottle-medical', 'fa-kit-medical', 'fa-heart-pulse', 'fa-baby'],
    fashion:  ['fa-shirt', 'fa-vest', 'fa-shoe-prints', 'fa-glasses', 'fa-hat-cowboy'],
    minimal:  ['fa-shirt', 'fa-bag-shopping', 'fa-socks', 'fa-vest', 'fa-glasses'],
    elegant:  ['fa-spa', 'fa-pump-soap', 'fa-spray-can-sparkles', 'fa-wand-magic-sparkles', 'fa-leaf'],
    luxury:   ['fa-gem', 'fa-ring', 'fa-clock', 'fa-crown', 'fa-gift'],
    home:     ['fa-couch', 'fa-chair', 'fa-lightbulb', 'fa-bed', 'fa-rug'],
    food:     ['fa-cake-candles', 'fa-cookie', 'fa-mug-hot', 'fa-bread-slice', 'fa-ice-cream'],
    books:    ['fa-book', 'fa-pen-nib', 'fa-book-open', 'fa-pencil', 'fa-palette'],
    playful:  ['fa-puzzle-piece', 'fa-paw', 'fa-baby', 'fa-robot', 'fa-futbol'],
    bold:     ['fa-screwdriver-wrench', 'fa-hammer', 'fa-car', 'fa-toolbox', 'fa-plug'],
    midnight: ['fa-gamepad', 'fa-headset', 'fa-keyboard', 'fa-desktop', 'fa-vr-cardboard'],
    market:   ['fa-mobile-screen', 'fa-shirt', 'fa-blender', 'fa-basket-shopping', 'fa-futbol'],
    classic:  ['fa-headphones', 'fa-shirt', 'fa-mug-hot', 'fa-bag-shopping', 'fa-gift'],
  };
  function tplMock(t) {
    const L = t.layout, ic = TPL_ICONS[t.key] || TPL_ICONS.classic;
    const top = ['promo', 'pills', 'store', 'market'].includes(L.header);
    const bar = ['pills', 'store', 'market'].includes(L.header);
    const links = L.header === 'inline' ? 5 : ['promo', 'links', 'centered', 'overlay'].includes(L.header) ? 3 : 0;
    const card = (k, i) => `<div class="tm-card">
        <span class="tm-img"><i class="fa ${ic[k % ic.length]}"></i>${i % 2 === 0 ? '<em>30%</em>' : ''}</span>
        <b></b><s></s><u></u></div>`;
    return `
      <div class="tm tm-${esc(t.key)} tm-hd-${esc(L.header)} tm-hero-${esc(L.hero)} tm-card-${esc(L.card)}" style="--c:${esc(t.color || '#7c3aed')}" aria-hidden="true">
        ${top ? `<div class="tm-top"><i></i>${L.header === 'promo' ? '<i class="mid"></i>' : ''}<i></i></div>` : ''}
        <div class="tm-hd">
          ${L.header === 'overlay' ? `<span class="tm-links">${'<i></i>'.repeat(3)}</span>` : ''}
          <span class="tm-logo"><i class="fa ${esc(t.icon || 'fa-store')}"></i><b></b></span>
          ${links && L.header !== 'overlay' ? `<span class="tm-links">${'<i></i>'.repeat(links)}</span>` : ''}
          ${L.header === 'overlay' ? '' : '<span class="tm-srch"></span>'}
          <span class="tm-icons"><i class="fa fa-heart"></i><i class="fa fa-bag-shopping"></i></span>
        </div>
        ${bar ? `<div class="tm-bar"><i class="all"></i>${'<i></i>'.repeat(5)}</div>` : ''}
        <div class="tm-hero">
          ${L.hero === 'sidebar' ? '<div class="tm-hcats"><i></i><i></i><i></i><i></i></div>' : ''}
          <div class="tm-banner"><div class="tm-copy"><b></b><b class="s"></b><u></u></div><span class="tm-art"><i class="fa ${esc(ic[0])}"></i></span></div>
        </div>
        <div class="tm-cats">${ic.map(c => `<span><i class="fa ${c}"></i></span>`).join('')}</div>
        <div class="tm-h"><b></b><s></s></div>
        <div class="tm-grid">${[1, 2, 3, 4].map(card).join('')}</div>
      </div>`;
  }

  const variantName = (part, key) => s.dz.cat?.byKey[part]?.variants.find(v => v.key === key)?.name || key;
  const lookName    = key => s.dz.cat?.templates.find(t => t.key === key)?.name || key;

  function renderBuilder() {
    const { cat, draft, saved } = s.dz;
    if (!cat || !draft) return;
    const color = draft.theme_color;

    // Sidebar: show each part's current choice
    cat.sections.forEach(sec => {
      const el = $(`#ecom-design-modal [data-dpart-cur="${sec.key}"]`);
      if (el) el.textContent = variantName(sec.key, draft.layout[sec.key]) + (draft.layout[sec.key] !== saved.layout[sec.key] ? ' (not saved)' : '');
    });
    const styleCur = $('#ecom-design-modal [data-dpart-cur="style"]');
    if (styleCur) styleCur.textContent = `${lookName(draft.template)} look`;
    const blkCur = $('#ecom-design-modal [data-dpart-cur="blocks"]');
    if (blkCur) {
      const on = (draft.sections || []).filter(b => b.on).length;
      blkCur.textContent = `${on} section${on === 1 ? '' : 's'} on the homepage` + (JSON.stringify(draft.sections) !== JSON.stringify(saved.sections) ? ' (not saved)' : '');
    }

    renderBuildMain(color);
    renderBuildPreview(color);
  }

  function variantCard({ selected, live, wire, name, desc, attrs, tag }) {
    return `
      <div class="ecom-tpl${selected ? ' selected' : ''}" ${attrs} role="button" tabindex="0" aria-pressed="${selected}">
        <span class="ecom-tpl-check"><i class="fa fa-check"></i></span>
        ${live ? '<span class="ecom-tpl-current">Live</span>' : ''}
        ${wire}
        <div class="ecom-tpl-info">${tag ? `<em class="ecom-tpl-tag">${tag}</em>` : ''}<b>${esc(name)}</b><p>${esc(desc)}</p></div>
      </div>`;
  }

  function renderBuildMain(color) {
    const main = $('#ecom-bld-main');
    if (!main || s.designSec === 'slider') return;
    const { cat, draft, saved } = s.dz;
    const sec = s.designSec;

    if (sec === 'style') {
      const presetOn = t => t.key === draft.template && cat.sections.every(x => draft.layout[x.key] === t.layout[x.key]);
      const qsGrid = list => `<div class="ecom-tpl-grid ecom-qs-grid">${list.map(t => variantCard({
        selected: presetOn(t),
        live: t.key === saved.template,
        wire: tplMock(t),
        name: t.name, desc: t.description,
        tag: `<i class="fa ${esc(t.icon || 'fa-store')}"></i> ${esc(t.group === 'style' ? 'Style' : (t.industry || ''))}`,
        attrs: `data-preset="${esc(t.key)}"`,
      })).join('')}</div>`;
      const styles = cat.templates.filter(t => t.group === 'style');
      const shops  = cat.templates.filter(t => t.group !== 'style');
      main.innerHTML = `
        <div class="jt-sec">
          <div class="jt-sec-head"><span class="jt-sec-icon"><i class="fa fa-wand-magic-sparkles"></i></span><div style="flex:1;min-width:0"><h4>Quick start</h4><p>Pick a ready-made design. It sets every part and a matching brand colour - you can still change each part (list on the left) and the colour (below).</p></div></div>
          ${styles.length ? `<h5 class="ecom-qs-title"><i class="fa fa-swatchbook"></i> Styles <small>Modern, minimal, professional and more - fit any shop</small></h5>${qsGrid(styles)}` : ''}
          <h5 class="ecom-qs-title"><i class="fa fa-store"></i> Made for your kind of shop <small>Electronics, grocery, pharmacy, fashion and more</small></h5>
          ${qsGrid(shops)}
        </div>
        <div class="jt-sec">
          <div class="jt-sec-head"><span class="jt-sec-icon"><i class="fa fa-swatchbook"></i></span><div style="flex:1;min-width:0"><h4>Look</h4><p>Background, corners and fonts used across the whole website. Your parts stay as they are.</p></div></div>
          <div class="ecom-look-grid">${cat.templates.map(t => `
            <div class="ecom-look${t.key === draft.template ? ' selected' : ''}" data-look="${esc(t.key)}" role="button" tabindex="0" aria-pressed="${t.key === draft.template}">
              <div class="ecom-look-sample wf-look-${esc(t.key)}" style="--c:${esc(color)}"><span class="aa">Aa</span><span class="chip"></span><span class="btn"></span></div>
              <div class="ecom-tpl-info"><b>${esc(t.name)}${t.key === saved.template ? ' <em class="ecom-live-tag">Live</em>' : ''}</b><p>${esc(t.look || '')}</p></div>
            </div>`).join('')}</div>
        </div>
        <div class="jt-sec">
          <div class="jt-sec-head"><span class="jt-sec-icon"><i class="fa fa-palette"></i></span><div style="flex:1;min-width:0"><h4>Brand colour</h4><p>Used for buttons, links and highlights on your website.</p></div></div>
          <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap">
            <input type="color" id="ecom-tpl-color" class="po-field-input" style="width:60px;height:34px;padding:2px" value="${esc(color)}">
            <div class="ecom-swatches" id="ecom-tpl-swatches">${SWATCHES.map(c => `<button type="button" data-swatch="${c}" class="${c === color ? 'on' : ''}" style="background:${c}" title="${c}"></button>`).join('')}</div>
          </div>
        </div>`;
      return;
    }

    if (sec === 'blocks') { main.innerHTML = blocksHtml(); return; }

    const part = cat.byKey[sec];
    if (!part) return;
    const HINTS = {
      hero:     '<i class="fa fa-circle-info"></i> The hero shows your <a href="#" data-goto="slider">homepage slider</a> when it has slides, otherwise your banner image from Store Setup.',
      shop:     '<i class="fa fa-circle-info"></i> The shop page opens from Shop in the menu, a category, a brand, a search or any "View all" link. On phones the filters always open from a Filters button.',
      product:  '<i class="fa fa-circle-info"></i> Customers open a product by clicking its photo or name. Extra photos come from the product in Inventory; brand, SKU and warranty show in Specifications.',
      slide:    '<i class="fa fa-circle-info"></i> Used when your homepage has slides - add them in <a href="#" data-goto="slider">Homepage slider</a>. The "Offer banner" hero keeps its own slide look. Pick "Image only" when your pictures already have the text on them.',
      cart:     '<i class="fa fa-circle-info"></i> Opens from the cart button in the navbar. Every cart has photos, quantity buttons, Remove and a free-delivery bar (when you set free delivery in Store Setup). The full cart page is always at "View cart".',
      checkout: '<i class="fa fa-circle-info"></i> Where customers fill in their details after the cart. "Side drawer" puts the form right inside the cart.',
    };
    main.innerHTML = `
      <div class="jt-sec">
        <div class="jt-sec-head"><span class="jt-sec-icon"><i class="fa ${esc(part.icon)}"></i></span><div style="flex:1;min-width:0"><h4>${esc(part.name)}</h4><p>${esc(part.description)} Pick a style.</p></div></div>
        <div class="ecom-tpl-grid ecom-var-grid">${part.variants.map(v => variantCard({
          selected: draft.layout[sec] === v.key,
          live: saved.layout[sec] === v.key,
          wire: wfFrame(sec, v.key, draft.template, color),
          name: v.name, desc: v.description,
          attrs: `data-variant="${esc(v.key)}"`,
        })).join('')}</div>
        ${HINTS[sec] ? `<div class="ecom-bld-hint">${HINTS[sec]}</div>` : ''}
      </div>`;
  }

  // ── Live preview: the real storefront with the draft design, in a phone or laptop frame.
  // POST ecom/store/preview renders the page (nothing saved); shown in a sandboxed srcdoc
  // iframe scaled down from the real page width (same approach as Business Profile).
  const PV_W = { phone: 390, laptop: 1280 };
  const PV   = { device: 'phone', key: null, html: null, seq: 0, timer: null, ro: null, shell: null };

  function previewShell() {
    const wrap = $('#ecom-bld-live');
    if (!wrap) return null;
    if (PV.shell === PV.device && wrap.querySelector('.ecom-live-box')) return wrap.querySelector('.ecom-live-box');
    PV.shell = PV.device;
    const laptop = PV.device === 'laptop';
    const seg = `
      <div class="crm-rep-ranges bp-seg bp-page-device" role="group" aria-label="Preview on">
        <button type="button" data-ecom-device="phone" class="${laptop ? '' : 'active'}"><i class="fa fa-mobile-screen"></i> Phone</button>
        <button type="button" data-ecom-device="laptop" class="${laptop ? 'active' : ''}"><i class="fa fa-laptop"></i> Laptop</button>
      </div>`;
    const box = '<div class="bp-live ecom-live-box" aria-label="Website preview"><div class="bp-live-skel"><i class="fa fa-spinner fa-spin"></i> Loading preview...</div></div>';
    wrap.innerHTML = laptop
      ? `<div class="bp-phone bp-laptop">${seg}<div class="bp-laptop-lid"><span class="bp-laptop-cam"></span>${box}</div><div class="bp-laptop-base"><span></span></div>
           <small><i class="fa fa-laptop"></i> On a laptop or desktop. Scroll inside it to see the whole page.</small></div>`
      : `<div class="bp-phone">${seg}<div class="bp-phone-frame"><span class="bp-phone-notch"></span>${box}</div>
           <small><i class="fa fa-mobile-screen"></i> On a phone. Scroll inside it to see the whole page.</small></div>`;
    $('#ecom-design-modal .ecom-build')?.classList.toggle('is-laptop', laptop);
    const el = wrap.querySelector('.ecom-live-box');
    if (!PV.ro) PV.ro = new ResizeObserver(entries => entries.forEach(en => en.target.querySelectorAll('iframe').forEach(f => sizePreviewFrame(en.target, f))));
    PV.ro.observe(el);
    return el;
  }

  function sizePreviewFrame(box, frame) {
    const w = box.clientWidth, h = box.clientHeight;
    if (!w) return;
    const W = PV_W[PV.device];
    const scale = w / W;
    frame.style.width = `${W}px`;
    frame.style.height = `${Math.ceil(h / scale)}px`;
    frame.style.transform = `scale(${scale})`;
  }

  function paintPreview() {
    const box = previewShell();
    if (!box || !PV.html || box.dataset.key === PV.key) return;
    box.dataset.key = PV.key;
    box.classList.remove('err');
    const old = [...box.querySelectorAll('iframe')];
    const frame = document.createElement('iframe');
    frame.className = 'bp-live-frame on';
    frame.setAttribute('sandbox', ''); // no scripts, no leaving the page
    frame.setAttribute('tabindex', '-1');
    frame.title = 'Website preview';
    // Keeps "#shop" style links as jumps inside the preview instead of loading the app in the frame
    frame.srcdoc = PV.html.replace(/<head([^>]*)>/i, '<head$1><base href="about:srcdoc">');
    box.appendChild(frame);
    sizePreviewFrame(box, frame);
    // Keep the older page underneath for a moment so changes do not flash
    setTimeout(() => { old.forEach(f => f.remove()); box.querySelector('.bp-live-skel')?.remove(); }, old.length ? 300 : 150);
  }

  async function loadPreview() {
    if (!s.dz.draft || !designOpen()) return;
    const { template, layout, theme_color, sections } = s.dz.draft;
    const body = { template, layout, theme_color, sections };
    const key  = JSON.stringify(body);
    if (key === PV.key && PV.html) { paintPreview(); return; }
    const seq = ++PV.seq;
    $('#ecom-bld-live')?.classList.add('busy');
    const res = await API.ecomStorePreview(body);
    if (seq !== PV.seq) return; // a newer change is already loading
    $('#ecom-bld-live')?.classList.remove('busy');
    if (res.status !== 200 || !res.body?.data?.html) {
      const box = previewShell();
      if (box && !box.querySelector('iframe')) {
        box.classList.add('err');
        box.innerHTML = `<div class="bp-live-skel">${esc(errMsg(res, 'Could not load the preview.'))}</div>`;
      }
      return;
    }
    PV.key = key;
    PV.html = res.body.data.html;
    paintPreview();
  }

  const schedulePreview = (wait = 450) => { clearTimeout(PV.timer); PV.timer = setTimeout(loadPreview, wait); };
  // Store details, slides or products changed elsewhere: reload the preview next time.
  function invalidatePreview() { PV.key = null; const box = $('#ecom-bld-live .ecom-live-box'); if (box) delete box.dataset.key; if (designOpen()) schedulePreview(0); }

  function setPreviewDevice(device) {
    if (!PV_W[device] || PV.device === device) return;
    PV.device = device;
    PV.shell = null;
    previewShell();
    paintPreview();
  }

  function renderBuildPreview() {
    const { draft } = s.dz;
    const L = draft.layout, look = draft.template, color = draft.theme_color;
    previewShell();
    schedulePreview();
    $('#ecom-bld-pages').innerHTML = ['shop', 'product', 'cart', 'checkout'].filter(k => s.dz.cat.byKey[k]).map(k => `
      <div class="ecom-page-other${s.designSec === k ? ' on' : ''}" data-goto="${k}">
        ${wfRoot(WF[k](L[k]), look, color, 'wf-mini')}
        <span>${esc(s.dz.cat.byKey[k].name)}<small>${esc(variantName(k, L[k]))}</small></span>
      </div>`).join('');
  }

  // ── Homepage sections editor (draft.sections, saved with the design) ──
  const BLK_HINTS = {
    categories: 'Tiles come from the categories of your online products. Clicking one shows that category.',
    featured:   'Shows the products you marked as Featured in Online Products.',
    sale:       'Shows products whose compare-at price is higher than the price.',
    new:        'Shows the products you put online most recently.',
    products:   'A grid of your products with a "View all" link. The full list with filters is always on the Shop page, even when this section is off.',
    category:   'Shows products from the category you pick (and its subcategories), with a "View all" link to that category.',
    brands:     'Tiles come from the brands of your online products (set the brand on the product in Inventory). Clicking one shows that brand in the shop.',
    contact:    'Phone, WhatsApp, email, address, opening hours and map link come from <a href="#" data-open-setup="contact">Store Setup → Contact</a>.',
    about:      'Leave the text empty to use "About the Store" from <a href="#" data-open-setup="website">Store Setup</a>.',
  };
  const BLK_ITEMS = { features: 6, testimonials: 12, faq: 30 };

  function blocksHtml() {
    const { cat, draft } = s.dz;
    const list = draft.sections || [];
    const has  = new Set(list.map(b => b.type));
    return `
      <div class="jt-sec">
        <div class="jt-sec-head"><span class="jt-sec-icon"><i class="fa fa-layer-group"></i></span><div style="flex:1;min-width:0"><h4>Homepage sections</h4><p>The sections between the hero and the footer, top to bottom. Turn them on or off, move them, and click one to edit it.</p></div></div>
        <div class="ecom-blk-list">${list.map((b, i) => blockRow(b, i, list.length)).join('')}</div>
      </div>
      <div class="jt-sec">
        <div class="jt-sec-head"><span class="jt-sec-icon"><i class="fa fa-plus"></i></span><div style="flex:1;min-width:0"><h4>Add a section</h4><p>New sections go to the bottom of the page - move them up to where you want them.</p></div></div>
        <div class="ecom-blk-add">${cat.blockTypes.map(t => {
          const used = t.unique && has.has(t.key);
          return `<button type="button" class="ecom-blk-type" data-blk-add="${esc(t.key)}" ${used ? 'disabled' : ''}>
            <i class="fa ${esc(t.icon)}"></i><span><b>${esc(t.name)}</b><small>${used ? 'Already on your homepage' : esc(t.description)}</small></span></button>`;
        }).join('')}</div>
      </div>`;
  }

  function blockRow(b, i, n) {
    const t      = s.dz.cat.byBlock[b.type] || { name: b.type, icon: 'fa-square', description: '' };
    const open   = s.dz.openBlk === i;
    return `
      <div class="ecom-blk${b.on ? '' : ' off'}${open ? ' open' : ''}">
        <div class="ecom-blk-row" data-blk-toggle="${i}" role="button" tabindex="0" aria-expanded="${open}">
          <span class="ecom-blk-ic"><i class="fa ${esc(t.icon)}"></i></span>
          <div class="ecom-blk-name"><b>${esc(t.name)}</b><small data-blk-sum="${i}">${esc(blockSummary(b))}</small></div>
          <div class="ecom-blk-tools">
            <button type="button" class="ecom-blk-btn" data-blk-move="-1" data-i="${i}" ${i === 0 ? 'disabled' : ''} title="Move up"><i class="fa fa-arrow-up"></i></button>
            <button type="button" class="ecom-blk-btn" data-blk-move="1" data-i="${i}" ${i === n - 1 ? 'disabled' : ''} title="Move down"><i class="fa fa-arrow-down"></i></button>
            <label class="ecom-switch" title="Show on the homepage"><input type="checkbox" data-blk-on="${i}" ${b.on ? 'checked' : ''}><span></span></label>
            <button type="button" class="ecom-blk-btn danger" data-blk-del="${i}" title="Remove section"><i class="fa fa-trash"></i></button>
          </div>
          <i class="fa fa-chevron-down ecom-blk-chev"></i>
        </div>
        ${open ? `<div class="ecom-blk-body">${blockFields(b, i)}</div>` : ''}
      </div>`;
  }

  // One line under a section's name: its heading, the picked category, or what it does.
  function blockSummary(b) {
    if (b.title) return b.title;
    if (b.type === 'category') {
      const c = (s.dz.cat.categories || []).find(x => x.id === b.category_id);
      return c ? c.name : 'Pick a category';
    }
    return s.dz.cat.byBlock[b.type]?.description || '';
  }

  function blockFields(b, i) {
    const val   = k => esc(b[k] ?? '');
    const input = (k, label, max, ph = '', type = 'text', full = false) =>
      `<div class="po-field${full ? ' full' : ''}"><label class="po-field-label">${label}</label><input type="${type}" class="po-field-input" data-blk-f="${k}" data-i="${i}" maxlength="${max}" value="${val(k)}" placeholder="${esc(ph)}"></div>`;
    const area  = (k, label, max, ph = '') =>
      `<div class="po-field full"><label class="po-field-label">${label}</label><textarea class="po-field-input" rows="3" style="resize:vertical" data-blk-f="${k}" data-i="${i}" maxlength="${max}" placeholder="${esc(ph)}">${val(k)}</textarea></div>`;
    const image = () => `
      <div class="po-field full"><label class="po-field-label">Image</label>
        <div class="ecom-img-pick"><div class="prev wide" style="${b.image_url ? `background-image:url('${esc(b.image_url.replace(/'/g, '%27'))}')` : ''}">${b.image_url ? '' : '<i class="fa fa-image"></i>'}</div>
          <div style="display:flex;flex-direction:column;gap:6px"><button type="button" class="svc-form-btn" data-blk-img="${i}" style="padding:4px 10px;font-size:12px"><i class="fa fa-upload"></i> Upload</button>${b.image_url ? `<button type="button" class="svc-form-btn" data-blk-img-clear="${i}" style="padding:4px 10px;font-size:12px"><i class="fa fa-xmark"></i> Remove</button>` : ''}</div>
        </div>
      </div>`;
    const hint = BLK_HINTS[b.type] ? `<div class="full ecom-bld-hint" style="margin:0"><i class="fa fa-circle-info"></i> ${BLK_HINTS[b.type]}</div>` : '';

    let f = '';
    if (b.type === 'category') {
      const cats  = s.dz.cat.categories || [];
      const name  = c => (c.parent_id ? '- ' : '') + c.name;
      const order = cats.filter(c => !c.parent_id).flatMap(p => [p, ...cats.filter(c => c.parent_id === p.id)]);
      const rest  = cats.filter(c => !order.includes(c));
      f += `<div class="po-field full"><label class="po-field-label">Category</label>
        <select class="po-field-input" data-blk-f="category_id" data-num data-i="${i}">
          <option value="">Pick a category...</option>
          ${[...order, ...rest].map(c => `<option value="${c.id}" ${c.id === b.category_id ? 'selected' : ''}>${esc(name(c))}</option>`).join('')}
        </select>
        ${cats.length ? '' : '<small style="color:#b45309">None of your online products has a category yet. Set categories on the products in Inventory.</small>'}
      </div>`;
    }
    f += input('title', 'Heading', 120, b.type === 'features' ? 'No heading' : b.type === 'category' ? 'Leave empty to use the category name' : '', 'text', !('limit' in b));
    if ('limit' in b) f += `<div class="po-field"><label class="po-field-label">Products to show</label><input type="number" class="po-field-input" data-blk-f="limit" data-num data-i="${i}" min="2" max="24" value="${val('limit')}"></div>`;
    if (['banner', 'whatsapp', 'about'].includes(b.type)) f += area('text', b.type === 'about' ? 'Text' : 'Text', 1000, b.type === 'about' ? 'Leave empty to use About the Store from Store Setup' : '');
    if (['banner', 'whatsapp'].includes(b.type)) f += input('button_text', 'Button text', 40);
    if (b.type === 'banner') f += input('button_link', 'Button link', 500, 'Leave empty to scroll to your products', 'url');
    if (['banner', 'about'].includes(b.type)) f += image();
    if (b.type === 'whatsapp' && !s.store?.whatsapp_number) {
      f += '<div class="full ecom-bld-hint" style="margin:0;color:#b45309"><i class="fa fa-triangle-exclamation"></i> Add your WhatsApp number in <a href="#" data-open-setup="contact">Store Setup → Contact</a>, otherwise this section stays hidden.</div>';
    }
    if (BLK_ITEMS[b.type]) f += itemsHtml(b, i);
    return `<div class="ecom-grid2">${f}${hint}</div>`;
  }

  function itemsHtml(b, i) {
    const items = b.items || [];
    const max   = BLK_ITEMS[b.type];
    const inp   = (j, k, ph, max, v) => `<input type="text" class="po-field-input" data-blk-item="${k}" data-i="${i}" data-j="${j}" maxlength="${max}" placeholder="${esc(ph)}" value="${esc(v ?? '')}">`;
    const txt   = (j, k, ph, max, v) => `<textarea class="po-field-input" rows="2" style="resize:vertical" data-blk-item="${k}" data-i="${i}" data-j="${j}" maxlength="${max}" placeholder="${esc(ph)}">${esc(v ?? '')}</textarea>`;
    const row = (it, j) => {
      let body = '';
      if (b.type === 'features') {
        body = `<select class="po-field-input ecom-blk-icon" data-blk-item="icon" data-i="${i}" data-j="${j}">${s.dz.cat.icons.map(ic => `<option value="${esc(ic)}" ${ic === it.icon ? 'selected' : ''}>${esc(ic.replace(/^fa-/, '').replace(/-/g, ' '))}</option>`).join('')}</select>
          <i class="fa ${esc(it.icon || 'fa-star')} ecom-blk-icon-prev"></i>${inp(j, 'title', 'Title', 60, it.title)}${inp(j, 'text', 'Short text', 160, it.text)}`;
      } else if (b.type === 'testimonials') {
        body = `${inp(j, 'name', 'Customer name', 80, it.name)}
          <select class="po-field-input" data-blk-item="rating" data-i="${i}" data-j="${j}" style="max-width:110px">${[5, 4, 3, 2, 1].map(r => `<option value="${r}" ${Number(it.rating) === r ? 'selected' : ''}>${'★'.repeat(r)}</option>`).join('')}</select>
          ${txt(j, 'text', 'What they said', 600, it.text)}`;
      } else {
        body = `${inp(j, 'q', 'Question', 200, it.q)}${txt(j, 'a', 'Answer', 2000, it.a)}`;
      }
      return `<div class="ecom-blk-item ecom-blk-item-${b.type}">${body}<button type="button" class="ecom-blk-btn danger" data-blk-item-del="${j}" data-i="${i}" title="Remove"><i class="fa fa-xmark"></i></button></div>`;
    };
    const label = { features: 'Badges', testimonials: 'Reviews', faq: 'Questions' }[b.type];
    const empty = { features: 'No badges yet.', testimonials: 'No reviews yet. Add what your customers say about you.', faq: 'No questions yet.' }[b.type];
    return `
      <div class="po-field full"><label class="po-field-label">${label} (${items.length}/${max})</label>
        <div class="ecom-blk-items">${items.length ? items.map(row).join('') : `<div class="ecom-empty" style="padding:10px">${empty}</div>`}</div>
        ${items.length < max ? `<button type="button" class="svc-form-btn" data-blk-item-add="${i}" style="margin-top:8px;padding:5px 12px;font-size:12px"><i class="fa fa-plus"></i> Add ${{ features: 'badge', testimonials: 'review', faq: 'question' }[b.type]}</button>` : ''}
      </div>`;
  }

  const BLANK_ITEM = {
    features:     () => ({ icon: 'fa-star', title: '', text: '' }),
    testimonials: () => ({ name: '', text: '', rating: 5 }),
    faq:          () => ({ q: '', a: '' }),
  };

  // Typing in a section field: update the draft without re-rendering (keeps focus).
  function setBlockField(el) {
    const b = s.dz.draft?.sections?.[Number(el.dataset.i)];
    if (!b) return;
    let v = el.value;
    if (el.dataset.blkF) {
      b[el.dataset.blkF] = el.dataset.num !== undefined ? (v === '' ? null : Number(v)) : (v === '' ? null : v);
      if (el.dataset.blkF === 'title' || el.dataset.blkF === 'category_id') {
        const sum = $(`#ecom-bld-main [data-blk-sum="${el.dataset.i}"]`);
        if (sum) sum.textContent = blockSummary(b);
      }
    } else {
      const it = b.items?.[Number(el.dataset.j)];
      if (!it) return;
      const k = el.dataset.blkItem;
      it[k] = k === 'rating' ? Number(v) : v;
      if (k === 'icon') { const prev = el.parentElement.querySelector('.ecom-blk-icon-prev'); if (prev) prev.className = `fa ${v} ecom-blk-icon-prev`; }
    }
    renderBuildPreview(s.dz.draft.theme_color);
    syncDesignNote();
  }

  // Clicks inside the sections editor. Returns true when handled.
  function onBlocksClick(e) {
    const t = e.target;
    const d = s.dz.draft;
    const setup = t.closest('[data-open-setup]');
    if (setup) { e.preventDefault(); openSetup(setup.dataset.openSetup); return true; }
    const add = t.closest('[data-blk-add]');
    if (add) {
      if (add.disabled) return true;
      const blank = s.dz.cat.byBlock[add.dataset.blkAdd]?.blank;
      if (blank) setDraft(dd => { dd.sections.push(structuredClone(blank)); s.dz.openBlk = dd.sections.length - 1; });
      setTimeout(() => $('#ecom-bld-main .ecom-blk.open')?.scrollIntoView({ block: 'nearest', behavior: 'smooth' }), 30);
      return true;
    }
    const mv = t.closest('[data-blk-move]');
    if (mv) {
      const i = Number(mv.dataset.i), j = i + Number(mv.dataset.blkMove);
      if (j < 0 || j >= d.sections.length) return true;
      setDraft(dd => {
        [dd.sections[i], dd.sections[j]] = [dd.sections[j], dd.sections[i]];
        if (s.dz.openBlk === i) s.dz.openBlk = j; else if (s.dz.openBlk === j) s.dz.openBlk = i;
      });
      return true;
    }
    const del = t.closest('[data-blk-del]');
    if (del) {
      const i = Number(del.dataset.blkDel);
      const name = s.dz.cat.byBlock[d.sections[i]?.type]?.name || 'this section';
      const type = d.sections[i]?.type;
      ask('Remove section?', `"${name}" will be removed from your homepage.`, 'Remove').then(ok => {
        // index may have shifted while the dialog was open - only remove the same section
        if (ok && s.dz.draft.sections[i]?.type === type) setDraft(dd => { dd.sections.splice(i, 1); s.dz.openBlk = -1; });
      });
      return true;
    }
    const iadd = t.closest('[data-blk-item-add]');
    if (iadd) {
      const b = d.sections[Number(iadd.dataset.blkItemAdd)];
      if (b && BLANK_ITEM[b.type]) setDraft(() => { b.items = [...(b.items || []), BLANK_ITEM[b.type]()]; });
      setTimeout(() => { const rows = $$('#ecom-bld-main .ecom-blk-item'); rows[rows.length - 1]?.querySelector('input,textarea')?.focus(); }, 30);
      return true;
    }
    const idel = t.closest('[data-blk-item-del]');
    if (idel) {
      const b = d.sections[Number(idel.dataset.i)];
      if (b) setDraft(() => { b.items.splice(Number(idel.dataset.blkItemDel), 1); });
      return true;
    }
    const img = t.closest('[data-blk-img]');
    if (img) {
      const b = d.sections[Number(img.dataset.blkImg)];
      pickAndUpload('Choose section image', img).then(url => { if (url && b) setDraft(() => { b.image_url = url; }); });
      return true;
    }
    const clr = t.closest('[data-blk-img-clear]');
    if (clr) {
      const b = d.sections[Number(clr.dataset.blkImgClear)];
      if (b) setDraft(() => { b.image_url = null; });
      return true;
    }
    if (t.closest('.ecom-blk-tools')) return true; // switch / spacer: handled by the change event
    const tog = t.closest('[data-blk-toggle]');
    if (tog) {
      const i = Number(tog.dataset.blkToggle);
      s.dz.openBlk = s.dz.openBlk === i ? -1 : i;
      renderBuilder();
      return true;
    }
    return false;
  }

  function setDraft(mut) {
    if (!s.dz.draft) return;
    mut(s.dz.draft);
    renderBuilder();
    syncDesignNote();
  }

  // Light update (no re-render), so dragging in the colour picker keeps it open.
  function setTplColor(c) {
    if (!s.dz.draft || !/^#[0-9a-f]{6}$/i.test(c || '')) return;
    c = c.toLowerCase();
    s.dz.draft.theme_color = c;
    $('#ecom-bld-main')?.querySelectorAll('.wf, .ecom-look-sample').forEach(el => el.style.setProperty('--c', c));
    const inp = $('#ecom-tpl-color');
    if (inp && inp.value.toLowerCase() !== c) inp.value = c;
    $$('#ecom-tpl-swatches [data-swatch]').forEach(b => b.classList.toggle('on', b.dataset.swatch === c));
    renderBuildPreview(c);
    syncDesignNote();
  }

  // The theme colour is also edited in Store Setup → Website. After that saves,
  // bring the builder up to date (both saved and draft, so it is not "unsaved").
  function syncThemeColor(c) {
    if (!c) return;
    if (s.dz.saved) {
      const wasDirty = designDirty();
      s.dz.saved.theme_color = c;
      if (!wasDirty || s.dz.draft.theme_color === c) s.dz.draft.theme_color = c;
      renderBuilder();
      syncDesignNote();
    }
    $('#ecom-s-color').value = c;
    $('#ecom-s-color-hex').textContent = c;
    if (s.settingsSaved) {
      const snap = JSON.parse(s.settingsSaved);
      snap.theme_color = $('#ecom-s-color').value;
      s.settingsSaved = JSON.stringify(snap);
    }
    syncSetupNote();
  }

  function onBuilderClick(e) {
    const t = e.target;
    const dev = t.closest('[data-ecom-device]');
    if (dev) { setPreviewDevice(dev.dataset.ecomDevice); return; }
    const go = t.closest('[data-goto]');
    if (go) {
      e.preventDefault();
      if (go.dataset.blkOpen !== undefined) s.dz.openBlk = Number(go.dataset.blkOpen);
      designSection(go.dataset.goto);
      if (go.dataset.blkOpen !== undefined) setTimeout(() => $('#ecom-bld-main .ecom-blk.open')?.scrollIntoView({ block: 'nearest', behavior: 'smooth' }), 30);
      return;
    }
    if (s.designSec === 'blocks' && onBlocksClick(e)) return;
    const preset = t.closest('[data-preset]');
    if (preset) {
      const tpl = s.dz.cat.templates.find(x => x.key === preset.dataset.preset);
      // Also takes the template's suggested colour; the owner can change it under Brand colour.
      if (tpl) setDraft(d => { d.template = tpl.key; d.layout = { ...tpl.layout }; if (tpl.color) d.theme_color = tpl.color; });
      return;
    }
    const look = t.closest('[data-look]');
    if (look) { setDraft(d => { d.template = look.dataset.look; }); return; }
    const sw = t.closest('[data-swatch]');
    if (sw) { setTplColor(sw.dataset.swatch); return; }
    const v = t.closest('[data-variant]');
    if (v && BUILD_SECS.includes(s.designSec)) { const sec = s.designSec; setDraft(d => { d.layout[sec] = v.dataset.variant; }); }
  }

  async function saveTemplate() {
    if (!designDirty()) return;
    const btn = $('#ecom-tpl-save');
    btn.dataset.busy = '1';
    btn.disabled = true;
    btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Saving...';
    const { template, layout, theme_color, sections } = s.dz.draft;
    const res = await API.ecomStoreUpdate({ template, layout, theme_color, sections });
    delete btn.dataset.busy;
    btn.innerHTML = '<i class="fa fa-check"></i> Save design';
    if (res.status !== 200) {
      // A section field failed: open that section so the owner sees what to fix.
      const bad = Object.keys(res.body?.errors || {})[0]?.match(/^sections.(d+)./);
      if (bad) { s.dz.openBlk = Number(bad[1]); designSection('blocks'); }
      alertEl('#ecom-tpl-alert', errMsg(res, 'Could not save the design.'));
      syncDesignNote();
      return;
    }
    applyStore(res.body.data);
    s.dz.saved = { template: res.body.data.template, layout: { ...res.body.data.layout }, theme_color: res.body.data.theme_color || s.dz.draft.theme_color, sections: structuredClone(res.body.data.sections || []) };
    s.dz.draft = structuredClone(s.dz.saved);
    syncThemeColor(s.dz.saved.theme_color);
    alertEl('#ecom-tpl-alert', '');
    toast(s.store?.is_published ? 'Design saved - your website is updated.' : 'Design saved. Turn the store on to show it to customers.', 'success');
  }

  function resetDesign() {
    if (!s.dz.saved) return;
    s.dz.draft = structuredClone(s.dz.saved);
    renderBuilder();
    syncDesignNote();
  }

  // ═══════════════════════════ HOMEPAGE SLIDER ═════════════════════════════
  async function loadSlides() {
    const list = $('#ecom-sld-list');
    list.innerHTML = '<div class="ecom-empty">Loading…</div>';
    const res = await API.ecomSlides();
    if (res.status !== 200) { list.innerHTML = `<div class="ecom-empty" style="color:#ef4444">${esc(errMsg(res, 'Failed to load slides.'))}</div>`; return; }
    s.slides = res.body.data || [];
    renderSlides();
  }

  function renderSlides() {
    // Slides show in the hero: refresh the live preview when they change
    const slidesKey = JSON.stringify(s.slides);
    if (PV.slides !== undefined && PV.slides !== slidesKey) invalidatePreview();
    PV.slides = slidesKey;
    const list = $('#ecom-sld-list');
    $('#ecom-sld-add').disabled = s.slides.length >= 10;
    if (!s.slides.length) {
      list.innerHTML = '<div class="ecom-empty"><i class="fa fa-images" style="font-size:28px;display:block;margin-bottom:8px"></i>No slides yet. Without slides your store shows the banner from Store Setup.<br>Click <strong>Add Slide</strong> to create a rotating homepage slider.</div>';
      return;
    }
    list.innerHTML = s.slides.map((sl, i) => `
      <div class="ecom-slide-row${sl.is_active ? '' : ' off'}">
        <div class="ecom-slide-thumb" style="background-image:url('${esc(sl.image_url).replace(/'/g, '%27')}')"></div>
        <div class="ecom-slide-meta">
          <b>${esc(sl.title || 'Untitled slide')}</b>
          ${sl.subtitle ? esc(sl.subtitle) + '<br>' : ''}
          ${sl.button_text ? `<i class="fa fa-arrow-pointer"></i> ${esc(sl.button_text)}${sl.button_link ? ' → ' + esc(sl.button_link) : ''}` : ''}
        </div>
        <div class="ecom-slide-actions">
          <label class="ecom-switch" title="Show on website"><input type="checkbox" data-sl-active="${sl.id}" ${sl.is_active ? 'checked' : ''}><span></span></label>
          <button class="crm-card-btn" data-sl-move="${i}" data-dir="-1" title="Move up" ${i === 0 ? 'disabled' : ''}><i class="fa fa-arrow-up"></i></button>
          <button class="crm-card-btn" data-sl-move="${i}" data-dir="1" title="Move down" ${i === s.slides.length - 1 ? 'disabled' : ''}><i class="fa fa-arrow-down"></i></button>
          <button class="crm-card-btn" data-sl-edit="${sl.id}" title="Edit"><i class="fa fa-pencil"></i></button>
          <button class="crm-card-btn" style="color:#ef4444" data-sl-del="${sl.id}" title="Delete"><i class="fa fa-trash"></i></button>
        </div>
      </div>`).join('');

    list.querySelectorAll('[data-sl-active]').forEach(cb => cb.addEventListener('change', async () => {
      const res = await API.ecomSlideUpdate(cb.dataset.slActive, { is_active: cb.checked });
      if (res.status !== 200) { cb.checked = !cb.checked; toast(errMsg(res, 'Update failed.'), 'error'); return; }
      Object.assign(s.slides.find(x => String(x.id) === cb.dataset.slActive), res.body.data);
      renderSlides();
    }));
    list.querySelectorAll('[data-sl-move]').forEach(b => b.addEventListener('click', async () => {
      const i = Number(b.dataset.slMove), j = i + Number(b.dataset.dir);
      [s.slides[i], s.slides[j]] = [s.slides[j], s.slides[i]];
      renderSlides();
      const res = await API.ecomSlidesReorder(s.slides.map(x => x.id));
      if (res.status === 200) s.slides = res.body.data; else { toast(errMsg(res, 'Reorder failed.'), 'error'); loadSlides(); }
    }));
    list.querySelectorAll('[data-sl-edit]').forEach(b => b.addEventListener('click', () => openSlide(s.slides.find(x => String(x.id) === b.dataset.slEdit))));
    list.querySelectorAll('[data-sl-del]').forEach(b => b.addEventListener('click', async () => {
      if (!(await ask('Delete slide?', 'This slide will be removed from your homepage banner.', 'Delete'))) return;
      const res = await API.ecomSlideDelete(b.dataset.slDel);
      if (res.status === 200) loadSlides(); else toast(errMsg(res, 'Delete failed.'), 'error');
    }));
  }

  function setSlideImage(url) {
    s.slideImg = url;
    $('#ecom-sm-prev').style.backgroundImage = url ? `url("${url.replace(/"/g, '%22')}")` : '';
    $('#ecom-sm-prev-ph').style.display = url ? 'none' : '';
  }
  function syncSlidePreview() {
    $('#ecom-sm-prev-title').textContent = $('#ecom-sm-title-in').value;
    $('#ecom-sm-prev-sub').textContent   = $('#ecom-sm-sub').value;
  }

  function openSlide(sl) {
    $('#ecom-sm-title').textContent = sl ? 'Edit Slide' : 'Add Slide';
    $('#ecom-sm-id').value       = sl?.id ?? '';
    $('#ecom-sm-title-in').value = sl?.title ?? '';
    $('#ecom-sm-sub').value      = sl?.subtitle ?? '';
    $('#ecom-sm-btn').value      = sl?.button_text ?? '';
    $('#ecom-sm-link').value     = sl?.button_link ?? '';
    $('#ecom-sm-active').checked = sl ? !!sl.is_active : true;
    setSlideImage(sl?.image_url || null);
    syncSlidePreview();
    alertEl('#ecom-sm-alert', '');
    $('#ecom-sld-modal').style.display = '';
  }

  async function pickAndUpload(title, btn) {
    const pick = await window.electronAPI.showOpenDialog({
      title, filters: [{ name: 'Images', extensions: ['png', 'jpg', 'jpeg', 'webp', 'gif'] }], properties: ['openFile'],
    });
    if (pick?.canceled || !pick?.filePaths?.length) return null;
    const html = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Uploading…';
    const res = await window.electronAPI.apiUpload(API.ecomImageUploadPath, pick.filePaths[0]);
    btn.disabled = false;
    btn.innerHTML = html;
    if (res.status === 201 && res.body?.data?.length) return res.body.data[0].url;
    toast(errMsg(res, 'Upload failed.'), 'error');
    return null;
  }

  async function saveSlide() {
    const id = $('#ecom-sm-id').value;
    if (!s.slideImg) { alertEl('#ecom-sm-alert', 'Upload a slide image first.'); return; }
    const body = {
      image_url:   s.slideImg,
      title:       strOrNull('#ecom-sm-title-in'),
      subtitle:    strOrNull('#ecom-sm-sub'),
      button_text: strOrNull('#ecom-sm-btn'),
      button_link: strOrNull('#ecom-sm-link'),
      is_active:   $('#ecom-sm-active').checked,
    };
    if (body.button_link && !/^https?:\/\//i.test(body.button_link)) { alertEl('#ecom-sm-alert', 'Button link must start with http:// or https://'); return; }
    const btn = $('#ecom-sm-save');
    btn.disabled = true;
    const res = id ? await API.ecomSlideUpdate(id, body) : await API.ecomSlideCreate(body);
    btn.disabled = false;
    if (res.status !== 200 && res.status !== 201) { alertEl('#ecom-sm-alert', errMsg(res, 'Save failed.')); return; }
    $('#ecom-sld-modal').style.display = 'none';
    loadSlides();
  }

  // ═══════════════════════════ PAYMENT GATEWAYS ════════════════════════════
  async function loadGateways() {
    alertEl('#ecom-pay-offline-alert', '');
    const box = $('#ecom-pay-gateways');
    box.innerHTML = '<div class="ecom-empty">Loading…</div>';
    const res = await API.ecomGateways();
    if (res.status !== 200) { box.innerHTML = `<div class="ecom-empty" style="color:#ef4444">${esc(errMsg(res, 'Failed to load payment settings.'))}</div>`; return; }
    const d = res.body.data;
    $('#ecom-pay-cod').checked = !!d.offline.cod_enabled;
    $('#ecom-pay-bank').checked = !!d.offline.bank_transfer_enabled;
    $('#ecom-pay-bank-details').value = d.offline.bank_transfer_details || '';
    $('#ecom-pay-bank-wrap').style.display = d.offline.bank_transfer_enabled ? '' : 'none';

    const warn = $('#ecom-pay-currency-warn');
    const isoOk = /^[A-Z]{3}$/.test(String(d.currency || '').toUpperCase());
    warn.style.display = isoOk ? 'none' : '';
    warn.innerHTML = '<i class="fa fa-triangle-exclamation"></i> Online payments need a 3-letter currency code (e.g. <b>LKR</b> or <b>USD</b>). Set it in <a href="#" data-ecom-sec="checkout">Checkout &amp; shipping</a> first.';

    s.gateways = d.gateways || [];
    box.innerHTML = s.gateways.map(g => {
      const status = g.is_enabled && g.configured
        ? `<span class="ecom-st ecom-st-paid"><i class="fa fa-circle-check"></i> Active${g.is_sandbox ? ' · Sandbox' : ''}</span>`
        : (g.configured ? '<span class="ecom-st ecom-st-unpaid"><i class="fa fa-pause"></i> Disabled</span>' : '<span class="ecom-st ecom-st-unpaid"><i class="fa fa-plug"></i> Not connected</span>');
      const fields = g.fields.map(f => `
        <div class="po-field">
          <label class="po-field-label">${esc(f.label)}${f.secret && f.is_set ? ` <span style="font-weight:400;color:var(--text-muted)">(saved ${esc(f.hint)})</span>` : ''}</label>
          <input type="${f.secret ? 'password' : 'text'}" class="po-field-input" data-gw-field="${esc(f.key)}" autocomplete="off" spellcheck="false"
            value="${f.secret ? '' : esc(f.value || '')}" placeholder="${f.secret && f.is_set ? 'Leave blank to keep the saved value' : ''}">
        </div>`).join('');
      return `
        <div class="ecom-gw" data-gw="${esc(g.key)}">
          <div class="ecom-gw-head">
            <div class="ecom-gw-logo ${esc(g.key)}"><i class="${g.key === 'stripe' ? 'fa-brands fa-stripe-s' : 'fa fa-credit-card'}"></i></div>
            <div class="ecom-gw-title"><b>${esc(g.name)}</b> ${status}<p>${esc(g.description)}</p></div>
            <label class="ecom-check" title="Offer at checkout"><span class="ecom-switch"><input type="checkbox" data-gw-enabled ${g.is_enabled ? 'checked' : ''}><span></span></span> Enabled</label>
          </div>
          <div class="ecom-gw-body">
            <div class="ecom-grid2">
              ${fields}
              <label class="ecom-check full"><span class="ecom-switch"><input type="checkbox" data-gw-sandbox ${g.is_sandbox ? 'checked' : ''}><span></span></span> Sandbox / test mode - no real money is charged</label>
            </div>
            <div class="ecom-gw-foot">
              <span class="ecom-gw-help"><i class="fa fa-circle-question"></i> ${esc(GW_HELP[g.key]?.text || '')} <a href="#" data-gw-help="${esc(g.key)}">Open</a></span>
              <span class="svc-form-alert" data-gw-alert style="display:none"></span>
              <button class="po-btn-primary" data-gw-save><i class="fa fa-floppy-disk"></i> Save ${esc(g.name)}</button>
            </div>
          </div>
        </div>`;
    }).join('');

    box.querySelectorAll('[data-gw]').forEach(card => {
      const key = card.dataset.gw;
      card.querySelector('[data-gw-save]').addEventListener('click', () => saveGateway(card, key));
      card.querySelector('[data-gw-help]').addEventListener('click', e => { e.preventDefault(); window.electronAPI.openExternal(GW_HELP[key].url); });
    });
  }

  async function saveGateway(card, key) {
    const alertBox = card.querySelector('[data-gw-alert]');
    const show = (msg, ok) => { alertBox.textContent = msg; alertBox.style.display = msg ? '' : 'none'; alertBox.style.color = ok ? '#10b981' : '#ef4444'; };
    const body = {
      is_enabled: card.querySelector('[data-gw-enabled]').checked,
      is_sandbox: card.querySelector('[data-gw-sandbox]').checked,
    };
    card.querySelectorAll('[data-gw-field]').forEach(inp => {
      const v = inp.value.trim();
      if (inp.type !== 'password' || v) body[inp.dataset.gwField] = v;
    });
    const btn = card.querySelector('[data-gw-save]');
    btn.disabled = true;
    const res = await API.ecomGatewayUpdate(key, body);
    btn.disabled = false;
    if (res.status !== 200) { show(errMsg(res, 'Save failed.')); return; }
    await loadGateways();
    const fresh = $(`#ecom-pay-gateways [data-gw="${key}"] [data-gw-alert]`);
    if (fresh) { fresh.textContent = 'Saved.'; fresh.style.display = ''; fresh.style.color = '#10b981'; }
  }

  async function saveOfflinePayments() {
    const body = {
      cod_enabled:           $('#ecom-pay-cod').checked,
      bank_transfer_enabled: $('#ecom-pay-bank').checked,
      bank_transfer_details: strOrNull('#ecom-pay-bank-details'),
    };
    if (body.bank_transfer_enabled && !body.bank_transfer_details) { alertEl('#ecom-pay-offline-alert', 'Add your bank account details so customers know where to pay.'); return; }
    const btn = $('#ecom-pay-offline-save');
    btn.disabled = true;
    const res = await API.ecomStoreUpdate(body);
    btn.disabled = false;
    if (res.status !== 200) { alertEl('#ecom-pay-offline-alert', errMsg(res, 'Save failed.')); return; }
    applyStore(res.body.data);
    alertEl('#ecom-pay-offline-alert', 'Saved.', true);
  }

  // ═══════════════════════════ LISTENERS ═══════════════════════════════════
  function wire() {
    $$('[data-ecomview]').forEach(b => b.addEventListener('click', () => switchView(b.dataset.ecomview)));

    // Ribbon
    $('#rb-ecom-dashboard')?.addEventListener('click',      () => open('dashboard'));
    $('#rb-ecom-orders')?.addEventListener('click',         () => { s.ordStatus = ''; s.ordPage = 1; open('orders'); });
    $('#rb-ecom-orders-pending')?.addEventListener('click', () => { s.ordStatus = 'pending'; s.ordPage = 1; open('orders'); });
    $('#rb-ecom-orders-shipped')?.addEventListener('click', () => { s.ordStatus = 'shipped'; s.ordPage = 1; open('orders'); });
    $('#rb-ecom-products')?.addEventListener('click',       () => open('products'));
    $('#rb-ecom-add-products')?.addEventListener('click',   () => open('products', openAdd));
    $('#rb-ecom-setup')?.addEventListener('click',          () => openSetup());
    $('#rb-ecom-design')?.addEventListener('click',         () => openDesign());
    $('#rb-ecom-visit')?.addEventListener('click',          visitWebsite);
    $('#rb-ecom-copy-link')?.addEventListener('click',      copyLink);
    $('#rb-ecom-refresh')?.addEventListener('click',        () => { s.store = null; switchView(s.view); });

    // Store Setup window: sidebar, in-section links, close, reload, Ctrl+S
    const setup = $('#ecom-setup-modal');
    setup?.addEventListener('click', e => {
      const nav = e.target.closest('.jt-nav-item[data-esec], [data-ecom-sec]');
      if (!nav) return;
      e.preventDefault();
      setupSection(nav.dataset.esec || nav.dataset.ecomSec);
    });
    setup?.addEventListener('mousedown', e => { if (e.target === setup) closeSetup(); });
    $('#ecom-setup-content')?.addEventListener('input',  syncSetupNote);
    $('#ecom-setup-content')?.addEventListener('change', syncSetupNote);
    // Store pages: rich text editors (the textareas keep the HTML value) and a
    // "Fill with sample" button that writes a starter page from the store's details.
    PAGE_KEYS.forEach(k => {
      const ta = $(`#ecom-s-pg-${k}`);
      if (!ta) return;
      RichText.mount(ta, { max: 10000 });
      const label = ta.closest('.po-field')?.querySelector('.po-field-label');
      if (!label) return;
      const head = document.createElement('div');
      head.className = 'ecom-pg-head';
      label.before(head);
      head.append(label);
      head.insertAdjacentHTML('beforeend',
        `<button type="button" class="po-btn-ghost ecom-pg-sample" data-pg-sample="${k}" title="Write a starter page from your store details. You can change any of it.">
           <i class="fa fa-wand-magic-sparkles"></i> Fill with sample
         </button>`);
    });
    $('#ecom-setup-content')?.addEventListener('click', e => {
      const b = e.target.closest('[data-pg-sample]');
      if (b) fillPageSample(b.dataset.pgSample);
      if (e.target.closest('#ecom-pg-add')) addOwnPage();
      const del = e.target.closest('[data-op-del]');
      if (del) removeOwnPage(del);
    });
    $('#ecom-setup-close')?.addEventListener('click',  closeSetup);
    $('#ecom-setup-cancel')?.addEventListener('click', closeSetup);
    $('#ecom-setup-visit')?.addEventListener('click',  visitWebsite);
    $('#ecom-setup-reload')?.addEventListener('click', async () => {
      if (settingsDirty() && !(await askDiscard('store settings'))) return;
      alertEl('#ecom-s-alert', '');
      loadSetup();
    });
    document.addEventListener('keydown', e => {
      if (!(e.ctrlKey || e.metaKey) || e.key.toLowerCase() !== 's' || !setupOpen()) return;
      e.preventDefault();
      if (settingsDirty()) saveSettings();
    });

    // Sidebar status card (both windows)
    $$('[data-ecom-live]').forEach(cb => cb.addEventListener('change', () => setLive(cb)));
    $$('[data-ecom-copy]').forEach(b => b.addEventListener('click', copyLink));

    // Website Design window: sidebar, close, reload
    const design = $('#ecom-design-modal');
    design?.addEventListener('click', e => {
      const nav = e.target.closest('.jt-nav-item[data-dsec]');
      if (nav) designSection(nav.dataset.dsec);
    });
    design?.addEventListener('mousedown', e => { if (e.target === design) closeDesign(); });
    $('#ecom-design-close')?.addEventListener('click',  closeDesign);
    $('#ecom-design-cancel')?.addEventListener('click', closeDesign);
    $('#ecom-design-visit')?.addEventListener('click',  visitWebsite);
    $('#ecom-design-reload')?.addEventListener('click', async () => {
      if (designDirty() && !(await askDiscard('design changes'))) return;
      alertEl('#ecom-tpl-alert', ''); s.store = null; PV.key = null; loadDesign();
    });

    // Website template
    $('#ecom-tpl-save')?.addEventListener('click', saveTemplate);
    $('#ecom-tpl-preview')?.addEventListener('click', visitWebsite);
    $('#ecom-design-reset')?.addEventListener('click', resetDesign);
    const bld = $('#ecom-design-modal [data-dpane="build"]');
    bld?.addEventListener('click', onBuilderClick);
    bld?.addEventListener('keydown', e => {
      if ((e.key === 'Enter' || e.key === ' ') && e.target.matches('[data-preset],[data-look],[data-variant],[data-goto],[data-blk-toggle]')) { e.preventDefault(); onBuilderClick(e); }
    });
    bld?.addEventListener('input', e => {
      if (e.target.id === 'ecom-tpl-color') setTplColor(e.target.value);
      if (e.target.matches('[data-blk-f],[data-blk-item]')) setBlockField(e.target);
    });
    bld?.addEventListener('change', e => {
      const on = e.target.closest('[data-blk-on]');
      if (on) { const i = Number(on.dataset.blkOn); setDraft(d => { if (d.sections[i]) d.sections[i].on = on.checked; }); }
    });

    // Slider
    $('#ecom-sld-add')?.addEventListener('click', () => openSlide(null));
    const closeSld = () => { $('#ecom-sld-modal').style.display = 'none'; };
    $('#ecom-sm-close')?.addEventListener('click',  closeSld);
    $('#ecom-sm-cancel')?.addEventListener('click', closeSld);
    $('#ecom-sm-save')?.addEventListener('click',   saveSlide);
    $('#ecom-sld-modal')?.addEventListener('click', e => { if (e.target.id === 'ecom-sld-modal') closeSld(); });
    $('#ecom-sm-upload')?.addEventListener('click', async e => {
      const url = await pickAndUpload('Choose slide image', e.currentTarget);
      if (url) setSlideImage(url);
    });
    ['#ecom-sm-title-in', '#ecom-sm-sub'].forEach(sel => $(sel)?.addEventListener('input', syncSlidePreview));

    // Payments
    $('#ecom-pay-offline-save')?.addEventListener('click', saveOfflinePayments);
    $('#ecom-pay-bank')?.addEventListener('change', e => { $('#ecom-pay-bank-wrap').style.display = e.target.checked ? '' : 'none'; });

    // Panel header + dashboard hero
    $('#ecom-visit-btn')?.addEventListener('click',     visitWebsite);
    $('#ecom-hero-publish')?.addEventListener('click',  togglePublish);
    $('#ecom-hero-products')?.addEventListener('click', () => { switchView('products'); openAdd(); });
    $('#ecom-hero-settings')?.addEventListener('click', () => openSetup('website'));
    $('#ecom-hero-copy')?.addEventListener('click',     copyLink);
    $('#ecom-see-orders')?.addEventListener('click', e => { e.preventDefault(); s.ordStatus = ''; switchView('orders'); });

    // Orders
    $('#ecom-ord-search')?.addEventListener('input', debounce(e => { s.ordQ = e.target.value.trim(); s.ordPage = 1; loadOrders(); }));
    $$('#ecom-ord-chips .ecom-chip').forEach(c => c.addEventListener('click', () => { s.ordStatus = c.dataset.status; s.ordPage = 1; loadOrders(); }));
    $('#ecom-om-close')?.addEventListener('click',  closeOrder);
    $('#ecom-om-cancel')?.addEventListener('click', closeOrder);
    $('#ecom-om-save')?.addEventListener('click',   saveOrder);
    $('#ecom-order-modal')?.addEventListener('click', e => { if (e.target.id === 'ecom-order-modal') closeOrder(); });

    // Online products
    $('#ecom-lst-search')?.addEventListener('input', debounce(e => { s.lstQ = e.target.value.trim(); loadListings(); }));
    $('#ecom-lst-state')?.addEventListener('change', e => { s.lstState = e.target.value; loadListings(); });
    $('#ecom-lst-cat')?.addEventListener('change',   e => { s.lstCat = e.target.value; loadListings(); });
    $('#ecom-add-cat')?.addEventListener('change',   loadCandidates);
    $('#ecom-lst-add')?.addEventListener('click', openAdd);
    const closeLst = () => { $('#ecom-lst-modal').style.display = 'none'; };
    $('#ecom-lm-close')?.addEventListener('click',  closeLst);
    $('#ecom-lm-cancel')?.addEventListener('click', closeLst);
    $('#ecom-lm-save')?.addEventListener('click',   saveListing);
    $('#ecom-lst-modal')?.addEventListener('click', e => { if (e.target.id === 'ecom-lst-modal') closeLst(); });

    // Add products picker
    const closeAdd = () => { $('#ecom-add-modal').style.display = 'none'; };
    $('#ecom-add-search')?.addEventListener('input', debounce(loadCandidates));
    $('#ecom-add-all')?.addEventListener('change', e => {
      s.candidates.forEach(p => e.target.checked ? s.picked.add(p.id) : s.picked.delete(p.id));
      $$('#ecom-add-list [data-pick]').forEach(cb => { cb.checked = e.target.checked; });
      updateAddBtn();
    });
    $('#ecom-add-close')?.addEventListener('click',  closeAdd);
    $('#ecom-add-cancel')?.addEventListener('click', closeAdd);
    $('#ecom-add-save')?.addEventListener('click',   saveAdd);
    $('#ecom-add-modal')?.addEventListener('click', e => { if (e.target.id === 'ecom-add-modal') closeAdd(); });

    // Settings
    $('#ecom-s-save')?.addEventListener('click', saveSettings);
    $('#ecom-s-slug')?.addEventListener('input', e => { e.target.value = e.target.value.toLowerCase().replace(/[^a-z0-9-]/g, '-').replace(/-{2,}/g, '-'); });
    $('#ecom-s-color')?.addEventListener('input', (e) => { $('#ecom-s-color-hex').textContent = e.target.value; });
    $('#ecom-s-logo-up')?.addEventListener('click',    () => uploadImage('logo'));
    $('#ecom-s-banner-up')?.addEventListener('click',  () => uploadImage('banner'));
    $('#ecom-s-logo-clear')?.addEventListener('click',   () => setImage('logo', null));
    $('#ecom-s-banner-clear')?.addEventListener('click', () => setImage('banner', null));
  }

  wire();

  return { view: () => s.view, switchView, open, openOrder, openSetup, openDesign };
})();

window.Ecom           = Ecom;
window.switchEcomView = Ecom.switchView;
