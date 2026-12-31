/* ══════════════════════════════════════════════════════════════════════════
   CRM guide - the text and the example pictures of the CRM tab guide.
   The window is js/restaurant-guide.js, the shared parts are js/guide-parts.js. Load after guide-parts.js
   and before restaurant-guide.js. The pictures use the HTML classes of the real CRM pages (app.js,
   index.html). When the HTML or a text of a CRM page changes, change it here too.
   ══════════════════════════════════════════════════════════════════════════ */
(() => {
  'use strict';
  const { add, money, day, hasButton, hasTab, num, block, screen, parts, path, chips, sum } = window.GuideParts;

  // The CRM permissions hide buttons with css (crm-deny-... on body), so the real display counts too.
  const shown = el => !!el && getComputedStyle(el).display !== 'none';
  const can = id => { const b = document.getElementById(id); return hasButton(id) && shown(b) && shown(b.closest('.ribbon-group')); };
  const tab = view => hasTab(`#panel-crm [data-crmsub="${view}"]`) && shown(document.querySelector(`#panel-crm [data-crmsub="${view}"]`));
  // The ribbon groups Tasks and Forms are hidden for now (index.html), so forms count as the tab inside a relation.
  const formsTab = () => can('rb-crm-pipeline') && shown(document.querySelector('#panel-crm [data-crmdtab="forms"]'));
  const quotes = () => can('rb-crm-pipeline') || can('rb-crm-approvals');
  const crm = html => screen(`<div class="tgd-pad tgd-crm">${html}</div>`);

  // ── 1. Welcome ────────────────────────────────────────────────────────────
  const words = () => block('Three words to know', '', chips([
    ['fa-user', 'Lead', 'A person who may buy from you.'], ['fa-handshake', 'Relation', 'One group of leads, such as Website enquiries.'], ['fa-bars-progress', 'Stage', 'How far a lead is, such as New or Quotation sent.'],
  ]));
  const flow = () => block('From start to end', 'This is what happens with every lead.', path([['fa-user-plus', 'New lead'], ['fa-phone', 'Call them'], ['fa-file-invoice', 'Send a quotation'], ['fa-trophy', 'Won']]));
  const tabsScreen = () => block('The parts of the screen', '', screen(`<div class="fin-subnav">${[['overview', 'fa-house', 'Overview'], ['relation', 'fa-handshake', 'Relation'], ['dashboard', 'fa-chart-line', 'Dashboard']]
    .filter(([view]) => tab(view)).map(([, icon, text], i) => `<button type="button" class="fin-subnav-btn${i ? '' : ' active'}"><i class="fa ${icon}"></i> ${text}</button>${num(i + 1)}`).join('')}</div>`)
    + parts([['overview', 'Overview', 'A short look at everything.'], ['relation', 'Relation', 'Your groups of leads. Open one to work with it.'], ['dashboard', 'Dashboard', 'How much you sold and who sold it.']]
      .filter(([view]) => tab(view)).map(([, title, text]) => [title, text])));

  // ── 2. Pipeline: the board of a relation ──────────────────────────────────
  const board = () => {
    const card = (letters, color, name, company, value, tags, when, late) => `<div class="crm-card${late ? ' crm-card--overdue' : ''}"><div class="crm-card-top"><span class="crm-card-avatar" style="--av:${color}">${letters}</span><div class="crm-card-id"><div class="crm-card-name">${name}</div><div class="crm-card-company">${company}</div></div><span class="crm-card-value">${money(value)}</span></div>
        <div class="crm-card-tags">${tags}</div><div class="crm-card-footer"><span class="crm-card-meta"><span class="crm-card-date"><i class="fa fa-calendar"></i> ${when}</span></span></div></div>`;
    const col = (color, name, total, cards, cls = '') => `<div class="crm-col ${cls}" style="--stage:${color}"><div class="crm-col-head"><div class="crm-col-title"><span class="crm-col-swatch"></span><span class="crm-col-name">${name}</span><span class="crm-col-count">${cards.length}</span></div><div class="crm-col-total">${money(total)}</div></div><div class="crm-col-body">${cards.join('')}</div></div>`;
    const src = (color, icon, text) => `<span class="crm-src" style="--src:${color}"><i class="fa ${icon}"></i><span class="crm-src-label">${text}</span></span>`;
    return block('Your leads on a board', 'Every column is a stage. Drag a card to the next column when the lead moves on.', screen(`<div class="crm-board">
        ${col('#3b82f6', 'New', 170000, [card('NP', '#2563eb', 'Nimal Perera', 'ABC Stores', 120000, src('#2563eb', 'fa-globe', 'Website'), day(0)), card('KS', '#0d9488', 'Kamala Silva', 'Silva Bakery', 50000, src('#64748b', 'fa-phone', 'Phone call'), day(-1))])}
        ${col('#f59e0b', 'Quotation sent', 85000, [card('RF', '#7c3aed', 'Ruwan Fernando', 'City Hotel', 85000, '<span class="crm-fu-badge crm-fu-badge--overdue"><i class="fa fa-bell"></i> Overdue</span>', day(-6), true)])}
        ${col('#10b981', 'Won', 200000, [card('SJ', '#059669', 'Sahan Jay', 'Jay Motors', 200000, src('#2563eb', 'fa-globe', 'Website'), day(-9))], 'crm-col--won')}</div>`)
      + chips([['fa-coins', 'Money in a column', 'What all leads in this stage are worth.'], ['fa-bell tgd-warn', 'Red card', 'You are late to call this person.'], ['fa-list', 'Board or List', 'Choose how you want to see the leads.']]));
  };
  const oneLead = () => block('What is inside one lead', 'Click a card to open it.', chips([
    ['fa-clock-rotate-left', 'Timeline', 'Everything that happened, with the date.'], ['fa-phone', 'Follow-ups', 'When to call again.'], ['fa-file-invoice', 'Quotations', 'The prices you sent.'], ['fa-paperclip', 'Files', 'Photos and documents.'],
  ]));

  // ── 3. Follow-ups and tasks ───────────────────────────────────────────────
  const followUps = () => {
    const line = (state, icon, name, relation, phone, when, note) => `<div class="crm-fu-row crm-fu-row--${state}"><span class="crm-fu-ico"><i class="fa ${icon}"></i></span><div class="crm-fu-main"><div class="crm-fu-lead-line"><span class="crm-fu-lead">${name}</span><span class="crm-fu-project">${relation}</span><span class="crm-fu-phone">${phone}</span></div>
        <div class="crm-fu-chips"><span class="crm-fu-chip crm-fu-chip--${state}"><i class="fa fa-calendar"></i> ${when}</span></div><div class="crm-fu-notes">${note}</div></div><div class="crm-fu-actions"><button type="button" class="po-btn-primary">Log</button></div></div>`;
    return block('People to call', 'Start with the red ones.', crm(`<div class="crm-fu-list">${line('overdue', 'fa-phone', 'Ruwan Fernando', 'Website enquiries', '0771234567', `${day(-1)} · Overdue`, 'Ask about the quotation')}${line('today', 'fa-phone', 'Nimal Perera', 'Website enquiries', '0712345678', `${day(0)} · Today`, 'Wants a price for 20 chairs')}${line('pending', 'fa-envelope', 'Kamala Silva', 'Shop visitors', '0112345678', day(3), 'Send the new price list')}</div>`));
  };
  const tasks = () => block('Follow-up or task?', '', chips([['fa-phone', 'Follow-up', 'Talk to a lead on a day.'], ['fa-list-check', 'Task', 'Any other work, such as sending a sample.']]));

  // ── 4. Marketing Inbox ────────────────────────────────────────────────────
  const inbox = () => {
    const person = (letters, name, sub, flag, on) => `<button type="button" class="crm-perms-user${on ? ' active' : ''}"><span class="crm-perms-avatar">${letters}</span><span class="crm-perms-user-info"><span class="crm-perms-user-name" style="display:block">${name}</span><span class="crm-perms-user-sub" style="display:block">${sub}</span></span>${flag}</button>`;
    const field = (label, value) => `<label>${label}<input type="text" class="po-field-input" value="${value}"></label>`;
    return block('Check a lead, then send it to the right team', '', crm(`<div class="tgd-inbox"><div>
          ${person('NP', 'Nimal Perera', '0712345678 · Website', '', true)}${person('KS', 'Kamala Silva', '0112345678 · Website', '<span class="crm-inbox-flag"><i class="fa fa-flag"></i></span>')}${person('SJ', 'Sahan Jay', '0759876543 · Import', '<span class="crm-inbox-ok"><i class="fa fa-check"></i></span>')}</div>
        <div class="tgd-stack"><div class="crm-inbox-grid">${field('Name', 'Nimal Perera')}${field('Phone', '0712345678')}</div><div class="crm-inbox-grid">${field('Department', 'Sales')}${field('Pipeline', 'Website enquiries')}</div>
          <div class="tgd-acts"><button type="button" class="po-btn-ghost"><i class="fa fa-check"></i> Mark verified</button><button type="button" class="po-btn-primary"><i class="fa fa-share"></i> Forward</button></div></div></div>`)
      + chips([['fa-flag tgd-warn', 'Flag', 'Something is not clear. Look at this lead.'], ['fa-check', 'Tick', 'Somebody checked the phone or email.'], ['fa-code-merge', 'Merge', 'The same person is in the list two times.']]));
  };

  // ── 5. Quotations: _crmApprovalCardHtml() ─────────────────────────────────
  const approval = () => {
    const party = (side, label, name, letters, dept) => `<div class="crm-appr-party crm-appr-party--${side}"><div class="crm-appr-avatar">${letters}</div><div class="crm-appr-party-body"><div class="crm-appr-label">${label}</div><div class="crm-appr-name">${name}</div><div class="crm-appr-dept"><i class="fa fa-sitemap"></i> ${dept}</div></div></div>`;
    const fig = (label, value, cls = '') => `<div class="crm-appr-fig ${cls}">${label}<b>${value}</b></div>`;
    return block('A quotation that waits for a yes', 'The head of the department sees this card.', screen(`<div class="tgd-pad"><div class="crm-appr-card"><div class="crm-appr-head"><i class="fa fa-file-invoice"></i><span class="crm-appr-num">QT-0021</span><span class="crm-appr-status">Pending approval</span><div class="crm-appr-lead"><strong>ABC Stores</strong><span class="crm-ws-muted">Website enquiries</span></div></div>
        <div class="crm-appr-route">${party('from', 'Sender', 'Sahan Jay', 'SJ', 'Sales')}<div class="crm-appr-arrow"><i class="fa fa-arrow-right-long"></i></div>${party('to', 'Approver', 'Dilani Costa', 'DC', 'Sales')}</div>
        <div class="crm-appr-foot">${fig('Items', 3)}${fig('Subtotal', money(120000))}${fig('Discount', '15%')}${fig('Total', money(102000), 'crm-appr-fig--total')}<div class="crm-appr-actions"><button type="button" class="po-btn-ghost"><i class="fa fa-up-right-from-square"></i> Review</button><button type="button" class="po-btn-primary"><i class="fa fa-circle-check"></i> Approve</button></div></div></div></div>`));
  };

  // ── 6. Forms: loadCrmForms() ──────────────────────────────────────────────
  const forms = () => {
    const line = (name, meta, pills) => `<div class="crm-fm-row"><span class="crm-fm-icon"><i class="fa fa-rectangle-list"></i></span><div class="crm-fm-info"><div class="crm-fm-name">${name}</div><div class="crm-fm-meta">${meta}</div></div><div class="crm-fm-status">${pills}</div>
        <div class="crm-fm-actions"><button type="button" class="crm-fm-btn"><i class="fa fa-link"></i></button><button type="button" class="crm-rd-btn"><i class="fa fa-pen"></i> Edit</button></div></div>`;
    return block('Your forms', 'A person fills in the form. You get a new lead.', screen(`<div class="tgd-crm"><div class="crm-fm-row crm-rd-th"><span></span><div>Form</div><div>Status</div><div class="crm-rd-num">Actions</div></div>
        ${line('Ask for a price', '4 fields <span>·</span> Lands in <b>New</b>', '<span class="crm-fm-pill crm-fm-pill--pub">Published</span>')}${line('Event sign up', '6 fields', '<span class="crm-fm-pill crm-fm-pill--draft">Draft</span>')}</div>`)
      + chips([['fa-globe', 'Published', 'People can open the form and send it.'], ['fa-pen-ruler', 'Draft', 'Only you see it.'], ['fa-link', 'Link', 'Copy it and send it to people.']]));
  };

  // ── 7. Reports ────────────────────────────────────────────────────────────
  const figures = () => {
    const tile = (icon, label, value) => `<div class="pm-stat-tile"><div class="pm-stat-tile-label"><i class="fa ${icon}"></i> ${label}</div><div class="pm-stat-tile-value">${value}</div></div>`;
    return block('The numbers on the dashboard', '', screen(`<div class="tgd-pad"><div class="pm-stats-row">${tile('fa-trophy', 'Revenue won', money(200000))}${tile('fa-hourglass-half', 'Open pipeline', money(255000))}${tile('fa-percent', 'Win rate', '50%')}${tile('fa-user-plus', 'New leads', 4)}</div></div>`)
      + chips([['fa-hourglass-half', 'Open pipeline', 'What all open leads are worth.'], ['fa-percent', 'Win rate', 'How many finished leads you won.']]));
  };
  const rate = () => block('How the win rate is counted', '', sum('', [['Leads you won', 5], ['Leads you lost', 5], ['Win rate', '50%']]));

  // ── Steps ─────────────────────────────────────────────────────────────────
  const steps = () => [
    {
      label: 'Welcome', icon: 'fa-handshake', title: 'Welcome to CRM',
      lead: 'Follow people who may buy from you, until they buy. This is only a guide - nothing here changes your data.',
      mock: () => words() + flow() + tabsScreen(),
      aside: {
        icon: 'fa-book-open', title: 'How to use this guide', lead: 'Each step is about one part of CRM. Click a step at the top to jump to it.',
        points: [
          { icon: 'fa-image', b: 'Pictures', s: 'They show an example. You cannot click them.' },
          { icon: 'fa-hand-pointer', b: 'Buttons', s: 'Click a button name in the guide to see how to use it.' },
          { icon: 'fa-user-shield', b: 'Your access', s: 'You only see the parts you can open.' },
        ],
        tip: 'Open this guide again any time with the round ? button on the right of the tabs, or Guide in the ribbon.',
      },
    },
    {
      show: can('rb-crm-pipeline'), label: 'Leads', icon: 'fa-bars-progress', group: 'Leads', title: 'Add leads and move them on',
      lead: 'One look at the board tells you where every lead is.',
      mock: () => board() + oneLead(),
      items: [
        { id: 'rb-crm-projects', show: can('rb-crm-projects'), icon: 'fa-handshake', group: 'Manage', name: 'Pipeline Projects', what: 'A new group of leads.',
          how: ['Click Pipeline Projects. The New Relation window opens.', 'Enter a name, such as Website enquiries.', 'Click Create Relation.'], next: 'It opens from the Relation tab.' },
        { id: 'rb-crm-new-lead', show: can('rb-crm-new-lead'), icon: 'fa-user-plus', name: 'New Lead', what: 'A person asks about your products.',
          how: ['Open a relation first.', 'Click New Lead.', 'Enter the name, the phone number and what they want.', 'Save.'], next: 'The lead is on the board.' },
        { id: 'rb-crm-import-leads', show: can('rb-crm-import-leads'), icon: 'fa-file-import', name: 'Import Leads', what: 'Bring in many leads from a CSV or Excel file.',
          how: ['Click Import Leads and choose your file.', 'Check that each column goes to the right place.', 'Look at the rows and import them.'], next: 'All the people are leads now.' },
        { id: 'rb-crm-pipeline', icon: 'fa-trophy', name: 'Won or lost', what: 'The lead bought from you, or said no.',
          how: ['Open the lead.', 'Click Mark Won and choose what to create, such as an invoice.', 'Or click Mark Lost and give the reason.'], next: 'A won lead is now one of your customers.' },
        { id: 'rb-crm-stages', show: can('rb-crm-stages'), icon: 'fa-layer-group', group: 'Manage', name: 'Stages', what: 'The columns of the board.',
          how: ['Click Stages.', 'Add a stage, or change a name or colour.'], next: 'The board shows the new columns.' },
      ],
      aside: {
        icon: 'fa-lightbulb', title: 'Good to know', lead: 'Answers to common questions.',
        points: [
          { icon: 'fa-pause', b: 'Not now?', s: 'Click Put on Hold. Use Reopen when they are ready.' },
          { icon: 'fa-address-book', b: 'Contacts', s: 'Find a person when you do not know the relation.' },
          { icon: 'fa-comment', b: 'Why did we lose?', s: 'Always give a reason. The reports count them.' },
        ],
        tip: 'Start with one relation and four or five stages. You can add more later.',
      },
    },
    {
      show: can('rb-crm-followups') || can('rb-crm-inquiries'), label: 'Follow-ups', icon: 'fa-phone', group: 'Activity', title: 'Never forget to call back',
      lead: 'The app tells you who to call today.',
      mock: () => (can('rb-crm-followups') ? followUps() : '') + (can('rb-crm-pipeline') ? tasks() : ''),
      items: [
        { id: 'rb-crm-followups', show: can('rb-crm-followups'), icon: 'fa-phone', name: 'My Follow-ups', what: 'Everyone you must call.',
          how: ['Click My Follow-ups.', 'Call the person, then click Log.', 'Choose what happened and write a note.', 'Choose the next day to call and click Save log.'], next: 'It comes back to your list on that day.' },
        { id: 'rb-crm-inquiries', show: can('rb-crm-inquiries'), icon: 'fa-calendar-day', name: 'Daily Inquiries', what: 'All people who asked something today.',
          how: ['Click Daily Inquiries.', 'My day shows what you got.', 'Give every inquiry a result, such as Contacted or Quotation.'], next: 'Your manager sees it in Daily report.' },
        { show: can('rb-crm-pipeline'), icon: 'fa-list-check', name: 'Tasks of a lead', what: 'Other work you must do for this person.',
          how: ['Open the lead, then its Tasks tab.', 'Add a task: write what to do and choose the day.', 'Tick it when it is done.'], next: 'Everyone who opens the lead sees it.' },
      ],
      legend: can('rb-crm-followups') ? { title: 'What the colours mean', rows: [
        { color: '#ef4444', name: 'Overdue', text: 'You are late. Call first.' },
        { color: '#f59e0b', name: 'Today', text: 'Call before you go home.' },
        { color: '#3b82f6', name: 'Pending', text: 'Another day.' },
      ] } : undefined,
      aside: {
        icon: 'fa-lightbulb', title: 'Good to know', lead: 'Small habits that sell more.',
        points: [
          { icon: 'fa-sun', b: 'Every morning', s: 'Open the list first and clear the late ones.' },
          { icon: 'fa-calendar-plus', b: 'Always a next day', s: 'Choose the next day each time you log a call.' },
          { icon: 'fa-users', b: 'Team', s: 'A manager can also see the follow-ups of the team.' },
        ],
        tip: 'Write a short note after each call. The next person knows what was said.',
      },
    },
    {
      show: can('rb-crm-inbox'), label: 'Inbox', icon: 'fa-inbox', group: 'Activity', title: 'Send new leads to the right team',
      lead: 'New leads wait here until somebody checks them.',
      mock: inbox,
      items: [
        { id: 'rb-crm-inbox', icon: 'fa-share', name: 'Forward a lead', what: 'Give the lead to a team.',
          how: ['Click Marketing Inbox, then click a person.', 'Check the details and click Mark verified.', 'Choose the department and the pipeline.', 'Click Forward.'], next: 'The lead is on the board of that team.' },
        { icon: 'fa-code-merge', name: 'Merge into', what: 'The same phone or email is there two times.',
          how: ['Open the lead with the flag.', 'Look at the other lead in the window.', 'Click Merge into.'], next: 'You have one lead with everything in it.' },
        { id: 'rb-crm-org', show: can('rb-crm-org'), icon: 'fa-sitemap', group: 'Access', name: 'Org Structure', what: 'Choose which team gets which leads.',
          how: ['Click Org Structure and choose a department.', 'Connect it to a pipeline.', 'Choose the head and the biggest discount.'], next: 'You can forward leads to this department.' },
      ],
      aside: {
        icon: 'fa-lightbulb', title: 'Good to know', lead: 'Answers to common questions.',
        points: [
          { icon: 'fa-inbox', b: 'Why is it empty?', s: 'Somebody already sent every lead to a team.' },
          { icon: 'fa-pen', b: 'Wrong number?', s: 'Correct it here and click Save details.' },
          { icon: 'fa-comment', b: 'Note', s: 'Write one when you forward. The team reads it.' },
        ],
        tip: 'Clear the inbox two times a day. People buy from the shop that answers first.',
      },
    },
    {
      show: quotes(), label: 'Quotations', icon: 'fa-file-invoice', group: 'Activity', title: 'Send a price to the customer',
      lead: 'A big discount needs a yes from the head of the department first.',
      mock: () => block('From start to end', 'Is the discount small? Then you may not need an approval.', path([['fa-plus', 'New Quotation'], ['fa-paper-plane', 'Submit for approval'], ['fa-circle-check', 'Approved'], ['fa-envelope', 'Send to customer'], ['fa-comments', 'Their answer']])) + approval(),
      items: [
        { show: can('rb-crm-pipeline'), icon: 'fa-plus', name: 'New Quotation', what: 'Write down the products and prices.',
          how: ['Open the lead, then Quotations.', 'Click New Quotation and add the products.', 'Enter the discount and save.', 'Click Submit for approval, or Issue quotation when you see that button.'], next: 'After a yes you can send it.' },
        { show: can('rb-crm-pipeline'), icon: 'fa-envelope', name: 'Send to customer', what: 'Email the quotation.',
          how: ['Open the approved quotation.', 'Click Send to customer.', 'When they answer, click Record customer response.'], next: 'Did they say yes? Mark the lead as won.' },
        { id: 'rb-crm-approvals', show: can('rb-crm-approvals'), icon: 'fa-circle-check', name: 'Quotation Approvals', what: 'Quotations that wait for your yes.',
          how: ['Click Quotation Approvals.', 'Click Review to see all prices.', 'Click Approve, or send it back with a comment.'], next: 'The person who wrote it can go on.' },
        { id: 'rb-crm-my-profile', show: can('rb-crm-my-profile'), icon: 'fa-signature', group: 'Profile', name: 'My Profile', what: 'Your name and signature on the quotation.',
          how: ['Click My Profile.', 'Enter your name, job title and mobile number.', 'Add your signature and save.'], next: 'They are printed on your quotations.' },
      ],
      aside: {
        icon: 'fa-lightbulb', title: 'Good to know', lead: 'Answers to common questions.',
        points: [
          { icon: 'fa-lock', b: 'Cannot change it?', s: 'It is already approved. Make a new version.' },
          { icon: 'fa-percent', b: 'Discount limit', s: 'Each department has its own. Your admin sets it.' },
          { icon: 'fa-truck', b: 'Delivery terms', s: 'Your admin adds the choices with Delivery Terms.' },
        ],
        tip: 'Add a follow-up for two days after you send a quotation.',
      },
    },
    {
      show: formsTab(), label: 'Forms', icon: 'fa-rectangle-list', title: 'Let people send you leads',
      lead: 'Make a form, share the link, and the leads come in by themselves.',
      mock: () => block('From start to end', '', path([['fa-plus', 'New Form'], ['fa-rectangle-list', 'Add fields'], ['fa-globe', 'Publish', true], ['fa-link', 'Share the link']])) + forms(),
      items: [
        { show: shown(document.getElementById('crm-forms-new-btn')), icon: 'fa-plus', name: 'New Form', what: 'Make a form for your customers.',
          how: ['Open a relation, then its Forms tab.', 'Click New Form.', 'Add the fields you need, such as name and phone.', 'Choose the stage for the new leads.', 'Click Save, then Publish.'], next: 'People can use the form now.' },
        { icon: 'fa-link', name: 'Share the link', what: 'Send the form to people.',
          how: ['Open the relation, then its Forms tab.', 'Click the link button next to the form.', 'Paste the link in WhatsApp, Facebook or an email.'], next: 'Each answer is a new lead.' },
        { id: 'rb-crm-website-api', show: can('rb-crm-website-api'), icon: 'fa-globe', group: 'Integrations', name: 'Website', what: 'Get leads from your own website.',
          how: ['Click Website.', 'Follow the steps in the window.', 'Send the code to the person who makes your website.'], next: 'Leads from your website come in here.' },
      ],
      aside: {
        icon: 'fa-lightbulb', title: 'Good to know', lead: 'Answers to common questions.',
        points: [
          { icon: 'fa-eye-slash', b: 'Link does not work?', s: 'The form is still a draft. Click Publish.' },
          { icon: 'fa-list', b: 'How many fields?', s: 'Ask only what you need. Long forms are not finished.' },
          { icon: 'fa-star', b: 'Star', s: 'The star shows your default form.' },
        ],
        tip: 'Always ask for a phone number. Without it you cannot call back.',
      },
    },
    {
      show: tab('dashboard') || can('rb-crm-report'), label: 'Reports', icon: 'fa-chart-line', group: 'Insights', title: 'See what works',
      lead: 'Who sells the most, and where your best leads come from.',
      mock: () => figures() + rate(),
      items: [
        { id: 'rb-crm-dashboard', show: can('rb-crm-dashboard'), icon: 'fa-chart-line', name: 'CRM Dashboard', what: 'The most important numbers on one page.',
          how: ['Click CRM Dashboard.', 'Choose the dates.'], next: 'All numbers follow the dates.' },
        { id: 'rb-crm-report', show: can('rb-crm-report'), icon: 'fa-file-lines', name: 'Report', what: 'Tables about staff, customers and products.',
          how: ['Click Report.', 'Choose a report on the left, such as Staff or Source.', 'Choose the dates.', 'Save it as a PDF or an Excel file.'], next: 'You can send the file to your manager.' },
        { id: 'rb-crm-permissions', show: can('rb-crm-permissions'), icon: 'fa-user-shield', group: 'Access', name: 'Permissions', what: 'Choose what each person can do in CRM.',
          how: ['Click Permissions and choose a person.', 'Turn things on or off.', 'Save.'], next: 'They only see what you allow.' },
        { id: 'rb-crm-refresh', show: can('rb-crm-refresh'), icon: 'fa-rotate', group: 'Actions', name: 'Refresh', what: 'Loads the page again.',
          how: ['Click Refresh when another person changed something.'], next: 'You see the newest leads.' },
      ],
      aside: {
        icon: 'fa-lightbulb', title: 'Good to know', lead: 'Which report do you need?',
        points: [
          { icon: 'fa-users', b: 'Staff', s: 'Who wins the most leads.' },
          { icon: 'fa-bullhorn', b: 'Source', s: 'Where the leads come from, such as your website.' },
          { icon: 'fa-tags', b: 'Price & discount', s: 'How much discount your team gives.' },
        ],
        tip: 'You are ready! Need this again? Click the round ? button on the right of the CRM tabs.',
      },
    },
  ];

  add('crm', { title: 'CRM Guide', brandIcon: 'fa-handshake', steps });
})();
