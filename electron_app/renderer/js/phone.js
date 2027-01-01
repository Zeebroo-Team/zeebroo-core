/**
 * Phone layout helpers (css/phone.css).
 * POS: shows either the products or the cart, switched with a bar at the bottom.
 * Navigation: a bottom tab bar and a More menu instead of the ribbon.
 */
(() => {
  const body = document.getElementById('pos-body');
  const total = document.getElementById('cart-total');
  const badge = document.getElementById('cart-count-badge');
  const items = document.getElementById('cart-items');
  if (!body || !total || !badge || !items) return;

  const bar = document.createElement('button');
  bar.type = 'button';
  bar.id = 'phone-cart-bar';
  bar.innerHTML = '<i class="fa"></i><span class="pcb-label"></span><span class="pcb-total"></span>';
  body.appendChild(bar);

  const isOpen = () => document.body.classList.contains('phone-cart-open');

  let lastCount = 0;

  function render() {
    const count = badge.style.display === 'none' ? 0 : Number(badge.textContent) || 0;
    // Sold or emptied: go back to the products for the next customer.
    if (lastCount && !count) document.body.classList.remove('phone-cart-open');
    lastCount = count;
    const open = isOpen();
    bar.classList.toggle('is-empty', !open && !count);
    bar.querySelector('i').className = `fa ${open ? 'fa-chevron-left' : 'fa-cart-shopping'}`;
    bar.querySelector('.pcb-label').textContent = open
      ? 'Back to products'
      : count ? `View cart (${count})` : 'Cart is empty';
    bar.querySelector('.pcb-total').textContent = !open && count ? total.textContent : '';
  }

  bar.addEventListener('click', () => {
    document.body.classList.toggle('phone-cart-open');
    render();
  });

  // The till redraws the cart itself; follow what it shows.
  const watch = new MutationObserver(render);
  [total, badge, items].forEach(el => watch.observe(el, {
    childList: true, characterData: true, subtree: true, attributes: true, attributeFilter: ['style'],
  }));
  render();

})();

/**
 * Restaurant POS: the menu or the order, switched with the same kind of bar.
 * The bar also works with no dishes picked: the order side holds the open
 * takeaway and delivery orders and the customer's details.
 */
(() => {
  const till = document.querySelector('.rst-pos-body');
  const items = document.getElementById('rst-pos-items');
  const total = document.getElementById('rst-pos-total');
  const name = document.getElementById('rst-pos-hdr-name');
  if (!till || !items || !total || !name) return;

  const bar = document.createElement('button');
  bar.type = 'button';
  bar.id = 'phone-order-bar';
  bar.innerHTML = '<i class="fa"></i><span class="pcb-label"></span><span class="pcb-total"></span>';
  till.appendChild(bar);

  let lastCount = 0;

  function render() {
    const count = [...items.querySelectorAll('.rst-poi-row .rst-poi-qty')]
      .reduce((n, el) => n + (parseFloat(el.textContent.replace('×', '')) || 0), 0);
    // Sent, paid or emptied: go back to the menu for the next order.
    if (lastCount && !count) document.body.classList.remove('phone-order-open');
    lastCount = count;
    const open = document.body.classList.contains('phone-order-open');
    const tab = document.querySelector('#rst-tbl-tabs-scroll .rst-tbl-tab.active')?.dataset.tab;
    const onTable = tab && !['takeaway', 'delivery', 'room_service'].includes(tab);
    bar.classList.toggle('is-empty', !open && !count);
    bar.querySelector('i').className = `fa ${open ? 'fa-chevron-left' : 'fa-utensils'}`;
    bar.querySelector('.pcb-label').textContent = open ? 'Back to menu' : count ? `View order (${count})` : onTable ? `Order for ${name.textContent}` : 'Open orders';
    bar.querySelector('.pcb-total').textContent = !open && count ? total.textContent : '';
  }

  bar.addEventListener('click', () => {
    document.body.classList.toggle('phone-order-open');
    render();
  });
  const watch = new MutationObserver(render);
  [items, total, name].forEach(el => watch.observe(el, { childList: true, characterData: true, subtree: true }));
  watch.observe(document.body, { attributes: true, attributeFilter: ['class'] }); // opened or closed from elsewhere
  render();
})();

/**
 * Header, bottom tab bar, More screen, Actions sheet and Home. All of them are
 * views of what the desktop layout already has: sections and pages come from the
 * side menu and actions are the ribbon's buttons, so features and permissions
 * hide them here too.
 */
