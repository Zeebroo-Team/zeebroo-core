/* ══════════════════════════════════════════════════════════════════════════
   Inventory guide - the text and the example pictures of the Inventory tab guide.
   The window is js/restaurant-guide.js, the shared parts are js/guide-parts.js. Load after guide-parts.js
   and before restaurant-guide.js. The pictures use the HTML classes of the real Inventory pages (app.js,
   index.html). When the HTML or a text of an Inventory page changes, change it here too.
   ══════════════════════════════════════════════════════════════════════════ */
(() => {
  'use strict';
  const { add, money, day, hasButton, hasTab, num, block, screen, parts, path, chips, sum } = window.GuideParts;

  const tab = view => hasTab(`#inv-subnav [data-inv-view="${view}"]`);
  const TABS = [['products', 'fa-boxes-stacked', 'Products'], ['ingredients', 'fa-carrot', 'Ingredients'], ['po', 'fa-file-invoice', 'Purchase Orders'], ['grn', 'fa-truck-ramp-box', 'Goods Receive'],
    ['cheques', 'fa-money-check', 'Cheques'], ['audit', 'fa-clipboard-list', 'Stock Audit'], ['transfer', 'fa-right-left', 'Stock Transfer'], ['categories', 'fa-tags', 'Categories'],
    ['discounts', 'fa-tag', 'Discounts'], ['brands', 'fa-award', 'Brands'], ['countries', 'fa-earth-americas', 'Countries'], ['barcodes', 'fa-barcode', 'Barcodes']];

  // ── Parts of the pictures ─────────────────────────────────────────────────
  const right = 'style="text-align:right"';
  /** heads: '#' in front puts the column on the right. */
  const table = (cls, heads, rows) => `<table class="${cls}"><thead><tr>${heads.map(h => h[0] === '#' ? `<th ${right}>${h.slice(1)}</th>` : `<th>${h}</th>`).join('')}</tr></thead><tbody>${rows.join('')}</tbody></table>`;
  const state3 = (cls, text) => `<span class="po-status-badge ${cls}">${text}</span>`;
  const search = text => `<div class="inv-search-wrap"><i class="fa fa-magnifying-glass"></i><input type="text" placeholder="${text}"></div>`;

  // ── 1. Welcome ────────────────────────────────────────────────────────────
  const tabsScreen = () => block('The parts of the screen', '', screen(`
      <div class="inv-subnav">${TABS.filter(([view]) => tab(view)).map(([, icon, text], i) => `<button type="button" class="inv-subnav-btn${i ? '' : ' active'}"><i class="fa ${icon}"></i> ${text}</button>`).join('')}${num(1)}</div>
      <div class="inv-toolbar">${search('Search products')}${num(2)}<button type="button" class="po-add-btn cat-add-btn" style="margin-left:auto"><i class="fa fa-plus"></i> New Product</button>${num(3)}</div>`)
    + parts([['Tabs', 'Each part of your stock has its own list.'], ['Search', 'By name or barcode.'], ['New', 'Every list has its own button to add something.']]));
  const stockPath = () => block('How your stock moves', '', path([['fa-box', 'Add the product'], ['fa-truck-ramp-box', 'Receive it'], ['fa-cash-register', 'Sell it'], ['fa-clipboard-list', 'Count it']])
    + `<div style="margin-top:12px">${sum('Example: water bottle', [['You had', 5], ['You received', '+ 20'], ['You sold', '- 8'], ['In stock now', 17]])}</div>`);

  // ── 2. Products: loadInventory() ──────────────────────────────────────────
  const products = () => {
    const line = (icon, name, sku, cat, price, stock, cls, text) => `<tr class="inv-row"><td><div class="inv-thumb-ph"><i class="fa ${icon}"></i></div></td><td><span class="inv-name">${name}</span><br><span class="inv-sku">${sku}</span></td><td class="inv-cat">${cat}</td><td class="inv-price">${price.toFixed(2)}</td><td class="inv-stock-cell">${stock}</td><td style="text-align:center"><span class="inv-status inv-status-${cls}">${text}</span></td></tr>`;
    return block('Your products', 'Click a product to see its prices, stock and pictures.', screen(`<table class="inv-table"><thead><tr><th style="width:48px"></th><th>Product</th><th>Category</th><th style="text-align:right">Price</th><th style="text-align:center">Stock</th><th style="text-align:center">Status</th></tr></thead><tbody>
        ${line('fa-bottle-water', 'Water bottle', '4790001', 'Drinks', 1200, 17, 'ok', 'In stock')}${line('fa-shirt', 'T-shirt', '4790002', 'Clothes', 2500, 4, 'low', 'Low stock')}${line('fa-mug-hot', 'Coffee mug', '4790003', 'Kitchen', 900, 0, 'out', 'Out of stock')}</tbody></table>`)
      + chips([['fa-circle-check', 'In stock', 'You have enough.'], ['fa-triangle-exclamation tgd-warn', 'Low stock', '5 or less are left. Order more.'], ['fa-circle-xmark', 'Out of stock', 'Nothing is left.']]));
  };
  const productPrices = () => {
    const field = (label, value, must) => `<div class="po-field"><label class="po-field-label">${label}${must ? ' <span class="po-required">*</span>' : ''}</label><input type="text" class="po-field-input" value="${value}"></div>`;
    return block('Your prices', 'They are in the Pricing &amp; Stock part of New Product.', screen(`<div class="tgd-pad"><div class="tgd-three">${field(`Cost Price ${num(1)}`, '800.00')}${field(`Selling Price ${num(2)}`, '1200.00', true)}${field(`Wholesale Price ${num(3)}`, '1000.00')}</div></div>`)
      + parts([['Cost Price', 'What you pay for it. Your profit needs this.'], ['Selling Price', 'What the customer pays.'], ['Wholesale Price', 'For customers who buy a lot. You can leave it empty.']])
      + `<div style="margin-top:12px">${sum('', [['Selling Price', money(1200)], ['Cost Price', `- ${money(800)}`], ['Your profit for one', money(400)]])}</div>`);
  };

  // ── 3. Buying: _poRenderTable(), _grnRenderList() ─────────────────────────
  const orders = () => {
    const line = (no, who, date, total, cls, text) => `<tr class="po-row"><td><strong>${no}</strong></td><td>${who}</td><td>${date}</td><td>${money(total)}</td><td>${state3(cls, text)}</td></tr>`;
    return block('Purchase orders', 'What you ordered from your suppliers.', screen(`<div class="tgd-pad">${table('po-table', ['PO #', 'Supplier', 'Date', 'Total', 'Status'], [
      line('PO-0023', 'Lanka Drinks', day(0), 16000, 'draft', 'Draft'), line('PO-0022', 'City Clothes', day(-2), 30000, 'ordered', 'Ordered'), line('PO-0021', 'Lanka Drinks', day(-6), 24000, 'partially_received', 'Partial'), line('PO-0020', 'Home Goods', day(-12), 9000, 'received', 'Received')])}</div>`));
  };
  const received = () => {
    const line = (no, po, who, total, cls, text, pay) => `<tr class="po-row"><td><strong>${no}</strong></td><td>${po}</td><td>${who}</td><td>${day(-1)}</td><td ${right}>${money(total)}</td><td><span class="grn-payment-badge grn-badge-${cls}">${text}</span></td><td style="text-align:center">${pay ? '<button type="button" class="grn-pay-row-btn"><i class="fa fa-money-bill-wave"></i></button>' : ''}</td></tr>`;
    return block('Goods receive', 'What really came, and if you paid for it. This adds the items to your stock.', screen(`<div class="tgd-pad">${table('po-table', ['GRN #', 'PO #', 'Supplier', 'Date', '#Total', 'Payment', ''], [
      line('GRN-0031', 'PO-0021', 'Lanka Drinks', 18000, 'pending', 'Pending', true), line('GRN-0030', 'PO-0019', 'City Clothes', 20000, 'partial', 'Partial', true), line('GRN-0029', 'PO-0020', 'Home Goods', 9000, 'paid', 'Paid', false)])}</div>`)
      + chips([['fa-truck-ramp-box', 'Not everything came?', 'Enter what came. The order stays Partial until you receive the rest.'], ['fa-money-bill-wave', 'Pay button', 'Pay the supplier now or later, in full or a part.']]));
  };

  // ── 4. Count and move: _auditRenderLines(), _transferRenderDetail() ───────
  const audit = () => {
    const line = (name, sku, expected, counted, cls, diff, note) => `<tr class="audit-row-counted"><td>${name}</td><td style="color:var(--text-muted);font-size:11px">${sku}</td><td ${right}>${expected}</td><td ${right}><input type="text" class="audit-counted-input" value="${counted}"></td><td class="audit-variance ${cls}">${diff}</td><td>${note}</td></tr>`;
    return block('Stock Audit', 'Count what is on the shelf and enter it. The app shows the difference.', screen(table('audit-lines-table', ['Product', 'SKU', '#Expected', '#Counted', '#Variance', 'Notes'], [
      line('Water bottle', '4790001', 17, 15, 'deficit', '-2', '2 broken'), line('T-shirt', '4790002', 4, 4, 'ok', '0', ''), line('Coffee mug', '4790003', 0, 1, 'surplus', '+1', 'Found in the store room')]))
      + parts([['Expected', 'What the app thinks you have.'], ['Counted', 'What you really have.'], ['Variance', 'Red is missing. Green is more than expected.']]));
  };
  const transfer = () => {
    const side = (label, name, biz) => `<div class="grn-dv-party${biz ? ' grn-dv-party-biz' : ''}"><div class="grn-dv-party-label"><i class="fa fa-warehouse"></i> ${label}</div><div class="grn-dv-party-name">${name}</div></div>`;
    return block('Stock Transfer', 'Move items from one branch to another.', screen(`<div class="tgd-pad"><div class="transfer-dv-route">${side('From', 'Main shop')}<div class="transfer-dv-route-arrow"><i class="fa fa-arrow-right"></i></div>${side('To', 'Kandy branch', true)}</div></div>`)
      + `<div style="margin-top:12px">${path([['fa-right-left', 'Create Transfer'], ['fa-truck', 'In Transit'], ['fa-check', 'Mark as Received']])}</div>`);
  };

  // ── 5. Barcodes ───────────────────────────────────────────────────────────
  const label = (name, code, price) => `<div class="tgd-label"><b>${name}</b><i></i><span>${code}</span><strong>${price}</strong></div>`;
  const barcodes = () => block('Labels for your products', 'Scan the label at the counter and the product is on the bill.', screen(`<div class="tgd-pad tgd-labels">${label('Water bottle', '4790001', money(1200))}${label('T-shirt', '4790002', money(2500))}${label('Coffee mug', '4790003', money(900))}</div>`)
    + `<div style="margin-top:12px">${path([['fa-barcode', 'Generate Barcode'], ['fa-list-check', 'Choose products'], ['fa-layer-group', 'Add to Print'], ['fa-print', 'Print All']])}</div>`)
    + block('Which paper?', '', chips([['fa-tag', 'Label Printer', 'A small printer with a roll of labels.'], ['fa-file-lines', 'Regular', 'A normal printer with A4 label sheets.']]));

  // ── 6. Offers: _discRender() ──────────────────────────────────────────────
  const which = () => block('Which one do I need?', '', chips([
    ['fa-tag', 'Discount', 'One product is cheaper for some days.'],
    ['fa-bullhorn', 'Sale Campaign', 'All or many products are cheaper, such as a New Year sale.'],
    ['fa-ticket', 'Coupon', 'The customer gives a code and pays less.'],
    ['fa-gift', 'Gift Card', 'The customer pays with the value on the card.'],
  ]));
  const discounts = () => {
    const line = (name, product, type, value, from, to, cls, text) => `<tr class="po-row"><td style="font-weight:600">${name}</td><td>${product}</td><td><span style="font-size:11px;color:var(--text-muted)">${type}</span></td><td style="text-align:right;font-weight:700;color:var(--accent)">${value}</td><td>${from}</td><td>${to}</td><td><span class="disc-status-${cls}">${text}</span></td></tr>`;
    return block('Discounts', 'They start and stop by themselves on the dates you choose.', screen(`<div class="tgd-pad">${table('po-table', ['Name', 'Product', 'Type', '#Value', 'Valid From', 'Valid Until', 'Status'], [
      line('Weekend offer', 'T-shirt', 'Percentage', '10%', day(-1), day(2), 'active', 'Active'), line('Mug offer', 'Coffee mug', 'Flat', money(100), day(5), day(12), 'inactive', 'Pending')])}</div>`)
      + `<div style="margin-top:12px">${sum('', [['T-shirt', money(2500)], ['Weekend offer, 10%', `- ${money(250)}`], ['The customer pays', money(2250)]])}</div>`);
  };

  // ── 7. Supplier cheques: _chqRenderList() ─────────────────────────────────
  const cheques = () => {
    const stat = (text, value, cls = '') => `<div class="chq-stat-card"><div class="chq-stat-label">${text}</div><div class="chq-stat-value ${cls}">${value}</div></div>`;
    const line = (key, text, no, due, amount, grn, who) => `<tr><td><span class="chq-badge chq-badge-${key}">${text}</span></td><td><strong>${no}</strong></td><td class="${key === 'overdue' ? 'chq-overdue-date' : ''}">${day(due)}</td><td style="text-align:right;font-weight:600">${money(amount)}</td><td>${grn}</td><td>${who}</td><td style="text-align:center"><button type="button" class="chq-clear-btn"><i class="fa fa-check"></i> Clear</button></td></tr>`;
    return block('Cheques you gave to suppliers', 'Keep enough money in the bank for these dates.', screen(`
        <div class="chq-summary">${stat('Open Amount', money(29000))}${stat('Due / Pending', 2)}${stat('Overdue', 1, 'chq-stat-danger')}${stat('Cleared', 6, 'chq-stat-success')}</div>
        <div class="tgd-pad">${table('po-table chq-table', ['Status', 'Cheque #', 'Due Date', '#Amount', 'GRN', 'Supplier', ''], [
          line('overdue', 'Overdue', '220145', -3, 5000, 'GRN-0024', 'Home Goods').replace('<tr>', '<tr class="po-row">'), line('due', 'Due', '220151', 0, 8000, 'GRN-0027', 'City Clothes').replace('<tr>', '<tr class="po-row">'), line('pending', 'Pending', '220158', 14, 16000, 'GRN-0028', 'Lanka Drinks').replace('<tr>', '<tr class="po-row">')])}</div>`));
  };

  // ── Steps ─────────────────────────────────────────────────────────────────
  const steps = () => {
    const offer = ['rb-inv-sale-campaign', 'rb-inv-gift-cards', 'rb-inv-coupons'].some(hasButton);
    const direct = hasTab('#grn-add-direct-btn');
    return [
      {
        label: 'Welcome', icon: 'fa-boxes-stacked', title: 'Welcome to Inventory',
        lead: 'Your products, how many you have and where you buy them. This is only a guide - nothing here changes your data.',
        mock: () => stockPath() + tabsScreen(),
        aside: {
          icon: 'fa-book-open', title: 'How to use this guide', lead: 'Each step is about one part of Inventory. Click a step at the top to jump to it.',
          points: [
            { icon: 'fa-image', b: 'Pictures', s: 'They show an example. You cannot click them.' },
            { icon: 'fa-hand-pointer', b: 'Buttons', s: 'Click a button name in the guide to see how to use it.' },
            { icon: 'fa-user-shield', b: 'Your access', s: 'You only see the parts you can open.' },
          ],
          tip: 'Open this guide again any time with the round ? button on the right of the tabs, or Guide in the ribbon.',
        },
      },
      {
        show: tab('products'), label: 'Products', icon: 'fa-box', group: 'Catalog', title: 'Add your products',
        lead: 'Add what you sell, one by one or all together from a file.',
        mock: () => products() + productPrices(),
        items: [
          { id: 'rb-inv-products', show: hasButton('rb-inv-products'), icon: 'fa-boxes-stacked', name: 'Products', what: 'Add a product, or change one.',
            how: ['Click Products, then New Product.', 'Enter the name. Scan the barcode, or click the magic wand to make one.', 'Open Pricing & Stock. Enter the cost price, the selling price and how many you have.', 'Click Save Product.'], next: 'You can sell it in the POS now.' },
          { icon: 'fa-file-arrow-up', name: 'Import CSV', what: 'Add many products together from a CSV file. Excel can save a list as CSV.',
            how: ['Open Products and click Import CSV.', 'Choose your file and check the columns.', 'Start the import.'], next: 'All products of the file are in the list. Check a few prices.' },
          { id: 'rb-inv-categories', show: hasButton('rb-inv-categories'), icon: 'fa-tags', name: 'Categories', what: 'Groups such as Drinks or Clothes.',
            how: ['Click Categories, then New Category.', 'Enter the name and save.'], next: 'Choose the category in the product. It is faster to find in the POS.' },
          { id: 'rb-inv-units', show: hasButton('rb-inv-units'), icon: 'fa-ruler', name: 'Units', what: 'How you count, such as piece, kg or box.',
            how: ['Click Units and add the unit that you need.'], next: 'Choose the unit in the product.' },
          { id: 'rb-inv-variants', show: hasButton('rb-inv-variants'), icon: 'fa-swatchbook', name: 'Variants', what: 'One product in different sizes or colours.',
            how: ['Click Variants and add the options, such as Size with S, M and L.', 'Choose them in the product.'], next: 'Each size or colour has its own stock.' },
          { id: 'rb-inv-brands', show: hasButton('rb-inv-brands'), icon: 'fa-award', group: 'Stock', name: 'Brands', what: 'Who makes the product.',
            how: ['Click Brands, then add the name.'], next: 'You can show only one brand in the product list.' },
        ],
        aside: {
          icon: 'fa-lightbulb', title: 'Good to know', lead: 'A few minutes now save you time later.',
          points: [
            { icon: 'fa-coins', b: 'Cost price', s: 'Without it, the app cannot show your real profit.' },
            { icon: 'fa-filter-circle-xmark', b: 'A product is missing?', s: 'Click Clear and look again. A filter may hide it.' },
            { icon: 'fa-eye-slash', b: 'Do not sell it now?', s: 'Untick Active in the product. You do not have to delete it.' },
          ],
          tip: 'Choose Low Stock in the Stock filter to see what to order.',
        },
      },
      {
        show: tab('po') || tab('grn'), label: 'Buy stock', icon: 'fa-truck-ramp-box', group: 'Purchasing', title: 'Order and receive stock',
        lead: 'Order from a supplier, then record what came. Your stock goes up when you receive it.',
        mock: () => (tab('po') ? block('From order to stock', '', path([['fa-pen', 'New PO'], ['fa-paper-plane', 'Place Order'], ['fa-truck-ramp-box', 'Receive Goods'], ['fa-money-bill-wave', 'Pay']])) + orders() : '') + (tab('grn') ? received() : ''),
        items: [
          { id: 'rb-inv-suppliers', show: hasButton('rb-inv-suppliers'), icon: 'fa-building-user', group: 'Suppliers', name: 'Suppliers', what: 'The people and companies you buy from.',
            how: ['Click Suppliers and add a new supplier.', 'Enter the name and phone number, then save.'], next: 'You can choose this supplier in your orders.' },
          { id: 'rb-orders', show: hasButton('rb-orders') && tab('po'), icon: 'fa-file-invoice', name: 'Purchase Orders', what: 'A list of what you want to buy.',
            how: ['Click Purchase Orders, then New PO.', 'Choose the supplier and add the products with quantity and cost.', 'Click Place Order. Not sure yet? Click Save as Draft.', 'Print it for the supplier.'], next: 'It is Ordered. Your stock does not change yet.' },
          { show: tab('po'), icon: 'fa-truck-ramp-box', name: 'Receive Goods', what: 'The delivery is here.',
            how: ['Click the order, then Receive Goods.', 'Count the items and enter what really came.', 'Choose how you pay: Cash, Cheque or Credit.', 'Click Record Receipt.'], next: 'The items are in your stock, and a GRN is in Goods Receive. If your shop asks for approval, the stock goes up after Approve.' },
          { show: direct, icon: 'fa-plus', name: 'Add GRN', what: 'You bought something and have no purchase order.',
            how: ['Open Goods Receive and click Add GRN.', 'Add the products, how many came and the cost.', 'Click Record Receipt.'], next: 'The items are in your stock.' },
          { id: 'rb-inv-grn', show: hasButton('rb-inv-grn') && tab('grn'), icon: 'fa-money-bill-wave', name: 'Goods Receive', what: 'See what came, and pay the supplier.',
            how: ['Click Goods Receive.', 'Choose Payment pending to see what you still have to pay.', 'Click the pay button of the row and enter the amount.', 'Click Record Payment.'], next: 'It shows Paid when you paid all of it.' },
          { id: 'rb-inv-print-setup', show: hasButton('rb-inv-print-setup'), icon: 'fa-print', name: 'Print Setup', what: 'How your printed purchase orders and GRNs look.',
            how: ['Click Print Setup.', 'Choose Purchase Order or GRN on top.', 'Choose a template, the colour and the paper size. Custom HTML is for your own layout.', 'Turn off what you do not want to print, such as prices.', 'Look at the preview and click Save Setup.'], next: 'Every purchase order and GRN you print looks like this, on all your computers.' },
        ],
        legend: { title: 'What the status means', rows: [
          { color: '#6b7280', name: 'Draft', text: 'You did not order it yet.' },
          { color: '#3b82f6', name: 'Ordered', text: 'You wait for the delivery.' },
          { color: '#d97706', name: 'Partial', text: 'Only a part came.' },
          { color: '#16a34a', name: 'Received', text: 'Everything is here.' },
        ] },
        aside: {
          icon: 'fa-lightbulb', title: 'Good to know', lead: 'Check before you save.',
          points: [
            { icon: 'fa-boxes-stacked', b: 'Count first', s: 'Enter what came, not what is on the paper.' },
            { icon: 'fa-coins', b: 'New cost?', s: 'Enter the new cost when you receive. Your profit follows it.' },
            { icon: 'fa-clock', b: 'Credit', s: 'It means you pay the supplier later.' },
          ],
          tip: 'Look at Payment pending once a week, so you do not forget a supplier.',
        },
      },
      {
        show: tab('audit') || tab('transfer'), label: 'Count & move', icon: 'fa-clipboard-list', group: 'Stock', title: 'Count and move your stock',
        lead: 'Check if the shelf and the app are the same, and send items to another branch.',
        mock: () => (tab('audit') ? audit() : '') + (tab('transfer') ? transfer() : ''),
        items: [
          { id: 'rb-inv-audit', show: hasButton('rb-inv-audit') && tab('audit'), icon: 'fa-clipboard-list', name: 'Stock Audit', what: 'Count your products and correct the stock.',
            how: ['Click Stock Audit, make a new audit and click Create Audit.', 'Enter how many you counted for each product.', 'Click Save Counts. You can go on later.', 'Check the red numbers, then click Finalize.'], next: 'Your stock is now what you counted. You cannot change it back.' },
          { show: tab('transfer'), icon: 'fa-right-left', name: 'Stock Transfer', what: 'Send items from one branch to another.',
            how: ['Open Stock Transfer and make a new transfer.', 'Choose From, To and the products, then click Create Transfer.', 'The other branch opens it and clicks Mark as Received.'], next: 'The items leave the first branch at once. The other branch has them after Mark as Received.' },
          { id: 'rb-inv-serials', show: hasButton('rb-inv-serials'), icon: 'fa-barcode', name: 'Serial Lookup', what: 'Find one item by its serial number, such as a phone.',
            how: ['Click Serial Lookup.', 'Scan or type the serial number.'], next: 'You see the product, the customer, the bill and the warranty.' },
        ],
        aside: {
          icon: 'fa-lightbulb', title: 'Good to know', lead: 'Count when it is quiet.',
          points: [
            { icon: 'fa-moon', b: 'Do not sell while you count', s: 'Finalize sets the stock to your number, so sales in between are lost.' },
            { icon: 'fa-square', b: 'Not counted?', s: 'Leave it empty. The stock of that product does not change.' },
            { icon: 'fa-ban', b: 'Wrong transfer?', s: 'Click Cancel while it is In Transit. The items go back to the first branch.' },
          ],
          tip: 'Count a few shelves each week. It is easier than everything on one day.',
        },
      },
      {
        show: tab('barcodes'), label: 'Barcodes', icon: 'fa-barcode', group: 'Print', title: 'Print barcode labels',
        lead: 'Put labels on your products and sell faster with a scanner.',
        mock: barcodes,
        items: [
          { id: 'rb-inv-barcodes', show: hasButton('rb-inv-barcodes'), icon: 'fa-barcode', name: 'Barcode Sheets', what: 'Make and print labels.',
            how: ['Click Barcode Sheets, then Generate Barcode.', 'Tick the products and click Add Selected.', 'Look at the preview, enter how many copies and click Add to Print.', 'Choose your printer and label size, then click Print All.'], next: 'Print one label first and check the size. Then print the rest.' },
        ],
        aside: {
          icon: 'fa-lightbulb', title: 'Good to know', lead: 'Labels that scan well.',
          points: [
            { icon: 'fa-box', b: 'It has a barcode already?', s: 'Scan it into the product. You do not need a new label.' },
            { icon: 'fa-wand-magic-sparkles', b: 'No barcode?', s: 'The app can make one for you and save it in the product.' },
            { icon: 'fa-ruler', b: 'Label size', s: 'Choose the same size as the labels in your printer.' },
          ],
          tip: 'Try the scanner in the POS with one label before you print a hundred.',
        },
      },
      {
        show: tab('discounts') || offer, label: 'Offers', icon: 'fa-tag', title: 'Discounts, coupons and gift cards',
        lead: 'Sell more with offers. The POS uses them for you.',
        mock: () => which() + (tab('discounts') ? discounts() : ''),
        items: [
          { id: 'rb-inv-discounts', show: hasButton('rb-inv-discounts') && tab('discounts'), icon: 'fa-tag', group: 'Stock', name: 'Discounts', what: 'Make one product cheaper.',
            how: ['Click Discounts, then New Discount.', 'Enter a name and choose the product.', 'Enter the percentage or the amount, and the dates.', 'Click Save Discount.'], next: 'The POS shows the new price on these days.' },
          { id: 'rb-inv-sale-campaign', show: hasButton('rb-inv-sale-campaign'), icon: 'fa-bullhorn', group: 'Print', name: 'Sale Campaign', what: 'A sale for all products, or for the ones you choose.',
            how: ['Click Sale Campaign, then New Campaign.', 'Enter the name and the dates.', 'Choose Full Campaign or Individual Products, and the discount.', 'Click Save Campaign.'], next: 'It ends by itself on the end date.' },
          { id: 'rb-inv-gift-cards', show: hasButton('rb-inv-gift-cards'), icon: 'fa-gift', group: 'Print', name: 'Gift Cards', what: 'Cards with a value that a customer can spend.',
            how: ['Click Gift Cards, then New Gift Card.', 'Enter the value and how many cards you need.', 'Click Save Gift Card.'], next: 'Each card has its own code. Give it to the customer.' },
          { id: 'rb-inv-coupons', show: hasButton('rb-inv-coupons'), icon: 'fa-ticket', group: 'Print', name: 'Coupons', what: 'A code that makes the bill cheaper.',
            how: ['Click Coupons, then New Coupon.', 'Enter the discount, the code and how many can be used.', 'Click Save Coupon.'], next: 'The customer tells you the code at the counter.' },
        ],
        aside: {
          icon: 'fa-lightbulb', title: 'Good to know', lead: 'Check your profit before you start an offer.',
          points: [
            { icon: 'fa-coins', b: 'Not below the cost', s: 'Compare the new price with the cost price.' },
            { icon: 'fa-calendar', b: 'End date', s: 'Always enter one, so an offer does not run for ever.' },
            { icon: 'fa-lock', b: 'Codes are like money', s: 'Do not share the code of a gift card with others.' },
          ],
          tip: 'Pending means that the offer starts on a later day.',
        },
      },
      {
        show: tab('cheques'), label: 'Cheques', icon: 'fa-money-check', group: 'Purchasing', title: 'Cheques to suppliers',
        lead: 'See which cheques you gave, and when the bank takes the money.',
        mock: cheques,
        items: [
          { id: 'rb-inv-cheques', show: hasButton('rb-inv-cheques'), icon: 'fa-money-check', name: 'Cheques', what: 'All cheques you gave when you paid for stock.',
            how: ['Click Cheques.', 'Choose Due or Overdue to see what comes first.', 'When the bank has paid the cheque, click Clear.', 'Choose the account and click Mark Cleared.'], next: 'The money goes out of that account in the app.' },
        ],
        legend: { title: 'What the status means', rows: [
          { color: '#94a3b8', name: 'Pending', text: 'The date is still to come.' },
          { color: '#a16207', name: 'Due', text: 'The bank can take the money now.' },
          { color: '#dc2626', name: 'Overdue', text: 'The date is over and it is not cleared.' },
          { color: '#15803d', name: 'Cleared', text: 'The bank paid it.' },
        ] },
        aside: {
          icon: 'fa-lightbulb', title: 'Good to know', lead: 'Two kinds of cheques.',
          points: [
            { icon: 'fa-arrow-up', b: 'You gave it', s: 'Cheques to suppliers are here, in Inventory.' },
            { icon: 'fa-arrow-down', b: 'You got it', s: 'Cheques from customers are in the Sales tab.' },
            { icon: 'fa-plus', b: 'Add one', s: 'Choose Cheque when you pay for goods. It comes here by itself.' },
          ],
          tip: 'You are ready! Need this again? Click the round ? button on the right of the Inventory tabs.',
        },
      },
    ];
  };

  add('inventory', { title: 'Inventory Guide', brandIcon: 'fa-boxes-stacked', steps });
})();
