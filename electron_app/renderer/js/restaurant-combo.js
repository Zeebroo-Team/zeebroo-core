/* ─────────────────────────────────────────────────────────────────────────────
   Combos / set meals: a dish made of other dishes, one picked from each part.
     "Lunch Set" = Main: Kottu or Fried Rice + Drink: Tea or Coke (+50)
   A part with one dish is always in it. The combo has the price; a choice can
   add to it. The kitchen gets the real dishes (each to its own station).

   window.RstCombo
     editor.load(item)   menu item window: fill the Combo tab
     editor.collect()    groups ready to save, or { error }
     editor.save(id)     save them after the item itself
     pick(item)          till: choose the dishes, resolves a pick or null
     isOut(item)         sold out itself, or a part that has nothing left
     outPart(item)       the name of the sold out part, or ''
     flat(items)         order lines for the kitchen: a combo becomes its dishes
   ───────────────────────────────────────────────────────────────────────────── */
(function () {
  const money = v => formatMoney(v, { currency: (typeof _rstPos !== 'undefined' && _rstPos.currency) || _rst.currency });
  const sold  = id => !!window.RstSoldOut?.isSold(id);

  // ── Menu item window: Combo tab ───────────────────────────────────────────
  const E = { on: false, was: false, groups: [], dishes: [], selfId: null, loaded: false };

  async function load(item) {
    E.selfId = item?.id || null;
    E.groups = (item?.combo_groups || []).map(g => ({
      id: g.id, name: g.name,
      choices: (g.choices || []).map(c => ({ menu_item_id: +c.menu_item_id, price: +c.price || 0 })),
    }));
    E.on = E.was = E.groups.length > 0;
    E.loaded = false;
    render();
    const res = await API.rstComboDishes();
    if (res.status === 200) E.dishes = (res.body?.data || []).filter(d => d.id !== E.selfId);
    E.loaded = true;
    render();
  }

  const dishName = id => E.dishes.find(d => d.id === id)?.name || 'Dish no longer on the menu';

  function render() {
    const box = $('#rst-mi-combo-body');
    if (!box) return;
    $('#rst-mi-combo-on').checked = E.on;
    // A combo has its parts instead of options
    const optTab = $('.rst-mi-right-tab[data-tab="opts"]');
    if (optTab) optTab.style.display = E.on ? 'none' : '';
    $('#rst-mi-combo-add').style.display = E.on ? '' : 'none';
    if (!E.on) {
      box.innerHTML = `<div class="rst-mi-opt-empty"><i class="fa fa-layer-group"></i>
        <p>Turn this on to sell a set meal, such as a <strong>Lunch Set</strong> with a main and a drink. The kitchen gets the dishes in it.</p></div>`;
      return;
    }
    if (!E.groups.length) E.groups.push({ id: null, name: '', choices: [] });

    const searchPh = E.loaded ? (E.dishes.length ? 'Search dishes to add...' : 'Add some dishes to the menu first') : 'Loading dishes...';
    box.innerHTML = `<p class="rcb-hint">A part with one dish is always in the combo. With more dishes, the cashier picks one.</p>` +
      E.groups.map((g, gi) => `
      <div class="rst-mi-opt-group" data-gi="${gi}">
        <div class="rst-mi-opt-group-head">
          <input type="text" class="rst-mi-opt-gname rcb-gname" data-gi="${gi}" value="${escHtml(g.name)}" placeholder="Part name, e.g. Main or Drink" maxlength="60">
          <button type="button" class="rst-mi-ingr-rm rcb-grm" data-gi="${gi}" title="Remove part"><i class="fa fa-trash"></i></button>
        </div>
        <div class="rst-mi-opt-choices">
          ${g.choices.map((c, ci) => `
            <div class="rcb-choice">
              <span class="rcb-dish" title="${escHtml(dishName(c.menu_item_id))}">${escHtml(dishName(c.menu_item_id))}</span>
              <label class="rcb-extra" title="Extra price for this choice">
                <span>+</span>
                <input type="number" class="rcb-price" data-gi="${gi}" data-ci="${ci}" value="${c.price || ''}" placeholder="0.00" min="0" step="any">
              </label>
              <button type="button" class="rst-mi-ingr-rm rcb-crm" data-gi="${gi}" data-ci="${ci}" title="Remove dish"><i class="fa fa-xmark"></i></button>
            </div>`).join('')}
          <div class="rcb-find">
            <i class="fa fa-magnifying-glass"></i>
            <input type="text" class="rcb-search" data-gi="${gi}" placeholder="${searchPh}" autocomplete="off" ${E.loaded && E.dishes.length ? '' : 'disabled'}>
          </div>
          <div class="rcb-dd" data-gi="${gi}" hidden></div>
        </div>
      </div>`).join('');

    const g = el => E.groups[+el.dataset.gi];
    box.querySelectorAll('.rcb-gname').forEach(i => i.addEventListener('input', () => { g(i).name = i.value; }));
    box.querySelectorAll('.rcb-price').forEach(i => i.addEventListener('input', () => {
      g(i).choices[+i.dataset.ci].price = Math.max(0, parseFloat(i.value) || 0);
    }));
    box.querySelectorAll('.rcb-crm').forEach(b => b.addEventListener('click', () => { g(b).choices.splice(+b.dataset.ci, 1); render(); }));
    box.querySelectorAll('.rcb-grm').forEach(b => b.addEventListener('click', () => { E.groups.splice(+b.dataset.gi, 1); render(); }));
    box.querySelectorAll('.rcb-search').forEach(wireSearch);
  }

  // ── Dish search: type to filter, click / Enter to add ─────────────────────
  function wireSearch(inp) {
    const gi = +inp.dataset.gi;
    const dd = inp.closest('.rst-mi-opt-group').querySelector('.rcb-dd');
    let hits = [], cur = 0;

    const show = () => {
      const q = inp.value.trim().toLowerCase();
      const taken = new Set(E.groups[gi].choices.map(c => c.menu_item_id));
      hits = E.dishes.filter(d => !taken.has(d.id) &&
        (!q || d.name.toLowerCase().includes(q) || (d.category || '').toLowerCase().includes(q)));
      cur = 0;
      dd.innerHTML = hits.length
        ? hits.map((d, i) => `<div class="rcb-dd-row${i === 0 ? ' is-cur' : ''}" data-i="${i}">
            <span class="rcb-dd-name">${escHtml(d.name)}</span>
            ${d.category ? `<span class="rcb-dd-cat">${escHtml(d.category)}</span>` : ''}
          </div>`).join('')
        : `<div class="rcb-dd-none">${q ? 'No dishes match' : 'Every dish is already in this part'}</div>`;
      dd.hidden = false;
    };
    const hide = () => { dd.hidden = true; };
    const mark = i => {
      const rows = dd.querySelectorAll('.rcb-dd-row');
      if (!rows.length) return;
      cur = (i + rows.length) % rows.length;
      rows.forEach((r, k) => r.classList.toggle('is-cur', k === cur));
      rows[cur].scrollIntoView({ block: 'nearest' });
    };
    const add = i => {
      const d = hits[i];
      if (!d) return;
      E.groups[gi].choices.push({ menu_item_id: d.id, price: 0 });
      render();
      // Keep typing to add the next dish to the same part
      $(`#rst-mi-combo-body .rcb-search[data-gi="${gi}"]`)?.focus();
    };

    inp.addEventListener('focus', show);
    inp.addEventListener('input', show);
    inp.addEventListener('blur', () => setTimeout(hide, 120));
    inp.addEventListener('keydown', e => {
      if (e.key === 'ArrowDown')      { e.preventDefault(); dd.hidden ? show() : mark(cur + 1); }
      else if (e.key === 'ArrowUp')   { e.preventDefault(); mark(cur - 1); }
      else if (e.key === 'Enter')     { e.preventDefault(); if (!dd.hidden) add(cur); }
      else if (e.key === 'Escape' && !dd.hidden) { e.preventDefault(); e.stopPropagation(); hide(); }
    });
    // mousedown, not click: runs before the input's blur hides the list
    dd.addEventListener('mousedown', e => {
      const row = e.target.closest('.rcb-dd-row');
      e.preventDefault();
      if (row) add(+row.dataset.i);
    });
  }

  /** Groups ready to save, or { error }. Off = no groups (a plain dish). */
  function collect() {
    if (!E.on) return { groups: [] };
    const out = [];
    for (const g of E.groups) {
      const name = (g.name || '').trim();
      if (!g.choices.length) {
        if (!name) continue; // untouched blank part
        return { error: `Add at least one dish to "${name}".` };
      }
      if (!name && g.choices.length > 1) return { error: 'Give every part with a choice a name, such as Main or Drink.' };
      out.push({ id: g.id || null, name, choices: g.choices.map(c => ({ menu_item_id: c.menu_item_id, price: c.price || 0 })) });
    }
    if (!out.length) return { error: 'Add the dishes that come in this combo.' };
    return { groups: out };
  }

  /** After the item is saved. Resolves null when fine, or an error message. */
  async function save(id, groups) {
    if (!groups.length && !E.was) return null; // a plain dish, and it was one before: nothing to save
    const res = await API.rstSaveMenuItemCombo(id, groups);
    if (res.status === 200) return null;
    return res.body?.errors ? Object.values(res.body.errors).flat()[0] : (res.body?.message || 'Could not save the combo.');
  }

  function wireEditor() {
    $('#rst-mi-combo-on')?.addEventListener('change', e => { E.on = e.target.checked; render(); });
    $('#rst-mi-combo-add')?.addEventListener('click', () => {
      E.groups.push({ id: null, name: '', choices: [] });
      render();
      const names = $$('#rst-mi-combo-body .rcb-gname');
      names[names.length - 1]?.focus();
    });
  }

  // ── Till: pick the dishes ─────────────────────────────────────────────────
  // Parts with nothing left to pick: a fixed dish sold out, or every choice
  function outPart(item) {
    const g = (item.combo_groups || []).find(g => g.choices.length && g.choices.every(c => sold(c.menu_item_id)));
    if (!g) return '';
    return g.choices.length === 1 ? g.choices[0].name : g.name;
  }

  const isOut = item => sold(item.id) || !!outPart(item);

  let open = false;
  /** Resolves { optionIds: [], comboPicks, comboItems, label, delta, sig } or null. */
  function pick(item) {
    if (open) return Promise.resolve(null);
    open = true;
    const groups = item.combo_groups || [];

    return new Promise(resolve => {
      const el = document.createElement('div');
      el.className = 'modal-overlay mac-overlay';
      el.innerHTML = `
        <div class="mac-window rst-opt-window rcb-window" tabindex="-1">
          <div class="mac-titlebar">
            <div class="mac-title">
              <span class="mac-title-icon"><i class="fa fa-layer-group"></i></span>
              <div style="min-width:0">
                <div class="mac-title-main">${escHtml(item.name)}</div>
                <div class="mac-title-sub">${money(item.price)}</div>
              </div>
            </div>
            <div class="mac-win-btns" style="margin-left:auto">
              <button type="button" class="mac-close-btn" data-rcb-cancel title="Close (Esc)"><i class="fa fa-xmark"></i></button>
            </div>
          </div>
          <div class="mac-scroll rst-opt-body">
            ${groups.map((g, gi) => {
              const fixed = g.choices.length === 1;
              return `
              <div class="rss-group-title rst-opt-gtitle">
                <span>${escHtml(g.name)}</span><span class="rst-opt-hint" data-hint="${gi}">${fixed ? 'Included' : 'Pick 1'}</span>
              </div>
              <div class="rss-group">
                ${g.choices.map(c => {
                  const out = sold(c.menu_item_id);
                  return `
                  <label class="rss-row rss-check rst-opt-row${fixed ? ' rcb-fixed' : ''}">
                    <span class="rss-row-lbl">
                      <input type="radio" name="rcb-${gi}" data-g="${gi}" value="${c.menu_item_id}" ${fixed && !out ? 'checked' : ''} ${fixed || out ? 'disabled' : ''}>
                      ${escHtml(c.name)}${out ? ' <span class="rcb-out">Sold out</span>' : ''}
                    </span>
                    <span class="rss-dim">${c.price ? '+' + money(c.price) : ''}</span>
                  </label>`;
                }).join('')}
              </div>`;
            }).join('')}
          </div>
          <div class="po-aim-footer mac-footer">
            <button type="button" class="po-btn-ghost" data-rcb-cancel>Cancel</button>
            <button type="button" class="po-btn-primary" id="rcb-add" disabled><i class="fa fa-plus"></i> Add</button>
          </div>
        </div>`;
      document.body.appendChild(el);

      const addBtn = el.querySelector('#rcb-add');
      const chosen = () => groups.map((g, gi) => {
        const id = +(el.querySelector(`[data-g="${gi}"]:checked`)?.value || 0);
        return g.choices.find(c => c.menu_item_id === id) || null;
      });
      const refresh = () => {
        const sel = chosen();
        const ok  = sel.every(Boolean);
        const delta = sel.reduce((a, c) => a + (c?.price || 0), 0);
        groups.forEach((g, gi) => el.querySelector(`[data-hint="${gi}"]`)?.classList.toggle('is-missing', !sel[gi]));
        addBtn.disabled = !ok;
        addBtn.innerHTML = `<i class="fa fa-plus"></i> Add &middot; ${money(item.price + delta)}`;
        return { ok, sel, delta };
      };
      const finish = result => {
        open = false;
        el.classList.remove('mac-in');
        el.classList.add('mac-out');
        setTimeout(() => el.remove(), 190);
        resolve(result);
      };
      const add = () => {
        const { ok, sel, delta } = refresh();
        if (!ok) return;
        const picks = groups.map((g, gi) => ({ group_id: g.id, menu_item_id: sel[gi].menu_item_id }));
        finish({
          optionIds:  [],
          comboPicks: picks,
          comboItems: groups.map((g, gi) => ({ menu_item_id: sel[gi].menu_item_id, name: sel[gi].name, group: g.name })),
          label:      sel.map(c => c.name).join(', '),
          delta:      Math.round(delta * 100) / 100,
          sig:        'c' + picks.map(p => p.menu_item_id).join('.'),
        });
      };

      el.addEventListener('change', refresh);
      el.addEventListener('mousedown', e => { if (e.target === el) finish(null); });
      el.addEventListener('keydown', e => {
        if (e.key === 'Escape') { e.stopPropagation(); finish(null); }
        if (e.key === 'Enter') { e.preventDefault(); add(); }
      });
      el.querySelectorAll('[data-rcb-cancel]').forEach(b => b.addEventListener('click', () => finish(null)));
      addBtn.addEventListener('click', add);

      refresh();
      el.style.display = 'flex';
      el.classList.add('mac-in');
      el.querySelector('.mac-window').focus();
      // Nothing to choose (every part fixed): Add is one click away
      if (!addBtn.disabled) addBtn.focus();
    });
  }

  // ── Kitchen: a combo is its dishes ────────────────────────────────────────
  function flat(items) {
    return (items || []).flatMap(i => (i.combo_items?.length
      ? i.combo_items.map(p => ({ ...p, combo_name: i.name, notes: p.notes || i.notes || null }))
      : [i]));
  }

  window.RstCombo = { editor: { load, collect, save }, pick, isOut, outPart, flat };
  wireEditor();
})();
