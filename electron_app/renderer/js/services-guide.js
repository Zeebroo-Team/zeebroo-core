/* ══════════════════════════════════════════════════════════════════════════
   Services guide - the text and the example pictures of the Services tab guide.
   The window is js/restaurant-guide.js, the shared parts are js/guide-parts.js. Load after guide-parts.js
   and before restaurant-guide.js. The pictures use the HTML classes of the real Services pages (app.js,
   js/jobs.js). When the HTML or a text of a Services page changes, change it here too.
   ══════════════════════════════════════════════════════════════════════════ */
(() => {
  'use strict';
  const { add, money, day, hasButton, hasTab, num, block, screen, parts, path, chips, sum } = window.GuideParts;

  const tab = view => hasTab(`#panel-services [data-svc="${view}"]`);
  const GROUPS = [
    ['services', 'fa-screwdriver-wrench', 'Services', [['requests', 'fa-clipboard-list', 'Requests'], ['catalog', 'fa-screwdriver-wrench', 'Catalog'], ['categories', 'fa-tags', 'Categories']]],
    ['jobs', 'fa-toolbox', 'Repair Jobs', [['jobs', 'fa-toolbox', 'Jobs'], ['job-templates', 'fa-clone', 'Job Types'], ['job-statuses', 'fa-list-ol', 'Job Statuses']]],
  ];
  const services = () => tab('requests') || tab('catalog');
  const jobs = () => tab('jobs') || tab('job-templates');

  // Statuses every new business gets (JobOrderService)
  const STATUS = { received: ['#64748b', 'Received'], repair: ['#3b82f6', 'In Repair'], parts: ['#8b5cf6', 'Waiting for Parts'], done: ['#10b981', 'Completed'], out: ['#0f766e', 'Delivered'], cancelled: ['#94a3b8', 'Cancelled'] };
  const pill = key => `<span class="job-pill" style="--c:${STATUS[key][0]}">${STATUS[key][1]}</span>`;
  const right = 'style="text-align:right"';

  // ── 1. Welcome ────────────────────────────────────────────────────────────
  const which = () => (services() && jobs() ? block('Service or repair job?', '', chips([
    ['fa-clipboard-list', 'Service request', 'You do work for the customer, such as cleaning or an AC visit.'],
    ['fa-toolbox', 'Repair job', 'The customer leaves an item with you, such as a phone. They collect it later.'],
  ])) : '');
  const tabsScreen = () => block('The parts of the screen', '', screen(`<div class="fin-subnav svc-subnav">${GROUPS.map(([key, icon, name, tabs]) => {
    const on = tabs.filter(([view]) => tab(view));
    return on.length ? `<div class="svc-subnav-group svc-subnav-group--${key}"><span class="svc-subnav-label"><i class="fa ${icon}"></i>${name}</span>${on.map(([, i, text]) => `<button type="button" class="fin-subnav-btn"><i class="fa ${i}"></i> ${text}</button>`).join('')}</div>${num(key === 'services' || !services() ? 1 : 2)}` : '';
  }).join('')}</div>`) + parts([
    ...(services() ? [['Services', 'What you do for customers, and who asked for it.']] : []),
    ...(jobs() ? [['Repair Jobs', 'Items that customers left with you.']] : []),
  ]));

  // ── 2. Catalog: loadSvcCatalog() ──────────────────────────────────────────
  const catalog = () => {
    const line = (color, name, text, cat, time, price) => `<tr class="inv-row"><td><div class="svc-list-avatar" style="--itm-c:${color}">${name[0]}</div></td><td><div style="font-weight:500;font-size:13px">${name}</div></td><td class="svc-list-desc"><span style="color:var(--text-muted);font-size:12px">${text}</span></td>
        <td><span class="svc-itm-dur">${cat}</span></td><td style="font-size:12px;color:var(--text-muted)">${time}</td><td style="text-align:right;font-weight:600;font-size:13px">${money(price)}</td><td style="text-align:center"><span class="svc-cat-badge svc-cat-badge--active"><i class="fa fa-circle" style="font-size:6px"></i> Active</span></td></tr>`;
    return block('Your services', 'Click a service to see its employees and products.', screen(`<table class="inv-table"><thead><tr><th style="width:40px"></th><th>Service Name</th><th>Description</th><th>Categories</th><th>Duration</th><th ${right}>Price</th><th style="text-align:center">Status</th></tr></thead><tbody>
        ${line('#0284c7', 'AC service', 'Clean and check one AC', 'Home visits', '1h 30m', 5000)}${line('#7c3aed', 'Hair cut', 'Wash and cut', 'Salon', '45m', 1500)}</tbody></table>`)
      + chips([['fa-users', 'Employees', 'Who can do this service.'], ['fa-boxes-stacked', 'Products', 'What you use for it.'], ['fa-clock', 'Duration', 'How long it takes.']]));
  };

  // ── 3. Requests: _svcRenderRequestRows() ──────────────────────────────────
  const requests = () => {
    const badge = (color, text) => `<span class="svc-status-badge" style="background:${color}18;color:${color};border:1px solid ${color}35">${text}</span>`;
    const button = (cls, icon, text) => `<button type="button" class="svc-action-btn svc-action-${cls}"><i class="fa ${icon}"></i> ${text}</button>`;
    const line = (no, title, service, name, state, when, price, acts) => `<tr class="inv-row"><td><span class="svc-req-num">${no}</span></td><td><div class="svc-req-title">${title}</div><div class="svc-req-sub"><i class="fa fa-screwdriver-wrench" style="margin-right:3px;opacity:.6"></i>${service}</div></td><td>${name}</td><td>${state}</td><td style="font-size:12px;white-space:nowrap">${when}</td><td ${right}><strong>${money(price)}</strong></td><td><div style="display:flex;gap:5px;justify-content:center">${acts}</div></td></tr>`;
    return block('What customers asked for', 'Click the next button in the row when the work moves on.', screen(`<table class="inv-table"><thead><tr><th>Request #</th><th>Service / Title</th><th>Customer</th><th>Status</th><th>Scheduled</th><th ${right}>Amount</th><th style="text-align:center">Actions</th></tr></thead><tbody>
        ${line('SR-0012', 'AC service at home', 'AC service', 'Nimal Perera', badge('#f59e0b', 'Pending'), day(1), 5000, button('progress', 'fa-rotate', 'Start') + button('cancel', 'fa-ban', 'Cancel'))}
        ${line('SR-0011', 'AC for the office', 'AC service', 'ABC Stores', badge('#3b82f6', 'In Progress'), day(0), 15000, button('complete', 'fa-circle-check', 'Complete') + button('cancel', 'fa-ban', 'Cancel'))}
        ${line('SR-0010', 'Hair cut', 'Hair cut', 'Walk-in', badge('#22c55e', 'Completed'), day(-1), 1500, '-')}</tbody></table>`));
  };

  // ── 4. Repair jobs: renderSvcJobs(), renderDetail() in js/jobs.js ─────────
  const jobList = () => {
    const chip = (text, n, on, color) => `<button type="button" class="job-chip${on ? ' active' : ''}">${color ? `<span class="job-dot" style="background:${color}"></span>` : ''}${text}<span class="job-chip-n">${n}</span></button>`;
    const line = (no, name, phone, title, type, status, promised, advance, price, collect) => `<tr class="job-row"><td><span class="job-no">${no}</span></td><td><strong>${name}</strong><div class="job-sub">${phone}</div></td><td>${title}<div class="job-sub">${type}</div></td><td>${pill(status)}</td><td>${day(promised)}</td><td class="num">${advance ? money(advance) : '-'}</td><td class="num">${price ? money(price) : '-'}</td>
        <td><div class="tgd-acts" style="justify-content:center">${collect ? '<button type="button" class="cat-action-btn job-collect"><i class="fa fa-cart-plus"></i></button>' : ''}<button type="button" class="cat-action-btn"><i class="fa fa-eye"></i> View</button></div></td></tr>`;
    return block('Items in your shop', `Click a job to open it. The ${'<i class="fa fa-cart-plus"></i>'} button takes it to the POS for payment.`, screen(`<div class="job-chipbar">${chip('<i class="fa fa-circle-check"></i> Ready to collect', 1)}${chip('Open', 3, true)}${chip('All', 48)}${chip('In Repair', 1, false, '#3b82f6')}${chip('Waiting for Parts', 1, false, '#8b5cf6')}</div>
        <div class="tgd-pad"><table class="po-table job-table"><thead><tr><th>Job #</th><th>Customer</th><th>Job</th><th>Status</th><th>Promised</th><th class="num">Advance</th><th class="num">Price</th><th style="text-align:center">Actions</th></tr></thead><tbody>
        ${line('JOB-00048', 'Nimal Perera', '0771234567', 'Dell laptop - no power', 'Laptop Repair', 'repair', 2, 2000, 8000)}${line('JOB-00047', 'Kamala Silva', '0712345678', 'Samsung A15 - broken screen', 'Phone Repair', 'parts', 4, 5000, 0)}${line('JOB-00045', 'ABC Stores', '0112345678', 'Printer - paper jam', 'Printer Repair', 'done', 0, 0, 3500, true)}</tbody></table></div>`));
  };
  const inOneJob = () => block('What is inside one job', '', chips([
    ['fa-circle-info', 'Details', 'The customer, the item and the problem.'], ['fa-list-check', 'Progress', 'Every step and note, with the time.'], ['fa-file-invoice-dollar', 'Billing', 'The work, parts from stock and advances.'], ['fa-calendar-check', 'Date and notes', 'The promised date, the warranty and notes for your shop.'],
  ]));
  const bill = () => block('What the customer pays at the end', 'The advance is taken off by itself.', sum('', [['Repair work', money(5000)], ['New battery from stock', money(3000)], ['Advance already paid', `- ${money(2000)}`], ['Balance to pay', money(6000)]]));

  // ── 5. Job types and statuses: renderTemplates(), renderStatuses() ────────
  const jobTypes = () => block('Job types', 'A job type fills in the form for you when a customer comes.', screen(`<div class="tgd-pad"><table class="po-table job-table"><thead><tr><th>Name</th><th>Details asked</th><th>Estimate</th><th>Advance</th><th class="num">Price</th></tr></thead><tbody>
      <tr><td><strong>Laptop Repair</strong></td><td>4 fields<div class="job-sub">Brand, Model, Password…</div></td><td>${money(5000)} - ${money(10000)}</td><td>${money(2000)}</td><td class="num">-</td></tr>
      <tr><td><strong>Phone Screen</strong></td><td>2 fields<div class="job-sub">Model, IMEI</div></td><td>${money(12000)}</td><td>50% of estimate</td><td class="num">${money(12000)}</td></tr></tbody></table></div>`));
  const statuses = () => {
    const flag = (cls, text) => `<span class="job-flag ${cls}">${text}</span>`;
    const line = (n, key, flags) => `<tr><td><div class="jobst-order"><span class="jobst-step">${n}</span></div></td><td>${pill(key)}</td><td>${flags}</td></tr>`;
    return block('Job statuses', 'The steps of a repair. You can change the names, colours and order.', screen(`<div class="tgd-pad"><table class="po-table job-table"><thead><tr><th style="width:60px">Step</th><th>Status</th><th>What it does</th></tr></thead><tbody>
        ${line(1, 'received', flag('start', 'New jobs start here'))}${line(2, 'repair', flag('', 'In progress'))}${line(3, 'done', flag('ready', 'Ready to collect at POS'))}${line(4, 'out', flag('closed', 'Closed'))}</tbody></table></div>`)
      + chips([['fa-flag', 'New jobs start here', 'The first step of every job.'], ['fa-cash-register', 'Ready to collect', 'Only these jobs can go to the POS for payment.'], ['fa-circle-check', 'Closed', 'The job is finished and leaves the open list.']]));
  };

  // ── Steps ─────────────────────────────────────────────────────────────────
  const steps = () => [
    {
      label: 'Welcome', icon: 'fa-screwdriver-wrench', title: 'Welcome to Services',
      lead: 'Work you do for customers, and items you repair. This is only a guide - nothing here changes your data.',
      mock: () => which() + tabsScreen(),
      aside: {
        icon: 'fa-book-open', title: 'How to use this guide', lead: 'Each step is about one part of Services. Click a step at the top to jump to it.',
        points: [
          { icon: 'fa-image', b: 'Pictures', s: 'They show an example. You cannot click them.' },
          { icon: 'fa-hand-pointer', b: 'Buttons', s: 'Click a button name in the guide to see how to use it.' },
          { icon: 'fa-user-shield', b: 'Your access', s: 'You only see the parts you can open.' },
        ],
        tip: 'Open this guide again any time with the round ? button on the right of the tabs, or Guide in the ribbon.',
      },
    },
    {
      show: tab('catalog'), label: 'Catalog', icon: 'fa-screwdriver-wrench', group: 'Services', title: 'Add the services you sell',
      lead: 'Add each service once, with its price and time.',
      mock: catalog,
      items: [
        { id: 'rb-svc-new-item', show: hasButton('rb-svc-new-item'), icon: 'fa-plus', name: 'New Service', what: 'Add a service, such as AC cleaning.',
          how: ['Click New Service. Enter a name.', 'Open Pricing and enter the price.', 'Open Assignments and choose who does it.', 'Save.'], next: 'You can choose it in a request and sell it at the POS.' },
        { id: 'rb-svc-catalog', icon: 'fa-pen', name: 'Change a service', what: 'A new price, picture or name.',
          how: ['Click Catalog, then click the service.', 'Click Edit and change it.', 'Save.'], next: 'New sales use the new price.' },
        { id: 'rb-svc-categories', show: tab('categories'), icon: 'fa-tags', name: 'Categories', what: 'Groups, such as Salon or Home visits.',
          how: ['Click Categories.', 'Add a category and give it a name.', 'Choose it when you add a service.'], next: 'Services are easier to find.' },
      ],
      aside: {
        icon: 'fa-lightbulb', title: 'Good to know', lead: 'Answers to common questions.',
        points: [
          { icon: 'fa-list-check', b: 'Ask for more details', s: 'In Custom Requirement you choose what to ask the customer.' },
          { icon: 'fa-power-off', b: 'Not selling it now?', s: 'Make it inactive. You do not have to delete it.' },
          { icon: 'fa-image', b: 'Picture', s: 'Add one in Media. The service is easier to find.' },
        ],
        tip: 'Start with the three services you sell most.',
      },
    },
    {
      show: tab('requests'), label: 'Requests', icon: 'fa-clipboard-list', group: 'Service Requests', title: 'Follow what customers ask for',
      lead: 'Every request has a status, so nothing is forgotten.',
      mock: () => block('From start to end', '', path([['fa-plus', 'New Request'], ['fa-clock', 'Pending'], ['fa-rotate', 'Start'], ['fa-circle-check', 'Complete']])) + requests(),
      items: [
        { id: 'rb-svc-new-req', show: hasButton('rb-svc-new-req'), icon: 'fa-plus', name: 'New Request', what: 'A customer asks for a service.',
          how: ['Click New Request. Enter a short title.', 'Choose the service and the customer.', 'Choose the day and time, and check the amount.', 'Click Create Request.'], next: 'It is in the list as Pending.' },
        { icon: 'fa-rotate', name: 'Start and Complete', what: 'Show that the work moves on.',
          how: ['Click Start when you begin.', 'Click Start Now in the window.', 'Click Complete when the work is done.'], next: 'Everyone sees the new status.' },
        { id: 'rb-svc-req-pending', show: hasButton('rb-svc-req-pending'), icon: 'fa-clock', name: 'Pending', what: 'Only the requests nobody started.',
          how: ['Click Pending in the ribbon.', 'Start the oldest one first.'], next: 'Click All to see every request again.' },
      ],
      aside: {
        icon: 'fa-lightbulb', title: 'Good to know', lead: 'Answers to common questions.',
        points: [
          { icon: 'fa-user', b: 'Walk-in', s: 'You did not choose a customer. This is fine for quick work.' },
          { icon: 'fa-lock', b: 'Fixed price', s: 'You cannot change the amount of this service in a request.' },
          { icon: 'fa-cloud-arrow-up', b: 'Not uploaded', s: 'It is saved on this PC. It uploads when the internet is back.' },
        ],
        tip: 'Look at Pending every morning.',
      },
    },
    {
      show: tab('jobs'), label: 'Repair jobs', icon: 'fa-toolbox', group: 'Repair Jobs', title: 'Take in, repair and give back',
      lead: 'Know where every item is, and what the customer still has to pay.',
      mock: () => block('From start to end', '', path([['fa-plus', 'New Job'], ['fa-print', 'Print ticket'], ['fa-screwdriver-wrench', 'Repair'], ['fa-circle-check', 'Completed'], ['fa-cart-plus', 'Collect at POS']])) + jobList() + inOneJob() + bill(),
      items: [
        { id: 'rb-svc-new-job', show: hasButton('rb-svc-new-job'), icon: 'fa-plus', name: 'New Job', what: 'A customer leaves an item with you.',
          how: ['Click New Job. Choose the job type and enter the item.', 'Choose the customer, or add a new one.', 'Write the problem and the condition of the item.', 'Enter the estimate and the advance, then click Create Job.'], next: 'The app prints one ticket for the customer and one for your shop.' },
        { id: 'rb-svc-jobs', icon: 'fa-list-check', name: 'Move to the next step', what: 'Show what happens with the item.',
          how: ['Click Job Orders, then click the job.', 'Under Progress click the next step.', 'Write a note if you want, then click Move to.'], next: 'The step and the time are saved in the job.' },
        { icon: 'fa-file-invoice-dollar', name: 'Billing', what: 'What the customer has to pay.',
          how: ['Open the job and go to Billing.', 'Add the work, and the parts from stock.', 'Click Save changes.'], next: 'The app shows the balance without the advance.' },
        { icon: 'fa-cart-plus', name: 'Collect at POS', what: 'The customer comes to take the item.',
          how: ['Move the job to Completed.', 'Click Collect at POS.', 'Take the money at the POS as in every sale.'], next: 'The job is Delivered and the warranty starts.' },
      ],
      aside: {
        icon: 'fa-lightbulb', title: 'Good to know', lead: 'Answers to common questions.',
        points: [
          { icon: 'fa-money-bill', b: 'Advance', s: 'Money the customer pays before the repair. You can give it back with Refund.' },
          { icon: 'fa-box', b: 'Parts', s: 'Parts you add come out of your stock. Remove one and it goes back.' },
          { icon: 'fa-ban', b: 'Cancel job', s: 'The app asks if you want to give the advance back.' },
        ],
        tip: 'Write scratches and cracks in Remark when you take the item. It stops arguments later.',
      },
    },
    {
      show: tab('job-templates') || tab('job-statuses'), label: 'Job types and statuses', icon: 'fa-clone', group: 'Repair Jobs', title: 'Set up your repair shop',
      lead: 'Do this once. Then a new job takes less than a minute.',
      mock: () => (tab('job-templates') ? jobTypes() : '') + (tab('job-statuses') ? statuses() : ''),
      items: [
        { id: 'rb-svc-job-templates', show: tab('job-templates'), icon: 'fa-clone', name: 'Job Types', what: 'Kinds of repair, such as Laptop Repair.',
          how: ['Click Job Types and add a new one.', 'Enter a name, the estimate and the advance.', 'Under Details asked, add what you need to know, such as the model.', 'Click Create Job Type.'], next: 'Staff can choose it in New Job.' },
        { id: 'rb-svc-job-statuses', show: tab('job-statuses'), icon: 'fa-list-ol', name: 'Job Statuses', what: 'The steps of a repair.',
          how: ['Click Job Statuses.', 'Click Edit to change a name or colour.', 'Use the small arrows to change the order.'], next: 'Every job shows the new steps.' },
        { id: 'rb-svc-refresh', show: hasButton('rb-svc-refresh'), icon: 'fa-rotate', group: 'Actions', name: 'Refresh', what: 'Loads the page again.',
          how: ['Click Refresh when another person changed something.'], next: 'You see the newest list.' },
      ],
      aside: {
        icon: 'fa-lightbulb', title: 'Good to know', lead: 'You already have a good start.',
        points: [
          { icon: 'fa-list-ol', b: 'Ready to use', s: 'The app comes with 8 statuses. Change them only if you need to.' },
          { icon: 'fa-power-off', b: 'Cannot delete?', s: 'Jobs use that status. Turn it off instead.' },
          { icon: 'fa-shield-halved', b: 'Warranty', s: 'Enter the days in the job type. Every new job gets them.' },
        ],
        tip: 'You are ready! Need this again? Click the round ? button on the right of the Services tabs.',
      },
    },
  ];

  add('services', { title: 'Services Guide', brandIcon: 'fa-screwdriver-wrench', steps });
})();