(() => {
  const shell = document.getElementById('app-shell');
  const nav = document.getElementById('sidebar-nav');
  const ribbonBody = document.getElementById('ribbon-body');
  const titlebar = document.getElementById('titlebar');
  const tbRight = titlebar?.querySelector('.tb-right');
  const bell = document.getElementById('rb-notif-wrap');
  const homePanel = document.getElementById('panel-home');
  if (!shell || !nav || !ribbonBody || !tbRight || !bell || !homePanel) return;

  // The first four sections this user has go on the bar; the rest are under More.
  const BAR_ORDER = ['home', 'pos', 'sales', 'inventory', 'rst-pos', 'restaurant', 'services', 'finance', 'crm', 'hr'];
  const SHORT_NAMES = { inventory: 'Products', 'rst-pos': 'Rest. POS', projects: 'Projects' };
  const COLORS = {
    home: '#3b82f6', pos: '#2563eb', sales: '#16a34a', inventory: '#ea8a0c', finance: '#0d9488', hr: '#8b5cf6',
    services: '#0891b2', design: '#db2777', restaurant: '#dc2626', 'rst-pos': '#e11d48', mail: '#4f46e5', crm: '#7c3aed',
    automations: '#ca8a04', projects: '#0284c7', 'my-projects': '#059669', 'event-mgmt': '#c026d3', ecommerce: '#ea580c',
  };

  const body = document.body;
  const el = (tag, props = {}, ...children) => {
    const node = Object.assign(document.createElement(tag), props);
    node.append(...children);
    return node;
  };
  const icon = cls => el('i', { className: cls });
  const tint = (cls, color) => {
    const box = el('span', { className: 'phone-ico' }, icon(cls));
    if (color) box.style.setProperty('--c', color);
    return box;
  };
  const hidden = node => {
    for (let n = node; n && n !== ribbonBody; n = n.parentElement) if (n.style.display === 'none') return true;
    return !node;
  };

  // ── Header ──
  const back = el('button', { id: 'phone-back', className: 'phone-head', type: 'button', hidden: true }, icon('fa fa-chevron-left'));
  back.setAttribute('aria-label', 'Back');
  const title = el('div', { id: 'phone-page-title', className: 'phone-head' });
  const tools = el('button', { id: 'phone-tools-btn', className: 'phone-head', type: 'button', title: 'Actions' }, icon('fa fa-bolt'));
  tools.setAttribute('aria-label', 'Actions');
  titlebar.prepend(back, title);
  tbRight.insertBefore(tools, document.getElementById('tb-profile-wrap'));

  // The bell lives in the ribbon's tab row, which phones do not show.
  const bellHome = document.createComment('notifications');
  bell.before(bellHome);
  const placeBell = () => (PHONE_SCREEN.matches ? tools.before(bell) : bellHome.after(bell));
  placeBell();

  const bar = el('nav', { id: 'phone-tabbar' });
  bar.setAttribute('aria-label', 'Main menu');
  const more = el('div', { id: 'phone-more' });
  const home = el('div', { id: 'phone-home' });
  homePanel.prepend(home);
  shell.append(more, bar);

  let moreSection = null; // section whose pages the More screen is listing
  const moreOpen = () => body.classList.contains('phone-more-open');
  const setMore = open => {
    moreSection = null;
    body.classList.toggle('phone-more-open', open);
    if (open) drawMore();
    draw();
  };
  const setTools = open => body.classList.toggle('phone-tools-open', open);

  // Until the plan and permissions are known, sections and shortcuts are grey placeholders.
  const loading = () => shell.classList.contains('features-loading');
  const placeholders = count => Array.from({ length: count }, () => {
    const box = el('span', { className: 'phone-wait' }, el('i'), el('b'));
    box.setAttribute('aria-hidden', 'true');
    return box;
  });

  function sections() {
    if (loading()) return [];
    return [...nav.querySelectorAll('.sb-nav-item[data-tab]')]
      .filter(item => item.style.display !== 'none')
      .map(item => ({
        tab: item.dataset.tab,
        name: item.querySelector('span').textContent,
        icon: item.querySelector('i').className,
        active: item.classList.contains('active'),
      }));
  }

  const homeView = () => homePanel.querySelector('.home-tab-btn.active');
  const overview = homePanel.querySelector('.home-tab-btn[data-home-view="overview"]');

  function goTo(tab) {
    setMore(false);
    activateTab(tab);
    if (tab === 'home' && overview?.style.display !== 'none') switchHomeView('overview');
  }

  function draw() {
    const all = sections();
    const open = moreOpen();
    const main = BAR_ORDER.map(tab => all.find(s => s.tab === tab)).filter(Boolean).slice(0, 4);
    const active = all.find(s => s.active);

    // POS sits in the middle of the bar, as its main button.
    const pos = main.findIndex(s => s.tab === 'pos');
    if (pos > -1 && main.length === 4) main.splice(2, 0, ...main.splice(pos, 1));
    const button = (iconClass, label, isActive, onclick, cls = '') => {
      const b = el('button', { type: 'button', className: `${cls}${isActive ? ' active' : ''}`.trim(), onclick }, icon(iconClass), el('span', { textContent: label }));
      if (isActive) b.setAttribute('aria-current', 'page');
      return b;
    };
    bar.replaceChildren(
      ...(loading() ? placeholders(4) : []),
      ...main.map(s => button(s.icon, SHORT_NAMES[s.tab] || s.name, !open && s.active, () => goTo(s.tab), s.tab === 'pos' ? 'is-main' : '')),
      button('fa fa-grip', 'More', open || (!!active && !main.includes(active)), () => setMore(!open)),
    );

    // Not from the section list: that is empty while loading, and the desktop Home would show.
    const onHome = homePanel.classList.contains('active');
    const root = onHome && homeView() === overview;
    body.classList.toggle('phone-home-root', root);
    body.classList.toggle('phone-on-home', root && !open);
    title.hidden = root && !open;
    title.textContent = open
      ? (moreSection ? moreSection.name : 'More')
      : onHome ? (homeView()?.textContent.trim() || 'Home') : (active ? SHORT_NAMES[active.tab] || active.name : '');
    back.hidden = open ? !moreSection : !(onHome && !root);
    tools.hidden = open || onHome || !ribbonBody.querySelector('.ribbon-page.active button');
    if (root && !homeLoaded) window.phoneHomeLoad();
  }

  back.addEventListener('click', () => {
    if (moreOpen()) { moreSection = null; drawMore(); draw(); } else goTo('home');
  });

  // ── More ──
  function drawMore() {
    if (moreSection) {
      more.replaceChildren(el('div', { className: 'phone-list' }, ...pagesOf(moreSection.tab).map(page => el('button', {
        type: 'button',
        className: 'phone-row',
        onclick: () => { setMore(false); page.click(); },
      }, el('span', { className: 'phone-row-main', textContent: page.querySelector('span').textContent.trim() }), ...countOf(page), icon('fa fa-chevron-right')))));
      more.scrollTop = 0;
      return;
    }
    const row = (iconClass, label, onclick) => el('button', { type: 'button', className: 'phone-row', onclick },
      tint(iconClass), el('span', { className: 'phone-row-main', textContent: label }), icon('fa fa-chevron-right'));
    more.replaceChildren(
      el('div', { className: 'phone-grid' }, ...sections().map(section => el('button', {
        type: 'button',
        className: 'phone-tile',
        onclick: () => {
          if (!pagesOf(section.tab).length) { goTo(section.tab); return; }
          moreSection = section;
          drawMore();
          draw();
        },
      }, tint(section.icon, COLORS[section.tab]), section.name))),
      el('div', { className: 'phone-list phone-more-extra' },
        row('fa fa-building-columns', 'Bank accounts', () => {
          setMore(false);
          setTimeout(() => document.getElementById('tb-acct-btn').click()); // after this tap has closed other menus
        }),
        row('fa fa-folder-open', 'File menu', () => { setMore(false); openBackstage('new'); })),
    );
    more.scrollTop = 0;
  }

  /** The number of a page, e.g. guests to check in. Not part of its name. */
  function countOf(page) {
    const badge = page.querySelector('.sb-sub-badge');
    return badge && !badge.hidden && /\d/.test(badge.textContent) ? [el('span', { className: 'phone-row-count', textContent: badge.textContent })] : [];
  }

  function pagesOf(tab) {
    return [...nav.querySelectorAll(`.sb-sub-nav[data-sub-of="${tab}"] .sb-sub-item`)].filter(row => row.style.display !== 'none');
  }

  // ── Actions sheet ──
  tools.addEventListener('click', e => { e.stopPropagation(); setTools(true); });
  // An action, or a tap beside the sheet, closes it. Switches and lists keep it open.
  document.addEventListener('click', e => {
    if (!body.classList.contains('phone-tools-open')) return;
    if (!ribbonBody.contains(e.target) || e.target.closest('.ribbon-btn-lg, .ribbon-btn-sm')) setTools(false);
  });
  document.addEventListener('keydown', e => {
    if (e.key !== 'Escape') return;
    setTools(false);
    if (moreOpen()) setMore(false);
  });

  // ── Home ──
  // Each shortcut presses a ribbon button and is left out when that button is.
  const QUICK = [
    ['New sale', 'fa fa-cart-plus', '#2563eb', 'rb-home-new-sale'],
    ['Add product', 'fa fa-box-open', '#ea8a0c', 'rb-add-product'],
    ['Customers', 'fa fa-users', '#8b5cf6', 'rb-home-customers'],
    ['Reports', 'fa fa-chart-line', '#16a34a', 'rb-home-analytics'],
    ['Orders', 'fa fa-receipt', '#0891b2', 'rb-home-orders'],
    ['Expenses', 'fa fa-file-invoice-dollar', '#dc2626', 'rb-home-expenses'],
    ['Profit', 'fa fa-sack-dollar', '#0d9488', 'rb-home-profit'],
    ['Suppliers', 'fa fa-truck', '#4f46e5', 'rb-home-suppliers'],
  ];
  const NOTICES = [
    { bar: 'email-verify-bar', button: 'email-verify-bar-btn', icon: 'fa fa-envelope', color: '#2563eb', text: () => ['Verify your email', 'We sent you a 6-digit code'] },
    {
      bar: 'trial-bar', button: 'trial-bar-btn', icon: 'fa fa-gift', color: '#ea8a0c',
      text: b => [`Free trial - ${b.querySelector('.trial-bar-pill')?.textContent || ''}`, 'Choose a plan to keep going'],
    },
  ];
  const number = (n, digits = 0) => (Number(n) || 0).toLocaleString(undefined, { minimumFractionDigits: digits, maximumFractionDigits: digits });

  let homeLoaded = false;
  let today = null;       // sales of today, null = not allowed or not loaded
  let todayFailed = false;

  window.phoneHomeLoad = async () => {
    if (!PHONE_SCREEN.matches) return;
    homeLoaded = true;
    drawHome();
    const res = await API.todaySummary();
    todayFailed = res.status !== 200;
    today = todayFailed ? null : res.body.data;
    drawHome();
  };

  function drawNotices() {
    const rows = NOTICES.filter(n => document.getElementById(n.bar)?.style.display === 'flex').map(n => {
      const source = document.getElementById(n.button);
      const [name, hint] = n.text(document.getElementById(n.bar));
      const can = source.style.display !== 'none';
      return el('button', { type: 'button', className: 'phone-row', disabled: !can, onclick: () => source.click() },
        tint(n.icon, n.color),
        el('span', { className: 'phone-row-main' }, el('b', { textContent: name }), el('small', { textContent: can ? hint : 'Ask your business owner to choose a plan' })),
        ...(can ? [icon('fa fa-chevron-right')] : []));
    });
    return rows.length ? [el('div', { className: 'phone-list phone-notices' }, ...rows)] : [];
  }

  function drawHero() {
    const sales = today?.sales || {};
    const count = Number(sales.count) || 0;
    const amount = number(sales.revenue, 2);
    const hours = (sales.hourly || Array(24).fill({ revenue: 0 })).map(h => Number(h.revenue) || 0);
    const top = Math.max(...hours, 1);
    const stat = (value, label) => el('div', {}, el('b', { textContent: value }), el('small', { textContent: label }));
    const chart = el('div', { className: 'phone-hours' }, ...hours.map(h => {
      const column = el('span', { className: h ? 'has-sales' : '' });
      column.style.height = `${Math.round((h / top) * 100)}%`;
      return column;
    }));
    chart.setAttribute('aria-hidden', 'true');
    return el('div', { className: 'phone-hero' },
      el('div', { className: 'phone-hero-label', textContent: "Today's sales" }),
      el('div', { className: `phone-hero-value${amount.length > 11 ? ' is-long' : ''}` },
        today ? amount : '...', el('small', { textContent: state.currency || '' })),
      chart,
      el('div', { className: 'phone-hero-stats' },
        stat(number(count), count === 1 ? 'Sale' : 'Sales'),
        stat(number(sales.items_sold), 'Items sold'),
        stat(number(count ? sales.revenue / count : 0), 'Average sale')));
  }

  function heading(text, action, onclick) {
    return el('div', { className: 'phone-h' }, text, ...(action ? [el('button', { type: 'button', textContent: action, onclick })] : []));
  }

  function drawHome() {
    const hour = new Date().getHours();
    const greeting = hour < 12 ? 'Good morning' : hour < 17 ? 'Good afternoon' : 'Good evening';
    const date = new Date().toLocaleDateString(undefined, { weekday: 'long', month: 'long', day: 'numeric' });
    const quick = QUICK.map(q => [...q, document.getElementById(q[3])]).filter(q => !hidden(q[4]));
    const recent = today?.recent_sales || [];
    const products = today?.top_products || [];
    const can = tab => sections().some(s => s.tab === tab);

    home.replaceChildren(
      el('div', { className: 'phone-hello', textContent: `${greeting} · ${date}` }),
      ...(todayFailed ? [] : [drawHero()]),
      ...drawNotices(),
      el('div', { className: 'phone-quick' }, ...(loading() ? placeholders(8) : quick.map(([label, iconClass, color, , source]) => el('button', {
        type: 'button', onclick: () => source.click(),
      }, tint(iconClass, color), label)))),
      ...(!today ? [] : [
        heading('Recent sales', recent.length && can('sales') ? 'See all' : '', () => goTo('sales')),
        el('div', { className: 'phone-list' }, ...(recent.length
          ? recent.slice(0, 5).map(s => el('button', {
              type: 'button',
              className: 'phone-row',
              disabled: !can('sales'),
              onclick: () => { goTo('sales'); _salSelectSale(Number(s.id)); },
            },
              tint('fa fa-receipt', '#16a34a'),
              el('span', { className: 'phone-row-main' },
                el('b', { textContent: s.sale_number }),
                el('small', { textContent: `${new Date(s.sold_at).toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' })} · ${s.items_count} ${Number(s.items_count) === 1 ? 'item' : 'items'}` })),
              el('span', { className: 'phone-row-end', textContent: number(s.total, 2) })))
          : [el('div', { className: 'phone-empty' }, 'No sales yet today.',
              ...(can('pos') ? [el('button', { type: 'button', textContent: 'Start a sale', onclick: () => goTo('pos') })] : []))])),
        ...(products.length ? [
          heading('Top products today'),
          el('div', { className: 'phone-list' }, ...products.slice(0, 5).map(p => el('div', { className: 'phone-row' },
            tint('fa fa-box', '#ea8a0c'),
            el('span', { className: 'phone-row-main' }, el('b', { textContent: p.name }), el('small', { textContent: `${number(p.qty)} sold` })),
            el('span', { className: 'phone-row-end', textContent: number(p.revenue, 2) })))),
        ] : []),
      ]),
    );
  }

  // ── Lists: filters stay behind one button ──
  [['sal-list-view', '.finance-toolbar .finance-search-wrap'], ['inv-list-view', '.inv-toolbar .inv-search-wrap'], ['sal-history-view', '.sal-hist-periods'],
    ['sal-credits-view', '.finance-search-wrap'], ['sal-quotes-view', '.qt-search-wrap'], ['sal-invoices-view', '.qt-search-wrap'],
    ...['so-list-view', 'sal-subscriptions-view', 'sal-rentals-view', 'sal-reverts-view', 'sal-cheques-view', 'sal-installments-view'].map(id => [id, '.finance-search-wrap'])].forEach(([id, selector]) => {
    const view = document.getElementById(id);
    const search = view?.querySelector(selector);
    if (!search) return;
    const btn = el('button', { type: 'button', className: 'phone-filter-btn', title: 'Filters' }, icon('fa fa-sliders'));
    btn.setAttribute('aria-label', 'Filters');
    btn.setAttribute('aria-expanded', 'false');
    btn.onclick = () => btn.setAttribute('aria-expanded', String(view.classList.toggle('phone-filters-open')));
    search.after(btn);
  });

  // A product opens at its top, not where the last one was left
  document.getElementById('inv-tbody')?.addEventListener('click', () => { document.getElementById('inv-detail-view').scrollTop = 0; });

  const searchBox = document.getElementById('product-search');
  const searchHint = searchBox?.placeholder;
  const setSearchHint = () => { if (searchBox) searchBox.placeholder = PHONE_SCREEN.matches ? 'Search products' : searchHint; };
  setSearchHint();

  // Section changes, and features, permissions or notices arriving.
  const watch = new MutationObserver(draw);
  const watched = { attributes: true, attributeFilter: ['class', 'style'] };
  watch.observe(nav, { ...watched, subtree: true, childList: true });
  watch.observe(shell, watched);
  homePanel.querySelectorAll('.home-tab-btn').forEach(b => watch.observe(b, watched));
  const watchHome = new MutationObserver(() => { if (homeLoaded) drawHome(); });
  NOTICES.forEach(n => watchHome.observe(document.getElementById(n.bar), { ...watched, childList: true, subtree: true }));
  watchHome.observe(shell, watched);
  draw();

  // Turning the phone or resizing the window across the limit
  PHONE_SCREEN.addEventListener('change', () => {
    setTools(false);
    setMore(false);
    placeBell();
    setSearchHint();
    applyPosLayout(state.config?.pos_layout);
    _applyLayoutMode(state.config?.layout_mode || 'ribbon');
    if (body.classList.contains('phone-home-root')) window.phoneHomeLoad();
  });
})();

