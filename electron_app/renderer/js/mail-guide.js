/* ══════════════════════════════════════════════════════════════════════════
   Mail guide - the text and the example pictures of the Mail tab guide.
   The window is js/restaurant-guide.js, the shared parts are js/guide-parts.js. Load after guide-parts.js
   and before restaurant-guide.js. The pictures use the HTML classes of the real Mail pages (app.js,
   index.html, css/mail.css). When the HTML or a text of a Mail page changes, change it here too.
   ══════════════════════════════════════════════════════════════════════════ */
(() => {
  'use strict';
  const { add, day, hasButton, num, block, screen, parts, path, chips } = window.GuideParts;

  const mail = html => screen(`<div class="tgd-mail">${html}</div>`);
  const tok = text => `<span class="mail-tok">${text}</span>`;
  const fill = text => `<span class="mail-fill">${text}</span>`;

  // ── 1. Welcome ────────────────────────────────────────────────────────────
  const tabsScreen = () => block('The parts of the screen', '', mail(`<div class="fin-subnav">${[['fa-pen-to-square', 'Compose'], ['fa-paper-plane', 'Sent'], ['fa-file-lines', 'Templates'], ['fa-filter', 'Filters'], ['fa-clock', 'Scheduled']]
    .map(([icon, text], i) => `<button type="button" class="fin-subnav-btn${i ? '' : ' active'}"><i class="fa ${icon}"></i> ${text}</button>${num(i + 1)}`).join('')}</div>`)
    + parts([['Compose', 'Write a new email.'], ['Sent', 'What you sent, person by person.'], ['Templates', 'Ready texts you can use again.'], ['Filters', 'Sort new emails without work.'], ['Scheduled', 'Emails that go out later.']]));
  const flow = () => block('Send an email in one minute', '', path([['fa-address-book', 'Choose the people'], ['fa-file-lines', 'Pick a template'], ['fa-eye', 'Look at the preview'], ['fa-paper-plane', 'Send']]));

  // ── 2. Compose ────────────────────────────────────────────────────────────
  const compose = () => {
    const btn = (icon, text, cls = '') => `<button type="button" class="mail-mac-btn${cls}"><i class="fa ${icon}"></i> ${text}</button>`;
    const person = name => `<span class="mail-to-chip"><span class="mail-to-chip__text">${name}</span><span class="mail-to-chip__x"><i class="fa fa-xmark"></i></span></span>`;
    return block('A new email', '', screen(`<div class="tgd-mail tgd-pad"><div class="mail-compose-window"><div class="mail-compose-toolbar"><div class="mail-compose-title">New Message</div>${btn('fa-paperclip', 'Attach')}${btn('fa-eye', 'Preview')}${btn('fa-clock', 'Schedule')}${btn('fa-paper-plane', 'Send', ' mail-mac-btn--primary')}</div>
        <div class="mail-compose-field mail-compose-field--to"><span class="mail-compose-label">To: ${num(1)}</span><div class="mail-to-chips">${person('Nimal Perera')}${person('Kamala Silva')}</div><button type="button" class="mail-to-pick-btn"><i class="fa fa-address-book"></i> Contacts</button></div>
        <div class="mail-compose-field"><span class="mail-compose-label">Subject:</span><input type="text" value="We have new products"></div>
        <div class="mail-compose-field mail-compose-field--tokens"><span class="mail-compose-label">Insert: ${num(2)}</span><div class="mail-token-chips"><button type="button" class="mail-token-chip">Name</button><button type="button" class="mail-token-chip">Business</button></div></div>
        <div class="mail-compose-body">Hi ${tok('{{name}}')},<br><br>Our new T-shirts are here. Visit us this week!</div></div></div>`)
      + parts([['To', 'One person or many. Everyone gets their own email and cannot see the others.'], ['Insert', 'Adds the name of each person for you.']]));
  };
  const names = () => block('One text, the right name for everyone', 'You write it once.', `<div class="tgd-three">${['Nimal Perera', 'Kamala Silva', 'Sahan Jay'].map(n => `<div class="tgd-note"><b>To: ${n}</b><span>Hi ${n},</span></div>`).join('')}</div>`);

  // ── 3. Templates ──────────────────────────────────────────────────────────
  const templates = () => {
    const card = (icon, mine, name, cat, subject, text, buttons) => `<div class="mail-tpl-card"><div class="mail-tpl-card__head"><span class="mail-tpl-card__icon${mine ? ' mail-tpl-card__icon--mine' : ''}"><i class="fa ${icon}"></i></span><div style="min-width:0"><div class="mail-tpl-card__name">${name}</div><div class="mail-tpl-card__cat">${cat}</div></div></div>
        <div class="mail-tpl-card__label">Subject</div><div class="mail-tpl-card__subject">${subject}</div><div class="mail-tpl-card__preview">${text}</div><div class="mail-tpl-card__actions">${buttons.map((b, i) => `<button type="button" class="mail-mac-btn${i ? '' : ' mail-mac-btn--primary'}">${b}</button>`).join('')}</div></div>`;
    return block('Ready texts', '', screen(`<div class="tgd-mail tgd-pad"><div class="mail-tpl-grid">
        ${card('fa-file-pen', true, 'New stock', 'My template', 'New products are here', `Hi ${tok('{{name}}')}, come and see them this week.`, ['Use', 'Edit'])}
        ${card('fa-receipt', false, 'Payment Reminder', 'From the library', `A small reminder from ${tok('{{business}}')}`, `Please pay ${fill('[amount]')} before ${fill('[date]')}.`, ['Use', 'Edit a copy'])}
        ${card('fa-gift', false, 'Birthday Wishes', 'From the library', `Happy birthday ${tok('{{name}}')}!`, `Enjoy ${fill('[your offer]')} this week.`, ['Use', 'Edit a copy'])}</div></div>`)
      + chips([['fa-wand-magic-sparkles', 'Blue words', 'The app fills them in, such as the name.'], ['fa-pen tgd-warn', 'Words in [ ]', 'You must type these before you send.']]));
  };

  // ── 4. Sent and scheduled ─────────────────────────────────────────────────
  const sent = () => {
    const row = (letter, name, count, when, text) => `<div class="mail-thread-item"><div class="mail-thread-avatar">${letter}</div><div class="mail-thread-body"><div class="mail-thread-row1"><span class="mail-thread-name">${name}</span><span class="mail-thread-count">${count}</span><span class="mail-thread-time">${when}</span></div><div class="mail-thread-preview">${text}</div></div></div>`;
    return block('Sent: one line for each person', 'The small number is how many emails are inside.', mail(`<div class="mail-thread-list">${row('N', 'Nimal Perera', 3, day(0), 'We have new products - Hi Nimal, our new T-shirts are here.')}${row('K', 'Kamala Silva', 1, day(-2), 'Your order is ready - You can collect it today.')}</div>`));
  };
  const scheduled = () => {
    const row = (to, subject, when, eta) => `<tr><td><span class="mail-sched-to">${to}</span></td><td>${subject}</td><td><span class="mail-sched-when"><i class="fa fa-clock"></i> ${when}</span></td><td><span class="mail-sched-eta">${eta}</span></td><td style="text-align:center"><button type="button" class="svc-act-btn is-danger"><i class="fa fa-ban"></i></button></td></tr>`;
    return block('Scheduled: they go out by themselves', '', mail(`<table class="inv-table"><thead><tr><th>To</th><th>Subject</th><th>Scheduled At</th><th>Sends In</th><th style="text-align:center">Cancel</th></tr></thead><tbody>${row('kamala@example.com', 'Weekend offer', `${day(1)}, 09:00`, '1 day')}${row('sahan@example.com', 'Happy birthday Sahan!', `${day(5)}, 08:00`, '5 days')}</tbody></table>`));
  };

  // ── 5. Filters ────────────────────────────────────────────────────────────
  const filters = () => {
    const row = (field, value, del, on) => `<tr class="${on ? '' : 'is-off'}"><td style="text-align:center;white-space:nowrap"><button type="button" class="svc-act-btn"><i class="fa fa-chevron-up"></i></button><button type="button" class="svc-act-btn"><i class="fa fa-chevron-down"></i></button></td><td><span class="mail-filter-field">${field}</span></td><td><span class="mail-filter-value">${value}</span></td>
        <td><span class="mail-filter-action${del ? ' is-delete' : ''}"><i class="fa ${del ? 'fa-trash-can' : 'fa-envelope-open'}"></i> ${del ? 'Delete' : 'Mark as read'}</span></td><td style="text-align:center"><input type="checkbox" class="mac-switch"${on ? ' checked' : ''}></td></tr>`;
    return block('Your filters', 'The app looks at new emails from the top line to the bottom.', mail(`<table class="inv-table"><thead><tr><th style="text-align:center">Order ${num(1)}</th><th>Field ${num(2)}</th><th>Contains ${num(3)}</th><th>Action ${num(4)}</th><th style="text-align:center">Active</th></tr></thead><tbody>${row('Subject', 'newsletter', false, true)}${row('From', 'spam@example.com', true, true)}${row('Subject', 'test', true, false)}</tbody></table>`)
      + parts([['Order', 'Only the first line that fits is used.'], ['Field', 'Where to look.'], ['Contains', 'The word to look for.'], ['Action', 'What to do with the email.']]));
  };

  // ── Steps ─────────────────────────────────────────────────────────────────
  const steps = () => [
    {
      label: 'Welcome', icon: 'fa-envelope', title: 'Welcome to Mail',
      lead: 'Send emails to your customers and your team. This is only a guide - nothing here sends an email.',
      mock: () => flow() + tabsScreen(),
      aside: {
        icon: 'fa-book-open', title: 'How to use this guide', lead: 'Each step is about one part of Mail. Click a step at the top to jump to it.',
        points: [
          { icon: 'fa-image', b: 'Pictures', s: 'They show an example. You cannot click them.' },
          { icon: 'fa-hand-pointer', b: 'Buttons', s: 'Click a button name in the guide to see how to use it.' },
          { icon: 'fa-user-shield', b: 'Your access', s: 'You only see the parts you can open.' },
        ],
        tip: 'Open this guide again any time with the round ? button on the right of the tabs, or Guide in the ribbon.',
      },
    },
    {
      show: hasButton('rb-mail-compose'), label: 'Write', icon: 'fa-pen-to-square', group: 'Messages', title: 'Write and send an email',
      lead: 'To one customer, or to many in one go.',
      mock: () => compose() + names(),
      items: [
        { id: 'rb-mail-compose', icon: 'fa-pen-to-square', name: 'Compose', what: 'Send an email now.',
          how: ['Click Compose.', 'Type an email address and press Enter, or click Contacts to pick people.', 'Enter a subject and your message.', 'Click Send.'], next: 'You find it in Sent.' },
        { id: 'rb-mail-compose', icon: 'fa-paperclip', name: 'Send a file', what: 'Add a price list or a picture.',
          how: ['Click Attach and choose the file.', 'Or drag the file into the window.'], next: 'Everyone in To gets the file.' },
        { id: 'rb-mail-compose', icon: 'fa-eye', name: 'Preview', what: 'See the email before you send it.',
          how: ['Click Preview.', 'Choose a person to see their name in the text.'], next: 'Close it and click Send.' },
      ],
      aside: {
        icon: 'fa-triangle-exclamation', title: 'Before you send', lead: 'You cannot take an email back.',
        points: [
          { icon: 'fa-users', b: 'How many people?', s: 'Up to 100 in one go.' },
          { icon: 'fa-spell-check', b: 'Read it again', s: 'Use Preview. It takes a few seconds.' },
          { icon: 'fa-gear', b: 'It does not send?', s: 'Check your mail settings in Settings.' },
        ],
        tip: 'Send a new text to yourself first.',
      },
    },
    {
      show: hasButton('rb-mail-templates'), label: 'Templates', icon: 'fa-file-lines', group: 'Manage', title: 'Do not write it two times',
      lead: 'Use a ready text from the library, or save your own.',
      mock: templates,
      items: [
        { id: 'rb-mail-templates', icon: 'fa-file-lines', name: 'Use a template', what: 'Start with a ready text.',
          how: ['Click Templates and find the text you need.', 'Click Use. The Compose page opens.', 'Replace every word in [ ].', 'Choose the people and send.'], next: 'The library text stays the same for the next time.' },
        { id: 'rb-mail-templates', icon: 'fa-file-pen', name: 'Make your own', what: 'Save a text you send often.',
          how: ['Click New Template. Or click Edit a copy on a library text.', 'Enter a name, a subject and the text.', 'Save.'], next: 'It is in My Templates.' },
      ],
      aside: {
        icon: 'fa-lightbulb', title: 'Good ideas', lead: 'Emails that shops send often.',
        points: [
          { icon: 'fa-hand-holding-heart', b: 'Thank you', s: 'After somebody buys.' },
          { icon: 'fa-money-bill', b: 'Payment reminder', s: 'When somebody owes you.' },
          { icon: 'fa-cake-candles', b: 'Birthday', s: 'With a small offer.' },
        ],
        tip: 'Short emails get more answers.',
      },
    },
    {
      show: hasButton('rb-mail-sent') || hasButton('rb-mail-scheduled'), label: 'Sent and later', icon: 'fa-clock', title: 'See what you sent and send later',
      lead: 'Write in the evening. Send in the morning.',
      mock: () => (hasButton('rb-mail-sent') ? sent() : '') + (hasButton('rb-mail-scheduled') ? scheduled() : ''),
      items: [
        { id: 'rb-mail-sent', show: hasButton('rb-mail-sent'), icon: 'fa-paper-plane', group: 'Sent', name: 'Sent', what: 'All emails with one person.',
          how: ['Click Sent.', 'Click a person to read everything.', 'Write below to send the next email.'], next: 'Use the search to find somebody.' },
        { id: 'rb-mail-scheduled', show: hasButton('rb-mail-scheduled'), icon: 'fa-clock', group: 'Scheduled', name: 'Send later', what: 'Choose the day and the time.',
          how: ['Write the email in Compose.', 'Click Schedule.', 'Choose the day and the time, then confirm.'], next: 'It waits in Scheduled and goes out by itself.' },
        { id: 'rb-mail-scheduled', show: hasButton('rb-mail-scheduled'), icon: 'fa-ban', group: 'Scheduled', name: 'Stop an email', what: 'You changed your mind.',
          how: ['Click Scheduled.', 'Click the cancel sign on the email.'], next: 'This works only before it is sent.' },
      ],
      aside: {
        icon: 'fa-lightbulb', title: 'Good to know', lead: 'About emails for later.',
        points: [
          { icon: 'fa-power-off', b: 'Computer off?', s: 'No problem. The email still goes out.' },
          { icon: 'fa-calendar-day', b: 'Good times', s: 'Many people read emails in the morning.' },
        ],
        tip: 'Write a birthday email today and choose the right day.',
      },
    },
    {
      show: hasButton('rb-mail-filters'), label: 'Filters', icon: 'fa-filter', group: 'Manage', title: 'Let the app sort new emails',
      lead: 'Good for newsletters and spam.',
      mock: filters,
      items: [
        { id: 'rb-mail-filters', icon: 'fa-filter', name: 'New Filter', what: 'Do something with some new emails.',
          how: ['Click Filters, then New Filter.', 'Choose where to look, such as Subject.', 'Enter the word.', 'Choose Mark as read or Delete, then save.'], next: 'It works for emails that come from now on.' },
        { id: 'rb-mail-filters', icon: 'fa-toggle-off', name: 'Turn one off', what: 'Stop a filter for a while.',
          how: ['Click the switch in the Active column.'], next: 'Click it again to turn it on.' },
      ],
      aside: {
        icon: 'fa-triangle-exclamation', title: 'Be careful with Delete', lead: 'You will not see these emails.',
        points: [
          { icon: 'fa-font', b: 'Short words', s: 'The word "order" also deletes emails from customers.' },
          { icon: 'fa-envelope-open', b: 'Not sure?', s: 'Use Mark as read. The email is still there.' },
        ],
        tip: 'You are ready! Need this again? Click the round ? button on the right of the Mail tabs.',
      },
    },
  ];

  add('mail', { title: 'Mail Guide', brandIcon: 'fa-envelope', steps });
})();
