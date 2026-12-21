/*
 * Product variants (desktop app).
 *
 *  - Variant attribute library: Inventory ribbon "Variants" button, or the
 *    "Manage" link in the product form (Color -> Red, Blue / Size -> S, M, L).
 *  - Product form: "Product Variants" switch on the Advanced tab, which shows the Pricing & Stock tab variants section with
 *    a grid of combinations (SKU, cost, selling, wholesale, opening stock, image).
 *  - POS: clicking / scanning a main product opens a picker for its variants.
 *  - Inventory list: variant count badge and price range on the main product row.
 *
 * Server: /product-attributes and /online/products/{id}/variants
 * (Modules/Pos/routes/api.php). Every variant is a normal product on the
 * server, so the cart, checkout, returns and stock code are unchanged.
 *
 * Uses globals from app.js / api.js: API, $, $$, escHtml, toast, appConfirm,
 * openImgPicker, _prod.
 */
(function () {
  'use strict';

  const MAX_ATTRIBUTES = 5;
  const MAX_VARIANTS = 500;

  const V = {
    enabled: null,       // business setting, null = not loaded yet
    attributes: [],      // [{id, name, code, in_use, values: [{id, name, code, in_use}]}]
    form: null,          // product form state, see resetForm()
  };

  // ── Small helpers ─────────────────────────────────────────────────────────
  const esc = s => (typeof escHtml === 'function' ? escHtml(s) : String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c])));
  const num = v => (v === '' || v === null || v === undefined || isNaN(parseFloat(v))) ? null : parseFloat(v);
  const money = v => (v === null || v === undefined || isNaN(parseFloat(v))) ? '' : parseFloat(v).toFixed(2);

  function firstError(res, fallback) {
    const errors = res?.body?.errors;
    const first = errors ? Object.values(errors)[0] : null;
    return (Array.isArray(first) ? first[0] : first) || res?.body?.message || fallback;
  }

  /** Same rule as ProductAttributeService::generateCode() on the server. */
  function generateCode(name, taken = []) {
    const ascii = String(name || '').normalize('NFKD').replace(/[̀-ͯ]/g, '').toUpperCase();
    const words = ascii.split(/[^A-Z0-9]+/).filter(Boolean);
    const compact = words.join('');
    let base;
    if (!compact) base = 'V';
    else if (compact.length <= 3) base = compact;
    else if (words.length > 1) base = words.map(w => (/^\d+$/.test(w) ? w : w[0])).join('');
    else base = compact.slice(0, 3);
    base = base.slice(0, 8);
    const used = new Set(taken.map(t => String(t).toUpperCase()));
    let code = base;
    for (let n = 2; used.has(code) && n < 1000; n++) code = base + n;
    return code;
  }

  // ── Styles ────────────────────────────────────────────────────────────────
  const css = `
  .var-section { border:1px solid var(--border); border-radius:10px; padding:12px 14px; margin:14px 0; background:var(--surface); }
  .var-section-hdr { display:flex; align-items:center; gap:10px; }
  .var-section-hdr label { display:flex; align-items:center; gap:8px; font-weight:700; font-size:13px; cursor:pointer; margin:0; }
  .var-section-hdr input[type=checkbox] { width:16px; height:16px; accent-color:var(--accent); cursor:pointer; }
  .var-section-hint { color:var(--text-muted); font-size:12px; margin-top:4px; }
  .var-link { margin-left:auto; background:none; border:none; color:var(--accent); font-size:12px; font-weight:600; cursor:pointer; display:flex; align-items:center; gap:5px; padding:4px 6px; }
  .var-link:hover { text-decoration:underline; }
  .var-body { margin-top:12px; display:flex; flex-direction:column; gap:12px; }
  .var-label { font-size:11px; font-weight:700; letter-spacing:.04em; text-transform:uppercase; color:var(--text-muted); margin-bottom:6px; }
  .var-chips { display:flex; flex-wrap:wrap; gap:6px; }
  .var-chip { border:1.5px solid var(--border); background:var(--surface); color:var(--text); border-radius:999px; padding:4px 11px; font-size:12px; cursor:pointer; display:inline-flex; align-items:center; gap:5px; user-select:none; }
  .var-chip:hover { border-color:var(--accent); }
  .var-chip.on { border-color:var(--accent); background:var(--accent); color:#fff; }
  .var-chip.locked { cursor:default; opacity:.85; }
  .var-chip small { opacity:.7; font-size:10px; }
  .var-attr-block { border-top:1px dashed var(--border); padding-top:10px; }
  .var-attr-block-title { font-size:12px; font-weight:700; margin-bottom:6px; display:flex; gap:6px; align-items:center; }
  .var-empty { color:var(--text-muted); font-size:12px; padding:10px; text-align:center; border:1px dashed var(--border); border-radius:8px; }
  .var-grid-wrap { overflow:auto; max-height:46vh; border:1px solid var(--border); border-radius:8px; }
  .var-grid { width:100%; border-collapse:collapse; font-size:12px; }
  .var-grid th { position:sticky; top:0; background:var(--bg); text-align:left; font-size:10.5px; text-transform:uppercase; letter-spacing:.04em; color:var(--text-muted); padding:7px 8px; z-index:1; white-space:nowrap; }
  .var-grid td { padding:5px 8px; border-top:1px solid var(--border-light, var(--border)); vertical-align:middle; }
  .var-grid tr.off td { opacity:.45; }
  .var-grid tr.off td.var-c-check { opacity:1; }
  .var-grid .var-skip { font-size:10px; color:var(--text-muted); font-weight:700; margin-left:4px; }
  .var-grid input.po-field-input { padding:5px 7px; font-size:12px; height:auto; min-width:0; width:100%; }
  .var-grid .var-c-check { width:28px; }
  .var-grid .var-c-label { font-weight:600; white-space:nowrap; }
  .var-grid .var-c-sku { min-width:150px; }
  .var-grid .var-c-num { width:92px; }
  .var-grid .var-c-img { width:44px; }
  .var-grid .var-new { font-size:10px; color:var(--accent); font-weight:700; margin-left:4px; }
  .var-img-btn { width:32px; height:32px; border-radius:6px; border:1px dashed var(--border); background:var(--surface); display:flex; align-items:center; justify-content:center; cursor:pointer; overflow:hidden; padding:0; color:var(--text-muted); }
  .var-img-btn img { width:100%; height:100%; object-fit:cover; }
  .var-bulk { display:flex; flex-wrap:wrap; gap:8px; align-items:flex-end; }
  .var-bulk .po-field { margin:0; }
  .var-bulk input.po-field-input { width:110px; padding:6px 8px; font-size:12px; }
  .var-count { font-size:12px; color:var(--text-muted); }

  /* Product form - step layout */
  .var-body { gap:0; }
  .var-step { padding:14px 0; border-top:1px solid var(--border-light, var(--border)); }
  .var-step:first-child { border-top:none; padding-top:4px; }
  .var-step-hdr { display:flex; align-items:center; gap:8px; font-size:13px; font-weight:700; margin-bottom:10px; flex-wrap:wrap; }
  .var-step-num { width:22px; height:22px; border-radius:50%; background:var(--accent); color:#fff; font-size:11px; font-weight:700; display:inline-flex; align-items:center; justify-content:center; flex-shrink:0; }
  .var-step-sub { font-weight:500; color:var(--text-muted); font-size:12px; display:inline-flex; align-items:center; gap:5px; }
  .var-step-right { margin-left:auto; display:flex; gap:12px; align-items:center; font-size:12px; color:var(--text-muted); font-weight:500; }
  .var-attr-row { display:flex; gap:14px; align-items:flex-start; padding:8px 0; }
  .var-attr-row + .var-attr-row { border-top:1px dashed var(--border); }
  .var-attr-name { width:120px; flex-shrink:0; padding-top:4px; }
  .var-attr-name b { display:block; font-size:12.5px; }
  .var-attr-name span { font-size:11px; color:var(--text-muted); }
  .var-attr-name .var-link { margin:2px 0 0; padding:0; font-size:11.5px; }
  .var-attr-acts { display:flex; align-items:center; gap:6px; flex-shrink:0; padding-top:2px; }
  .var-mini { display:inline-flex; align-items:center; gap:5px; height:28px; padding:0 10px; border-radius:7px; border:1px solid var(--border); background:var(--surface); color:var(--text-muted); font-size:11.5px; font-weight:600; cursor:pointer; white-space:nowrap; transition:background .12s, color .12s, border-color .12s; }
  .var-mini i { font-size:11px; }
  .var-mini:hover { border-color:var(--accent); color:var(--accent); background:color-mix(in srgb, var(--accent) 8%, transparent); }
  .var-mini:disabled { opacity:.4; cursor:default; pointer-events:none; }
  .var-mini.icon { width:28px; padding:0; justify-content:center; }
  .var-mini.danger:hover { border-color:var(--danger, #dc2626); color:var(--danger, #dc2626); background:color-mix(in srgb, var(--danger, #dc2626) 8%, transparent); }
  .var-mini-sep { width:1px; height:18px; background:var(--border); margin:0 2px; }
  .var-attr-row .var-chips { flex:1; }
  .var-chip.locked.on { opacity:1; }
  .var-chip .fa-lock { font-size:9px; opacity:.8; }
  .var-quick { background:var(--bg); border:1px solid var(--border); border-radius:8px; padding:10px 12px; margin-bottom:10px; }
  .var-quick-title { font-size:12px; font-weight:600; margin-bottom:8px; display:flex; align-items:center; gap:6px; }
  .var-quick-title span { font-weight:500; color:var(--text-muted); }
  .var-grid .var-c-num input { text-align:right; }
  .var-grid .var-c-sku { min-width:170px; width:30%; }
  .var-grid .var-c-num { width:100px; }
  .var-grid th.var-c-act, .var-grid td.var-c-act { width:60px; text-align:center; }
  .var-grid th.var-c-act input { vertical-align:middle; margin:0 0 0 4px; accent-color:var(--accent); }
  .var-grid tr.var-group td { background:var(--bg); font-weight:700; font-size:12px; padding:6px 10px; border-top:1px solid var(--border); }
  .var-grid tr.var-group td span { font-weight:500; color:var(--text-muted); margin-left:6px; font-size:11px; }
  .var-grid .var-group-in { display:flex; align-items:center; gap:8px; }
  .var-grid .var-group-in span { margin-left:0; }
  .var-grid .var-group-in em { font-style:normal; font-weight:500; font-size:11px; color:var(--accent); }
  .var-grid .var-group-img { width:28px; height:28px; flex:none; }
  .var-grid tr[data-key]:hover td { background:rgba(0,0,0,.02); }
  .var-grid .var-c-label { padding-left:12px; }
  .var-stock { display:inline-block; padding:2px 9px; border-radius:999px; background:var(--bg); border:1px solid var(--border); font-size:11px; color:var(--text-muted); white-space:nowrap; }
  .var-stock.zero { color:#b45309; border-color:#fcd34d; background:#fffbeb; }
  .var-foot { display:flex; gap:6px; align-items:flex-start; color:var(--text-muted); font-size:11.5px; margin-top:8px; }
  .var-error { color:#dc2626; font-size:12px; font-weight:600; }

  #var-attr-modal, #var-pick-modal { z-index:3000; }
  .var-modal-shell { width:min(760px, 94vw); max-height:86vh; }
  .var-modal-body { padding:16px; overflow:auto; display:flex; flex-direction:column; gap:12px; }
  .var-pane-view { flex:1; display:flex; flex-direction:column; overflow:hidden; }
  .var-item-code { color:var(--text-muted); font-size:10.5px; font-weight:600; margin-left:4px; }
  .var-dv-values { flex:1; overflow:auto; padding:4px 20px 16px; }
  .var-dv-values .cm-dv-field-label { margin:6px 0 8px; }
  .var-val-table { width:100%; border-collapse:collapse; font-size:13px; }
  .var-val-table th { text-align:left; font-size:10px; font-weight:700; text-transform:uppercase; letter-spacing:.05em; color:var(--text-muted); padding:6px 8px; border-bottom:1px solid var(--border); }
  .var-val-table td { padding:8px; border-bottom:1px solid var(--border-light, var(--border)); }
  .var-val-table td.code { font-family:ui-monospace, Consolas, monospace; font-size:12px; color:var(--text-muted); }
  .var-notice { margin:0 20px; padding:10px 12px; border:1px dashed var(--border); border-radius:8px; font-size:12px; color:var(--text-muted); max-width:420px; text-align:center; }
  .var-form-section { margin-top:14px; }

  .var-badges { display:flex; flex-wrap:wrap; gap:6px; align-items:center; margin-top:4px; }
  .var-badge { display:inline-flex; align-items:center; gap:5px; font-size:11px; font-weight:600; padding:2px 9px; border-radius:999px; background:var(--surface2, var(--bg)); color:var(--text-muted); border:1px solid var(--border); }
  .var-badge.ok { background:#ecfdf5; color:#047857; border-color:#a7f3d0; }
  .var-badge.code { font-family:ui-monospace, Consolas, monospace; }
  .var-name-click { cursor:pointer; display:inline-flex; align-items:center; gap:8px; margin:0; }
  .var-name-pen { font-size:12px; color:var(--text-muted); opacity:0; transition:opacity .15s; }
  .var-name-click:hover .var-name-pen { opacity:1; }
  .var-rename { display:flex; gap:6px; align-items:center; max-width:420px; }
  .var-icon-btn.ok:hover { color:#047857; border-color:#047857; }

  .var-dv-values { padding:16px 20px; display:flex; flex-direction:column; gap:14px; }
  .var-add-box { border:1px solid var(--border); border-radius:12px; padding:12px 14px; background:var(--surface2, var(--bg)); }
  .var-add-row { display:flex; gap:8px; }
  .var-add-row .cm-input { flex:1; }
  .var-add-row .qap-btn-save { white-space:nowrap; }
  .var-add-preview { display:flex; flex-wrap:wrap; gap:6px; margin-top:8px; }
  .var-add-preview:empty { display:none; }
  .var-chip.dup { opacity:.6; text-decoration:line-through; }
  .var-values-head { display:flex; align-items:baseline; justify-content:space-between; gap:10px; flex-wrap:wrap; }

  .var-tiles { display:grid; grid-template-columns:repeat(auto-fill, minmax(170px, 1fr)); gap:8px; }
  .var-tile { position:relative; display:flex; align-items:center; border:1.5px solid var(--border); border-radius:10px; background:var(--surface); transition:border-color .15s, box-shadow .15s; }
  .var-tile:hover { border-color:var(--accent); box-shadow:0 2px 8px rgba(0,0,0,.06); }
  .var-tile.used { background:var(--surface2, var(--bg)); }
  .var-tile-main { flex:1; min-width:0; display:flex; flex-direction:column; align-items:flex-start; gap:2px; padding:9px 12px; background:none; border:none; cursor:pointer; text-align:left; color:var(--text); }
  .var-tile-name { font-weight:700; font-size:13px; max-width:100%; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
  .var-tile-code { font-family:ui-monospace, Consolas, monospace; font-size:11px; color:var(--text-muted); }
  .var-tile-x, .var-tile-lock { width:30px; height:30px; margin-right:6px; display:flex; align-items:center; justify-content:center; border-radius:7px; color:var(--text-muted); flex-shrink:0; }
  .var-tile-x { border:none; background:none; cursor:pointer; opacity:0; transition:opacity .15s; }
  .var-tile:hover .var-tile-x, .var-tile-x:focus { opacity:1; }
  .var-tile-x:hover { background:#fef2f2; color:#dc2626; }
  .var-tile-lock { font-size:11px; }
  .var-tile.editing { flex-direction:column; align-items:stretch; gap:6px; padding:8px; border-color:var(--accent); box-shadow:0 0 0 3px var(--accent-light); }
  .var-tile.editing .cm-input { padding:6px 8px; font-size:12px; }
  .var-tile-actions { display:flex; gap:6px; justify-content:flex-end; }

  .var-tile-uses { font-family:inherit; color:var(--accent); font-weight:600; }
  .var-usage { display:flex; flex-direction:column; gap:10px; }
  .var-usage .var-chip small { opacity:.8; }
  .var-use-list { display:flex; flex-direction:column; }
  .var-use-row { display:flex; align-items:center; gap:12px; padding:9px 8px; border-radius:8px; }
  .var-use-row + .var-use-row { border-top:1px solid var(--border-light, var(--border)); border-radius:0; }
  .var-use-row.clickable { cursor:pointer; }
  .var-use-row.clickable:hover { background:var(--surface2, var(--bg)); border-radius:8px; }
  .var-use-row.clickable:hover + .var-use-row { border-top-color:transparent; }
  .var-use-img { width:32px; height:32px; border-radius:6px; background:var(--bg); display:flex; align-items:center; justify-content:center; overflow:hidden; color:var(--text-muted); font-size:12px; flex-shrink:0; }
  .var-use-img img { width:100%; height:100%; object-fit:cover; }
  .var-use-main { flex:1; min-width:0; display:flex; flex-direction:column; gap:2px; }
  .var-use-name { font-weight:600; font-size:13px; display:flex; align-items:baseline; gap:8px; min-width:0; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
  .var-use-sku { font-family:ui-monospace, Consolas, monospace; font-size:11px; font-weight:400; color:var(--text-muted); }
  .var-use-sub { font-size:12px; color:var(--text-muted); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
  .var-use-sub b { font-weight:500; color:var(--text); }
  .var-use-sub .sep { margin:0 6px; opacity:.5; }
  .var-use-meta { display:flex; flex-direction:column; align-items:flex-end; gap:2px; font-size:12px; white-space:nowrap; }
  .var-use-meta .stock { font-weight:600; font-variant-numeric:tabular-nums; }
  .var-use-meta .muted { color:var(--text-muted); font-size:11px; }
  .var-use-meta .warn { color:#b45309; font-size:11px; }
  .var-use-go { color:var(--text-muted); font-size:10px; opacity:.6; }
  .var-use-row.clickable:hover .var-use-go { opacity:1; }

  .var-tip { display:flex; gap:10px; align-items:flex-start; font-size:12px; color:var(--text-muted); background:var(--accent-light); border-radius:10px; padding:10px 12px; }
  .var-tip > i { color:var(--accent); margin-top:2px; }
  .var-tip code { font-family:ui-monospace, Consolas, monospace; color:var(--text); font-weight:600; }

  .var-sub-title { font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:.05em; color:var(--text-muted); }
  .var-presets { display:grid; grid-template-columns:repeat(auto-fill, minmax(190px, 1fr)); gap:8px; width:100%; max-width:640px; margin-top:6px; }
  .var-preset { display:flex; align-items:center; gap:10px; padding:10px 12px; border:1.5px solid var(--border); border-radius:10px; background:var(--surface); cursor:pointer; text-align:left; color:var(--text); transition:border-color .15s, box-shadow .15s; }
  .var-preset:hover { border-color:var(--accent); box-shadow:0 0 0 3px var(--accent-light); }
  .var-preset:disabled { opacity:.6; cursor:wait; }
  .var-preset-icon { width:32px; height:32px; border-radius:8px; background:var(--accent-light); color:var(--accent); display:flex; align-items:center; justify-content:center; flex-shrink:0; }
  .var-preset-text { display:flex; flex-direction:column; min-width:0; }
  .var-preset-text b { font-size:13px; }
  .var-preset-text small { font-size:11px; color:var(--text-muted); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }

  .var-welcome { flex:1; overflow:auto; display:flex; flex-direction:column; align-items:center; gap:12px; padding:30px 24px; text-align:center; }
  .var-welcome-icon { width:64px; height:64px; border-radius:18px; background:var(--accent-light); color:var(--accent); display:flex; align-items:center; justify-content:center; font-size:28px; }
  .var-welcome h3 { margin:0; font-size:17px; }
  .var-welcome p { margin:0; max-width:520px; font-size:13px; color:var(--text-muted); line-height:1.55; }
  .var-steps { display:flex; flex-direction:column; gap:6px; text-align:left; font-size:12.5px; margin:4px 0 8px; }
  .var-steps span { display:inline-flex; width:20px; height:20px; border-radius:50%; background:var(--accent); color:#fff; font-size:11px; font-weight:700; align-items:center; justify-content:center; margin-right:8px; }
  .cm-btn-delete:disabled { opacity:.45; cursor:not-allowed; }
  .var-icon-btn { border:1px solid var(--border); background:var(--surface); color:var(--text-muted); border-radius:7px; width:30px; height:30px; cursor:pointer; display:flex; align-items:center; justify-content:center; }
  .var-icon-btn:hover { color:var(--accent); border-color:var(--accent); }
  .var-icon-btn.danger:hover { color:#dc2626; border-color:#dc2626; }
  .var-edit-row { display:grid; grid-template-columns:1fr 140px 34px; gap:8px; align-items:center; }
  .var-edit-row .po-field-input, .var-edit-row .cm-input { padding:7px 9px; }
  .var-lock { color:var(--text-muted); font-size:11px; display:flex; align-items:center; gap:4px; }

  .var-pick-grid { display:grid; grid-template-columns:repeat(auto-fill, minmax(150px, 1fr)); gap:8px; }
  .var-pick-item { border:1.5px solid var(--border); border-radius:10px; padding:10px; cursor:pointer; background:var(--surface); text-align:left; display:flex; flex-direction:column; gap:3px; color:var(--text); }
  .var-pick-item:hover, .var-pick-item.sel { border-color:var(--accent); box-shadow:0 0 0 2px var(--accent-light); }
  .var-pick-item.out { opacity:.45; cursor:not-allowed; }
  .var-pick-label { font-weight:700; font-size:13px; }
  .var-pick-meta { font-size:11px; color:var(--text-muted); }
  .var-pick-price { font-weight:700; color:var(--accent); font-size:13px; }
  .var-pick-item .p-loyalty-tag { font-size:10.5px; }

  /* Loyalty prices per variant modal */
  .var-loy-shell { width:min(820px, 94vw); display:flex; flex-direction:column; }
  .var-loy-hint { font-size:12px; color:var(--text-muted); }
  .var-loy-grid-wrap { max-height:52vh; overflow:auto; }
  .var-loy-ref { color:var(--text-muted); font-variant-numeric:tabular-nums; }
  .var-loy-foot { display:flex; justify-content:flex-end; padding:12px 16px; border-top:1px solid var(--border); }
  .prod-loyalty-variant-row { display:flex; align-items:center; gap:12px; flex-wrap:wrap; }
  .prod-loyalty-variant-row span { font-size:12px; color:var(--text-muted); }
  .var-pick-filter { display:flex; flex-direction:column; gap:8px; }

  .p-variant-tag { color:var(--accent); font-weight:600; }
  .var-inv-badge { display:inline-flex; align-items:center; gap:4px; margin-left:8px; font-size:10.5px; font-weight:700; color:var(--accent); background:var(--accent-light); border-radius:999px; padding:1px 8px; vertical-align:middle; }
  `;
  const styleEl = document.createElement('style');
  styleEl.id = 'variants-css';
  styleEl.textContent = css;
  document.head.appendChild(styleEl);

  // ── Setting ───────────────────────────────────────────────────────────────
  async function loadEnabled(force = false) {
    if (V.enabled !== null && !force) return V.enabled;
    try {
      const r = await API.settingsGet();
      if (r.status === 200) V.enabled = !!(r.body?.data ?? r.body)?.product_variants_enabled;
    } catch (_) { /* keep previous value */ }
    applyUi();
    return !!V.enabled;
  }

  /** Hide the product form "Product Variants" switch when the setting is off. */
  function applyUi() {
    if (!V.enabled) {
      const card = document.getElementById('prod-adv-variants-card');
      const toggle = document.getElementById('prod-f-has-variants');
      // Keep the switch visible on a product that already has variants
      if (card && !V.form?.on) card.style.display = 'none';
      if (toggle && !V.form?.on) toggle.checked = false;
    }
  }

  function setEnabled(on) {
    V.enabled = !!on;
    applyUi();
  }

  /** Re-read the setting from the server (startup / branch switch). */
  function refreshEnabled() {
    return loadEnabled(true);
  }

  async function loadAttributes() {
    const r = await API.productAttributes();
    if (r.status === 200) V.attributes = r.body?.data || [];
    return r.status === 200;
  }

  // ══════════════════════════════════════════════════════════════════════════
  //  Attribute library modal
  // ══════════════════════════════════════════════════════════════════════════
  // Same master / detail layout as the Units modal (cm-* classes in ribbon.css).
  // mgr = { q, selectedId, editing: null | {id, name, code, codeTouched, values:[{id,name,code,codeTouched,in_use}]}, onClose, error }
  let mgr = null;

  function ensureManagerDom() {
    if (document.getElementById('var-attr-modal')) return;
    const el = document.createElement('div');
    el.id = 'var-attr-modal';
    el.className = 'modal-overlay';
    el.style.display = 'none';
    el.innerHTML = `
      <div class="cm-shell">
        <div class="cm-header">
          <i class="fa fa-swatchbook" style="color:var(--accent)"></i>
          <span>Product Variants</span>
          <button class="cm-new-btn" id="var-attr-new" type="button"><i class="fa fa-plus"></i> New Attribute</button>
          <button class="psm-close" id="var-attr-close" type="button"><i class="fa fa-xmark"></i></button>
        </div>
        <div class="cm-body">
          <div class="cm-list-pane">
            <div class="cm-search-wrap">
              <i class="fa fa-magnifying-glass cm-search-icon"></i>
              <input type="text" id="var-attr-search" class="cm-search-input" placeholder="Search attributes..." autocomplete="off">
            </div>
            <div id="var-attr-list" class="cm-list"></div>
            <div id="var-attr-count" class="cm-pagination"></div>
          </div>
          <div class="cm-detail-pane" id="var-attr-pane"></div>
        </div>
      </div>`;
    document.body.appendChild(el);
    el.querySelector('#var-attr-close').addEventListener('click', closeManager);
    el.addEventListener('mousedown', e => { if (e.target === el) closeManager(); });
    el.querySelector('#var-attr-new').addEventListener('click', startNewAttribute);
    el.addEventListener('keydown', e => {
      if (e.key !== 'Escape' || !mgr) return;
      e.preventDefault();
      if (mgr.editValueId || mgr.renaming) { mgr.editValueId = null; mgr.renaming = false; renderAttrPane(); return; }
      if (mgr.editing) { mgr.editing = null; mgr.error = ''; renderManager(); return; }
      closeManager();
    });
    el.querySelector('#var-attr-search').addEventListener('input', e => {
      if (!mgr) return;
      mgr.q = e.target.value;
      renderAttrList();
    });
  }

  async function openManager(onClose) {
    ensureManagerDom();
    mgr = { q: '', selectedId: null, editing: null, renaming: false, editValueId: null, onClose: onClose || null, error: '' };
    document.getElementById('var-attr-modal').style.display = 'flex';
    const search = document.getElementById('var-attr-search');
    search.value = '';
    document.getElementById('var-attr-list').innerHTML = '<div class="cm-list-empty"><i class="fa fa-spinner fa-spin"></i></div>';
    document.getElementById('var-attr-count').innerHTML = '';
    document.getElementById('var-attr-pane').innerHTML = '';
    requestAnimationFrame(() => search.focus());
    await loadEnabled(true);
    if (!(await loadAttributes())) {
      document.getElementById('var-attr-list').innerHTML = '<div class="cm-list-empty"><i class="fa fa-triangle-exclamation"></i> Failed to load</div>';
      document.getElementById('var-attr-pane').innerHTML = `
        <div class="cm-detail-empty"><i class="fa fa-swatchbook"></i>
          <span>Could not load variant attributes. Check the connection and try again.</span></div>`;
      return;
    }
    renderManager();
  }

  function closeManager() {
    const el = document.getElementById('var-attr-modal');
    if (el) el.style.display = 'none';
    const cb = mgr?.onClose;
    mgr = null;
    if (cb) cb();
  }

  function renderManager() {
    if (!mgr) return;
    if (mgr.selectedId && !V.attributes.some(a => a.id === mgr.selectedId)) mgr.selectedId = null;
    renderAttrList();
    renderAttrPane();
  }

  function filteredAttributes() {
    const words = (mgr?.q || '').toLowerCase().split(/\s+/).filter(Boolean);
    if (!words.length) return V.attributes;
    return V.attributes.filter(a => {
      const hay = [a.name, a.code, ...(a.values || []).flatMap(v => [v.name, v.code])].join(' ').toLowerCase();
      return words.every(w => hay.includes(w));
    });
  }

  const valuesText = n => `${n} value${n === 1 ? '' : 's'}`;
  const variantsText = n => `${n} variant${n === 1 ? '' : 's'}`;
  const qtyText = q => String(Math.round((Number(q) || 0) * 1000) / 1000);

  // ── "Products using this attribute" section of the detail pane ─────────────
  // mgr.usage = { [attributeId]: { loading, failed, rows } }, mgr.usageValueId = value filter
  async function loadUsage(a) {
    mgr.usage = mgr.usage || {};
    mgr.usage[a.id] = { loading: true, failed: false, rows: [] };
    const res = await API.productAttributeProducts(a.id);
    if (!mgr) return;
    mgr.usage[a.id] = {
      loading: false,
      failed: res.status !== 200,
      offline: !!res.offline,
      rows: res.status === 200 ? (res.body?.data || []) : [],
    };
    const current = V.attributes.find(x => x.id === a.id);
    if (current && mgr.selectedId === a.id && !mgr.editing) renderUsage(current);
  }

  function renderUsage(a) {
    const box = document.getElementById('var-usage');
    if (!mgr || !box) return;

    if (!a.in_use) {
      box.innerHTML = `
        <div class="var-values-head"><span class="cm-dv-field-label" style="margin:0">Products using ${esc(a.name)}</span></div>
        <div class="var-empty">No product uses this attribute yet. Open a product and turn on <b>Product Variants</b> in the Advanced tab to use it.</div>`;
      return;
    }

    const state = mgr.usage?.[a.id];
    if (!state) { loadUsage(a); }
    if (!state || state.loading) {
      box.innerHTML = `
        <div class="var-values-head"><span class="cm-dv-field-label" style="margin:0">Products using ${esc(a.name)}</span></div>
        <div class="var-empty"><i class="fa fa-spinner fa-spin"></i> Loading products...</div>`;
      return;
    }
    if (state.failed) {
      box.innerHTML = `
        <div class="var-values-head"><span class="cm-dv-field-label" style="margin:0">Products using ${esc(a.name)}</span></div>
        <div class="var-empty">${state.offline ? 'Products can only be listed while online.' : 'Could not load the products.'}
          <button class="var-link" type="button" id="var-usage-retry" style="display:inline-flex;margin:0 auto">Try again</button></div>`;
      box.querySelector('#var-usage-retry').addEventListener('click', () => { delete mgr.usage[a.id]; renderUsage(a); });
      return;
    }

    const values = a.values || [];
    const valueName = id => values.find(v => v.id === id)?.name || '-';
    const filterId = values.some(v => v.id === mgr.usageValueId && v.variant_count) ? mgr.usageValueId : null;
    const rows = state.rows
      .map(p => ({ ...p, shown: filterId ? p.variants.filter(v => v.value_id === filterId) : p.variants }))
      .filter(p => p.shown.length);
    const canOpen = !mgr.onClose && typeof openProductDetail === 'function';
    const usedValues = values.filter(v => v.variant_count);

    box.innerHTML = `
      <div class="var-values-head">
        <span class="cm-dv-field-label" style="margin:0">Products using ${esc(a.name)}</span>
        <span class="var-section-hint" style="margin:0">${state.rows.length} product${state.rows.length === 1 ? '' : 's'}</span>
      </div>
      ${usedValues.length > 1 ? `
        <div class="var-chips">
          <span class="var-chip${filterId ? '' : ' on'}" data-uf="">All</span>
          ${usedValues.map(v => `<span class="var-chip${filterId === v.id ? ' on' : ''}" data-uf="${v.id}">${esc(v.name)} <small>${v.variant_count}</small></span>`).join('')}
        </div>` : ''}
      ${rows.length ? `
        <div class="var-use-list">
          ${rows.map(p => {
            // Summarise by this attribute's values (e.g. "Red 5 - Blue 5") instead of listing every combination.
            const groups = [];
            p.shown.forEach(v => {
              let g = groups.find(x => x.id === v.value_id);
              if (!g) { g = { id: v.value_id, name: valueName(v.value_id), n: 0 }; groups.push(g); }
              g.n++;
            });
            groups.sort((x, y) => values.findIndex(v => v.id === x.id) - values.findIndex(v => v.id === y.id));
            const stock = p.shown.reduce((s, v) => s + (Number(v.stock_quantity) || 0), 0);
            const outCount = p.shown.filter(v => !(Number(v.stock_quantity) > 0)).length;
            const tip = p.shown.map(v => `${v.variant_label || valueName(v.value_id)}: ${qtyText(v.stock_quantity)}${v.is_active ? '' : ' (inactive)'}`).join('\n');
            return `
            <div class="var-use-row${canOpen ? ' clickable' : ''}" data-pid="${p.id}" data-pname="${esc(p.name)}" title="${esc(tip)}">
              <div class="var-use-img">${p.image_url ? `<img src="${esc(p.image_url)}" alt="">` : '<i class="fa fa-box"></i>'}</div>
              <div class="var-use-main">
                <div class="var-use-name">${esc(p.name)}${p.sku ? `<span class="var-use-sku">${esc(p.sku)}</span>` : ''}${p.is_active ? '' : '<span class="var-badge">Inactive</span>'}</div>
                <div class="var-use-sub">${groups.map(g => `<b>${esc(g.name)}</b> ${g.n}`).join('<span class="sep">·</span>')}</div>
              </div>
              <div class="var-use-meta">
                <span class="stock">${qtyText(stock)} in stock</span>
                ${outCount ? `<span class="warn">${outCount} out of stock</span>` : `<span class="muted">${filterId ? `${p.shown.length} of ` : ''}${variantsText(p.variant_count)}</span>`}
              </div>
              ${canOpen ? '<i class="fa fa-chevron-right var-use-go"></i>' : ''}
            </div>`;
          }).join('')}
        </div>` : '<div class="var-empty">No products found.</div>'}`;

    box.querySelectorAll('[data-uf]').forEach(c => c.addEventListener('click', () => {
      mgr.usageValueId = c.dataset.uf ? Number(c.dataset.uf) : null;
      renderUsage(a);
    }));
    if (canOpen) {
      box.querySelectorAll('.var-use-row').forEach(r => r.addEventListener('click', () => {
        const id = Number(r.dataset.pid);
        const name = r.dataset.pname;
        closeManager();
        openProductDetail(id, name);
      }));
    }
  }

  function renderAttrList() {
    const list = document.getElementById('var-attr-list');
    if (!mgr || !list) return;
    const total = V.attributes.length;
    document.getElementById('var-attr-count').innerHTML = `<span>${total} attribute${total === 1 ? '' : 's'}</span>`;

    const items = filteredAttributes();
    if (!items.length) {
      list.innerHTML = `<div class="cm-list-empty"><i class="fa fa-swatchbook"></i><span>${mgr.q ? 'No results' : 'No attributes yet'}</span></div>`;
      return;
    }
    const activeId = mgr.editing ? mgr.editing.id : mgr.selectedId;
    list.innerHTML = items.map(a => `
      <div class="cm-item${a.id === activeId ? ' active' : ''}" data-id="${a.id}">
        <div class="cm-item-avatar">${esc((a.name || '?')[0].toUpperCase())}</div>
        <div class="cm-item-body">
          <div class="cm-item-name">${esc(a.name)}<span class="var-item-code">${esc(a.code)}</span></div>
          <div class="cm-item-sub">${valuesText((a.values || []).length)}${a.in_use ? ' - in use' : ''}</div>
        </div>
      </div>`).join('');
    list.querySelectorAll('.cm-item').forEach(el => el.addEventListener('click', () => {
      mgr.selectedId = Number(el.dataset.id);
      mgr.editing = null;
      mgr.renaming = false;
      mgr.editValueId = null;
      mgr.error = '';
      renderManager();
    }));
  }

  function renderAttrPane() {
    const pane = document.getElementById('var-attr-pane');
    if (!mgr || !pane) return;
    if (mgr.editing) { renderEditor(pane); return; }

    const a = V.attributes.find(x => x.id === mgr.selectedId);
    if (!a) { renderEmptyPane(pane); return; }
    renderDetail(pane, a);
  }

  // ── Starter sets (one click creates the attribute with its values) ─────────
  const PRESETS = [
    { name: 'Color', icon: 'fa-palette', values: ['Red', 'Blue', 'Black', 'White', 'Green'] },
    { name: 'Size', icon: 'fa-shirt', values: ['S', 'M', 'L', 'XL', 'XXL'] },
    { name: 'Gang', icon: 'fa-plug', values: ['1 Gang', '2 Gang', '3 Gang', '4 Gang'] },
    { name: 'Weight', icon: 'fa-weight-hanging', values: ['250g', '500g', '1kg'] },
    { name: 'Volume', icon: 'fa-bottle-water', values: ['250ml', '500ml', '1L'] },
    { name: 'Material', icon: 'fa-layer-group', values: ['Cotton', 'Polyester', 'Leather'] },
  ];
  const availablePresets = () => PRESETS.filter(p => !V.attributes.some(a => a.name.trim().toLowerCase() === p.name.toLowerCase()));

  function presetsHtml(limit = PRESETS.length) {
    const list = availablePresets().slice(0, limit);
    if (!list.length) return '';
    return `<div class="var-presets">${list.map(p => `
      <button type="button" class="var-preset" data-preset="${esc(p.name)}">
        <span class="var-preset-icon"><i class="fa ${p.icon}"></i></span>
        <span class="var-preset-text"><b>${esc(p.name)}</b><small>${esc(p.values.join(', '))}</small></span>
      </button>`).join('')}</div>`;
  }

  function wirePresets(root, onPick) {
    root.querySelectorAll('[data-preset]').forEach(b => b.addEventListener('click', () => {
      const p = PRESETS.find(x => x.name === b.dataset.preset);
      if (p) onPick(p, b);
    }));
  }

  async function createFromPreset(p, btn) {
    if (btn) btn.disabled = true;
    const res = await API.createProductAttribute({ name: p.name, code: null, values: p.values.map(name => ({ id: null, name, code: null })) });
    if (btn) btn.disabled = false;
    if (res.status !== 200 && res.status !== 201) {
      toast(firstError(res, res.offline ? 'Variants can only be changed while online.' : 'Could not add the attribute.'), 'error');
      return;
    }
    await loadAttributes();
    if (!mgr) return;
    mgr.selectedId = Number(res.body?.data?.id) || null;
    mgr.editing = null;
    renderManager();
    toast(`"${p.name}" added - change or add values any time`, 'success');
    if (V.form) renderFormBody();
  }

  function renderEmptyPane(pane) {
    const notice = V.enabled ? '' : `
      <div class="var-notice">
        <i class="fa fa-circle-info" style="color:var(--accent)"></i>
        Product variants are turned off. You can prepare attributes here, then turn on
        <b>Settings - General - Catalog - Product variants</b> to use them on products.
      </div>`;

    if (!V.attributes.length) {
      pane.innerHTML = `
        <div class="var-welcome">
          <div class="var-welcome-icon"><i class="fa fa-swatchbook"></i></div>
          <h3>Sell one product in different options</h3>
          <p>An attribute is a kind of option, like <b>Color</b> or <b>Size</b>. Its values (Red, Blue / S, M, L)
             are combined into variants, and each variant gets its own SKU, price and stock.</p>
          <div class="var-steps">
            <div><span>1</span> Add an attribute and its values here</div>
            <div><span>2</span> Open a product and turn on <b>Product Variants</b> in the Advanced tab</div>
            <div><span>3</span> Pick the values - every combination becomes a variant</div>
          </div>
          <div class="var-sub-title">Start with a ready-made set</div>
          ${presetsHtml()}
          <button class="po-btn-ghost" type="button" id="var-empty-new" style="margin-top:4px"><i class="fa fa-plus"></i> Create my own attribute</button>
          ${notice}
        </div>`;
      pane.querySelector('#var-empty-new').addEventListener('click', startNewAttribute);
      wirePresets(pane, createFromPreset);
      return;
    }

    pane.innerHTML = `
      <div class="cm-detail-empty">
        <i class="fa fa-swatchbook"></i>
        <span>Select an attribute on the left to see and change its values</span>
        ${availablePresets().length ? `<div class="var-sub-title" style="margin-top:10px">Or add a ready-made set</div>${presetsHtml(3)}` : ''}
        ${notice}
      </div>`;
    wirePresets(pane, createFromPreset);
  }

  function startNewAttribute() {
    if (!mgr) return;
    mgr.editing = { id: null, name: '', code: '', codeTouched: false, values: [], in_use: false };
    mgr.error = '';
    renderManager();
    setTimeout(() => document.getElementById('var-ed-name')?.focus(), 30);
  }

  /** Splits "Red, Blue; Green" or pasted lines into clean, unique names. */
  function splitNames(text) {
    const seen = new Set();
    return String(text || '').split(/[,;\n]+/).map(s => s.trim().replace(/\s+/g, ' ')).filter(s => {
      const k = s.toLowerCase();
      if (!s || seen.has(k)) return false;
      seen.add(k);
      return true;
    });
  }

  /** Saves the full value list of an attribute (server adds / updates / removes). */
  async function saveAttributeValues(a, values, extra = {}) {
    const res = await API.updateProductAttribute(a.id, {
      name: extra.name ?? a.name,
      code: a.code,
      values: values.map(v => ({ id: v.id || null, name: v.name, code: v.code || null })),
    });
    if (res.status !== 200) {
      toast(firstError(res, res.offline ? 'Variants can only be changed while online.' : 'Could not save the change.'), 'error');
      return false;
    }
    await loadAttributes();
    if (V.form) renderFormBody();
    return true;
  }

  function renderDetail(pane, a) {
    const values = a.values || [];
    const usedCount = values.filter(v => v.in_use).length;
    const editingValue = mgr.editValueId;
    const exampleCodes = values.slice(0, 1).map(v => v.code);
    const example = exampleCodes.length ? `TSHIRT-${exampleCodes[0]}` : `TSHIRT-${a.code}`;
    const status = a.in_use
      ? `<span class="var-badge ok"><i class="fa fa-circle-check"></i> Used by product variants</span>`
      : `<span class="var-badge"><i class="fa fa-circle-dot"></i> Ready to use</span>`;

    pane.innerHTML = `
      <div class="var-pane-view">
        <div class="cm-dv-header">
          <div class="cm-dv-avatar">${esc((a.name || '?')[0].toUpperCase())}</div>
          <div class="cm-dv-titles" style="flex:1;min-width:0">
            ${mgr.renaming ? `
              <div class="var-rename">
                <input id="var-rename-input" class="cm-input" maxlength="80" value="${esc(a.name)}">
                <button class="var-icon-btn ok" type="button" id="var-rename-save" title="Save (Enter)"><i class="fa fa-check"></i></button>
                <button class="var-icon-btn" type="button" id="var-rename-cancel" title="Cancel (Esc)"><i class="fa fa-xmark"></i></button>
              </div>` : `
              <h2 class="cm-dv-name var-name-click" id="var-rename-start" title="Click to rename">${esc(a.name)} <i class="fa fa-pen var-name-pen"></i></h2>`}
            <div class="var-badges">
              <span class="cm-dv-sales-badge">${valuesText(values.length)}</span>
              <span class="var-badge code" title="Attribute code">Code ${esc(a.code)}</span>
              ${status}
            </div>
          </div>
        </div>

        <div class="var-dv-values">
          <div class="var-add-box">
            <label class="cm-label" for="var-quick-add" style="margin:0 0 6px">Add values</label>
            <div class="var-add-row">
              <input id="var-quick-add" class="cm-input" maxlength="500" placeholder="Type a value and press Enter - add many at once with commas, e.g. Red, Blue, Green" autocomplete="off">
              <button class="qap-btn-save" type="button" id="var-quick-add-btn"><i class="fa fa-plus"></i> Add</button>
            </div>
            <div class="var-add-preview" id="var-add-preview"></div>
          </div>

          <div class="var-values-head">
            <span class="cm-dv-field-label" style="margin:0">Values</span>
            ${values.length ? `<span class="var-section-hint" style="margin:0">Click a value to rename it. ${usedCount ? `${usedCount} in use (locked code).` : ''}</span>` : ''}
          </div>
          ${values.length ? `
            <div class="var-tiles">
              ${values.map(v => v.id === editingValue ? `
                <div class="var-tile editing" data-vid="${v.id}">
                  <input class="cm-input" data-ve-name maxlength="80" value="${esc(v.name)}" placeholder="Name">
                  <input class="cm-input" data-ve-code maxlength="10" value="${esc(v.code)}" placeholder="Code" ${v.in_use ? 'disabled title="Used in variant SKUs - the code cannot change"' : ''}>
                  <div class="var-tile-actions">
                    <button class="var-icon-btn ok" type="button" data-ve-save title="Save (Enter)"><i class="fa fa-check"></i></button>
                    <button class="var-icon-btn" type="button" data-ve-cancel title="Cancel (Esc)"><i class="fa fa-xmark"></i></button>
                  </div>
                </div>` : `
                <div class="var-tile${v.in_use ? ' used' : ''}" data-vid="${v.id}">
                  <button type="button" class="var-tile-main" data-ve-start title="Click to rename">
                    <span class="var-tile-name">${esc(v.name)}</span>
                    <span class="var-tile-code">${esc(v.code)}${v.variant_count ? `<span class="var-tile-uses"> - ${variantsText(v.variant_count)}</span>` : ''}</span>
                  </button>
                  ${v.in_use
                    ? '<span class="var-tile-lock" title="Used by product variants - it cannot be removed"><i class="fa fa-lock"></i></span>'
                    : `<button class="var-tile-x" type="button" data-vdel-id="${v.id}" title="Remove ${esc(v.name)}"><i class="fa fa-xmark"></i></button>`}
                </div>`).join('')}
            </div>`
            : `<div class="var-empty" style="padding:22px">
                 <i class="fa fa-arrow-up" style="color:var(--accent)"></i>
                 No values yet. Type them in the box above, for example <b>Red, Blue, Black</b>.
               </div>`}

          <div class="var-tip">
            <i class="fa fa-lightbulb"></i>
            <div>Value codes become part of the variant SKU. A product with SKU <b>TSHIRT</b> gets variants like
            <code>${esc(example)}</code>. Codes are created from the name when you leave them empty.</div>
          </div>

          <div class="var-usage" id="var-usage"></div>
        </div>

        <div class="cm-dv-actions">
          <button class="cm-btn-edit" type="button" id="var-dv-edit"><i class="fa fa-sliders"></i> Edit codes &amp; details</button>
          <button class="cm-btn-delete" type="button" id="var-dv-delete" ${a.in_use ? 'disabled title="Used by product variants - it cannot be deleted"' : ''}>
            <i class="fa fa-trash"></i> Delete attribute
          </button>
        </div>
      </div>`;

    renderUsage(a);

    // Rename attribute
    pane.querySelector('#var-rename-start')?.addEventListener('click', () => {
      mgr.renaming = true; mgr.editValueId = null; renderAttrPane();
      const inp = document.getElementById('var-rename-input');
      inp?.focus(); inp?.select();
    });
    const renameInput = pane.querySelector('#var-rename-input');
    const doRename = async () => {
      const name = renameInput.value.trim().replace(/\s+/g, ' ');
      if (!name) { toast('Enter a name for the attribute.', 'error'); renameInput.focus(); return; }
      if (name === a.name) { mgr.renaming = false; renderAttrPane(); return; }
      if (await saveAttributeValues(a, values, { name })) {
        if (!mgr) return;
        mgr.renaming = false;
        renderManager();
        toast('Attribute renamed', 'success');
      }
    };
    if (renameInput) {
      renameInput.addEventListener('keydown', e => {
        if (e.key === 'Enter') { e.preventDefault(); doRename(); }
        if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); mgr.renaming = false; renderAttrPane(); }
      });
      pane.querySelector('#var-rename-save').addEventListener('click', doRename);
      pane.querySelector('#var-rename-cancel').addEventListener('click', () => { mgr.renaming = false; renderAttrPane(); });
    }

    // Quick add (comma separated)
    const addInput = pane.querySelector('#var-quick-add');
    const preview = pane.querySelector('#var-add-preview');
    const pending = () => {
      const existing = new Set(values.map(v => v.name.toLowerCase()));
      return splitNames(addInput.value).map(name => ({ name, dup: existing.has(name.toLowerCase()) }));
    };
    const updatePreview = () => {
      const list = pending();
      if (!list.length) { preview.innerHTML = ''; return; }
      const taken = values.map(v => v.code);
      preview.innerHTML = list.map(p => {
        if (p.dup) return `<span class="var-chip locked dup" title="Already in the list"><i class="fa fa-ban"></i> ${esc(p.name)}</span>`;
        const code = generateCode(p.name, taken);
        taken.push(code);
        return `<span class="var-chip on">${esc(p.name)} <small>${esc(code)}</small></span>`;
      }).join('');
    };
    const doAdd = async () => {
      const fresh = pending().filter(p => !p.dup);
      if (!fresh.length) {
        if (addInput.value.trim()) toast('Those values are already in the list.', 'error');
        addInput.focus();
        return;
      }
      const btn = pane.querySelector('#var-quick-add-btn');
      btn.disabled = true;
      const ok = await saveAttributeValues(a, [...values, ...fresh.map(p => ({ id: null, name: p.name, code: null }))]);
      btn.disabled = false;
      if (!ok || !mgr) return;
      renderManager();
      toast(fresh.length === 1 ? `"${fresh[0].name}" added` : `${fresh.length} values added`, 'success');
      setTimeout(() => document.getElementById('var-quick-add')?.focus(), 30);
    };
    addInput.addEventListener('input', updatePreview);
    addInput.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); doAdd(); } });
    pane.querySelector('#var-quick-add-btn').addEventListener('click', doAdd);

    // Value tiles: rename / remove
    pane.querySelectorAll('[data-ve-start]').forEach(b => b.addEventListener('click', () => {
      mgr.editValueId = Number(b.closest('[data-vid]').dataset.vid);
      mgr.renaming = false;
      renderAttrPane();
      const inp = pane.querySelector('.var-tile.editing [data-ve-name]');
      inp?.focus(); inp?.select();
    }));
    const tileEdit = pane.querySelector('.var-tile.editing');
    if (tileEdit) {
      const id = Number(tileEdit.dataset.vid);
      const nameEl = tileEdit.querySelector('[data-ve-name]');
      const codeEl = tileEdit.querySelector('[data-ve-code]');
      const cancel = () => { mgr.editValueId = null; renderAttrPane(); };
      const save = async () => {
        const name = nameEl.value.trim().replace(/\s+/g, ' ');
        const code = codeEl.value.trim().toUpperCase();
        if (!name) { toast('Enter a name for the value.', 'error'); nameEl.focus(); return; }
        if (values.some(v => v.id !== id && v.name.toLowerCase() === name.toLowerCase())) {
          toast(`"${name}" is already in the list.`, 'error'); nameEl.focus(); return;
        }
        const next = values.map(v => v.id === id ? { ...v, name, code: v.in_use ? v.code : (code || null) } : v);
        if (await saveAttributeValues(a, next)) {
          if (!mgr) return;
          mgr.editValueId = null;
          renderManager();
          toast('Value saved', 'success');
        }
      };
      [nameEl, codeEl].forEach(inp => inp.addEventListener('keydown', e => {
        if (e.key === 'Enter') { e.preventDefault(); save(); }
        if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); cancel(); }
      }));
      tileEdit.querySelector('[data-ve-save]').addEventListener('click', save);
      tileEdit.querySelector('[data-ve-cancel]').addEventListener('click', cancel);
    }
    pane.querySelectorAll('[data-vdel-id]').forEach(b => b.addEventListener('click', async () => {
      const id = Number(b.dataset.vdelId);
      const v = values.find(x => x.id === id);
      if (!v) return;
      b.disabled = true;
      if (await saveAttributeValues(a, values.filter(x => x.id !== id))) {
        if (!mgr) return;
        renderManager();
        toast(`"${v.name}" removed`, 'success');
      } else {
        b.disabled = false;
      }
    }));

    pane.querySelector('#var-dv-edit').addEventListener('click', () => {
      mgr.editing = {
        id: a.id, name: a.name, code: a.code, codeTouched: true, in_use: a.in_use,
        values: values.map(v => ({ id: v.id, name: v.name, code: v.code, codeTouched: true, in_use: v.in_use })),
      };
      mgr.error = '';
      mgr.renaming = false;
      mgr.editValueId = null;
      renderManager();
      setTimeout(() => document.getElementById('var-ed-name')?.focus(), 30);
    });
    pane.querySelector('#var-dv-delete').addEventListener('click', () => deleteAttribute(a.id));
  }

  function renderEditor(pane) {
    const ed = mgr.editing;
    const otherAttrCodes = V.attributes.filter(a => a.id !== ed.id).map(a => a.code);

    pane.innerHTML = `
      <div class="var-pane-view">
        <div class="cm-form-title">${ed.id ? 'Edit Attribute' : 'New Attribute'}</div>
        <div class="cm-form-body" id="var-ed-body">
          ${!ed.id && availablePresets().length ? `
            <div class="var-sub-title" style="margin:4px 0 0">Quick start - fill the form from a ready-made set</div>
            ${presetsHtml()}` : ''}
          <div style="display:grid;grid-template-columns:1fr 160px;gap:10px">
            <div>
              <label class="cm-label">Attribute name <span style="color:#ef4444">*</span></label>
              <input id="var-ed-name" class="cm-input" maxlength="80" placeholder="e.g. Color, Size, Gang" value="${esc(ed.name)}">
            </div>
            <div>
              <label class="cm-label">Code</label>
              <input id="var-ed-code" class="cm-input" maxlength="10" placeholder="auto" value="${esc(ed.code)}">
            </div>
          </div>
          <div class="var-form-section">
            <label class="cm-label">Values</label>
            <div class="var-section-hint" style="margin:2px 0 8px">The code of a value becomes part of the variant SKU (123-RED-M). Leave it empty to create it from the name. A code used by a variant is locked so printed barcodes keep working.</div>
            <div id="var-ed-values" style="display:flex;flex-direction:column;gap:6px"></div>
            <div class="var-edit-row" style="margin-top:8px">
              <input id="var-ed-new-name" class="cm-input" maxlength="500" placeholder="Add values, e.g. Red, Blue, Green (press Enter)">
              <input id="var-ed-new-code" class="cm-input" maxlength="10" placeholder="code (auto)">
              <button class="var-icon-btn" type="button" id="var-ed-add" title="Add value"><i class="fa fa-plus"></i></button>
            </div>
          </div>
          <div class="var-error" id="var-ed-error" style="margin-top:8px">${esc(mgr.error || '')}</div>
        </div>
        <div class="cm-form-actions">
          <button class="psm-btn-cancel" type="button" id="var-ed-back"><i class="fa fa-xmark"></i> Cancel</button>
          <button class="qap-btn-save" type="button" id="var-ed-save"><i class="fa fa-check"></i> Save</button>
        </div>
      </div>`;

    const body = pane.querySelector('#var-ed-body');
    const foot = pane.querySelector('.cm-form-actions');

    const nameEl = body.querySelector('#var-ed-name');
    const codeEl = body.querySelector('#var-ed-code');
    nameEl.addEventListener('input', () => {
      ed.name = nameEl.value;
      if (!ed.codeTouched || !ed.id) {
        if (!ed.codeTouched) { ed.code = nameEl.value.trim() ? generateCode(nameEl.value, otherAttrCodes) : ''; codeEl.value = ed.code; }
      }
    });
    codeEl.addEventListener('input', () => { ed.code = codeEl.value.toUpperCase(); ed.codeTouched = ed.code !== ''; });

    renderEditorValues();

    const newName = body.querySelector('#var-ed-new-name');
    const newCode = body.querySelector('#var-ed-new-code');
    // Quick start sets fill the form (name, code and values) - nothing is saved yet
    wirePresets(body, p => {
      ed.name = p.name;
      ed.code = generateCode(p.name, otherAttrCodes);
      ed.codeTouched = false;
      const taken = [];
      ed.values = p.values.map(name => { const code = generateCode(name, taken); taken.push(code); return { id: null, name, code, codeTouched: false, in_use: false }; });
      nameEl.value = ed.name;
      codeEl.value = ed.code;
      renderEditorValues();
      newName.focus();
    });

    const addValue = () => {
      const names = splitNames(newName.value);
      if (!names.length) return;
      const dups = [];
      const typed = names.length === 1 ? newCode.value.trim().toUpperCase() : '';
      for (const name of names) {
        if (ed.values.some(v => v.name.trim().toLowerCase() === name.toLowerCase())) { dups.push(name); continue; }
        const taken = ed.values.map(v => v.code);
        ed.values.push({ id: null, name, code: typed || generateCode(name, taken), codeTouched: !!typed, in_use: false });
      }
      if (dups.length) {
        mgr.error = `${dups.map(d => `"${d}"`).join(', ')} ${dups.length === 1 ? 'is' : 'are'} already in the list.`;
        body.querySelector('#var-ed-error').textContent = mgr.error;
        newName.value = '';
        renderEditorValues();
        return;
      }
      newName.value = '';
      newCode.value = '';
      mgr.error = '';
      body.querySelector('#var-ed-error').textContent = '';
      renderEditorValues();
      newName.focus();
    };
    body.querySelector('#var-ed-add').addEventListener('click', addValue);
    [newName, newCode].forEach(inp => inp.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); addValue(); } }));
    newName.addEventListener('input', () => {
      newCode.placeholder = newName.value.trim() ? generateCode(newName.value, ed.values.map(v => v.code)) : 'code (auto)';
    });

    foot.querySelector('#var-ed-back').addEventListener('click', () => { mgr.editing = null; mgr.error = ''; renderManager(); });
    foot.querySelector('#var-ed-save').addEventListener('click', saveAttribute);
  }

  function renderEditorValues() {
    const ed = mgr.editing;
    const wrap = document.getElementById('var-ed-values');
    if (!wrap) return;
    if (!ed.values.length) {
      wrap.innerHTML = '<div class="var-empty">No values yet. Add the first one below.</div>';
      return;
    }
    wrap.innerHTML = ed.values.map((v, i) => `
      <div class="var-edit-row">
        <input class="cm-input" data-vname="${i}" maxlength="80" value="${esc(v.name)}">
        ${v.in_use
          ? `<div class="var-lock" title="Used in variant SKUs - the code cannot change"><i class="fa fa-lock"></i> ${esc(v.code)}</div>`
          : `<input class="cm-input" data-vcode="${i}" maxlength="10" value="${esc(v.code)}">`}
        ${v.in_use
          ? '<span class="var-lock" title="Used by product variants"><i class="fa fa-link"></i></span>'
          : `<button class="var-icon-btn danger" type="button" data-vdel="${i}" title="Remove"><i class="fa fa-xmark"></i></button>`}
      </div>`).join('');
    wrap.querySelectorAll('[data-vname]').forEach(inp => inp.addEventListener('input', () => { ed.values[Number(inp.dataset.vname)].name = inp.value; }));
    wrap.querySelectorAll('[data-vcode]').forEach(inp => inp.addEventListener('input', () => {
      const v = ed.values[Number(inp.dataset.vcode)];
      v.code = inp.value.toUpperCase();
      v.codeTouched = true;
    }));
    wrap.querySelectorAll('[data-vdel]').forEach(b => b.addEventListener('click', () => {
      ed.values.splice(Number(b.dataset.vdel), 1);
      renderEditorValues();
    }));
  }

  async function saveAttribute() {
    const ed = mgr.editing;
    const errEl = document.getElementById('var-ed-error');
    const showErr = msg => { mgr.error = msg; if (errEl) errEl.textContent = msg; };

    if (!ed.name.trim()) { showErr('Enter an attribute name, e.g. Color.'); return; }
    const payload = {
      name: ed.name.trim(),
      code: ed.code.trim() || null,
      values: ed.values
        .filter(v => v.name.trim())
        .map(v => ({ id: v.id || null, name: v.name.trim(), code: (v.code || '').trim() || null })),
    };

    const btn = document.getElementById('var-ed-save');
    if (btn) btn.disabled = true;
    const res = ed.id ? await API.updateProductAttribute(ed.id, payload) : await API.createProductAttribute(payload);
    if (btn) btn.disabled = false;

    if (res.status !== 200 && res.status !== 201) {
      showErr(firstError(res, res.offline ? 'Variants can only be changed while online.' : 'Could not save the attribute.'));
      return;
    }
    const wasEditing = !!ed.id;
    await loadAttributes();
    if (!mgr) return;
    mgr.selectedId = Number(res.body?.data?.id) || ed.id || mgr.selectedId;
    mgr.editing = null;
    mgr.error = '';
    renderManager();
    toast(wasEditing ? 'Attribute updated' : 'Attribute created', 'success');
    if (V.form) renderFormBody(); // a new value shows up in the product form at once
  }

  async function deleteAttribute(id) {
    const a = V.attributes.find(x => x.id === id);
    if (!a) return;
    const ok = await appConfirm({
      title: `Delete "${a.name}"?`,
      message: 'The attribute and its values will be removed. Attributes used by product variants cannot be deleted.',
      confirmText: '<i class="fa fa-trash"></i> Delete',
      danger: true,
    });
    if (!ok) return;
    const res = await API.deleteProductAttribute(id);
    if (res.status !== 200) {
      await appConfirm({ title: 'Could not delete', message: firstError(res, 'Could not delete the attribute.'), confirmText: 'OK', icon: 'fa-circle-exclamation' });
      return;
    }
    await loadAttributes();
    if (!mgr) return;
    if (mgr.selectedId === id) mgr.selectedId = null;
    renderManager();
    toast('Attribute deleted', 'success');
  }

  // ══════════════════════════════════════════════════════════════════════════
  //  Product form - Pricing & Stock tab
  // ══════════════════════════════════════════════════════════════════════════
  function ensureFormDom() {
    if (document.getElementById('var-section')) return true;
    const unitField = document.getElementById('prod-f-unit')?.closest('.po-field');
    if (!unitField) return false;
    const el = document.createElement('div');
    el.id = 'var-section';
    el.className = 'var-section';
    el.style.display = 'none';
    el.innerHTML = `
      <div class="var-section-hdr">
        <label><i class="fa fa-swatchbook" style="color:var(--accent)"></i> Product variants</label>
        <button class="var-link" type="button" id="var-manage-link"><i class="fa fa-sliders"></i> Manage variant attributes</button>
      </div>
      <div class="var-section-hint">Each variant gets its own SKU, prices and stock.</div>
      <div class="var-body" id="var-body" style="display:none"></div>`;
    unitField.insertAdjacentElement('afterend', el);
    el.querySelector('#var-manage-link').addEventListener('click', () => openManager());

    // The on/off switch lives on the Advanced tab
    const toggle = document.getElementById('prod-f-has-variants');
    if (toggle && !toggle.dataset.varBound) {
      toggle.dataset.varBound = '1';
      toggle.addEventListener('change', e => {
        if (!V.form) return;
        if (!e.target.checked && V.form.existing.length) {
          e.target.checked = true; // a product with variants stays one
          toast('This product already has variants. Turn off single variants with the Active switch instead.', 'error');
          return;
        }
        V.form.on = e.target.checked;
        applyFormVisibility();
        renderFormBody();
      });
    }
    return true;
  }

  /** Show or hide the Advanced tab "Product Variants" switch. */
  function setToggleCard(visible) {
    const card = document.getElementById('prod-adv-variants-card');
    if (card) card.style.display = visible ? '' : 'none';
    const toggle = document.getElementById('prod-f-has-variants');
    if (toggle) toggle.checked = !!(visible && V.form?.on);
  }

  function resetForm() {
    V.form = {
      on: false,
      productId: null,
      parentSku: '',
      attributeIds: [],      // selected attributes, in order
      lockedAttributes: false,
      selectedValues: {},    // attrId -> Set(valueId)
      existing: [],          // variants already saved
      rows: new Map(),       // comboKey -> row
      groupImages: {},       // first-attribute valueId -> { fileId, url } shared by the group
      bulk: { cost: '', price: '', wholesale: '', qty: '' },
    };
  }

  /** Called by _prodOpenModal() (app.js) every time the product form opens. */
  async function onProductModalOpen(product) {
    if (!ensureFormDom()) return;
    resetForm();
    const section = document.getElementById('var-section');
    const enabled = await loadEnabled(true);
    const hasVariants = !!product?.has_variants;

    // Hidden when the setting is off, unless this product already has variants
    // A variant itself can't have variants
    if ((!enabled && !hasVariants) || product?.parent_product_id) {
      setToggleCard(false);
      applyFormVisibility();
      return;
    }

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
        V.form.lockedAttributes = (data.variants || []).length > 0;
        V.form.existing = data.variants || [];
        V.form.parentSku = data.sku || V.form.parentSku;
        for (const v of V.form.existing) {
          for (const [attrId, valueId] of Object.entries(v.value_ids || {})) {
            (V.form.selectedValues[attrId] ||= new Set()).add(Number(valueId));
          }
          const key = comboKey(V.form.attributeIds.map(a => Number(v.value_ids?.[a])));
          V.form.rows.set(key, {
            id: v.id, key, include: true, existing: true,
            valueIds: V.form.attributeIds.map(a => Number(v.value_ids?.[a])),
            sku: v.sku || '', cost: money(v.cost_price), price: money(v.unit_price), wholesale: money(v.wholesale_price),
            loyalty: money(v.loyalty_price), loyaltyWholesale: money(v.loyalty_wholesale_price),
            qty: '', stock: v.stock_quantity, active: v.is_active !== false,
            fileId: v.file_manager_file_id || null, imageUrl: v.image_url || null,
          });
        }
        // Combinations skipped earlier (e.g. Blue / M not supplied yet) come back
        // unticked, so an unrelated edit does not create them by surprise.
        // The user ticks the row when the stock arrives.
        // A group whose saved variants all share one image keeps it as the group image,
        // so a size added later (Blue / L) picks it up too.
        if (V.form.attributeIds.length >= 2) {
          const byGroup = {};
          for (const row of V.form.rows.values()) (byGroup[row.valueIds[0]] ||= []).push(row);
          for (const [g, list] of Object.entries(byGroup)) {
            const first = list[0];
            if (first.fileId && list.every(r => r.fileId === first.fileId)) {
              V.form.groupImages[g] = { fileId: first.fileId, url: first.imageUrl };
            }
          }
        }
        syncRows();
        for (const row of V.form.rows.values()) {
          if (!row.existing) row.include = false;
        }
      } else {
        toast(firstError(res, 'Could not load the variants of this product.'), 'error');
      }
    }

    setToggleCard(true);
    applyFormVisibility();
    renderFormBody();
  }

  /** Hide the single-product price / stock fields while variants are on. */
  function applyFormVisibility() {
    const on = !!(V.form?.on);
    const isEdit = !!(typeof _prod !== 'undefined' && _prod.editingId);
    const grid = document.getElementById('prod-price-grid');
    if (grid) grid.style.display = on ? 'none' : 'grid';
    const stock = document.getElementById('prod-stock-field');
    if (stock) stock.style.display = on || !isEdit ? 'none' : '';
    const batches = document.getElementById('prod-batch-section');
    // Respect the form's own "hide Opening Stock" setting (gear button)
    const hiddenByUser = typeof _prodFieldHide !== 'undefined' && !!_prodFieldHide?.['opening-stock'];
    if (batches) batches.style.display = on || isEdit || hiddenByUser ? 'none' : '';
    // The whole variants section only appears while the Advanced switch is on
    const section = document.getElementById('var-section');
    if (section) section.style.display = on ? '' : 'none';
    const body = document.getElementById('var-body');
    if (body) body.style.display = on ? '' : 'none';
    // Loyalty prices are per product; with variants only the loyalty offer applies
    if (typeof _prodSyncLoyaltyPricing === 'function') _prodSyncLoyaltyPricing();
  }

  const comboKey = ids => ids.join('-');

  function attrById(id) { return V.attributes.find(a => a.id === Number(id)) || null; }
  function valueById(attr, id) { return (attr?.values || []).find(v => v.id === Number(id)) || null; }

  /** Every combination of the selected values, in attribute order. */
  function combinations() {
    const f = V.form;
    const lists = f.attributeIds.map(a => {
      const attr = attrById(a);
      const sel = f.selectedValues[a] || new Set();
      return (attr?.values || []).filter(v => sel.has(v.id)).map(v => v.id);
    });
    if (!lists.length || lists.some(l => !l.length)) return [];
    return lists.reduce((acc, list) => acc.flatMap(prefix => list.map(id => [...prefix, id])), [[]]);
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
          loyalty: '', loyaltyWholesale: '',
          stock: null, active: true, fileId: gImg?.fileId || null, imageUrl: gImg?.url || null,
        });
      }
    }
    // Rows that are no longer possible (value unselected) - existing ones always stay
    for (const [key, row] of f.rows) {
      if (!wanted.has(key) && !row.existing) f.rows.delete(key);
    }
  }

  function rowLabel(row) {
    return V.form.attributeIds.map((a, i) => valueById(attrById(a), row.valueIds[i])?.name || '?').join(' / ');
  }

  function rowSkuPreview(row) {
    const base = (document.getElementById('prod-f-sku')?.value || '').trim() || V.form.parentSku || '(auto SKU)';
    const codes = V.form.attributeIds.map((a, i) => valueById(attrById(a), row.valueIds[i])?.code || '?');
    return `${base}-${codes.join('-')}`;
  }

  function renderFormBody() {
    const f = V.form;
    const body = document.getElementById('var-body');
    if (!f || !body) return;
    if (!f.on) { body.innerHTML = ''; return; }

    if (!V.attributes.length) {
      body.innerHTML = `
        <div class="var-empty">
          No variant attributes yet. Create one such as <b>Color</b> or <b>Size</b> first.
          <div style="margin-top:8px"><button class="po-btn-ghost" type="button" id="var-first-attr" style="margin:0 auto"><i class="fa fa-plus"></i> Add variant attribute</button></div>
        </div>`;
      body.querySelector('#var-first-attr').addEventListener('click', () => openManager());
      return;
    }

    const step = (n, title, sub = '', right = '') => `
      <div class="var-step-hdr"><span class="var-step-num">${n}</span>${title}${sub ? `<span class="var-step-sub">${sub}</span>` : ''}${right ? `<div class="var-step-right">${right}</div>` : ''}</div>`;

    // Keep the grid scroll position across re-renders
    const prevScroll = body.querySelector('.var-grid-wrap')?.scrollTop || 0;

    // 1. Attribute chips
    const attrChips = V.attributes.map(a => {
      const on = f.attributeIds.includes(a.id);
      const locked = f.lockedAttributes;
      const icon = on ? (locked ? '<i class="fa fa-lock"></i>' : '<i class="fa fa-check"></i>') : '';
      return `<span class="var-chip${on ? ' on' : ''}${locked ? ' locked' : ''}" data-attr="${a.id}">${icon}${esc(a.name)}</span>`;
    }).join('');
    const attrSub = f.lockedAttributes
      ? '<i class="fa fa-lock"></i> Locked because this product already has variants'
      : `Pick up to ${MAX_ATTRIBUTES}. The order you pick them is the SKU order.`;

    // 2. Value chips per selected attribute
    const valueRows = f.attributeIds.map(attrId => {
      const attr = attrById(attrId);
      if (!attr) return '';
      const sel = f.selectedValues[attrId] || new Set();
      const usedHere = new Set([...f.rows.values()].filter(r => r.existing).map(r => r.valueIds[f.attributeIds.indexOf(attrId)]));
      const values = attr.values || [];
      const allOn = values.length > 0 && values.every(v => sel.has(v.id));
      const canClear = values.some(v => sel.has(v.id) && !usedHere.has(v.id));
      const chips = values.map(v => {
        const on = sel.has(v.id);
        const locked = usedHere.has(v.id);
        const icon = on ? (locked ? '<i class="fa fa-lock"></i>' : '<i class="fa fa-check"></i>') : '';
        const tip = locked ? `Used by a saved variant (code ${v.code})` : `Code ${v.code}`;
        return `<span class="var-chip${on ? ' on' : ''}${locked ? ' locked' : ''}" data-val="${v.id}" data-val-attr="${attrId}" title="${esc(tip)}">${icon}${esc(v.name)}</span>`;
      }).join('') || '<span class="var-section-hint">No values yet. Add them with "Manage variant attributes".</span>';
      const acts = values.length ? `
          <div class="var-attr-acts">
            <button class="var-mini" type="button" data-all="${attrId}" ${allOn ? 'disabled' : ''} title="Select every ${esc(attr.name)} value"><i class="fa fa-check-double"></i> All</button>
            <button class="var-mini" type="button" data-clear="${attrId}" ${canClear ? '' : 'disabled'} title="Unselect every ${esc(attr.name)} value"><i class="fa fa-eraser"></i> Clear</button>
            ${f.lockedAttributes ? '' : `<span class="var-mini-sep"></span>
            <button class="var-mini icon danger" type="button" data-remove-attr="${attrId}" title="Remove ${esc(attr.name)} from this product"><i class="fa fa-trash-can"></i></button>`}
          </div>` : (f.lockedAttributes ? '' : `
          <div class="var-attr-acts">
            <button class="var-mini icon danger" type="button" data-remove-attr="${attrId}" title="Remove ${esc(attr.name)} from this product"><i class="fa fa-trash-can"></i></button>
          </div>`);
      return `
        <div class="var-attr-row">
          <div class="var-attr-name"><b>${esc(attr.name)}</b><span>${sel.size} of ${values.length} selected</span></div>
          <div class="var-chips">${chips}</div>${acts}
        </div>`;
    }).join('');

    syncRows();
    const rows = sortedRows();
    const included = rows.filter(r => r.include).length;
    const newCount = rows.filter(r => r.include && !r.existing).length;
    const savedCount = rows.filter(r => r.existing).length;
    const grouped = f.attributeIds.length >= 2;
    const anyNew = rows.some(r => !r.existing);
    const allActive = rows.length > 0 && rows.every(r => r.active);

    const skippedCount = rows.length - included;
    const countText = `<span><b>${included}</b> variant${included === 1 ? '' : 's'}</span>`
      + (savedCount ? `<span>${savedCount} saved</span>` : '')
      + (newCount && savedCount ? `<span style="color:var(--accent)">${newCount} new</span>` : '')
      + (skippedCount ? `<span>${skippedCount} skipped</span>` : '');
    const dis = r => (r.include ? '' : ' disabled');

    const rowHtml = r => {
      const stock = parseFloat(r.stock || 0);
      return `
              <tr data-key="${r.key}" class="${r.include ? '' : 'off'}">
                <td class="var-c-check">${r.existing
                  ? '<i class="fa fa-circle-check" style="color:var(--accent)" title="Saved variant"></i>'
                  : `<input type="checkbox" data-f="include" ${r.include ? 'checked' : ''} title="${r.include ? 'Untick to skip this variant (you can add it later)' : 'Tick to create this variant'}">`}</td>
                <td class="var-c-label">${esc(grouped ? rowSubLabel(r) : rowLabel(r))}${r.existing ? '' : r.include ? '<span class="var-new">NEW</span>' : '<span class="var-skip">SKIPPED</span>'}</td>
                <td class="var-c-sku"><input class="po-field-input" data-f="sku" maxlength="120" value="${esc(r.sku)}" placeholder="${esc(rowSkuPreview(r))}" title="Leave empty to use ${esc(rowSkuPreview(r))}"${dis(r)}></td>
                <td class="var-c-num"><input type="number" min="0" step="0.01" class="po-field-input" data-f="cost" value="${esc(r.cost)}" placeholder="0.00"${dis(r)}></td>
                <td class="var-c-num"><input type="number" min="0" step="0.01" class="po-field-input" data-f="price" value="${esc(r.price)}" placeholder="0.00"${dis(r)}></td>
                <td class="var-c-num"><input type="number" min="0" step="0.01" class="po-field-input" data-f="wholesale" value="${esc(r.wholesale)}" placeholder="-"${dis(r)}></td>
                <td class="var-c-num">${r.existing
                  ? `<span class="var-stock${stock > 0 ? '' : ' zero'}" title="Add stock with Goods Receive">${stock} in stock</span>`
                  : `<input type="number" min="0" step="0.001" class="po-field-input" data-f="qty" value="${esc(r.qty)}" placeholder="0"${dis(r)}>`}</td>
                <td class="var-c-img"><button type="button" class="var-img-btn" data-f="img" title="${r.imageUrl ? 'Change image (right-click to remove)' : 'Optional image (uses the main image when empty)'}"${dis(r)}>${r.imageUrl ? `<img src="${esc(r.imageUrl)}" alt="">` : '<i class="fa fa-image"></i>'}</button></td>
                <td class="var-c-act"><input type="checkbox" data-f="active" ${r.active ? 'checked' : ''} style="accent-color:var(--accent)" title="Sell this variant"${dis(r)}></td>
              </tr>`;
    };

    let tbody = '';
    if (grouped) {
      let lastGroup = null;
      for (const r of rows) {
        if (r.valueIds[0] !== lastGroup) {
          lastGroup = r.valueIds[0];
          const name = valueById(attrById(f.attributeIds[0]), lastGroup)?.name || '?';
          const n = rows.filter(x => x.valueIds[0] === lastGroup && x.include).length;
          const gImg = f.groupImages[lastGroup];
          tbody += `<tr class="var-group"><td colspan="9"><div class="var-group-in">
            <button type="button" class="var-img-btn var-group-img" data-group-img="${lastGroup}" title="${gImg ? `Change the ${esc(name)} image (right-click to remove)` : `One image for every ${esc(name)} variant`}">${gImg ? `<img src="${esc(gImg.url)}" alt="">` : '<i class="fa fa-image"></i>'}</button>
            <b>${esc(name)}</b><span>${n} variant${n === 1 ? '' : 's'}</span>
            ${gImg ? '' : `<em>Add one image for all ${esc(name)} sizes</em>`}
          </div></td></tr>`;
        }
        tbody += rowHtml(r);
      }
    } else {
      tbody = rows.map(rowHtml).join('');
    }

    const grid = rows.length ? `
      <div class="var-step">
        ${step(3, 'Set prices and stock', '', countText)}
        <div class="var-quick">
          <div class="var-quick-title"><i class="fa fa-bolt" style="color:var(--accent)"></i> Quick fill <span>- type a value and press Apply to copy it to every row. Empty boxes are skipped.</span></div>
          <div class="var-bulk">
            <div class="po-field"><label class="po-field-label">Cost</label><input type="number" min="0" step="0.01" class="po-field-input" data-bulk="cost" value="${esc(f.bulk.cost)}" placeholder="0.00"></div>
            <div class="po-field"><label class="po-field-label">Selling *</label><input type="number" min="0" step="0.01" class="po-field-input" data-bulk="price" value="${esc(f.bulk.price)}" placeholder="0.00"></div>
            <div class="po-field"><label class="po-field-label">Wholesale</label><input type="number" min="0" step="0.01" class="po-field-input" data-bulk="wholesale" value="${esc(f.bulk.wholesale)}" placeholder="optional"></div>
            ${anyNew ? `<div class="po-field"><label class="po-field-label">Opening qty</label><input type="number" min="0" step="0.001" class="po-field-input" data-bulk="qty" value="${esc(f.bulk.qty)}" placeholder="0"></div>` : ''}
            <button class="po-btn-ghost" type="button" id="var-bulk-apply" style="padding:7px 12px"><i class="fa fa-arrow-down"></i> Apply to all rows</button>
          </div>
        </div>
        <div class="var-grid-wrap">
          <table class="var-grid">
            <thead><tr>
              <th class="var-c-check" title="Untick a row to skip it">Add</th><th>Variant</th><th class="var-c-sku">SKU / Barcode</th>
              <th class="var-c-num">Cost</th><th class="var-c-num">Selling *</th><th class="var-c-num">Wholesale</th>
              <th class="var-c-num">${anyNew ? 'Opening qty' : 'Stock'}</th><th class="var-c-img">Image</th>
              <th class="var-c-act">Active<input type="checkbox" id="var-all-active" ${allActive ? 'checked' : ''} title="Turn all on or off"></th>
            </tr></thead>
            <tbody>${tbody}</tbody>
          </table>
        </div>
        <div class="var-foot"><i class="fa fa-circle-info" style="margin-top:2px"></i><span>Not supplied yet? Untick the row to skip it, then open the product later and tick it to add it. Empty SKUs are built from the main SKU and the value codes. Press Enter to jump to the next row. Stock of saved variants is added with Goods Receive.</span></div>
      </div>`
      : (f.attributeIds.length ? '<div class="var-step"><div class="var-empty">Select at least one value for each attribute to create variants.</div></div>' : '');

    body.innerHTML = `
      <div class="var-step">
        ${step(1, 'Choose attributes', attrSub)}
        <div class="var-chips">${attrChips}</div>
      </div>
      ${f.attributeIds.length ? `
      <div class="var-step">
        ${step(2, 'Pick the values to sell', 'Every combination becomes a variant.')}
        ${valueRows}
      </div>` : ''}
      ${grid}`;

    const wrap = body.querySelector('.var-grid-wrap');
    if (wrap && prevScroll) wrap.scrollTop = prevScroll;

    wireFormBody(body);
  }

  /** Rows in the same order as the attribute values (saved and new mixed). */
  function sortedRows() {
    const f = V.form;
    const pos = f.attributeIds.map(a => {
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

  /** Label without the first value (shown in the group header instead). */
  function rowSubLabel(row) {
    return V.form.attributeIds.slice(1).map((a, i) => valueById(attrById(a), row.valueIds[i + 1])?.name || '?').join(' / ');
  }

  function wireFormBody(body) {
    const f = V.form;

    body.querySelectorAll('[data-attr]').forEach(chip => chip.addEventListener('click', () => {
      if (f.lockedAttributes) return;
      const id = Number(chip.dataset.attr);
      const idx = f.attributeIds.indexOf(id);
      if (idx >= 0) {
        f.attributeIds.splice(idx, 1);
        delete f.selectedValues[id];
      } else {
        if (f.attributeIds.length >= MAX_ATTRIBUTES) { toast(`Choose up to ${MAX_ATTRIBUTES} attributes.`, 'error'); return; }
        f.attributeIds.push(id);
      }
      f.rows = new Map(); f.groupImages = {}; // the shape of every combination changed
      renderFormBody();
    }));

    body.querySelectorAll('[data-val]').forEach(chip => chip.addEventListener('click', () => {
      if (chip.classList.contains('locked')) return;
      const attrId = chip.dataset.valAttr;
      const id = Number(chip.dataset.val);
      const set = (f.selectedValues[attrId] ||= new Set());
      if (set.has(id)) set.delete(id); else set.add(id);
      if (combinations().length > MAX_VARIANTS) {
        set.delete(id);
        toast(`A product can have at most ${MAX_VARIANTS} variants.`, 'error');
        return;
      }
      renderFormBody();
    }));

    body.querySelectorAll('[data-all]').forEach(b => b.addEventListener('click', () => {
      const attrId = b.dataset.all;
      const attr = attrById(attrId);
      const set = (f.selectedValues[attrId] ||= new Set());
      const before = new Set(set);
      (attr?.values || []).forEach(v => set.add(v.id));
      if (combinations().length > MAX_VARIANTS) {
        f.selectedValues[attrId] = before;
        toast(`A product can have at most ${MAX_VARIANTS} variants.`, 'error');
        return;
      }
      renderFormBody();
    }));

    body.querySelectorAll('[data-remove-attr]').forEach(b => b.addEventListener('click', () => {
      if (f.lockedAttributes) return;
      const id = Number(b.dataset.removeAttr);
      const idx = f.attributeIds.indexOf(id);
      if (idx < 0) return;
      f.attributeIds.splice(idx, 1);
      delete f.selectedValues[id];
      f.rows = new Map(); f.groupImages = {}; // the shape of every combination changed
      renderFormBody();
    }));

    body.querySelectorAll('[data-clear]').forEach(b => b.addEventListener('click', () => {
      const attrId = b.dataset.clear;
      const pos = f.attributeIds.indexOf(Number(attrId));
      const used = new Set([...f.rows.values()].filter(r => r.existing).map(r => r.valueIds[pos]));
      const set = (f.selectedValues[attrId] ||= new Set());
      for (const id of [...set]) if (!used.has(id)) set.delete(id);
      renderFormBody();
    }));

    body.querySelector('#var-all-active')?.addEventListener('change', e => {
      for (const row of f.rows.values()) row.active = e.target.checked;
      body.querySelectorAll('tr[data-key] input[data-f="active"]').forEach(c => { c.checked = e.target.checked; });
    });

    // Enter moves to the same column on the next row (Shift+Enter goes up)
    if (!body.dataset.enterNav) {
      body.dataset.enterNav = '1';
      body.addEventListener('keydown', e => {
        const inp = e.target;
        if (e.key !== 'Enter' || !inp.matches?.('tr[data-key] input[data-f]') || inp.type === 'checkbox') return;
        e.preventDefault();
        const trs = [...body.querySelectorAll('tr[data-key]')];
        let i = trs.indexOf(inp.closest('tr'));
        const dir = e.shiftKey ? -1 : 1;
        for (i += dir; i >= 0 && i < trs.length; i += dir) {
          const next = trs[i].querySelector(`input[data-f="${inp.dataset.f}"]`);
          if (next) { next.focus(); next.select?.(); return; }
        }
      });
    }

    body.querySelectorAll('[data-bulk]').forEach(inp => inp.addEventListener('input', () => { f.bulk[inp.dataset.bulk] = inp.value; }));
    body.querySelector('#var-bulk-apply')?.addEventListener('click', () => {
      for (const row of f.rows.values()) {
        if (f.bulk.cost !== '') row.cost = f.bulk.cost;
        if (f.bulk.price !== '') row.price = f.bulk.price;
        if (f.bulk.wholesale !== '') row.wholesale = f.bulk.wholesale;
        if (f.bulk.qty !== '' && !row.existing) row.qty = f.bulk.qty;
      }
      renderFormBody();
    });

    // One image for a whole group (e.g. Blue): every Blue size points to the same
    // file, so it is stored once. A row's own image button can still override it.
    body.querySelectorAll('[data-group-img]').forEach(btn => {
      const g = Number(btn.dataset.groupImg);
      const groupRows = () => [...f.rows.values()].filter(r => r.valueIds[0] === g);
      btn.addEventListener('click', () => {
        openImgPicker((fileId, url) => {
          if (!fileId) return;
          f.groupImages[g] = { fileId, url: url || null };
          for (const r of groupRows()) { r.fileId = fileId; r.imageUrl = url || null; }
          renderFormBody();
        });
      });
      btn.addEventListener('contextmenu', e => {
        e.preventDefault();
        const old = f.groupImages[g];
        if (!old) return;
        delete f.groupImages[g];
        // Clear only rows still using the group image, not ones given their own
        for (const r of groupRows()) {
          if (r.fileId === old.fileId) { r.fileId = null; r.imageUrl = null; }
        }
        renderFormBody();
      });
    });

    body.querySelectorAll('tr[data-key]').forEach(tr => {
      const row = f.rows.get(tr.dataset.key);
      if (!row) return;
      tr.querySelectorAll('input[data-f]').forEach(inp => {
        const field = inp.dataset.f;
        inp.addEventListener(inp.type === 'checkbox' ? 'change' : 'input', () => {
          // Re-render so the count, badge and disabled boxes follow at once
          if (field === 'include') { row.include = inp.checked; renderFormBody(); return; }
          if (field === 'active') {
            row.active = inp.checked;
            const all = body.querySelector('#var-all-active');
            if (all) all.checked = [...f.rows.values()].every(r => r.active);
            return;
          }
          row[field] = inp.value;
        });
      });
      const imgBtn = tr.querySelector('[data-f="img"]');
      imgBtn?.addEventListener('click', () => {
        openImgPicker((fileId, url) => {
          row.fileId = fileId || null;
          row.imageUrl = url || null;
          imgBtn.innerHTML = url ? `<img src="${esc(url)}" alt="">` : '<i class="fa fa-image"></i>';
        });
      });
      imgBtn?.addEventListener('contextmenu', e => {
        e.preventDefault();
        row.fileId = null;
        row.imageUrl = null;
        imgBtn.innerHTML = '<i class="fa fa-image"></i>';
      });
    });
  }

  // ══════════════════════════════════════════════════════════════════════════
  //  Loyalty prices per variant (own modal, opened from the loyalty block)
  // ══════════════════════════════════════════════════════════════════════════

  /** True while variant loyalty prices apply: loyalty on, offer is not Free / Not for sale. */
  function loyaltyPricesOn() {
    if (!document.getElementById('prod-f-loyalty')?.checked) return false;
    const type = document.getElementById('prod-f-loyalty-offer-type')?.value || '';
    return type !== 'free' && type !== 'not_for_sale';
  }

  /** "2 of 4 variants have a loyalty price" for the loyalty block. */
  function loyaltySummary() {
    const rows = includedRows();
    if (!rows.length) return 'Add variants first, then set a loyalty price for each one.';
    const set = rows.filter(r => num(r.loyalty) !== null || num(r.loyaltyWholesale) !== null).length;
    return set
      ? `${set} of ${rows.length} variant${rows.length === 1 ? ' has' : 's have'} a loyalty price. The others use their normal price.`
      : 'No variant has a loyalty price yet. Variants without one use their normal price.';
  }

  function ensureLoyaltyDom() {
    if (document.getElementById('var-loy-modal')) return;
    const el = document.createElement('div');
    el.id = 'var-loy-modal';
    el.className = 'modal-overlay';
    el.style.display = 'none';
    el.innerHTML = `
      <div class="po-aim-shell var-modal-shell var-loy-shell">
        <div class="po-aim-header">
          <i class="fa fa-star" style="color:#f59e0b"></i>
          <span>Loyalty Prices per Variant</span>
          <button class="psm-close" id="var-loy-close" type="button"><i class="fa fa-xmark"></i></button>
        </div>
        <div class="var-modal-body">
          <div class="var-loy-hint">A customer selected at POS pays the loyalty price of the variant. Leave a box empty to use the normal price. The loyalty offer is applied on top.</div>
          <div class="var-bulk var-loy-bulk">
            <div class="po-field"><label class="po-field-label">Loyalty selling</label><input type="number" min="0" step="0.01" class="po-field-input" id="var-loy-bulk-price" placeholder="0.00"></div>
            <div class="po-field"><label class="po-field-label">Loyalty wholesale</label><input type="number" min="0" step="0.01" class="po-field-input" id="var-loy-bulk-wholesale" placeholder="0.00"></div>
            <button class="po-btn-ghost" type="button" id="var-loy-bulk-apply" style="padding:7px 12px"><i class="fa fa-arrow-down"></i> Apply to all rows</button>
            <button class="po-btn-ghost" type="button" id="var-loy-clear" style="padding:7px 12px"><i class="fa fa-eraser"></i> Clear all</button>
          </div>
          <div class="var-grid-wrap var-loy-grid-wrap" id="var-loy-list"></div>
        </div>
        <div class="var-loy-foot">
          <button class="po-btn-primary" type="button" id="var-loy-done"><i class="fa fa-check"></i> Done</button>
        </div>
      </div>`;
    document.body.appendChild(el);
    const close = () => { el.style.display = 'none'; if (typeof _prodSyncLoyaltyPricing === 'function') _prodSyncLoyaltyPricing(); };
    el.querySelector('#var-loy-close').addEventListener('click', close);
    el.querySelector('#var-loy-done').addEventListener('click', close);
    el.addEventListener('mousedown', e => { if (e.target === el) close(); });
    el.addEventListener('keydown', e => {
      if (e.key === 'Escape') { e.preventDefault(); close(); return; }
      // Enter moves to the same column on the next row (Shift+Enter goes up)
      const inp = e.target;
      if (e.key !== 'Enter' || !inp.matches?.('tr[data-key] input[data-lf]')) return;
      e.preventDefault();
      const trs = [...el.querySelectorAll('tr[data-key]')];
      const i = trs.indexOf(inp.closest('tr')) + (e.shiftKey ? -1 : 1);
      const next = trs[i]?.querySelector(`input[data-lf="${inp.dataset.lf}"]`);
      if (next) { next.focus(); next.select(); }
    });
    el.querySelector('#var-loy-bulk-apply').addEventListener('click', () => {
      const p = el.querySelector('#var-loy-bulk-price').value.trim();
      const w = el.querySelector('#var-loy-bulk-wholesale').value.trim();
      for (const r of includedRows()) {
        if (p !== '') r.loyalty = p;
        if (w !== '') r.loyaltyWholesale = w;
      }
      renderLoyaltyList();
    });
    el.querySelector('#var-loy-clear').addEventListener('click', () => {
      for (const r of includedRows()) { r.loyalty = ''; r.loyaltyWholesale = ''; }
      renderLoyaltyList();
    });
  }

  function renderLoyaltyList() {
    const list = document.getElementById('var-loy-list');
    if (!list) return;
    const rows = sortedRows().filter(r => r.include);
    if (!rows.length) {
      list.innerHTML = '<div class="var-empty">Add variants on the Pricing & Stock tab first.</div>';
      return;
    }
    list.innerHTML = `
      <table class="var-grid">
        <thead><tr>
          <th>Variant</th><th class="var-c-num">Selling</th><th class="var-c-num">Wholesale</th>
          <th class="var-c-num">Loyalty selling</th><th class="var-c-num">Loyalty wholesale</th>
        </tr></thead>
        <tbody>${rows.map(r => `
          <tr data-key="${r.key}">
            <td class="var-c-label">${esc(rowLabel(r))}${r.existing ? '' : '<span class="var-new">NEW</span>'}</td>
            <td class="var-c-num var-loy-ref">${num(r.price) !== null ? money(r.price) : '-'}</td>
            <td class="var-c-num var-loy-ref">${num(r.wholesale) !== null ? money(r.wholesale) : '-'}</td>
            <td class="var-c-num"><input type="number" min="0" step="0.01" class="po-field-input" data-lf="loyalty" value="${esc(r.loyalty ?? '')}" placeholder="${esc(num(r.price) !== null ? money(r.price) : '0.00')}"></td>
            <td class="var-c-num"><input type="number" min="0" step="0.01" class="po-field-input" data-lf="loyaltyWholesale" value="${esc(r.loyaltyWholesale ?? '')}" placeholder="${esc(num(r.wholesale) !== null ? money(r.wholesale) : '-')}"></td>
          </tr>`).join('')}
        </tbody>
      </table>`;
    list.querySelectorAll('tr[data-key]').forEach(tr => {
      const row = V.form.rows.get(tr.dataset.key);
      if (!row) return;
      tr.querySelectorAll('input[data-lf]').forEach(inp => inp.addEventListener('input', () => { row[inp.dataset.lf] = inp.value; }));
    });
  }

  function openLoyaltyModal() {
    if (!V.form?.on) return;
    ensureLoyaltyDom();
    syncRows();
    const el = document.getElementById('var-loy-modal');
    el.querySelector('#var-loy-bulk-price').value = '';
    el.querySelector('#var-loy-bulk-wholesale').value = '';
    renderLoyaltyList();
    el.style.display = 'flex';
    setTimeout(() => el.querySelector('input[data-lf]')?.focus(), 30);
  }

  // ── Hooks used by _prodSave() in app.js ─────────────────────────────────
  function formActive() { return !!(V.form && V.form.on); }

  function includedRows() { return V.form ? [...V.form.rows.values()].filter(r => r.include) : []; }

  /** A message when the variants can't be saved as they are, else null. */
  function formProblem() {
    const f = V.form;
    if (!f || !f.on) return null;
    const flags = [['#prod-f-bundle', 'Bundle'], ['#prod-f-rental', 'Rental'], ['#prod-f-subscription', 'Subscription'], ['#prod-f-dynamic-pricing', 'Dynamic Pricing']];
    for (const [sel, label] of flags) {
      if (document.querySelector(sel)?.checked) return `A product with variants cannot be a ${label} product. Turn off ${label} on the Advanced tab.`;
    }
    if (!f.attributeIds.length) return 'Choose at least one variant attribute (for example Color) on the Pricing & Stock tab.';
    const rows = includedRows();
    if (!rows.length) return 'Select the values to create variants on the Pricing & Stock tab.';
    if (rows.length > MAX_VARIANTS) return `A product can have at most ${MAX_VARIANTS} variants.`;
    for (const r of rows) {
      const price = num(r.price);
      if (price === null || price < 0) return `Enter a selling price for ${rowLabel(r)}.`;
      for (const k of ['cost', 'wholesale', 'qty']) {
        const v = num(r[k]);
        if (v !== null && v < 0) return `Values for ${rowLabel(r)} must be 0 or more.`;
      }
      if (loyaltyPricesOn()) {
        for (const k of ['loyalty', 'loyaltyWholesale']) {
          const v = num(r[k]);
          if (v !== null && v < 0) return `Loyalty prices for ${rowLabel(r)} must be 0 or more.`;
        }
      }
    }
    const skus = new Set();
    for (const r of rows) {
      const sku = String(r.sku || '').trim().toLowerCase();
      if (!sku) continue;
      if (skus.has(sku)) return `The SKU "${r.sku.trim()}" is used by two variants.`;
      skus.add(sku);
    }
    return null;
  }

  function formMinPrice() {
    const prices = includedRows().filter(r => r.active).map(r => num(r.price)).filter(p => p !== null);
    const all = prices.length ? prices : includedRows().map(r => num(r.price)).filter(p => p !== null);
    return all.length ? Math.min(...all) : 0;
  }

  /** Saves the variants of the main product. Returns true when saved. */
  async function saveForm(productId) {
    const f = V.form;
    if (!f || !f.on) return true;
    const body = {
      attribute_ids: f.attributeIds,
      variants: includedRows().map(r => {
        const out = {
          value_ids: r.valueIds,
          sku: String(r.sku || '').trim() || null,
          unit_price: num(r.price) ?? 0,
          cost_price: num(r.cost),
          wholesale_price: num(r.wholesale),
          // Per-variant loyalty prices; cleared when loyalty is off or the offer is Free / Not for sale
          loyalty_price: loyaltyPricesOn() ? num(r.loyalty) : null,
          loyalty_wholesale_price: loyaltyPricesOn() ? num(r.loyaltyWholesale) : null,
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
      // Reload so saved rows become "existing" (no double opening stock on a second save)
      const data = res.body?.data || {};
      f.productId = productId;
      f.parentSku = data.sku || f.parentSku;
      return true;
    }
    const msg = res.offline
      ? 'Variants can only be saved while online. The product was saved without its variants - open it again when you are back online.'
      : firstError(res, 'Could not save the variants.');
    await appConfirm({ title: 'Variants not saved', message: msg, confirmText: 'OK', icon: 'fa-circle-exclamation' });
    $$('#product-modal .prod-modal-tab').forEach(b => b.classList.toggle('active', b.dataset.tab === 'pricing'));
    $$('#product-modal .prod-modal-pane').forEach(p => p.classList.toggle('active', p.dataset.pane === 'pricing'));
    return false;
  }

  // ══════════════════════════════════════════════════════════════════════════
  //  POS - variant picker
  // ══════════════════════════════════════════════════════════════════════════
  let pick = null; // { resolve, cards, filter: {attr: valueName}, query }

  function ensurePickerDom() {
    if (document.getElementById('var-pick-modal')) return;
    const el = document.createElement('div');
    el.id = 'var-pick-modal';
    el.className = 'modal-overlay';
    el.style.display = 'none';
    el.innerHTML = `
      <div class="po-aim-shell var-modal-shell">
        <div class="po-aim-header">
          <i class="fa fa-swatchbook" style="color:var(--accent)"></i>
          <span id="var-pick-title">Choose a variant</span>
          <button class="psm-close" id="var-pick-close" type="button"><i class="fa fa-xmark"></i></button>
        </div>
        <div class="var-modal-body">
          <input id="var-pick-search" class="po-field-input" placeholder="Filter variants or scan a variant barcode..." autocomplete="off">
          <div id="var-pick-list"></div>
        </div>
      </div>`;
    document.body.appendChild(el);
    el.querySelector('#var-pick-close').addEventListener('click', () => finishPick(null));
    el.addEventListener('mousedown', e => { if (e.target === el) finishPick(null); });
    el.querySelector('#var-pick-search').addEventListener('input', e => { if (pick) { pick.query = e.target.value; renderPick(); } });
    el.querySelector('#var-pick-search').addEventListener('keydown', e => {
      if (!pick) return;
      if (e.key === 'Escape') { e.preventDefault(); finishPick(null); }
      if (e.key === 'Enter') {
        e.preventDefault();
        const q = e.target.value.trim().toLowerCase();
        // Exact SKU / batch barcode first, else the only / first available match
        const exact = pick.cards.find(c => String(c.sku || '').toLowerCase() === q
          || (c.layers || []).some(l => String(l.batch_sku || '').toLowerCase() === q));
        const list = visibleCards().filter(c => !isOut(c));
        const chosen = exact || list[0];
        if (chosen) finishPick(chosen);
      }
    });
  }

  const isOut = c => (parseFloat(c.stock_quantity) || 0) <= 0;

  function visibleCards() {
    if (!pick) return [];
    const words = (pick.query || '').toLowerCase().split(/\s+/).filter(Boolean);
    return pick.cards.filter(c => {
      const hay = [c.variant_label, c.name, c.sku, ...(c.layers || []).map(l => l.batch_sku)].filter(Boolean).join(' ').toLowerCase();
      return words.every(w => hay.includes(w));
    });
  }

  function renderPick() {
    const list = document.getElementById('var-pick-list');
    if (!pick || !list) return;
    const cards = visibleCards();
    if (!pick.cards.length) {
      list.innerHTML = '<div class="var-empty">This product has no active variants yet. Add them in Inventory - Products.</div>';
      return;
    }
    if (!cards.length) { list.innerHTML = '<div class="var-empty">No variant matches.</div>'; return; }
    list.innerHTML = `<div class="var-pick-grid">${cards.map(c => {
      const price = c.discounted_sell_price ?? c.unit_sell_price ?? 0;
      const orig = c.discounted_sell_price != null ? c.unit_sell_price : null;
      const out = isOut(c);
      return `<button type="button" class="var-pick-item${out ? ' out' : ''}" data-id="${c.id}" ${out ? 'disabled' : ''}>
        <span class="var-pick-label">${esc(c.variant_label || c.name)}</span>
        <span class="var-pick-meta">${esc(c.sku || '')}${c.sku ? ' - ' : ''}${out ? 'Out of stock' : `${parseFloat(c.stock_quantity)} in stock`}</span>
        <span class="var-pick-price">${orig != null ? `<s style="opacity:.6;font-weight:500">${money(orig)}</s> ` : ''}${money(price)}</span>
        ${typeof _loyaltyCardTag === 'function' ? _loyaltyCardTag(c, parseFloat(price)) : ''}
      </button>`;
    }).join('')}</div>`;
    list.querySelectorAll('.var-pick-item:not(.out)').forEach(b => b.addEventListener('click', () => {
      const card = pick.cards.find(c => c.id === Number(b.dataset.id));
      if (card) finishPick(card);
    }));
  }

  function finishPick(card) {
    const el = document.getElementById('var-pick-modal');
    if (el) el.style.display = 'none';
    const resolve = pick?.resolve;
    pick = null;
    if (resolve) resolve(card || null);
  }

  /** Opens the picker for a main product; resolves with the chosen variant card or null. */
  function pickVariant(parent) {
    ensurePickerDom();
    if (pick) finishPick(null);
    return new Promise(async resolve => {
      pick = { resolve, cards: [], query: '' };
      const el = document.getElementById('var-pick-modal');
      document.getElementById('var-pick-title').textContent = parent.name || 'Choose a variant';
      document.getElementById('var-pick-list').innerHTML = '<div class="var-empty"><i class="fa fa-spinner fa-spin"></i> Loading variants...</div>';
      const search = document.getElementById('var-pick-search');
      search.value = '';
      el.style.display = 'flex';
      setTimeout(() => search.focus(), 30);

      const res = await API.productVariantCards(parent.id);
      if (!pick || pick.resolve !== resolve) return; // closed meanwhile
      if (res.status !== 200) {
        document.getElementById('var-pick-list').innerHTML = `<div class="var-empty">${esc(firstError(res, 'Could not load the variants.'))}</div>`;
        return;
      }
      const data = res.body?.data;
      pick.cards = (Array.isArray(data) ? data : (data?.products || []))
        .sort((a, b) => String(a.variant_label || a.name).localeCompare(String(b.variant_label || b.name), undefined, { numeric: true }));
      renderPick();
    });
  }

  // ══════════════════════════════════════════════════════════════════════════
  //  List helpers (Inventory rows, POS cards)
  // ══════════════════════════════════════════════════════════════════════════
  function priceRangeText(p) {
    const min = num(p.price_min);
    const max = num(p.price_max);
    if (min === null && max === null) return money(p.unit_sell_price ?? 0) || '0.00';
    if (min === null || max === null || Math.abs(min - max) < 0.005) return money(min ?? max);
    return `${money(min)} - ${money(max)}`;
  }

  function inventoryBadgeHtml(p) {
    if (!p.has_variants) return '';
    const n = Number(p.variant_count) || 0;
    return `<span class="var-inv-badge" title="Stock and price of all its variants"><i class="fa fa-swatchbook"></i> ${n} variant${n === 1 ? '' : 's'}</span>`;
  }

  // Inventory ribbon "Variants" button (the ribbon can be rendered after this script).
  // When the setting is off, tell the user where to turn it on instead of opening the manager.
  async function onRibbonClick() {
    if (await loadEnabled(true)) { openManager(); return; }
    const go = await appConfirm({
      title: 'Product variants are turned off',
      message: 'To sell products in options like color or size, turn on Product variants in Settings - General - Catalog.',
      icon: 'fa-swatchbook',
      confirmText: '<i class="fa fa-gear"></i> Open Settings',
      cancelText: 'Not now',
    });
    if (!go) return;
    await openPosSettings();
    psmShowTab('general');
    const row = document.getElementById('psm-product-variants')?.closest('.psm-row, .psm-field, label, div');
    row?.scrollIntoView({ block: 'center', behavior: 'smooth' });
  }

  document.addEventListener('click', e => {
    if (e.target.closest('#rb-inv-variants')) onRibbonClick();
  });

  window.Variants = {
    loadEnabled,
    setEnabled,
    refreshEnabled,
    openManager,
    onProductModalOpen,
    formActive,
    openLoyaltyModal,
    loyaltySummary,
    formProblem,
    formMinPrice,
    saveForm,
    pickVariant,
    priceRangeText,
    inventoryBadgeHtml,
    generateCode,
  };
})();
