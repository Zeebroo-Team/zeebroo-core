'use strict';

// Shared top-bar chrome (needs js/i18n.js loaded first):
//   • the profile dropdown — avatar, account details, Language / Reload / Restart / Log out
//     (a screen just puts <div class="user-menu" id="user-menu"></div> in its .topbar)
//   • the language switch window, opened from the dropdown or from any element
//     carrying [data-open-language] (the login screen uses that)
(function () {
  const $ = (id) => document.getElementById(id);

  // ── Language switch window ─────────────────────────────────────────────
  function openLanguageWindow() {
    if ($('lw-backdrop')) return;

    const current = i18n.lang;
    let selected = current;
    const returnFocusTo = document.activeElement;

    const el = document.createElement('div');
    el.className = 'lw-backdrop';
    el.id = 'lw-backdrop';
    el.setAttribute('role', 'dialog');
    el.setAttribute('aria-modal', 'true');
    el.setAttribute('aria-labelledby', 'lw-title');
    el.innerHTML = `
      <div class="lw-card">
        <div class="lw-head">
          <span class="lw-head-icon"><i class="fa-solid fa-language"></i></span>
          <div class="lw-head-text">
            <h2 id="lw-title">${t('Language')}</h2>
            <p>${t('Choose the language used across the app.')}</p>
          </div>
          <button class="lw-close" type="button" aria-label="${t('Close')}"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div class="lw-options" role="radiogroup" aria-labelledby="lw-title">
          ${i18n.languages.map((l) => `
            <button class="lw-option" type="button" role="radio" data-lang="${l.code}" aria-checked="false">
              <span class="lw-badge">${l.badge}</span>
              <span class="lw-names"><b>${l.native}</b><small>${t(l.english)}</small></span>
              <i class="fa-solid fa-circle-check lw-check"></i>
            </button>`).join('')}
        </div>
        <div class="lw-note"><i class="fa-solid fa-circle-info"></i><span>${t('The page will reload to apply the change.')}</span></div>
        <div class="lw-foot">
          <button class="lw-btn ghost" type="button" data-lw="cancel">${t('Cancel')}</button>
          <button class="lw-btn primary" type="button" data-lw="apply">${t('Apply')}</button>
        </div>
      </div>`;
    document.body.appendChild(el);

    const options = Array.from(el.querySelectorAll('.lw-option'));
    const applyBtn = el.querySelector('[data-lw="apply"]');

    function render() {
      options.forEach((o) => {
        const on = o.dataset.lang === selected;
        o.classList.toggle('selected', on);
        o.setAttribute('aria-checked', String(on));
        o.tabIndex = on ? 0 : -1;
      });
      applyBtn.disabled = selected === current;
    }

    function close() {
      document.removeEventListener('keydown', onKey, true);
      el.classList.remove('open');
      setTimeout(() => el.remove(), 200);
      if (returnFocusTo && returnFocusTo.focus) returnFocusTo.focus();
    }

    function apply() {
      if (selected === current) return close();
      if (i18n.setLang(selected)) window.location.reload();
    }

    function onKey(e) {
      if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(); return; }
      if (e.key === 'Enter' && document.activeElement && document.activeElement.classList.contains('lw-option')) {
        e.preventDefault();
        apply();
        return;
      }
      if (['ArrowDown', 'ArrowRight', 'ArrowUp', 'ArrowLeft'].includes(e.key)) {
        e.preventDefault();
        const step = e.key === 'ArrowDown' || e.key === 'ArrowRight' ? 1 : -1;
        const next = options[(options.findIndex((o) => o.dataset.lang === selected) + step + options.length) % options.length];
        selected = next.dataset.lang;
        render();
        next.focus();
      }
    }

    options.forEach((o) => o.addEventListener('click', () => { selected = o.dataset.lang; render(); }));
    el.querySelector('.lw-close').addEventListener('click', close);
    el.querySelector('[data-lw="cancel"]').addEventListener('click', close);
    applyBtn.addEventListener('click', apply);
    el.addEventListener('mousedown', (e) => { if (e.target === el) close(); });
    document.addEventListener('keydown', onKey, true);

    render();
    requestAnimationFrame(() => {
      el.classList.add('open');
      const on = options.find((o) => o.dataset.lang === selected);
      if (on) on.focus();
    });
  }

  window.openLanguageWindow = openLanguageWindow;

  // any element can open the window (login screen's globe button)
  document.querySelectorAll('[data-open-language]').forEach((btn) => btn.addEventListener('click', openLanguageWindow));
  document.querySelectorAll('[data-language-label]').forEach((el) => { el.textContent = i18n.current().native; });

  function esc(s) {
    return (s ?? '').toString().replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  }

  // ── Confirm / Alert dialog (replaces native confirm()/alert()) ─────────
  // Styled to match the rest of the app chrome; queued so stacked calls
  // (e.g. delete-then-error) show one at a time instead of overlapping.
  let zcQueue = Promise.resolve();

  function zcShow({ title, message, okText, cancelText, tone = 'primary', icon }) {
    return new Promise((resolve) => {
      const returnFocusTo = document.activeElement;
      const showCancel = cancelText !== null;
      const defaultIcon = tone === 'danger' ? 'fa-trash-can' : tone === 'warning' ? 'fa-triangle-exclamation' : tone === 'success' ? 'fa-circle-check' : 'fa-circle-question';

      const el = document.createElement('div');
      el.className = 'zc-backdrop';
      el.setAttribute('role', 'alertdialog');
      el.setAttribute('aria-modal', 'true');
      el.setAttribute('aria-labelledby', 'zc-title');
      el.innerHTML = `
        <div class="zc-card">
          <span class="zc-icon ${tone}"><i class="fa-solid ${icon || defaultIcon}"></i></span>
          <h2 id="zc-title">${esc(title || (tone === 'danger' ? t('Are you sure?') : t('Please confirm')))}</h2>
          <p>${esc(message)}</p>
          <div class="zc-foot">
            ${showCancel ? `<button class="zc-btn ghost" type="button" data-zc="cancel">${esc(cancelText || t('Cancel'))}</button>` : ''}
            <button class="zc-btn ${tone === 'danger' ? 'danger' : 'primary'}" type="button" data-zc="ok">${esc(okText || t('OK'))}</button>
          </div>
        </div>`;
      document.body.appendChild(el);

      function close(result) {
        document.removeEventListener('keydown', onKey, true);
        el.classList.remove('open');
        setTimeout(() => el.remove(), 200);
        if (returnFocusTo && returnFocusTo.focus) returnFocusTo.focus();
        resolve(result);
      }

      function onKey(e) {
        if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(false); }
      }

      el.querySelector('[data-zc="ok"]').addEventListener('click', () => close(true));
      el.querySelector('[data-zc="cancel"]')?.addEventListener('click', () => close(false));
      el.addEventListener('mousedown', (e) => { if (e.target === el && showCancel) close(false); });
      document.addEventListener('keydown', onKey, true);

      requestAnimationFrame(() => {
        el.classList.add('open');
        // for a destructive confirm, default focus to Cancel so a stray Enter can't delete
        const focusSelector = tone === 'danger' && showCancel ? '[data-zc="cancel"]' : '[data-zc="ok"]';
        el.querySelector(focusSelector)?.focus();
      });
    });
  }

  // zeebrooConfirm(message, { title, okText, cancelText, tone: 'primary'|'danger'|'warning', icon }) → Promise<boolean>
  function zeebrooConfirm(message, opts = {}) {
    const run = () => zcShow({ cancelText: t('Cancel'), okText: t('OK'), tone: 'primary', ...opts, message });
    const p = zcQueue.then(run);
    zcQueue = p.catch(() => {});
    return p;
  }

  // zeebrooAlert(message, { title, okText, tone, icon }) → Promise<void> (resolves once dismissed)
  function zeebrooAlert(message, opts = {}) {
    const run = () => zcShow({ okText: t('OK'), tone: 'primary', ...opts, message, cancelText: null });
    const p = zcQueue.then(run);
    zcQueue = p.catch(() => {});
    return p;
  }

  // ── POS layout (Default / Touch POS) ────────────────────────────────────
  // A device setting in config.json, so a touch-screen till and an office PC
  // can each use their own layout. js/touch-pos.js defines applyPosLayout on
  // the POS screen; elsewhere the choice is just saved.
  async function setPosLayout(layout) {
    const value = layout === 'touch' ? 'touch' : 'default';
    await window.electronAPI.setConfig({ pos_layout: value });
    window.applyPosLayout?.(value);
    return value;
  }

  window.zeebrooConfirm = zeebrooConfirm;
  window.zeebrooAlert = zeebrooAlert;

  // ── Custom Forms window (js/custom-forms.js + css/custom-forms.css) ──────
  // Loaded the first time it is opened, so no page has to include it.
  // openCustomForms({ onClose({ changed, forms }) }) - used by the profile menu
  // and the product Installment tab (js/installments.js).
  let cfmLoading = null;
  function loadCustomForms() {
    if (window.CustomForms) return Promise.resolve();
    if (!cfmLoading) {
      // Wait for the stylesheet too, so the window never shows unstyled
      const css = document.querySelector('link[href="css/custom-forms.css"]') ? Promise.resolve() : new Promise((resolve) => {
        const link = document.createElement('link');
        link.rel = 'stylesheet';
        link.href = 'css/custom-forms.css';
        link.onload = resolve;
        link.onerror = resolve;
        document.head.appendChild(link);
      });
      const js = new Promise((resolve, reject) => {
        const s = document.createElement('script');
        s.src = 'js/custom-forms.js';
        s.onload = resolve;
        s.onerror = () => { s.remove(); reject(new Error('custom-forms.js failed to load')); };
        document.body.appendChild(s);
      });
      cfmLoading = Promise.all([css, js]).catch((e) => { cfmLoading = null; throw e; });
    }
    return cfmLoading;
  }
  // ── QR + share helpers (js/qrcode.js + js/share.js) ─────────────────────
  // pos.html and dashboard.html include them; other pages load them on demand
  // (Receipt Layout Editor's QR code section and its preview).
  let shareLoading = null;
  function loadShareScripts() {
    if (window.ReceiptQR && typeof qrcode === 'function') return Promise.resolve();
    if (!shareLoading) {
      const add = (src) => new Promise((resolve, reject) => {
        const s = document.createElement('script');
        s.src = src;
        s.onload = resolve;
        s.onerror = () => { s.remove(); reject(new Error(src + ' failed to load')); };
        document.body.appendChild(s);
      });
      shareLoading = (typeof qrcode === 'function' ? Promise.resolve() : add('js/qrcode.js'))
        .then(() => (window.ReceiptQR ? null : add('js/share.js')))
        .catch((e) => { shareLoading = null; throw e; });
    }
    return shareLoading;
  }
  window.loadShareScripts = loadShareScripts;

  window.openCustomForms = async (opts) => {
    try {
      await loadCustomForms();
      window.CustomForms.open(opts);
    } catch (e) {
      console.error('[custom-forms]', e);
      zeebrooAlert(t('Could not open Custom Forms. Reload the page and try again.'), { tone: 'warning' });
    }
  };

  // ── Notification bell (js/notifications.js + css/notifications.css) ─────
  // Owner sessions only: loaded from renderIdentity() below once the config
  // says this is not a cashier, so cashier tills never load or poll it.
  let nfLoading = null;
  function loadNotifications() {
    if (window.ZbNotifications) return Promise.resolve();
    if (!nfLoading) {
      const css = document.querySelector('link[href="css/notifications.css"]') ? Promise.resolve() : new Promise((resolve) => {
        const link = document.createElement('link');
        link.rel = 'stylesheet';
        link.href = 'css/notifications.css';
        link.onload = resolve;
        link.onerror = resolve;
        document.head.appendChild(link);
      });
      const js = new Promise((resolve, reject) => {
        const s = document.createElement('script');
        s.src = 'js/notifications.js';
        s.onload = resolve;
        s.onerror = () => { s.remove(); reject(new Error('notifications.js failed to load')); };
        document.body.appendChild(s);
      });
      nfLoading = Promise.all([css, js]).catch((e) => { nfLoading = null; throw e; });
    }
    return nfLoading;
  }

  // ── Keyboard shortcuts ───────────────────────────────────────────────────
  // Only lists shortcuts that are actually wired up (below and in each
  // screen's own script) — screens with no shortcuts of their own just show
  // the "Anywhere" group.
  const SHORTCUT_GROUPS = () => [
    {
      title: t('Anywhere'),
      rows: [
        [t('F1'), t('Show this shortcuts list')],
        [t('F11'), t('Toggle fullscreen')],
        [t('Esc'), t('Close the open dialog')],
      ],
    },
    {
      title: t('POS screen'),
      rows: [
        [t('F2'), t('Focus product search')],
        [t('F5'), t('Refresh products')],
        [t('F8'), t('Clear cart')],
        [t('F9'), t('Return / Refund')],
        [t('F10'), t('Select customer')],
        [t('F12'), t('Checkout')],
        ['Ctrl+G', t('Check gift card balance')],
        ['Ctrl+K', t('Check coupon')],
        ['Alt+1', t('Switch to Products')],
        ['Alt+2', t('Switch to Rental')],
        ['Alt+3', t('Switch to Dynamic')],
      ],
    },
  ];

  function openShortcutsWindow() {
    if ($('sc-backdrop')) return;

    const returnFocusTo = document.activeElement;
    const el = document.createElement('div');
    el.className = 'bm-backdrop';
    el.id = 'sc-backdrop';
    el.setAttribute('role', 'dialog');
    el.setAttribute('aria-modal', 'true');
    el.setAttribute('aria-labelledby', 'sc-title');
    el.innerHTML = `
      <div class="bm-card sck-card">
        <div class="bm-head">
          <span class="bm-head-icon"><i class="fa-solid fa-keyboard"></i></span>
          <div class="bm-head-text">
            <h2 id="sc-title">${t('Keyboard Shortcuts')}</h2>
            <p>${t('Shortcuts available in this app.')}</p>
          </div>
          <button class="bm-close" type="button" aria-label="${t('Close')}"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div class="bm-body">
          <div class="sck-search">
            <i class="fa-solid fa-magnifying-glass"></i>
            <input type="text" id="sck-search-input" placeholder="${esc(t('Search shortcuts…'))}" autocomplete="off">
          </div>
          ${SHORTCUT_GROUPS().map((group) => `
            <div class="sck-group">
              <div class="sm-section-label">${esc(group.title)}</div>
              <div class="sck-list">
                ${group.rows.map(([key, label]) => `
                  <div class="sck-row" data-search="${esc((key + ' ' + label).toLowerCase())}">
                    <span class="sck-label">${esc(label)}</span>
                    <span class="sck-key">${esc(key)}</span>
                  </div>`).join('')}
              </div>
            </div>`).join('')}
          <div class="sck-empty" hidden>${esc(t('No shortcuts match your search'))}</div>
        </div>
      </div>`;
    document.body.appendChild(el);

    const searchInput = el.querySelector('#sck-search-input');
    searchInput.addEventListener('input', () => {
      const q = searchInput.value.trim().toLowerCase();
      let total = 0;
      el.querySelectorAll('.sck-group').forEach((group) => {
        let shown = 0;
        group.querySelectorAll('.sck-row').forEach((row) => {
          const match = !q || row.dataset.search.includes(q);
          row.hidden = !match;
          if (match) shown++;
        });
        group.hidden = shown === 0;
        total += shown;
      });
      el.querySelector('.sck-empty').hidden = total > 0;
    });

    function close() {
      document.removeEventListener('keydown', onKey, true);
      el.classList.remove('open');
      setTimeout(() => el.remove(), 200);
      if (returnFocusTo && returnFocusTo.focus) returnFocusTo.focus();
    }

    function onKey(e) {
      if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(); }
    }

    el.querySelector('.bm-close').addEventListener('click', close);
    el.addEventListener('mousedown', (e) => { if (e.target === el) close(); });
    document.addEventListener('keydown', onKey, true);

    requestAnimationFrame(() => { el.classList.add('open'); searchInput.focus(); });
  }

  window.openShortcutsWindow = openShortcutsWindow;

  // F1 / "?" opens the shortcuts list from anywhere; F11 toggles fullscreen.
  // Guarded against firing while typing "?" into a search box.
  document.addEventListener('keydown', (e) => {
    if (e.key === 'F11') {
      e.preventDefault();
      window.electronAPI.toggleFullscreen();
      return;
    }
    const typing = ['INPUT', 'TEXTAREA'].includes(document.activeElement?.tagName) || document.activeElement?.isContentEditable;
    if (e.key === 'F1' || (e.key === '?' && !typing)) {
      e.preventDefault();
      openShortcutsWindow();
    }
  });

  // ── Check for updates window ────────────────────────────────────────────
  // Compares the running version against the latest stable Lite release
  // published from the admin panel (Release Management → Zeebroo POS Lite,
  // served by GET /api/releases/latest?app=lite — see main.js), then downloads
  // the installer for this OS into Downloads and offers to run it.
  function versionGt(a, b) {
    const parse = (v) => String(v || '').replace(/^v/i, '').split(/[-+]/)[0].split('.').map((n) => parseInt(n, 10) || 0);
    const pa = parse(a);
    const pb = parse(b);
    for (let i = 0; i < Math.max(pa.length, pb.length, 3); i++) {
      if ((pa[i] || 0) !== (pb[i] || 0)) return (pa[i] || 0) > (pb[i] || 0);
    }
    return false;
  }

  function releaseDownloadUrl(release) {
    const p = window.electronAPI.platform;
    // macos_url is the Apple Silicon build; Intel Macs need macos_intel_url (older releases only have macos_url)
    const mac = window.electronAPI.arch === 'x64' ? release.macos_intel_url || release.macos_url : release.macos_url;
    return p === 'win32' ? release.windows_url : p === 'darwin' ? mac : release.linux_url;
  }

  async function fetchLatestRelease() {
    const [res, cfg] = await Promise.all([window.electronAPI.checkForUpdate(), window.electronAPI.getConfig()]);
    return { res, release: res?.body?.data || null, current: cfg.app_version || '0.0.0' };
  }

  // mandatory_version is the newest mandatory release, so skipping one still counts.
  // A PC with no download for its system is never stopped.
  function updateRequired(release, current) {
    return !!release?.mandatory_version
      && versionGt(release.mandatory_version, current)
      && versionGt(release.version, current)
      && !!releaseDownloadUrl(release);
  }

  // A cart with items (pos.js), or an open checkout, refund, receipt or installment window.
  function saleInProgress() {
    if (typeof cart !== 'undefined' && Array.isArray(cart) && cart.length) return true;
    return !!document.querySelector('#checkout-modal.show, #receipt-modal.show, #refund-modal.show, .ins-overlay');
  }

  async function openUpdateWindow(prefetched) {
    if ($('upd-backdrop')) return;

    const returnFocusTo = document.activeElement;
    let busy = false; // downloading — keep the window open until it finishes
    let forced = false; // mandatory update: cannot be closed
    const el = document.createElement('div');
    el.className = 'bm-backdrop';
    el.id = 'upd-backdrop';
    el.setAttribute('role', 'dialog');
    el.setAttribute('aria-modal', 'true');
    el.setAttribute('aria-labelledby', 'upd-title');
    el.innerHTML = `
      <div class="bm-card upd-card">
        <div class="bm-head">
          <span class="bm-head-icon"><i class="fa-solid fa-cloud-arrow-down"></i></span>
          <div class="bm-head-text">
            <h2 id="upd-title">${t('Check for updates')}</h2>
            <p>${t('Keep Zeebroo POS Lite up to date with the latest fixes and features.')}</p>
          </div>
          <button class="bm-close" type="button" aria-label="${t('Close')}"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div class="bm-body" id="upd-body" aria-live="polite"></div>
      </div>`;
    document.body.appendChild(el);
    const body = el.querySelector('#upd-body');

    function close() {
      if (busy || forced) return;
      window.removeEventListener('keydown', onKey, true);
      el.classList.remove('open');
      setTimeout(() => el.remove(), 200);
      if (returnFocusTo && returnFocusTo.focus) returnFocusTo.focus();
    }
    function onKey(e) {
      if (forced) {
        // The screen's shortcuts must not work behind a mandatory update
        e.stopImmediatePropagation();
        if (e.key !== 'Tab') return;
        e.preventDefault();
        const btns = [...body.querySelectorAll('button')];
        if (btns.length) btns[(btns.indexOf(document.activeElement) + (e.shiftKey ? -1 : 1) + btns.length) % btns.length].focus();
        return;
      }
      if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(); }
    }
    function setForced(on) {
      forced = on;
      el.classList.toggle('upd-required', on);
      el.querySelector('.bm-close').style.display = on ? 'none' : '';
      if (on && !el.contains(document.activeElement)) document.activeElement?.blur?.();
    }
    el._setForced = setForced;
    el.querySelector('.bm-close').addEventListener('click', close);
    el.addEventListener('mousedown', (e) => { if (e.target === el) close(); });
    window.addEventListener('keydown', onKey, true);
    requestAnimationFrame(() => el.classList.add('open'));

    const stateHtml = (icon, tone, title, sub) => `
      <div class="upd-state">
        <i class="fa-solid ${icon} upd-state-icon ${tone}"></i>
        <div class="upd-state-title">${title}</div>
        <div class="upd-state-sub">${sub}</div>
      </div>`;

    async function check() {
      body.innerHTML = stateHtml('fa-spinner fa-spin', '', t('Checking for updates…'), '');
      const { res, release, current } = prefetched || await fetchLatestRelease();
      prefetched = null; // "Try again" always re-fetches
      if (res?.status === 200 && res.body) saveUpdateCheck({ res, release, current });

      if (!res || res.status === 0 || res.status >= 500) {
        body.innerHTML = stateHtml('fa-triangle-exclamation', 'warn', t('Could not check for updates'),
          t('Please check your connection and try again.')) +
          `<div class="upd-foot"><button class="bm-btn bm-btn-primary" type="button" data-upd="retry"><i class="fa-solid fa-rotate-right"></i> ${t('Try again')}</button></div>`;
        body.querySelector('[data-upd="retry"]').addEventListener('click', check);
        return;
      }

      if (!release || !versionGt(release.version, current)) {
        body.innerHTML = stateHtml('fa-circle-check', 'ok', t("You're up to date"),
          `${t('Zeebroo POS Lite')} <b>v${esc(current)}</b> ${t('is the latest version.')}`);
        return;
      }

      // With a sale still open the user can close this and finish it first;
      // enforceUpdate() brings the window back after that.
      if (updateRequired(release, current)) {
        mandatory = { res, release, current };
        if (saleInProgress()) enforceUpdate();
        else setForced(true);
      }
      renderAvailable(release, current);
    }

    function renderAvailable(release, current, extra = '') {
      const dlUrl = releaseDownloadUrl(release);
      const released = release.release_date
        ? new Date(release.release_date).toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' })
        : '';
      const notes = Array.isArray(release.notes) && release.notes.length
        ? `<div class="sm-section-label">${t("What's new")}</div>
           <ul class="upd-notes">${release.notes.map((n) => `<li>${esc(n)}</li>`).join('')}</ul>`
        : '';

      body.innerHTML = `
        <div class="upd-meta">
          <div class="upd-meta-row"><span>${t('Installed')}</span><b>v${esc(current)}</b></div>
          <div class="upd-meta-row"><span>${t('New version')}</span><b class="new">v${esc(release.version)}</b></div>
          ${released ? `<div class="upd-meta-row"><span>${t('Released')}</span><span>${esc(released)}</span></div>` : ''}
        </div>
        ${notes}
        ${extra || `
          ${forced ? `<div class="upd-hint">${t('This update is required to continue using Zeebroo POS Lite.')}</div>` : ''}
          <div class="upd-foot">
            ${forced ? '' : `<button class="bm-btn bm-btn-outline" type="button" data-upd="later">${t('Later')}</button>`}
            ${dlUrl
              ? `<button class="bm-btn bm-btn-primary" type="button" data-upd="download"><i class="fa-solid fa-download"></i> ${t('Download & install')} v${esc(release.version)}</button>`
              : `<span class="upd-hint">${t('No download is available for your operating system yet.')}</span>`}
          </div>`}`;

      body.querySelector('[data-upd="later"]')?.addEventListener('click', close);
      body.querySelector('[data-upd="download"]')?.addEventListener('click', () => download(release, current, dlUrl));
    }

    async function download(release, current, dlUrl) {
      const p = window.electronAPI.platform;
      let filename = '';
      try { filename = decodeURIComponent(new URL(dlUrl).pathname.split('/').pop() || ''); } catch (_) {}
      if (!/\.(exe|msi|dmg|zip|pkg|AppImage|deb|rpm)$/i.test(filename)) {
        filename = `ZeebrooPOSLite-${release.version}-${p}.${p === 'win32' ? 'exe' : p === 'darwin' ? 'dmg' : 'AppImage'}`;
      }

      busy = true;
      el.querySelector('.bm-close').disabled = true;
      renderAvailable(release, current, `
        <div class="upd-progress">
          <div class="upd-progress-top"><span>${t('Downloading')} v${esc(release.version)}…</span><span id="upd-pct"></span></div>
          <div class="upd-bar indeterminate" id="upd-bar"><div></div></div>
        </div>`);

      const off = window.electronAPI.onDownloadProgress((pct) => {
        const bar = $('upd-bar');
        if (bar) { bar.classList.remove('indeterminate'); bar.firstElementChild.style.width = pct + '%'; }
        if ($('upd-pct')) $('upd-pct').textContent = pct + '%';
      });
      const result = await window.electronAPI.downloadUpdate({ url: dlUrl, filename });
      off();
      busy = false;
      el.querySelector('.bm-close').disabled = false;

      if (!result || result.error) {
        renderAvailable(release, current, `
          <div class="bm-alert" style="margin:14px 0 0"><i class="fa-solid fa-circle-exclamation"></i> ${t('Download failed')}: ${esc(result?.error || '')}</div>
          <div class="upd-foot">
            ${forced ? '' : `<button class="bm-btn bm-btn-outline" type="button" data-upd="later">${t('Close')}</button>`}
            <button class="bm-btn bm-btn-primary" type="button" data-upd="download"><i class="fa-solid fa-rotate-right"></i> ${t('Try again')}</button>
          </div>`);
        return;
      }

      const isWin = p === 'win32';
      renderAvailable(release, current, `
        <div class="upd-done"><i class="fa-solid fa-circle-check"></i> ${t('Download complete')}<small>${esc(result.path)}</small></div>
        ${isWin ? `<div class="upd-hint">${t('The app will close so the installer can update it.')}</div>` : ''}
        <div class="upd-foot">
          <button class="bm-btn bm-btn-outline" type="button" data-upd="folder"><i class="fa-solid fa-folder-open"></i> ${t('Show in folder')}</button>
          <button class="bm-btn bm-btn-primary" type="button" data-upd="install"><i class="fa-solid fa-bolt"></i> ${isWin ? t('Run installer') : t('Open')}</button>
        </div>`);
      body.querySelector('[data-upd="folder"]').addEventListener('click', () => window.electronAPI.showInFolder(result.path));
      body.querySelector('[data-upd="install"]').addEventListener('click', async () => {
        await window.electronAPI.openPath(result.path);
        if (isWin) setTimeout(() => window.electronAPI.quit(), 1500);
      });
    }

    check();
  }

  window.openUpdateWindow = () => openUpdateWindow();

  // The mandatory update this PC still needs ({ res, release, current }), or null
  let mandatory = null;
  let enforceTimer = null;

  // Show the locked update window as soon as no sale is open.
  function enforceUpdate() {
    clearTimeout(enforceTimer);
    if (!mandatory || document.querySelector('#upd-backdrop.upd-required')) return;
    if (saleInProgress() || $('upd-backdrop')) {
      enforceTimer = setTimeout(enforceUpdate, 5000);
      return;
    }
    openUpdateWindow(mandatory);
  }

  // Background check on app start and every 30 minutes. Every screen is its own page, so
  // the last answer is kept in sessionStorage (it lives as long as the main window).
  // Only a mandatory update opens the window by itself.
  const UPDATE_KEY = 'zb-update-check';
  function saveUpdateCheck(latest, at = Date.now()) {
    const saved = { at, latest };
    try { sessionStorage.setItem(UPDATE_KEY, JSON.stringify(saved)); } catch (_) {}
    return saved;
  }
  async function backgroundUpdateCheck() {
    try {
      let saved = null;
      try { saved = JSON.parse(sessionStorage.getItem(UPDATE_KEY) || 'null'); } catch (_) {}
      if (!saved || Date.now() - saved.at >= 30 * 60 * 1000) {
        const latest = await fetchLatestRelease();
        if (latest.res?.status === 200 && latest.res.body) saved = saveUpdateCheck(latest);
        else if (saved) saved = saveUpdateCheck(saved.latest); // offline: keep what we know, ask again later
        else return;
      }
      const { release, current } = saved.latest;
      mandatory = updateRequired(release, current) ? saved.latest : null;
      if (mandatory) enforceUpdate();
      else $('upd-backdrop')?._setForced(false); // no longer mandatory: let the user close it
    } catch (_) { /* silent — still available from the profile menu */ }
  }

  // ── Billing & Payments window ───────────────────────────────────────────
  // Subscription status + invoice history/detail, backed by the same
  // Modules/Pos billing endpoints (Modules/Pos/routes/api.php) the full
  // desktop app's Billing & Payments modal uses.
  function openBillingWindow() {
    if ($('bm-backdrop')) return;

    const returnFocusTo = document.activeElement;
    const bm = { items: [], tab: null };
    const dueStatuses = ['pending', 'failed', 'canceled'];
    const statusMeta = {
      succeeded: { cls: 'success', label: t('Paid') },
      pending: { cls: 'warning', label: t('Pending') },
      processing: { cls: 'warning', label: t('Processing') },
      failed: { cls: 'danger', label: t('Failed') },
      canceled: { cls: 'danger', label: t('Canceled') },
      refunded: { cls: 'info', label: t('Refunded') },
    };
    const rowIcons = { succeeded: 'fa-circle-check', failed: 'fa-triangle-exclamation', canceled: 'fa-xmark', pending: 'fa-clock', processing: 'fa-clock', refunded: 'fa-rotate-left' };

    function money(amount, currency) {
      return `${(Number(amount) || 0).toFixed(2)} ${String(currency || '').toUpperCase()}`;
    }
    function fmtDate(str, withTime) {
      if (!str) return '—';
      const d = new Date(str);
      if (isNaN(d.getTime())) return '—';
      return withTime
        ? d.toLocaleString(i18n.locale, { dateStyle: 'medium', timeStyle: 'short' })
        : d.toLocaleDateString(i18n.locale, { year: 'numeric', month: 'long', day: 'numeric' });
    }
    function badgeHtml(status) {
      const meta = statusMeta[status] || { cls: 'info', label: status || t('Unknown') };
      return `<span class="pm-badge ${meta.cls}">${esc(meta.label)}</span>`;
    }
    function showAlert(target, msg) {
      target.textContent = msg;
      target.style.display = 'block';
    }

    const el = document.createElement('div');
    el.className = 'bm-backdrop';
    el.id = 'bm-backdrop';
    el.setAttribute('role', 'dialog');
    el.setAttribute('aria-modal', 'true');
    el.setAttribute('aria-labelledby', 'bm-title');
    el.innerHTML = `
      <div class="bm-card">
        <div class="bm-head">
          <span class="bm-head-icon"><i class="fa-solid fa-file-invoice-dollar"></i></span>
          <div class="bm-head-text">
            <h2 id="bm-title">${t('Billing & Payments')}</h2>
            <p>${t('View your subscription, invoices, and receipts.')}</p>
          </div>
          <button class="bm-close" type="button" aria-label="${t('Close')}"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div class="bm-body">
          <div id="bm-alert" class="bm-alert" style="display:none"></div>
          <div id="bm-list-panel">
            <div id="bm-summary"></div>
            <div id="bm-tabs" class="pm-tabs"></div>
            <div id="bm-list" class="pm-list"></div>
          </div>
          <div id="bm-detail-panel" style="display:none">
            <button class="bm-back-btn" id="bm-detail-back" type="button"><i class="fa-solid fa-arrow-left"></i> ${t('Back to history')}</button>
            <div id="bm-detail-body"></div>
          </div>
        </div>
      </div>`;
    document.body.appendChild(el);

    function close() {
      document.removeEventListener('keydown', onKey, true);
      el.classList.remove('open');
      setTimeout(() => el.remove(), 200);
      if (returnFocusTo && returnFocusTo.focus) returnFocusTo.focus();
    }

    function onKey(e) {
      if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(); }
    }

    el.querySelector('.bm-close').addEventListener('click', close);
    el.addEventListener('mousedown', (e) => { if (e.target === el) close(); });
    document.addEventListener('keydown', onKey, true);
    $('bm-detail-back').addEventListener('click', () => {
      $('bm-detail-panel').style.display = 'none';
      $('bm-list-panel').style.display = '';
    });

    async function refresh() {
      try {
        const res = await API.paymentHistory();
        if (res.status !== 200) {
          $('bm-list').innerHTML = '';
          showAlert($('bm-alert'), res.body?.message || t('Could not load billing history.'));
          return;
        }
        const data = res.body?.data || {};
        bm.items = data.items || [];
        applySubscriptionState(data);
        renderSummary(data);
        const hasDue = bm.items.some((p) => dueStatuses.includes(p.payment_status));
        if (!bm.tab) bm.tab = hasDue ? 'due' : 'paid';
        renderTabs();
        renderList();
      } catch (e) {
        $('bm-list').innerHTML = '';
        showAlert($('bm-alert'), t('Could not load billing history.'));
        console.error('[billing] refresh failed', e);
      }
    }

    function renderSummary(data) {
      const summary = $('bm-summary');
      const due = data.overdue ? null : data.payment_due;
      const dueHtml = due ? `
        <div class="pm-due-alert">
          <i class="fa-solid fa-clock"></i>
          <div>
            <b>${t('Your subscription payment is due')}</b>
            <div>${esc(t('Pay by {date} ({left} left). After that, access to Zeebroo POS is locked until it’s settled.', {
              date: fmtDate(due.due_at, true), left: dueLeftText(due.due_at) || t('0 hours'),
            }))}</div>
          </div>
        </div>` : '';
      if (!data.subscription_status && !data.next_renewal_at) {
        summary.innerHTML = dueHtml;
        return;
      }
      const rawStatus = data.subscription_status || 'unknown';
      const statusLabel = rawStatus.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());
      const cancelling = !!data.cancel_at_period_end;
      const accessUntil = data.access_until || data.next_renewal_at;
      const canManage = !!data.can_manage_subscription && rawStatus === 'active';

      let noteHtml = '';
      if (cancelling) {
        noteHtml = `<div class="pm-summary-cancel"><i class="fa-solid fa-triangle-exclamation"></i> ${t('You’ve cancelled your subscription. You can use it until {date} — you won’t be charged again.', { date: fmtDate(accessUntil) })}</div>`;
      } else if (data.next_renewal_at) {
        noteHtml = `<div class="pm-summary-renewal">${t('Next renewal on {date}', { date: fmtDate(data.next_renewal_at) })}</div>`;
      }

      let actionHtml = '';
      if (canManage) {
        actionHtml = cancelling
          ? `<button class="bm-btn bm-btn-primary" id="bm-resume-sub" type="button"><i class="fa-solid fa-rotate-left"></i> ${t('Keep subscription')}</button>`
          : `<button class="bm-btn bm-btn-outline bm-cancel-sub-btn" id="bm-cancel-sub" type="button"><i class="fa-solid fa-ban"></i> ${t('Cancel subscription')}</button>`;
      }

      summary.innerHTML = `${dueHtml}
        <div class="pm-summary">
          <div class="pm-summary-left">
            <div class="pm-summary-plan">${t('Subscription')}: ${esc(cancelling ? t('Cancels on {date}', { date: fmtDate(accessUntil) }) : statusLabel)}</div>
            ${noteHtml}
          </div>
          ${actionHtml}
        </div>`;

      $('bm-cancel-sub')?.addEventListener('click', () => changeCancellation(true, accessUntil));
      $('bm-resume-sub')?.addEventListener('click', () => changeCancellation(false, accessUntil));
    }

    async function changeCancellation(cancel, accessUntil) {
      const ok = cancel
        ? await zeebrooConfirm(t('Cancel your subscription? You’ll keep access until {date}. You won’t be charged again, and you can undo this any time before then.', { date: fmtDate(accessUntil) }), {
          title: t('Cancel subscription?'),
          okText: t('Cancel subscription'),
          cancelText: t('Keep subscription'),
          tone: 'danger',
        })
        : await zeebrooConfirm(t('Keep your subscription? It will continue and renew on {date} as normal.', { date: fmtDate(accessUntil) }), {
          title: t('Keep subscription?'),
          okText: t('Keep subscription'),
          cancelText: t('Never mind'),
          tone: 'primary',
          icon: 'fa-rotate-left',
        });
      if (!ok) return;

      const res = cancel ? await API.cancelBillingSubscription() : await API.resumeBillingSubscription();
      if (res.status !== 200) {
        showAlert($('bm-alert'), res.body?.message || t('Could not update your subscription. Please try again.'));
        return;
      }
      $('bm-alert').style.display = 'none';
      await refresh();
    }

    function renderTabs() {
      const dueCount = bm.items.filter((p) => dueStatuses.includes(p.payment_status)).length;
      const paidCount = bm.items.length - dueCount;

      $('bm-tabs').innerHTML = `
        <button class="pm-tab ${bm.tab === 'paid' ? 'active' : ''}" data-bm-tab="paid" type="button">
          ${t('Paid')} <span class="pm-tab-count">${paidCount}</span>
        </button>
        <button class="pm-tab ${bm.tab === 'due' ? 'active' : ''}" data-bm-tab="due" type="button">
          ${t('Due & Upcoming')} <span class="pm-tab-count">${dueCount}</span>
        </button>`;

      $('bm-tabs').querySelectorAll('[data-bm-tab]').forEach((btn) => {
        btn.addEventListener('click', () => {
          bm.tab = btn.dataset.bmTab;
          renderTabs();
          renderList();
        });
      });
    }

    function renderList() {
      const list = $('bm-list');
      const items = bm.items.filter((p) => (bm.tab === 'due' ? dueStatuses.includes(p.payment_status) : !dueStatuses.includes(p.payment_status)));

      if (!items.length) {
        list.innerHTML = `<div class="pm-empty">${bm.tab === 'due' ? t('Nothing due right now — you’re all settled.') : t('No paid payments yet.')}</div>`;
        return;
      }

      list.innerHTML = items.map((p) => {
        const icon = rowIcons[p.payment_status] || 'fa-file-invoice-dollar';
        const cls = (statusMeta[p.payment_status] || {}).cls || 'info';
        const showPayBtn = dueStatuses.includes(p.payment_status);
        return `
          <div class="pm-row" data-bm-id="${p.id}">
            <div class="pm-row-icon ${cls}"><i class="fa-solid ${icon}"></i></div>
            <div class="pm-row-body">
              <div class="pm-row-plan">${esc(p.plan || t('Subscription'))}</div>
              <div class="pm-row-meta">${showPayBtn && p.due_at ? esc(t('Due {date}', { date: fmtDate(p.due_at, true) })) : fmtDate(p.created_at)}${p.billing_cycle ? ' · ' + esc(p.billing_cycle) : ''}</div>
            </div>
            ${badgeHtml(p.payment_status)}
            <div class="pm-row-amount">${money(p.amount, p.currency)}</div>
            ${showPayBtn
              ? `<button class="bm-btn bm-btn-primary pm-row-pay-btn" data-bm-pay="${p.id}" type="button"><i class="fa-solid fa-credit-card"></i> ${t('Pay')}</button>`
              : `<div class="pm-row-chevron"><i class="fa-solid fa-chevron-right"></i></div>`}
          </div>`;
      }).join('');

      list.querySelectorAll('[data-bm-id]').forEach((row) => {
        row.addEventListener('click', (e) => {
          if (e.target.closest('[data-bm-pay]')) return;
          showDetail(Number(row.dataset.bmId));
        });
      });
      list.querySelectorAll('[data-bm-pay]').forEach((btn) => {
        btn.addEventListener('click', (e) => {
          e.stopPropagation();
          rowPayNow(Number(btn.dataset.bmPay), btn);
        });
      });
    }

    async function rowPayNow(id, btn) {
      btn.disabled = true;
      btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i>';

      const res = await API.startPaymentCheckout(id);
      const checkoutUrl = res.body?.data?.checkout_url;
      if (res.status !== 200 || !checkoutUrl) {
        btn.disabled = false;
        btn.innerHTML = `<i class="fa-solid fa-credit-card"></i> ${t('Pay')}`;
        showAlert($('bm-alert'), res.body?.message || t('Could not start checkout. Please try again.'));
        return;
      }

      window.electronAPI.openExternal(checkoutUrl);
      btn.disabled = false;
      btn.innerHTML = `<i class="fa-solid fa-arrows-rotate"></i> ${t('Check status')}`;
      btn.onclick = async (e) => {
        e.stopPropagation();
        const chk = await API.paymentStatus(id);
        if (chk.status === 200 && chk.body?.data?.payment_status === 'succeeded') {
          await refresh();
        } else {
          showAlert($('bm-alert'), t('Payment not confirmed yet — finish it in the browser window, then check again.'));
        }
      };
    }

    async function showDetail(id) {
      $('bm-list-panel').style.display = 'none';
      $('bm-detail-panel').style.display = '';
      $('bm-detail-body').innerHTML = `<div class="pm-loading"><i class="fa-solid fa-spinner fa-spin"></i> ${t('Loading…')}</div>`;

      const res = await API.paymentDetail(id);
      if (res.status !== 200) {
        $('bm-detail-body').innerHTML = `<div class="pm-empty">${esc(res.body?.message || t('Could not load this payment.'))}</div>`;
        return;
      }
      renderDetail(res.body?.data || {});
    }

    function renderDetail(p) {
      const rows = [
        [t('Plan'), esc(p.plan || t('Subscription'))],
        [t('Status'), badgeHtml(p.payment_status)],
        [t('Amount'), esc(money(p.amount, p.currency))],
        [t('Billing cycle'), esc(p.billing_cycle ? p.billing_cycle[0].toUpperCase() + p.billing_cycle.slice(1) : '—')],
        [t('Payment method'), esc(p.gateway ? p.gateway[0].toUpperCase() + p.gateway.slice(1) : '—')],
        [t('Paid on'), esc(p.paid_at ? fmtDate(p.paid_at, true) : '—')],
      ];
      if (p.current_period_end) rows.push([t('Next renewal'), esc(fmtDate(p.current_period_end))]);
      if (p.failure_reason) rows.push([t('Failure reason'), esc(p.failure_reason)]);
      rows.push([t('Created'), esc(fmtDate(p.created_at, true))]);

      const rowsHtml = rows.map(([label, value]) => `
        <div class="pm-detail-row">
          <span class="pm-detail-label">${label}</span>
          <span class="pm-detail-value">${value}</span>
        </div>`).join('');

      const canPay = dueStatuses.includes(p.payment_status);
      const canDownload = p.payment_status === 'succeeded';

      $('bm-detail-body').innerHTML = `
        ${rowsHtml}
        <div id="bm-detail-alert" class="bm-alert" style="display:none;margin-top:14px"></div>
        <div class="pm-detail-actions">
          ${canPay ? `<button class="bm-btn bm-btn-primary" id="bm-pay-now" type="button"><i class="fa-solid fa-credit-card"></i> ${t('Pay Now')}</button>` : ''}
          ${canDownload ? `<button class="bm-btn bm-btn-outline" id="bm-download-receipt" type="button"><i class="fa-solid fa-download"></i> ${t('Download Invoice')}</button>` : ''}
        </div>`;

      if (canPay) $('bm-pay-now').addEventListener('click', () => payNow(p.id));
      if (canDownload) $('bm-download-receipt').addEventListener('click', () => downloadReceipt(p.id));
    }

    async function payNow(id) {
      const btn = $('bm-pay-now');
      const alertEl = $('bm-detail-alert');
      alertEl.style.display = 'none';
      if (btn) { btn.disabled = true; btn.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> ${t('Starting checkout…')}`; }

      const res = await API.startPaymentCheckout(id);
      const checkoutUrl = res.body?.data?.checkout_url;
      if (res.status !== 200 || !checkoutUrl) {
        showAlert(alertEl, res.body?.message || t('Could not start checkout. Please try again.'));
        if (btn) { btn.disabled = false; btn.innerHTML = `<i class="fa-solid fa-credit-card"></i> ${t('Pay Now')}`; }
        return;
      }

      window.electronAPI.openExternal(checkoutUrl);
      if (btn) {
        btn.disabled = false;
        btn.innerHTML = `<i class="fa-solid fa-arrows-rotate"></i> ${t('Check payment status')}`;
        btn.onclick = () => checkPaymentStatus(id);
      }
      showAlert(alertEl, t('Complete the payment in your browser, then click "Check payment status".'));
    }

    async function checkPaymentStatus(id) {
      const alertEl = $('bm-detail-alert');
      const res = await API.paymentStatus(id);
      if (res.status === 200 && res.body?.data?.payment_status === 'succeeded') {
        await refresh();
        await showDetail(id);
        return;
      }
      showAlert(alertEl, t('Payment not confirmed yet — finish it in the browser window, then check again.'));
    }

    async function downloadReceipt(id) {
      const btn = $('bm-download-receipt');
      const alertEl = $('bm-detail-alert');
      if (btn) { btn.disabled = true; btn.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> ${t('Downloading…')}`; }

      const res = await window.electronAPI.downloadFile(`/auth/payment/${id}/receipt`, `invoice-${id}.pdf`);

      if (btn) { btn.disabled = false; btn.innerHTML = `<i class="fa-solid fa-download"></i> ${t('Download Invoice')}`; }
      if (res.canceled) return;
      if (res.status !== 200) showAlert(alertEl, res.message || t('Could not download the invoice.'));
    }

    requestAnimationFrame(() => el.classList.add('open'));
    $('bm-list').innerHTML = `<div class="pm-loading"><i class="fa-solid fa-spinner fa-spin"></i> ${t('Loading billing history…')}</div>`;
    refresh();
  }

  window.openBillingWindow = openBillingWindow;

  // ── Subscription lock screen ────────────────────────────────────────────
  // Mirrors the full desktop app's lockout: once the subscription payment
  // passes its due date (or a cancelled subscription's paid period ends),
  // Modules/Pos EnsureSubscriptionSettled answers every gated endpoint with
  // 402. We show a blocking overlay that only allows paying (via the Billing
  // window, whose endpoints stay open) or signing out.
  const subLock = { el: null, wasLocked: false };

  function subLockEl() {
    if (subLock.el) return subLock.el;
    const el = document.createElement('div');
    el.className = 'sl-backdrop';
    el.id = 'sl-backdrop';
    el.setAttribute('role', 'alertdialog');
    el.setAttribute('aria-modal', 'true');
    el.setAttribute('aria-labelledby', 'sl-title');
    el.innerHTML = `
      <div class="sl-card">
        <span class="sl-icon"><i class="fa-solid fa-lock"></i></span>
        <h2 id="sl-title"></h2>
        <p id="sl-text"></p>
        <button class="zc-btn primary sl-pay" id="sl-pay" type="button"><i class="fa-solid fa-credit-card"></i> ${t('Pay Now')}</button>
        <p class="sl-contact" id="sl-contact">${t('Contact your business owner to settle this payment.')}</p>
        <button class="sl-signout" id="sl-signout" type="button">${t('Sign Out')}</button>
      </div>`;
    document.body.appendChild(el);
    el.querySelector('#sl-pay').addEventListener('click', openBillingWindow);
    el.querySelector('#sl-signout').addEventListener('click', () => window.electronAPI.logout());
    subLock.el = el;
    return el;
  }

  function applySubscriptionLock(data) {
    const overdue = data?.overdue;
    const ended = !!data?.subscription_ended && !overdue;

    if (!overdue && !ended) {
      if (subLock.el) subLock.el.classList.remove('open');
      document.body.classList.remove('sl-locked');
      // Paid while locked — reload so the screen fetches the data it was denied.
      if (subLock.wasLocked) window.location.reload();
      return;
    }

    const el = subLockEl();
    el.querySelector('#sl-title').textContent = ended ? t('Subscription Ended') : t('Subscription Payment Overdue');
    el.querySelector('#sl-text').textContent = ended
      ? t('Your subscription was cancelled and its paid period has ended. Contact Zeebroo to reactivate your account.')
      : t("Access to Zeebroo POS is on hold because your subscription payment wasn't settled in time. Pay now to restore full access.");
    el.querySelector('#sl-pay').style.display = !ended && overdue.can_pay ? '' : 'none';
    el.querySelector('#sl-contact').style.display = !ended && !overdue.can_pay ? '' : 'none';

    subLock.wasLocked = true;
    document.body.classList.add('sl-locked');
    requestAnimationFrame(() => {
      el.classList.add('open');
      if (!el.contains(document.activeElement) && !document.querySelector('.bm-backdrop')) {
        el.querySelector(overdue?.can_pay ? '#sl-pay' : '#sl-signout').focus();
      }
    });
  }

  // ── Grace-period warning bar ────────────────────────────────────────────
  // Before the lock kicks in (the business's grace days — Payment::gracePeriodDaysFor() — after the payment
  // was created), the server reports the unpaid payment as `payment_due`.
  // Fixed to the bottom so it never pushes the full-height screens around;
  // dismissible for the rest of this session.
  function dueLeftText(dueAtIso) {
    const ms = new Date(dueAtIso).getTime() - Date.now();
    if (!(ms > 0)) return null;
    const hours = Math.max(1, Math.ceil(ms / 3600000));
    if (hours < 24) return t(hours === 1 ? '{n} hour' : '{n} hours', { n: hours });
    const days = Math.ceil(hours / 24);
    return t(days === 1 ? '{n} day' : '{n} days', { n: days });
  }

  function applyDueBar(data) {
    const due = data?.overdue || data?.subscription_ended ? null : data?.payment_due;
    const existing = $('sdb-bar');
    const dismissKey = due ? `subDueDismissed:${due.payment_id}` : null;
    let dismissed = false;
    try { dismissed = !!(dismissKey && sessionStorage.getItem(dismissKey)); } catch (e) {}
    const left = due ? dueLeftText(due.due_at) : null;

    if (!due || !left || dismissed) {
      existing?.remove();
      return;
    }

    const reasons = {
      failed: t('Your last subscription payment failed.'),
      canceled: t('Your subscription checkout was canceled before it completed.'),
    };
    const dueDate = new Date(due.due_at).toLocaleString(i18n.locale, { dateStyle: 'medium', timeStyle: 'short' });
    const amount = `${String(due.currency || '').toUpperCase()} ${(Number(due.amount) || 0).toFixed(2)}`;

    const el = existing || document.createElement('div');
    el.className = 'sdb-bar';
    el.id = 'sdb-bar';
    el.setAttribute('role', 'status');
    el.innerHTML = `
      <span class="sdb-icon"><i class="fa-solid fa-clock"></i></span>
      <div class="sdb-text">
        ${esc(reasons[due.payment_status] || t('Your subscription payment is pending.'))}
        ${t('Please pay {amount} within {left} (by {date}) to avoid your account being locked.', {
          amount: `<b>${esc(amount)}</b>`, left: `<b>${esc(left)}</b>`, date: esc(dueDate),
        })}
        ${due.can_pay ? '' : ' ' + esc(t('Contact your business owner to settle this payment.'))}
      </div>
      ${due.can_pay ? `<button class="sdb-pay" id="sdb-pay" type="button"><i class="fa-solid fa-credit-card"></i> ${t('Pay Now')}</button>` : ''}
      <button class="sdb-close" id="sdb-close" type="button" aria-label="${t('Close')}"><i class="fa-solid fa-xmark"></i></button>`;
    if (!existing) document.body.appendChild(el);

    $('sdb-pay')?.addEventListener('click', openBillingWindow);
    $('sdb-close').addEventListener('click', () => {
      el.remove();
      try { sessionStorage.setItem(dismissKey, '1'); } catch (e) {}
    });
  }

  function applySubscriptionState(data) {
    applySubscriptionLock(data);
    applyDueBar(data);
  }

  async function checkSubscriptionLock() {
    try {
      const res = await API.paymentHistory();
      if (res.status === 200) applySubscriptionState(res.body?.data || {});
    } catch (e) {
      console.error('[subscription-lock] check failed', e);
    }
  }

  window.applySubscriptionLock = applySubscriptionLock;

  // ── Email not verified bar + verify window ──────────────────────────────
  // New sign-ups get a 6-digit code by email (PosAuthApiController verifyEmail /
  // resendEmailVerification). Until it's entered, /auth/me reports
  // email_verification_required and this bar sits at the bottom like the
  // payment-due bar. Dismissible for the rest of this session.
  const EV_DISMISS_KEY = 'emailVerifyDismissed';

  async function checkEmailVerify() {
    try {
      const cfg = await window.electronAPI.getConfig();
      if (cfg.is_cashier) return;
      const res = await API.me();
      if (res.status !== 200) return;
      const user = res.body?.data;
      renderEmailVerifyStatus(user);
      let dismissed = false;
      try { dismissed = !!sessionStorage.getItem(EV_DISMISS_KEY); } catch (e) {}
      if (user?.email_verification_required && !dismissed) applyEmailVerifyBar(user);
      else $('ev-bar')?.remove();
    } catch (e) {
      console.error('[email-verify] check failed', e);
    }
  }

  // "Email" row in the user menu: a Verified badge, or a Verify Now button while the
  // sign-up code is pending. Hidden for older accounts that were never asked to verify.
  function renderEmailVerifyStatus(user) {
    const row = $('um-ev-row');
    if (!row) return;
    const verified = !!user?.email_verified_at;
    const pending = !!user?.email_verification_required;
    if (!verified && !pending) { row.style.display = 'none'; return; }
    row.innerHTML = `
      <i class="fa-solid fa-envelope"></i>
      <div><small>${t('Email')}</small><span>${verified ? t('Verified') : t('Not verified')}</span></div>
      ${verified
        ? `<span class="um-ev-badge"><i class="fa-solid fa-circle-check"></i> ${t('Verified')}</span>`
        : `<button class="um-ev-btn" id="um-ev-open" type="button"><i class="fa-solid fa-envelope-circle-check"></i> ${t('Verify Now')}</button>`}`;
    row.style.display = '';
    $('um-ev-open')?.addEventListener('click', (e) => {
      e.stopPropagation();
      $('user-menu')?.classList.remove('open');
      openEmailVerifyWindow(user);
    });
  }

  function applyEmailVerifyBar(user) {
    const el = $('ev-bar') || document.createElement('div');
    el.className = 'sdb-bar ev-bar';
    el.id = 'ev-bar';
    el.setAttribute('role', 'status');
    el.innerHTML = `
      <span class="sdb-icon"><i class="fa-solid fa-envelope"></i></span>
      <div class="sdb-text">${t('Please verify your email address. We sent a 6-digit code to {email}.', { email: `<b>${esc(user.email)}</b>` })}</div>
      <button class="sdb-pay" id="ev-open" type="button"><i class="fa-solid fa-envelope-circle-check"></i> ${t('Verify Now')}</button>
      <button class="sdb-close" id="ev-close" type="button" aria-label="${t('Close')}"><i class="fa-solid fa-xmark"></i></button>`;
    if (!el.isConnected) document.body.appendChild(el);

    $('ev-open').addEventListener('click', () => openEmailVerifyWindow(user));
    $('ev-close').addEventListener('click', () => {
      el.remove();
      try { sessionStorage.setItem(EV_DISMISS_KEY, '1'); } catch (e) {}
    });
  }

  function openEmailVerifyWindow(user) {
    if ($('ev-backdrop')) return;

    const returnFocusTo = document.activeElement;
    const el = document.createElement('div');
    el.className = 'bm-backdrop';
    el.id = 'ev-backdrop';
    el.setAttribute('role', 'dialog');
    el.setAttribute('aria-modal', 'true');
    el.setAttribute('aria-labelledby', 'ev-title');
    el.innerHTML = `
      <div class="bm-card" style="width:420px">
        <div class="bm-head">
          <span class="bm-head-icon"><i class="fa-solid fa-envelope-circle-check"></i></span>
          <div class="bm-head-text">
            <h2 id="ev-title">${t('Verify Your Email')}</h2>
            <p>${t('Enter the 6-digit code we emailed to {email}. Codes expire after {n} minutes.', { email: esc(user.email), n: user.email_verification_minutes || 15 })}</p>
          </div>
          <button class="bm-close" type="button" aria-label="${t('Close')}"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div id="ev-alert" class="bm-alert" style="display:none"></div>
        <div id="ev-success" class="pf-success" style="display:none"></div>
        <div class="sm-body" style="padding:0 22px 4px;display:block">
          <div class="sm-field-row">
            <label class="sm-field-label" for="ev-otp">${t('6-digit code')}</label>
            <input type="text" id="ev-otp" class="sm-input ev-otp" inputmode="numeric" maxlength="6" autocomplete="one-time-code" placeholder="••••••">
          </div>
          <p class="ev-resend-line">${t("Didn't get it?")} <a id="ev-resend">${t('Send a new code')}</a></p>
        </div>
        <div class="sm-foot">
          <button class="bm-btn bm-btn-outline" id="ev-cancel" type="button">${t('Later')}</button>
          <button class="bm-btn bm-btn-primary" id="ev-submit" type="button"><i class="fa-solid fa-check"></i> ${t('Verify Email')}</button>
        </div>
      </div>`;
    document.body.appendChild(el);

    const otpInput = $('ev-otp');
    const alertBox = $('ev-alert');
    const successBox = $('ev-success');
    const submitBtn = $('ev-submit');

    function showMessage(box, message) {
      alertBox.style.display = 'none';
      successBox.style.display = 'none';
      if (!message) return;
      box.textContent = message;
      box.style.display = box === successBox ? 'flex' : '';
    }

    function apiMessage(res, fallback) {
      if (res?.status === 0) return t("Can't reach the server. Check your internet connection and try again.");
      const errors = res?.body?.errors;
      const first = errors ? [].concat(errors[Object.keys(errors)[0]])[0] : null;
      return t(first || res?.body?.message || fallback);
    }

    function close() {
      document.removeEventListener('keydown', onKey, true);
      el.classList.remove('open');
      setTimeout(() => el.remove(), 200);
      if (returnFocusTo && returnFocusTo.focus) returnFocusTo.focus();
    }

    function onKey(e) {
      if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(); }
    }

    async function submit() {
      const otp = otpInput.value.trim();
      if (!/^\d{6}$/.test(otp)) {
        showMessage(alertBox, t('Enter the 6-digit code from the email.'));
        otpInput.focus();
        return;
      }
      submitBtn.disabled = true;
      submitBtn.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> ${t('Verifying…')}`;
      showMessage(null);
      const res = await API.verifyEmail(otp);
      submitBtn.disabled = false;
      submitBtn.innerHTML = `<i class="fa-solid fa-check"></i> ${t('Verify Email')}`;
      if (res.status !== 200) {
        showMessage(alertBox, res.status === 429 ? t('Too many attempts. Please wait a minute and try again.') : apiMessage(res, 'Something went wrong. Please try again.'));
        return;
      }
      close();
      renderEmailVerifyStatus(res.body?.user || { email_verified_at: new Date().toISOString() });
      // Turn the bar into a short confirmation, then let it go.
      const bar = $('ev-bar');
      if (bar) {
        bar.classList.add('ev-bar--done');
        bar.innerHTML = `<span class="sdb-icon"><i class="fa-solid fa-circle-check"></i></span><div class="sdb-text">${t('Your email has been verified.')}</div>`;
        setTimeout(() => bar.remove(), 4000);
      }
    }

    async function resend() {
      showMessage(null);
      const res = await API.resendEmailVerification();
      if (res.status !== 200) {
        showMessage(alertBox, apiMessage(res, 'Could not send the code. Please try again.'));
        return;
      }
      showMessage(successBox, t('A new code has been sent to your email.'));
      otpInput.focus();
    }

    otpInput.addEventListener('input', () => { otpInput.value = otpInput.value.replace(/\D/g, '').slice(0, 6); });
    otpInput.addEventListener('keydown', (e) => { if (e.key === 'Enter') submit(); });
    submitBtn.addEventListener('click', submit);
    $('ev-resend').addEventListener('click', resend);
    $('ev-cancel').addEventListener('click', close);
    el.querySelector('.bm-close').addEventListener('click', close);
    el.addEventListener('mousedown', (e) => { if (e.target === el) close(); });
    document.addEventListener('keydown', onKey, true);

    requestAnimationFrame(() => { el.classList.add('open'); otpInput.focus(); });
  }

  if ($('user-menu')) window.addEventListener('DOMContentLoaded', checkEmailVerify);

  // Reactive: any gated call returning 402 locks immediately (see api.js).
  window.addEventListener('api-payment-overdue', (e) => {
    const body = e.detail || {};
    applySubscriptionLock({ overdue: { payment_id: body.payment_id, due_at: body.due_at, can_pay: !!body.can_pay } });
  });
  window.addEventListener('api-subscription-ended', () => applySubscriptionLock({ subscription_ended: true }));

  // While locked, swallow keyboard shortcuts (F12 checkout etc.) unless the
  // key is meant for the lock screen itself or the Billing / confirm dialogs.
  window.addEventListener('keydown', (e) => {
    if (!document.body.classList.contains('sl-locked')) return;
    if (document.querySelector('.bm-backdrop, .zc-backdrop')) return;
    if (e.target.closest?.('#sl-backdrop') && ['Tab', 'Enter', ' '].includes(e.key)) return;
    e.preventDefault();
    e.stopImmediatePropagation();
  }, true);

  // Coming back from the browser checkout — re-check so the lock lifts.
  window.addEventListener('focus', () => {
    if (document.body.classList.contains('sl-locked')) checkSubscriptionLock();
  });

  // Proactive check on every signed-in screen (not the login window).
  // Deferred so api.js has loaded regardless of script order.
  if ($('user-menu')) window.addEventListener('DOMContentLoaded', checkSubscriptionLock);

  // ── Settings window (Business profile + Accounts) ───────────────────────
  // Trimmed version of the full desktop app's Settings modal, backed by the
  // same Modules/Pos `online/settings` endpoint (Modules/Pos/routes/api.php).
  function openSettingsWindow() {
    if ($('sm-backdrop')) return;

    const returnFocusTo = document.activeElement;
    let logoUrl = '';
    let logoBusy = false;
    const brm = { branches: [], selected: null, loaded: false };

    const el = document.createElement('div');
    el.className = 'sm-backdrop';
    el.id = 'sm-backdrop';
    el.setAttribute('role', 'dialog');
    el.setAttribute('aria-modal', 'true');
    el.setAttribute('aria-labelledby', 'sm-title');
    el.innerHTML = `
      <div class="sm-card">
        <div class="sm-head">
          <span class="sm-head-icon"><i class="fa-solid fa-gear"></i></span>
          <div class="sm-head-text">
            <h2 id="sm-title">${t('Settings')}</h2>
            <p>${t('Manage your business and POS settings')}</p>
          </div>
          <button class="sm-close" type="button" aria-label="${t('Close')}"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div id="sm-alert" class="bm-alert" style="display:none"></div>
        <div class="sm-body">
          <nav class="sm-nav">
            <button class="sm-nav-item active" type="button" data-sm-tab="business"><i class="fa-solid fa-building"></i><span>${t('Business')}</span></button>
            <button class="sm-nav-item" type="button" data-sm-tab="general"><i class="fa-solid fa-sliders"></i><span>${t('General')}</span></button>
            <button class="sm-nav-item" type="button" data-sm-tab="accounts"><i class="fa-solid fa-building-columns"></i><span>${t('Accounts')}</span></button>
            <button class="sm-nav-item" type="button" data-sm-tab="branches"><i class="fa-solid fa-code-branch"></i><span>${t('Branches')}</span></button>
            <button class="sm-nav-item" type="button" data-sm-tab="receipt"><i class="fa-solid fa-receipt"></i><span>${t('Receipt Setting')}</span></button>
            <button class="sm-nav-item" type="button" data-sm-tab="invoice-setup"><i class="fa-solid fa-file-invoice"></i><span>${t('Invoice Setup')}</span></button>
            <button class="sm-nav-item" type="button" data-sm-tab="quotation-setup"><i class="fa-solid fa-file-pen"></i><span>${t('Quotation Setup')}</span></button>
            <button class="sm-nav-item" type="button" data-sm-tab="printer"><i class="fa-solid fa-print"></i><span>${t('Printer')}</span></button>
          </nav>
          <div class="sm-content">
            <div class="sm-panel" id="sm-tab-business">
              <div class="sm-section-label"><i class="fa-solid fa-building"></i> ${t('Business Profile')}</div>
              <div class="sm-field-row">
                <label class="sm-field-label" for="sm-biz-name">${t('Business Name')}</label>
                <input type="text" id="sm-biz-name" class="sm-input" placeholder="${t('Your business name')}">
              </div>
              <div class="sm-field-row">
                <label class="sm-field-label">${t('Business Logo')}</label>
                <div class="sm-logo-row">
                  <div class="sm-logo-preview" id="sm-logo-preview"><i class="fa-solid fa-image"></i></div>
                  <div class="sm-logo-btns">
                    <button class="bm-btn bm-btn-outline" id="sm-logo-choose" type="button"><i class="fa-solid fa-folder-open"></i> ${t('Choose image')}</button>
                    <button class="bm-btn bm-btn-outline sm-logo-remove" id="sm-logo-remove" type="button" title="${t('Remove logo')}" style="display:none"><i class="fa-solid fa-trash"></i></button>
                  </div>
                </div>
              </div>
              <div class="sm-field-2col">
                <div>
                  <label class="sm-field-label" for="sm-currency">${t('Currency')}</label>
                  <input type="text" id="sm-currency" class="sm-input" maxlength="10" placeholder="e.g. USD, EUR, LKR">
                  <span class="sm-hint">${t('3-letter currency code')}</span>
                </div>
                <div>
                  <label class="sm-field-label" for="sm-timezone">${t('Timezone')}</label>
                  <input type="text" id="sm-timezone" class="sm-input" placeholder="e.g. Asia/Colombo">
                  <span class="sm-hint">${t('IANA timezone identifier')}</span>
                </div>
              </div>
              <div class="sm-field-row">
                <label class="sm-field-label">${t('Currency Position')}</label>
                <div class="sm-currpos-row">
                  <label class="sm-radio-card" id="sm-currpos-before-card">
                    <input type="radio" name="sm-currency-position" id="sm-currpos-before" value="before">
                    <span class="sm-radio-card-label">${t('Before amount')}</span>
                    <span class="sm-radio-card-preview" id="sm-currpos-before-preview">LKR 400.00</span>
                  </label>
                  <label class="sm-radio-card" id="sm-currpos-after-card">
                    <input type="radio" name="sm-currency-position" id="sm-currpos-after" value="after" checked>
                    <span class="sm-radio-card-label">${t('After amount')}</span>
                    <span class="sm-radio-card-preview" id="sm-currpos-after-preview">400.00 LKR</span>
                  </label>
                </div>
                <span class="sm-hint">${t('Where the currency code appears on prices, receipts and invoices')}</span>
              </div>
            </div>
            <div class="sm-panel" id="sm-tab-general" style="display:none">
              <div class="sm-section">
                <div class="sm-section-label"><i class="fa-solid fa-hand-pointer"></i> ${t('POS Layout')}</div>
                <div class="sm-field-row">
                  <label class="sm-field-label" for="sm-pos-layout">${t('POS Layout')}</label>
                  <select id="sm-pos-layout" class="sm-select">
                    <option value="default">${t('Default')}</option>
                    <option value="touch">${t('Touch POS (tile screen with large buttons for touch screens)')}</option>
                  </select>
                  <span class="sm-hint">${t('Saved on this device only, so a touch-screen till and an office PC can each use their own layout.')}</span>
                </div>
              </div>
              <div class="sm-section">
                <div class="sm-section-label"><i class="fa-solid fa-receipt"></i> ${t('Receipts')}</div>
                <div class="sm-field-row">
                  <label class="sm-field-label" for="sm-receipt-mode">${t('POS Receipt / Invoice Mode')}</label>
                  <select id="sm-receipt-mode" class="sm-select">
                    <option value="bill">${t('Bill Printing — thermal receipt after each sale')}</option>
                    <option value="invoice">${t('Invoice — create & print a formal invoice after each sale')}</option>
                  </select>
                  <span class="sm-hint">${t('Controls what is generated after a POS sale is completed')}</span>
                </div>
              </div>
              <div class="sm-section">
                <div class="sm-section-label"><i class="fa-solid fa-star"></i> ${t('Featured Items')}</div>
                <div class="sm-field-2col">
                  <div>
                    <label class="sm-field-label" for="sm-featured-products">${t('Featured products limit')}</label>
                    <input type="number" id="sm-featured-products" class="sm-input" min="0" max="200" placeholder="0">
                    <span class="sm-hint">${t('0 = disabled')}</span>
                  </div>
                  <div>
                    <label class="sm-field-label" for="sm-featured-categories">${t('Featured categories limit')}</label>
                    <input type="number" id="sm-featured-categories" class="sm-input" min="0" max="200" placeholder="0">
                    <span class="sm-hint">${t('0 = disabled')}</span>
                  </div>
                </div>
              </div>
              <div class="sm-section">
                <div class="sm-section-label"><i class="fa-solid fa-cash-register"></i> ${t('Checkout')}</div>
                <div class="sm-toggle-row">
                  <div class="sm-toggle-info">
                    <span class="sm-toggle-name">${t('Discount field')}</span>
                    <span class="sm-toggle-desc">${t('Show a discount % input in the checkout panel')}</span>
                  </div>
                  <label class="sm-switch"><input type="checkbox" id="sm-discount-field"><span class="sm-switch-track"></span></label>
                </div>
                <div class="sm-toggle-row">
                  <div class="sm-toggle-info">
                    <span class="sm-toggle-name">${t('Checkout confirmation')}</span>
                    <span class="sm-toggle-desc">${t('Show a summary dialog to confirm before completing every sale')}</span>
                  </div>
                  <label class="sm-switch"><input type="checkbox" id="sm-checkout-modal"><span class="sm-switch-track"></span></label>
                </div>
                <div class="sm-field-row">
                  <label class="sm-field-label" for="sm-stock-mode">${t('Stock batch selection')}</label>
                  <select id="sm-stock-mode" class="sm-select">
                    <option value="fifo">${t('Automatic — First In, First Out (FIFO)')}</option>
                    <option value="choose">${t('Choose batch manually at checkout')}</option>
                    <option value="last_price">${t('Use latest batch (last price update)')}</option>
                  </select>
                  <span class="sm-hint">${t('How the system picks which stock batch to deduct when a product has multiple batches')}</span>
                </div>
                <div class="sm-toggle-row">
                  <div class="sm-toggle-info">
                    <span class="sm-toggle-name">${t('Set price at checkout')}</span>
                    <span class="sm-toggle-desc">${t('Ask for a custom unit price before each product is added to the cart')}</span>
                  </div>
                  <label class="sm-switch"><input type="checkbox" id="sm-choose-price"><span class="sm-switch-track"></span></label>
                </div>
                <div class="sm-toggle-row">
                  <div class="sm-toggle-info">
                    <span class="sm-toggle-name">${t('Product variants')}</span>
                    <span class="sm-toggle-desc">${t('Sell products in options like color or size, each with its own SKU, price and stock')}</span>
                  </div>
                  <label class="sm-switch"><input type="checkbox" id="sm-product-variants"><span class="sm-switch-track"></span></label>
                </div>
                <div class="sm-toggle-row">
                  <div class="sm-toggle-info">
                    <span class="sm-toggle-name">${t('Installment sales')}</span>
                    <span class="sm-toggle-desc">${t('Sell products in installments at the POS and collect the payments (Installments tab)')}</span>
                  </div>
                  <label class="sm-switch"><input type="checkbox" id="sm-installments-enabled"><span class="sm-switch-track"></span></label>
                </div>
              </div>
            </div>
            <div class="sm-panel" id="sm-tab-accounts" style="display:none">
              <div class="sm-section-label"><i class="fa-solid fa-coins"></i> ${t('Payment Accounts')}</div>
              <div class="sm-field-row">
                <label class="sm-field-label" for="sm-settlement-mode">${t('Payment settlement mode')}</label>
                <select id="sm-settlement-mode" class="sm-select" disabled>
                  <option value="immediate">${t('Immediate — settle per sale')}</option>
                  <option value="end_of_day" selected>${t('End of day — batch settlement')}</option>
                </select>
                <span class="sm-hint">${t('Payments are settled at the end of day. This setting cannot be changed.')}</span>
              </div>
              <div class="sm-field-row">
                <label class="sm-field-label" for="sm-grn-payment-source">${t('Default Pay From (purchases)')}</label>
                <select id="sm-grn-payment-source" class="sm-select" disabled>
                  <option value="expense" selected>${t('Business Expense (no account)')}</option>
                  <option value="account">${t('Bank / Cash Account')}</option>
                </select>
                <span class="sm-hint">${t('Cash purchases (Goods Receive) are always paid as a Business Expense on this app. This setting cannot be changed.')}</span>
              </div>
            </div>
            <div class="sm-panel" id="sm-tab-branches" style="display:none">
              <div class="brm-toolbar">
                <div class="brm-toolbar-left">
                  <i class="fa-solid fa-code-branch"></i>
                  <span class="sm-section-label" style="margin:0">${t('Branches')}</span>
                  <span class="pm-badge info" id="brm-count">0</span>
                </div>
                <button class="bm-btn bm-btn-primary" id="brm-add-btn" type="button">
                  <i class="fa-solid fa-plus"></i> ${t('Add Branch')}
                </button>
              </div>
              <div class="brm-body">
                <div class="brm-list-col" id="brm-list">
                  <div class="pm-loading"><i class="fa-solid fa-spinner fa-spin"></i> ${t('Loading branches…')}</div>
                </div>
                <div class="brm-detail-col" id="brm-detail">
                  <div class="brm-detail-empty">
                    <i class="fa-solid fa-code-branch"></i>
                    <p>${t('Select a branch to view its details')}</p>
                  </div>
                </div>
              </div>
            </div>
            <div class="sm-panel" id="sm-tab-printer" style="display:none">
              <div class="sm-section">
                <div class="sm-section-label"><i class="fa-solid fa-print"></i> ${t('Thermal Printer')}</div>
                <div class="sm-field-row">
                  <label class="sm-field-label" for="sm-printer-name">${t('Printer')}</label>
                  <div style="display:flex;gap:8px">
                    <select id="sm-printer-name" class="sm-select" style="flex:1"></select>
                    <button class="bm-btn bm-btn-outline" id="sm-printer-refresh" type="button" title="${t('Refresh printers')}"><i class="fa-solid fa-rotate"></i></button>
                  </div>
                  <span class="sm-hint">${t('Select your XP-80T or other thermal printer. It must be installed as a system printer first.')}</span>
                </div>
                <div class="sm-field-row">
                  <label class="sm-field-label" for="sm-printer-mode">${t('Print Mode')}</label>
                  <select id="sm-printer-mode" class="sm-select">
                    <option value="escpos">${t('ESC/POS Direct — recommended for XP-80T & all thermal printers')}</option>
                    <option value="html">${t('HTML Window — for document / laser printers')}</option>
                  </select>
                  <span class="sm-hint" id="sm-printer-mode-hint">${t('ESC/POS sends raw commands directly — no Windows driver rendering conflicts')}</span>
                </div>
                <div class="sm-field-row">
                  <label class="sm-field-label" for="sm-printer-paper">${t('Paper Width')}</label>
                  <select id="sm-printer-paper" class="sm-select">
                    <option value="80">${t('80 mm — standard thermal roll (XP-80T)')}</option>
                    <option value="58">${t('58 mm — small thermal roll')}</option>
                  </select>
                  <span class="sm-hint">${t('Must match the paper roll loaded in your printer')}</span>
                </div>
                <div class="sm-toggle-row">
                  <div class="sm-toggle-info">
                    <span class="sm-toggle-name">${t('Silent print')}</span>
                    <span class="sm-toggle-desc">${t('Applies in HTML Window mode — ESC/POS always prints silently')}</span>
                  </div>
                  <label class="sm-switch"><input type="checkbox" id="sm-printer-silent" checked><span class="sm-switch-track"></span></label>
                </div>
                <div class="sm-toggle-row">
                  <div class="sm-toggle-info">
                    <span class="sm-toggle-name">${t('Show receipt preview after sale')}</span>
                    <span class="sm-toggle-desc">${t('Turn off to print the bill automatically when a sale is completed (no preview popup). With no printer selected it goes to the Windows default printer.')}</span>
                  </div>
                  <label class="sm-switch"><input type="checkbox" id="sm-printer-preview" checked><span class="sm-switch-track"></span></label>
                </div>
              </div>
              <div class="sm-section">
                <div class="sm-section-label"><i class="fa-solid fa-circle-check"></i> ${t('Test Print')}</div>
                <div style="display:flex;gap:8px;flex-wrap:wrap">
                  <button class="bm-btn bm-btn-outline" id="sm-printer-test" type="button"><i class="fa-solid fa-print"></i> ${t('Test Print')}</button>
                </div>
                <span class="sm-hint" id="sm-printer-status" style="display:block;margin-top:8px">${t('Prints a sample receipt with dummy products at the selected paper width.')}</span>
              </div>
            </div>
          </div>
        </div>
        <div class="sm-foot">
          <button class="bm-btn bm-btn-outline" id="sm-cancel" type="button">${t('Cancel')}</button>
          <button class="bm-btn bm-btn-primary" id="sm-save" type="button"><i class="fa-solid fa-floppy-disk"></i> ${t('Save settings')}</button>
        </div>
      </div>`;
    document.body.appendChild(el);

    function close() {
      document.removeEventListener('keydown', onKey, true);
      el.classList.remove('open');
      setTimeout(() => el.remove(), 200);
      if (returnFocusTo && returnFocusTo.focus) returnFocusTo.focus();
    }

    function onKey(e) {
      if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(); }
    }

    el.querySelector('.sm-close').addEventListener('click', close);
    el.querySelector('#sm-cancel').addEventListener('click', close);
    el.addEventListener('mousedown', (e) => { if (e.target === el) close(); });
    document.addEventListener('keydown', onKey, true);

    const tabs = Array.from(el.querySelectorAll('.sm-nav-item'));
    tabs.forEach((btn) => btn.addEventListener('click', () => {
      if (btn.dataset.smTab === 'receipt') {
        close();
        openReceiptLayoutWindow();
        return;
      }
      if (btn.dataset.smTab === 'invoice-setup') {
        close();
        openInvoiceSetupWindow();
        return;
      }
      if (btn.dataset.smTab === 'quotation-setup') {
        close();
        openInvoiceSetupWindow('quotation');
        return;
      }
      tabs.forEach((b) => b.classList.toggle('active', b === btn));
      el.querySelectorAll('.sm-panel').forEach((p) => { p.style.display = 'none'; });
      $(`sm-tab-${btn.dataset.smTab}`).style.display = '';
      if (btn.dataset.smTab === 'branches' && !brm.loaded) loadBranches();
      if (btn.dataset.smTab === 'printer' && !prn.loaded) loadPrinterSettings();
    }));

    // ── Printer tab — local (per device) config via main.js, not the server ──
    const prn = { loaded: false };
    const RP = window.ReceiptPrinter;

    async function loadPrinterSettings() {
      const statusEl = $('sm-printer-status');
      statusEl.textContent = t('Loading printers…');
      const [printers, cfg] = await Promise.all([
        window.electronAPI.getPrinters(),
        window.electronAPI.getPrinterConfig(),
      ]).catch(() => [[], { name: '', silent: true, paperWidth: 80, mode: 'escpos', showPreview: true }]);

      const sel = $('sm-printer-name');
      sel.innerHTML = `<option value="">${esc(t('— No printer selected (preview before printing) —'))}</option>` +
        printers.map((p) => `<option value="${esc(p.name)}"${p.name === cfg.name ? ' selected' : ''}>${esc(p.displayName)}${p.isDefault ? ` (${esc(t('default'))})` : ''}</option>`).join('');
      if (!printers.length) sel.innerHTML += `<option disabled>${esc(t('No printers found — install your printer driver first'))}</option>`;
      $('sm-printer-mode').value = cfg.mode === 'html' ? 'html' : 'escpos';
      updateModeHint();
      $('sm-printer-paper').value = String(cfg.paperWidth === 58 ? 58 : 80);
      $('sm-printer-silent').checked = cfg.silent !== false;
      $('sm-printer-preview').checked = cfg.showPreview !== false;
      prn.loaded = true;
      statusEl.textContent = printers.length
        ? t('{count} printer(s) found', { count: printers.length })
        : t('No printers found — install your XP-80T driver and reconnect USB');
    }

    function printerFormCfg() {
      return {
        name: $('sm-printer-name').value || '',
        mode: $('sm-printer-mode').value || 'escpos',
        silent: $('sm-printer-silent').checked,
        paperWidth: Number($('sm-printer-paper').value) === 58 ? 58 : 80,
        showPreview: $('sm-printer-preview').checked,
      };
    }

    // Only once the tab was opened — otherwise the empty fields would wipe the saved printer
    async function savePrinterSettings() {
      if (!prn.loaded) return;
      await window.electronAPI.setPrinterConfig(printerFormCfg());
    }

    function updateModeHint() {
      $('sm-printer-mode-hint').textContent = $('sm-printer-mode').value === 'html'
        ? t('HTML Window prints through the Windows printer driver — uses the paper size set in the driver')
        : t('ESC/POS sends raw commands directly — no Windows driver rendering conflicts');
    }

    $('sm-printer-mode').addEventListener('change', updateModeHint);
    $('sm-printer-refresh').addEventListener('click', loadPrinterSettings);
    $('sm-printer-name').addEventListener('change', (e) => {
      if (RP.isVirtual(e.target.value)) {
        $('sm-printer-status').textContent = t('"{name}" is a virtual printer — it saves a file and always asks for a file name. Receipts will use HTML mode for it. Select your XP-80T for real, automatic printing.', { name: e.target.value });
      }
    });

    // Test Print — a sample receipt with dummy products at the chosen width,
    // using the form's current (even unsaved) printer choices.
    $('sm-printer-test').addEventListener('click', async () => {
      const cfg = printerFormCfg();
      const cur = ($('sm-currency').value || 'LKR').trim().toUpperCase() || 'LKR';
      const before = $('sm-currpos-before').checked;
      const fmt = (n) => { const a = Number(n).toFixed(2); return before ? `${cur} ${a}` : `${a} ${cur}`; };
      const biz = $('sm-biz-name').value.trim() || 'Zeebroo POS Lite';
      const items = [
        { name: 'Wireless Mouse', qty: 2, price: 1250, total: 2500, discount: 0 },
        { name: 'USB-C Charging Cable 1m (Braided)', qty: 1, price: 850, total: 850, discount: 0 },
        { name: 'A4 Paper Ream 500 Sheets', qty: 3, price: 1650, total: 4950, discount: 0 },
        { name: 'Notebook A5 Ruled', qty: 4, price: 500, total: 1500, discount: 500 },
        { name: 'Ballpoint Pen Blue', qty: 10, price: 45, total: 450, discount: 0 },
      ];
      const subtotal = 10250, discount = 250, total = 10000, tendered = 10500, change = 500;
      const now = new Date().toLocaleString();
      const note = `${t('Test print')} · ${cfg.name || t('No printer (preview)')} · ${cfg.paperWidth}mm`;

      const rows = items.map((it) => `<tr>
          <td><div class="rd-item-name">${esc(it.name)}</div></td>
          <td class="rd-center-col">${it.qty}</td>
          <td class="rd-right rd-col-price">${esc(fmt(it.price))}</td>
          <td class="rd-center-col rd-col-disc${it.discount ? ' rd-discount' : ''}">${it.discount ? '25%' : '-'}</td>
          <td class="rd-right"><strong>${esc(fmt(it.total))}</strong></td>
        </tr>`).join('');
      const html = `<!DOCTYPE html><html><head><meta charset="utf-8"><title>TEST-0001</title><style>${RP.docStyles(cfg.paperWidth)}</style></head><body>
        <div class="rd-center"><div class="rd-business">${esc(biz)}</div><div class="rd-meta" style="font-style:italic">${esc(t('TEST PRINT'))}</div></div>
        <hr>
        <div class="rd-row"><span>${t('Receipt #')}</span><strong>TEST-0001</strong></div>
        <div class="rd-row"><span>${t('Date & Time')}</span><strong>${esc(now)}</strong></div>
        <div class="rd-row"><span>${t('Payment')}</span><strong>${t('Cash')}</strong></div>
        <div class="rd-row"><span>${t('Customer')}</span><strong>${t('Walk-in Customer')}</strong></div>
        <hr>
        <table>
          <thead><tr><th>${t('Item')}</th><th class="rd-center-col">${t('Qty')}</th><th class="rd-right rd-col-price">${t('Price')}</th><th class="rd-center-col rd-col-disc">${t('Disc')}</th><th class="rd-right">${t('Amount')}</th></tr></thead>
          <tbody>${rows}</tbody>
        </table>
        <hr>
        <div class="rd-row"><span>${tReceipt('Subtotal')}</span><span>${esc(fmt(subtotal))}</span></div>
        <div class="rd-row"><span>${tReceipt('Discount')}</span><span>&minus;${esc(fmt(discount))}</span></div>
        <div class="rd-row rd-total"><span>${tReceipt('Total')}</span><span>${esc(fmt(total))}</span></div>
        <div class="rd-row"><span>${t('Cash Received')}</span><span>${esc(fmt(tendered))}</span></div>
        <div class="rd-row"><span>${t('Change')}</span><span>${esc(fmt(change))}</span></div>
        <hr><div class="rd-note">${esc(note)}</div>
        <hr><div class="rd-footer">${t('Thank you for your purchase!')}</div>
      </body></html>`;

      const escpos = {
        businessName: biz, header: 'TEST PRINT', footer: 'Thank you for your purchase!',
        currency: cur, currencyPosition: before ? 'before' : 'after',
        saleNumber: 'TEST-0001', date: now, customer: 'Walk-in Customer', cashier: '',
        items, subtotal, discount, total, tendered, change, paymentMethod: 'Cash', notes: note,
      };

      const btn = $('sm-printer-test');
      btn.disabled = true;
      const res = await RP.print({ html, escpos, cfg });
      btn.disabled = false;
      if (res.cancelled) return;
      $('sm-printer-status').textContent = res.ok
        ? (cfg.name ? t('Test page sent to "{name}"', { name: cfg.name }) : t('Preview opened — use its Print button'))
        : res.message;
    });

    function brmFmtDate(str) {
      if (!str) return '—';
      const d = new Date(str);
      if (isNaN(d.getTime())) return '—';
      return d.toLocaleDateString(i18n.locale, { dateStyle: 'medium' });
    }

    async function loadBranches() {
      $('brm-list').innerHTML = `<div class="pm-loading"><i class="fa-solid fa-spinner fa-spin"></i> ${t('Loading branches…')}</div>`;
      const res = await API.branches();
      if (res.status !== 200) {
        $('brm-list').innerHTML = `<div class="pm-empty">${esc(res.body?.message || t('Could not load branches.'))}</div>`;
        return;
      }
      brm.branches = res.body?.data || [];
      brm.loaded = true;
      renderBranchList();
    }

    function renderBranchList() {
      $('brm-count').textContent = String(brm.branches.length);
      const list = $('brm-list');
      if (!brm.branches.length) {
        list.innerHTML = `<div class="pm-empty">${t('No branches yet. Add your first branch to get started.')}</div>`;
        return;
      }
      list.innerHTML = brm.branches.map((b) => `
        <div class="pm-row brm-row${brm.selected?.id === b.id ? ' active' : ''}" data-brm-id="${b.id}">
          <div class="brm-row-icon"><i class="fa-solid fa-code-branch"></i></div>
          <div class="pm-row-body">
            <div class="pm-row-plan">${esc(b.name)}</div>
            <div class="pm-row-meta">${esc(b.address || b.phone || b.email || t('No details set'))}</div>
          </div>
          <span class="pm-badge ${b.is_active ? 'success' : 'neutral'}">${b.is_active ? t('Active') : t('Inactive')}</span>
        </div>`).join('');
      list.querySelectorAll('.brm-row').forEach((row) => {
        row.addEventListener('click', () => {
          const branch = brm.branches.find((b) => String(b.id) === row.dataset.brmId);
          if (branch) selectBranch(branch);
        });
      });
    }

    function selectBranch(branch) {
      brm.selected = branch;
      renderBranchList();
      renderBranchDetail(branch);
    }

    function renderBranchDetail(b) {
      $('brm-detail').innerHTML = `
        <div class="brm-detail-head">
          <div class="brm-detail-icon"><i class="fa-solid fa-code-branch"></i></div>
          <div class="brm-detail-meta">
            <div class="brm-detail-name">${esc(b.name)}</div>
            <div class="brm-detail-sub">${esc(b.address || t('No address set'))}</div>
            <div class="brm-detail-added"><i class="fa-solid fa-calendar-days"></i> ${t('Added {date}', { date: brmFmtDate(b.created_at) })}</div>
          </div>
          <span class="pm-badge ${b.is_active ? 'success' : 'neutral'}">${b.is_active ? t('Active') : t('Inactive')}</span>
        </div>
        <div class="brm-detail-actions">
          <button class="bm-btn bm-btn-outline" id="brm-edit-btn" type="button"><i class="fa-solid fa-pen"></i> ${t('Edit Branch')}</button>
        </div>
        <div class="brm-detail-section">
          <div class="sm-section-label" style="margin:0 0 6px">${t('Contact')}</div>
          <div class="brm-detail-row"><span>${t('Phone')}</span><b>${esc(b.phone || '—')}</b></div>
          <div class="brm-detail-row"><span>${t('Email')}</span><b>${esc(b.email || '—')}</b></div>
        </div>
        ${b.description ? `<div class="brm-detail-section"><div class="sm-section-label" style="margin:0 0 6px">${t('Description')}</div><p class="brm-detail-desc">${esc(b.description)}</p></div>` : ''}
        <div class="brm-detail-actions">
          <button class="bm-btn bm-btn-outline" id="brm-delete-btn" type="button" style="color:#dc2626;border-color:#f5c6c6"><i class="fa-solid fa-trash"></i> ${t('Delete')}</button>
        </div>`;
      $('brm-edit-btn').addEventListener('click', () => openBranchFormModal(b, onBranchSaved));
      $('brm-delete-btn').addEventListener('click', () => removeBranch(b));
    }

    async function onBranchSaved(savedBranch) {
      await loadBranches();
      const match = brm.branches.find((x) => x.id === savedBranch.id) || savedBranch;
      selectBranch(match);
      window.__refreshBranchSwitcher?.();
    }

    async function removeBranch(branch) {
      const ok = await zeebrooConfirm(
        t('Delete "{name}"? This cannot be undone.', { name: branch.name }),
        { okText: t('Delete'), tone: 'danger' }
      );
      if (!ok) return;
      const res = await API.branchRemove(branch.id);
      if (res.status !== 200 && res.status !== 204) {
        await zeebrooAlert(res.body?.message || t('Could not delete this branch.'));
        return;
      }
      brm.selected = null;
      await loadBranches();
      $('brm-detail').innerHTML = `
        <div class="brm-detail-empty">
          <i class="fa-solid fa-code-branch"></i>
          <p>${t('Select a branch to view its details')}</p>
        </div>`;
      window.__refreshBranchSwitcher?.();
    }

    $('brm-add-btn').addEventListener('click', () => openBranchFormModal(null, onBranchSaved));

    function currencyCode() {
      return ($('sm-currency').value || 'LKR').trim().toUpperCase() || 'LKR';
    }
    function renderCurrPos() {
      const before = $('sm-currpos-before').checked;
      $('sm-currpos-before-card').classList.toggle('selected', before);
      $('sm-currpos-after-card').classList.toggle('selected', !before);
      $('sm-currpos-before-preview').textContent = `${currencyCode()} 400.00`;
      $('sm-currpos-after-preview').textContent = `400.00 ${currencyCode()}`;
    }
    el.querySelectorAll('input[name="sm-currency-position"]').forEach((r) => r.addEventListener('change', renderCurrPos));
    $('sm-currency').addEventListener('input', renderCurrPos);

    function renderLogo() {
      $('sm-logo-preview').innerHTML = logoUrl ? `<img src="${esc(logoUrl)}" alt="${t('Logo')}">` : '<i class="fa-solid fa-image"></i>';
      $('sm-logo-remove').style.display = logoUrl ? '' : 'none';
    }

    function showAlert(msg, tone) {
      const a = $('sm-alert');
      a.textContent = msg;
      a.style.background = tone === 'success' ? '#dcfce7' : '#fef2f2';
      a.style.color = tone === 'success' ? '#15803d' : '#b91c1c';
      a.style.display = 'block';
    }

    async function chooseLogo() {
      if (logoBusy) return;
      const result = await window.electronAPI.showOpenDialog({
        title: t('Select Image'),
        filters: [{ name: t('Images'), extensions: ['jpg', 'jpeg', 'png', 'gif', 'webp'] }],
        properties: ['openFile'],
      });
      if (result.canceled || !result.filePaths.length) return;

      logoBusy = true;
      const btn = $('sm-logo-choose');
      const originalHtml = btn.innerHTML;
      btn.disabled = true;
      btn.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> ${t('Uploading…')}`;

      const res = await window.electronAPI.apiUpload('/online/file-manager/upload', result.filePaths[0]);

      btn.disabled = false;
      btn.innerHTML = originalHtml;
      logoBusy = false;

      if (res.status === 201 && res.body?.data?.length) {
        logoUrl = res.body.data[0].url;
        renderLogo();
      } else {
        showAlert(res.body?.message || t('Could not upload the logo.'));
      }
    }

    $('sm-logo-choose').addEventListener('click', chooseLogo);
    $('sm-logo-remove').addEventListener('click', () => { logoUrl = ''; renderLogo(); });

    async function load() {
      const res = await API.settingsGet();
      if (res.status !== 200) {
        showAlert(res.body?.message || t('Could not load settings.'));
        return;
      }
      const d = res.body?.data || {};
      $('sm-biz-name').value = d.business_name || '';
      $('sm-currency').value = d.currency || '';
      $('sm-timezone').value = d.timezone || '';
      $(d.currency_position === 'before' ? 'sm-currpos-before' : 'sm-currpos-after').checked = true;
      logoUrl = d.business_logo_url || '';
      renderLogo();
      renderCurrPos();
      $('sm-settlement-mode').value = 'end_of_day';
      $('sm-grn-payment-source').value = 'expense';
      $('sm-receipt-mode').value = d.receipt_mode || 'bill';
      $('sm-featured-products').value = d.featured_products_limit || 0;
      $('sm-featured-categories').value = d.featured_categories_limit || 0;
      $('sm-discount-field').checked = !!d.discount_field_enabled;
      $('sm-checkout-modal').checked = !!d.checkout_modal_enabled;
      $('sm-stock-mode').value = d.stock_selection_mode || 'fifo';
      $('sm-choose-price').checked = !!d.choose_price;
      $('sm-product-variants').checked = !!d.product_variants_enabled;
      $('sm-installments-enabled').checked = d.installments_enabled !== false;
      const cfg = await window.electronAPI.getConfig().catch(() => null);
      $('sm-pos-layout').value = cfg?.pos_layout === 'touch' ? 'touch' : 'default';
    }

    async function save() {
      const btn = $('sm-save');
      const originalHtml = btn.innerHTML;
      btn.disabled = true;
      btn.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> ${t('Saving…')}`;
      $('sm-alert').style.display = 'none';

      // Printer config is local to this device — saved independently of the server settings
      await savePrinterSettings().catch(() => showAlert(t('Could not save printer settings.')));
      // POS layout is local to this device as well
      await setPosLayout($('sm-pos-layout').value).catch(() => {});

      const payload = {
        business_name: $('sm-biz-name').value.trim(),
        currency: $('sm-currency').value.trim(),
        timezone: $('sm-timezone').value.trim(),
        currency_position: $('sm-currpos-before').checked ? 'before' : 'after',
        business_logo_url: logoUrl || '',
        payment_settlement_mode: 'end_of_day',
        grn_payment_source: 'expense',
        receipt_mode: $('sm-receipt-mode').value,
        featured_products_limit: Number($('sm-featured-products').value) || 0,
        featured_categories_limit: Number($('sm-featured-categories').value) || 0,
        discount_field_enabled: $('sm-discount-field').checked,
        checkout_modal_enabled: $('sm-checkout-modal').checked,
        stock_selection_mode: $('sm-stock-mode').value,
        choose_price: $('sm-choose-price').checked,
        product_variants_enabled: $('sm-product-variants').checked,
        installments_enabled: $('sm-installments-enabled').checked,
      };

      const res = await API.settingsUpdate(payload);
      btn.disabled = false;
      btn.innerHTML = originalHtml;

      if (res.status !== 200) {
        showAlert(res.body?.message || t('Could not save settings.'));
        return;
      }
      if (payload.business_name) {
        await window.electronAPI.setConfig({ business_name: payload.business_name });
        $('um-biz').textContent = payload.business_name;
        $('um-biz-name').textContent = payload.business_name;
      }
      window.invalidateStockSettingsCache?.();
      showAlert(t('Settings saved.'), 'success');
    }

    $('sm-save').addEventListener('click', save);

    requestAnimationFrame(() => el.classList.add('open'));
    load();
  }

  window.openSettingsWindow = openSettingsWindow;

  // ── Add / Edit Branch modal ─────────────────────────────────────────────
  // Shared by the Settings → Branches tab for both creating and editing a
  // branch (Modules/Business Branch model, via Modules/Pos/routes/api.php).
  function openBranchFormModal(existingBranch, onSaved) {
    if ($('brf-backdrop')) return;

    const returnFocusTo = document.activeElement;
    const isEdit = !!existingBranch;

    const el = document.createElement('div');
    el.className = 'bm-backdrop';
    el.id = 'brf-backdrop';
    el.setAttribute('role', 'dialog');
    el.setAttribute('aria-modal', 'true');
    el.setAttribute('aria-labelledby', 'brf-title');
    el.innerHTML = `
      <div class="bm-card" style="width:480px">
        <div class="bm-head">
          <span class="bm-head-icon"><i class="fa-solid fa-code-branch"></i></span>
          <div class="bm-head-text">
            <h2 id="brf-title">${isEdit ? t('Edit Branch') : t('Add Branch')}</h2>
            <p>${isEdit ? t('Update this branch\'s details.') : t('Create a new branch for this business.')}</p>
          </div>
          <button class="bm-close" type="button" aria-label="${t('Close')}"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div id="brf-alert" class="bm-alert" style="display:none"></div>
        <div class="sm-body" style="padding:0 22px 4px;display:block">
          <div class="sm-field-row">
            <label class="sm-field-label" for="brf-name">${t('Branch Name')} *</label>
            <input type="text" id="brf-name" class="sm-input" placeholder="${t('e.g. Colombo Branch')}">
          </div>
          <div class="sm-field-row">
            <label class="sm-field-label" for="brf-address">${t('Address')}</label>
            <textarea id="brf-address" class="sm-input rle-textarea" rows="2"></textarea>
          </div>
          <div class="sm-field-2col">
            <div>
              <label class="sm-field-label" for="brf-phone">${t('Phone')}</label>
              <input type="text" id="brf-phone" class="sm-input">
            </div>
            <div>
              <label class="sm-field-label" for="brf-email">${t('Email')}</label>
              <input type="email" id="brf-email" class="sm-input">
            </div>
          </div>
          <div class="sm-field-row">
            <label class="sm-field-label" for="brf-description">${t('Description')}</label>
            <textarea id="brf-description" class="sm-input rle-textarea" rows="2"></textarea>
          </div>
          <div class="sm-toggle-row">
            <div class="sm-toggle-info">
              <span class="sm-toggle-name">${t('Active')}</span>
              <span class="sm-toggle-desc">${t('Inactive branches are hidden from the switcher and stock transfer pickers.')}</span>
            </div>
            <label class="sm-switch"><input type="checkbox" id="brf-active" checked><span class="sm-switch-track"></span></label>
          </div>
        </div>
        <div class="sm-foot">
          <button class="bm-btn bm-btn-outline" id="brf-cancel" type="button">${t('Cancel')}</button>
          <button class="bm-btn bm-btn-primary" id="brf-save" type="button"><i class="fa-solid fa-check"></i> ${isEdit ? t('Save Changes') : t('Add Branch')}</button>
        </div>
      </div>`;
    document.body.appendChild(el);

    if (isEdit) {
      $('brf-name').value = existingBranch.name || '';
      $('brf-address').value = existingBranch.address || '';
      $('brf-phone').value = existingBranch.phone || '';
      $('brf-email').value = existingBranch.email || '';
      $('brf-description').value = existingBranch.description || '';
      $('brf-active').checked = existingBranch.is_active !== false;
    }

    function close() {
      document.removeEventListener('keydown', onKey, true);
      el.classList.remove('open');
      setTimeout(() => el.remove(), 200);
      if (returnFocusTo && returnFocusTo.focus) returnFocusTo.focus();
    }

    function onKey(e) {
      if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(); }
    }

    function showAlert(msg) {
      const a = $('brf-alert');
      a.textContent = msg;
      a.style.display = 'block';
    }

    el.querySelector('.bm-close').addEventListener('click', close);
    $('brf-cancel').addEventListener('click', close);
    el.addEventListener('mousedown', (e) => { if (e.target === el) close(); });
    document.addEventListener('keydown', onKey, true);

    async function save() {
      const name = $('brf-name').value.trim();
      if (!name) {
        showAlert(t('Branch name is required.'));
        $('brf-name').focus();
        return;
      }
      const payload = {
        name,
        address: $('brf-address').value.trim(),
        phone: $('brf-phone').value.trim(),
        email: $('brf-email').value.trim(),
        description: $('brf-description').value.trim(),
        is_active: $('brf-active').checked,
      };

      const btn = $('brf-save');
      const originalHtml = btn.innerHTML;
      btn.disabled = true;
      btn.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> ${t('Saving…')}`;
      $('brf-alert').style.display = 'none';

      const res = isEdit ? await API.branchUpdate(existingBranch.id, payload) : await API.branchAdd(payload);

      btn.disabled = false;
      btn.innerHTML = originalHtml;

      if (res.status !== 200 && res.status !== 201) {
        showAlert(res.body?.message || t('Could not save this branch.'));
        return;
      }
      close();
      onSaved?.(res.body?.data || { ...payload, id: existingBranch?.id });
    }

    $('brf-save').addEventListener('click', save);

    requestAnimationFrame(() => el.classList.add('open'));
  }

  // ── Receipt Layout Editor window ────────────────────────────────────────
  // Design/update the printed-receipt layout: what shows on it, its logo,
  // header/footer text and print language. Backed by the same Modules/Pos
  // `online/settings` endpoint (Modules/Pos/routes/api.php) as the Business tab.
  const RECEIPT_PRINT_LANGUAGES = [
    { code: 'en', label: 'English' },
    { code: 'si', label: 'සිංහල' },
    { code: 'ta', label: 'தமிழ்' },
  ];

  // Printed-receipt labels per print language (POS setting `receipt_language`),
  // independent of the app UI language. English text is the key, so English needs
  // no table. Shared by the layout editor preview and the real sale bill (js/pos.js)
  // so both always match. Business text the user typed — header/footer/address —
  // is left as-is; only the receipt's own chrome changes.
  const RECEIPT_STRINGS = {
    si: {
      'Receipt #': 'රිසිට් #', 'Date & Time': 'දිනය සහ වේලාව', 'Payment': 'ගෙවීම',
      'Customer': 'පාරිභෝගිකයා', 'Cashier': 'මුදල් අයකැමි', 'Walk-in Customer': 'සාමාන්‍ය පාරිභෝගිකයා',
      'Item': 'අයිතමය', 'Qty': 'ගණන', 'Price': 'මිල', 'Disc': 'වට්.', 'Amount': 'එකතුව',
      'Subtotal': 'එකතුව', 'Discount': 'ඔබට ලැබුණු වාසිය', 'Coupon': 'කූපනය', 'Total': 'මුළු එකතුව',
      'Gift card': 'තෑගි කාඩ්පත', 'Gift card balance': 'තෑගි කාඩ්පත් ශේෂය',
      'Cash Received': 'ලැබුණු මුදල', 'Paid': 'ගෙවූ මුදල', 'Change': 'ඉතිරි මුදල', 'Notes': 'සටහන්',
      'Thank you for your purchase!': 'ඔබේ මිලදී ගැනීමට ස්තුතියි!',
      'Lifetime warranty': 'ජීවිත කාල වගකීම', 'Warranty until {date}': '{date} දක්වා වගකීම', 'Warranty': 'වගකීම',
      'Return {date}': 'ආපසු {date}', 'Daily {rate}': 'දෛනික {rate}', 'Late {mult}× rate/day': 'ප්‍රමාද {mult}× ගාස්තුව/දිනට',
      'Cash': 'මුදල්', 'Card': 'කාඩ්පත', 'Credit': 'ණය', 'Bank Transfer': 'බැංකු මාරුව',
    },
    ta: {
      'Receipt #': 'ரசீது #', 'Date & Time': 'தேதி & நேரம்', 'Payment': 'கட்டணம்',
      'Customer': 'வாடிக்கையாளர்', 'Cashier': 'காசாளர்', 'Walk-in Customer': 'பொது வாடிக்கையாளர்',
      'Item': 'பொருள்', 'Qty': 'எண்', 'Price': 'விலை', 'Disc': 'தள்.', 'Amount': 'தொகை',
      'Subtotal': 'கூட்டுத்தொகை', 'Discount': 'தள்ளுபடி', 'Coupon': 'கூப்பன்', 'Total': 'மொத்தம்',
      'Gift card': 'பரிசு அட்டை', 'Gift card balance': 'பரிசு அட்டை மீதி',
      'Cash Received': 'பெற்ற தொகை', 'Paid': 'செலுத்தியது', 'Change': 'மீதி', 'Notes': 'குறிப்புகள்',
      'Thank you for your purchase!': 'உங்கள் கொள்முதலுக்கு நன்றி!',
      'Lifetime warranty': 'வாழ்நாள் உத்தரவாதம்', 'Warranty until {date}': '{date} வரை உத்தரவாதம்', 'Warranty': 'உத்தரவாதம்',
      'Return {date}': 'திருப்பித் தருதல் {date}', 'Daily {rate}': 'நாளொன்றுக்கு {rate}', 'Late {mult}× rate/day': 'தாமதம் {mult}× கட்டணம்/நாள்',
      'Cash': 'ரொக்கம்', 'Card': 'அட்டை', 'Credit': 'கடன்', 'Bank Transfer': 'வங்கி பரிமாற்றம்',
    },
  };

  function receiptLangFrom(settings) {
    const l = settings && settings.receipt_language;
    return RECEIPT_PRINT_LANGUAGES.some((p) => p.code === l) ? l : 'en';
  }

  // receiptLabels('si')('Subtotal') -> 'එකතුව'; unknown keys print as given
  function receiptLabels(lang) {
    const dict = RECEIPT_STRINGS[lang] || {};
    return (key, params) => {
      let s = Object.prototype.hasOwnProperty.call(dict, key) ? dict[key] : key;
      if (params) s = s.replace(/\{(\w+)\}/g, (m, k) => (k in params ? params[k] : m));
      return s;
    };
  }

  // Sample bill figures shared by the layout editor's preview and its Test print
  const RECEIPT_SAMPLE = { subtotal: 155, discountPct: 3, discount: 5, total: 150, paid: 160, change: 10 };

  // Ready-made receipt layouts (same set as the full desktop app's Receipt
  // Editor, electron_app renderer/js/app.js `_RCPT_TEMPLATES`). Picking one fills
  // in the switches, header and footer; the address line, logo, margins and
  // language are left as they are. `payment` = the "Payment details" switch.
  const RECEIPT_TEMPLATES = [
    { id: 'classic',    name: 'Classic',      icon: 'fa-receipt',            color: '#4f8ef7', desc: 'Business name, cashier & payment info',        biz: true, addr: false, payment: true,  header: '',                                 footer: 'Thank you for your purchase!' },
    { id: 'minimal',    name: 'Minimal',      icon: 'fa-align-justify',      color: '#6b7280', desc: 'Items and total only - no extras',             biz: true, addr: false, payment: false, header: '',                                 footer: '' },
    { id: 'detailed',   name: 'Detailed',     icon: 'fa-list-ul',            color: '#10b981', desc: 'Full address, cashier & payment details',      biz: true, addr: true,  payment: true,  header: '',                                 footer: 'Returns accepted within 7 days.' },
    { id: 'branded',    name: 'Branded',      icon: 'fa-star',               color: '#f59e0b', desc: 'Tagline header + promotional footer',          biz: true, addr: true,  payment: false, header: 'Quality you can trust.',           footer: 'Rate us online! Thank you for shopping with us.' },
    { id: 'cafe',       name: 'Cafe',         icon: 'fa-mug-hot',            color: '#92400e', desc: 'Coffee shop with warm greeting footer',        biz: true, addr: false, payment: false, header: 'Crafted with care.',               footer: 'Come back for your next cup!' },
    { id: 'restaurant', name: 'Restaurant',   icon: 'fa-utensils',           color: '#dc2626', desc: 'Dine-in receipt with warm thank-you',          biz: true, addr: true,  payment: true,  header: 'Good food, great memories.',       footer: 'Thank you for dining with us!' },
    { id: 'boutique',   name: 'Boutique',     icon: 'fa-bag-shopping',       color: '#be185d', desc: 'Fashion & apparel with exchange policy',       biz: true, addr: false, payment: false, header: 'Style that speaks.',               footer: 'Exchange within 14 days with receipt.' },
    { id: 'tech',       name: 'Tech Store',   icon: 'fa-microchip',          color: '#0ea5e9', desc: 'Electronics with warranty support info',       biz: true, addr: true,  payment: true,  header: 'Powering your world.',             footer: 'Warranty & support: visit our service centre.' },
    { id: 'pharmacy',   name: 'Pharmacy',     icon: 'fa-pills',              color: '#16a34a', desc: 'Medical / pharmacy with safety reminder',      biz: true, addr: true,  payment: true,  header: 'Your health, our priority.',       footer: 'Keep medicines out of reach of children. Dispose responsibly.' },
    { id: 'grocery',    name: 'Grocery',      icon: 'fa-basket-shopping',    color: '#65a30d', desc: 'Supermarket with savings tagline',             biz: true, addr: false, payment: true,  header: '',                                 footer: 'Fresh. Quality. Affordable. See you soon!' },
    { id: 'salon',      name: 'Salon & Spa',  icon: 'fa-scissors',           color: '#a855f7', desc: 'Beauty services with booking reminder',        biz: true, addr: false, payment: false, header: 'Look good, feel great.',           footer: 'Book your next appointment today. We look forward to seeing you!' },
    { id: 'loyalty',    name: 'Loyalty',      icon: 'fa-gift',               color: '#f97316', desc: 'Highlights points & loyalty program',          biz: true, addr: false, payment: true,  header: '',                                 footer: 'Earn points on every purchase! Ask us about our loyalty rewards program.' },
    { id: 'corporate',  name: 'Corporate',    icon: 'fa-briefcase',          color: '#334155', desc: 'Formal "Official Receipt" with tax note',      biz: true, addr: true,  payment: true,  header: 'Official Receipt',                 footer: 'Retain this receipt for your records. Tax invoice available on request.' },
    { id: 'festive',    name: 'Festive',      icon: 'fa-gifts',              color: '#e11d48', desc: 'Holiday greetings header & footer',            biz: true, addr: false, payment: false, header: "Season's Greetings!",              footer: 'Thank you and happy holidays! Wishing you joy and prosperity.' },
    { id: 'eco',        name: 'Eco Friendly', icon: 'fa-leaf',               color: '#15803d', desc: 'Paperless-friendly with green reminder',       biz: true, addr: false, payment: false, header: '',                                 footer: 'Thank you for supporting our eco-friendly practices. Consider going paperless!' },
    { id: 'hotel',      name: 'Hospitality',  icon: 'fa-hotel',              color: '#b45309', desc: 'Hotel & guest services receipt',               biz: true, addr: true,  payment: true,  header: 'Welcome, valued guest.',           footer: 'We hope you enjoyed your stay. See you again soon!' },
    { id: 'bakery',     name: 'Bakery',       icon: 'fa-bread-slice',        color: '#d97706', desc: 'Fresh-baked with social media footer',         biz: true, addr: false, payment: false, header: 'Baked fresh daily.',               footer: 'Follow us on social media for daily specials!' },
    { id: 'auto',       name: 'Auto Parts',   icon: 'fa-car',                color: '#1e40af', desc: 'Automotive with warranty terms footer',        biz: true, addr: true,  payment: true,  header: 'Quality parts, every time.',       footer: 'All sales subject to manufacturer warranty. No cash refunds.' },
    { id: 'service',    name: 'Service Shop', icon: 'fa-screwdriver-wrench', color: '#7c3aed', desc: 'Repair & service with follow-up note',         biz: true, addr: true,  payment: true,  header: 'Professional service guaranteed.', footer: 'Thank you for trusting us. Call us for any follow-up queries.' },
    { id: 'no-extras',  name: 'No Extras',    icon: 'fa-ban',                color: '#94a3b8', desc: 'Bare minimum - name, items, total only',       biz: true, addr: false, payment: false, header: '',                                 footer: '' },
  ];

  function openReceiptLayoutWindow() {
    if ($('rle-backdrop')) return;

    const returnFocusTo = document.activeElement;
    const state = {
      logoUrl: '',
      logoBusy: false,
      lang: 'en',
      businessName: '',
      currency: 'LKR',
      currencyPosition: 'after',
      qrLinks: {}, // receipt_qr_links from the settings (profile / online shop addresses)
    };

    const el = document.createElement('div');
    el.className = 'rle-backdrop';
    el.id = 'rle-backdrop';
    el.setAttribute('role', 'dialog');
    el.setAttribute('aria-modal', 'true');
    el.setAttribute('aria-labelledby', 'rle-title');
    el.innerHTML = `
      <div class="rle-card">
        <div class="rle-head">
          <span class="rle-head-icon"><i class="fa-solid fa-pen-to-square"></i></span>
          <div class="rle-head-text">
            <h2 id="rle-title">${t('Receipt Layout Editor')}</h2>
            <p>${t('Design and update how your printed receipts look.')}</p>
          </div>
          <button class="rle-close" type="button" aria-label="${t('Close')}"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div id="rle-alert" class="bm-alert" style="display:none"></div>
        <div class="rle-body">
          <div class="rle-form">
            <div class="sm-section-label rle-tpl-label"><i class="fa-solid fa-swatchbook"></i> ${t('Templates')}</div>
            <div class="rle-tpl-hint">${t('Start from a ready-made layout, then change anything below.')}</div>
            <div class="rle-tpl-grid" id="rle-tpl-grid">
              ${RECEIPT_TEMPLATES.map((tp) => `
              <button type="button" class="rle-tpl-card" data-tpl="${tp.id}" title="${esc(t(tp.desc))}">
                <span class="rle-tpl-icon" style="background:${tp.color}"><i class="fa-solid ${tp.icon}"></i></span>
                <span class="rle-tpl-text">
                  <span class="rle-tpl-name">${esc(t(tp.name))}</span>
                  <span class="rle-tpl-desc">${esc(t(tp.desc))}</span>
                </span>
              </button>`).join('')}
            </div>

            <div class="sm-field-row">
              <label class="sm-field-label">${t('Receipt Logo')}</label>
              <div class="sm-logo-row">
                <div class="sm-logo-preview" id="rle-logo-preview"><i class="fa-solid fa-image"></i></div>
                <div class="sm-logo-btns">
                  <button class="bm-btn bm-btn-outline" id="rle-logo-choose" type="button"><i class="fa-solid fa-folder-open"></i> ${t('Choose image')}</button>
                  <button class="bm-btn bm-btn-outline sm-logo-remove" id="rle-logo-remove" type="button" title="${t('Remove logo')}" style="display:none"><i class="fa-solid fa-trash"></i></button>
                </div>
              </div>
              <div class="rle-logo-gap">
                <label for="rle-logo-size">${t('Logo size')}</label>
                <span class="rle-mg-field"><input type="number" id="rle-logo-size" min="50" max="300" step="10" value="100"><em>%</em></span>
              </div>
              <input type="range" id="rle-logo-size-range" class="rle-logo-range" min="50" max="300" step="5" value="100" aria-label="${t('Logo size')}">
              <label class="rle-logo-gap" for="rle-logo-gap">
                <span>${t('Gap below logo')}</span>
                <span class="rle-mg-field"><input type="number" id="rle-logo-gap" min="0" max="20" step="0.5" value="2"><em>mm</em></span>
              </label>
            </div>

            <div class="sm-section-label"><i class="fa-solid fa-building"></i> ${t('Business Info')}</div>
            <div class="sm-toggle-row">
              <div class="sm-toggle-info"><span class="sm-toggle-name">${t('Show business name')}</span></div>
              <label class="sm-switch"><input type="checkbox" id="rle-show-biz"><span class="sm-switch-track"></span></label>
            </div>
            <div class="sm-toggle-row">
              <div class="sm-toggle-info"><span class="sm-toggle-name">${t('Show address')}</span></div>
              <label class="sm-switch"><input type="checkbox" id="rle-show-addr"><span class="sm-switch-track"></span></label>
            </div>
            <div class="sm-field-row">
              <textarea id="rle-address" class="sm-input rle-textarea" rows="2" placeholder="${t('Street, City, Phone...')}"></textarea>
            </div>

            <div class="sm-section-label"><i class="fa-solid fa-heading"></i> ${t('Header Text')}</div>
            <div class="sm-field-row">
              <textarea id="rle-header" class="sm-input rle-textarea" rows="2" placeholder="${t('Tagline, website, hours...')}"></textarea>
            </div>

            <div class="sm-section-label"><i class="fa-solid fa-comment"></i> ${t('Footer / Thank-you')}</div>
            <div class="sm-field-row">
              <textarea id="rle-footer" class="sm-input rle-textarea" rows="2" placeholder="${t('Thank you for your purchase!')}"></textarea>
            </div>

            <div class="sm-section-label"><i class="fa-solid fa-eye"></i> ${t('Show on every receipt')}</div>
            <div class="sm-toggle-row">
              <div class="sm-toggle-info">
                <span class="sm-toggle-name">${t('Cashier name')}</span>
                <span class="sm-toggle-desc">${t('Always included on receipts')}</span>
              </div>
              <label class="sm-switch"><input type="checkbox" id="rle-show-cashier" checked disabled><span class="sm-switch-track"></span></label>
            </div>
            <div class="sm-toggle-row">
              <div class="sm-toggle-info"><span class="sm-toggle-name">${t('Payment details')}</span></div>
              <label class="sm-switch"><input type="checkbox" id="rle-show-payment"><span class="sm-switch-track"></span></label>
            </div>

            <div class="sm-section-label"><i class="fa-solid fa-qrcode"></i> ${t('QR Code')}</div>
            <div class="sm-toggle-row">
              <div class="sm-toggle-info">
                <span class="sm-toggle-name">${t('Print a QR code')}</span>
                <span class="sm-toggle-desc">${t('Customers scan it with a phone to open your page')}</span>
              </div>
              <label class="sm-switch"><input type="checkbox" id="rle-qr-on"><span class="sm-switch-track"></span></label>
            </div>
            <div id="rle-qr-fields" style="display:none">
              <div class="sm-field-row">
                <label class="sm-field-label" for="rle-qr-source">${t('Link')}</label>
                <select id="rle-qr-source" class="sm-input">
                  <option value="profile">${t('Business profile page')}</option>
                  <option value="ecommerce">${t('Online shop')}</option>
                  <option value="custom">${t('My own link')}</option>
                </select>
              </div>
              <div class="sm-field-row" id="rle-qr-custom-row" style="display:none">
                <input type="text" id="rle-qr-custom" class="sm-input" maxlength="500" placeholder="https://example.com">
              </div>
              <div class="rle-mg-hint" id="rle-qr-hint"></div>
              <div class="sm-field-row">
                <label class="sm-field-label" for="rle-qr-mode">${t('Show')}</label>
                <select id="rle-qr-mode" class="sm-input">
                  <option value="qr_url">${t('QR code and the link under it')}</option>
                  <option value="qr">${t('QR code only')}</option>
                </select>
              </div>
              <div class="rle-logo-gap">
                <label for="rle-qr-size">${t('QR code size')}</label>
                <span class="rle-mg-field"><input type="number" id="rle-qr-size" min="50" max="200" step="10" value="100"><em>%</em></span>
              </div>
              <input type="range" id="rle-qr-size-range" class="rle-logo-range" min="50" max="200" step="5" value="100" aria-label="${t('QR code size')}">
            </div>

            <div class="sm-section-label"><i class="fa-solid fa-expand"></i> ${t('Print margins (mm)')}</div>
            <div class="rle-mg-hint">${t('Increase a side if your printer cuts it off or the bill prints off-centre.')}</div>
            <div class="rle-margins">
              ${[['top', 'Top'], ['left', 'Left'], ['right', 'Right'], ['bottom', 'Bottom']].map(([side, label]) => `
              <label class="rle-margin rle-margin--${side}">
                <span>${t(label)}</span>
                <span class="rle-mg-field"><input type="number" id="rle-mg-${side}" min="0" max="20" step="0.5" value="0"><em>mm</em></span>
              </label>`).join('')}
              <div class="rle-mg-paper" aria-hidden="true"><i></i><i></i><i></i><i></i></div>
            </div>
            <button class="bm-btn bm-btn-outline rle-mg-reset" id="rle-mg-reset" type="button"><i class="fa-solid fa-rotate-left"></i> ${t('Reset margins')}</button>

            <div class="sm-section-label"><i class="fa-solid fa-language"></i> ${t('Print Language')}</div>
            <div class="rle-lang-row" id="rle-lang-row">
              ${RECEIPT_PRINT_LANGUAGES.map((l) => `<button class="rle-lang-btn" type="button" data-lang="${l.code}">${esc(l.label)}</button>`).join('')}
            </div>
          </div>

          <div class="rle-preview-pane">
            <div class="rle-preview-label">${t('Live Preview')}</div>
            <div class="rle-paper" id="rle-paper"></div>
          </div>
        </div>
        <div class="rle-foot">
          <button class="bm-btn bm-btn-outline rle-test" id="rle-test" type="button" title="${t('Print a sample bill with the current settings (not saved)')}"><i class="fa-solid fa-print"></i> ${t('Test print')}</button>
          <button class="bm-btn bm-btn-outline" id="rle-cancel" type="button">${t('Cancel')}</button>
          <button class="bm-btn bm-btn-primary" id="rle-save" type="button"><i class="fa-solid fa-floppy-disk"></i> ${t('Save layout')}</button>
        </div>
      </div>`;
    document.body.appendChild(el);

    function close() {
      document.removeEventListener('keydown', onKey, true);
      el.classList.remove('open');
      setTimeout(() => el.remove(), 200);
      if (returnFocusTo && returnFocusTo.focus) returnFocusTo.focus();
    }

    function onKey(e) {
      if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(); }
    }

    el.querySelector('.rle-close').addEventListener('click', close);
    $('rle-cancel').addEventListener('click', close);
    el.addEventListener('mousedown', (e) => { if (e.target === el) close(); });
    document.addEventListener('keydown', onKey, true);

    function showAlert(msg, tone) {
      const a = $('rle-alert');
      a.textContent = msg;
      a.style.background = tone === 'success' ? '#dcfce7' : '#fef2f2';
      a.style.color = tone === 'success' ? '#15803d' : '#b91c1c';
      a.style.display = 'block';
    }

    function renderLogo() {
      $('rle-logo-preview').innerHTML = state.logoUrl ? `<img src="${esc(state.logoUrl)}" alt="${t('Logo')}">` : '<i class="fa-solid fa-image"></i>';
      $('rle-logo-remove').style.display = state.logoUrl ? '' : 'none';
    }

    async function chooseLogo() {
      if (state.logoBusy) return;
      const result = await window.electronAPI.showOpenDialog({
        title: t('Select Image'),
        filters: [{ name: t('Images'), extensions: ['jpg', 'jpeg', 'png', 'gif', 'webp'] }],
        properties: ['openFile'],
      });
      if (result.canceled || !result.filePaths.length) return;

      state.logoBusy = true;
      const btn = $('rle-logo-choose');
      const originalHtml = btn.innerHTML;
      btn.disabled = true;
      btn.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> ${t('Uploading…')}`;

      const res = await window.electronAPI.apiUpload('/online/file-manager/upload', result.filePaths[0]);

      btn.disabled = false;
      btn.innerHTML = originalHtml;
      state.logoBusy = false;

      if (res.status === 201 && res.body?.data?.length) {
        state.logoUrl = res.body.data[0].url;
        renderLogo();
        renderPreview();
      } else {
        showAlert(res.body?.message || t('Could not upload the logo.'));
      }
    }

    $('rle-logo-choose').addEventListener('click', chooseLogo);
    $('rle-logo-remove').addEventListener('click', () => { state.logoUrl = ''; renderLogo(); renderPreview(); });

    function setLang(code) {
      state.lang = code;
      Array.from(el.querySelectorAll('.rle-lang-btn')).forEach((b) => b.classList.toggle('active', b.dataset.lang === code));
      renderPreview();
    }
    $('rle-lang-row').addEventListener('click', (e) => {
      const btn = e.target.closest('.rle-lang-btn');
      if (!btn) return;
      setLang(btn.dataset.lang);
    });

    function money(amount) {
      const v = (Number(amount) || 0).toFixed(2);
      return state.currencyPosition === 'before' ? `${state.currency} ${v}` : `${v} ${state.currency}`;
    }

    function renderPreview() {
      const showBiz = $('rle-show-biz').checked;
      const showAddr = $('rle-show-addr').checked;
      const address = $('rle-address').value.trim();
      const header = $('rle-header').value.trim();
      const footer = $('rle-footer').value.trim();
      const showPayment = $('rle-show-payment').checked;
      const L = receiptLabels(state.lang);
      const dateLocale = { en: 'en-US', si: 'si-LK', ta: 'ta-LK' }[state.lang] || undefined;

      const rows = [
        ['Product One', 2, 25, 50],
        ['Product Two', 1, 75, 75],
        ['Product Three', 3, 10, 30],
      ];
      const S = RECEIPT_SAMPLE;

      const itemsHtml = rows.map(([name, qty, price, total]) => `
        <div class="rle-item-row">
          <span class="rle-item-name">${esc(name)}</span>
          <span>${qty}</span>
          <span>${price.toFixed(2)}</span>
          <span>${total.toFixed(2)}</span>
        </div>`).join('');

      $('rle-paper').innerHTML = `
        ${state.logoUrl ? `<div class="rle-paper-logo" style="margin-bottom:${currentLogoGap()}mm"><img src="${esc(state.logoUrl)}" alt="" style="${window.ReceiptPrinter.logoImgStyle(currentLogoSize())}"></div>` : ''}
        ${showBiz ? `<div class="rle-paper-biz">${esc(state.businessName || t('Your Business'))}</div>` : ''}
        ${showAddr && address ? `<div class="rle-paper-addr">${esc(address)}</div>` : ''}
        ${header ? `<div class="rle-paper-header">${esc(header)}</div>` : ''}
        <div class="rle-paper-rule"></div>
        <div class="rle-kv"><span>${esc(L('Receipt #'))}</span><span>INV-0001</span></div>
        <div class="rle-kv"><span>${esc(L('Date & Time'))}</span><span>${new Date().toLocaleString(dateLocale, { dateStyle: 'short', timeStyle: 'short' })}</span></div>
        <div class="rle-kv"><span>${esc(L('Customer'))}</span><span>${esc(L('Walk-in Customer'))}</span></div>
        <div class="rle-kv"><span>${esc(L('Cashier'))}</span><span>${esc(L('Cashier'))}</span></div>
        <div class="rle-paper-rule"></div>
        <div class="rle-item-row rle-item-head">
          <span class="rle-item-name">${esc(L('Item'))}</span><span>${esc(L('Qty'))}</span><span>${esc(L('Price'))}</span><span>${esc(L('Amount'))}</span>
        </div>
        ${itemsHtml}
        <div class="rle-paper-rule"></div>
        <div class="rle-kv"><span>${esc(L('Subtotal'))}</span><span>${money(S.subtotal)}</span></div>
        <div class="rle-kv"><span>${esc(L('Discount'))} (${S.discountPct}%)</span><span>-${money(S.discount)}</span></div>
        <div class="rle-paper-rule rle-paper-rule-solid"></div>
        <div class="rle-kv rle-kv-total"><span>${esc(L('Total'))}</span><span>${money(S.total)}</span></div>
        ${showPayment ? `<div class="rle-kv"><span>${esc(L('Cash Received'))}</span><span>${money(S.paid)}</span></div>
        <div class="rle-kv rle-kv-change"><span>${esc(L('Change'))}</span><span>${money(S.change)}</span></div>` : ''}
        ${qrHtml()}
        ${footer ? `<div class="rle-paper-footer">${esc(footer)}</div>` : ''}
      `;
      syncQrFields();
      // Show the print margins on the sample paper (CSS adds them to the base padding)
      const mg = currentMargins();
      MARGIN_SIDES.forEach((side) => $('rle-paper').style.setProperty('--rle-mg-' + side, mg[side] + 'mm'));
    }

    // ── QR code (js/share.js ReceiptQR; loaded on demand on pages without it) ──
    function currentQrSettings() {
      return {
        receipt_qr_enabled: $('rle-qr-on').checked,
        receipt_qr_source: $('rle-qr-source').value,
        receipt_qr_custom_url: $('rle-qr-custom').value.trim(),
        receipt_qr_mode: $('rle-qr-mode').value,
        receipt_qr_size: currentQrSize(),
      };
    }
    function currentQrSize() {
      const v = parseFloat($('rle-qr-size').value);
      return Number.isFinite(v) ? Math.round(Math.min(200, Math.max(50, v))) : 100;
    }
    function currentQr() {
      return window.ReceiptQR ? window.ReceiptQR.resolve(currentQrSettings(), state.qrLinks) : null;
    }
    function qrHtml() {
      const qr = currentQr();
      return qr ? window.ReceiptQR.html(qr) : '';
    }
    // Show the fields that apply, and say why nothing prints when the link is missing
    function syncQrFields() {
      const on = $('rle-qr-on').checked;
      const src = $('rle-qr-source').value;
      const links = state.qrLinks || {};
      $('rle-qr-fields').style.display = on ? '' : 'none';
      $('rle-qr-custom-row').style.display = src === 'custom' ? '' : 'none';
      const ecomOpt = $('rle-qr-source').querySelector('option[value="ecommerce"]');
      if (ecomOpt) ecomOpt.hidden = !links.ecommerce_enabled && src !== 'ecommerce';
      let hint = '';
      if (on && !window.ReceiptQR) hint = t('Loading the QR code…');
      else if (on && src === 'profile') {
        hint = !links.profile_url ? t('Set up your business profile page first, or use your own link.')
          : !links.profile_published ? t('Your business profile page is not published yet, so the QR code opens a page customers can not see.') : '';
      } else if (on && src === 'ecommerce') {
        hint = !links.ecommerce_enabled || !links.ecommerce_url ? t('The online shop is not set up, so no QR code prints.')
          : !links.ecommerce_published ? t('Your online shop is not published yet, so the QR code opens a page customers can not see.') : '';
      } else if (on && src === 'custom' && !window.ReceiptQR.normUrl($('rle-qr-custom').value)) {
        hint = t('Type the link, for example https://example.com');
      }
      $('rle-qr-hint').textContent = hint;
      $('rle-qr-hint').style.display = hint ? '' : 'none';
    }
    $('rle-qr-size-range').addEventListener('input', (e) => { $('rle-qr-size').value = e.target.value; renderPreview(); });
    $('rle-qr-size').addEventListener('input', (e) => {
      const v = parseFloat(e.target.value);
      if (Number.isFinite(v)) $('rle-qr-size-range').value = v;
      renderPreview();
    });
    $('rle-qr-size').addEventListener('change', (e) => { e.target.value = $('rle-qr-size-range').value = currentQrSize(); renderPreview(); });
    ['rle-qr-on', 'rle-qr-source', 'rle-qr-mode'].forEach((id) => $(id).addEventListener('change', renderPreview));
    $('rle-qr-custom').addEventListener('input', renderPreview);
    if (window.loadShareScripts) window.loadShareScripts().then(() => { if (el.isConnected) renderPreview(); }).catch(() => {});

    const MARGIN_SIDES = ['top', 'right', 'bottom', 'left'];
    function currentMargins() {
      return window.ReceiptPrinter.marginsFrom(Object.fromEntries(MARGIN_SIDES.map((side) => ['receipt_margin_' + side, $('rle-mg-' + side).value])));
    }

    function currentLogoGap() {
      return window.ReceiptPrinter.logoGapFrom({ receipt_logo_gap: $('rle-logo-gap').value });
    }

    function currentLogoSize() {
      return window.ReceiptPrinter.logoSizeFrom({ receipt_logo_size: $('rle-logo-size').value });
    }

    // Logo size: slider and % box mirror each other
    $('rle-logo-size-range').addEventListener('input', (e) => {
      $('rle-logo-size').value = e.target.value;
      renderPreview();
    });
    $('rle-logo-size').addEventListener('input', (e) => {
      const v = parseFloat(e.target.value);
      if (Number.isFinite(v)) $('rle-logo-size-range').value = v;
      renderPreview();
    });
    $('rle-logo-size').addEventListener('change', (e) => {
      e.target.value = $('rle-logo-size-range').value = currentLogoSize();
      renderPreview();
    });

    ['rle-address', 'rle-header', 'rle-footer', 'rle-logo-gap', ...MARGIN_SIDES.map((side) => 'rle-mg-' + side)].forEach((id) => $(id).addEventListener('input', renderPreview));
    ['rle-show-biz', 'rle-show-addr', 'rle-show-payment'].forEach((id) => $(id).addEventListener('change', renderPreview));

    // Templates: highlight the one the current switches/header/footer match
    function syncActiveTemplate() {
      const header = $('rle-header').value.trim();
      const footer = $('rle-footer').value.trim();
      const match = RECEIPT_TEMPLATES.find((tp) => tp.biz === $('rle-show-biz').checked
        && tp.addr === $('rle-show-addr').checked
        && tp.payment === $('rle-show-payment').checked
        && tp.header === header && tp.footer === footer);
      el.querySelectorAll('.rle-tpl-card').forEach((c) => c.classList.toggle('active', !!match && c.dataset.tpl === match.id));
    }
    function applyTemplate(tp) {
      $('rle-show-biz').checked = tp.biz;
      $('rle-show-addr').checked = tp.addr;
      $('rle-show-payment').checked = tp.payment;
      $('rle-header').value = tp.header;
      $('rle-footer').value = tp.footer;
      renderPreview();
      syncActiveTemplate();
    }
    $('rle-tpl-grid').addEventListener('click', (e) => {
      const card = e.target.closest('.rle-tpl-card');
      const tp = card && RECEIPT_TEMPLATES.find((x) => x.id === card.dataset.tpl);
      if (tp) applyTemplate(tp);
    });
    ['rle-header', 'rle-footer'].forEach((id) => $(id).addEventListener('input', syncActiveTemplate));
    ['rle-show-biz', 'rle-show-addr', 'rle-show-payment'].forEach((id) => $(id).addEventListener('change', syncActiveTemplate));
    $('rle-mg-reset').addEventListener('click', () => {
      MARGIN_SIDES.forEach((side) => { $('rle-mg-' + side).value = 0; });
      renderPreview();
    });

    // Test print: a sample bill with the editor's current (unsaved) layout and margins,
    // sent to the Settings → Printer printer — or the true-size PDF preview when none is set.
    async function testPrint() {
      const RP = window.ReceiptPrinter;
      const btn = $('rle-test');
      const originalHtml = btn.innerHTML;
      btn.disabled = true;
      btn.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> ${t('Printing…')}`;
      try {
        const cfg = await window.electronAPI.getPrinterConfig().catch(() => null) || {};
        const L = receiptLabels(state.lang);
        const biz = $('rle-show-biz').checked ? (state.businessName || t('Your Business')) : '';
        const address = $('rle-show-addr').checked ? $('rle-address').value.trim() : '';
        const header = $('rle-header').value.trim();
        const footer = $('rle-footer').value.trim();
        const showPayment = $('rle-show-payment').checked;
        const now = new Date().toLocaleString();
        const items = [
          { name: 'Product One', qty: 2, price: 25, total: 50, discount: 0 },
          { name: 'Product Two', qty: 1, price: 75, total: 75, discount: 0 },
          { name: 'Product Three', qty: 3, price: 10, total: 30, discount: 0 },
        ];
        const S = RECEIPT_SAMPLE;

        const rows = items.map((it) => `<tr>
            <td><div class="rd-item-name">${esc(it.name)}</div></td>
            <td class="rd-center-col">${it.qty}</td>
            <td class="rd-right rd-col-price">${esc(money(it.price))}</td>
            <td class="rd-center-col rd-col-disc">-</td>
            <td class="rd-right"><strong>${esc(money(it.total))}</strong></td>
          </tr>`).join('');
        const html = `<!DOCTYPE html><html><head><meta charset="utf-8"><title>TEST-0001</title><style>${RP.docStyles(cfg.paperWidth === 58 ? 58 : 80)}</style></head><body>
          <div class="rd-center">
            ${state.logoUrl ? `<div style="margin-bottom:${currentLogoGap()}mm"><img src="${esc(state.logoUrl)}" alt="" style="${RP.logoImgStyle(currentLogoSize())};display:block;margin:0 auto"></div>` : ''}
            ${biz ? `<div class="rd-business">${esc(biz)}</div>` : ''}
            ${address ? `<div class="rd-meta">${esc(address)}</div>` : ''}
            ${header ? `<div class="rd-meta" style="font-style:italic">${esc(header)}</div>` : ''}
          </div>
          <hr>
          <div class="rd-row"><span>${esc(L('Receipt #'))}</span><strong>TEST-0001</strong></div>
          <div class="rd-row"><span>${esc(L('Date & Time'))}</span><strong>${esc(now)}</strong></div>
          <div class="rd-row"><span>${esc(L('Customer'))}</span><strong>${esc(L('Walk-in Customer'))}</strong></div>
          <hr>
          <table>
            <thead><tr><th>${esc(L('Item'))}</th><th class="rd-center-col">${esc(L('Qty'))}</th><th class="rd-right rd-col-price">${esc(L('Price'))}</th><th class="rd-center-col rd-col-disc">${esc(L('Disc'))}</th><th class="rd-right">${esc(L('Amount'))}</th></tr></thead>
            <tbody>${rows}</tbody>
          </table>
          <hr>
          <div class="rd-row"><span>${esc(L('Subtotal'))}</span><span>${esc(money(S.subtotal))}</span></div>
          <div class="rd-row"><span>${esc(L('Discount'))} (${S.discountPct}%)</span><span>&minus;${esc(money(S.discount))}</span></div>
          <div class="rd-row rd-total"><span>${esc(L('Total'))}</span><span>${esc(money(S.total))}</span></div>
          ${showPayment ? `<div class="rd-row"><span>${esc(L('Cash Received'))}</span><span>${esc(money(S.paid))}</span></div>
          <div class="rd-row"><span>${esc(L('Change'))}</span><span>${esc(money(S.change))}</span></div>` : ''}
          ${qrHtml()}
          ${footer ? `<hr><div class="rd-footer">${esc(footer)}</div>` : ''}
        </body></html>`;

        const escpos = {
          logoUrl: state.logoUrl, logoGap: currentLogoGap(), logoSize: currentLogoSize(),
          businessName: biz, address, header, footer,
          currency: state.currency, currencyPosition: state.currencyPosition,
          saleNumber: 'TEST-0001', date: now, customer: 'Walk-in Customer', cashier: '',
          items, subtotal: S.subtotal, discount: S.discount, discountPct: S.discountPct, total: S.total,
          paid: showPayment ? S.paid : S.total, change: showPayment ? S.change : 0, paymentMethod: 'Cash',
          lang: state.lang,
          qr: window.ReceiptQR ? window.ReceiptQR.escpos(currentQr()) : null,
        };

        const res = await RP.print({ html, escpos, cfg, margins: currentMargins() });
        if (res.ok) showAlert(cfg.name ? t('Test bill sent to "{name}"', { name: cfg.name }) : t('Preview opened — use its Print button'), 'success');
        else if (!res.cancelled) showAlert(res.message);
      } finally {
        btn.disabled = false;
        btn.innerHTML = originalHtml;
      }
    }
    $('rle-test').addEventListener('click', testPrint);

    async function load() {
      const res = await API.settingsGet();
      if (res.status !== 200) {
        showAlert(res.body?.message || t('Could not load settings.'));
        return;
      }
      const d = res.body?.data || {};
      state.logoUrl = d.receipt_logo_url || '';
      $('rle-logo-gap').value = window.ReceiptPrinter.logoGapFrom(d);
      $('rle-logo-size').value = $('rle-logo-size-range').value = window.ReceiptPrinter.logoSizeFrom(d);
      state.businessName = d.business_name || '';
      state.currency = (d.currency || 'LKR').toUpperCase();
      state.currencyPosition = d.currency_position === 'before' ? 'before' : 'after';
      renderLogo();

      $('rle-show-biz').checked = d.show_business_name !== false;
      $('rle-show-addr').checked = !!d.show_business_address;
      $('rle-address').value = d.receipt_address_line || '';
      $('rle-header').value = d.receipt_header || '';
      $('rle-footer').value = d.receipt_footer || '';
      $('rle-show-payment').checked = d.show_account_info !== false;
      state.qrLinks = d.receipt_qr_links || {};
      $('rle-qr-on').checked = !!d.receipt_qr_enabled;
      $('rle-qr-source').value = ['profile', 'ecommerce', 'custom'].includes(d.receipt_qr_source) ? d.receipt_qr_source : 'profile';
      $('rle-qr-custom').value = d.receipt_qr_custom_url || '';
      $('rle-qr-mode').value = d.receipt_qr_mode === 'qr' ? 'qr' : 'qr_url';
      $('rle-qr-size').value = $('rle-qr-size-range').value = Number.isFinite(parseFloat(d.receipt_qr_size)) ? Math.round(Math.min(200, Math.max(50, parseFloat(d.receipt_qr_size)))) : 100;
      const mg = window.ReceiptPrinter.marginsFrom(d);
      MARGIN_SIDES.forEach((side) => { $('rle-mg-' + side).value = mg[side]; });
      setLang(['en', 'si', 'ta'].includes(d.receipt_language) ? d.receipt_language : 'en');
      syncActiveTemplate();
    }

    async function save() {
      const btn = $('rle-save');
      const originalHtml = btn.innerHTML;
      btn.disabled = true;
      btn.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> ${t('Saving…')}`;
      $('rle-alert').style.display = 'none';

      const payload = {
        receipt_logo_url: state.logoUrl || '',
        receipt_logo_gap: currentLogoGap(),
        receipt_logo_size: currentLogoSize(),
        show_business_name: $('rle-show-biz').checked,
        show_business_address: $('rle-show-addr').checked,
        receipt_address_line: $('rle-address').value.trim(),
        receipt_header: $('rle-header').value.trim(),
        receipt_footer: $('rle-footer').value.trim(),
        show_account_info: $('rle-show-payment').checked,
        receipt_language: state.lang,
        ...currentQrSettings(),
      };
      if (payload.receipt_qr_enabled && payload.receipt_qr_source === 'custom') {
        const url = window.ReceiptQR ? window.ReceiptQR.normUrl(payload.receipt_qr_custom_url) : payload.receipt_qr_custom_url;
        if (!url) {
          btn.disabled = false;
          btn.innerHTML = originalHtml;
          showAlert(t('Type the link for the QR code, for example https://example.com'));
          return;
        }
        payload.receipt_qr_custom_url = url;
      }
      const mg = currentMargins();
      MARGIN_SIDES.forEach((side) => { payload['receipt_margin_' + side] = mg[side]; });

      const res = await API.settingsUpdate(payload);
      btn.disabled = false;
      btn.innerHTML = originalHtml;

      if (res.status !== 200) {
        showAlert(res.body?.message || t('Could not save the receipt layout.'));
        return;
      }
      window.ReceiptPrinter.setSavedMargins(res.body?.data || payload);
      // Let an open page (js/pos.js) use the new layout/print language without a reload
      window.dispatchEvent(new CustomEvent('receipt-layout-saved', { detail: { ...payload, ...(res.body?.data || {}) } }));
      showAlert(t('Receipt layout saved.'), 'success');
    }

    $('rle-save').addEventListener('click', save);

    requestAnimationFrame(() => el.classList.add('open'));
    load();
  }

  window.openReceiptLayoutWindow = openReceiptLayoutWindow;
  window.ReceiptLabels = { forLang: receiptLabels, langFrom: receiptLangFrom };

  // ── Invoice Setup window ────────────────────────────────────────────────
  // Mirrors the full desktop app's Invoice Setup screen (electron_app
  // renderer/js/app.js `_isetup*` + `_iTPL*` functions, renderer/index.html
  // `#isetup-modal`): same 3-column layout (adjustments left, zoomable live
  // preview centre, templates + accent colour right) and the same 5 real
  // template renderers, ported here verbatim minus letterhead and the
  // printer-type/thermal-roll option (POS Lite invoices always print on a
  // sheet — thermal is already covered by the separate Receipt Setting for
  // Bill mode). Backed by the Modules/Pos `online/invoice-setup` endpoint,
  // which delegates to Modules\Sales\Services\InvoiceAppearanceService.
  const INV_TEMPLATES = [
    { id: 'classic',   name: 'Classic',     desc: 'Traditional bordered table',                swatch: '#1d4ed8', accent: '#1d4ed8' },
    { id: 'bold',      name: 'Bold Banner', desc: 'Full-width colour header, large number',     swatch: '#e11d48', accent: '#e11d48' },
    { id: 'minimal',   name: 'Minimal',     desc: 'Pure typography, no fills or colour blocks', swatch: '#374151', accent: '#374151' },
    { id: 'compact',   name: 'Compact',     desc: 'Card-style info grid with teal accent',      swatch: '#0891b2', accent: '#0891b2' },
    { id: 'executive', name: 'Executive',   desc: 'Dark luxury header with gold accent trim',   swatch: '#1e1b4b', accent: '#c7a84f' },
  ];
  const INV_COLOR_PRESETS = ['#1d4ed8', '#e11d48', '#0891b2', '#059669', '#7c3aed', '#c7a84f', '#ea580c', '#0f172a', '#374151', '#db2777'];
  const INV_PAPER_MM = {
    a4:     { w: 210, h: 297 },
    a5:     { w: 148, h: 210 },
    letter: { w: 216, h: 279 },
    legal:  { w: 216, h: 356 },
  };
  const INV_MM_PX = 96 / 25.4;

  function iswTplById(id) {
    return INV_TEMPLATES.find((tp) => tp.id === id) || INV_TEMPLATES[0];
  }

  function iswGeom(paperSize, orientation) {
    const base = INV_PAPER_MM[paperSize] || INV_PAPER_MM.a4;
    const land = orientation === 'landscape';
    const wMm = land ? base.h : base.w;
    const hMm = land ? base.w : base.h;
    return { wMm, hMm, wPx: Math.round(wMm * INV_MM_PX), hPx: Math.round(hMm * INV_MM_PX) };
  }

  // Shared header-layout override, applied uniformly to every template's
  // two-column header container (business block + invoice-number block).
  function iswHdrCss(headerLayout) {
    const sel = '.top,.banner,.hdr-top,.topbar';
    // Title + number lines of the number block, right-aligned by every template;
    // re-align them with the block so the number sits flush under the title.
    const num = '.it,.in,.il,.b-lbl,.b-num,.inv-word,.inv-ref,.tb-il,.tb-in';
    if (headerLayout === 'num-left') return `${sel}{flex-direction:row-reverse}${num}{text-align:left}`;
    if (headerLayout === 'num-center') return `${sel}{justify-content:center;gap:48px}${num}{text-align:center}`;
    return '';
  }

  // @page rule so the actual print output matches the configured paper size.
  function iswPageAtCss(geom) {
    return `@page{size:${geom.wMm}mm ${geom.hMm}mm;margin:0}`;
  }

  function iswDummy(ctx) {
    return {
      biz: esc(ctx.biz || t('Your Business')),
      addr: esc(ctx.addr || '10 Innovation Way, Floor 4'),
      c: ctx.cur ? ' ' + ctx.cur : '',
    };
  }

  // Normalizes the real-invoice content a template needs (invoice number, dates,
  // bill-to, item rows, totals, notes, footer), falling back to this file's
  // original hard-coded demo content field-by-field. `!= null` (not `||`) is used
  // throughout so a real caller passing an explicit '' (e.g. "no notes on this
  // sale") suppresses the field instead of falling back to demo filler text —
  // only an omitted (undefined) field pulls in the demo default. This keeps the
  // Invoice Setup wizard's own live preview (which never sets these ctx fields)
  // pixel-identical to before, while POS Lite's real sale-completion invoice
  // (js/pos.js) supplies every field explicitly.
  function iswDocData(ctx, c, opts = {}) {
    const nz = (v, def) => (v != null ? v : def);
    const idx = (n) => (opts.italicIndex ? `<i>${n}</i>` : `${n}`);

    const defaultItems = [
      { name: 'Brand Identity Design', desc: 'Logo, colour palette, typography kit', qty: '1', price: `1,800.00${c}`, total: `1,800.00${c}` },
      { name: 'UI / UX Design', desc: '10 screens, mobile-first, Figma source files', qty: '1', price: `3,500.00${c}`, total: `3,500.00${c}` },
      { name: 'Frontend Development', desc: 'React, Next.js, Tailwind CSS - 40 hrs', qty: '40', price: `85.00${c}`, total: `3,400.00${c}` },
      { name: 'SEO Optimisation', desc: 'On-page audit + 3-month strategy', qty: '1', price: `650.00${c}`, total: `650.00${c}` },
      { name: 'Monthly Hosting &amp; Support', desc: 'VPS, monitoring, daily backups', qty: '3', price: `120.00${c}`, total: `360.00${c}` },
    ];
    const items = ctx.items || defaultItems;
    const itemRows = items.map((it, i) => `<tr><td class="n">${idx(i + 1)}</td><td><b>${it.name}</b>${it.desc ? `<span class="ds">${it.desc}</span>` : ''}</td><td class="r">${it.qty}</td><td class="r">${it.price}</td><td class="r b">${it.total}</td></tr>`).join('');

    const defaultTotalsLines = [
      { label: 'Subtotal', value: `9,710.00${c}` },
      { label: 'Discount (5%)', value: `−485.50${c}`, color: '#ef4444' },
      { label: 'Tax (15%)', value: `+1,383.67${c}` },
    ];
    const totalsLines = ctx.totalsLines || defaultTotalsLines;
    const totalsRows = totalsLines.map((l) => `<div class="tr"><span>${l.label}</span><span${l.color ? ` style="color:${l.color}"` : ''}>${l.value}</span></div>`).join('');

    return {
      invNo: nz(ctx.invoiceNumber, 'INV-0024'),
      issueDate: nz(ctx.issueDate, '01 Aug 2026'),
      dueDate: nz(ctx.dueDate, '15 Aug 2026'),
      statusLabel: nz(ctx.statusLabel, 'Paid'),
      statusColor: nz(ctx.statusColor, nz(opts.statusColorDefault, '#15803d')),
      billToName: nz(ctx.billToName, 'Acme Corporation'),
      billToLines: nz(ctx.billToLines, 'Jennifer Walters<br>45 Commerce Drive, Suite 3, New York NY 10001'),
      bizContact: nz(ctx.bizContact, 'invoices@example.com · +1 555 000-0001'),
      itemRows,
      totalsRows,
      grandLabel: nz(ctx.grandLabel, nz(opts.grandLabelDefault, 'Total Due')),
      grandValue: nz(ctx.grandValue, `10,608.17${c}`),
      notesHtml: nz(ctx.notesHtml, nz(opts.notesDefault, 'Payment due within 14 days.<br>Bank transfer only - details on file.<br>Thank you for your business!')),
      footerRight: nz(ctx.footerRight, ''),
    };
  }

  // ── Template 1: Classic ── traditional bordered table ────────────────────
  function iTplClassic(ctx) {
    const a = ctx.a, mg = ctx.mg, { biz, addr, c } = iswDummy(ctx);
    const d = iswDocData(ctx, c);
    return `<!DOCTYPE html><html><head><meta charset="UTF-8"><style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
body{font-family:Inter,Arial,sans-serif;font-size:12px;color:#0f172a;background:#fff}
.pg{width:${ctx.geomW}px;position:relative;padding:${mg.top}mm ${mg.right}mm ${mg.bot}mm ${mg.left}mm}
.top{display:flex;justify-content:space-between;align-items:flex-start;padding-bottom:20px;border-bottom:2.5px solid ${a};margin-bottom:24px}
.bn{font-size:21px;font-weight:900;color:${a}}.bi{font-size:10px;color:#64748b;margin-top:5px;line-height:1.6}
.it{font-size:30px;font-weight:900;text-transform:uppercase;color:${a};text-align:right}
.in{font-size:12px;color:#64748b;text-align:right;margin-top:4px}
.meta{display:grid;grid-template-columns:1fr auto;gap:24px;margin-bottom:22px}
.btl{font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:.1em;color:#94a3b8;margin-bottom:6px}
.btn{font-size:14px;font-weight:800}.bti{font-size:11px;color:#64748b;margin-top:3px;line-height:1.5}
.dts{min-width:205px}
.dr{display:flex;justify-content:space-between;font-size:11px;padding:6px 0;border-bottom:1px dashed #e2e8f0}
.dr:last-child{border-bottom:none}.dk{color:#94a3b8}.dv{font-weight:700}
table{width:100%;border-collapse:collapse;margin-bottom:20px}
thead th{background:${a};color:#fff;font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;padding:9px 10px}
thead th.r{text-align:right}
tbody td{font-size:11px;padding:8px 10px;border-bottom:1px solid #e2e8f0}
tbody tr:nth-child(even) td{background:#f8fafc}
td.n{color:#94a3b8;text-align:center;width:26px}td.r{text-align:right}td.b{font-weight:700}
.ds{font-size:10px;color:#94a3b8;display:block;margin-top:1px}
.bot{display:grid;grid-template-columns:1fr 248px;gap:20px}
.nb{padding:13px;border:1px solid #e2e8f0;border-radius:6px;background:#f8fafc}
.nl{font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:.1em;color:#94a3b8;margin-bottom:5px}
.nt{font-size:11px;color:#64748b;line-height:1.55}
.tr{display:flex;justify-content:space-between;font-size:11px;padding:5px 0;border-bottom:1px solid #f1f5f9;color:#475569}
.tr:last-child{border-bottom:none}.tr span:first-child{color:#64748b}
.gr{font-size:15px;font-weight:900;border-top:2.5px solid ${a};margin-top:4px;padding-top:9px}
.gr span:last-child{color:${a}}
.ft{margin-top:22px;padding-top:12px;border-top:1px solid #e2e8f0;display:flex;justify-content:space-between;font-size:10px;color:#94a3b8}
${ctx.hdrCss}</style></head><body><div class="pg">
<div class="top">
  <div><div class="bn">${biz}</div><div class="bi">${addr}${d.bizContact ? '<br>' + d.bizContact : ''}</div></div>
  <div><div class="it">Invoice</div><div class="in">${d.invNo} · ${d.issueDate}</div></div>
</div>
<div class="meta">
  <div><div class="btl">Billed To</div><div class="btn">${d.billToName}</div><div class="bti">${d.billToLines}</div></div>
  <div class="dts">
    <div class="dr"><span class="dk">Issue Date</span><span class="dv">${d.issueDate}</span></div>
    <div class="dr"><span class="dk">Due Date</span><span class="dv">${d.dueDate}</span></div>
    <div class="dr"><span class="dk">Status</span><span class="dv" style="color:${d.statusColor}">${d.statusLabel}</span></div>
  </div>
</div>
<table>
  <thead><tr><th style="width:26px;text-align:center">#</th><th>Description</th><th class="r" style="width:50px">Qty</th><th class="r" style="width:100px">Unit Price</th><th class="r" style="width:100px">Total</th></tr></thead>
  <tbody>${d.itemRows}</tbody>
</table>
<div class="bot">
  <div class="nb"><div class="nl">Notes &amp; Terms</div><div class="nt">${d.notesHtml}</div></div>
  <div>
    ${d.totalsRows}
    <div class="tr gr"><span>${d.grandLabel}</span><span>${d.grandValue}</span></div>
  </div>
</div>
<div class="ft"><span>${d.invNo} · ${biz}</span><span>${d.footerRight || biz}</span></div>
</div></body></html>`;
  }

  // ── Template 2: Bold Banner ── full-width colour header ──────────────────
  function iTplBold(ctx) {
    const a = ctx.a, mg = ctx.mg, { biz, addr, c } = iswDummy(ctx);
    const d = iswDocData(ctx, c);
    return `<!DOCTYPE html><html><head><meta charset="UTF-8"><style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
body{font-family:Inter,Arial,sans-serif;font-size:12px;color:#0f172a;background:#fff}
.pg{width:${ctx.geomW}px;${ctx.geomMinH}position:relative;display:flex;flex-direction:column}
.banner{background:${a};padding:28px ${mg.right}mm 26px ${mg.left}mm;display:flex;justify-content:space-between;align-items:flex-end}
.b-biz{font-size:20px;font-weight:900;color:#fff}
.b-addr{font-size:10px;color:rgba(255,255,255,.7);margin-top:4px;line-height:1.5}
.b-num{font-size:38px;font-weight:900;color:#fff;letter-spacing:-.02em;line-height:1;text-align:right}
.b-lbl{font-size:10px;color:rgba(255,255,255,.7);text-transform:uppercase;letter-spacing:.15em;font-weight:700;margin-bottom:4px;text-align:right}
.body{padding:22px ${mg.right}mm ${mg.bot}mm ${mg.left}mm;flex:1}
.cards{display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-bottom:20px}
.card{padding:13px 15px;border:1.5px solid #e2e8f0;border-radius:7px}
.cl{font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:.1em;color:#94a3b8;margin-bottom:5px}
.cn{font-size:14px;font-weight:800;margin-bottom:3px}
.ci{font-size:11px;color:#64748b;line-height:1.5}
table{width:100%;border-collapse:collapse;margin-bottom:20px}
thead th{font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:#64748b;padding:8px 0;border-bottom:2px solid ${a}}
thead th.r{text-align:right}
tbody td{font-size:11px;padding:9px 0;border-bottom:1px solid #f1f5f9}
td.n{color:#94a3b8;text-align:center;width:26px}td.r{text-align:right}td.b{font-weight:700}
.ds{font-size:10px;color:#94a3b8;display:block;margin-top:1px}
.bot{display:grid;grid-template-columns:1fr 255px;gap:18px}
.nb{padding:13px;border:1.5px solid #e2e8f0;border-radius:7px;background:#f8fafc}
.nl{font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:.1em;color:#94a3b8;margin-bottom:5px}
.nt{font-size:11px;color:#64748b;line-height:1.55}
.tc{border:1.5px solid #e2e8f0;border-radius:7px;overflow:hidden}
.tr{display:flex;justify-content:space-between;font-size:11px;padding:8px 13px;border-bottom:1px solid #f1f5f9;color:#475569}
.tr:last-child{border-bottom:none}.tr span:first-child{color:#64748b}
.gr{background:${a};color:#fff!important;font-weight:900;font-size:14px}
.gr span{color:#fff!important}
${ctx.hdrCss}</style></head><body><div class="pg">
<div class="banner">
  <div><div class="b-biz">${biz}</div><div class="b-addr">${addr}${d.bizContact ? '<br>' + d.bizContact : ''}</div></div>
  <div><div class="b-lbl">Invoice</div><div class="b-num">${d.invNo}</div></div>
</div>
<div class="body">
  <div class="cards">
    <div class="card"><div class="cl">Billed To</div><div class="cn">${d.billToName}</div><div class="ci">${d.billToLines}</div></div>
    <div class="card"><div class="cl">Invoice Details</div><div class="ci" style="line-height:1.9"><b>Issue Date</b> &nbsp; ${d.issueDate}<br><b>Due Date</b> &nbsp;&nbsp; ${d.dueDate}<br><b>Status</b> &nbsp;&nbsp;&nbsp;&nbsp; <span style="color:${d.statusColor};font-weight:700">${d.statusLabel}</span></div></div>
  </div>
  <table>
    <thead><tr><th style="width:26px;text-align:center">#</th><th>Description</th><th class="r" style="width:50px">Qty</th><th class="r" style="width:100px">Unit Price</th><th class="r" style="width:100px">Total</th></tr></thead>
    <tbody>${d.itemRows}</tbody>
  </table>
  <div class="bot">
    <div class="nb"><div class="nl">Notes &amp; Terms</div><div class="nt">${d.notesHtml}</div></div>
    <div class="tc">
      ${d.totalsRows}
      <div class="tr gr"><span>${d.grandLabel}</span><span>${d.grandValue}</span></div>
    </div>
  </div>
</div>
</div></body></html>`;
  }

  // ── Template 3: Minimal ── typography-only, serif, no fills ──────────────
  function iTplMinimal(ctx) {
    const a = ctx.a, mg = ctx.mg, { biz, addr, c } = iswDummy(ctx);
    const d = iswDocData(ctx, c, {
      italicIndex: true,
      notesDefault: 'Payment due within 14 days of invoice date.<br>Bank transfer only - account details on file.<br>Late payments may incur a 1.5% monthly fee.',
      grandLabelDefault: 'Total',
    });
    return `<!DOCTYPE html><html><head><meta charset="UTF-8"><style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
body{font-family:Georgia,'Times New Roman',serif;font-size:12px;color:#1a1a1a;background:#fff}
.pg{width:${ctx.geomW}px;position:relative;padding:${mg.top}mm ${mg.right}mm ${mg.bot}mm ${mg.left}mm}
.top{display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:30px}
.bn{font-size:18px;font-weight:700;font-family:Georgia,serif}
.bi{font-size:10px;color:#6b7280;margin-top:5px;line-height:1.7;font-family:Arial,sans-serif}
.inv-word{font-size:46px;font-weight:700;font-family:Georgia,serif;color:#e5e7eb;line-height:1;text-align:right;letter-spacing:-.02em}
.inv-ref{font-size:11px;color:#6b7280;text-align:right;margin-top:5px;font-family:Arial,sans-serif}
.rule{height:1.5px;background:#1a1a1a;margin-bottom:20px}
.meta{display:flex;justify-content:space-between;margin-bottom:28px}
.btl{font-size:8px;font-weight:700;text-transform:uppercase;letter-spacing:.16em;color:#9ca3af;margin-bottom:5px;font-family:Arial,sans-serif}
.btn{font-size:15px;font-weight:700;font-family:Georgia,serif;margin-bottom:3px}
.bti{font-size:10px;color:#6b7280;line-height:1.6;font-family:Arial,sans-serif}
.dts{text-align:right}
.dr{display:flex;gap:18px;justify-content:flex-end;font-size:11px;padding:3px 0;font-family:Arial,sans-serif}
.dk{color:#9ca3af}.dv{font-weight:700;color:#1a1a1a}
table{width:100%;border-collapse:collapse;margin-bottom:24px;font-family:Arial,sans-serif}
thead th{font-size:8px;font-weight:700;text-transform:uppercase;letter-spacing:.14em;color:#9ca3af;padding:0 0 8px;border-bottom:1.5px solid #1a1a1a}
thead th.r{text-align:right}
tbody td{font-size:11px;padding:9px 0;border-bottom:1px solid #e5e7eb;vertical-align:top}
td.n{color:#d1d5db;text-align:center;width:26px;font-style:italic}td.r{text-align:right}td.b{font-weight:700}
.ds{font-size:10px;color:#9ca3af;display:block;margin-top:1px}
.bot{display:grid;grid-template-columns:1fr 215px;gap:24px}
.nt{font-size:11px;color:#6b7280;line-height:1.65;font-family:Arial,sans-serif;border-top:1px solid #e5e7eb;padding-top:12px}
.tr{display:flex;justify-content:space-between;font-size:11px;padding:5px 0;color:#6b7280;font-family:Arial,sans-serif}
.rule2{height:1px;background:#e5e7eb;margin:4px 0}
.gr{display:flex;justify-content:space-between;font-size:16px;font-weight:700;padding-top:8px;font-family:Georgia,serif;color:#1a1a1a;border-top:1.5px solid #1a1a1a;margin-top:4px}
.ft{margin-top:28px;padding-top:12px;border-top:1px solid #e5e7eb;font-size:9px;color:#9ca3af;text-align:center;letter-spacing:.06em;font-family:Arial,sans-serif;text-transform:uppercase}
${ctx.hdrCss}</style></head><body><div class="pg">
<div class="top">
  <div><div class="bn">${biz}</div><div class="bi">${addr}${d.bizContact ? '<br>' + d.bizContact : ''}</div></div>
  <div><div class="inv-word">INVOICE</div><div class="inv-ref">${d.invNo} / ${d.issueDate}</div></div>
</div>
<div class="rule"></div>
<div class="meta">
  <div><div class="btl">Billed To</div><div class="btn">${d.billToName}</div><div class="bti">${d.billToLines}</div></div>
  <div class="dts">
    <div class="dr"><span class="dk">Issued</span><span class="dv">${d.issueDate}</span></div>
    <div class="dr"><span class="dk">Due</span><span class="dv">${d.dueDate}</span></div>
    <div class="dr"><span class="dk">Status</span><span class="dv">${d.statusLabel}</span></div>
  </div>
</div>
<table>
  <thead><tr><th style="width:26px;text-align:center">#</th><th>Description</th><th class="r" style="width:50px">Qty</th><th class="r" style="width:100px">Rate</th><th class="r" style="width:100px">Amount</th></tr></thead>
  <tbody>${d.itemRows}</tbody>
</table>
<div class="bot">
  <div class="nt">${d.notesHtml}</div>
  <div>
    ${d.totalsRows}
    <div class="rule2"></div>
    <div class="gr"><span>${d.grandLabel}</span><span>${d.grandValue}</span></div>
  </div>
</div>
<div class="ft">Invoice ${d.invNo} &nbsp;·&nbsp; ${biz} &nbsp;·&nbsp; ${d.issueDate}</div>
</div></body></html>`;
  }

  // ── Template 4: Compact ── card info grid, teal accent chips ─────────────
  function iTplCompact(ctx) {
    const a = ctx.a, mg = ctx.mg, { biz, addr, c } = iswDummy(ctx);
    const d = iswDocData(ctx, c);
    return `<!DOCTYPE html><html><head><meta charset="UTF-8"><style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
body{font-family:Inter,Arial,sans-serif;font-size:12px;color:#0f172a;background:#fff}
.pg{width:${ctx.geomW}px;position:relative;padding:${mg.top}mm ${mg.right}mm ${mg.bot}mm ${mg.left}mm}
.topbar{background:${a};border-radius:9px;padding:14px 18px;display:flex;justify-content:space-between;align-items:center;margin-bottom:18px}
.tb-biz{font-size:18px;font-weight:900;color:#fff}
.tb-addr{font-size:10px;color:rgba(255,255,255,.72);margin-top:3px}
.tb-il{font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:.1em;color:rgba(255,255,255,.65);margin-bottom:3px;text-align:right}
.tb-in{font-size:22px;font-weight:900;color:#fff;text-align:right}
.grid4{display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin-bottom:18px}
.gc{padding:10px 12px;border:1.5px solid #e2e8f0;border-radius:7px;border-left:3px solid ${a}}
.gcl{font-size:8px;font-weight:700;text-transform:uppercase;letter-spacing:.09em;color:#94a3b8;margin-bottom:4px}
.gcv{font-size:12px;font-weight:800;color:#0f172a}
.bt-cell{grid-column:span 2;padding:10px 12px;border:1.5px solid #e2e8f0;border-radius:7px;border-left:3px solid ${a}}
table{width:100%;border-collapse:collapse;margin-bottom:18px}
thead th{font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:${a};padding:8px 10px;border-bottom:2px solid ${a};background:${a}14}
thead th.r{text-align:right}
tbody td{font-size:11px;padding:8px 10px;border-bottom:1px solid #f1f5f9}
tbody tr:nth-child(even) td{background:${a}08}
td.n{color:#94a3b8;text-align:center;width:26px}td.r{text-align:right}td.b{font-weight:700}
.ds{font-size:10px;color:#94a3b8;display:block;margin-top:1px}
.bot{display:grid;grid-template-columns:1fr 255px;gap:16px}
.nb{padding:12px;border:1.5px solid #e2e8f0;border-radius:7px;background:#f8fafc}
.nl{font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:.1em;color:#94a3b8;margin-bottom:5px}
.nt{font-size:11px;color:#64748b;line-height:1.55}
.tc{border:1.5px solid #e2e8f0;border-radius:7px;overflow:hidden}
.tr{display:flex;justify-content:space-between;font-size:11px;padding:8px 12px;border-bottom:1px solid #f1f5f9;color:#475569}
.tr:last-child{border-bottom:none}.tr span:first-child{color:#64748b}
.gr{background:${a};font-weight:900;font-size:14px}
.gr span{color:#fff!important}
.ft{margin-top:16px;padding-top:10px;border-top:1px solid #e2e8f0;display:flex;justify-content:space-between;font-size:10px;color:#94a3b8}
${ctx.hdrCss}</style></head><body><div class="pg">
<div class="topbar">
  <div><div class="tb-biz">${biz}</div><div class="tb-addr">${addr}</div></div>
  <div><div class="tb-il">Invoice</div><div class="tb-in">${d.invNo}</div></div>
</div>
<div class="grid4">
  <div class="bt-cell" style="grid-column:span 2">
    <div class="gcl">Billed To</div>
    <div style="font-size:14px;font-weight:800;margin-bottom:3px">${d.billToName}</div>
    <div style="font-size:11px;color:#64748b">${d.billToLines}</div>
  </div>
  <div class="gc"><div class="gcl">Issue Date</div><div class="gcv">${d.issueDate}</div></div>
  <div class="gc"><div class="gcl">Due Date</div><div class="gcv">${d.dueDate}</div></div>
  <div class="gc"><div class="gcl">Status</div><div class="gcv" style="color:${d.statusColor}">${d.statusLabel} ✓</div></div>
  <div class="gc"><div class="gcl">Amount</div><div class="gcv" style="color:${a}">${d.grandValue}</div></div>
</div>
<table>
  <thead><tr><th style="width:26px;text-align:center">#</th><th>Description</th><th class="r" style="width:50px">Qty</th><th class="r" style="width:100px">Unit Price</th><th class="r" style="width:100px">Total</th></tr></thead>
  <tbody>${d.itemRows}</tbody>
</table>
<div class="bot">
  <div class="nb"><div class="nl">Notes &amp; Terms</div><div class="nt">${d.notesHtml}</div></div>
  <div class="tc">
    ${d.totalsRows}
    <div class="tr gr"><span>${d.grandLabel}</span><span>${d.grandValue}</span></div>
  </div>
</div>
<div class="ft"><span>${d.invNo} · ${biz}</span><span>${d.issueDate}</span></div>
</div></body></html>`;
  }

  // ── Template 5: Executive ── dark navy header, gold accent, premium ──────
  function iTplExecutive(ctx) {
    const a = ctx.a, dk = '#0f172a', mg = ctx.mg, { biz, addr, c } = iswDummy(ctx);
    const d = iswDocData(ctx, c, { statusColorDefault: '#4ade80' });
    return `<!DOCTYPE html><html><head><meta charset="UTF-8"><style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
body{font-family:Inter,Arial,sans-serif;font-size:12px;color:#0f172a;background:#fff}
.pg{width:${ctx.geomW}px;${ctx.geomMinH}position:relative;display:flex;flex-direction:column}
.hdr{background:${dk};padding:30px ${mg.right}mm 26px ${mg.left}mm}
.hdr-top{display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:18px}
.biz-n{font-size:22px;font-weight:900;color:#fff;letter-spacing:-.01em}
.biz-i{font-size:10px;color:rgba(255,255,255,.45);margin-top:5px;line-height:1.7}
.il{font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:.15em;color:${a};margin-bottom:5px;text-align:right}
.in{font-size:28px;font-weight:900;color:#fff;text-align:right;letter-spacing:-.01em}
.hdr-rule{height:1px;background:${a};opacity:.45;margin-bottom:16px}
.hdr-meta{display:flex;gap:0}
.hm{border-left:2px solid ${a};padding:0 0 0 12px;margin-right:24px}
.hml{font-size:8px;font-weight:700;text-transform:uppercase;letter-spacing:.12em;color:rgba(255,255,255,.4);margin-bottom:3px}
.hmv{font-size:12px;font-weight:700;color:#fff}
.body{flex:1;padding:22px ${mg.right}mm ${mg.bot}mm ${mg.left}mm}
.bt{margin-bottom:20px;padding:13px 15px;border:1px solid #e2e8f0;border-radius:6px;border-left:3px solid ${a}}
.btl{font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:.1em;color:#94a3b8;margin-bottom:5px}
.btn{font-size:14px;font-weight:800;margin-bottom:3px}
.bti{font-size:11px;color:#64748b;line-height:1.5}
table{width:100%;border-collapse:collapse;margin-bottom:20px}
thead th{background:${dk};color:${a};font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;padding:9px 10px}
thead th.r{text-align:right}
tbody td{font-size:11px;padding:9px 10px;border-bottom:1px solid #e2e8f0}
tbody tr:nth-child(even) td{background:#f8fafc}
td.n{color:#94a3b8;text-align:center;width:26px}td.r{text-align:right}td.b{font-weight:700}
.ds{font-size:10px;color:#94a3b8;display:block;margin-top:1px}
.bot{display:grid;grid-template-columns:1fr 248px;gap:20px}
.nb{padding:13px;border:1px solid #e2e8f0;border-radius:6px;background:#f8fafc}
.nl{font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:.1em;color:#94a3b8;margin-bottom:5px}
.nt{font-size:11px;color:#64748b;line-height:1.55}
.tr{display:flex;justify-content:space-between;font-size:11px;padding:5px 0;border-bottom:1px solid #f1f5f9;color:#475569}
.tr:last-child{border-bottom:none}.tr span:first-child{color:#64748b}
.gr{font-size:15px;font-weight:900;border-top:2px solid ${a};margin-top:4px;padding-top:9px}
.gr span:last-child{color:${a}}
.ft{margin-top:22px;padding-top:12px;border-top:1px solid #e2e8f0;display:flex;justify-content:space-between;font-size:10px;color:#94a3b8}
${ctx.hdrCss}</style></head><body><div class="pg">
<div class="hdr">
  <div class="hdr-top">
    <div><div class="biz-n">${biz}</div><div class="biz-i">${addr}${d.bizContact ? '<br>' + d.bizContact : ''}</div></div>
    <div><div class="il">Invoice</div><div class="in">${d.invNo}</div></div>
  </div>
  <div class="hdr-rule"></div>
  <div class="hdr-meta">
    <div class="hm"><div class="hml">Issue Date</div><div class="hmv">${d.issueDate}</div></div>
    <div class="hm"><div class="hml">Due Date</div><div class="hmv">${d.dueDate}</div></div>
    <div class="hm"><div class="hml">Status</div><div class="hmv" style="color:${d.statusColor}">${d.statusLabel}</div></div>
  </div>
</div>
<div class="body">
  <div class="bt"><div class="btl">Billed To</div><div class="btn">${d.billToName}</div><div class="bti">${d.billToLines}</div></div>
  <table>
    <thead><tr><th style="width:26px;text-align:center">#</th><th>Description</th><th class="r" style="width:50px">Qty</th><th class="r" style="width:100px">Unit Price</th><th class="r" style="width:100px">Total</th></tr></thead>
    <tbody>${d.itemRows}</tbody>
  </table>
  <div class="bot">
    <div class="nb"><div class="nl">Notes &amp; Terms</div><div class="nt">${d.notesHtml}</div></div>
    <div>
      ${d.totalsRows}
      <div class="tr gr"><span>${d.grandLabel}</span><span>${d.grandValue}</span></div>
    </div>
  </div>
  <div class="ft"><span>${d.invNo} · ${biz}</span><span>${d.footerRight || biz}</span></div>
</div>
</div></body></html>`;
  }

  const INV_TPL_BUILDERS = { classic: iTplClassic, bold: iTplBold, minimal: iTplMinimal, compact: iTplCompact, executive: iTplExecutive };

  // "Custom HTML" template card - prints from the business's own HTML layout
  const INV_CUSTOM_TPL = { id: 'custom', name: 'Custom HTML', desc: 'Your own uploaded / edited HTML layout', swatch: 'linear-gradient(135deg,#1e3a8a 0%,#1e3a8a 50%,#f59e0b 50%)', accent: '#1e3a8a' };
  // Server limits (InvoiceAppearanceService / QuotationTemplateService)
  const QTPL_MAX_HTML = 60000;
  const ICD_MAX_HTML = 5000;
  const ICD_MAX_BLOCKS = 12;
  const ICD_MAX_SIGN = 24000; // one signature image (data URL)
  const ICD_MAX_BLOCKS_JSON = 60000; // all blocks together

  // ── Custom data blocks ─────────────────────────────────────────────────
  // Ported from the full desktop app (`_icd*` in electron_app app.js). Rich
  // text blocks (bank details, payment terms, signature line...) added in
  // Invoice / Quotation Setup. Each block sits in a named spot of the layout
  // or at a free x/y position (mm from the page's top-left) set by dragging it
  // on the preview. Block: { id, title, html, pos, align, width, size, style, x, y, show, border }
  // A signature block (kind 'sign') also has sig_* fields: uploaded signature
  // image(s), line, label, name, date (the document's date, a blank line or
  // none) and layout. Same rules on the server (QuotationTemplateService).
  const ICD_POSITIONS = {
    'after-header': 'Below the header',
    'before-items': 'Above the items table',
    'after-items': 'Below the items table',
    'after-totals': 'Below the totals',
    bottom: 'Bottom of the invoice',
    free: 'Free position',
  };
  // The layout spots a free block can be pinned to: x / y are mm from the spot
  // and width is % of its column, so the block moves with the content. Anchor
  // 'page' (older setups) keeps x / y from the page's top-left.
  const ICD_ANCHORS = ['after-header', 'before-items', 'after-items', 'after-totals', 'bottom'];

  function icdNormalize(b) {
    const n = (v, lo, hi, d) => { const x = parseFloat(v); return isNaN(x) ? d : Math.min(hi, Math.max(lo, x)); };
    return {
      ...(b?.kind === 'sign' ? icdNormalizeSign(b, n) : { kind: 'text' }),
      id: String(b?.id || ('cd' + Date.now().toString(36) + Math.random().toString(36).slice(2, 6))),
      title: String(b?.title || '').slice(0, 80),
      html: String(b?.html || ''),
      pos: ICD_POSITIONS[b?.pos] ? b.pos : 'after-totals',
      anchor: ICD_ANCHORS.includes(b?.anchor) ? b.anchor : 'page',
      align: ['left', 'center', 'right'].includes(b?.align) ? b.align : 'left',
      width: Math.round(n(b?.width, 10, 100, 100)),
      size: Math.round(n(b?.size, 8, 20, 11)),
      style: ['plain', 'box', 'accent'].includes(b?.style) ? b.style : 'plain',
      x: Math.round(n(b?.x, 0, 400, 15) * 10) / 10,
      y: Math.round(n(b?.y, 0, 2000, 40) * 10) / 10,
      show: b?.show !== false,
      border: b?.border !== false,
    };
  }

  const icdSignSrc = (v) => (typeof v === 'string' && v.length <= ICD_MAX_SIGN && /^data:image\/(png|jpe?g);base64,[A-Za-z0-9+/=]+$/.test(v) ? v : '');

  // A label left empty stays empty; a missing one gets the default
  function icdNormalizeSign(b, n) {
    const str = (k, max, d) => (b[k] === undefined ? d : String(b[k] ?? '').slice(0, max));
    return {
      kind: 'sign',
      sig_img: icdSignSrc(b.sig_img),
      sig_img2: icdSignSrc(b.sig_img2),
      sig_label: str('sig_label', 60, 'Authorised Signature'),
      sig_label2: str('sig_label2', 60, 'Received By'),
      sig_name: str('sig_name', 80, ''),
      sig_name2: str('sig_name2', 80, ''),
      sig_dlabel: str('sig_dlabel', 40, 'Date'),
      sig_line: b.sig_line !== false,
      sig_date: ['auto', 'blank', 'off'].includes(b.sig_date) ? b.sig_date : 'auto',
      sig_layout: ['side', 'stack', 'two'].includes(b.sig_layout) ? b.sig_layout : 'side',
      sig_h: Math.round(n(b.sig_h, 8, 40, 16)),
    };
  }

  function icdHasContent(b) {
    if (b.kind === 'sign') return true;
    return !!(b.title.trim() || (b.html || '').replace(/<[^>]*>|&nbsp;/g, '').trim() || /<(hr|li)\b/i.test(b.html || ''));
  }

  // 'YYYY-MM-DD…' → '17 Dec 2026' (the server prints the same); anything else as is
  function icdFmtDate(v) {
    const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(v || ''));
    if (!m) return String(v || '');
    return `${m[3]} ${['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'][+m[2] - 1] || m[2]} ${m[1]}`;
  }

  // A signature block's body: signer cell(s) with image, line, label and name,
  // and the date beside or under it. Tables, not flex, so the server's dompdf
  // PDFs match. Mirrors QuotationTemplateService::signHtml.
  function icdSignHtml(b, date) {
    const h = b.sig_h;
    const dateTxt = b.sig_date === 'auto' ? icdFmtDate(date) : '';
    const dl = esc(b.sig_dlabel);
    const line = '<div class="icd-sg-l"></div>';
    const area = (inner, hh) => `<table class="icd-sg-a" style="height:${hh}mm"><tr><td>${inner}</td></tr></table>`;
    const cell = (src, label, name, extra = '') => area(src ? `<img src="${esc(src)}" alt="" style="max-height:${h}mm">` : '', h)
      + (b.sig_line ? line : '')
      + (label ? `<div class="icd-sg-b">${esc(label)}</div>` : '')
      + (name ? `<div class="icd-sg-n">${esc(name)}</div>` : '')
      + extra;
    const dateCell = (hh) => area(esc(dateTxt), hh)
      + (b.sig_line || !dateTxt ? line : '')
      + (dl ? `<div class="icd-sg-b">${dl}</div>` : '');
    const inline = b.sig_date === 'off' ? '' : `<div class="icd-sg-d">${dl ? dl + ': ' : ''}${dateTxt ? esc(dateTxt) : '<span class="icd-sg-dl"></span>'}</div>`;
    const row = (cells) => {
      const w = Math.round((100 - 8 * (cells.length - 1)) / cells.length * 100) / 100;
      return `<table class="icd-sg"><tr>${cells.map((c, i) => (i ? '<td style="width:8%"></td>' : '') + `<td style="width:${w}%">${c}</td>`).join('')}</tr></table>`;
    };
    if (b.sig_layout === 'two') {
      return row([cell(b.sig_img, b.sig_label, b.sig_name, inline), cell(b.sig_img2, b.sig_label2, b.sig_name2, inline)]);
    }
    const sign = cell(b.sig_img, b.sig_label, b.sig_name);
    if (b.sig_date === 'off') return row([sign]);
    return b.sig_layout === 'stack'
      ? row([sign + '<div class="icd-sg-sp"></div>' + dateCell(7)])
      : row([sign, dateCell(h)]);
  }

  // Reads a signature photo or scan: the paper turns transparent, the image is
  // cropped to the ink and shrunk until the PNG fits ICD_MAX_SIGN characters.
  // Errors carry an English message for t().
  async function icdReadSignature(file) {
    if (!/^image\/(png|jpe?g)$/i.test(file?.type || '')) throw new Error('Choose a PNG or JPG image.');
    if (file.size > 10 * 1024 * 1024) throw new Error('That image is too large (max 10 MB).');
    const url = URL.createObjectURL(file);
    try {
      const img = await new Promise((resolve, reject) => {
        const i = new Image();
        i.onload = () => resolve(i);
        i.onerror = () => reject(new Error('Could not read that image.'));
        i.src = url;
      });
      const s = Math.min(1, 1400 / Math.max(img.naturalWidth, img.naturalHeight, 1));
      const w = Math.max(1, Math.round(img.naturalWidth * s)), h = Math.max(1, Math.round(img.naturalHeight * s));
      const c = document.createElement('canvas');
      c.width = w; c.height = h;
      const ctx = c.getContext('2d', { willReadFrequently: true });
      ctx.drawImage(img, 0, 0, w, h);
      const d = ctx.getImageData(0, 0, w, h), px = d.data;
      let x0 = w, y0 = h, x1 = -1, y1 = -1;
      for (let y = 0; y < h; y++) {
        for (let x = 0; x < w; x++) {
          const i = (y * w + x) * 4;
          const lum = 0.299 * px[i] + 0.587 * px[i + 1] + 0.114 * px[i + 2];
          // Light paper fades out; ink keeps its colour with soft edges
          const a = px[i + 3] * Math.max(0, Math.min(1, (225 - lum) / 60));
          px[i + 3] = a;
          if (a > 24) { if (x < x0) x0 = x; if (x > x1) x1 = x; if (y < y0) y0 = y; if (y > y1) y1 = y; }
        }
      }
      if (x1 < 0) throw new Error('No signature found in that image. Use dark ink on a light background.');
      ctx.putImageData(d, 0, 0);
      x0 = Math.max(0, x0 - 4); y0 = Math.max(0, y0 - 4); x1 = Math.min(w - 1, x1 + 4); y1 = Math.min(h - 1, y1 + 4);
      const cw = x1 - x0 + 1, ch = y1 - y0 + 1;
      let scale = Math.min(1, 600 / cw, 200 / ch);
      for (let k = 0; k < 14; k++) {
        const o = document.createElement('canvas');
        o.width = Math.max(1, Math.round(cw * scale));
        o.height = Math.max(1, Math.round(ch * scale));
        o.getContext('2d').drawImage(c, x0, y0, cw, ch, 0, 0, o.width, o.height);
        const out = o.toDataURL('image/png');
        if (out.length <= ICD_MAX_SIGN) return out;
        scale *= 0.82;
      }
      throw new Error('That signature image is too detailed. Try a cleaner scan.');
    } finally {
      URL.revokeObjectURL(url);
    }
  }

  // Inserts the blocks into a finished invoice document (any template, or a
  // Custom HTML layout). opts: { accent, mg: { left, right }, date, editable, selId }.
  // date is what signature blocks print; editable adds the preview-only drag affordances.
  function icdInject(html, blocks, opts = {}) {
    const list = (blocks || []).map(icdNormalize).filter((b) => b.show && icdHasContent(b));
    if (!list.length || typeof DOMParser === 'undefined') return html;
    let doc;
    try { doc = new DOMParser().parseFromString(html, 'text/html'); } catch (_) { return html; }
    const a = /^#[0-9a-f]{3,8}$/i.test(opts.accent || '') ? opts.accent : '#1d4ed8';
    const mL = parseFloat(opts.mg?.left) || 0, mR = parseFloat(opts.mg?.right) || 0;

    const css = doc.createElement('style');
    css.textContent = `
.icd-blk{color:#334155;line-height:1.5;box-sizing:border-box;page-break-inside:avoid;break-inside:avoid;word-wrap:break-word}
.icd-blk.icd-slot{margin-top:14px;margin-bottom:14px}
.icd-blk.icd-free{position:absolute;z-index:3;margin:0}
.icd-pin{position:relative;height:0;margin:0;padding:0;border:0;overflow:visible}
.icd-blk.icd-box{border:1px solid #e2e8f0;background:#f8fafc;border-radius:6px;padding:10px 12px}
.icd-blk.icd-accent{border-left:3px solid ${a};padding:2px 0 2px 10px}
.icd-blk.icd-accent.icd-r{border-left:0;border-right:3px solid ${a};padding:2px 10px 2px 0}
.icd-blk.icd-nob{border:0}
.icd-blk.icd-accent.icd-nob{padding:0}
.icd-t{font-size:.82em;font-weight:700;text-transform:uppercase;letter-spacing:.1em;color:#94a3b8;margin-bottom:5px}
.icd-accent .icd-t{color:${a}}
.icd-blk p,.icd-blk ul,.icd-blk ol,.icd-blk blockquote{margin:0 0 .45em}
.icd-blk>.icd-c>:last-child{margin-bottom:0}
.icd-blk h2{font-size:1.3em;font-weight:800;margin:0 0 .35em;color:#0f172a}
.icd-blk h3{font-size:1.1em;font-weight:700;margin:0 0 .3em;color:#0f172a}
.icd-blk ul,.icd-blk ol{padding-left:1.4em}.icd-blk ul{list-style:disc}.icd-blk ol{list-style:decimal}
.icd-blk.icd-r ul,.icd-blk.icd-r ol{list-style-position:inside;padding-left:0}
.icd-blk blockquote{border-left:2px solid #cbd5e1;padding-left:8px;color:#64748b}
.icd-blk hr{border:0;border-top:1px solid #cbd5e1;margin:.5em 0}
.icd-blk a{color:inherit}
.icd-blk .icd-sg,.icd-blk .icd-sg-a{width:100% !important;border-collapse:collapse;table-layout:fixed;margin:0 !important;border:0 !important;font-size:inherit !important}
.icd-blk .icd-sg td{border:0 !important;background:transparent !important;padding:0 !important;text-align:center !important;font-size:inherit !important;color:inherit;vertical-align:top}
.icd-blk .icd-sg-a td{vertical-align:bottom;padding-bottom:2px !important}
.icd-sg-a img{max-width:100%;-webkit-user-drag:none}
.icd-sg-l{border-top:1px solid #475569;margin:0 6%}
.icd-sg-b{font-size:.88em;color:#64748b;margin-top:3px}
.icd-sg-n{font-weight:700;color:#0f172a;margin-top:1px}
.icd-sg-d{font-size:.88em;color:#64748b;margin-top:5px}
.icd-sg-dl{display:inline-block;width:50%;height:.9em;border-bottom:1px solid #475569}
.icd-sg-sp{height:4mm}
${opts.editable ? `.icd-blk{cursor:move;user-select:none}.icd-blk:hover{outline:1.5px dashed ${a};outline-offset:3px}
.icd-blk.icd-sel{outline:1.5px dashed ${a};outline-offset:5px}.icd-blk.icd-drag{opacity:.85;outline-style:solid}` : ''}`;
    doc.head.appendChild(css);

    const pg = doc.querySelector('.pg') || doc.body;
    const table = pg.querySelector('table');
    // The column that holds the items table (.pg itself, or a padded .body)
    const col = table?.parentElement || pg;
    const childOf = (root, el) => { while (el && el.parentElement !== root) el = el.parentElement; return el; };
    const anchor = (pos) => {
      const hdr = doc.querySelector('.top,.banner,.hdr-top,.topbar,.hdr,header');
      const ft = col.querySelector(':scope > .ft, :scope > footer');
      switch (pos) {
        case 'after-header': {
          if (col !== pg) return { parent: col, before: col.firstChild };
          const h = hdr && childOf(col, hdr);
          return h ? { parent: col, before: h.nextSibling } : { parent: col, before: col.firstChild };
        }
        case 'before-items': return table ? { parent: table.parentElement, before: table } : { parent: col, before: ft || null };
        case 'after-items': return table ? { parent: table.parentElement, before: table.nextSibling } : { parent: col, before: ft || null };
        case 'after-totals': {
          const tot = table?.nextElementSibling;
          if (tot && tot !== ft) return { parent: col, before: tot.nextSibling };
          return table ? { parent: table.parentElement, before: table.nextSibling } : { parent: col, before: ft || null };
        }
        default: return { parent: col, before: ft || null }; // bottom
      }
    };

    // Saved blocks were cleaned by the server; the editor's live copy by RichText
    const clean = (h) => (window.RichText ? window.RichText.clean(h) : qtplSanitize(h));
    const build = (b) => {
      const el = doc.createElement('div');
      el.dataset.icd = b.id;
      const free = b.pos === 'free';
      el.className = `icd-blk ${free ? 'icd-free' : 'icd-slot'}${b.style !== 'plain' ? ' icd-' + b.style : ''}${b.border ? '' : ' icd-nob'}${b.align === 'right' ? ' icd-r' : ''}${opts.selId === b.id ? ' icd-sel' : ''}`;
      let st = `font-size:${b.size}px;text-align:${b.align};`;
      if (free && b.anchor !== 'page') {
        // Inside its spot's pin: x / y from the spot, width % of the column
        st += `left:${b.x}mm;top:${b.y}mm;width:${b.width}%;`;
      } else if (free) {
        st += `left:${b.x}mm;top:${b.y}mm;width:calc((100% - ${mL + mR}mm) * ${b.width / 100});`;
      } else {
        st += `width:${b.width}%;`;
        if (b.align === 'center') st += 'margin-left:auto;margin-right:auto;';
        if (b.align === 'right') st += 'margin-left:auto;';
      }
      el.setAttribute('style', st);
      el.innerHTML = (b.title.trim() ? `<div class="icd-t">${esc(b.title.trim())}</div>` : '') + `<div class="icd-c">${b.kind === 'sign' ? icdSignHtml(b, opts.date) : clean(b.html)}</div>`;
      return el;
    };

    // Blocks keep their list order within a spot. Every anchor is found before
    // anything is inserted, so one spot's blocks never shift another's anchor.
    // Free blocks pinned to a spot go in a zero-height pin at the top of that
    // spot. The editable preview gets a pin at every spot, so a drop can be
    // measured against the nearest one above it.
    const groups = {}, pins = {};
    list.forEach((b) => {
      const pinned = b.pos === 'free' && b.anchor !== 'page';
      const into = pinned ? pins : groups;
      const key = pinned ? b.anchor : b.pos;
      (into[key] = into[key] || []).push(b);
    });
    const spots = ICD_ANCHORS.filter((p) => groups[p] || pins[p] || opts.editable).map((p) => ({ p, ...anchor(p) }));
    spots.forEach(({ p, parent, before }) => {
      const frag = doc.createDocumentFragment();
      if (pins[p] || opts.editable) {
        const pin = doc.createElement('div');
        pin.className = 'icd-pin';
        pin.dataset.icdPin = p;
        (pins[p] || []).forEach((b) => pin.appendChild(build(b)));
        frag.appendChild(pin);
      }
      (groups[p] || []).forEach((b) => frag.appendChild(build(b)));
      parent.insertBefore(frag, before && before.parentNode === parent ? before : null);
    });
    if (groups.free) {
      if (pg === doc.body && !doc.body.style.position) doc.body.style.position = 'relative';
      groups.free.forEach((b) => pg.appendChild(build(b)));
    }
    return '<!DOCTYPE html>\n' + doc.documentElement.outerHTML;
  }

  // ── Custom HTML templates ──────────────────────────────────────────────
  // Ported from the full desktop app (`_qtpl*`). Invoice / Quotation Setup can
  // print from the business's own HTML (uploaded as a .html file or edited in
  // the setup window). Placeholders, mustache-style:
  //   {{field}}              escaped value - newlines become <br>
  //   {{{field}}}            raw HTML
  //   {{#items}}…{{/items}}  repeated once per line item (item fields win inside)
  //   {{#field}}…{{/field}}  shown when field is truthy, {{^field}}…{{/field}} when not
  const QTPL_FIELDS = [
    { group: 'Document', items: [
      ['doc_title', 'Quotation / Invoice'], ['doc_title_upper', 'QUOTATION / INVOICE'], ['number', 'Document number'],
      ['date', 'Issue date (dd/mm/yyyy)'], ['valid_until', 'Valid until / due date'], ['reference', 'Customer reference'],
      ['status', 'Status'], ['notes', 'Notes'],
    ] },
    { group: 'Customer', items: [
      ['customer_name', 'Name'], ['customer_contact', 'Contact person'], ['customer_address', 'Address'], ['customer_phone', 'Phone'], ['customer_email', 'Email'],
    ] },
    { group: 'Business', items: [
      ['business_name', 'Business name'], ['business_address', 'Address'], ['logo_url', 'Logo image URL'], ['accent', 'Accent colour'],
    ] },
    { group: 'Totals', items: [
      ['subtotal', 'Subtotal'], ['discount', 'Discount'], ['tax_amount', 'Tax / VAT'], ['total', 'Grand total'],
      ['tax_rate', 'Tax rate %'], ['currency', 'Currency'],
    ] },
    { group: 'Line items - inside {{#items}}', items: [
      ['no_padded', 'Line no. (01)'], ['name', 'Item name (1st line)'], ['details', 'Item details (other lines + note)'], ['note', 'Item note only'],
      ['qty', 'Quantity'], ['unit_price', 'Unit price'], ['net', 'Price after discount'], ['tax', 'Tax'], ['total', 'Line total incl. tax'],
    ] },
  ];

  function qtplParse(src) {
    const root = { children: [] }, stack = [root];
    const re = /\{\{\{\s*([\w.]+)\s*\}\}\}|\{\{\s*([#^/]?)\s*([\w.]+)\s*\}\}/g;
    let last = 0, m;
    while ((m = re.exec(src))) {
      const top = stack[stack.length - 1];
      if (m.index > last) top.children.push(src.slice(last, m.index));
      last = re.lastIndex;
      if (m[1]) { top.children.push({ t: 'raw', k: m[1] }); continue; }
      const op = m[2], key = m[3];
      if (op === '#' || op === '^') {
        const node = { t: op, k: key, children: [] };
        top.children.push(node);
        stack.push(node);
      } else if (op === '/') {
        if (stack.length > 1 && top.k === key) stack.pop();
      } else {
        top.children.push({ t: 'var', k: key });
      }
    }
    if (last < src.length) stack[stack.length - 1].children.push(src.slice(last));
    return root;
  }

  function qtplLookup(ctxs, key) {
    const [head, ...rest] = key.split('.');
    for (let i = ctxs.length - 1; i >= 0; i--) {
      const c = ctxs[i];
      if (c && typeof c === 'object' && head in c) return rest.reduce((v, p) => (v == null ? v : v[p]), c[head]);
    }
    return undefined;
  }

  function qtplRenderNodes(nodes, ctxs) {
    return nodes.map((n) => {
      if (typeof n === 'string') return n;
      const v = qtplLookup(ctxs, n.k);
      if (n.t === 'var') return v == null ? '' : esc(v).replace(/\r?\n/g, '<br>');
      if (n.t === 'raw') return v == null ? '' : String(v);
      const truthy = Array.isArray(v) ? v.length > 0 : !!v;
      if (n.t === '^') return truthy ? '' : qtplRenderNodes(n.children, ctxs);
      if (!truthy) return '';
      if (Array.isArray(v)) return v.map((item) => qtplRenderNodes(n.children, [...ctxs, item])).join('');
      return qtplRenderNodes(n.children, typeof v === 'object' ? [...ctxs, v] : ctxs);
    }).join('');
  }

  // Uploaded HTML must not run code in the app: strips scripts, frames,
  // inline handlers and javascript: links.
  function qtplSanitize(html) {
    return String(html || '')
      .replace(/<script\b[\s\S]*?<\/script\s*>/gi, '')
      .replace(/<script\b[^>]*>/gi, '')
      .replace(/<(iframe|object|embed)\b[\s\S]*?<\/\1\s*>/gi, '')
      .replace(/<(iframe|object|embed)\b[^>]*>/gi, '')
      .replace(/\son[a-z]+\s*=\s*("[^"]*"|'[^']*'|[^\s>]+)/gi, '')
      .replace(/(href|src)\s*=\s*(["'])\s*javascript:[^"']*\2/gi, '$1=$2#$2');
  }

  function qtplNum(n) {
    return (parseFloat(n) || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  // 'YYYY-MM-DD…' → dd/mm/yyyy; anything else is passed through unchanged
  function qtplDate(v) {
    const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(v || '');
    return m ? `${m[3]}/${m[2]}/${m[1]}` : (v || '');
  }

  // ic: { paper, orientation, color, mgTop, mgBot, mgLeft, mgRight }
  // biz: { name, address, logoUrl, currency }
  // inv: { invoice_number, issue_date, due_date, reference, status, status_label,
  //        notes, customer_*, items[{ description, quantity, unit_price,
  //        discount_amount, tax_rate, tax_amount, notes }], subtotal,
  //        discount_amount, tax_amount, total, kind: 'invoice'|'quotation' }
  function qtplData(inv, ic, biz = {}) {
    const isQt = inv.kind === 'quotation';
    const docTitle = isQt ? 'Quotation' : 'Invoice';
    const rates = [];
    const items = (inv.items || []).map((it, i) => {
      const qty = parseFloat(it.quantity) || 0;
      const unit = parseFloat(it.unit_price) || 0;
      const gross = qty * unit;
      const disc = Math.min(gross, parseFloat(it.discount_amount) || 0);
      const net = Math.max(0, gross - disc);
      const rate = parseFloat(it.tax_rate) || 0;
      const tax = it.tax_amount != null ? parseFloat(it.tax_amount) || 0 : net * rate / 100;
      if (rate > 0) rates.push(rate);
      const lines = String(it.description || '').split(/\r?\n/);
      const qtyStr = qty % 1 === 0 ? String(qty) : qty.toFixed(2);
      const note = String(it.notes || '').trim();
      return {
        no: i + 1,
        no_padded: String(i + 1).padStart(2, '0'),
        name: lines[0],
        details: [lines.slice(1).join('\n').trim(), note].filter(Boolean).join('\n'),
        description: it.description || '',
        note,
        qty: qtyStr,
        qty_padded: qty % 1 === 0 ? qtyStr.padStart(2, '0') : qtyStr,
        unit_price: qtplNum(unit),
        gross: qtplNum(gross),
        discount: qtplNum(disc),
        has_discount: disc > 0.001,
        net: qtplNum(net),
        unit_net: qtplNum(qty ? net / qty : 0),
        tax: qtplNum(tax),
        tax_rate: rate || '',
        total: qtplNum(net + tax),
      };
    });
    const disc = parseFloat(inv.discount_amount) || 0;
    const tax = parseFloat(inv.tax_amount) || 0;
    const geom = iswGeom(ic.paper, ic.orientation);
    return {
      doc_title: docTitle,
      doc_title_upper: docTitle.toUpperCase(),
      is_quotation: isQt,
      is_invoice: !isQt,
      number: inv.invoice_number || '',
      date: qtplDate(inv.issue_date),
      valid_until: qtplDate(inv.due_date),
      due_date: qtplDate(inv.due_date),
      reference: inv.reference || '',
      status: inv.status_label || inv.status || '',
      notes: inv.notes || '',
      customer_name: inv.customer_name || 'Walk-in Customer',
      customer_contact: inv.customer_contact || '',
      customer_address: inv.customer_address || '',
      customer_phone: inv.customer_phone || '',
      customer_email: inv.customer_email || '',
      business_name: biz.name || 'Your Business',
      business_address: biz.address || '',
      logo_url: biz.logoUrl || '',
      accent: ic.color || INV_CUSTOM_TPL.accent,
      currency: biz.currency || '',
      items,
      subtotal: qtplNum(inv.subtotal),
      discount: qtplNum(disc),
      has_discount: disc > 0.001,
      tax_amount: qtplNum(tax),
      has_tax: tax > 0.001,
      total: qtplNum(inv.total),
      // Most common line tax rate, for headings like "VAT (18%)"
      tax_rate: rates.length ? rates.sort((x, y) => rates.filter((r) => r === y).length - rates.filter((r) => r === x).length)[0] : '',
      page_width_mm: geom.wMm,
      page_height_mm: geom.hMm,
      mg_top: ic.mgTop ?? 20,
      mg_bottom: ic.mgBot ?? 20,
      mg_left: ic.mgLeft ?? 15,
      mg_right: ic.mgRight ?? 15,
    };
  }

  function qtplBuildDoc(html, inv, ic, biz) {
    const out = qtplRenderNodes(qtplParse(qtplSanitize(html)).children, [qtplData(inv, ic, biz)]);
    // Paper size from the setup goes first so the template's own @page can still override it
    const pageCss = `<style>${iswPageAtCss(iswGeom(ic.paper, ic.orientation))}</style>`;
    if (/<head\b[^>]*>/i.test(out)) return out.replace(/<head\b[^>]*>/i, (h) => h + pageCss);
    return `<!DOCTYPE html><html><head><meta charset="UTF-8">${pageCss}</head><body>${out}</body></html>`;
  }

  // Sample document for the setup preview, in the wording of the kind being edited
  function qtplSampleInv(kind) {
    const isQt = kind === 'quotation';
    const today = new Date();
    const iso = (d) => d.toISOString().slice(0, 10);
    const items = [
      { description: 'Brand Identity Design\nLogo, colour palette, typography kit', quantity: 1, unit_price: 18000, discount_amount: 1000, tax_rate: 18 },
      { description: 'UI / UX Design\n10 screens, mobile-first', quantity: 1, unit_price: 35000, discount_amount: 0, tax_rate: 18 },
      { description: 'Monthly Hosting & Support\nVPS, monitoring, daily backups', quantity: 3, unit_price: 1200, discount_amount: 0, tax_rate: 18 },
    ];
    let sub = 0, disc = 0, tax = 0;
    items.forEach((it) => {
      const g = it.quantity * it.unit_price;
      sub += g;
      disc += it.discount_amount;
      tax += (g - it.discount_amount) * it.tax_rate / 100;
    });
    return {
      kind: isQt ? 'quotation' : 'invoice',
      invoice_number: isQt ? 'QT-0024' : 'INV-0024',
      issue_date: iso(today),
      due_date: iso(new Date(today.getTime() + 14 * 864e5)),
      reference: 'PO-118',
      status: 'paid',
      status_label: isQt ? 'Draft' : 'Paid',
      customer_name: 'Acme Corporation',
      customer_address: '45 Commerce Drive\nColombo 03',
      customer_phone: '011-2000000',
      customer_email: 'accounts@acme.example',
      notes: 'Thank you for your business!',
      items,
      subtotal: sub,
      discount_amount: disc,
      tax_amount: tax,
      total: sub - disc + tax,
    };
  }

  // Starter layouts for the "Start from a layout" menu
  const QTPL_STARTERS = {
    blank: `<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<style>
  *{box-sizing:border-box;margin:0;padding:0}
  body{font-family:Arial,Helvetica,sans-serif;font-size:12px;color:#111;background:#fff}
  .page{padding:{{mg_top}}mm {{mg_right}}mm {{mg_bottom}}mm {{mg_left}}mm}
  h1{color:{{accent}};font-size:26px}
  table{width:100%;border-collapse:collapse;margin-top:6mm}
  th,td{border:1px solid #ccc;padding:6px 8px}
  th{background:{{accent}};color:#fff;text-align:left}
  .r{text-align:right}
</style>
</head>
<body>
<div class="page">
  {{#logo_url}}<img src="{{logo_url}}" alt="" style="height:60px">{{/logo_url}}
  <h1>{{doc_title_upper}} {{number}}</h1>
  <p>{{business_name}}<br>{{business_address}}</p>
  <p style="margin-top:4mm"><b>To:</b> {{customer_name}}<br>{{customer_address}}</p>
  <p><b>Date:</b> {{date}} &nbsp; <b>{{#is_quotation}}Valid until{{/is_quotation}}{{^is_quotation}}Due{{/is_quotation}}:</b> {{valid_until}}</p>
  <table>
    <thead><tr><th>#</th><th>Item</th><th class="r">Qty</th><th class="r">Unit Price</th><th class="r">Total</th></tr></thead>
    <tbody>
      {{#items}}<tr><td>{{no}}</td><td><b>{{name}}</b><br>{{details}}</td><td class="r">{{qty}}</td><td class="r">{{unit_price}}</td><td class="r">{{total}}</td></tr>{{/items}}
    </tbody>
  </table>
  <p class="r" style="margin-top:4mm">Subtotal: {{subtotal}}<br>Discount: {{discount}}<br>Tax: {{tax_amount}}<br><b>Total: {{currency}} {{total}}</b></p>
  {{#notes}}<p style="margin-top:4mm">{{notes}}</p>{{/notes}}
</div>
</body>
</html>
`,
  };

  // The finished print document for a saved setup: the business's Custom HTML
  // layout (when chosen and not empty) or the template HTML the caller built,
  // plus the custom data blocks. setup is the Invoice Setup shape (server
  // `online/invoice-setup` fields, incl. custom_html / custom_blocks).
  function invFinishDoc(setup, templateHtml, inv, biz) {
    const s = setup || {};
    const isCustom = s.template === 'custom' && String(s.custom_html || '').trim() !== '';
    const num = (v, d) => (Number.isFinite(Number(v)) && v !== null && v !== '' ? Number(v) : d);
    const ic = {
      paper: INV_PAPER_MM[s.paper_size] ? s.paper_size : 'a4',
      orientation: s.orientation === 'landscape' ? 'landscape' : 'portrait',
      color: s.accent_color || '',
      mgTop: num(s.margin_top, 20), mgBot: num(s.margin_bottom, 20), mgLeft: num(s.margin_left, 15), mgRight: num(s.margin_right, 15),
    };
    const html = isCustom ? qtplBuildDoc(s.custom_html, inv, ic, biz) : templateHtml;
    const blocks = Array.isArray(s.custom_blocks) ? s.custom_blocks : [];
    if (!blocks.length) return html;
    const accent = s.accent_color || (isCustom ? INV_CUSTOM_TPL.accent : iswTplById(s.template).accent);
    return icdInject(html, blocks, { accent, mg: { left: ic.mgLeft, right: ic.mgRight }, date: inv?.issue_date });
  }

  // Exposes the invoice template engine to js/pos.js and js/doc-print.js
  // (loaded after this file), so printed invoices / quotations render with the
  // same template/accent/paper/margins/custom data the business configured
  // here, fed with the real document's data instead of this window's demo content.
  window.InvoiceTemplates = {
    builders: INV_TPL_BUILDERS,
    templates: INV_TEMPLATES,
    byId: iswTplById,
    geom: iswGeom,
    hdrCss: iswHdrCss,
    pageAtCss: iswPageAtCss,
    quoteWording: iswQuoteWording, // invoice wording → quotation wording (js/doc-print.js)
    finish: invFinishDoc, // Custom HTML layout + custom data blocks
  };

  // The sample templates are written with invoice wording; Quotation Setup
  // swaps it for quotation wording (same as the full desktop app's
  // `_isetupQuoteWording`).
  function iswQuoteWording(html) {
    return html
      .replaceAll('INV-0024', 'QT-0024')
      .replaceAll('>Invoice Details<', '>Quotation Details<')
      .replaceAll('>Invoice<', '>Quotation<')
      .replaceAll('>INVOICE<', '>QUOTATION<')
      .replaceAll('>Invoice ', '>Quotation ')
      .replaceAll('>Due Date<', '>Valid Until<')
      .replaceAll('>Due<', '>Valid until<')
      .replaceAll('>Total Due<', '>Quote Total<')
      .replaceAll('>Amount Due<', '>Quote Total<');
  }

  // The block editor's rich text field (js/rich-text.js), loaded the first
  // time Invoice / Quotation Setup opens so no page has to include it.
  let rteLoading = null;
  function loadRichText() {
    if (window.RichText) return Promise.resolve();
    if (!rteLoading) {
      rteLoading = new Promise((resolve, reject) => {
        const s = document.createElement('script');
        s.src = 'js/rich-text.js';
        s.onload = resolve;
        s.onerror = () => { s.remove(); rteLoading = null; reject(new Error('rich-text.js failed to load')); };
        document.body.appendChild(s);
      });
    }
    return rteLoading;
  }

  // kind: 'invoice' (Invoice Setup, online/invoice-setup) or 'quotation'
  // (Quotation Setup, /quotation-setup - the setup the server's quotation PDFs
  // use, shared with the full desktop app). Mirrors the full app's
  // openInvoiceSetup: printer type, paper, margins, header layout, custom data
  // blocks (drag them on the preview), the Custom HTML template (edit, upload,
  // download, start from a layout) and accent colour. No letterhead in POS
  // Lite. Quotation Setup has no printer type or header layout (the server
  // doesn't keep them for quotations).
  function openInvoiceSetupWindow(kind = 'invoice') {
    if ($('isw-backdrop')) return;

    const isQt = kind === 'quotation';
    const returnFocusTo = document.activeElement;
    const state = {
      template: 'classic', accentColor: '', businessName: '', address: '', currency: '', logoUrl: '',
      customHtml: '', blocks: [], blockSel: null,
    };
    const view = { fitScale: 0.5, zoom: 1, panX: 0, panY: 0, lastGeom: { wPx: 794, hPx: 1123 } };
    let busy = false; // a confirm dialog is open (Esc / double clicks must not stack another)

    const fieldOpts = QTPL_FIELDS.map((g) => `<optgroup label="${esc(t(g.group))}">${g.items.map(([k, lbl]) =>
      `<option value="${k}">${esc(t(lbl))} - {{${k}}}</option>`).join('')}</optgroup>`).join('');

    const el = document.createElement('div');
    el.className = 'isw-backdrop';
    el.id = 'isw-backdrop';
    el.setAttribute('role', 'dialog');
    el.setAttribute('aria-modal', 'true');
    el.setAttribute('aria-labelledby', 'isw-title');
    el.innerHTML = `
      <div class="isw-modal" id="isw-modal">
        <div class="isw-hdr">
          <div class="isw-hdr-left">
            <div class="isw-hdr-icon"><i class="fa-solid ${isQt ? 'fa-file-pen' : 'fa-file-invoice'}"></i></div>
            <div>
              <div class="isw-hdr-title" id="isw-title">${isQt ? t('Quotation Setup') : t('Invoice Setup')}</div>
              <div class="isw-hdr-sub">${isQt ? t('How your quotations look when printed or sent as PDF') : t('Configure template, paper size and print layout')}</div>
            </div>
          </div>
          <button class="isw-close" type="button" id="isw-close" aria-label="${t('Close')}"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div id="isw-alert" class="bm-alert" style="display:none;margin:0 20px 12px"></div>
        <div class="isw-body" id="isw-body">
          <div class="isw-code" id="isw-code-pane">
            <div class="isw-code-bar">
              <span class="isw-sec-title"><i class="fa-solid fa-code"></i> ${t('HTML Template')}</span>
              <div class="isw-code-actions">
                <button type="button" class="isw-code-btn" id="isw-code-img" title="${esc(t('Upload an image to File Manager and insert its link'))}"><i class="fa-solid fa-image"></i> ${t('Image')}</button>
                <select id="isw-code-ph" class="isw-sel isw-code-ph" title="${esc(t('Insert a data placeholder at the cursor'))}">
                  <option value="">${t('Insert field...')}</option>
                  <option value="__items">${t('Line-item loop block')}</option>
                  ${fieldOpts}
                </select>
                <button type="button" class="isw-code-btn is-primary" id="isw-code-done"><i class="fa-solid fa-check"></i> ${t('Done')}</button>
              </div>
            </div>
            <textarea id="isw-code-text" class="isw-code-text" spellcheck="false" autocomplete="off" wrap="off"></textarea>
            <div class="isw-hint">${t('The preview updates as you type. <code>{{field}}</code> inserts data, <code>{{#items}}...{{/items}}</code> repeats per line item, <code>{{#field}}...{{/field}}</code> shows only when it has a value. Scripts are removed.')}</div>
          </div>

          <div class="isw-left">
            <div class="isw-sec-title"><i class="fa-solid fa-print"></i> ${t('Printer & Paper')}</div>
            <div class="isw-field"${isQt ? ' style="display:none"' : ''}>
              <label class="isw-lbl" for="isw-printer">${t('Printer Type')}</label>
              <select id="isw-printer" class="isw-sel">
                <option value="laser_a4">${t('Laser / Inkjet - A4')}</option>
                <option value="laser_a5">${t('Laser / Inkjet - A5')}</option>
              </select>
            </div>
            <div class="isw-field">
              <label class="isw-lbl" for="isw-paper">${t('Paper Size')}</label>
              <select id="isw-paper" class="isw-sel">
                <option value="a4">A4  (210 × 297 mm)</option>
                <option value="a5">A5  (148 × 210 mm)</option>
                <option value="letter">${t('Letter')} (216 × 279 mm)</option>
                <option value="legal">${t('Legal')}  (216 × 356 mm)</option>
              </select>
            </div>
            <div class="isw-field">
              <label class="isw-lbl">${t('Orientation')}</label>
              <div class="isw-radio-row">
                <label class="isw-radio"><input type="radio" name="isw-orient" value="portrait" checked> <i class="fa-solid fa-file"></i> ${t('Portrait')}</label>
                <label class="isw-radio"><input type="radio" name="isw-orient" value="landscape"> <i class="fa-solid fa-file" style="display:inline-block;rotate:90deg"></i> ${t('Landscape')}</label>
              </div>
            </div>

            <div class="isw-sec-title" style="margin-top:20px"><i class="fa-solid fa-border-all"></i> ${t('Margins')} <span class="isw-unit">(mm)</span></div>
            <div class="isw-margin-grid">
              <div class="isw-margin-field"><label class="isw-lbl">${t('Top')}</label><input type="number" id="isw-mg-top" class="isw-num" value="20" min="0" max="80" step="1"></div>
              <div class="isw-margin-field"><label class="isw-lbl">${t('Bottom')}</label><input type="number" id="isw-mg-bot" class="isw-num" value="20" min="0" max="80" step="1"></div>
              <div class="isw-margin-field"><label class="isw-lbl">${t('Left')}</label><input type="number" id="isw-mg-left" class="isw-num" value="15" min="0" max="${isQt ? 60 : 80}" step="1"></div>
              <div class="isw-margin-field"><label class="isw-lbl">${t('Right')}</label><input type="number" id="isw-mg-right" class="isw-num" value="15" min="0" max="${isQt ? 60 : 80}" step="1"></div>
            </div>

            <div class="isw-sec-title" style="margin-top:20px${isQt ? ';display:none' : ''}"><i class="fa-solid fa-table-columns"></i> ${t('Arrangement')}</div>
            <div class="isw-field isw-hdr-field"${isQt ? ' style="display:none"' : ''}>
              <label class="isw-lbl" for="isw-hdr-layout">${t('Header layout')}</label>
              <select id="isw-hdr-layout" class="isw-sel">
                <option value="num-left">${t('Number left, status right')}</option>
                <option value="num-center">${t('Centered number & title')}</option>
                <option value="num-right">${t('Number right')}</option>
              </select>
            </div>

            <div class="isw-sec-title" style="margin-top:20px"><i class="fa-solid fa-note-sticky"></i> ${t('Custom Data')}</div>
            <div class="isw-hint isw-cd-intro">${isQt ? t('Add your own details, like bank account or payment terms, and place them anywhere on the quotation.') : t('Add your own details, like bank account or payment terms, and place them anywhere on the invoice.')}</div>
            <div id="isw-cd-list" class="isw-cd-list"></div>
            <div class="isw-cd-add">
              <select id="isw-cd-preset" class="isw-sel" title="${esc(t('What to start the new block with'))}">
                <option value="blank">${t('Blank block')}</option>
                <option value="bank">${t('Bank details')}</option>
                <option value="terms">${t('Payment terms')}</option>
                <option value="sign">${t('Signature')}</option>
              </select>
              <button type="button" class="isw-custom-btn is-primary" id="isw-cd-add"><i class="fa-solid fa-plus"></i> ${t('Add')}</button>
            </div>

            <div id="isw-cd-editor" class="isw-cd-editor" style="display:none">
              <div class="isw-field">
                <label class="isw-lbl" for="isw-cd-title">${t('Title')}</label>
                <input type="text" id="isw-cd-title" class="isw-sel" maxlength="80" placeholder="${esc(t('e.g. Bank Details (leave empty to hide)'))}">
              </div>
              <div class="isw-field" id="isw-cd-bank-field" style="display:none">
                <label class="isw-lbl" for="isw-cd-bank">${t('Fill from account')}</label>
                <select id="isw-cd-bank" class="isw-sel"></select>
              </div>
              <div class="isw-field" id="isw-cd-text-field">
                <label class="isw-lbl" for="isw-cd-text">${t('Content')}</label>
                <textarea id="isw-cd-text" class="isw-sel" rows="5" placeholder="${esc(t('Type the details to print...'))}"></textarea>
              </div>
              <!-- Signature block (kind 'sign') -->
              <div id="isw-cd-sig" style="display:none">
                <div class="isw-field">
                  <label class="isw-lbl" for="isw-cd-sig-layout">${t('Layout')}</label>
                  <select id="isw-cd-sig-layout" class="isw-sel">
                    <option value="side">${t('Signature and date side by side')}</option>
                    <option value="stack">${t('Date under the signature')}</option>
                    <option value="two">${t('Two signatures')}</option>
                  </select>
                </div>
                <div class="isw-sig-signer">
                  <div class="isw-lbl" id="isw-cd-sig-head1">${t('Signature')}</div>
                  <div class="isw-sig-pad" id="isw-cd-sig-pad1"></div>
                  <div class="isw-sig-btns">
                    <button type="button" class="isw-custom-btn" data-sig-up="1"><i class="fa-solid fa-file-arrow-up"></i> ${t('Upload')}</button>
                    <button type="button" class="isw-custom-btn" data-sig-rm="1"><i class="fa-solid fa-trash"></i> ${t('Remove')}</button>
                  </div>
                  <input type="text" id="isw-cd-sig-label" class="isw-sel" maxlength="60" placeholder="${esc(t('Label, e.g. Authorised Signature'))}" title="${esc(t('Label under the line'))}">
                  <input type="text" id="isw-cd-sig-name" class="isw-sel" maxlength="80" placeholder="${esc(t('Name or title (optional)'))}" title="${esc(t('Name or title under the label'))}">
                </div>
                <div class="isw-sig-signer" id="isw-cd-sig-signer2">
                  <div class="isw-lbl">${t('Second signature')}</div>
                  <div class="isw-sig-pad" id="isw-cd-sig-pad2"></div>
                  <div class="isw-sig-btns">
                    <button type="button" class="isw-custom-btn" data-sig-up="2"><i class="fa-solid fa-file-arrow-up"></i> ${t('Upload')}</button>
                    <button type="button" class="isw-custom-btn" data-sig-rm="2"><i class="fa-solid fa-trash"></i> ${t('Remove')}</button>
                  </div>
                  <input type="text" id="isw-cd-sig-label2" class="isw-sel" maxlength="60" placeholder="${esc(t('Label, e.g. Received By'))}" title="${esc(t('Label under the line'))}">
                  <input type="text" id="isw-cd-sig-name2" class="isw-sel" maxlength="80" placeholder="${esc(t('Name or title (optional)'))}" title="${esc(t('Name or title under the label'))}">
                </div>
                <div class="isw-field">
                  <label class="isw-lbl" for="isw-cd-sig-date">${t('Date')}</label>
                  <select id="isw-cd-sig-date" class="isw-sel">
                    <option value="auto">${isQt ? t('Quotation date') : t('Invoice date')}</option>
                    <option value="blank">${t('Blank line to fill by hand')}</option>
                    <option value="off">${t("Don't show")}</option>
                  </select>
                </div>
                <div class="isw-margin-grid">
                  <div class="isw-margin-field">
                    <label class="isw-lbl" for="isw-cd-sig-dlabel">${t('Date label')}</label>
                    <input type="text" id="isw-cd-sig-dlabel" class="isw-num" maxlength="40">
                  </div>
                  <div class="isw-margin-field">
                    <label class="isw-lbl" for="isw-cd-sig-h">${t('Signature height (mm)')}</label>
                    <input type="number" id="isw-cd-sig-h" class="isw-num" min="8" max="40" step="1">
                  </div>
                </div>
                <div class="isw-field">
                  <label class="isw-toggle-row" for="isw-cd-sig-line">
                    <span>${t('Signature line')}</span>
                    <input type="checkbox" id="isw-cd-sig-line" checked>
                  </label>
                </div>
                <input type="file" id="isw-cd-sig-file" accept="image/png,image/jpeg" hidden>
              </div>
              <div class="isw-field">
                <label class="isw-lbl" for="isw-cd-pos">${t('Position')}</label>
                <select id="isw-cd-pos" class="isw-sel">
                  <option value="after-header">${t('Below the header')}</option>
                  <option value="before-items">${t('Above the items table')}</option>
                  <option value="after-items">${t('Below the items table')}</option>
                  <option value="after-totals">${t('Below the totals')}</option>
                  <option value="bottom">${isQt ? t('Bottom of the quotation') : t('Bottom of the invoice')}</option>
                  <option value="free">${t('Free position (drag on preview)')}</option>
                </select>
              </div>
              <div class="isw-margin-grid" id="isw-cd-free">
                <div class="isw-margin-field">
                  <label class="isw-lbl" id="isw-cd-x-lbl" for="isw-cd-x">${t('From left (mm)')}</label>
                  <input type="number" id="isw-cd-x" class="isw-num" min="0" max="400" step="1">
                </div>
                <div class="isw-margin-field">
                  <label class="isw-lbl" id="isw-cd-y-lbl" for="isw-cd-y">${t('From top (mm)')}</label>
                  <input type="number" id="isw-cd-y" class="isw-num" min="0" max="2000" step="1">
                </div>
              </div>
              <div class="isw-hint" id="isw-cd-anchor-hint" style="display:none"><i class="fa-solid fa-link"></i> <span></span></div>
              <div class="isw-field">
                <label class="isw-lbl">${t('Alignment')}</label>
                <div class="isw-cd-seg" id="isw-cd-align">
                  <button type="button" data-align="left" title="${esc(t('Left'))}"><i class="fa-solid fa-align-left"></i></button>
                  <button type="button" data-align="center" title="${esc(t('Center'))}"><i class="fa-solid fa-align-center"></i></button>
                  <button type="button" data-align="right" title="${esc(t('Right'))}"><i class="fa-solid fa-align-right"></i></button>
                </div>
              </div>
              <div class="isw-margin-grid">
                <div class="isw-margin-field">
                  <label class="isw-lbl" for="isw-cd-width">${t('Width (%)')}</label>
                  <input type="number" id="isw-cd-width" class="isw-num" min="10" max="100" step="5">
                </div>
                <div class="isw-margin-field">
                  <label class="isw-lbl" for="isw-cd-size">${t('Text size (px)')}</label>
                  <input type="number" id="isw-cd-size" class="isw-num" min="8" max="20" step="1">
                </div>
              </div>
              <div class="isw-field" style="margin-top:8px">
                <label class="isw-lbl" for="isw-cd-style">${t('Style')}</label>
                <select id="isw-cd-style" class="isw-sel">
                  <option value="plain">${t('Plain text')}</option>
                  <option value="box">${t('Light box')}</option>
                  <option value="accent">${t('Accent bar')}</option>
                </select>
              </div>
              <div class="isw-field" id="isw-cd-border-field">
                <label class="isw-toggle-row" for="isw-cd-border">
                  <span>${t('Show border')}</span>
                  <input type="checkbox" id="isw-cd-border" checked>
                </label>
              </div>
              <div class="isw-hint"><i class="fa-solid fa-hand-pointer"></i> ${t('Drag a block on the preview to move it to any spot.')}</div>
            </div>
          </div>

          <div class="isw-center">
            <div class="isw-prev-topbar">
              <span class="isw-prev-label"><i class="fa-solid fa-eye"></i> ${t('Preview')}</span>
              <div class="isw-zoom-bar">
                <button class="isw-zoom-btn" type="button" id="isw-zoom-out" title="${t('Zoom out')}"><i class="fa-solid fa-minus"></i></button>
                <span id="isw-zoom-label" class="isw-zoom-label">100%</span>
                <button class="isw-zoom-btn" type="button" id="isw-zoom-in" title="${t('Zoom in')}"><i class="fa-solid fa-plus"></i></button>
                <button class="isw-zoom-btn" type="button" id="isw-zoom-fit" title="${t('Fit to screen')}"><i class="fa-solid fa-compress"></i></button>
              </div>
            </div>
            <div class="isw-prev-bg" id="isw-prev-bg">
              <div id="isw-prev-scaler" class="isw-prev-scaler">
                <iframe id="isw-prev-frame" class="isw-prev-frame" scrolling="no"></iframe>
              </div>
            </div>
          </div>

          <div class="isw-right">
            <div class="isw-sec-title"><i class="fa-solid fa-palette"></i> ${t('Templates')}</div>
            <div id="isw-tpl-list" class="isw-tpl-list"></div>

            <div id="isw-custom-box" class="isw-custom-box" style="display:none">
              <div class="isw-sec-title"><i class="fa-solid fa-code"></i> ${t('Custom HTML')} <span class="isw-unit" id="isw-custom-size"></span></div>
              <button type="button" class="isw-custom-btn is-primary" id="isw-custom-edit"><i class="fa-solid fa-pen-to-square"></i> ${t('Edit HTML')}</button>
              <div class="isw-custom-row">
                <button type="button" class="isw-custom-btn" id="isw-custom-upload"><i class="fa-solid fa-file-arrow-up"></i> ${t('Upload .html')}</button>
                <button type="button" class="isw-custom-btn" id="isw-custom-download"><i class="fa-solid fa-file-arrow-down"></i> ${t('Download')}</button>
              </div>
              <select id="isw-custom-starter" class="isw-sel">
                <option value="">${t('Start from a layout...')}</option>
                <option value="blank">${t('Blank skeleton')}</option>
              </select>
              <input type="file" id="isw-custom-file" accept=".html,.htm,text/html" hidden>
              <div class="isw-hint">${t('Images: use <b>Image</b> in the editor to upload one and insert its link. Use <code>{{accent}}</code> to follow the colour below.')}</div>
            </div>

            <div class="isw-sec-title" style="margin-top:20px"><i class="fa-solid fa-fill-drip"></i> ${t('Accent Color')}</div>
            <div id="isw-color-list" class="isw-color-list"></div>
          </div>
        </div>
        <div class="isw-footer">
          <button class="isw-btn-cancel" type="button" id="isw-cancel"><i class="fa-solid fa-xmark"></i> ${t('Cancel')}</button>
          <button class="isw-btn-save" type="button" id="isw-save"><i class="fa-solid fa-floppy-disk"></i> ${t('Save Setup')}</button>
        </div>
      </div>`;
    document.body.appendChild(el);

    function close() {
      document.removeEventListener('keydown', onKey, true);
      document.removeEventListener('mousemove', onMouseMove);
      document.removeEventListener('mouseup', onMouseUp);
      window.removeEventListener('resize', onResize);
      clearTimeout(cdTimer);
      clearTimeout(codeTimer);
      el.classList.remove('open');
      setTimeout(() => el.remove(), 200);
      if (returnFocusTo && returnFocusTo.focus) returnFocusTo.focus();
    }
    function onKey(e) {
      if (e.key !== 'Escape') return;
      // A confirm dialog or the editor's link field handles its own Esc
      if (busy || document.querySelector('.zc-backdrop') || e.target.closest?.('.bp-rte-link')) return;
      e.preventDefault();
      e.stopPropagation();
      if ($('isw-body').classList.contains('is-coding')) { finishCoding(); return; }
      close();
    }
    $('isw-close').addEventListener('click', close);
    $('isw-cancel').addEventListener('click', close);
    el.addEventListener('mousedown', (e) => { if (e.target === el && !busy) close(); });
    document.addEventListener('keydown', onKey, true);

    function showAlert(msg, tone) {
      const a = $('isw-alert');
      a.textContent = msg;
      a.style.background = tone === 'success' ? '#dcfce7' : '#fef2f2';
      a.style.color = tone === 'success' ? '#15803d' : '#b91c1c';
      a.style.display = 'block';
    }
    function hideAlert() { $('isw-alert').style.display = 'none'; }

    function effectiveAccent() {
      if (state.accentColor) return state.accentColor;
      return state.template === 'custom' ? INV_CUSTOM_TPL.accent : iswTplById(state.template).accent;
    }

    // ── Pan / zoom ───────────────────────────────────────────────────────
    function applyTransform() {
      const sc = $('isw-prev-scaler');
      if (!sc) return;
      sc.style.transform = `translate(${view.panX}px,${view.panY}px) scale(${view.fitScale * view.zoom})`;
    }
    function updateZoomLabel() {
      const lbl = $('isw-zoom-label');
      if (lbl) lbl.textContent = Math.round(view.zoom * 100) + '%';
    }
    function resetView() {
      const bg = $('isw-prev-bg');
      if (!bg) return;
      const w = bg.clientWidth, h = bg.clientHeight;
      if (!w || !h) return;
      const pw = view.lastGeom.wPx;
      const ph = parseFloat($('isw-prev-scaler')?.style.height) || view.lastGeom.hPx;
      view.fitScale = Math.min((w - 40) / pw, (h - 40) / ph);
      view.zoom = 1;
      view.panX = (w - pw * view.fitScale) / 2;
      view.panY = (h - ph * view.fitScale) / 2;
      applyTransform();
      updateZoomLabel();
    }
    function zoomAt(newZoom, pivotX, pivotY) {
      const bg = $('isw-prev-bg');
      if (!bg) return;
      newZoom = Math.max(0.25, Math.min(6, newZoom));
      if (pivotX === undefined) { pivotX = bg.clientWidth / 2; pivotY = bg.clientHeight / 2; }
      const ratio = newZoom / view.zoom;
      view.panX = pivotX - (pivotX - view.panX) * ratio;
      view.panY = pivotY - (pivotY - view.panY) * ratio;
      view.zoom = newZoom;
      applyTransform();
      updateZoomLabel();
    }
    function onResize() { resetView(); }

    function readMargins() {
      return {
        top: Number($('isw-mg-top').value) || 0,
        bot: Number($('isw-mg-bot').value) || 0,
        left: Number($('isw-mg-left').value) || 0,
        right: Number($('isw-mg-right').value) || 0,
      };
    }
    function readLive() {
      return {
        printer: $('isw-printer').value || 'laser_a4',
        paperSize: $('isw-paper').value || 'a4',
        orientation: el.querySelector('input[name="isw-orient"]:checked')?.value || 'portrait',
        // Quotations have no header layout setting: templates keep their own header
        headerLayout: isQt ? '' : ($('isw-hdr-layout').value || 'num-left'),
        mg: readMargins(),
      };
    }

    function blockList() { return state.blocks; }
    const selBlock = () => state.blocks.find((b) => b.id === state.blockSel) || null;

    // keepView (live HTML / block editing) leaves the user's zoom and pan where they are
    function updatePreview(keepView) {
      const live = readLive();
      const geom = iswGeom(live.paperSize, live.orientation);
      const accent = effectiveAccent();
      let html;

      if (state.template === 'custom') {
        const ic = {
          paper: live.paperSize, orientation: live.orientation, color: state.accentColor || '',
          mgTop: live.mg.top, mgBot: live.mg.bot, mgLeft: live.mg.left, mgRight: live.mg.right,
        };
        html = state.customHtml.trim()
          ? qtplBuildDoc(state.customHtml, qtplSampleInv(kind), ic, { name: state.businessName, address: state.address, logoUrl: state.logoUrl, currency: state.currency })
          : `<!DOCTYPE html><html><body style="margin:0;font-family:Arial,sans-serif;color:#64748b;background:#fff">
<div style="padding:120px 40px;text-align:center"><div style="font-size:42px;color:#cbd5e1">&lt;/&gt;</div>
<div style="font-size:16px;font-weight:bold;color:#334155;margin-top:12px">${esc(t('No custom HTML yet'))}</div>
<div style="font-size:13px;margin-top:8px;line-height:1.5">${esc(isQt ? t('Upload your own .html quotation layout, write one with Edit HTML, or start from the blank skeleton.') : t('Upload your own .html invoice layout, write one with Edit HTML, or start from the blank skeleton.'))}</div></div></body></html>`;
      } else {
        const ctx = {
          a: accent,
          mg: live.mg,
          cur: state.currency,
          biz: state.businessName,
          addr: state.address,
          geomW: geom.wPx,
          geomMinH: `min-height:${geom.hPx}px;`,
          hdrCss: iswHdrCss(live.headerLayout) + iswPageAtCss(geom),
        };
        html = (INV_TPL_BUILDERS[state.template] || iTplClassic)(ctx);
        if (isQt) html = iswQuoteWording(html);
      }
      const now = new Date();
      const today = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
      html = icdInject(html, blockList(), { accent, mg: live.mg, date: today, editable: true, selId: state.blockSel });

      view.lastGeom = geom;
      const scaler = $('isw-prev-scaler');
      const iframe = $('isw-prev-frame');
      scaler.style.width = geom.wPx + 'px';
      scaler.style.height = geom.hPx + 'px';
      iframe.style.width = geom.wPx + 'px';
      iframe.style.height = geom.hPx + 'px';
      frameKeepView = keepView === true;
      iframe.srcdoc = html;

      renderTemplates();
      renderColors();
      syncCustomUI();
    }

    // Once the preview loads: grow it to the content height (a long invoice on
    // A5 runs past one page; dashed lines mark the page breaks), then let the
    // user click / drag the custom data blocks on it.
    let frameKeepView = false;
    $('isw-prev-frame').addEventListener('load', () => {
      const frame = $('isw-prev-frame');
      const scaler = $('isw-prev-scaler');
      let doc;
      try { doc = frame.contentDocument; } catch (_) { return; }
      if (!doc) return;
      const pageH = view.lastGeom.hPx;
      const h = Math.max(pageH, doc.documentElement.scrollHeight || 0);
      frame.style.height = h + 'px';
      scaler.style.height = h + 'px';
      scaler.querySelectorAll('.isw-page-break').forEach((m) => m.remove());
      for (let y = pageH; y < h; y += pageH) {
        const m = document.createElement('div');
        m.className = 'isw-page-break';
        m.style.top = y + 'px';
        scaler.appendChild(m);
      }
      if (!frameKeepView) resetView();
      bindBlockDrag(doc);
    });

    // Clicking a block selects it; dragging it more than a few pixels turns it
    // into a free-position block at the drop spot.
    function bindBlockDrag(doc) {
      doc.addEventListener('mousedown', (e) => {
        const blk = e.target.closest?.('[data-icd]');
        if (!blk || e.button !== 0) return;
        const b = state.blocks.find((x) => x.id === blk.dataset.icd);
        if (!b) return;
        e.preventDefault();
        e.stopPropagation();
        const pg = doc.querySelector('.pg') || doc.body;
        const sx = e.clientX, sy = e.clientY;
        let started = false, ox = 0, oy = 0, w = 0, pw = 0, x = 0, y = 0;
        const move = (ev) => {
          const dx = ev.clientX - sx, dy = ev.clientY - sy;
          if (!started) {
            if (Math.abs(dx) < 4 && Math.abs(dy) < 4) return;
            started = true;
            const pr = pg.getBoundingClientRect(), r = blk.getBoundingClientRect();
            ox = r.left - pr.left; oy = r.top - pr.top; w = r.width; pw = pr.width;
            if (getComputedStyle(pg).position === 'static') pg.style.position = 'relative';
            blk.classList.remove('icd-slot');
            blk.classList.add('icd-free', 'icd-drag');
            blk.style.margin = '0';
            blk.style.width = w + 'px';
            pg.appendChild(blk);
          }
          x = Math.max(0, Math.min(pw - w, ox + dx));
          y = Math.max(0, oy + dy);
          blk.style.left = x + 'px';
          blk.style.top = y + 'px';
        };
        let done = false;
        const up = () => {
          if (done) return;
          done = true;
          doc.removeEventListener('mousemove', move);
          doc.removeEventListener('mouseup', up);
          window.removeEventListener('mouseup', up);
          if (started) {
            // Pin the block to the nearest layout spot above where it was
            // dropped, so it moves with that part of the invoice when a real
            // one is longer or shorter than the sample
            const r = blk.getBoundingClientRect();
            let pin = null;
            doc.querySelectorAll('[data-icd-pin]').forEach((p) => {
              if (p.getBoundingClientRect().top <= r.top + 1) pin = p;
            });
            const pct = (basis) => Math.round(Math.min(100, Math.max(10, basis > 0 ? w / basis * 100 : 100)));
            b.pos = 'free';
            if (pin) {
              const pr = pin.getBoundingClientRect();
              b.anchor = pin.dataset.icdPin;
              b.x = Math.round(Math.max(0, r.left - pr.left) / INV_MM_PX * 10) / 10;
              b.y = Math.round(Math.max(0, r.top - pr.top) / INV_MM_PX * 10) / 10;
              b.width = pct(pr.width);
            } else {
              // Dropped in the header, above every spot: from the page's top-left
              const mg = readMargins();
              b.anchor = 'page';
              b.x = Math.round(x / INV_MM_PX * 10) / 10;
              b.y = Math.round(y / INV_MM_PX * 10) / 10;
              b.width = pct(pw - (mg.left + mg.right) * INV_MM_PX);
            }
          }
          selectBlock(b.id);
          blocksChanged(true);
        };
        doc.addEventListener('mousemove', move);
        doc.addEventListener('mouseup', up);
        // Released outside the page (over the grey area or the side panels)
        window.addEventListener('mouseup', up);
      });
    }

    function renderTemplates() {
      const list = [...INV_TEMPLATES, INV_CUSTOM_TPL];
      $('isw-tpl-list').innerHTML = list.map((tpl) => `
        <div class="isw-tpl-card${tpl.id === state.template ? ' active' : ''}" data-tpl-id="${tpl.id}">
          <div class="isw-tpl-swatch" style="background:${tpl.swatch}"></div>
          <div class="isw-tpl-info">
            <div class="isw-tpl-name">${esc(t(tpl.name))}</div>
            <div class="isw-tpl-desc">${esc(t(tpl.desc))}</div>
          </div>
          ${tpl.id === state.template ? '<i class="fa-solid fa-circle-check isw-tpl-check"></i>' : ''}
        </div>`).join('');
    }

    function renderColors() {
      const defAccent = state.template === 'custom' ? INV_CUSTOM_TPL.accent : iswTplById(state.template).accent;
      const active = state.accentColor || '';
      const opts = [{ val: '', hex: defAccent, icon: 'fa-rotate-left', title: t('Template default') },
        ...INV_COLOR_PRESETS.map((hex) => ({ val: hex, hex, icon: '', title: hex }))];
      $('isw-color-list').innerHTML = `
        <div class="isw-color-grid">
          ${opts.map((o) => `
            <button type="button" class="isw-color-swatch${active === o.val ? ' active' : ''}" data-color="${o.val}" style="background:${o.hex}" title="${esc(o.title)}">
              ${o.icon ? `<i class="fa-solid ${o.icon}"></i>` : ''}
            </button>`).join('')}
        </div>
        <label class="isw-color-custom-row">
          <input type="color" id="isw-color-custom" value="${active || defAccent}">
          <span>${t('Custom color')}</span>
        </label>`;
      $('isw-color-custom').addEventListener('input', (e) => {
        state.accentColor = e.target.value;
        $('isw-color-list').querySelectorAll('.isw-color-swatch').forEach((s) => s.classList.remove('active'));
        updatePreview(true);
      });
    }

    $('isw-tpl-list').addEventListener('click', (e) => {
      const card = e.target.closest('[data-tpl-id]');
      if (!card) return;
      state.template = card.dataset.tplId;
      if (state.template !== 'custom') setCoding(false);
      updatePreview();
    });
    $('isw-color-list').addEventListener('click', (e) => {
      const btn = e.target.closest('.isw-color-swatch');
      if (!btn) return;
      state.accentColor = btn.dataset.color || '';
      updatePreview(true);
    });

    ['isw-paper', 'isw-mg-top', 'isw-mg-bot', 'isw-mg-left', 'isw-mg-right', 'isw-hdr-layout'].forEach((id) => {
      $(id).addEventListener('change', () => updatePreview());
      $(id).addEventListener('input', () => updatePreview());
    });
    el.querySelectorAll('input[name="isw-orient"]').forEach((r) => r.addEventListener('change', () => updatePreview()));
    // The printer type seeds the matching sheet size
    $('isw-printer').addEventListener('change', (e) => {
      $('isw-paper').value = e.target.value === 'laser_a5' ? 'a5' : 'a4';
      updatePreview();
    });

    $('isw-zoom-in').addEventListener('click', () => zoomAt(view.zoom * 1.25));
    $('isw-zoom-out').addEventListener('click', () => zoomAt(view.zoom / 1.25));
    $('isw-zoom-fit').addEventListener('click', resetView);
    window.addEventListener('resize', onResize);

    let dragging = false, dsx = 0, dsy = 0, dpx = 0, dpy = 0;
    function onMouseMove(e) {
      if (!dragging) return;
      view.panX = dpx + (e.clientX - dsx);
      view.panY = dpy + (e.clientY - dsy);
      applyTransform();
    }
    function onMouseUp() {
      if (dragging) { dragging = false; $('isw-prev-bg')?.classList.remove('isw-dragging'); }
    }
    (function bindPanZoom() {
      const bg = $('isw-prev-bg');
      bg.addEventListener('wheel', (e) => {
        e.preventDefault();
        const rect = bg.getBoundingClientRect();
        zoomAt(view.zoom * (e.deltaY < 0 ? 1.12 : 1 / 1.12), e.clientX - rect.left, e.clientY - rect.top);
      }, { passive: false });
      bg.addEventListener('mousedown', (e) => {
        if (e.button !== 0) return;
        dragging = true; dsx = e.clientX; dsy = e.clientY; dpx = view.panX; dpy = view.panY;
        bg.classList.add('isw-dragging');
        e.preventDefault();
      });
      document.addEventListener('mousemove', onMouseMove);
      document.addEventListener('mouseup', onMouseUp);
    })();

    // ── Custom data blocks ─────────────────────────────────────────────────
    const ICD_PRESETS = {
      blank: () => ({ title: '', html: '', pos: 'after-totals', style: 'plain', width: 100 }),
      bank: () => ({
        title: 'Bank Details', pos: 'after-totals', style: 'box', width: 55,
        html: `<p><strong>Bank:</strong> Your bank name<br><strong>Account name:</strong> ${esc(state.businessName || 'Your business')}<br><strong>Account no:</strong> 0000 0000 0000<br><strong>Branch:</strong> Main branch</p>`,
      }),
      terms: () => ({
        title: 'Payment Terms', pos: 'bottom', style: 'plain', width: 100,
        html: isQt
          ? '<ul><li>This quotation is valid until the date shown above.</li><li>Prices may change after the validity date.</li></ul>'
          : '<ul><li>Payment is due within 14 days of the invoice date.</li><li>Please quote the invoice number with your payment.</li></ul>',
      }),
      sign: () => ({
        kind: 'sign', title: '', pos: 'bottom', style: 'plain', width: 70, align: 'right',
        sig_label: t('Authorised Signature'), sig_label2: t('Received By'), sig_dlabel: t('Date'),
      }),
    };

    // ── Bank details block: filled from the business's own bank accounts ──
    // Accounts with no account number, and petty cash / card / loan accounts,
    // are left out. Operating accounts come first, then savings. Fetched once
    // per setup window, so accounts added meanwhile show the next time.
    let bankList = null;
    async function bankAccounts() {
      if (bankList) return bankList;
      try {
        const res = await API.accounts();
        if (res.status !== 200) return [];
        const rank = { operating: 0, savings: 1 };
        bankList = (res.body?.data || [])
          .filter((a) => String(a.bank_account_number || '').trim() && !['petty_cash', 'credit_card', 'loan'].includes(a.category))
          .sort((a, b) => (rank[a.category] ?? 2) - (rank[b.category] ?? 2));
        return bankList;
      } catch (_) { return []; }
    }
    function bankHtml(a) {
      const rows = [['Bank', a.bank_name], ['Account name', a.account_name], ['Account no', a.bank_account_number], ['Branch', a.branch]]
        .filter(([, v]) => String(v || '').trim())
        .map(([k, v]) => `<strong>${k}:</strong> ${esc(String(v).trim())}`);
      return `<p>${rows.join('<br>')}</p>`;
    }
    const isBankBlock = (b) => !!b && b.kind !== 'sign' && (/bank|account/i.test(b.title || '') || (b.title || '') === t('Bank Details'));

    // Shows the "Fill from account" picker for a bank block when accounts exist
    async function syncBankPicker() {
      const field = $('isw-cd-bank-field'), sel = $('isw-cd-bank');
      const b = selBlock();
      if (!isBankBlock(b)) { field.style.display = 'none'; return; }
      const list = await bankAccounts();
      if (selBlock() !== b) return;
      field.style.display = list.length ? '' : 'none';
      sel.innerHTML = `<option value="">${esc(t('Choose an account...'))}</option>`
        + list.map((a) => `<option value="${esc(String(a.id))}">${esc(a.account_name || '')}${a.bank_name ? ' · ' + esc(a.bank_name) : ''} · ${esc(a.bank_account_number)}</option>`).join('');
    }

    // Writes text into a block (and the editor, when it is the selected one)
    function setBlockHtml(b, html) {
      b.html = html;
      if (selBlock() === b) {
        const ta = $('isw-cd-text');
        ta.value = html;
        if (ta._rte) window.RichText.refresh(ta);
      }
      renderBlockList();
      blocksChanged(true);
    }

    function blockName(b) {
      return b.title.trim() || (b.kind === 'sign' ? t('Signature') : '') || (b.html || '').replace(/<[^>]*>/g, ' ').replace(/&nbsp;/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 40) || t('Untitled block');
    }

    function renderBlockList() {
      const posLabel = (p) => (p === 'bottom' && isQt ? t('Bottom of the quotation') : t(ICD_POSITIONS[p]));
      $('isw-cd-list').innerHTML = state.blocks.map((b, i) => `
        <div class="isw-cd-row${b.id === state.blockSel ? ' active' : ''}${b.show ? '' : ' off'}" data-cd-id="${esc(b.id)}">
          <div class="isw-cd-info"><div class="isw-cd-name">${esc(blockName(b))}</div><div class="isw-cd-where">${esc(posLabel(b.pos))}</div></div>
          <button type="button" class="isw-cd-act" data-cd-act="up" title="${esc(t('Move up'))}"${i === 0 ? ' disabled' : ''}><i class="fa-solid fa-arrow-up"></i></button>
          <button type="button" class="isw-cd-act" data-cd-act="toggle" title="${esc(b.show ? t('Hide when printing') : t('Show when printing'))}"><i class="fa-solid ${b.show ? 'fa-eye' : 'fa-eye-slash'}"></i></button>
          <button type="button" class="isw-cd-act is-danger" data-cd-act="del" title="${esc(t('Delete'))}"><i class="fa-solid fa-trash"></i></button>
        </div>`).join('');
      $('isw-cd-add').disabled = state.blocks.length >= ICD_MAX_BLOCKS;
    }

    // Fills the editor fields from the selected block (no preview refresh)
    function fillBlockEditor() {
      const ed = $('isw-cd-editor');
      const b = selBlock();
      ed.style.display = b ? '' : 'none';
      if (!b) return;
      const ta = $('isw-cd-text');
      if (!ta._rte && window.RichText) window.RichText.mount(ta, { placeholder: t('Type the details to print...') });
      ta.value = b.html;
      if (ta._rte) window.RichText.refresh(ta);
      $('isw-cd-title').value = b.title;
      $('isw-cd-pos').value = b.pos;
      $('isw-cd-x').value = b.x;
      $('isw-cd-y').value = b.y;
      $('isw-cd-width').value = b.width;
      $('isw-cd-size').value = b.size;
      $('isw-cd-style').value = b.style;
      $('isw-cd-border').checked = b.border;
      if (b.kind === 'sign') {
        $('isw-cd-sig-layout').value = b.sig_layout;
        $('isw-cd-sig-label').value = b.sig_label;
        $('isw-cd-sig-name').value = b.sig_name;
        $('isw-cd-sig-label2').value = b.sig_label2;
        $('isw-cd-sig-name2').value = b.sig_name2;
        $('isw-cd-sig-date').value = b.sig_date;
        $('isw-cd-sig-dlabel').value = b.sig_dlabel;
        $('isw-cd-sig-h').value = b.sig_h;
        $('isw-cd-sig-line').checked = b.sig_line;
      }
      syncBlockControls();
    }

    // The uploaded signature thumbnails and their Remove buttons
    function renderSigPads() {
      const b = selBlock();
      if (!b || b.kind !== 'sign') return;
      [1, 2].forEach((n) => {
        const src = n === 1 ? b.sig_img : b.sig_img2;
        const pad = $(`isw-cd-sig-pad${n}`);
        pad.innerHTML = src ? `<img src="${esc(src)}" alt="">` : `<span><i class="fa-solid fa-signature"></i> ${esc(t('Click to upload a signature'))}</span>`;
        pad.title = t('PNG or JPG. The paper background is removed.');
        el.querySelector(`[data-sig-rm="${n}"]`).disabled = !src;
      });
    }

    function syncBlockControls() {
      const b = selBlock();
      if (!b) return;
      const sign = b.kind === 'sign';
      $('isw-cd-text-field').style.display = sign ? 'none' : '';
      $('isw-cd-sig').style.display = sign ? '' : 'none';
      if (sign) {
        const two = b.sig_layout === 'two';
        $('isw-cd-sig-signer2').style.display = two ? '' : 'none';
        $('isw-cd-sig-head1').textContent = two ? t('First signature') : t('Signature');
        renderSigPads();
      }
      $('isw-cd-free').style.display = b.pos === 'free' ? '' : 'none';
      // A pinned block's x / y count from its spot, not the page corner
      const pinned = b.pos === 'free' && b.anchor !== 'page';
      $('isw-cd-x-lbl').textContent = pinned ? t('Across (mm)') : t('From left (mm)');
      $('isw-cd-y-lbl').textContent = pinned ? t('Down (mm)') : t('From top (mm)');
      const ah = $('isw-cd-anchor-hint');
      ah.style.display = pinned ? '' : 'none';
      ah.querySelector('span').textContent = pinned ? t('Moves with: {spot}').replace('{spot}', t(ICD_POSITIONS[b.anchor])) : '';
      // Plain text has no border to remove
      $('isw-cd-border-field').style.display = b.style === 'plain' ? 'none' : '';
      $('isw-cd-align').querySelectorAll('button').forEach((btn) => btn.classList.toggle('on', btn.dataset.align === b.align));
      syncBankPicker();
    }

    function selectBlock(id) {
      state.blockSel = id;
      renderBlockList();
      fillBlockEditor();
    }

    let cdTimer = null;
    function blocksChanged(now) {
      clearTimeout(cdTimer);
      if (now) { updatePreview(true); return; }
      cdTimer = setTimeout(() => updatePreview(true), 160);
    }

    $('isw-cd-add').addEventListener('click', () => {
      if (state.blocks.length >= ICD_MAX_BLOCKS) return;
      const presetKey = $('isw-cd-preset').value;
      const preset = ICD_PRESETS[presetKey] || ICD_PRESETS.blank;
      const b = icdNormalize(preset());
      state.blocks.push(b);
      selectBlock(b.id);
      blocksChanged(true);
      // A new bank block takes the first bank account, unless the text was
      // already typed over while the list loaded
      if (presetKey === 'bank') {
        const sample = b.html;
        bankAccounts().then((list) => {
          if (list.length && b.html === sample && state.blocks.includes(b)) setBlockHtml(b, bankHtml(list[0]));
        });
      }
      setTimeout(() => ($('isw-cd-title').value ? $('isw-cd-text')._rte?.body : $('isw-cd-title'))?.focus(), 30);
    });

    $('isw-cd-list').addEventListener('click', async (e) => {
      const row = e.target.closest('[data-cd-id]');
      if (!row) return;
      const id = row.dataset.cdId;
      const act = e.target.closest('[data-cd-act]')?.dataset.cdAct;
      const i = state.blocks.findIndex((b) => b.id === id);
      if (i < 0) return;
      if (act === 'up') {
        if (i > 0) [state.blocks[i - 1], state.blocks[i]] = [state.blocks[i], state.blocks[i - 1]];
        renderBlockList();
        blocksChanged(true);
      } else if (act === 'toggle') {
        state.blocks[i].show = !state.blocks[i].show;
        renderBlockList();
        blocksChanged(true);
      } else if (act === 'del') {
        if (busy) return;
        busy = true;
        const ok = await zeebrooConfirm(isQt ? t('It will be removed from the quotation when you save the setup.') : t('It will be removed from the invoice when you save the setup.'), {
          title: t('Delete this block?'), okText: t('Delete'), cancelText: t('Cancel'), tone: 'danger',
        });
        busy = false;
        if (!ok) return;
        state.blocks = state.blocks.filter((b) => b.id !== id);
        if (state.blockSel === id) state.blockSel = state.blocks[0]?.id || null;
        renderBlockList();
        fillBlockEditor();
        blocksChanged(true);
      } else if (state.blockSel !== id) {
        selectBlock(id);
        blocksChanged(true);
      }
    });

    // The rich text body fires input after it has written its HTML back to the textarea
    $('isw-cd-editor').addEventListener('input', (e) => {
      const b = selBlock();
      if (!b) return;
      const tg = e.target;
      if (tg.id === 'isw-cd-title') { b.title = tg.value.slice(0, 80); renderBlockList(); syncBankPicker(); }
      else if (tg.closest?.('.bp-rte-body') || tg.id === 'isw-cd-text') { b.html = $('isw-cd-text').value || ''; renderBlockList(); }
      else if (['isw-cd-x', 'isw-cd-y', 'isw-cd-width', 'isw-cd-size', 'isw-cd-sig-h'].includes(tg.id)) {
        if (tg.value === '') return;
        const key = { 'isw-cd-x': 'x', 'isw-cd-y': 'y', 'isw-cd-width': 'width', 'isw-cd-size': 'size', 'isw-cd-sig-h': 'sig_h' }[tg.id];
        Object.assign(b, icdNormalize({ ...b, [key]: tg.value }));
      } else if (SIG_TEXT[tg.id]) {
        Object.assign(b, icdNormalize({ ...b, [SIG_TEXT[tg.id]]: tg.value }));
      } else return;
      blocksChanged();
    });

    // "Fill from account": writes the chosen account into the bank block's
    // text. The text stays editable afterwards.
    $('isw-cd-bank').addEventListener('change', async (e) => {
      const b = selBlock();
      const a = (await bankAccounts()).find((x) => String(x.id) === e.target.value);
      e.target.value = '';
      if (b && a) setBlockHtml(b, bankHtml(a));
    });

    // Signature block text fields → block keys
    const SIG_TEXT = {
      'isw-cd-sig-label': 'sig_label',
      'isw-cd-sig-name': 'sig_name',
      'isw-cd-sig-label2': 'sig_label2',
      'isw-cd-sig-name2': 'sig_name2',
      'isw-cd-sig-dlabel': 'sig_dlabel',
    };

    // Upload / remove a signature image; sigSlot = which signer the file picker is for
    let sigSlot = 1;
    let sigBusy = false;
    $('isw-cd-sig').addEventListener('click', (e) => {
      const b = selBlock();
      if (!b || b.kind !== 'sign') return;
      const pad = e.target.closest('.isw-sig-pad');
      const up = e.target.closest('[data-sig-up]');
      const rm = e.target.closest('[data-sig-rm]');
      if (up || pad) {
        if (sigBusy) return;
        sigSlot = up ? Number(up.dataset.sigUp) : (pad.id.endsWith('2') ? 2 : 1);
        const f = $('isw-cd-sig-file');
        f.value = '';
        f.click();
      } else if (rm) {
        b[Number(rm.dataset.sigRm) === 2 ? 'sig_img2' : 'sig_img'] = '';
        renderSigPads();
        blocksChanged(true);
      }
    });
    $('isw-cd-sig-file').addEventListener('change', async (e) => {
      const file = e.target.files?.[0];
      const b = selBlock();
      if (!file || !b || b.kind !== 'sign') return;
      const slot = sigSlot;
      const pad = $(`isw-cd-sig-pad${slot}`);
      sigBusy = true;
      pad.classList.add('is-busy');
      pad.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i>';
      try {
        b[slot === 2 ? 'sig_img2' : 'sig_img'] = await icdReadSignature(file);
        blocksChanged(true);
      } catch (err) {
        showAlert(t(err.message || 'Could not read that image.'));
      } finally {
        sigBusy = false;
        pad.classList.remove('is-busy');
        // The user may have picked another block meanwhile
        renderSigPads();
      }
    });
    $('isw-cd-editor').addEventListener('change', (e) => {
      const b = selBlock();
      if (!b) return;
      const tg = e.target;
      if (tg.id === 'isw-cd-pos') { b.pos = tg.value; renderBlockList(); syncBlockControls(); }
      else if (tg.id === 'isw-cd-style') { b.style = tg.value; syncBlockControls(); }
      else if (tg.id === 'isw-cd-border') b.border = tg.checked;
      else if (tg.id === 'isw-cd-sig-layout') { b.sig_layout = tg.value; syncBlockControls(); }
      else if (tg.id === 'isw-cd-sig-date') b.sig_date = tg.value;
      else if (tg.id === 'isw-cd-sig-line') b.sig_line = tg.checked;
      else if (['isw-cd-x', 'isw-cd-y', 'isw-cd-width', 'isw-cd-size', 'isw-cd-sig-h'].includes(tg.id)) {
        // Show the clamped value once the user leaves the field
        $('isw-cd-x').value = b.x; $('isw-cd-y').value = b.y;
        $('isw-cd-width').value = b.width; $('isw-cd-size').value = b.size;
        if (b.kind === 'sign') $('isw-cd-sig-h').value = b.sig_h;
        return;
      } else return;
      blocksChanged(true);
    });
    $('isw-cd-align').addEventListener('click', (e) => {
      const btn = e.target.closest('[data-align]');
      const b = selBlock();
      if (!btn || !b) return;
      b.align = btn.dataset.align;
      syncBlockControls();
      blocksChanged(true);
    });

    // ── Custom HTML template ──────────────────────────────────────────────
    // Shows the Custom HTML tools (and dims settings a custom layout ignores)
    // only while the Custom HTML template card is selected.
    function syncCustomUI() {
      const isCustom = state.template === 'custom';
      $('isw-modal').classList.toggle('is-custom', isCustom);
      $('isw-custom-box').style.display = isCustom ? '' : 'none';
      $('isw-custom-size').textContent = `${(new Blob([state.customHtml]).size / 1024).toFixed(1)} KB`;
      $('isw-custom-download').disabled = !state.customHtml.trim();
    }

    // Code-editing mode swaps the print-settings column for a wide HTML editor
    function setCoding(on) {
      $('isw-body').classList.toggle('is-coding', !!on);
      // The preview column changes width: fit the page to it again
      setTimeout(resetView, 40);
      if (on) {
        const ta = $('isw-code-text');
        ta.value = state.customHtml;
        ta.focus();
        ta.setSelectionRange(0, 0);
        ta.scrollTop = 0;
      }
    }
    function finishCoding() {
      clearTimeout(codeTimer);
      state.customHtml = $('isw-code-text').value;
      setCoding(false);
      updatePreview();
    }

    function codeInsert(text) {
      const ta = $('isw-code-text');
      ta.focus();
      ta.setRangeText(text, ta.selectionStart, ta.selectionEnd, 'end');
      ta.dispatchEvent(new Event('input'));
    }

    function applyCustomHtml(html, msg) {
      state.customHtml = html;
      $('isw-code-text').value = html;
      updatePreview();
      if (msg) showAlert(msg, 'success');
    }

    let codeTimer = null;
    $('isw-code-text').addEventListener('input', () => {
      clearTimeout(codeTimer);
      codeTimer = setTimeout(() => {
        state.customHtml = $('isw-code-text').value;
        updatePreview(true);
      }, 350);
    });
    // Tab indents instead of leaving the editor
    $('isw-code-text').addEventListener('keydown', (e) => {
      if (e.key !== 'Tab') return;
      e.preventDefault();
      codeInsert('  ');
    });

    $('isw-code-ph').addEventListener('change', () => {
      const k = $('isw-code-ph').value;
      $('isw-code-ph').value = '';
      if (!k) return;
      codeInsert(k === '__items'
        ? '{{#items}}\n<tr><td>{{no}}</td><td>{{name}}</td><td>{{qty}}</td><td>{{unit_price}}</td><td>{{total}}</td></tr>\n{{/items}}'
        : `{{${k}}}`);
    });

    // An image uploaded to File Manager goes in as its link: with the cursor
    // inside an src="" it fills that src, otherwise a new <img>.
    $('isw-code-img').addEventListener('click', async () => {
      const ta = $('isw-code-text');
      const a = ta.selectionStart, b = ta.selectionEnd;
      const pick = await window.electronAPI.showOpenDialog({
        title: t('Select Image'),
        filters: [{ name: t('Images'), extensions: ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'] }],
        properties: ['openFile'],
      });
      if (pick.canceled || !pick.filePaths?.length) return;
      const btn = $('isw-code-img');
      const original = btn.innerHTML;
      btn.disabled = true;
      btn.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> ${t('Uploading…')}`;
      const res = await window.electronAPI.apiUpload('/online/file-manager/upload', pick.filePaths[0]).catch(() => ({ status: 0 }));
      btn.disabled = false;
      btn.innerHTML = original;
      const url = res.status === 201 ? res.body?.data?.[0]?.url : null;
      if (!url) { showAlert(t(res.body?.message) || t('Upload failed')); return; }
      ta.focus();
      ta.setSelectionRange(a, b);
      const inSrc = /src=["'][^"']*$/.test(ta.value.slice(0, a)) && /^[^"'<>]*["']/.test(ta.value.slice(b));
      codeInsert(inSrc ? url : `<img src="${esc(url)}" alt="" style="max-width:100%">`);
    });

    $('isw-code-done').addEventListener('click', finishCoding);
    $('isw-custom-edit').addEventListener('click', () => setCoding(true));

    $('isw-custom-upload').addEventListener('click', () => $('isw-custom-file').click());
    $('isw-custom-file').addEventListener('change', async (e) => {
      const file = e.target.files?.[0];
      e.target.value = '';
      if (!file) return;
      const text = await file.text().catch(() => null);
      if (text == null) { showAlert(t('Could not read the file')); return; }
      if (!/<[a-z!][\s\S]*>/i.test(text)) { showAlert(t('That file does not look like HTML')); return; }
      if (text.length > QTPL_MAX_HTML) { showAlert(t('HTML template is too large (max 60,000 characters) - link images from File Manager instead of embedding them')); return; }
      applyCustomHtml(text, t('Loaded {name} - Save Setup to keep it', { name: file.name }));
    });

    $('isw-custom-download').addEventListener('click', () => {
      if (!state.customHtml.trim()) return;
      const name = (isQt ? 'quotation' : 'invoice') + '-template.html';
      const url = URL.createObjectURL(new Blob([state.customHtml], { type: 'text/html' }));
      const a = Object.assign(document.createElement('a'), { href: url, download: name });
      document.body.appendChild(a);
      a.click();
      a.remove();
      setTimeout(() => URL.revokeObjectURL(url), 1000);
    });

    $('isw-custom-starter').addEventListener('change', async (e) => {
      const key = e.target.value;
      e.target.value = '';
      if (!QTPL_STARTERS[key] || busy) return;
      let ok = !state.customHtml.trim();
      if (!ok) {
        busy = true;
        ok = await zeebrooConfirm(t('Your current custom HTML in this setup will be replaced by the starter layout. Download it first if you want to keep a copy.'), {
          title: t('Replace the current HTML?'), okText: t('Replace'), cancelText: t('Cancel'), tone: 'warning',
        });
        busy = false;
      }
      if (ok) applyCustomHtml(QTPL_STARTERS[key], t('Starter loaded - Save Setup to keep it'));
    });

    // Quotation Setup keeps the full desktop app's quotation_* key names
    // (color, paper, mg_bot...); map them to and from the Invoice Setup shape.
    function quotationToInvoiceShape(q) {
      return {
        template: q.template,
        accent_color: q.color || '',
        paper_size: q.paper,
        orientation: q.orientation,
        margin_top: q.mg_top,
        margin_bottom: q.mg_bot,
        margin_left: q.mg_left,
        margin_right: q.mg_right,
        custom_html: q.custom_html || '',
        custom_blocks: q.custom_blocks || [],
      };
    }

    async function load() {
      const [settingsRes, setupRes] = await Promise.all([
        API.settingsGet(),
        isQt ? API.quotationSetupGet() : API.invoiceSetupGet(),
        loadRichText().catch(() => {}), // block content falls back to a plain text box
      ]);

      if (settingsRes.status === 200) {
        const sd = settingsRes.body?.data || {};
        state.businessName = sd.business_name || '';
        state.address = sd.receipt_address_line || '';
        state.currency = (sd.currency || '').toUpperCase();
        state.logoUrl = sd.business_logo_url || sd.receipt_logo_url || '';
      }

      let d = {};
      if (setupRes.status !== 200) {
        showAlert(setupRes.body?.message || (isQt ? t('Could not load quotation setup.') : t('Could not load invoice setup.')));
      } else {
        d = setupRes.body?.data || {};
        if (isQt) d = quotationToInvoiceShape(d);
        state.template = (d.template === 'custom' || INV_TEMPLATES.some((tp) => tp.id === d.template)) ? d.template : 'classic';
        state.accentColor = d.accent_color || '';
        state.customHtml = d.custom_html || '';
        state.blocks = (Array.isArray(d.custom_blocks) ? d.custom_blocks : []).map(icdNormalize);
        state.blockSel = state.blocks[0]?.id || null;
      }

      $('isw-printer').value = d.printer === 'laser_a5' ? 'laser_a5' : 'laser_a4';
      $('isw-paper').value = INV_PAPER_MM[d.paper_size] ? d.paper_size : 'a4';
      $('isw-mg-top').value = Number.isFinite(d.margin_top) ? d.margin_top : 20;
      $('isw-mg-bot').value = Number.isFinite(d.margin_bottom) ? d.margin_bottom : 20;
      $('isw-mg-left').value = Number.isFinite(d.margin_left) ? d.margin_left : 15;
      $('isw-mg-right').value = Number.isFinite(d.margin_right) ? d.margin_right : 15;
      $('isw-hdr-layout').value = ['num-left', 'num-right', 'num-center'].includes(d.header_layout) ? d.header_layout : 'num-left';
      const orientEl = el.querySelector(`input[name="isw-orient"][value="${d.orientation === 'landscape' ? 'landscape' : 'portrait'}"]`);
      if (orientEl) orientEl.checked = true;

      renderBlockList();
      fillBlockEditor();
      updatePreview();
    }

    async function save() {
      if ($('isw-body').classList.contains('is-coding')) {
        clearTimeout(codeTimer);
        state.customHtml = $('isw-code-text').value;
      }
      hideAlert();
      const live = readLive();
      const blocks = state.blocks.map(icdNormalize).filter(icdHasContent);

      if (state.template === 'custom' && !state.customHtml.trim()) {
        showAlert(t('Custom HTML is empty - upload an .html layout or write one with Edit HTML first.'));
        return;
      }
      const longBlock = blocks.find((b) => b.html.length > ICD_MAX_HTML);
      if (longBlock) {
        showAlert(t('The custom data block "{name}" is too long (max 5,000 characters). Shorten it and save again.', { name: longBlock.title || t('Untitled block') }));
        return;
      }
      if (JSON.stringify(blocks).length > ICD_MAX_BLOCKS_JSON) {
        showAlert(t('The signature images take too much space. Remove one, or use fewer signature blocks.'));
        return;
      }
      if (state.customHtml.length > QTPL_MAX_HTML) {
        showAlert(t('Custom HTML is too long (max 60,000 characters). Link images from File Manager instead of embedding them.'));
        return;
      }

      const btn = $('isw-save');
      const originalHtml = btn.innerHTML;
      btn.disabled = true;
      btn.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> ${t('Saving…')}`;

      // Whole mm; Quotation Setup left/right at most 60 (server limits)
      const mm = (v, max) => Math.min(max, Math.max(0, Math.round(Number(v) || 0)));
      const res = isQt
        ? await API.quotationSetupUpdate({
          template: state.template,
          color: state.accentColor || '',
          paper: live.paperSize,
          orientation: live.orientation,
          mg_top: mm(live.mg.top, 80),
          mg_bot: mm(live.mg.bot, 80),
          mg_left: mm(live.mg.left, 60),
          mg_right: mm(live.mg.right, 60),
          custom_html: state.customHtml,
          custom_blocks: blocks,
        })
        : await API.invoiceSetupUpdate({
          template: state.template,
          accent_color: state.accentColor || '',
          printer: live.printer,
          paper_size: live.paperSize,
          orientation: live.orientation,
          margin_top: mm(live.mg.top, 80),
          margin_bottom: mm(live.mg.bot, 80),
          margin_left: mm(live.mg.left, 80),
          margin_right: mm(live.mg.right, 80),
          header_layout: live.headerLayout,
          custom_html: state.customHtml,
          custom_blocks: blocks,
        });
      btn.disabled = false;
      btn.innerHTML = originalHtml;

      if (res.status !== 200) {
        showAlert(t(res.body?.message) || (isQt ? t('Could not save the quotation setup.') : t('Could not save the invoice setup.')));
        return;
      }
      // The POS screen prints the next invoice with the new setup
      if (!isQt) window.dispatchEvent(new CustomEvent('invoice-setup-saved', { detail: res.body?.data || {} }));
      showAlert(isQt ? t('Quotation setup saved.') : t('Invoice setup saved.'), 'success');
    }

    $('isw-save').addEventListener('click', save);

    requestAnimationFrame(() => el.classList.add('open'));
    load();
  }

  window.openInvoiceSetupWindow = openInvoiceSetupWindow;

  // ── Profile dropdown ───────────────────────────────────────────────────
  const mount = $('user-menu');
  if (!mount) return;

  // ── Branch switcher ─────────────────────────────────────────────────────
  // Pill button + dropdown next to the account button, letting the user pick
  // which branch subsequent API calls are scoped to. Selection is persisted
  // as config.branch_id and sent as an X-Branch-Id header on every request
  // (see main.js) — the switcher itself just reloads the current page so its
  // own data-loading code re-runs with the new branch already active. Hidden
  // entirely until the business has at least one branch.
  const bsw = document.createElement('div');
  bsw.className = 'branch-sw';
  bsw.id = 'branch-sw';
  bsw.style.display = 'none';
  bsw.innerHTML = `
    <button class="bsw-trigger" id="bsw-trigger" type="button" aria-haspopup="menu" aria-expanded="false">
      <i class="fa-solid fa-code-branch"></i>
      <span class="bsw-name" id="bsw-name">${t('All Branches')}</span>
      <i class="fa-solid fa-chevron-down bsw-chevron"></i>
    </button>
    <div class="bsw-panel" id="bsw-panel" role="menu">
      <div class="bsw-head">${t('SWITCH BRANCH')}</div>
      <div id="bsw-list"></div>
    </div>`;
  // .topbar is `justify-content: space-between` with exactly two children
  // (.left and #user-menu) on every page — a bare third sibling would float
  // centered instead of docking next to the account button, so group the
  // switcher and #user-menu into one right-side flex container instead.
  const topbarRight = document.createElement('div');
  topbarRight.className = 'topbar-right';
  mount.parentNode.insertBefore(topbarRight, mount);
  // Notification bell spot - filled by js/notifications.js for owners (renderIdentity)
  const nfWrap = document.createElement('div');
  nfWrap.className = 'nf-wrap';
  nfWrap.id = 'nf-wrap';
  nfWrap.hidden = true;
  topbarRight.appendChild(nfWrap);
  topbarRight.appendChild(bsw);
  topbarRight.appendChild(mount);

  const bswState = { branches: [], branchId: null };
  const bswTrigger = $('bsw-trigger');

  function bswSetOpen(open) {
    bsw.classList.toggle('open', open);
    bswTrigger.setAttribute('aria-expanded', String(open));
  }

  bswTrigger.addEventListener('click', (e) => {
    e.stopPropagation();
    bswSetOpen(!bsw.classList.contains('open'));
  });
  document.addEventListener('click', (e) => {
    if (!bsw.contains(e.target)) bswSetOpen(false);
  });
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && bsw.classList.contains('open')) {
      bswSetOpen(false);
      bswTrigger.focus();
    }
  });

  function bswRenderList() {
    const items = [{ id: null, name: t('All Branches') }, ...bswState.branches];
    $('bsw-list').innerHTML = items.map((b) => `
      <button class="bsw-item${b.id === bswState.branchId ? ' active' : ''}" type="button" role="menuitem" data-bsw-id="${b.id ?? ''}">
        <i class="fa-solid ${b.id === null ? 'fa-layer-group' : 'fa-code-branch'}"></i>
        <span>${esc(b.name)}</span>
        ${b.id === bswState.branchId ? '<i class="fa-solid fa-check bsw-item-check"></i>' : ''}
      </button>`).join('');
    $('bsw-list').querySelectorAll('.bsw-item').forEach((item) => {
      item.addEventListener('click', () => {
        bswSetOpen(false);
        const id = item.dataset.bswId ? Number(item.dataset.bswId) : null;
        switchBranch(id);
      });
    });
  }

  async function switchBranch(branchId) {
    if (branchId === bswState.branchId) return;
    if (document.getElementById('cart-items')) {
      const ok = await zeebrooConfirm(
        t('Switching branch will reload this page and clear the current cart. Continue?'),
        { okText: t('Switch Branch'), tone: 'warning' }
      );
      if (!ok) return;
    }
    await window.electronAPI.setConfig({ branch_id: branchId });
    window.location.reload();
  }

  async function loadSwitcher() {
    const res = await API.branchesOnline();
    const list = res.status === 200 ? (res.body?.data?.branches || []) : [];
    if (!list.length) { bsw.style.display = 'none'; return; }

    bswState.branches = list;
    const cfg = await window.electronAPI.getConfig();
    bswState.branchId = cfg.branch_id ?? null;
    const current = list.find((b) => b.id === bswState.branchId);
    $('bsw-name').textContent = current ? current.name : t('All Branches');
    bsw.style.display = '';
    bswRenderList();
  }

  window.__refreshBranchSwitcher = loadSwitcher;
  loadSwitcher();

  mount.innerHTML = `
    <button class="um-trigger" id="um-trigger" type="button" aria-haspopup="menu" aria-expanded="false" title="${t('Account')}">
      <span class="um-avatar" id="um-avatar"><i class="fa-solid fa-user"></i></span>
      <span class="um-trigger-text">
        <span class="um-name" id="um-name">${t('Account')}</span>
        <span class="um-biz" id="um-biz"></span>
      </span>
      <i class="fa-solid fa-chevron-down um-chevron"></i>
    </button>
    <div class="um-panel" id="um-panel" role="menu">
      <div class="um-head">
        <span class="um-avatar lg" id="um-avatar-lg"><i class="fa-solid fa-user"></i></span>
        <div class="um-head-text">
          <div class="um-head-name" id="um-head-name">—</div>
          <div class="um-head-email" id="um-head-email"></div>
        </div>
      </div>
      <div class="um-biz-row">
        <i class="fa-solid fa-store"></i>
        <div><small>${t('Business')}</small><span id="um-biz-name">—</span></div>
      </div>
      <div class="um-biz-row um-ev-row" id="um-ev-row" data-owner-only style="display:none"></div>
      <div class="um-sep"></div>
      <button class="um-item" id="um-profile" type="button" role="menuitem" data-owner-only><i class="fa-solid fa-user-pen"></i> ${t('My Profile')}</button>
      <button class="um-item" id="um-language" type="button" role="menuitem">
        <i class="fa-solid fa-language"></i> <span>${t('Language')}</span>
        <span class="um-item-value">${i18n.current().native}</span>
      </button>
      <div class="um-sep" data-owner-only></div>
      <button class="um-item" id="um-notifications" type="button" role="menuitem" data-owner-only>
        <i class="fa-solid fa-bell"></i> <span>${t('Notifications')}</span>
        <span class="um-item-value nf-menu-count" id="um-notif-count" hidden></span>
      </button>
      <button class="um-item" id="um-billing" type="button" role="menuitem" data-owner-only><i class="fa-solid fa-file-invoice-dollar"></i> ${t('Billing & Payments')}</button>
      <div class="um-sep" data-owner-only></div>
      <button class="um-item" id="um-settings" type="button" role="menuitem" data-owner-only><i class="fa-solid fa-gear"></i> ${t('Settings')}</button>
      <button class="um-item" id="um-custom-forms" type="button" role="menuitem" data-owner-only><i class="fa-solid fa-file-pen"></i> ${t('Custom Forms')}</button>
      <div class="um-sep"></div>
      <button class="um-item" id="um-touch-layout" type="button" role="menuitemcheckbox" aria-checked="false" title="${t('Large, finger-friendly buttons for touch-screen tills (this device only)')}" style="display:none">
        <i class="fa-solid fa-hand-pointer"></i> <span>${t('Touch POS Layout')}</span>
        <span class="um-item-value"><i class="fa-solid fa-toggle-off" id="um-touch-icon"></i></span>
      </button>
      <button class="um-item" id="um-shortcuts" type="button" role="menuitem">
        <i class="fa-solid fa-keyboard"></i> <span>${t('Keyboard Shortcuts')}</span>
        <span class="um-item-value">?</span>
      </button>
      <button class="um-item" id="um-updates" type="button" role="menuitem">
        <i class="fa-solid fa-cloud-arrow-down"></i> <span>${t('Check for updates')}</span>
        <span class="um-item-value" id="um-version"></span>
      </button>
      <div class="um-sep"></div>
      <button class="um-item" id="um-reload" type="button" role="menuitem"><i class="fa-solid fa-rotate-right"></i> ${t('Reload page')}</button>
      <button class="um-item" id="um-restart" type="button" role="menuitem"><i class="fa-solid fa-power-off"></i> ${t('Restart app')}</button>
      <div class="um-sep"></div>
      <button class="um-item danger" id="um-logout" type="button" role="menuitem"><i class="fa-solid fa-right-from-bracket"></i> ${t('Log out')}</button>
    </div>`;

  const trigger = $('um-trigger');

  function setOpen(open) {
    mount.classList.toggle('open', open);
    trigger.setAttribute('aria-expanded', String(open));
  }

  trigger.addEventListener('click', (e) => {
    e.stopPropagation();
    setOpen(!mount.classList.contains('open'));
  });
  document.addEventListener('click', (e) => {
    if (!mount.contains(e.target)) setOpen(false);
  });
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && mount.classList.contains('open')) {
      setOpen(false);
      trigger.focus();
    }
  });

  $('um-profile').addEventListener('click', () => { setOpen(false); openProfileWindow(); });
  $('um-language').addEventListener('click', () => { setOpen(false); openLanguageWindow(); });
  $('um-billing').addEventListener('click', () => { setOpen(false); openBillingWindow(); });
  $('um-notifications').addEventListener('click', async () => {
    setOpen(false);
    try {
      await loadNotifications();
      window.ZbNotifications.openWindow();
    } catch (e) {
      console.error('[notifications]', e);
      zeebrooAlert(t('Could not open Notifications. Reload the page and try again.'), { tone: 'warning' });
    }
  });
  $('um-settings').addEventListener('click', () => { setOpen(false); openSettingsWindow(); });
  $('um-custom-forms').addEventListener('click', () => { setOpen(false); window.openCustomForms(); });
  $('um-shortcuts').addEventListener('click', () => { setOpen(false); openShortcutsWindow(); });
  $('um-updates').addEventListener('click', () => { setOpen(false); openUpdateWindow(); });

  // Touch POS layout switch: only on the POS screen (js/touch-pos.js), open to cashiers too
  if ($('tpos-cust-card')) {
    const touchItem = $('um-touch-layout');
    const syncTouchItem = () => {
      const on = document.body.classList.contains('touch-layout');
      touchItem.setAttribute('aria-checked', String(on));
      const icon = $('um-touch-icon');
      icon.className = `fa-solid ${on ? 'fa-toggle-on' : 'fa-toggle-off'}`;
      icon.style.color = on ? '#4f46e5' : '';
    };
    touchItem.style.display = '';
    syncTouchItem();
    new MutationObserver(syncTouchItem).observe(document.body, { attributes: true, attributeFilter: ['class'] });
    touchItem.addEventListener('click', async () => {
      setOpen(false);
      await setPosLayout(document.body.classList.contains('touch-layout') ? 'default' : 'touch').catch(() => {});
    });
  }

  // Mandatory update check (see backgroundUpdateCheck above). The one minute timer only
  // asks the server when the last answer is 30 minutes old.
  setTimeout(backgroundUpdateCheck, 2500);
  setInterval(backgroundUpdateCheck, 60 * 1000);
  $('um-reload').addEventListener('click', () => { window.location.reload(); });
  $('um-restart').addEventListener('click', async () => { setOpen(false); await window.electronAPI.restartApp(); });
  $('um-logout').addEventListener('click', async () => { setOpen(false); await window.electronAPI.logout(); });

  // Initials must respect grapheme clusters (Sinhala vowel signs are separate code points)
  const segmenter = typeof Intl !== 'undefined' && Intl.Segmenter ? new Intl.Segmenter(undefined, { granularity: 'grapheme' }) : null;
  const graphemes = (s) => (segmenter ? Array.from(segmenter.segment(s), (x) => x.segment) : Array.from(s));

  function initials(name, email) {
    const source = (name || '').trim() || (email || '').split('@')[0];
    const parts = source.split(/[\s._-]+/).filter(Boolean);
    if (!parts.length) return '';
    const letters = parts.length === 1
      ? graphemes(parts[0]).slice(0, 2).join('')
      : graphemes(parts[0])[0] + graphemes(parts[parts.length - 1])[0];
    return letters.toUpperCase();
  }

  // ── My Profile window ───────────────────────────────────────────────────
  // Owner/staff account details (name, email) + password change, backed by
  // Modules/Pos auth/me, auth/profile and auth/password (Modules/Pos/routes/api.php).
  // Cashier sessions never see this — their accounts are managed under Cashiers.
  function openProfileWindow() {
    if ($('pf-backdrop')) return;

    const returnFocusTo = document.activeElement;
    let tab = 'details';

    const el = document.createElement('div');
    el.className = 'bm-backdrop';
    el.id = 'pf-backdrop';
    el.setAttribute('role', 'dialog');
    el.setAttribute('aria-modal', 'true');
    el.setAttribute('aria-labelledby', 'pf-title');
    el.innerHTML = `
      <div class="bm-card pf-card">
        <div class="bm-head">
          <span class="bm-head-icon"><i class="fa-solid fa-user-pen"></i></span>
          <div class="bm-head-text">
            <h2 id="pf-title">${t('My Profile')}</h2>
            <p>${t('Update your account details and password.')}</p>
          </div>
          <button class="bm-close" type="button" aria-label="${t('Close')}"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div class="pf-identity">
          <span class="um-avatar lg" id="pf-avatar"><i class="fa-solid fa-user"></i></span>
          <div class="pf-identity-text">
            <div class="pf-identity-name" id="pf-identity-name">—</div>
            <div class="pf-identity-email" id="pf-identity-email"></div>
          </div>
        </div>
        <div class="pm-tabs pf-tabs" role="tablist">
          <button class="pm-tab active" type="button" role="tab" data-pf-tab="details"><i class="fa-solid fa-id-card"></i> ${t('Details')}</button>
          <button class="pm-tab" type="button" role="tab" data-pf-tab="password"><i class="fa-solid fa-key"></i> ${t('Password')}</button>
        </div>
        <div id="pf-alert" class="bm-alert" style="display:none"></div>
        <div id="pf-success" class="pf-success" style="display:none"></div>
        <form class="pf-body" id="pf-details" autocomplete="off">
          <div class="sm-field-row">
            <label class="sm-field-label" for="pf-name">${t('Full Name')} *</label>
            <input type="text" id="pf-name" class="sm-input" maxlength="255" required>
          </div>
          <div class="sm-field-row">
            <label class="sm-field-label" for="pf-email">${t('Email')} *</label>
            <input type="email" id="pf-email" class="sm-input" maxlength="255" required>
            <span class="sm-hint">${t('You use this email to sign in.')}</span>
          </div>
        </form>
        <form class="pf-body" id="pf-password" autocomplete="off" style="display:none">
          <div class="sm-field-row">
            <label class="sm-field-label" for="pf-current">${t('Current Password')} *</label>
            <input type="password" id="pf-current" class="sm-input" autocomplete="current-password">
          </div>
          <div class="sm-field-row">
            <label class="sm-field-label" for="pf-new">${t('New Password')} *</label>
            <input type="password" id="pf-new" class="sm-input" autocomplete="new-password">
            <span class="sm-hint">${t('At least 8 characters.')}</span>
          </div>
          <div class="sm-field-row">
            <label class="sm-field-label" for="pf-confirm">${t('Confirm New Password')} *</label>
            <input type="password" id="pf-confirm" class="sm-input" autocomplete="new-password">
          </div>
        </form>
        <div class="sm-foot">
          <button class="bm-btn bm-btn-outline" id="pf-cancel" type="button">${t('Close')}</button>
          <button class="bm-btn bm-btn-primary" id="pf-save" type="button"><i class="fa-solid fa-check"></i> <span id="pf-save-label">${t('Save Changes')}</span></button>
        </div>
      </div>`;
    document.body.appendChild(el);

    const original = { name: '', email: '' };

    function close() {
      document.removeEventListener('keydown', onKey, true);
      el.classList.remove('open');
      setTimeout(() => el.remove(), 200);
      if (returnFocusTo && returnFocusTo.focus) returnFocusTo.focus();
    }

    function onKey(e) {
      if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(); }
      if (e.key === 'Enter' && el.contains(e.target) && e.target.classList.contains('sm-input')) { e.preventDefault(); save(); }
    }

    function showAlert(msg) {
      $('pf-success').style.display = 'none';
      $('pf-alert').textContent = msg;
      $('pf-alert').style.display = 'block';
    }
    function showSuccess(msg) {
      $('pf-alert').style.display = 'none';
      $('pf-success').innerHTML = `<i class="fa-solid fa-circle-check"></i> ${esc(msg)}`;
      $('pf-success').style.display = 'flex';
    }
    function clearMessages() {
      $('pf-alert').style.display = 'none';
      $('pf-success').style.display = 'none';
    }

    // Laravel 422 → { message, errors: { field: [msg] } } — show the first field error
    function errorMessage(res, fallback) {
      const errors = res.body?.errors;
      if (errors) {
        const first = Object.values(errors)[0];
        if (Array.isArray(first) && first[0]) return first[0];
      }
      return res.body?.message || fallback;
    }

    function renderIdentityHeader(name, email) {
      const letters = initials(name, email);
      if (letters) $('pf-avatar').textContent = letters;
      $('pf-identity-name').textContent = name || email || '—';
      $('pf-identity-email').textContent = name ? email : '';
    }

    function setTab(next) {
      tab = next;
      el.querySelectorAll('[data-pf-tab]').forEach((b) => {
        const on = b.dataset.pfTab === tab;
        b.classList.toggle('active', on);
        b.setAttribute('aria-selected', String(on));
      });
      $('pf-details').style.display = tab === 'details' ? '' : 'none';
      $('pf-password').style.display = tab === 'password' ? '' : 'none';
      $('pf-save-label').textContent = tab === 'details' ? t('Save Changes') : t('Update Password');
      clearMessages();
      (tab === 'details' ? $('pf-name') : $('pf-current')).focus();
    }

    async function load() {
      const cfg = await window.electronAPI.getConfig();
      original.name = cfg.user?.name || '';
      original.email = cfg.user?.email || '';
      $('pf-name').value = original.name;
      $('pf-email').value = original.email;
      renderIdentityHeader(original.name, original.email);

      // Refresh from the server — the cached config may be stale if the
      // profile was changed elsewhere (web dashboard, desktop app).
      try {
        const res = await API.me();
        if (res.status === 200 && res.body?.data) {
          const d = res.body.data;
          original.name = d.name || '';
          original.email = d.email || '';
          // only overwrite fields the user hasn't started editing
          if ($('pf-name').value === (cfg.user?.name || '')) $('pf-name').value = original.name;
          if ($('pf-email').value === (cfg.user?.email || '')) $('pf-email').value = original.email;
          renderIdentityHeader(original.name, original.email);
        }
      } catch (e) {
        console.error('[profile] load failed', e);
      }
    }

    async function saveDetails() {
      const name = $('pf-name').value.trim();
      const email = $('pf-email').value.trim();
      if (!name) { showAlert(t('Name is required.')); $('pf-name').focus(); return false; }
      if (!email || !$('pf-email').checkValidity()) { showAlert(t('Enter a valid email address.')); $('pf-email').focus(); return false; }
      if (name === original.name && email === original.email) { showSuccess(t('No changes to save.')); return false; }

      const res = await API.updateProfile({ name, email });
      if (res.status !== 200) { showAlert(errorMessage(res, t('Could not update your profile.'))); return false; }

      const d = res.body?.data || { name, email };
      original.name = d.name;
      original.email = d.email;
      const cfg = await window.electronAPI.getConfig();
      await window.electronAPI.setConfig({ user: { ...(cfg.user || {}), name: d.name, email: d.email } });
      renderIdentityHeader(d.name, d.email);
      await renderIdentity();
      showSuccess(t('Your profile has been updated.'));
      return true;
    }

    async function savePassword() {
      const current = $('pf-current').value;
      const next = $('pf-new').value;
      const confirm = $('pf-confirm').value;
      if (!current) { showAlert(t('Enter your current password.')); $('pf-current').focus(); return false; }
      if (next.length < 8) { showAlert(t('New password must be at least 8 characters.')); $('pf-new').focus(); return false; }
      if (next !== confirm) { showAlert(t('New passwords do not match.')); $('pf-confirm').focus(); return false; }

      const res = await API.updatePassword({ current_password: current, password: next, password_confirmation: confirm });
      if (res.status !== 200) { showAlert(errorMessage(res, t('Could not update your password.'))); return false; }

      $('pf-current').value = '';
      $('pf-new').value = '';
      $('pf-confirm').value = '';
      showSuccess(t('Your password has been updated.'));
      return true;
    }

    let saving = false;
    async function save() {
      if (saving) return;
      saving = true;
      const btn = $('pf-save');
      const originalHtml = btn.innerHTML;
      btn.disabled = true;
      btn.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> ${t('Saving…')}`;
      try {
        if (tab === 'details') await saveDetails();
        else await savePassword();
      } catch (e) {
        showAlert(t('Something went wrong. Please try again.'));
        console.error('[profile] save failed', e);
      } finally {
        saving = false;
        btn.disabled = false;
        btn.innerHTML = originalHtml;
        $('pf-save-label').textContent = tab === 'details' ? t('Save Changes') : t('Update Password');
      }
    }

    el.querySelector('.bm-close').addEventListener('click', close);
    $('pf-cancel').addEventListener('click', close);
    $('pf-save').addEventListener('click', save);
    el.querySelectorAll('form').forEach((f) => f.addEventListener('submit', (e) => { e.preventDefault(); save(); }));
    el.querySelectorAll('[data-pf-tab]').forEach((b) => b.addEventListener('click', () => setTab(b.dataset.pfTab)));
    el.addEventListener('mousedown', (e) => { if (e.target === el) close(); });
    document.addEventListener('keydown', onKey, true);

    load();
    requestAnimationFrame(() => {
      el.classList.add('open');
      $('pf-name').focus();
    });
  }

  window.openProfileWindow = () => openProfileWindow();

  async function renderIdentity() {
    const cfg = await window.electronAPI.getConfig();
    const name = cfg.user?.name || '';
    // Cashier sessions (POS-only, see role-guard.js) have no email and no
    // access to Billing / Settings.
    const email = cfg.is_cashier
      ? `${t('Cashier')}${cfg.user?.username ? ` · @${cfg.user.username}` : ''}`
      : cfg.user?.email || '';
    if (cfg.is_cashier) mount.querySelectorAll('[data-owner-only]').forEach((el) => el.remove());
    else {
      // #user-menu is only on signed-in screens, so this is an owner session
      loadNotifications()
        .then(() => window.ZbNotifications.init({ host: nfWrap, menuCount: $('um-notif-count'), closeMenu: () => setOpen(false) }))
        .catch((e) => console.error('[notifications]', e));
    }
    const business = cfg.business_name || (cfg.business_id ? `#${cfg.business_id}` : '');
    const letters = initials(name, email);

    if (letters) {
      $('um-avatar').textContent = letters;
      $('um-avatar-lg').textContent = letters;
    }
    $('um-name').textContent = name || email || t('Account');
    $('um-biz').textContent = business;
    $('um-head-name').textContent = name || email || t('Signed in');
    $('um-head-email').textContent = name ? email : '';
    $('um-head-email').title = email; // full address on hover when it's truncated
    $('um-biz-name').textContent = business || '—';
    if (cfg.app_version) $('um-version').textContent = `v${cfg.app_version}`;
  }

  renderIdentity();
})();

// ── Receipt printer (Settings → Printer) ──────────────────────────────────
// Shared by the Settings → Printer tab (Test Print) and the POS sale-completed
// receipt (js/pos.js). Mirrors the full desktop app's printer flow
// (electron_app/renderer/js/app.js): ESC/POS raw bytes for thermal printers,
// silent HTML print otherwise, and a true-size PDF preview when no printer is
// selected. The printer config is per device (local config.json via main.js).
(function () {
  // Virtual "printers" (Print to PDF, XPS, OneNote, Fax) can't interpret raw
  // ESC/POS bytes — they'd save an empty/corrupt file — and always pop a
  // Windows save dialog, so they must go through the HTML path.
  function isVirtual(name) {
    return /pdf|xps|onenote|fax/i.test(String(name || ''));
  }

  // Thermal receipt document CSS. The body is the printable width (paper minus
  // the 4mm @page margins each side) — a body as wide as the paper overflows.
  function docStyles(paperWidth) {
    const widthMm = paperWidth === 58 ? 58 : 80;
    const narrow = widthMm === 58;
    return `
    @page { size: ${widthMm}mm auto; margin: 4mm; }
    * { box-sizing: border-box; }
    body { font-family: 'Courier New', 'Nirmala UI', 'Iskoola Pota', 'Latha', 'Noto Sans Sinhala', 'Noto Sans Tamil', monospace; font-size: ${narrow ? 10 : 12}px; line-height: 1.5; color:#000; background:#fff; margin:0; padding:0; width:${widthMm - 8}mm; }
    .rd-center { text-align:center; }
    .rd-business { font-weight:bold; font-size:${narrow ? 12 : 13}px; }
    .rd-meta { font-size:10px; margin:1px 0; }
    hr { border:none; border-top:1px dashed #000; margin:8px 0; }
    table { width:100%; border-collapse:collapse; font-size:${narrow ? 9 : 10}px; margin:6px 0; }
    th { text-align:left; font-size:9px; padding:2px 2px 4px; border-bottom:1px solid #000; }
    td { padding:3px 2px; vertical-align:top; }
    .rd-item-name { font-weight:bold; font-size:${narrow ? 10 : 11}px; word-break:break-word; }
    .rd-item-sub { font-size:9px; color:#555; margin-top:1px; }
    .rd-right { text-align:right; }
    .rd-center-col { text-align:center; }
    .rd-row { display:flex; justify-content:space-between; margin:2px 0; font-size:${narrow ? 10 : 11}px; }
    .rd-total { font-weight:bold; font-size:${narrow ? 12 : 13}px; border-top:1px solid #000; padding-top:4px; margin-top:4px; }
    .rd-footer { text-align:center; font-size:10px; margin-top:6px; }
    .rd-note { font-size:9px; padding:1px 0 4px; }
    .rd-warranty { color:#0369a1; }
    .rd-rental { color:#0f766e; }
    .rd-discount { color:#b45309; }
    ${narrow ? '.rd-col-price, .rd-col-disc { display:none; }' : ''}
  `;
  }

  // On-screen preview width for the receipt modal (≈ mm at 96dpi)
  function previewWidthPx(paperWidth) {
    return paperWidth === 58 ? 219 : 302;
  }

  // Print margins (mm, 0–20 per side) from the Receipt Layout Editor, stored in
  // POS settings as receipt_margin_{top,right,bottom,left}. They only apply to
  // printed output — on-screen receipt previews stay unpadded.
  const MARGIN_SIDES = ['top', 'right', 'bottom', 'left'];
  function clampMargins(m = {}) {
    const out = {};
    MARGIN_SIDES.forEach((side) => { out[side] = Math.min(20, Math.max(0, parseFloat(m[side]) || 0)); });
    return out;
  }
  function marginsFrom(settings = {}) {
    return clampMargins(Object.fromEntries(MARGIN_SIDES.map((side) => [side, settings['receipt_margin_' + side]])));
  }

  // Gap (mm, 0–20, default 2) between the receipt logo and the business name — receipt_logo_gap
  function logoGapFrom(settings = {}) {
    const v = parseFloat(settings.receipt_logo_gap);
    return Number.isFinite(v) ? Math.min(20, Math.max(0, v)) : 2;
  }

  // Logo size (% of the default 64px logo, 50–300, default 100) — receipt_logo_size
  const LOGO_BASE_PX = 64;
  function logoSizeFrom(settings = {}) {
    const v = parseFloat(settings.receipt_logo_size);
    return Number.isFinite(v) ? Math.round(Math.min(300, Math.max(50, v))) : 100;
  }
  // Inline max-size style for the receipt logo <img>; never wider than the paper
  function logoImgStyle(sizePct) {
    const px = Math.round(LOGO_BASE_PX * logoSizeFrom({ receipt_logo_size: sizePct }) / 100);
    return `max-width:min(100%, ${px}px);max-height:${px}px`;
  }

  let marginsCache = null;
  async function savedMargins() {
    if (!marginsCache) {
      const res = await API.settingsGet().catch(() => null);
      if (res?.status === 200) marginsCache = marginsFrom(res.body?.data || {});
    }
    return marginsCache || marginsFrom({});
  }
  // Called by the layout editor after a save so later prints use the new values.
  function setSavedMargins(settings) { marginsCache = marginsFrom(settings); }

  // Pad the receipt body by the margins (body has a fixed width + border-box).
  //   preview (PDF) — every side pads inside the fixed width, so the receipt stays on the page.
  //   direct (printer) — the left margin shifts the receipt (the body widens by it) and the
  //     right margin narrows it. Thermal drivers' "Paper Reduction" trims blank paper at the
  //     top / bottom of the page, which would swallow a blank top/bottom margin, so those are
  //     spacers ending in a centred 0.5 mm dot: the driver sees printed content and keeps the feed.
  function withMargins(html, mg, { direct = false, paperWidth = 80 } = {}) {
    if (!MARGIN_SIDES.some((side) => mg[side] > 0)) return html;
    if (!direct) {
      const css = `<style>body{padding:${mg.top}mm ${mg.right}mm ${mg.bottom}mm ${mg.left}mm !important;}</style>`;
      return html.includes('</head>') ? html.replace('</head>', css + '</head>') : css + html;
    }
    const bodyMm = (paperWidth === 58 ? 58 : 80) - 8 + mg.left;  // docStyles body width + left shift
    const css = `<style>body{padding:0 ${mg.right}mm 0 ${mg.left}mm !important;width:${bodyMm}mm !important;}
      .rd-mg-spacer{position:relative;}
      .rd-mg-spacer::after{content:'';position:absolute;left:50%;width:0.5mm;height:0;border-top:0.5mm solid #000;}
      .rd-mg-spacer.top::after{top:0;} .rd-mg-spacer.bottom::after{bottom:0;}</style>`;
    const top    = mg.top    ? `<div class="rd-mg-spacer top" style="height:${mg.top}mm"></div>` : '';
    const bottom = mg.bottom ? `<div class="rd-mg-spacer bottom" style="height:${mg.bottom}mm"></div>` : '';
    html = html.includes('</head>') ? html.replace('</head>', css + '</head>') : css + html;
    html = /<body[^>]*>/i.test(html) ? html.replace(/<body[^>]*>/i, (m) => m + top) : top + html;
    return html.includes('</body>') ? html.replace('</body>', bottom + '</body>') : html + bottom;
  }

  // Print a receipt with the configured printer.
  //   html    — complete HTML document (thermal layout)
  //   escpos  — flat receipt data for ESC/POS (optional; falls back to html)
  //   auto    — no-preview checkout print: never open a window; with no printer
  //             selected go silently to the Windows default printer.
  //   margins — { top, right, bottom, left } mm; defaults to the saved layout's margins
  // Returns { ok, cancelled?, message? } — the caller shows the message (not when cancelled).
  async function print({ html, escpos, cfg, auto = false, margins = null }) {
    cfg = cfg || await window.electronAPI.getPrinterConfig().catch(() => null) || {};
    const paperWidth = cfg.paperWidth === 58 ? 58 : 80;
    const mg = margins ? clampMargins(margins) : await savedMargins();
    const previewHtml = withMargins(html, mg);
    html = withMargins(html, mg, { direct: true, paperWidth });

    if (!cfg.name) {
      if (!auto) {
        const res = await window.electronAPI.previewReceiptPdf({ html: previewHtml, paperWidth });
        return res?.success ? { ok: true } : { ok: false, message: res?.error || t('Could not open print preview') };
      }
      const printers = await window.electronAPI.getPrinters().catch(() => []);
      const def = printers.find((p) => p.isDefault);
      if (!def || isVirtual(def.name)) {
        return {
          ok: false,
          message: def
            ? t('Bill not printed — default printer "{name}" is not a real printer. Select your receipt printer in Settings → Printer.', { name: def.displayName })
            : t('Bill not printed — no default printer. Select your receipt printer in Settings → Printer.'),
        };
      }
      const res = await window.electronAPI.printReceiptSilent({ html, name: '', silent: true });
      return res?.success ? { ok: true } : { ok: false, message: res?.error || t('Print failed') };
    }

    // ESC/POS text mode only prints ASCII (Sinhala/Tamil would come out as '?'), so
    // non-English receipts go through the printer's Windows driver as HTML instead.
    const asciiOnly = !escpos?.lang || escpos.lang === 'en';
    if (cfg.mode !== 'html' && escpos && asciiOnly && !isVirtual(cfg.name)) {
      const res = await window.electronAPI.printReceiptEscpos({ receipt: escpos, name: cfg.name, paperWidth, margins: mg });
      return res?.success ? { ok: true } : { ok: false, message: res?.error || t('Print failed') };
    }

    const res = await window.electronAPI.printReceiptSilent({ html, name: cfg.name, silent: cfg.silent !== false });
    if (res?.cancelled) return { ok: false, cancelled: true, message: '' };
    return res?.success ? { ok: true } : { ok: false, message: res?.error || t('Print failed') };
  }

  window.ReceiptPrinter = { isVirtual, docStyles, previewWidthPx, print, marginsFrom, logoGapFrom, logoSizeFrom, logoImgStyle, setSavedMargins };
})();
