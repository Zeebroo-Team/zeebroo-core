/* ══════════════════════════════════════════════════════════════════════════
   Design guide - the text and the example pictures of the Design tab guide.
   The window is js/restaurant-guide.js, the shared parts are js/guide-parts.js. Load after guide-parts.js
   and before restaurant-guide.js. The pictures use the HTML classes of the real pages (index.html, app.js).
   The editor is its own window (editor.html), so its picture gets its look from css/tab-guides.css.
   When the HTML or a text of a page changes, change it here too.
   ══════════════════════════════════════════════════════════════════════════ */
(() => {
  'use strict';
  const { add, day, hasButton, block, screen, path, chips } = window.GuideParts;

  // ── 1. Welcome ────────────────────────────────────────────────────────────
  const studio = () => {
    const shortcut = (label, text, bg, ink, photo) => `<button type="button" class="dst-shortcut" style="--cat-bg:${bg};--ink:${ink}"><div class="dst-shortcut-text"><span class="dst-shortcut-label">${label}</span><span class="dst-shortcut-desc">${text}</span></div><span class="dst-shortcut-photo-back"></span><span class="dst-shortcut-photo" style="background-image:url('img/design-studio/${photo}.jpg')"></span></button>`;
    return block('What you can make', 'Click a card in Design Studio to start.', screen(`<div class="tgd-pad tgd-three">${shortcut('Letterhead', 'Official document template', '#e3e0fb', '#6366f1', 'letterhead')}${shortcut('Social Media Post', 'Instagram, Facebook &amp; more', '#fbe3ea', '#ec4899', 'social')}${shortcut('Business Card', 'Print-ready card design', '#fdf3d8', '#f59e0b', 'businesscard')}</div>`));
  };
  const order = () => block('From start to end', '', path([['fa-shapes', 'Choose a type'], ['fa-pen', 'Change the text'], ['fa-floppy-disk', 'Save', true], ['fa-download', 'Export'], ['fa-print', 'Print or post it']]));

  // ── 2. New design ─────────────────────────────────────────────────────────
  const sizes = () => block('Which size?', 'Choose one in Preset Size.', `<div class="tgd-screen" inert><div class="tgd-sizes">${[['A4 Letterhead', 42, 60, 'Letters'], ['Instagram Post', 52, 52, 'Posts'], ['Instagram Story', 34, 60, 'Stories'], ['Business Card', 60, 34, 'Cards'], ['Widescreen', 70, 40, 'Screens']].map(([name, w, h, use]) => `<div><i style="width:${w}px;height:${h}px"></i><b>${name}</b><span>${use}</span></div>`).join('')}</div></div>`);
  const two = () => block('Two ways to start', '', chips([['fa-table-cells-large', 'Use a template', 'It is nearly ready. Only change the words and photos.'], ['fa-file', 'Start empty', 'A white page. You make everything.']]));

  // ── 3. Editor: editor.html ────────────────────────────────────────────────
  const editor = () => {
    const tool = (icon, name) => `<div class="tgd-pal"><i class="fa ${icon}"></i><span><b>${name}</b></span></div>`;
    return block('The editor', 'It opens in its own window.', screen(`<div class="tgd-dsbar"><b>Weekend offer</b><span><i class="fa fa-rotate-left"></i><i class="fa fa-rotate-right"></i><i class="fa fa-magnifying-glass-plus"></i></span><span><button type="button" class="po-btn-ghost"><i class="fa fa-download"></i> Export</button><button type="button" class="po-btn-primary"><i class="fa fa-floppy-disk"></i> Save</button></span></div>
        <div class="tgd-ds"><div>${tool('fa-font', 'Text')}${tool('fa-image', 'Images')}${tool('fa-shapes', 'Shapes')}</div><div class="tgd-canvas"><div class="tgd-poster"><small>This weekend</small><b>20% off</b><span>All school bags</span></div></div></div>`)
      + chips([['fa-floppy-disk', 'Save', 'Keeps your design, so you can change it later.'], ['fa-download', 'Export', 'Makes a file to print or send.'], ['fa-rotate-left', 'Undo', 'Takes back your last change.']]));
  };
  const files = () => block('Which file do I need?', '', chips([['fa-file-pdf', 'PDF', 'To print, or to send to a printing shop.'], ['fa-image', 'PNG or JPG', 'For Facebook, Instagram and WhatsApp.']]));

  // ── 4. All designs: _dsCard ───────────────────────────────────────────────
  const mine = () => {
    const card = (color, icon, title, type, size, when) => `<div class="ds-card"><div class="ds-card-bar" style="background:${color}"></div><div class="ds-card-body"><div class="ds-card-top"><div class="ds-card-icon" style="background:${color}18;color:${color}"><i class="fa ${icon}"></i></div><div class="ds-card-meta"><span class="ds-card-title">${title}</span><span class="ds-card-type-badge" style="background:${color}18;color:${color}">${type}</span></div></div>
        <div class="ds-card-pills"><span class="ds-card-pill"><i class="fa fa-ruler-combined"></i> ${size}</span></div></div><div class="ds-card-footer"><span class="ds-card-date"><i class="fa fa-clock"></i> ${when}</span><div style="display:flex;gap:5px"><button type="button" class="ds-open-btn"><i class="fa fa-pen-to-square"></i></button><button type="button" class="ds-delete-btn"><i class="fa fa-trash"></i></button></div></div></div>`;
    return block('Your saved designs', '', screen(`<div class="tgd-pad tgd-three">${card('#ec4899', 'fa-share-nodes', 'Weekend offer', 'Social Media', '1080 x 1080', day(0))}${card('#f59e0b', 'fa-id-card', 'Nimal - card', 'Business Card', '1050 x 600', day(-4))}${card('#6366f1', 'fa-file-lines', 'Our letterhead', 'Letterhead', '794 x 1123', day(-30))}</div>`)
      + chips([['fa-pen-to-square', 'Pen', 'Open it and change it.'], ['fa-envelope', 'Right-click', 'Send the design by email.'], ['fa-trash', 'Bin', 'Remove it for good.']]));
  };

  // ── 5. Proposals ──────────────────────────────────────────────────────────
  const proposal = () => block('Six pages, ready for you', 'A proposal tells a customer what you will do and what it costs.', path([['fa-image', 'Cover Page'], ['fa-align-left', 'Executive Summary'], ['fa-briefcase', 'Our Services'], ['fa-calendar', 'Project Timeline'], ['fa-coins', 'Investment & Pricing'], ['fa-phone', 'Contact & Next Steps']]));
  const ways = () => block('Two ways to start', '', chips([['fa-wand-magic-sparkles', 'AI Generate', 'Tell it about the project. It writes the pages.'], ['fa-file', 'Blank Pages', 'You write everything.']]));

  // ── Steps ─────────────────────────────────────────────────────────────────
  const steps = () => [
    {
      label: 'Welcome', icon: 'fa-palette', title: 'Welcome to Design',
      lead: 'Make posters, cards and letters without a designer. This is only a guide - nothing here changes your data.',
      mock: () => studio() + order(),
      aside: {
        icon: 'fa-book-open', title: 'How to use this guide', lead: 'Each step is about one part of Design. Click a step at the top to jump to it.',
        points: [
          { icon: 'fa-image', b: 'Pictures', s: 'They show an example. You cannot click them.' },
          { icon: 'fa-hand-pointer', b: 'Buttons', s: 'Click a button name in the guide to see how to use it.' },
          { icon: 'fa-user-shield', b: 'Your access', s: 'You only see the parts you can open.' },
        ],
        tip: 'Open this guide again any time with the round ? button on the right of the tabs, or Guide in the ribbon.',
      },
    },
    {
      show: hasButton('rb-design-new'), label: 'Start', icon: 'fa-plus', group: 'Designs', title: 'Start a design',
      lead: 'The quick way is a template.',
      mock: () => two() + sizes(),
      items: [
        { icon: 'fa-table-cells-large', name: 'Use a template', what: 'Start from a design that is nearly ready.',
          how: ['Click the Design Studio tab.', 'Look under Start from a template.', 'Point at one you like and click Use template.'], next: 'The editor opens. It is not saved until you click Save.' },
        { id: 'rb-design-new', icon: 'fa-plus', name: 'New Design', what: 'Start with an empty page.',
          how: ['Click New Design.', 'Enter a title and choose the type.', 'Choose a Preset Size.', 'Click Create Design.'], next: 'The editor opens in its own window.' },
        { id: 'rb-design-letterhead', show: hasButton('rb-design-letterhead'), icon: 'fa-file-lines', group: 'Types', name: 'Letterhead', what: 'The paper for your official letters.',
          how: ['Click Letterhead.', 'Add your logo, address and phone.', 'Click Save.'], next: 'You have only one. The same one opens next time.' },
      ],
      aside: {
        icon: 'fa-lightbulb', title: 'Good to know', lead: 'Before you start.',
        points: [
          { icon: 'fa-ruler-combined', b: 'Size first', s: 'Choose where you will use it, then the size.' },
          { icon: 'fa-image', b: 'Your logo', s: 'Have it ready as a clear picture.' },
        ],
        tip: 'Use few words. A big title and one photo work best.',
      },
    },
    {
      show: hasButton('rb-design-new'), label: 'Editor', icon: 'fa-pen-ruler', group: 'Designs', title: 'Change it in the editor',
      lead: 'Click a thing on the page, then change it.',
      mock: () => editor() + files(),
      items: [
        { icon: 'fa-font', name: 'Change the text', what: 'Put in your own words.',
          how: ['Double-click a text on the page.', 'Type your own words.', 'Click Save.'], next: 'Your design is in All Designs.' },
        { icon: 'fa-download', name: 'Export', what: 'Make a file to print or post.',
          how: ['Click Export at the top.', 'Choose PDF to print, or PNG to post.'], next: 'The file is saved on your computer.' },
      ],
      aside: {
        icon: 'fa-triangle-exclamation', title: 'Do not lose your work', lead: 'Export is not the same as Save.',
        points: [
          { icon: 'fa-floppy-disk', b: 'Save', s: 'Always click it before you close the window.' },
          { icon: 'fa-rotate-left', b: 'A mistake?', s: 'Press Ctrl + Z.' },
        ],
        tip: 'Read the phone number and price again before you print.',
      },
    },
    {
      show: hasButton('rb-design-all'), label: 'My designs', icon: 'fa-layer-group', group: 'Designs', title: 'Find and use your designs',
      lead: 'Change an old one. It is quicker than a new one.',
      mock: mine,
      items: [
        { id: 'rb-design-all', icon: 'fa-layer-group', name: 'All Designs', what: 'See everything you saved.',
          how: ['Click All Designs.', 'Click the pen on a design.', 'Change it and click Save.'], next: 'The old one is replaced.' },
        { id: 'rb-design-all', icon: 'fa-envelope', name: 'Send by email', what: 'Send a design to a customer.',
          how: ['Click All Designs.', 'Right-click the design and choose to send it by email.', 'Choose the customer and send it.'], next: 'The customer gets it by email.' },
      ],
      aside: {
        icon: 'fa-lightbulb', title: 'Good to know', lead: 'About the list.',
        points: [
          { icon: 'fa-filter', b: 'Tabs', s: 'Social Media, Business Card and others show only that kind.' },
          { icon: 'fa-trash', b: 'Delete', s: 'You cannot get a deleted design back.' },
        ],
        tip: 'Give each design a clear title, such as Weekend offer March.',
      },
    },
    {
      show: hasButton('rb-design-proposals'), label: 'Proposals', icon: 'fa-file-contract', group: 'Proposals', title: 'Make a proposal for a customer',
      lead: 'Good for big jobs.',
      mock: () => proposal() + ways(),
      items: [
        { id: 'rb-design-new-proposal', show: hasButton('rb-design-new-proposal'), icon: 'fa-plus', name: 'New Proposal', what: 'Make the six pages.',
          how: ['Click New Proposal.', 'Enter the project title and client name.', 'Choose AI Generate or Blank Pages.', 'For AI, write a few lines about the project.'], next: 'The pages open in the editor.' },
        { id: 'rb-design-proposals', icon: 'fa-file-contract', name: 'Project Proposals', what: 'Open an old proposal.',
          how: ['Click Project Proposals.', 'Click Edit on the card.'], next: 'Change it, save it and export it as PDF.' },
      ],
      aside: {
        icon: 'fa-triangle-exclamation', title: 'Did AI write it?', lead: 'Read every page before you send it.',
        points: [
          { icon: 'fa-coins', b: 'Prices', s: 'Put in your own real prices.' },
          { icon: 'fa-calendar', b: 'Dates', s: 'Only promise what you can do.' },
        ],
        tip: 'You are ready! Need this again? Click the round ? button on the right of the Design tabs.',
      },
    },
  ];

  add('design', { title: 'Design Guide', brandIcon: 'fa-palette', steps });
})();
