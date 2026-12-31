/* ══════════════════════════════════════════════════════════════════════════
   Finance guide - the text and the example pictures of the Finance tab guide.
   The window is js/restaurant-guide.js, the shared parts are js/guide-parts.js. Load after guide-parts.js
   and before restaurant-guide.js. The pictures use the HTML classes of the real Finance pages (app.js,
   index.html). When the HTML or a text of a Finance page changes, change it here too.
   ══════════════════════════════════════════════════════════════════════════ */
(() => {
  'use strict';
  const { add, money, day, hasButton, hasTab, num, block, screen, parts, path, chips, sum } = window.GuideParts;

  const tab = view => hasTab(`#panel-finance > .fin-subnav [data-fin="${view}"]`);
  const TABS = [['overview', 'fa-house', 'Overview'], ['flow', 'fa-diagram-project', 'Financial Flow Chart'], ['bills', 'fa-file-invoice-dollar', 'Bills'], ['loans', 'fa-hand-holding-dollar', 'Loans'],
    ['rentals', 'fa-house', 'Rentals'], ['properties', 'fa-building', 'Properties'], ['modifications', 'fa-screwdriver-wrench', 'Modifications'], ['investments', 'fa-chart-line', 'Investments'],
    ['budget', 'fa-table-cells', 'Budget'], ['sales', 'fa-chart-column', 'Sales Reports']];

  // ── 1. Welcome: loadFinanceOverview() ─────────────────────────────────────
  const tabsScreen = () => {
    const tile = (key, icon, value, label, sub) => `<div class="pm-stat-tile pm-stat-tile--${key}"><div class="pm-stat-tile-icon"><i class="fa ${icon}"></i></div><div><div class="pm-stat-tile-value">${value}</div><div class="pm-stat-tile-label">${label}</div><div class="fov-tile-sub">${sub}</div></div></div>`;
    return block('The parts of the screen', '', screen(`
        <div class="fin-subnav">${TABS.filter(([view]) => tab(view)).map(([, icon, text], i) => `<button type="button" class="fin-subnav-btn${i ? '' : ' active'}"><i class="fa ${icon}"></i> ${text}</button>`).join('')}${num(1)}</div>
        <div class="tgd-pad"><div class="pm-stats-row">${tile('total', 'fa-arrow-trend-down', money(100000), `Approx. monthly outflow ${num(2)}`, 'across 6 cost items')}${tile('overdue', 'fa-triangle-exclamation', 1, `Needs attention ${num(3)}`, 'Overdue or expiring items')}</div></div>`)
      + parts([['Tabs', 'Each kind of cost has its own list.'], ['Monthly outflow', 'About what you pay each month.'], ['Needs attention', 'What is late or ends soon. Look here first.']]));
  };
  const whichOne = () => block('Where do I put it?', '', chips([
    ['fa-file-invoice-dollar', 'Bill', 'Electricity, water, internet, insurance.'],
    ['fa-hand-holding-dollar', 'Loan', 'Money you borrowed and pay back.'],
    ['fa-house', 'Rental', 'A shop or machine you rent.'],
    ['fa-building', 'Property', 'Something you own, such as a van.'],
    ['fa-screwdriver-wrench', 'Modification', 'A repair or a renovation.'],
    ['fa-table-cells', 'Budget', 'How much you want to spend.'],
  ].filter((_, i) => tab(['bills', 'loans', 'rentals', 'properties', 'modifications', 'budget'][i]))));

  // ── 2. Bills: buildBillCard() ─────────────────────────────────────────────
  const bills = () => {
    const card = (color, icon, name, cat, once, status, bar, dateLabel, date, amount) => `<div class="bill-card${status[0] === 'overdue' ? ' bill-card-overdue' : ''}" style="--bill-color:${color}"><div class="bill-card-ribbon"></div><div class="bill-card-icon"><i class="fa ${icon}"></i></div>
      <div class="bill-card-main"><div class="bill-card-title-row"><span class="bill-card-name">${name}</span><span class="bc-pill bc-pill-cat" style="--bill-color:${color}"><i class="fa ${icon}"></i> ${cat}</span>${once ? '<span class="bc-pill bc-pill-mode-once"><i class="fa fa-calendar-check"></i> One-time</span>' : '<span class="bc-pill bc-pill-mode-rec"><i class="fa fa-rotate"></i> Monthly</span>'}</div>
        <div class="bill-card-details"><span class="bill-status-dot ${status[0]}">${status[1]}</span></div>${bar ? `<div class="bill-progress-wrap"><div class="bill-progress-bar ${bar[0]}" style="width:${bar[1]}%"></div><span class="bp-label ${bar[2]}">${bar[3]}</span></div>` : ''}</div>
      <div class="bill-stat"><span class="bill-stat-label">${dateLabel}</span><span class="bill-stat-val">${date}</span></div><div class="bill-stat"><span class="bill-stat-label">${once ? 'Amount' : 'Per cycle'}</span><span class="bill-stat-val">${amount}</span></div></div>`;
    return block('Your bills', 'Click a bill to pay it.', screen(`<div class="tgd-pad tgd-stack">
        ${card('#f59e0b', 'fa-bolt', 'Shop electricity', 'Electricity', false, ['overdue', 'Overdue'], ['bp-overdue', 100, 'bp-label-overdue', 'Overdue'], 'Next due', day(-4), 'Varies by usage')}
        ${card('#6366f1', 'fa-wifi', 'Internet', 'Internet', false, ['active', 'Active'], ['bp-ok', 40, 'bp-label-ok', '18d left'], 'Next due', day(18), '3,500.00')}
        ${card('#8b5cf6', 'fa-tag', 'Van insurance', 'Other', true, ['paid', 'Paid'], null, 'Due date', day(-20), '24,000.00')}</div>`)
      + chips([['fa-rotate', 'Monthly', 'It comes back. You add it only once.'], ['fa-calendar-check', 'One-time', 'You pay it once and it is done.'], ['fa-gauge', 'Varies by usage', 'You enter the amount when you pay.']]));
  };

  // ── 3. Loans and rentals: buildLoanCard(), buildRentalCard() ──────────────
  const card = (icon, name, badge, pills, stats, rows, cls = '') => `<div class="lm-card"><div class="lm-card-header"><div class="lm-card-icon ${cls}"><i class="fa ${icon}"></i></div><div class="lm-card-title-wrap"><span class="lm-card-name">${name}</span><div class="lm-card-pills">${badge}${pills.map(([i, t]) => `<span class="lm-pill lm-pill-cadence"><i class="fa ${i}"></i> ${t}</span>`).join('')}</div></div></div>
      <div class="lm-stats-row">${stats.map(([label, value]) => `<div class="lm-stat-block"><span class="lm-stat-block-label">${label}</span><span class="lm-stat-block-val">${value}</span></div>`).join('')}</div>
      ${rows.length ? `<div class="lm-info-rows">${rows.map(([i, label, value]) => `<div class="lm-info-row"><span class="lm-info-key"><i class="fa ${i}"></i> ${label}</span><span class="lm-info-val">${value}</span></div>`).join('')}</div>` : ''}</div>`;
  const active = '<span class="lm-badge lm-badge-active"><i class="fa fa-circle"></i> Active</span>';
  const loansAndRentals = () => block('Loans and rentals', 'Click a card to see all payments.', screen(`<div class="tgd-pad tgd-two">
      ${tab('loans') ? card('fa-hand-holding-dollar', 'Shop loan', active, [['fa-building-columns', 'City Bank'], ['fa-rotate', 'MONTHLY']], [['PRINCIPAL', money(500000)], ['PAYMENT', money(30000)]], [['fa-calendar', 'Schedule', `${day(-60)} - ${day(480)}`]]) : ''}
      ${tab('rentals') ? card('fa-house', 'Shop', active, [['fa-tag', 'Main shop'], ['fa-rotate', 'MONTHLY']], [['RENT AMOUNT', money(45000)], ['KEY MONEY', money(200000)]], [['fa-calendar', 'Valid until', new Date().getFullYear() + 2]], 'rm-card-icon') : ''}</div>`));
  const months = () => block('What you pay each month', 'Overview adds everything for you.', sum('', [
    ['Bills', money(25000)], ['Loan', money(30000)], ['Shop rent', money(45000)], ['Approx. monthly outflow', money(100000)]]));

  // ── 4. Properties: buildPropertyCard() ────────────────────────────────────
  const properties = () => {
    const soon = '<span class="lm-badge" style="background:#fef9c3;color:#854d0e;border-color:#fde68a"><i class="fa fa-clock"></i> Expiring soon</span>';
    return block('What your business owns', 'The app warns you 60 days before a licence or an agreement ends.', screen(`<div class="tgd-pad tgd-two">
      ${card('fa-truck', 'Delivery van', soon, [['fa-tag', 'vehicle']], [['ASSET VALUE', money(3500000)]], [['fa-calendar-xmark', 'Expiry', day(24)]], 'prop-card-icon')}
      ${card('fa-building', 'Store room', '', [['fa-tag', 'building']], [['ASSET VALUE', money(8000000)]], [['fa-note-sticky', 'Note', 'Behind the main shop']], 'prop-card-icon')}</div>`));
  };

  // ── 5. Budget: renderBudgetSpending() ─────────────────────────────────────
  const budget = () => {
    const line = (name, spent, limit, tone, fill) => {
      const pct = Math.round(spent / limit * 1000) / 10, over = spent > limit;
      return `<div class="bgs-cat-row"><div class="bgs-cat-head"><div class="bgs-cat-title"><span class="bgs-cat-name">${name}</span></div><span class="bgs-cat-pct bgs-tone-${tone}">${pct}% used</span></div>
        <div class="bd-progress-track"><div class="bd-progress-fill ${fill}" style="width:${Math.min(100, pct)}%"></div></div>
        <div class="bgs-cat-metrics">${[['Spent', money(spent)], ['Yearly limit', money(limit)], [over ? 'Over budget' : 'Remaining', money(Math.abs(limit - spent))]].map(([l, v], i) => `<div class="bgs-metric-mini"><span class="bgs-metric-lbl">${l}</span><span class="bgs-metric-val${over && i === 2 ? ' bgs-tone-over' : ''}">${v}</span></div>`).join('')}</div></div>`;
    };
    return block('Spending vs budget', 'What you planned and what you really spent.', screen(`<div class="tgd-pad tgd-stack">
        ${line('Rental', 270000, 540000, 'ok', 'pf-ok')}${line('Bills', 240000, 300000, 'warn', 'pf-warn')}${line('Purchasing', 1230000, 1200000, 'over', 'pf-overdue')}</div>`)
      + chips([['fa-circle-check', 'Green', 'You have enough left.'], ['fa-triangle-exclamation tgd-warn', 'Orange', 'You used 75% or more. Be careful.'], ['fa-circle-xmark', 'Red', 'You spent more than you planned.']]));
  };

  // ── 6. Reports: _srpKpisHtml() ────────────────────────────────────────────
  const report = () => {
    const kpi = (label, value, foot) => `<div class="srp-kpi"><div class="srp-kpi-lbl">${label}</div><div class="srp-kpi-val">${value}</div><div class="srp-kpi-foot"><span class="srp-muted">${foot}</span></div></div>`;
    return block('Sales Reports', 'What you earned in the time you choose.', screen(`<div class="tgd-pad"><div class="srp-kpis">${kpi('Revenue', money(500000), 'All sales')}${kpi('Transactions', 125, '125 POS')}${kpi('Average sale', money(4000), 'For one bill')}${kpi('Gross profit', money(180000), '36% margin')}</div></div>`)
      + chips([['fa-chart-pie', 'Sales summary', 'Revenue, profit and all numbers on one page.'], ['fa-boxes-stacked', 'Product-wise sales', 'Which products you sold, day by day.'], ['fa-users', 'Customer-wise sales', 'What each customer bought and still owes.']]));
  };
  const flow = () => block('Financial Flow Chart', 'A map of your money. Red boxes are late.', `<div class="tgd-flow"><div><span>Bills</span><span>Loans</span><span>Rentals</span></div><i class="fa fa-arrow-right"></i><b>Expenses</b><i class="fa fa-arrow-right"></i><b class="is-main">Your business</b><i class="fa fa-arrow-left"></i><div><span>POS sales</span><span>Invoices</span></div></div>`);

  // ── Steps ─────────────────────────────────────────────────────────────────
  const steps = () => [
    {
      label: 'Welcome', icon: 'fa-coins', title: 'Welcome to Finance',
      lead: 'Everything your business has to pay, in one place. This is only a guide - nothing here changes your data.',
      mock: () => whichOne() + tabsScreen(),
      aside: {
        icon: 'fa-book-open', title: 'How to use this guide', lead: 'Each step is about one part of Finance. Click a step at the top to jump to it.',
        points: [
          { icon: 'fa-image', b: 'Pictures', s: 'They show an example. You cannot click them.' },
          { icon: 'fa-hand-pointer', b: 'Buttons', s: 'Click a button name in the guide to see how to use it.' },
          { icon: 'fa-user-shield', b: 'Your access', s: 'You only see the parts you can open.' },
        ],
        tip: 'Open this guide again any time with the round ? button on the right of the tabs, or Guide in the ribbon.',
      },
    },
    {
      show: tab('bills'), label: 'Bills', icon: 'fa-file-invoice-dollar', group: 'Bills & Loans', title: 'Add and pay your bills',
      lead: 'Add a bill once. The app tells you when to pay it.',
      mock: () => block('From start to end', '', path([['fa-plus', 'Create Bill'], ['fa-bell', 'Get a reminder'], ['fa-money-bill-wave', 'Pay'], ['fa-circle-check', 'Paid']])) + bills(),
      items: [
        { id: 'rb-create-bill', show: hasButton('rb-create-bill'), icon: 'fa-file-invoice-dollar', name: 'Create Bill', what: 'Add a new bill, such as electricity or internet.',
          how: ['Click Create Bill. Enter a name and choose the category.', 'Choose Recurring if it comes again, or One-time.', 'Enter the amount. Is it different each month? Tick that the amount varies by usage.', 'Choose the due date and a reminder, then save.'], next: 'It is in Bills, and in Upcoming Bills on Home.' },
        { icon: 'fa-money-bill-wave', name: 'Pay a bill', what: 'Record that you paid.',
          how: ['Open Bills and click the bill.', 'Click Pay in the row of the month that you pay.', 'Choose the full amount or a part, and the account.', 'Click Confirm payment.'], next: 'The money goes out of that account in the app, and the payment is in Transaction details.' },
        { id: 'rb-bills-list', show: hasButton('rb-bills-list'), icon: 'fa-list', name: 'View Bills', what: 'The list of all your bills.',
          how: ['Click View Bills.', 'Look for red cards. They are late.'], next: 'Click a card to see everything about it.' },
      ],
      legend: { title: 'What the colours mean', rows: [
        { color: '#22c55e', name: 'Green', text: 'You have time.' },
        { color: '#f59e0b', name: 'Orange', text: 'You have to pay soon.' },
        { color: '#ef4444', name: 'Red', text: 'The due date is over.' },
      ] },
      aside: {
        icon: 'fa-lightbulb', title: 'Good to know', lead: 'Answers to common questions.',
        points: [
          { icon: 'fa-rotate', b: 'Every month the same?', s: 'Choose Recurring. You do not add it again.' },
          { icon: 'fa-coins', b: 'Paid only a part?', s: 'Choose Partial. The rest stays open.' },
          { icon: 'fa-code-branch', b: 'Two accounts?', s: 'Allow split payment in the bill. Then you can pay from more than one.' },
        ],
        tip: 'The app does not send money to anyone. Pay first, then record it here.',
      },
    },
    {
      show: tab('loans') || tab('rentals'), label: 'Loans & rent', icon: 'fa-hand-holding-dollar', title: 'Loans and rentals',
      lead: 'See what you still have to pay back, and when the rent is due.',
      mock: () => loansAndRentals() + months(),
      items: [
        { id: 'rb-loans', show: hasButton('rb-loans') && tab('loans'), icon: 'fa-money-bill-trend-up', group: 'Bills & Loans', name: 'Loans', what: 'Money you borrowed from a bank or a person.',
          how: ['Click Loans, then Add Loan.', 'Enter the name, the bank and the amount you borrowed.', 'Enter the interest, how often you pay and the first due date.', 'Choose the account and save.'], next: 'Open the loan to see every payment in Installment schedule.' },
        { id: 'rb-rentals', show: hasButton('rb-rentals') && tab('rentals'), icon: 'fa-house-circle-check', group: 'Assets & Liabilities', name: 'Rentals', what: 'A shop, a room or a machine that you rent.',
          how: ['Click Rentals, then Add Rental.', 'Choose the type and enter the owner.', 'Enter the rent, the first due date and the key money if you paid it.', 'Save it.'], next: 'Open it to pay the rent of each month in Billing schedule.' },
      ],
      aside: {
        icon: 'fa-lightbulb', title: 'Good to know', lead: 'Do not mix them up.',
        points: [
          { icon: 'fa-house', b: 'You rent it', s: 'Something you pay for belongs here.' },
          { icon: 'fa-calendar-days', b: 'You rent it out', s: 'What customers rent from you is in the Sales tab.' },
          { icon: 'fa-key', b: 'Key money', s: 'What you paid to the owner at the start.' },
        ],
        tip: 'Set a reminder a few days before the due date, so the money is ready.',
      },
    },
    {
      show: tab('properties') || tab('modifications') || tab('investments'), label: 'Properties', icon: 'fa-building', group: 'Assets & Liabilities', title: 'What you own and improve',
      lead: 'Keep a list of your buildings, vehicles and machines, and what you spent on them.',
      mock: () => tab('properties') ? properties() : '',
      items: [
        { id: 'rb-properties', show: hasButton('rb-properties') && tab('properties'), icon: 'fa-building', name: 'Properties', what: 'Buildings, land, vehicles and machines.',
          how: ['Click Properties, then Add Property.', 'Enter the name, the type and what it cost.', 'Does a licence or an agreement end? Enter the expiry date.', 'Save it.'], next: 'It shows in Needs attention before it expires.' },
        { show: tab('modifications'), icon: 'fa-screwdriver-wrench', name: 'Modifications', what: 'A renovation or a big repair, such as new shelves.',
          how: ['Open the Modifications tab and click Add Modification.', 'Enter the name, the place and what you think it will cost.', 'When you add a bill for it, choose this modification.'], next: 'Open it and look at Linked bills to see what it really cost.' },
        { show: tab('investments'), icon: 'fa-chart-line', name: 'Investments', what: 'Money you put into a plan, such as a savings or insurance plan.',
          how: ['Open the Investments tab and click Add Investment.', 'Enter the name, how much you pay and how often.', 'Record each payment.'], next: 'You see how close you are to your target.' },
      ],
      aside: {
        icon: 'fa-lightbulb', title: 'Good to know', lead: 'Start with properties.',
        points: [
          { icon: 'fa-link', b: 'Connect a bill', s: 'Choose the property in a bill. Then you see what the place costs you.' },
          { icon: 'fa-calendar-xmark', b: 'Expiry date', s: 'Good for a vehicle licence, insurance or a lease.' },
          { icon: 'fa-note-sticky', b: 'Note', s: 'Write down what you want to remember.' },
        ],
        tip: 'A van, an oven and a computer are properties too.',
      },
    },
    {
      show: tab('budget'), label: 'Budget', icon: 'fa-table-cells', title: 'Plan your spending',
      lead: 'Decide how much you want to spend, then compare it with what you spent.',
      mock: () => block('From start to end', '', path([['fa-plus', 'Add Budget'], ['fa-pen', 'Enter the amounts'], ['fa-bolt', 'Activate Budget'], ['fa-chart-line', 'Compare']])) + budget(),
      items: [
        { icon: 'fa-plus', name: 'Add Budget', what: 'Make a plan for a month or a year.',
          how: ['Open the Budget tab and click Add Budget.', 'Enter a name, monthly or yearly, and the start date.', 'Enter how much you want to spend for each category.', 'Click Save allocations.'], next: 'It is saved, but not in use yet.' },
        { icon: 'fa-bolt', name: 'Activate Budget', what: 'Start to use this budget.',
          how: ['Open the budget.', 'Check the amounts, then click Activate Budget.'], next: 'From now on, the app can stop a payment that goes over the limit.' },
        { icon: 'fa-pen-to-square', name: 'Log actual spend', what: 'Add spending that the app does not know.',
          how: ['Open the budget and click Log actual spend.', 'Choose the category and the month, then enter the amount.'], next: 'It is added to Spent.' },
      ],
      aside: {
        icon: 'fa-lightbulb', title: 'Good to know', lead: 'The app counts most of it for you.',
        points: [
          { icon: 'fa-robot', b: 'By itself', s: 'Bills, loans, rent, salaries and stock you paid for are counted.' },
          { icon: 'fa-ban', b: 'A payment is stopped?', s: 'You reached the limit. Make the amount in the budget higher.' },
          { icon: 'fa-calculator', b: 'Month and year', s: 'Enter one of them. The app works out the other.' },
        ],
        tip: 'First time? Look at what you spent last month and use these numbers.',
      },
    },
    {
      show: tab('sales') || tab('flow'), label: 'Reports', icon: 'fa-chart-column', group: 'Reports', title: 'Profit and reports',
      lead: 'See where your money comes from, and send a report to your accountant.',
      mock: () => (tab('sales') ? report() : '') + (tab('flow') ? flow() : ''),
      items: [
        { id: 'rb-fin-sales', show: hasButton('rb-fin-sales') && tab('sales'), icon: 'fa-chart-bar', name: 'Sales Reports', what: 'Revenue, profit, products and customers.',
          how: ['Click Sales Reports.', 'Choose one of the three reports.', 'Choose the dates, the branch and the counter.', 'Click Export for a PDF or a CSV file.'], next: 'You can open the CSV file in Excel.' },
        { id: 'rb-fin-profit', show: hasButton('rb-fin-profit'), icon: 'fa-chart-line', name: 'Profit Analytics', what: 'What is left after all your costs.',
          how: ['Click Profit Analytics. The Profit page in Home opens.', 'Choose the dates.'], next: 'No Profit page in your Home tab? Then Sales Reports opens.' },
        { show: tab('flow'), icon: 'fa-diagram-project', name: 'Financial Flow Chart', what: 'All costs and income on one picture.',
          how: ['Open the Financial Flow Chart tab.', 'Click a box to open that bill, loan or report.'], next: 'Red boxes are late. Pay them first.' },
        { id: 'rb-fin-refresh', show: hasButton('rb-fin-refresh'), icon: 'fa-arrows-rotate', group: 'Data', name: 'Refresh', what: 'Loads the page again.',
          how: ['Click Refresh when another person changed something.'], next: 'You see the newest numbers.' },
      ],
      aside: {
        icon: 'fa-lightbulb', title: 'Good to know', lead: 'Two kinds of profit.',
        points: [
          { icon: 'fa-chart-bar', b: 'Gross profit', s: 'Sales without what the items cost. It is in Sales Reports.' },
          { icon: 'fa-sack-dollar', b: 'Net profit', s: 'Also without your bills. Open Home, then Profit.' },
          { icon: 'fa-calendar', b: 'Compare', s: 'Choose Last month to see how you did before.' },
        ],
        tip: 'You are ready! Need this again? Click the round ? button on the right of the Finance tabs.',
      },
    },
  ];

  add('finance', { title: 'Finance Guide', brandIcon: 'fa-coins', steps });
})();
