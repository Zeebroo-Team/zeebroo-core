'use strict';

/*
 * Serial number tracking (POS Lite). Same server and rules as the main desktop app
 * (electron_app/renderer/js/serials.js):
 *
 *  Serials.pick(product, { exclude })       POS: choose, scan or type the unit's serial.
 *                                           Resolves { serial, isNew } or null.
 *  Serials.multi(product, { mode, max })    Goods Receive ('receive') / Stock Transfer
 *                                           ('send'): the serials of one line. Resolves a list or null.
 *  Serials.manage(product, { expected })    A product's serials: add (scan, paste, generate
 *                                           a range), see in stock / sold, remove.
 *  Serials.lookup()                         Find a serial: product, customer, bill, warranty left.
 *  Serials.renderTab(pane, product)         Product detail "Serial Numbers" tab.
 *
 * Server: Modules/Pos/app/Http/Controllers/Api/PosProductSerialApiController.php,
 *         Modules/Product/app/Services/ProductSerialService.php.
 * Loaded by products.html, pos.html and dashboard.html (Goods Receive, Stock Transfer).
 * Uses globals: API, t, zeebrooConfirm.
 */
(function () {
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  // Same as the server: trimmed, single spaces, upper case
  const norm = (s) => String(s ?? '').trim().replace(/\s+/g, ' ').toUpperCase();
  const splitList = (text) => String(text || '').split(/[\r\n,;\t]+/).map(norm).filter(Boolean);
  const qty = (n) => String(Math.round((Number(n) || 0) * 1000) / 1000);
  const errMsg = (res, fallback) => {
    const errors = res?.body?.errors;
    const first = errors ? Object.values(errors).flat()[0] : null;
    return t(first || res?.body?.message || fallback);
  };
  const plural = (n, one, many) => t(n === 1 ? one : many, { n });

  // ── Styles ────────────────────────────────────────────────────────────────
  const css = `
  /* Above the Stock / Sales windows (200-260), below the confirm dialog (300) */
  .sn-overlay { position:fixed; inset:0; z-index:280; display:flex; align-items:center; justify-content:center; padding:20px; background:rgba(15,23,42,.45); }
  .sn-shell { background:var(--card, #fff); color:var(--text, #1c2130); border-radius:14px; width:min(540px, 94vw); max-height:88vh; display:flex; flex-direction:column; box-shadow:0 20px 50px rgba(0,0,0,.25); overflow:hidden; }
  .sn-shell.wide { width:min(780px, 96vw); }
  .sn-head { display:flex; align-items:center; gap:10px; padding:14px 18px; border-bottom:1px solid var(--border, #e6e8ee); }
  .sn-head-icon { width:32px; height:32px; border-radius:9px; display:flex; align-items:center; justify-content:center; background:color-mix(in srgb, var(--accent, #4f46e5) 14%, #fff); color:var(--accent, #4f46e5); flex-shrink:0; }
  .sn-head h3 { margin:0; font-size:15px; font-weight:700; }
  .sn-head .sn-sub { font-size:12px; color:var(--muted, #6b7280); margin-left:auto; max-width:45%; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
  .sn-x { border:none; background:none; font-size:17px; color:var(--muted, #6b7280); cursor:pointer; width:30px; height:30px; border-radius:8px; flex-shrink:0; }
  .sn-x:hover { background:#f1f5f9; }
  .sn-head h3 + .sn-x { margin-left:auto; }
  .sn-body { padding:14px 18px; overflow:auto; display:flex; flex-direction:column; gap:10px; min-height:0; }
  .sn-foot { display:flex; justify-content:flex-end; gap:8px; padding:12px 18px; border-top:1px solid var(--border, #e6e8ee); }
  .sn-btn { display:inline-flex; align-items:center; gap:6px; height:34px; padding:0 14px; border-radius:8px; border:1px solid var(--border, #e6e8ee); background:var(--card, #fff); color:var(--text, #1c2130); font-size:13px; font-weight:600; cursor:pointer; white-space:nowrap; }
  .sn-btn:hover { border-color:var(--accent, #4f46e5); color:var(--accent, #4f46e5); }
  .sn-btn.primary { background:var(--accent, #4f46e5); border-color:var(--accent, #4f46e5); color:#fff; }
  .sn-btn.primary:hover { filter:brightness(.95); color:#fff; }
  .sn-btn:disabled { opacity:.55; cursor:not-allowed; }
  .sn-btn.sm { height:28px; padding:0 10px; font-size:12px; }
  .sn-input { width:100%; box-sizing:border-box; height:38px; padding:0 11px; border:1px solid var(--border, #d1d5db); border-radius:8px; font-size:14px; background:#fff; color:var(--text, #1c2130); }
  .sn-input:focus { outline:none; border-color:var(--accent, #4f46e5); box-shadow:0 0 0 3px color-mix(in srgb, var(--accent, #4f46e5) 15%, transparent); }
  textarea.sn-input { height:auto; min-height:110px; padding:9px 11px; resize:vertical; font-family:ui-monospace, Consolas, monospace; font-size:13px; }
  .sn-hint { font-size:12px; color:var(--muted, #6b7280); line-height:1.5; }
  .sn-err { font-size:12px; color:#dc2626; display:none; }
  .sn-ok { font-size:12px; color:#15803d; display:none; }
  .sn-list { border:1px solid var(--border, #e6e8ee); border-radius:8px; max-height:300px; overflow:auto; }
  .sn-row { display:flex; align-items:center; gap:10px; padding:8px 11px; border-bottom:1px solid #f1f5f9; font-size:13px; }
  .sn-row:last-child { border-bottom:0; }
  .sn-row.pickable { cursor:pointer; }
  .sn-row.pickable:hover, .sn-row.active { background:color-mix(in srgb, var(--accent, #4f46e5) 8%, #fff); }
  .sn-row input[type=checkbox] { accent-color:var(--accent, #4f46e5); width:15px; height:15px; }
  .sn-code { font-family:ui-monospace, Consolas, monospace; font-weight:600; letter-spacing:.3px; }
  .sn-meta { font-size:12px; color:var(--muted, #6b7280); margin-left:auto; text-align:right; }
  .sn-badge { font-size:11px; font-weight:600; border-radius:999px; padding:2px 8px; white-space:nowrap; }
  .sn-b-in_stock { background:#dcfce7; color:#166534; }
  .sn-b-sold { background:#e0e7ff; color:#3730a3; }
  .sn-b-in_transit { background:#fef3c7; color:#92400e; }
  .sn-empty { padding:18px; text-align:center; color:var(--muted, #6b7280); font-size:13px; }
  .sn-chips { display:flex; gap:6px; flex-wrap:wrap; }
  .sn-chip { border:1px solid var(--border, #d1d5db); background:#fff; border-radius:999px; padding:4px 11px; font-size:12px; cursor:pointer; color:var(--text, #1c2130); }
  .sn-chip.active { background:var(--accent, #4f46e5); border-color:var(--accent, #4f46e5); color:#fff; }
  .sn-gen { display:grid; grid-template-columns:1.4fr .9fr .8fr .7fr auto; gap:6px; align-items:end; margin-top:8px; }
  .sn-gen label { font-size:11px; color:var(--muted, #6b7280); display:block; margin-bottom:3px; }
  .sn-del { border:0; background:transparent; color:#dc2626; cursor:pointer; padding:3px 6px; border-radius:6px; }
  .sn-del:hover { background:#fee2e2; }
  .sn-card { border:1px solid var(--border, #e6e8ee); border-radius:10px; padding:10px 12px; display:flex; flex-direction:column; gap:5px; font-size:13px; }
  .sn-card-top { display:flex; align-items:center; gap:8px; }
  .sn-kv { display:flex; gap:14px; flex-wrap:wrap; color:var(--muted, #6b7280); font-size:12px; }
  .sn-kv b { color:var(--text, #1c2130); font-weight:600; }
  .sn-toast { position:fixed; left:50%; bottom:24px; transform:translateX(-50%); z-index:295; background:#1c2130; color:#fff; padding:10px 16px; border-radius:10px; font-size:13px; box-shadow:0 8px 24px rgba(0,0,0,.2); max-width:min(520px, 90vw); }
  .sn-toast.error { background:#dc2626; }
  .sn-toast.success { background:#15803d; }
  /* Product detail tab */
  .sn-stats { display:flex; gap:10px; flex-wrap:wrap; }
  .sn-stat { flex:1; min-width:120px; border:1px solid var(--border, #e6e8ee); border-radius:10px; padding:10px 12px; display:flex; flex-direction:column; gap:2px; }
  .sn-stat b { font-size:20px; }
  .sn-stat span { font-size:12px; color:var(--muted, #6b7280); }
  .sn-stat.warn { border-color:#fde68a; background:#fffbeb; }
  .sn-stat.warn b { color:#b45309; }
  .sn-tags { display:flex; flex-wrap:wrap; gap:6px; }
  .sn-tag { display:inline-flex; align-items:center; gap:4px; border:1px solid var(--border, #d1d5db); border-radius:6px; padding:3px 4px 3px 8px; font-size:12px; background:#fff; }
  .sn-tag.transit { background:#fffbeb; border-color:#fde68a; padding-right:8px; }
  .sn-tag-x { border:0; background:transparent; color:#94a3b8; cursor:pointer; padding:1px 4px; border-radius:4px; font-size:11px; }
  .sn-tag-x:hover { background:#fee2e2; color:#dc2626; }
  .sn-missing { display:flex; align-items:center; justify-content:space-between; gap:10px; background:#fffbeb; border:1px solid #fde68a; border-radius:8px; padding:8px 11px; font-size:12px; color:#92400e; }
  .sn-section-title { font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:.04em; color:var(--muted, #6b7280); margin:6px 0 2px; }
  /* Cart / receipt / sale lines */
  .sn-line { font-family:ui-monospace, Consolas, monospace; font-size:11px; color:var(--muted, #6b7280); }
  `;
  const styleEl = document.createElement('style');
  styleEl.id = 'sn-serials-css';
  styleEl.textContent = css;
  document.head.appendChild(styleEl);

  // ── Shared pieces ─────────────────────────────────────────────────────────
  function toast(msg, type = '') {
    document.querySelector('.sn-toast')?.remove();
    const el = document.createElement('div');
    el.className = `sn-toast ${type}`;
    el.textContent = msg;
    document.body.appendChild(el);
    setTimeout(() => el.remove(), 3200);
  }

  const statusBadge = (s) => `<span class="sn-badge sn-b-${esc(s.status)}">${esc(t(s.status_label || s.status))}</span>`;

  let openCount = 0;

  /**
   * One dialog. Esc and the backdrop call onDismiss (unless busy() says no).
   * Esc is caught on window in the capture phase so the page or window
   * underneath (POS, Stock) does not also close.
   */
  function overlay({ icon, title, sub = '', body, foot, wide = false, onDismiss, busy = () => false }) {
    const el = document.createElement('div');
    el.className = 'sn-overlay';
    el.setAttribute('role', 'dialog');
    el.setAttribute('aria-modal', 'true');
    el.innerHTML = `
      <div class="sn-shell${wide ? ' wide' : ''}">
        <div class="sn-head">
          <span class="sn-head-icon"><i class="fa-solid ${icon}"></i></span>
          <h3>${esc(title)}</h3>
          ${sub ? `<span class="sn-sub">${esc(sub)}</span>` : ''}
          <button class="sn-x" type="button" data-act="dismiss" aria-label="${esc(t('Close'))}"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div class="sn-body">${body}</div>
        ${foot ? `<div class="sn-foot">${foot}</div>` : ''}
      </div>`;
    document.body.appendChild(el);
    openCount++;
    const returnFocusTo = document.activeElement;
    let closed = false;

    function onKey(e) {
      if (e.key !== 'Escape' || closed) return;
      if (document.querySelector('.zc-backdrop.open')) return; // a confirm dialog is on top
      // Only the top-most serial dialog answers
      const all = document.querySelectorAll('.sn-overlay');
      if (all[all.length - 1] !== el) return;
      e.preventDefault();
      e.stopImmediatePropagation();
      if (!busy()) onDismiss();
    }
    window.addEventListener('keydown', onKey, true);
    el.addEventListener('mousedown', (e) => { if (e.target === el && !busy()) onDismiss(); });
    el.querySelectorAll('[data-act="dismiss"]').forEach((b) => b.addEventListener('click', () => { if (!busy()) onDismiss(); }));

    return {
      el,
      q: (role) => el.querySelector(`[data-role="${role}"]`),
      close() {
        if (closed) return;
        closed = true;
        openCount--;
        window.removeEventListener('keydown', onKey, true);
        el.remove();
        if (returnFocusTo && returnFocusTo.focus && returnFocusTo.isConnected) returnFocusTo.focus();
      },
      get closed() { return closed; },
    };
  }

  function showMsg(node, msg) {
    if (!node) return;
    node.textContent = msg || '';
    node.style.display = msg ? 'block' : 'none';
  }

  const GEN_FIELDS = (count) => `
    <details>
      <summary class="sn-hint" style="cursor:pointer">${esc(t('Generate a range (for example MS-0001 to MS-0050)'))}</summary>
      <div class="sn-gen">
        <div><label>${esc(t('Prefix'))}</label><input class="sn-input" data-role="g-prefix" placeholder="MS-"></div>
        <div><label>${esc(t('First number'))}</label><input class="sn-input" data-role="g-start" type="number" min="0" value="1"></div>
        <div><label>${esc(t('How many'))}</label><input class="sn-input" data-role="g-count" type="number" min="1" max="1000" value="${count}"></div>
        <div><label>${esc(t('Digits'))}</label><input class="sn-input" data-role="g-pad" type="number" min="1" max="12" value="4"></div>
        <button type="button" class="sn-btn" data-act="gen" style="height:38px"><i class="fa-solid fa-wand-magic-sparkles"></i> ${esc(t('Fill'))}</button>
      </div>
    </details>`;

  /** Appends the generated range to the textarea. */
  function generateInto(dlg, textarea) {
    const prefix = dlg.q('g-prefix').value.trim();
    const start = Math.max(0, parseInt(dlg.q('g-start').value, 10) || 0);
    const count = Math.min(1000, Math.max(1, parseInt(dlg.q('g-count').value, 10) || 1));
    const pad = Math.min(12, Math.max(1, parseInt(dlg.q('g-pad').value, 10) || 1));
    const lines = Array.from({ length: count }, (_, k) => prefix + String(start + k).padStart(pad, '0'));
    const cur = textarea.value.trim();
    textarea.value = (cur ? cur + '\n' : '') + lines.join('\n');
    textarea.dispatchEvent(new Event('input'));
  }

  /** null when the list can be saved, else the problem. */
  function listProblem(list, max = 0) {
    const seen = new Set();
    for (const s of list) {
      if (s.length > 120) return t('{s}... is longer than 120 characters.', { s: s.slice(0, 30) });
      if (seen.has(s)) return t('Serial number {s} is entered twice.', { s });
      seen.add(s);
    }
    if (max && list.length > max) return t('{n} serials entered but the most allowed here is {max}.', { n: list.length, max });
    return null;
  }

  // ══════════════════════════════════════════════════════════════════════════
  //  Picker (POS cart): one unit's serial
  // ══════════════════════════════════════════════════════════════════════════
  let pickOpen = null;

  function pick(product, { exclude = [], inUseText = 'is already in the cart.' } = {}) {
    if (pickOpen) return pickOpen; // a second click while open: the same dialog
    pickOpen = new Promise((resolve) => {
      const excluded = new Set(exclude.map(norm));
      let inStock = [];
      let shown = [];
      let active = -1;
      let loading = true;
      let busy = false;

      const dlg = overlay({
        icon: 'fa-barcode',
        title: t('Serial number'),
        sub: product.name || '',
        body: `
          <input class="sn-input" data-role="q" placeholder="${esc(t('Scan or type the serial number'))}" autocomplete="off" spellcheck="false">
          <div class="sn-err" data-role="err"></div>
          <div class="sn-hint" data-role="hint">${esc(t('Loading serial numbers in stock…'))}</div>
          <div class="sn-list" data-role="list"></div>`,
        foot: `
          <button type="button" class="sn-btn" data-act="dismiss">${esc(t('Cancel'))}</button>
          <button type="button" class="sn-btn primary" data-act="ok"><i class="fa-solid fa-check"></i> ${esc(t('Use serial'))}</button>`,
        onDismiss: () => done(null),
        busy: () => busy,
      });
      const input = dlg.q('q');
      const listEl = dlg.q('list');
      const err = dlg.q('err');

      function done(result) {
        dlg.close();
        pickOpen = null;
        resolve(result);
      }

      function render() {
        if (loading) { listEl.innerHTML = `<div class="sn-empty"><i class="fa-solid fa-spinner fa-spin"></i></div>`; return; }
        const needle = norm(input.value);
        shown = inStock.filter((s) => !excluded.has(s) && (!needle || s.includes(needle)));
        if (active >= shown.length) active = shown.length - 1;
        listEl.innerHTML = shown.length
          ? shown.slice(0, 300).map((s, i) => `<div class="sn-row pickable${i === active ? ' active' : ''}" data-i="${i}"><i class="fa-solid fa-barcode" style="opacity:.45"></i><span class="sn-code">${esc(s)}</span></div>`).join('')
          : `<div class="sn-empty">${esc(t(inStock.length ? 'No serial in stock matches.' : 'No serial numbers recorded in stock. Type the serial on the unit.'))}</div>`;
        listEl.querySelectorAll('.sn-row').forEach((r) => r.addEventListener('click', () => choose(shown[Number(r.dataset.i)])));
      }

      async function choose(value) {
        if (busy) return;
        const serial = norm(value);
        if (!serial) { showMsg(err, t('Scan or type a serial number.')); input.focus(); return; }
        if (serial.length > 120) { showMsg(err, t('A serial number can be at most 120 characters.')); return; }
        if (excluded.has(serial)) { showMsg(err, `${serial} ${t(inUseText)}`); input.select(); return; }
        const known = inStock.includes(serial);
        if (!known) {
          // Older stock may have no serials recorded: allowed, with a warning
          busy = true;
          const ok = await zeebrooConfirm(
            t('{serial} is not in the list of serial numbers in stock for {name}. Sell it anyway? It will be recorded now.', { serial, name: product.name || '' }),
            { title: t('Serial not in stock list'), okText: t('Use this serial'), tone: 'warning' },
          );
          busy = false;
          if (dlg.closed) return;
          if (!ok) { input.focus(); input.select(); return; }
        }
        done({ serial, isNew: !known });
      }

      input.addEventListener('input', () => { showMsg(err, ''); active = -1; render(); });
      input.addEventListener('keydown', (e) => {
        if (busy) return;
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
          e.preventDefault();
          if (!shown.length) return;
          active = e.key === 'ArrowDown' ? Math.min(shown.length - 1, active + 1) : Math.max(0, active - 1);
          render();
          listEl.querySelector('.active')?.scrollIntoView({ block: 'nearest' });
          return;
        }
        if (e.key === 'Enter') {
          e.preventDefault();
          e.stopPropagation();
          // A scanner types the whole serial then Enter: what was typed wins
          const typed = norm(input.value);
          if (typed) choose(typed);
          else if (active >= 0 && shown[active]) choose(shown[active]);
          else showMsg(err, t('Scan or type a serial number.'));
        }
      });
      dlg.el.querySelector('[data-act="ok"]').addEventListener('click', () => choose(input.value || (active >= 0 ? shown[active] : '')));

      setTimeout(() => input.focus(), 30);
      render();
      API.productSerials(product.id, { status: 'in_stock', limit: 2000 }).catch(() => ({ status: 0 })).then((res) => {
        if (dlg.closed) return;
        loading = false;
        const hint = dlg.q('hint');
        if (res?.status === 200) {
          inStock = (res.body?.data || []).map((s) => norm(s.serial_number));
          const free = inStock.filter((s) => !excluded.has(s)).length;
          hint.textContent = inStock.length
            ? t('{n} in stock. Pick one, or scan the unit.', { n: free })
            : t('No serial numbers recorded in stock yet. Type or scan the serial on the unit.');
        } else {
          hint.textContent = t('Could not load the serial list. Type or scan the serial on the unit.');
        }
        render();
      });
    });
    return pickOpen;
  }

  // ══════════════════════════════════════════════════════════════════════════
  //  Several serials for one line (Goods Receive / Stock Transfer)
  //  'receive': type / scan / paste / generate new serials, at most `max`.
  //  'send':    tick exactly `max` of the product's serials in stock.
  // ══════════════════════════════════════════════════════════════════════════
  let multiOpen = null;

  function multi(product, { mode = 'receive', max = 0, initial = [], branchId = null, title = '', note = '' } = {}) {
    if (multiOpen) return multiOpen;
    multiOpen = new Promise((resolve) => {
      const need = Math.max(0, Math.round(Number(max) || 0));
      const send = mode === 'send';
      const chosen = new Set(initial.map(norm).filter(Boolean));
      let inStock = [];

      const dlg = overlay({
        icon: 'fa-barcode',
        title: title || t(send ? 'Serials to send' : 'Serials received'),
        sub: product.name || '',
        body: `
          <div class="sn-hint" data-role="summary"></div>
          ${send ? `
            <input class="sn-input" data-role="q" placeholder="${esc(t('Scan or search a serial'))}" autocomplete="off" spellcheck="false">
            <div class="sn-list" data-role="list"><div class="sn-empty"><i class="fa-solid fa-spinner fa-spin"></i></div></div>`
          : `
            <textarea class="sn-input" data-role="text" placeholder="${esc(t('Scan, type or paste - one per line'))}" spellcheck="false">${esc(initial.join('\n'))}</textarea>
            ${GEN_FIELDS(need || 10)}`}
          <div class="sn-err" data-role="err"></div>`,
        foot: `
          <button type="button" class="sn-btn" data-act="dismiss">${esc(t('Cancel'))}</button>
          <button type="button" class="sn-btn primary" data-act="ok"><i class="fa-solid fa-check"></i> ${esc(t('Done'))}</button>`,
        onDismiss: () => done(null),
      });
      const err = dlg.q('err');
      const typed = () => splitList(dlg.q('text').value);

      function done(result) {
        dlg.close();
        multiOpen = null;
        resolve(result);
      }

      function summary() {
        const n = send ? chosen.size : typed().length;
        dlg.q('summary').innerHTML = send
          ? esc(t('Tick {need} - {n} ticked.', { need, n }))
          : esc(need ? t('{n} of {need} entered.', { n, need }) : t('{n} entered.', { n })) + ' ' + esc(note || t('Leave empty to add them later from the product.'));
      }

      function renderList() {
        const needle = norm(dlg.q('q').value);
        const shown = inStock.filter((s) => !needle || s.includes(needle));
        dlg.q('list').innerHTML = shown.length
          ? shown.slice(0, 500).map((s) => `<label class="sn-row pickable"><input type="checkbox" data-sn="${esc(s)}"${chosen.has(s) ? ' checked' : ''}><span class="sn-code">${esc(s)}</span></label>`).join('')
          : `<div class="sn-empty">${esc(t(inStock.length ? 'No serial matches.' : 'No serial numbers in stock for this product.'))}</div>`;
        dlg.q('list').querySelectorAll('input[data-sn]').forEach((cb) => cb.addEventListener('change', () => {
          if (cb.checked) chosen.add(cb.dataset.sn); else chosen.delete(cb.dataset.sn);
          showMsg(err, '');
          summary();
        }));
      }

      function finish() {
        if (send) {
          if (chosen.size !== need) { showMsg(err, plural(need, 'Tick exactly {n} serial.', 'Tick exactly {n} serials.')); return; }
          done([...chosen]);
          return;
        }
        const list = typed();
        const problem = listProblem(list, need);
        if (problem) { showMsg(err, problem); return; }
        done(list);
      }
      dlg.el.querySelector('[data-act="ok"]').addEventListener('click', finish);

      if (send) {
        const q = dlg.q('q');
        q.addEventListener('input', renderList);
        // A scanned serial + Enter ticks it
        q.addEventListener('keydown', (e) => {
          if (e.key !== 'Enter') return;
          e.preventDefault();
          e.stopPropagation();
          const s = norm(q.value);
          if (!s) return;
          if (!inStock.includes(s)) { showMsg(err, t('{s} is not in stock for this product.', { s })); q.select(); return; }
          chosen.add(s);
          q.value = '';
          showMsg(err, '');
          renderList();
          summary();
        });
        API.productSerials(product.id, { status: 'in_stock', limit: 2000, branch_id: branchId || undefined }).catch(() => ({ status: 0 })).then((res) => {
          if (dlg.closed) return;
          if (res.status === 200) inStock = (res.body?.data || []).map((s) => norm(s.serial_number));
          else showMsg(err, errMsg(res, 'Could not load the serial list.'));
          renderList();
        });
        setTimeout(() => q.focus(), 30);
      } else {
        const ta = dlg.q('text');
        ta.addEventListener('input', () => { showMsg(err, ''); summary(); });
        dlg.el.querySelector('[data-act="gen"]').addEventListener('click', () => generateInto(dlg, ta));
        setTimeout(() => ta.focus(), 30);
      }
      summary();
    });
    return multiOpen;
  }

  // ══════════════════════════════════════════════════════════════════════════
  //  A product's serial numbers
  // ══════════════════════════════════════════════════════════════════════════
  let manageOpen = false;

  function manage(product, { expected = 0, onChange } = {}) {
    if (manageOpen) return;
    manageOpen = true;
    let status = '';
    let searchTimer = null;
    let busy = false;

    const dlg = overlay({
      icon: 'fa-list-ol',
      title: t('Serial numbers'),
      sub: product.name || '',
      wide: true,
      body: `
        <div class="sn-hint" data-role="summary">${esc(t('Loading…'))}</div>
        <div>
          <div class="sn-hint" style="margin-bottom:4px">${esc(t('Add the serial numbers of units in stock (scan, type or paste, one per line)'))}</div>
          <textarea class="sn-input" data-role="add" placeholder="MS-1001&#10;MS-1002" spellcheck="false"></textarea>
        </div>
        ${GEN_FIELDS(expected > 0 ? Math.round(expected) : 10)}
        <div class="sn-err" data-role="err"></div>
        <div class="sn-ok" data-role="ok"></div>
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
          <div class="sn-chips">
            <button type="button" class="sn-chip active" data-status="">${esc(t('All'))}</button>
            <button type="button" class="sn-chip" data-status="in_stock">${esc(t('In stock'))}</button>
            <button type="button" class="sn-chip" data-status="sold">${esc(t('Sold'))}</button>
            <button type="button" class="sn-chip" data-status="in_transit">${esc(t('In transit'))}</button>
          </div>
          <input class="sn-input" data-role="q" placeholder="${esc(t('Search serials'))}" style="flex:1;min-width:140px;height:32px">
        </div>
        <div class="sn-list" data-role="list"><div class="sn-empty"><i class="fa-solid fa-spinner fa-spin"></i></div></div>`,
      foot: `
        <button type="button" class="sn-btn" data-act="dismiss">${esc(t('Close'))}</button>
        <button type="button" class="sn-btn primary" data-act="add"><i class="fa-solid fa-plus"></i> ${esc(t('Add serials'))}</button>`,
      onDismiss: () => { dlg.close(); manageOpen = false; },
      busy: () => busy,
    });
    const err = dlg.q('err');
    const ok = dlg.q('ok');
    const addBox = dlg.q('add');

    async function load() {
      const res = await API.productSerials(product.id, { status, q: dlg.q('q').value.trim(), limit: 1000 });
      if (dlg.closed) return;
      if (res.status !== 200) {
        dlg.q('list').innerHTML = `<div class="sn-empty">${esc(errMsg(res, 'Could not load serial numbers.'))}</div>`;
        return;
      }
      const m = res.body?.meta || {};
      const c = m.counts || {};
      const stock = Number(m.stock || 0);
      const missing = Math.max(0, Math.round((stock - (c.in_stock || 0)) * 1000) / 1000);
      dlg.q('summary').innerHTML = [
        esc(t('{n} in stock', { n: c.in_stock || 0 })),
        esc(t('{n} sold', { n: c.sold || 0 })),
        c.in_transit ? esc(t('{n} in transit', { n: c.in_transit })) : '',
        esc(t('Stock quantity {n}', { n: qty(stock) })),
      ].filter(Boolean).join(' · ')
        + (missing > 0 ? ` <span style="color:#b45309">· ${esc(plural(missing, '{n} unit in stock has no serial yet', '{n} units in stock have no serial yet'))}</span>` : '')
        + (m.track_serial === false ? ` <span style="color:#dc2626">· ${esc(t('Serial Number Tracking is off for this product'))}</span>` : '');
      const rows = res.body?.data || [];
      dlg.q('list').innerHTML = rows.length
        ? rows.map((s) => `<div class="sn-row">
            <span class="sn-code">${esc(s.serial_number)}</span>
            ${statusBadge(s)}
            <span class="sn-meta">${s.sold_on ? esc(t('Sold on {bill}', { bill: s.sold_on })) : esc(s.branch_name || '')}</span>
            ${s.status === 'in_stock' ? `<button type="button" class="sn-del" data-del="${s.id}" data-code="${esc(s.serial_number)}" title="${esc(t('Remove'))}"><i class="fa-solid fa-trash-can"></i></button>` : '<span style="width:26px"></span>'}
          </div>`).join('')
        : `<div class="sn-empty">${esc(t('No serial numbers yet.'))}</div>`;
    }

    dlg.el.addEventListener('click', async (e) => {
      const chip = e.target.closest('.sn-chip');
      if (chip) {
        dlg.el.querySelectorAll('.sn-chip').forEach((c) => c.classList.toggle('active', c === chip));
        status = chip.dataset.status;
        load();
        return;
      }
      const del = e.target.closest('[data-del]');
      if (del && !busy) {
        busy = true;
        const yes = await zeebrooConfirm(
          t('Remove {serial}? Only do this if it was added by mistake. The unit stays in stock, just without a serial.', { serial: del.dataset.code }),
          { title: t('Remove serial number?'), okText: t('Remove'), tone: 'danger' },
        );
        busy = false;
        if (!yes || dlg.closed) return;
        const res = await API.deleteProductSerial(product.id, del.dataset.del);
        if (res.status === 200) { showMsg(ok, t('Serial number removed.')); load(); onChange?.(); }
        else showMsg(err, errMsg(res, 'Could not remove the serial number.'));
      }
    });
    dlg.el.querySelector('[data-act="gen"]').addEventListener('click', () => generateInto(dlg, addBox));
    addBox.addEventListener('input', () => { showMsg(err, ''); showMsg(ok, ''); });

    dlg.el.querySelector('[data-act="add"]').addEventListener('click', async (e) => {
      if (busy) return;
      const list = splitList(addBox.value);
      if (!list.length) { showMsg(err, t('Scan, type or paste at least one serial number.')); addBox.focus(); return; }
      const problem = listProblem(list);
      if (problem) { showMsg(err, problem); return; }
      const btn = e.currentTarget;
      const html = btn.innerHTML;
      busy = true;
      btn.disabled = true;
      btn.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> ${esc(t('Adding…'))}`;
      const res = await API.addProductSerials(product.id, list);
      busy = false;
      btn.disabled = false;
      btn.innerHTML = html;
      if (dlg.closed) return;
      if (res.status === 201 || res.status === 200) {
        addBox.value = '';
        showMsg(err, '');
        showMsg(ok, t(res.body?.message || 'Serial numbers added.')
          + (res.body?.meta?.more_than_stock ? ' ' + t('There are now more serial numbers than units in stock. Add the stock too if these units are new.') : ''));
        load();
        onChange?.();
      } else {
        showMsg(err, errMsg(res, 'Could not add the serial numbers.'));
      }
    });
    dlg.q('q').addEventListener('input', () => { clearTimeout(searchTimer); searchTimer = setTimeout(load, 250); });

    setTimeout(() => addBox.focus(), 30);
    load();
  }

  // ══════════════════════════════════════════════════════════════════════════
  //  Serial lookup
  // ══════════════════════════════════════════════════════════════════════════
  let lookupOpen = false;

  function warrantyText(r) {
    if (!r.warranty_type) return null;
    if (r.warranty_type === 'lifetime') return t('Lifetime warranty');
    if (r.warranty_days_left == null) return t('Warranty');
    if (r.warranty_days_left < 0) return t('Warranty ended {date}', { date: r.warranty_expires_at });
    return t(r.warranty_days_left === 1 ? '{n} day warranty left (until {date})' : '{n} days warranty left (until {date})', { n: r.warranty_days_left, date: r.warranty_expires_at });
  }

  function lookup({ q: initial = '' } = {}) {
    if (lookupOpen) return;
    lookupOpen = true;
    let timer = null;
    let seq = 0;

    const dlg = overlay({
      icon: 'fa-magnifying-glass',
      title: t('Serial Lookup'),
      wide: true,
      body: `
        <input class="sn-input" data-role="q" placeholder="${esc(t('Scan or type a serial number'))}" autocomplete="off" spellcheck="false" value="${esc(initial)}">
        <div data-role="results"><div class="sn-empty">${esc(t('Type at least 2 characters.'))}</div></div>`,
      foot: `<button type="button" class="sn-btn" data-act="dismiss">${esc(t('Close'))}</button>`,
      onDismiss: () => { dlg.close(); lookupOpen = false; },
    });
    const input = dlg.q('q');
    const results = dlg.q('results');

    async function search() {
      const q = input.value.trim();
      const mine = ++seq;
      if (q.length < 2) { results.innerHTML = `<div class="sn-empty">${esc(t('Type at least 2 characters.'))}</div>`; return; }
      results.innerHTML = `<div class="sn-empty"><i class="fa-solid fa-spinner fa-spin"></i> ${esc(t('Searching…'))}</div>`;
      const res = await API.serialLookup(q);
      if (mine !== seq || dlg.closed) return;
      if (res.status !== 200) { results.innerHTML = `<div class="sn-empty">${esc(errMsg(res, 'Could not search the serial numbers.'))}</div>`; return; }
      const rows = res.body?.data || [];
      results.innerHTML = rows.length ? `<div style="display:flex;flex-direction:column;gap:8px">${rows.map((r) => {
        const wty = warrantyText(r);
        const where = r.sale_number ? t('Bill {n}', { n: r.sale_number }) : (r.invoice_number ? t('Invoice {n}', { n: r.invoice_number }) : null);
        const expired = r.warranty_days_left != null && r.warranty_days_left < 0;
        return `<div class="sn-card">
          <div class="sn-card-top"><span class="sn-code" style="font-size:14px">${esc(r.serial_number)}</span>${statusBadge(r)}
            <span class="sn-meta">${esc(r.product_name || '')}${r.product_sku ? ` · ${esc(r.product_sku)}` : ''}</span></div>
          <div class="sn-kv">
            ${where ? `<span><b>${esc(where)}</b></span>` : ''}
            ${r.sold_at ? `<span>${esc(t('Sold'))} <b>${esc(new Date(r.sold_at).toLocaleDateString())}</b></span>` : ''}
            ${r.customer_name ? `<span>${esc(t('Customer'))} <b>${esc(r.customer_name)}</b>${r.customer_phone ? ` (${esc(r.customer_phone)})` : ''}</span>` : ''}
            ${r.branch_name ? `<span>${esc(t('Branch'))} <b>${esc(r.branch_name)}</b></span>` : ''}
            ${wty ? `<span style="color:${expired ? '#dc2626' : '#0891b2'}"><i class="fa-solid fa-shield-halved"></i> ${esc(wty)}</span>` : ''}
          </div>
        </div>`;
      }).join('')}</div>` : `<div class="sn-empty">${esc(t('No serial number found.'))}</div>`;
    }

    input.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(search, 250); });
    input.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); clearTimeout(timer); search(); } });
    setTimeout(() => input.focus(), 30);
    if (initial) search();
  }

  // ══════════════════════════════════════════════════════════════════════════
  //  Product detail: "Serial Numbers" tab
  // ══════════════════════════════════════════════════════════════════════════
  async function renderTab(pane, product) {
    pane.innerHTML = `<div class="sn-empty"><i class="fa-solid fa-spinner fa-spin"></i> ${esc(t('Loading…'))}</div>`;
    const res = await API.productSerials(product.id, { limit: 2000 });
    if (!pane.isConnected) return;
    if (res.status !== 200) {
      pane.innerHTML = `<div class="sn-empty">${esc(errMsg(res, 'Could not load serial numbers.'))}</div>`;
      return;
    }
    const rows = res.body?.data || [];
    const m = res.body?.meta || {};
    const inStock = rows.filter((s) => s.status === 'in_stock');
    const sold = rows.filter((s) => s.status === 'sold');
    const transit = rows.filter((s) => s.status === 'in_transit');
    // Serial counts span every branch, like the product's stock figure here
    const stock = Number(m.stock ?? product.stock_quantity ?? 0);
    const missing = Math.max(0, Math.floor(stock + 0.0005) - (m.counts?.in_stock ?? inStock.length));
    const refresh = () => renderTab(pane, product);

    pane.innerHTML = `
      <div style="display:flex;flex-direction:column;gap:12px">
        <div style="display:flex;gap:8px;justify-content:flex-end">
          <button type="button" class="sn-btn sm" data-act="lookup"><i class="fa-solid fa-magnifying-glass"></i> ${esc(t('Serial Lookup'))}</button>
          <button type="button" class="sn-btn sm primary" data-act="manage"><i class="fa-solid fa-list-ol"></i> ${esc(t('Manage serials'))}</button>
        </div>
        <div class="sn-stats">
          <div class="sn-stat"><b>${m.counts?.in_stock ?? inStock.length}</b><span>${esc(t('In stock with serial'))}</span></div>
          <div class="sn-stat${missing ? ' warn' : ''}"><b>${missing}</b><span>${esc(t('In stock without serial'))}</span></div>
          <div class="sn-stat"><b>${m.counts?.sold ?? sold.length}</b><span>${esc(t('Sold'))}</span></div>
          ${transit.length ? `<div class="sn-stat"><b>${transit.length}</b><span>${esc(t('In transit'))}</span></div>` : ''}
        </div>
        ${missing ? `<div class="sn-missing"><span><i class="fa-solid fa-triangle-exclamation"></i> ${esc(plural(missing, '{n} unit in stock has no serial number', '{n} units in stock have no serial number'))}</span>
          <button type="button" class="sn-btn sm primary" data-act="add-missing"><i class="fa-solid fa-plus"></i> ${esc(t('Add serials'))}</button></div>` : ''}
        <div>
          <div class="sn-section-title">${esc(t('In stock'))}</div>
          ${inStock.length ? `<div class="sn-tags">${inStock.map((s) => `<span class="sn-tag"><span class="sn-code">${esc(s.serial_number)}</span>${s.branch_name ? `<span class="sn-meta" style="margin-left:4px">${esc(s.branch_name)}</span>` : ''}<button type="button" class="sn-tag-x" data-del="${s.id}" data-code="${esc(s.serial_number)}" title="${esc(t('Remove this serial (added by mistake)'))}"><i class="fa-solid fa-xmark"></i></button></span>`).join('')}</div>`
            : `<div class="sn-hint">${esc(t('No serial numbers in stock.'))}</div>`}
        </div>
        ${transit.length ? `<div><div class="sn-section-title">${esc(t('In transit'))}</div><div class="sn-tags">${transit.map((s) => `<span class="sn-tag transit"><span class="sn-code">${esc(s.serial_number)}</span></span>`).join('')}</div></div>` : ''}
        ${sold.length ? `<div>
          <div class="sn-section-title">${esc(t('Sold'))}</div>
          <div class="sn-list" style="max-height:260px">${sold.slice(0, 200).map((s) => `<div class="sn-row"><span class="sn-code">${esc(s.serial_number)}</span><span class="sn-meta">${s.sold_on ? esc(t('Sold on {bill}', { bill: s.sold_on })) : ''}${s.sold_at ? ` · ${esc(new Date(s.sold_at).toLocaleDateString())}` : ''}</span></div>`).join('')}</div>
          ${sold.length > 200 ? `<div class="sn-hint" style="margin-top:6px">${esc(t('Showing the latest 200. Use Serial Lookup to find any serial.'))}</div>` : ''}
        </div>` : ''}
      </div>`;

    pane.querySelector('[data-act="lookup"]').addEventListener('click', () => lookup());
    pane.querySelector('[data-act="manage"]').addEventListener('click', () => manage(product, { onChange: refresh }));
    pane.querySelector('[data-act="add-missing"]')?.addEventListener('click', async () => {
      const list = await multi(product, {
        mode: 'receive', max: missing, title: t('Add serial numbers'),
        note: t('Up to {n} - one for each unit in stock that has no serial yet.', { n: missing }),
      });
      if (!list || !list.length) return;
      const r = await API.addProductSerials(product.id, list);
      if (r.status === 201 || r.status === 200) { toast(t(r.body?.message || 'Serial numbers added.'), 'success'); refresh(); }
      else toast(errMsg(r, 'Could not add the serial numbers.'), 'error');
    });
    pane.querySelectorAll('[data-del]').forEach((b) => b.addEventListener('click', async () => {
      const yes = await zeebrooConfirm(
        t('Remove {serial}? Only do this if it was added by mistake. The unit stays in stock, just without a serial.', { serial: b.dataset.code }),
        { title: t('Remove serial number?'), okText: t('Remove'), tone: 'danger' },
      );
      if (!yes) return;
      const r = await API.deleteProductSerial(product.id, b.dataset.del);
      if (r.status === 200) { toast(t('Serial number removed.'), 'success'); refresh(); }
      else toast(errMsg(r, 'Could not remove the serial number.'), 'error');
    }));
  }

  /** "S/N ABC123" line for carts, receipts and sale details (empty when none). */
  const lineHtml = (serial) => (serial ? `<div class="sn-line"><i class="fa-solid fa-barcode"></i> S/N ${esc(serial)}</div>` : '');

  window.Serials = {
    pick,
    multi,
    manage,
    lookup,
    renderTab,
    lineHtml,
    normalize: norm,
    isOpen: () => openCount > 0,
  };
})();
