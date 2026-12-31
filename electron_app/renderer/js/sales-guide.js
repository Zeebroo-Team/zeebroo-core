/* ══════════════════════════════════════════════════════════════════════════
   Sales guide - the text and the example pictures of the Sales tab guide.
   The window is js/restaurant-guide.js, the shared parts are js/guide-parts.js. Load after guide-parts.js
   and before restaurant-guide.js.

   The pictures use the HTML classes of the real Sales pages (app.js, index.html), so they look the same.
   When the HTML or a text of a Sales page changes, change it here too.
   ══════════════════════════════════════════════════════════════════════════ */
(() => {
  'use strict';
  const { add, money, day, hasButton, hasTab, num, block, screen, parts, path, chips, sum } = window.GuideParts;

  const tab = view => hasTab(`#sal-subnav [data-sal-view="${view}"]`);
  const TABS = [['transactions', 'fa-receipt', 'Transactions'], ['history', 'fa-clock-rotate-left', 'History'], ['credits', 'fa-hand-holding-dollar', 'Pending Credits'],
    ['quotes', 'fa-file-lines', 'Quotations'], ['invoices', 'fa-file-invoice', 'Invoices'], ['orders', 'fa-box', 'Sales Orders'], ['subscriptions', 'fa-repeat', 'Recurring Sales'],
    ['rentals', 'fa-calendar-days', 'Rental'], ['reverts', 'fa-rotate-left', 'Reverted Bills'], ['cheques', 'fa-money-check', 'Cheques'], ['installments', 'fa-calendar-days', 'Installments']];

  // ── Parts of the pictures ─────────────────────────────────────────────────
  const right = 'style="text-align:right"';
  const kpis = list => `<div class="sal-kpi-bar">${list.map(([label, value, cls = '']) => `<div class="sal-kpi-item"><span class="sal-kpi-label">${label}</span><span class="sal-kpi-val ${cls}">${value}</span></div>`).join('')}</div>`;
  const stats = list => `<div class="qt-stats">${list.map(([label, value, cls = '']) => `<div class="qt-stat ${cls}"><span class="qt-stat-val">${value}</span><span class="qt-stat-lbl">${label}</span></div>`).join('')}</div>`;
  /** heads: '#' in front puts the column on the right. */
  const table = (cls, heads, rows) => `<table class="${cls}"><thead><tr>${heads.map(h => h[0] === '#' ? `<th ${right}>${h.slice(1)}</th>` : `<th>${h}</th>`).join('')}</tr></thead><tbody>${rows.join('')}</tbody></table>`;
  const badge = (color, text) => `<span class="so-badge" style="background:${color}20;color:${color};border-color:${color}40">${text}</span>`;
  const act = (icon, text, cls = '') => `<button type="button" class="qt-act-btn ${cls}"><i class="fa ${icon}"></i> ${text}</button>`;
  const pay = '<button type="button" class="sal-pay-btn"><i class="fa fa-hand-holding-dollar"></i> Pay</button>';
  const warn = '<i class="fa fa-triangle-exclamation sal-profit-warn"></i>';
  const wait = '<i class="fa fa-hourglass-half" style="color:#b45309"></i>';

  // ── 1. Welcome ────────────────────────────────────────────────────────────
  const tabsScreen = () => {
    const shown = TABS.filter(([view]) => tab(view));
    return block('The parts of the screen', '', screen(`
        <div class="fin-subnav">${shown.map(([, icon, text], i) => `<button type="button" class="fin-subnav-btn${i ? '' : ' active'}"><i class="fa ${icon}"></i> ${text}</button>`).join('')}${num(1)}</div>
        <div class="finance-toolbar"><div class="finance-search-wrap"><i class="fa fa-magnifying-glass"></i><input type="text" placeholder="Search sales, customers, receipt no..."></div>${num(2)}</div>
        <div class="sal-period-bar"><button type="button" class="sal-period-btn active">All time</button><button type="button" class="sal-period-btn">Today</button><button type="button" class="sal-period-btn">7 days</button><button type="button" class="sal-period-btn">Custom</button>${num(3)}
          <div class="sal-period-right"><button type="button" class="po-btn-ghost"><i class="fa fa-file-lines"></i> Report</button>${num(4)}</div></div>`)
      + parts([
        ['Tabs', 'Each kind of sale has its own list.'],
        ['Search', 'By number, customer or receipt.'],
        ['Dates', 'Show only today, a week or your own dates.'],
        ['Report', 'Opens the report of the list you see.'],
      ]));
  };

  const whichDocument = () => block('Which one do I need?', '', chips([
    ['fa-cash-register', 'POS sale', 'The customer buys and pays at the counter.'],
    ['fa-file-circle-plus', 'Quotation', 'The customer only wants to know the price.'],
    ['fa-box', 'Sales Order', 'The customer ordered. You deliver later.'],
    ['fa-file-invoice', 'Invoice', 'You send a bill, and the customer pays it.'],
  ]));

  // ── 2. New sale: #sale-wizard in index.html ───────────────────────────────
  const wizard = () => {
    const dots = ['Customer', 'Type', 'Items', 'Finish'].map((label, i) => `<div class="psw-step-dot${i === 1 ? ' active' : i < 1 ? ' done' : ''}"><span>${i + 1}</span><div class="psw-step-label">${label}</div></div>`).join('<div class="psw-step-line"></div>');
    const type = (on, icon, name, text) => `<div class="saw-type-card${on ? ' active' : ''}"><i class="fa ${icon}"></i><div class="saw-type-name">${name}</div><div class="saw-type-desc">${text}</div></div>`;
    return block('Add New Sale asks you 4 short questions', 'This is step 2.', screen(`<div class="psw-card saw-card">
        <div class="psw-header"><div class="psw-header-icon"><i class="fa fa-wand-magic-sparkles"></i></div><div><div class="psw-header-title">Add New Sale</div><div class="psw-header-sub">Put together a quotation, invoice or sales order in a few quick steps</div></div></div>
        <div class="psw-steps">${dots}</div>
        <div class="psw-body"><h3 class="psw-panel-title">What are you creating?</h3><p class="psw-panel-sub">Choose the kind of sale document you want to make.</p>
          <div class="saw-type-grid">${type(true, 'fa-file-circle-plus', 'Quotation', 'A price estimate to send before the sale is confirmed.')}${type(false, 'fa-file-invoice', 'Invoice', 'A billable sale with payment details, ready to be paid.')}${type(false, 'fa-box', 'Sales Order', 'A confirmed order to fulfil and deliver later.')}</div></div>
        <div class="psw-footer"><button type="button" class="psw-btn psw-btn--back"><i class="fa fa-arrow-left"></i> Back</button><span class="psw-step-counter">Step 2 of 4</span><button type="button" class="psw-btn psw-btn--next">Next <i class="fa fa-arrow-right"></i></button></div></div>`, 'is-window'));
  };

  const totalExample = () => block('How the total is made', '', sum('', [
    ['2 x Office chair', money(20000)], ['Discount', `- ${money(1000)}`], ['Tax', `+ ${money(500)}`], ['Total', money(19500)]]));

  // ── 3. Transactions: _salRenderList() ─────────────────────────────────────
  const transactions = () => {
    const line = (no, name, how, status, total, profit) => `<tr><td class="td-ref"><i class="fa fa-receipt" style="margin-right:6px;opacity:.55"></i>${no}</td><td class="td-muted">${day(0)}</td><td class="td-muted">${name}</td><td><span class="sal-channel-chip">POS</span></td>
      <td class="td-muted">${how}</td><td><span class="bs-sales-badge ${status}">${status === 'voided' ? 'Reverted' : 'Completed'}</span></td><td class="td-amt">${money(total)}</td>${profit}</tr>`;
    const profit = (n, sign = '') => `<td class="td-amt sal-profit-pos">${money(n)}${sign}</td>`;
    return block('Every sale in one list', 'Click a row to open the bill, print the receipt or fix it.', screen(`<div class="sal-content-card">
        ${kpis([['Total Transactions', 4], ['Completed', 3], ['Revenue', money(25000), 'accent'], [`Profit ${warn} ${wait}`, money(3900), 'sal-profit-pos'], ['Margin', '30.0%', 'sal-profit-pos']])}
        ${table('sal-tbl', ['Sale #', 'Date / Time', 'Customer', 'Channel', 'Payment', 'Status', '#Total', '#Profit'], [
          line('POS-0104', 'Nimal Perera', 'cash', 'completed', 5000, profit(1500, ` ${warn}`)),
          line('POS-0103', 'Ruwan Silva', `credit <span class="sal-due-chip">Due ${money(8000)}</span> ${pay}`, 'completed', 8000, profit(2400)),
          line('POS-0102', 'ABC Stores', 'cheque <span class="schq-badge schq-badge--pending" style="margin-left:4px">Not claimed</span>', 'completed', 12000, '<td class="td-amt td-muted"><i class="fa fa-hourglass-half" style="margin-right:4px"></i>Not claimed</td>'),
          line('POS-0101', '-', 'cash', 'voided', 3000, '<td class="td-amt td-muted">-</td>'),
        ])}</div>`)
      + chips([
        ['fa-triangle-exclamation tgd-warn', 'Profit is too high', 'An item has no cost price. Add its cost in Inventory.'],
        ['fa-hourglass-half tgd-warn', 'Not claimed', 'The profit counts when the cheque money arrives.'],
        ['fa-rotate-left', 'Reverted', 'This bill was undone. It is not in the revenue.'],
      ]));
  };

  const onlineOffline = () => block('Online and offline sales', 'Tick what you want to see.', screen(`<div class="tgd-pad"><div class="sal-mode-filter" style="margin:0">
      <label class="sal-mode-opt"><input type="checkbox" checked><i class="fa fa-cloud"></i> Online sales <span class="sal-mode-count">247</span></label>
      <label class="sal-mode-opt is-offline"><input type="checkbox" checked><i class="fa fa-plug-circle-xmark"></i> Offline sales <span class="sal-mode-count">3</span></label></div></div>`)
    + chips([['fa-cloud', 'Online sales', 'Sold while the till had internet.'], ['fa-plug-circle-xmark', 'Offline sales', 'Sold without internet. The receipt number starts with OFF.']]));

  // ── 4. Documents: _qtRenderList(), _invRenderList, _soRenderList() ────────
  const docPath = () => {
    const list = [
      ['quotes', 'Quotation', [['fa-pen', 'Draft'], ['fa-paper-plane', 'Mark Sent'], ['fa-circle-check', 'Accept']]],
      ['orders', 'Sales Order', [['fa-clock', 'Pending'], ['fa-circle-check', 'Confirm'], ['fa-gears', 'Processing'], ['fa-check-double', 'Complete']]],
      ['invoices', 'Invoice', [['fa-pen', 'Draft'], ['fa-paper-plane', 'Mark Sent'], ['fa-circle-check', 'Mark Paid']]],
    ].filter(([view]) => tab(view));
    return block('From start to end', 'Open the document and click the next button at the top.', `<div class="tgd-paths">${list.map(([, name, steps]) => `<div><b>${name}</b>${path(steps)}</div>`).join('')}</div>`);
  };

  const invoiceList = () => {
    const line = (no, name, due, status, text, total) => `<tr><td><span class="qt-tbl-num">${no}</span></td><td class="qt-tbl-customer">${name}</td><td class="qt-tbl-muted">${day(-20)}</td><td class="qt-tbl-muted"${status === 'overdue' ? ' style="color:#ef4444;font-weight:600"' : ''}>${day(due)}</td>
      <td><span class="qt-badge qt-badge-${status}">${text}</span></td><td class="qt-tbl-amt">${money(total)}</td><td class="qt-tbl-chevron"><i class="fa fa-chevron-right"></i></td></tr>`;
    return block('The list of invoices', 'Quotations and Sales Orders look almost the same. Click a row to open one.', screen(`<div class="tgd-pad">
        ${stats([['Total', 3], ['Sent', 1, 'blue'], ['Paid', 1, 'green'], ['Overdue', '<span style="color:#ef4444">1</span>'], ['Total Value', money(61500)]])}
        <div class="qt-tbl-wrap">${table('qt-tbl', ['Invoice #', 'Customer', 'Issue Date', 'Due Date', 'Status', '#Amount', ''], [
          line('INV-0012', 'ABC Stores', 10, 'sent', 'Sent', 19500), line('INV-0011', 'Ruwan Silva', -5, 'overdue', 'Overdue', 12000), line('INV-0010', 'Nimal Perera', -8, 'paid', 'Paid', 30000)])}</div></div>`));
  };

  // ── 5. Money to collect: _pcRender(), _schqRender(), installment-collect.js ─
  const creditCard = () => block('Customers who pay later', 'Red means the due date is over.', screen(`<div class="tgd-pad"><div class="pc-customer-card has-overdue expanded" style="margin:0">
      <div class="pc-customer-hdr"><div class="pc-customer-avatar">R</div><div class="pc-customer-info"><div class="pc-customer-name">Ruwan Silva</div><div class="pc-customer-meta">0771234567 · 2 sales</div></div>
        <div class="pc-customer-right"><div class="pc-customer-total">${money(13000)}</div><div class="pc-overdue-badge"><i class="fa fa-triangle-exclamation"></i> Overdue ${money(5000)}</div></div><button type="button" class="sal-pay-btn pc-pay-all"><i class="fa fa-hand-holding-dollar"></i> Pay</button>${num(1)}</div>
      <div class="pc-sales-table-wrap">${table('pc-sales-table', ['Sale #', 'Date', 'Due Date', '#Total', '#Paid', '#Due', ''], [
        `<tr class="pc-sale-row overdue"><td style="font-weight:700">POS-0088</td><td>${day(-35)}</td><td><span class="pc-due-date">${day(-5)}</span><span class="pc-overdue-tag"><i class="fa fa-triangle-exclamation"></i> Overdue</span></td><td ${right}>${money(7000)}</td><td style="text-align:right;color:#16a34a">${money(2000)}</td><td style="text-align:right;font-weight:700">${money(5000)}</td><td ${right}>${pay}${num(2)}</td></tr>`,
        `<tr class="pc-sale-row"><td style="font-weight:700">POS-0103</td><td>${day(0)}</td><td><span class="pc-due-date">${day(30)}</span></td><td ${right}>${money(8000)}</td><td ${right}>-</td><td style="text-align:right;font-weight:700">${money(8000)}</td><td ${right}>${pay}</td></tr>`,
      ])}</div></div></div>`)
    + parts([['Pay for everything', 'The money goes to the oldest bills first.'], ['Pay for one bill', 'The money goes only to this bill.']]));

  const cheques = () => {
    const line = (no, bank, date, name, bill, badgeHtml, total, acts) => `<tr><td class="td-ref"><i class="fa fa-money-check" style="margin-right:6px;opacity:.55"></i>${no}<div class="schq-sub">${bank}</div></td><td class="td-muted">${date}</td><td class="td-muted">${name}</td><td class="td-muted">${bill}</td><td>${badgeHtml}</td><td class="td-amt">${money(total)}</td><td>${acts}</td></tr>`;
    const mark = (key, text) => `<span class="schq-badge schq-badge--${key}">${text}</span>`;
    const acts = (text, bounce) => `<div class="schq-actions"><button type="button" class="schq-btn schq-btn--claim"><i class="fa fa-building-columns"></i> ${text}</button>${bounce ? '<button type="button" class="schq-btn schq-btn--bounce"><i class="fa fa-ban"></i></button>' : ''}</div>`;
    return block('Cheques from customers', 'The number on the tab is how many you can take to the bank now.', screen(`<div class="sal-content-card">${table('sal-tbl', ['Cheque #', 'Cheque Date', 'Customer', 'Bill #', 'Status', '#Amount', ''], [
        line('004512', 'City Bank', day(0), 'ABC Stores', 'POS-0102', mark('due', 'Due to claim'), 12000, acts('Claim', true)),
        line('118820', 'People Bank', day(12), 'Nimal Perera', 'POS-0097', mark('pending', 'Pending'), 6000, acts('Claim', true)),
        line('004498', 'City Bank', day(-9), 'Ruwan Silva', 'POS-0091', mark('bounced', 'Bounced'), 4000, acts('Claim again', false)),
      ])}</div>`)
      + chips([['fa-building-columns', 'Claim', 'The bank paid the cheque. Click it when you have the money.'], ['fa-ban', 'Bounced', 'The bank sent the cheque back without paying.']]));
  };

  const installments = () => block('Installments', 'The customer pays for one product in parts.', screen(`<div class="sal-content-card">${table('sal-tbl', ['Plan #', 'Customer', 'Product', 'Plan', '#Total', '#Paid', '#Balance', 'Next due', 'Status', ''], [
      `<tr><td class="td-ref">INS-0007</td><td class="td-muted">Nimal Perera</td><td>Washing machine</td><td class="td-muted">6 x ${money(10000)}<div class="schq-sub">2 of 6 paid</div></td><td class="td-amt">${money(60000)}</td><td class="td-amt">${money(20000)}</td><td class="td-amt">${money(40000)}</td><td class="td-muted">${day(6)}<div class="schq-sub">${money(10000)}</div></td><td>${badge('#22c55e', 'Active')}</td><td><button type="button" class="po-btn-ghost"><i class="fa fa-hand-holding-dollar"></i> Pay</button></td></tr>`])}</div>`));

  // ── 6. Repeat and rental: _subsRenderList(), _prentalRenderList() ─────────
  const recurring = () => block('Recurring sales', 'A product the customer pays for again and again, such as a monthly plan. The row comes by itself when you sell it.', screen(`<div class="tgd-pad"><div class="qt-tbl-wrap">${table('qt-tbl', ['Customer', 'Product', 'Period', '#Price', 'Status', 'Next Billing', 'Actions'], [
      `<tr><td class="qt-tbl-customer">Nimal Perera</td><td>Gym membership</td><td class="qt-tbl-muted">Monthly</td><td class="qt-tbl-amt">${money(5000)}</td><td>${badge('#22c55e', 'Active')}</td><td class="qt-tbl-muted">${day(3)} <span class="subs-due-badge subs-due-soon"><i class="fa fa-clock"></i> Due in 3d</span></td><td><div class="tgd-acts">${act('fa-rotate', 'Renew')}${act('fa-pause', 'Pause')}${act('fa-ban', 'Cancel', 'danger')}</div></td></tr>`])}</div></div>`)
    + chips([['fa-rotate', 'Renew', 'Moves the next billing date to the next period.'], ['fa-pause', 'Pause', 'Stops it for some time. Click Resume to start again.'], ['fa-ban', 'Cancel', 'The customer does not want it any more.']]));

  const rental = () => block('Rental', 'A product the customer takes and brings back. The row comes by itself when you rent it out in the POS.', screen(`<div class="tgd-pad"><div class="qt-tbl-wrap">${table('qt-tbl', ['Customer', 'Product', '#Qty', '#Daily Rate', 'Rented', 'Due', '#Total', 'Status', 'Actions'], [
      ['Ruwan Silva', 'Camera', 2000, -5, -2, 6000, '#ef4444', 'Overdue'], ['ABC Stores', 'Generator', 4000, -1, 2, 12000, '#22c55e', 'Active'],
    ].map(([name, product, rate, from, to, total, color, text]) => `<tr><td class="qt-tbl-customer">${name}</td><td>${product}</td><td class="qt-tbl-amt">1</td><td class="qt-tbl-amt">${money(rate)}</td><td class="qt-tbl-muted">${day(from)}</td><td class="qt-tbl-muted">${day(to)}</td><td class="qt-tbl-amt">${money(total)}</td><td>${badge(color, text)}</td><td>${act('fa-rotate-left', 'Mark Returned')}</td></tr>`))}</div></div>`));
  const lateFee = () => block('When it comes back late', 'Example: a camera, 3 days for the rent and 2 days late. The late fee is 0.75 of the daily rate for each day.', sum('', [
    [`Rent: 3 days x ${money(2000)}, already paid`, money(6000)], [`Late fee: 2 days x ${money(2000)} x 0.75`, `+ ${money(3000)}`], ['Total', money(9000)]]));

  // ── 7. Fix and close: #sal-revert-overlay, _eodLoad() ─────────────────────
  const returnOrRevert = () => block('Return or Revert Bill?', '', chips([
    ['fa-box-open', 'Return', 'The bill was right, but the customer brings something back. You choose the items.'],
    ['fa-rotate-left', 'Revert Bill', 'The bill was a mistake. The whole bill is undone.'],
  ]));

  const revertWindow = () => {
    const line = (label, value, cls = '') => `<div class="srv-sum-row ${cls}"><span>${label}</span><strong>${value}</strong></div>`;
    return block('Revert a wrong bill', 'Open the bill in Transactions, then click Revert Bill at the top.', screen(`<div class="eod-modal"><div class="eod-modal-header"><span><i class="fa fa-rotate-left"></i> Revert Bill #POS-0101</span></div>
        <div class="eod-modal-body"><div class="srv-summary">${line('Bill total', money(3000))}${line('Items back to stock', '2 units')}${line('Give back to customer (Cash)', money(3000), 'srv-sum-total')}</div>
          <div class="srv-reason-list">${['Wrong items billed', 'Wrong quantity entered', 'Duplicate bill', 'Other'].map((t, i) => `<label class="srv-reason"><input type="radio"${i ? '' : ' checked'}> <span>${t}</span></label>`).join('')}</div></div>
        <div class="eod-modal-footer" style="justify-content:flex-end"><button type="button" class="psm-btn-cancel">Cancel</button><button type="button" class="eod-settle-btn srv-confirm-btn"><i class="fa fa-rotate-left"></i> Revert Bill</button></div></div>`, 'is-window'));
  };

  // Two ways to close the day, as in the POS settings
  const inDrawer = () => !!state.receiptSettings?.dont_settle_to_account;
  const endOfDay = () => {
    const stat = (label, value, cls = '') => `<div class="eod-stat ${cls}"><p class="eod-stat__label">${label}</p><p class="eod-stat__value">${value}</p></div>`;
    const drawer = inDrawer();
    return block('Close the day', drawer ? 'Count the cash in the drawer. It must be the same as Cash Balance.' : 'Check the sales, then send the money to your bank account in the app.', screen(`<div class="eod-modal"><div class="eod-modal-header"><span><i class="fa fa-building-columns"></i> End of Day Settlement</span></div>
        <div class="eod-modal-body">${drawer
          ? `<p class="eod-section-lbl"><i class="fa fa-cash-register"></i> Cash Drawer</p><div class="eod-summary-bar eod-summary-bar--4">${stat('Opening Float', money(5000))}${stat('Cash Sales', money(20000))}${stat('Withdrawals', money(4000), 'eod-stat--warn')}${stat('Cash Balance', money(21000), 'eod-stat--highlight')}</div>`
          : `<p class="eod-section-lbl"><i class="fa fa-clock"></i> Pending settlement (12)</p><div class="eod-summary-bar">${stat('Unsettled Sales', 12, 'eod-stat--highlight')}${stat('Cash Pending', money(20000), 'eod-stat--highlight')}${stat('Card Pending', money(9000), 'eod-stat--highlight')}</div>`}</div>
        <div class="eod-modal-footer">${drawer ? '<span></span><button type="button" class="psm-btn-cancel"><i class="fa fa-arrow-up-from-bracket"></i> Withdraw Cash</button>'
          : `<span class="eod-footer-info">12 sales · ${money(29000)} unsettled</span><button type="button" class="eod-settle-btn"><i class="fa fa-check-circle"></i> Settle All to Bank</button>`}</div></div>`, 'is-window'));
  };

  // ── Steps ─────────────────────────────────────────────────────────────────
  const steps = () => {
    const docs = tab('quotes') || tab('invoices') || tab('orders');
    const canNew = ['rb-sal-new-wizard', 'rb-sal-new-invoice', 'rb-sal-new-quotation', 'rb-so-new'].some(hasButton);
    return [
      {
        label: 'Welcome', icon: 'fa-receipt', title: 'Welcome to Sales',
        lead: 'See every sale, send quotations and invoices, collect money and fix mistakes. This is only a guide - nothing here changes your data.',
        mock: () => whichDocument() + tabsScreen(),
        aside: {
          icon: 'fa-book-open', title: 'How to use this guide', lead: 'Each step is about one part of Sales. Click a step at the top to jump to it.',
          points: [
            { icon: 'fa-image', b: 'Pictures', s: 'They show an example. You cannot click them.' },
            { icon: 'fa-hand-pointer', b: 'Buttons', s: 'Click a button name in the guide to see how to use it.' },
            { icon: 'fa-user-shield', b: 'Your access', s: 'You only see the parts you can open.' },
          ],
          tip: 'Open this guide again any time with the round ? button on the right of the tabs, or Guide in the ribbon.',
        },
      },
      {
        show: canNew, label: 'New sale', icon: 'fa-wand-magic-sparkles', group: 'Create', title: 'Make a new sale',
        lead: 'Make a quotation, an invoice or a sales order. For a quick sale at the counter, use the POS.',
        mock: () => (hasButton('rb-sal-new-wizard') ? wizard() : '') + totalExample(),
        items: [
          { id: 'rb-sal-new-wizard', show: hasButton('rb-sal-new-wizard'), icon: 'fa-wand-magic-sparkles', name: 'Add New Sale', what: 'Helps you step by step. Best when you are new.',
            how: ['Search the customer, add a new one, or click Continue as walk-in.', 'Choose Quotation, Invoice or Sales Order.', 'Add the items with the quantity and price.', 'Check the dates and the total, then click Finish.'], next: 'It is saved and opens, so you can print it.' },
          { id: 'rb-sal-new-quotation', show: hasButton('rb-sal-new-quotation'), icon: 'fa-file-circle-plus', name: 'New Quotation', what: 'A price for a customer who has not decided yet.',
            how: ['Choose the customer.', 'Click Add Line for each item.', 'Enter until when the price is valid.', 'Click Save Quotation.'], next: 'It is a Draft in Quotations. Nothing leaves your stock.' },
          { id: 'rb-so-new', show: hasButton('rb-so-new'), icon: 'fa-box', name: 'New Sales Order', what: 'The customer ordered, and you deliver later.',
            how: ['Choose the customer and the delivery date.', 'Click Add Line for each item.', 'Click Save Order.'], next: 'It is Pending in Sales Orders. Click Confirm there when you are sure.' },
          { id: 'rb-sal-new-invoice', show: hasButton('rb-sal-new-invoice'), icon: 'fa-file-invoice', name: 'New Invoice', what: 'A bill that the customer pays by a due date.',
            how: ['Choose the customer and the due date.', 'Click Add Line for each item. Enter a discount or tax if you need one.', 'Click Save Invoice.'], next: 'It shows in Invoices. Open it to print it or mark it as paid.' },
        ],
        aside: {
          icon: 'fa-lightbulb', title: 'Good to know', lead: 'You can use any of the buttons. They make the same documents.',
          points: [
            { icon: 'fa-person-walking', b: 'Walk-in', s: 'You do not need a customer name for a small sale.' },
            { icon: 'fa-user-plus', b: 'New customer', s: 'Add the customer inside Add New Sale. You do not have to leave it.' },
            { icon: 'fa-pen', b: 'A mistake?', s: 'Open the document and click Edit while the button is there.' },
          ],
          tip: 'The customer pays now at the counter? Use the POS. It is faster.',
        },
      },
      {
        show: tab('transactions') || tab('history'), label: 'Transactions', icon: 'fa-receipt', group: 'Transactions', title: 'Find and read your sales',
        lead: 'Every sale is here, with the payment and the profit.',
        mock: () => transactions() + onlineOffline(),
        items: [
          { id: 'rb-sal-all', show: hasButton('rb-sal-all'), icon: 'fa-list', name: 'All Sales', what: 'The list of all sales.',
            how: ['Click All Sales.', 'Choose the dates, the payment and the status.', 'Click a row to open the bill.'], next: 'In the bill you can click Receipt to print it again, Return or Revert Bill.' },
          { id: 'rb-sal-pos', show: hasButton('rb-sal-pos'), icon: 'fa-cash-register', name: 'POS Sales', what: 'Only the sales made at the counter.',
            how: ['Click POS Sales.', 'Click All Sales to see everything again.'], next: 'Sales of your online store are left out.' },
          { show: tab('history'), icon: 'fa-clock-rotate-left', name: 'History', what: 'A chart of your revenue, with the sales under it.',
            how: ['Open the History tab.', 'Choose 7, 30 or 90 days, this month or your own dates.', 'Filter by channel, status or payment.'], next: 'The numbers, the chart and the list change together.' },
          { id: 'rb-sal-customers', show: hasButton('rb-sal-customers'), icon: 'fa-users', group: 'Customers', name: 'Customers', what: 'Your customers and what they bought.',
            how: ['Click Customers.', 'Search a name or phone number and click it.'], next: 'You see the details and sales of that customer.' },
          { id: 'rb-sal-refresh', show: hasButton('rb-sal-refresh'), icon: 'fa-arrows-rotate', group: 'Data', name: 'Refresh', what: 'Loads the sales again.',
            how: ['Click Refresh when another person made a sale and you do not see it yet.'], next: 'The list shows the newest sales.' },
        ],
        legend: { title: 'What the numbers on top mean', rows: [
          { color: '#4e8ef7', name: 'Revenue', text: 'All money from completed sales.' },
          { color: '#16a34a', name: 'Profit', text: 'Revenue without what the items cost you.' },
          { color: '#8e8e93', name: 'Margin', text: 'How much of each 100 is profit.' },
        ] },
        aside: {
          icon: 'fa-lightbulb', title: 'Good to know', lead: 'The numbers follow your filters.',
          points: [
            { icon: 'fa-filter', b: 'A sale is missing?', s: 'Click All time and set the filters to All.' },
            { icon: 'fa-plug-circle-xmark', b: 'Receipt with OFF', s: 'Search the OFF number of the receipt. It finds the sale too.' },
            { icon: 'fa-file-lines', b: 'Report', s: 'Click Report to see the numbers of this list as a report.' },
          ],
          tip: 'Keep the mouse on a profit to see the cost and the margin of that sale.',
        },
      },
      {
        show: docs, label: 'Documents', icon: 'fa-file-invoice', group: 'Transactions', title: 'Quotations, orders and invoices',
        lead: 'Follow each document from the first draft until it is paid or delivered.',
        mock: () => docPath() + (tab('invoices') ? invoiceList() : ''),
        items: [
          { show: tab('quotes'), icon: 'fa-file-lines', name: 'Quotations', what: 'Prices you gave to customers.',
            how: ['Click a quotation to open it.', 'Click Print and give it to the customer, then click Mark Sent.', 'Click Accept or Reject when the customer answers.'], next: 'Accepted quotations are easy to find with the Accepted button on top.' },
          { show: tab('orders'), icon: 'fa-box', name: 'Sales Orders', what: 'Orders that you deliver later.',
            how: ['Click an order to open it.', 'Click Confirm when you are sure.', 'Click Processing while you prepare it, and Complete when it is delivered.'], next: 'Confirm makes an invoice by itself and takes the items out of your stock.' },
          { show: tab('invoices'), icon: 'fa-file-invoice', name: 'Invoices', what: 'Bills that customers pay by a due date.',
            how: ['Click an invoice to open it.', 'Click Print and give it to the customer, then click Mark Sent.', 'When the money is here, click Mark Paid.'], next: 'A paid invoice cannot be deleted or cancelled.' },
          { id: 'rb-sal-invoice-setup', show: hasButton('rb-sal-invoice-setup'), icon: 'fa-sliders', name: 'Invoice Setup', what: 'How your printed invoice looks.',
            how: ['Click Invoice Setup.', 'Choose a template, the colour and the paper size.', 'Look at the preview and save.'], next: 'Every invoice you print looks like this.' },
          { id: 'rb-sal-quotation-setup', show: hasButton('rb-sal-quotation-setup'), icon: 'fa-file-pen', name: 'Quotation Setup', what: 'How your printed quotation looks.',
            how: ['Click Quotation Setup.', 'Choose a template, the colour and the paper size.', 'Look at the preview and save.'], next: 'It is separate from the invoice, so both can look different.' },
        ],
        legend: { title: 'What the status means', rows: [
          { color: '#8e8e93', name: 'Draft', text: 'You are still working on it.' },
          { color: '#4e8ef7', name: 'Sent', text: 'The customer has it.' },
          { color: '#16a34a', name: 'Accepted or Paid', text: 'The customer said yes, or paid.' },
          { color: '#ef4444', name: 'Overdue', text: 'The due date is over and it is not paid.' },
        ] },
        aside: {
          icon: 'fa-lightbulb', title: 'Good to know', lead: 'Answers to common questions.',
          points: [
            { icon: 'fa-paper-plane', b: 'Mark Sent', s: 'It only changes the status. It does not send an email.' },
            { icon: 'fa-money-bill', b: 'Mark Paid', s: 'Click it only when you really have the money.' },
            { icon: 'fa-hourglass-end', b: 'Old quotations', s: 'Choose Expired to see prices that are not valid any more.' },
          ],
          tip: 'Set up the template once before you print your first invoice.',
        },
      },
      {
        show: tab('credits') || tab('cheques') || tab('installments'), label: 'Collect', icon: 'fa-hand-holding-dollar', title: 'Money to collect',
        lead: 'Customers who still have to pay: on credit, by cheque or in parts.',
        mock: () => (tab('credits') ? creditCard() : '') + (tab('cheques') ? cheques() : '') + (tab('installments') ? installments() : ''),
        items: [
          { show: tab('credits'), icon: 'fa-hand-holding-dollar', name: 'Pending Credits', what: 'Customers who bought on credit and have not paid all.',
            how: ['Open Pending Credits and find the customer.', 'Click Pay.', 'Enter the amount and how the customer pays.', 'Click Receive Payment.'], next: 'The amount goes down. When it is all paid, the customer leaves this list.' },
          { show: tab('cheques'), icon: 'fa-money-check', name: 'Cheques', what: 'Cheques that customers gave you at the counter.',
            how: ['Choose Due to Claim to see what to take to the bank.', 'Click Claim when the bank has paid.', 'Click the red button if the bank sent it back.'], next: 'The profit of that sale counts after Claim.' },
          { show: tab('installments'), icon: 'fa-calendar-days', name: 'Installments', what: 'Products that customers pay for in parts.',
            how: ['Click Overdue or Due in 7 days to see who to call.', 'Click Pay when the customer brings money.', 'Click a row to see all payments of the plan.'], next: 'The balance goes down and the next due date moves.' },
        ],
        aside: {
          icon: 'fa-lightbulb', title: 'Good to know', lead: 'Look here once a day.',
          points: [
            { icon: 'fa-triangle-exclamation', b: 'Overdue first', s: 'Choose Overdue Only and call these customers first.' },
            { icon: 'fa-coins', b: 'Part payments', s: 'A customer can pay a little now and the rest later.' },
            { icon: 'fa-receipt', b: 'From the sales list', s: 'You can also click Pay on a credit sale in Transactions.' },
          ],
          tip: 'Always choose the customer when you sell on credit. Without a customer you cannot collect the money here.',
        },
      },
      {
        show: tab('subscriptions') || tab('rentals'), label: 'Repeat', icon: 'fa-repeat', title: 'Recurring sales and rental',
        lead: 'Products that customers pay for every month, or take and bring back.',
        mock: () => (tab('subscriptions') ? recurring() : '') + (tab('rentals') ? rental() + lateFee() : ''),
        items: [
          { show: tab('subscriptions'), icon: 'fa-repeat', name: 'Recurring Sales', what: 'Who pays again, how much and when.',
            how: ['Look at Next Billing to see who has to pay soon.', 'Click Renew when it goes on for the next period.', 'Click a row to see the details.'], next: 'The next billing date moves to the next week, month or year.' },
          { show: tab('rentals'), icon: 'fa-calendar-days', name: 'Rental', what: 'What is with customers now, and when it must come back.',
            how: ['Choose Overdue to see what is late.', 'When the product is back, click Mark Returned.', 'Check the late fee in the window and confirm.'], next: 'The product is back in your stock. If it was late, collect the late fee from the customer.' },
        ],
        aside: {
          icon: 'fa-lightbulb', title: 'Good to know', lead: 'You do not add rows here by hand.',
          points: [
            { icon: 'fa-box', b: 'Set it on the product', s: 'Turn on subscription or rental when you add or edit the product.' },
            { icon: 'fa-cash-register', b: 'Then sell it', s: 'The row comes here by itself after the sale.' },
            { icon: 'fa-clock', b: 'Due soon', s: 'An orange label shows what is due in the next 7 days.' },
          ],
          tip: 'Check Overdue in Rental every morning.',
        },
      },
      {
        label: 'Fix & close', icon: 'fa-rotate-left', group: 'Returns', title: 'Fix mistakes and close the day',
        lead: 'Take items back, undo a wrong bill, and check the money in the evening.',
        mock: () => returnOrRevert() + revertWindow() + (hasButton('rb-eod-open') ? endOfDay() : ''),
        items: [
          { id: 'rb-sal-return', show: hasButton('rb-sal-return'), icon: 'fa-rotate-left', name: 'Returns', what: 'A customer brings something back and gets money.',
            how: ['Click Returns and search the sale number or the customer.', 'Click the sale and tick the items that came back.', 'Choose how you give the money back, and a reason if you want.', 'Click Process Return.'], next: 'The rest of the bill stays as it is.' },
          { show: tab('reverts'), icon: 'fa-rotate-left', name: 'Reverted Bills', what: 'All bills that were undone, with the reason and the person.',
            how: ['Open the Reverted Bills tab.', 'Filter by reason or dates.', 'Click a row to see the details.'], next: 'Look here if you want to know why a bill is not in the revenue.' },
          { id: 'rb-eod-open', show: hasButton('rb-eod-open'), icon: 'fa-building-columns', group: 'Settlement', name: 'End of Day', what: 'Shows the sales of today and the money you should have.',
            how: inDrawer() ? ['Click End of Day after the last sale.', 'Click Cash, Card and Credit to check the sales.', 'Count the cash and compare it with Cash Balance.', 'Taking money out? Click Withdraw Cash.']
              : ['Click End of Day after the last sale.', 'Click Cash, Card and Credit to check the sales.', 'Compare the cash with your drawer.', 'Click Settle All to Bank.'],
            next: inDrawer() ? 'The money you take out is saved with a note.' : 'The sales are settled and the day shows under Recent settlements.' },
        ],
        aside: {
          icon: 'fa-lightbulb', title: 'Good to know', lead: 'Nothing is lost when you fix a bill.',
          points: [
            { icon: 'fa-boxes-stacked', b: 'Stock', s: 'Reverting a bill puts its items back into your stock.' },
            { icon: 'fa-money-bill', b: 'Money', s: 'The window shows how much to give back to the customer.' },
            { icon: 'fa-money-check', b: 'Paid by cheque', s: 'If the cheque is not claimed yet, give the cheque back.' },
          ],
          tip: 'You are ready! Need this again? Click the round ? button on the right of the Sales tabs.',
        },
      },
    ];
  };

  add('sales', { title: 'Sales Guide', brandIcon: 'fa-receipt', steps });
})();
