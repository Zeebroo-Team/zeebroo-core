'use strict';

/*
 * Product variants (POS Lite). Same server and rules as the main desktop app
 * (electron_app/renderer/js/variants.js), in a smaller UI:
 *
 *  - Attribute library: "Variants" button on the Products page
 *    (Color -> Red, Blue / Size -> S, M, L).
 *  - Product form: "This product has variants" switch on the Pricing & Stock
 *    tab, then a grid of every combination (SKU, cost, selling, wholesale,
 *    opening stock, image, active).
 *  - POS: a main product is one card; clicking it opens a picker for its variants.
 *  - Lists: variant count badge and price range on the main product.
 *
 * Server: /product-attributes and /online/products/{id}/variants
 * (Modules/Pos/routes/api.php). Every variant is a normal product on the
 * server, so cart, checkout, returns and stock code are unchanged.
 *
 * Uses globals: API, t, zeebrooConfirm, zeebrooAlert, and showToast (each page
 * defines its own). The product form image picker comes from products.js
 * (window.openProductImagePicker).
 */
(function () {
  const MAX_ATTRIBUTES = 5;
  const MAX_VARIANTS = 500;

  const V = {
    enabled: null,   // business setting, null = not loaded yet
    attributes: [],  // [{id, name, code, in_use, values: [{id, name, code, in_use, variant_count}]}]
    form: null,      // product form state, see resetForm()
  };

  // ── Small helpers ─────────────────────────────────────────────────────────
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const num = (v) => (v === '' || v === null || v === undefined || isNaN(parseFloat(v))) ? null : parseFloat(v);
  const fixed = (v) => (v === null || v === undefined || isNaN(parseFloat(v))) ? '' : parseFloat(v).toFixed(2);
  const qtyText = (q) => String(Math.round((Number(q) || 0) * 1000) / 1000);

  function toast(msg, type) {
    if (typeof window.showToast === 'function') window.showToast(msg, type);
    else if (typeof showToast === 'function') showToast(msg, type); // eslint-disable-line no-undef
  }

  function firstError(res, fallback) {
    const errors = res?.body?.errors;
    const first = errors ? Object.values(errors)[0] : null;
    return t((Array.isArray(first) ? first[0] : first) || res?.body?.message || fallback);
  }

  // ── Styles (shared by the Products page and the POS) ─────────────────────
  const css = `
  /* Above the page modals (40-70), below the confirm dialog (300); toasts are lifted so they still show */
  .lv-overlay { position:fixed; inset:0; background:rgba(15,23,42,.45); display:none; align-items:center; justify-content:center; z-index:200; padding:20px; }
  .lv-overlay.show { display:flex; }
  body:has(.lv-overlay.show) .toast { z-index:260; }
  .lv-shell { background:var(--card, #fff); border-radius:14px; box-shadow:0 20px 50px rgba(0,0,0,.25); width:min(820px, 96vw); max-height:88vh; display:flex; flex-direction:column; overflow:hidden; }
  .lv-shell.narrow { width:min(640px, 96vw); }
  .lv-head { display:flex; align-items:center; gap:10px; padding:14px 18px; border-bottom:1px solid var(--border); }
  .lv-head-icon { width:34px; height:34px; border-radius:9px; display:flex; align-items:center; justify-content:center; background:color-mix(in srgb, var(--accent) 14%, #fff); color:var(--accent); }
  .lv-head h3 { margin:0; font-size:16px; flex:1; min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
  .lv-x { border:none; background:none; font-size:18px; color:var(--muted); cursor:pointer; width:32px; height:32px; border-radius:8px; }
  .lv-x:hover { background:#f1f5f9; color:var(--text); }
  .lv-body { padding:16px 18px; overflow:auto; }
  .lv-btn { display:inline-flex; align-items:center; gap:6px; height:34px; padding:0 14px; border-radius:8px; border:1px solid var(--border); background:var(--card, #fff); color:var(--text); font-size:13px; font-weight:600; cursor:pointer; white-space:nowrap; }
  .lv-btn:hover { border-color:var(--accent); color:var(--accent); }
  .lv-btn.primary { background:var(--accent); border-color:var(--accent); color:#fff; }
  .lv-btn.primary:hover { filter:brightness(.95); color:#fff; }
  .lv-btn.danger:hover { border-color:var(--danger); color:var(--danger); }
  .lv-btn:disabled { opacity:.5; cursor:not-allowed; }
  .lv-input { width:100%; height:36px; padding:0 10px; border:1px solid var(--border); border-radius:8px; font-size:13px; background:#fff; color:var(--text); box-sizing:border-box; }
  .lv-input:focus { outline:none; border-color:var(--accent); box-shadow:0 0 0 3px color-mix(in srgb, var(--accent) 15%, transparent); }
  .lv-empty { color:var(--muted); font-size:13px; padding:18px; text-align:center; border:1px dashed var(--border); border-radius:10px; }
  .lv-hint { color:var(--muted); font-size:12px; line-height:1.5; }
  .lv-label { font-size:11px; font-weight:700; letter-spacing:.04em; text-transform:uppercase; color:var(--muted); margin:0 0 8px; }

  /* Attribute library */
  .lv-mgr { display:grid; grid-template-columns:220px 1fr; min-height:380px; }
  .lv-mgr-list { border-right:1px solid var(--border); padding:12px; display:flex; flex-direction:column; gap:6px; overflow:auto; max-height:70vh; }
  .lv-mgr-item { text-align:left; border:1px solid transparent; background:none; border-radius:9px; padding:9px 10px; cursor:pointer; color:var(--text); }
  .lv-mgr-item:hover { background:#f6f8fa; }
  .lv-mgr-item.active { background:color-mix(in srgb, var(--accent) 10%, #fff); border-color:color-mix(in srgb, var(--accent) 35%, #fff); }
  .lv-mgr-item b { display:block; font-size:13px; }
  .lv-mgr-item small { color:var(--muted); font-size:11.5px; }
  .lv-mgr-pane { padding:16px 18px; overflow:auto; max-height:70vh; display:flex; flex-direction:column; gap:14px; }
  .lv-pane-head { display:flex; align-items:center; gap:10px; flex-wrap:wrap; }
  .lv-pane-head h4 { margin:0; font-size:17px; }
  .lv-code { font-family:ui-monospace, Consolas, monospace; font-size:11px; color:var(--muted); background:#f6f8fa; border:1px solid var(--border); border-radius:999px; padding:1px 8px; }
  .lv-add-row { display:flex; gap:8px; }
  .lv-tiles { display:grid; grid-template-columns:repeat(auto-fill, minmax(150px, 1fr)); gap:8px; }
  .lv-tile { display:flex; align-items:center; gap:6px; border:1.5px solid var(--border); border-radius:10px; padding:7px 8px 7px 12px; background:#fff; }
  .lv-tile.used { background:#f6f8fa; }
  .lv-tile-main { flex:1; min-width:0; cursor:pointer; }
  .lv-tile-main b { display:block; font-size:13px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
  .lv-tile-main small { font-family:ui-monospace, Consolas, monospace; font-size:11px; color:var(--muted); }
  .lv-tile-x { border:none; background:none; color:var(--muted); width:26px; height:26px; border-radius:6px; cursor:pointer; flex-shrink:0; }
  .lv-tile-x:hover { background:#fef2f2; color:var(--danger); }
  .lv-tile-lock { color:var(--muted); font-size:11px; width:26px; text-align:center; flex-shrink:0; }
  .lv-tile input { height:28px; font-size:12.5px; }
  .lv-presets { display:grid; grid-template-columns:repeat(auto-fill, minmax(170px, 1fr)); gap:8px; }
  .lv-preset { text-align:left; border:1.5px solid var(--border); border-radius:10px; padding:9px 11px; background:#fff; cursor:pointer; color:var(--text); }
  .lv-preset:hover { border-color:var(--accent); }
  .lv-preset b { display:block; font-size:13px; }
  .lv-preset small { color:var(--muted); font-size:11px; }
  .lv-pane-foot { display:flex; gap:8px; justify-content:flex-end; margin-top:auto; padding-top:8px; border-top:1px solid var(--border); }

  /* Product form section */
  .lv-section { border:1px solid var(--border); border-radius:10px; padding:12px 14px; margin:4px 0 14px; background:#fff; }
  .lv-section-hdr { display:flex; align-items:center; gap:10px; }
  .lv-switch-label { display:flex; align-items:center; gap:9px; font-weight:700; font-size:13px; cursor:pointer; margin:0; }
  .lv-switch-label input { width:16px; height:16px; accent-color:var(--accent); cursor:pointer; }
  .lv-link { margin-left:auto; background:none; border:none; color:var(--accent); font-size:12px; font-weight:600; cursor:pointer; display:flex; align-items:center; gap:5px; padding:4px 6px; }
  .lv-link:hover { text-decoration:underline; }
  .lv-step { padding:14px 0 0; }
  .lv-step-hdr { display:flex; align-items:center; gap:8px; font-size:13px; font-weight:700; margin-bottom:10px; flex-wrap:wrap; }
  .lv-step-num { width:22px; height:22px; border-radius:50%; background:var(--accent); color:#fff; font-size:11px; display:inline-flex; align-items:center; justify-content:center; flex-shrink:0; }
  .lv-step-sub { font-weight:500; color:var(--muted); font-size:12px; }
  .lv-step-right { margin-left:auto; display:flex; gap:10px; font-size:12px; color:var(--muted); font-weight:500; }
  .lv-chips { display:flex; flex-wrap:wrap; gap:6px; flex:1; }
  .lv-chip { border:1.5px solid var(--border); background:#fff; color:var(--text); border-radius:999px; padding:4px 11px; font-size:12px; cursor:pointer; display:inline-flex; align-items:center; gap:5px; user-select:none; }
  .lv-chip:hover { border-color:var(--accent); }
  .lv-chip.on { border-color:var(--accent); background:var(--accent); color:#fff; }
  .lv-chip.locked { cursor:default; }
  .lv-chip i { font-size:10px; }
  .lv-attr-row { display:flex; gap:12px; align-items:flex-start; padding:8px 0; }
  .lv-attr-row + .lv-attr-row { border-top:1px dashed var(--border); }
  .lv-attr-name { width:110px; flex-shrink:0; padding-top:3px; }
  .lv-attr-name b { display:block; font-size:12.5px; }
  .lv-attr-name span { font-size:11px; color:var(--muted); }
  .lv-mini { height:26px; padding:0 9px; border-radius:7px; border:1px solid var(--border); background:#fff; color:var(--muted); font-size:11.5px; font-weight:600; cursor:pointer; white-space:nowrap; }
  .lv-mini:hover { border-color:var(--accent); color:var(--accent); }
  .lv-mini:disabled { opacity:.4; pointer-events:none; }
  .lv-quick { background:#f6f8fa; border:1px solid var(--border); border-radius:8px; padding:10px 12px; margin-bottom:10px; }
  .lv-quick-title { font-size:12px; font-weight:600; margin-bottom:8px; display:flex; align-items:center; gap:6px; flex-wrap:wrap; }
  .lv-quick-title span { font-weight:500; color:var(--muted); }
  .lv-quick .lv-bulk { background:none; border:none; padding:0; margin:0; }
  .lv-grid tr.lv-group td { background:#f6f8fa; font-weight:700; font-size:12px; padding:6px 10px; }
  .lv-group-in { display:flex; align-items:center; gap:8px; }
  .lv-group-in span { font-weight:500; color:var(--muted); font-size:11px; }
  .lv-group-in em { font-style:normal; font-weight:500; font-size:11px; color:var(--accent); cursor:pointer; }
  .lv-group-in em:hover { text-decoration:underline; }
  .lv-grid .lv-group-img { width:28px; height:28px; flex:none; }
  .lv-bulk { display:flex; flex-wrap:wrap; gap:8px; align-items:flex-end; background:#f6f8fa; border:1px solid var(--border); border-radius:8px; padding:10px 12px; margin-bottom:10px; }
  .lv-bulk label { display:flex; flex-direction:column; gap:4px; font-size:11px; font-weight:600; color:var(--muted); }
  .lv-bulk input { width:105px; height:32px; }
  .lv-grid-wrap { overflow:auto; max-height:46vh; border:1px solid var(--border); border-radius:8px; }
  .lv-grid { width:100%; border-collapse:collapse; font-size:12px; }
  .lv-grid th { position:sticky; top:0; background:#f6f8fa; text-align:left; vertical-align:middle; height:38px; font-size:10.5px; text-transform:uppercase; letter-spacing:.04em; color:var(--muted); padding:0 8px; z-index:2; white-space:nowrap; box-shadow:inset 0 -1px 0 var(--border); }
  .lv-grid td { padding:5px 8px; border-top:1px solid var(--border); vertical-align:middle; }
  .lv-grid tbody tr:first-child td { border-top:none; }
  .lv-grid th.lv-c-num { text-align:right; padding-right:16px; }
  .lv-grid td.lv-c-num { text-align:right; }
  .lv-grid th.lv-c-img, .lv-grid th.lv-c-act { text-align:center; }
  .lv-grid td.lv-c-img .lv-img-btn { margin:0 auto; }
  .lv-th-act { display:inline-flex; align-items:center; gap:6px; cursor:pointer; }
  .lv-grid tr.off td { opacity:.45; }
  .lv-grid tr.off td.lv-c-check { opacity:1; }
  .lv-grid input.lv-input { height:30px; padding:0 7px; font-size:12px; }
  .lv-grid .lv-c-check { width:30px; text-align:center; }
  .lv-grid .lv-c-label { font-weight:600; white-space:nowrap; }
  .lv-grid .lv-c-sku { min-width:150px; }
  .lv-grid .lv-c-num { width:92px; }
  .lv-grid .lv-c-num input { text-align:right; }
  .lv-grid .lv-c-img { width:44px; }
  .lv-grid .lv-c-act { width:80px; text-align:center; }
  .lv-grid input[type=checkbox] { accent-color:var(--accent); width:15px; height:15px; cursor:pointer; }
  .lv-tag { font-size:10px; font-weight:700; margin-left:5px; }
  .lv-tag.new { color:var(--accent); }
  .lv-tag.skip { color:var(--muted); }
  .lv-stock { display:inline-block; padding:2px 9px; border-radius:999px; background:#f6f8fa; border:1px solid var(--border); font-size:11px; color:var(--muted); white-space:nowrap; }
  .lv-stock.zero { color:#b45309; border-color:#fcd34d; background:#fffbeb; }
  .lv-img-btn { width:32px; height:32px; border-radius:6px; border:1px dashed var(--border); background:#fff; display:flex; align-items:center; justify-content:center; cursor:pointer; overflow:hidden; padding:0; color:var(--muted); }
  .lv-img-btn img { width:100%; height:100%; object-fit:cover; }
  .lv-foot { display:flex; gap:6px; color:var(--muted); font-size:11.5px; margin-top:8px; line-height:1.5; }

  /* POS picker */
  .lv-pick-grid { display:grid; grid-template-columns:repeat(auto-fill, minmax(150px, 1fr)); gap:8px; margin-top:12px; }
  .lv-pick-item { border:1.5px solid var(--border); border-radius:10px; padding:10px; cursor:pointer; background:#fff; text-align:left; display:flex; flex-direction:column; gap:3px; color:var(--text); font:inherit; }
  .lv-pick-item:hover, .lv-pick-item:focus-visible { border-color:var(--accent); box-shadow:0 0 0 2px color-mix(in srgb, var(--accent) 20%, transparent); outline:none; }
  .lv-pick-item.out { opacity:.45; cursor:not-allowed; }
  .lv-pick-label { font-weight:700; font-size:13px; }
  .lv-pick-meta { font-size:11px; color:var(--muted); }
  .lv-pick-price { font-weight:700; color:var(--accent); font-size:13px; }

  /* Lists */
  .lv-badge { display:inline-flex; align-items:center; gap:4px; margin-left:6px; font-size:10.5px; font-weight:700; color:var(--accent); background:color-mix(in srgb, var(--accent) 12%, #fff); border-radius:999px; padding:1px 8px; vertical-align:middle; white-space:nowrap; }
  `;
  const styleEl = document.createElement('style');
  styleEl.id = 'lv-variants-css';
  styleEl.textContent = css;
  document.head.appendChild(styleEl);

  // ── Setting + attribute library data ─────────────────────────────────────
  async function loadEnabled(force = false) {
    if (V.enabled !== null && !force) return V.enabled;
    try {
      const r = await API.settingsGet();
      if (r.status === 200) V.enabled = !!(r.body?.data ?? r.body)?.product_variants_enabled;
    } catch (_) { /* keep the previous value */ }
    return !!V.enabled;
  }

  async function loadAttributes() {
    const r = await API.productAttributes();
    if (r.status === 200) V.attributes = r.body?.data || [];
    return r.status === 200;
  }

  // Shared overlay shell. Returns { el, body, close }. Esc / backdrop close it.
  function overlay({ id, title, icon, narrow = false, onClose }) {
    document.getElementById(id)?.remove();
    const el = document.createElement('div');
    el.className = 'lv-overlay';
    el.id = id;
    el.setAttribute('role', 'dialog');
    el.setAttribute('aria-modal', 'true');
    el.innerHTML = `
      <div class="lv-shell${narrow ? ' narrow' : ''}">
        <div class="lv-head">
          <span class="lv-head-icon"><i class="fa-solid ${icon}"></i></span>
          <h3>${esc(title)}</h3>
          <button class="lv-x" type="button" aria-label="${esc(t('Close'))}"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div class="lv-body"></div>
      </div>`;
    document.body.appendChild(el);
    const returnFocusTo = document.activeElement;
    let closed = false;
    function close(result) {
      if (closed) return;
      closed = true;
      window.removeEventListener('keydown', onKey, true);
      el.remove();
      if (returnFocusTo && returnFocusTo.focus && returnFocusTo.isConnected) returnFocusTo.focus();
      if (onClose) onClose(result);
    }
    function onKey(e) {
      if (e.key !== 'Escape') return;
      if (document.querySelector('.zc-backdrop.open')) return; // a confirm dialog is on top
      if (e.target?.closest?.('[data-edit], #lv-rename-input')) return; // the inline rename handles its own Esc
      e.preventDefault();
      e.stopImmediatePropagation();
      close(null);
    }
    el.querySelector('.lv-x').addEventListener('click', () => close(null));
    el.addEventListener('mousedown', (e) => { if (e.target === el) close(null); });
    // window + capture runs before the page's own Esc handlers (POS, modals underneath)
    window.addEventListener('keydown', onKey, true);
    el.classList.add('show');
    return { el, body: el.querySelector('.lv-body'), close };
  }

  // ══════════════════════════════════════════════════════════════════════════
  //  Attribute library (Products page "Variants" button)
  // ══════════════════════════════════════════════════════════════════════════
  const PRESETS = [
    { name: 'Color', values: ['Red', 'Blue', 'Black', 'White', 'Green'] },
    { name: 'Size', values: ['S', 'M', 'L', 'XL', 'XXL'] },
    { name: 'Weight', values: ['250g', '500g', '1kg'] },
    { name: 'Volume', values: ['250ml', '500ml', '1L'] },
    { name: 'Material', values: ['Cotton', 'Polyester', 'Leather'] },
  ];

  let mgr = null; // { selectedId, creating, editValueId, dlg }

  async function openManager(onClose) {
    const dlg = overlay({
      id: 'lv-attr-modal',
      title: t('Variant attributes'),
      icon: 'fa-swatchbook',
      onClose: () => { mgr = null; if (onClose) onClose(); },
    });
    dlg.body.style.padding = '0';
    dlg.body.innerHTML = `<div class="lv-empty" style="margin:18px"><i class="fa-solid fa-spinner fa-spin"></i> ${esc(t('Loading…'))}</div>`;
    mgr = { selectedId: null, creating: false, editValueId: null, dlg };
    await loadEnabled(true);
    if (!(await loadAttributes())) {
      if (mgr) dlg.body.innerHTML = `<div class="lv-empty" style="margin:18px">${esc(t('Could not load variant attributes. Check the connection and try again.'))}</div>`;
      return;
    }
    if (!mgr) return;
    mgr.selectedId = V.attributes[0]?.id || null;
    renderManager();
  }

  function renderManager() {
    if (!mgr) return;
    const body = mgr.dlg.body;
    if (mgr.selectedId && !V.attributes.some((a) => a.id === mgr.selectedId)) mgr.selectedId = V.attributes[0]?.id || null;

    const list = V.attributes.map((a) => `
      <button type="button" class="lv-mgr-item${!mgr.creating && a.id === mgr.selectedId ? ' active' : ''}" data-id="${a.id}">
        <b>${esc(a.name)}</b>
        <small>${esc(t((a.values || []).length === 1 ? '{n} value' : '{n} values', { n: (a.values || []).length }))}${a.in_use ? ` · ${esc(t('in use'))}` : ''}</small>
      </button>`).join('');

    body.innerHTML = `
      <div class="lv-mgr">
        <div class="lv-mgr-list">
          <button type="button" class="lv-btn primary" id="lv-attr-new" style="justify-content:center"><i class="fa-solid fa-plus"></i> ${esc(t('New attribute'))}</button>
          ${list || `<div class="lv-hint" style="padding:8px 2px">${esc(t('No attributes yet.'))}</div>`}
        </div>
        <div class="lv-mgr-pane" id="lv-attr-pane"></div>
      </div>`;

    body.querySelector('#lv-attr-new').addEventListener('click', () => { mgr.creating = true; renderManager(); });
    body.querySelectorAll('.lv-mgr-item').forEach((b) => b.addEventListener('click', () => {
      mgr.selectedId = Number(b.dataset.id);
      mgr.creating = false;
      mgr.editValueId = null;
      renderManager();
    }));

    const pane = body.querySelector('#lv-attr-pane');
    if (mgr.creating || !V.attributes.length) renderNewAttribute(pane);
    else renderAttribute(pane, V.attributes.find((a) => a.id === mgr.selectedId));
  }

  /** Splits "Red, Blue; Green" or pasted lines into clean, unique names. */
  function splitNames(text) {
    const seen = new Set();
    return String(text || '').split(/[,;\n]+/).map((s) => s.trim().replace(/\s+/g, ' ')).filter((s) => {
      const k = s.toLowerCase();
      if (!s || seen.has(k)) return false;
      seen.add(k);
      return true;
    });
  }

  function renderNewAttribute(pane) {
    const presets = PRESETS.filter((p) => !V.attributes.some((a) => a.name.trim().toLowerCase() === p.name.toLowerCase()));
    const offNotice = V.enabled ? '' : `<div class="lv-hint"><i class="fa-solid fa-circle-info" style="color:var(--accent)"></i> ${esc(t('Product variants are turned off. You can prepare attributes now, then turn on Settings - General - Product variants to use them on products.'))}</div>`;
    pane.innerHTML = `
      <div class="lv-pane-head"><h4>${esc(t('New attribute'))}</h4></div>
      <div class="lv-hint">${esc(t('An attribute is a kind of option, like Color or Size. Its values (Red, Blue / S, M, L) are combined into variants, and each variant gets its own SKU, price and stock.'))}</div>
      ${presets.length ? `
        <div><div class="lv-label">${esc(t('Start with a ready-made set'))}</div>
          <div class="lv-presets">${presets.map((p) => `
            <button type="button" class="lv-preset" data-preset="${esc(p.name)}"><b>${esc(t(p.name))}</b><small>${esc(p.values.join(', '))}</small></button>`).join('')}
          </div></div>` : ''}
      <div>
        <div class="lv-label">${esc(t('Or create your own'))}</div>
        <div style="display:flex;flex-direction:column;gap:8px">
          <input class="lv-input" id="lv-new-name" maxlength="80" placeholder="${esc(t('Attribute name, e.g. Color'))}">
          <input class="lv-input" id="lv-new-values" maxlength="2000" placeholder="${esc(t('Values separated by commas, e.g. Red, Blue, Green'))}">
        </div>
      </div>
      ${offNotice}
      <div class="lv-pane-foot">
        ${V.attributes.length ? `<button type="button" class="lv-btn" id="lv-new-cancel">${esc(t('Cancel'))}</button>` : ''}
        <button type="button" class="lv-btn primary" id="lv-new-save"><i class="fa-solid fa-check"></i> ${esc(t('Create attribute'))}</button>
      </div>`;

    const create = async (name, values, btn) => {
      if (btn) btn.disabled = true;
      const res = await API.createProductAttribute({ name, code: null, values: values.map((v) => ({ id: null, name: v, code: null })) });
      if (btn) btn.disabled = false;
      if (res.status !== 200 && res.status !== 201) { toast(firstError(res, 'Could not add the attribute.'), 'error'); return; }
      await loadAttributes();
      if (!mgr) return;
      mgr.creating = false;
      mgr.selectedId = Number(res.body?.data?.id) || null;
      renderManager();
      toast(t('"{name}" added.', { name }), 'success');
      if (V.form) renderFormBody();
    };

    pane.querySelectorAll('[data-preset]').forEach((b) => b.addEventListener('click', () => {
      const p = PRESETS.find((x) => x.name === b.dataset.preset);
      if (p) create(p.name, p.values, b);
    }));
    pane.querySelector('#lv-new-cancel')?.addEventListener('click', () => { mgr.creating = false; renderManager(); });
    const saveBtn = pane.querySelector('#lv-new-save');
    const submit = () => {
      const name = pane.querySelector('#lv-new-name').value.trim();
      if (!name) { toast(t('Enter the attribute name.'), 'error'); pane.querySelector('#lv-new-name').focus(); return; }
      create(name, splitNames(pane.querySelector('#lv-new-values').value), saveBtn);
    };
    saveBtn.addEventListener('click', submit);
    pane.querySelectorAll('#lv-new-name, #lv-new-values').forEach((inp) => inp.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); submit(); } }));
    setTimeout(() => pane.querySelector('#lv-new-name')?.focus(), 30);
  }

  /** Saves the full value list of an attribute (the server adds / updates / removes). */
  async function saveAttribute(a, values, name) {
    const res = await API.updateProductAttribute(a.id, {
      name: name ?? a.name,
      code: a.code,
      values: values.map((v) => ({ id: v.id || null, name: v.name, code: v.code || null })),
    });
    if (res.status !== 200) { toast(firstError(res, 'Could not save the change.'), 'error'); return false; }
    await loadAttributes();
    if (V.form) renderFormBody();
    return true;
  }

  function renderAttribute(pane, a) {
    if (!a) { pane.innerHTML = ''; return; }
    const values = a.values || [];
    pane.innerHTML = `
      <div class="lv-pane-head">
        <h4 id="lv-attr-name">${esc(a.name)}</h4>
        <span class="lv-code" title="${esc(t('Attribute code'))}">${esc(a.code)}</span>
        <button type="button" class="lv-mini" id="lv-attr-rename"><i class="fa-solid fa-pen"></i> ${esc(t('Rename'))}</button>
      </div>
      <div>
        <div class="lv-label">${esc(t('Add values'))}</div>
        <div class="lv-add-row">
          <input class="lv-input" id="lv-add-values" maxlength="2000" placeholder="${esc(t('Type a value and press Enter - add many at once with commas'))}">
          <button type="button" class="lv-btn primary" id="lv-add-btn"><i class="fa-solid fa-plus"></i> ${esc(t('Add'))}</button>
        </div>
      </div>
      <div>
        <div class="lv-label">${esc(t('Values ({n})', { n: values.length }))}</div>
        ${values.length ? `<div class="lv-tiles">${values.map((v) => mgr.editValueId === v.id ? `
          <div class="lv-tile" data-vid="${v.id}">
            <input class="lv-input" data-edit maxlength="80" value="${esc(v.name)}">
            <button type="button" class="lv-tile-x" data-save title="${esc(t('Save'))}"><i class="fa-solid fa-check"></i></button>
          </div>` : `
          <div class="lv-tile${v.in_use ? ' used' : ''}" data-vid="${v.id}">
            <div class="lv-tile-main" data-rename title="${esc(t('Click to rename'))}"><b>${esc(v.name)}</b><small>${esc(v.code)}${v.variant_count ? ` · ${esc(t(v.variant_count === 1 ? '{n} variant' : '{n} variants', { n: v.variant_count }))}` : ''}</small></div>
            ${v.in_use
              ? `<span class="lv-tile-lock" title="${esc(t('Used by product variants, so it cannot be removed'))}"><i class="fa-solid fa-lock"></i></span>`
              : `<button type="button" class="lv-tile-x" data-remove title="${esc(t('Remove'))}"><i class="fa-solid fa-xmark"></i></button>`}
          </div>`).join('')}</div>` : `<div class="lv-empty">${esc(t('No values yet. Add them above.'))}</div>`}
      </div>
      <div class="lv-hint">${esc(t('Codes are used in variant SKUs: main SKU 123 becomes 123-{code}.', { code: values[0]?.code || a.code }))}</div>
      <div class="lv-pane-foot">
        <button type="button" class="lv-btn danger" id="lv-attr-delete" ${a.in_use ? 'disabled' : ''} title="${esc(a.in_use ? t('Used by product variants, so it cannot be deleted') : '')}"><i class="fa-solid fa-trash"></i> ${esc(t('Delete attribute'))}</button>
      </div>`;

    const addInput = pane.querySelector('#lv-add-values');
    const add = async () => {
      const names = splitNames(addInput.value);
      if (!names.length) return;
      const existing = new Set(values.map((v) => v.name.toLowerCase()));
      const fresh = names.filter((n) => !existing.has(n.toLowerCase()));
      if (!fresh.length) { toast(t('Those values are already in the list.'), 'error'); return; }
      const btn = pane.querySelector('#lv-add-btn');
      btn.disabled = true;
      const ok = await saveAttribute(a, [...values, ...fresh.map((name) => ({ id: null, name, code: null }))]);
      btn.disabled = false;
      if (ok && mgr) { renderManager(); setTimeout(() => document.getElementById('lv-add-values')?.focus(), 20); }
    };
    pane.querySelector('#lv-add-btn').addEventListener('click', add);
    addInput.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); add(); } });

    pane.querySelectorAll('[data-remove]').forEach((b) => b.addEventListener('click', async () => {
      const vid = Number(b.closest('[data-vid]').dataset.vid);
      if (await saveAttribute(a, values.filter((v) => v.id !== vid)) && mgr) renderManager();
    }));

    pane.querySelectorAll('[data-rename]').forEach((d) => d.addEventListener('click', () => {
      mgr.editValueId = Number(d.closest('[data-vid]').dataset.vid);
      renderManager();
      setTimeout(() => { const i = document.querySelector('#lv-attr-pane [data-edit]'); i?.focus(); i?.select(); }, 20);
    }));
    const editInput = pane.querySelector('[data-edit]');
    if (editInput) {
      const vid = Number(editInput.closest('[data-vid]').dataset.vid);
      const commit = async () => {
        const name = editInput.value.trim().replace(/\s+/g, ' ');
        const current = values.find((v) => v.id === vid);
        mgr.editValueId = null;
        if (!name || !current || name === current.name) { renderManager(); return; }
        // The code stays: it is part of the SKUs already made from this value
        await saveAttribute(a, values.map((v) => (v.id === vid ? { ...v, name } : v)));
        if (mgr) renderManager();
      };
      pane.querySelector('[data-save]').addEventListener('click', commit);
      editInput.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') { e.preventDefault(); commit(); }
        if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); mgr.editValueId = null; renderManager(); }
      });
    }

    pane.querySelector('#lv-attr-rename').addEventListener('click', () => {
      const head = pane.querySelector('.lv-pane-head');
      head.innerHTML = `
        <input class="lv-input" id="lv-rename-input" maxlength="80" value="${esc(a.name)}" style="max-width:260px">
        <button type="button" class="lv-btn primary" id="lv-rename-save"><i class="fa-solid fa-check"></i> ${esc(t('Save'))}</button>
        <button type="button" class="lv-btn" id="lv-rename-cancel">${esc(t('Cancel'))}</button>`;
      const inp = head.querySelector('#lv-rename-input');
      inp.focus(); inp.select();
      const commit = async () => {
        const name = inp.value.trim();
        if (!name || name === a.name) { renderManager(); return; }
        if (await saveAttribute(a, values, name) && mgr) renderManager();
      };
      head.querySelector('#lv-rename-save').addEventListener('click', commit);
      head.querySelector('#lv-rename-cancel').addEventListener('click', () => renderManager());
      inp.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') { e.preventDefault(); commit(); }
        if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); renderManager(); }
      });
    });

    pane.querySelector('#lv-attr-delete').addEventListener('click', async () => {
      if (a.in_use) return;
      if (!await zeebrooConfirm(t('Delete the attribute "{name}" and its values?', { name: a.name }), { okText: t('Delete'), tone: 'danger' })) return;
      const res = await API.deleteProductAttribute(a.id);
      if (res.status !== 200) { toast(firstError(res, 'Could not delete the attribute.'), 'error'); return; }
      await loadAttributes();
      if (!mgr) return;
      mgr.selectedId = V.attributes[0]?.id || null;
      renderManager();
      toast(t('Attribute deleted.'), 'success');
      if (V.form) renderFormBody();
    });
  }

  // ══════════════════════════════════════════════════════════════════════════
  //  Product form (Pricing & Stock tab)
  // ══════════════════════════════════════════════════════════════════════════
  function ensureFormDom() {
    if (document.getElementById('lv-section')) return true;
    const pane = document.querySelector('#product-modal .tab-pane[data-pane="pricing"]');
    if (!pane) return false;
    const el = document.createElement('div');
    el.id = 'lv-section';
    el.className = 'lv-section';
    el.style.display = 'none';
    el.innerHTML = `
      <div class="lv-section-hdr">
        <span class="lv-switch-label"><i class="fa-solid fa-swatchbook" style="color:var(--accent)"></i> ${esc(t('Product variants'))}</span>
        <button class="lv-link" type="button" id="lv-manage-link"><i class="fa-solid fa-sliders"></i> ${esc(t('Manage attributes'))}</button>
      </div>
      <div class="lv-hint" style="margin-top:4px">${esc(t('Sell it in options like color or size. Each variant gets its own SKU, prices and stock.'))}</div>
      <div id="lv-body" style="display:none"></div>`;
    pane.insertBefore(el, pane.firstChild);

    el.querySelector('#lv-manage-link').addEventListener('click', () => openManager(() => { if (V.form?.on) renderFormBody(); }));
    // The on/off switch lives on the Advanced tab ("Product Variants" card)
    document.getElementById('prod-f-has-variants')?.addEventListener('change', (e) => {
      if (!V.form) return;
      if (!e.target.checked && V.form.existing.length) {
        e.target.checked = true; // a product with variants stays one
        toast(t('This product already has variants. Turn off single variants with their Active box instead.'), 'error');
        return;
      }
      V.form.on = e.target.checked;
      applyFormVisibility();
      renderFormBody();
    });
    return true;
  }

  function resetForm() {
    V.form = {
      on: false,
      productId: null,
      parentSku: '',
      attributeIds: [],         // selected attributes, in order
      lockedAttributes: false,  // can't change once variants exist
      selectedValues: {},       // attrId -> Set(valueId)
      existing: [],             // variants already saved
      rows: new Map(),          // comboKey -> row
      groupImages: {},          // first-attribute valueId -> { fileId, url } shared by the group
      bulk: { cost: '', price: '', wholesale: '', qty: '' },
    };
  }

  /** Called by products.js every time the product form opens (product = edit data or null). */
  async function onProductModalOpen(product) {
    if (!ensureFormDom()) return;
    resetForm();
    const toggle = document.getElementById('prod-f-has-variants');
    const card = document.getElementById('prod-adv-variants-card');
    if (toggle) toggle.checked = false;
    const enabled = await loadEnabled(true);
    const hasVariants = !!product?.has_variants;

    // Hidden when the setting is off (unless this product already has variants),
    // and a variant itself can't have variants.
    if ((!enabled && !hasVariants) || product?.parent_product_id) {
      if (card) card.style.display = 'none';
      applyFormVisibility();
      return;
    }
    if (card) card.style.display = '';

    await loadAttributes();
    if (product?.id) {
      V.form.productId = product.id;
      V.form.parentSku = product.sku || '';
    }

    if (hasVariants && product?.id) {
      const res = await API.productVariants(product.id);
      if (res.status === 200) {
        const data = res.body?.data || {};
        V.form.on = true;
        V.form.attributeIds = (data.attribute_ids || []).map(Number);
        V.form.existing = data.variants || [];
        V.form.lockedAttributes = V.form.existing.length > 0;
        V.form.parentSku = data.sku || V.form.parentSku;
        for (const v of V.form.existing) {
          for (const [attrId, valueId] of Object.entries(v.value_ids || {})) {
            (V.form.selectedValues[attrId] ||= new Set()).add(Number(valueId));
          }
          const valueIds = V.form.attributeIds.map((a) => Number(v.value_ids?.[a]));
          const key = comboKey(valueIds);
          V.form.rows.set(key, {
            id: v.id, key, include: true, existing: true, valueIds,
            sku: v.sku || '', cost: fixed(v.cost_price), price: fixed(v.unit_price), wholesale: fixed(v.wholesale_price),
            qty: '', stock: v.stock_quantity, active: v.is_active !== false,
            fileId: v.file_manager_file_id || null, imageUrl: v.image_url || null,
          });
        }
        // Combinations skipped earlier come back unticked, so an unrelated edit
        // does not create them by surprise.
        // A group whose saved variants all share one image keeps it as the group
        // image, so a size added later (Blue / L) picks it up too.
        if (V.form.attributeIds.length >= 2) {
          const byGroup = {};
          for (const row of V.form.rows.values()) (byGroup[row.valueIds[0]] ||= []).push(row);
          for (const [g, list] of Object.entries(byGroup)) {
            const first = list[0];
            if (first.fileId && list.every((r) => r.fileId === first.fileId)) {
              V.form.groupImages[g] = { fileId: first.fileId, url: first.imageUrl };
            }
          }
        }
        syncRows();
        for (const row of V.form.rows.values()) if (!row.existing) row.include = false;
      } else {
        toast(firstError(res, 'Could not load the variants of this product.'), 'error');
      }
    }

    if (toggle) toggle.checked = V.form.on;
    applyFormVisibility();
    renderFormBody();
  }

  /** Hide the single-product price / stock fields while variants are on. */
  function applyFormVisibility() {
    const on = !!V.form?.on;
    const isEdit = !!V.form?.productId;
    const priceGrid = document.getElementById('prod-f-price')?.closest('.po-grid-3');
    if (priceGrid) priceGrid.style.display = on ? 'none' : '';
    const stock = document.getElementById('prod-stock-field');
    if (stock) stock.style.display = on || !isEdit ? 'none' : '';
    const batches = document.getElementById('prod-batch-section');
    const hiddenByUser = typeof _prodFieldHide !== 'undefined' && !!_prodFieldHide?.['opening-stock']; // eslint-disable-line no-undef
    if (batches) batches.style.display = on || isEdit || hiddenByUser ? 'none' : '';
    // The Pricing & Stock setup section only shows while the Advanced switch is on
    const section = document.getElementById('lv-section');
    if (section) section.style.display = on ? '' : 'none';
    const body = document.getElementById('lv-body');
    if (body) body.style.display = on ? '' : 'none';
  }

  const comboKey = (ids) => ids.join('-');
  const attrById = (id) => V.attributes.find((a) => a.id === Number(id)) || null;
  const valueById = (attr, id) => (attr?.values || []).find((v) => v.id === Number(id)) || null;

  /** Every combination of the selected values, in attribute order. */
  function combinations() {
    const f = V.form;
    const lists = f.attributeIds.map((a) => {
      const sel = f.selectedValues[a] || new Set();
      return (attrById(a)?.values || []).filter((v) => sel.has(v.id)).map((v) => v.id);
    });
    if (!lists.length || lists.some((l) => !l.length)) return [];
    return lists.reduce((acc, list) => acc.flatMap((prefix) => list.map((id) => [...prefix, id])), [[]]);
  }

  /** Bring the rows in line with the current selection (keeps typed values). */
  function syncRows() {
    const f = V.form;
    const combos = combinations();
    const wanted = new Set(combos.map(comboKey));
    for (const ids of combos) {
      const key = comboKey(ids);
      if (!f.rows.has(key)) {
        const gImg = f.attributeIds.length >= 2 ? f.groupImages[ids[0]] : null;
        f.rows.set(key, {
          id: null, key, include: true, existing: false, valueIds: ids,
          sku: '', cost: f.bulk.cost, price: f.bulk.price, wholesale: f.bulk.wholesale, qty: f.bulk.qty,
          stock: null, active: true, fileId: gImg?.fileId || null, imageUrl: gImg?.url || null,
        });
      }
    }
    for (const [key, row] of f.rows) if (!wanted.has(key) && !row.existing) f.rows.delete(key);
  }

  function rowLabel(row) {
    return V.form.attributeIds.map((a, i) => valueById(attrById(a), row.valueIds[i])?.name || '?').join(' / ');
  }

  /** Label without the first value (shown in the group header instead). */
  function rowSubLabel(row) {
    return V.form.attributeIds.slice(1).map((a, i) => valueById(attrById(a), row.valueIds[i + 1])?.name || '?').join(' / ');
  }

  function rowSkuPreview(row) {
    const base = (document.getElementById('prod-f-sku')?.value || '').trim() || V.form.parentSku || t('(auto SKU)');
    const codes = V.form.attributeIds.map((a, i) => valueById(attrById(a), row.valueIds[i])?.code || '?');
    return `${base}-${codes.join('-')}`;
  }

  /** Rows in the same order as the attribute values (saved and new mixed). */
  function sortedRows() {
    const f = V.form;
    const pos = f.attributeIds.map((a) => {
      const m = new Map();
      (attrById(a)?.values || []).forEach((v, i) => m.set(v.id, i));
      return m;
    });
    const idx = (r, i) => pos[i]?.get(r.valueIds[i]) ?? 9999;
    return [...f.rows.values()].sort((a, b) => {
      for (let i = 0; i < f.attributeIds.length; i++) {
        const d = idx(a, i) - idx(b, i);
        if (d) return d;
      }
      return 0;
    });
  }

  function renderFormBody() {
    const f = V.form;
    const body = document.getElementById('lv-body');
    if (!f || !body) return;
    if (!f.on) { body.innerHTML = ''; return; }

    if (!V.attributes.length) {
      body.innerHTML = `
        <div class="lv-step"><div class="lv-empty">
          ${esc(t('No variant attributes yet. Create one such as Color or Size first.'))}
          <div style="margin-top:10px"><button class="lv-btn" type="button" id="lv-first-attr"><i class="fa-solid fa-plus"></i> ${esc(t('Add variant attribute'))}</button></div>
        </div></div>`;
      body.querySelector('#lv-first-attr').addEventListener('click', () => openManager(() => renderFormBody()));
      return;
    }

    const step = (n, title, sub = '', right = '') => `
      <div class="lv-step-hdr"><span class="lv-step-num">${n}</span>${esc(title)}${sub ? `<span class="lv-step-sub">${sub}</span>` : ''}${right ? `<div class="lv-step-right">${right}</div>` : ''}</div>`;

    const prevScroll = body.querySelector('.lv-grid-wrap')?.scrollTop || 0;

    // 1. Attribute chips
    const attrChips = V.attributes.map((a) => {
      const on = f.attributeIds.includes(a.id);
      const icon = on ? (f.lockedAttributes ? '<i class="fa-solid fa-lock"></i>' : '<i class="fa-solid fa-check"></i>') : '';
      return `<span class="lv-chip${on ? ' on' : ''}${f.lockedAttributes ? ' locked' : ''}" data-attr="${a.id}">${icon}${esc(a.name)}</span>`;
    }).join('');
    const attrSub = f.lockedAttributes
      ? `<i class="fa-solid fa-lock"></i> ${esc(t('Locked because this product already has variants'))}`
      : esc(t('Pick up to {n}. The order you pick them is the SKU order.', { n: MAX_ATTRIBUTES }));

    // 2. Value chips per selected attribute
    const valueRows = f.attributeIds.map((attrId) => {
      const attr = attrById(attrId);
      if (!attr) return '';
      const sel = f.selectedValues[attrId] || new Set();
      const pos = f.attributeIds.indexOf(attrId);
      const usedHere = new Set([...f.rows.values()].filter((r) => r.existing).map((r) => r.valueIds[pos]));
      const values = attr.values || [];
      const allOn = values.length > 0 && values.every((v) => sel.has(v.id));
      const canClear = values.some((v) => sel.has(v.id) && !usedHere.has(v.id));
      const chips = values.map((v) => {
        const on = sel.has(v.id);
        const locked = usedHere.has(v.id);
        const icon = on ? (locked ? '<i class="fa-solid fa-lock"></i>' : '<i class="fa-solid fa-check"></i>') : '';
        return `<span class="lv-chip${on ? ' on' : ''}${locked ? ' locked' : ''}" data-val="${v.id}" data-val-attr="${attrId}" title="${esc(locked ? t('Used by a saved variant') : t('Code {code}', { code: v.code }))}">${icon}${esc(v.name)}</span>`;
      }).join('') || `<span class="lv-hint">${esc(t('No values yet. Add them with "Manage attributes".'))}</span>`;
      return `
        <div class="lv-attr-row">
          <div class="lv-attr-name"><b>${esc(attr.name)}</b><span>${esc(t('{a} of {b} selected', { a: sel.size, b: values.length }))}</span></div>
          <div class="lv-chips">${chips}</div>
          ${values.length ? `
            <button class="lv-mini" type="button" data-all="${attrId}" ${allOn ? 'disabled' : ''}>${esc(t('All'))}</button>
            <button class="lv-mini" type="button" data-clear="${attrId}" ${canClear ? '' : 'disabled'}>${esc(t('Clear'))}</button>` : ''}
        </div>`;
    }).join('');

    syncRows();
    const rows = sortedRows();
    const included = rows.filter((r) => r.include).length;
    const savedCount = rows.filter((r) => r.existing).length;
    const newCount = rows.filter((r) => r.include && !r.existing).length;
    const skipped = rows.length - included;
    const anyNew = rows.some((r) => !r.existing);
    const grouped = f.attributeIds.length >= 2;
    const allActive = rows.length > 0 && rows.every((r) => r.active);
    const countText = `<span><b>${included}</b> ${esc(t(included === 1 ? 'variant' : 'variants'))}</span>`
      + (savedCount ? `<span>${esc(t('{n} saved', { n: savedCount }))}</span>` : '')
      + (newCount && savedCount ? `<span style="color:var(--accent)">${esc(t('{n} new', { n: newCount }))}</span>` : '')
      + (skipped ? `<span>${esc(t('{n} skipped', { n: skipped }))}</span>` : '');
    const dis = (r) => (r.include ? '' : ' disabled');

    const rowHtml = (r) => {
      const stock = parseFloat(r.stock || 0);
      return `
        <tr data-key="${r.key}" class="${r.include ? '' : 'off'}">
          <td class="lv-c-check">${r.existing
            ? `<i class="fa-solid fa-circle-check" style="color:var(--accent)" title="${esc(t('Saved variant'))}"></i>`
            : `<input type="checkbox" data-f="include" ${r.include ? 'checked' : ''} title="${esc(t(r.include ? 'Untick to skip this variant (you can add it later)' : 'Tick to create this variant'))}">`}</td>
          <td class="lv-c-label">${esc(grouped ? rowSubLabel(r) : rowLabel(r))}${r.existing ? '' : r.include ? `<span class="lv-tag new">${esc(t('NEW'))}</span>` : `<span class="lv-tag skip">${esc(t('SKIPPED'))}</span>`}</td>
          <td class="lv-c-sku"><input class="lv-input" data-f="sku" maxlength="120" value="${esc(r.sku)}" placeholder="${esc(rowSkuPreview(r))}"${dis(r)}></td>
          <td class="lv-c-num"><input type="number" min="0" step="0.01" class="lv-input" data-f="cost" value="${esc(r.cost)}" placeholder="0.00"${dis(r)}></td>
          <td class="lv-c-num"><input type="number" min="0" step="0.01" class="lv-input" data-f="price" value="${esc(r.price)}" placeholder="0.00"${dis(r)}></td>
          <td class="lv-c-num"><input type="number" min="0" step="0.01" class="lv-input" data-f="wholesale" value="${esc(r.wholesale)}" placeholder="-"${dis(r)}></td>
          <td class="lv-c-num">${r.existing
            ? `<span class="lv-stock${stock > 0 ? '' : ' zero'}" title="${esc(t('Add stock with Goods Receive'))}">${esc(t('{n} in stock', { n: qtyText(stock) }))}</span>`
            : `<input type="number" min="0" step="0.001" class="lv-input" data-f="qty" value="${esc(r.qty)}" placeholder="0"${dis(r)}>`}</td>
          <td class="lv-c-img"><button type="button" class="lv-img-btn" data-f="img" title="${esc(t(r.imageUrl ? 'Change image (right-click to remove)' : 'Optional image (uses the main image when empty)'))}"${dis(r)}>${r.imageUrl ? `<img src="${esc(r.imageUrl)}" alt="">` : '<i class="fa-regular fa-image"></i>'}</button></td>
          <td class="lv-c-act"><input type="checkbox" data-f="active" ${r.active ? 'checked' : ''} title="${esc(t('Sell this variant'))}"${dis(r)}></td>
        </tr>`;
    };

    // With 2+ attributes, rows are grouped by the first one (Red, Blue) under a
    // header row that also sets one image for the whole group.
    let tbody = '';
    if (grouped) {
      let lastGroup = null;
      for (const r of rows) {
        if (r.valueIds[0] !== lastGroup) {
          lastGroup = r.valueIds[0];
          const name = valueById(attrById(f.attributeIds[0]), lastGroup)?.name || '?';
          const n = rows.filter((x) => x.valueIds[0] === lastGroup && x.include).length;
          const gImg = f.groupImages[lastGroup];
          tbody += `<tr class="lv-group"><td colspan="9"><div class="lv-group-in">
            <button type="button" class="lv-img-btn lv-group-img" data-group-img="${lastGroup}" title="${esc(gImg ? t('Change the {name} image (right-click to remove)', { name }) : t('One image for every {name} variant', { name }))}">${gImg ? `<img src="${esc(gImg.url)}" alt="">` : '<i class="fa-regular fa-image"></i>'}</button>
            <b>${esc(name)}</b><span>${esc(t(n === 1 ? '{n} variant' : '{n} variants', { n }))}</span>
            ${gImg ? '' : `<em data-group-img-link="${lastGroup}">${esc(t('Add one image for all {name} sizes', { name }))}</em>`}
          </div></td></tr>`;
        }
        tbody += rowHtml(r);
      }
    } else {
      tbody = rows.map(rowHtml).join('');
    }

    const grid = rows.length ? `
      <div class="lv-step">
        ${step(3, t('Set prices and stock'), '', countText)}
        <div class="lv-quick">
          <div class="lv-quick-title"><i class="fa-solid fa-bolt" style="color:var(--accent)"></i> ${esc(t('Quick fill'))} <span>- ${esc(t('type a value and press Apply to copy it to every row. Empty boxes are skipped.'))}</span></div>
          <div class="lv-bulk">
            <label>${esc(t('Cost'))}<input type="number" min="0" step="0.01" class="lv-input" data-bulk="cost" value="${esc(f.bulk.cost)}" placeholder="0.00"></label>
            <label>${esc(t('Selling'))} *<input type="number" min="0" step="0.01" class="lv-input" data-bulk="price" value="${esc(f.bulk.price)}" placeholder="0.00"></label>
            <label>${esc(t('Wholesale'))}<input type="number" min="0" step="0.01" class="lv-input" data-bulk="wholesale" value="${esc(f.bulk.wholesale)}" placeholder="${esc(t('optional'))}"></label>
            ${anyNew ? `<label>${esc(t('Opening qty'))}<input type="number" min="0" step="0.001" class="lv-input" data-bulk="qty" value="${esc(f.bulk.qty)}" placeholder="0"></label>` : ''}
            <button class="lv-btn" type="button" id="lv-bulk-apply"><i class="fa-solid fa-arrow-down"></i> ${esc(t('Apply to all rows'))}</button>
          </div>
        </div>
        <div class="lv-grid-wrap">
          <table class="lv-grid">
            <thead><tr>
              <th class="lv-c-check">${esc(t('Add'))}</th><th>${esc(t('Variant'))}</th><th class="lv-c-sku">${esc(t('SKU / Barcode'))}</th>
              <th class="lv-c-num">${esc(t('Cost'))}</th><th class="lv-c-num">${esc(t('Selling'))} *</th><th class="lv-c-num">${esc(t('Wholesale'))}</th>
              <th class="lv-c-num">${esc(t(anyNew ? 'Opening qty' : 'Stock'))}</th><th class="lv-c-img">${esc(t('Image'))}</th>
              <th class="lv-c-act"><label class="lv-th-act">${esc(t('Active'))}<input type="checkbox" id="lv-all-active" ${allActive ? 'checked' : ''} title="${esc(t('Turn all on or off'))}"></label></th>
            </tr></thead>
            <tbody>${tbody}</tbody>
          </table>
        </div>
        <div class="lv-foot"><i class="fa-solid fa-circle-info" style="margin-top:2px"></i><span>${esc(t('Not supplied yet? Untick the row to skip it, and tick it later to add it. Empty SKUs are built from the main SKU and the value codes. Press Enter to jump to the next row. Stock of saved variants is added with Goods Receive.'))}</span></div>
      </div>`
      : (f.attributeIds.length ? `<div class="lv-step"><div class="lv-empty">${esc(t('Select at least one value for each attribute to create variants.'))}</div></div>` : '');

    body.innerHTML = `
      <div class="lv-step">
        ${step(1, t('Choose attributes'), attrSub)}
        <div class="lv-chips">${attrChips}</div>
      </div>
      ${f.attributeIds.length ? `
      <div class="lv-step">
        ${step(2, t('Pick the values to sell'), esc(t('Every combination becomes a variant.')))}
        ${valueRows}
      </div>` : ''}
      ${grid}`;

    const wrap = body.querySelector('.lv-grid-wrap');
    if (wrap && prevScroll) wrap.scrollTop = prevScroll;
    wireFormBody(body);
  }

  function wireFormBody(body) {
    const f = V.form;

    body.querySelectorAll('[data-attr]').forEach((chip) => chip.addEventListener('click', () => {
      if (f.lockedAttributes) return;
      const id = Number(chip.dataset.attr);
      const idx = f.attributeIds.indexOf(id);
      if (idx >= 0) {
        f.attributeIds.splice(idx, 1);
        delete f.selectedValues[id];
      } else {
        if (f.attributeIds.length >= MAX_ATTRIBUTES) { toast(t('Choose up to {n} attributes.', { n: MAX_ATTRIBUTES }), 'error'); return; }
        f.attributeIds.push(id);
      }
      f.rows = new Map(); f.groupImages = {}; // the shape of every combination changed
      renderFormBody();
    }));

    body.querySelectorAll('[data-val]').forEach((chip) => chip.addEventListener('click', () => {
      if (chip.classList.contains('locked')) return;
      const attrId = chip.dataset.valAttr;
      const id = Number(chip.dataset.val);
      const set = (f.selectedValues[attrId] ||= new Set());
      if (set.has(id)) set.delete(id); else set.add(id);
      if (combinations().length > MAX_VARIANTS) {
        set.delete(id);
        toast(t('A product can have at most {n} variants.', { n: MAX_VARIANTS }), 'error');
        return;
      }
      renderFormBody();
    }));

    body.querySelectorAll('[data-all]').forEach((b) => b.addEventListener('click', () => {
      const attrId = b.dataset.all;
      const set = (f.selectedValues[attrId] ||= new Set());
      const before = new Set(set);
      (attrById(attrId)?.values || []).forEach((v) => set.add(v.id));
      if (combinations().length > MAX_VARIANTS) {
        f.selectedValues[attrId] = before;
        toast(t('A product can have at most {n} variants.', { n: MAX_VARIANTS }), 'error');
        return;
      }
      renderFormBody();
    }));

    body.querySelectorAll('[data-clear]').forEach((b) => b.addEventListener('click', () => {
      const attrId = b.dataset.clear;
      const pos = f.attributeIds.indexOf(Number(attrId));
      const used = new Set([...f.rows.values()].filter((r) => r.existing).map((r) => r.valueIds[pos]));
      const set = (f.selectedValues[attrId] ||= new Set());
      for (const id of [...set]) if (!used.has(id)) set.delete(id);
      renderFormBody();
    }));

    body.querySelector('#lv-all-active')?.addEventListener('change', (e) => {
      for (const row of f.rows.values()) row.active = e.target.checked;
      body.querySelectorAll('tr[data-key] input[data-f="active"]').forEach((c) => { c.checked = e.target.checked; });
    });

    // Enter moves to the same column on the next row (Shift+Enter goes up)
    if (!body.dataset.enterNav) {
      body.dataset.enterNav = '1';
      body.addEventListener('keydown', (e) => {
        const inp = e.target;
        if (e.key !== 'Enter' || !inp.matches?.('tr[data-key] input[data-f]') || inp.type === 'checkbox') return;
        e.preventDefault();
        const trs = [...body.querySelectorAll('tr[data-key]')];
        let i = trs.indexOf(inp.closest('tr'));
        const dir = e.shiftKey ? -1 : 1;
        for (i += dir; i >= 0 && i < trs.length; i += dir) {
          const next = trs[i].querySelector(`input[data-f="${inp.dataset.f}"]:not([disabled])`);
          if (next) { next.focus(); next.select?.(); return; }
        }
      });
    }

    body.querySelectorAll('[data-bulk]').forEach((inp) => inp.addEventListener('input', () => { f.bulk[inp.dataset.bulk] = inp.value; }));
    body.querySelector('#lv-bulk-apply')?.addEventListener('click', () => {
      for (const row of f.rows.values()) {
        if (!row.include) continue;
        if (f.bulk.cost !== '') row.cost = f.bulk.cost;
        if (f.bulk.price !== '') row.price = f.bulk.price;
        if (f.bulk.wholesale !== '') row.wholesale = f.bulk.wholesale;
        if (f.bulk.qty !== '' && !row.existing) row.qty = f.bulk.qty;
      }
      renderFormBody();
    });

    // One image for a whole group (e.g. Blue): every Blue size points to the same
    // file, so it is stored once. A row's own image button can still override it.
    const pickGroupImage = (g) => {
      if (typeof window.openProductImagePicker !== 'function') return;
      window.openProductImagePicker((fileId, url) => {
        if (!fileId) return;
        f.groupImages[g] = { fileId, url: url || null };
        for (const r of f.rows.values()) if (r.valueIds[0] === g) { r.fileId = fileId; r.imageUrl = url || null; }
        renderFormBody();
      });
    };
    body.querySelectorAll('[data-group-img-link]').forEach((el) => el.addEventListener('click', () => pickGroupImage(Number(el.dataset.groupImgLink))));
    body.querySelectorAll('[data-group-img]').forEach((btn) => {
      const g = Number(btn.dataset.groupImg);
      btn.addEventListener('click', () => pickGroupImage(g));
      btn.addEventListener('contextmenu', (e) => {
        e.preventDefault();
        const old = f.groupImages[g];
        if (!old) return;
        delete f.groupImages[g];
        // Clear only rows still using the group image, not ones given their own
        for (const r of f.rows.values()) {
          if (r.valueIds[0] === g && r.fileId === old.fileId) { r.fileId = null; r.imageUrl = null; }
        }
        renderFormBody();
      });
    });

    body.querySelectorAll('tr[data-key]').forEach((tr) => {
      const row = f.rows.get(tr.dataset.key);
      if (!row) return;
      tr.querySelectorAll('input[data-f]').forEach((inp) => {
        const field = inp.dataset.f;
        inp.addEventListener(inp.type === 'checkbox' ? 'change' : 'input', () => {
          if (field === 'include') { row.include = inp.checked; renderFormBody(); return; }
          if (field === 'active') {
            row.active = inp.checked;
            const all = body.querySelector('#lv-all-active');
            if (all) all.checked = [...f.rows.values()].every((r) => r.active);
            return;
          }
          row[field] = inp.value;
        });
      });
      const imgBtn = tr.querySelector('[data-f="img"]');
      imgBtn?.addEventListener('click', () => {
        if (typeof window.openProductImagePicker !== 'function') return;
        window.openProductImagePicker((fileId, url) => {
          row.fileId = fileId || null;
          row.imageUrl = url || null;
          imgBtn.innerHTML = url ? `<img src="${esc(url)}" alt="">` : '<i class="fa-regular fa-image"></i>';
        });
      });
      imgBtn?.addEventListener('contextmenu', (e) => {
        e.preventDefault();
        row.fileId = null;
        row.imageUrl = null;
        imgBtn.innerHTML = '<i class="fa-regular fa-image"></i>';
      });
    });
  }

  const formActive = () => !!(V.form && V.form.on);
  const includedRows = () => (V.form ? [...V.form.rows.values()].filter((r) => r.include) : []);

  /** A message when the variants can't be saved as they are, else null. */
  function formProblem() {
    const f = V.form;
    if (!f || !f.on) return null;
    const flags = [['prod-f-bundle', 'Bundle'], ['prod-f-rental', 'Rental'], ['prod-f-subscription', 'Subscription'], ['prod-f-dynamic-pricing', 'Dynamic Pricing']];
    for (const [id, label] of flags) {
      if (document.getElementById(id)?.checked) return t('A product with variants cannot be a {label} product. Turn off {label} on the Advanced tab.', { label: t(label) });
    }
    if (!f.attributeIds.length) return t('Choose at least one variant attribute (for example Color) on the Pricing & Stock tab.');
    const rows = includedRows();
    if (!rows.length) return t('Select the values to create variants on the Pricing & Stock tab.');
    if (rows.length > MAX_VARIANTS) return t('A product can have at most {n} variants.', { n: MAX_VARIANTS });
    for (const r of rows) {
      const price = num(r.price);
      if (price === null || price < 0) return t('Enter a selling price for {name}.', { name: rowLabel(r) });
      for (const k of ['cost', 'wholesale', 'qty']) {
        const v = num(r[k]);
        if (v !== null && v < 0) return t('Values for {name} must be 0 or more.', { name: rowLabel(r) });
      }
    }
    const skus = new Set();
    for (const r of rows) {
      const sku = String(r.sku || '').trim().toLowerCase();
      if (!sku) continue;
      if (skus.has(sku)) return t('The SKU "{sku}" is used by two variants.', { sku: r.sku.trim() });
      skus.add(sku);
    }
    return null;
  }

  /** The main product's price follows its lowest (active) variant price. */
  function formMinPrice() {
    const prices = includedRows().filter((r) => r.active).map((r) => num(r.price)).filter((p) => p !== null);
    const all = prices.length ? prices : includedRows().map((r) => num(r.price)).filter((p) => p !== null);
    return all.length ? Math.min(...all) : 0;
  }

  /** Saves the variants of the main product. Returns true when saved. */
  async function saveForm(productId) {
    const f = V.form;
    if (!f || !f.on) return true;
    const body = {
      attribute_ids: f.attributeIds,
      variants: includedRows().map((r) => {
        const out = {
          value_ids: r.valueIds,
          sku: String(r.sku || '').trim() || null,
          unit_price: num(r.price) ?? 0,
          cost_price: num(r.cost),
          wholesale_price: num(r.wholesale),
          is_active: !!r.active,
          file_manager_file_id: r.fileId || null,
        };
        if (r.id) out.id = r.id;
        if (!r.existing && num(r.qty) > 0) out.opening_quantity = num(r.qty);
        return out;
      }),
    };
    const res = await API.saveProductVariants(productId, body);
    if (res.status === 200) {
      f.productId = productId;
      f.parentSku = res.body?.data?.sku || f.parentSku;
      return true;
    }
    await zeebrooAlert(firstError(res, 'Could not save the variants.'), { title: t('Variants not saved'), tone: 'warning' });
    return false;
  }

  // ══════════════════════════════════════════════════════════════════════════
  //  POS: variant picker
  // ══════════════════════════════════════════════════════════════════════════
  let pickOpen = false;

  /**
   * Opens the picker for a main product and resolves with the chosen variant
   * card (a normal product card) or null. opts.money formats a price.
   */
  function pickVariant(parent, opts = {}) {
    const money = opts.money || ((n) => (Number(n) || 0).toFixed(2));
    return new Promise(async (resolve) => {
      let cards = [];
      let query = '';
      let done = false;
      const dlg = overlay({
        id: 'lv-pick-modal',
        title: parent.name || t('Choose a variant'),
        icon: 'fa-swatchbook',
        narrow: true,
        onClose: (result) => { pickOpen = false; if (!done) { done = true; resolve(result || null); } },
      });
      pickOpen = true;
      dlg.body.innerHTML = `
        <input class="lv-input" id="lv-pick-search" placeholder="${esc(t('Filter variants or scan a variant barcode…'))}" autocomplete="off">
        <div id="lv-pick-list"><div class="lv-empty" style="margin-top:12px"><i class="fa-solid fa-spinner fa-spin"></i> ${esc(t('Loading variants…'))}</div></div>`;
      const search = dlg.body.querySelector('#lv-pick-search');
      setTimeout(() => search.focus(), 30);

      const isOut = (c) => (parseFloat(c.stock_quantity) || 0) <= 0;
      const visible = () => {
        const words = query.toLowerCase().split(/\s+/).filter(Boolean);
        return cards.filter((c) => {
          const hay = [c.variant_label, c.name, c.sku, ...(c.layers || []).map((l) => l.batch_sku)].filter(Boolean).join(' ').toLowerCase();
          return words.every((w) => hay.includes(w));
        });
      };
      const finish = (card) => { done = true; resolve(card); dlg.close(card); };

      const render = () => {
        const list = dlg.body.querySelector('#lv-pick-list');
        if (!list) return;
        if (!cards.length) { list.innerHTML = `<div class="lv-empty" style="margin-top:12px">${esc(t('This product has no active variants yet. Add them on the Products page.'))}</div>`; return; }
        const shown = visible();
        if (!shown.length) { list.innerHTML = `<div class="lv-empty" style="margin-top:12px">${esc(t('No variant matches.'))}</div>`; return; }
        list.innerHTML = `<div class="lv-pick-grid">${shown.map((c) => {
          const price = c.discounted_sell_price ?? c.unit_sell_price ?? 0;
          const orig = c.discounted_sell_price != null ? c.unit_sell_price : null;
          const out = isOut(c);
          return `<button type="button" class="lv-pick-item${out ? ' out' : ''}" data-id="${c.id}" ${out ? 'disabled' : ''}>
            <span class="lv-pick-label">${esc(c.variant_label || c.name)}</span>
            <span class="lv-pick-meta">${esc(c.sku || '')}${c.sku ? ' · ' : ''}${esc(out ? t('Out of stock') : t('{n} in stock', { n: qtyText(c.stock_quantity) }))}</span>
            <span class="lv-pick-price">${orig != null ? `<s style="opacity:.6;font-weight:500">${esc(money(orig))}</s> ` : ''}${esc(money(price))}</span>
          </button>`;
        }).join('')}</div>`;
        list.querySelectorAll('.lv-pick-item:not(.out)').forEach((b) => b.addEventListener('click', () => {
          const card = cards.find((c) => c.id === Number(b.dataset.id));
          if (card) finish(card);
        }));
      };

      search.addEventListener('input', () => { query = search.value; render(); });
      search.addEventListener('keydown', (e) => {
        if (e.key !== 'Enter') return;
        e.preventDefault();
        const q = search.value.trim().toLowerCase();
        // Exact SKU / batch barcode first, else the first in-stock match
        const exact = cards.find((c) => String(c.sku || '').toLowerCase() === q
          || (c.layers || []).some((l) => String(l.batch_sku || '').toLowerCase() === q));
        if (exact && isOut(exact)) { toast(t('{name} is out of stock', { name: exact.variant_label || exact.name }), 'error'); return; }
        const chosen = exact || visible().find((c) => !isOut(c));
        if (chosen) finish(chosen);
      });

      const res = await API.productVariantCards(parent.id);
      if (done) return; // closed meanwhile
      if (res.status !== 200) {
        dlg.body.querySelector('#lv-pick-list').innerHTML = `<div class="lv-empty" style="margin-top:12px">${esc(firstError(res, 'Could not load the variants.'))}</div>`;
        return;
      }
      const data = res.body?.data;
      cards = (Array.isArray(data) ? data : (data?.products || []))
        .sort((a, b) => String(a.variant_label || a.name).localeCompare(String(b.variant_label || b.name), undefined, { numeric: true }));
      render();
    });
  }

  // ══════════════════════════════════════════════════════════════════════════
  //  List helpers (Products page rows, POS cards)
  // ══════════════════════════════════════════════════════════════════════════
  /** "500.00" or "500.00 - 750.00" for a main product, using the page's money(). */
  function priceRangeText(p, money) {
    const fmt = money || fixed;
    const min = num(p.price_min);
    const max = num(p.price_max);
    if (min === null && max === null) return fmt(p.unit_sell_price ?? 0);
    if (min === null || max === null || Math.abs(min - max) < 0.005) return fmt(min ?? max);
    return `${fmt(min)} - ${fmt(max)}`;
  }

  function badgeHtml(p) {
    if (!p.has_variants) return '';
    const n = Number(p.variant_count) || 0;
    return `<span class="lv-badge" title="${esc(t('Stock and price of all its variants'))}"><i class="fa-solid fa-swatchbook"></i> ${esc(t(n === 1 ? '{n} variant' : '{n} variants', { n }))}</span>`;
  }

  // Products page "Variants" button: when the setting is off, say where to turn it on.
  async function onManageClick() {
    if (await loadEnabled(true)) { openManager(); return; }
    const go = await zeebrooConfirm(
      t('To sell products in options like color or size, turn on Product variants in Settings - General. You can still prepare attributes now.'),
      { title: t('Product variants are turned off'), okText: t('Prepare attributes'), cancelText: t('Not now') },
    );
    if (go) openManager();
  }

  window.Variants = {
    loadEnabled,
    openManager,
    onManageClick,
    onProductModalOpen,
    formActive,
    formProblem,
    formMinPrice,
    saveForm,
    pickVariant,
    isPickerOpen: () => pickOpen,
    priceRangeText,
    badgeHtml,
  };
})();
