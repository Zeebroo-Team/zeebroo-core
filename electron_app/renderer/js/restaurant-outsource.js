'use strict';

// Restaurant outsourced items: dishes bought ready made (rolls, cakes). The
// Outsourced tab of the menu item window, the stock left on the POS, the
// GRN window and sending things back to the supplier (also for hotel items).
// Server side: Modules/Restaurant OutsourceStockService / OutsourceGrnService.
// The stock is shared by every till, so GRNs and returns need internet.
window.RstOutsource = (() => {
  const ONLINE = 'This needs an internet connection, because your stock is shared by every till. Try again when you are back online.';
  const TZ = Intl.DateTimeFormat().resolvedOptions().timeZone || '';

  const round3 = n => Math.round((Number(n) || 0) * 1000) / 1000;
  const round2 = n => Math.round((Number(n) || 0) * 100) / 100;
  const qty    = n => round3(n).toLocaleString(undefined, { maximumFractionDigits: 3 });
  const money  = n => formatMoney(n, { currency: _rst.currency || window._activeSession?.currency || '' });
  const isOffline = res => res.offline || [0, 502, 503, 504].includes(res.status);
  const errorOf   = (res, fallback) => (isOffline(res) ? ONLINE : Object.values(res.body?.errors || {}).flat()[0] || res.body?.message || fallback);

  const pad = n => String(n).padStart(2, '0');
  const iso = d => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
  const addDays = (day, n) => { const d = new Date(`${day}T12:00:00`); d.setDate(d.getDate() + n); return iso(d); };
  const niceDay = day => new Date(`${day}T12:00:00`).toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' });

  // ── Stock on the tills ───────────────────────────────────────────────────
  const dishById = id => [..._rst.menuCats.flatMap(c => c.items || []), ...(_rst.looseItems || [])].find(i => i.id === id) || null;

  /** What is left of a dish, or null when it is not counted. The poll of the sold out list keeps it fresh. */
  function left(dish) {
    if (!dish?.outsourced || dish.outsourced.stock === null) return null;
    return window.RstSoldOut?.stockOf(dish.id) ?? dish.outsourced.stock;
  }

  /** "12 left" for a dish card; '' when there is nothing to say. */
  function tag(dish) {
    const n = left(dish);
    if (n === null) return '';
    return `<span class="ros-left${n <= 0 ? ' is-none' : ''}">${n <= 0 ? 'None left' : `${escHtml(qty(n))} left`}</span>`;
  }

  /** Does a dish skip the kitchen? (outsourced, with "Send to kitchen" off) */
  const skips = id => dishById(id)?.outsourced?.kitchen === false;

  const partsOf = (id, picks) => (picks?.length ? picks.map(p => p.menu_item_id) : [id]);

  /**
   * One more of a dish (or combo) on an order that is not sent yet: is there enough?
   * lines: the unsent lines. False when it may not be sold, a warning when it is the last.
   */
  function canAdd(id, picks, lines) {
    const inCart = part => lines.reduce((n, l) => n + partsOf(l.id || l.menuItemId, l.comboPicks).filter(p => p === part).length * l.qty, 0);
    const parts  = partsOf(id, picks);
    for (const part of new Set(parts)) {
      const dish = dishById(part);
      const have = left(dish);
      if (have === null) continue;
      const before = inCart(part);
      const after  = before + parts.filter(p => p === part).length;
      if (after <= have) continue;
      if (!dish.outsourced.oversell) {
        toast(have <= 0 ? `${dish.name} is out of stock.` : `Only ${qty(have)} ${dish.name} left.`, 'info');
        return false;
      }
      // Say it once per order, not on every tap
      if (before <= Math.max(0, have)) {
        toast(have <= 0 ? `No ${dish.name} left in stock. You can still sell it.` : `That is more ${dish.name} than the ${qty(have)} in stock.`, 'info');
      }
    }
    return true;
  }

  // ── Menu item window: Outsourced tab ─────────────────────────────────────
  const mi = { seq: 0, suppliers: null, supplierId: null };
  const switchRow = (id, title, sub) => `
    <label class="rcb-switch">
      <span class="rcb-switch-text"><strong>${title}</strong><small>${sub}</small></span>
      <input type="checkbox" id="${id}" class="rcb-toggle" role="switch">
    </label>`;

  function miBuild() {
    const box = $('#ros-mi-body');
    if (!box || box.children.length) return;
    box.innerHTML = `
      ${switchRow('ros-mi-on', 'This item is outsourced', 'You buy it ready made from a supplier, such as rolls or cakes')}
      <div id="ros-mi-more">
        ${switchRow('ros-mi-kitchen', 'Send to kitchen', 'Turn on if the kitchen has to heat or plate it')}
        ${switchRow('ros-mi-track', 'Track stock', 'Receiving adds to the stock and selling takes from it')}
        <div id="ros-mi-stock-opts">
          ${switchRow('ros-mi-oversell', 'Allow selling when out of stock', 'The till gives a warning but still sells it')}
          <div class="ros-fields">
            <label><span>Expires after</span><span class="ros-unit"><input type="number" class="rt-form-input" id="ros-mi-expiry" min="0" max="3650" step="1" placeholder="Never" data-wheel-blur><em>days</em></span></label>
            <label><span>Low stock alert at</span><input type="number" class="rt-form-input" id="ros-mi-low" min="0" step="any" placeholder="No alert" data-wheel-blur></label>
          </div>
          <p class="rds-hint" id="ros-mi-expiry-note"></p>
        </div>
        <div class="ros-fields is-one">
          <label><span>Usual supplier</span><select class="rt-form-input" id="ros-mi-supplier"></select></label>
        </div>
        <p class="rds-hint" id="ros-mi-stock"></p>
      </div>
      <div class="rst-mi-opt-empty" id="ros-mi-off"><i class="fa fa-truck-ramp-box"></i>
        <p>Turn this on for food you do not cook yourself. You add its stock with <strong>Outsource GRN</strong>.</p></div>`;
    window.SearchSelect?.enhance(box.querySelector('#ros-mi-supplier'), { search: true, searchText: 'Search suppliers...', emptyText: 'No suppliers found' });
    box.addEventListener('change', e => {
      // Ready-made food normally goes straight to the customer
      if (e.target.id === 'ros-mi-on' && e.target.checked) $('#ros-mi-kitchen').checked = false;
      if (e.target.id === 'ros-mi-supplier') mi.supplierId = Number(e.target.value) || null;
      miSync();
    });
    box.addEventListener('input', miSync);
    $('#rst-mi-combo-on')?.addEventListener('change', miSync);
  }

  function miSync() {
    const on = $('#ros-mi-on').checked, track = $('#ros-mi-track').checked;
    $('#ros-mi-more').style.display = on ? '' : 'none';
    $('#ros-mi-off').style.display  = on ? 'none' : '';
    $('#ros-mi-stock-opts').style.display = track ? '' : 'none';
    const days = $('#ros-mi-expiry').value;
    $('#ros-mi-expiry-note').textContent = days === '' ? 'Leave the days empty if it does not expire.'
      : Number(days) === 0 ? 'It can be sold on the day it is received. What is left goes to Wastage.'
      : `Received today, it can be sold until the end of ${Number(days) === 1 ? 'tomorrow' : niceDay(addDays(iso(new Date()), Number(days)))}. What is left goes to Wastage.`;
  }

  function miSuppliers() {
    const list = mi.suppliers || [];
    // Until the list is here keep the one that was saved
    const gone = mi.supplierId && !list.some(s => s.id === mi.supplierId);
    $('#ros-mi-supplier').innerHTML = '<option value="">None</option>'
      + (gone ? `<option value="${mi.supplierId}">${mi.suppliers ? 'Supplier no longer listed' : 'Loading...'}</option>` : '')
      + list.map(s => `<option value="${s.id}">${escHtml(s.name)}</option>`).join('');
    $('#ros-mi-supplier').value = mi.supplierId ? String(mi.supplierId) : '';
  }

  async function miLoad(item) {
    miBuild();
    const seq = ++mi.seq;
    const on  = !!item?.is_outsourced;
    $('#ros-mi-on').checked       = on;
    $('#ros-mi-kitchen').checked  = on ? !!item.send_to_kitchen : false;
    $('#ros-mi-track').checked    = item?.outsource_track_stock ?? true;
    $('#ros-mi-oversell').checked = item?.outsource_oversell ?? true;
    $('#ros-mi-expiry').value     = item?.outsource_expiry_days ?? '';
    $('#ros-mi-low').value        = item?.outsource_low_stock ?? '';
    $('#ros-mi-stock').textContent = item?.outsource_stock != null ? `In stock now: ${qty(item.outsource_stock)}` : '';
    mi.supplierId = item?.outsource_supplier_id ?? null;
    miSuppliers();
    miSync();
    const res = await API.rstOutsourceItems();
    if (seq !== mi.seq || res.status !== 200) return;
    mi.suppliers = res.body?.data?.suppliers || [];
    miSuppliers();
  }

  /** {body} to save with the dish, or {error}. */
  function miCollect() {
    if (!$('#ros-mi-on').checked) return { body: { is_outsourced: false } };
    if ($('#rst-mi-combo-on')?.checked) return { error: 'A combo cannot be outsourced. Switch one of the two off. The dishes inside a combo can be outsourced.' };
    const days = $('#ros-mi-expiry'), low = $('#ros-mi-low');
    if (days.validity.badInput || (days.value !== '' && !(Number.isInteger(Number(days.value)) && Number(days.value) >= 0 && Number(days.value) <= 3650))) {
      return { error: 'Enter the expiry as whole days, or leave it empty.' };
    }
    if (low.validity.badInput || Number(low.value) < 0) return { error: 'The low stock alert must be 0 or more, or empty.' };
    return { body: {
      is_outsourced:         true,
      send_to_kitchen:       $('#ros-mi-kitchen').checked,
      outsource_track_stock: $('#ros-mi-track').checked,
      outsource_oversell:    $('#ros-mi-oversell').checked,
      outsource_expiry_days: days.value === '' ? null : Number(days.value),
      outsource_low_stock:   low.value === '' ? null : round3(low.value),
      outsource_supplier_id: mi.supplierId,
    } };
  }

  /** Badge on a Menu Items card. */
  function miBadge(item) {
    if (!item.is_outsourced) return '';
    const n = item.outsource_stock;
    return `<span class="ros-badge${n !== null && n <= 0 ? ' is-none' : ''}"><i class="fa fa-truck-ramp-box"></i> Outsourced${n === null ? '' : n <= 0 ? ' - none left' : ` - ${escHtml(qty(n))} left`}</span>`;
  }

  // ── Windows ──────────────────────────────────────────────────────────────
  const canBuy = () => hasFeature('restaurant') && (hasMemberPerm('rst_ingredients') || (hasFeature('stock_management') && hasMemberPerm('inv_purchasing')));

  function shell(cls, icon, title, body, footer, onClose) {
    const el = document.createElement('div');
    el.className = 'modal-overlay mac-overlay';
    el.style.display = 'none';
    el.innerHTML = `
      <div class="mac-window ${cls}" role="dialog" aria-modal="true" aria-label="${escAttr(title)}" tabindex="-1" data-mac-glide>
        <div class="mac-titlebar">
          <button type="button" class="mac-close-btn ros-top-back" data-top-back title="Back" aria-label="Back" style="display:none"><i class="fa fa-arrow-left"></i></button>
          <div class="mac-title">
            <span class="mac-title-icon"><i class="fa ${icon}"></i></span>
            <div style="min-width:0"><div class="mac-title-main">${escHtml(title)}</div></div>
          </div>
          <div class="mac-win-btns" style="margin-left:auto">
            <button type="button" class="mac-close-btn mac-zoom-btn" data-mac-zoom title="Full screen"><i class="fa fa-expand"></i></button>
            <button type="button" class="mac-close-btn" data-close data-mac-close title="Close (Esc)"><i class="fa fa-xmark"></i></button>
          </div>
        </div>
        <div class="mac-scroll ros-body">${body}</div>
        <div class="po-aim-footer mac-footer">${footer}</div>
      </div>`;
    document.body.appendChild(el);
    el.addEventListener('mousedown', e => { if (e.target === el) onClose(); });
    el.addEventListener('click', e => {
      if (e.target.closest('[data-close]')) onClose();
      // The arrow at the top does the same as Back in the footer
      else if (e.target.closest('[data-top-back]')) el.querySelector('.mac-footer [data-back]')?.click();
    });
    _rstPoWinShow(el);
    return { el, remove() { _rstPoWinHide(el); setTimeout(() => el.remove(), 220); } };
  }

  // What the GRN window shows. The hotel opens it with its own items, see HotelPurchases in hotel-purchases.js.
  const DISHES = {
    icon: 'fa-truck-ramp-box', title: 'Outsourced GRNs', newTitle: 'New outsourced GRN', newButton: 'New GRN', saveButton: 'Save GRN', word: ['GRN', 'GRNs'], itemKey: 'menu_item_id',
    empty: ['No outsourced GRNs yet', 'Press New GRN when a supplier brings ready-made food.'],
    noItems: { title: 'No outsourced items yet', text: 'Open a dish in Menu Items, go to its Outsourced tab and switch it on.', button: 'Open Menu Items',
      canOpen: () => hasMemberPerm('rst_menu'), open: () => { activateTab('restaurant'); switchRstView('menu-items'); } },
    ask: 'What did the supplier bring?', searchLabel: 'Search outsourced items', noMatch: 'No outsourced item with that name.', denied: 'You do not have permission to receive outsourced items. Ask the owner to change your role.',
    gone: 'Nothing of this GRN is left to return. It was sold, thrown away or already returned.', returnNote: 'It is not counted as waste.',
    expiry: true, whole: false, needSupplier: false, canBuy, canPay: () => true,
    api: { items: API.rstOutsourceItems, list: API.rstOutsourceGrns, save: API.rstOutsourceGrn, returnable: API.rstOutsourceReturnable, giveBack: API.rstOutsourceReturn },
    /** After a GRN or a return: every screen that shows this stock. */
    refresh() {
      _rst.bootstrapLoaded = false; // the POS reads the menu again next time it opens
      window.RstSoldOut?.load();
      if ($('#rst-menu-items-view')?.style.display === 'flex' && _activeTab() === 'restaurant') rstMiLoad(_rstMi.q, _rstMi.status, _rstMi.catId, _rstMi.page);
    },
  };

  function refreshScreens(kind) {
    kind.refresh();
    if ($('#inv-grn-view')?.style.display === 'flex' && _activeTab() === 'inventory') _grnLoad();
  }

  // ── GRN window: the saved GRNs, one GRN, and a new one ───────────────────
  // One window. Each screen is a fresh element, so its listeners go with it.
  let W = null;
  const PERIODS = [['', 'Any date'], ['today', 'Today'], ['7', 'Last 7 days'], ['month', 'This month'], ['custom', 'Choose dates']];

  function periodDays(f) {
    const now = new Date(), today = iso(now);
    if (f.period === 'today')  return { from: today, to: today };
    if (f.period === '7')      return { from: addDays(today, -6), to: today };
    if (f.period === 'month')  return { from: `${today.slice(0, 8)}01`, to: today };
    if (f.period === 'custom') return { from: f.from, to: f.to };
    return {};
  }

  /** Swap the screen: forward slides in from the right, back from the left. */
  function screen(title, html, footer, dir) {
    const { el } = W;
    el.querySelector('.mac-title-main').textContent = title;
    const view = document.createElement('div');
    view.className = 'ros-view';
    view.innerHTML = html;
    const scroll = el.querySelector('.ros-body');
    window.SearchSelect?.closeAll();
    scroll.replaceChildren(view);
    scroll.scrollTop = 0;
    el.querySelector('.mac-footer').innerHTML = footer;
    el.querySelector('[data-top-back]').style.display = el.querySelector('.mac-footer [data-back]') ? '' : 'none';
    W.form = null;
    if (dir && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
      view.animate([{ opacity: 0, transform: `translateX(${dir * 28}px)` }, { opacity: 1, transform: 'none' }], { duration: 300, easing: 'cubic-bezier(.2,.8,.2,1)' });
    }
    return view;
  }

  /** Leaving a form that has items asks first. */
  async function mayLeave() {
    if (!W || W.asking || W.form?.saving) return false;
    if (!W.form?.lines.length) return true;
    W.asking = true;
    const ok = await _rstAsk('Leave without saving?', 'The items you added to this GRN will be lost.', 'Discard');
    if (W) W.asking = false;
    return ok;
  }

  async function closeWindow() {
    // The payment box lies on top: Esc closes that one first
    const pay = $('#grn-pay-modal');
    if (pay && pay.style.display !== 'none') { pay.style.display = 'none'; return; }
    if (!await mayLeave() || !W) return;
    window.removeEventListener('grn-paid', onPaid);
    const { win } = W;
    W = null;
    win.remove();
  }

  function onPaid(e) {
    if (W?.grn?.id === e.detail) showGrn(e.detail, 0);
  }

  /** kind: what is bought, see DISHES. */
  function open(kind = DISHES) {
    if (W) return;
    if (!kind.canBuy()) { toast(kind.denied, 'info'); return; }
    const win = shell('ros-window', kind.icon, kind.title, '', '', closeWindow);
    W = { kind, win, el: win.el, form: null, grn: null, asking: false, busy: false, seq: 0, suppliers: [], list: null, meta: null,
      f: { q: '', payment: '', supplier_id: '', period: '', from: '', to: '' } };
    window.addEventListener('grn-paid', onPaid);
    showList(0);
    const mine = W;
    kind.api.items().then(res => {
      if (W !== mine || res.status !== 200) return;
      W.suppliers = res.body?.data?.suppliers || [];
      W.fillSuppliers?.();
    });
  }

  function statusBadges(g) {
    if (g.approval_status === 'pending' || g.approval_status === 'rejected') return _grnApprovalBadge(g);
    return _grnPayBadge(g);
  }

  function showList(dir) {
    const { f, kind } = W;
    W.grn = null;
    const view = screen(kind.title, `
      <div class="ros-filters">
        <label class="rso-search"><i class="fa fa-magnifying-glass"></i><input type="text" data-q placeholder="Search GRN, supplier, invoice or item..." aria-label="Search GRNs" value="${escAttr(f.q)}"></label>
        <select class="rss-select" data-by-supplier aria-label="Supplier"></select>
        <select class="rss-select" data-period aria-label="Date">${PERIODS.map(([v, l]) => `<option value="${v}"${v === f.period ? ' selected' : ''}>${l}</option>`).join('')}</select>
      </div>
      <div class="ros-filters">
        <div class="rpr-seg ros-pay-seg" role="radiogroup" aria-label="Payment">
          ${[['', 'All'], ['paid', 'Paid'], ['partial', 'Partly paid'], ['due', 'To pay']].map(([v, l]) => `<button type="button" role="radio" data-pay="${v}">${l}</button>`).join('')}</div>
        <span class="ros-dates" data-dates><input type="date" class="rss-select" data-from aria-label="From" value="${escAttr(f.from)}"> to <input type="date" class="rss-select" data-to aria-label="To" value="${escAttr(f.to)}"></span>
      </div>
      <div data-list></div>`,
      `<div class="ros-total ros-list-sum" data-sum></div>
       <button type="button" class="po-btn-ghost" data-close>Close</button>
       <button type="button" class="po-btn-primary" data-new><i class="fa fa-plus"></i> ${kind.newButton}</button>`, dir);
    window.SearchSelect?.enhance(view.querySelector('[data-by-supplier]'), { search: true, searchText: 'Search suppliers...', emptyText: 'No suppliers found' });
    window.SearchSelect?.enhanceAll(view);
    const $in = sel => view.querySelector(sel);
    const sum = W.el.querySelector('[data-sum]');
    let timer = null;

    W.fillSuppliers = () => {
      const sel = $in('[data-by-supplier]');
      sel.innerHTML = `<option value="">All suppliers</option>${W.suppliers.map(s => `<option value="${s.id}">${escHtml(s.name)}</option>`).join('')}`;
      sel.value = f.supplier_id;
    };
    const controls = () => {
      view.querySelectorAll('[data-pay]').forEach(b => {
        b.classList.toggle('active', b.dataset.pay === f.payment);
        b.setAttribute('aria-checked', String(b.dataset.pay === f.payment));
      });
      $in('[data-dates]').style.display = f.period === 'custom' ? '' : 'none';
    };

    function draw() {
      const { list, meta } = W;
      const filtered = f.q || f.payment || f.supplier_id || f.period;
      $in('[data-list]').innerHTML = !list.length
        ? `<div class="ros-none"><i class="fa ${kind.icon}"></i><b>${filtered ? 'No GRN matches these filters' : kind.empty[0]}</b>${filtered ? '' : `<p>${kind.empty[1]}</p>`}</div>`
        : `<table class="ros-table ros-grns">
          <thead><tr><th>GRN</th><th>Supplier</th><th>Items</th><th class="r">Total</th><th class="r">Left to pay</th><th></th></tr></thead>
          <tbody>${list.map(g => {
            const items = g.items.map(i => `${i.name} x ${qty(i.quantity)}`).join(', ');
            return `<tr data-id="${g.id}" tabindex="0">
              <td><b>${escHtml(g.grn_number)}</b><small>${g.received_date ? escHtml(niceDay(g.received_date)) : '-'}</small></td>
              <td>${escHtml(g.supplier_name || '-')}</td>
              <td class="ros-items" title="${escAttr(items)}">${escHtml(items)}</td>
              <td class="r">${escHtml(money(g.total))}</td>
              <td class="r">${g.outstanding > 0 ? escHtml(money(g.outstanding)) : '-'}</td>
              <td class="r">${statusBadges(g)}</td></tr>`;
          }).join('')}</tbody></table>
          ${meta.count > 20 ? `<div class="htl-pager ros-pages">${HotelPager.html({ total: meta.count, current_page: meta.page, last_page: meta.pages, per_page: meta.per_page || list.length }, kind.word)}</div>` : ''}`;
      sum.innerHTML = `<span>${meta.count} ${kind.word[meta.count === 1 ? 0 : 1]}</span><span>Total <b>${escHtml(money(meta.total))}</b></span><span>To pay <b>${escHtml(money(meta.outstanding))}</b></span>`;
    }

    async function load(page = 1) {
      const mine = W, seq = ++W.seq;
      const days = periodDays(f);
      if (days.from && days.to && days.from > days.to) {
        $in('[data-list]').innerHTML = '<div class="ros-hint">The first day is after the last day.</div>';
        sum.innerHTML = '';
        return;
      }
      if (!W.list) $in('[data-list]').innerHTML = '<div class="rso-empty"><i class="fa fa-spinner fa-spin"></i> Loading GRNs...</div>';
      const res = await kind.api.list({ q: f.q, payment: f.payment, supplier_id: f.supplier_id, ...days, page, per_page: HotelPager.size() });
      if (W !== mine || seq !== W.seq || !view.isConnected) return;
      if (res.status !== 200 || !res.body?.meta) {
        W.list = null;
        $in('[data-list]').innerHTML = `<div class="rso-empty">${escHtml(errorOf(res, 'Could not load the GRNs.'))}</div>`;
        sum.innerHTML = '';
        return;
      }
      W.list = res.body.data;
      W.meta = res.body.meta;
      draw();
    }

    view.addEventListener('input', e => {
      if (!e.target.matches('[data-q]')) return;
      f.q = e.target.value.trim();
      clearTimeout(timer);
      timer = setTimeout(() => { if (view.isConnected) load(); }, 300);
    });
    view.addEventListener('change', e => {
      const t = e.target;
      if (t.matches('[data-by-supplier]')) f.supplier_id = t.value;
      else if (t.matches('[data-from]')) f.from = t.value;
      else if (t.matches('[data-to]')) f.to = t.value;
      else if (t.matches('[data-period]')) {
        f.period = t.value;
        if (f.period === 'custom' && !f.from) {
          f.to = iso(new Date()); f.from = addDays(f.to, -6);
          $in('[data-from]').value = f.from; $in('[data-to]').value = f.to;
        }
      } else return;
      controls();
      load();
    });
    const openRow = async row => {
      if (W.busy) return;
      row.classList.add('is-loading');
      row.lastElementChild.innerHTML = '<i class="fa fa-spinner fa-spin"></i>';
      await showGrn(Number(row.dataset.id), 1);
      if (view.isConnected && W?.list) draw(); // it could not be opened
    };
    view.addEventListener('click', e => {
      const pay = e.target.closest('[data-pay]'), row = e.target.closest('tr[data-id]');
      if (pay) { f.payment = pay.dataset.pay; controls(); load(); }
      else if (row) openRow(row);
    });
    view.addEventListener('keydown', e => {
      const row = e.key === 'Enter' && e.target.closest('tr[data-id]');
      if (row) openRow(row);
    });
    HotelPager.mount($in('[data-list]'), load, $in('[data-list]'));
    W.el.querySelector('[data-new]').addEventListener('click', e => showForm(e.currentTarget));

    W.fillSuppliers();
    controls();
    if (W.list) draw(); // what was shown before, until the fresh list is here
    load(W.list ? W.meta.page : 1);
  }

  async function showGrn(id, dir) {
    if (W.busy) return;
    const mine = W, { kind } = W, from = W.el.querySelector('.ros-view');
    W.busy = true;
    const res = await API.grn(id);
    mine.busy = false;
    if (W !== mine || !from.isConnected) return; // closed, or went elsewhere meanwhile
    if (res.status !== 200) { toast(errorOf(res, 'Could not open this GRN.'), 'error'); return; }
    const g = W.grn = res.body?.data ?? res.body;
    const settled = !['pending', 'rejected'].includes(g.approval_status);
    const rows = [
      ['Supplier', escHtml(g.supplier_name || '-')],
      ['Received on', g.received_date ? escHtml(niceDay(g.received_date)) : '-'],
      g.reference ? ['Reference', escHtml(g.reference)] : null,
      g.notes ? ['Notes', escHtml(g.notes)] : null,
      ['Status', statusBadges(g)],
    ].filter(Boolean);
    const sums = [
      g.returned_total > 0 ? ['Returned to supplier', `-${escHtml(money(g.returned_total))}`] : null,
      ['Total', escHtml(money(g.total))],
      ['Paid', escHtml(money(g.amount_paid))],
      settled ? ['Left to pay', escHtml(money(g.amount_outstanding))] : null,
      settled && g.amount_outstanding > 0 && g.payment_due_date ? ['Pay before', escHtml(niceDay(g.payment_due_date))] : null,
      g.supplier_credit > 0 ? ['Supplier owes you', escHtml(money(g.supplier_credit))] : null,
    ].filter(Boolean);
    const group = list => `<div class="rss-group">${list.map(([k, v]) => `<div class="rss-row"><span class="rss-row-lbl">${k}</span><b class="ros-val">${v}</b></div>`).join('')}</div>`;
    const canPay = settled && g.amount_outstanding > 0 && kind.canPay();
    const canReturn = settled && (g.supplier_name || !kind.needSupplier);

    const view = screen(g.grn_number, `
      ${g.approval_status === 'pending' ? '<div class="ros-notice">This GRN waits for approval in Inventory, under Goods Receive. Its stock is added after that.</div>' : ''}
      <div class="ros-cols"><div>${group(rows)}</div><div>${group(sums)}</div></div>
      <table class="ros-table">
        <thead><tr><th>Item</th>${kind.expiry ? '<th>Expires on</th>' : ''}<th class="r">Quantity</th><th class="r">Returned</th><th class="r">Cost each</th><th class="r">Total</th></tr></thead>
        <tbody>${(g.items || []).map(i => `<tr><td><b>${escHtml(i.product_name)}</b></td>${kind.expiry ? `<td>${i.expires_on ? escHtml(niceDay(i.expires_on)) : '-'}</td>` : ''}
          <td class="r">${escHtml(qty(i.quantity_received))}</td><td class="r">${i.quantity_returned > 0 ? escHtml(qty(i.quantity_returned)) : '-'}</td>
          <td class="r">${escHtml(money(i.unit_cost))}</td><td class="r">${escHtml(money(i.line_total))}</td></tr>`).join('')}</tbody>
      </table>
      <div class="rss-group-title">Payments</div>
      ${group(g.payments?.length ? g.payments.map(p => [`${p.date ? escHtml(niceDay(p.date)) : '-'}<span class="rss-dim">${escHtml(p.account || (p.is_expense ? 'Business expense' : ''))}</span>`, escHtml(money(p.amount))]) : [['No payments yet', '']])}`,
      `<button type="button" class="po-btn-ghost ros-print" data-print><i class="fa fa-print"></i> Print</button>
       <button type="button" class="po-btn-ghost" data-back>Back</button>
       ${canReturn ? `<button type="button" class="${canPay ? 'po-btn-ghost' : 'po-btn-primary'}" data-return><i class="fa fa-rotate-left"></i> Return to supplier</button>` : ''}
       ${canPay ? '<button type="button" class="po-btn-primary" data-pay-now><i class="fa fa-money-bill-wave"></i> Make payment</button>' : ''}`, dir);
    const foot = W.el.querySelector('.mac-footer');
    foot.querySelector('[data-back]').addEventListener('click', () => showList(-1));
    foot.querySelector('[data-print]').addEventListener('click', async e => {
      const done = _rstPoBtnBusy(e.currentTarget, 'Printing');
      try { await _grnPrint(g); } catch { toast('Could not print the GRN', 'error'); } finally { done(); }
    });
    foot.querySelector('[data-return]')?.addEventListener('click', () => returnGrn(g, kind, () => { if (W === mine && view.isConnected) showGrn(id, 0); }));
    foot.querySelector('[data-pay-now]')?.addEventListener('click', () => _grnOpenPayModal(g.id, g));
  }

  async function showForm(btn) {
    if (W.busy) return;
    const mine = W, { kind } = W, from = W.el.querySelector('.ros-view');
    W.busy = true;
    const ready = _rstPoBtnBusy(btn, kind.newButton);
    const res = await kind.api.items();
    mine.busy = false;
    ready();
    if (W !== mine || !from.isConnected) return;
    if (res.status !== 200) { toast(errorOf(res, 'Could not load your items.'), 'error'); return; }

    const { el } = W;
    const g = { items: res.body.data.items, suppliers: res.body.data.suppliers, needAccount: res.body.data.payment_source !== 'expense',
      lines: [], method: _grnDefaultMethod || 'cash', saving: false };
    const today = iso(new Date());

    if (!g.items.length) {
      const { noItems } = kind;
      const none = screen(kind.newTitle, `<div class="ros-none"><i class="fa ${kind.icon}"></i><b>${noItems.title}</b>
        <p>${noItems.text}</p>
        ${noItems.canOpen() ? `<button type="button" class="po-btn-ghost" data-menu>${noItems.button}</button>` : ''}</div>`,
        '<button type="button" class="po-btn-ghost" data-back>Back</button>', 1);
      none.querySelector('[data-menu]')?.addEventListener('click', async () => { await closeWindow(); noItems.open(); });
      el.querySelector('[data-back]').addEventListener('click', () => showList(-1));
      return;
    }

    const body = screen(kind.newTitle, '', `
      <div class="ros-total"><span>Total</span><strong data-total>${escHtml(money(0))}</strong></div>
      <button type="button" class="po-btn-ghost" data-back>Back</button>
      <button type="button" class="po-btn-primary" data-save disabled><i class="fa fa-check"></i> ${kind.saveButton}</button>`, 1);
    W.form = g;
    const save = el.querySelector('[data-save]');
    const q = sel => body.querySelector(sel);
    el.querySelector('[data-back]').addEventListener('click', async () => { if (await mayLeave() && W === mine) showList(-1); });

    body.innerHTML = `
      <div class="rss-alert mac-alert" role="alert" data-alert style="display:none"></div>
      <div class="ros-form">
        <div class="ros-form-main">
          <div class="rss-group-title">${kind.ask}</div>
          <label class="rso-search ros-search"><i class="fa fa-magnifying-glass"></i><input type="text" data-search placeholder="Search items..." aria-label="${kind.searchLabel}" autocomplete="off"></label>
          <div class="ros-picks" data-results></div>
          <div data-lines></div>
        </div>
        <div class="ros-form-side">
          <div class="rss-group-title">Details</div>
          <div class="rss-group">
            <label class="rss-row"><span class="rss-row-lbl">Received on</span><input type="date" class="rss-select" data-date value="${today}" max="${today}"></label>
            <label class="rss-row"><span class="rss-row-lbl">Supplier</span><select class="rss-select" data-supplier>
              <option value="">No supplier</option>${g.suppliers.map(s => `<option value="${s.id}">${escHtml(s.name)}</option>`).join('')}</select></label>
            <label class="rss-row"><span class="rss-row-lbl">Invoice number</span><input type="text" class="rss-select" data-reference maxlength="120" placeholder="Optional"></label>
            <label class="rss-row"><span class="rss-row-lbl">Notes</span><input type="text" class="rss-select" data-notes maxlength="500" placeholder="Optional"></label>
          </div>
          <div class="rss-group-title">Payment</div>
          <div class="rss-group">
            <div class="rss-row"><div class="rpr-seg ros-seg" role="radiogroup" aria-label="Payment" data-method>
              ${[['cash', 'Cash'], ['cheque', 'Cheque'], ['credit', 'Pay later']].map(([v, l]) => `<button type="button" role="radio" data-m="${v}">${l}</button>`).join('')}</div></div>
            <label class="rss-row" data-row="account"><span class="rss-row-lbl">Pay from</span><select class="rss-select" data-account><option value="">Loading...</option></select></label>
            <label class="rss-row" data-row="cheque"><span class="rss-row-lbl">Cheque number</span><input type="text" class="rss-select" data-cheque maxlength="120"></label>
            <label class="rss-row" data-row="cheque"><span class="rss-row-lbl">Cheque date</span><input type="date" class="rss-select" data-cheque-date></label>
            <label class="rss-row" data-row="paid"><span class="rss-row-lbl">Amount paid</span><input type="number" class="rss-select" min="0.01" step="0.01" data-paid data-wheel-blur></label>
            <label class="rss-row" data-row="terms"><span class="rss-row-lbl">Pay within</span><span class="rss-pct"><input type="number" min="1" max="3650" step="1" placeholder="30" data-terms data-wheel-blur> days</span></label>
          </div>
          <p class="rss-note" data-pay-note></p>
        </div>
      </div>`;

    const search = q('[data-search]'), results = q('[data-results]'), date = q('[data-date]');
    const total  = () => round2(g.lines.reduce((a, l) => a + round2(round3(l.qty) * round2(l.cost)), 0));
    const say    = msg => { const a = q('[data-alert]'); a.textContent = msg || ''; a.style.display = msg ? '' : 'none'; if (msg) a.scrollIntoView({ block: 'nearest' }); };
    const autoExpiry = item => (item.track_stock && item.expiry_days != null && date.value ? addDays(date.value, item.expiry_days) : '');

    // ── Items ──
    function drawLines() {
      q('[data-lines]').innerHTML = g.lines.length ? `
        <table class="ros-table">
          <thead><tr><th>Item</th><th class="r">Quantity</th><th class="r">Cost each</th>${kind.expiry ? '<th>Expires on</th>' : ''}<th class="r">Total</th><th></th></tr></thead>
          <tbody>${g.lines.map((l, i) => `<tr data-i="${i}">
            <td><b>${escHtml(l.item.name)}</b><small>${l.item.track_stock ? `${escHtml(qty(l.item.stock))} in stock` : 'Stock not tracked'}</small></td>
            <td class="r"><input type="number" min="0" step="${kind.whole ? 1 : 'any'}" data-f="qty" value="${escAttr(l.qty)}" aria-label="${escAttr(l.item.name)}: quantity" data-wheel-blur></td>
            <td class="r"><input type="number" min="0" step="0.01" data-f="cost" value="${escAttr(l.cost)}" placeholder="0.00" aria-label="${escAttr(l.item.name)}: cost each" data-wheel-blur></td>
            ${kind.expiry ? `<td><input type="date" data-f="expires" value="${escAttr(l.expires)}" min="${escAttr(date.value)}" aria-label="${escAttr(l.item.name)}: expires on" ${l.item.track_stock ? '' : 'disabled'}></td>` : ''}
            <td class="r" data-line-total></td>
            <td><button type="button" class="rds-icon-btn rds-icon-del" data-del title="Remove" aria-label="Remove ${escAttr(l.item.name)}"><i class="fa fa-xmark"></i></button></td>
          </tr>`).join('')}</tbody>
        </table>` : '<div class="ros-hint">Tap an item above to add it, then enter how many you received and the cost.</div>';
      drawResults();
      sums();
    }

    function sums() {
      body.querySelectorAll('[data-line-total]').forEach((cell, i) => {
        const l = g.lines[i];
        cell.textContent = money(round2(round3(l.qty) * round2(l.cost)));
      });
      const t = total();
      el.querySelector('[data-total]').textContent = money(t);
      q('[data-paid]').placeholder = t.toFixed(2);
      save.disabled = g.saving || !g.lines.length;
      payNote();
    }

    function drawResults() {
      const text = search.value.trim().toLowerCase();
      const rows = g.items.filter(i => i.name.toLowerCase().includes(text));
      results.innerHTML = rows.length ? rows.map(i => {
        const on = g.lines.some(l => l.item.id === i.id);
        return `<button type="button" class="ros-pick${on ? ' is-on' : ''}" data-add="${i.id}" title="${escAttr(i.name)}">
          <span><b>${escHtml(i.name)}</b><small>${on ? 'Added' : i.track_stock ? `${escHtml(qty(i.stock))} in stock` : 'Stock not tracked'}</small></span>
          <i class="fa ${on ? 'fa-check' : 'fa-plus'}"></i>
        </button>`;
      }).join('') : `<div class="ros-hint">${kind.noMatch}</div>`;
    }

    function addItem(id) {
      const item = g.items.find(i => i.id === id);
      let i = g.lines.findIndex(l => l.item.id === id);
      if (i < 0) {
        g.lines.push({ item, qty: '', cost: item.last_cost ?? '', expires: autoExpiry(item), edited: false });
        i = g.lines.length - 1;
        const sup = q('[data-supplier]');
        if (!sup.value && item.supplier_id) {
          sup.value = String(item.supplier_id);
          sup.dispatchEvent(new Event('change', { bubbles: true }));
        }
      }
      search.value = '';
      drawLines();
      const input = q(`tr[data-i="${i}"] [data-f="qty"]`);
      input.focus();
      input.select();
      input.closest('tr').scrollIntoView({ block: 'nearest' });
    }

    search.addEventListener('input', drawResults);
    search.addEventListener('keydown', e => {
      if (e.key === 'Enter') { e.preventDefault(); const first = search.value.trim() && results.querySelector('[data-add]'); if (first) addItem(Number(first.dataset.add)); }
      // The first Esc clears the search, the next one closes the window
      if (e.key === 'Escape' && search.value) { e.preventDefault(); e.stopPropagation(); search.value = ''; drawResults(); }
    });
    results.addEventListener('click', e => {
      const b = e.target.closest('[data-add]');
      if (b) addItem(Number(b.dataset.add));
    });

    body.addEventListener('input', e => {
      const row = e.target.closest('tr[data-i]');
      say('');
      if (row) {
        const l = g.lines[Number(row.dataset.i)];
        l[e.target.dataset.f] = e.target.value;
        if (e.target.dataset.f === 'expires') l.edited = true;
        sums();
      } else if (e.target.matches('[data-paid]')) payNote();
    });
    date.addEventListener('change', () => {
      g.lines.forEach(l => { if (!l.edited) l.expires = autoExpiry(l.item); });
      drawLines();
    });
    // Enter goes on: quantity, cost, then the next item
    body.addEventListener('keydown', e => {
      const row = e.key === 'Enter' && e.target.closest('tr[data-i]');
      if (!row) return;
      e.preventDefault();
      if (e.target.dataset.f === 'qty') { const c = row.querySelector('[data-f="cost"]'); c.focus(); c.select(); } else search.focus();
    });
    body.addEventListener('click', e => {
      const del = e.target.closest('[data-del]');
      if (del) { g.lines.splice(Number(del.closest('tr').dataset.i), 1); drawLines(); return; }
      const m = e.target.closest('[data-m]');
      if (m) { g.method = m.dataset.m; say(''); payment(); }
    });

    // ── Payment ──
    // Nobody to owe: then it is paid now, all of it
    const mustPay = () => kind.needSupplier && !q('[data-supplier]').value;
    const usesAccount = () => g.method === 'cheque' || (g.method === 'cash' && g.needAccount);

    function payment() {
      if (mustPay()) {
        if (g.method === 'credit') g.method = 'cash';
        q('[data-paid]').value = '';
      }
      q('[data-m="credit"]').style.display = mustPay() ? 'none' : '';
      body.querySelectorAll('[data-m]').forEach(b => {
        b.classList.toggle('active', b.dataset.m === g.method);
        b.setAttribute('aria-checked', String(b.dataset.m === g.method));
      });
      const showRow = (name, on) => body.querySelectorAll(`[data-row="${name}"]`).forEach(r => { r.style.display = on ? '' : 'none'; });
      showRow('account', usesAccount());
      showRow('cheque', g.method === 'cheque');
      showRow('paid', g.method !== 'credit' && !mustPay());
      showRow('terms', g.method === 'credit');
      payNote();
    }

    function payNote() {
      const t = total(), paid = q('[data-paid]').value === '' ? t : round2(q('[data-paid]').value);
      q('[data-pay-note]').textContent = mustPay() ? 'It is saved as paid. To pay later, choose a supplier.'
        : g.method === 'credit' ? 'Nothing is paid now. Open the GRN later to pay it.'
        : t > 0 && paid < t ? `${money(t - paid)} is left. Open the GRN later to pay it.`
        : 'Leave the amount empty if you paid all of it.';
    }

    async function loadAccounts() {
      const sel = q('[data-account]');
      const r = await API.accounts();
      if (!el.isConnected) return;
      const list = r.status === 200 ? r.body?.data || [] : [];
      sel.innerHTML = `<option value="">${list.length ? 'Choose an account' : 'No accounts found'}</option>`
        + list.map(a => `<option value="${a.id}">${escHtml(a.account_name + (a.bank_name ? ` · ${a.bank_name}` : ''))}</option>`).join('');
      if (list.length === 1) sel.value = String(list[0].id);
    }

    // ── Save ──
    save.addEventListener('click', async () => {
      if (g.saving) return;
      say('');
      for (const l of g.lines) {
        if (kind.whole && Number(l.qty) > 0 && !Number.isInteger(Number(l.qty))) return say(`Enter ${l.item.name} as a whole number.`);
        if (!(Number(l.qty) >= 0.001)) return say(`Enter how many ${l.item.name} you received.`);
        if (l.cost === '' || !(Number(l.cost) >= 0)) return say(`Enter what one ${l.item.name} costs. Use 0 if it was free.`);
        if (l.expires && l.expires < date.value) return say(`${l.item.name} expires before it was received. Check the dates.`);
        if (l.expires && l.expires < today) return say(`${l.item.name} is already expired. Check the date.`);
      }
      if (!date.value) return say('Choose the day you received it.');
      const t = total(), later = g.method === 'credit' || t <= 0;
      const paid = q('[data-paid]');
      if (!later) {
        if (paid.validity.badInput || (paid.value !== '' && !(Number(paid.value) >= 0.01))) return say('Enter how much you paid, or leave it empty if you paid all of it.');
        if (round2(paid.value) > t) return say('The amount paid is more than the total.');
        if (usesAccount() && !q('[data-account]').value) return say('Choose the account it was paid from.');
      }
      const part = !later && paid.value !== '' && round2(paid.value) < t;

      g.saving = true;
      const done = _rstPoBtnBusy(save, 'Saving');
      const out = await kind.api.save({
        supplier_id:   Number(q('[data-supplier]').value) || null,
        branch_id:     state.config?.branch_id || null,
        received_date: date.value,
        reference:     q('[data-reference]').value.trim() || null,
        notes:         q('[data-notes]').value.trim() || null,
        tz:            TZ,
        payment_method: later ? 'credit' : g.method,
        ...(later ? { payment_terms_days: Number(q('[data-terms]').value) || null } : {
          payment_option:    part ? 'partial' : 'full',
          pay_amount:        part ? round2(paid.value) : null,
          deduct_account_id: usesAccount() ? Number(q('[data-account]').value) : null,
          payment_reference: g.method === 'cheque' ? q('[data-cheque]').value.trim() || null : null,
          cheque_due_date:   g.method === 'cheque' ? q('[data-cheque-date]').value || null : null,
        }),
        items: g.lines.map(l => ({
          [kind.itemKey]: l.item.id, quantity: round3(l.qty), unit_cost: round2(l.cost), ...(kind.expiry ? { expires_on: l.item.track_stock && l.expires ? l.expires : null } : {}),
        })),
      });
      g.saving = false;
      done();
      if (out.status !== 201 || out.offline) return say(errorOf(out, 'Could not save the GRN.'));
      const saved = out.body.data;
      g.lines = [];
      W.list = null;
      Object.assign(W.f, { q: '', payment: '', supplier_id: '', period: '', from: '', to: '' }); // so the new one is on top
      showList(-1);
      toast(saved.approval_status === 'pending' ? `${saved.grn_number} saved. The stock is added once it is approved.` : `${saved.grn_number} saved and stock added`, 'success');
      refreshScreens(kind);
    });

    window.SearchSelect?.enhance(q('[data-supplier]'), { placeholder: 'No supplier', search: true, searchText: 'Search suppliers...', emptyText: 'No suppliers found' });
    window.SearchSelect?.enhanceAll(body);
    q('[data-supplier]').addEventListener('change', payment);
    drawLines();
    payment();
    loadAccounts();
    setTimeout(() => search.focus(), 60);
  }

  // ── Return to supplier ───────────────────────────────────────────────────
  let returning = false;

  async function returnGrn(grn, kind, onDone) {
    if (returning) return;
    returning = true;
    let rows = null, saving = false;
    const close = () => { if (saving) return; returning = false; win.remove(); };
    const win = shell('ros-return', 'fa-rotate-left', 'Return to supplier',
      '<div class="rso-empty"><i class="fa fa-spinner fa-spin"></i> Loading...</div>',
      `<div class="ros-total"><span>Return value</span><strong data-total>${escHtml(money(0))}</strong></div>
       <button type="button" class="po-btn-ghost" data-close>Cancel</button>
       <button type="button" class="po-btn-primary" data-save disabled>Return</button>`, close);
    const { el } = win;
    const body = el.querySelector('.ros-body'), save = el.querySelector('[data-save]');

    const res = await kind.api.returnable(grn.id);
    if (!el.isConnected || !returning) return;
    rows = res.status === 200 ? res.body?.data : null;
    if (!rows) { body.innerHTML = `<div class="rso-empty">${escHtml(errorOf(res, 'Could not load this GRN. Close this window and try again.'))}</div>`; return; }
    if (!rows.some(r => r.returnable > 0)) {
      body.innerHTML = `<div class="rso-empty">${kind.gone}</div>`;
      return;
    }

    body.innerHTML = `
      <div class="rss-alert mac-alert" role="alert" data-alert style="display:none"></div>
      <table class="ros-table">
        <thead><tr><th>${escHtml(grn.grn_number)}</th><th class="r">Received</th><th class="r">Can return</th><th class="r">Return</th></tr></thead>
        <tbody>${rows.map(r => `<tr data-id="${r.id}">
          <td><b>${escHtml(r.name)}</b>${r.returned > 0 ? `<small>${escHtml(qty(r.returned))} already returned</small>` : ''}</td>
          <td class="r">${escHtml(qty(r.received))}</td>
          <td class="r">${escHtml(qty(r.returnable))}</td>
          <td class="r"><input type="number" min="0" max="${r.returnable}" step="${kind.whole ? 1 : 'any'}" placeholder="0" aria-label="${escAttr(r.name)}: how many to return" data-wheel-blur ${r.returnable > 0 ? '' : 'disabled'}></td>
        </tr>`).join('')}</tbody>
      </table>
      <p class="rss-note ros-return-note">It leaves your stock and comes off what you owe${grn.supplier_name ? ` ${escHtml(grn.supplier_name)}` : ''}. ${kind.returnNote}</p>`;
    const alertEl = body.querySelector('[data-alert]');
    const say = msg => { alertEl.textContent = msg || ''; alertEl.style.display = msg ? '' : 'none'; };
    const typed = () => rows.map(r => ({ r, input: body.querySelector(`tr[data-id="${r.id}"] input`) })).filter(x => x.input.value !== '' || x.input.validity.badInput);

    body.addEventListener('input', () => {
      const list = typed();
      const bad  = list.find(x => x.input.validity.badInput || Number(x.input.value) < 0 || round3(x.input.value) > x.r.returnable);
      const part = kind.whole && list.find(x => !Number.isInteger(Number(x.input.value)));
      say(bad ? `Only ${qty(bad.r.returnable)} ${bad.r.name} can be returned.` : part ? 'Enter a whole number.' : '');
      el.querySelector('[data-total]').textContent = money(list.reduce((a, x) => a + round3(x.input.value) * x.r.unit_cost, 0));
      save.disabled = !!bad || !!part || !list.some(x => round3(x.input.value) > 0);
    });
    save.addEventListener('click', async () => {
      if (saving) return;
      const items = typed().map(x => ({ id: x.r.id, quantity: round3(x.input.value) })).filter(x => x.quantity > 0);
      saving = true;
      const done = _rstPoBtnBusy(save, 'Returning');
      const out  = await kind.api.giveBack(grn.id, { items });
      saving = false;
      done();
      if (out.status !== 200 || out.offline) return say(errorOf(out, 'Could not save the return.'));
      close();
      const d = out.body.data;
      toast(d.supplier_credit > 0 ? `Returned. The supplier owes you ${money(d.supplier_credit)}.` : d.outstanding > 0 ? `Returned. ${money(d.outstanding)} is left to pay.` : 'Returned to the supplier', 'success');
      refreshScreens(kind);
      onDone?.();
    });
    setTimeout(() => body.querySelector('input:not([disabled])')?.focus(), 60);
  }

  $('#rb-rst-outsource')?.addEventListener('click', () => open());
  $('#grn-add-outsource-btn')?.addEventListener('click', () => open());

  return { open, returnGrn: (grn, onDone, kind = DISHES) => returnGrn(grn, kind, onDone), canBuy, tag, left, skips, canAdd, miBadge, qty, niceDay, ui: { shell, iso, addDays, errorOf }, editor: { load: miLoad, collect: miCollect } };
})();
