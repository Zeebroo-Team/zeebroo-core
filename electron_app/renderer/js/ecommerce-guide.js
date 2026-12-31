/* ══════════════════════════════════════════════════════════════════════════
   E-Commerce guide - the text and the example pictures of the E-Commerce tab guide.
   The window is js/restaurant-guide.js, the shared parts are js/guide-parts.js. Load after guide-parts.js
   and before restaurant-guide.js. The pictures use the HTML classes of the real pages (js/ecommerce.js,
   css/ecommerce.css). When the HTML or a text of an E-Commerce page changes, change it here too.
   ══════════════════════════════════════════════════════════════════════════ */
(() => {
  'use strict';
  const { add, money, day, hasButton, num, block, screen, parts, path, chips, sum } = window.GuideParts;

  const pill = (key, icon, text) => `<span class="ecom-st ecom-st-${key}"><i class="fa ${icon}"></i> ${text}</span>`;
  const sw = on => `<label class="ecom-switch"><input type="checkbox"${on ? ' checked' : ''}><span></span></label>`;

  // ── 1. Welcome ────────────────────────────────────────────────────────────
  const start = () => block('From start to first order', '', path([['fa-gear', 'Set up the store'], ['fa-palette', 'Choose the design'], ['fa-boxes-stacked', 'Add products'], ['fa-globe', 'Publish'], ['fa-bag-shopping', 'Get orders']]));
  const tabsScreen = () => block('The parts of the screen', '', screen(`<div class="fin-subnav">${[['fa-house', 'Dashboard'], ['fa-bag-shopping', 'Web Orders'], ['fa-boxes-stacked', 'Online Products'], ['fa-envelope', 'Messages']]
    .map(([icon, text], i) => `<button type="button" class="fin-subnav-btn${i ? '' : ' active'}"><i class="fa ${icon}"></i> ${text}</button>${num(i + 1)}`).join('')}</div>`)
    + parts([['Dashboard', 'Sales and new orders at a glance.'], ['Web Orders', 'What people bought on your website.'], ['Online Products', 'What people can buy there.'], ['Messages', 'What people wrote to you.']]));

  // ── 2. Dashboard: loadDashboard() ─────────────────────────────────────────
  const dashboard = () => {
    const stat = (label, value) => `<div class="ed-stat"><div class="ed-stat-label">${label}</div><div class="ed-stat-value">${value}</div></div>`;
    return block('Your store today', '', screen(`<div class="ed tgd-pad"><div class="ed-stats">${stat('Revenue, 30 days', money(84500))}${stat('Total revenue', money(312000))}${stat('Orders today', 3)}${stat('Pending', 2)}${stat('Products online', 24)}</div></div>`)
      + chips([['fa-hourglass-half tgd-warn', 'Pending', 'New orders. Somebody is waiting for you.'], ['fa-box', 'Products online', 'How many products people can see.']]));
  };

  // ── 3. Store Setup ────────────────────────────────────────────────────────
  const setup = () => block('What to fill in first', 'Click Store Setup. These are its sections.', chips([
    ['fa-store', 'Website', 'Store name, web address and colour.'], ['fa-image', 'Branding', 'Your logo and a wide picture.'], ['fa-phone', 'Contact', 'Phone, WhatsApp, address and hours.'],
    ['fa-truck', 'Checkout & shipping', 'Delivery fees and the smallest order.'], ['fa-money-bill', 'Payments', 'How people pay you.'], ['fa-file-lines', 'Store pages', 'Return rules and other pages.'],
  ]));
  const fees = () => block('How the delivery fee works', 'An example: your shop is in Kandy.', `<div class="tgd-two">${sum('Customer in Kandy', [['Products', money(4000)], ['Delivery fee inside shop town', money(250)], ['They pay', money(4250)]])}${sum('Customer in Galle', [['Products', money(4000)], ['Island-wide delivery fee', money(450)], ['They pay', money(4450)]])}</div>`);

  // ── 4. Website Design ─────────────────────────────────────────────────────
  const design = () => {
    const look = (name, text, color, cls, live) => `<div class="ecom-tpl${cls}"><span class="ecom-tpl-check"><i class="fa fa-check"></i></span>${live ? '<span class="ecom-tpl-current">Live</span>' : ''}
        <div class="tgd-shop" style="--c:${color}"><i></i><b></b><span></span><span></span><span></span></div><div class="ecom-tpl-info"><b>${name}</b><p>${text}</p></div></div>`;
    return block('Choose how your website looks', 'Click a design. The preview changes at once, but customers see it only after you save.', screen(`<div class="tgd-pad"><div class="ecom-tpl-grid tgd-shops">
        ${look('Your design now', 'Customers see this one', '#2563eb', '', true)}${look('The one you clicked', 'Not saved yet', '#059669', ' selected')}${look('Another design', 'Click it to try', '#db2777', '')}</div></div>`)
      + chips([['fa-heading', 'Top and bottom', 'Navbar and Footer.'], ['fa-table-cells', 'Home page', 'Choose the parts and their order.'], ['fa-images', 'Slider', 'Big pictures that change.'], ['fa-comments', 'Chat box', 'People can ask you something.']]));
  };

  // ── 5. Online products: loadListings() ────────────────────────────────────
  const products = () => {
    const row = (name, sku, price, web, was, stock, on, star) => `<tr><td><span class="ecom-thumb"><i class="fa fa-image"></i></span></td><td><b>${name}</b></td><td>${sku}</td><td class="ecom-num">${money(price)}</td>
        <td class="ecom-num"><b>${money(web)}</b>${was ? `<div class="tgd-was">${money(was)}</div>` : ''}</td><td class="ecom-num"${stock ? '' : ' style="color:#ef4444"'}>${stock}</td><td style="text-align:center">${sw(on)}</td><td style="text-align:center">${sw(star)}</td></tr>`;
    return block('Your products on the website', '', screen(`<table class="crm-table"><thead><tr><th></th><th>Product</th><th>SKU</th><th class="ecom-num">Catalog Price ${num(1)}</th><th class="ecom-num">Web Price ${num(2)}</th><th class="ecom-num">Stock</th><th style="text-align:center">Visible ${num(3)}</th><th style="text-align:center">Featured ${num(4)}</th></tr></thead><tbody>
        ${row('Blue T-shirt', 'TS-01', 2500, 1990, 2500, 18, true, true)}${row('Coffee mug', 'MG-04', 900, 900, 0, 40, true, false)}${row('Canvas bag', 'BG-02', 1800, 1800, 0, 0, false, false)}</tbody></table>`)
      + parts([['Catalog Price', 'The price in your shop.'], ['Web Price', 'The price on the website. The old price has a line through it.'], ['Visible', 'On: people see it. Off: it is hidden.'], ['Featured', 'On: it is in the featured products.']]));
  };

  // ── 6. Web orders: loadOrders(), renderSteps() ────────────────────────────
  const orders = () => {
    const row = (no, name, town, pay, payPill, status, when, total) => `<tr><td><b>${no}</b></td><td>${name}<div class="tgd-sub">${town}</div></td><td>${pay} ${payPill}</td><td>${status}</td><td>${when}</td><td class="ecom-num"><b>${money(total)}</b></td></tr>`;
    return block('Your orders', '', screen(`<table class="crm-table"><thead><tr><th>Order No</th><th>Customer</th><th>Payment</th><th>Status</th><th>Placed</th><th class="ecom-num">Total</th></tr></thead><tbody>
        ${row('WEB-0012', 'Nimal Perera', 'Kandy', 'Cash on delivery', pill('unpaid', 'fa-clock', 'Unpaid'), pill('pending', 'fa-hourglass-half', 'Pending'), day(0), 4250)}
        ${row('WEB-0011', 'Kamala Silva', 'Galle', 'Bank transfer', pill('paid', 'fa-check', 'Paid'), pill('shipped', 'fa-truck-fast', 'Shipped'), day(-2), 4450)}</tbody></table>`));
  };
  const progress = () => {
    const step = (icon, label, when, cls) => `<button type="button" class="ecom-om-step${cls}"><span class="ecom-om-step-dot"><i class="fa ${icon}"></i></span><span class="ecom-om-step-label">${label}</span><span class="ecom-om-step-time">${when}</span></button>`;
    return block('Move an order on', 'Open the order, click the step it is on now, then Save changes.', screen(`<div class="tgd-pad tgd-crm"><div class="ecom-om-stepper">${step('fa-check', 'Pending', day(-2), ' is-done')}${step('fa-check', 'Confirmed', day(-2), ' is-done')}${step('fa-gears', 'Processing', day(-1), ' is-current')}${step('fa-truck-fast', 'Shipped', '&nbsp;', '')}${step('fa-box-open', 'Delivered', '&nbsp;', '')}</div></div>`));
  };

  // ── 7. Messages: renderMessageList(), renderMessageDetail() ───────────────
  const messages = () => {
    const row = (letter, name, when, subject, text, cls) => `<button type="button" class="ecom-mrow${cls}"><span class="ecom-mrow-gut">${cls.includes('is-new') ? '<i class="ecom-mrow-dot"></i>' : ''}</span><span class="ecom-mrow-av">${letter}</span>
        <span class="ecom-mrow-main"><span class="ecom-mrow-top"><b>${name}</b><small>${when}</small></span><span class="ecom-mrow-subj">${subject}</span><span class="ecom-mrow-text">${text}</span></span></button>`;
    return block('People who wrote to you', 'They used the Contact us page of your website.', screen(`<div class="ecom-mail tgd-store"><div class="ecom-mail-side"><div class="ecom-mail-list">
        ${row('N', 'Nimal Perera', '10:24', 'Do you have size L?', 'I want the blue T-shirt.', ' on')}${row('K', 'Kamala Silva', '09:05', 'Delivery to Galle', 'How many days does it take?', ' is-new')}</div></div>
        <div class="ecom-mail-read"><article class="ecom-mr-paper"><header class="ecom-mr-head"><span class="ecom-md-av">N</span><div class="ecom-mr-who"><div class="ecom-mr-from"><b>Nimal Perera</b><time>${day(0)}</time></div><div class="ecom-mr-line"><span>Phone:</span> 0712345678</div></div></header>
          <h2 class="ecom-mr-subj">Do you have size L?</h2><div class="ecom-mr-body">I want the blue T-shirt.</div>
          <div class="ecom-mr-actions"><button type="button" class="ecom-mac-btn primary"><i class="fa fa-reply"></i> Reply</button><button type="button" class="ecom-mac-btn"><i class="fa-brands fa-whatsapp" style="color:#25d366"></i> WhatsApp</button><button type="button" class="ecom-mac-btn"><i class="fa fa-copy"></i> Copy phone</button></div></article></div></div>`));
  };

  // ── Steps ─────────────────────────────────────────────────────────────────
  const steps = () => [
    {
      label: 'Welcome', icon: 'fa-store', title: 'Welcome to E-Commerce',
      lead: 'Your own website, where people buy from you. This is only a guide - nothing here changes your data.',
      mock: () => start() + tabsScreen(),
      aside: {
        icon: 'fa-book-open', title: 'How to use this guide', lead: 'Each step is about one part of your store. Click a step at the top to jump to it.',
        points: [
          { icon: 'fa-image', b: 'Pictures', s: 'They show an example. You cannot click them.' },
          { icon: 'fa-hand-pointer', b: 'Buttons', s: 'Click a button name in the guide to see how to use it.' },
          { icon: 'fa-user-shield', b: 'Your access', s: 'You only see the parts you can open.' },
        ],
        tip: 'Open this guide again any time with the round ? button on the right of the tabs, or Guide in the ribbon.',
      },
    },
    {
      show: hasButton('rb-ecom-setup'), label: 'Setup', icon: 'fa-gear', group: 'Website', title: 'Set up your store',
      lead: 'Do this once. You can change everything later.',
      mock: () => setup() + fees(),
      items: [
        { id: 'rb-ecom-setup', icon: 'fa-store', name: 'Store Setup', what: 'Name, delivery fees and payments.',
          how: ['Click Store Setup.', 'Enter the store name and the web address.', 'Open the other sections and fill them in.', 'Click Save store settings.'], next: 'Your store is ready for products.' },
        { id: 'rb-ecom-setup', icon: 'fa-money-bill', name: 'Payments', what: 'Choose how people pay.',
          how: ['Open Offline payments. Turn on Cash on delivery or Bank transfer.', 'For card payments, open Payment gateways and choose your company.', 'Enter the keys they gave you and save.'], next: 'Place one small test order before you tell your customers.' },
        { id: 'rb-ecom-setup', icon: 'fa-toggle-on', name: 'Go online', what: 'Let people see your store.',
          how: ['Add a few products first.', 'Click Publish Store on the Dashboard.'], next: 'Before that, visitors only see a coming soon page.' },
        { id: 'rb-ecom-copy-link', show: hasButton('rb-ecom-copy-link'), icon: 'fa-link', name: 'Copy Link', what: 'The address of your website.',
          how: ['Click Copy Link.', 'Paste it on Facebook, WhatsApp or your bill.'], next: 'View Website opens the same address.' },
      ],
      aside: {
        icon: 'fa-triangle-exclamation', title: 'Be careful', lead: 'Two things to know.',
        points: [
          { icon: 'fa-link', b: 'Web address', s: 'When you change it, links you shared before may stop working.' },
          { icon: 'fa-truck', b: 'Shop town', s: 'Enter it. The app needs it to choose the right delivery fee.' },
        ],
        tip: 'Use Free Shipping Over to make people buy a little more.',
      },
    },
    {
      show: hasButton('rb-ecom-design'), label: 'Design', icon: 'fa-palette', group: 'Design', title: 'Make it look good',
      lead: 'No designer needed. Pick a look and add your pictures.',
      mock: design,
      items: [
        { id: 'rb-ecom-design', icon: 'fa-palette', name: 'Website Design', what: 'Style, colour and every part of the page.',
          how: ['Click Website Design.', 'Open Style & colour and click a design.', 'Open another part on the left, such as Footer, to change it.', 'Look at the preview, then click Save design.'], next: 'Your website changes at once.' },
        { id: 'rb-ecom-design', icon: 'fa-images', name: 'Homepage slider', what: 'Show an offer in big pictures.',
          how: ['Open Homepage slider in Website Design.', 'Add a picture and a short text.'], next: 'It is at the top of your home page.' },
      ],
      aside: {
        icon: 'fa-lightbulb', title: 'Good to know', lead: 'You cannot break anything.',
        points: [
          { icon: 'fa-rotate-left', b: 'Undo changes', s: 'Goes back to the last design you saved.' },
          { icon: 'fa-mobile-screen', b: 'Phones', s: 'Most people shop on a phone. Open your website on one.' },
        ],
        tip: 'Use the same colour as your logo.',
      },
    },
    {
      show: hasButton('rb-ecom-products'), label: 'Products', icon: 'fa-boxes-stacked', group: 'Online Products', title: 'Put products on the website',
      lead: 'They come from your Inventory. You do not enter them again.',
      mock: products,
      items: [
        { id: 'rb-ecom-add-products', show: hasButton('rb-ecom-add-products'), icon: 'fa-plus', name: 'Add Products', what: 'Choose what to sell online.',
          how: ['Click Add Products.', 'Tick the products.', 'Click Publish.'], next: 'They are on your website.' },
        { id: 'rb-ecom-products', icon: 'fa-pencil', name: 'Edit a product', what: 'Another price or text for the website.',
          how: ['Click the pencil on the product.', 'Change the Website Title, the Web Price or the Description.', 'For a sale, enter the old price in Compare-at Price.', 'Save.'], next: 'Your shop price stays the same.' },
        { id: 'rb-ecom-products', icon: 'fa-list-check', name: 'Many products together', what: 'Hide or show some products in one go.',
          how: ['Tick the products in the list.', 'Click Show on website, Hide or Feature.'], next: 'All ticked products change.' },
      ],
      aside: {
        icon: 'fa-lightbulb', title: 'Good to know', lead: 'Answers to common questions.',
        points: [
          { icon: 'fa-trash', b: 'Remove', s: 'It only leaves the website. It stays in your Inventory.' },
          { icon: 'fa-image', b: 'No picture?', s: 'Add a picture to the product. People rarely buy without one.' },
        ],
        tip: 'Start with your ten best products. Add more later.',
      },
    },
    {
      show: hasButton('rb-ecom-orders'), label: 'Orders', icon: 'fa-bag-shopping', group: 'Orders', title: 'Take care of web orders',
      lead: 'Check them every morning. Customers wait for you.',
      mock: () => orders() + progress(),
      items: [
        { id: 'rb-ecom-orders-pending', show: hasButton('rb-ecom-orders-pending'), icon: 'fa-hourglass-half', name: 'Pending', what: 'New orders that nobody looked at.',
          how: ['Click Pending.', 'Open the order and call the customer if something is not clear.', 'Click Confirmed, then Save changes.'], next: 'Now prepare the parcel.' },
        { id: 'rb-ecom-orders', icon: 'fa-truck-fast', name: 'Send an order', what: 'The parcel leaves your shop.',
          how: ['Open the order.', 'Enter the tracking number.', 'Click Shipped, then Save changes.'], next: 'The customer can see the tracking number.' },
        { id: 'rb-ecom-orders', icon: 'fa-money-bill-wave', name: 'Mark as paid', what: 'The money arrived.',
          how: ['Open the order.', 'Click Paid in the Payment part.', 'Click Save changes.'], next: 'For a bank transfer, look at your bank account first.' },
        { id: 'rb-ecom-orders', icon: 'fa-ban', name: 'Cancel an order', what: 'The customer does not want it.',
          how: ['Open the order.', 'Click Cancel order, then Save changes.'], next: 'A mistake? Open it and click Reopen order.' },
      ],
      legend: { title: 'What the steps mean', rows: [
        { color: '#f59e0b', name: 'Pending', text: 'New. Look at it now.' },
        { color: '#3b82f6', name: 'Confirmed', text: 'You said yes.' },
        { color: '#6366f1', name: 'Processing', text: 'You are packing it.' },
        { color: '#8b5cf6', name: 'Shipped', text: 'It is on the way.' },
        { color: '#10b981', name: 'Delivered', text: 'The customer has it.' },
      ] },
      aside: {
        icon: 'fa-lightbulb', title: 'Good to know', lead: 'Two kinds of notes.',
        points: [
          { icon: 'fa-truck', b: 'Tracking number', s: 'The customer can see it.' },
          { icon: 'fa-lock', b: 'Internal note', s: 'Only your team can see it.' },
        ],
        tip: 'Click Save changes every time. Without it nothing is changed.',
      },
    },
    {
      show: hasButton('rb-ecom-messages') || hasButton('rb-ecom-dashboard'), label: 'Every day', icon: 'fa-envelope', title: 'Messages and numbers',
      lead: 'A fast answer often becomes a sale.',
      mock: () => (hasButton('rb-ecom-messages') ? messages() : '') + (hasButton('rb-ecom-dashboard') ? dashboard() : ''),
      items: [
        { id: 'rb-ecom-messages', show: hasButton('rb-ecom-messages'), icon: 'fa-envelope', group: 'Customers', name: 'Contact Messages', what: 'Questions from your website.',
          how: ['Click Contact Messages.', 'Click a message to read it.', 'Click Reply or WhatsApp.'], next: 'The blue dot goes away after you open it.' },
        { id: 'rb-ecom-dashboard', show: hasButton('rb-ecom-dashboard'), icon: 'fa-chart-line', group: 'Overview', name: 'Store Dashboard', what: 'How your store is doing.',
          how: ['Click Store Dashboard.', 'Look at Pending first.', 'Look at the top products to see what sells.'], next: 'Click a status to see its orders.' },
      ],
      aside: {
        icon: 'fa-mug-hot', title: 'Every morning', lead: 'Three small things.',
        points: [
          { icon: 'fa-bag-shopping', b: 'Orders', s: 'Confirm the pending ones.' },
          { icon: 'fa-envelope', b: 'Messages', s: 'Answer the new ones.' },
          { icon: 'fa-box', b: 'Stock', s: 'Hide products that you do not have.' },
        ],
        tip: 'You are ready! Need this again? Click the round ? button on the right of the E-Commerce tabs.',
      },
    },
  ];

  add('ecommerce', { title: 'E-Commerce Guide', brandIcon: 'fa-store', steps });
})();
