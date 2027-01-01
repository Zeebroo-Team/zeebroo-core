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
  const PAY_METHOD = {
    cod: 'Cash on delivery', bank_transfer: 'Bank transfer', stripe: 'Stripe (card)', paypal: 'PayPal', payhere: 'PayHere',
    combank: 'Commercial Bank (card)', combank_cs: 'Commercial Bank (card)', sampath: 'Sampath Bank (card)', hnb: 'HNB (card)',
    seylan: 'Seylan Bank (card)', dfcc: 'DFCC Bank (card)', onepay: 'OnePay', webxpay: 'WEBXPAY', directpay: 'DirectPay', genie: 'Genie Business', paymentslk: 'Payments.lk',
  };
  const SWATCHES   = ['#7c3aed', '#2563eb', '#0891b2', '#059669', '#ca8a04', '#ea580c', '#dc2626', '#db2777', '#111827'];

  const s = {
    view: 'dashboard',
    store: null,
    ordQ: '', ordStatus: '', ordPage: 1,
    lstQ: '', lstState: '', lstCat: '', listings: [], categories: [], lstSel: new Set(), bulkBusy: false,
    candidates: [], picked: new Set(),
    order: null,
    logoUrl: null, bannerUrl: null,
    dz: { cat: null, saved: null, draft: null }, // website builder: catalog + saved/draft {template, layout, theme_color}
    slides: [], slideImg: null,
    gateways: [],
    setupSec: 'website',   // section shown in the Store Setup window
    designSec: 'style',    // section shown in the Website Design window
    settingsSaved: null,   // JSON of the store settings as last loaded/saved (dirty check)
    // Contact messages inbox (website contact form)
    msgQ: '', msgStatus: '', msgPage: 1, msgs: [], msgSel: null, unread: 0,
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
      pub.title = store?.is_published ? 'Close the website for customers' : 'Open the website for customers';
      pub.classList.toggle('is-primary', !store?.is_published);
    }
    const icon = $('#ecom-hero-icon');
    if (icon) {
      const logo = store?.logo_url;
      icon.classList.toggle('has-logo', !!logo);
      icon.innerHTML = logo
        ? `<img src="${esc(logo)}" alt="">`
        : esc(((store?.name || 'Store').trim()[0] || 'S').toUpperCase());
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
  const VIEWS = { dashboard: '#ecom-dashboard-view', orders: '#ecom-orders-view', products: '#ecom-products-view', messages: '#ecom-messages-view' };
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
    moveSubnavPill();
    playViewIn($(VIEWS[view]));
    if (view === 'dashboard') loadDashboard();
    if (view === 'orders')    loadOrders();
    if (view === 'products')  loadListings();
    if (view === 'messages')  loadMessages();
  }

  // Fade + slight rise of the view being shown (restarts on every switch)
  function playViewIn(el) {
    if (!el) return;
    el.classList.remove('ecom-view-in');
    void el.offsetWidth;
    el.classList.add('ecom-view-in');
  }

  // Slide the grey tab highlight under the active sub-nav tab (same as CRM)
  function moveSubnavPill(instant = false) {
    const pillEl = $('#ecom-subnav-pill');
    if (!pillEl) return;
    const btn = $('#ecom-subnav-track .fin-subnav-btn.active');
    if (!btn || !btn.offsetWidth) { pillEl.style.opacity = '0'; return; }
    pillEl.classList.toggle('no-anim', instant);
    pillEl.style.width     = `${btn.offsetWidth}px`;
    pillEl.style.transform = `translateX(${btn.offsetLeft}px)`;
    pillEl.style.opacity   = '1';
    pillEl.parentElement.classList.add('has-pill');
    if (instant) requestAnimationFrame(() => pillEl.classList.remove('no-anim'));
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
    gateways: '<i class="fa fa-circle-info"></i> On/Off switches save straight away. Keys are stored encrypted.',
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
    // Store Setup may have added what a website extra needs (WhatsApp number).
    if (designOpen() && s.ctpl?.template) loadCustomTemplate();
  }

  // ═══════════════════════════ WEBSITE DESIGN WINDOW ═══════════════════════
  // Ribbon → Website Design. Website builder (look + colour + one variant per
  // part: navbar, hero, slide design, product card, shop, product page, cart,
  // checkout, footer) and the homepage slider. Builder changes are a draft until "Save design".
  const BUILD_SECS = ['style', 'header', 'hero', 'slide', 'card', 'shop', 'product', 'cart', 'checkout', 'thanks', 'footer', 'loader', 'motion', 'chat', 'info', 'contact', 'about', 'faq', 'blocks'];

  const designOpen = () => macIsOpen('#ecom-design-modal');

  // Phones show the options or the live preview, one at a time (Design / Preview buttons).
  // On bigger screens both are always visible and this changes nothing.
  let designTop = 0; // where the options were scrolled to, for coming back from the preview
  function designView(view) {
    const build = $('#ecom-design-modal .ecom-build');
    const c = $('#ecom-design-content');
    const preview = view === 'preview';
    if (!build || build.classList.contains('show-preview') === preview) return;
    if (preview && c) designTop = c.scrollTop;
    build.classList.toggle('show-preview', preview);
    $$('#ecom-design-modal [data-dview]').forEach(b => b.classList.toggle('active', b.dataset.dview === view));
    if (c && PHONE_SCREEN.matches) c.scrollTop = preview ? 0 : designTop;
  }

  function designSection(sec) {
    designView('design');
    if (sec === 'template') sec = 'style'; // old name
    if (!BUILD_SECS.includes(sec) && sec !== 'slider') sec = 'style';
    s.designSec = sec;
    if (s.dz) s.dz.openItem = null; // an item popup belongs to the part it was opened in
    $$('#ecom-design-modal .jt-nav-item[data-dsec]').forEach(el => el.classList.toggle('active', el.dataset.dsec === sec));
    const pane = sec === 'slider' ? 'slider' : 'build';
    $$('#ecom-design-modal [data-dpane]').forEach(el => el.classList.toggle('active', el.dataset.dpane === pane));
    const c = $('#ecom-design-content');
    if (c) c.scrollTop = 0;
    $('#ecom-design-modal .jt-nav-item.active')?.scrollIntoView({ block: 'nearest' });
    renderBuilder();
    previewShowPart();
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
        : s.ctpl?.active
          ? '<i class="fa fa-code"></i> Your website shows your custom template'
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

  const loadDesign  = () => Promise.all([ensureStore(), loadTemplates(), loadSlides(), loadCustomTemplate()]);
  async function closeDesign() {
    if (designDirty() && !(await askDiscard('design changes'))) return;
    macHide($('#ecom-design-modal'));
    clearTimeout(PV.timer);
    s.dz.openBlk = -1;
    s.dz.openItem = null;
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
      $('#ecom-recent-body').innerHTML = `<div class="ed-empty is-error">${esc(errMsg(res, 'Failed to load the store dashboard.'))}</div>`;
      return;
    }
    const d = res.body.data;
    applyStore(d.store);
    $('#ecom-kpi-rev30').innerHTML     = moneyHtml(d.revenue_30d);
    $('#ecom-kpi-rev').innerHTML       = moneyHtml(d.revenue_total);
    $('#ecom-kpi-today').textContent   = d.orders_today;
    $('#ecom-kpi-pending').textContent = d.pending_orders;
    $('#ecom-kpi-listed').textContent  = d.listed_products;
    $('#ecom-kpi-pending').classList.toggle('is-attn', d.pending_orders > 0);
    setPendingBadge(d.pending_orders);
    setUnread(d.unread_messages || 0, true);
    renderDashMessages(d.recent_messages || []);

    renderChart(d.series || []);

    // Orders by status: proportion bar + inset list
    const counts = Object.keys(STATUS).map(k => [k, +(d.status_counts?.[k] ?? 0)]);
    const totalOrders = counts.reduce((a, [, n]) => a + n, 0);
    $('#ecom-status-bar').innerHTML = totalOrders
      ? counts.filter(([, n]) => n > 0).map(([k, n]) => `<span class="ed-dot-${k}" style="flex:${n}" title="${esc(STATUS[k].label)}: ${n}"></span>`).join('')
      : '<span class="ed-stack-empty"></span>';
    $('#ecom-status-list').innerHTML = counts.map(([k, n]) => `
      <button class="ed-row ed-row-btn${n ? '' : ' is-zero'}" data-status="${k}">
        <span class="ed-dot ed-dot-${k}"></span>
        <span class="ed-row-main">${esc(STATUS[k].label)}</span>
        <span class="ed-row-val">${n}</span>
        <i class="fa fa-chevron-right ed-chev"></i>
      </button>`).join('');
    $$('#ecom-status-list [data-status]').forEach(b => b.addEventListener('click', () => {
      s.ordStatus = b.dataset.status; s.ordPage = 1; switchView('orders');
    }));

    // Top products: rank + share of the best seller
    const top = d.top_products || [];
    const topMax = Math.max(0, ...top.map(p => +p.revenue || 0));
    $('#ecom-top-list').innerHTML = top.length
      ? top.map((p, i) => `
        <div class="ed-row">
          <span class="ed-rank">${i + 1}</span>
          <span class="ed-row-main">
            <span class="ed-row-title">${esc(p.name)}</span>
            <span class="ed-meter"><span style="width:${topMax > 0 ? Math.max(4, (p.revenue / topMax) * 100) : 0}%"></span></span>
          </span>
          <span class="ed-row-end"><b>${money(p.revenue)}</b><small>${+p.quantity} sold</small></span>
        </div>`).join('')
      : '<div class="ed-empty">No sales yet.</div>';

    // Recent orders
    const recent = d.recent_orders || [];
    const list   = $('#ecom-recent-body');
    list.innerHTML = recent.length
      ? recent.map(o => `
        <button class="ed-row ed-row-btn" data-order="${o.id}">
          <span class="ed-avatar">${esc(((o.customer_name || '?').trim()[0] || '?').toUpperCase())}</span>
          <span class="ed-row-main">
            <span class="ed-row-title">${esc(o.customer_name)}</span>
            <span class="ed-row-sub">${esc(o.order_no)} · ${fmtDate(o.placed_at)}</span>
          </span>
          <span class="ed-tag ed-tag-${esc(o.status)}"><span class="ed-dot ed-dot-${esc(o.status)}"></span>${esc(STATUS[o.status]?.label || o.status)}</span>
          <span class="ed-row-end"><b>${money(o.total)}</b></span>
        </button>`).join('')
      : `<div class="ed-empty">${d.store?.is_published ? 'No web orders yet - share your store link to get your first sale.' : 'Publish your store and add products to start taking orders.'}</div>`;
    list.querySelectorAll('[data-order]').forEach(el => el.addEventListener('click', () => openOrder(el.dataset.order)));
  }

  // "29247.79 LKR" → number with a quieter currency code
  function moneyHtml(n) {
    const str = esc(money(n));
    return str.replace(/^([^\d\-]+)|([^\d.,]+)$/g, m => m.trim() ? `<small>${m.trim()}</small>` : m);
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
    const nOrders = series.reduce((a, p) => a + p.orders, 0);
    $('#ecom-chart-sum').textContent  = `${nOrders} order${nOrders === 1 ? '' : 's'}`;
  }

  function setPendingBadge(n) {
    const b = $('#ecom-pending-badge');
    if (!b) return;
    b.textContent   = n;
    b.style.display = n > 0 ? '' : 'none';
    moveSubnavPill(true);
  }

  // ═══════════════════════════ CONTACT MESSAGES ════════════════════════════
  // Inbox for the website's contact form (Website Design → Contact page).
  // Unread count shows on the Messages tab, the bell, the ribbon button and the dashboard card.
  // notify: a background check found the count went up (new messages arrived) - ring the bell.
  function setUnread(n, notify = false) {
    n = Math.max(0, Number(n) || 0);
    const grew = notify && n > s.unread && s.unreadKnown;
    s.unread = n;
    s.unreadKnown = true;
    const label = n > 99 ? '99+' : String(n);
    [['#ecom-msg-badge'], ['#ecom-bell-n'], ['#ecom-rb-msg-badge'], ['#ecom-dash-msg-n']].forEach(([sel]) => {
      const el = $(sel);
      if (!el) return;
      el.textContent = label;
      el.style.display = n > 0 ? '' : 'none';
    });
    const bell = $('#ecom-bell');
    if (bell) {
      bell.classList.toggle('has-new', n > 0);
      bell.title = n ? `${n} unread contact message${n === 1 ? '' : 's'}` : 'Contact messages from your website';
      if (grew) { bell.classList.remove('ring'); void bell.offsetWidth; bell.classList.add('ring'); }
    }
    if (grew) toast(`New message from your website (${n} unread).`, 'info');
    moveSubnavPill(true);
  }

  // Light check for new messages (badge + bell) while the app is open.
  // Only once the store has loaded in this session (signed in, E-Commerce allowed), and never
  // after an access error, so a background check can't sign the user out or show plan popups.
  async function pollUnread() {
    if (document.hidden || !s.store || s.pollOff) return;
    const res = await API.ecomMessageSummary();
    if (res.status !== 200 || res.offline) { if ([401, 402, 403, 404].includes(res.status)) s.pollOff = true; return; }
    {
      const before = s.unread;
      setUnread(res.body.data?.unread || 0, true);
      if (s.unread !== before && s.view === 'messages' && $('#ecom-messages-view')?.offsetParent) loadMessages(true);
    }
  }

  const msgWho  = m => m.name || m.email || m.phone || 'Website visitor';
  const msgText = m => m.message || (m.fields || []).map(f => f.value).filter(Boolean).join(' · ');
  const initial = v => ((v || '?').trim()[0] || '?').toUpperCase();

  // Dashboard card: latest messages
  function renderDashMessages(list) {
    const box = $('#ecom-dash-msgs');
    if (!box) return;
    box.innerHTML = list.length
      ? list.map(m => `
        <button class="ed-row ed-row-btn ecom-dmsg${m.is_read ? '' : ' is-new'}" data-msg="${m.id}">
          <span class="ed-avatar">${esc(initial(msgWho(m)))}</span>
          <span class="ed-row-main">
            <span class="ed-row-title">${m.is_read ? '' : '<i class="ecom-dot-new"></i>'}${esc(msgWho(m))}${m.subject ? ` <small class="ecom-dmsg-subj">- ${esc(m.subject)}</small>` : ''}</span>
            <span class="ed-row-sub">${esc(msgText(m))}</span>
          </span>
          <span class="ed-row-end"><small>${fmtDate(m.created_at)}</small></span>
        </button>`).join('')
      : '<div class="ed-empty">No messages yet. When customers fill in the form on your Contact us page, their messages show here.</div>';
    box.querySelectorAll('[data-msg]').forEach(el => el.addEventListener('click', () => openMessages(Number(el.dataset.msg))));
  }

  function openMessages(id) {
    s.msgSel = id || null;
    if (id) { s.msgStatus = ''; s.msgQ = ''; s.msgPage = 1; if ($('#ecom-msg-search')) $('#ecom-msg-search').value = ''; }
    open('messages');
  }

  async function loadMessages(keepSel) {
    const box = $('#ecom-msg-items');
    if (!box) return;
    if (!keepSel || !s.msgs.length) box.innerHTML = '<div class="ecom-empty">Loading…</div>';
    $$('#ecom-msg-chips .ecom-chip').forEach(c => c.classList.toggle('active', c.dataset.mstatus === s.msgStatus));
    const res = await API.ecomMessages(s.msgQ, s.msgStatus, s.msgPage);
    if (res.status !== 200) { box.innerHTML = `<div class="ecom-empty" style="color:#ef4444">${esc(errMsg(res, 'Failed to load messages.'))}</div>`; return; }
    s.msgs = res.body.data || [];
    const meta = res.body.meta || {};
    setUnread(meta.unread || 0);
    const sub = $('#ecom-msg-sub');
    if (sub) {
      const total = meta.total ?? s.msgs.length;
      sub.textContent = `${total} message${total === 1 ? '' : 's'}${meta.unread ? `, ${meta.unread} unread` : ''}`;
    }
    renderMessageList();
    const pager = $('#ecom-msg-pager');
    pager.innerHTML = (meta.last_page || 1) > 1
      ? `<span>Page ${meta.current_page} of ${meta.last_page} · ${meta.total}</span>
         <button class="svc-form-btn" data-mpg="-1" title="Previous page" aria-label="Previous page" ${meta.current_page <= 1 ? 'disabled' : ''} style="padding:3px 9px"><i class="fa fa-chevron-left"></i></button>
         <button class="svc-form-btn" data-mpg="1" title="Next page" aria-label="Next page" ${meta.current_page >= meta.last_page ? 'disabled' : ''} style="padding:3px 9px"><i class="fa fa-chevron-right"></i></button>`
      : '';
    pager.querySelectorAll('[data-mpg]').forEach(b => b.addEventListener('click', () => { s.msgPage += Number(b.dataset.mpg); loadMessages(); }));
    if (s.msgSel) {
      const m = s.msgs.find(x => x.id === s.msgSel);
      if (m) showMessage(m); else openMessage(s.msgSel);
    } else renderMessageDetail(null);
  }

  function renderMessageList() {
    const box = $('#ecom-msg-items');
    box.innerHTML = s.msgs.length
      ? s.msgs.map(m => `
        <button type="button" class="ecom-mrow${m.is_read ? '' : ' is-new'}${m.id === s.msgSel ? ' on' : ''}" data-mid="${m.id}">
          <span class="ecom-mrow-gut">${m.is_read ? '' : '<i class="ecom-mrow-dot" title="Unread"></i>'}</span>
          <span class="ecom-mrow-av">${esc(initial(msgWho(m)))}</span>
          <span class="ecom-mrow-main">
            <span class="ecom-mrow-top"><b>${esc(msgWho(m))}</b><small>${mailDate(m.created_at)}</small></span>
            <span class="ecom-mrow-subj">${esc(m.subject || 'No subject')}</span>
            <span class="ecom-mrow-text">${esc(msgText(m)) || '-'}</span>
          </span>
        </button>`).join('')
      : `<div class="ecom-empty">${s.msgQ ? 'No messages match your search.' : s.msgStatus === 'unread' ? 'No unread messages. You are all caught up.' : 'No messages yet. Customers can write to you from the Contact us page of your website.'}</div>`;
  }

  async function openMessage(id) {
    s.msgSel = id;
    const res = await API.ecomMessage(id);
    if (res.status !== 200) { s.msgSel = null; renderMessageDetail(null); toast(errMsg(res, 'Could not open the message.'), 'error'); return; }
    showMessage(res.body.data);
  }

  // Show a message; opening an unread one marks it read.
  async function showMessage(m) {
    s.msgSel = m.id;
    $$('#ecom-msg-items .ecom-mrow').forEach(r => r.classList.toggle('on', Number(r.dataset.mid) === m.id));
    renderMessageDetail(m);
    if (!m.is_read) await setMessageRead(m, true, true);
  }

  function renderMessageDetail(m) {
    const box = $('#ecom-msg-detail');
    if (!box) return;
    s.msgCurrent = m;
    if (!m) {
      box.innerHTML = '<div class="ecom-inbox-none"><i class="fa fa-envelope-open"></i><b>No Message Selected</b><span>Messages customers send from the Contact us page of your website show here.</span></div>';
      return;
    }
    const digits = String(m.phone || '').replace(/[^0-9]/g, '');
    const waNo   = digits.startsWith('0') ? '94' + digits.slice(1) : digits; // local numbers: Sri Lanka country code
    const canWa  = waNo.length >= 9;
    const shown  = new Set(['name', 'email', 'phone', 'subject', 'message']);
    const extra  = (m.fields || []).filter(f => !shown.has(f.key));
    const full   = m.created_at ? new Date(m.created_at).toLocaleString(undefined, { weekday: 'short', month: 'long', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit' }) : '-';
    box.innerHTML = `
      <div class="ecom-mr-bar">
        <div class="ecom-mr-group">
          <button type="button" class="ecom-mr-back" data-md="back" title="Back to the inbox"><i class="fa fa-chevron-left"></i> Inbox</button>
          ${m.email ? '<button type="button" class="ecom-mail-ico" data-md="mail" title="Reply by email" aria-label="Reply by email"><i class="fa fa-reply"></i></button>' : ''}
          ${canWa ? `<button type="button" class="ecom-mail-ico is-wa" data-md="wa" data-wa="${esc(waNo)}" title="Reply on WhatsApp" aria-label="Reply on WhatsApp"><i class="fa-brands fa-whatsapp"></i></button>` : ''}
          ${m.phone ? '<button type="button" class="ecom-mail-ico" data-md="tel" title="Copy phone number" aria-label="Copy phone number"><i class="fa fa-copy"></i></button>' : ''}
        </div>
        <div class="ecom-mr-group">
          <button type="button" class="ecom-mail-ico" data-md="read" title="${m.is_read ? 'Mark as unread' : 'Mark as read'}" aria-label="${m.is_read ? 'Mark as unread' : 'Mark as read'}"><i class="fa ${m.is_read ? 'fa-envelope' : 'fa-envelope-open'}"></i></button>
          <button type="button" class="ecom-mail-ico is-danger" data-md="del" title="Delete message" aria-label="Delete message"><i class="fa fa-trash-can"></i></button>
        </div>
      </div>
      <div class="ecom-mr-scroll">
        <article class="ecom-mr-paper">
          <header class="ecom-mr-head">
            <span class="ecom-md-av">${esc(initial(msgWho(m)))}</span>
            <div class="ecom-mr-who">
              <div class="ecom-mr-from"><b>${esc(msgWho(m))}</b><time>${esc(full)}</time></div>
              <div class="ecom-mr-line"><span>To:</span> ${esc(s.store?.name || 'Your store')}${m.branch ? ` <em>- ${esc(m.branch)}</em>` : ''}</div>
              ${m.email ? `<div class="ecom-mr-line"><span>Email:</span> <a href="#" data-md="mail">${esc(m.email)}</a></div>` : ''}
              ${m.phone ? `<div class="ecom-mr-line"><span>Phone:</span> <a href="#" data-md="tel" title="Copy phone number">${esc(m.phone)}</a></div>` : ''}
            </div>
          </header>
          <h2 class="ecom-mr-subj">${esc(m.subject || 'No subject')}</h2>
          <div class="ecom-mr-body">${m.message ? esc(m.message) : '<span class="ecom-mr-muted">No message text.</span>'}</div>
          ${extra.length ? `<div class="ecom-mr-group-list"><div class="ecom-mr-group-h">Other details</div><div class="ecom-mr-inset">
            ${extra.map(f => `<div class="ecom-mr-kv"><span>${esc(f.label)}</span><b>${esc(f.value || '-')}</b></div>`).join('')}</div></div>` : ''}
          <div class="ecom-mr-actions">
            ${m.email ? '<button type="button" class="ecom-mac-btn primary" data-md="mail" title="Answer by email"><i class="fa fa-reply"></i> Reply</button>' : ''}
            ${canWa ? `<button type="button" class="ecom-mac-btn" data-md="wa" title="Answer on WhatsApp" data-wa="${esc(waNo)}"><i class="fa-brands fa-whatsapp" style="color:#25d366"></i> WhatsApp</button>` : ''}
            ${m.phone ? '<button type="button" class="ecom-mac-btn" data-md="tel" title="Copy the phone number"><i class="fa fa-copy"></i> Copy phone</button>' : ''}
          </div>
        </article>
      </div>`;
  }

  // Mail-style list date: time today, "Yesterday", weekday this week, else short date.
  function mailDate(iso) {
    if (!iso) return '-';
    const d = new Date(iso), now = new Date();
    const day = x => new Date(x.getFullYear(), x.getMonth(), x.getDate()).getTime();
    const diff = Math.round((day(now) - day(d)) / 86400000);
    if (diff === 0) return d.toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' });
    if (diff === 1) return 'Yesterday';
    if (diff > 1 && diff < 7) return d.toLocaleDateString(undefined, { weekday: 'long' });
    return d.toLocaleDateString(undefined, { day: 'numeric', month: 'numeric', year: '2-digit' });
  }

  async function setMessageRead(m, read, quiet) {
    const res = await API.ecomMessageUpdate(m.id, { read });
    if (res.status !== 200) { if (!quiet) toast(errMsg(res, 'Could not update the message.'), 'error'); return; }
    Object.assign(m, res.body.data);
    const i = s.msgs.findIndex(x => x.id === m.id);
    if (i >= 0) s.msgs[i] = m;
    setUnread(res.body.meta?.unread ?? s.unread);
    renderMessageList();
    if (s.msgSel === m.id) renderMessageDetail(m);
  }

  let deletingMsg = false;
  async function deleteMessage(m) {
    if (deletingMsg) return;
    deletingMsg = true;
    const ok = await ask('Delete this message?', `The message from ${msgWho(m)} will be deleted. This cannot be undone.`, 'Delete');
    deletingMsg = false;
    if (!ok) return;
    const res = await API.ecomMessageDelete(m.id);
    if (res.status !== 200) { toast(errMsg(res, 'Could not delete the message.'), 'error'); return; }
    setUnread(res.body.meta?.unread ?? s.unread);
    s.msgSel = null;
    toast('Message deleted.', 'info');
    loadMessages();
  }

  async function readAllMessages() {
    if (!s.unread) { toast('There are no unread messages.', 'info'); return; }
    const res = await API.ecomMessagesReadAll();
    if (res.status !== 200) { toast(errMsg(res, 'Could not update the messages.'), 'error'); return; }
    setUnread(0);
    loadMessages(true);
  }

  function onMessageDetailClick(e) {
    const b = e.target.closest('[data-md]');
    if (!b) return;
    e.preventDefault();
    const m = s.msgCurrent;
    if (!m || m.id !== s.msgSel) return;
    const act = b.dataset.md;
    if (act === 'back') { s.msgSel = null; renderMessageList(); renderMessageDetail(null); }
    if (act === 'read') setMessageRead(m, !m.is_read);
    if (act === 'del')  deleteMessage(m);
    if (act === 'mail') {
      const subj = m.subject ? 'Re: ' + m.subject : `Your message to ${s.store?.name || 'our store'}`;
      window.electronAPI.openExternal(`mailto:${m.email}?subject=${encodeURIComponent(subj)}`);
    }
    if (act === 'wa')  window.electronAPI.openExternal(`https://wa.me/${b.dataset.wa}?text=${encodeURIComponent(`Hi ${m.name || ''}, thank you for contacting ${s.store?.name || 'us'}.`.replace('Hi ,', 'Hi,'))}`);
    if (act === 'tel') { copyToClipboard(m.phone).then(() => toast('Phone number copied.', 'info'), () => toast('Could not copy.', 'error')); }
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
         <button class="svc-form-btn" data-pg="-1" title="Previous page" aria-label="Previous page" ${meta.current_page <= 1 ? 'disabled' : ''} style="padding:3px 9px"><i class="fa fa-chevron-left"></i></button>
         <button class="svc-form-btn" data-pg="1" title="Next page" aria-label="Next page" ${meta.current_page >= meta.last_page ? 'disabled' : ''} style="padding:3px 9px"><i class="fa fa-chevron-right"></i></button>`
      : (meta.total ? `<span>${meta.total} order${meta.total === 1 ? '' : 's'}</span>` : '');
    pager.querySelectorAll('[data-pg]').forEach(b => b.addEventListener('click', () => { s.ordPage += Number(b.dataset.pg); loadOrders(); }));
  }

  async function openOrder(id) {
    const modal = $('#ecom-order-modal');
    alertEl('#ecom-om-alert', '');
    s.order = null;
    $('#ecom-om-title').textContent = 'Loading…';
    $('#ecom-om-sub').textContent = '';
    $('#ecom-om-tag').innerHTML = '';
    $('#ecom-om-copy-no').style.display = 'none';
    ['#ecom-om-customer', '#ecom-om-ship', '#ecom-om-placed', '#ecom-om-cnote', '#ecom-om-payment', '#ecom-om-items',
     '#ecom-om-steps', '#ecom-om-pay-seg', '#ecom-om-pay-note', '#ecom-om-timeline'].forEach(sel => { $(sel).innerHTML = ''; });
    $('#ecom-om-count').textContent = '';
    $('#ecom-om-save').disabled = true;
    $('#ecom-om-dirty').style.display = 'none';
    if (!macIsOpen('#ecom-order-modal')) macShow(modal);
    const res = await API.ecomOrder(id);
    if (res.status !== 200) { alertEl('#ecom-om-alert', errMsg(res, 'Failed to load order.')); return; }
    fillOrder(res.body.data);
  }

  // Small copy icon next to a value in the order window (one handler in wireOrderWindow)
  const copyBtn = (value, label) => value
    ? `<button type="button" class="ecom-om-copy" data-copy="${esc(value)}" data-copy-label="${esc(label)}" title="Copy ${esc(label.toLowerCase())}"><i class="fa fa-copy"></i></button>`
    : '';

  // Status as a coloured dot + label (macOS style), used in the order window
  const dotTag = (map, key) =>
    `<span class="ecom-om-tag"><span class="ed-dot ed-dot-${esc(key)}"></span>${esc(map[key]?.label || key)}</span>`;

  function fillOrder(o) {
    s.order = o;
    $('#ecom-om-save').disabled = false;
    const items = o.items || [];
    const nItems = items.reduce((a, i) => a + (+i.quantity || 0), 0);
    $('#ecom-om-title').textContent = `Order ${o.order_no}`;
    const copyNo = $('#ecom-om-copy-no');
    copyNo.dataset.copy = o.order_no || '';
    copyNo.style.display = o.order_no ? '' : 'none';
    $('#ecom-om-sub').textContent   = `Placed ${fmtDate(o.placed_at)} · ${nItems} item${nItems === 1 ? '' : 's'}`;
    $('#ecom-om-tag').innerHTML     = dotTag(STATUS, o.status);

    const initial = ((o.customer_name || '?').trim()[0] || '?').toUpperCase();
    const contact = [
      o.customer_phone ? `<span class="ecom-om-copyable"><a href="#" data-tel="${esc(o.customer_phone)}" title="Copy phone"><i class="fa fa-phone"></i> ${esc(o.customer_phone)}</a>${copyBtn(o.customer_phone, 'Phone number')}</span>` : '',
      o.customer_email ? `<span class="ecom-om-copyable"><a href="#" data-mail="${esc(o.customer_email)}" title="Send email"><i class="fa fa-envelope"></i> ${esc(o.customer_email)}</a>${copyBtn(o.customer_email, 'Email')}</span>` : '',
    ].filter(Boolean).join('');
    $('#ecom-om-customer').innerHTML = `
      <span class="ecom-om-avatar">${esc(initial)}</span>
      <span class="ecom-om-party-body">
        <span class="ecom-om-label">Customer</span>
        <span class="ecom-om-name ecom-om-copyable"><span class="ecom-om-ellipsis">${esc(o.customer_name || '-')}</span>${copyBtn(o.customer_name, 'Customer name')}</span>
        <span class="ecom-om-contact">${contact || '<span>-</span>'}</span>
      </span>`;
    const showCity = o.shipping_city && o.shipping_city.trim().toLowerCase() !== (o.shipping_address || '').trim().toLowerCase();
    const fullAddress = [o.shipping_address, showCity ? o.shipping_city : ''].map(v => (v || '').trim()).filter(Boolean).join(', ');
    $('#ecom-om-ship').innerHTML = `
      <span class="ecom-om-avatar"><i class="fa fa-truck-fast"></i></span>
      <span class="ecom-om-party-body">
        <span class="ecom-om-label">Ship to</span>
        <span class="ecom-om-name is-wrap ecom-om-copyable">${copyBtn(fullAddress, 'Address')}<span>${esc(o.shipping_address || '-')}</span></span>
        ${showCity ? `<span class="ecom-om-chip"><i class="fa fa-location-dot"></i> ${esc(o.shipping_city)}</span>` : ''}
      </span>`;
    $('#ecom-om-placed').textContent = fmtDate(o.placed_at);
    $('#ecom-om-cnote').innerHTML = o.notes
      ? `<div class="ecom-om-note"><i class="fa fa-comment-dots"></i> <b>Customer note:</b> ${esc(o.notes)}</div>` : '';
    // Answers to the store's extra checkout fields (label as it was when ordered).
    const answers = o.custom_fields || [];
    if (answers.length) {
      $('#ecom-om-cnote').insertAdjacentHTML('beforeend', `
        <div class="ecom-om-answers"><div class="ecom-om-answers-h"><i class="fa fa-list-check"></i> Checkout details</div>
          ${answers.map(a => `<div class="ecom-om-ans ecom-om-copyable"><span>${esc(a.label)}</span><b>${esc(a.value || '-')}</b>${copyBtn(a.value, a.label || 'Value')}</div>`).join('')}
        </div>`);
    }
    $('#ecom-om-customer').querySelector('[data-mail]')?.addEventListener('click', e => {
      e.preventDefault();
      window.electronAPI.openExternal('mailto:' + e.currentTarget.dataset.mail + '?subject=' + encodeURIComponent('Your order ' + o.order_no));
    });
    $('#ecom-om-customer').querySelector('[data-tel]')?.addEventListener('click', e => {
      e.preventDefault();
      const a = e.currentTarget;
      copyToClipboard(a.dataset.tel).then(() => flashCopiedBadge(a, 'Phone number copied'), () => toast('Could not copy.', 'error'));
    });

    const fig = (label, val, cls = '') => `<div class="ecom-om-fig${cls}">${label}<b>${val}</b></div>`;
    $('#ecom-om-payment').innerHTML =
      fig('Items', nItems) +
      fig('Subtotal', money(o.subtotal)) +
      fig('Shipping', o.shipping_fee ? money(o.shipping_fee) : 'Free') +
      fig('Payment', esc(PAY_METHOD[o.payment_method] || o.payment_method || '-')) +
      fig('Total', money(o.total), ' is-total');

    $('#ecom-om-count').textContent = items.length ? `${items.length}` : '';
    $('#ecom-om-items').innerHTML = items.length
      ? items.map(i => `
        <div class="ecom-om-item">
          <span class="ecom-om-qty">${+i.quantity}×</span>
          <span class="ecom-om-item-main">
            <b>${esc(i.name)}</b>
            <small class="ecom-om-copyable">${i.sku ? 'SKU ' + esc(i.sku) + copyBtn(i.sku, 'SKU') + ' · ' : ''}${money(i.unit_price)} each</small>
          </span>
          <span class="ecom-om-item-total">${money(i.line_total)}</span>
        </div>`).join('')
      : '<div class="ecom-om-item ecom-om-muted">No items.</div>';
    $('#ecom-om-status').value   = o.status;
    $('#ecom-om-pay').value      = o.payment_status;
    $('#ecom-om-tracking').value = o.tracking_no || '';
    $('#ecom-om-note').value     = o.internal_note || '';
    renderSteps();
    renderPay();
    renderTimeline(o.events || []);
    markDirty();
  }

  // ── Order progress stepper ────────────────────────────────────────────────
  const FLOW = ['pending', 'confirmed', 'processing', 'shipped', 'delivered'];

  // When the order last moved to each status / payment status (from the history)
  function reachedTimes(o) {
    const st = {}, pay = {};
    (o.events || []).forEach(e => {
      if (e.type === 'placed') st.pending = st.pending || e.at;
      if (e.type === 'status' && e.to) st[e.to] = e.at;
      if (e.type === 'payment' && e.to) pay[e.to] = e.at;
    });
    if (!st.pending) st.pending = o.placed_at;
    if (!pay.paid && o.paid_at) pay.paid = o.paid_at;
    return { st, pay };
  }

  function renderSteps() {
    const o = s.order;
    if (!o) return;
    const cur       = $('#ecom-om-status').value;
    const cancelled = cur === 'cancelled';
    const curIdx    = FLOW.indexOf(cur);
    const savedIdx  = FLOW.indexOf(o.status);
    const { st }    = reachedTimes(o);

    $('#ecom-om-steps').innerHTML = (cancelled
      ? `<div class="ecom-om-cancelled"><i class="fa fa-ban"></i> <b>This order is cancelled</b>
           <span>${o.status === 'cancelled' && st.cancelled ? 'on ' + esc(fmtDate(st.cancelled)) : 'Save to confirm'}</span></div>`
      : '') +
      `<div class="ecom-om-stepper${cancelled ? ' is-off' : ''}">` +
      FLOW.map((k, i) => {
        const state = cancelled ? '' : i < curIdx ? ' is-done' : i === curIdx ? ' is-current' : '';
        const when  = (!cancelled && i === curIdx && cur !== o.status) ? 'Set on save'
                    : (i <= savedIdx && st[k]) ? fmtDate(st[k]) : '';
        return `<button type="button" class="ecom-om-step${state}" data-step="${k}" ${cancelled ? 'disabled' : ''}>
            <span class="ecom-om-step-dot"><i class="fa ${i < curIdx && !cancelled ? 'fa-check' : STATUS[k].icon}"></i></span>
            <span class="ecom-om-step-label">${STATUS[k].label}</span>
            <span class="ecom-om-step-time${when === 'Set on save' ? ' is-new' : ''}">${esc(when) || '&nbsp;'}</span>
          </button>`;
      }).join('') + '</div>';

    const cb = $('#ecom-om-cancel-order');
    cb.innerHTML = cancelled ? '<i class="fa fa-rotate-left"></i> Reopen order' : '<i class="fa fa-ban"></i> Cancel order';
    cb.classList.toggle('is-reopen', cancelled);
  }

  function setStatus(v) {
    $('#ecom-om-status').value = v;
    renderSteps();
    markDirty();
  }

  // ── Payment ───────────────────────────────────────────────────────────────
  function renderPay() {
    const o = s.order;
    if (!o) return;
    const cur = $('#ecom-om-pay').value;
    $('#ecom-om-pay-seg').innerHTML = Object.entries(PAY_STATUS).map(([k, m]) =>
      `<button type="button" class="ecom-om-seg-btn is-${k}${k === cur ? ' is-on' : ''}" data-pay="${k}"><i class="fa ${m.icon}"></i> ${m.label}</button>`).join('');

    const { pay } = reachedTimes(o);
    const method  = esc(PAY_METHOD[o.payment_method] || o.payment_method || '-');
    let note;
    if (cur !== o.payment_status)  note = `Will be marked <b>${PAY_STATUS[cur].label.toLowerCase()}</b> when you save.`;
    else if (cur === 'paid')       note = `<i class="fa fa-circle-check" style="color:#34c759"></i> Paid${pay.paid ? ' on <b>' + esc(fmtDate(pay.paid)) + '</b>' : ''} via ${method}.`;
    else if (cur === 'refunded')   note = `<i class="fa fa-rotate-left" style="color:#ff453a"></i> Refunded${pay.refunded ? ' on <b>' + esc(fmtDate(pay.refunded)) + '</b>' : ''}.`;
    else if (o.payment_method === 'cod') note = `<i class="fa fa-money-bill-wave"></i> Collect <b>${money(o.total)}</b> in cash on delivery.`;
    else if (o.payment_method === 'bank_transfer') note = `<i class="fa fa-building-columns"></i> Waiting for a bank transfer of <b>${money(o.total)}</b>. Mark paid once it reaches your account.`;
    else note = `<i class="fa fa-clock"></i> Waiting for the ${method} payment.`;
    if (o.payment_reference) note += `<div class="ecom-om-ref ecom-om-copyable">Reference: <code>${esc(o.payment_reference)}</code>${copyBtn(o.payment_reference, 'Payment reference')}</div>`;
    $('#ecom-om-pay-note').innerHTML = note;
  }

  // ── Activity timeline (newest first) ─────────────────────────────────────
  const relTime = iso => {
    if (!iso) return '';
    const m = Math.round((Date.now() - new Date(iso).getTime()) / 60000);
    if (m < 1)  return 'just now';
    if (m < 60) return `${m} min ago`;
    const h = Math.round(m / 60);
    if (h < 24) return `${h} hr${h === 1 ? '' : 's'} ago`;
    const d = Math.round(h / 24);
    return d < 30 ? `${d} day${d === 1 ? '' : 's'} ago` : '';
  };

  function renderTimeline(events) {
    const online = !['cod', 'bank_transfer'].includes(s.order?.payment_method);
    const rows = events.slice().reverse().map(e => {
      let icon, cls, text;
      if (e.type === 'placed') {
        icon = 'fa-bag-shopping'; cls = 'pending'; text = 'Order placed on the website';
      } else if (e.type === 'status') {
        icon = STATUS[e.to]?.icon || 'fa-circle'; cls = e.to;
        text = `Order ${e.to === 'cancelled' ? 'cancelled' : `moved to <b>${esc(STATUS[e.to]?.label || e.to)}</b>`}${e.from ? ` <span class="ecom-om-from">from ${esc(STATUS[e.from]?.label || e.from)}</span>` : ''}`;
      } else if (e.type === 'payment') {
        icon = PAY_STATUS[e.to]?.icon || 'fa-wallet'; cls = e.to;
        text = e.to === 'paid' && !e.by && online ? 'Payment received online'
             : `Payment marked <b>${esc(PAY_STATUS[e.to]?.label || e.to)}</b>`;
      } else {
        icon = 'fa-truck'; cls = 'confirmed';
        text = e.to ? `Tracking number set to <b>${esc(e.to)}</b>` : 'Tracking number removed';
      }
      const by  = e.by || (e.type === 'placed' ? 'Customer' : 'Automatic');
      const rel = relTime(e.at);
      return `<div class="ecom-om-tl">
          <span class="ecom-om-tl-dot ed-dot-${esc(cls)}"><i class="fa ${icon}"></i></span>
          <div class="ecom-om-tl-body">
            <div class="ecom-om-tl-text">${text}</div>
            <div class="ecom-om-tl-meta">${esc(by)} · ${esc(fmtDate(e.at))}${rel ? ` · ${rel}` : ''}</div>
          </div>
        </div>`;
    });
    $('#ecom-om-timeline').innerHTML = rows.join('') || '<div class="ecom-om-item ecom-om-muted">No activity yet.</div>';
  }

  // ── Unsaved changes ───────────────────────────────────────────────────────
  function orderDirty() {
    const o = s.order;
    if (!o) return false;
    return $('#ecom-om-status').value !== o.status
        || $('#ecom-om-pay').value !== o.payment_status
        || (strOrNull('#ecom-om-tracking') || '') !== (o.tracking_no || '')
        || (strOrNull('#ecom-om-note') || '') !== (o.internal_note || '');
  }
  function markDirty() {
    const d = orderDirty();
    $('#ecom-om-save').disabled = !d;
    $('#ecom-om-dirty').style.display = d ? '' : 'none';
    if (d) alertEl('#ecom-om-alert', '');
  }

  async function saveOrder() {
    if (!s.order || !orderDirty()) return;
    const btn = $('#ecom-om-save');
    btn.disabled = true;
    const res = await API.ecomOrderUpdate(s.order.id, {
      status:         $('#ecom-om-status').value,
      payment_status: $('#ecom-om-pay').value,
      tracking_no:    strOrNull('#ecom-om-tracking'),
      internal_note:  strOrNull('#ecom-om-note'),
    });
    if (res.status !== 200) { btn.disabled = false; alertEl('#ecom-om-alert', errMsg(res, 'Update failed.')); return; }
    fillOrder(res.body.data);
    alertEl('#ecom-om-alert', 'Changes saved.', true);
    if (s.view === 'orders') loadOrders(); else if (s.view === 'dashboard') loadDashboard();
  }

  let closingOrder = false; // stops Esc/backdrop from stacking a second dialog
  const closeOrder = async () => {
    if (closingOrder) return;
    if (orderDirty()) {
      closingOrder = true;
      try {
        if (!(await askDiscard('order changes'))) return;
      } finally { closingOrder = false; }
    }
    macHide($('#ecom-order-modal'));
    s.order = null;
  };

  function wireOrderWindow() {
    // Every copy icon in the window: data-copy holds the value, data-copy-from points at an input
    $('#ecom-order-modal')?.addEventListener('click', e => {
      const b = e.target.closest('.ecom-om-copy');
      if (!b) return;
      e.preventDefault();
      e.stopPropagation();
      const value = (b.dataset.copyFrom ? $(b.dataset.copyFrom)?.value : b.dataset.copy || '').trim();
      const label = b.dataset.copyLabel || 'Text';
      if (!value) { flashCopiedBadge(b, `No ${label.toLowerCase()} to copy`); return; }
      copyToClipboard(value).then(() => {
        flashCopiedBadge(b, `${label} copied`);
        b.classList.add('is-copied');
        b.innerHTML = '<i class="fa fa-check"></i>';
        clearTimeout(b._t);
        b._t = setTimeout(() => { b.classList.remove('is-copied'); b.innerHTML = '<i class="fa fa-copy"></i>'; }, 1400);
      }, () => toast('Could not copy.', 'error'));
    });
    $('#ecom-om-steps')?.addEventListener('click', e => {
      const b = e.target.closest('[data-step]');
      if (b && !b.disabled) setStatus(b.dataset.step);
    });
    $('#ecom-om-cancel-order')?.addEventListener('click', () => {
      const o = s.order;
      if (!o) return;
      if ($('#ecom-om-status').value === 'cancelled') setStatus(o.status !== 'cancelled' ? o.status : 'pending');
      else setStatus('cancelled');
    });
    $('#ecom-om-pay-seg')?.addEventListener('click', e => {
      const b = e.target.closest('[data-pay]');
      if (!b) return;
      $('#ecom-om-pay').value = b.dataset.pay;
      renderPay();
      markDirty();
    });
    ['#ecom-om-tracking', '#ecom-om-note'].forEach(sel => $(sel)?.addEventListener('input', markDirty));
  }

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
    tbody.innerHTML = '<tr><td colspan="11" class="ecom-empty">Loading…</td></tr>';
    await ensureStore();
    loadCategories();
    const res = await API.ecomListings(s.lstQ, s.lstState, s.lstCat);
    if (res.status !== 200) {
      s.listings = [];
      syncSelection();
      tbody.innerHTML = `<tr><td colspan="11" class="ecom-empty" style="color:#ef4444">${esc(errMsg(res, 'Failed to load online products.'))}</td></tr>`;
      return;
    }
    s.listings = res.body.data || [];
    syncSelection();
    if (!s.listings.length) {
      tbody.innerHTML = `<tr><td colspan="11" class="ecom-empty">${s.lstQ || s.lstState || s.lstCat ? 'No matching online products.' : 'No products on your website yet. Click <strong>Add Products</strong> to publish items from your catalog.'}</td></tr>`;
      return;
    }
    tbody.innerHTML = s.listings.map(l => `
      <tr class="${s.lstSel.has(l.id) ? 'is-selected' : ''}">
        <td class="ecom-sel-cell"><input type="checkbox" data-sel="${l.id}" aria-label="Select" ${s.lstSel.has(l.id) ? 'checked' : ''}></td>
        <td>${l.image_url ? `<img class="ecom-thumb" src="${esc(l.image_url)}" alt="">` : '<span class="ecom-thumb"><i class="fa fa-image"></i></span>'}</td>
        <td style="font-size:12px;font-weight:600">${esc(l.title)}${l.custom_title ? `<div style="font-weight:400;color:var(--text-muted);font-size:11px">${esc(l.product_name)}</div>` : ''}${l.product_active ? '' : '<div style="color:#ef4444;font-size:11px"><i class="fa fa-triangle-exclamation"></i> Product inactive - hidden on website</div>'}${l.has_variants ? `<div style="font-weight:500;color:${l.variants_online ? 'var(--accent)' : '#ef4444'};font-size:11px"><i class="fa fa-layer-group"></i> ${l.variants_online ? `${l.variants_online === l.variants_total ? 'All' : `${l.variants_online} of`} ${l.variants_total} variants on website` : 'No variants on sale - hidden on website'}</div>` : ''}</td>
        <td style="font-size:12px;color:var(--text-muted)">${esc(l.sku || '-')}</td>
        <td>${catChips(l.categories)}</td>
        <td class="ecom-num" style="font-size:12px;color:var(--text-muted)">${money(l.base_price)}</td>
        <td class="ecom-num" style="font-size:12px;font-weight:600">${money(l.price)}${l.compare_at_price ? `<div style="font-weight:400;color:var(--text-muted);text-decoration:line-through;font-size:11px">${money(l.compare_at_price)}</div>` : ''}</td>
        <td class="ecom-num" style="font-size:12px;${l.stock_quantity > 0 ? '' : 'color:#ef4444'}">${+l.stock_quantity}</td>
        <td style="text-align:center"><label class="ecom-switch" title="Show this product on the website"><input type="checkbox" data-toggle="is_published" data-id="${l.id}" ${l.is_published ? 'checked' : ''}><span></span></label></td>
        <td style="text-align:center"><label class="ecom-switch" title="Mark this product as featured"><input type="checkbox" data-toggle="is_featured" data-id="${l.id}" ${l.is_featured ? 'checked' : ''}><span></span></label></td>
        <td style="text-align:right;white-space:nowrap">
          <button class="crm-card-btn" data-edit="${l.id}" title="Edit"><i class="fa fa-pencil"></i></button>
          <button class="crm-card-btn" style="color:#ef4444" data-remove="${l.id}" title="Remove from website"><i class="fa fa-trash"></i></button>
        </td>
      </tr>`).join('');

    tbody.querySelectorAll('[data-sel]').forEach(cb => cb.addEventListener('change', () => {
      const id = Number(cb.dataset.sel);
      cb.checked ? s.lstSel.add(id) : s.lstSel.delete(id);
      cb.closest('tr').classList.toggle('is-selected', cb.checked);
      syncSelection();
    }));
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

  // ── Multi-select + bulk actions ──────────────────────────────────────────
  // Drops ids no longer in the shown list, then refreshes the header box and the bulk bar.
  function syncSelection() {
    if (!s.lstSel) s.lstSel = new Set();
    const shown = new Set((s.listings || []).map(l => l.id));
    [...s.lstSel].forEach(id => { if (!shown.has(id)) s.lstSel.delete(id); });
    const n = s.lstSel.size, total = shown.size;
    const all = $('#ecom-lst-all');
    if (all) {
      all.checked = total > 0 && n === total;
      all.indeterminate = n > 0 && n < total;
      all.disabled = total === 0;
    }
    const bar = $('#ecom-lst-bulk');
    if (bar) bar.hidden = n === 0;
    const cnt = $('#ecom-lst-bulk-count');
    if (cnt) cnt.textContent = `${n} selected`;
  }

  function selectAllListings(on) {
    s.lstSel = new Set(on ? (s.listings || []).map(l => l.id) : []);
    $('#ecom-lst-body').querySelectorAll('[data-sel]').forEach(cb => {
      cb.checked = on;
      cb.closest('tr').classList.toggle('is-selected', on);
    });
    syncSelection();
  }

  const BULK_DONE = { publish: 'shown on your website', hide: 'hidden', feature: 'featured', unfeature: 'unfeatured', delete: 'removed from your website' };

  async function runBulk(action, btn) {
    if (s.bulkBusy || !s.lstSel.size) return;
    const ids = [...s.lstSel];
    const n = ids.length, noun = `product${n === 1 ? '' : 's'}`;
    s.bulkBusy = true;
    if (action === 'delete' && !(await ask(`Remove ${n} ${noun} from website?`, 'They will no longer show on your website. They stay in your catalog.', 'Remove'))) {
      s.bulkBusy = false;
      return;
    }
    const btns = [...$('#ecom-lst-bulk').querySelectorAll('button')];
    const html = btn.innerHTML;
    btns.forEach(b => { b.disabled = true; });
    btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Working...';
    const res = await API.ecomListingsBulk(ids, action);
    btns.forEach(b => { b.disabled = false; });
    btn.innerHTML = html;
    s.bulkBusy = false;
    if (res.status !== 200) { toast(errMsg(res, 'Bulk update failed.'), 'error'); return; }
    if (action === 'delete') s.lstSel.clear();
    toast(`${n} ${noun} ${BULK_DONE[action]}.`, 'info');
    loadListings();
  }

  function openListing(l) {
    if (!l) return;
    $('#ecom-lm-id').value         = l.id;
    const sub = $('#ecom-lm-product');
    sub.textContent = `${l.product_name} - catalog price ${money(l.base_price)}`;
    sub.title = sub.textContent;
    $('#ecom-lm-title').value      = l.custom_title || '';
    $('#ecom-lm-price').value      = l.online_price ?? '';
    $('#ecom-lm-compare').value    = l.compare_at_price ?? '';
    $('#ecom-lm-desc').value       = l.description || '';
    $('#ecom-lm-published').checked = l.is_published;
    $('#ecom-lm-featured').checked  = l.is_featured;
    // A product with variants: tick which ones are sold on the website
    s.lmVars = l.has_variants ? new Set((l.variants || []).filter(v => v.on).map(v => v.id)) : null;
    s.lmVarList = l.has_variants ? (l.variants || []) : [];
    $('#ecom-lm-vars-wrap').hidden = !l.has_variants || !s.lmVarList.length;
    renderLmVars();
    alertEl('#ecom-lm-alert', '');
    macShow($('#ecom-lst-modal'));
    $('#ecom-lst-modal .mac-form-body').scrollTop = 0; // not where the last product was left
    if (!PHONE_SCREEN.matches) setTimeout(() => $('#ecom-lm-price')?.focus(), 80); // on phones the keyboard would cover the form
  }

  function renderLmVars() {
    const box = $('#ecom-lm-vars');
    if (!s.lmVars || !box) return;
    const list = s.lmVarList;
    const n = s.lmVars.size, all = n === list.length;
    box.innerHTML = list.map(v => `
      <label class="ecom-pick-row">
        <input type="checkbox" data-lm-var="${v.id}" ${s.lmVars.has(v.id) ? 'checked' : ''}>
        ${v.image_url ? `<img class="ecom-thumb" src="${esc(v.image_url)}" alt="">` : '<span class="ecom-thumb"><i class="fa fa-image"></i></span>'}
        <span style="flex:1;min-width:0">${esc(v.label)}<div style="color:var(--text-muted);font-size:11px">${esc(v.sku || 'No SKU')} · stock ${+v.stock_quantity}</div></span>
        <strong class="ecom-num">${money(v.unit_price)}</strong>
      </label>`).join('');
    $('#ecom-lm-vars-count').textContent = `${n} of ${list.length}`;
    const allCb = $('#ecom-lm-vars-all');
    allCb.checked = all;
    allCb.indeterminate = n > 0 && !all;
    $('#ecom-lm-vars-note').textContent = all
      ? 'All variants are on sale. Sizes or colours you add later show up on the website too.'
      : n ? 'Only the ticked variants are on sale. Variants you add later stay off the website until you tick them here.'
        : 'Tick at least one variant.';
    box.querySelectorAll('[data-lm-var]').forEach(cb => cb.addEventListener('change', () => {
      const id = Number(cb.dataset.lmVar);
      if (cb.checked) s.lmVars.add(id); else s.lmVars.delete(id);
      renderLmVars();
    }));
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
    if (s.lmVars && s.lmVarList.length) {
      if (!s.lmVars.size) { alertEl('#ecom-lm-alert', 'Tick at least one variant, or turn off "Visible on website" to hide the product.'); return; }
      // Every variant ticked = all, so variants added later show up too
      body.variant_ids = s.lmVars.size === s.lmVarList.length ? null : [...s.lmVars];
    }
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
    macHide($('#ecom-lst-modal'));
    loadListings();
  }

  // ── Add products picker ──────────────────────────────────────────────────
  function openAdd() {
    s.picked = new Set();
    s.pickVar = new Map(); // main product id -> Set of ticked variant ids
    s.openVar = new Set(); // main products whose variant list is open
    $('#ecom-add-search').value = '';
    $('#ecom-add-cat').value    = '';
    $('#ecom-add-all').checked  = false;
    $('#ecom-add-list').innerHTML = ''; // fresh spinner, not last time's rows
    alertEl('#ecom-add-alert', '');
    updateAddBtn();
    macShow($('#ecom-add-modal'));
    loadCategories();
    loadCandidates();
    if (!PHONE_SCREEN.matches) setTimeout(() => $('#ecom-add-search')?.focus(), 80); // on phones the keyboard would cover the list
  }

  // Each search sends a request; only the newest one may draw the list, or a slow older reply
  // lands after a newer one and shows the wrong products. While loading, the current rows stay
  // (dimmed) so the window does not collapse to a one-line box on every keystroke.
  let candSeq = 0;
  async function loadCandidates() {
    const list = $('#ecom-add-list');
    const seq = ++candSeq;
    const catId = $('#ecom-add-cat').value;
    const q = $('#ecom-add-search').value.trim();
    if (list.querySelector('.ecom-pick-row')) list.classList.add('is-loading');
    else list.innerHTML = '<div class="ecom-empty ecom-pick-loading"><i class="fa fa-spinner fa-spin"></i> Loading products...</div>';
    let res;
    try {
      res = await API.ecomListingCandidates(q, catId);
    } catch (e) {
      res = { status: 0, body: { message: 'Could not reach the server.' } };
    }
    if (seq !== candSeq) return; // a newer search has started
    list.classList.remove('is-loading');
    if (res.status !== 200) { list.innerHTML = `<div class="ecom-empty" style="color:#ef4444">${esc(errMsg(res, 'Failed to load products.'))}</div>`; return; }
    s.candidates = res.body?.data || [];
    const cat = s.categories.find(c => String(c.id) === catId);
    $('#ecom-add-all-lbl').textContent = cat ? `Select all in "${cat.name}" (${s.candidates.length})` : 'Select all shown';
    $('#ecom-add-all').checked = s.candidates.length > 0 && s.candidates.every(p => s.picked.has(p.id));
    renderCandidates();
  }

  // A product with variants is one row (one product on the website) with an arrow that opens
  // its variants, so the ones to sell can be ticked one by one. All ticked = every variant,
  // also sizes added later.
  const hasVars = p => !!(p.has_variants && (p.variants || []).length);
  function pickAll(p, on) {
    if (on) s.picked.add(p.id); else s.picked.delete(p.id);
    if (hasVars(p)) {
      if (on) s.pickVar.set(p.id, new Set(p.variants.map(v => v.id)));
      else s.pickVar.delete(p.id);
    }
  }
  function priceRange(p) {
    if (!hasVars(p)) return money(p.unit_price);
    const ps = p.variants.map(v => +v.unit_price);
    const lo = Math.min(...ps), hi = Math.max(...ps);
    return lo === hi ? money(lo) : `${money(lo)} - ${money(hi)}`;
  }

  function renderCandidates() {
    const list = $('#ecom-add-list');
    const catId = $('#ecom-add-cat').value;
    const thumb = url => url ? `<img class="ecom-thumb" src="${esc(url)}" alt="">` : '<span class="ecom-thumb"><i class="fa fa-image"></i></span>';
    const catsTxt = p => (p.categories || []).length ? ' · ' + esc(p.categories.map(c => c.name).join(', ')) : '';
    list.innerHTML = s.candidates.length
      ? s.candidates.map(p => {
        if (!hasVars(p)) {
          return `
        <label class="ecom-pick-row">
          <input type="checkbox" data-pick="${p.id}" ${s.picked.has(p.id) ? 'checked' : ''}>
          ${thumb(p.image_url)}
          <span style="flex:1;min-width:0">${esc(p.name)}<div style="color:var(--text-muted);font-size:11px">${esc(p.sku || 'No SKU')} · stock ${+p.stock_quantity}${catsTxt(p)}</div></span>
          <strong class="ecom-num">${money(p.unit_price)}</strong>
        </label>`;
        }
        const sel = s.pickVar.get(p.id) || new Set();
        const open = s.openVar.has(p.id);
        const n = p.variants.length;
        return `
        <div class="ecom-pick-group${open ? ' open' : ''}">
          <label class="ecom-pick-row">
            <input type="checkbox" data-pick="${p.id}" ${sel.size ? 'checked' : ''}>
            ${thumb(p.image_url)}
            <span style="flex:1;min-width:0">${esc(p.name)}<div style="color:var(--text-muted);font-size:11px">${esc(p.sku || 'No SKU')} · <b class="ecom-pick-varcount">${sel.size && sel.size < n ? `${sel.size} of ${n}` : n} variants</b> · stock ${+p.stock_quantity}${catsTxt(p)}</div></span>
            <strong class="ecom-num">${priceRange(p)}</strong>
            <button type="button" class="ecom-pick-arrow" data-var-toggle="${p.id}" title="${open ? 'Hide' : 'Show'} variants" aria-expanded="${open}"><i class="fa fa-chevron-down"></i></button>
          </label>
          ${open ? `<div class="ecom-pick-vars">${p.variants.map(v => `
            <label class="ecom-pick-row ecom-pick-var">
              <input type="checkbox" data-pick-var="${p.id}:${v.id}" ${sel.has(v.id) ? 'checked' : ''}>
              ${thumb(v.image_url || p.image_url)}
              <span style="flex:1;min-width:0">${esc(v.label)}<div style="color:var(--text-muted);font-size:11px">${esc(v.sku || 'No SKU')} · stock ${+v.stock_quantity}</div></span>
              <strong class="ecom-num">${money(v.unit_price)}</strong>
            </label>`).join('')}</div>` : ''}
        </div>`;
      }).join('')
      : `<div class="ecom-empty">${catId ? 'Every active product in this category is already on your website.' : 'All active catalog products are already on your website.'}</div>`;

    // Some variants ticked: the main box shows a dash
    s.candidates.filter(hasVars).forEach(p => {
      const cb = list.querySelector(`[data-pick="${p.id}"]`);
      const k = (s.pickVar.get(p.id) || new Set()).size;
      if (cb) cb.indeterminate = k > 0 && k < p.variants.length;
    });

    list.querySelectorAll('[data-pick]').forEach(cb => cb.addEventListener('change', () => {
      const p = s.candidates.find(x => x.id === Number(cb.dataset.pick));
      if (!p) return;
      pickAll(p, cb.checked);
      if (hasVars(p)) renderCandidates();
      updateAddBtn();
    }));
    list.querySelectorAll('[data-pick-var]').forEach(cb => cb.addEventListener('change', () => {
      const [pid, vid] = cb.dataset.pickVar.split(':').map(Number);
      const set = s.pickVar.get(pid) || new Set();
      if (cb.checked) set.add(vid); else set.delete(vid);
      if (set.size) { s.pickVar.set(pid, set); s.picked.add(pid); } else { s.pickVar.delete(pid); s.picked.delete(pid); }
      renderCandidates();
      updateAddBtn();
    }));
    list.querySelectorAll('[data-var-toggle]').forEach(b => b.addEventListener('click', e => {
      e.preventDefault(); // inside the row's label: do not tick the box
      const id = Number(b.dataset.varToggle);
      if (s.openVar.has(id)) s.openVar.delete(id); else s.openVar.add(id);
      renderCandidates();
    }));
  }

  function updateAddBtn() {
    const btn = $('#ecom-add-save');
    btn.disabled  = s.picked.size === 0;
    btn.textContent = `Publish ${s.picked.size} Product${s.picked.size === 1 ? '' : 's'}`;
  }

  async function saveAdd() {
    if (!s.picked.size) return;
    const btn = $('#ecom-add-save');
    btn.disabled = true;
    // Ticked variants per main product (the server treats "all ticked" as every variant)
    const variantIds = {};
    s.pickVar.forEach((set, pid) => { if (s.picked.has(pid)) variantIds[pid] = [...set]; });
    const res = await API.ecomListingsAdd([...s.picked], variantIds);
    btn.disabled = false;
    if (res.status !== 201) { alertEl('#ecom-add-alert', errMsg(res, 'Could not add products.')); return; }
    macHide($('#ecom-add-modal'));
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

  // The inside-town fee only applies once a shop town is set.
  function syncTownFee() {
    const on = !!($('#ecom-s-town')?.value || '').trim();
    const inp = $('#ecom-s-ship-local');
    if (inp) inp.disabled = !on;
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
    $('#ecom-s-town').value        = st.shop_town || '';
    $('#ecom-s-ship-local').value  = st.local_shipping_rate ?? 0;
    syncTownFee();
    $('#ecom-s-free').value        = st.free_shipping_over ?? '';
    renderCheckoutFields(st.checkout_fields || []);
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
      town: esc(val('#ecom-s-town')),
      local: num('#ecom-s-ship-local') || 0,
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
          ${f.town && f.local !== f.ship
            ? `<li>Delivery in ${f.town}: ${f.local > 0 ? `<strong>${f.amt(f.local)}</strong> per order` : '<strong>free</strong>'}.</li>
          <li>Island-wide delivery to other towns: ${f.ship > 0 ? `<strong>${f.amt(f.ship)}</strong> per order` : '<strong>free</strong>'}.</li>`
            : (f.ship > 0 ? `<li>Delivery costs <strong>${f.amt(f.ship)}</strong> per order.</li>` : '<li><strong>Delivery is free</strong> on every order.</li>')}
          ${(f.ship > 0 || (f.town && f.local > 0)) && f.free ? `<li>Orders over <strong>${f.amt(f.free)}</strong> get <strong>free delivery</strong>.</li>` : ''}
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
        ${aiBtn('page')}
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

  // ── Checkout fields: extra questions on the website's checkout form ───────
  // Saved with the store settings as checkout_fields = [{ key, label, type, required, options, placeholder }].
  // The key comes from the server and is kept on the row so past answers stay linked after a rename.
  const MAX_CHECKOUT_FIELDS = 10;
  const CF_TYPES = { text: 'Short text', textarea: 'Long text', number: 'Number', date: 'Date', select: 'Dropdown', checkbox: 'Tick box' };

  function cfRow(f = {}) {
    const row = document.createElement('div');
    row.className = 'ecom-cf';
    if (f.key) row.dataset.key = f.key;
    const type = CF_TYPES[f.type] ? f.type : 'text';
    row.innerHTML = `
      <div class="ecom-cf-head">
        <i class="fa fa-list-check"></i>
        <input type="text" class="po-field-input ecom-cf-label" maxlength="80" placeholder="Question, e.g. Gift message" value="${esc(f.label || '')}">
        <select class="po-field-input ecom-cf-type">${Object.entries(CF_TYPES).map(([k, l]) => `<option value="${k}" ${k === type ? 'selected' : ''}>${l}</option>`).join('')}</select>
        <label class="ecom-check ecom-cf-req" title="Customers must answer before they can order"><span class="ecom-switch"><input type="checkbox" class="ecom-cf-required" ${f.required ? 'checked' : ''}><span></span></span> Required</label>
        <button type="button" class="ecom-blk-btn" data-cf-move="-1" title="Move up"><i class="fa fa-arrow-up"></i></button>
        <button type="button" class="ecom-blk-btn" data-cf-move="1" title="Move down"><i class="fa fa-arrow-down"></i></button>
        <button type="button" class="ecom-blk-btn danger" data-cf-del title="Remove field"><i class="fa fa-trash"></i></button>
      </div>
      <div class="ecom-cf-extra">
        <input type="text" class="po-field-input ecom-cf-ph" maxlength="150" placeholder="Hint shown inside the box (optional)" value="${esc(f.placeholder || '')}">
        <input type="text" class="po-field-input ecom-cf-opts" maxlength="2000" placeholder="Options, separated by commas, e.g. Morning, Afternoon, Evening" value="${esc((f.options || []).join(', '))}">
      </div>`;
    syncCfRow(row);
    return row;
  }

  // Options only for a dropdown; a tick box has no hint.
  function syncCfRow(row) {
    const type = row.querySelector('.ecom-cf-type').value;
    row.querySelector('.ecom-cf-opts').hidden = type !== 'select';
    row.querySelector('.ecom-cf-ph').hidden   = type === 'checkbox';
    row.querySelector('.ecom-cf-ph').placeholder = type === 'select' ? 'First line of the dropdown, e.g. Choose a time (optional)' : 'Hint shown inside the box (optional)';
  }

  function renderCheckoutFields(list) {
    const box = $('#ecom-cf-list');
    if (!box) return;
    box.innerHTML = '';
    list.forEach(f => box.append(cfRow(f)));
    syncCfUi();
  }

  function syncCfUi() {
    const box = $('#ecom-cf-list');
    if (!box) return;
    const rows = box.querySelectorAll('.ecom-cf');
    box.querySelector('.ecom-empty')?.remove();
    if (!rows.length) box.insertAdjacentHTML('beforeend', '<div class="ecom-empty" style="padding:14px">No extra fields. Click <b>Add field</b> to ask customers something more at checkout.</div>');
    rows.forEach((r, i) => {
      r.querySelector('[data-cf-move="-1"]').disabled = i === 0;
      r.querySelector('[data-cf-move="1"]').disabled  = i === rows.length - 1;
    });
    const add = $('#ecom-cf-add');
    if (add) { add.disabled = rows.length >= MAX_CHECKOUT_FIELDS; add.title = rows.length >= MAX_CHECKOUT_FIELDS ? `You can add up to ${MAX_CHECKOUT_FIELDS} fields` : ''; }
  }

  function addCheckoutField() {
    const box = $('#ecom-cf-list');
    if (!box || box.querySelectorAll('.ecom-cf').length >= MAX_CHECKOUT_FIELDS) return;
    const row = cfRow({ type: 'text' });
    box.append(row);
    syncCfUi();
    row.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    row.querySelector('.ecom-cf-label').focus();
    syncSetupNote();
  }

  function moveCheckoutField(btn) {
    const row = btn.closest('.ecom-cf');
    if (!row) return;
    if (btn.dataset.cfMove === '-1' && row.previousElementSibling) row.previousElementSibling.before(row);
    if (btn.dataset.cfMove === '1' && row.nextElementSibling?.classList.contains('ecom-cf')) row.nextElementSibling.after(row);
    syncCfUi();
    syncSetupNote();
  }

  async function removeCheckoutField(btn) {
    const row = btn.closest('.ecom-cf');
    if (!row) return;
    if (row.querySelector('.ecom-cf-label').value.trim()
      && !(await ask('Remove this field?', 'Customers will no longer be asked this at checkout. Answers on past orders are kept.', 'Remove'))) return;
    row.remove();
    syncCfUi();
    syncSetupNote();
  }

  // Rows without a label are skipped.
  function checkoutFieldsBody() {
    return [...$$('#ecom-cf-list .ecom-cf')].map(row => {
      const label = row.querySelector('.ecom-cf-label').value.trim();
      if (!label) return null;
      const type = row.querySelector('.ecom-cf-type').value;
      return {
        key:         row.dataset.key || null,
        label,
        type,
        required:    row.querySelector('.ecom-cf-required').checked,
        options:     type === 'select' ? row.querySelector('.ecom-cf-opts').value.split(',').map(o => o.trim()).filter(Boolean) : [],
        placeholder: type === 'checkbox' ? null : (row.querySelector('.ecom-cf-ph').value.trim() || null),
      };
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
      shop_town:             strOrNull('#ecom-s-town'),
      local_shipping_rate:   numOrNull('#ecom-s-ship-local') ?? 0,
      free_shipping_over:    numOrNull('#ecom-s-free'),
      checkout_fields:       checkoutFieldsBody(),
      seo_title:            strOrNull('#ecom-s-seo-title'),
      seo_description:       strOrNull('#ecom-s-seo-desc'),
      social_links:          social,
    };
  }

  // Which Store Setup section holds a field, so a validation error can show it
  const FIELD_SEC = {
    name: 'website', slug: 'website', contact_email: 'contact', whatsapp_number: 'contact', map_url: 'contact', business_hours: 'contact',
    seo_title: 'seo', seo_description: 'seo', social_links: 'seo', pages: 'pages', currency: 'checkout',
    shop_town: 'checkout', local_shipping_rate: 'checkout', shipping_flat_rate: 'checkout', free_shipping_over: 'checkout', min_order_amount: 'checkout',
    checkout_fields: 'checkout',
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
    const noOpts = body.checkout_fields.find(f => f.type === 'select' && !f.options.length);
    if (noOpts) return fail(`The dropdown "${noOpts.label}" needs at least one option.`, 'checkout_fields');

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
      chatIcons: d.chat_icons || [],
      chatBtnIcons: d.chat_button_icons || ['fa-comments'],
      ctTypes:    d.contact_field_types || {},
      ctDefaults: d.contact_default_fields || [],
      ctMaxFields: d.max_contact_fields || 15,
      ctMaxBranches: d.max_branches || 20,
    };
    s.dz.saved = { template: d.current, layout: { ...d.layout }, theme_color: s.store?.theme_color || '#7c3aed', sections: structuredClone(d.blocks || []), chatbot: structuredClone(d.chatbot || {}), contact_page: structuredClone(d.contact_page || {}) };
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
    // Order confirmation (thank-you) page
    thanks:   v => {
      const line  = '<div class="wf-cl"><span></span><div><b></b><s></s></div><i></i></div>';
      const head  = '<div class="wf-ty-head"><i class="wf-ty-ic"><i class="fa fa-check"></i></i><b></b><s></s></div>';
      const steps = '<div class="wf-ty-steps"><i class="on"></i><i class="on"></i><i></i><i></i></div>';
      const sum   = `<div class="wf-ty-card wf-ty-sum">${line.repeat(2)}<s></s><b></b></div>`;
      const info  = '<div class="wf-ty-card wf-ty-info"><s></s><s></s><s class="short"></s></div>';
      if (v === 'split')  return `<div class="wf-ty v-split"><div class="wf-ty-left">${head}${steps}${info}<u></u></div>${sum}</div>`;
      if (v === 'banner') return `<div class="wf-ty v-banner">${head}<div class="wf-ty-row">${sum}${info}</div></div>`;
      if (v === 'simple') return `<div class="wf-ty v-simple">${head}<div class="wf-ty-list"><s></s><s></s><b></b></div><u></u></div>`;
      return `<div class="wf-ty v-receipt"><div class="wf-ty-paper">${head}${steps}${line.repeat(2)}<b class="tot"></b><u></u></div></div>`;
    },
    footer:   v => v === 'simple'  ? `<div class="wf-ft v-simple">${WF_DOTS}<s></s></div>`
                 : v === 'minimal' ? `<div class="wf-ft v-minimal"><s></s>${WF_DOTS}</div>`
                 : `<div class="wf-ft v-${v}"><div><b></b><s></s><s></s></div><div><b></b><s></s><s></s></div><div><b></b>${WF_DOTS}</div></div>`,
    // Loading screen: the screen over a faint page (moving, like the real one)
    loader:   v => {
      const page = `<div class="wf-hd"><i class="wf-logo"></i><i class="wf-srch"></i><i class="wf-cart"></i></div><div class="wf-pad"><div class="wf-hero v-boxed"><b></b><s></s></div><div class="wf-grid">${WF_CARDS(3)}</div></div>`;
      const over = v === 'spinner' ? '<span class="wf-ld-spin"></span>'
                 : v === 'logo'    ? '<span class="wf-ld-logo"><i class="wf-logo"></i></span>'
                 : v === 'dots'    ? '<span class="wf-ld-dots"><i></i><i></i><i></i></span>'
                 : '';
      return `<div class="wf-ld v-${v}">${page}${v === 'bar' ? '<span class="wf-ld-bar"></span>' : ''}${over ? `<div class="wf-ld-over">${over}</div>` : ''}${v === 'none' ? '<em><i class="fa fa-bolt"></i> Shows right away</em>' : ''}</div>`;
    },
    // Animations: sections and cards coming in, on a loop
    motion:   v => `<div class="wf-mo v-${v}"><div class="wf-pad"><div class="wf-hero v-boxed"><b></b><s></s></div><div class="wf-grid">${WF_CARDS(3)}</div><div class="wf-grid">${WF_CARDS(3)}</div></div></div>`,
    // Chat box: the open chat window over a faint page
    chat:     v => {
      const page = `<div class="wf-hd"><i class="wf-logo"></i><i class="wf-srch"></i><i class="wf-cart"></i></div><div class="wf-pad"><div class="wf-hero v-boxed"><b></b><s></s></div><div class="wf-grid">${WF_CARDS(3)}</div></div>`;
      if (v === 'none') return `<div class="wf-chat v-none">${page}<em><i class="fa fa-comment-slash"></i> No chat box</em></div>`;
      const head  = '<div class="wf-chat-head"><i class="av"></i><b></b></div>';
      const top   = v === 'card' ? `<div class="wf-chat-top">${head}<div class="wf-chat-hello"><b></b><s></s><span><i></i><i></i><i></i></span></div></div>` : head;
      const msgs  = v === 'card'
        ? '<div class="wf-chat-msgs"><span class="qc"></span><span class="qc"></span><span class="qc"></span></div>'
        : '<div class="wf-chat-msgs"><span class="bot"></span><span class="bot s"></span><span class="me"></span><span class="chips"><i></i><i></i><i></i></span></div>';
      return `<div class="wf-chat v-${v}">${page}<div class="wf-chat-win">${top}${msgs}<div class="wf-chat-in"><i></i><u></u></div></div>${v === 'side' ? '' : '<i class="wf-chat-btn"><i class="fa fa-comments"></i></i>'}</div>`;
    },
    // Help pages layout: the info page with a side menu, tabs on top, or on its own
    info:     v => {
      const doc  = '<div class="wf-doc"><b></b><s></s><s></s><s class="short"></s><s></s><s class="short"></s></div>';
      const menu = '<div class="wf-inav"><i class="on"></i><i></i><i></i><i></i><i></i><u></u></div>';
      return `<div class="wf-hd"><i class="wf-logo"></i><i class="wf-srch"></i><i class="wf-cart"></i></div><div class="wf-info v-${v}">`
        + (v === 'tabs' ? `<div class="wf-itabs"><i class="on"></i><i></i><i></i><i></i></div>${doc}` : v === 'plain' ? doc : menu + doc) + '</div>';
    },
    // Contact page: details cards, map and form in each layout
    contact:  v => {
      const cards = n => `<div class="wf-ccards">${'<span><i></i><s></s></span>'.repeat(n)}</div>`;
      const map   = (cls = '') => `<div class="wf-map ${cls}"><i class="fa fa-location-dot"></i></div>`;
      const form  = '<div class="wf-form wf-cform"><b></b><div class="wf-crow"><i></i><i></i></div><i></i><i class="tall"></i><u></u></div>';
      const head  = '<div class="wf-chead"><b></b><s></s></div>';
      const br    = '<div class="wf-cbr">' + `<span>${map('sm')}<s></s><s class="short"></s></span>`.repeat(3) + '</div>';
      const inner = v === 'split'    ? `${head}<div class="wf-c2"><div class="wf-cside">${cards(2)}${map('mid')}</div>${form}</div>`
                  : v === 'map'      ? `${map('band')}<div class="wf-cover">${head}</div><div class="wf-c2">${form}${cards(2)}</div>`
                  : v === 'branches' ? `${head}${br}<div class="wf-c2">${form}${cards(1)}</div>`
                  : v === 'minimal'  ? `<div class="wf-cmin">${head}<span class="wf-cline"><i></i><i></i><i></i></span>${form}</div>`
                  : `${head}${cards(3)}<div class="wf-c2">${map()}${form}</div>`;
      return `<div class="wf-contact v-${v}">${inner}</div>`;
    },
    about:    v => `<div class="wf-about v-${v}">`
                 + (v === 'centered' ? '<i class="wf-logo big"></i><div class="wf-lines c"><b></b><s></s><s></s><s class="short"></s></div>'
                   : v === 'banner' ? '<span class="wf-img wide"></span><div class="wf-lines"><b></b><s></s><s></s><s class="short"></s></div>'
                   : '<span class="wf-img"></span><div class="wf-lines"><b></b><s></s><s></s><s></s><s class="short"></s></div>') + '</div>',
    faq:      v => {
      const q  = open => `<span class="wf-q${open ? ' open' : ''}"><b></b>${open ? '<s></s><s class="short"></s>' : '<i></i>'}</span>`;
      const qs = v === 'cards' ? q(true).repeat(4) : v === 'columns' ? [q(true), q(false), q(false), q(false), q(false), q(false)].join('') : [q(true), q(false), q(false), q(false)].join('');
      return `<div class="wf-faq v-${v}"><b class="wf-faq-h"></b><div class="wf-qs">${qs}</div></div>`;
    },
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
    const { cat, draft } = s.dz;
    if (!cat || !draft) return;
    renderBuilderSide();
    renderBuildMain(draft.theme_color);
    renderBuildPreview(draft.theme_color);
  }

  // Sidebar: show each part's current choice
  function renderBuilderSide() {
    const { cat, draft, saved } = s.dz;
    if (!cat || !draft) return;

    cat.sections.forEach(sec => {
      const el = $(`#ecom-design-modal [data-dpart-cur="${sec.key}"]`);
      const changed = draft.layout[sec.key] !== saved.layout[sec.key]
        || (sec.key === 'chat' && JSON.stringify(draft.chatbot) !== JSON.stringify(saved.chatbot))
        || (sec.key === 'contact' && JSON.stringify(draft.contact_page) !== JSON.stringify(saved.contact_page));
      if (el) el.textContent = variantName(sec.key, draft.layout[sec.key]) + (changed ? ' (not saved)' : '');
    });
    const styleCur = $('#ecom-design-modal [data-dpart-cur="style"]');
    if (styleCur) styleCur.textContent = `${lookName(draft.template)} look`;
    const blkCur = $('#ecom-design-modal [data-dpart-cur="blocks"]');
    if (blkCur) {
      const on = (draft.sections || []).filter(b => b.on).length;
      blkCur.textContent = `${on} section${on === 1 ? '' : 's'} on the homepage` + (JSON.stringify(draft.sections) !== JSON.stringify(saved.sections) ? ' (not saved)' : '');
    }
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
      const presetOn = t => t.key === draft.template && cat.sections.every(x => !(x.key in t.layout) || draft.layout[x.key] === t.layout[x.key]);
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
      setMain(main, `
        <div id="ecom-ctpl-panel">${ctplPanelHtml()}</div>
        <div class="jt-sec">
          <div class="jt-sec-head"><span class="jt-sec-icon"><i class="fa fa-wand-magic-sparkles"></i></span><div style="flex:1;min-width:0"><h4>Quick start</h4><p>Pick a ready-made design. It sets every part and a matching brand colour - you can still change each part (from the menu) and the colour (below).</p></div></div>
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
        </div>`);
      return;
    }

    if (sec === 'blocks') {
      setMain(main, blocksHtml());
      main.querySelectorAll('textarea[data-rich]').forEach(ta => { if (!ta._rte) RichText.mount(ta, { max: 2000 }); });
      return;
    }

    const part = cat.byKey[sec];
    if (!part) return;
    const HINTS = {
      hero:     '<i class="fa fa-circle-info"></i> The hero shows your <a href="#" data-goto="slider">homepage slider</a> when it has slides, otherwise your banner image from Store Setup.',
      shop:     '<i class="fa fa-circle-info"></i> The shop page opens from Shop in the menu, a category, a brand, a search or any "View all" link. On phones the filters always open from a Filters button.',
      product:  '<i class="fa fa-circle-info"></i> Customers open a product by clicking its photo or name. Extra photos come from the product in Inventory; brand, SKU and warranty show in Specifications.',
      slide:    '<i class="fa fa-circle-info"></i> Used when your homepage has slides - add them in <a href="#" data-goto="slider">Homepage slider</a>. The "Offer banner" hero keeps its own slide look. Pick "Image only" when your pictures already have the text on them.',
      cart:     '<i class="fa fa-circle-info"></i> Opens from the cart button in the navbar. Every cart has photos, quantity buttons, Remove and a free-delivery bar (when you set free delivery in Store Setup). The full cart page is always at "View cart".',
      checkout: '<i class="fa fa-circle-info"></i> Where customers fill in their details after the cart. "Side drawer" puts the form right inside the cart.',
      thanks:   '<i class="fa fa-circle-info"></i> Customers land here right after placing an order, and when they open their order link later. It shows the order number, progress, items with photos, totals, delivery details, bank details (for bank transfer) and a WhatsApp button. The preview uses a sample order made from your products.',
      loader:   '<i class="fa fa-circle-info"></i> Shows while your website opens and lifts as soon as the page is ready (never longer than a few seconds). The preview plays it each time you open this part.',
      motion:   '<i class="fa fa-circle-info"></i> The hero, homepage sections, product cards and footer come in as customers scroll, one after another. Customers who turned off animations on their phone or computer see everything straight away. The preview plays them each time you open this part.',
      chat:     '<i class="fa fa-circle-info"></i> Every design takes the fonts, corners and colours of your look, so it always matches your template. The helper answers right inside the page - try it in the preview. While the chat box is on, it holds your WhatsApp button too.',
      info:     '<i class="fa fa-circle-info"></i> Used by Contact us, About us, FAQ, Track your order and your pages from <a href="#" data-open-setup="pages">Store Setup → Pages</a> (shipping, returns, privacy, terms and your own pages). Each one is its own page, linked from the navbar, the footer and the menu.',
      contact:  '<i class="fa fa-circle-info"></i> Phone, WhatsApp, email, address and opening hours come from <a href="#" data-open-setup="contact">Store Setup → Contact</a>. Messages sent with the form arrive in <b>E-Commerce → Messages</b>, with a notification on the bell.',
      about:    '<i class="fa fa-circle-info"></i> The story and photo come from the <a href="#" data-goto="blocks">About us homepage section</a>, or "About the Store" in <a href="#" data-open-setup="website">Store Setup</a>. The page shows even when the section is hidden on the homepage.',
      faq:      '<i class="fa fa-circle-info"></i> The questions come from the <a href="#" data-goto="blocks">FAQ homepage section</a>. The FAQ page shows once it has at least one question, even when the section is hidden on the homepage.',
    };
    setMain(main, `
      <div class="jt-sec">
        <div class="jt-sec-head"><span class="jt-sec-icon"><i class="fa ${esc(part.icon)}"></i></span><div style="flex:1;min-width:0"><h4>${esc(part.name)}</h4><p>${esc(part.description)} Pick a style.</p></div></div>
        <div class="ecom-tpl-grid ecom-var-grid">${part.variants.map(v => variantCard({
          selected: draft.layout[sec] === v.key,
          live: saved.layout[sec] === v.key,
          wire: wfFrame(sec, v.key, draft.template, sec === 'chat' ? (draft.chatbot?.color || color) : color),
          name: v.name, desc: v.description,
          attrs: `data-variant="${esc(v.key)}"`,
        })).join('')}</div>
        ${HINTS[sec] ? `<div class="ecom-bld-hint">${HINTS[sec]}</div>` : ''}
      </div>${sec === 'chat' ? chatSettingsHtml() : ''}${sec === 'contact' ? contactSettingsHtml() : ''}`);
  }

  // Put a part's content in the builder. The content goes in its own box (.ecom-main-body)
  // and the popups sit beside it, so redrawing the content (adding a question, closing the
  // small popup...) does not rebuild an open popup - it would blink and lose its scroll.
  function setMain(main, html) {
    let body = main.querySelector(':scope > .ecom-main-body');
    if (!body) { main.innerHTML = '<div class="ecom-main-body"></div>'; body = main.firstElementChild; }
    body.innerHTML = html;
    patchPop(main, 'blk', s.designSec === 'blocks' ? blockPopupHtml() : '');
    patchPop(main, 'item', ['blocks', 'chat'].includes(s.designSec) ? itemPopupHtml() : '');
  }

  // Show / update / remove one popup. The same popup still open (same data-pop-key) keeps its
  // window element - only what is inside is swapped - so it does not blink or animate again.
  function patchPop(main, which, html) {
    const old = main.querySelector(`:scope > [data-pop-back="${which}"]`);
    if (!html) { old?.remove(); return; }
    const tmp = document.createElement('div');
    tmp.innerHTML = html.trim();
    const fresh = tmp.firstElementChild;
    if (old && old.dataset.popKey === fresh.dataset.popKey && !old.classList.contains('closing')) {
      const ow = old.querySelector(':scope > .mac-window');
      const top = ow.querySelector('.ecom-pop-body')?.scrollTop || 0;
      ow.replaceChildren(...fresh.querySelector(':scope > .mac-window').childNodes);
      const body = ow.querySelector('.ecom-pop-body');
      if (body) body.scrollTop = top;
      return;
    }
    old?.remove();
    main.appendChild(fresh);
  }

  // ── Contact page settings (draft.contact_page, saved with the design) ──
  // Texts, details / map switches, the map location, branches and the contact form builder.
  const CT_TYPE_ICON = { text: 'fa-font', email: 'fa-at', phone: 'fa-phone', textarea: 'fa-align-left', number: 'fa-hashtag', date: 'fa-calendar', select: 'fa-list', checkbox: 'fa-square-check' };

  function contactSettingsHtml() {
    const c   = s.dz.draft.contact_page || {};
    const cat = s.dz.cat;
    const val = k => esc(c[k] ?? '');
    const sw  = (k, title, sub) => `
      <label class="ecom-chat-sw">
        <span class="ecom-switch"><input type="checkbox" data-ct-b="${k}" ${c[k] ? 'checked' : ''}><span></span></span>
        <span><b>${title}</b><small>${sub}</small></span>
      </label>`;
    const fields   = c.fields || [];
    const branches = c.branches || [];
    const st = s.store || {};
    const fromSetup = [st.contact_phone && 'phone', st.whatsapp_number && 'WhatsApp', st.contact_email && 'email', st.address && 'address', st.business_hours && 'opening hours'].filter(Boolean);

    const fieldRow = (f, j) => {
      const type = cat.ctTypes[f.type] ? f.type : 'text';
      return `
      <div class="ecom-cf ecom-ctf" data-j="${j}">
        <div class="ecom-cf-head">
          <i class="fa ${CT_TYPE_ICON[type] || 'fa-font'}"></i>
          <input type="text" class="po-field-input ecom-cf-label" data-ct-fl="label" data-j="${j}" maxlength="80" placeholder="Field name, e.g. Order number" value="${esc(f.label || '')}">
          <select class="po-field-input ecom-cf-type" data-ct-fl="type" data-j="${j}">${Object.entries(cat.ctTypes).map(([k, l]) => `<option value="${k}" ${k === type ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select>
          <label class="ecom-check ecom-cf-req" title="Customers must fill this in"><span class="ecom-switch"><input type="checkbox" data-ct-fl="required" data-j="${j}" ${f.required ? 'checked' : ''}><span></span></span> Required</label>
          <button type="button" class="ecom-blk-btn" data-ct-fmove="-1" data-j="${j}" ${j === 0 ? 'disabled' : ''} title="Move up"><i class="fa fa-arrow-up"></i></button>
          <button type="button" class="ecom-blk-btn" data-ct-fmove="1" data-j="${j}" ${j === fields.length - 1 ? 'disabled' : ''} title="Move down"><i class="fa fa-arrow-down"></i></button>
          <button type="button" class="ecom-blk-btn danger" data-ct-fdel="${j}" ${fields.length <= 1 ? 'disabled' : ''} title="${fields.length <= 1 ? 'The form needs at least one field' : 'Remove field'}"><i class="fa fa-trash"></i></button>
        </div>
        <div class="ecom-cf-extra">
          ${type === 'checkbox' ? '' : `<input type="text" class="po-field-input ecom-cf-ph" data-ct-fl="placeholder" data-j="${j}" maxlength="150" placeholder="${type === 'select' ? 'First line of the dropdown, e.g. Choose a topic (optional)' : 'Hint shown inside the box (optional)'}" value="${esc(f.placeholder || '')}">`}
          ${type === 'select' ? `<input type="text" class="po-field-input ecom-cf-opts" data-ct-fl="options" data-j="${j}" maxlength="2000" placeholder="Options, separated by commas, e.g. Order, Product question, Other" value="${esc((f.options || []).join(', '))}">` : ''}
          ${['textarea', 'checkbox'].includes(type) ? '' : `<div class="ecom-chat-seg ecom-ct-width" role="group" title="How wide the field is on big screens">
            <button type="button" class="${f.width === 'half' ? 'on' : ''}" data-ct-width="half" data-j="${j}">Half width</button>
            <button type="button" class="${f.width !== 'half' ? 'on' : ''}" data-ct-width="full" data-j="${j}">Full width</button></div>`}
        </div>
      </div>`;
    };

    const branchRow = (b, j) => `
      <div class="ecom-ct-branch" data-j="${j}">
        <div class="ecom-ct-branch-head"><i class="fa fa-shop"></i><b>Branch ${j + 1}</b>
          <button type="button" class="ecom-blk-btn danger" data-ct-bdel="${j}" title="Remove branch"><i class="fa fa-trash"></i></button></div>
        <div class="ecom-grid2">
          <div class="po-field"><label class="po-field-label">Name</label><input type="text" class="po-field-input" data-ct-br="name" data-j="${j}" maxlength="120" value="${esc(b.name || '')}" placeholder="e.g. Matara branch"></div>
          <div class="po-field"><label class="po-field-label">Phone</label><input type="text" class="po-field-input" data-ct-br="phone" data-j="${j}" maxlength="40" value="${esc(b.phone || '')}"></div>
          <div class="po-field full"><label class="po-field-label">Address</label><input type="text" class="po-field-input" data-ct-br="address" data-j="${j}" maxlength="300" value="${esc(b.address || '')}"></div>
          <div class="po-field"><label class="po-field-label">Email</label><input type="email" class="po-field-input" data-ct-br="email" data-j="${j}" maxlength="150" value="${esc(b.email || '')}"></div>
          <div class="po-field"><label class="po-field-label">Opening hours</label><input type="text" class="po-field-input" data-ct-br="hours" data-j="${j}" maxlength="255" value="${esc(b.hours || '')}" placeholder="Mon - Sat 9.00am to 6.00pm"></div>
          <div class="po-field full"><label class="po-field-label">Map location</label><input type="text" class="po-field-input" data-ct-br="map" data-j="${j}" maxlength="3000" value="${esc(b.map || '')}" placeholder="Leave empty to use the address, or paste a Google Maps link / embed code"></div>
        </div>
      </div>`;

    return `
      <div class="jt-sec">
        <div class="jt-sec-head"><span class="jt-sec-icon"><i class="fa fa-heading"></i></span><div style="flex:1;min-width:0"><h4>Page text</h4><p>The heading and the short line under it.</p></div></div>
        <div class="ecom-grid2">
          <div class="po-field full"><label class="po-field-label">Heading</label><input type="text" class="po-field-input" data-ct-f="heading" maxlength="120" value="${val('heading')}" placeholder="Contact us"></div>
          <div class="po-field full"><label class="po-field-label">Intro</label><textarea class="po-field-input" rows="2" style="resize:vertical" data-ct-f="intro" maxlength="600" placeholder="No intro">${val('intro')}</textarea></div>
        </div>
        <div class="ecom-chat-sws">
          ${sw('show_details', 'Show contact details', fromSetup.length ? `Your ${fromSetup.join(', ')} from <a href="#" data-open-setup="contact">Store Setup</a>.` : 'Add your phone, email and address in <a href="#" data-open-setup="contact">Store Setup → Contact</a> first.')}
        </div>
      </div>

      <div class="jt-sec">
        <div class="jt-sec-head"><span class="jt-sec-icon"><i class="fa fa-map-location-dot"></i></span><div style="flex:1;min-width:0"><h4>Google map</h4><p>A live Google map on the page so customers can find you.</p></div></div>
        <div class="ecom-chat-sws">${sw('show_map', 'Show a map', 'Customers can zoom, move it around and open directions.')}</div>
        <div class="po-field full" style="margin-top:10px"><label class="po-field-label">Map location</label>
          <textarea class="po-field-input" rows="2" style="resize:vertical" data-ct-f="map" maxlength="3000" placeholder="${esc(st.address ? 'Leave empty to use your address: ' + st.address : 'Shop name and town, e.g. ABC Solution, Matara')}">${val('map')}</textarea>
          <small style="color:#64748b">Type your address or shop name, or paste a Google Maps link. For an exact pin: in Google Maps click <b>Share → Embed a map → Copy HTML</b> and paste it here.</small></div>
      </div>

      <div class="jt-sec">
        <div class="jt-sec-head"><span class="jt-sec-icon"><i class="fa fa-shop"></i></span><div style="flex:1;min-width:0"><h4>Branches (${branches.length}/${cat.ctMaxBranches})</h4><p>More than one shop? Add each one with its own address, phone, hours and map. Pick the <a href="#" data-ct-variant="branches">Branches</a> design to show a map for every branch.</p></div></div>
        <div class="ecom-ct-branches">${branches.length ? branches.map(branchRow).join('') : '<div class="ecom-empty" style="padding:12px">No branches. Your main details from Store Setup are used.</div>'}</div>
        ${branches.length < cat.ctMaxBranches ? '<button type="button" class="svc-form-btn" data-ct-badd style="margin-top:8px;padding:5px 12px;font-size:12px"><i class="fa fa-plus"></i> Add branch</button>' : ''}
        ${branches.length > 1 ? `<div class="ecom-chat-sws" style="margin-top:10px">${sw('branch_field', 'Ask which branch', 'Adds a "Branch" dropdown to the form so you know where the message is for.')}</div>` : ''}
      </div>

      <div class="jt-sec">
        <div class="jt-sec-head"><span class="jt-sec-icon"><i class="fa fa-rectangle-list"></i></span><div style="flex:1;min-width:0"><h4>Contact form</h4><p>Customers fill this in and send it to you. Add, remove, rename and reorder the fields.</p></div></div>
        <div class="ecom-chat-sws">${sw('form_on', 'Show the contact form', 'Messages arrive in E-Commerce → Messages, with a notification.')}</div>
        <div class="${c.form_on ? '' : 'ecom-chat-off'}">
          <div class="ecom-grid2" style="margin-top:10px">
            <div class="po-field"><label class="po-field-label">Form title</label><input type="text" class="po-field-input" data-ct-f="form_title" maxlength="120" value="${val('form_title')}" placeholder="No title"></div>
            <div class="po-field"><label class="po-field-label">Button text</label><input type="text" class="po-field-input" data-ct-f="submit_text" maxlength="40" value="${val('submit_text')}" placeholder="Send message"></div>
            <div class="po-field full"><label class="po-field-label">Text above the form</label><input type="text" class="po-field-input" data-ct-f="form_intro" maxlength="400" value="${val('form_intro')}" placeholder="Optional, e.g. We reply within one working day."></div>
            <div class="po-field full"><label class="po-field-label">Thank-you message</label><input type="text" class="po-field-input" data-ct-f="success" maxlength="400" value="${val('success')}" placeholder="Shown after the message is sent"></div>
          </div>
          <div class="po-field full" style="margin-top:12px"><label class="po-field-label">Fields (${fields.length}/${cat.ctMaxFields})</label>
            <div class="ecom-cf-list">${fields.map(fieldRow).join('')}</div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:8px">
              ${fields.length < cat.ctMaxFields ? '<button type="button" class="svc-form-btn" data-ct-fadd style="padding:5px 12px;font-size:12px"><i class="fa fa-plus"></i> Add field</button>' : ''}
              <button type="button" class="svc-form-btn" data-ct-freset style="padding:5px 12px;font-size:12px"><i class="fa fa-rotate-left"></i> Reset to default form</button>
            </div>
            <small style="color:#64748b;display:block;margin-top:6px">The default form asks for name, email, phone, subject and message. Fields with the Email or Phone type let you reply in one click from Messages.</small>
          </div>
        </div>
      </div>`;
  }

  // Typing in a contact page field: update the draft without re-rendering (keeps focus).
  function setContactField(el) {
    const c = s.dz.draft?.contact_page;
    if (!c) return;
    const j = Number(el.dataset.j);
    if (el.dataset.ctF) c[el.dataset.ctF] = el.value === '' ? null : el.value;
    else if (el.dataset.ctBr) { const b = c.branches?.[j]; if (b) b[el.dataset.ctBr] = el.value === '' ? null : el.value; }
    else if (el.dataset.ctFl) {
      const f = c.fields?.[j];
      if (!f) return;
      const k = el.dataset.ctFl;
      if (k === 'type') { setDraft(() => { f.type = el.value; if (el.value !== 'select') f.options = []; if (el.value === 'textarea' || el.value === 'checkbox') f.width = 'full'; }); return; }
      if (k === 'required') { setDraft(() => { f.required = el.checked; }); return; }
      if (k === 'options') f.options = el.value.split(',').map(o => o.trim()).filter(Boolean);
      else f[k] = el.value === '' ? null : el.value;
    }
    renderBuilderSide();
    renderBuildPreview();
    syncDesignNote();
  }

  // Clicks inside the contact page settings. Returns true when handled.
  function onContactClick(e) {
    const t = e.target;
    const setup = t.closest('[data-open-setup]');
    if (setup) { e.preventDefault(); openSetup(setup.dataset.openSetup); return true; }
    const vr = t.closest('[data-ct-variant]');
    if (vr) { e.preventDefault(); setDraft(d => { d.layout.contact = vr.dataset.ctVariant; }); return true; }
    const c = s.dz.draft.contact_page;
    if (t.closest('[data-ct-fadd]')) {
      if ((c.fields || []).length >= s.dz.cat.ctMaxFields) return true;
      setDraft(() => { c.fields = [...(c.fields || []), { key: null, label: '', type: 'text', required: false, options: [], placeholder: null, width: 'full' }]; });
      setTimeout(() => { const rows = $$('#ecom-bld-main .ecom-ctf .ecom-cf-label'); rows[rows.length - 1]?.focus(); }, 30);
      return true;
    }
    const fdel = t.closest('[data-ct-fdel]');
    if (fdel) {
      const j = Number(fdel.dataset.ctFdel);
      const f = c.fields?.[j];
      if (!f || c.fields.length <= 1) return true;
      const go = () => setDraft(() => { if (c.fields[j] === f) c.fields.splice(j, 1); });
      if (!f.label) go();
      else ask('Remove this field?', `"${f.label}" will be removed from the contact form. Messages you already received keep their answers.`, 'Remove').then(ok => { if (ok) go(); });
      return true;
    }
    const fmv = t.closest('[data-ct-fmove]');
    if (fmv) {
      const i = Number(fmv.dataset.j), j = i + Number(fmv.dataset.ctFmove);
      if (j >= 0 && j < c.fields.length) setDraft(() => { [c.fields[i], c.fields[j]] = [c.fields[j], c.fields[i]]; });
      return true;
    }
    const wd = t.closest('[data-ct-width]');
    if (wd) { const f = c.fields?.[Number(wd.dataset.j)]; if (f) setDraft(() => { f.width = wd.dataset.ctWidth; }); return true; }
    if (t.closest('[data-ct-freset]')) {
      ask('Reset the contact form?', 'Your fields will be replaced by the default form: name, email, phone, subject and message.', 'Reset', false)
        .then(ok => { if (ok) setDraft(() => { c.fields = structuredClone(s.dz.cat.ctDefaults); }); });
      return true;
    }
    if (t.closest('[data-ct-badd]')) {
      if ((c.branches || []).length >= s.dz.cat.ctMaxBranches) return true;
      setDraft(() => { c.branches = [...(c.branches || []), { name: '', address: '', phone: '', email: '', hours: '', map: '' }]; });
      setTimeout(() => { const rows = $$('#ecom-bld-main [data-ct-br="name"]'); rows[rows.length - 1]?.focus(); }, 30);
      return true;
    }
    const bdel = t.closest('[data-ct-bdel]');
    if (bdel) {
      const j = Number(bdel.dataset.ctBdel);
      const b = c.branches?.[j];
      if (!b) return true;
      const go = () => setDraft(() => { if (c.branches[j] === b) c.branches.splice(j, 1); });
      if (!b.name && !b.address) go();
      else ask('Remove this branch?', `"${b.name || b.address}" will be removed from your Contact us page.`, 'Remove').then(ok => { if (ok) go(); });
      return true;
    }
    return false;
  }

  // ── Chat box settings (draft.chatbot, saved with the design) ──
  const CHAT_MAX_Q = 20;
  // Starter questions the owner can edit. Delivery fees, payment, hours, location and tracking
  // are answered automatically from Store Setup, so these cover other common questions.
  const CHAT_STARTER = [
    { q: 'How long does delivery take?',     a: 'Orders are usually delivered within 2 - 4 working days.' },
    { q: 'Can I change or cancel my order?', a: 'Yes. Contact us as soon as you can and we will change or cancel it before it is sent.' },
    { q: 'Are your products genuine?',       a: 'Yes, all our products are 100% genuine. Products with a warranty show it on the product page.' },
    { q: 'Do you take bulk orders?',         a: 'Yes! Send us a message with the products and quantities and we will send you a price.' },
  ];

  const CHAT_SEG_DEFAULT = { button_size: 'md', button_shape: 'circle', window_size: 'md', window_shape: 'rounded', position: 'right' };

  // Black or white text, whichever reads on a colour (same rule as the storefront).
  function readableOn(hex) {
    const n = parseInt(String(hex || '').replace('#', '').padEnd(6, '0').slice(0, 6), 16) || 0;
    const lin = v => ((v /= 255) <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4);
    const L = 0.2126 * lin(n >> 16 & 255) + 0.7152 * lin(n >> 8 & 255) + 0.0722 * lin(n & 255);
    return 1.05 / (L + 0.05) >= 2.3 ? '#fff' : '#111827';
  }

  // Small copy of the chat button with the current icon, size, shape and colours.
  function chatSampleHtml() {
    const c = s.dz.draft?.chatbot || {};
    const bg = c.color || s.dz.draft?.theme_color || '#7c3aed';
    const minimal = s.dz.draft?.layout?.chat === 'minimal';
    const size = { sm: 40, md: 48, lg: 56 }[c.button_size] || 48;
    const radius = { rounded: `${Math.round(size * 0.3)}px`, square: '6px' }[c.button_shape] || '999px';
    const style = minimal
      ? `background:#fff;color:${c.icon_color || bg};border:1px solid #e2e8f0`
      : `background:${bg};color:${c.icon_color || readableOn(bg)}`;
    return `<span class="ecom-chat-sbtn" style="${esc(style)};height:${size}px;min-width:${size}px;border-radius:${radius};font-size:${Math.round(size * 0.38)}px">
      <i class="fa ${esc(c.icon || 'fa-comments')}"></i>${c.button_text ? `<b>${esc(c.button_text)}</b>` : ''}</span>`;
  }
  const refreshChatSample = () => { const el = $('#ecom-chat-sample'); if (el) el.innerHTML = chatSampleHtml(); };

  function chatSettingsHtml() {
    const c   = s.dz.draft.chatbot || {};
    const off = s.dz.draft.layout.chat === 'none';
    const val = k => esc(c[k] ?? '');
    const sw  = (k, title, sub) => `
      <label class="ecom-chat-sw">
        <span class="ecom-switch"><input type="checkbox" data-chat-b="${k}" ${c[k] ? 'checked' : ''}><span></span></span>
        <span><b>${title}</b><small>${sub}</small></span>
      </label>`;
    const avatars = ['logo', ...(s.dz.cat.chatIcons || [])].map(a => `
      <button type="button" class="ecom-chat-av${c.avatar === a ? ' on' : ''}" data-chat-av="${esc(a)}" title="${a === 'logo' ? 'Store logo' : esc(a.replace(/^fa-/, '').replace(/-/g, ' '))}">
        ${a === 'logo' ? (s.store?.logo_url ? `<img src="${esc(s.store.logo_url)}" alt="">` : '<i class="fa fa-store"></i>') : `<i class="fa ${esc(a)}"></i>`}
      </button>`).join('');
    const qs = c.questions || [];
    const hasFaq = (s.dz.draft.sections || []).some(b => b.type === 'faq' && (b.items || []).length);
    const brand = s.dz.draft.theme_color || '#7c3aed';
    // Segmented picker (sizes, shape, position): one click sets the value.
    const seg = (k, opts) => `<div class="ecom-chat-seg" role="group">${opts.map(([v, label]) =>
      `<button type="button" class="${(c[k] || CHAT_SEG_DEFAULT[k]) === v ? 'on' : ''}" data-chat-seg="${k}" data-v="${v}">${label}</button>`).join('')}</div>`;
    const colour = (k, autoLabel, fallback) => `
      <div class="ecom-chat-colour">
        <input type="color" class="po-field-input" data-chat-color="${k}" value="${esc(c[k] || fallback)}">
        <label><input type="checkbox" data-chat-auto="${k}" ${c[k] ? '' : 'checked'}> ${autoLabel}</label>
      </div>`;
    const icons = (s.dz.cat.chatBtnIcons || []).map(ic => `
      <button type="button" class="ecom-chat-av${(c.icon || 'fa-comments') === ic ? ' on' : ''}" data-chat-ic="${esc(ic)}" title="${esc(ic.replace(/^fa-/, '').replace(/-/g, ' '))}"><i class="fa ${esc(ic)}"></i></button>`).join('');
    return `
      <div class="jt-sec${off ? ' ecom-chat-off' : ''}">
        <div class="jt-sec-head"><span class="jt-sec-icon"><i class="fa fa-sliders"></i></span><div style="flex:1;min-width:0"><h4>Button and window</h4><p>The chat button's icon, size, shape and colours, and how big the chat window opens.</p></div>
          <div class="ecom-chat-sample" id="ecom-chat-sample" aria-hidden="true">${chatSampleHtml()}</div></div>
        ${off ? '<div class="ecom-bld-hint" style="margin:0 0 12px;color:#b45309"><i class="fa fa-circle-info"></i> The chat box is off. Pick a design above to show it on your website.</div>' : ''}
        <div class="ecom-grid2">
          <div class="po-field full"><label class="po-field-label">Button icon</label><div class="ecom-chat-avs">${icons}</div></div>
          <div class="po-field"><label class="po-field-label">Button size</label>${seg('button_size', [['sm', 'Small'], ['md', 'Medium'], ['lg', 'Large']])}</div>
          <div class="po-field"><label class="po-field-label">Button shape</label>${seg('button_shape', [['circle', 'Round'], ['rounded', 'Rounded'], ['square', 'Square']])}</div>
          <div class="po-field"><label class="po-field-label">Chat colour</label>${colour('color', 'Same as brand colour', brand)}</div>
          <div class="po-field"><label class="po-field-label">Icon colour</label>${colour('icon_color', 'Automatic', '#ffffff')}</div>
          <div class="po-field"><label class="po-field-label">Button text</label><input type="text" class="po-field-input" data-chat-f="button_text" maxlength="30" value="${val('button_text')}" placeholder="No text - icon only"></div>
          <div class="po-field"><label class="po-field-label">Position</label>${seg('position', [['left', '<i class="fa fa-arrow-left"></i> Left'], ['right', 'Right <i class="fa fa-arrow-right"></i>']])}</div>
          <div class="po-field"><label class="po-field-label">Chat window size</label>${seg('window_size', [['sm', 'Small'], ['md', 'Medium'], ['lg', 'Large']])}</div>
          <div class="po-field"><label class="po-field-label">Message box shape</label>${seg('window_shape', [['circle', 'Round'], ['rounded', 'Rounded'], ['square', 'Square']])}</div>
          <div class="po-field full" style="margin-top:-6px"><small style="color:#64748b">Message box shape sets the corners of the chat window and its message bubbles. On phones the chat always opens full width, so it fits every screen.</small></div>
        </div>
      </div>
      <div class="jt-sec${off ? ' ecom-chat-off' : ''}">
        <div class="jt-sec-head"><span class="jt-sec-icon"><i class="fa fa-robot"></i></span><div style="flex:1;min-width:0"><h4>Chat helper</h4><p>Who greets your customers and what it says first.</p></div></div>
        <div class="ecom-grid2">
          <div class="po-field full"><label class="po-field-label">Helper name</label><input type="text" class="po-field-input" data-chat-f="name" maxlength="60" value="${val('name')}" placeholder="${esc(s.store?.name || 'Your shop name')}"></div>
          <div class="po-field full"><label class="po-field-label">Picture</label><div class="ecom-chat-avs">${avatars}</div>${!s.store?.logo_url && c.avatar === 'logo' ? '<small style="color:#64748b">No logo yet - a headset icon shows until you add one in Store Setup.</small>' : ''}</div>
          <div class="po-field full">${aiLabel('Welcome message', 'chat_welcome')}<textarea class="po-field-input" rows="2" style="resize:vertical" data-chat-f="welcome" maxlength="400" placeholder="How can we help you today?">${val('welcome')}</textarea></div>
        </div>
        <div class="ecom-chat-sws">
          ${sw('greeting', 'Say good morning automatically', 'Greets with Good morning, Good afternoon or Good evening by the customer\'s time.')}
          ${sw('teaser', 'Pop up a greeting', 'A small "Need help?" bubble shows next to the button after a few seconds.')}
          ${sw('show_contact', 'Show contact details', 'Phone, WhatsApp, email, address and opening hours inside the chat.')}
        </div>
      </div>
      <div class="jt-sec${off ? ' ecom-chat-off' : ''}">
        <div class="jt-sec-head"><span class="jt-sec-icon"><i class="fa fa-comments"></i></span><div style="flex:1;min-width:0"><h4>Questions and answers</h4><p>Shown as suggested questions customers can tap. The helper also answers when a customer types something similar.</p></div></div>
        <div class="ecom-chat-sws">
          ${sw('smart', 'Answer common questions automatically', 'Delivery fees, payment methods, opening hours, location, order tracking and returns - from <a href="#" data-chat-setup="contact">Store Setup</a>.')}
          ${sw('products', 'Find products', 'When a customer asks for something, shows matching products with price and stock.')}
          ${sw('use_faq', 'Use your FAQ answers', hasFaq ? 'Answers from the FAQ section on your homepage too.' : 'Answers from the FAQ section once you add questions in <a href="#" data-goto="blocks">Homepage sections</a>.')}
        </div>
        <div class="po-field full" style="margin-top:12px"><label class="po-field-label">Your questions (${qs.length}/${CHAT_MAX_Q})${qs.length ? ' - click one to edit' : ''}</label>
          <div class="ecom-qa-list">${qs.length ? qs.map((it, j) => listLine({ type: 'chat', scope: 'chat', it, j, n: qs.length, delAttr: `data-chat-q-del="${j}"` })).join('') : '<div class="ecom-empty" style="padding:10px">No questions of your own yet. Add some, or start with the common ones.</div>'}</div>
          <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:8px">
            ${qs.length < CHAT_MAX_Q ? '<button type="button" class="svc-form-btn" data-chat-q-add style="padding:5px 12px;font-size:12px"><i class="fa fa-plus"></i> Add question</button>' : ''}
            ${qs.length < CHAT_MAX_Q && CHAT_STARTER.some(x => !qs.some(q => q.q === x.q)) ? '<button type="button" class="svc-form-btn" data-chat-q-starter style="padding:5px 12px;font-size:12px"><i class="fa fa-wand-magic-sparkles"></i> Add common questions</button>' : ''}
            ${qs.length < CHAT_MAX_Q ? aiBtn('chat_list') : ''}
          </div>
        </div>
        <div class="po-field full" style="margin-top:12px">${aiLabel('When the helper has no answer', 'chat_fallback')}<textarea class="po-field-input" rows="2" style="resize:vertical" data-chat-f="fallback" maxlength="400">${val('fallback')}</textarea>
          <small style="color:#64748b">Your contact details show below this message so the customer can reach you.</small></div>
      </div>`;
  }

  // The fields of one chat question (shown in the item popup).
  function chatItemBody(it, j) {
    return `<div><label class="po-field-label">Question</label><input type="text" class="po-field-input" data-chat-qi="q" data-j="${j}" maxlength="150" placeholder="For example: Do you deliver on Sundays?" value="${esc(it.q ?? '')}"></div>
      <div>${aiLabel('Answer', 'chat_answer')}<textarea class="po-field-input" rows="6" style="resize:vertical" data-chat-qi="a" data-j="${j}" maxlength="1500" placeholder="Answer">${esc(it.a ?? '')}</textarea></div>`;
  }

  // Typing in a chat field: update the draft without re-rendering (keeps focus).
  function setChatField(el) {
    const c = s.dz.draft?.chatbot;
    if (!c) return;
    const v = el.value === '' ? null : el.value;
    if (el.dataset.chatF) c[el.dataset.chatF] = v;
    else {
      const it = c.questions?.[Number(el.dataset.j)];
      if (it) { it[el.dataset.chatQi] = v; refreshLine(`chat:${el.dataset.j}`, it); }
    }
    if (el.dataset.chatF === 'button_text') refreshChatSample();
    renderBuilderSide();
    renderBuildPreview();
    syncDesignNote();
  }

  // Dragging a chat colour picker: light update (no re-render) so the picker stays open.
  function setChatColor(el) {
    const c = s.dz.draft?.chatbot;
    if (!c || !/^#[0-9a-f]{6}$/i.test(el.value)) return;
    const k = el.dataset.chatColor;
    c[k] = el.value.toLowerCase();
    const auto = $(`#ecom-bld-main [data-chat-auto="${k}"]`);
    if (auto) auto.checked = false;
    if (k === 'color') $$('#ecom-bld-main .ecom-var-grid .wf').forEach(w => w.style.setProperty('--c', c.color));
    refreshChatSample();
    renderBuilderSide();
    renderBuildPreview();
    syncDesignNote();
  }

  // Clicks inside the chat settings. Returns true when handled.
  function onChatClick(e) {
    const t = e.target;
    const setup = t.closest('[data-chat-setup]');
    if (setup) { e.preventDefault(); openSetup(setup.dataset.chatSetup); return true; }
    const av = t.closest('[data-chat-av]');
    if (av) { setDraft(d => { d.chatbot.avatar = av.dataset.chatAv; }); return true; }
    const ic = t.closest('[data-chat-ic]');
    if (ic) { setDraft(d => { d.chatbot.icon = ic.dataset.chatIc; }); return true; }
    const sg = t.closest('[data-chat-seg]');
    if (sg) { setDraft(d => { d.chatbot[sg.dataset.chatSeg] = sg.dataset.v; }); return true; }
    if (t.closest('[data-chat-q-add]')) {
      const d = s.dz.draft;
      d.chatbot.questions = [...(d.chatbot.questions || []), { q: '', a: '' }];
      openItem(`chat:${d.chatbot.questions.length - 1}`, true); // open the new question for typing
      syncDesignNote();
      return true;
    }
    if (t.closest('[data-chat-q-starter]')) {
      setDraft(d => {
        const qs = d.chatbot.questions || [];
        d.chatbot.questions = [...qs, ...CHAT_STARTER.filter(x => !qs.some(q => q.q === x.q)).map(x => ({ ...x }))].slice(0, CHAT_MAX_Q);
      });
      return true;
    }
    const del = t.closest('[data-chat-q-del]');
    if (del) {
      const j = Number(del.dataset.chatQDel);
      setDraft(d => { d.chatbot.questions.splice(j, 1); lineRemoved('chat', j); });
      return true;
    }
    return onListClick(e);
  }

  // After removing item j of a list: keep the open line on the same item.
  function lineRemoved(scope, j) {
    const [sc, o] = String(s.dz.openItem || '').split(':');
    if (sc !== String(scope)) return;
    const k = Number(o);
    s.dz.openItem = k === j ? null : k > j ? `${sc}:${k - 1}` : s.dz.openItem;
  }

  // Put the cursor in the first box of the open item popup.
  function focusOpenLine() {
    setTimeout(() => $('#ecom-bld-main [data-pop-back="item"] .ecom-qa-body')?.querySelector('input,textarea')?.focus(), 30);
  }

  // Open / close a line, or move it up and down (any compact list). Returns true when handled.
  function onListClick(e) {
    const t = e.target;
    const mv = t.closest('[data-li-move]');
    if (mv) {
      const [scope, js] = mv.dataset.li.split(':');
      const list = listOf(scope);
      const j = Number(js), k = j + Number(mv.dataset.liMove);
      if (!list || k < 0 || k >= list.length) return true;
      setDraft(() => {
        [list[j], list[k]] = [list[k], list[j]];
        if (s.dz.openItem === `${scope}:${j}`) s.dz.openItem = `${scope}:${k}`;
        else if (s.dz.openItem === `${scope}:${k}`) s.dz.openItem = `${scope}:${j}`;
      });
      return true;
    }
    if (t.closest('.ecom-qa-tools')) return true;
    const tog = t.closest('[data-li-toggle]');
    if (tog) { openItem(tog.dataset.liToggle); return true; }
    return false;
  }

  // ── Live preview: the real storefront with the draft design, in a phone or laptop frame.
  // POST ecom/store/preview renders the page (nothing saved); shown in a sandboxed srcdoc
  // iframe scaled down from the real page width (same approach as Business Profile).
  const PV_W = { phone: 390, laptop: 1280 };
  // src: what the preview shows - 'builder' (the design built here) or 'custom' (the uploaded
  // template, loaded from /shop/{slug}/preview where orders are not sent). tplStamp reloads it.
  const PV   = { device: 'phone', src: 'builder', srcPicked: false, tplStamp: 0, key: null, html: null, seq: 0, timer: null, ro: null, shell: null };
  const pvCustom = () => PV.src === 'custom' && !!s.ctpl?.template?.preview_url;

  function previewShell() {
    const wrap = $('#ecom-bld-live');
    if (!wrap) return null;
    const t = s.ctpl?.template;
    const shellKey = [PV.device, pvCustom() ? 'custom' : 'builder', t?.name || ''].join('|');
    if (PV.shell === shellKey && wrap.querySelector('.ecom-live-box')) return wrap.querySelector('.ecom-live-box');
    PV.shell = shellKey;
    const laptop = PV.device === 'laptop';
    const custom = pvCustom();
    // With an uploaded template the owner picks which one to look at.
    const src = t ? `
      <div class="crm-rep-ranges bp-seg ecom-pv-src" role="group" aria-label="Show">
        <button type="button" data-ecom-pvsrc="builder" class="${custom ? '' : 'active'}" title="The design you build here"><i class="fa fa-swatchbook"></i> This design</button>
        <button type="button" data-ecom-pvsrc="custom" class="${custom ? 'active' : ''}" title="${esc(t.name)}"><i class="fa fa-code"></i> <span>${esc(t.name)}</span></button>
      </div>` : '';
    const seg = `${src}
      <div class="crm-rep-ranges bp-seg bp-page-device" role="group" aria-label="Preview on">
        <button type="button" data-ecom-device="phone" title="See it as on a phone" class="${laptop ? '' : 'active'}"><i class="fa fa-mobile-screen"></i> Phone</button>
        <button type="button" data-ecom-device="laptop" title="See it as on a computer" class="${laptop ? 'active' : ''}"><i class="fa fa-laptop"></i> Laptop</button>
      </div>`;
    const box = '<div class="bp-live ecom-live-box" aria-label="Website preview"><div class="bp-live-skel"><i class="fa fa-spinner fa-spin"></i> Loading preview...</div></div>';
    const hint = custom
      ? '<i class="fa fa-code"></i> Your custom template. Orders and messages are not sent from the preview.'
      : laptop ? '<i class="fa fa-laptop"></i> On a laptop or desktop. Scroll inside it to see the whole page.'
        : '<i class="fa fa-mobile-screen"></i> On a phone. Scroll inside it to see the whole page.';
    wrap.innerHTML = laptop
      ? `<div class="bp-phone bp-laptop">${seg}<div class="bp-laptop-lid"><span class="bp-laptop-cam"></span>${box}</div><div class="bp-laptop-base"><span></span></div>
           <small>${hint}</small></div>`
      : `<div class="bp-phone">${seg}<div class="bp-phone-frame"><span class="bp-phone-notch"></span>${box}</div>
           <small>${hint}</small></div>`;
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
    if (pvCustom()) { paintTemplatePreview(); return; }
    const box = previewShell();
    if (!box || !PV.html || box.dataset.key === PV.key) return;
    box.dataset.key = PV.key;
    box.classList.remove('err');
    const old = [...box.querySelectorAll('iframe')];
    const frame = document.createElement('iframe');
    frame.className = 'bp-live-frame on';
    // Scripts only (the storefront draws its shop / product / cart / checkout pages with JS).
    // No same-origin, forms, popups or top navigation, so it cannot touch the app or leave the page.
    // store-preview.html writes the page in under its own CSP (a srcdoc frame would get the app's,
    // which blocks the storefront's inline script). The part being edited picks the page shown.
    frame.setAttribute('sandbox', 'allow-scripts');
    frame.setAttribute('tabindex', '-1');
    frame.title = 'Website preview';
    const part = String(s.designSec || 'style').replace(/[^a-z]/g, '');
    // The preview reloads on every change: keep the loading screen and animations still unless
    // the owner is on those parts (the storefront removes this style when they open them).
    const quiet = ['loader', 'motion'].includes(part) ? ''
      : '<style id="sf-pv-quiet">#sf-loader{display:none!important}.ld-fade{animation:none!important}[data-rv]{opacity:1!important;transform:none!important;transition:none!important}</style>';
    const html = PV.html.replace(/<head([^>]*)>/i, `<head$1><meta name="sf-preview-part" content="${part}">${quiet}`);
    frame.addEventListener('load', () => {
      if (frame.dataset.sent) return; // the written page fires load again
      frame.dataset.sent = '1';
      frame.contentWindow?.postMessage({ sfHtml: html }, '*');
      // Keep the older page underneath for a moment so changes do not flash
      setTimeout(() => { old.forEach(f => f.remove()); box.querySelector('.bp-live-skel')?.remove(); }, 250);
    });
    frame.src = 'store-preview.html';
    box.appendChild(frame);
    sizePreviewFrame(box, frame);
  }

  // The uploaded template, straight from the server's preview address (it works before the
  // template is switched on, and the server stops orders and messages there). It is the
  // developer's code, so the frame gets scripts and forms only: no same-origin, popups or top
  // navigation, so it cannot touch the app or leave the preview.
  function paintTemplatePreview() {
    const box = previewShell();
    const t = s.ctpl?.template;
    if (!box || !t?.preview_url) return;
    const key = `custom|${t.preview_url}|${t.uploaded_at || ''}|${PV.tplStamp}`;
    if (box.dataset.key === key) return;
    box.dataset.key = key;
    box.classList.remove('err');
    const old = [...box.querySelectorAll('iframe')];
    const frame = document.createElement('iframe');
    frame.className = 'bp-live-frame on';
    frame.setAttribute('sandbox', 'allow-scripts allow-forms');
    frame.setAttribute('tabindex', '-1');
    frame.title = `${t.name} preview`;
    frame.addEventListener('load', () => {
      setTimeout(() => { old.forEach(f => f.remove()); box.querySelector('.bp-live-skel')?.remove(); }, 250);
    }, { once: true });
    frame.src = `${t.preview_url}${t.preview_url.includes('?') ? '&' : '?'}v=${encodeURIComponent((t.uploaded_at || '') + '-' + PV.tplStamp)}`;
    box.appendChild(frame);
    sizePreviewFrame(box, frame);
  }

  // Switch the preview between the design built here and the uploaded template.
  function setPreviewSource(src, picked = true) {
    if (src === 'custom' && !s.ctpl?.template) src = 'builder';
    if (picked) PV.srcPicked = true;
    if (PV.src === src) return;
    PV.src = src;
    previewShell();
    if (src === 'builder') { if (PV.html) paintPreview(); schedulePreview(0); } else paintPreview();
  }

  // The template or its extras changed on the server: load it again (show = switch to it first).
  function reloadTemplatePreview(show = false) {
    PV.tplStamp++;
    if (show) setPreviewSource('custom');
    refreshPreview();
  }

  // Redraw the preview after the custom template info changed (uploaded, removed, switched).
  // A new shell (source switch added or gone) has an empty screen, so the page is drawn again.
  function refreshPreview() {
    if (!designOpen() || !$('#ecom-bld-live')) return;
    const before = PV.shell;
    if (!previewShell()) return;
    if (pvCustom()) paintPreview();
    else if (PV.shell !== before) { if (PV.html) paintPreview(); else schedulePreview(0); }
  }

  async function loadPreview() {
    if (!s.dz.draft || !designOpen()) return;
    if (pvCustom()) { paintPreview(); return; } // the template does not change with the draft
    const { template, layout, theme_color, sections, chatbot, contact_page } = s.dz.draft;
    // The order confirmation part previews its own page (with a sample order).
    const body = { template, layout, theme_color, sections, chatbot, contact_page, page: s.designSec === 'thanks' ? 'order' : 'store' };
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

  // Show the page of the part being edited (checkout, cart, shop...) inside the preview.
  function previewShowPart() {
    if (pvCustom()) return;
    $$('#ecom-bld-live .ecom-live-box iframe').forEach(f => { try { f.contentWindow?.postMessage({ sfPreview: s.designSec || 'style' }, '*'); } catch (_) {} });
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
    $('#ecom-bld-pages').innerHTML = ['shop', 'product', 'cart', 'checkout', 'thanks'].filter(k => s.dz.cat.byKey[k]).map(k => `
      <div class="ecom-page-other${s.designSec === k ? ' on' : ''}" data-goto="${k}">
        ${wfRoot(WF[k](L[k]), look, color, 'wf-mini')}
        <span>${esc(s.dz.cat.byKey[k].name)}<small>${esc(variantName(k, L[k]))}</small></span>
      </div>`).join('');
  }

  // ── Write with AI ──
  // A small button (data-ai="<kind>") next to a field. Clicking it opens a panel under the
  // field: an optional note, then the AI draft to review with Use this / Try again. The draft
  // goes into the field (or adds questions to the list) only when the owner clicks Use this.
  // POST ecom/ai/write (StoreCopyAiService) saves nothing. Customer reviews have no AI on
  // purpose: made-up reviews would mislead shoppers.
  const AI_LABEL = { faq_answer: 'Suggest answer', chat_answer: 'Suggest answer', faq_list: 'Suggest questions', chat_list: 'Suggest questions' };
  const AI_HINT  = {
    about:       'Anything to include? For example: family shop since 2015, we deliver island-wide (optional)',
    store_about: 'Anything to include? For example: what you sell and who you sell to (optional)',
    faq_answer:  'What should the answer say? For example: yes, Colombo only, Rs. 350 (optional)',
    chat_answer: 'What should the reply say? (optional)',
    faq_list:    'Any topics? For example: delivery, returns, warranty (optional)',
    chat_list:   'Any topics? For example: delivery, payment, opening hours (optional)',
    page:        'Anything to include? For example: 7 day returns, 1 year warranty on laptops (optional)',
  };
  const isAiList = kind => kind.endsWith('_list');
  const aiBtn = (kind, attrs = '') =>
    `<button type="button" class="ecom-ai-btn" data-ai="${kind}" ${attrs} title="Let AI write a draft for you to check"><i class="fa fa-wand-magic-sparkles"></i> ${AI_LABEL[kind] || 'Write with AI'}</button>`;
  // A field label with the AI button on the right.
  const aiLabel = (label, kind, attrs = '') => `<div class="ecom-ai-row"><label class="po-field-label">${label}</label>${aiBtn(kind, attrs)}</div>`;

  // Where a button's draft goes: the text box in its field / list row, and the question beside it.
  // Store pages: the policy page's label (data-title) or the own page's title box.
  function aiScope(btn) {
    const scope = btn.closest('.ecom-own-page, .ecom-blk-item, .po-field');
    const page  = btn.dataset.ai === 'page';
    return {
      scope,
      target:   isAiList(btn.dataset.ai) ? null : scope?.querySelector('textarea'),
      // the editor's own link box is not the question
      question: page ? '' : scope?.querySelector('input[type="text"]:not(.bp-rte input)')?.value || '',
      title:    page ? (btn.dataset.title || scope?.querySelector('.ecom-op-title')?.value || '') : '',
    };
  }

  // Questions already in the list (so AI does not repeat them) and how to add new ones.
  function aiListTarget(btn) {
    const d = s.dz.draft;
    if (btn.dataset.ai === 'chat_list') {
      return {
        existing: (d?.chatbot?.questions || []).map(q => q.q).filter(Boolean),
        room: () => CHAT_MAX_Q - (s.dz.draft?.chatbot?.questions || []).length,
        add: items => setDraft(dd => { dd.chatbot.questions = [...(dd.chatbot.questions || []), ...items].slice(0, CHAT_MAX_Q); }),
      };
    }
    const i = Number(btn.dataset.i);
    const b = () => s.dz.draft?.sections?.[i];
    return {
      existing: (b()?.items || []).map(q => q.q).filter(Boolean),
      room: () => BLK_ITEMS.faq - (b()?.items || []).length,
      add: items => setDraft(() => { const blk = b(); if (blk?.type === 'faq') blk.items = [...(blk.items || []), ...items].slice(0, BLK_ITEMS.faq); }),
    };
  }

  function aiClose(pop) {
    pop?._btn?.classList.remove('on');
    pop?.remove();
  }

  function aiOpen(btn) {
    const open = $('.ecom-ai-pop');
    const same = open?._btn === btn;
    aiClose(open);
    if (same) return;
    const kind = btn.dataset.ai;
    const { scope, target } = aiScope(btn);
    if (!scope) return;
    const hasText = !!target && !(target._rte ? RichText.isEmpty(target) : !target.value.trim());
    const list = isAiList(kind);
    const pop = document.createElement('div');
    pop.className = 'ecom-ai-pop';
    pop.innerHTML = `
      <div class="ecom-ai-top">
        <span class="ecom-ai-ic"><i class="fa fa-wand-magic-sparkles"></i></span>
        <div class="ecom-ai-title"><b>${list ? 'Suggest questions with AI' : 'Write with AI'}</b>
          <small>${list ? 'Uses your store details. Questions you already have are skipped.' : hasText ? 'Uses your store details and improves the text you have.' : 'Uses your store details.'}</small></div>
        <button type="button" class="ecom-ai-x" data-ai-close title="Close (Esc)" aria-label="Close"><i class="fa fa-xmark"></i></button>
      </div>
      <div class="ecom-ai-ask">
        <input type="text" class="po-field-input" data-ai-hint maxlength="500" placeholder="${esc(AI_HINT[kind] || 'Anything to include? (optional)')}">
        <button type="button" class="po-btn-primary" data-ai-go data-ai-first><i class="fa fa-wand-magic-sparkles"></i> Write</button>
      </div>
      <div class="ecom-ai-out" hidden></div>
      <div class="ecom-ai-acts" hidden>
        <span class="ecom-ai-note">${list ? 'Adds these to your list.' : hasText ? 'Replaces the current text. You can still edit it after.' : 'You can still edit it after.'}</span>
        <button type="button" class="po-btn-ghost" data-ai-go><i class="fa fa-rotate"></i> Try again</button>
        <button type="button" class="po-btn-primary" data-ai-use><i class="fa fa-check"></i> ${list ? 'Add these' : 'Use this'}</button>
      </div>`;
    pop._btn = btn;
    btn.classList.add('on');
    // Right under the button's row (label / page heading), so it opens where you clicked;
    // buttons inside a list row or under a list open at the end of that row.
    const head = btn.closest('.ecom-ai-row, .ecom-pg-head, .ecom-own-page-head');
    if (head) {
      head.after(pop);
      pop.classList.add('ecom-ai-under');
      const pr = pop.getBoundingClientRect(), br = btn.getBoundingClientRect();
      pop.style.setProperty('--ai-arrow', `${Math.max(14, pr.right - (br.left + br.width / 2) - 6)}px`);
    } else scope.append(pop);
    pop.querySelector('[data-ai-hint]').focus();
    pop.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
  }

  async function aiGo(pop) {
    if (pop._busy) return;
    const btn  = pop._btn;
    const kind = btn.dataset.ai;
    const { target, question, title } = aiScope(btn);
    if (kind.endsWith('_answer') && !question.trim()) { toast('Type the question first, then ask AI for an answer.', 'error'); return; }
    if (kind === 'page' && !title.trim()) { toast('Type the page title first, then ask AI to write it.', 'error'); return; }
    const out = pop.querySelector('.ecom-ai-out');
    pop._busy = true;
    pop.querySelectorAll('button').forEach(b => { if (b.dataset.aiClose === undefined) b.disabled = true; });
    pop.querySelector('.ecom-ai-acts').hidden = true;
    out.hidden = false;
    out.className = 'ecom-ai-out busy';
    out.innerHTML = '<div class="ecom-ai-wait"><i class="fa fa-spinner fa-spin"></i> Writing your draft...</div><span class="ecom-ai-skel"></span><span class="ecom-ai-skel"></span><span class="ecom-ai-skel short"></span>';
    const res = await API.ecomAiWrite({
      kind,
      hint: pop.querySelector('[data-ai-hint]').value.trim() || null,
      current: target ? (target.value || null) : null,
      question: question.trim() || null,
      title: title.trim() || null,
      existing: isAiList(kind) ? aiListTarget(btn).existing : null,
    });
    pop._busy = false;
    if (!pop.isConnected) return;
    pop.querySelectorAll('button').forEach(b => { b.disabled = false; });
    if (res.status !== 200) {
      out.className = 'ecom-ai-out err';
      out.innerHTML = `<i class="fa fa-circle-exclamation"></i> ${esc(errMsg(res, 'AI could not write this right now. Try again.'))}`;
      return;
    }
    pop._result = res.body.data;
    out.className = 'ecom-ai-out';
    if (pop._result.items) {
      out.innerHTML = `<ol>${pop._result.items.map(it => `<li><b>${esc(it.q)}</b><span>${esc(it.a)}</span></li>`).join('')}</ol>`;
    } else if (target?._rte) {
      out.innerHTML = `<div class="ecom-ai-rich">${RichText.clean(pop._result.text)}</div>`;
    } else {
      out.innerHTML = `<div style="white-space:pre-line">${esc(pop._result.text)}</div>`;
    }
    // The note stays editable for Try again; the first Write button gives way to the actions.
    pop.querySelector('[data-ai-first]').hidden = true;
    pop.querySelector('.ecom-ai-acts').hidden = false;
    pop.querySelector('[data-ai-use]').focus();
  }

  function aiUse(pop) {
    const r = pop._result;
    if (!r) return;
    const btn = pop._btn;
    if (r.items) {
      const list = aiListTarget(btn);
      const room = list.room();
      if (room <= 0) { toast('The list is full. Remove a question to add more.', 'error'); return; }
      aiClose(pop);
      list.add(r.items.slice(0, room).map(it => ({ q: it.q, a: it.a })));
      toast(room < r.items.length ? `Added ${room} - the list is now full.` : `Added ${r.items.length} questions. Check them, then save.`, 'success');
      return;
    }
    const { target } = aiScope(btn);
    aiClose(pop);
    if (!target) return;
    if (target._rte) RichText.set(target, r.text);
    else {
      target.value = target.maxLength > 0 ? r.text.slice(0, target.maxLength) : r.text;
      target.dispatchEvent(new Event('input', { bubbles: true }));
      target.focus();
    }
    toast('Added. Check the text, then save.', 'success');
  }

  // Clicks on AI buttons and panels (Store Setup and Website Design). Returns true when handled.
  function onAiClick(e) {
    const t = e.target;
    const btn = t.closest('[data-ai]');
    if (btn) { e.preventDefault(); aiOpen(btn); return true; }
    const pop = t.closest('.ecom-ai-pop');
    if (!pop) return false;
    if (t.closest('[data-ai-close]')) aiClose(pop);
    else if (t.closest('[data-ai-go]')) aiGo(pop);
    else if (t.closest('[data-ai-use]')) aiUse(pop);
    return true;
  }

  function onAiKey(e) {
    const pop = e.target.closest?.('.ecom-ai-pop');
    if (!pop) return;
    if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); aiClose(pop); }
    if (e.key === 'Enter' && e.target.matches('[data-ai-hint]')) { e.preventDefault(); aiGo(pop); }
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
        <div class="ecom-blk-row" data-blk-toggle="${i}" role="button" tabindex="0" title="Click to edit">
          <span class="ecom-blk-ic"><i class="fa ${esc(t.icon)}"></i></span>
          <div class="ecom-blk-name"><b>${esc(t.name)}</b><small data-blk-sum="${i}">${esc(blockSummary(b))}</small></div>
          <div class="ecom-blk-tools">
            <button type="button" class="ecom-blk-btn" data-blk-move="-1" data-i="${i}" ${i === 0 ? 'disabled' : ''} title="Move up"><i class="fa fa-arrow-up"></i></button>
            <button type="button" class="ecom-blk-btn" data-blk-move="1" data-i="${i}" ${i === n - 1 ? 'disabled' : ''} title="Move down"><i class="fa fa-arrow-down"></i></button>
            <label class="ecom-switch" title="Show on the homepage"><input type="checkbox" data-blk-on="${i}" ${b.on ? 'checked' : ''}><span></span></label>
            <button type="button" class="ecom-blk-btn danger" data-blk-del="${i}" title="Remove section"><i class="fa fa-trash"></i></button>
          </div>
          <span class="ecom-blk-edit"><i class="fa fa-pen"></i> Edit</span>
        </div>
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
    // ai: the "Write with AI" kind; rich: shown in the rich text editor (mounted by mountBlockEditors)
    const area  = (k, label, max, ph = '', ai = null, rich = false) =>
      `<div class="po-field full">${ai ? aiLabel(label, ai) : `<label class="po-field-label">${label}</label>`}<textarea class="po-field-input" rows="3" style="resize:vertical" data-blk-f="${k}" data-i="${i}" ${rich ? 'data-rich' : `maxlength="${max}"`} placeholder="${esc(ph)}">${val(k)}</textarea></div>`;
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
    if (b.type === 'about') f += area('text', 'Text', 2000, 'Leave empty to use About the Store from Store Setup', 'about', true);
    if (['banner', 'whatsapp'].includes(b.type)) f += area('text', 'Text', 1000, '', b.type);
    if (['banner', 'whatsapp'].includes(b.type)) f += input('button_text', 'Button text', 40);
    if (b.type === 'banner') f += input('button_link', 'Button link', 500, 'Leave empty to scroll to your products', 'url');
    if (['banner', 'about'].includes(b.type)) f += image();
    if (b.type === 'whatsapp' && !s.store?.whatsapp_number) {
      f += '<div class="full ecom-bld-hint" style="margin:0;color:#b45309"><i class="fa fa-triangle-exclamation"></i> Add your WhatsApp number in <a href="#" data-open-setup="contact">Store Setup → Contact</a>, otherwise this section stays hidden.</div>';
    }
    if (BLK_ITEMS[b.type]) f += itemsHtml(b, i);
    return `<div class="ecom-grid2">${f}${hint}</div>`;
  }

  // ── Compact lists ──
  // Trust badges, reviews, FAQ questions and the chat helper's questions are shown one line
  // each; click a line to edit it. One line is open at a time: s.dz.openItem = '<scope>:<j>'
  // (scope = the section index, or 'chat'). Moving and removing are on the line itself.
  const STARS = r => '★'.repeat(Math.max(1, Math.min(5, Number(r) || 5)));
  // What a line shows: lead (icon / number), title, a short second line, and a warning when
  // the item would be dropped on save (the server keeps only complete items).
  function lineInfo(type, it, j) {
    const cut = (v, n) => { const t = String(v || '').trim(); return t.length > n ? t.slice(0, n) + '...' : t; };
    if (type === 'features') return {
      lead: `<i class="fa ${esc(it.icon || 'fa-star')}"></i>`, title: it.title || 'New badge', sub: cut(it.text, 90),
      warn: !String(it.title || '').trim() ? 'No title' : '',
    };
    if (type === 'testimonials') return {
      lead: j + 1, title: `${it.name || 'Customer'}  ${STARS(it.rating)}`, sub: cut(it.text, 90),
      warn: !String(it.text || '').trim() ? 'No review text' : '',
    };
    return { // faq, chat
      lead: j + 1, title: it.q || 'New question', sub: cut(it.a, 90),
      warn: !String(it.q || '').trim() ? 'No question' : !String(it.a || '').trim() ? 'No answer' : '',
    };
  }

  // One line of a list. Clicking it opens the item in a small popup (itemPopupHtml).
  function listLine({ type, scope, it, j, n, delAttr }) {
    const key  = `${scope}:${j}`;
    const open = s.dz.openItem === key;
    const L    = lineInfo(type, it, j);
    return `
      <div class="ecom-qa${open ? ' open' : ''}">
        <div class="ecom-qa-head" data-li-toggle="${key}" data-li-type="${type}" role="button" tabindex="0" title="Click to edit">
          <span class="ecom-qa-n${type === 'features' ? ' ic' : ''}">${L.lead}</span>
          <span class="ecom-qa-txt"><span class="ecom-qa-q">${esc(L.title)}</span><small class="ecom-qa-sub" ${L.sub ? '' : 'hidden'}>${esc(L.sub)}</small></span>
          <span class="ecom-qa-warn" title="Not shown on your website until it is filled in" ${L.warn ? '' : 'hidden'}>${esc(L.warn)}</span>
          <span class="ecom-qa-tools">
            <button type="button" class="ecom-blk-btn" data-li-move="-1" data-li="${key}" ${j === 0 ? 'disabled' : ''} title="Move up"><i class="fa fa-arrow-up"></i></button>
            <button type="button" class="ecom-blk-btn" data-li-move="1" data-li="${key}" ${j === n - 1 ? 'disabled' : ''} title="Move down"><i class="fa fa-arrow-down"></i></button>
            <button type="button" class="ecom-blk-btn danger" ${delAttr} title="Remove"><i class="fa fa-trash"></i></button>
          </span>
          <i class="fa fa-pen ecom-qa-chev"></i>
        </div>
      </div>`;
  }

  // ── Popups ──
  // Homepage sections open in a large popup (s.dz.openBlk), and a list item (badge, review,
  // question) in a small popup on top (s.dz.openItem). Both are drawn inside #ecom-bld-main,
  // so the builder's input / click handlers work in them; changes show in the preview straight
  // away. An item popup keeps a copy of the item (s.dz.itemSnap) so Cancel can undo it.
  // They are the same macOS-style windows as Website Design itself (.mac-window: title bar,
  // round buttons, footer); the full-screen button and double-clicking the title bar work
  // through app.js's shared [data-mac-zoom] handler.
  const ITEM_NAME = { features: 'badge', testimonials: 'review', faq: 'question', chat: 'question' };

  // Whether a popup is full screen: read from the window on screen (the shared handler toggles
  // .mac-zoomed on it), remembered in s.dz.popMax so the next popup of that kind opens the same.
  function popZoomed(which) {
    const w = $(`#ecom-bld-main [data-pop-back="${which}"] .mac-window`);
    if (w) s.dz.popMax = { ...(s.dz.popMax || {}), [which]: w.classList.contains('mac-zoomed') };
    return !!s.dz.popMax?.[which];
  }

  // One popup window. which: 'blk' | 'item'.
  // key: which section / item it shows (data-pop-key) - another key means a new window.
  function popWindow({ which, key, size, icon, title, sub, subAttr = '', tools = '', body, note, buttons }) {
    const zoomed = popZoomed(which);
    return `
      <div class="ecom-pop-wrap${which === 'item' ? ' ecom-pop-top' : ''}${s.dz.popIn === which ? ' anim' : ''}" data-pop-back="${which}" data-pop-key="${esc(key)}">
        <div class="mac-window jt-window ecom-setup-window ecom-pop ecom-pop-${size}${zoomed ? ' mac-zoomed' : ''}" role="dialog" aria-modal="true" aria-label="${esc(title)}">
          <div class="mac-titlebar">
            <div class="mac-title">
              <span class="mac-title-icon"><i class="fa ${esc(icon)}"></i></span>
              <div style="min-width:0"><div class="mac-title-main">${esc(title)}</div><div class="mac-title-sub" ${subAttr}>${esc(sub)}</div></div>
            </div>
            <div class="mac-win-btns" style="margin-left:auto;align-items:center">
              ${tools}
              <button type="button" class="mac-close-btn mac-zoom-btn" data-mac-zoom title="${zoomed ? 'Exit full screen' : 'Full screen'}"><i class="fa ${zoomed ? 'fa-compress' : 'fa-expand'}"></i></button>
              <button type="button" class="mac-close-btn" data-pop-close="${which}" title="Close (Esc)" aria-label="Close"><i class="fa fa-xmark"></i></button>
            </div>
          </div>
          <div class="mac-detail jt-content ecom-settings ecom-pop-body"><div class="jt-sec">${body}</div></div>
          <div class="po-aim-footer mac-footer jt-footer">
            <span class="jt-foot-note">${note}</span>
            ${buttons}
          </div>
        </div>
      </div>`;
  }

  function blockPopupHtml() {
    const i = s.dz.openBlk;
    const b = s.dz.draft?.sections?.[i];
    if (s.designSec !== 'blocks' || !b) return '';
    const t = s.dz.cat.byBlock[b.type] || { name: b.type, icon: 'fa-square' };
    return popWindow({
      which: 'blk', key: `blk:${i}:${b.type}`, size: 'lg', icon: t.icon, title: t.name,
      sub: blockSummary(b), subAttr: `data-blk-sum="${i}"`,
      tools: `<label class="ecom-switch ecom-pop-switch" title="${b.on ? 'Shown on the homepage - click to hide' : 'Hidden - click to show on the homepage'}"><input type="checkbox" data-blk-on="${i}" ${b.on ? 'checked' : ''}><span></span></label>`,
      body: (b.on ? '' : '<div class="ecom-bld-hint" style="margin:0 0 12px"><i class="fa fa-eye-slash"></i> This section is hidden on your homepage. Turn it on with the switch at the top.</div>') + blockFields(b, i),
      note: '<i class="fa fa-circle-info"></i> Changes show in the preview straight away - click Save design when you are happy.',
      buttons: '<button type="button" class="po-btn-primary" data-pop-close="blk"><i class="fa fa-check"></i> Done</button>',
    });
  }

  function itemPopupHtml() {
    const key = s.dz.openItem;
    if (!key) return '';
    const [scope, js] = key.split(':');
    const j  = Number(js);
    const it = listOf(scope)?.[j];
    if (!it) return '';
    const type = scope === 'chat' ? 'chat' : s.dz.draft.sections[Number(scope)]?.type;
    const body = type === 'chat' ? chatItemBody(it, j) : blockItemBody(s.dz.draft.sections[Number(scope)], Number(scope), it, j);
    const name = ITEM_NAME[type] || 'item';
    const icon = { features: 'fa-shield-halved', testimonials: 'fa-comment-dots', faq: 'fa-circle-question', chat: 'fa-comments' }[type] || 'fa-pen';
    return popWindow({
      which: 'item', key, size: 'sm', icon,
      title: `${s.dz.itemNew ? 'Add' : 'Edit'} ${name}`,
      sub: `${scope === 'chat' ? 'Chat box' : (s.dz.cat.byBlock[type]?.name || '')} - ${name} ${j + 1}`,
      body: `<div class="ecom-blk-item ecom-qa-body ecom-qa-body-${type}">${body}</div>`,
      note: s.dz.itemNew ? '' : '<i class="fa fa-rotate-left"></i> Cancel puts it back as it was.',
      buttons: '<button type="button" class="po-btn-ghost" data-pop-cancel>Cancel</button><button type="button" class="po-btn-primary" data-pop-close="item"><i class="fa fa-check"></i> Done</button>',
    });
  }

  // Open an item popup. isNew: the item was just added, so Cancel removes it again.
  function openItem(key, isNew = false) {
    const [scope, js] = key.split(':');
    const it = listOf(scope)?.[Number(js)];
    if (!it) return;
    s.dz.openItem = key;
    s.dz.itemNew  = isNew;
    s.dz.itemSnap = structuredClone(it);
    s.dz.popIn    = 'item'; // animate in on this render only, not on every later re-render
    renderBuilder();
    s.dz.popIn    = null;
    focusOpenLine();
  }

  const REDUCED_MOTION = () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;

  // Play a popup's closing animation, then run done (which removes it). A second close while
  // it is already closing (Esc twice, double click) is ignored.
  function popOut(which, done) {
    const w = $(`#ecom-bld-main [data-pop-back="${which}"]`);
    if (!w || REDUCED_MOTION()) return done();
    if (w.classList.contains('closing')) return;
    w.classList.add('closing');
    setTimeout(done, 170);
  }

  // Full screen on / off with a smooth resize: the window grows or shrinks from its current
  // size to the new one (width / height animated, then handed back to the stylesheet).
  function popToggleZoom(win) {
    const zb = win.querySelector('[data-mac-zoom]');
    const from = win.getBoundingClientRect();
    const zoomed = win.classList.toggle('mac-zoomed');
    if (zb) { zb.title = zoomed ? 'Exit full screen' : 'Full screen'; zb.innerHTML = `<i class="fa ${zoomed ? 'fa-compress' : 'fa-expand'}"></i>`; }
    s.dz.popMax = { ...(s.dz.popMax || {}), [win.closest('[data-pop-back]')?.dataset.popBack]: zoomed };
    if (REDUCED_MOTION()) return;
    const to = win.getBoundingClientRect();
    const set = (w, h) => {
      win.style.setProperty('width', `${w}px`, 'important');
      win.style.setProperty('height', `${h}px`, 'important');
      win.style.setProperty('max-width', 'none', 'important');
      win.style.setProperty('max-height', 'none', 'important');
    };
    clearTimeout(win._zoomT);
    win.style.transition = 'none';
    set(from.width, from.height);
    void win.offsetWidth; // start from the old size
    win.style.transition = 'width .34s cubic-bezier(.2,.9,.25,1), height .34s cubic-bezier(.2,.9,.25,1)';
    set(to.width, to.height);
    win._zoomT = setTimeout(() => { ['width', 'height', 'max-width', 'max-height', 'transition'].forEach(p => win.style.removeProperty(p)); }, 360);
  }

  function closeItem(cancel) {
    const key = s.dz.openItem;
    if (!key) return;
    popOut('item', () => closeItemNow(cancel));
  }

  function closeItemNow(cancel) {
    const key = s.dz.openItem;
    if (!key) return;
    popZoomed('item'); // remember full screen for the next item
    const [scope, js] = key.split(':');
    const list = listOf(scope);
    const j = Number(js);
    s.dz.openItem = null;
    // a new item closed with nothing typed in it is not kept (it would be an empty line)
    const blank = it => Object.entries(it || {}).every(([k, v]) => ['icon', 'rating'].includes(k) || !String(v ?? '').trim());
    if (list?.[j] && s.dz.itemNew && (cancel || blank(list[j]))) list.splice(j, 1);
    else if (cancel && list?.[j]) list[j] = s.dz.itemSnap;
    s.dz.itemSnap = null;
    s.dz.itemNew  = false;
    setDraft(() => {});
  }

  // Clicks on popup buttons and backdrops. Returns true when handled.
  function onPopClick(e) {
    const t = e.target;
    if (t.closest('[data-pop-cancel]')) { closeItem(true); return true; }
    const zb = t.closest('.ecom-pop [data-mac-zoom]');
    if (zb) { // our own smooth toggle; stop app.js's instant one
      e.stopPropagation();
      popToggleZoom(zb.closest('.mac-window'));
      return true;
    }
    const c = t.closest('[data-pop-close]');
    const back = t.matches('[data-pop-back]') ? t : null; // click on the dim area itself
    const which = c?.dataset.popClose || back?.dataset.popBack;
    if (which === 'item') { closeItem(false); return true; }
    if (which === 'blk') { closeBlockPop(); return true; }
    return false;
  }

  function closeBlockPop() {
    popOut('blk', () => {
      popZoomed('blk'); // remember full screen for the next section
      s.dz.openBlk = -1;
      s.dz.openItem = null;
      renderBuilder();
    });
  }

  // Esc closes the top popup and keeps what was typed (only Cancel undoes), like Esc on the
  // window itself. Runs in the capture phase, before app.js's Esc closes the Website Design
  // window. An AI panel closes itself first (its capture handler is registered earlier).
  function onPopKey(e) {
    if (e.key !== 'Escape' || e.defaultPrevented) return;
    if (s.dz.openItem && $('#ecom-bld-main [data-pop-back="item"]')) { e.preventDefault(); e.stopPropagation(); closeItem(false); return; }
    if (s.dz.openBlk >= 0 && $('#ecom-bld-main [data-pop-back="blk"]')) { e.preventDefault(); e.stopPropagation(); closeBlockPop(); }
  }

  // The array behind a list key, so move / remove / open work the same for every list.
  function listOf(scope) {
    const d = s.dz.draft;
    if (scope === 'chat') return d?.chatbot?.questions;
    return d?.sections?.[Number(scope)]?.items;
  }

  // Refresh one line's text while typing in its open editor (no re-render, keeps focus).
  function refreshLine(key, it) {
    const head = $(`#ecom-bld-main [data-li-toggle="${key}"]`);
    if (!head) return;
    const L = lineInfo(head.dataset.liType, it, Number(key.split(':')[1]));
    head.querySelector('.ecom-qa-q').textContent = L.title;
    if (head.dataset.liType === 'features') head.querySelector('.ecom-qa-n').innerHTML = L.lead;
    const w = head.querySelector('.ecom-qa-warn');
    w.textContent = L.warn;
    w.toggleAttribute('hidden', !L.warn);
  }

  // The fields of one badge / review / FAQ question (shown in the item popup).
  function blockItemBody(b, i, it, j) {
    const inp = (k, ph, mx, v) => `<input type="text" class="po-field-input" data-blk-item="${k}" data-i="${i}" data-j="${j}" maxlength="${mx}" placeholder="${esc(ph)}" value="${esc(v ?? '')}">`;
    const txt = (k, ph, mx, v, rows = 4) => `<textarea class="po-field-input" rows="${rows}" style="resize:vertical" data-blk-item="${k}" data-i="${i}" data-j="${j}" maxlength="${mx}" placeholder="${esc(ph)}">${esc(v ?? '')}</textarea>`;
    const lbl = t => `<label class="po-field-label">${t}</label>`;
    if (b.type === 'features') return `
      <div class="ecom-qa-pair"><div>${lbl('Icon')}<div class="ecom-qa-icon"><select class="po-field-input ecom-blk-icon" data-blk-item="icon" data-i="${i}" data-j="${j}">${s.dz.cat.icons.map(ic => `<option value="${esc(ic)}" ${ic === it.icon ? 'selected' : ''}>${esc(ic.replace(/^fa-/, '').replace(/-/g, ' '))}</option>`).join('')}</select><i class="fa ${esc(it.icon || 'fa-star')} ecom-blk-icon-prev"></i></div></div>
        <div>${lbl('Title')}${inp('title', 'For example: Fast delivery', 60, it.title)}</div></div>
      <div>${lbl('Short text')}${inp('text', 'For example: Delivered to your door.', 160, it.text)}</div>`;
    if (b.type === 'testimonials') return `
      <div class="ecom-qa-pair"><div>${lbl('Customer name')}${inp('name', 'Customer name', 80, it.name)}</div>
        <div>${lbl('Rating')}<select class="po-field-input" data-blk-item="rating" data-i="${i}" data-j="${j}">${[5, 4, 3, 2, 1].map(r => `<option value="${r}" ${Number(it.rating) === r ? 'selected' : ''}>${STARS(r)}</option>`).join('')}</select></div></div>
      <div>${lbl('What they said')}${txt('text', 'What they said', 600, it.text)}</div>`;
    return `<div>${lbl('Question')}${inp('q', 'For example: Do you deliver on Sundays?', 200, it.q)}</div>
      <div>${aiLabel('Answer', 'faq_answer')}${txt('a', 'Answer', 2000, it.a, 6)}</div>`;
  }

  const FAQ_SHOW = [3, 5, 8, 10, 15, 30];
  function itemsHtml(b, i) {
    const items = b.items || [];
    const max   = BLK_ITEMS[b.type];
    const show  = Number(b.show) || 5;
    const lines = items.map((it, j) => {
      const cut = b.type === 'faq' && j === show && items.length > show ? '<div class="ecom-qa-cut"><span>Only on the FAQ page</span></div>' : '';
      return cut + listLine({ type: b.type, scope: i, it, j, n: items.length, delAttr: `data-blk-item-del="${j}" data-i="${i}"` });
    }).join('');
    const label = { features: 'Badges', testimonials: 'Reviews', faq: 'Questions' }[b.type];
    const empty = { features: 'No badges yet.', testimonials: 'No reviews yet. Add what your customers say about you.', faq: 'No questions yet.' }[b.type];
    return `
      ${b.type === 'faq' ? `<div class="po-field"><label class="po-field-label">Questions on the homepage</label>
        <select class="po-field-input" data-blk-f="show" data-num data-i="${i}">
          ${FAQ_SHOW.map(n => `<option value="${n}" ${n === show ? 'selected' : ''}>${n === 30 ? 'All' : `First ${n}`}</option>`).join('')}
        </select>
        <small style="color:#64748b">The rest are on the FAQ page, with a "See all questions" link.</small>
      </div>` : ''}
      <div class="po-field full"><label class="po-field-label">${label} (${items.length}/${max})${items.length ? ' - click one to edit' : ''}</label>
        <div class="ecom-qa-list">${lines || `<div class="ecom-empty" style="padding:10px">${empty}</div>`}</div>
        ${items.length < max ? `<div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:8px">
          <button type="button" class="svc-form-btn" data-blk-item-add="${i}" style="padding:5px 12px;font-size:12px"><i class="fa fa-plus"></i> Add ${{ features: 'badge', testimonials: 'review', faq: 'question' }[b.type]}</button>
          ${b.type === 'faq' ? aiBtn('faq_list', `data-i="${i}"`) : ''}
        </div>` : ''}
        ${b.type === 'testimonials' ? '<small style="color:#64748b">Add real words from your customers - for example from WhatsApp messages or Google reviews.</small>' : ''}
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
      if (el.dataset.blkF === 'show') { renderBuilder(); syncDesignNote(); return; } // moves the "Only on the FAQ page" line
      if (el.dataset.blkF === 'title' || el.dataset.blkF === 'category_id') {
        // the section's line in the list and the popup heading
        $$(`#ecom-bld-main [data-blk-sum="${el.dataset.i}"]`).forEach(sum => { sum.textContent = blockSummary(b); });
      }
    } else {
      const it = b.items?.[Number(el.dataset.j)];
      if (!it) return;
      const k = el.dataset.blkItem;
      it[k] = k === 'rating' ? Number(v) : v;
      refreshLine(`${el.dataset.i}:${el.dataset.j}`, it); // keep the item's line in the list up to date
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
      // the new section opens in its popup straight away
      if (blank) { s.dz.popIn = 'blk'; setDraft(dd => { dd.sections.push(structuredClone(blank)); s.dz.openBlk = dd.sections.length - 1; s.dz.openItem = null; }); s.dz.popIn = null; }
      return true;
    }
    const mv = t.closest('[data-blk-move]');
    if (mv) {
      const i = Number(mv.dataset.i), j = i + Number(mv.dataset.blkMove);
      if (j < 0 || j >= d.sections.length) return true;
      setDraft(dd => {
        [dd.sections[i], dd.sections[j]] = [dd.sections[j], dd.sections[i]];
        if (s.dz.openBlk === i) s.dz.openBlk = j; else if (s.dz.openBlk === j) s.dz.openBlk = i;
        s.dz.openItem = null; // its key holds the section index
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
        if (ok && s.dz.draft.sections[i]?.type === type) setDraft(dd => { dd.sections.splice(i, 1); s.dz.openBlk = -1; s.dz.openItem = null; });
      });
      return true;
    }
    const iadd = t.closest('[data-blk-item-add]');
    if (iadd) {
      const b = d.sections[Number(iadd.dataset.blkItemAdd)];
      if (b && BLANK_ITEM[b.type]) {
        b.items = [...(b.items || []), BLANK_ITEM[b.type]()];
        openItem(`${iadd.dataset.blkItemAdd}:${b.items.length - 1}`, true); // open the new item for typing
        syncDesignNote();
      }
      return true;
    }
    const idel = t.closest('[data-blk-item-del]');
    if (idel) {
      const b = d.sections[Number(idel.dataset.i)];
      const j = Number(idel.dataset.blkItemDel);
      if (b) setDraft(() => { b.items.splice(j, 1); lineRemoved(idel.dataset.i, j); });
      return true;
    }
    if (onListClick(e)) return true;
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
      s.dz.openBlk = Number(tog.dataset.blkToggle); // opens the section popup
      s.dz.openItem = null;
      s.dz.popIn = 'blk';
      renderBuilder();
      s.dz.popIn = null;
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
    if (onAiClick(e)) return;
    if (onPopClick(e)) return;
    const t = e.target;
    const dev = t.closest('[data-ecom-device]');
    if (dev) { setPreviewDevice(dev.dataset.ecomDevice); return; }
    const pvSrc = t.closest('[data-ecom-pvsrc]');
    if (pvSrc) { setPreviewSource(pvSrc.dataset.ecomPvsrc); return; }
    const go = t.closest('[data-goto]');
    if (go) {
      e.preventDefault();
      if (go.dataset.blkOpen !== undefined) s.dz.openBlk = Number(go.dataset.blkOpen);
      designSection(go.dataset.goto);
      if (go.dataset.blkOpen !== undefined) setTimeout(() => $('#ecom-bld-main .ecom-blk.open')?.scrollIntoView({ block: 'nearest', behavior: 'smooth' }), 30);
      return;
    }
    if (s.designSec === 'blocks' && onBlocksClick(e)) return;
    if (s.designSec === 'chat' && onChatClick(e)) return;
    if (s.designSec === 'contact' && onContactClick(e)) return;
    const setup = t.closest('[data-open-setup]');
    if (setup) { e.preventDefault(); openSetup(setup.dataset.openSetup); return; }
    const ct = t.closest('[data-ctpl]');
    if (ct) { if (!ct.disabled) onCtplAction(ct.dataset.ctpl, ct); return; }
    const preset = t.closest('[data-preset]');
    if (preset) {
      const tpl = s.dz.cat.templates.find(x => x.key === preset.dataset.preset);
      // Also takes the template's suggested colour; the owner can change it under Brand colour.
      if (tpl) setDraft(d => { d.template = tpl.key; d.layout = { ...d.layout, ...tpl.layout }; /* keeps loading screen and animations */ if (tpl.color) d.theme_color = tpl.color; });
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
    const { template, layout, theme_color, sections, chatbot, contact_page } = s.dz.draft;
    const res = await API.ecomStoreUpdate({ template, layout, theme_color, sections, chatbot, contact_page });
    delete btn.dataset.busy;
    btn.innerHTML = '<i class="fa fa-check"></i> Save design';
    if (res.status !== 200) {
      // A section field failed: open that section so the owner sees what to fix.
      const firstErr = Object.keys(res.body?.errors || {})[0] || '';
      const bad = firstErr.match(/^sections\.(\d+)\./);
      if (bad) { s.dz.openBlk = Number(bad[1]); designSection('blocks'); }
      else if (firstErr.startsWith('chatbot')) designSection('chat');
      else if (firstErr.startsWith('contact_page')) designSection('contact');
      alertEl('#ecom-tpl-alert', errMsg(res, 'Could not save the design.'));
      syncDesignNote();
      return;
    }
    applyStore(res.body.data);
    s.dz.saved = { template: res.body.data.template, layout: { ...res.body.data.layout }, theme_color: res.body.data.theme_color || s.dz.draft.theme_color, sections: structuredClone(res.body.data.sections || []), chatbot: structuredClone(res.body.data.chatbot || {}), contact_page: structuredClone(res.body.data.contact_page || {}) };
    s.dz.draft = structuredClone(s.dz.saved);
    syncThemeColor(s.dz.saved.theme_color);
    alertEl('#ecom-tpl-alert', '');
    toast(s.store?.is_published ? 'Design saved - your website is updated.' : 'Design saved. Turn the store on to show it to customers.', 'success');
    // The chat box design and settings are shared with the custom template's website extras.
    if (s.ctpl?.template) loadCustomTemplate();
  }

  function resetDesign() {
    if (!s.dz.saved) return;
    s.dz.draft = structuredClone(s.dz.saved);
    renderBuilder();
    syncDesignNote();
  }

  // ═══════════════════════════ CUSTOM TEMPLATE + EXPORT ════════════════════
  // Top of Style & colour. The owner downloads the starter template (a working HTML/CSS/JS
  // shop on the public Shop API, with README.md and API.md), a developer changes it, and the
  // owner uploads the .zip: the server checks it and the report shows in #ecom-ctpl-modal.
  // Export downloads the website (custom template or built-in design) for another server.
  // s.ctpl = GET ecom/custom-template: {template, active, api_url, limits}.

  async function loadCustomTemplate() {
    const res = await API.ecomCustomTemplate();
    s.ctpl = res.status === 200 ? res.body.data : null;
    renderCtplPanel();
    syncDesignNote();
    // The preview starts on what customers see, until the owner picks one.
    if (!PV.srcPicked) PV.src = s.ctpl?.active ? 'custom' : 'builder';
    PV.tplStamp++;
    refreshPreview();
  }

  // Website extras: parts of the design built here that the owner adds to the custom template.
  // Each is set up in its own place (chat box part, Store Setup), shown here with a link when it is not.
  const EXTRAS = [
    { key: 'chat', icon: 'fa fa-comments', name: 'Chat box', text: 'Answers questions with your Chat box settings', setup: '<button type="button" class="po-btn-ghost ecom-ctpl-setup" data-goto="chat">Set up</button>' },
    { key: 'whatsapp', icon: 'fa-brands fa-whatsapp', name: 'WhatsApp button', text: 'A round WhatsApp button in the corner', setup: '<button type="button" class="po-btn-ghost ecom-ctpl-setup" data-open-setup="contact">Set up</button>' },
  ];

  function ctplExtrasHtml(t) {
    const rows = EXTRAS.map(x => {
      const e = t.extras?.[x.key] || {};
      const blocked = e.blocked;
      return `
        <div class="ecom-ctpl-extra${blocked ? ' blocked' : ''}">
          <span class="ecom-ctpl-extra-ic is-${x.key}"><i class="${x.icon}"></i></span>
          <span class="ecom-ctpl-extra-txt"><b>${x.name}</b><small>${esc(blocked || x.text)}</small></span>
          ${blocked ? x.setup : `<label class="ecom-switch" title="${e.on ? 'Remove from' : 'Add to'} your template"><input type="checkbox" data-ctpl-extra="${x.key}"${e.on ? ' checked' : ''} aria-label="${x.name}"><span></span></label>`}
        </div>`;
    }).join('');
    return `
      <div class="ecom-ctpl-extras">
        <div class="ecom-ctpl-extras-head"><b>Website extras</b><small>Add parts of this design to your template. They look and work like here.</small></div>
        <div class="ecom-ctpl-extras-list">${rows}</div>
      </div>`;
  }

  async function setCtplExtra(cb) {
    const key = cb.dataset.ctplExtra, on = cb.checked;
    if (s.ctplBusy) { cb.checked = !on; return; }
    s.ctplBusy = true;
    cb.disabled = true;
    const res = await API.ecomCustomTemplateUpdate({ extras: { [key]: on } });
    s.ctplBusy = false;
    if (res.status !== 200) { cb.checked = !on; cb.disabled = false; toast(errMsg(res, 'Could not change the website extras.'), 'error'); return; }
    s.ctpl = res.body.data;
    renderCtplPanel();
    reloadTemplatePreview(true); // show the change on the template
    const name = EXTRAS.find(x => x.key === key)?.name || 'Extra';
    toast(on ? `${name} added to your custom template.` : `${name} removed from your custom template.`, 'success');
  }

  function renderCtplPanel() {
    const el = $('#ecom-ctpl-panel');
    if (el) el.innerHTML = ctplPanelHtml();
  }

  const fmtDay = iso => { const d = iso ? new Date(iso) : null; return d && !isNaN(d) ? d.toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' }) : '-'; };

  function ctplPanelHtml() {
    const c = s.ctpl, t = c?.template;
    const act = (key, icon, title, text) => `
      <button type="button" class="ecom-ctpl-act" data-ctpl="${key}">
        <span class="ecom-ctpl-act-ic"><i class="fa ${icon}"></i></span>
        <span style="min-width:0"><b>${title}</b><small>${text}</small></span>
      </button>`;
    const status = t ? `
      <div class="ecom-ctpl-status${c.active ? ' on' : ''}">
        <span class="ecom-ctpl-file"><i class="fa fa-file-zipper"></i></span>
        <div style="flex:1;min-width:0">
          <b>${esc(t.name)}${t.version ? ` <small>v${esc(t.version)}</small>` : ''}</b>
          <small>${c.active ? 'Your website shows this template' : 'Uploaded - your website shows the design you build below'} · ${esc(fmtDay(t.uploaded_at))}</small>
        </div>
        <label class="ecom-ctpl-use" title="Show this template on your website instead of the design built here">
          <span class="ecom-switch"><input type="checkbox" data-ctpl-active${c.active ? ' checked' : ''}><span></span></span> Use on website
        </label>
        <button type="button" class="mac-close-btn" data-ctpl="preview" title="Preview this template on the right"><i class="fa fa-eye"></i></button>
        <button type="button" class="mac-close-btn" data-ctpl="package" title="Download the uploaded .zip (to send back to your developer)"><i class="fa fa-download"></i></button>
        <button type="button" class="mac-close-btn" data-ctpl="remove" title="Remove this template"><i class="fa fa-trash"></i></button>
      </div>
      ${ctplExtrasHtml(t)}` : '';

    return `
      <div class="jt-sec ecom-ctpl">
        <div class="jt-sec-head"><span class="jt-sec-icon"><i class="fa fa-code"></i></span><div style="flex:1;min-width:0"><h4>Custom template and export</h4><p>Have a developer build your own design, or put your website on another server. Products, stock and orders still come from here.</p></div></div>
        <div class="ecom-ctpl-acts">
          ${act('starter', 'fa-download', 'Download starter', 'Sample HTML shop and guide for your developer')}
          ${act('upload', 'fa-upload', t ? 'Upload new version' : 'Upload template', 'The finished .zip, checked before it goes live')}
          ${act('export', 'fa-arrow-up-from-bracket', 'Export website', 'Host your website on another server')}
        </div>
        ${status}
      </div>`;
  }

  function ctplBtnBusy(btn, on) {
    if (!btn) return;
    if (on) {
      btn.dataset.html = btn.innerHTML;
      btn.disabled = true;
      const ic = btn.querySelector('.ecom-ctpl-act-ic i, i');
      if (ic) ic.className = 'fa fa-spinner fa-spin';
    } else {
      btn.disabled = false;
      if (btn.dataset.html) btn.innerHTML = btn.dataset.html;
      delete btn.dataset.html;
    }
  }

  // Save a .zip the API sends (save dialog from the main process).
  async function ctplDownload(path, name, btn, done) {
    if (s.ctplBusy) return;
    s.ctplBusy = true;
    ctplBtnBusy(btn, true);
    const res = await window.electronAPI.downloadFile(path, name);
    ctplBtnBusy(btn, false);
    s.ctplBusy = false;
    if (res?.canceled) return false;
    if (res?.status !== 200) { toast(res?.message || 'Could not download the file.', 'error'); return false; }
    if (done) toast(done, 'success');
    return true;
  }

  async function onCtplAction(key, btn) {
    const slug = s.store?.slug || 'shop';
    const t = s.ctpl?.template;
    if (key === 'starter') {
      await ctplDownload(API.ecomCustomTemplateStarterPath, `${slug}-starter-template.zip`, btn, 'Starter template saved. Give the .zip to your developer - README.md inside explains everything.');
    } else if (key === 'package' && t) {
      await ctplDownload(API.ecomCustomTemplatePackagePath, `${slug}-template-${t.version || '1'}.zip`, btn, 'Template saved.');
    } else if (key === 'upload') {
      await uploadCustomTemplate(btn);
    } else if (key === 'preview' && t) {
      designView('preview');
      reloadTemplatePreview(true);
    } else if (key === 'export') {
      openExport();
    } else if (key === 'remove' && t) {
      if (s.ctplBusy) return;
      s.ctplBusy = true;
      const ok = await ask('Remove custom template?', `"${t.name}" will be deleted.${s.ctpl.active ? ' Your website goes back to the design built here.' : ''}`, 'Remove');
      if (!ok) { s.ctplBusy = false; return; }
      const res = await API.ecomCustomTemplateDelete();
      s.ctplBusy = false;
      if (res.status !== 200) { toast(errMsg(res, 'Could not remove the template.'), 'error'); return; }
      s.ctpl = res.body.data;
      renderCtplPanel(); syncDesignNote();
      PV.src = 'builder';
      refreshPreview();
      toast('Custom template removed.', 'info');
    }
  }

  // "Use on website" switch.
  async function setCtplActive(cb) {
    const on = cb.checked;
    if (s.ctplBusy) { cb.checked = !on; return; }
    s.ctplBusy = true;
    if (on && !(await ask('Use your custom template?', `Customers will see "${s.ctpl.template.name}" instead of the design built here. You can switch back any time.`, 'Use template', false))) {
      cb.checked = false; s.ctplBusy = false; return;
    }
    cb.disabled = true;
    const res = await API.ecomCustomTemplateUpdate({ active: on });
    s.ctplBusy = false;
    if (res.status !== 200) { cb.checked = !on; cb.disabled = false; toast(errMsg(res, 'Could not change the website.'), 'error'); return; }
    s.ctpl = res.body.data;
    renderCtplPanel(); syncDesignNote();
    setPreviewSource(on ? 'custom' : 'builder'); // preview what customers now see
    toast(on ? 'Your website now shows your custom template.' : 'Your website now shows the design built here.', 'success');
  }

  async function uploadCustomTemplate(btn) {
    if (s.ctplBusy) return;
    const pick = await window.electronAPI.showOpenDialog({ title: 'Upload template', properties: ['openFile'], filters: [{ name: 'Website template (.zip)', extensions: ['zip'] }] });
    const file = pick?.filePaths?.[0];
    if (pick?.canceled || !file) return;
    s.ctplBusy = true;
    // The report window may be open (Choose another file): spin its button instead.
    const inWin = btn?.closest('#ecom-ctpl-modal');
    if (inWin) { btn.disabled = true; btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Checking...'; } else ctplBtnBusy(btn, true);
    const res = await window.electronAPI.apiUpload(API.ecomCustomTemplateUploadPath, file);
    if (!inWin) ctplBtnBusy(btn, false);
    s.ctplBusy = false;
    const name = file.split(/[\\/]/).pop();

    if (res.status === 201) {
      s.ctpl = res.body.data;
      renderCtplPanel(); syncDesignNote();
      reloadTemplatePreview(); // a preview of the old version loads the new one
      showCtplReport({ ok: true, name, checks: s.ctpl.template?.checks || [], previous: res.body.data.previous });
    } else if (res.status === 422) {
      showCtplReport({ ok: false, name, checks: res.body?.checks || [], message: res.body?.message });
    } else {
      if (inWin) ctplClose();
      toast(res.body?.message || 'Could not upload the template. Check your connection and try again.', 'error');
    }
  }

  // ── Report / export window ─────────────────────────────────────────────
  function ctplOpen({ title, sub, icon, body, foot }) {
    const o = $('#ecom-ctpl-modal');
    $('#ecom-ctpl-title').textContent = title;
    $('#ecom-ctpl-sub').textContent = sub || '';
    $('#ecom-ctpl-icon').className = `fa ${icon}`;
    $('#ecom-ctpl-body').innerHTML = body;
    $('#ecom-ctpl-foot').innerHTML = foot;
    $('#ecom-ctpl-body').scrollTop = 0;
    if (!macIsOpen('#ecom-ctpl-modal')) macShow(o);
  }

  function ctplClose() {
    if (s.ctplBusy) return;
    macHide($('#ecom-ctpl-modal'));
  }

  const CK_ICON = { ok: 'fa-circle-check', warn: 'fa-triangle-exclamation', fail: 'fa-circle-xmark' };

  function showCtplReport({ ok, name, checks, message, previous }) {
    const t = s.ctpl?.template;
    const active = ok && s.ctpl?.active;
    // A new version of a template already uploaded: say what it replaced.
    const updated = ok && previous
      ? (previous.version && previous.version !== t?.version
        ? `Updated from v${esc(previous.version)}${t?.version ? ` to v${esc(t.version)}` : ''}. `
        : 'Updated. ')
      : '';
    const hero = ok
      ? `<div class="tp-review-hero"><div class="tp-review-icon ecom-ck-hero ok"><i class="fa fa-circle-check"></i></div>
          <h3>${esc(t?.name || 'Template')}${t?.version ? ` <small class="ecom-ck-ver">v${esc(t.version)}</small>` : ''}</h3>
          <p>${updated}${active ? 'Passed every check. Your website shows this version now.' : 'Passed every check. Your website still shows the design built here until you switch it on.'}</p></div>`
      : `<div class="tp-review-hero"><div class="tp-review-icon ecom-ck-hero fail"><i class="fa fa-circle-xmark"></i></div>
          <h3>Template not accepted</h3>
          <p>${esc(message || 'The template did not pass the checks.')}${checks.length ? ' Send the list below to your developer.' : ''}</p></div>`;
    const rows = checks.length ? `<div class="tp-group">${checks.map(c => `
        <div class="ecom-ck ecom-ck-${esc(c.status)}">
          <i class="fa ${CK_ICON[c.status] || 'fa-circle'}"></i>
          <div style="min-width:0"><b>${esc(c.label)}</b>${c.detail ? `<small>${esc(c.detail)}</small>` : ''}</div>
        </div>`).join('')}</div>` : '';
    const previewBtn = '<button type="button" class="po-btn-ghost" data-ctpl-win="preview"><i class="fa fa-eye"></i> Preview</button>';
    const foot = ok
      ? (active
        ? previewBtn + '<button type="button" class="po-btn-primary" data-ctpl-win="close"><i class="fa fa-check"></i> Done</button>'
        : '<button type="button" class="po-btn-ghost" data-ctpl-win="close">Not now</button>' + previewBtn + '<button type="button" class="po-btn-primary" data-ctpl-win="use"><i class="fa fa-globe"></i> Use on my website</button>')
      : '<button type="button" class="po-btn-ghost" data-ctpl-win="close">Close</button><button type="button" class="po-btn-primary" data-ctpl-win="upload"><i class="fa fa-upload"></i> Choose another file</button>';
    ctplOpen({ title: 'Template check', sub: name, icon: 'fa-list-check', body: hero + rows, foot });
  }

  function openExport() {
    const t = s.ctpl?.template;
    s.ctplExport = t ? (s.ctpl.active ? 'custom' : 'builder') : 'builder';
    const opt = (key, icon, title, text) => `
      <div class="ecom-ctpl-opt${s.ctplExport === key ? ' selected' : ''}" data-ctpl-src="${key}" role="button" tabindex="0" aria-pressed="${s.ctplExport === key}">
        <span class="ecom-tpl-check"><i class="fa fa-check"></i></span>
        <span class="ecom-ctpl-act-ic"><i class="fa ${icon}"></i></span>
        <span style="min-width:0"><b>${title}</b><small>${text}</small></span>
      </div>`;
    const body = `
      <div class="tp-review-hero"><div class="tp-review-icon"><i class="fa fa-arrow-up-from-bracket"></i></div>
        <h3>Export website</h3>
        <p>A .zip of your website for any web server or static host. It loads products and sends orders to this shop.</p></div>
      ${t ? `<div class="ecom-ctpl-opts">
        ${opt('custom', 'fa-code', esc(t.name) + (t.version ? ` <small>v${esc(t.version)}</small>` : ''), 'Your uploaded custom template')}
        ${opt('builder', 'fa-swatchbook', 'Built-in design', 'The design you made here, as one page')}
      </div>` : ''}
      <div class="tp-group">
        <div class="tp-row"><span>Products and stock</span><span>Always up to date</span></div>
        <div class="tp-row"><span>Orders</span><span>Arrive in Web Orders as usual</span></div>
        <div class="tp-row"><span>Online payment</span><span>Receipt opens on this shop</span></div>
      </div>`;
    const foot = '<button type="button" class="po-btn-ghost" data-ctpl-win="close">Cancel</button><button type="button" class="po-btn-primary" data-ctpl-win="export"><i class="fa fa-download"></i> Download .zip</button>';
    ctplOpen({ title: 'Export website', sub: s.store?.name || '', icon: 'fa-arrow-up-from-bracket', body, foot });
  }

  function pickExportSource(el) {
    s.ctplExport = el.dataset.ctplSrc;
    $$('#ecom-ctpl-modal [data-ctpl-src]').forEach(o => { const on = o === el; o.classList.toggle('selected', on); o.setAttribute('aria-pressed', on); });
  }

  async function runExport(btn) {
    if (s.ctplBusy) return;
    s.ctplBusy = true;
    btn.disabled = true;
    btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Preparing...';
    const res = await window.electronAPI.downloadFile(API.ecomWebsiteExportPath(s.ctplExport), `${s.store?.slug || 'shop'}-website.zip`);
    s.ctplBusy = false;
    btn.disabled = false;
    btn.innerHTML = '<i class="fa fa-download"></i> Download .zip';
    if (res?.canceled) return;
    if (res?.status !== 200) { toast(res?.message || 'Could not export the website.', 'error'); return; }
    ctplClose();
    toast('Website exported. Upload the files in the .zip to your web server - README.txt explains how.', 'success');
  }

  async function onCtplWinClick(e) {
    const src = e.target.closest('[data-ctpl-src]');
    if (src) { pickExportSource(src); return; }
    const b = e.target.closest('[data-ctpl-win]');
    if (!b || b.disabled) return;
    const what = b.dataset.ctplWin;
    if (what === 'close') ctplClose();
    else if (what === 'preview') { ctplClose(); reloadTemplatePreview(true); designView('preview'); }
    else if (what === 'upload') uploadCustomTemplate(b);
    else if (what === 'export') runExport(b);
    else if (what === 'use') {
      if (s.ctplBusy) return;
      s.ctplBusy = true;
      b.disabled = true;
      b.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Switching...';
      const res = await API.ecomCustomTemplateUpdate({ active: true });
      s.ctplBusy = false;
      if (res.status !== 200) { b.disabled = false; b.innerHTML = '<i class="fa fa-globe"></i> Use on my website'; toast(errMsg(res, 'Could not change the website.'), 'error'); return; }
      s.ctpl = res.body.data;
      renderCtplPanel(); syncDesignNote();
      ctplClose();
      setPreviewSource('custom');
      toast('Your website now shows your custom template.', 'success');
    }
  }

  // ═══════════════════════════ HOMEPAGE SLIDER ═════════════════════════════
  async function loadSlides() {
    const list = $('#ecom-sld-list');
    list.innerHTML = '<div class="ecom-empty">Loading...</div>';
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
    RichText.refresh($('#ecom-pay-bank-details'));
    $('#ecom-pay-bank-wrap').style.display = d.offline.bank_transfer_enabled ? '' : 'none';

    const warn = $('#ecom-pay-currency-warn');
    const isoOk = /^[A-Z]{3}$/.test(String(d.currency || '').toUpperCase());
    warn.style.display = isoOk ? 'none' : '';
    warn.innerHTML = '<i class="fa fa-triangle-exclamation"></i> Online payments need a 3-letter currency code (e.g. <b>LKR</b> or <b>USD</b>). Set it in <a href="#" data-ecom-sec="checkout">Checkout &amp; shipping</a> first.';

    s.gateways = d.gateways || [];
    s.gwFilter = s.gwFilter || 'all';
    s.gwQuery = s.gwQuery || '';
    renderGateways();
  }

  const GW_GROUPS = [['global', 'International', 'fa fa-globe'], ['local', 'Sri Lanka', 'fa fa-location-dot'], ['bank', 'Bank IPG', 'fa fa-building-columns']];
  const gwLive = g => g.is_enabled && g.configured;

  const GW_BTN = { edit: '<i class="fa fa-pen"></i> Edit', setup: '<i class="fa fa-plug"></i> Set up', close: '<i class="fa fa-chevron-up"></i> Close' };

  // Opens one gateway's panel (closing any other) without re-rendering, so the height animates.
  function setGwOpen(key) {
    s.gwOpenKey = key;
    document.querySelectorAll('#ecom-pay-gateways [data-gw]').forEach(el => {
      const open = el.dataset.gw === key;
      if (el.classList.contains('open') === open) return;
      const g = s.gateways.find(x => x.key === el.dataset.gw);
      el.classList.toggle('open', open);
      const btn = el.querySelector('[data-gw-open]');
      btn.innerHTML = open ? GW_BTN.close : (g.configured ? GW_BTN.edit : GW_BTN.setup);
      if (!g.configured) { btn.classList.toggle('po-btn-primary', !open); btn.classList.toggle('po-btn-outline', open); }
      if (open) {
        setTimeout(() => el.scrollIntoView({ block: 'nearest', behavior: 'smooth' }), 260);
      } else {
        // Closing throws away unsaved edits so the panel opens clean next time.
        el.querySelectorAll('[data-gw-field]').forEach(i => { i.value = i.defaultValue; i.classList.remove('ecom-gw-err'); });
        el.querySelectorAll('[data-gw-mode] button').forEach(b => b.classList.toggle('on', b.dataset.init === '1'));
        const a = el.querySelector('[data-gw-alert]'); if (a) a.style.display = 'none';
      }
    });
  }

  function gwRow(g) {
    const open = s.gwOpenKey === g.key;
    const test = g.has_sandbox && g.is_sandbox;
    // Right side of the row: one clear action. Not set up -> "Set up"; set up -> On/Off switch (saves at once) + Edit.
    const action = g.configured
      ? `${gwLive(g) && test ? '<span class="ecom-gw-pill test" title="Test mode - no real money is charged"><i class="fa fa-flask"></i> Test mode</span>' : ''}
         <label class="ecom-gw-onoff" title="${g.is_enabled ? 'Showing at checkout - click to turn off' : 'Hidden from checkout - click to turn on'}">
           <span class="ecom-switch"><input type="checkbox" data-gw-quick ${g.is_enabled ? 'checked' : ''}><span></span></span>
           <span class="ecom-gw-onoff-txt">${g.is_enabled ? 'On' : 'Off'}</span>
         </label>
         <button type="button" class="po-btn-outline ecom-gw-btn" data-gw-open>${open ? GW_BTN.close : GW_BTN.edit}</button>`
      : `<button type="button" class="${open ? 'po-btn-outline' : 'po-btn-primary'} ecom-gw-btn" data-gw-open>${open ? GW_BTN.close : GW_BTN.setup}</button>`;

    const fields = g.fields.map(f => `
      <div class="po-field${f.multiline ? ' full' : ''}">
        <label class="po-field-label">${esc(f.label)}${f.secret && f.is_set ? ` <span class="ecom-gw-saved"><i class="fa fa-lock"></i> saved ${esc(f.hint)}</span>` : ''}</label>
        ${f.multiline
          ? `<textarea class="po-field-input ecom-gw-key" data-gw-field="${esc(f.key)}" data-gw-secret="${f.secret ? 1 : ''}" rows="4" spellcheck="false" autocomplete="off"
              placeholder="${esc(f.secret && f.is_set ? 'Leave blank to keep the saved key' : (f.placeholder || ''))}">${f.secret ? '' : esc(f.value || '')}</textarea>`
          : `<input type="${f.secret ? 'password' : 'text'}" class="po-field-input" data-gw-field="${esc(f.key)}" autocomplete="off" spellcheck="false"
              value="${f.secret ? '' : esc(f.value || '')}" placeholder="${esc(f.secret && f.is_set ? 'Leave blank to keep the saved value' : (f.placeholder || ''))}">`}
      </div>`).join('');

    let n = 0;
    const step = (title, body) => `<div class="ecom-gw-step"><span class="ecom-gw-num">${++n}</span><div class="ecom-gw-step-body"><h5>${title}</h5>${body}</div></div>`;
    // Always rendered; .ecom-gw-collapse animates it open and shut (see setGwOpen).
    const panel = `
      <div class="ecom-gw-collapse"><div class="ecom-gw-collapse-in">
      <div class="ecom-gw-panel">
        ${g.help ? step(`Get your keys from ${esc(g.name)}`, `
          <p>${esc(g.help.text)}</p>
          <button type="button" class="po-btn-outline ecom-gw-btn" data-gw-help><i class="fa fa-arrow-up-right-from-square"></i> Open ${esc(g.name)}</button>`) : ''}
        ${step(g.configured ? 'Your keys' : 'Paste your keys here', `<div class="ecom-grid2">${fields}</div>`)}
        ${g.notify_url ? step(`Copy this ${esc((g.notify_label || 'Callback URL').toLowerCase())} into ${esc(g.name)}`, `
          <p>${esc(g.name)} uses it to tell your store when a payment is complete.</p>
          <div class="ecom-gw-copy"><input type="text" class="po-field-input" readonly value="${esc(g.notify_url)}"><button type="button" class="po-btn-outline" data-gw-copy><i class="fa fa-copy"></i> Copy</button></div>`) : ''}
        ${g.has_sandbox ? step('Choose a mode', `
          <div class="ecom-gw-mode" data-gw-mode>
            <button type="button" data-v="1" data-init="${g.is_sandbox ? 1 : 0}" class="${g.is_sandbox ? 'on' : ''}"><i class="fa fa-flask"></i> Test mode<small>Try checkout with test cards - no real money</small></button>
            <button type="button" data-v="0" data-init="${g.is_sandbox ? 0 : 1}" class="${g.is_sandbox ? '' : 'on'}"><i class="fa fa-bolt"></i> Live<small>Customers are really charged</small></button>
          </div>`) : ''}
        <div class="ecom-gw-foot">
          <span class="svc-form-alert" data-gw-alert style="display:none"></span>
          <button type="button" class="po-btn-ghost" data-gw-cancel>Cancel</button>
          <button type="button" class="po-btn-primary" data-gw-save>${g.configured
            ? '<i class="fa fa-floppy-disk"></i> Save changes'
            : `<i class="fa fa-check"></i> Connect ${esc(g.name)}`}</button>
        </div>
      </div>
      </div></div>`;

    return `
      <div class="ecom-gw${open ? ' open' : ''}${gwLive(g) ? ' live' : ''}" data-gw="${esc(g.key)}">
        <div class="ecom-gw-head" data-gw-head>
          <div class="ecom-gw-logo ${esc(g.key)}"><i class="${esc(g.icon || 'fa fa-credit-card')}"></i></div>
          <div class="ecom-gw-title">
            <div class="ecom-gw-name"><b>${esc(g.name)}</b>${gwLive(g)
              ? '<span class="ecom-gw-pill ok"><i class="fa fa-circle-check"></i> Taking payments</span>'
              : (g.configured ? '<span class="ecom-gw-pill off">Turned off</span>' : '')}</div>
            <p>${esc(g.description)}</p>
          </div>
          <div class="ecom-gw-actions">${action}</div>
        </div>
        ${panel}
      </div>`;
  }

  function renderGateways() {
    const box = $('#ecom-pay-gateways');
    const all = s.gateways;
    const live = all.filter(gwLive);
    const shown = all.filter(g => {
      if (s.gwFilter === 'active' && !g.configured) return false;
      return ['all', 'active'].includes(s.gwFilter) || (g.group || 'global') === s.gwFilter;
    });

    const summary = live.length
      ? `<div class="ecom-gw-sum ok">
           <i class="fa fa-circle-check"></i>
           <div><b>Customers can pay online with ${live.map(g => esc(g.name)).join(', ')}</b>
           <p>${live.some(g => g.has_sandbox && g.is_sandbox) ? '<i class="fa fa-flask"></i> Some gateways are still in test mode - switch them to Live when you are ready to take real payments.' : 'Turn a gateway on or off with its switch. Set up more below.'}</p></div>
         </div>`
      : `<div class="ecom-gw-sum">
           <i class="fa fa-credit-card"></i>
           <div><b>Accept card payments on your store</b>
           <p>Pick a payment gateway you have an account with and click <b>Set up</b>. It takes about 2 minutes. Customers can still pay offline (cash on delivery, bank transfer) until then.</p></div>
         </div>`;

    const counts = { all: all.length, active: all.filter(g => g.configured).length };
    GW_GROUPS.forEach(([k]) => { counts[k] = all.filter(g => (g.group || 'global') === k).length; });
    const chips = [['all', 'All', ''], ['active', 'Set up', 'fa fa-plug-circle-check'], ...GW_GROUPS]
      .filter(([k]) => k === 'all' || counts[k])
      .map(([k, label, icon]) => `<button type="button" class="ecom-gw-chip${s.gwFilter === k ? ' on' : ''}" data-gw-filter="${k}">${icon ? `<i class="${icon}"></i> ` : ''}${label} <span>${counts[k]}</span></button>`).join('');

    // Group headings only on the "All" list; a filtered list is short enough without them.
    const list = !shown.length
      ? '<div class="ecom-empty">No gateway is set up yet. Pick one from All.</div>'
      : s.gwFilter === 'all'
        ? GW_GROUPS.map(([k, title]) => {
            const rows = shown.filter(g => (g.group || 'global') === k);
            return rows.length ? `<div data-gw-grp><div class="ecom-gw-group">${esc(title)}</div>${rows.map(gwRow).join('')}</div>` : '';
          }).join('')
        : shown.map(gwRow).join('');

    box.innerHTML = `
      ${summary}
      <div class="ecom-gw-bar">
        <div class="ecom-gw-chips">${chips}</div>
        <div class="ecom-gw-search"><i class="fa fa-magnifying-glass"></i><input type="search" id="ecom-gw-q" placeholder="Search gateways" value="${esc(s.gwQuery)}"></div>
      </div>
      <div class="ecom-gw-list">${list}<div class="ecom-empty" data-gw-nomatch style="display:none">No payment gateway matches your search.</div></div>`;

    box.querySelectorAll('[data-gw-filter]').forEach(b => b.addEventListener('click', () => { s.gwFilter = b.dataset.gwFilter; renderGateways(); }));
    // Search hides rows in place (no re-render), so keys typed into an open panel are kept.
    const applySearch = () => {
      const q = s.gwQuery.trim().toLowerCase();
      let any = false;
      box.querySelectorAll('[data-gw]').forEach(el => {
        const g = all.find(x => x.key === el.dataset.gw);
        const hit = !q || `${g.name} ${g.description}`.toLowerCase().includes(q);
        el.style.display = hit ? '' : 'none';
        any = any || hit;
      });
      box.querySelectorAll('[data-gw-grp]').forEach(grp => {
        grp.style.display = [...grp.querySelectorAll('[data-gw]')].some(el => el.style.display !== 'none') ? '' : 'none';
      });
      box.querySelector('[data-gw-nomatch]').style.display = any || !shown.length ? 'none' : '';
    };
    $('#ecom-gw-q').addEventListener('input', e => { s.gwQuery = e.target.value; applySearch(); });
    applySearch();

    box.querySelectorAll('[data-gw]').forEach(el => {
      const key = el.dataset.gw;
      const g = all.find(x => x.key === key);
      const toggleOpen = () => setGwOpen(s.gwOpenKey === key ? null : key);
      el.querySelector('[data-gw-open]').addEventListener('click', toggleOpen);
      el.querySelector('[data-gw-head]').addEventListener('click', e => { if (!e.target.closest('.ecom-gw-actions')) toggleOpen(); });
      el.querySelector('[data-gw-quick]')?.addEventListener('change', e => quickToggleGateway(g, e.target));
      el.querySelector('[data-gw-cancel]').addEventListener('click', () => setGwOpen(null));
      el.querySelector('[data-gw-save]')?.addEventListener('click', () => saveGateway(el, g));
      el.querySelector('[data-gw-help]')?.addEventListener('click', () => window.electronAPI.openExternal(g.help.url));
      el.querySelector('[data-gw-copy]')?.addEventListener('click', async () => {
        try { await copyToClipboard(g.notify_url); toast(`${g.notify_label || 'Callback URL'} copied`, 'success'); }
        catch { toast('Could not copy - select the URL and copy it', 'error'); }
      });
      el.querySelectorAll('[data-gw-mode] button').forEach(b => b.addEventListener('click', () => {
        el.querySelectorAll('[data-gw-mode] button').forEach(x => x.classList.toggle('on', x === b));
      }));
    });
  }

  // The row switch saves straight away: only set-up gateways have one, so no keys are needed.
  async function quickToggleGateway(g, input) {
    input.disabled = true;
    const res = await API.ecomGatewayUpdate(g.key, { is_enabled: input.checked });
    if (res.status !== 200) {
      input.checked = !input.checked;
      input.disabled = false;
      toast(errMsg(res, 'Could not update the gateway.'), 'error');
      return;
    }
    toast(`${g.name} ${input.checked ? 'is now showing at checkout' : 'is turned off'}`, 'success');
    await loadGateways();
  }

  async function saveGateway(card, g) {
    const alertBox = card.querySelector('[data-gw-alert]');
    const show = msg => { alertBox.textContent = msg; alertBox.style.display = msg ? '' : 'none'; alertBox.style.color = '#ef4444'; };
    // A new connection is switched on as it is saved; editing keeps the current on/off state.
    const body = { is_enabled: g.configured ? g.is_enabled : true };
    const mode = card.querySelector('[data-gw-mode] button.on');
    if (mode) body.is_sandbox = mode.dataset.v === '1';
    let missing = false;
    card.querySelectorAll('[data-gw-field]').forEach(inp => {
      const v = inp.value.trim();
      const secret = inp.type === 'password' || inp.dataset.gwSecret === '1';
      const f = g.fields.find(x => x.key === inp.dataset.gwField);
      inp.classList.toggle('ecom-gw-err', !v && !(secret && f?.is_set));
      if (!v && !(secret && f?.is_set)) missing = true;
      if (!secret || v) body[inp.dataset.gwField] = v;
    });
    if (missing) { show('Fill in the highlighted fields.'); return; }
    const btn = card.querySelector('[data-gw-save]');
    btn.disabled = true;
    const res = await API.ecomGatewayUpdate(g.key, body);
    btn.disabled = false;
    if (res.status !== 200) { show(errMsg(res, 'Save failed.')); return; }
    s.gwOpenKey = null;
    toast(g.configured ? `${g.name} saved` : `${g.name} connected - customers can now pay with it`, 'success');
    await loadGateways();
  }

  async function saveOfflinePayments() {
    const body = {
      cod_enabled:           $('#ecom-pay-cod').checked,
      bank_transfer_enabled: $('#ecom-pay-bank').checked,
      bank_transfer_details: RichText.isEmpty($('#ecom-pay-bank-details')) ? null : strOrNull('#ecom-pay-bank-details'),
    };
    if (body.bank_transfer_enabled && !body.bank_transfer_details) { alertEl('#ecom-pay-offline-alert', 'Add your bank account details so customers know where to pay.'); return; }
    const btn = $('#ecom-pay-offline-save');
    if (btn.disabled) return;
    const idle = '<i class="fa fa-floppy-disk"></i> Save offline payments';
    clearTimeout(btn._savedT);
    btn.classList.remove('ecom-btn-saved');
    alertEl('#ecom-pay-offline-alert', '');
    btn.disabled = true;
    btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Saving...';
    const res = await API.ecomStoreUpdate(body);
    if (res.status !== 200) {
      btn.disabled = false;
      btn.innerHTML = idle;
      alertEl('#ecom-pay-offline-alert', errMsg(res, 'Save failed.'));
      return;
    }
    applyStore(res.body.data);
    // Success: green "Saved" state on the button instead of an alert box
    void btn.offsetWidth; // restart the animation on back-to-back saves
    btn.classList.add('ecom-btn-saved');
    btn.innerHTML = '<i class="fa fa-check ecom-saved-ic"></i> Saved';
    btn._savedT = setTimeout(() => {
      btn.classList.remove('ecom-btn-saved');
      btn.innerHTML = idle;
      btn.disabled = false;
    }, 1800);
  }

  // ═══════════════════════════ LISTENERS ═══════════════════════════════════
  function wire() {
    $$('[data-ecomview]').forEach(b => b.addEventListener('click', () => switchView(b.dataset.ecomview)));

    // Ribbon
    $('#rb-ecom-dashboard')?.addEventListener('click',      () => open('dashboard'));
    $('#rb-ecom-orders')?.addEventListener('click',         () => { s.ordStatus = ''; s.ordPage = 1; open('orders'); });
    $('#rb-ecom-orders-pending')?.addEventListener('click', () => { s.ordStatus = 'pending'; s.ordPage = 1; open('orders'); });
    $('#rb-ecom-orders-shipped')?.addEventListener('click', () => { s.ordStatus = 'shipped'; s.ordPage = 1; open('orders'); });
    $('#rb-ecom-messages')?.addEventListener('click',       () => openMessages());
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
    RichText.mount($('#ecom-pay-bank-details'), { max: 2000 });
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
        `<span class="ecom-pg-tools">
           ${aiBtn('page', `data-title="${esc(label.textContent.trim())}"`)}
           <button type="button" class="po-btn-ghost ecom-pg-sample" data-pg-sample="${k}" title="Write a starter page from your store details. You can change any of it.">
             <i class="fa fa-file-lines"></i> Fill with sample
           </button>
         </span>`);
    });
    // "Write with AI" panels: Esc closes the panel, not the window (capture runs first).
    document.addEventListener('keydown', onAiKey, true);
    // Website Design popups (section / item): Esc closes the top one.
    document.addEventListener('keydown', e => { if (designOpen()) onPopKey(e); }, true);
    $('#ecom-setup-content')?.addEventListener('click', e => {
      if (onAiClick(e)) return;
      const b = e.target.closest('[data-pg-sample]');
      if (b) fillPageSample(b.dataset.pgSample);
      if (e.target.closest('#ecom-pg-add')) addOwnPage();
      const del = e.target.closest('[data-op-del]');
      if (del) removeOwnPage(del);
      if (e.target.closest('#ecom-cf-add')) addCheckoutField();
      const cfMove = e.target.closest('[data-cf-move]');
      if (cfMove) moveCheckoutField(cfMove);
      const cfDel = e.target.closest('[data-cf-del]');
      if (cfDel) removeCheckoutField(cfDel);
    });
    $('#ecom-setup-content')?.addEventListener('change', e => {
      if (e.target.classList.contains('ecom-cf-type')) { syncCfRow(e.target.closest('.ecom-cf')); syncSetupNote(); }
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
      const view = e.target.closest('[data-dview]');
      if (view) designView(view.dataset.dview);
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
    // Custom template: "Use on website" switch, and its report / export window
    bld?.addEventListener('change', e => {
      if (e.target.matches('[data-ctpl-active]')) setCtplActive(e.target);
      else if (e.target.matches('[data-ctpl-extra]')) setCtplExtra(e.target);
    });
    const ctplWin = $('#ecom-ctpl-modal');
    ctplWin?.addEventListener('click', onCtplWinClick);
    ctplWin?.addEventListener('dblclick', e => { if (e.target.closest('[data-ctpl-src]')) $('#ecom-ctpl-foot [data-ctpl-win="export"]')?.click(); });
    ctplWin?.addEventListener('keydown', e => {
      const src = e.target.closest?.('[data-ctpl-src]');
      if (src && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); pickExportSource(src); }
    });
    ctplWin?.addEventListener('mousedown', e => { if (e.target === ctplWin) ctplClose(); });
    $('#ecom-ctpl-close')?.addEventListener('click', ctplClose);
    // Double-clicking a popup's title bar: smooth full screen (instead of app.js's instant one)
    bld?.addEventListener('dblclick', e => {
      const bar = e.target.closest('.ecom-pop .mac-titlebar');
      if (!bar || e.target.closest('button, label')) return;
      e.stopPropagation();
      popToggleZoom(bar.closest('.mac-window'));
    });
    bld?.addEventListener('keydown', e => {
      if ((e.key === 'Enter' || e.key === ' ') && e.target.matches('[data-preset],[data-look],[data-variant],[data-goto],[data-blk-toggle],[data-li-toggle]')) { e.preventDefault(); onBuilderClick(e); }
    });
    bld?.addEventListener('input', e => {
      if (e.target.id === 'ecom-tpl-color') setTplColor(e.target.value);
      if (e.target.matches('[data-blk-f],[data-blk-item]')) setBlockField(e.target);
      // Rich text editor (About us text): its hidden textarea holds the HTML.
      const rte = e.target.closest('.bp-rte');
      if (rte && rte.previousElementSibling?.matches('textarea[data-blk-f]')) setBlockField(rte.previousElementSibling);
      if (e.target.matches('[data-chat-f],[data-chat-qi]')) setChatField(e.target);
      if (e.target.matches('[data-chat-color]')) setChatColor(e.target);
      // Contact page: text boxes update as you type (dropdowns and switches on change, below)
      if (e.target.matches('[data-ct-f],[data-ct-br]') || (e.target.matches('[data-ct-fl]') && !e.target.matches('select,[type=checkbox]'))) setContactField(e.target);
    });
    bld?.addEventListener('change', e => {
      const on = e.target.closest('[data-blk-on]');
      if (on) { const i = Number(on.dataset.blkOn); setDraft(d => { if (d.sections[i]) d.sections[i].on = on.checked; }); }
      const cb = e.target.closest('[data-chat-b]');
      if (cb) setDraft(d => { d.chatbot[cb.dataset.chatB] = cb.checked; });
      const ctb = e.target.closest('[data-ct-b]');
      if (ctb) setDraft(d => { d.contact_page[ctb.dataset.ctB] = ctb.checked; });
      if (e.target.matches('select[data-ct-fl],[type=checkbox][data-ct-fl]')) setContactField(e.target);
      // "Same as brand colour" / "Automatic": no colour of its own; unticked = the picker's colour.
      const auto = e.target.closest('[data-chat-auto]');
      if (auto) {
        const k = auto.dataset.chatAuto;
        const pick = $(`#ecom-bld-main [data-chat-color="${k}"]`);
        setDraft(d => { d.chatbot[k] = auto.checked ? null : (pick?.value || null); });
      }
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
    $('#ecom-see-messages')?.addEventListener('click', e => { e.preventDefault(); openMessages(); });

    // Contact messages: bell, inbox list, filters, detail actions
    $('#ecom-bell')?.addEventListener('click', () => { if (s.unread) { s.msgStatus = 'unread'; s.msgPage = 1; } openMessages(); });
    $('#ecom-msg-search')?.addEventListener('input', debounce(e => { s.msgQ = e.target.value.trim(); s.msgPage = 1; loadMessages(); }));
    $$('#ecom-msg-chips .ecom-chip').forEach(c => c.addEventListener('click', () => { s.msgStatus = c.dataset.mstatus; s.msgPage = 1; loadMessages(); }));
    $('#ecom-msg-readall')?.addEventListener('click', readAllMessages);
    $('#ecom-msg-design')?.addEventListener('click', () => openDesign('contact'));
    $('#ecom-msg-items')?.addEventListener('click', e => {
      const row = e.target.closest('[data-mid]');
      if (!row) return;
      const m = s.msgs.find(x => x.id === Number(row.dataset.mid));
      if (m) showMessage(m);
    });
    $('#ecom-msg-detail')?.addEventListener('click', onMessageDetailClick);
    // New messages: check every minute while the app is open (badge, bell, ribbon), and when the window comes back.
    setInterval(pollUnread, 60000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) pollUnread(); });

    // Orders
    $('#ecom-ord-search')?.addEventListener('input', debounce(e => { s.ordQ = e.target.value.trim(); s.ordPage = 1; loadOrders(); }));
    $$('#ecom-ord-chips .ecom-chip').forEach(c => c.addEventListener('click', () => { s.ordStatus = c.dataset.status; s.ordPage = 1; loadOrders(); }));
    $('#ecom-om-close')?.addEventListener('click',  closeOrder);
    $('#ecom-om-cancel')?.addEventListener('click', closeOrder);
    $('#ecom-om-save')?.addEventListener('click',   saveOrder);
    wireOrderWindow();
    $('#ecom-order-modal')?.addEventListener('click', e => { if (e.target.id === 'ecom-order-modal') closeOrder(); });
    document.addEventListener('keydown', e => {
      if (e.key === 'Escape' && macIsOpen('#ecom-order-modal')) { e.preventDefault(); closeOrder(); }
    });
    // Sliding tab highlight: re-place without animating when the panel is shown or resized
    if (window.ResizeObserver && $('#ecom-subnav-track')) {
      // Watch each tab too: the pending badge appearing widens "Web Orders" and shifts the tabs after it
      const ro = new ResizeObserver(() => moveSubnavPill(true));
      ro.observe($('#ecom-subnav-track').parentElement);
      $$('#ecom-subnav-track .fin-subnav-btn').forEach(b => ro.observe(b));
    }

    // Online products
    $('#ecom-lst-search')?.addEventListener('input', debounce(e => { s.lstQ = e.target.value.trim(); loadListings(); }));
    $('#ecom-lst-state')?.addEventListener('change', e => { s.lstState = e.target.value; loadListings(); });
    $('#ecom-lst-cat')?.addEventListener('change',   e => { s.lstCat = e.target.value; loadListings(); });
    $('#ecom-lst-all')?.addEventListener('change',   e => selectAllListings(e.target.checked));
    $('#ecom-lst-bulk-clear')?.addEventListener('click', () => selectAllListings(false));
    $('#ecom-lst-bulk')?.addEventListener('click', e => {
      const b = e.target.closest('[data-bulk]');
      if (b) runBulk(b.dataset.bulk, b);
    });
    $('#ecom-add-cat')?.addEventListener('change',   loadCandidates);
    $('#ecom-lst-add')?.addEventListener('click', openAdd);
    const closeLst = () => macHide($('#ecom-lst-modal'));
    $('#ecom-lm-close')?.addEventListener('click',  closeLst);
    $('#ecom-lm-cancel')?.addEventListener('click', closeLst);
    $('#ecom-lm-save')?.addEventListener('click',   saveListing);
    $('#ecom-lst-modal')?.addEventListener('click', e => { if (e.target.id === 'ecom-lst-modal') closeLst(); });

    $('#ecom-lm-vars-all')?.addEventListener('change', e => {
      if (!s.lmVars) return;
      s.lmVars = e.target.checked ? new Set(s.lmVarList.map(v => v.id)) : new Set();
      renderLmVars();
    });

    // Add products picker
    const closeAdd = () => macHide($('#ecom-add-modal'));
    $('#ecom-add-search')?.addEventListener('input', debounce(loadCandidates));
    $('#ecom-add-all')?.addEventListener('change', e => {
      s.candidates.forEach(p => pickAll(p, e.target.checked));
      renderCandidates();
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
    $('#ecom-s-town')?.addEventListener('input', syncTownFee);
    $('#ecom-s-logo-up')?.addEventListener('click',    () => uploadImage('logo'));
    $('#ecom-s-banner-up')?.addEventListener('click',  () => uploadImage('banner'));
    $('#ecom-s-logo-clear')?.addEventListener('click',   () => setImage('logo', null));
    $('#ecom-s-banner-clear')?.addEventListener('click', () => setImage('banner', null));
  }

  wire();

  return { view: () => s.view, switchView, open, openOrder, openSetup, openDesign, openMessages };
})();

window.Ecom           = Ecom;
window.switchEcomView = Ecom.switchView;
