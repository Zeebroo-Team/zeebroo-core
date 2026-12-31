/* ══════════════════════════════════════════════════════════════════════════
   Event guide - the text and the example pictures of the Event tab guide.
   The window is js/restaurant-guide.js, the shared parts are js/guide-parts.js. Load after guide-parts.js
   and before restaurant-guide.js. The pictures use the HTML classes of the real pages (index.html,
   app.js, evt* and _ss*). When the HTML or a text of a page changes, change it here too.
   ══════════════════════════════════════════════════════════════════════════ */
(() => {
  'use strict';
  const { add, money, day, hasButton, block, screen, path, chips, sum } = window.GuideParts;

  const table = (heads, rows) => screen(`<table class="po-table" style="width:100%"><thead><tr>${heads.map(h => `<th>${h}</th>`).join('')}</tr></thead><tbody>${rows.map(r => `<tr>${r.map(c => `<td>${c}</td>`).join('')}</tr>`).join('')}</tbody></table>`);

  // ── 1. Welcome ────────────────────────────────────────────────────────────
  const people = () => block('Who is who', '', chips([
    ['fa-tag', 'Brand', 'Your client. They pay for the event.'], ['fa-microphone', 'Reporter', 'Reports about the job.'], ['fa-user-tie', 'Officer', 'Looks after the job.'],
    ['fa-headset', 'Coordinator', 'Leads the promoters on the day.'], ['fa-person-walking', 'Promoter', 'Works at the event and gets paid by the day.'], ['fa-building-user', 'Agency', 'Another company you work with.'],
  ]));
  const order = () => block('From start to end', '', path([['fa-tag', 'Add the brand'], ['fa-person-walking', 'Add promoters'], ['fa-briefcase', 'New job'], ['fa-table-cells', 'Salary sheet'], ['fa-money-bill-wave', 'Paid']]));

  // ── 2. Brands ─────────────────────────────────────────────────────────────
  const brands = () => block('Your clients', '', table(['Brand', 'Code', 'Contact', 'Phone'], [['<b>Island Tea</b>', 'IT', 'Nimal Perera', '0112345678'], ['<b>Fresh Juice</b>', 'FJ', 'Kamala Silva', '0117654321']]));

  // ── 3. Promoters ──────────────────────────────────────────────────────────
  const promoters = () => block('The people who work at the event', 'Fill in the bank details now. The salary sheet uses them later.', table(['Name', 'Position', 'Phone', 'Bank', 'Account no'], [['<b>Sahan Jay</b>', 'Promoter', '0759876543', 'BOC', '0001234567'], ['<b>Dilani Costa</b>', 'Supervisor', '0712345678', 'HNB', '0007654321']]));

  // ── 4. Jobs ───────────────────────────────────────────────────────────────
  const jobs = () => {
    const pill = (color, text) => `<span style="padding:2px 9px;border-radius:999px;font-size:11px;font-weight:600;color:${color};background:color-mix(in srgb, ${color} 14%, transparent)">${text}</span>`;
    return block('Your jobs', 'One job is one event for one brand.', table(['Job', 'Client', 'Officer', 'Start date', 'Status'], [['<b>Tea tasting, Kandy</b>', 'Island Tea', 'Ruwan Fernando', day(0), pill('#2563eb', 'In Progress')], ['<b>Juice launch, Galle</b>', 'Fresh Juice', 'Ruwan Fernando', day(12), pill('#b45309', 'Pending')], ['<b>Tea stand, Colombo</b>', 'Island Tea', 'Ruwan Fernando', day(-20), pill('#16a34a', 'Completed')]]));
  };

  // ── 5. Salary sheets: _ssBuildRowHtml() ───────────────────────────────────
  const sheet = () => {
    const TD = 'padding:6px 10px;border:1px solid #d1d5db;text-align:center';
    const th = text => `<th style="${TD};background:#1e3a5f;color:#fff;font-size:10px">${text}</th>`;
    const dates = [0, 1, 2].map(n => { const d = new Date(); d.setDate(d.getDate() - 3 + n); return d.toLocaleDateString('en', { day: 'numeric', month: 'short' }); });
    const row = (name, position, marks, rate, transport, expenses) => {
      const days = marks.filter(m => m === 'P').length, pay = days * rate;
      return `<tr style="background:#fff;color:#111"><td style="${TD}">${position}</td><td style="${TD};font-weight:600">${name}</td>${marks.map(m => `<td style="${TD};font-weight:700;background:${m === 'P' ? '#dcfce7' : '#fee2e2'};color:${m === 'P' ? '#16a34a' : '#dc2626'}">${m}</td>`).join('')}
        <td style="${TD};font-weight:700">${days}</td><td style="${TD};text-align:right">${money(pay)}</td><td style="${TD};text-align:right">${money(transport)}</td><td style="${TD};text-align:right">${money(expenses)}</td><td style="${TD};text-align:right;font-weight:700">${money(pay + transport - expenses)}</td></tr>`;
    };
    return block('A salary sheet', 'One line for each person, one column for each day.', screen(`<table style="border-collapse:collapse;white-space:nowrap;font-size:11.5px;width:100%"><thead><tr>${['Position', 'Promoter', ...dates, 'Total days', 'Amount', 'Transport', 'Expenses', 'Net'].map(th).join('')}</tr></thead><tbody>${row('Sahan Jay', 'Promoter', ['P', 'P', 'A'], 2500, 500, 0)}${row('Dilani Costa', 'Supervisor', ['P', 'P', 'P'], 4000, 500, 1000)}</tbody></table>`)
      + chips([['fa-check', 'P', 'Present. This day is paid.'], ['fa-xmark tgd-warn', 'A', 'Absent. This day is not paid.'], ['fa-hand-pointer', 'Click a day', 'It changes between A and P.']]));
  };

  // ── 6. Pay ────────────────────────────────────────────────────────────────
  const count = () => block('How the net amount is counted', 'An example for one person.', sum('', [['2 days x daily rate', money(5000)], ['+ Transport', money(500)], ['- Expenses', money(300)], ['- Hold (you pay it later)', money(1000)], ['Net amount', money(4200)]]));
  const states = () => block('What happens to a sheet', '', path([['fa-pencil', 'Draft'], ['fa-circle-check', 'Completed'], ['fa-thumbs-up', 'Approved'], ['fa-money-bill-wave', 'Paid']]));

  // ── Steps ─────────────────────────────────────────────────────────────────
  const steps = () => [
    {
      label: 'Welcome', icon: 'fa-calendar-day', title: 'Welcome to Event',
      lead: 'Run events for your clients and pay the people who work there. This is only a guide - nothing here changes your data.',
      mock: () => people() + order(),
      aside: {
        icon: 'fa-book-open', title: 'How to use this guide', lead: 'Each step is about one part of Event. Click a step at the top to jump to it.',
        points: [
          { icon: 'fa-image', b: 'Pictures', s: 'They show an example. You cannot click them.' },
          { icon: 'fa-hand-pointer', b: 'Buttons', s: 'Click a button name in the guide to see how to use it.' },
          { icon: 'fa-user-shield', b: 'Your access', s: 'You only see the parts you can open.' },
        ],
        tip: 'Open this guide again any time with the round ? button on the right of the tabs, or Guide in the ribbon.',
      },
    },
    {
      show: hasButton('rb-brd-all'), label: 'Brands', icon: 'fa-tag', group: 'Brands', title: 'Add your clients',
      lead: 'Every job needs a brand, so start here.',
      mock: brands,
      items: [
        { id: 'rb-brd-new', show: hasButton('rb-brd-new'), icon: 'fa-plus', name: 'New Brand', what: 'Add one client.',
          how: ['Click New Brand.', 'Enter the name and a short code.', 'Add the phone, email and contact person.', 'Save it.'], next: 'You can now choose it in a job.' },
        { id: 'rb-brd-all', icon: 'fa-file-import', name: 'Import CSV', what: 'Add many clients from a file.',
          how: ['Click All Brands.', 'Click Import CSV and choose your file.'], next: 'Look at the list. Are all names there?' },
      ],
      aside: {
        icon: 'fa-lightbulb', title: 'Your own team', lead: 'Add these too, if you use them.',
        points: [
          { icon: 'fa-microphone', b: 'Reporters', s: 'Only a name and an email.' },
          { icon: 'fa-user-tie', b: 'Officers', s: 'Only a name and an email.' },
        ],
        tip: 'Use a short code that is easy to remember, such as IT for Island Tea.',
      },
    },
    {
      show: hasButton('rb-pmt-all') || hasButton('rb-crd-all'), label: 'Promoters', icon: 'fa-person-walking', group: 'Coordinators & Promoters', title: 'Add the people who work',
      lead: 'Do it one time. Use them in every event.',
      mock: promoters,
      items: [
        { id: 'rb-ppos-manage', show: hasButton('rb-ppos-manage'), icon: 'fa-list-ul', group: 'Positions', name: 'Manage Positions', what: 'Make the kinds of work, such as Promoter or Supervisor.',
          how: ['Click Manage Positions.', 'Add each position.'], next: 'You choose one when you add a promoter.' },
        { id: 'rb-pmt-new', show: hasButton('rb-pmt-new'), icon: 'fa-plus', name: 'New Promoter', what: 'Add one person.',
          how: ['Click New Promoter.', 'Enter the name, NIC and phone.', 'Choose the position.', 'Enter the bank details and save.'], next: 'You can choose this person in a salary sheet.' },
        { id: 'rb-crd-new', show: hasButton('rb-crd-new'), icon: 'fa-headset', name: 'New Coordinator', what: 'Add a person who leads the promoters.',
          how: ['Click New Coordinator.', 'Enter the name, phone and bank details.', 'Save it.'], next: 'You can choose this person in a salary sheet.' },
      ],
      aside: {
        icon: 'fa-triangle-exclamation', title: 'Check two times', lead: 'A mistake here sends money to the wrong place.',
        points: [
          { icon: 'fa-building-columns', b: 'Account number', s: 'Read it back to the person.' },
          { icon: 'fa-id-card', b: 'NIC', s: 'It helps when two people have the same name.' },
        ],
        tip: 'Add the positions first. Then adding promoters is quick.',
      },
    },
    {
      show: hasButton('rb-job-all'), label: 'Jobs', icon: 'fa-briefcase', group: 'Jobs & Agencies', title: 'Make a job for each event',
      lead: 'The job joins the client, your team and the date.',
      mock: jobs,
      items: [
        { id: 'rb-job-new', show: hasButton('rb-job-new'), icon: 'fa-plus', name: 'New Job', what: 'Add one event.',
          how: ['Click New Job.', 'Enter a name and choose the client.', 'Choose the officer and reporter.', 'Choose the start date and save.'], next: 'Now you can make a salary sheet for it.' },
        { id: 'rb-agc-new', show: hasButton('rb-agc-new'), icon: 'fa-building-user', name: 'New Agency', what: 'Add a company you work with.',
          how: ['Click New Agency.', 'Enter the name, contact and phone.', 'Save it.'], next: 'Set it to inactive when you stop working with them.' },
      ],
      aside: {
        icon: 'fa-lightbulb', title: 'Good to know', lead: 'About the status.',
        points: [
          { icon: 'fa-hourglass-half', b: 'Pending', s: 'It did not start yet.' },
          { icon: 'fa-circle-check', b: 'Completed', s: 'The event is over.' },
        ],
        tip: 'Put the city in the job name. It is easy to find later.',
      },
    },
    {
      show: hasButton('rb-ss-all'), label: 'Salary sheet', icon: 'fa-table-cells', group: 'Salary Sheets', title: 'Mark who came',
      lead: 'The app counts the days and the money.',
      mock: sheet,
      items: [
        { id: 'rb-ss-new', show: hasButton('rb-ss-new'), icon: 'fa-plus', name: 'New Sheet', what: 'Start a sheet for one job.',
          how: ['Click New Sheet.', 'Choose the job and enter the place.', 'Choose the first and last date, then create it.'], next: 'The sheet opens. Do Setup next.' },
        { id: 'rb-ss-all', icon: 'fa-sliders', name: 'Setup', what: 'Tell the app what each position earns.',
          how: ['Open the sheet and click Setup.', 'Click Position rules.', 'Enter the daily rate and transport for each position.', 'Save it.'], next: 'The app uses these amounts in every line.' },
        { id: 'rb-ss-all', icon: 'fa-user-plus', name: 'Add Row', what: 'Add the people and their days.',
          how: ['Click Add Row.', 'Click the position and promoter cells to choose them.', 'Click a day to change A to P.', 'Click Save.'], next: 'The net amount is at the end of the line.' },
      ],
      aside: {
        icon: 'fa-triangle-exclamation', title: 'Amount is zero?', lead: 'Look at these first.',
        points: [
          { icon: 'fa-sliders', b: 'No daily rate', s: 'Enter it in Setup, in Position rules.' },
          { icon: 'fa-xmark', b: 'All days are A', s: 'Click the days the person worked.' },
        ],
        tip: 'Every new day starts as A. Click Save before you close the sheet.',
      },
    },
    {
      show: hasButton('rb-ss-all'), label: 'Pay', icon: 'fa-money-bill-wave', group: 'Salary Sheets', title: 'Check and finish the sheet',
      lead: 'Read every line before you finish.',
      mock: () => count() + states(),
      items: [
        { id: 'rb-ss-all', icon: 'fa-flag-checkered', name: 'Finish', what: 'Close the sheet, so nobody changes it.',
          how: ['Open the sheet and click Save.', 'Click Finish.', 'Choose Completed, Approved or Paid.'], next: 'The sheet is locked.' },
      ],
      aside: {
        icon: 'fa-lock', title: 'The sheet is locked?', lead: 'Completed, Approved and Paid sheets are locked.',
        points: [
          { icon: 'fa-pencil', b: 'Need to change it?', s: 'Click Finish and choose Draft again.' },
          { icon: 'fa-money-bill-wave', b: 'Paid', s: 'It is only a mark. You pay the money yourself.' },
        ],
        tip: 'You are ready! Need this again? Click the round ? button on the right of the Event tabs.',
      },
    },
  ];

  add('event-mgmt', { title: 'Event Guide', brandIcon: 'fa-calendar-day', steps });
})();
