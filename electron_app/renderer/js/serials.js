/**
 * Serial number tracking (products with Advanced > Serial Number Tracking on).
 *
 *  Serials.pick(product, { exclude })  POS / invoice: choose, scan or type the unit's
 *                                      serial. Resolves { serial, isNew } or null.
 *  Serials.multi(product, { mode, max }) Goods receipt ('receive') / branch transfer
 *                                      ('send'): the serials of one line. Resolves a list.
 *  Serials.manage(product, { expected }) Product's serial numbers: add (scan, paste,
 *                                      generate a range), see sold / in stock, remove.
 *  Serials.lookup()                    Find a serial: product, customer, bill, warranty
 *                                      left. Also lists offline sales flagged because
 *                                      their serial was already sold elsewhere.
 *
 * Server: Modules/Product/app/Services/ProductSerialService.php,
 *         Modules/Pos/app/Http/Controllers/Api/PosProductSerialApiController.php
 * Offline: offline.js keeps the in-stock serials and answers the picker from them.
 */
(function () {
  'use strict';

  const esc = s => (window.escHtml ? window.escHtml(s) : String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c])));
  const norm = s => String(s ?? '').trim().replace(/\s+/g, ' ').toUpperCase();
  const errMsg = (res, fallback) => {
    const errors = res?.body?.errors;
    const first  = errors ? Object.values(errors).flat()[0] : null;
    return first || res?.body?.message || fallback;
  };

  // ── Styles ──────────────────────────────────────────────────────────────
  const css = `
  .sn-shell{background:var(--surface,#fff);border-radius:12px;width:min(560px,94vw);max-height:88vh;display:flex;flex-direction:column;box-shadow:0 20px 60px rgba(0,0,0,.25);overflow:hidden}
  .sn-shell.sn-wide{width:min(820px,96vw)}
  .sn-head{display:flex;align-items:center;gap:10px;padding:14px 16px;border-bottom:1px solid var(--border,#e5e7eb);font-weight:700;font-size:15px}
  .sn-head .sn-sub{font-weight:500;font-size:12px;color:var(--text-muted,#64748b);margin-left:auto;margin-right:8px;max-width:50%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
  .sn-x{border:0;background:transparent;font-size:16px;cursor:pointer;color:var(--text-muted,#64748b);padding:4px 6px;border-radius:6px}
  .sn-x:hover{background:var(--bg,#f1f5f9)}
  .sn-body{padding:14px 16px;overflow:auto;display:flex;flex-direction:column;gap:10px;min-height:0}
  .sn-foot{display:flex;justify-content:flex-end;gap:8px;padding:12px 16px;border-top:1px solid var(--border,#e5e7eb)}
  .sn-input{width:100%;box-sizing:border-box;padding:9px 11px;border:1px solid var(--border,#d1d5db);border-radius:8px;font-size:14px;background:var(--surface,#fff);color:var(--text,#0f172a)}
  .sn-input:focus{outline:none;border-color:var(--accent,#3b82f6);box-shadow:0 0 0 3px rgba(59,130,246,.15)}
  textarea.sn-input{min-height:110px;resize:vertical;font-family:ui-monospace,Consolas,monospace;font-size:13px}
  .sn-hint{font-size:12px;color:var(--text-muted,#64748b)}
  .sn-err{font-size:12px;color:#dc2626;display:none}
  .sn-warn{font-size:12px;color:#b45309;background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:7px 10px;display:none}
  .sn-list{border:1px solid var(--border,#e5e7eb);border-radius:8px;max-height:300px;overflow:auto}
  .sn-row{display:flex;align-items:center;gap:10px;padding:8px 11px;border-bottom:1px solid var(--border,#f1f5f9);font-size:13px}
  .sn-row:last-child{border-bottom:0}
  .sn-row.sn-pickable{cursor:pointer}
  .sn-row.sn-pickable:hover,.sn-row.sn-active{background:rgba(59,130,246,.08)}
  .sn-code{font-family:ui-monospace,Consolas,monospace;font-weight:600;letter-spacing:.3px}
  .sn-meta{font-size:12px;color:var(--text-muted,#64748b);margin-left:auto;text-align:right}
  .sn-badge{font-size:11px;font-weight:600;border-radius:999px;padding:2px 8px;white-space:nowrap}
  .sn-b-in_stock{background:#dcfce7;color:#166534}
  .sn-b-sold{background:#e0e7ff;color:#3730a3}
  .sn-b-in_transit{background:#fef3c7;color:#92400e}
  .sn-empty{padding:18px;text-align:center;color:var(--text-muted,#64748b);font-size:13px}
  .sn-loading{padding:22px 18px;display:flex;flex-direction:column;align-items:center;gap:10px;color:var(--text-muted,#64748b);font-size:13px}
  .sn-spinner{width:26px;height:26px;border:3px solid var(--border,#e5e7eb);border-top-color:var(--accent,#3b82f6);border-radius:50%;animation:sn-spin .7s linear infinite}
  .sn-skel{height:12px;border-radius:6px;background:linear-gradient(90deg,var(--border-light,#f1f5f9) 25%,var(--border,#e5e7eb) 50%,var(--border-light,#f1f5f9) 75%);background-size:200% 100%;animation:sn-shimmer 1.2s ease-in-out infinite}
  @keyframes sn-spin{to{transform:rotate(360deg)}}
  @keyframes sn-shimmer{0%{background-position:200% 0}100%{background-position:-200% 0}}
  .sn-chips{display:flex;gap:6px;flex-wrap:wrap}
  .sn-chip{border:1px solid var(--border,#d1d5db);background:var(--surface,#fff);border-radius:999px;padding:4px 11px;font-size:12px;cursor:pointer;color:var(--text,#0f172a)}
  .sn-chip.active{background:var(--accent,#3b82f6);border-color:var(--accent,#3b82f6);color:#fff}
  .sn-grid{display:grid;grid-template-columns:1.4fr .9fr .7fr .7fr auto;gap:6px;align-items:end}
  .sn-grid label{font-size:11px;color:var(--text-muted,#64748b);display:block;margin-bottom:3px}
  .sn-del{border:0;background:transparent;color:#dc2626;cursor:pointer;padding:3px 6px;border-radius:6px}
  .sn-del:hover{background:#fee2e2}
  .sn-card{border:1px solid var(--border,#e5e7eb);border-radius:10px;padding:10px 12px;display:flex;flex-direction:column;gap:4px;font-size:13px}
  .sn-card-top{display:flex;align-items:center;gap:8px}
  .sn-kv{display:flex;gap:14px;flex-wrap:wrap;color:var(--text-muted,#64748b);font-size:12px}
  .sn-kv b{color:var(--text,#0f172a);font-weight:600}
  .sn-tabs{display:flex;gap:4px;border-bottom:1px solid var(--border,#e5e7eb);padding:0 16px}
  .sn-tab{border:0;background:transparent;padding:10px 12px;font-size:13px;font-weight:600;color:var(--text-muted,#64748b);cursor:pointer;border-bottom:2px solid transparent}
  .sn-tab.active{color:var(--accent,#3b82f6);border-bottom-color:var(--accent,#3b82f6)}
  .sn-count{background:#fee2e2;color:#b91c1c;border-radius:999px;font-size:11px;padding:1px 7px;margin-left:4px}
  /* Product detail > Serial Numbers tab */
  .isn-stats{display:flex;gap:10px;flex-wrap:wrap}
  .isn-stat{flex:1;min-width:120px;border:1px solid var(--border,#e5e7eb);border-radius:10px;padding:10px 12px;display:flex;flex-direction:column;gap:2px}
  .isn-stat b{font-size:20px;color:var(--text,#0f172a)}
  .isn-stat span{font-size:12px;color:var(--text-muted,#64748b)}
  .isn-stat-warn{border-color:#fde68a;background:#fffbeb}
  .isn-stat-warn b{color:#b45309}
  .isn-body{padding:14px}
  .isn-body > .isn-batch:last-child{margin-bottom:0}
  .isn-batch{border:1px solid var(--border,#e5e7eb);border-radius:10px;padding:10px 12px;margin-bottom:10px;display:flex;flex-direction:column;gap:8px}
  .isn-batch-head{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
  .isn-batch-name{font-weight:600;font-size:13px;margin-right:auto}
  .isn-muted{font-size:12px;color:var(--text-muted,#64748b);font-weight:400}
  .isn-pill{font-size:11px;font-weight:600;border-radius:999px;padding:2px 9px}
  .isn-pill-ok{background:#dcfce7;color:#166534}
  .isn-pill-warn{background:#fef3c7;color:#92400e}
  .isn-chips{display:flex;flex-wrap:wrap;gap:6px}
  .isn-chip{display:inline-flex;align-items:center;gap:4px;border:1px solid var(--border,#d1d5db);border-radius:6px;padding:3px 4px 3px 8px;font-size:12px;background:var(--surface,#fff)}
  .isn-chip-transit{background:#fffbeb;border-color:#fde68a;padding-right:8px}
  .isn-code{font-family:ui-monospace,Consolas,monospace;font-weight:600;letter-spacing:.3px}
  .isn-chip-x{border:0;background:transparent;color:var(--text-muted,#94a3b8);cursor:pointer;padding:1px 4px;border-radius:4px;font-size:11px}
  .isn-chip-x:hover{background:#fee2e2;color:#dc2626}
  .isn-missing{display:flex;align-items:center;justify-content:space-between;gap:10px;background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:7px 10px;font-size:12px;color:#92400e}
  .isn-missing .po-btn-primary{font-size:12px;padding:5px 12px}
  .isn-sold-table{table-layout:fixed;border:1px solid var(--border,#e5e7eb);border-radius:10px;border-collapse:separate;border-spacing:0;overflow:hidden}
  .isn-sold-table th,.isn-sold-table td{padding:8px 14px;text-align:left;vertical-align:middle;border-bottom:1px solid var(--border-light,#f1f5f9)}
  .isn-sold-table thead th{background:var(--surface2,#f8fafc);font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.4px;color:var(--text-muted,#64748b)}
  .isn-sold-table tbody tr:last-child td{border-bottom:none}
  .isn-sold-table tbody tr:hover td{background:var(--surface2,#f8fafc)}
  .isn-sold-table th:nth-child(1){width:40%}
  .isn-sold-table th:nth-child(2){width:35%}
  `;
  const styleEl = document.createElement('style');
  styleEl.textContent = css;
  document.head.appendChild(styleEl);

  // One overlay per dialog, built on demand
  function overlay(html, wide = false) {
    const el = document.createElement('div');
    el.className = 'modal-overlay';
    el.style.cssText = 'display:flex;align-items:center;justify-content:center;z-index:2300';
    el.innerHTML = `<div class="sn-shell${wide ? ' sn-wide' : ''}">${html}</div>`;
    document.body.appendChild(el);
    return el;
  }

  function statusBadge(status, label) {
    return `<span class="sn-badge sn-b-${esc(status)}">${esc(label || status)}</span>`;
  }

  // ── Picker (POS cart, invoice line) ──────────────────────────────────────
  let pickOpen = null;

  function pick(product, { exclude = [], title, inUseText = 'is already in the cart.' } = {}) {
    if (pickOpen) return pickOpen; // a second click while open: same dialog
    pickOpen = new Promise(resolve => {
      const excluded = new Set(exclude.map(norm));
      const el = overlay(`
        <div class="sn-head"><i class="fa fa-barcode" style="color:var(--accent)"></i>
          <span>${esc(title || 'Serial number')}</span>
          <span class="sn-sub">${esc(product.name || '')}</span>
          <button class="sn-x" data-act="close" title="Close"><i class="fa fa-xmark"></i></button>
        </div>
        <div class="sn-body">
          <input class="sn-input" data-role="q" placeholder="Scan or type the serial number" autocomplete="off" spellcheck="false">
          <div class="sn-err" data-role="err"></div>
          <div class="sn-hint" data-role="hint"><div class="sn-skel" style="width:180px"></div></div>
          <div class="sn-list" data-role="list"></div>
        </div>
        <div class="sn-foot">
          <button class="po-btn-ghost" data-act="close"><i class="fa fa-xmark"></i> Cancel</button>
          <button class="po-btn-primary" data-act="ok"><i class="fa fa-check"></i> Use serial</button>
        </div>`);

      const q = el.querySelector('[data-role="q"]');
      const listEl = el.querySelector('[data-role="list"]');
      const hint = el.querySelector('[data-role="hint"]');
      const err = el.querySelector('[data-role="err"]');
      let inStock = [];
      let shown = [];
      let active = -1;
      let busy = false;
      let loading = true;

      const done = result => {
        el.remove();
        document.removeEventListener('keydown', onKey, true);
        pickOpen = null;
        resolve(result);
      };
      const showErr = msg => { err.textContent = msg; err.style.display = msg ? 'block' : 'none'; };

      function render() {
        if (loading) {
          shown = [];
          listEl.innerHTML = '<div class="sn-loading"><div class="sn-spinner"></div><span>Loading serial numbers in stock...</span></div>';
          return;
        }
        const needle = norm(q.value);
        shown = inStock.filter(s => !excluded.has(s) && (!needle || s.includes(needle)));
        if (active >= shown.length) active = shown.length - 1;
        listEl.innerHTML = shown.length
          ? shown.slice(0, 300).map((s, i) => `<div class="sn-row sn-pickable${i === active ? ' sn-active' : ''}" data-i="${i}"><i class="fa fa-barcode" style="opacity:.45"></i><span class="sn-code">${esc(s)}</span></div>`).join('')
          : `<div class="sn-empty">${inStock.length ? 'No serial in stock matches.' : 'No serial numbers recorded in stock. Type the serial on the unit.'}</div>`;
        listEl.querySelectorAll('.sn-row').forEach(r => r.addEventListener('click', () => choose(shown[Number(r.dataset.i)])));
      }

      async function choose(value) {
        if (busy) return;
        const serial = norm(value);
        if (!serial) { showErr('Scan or type a serial number.'); q.focus(); return; }
        if (serial.length > 120) { showErr('A serial number can be at most 120 characters.'); return; }
        if (excluded.has(serial)) { showErr(`${serial} ${inUseText}`); q.select(); return; }
        const known = inStock.includes(serial);
        if (!known) {
          busy = true;
          const ok = await appConfirm({
            minimal: true,
            title: 'Serial not in stock list',
            message: `${serial} is not in the list of serial numbers in stock for ${product.name}. Sell it anyway? It will be recorded now.`,
            confirmText: 'Use this serial',
            cancelText: 'Cancel',
          });
          busy = false;
          if (!el.isConnected) return;
          if (!ok) { q.focus(); q.select(); return; }
        }
        done({ serial, isNew: !known });
      }

      function onKey(e) {
        if (!el.isConnected || busy) return;
        if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); done(null); return; }
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
          e.preventDefault();
          if (!shown.length) return;
          active = e.key === 'ArrowDown' ? Math.min(shown.length - 1, active + 1) : Math.max(0, active - 1);
          render();
          listEl.querySelector('.sn-active')?.scrollIntoView({ block: 'nearest' });
          return;
        }
        if (e.key === 'Enter') {
          e.preventDefault(); e.stopPropagation();
          // A scanner types the whole serial then Enter: an exact match wins
          const typed = norm(q.value);
          if (typed) choose(typed);
          else if (active >= 0 && shown[active]) choose(shown[active]);
          else showErr('Scan or type a serial number.');
        }
      }
      document.addEventListener('keydown', onKey, true);

      el.addEventListener('click', e => {
        const act = e.target.closest('[data-act]')?.dataset.act;
        if (act === 'close') done(null);
        else if (act === 'ok') choose(q.value || (active >= 0 ? shown[active] : ''));
        else if (e.target === el) done(null);
      });
      q.addEventListener('input', () => { showErr(''); active = -1; render(); });

      setTimeout(() => q.focus(), 30);
      API.productSerials(product.id, { status: 'in_stock', limit: 2000 }).catch(() => ({ status: 0 })).then(res => {
        if (!el.isConnected) return;
        loading = false;
        if (res?.status === 200) {
          inStock = (res.body?.data || []).map(s => norm(s.serial_number));
          const free = inStock.filter(s => !excluded.has(s)).length;
          hint.textContent = inStock.length
            ? `${free} in stock${res.offline ? ' (saved on this PC)' : ''}. Pick one, or scan the unit.`
            : 'No serial numbers recorded in stock yet. Type or scan the serial on the unit.';
        } else {
          hint.textContent = 'Could not load the serial list. Type or scan the serial on the unit.';
        }
        render();
      });
      render();
    });
    return pickOpen;
  }

  // ── Several serials for one line (goods receipt, branch transfer) ────────
  // mode 'receive': type / scan / paste / generate new serials, at most `max`.
  // mode 'send':    tick exactly `max` of the product's serials in stock.
  // Resolves the list (upper-cased), or null when cancelled.
  let multiOpen = null;

  function multi(product, { mode = 'receive', max = 0, initial = [], branchId = null, title = '', note = '' } = {}) {
    if (multiOpen) return multiOpen;
    multiOpen = new Promise(resolve => {
      const need = Math.max(0, Math.round(Number(max) || 0));
      const send = mode === 'send';
      const el = overlay(`
        <div class="sn-head"><i class="fa fa-barcode" style="color:var(--accent)"></i>
          <span>${esc(title || (send ? 'Serials to send' : 'Serials received'))}</span>
          <span class="sn-sub">${esc(product.name || '')}</span>
          <button class="sn-x" data-act="close" title="Close"><i class="fa fa-xmark"></i></button>
        </div>
        <div class="sn-body">
          <div class="sn-hint" data-role="summary"></div>
          ${send ? `
            <input class="sn-input" data-role="q" placeholder="Scan or search a serial" autocomplete="off" spellcheck="false">
            <div class="sn-list" data-role="list"><div class="sn-empty">Loading...</div></div>`
          : `
            <textarea class="sn-input" data-role="text" placeholder="Scan, type or paste - one per line" spellcheck="false">${esc(initial.join('\n'))}</textarea>
            <details>
              <summary class="sn-hint" style="cursor:pointer">Generate a range</summary>
              <div class="sn-grid" style="margin-top:8px">
                <div><label>Prefix</label><input class="sn-input" data-role="g-prefix" placeholder="MS-"></div>
                <div><label>First number</label><input class="sn-input" data-role="g-start" type="number" min="0" value="1"></div>
                <div><label>How many</label><input class="sn-input" data-role="g-count" type="number" min="1" max="1000" value="${need || 10}"></div>
                <div><label>Digits</label><input class="sn-input" data-role="g-pad" type="number" min="1" max="12" value="4"></div>
                <button class="po-btn-ghost" data-act="gen" style="height:38px"><i class="fa fa-wand-magic-sparkles"></i> Fill</button>
              </div>
            </details>`}
          <div class="sn-err" data-role="err"></div>
        </div>
        <div class="sn-foot">
          <button class="po-btn-ghost" data-act="close"><i class="fa fa-xmark"></i> Cancel</button>
          <button class="po-btn-primary" data-act="ok"><i class="fa fa-check"></i> Done</button>
        </div>`);

      const $q = r => el.querySelector(`[data-role="${r}"]`);
      const err = $q('err');
      const showErr = msg => { err.textContent = msg || ''; err.style.display = msg ? 'block' : 'none'; };
      const chosen = new Set(initial.map(norm).filter(Boolean));
      let inStock = [];

      const done = result => {
        el.remove();
        document.removeEventListener('keydown', onKey, true);
        multiOpen = null;
        resolve(result);
      };
      const typed = () => $q('text').value.split(/[\r\n,;\t]+/).map(norm).filter(Boolean);
      const summary = () => {
        const n = send ? chosen.size : typed().length;
        $q('summary').innerHTML = send
          ? `Tick <b>${need}</b> serial${need === 1 ? '' : 's'} - <b>${n}</b> ticked.`
          : `<b>${n}</b> entered${need ? ` of <b>${need}</b>` : ''}. ${esc(note || 'Leave empty to add them later from the product.')}`;
      };

      function renderList() {
        const needle = norm($q('q').value);
        const shown = inStock.filter(s => !needle || s.includes(needle));
        $q('list').innerHTML = shown.length
          ? shown.slice(0, 500).map(s => `<label class="sn-row sn-pickable"><input type="checkbox" data-sn="${esc(s)}"${chosen.has(s) ? ' checked' : ''}><span class="sn-code">${esc(s)}</span></label>`).join('')
          : `<div class="sn-empty">${inStock.length ? 'No serial matches.' : 'No serial numbers in stock for this product.'}</div>`;
        $q('list').querySelectorAll('input[data-sn]').forEach(cb => cb.addEventListener('change', () => {
          if (cb.checked) chosen.add(cb.dataset.sn); else chosen.delete(cb.dataset.sn);
          showErr(''); summary();
        }));
      }

      function finish() {
        if (send) {
          if (chosen.size !== need) { showErr(`Tick exactly ${need} serial${need === 1 ? '' : 's'}.`); return; }
          done([...chosen]);
          return;
        }
        const list = typed();
        const seen = new Set();
        for (const s of list) {
          if (s.length > 120) { showErr(`${s.slice(0, 30)}... is longer than 120 characters.`); return; }
          if (seen.has(s)) { showErr(`Serial number ${s} is entered twice.`); return; }
          seen.add(s);
        }
        if (need && list.length > need) { showErr(`${list.length} serials entered but the most allowed here is ${need}.`); return; }
        done(list);
      }

      function onKey(e) {
        if (!el.isConnected) return;
        if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); done(null); return; }
        // Send mode: a scanned serial + Enter ticks it
        if (send && e.key === 'Enter' && e.target === $q('q')) {
          e.preventDefault(); e.stopPropagation();
          const s = norm($q('q').value);
          if (!s) return;
          if (!inStock.includes(s)) { showErr(`${s} is not in stock for this product.`); $q('q').select(); return; }
          chosen.add(s); $q('q').value = ''; showErr(''); renderList(); summary();
        }
      }
      document.addEventListener('keydown', onKey, true);

      el.addEventListener('click', e => {
        const act = e.target.closest('[data-act]')?.dataset.act;
        if (act === 'close') done(null);
        else if (act === 'ok') finish();
        else if (act === 'gen') {
          const prefix = $q('g-prefix').value.trim();
          const start  = Math.max(0, parseInt($q('g-start').value, 10) || 0);
          const count  = Math.min(1000, Math.max(1, parseInt($q('g-count').value, 10) || 1));
          const pad    = Math.min(12, Math.max(1, parseInt($q('g-pad').value, 10) || 1));
          const lines  = Array.from({ length: count }, (_, k) => prefix + String(start + k).padStart(pad, '0'));
          const cur = $q('text').value.trim();
          $q('text').value = (cur ? cur + '\n' : '') + lines.join('\n');
          showErr(''); summary();
        } else if (e.target === el) done(null);
      });

      if (send) {
        $q('q').addEventListener('input', renderList);
        API.productSerials(product.id, { status: 'in_stock', limit: 2000, branch_id: branchId || undefined }).then(res => {
          if (!el.isConnected) return;
          if (res.status === 200) inStock = (res.body?.data || []).map(s => norm(s.serial_number));
          else showErr(errMsg(res, 'Could not load the serial list.'));
          renderList();
        });
        setTimeout(() => $q('q').focus(), 30);
      } else {
        $q('text').addEventListener('input', () => { showErr(''); summary(); });
        setTimeout(() => $q('text').focus(), 30);
      }
      summary();
    });
    return multiOpen;
  }

  // ── Product serial numbers dialog ────────────────────────────────────────
  let manageOpen = false;

  function manage(product, { expected = 0, onChange } = {}) {
    if (manageOpen) return;
    manageOpen = true;
    const el = overlay(`
      <div class="sn-head"><i class="fa fa-list-ol" style="color:var(--accent)"></i>
        <span>Serial numbers</span>
        <span class="sn-sub">${esc(product.name || '')}</span>
        <button class="sn-x" data-act="close" title="Close"><i class="fa fa-xmark"></i></button>
      </div>
      <div class="sn-body">
        <div class="sn-hint" data-role="summary">Loading...</div>
        <div>
          <label class="sn-hint" style="display:block;margin-bottom:4px">Add serial numbers of units in stock (scan, type or paste, one per line)</label>
          <textarea class="sn-input" data-role="add" placeholder="MS-1001&#10;MS-1002" spellcheck="false"></textarea>
        </div>
        <details>
          <summary class="sn-hint" style="cursor:pointer">Generate a range (e.g. MS-0001 to MS-0050)</summary>
          <div class="sn-grid" style="margin-top:8px">
            <div><label>Prefix</label><input class="sn-input" data-role="g-prefix" placeholder="MS-"></div>
            <div><label>First number</label><input class="sn-input" data-role="g-start" type="number" min="0" value="1"></div>
            <div><label>How many</label><input class="sn-input" data-role="g-count" type="number" min="1" max="1000" value="${expected > 0 ? Math.round(expected) : 10}"></div>
            <div><label>Digits</label><input class="sn-input" data-role="g-pad" type="number" min="1" max="12" value="4"></div>
            <button class="po-btn-ghost" data-act="gen" style="height:38px"><i class="fa fa-wand-magic-sparkles"></i> Fill</button>
          </div>
        </details>
        <div class="sn-err" data-role="err"></div>
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
          <div class="sn-chips" data-role="chips">
            <button class="sn-chip active" data-status="">All</button>
            <button class="sn-chip" data-status="in_stock">In stock</button>
            <button class="sn-chip" data-status="sold">Sold</button>
            <button class="sn-chip" data-status="in_transit">In transit</button>
          </div>
          <input class="sn-input" data-role="q" placeholder="Search serials" style="flex:1;min-width:140px;padding:6px 10px">
        </div>
        <div class="sn-list" data-role="list"><div class="sn-empty">Loading...</div></div>
      </div>
      <div class="sn-foot">
        <button class="po-btn-ghost" data-act="close"><i class="fa fa-xmark"></i> Close</button>
        <button class="po-btn-primary" data-act="add"><i class="fa fa-plus"></i> Add serials</button>
      </div>`, true);

    const $q = r => el.querySelector(`[data-role="${r}"]`);
    const err = $q('err');
    const showErr = msg => { err.textContent = msg || ''; err.style.display = msg ? 'block' : 'none'; };
    let status = '';
    let searchTimer = null;
    let busy = false;

    const close = () => {
      el.remove();
      document.removeEventListener('keydown', onKey, true);
      manageOpen = false;
    };
    function onKey(e) {
      if (e.key === 'Escape' && el.isConnected && !busy) { e.preventDefault(); e.stopPropagation(); close(); }
    }
    document.addEventListener('keydown', onKey, true);

    async function load() {
      const res = await API.productSerials(product.id, { status, q: $q('q').value.trim(), limit: 1000 });
      if (!el.isConnected) return;
      if (res.status !== 200) {
        $q('list').innerHTML = `<div class="sn-empty">${esc(errMsg(res, 'Could not load serial numbers.'))}</div>`;
        return;
      }
      const m = res.body?.meta || {};
      const c = m.counts || {};
      const stock = Number(m.stock || 0);
      const missing = Math.max(0, Math.round((stock - (c.in_stock || 0)) * 1000) / 1000);
      $q('summary').innerHTML = `<b>${c.in_stock || 0}</b> in stock · <b>${c.sold || 0}</b> sold${c.in_transit ? ` · <b>${c.in_transit}</b> in transit` : ''} · Stock quantity <b>${+stock.toFixed(3)}</b>`
        + (missing > 0 ? ` <span style="color:#b45309">· ${missing} unit${missing === 1 ? '' : 's'} in stock have no serial yet</span>` : '')
        + (m.track_serial === false ? ' <span style="color:#dc2626">· Serial Number Tracking is off for this product</span>' : '');
      const rows = res.body?.data || [];
      $q('list').innerHTML = rows.length
        ? rows.map(s => `<div class="sn-row">
            <span class="sn-code">${esc(s.serial_number)}</span>
            ${statusBadge(s.status, s.status_label)}
            <span class="sn-meta">${s.sold_on ? `Sold on ${esc(s.sold_on)}` : (s.branch_name ? esc(s.branch_name) : '')}</span>
            ${s.status === 'in_stock' ? `<button class="sn-del" data-del="${s.id}" data-code="${esc(s.serial_number)}" title="Remove"><i class="fa fa-trash-can"></i></button>` : '<span style="width:26px"></span>'}
          </div>`).join('')
        : '<div class="sn-empty">No serial numbers yet.</div>';
    }

    el.addEventListener('click', async e => {
      const chip = e.target.closest('.sn-chip');
      if (chip) {
        el.querySelectorAll('.sn-chip').forEach(c => c.classList.toggle('active', c === chip));
        status = chip.dataset.status;
        load();
        return;
      }
      const del = e.target.closest('[data-del]');
      if (del && !busy) {
        busy = true;
        const ok = await appConfirm({ minimal: true, danger: true, title: 'Remove serial number?', message: `Remove ${del.dataset.code}? Only do this if it was added by mistake.`, confirmText: 'Remove', cancelText: 'Cancel' });
        busy = false;
        if (!ok || !el.isConnected) return;
        const res = await API.deleteProductSerial(product.id, del.dataset.del);
        if (res.status === 200) { toast('Serial number removed', 'success'); load(); onChange?.(); }
        else toast(errMsg(res, 'Could not remove the serial number'), 'error');
        return;
      }
      const act = e.target.closest('[data-act]')?.dataset.act;
      if (act === 'close' || e.target === el) { if (!busy) close(); return; }
      if (act === 'gen') {
        const prefix = $q('g-prefix').value;
        const start = Math.max(0, parseInt($q('g-start').value, 10) || 0);
        const count = Math.min(1000, Math.max(1, parseInt($q('g-count').value, 10) || 0));
        const pad = Math.min(12, Math.max(1, parseInt($q('g-pad').value, 10) || 1));
        const lines = [];
        for (let i = 0; i < count; i++) lines.push(prefix + String(start + i).padStart(pad, '0'));
        const ta = $q('add');
        ta.value = (ta.value.trim() ? ta.value.trim() + '\n' : '') + lines.join('\n');
        showErr('');
        return;
      }
      if (act === 'add' && !busy) {
        const list = $q('add').value.split(/[\r\n,;\t]+/).map(norm).filter(Boolean);
        if (!list.length) { showErr('Scan, type or paste at least one serial number.'); $q('add').focus(); return; }
        const dup = list.find((s, i) => list.indexOf(s) !== i);
        if (dup) { showErr(`${dup} is entered twice.`); return; }
        busy = true;
        const btn = el.querySelector('[data-act="add"]');
        btn.disabled = true;
        const res = await API.addProductSerials(product.id, list);
        btn.disabled = false;
        busy = false;
        if (!el.isConnected) return;
        if (res.status === 201 || res.status === 200) {
          $q('add').value = '';
          showErr('');
          toast(res.body?.message || 'Serial numbers added', 'success');
          if (res.body?.meta?.more_than_stock) {
            toast('There are now more serial numbers in stock than the stock quantity. Add the stock too if these units are new.', 'info');
          }
          load();
          onChange?.();
        } else {
          showErr(errMsg(res, 'Could not add the serial numbers.'));
        }
      }
    });
    $q('q').addEventListener('input', () => { clearTimeout(searchTimer); searchTimer = setTimeout(load, 250); });

    setTimeout(() => $q('add').focus(), 30);
    load();
  }

  // ── Serial lookup + flagged offline sales ────────────────────────────────
  let lookupOpen = false;

  function warrantyText(r) {
    if (!r.warranty_type) return null;
    if (r.warranty_type === 'lifetime') return 'Lifetime warranty';
    if (r.warranty_days_left == null) return 'Warranty';
    if (r.warranty_days_left < 0) return `Warranty ended ${r.warranty_expires_at}`;
    return `${r.warranty_days_left} day${r.warranty_days_left === 1 ? '' : 's'} warranty left (until ${r.warranty_expires_at})`;
  }

  function lookup({ q: initial = '' } = {}) {
    if (lookupOpen) return;
    lookupOpen = true;
    const el = overlay(`
      <div class="sn-head"><i class="fa fa-magnifying-glass" style="color:var(--accent)"></i>
        <span>Serial Lookup</span>
        <button class="sn-x" data-act="close" title="Close" style="margin-left:auto"><i class="fa fa-xmark"></i></button>
      </div>
      <div class="sn-tabs">
        <button class="sn-tab active" data-tab="find">Find a serial</button>
        <button class="sn-tab" data-tab="flags">Flagged offline sales <span class="sn-count" data-role="flag-count" style="display:none"></span></button>
      </div>
      <div class="sn-body" data-pane="find">
        <input class="sn-input" data-role="q" placeholder="Scan or type a serial number" autocomplete="off" spellcheck="false" value="${esc(initial)}">
        <div data-role="results"><div class="sn-empty">Type at least 2 characters.</div></div>
      </div>
      <div class="sn-body" data-pane="flags" style="display:none">
        <div class="sn-hint">These sales were made while offline. When they uploaded, their serial number had already been sold on another bill. Enter the serial of the unit that was really sold, or keep it as it is.</div>
        <div data-role="flags"><div class="sn-empty">Loading...</div></div>
      </div>
      <div class="sn-foot"><button class="po-btn-ghost" data-act="close"><i class="fa fa-xmark"></i> Close</button></div>`, true);

    const $q = r => el.querySelector(`[data-role="${r}"]`);
    let timer = null;
    let seq = 0;
    let busy = false;

    const close = () => {
      el.remove();
      document.removeEventListener('keydown', onKey, true);
      lookupOpen = false;
    };
    function onKey(e) {
      if (e.key === 'Escape' && el.isConnected && !busy) { e.preventDefault(); e.stopPropagation(); close(); }
    }
    document.addEventListener('keydown', onKey, true);

    async function search() {
      const q = $q('q').value.trim();
      const mine = ++seq;
      if (q.length < 2) { $q('results').innerHTML = '<div class="sn-empty">Type at least 2 characters.</div>'; return; }
      $q('results').innerHTML = '<div class="sn-empty"><i class="fa fa-spinner fa-spin"></i> Searching...</div>';
      const res = await API.serialLookup(q);
      if (mine !== seq || !el.isConnected) return;
      if (res.status !== 200) { $q('results').innerHTML = `<div class="sn-empty">${esc(errMsg(res, 'Could not search. Serial lookup needs a connection.'))}</div>`; return; }
      const rows = res.body?.data || [];
      $q('results').innerHTML = rows.length ? `<div style="display:flex;flex-direction:column;gap:8px">${rows.map(r => {
        const wty = warrantyText(r);
        const where = r.sale_number ? `Bill <b>${esc(r.sale_number)}</b>` : (r.invoice_number ? `Invoice <b>${esc(r.invoice_number)}</b>` : null);
        return `<div class="sn-card">
          <div class="sn-card-top"><span class="sn-code" style="font-size:14px">${esc(r.serial_number)}</span>${statusBadge(r.status, r.status_label)}
            <span class="sn-meta">${esc(r.product_name || '')}${r.product_sku ? ` · ${esc(r.product_sku)}` : ''}</span></div>
          <div class="sn-kv">
            ${where ? `<span>${where}</span>` : ''}
            ${r.sold_at ? `<span>Sold <b>${esc(new Date(r.sold_at).toLocaleDateString())}</b></span>` : ''}
            ${r.customer_name ? `<span>Customer <b>${esc(r.customer_name)}</b>${r.customer_phone ? ` (${esc(r.customer_phone)})` : ''}</span>` : ''}
            ${r.branch_name ? `<span>Branch <b>${esc(r.branch_name)}</b></span>` : ''}
            ${wty ? `<span style="color:${r.warranty_days_left != null && r.warranty_days_left < 0 ? '#dc2626' : '#0891b2'}"><i class="fa fa-shield-halved"></i> ${esc(wty)}</span>` : ''}
          </div>
        </div>`;
      }).join('')}</div>` : '<div class="sn-empty">No serial number found.</div>';
    }

    async function loadFlags() {
      const res = await API.serialConflicts();
      if (!el.isConnected) return;
      const box = $q('flags');
      if (res.status !== 200) { box.innerHTML = `<div class="sn-empty">${esc(errMsg(res, 'Could not load. This list needs a connection.'))}</div>`; return; }
      const rows = res.body?.data || [];
      const count = $q('flag-count');
      count.textContent = rows.length;
      count.style.display = rows.length ? '' : 'none';
      box.innerHTML = rows.length ? `<div style="display:flex;flex-direction:column;gap:8px">${rows.map(r => `
        <div class="sn-card" data-flag="${r.id}">
          <div class="sn-card-top"><span class="sn-code">${esc(r.serial_number || '')}</span>
            <span class="sn-meta">${esc(r.product_name || '')}</span></div>
          <div class="sn-kv">
            <span>Offline bill <b>${esc(r.sale_number || '')}</b></span>
            ${r.sold_at ? `<span><b>${esc(new Date(r.sold_at).toLocaleString())}</b></span>` : ''}
            ${r.customer_name ? `<span>Customer <b>${esc(r.customer_name)}</b></span>` : ''}
            ${r.first_sold_on ? `<span style="color:#b45309">Already sold on <b>${esc(r.first_sold_on)}</b></span>` : ''}
          </div>
          <div style="display:flex;gap:6px;margin-top:4px">
            <input class="sn-input" data-role="fix-${r.id}" placeholder="Serial of the unit really sold" style="flex:1;padding:6px 10px">
            <button class="po-btn-primary" data-fix="${r.id}" style="padding:6px 12px"><i class="fa fa-check"></i> Correct</button>
            <button class="po-btn-ghost" data-keep="${r.id}" style="padding:6px 12px">Keep as is</button>
          </div>
        </div>`).join('')}</div>` : '<div class="sn-empty">No flagged sales.</div>';
    }

    el.addEventListener('click', async e => {
      const tab = e.target.closest('.sn-tab');
      if (tab) {
        el.querySelectorAll('.sn-tab').forEach(t => t.classList.toggle('active', t === tab));
        el.querySelectorAll('[data-pane]').forEach(p => { p.style.display = p.dataset.pane === tab.dataset.tab ? '' : 'none'; });
        if (tab.dataset.tab === 'flags') loadFlags(); else $q('q').focus();
        return;
      }
      const fix = e.target.closest('[data-fix]');
      const keep = e.target.closest('[data-keep]');
      if ((fix || keep) && !busy) {
        const id = (fix || keep).dataset.fix || (fix || keep).dataset.keep;
        const serial = fix ? norm($q(`fix-${id}`)?.value) : null;
        if (fix && !serial) { toast('Enter the serial number of the unit that was sold', 'info'); $q(`fix-${id}`)?.focus(); return; }
        if (keep) {
          busy = true;
          const ok = await appConfirm({ minimal: true, title: 'Keep the serial as it is?', message: 'The bill keeps its printed serial and the flag is cleared. Stock serials are not changed.', confirmText: 'Keep as is', cancelText: 'Cancel' });
          busy = false;
          if (!ok || !el.isConnected) return;
        }
        busy = true;
        const res = await API.resolveSerialConflict(id, serial);
        busy = false;
        if (res.status === 200) { toast(res.body?.message || 'Done', 'success'); loadFlags(); }
        else toast(errMsg(res, 'Could not save'), 'error');
        return;
      }
      const act = e.target.closest('[data-act]')?.dataset.act;
      if ((act === 'close' || e.target === el) && !busy) close();
    });
    $q('q').addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(search, 250); });
    $q('q').addEventListener('keydown', e => { if (e.key === 'Enter') { clearTimeout(timer); search(); } });

    setTimeout(() => $q('q').focus(), 30);
    if (initial) search();
    // Show the flag count straight away
    API.serialConflicts().then(res => {
      if (!el.isConnected || res.status !== 200) return;
      const n = (res.body?.data || []).length;
      const count = $q('flag-count');
      count.textContent = n;
      count.style.display = n ? '' : 'none';
    });
  }

  window.Serials = { pick, multi, manage, lookup, normalize: norm };
})();