/**
 * Dialogs and tables on phones. The styles are in css/phone-dialogs.css and only
 * apply there; the classes and labels set here do nothing on wider screens.
 */
(() => {
  // ── List and detail windows: a Back button, and which pane is on show ──
  document.querySelectorAll('.cm-shell').forEach(shell => {
    const body = shell.querySelector('.cm-body');
    const pane = body?.querySelector('.cm-detail-pane');
    const empty = pane?.querySelector('.cm-detail-empty');
    if (!empty) return;
    const back = document.createElement('button');
    back.type = 'button';
    back.className = 'phone-pane-back';
    back.setAttribute('aria-label', 'Back to the list');
    back.innerHTML = '<i class="fa fa-chevron-left"></i>';
    back.onclick = () => body.classList.remove('phone-detail');
    shell.querySelector('.cm-header').prepend(back);

    const show = () => body.classList.toggle('phone-detail', empty.style.display === 'none');
    // The view changed, or the item that was already open was tapped again
    const watch = new MutationObserver(show);
    [...pane.children].forEach(view => watch.observe(view, { attributes: true, attributeFilter: ['style'] }));
    body.querySelector('.cm-list-pane').addEventListener('click', e => { if (e.target.closest('.cm-item')) setTimeout(show); });
  });

  // The same for purchase orders, goods receive, stock audits and transfers
  document.querySelectorAll('.po-body, #rst-po-view').forEach(body => {
    const list = body.querySelector(':scope > :is(.po-list-pane, .rst-po-list-pane)');
    const pane = body.querySelector(':scope > :is(.po-detail-pane, .rst-po-detail-pane)');
    const empty = pane?.querySelector(':scope > :is(.po-detail-empty, #rst-po-detail-empty)');
    if (!list || !empty) return;
    const back = document.createElement('button');
    back.type = 'button';
    back.className = 'phone-po-back';
    back.innerHTML = '<i class="fa fa-chevron-left"></i> Back to the list';
    back.onclick = () => body.classList.remove('phone-detail');
    pane.prepend(back);

    const show = () => body.classList.toggle('phone-detail', empty.style.display === 'none');
    new MutationObserver(show).observe(empty, { attributes: true, attributeFilter: ['style'] });
    list.addEventListener('click', e => { if (e.target.closest('tbody tr') && !e.target.closest('button')) setTimeout(show); });
  });

  // The same for users, roles and branches in Settings and the setup wizard
  document.querySelectorAll('.psm-roles-body').forEach(body => {
    const list = body.querySelector(':scope > .um-list-col');
    const pane = body.querySelector(':scope > .um-detail-col');
    if (!list || !pane) return;
    let listTop = 0;
    const back = document.createElement('button');
    back.type = 'button';
    back.className = 'phone-po-back';
    back.innerHTML = '<i class="fa fa-chevron-left"></i> Back to the list';
    back.onclick = () => { body.classList.remove('phone-detail'); list.scrollTop = listTop; };
    body.prepend(back);

    const show = () => body.classList.toggle('phone-detail', !!pane.children.length && !pane.querySelector(':scope > .um-detail-empty'));
    new MutationObserver(show).observe(pane, { childList: true });
    list.addEventListener('click', e => {
      if (!e.target.closest('.um-user-card, .um-role-card')) return;
      listTop = list.scrollTop;
      setTimeout(() => { show(); pane.scrollTop = 0; });
    }, true);
  });

  // ── Tables: name each cell after its column, so a row can be read as a card ──
  // Left alone: small tables, wide sheets, tables with a phone layout of their own, and printed pages.
  const SKIP = '.sal-tbl:has(tr[data-sal-id]), .rgd-main .sal-tbl, #inv-list-view .inv-table, .sal-items-tbl, [contenteditable] table, [class*="preview"] table, [class*="rcpt"] table, [class*="invoice"] table';

  function label(table) {
    const heads = [...(table.tHead?.rows[0]?.cells || [])];
    if (table.tHead?.rows.length !== 1 || heads.length < 4 || heads.length > 12 || heads.some(h => h.colSpan > 1) || table.matches(SKIP)) return;
    table.classList.add('phone-cards');
    const names = heads.map(h => h.textContent.trim());
    const totals = table.tFoot?.rows[0]?.cells || [];
    if (totals.length === names.length) [...totals].forEach((cell, i) => { cell.dataset.th = names[i]; });
    for (const tbody of table.tBodies) {
      for (const row of tbody.rows) {
        const cells = [...row.cells];
        if (cells.length === 1) { cells[0].classList.add('phone-cell-wide'); continue; }
        let titled = false;
        cells.forEach((cell, i) => {
          const text = cell.textContent.trim();
          const control = cell.querySelector('input, select, button, img, a, svg');
          cell.classList.toggle('phone-cell-empty', !control && (!text || text === '-' || text === '\u2014'));
          if (names[i] && names[i] !== '#') cell.dataset.th = names[i];
          // The first cell with words in it is the card's title. A hotel room can be a number only.
          const title = !titled && names[i] !== '#' && (/[^\d\s.,-]/.test(text) || cell.matches('.htl-col-room')) && !cell.querySelector('input:not([type="checkbox"]), select');
          cell.classList.toggle('phone-cell-title', title);
          if (title) titled = true;
          // Three or more buttons or dropdowns do not fit in half a card.
          const buttons = cell.querySelectorAll('button, select').length;
          cell.classList.toggle('phone-cell-wide', buttons > 2 || (!names[i] && !!cell.querySelector('button')));
        });
      }
    }
  }

  const pending = new Set();
  const flush = () => {
    const tables = [...pending];
    pending.clear();
    if (PHONE_SCREEN.matches) tables.forEach(label);
  };
  const add = table => {
    if (!table) return;
    if (!pending.size) requestAnimationFrame(flush);
    pending.add(table);
  };
  const all = () => document.querySelectorAll('table').forEach(add);
  new MutationObserver(changes => {
    if (!PHONE_SCREEN.matches) return;
    for (const change of changes) {
      add(change.target.closest?.('table'));
      for (const node of change.addedNodes) if (node.nodeType === 1) node.querySelectorAll('table').forEach(add);
      for (const node of change.addedNodes) if (node.nodeName === 'TABLE') add(node);
    }
  }).observe(document.body, { childList: true, subtree: true });
  PHONE_SCREEN.addEventListener('change', all);
  all();
})();

