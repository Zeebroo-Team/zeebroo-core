/* ══════════════════════════════════════════════════════════════════════════
   Project Management guide - the text and the example pictures of the tab guide.
   The window is js/restaurant-guide.js, the shared parts are js/guide-parts.js. Load after guide-parts.js
   and before restaurant-guide.js. The pictures use the HTML classes of the real pages (app.js, pm*).
   When the HTML or a text of a page changes, change it here too.
   ══════════════════════════════════════════════════════════════════════════ */
(() => {
  'use strict';
  const { add, day, hasButton, num, block, screen, parts, path, chips } = window.GuideParts;

  const bar = pct => `<div class="pm-progress-bar-wrap"><div class="pm-progress-bar-fill" style="width:${pct}%"></div></div><span class="pm-progress-pct">${pct}%</span>`;
  const level = (name, text = name) => `<span class="pm-priority pm-priority--${name}">${text}</span>`;
  const task = (title, prio, who, due) => `<div class="pm-task-card"><div class="pm-task-card-title">${title}</div><div class="pm-task-card-meta">${level(prio)}<span class="pm-task-card-assign"><i class="fa fa-user" style="margin-right:2px"></i>${who}</span><span class="pm-task-card-due">${due}</span></div></div>`;

  // ── 1. Welcome ────────────────────────────────────────────────────────────
  const words = () => block('Four words to know', '', chips([
    ['fa-folder-open', 'Project', 'A big job, such as a new website.'], ['fa-list-check', 'Task', 'One small piece of work in it.'], ['fa-table-columns', 'Stage', 'How far a task is, such as To Do or Done.'], ['fa-flag', 'Milestone', 'A part of the project with its own dates.'],
  ]));
  const order = () => block('From start to end', '', path([['fa-folder-plus', 'New project'], ['fa-users', 'Add the team'], ['fa-list-check', 'Add tasks'], ['fa-arrows-left-right', 'Move them on'], ['fa-circle-check', 'Completed']]));

  // ── 2. Projects: the project cards ────────────────────────────────────────
  const cards = () => {
    const card = (color, name, client, status, statusText, prio, due, pct, tasks) => `<div class="pm-project-card"><div class="pm-project-card--color-bar" style="background:${color}"></div><div class="pm-project-card-header"><div class="pm-project-card-name">${name}</div><span class="pm-status pm-status--${status}">${statusText}</span></div>
        <div class="pm-project-card-meta"><span class="pm-project-card-client"><i class="fa fa-user"></i> ${client}</span>${level(prio)}<span class="pm-task-card-due">${due}</span></div><div class="pm-project-card-progress">${bar(pct)}</div><div class="pm-task-count">${tasks}</div></div>`;
    return block('Your projects', 'Click a card to open the project.', screen(`<div class="tgd-pad tgd-three">${card('#2563eb', 'New website', 'ABC Stores', 'active', 'Active', 'high', day(20), 60, '6 / 10 tasks')}${card('#f59e0b', 'Shop repair', 'In-house', 'on_hold', 'On hold', 'normal', day(45), 25, '2 / 8 tasks')}${card('#16a34a', 'Staff training', 'In-house', 'completed', 'Completed', 'low', day(-5), 100, '5 / 5 tasks')}</div>`));
  };
  const kinds = () => block('Two kinds of project', '', chips([['fa-user', 'Customer', 'Work you do for a customer.'], ['fa-building', 'In-house', 'Work for your own business.']]));

  // ── 3. Inside a project ───────────────────────────────────────────────────
  const inside = () => block('Inside a project', '', screen(`<div class="tgd-pad">${['Dashboard', 'Assignment', 'Board', 'Task', 'My Task'].map((text, i) => `<button type="button" class="inv-tab${i ? '' : ' active'}">${text}</button>${num(i + 1)}`).join('')}</div>`)
    + parts([['Dashboard', 'A short look at the project.'], ['Assignment', 'The people who work on it.'], ['Board', 'Every task, in columns.'], ['Task', 'Every task, in milestones.'], ['My Task', 'Only your own tasks.']]));

  // ── 4. Board ──────────────────────────────────────────────────────────────
  const board = () => {
    const col = (name, dot, list) => `<div class="pm-kanban-col"><div class="pm-kanban-col-head"><span class="pm-col-dot pm-col-dot--${dot}"></span>${name}<span class="pm-col-count">${list.length}</span></div><div class="pm-kanban-cards">${list.join('')}</div></div>`;
    return block('The board', 'Drag a card to the next column when the work moves on.', screen(`<div class="pm-kanban-wrap">${col('To Do', 'todo', [task('Write the texts', 'normal', 'Kamala', day(6)), task('Take photos', 'low', 'Sahan', day(9))])}${col('In Progress', 'in-progress', [task('Design the home page', 'high', 'Nimal', day(2))])}${col('Done', 'done', [task('Buy the domain', 'normal', 'Nimal', day(-3))])}</div>`)
      + chips([['fa-plus', 'Add Stage', 'Make your own column.'], ['fa-bolt', 'Lightning', 'Mark a task complete by itself when it enters the column.'], ['fa-paperclip', 'Clip', 'Files of the task.']]));
  };

  // ── 5. Milestones ─────────────────────────────────────────────────────────
  const milestones = () => {
    const row = (n, state, label, name, period, pct) => `<div class="pm-ms-group pm-ms-group--${state} collapsed"><div class="pm-ms-head"><span class="pm-ms-num">${n}</span><div class="pm-ms-titlewrap"><div class="pm-ms-name">${name}</div><div class="pm-ms-period"><i class="fa fa-calendar"></i> ${period}</div></div><span class="pm-ms-state">${label}</span><div class="pm-ms-prog">${bar(pct)}</div></div></div>`;
    return block('Milestones', 'Cut a big project into parts. Each part has its own dates and tasks.', screen(`<div class="tgd-pad">${row(1, 'completed', 'Completed', 'Plan', `${day(-20)} - ${day(-8)}`, 100)}${row(2, 'active', 'In Progress', 'Design', `${day(-7)} - ${day(7)}`, 50)}${row(3, 'upcoming', 'Upcoming', 'Go live', `${day(8)} - ${day(20)}`, 0)}</div>`)
      + chips([['fa-list', 'By Milestone', 'The tasks of every part.'], ['fa-chart-gantt', 'Timeline', 'The dates of every part, side by side.']]));
  };

  // ── Steps ─────────────────────────────────────────────────────────────────
  const steps = () => [
    {
      label: 'Welcome', icon: 'fa-diagram-project', title: 'Welcome to Project Management',
      lead: 'Plan big jobs and see who does what. This is only a guide - nothing here changes your data.',
      mock: () => words() + order(),
      aside: {
        icon: 'fa-book-open', title: 'How to use this guide', lead: 'Each step is about one part of Project Management. Click a step at the top to jump to it.',
        points: [
          { icon: 'fa-image', b: 'Pictures', s: 'They show an example. You cannot click them.' },
          { icon: 'fa-hand-pointer', b: 'Buttons', s: 'Click a button name in the guide to see how to use it.' },
          { icon: 'fa-user-shield', b: 'Your access', s: 'You only see the parts you can open.' },
        ],
        tip: 'Open this guide again any time with the round ? button on the right of the tabs, or Guide in the ribbon.',
      },
    },
    {
      show: hasButton('rb-pm-all-projects'), label: 'Projects', icon: 'fa-folder-open', group: 'Projects', title: 'Start a project',
      lead: 'One card for every big job.',
      mock: () => cards() + kinds(),
      items: [
        { id: 'rb-pm-new-project', show: hasButton('rb-pm-new-project'), icon: 'fa-folder-plus', name: 'New Project', what: 'Give it a name, a client and dates.',
          how: ['Click New Project.', 'Enter the name.', 'Choose Customer or In-house.', 'Add the dates and priority, then save.'], next: 'The project is in the list. Add your team next.' },
        { id: 'rb-pm-all-projects', icon: 'fa-folder-open', name: 'All Projects', what: 'Find and open a project.',
          how: ['Click All Projects.', 'Search, or use the filters.', 'Click the card.'], next: 'The project opens with its own tabs.' },
      ],
      aside: {
        icon: 'fa-lightbulb', title: 'Good to know', lead: 'Small things that help.',
        points: [
          { icon: 'fa-chart-simple', b: 'Progress', s: 'The bar grows when tasks are done.' },
          { icon: 'fa-pause', b: 'On hold', s: 'Use it when the work stops for some time.' },
        ],
        tip: 'Set the status to Completed when the job is finished.',
      },
    },
    {
      show: hasButton('rb-pm-all-projects'), label: 'Team', icon: 'fa-users', group: 'Projects', title: 'Open a project and add the team',
      lead: 'Add the people first. Then you can give them tasks.',
      mock: inside,
      items: [
        { id: 'rb-pm-all-projects', icon: 'fa-user-plus', name: 'Add the team', what: 'Choose who works on this project.',
          how: ['Open the project.', 'Click Assignment.', 'Click Add Members and choose the people.'], next: 'You can now give tasks to them.' },
      ],
      aside: {
        icon: 'fa-triangle-exclamation', title: 'Name not in the list?', lead: 'When you cannot give a task to somebody.',
        points: [
          { icon: 'fa-users', b: 'Not in the team', s: 'Only team members can get tasks. Add the person in Assignment.' },
          { icon: 'fa-user-check', b: 'My Projects', s: 'Each person sees their own tasks in the My Projects tab.' },
        ],
        tip: 'You can add more people later, any time.',
      },
    },
    {
      show: hasButton('rb-pm-new-task'), label: 'Tasks', icon: 'fa-table-columns', group: 'Tasks', title: 'Add tasks and move them on',
      lead: 'One look at the board tells you where the work is.',
      mock: board,
      items: [
        { id: 'rb-pm-new-task', icon: 'fa-plus', name: 'New Task', what: 'Add one piece of work.',
          how: ['Open the project, then click New Task.', 'Enter a title.', 'Choose the person, priority and due date.', 'Save it.'], next: 'The card is on the board.' },
        { id: 'rb-pm-all-projects', show: hasButton('rb-pm-all-projects'), icon: 'fa-plus', group: 'Projects', name: 'Add Stage', what: 'Make your own column, such as Testing.',
          how: ['Open the project and click Board.', 'Click Add Stage.', 'Enter a name and save.'], next: 'Drag cards into the new column.' },
      ],
      aside: {
        icon: 'fa-lightbulb', title: 'Good to know', lead: 'About the columns.',
        points: [
          { icon: 'fa-trash', b: 'Delete a stage', s: 'Its tasks are not lost. They move to Not Defined.' },
          { icon: 'fa-triangle-exclamation', b: 'Red date', s: 'The task is late.' },
        ],
        tip: 'Keep tasks small. A task of one or two days is easy to follow.',
      },
    },
    {
      show: hasButton('rb-pm-all-projects'), label: 'Milestones', icon: 'fa-flag', group: 'Projects', title: 'Plan with milestones',
      lead: 'Good for projects that take many weeks.',
      mock: milestones,
      items: [
        { id: 'rb-pm-all-projects', icon: 'fa-flag', name: 'New Milestone', what: 'Add one part of the project.',
          how: ['Open the project and click Task.', 'Click New Milestone.', 'Enter a name and the dates, then save.'], next: 'Add tasks to it. The bar shows how much is done.' },
      ],
      aside: {
        icon: 'fa-circle-check', title: 'Every week', lead: 'Five minutes is enough.',
        points: [
          { icon: 'fa-triangle-exclamation', b: 'Late tasks', s: 'Ask what is stopping them.' },
          { icon: 'fa-flag', b: 'Next milestone', s: 'Does everybody have a task?' },
        ],
        tip: 'You are ready! Need this again? Click the round ? button on the right of the Project Management tabs.',
      },
    },
  ];

  add('projects', { title: 'Project Management Guide', brandIcon: 'fa-diagram-project', steps });
})();
