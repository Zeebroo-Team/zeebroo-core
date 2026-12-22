'use strict';

/**
 * Restaurant POS: Menu / Products switch (css/restaurant-products.css).
 *
 * The Products side lists the shop's Inventory products (a bottle of soda,
 * a chocolate bar) so they go on the same order as the food. They are loaded
 * from the server 40 at a time (search by name, SKU or barcode) and added with
 * _rstPosAddProduct() in app.js. The server takes the stock and keeps them off
 * the kitchen screen and tickets.
 *
 * Left out: serial-number products, rentals, subscriptions and the main row of
 * a product with variants (each variant has its own card). Needs a connection.
 */
(function () {
  const SIDE_KEY = 'rstPosSide'; // per PC: the side used last
  const PER_PAGE = 40;

  const P = {
    side:    localStorage.getItem(SIDE_KEY) === 'products' ? 'products' : 'menu',
    items:   [],
    cats:    [],
    catId:   0,
    page:    0,
    last:    1,
    total:   0,
    loading: false,
    failed:  false,
    seq:     0,
  };

  const left    = () => $('#rst-pos-left');
  const grid    = () => $('#rst-pos-grid');
  const chipsEl = () => $('#rst-pos-cats');
  const input   = () => $('#rst-pos-search');
  const query   = () => (input()?.value || '').trim();

  const price = p => Number(p.discounted_sell_price ?? p.unit_sell_price ?? 0);
  const stockOf = p => (p.stock_quantity == null ? null : Number(p.stock_quantity));
  // Products that need a step the Restaurant POS does not have
  const sellable = p => !p.track_serial && !p.is_rental && !p.is_subscription && !p.has_variants;
  const qtyText = n => (Math.round(n * 1000) / 1000).toString();

  // ── Side switch ─────────────────────────────────────────────────────────────
  function paintSwitch() {
    document.querySelectorAll('.rpr-seg [data-rpr-side]').forEach(b => {
      const on = b.dataset.rprSide === P.side;
      b.classList.toggle('active', on);
      b.setAttribute('aria-selected', on ? 'true' : 'false');
    });
    left()?.classList.toggle('is-products', P.side === 'products');
    const inp = input();
    if (inp) inp.placeholder = P.side === 'products' ? 'Search products, SKU or barcode…' : 'Search menu items…';
  }

  function setSide(side, { focus = true } = {}) {
    if (side !== 'menu' && side !== 'products') return;
    const changed = side !== P.side;
    P.side = side;
    localStorage.setItem(SIDE_KEY, side);
    paintSwitch();
    if (changed && input()) input().value = ''; // each side has its own search
    if (side === 'products') {
      renderChips();
      load(true);
    } else if (changed) {
      _rstPosShowMenu();
    }
    if (focus) input()?.focus();
  }

  // ── Loading ─────────────────────────────────────────────────────────────────
  /** reset: start again from page 1 (new search or category). */
  async function load(reset) {
    if (reset) {
      P.page = 0; P.last = 1; P.items = []; P.failed = false;
      const g = grid();
      if (g) g.innerHTML = '<div class="finance-loading rpr-loading"><i class="fa fa-spinner fa-spin"></i> Loading products…</div>';
    } else if (P.loading || P.page >= P.last) {
      return;
    }
    const seq  = ++P.seq;
    const q    = query();
    const page = P.page + 1;
    P.loading = true;
    // A search looks in every category, like the shop POS
    const res = await API.bootstrap(q, q ? 0 : P.catId, page, { perPage: PER_PAGE });
    if (seq !== P.seq) return; // a newer search took over
    P.loading = false;
    if (P.side !== 'products') return;

    if (res.status !== 200) {
      P.failed = true;
      if (!P.items.length) renderGrid();
      else toast(res.body?.message || 'Could not load more products', 'error');
      return;
    }
    const d    = res.body?.data || res.body || {};
    const meta = d.products_meta || {};
    if (page === 1) {
      P.cats = (d.categories || []).filter(c => c && c.id != null);
      renderChips();
    }
    P.items = P.items.concat((d.products || []).filter(sellable));
    P.page  = meta.current_page || page;
    P.last  = meta.last_page || page;
    P.total = meta.total ?? P.items.length;
    renderGrid();
    // A page that was all serial or rental products leaves too little to scroll: keep going
    const g = grid();
    if (g && P.page < P.last && g.scrollHeight <= g.clientHeight + 40) load(false);
  }

  // ── Category chips ──────────────────────────────────────────────────────────
  function renderChips() {
    const el = chipsEl();
    if (!el) return;
    if (P.catId && !P.cats.some(c => c.id === P.catId)) P.catId = 0;
    const chip = (id, name) =>
      `<div class="cat-chip${P.catId === id ? ' active' : ''}" data-rpr-cat="${escHtml(String(id))}">${escHtml(name)}</div>`;
    el.innerHTML = chip(0, 'All') + P.cats.map(c => chip(c.id, c.name || '')).join('');
  }

  // ── Product cards ───────────────────────────────────────────────────────────
  function cardHtml(p, idx) {
    const st   = stockOf(p);
    const out  = st != null && st <= 0;
    const free = price(p) <= 0;
    const thumb = p.image_url
      ? `<div class="rst-pos-card-icon rpr-thumb"><img src="${escHtml(p.image_url)}" alt="" loading="lazy"></div>`
      : '<div class="rst-pos-card-icon rpr-icon"><i class="fa fa-box"></i></div>';
    const sub = st == null ? (p.sku || '') : `${qtyText(st)} in stock`;
    const tag = out ? '<span class="rso-tag">OUT OF STOCK</span>' : free ? '<span class="rso-tag rpr-tag-noprice">NO PRICE</span>' : '';
    return `<div class="rst-pos-card rpr-card${out || free ? ' is-out' : ''}" data-rpr-idx="${idx}" title="${escHtml(p.name)}${p.sku ? ' - ' + escHtml(p.sku) : ''}">
      ${thumb}
      <div class="rst-pos-card-name">${escHtml(p.name)}</div>
      <div class="rst-pos-card-cat">${escHtml(sub)}</div>
      <div class="rst-pos-card-price">${formatMoney(price(p), { currency: _rstPos.currency })}</div>${tag}
    </div>`;
  }

  function renderGrid() {
    const g = grid();
    if (!g || P.side !== 'products') return;
    if (!P.items.length) {
      let icon = 'fa-box-open', title = 'No products found', sub = '', btn = '';
      if (P.failed) {
        icon  = 'fa-triangle-exclamation';
        title = 'Could not load the products';
        sub   = 'Products need a connection. Check it and try again.';
        btn   = '<button class="rst-pos-grid-empty-btn" data-rpr-retry><i class="fa fa-rotate-right"></i> Try again</button>';
      } else if (!query() && !P.catId) {
        title = 'No products to sell here';
        sub   = 'Add products in Inventory to sell them with the food, like a bottle of water or soda.';
      } else if (query()) {
        sub = `Nothing matches "${query()}".`;
      }
      g.innerHTML = `<div class="rst-pos-grid-empty">
          <i class="fa ${icon}"></i>
          <div class="rst-pos-grid-empty-title">${escHtml(title)}</div>
          ${sub ? `<div class="rst-pos-grid-empty-sub">${escHtml(sub)}</div>` : ''}
          ${btn}
        </div>`;
      return;
    }
    const keep = g.scrollTop;
    g.innerHTML = P.items.map(cardHtml).join('')
      + (P.page < P.last ? '<div class="rpr-more"><i class="fa fa-spinner fa-spin"></i></div>' : '');
    g.scrollTop = keep;
  }

  // ── Adding to the order ─────────────────────────────────────────────────────
  function add(p) {
    const st = stockOf(p);
    if (st != null && st <= 0) { toast(`${p.name} is out of stock`, 'info'); return false; }
    if (price(p) <= 0) { toast(`${p.name} has no selling price yet. Set it in Inventory.`, 'info'); return false; }
    _rstPosAddProduct(p, Math.round(price(p) * 100) / 100);
    return true;
  }

  /** Enter in the search box: a barcode or SKU that matches one product adds it. */
  async function scan() {
    const q = query();
    if (!q) return;
    await load(true);
    if (P.side !== 'products' || query() !== q) return;
    const low   = q.toLowerCase();
    const exact = P.items.find(p => (p.sku || '').toLowerCase() === low || (p.barcode || '').toLowerCase() === low);
    const hit   = exact || (P.items.length === 1 ? P.items[0] : null);
    if (!hit) return; // several matches: the cashier picks one
    if (add(hit)) {
      input().value = '';
      load(true);
    }
  }

  // ── Events ──────────────────────────────────────────────────────────────────
  document.addEventListener('click', e => {
    const sw = e.target.closest('.rpr-seg [data-rpr-side]');
    if (sw) { setSide(sw.dataset.rprSide); return; }
    if (P.side !== 'products') return;

    const chip = e.target.closest('#rst-pos-cats [data-rpr-cat]');
    if (chip) {
      P.catId = Number(chip.dataset.rprCat) || 0;
      renderChips();
      load(true);
      return;
    }
    if (e.target.closest('#rst-pos-grid [data-rpr-retry]')) { load(true); return; }
    const card = e.target.closest('#rst-pos-grid [data-rpr-idx]');
    if (card) {
      const p = P.items[Number(card.dataset.rprIdx)];
      if (p) add(p);
    }
  });

  // Load the next page near the bottom
  grid()?.addEventListener('scroll', () => {
    if (P.side !== 'products' || P.loading || P.page >= P.last) return;
    const g = grid();
    if (g.scrollTop + g.clientHeight >= g.scrollHeight - 200) load(false);
  });

  window.RstProducts = {
    /** True while the grid shows Inventory products. */
    active: () => P.side === 'products',
    /** Restaurant POS opened: paint the switch and fill the side used last. */
    init() {
      paintSwitch();
      if (P.side === 'products') { renderChips(); load(true); }
    },
    /** The search box changed. */
    search: () => load(true),
    scan,
    /** Products were sent on an order: show the stock that is left. sold: [{ productId, qty }] */
    sold(lines) {
      let changed = false;
      (lines || []).forEach(({ productId, qty }) => {
        const p = P.items.find(x => x.id === productId);
        if (p && p.stock_quantity != null) { p.stock_quantity = Math.max(0, Number(p.stock_quantity) - qty); changed = true; }
      });
      if (changed) renderGrid();
    },
    setSide,
  };
})();
