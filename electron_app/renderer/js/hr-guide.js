/* ══════════════════════════════════════════════════════════════════════════
   HR guide - the text and the example pictures of the HR tab guide.
   The window is js/restaurant-guide.js, the shared parts are js/guide-parts.js. Load after guide-parts.js
   and before restaurant-guide.js. The pictures use the HTML classes of the real HR pages (app.js,
   index.html). When the HTML or a text of an HR page changes, change it here too.
   ══════════════════════════════════════════════════════════════════════════ */
(() => {
  'use strict';
  const { add, money, day, hasButton, hasTab, num, block, screen, parts, path, chips, sum } = window.GuideParts;

  const TABS = [['employees', 'fa-users', 'Employees'], ['departments', 'fa-sitemap', 'Departments'], ['payroll', 'fa-money-check-dollar', 'Payroll'], ['rule-sets', 'fa-sliders', 'Rule Sets'],
    ['allowance-types', 'fa-coins', 'Allowance Types'], ['positions', 'fa-id-badge', 'Positions'], ['attendance', 'fa-clock', 'Attendance']];
  // The permissions hide the ribbon buttons, not the tabs of the page. A tab without its own button follows Payroll.
  const BUTTONS = { employees: 'rb-employees', departments: 'rb-departments', positions: 'rb-positions', attendance: 'rb-attendance' };
  const can = view => hasTab(`#panel-hr > .fin-subnav [data-hr="${view}"]`) && hasButton(BUTTONS[view] || 'rb-hr-payroll');
  const leaveRules = () => hasButton('rb-leave-rules');

  const pill = (color, text) => `<span class="lm-pill" style="background:${color}18;color:${color}">${text}</span>`;
  const plain = text => `<span class="lm-pill" style="background:var(--sidebar-bg);color:var(--text-muted)">${text}</span>`;
  /** One card of a list: icon, name, small labels and what is on the right. */
  const card = (color, icon, name, pills, right = '', below = '') => `<div class="lm-card"><div class="lm-card-header"><div class="lm-card-icon" style="background:${color}20;color:${color}"><i class="fa ${icon}"></i></div>
      <div class="lm-card-title-wrap"><span class="lm-card-name">${name}</span><div class="lm-card-pills">${pills}</div></div>${right}</div>${below}</div>`;
  const stack = html => screen(`<div class="tgd-pad tgd-stack">${html}</div>`);

  // ── 1. Welcome ────────────────────────────────────────────────────────────
  const order = () => block('Do it in this order', 'The first three you do only once.', path([
    ['fa-sitemap', 'Departments'], ['fa-id-badge', 'Positions'], ['fa-user-plus', 'Employees'], ['fa-clock', 'Attendance'], ['fa-money-check-dollar', 'Payroll'],
  ].filter((_, i) => can(['departments', 'positions', 'employees', 'attendance', 'payroll'][i]))));
  const tabsScreen = () => block('The parts of the screen', '', screen(`
        <div class="fin-subnav">${TABS.filter(([view]) => can(view)).map(([, icon, text], i) => `<button type="button" class="fin-subnav-btn${i ? '' : ' active'}"><i class="fa ${icon}"></i> ${text}</button>`).join('')}${num(1)}</div>
        <div class="finance-toolbar"><div class="finance-search-wrap"><i class="fa fa-magnifying-glass"></i><input type="text" placeholder="Search employees…"></div>${num(2)}<button type="button" class="finance-create-btn"><i class="fa fa-user-plus"></i> Add Employee</button>${num(3)}</div>`)
    + parts([['Tabs', 'Each tab is one list.'], ['Search', 'Find a person by name or ID.'], ['Add', 'Every tab has its own blue button for something new.']]));

  // ── 2. Employees: buildEmployeeCard() ─────────────────────────────────────
  const employees = () => {
    const salary = n => `<span style="font-size:13px;font-weight:700;color:var(--accent);margin-left:auto;white-space:nowrap">${money(n)}</span>`;
    return block('Your employees', 'Click a person to see everything about them.', stack(
      card('#4caf7d', 'fa-user', 'Nimal Perera', pill('#4caf7d', 'Full Time') + plain('#0001 · Sales · Cashier'), salary(52000))
      + card('#f7a54e', 'fa-user', 'Kamala Silva', pill('#f7a54e', 'Part Time') + plain('#0002 · Kitchen · Cook'), salary(30000))
      + card('#90a4ae', 'fa-user', 'Ruwan Fernando', '<span class="lm-pill" style="background:#dc262618;color:#dc2626"><i class="fa fa-circle-exclamation"></i> Incomplete profile</span>'))
      + chips([['fa-user-tie', 'Full Time', 'Works all the normal hours.'], ['fa-user-clock', 'Part Time', 'Works some of the hours.'], ['fa-circle-exclamation', 'Incomplete profile', 'Added in Settings. Open it and add the ID, bank and salary.']]));
  };
  const onePerson = () => block('What is inside one person', '', chips([
    ['fa-user', 'Personal', 'Address, phone and bank account.'], ['fa-umbrella-beach', 'Leave', 'How many days are left.'], ['fa-clock', 'Attendance', 'A calendar of the month.'],
    ['fa-file-invoice-dollar', 'Bills', 'Bills that belong to this person.'], ['fa-key', 'System Access', 'Let this person sign in to the app.'],
  ]));

  // ── 3. Attendance: _attRenderKpis(), _attRecordTable() ────────────────────
  const attendance = () => {
    const kpi = (icon, color, label, value, sub) => `<div class="att-kpi" style="--kpi-c:${color}"><div class="att-kpi-top"><span class="att-kpi-icon" style="background:${color}1a;color:${color}"><i class="fa ${icon}"></i></span><span class="att-kpi-label">${label}</span></div><div class="att-kpi-val">${value}</div><div class="att-kpi-sub">${sub}</div></div>`;
    const person = (letters, color, name, sub) => `<td><div class="att-emp"><span class="att-avatar" style="background:${color}">${letters}</span><div><div class="att-emp-name">${name}</div><div class="att-emp-sub">${sub}</div></div></div></td>`;
    const status = (color, icon, text) => `<td><span class="att-status" style="background:${color}18;color:${color}"><i class="fa ${icon}"></i> ${text}</span></td>`;
    const time = (text, plan, late) => `<td class="att-time${late ? ' is-late' : ''}">${text}<small>sched. ${plan}</small></td>`;
    const worked = (text, pct, color) => `<td class="num"><b>${text}</b><div class="att-bar"><span style="width:${pct}%;background:${color}"></span></div></td>`;
    return block('Who came to work', 'Click a card at the top to see only those people.', screen(`<div class="tgd-pad"><div class="att-kpis">
          ${kpi('fa-users', '#2563eb', 'Employees', 4, '1 day recorded')}${kpi('fa-user-check', '#16a34a', 'Present', 2, '50% of records')}${kpi('fa-umbrella-beach', '#0d9488', 'On leave', 1, '1 paid · 0 unpaid')}${kpi('fa-user-xmark', '#dc2626', 'Absent', 1, '25% of records')}</div>
        <div class="att-table-card"><table class="att-table"><thead><tr><th>Employee</th><th>Status</th><th>Check in</th><th>Check out</th><th>Worked</th><th>Flags</th></tr></thead><tbody>
          <tr class="att-row" style="--row-c:#16a34a">${person('NP', '#2563eb', 'Nimal Perera', '#0001 · Sales')}${status('#16a34a', 'fa-user-check', 'Present')}${time('9:20 AM', '9:00 AM', true)}${time('6:20 PM', '5:00 PM')}${worked('9h', 100, '#16a34a')}<td><div class="att-flags"><span class="att-flag late">Late 20m</span><span class="att-flag ot">OT 1h</span></div></td></tr>
          <tr class="att-row" style="--row-c:#16a34a">${person('KS', '#0d9488', 'Kamala Silva', '#0002 · Kitchen')}${status('#16a34a', 'fa-user-check', 'Present')}${time('8:55 AM', '9:00 AM')}<td class="att-time">-</td><td class="num">-</td><td><div class="att-flags"><span class="att-flag missing">No check-out</span></div></td></tr>
          <tr class="att-row is-off" style="--row-c:#dc2626">${person('RF', '#7c3aed', 'Ruwan Fernando', '#0003 · Stores')}${status('#dc2626', 'fa-user-xmark', 'Absent')}<td colspan="4"><span class="att-offnote" style="color:#dc2626"><i class="fa fa-circle-exclamation"></i>No check-in on a scheduled work day</span></td></tr>
        </tbody></table></div></div>`)
      + chips([['fa-clock tgd-warn', 'Late', 'Came after the start time.'], ['fa-bolt', 'OT', 'Overtime. Worked longer than planned.'], ['fa-triangle-exclamation', 'No check-out', 'The person did not check out.']]));
  };
  const csv = () => block('The file from your fingerprint machine', 'The file needs these three columns.', screen(`<div class="tgd-pad"><table class="att-table"><thead><tr><th>employee_id</th><th>check_in</th><th>check_out</th></tr></thead><tbody>
      <tr><td>0001</td><td>2026-09-03 09:00</td><td>2026-09-03 17:30</td></tr><tr><td>0002</td><td>2026-09-03 09:05</td><td>2026-09-03 17:00</td></tr></tbody></table></div>`));

  // ── 4. Leave: buildLeaveListCard(), buildEmpLeaveBalanceCard() ────────────
  const leave = () => {
    const line = (color, name, type, when, days, state, acts) => card(color, 'fa-umbrella-beach', name, pill(color, type) + plain(`<i class="fa fa-calendar"></i> ${when}`) + plain(days) + state, `<div class="lv-act">${acts}</div>`);
    const buttons = '<button type="button" class="lv-act-btn approve"><i class="fa fa-check"></i> Approve</button><button type="button" class="lv-act-btn reject"><i class="fa fa-xmark"></i> Reject</button>';
    return block('Leave of your team', 'Open Attendance, then click Leave at the top.', stack(
      line('#0d9488', 'Nimal Perera', 'Annual', `${day(5)} - ${day(6)}`, '2 days', pill('#d97706', '<i class="fa fa-clock"></i> Pending'), buttons)
      + line('#e11d48', 'Kamala Silva', 'Sick', day(0), '1 day', pill('#16a34a', '<i class="fa fa-circle-check"></i> Approved'), ''))
      + chips([['fa-umbrella-beach', 'Annual, Casual, Sick', 'The days are taken from what the person has left.'], ['fa-hourglass-half', 'Short Leave', 'Only a short time, such as 1 hour.'], ['fa-circle-minus', 'Unpaid', 'A day without pay.']]));
  };
  const daysLeft = () => block('Days left', 'Open a person, then click Leave.', sum('', [['Annual leave for one year', '14 days'], ['Taken', '- 4 days'], ['Left', '10 days']]));
  const rules = () => block('Leave rules', 'How many days people get in one year.', stack(
    card('#0d9488', 'fa-umbrella-beach', 'Office staff', pill('#d97706', '<i class="fa fa-star"></i> Default') + pill('#0d9488', '14 annual') + pill('#0284c7', '7 casual') + pill('#e11d48', '7 sick') + pill('#7c3aed', '2 short/month · 1h 30m') + pill('#64748b', 'Half-day'))));

  // ── 5. Payroll rules: renderRulesTab() ────────────────────────────────────
  const ruleSet = () => {
    const line = (color, bg, icon, name, code, badge, type, mode) => `<tr class="pr-rule-row"><td class="pr-rule-accent" style="background:${color}"></td><td class="pr-rule-icon-cell"><div class="pr-rule-icon" style="background:${bg};color:${color}"><i class="fa ${icon}"></i></div></td>
        <td class="pr-rule-name">${name}<small>${code}</small></td><td class="pr-rule-badges"><span class="inv-badge ${badge}">${type}</span></td><td class="pr-rule-badges"><span class="inv-badge inv-badge-gray">${mode}</span></td></tr>`;
    return block('What is in a rule set', 'Each line adds money to the salary or takes money from it.', screen(`<div class="tgd-pad"><table class="pr-rules-table"><thead><tr><th style="width:4px;padding:0"></th><th style="width:36px;padding-right:0"></th><th>Name / Code</th><th>Type</th><th>Mode</th></tr></thead><tbody>
        ${line('#16a34a', '#dcfce7', 'fa-arrow-trend-up', 'Basic salary', 'BASIC_SALARY', 'inv-badge-green', 'Earning', 'Formula')}
        ${line('#d97706', '#fef3c7', 'fa-clock', 'Overtime', 'OVERTIME', 'inv-badge-amber', 'Overtime', 'Formula')}
        ${line('#2563eb', '#dbeafe', 'fa-landmark', 'EPF (Employee)', 'EPF_EMPLOYEE', 'inv-badge-blue', 'Statutory', 'Percentage')}
        ${line('#dc2626', '#fee2e2', 'fa-arrow-trend-down', 'Salary advance', 'SALARY_ADVANCE', 'inv-badge-red', 'Deduction', 'Formula')}</tbody></table></div>`)
      + chips([['fa-arrow-trend-up', 'Earning', 'Money the person gets.'], ['fa-arrow-trend-down', 'Deduction', 'Money you take from the salary.'], ['fa-landmark', 'Statutory', 'What the law says you must take, such as EPF.']]));
  };

  // ── 6. Run payroll: buildPayrollCycleCard(), renderPayrollEmployeesTab() ──
  const cycle = () => {
    const stat = (label, value) => `<div class="lm-stat-block"><span class="lm-stat-block-label">${label}</span><span class="lm-stat-block-val">${value}</span></div>`;
    const month = new Date().toLocaleDateString(undefined, { month: 'long', year: 'numeric' });
    const person = (name, code, basic, overtime, off) => `<tr class="inv-row"><td><span class="inv-badge inv-badge-green">computed</span></td><td><strong>${name}</strong><br><span style="font-size:11px;color:var(--text-muted)">${code}</span></td>
        ${[basic, overtime, basic + overtime].map(n => `<td style="text-align:right">${money(n)}</td>`).join('')}<td style="text-align:right;color:#dc2626">${money(off)}</td><td style="text-align:right;color:var(--accent);font-weight:800">${money(basic + overtime - off)}</td><td style="text-align:right"><button type="button" class="btn-secondary" style="font-size:11px;padding:3px 9px"><i class="fa fa-rotate-right"></i> Adjust</button></td></tr>`;
    return block('One month of payroll', '', screen(`<div class="tgd-pad">${card('#2563eb', 'fa-calculator', month, '<span class="inv-badge inv-badge-blue"><i class="fa fa-calculator"></i> Computed</span><span class="inv-badge inv-badge-gray"><i class="fa fa-users"></i> 2 employees</span>', '',
        `<div class="lm-stats-row">${stat('NET PAY', `<span style="color:#16a34a">${money(79440)}</span>`)}${stat('PERIOD', month)}</div>`)}</div>
        <table class="inv-table"><thead><tr><th>Status</th><th>Employee</th>${['Basic', 'Overtime', 'Gross', 'Deductions', 'Net Pay'].map(t => `<th style="text-align:right">${t}</th>`).join('')}<th></th></tr></thead><tbody>${person('Nimal Perera', '0001', 52000, 4000, 4160)}${person('Kamala Silva', '0002', 30000, 0, 2400)}</tbody></table>`)
      + chips([['fa-coins', 'Gross', 'The salary with overtime and allowances.'], ['fa-arrow-trend-down', 'Deductions', 'EPF, tax and advances.'], ['fa-money-bill-wave', 'Net Pay', 'What the person really gets.']]));
  };
  const noPay = () => block('A person missed 2 days', 'Turn on Days without pay in Compute All. The app does this for you.', sum('', [
    ['Basic salary for 26 days', money(52000)], [`2 days without pay x ${money(2000)}`, `- ${money(4000)}`], ['Basic salary for 24 days', money(48000)]]));

  // ── Steps ─────────────────────────────────────────────────────────────────
  const steps = () => [
    {
      label: 'Welcome', icon: 'fa-users', title: 'Welcome to HR',
      lead: 'Your team, their work days and their salaries. This is only a guide - nothing here changes your data.',
      mock: () => order() + tabsScreen(),
      aside: {
        icon: 'fa-book-open', title: 'How to use this guide', lead: 'Each step is about one part of HR. Click a step at the top to jump to it.',
        points: [
          { icon: 'fa-image', b: 'Pictures', s: 'They show an example. You cannot click them.' },
          { icon: 'fa-hand-pointer', b: 'Buttons', s: 'Click a button name in the guide to see how to use it.' },
          { icon: 'fa-user-shield', b: 'Your access', s: 'You only see the parts you can open.' },
        ],
        tip: 'Open this guide again any time with the round ? button on the right of the tabs, or Guide in the ribbon.',
      },
    },
    {
      show: can('employees'), label: 'Employees', icon: 'fa-users', group: 'People', title: 'Add your people',
      lead: 'Add each person once. Leave, attendance and payroll all use this list.',
      mock: () => employees() + onePerson(),
      items: [
        { id: 'rb-employees', icon: 'fa-user-plus', name: 'Add Employee', what: 'Add a new person.',
          how: ['Click Employees, then Add Employee.', 'Enter the personal details and the start date.', 'Choose the job title, the department and the type of work.', 'Enter the salary and the bank account, then save.'], next: 'The person is in the list, and in the next payroll.' },
        { icon: 'fa-pen', name: 'Change details', what: 'A new phone number, address or bank account.',
          how: ['Click the person.', 'Open the Personal tab.', 'Click the pencil next to the line you want to change.'], next: 'Only that line changes.' },
        { id: 'rb-departments', show: can('departments'), icon: 'fa-sitemap', name: 'Departments', what: 'Groups of people, such as Sales or Kitchen.',
          how: ['Click Departments, then Add Department.', 'Enter the name and save.', 'Click a department to see its people and payroll.'], next: 'You can choose it when you add a person.' },
        { id: 'rb-positions', show: can('positions'), icon: 'fa-id-badge', group: 'Compensation', name: 'Positions', what: 'Job titles, such as Cashier or Cook.',
          how: ['Click Positions, then Add Position.', 'Enter the name.', 'Choose a leave rule for this job, or keep the default one.'], next: 'Everyone with this job title gets that leave rule.' },
      ],
      aside: {
        icon: 'fa-lightbulb', title: 'Good to know', lead: 'Answers to common questions.',
        points: [
          { icon: 'fa-hashtag', b: 'Employee ID', s: 'Use the same ID as in your fingerprint machine. Then attendance finds the person.' },
          { icon: 'fa-key', b: 'Can they sign in?', s: 'Only when you allow it. Open the person, then System Access.' },
          { icon: 'fa-trash', b: 'No delete button?', s: 'A position that people have shows In use. Move the people first.' },
        ],
        tip: 'Add departments and positions first. Then adding people is much faster.',
      },
    },
    {
      show: can('attendance'), label: 'Attendance', icon: 'fa-clock', group: 'Compensation', title: 'See who came to work',
      lead: 'Upload the file from your fingerprint machine. The app finds late, absent and overtime for you.',
      mock: () => attendance() + csv(),
      items: [
        { id: 'rb-attendance', icon: 'fa-file-arrow-up', name: 'Upload CSV', what: 'Bring in the times from a file.',
          how: ['Click Attendance, then Upload CSV.', 'Click Download Sample CSV to see how the file must look.', 'Choose your file and check the rows.', 'Click Import.'], next: 'The people and their times are in the list.' },
        { icon: 'fa-user-xmark', name: 'Check missing', what: 'Find people with no times on a work day.',
          how: ['Click Check missing and choose the dates.', 'For each day choose leave or absent.', 'Click Apply.'], next: 'Every work day has an answer.' },
        { icon: 'fa-file-export', name: 'Export', what: 'Save the list as a file.',
          how: ['Choose the dates.', 'Choose Daily or By employee.', 'Click Export.'], next: 'You can open the CSV file in Excel.' },
      ],
      legend: { title: 'What the colours mean', rows: [
        { color: '#16a34a', name: 'Present', text: 'The person came to work.' },
        { color: '#0d9488', name: 'On leave', text: 'You approved a day off.' },
        { color: '#dc2626', name: 'Absent', text: 'The person did not come and has no leave.' },
      ] },
      aside: {
        icon: 'fa-lightbulb', title: 'Good to know', lead: 'Make the list easy to read.',
        points: [
          { icon: 'fa-users', b: 'By employee', s: 'One line for each person, with all days of the month added up.' },
          { icon: 'fa-calendar', b: 'Dates', s: 'Click Today, This week or This month, or choose your own dates.' },
          { icon: 'fa-hand-pointer', b: 'One day', s: 'Click a row to see everything about that day.' },
        ],
        tip: 'Upload the file every week. Then the end of the month is easy.',
      },
    },
    {
      show: can('attendance'), label: 'Leave', icon: 'fa-umbrella-beach', group: 'Compensation', title: 'Give and approve leave',
      lead: 'The app counts the days and tells you how many are left.',
      mock: () => leave() + daysLeft() + (leaveRules() ? rules() : ''),
      items: [
        { icon: 'fa-plus', name: 'Give Leave', what: 'Add a day off for a person.',
          how: ['Open Attendance, then Leave, and click Give Leave.', 'Choose the person. You see the days left.', 'Choose the type, and a full day or a half day.', 'Choose the dates and Approve now, then save.'], next: 'The days show as leave in Attendance.' },
        { icon: 'fa-check', name: 'Approve or Reject', what: 'Answer a leave that waits.',
          how: ['Click Pending.', 'Click Approve or Reject.'], next: 'Days are taken only when you approve.' },
        { id: 'rb-leave-rules', show: leaveRules(), icon: 'fa-umbrella-beach', name: 'Leave Rules', what: 'How many days people get.',
          how: ['Click Leave Rules, then Add Leave Rule.', 'Enter the annual, casual and sick days.', 'Allow half days or short leave if you want.', 'Save. Then choose it in Positions.'], next: 'People without their own rule get the default one.' },
      ],
      aside: {
        icon: 'fa-lightbulb', title: 'Good to know', lead: 'Answers to common questions.',
        points: [
          { icon: 'fa-circle-half-stroke', b: 'Half day', s: 'Choose Half day, then the morning or the afternoon.' },
          { icon: 'fa-clock', b: 'Save as pending', s: 'Use it when another person must approve.' },
          { icon: 'fa-star', b: 'Default rule', s: 'It is for everyone whose position has no own rule.' },
        ],
        tip: 'Is a person missing without leave? Use Check missing in Attendance.',
      },
    },
    {
      show: can('rule-sets'), label: 'Payroll rules', icon: 'fa-sliders', group: 'Compensation', title: 'Tell the app how to count salaries',
      lead: 'You do this once. The easy way is to install a template.',
      mock: () => block('From start to end', '', path([['fa-wand-magic-sparkles', 'Install Template'], ['fa-sliders', 'Check the rules'], ['fa-circle-check', 'Ready for payroll']])) + ruleSet(),
      items: [
        { icon: 'fa-wand-magic-sparkles', name: 'Install Template', what: 'A ready set of rules for your country.',
          how: ['Open the Rule Sets tab.', 'Click Install Template.', 'Choose a template and click Install.'], next: 'You have a new rule set with all rules in it.' },
        { icon: 'fa-plus', name: 'Add Rule', what: 'Add one more line, such as a bonus.',
          how: ['Click your rule set, then Add Rule.', 'Enter a short code and the name.', 'Choose Earning or Deduction.', 'Choose Fixed Amount or Percentage and save.'], next: 'It counts the next time you compute the payroll.' },
        { show: can('allowance-types'), icon: 'fa-coins', name: 'Allowance Types', what: 'Extra money, such as food or travel.',
          how: ['Open the Allowance Types tab.', 'Click Add Allowance Type and enter the name.'], next: 'The name is in your list.' },
      ],
      aside: {
        icon: 'fa-triangle-exclamation', title: 'Be careful', lead: 'These rules change what people are paid.',
        points: [
          { icon: 'fa-scale-balanced', b: 'Ask your accountant', s: 'Let them check the rules one time before the first payroll.' },
          { icon: 'fa-calendar', b: 'Effective from', s: 'The rules count for salaries from this date.' },
          { icon: 'fa-star', b: 'Default', s: 'You can make one rule set the normal one.' },
        ],
        tip: 'Do not know what to choose? Install a template first and change it later.',
      },
    },
    {
      show: can('payroll'), label: 'Run payroll', icon: 'fa-money-check-dollar', group: 'Compensation', title: 'Pay your team',
      lead: 'Do these steps at the end of every month.',
      mock: () => block('From start to end', 'You cannot change anything after Finalize.', path([['fa-plus', 'New Cycle'], ['fa-calculator', 'Compute All'], ['fa-rotate-right', 'Adjust'], ['fa-lock', 'Finalize', true], ['fa-money-bill-transfer', 'Record Payment']])) + cycle() + noPay(),
      items: [
        { id: 'rb-hr-payroll', icon: 'fa-plus', name: 'New Cycle', what: 'Start the payroll of one month.',
          how: ['Click Payroll, then New Cycle.', 'Choose the year and the month.', 'Choose the rule set and save.'], next: 'The new month is in the list.' },
        { icon: 'fa-calculator', name: 'Compute All', what: 'Count the salary of every person.',
          how: ['Open the month and click Compute All.', 'Days without pay takes absent days and unpaid leave off the salary.', 'Turn on Overtime if you pay the overtime hours in Attendance.', 'Click Compute All in the window.'], next: 'You see all salaries in the Employees tab.' },
        { icon: 'fa-rotate-right', name: 'Adjust', what: 'Different days, overtime or an advance for one person.',
          how: ['Open the Employees tab of the month.', 'Click Adjust next to the person.', 'Type only what is different, such as a salary advance.', 'Click Recompute.'], next: 'Only this person changes. Your numbers stay when you click Compute All again.' },
        { icon: 'fa-lock', name: 'Finalize', what: 'Lock the month.',
          how: ['Check every net pay first.', 'Open the Overview tab and click Finalize.'], next: 'Nobody can change this month any more.' },
        { icon: 'fa-money-bill-transfer', name: 'Record Payment', what: 'Record that you paid the salaries.',
          how: ['Click Record Payment. It shows after Finalize.', 'Choose the account the money comes from.', 'Save.'], next: 'The money goes out of that account in the app, and the month shows Paid.' },
        { id: 'rb-hr-refresh', show: hasButton('rb-hr-refresh'), icon: 'fa-arrows-rotate', group: 'Data', name: 'Refresh', what: 'Loads the page again.',
          how: ['Click Refresh when another person changed something.'], next: 'You see the newest list.' },
      ],
      aside: {
        icon: 'fa-triangle-exclamation', title: 'Be careful', lead: 'Two things people often miss.',
        points: [
          { icon: 'fa-user-xmark', b: 'Days with no record', s: 'They are not taken off the salary. Use Check missing in Attendance first.' },
          { icon: 'fa-clock', b: 'Changed Attendance?', s: 'Click Compute All again before you finalize.' },
          { icon: 'fa-table-columns', b: 'Salary Sheet', s: 'All numbers of the month in one table.' },
        ],
        tip: 'You are ready! Need this again? Click the round ? button on the right of the HR tabs.',
      },
    },
  ];

  add('hr', { title: 'HR Guide', brandIcon: 'fa-users', steps });
})();