/** Section tabs scroll sideways: keep the chosen one in sight. */
(() => {
  document.addEventListener('click', e => {
    if (!PHONE_SCREEN.matches) return;
    const menu = e.target.closest?.('#inv-tabs, .prod-modal-tabs, .svc-chip-bar, .psm-nav, .osm-nav, #pm-detail-tabs, #panel-finance .inv-tabs, .srp-reports, .srp-tabs, #panel-hotel .htl-seg, #panel-hotel .rst-status-tabs, .rrp-pages, #panel-hr .inv-tabs, #panel-hr .att-presets, #panel-restaurant .rst-status-tabs, .kds-filter-tabs, .mds-nav, .rst-mi-right-tabs'); // tabs of a settings window or inside a page
    setTimeout(() => {
      const bar = menu || document.querySelector('.content-panel.active > .fin-subnav, .content-panel.active > .inv-subnav, .content-panel.active > #pm-mine-view > .fin-subnav');
      const tab = bar?.querySelector('.active');
      if (!tab?.offsetWidth) return;
      const to = tab.getBoundingClientRect().left - bar.getBoundingClientRect().left + bar.scrollLeft - (bar.clientWidth - tab.offsetWidth) / 2;
      bar.scrollTo({ left: to, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
    }, 60);
  });
})();


/**
 * Rows that scroll sideways (tabs, chips, totals): a < or > arrow on each side
 * that has more to show. The arrows sit beside the row, not in it, because most
 * rows are redrawn by their own page. Styles: .phone-arrow in css/phone.css.
 */
(() => {
  const ROWS = [
    '.fin-subnav', '.inv-subnav', '.home-subnav', '#pos-tabs', '#pos-mode-bar', '#category-filter', '#service-category-filter',
    '#rst-pos-cats', '.rst-tbl-tabs-scroll', '#sal-txn-datebar', '.sal-datebar', '.sal-hist-periods', '.sal-kpi-bar', '.subs-stats-bar', '.pc-kpi-bar', '.qt-stats',
    '.qt-chips', '.sinst-chips', '.po-status-filter', '.grn-payment-filter', '#inv-cat-filter', '.svc-chip-bar', '.job-chipbar', '.jobst-flow', '.jd-window .crm-rep-groups',
    '.srp-reports', '.srp-tabs', '#panel-finance .inv-tabs', '.crm-relation-bar .inv-tabs', '.crm-pipe-filters', '#crm-dash-range', '.crm-dash-more', '.crm-dash-jump', '.crm-rep-ranges', '.crm-rep-side-scroll', '.crm-ws-tabs', '#crm-inq-tabs', '#crm-fu-status',
    '.mac-side-list', '.psm-nav', '.osm-nav', '.mp-ib-nav', '.mp-cal-stats', '.prod-modal-tabs', '.rst-mi-right-tabs', '.csv-step-track',
    '.dim-steps', '#backstage-sidebar', '#panel-hotel .htl-seg', '.htl-tools', '#panel-hotel .rst-status-tabs', '.rrp-pages', '#panel-restaurant .rst-status-tabs', '.kds-filter-tabs', '#rst-om-cat-tabs', '.mds-nav', '#ecom-ord-chips', '.ecom-gw-chips',
    '#panel-hr .inv-tabs', '#panel-hr .att-presets', '#att-kpis', '#att-chips', '.mail-cat-chips', '.crm-lead-view-shell .crm-fm-bar > .crm-fm-seg:first-child', '#crm-inbox-modal .crm-inbox-tabs', '#dst-tpl-filters', '#dst-tpl-grid', '.dst-tips',
  ].join(',');
  const SIZE = 20; // same as .phone-arrow in css/phone.css
  const arrows = new Map(); // row -> { left, right }
  const watched = new WeakSet();
  const calm = matchMedia('(prefers-reduced-motion: reduce)');

  function makeArrow(row, side) {
    // Not a <button>: pages style the buttons beside their rows. Hidden from screen readers, which reach the whole row anyway.
    const arrow = document.createElement('phone-arrow');
    arrow.className = `phone-arrow is-${side}`;
    arrow.setAttribute('aria-hidden', 'true');
    arrow.innerHTML = `<i class="fa fa-chevron-${side}"></i>`;
    arrow.style.setProperty('margin', '0', 'important');
    arrow.addEventListener('mousedown', e => e.preventDefault()); // keep the focus where it is
    arrow.addEventListener('click', e => {
      e.stopPropagation(); // a click on the page scrolls the chosen tab back into sight
      row.scrollBy({ left: (side === 'left' ? -0.7 : 0.7) * row.clientWidth, behavior: calm.matches ? 'auto' : 'smooth' });
    });
    return arrow;
  }

  function place(row) {
    const pair = arrows.get(row);
    if (!pair) return;
    const max = row.scrollWidth - row.clientWidth;
    const scrolls = PHONE_SCREEN.matches && row.clientWidth > SIZE * 3 && max > 4 && /auto|scroll/.test(getComputedStyle(row).overflowX);
    const on = { left: scrolls && row.scrollLeft > 4, right: scrolls && row.scrollLeft < max - 4 };
    for (const side of ['left', 'right']) {
      pair[side].classList.toggle('is-on', on[side]);
      row.classList.toggle(`phone-more-${side}`, on[side]);
    }
    if (!scrolls) return;
    const css = getComputedStyle(row);
    const top = parseFloat(css.paddingTop) || 0;
    const bottom = parseFloat(css.paddingBottom) || 0;
    const y = row.offsetTop + row.clientTop + top + (row.clientHeight - top - bottom - SIZE) / 2;
    const gap = parseFloat(css.paddingLeft) >= 12 ? 8 : 0;
    pair.left.style.top = pair.right.style.top = `${Math.round(y)}px`;
    pair.left.style.left = `${row.offsetLeft + gap}px`;
    pair.right.style.left = `${row.offsetLeft + row.offsetWidth - SIZE - gap}px`;
  }

  // Rows whose size, place or contents changed
  const waiting = new Set();
  const queue = row => {
    if (!waiting.size) requestAnimationFrame(() => { const rows = [...waiting]; waiting.clear(); rows.forEach(place); });
    waiting.add(row);
  };
  const sizes = new ResizeObserver(changes => {
    for (const { target } of changes) {
      if (arrows.has(target)) queue(target);
      if (arrows.has(target.parentElement)) queue(target.parentElement);
      for (const near of target.parentElement?.children || []) if (arrows.has(near)) queue(near);
    }
  });
  const watch = node => { if (!watched.has(node) && node.nodeName !== 'PHONE-ARROW') { watched.add(node); sizes.observe(node); } };

  function scan() {
    for (const [row, pair] of arrows) {
      if (row.isConnected && pair.left.parentElement === row.parentElement && pair.right.parentElement === row.parentElement) continue;
      pair.left.remove();
      pair.right.remove();
      if (!row.isConnected) arrows.delete(row);
    }
    document.querySelectorAll(ROWS).forEach(row => {
      let pair = arrows.get(row);
      if (!pair) {
        pair = { left: makeArrow(row, 'left'), right: makeArrow(row, 'right') };
        arrows.set(row, pair);
        if (!watched.has(row)) row.addEventListener('scroll', () => queue(row), { passive: true });
      }
      if (!pair.left.isConnected) {
        row.parentElement.classList.add('phone-arrow-host');
        row.after(pair.left, pair.right);
      }
      // These tabs are drawn again on every change: bring a newly chosen one into sight
      if (row.matches('.crm-ws-tabs, .crm-fm-seg, #crm-inbox-modal .crm-inbox-tabs, #crm-inq-tabs, #crm-fu-status, .job-chipbar, #rst-om-cat-tabs, .rst-tbl-tabs-scroll, #rst-pos-cats')) {
        const tab = row.querySelector('.active');
        const chosen = tab ? [...row.querySelectorAll('button, .rst-tbl-tab')].indexOf(tab) : -1;
        if (tab && row.clientWidth && chosen !== pair.chosen) {
          pair.chosen = chosen;
          const at = tab.getBoundingClientRect(), box = row.getBoundingClientRect();
          row.scrollLeft += at.left - box.left - (box.width - at.width) / 2;
        }
      }
      watch(row);
      [...row.children, ...row.parentElement.children].forEach(watch);
      queue(row);
    });
  }

  let scanning = false;
  const scanSoon = () => {
    if (scanning || !PHONE_SCREEN.matches) return;
    scanning = true;
    requestAnimationFrame(() => { scanning = false; scan(); });
  };
  new MutationObserver(scanSoon).observe(document.body, { childList: true, subtree: true });
  PHONE_SCREEN.addEventListener('change', () => { scanSoon(); arrows.forEach((_, row) => queue(row)); });
  scanSoon();
})();


/** HR: a page scrolls as a whole on a phone, so an employee, department, payroll or rule set opens at its top. */
document.querySelectorAll('#employee-detail-view, #department-detail-view, #payroll-cycle-detail-view, #rule-set-detail-view, #template-page-view').forEach(view => {
  let shown = false;
  new MutationObserver(() => {
    const now = view.style.display !== 'none';
    if (now && !shown && PHONE_SCREEN.matches) {
      view.scrollTop = 0;
      const tabs = view.querySelector('.inv-tabs');
      if (tabs) tabs.scrollLeft = 0;
    }
    shown = now;
  }).observe(view, { attributes: true, attributeFilter: ['style'] });
});

/** HR > Attendance: the chosen period is in sight when the page opens. */
document.querySelectorAll('#panel-hr .att-presets').forEach(row => {
  new ResizeObserver(() => {
    const tab = row.querySelector('.active');
    if (!PHONE_SCREEN.matches || !tab?.offsetWidth) return;
    row.scrollLeft += tab.getBoundingClientRect().left - row.getBoundingClientRect().left - (row.clientWidth - tab.offsetWidth) / 2;
  }).observe(row);
});

/** CRM form builder: on a phone the settings of a block are below the list, so a tapped block brings them into view. */
document.getElementById('crm-builder-blocks')?.addEventListener('click', e => {
  if (!PHONE_SCREEN.matches || !e.target.closest('.crm-block-row') || e.target.closest('.crm-block-del')) return;
  const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;
  document.getElementById('crm-builder-props')?.scrollIntoView({ block: 'start', behavior: calm ? 'auto' : 'smooth' });
});
