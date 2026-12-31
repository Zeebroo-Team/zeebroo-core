/* ══════════════════════════════════════════════════════════════════════════
   My Projects guide - the text and the example pictures of the tab guide.
   The window is js/restaurant-guide.js, the shared parts are js/guide-parts.js. Load after guide-parts.js
   and before restaurant-guide.js. The pictures use the HTML classes of the real pages (app.js, mp*).
   When the HTML or a text of a page changes, change it here too.
   ══════════════════════════════════════════════════════════════════════════ */
(() => {
  'use strict';
  const { add, day, hasButton, num, block, screen, parts, chips } = window.GuideParts;

  const level = name => `<span class="pm-priority pm-priority--${name}">${name}</span>`;

  // ── 1. Welcome ────────────────────────────────────────────────────────────
  const TABS = [
    ['rb-mp-overview', 'fa-house', 'Overview', 'Your week in one look.'], ['rb-mp-tasks', 'fa-list-check', 'My Tasks', 'All your tasks in a list.'], ['rb-mp-board', 'fa-table-columns', 'Kanban Board', 'The same tasks in columns.'],
    ['rb-mp-calendar', 'fa-calendar-days', 'Calendar', 'The same tasks by date.'], ['rb-mp-inbox', 'fa-inbox', 'Inbox', 'Messages with your team.'], ['rb-mp-achievements', 'fa-trophy', 'My Achievements', 'What you finished.'],
  ];
  const tabsScreen = () => {
    const list = TABS.filter(([id]) => hasButton(id));
    return block('The parts of the screen', 'You only see work that is given to you.', screen(`<div class="fin-subnav">${list.map(([, icon, text], i) => `<button type="button" class="fin-subnav-btn${i ? '' : ' active'}"><i class="fa ${icon}"></i> ${text}</button>${num(i + 1)}`).join('')}</div>`) + parts(list.map(([, , title, text]) => [title, text])));
  };
  const week = () => {
    const now = new Date(), start = now.getDate() - ((now.getDay() + 6) % 7);
    const counts = [1, 0, 2, 1, 3, 0, 0];
    return block('Your week', 'The blue day is today. Click a day to see its tasks.', screen(`<div class="tgd-pad"><div class="mp-week">${counts.map((n, i) => {
      const d = new Date(now.getFullYear(), now.getMonth(), start + i), today = d.toDateString() === now.toDateString();
      return `<div class="mp-week-day${today ? ' is-today' : ''}"><span class="mp-week-dow">${d.toLocaleDateString('en', { weekday: 'short' })}</span><span class="mp-week-num">${d.getDate()}</span><span class="mp-week-cnt">${n ? `${n} task${n > 1 ? 's' : ''}` : '-'}</span></div>`;
    }).join('')}</div></div>`));
  };

  // ── 2. My Tasks ───────────────────────────────────────────────────────────
  const list = () => {
    const row = (done, title, project, prio, due, late, color, stage) => `<tr class="mp-task-row" style="--st:${color}"><td><i class="mp-check${done ? ' mp-check--done fa' : ' fa-regular'} fa-circle${done ? '-check' : ''}"></i></td><td><b>${title}</b></td><td>${project}</td><td>${level(prio)}</td><td${late ? ' style="color:#dc2626"' : ''}>${due}</td>
        <td><button type="button" class="mp-status-pill"><span class="mp-status-pill-dot"></span><span class="mp-status-pill-label">${stage}</span><i class="fa fa-chevron-down mp-status-pill-caret"></i></button></td></tr>`;
    return block('Your tasks', '', screen(`<table class="po-table" style="width:100%"><thead><tr><th></th><th>Task</th><th>Project</th><th>Priority</th><th>Due</th><th>Stage</th></tr></thead><tbody>${row(false, 'Send the price list', 'New website', 'high', day(-1), true, '#9ca3af', 'To Do')}${row(false, 'Design the home page', 'New website', 'normal', day(2), false, '#3b82f6', 'In Progress')}${row(true, 'Buy the domain', 'New website', 'low', day(-3), false, '#22c55e', 'Done')}</tbody></table>`)
      + chips([['fa-circle-check', 'Circle', 'Click it when the task is done.'], ['fa-chevron-down', 'Stage', 'Click it to move the task on.'], ['fa-calendar tgd-warn', 'Red date', 'The task is late.']]));
  };

  // ── 3. Board and calendar ─────────────────────────────────────────────────
  const ways = () => {
    const card = (title, prio, due) => `<div class="pm-task-card"><div class="pm-task-card-title">${title}</div><div class="pm-task-card-meta">${level(prio)}<span class="pm-task-card-due">${due}</span></div></div>`;
    const col = (name, dot, cards) => `<div class="pm-kanban-col"><div class="pm-kanban-col-head"><span class="pm-col-dot pm-col-dot--${dot}"></span>${name}<span class="pm-col-count">${cards.length}</span></div><div class="pm-kanban-cards">${cards.join('')}</div></div>`;
    return block('Kanban Board', 'Drag a card to the next column.', screen(`<div class="pm-kanban-wrap">${col('To Do', 'todo', [card('Send the price list', 'high', day(1))])}${col('In Progress', 'in-progress', [card('Design the home page', 'normal', day(2))])}${col('Done', 'done', [card('Buy the domain', 'low', day(-3))])}</div>`));
  };
  const calendar = () => block('Calendar', '', chips([['fa-calendar-days', 'Month, Week, Agenda', 'Choose how you want to see the dates.'], ['fa-hand-pointer', 'Click a day', 'See the tasks of that day.'], ['fa-computer-mouse', 'Double-click a day', 'Add a task on that day.']]));

  // ── 4. Inbox ──────────────────────────────────────────────────────────────
  const inbox = () => {
    const row = (unread, star, from, when, subject, text) => `<div class="mp-ib-row${unread ? ' is-unread' : ''}"><label class="mp-ib-row-check"><input type="checkbox"></label><span class="mp-ib-row-star${star ? ' is-on' : ''}"><i class="fa${star ? '' : '-regular'} fa-star"></i></span><div class="mp-ib-row-from">${from}</div><div class="mp-ib-row-time">${when}</div><div class="mp-ib-row-line"><span class="mp-ib-row-subj">${subject}</span><span class="mp-ib-row-snip">- ${text}</span></div></div>`;
    return block('Messages', 'Bold means you did not read it yet.', screen(`${row(true, false, 'Kamala Silva', '10:20', 'Texts for the home page', 'Can you check these today?')}${row(false, true, 'Nimal Perera', day(-1), 'New photos', 'I put the photos in the task.')}`)
      + chips([['fa-star', 'Star', 'Keep an important message easy to find.'], ['fa-box-archive', 'Archive', 'Take a finished message out of the list.'], ['fa-paperclip', 'Clip', 'Send a file too.']]));
  };

  // ── 5. Achievements ───────────────────────────────────────────────────────
  const wins = () => {
    const stat = (cls, icon, value, label) => `<div class="mp-ach-stat mp-ach-stat--${cls}"><span class="mp-ach-stat-icon"><i class="fa ${icon}"></i></span><div class="mp-ach-stat-body"><div class="mp-ach-stat-value">${value}</div><div class="mp-ach-stat-label">${label}</div></div></div>`;
    const badge = (ok, icon, name, text) => `<div class="mp-ach-badge${ok ? ' is-earned' : ''}"><span class="mp-ach-badge-icon"><i class="fa ${icon}"></i></span><div class="mp-ach-badge-name">${name}</div><div class="mp-ach-badge-prog">${text}</div></div>`;
    return block('What you did', '', screen(`<div class="tgd-pad tgd-stack"><div class="mp-ach-stats">${stat('done', 'fa-circle-check', 14, 'Tasks completed')}${stat('ontime', 'fa-clock', '92%', 'On time')}${stat('streak', 'fa-fire', '3 days', 'In a row')}</div>
        <div class="mp-ach-badges">${badge(true, 'fa-seedling', 'First win', 'Earned')}${badge(true, 'fa-check-double', 'Getting it done', 'Earned')}${badge(false, 'fa-bolt', 'Task crusher', '14 / 25')}${badge(false, 'fa-layer-group', 'Team player', '2 / 3')}</div></div>`));
  };

  // ── Steps ─────────────────────────────────────────────────────────────────
  const steps = () => [
    {
      label: 'Welcome', icon: 'fa-user-check', title: 'Welcome to My Projects',
      lead: 'All your own work in one place. This is only a guide - nothing here changes your data.',
      mock: () => tabsScreen() + week(),
      aside: {
        icon: 'fa-book-open', title: 'How to use this guide', lead: 'Each step is about one part of My Projects. Click a step at the top to jump to it.',
        points: [
          { icon: 'fa-image', b: 'Pictures', s: 'They show an example. You cannot click them.' },
          { icon: 'fa-hand-pointer', b: 'Buttons', s: 'Click a button name in the guide to see how to use it.' },
          { icon: 'fa-user-shield', b: 'Your access', s: 'You only see the parts you can open.' },
        ],
        tip: 'Open this guide again any time with the round ? button on the right of the tabs, or Guide in the ribbon.',
      },
    },
    {
      show: hasButton('rb-mp-tasks'), label: 'My Tasks', icon: 'fa-list-check', group: 'My Projects', title: 'Do your tasks',
      lead: 'Start with the late ones, then today.',
      mock: list,
      items: [
        { id: 'rb-mp-tasks', icon: 'fa-list-check', name: 'My Tasks', what: 'See your work and mark it done.',
          how: ['Click My Tasks.', 'Choose Due Today or Overdue at the top.', 'Click the circle when a task is done.'], next: 'Your manager sees it in the project at once.' },
        { id: 'rb-mp-new-task', show: hasButton('rb-mp-new-task'), icon: 'fa-plus', group: 'Tasks', name: 'New Task', what: 'Add a task to one of your projects.',
          how: ['Click New Task.', 'Choose the project and enter a title.', 'Add a priority and a due date.', 'Save it.'], next: 'It is in your list and in the project.' },
      ],
      aside: {
        icon: 'fa-lightbulb', title: 'Good to know', lead: 'Small things that help.',
        points: [
          { icon: 'fa-trash', b: 'Delete a task', s: 'If it is not your own task, the owner must say yes first.' },
          { icon: 'fa-circle-question', b: 'List is empty?', s: 'Nobody gave you a task yet. Ask your manager.' },
        ],
        tip: 'Move the stage when you start. Then your team knows.',
      },
    },
    {
      show: hasButton('rb-mp-board') || hasButton('rb-mp-calendar'), label: 'Board', icon: 'fa-table-columns', group: 'My Projects', title: 'See your work another way',
      lead: 'The same tasks. Use the one you like.',
      mock: () => (hasButton('rb-mp-board') ? ways() : '') + (hasButton('rb-mp-calendar') ? calendar() : ''),
      items: [
        { id: 'rb-mp-board', show: hasButton('rb-mp-board'), icon: 'fa-table-columns', name: 'Kanban Board', what: 'Move tasks with the mouse.',
          how: ['Click Kanban Board.', 'Drag a card to the next column.'], next: 'The stage changes in My Tasks too.' },
        { id: 'rb-mp-calendar', show: hasButton('rb-mp-calendar'), icon: 'fa-calendar-days', name: 'Calendar', what: 'See what must be ready, and when.',
          how: ['Click Calendar.', 'Choose Month, Week or Agenda.', 'Click a day to see its tasks.'], next: 'Red tasks are late.' },
      ],
      aside: {
        icon: 'fa-lightbulb', title: 'Which one?', lead: 'All of them show the same tasks.',
        points: [
          { icon: 'fa-table-columns', b: 'Board', s: 'Best to move work on.' },
          { icon: 'fa-calendar-days', b: 'Calendar', s: 'Best to plan your week.' },
        ],
        tip: 'Too much on one day? Tell your manager early.',
      },
    },
    {
      show: hasButton('rb-mp-inbox'), label: 'Inbox', icon: 'fa-inbox', group: 'My Projects', title: 'Write to your team',
      lead: 'Messages stay with the project, so nothing gets lost.',
      mock: inbox,
      items: [
        { id: 'rb-mp-inbox', icon: 'fa-pen', name: 'Write a message', what: 'Send it to people in your projects.',
          how: ['Click Inbox, then Compose.', 'Choose the people.', 'Choose the project, if it is about one.', 'Write your message and send it.'], next: 'The answer comes to the same Inbox.' },
      ],
      aside: {
        icon: 'fa-lightbulb', title: 'Good to know', lead: 'About the Inbox.',
        points: [
          { icon: 'fa-users', b: 'Who can I write to?', s: 'People who are in a project with you.' },
          { icon: 'fa-envelope', b: 'Not email', s: 'These messages stay in the app. For email, use the Mail tab.' },
        ],
        tip: 'The number on Inbox shows how many messages you did not read.',
      },
    },
    {
      show: hasButton('rb-mp-achievements'), label: 'Achievements', icon: 'fa-trophy', group: 'My Projects', title: 'See what you did',
      lead: 'Badges come when you finish tasks.',
      mock: wins,
      items: [
        { id: 'rb-mp-achievements', icon: 'fa-trophy', name: 'My Achievements', what: 'Your finished tasks and badges.',
          how: ['Click My Achievements.', 'Look at the badges to see what comes next.'], next: 'Finish tasks on time to get more.' },
      ],
      aside: {
        icon: 'fa-award', title: 'How to get badges', lead: 'Some of them.',
        points: [
          { icon: 'fa-seedling', b: 'First win', s: 'Finish 1 task.' },
          { icon: 'fa-stopwatch', b: 'Punctual', s: 'Finish 10 tasks on time.' },
          { icon: 'fa-layer-group', b: 'Team player', s: 'Finish tasks in 3 projects.' },
        ],
        tip: 'You are ready! Need this again? Click the round ? button on the right of the My Projects tabs.',
      },
    },
  ];

  add('my-projects', { title: 'My Projects Guide', brandIcon: 'fa-user-check', steps });
})();
