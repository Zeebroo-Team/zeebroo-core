/* ══════════════════════════════════════════════════════════════════════════
   Home guide - the text and the example pictures of the Home tab guide.
   The window is js/restaurant-guide.js, the shared parts are js/guide-parts.js. Load after guide-parts.js
   and before restaurant-guide.js. The pictures use the HTML classes of the real Home pages (app.js,
   index.html). When the HTML or a text of a Home page changes, change it here too.
   ══════════════════════════════════════════════════════════════════════════ */
(() => {
  'use strict';
  const { add, money, hasButton, hasTab, num, block, screen, parts, chips, sum } = window.GuideParts;

  const tab = view => hasTab(`#panel-home [data-home-view="${view}"]`);
  const TABS = [['overview', 'fa-compass', 'Overview'], ['flow', 'fa-diagram-project', 'Business Flow'], ['today', 'fa-sun', 'Today'], ['activity', 'fa-clock-rotate-left', 'Recent Activity'],
    ['analytics', 'fa-chart-line', 'Analytics'], ['expenses', 'fa-file-invoice-dollar', 'Expenses'], ['profit', 'fa-sack-dollar', 'Profit'], ['payroll', 'fa-user-tie', 'Payroll'],
    ['orders', 'fa-receipt', 'Orders'], ['crm', 'fa-handshake', 'CRM']];

  // ── 1. Welcome ────────────────────────────────────────────────────────────
  const homeScreen = () => {
    const pill = (icon, label, value) => `<div class="kpi-pill"><i class="fa ${icon}"></i><span>${label}</span><strong>${value}</strong></div>`;
    const card = (color, icon, name, text) => `<div class="hog-card"><div class="hog-card-top"><div class="hog-card-icon hog-icon-${color}"><i class="fa ${icon}"></i></div></div><div class="hog-card-body"><div class="hog-card-name">${name}<i class="fa fa-chevron-right hog-card-arrow"></i></div><div class="hog-card-desc">${text}</div></div></div>`;
    return block('The parts of the screen', 'Click a card to go straight to that page.', screen(`
        <div class="home-topbar"><div class="home-topbar-left"><span class="home-greeting">Good morning</span></div>
          <div class="home-kpi-pills">${pill('fa-cart-shopping', 'Sales', 248)}${pill('fa-box', 'Products', 120)}${pill('fa-user-group', 'Customers', 64)}</div>${num(1)}</div>
        <div class="home-subnav">${TABS.filter(([view]) => tab(view)).map(([, icon, text], i) => `<button type="button" class="home-tab-btn${i ? '' : ' active'}"><i class="fa ${icon}"></i> ${text}</button>`).join('')}${num(2)}
          <div class="home-subnav-right">${num(3)}<button type="button" class="home-subnav-gear-btn"><i class="fa fa-gear"></i></button></div></div>
        <div class="tgd-pad"><div class="hog-grid">${card('blue', 'fa-cash-register', 'Open POS', 'Start a sale at the counter')}${card('amber', 'fa-box', 'Products', 'Browse, add and edit your products')}${card('rose', 'fa-file-invoice', 'Bills &amp; Expenses', 'Track what you have to pay')}</div></div>`)
      + parts([
        ['Quick numbers', 'Your sales, products and customers.'],
        ['Tabs', 'Each tab shows one part of your business.'],
        ['Customize tabs', 'Choose which tabs you want to see.'],
      ]));
  };
  const goodToHave = () => block('When do I look here?', '', chips([
    ['fa-sun', 'In the morning', 'Look for bills that you have to pay soon.'],
    ['fa-clock', 'During the day', 'Open Today to see how the sales go.'],
    ['fa-moon', 'In the evening', 'Check the profit of the day.'],
  ]));

  // ── 2. Daily buttons ──────────────────────────────────────────────────────
  const sidePanel = () => {
    const stat = (value, label, cls = '') => `<div class="hrp-stat"><div class="hrp-stat-val ${cls}">${value}</div><div class="hrp-stat-lbl">${label}</div></div>`;
    const bill = (color, name, days, cls) => `<div class="hrp-bill-row"><span class="hrp-bill-dot" style="background:${color}"></span><span class="hrp-bill-name">${name}</span><span class="hrp-bill-days ${cls}">${days}</span></div>`;
    const go = (icon, text) => `<div class="hrp-action-btn"><i class="fa ${icon}"></i> ${text}</div>`;
    return block('The panel on the right', 'It stays there while you change the tabs.', screen(`<div class="tgd-three">
        <div class="hrp-section"><div class="hrp-section-title"><i class="fa fa-sun"></i> Today ${num(1)}</div><div class="hrp-stat-row">${stat(12, 'Sales')}${stat(31, 'Items sold', 'hrp-amber')}</div><div class="hrp-stat-row" style="margin-top:6px">${stat(money(45000), 'Revenue', 'hrp-green')}</div></div>
        <div class="hrp-section"><div class="hrp-section-title"><i class="fa fa-calendar"></i> Upcoming Bills ${num(2)}</div><div class="hrp-bills-list">${bill('#ef4444', 'Electricity', 'Overdue', 'overdue')}${bill('#f59e0b', 'Internet', '3d', 'soon')}${bill('#22c55e', 'Shop rent', '18d', 'ok')}</div></div>
        <div class="hrp-section"><div class="hrp-section-title"><i class="fa fa-bolt"></i> Quick Actions ${num(3)}</div><div class="hrp-actions">${go('fa-cart-plus', 'New Sale')}${go('fa-plus', 'Add Product')}${go('fa-file-invoice-dollar', 'New Bill')}</div></div></div>`)
      + parts([['Today', 'What you sold until now.'], ['Upcoming Bills', 'Red is late. Pay these first.'], ['Quick Actions', 'One click for the things you do most.']]));
  };

  // ── 3. Reading the numbers: loadTodaySummary(), loadProfitReport() ────────
  const kpi = (cls, color, icon, value, label) => `<div class="${cls}-kpi-card"><div class="${cls}-kpi-icon" style="background:${color}1f;color:${color}"><i class="fa ${icon}"></i></div><div class="${cls}-kpi-body"><div class="${cls}-kpi-val">${value}</div><div class="${cls}-kpi-lbl">${label}</div></div></div>`;
  const today = () => {
    const card = (label, value, cls = '') => `<div class="tds-prf-sum-card ${cls}"><span class="lbl">${label}</span><span class="val">${value}</span></div>`;
    return block('Today', 'The Today tab shows the sales and the profit of this day.', screen(`<div class="tgd-pad">
        <div class="tds-kpi-row">${kpi('tds', '#3b82f6', 'fa-cart-shopping', 12, 'Sales Today')}${kpi('tds', '#22c55e', 'fa-dollar-sign', money(45000), 'Revenue')}${kpi('tds', '#f59e0b', 'fa-boxes-stacked', 31, 'Items Sold')}</div>
        <div class="tds-section-title" style="margin-top:14px"><i class="fa fa-sack-dollar"></i> Profit Today</div>
        <div class="tds-prf-sum">${card('Sales Total', money(45000))}${card('Cost', money(30000))}${card('Profit', money(15000), 'pos')}${card('Margin', '33.3%', 'pos')}</div></div>`));
  };
  const profit = () => block('Profit Report', 'It tells you what is really left for you.', screen(`<div class="tgd-pad"><div class="exp-kpi-row">
      ${kpi('exp', '#3b82f6', 'fa-circle-dollar-to-slot', money(500000), 'Revenue')}${kpi('exp', '#f97316', 'fa-box', money(320000), 'COGS')}${kpi('exp', '#22c55e', 'fa-arrow-trend-up', money(180000), 'Gross Profit')}
      ${kpi('exp', '#ef4444', 'fa-file-invoice-dollar', money(95000), 'Expenses Paid')}${kpi('exp', '#6366f1', 'fa-sack-dollar', money(85000), 'Net Profit')}</div></div>`)
    + `<div style="margin-top:12px">${sum('', [['Revenue', money(500000)], ['What the items cost you (COGS)', `- ${money(320000)}`], ['Gross Profit', money(180000)], ['Expenses Paid, such as bills', `- ${money(95000)}`], ['Net Profit', money(85000)]])}</div>`);

  // ── Steps ─────────────────────────────────────────────────────────────────
  const steps = () => [
    {
      label: 'Welcome', icon: 'fa-house', title: 'Welcome to Home',
      lead: 'Home shows your whole business on one page. This is only a guide - nothing here changes your data.',
      mock: () => homeScreen() + goodToHave(),
      aside: {
        icon: 'fa-book-open', title: 'How to use this guide', lead: 'Click a step at the top to jump to it.',
        points: [
          { icon: 'fa-image', b: 'Pictures', s: 'They show an example. You cannot click them.' },
          { icon: 'fa-hand-pointer', b: 'Buttons', s: 'Click a button name in the guide to see how to use it.' },
          { icon: 'fa-user-shield', b: 'Your access', s: 'You only see the parts you can open.' },
        ],
        tip: 'Other tabs have a guide too. Look for the round ? button on the right of the tabs.',
      },
    },
    {
      label: 'Daily buttons', icon: 'fa-bolt', title: 'The buttons for every day',
      lead: 'Start a sale, find a customer or check the bills without searching for the page.',
      mock: sidePanel,
      items: [
        { id: 'rb-home-pos', show: hasButton('rb-home-pos'), icon: 'fa-cart-shopping', group: 'Quick Actions', name: 'Open POS', what: 'Takes you to the counter to sell.',
          how: ['Click Open POS or New Sale. Both open the same page.', 'Add the products and take the payment.'], next: 'The sale shows in Today and in Recent Activity.' },
        { id: 'rb-home-orders', show: hasButton('rb-home-orders'), icon: 'fa-receipt', group: 'Operations', name: 'Orders', what: 'Your sales and the orders you made to suppliers, on one page.',
          how: ['Click Orders.', 'Choose the dates and click the filter button.'], next: 'To change an order, open it in the Sales or Inventory tab.' },
        { id: 'rb-home-customers', show: hasButton('rb-home-customers'), icon: 'fa-users', group: 'Operations', name: 'Customers', what: 'Names, phone numbers and what they bought.',
          how: ['Click Customers.', 'Search a name or add a new customer.'], next: 'You can choose this customer when you sell.' },
        { id: 'rb-home-suppliers', show: hasButton('rb-home-suppliers'), icon: 'fa-truck', group: 'Operations', name: 'Suppliers', what: 'The people and companies you buy from.',
          how: ['Click Suppliers.', 'Search a supplier or add a new one.'], next: 'You can choose this supplier when you order stock.' },
        { id: 'rb-home-settings', show: hasButton('rb-home-settings'), icon: 'fa-gear', group: 'Tools', name: 'Settings', what: 'How your shop and your receipts work.',
          how: ['Click Settings.', 'Choose a part on the left, change it and save.'], next: 'Some settings can only be changed by the owner.' },
        { id: 'rb-home-help', show: hasButton('rb-home-help'), icon: 'fa-circle-question', group: 'Tools', name: 'Help', what: 'All keyboard shortcuts.',
          how: ['Click Help.', 'Try the shortcuts that you need most.'], next: 'Shortcuts make selling faster.' },
      ],
      aside: {
        icon: 'fa-lightbulb', title: 'Good to know', lead: 'Make Home fit your work.',
        points: [
          { icon: 'fa-gear', b: 'Too many tabs?', s: 'Click the gear on the right of the tabs and hide the ones you do not need.' },
          { icon: 'fa-wand-magic-sparkles', b: 'New business?', s: 'The magic wand opens the setup of your business.' },
          { icon: 'fa-arrows-rotate', b: 'Old numbers?', s: 'Click Refresh to load them again.' },
        ],
        tip: 'Hiding a tab does not delete anything. You can show it again any time.',
      },
    },
    {
      show: tab('today') || tab('analytics') || tab('profit') || tab('expenses') || tab('payroll'),
      label: 'Numbers', icon: 'fa-chart-line', title: 'Read your numbers',
      lead: 'See what you sold, what you spent and what is left.',
      mock: () => (tab('today') ? today() : '') + (tab('profit') ? profit() : ''),
      items: [
        { id: 'rb-home-daily-summary', show: hasButton('rb-home-daily-summary') && tab('today'), icon: 'fa-calendar-day', group: 'Quick Actions', name: "Today's Summary", what: 'The sales, the profit and the best products of today.',
          how: ["Click Today's Summary.", 'Look at Profit Today.', 'Click a sale to see the profit of each item.'], next: 'It starts from zero every day.' },
        { id: 'rb-home-analytics', show: hasButton('rb-home-analytics') && tab('analytics'), icon: 'fa-chart-line', group: 'Overview', name: 'Analytics', what: 'Shows if you sell more or less than before.',
          how: ['Click Analytics.', 'Choose 7D, 30D or 90D.', 'Look at Revenue by Weekday to find your best day.'], next: 'Use it to plan staff and stock for busy days.' },
        { id: 'rb-home-expenses', show: hasButton('rb-home-expenses') && tab('expenses'), icon: 'fa-file-invoice-dollar', group: 'Finance', name: 'Expenses', what: 'Your bills and rent for each month.',
          how: ['Click Expenses.', 'Look at Overdue first.'], next: 'To pay a bill, open it in the Finance tab.' },
        { id: 'rb-home-profit', show: hasButton('rb-home-profit') && tab('profit'), icon: 'fa-chart-bar', group: 'Finance', name: 'Profit Report', what: 'What is left after the items and the expenses.',
          how: ['Click Profit Report.', 'Choose the last 7, 30 or 90 days, or 12 months.', 'Look at Top Products by Profit.'], next: 'You know which products bring you the most money.' },
        { id: 'rb-home-payroll', show: hasButton('rb-home-payroll') && tab('payroll'), icon: 'fa-user-tie', group: 'Finance', name: 'Payroll', what: 'What you pay to your staff.',
          how: ['Click Payroll to see the last salary months.'], next: 'To pay salaries, open the HR tab.' },
      ],
      legend: { title: 'What the words mean', rows: [
        { color: '#3b82f6', name: 'Revenue', text: 'All money from your sales.' },
        { color: '#f97316', name: 'COGS', text: 'What you paid for the items you sold.' },
        { color: '#22c55e', name: 'Gross Profit', text: 'Revenue without COGS.' },
        { color: '#6366f1', name: 'Net Profit', text: 'Gross Profit without your expenses.' },
      ] },
      aside: {
        icon: 'fa-lightbulb', title: 'Good to know', lead: 'Your numbers are only as good as your data.',
        points: [
          { icon: 'fa-triangle-exclamation', b: 'Orange triangle', s: 'An item has no cost price, so the profit looks too high.' },
          { icon: 'fa-file-invoice-dollar', b: 'Bills count', s: 'Record your bills in Finance. Then Net Profit is right.' },
          { icon: 'fa-calendar', b: 'Compare', s: 'Look at the same number of days when you compare.' },
        ],
        tip: 'You are ready! Need this again? Click the round ? button on the right of the Home tabs.',
      },
    },
  ];

  add('home', { title: 'Home Guide', brandIcon: 'fa-house', steps });
})();
