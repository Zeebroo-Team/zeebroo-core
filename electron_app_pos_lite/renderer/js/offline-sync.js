'use strict';

// Offline mode UI (needs js/i18n.js loaded first). The work itself happens in
// the main process (offline.js, a copy of electron_app/offline.js); this file
// shows it:
//   - a status pill in the top bar, just left of the account menu: Online /
//     Offline / uploading N / N need attention
//   - the "Offline & Sync" window (macOS shell, css/offline-sync.css): the
//     current state, what is saved on this PC waiting to upload (retry /
//     discard the ones the server refused), and the sync history
//   - a toast-free event 'offline-status' on window, for screens that want to
//     react (e.g. the sales list reloading once uploads finish)
(function () {
  const api = window.electronAPI;
  if (!api || !api.offlineStatus) return;

  const $ = (sel, root = document) => root.querySelector(sel);
  const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const tr = (s, vars) => (typeof t === 'function' ? t(s, vars) : s.replace(/\{(\w+)\}/g, (_, k) => (vars && vars[k] != null ? vars[k] : '')));
  const reduceMotion = () => window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  let status = { online: true, pending: 0, failed: 0 };
  const view = { tab: 'items', rows: [], events: [], busy: false, open: false };

  const KIND = {
    sale:            ['fa-receipt', 'POS sale'],
    settings:        ['fa-gear', 'Settings change'],
    customer_create: ['fa-user-plus', 'New customer'],
    customer_update: ['fa-user-pen', 'Customer change'],
    product_create:  ['fa-box-open', 'New product'],
    void:            ['fa-ban', 'Void sale'],
    return:          ['fa-rotate-left', 'Sale return'],
    revert:          ['fa-rotate-left', 'Revert bill'],
    eod:             ['fa-building-columns', 'End-of-day settle'],
    cash_open:       ['fa-cash-register', 'Opening cash'],
    cash_withdraw:   ['fa-arrow-up-from-bracket', 'Cash withdrawal'],
    rental_return:   ['fa-calendar-check', 'Rental returned'],
    credit_payment:  ['fa-hand-holding-dollar', 'Credit payment'],
    installment:     ['fa-calendar-days', 'Installment'],
    down_payment:    ['fa-calendar-days', 'Installment payment'],
    generic:         ['fa-pen-to-square', 'Other change'],
  };
  const EVENT_ICON = {
    online: 'fa-wifi', offline: 'fa-plug-circle-xmark', saved: 'fa-floppy-disk', uploaded: 'fa-cloud-arrow-up',
    failed: 'fa-circle-exclamation', retry: 'fa-rotate-right', discarded: 'fa-trash-can', downloaded: 'fa-cloud-arrow-down',
  };

  function ago(iso) {
    if (!iso) return tr('never');
    const mins = Math.round((Date.now() - new Date(iso).getTime()) / 60000);
    if (mins < 1) return tr('just now');
    if (mins < 60) return tr('{n} min ago', { n: mins });
    const hrs = Math.round(mins / 60);
    return hrs < 48 ? tr('{n} h ago', { n: hrs }) : tr('{n} days ago', { n: Math.round(hrs / 24) });
  }
  const when = (iso) => (iso ? new Date(iso).toLocaleString([], { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' }) : '-');
  const money = (v) => Number(v || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });

  // ── Top-bar pill ──────────────────────────────────────────────────────
  function mountPill() {
    const menu = document.getElementById('user-menu');
    if (!menu || document.getElementById('offline-pill')) return;
    const pill = document.createElement('button');
    pill.type = 'button';
    pill.id = 'offline-pill';
    pill.className = 'offline-pill';
    pill.addEventListener('click', openWindow);
    menu.parentNode.insertBefore(pill, menu);
    renderPill();
  }

  function renderPill() {
    const pill = document.getElementById('offline-pill');
    if (!pill) return;
    const s = status;
    let cls = '', html;
    if (!s.online) {
      cls = 'is-offline';
      const extra = [s.pending ? tr('{n} saved', { n: s.pending }) : '', s.failed ? tr('{n} failed', { n: s.failed }) : ''].filter(Boolean).join(' · ');
      html = `<span class="op-dot"></span><i class="fa-solid fa-plug-circle-xmark"></i> ${esc(tr('Offline'))}${extra ? ` · ${esc(extra)}` : ''}`;
    } else if (s.failed) {
      cls = 'is-failed';
      html = `<span class="op-dot"></span><i class="fa-solid fa-triangle-exclamation"></i> ${esc(tr('{n} need attention', { n: s.failed }))}`;
    } else if (s.pending) {
      cls = 'is-busy';
      html = `<i class="fa-solid fa-cloud-arrow-up"></i> ${esc(tr('Uploading {n}', { n: s.pending }))}`;
    } else {
      html = `<i class="fa-solid fa-cloud"></i> ${esc(tr('Online'))}`;
    }
    pill.className = `offline-pill ${cls}`;
    pill.innerHTML = html;
    pill.title = s.online ? tr('Offline & Sync') : tr('Working offline - click for details');
  }

  // ── Offline & Sync window ─────────────────────────────────────────────
  function stateOf(s) { return !s.online ? 'offline' : (s.failed ? 'failed' : 'online'); }

  function windowShell() {
    const el = document.createElement('div');
    el.id = 'osy-modal';
    el.className = 'mac-overlay';
    el.setAttribute('role', 'dialog');
    el.setAttribute('aria-modal', 'true');
    el.setAttribute('aria-labelledby', 'osy-title');
    el.innerHTML = `
      <div class="mac-window osy-window">
        <div class="mac-titlebar">
          <div class="mac-title">
            <span class="mac-title-icon"><i class="fa-solid fa-cloud-arrow-up"></i></span>
            <div class="mac-title-text">
              <div class="mac-title-main" id="osy-title">${esc(tr('Offline & Sync'))}</div>
              <div class="mac-title-sub" id="osy-sub"></div>
            </div>
          </div>
          <div class="mac-win-btns"><button class="mac-btn" type="button" data-osy="close" aria-label="${esc(tr('Close'))}"><i class="fa-solid fa-xmark"></i></button></div>
        </div>
        <div class="mac-scroll">
          <div id="osy-hero"></div>
          <div class="osy-tiles" id="osy-tiles"></div>
          <div class="osy-seg" role="tablist">
            <button type="button" role="tab" data-tab="items">${esc(tr('Saved on this PC'))} <span class="osy-count" id="osy-count-items"></span></button>
            <button type="button" role="tab" data-tab="history">${esc(tr('History'))}</button>
          </div>
          <div id="osy-list"></div>
        </div>
        <div class="mac-footer">
          <span class="osy-foot-note" id="osy-note"></span>
          <button class="osy-btn" type="button" data-osy="full">${esc(tr('Re-download data'))}</button>
          <button class="osy-btn" type="button" data-osy="close">${esc(tr('Close'))}</button>
          <button class="osy-btn primary" type="button" data-osy="sync"><i class="fa-solid fa-rotate"></i> ${esc(tr('Sync now'))}</button>
        </div>
      </div>`;
    return el;
  }

  function onKey(e) {
    if (e.key !== 'Escape') return;
    e.preventDefault();
    e.stopPropagation();
    // Esc closes an open sheet first, then the window
    const sheet = $('#osy-modal .osy-sheet-wrap');
    if (sheet) sheet.remove(); else closeWindow();
  }

  async function openWindow() {
    if (view.open) return;
    view.open = true;
    view.tab = status.failed ? 'items' : view.tab;
    const el = windowShell();
    document.body.appendChild(el);
    el.style.display = 'flex';
    if (!reduceMotion()) el.classList.add('mac-in');
    document.addEventListener('keydown', onKey, true);
    el.addEventListener('click', (e) => {
      if (e.target === el) { closeWindow(); return; }
      const act = e.target.closest('[data-osy]')?.dataset.osy;
      if (act === 'close') closeWindow();
      else if (act === 'sync') syncNow(false, e.target.closest('button'));
      else if (act === 'full') syncNow(true, e.target.closest('button'));
      const tab = e.target.closest('[data-tab]')?.dataset.tab;
      if (tab && tab !== view.tab) { view.tab = tab; renderList(); }
      const retry = e.target.closest('[data-retry]');
      if (retry) retryItem(retry.dataset.retry, retry);
      const discard = e.target.closest('[data-discard]');
      if (discard) confirmDiscard(discard.dataset.discard);
    });
    render();
    await refreshLists();
    $('#osy-modal [data-osy="sync"]')?.focus();
  }

  function closeWindow() {
    const el = $('#osy-modal');
    if (!el) return;
    document.removeEventListener('keydown', onKey, true);
    view.open = false;
    if (reduceMotion()) { el.remove(); return; }
    el.classList.remove('mac-in');
    el.classList.add('mac-out');
    setTimeout(() => el.remove(), 180);
    document.getElementById('offline-pill')?.focus();
  }

  async function refreshLists() {
    try {
      const [rows, events] = await Promise.all([api.offlineOutbox(), api.offlineEvents()]);
      const biz = await currentBusinessId();
      // This business's items only (the outbox keeps every business this PC used)
      view.rows = (rows || []).filter((r) => !biz || !r.business_id || String(r.business_id) === String(biz));
      view.events = (events || []).filter((e) => !biz || !e.business_id || String(e.business_id) === String(biz)).slice(0, 150);
    } catch (_) {
      view.rows = []; view.events = [];
    }
    if (view.open) { render(); }
  }

  let bizCache;
  async function currentBusinessId() {
    if (bizCache === undefined) {
      try { bizCache = (await api.getConfig())?.business_id || null; } catch (_) { bizCache = null; }
    }
    return bizCache;
  }

  function render() {
    if (!view.open) return;
    const s = status;
    const state = stateOf(s);
    const p = s.catalogProgress;
    const stepName = {
      products: tr('Downloading products'), customers: tr('Downloading customers'),
      screens: tr('Downloading screens'), records: tr('Downloading records'),
    }[p?.step] || tr('Uploading saved items');
    const pct = s.syncing && p?.total ? Math.min(100, Math.round((p.done / p.total) * 100)) : null;
    const title = {
      offline: s.lastOnlineAt ? tr('Working offline · since {when}', { when: ago(s.lastOnlineAt) }) : tr('Working offline'),
      failed:  tr('Online · {n} item(s) need your attention', { n: s.failed }),
      online:  s.pending ? tr('Online · uploading {n} item(s)', { n: s.pending }) : tr('Online · everything is up to date'),
    }[state];
    const sub = {
      offline: tr('Keep selling as usual. Sales and changes are saved on this PC and upload by themselves when the internet is back (within {days} days).', { days: s.maxOfflineDays || 7 }),
      failed:  tr('The server did not accept some items saved offline. See why below, then retry or discard them.'),
      online:  tr('Offline data last updated {when}. If the internet drops, this PC keeps working.', { when: ago(s.catalogSyncedAt) }),
    }[state];

    $('#osy-sub').textContent = s.syncing ? tr('Syncing…') : (state === 'offline' ? tr('Offline') : tr('Synced {when}', { when: ago(s.catalogSyncedAt) }));
    $('#osy-hero').innerHTML = `
      <div class="osy-hero is-${state}">
        <span class="osy-hero-icon"><i class="fa-solid ${state === 'offline' ? 'fa-plug-circle-xmark' : state === 'failed' ? 'fa-triangle-exclamation' : 'fa-circle-check'}"></i></span>
        <div class="osy-hero-text">
          <div class="osy-hero-title">${esc(title)}</div>
          <div class="osy-hero-sub">${esc(sub)}</div>
          ${s.syncing ? `
            <div class="osy-sync-line"><i class="fa-solid fa-spinner fa-spin"></i> ${esc(stepName)}${p?.total ? ` · ${p.done.toLocaleString()} / ${p.total.toLocaleString()}` : '…'}</div>
            <div class="osy-progress ${pct === null ? 'indeterminate' : ''}"><div style="width:${pct ?? 0}%"></div></div>` : ''}
        </div>
      </div>`;
    const synced = view.rows.filter((r) => r.status === 'synced').length;
    $('#osy-tiles').innerHTML = [
      ['fa-hourglass-half', tr('Waiting'), s.pending || 0, s.pending ? 'is-warn' : ''],
      ['fa-circle-exclamation', tr('Failed'), s.failed || 0, s.failed ? 'is-bad' : ''],
      ['fa-cloud-arrow-up', tr('Uploaded'), synced, ''],
      ['fa-box', tr('Products on this PC'), (s.productCount || 0).toLocaleString(), ''],
      ['fa-users', tr('Customers on this PC'), (s.customerCount || 0).toLocaleString(), ''],
    ].map(([icon, label, value, cls]) => `
      <div class="osy-tile"><i class="fa-solid ${icon}"></i><div><b class="${cls}">${esc(value)}</b><span>${esc(label)}</span></div></div>`).join('');
    const open = view.rows.filter((r) => r.status !== 'synced').length;
    $('#osy-count-items').textContent = open ? String(open) : '';
    const note = $('#osy-note');
    note.textContent = s.lastError || tr('Products and customers refresh every 15 minutes while online.');
    note.classList.toggle('is-error', !!s.lastError);
    const syncBtn = $('#osy-modal [data-osy="sync"]');
    if (syncBtn && !view.busy) {
      syncBtn.disabled = !!s.syncing;
      syncBtn.innerHTML = s.syncing
        ? `<i class="fa-solid fa-spinner fa-spin"></i> ${esc(tr('Syncing…'))}`
        : `<i class="fa-solid fa-rotate"></i> ${esc(tr('Sync now'))}`;
    }
    const fullBtn = $('#osy-modal [data-osy="full"]');
    if (fullBtn && !view.busy) fullBtn.disabled = !!s.syncing || !s.online;
    renderList();
  }

  function renderList() {
    const list = $('#osy-list');
    if (!list) return;
    document.querySelectorAll('#osy-modal [data-tab]').forEach((b) => {
      const on = b.dataset.tab === view.tab;
      b.classList.toggle('active', on);
      b.setAttribute('aria-selected', String(on));
    });
    if (view.tab === 'history') {
      list.innerHTML = view.events.length ? `<div class="osy-group">${view.events.map((e) => `
        <div class="osy-row">
          <span class="osy-row-icon is-${esc(e.type)}"><i class="fa-solid ${EVENT_ICON[e.type] || 'fa-circle-info'}"></i></span>
          <div class="osy-row-text"><div class="osy-row-title">${esc(tr(e.title || e.text || ''))}</div>${e.title && e.text !== e.title ? `<div class="osy-row-sub">${esc(tr(e.text || ''))}</div>` : ''}</div>
          <span class="osy-row-time">${esc(when(e.at))}</span>
        </div>`).join('')}</div>`
        : `<div class="osy-empty"><i class="fa-solid fa-clock-rotate-left"></i><span>${esc(tr('Nothing has happened yet.'))}</span></div>`;
      return;
    }
    // Failed first (they need a person), then waiting, then recently uploaded
    const order = { failed: 0, pending: 1, synced: 2 };
    const rows = [...view.rows].sort((a, b) => (order[a.status] ?? 3) - (order[b.status] ?? 3) || String(b.sold_at).localeCompare(String(a.sold_at)));
    if (!rows.length) {
      list.innerHTML = `<div class="osy-empty"><i class="fa-solid fa-circle-check"></i><span>${esc(tr('Nothing is waiting. Sales made offline show here until they upload.'))}</span></div>`;
      return;
    }
    list.innerHTML = `<div class="osy-group">${rows.map((r) => {
      const [icon, name] = KIND[r.kind] || KIND.generic;
      const title = r.kind === 'sale'
        ? `${tr(name)} ${r.offline_ref || ''}${r.total != null ? ` · ${money(r.total)}` : ''}`
        : (r.offline_ref ? `${tr(name)} · ${r.offline_ref}` : tr(name));
      const sub = r.kind === 'sale'
        ? [r.item_count ? tr('{n} item(s)', { n: r.item_count }) : '', r.customer_name || '', r.sale_number && r.status === 'synced' ? tr('Uploaded as {n}', { n: r.sale_number }) : ''].filter(Boolean).join(' · ')
        : '';
      const badge = { pending: ['is-warn', tr('Waiting')], failed: ['is-bad', tr('Failed')], synced: ['is-ok', tr('Uploaded')] }[r.status] || ['', r.status];
      return `
        <div class="osy-row ${r.status === 'failed' ? 'is-failed' : ''}">
          <span class="osy-row-icon"><i class="fa-solid ${icon}"></i></span>
          <div class="osy-row-text">
            <div class="osy-row-title">${esc(title)}</div>
            ${sub ? `<div class="osy-row-sub">${esc(sub)}</div>` : ''}
            ${r.status === 'failed' && r.error ? `<div class="osy-row-error"><i class="fa-solid fa-circle-exclamation"></i> ${esc(tr(r.error))}</div>` : ''}
          </div>
          <div class="osy-row-side">
            <span class="osy-badge ${badge[0]}">${esc(badge[1])}</span>
            <span class="osy-row-time">${esc(when(r.sold_at))}</span>
            ${r.status === 'failed' ? `
              <div class="osy-row-actions">
                <button class="osy-btn small" type="button" data-discard="${esc(r.client_uuid)}">${esc(tr('Discard'))}</button>
                <button class="osy-btn small primary" type="button" data-retry="${esc(r.client_uuid)}">${esc(tr('Retry'))}</button>
              </div>` : ''}
          </div>
        </div>`;
    }).join('')}</div>`;
  }

  async function syncNow(full, btn) {
    if (view.busy) return;
    view.busy = true;
    const label = btn?.innerHTML;
    if (btn) { btn.disabled = true; btn.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> ${esc(full ? tr('Downloading…') : tr('Syncing…'))}`; }
    try {
      status = { ...status, ...(await api.offlineSync({ full })) };
    } catch (_) { /* status push below shows the result */ }
    view.busy = false;
    if (btn && document.body.contains(btn)) { btn.disabled = false; btn.innerHTML = label; }
    renderPill();
    await refreshLists();
  }

  async function retryItem(id, btn) {
    if (btn) { btn.disabled = true; btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i>'; }
    try { await api.offlineRetry(id); } catch (_) {}
    await refreshLists();
  }

  // macOS-style sheet over the window (Lite has no shared confirm dialog)
  function confirmDiscard(id) {
    const win = $('#osy-modal .mac-window');
    if (!win || win.querySelector('.osy-sheet-wrap')) return;
    const row = view.rows.find((r) => r.client_uuid === id);
    const [icon, name] = KIND[row?.kind] || KIND.generic;
    const wrap = document.createElement('div');
    wrap.className = 'osy-sheet-wrap';
    wrap.innerHTML = `
      <div class="osy-sheet" role="alertdialog" aria-modal="true" aria-labelledby="osy-sheet-title">
        <span class="osy-sheet-icon"><i class="fa-solid ${icon}"></i></span>
        <h3 id="osy-sheet-title">${esc(tr('Discard this item?'))}</h3>
        <p>${esc(row?.kind === 'sale'
          ? tr('{name} {ref} will be removed from this PC and never uploaded. This cannot be undone.', { name: tr(name), ref: row?.offline_ref || '' })
          : tr('{name} will be removed from this PC and never uploaded. This cannot be undone.', { name: tr(name) }))}</p>
        <div class="osy-sheet-btns">
          <button class="osy-btn" type="button" data-sheet="cancel">${esc(tr('Cancel'))}</button>
          <button class="osy-btn danger" type="button" data-sheet="ok">${esc(tr('Discard'))}</button>
        </div>
      </div>`;
    win.appendChild(wrap);
    wrap.addEventListener('click', async (e) => {
      e.stopPropagation();
      const act = e.target.closest('[data-sheet]')?.dataset.sheet;
      if (e.target === wrap || act === 'cancel') { wrap.remove(); return; }
      if (act === 'ok') {
        const ok = e.target.closest('button');
        ok.disabled = true;
        ok.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i>';
        try { await api.offlineDiscard(id); } catch (_) {}
        wrap.remove();
        await refreshLists();
      }
    });
    wrap.querySelector('[data-sheet="cancel"]').focus();
  }

  // ── Live status from the main process ─────────────────────────────────
  let lastPending = 0;
  function applyStatus(s) {
    if (!s) return;
    const wasOnline = status.online;
    status = s;
    renderPill();
    if (view.open) { render(); if (s.pending !== lastPending || wasOnline !== s.online) refreshLists(); }
    lastPending = s.pending;
    window.dispatchEvent(new CustomEvent('offline-status', { detail: s }));
  }

  // A change kept on this PC while offline (js/api.js 'api-saved-offline'):
  // a short notice above the screen's own "saved" toast, so it is clear the
  // change has not reached the server yet.
  let noticeTimer = null;
  window.addEventListener('api-saved-offline', (e) => {
    let el = document.getElementById('osy-notice');
    if (!el) {
      el = document.createElement('div');
      el.id = 'osy-notice';
      el.className = 'osy-notice';
      el.setAttribute('role', 'status');
      document.body.appendChild(el);
    }
    el.innerHTML = `<i class="fa-solid fa-cloud-arrow-up"></i><span>${esc(tr(e.detail || 'No internet - saved on this PC. It will upload automatically when the internet is back.'))}</span>`;
    el.classList.add('show');
    clearTimeout(noticeTimer);
    noticeTimer = setTimeout(() => el.classList.remove('show'), 4500);
  });

  api.onOfflineStatus(applyStatus);
  window.OfflineSync = { open: openWindow, status: () => status };

  function init() {
    mountPill();
    api.offlineStatus().then(applyStatus).catch(() => {});
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();
