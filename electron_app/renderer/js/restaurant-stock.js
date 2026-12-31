/* ══════════════════════════════════════════════════════════════════════════
   Restaurant - ingredients thrown away, and counting the real stock.

   window.RstStock.waste(ingredient, onSaved)   one ingredient, with a reason
                                                (null: pick it first, outsourced items too)
   window.RstStock.count(onSaved)               every ingredient: type what you
                                                have, review, save

   A count takes a while and the restaurant keeps selling. So each number is
   kept with the time it was typed, and the server compares it with what the
   system had then. What was typed stays on this PC until it is saved.
   Both need internet: the stock is shared by every till.
   ══════════════════════════════════════════════════════════════════════════ */
(function () {
  'use strict';

  const REASONS = ['Expired', 'Spoiled', 'Dropped or spilled', 'Cooking mistake', 'Staff meal'];
  const OTHER   = 'Other';
  const ONLINE  = 'This needs an internet connection, because your stock is shared by every till. Try again when you are back online.';
  const DRAFT_DAYS = 14;

  let openNow = false; // one window at a time

  const num    = v => { const t = String(v ?? '').trim().replace(',', '.'); return /^\d*\.?\d+$|^\d+\.$/.test(t) ? parseFloat(t) : null; };
  const round3 = n => Math.round(n * 1000) / 1000;
  const qty    = n => round3(n).toLocaleString(undefined, { maximumFractionDigits: 3 });
  const money  = n => formatMoney(n, { currency: _rst.currency || _rstPos.currency });
  const isOffline = res => res.offline || [0, 502, 503, 504].includes(res.status);
  const errorOf   = (res, fallback) => (isOffline(res) ? ONLINE : Object.values(res.body?.errors || {}).flat()[0] || res.body?.message || fallback);

  /** The macOS window. Esc, the close button and a click outside all call onClose. */
  function shell(cls, icon, title, sub, body, footer, onClose) {
    const el = document.createElement('div');
    el.className = 'modal-overlay mac-overlay';
    el.innerHTML = `
      <div class="mac-window rcx-window ${cls}" role="dialog" aria-modal="true" aria-labelledby="rsk-title" data-mac-glide>
        <div class="mac-titlebar">
          <div class="mac-title">
            <span class="mac-title-icon"><i class="fa ${icon}"></i></span>
            <div style="min-width:0"><div class="mac-title-main" id="rsk-title">${escHtml(title)}</div><div class="mac-title-sub">${escHtml(sub)}</div></div>
          </div>
          <div class="mac-win-btns" style="margin-left:auto">
            <button type="button" class="mac-close-btn mac-zoom-btn" data-mac-zoom title="Full screen"><i class="fa fa-expand"></i></button>
            <button type="button" class="mac-close-btn" data-close title="Close (Esc)"><i class="fa fa-xmark"></i></button>
          </div>
        </div>
        ${body}
        <div class="po-aim-footer mac-footer">${footer}</div>
      </div>`;
    document.body.appendChild(el);
    const onKey = e => {
      // Not while a question lies on top of this window
      const question = $('#app-confirm-modal');
      if (e.key !== 'Escape' || (question && question.offsetParent !== null) || question?.style.display === 'flex') return;
      e.stopPropagation();
      onClose();
    };
    document.addEventListener('keydown', onKey, true);
    el.addEventListener('mousedown', e => { if (e.target === el) onClose(); });
    el.addEventListener('click', e => { if (e.target.closest('[data-close]')) onClose(); });
    _rstPoWinShow(el);
    return {
      el,
      remove() {
        document.removeEventListener('keydown', onKey, true);
        _rstPoWinHide(el);
        setTimeout(() => el.remove(), 220);
      },
    };
  }

  /**
   * Swap a window's content: the window glides to its new height and the
   * content slides in (forward from the right, back from the left).
   */
  function glide(win, scroll, draw, forward) {
    const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const from = win.offsetHeight;
    win.style.transition = 'none'; // .mac-window has its own height transition: it would fight this one
    win.style.height = '';
    draw();
    const to = win.offsetHeight;
    scroll.scrollTop = 0;
    scroll.classList.remove('rsk-in-right', 'rsk-in-left');
    if (reduce || from === to) { win.style.transition = ''; return; }
    win.style.height = `${from}px`;
    void win.offsetHeight;
    win.style.transition = 'height .22s ease';
    win.style.height = `${to}px`;
    scroll.classList.add(forward ? 'rsk-in-right' : 'rsk-in-left');
    setTimeout(() => { win.style.transition = ''; win.style.height = ''; }, 240);
  }

  // ── Waste ────────────────────────────────────────────────────────────────
  /**
   * ing: the ingredient. Null = pick it first, in the same window
   * (Restaurant > Wastage > Record waste).
   */
  function waste(ing, onSaved) {
    if (openNow) return;
    openNow = true;
    const ref = crypto.randomUUID(); // the same save sent twice counts once
    const picking = !ing;
    let reason = null, saving = false, step = picking ? 'pick' : 'form';
    let items = null, picked = null, loading = false;

    const close = () => { if (saving) return; openNow = false; win.remove(); };
    const win = shell('rsk-waste', 'fa-trash-can', picking ? 'Record waste' : `Waste - ${ing.name}`,
      picking ? 'Pick what was thrown away' : `${qty(ing.quantity)} ${ing.unit} in stock`,
      '<div class="mac-scroll" data-body></div>',
      `<button type="button" class="po-btn-ghost" data-back>Cancel</button><button type="button" class="po-btn-primary" data-go>${picking ? 'Continue' : 'Record waste'}</button>`, close);

    const { el } = win;
    const box  = el.querySelector('.mac-window'), body = el.querySelector('[data-body]');
    const go   = el.querySelector('[data-go]'), back = el.querySelector('[data-back]');
    const head = el.querySelector('.mac-title-main'), sub = el.querySelector('.mac-title-sub');
    const $in  = sel => body.querySelector(sel);
    const why  = () => (reason === OTHER ? $in('.rri-other').value.trim() : reason);
    const say  = msg => { const e = $in('.rri-error'); if (!e) return; e.textContent = msg || ''; e.style.display = msg ? '' : 'none'; };

    // ── Step 1: which ingredient ──
    function drawPick() {
      head.textContent = 'Record waste';
      sub.textContent  = 'Pick what was thrown away';
      back.textContent = 'Cancel';
      go.textContent   = 'Continue';
      body.innerHTML = `
        <label class="rso-search rsk-pick-search"><i class="fa fa-magnifying-glass"></i><input type="text" data-search placeholder="Search items..." aria-label="Search items"></label>
        <div class="rsk-pick" role="listbox" aria-label="Items" data-list></div>`;
      drawList();
    }

    function drawList() {
      const list = $in('[data-list]');
      if (!list) return;
      if (!items) { list.innerHTML = `<div class="rso-empty">${loading ? '<i class="fa fa-spinner fa-spin"></i> Loading items...' : 'Could not load your items. Close this window and try again.'}</div>`; go.disabled = true; return; }
      const q    = ($in('[data-search]')?.value || '').trim().toLowerCase();
      const rows = items.filter(i => !q || i.name.toLowerCase().includes(q));
      list.innerHTML = rows.length ? rows.map(i => `
        <button type="button" class="rsk-pick-row${picked?.id === i.id ? ' is-picked' : ''}" role="option" aria-selected="${picked?.id === i.id}" data-pick="${i.id}">
          <span class="rsk-pick-name">${escHtml(i.name)}${i.outsourced ? ' <span class="ros-badge">Outsourced</span>' : ''}</span>
          <span class="rsk-pick-stock${i.quantity <= 0 ? ' is-out' : ''}">${i.quantity <= 0 ? 'Out of stock' : `${qty(i.quantity)} ${escHtml(i.unit)}`}</span>
          <span class="rsk-pick-check"><i class="fa fa-check"></i></span>
        </button>`).join('')
        : `<div class="rso-empty">${q ? 'No item with that name.' : 'Nothing to pick yet. Add ingredients in Inventory > Ingredients first.'}</div>`;
      go.disabled = !picked;
    }

    async function loadItems() {
      loading = true;
      drawList();
      const [res, out] = await Promise.all([API.rstIngredients(''), API.rstOutsourceItems()]);
      loading = false;
      if (!el.isConnected) return;
      items = res.status === 200 && Array.isArray(res.body?.data) ? res.body.data : null;
      // Outsourced dishes with a stock: same list, ids of their own ("o5")
      if (items && out.status === 200) {
        items = [...items, ...(out.body?.data?.items || []).filter(d => d.track_stock).map(d => ({
          id: `o${d.id}`, outsourced: d.id, name: d.name, unit: 'pcs', quantity: d.stock, cost_per_unit: d.last_cost || 0,
        }))].sort((a, b) => a.name.localeCompare(b.name));
      }
      if (!items && isOffline(res)) { $in('[data-list]').innerHTML = `<div class="rso-empty">${escHtml(ONLINE)}</div>`; return; }
      drawList();
      $in('[data-search]')?.focus();
    }

    // ── Step 2: how much and why ──
    function drawForm() {
      head.textContent = `Waste - ${ing.name}`;
      sub.textContent  = `${qty(ing.quantity)} ${ing.unit} in stock`;
      back.textContent = picking ? 'Back' : 'Cancel';
      go.textContent   = 'Record waste';
      reason = null;
      body.innerHTML = `
        <label class="rsk-qty"><span>How much was thrown away?</span>
          <span class="rsk-field"><input type="text" inputmode="decimal" data-qty placeholder="0" aria-label="Quantity"><em>${escHtml(ing.unit)}</em></span>
        </label>
        <h3 class="rcx-q">Why?</h3>
        <div class="rri-reasons" role="radiogroup" aria-label="Why?">
          ${[...REASONS, OTHER].map(r => `<button type="button" class="rri-reason" role="radio" aria-checked="false" data-reason="${escHtml(r)}">${escHtml(r)}</button>`).join('')}
        </div>
        <input type="text" class="rst-pos-input rri-other" maxlength="200" placeholder="Type the reason" aria-label="Reason" style="display:none">
        <div class="rsk-sum">
          <div><span>Value</span><b data-value>-</b></div>
          <div><span>Left in stock</span><b data-left>-</b></div>
        </div>
        <div class="co-alert rri-error mac-alert" role="alert" style="display:none"></div>`;
      redraw();
    }

    function redraw() {
      const n = num($in('[data-qty]').value);
      const tooMuch = n !== null && round3(ing.quantity - n) < 0;
      $in('[data-value]').textContent = n > 0 ? (ing.cost_per_unit > 0 ? money(n * ing.cost_per_unit) : 'No cost set') : '-';
      $in('[data-left]').textContent  = n > 0 && !tooMuch ? `${qty(ing.quantity - n)} ${ing.unit}` : '-';
      say(tooMuch ? `You only have ${qty(Math.max(0, ing.quantity))} ${ing.unit} in stock. ${ing.outsourced ? '' : 'If that is wrong, do a stock count first.'}` : '');
      go.disabled = saving || !(n >= 0.001) || tooMuch || !why();
    }

    function toStep(to) {
      if (to === 'form') ing = picked;
      step = to;
      glide(box, body, to === 'form' ? drawForm : drawPick, to === 'form');
      setTimeout(() => (to === 'form' ? $in('[data-qty]') : $in('[data-search]'))?.focus(), 40);
    }

    async function save() {
      if (go.disabled) return;
      const n = round3(num($in('[data-qty]').value));
      saving = true;
      go.disabled = back.disabled = true;
      go.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Saving';
      const res = await (ing.outsourced ? API.rstOutsourceWaste(ing.outsourced, { quantity: n, reason: why(), client_ref: ref }) : API.rstWaste(ing.id, { quantity: n, reason: why(), client_ref: ref }));
      saving = false;
      back.disabled = false;
      go.textContent = 'Record waste';
      if (res.status !== 200 || res.offline) { redraw(); say(errorOf(res, 'Could not record it.')); return; }
      close();
      toast(`${qty(n)} ${ing.unit} of ${ing.name} recorded as waste`, 'success');
      onSaved?.();
    }

    el.addEventListener('input', e => {
      if (step === 'pick') { if (e.target.matches('[data-search]')) drawList(); return; }
      redraw();
    });
    el.addEventListener('keydown', e => {
      if (e.key !== 'Enter' || !e.target.matches('input')) return;
      if (step === 'form') { save(); return; }
      // Enter in the search: the only match, or the one already picked
      const rows = body.querySelectorAll('[data-pick]');
      if (rows.length === 1) picked = items.find(i => String(i.id) === rows[0].dataset.pick);
      if (picked) toStep('form');
    });
    el.addEventListener('dblclick', e => {
      const row = step === 'pick' && e.target.closest('[data-pick]');
      if (row) { picked = items.find(i => String(i.id) === row.dataset.pick); toStep('form'); }
    });
    el.addEventListener('click', e => {
      if (saving) return;
      if (e.target.closest('[data-go]')) { if (step === 'form') save(); else if (picked) toStep('form'); return; }
      if (e.target.closest('[data-back]')) { if (step === 'form' && picking) toStep('pick'); else close(); return; }
      const row = e.target.closest('[data-pick]');
      if (row) {
        picked = items.find(i => String(i.id) === row.dataset.pick);
        body.querySelectorAll('[data-pick]').forEach(b => {
          const on = b === row;
          b.classList.toggle('is-picked', on);
          b.setAttribute('aria-selected', String(on));
        });
        go.disabled = false;
        return;
      }
      const r = e.target.closest('[data-reason]');
      if (!r) return;
      reason = r.dataset.reason;
      body.querySelectorAll('[data-reason]').forEach(b => {
        b.classList.toggle('is-picked', b === r);
        b.setAttribute('aria-checked', String(b === r));
      });
      const other = $in('.rri-other');
      other.style.display = reason === OTHER ? '' : 'none';
      if (reason === OTHER) other.focus();
      redraw();
    });

    if (picking) { drawPick(); loadItems(); }
    else { drawForm(); setTimeout(() => $in('[data-qty]')?.focus(), 60); }
  }

  // ── Stock count: what was typed, kept on this PC ─────────────────────────
  const draftKey = () => `rst-stock-count:${state.config?.business_id || 0}`;
  const newDraft = () => ({ ref: crypto.randomUUID(), hide: false, notes: '', lines: {} }); // lines: id -> { v, at, had }

  function readDraft() {
    try {
      const d = JSON.parse(localStorage.getItem(draftKey()));
      if (!d?.ref) return newDraft();
      const oldest = Date.now() - DRAFT_DAYS * 86400e3;
      Object.keys(d.lines).forEach(id => { if (d.lines[id].at < oldest) delete d.lines[id]; });
      return d;
    } catch { return newDraft(); }
  }
  function keepDraft(d) {
    try { localStorage.setItem(draftKey(), JSON.stringify(d)); } catch { /* storage full: the open window still has it */ }
  }

  // ── Stock count: the window ──────────────────────────────────────────────
  function count(onSaved) {
    if (openNow) return;
    openNow = true;
    const draft = readDraft();
    let items = null, step = 'type', saving = false, timer = null;

    const close = () => {
      if (saving) return;
      clearInterval(timer);
      openNow = false;
      win.remove();
    };
    const win = shell('rsk-count', 'fa-clipboard-check', 'Stock count', 'Type what you really have. Leave the rest empty: it does not change.', `
      <div class="rsk-tools" data-tools>
        <label class="rso-search"><i class="fa fa-magnifying-glass"></i><input type="text" data-search placeholder="Search ingredients..." aria-label="Search ingredients"></label>
        <label class="rsk-hide"><input type="checkbox" data-hide> Hide system numbers</label>
        <button type="button" class="rsk-link" data-clear>Clear all</button>
      </div>
      <div class="mac-scroll rsk-scroll" data-body><div class="rso-empty"><i class="fa fa-spinner fa-spin"></i> Loading ingredients...</div></div>`,
      '<span class="rsk-progress" data-progress></span><button type="button" class="po-btn-ghost" data-second>Close</button><button type="button" class="po-btn-primary" data-first disabled>Review</button>', close);

    const { el } = win;
    const body = el.querySelector('[data-body]'), tools = el.querySelector('[data-tools]');
    const first = el.querySelector('[data-first]'), second = el.querySelector('[data-second]');
    const search = el.querySelector('[data-search]'), hide = el.querySelector('[data-hide]');
    hide.checked = draft.hide;

    const typed   = () => (items || []).filter(i => num(draft.lines[i.id]?.v) !== null);
    const invalid = i => String(draft.lines[i.id]?.v ?? '').trim() !== '' && num(draft.lines[i.id].v) === null;
    const diffOf  = i => round3(num(draft.lines[i.id].v) - draft.lines[i.id].had);

    function diffText(i) {
      const d     = diffOf(i);
      const value = i.cost_per_unit > 0 ? `<small>${money(Math.abs(d) * i.cost_per_unit)}</small>` : '';
      return `<span class="${d < 0 ? 'rsk-bad' : 'rsk-extra'}">${d > 0 ? '+' : ''}${qty(d)} ${escHtml(i.unit)}${value}</span>`;
    }
    function diffHtml(i) {
      if (invalid(i)) return '<span class="rsk-bad">Not a number</span>';
      if (num(draft.lines[i.id]?.v) === null || draft.hide) return '';
      return diffOf(i) ? diffText(i) : '<span class="rsk-ok"><i class="fa fa-check"></i> Matches</span>';
    }

    function footer() {
      const n = typed().length;
      el.querySelector('[data-progress]').textContent = items ? `${n} of ${items.length} counted` : '';
      el.querySelector('[data-clear]').style.visibility = Object.keys(draft.lines).length ? '' : 'hidden';
      first.disabled = saving || !n || (items || []).some(invalid);
    }

    function drawList() {
      const q    = search.value.trim().toLowerCase();
      const rows = items.filter(i => !q || i.name.toLowerCase().includes(q));
      body.innerHTML = rows.length ? `
        <table class="rsk-table${draft.hide ? ' is-blind' : ''}">
          <thead><tr><th>Ingredient</th><th class="r rsk-sys">System has</th><th class="r">You have</th><th class="r rsk-diff">Difference</th></tr></thead>
          <tbody>${rows.map(i => `<tr data-id="${i.id}">
            <td>${escHtml(i.name)}</td>
            <td class="r rsk-sys" data-had>${qty(i.quantity)} ${escHtml(i.unit)}</td>
            <td class="r"><span class="rsk-field"><input type="text" inputmode="decimal" value="${escHtml(String(draft.lines[i.id]?.v ?? ''))}" aria-label="${escHtml(i.name)}: counted"><em>${escHtml(i.unit)}</em></span></td>
            <td class="r rsk-diff" data-diff>${diffHtml(i)}</td>
          </tr>`).join('')}</tbody>
        </table>` : `<div class="rso-empty">${q ? 'No ingredient with that name.' : 'No ingredients yet. Add them in the Ingredients list first.'}</div>`;
      footer();
    }

    function drawReview() {
      const done  = typed();
      const value = i => diffOf(i) * i.cost_per_unit;
      const diffs = done.filter(i => diffOf(i)).sort((a, b) => value(a) - value(b));
      const missing = -diffs.reduce((s, i) => s + Math.min(0, value(i)), 0);
      const extra   = diffs.reduce((s, i) => s + Math.max(0, value(i)), 0);
      body.innerHTML = `
        <div class="rsk-tiles">
          <div><span>Counted</span><b>${done.length} of ${items.length}</b></div>
          <div class="${missing > 0 ? 'bad' : ''}"><span>Missing</span><b>${money(missing)}</b></div>
          <div><span>Extra</span><b>${money(extra)}</b></div>
        </div>
        ${diffs.length ? `<table class="rsk-table">
          <thead><tr><th>Ingredient</th><th class="r">System had</th><th class="r">You have</th><th class="r">Difference</th></tr></thead>
          <tbody>${diffs.map(i => `<tr><td>${escHtml(i.name)}</td><td class="r">${qty(draft.lines[i.id].had)} ${escHtml(i.unit)}</td>
            <td class="r">${qty(num(draft.lines[i.id].v))} ${escHtml(i.unit)}</td><td class="r">${diffText(i)}</td></tr>`).join('')}</tbody></table>`
        : '<div class="rso-empty"><i class="fa fa-circle-check"></i> Everything you counted matches the system.</div>'}
        <label class="rsk-note">Note (optional)<input type="text" class="rst-pos-input" data-notes maxlength="500" value="${escHtml(draft.notes)}" placeholder="For example: freezer only"></label>
        <p class="rsk-hint">Your stock changes to these numbers. Orders served since you typed them are still taken off.</p>
        <div class="co-alert rri-error mac-alert" role="alert" style="display:none"></div>`;
      footer();
    }

    function go(to) {
      step = to;
      const review = to === 'review';
      tools.style.display = review ? 'none' : '';
      first.textContent   = review ? 'Save count' : 'Review';
      second.textContent  = review ? 'Back' : 'Close';
      if (review) drawReview(); else drawList();
      body.scrollTop = 0;
      body.classList.remove('rsk-in-right', 'rsk-in-left');
      void body.offsetWidth; // restart the slide
      body.classList.add(review ? 'rsk-in-right' : 'rsk-in-left');
      setTimeout(() => (review ? first : search).focus(), 40);
    }

    async function save() {
      const lines = typed();
      if (saving || !lines.length) return;
      const error = body.querySelector('.rri-error');
      error.style.display = 'none';
      saving = true;
      first.disabled = second.disabled = true;
      first.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Saving';
      const now = Date.now();
      const res = await API.rstSaveStockCount({
        client_ref: draft.ref,
        notes: draft.notes.trim() || null,
        items: lines.map(i => ({
          ingredient_id: i.id,
          counted: round3(num(draft.lines[i.id].v)),
          seconds_ago: Math.max(0, Math.round((now - draft.lines[i.id].at) / 1000)),
        })),
      });
      saving = false;
      second.disabled = false;
      first.textContent = 'Save count';
      if (res.status !== 201 || res.offline) {
        footer();
        error.textContent = errorOf(res, 'Could not save the count.');
        error.style.display = '';
        error.scrollIntoView({ block: 'nearest' });
        return;
      }
      localStorage.removeItem(draftKey());
      close();
      const d = res.body.data;
      toast(d.different ? `Stock count saved. ${d.different} of ${d.counted} corrected` : `Stock count saved. All ${d.counted} matched`, 'success');
      onSaved?.();
    }

    /** The system numbers move while orders are served. A typed line keeps the number it was compared with. */
    async function refresh() {
      const res = await API.rstIngredients('');
      if (!el.isConnected || saving || res.status !== 200 || !Array.isArray(res.body?.data)) return false;
      if (!items) { items = res.body.data; return true; }
      const fresh = new Map(res.body.data.map(i => [i.id, i.quantity]));
      items.forEach(i => {
        const now = fresh.get(i.id);
        if (now === undefined || now === i.quantity) return;
        i.quantity = now;
        const cell = step === 'type' && body.querySelector(`tr[data-id="${i.id}"] [data-had]`);
        if (cell) cell.textContent = `${qty(now)} ${i.unit}`;
      });
      return true;
    }

    el.addEventListener('input', e => {
      if (e.target === search) { if (items) drawList(); return; }
      if (e.target.matches('[data-notes]')) { draft.notes = e.target.value; keepDraft(draft); return; }
      const row = e.target.closest('tr[data-id]');
      if (!row) return;
      const item = items.find(i => i.id === Number(row.dataset.id));
      if (e.target.value.trim() === '') delete draft.lines[item.id];
      else draft.lines[item.id] = { v: e.target.value, at: Date.now(), had: item.quantity };
      keepDraft(draft);
      row.querySelector('[data-diff]').innerHTML = diffHtml(item);
      footer();
    });
    hide.addEventListener('change', () => { draft.hide = hide.checked; keepDraft(draft); if (items) drawList(); });
    // Enter goes down the list, like a spreadsheet
    el.addEventListener('keydown', e => {
      const row = e.key === 'Enter' && e.target.closest('tr[data-id]');
      if (!row) return;
      e.preventDefault();
      const next = row.nextElementSibling?.querySelector('input');
      if (next) { next.focus(); next.select(); } else if (!first.disabled) first.focus();
    });
    first.addEventListener('click', () => (step === 'type' ? go('review') : save()));
    second.addEventListener('click', () => (step === 'type' ? close() : go('type')));
    let asking = false;
    el.querySelector('[data-clear]').addEventListener('click', async () => {
      if (asking) return;
      asking = true;
      const ok = await appConfirm({ minimal: true, danger: true, title: 'Clear all numbers?', message: 'What you typed in this count is lost.', confirmText: 'Clear all', cancelText: 'Cancel' });
      asking = false;
      if (!ok || !el.isConnected) return;
      Object.assign(draft, newDraft(), { hide: draft.hide });
      localStorage.removeItem(draftKey());
      drawList();
    });

    footer();
    refresh().then(ok => {
      if (!el.isConnected) return;
      if (!ok) { body.innerHTML = '<div class="rso-empty">Could not load your ingredients. Close this window and try again.</div>'; return; }
      drawList();
      search.focus();
      timer = setInterval(refresh, 15000);
      if (typed().length) toast('Continuing the count you started', 'info');
    });
  }

  window.RstStock = { waste, count };
})();
