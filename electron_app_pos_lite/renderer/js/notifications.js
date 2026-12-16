'use strict';

// Notification bell for POS Lite - owner sessions only. js/navbar.js puts an
// empty #nf-wrap in the top bar and loads this file (and css/notifications.css)
// once it knows the session is not a cashier, then calls ZbNotifications.init().
//
// Same server as the full desktop app's bell (PosNotificationApiController), but
// only the alert types Lite has screens for (TYPES). The bell:
//   • badge with the unread count, refreshed every 60s
//   • dropdown with the 5 newest, Mark all read / Clear all / See all
//   • full window with All / Unread / Read, per-row read toggle + dismiss,
//     and the large-sale threshold setting
//   • clicking an alert opens its screen. Sales and Stock live on the dashboard,
//     so from another screen we go there first and finish the jump on load
//     (PENDING_KEY in sessionStorage); stock alerts open a product on products.html.
(function () {
  if (window.ZbNotifications) return;

  const TYPES = [
    'stock_out', 'stock_low',
    'sale_large', 'credit_sale_overdue',
    'cheque_overdue', 'purchase_order_overdue', 'purchase_order_received',
    'payment_succeeded', 'payment_failed', 'subscription_renewal_upcoming',
  ];

  const ICONS = {
    stock_out: { icon: 'fa-box', cls: 'danger' },
    stock_low: { icon: 'fa-box', cls: 'warning' },
    sale_large: { icon: 'fa-sack-dollar', cls: 'info' },
    credit_sale_overdue: { icon: 'fa-hand-holding-dollar', cls: 'danger' },
    cheque_overdue: { icon: 'fa-money-check-dollar', cls: 'danger' },
    purchase_order_overdue: { icon: 'fa-truck-fast', cls: 'warning' },
    purchase_order_received: { icon: 'fa-circle-check', cls: 'success' },
    payment_succeeded: { icon: 'fa-circle-check', cls: 'success' },
    payment_failed: { icon: 'fa-triangle-exclamation', cls: 'danger' },
    subscription_renewal_upcoming: { icon: 'fa-calendar-days', cls: 'warning' },
  };

  const POLL_MS = 60000;
  const FRESH_MS = 20000;              // a screen opened within this of the last check reuses its count
  const CACHE_KEY = 'zb-notif-unread'; // { count, at } - survives moving between screens
  const PENDING_KEY = 'zb-notif-pending';

  const st = { list: [], unread: 0, filter: 'all', confirming: false, host: null, menuCount: null, closeMenu: null };
  const $ = (id) => document.getElementById(id);

  function esc(s) {
    return (s ?? '').toString().replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  }

  function timeAgo(str) {
    if (!str) return '';
    const then = new Date(String(str).replace(' ', 'T'));
    if (isNaN(then.getTime())) return '';
    const mins = Math.floor((Date.now() - then.getTime()) / 60000);
    if (mins < 1) return t('just now');
    if (mins < 60) return t('{n}m ago', { n: mins });
    const hrs = Math.floor(mins / 60);
    if (hrs < 24) return t('{n}h ago', { n: hrs });
    return t('{n}d ago', { n: Math.floor(hrs / 24) });
  }

  // ── Badge ───────────────────────────────────────────────────────────────
  function applyBadge() {
    const text = st.unread > 99 ? '99+' : String(st.unread);
    const badge = $('nf-badge');
    if (badge) { badge.textContent = text; badge.hidden = st.unread <= 0; }
    $('nf-btn')?.classList.toggle('has-unread', st.unread > 0);
    $('nf-btn')?.setAttribute('aria-label', st.unread > 0 ? t('Notifications ({n} unread)', { n: st.unread }) : t('Notifications'));
    if (st.menuCount) { st.menuCount.textContent = text; st.menuCount.hidden = st.unread <= 0; }
    const tab = $('nf-unread-count');
    if (tab) tab.textContent = String(st.unread);
  }

  function setUnread(n) {
    st.unread = Math.max(0, Number(n) || 0);
    try { sessionStorage.setItem(CACHE_KEY, JSON.stringify({ count: st.unread, at: Date.now() })); } catch (_) {}
    applyBadge();
  }

  async function refreshBadge() {
    try {
      const res = await API.notifications({ limit: 1, types: TYPES });
      if (res.status === 200) setUnread(res.body?.unread_count ?? 0);
    } catch (_) { /* offline - keep the last count */ }
  }

  // ── Rows ────────────────────────────────────────────────────────────────
  function rowHtml(n, full) {
    const meta = ICONS[n.type] || { icon: 'fa-bell', cls: 'info' };
    const toggle = full
      ? `<button class="nf-row-btn" type="button" data-nf-toggle="${n.id}" title="${esc(n.read ? t('Mark as unread') : t('Mark as read'))}" aria-label="${esc(n.read ? t('Mark as unread') : t('Mark as read'))}">
           <i class="fa-solid ${n.read ? 'fa-envelope-open' : 'fa-envelope'}"></i>
         </button>`
      : (n.read ? '' : '<span class="nf-dot" aria-hidden="true"></span>');
    return `
      <div class="nf-row${n.read ? '' : ' unread'}" data-nf-id="${n.id}" role="button" tabindex="0">
        <span class="nf-icon ${meta.cls}"><i class="fa-solid ${meta.icon}"></i></span>
        <span class="nf-body">
          <span class="nf-title">${esc(n.title)}</span>
          <span class="nf-msg">${esc(n.message)}</span>
          <span class="nf-time">${esc(timeAgo(n.created_at))}</span>
        </span>
        <span class="nf-row-actions">
          ${toggle}
          <button class="nf-row-btn" type="button" data-nf-dismiss="${n.id}" title="${esc(t('Dismiss'))}" aria-label="${esc(t('Dismiss'))}"><i class="fa-solid fa-xmark"></i></button>
        </span>
      </div>`;
  }

  function bindRows(container, items, onChanged) {
    container.querySelectorAll('[data-nf-id]').forEach((row) => {
      const go = () => openFromRow(Number(row.dataset.nfId), items);
      row.addEventListener('click', (e) => { if (!e.target.closest('[data-nf-toggle], [data-nf-dismiss]')) go(); });
      row.addEventListener('keydown', (e) => {
        if ((e.key === 'Enter' || e.key === ' ') && e.target === row) { e.preventDefault(); go(); }
      });
    });
    container.querySelectorAll('[data-nf-toggle]').forEach((btn) => {
      btn.addEventListener('click', async (e) => {
        e.stopPropagation();
        const id = Number(btn.dataset.nfToggle);
        const n = items.find((x) => x.id === id);
        btn.disabled = true;
        await (n?.read ? API.notificationMarkUnread(id) : API.notificationMarkRead(id)).catch(() => {});
        onChanged();
      });
    });
    container.querySelectorAll('[data-nf-dismiss]').forEach((btn) => {
      btn.addEventListener('click', async (e) => {
        e.stopPropagation();
        btn.disabled = true;
        btn.closest('.nf-row')?.classList.add('leaving');
        await API.notificationDelete(Number(btn.dataset.nfDismiss)).catch(() => {});
        onChanged();
      });
    });
  }

  function emptyHtml(text, icon = 'fa-bell-slash') {
    return `<div class="nf-empty"><i class="fa-solid ${icon}"></i><span>${esc(text)}</span></div>`;
  }
  const loadingHtml = () => `<div class="nf-empty"><i class="fa-solid fa-spinner fa-spin"></i></div>`;

  // ── Dropdown ────────────────────────────────────────────────────────────
  // The window can be opened from the profile menu before init() has built the bell
  function isOpen() { return !!st.host && st.host.classList.contains('open'); }

  function setOpen(open) {
    if (!st.host) return;
    st.host.classList.toggle('open', open);
    $('nf-btn').setAttribute('aria-expanded', String(open));
    if (open) loadDropdown();
  }

  async function loadDropdown() {
    const list = $('nf-list');
    if (!st.list.length) list.innerHTML = loadingHtml();
    let res;
    try { res = await API.notifications({ limit: 5, types: TYPES }); } catch (_) { res = { status: 0 }; }
    if (res.status !== 200) {
      list.innerHTML = emptyHtml(t('Could not load notifications.'), 'fa-triangle-exclamation');
      return;
    }
    st.list = res.body?.data ?? [];
    setUnread(res.body?.unread_count ?? 0);
    renderDropdown();
  }

  function renderDropdown() {
    const list = $('nf-list');
    $('nf-mark-all').disabled = st.unread <= 0;
    $('nf-clear-all').disabled = !st.list.length;
    if (!st.list.length) {
      list.innerHTML = emptyHtml(t("You're all caught up"), 'fa-circle-check');
      return;
    }
    list.innerHTML = st.list.map((n) => rowHtml(n, false)).join('');
    bindRows(list, st.list, refreshAll);
  }

  // Something changed - reload whatever is on screen.
  function refreshAll() {
    if (isOpen()) loadDropdown(); else refreshBadge();
    if ($('nf-win')) loadWindowList();
  }

  async function markAllRead(btn) {
    if (btn) btn.disabled = true;
    await API.notificationsMarkAllRead(TYPES).catch(() => {});
    setUnread(0);
    refreshAll();
  }

  async function clearAll() {
    if (st.confirming) return;
    st.confirming = true;
    const ok = await zeebrooConfirm(
      t('This removes every notification here. Alerts for things that are still true (like low stock) come back the next time they refresh.'),
      { title: t('Clear all notifications?'), okText: t('Clear all'), tone: 'danger' },
    );
    st.confirming = false;
    if (!ok) return;
    await API.notificationsClearAll(TYPES).catch(() => {});
    st.list = [];
    setUnread(0);
    refreshAll();
  }

  // ── Full window ─────────────────────────────────────────────────────────
  function openWindow() {
    if ($('nf-win')) return;
    setOpen(false);
    st.closeMenu?.();
    st.filter = 'all';

    const returnFocusTo = document.activeElement;
    const el = document.createElement('div');
    el.className = 'bm-backdrop';
    el.id = 'nf-win';
    el.setAttribute('role', 'dialog');
    el.setAttribute('aria-modal', 'true');
    el.setAttribute('aria-labelledby', 'nf-win-title');
    el.innerHTML = `
      <div class="bm-card nf-card">
        <div class="bm-head">
          <span class="bm-head-icon"><i class="fa-solid fa-bell"></i></span>
          <div class="bm-head-text">
            <h2 id="nf-win-title">${t('Notifications')}</h2>
            <p>${t('Stock, sales, purchasing and billing alerts.')}</p>
          </div>
          <button class="nf-gear" id="nf-gear" type="button" title="${esc(t('Notification settings'))}" aria-label="${esc(t('Notification settings'))}" aria-expanded="false"><i class="fa-solid fa-gear"></i></button>
          <button class="bm-close" type="button" aria-label="${esc(t('Close'))}"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div class="bm-body">
          <div class="nf-settings" id="nf-settings" hidden>
            <label class="nf-set-label" for="nf-large-sale">${t('Large sale alert')}</label>
            <div class="nf-set-row">
              <input type="number" id="nf-large-sale" class="nf-set-input" min="0" step="0.01" placeholder="${esc(t('e.g. 10000'))}">
              <button class="bm-btn bm-btn-primary" id="nf-set-save" type="button">${t('Save')}</button>
              <span class="nf-set-status" id="nf-set-status" aria-live="polite"></span>
            </div>
            <p class="nf-set-hint">${t('Get an alert when a completed sale is this amount or more. Leave it blank to turn it off.')}</p>
          </div>
          <div class="nf-win-bar">
            <div class="pm-tabs nf-tabs" role="tablist">
              <button class="pm-tab active" type="button" role="tab" data-nf-filter="all">${t('All')}</button>
              <button class="pm-tab" type="button" role="tab" data-nf-filter="unread">${t('Unread')} <span class="pm-tab-count" id="nf-unread-count">${st.unread}</span></button>
              <button class="pm-tab" type="button" role="tab" data-nf-filter="read">${t('Read')}</button>
            </div>
            <div class="nf-win-actions">
              <button class="nf-link" id="nf-win-mark-all" type="button">${t('Mark all read')}</button>
              <button class="nf-link danger" id="nf-win-clear-all" type="button">${t('Clear all')}</button>
            </div>
          </div>
          <div class="nf-list nf-list-full" id="nf-win-list"></div>
        </div>
      </div>`;
    document.body.appendChild(el);

    function close() {
      document.removeEventListener('keydown', onKey, true);
      el.classList.remove('open');
      setTimeout(() => el.remove(), 200);
      if (returnFocusTo && returnFocusTo.focus && document.contains(returnFocusTo)) returnFocusTo.focus();
    }
    function onKey(e) {
      if (e.key !== 'Escape') return;
      if (document.querySelector('.zc-backdrop')) return; // the Clear all confirm handles its own Esc
      e.preventDefault();
      e.stopPropagation();
      close();
    }
    el.closeWindow = close;
    el.querySelector('.bm-close').addEventListener('click', close);
    el.addEventListener('mousedown', (e) => { if (e.target === el) close(); });
    document.addEventListener('keydown', onKey, true);

    el.querySelectorAll('[data-nf-filter]').forEach((tab) => {
      tab.addEventListener('click', () => {
        st.filter = tab.dataset.nfFilter;
        el.querySelectorAll('[data-nf-filter]').forEach((x) => {
          x.classList.toggle('active', x === tab);
          x.setAttribute('aria-selected', String(x === tab));
        });
        loadWindowList();
      });
    });
    $('nf-win-mark-all').addEventListener('click', (e) => markAllRead(e.currentTarget));
    $('nf-win-clear-all').addEventListener('click', clearAll);
    $('nf-gear').addEventListener('click', toggleSettings);
    $('nf-set-save').addEventListener('click', saveSettings);
    $('nf-large-sale').addEventListener('keydown', (e) => { if (e.key === 'Enter') saveSettings(); });

    requestAnimationFrame(() => el.classList.add('open'));
    loadWindowList();
  }

  async function loadWindowList() {
    const list = $('nf-win-list');
    if (!list) return;
    if (!list.children.length) list.innerHTML = loadingHtml();
    let res;
    try { res = await API.notifications({ status: st.filter, limit: 100, types: TYPES }); } catch (_) { res = { status: 0 }; }
    if (!$('nf-win-list')) return; // closed meanwhile
    if (res.status !== 200) {
      list.innerHTML = emptyHtml(t('Could not load notifications.'), 'fa-triangle-exclamation');
      return;
    }
    const items = res.body?.data ?? [];
    setUnread(res.body?.unread_count ?? st.unread);
    $('nf-win-mark-all').disabled = st.unread <= 0;
    $('nf-win-clear-all').disabled = st.filter === 'all' && !items.length;
    if (!items.length) {
      const text = st.filter === 'unread' ? t('No unread notifications') : st.filter === 'read' ? t('No read notifications') : t('No notifications');
      list.innerHTML = emptyHtml(text);
      return;
    }
    list.innerHTML = items.map((n) => rowHtml(n, true)).join('');
    bindRows(list, items, refreshAll);
  }

  async function toggleSettings() {
    const panel = $('nf-settings');
    const opening = panel.hidden;
    panel.hidden = !opening;
    $('nf-gear').classList.toggle('active', opening);
    $('nf-gear').setAttribute('aria-expanded', String(opening));
    if (!opening) return;
    $('nf-set-status').textContent = '';
    const input = $('nf-large-sale');
    input.disabled = true;
    try {
      const res = await API.notificationSettings();
      if (res.status === 200) {
        const v = res.body?.data?.large_sale_threshold;
        input.value = v === null || v === undefined ? '' : v;
      }
    } catch (_) {}
    input.disabled = false;
    input.focus();
  }

  async function saveSettings() {
    const btn = $('nf-set-save');
    const status = $('nf-set-status');
    if (btn.disabled) return;
    const raw = $('nf-large-sale').value.trim();
    if (raw !== '' && !(Number(raw) >= 0)) {
      status.className = 'nf-set-status error';
      status.textContent = t('Enter an amount of 0 or more.');
      return;
    }
    btn.disabled = true;
    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i>';
    let res;
    try { res = await API.notificationSettingsUpdate({ large_sale_threshold: raw === '' ? null : raw }); } catch (_) { res = { status: 0 }; }
    btn.disabled = false;
    btn.textContent = t('Save');
    if (res.status === 200) {
      status.className = 'nf-set-status ok';
      status.innerHTML = `<i class="fa-solid fa-check"></i> ${esc(t('Saved'))}`;
    } else {
      status.className = 'nf-set-status error';
      status.textContent = t(res.body?.message) || t('Could not save. Please try again.');
    }
  }

  // ── Opening an alert ────────────────────────────────────────────────────
  function openFromRow(id, items) {
    const n = items.find((x) => x.id === id);
    if (!n) return;
    if (!n.read) {
      API.notificationMarkRead(id).catch(() => {});
      n.read = true;
      setUnread(st.unread - 1);
    }
    setOpen(false);
    $('nf-win')?.closeWindow();
    navigate(n);
  }

  function navigate(n) {
    const p = n.payload || {};
    switch (n.type) {
      case 'stock_out':
      case 'stock_low':
        openStockList(n);
        break;
      case 'sale_large':
        goTo('sales', { section: 'transactions', saleId: p.sale_id || null });
        break;
      case 'credit_sale_overdue':
        goTo('sales', { section: 'credits', saleId: p.sale_id || null });
        break;
      case 'cheque_overdue':
        goTo('stock', { section: 'cheques' });
        break;
      case 'purchase_order_overdue':
      case 'purchase_order_received':
        goTo('stock', { section: 'purchase-orders', purchaseId: p.purchase_id || null });
        break;
      case 'payment_succeeded':
      case 'payment_failed':
      case 'subscription_renewal_upcoming':
        window.openBillingWindow?.();
        break;
      default:
        break;
    }
  }

  const OPENERS = {
    sales: () => window.openSalesModal,
    stock: () => window.openStockModal,
    product: () => window.openProductDetail,
  };
  const PAGE_FOR = { sales: 'dashboard.html', stock: 'dashboard.html', product: 'products.html' };

  function runOpener(kind, opts) {
    const fn = OPENERS[kind]?.();
    if (typeof fn !== 'function') return false;
    if (kind === 'product') fn(Number(opts.id), opts.name || '');
    else fn(opts);
    return true;
  }

  // Open here if this screen has it, otherwise move to the screen that does
  // and finish there (runPending). The POS screen asks first if the cart has items.
  async function goTo(kind, opts) {
    if (runOpener(kind, opts)) return;
    if (document.querySelector('#cart-items .cart-item')) {
      const ok = await zeebrooConfirm(
        t('Opening this will leave the POS screen and clear the current cart. Continue?'),
        { okText: t('Continue'), tone: 'warning' },
      );
      if (!ok) return;
    }
    try { sessionStorage.setItem(PENDING_KEY, JSON.stringify({ kind, opts, at: Date.now() })); } catch (_) {}
    window.location.href = PAGE_FOR[kind];
  }

  function runPending() {
    let pending = null;
    try {
      pending = JSON.parse(sessionStorage.getItem(PENDING_KEY) || 'null');
      sessionStorage.removeItem(PENDING_KEY);
    } catch (_) {}
    if (!pending || Date.now() - (pending.at || 0) > 30000) return;
    // Let the screen's own start-up run first so the window opens on top of it
    setTimeout(() => runOpener(pending.kind, pending.opts || {}), 150);
  }

  // ── Stock alert: the products it is about ───────────────────────────────
  function openStockList(n) {
    if ($('nf-stock')) return;
    const p = n.payload || {};
    const products = Array.isArray(p.products) ? p.products : [];
    const total = p.total ?? products.length;
    const subtitle = total > products.length
      ? t('Showing {shown} of {total} products - pick one to open it.', { shown: products.length, total })
      : t(total === 1 ? '{n} product - pick it to open it.' : '{n} products - pick one to open it.', { n: total });

    const qtyText = (q) => {
      const v = Number(q) || 0;
      return Number.isInteger(v) ? String(v) : v.toFixed(3).replace(/\.?0+$/, '');
    };

    const returnFocusTo = document.activeElement;
    const el = document.createElement('div');
    el.className = 'bm-backdrop';
    el.id = 'nf-stock';
    el.setAttribute('role', 'dialog');
    el.setAttribute('aria-modal', 'true');
    el.setAttribute('aria-labelledby', 'nf-stock-title');
    const meta = ICONS[n.type] || ICONS.stock_low;
    el.innerHTML = `
      <div class="bm-card nf-stock-card">
        <div class="bm-head">
          <span class="bm-head-icon nf-head-${meta.cls}"><i class="fa-solid fa-box"></i></span>
          <div class="bm-head-text">
            <h2 id="nf-stock-title">${esc(n.title || t('Stock alert'))}</h2>
            <p>${esc(subtitle)}</p>
          </div>
          <button class="bm-close" type="button" aria-label="${esc(t('Close'))}"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div class="bm-body">
          <div class="nf-stock-list">
            ${products.length ? products.map((x) => {
              const q = Number(x.stock_quantity) || 0;
              return `
                <button class="nf-stock-row" type="button" data-pid="${Number(x.product_id)}" data-pname="${esc(x.product_name)}">
                  <span class="nf-stock-name">${esc(x.product_name)}</span>
                  <span class="nf-stock-qty ${q <= 0 ? 'zero' : 'low'}">${esc(t('{n} left', { n: qtyText(q) }))}</span>
                  <i class="fa-solid fa-chevron-right nf-stock-chev"></i>
                </button>`;
            }).join('') : emptyHtml(t('No products found'))}
          </div>
        </div>
      </div>`;
    document.body.appendChild(el);

    function close(refocus = true) {
      document.removeEventListener('keydown', onKey, true);
      el.classList.remove('open');
      setTimeout(() => el.remove(), 200);
      if (refocus && returnFocusTo && returnFocusTo.focus && document.contains(returnFocusTo)) returnFocusTo.focus();
    }
    function onKey(e) {
      if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(); }
    }
    el.querySelector('.bm-close').addEventListener('click', () => close());
    el.addEventListener('mousedown', (e) => { if (e.target === el) close(); });
    document.addEventListener('keydown', onKey, true);
    el.querySelectorAll('[data-pid]').forEach((row) => {
      row.addEventListener('click', () => {
        close(false);
        goTo('product', { id: Number(row.dataset.pid), name: row.dataset.pname });
      });
    });

    requestAnimationFrame(() => {
      el.classList.add('open');
      el.querySelector('.nf-stock-row')?.focus();
    });
  }

  // ── Start-up ────────────────────────────────────────────────────────────
  function init({ host, menuCount, closeMenu }) {
    if (!host || st.host) return;
    st.host = host;
    st.menuCount = menuCount || null;
    st.closeMenu = closeMenu || null;

    host.innerHTML = `
      <button class="nf-btn" id="nf-btn" type="button" aria-haspopup="dialog" aria-expanded="false" title="${esc(t('Notifications'))}" aria-label="${esc(t('Notifications'))}">
        <i class="fa-solid fa-bell"></i>
        <span class="nf-badge" id="nf-badge" hidden>0</span>
      </button>
      <div class="nf-panel" id="nf-panel" role="dialog" aria-label="${esc(t('Notifications'))}">
        <div class="nf-panel-head">
          <span class="nf-panel-title">${t('Notifications')}</span>
          <button class="nf-link" id="nf-mark-all" type="button">${t('Mark all read')}</button>
          <button class="nf-link danger" id="nf-clear-all" type="button">${t('Clear all')}</button>
        </div>
        <div class="nf-list" id="nf-list"></div>
        <button class="nf-see-all" id="nf-see-all" type="button">${t('See all notifications')} <i class="fa-solid fa-arrow-right"></i></button>
      </div>`;
    host.hidden = false;

    $('nf-btn').addEventListener('click', (e) => { e.stopPropagation(); setOpen(!isOpen()); });
    document.addEventListener('click', (e) => { if (isOpen() && !host.contains(e.target)) setOpen(false); });
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && isOpen()) { setOpen(false); $('nf-btn').focus(); }
    });
    $('nf-mark-all').addEventListener('click', (e) => { e.stopPropagation(); markAllRead(e.currentTarget); });
    $('nf-clear-all').addEventListener('click', (e) => { e.stopPropagation(); clearAll(); });
    $('nf-see-all').addEventListener('click', (e) => { e.stopPropagation(); openWindow(); });

    // Show the last known count straight away; only ask the server again if it is stale
    let cached = null;
    try { cached = JSON.parse(sessionStorage.getItem(CACHE_KEY) || 'null'); } catch (_) {}
    if (cached) { st.unread = Number(cached.count) || 0; applyBadge(); }
    if (!cached || Date.now() - (cached.at || 0) > FRESH_MS) refreshBadge();
    setInterval(refreshBadge, POLL_MS);

    runPending();
  }

  window.ZbNotifications = { init, openWindow, refresh: refreshBadge };
})();
