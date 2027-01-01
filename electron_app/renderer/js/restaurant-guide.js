/* ══════════════════════════════════════════════════════════════════════════
   Restaurant guides - a read-only "user manual" window for the Restaurant
   and Restaurant POS tabs, and for the Hotel tab (js/hotel-guide.js). Same look as the Setup wizard (#bwz-overlay):
   title bar with steps, explanation on the left, tips on the right, footer.

   Nothing in here changes data or opens other screens. It only explains.

   - Opens by itself the first time each tab is opened (per business).
   - Once shown, it never opens by itself again, however it is closed (X, Esc,
     click outside, "Don't show again", or a refresh while it is open).
   - Only "Remind me later" shows it again, the next time the app is opened.
   - The "Guide" ribbon button opens it any time.

   Icons are read from the real ribbon buttons, so the guide always shows the
   same icon the user sees in the ribbon (fallback icon if a button is hidden).
   All names here start with rstGuide / _rgd to avoid clashes in the shared
   renderer scope.
   ══════════════════════════════════════════════════════════════════════════ */
(function () {
  'use strict';

  // ── Content ───────────────────────────────────────────────────────────────
  // item: { id: ribbon button id, icon: fallback icon, name, what, how: [], next }

  const STATUS_LEGEND = [
    { cls: 'pending',   name: 'Pending',   text: 'The order is saved and waiting for the kitchen to start.' },
    { cls: 'preparing', name: 'Preparing', text: 'The kitchen has started cooking it.' },
    { cls: 'ready',     name: 'Ready',     text: 'The food is ready to be picked up or taken to the table.' },
    { cls: 'served',    name: 'Served',    text: 'The food is with the customer. The bill is still open.' },
    { cls: 'paid',      name: 'Paid',      text: 'Payment is taken and the order is closed.' },
    { cls: 'cancelled', name: 'Cancelled', text: 'The order was stopped. It stays in the list for your records.' },
  ];

  const TABLE_LEGEND = [
    { color: '#22c55e', name: 'Green - Available', text: 'Free. Tap it to start a new order.' },
    { color: '#ef4444', name: 'Red - Occupied',    text: 'Guests are seated and an order is open.' },
    { color: '#f59e0b', name: 'Amber - Reserved',  text: 'Booked for a reservation.' },
    { color: '#9ca3af', name: 'Grey - Inactive',   text: 'Not in use right now.' },
  ];

  const GUIDES = {
    restaurant: {
      title: 'Restaurant Guide',
      brandIcon: 'fa-utensils',
      steps: [
        {
          label: 'Welcome',
          icon: 'fa-utensils',
          title: 'Welcome to Restaurant',
          lead: 'This is where you set up and run your restaurant: the menu, tables, orders, kitchen and stock. This guide explains every button in the Restaurant ribbon. It is only a guide - nothing here changes your data.',
          flow: [
            { icon: 'fa-utensils',         title: 'Set up your menu',     text: 'Add categories and menu items with prices and photos.' },
            { icon: 'fa-table-cells-large', title: 'Add your tables',     text: 'Create the tables in your dining area (T1, T2, ...).' },
            { icon: 'fa-cash-register',    title: 'Take orders',          text: 'Use Restaurant POS for dine in, takeaway and delivery.' },
            { icon: 'fa-fire-burner',      title: 'Cook in the kitchen',  text: 'The kitchen sees each order on the Kitchen Display.' },
            { icon: 'fa-money-bill',       title: 'Serve and get paid',   text: 'Print the bill, take payment and close the order.' },
          ],
          tabs: true,
          aside: {
            icon: 'fa-book-open', title: 'How to read this guide',
            lead: 'Each step matches one group of buttons in the ribbon above. Look for the same icon in the ribbon to find the button.',
            points: [
              { icon: 'fa-circle-info',      b: 'What it does',      s: 'A short explanation of the button.' },
              { icon: 'fa-list-ol',          b: 'How to use it',     s: 'The steps to follow, in order.' },
              { icon: 'fa-circle-arrow-right', b: 'What happens next', s: 'What you will see after you use it.' },
            ],
            tip: 'Open this guide again any time with the round ? button at the right end of the tab bar, or Guide in the ribbon.',
          },
        },
        {
          label: 'Orders',
          icon: 'fa-list-check',
          group: 'POS and Orders',
          title: 'Taking and finding orders',
          lead: 'Start new orders and see every order your restaurant has taken.',
          items: [
            {
              icon: 'fa-cash-register', name: 'Restaurant POS', group: 'Restaurant POS tab',
              what: 'The full order screen used at the counter. This is the fastest way to take orders for tables, takeaway and delivery.',
              how: ['Open the Restaurant POS tab at the top.', 'Pick a table, Takeaway or Delivery from the bar at the top.', 'Tap menu items to add them, then press Send to Kitchen.'],
              next: 'Its own guide opens the first time you go there.',
            },
            {
              icon: 'fa-plus', name: 'New Order', group: 'Orders view',
              what: 'Creates an order from a simple form, without leaving this tab.',
              how: ['Click Orders in the bar below the ribbon, then New Order.', 'Choose the order type (Dine In, Takeaway or Delivery) and the table if it is dine in.', 'Add the items and save.'],
              next: 'The order is added to the Orders list with the status Pending, and the kitchen can start on it.',
            },
            {
              icon: 'fa-list-check', name: 'Orders', group: 'Orders view',
              what: 'Shows the list of every order, newest first, with the order number, type, table, total and status.',
              how: ['Click Orders in the bar below the ribbon.', 'Type in the search box to find an order by its number.', 'Use the type list and the status chips (Pending, Paid, ...) to filter.', 'With more than 20 orders, use the page numbers at the bottom. Show changes how many are on a page.', 'Click an order to see its items. Use Start Preparing, Mark Ready and Mark Served to move it along.', 'To stop an order, click Cancel. An ORDER CANCELLED ticket prints in the kitchen.'],
              next: 'The Orders list opens. The number on each chip shows how many orders have that status.',
            },
          ],
          legend: { title: 'What the order statuses mean', type: 'status' },
          aside: {
            icon: 'fa-route', title: 'The life of an order',
            lead: 'Every order moves through the same steps, from the moment it is taken until it is paid.',
            points: [
              { icon: 'fa-paper-plane',  b: 'Taken',          s: 'Saved as Pending and sent to the kitchen.' },
              { icon: 'fa-fire-burner',  b: 'Cooked',         s: 'The kitchen marks it Preparing, then Ready.' },
              { icon: 'fa-circle-check', b: 'Served and paid', s: 'Mark it Served, then take payment to close it as Paid.' },
            ],
            tip: 'Cancelled orders are never deleted, so your history stays complete.',
          },
        },
        {
          label: 'Floor',
          icon: 'fa-table-cells-large',
          group: 'Floor',
          title: 'Tables and reservations',
          lead: 'Set up your dining area and keep track of bookings.',
          items: [
            {
              id: 'rb-rst-tables', icon: 'fa-table-cells-large', name: 'Tables',
              what: 'Shows all your tables and whether each one is free, in use or booked. You also add, rename and remove tables here.',
              how: ['Click Tables.', 'Click Add Table, give it a name (for example T1) and the number of seats.', 'Click a table to edit it or change its status.'],
              next: 'Each table appears in Restaurant POS as its own tab, so staff can tap it to take an order.',
            },
            {
              id: 'rb-rst-reservations', icon: 'fa-calendar-check', name: 'Reservations',
              what: 'Keeps a list of table bookings with the guest name, phone, date, time and number of people.',
              how: ['Click Reservations.', 'Click Add Reservation and fill in the guest details and time.', 'Pick the table you want to keep for them, then save.'],
              next: 'The table shows Reserved from 1 hour before. When guests arrive, click Seat: their table opens in the Restaurant POS. The booking completes when they pay. If they do not come, click No-show.',
            },
          ],
          legend: { title: 'What the table colours mean', type: 'table' },
          aside: {
            icon: 'fa-chair', title: 'Why set up tables?',
            lead: 'Tables let several orders stay open at the same time, one per table, until each one is paid.',
            points: [
              { icon: 'fa-eye',           b: 'See the room at a glance', s: 'Colours show which tables are free.' },
              { icon: 'fa-layer-group',   b: 'Keep orders apart',        s: 'Each table has its own order and bill.' },
              { icon: 'fa-calendar-days', b: 'No double booking',        s: 'Reserved tables are clearly marked.' },
            ],
            tip: 'Only takeaway and delivery? You can skip tables completely.',
          },
        },
        {
          label: 'Menu',
          icon: 'fa-utensils',
          group: 'Menu',
          title: 'Your menu',
          lead: 'Everything your customers can order lives here. Items you add show up in Restaurant POS straight away.',
          items: [
            {
              id: 'rb-rst-menus', icon: 'fa-book-open', name: 'Menus',
              what: 'Groups dishes into menus such as Breakfast, Lunch or Delivery, each with its own days, hours, order types and prices.',
              how: ['Click Menus, then Add Menu.', 'Set the days, hours and order types.', 'Tick the items and, if you need to, change their order and price.'],
              next: 'Restaurant POS shows the menu running now. With no menus, every item is sold all day.',
            },
            {
              id: 'rb-rst-menu-designer', icon: 'fa-palette', name: 'Menu Designer',
              what: 'Designs the menu your customers open on their phone with a QR code, and the menu you print.',
              how: ['Click Menu Designer and pick a template.', 'Change the background, colours, header and what each item shows.', 'In Publish, turn on the public page. Then download the QR code or a table card.'],
              next: 'Changes to items and prices show on the page by themselves. You do not need a new QR code.',
            },
            {
              id: 'rb-rst-menu-items', icon: 'fa-utensils', name: 'Menu Items',
              what: 'Shows every dish and drink on your menu with its price, category and photo.',
              how: ['Click Menu Items.', 'Search or filter by category to find an item.', 'Click an item to change its price, photo or category, or to hide it.'],
              next: 'Changes show in Restaurant POS the next time it loads or you press Refresh.',
            },
            {
              id: 'rb-rst-menu-categories', icon: 'fa-tags', name: 'Categories',
              what: 'Groups your menu, for example Main, Drinks and Desserts.',
              how: ['Click Categories.', 'Click Add Category and type a name.', 'Edit or remove categories you no longer need.'],
              next: 'Each category becomes a filter chip in Restaurant POS, so staff find items faster.',
            },
            {
              id: 'rb-rst-add-menu-item', icon: 'fa-plus', name: 'Add Item',
              what: 'A shortcut that opens the form to add a new dish or drink.',
              how: ['Click Add Item.', 'Enter the name, price and category, and add a photo if you have one.', 'Save.'],
              next: 'The new item appears in Menu Items and as a card in Restaurant POS.',
            },
          ],
          aside: {
            icon: 'fa-bowl-food', title: 'Tips for a good menu',
            lead: 'A clear menu makes ordering faster and avoids mistakes at the counter.',
            points: [
              { icon: 'fa-image',       b: 'Add photos',        s: 'Staff recognise items faster from a picture.' },
              { icon: 'fa-tags',        b: 'Use categories',    s: 'Keep the list short and easy to scan.' },
              { icon: 'fa-pen',         b: 'Short names',       s: 'Names are shown on cards and printed tickets.' },
            ],
            tip: 'Start with categories first, then add your items into them.',
          },
        },
        {
          label: 'Ingredients',
          icon: 'fa-boxes-stacked',
          group: 'Ingredients',
          title: 'Ingredients and stock',
          lead: 'Track the raw stock your kitchen uses, so you know what to buy before it runs out. Ingredients are in the Inventory tab.',
          items: [
            {
              icon: 'fa-carrot', name: 'Ingredients', group: 'Inventory tab',
              what: 'Shows each ingredient (rice, chicken, oil, ...) with how much you have and its unit.',
              how: ['Open the Inventory tab and click Ingredients.', 'Click Add Ingredient and enter its name and unit (kg, litre, pieces).', 'Set a low stock level so you are warned when it gets low.', 'For food that goes bad, set after how many days it expires, and choose if expired stock moves to Wastage by itself.'],
              next: 'Ingredients below their low stock level are marked. The Expires column shows the nearest date: click it to see or change every date.',
            },
            {
              icon: 'fa-truck-ramp-box', name: 'Stock In', group: 'Ingredients list',
              what: 'Records stock that has just arrived, so the quantity goes up.',
              how: ['Open the Inventory tab and click Ingredients.', 'Click Stock In next to the ingredient.', 'Enter the quantity you received and when it expires, then press Add Stock.'],
              next: 'The ingredient quantity increases by the amount you entered.',
            },
            {
              icon: 'fa-trash-can', name: 'Waste', group: 'Ingredients list',
              what: 'Records food that was thrown away, with the reason. Needs internet.',
              how: ['Open the Inventory tab and click Ingredients.', 'Click Waste next to the ingredient.', 'Enter how much and choose the reason.'],
              next: 'The stock goes down and the value shows in Reports, Stock, Waste.',
            },
            {
              icon: 'fa-clipboard-check', name: 'Stock Count', group: 'Ingredients list',
              what: 'Corrects the system to what you really have, and shows what is missing. Needs internet.',
              how: ['Open the Inventory tab, click Ingredients, then Stock Count.', 'Type what you have. Leave the rest empty.', 'Click Review, check the differences, then Save count.'],
              next: 'You can keep selling while you count, and close the window and continue later. Differences are kept in Reports, Stock, Stock counts.',
            },
            {
              icon: 'fa-file-invoice', name: 'Purchase Orders', group: 'Inventory tab',
              what: 'Lets you order ingredients from your suppliers and follow each order until it arrives. It is in the Inventory tab.',
              how: ['Open the Inventory tab and click Purchase Orders, then Ingredients.', 'Click New PO, choose Ingredients, then pick the supplier, the ingredients and the quantities.', 'When the goods arrive, receive the order and check the expiry dates.'],
              next: 'Received items are added to your ingredient stock.',
            },
            {
              id: 'rb-rst-suppliers', icon: 'fa-building-user', name: 'Suppliers', group: 'Purchasing',
              what: 'Opens your supplier list, with contact details and history for each one.',
              how: ['In the Restaurant tab, click Suppliers. It is also in the Inventory tab.', 'Click New Supplier and enter the name and contact details.', 'Click a supplier in the list to see or edit the details.'],
              next: 'The supplier can be picked when you make a purchase order.',
            },
          ],
          aside: {
            icon: 'fa-warehouse', title: 'Why track ingredients?',
            lead: 'Running out in the middle of service means lost sales. Tracking stock prevents that.',
            points: [
              { icon: 'fa-bell',       b: 'Low stock warnings', s: 'See what is running low at a glance.' },
              { icon: 'fa-truck',      b: 'Order on time',      s: 'Purchase orders keep a record of what you ordered.' },
              { icon: 'fa-chart-line', b: 'Know your costs',    s: 'See what comes in and when.' },
            ],
            tip: 'This step is optional. You can take orders without tracking ingredients.',
          },
        },
        {
          label: 'Kitchen',
          icon: 'fa-fire-burner',
          group: 'KDS',
          title: 'Kitchen Display',
          lead: 'A screen for the kitchen that shows orders as they come in, so cooks do not need paper tickets.',
          items: [
            {
              id: 'rb-rst-kitchen', icon: 'fa-fire-burner', name: 'Kitchen Display',
              what: 'Opens the Kitchen Display (KDS) in its own window. Put it on a screen in the kitchen.',
              how: ['Click Kitchen Display.', 'It opens on the monitor picked in Display Settings.', 'When cooking starts, mark the order Preparing. When it is done, mark it Ready.'],
              next: 'New orders sent from Restaurant POS appear on the display on their own, and status changes show in the Orders list.',
            },
            {
              id: 'rb-rst-kitchen-settings', icon: 'fa-sliders', name: 'Display Settings',
              what: 'Sets up the kitchen screen: its monitor, colours, text size, station, timer colours and the new order sound.',
              how: ['Click Display Settings.', 'Pick the kitchen monitor, then go through the sections on the left.', 'Check the live preview, then save.'],
              next: 'An open Kitchen Display changes right away. Monitor, station and sound are saved for this computer only.',
            },
          ],
          aside: {
            icon: 'fa-display', title: 'Why use a Kitchen Display?',
            lead: 'The front and the kitchen see the same orders at the same time.',
            points: [
              { icon: 'fa-bolt',         b: 'Faster',           s: 'Orders reach the kitchen the moment they are sent.' },
              { icon: 'fa-check-double', b: 'Fewer mistakes',   s: 'No lost or hard to read paper tickets.' },
              { icon: 'fa-bell',         b: 'Know when ready',  s: 'Staff see when food is ready to serve.' },
            ],
            tip: 'Prefer paper? Set up Kitchen Printers instead, or use both.',
          },
        },
        {
          label: 'Reports',
          icon: 'fa-chart-line',
          group: 'Reports',
          title: 'Reports',
          lead: 'See how the restaurant is doing. The open page updates by itself every few seconds.',
          items: [
            {
              id: 'rb-rst-reports', icon: 'fa-chart-line', name: 'Reports',
              what: 'Opens the overview: sales, average bill, food cost, profit, open orders and low stock.',
              how: ['Click Reports.', 'Pick the dates and, if you want, one order type.', 'Click See all on a list to open its full page.'],
              next: 'Use Download to save the open page as a PDF or a spreadsheet.',
            },
            {
              icon: 'fa-coins', name: 'Sales and Payments', group: 'Reports',
              what: 'Sales by day, hour, order type, category or table, and the money taken by payment method.',
              how: ['Click Reports, then the Sales or Payments tab.', 'Pick how to group the figures.', 'Click a column heading to sort.'],
              next: 'An order counts on the day it is paid. Cancelled orders have their own list.',
            },
            {
              icon: 'fa-ranking-star', name: 'Best Sellers', group: 'Reports',
              what: 'Ranks your dishes by number sold, sales or profit, and lists the slow sellers.',
              how: ['Click Reports, then the Best Sellers tab.', 'Choose Most sold, Highest sales, Most profit or Slow sellers.'],
              next: 'Use it to decide what to promote and what to take off the menu.',
            },
            {
              icon: 'fa-scale-balanced', name: 'Food Cost', group: 'Reports',
              what: 'Compares what each plate costs to make with its price, and flags the dishes that cost too much.',
              how: ['Add a recipe to each menu item and a cost to each ingredient.', 'Click Reports, then the Food Cost tab.', 'Set the limit in Flag dishes above.'],
              next: 'Dishes with no recipe are listed under No cost yet and stay out of the profit figures.',
            },
            {
              icon: 'fa-warehouse', name: 'Stock', group: 'Reports',
              what: 'Shows what each ingredient is worth now, and how much was used, bought and wasted.',
              how: ['Click Reports, then the Stock tab.', 'Choose Low or out to see only what needs ordering, Waste for what was thrown away, or Stock counts for what was missing.'],
              next: 'Order more from Inventory, Purchase Orders, Ingredients.',
            },
            {
              icon: 'fa-recycle', name: 'Wastage report', group: 'Reports',
              what: 'Adds up what was thrown away: its value, its share of dish sales, and the reasons, ingredients and days behind it.',
              how: ['Click Reports, then the Wastage tab.', 'Choose By reason, By ingredient, By source, Over time or All entries.'],
              next: 'The order type only filters waste from orders. Waste recorded by hand is always counted.',
            },
          ],
          aside: {
            icon: 'fa-scale-balanced', title: 'How profit is worked out',
            lead: 'Gross profit is dish sales minus the cost of the ingredients used.',
            points: [
              { icon: 'fa-receipt',        b: 'Left out',      s: 'Tax, service charge and delivery fees are not part of profit.' },
              { icon: 'fa-floppy-disk',    b: 'Saved cost',    s: 'The cost is saved when a dish is served, so later price changes do not change past profit.' },
              { icon: 'fa-circle-info',    b: 'Estimated',     s: 'Older orders use the ingredient prices of today.' },
            ],
            tip: 'Staff need the Reports permission to open this page.',
          },
        },
        {
          label: 'Settings',
          icon: 'fa-percent',
          group: 'Settings and Data',
          title: 'Bill settings, printers and refresh',
          lead: 'Set how your bills are worked out and where kitchen tickets print.',
          items: [
            {
              id: 'rb-rst-billing', icon: 'fa-percent', name: 'Billing',
              what: 'Sets the service charge and taxes added to bills, and what the customer copy shows.',
              how: ['Click Billing.', 'Enter the service charge (%) for each order type, for example only for Dine In.', 'Choose the taxes to add, then save.'],
              next: 'New bills use these settings. The charges are shown on the bill and in the POS total.',
            },
            {
              id: 'rb-rst-kitchen-printers', icon: 'fa-print', name: 'Kitchen Printers',
              what: 'Chooses which printer prints the kitchen tickets, for example one for the kitchen and one for the bar.',
              how: ['Click Kitchen Printers.', 'Pick a printer for each station.', 'Print a test ticket to check it, then save.'],
              next: 'When an order is sent to the kitchen, a ticket prints on the printer you chose.',
            },
            {
              id: 'rb-rst-receipt-printer', icon: 'fa-receipt', name: 'Receipt Printer',
              what: 'Chooses the printer for bills and customer slips on this computer, the paper width, and whether the preview shows first.',
              how: ['Click Receipt Printer.', 'Pick your receipt printer and paper width.', 'Click Test print to check it, then save.'],
              next: 'Bills and slips print on this printer. The same setting is in Restaurant POS - Setup.',
            },
            {
              id: 'rb-rst-delivery', icon: 'fa-motorcycle', name: 'Delivery Services',
              what: 'Chooses who delivers your food: your own riders, Uber Eats, PickMe Food, or any other service you add.',
              how: ['Click Delivery Services.', 'Switch each service on or off, or click Add delivery service.', 'To change or delete a service you added, click the pencil or the bin next to it. Own Delivery, Uber Eats and PickMe Food can only be switched off.', 'Choose which one is selected first, then press Save.', 'Open a dish in Menu Items and use the Prices tab to give it a different price for each service.'],
              next: 'The services show in Restaurant POS under Delivery. Choosing one changes the prices.',
            },
            {
              id: 'rb-rst-outsource', icon: 'fa-truck-ramp-box', name: 'Outsource GRN',
              what: 'Shows the GRNs of food you buy ready made, such as rolls and cakes, and adds new ones to the stock.',
              how: ['First open the dish in Menu Items, go to its Outsourced tab and switch it on. Set the expiry days there too.', 'Click Outsource GRN to see your saved GRNs. Filter them by payment, supplier or date, and click one to pay it, print it or return food.', 'To add one, click New GRN and search the item.', 'Enter the quantity, what one costs and, if needed, the expiry date.', 'Choose the supplier if you want to, and pay now or pick Pay later.', 'Press Save GRN.'],
              next: 'The POS shows how many are left. The GRN is in Inventory under Goods Receive, where you can pay it or return food to the supplier. Food that expires moves to Wastage by itself.',
            },
            {
              id: 'rb-rst-refresh', icon: 'fa-arrows-rotate', name: 'Refresh',
              what: 'Loads the latest data for the list you have open.',
              how: ['Click Refresh.'],
              next: 'The open list reloads. Your search and filters stay the same.',
            },
          ],
          aside: {
            icon: 'fa-circle-check', title: 'You are ready',
            lead: 'That is every button in the Restaurant ribbon.',
            points: [
              { icon: 'fa-utensils',      b: 'Start with the menu', s: 'Add categories and items first.' },
              { icon: 'fa-table-cells-large', b: 'Then tables',     s: 'Only if you serve dine in.' },
              { icon: 'fa-cash-register', b: 'Then take orders',    s: 'Open Restaurant POS and start selling.' },
            ],
            tip: 'Need this again? Click the round ? button at the right end of the tab bar.',
          },
        },
      ],
    },

    'rst-pos': {
      title: 'Restaurant POS Guide',
      brandIcon: 'fa-cash-register',
      steps: [
        {
          label: 'Welcome',
          icon: 'fa-cash-register',
          title: 'Welcome to Restaurant POS',
          lead: 'This is the counter screen where you take orders, send them to the kitchen and take payment. This guide explains the screen and every ribbon button. It is only a guide - nothing here changes your data.',
          screen: true,
          aside: {
            icon: 'fa-book-open', title: 'How to read this guide',
            lead: 'Each step matches a part of the screen or a group of ribbon buttons. Look for the same icon to find it.',
            points: [
              { icon: 'fa-circle-info',        b: 'What it does',      s: 'A short explanation of the button.' },
              { icon: 'fa-list-ol',            b: 'How to use it',     s: 'The steps to follow, in order.' },
              { icon: 'fa-circle-arrow-right', b: 'What happens next', s: 'What you will see after you use it.' },
            ],
            tip: 'Open this guide again any time with the round ? button at the right end of the tab bar, or Guide in the ribbon.',
          },
        },
        {
          label: 'Take an order',
          icon: 'fa-paper-plane',
          title: 'Taking an order, step by step',
          lead: 'The same steps work for a table, takeaway or delivery.',
          howto: [
            { icon: 'fa-hand-pointer',  title: 'Pick where the order is for', text: 'Click a table (T1, T2, ...), Takeaway or Delivery in the bar at the top.' },
            { icon: 'fa-magnifying-glass', title: 'Find the items',        text: 'Type in Search menu items, or tap a category chip (All, Main, Drink) to filter.' },
            { icon: 'fa-plus',          title: 'Tap to add',              text: 'Tap a card to add it to the order on the right. Tap again to add one more.' },
            { icon: 'fa-user',          title: 'Customer (optional)',     text: 'Type the customer name and phone. For delivery, also add the address, fee and rider.' },
            { icon: 'fa-paper-plane',   title: 'Send to Kitchen',         text: 'The order is saved and the kitchen gets it on the Kitchen Display or printer.' },
            { icon: 'fa-cash-register', title: 'Complete Order',          text: 'When the guest is ready to pay, press Complete Order and take the payment.' },
          ],
          legend: { title: 'What the dots in the top bar mean', type: 'table' },
          aside: {
            icon: 'fa-lightbulb', title: 'Good to know',
            lead: 'A few things that make the counter faster.',
            points: [
              { icon: 'fa-hashtag', b: 'The blue number',   s: 'On a tab in the top bar, it shows how many items are on that order.' },
              { icon: 'fa-trash',   b: 'The bin button',    s: 'Removes the new items you have not sent yet. Sent items stay.' },
              { icon: 'fa-print',   b: 'The printer button', s: 'Opens the Print menu. It is grey until the order is sent to the kitchen.' },
              { icon: 'fa-circle',  b: 'The live dot',      s: 'Shows the order is updating by itself every few seconds.' },
            ],
            tip: 'You can add more items to a table later. Only the new items go to the kitchen.',
          },
        },
        {
          label: 'Order',
          icon: 'fa-bag-shopping',
          group: 'Order',
          title: 'Order buttons',
          lead: 'Jump to the kind of order you want to take.',
          items: [
            {
              id: 'rb-rst-pos-takeaway', icon: 'fa-bag-shopping', name: 'Takeaway',
              what: 'Starts an order the customer takes away. No table is needed.',
              how: ['Click Takeaway to see the open orders.', 'Click New order, or just tap a dish.', 'Add the customer name if you want, then press Send to Kitchen.', 'Click an order in the list to add dishes, print or take payment.'],
              next: 'A slip with the order number can be given to the customer to collect the food.',
            },
            {
              id: 'rb-rst-pos-delivery', icon: 'fa-motorcycle', name: 'Delivery',
              what: 'Starts an order that is delivered to the customer.',
              how: ['Click Delivery to see the open orders.', 'Click New order and choose the delivery service. The prices change to the ones of that service.', 'Add the items. For your own delivery, also enter the phone, address, delivery fee and rider.', 'Press Send to Kitchen. After that the service cannot be changed.'],
              next: 'Your own delivery fee is added to the total and shown on the bill.',
            },
            {
              id: 'rb-rst-pos-room', icon: 'fa-bell-concierge', name: 'Room Service',
              what: 'Food for a hotel guest in the room. Shown when you also use Hotel Management.',
              how: ['Click Room Service and choose the room. Only rooms with a guest checked in are listed.', 'Add the items and press Send to Kitchen. The kitchen sees the room.', 'Open the order and press Complete Order. The room is chosen already, so just confirm.', 'Give the printed slip to the person who takes the food. The guest signs it.'],
              next: 'The guest pays at check-out. Check-out waits until every room service order is charged, paid or cancelled.',
            },
            {
              id: 'rb-rst-pos-tables', icon: 'fa-table-cells-large', name: 'Tables',
              what: 'Jumps to the first free table so you can start a dine in order.',
              how: ['Click Tables.', 'To pick a different table, click it in the bar at the top.', 'To take something off the bill, click Add next to Discount, pick % or an amount and the reason. You need the Give discounts permission and internet.', 'Guests change tables, or two tables want one bill: click the two arrows at the top of the order and choose the other table. Needs internet.'],
              next: 'The table opens on the right. If you have no tables yet, you are taken to add them.',
            },
            {
              id: 'rb-rst-pos-soldout', icon: 'fa-ban', name: 'Sold Out',
              what: 'Marks a dish that ran out, so nobody orders it. The Kitchen Display has the same button. Needs internet.',
              how: ['Click Sold Out, or right-click the dish.', 'Choose Today only or Until I put it back.', 'Click Sold out next to the dish.'],
              next: 'The dish turns grey on every till within about 15 seconds. Today only dishes come back at 5:00 AM. Click a grey dish to put it back sooner.',
            },
          ],
          aside: {
            icon: 'fa-layer-group', title: 'Many orders at once',
            lead: 'Each table keeps its own order. Takeaway and Delivery each keep a list of open orders. Switch between them freely.',
            points: [
              { icon: 'fa-table-cells-large', b: 'Dine in',  s: 'One open order per table until it is paid.' },
              { icon: 'fa-bag-shopping',      b: 'Takeaway', s: 'For customers who collect their food.' },
              { icon: 'fa-motorcycle',        b: 'Delivery', s: 'Adds address, fee and rider.' },
            ],
            tip: 'Switching tabs never loses an order. Come back any time.',
          },
        },
        {
          label: 'Print',
          icon: 'fa-print',
          group: 'Print',
          title: 'Bills and printing',
          lead: 'Everything you print is in the Print menu. How it looks and where it prints is in Setup.',
          items: [
            {
              icon: 'fa-file-invoice', name: 'Bill for customer', group: 'Print',
              what: 'Shows the bill for the open order before payment, so the guest can check it.',
              how: ['Open the order.', 'Click Print, then Bill for customer. The Print Bill button under the order does the same.', 'Print it or close it.'],
              next: 'Nothing is paid yet. The order stays open until you press Complete Order.',
            },
            {
              icon: 'fa-hashtag', name: 'Order number slip', group: 'Print',
              what: 'Prints the customer order slip again (order number and items).',
              how: ['Open the order.', 'Click Print, then Order number slip.'],
              next: 'The slip prints on the receipt printer.',
            },
            {
              icon: 'fa-fire-burner', name: 'Kitchen ticket again', group: 'Print',
              what: 'Prints the kitchen ticket again for the open order, for example if the printer jammed.',
              how: ['Open the order (table, takeaway or delivery).', 'Click Print, then Kitchen ticket again.'],
              next: 'The kitchen ticket prints again on the kitchen printer.',
            },
            {
              icon: 'fa-xmark', name: 'Remove a sent dish', group: 'Order',
              what: 'Takes a dish off an order the kitchen already has. Needs the Orders permission and internet.',
              how: ['Open the order and click the x on the dish.', 'If there is more than one, choose how many.', 'If cooking has started, choose a reason and say if the food was already made.'],
              next: 'The bill goes down and a CANCELLED ticket prints in the kitchen. It is not possible once part of the bill is paid.',
            },
            {
              icon: 'fa-percent', name: 'Service charge and tax', group: 'Setup',
              what: 'Sets the service charge, taxes and the customer copy.',
              how: ['Click Setup, then Service charge and tax.', 'Set the service charge (%) for each order type and choose the taxes.', 'Save.'],
              next: 'The POS total and the bill use the new charges straight away.',
            },
            {
              icon: 'fa-pen-ruler', name: 'Receipt design', group: 'Setup',
              what: 'Changes how the bill looks: logo, header, footer and paper size.',
              how: ['Click Setup, then Receipt design.', 'Change the parts you want and check the preview.', 'Save.'],
              next: 'All new bills and receipts use the new layout. It is shared with the normal POS.',
            },
            {
              icon: 'fa-print', name: 'Kitchen printers', group: 'Setup',
              what: 'Chooses which printer prints the kitchen tickets for each station.',
              how: ['Click Setup, then Kitchen printers.', 'Pick a printer for each station and save.'],
              next: 'Kitchen tickets print on the printer you chose when you press Send to Kitchen.',
            },
          ],
          payment: true,
          aside: {
            icon: 'fa-receipt', title: 'Bill, then pay',
            lead: 'A usual way to close a table.',
            points: [
              { icon: 'fa-print',         b: '1. Print Bill',     s: 'Print it and give it to the guest.' },
              { icon: 'fa-cash-register', b: '2. Complete Order', s: 'Choose how they pay and take the money.' },
              { icon: 'fa-circle-check',  b: '3. Done',           s: 'The table turns green and is free again.' },
            ],
            tip: 'Guests want to pay separately? Use Split evenly or By item when you complete the order.',
          },
        },
        {
          label: 'Navigate',
          icon: 'fa-utensils',
          group: 'Navigate and Data',
          title: 'Go to other screens',
          lead: 'Shortcuts to the screens you use most while serving.',
          items: [
            {
              id: 'rb-rst-pos-go-rst', icon: 'fa-utensils', name: 'Restaurant',
              what: 'Goes back to the Restaurant tab, where you manage orders, tables, menu and stock.',
              how: ['Click Restaurant.'],
              next: 'The Restaurant tab opens on the Orders list.',
            },
            {
              id: 'rb-rst-pos-kds', icon: 'fa-fire-burner', name: 'Kitchen Display',
              what: 'Opens the Kitchen Display in its own window for the kitchen screen.',
              how: ['Click Kitchen Display.', 'It opens on the monitor picked in Display Settings.'],
              next: 'Orders you send from here appear there on their own.',
            },
            {
              id: 'rb-rst-pos-kds-settings', icon: 'fa-sliders', name: 'Display Settings',
              what: 'Sets up the kitchen screen: its monitor, colours, text size, station, timer colours and the new order sound.',
              how: ['Click Display Settings.', 'Pick the kitchen monitor, then go through the sections on the left.', 'Check the live preview, then save.'],
              next: 'An open Kitchen Display changes right away. Monitor, station and sound are saved for this computer only.',
            },
            {
              id: 'rb-rst-pos-customer-display', icon: 'fa-display', name: 'Customer Display',
              what: 'A second monitor facing the guest. It shows the bill as you take the order, thanks them after they pay and calls orders when the kitchen has them ready - takeaway and delivery by number, dine in by table.',
              how: ['Click Customer Display.', 'Pick the customer monitor and open the display.', 'Set the look in Restaurant and Order ready, then save.'],
              next: 'It uses the same design as the POS customer display. On this tab it shows the open table or order.',
            },
            {
              id: 'rb-rst-pos-refresh', icon: 'fa-arrows-rotate', name: 'Refresh',
              what: 'Reloads the menu, tables and open orders from the server.',
              how: ['Click Refresh.'],
              next: 'The latest menu and orders load. Items you have not sent yet stay in the order.',
            },
          ],
          aside: {
            icon: 'fa-circle-check', title: 'You are ready',
            lead: 'That is every part of Restaurant POS.',
            points: [
              { icon: 'fa-hand-pointer',  b: 'Pick a table',      s: 'Or Takeaway or Delivery.' },
              { icon: 'fa-paper-plane',   b: 'Send to Kitchen',   s: 'The kitchen starts cooking.' },
              { icon: 'fa-cash-register', b: 'Complete Order',    s: 'Take payment and free the table.' },
            ],
            tip: 'Need this again? Click the round ? button at the right end of the tab bar.',
          },
        },
      ],
    },
  };

  // Hotel tab: its text and pictures are in js/hotel-guide.js
  if (window.HotelGuide) GUIDES.hotel = window.HotelGuide;
  // Other tabs (js/sales-guide.js, ...), registered with GuideParts.add()
  Object.assign(GUIDES, window.GuideParts?.guides);

  // ── State + storage ───────────────────────────────────────────────────────
  const _rgd = { tab: null, step: 0, open: false, el: null };

  function _rgdBiz() {
    // `state` is a top-level const in app.js: shared script scope, not on window
    try { return (typeof state !== 'undefined' && state._bizId) || 'default'; } catch (_) { return 'default'; }
  }
  // localStorage: 'seen' once shown, 'never' after Don't show again or close.
  function _rgdKey(tab) { return 'rst_guide_' + tab + '_' + _rgdBiz(); }
  // sessionStorage: shown already this sign-in (Remind me later).
  function _rgdSessionKey(tab) { return 'rst_guide_session_' + tab + '_' + _rgdBiz(); }

  function _rgdEsc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  }

  // The icon the user really sees on the ribbon button, or the fallback.
  function _rgdIcon(id, fallback) {
    const i = id ? document.querySelector('#' + id + ' i') : null;
    if (i) {
      const fa = Array.from(i.classList).filter(c => /^fa-/.test(c) && c !== 'fa-spin' && c !== 'fa-fw');
      if (fa.length) return fa.join(' ');
    }
    return fallback || 'fa-circle-info';
  }

  // ── Rendering ─────────────────────────────────────────────────────────────
  function _rgdBuild() {
    if (_rgd.el) return _rgd.el;
    const el = document.createElement('div');
    el.id = 'rgd-overlay';
    el.className = 'rgd-overlay';
    el.style.display = 'none';
    el.innerHTML = `
      <div class="rgd-card" role="dialog" aria-modal="true" aria-labelledby="rgd-title">
        <div class="rgd-titlebar">
          <div class="rgd-brand"><i class="fa fa-book-open" id="rgd-brand-icon"></i><span id="rgd-brand-text">Guide</span></div>
          <div class="rgd-steps" id="rgd-steps"></div>
          <div class="rgd-titlebar-end">
            <button class="rgd-win-btn rgd-zoom-btn" id="rgd-zoom" title="Full screen"><i class="fa fa-expand"></i></button>
            <button class="rgd-win-btn rgd-close-btn" id="rgd-close" title="Close"><i class="fa fa-xmark"></i></button>
          </div>
        </div>
        <div class="rgd-body">
          <div class="rgd-main" id="rgd-main"></div>
          <aside class="rgd-aside" id="rgd-aside" aria-live="polite"></aside>
        </div>
        <div class="rgd-footer">
          <div class="rgd-footer-dismiss">
            <button class="rgd-link-btn" id="rgd-later" title="Close now and show again next time you open the app"><i class="fa fa-clock"></i> Remind me later</button>
            <button class="rgd-link-btn" id="rgd-never" title="Stop opening this guide by itself. You can still open it from the ? button at the right end of the tab bar."><i class="fa fa-eye-slash"></i> Don't show again</button>
          </div>
          <div class="rgd-footer-right">
            <span class="rgd-count" id="rgd-count"></span>
            <button class="rgd-btn-back" id="rgd-back"><i class="fa fa-arrow-left"></i> Back</button>
            <button class="rgd-btn-next" id="rgd-next">Next <i class="fa fa-arrow-right"></i></button>
          </div>
        </div>
      </div>`;
    document.body.appendChild(el);

    el.querySelector('#rgd-close').addEventListener('click', () => _rgdClose('never'));
    el.querySelector('#rgd-zoom').addEventListener('click', _rgdToggleZoom);
    // Double-click the title bar to zoom, like a macOS window
    el.querySelector('.rgd-titlebar').addEventListener('dblclick', e => { if (!e.target.closest('button')) _rgdToggleZoom(); });
    el.querySelector('#rgd-later').addEventListener('click', () => _rgdClose('later'));
    el.querySelector('#rgd-never').addEventListener('click', () => _rgdClose('never'));
    el.querySelector('#rgd-back').addEventListener('click', () => _rgdGo(_rgd.step - 1));
    el.querySelector('#rgd-next').addEventListener('click', () => {
      const steps = GUIDES[_rgd.tab].steps;
      if (_rgd.step >= steps.length - 1) _rgdClose('seen');
      else _rgdGo(_rgd.step + 1);
    });
    el.querySelector('#rgd-steps').addEventListener('click', e => {
      const b = e.target.closest('[data-rgd-step]');
      if (b) _rgdGo(Number(b.dataset.rgdStep));
    });
    el.addEventListener('mousedown', e => { if (e.target === el) _rgdClose('never'); });
    document.addEventListener('keydown', e => {
      if (!_rgd.open) return;
      if (e.key === 'Escape') { e.preventDefault(); _rgdClose('never'); }
      else if (e.key === 'ArrowRight' && !/INPUT|TEXTAREA|SELECT/.test(document.activeElement?.tagName || '')) el.querySelector('#rgd-next').click();
      else if (e.key === 'ArrowLeft'  && _rgd.step > 0) _rgdGo(_rgd.step - 1);
    });
    _rgd.el = el;
    return el;
  }

  function _rgdRenderSteps() {
    const steps = GUIDES[_rgd.tab].steps;
    _rgd.el.classList.toggle('rgd-many', steps.length > 5 || !!steps[0]?.fold);
    _rgd.el.querySelector('#rgd-steps').innerHTML = steps.map((s, i) => {
      const cls = i === _rgd.step ? 'active' : (i < _rgd.step ? 'done' : '');
      const conn = i < steps.length - 1 ? `<span class="rgd-step-conn${i < _rgd.step ? ' filled' : ''}"></span>` : '';
      return `<button class="rgd-step ${cls}" data-rgd-step="${i}" title="${_rgdEsc(s.label)}">`
           + `<span class="rgd-step-circle">${i < _rgd.step ? '<i class="fa fa-check"></i>' : i + 1}</span>`
           + `<span class="rgd-step-label">${_rgdEsc(s.label)}</span></button>${conn}`;
    }).join('');
  }

  function _rgdItemCard(it, groupLabel, fold, open) {
    const how = (it.how || []).map(h => `<li>${_rgdEsc(h)}</li>`).join('');
    // Hotel: one line per button, click it to see how to use it
    if (fold) return `
      <details class="rgd-item"${open ? ' open' : ''}>
        <summary>
          <div class="rgd-item-icon"><i class="fa ${_rgdIcon(it.id, it.icon)}"></i></div>
          <div class="rgd-item-titles"><div class="rgd-item-name">${_rgdEsc(it.name)}</div><div class="hgd-what">${_rgdEsc(it.what)}</div></div>
          <i class="fa fa-chevron-right hgd-more"></i>
        </summary>
        <div class="hgd-open">
          ${it.id ? `<div class="rgd-item-path">Ribbon <i class="fa fa-chevron-right"></i> ${_rgdEsc(groupLabel)}</div>` : ''}
          <div class="rgd-sec"><div class="rgd-sec-title"><i class="fa fa-list-ol"></i> How to use it</div><ol>${how}</ol></div>
          <div class="rgd-next-box"><i class="fa fa-circle-arrow-right"></i><div><b>What happens next</b><span>${_rgdEsc(it.next)}</span></div></div>
        </div>
      </details>`;
    return `
      <div class="rgd-item">
        <div class="rgd-item-head">
          <div class="rgd-item-icon"><i class="fa ${_rgdIcon(it.id, it.icon)}"></i></div>
          <div class="rgd-item-titles">
            <div class="rgd-item-name">${_rgdEsc(it.name)}</div>
            ${groupLabel ? `<div class="rgd-item-path">Ribbon <i class="fa fa-chevron-right"></i> ${_rgdEsc(groupLabel)}</div>` : ''}
          </div>
        </div>
        <div class="rgd-item-grid">
          <div class="rgd-sec">
            <div class="rgd-sec-title"><i class="fa fa-circle-info"></i> What it does</div>
            <p>${_rgdEsc(it.what)}</p>
          </div>
          <div class="rgd-sec">
            <div class="rgd-sec-title"><i class="fa fa-list-ol"></i> How to use it</div>
            <ol>${how}</ol>
          </div>
        </div>
        <div class="rgd-next-box"><i class="fa fa-circle-arrow-right"></i><div><b>What happens next</b><span>${_rgdEsc(it.next)}</span></div></div>
      </div>`;
  }

  function _rgdLegend(lg) {
    if (!lg) return '';
    let rows = '';
    if (lg.rows) {
      rows = lg.rows.map(s => `<div class="rgd-legend-row"><span class="rgd-dot" style="background:${s.color}"></span><b>${_rgdEsc(s.name)}</b><span>${_rgdEsc(s.text)}</span></div>`).join('');
    } else if (lg.type === 'status') {
      rows = STATUS_LEGEND.map(s => `<div class="rgd-legend-row"><span class="rgd-status rgd-status--${s.cls}">${_rgdEsc(s.name.toUpperCase())}</span><span>${_rgdEsc(s.text)}</span></div>`).join('');
    } else {
      rows = TABLE_LEGEND.map(s => `<div class="rgd-legend-row"><span class="rgd-dot" style="background:${s.color}"></span><b>${_rgdEsc(s.name)}</b><span>${_rgdEsc(s.text)}</span></div>`).join('');
    }
    return `<div class="rgd-block"><div class="rgd-block-title">${_rgdEsc(lg.title)}</div><div class="rgd-legend">${rows}</div></div>`;
  }

  function _rgdFlow(list, title) {
    return `<div class="rgd-block"><div class="rgd-block-title">${_rgdEsc(title)}</div><div class="rgd-flow">`
      + list.map((f, i) => `
          <div class="rgd-flow-step">
            <div class="rgd-flow-num">${i + 1}</div>
            <div class="rgd-flow-icon"><i class="fa ${f.icon}"></i></div>
            <div><b>${_rgdEsc(f.title)}</b><span>${_rgdEsc(f.text)}</span></div>
          </div>`).join('')
      + `</div></div>`;
  }

  // Restaurant: explains the sub-tabs under the ribbon.
  function _rgdRstTabs() {
    const tabs = [
      ['fa-list-check', 'Orders', 'Every order with search and status filters.'],
      ['fa-table-cells-large', 'Tables', 'Add tables and see who is seated.'],
      ['fa-calendar-check', 'Reservations', 'Table bookings.'],
      ['fa-book-open', 'Menus', 'What is sold when, and at what price.'],
      ['fa-utensils', 'Menu Items', 'Dishes and drinks with prices.'],
      ['fa-tags', 'Categories', 'Groups for your menu.'],
      ['fa-boxes-stacked', 'Ingredients', 'Kitchen stock and low stock alerts.'],
      ['fa-fire-burner', 'Kitchen Display', 'The screen for your cooks.'],
    ];
    return `<div class="rgd-block"><div class="rgd-block-title">The tabs under the ribbon</div>
      <p class="rgd-block-sub">Below the ribbon there is a row of tabs. They open the same screens as the ribbon buttons, so use whichever you like.</p>
      <div class="rgd-chips">${tabs.map(t => `<div class="rgd-chip"><i class="fa ${t[0]}"></i><div><b>${t[1]}</b><span>${t[2]}</span></div></div>`).join('')}</div></div>`;
  }

  // Restaurant POS: a small labelled sketch of the screen.
  function _rgdPosScreen() {
    const part = (n, icon, title, text) => `<div class="rgd-part"><span class="rgd-part-num">${n}</span><i class="fa ${icon}"></i><div><b>${title}</b><span>${text}</span></div></div>`;
    return `<div class="rgd-block"><div class="rgd-block-title">The parts of the screen</div>
      <div class="rgd-sketch" aria-hidden="true">
        <div class="rgd-sk-bar"><span class="rgd-sk-pill"><i class="rgd-sk-dot" style="background:#4e8ef7"></i>Takeaway</span><span class="rgd-sk-pill"><i class="rgd-sk-dot" style="background:#8b5cf6"></i>Delivery</span><span class="rgd-sk-pill"><i class="rgd-sk-dot" style="background:#ef4444"></i>T1 <em>4</em></span><span class="rgd-sk-pill"><i class="rgd-sk-dot" style="background:#22c55e"></i>T2</span><span class="rgd-sk-num">1</span></div>
        <div class="rgd-sk-body">
          <div class="rgd-sk-left">
            <div class="rgd-sk-search"><i class="fa fa-magnifying-glass"></i> Search menu items...<span class="rgd-sk-num">2</span></div>
            <div class="rgd-sk-cats"><span class="on">All</span><span>Main</span><span>Drink</span><span class="rgd-sk-num">3</span></div>
            <div class="rgd-sk-grid"><div></div><div></div><div></div><div></div><span class="rgd-sk-num">4</span></div>
          </div>
          <div class="rgd-sk-right">
            <div class="rgd-sk-line w60"></div><div class="rgd-sk-line"></div><div class="rgd-sk-line"></div>
            <div class="rgd-sk-btn">Send to Kitchen</div><span class="rgd-sk-num">5</span>
          </div>
        </div>
      </div>
      <div class="rgd-parts">
        ${part(1, 'fa-bars', 'Order bar', 'Takeaway, Delivery and one tab for each table. The dot shows the table colour. The blue number shows items on a table, or open orders for Takeaway and Delivery.')}
        ${part(2, 'fa-magnifying-glass', 'Search', 'Type part of a name to find a menu item fast.')}
        ${part(3, 'fa-tags', 'Category chips', 'Show only one category, for example Drink.')}
        ${part(4, 'fa-utensils', 'Menu cards', 'Tap a card to add the item to the order.')}
        ${part(5, 'fa-receipt', 'Order panel', 'Customer, phone, the items, the total and the Send to Kitchen and Complete Order buttons.')}
      </div></div>`;
  }

  function _rgdPayment() {
    const rows = [
      ['fa-money-bill', 'Pay all', 'One payment for the whole bill.'],
      ['fa-people-group', 'Split evenly', 'Divide the total between a number of people.'],
      ['fa-list-check', 'By item', 'Each person pays for the items they had.'],
      ['fa-credit-card', 'Cash, Card or Transfer', 'Pick how they pay. For cash, enter the amount received to see the change.'],
    ];
    return `<div class="rgd-block"><div class="rgd-block-title">When you press Complete Order</div>
      <p class="rgd-block-sub">A payment window opens with these choices.</p>
      <div class="rgd-chips">${rows.map(t => `<div class="rgd-chip"><i class="fa ${t[0]}"></i><div><b>${t[1]}</b><span>${t[2]}</span></div></div>`).join('')}</div></div>`;
  }

  function _rgdRenderMain(dir) {
    const step = GUIDES[_rgd.tab].steps[_rgd.step];
    let html = `<div class="rgd-panel ${dir === 'back' ? 'rgd-from-left' : 'rgd-from-right'}">`;
    html += `<div class="rgd-head"><div class="rgd-head-icon"><i class="fa ${step.items?.[0].id ? _rgdIcon(step.items[0].id, step.icon) : step.icon}"></i></div>`
          + `<div><h2 id="rgd-title">${_rgdEsc(step.title)}</h2><p>${_rgdEsc(step.lead)}</p></div></div>`;
    if (step.flow)   html += _rgdFlow(step.flow, 'A normal day in 5 steps');
    if (step.tabs)   html += _rgdRstTabs();
    if (step.screen) html += _rgdPosScreen();
    if (step.howto)  html += _rgdFlow(step.howto, step.howtoTitle || 'Do this');
    if (step.mock)   html += step.mock();
    if (step.fold && step.items) html += '<div class="rgd-block-title hgd-items-title">The buttons - click one to see how to use it</div>';
    if (step.items)  html += `<div class="rgd-items">${step.items.map((it, i) => _rgdItemCard(it, it.group || step.group, step.fold, i === 0)).join('')}</div>`;
    if (step.payment) html += _rgdPayment();
    if (step.legend) html += _rgdLegend(step.legend);
    html += '</div>';
    const main = _rgd.el.querySelector('#rgd-main');
    main.innerHTML = html;
    main.scrollTop = 0;
  }

  function _rgdRenderAside() {
    const a = GUIDES[_rgd.tab].steps[_rgd.step].aside;
    const box = _rgd.el.querySelector('#rgd-aside');
    if (!a) { box.innerHTML = ''; return; }
    box.innerHTML = `<div class="rgd-aside-inner">
      <div class="rgd-aside-icon"><i class="fa ${a.icon}"></i></div>
      <h3 class="rgd-aside-title">${_rgdEsc(a.title)}</h3>
      <p class="rgd-aside-lead">${_rgdEsc(a.lead)}</p>
      <ul class="rgd-aside-points">${(a.points || []).map(p => `<li><i class="fa ${p.icon}"></i><div><b>${_rgdEsc(p.b)}</b><span>${_rgdEsc(p.s)}</span></div></li>`).join('')}</ul>
      ${a.tip ? `<div class="rgd-aside-tip"><i class="fa fa-lightbulb"></i><span>${_rgdEsc(a.tip)}</span></div>` : ''}
    </div>`;
  }

  function _rgdRenderFooter() {
    const n = GUIDES[_rgd.tab].steps.length;
    const last = _rgd.step >= n - 1;
    _rgd.el.querySelector('#rgd-back').style.visibility = _rgd.step > 0 ? 'visible' : 'hidden';
    _rgd.el.querySelector('#rgd-count').textContent = `Step ${_rgd.step + 1} of ${n}`;
    _rgd.el.querySelector('#rgd-next').innerHTML = last ? '<i class="fa fa-check"></i> Got it' : 'Next <i class="fa fa-arrow-right"></i>';
  }

  function _rgdGo(i, dir) {
    const n = GUIDES[_rgd.tab].steps.length;
    if (i < 0 || i >= n) return;
    const d = dir || (i < _rgd.step ? 'back' : 'next');
    _rgd.step = i;
    _rgdRenderSteps();
    _rgdRenderMain(d);
    _rgdRenderAside();
    _rgdRenderFooter();
  }

  // ── Open / close / zoom (smooth, macOS-like) ───────────────────────────────
  function _rgdReduce() {
    return !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
  }

  // The round ? button on the tab bar of this guide's tab, if it is on screen.
  function _rgdLauncher(tab) {
    const b = document.querySelector('.rgd-launch[data-rgd-tab="' + tab + '"]');
    if (!b) return null;
    const r = b.getBoundingClientRect();
    return (r.width && r.height) ? b : null;
  }

  // Transform that shrinks the window onto a button (genie-style target).
  function _rgdToward(card, btn) {
    const c = card.getBoundingClientRect(), r = btn.getBoundingClientRect();
    const dx = (r.left + r.width / 2) - (c.left + c.width / 2);
    const dy = (r.top + r.height / 2) - (c.top + c.height / 2);
    const sc = Math.max(r.width / c.width, 0.03);
    return 'translate(' + dx + 'px,' + dy + 'px) scale(' + sc + ')';
  }

  function _rgdStopAnims() {
    if (!_rgd.el) return;
    [_rgd.el, _rgd.el.querySelector('.rgd-card')].forEach(n => n.getAnimations().forEach(a => a.cancel()));
  }

  function _rgdToggleZoom() {
    const el = _rgd.el; if (!el) return;
    const on = !el.classList.contains('rgd-zoomed');
    el.classList.toggle('rgd-zoomed', on);
    const b = el.querySelector('#rgd-zoom');
    b.title = on ? 'Exit full screen' : 'Full screen';
    b.querySelector('i').className = 'fa ' + (on ? 'fa-compress' : 'fa-expand');
  }

  // opts.fromEl: the button that opened it, so the window grows out of it.
  function rstGuideOpen(tab, opts) {
    if (!GUIDES[tab]) return;
    const el = _rgdBuild();
    const card = el.querySelector('.rgd-card');
    _rgdStopAnims();
    _rgd.tab = tab;
    _rgd.open = true;
    el.querySelector('#rgd-brand-text').textContent = GUIDES[tab].title;
    el.querySelector('#rgd-brand-icon').className = 'fa ' + GUIDES[tab].brandIcon;
    el.style.display = 'flex';
    try {
      sessionStorage.setItem(_rgdSessionKey(tab), '1');
      // Saved now, not on close, so a refresh or restart does not show it again
      if (!localStorage.getItem(_rgdKey(tab))) localStorage.setItem(_rgdKey(tab), 'seen');
    } catch (_) {}
    _rgdGo(0, 'next');
    _rgdHideTip();
    if (!_rgdReduce()) {
      const from = opts && opts.fromEl && opts.fromEl.getBoundingClientRect().width ? opts.fromEl : null;
      el.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 260, easing: 'ease-out' });
      if (from) {
        card.animate([
          { transform: _rgdToward(card, from), opacity: 0.3, borderRadius: '40px' },
          { transform: 'none', opacity: 1, borderRadius: '14px' },
        ], { duration: 440, easing: 'cubic-bezier(.2,.9,.25,1.04)' });
      } else {
        card.animate([
          { transform: 'scale(.94) translateY(12px)', opacity: 0 },
          { transform: 'none', opacity: 1 },
        ], { duration: 360, easing: 'cubic-bezier(.2,.9,.3,1.08)' });
      }
    }
    setTimeout(() => el.querySelector('#rgd-next')?.focus({ preventScroll: true }), 60);
  }

  // how: 'later' (show again next time the app opens), 'never' (also X, Esc,
  // click outside), 'seen' (finished)
  // The window shrinks into the ? button on the tab bar, then the button
  // glows and takes focus so the user sees where to open it again.
  function _rgdClose(how) {
    if (!_rgd.open) return;
    _rgd.open = false;
    try {
      if (how === 'never') localStorage.setItem(_rgdKey(_rgd.tab), 'never');
      else if (how === 'seen') localStorage.setItem(_rgdKey(_rgd.tab), 'seen');
      else localStorage.removeItem(_rgdKey(_rgd.tab));
    } catch (_) {}
    const el = _rgd.el, card = el.querySelector('.rgd-card');
    const launcher = _rgdLauncher(_rgd.tab);
    const done = () => {
      if (_rgd.open) return;
      el.style.display = 'none';
      _rgdStopAnims();
      if (launcher) _rgdHighlight(launcher);
    };
    if (_rgdReduce()) { done(); return; }
    el.style.pointerEvents = 'none';
    const dur = launcher ? 460 : 200;
    el.animate([{ opacity: 1 }, { opacity: 0 }], { duration: dur, easing: 'ease-in', fill: 'forwards' });
    const a = card.animate([
      { transform: 'none', opacity: 1, borderRadius: '14px' },
      launcher
        ? { transform: _rgdToward(card, launcher), opacity: 0.15, borderRadius: '60px' }
        : { transform: 'scale(.96)', opacity: 0 },
    ], { duration: dur, easing: 'cubic-bezier(.5,0,.25,1)', fill: 'forwards' });
    // Safety net: finish even if the animation never reports back
    let finished = false;
    const finish = () => { if (finished) return; finished = true; el.style.pointerEvents = ''; done(); };
    a.onfinish = finish;
    setTimeout(finish, dur + 120);
  }

  // Glow + focus the ? button, with a small note next to it.
  let _rgdTipEl = null, _rgdTipTimer = null;
  function _rgdHideTip() {
    clearTimeout(_rgdTipTimer);
    if (_rgdTipEl) { const t = _rgdTipEl; _rgdTipEl = null; t.classList.remove('show'); setTimeout(() => t.remove(), 220); }
  }
  function _rgdHighlight(btn) {
    btn.classList.remove('rgd-pulse'); void btn.offsetWidth; btn.classList.add('rgd-pulse');
    setTimeout(() => btn.classList.remove('rgd-pulse'), 2600);
    try { btn.focus({ preventScroll: true }); } catch (_) {}
    _rgdHideTip();
    const r = btn.getBoundingClientRect();
    const tip = document.createElement('div');
    tip.className = 'rgd-launch-tip';
    tip.innerHTML = '<i class="fa fa-circle-question"></i> Open the guide here any time';
    document.body.appendChild(tip);
    tip.style.top = (r.bottom + 10) + 'px';
    tip.style.left = Math.max(8, r.right - tip.offsetWidth) + 'px';
    requestAnimationFrame(() => tip.classList.add('show'));
    _rgdTipEl = tip;
    _rgdTipTimer = setTimeout(_rgdHideTip, 3800);
  }

  // Called by activateTab: opens once, unless it was shown before. After
  // Remind me later it waits for the next time the app is opened. Waits if another full-screen window is open.
  function rstGuideMaybeOpen(tab) {
    if (!GUIDES[tab] || _rgd.open) return;
    try {
      if (localStorage.getItem(_rgdKey(tab))) return;
      if (sessionStorage.getItem(_rgdSessionKey(tab))) return;
    } catch (_) { return; }
    const look = (tries = 0) => {
      if (_rgd.open) return;
      // Stay on the tab the user is still on
      const active = document.querySelector('.ribbon-tab.active');
      if (!active || active.dataset.tab !== tab) return;
      // Right after sign-in the plan and permissions are still loading, and the guide follows them
      const shell = document.getElementById('app-shell');
      if (shell?.classList.contains('features-loading')) { if (tries < 60) setTimeout(() => look(tries + 1), 1000); return; }
      if (shell?.classList.contains('cashier-mode')) return;
      // Home is open at sign-in: let the setup wizard and the plan picker come first
      if (tab === 'home' && !settled) { settled = true; setTimeout(() => look(tries), 2500); return; }
      // Do not cover the Setup wizard or the sign-in screen
      const bwz = document.getElementById('bwz-overlay');
      if (bwz && bwz.style.display !== 'none') return;
      // Do not cover a window that is open already, such as Walk-in or Add New Sale
      if (!['restaurant', 'rst-pos'].includes(tab) && [...document.querySelectorAll('.modal-overlay, .mac-overlay, .psw-overlay')].some(m => m.offsetWidth)) return;
      rstGuideOpen(tab);
    };
    let settled = false;
    setTimeout(look, 450);
  }

  // Guide buttons: ribbon Guide + the round ? on each tab bar (delegated, so
  // they survive ribbon and tab bar rebuilds). Open from the tab bar button.
  document.addEventListener('click', e => {
    const launch = e.target.closest('.rgd-launch');
    if (launch) { rstGuideOpen(launch.dataset.rgdTab, { fromEl: launch }); return; }
    const tab = e.target.closest('#rb-rst-guide') ? 'restaurant' : e.target.closest('#rb-rst-pos-guide') ? 'rst-pos' : e.target.closest('#rb-hotel-guide') ? 'hotel' : e.target.closest('[data-rgd-open]')?.dataset.rgdOpen;
    if (tab) rstGuideOpen(tab, { fromEl: _rgdLauncher(tab) });
  });

  window.rstGuideOpen = rstGuideOpen;
  window.rstGuideMaybeOpen = rstGuideMaybeOpen;
})();
