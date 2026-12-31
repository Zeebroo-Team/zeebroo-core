/* ══════════════════════════════════════════════════════════════════════════
   Automations guide - the text and the example pictures of the Automations tab guide.
   The window is js/restaurant-guide.js, the shared parts are js/guide-parts.js. Load after guide-parts.js
   and before restaurant-guide.js. The cards use the HTML classes of the real page (app.js). The editor is
   its own window (automation.html), so its pictures get their look from css/tab-guides.css.
   ══════════════════════════════════════════════════════════════════════════ */
(() => {
  'use strict';
  const { add, money, day, hasButton, block, screen, path, chips } = window.GuideParts;

  // A box of the editor: _nodeHtml() in automation.html
  const node = (type, icon, label, text) => {
    const kind = { trigger: 'Trigger', condition: 'Condition', action: 'Action', delay: 'Delay' }[type];
    return `<div class="tgd-node is-${type}"><div><i class="fa ${icon}"></i><span><b>${label}</b><small>${kind}</small></span></div><p>${text}</p></div>`;
  };
  const arrow = '<i class="fa fa-arrow-right-long tgd-arrow"></i>';

  // ── 1. Welcome ────────────────────────────────────────────────────────────
  const idea = () => block('When this happens, do that', 'You make it once. The app does it every time.', screen(`<div class="tgd-pad tgd-nodes">${node('trigger', 'fa-play', 'Customer Created', 'You add a new customer')}${arrow}${node('action', 'fa-envelope', 'Send Email', 'Welcome to our shop!')}</div>`));
  const words = () => block('Three words to know', '', chips([['fa-play', 'Trigger', 'What starts it, such as a new sale.'], ['fa-code-branch', 'Condition', 'A question with yes or no.'], ['fa-bolt', 'Action', 'What the app does for you.']]));
  const ideas = () => block('Good ones to start with', '', chips([
    ['fa-hand-holding-heart', 'New customer', 'Send a welcome email.'], ['fa-bell', 'Sale voided', 'Get an alert in the app.'], ['fa-list-check', 'New lead', 'Make a task to call them.'], ['fa-money-check', 'Cheque overdue', 'Get an alert in the app.'],
  ]));

  // ── 2. Flows: _renderGrid() ───────────────────────────────────────────────
  const cards = () => {
    const card = (name, trigger, text, on, runs, picked) => `<div class="auto-card${picked ? ' auto-card--selected' : ''}"><div class="auto-card-header"><div class="auto-card-icon"><i class="fa fa-bolt"></i></div><div class="auto-card-status auto-card-status--${on ? 'on' : 'off'}">${on ? 'Active' : 'Inactive'}</div></div>
        <div class="auto-card-name">${name}</div><div class="auto-card-trigger"><i class="fa fa-play" style="font-size:10px;margin-right:4px"></i>${trigger}</div><div class="auto-card-desc">${text}</div><div class="auto-card-meta">${runs} runs</div></div>`;
    return block('Your flows', 'Click a card to select it. Double-click to open it.', screen(`<div class="tgd-pad tgd-three">${card('Welcome email', 'Customer Created', 'Says hello to new customers', true, 42, true)}${card('Big sale alert', 'Sale Created', `Tells me about sales over ${money(50000)}`, true, 7)}${card('Call new leads', 'Lead Created', 'Makes a task for the team', false, 0)}</div>`)
      + chips([['fa-circle-check', 'Active', 'It works now.'], ['fa-circle-pause', 'Inactive', 'It does nothing. New flows start like this.'], ['fa-rotate', 'Runs', 'How many times it ran.']]));
  };

  // ── 3. Editor: automation.html ────────────────────────────────────────────
  const editor = () => {
    const item = (icon, name, text, color) => `<div class="tgd-pal"><i class="fa ${icon}" style="color:${color}"></i><span><b>${name}</b><small>${text}</small></span></div>`;
    return block('The editor', 'Drag a box from the left, connect it, then fill in its settings on the right.', screen(`<div class="tgd-editor"><div>${item('fa-code-branch', 'Condition', 'If / Else branch', '#0369a1')}${item('fa-envelope', 'Send Email', 'Email a customer', '#15803d')}${item('fa-bell', 'Notification', 'In-app alert', '#15803d')}${item('fa-list-check', 'Create Task', 'Add a CRM task', '#15803d')}${item('fa-clock', 'Delay', 'Wait before next', '#7c3aed')}</div>
        <div class="tgd-canvas tgd-nodes">${node('trigger', 'fa-play', 'Customer Created', 'Customer Created')}${arrow}${node('action', 'fa-envelope', 'Send Email', 'Click to configure')}</div>
        <div class="tgd-stack">${[['To', '{{customer.email}}'], ['Subject', 'Welcome!'], ['Body', 'Hi {{customer.name}}']].map(([l, v]) => `<label class="po-field-label">${l}<input type="text" class="po-field-input" value="${v}"></label>`).join('')}<button type="button" class="po-btn-primary"><i class="fa fa-check"></i> Apply</button></div></div>`));
  };
  const order = () => block('Do not forget the blue ones', '', path([['fa-up-down-left-right', 'Drag a box'], ['fa-link', 'Connect it'], ['fa-check', 'Apply', true], ['fa-floppy-disk', 'Save', true], ['fa-toggle-on', 'Turn it on', true]]));

  const wait = () => block('Wait before the next step', 'An example: say thank you two days after a sale.', screen(`<div class="tgd-pad tgd-nodes">${node('trigger', 'fa-play', 'Sale Created', 'A sale is finished')}${arrow}${node('delay', 'fa-clock', 'Delay', 'Waits 2 days')}${arrow}${node('action', 'fa-envelope', 'Send Email', 'Thank you for buying!')}</div>`));

  // ── 4. Conditions ─────────────────────────────────────────────────────────
  const branch = () => block('Ask a question first', `An example: tell me only about sales over ${money(50000)}.`, screen(`<div class="tgd-pad tgd-nodes">${node('trigger', 'fa-play', 'Sale Created', 'A sale is finished')}${arrow}${node('condition', 'fa-code-branch', 'Big sale?', 'sale.total greater than 50000')}
        <div class="tgd-stack"><div class="tgd-nodes"><span class="tgd-yes">Yes</span>${arrow}${node('action', 'fa-bell', 'Notification', 'We made a big sale!')}</div><div class="tgd-nodes"><span class="tgd-no">No</span>${arrow}<span class="tgd-sub">Nothing happens</span></div></div></div>`));
  const placeholders = () => block('Words that change by themselves', 'Type them in your text. The app puts in the real value.', `<div class="tgd-two">${[['Hi {{customer.name}}', 'Hi Nimal Perera'], ['Sale {{sale.reference}}: {{sale.total}}', 'Sale INV-0042: 62000']].map(([a, b]) => `<div class="tgd-note"><b>${a}</b><span><i class="fa fa-arrow-down"></i> ${b}</span></div>`).join('')}</div>`);

  // ── 5. Run Log ────────────────────────────────────────────────────────────
  const runLog = () => {
    const step = (icon, color, name, text) => `<div class="tgd-run"><i class="fa ${icon}" style="background:${color}"></i><span><b>${name}</b><small>${text}</small></span></div>`;
    return block('Did it work?', 'Click a line in the Run Log to see every step.', screen(`<div class="tgd-pad tgd-three">${step('fa-check', '#16a34a', 'Send Email', 'Sent to nimal@example.com')}${step('fa-clock', '#d97706', 'Delay', `Waiting 2 days - goes on ${day(2)}`)}${step('fa-xmark', '#dc2626', 'Send Email', 'Invalid email address')}</div>`)
      + chips([['fa-check', 'Green', 'It worked.'], ['fa-clock', 'Clock', 'It waits. The rest comes later.'], ['fa-xmark tgd-warn', 'Red', 'A step did not work. The reason is below it.']]));
  };

  // ── Steps ─────────────────────────────────────────────────────────────────
  const steps = () => [
    {
      label: 'Welcome', icon: 'fa-bolt', title: 'Welcome to Automations',
      lead: 'Let the app do small jobs for you. This is only a guide - nothing here changes your data.',
      mock: () => idea() + words() + ideas(),
      aside: {
        icon: 'fa-book-open', title: 'How to use this guide', lead: 'Each step is about one part of Automations. Click a step at the top to jump to it.',
        points: [
          { icon: 'fa-image', b: 'Pictures', s: 'They show an example. You cannot click them.' },
          { icon: 'fa-hand-pointer', b: 'Buttons', s: 'Click a button name in the guide to see how to use it.' },
          { icon: 'fa-user-shield', b: 'Your access', s: 'You only see the parts you can open.' },
        ],
        tip: 'Open this guide again any time with the round ? button at the top right of the page, or Guide in the ribbon.',
      },
    },
    {
      show: hasButton('rb-auto-new'), label: 'Flows', icon: 'fa-diagram-project', group: 'Flows', title: 'Make your first flow',
      lead: 'One flow does one job.',
      mock: cards,
      items: [
        { id: 'rb-auto-new', icon: 'fa-plus', name: 'New Flow', what: 'Start with what must happen first.',
          how: ['Click New Flow.', 'Enter a name, such as Welcome email.', 'Choose a category, then the trigger.', 'Click Create & Open Editor.'], next: 'The editor opens in its own window.' },
        { id: 'rb-auto-toggle', show: hasButton('rb-auto-toggle'), icon: 'fa-toggle-on', group: 'Manage', name: 'Toggle Active', what: 'Turn a flow on or off.',
          how: ['Click the card of the flow.', 'Click Toggle Active.'], next: 'The card shows Active or Inactive.' },
        { id: 'rb-auto-delete', show: hasButton('rb-auto-delete'), icon: 'fa-trash', group: 'Manage', name: 'Delete', what: 'Remove a flow for good.',
          how: ['Click the card of the flow.', 'Click Delete and confirm.'], next: 'You cannot get it back. Turn it off if you are not sure.' },
      ],
      aside: {
        icon: 'fa-triangle-exclamation', title: 'Nothing happens?', lead: 'Look at these first.',
        points: [
          { icon: 'fa-toggle-on', b: 'Is it active?', s: 'A new flow is off. Turn it on.' },
          { icon: 'fa-link', b: 'Is it connected?', s: 'A line must go from the trigger to the action.' },
          { icon: 'fa-clock-rotate-left', b: 'Run Log', s: 'It shows what went wrong.' },
        ],
        tip: 'Give a flow a clear name. Later you will have many.',
      },
    },
    {
      show: hasButton('rb-auto-open'), label: 'Editor', icon: 'fa-pen-ruler', group: 'Flows', title: 'Build it in the editor',
      lead: 'Boxes and lines. No code.',
      mock: () => editor() + order() + wait(),
      items: [
        { id: 'rb-auto-open', icon: 'fa-pen-to-square', name: 'Open Editor', what: 'Change what a flow does.',
          how: ['Click the card, then Open Editor.', 'Drag an action from the left.', 'Drag a line from the trigger to the action.', 'Click the action, fill in the settings and click Apply.', 'Click Save at the top.'], next: 'Turn it on with Toggle at the top.' },
        { id: 'rb-auto-open', icon: 'fa-wand-magic-sparkles', name: 'AI actions', what: 'AI writes the text for each customer.',
          how: ['Drag AI Send Email or AI WhatsApp.', 'Write what you want, such as: thank the customer for the order.', 'Click Apply, then Save.'], next: 'WhatsApp needs your WhatsApp details in Business Settings.' },
        { id: 'rb-auto-open', icon: 'fa-clock', name: 'Delay', what: 'Wait some minutes, hours or days.',
          how: ['Drag Delay between the trigger and the action.', 'Click it and enter how long to wait.', 'Click Apply, then Save.'], next: 'The next step runs when the time is over.' },
      ],
      aside: {
        icon: 'fa-lightbulb', title: 'Good to know', lead: 'Small things that help.',
        points: [
          { icon: 'fa-rotate-left', b: 'A mistake?', s: 'Click Undo, or press Ctrl + Z.' },
          { icon: 'fa-link-slash', b: 'Remove a line', s: 'Click the line, then Delete Connection.' },
          { icon: 'fa-clock', b: 'Delay', s: 'Turn the flow off and the waiting steps stop too.' },
        ],
        tip: 'Apply keeps the settings of one box. Save keeps the whole flow. You need both.',
      },
    },
    {
      show: hasButton('rb-auto-open'), label: 'Conditions', icon: 'fa-code-branch', group: 'Flows', title: 'Only do it sometimes',
      lead: 'Use a condition when you do not want it every time.',
      mock: () => branch() + placeholders(),
      items: [
        { id: 'rb-auto-open', icon: 'fa-code-branch', name: 'Add a condition', what: 'Choose a different way for yes and no.',
          how: ['Drag Condition between the trigger and the action.', 'Enter the field, such as sale.total.', 'Choose greater than and enter the amount.', 'Connect the first point for yes. The second point is for no.'], next: 'Click Apply, then Save.' },
        { id: 'rb-auto-open', icon: 'fa-eye', name: 'Find the right words', what: 'See what you can use in a text.',
          how: ['Click the trigger box.', 'Click View sample data.', 'Copy the word you need.'], next: 'Put it in two brackets, such as {{customer.name}}.' },
      ],
      aside: {
        icon: 'fa-lightbulb', title: 'Good to know', lead: 'About amounts and names.',
        points: [
          { icon: 'fa-hashtag', b: 'Only numbers', s: 'Write 50000, not 50,000.' },
          { icon: 'fa-user', b: 'No customer?', s: 'A sale without a customer has no email address to send to.' },
        ],
        tip: 'Start without a condition. Add it when the flow works.',
      },
    },
    {
      show: hasButton('rb-auto-open'), label: 'Check', icon: 'fa-clock-rotate-left', group: 'Flows', title: 'Check that it works',
      lead: 'Try it once with your own email address.',
      mock: runLog,
      items: [
        { id: 'rb-auto-open', icon: 'fa-vial', name: 'Try it', what: 'Test before you use it with real customers.',
          how: ['Make the trigger happen. For a welcome email, add yourself as a customer.', 'Open the flow and click Run Log.', 'The line must be green. If it is red, click it to see the reason.'], next: 'Your email arrived? You are done.' },
      ],
      aside: {
        icon: 'fa-triangle-exclamation', title: 'Be careful', lead: 'A flow works without asking you.',
        points: [
          { icon: 'fa-envelope', b: 'Emails to customers', s: 'They go out at once. Read the text again.' },
          { icon: 'fa-boxes-stacked', b: 'Deduct Stock', s: 'It changes your real stock. A sale already takes its own products out.' },
          { icon: 'fa-gear', b: 'Emails do not go out?', s: 'Check your mail settings in Settings.' },
        ],
        tip: 'You are ready! Need this again? Click the round ? button at the top right of the page.',
      },
    },
  ];

  add('automations', { title: 'Automations Guide', brandIcon: 'fa-bolt', steps });
})();
