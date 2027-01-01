/*
 * Guest Page Designer (Hotel ribbon > Guest Page).
 *
 * The page guests open with the QR code in their room: its look, what is on it, and the QR codes to print.
 * Same window as the Menu Designer: sections on the left, options in the middle, a live preview on the right.
 *
 * Server: Modules/Hotel GuestPageApiController. It draws the page (guest-page.blade.php), so the preview is the
 * real page, with examples instead of a guest. The room card is drawn in hotel-guest-page.js.
 *
 * Shares the cdm- / bp- / jt- / mds- styles with customer-display-manager.js and menu-designer.js.
 */
window.HotelGuestDesigner = (() => {
  'use strict';

  const MODAL_ID = 'hgp-modal', BIG_ID = 'hgp-big';
  const { errorOf, plural, byFloor, floorLabel } = window.HotelTab;
  const PHONE = [390, 800], A4 = [794, 1123]; // CSS px
  const TEXTS = ['wifi_name', 'wifi_password', 'phone', 'breakfast', 'about'];
  const START = 'modern'; // the template a page without one gets with its first change
  const KINDS = { paid: i => (i.price > 0 ? `${formatMoney(i.price)}, goes on the bill` : 'Free'), free: () => 'Free', lend: () => 'The guest gives it back' };

  // key, icon, title, hint, the preview it opens with
  const NAV = [
    ['Look', [
      ['template', 'fa-swatchbook', 'Template', 'Ready designs to start from', 'after'],
      ['photo', 'fa-camera', 'Photo', 'Your photo, position, zoom', 'after'],
      ['background', 'fa-image', 'Background', 'Ready, colour or your photo', 'after'],
      ['colors', 'fa-palette', 'Colours & text', 'Colours, font, text size', 'after'],
    ]],
    ['Content', [
      ['header', 'fa-heading', 'Header', 'Logo, name, welcome text', 'before'],
      ['services', 'fa-bell-concierge', 'Guest services', 'What guests can ask for', 'after'],
      ['info', 'fa-circle-info', 'Hotel information', 'Wi-Fi, phone, breakfast', 'after'],
    ]],
    ['Share', [
      ['publish', 'fa-globe', 'Publish', 'Turn the page on or off', 'before'],
      ['codes', 'fa-qrcode', 'QR codes', 'Print a card for each room', 'card'],
    ]],
  ];
  const PARTS = { requests: 'ask', food: 'food', tours: 'tour', bill: 'bill', problems: 'problem' }; // switch: tab on the page
  const NAV_FLAT = NAV.flatMap(([, items]) => items);
  const VIEWS = [['before', 'Before code'], ['after', 'After code'], ['card', 'Room card']];

  const clone = o => JSON.parse(JSON.stringify(o));
  const esc = s => escHtml(String(s ?? ''));
  const byId = id => document.getElementById(id);
  const win = () => document.querySelector(`#${MODAL_ID} .mac-window`);

  const C = {
    part: null,                         // the service that is open in the preview. Null: the home screen
    group: '',                          // filter above the templates
    data: null, live: null, work: null, // live: saved settings, work: what is on screen
    lastDesign: null,                   // comes back when the standard look was only a try
    tab: 'template', view: 'after', picked: new Set(), pages: {},
    seq: 0, timer: null, saving: false, busy: false, flash: false, flashTimer: null, bigObserver: null, bigKey: null,
  };

  const isOpen = () => {
    const el = byId(MODAL_ID);
    return !!el && el.style.display === 'flex' && !el.classList.contains('mac-out');
  };
  const isDirty = () => !!C.work && JSON.stringify(C.work) !== JSON.stringify(C.live);
  const preset = key => C.data.options.templates.find(t => t.key === key).design;
  const design = () => C.work.design || C.lastDesign || preset(START);

  // ── Data ──────────────────────────────────────────────────────────────────
  function take(data) {
    C.data = data;
    const s = data.settings;
    C.live = { ...s, item_ids: [...s.item_ids].sort((a, b) => a - b) };
    TEXTS.forEach(k => { C.live[k] = s[k] ?? ''; });
    C.work = clone(C.live);
  }

  /** The settings as the server wants them. */
  const body = () => ({ ...C.work, timezone: Intl.DateTimeFormat().resolvedOptions().timeZone, ...Object.fromEntries(TEXTS.map(k => [k, C.work[k].trim() || null])) });

  // ── Window ────────────────────────────────────────────────────────────────
  async function open() {
    if (isOpen()) return;
    Object.assign(C, { tab: 'template', view: 'after', part: null, group: '', pages: {}, work: null, lastDesign: null });
    let el = byId(MODAL_ID);
    if (!el) {
      el = document.createElement('div');
      el.id = MODAL_ID;
      el.className = 'modal-overlay mac-overlay';
      el.addEventListener('mousedown', e => { if (e.target === el) requestClose(); });
      document.body.appendChild(el);
    }
    el.innerHTML = `<div class="mac-window jt-window bp-window cdm-window mds-window hgp-window" role="dialog" aria-modal="true" aria-label="Guest Page">${titlebar()}
      <div class="bp-loading"><i class="fa fa-spinner fa-spin"></i><span>Loading the guest page...</span></div></div>`;
    el.querySelector('[data-mac-close]').addEventListener('click', requestClose);
    el.classList.remove('mac-out', 'mac-in');
    el.style.display = 'flex';
    void el.offsetWidth;
    el.classList.add('mac-in');

    const seq = ++C.seq;
    const res = await API.hotelGuestPage().catch(() => ({ status: 0 }));
    if (seq !== C.seq || !isOpen()) return; // closed while loading
    if (res.status !== 200 || res.offline || !res.body.data.options) {
      win().querySelector('.bp-loading').innerHTML = `<i class="fa fa-triangle-exclamation"></i><span>${esc(errorOf(res, 'Could not load the guest page. Check the internet and try again.'))}</span>
        <button type="button" class="po-btn-ghost" data-retry>Try again</button>`;
      win().querySelector('[data-retry]').addEventListener('click', () => { byId(MODAL_ID).style.display = 'none'; open(); });
      return;
    }
    take(res.body.data);
    C.picked = new Set(C.data.rooms.map(r => r.id));
    renderShell();
  }

  function closeWindow() {
    const el = byId(MODAL_ID);
    if (!el || el.style.display === 'none') return;
    closeBig();
    clearTimeout(C.timer);
    clearTimeout(C.flashTimer);
    C.seq += 1;
    C.flash = false;
    el.classList.remove('mac-in');
    el.classList.add('mac-out');
    setTimeout(() => {
      if (!el.classList.contains('mac-out')) return;
      el.classList.remove('mac-out');
      el.style.display = 'none';
      el.innerHTML = '';
    }, 190);
  }

  async function requestClose() {
    if (C.saving || C.busy || win()?.querySelector('.bp-sheet-wrap')) return;
    if (isDirty()) {
      const choice = await askUnsaved();
      if (choice === 'cancel' || (choice === 'save' && !await save())) return;
    }
    closeWindow();
  }

  function askUnsaved() {
    return new Promise(resolve => {
      const wrap = document.createElement('div');
      wrap.className = 'bp-sheet-wrap';
      wrap.innerHTML = `
        <div class="bp-sheet" role="dialog" aria-modal="true">
          <span class="bp-sheet-icon"><i class="fa fa-floppy-disk"></i></span>
          <h4>Save your changes?</h4>
          <p>You changed the guest page and have not saved it yet.</p>
          <div class="bp-sheet-btns">
            <button type="button" class="po-btn-primary bp-btn-green" data-choice="save"><i class="fa fa-check"></i> Save</button>
            <button type="button" class="po-btn-ghost bp-danger-ghost" data-choice="discard"><i class="fa fa-trash"></i> Discard changes</button>
            <button type="button" class="po-btn-ghost" data-choice="cancel">Keep editing</button>
          </div>
        </div>`;
      const done = choice => {
        document.removeEventListener('keydown', onKey, true);
        wrap.remove();
        resolve(choice);
      };
      const onKey = e => {
        if (e.key !== 'Escape') return;
        e.preventDefault();
        e.stopPropagation();
        done('cancel');
      };
      wrap.addEventListener('mousedown', e => { if (e.target === wrap) done('cancel'); });
      wrap.querySelectorAll('[data-choice]').forEach(b => b.addEventListener('click', () => done(b.dataset.choice)));
      document.addEventListener('keydown', onKey, true);
      win().appendChild(wrap);
      setTimeout(() => wrap.querySelector('[data-choice="save"]')?.focus(), 30);
    });
  }

  const subTitle = () => (!C.work ? 'The page behind the QR code in each room'
    : C.live.enabled ? '<span class="bp-live-pill"><i class="fa fa-circle"></i> On</span> guests can open this page'
      : '<span class="bp-live-pill draft">Off</span> guests cannot open this page yet');

  const titlebar = () => `
      <div class="mac-titlebar">
        <div class="mac-title">
          <span class="mac-title-icon"><i class="fa fa-qrcode"></i></span>
          <div style="min-width:0">
            <div class="mac-title-main">Guest Page</div>
            <div class="mac-title-sub" id="hgp-title-sub">${subTitle()}</div>
          </div>
        </div>
        <div class="mac-win-btns" style="margin-left:auto">
          <button type="button" class="mac-close-btn mac-zoom-btn" data-mac-zoom title="Full screen"><i class="fa fa-expand"></i></button>
          <button type="button" class="mac-close-btn" data-mac-close title="Close (Esc)"><i class="fa fa-xmark"></i></button>
        </div>
      </div>`;

  // The frame is drawn once; sections swap inside it so the preview keeps its place
  function renderShell() {
    const w = win();
    w.innerHTML = `${titlebar()}
      <div class="mac-split">
        <aside class="mac-sidebar crm-rep-side jt-side"><div class="crm-rep-side-scroll" id="hgp-side"></div></aside>
        <div class="cdm-main">
          <div class="mac-detail jt-content bp-content cdm-content" id="hgp-content"></div>
          <aside class="cdm-aside mds-aside">
            <div class="cdm-prev-head">
              <div class="cdm-prev-head-row">
                <b><i class="fa fa-eye"></i> Live preview</b>
                <button type="button" class="cdm-prev-big-btn" id="hgp-prev-big" title="Show the preview larger"><i class="fa fa-up-right-and-down-left-from-center"></i> Big preview</button>
              </div>
              <small id="hgp-note" role="status"></small>
            </div>
            <div class="cdm-prev-chips" id="hgp-chips"></div>
            <div class="mds-stage" id="hgp-stage"></div>
          </aside>
        </div>
      </div>
      <div class="po-aim-footer mac-footer jt-footer">
        <span class="jt-foot-note bp-foot-note" id="hgp-foot-note"></span>
        <button type="button" class="po-btn-ghost" data-hgp-cancel title="Close this window">Close</button>
        <button type="button" class="po-btn-primary bp-save-btn" id="hgp-save" title="Save (Ctrl+S)"></button>
      </div>`;
    if (w.classList.contains('mac-zoomed')) {
      const zb = w.querySelector('[data-mac-zoom]');
      zb.title = 'Exit full screen';
      zb.innerHTML = '<i class="fa fa-compress"></i>';
    }
    w.querySelectorAll('[data-mac-close], [data-hgp-cancel]').forEach(b => b.addEventListener('click', requestClose));
    byId('hgp-save').addEventListener('click', save);
    byId('hgp-prev-big').addEventListener('click', openBig);
    new ResizeObserver(() => requestAnimationFrame(() => { if (byId('hgp-stage')) fitFrame(byId('hgp-stage')); })).observe(w.querySelector('.mds-aside'));
    byId('hgp-chips').addEventListener('click', e => {
      const v = e.target.closest('[data-view]')?.dataset.view;
      if (v) { C.view = v; drawPreview(); }
    });
    w.addEventListener('click', e => {
      const go = e.target.closest('[data-go]');
      if (go) goTo(go.dataset.go);
    });
    renderSection();
  }

  function goTo(tab) {
    if (C.tab === tab) return;
    C.tab = tab;
    C.view = NAV_FLAT.find(n => n[0] === tab)[4];
    C.part = tab === 'info' ? 'info' : null;
    renderSection();
    byId('hgp-content').scrollTop = 0;
  }

  function renderSection() {
    const content = byId('hgp-content');
    if (!content) return;
    byId('hgp-side').innerHTML = `<div class="mds-nav">${NAV.map(([group, items]) => `
      <div class="crm-rep-side-title">${group}</div>
      <div class="crm-rep-groups">
        ${items.map(([sec, icon, title, sub]) => `
          <button type="button" class="crm-rep-group-btn jt-nav-item${sec === C.tab ? ' active' : ''}" data-go="${sec}"${sec === C.tab ? ' aria-current="true"' : ''}>
            <i class="fa ${icon}"></i>
            <span style="min-width:0;flex:1">${title}<small>${sub}</small></span>
          </button>`).join('')}
      </div>`).join('')}</div>`;
    const nav = byId('hgp-side').querySelector('.mds-nav'), here = nav.querySelector('.active');
    nav.scrollLeft = here.offsetLeft - (nav.clientWidth - here.offsetWidth) / 2; // on a small screen the menu is a row
    const scroll = content.scrollTop;
    content.innerHTML = `<div class="svc-form-alert mac-alert" id="hgp-alert" role="alert" style="display:none"></div>${SECTIONS[C.tab]()}${pager()}`;
    content.scrollTop = scroll;
    bind(content);
    changed();
  }

  function pager() {
    const i = NAV_FLAT.findIndex(n => n[0] === C.tab), prev = NAV_FLAT[i - 1], next = NAV_FLAT[i + 1];
    return `<div class="bp-pager">
      ${prev ? `<button type="button" class="po-btn-ghost" data-go="${prev[0]}"><i class="fa fa-chevron-left"></i> ${prev[2]}</button>` : '<span></span>'}
      ${next ? `<button type="button" class="po-btn-ghost" data-go="${next[0]}">${next[2]} <i class="fa fa-chevron-right"></i></button>` : ''}
    </div>`;
  }

  // ── Fields. data-k: a dotted path into the design, or card.* for the room card. data-s: a setting ──
  const isCard = path => path.startsWith('card.'); // no part of the design: it also works with the standard look
  const get = path => path.split('.').reduce((o, k) => o[k], isCard(path) ? C.work : design());
  function set(path, val) {
    if (!isCard(path) && !C.work.design) {
      C.work.design = clone(design());
      win().querySelector('[data-standard]')?.remove();
    }
    const keys = path.split('.'), last = keys.pop();
    keys.reduce((o, k) => o[k], isCard(path) ? C.work : C.work.design)[last] = val;
  }

  const secHead = (icon, title, sub) => `
    <div class="jt-sec-head">
      <span class="jt-sec-icon"><i class="fa ${icon}"></i></span>
      <div style="flex:1;min-width:0"><h4>${title}</h4><p>${sub}</p></div>
    </div>`;
  const switchRow = (attr, on, title, sub = '') => `
    <label class="jt-toggle-row cdm-toggle">
      <span><b>${esc(title)}</b>${sub ? `<small>${esc(sub)}</small>` : ''}</span>
      <input type="checkbox" class="mac-switch" ${attr}${on ? ' checked' : ''}>
    </label>`;
  const seg = (path, label, choices) => `
    <div class="jt-toggle-row cdm-toggle">
      <span><b>${label}</b></span>
      <div class="crm-rep-ranges bp-seg" role="group" aria-label="${esc(label)}">
        ${choices.map(([v, l]) => `<button type="button" data-seg="${path}" data-val="${v}" class="${get(path) === v ? 'active' : ''}" aria-pressed="${get(path) === v}">${l}</button>`).join('')}
      </div>
    </div>`;
  const range = (path, label, min, max, step) => `
    <div class="jt-toggle-row cdm-toggle cdm-range">
      <span><b>${label}</b></span>
      <input type="range" min="${min}" max="${max}" step="${step}" data-k="${path}" value="${get(path)}" aria-label="${esc(label)}">
      <output>${get(path)}%</output>
    </div>`;
  const color = (path, label, swatches) => `
    <div class="svc-form-group">
      <label class="svc-form-label">${label}</label>
      <div class="cdm-color">
        <input type="color" data-k="${path}" value="${esc(get(path))}" aria-label="${esc(label)}">
        <span class="cdm-swatches">${swatches.map(c => `<button type="button" class="cdm-sw${get(path) === c ? ' on' : ''}" style="background:${c}" data-swatch="${path}" data-val="${c}" title="${c}"></button>`).join('')}</span>
      </div>
    </div>`;
  const imagePick = (path, title, help, icon) => {
    const url = get(path);
    return `
      <div class="bp-img-pick wide">
        <div class="bp-img-box">${url ? `<img src="${escAttr(url)}" alt="">` : `<span><i class="fa ${icon}"></i>No photo yet</span>`}</div>
        <div class="bp-img-actions">
          <b>${title}</b><small>${help}</small>
          <span>
            <button type="button" class="po-btn-ghost" data-img="${path}"><i class="fa fa-upload"></i> ${url ? 'Change' : 'Choose photo'}</button>
            ${url ? `<button type="button" class="po-btn-ghost bp-danger-ghost" data-img-clear="${path}"><i class="fa fa-trash"></i> Remove</button>` : ''}
          </span>
        </div>
      </div>`;
  };
  const field = (key, label, max, hint) => `
    <div class="svc-form-group">
      <label class="svc-form-label" for="hgp-${key}">${label}</label>
      <input type="text" class="svc-form-input" id="hgp-${key}" data-s="${key}" maxlength="${max}" autocomplete="off" placeholder="${escAttr(hint)}" value="${escAttr(C.work[key])}">
    </div>`;
  const note = (text, ok = false) => `<div class="cdm-note${ok ? ' ok' : ''}"><i class="fa ${ok ? 'fa-circle-check' : 'fa-circle-info'}"></i><span>${esc(text)}</span></div>`;
  const standardNote = () => (C.work.design ? '' : `<div data-standard>${note('Your page has the standard look now. Your first change here gives it a template, which you can still change.')}</div>`);

  // WCAG brightness and contrast
  function luminance(hex) {
    const [r, g, b] = [1, 3, 5].map(i => parseInt(hex.slice(i, i + 2), 16) / 255).map(v => (v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4));
    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
  }
  function contrast(a, b) {
    const [x, y] = [luminance(a), luminance(b)].sort((p, q) => q - p);
    return (x + 0.05) / (y + 0.05);
  }
  const tpl = () => C.data.options.templates.find(t => t.key === design().template);
  const photoNow = () => (C.work.design ? window.HotelGuestPage.photoOf(C.work.design, C.data.options) : null);
  const readyBg = key => C.data.options.backgrounds.find(b => b.key === key);

  function colorWarning() {
    if (!C.work.design) return '';
    const { colors, background: bg } = C.work.design;
    if (contrast(colors.text, colors.panel) < 4) return 'The text is hard to read on the cards. Change the text colour or the card colour.';
    if (contrast(colors.accent, colors.panel) < 3) return 'The main colour is hard to see on the cards. Change one of them.';
    const behind = bg.type === 'ready' ? (readyBg(bg.ready).dark ? '#1a1a1a' : '#f2efe8') : bg.color;
    return contrast(colors.text, behind) < 3 ? 'The text is hard to read on this background. Change the text colour or the background.' : '';
  }
  const warningHtml = () => `<div data-color-warning>${colorWarning() ? note(colorWarning()) : ''}</div>`;

  const photoWarning = () => ((tpl().over || tpl().page) && get('photo.shade') < 30 ? note('The text on the photo can be hard to read. Make the photo darker.') : '');
  const qrWarning = () => (window.MenuDesigner.tooLight(get('card.color')) ? note('This colour is too light to scan, so the code is drawn in black.') : '');

  // ── Sections ──────────────────────────────────────────────────────────────
  const inGroup = t => !C.group || t.in.includes(C.group);
  const card = (key, on, thumb, name, hint) => `<button type="button" class="cdm-tp${on ? ' on' : ''}" data-tpl="${key}" aria-pressed="${on}"><img class="hgp-thumb" src="${escAttr(thumb)}" alt="" loading="lazy"><b>${esc(name)}</b><small>${esc(hint)}</small></button>`;
  const roomTiles = () => [...C.data.rooms].sort(byFloor).map(r => {
    const on = C.picked.has(r.id);
    return `<button type="button" class="hbk-pack${on ? ' is-on' : ''}" aria-pressed="${on}" data-room="${r.id}"><i class="fa ${on ? 'fa-circle-check' : 'fa-circle'}"></i><b>${esc(r.name)}</b><small>${esc(floorLabel(r) || 'Room')}</small></button>`;
  }).join('');

  // The server can be older than the app: then there is nothing to choose
  const quickOf = service => (C.work.quick ? C.data.options.quick || [] : []).filter(q => q.for === service);
  const ownOf = service => C.work.quick_own?.[service] || [];
  const quickCount = service => { const all = quickOf(service), own = ownOf(service).length; return `${all.filter(q => C.work.quick.includes(q.key)).length + own} of ${all.length + own} chosen`; };
  const ownRows = service => ownOf(service).map((text, i) => `
            <div class="jt-toggle-row cdm-toggle hgp-own"><span><b>${esc(text)}</b><small>Your own button</small></span>
              <button type="button" class="po-btn-ghost bp-danger-ghost" data-own-remove="${service}" data-i="${i}" title="Remove this button" aria-label="Remove ${escAttr(text)}"><i class="fa fa-trash"></i></button></div>`).join('');
  const ownAdd = service => (!C.work.quick_own ? '' : ownOf(service).length >= C.data.options.quick_own.most ? `<small class="bp-help">You have ${C.data.options.quick_own.most} buttons of your own. Remove one to add another.</small>` : `
          <div class="hgp-own-add"><input type="text" class="svc-form-input" data-own="${service}" maxlength="${C.data.options.quick_own.length}" autocomplete="off" aria-label="Your own quick button" placeholder="${service === 'requests' ? 'Your own button, e.g. Extra pillow' : 'Your own button, e.g. Door does not lock'}">
            <button type="button" class="po-btn-ghost" data-own-add="${service}" title="Add this button to the guest page"><i class="fa fa-plus"></i> Add</button></div>
          <small class="bp-help hgp-own-error" data-own-error="${service}" role="alert"></small>`);
  const quickBlock = (service, name) => (C.work[service] && quickOf(service).length ? `
          <div class="hgp-sub"><b>Quick buttons in ${name}</b><small data-quick-count="${service}">${quickCount(service)}</small></div>
          <div class="cdm-group">${quickOf(service).map(q => switchRow(`data-quick="${q.key}"`, C.work.quick.includes(q.key), q.name)).join('')}${ownRows(service)}</div>
          ${ownAdd(service)}
          <small class="bp-help">${service === 'requests' ? 'A guest taps a button in place of typing. Turn off what your hotel does not offer.' : 'A guest can always write another problem.'}</small>` : '');

  const SECTIONS = {
    template: () => `
      <section class="jt-sec">
        ${secHead('fa-swatchbook', 'Template', 'Pick a design to start from. You can change every part of it after.')}
        <div class="cdm-cats hgp-groups" role="group" aria-label="Show">${[{ key: '', name: 'All' }, ...C.data.options.groups].map(g => `<button type="button" class="cdm-cat${C.group === g.key ? ' on' : ''}" data-group="${g.key}" aria-pressed="${C.group === g.key}">${esc(g.name)} <small>${g.key ? C.data.options.templates.filter(t => t.in.includes(g.key)).length : C.data.options.templates.length + 1}</small></button>`).join('')}</div>
        <div class="cdm-tps mds-tps hgp-tps">
          ${C.data.options.templates.filter(inGroup).map(t => {
            const on = C.work.design?.template === t.key, box = card(t.key, on, t.thumb, t.name, t.hint);
            return on && t.photo ? `<div class="hgp-tp-own">${box}<button type="button" class="po-btn-ghost" data-go="photo" title="Use a photo of your hotel"><i class="fa fa-camera"></i> Change photo</button></div>` : box;
          }).join('')}
          ${C.group ? '' : card('', !C.work.design, C.data.options.standard_thumb, 'Standard', 'Plain, no design')}
        </div>
        <small class="bp-help">Changing the template keeps your texts, photos and settings.</small>
      </section>`,

    photo: () => {
      const { use } = get('photo'), own = get('header.cover_url'), t = tpl(), now = photoNow();
      const tile = (key, on, url, name) => `<button type="button" class="mds-bg${on ? ' on' : ''}" data-photo="${key}" aria-pressed="${on}"><span${url ? ` style="background:url('${escAttr(url.replace(/'/g, '%27').replace(/\\/g, '%5C'))}') center / cover"` : ' class="hgp-none"'}>${url ? '' : '<i class="fa fa-ban"></i>'}</span><b>${esc(name)}</b></button>`;
      const chosen = !now ? 'none' : use === 'template' ? t.key : use;
      return `
      <section class="jt-sec">
        ${secHead('fa-camera', 'Photo', t.page ? 'The photo behind the whole page, and on the room card.' : 'The photo at the top of the page, and on the room card.')}
        ${standardNote()}
        <div class="bp-img-pick wide">
          <div class="bp-img-box">${own ? `<img src="${escAttr(own)}" alt="">` : '<span><i class="fa fa-camera"></i>No photo yet</span>'}</div>
          <div class="bp-img-actions">
            <b>My photo</b><small>${t.page ? 'A tall photo works best, 1080 x 1920 or larger.' : 'A wide photo works best, 1600 x 900 or larger.'}</small>
            <span>
              <button type="button" class="po-btn-ghost" data-photo-own><i class="fa fa-upload"></i> ${own ? 'Change' : 'Choose photo'}</button>
              ${own ? '<button type="button" class="po-btn-ghost bp-danger-ghost" data-photo-remove><i class="fa fa-trash"></i> Remove</button>' : ''}
            </span>
          </div>
        </div>
        <div class="hgp-sub"><b>Photo on the page</b></div>
        <div class="mds-bgs">
          ${own ? tile('own', chosen === 'own', own, 'My photo') : ''}
          ${C.data.options.photos.map(p => tile(p.key, chosen === p.key, p.url, p.key === t.key ? `${p.name} (template)` : p.name)).join('')}
          ${tile('none', chosen === 'none', '', 'No photo')}
        </div>
      </section>
      ${now ? `<section class="jt-sec">
        ${secHead('fa-crop-simple', 'Adjust the photo', 'Drag the circle to the part that must always show.')}
        <div class="hgp-focus" id="hgp-focus" tabindex="0" role="group" aria-label="Part of the photo that always shows. Move it with the arrow keys"><img src="${escAttr(now.url)}" alt="" draggable="false"><i></i></div>
        ${range('photo.zoom', 'Zoom', 100, 250, 5)}
        ${t.page ? '' : seg('photo.height', 'Height', [['small', 'Small'], ['medium', 'Medium'], ['large', 'Large']])}
        ${range('photo.shade', 'Darkness', 0, 100, 5)}
        <div data-photo-warning>${photoWarning()}</div>
        <div class="hgp-reset"><button type="button" class="po-btn-ghost" data-photo-reset title="Centre, no zoom, normal height and darkness"><i class="fa fa-rotate-left"></i> Reset adjustments</button></div>
      </section>` : ''}`;
    },

    background: () => {
      const type = get('background.type');
      return `
      <section class="jt-sec">
        ${secHead('fa-image', 'Background', 'What is behind the page.')}
        ${standardNote()}
        ${seg('background.type', 'Use', [['ready', 'Ready background'], ['color', 'Plain colour'], ['image', 'My photo']])}
        ${type === 'ready' ? `<div class="mds-bgs">${C.data.options.backgrounds.map(b => `
          <button type="button" class="mds-bg${get('background.ready') === b.key ? ' on' : ''}" data-bg="${b.key}" aria-pressed="${get('background.ready') === b.key}"><span style="background:${escAttr(b.css)}"></span><b>${esc(b.name)}</b></button>`).join('')}</div>` : ''}
        ${type === 'color' ? color('background.color', 'Background colour', ['#ffffff', '#faf7f0', '#f1f5f9', '#e0f2fe', '#dcfce7', '#fde8d8', '#1e293b', '#111111']) : ''}
        ${type === 'image' ? `
          ${imagePick('background.image_url', 'Background photo', 'A tall photo works best, 1080 x 1920 or larger.', 'fa-image')}
          ${range('background.shade', 'Shade over the photo', 0, 90, 5)}
          <small class="bp-help">More shade makes the text easier to read.</small>
          ${color('background.color', 'Shade colour', ['#000000', '#1c1917', '#1e293b', '#ffffff', '#faf7f0'])}` : ''}
        ${warningHtml()}
      </section>`;
    },

    colors: () => `
      <section class="jt-sec">
        ${secHead('fa-palette', 'Colours & text', 'Used on the whole guest page.')}
        ${standardNote()}
        ${color('colors.accent', 'Main colour (buttons and titles)', ['#8c2f1b', '#a4472a', '#ea580c', '#c9a45c', '#2f6b3a', '#0b7285', '#2563eb', '#7c3aed', '#db2777', '#111111'])}
        ${color('colors.text', 'Text', ['#111111', '#1f2937', '#3b2f24', '#0b3c49', '#f5f1e8', '#ffffff'])}
        ${color('colors.panel', 'Cards', ['#ffffff', '#fffdf7', '#fff8ef', '#f1f5f9', '#23272e', '#141821'])}
        ${warningHtml()}
        <div class="svc-form-group">
          <label class="svc-form-label">Font</label>
          <div class="cdm-cats">${C.data.options.fonts.map(f => `<button type="button" class="cdm-cat${get('font') === f.key ? ' on' : ''}" data-font="${f.key}" aria-pressed="${get('font') === f.key}">${esc(f.name)}</button>`).join('')}</div>
        </div>
        ${range('text_scale', 'Text size', 80, 140, 5)}
      </section>`,

    header: () => `
      <section class="jt-sec">
        ${secHead('fa-heading', 'Header', 'The top of the page. Everyone who scans the QR code sees it.')}
        ${standardNote()}
        <div class="cdm-group">
          ${switchRow('data-k="header.show_logo"', get('header.show_logo'), 'Logo', C.data.hotel.has_logo ? '' : 'You have no logo yet. Add one in the receipt settings.')}
          ${switchRow('data-k="header.show_name"', get('header.show_name'), 'Hotel name')}
        </div>
        ${get('header.show_name') ? `<div class="svc-form-group">
          <label class="svc-form-label" for="hgp-name">Name on the page</label>
          <input type="text" class="svc-form-input" id="hgp-name" data-k="header.name" maxlength="80" value="${escAttr(get('header.name'))}" placeholder="${escAttr(C.data.hotel.name)}">
        </div>` : ''}
        <div class="svc-form-group">
          <label class="svc-form-label" for="hgp-welcome">Welcome text</label>
          <textarea class="svc-form-input" id="hgp-welcome" data-k="header.welcome" rows="3" maxlength="300" placeholder="e.g. Welcome! We are happy to have you here.">${esc(get('header.welcome'))}</textarea>
        </div>
        <small class="bp-help">The photo at the top is in Photo.</small>
      </section>`,

    services: () => `
      <section class="jt-sec">
        ${secHead('fa-bell-concierge', 'Guest services', 'What guests can do after they enter their code.')}
        <div class="cdm-group">
          ${switchRow('data-on="requests"', C.work.requests, 'Ask for something', 'Comes to Guest Requests. You accept or decline it.')}
          ${C.data.has_restaurant ? switchRow('data-on="food"', C.work.food, 'Order food', 'From the menus of your restaurant. You accept or decline each order.') : ''}
          ${switchRow('data-on="tours"', C.work.tours, 'Book a tour or taxi', C.data.has_tours ? 'From your list in Tours & Taxi. You accept or decline each one.' : 'Add your taxis and tours first: Tours & Taxi, then Services.')}
          ${switchRow('data-on="bill"', C.work.bill, 'My bill', 'The guest sees the bill of the whole booking, but cannot pay or change it. If a booking has more rooms, all of them see it.')}
          ${switchRow('data-on="problems"', C.work.problems, 'Report a problem', 'Comes to Housekeeping, under Problems.')}
        </div>
        ${C.work.requests ? `
          <div class="hgp-sub"><b>What guests can ask for</b><small>${C.work.item_ids.length} of ${C.data.items.length} chosen</small></div>
          ${C.data.items.length ? `<div class="cdm-group">${C.data.items.map(i => switchRow(`data-item="${i.id}"`, C.work.item_ids.includes(i.id), i.name, KINDS[i.kind](i))).join('')}</div>`
            : note('No items yet. Add them in Services & Items, on the Hotel ribbon.')}
          ${C.work.design && C.data.items.length ? seg('layout', 'Show items as', [['list', 'List'], ['grid', 'Tiles']]) : ''}` : ''}
        ${quickBlock('requests', 'Ask for something')}
        ${quickBlock('problems', 'Report a problem')}
      </section>`,

    info: () => `
      <section class="jt-sec">
        ${secHead('fa-circle-info', 'Hotel information', 'What guests ask reception most.')}
        <div class="hgp-sub"><b>Only after the guest enters the code</b></div>
        <div class="hgp-pair">${field('wifi_name', 'Wi-Fi name', 80, 'e.g. SeaView Guest')}${field('wifi_password', 'Wi-Fi password', 80, 'Leave empty when there is none')}</div>
        <div class="hgp-sub"><b>For everyone who scans the QR code</b></div>
        <div class="hgp-pair">${field('phone', 'Reception phone', 40, 'e.g. 011 234 5678')}${field('breakfast', 'Breakfast', 120, 'e.g. 7 to 10 AM, ground floor')}</div>
        <div class="svc-form-group">
          <label class="svc-form-label" for="hgp-about">Other information</label>
          <textarea class="svc-form-input" id="hgp-about" data-s="about" rows="4" maxlength="1000" placeholder="Pool hours, parking...">${esc(C.work.about)}</textarea>
        </div>
        <small class="bp-help">Check-in and check-out times and hotel rules come from Message Settings.</small>
      </section>`,

    publish: () => `
      <section class="jt-sec">
        ${secHead('fa-globe', 'Publish', 'Guests open the page in the browser of their phone. No app and no sign-in.')}
        ${switchRow('data-on="enabled"', C.work.enabled, 'Guest page is on', C.work.enabled ? 'Guests scan the QR code in their room to open it.' : 'Off: the QR codes show "Page not available".')}
        ${note('Each guest gets a 4-digit code at check-in. It stops working at check-out.')}
        ${note('Your changes show on the page when you save. You do not need new QR codes.', true)}
      </section>`,

    codes: () => `
      <section class="jt-sec">
        ${secHead('fa-qrcode', 'QR codes', 'Print a card for each room. The QR code stays the same for every guest.')}
        ${C.live.enabled ? '' : note('The guest page is off now. Guests cannot open it until you turn it on in Publish and save.')}
        ${C.data.rooms.length ? `
          <div class="hgp-head"><b id="hgp-count"></b><button type="button" class="po-btn-ghost" data-rooms="all" id="hgp-all" title="Choose every room, or none"></button></div>
          <div class="hbk-packs hgp-rooms" id="hgp-rooms">${roomTiles()}</div>
          <div class="mds-dl">
            <div><b>Room cards</b><small>Four cards on an A4 page, to cut out.</small></div>
            <button type="button" class="po-btn-ghost" data-rooms="print" title="Print a card for each chosen room"><i class="fa fa-print"></i> Print</button>
          </div>
          <div class="mds-dl">
            <div><b>New QR code</b><small>When somebody copied the card. Choose one room. Its old card stops working.</small></div>
            <button type="button" class="po-btn-ghost" data-rooms="renew" title="The old QR code of this room stops working"><i class="fa fa-rotate"></i> Make new</button>
          </div>` : note('Add a room first, in Rooms & Rates.')}
      </section>
      <section class="jt-sec">
        ${secHead('fa-id-card', 'Look of the card', 'For every room. Print the cards again after a change. The old ones still work.')}
        ${C.work.design ? seg('card.style', 'Card', [['design', 'Same as the page'], ['plain', 'White, saves ink']]) : ''}
        ${color('card.color', 'QR code colour', ['#111111', '#1e3a8a', '#0b5d3b', '#7f1d1d', '#5b21b6', '#7c2d12'])}
        <div data-qr-warning>${qrWarning()}</div>
        ${seg('card.shape', 'QR code shape', [['square', 'Square'], ['rounded', 'Rounded'], ['dots', 'Dots']])}
      </section>`,
  };

  /** Add what is typed in the box. False when it cannot be added; the reason is under the box. */
  function addOwn(input) {
    const service = input.dataset.own, text = input.value.replace(/[,\s]+/g, ' ').trim();
    const error = byId('hgp-content').querySelector(`[data-own-error="${service}"]`);
    const same = t => t.toLowerCase() === text.toLowerCase();
    error.textContent = !text ? 'Write the text of the button first.'
      : quickOf(service).some(q => same(q.name)) || ownOf(service).some(same) ? 'This button is already in the list.' : '';
    if (error.textContent) { input.focus(); return false; }
    C.work.quick_own[service].push(text);
    C.part = PARTS[service];
    renderSection();
    byId('hgp-content').querySelector(`[data-own="${service}"]`)?.focus({ preventScroll: true }); // for the next one
    return true;
  }

  // ── Events ────────────────────────────────────────────────────────────────
  function bind(el) {
    const on = (sel, type, fn) => el.querySelectorAll(sel).forEach(x => x.addEventListener(type, () => fn(x)));

    on('input[data-k], textarea[data-k]', 'input', inp => {
      set(inp.dataset.k, inp.type === 'checkbox' ? inp.checked : inp.type === 'range' ? Number(inp.value) : inp.value);
      if (inp.dataset.k === 'header.show_name') { renderSection(); return; }
      if (inp.type === 'range') inp.parentElement.querySelector('output').textContent = `${inp.value}%`;
      if (inp.type === 'color') colorChanged(el, inp.dataset.k);
      if (inp.dataset.k.startsWith('photo.')) photoMoved(el);
      changed();
    });
    on('[data-swatch]', 'click', b => {
      set(b.dataset.swatch, b.dataset.val);
      el.querySelector(`input[data-k="${b.dataset.swatch}"]`).value = b.dataset.val;
      colorChanged(el, b.dataset.swatch);
      changed();
    });
    on('[data-seg]', 'click', b => { set(b.dataset.seg, b.dataset.val); renderSection(); });
    on('[data-font]', 'click', b => { set('font', b.dataset.font); renderSection(); });
    on('[data-tpl]', 'click', b => { applyTemplate(b.dataset.tpl); renderSection(); });
    on('[data-group]', 'click', b => { C.group = b.dataset.group; renderSection(); byId('hgp-content').querySelector(`[data-group="${C.group}"]`).focus({ preventScroll: true }); });
    on('[data-photo]', 'click', b => { usePhoto(b.dataset.photo); renderSection(); });
    on('[data-photo-own]', 'click', () => openImgPicker((_id, url) => {
      if (!url || !isOpen()) return;
      set('header.cover_url', url);
      usePhoto('own');
      Object.assign(C.work.design.photo, { x: 50, y: 50, zoom: 100 }); // these were for the photo before
      renderSection();
    }));
    on('[data-photo-remove]', 'click', () => {
      set('header.cover_url', '');
      if (get('photo.use') === 'own') usePhoto('template');
      renderSection();
    });
    on('[data-photo-reset]', 'click', () => { set('photo', { ...clone(tpl().design.photo), use: get('photo.use') }); renderSection(); });
    if (byId('hgp-focus')) bindFocus(el, byId('hgp-focus'));
    on('[data-bg]', 'click', b => { pickReadyBg(b.dataset.bg); renderSection(); });
    on('[data-img]', 'click', b => openImgPicker((_id, url) => {
      if (!url || !isOpen()) return;
      set(b.dataset.img, url);
      renderSection();
    }));
    on('[data-img-clear]', 'click', b => { set(b.dataset.imgClear, ''); renderSection(); });

    on('[data-s]', 'input', inp => { C.work[inp.dataset.s] = inp.value; changed(); });
    on('[data-on]', 'change', inp => { C.work[inp.dataset.on] = inp.checked; C.part = inp.checked ? PARTS[inp.dataset.on] : null; renderSection(); });
    on('[data-item]', 'change', inp => {
      const id = Number(inp.dataset.item);
      C.work.item_ids = [...C.work.item_ids.filter(i => i !== id), ...(inp.checked ? [id] : [])].sort((a, b) => a - b);
      el.querySelector('.hgp-sub small').textContent = `${C.work.item_ids.length} of ${C.data.items.length} chosen`;
      changed();
    });

    on('[data-quick]', 'change', inp => {
      const { key, for: service } = C.data.options.quick.find(q => q.key === inp.dataset.quick);
      C.work.quick = C.data.options.quick.map(q => q.key).filter(k => (k === key ? inp.checked : C.work.quick.includes(k))); // always in the same order
      el.querySelector(`[data-quick-count="${service}"]`).textContent = quickCount(service);
      C.part = PARTS[service]; // the preview shows them
      changed();
    });

    el.querySelectorAll('[data-own]').forEach(inp => inp.addEventListener('keydown', e => { if (e.key === 'Enter' && !e.isComposing) { e.preventDefault(); addOwn(inp); } }));
    on('[data-own]', 'input', inp => { el.querySelector(`[data-own-error="${inp.dataset.own}"]`).textContent = ''; });
    on('[data-own-add]', 'click', b => addOwn(el.querySelector(`[data-own="${b.dataset.ownAdd}"]`)));
    on('[data-own-remove]', 'click', b => {
      C.work.quick_own[b.dataset.ownRemove].splice(Number(b.dataset.i), 1);
      C.part = PARTS[b.dataset.ownRemove];
      renderSection();
      byId('hgp-content').querySelector(`[data-own="${b.dataset.ownRemove}"]`)?.focus({ preventScroll: true });
    });

    on('[data-rooms]', 'click', b => roomsAct(b.dataset.rooms, b));
    byId('hgp-rooms')?.addEventListener('click', e => {
      const tile = e.target.closest('[data-room]');
      if (!tile || C.busy) return;
      const id = Number(tile.dataset.room);
      if (!C.picked.delete(id)) C.picked.add(id);
      paintRooms();
      byId('hgp-rooms').querySelector(`[data-room="${id}"]`).focus({ preventScroll: true });
    });
    if (byId('hgp-rooms')) paintRooms();
  }

  /** key: own, none, template or a ready photo. */
  function usePhoto(key) {
    set('photo.use', key === tpl().key ? 'template' : key);
    // Another background takes the place of a photo behind the page: bring the photo back
    if (tpl().page) Object.assign(C.work.design.background, { type: 'ready', ready: tpl().design.background.ready });
  }

  /** Shows at once in the preview. The page from the server follows a moment later. */
  function photoMoved(el) {
    const { x, y, zoom, shade } = get('photo');
    const dot = byId('hgp-focus')?.querySelector('i');
    if (dot) { dot.style.left = `${x}%`; dot.style.top = `${y}%`; }
    const warn = el.querySelector('[data-photo-warning]');
    if (warn) warn.innerHTML = photoWarning();
    if (C.view === 'card') return;
    document.querySelectorAll('#hgp-stage iframe, .cdm-big-stage iframe').forEach(f => {
      const style = f.contentDocument?.documentElement?.style;
      if (style) Object.entries({ '--px': `${x}%`, '--py': `${y}%`, '--pz': zoom / 100, '--pd': shade / 100 }).forEach(([k, v]) => style.setProperty(k, v));
    });
  }

  function bindFocus(el, box) {
    const move = (x, y) => {
      const fit = v => Math.round(Math.min(100, Math.max(0, v)));
      set('photo.x', fit(x));
      set('photo.y', fit(y));
      photoMoved(el);
      changed();
    };
    const at = e => {
      const r = box.getBoundingClientRect();
      move((e.clientX - r.left) / r.width * 100, (e.clientY - r.top) / r.height * 100);
    };
    box.addEventListener('pointerdown', e => { if (e.button) return; box.setPointerCapture(e.pointerId); at(e); });
    box.addEventListener('pointermove', e => { if (box.hasPointerCapture(e.pointerId)) at(e); });
    box.addEventListener('keydown', e => {
      const by = { ArrowLeft: [-2, 0], ArrowRight: [2, 0], ArrowUp: [0, -2], ArrowDown: [0, 2] }[e.key];
      if (!by) return;
      e.preventDefault();
      move(get('photo.x') + by[0], get('photo.y') + by[1]);
    });
    photoMoved(el);
  }

  function colorChanged(el, path) {
    el.querySelectorAll(`[data-swatch="${path}"]`).forEach(s => s.classList.toggle('on', s.dataset.val === get(path)));
    const warn = el.querySelector('[data-color-warning]');
    if (warn) warn.outerHTML = warningHtml();
    const qr = el.querySelector('[data-qr-warning]');
    if (qr) qr.innerHTML = qrWarning();
  }

  /** An empty key is the standard look. */
  function applyTemplate(key) {
    const cur = design();
    if (!key) { C.lastDesign = C.work.design || C.lastDesign; C.work.design = null; return; }
    const next = clone(preset(key));
    C.work.design = {
      ...next,
      background: { ...next.background, image_url: cur.background.image_url, shade: cur.background.shade },
      text_scale: cur.text_scale,
      header: clone(cur.header),
      // The own photo goes along. A ready one does not: the new template has its own
      photo: cur.photo.use === 'own' ? { ...clone(cur.photo), shade: next.photo.shade } : next.photo,
    };
  }

  // Dark text on a dark background cannot be read, so the colours follow when it flips
  function pickReadyBg(key) {
    set('background.ready', key);
    const dark = readyBg(key).dark;
    if (dark === luminance(get('colors.text')) > 0.4) return;
    set('colors.text', dark ? '#f5f1e8' : '#1f2937');
    set('colors.panel', dark ? '#23272e' : '#ffffff');
    if (contrast(get('colors.accent'), get('colors.panel')) < 3) set('colors.accent', dark ? '#f59e0b' : '#2563eb');
  }

  // ── QR codes ──────────────────────────────────────────────────────────────
  function paintRooms() {
    byId('hgp-rooms').innerHTML = roomTiles();
    byId('hgp-count').textContent = `${plural(C.picked.size, 'room')} chosen`;
    byId('hgp-all').textContent = C.picked.size === C.data.rooms.length ? 'Choose none' : 'Choose all';
    byId('hgp-content').querySelector('[data-rooms="print"]').disabled = !C.picked.size;
    byId('hgp-content').querySelector('[data-rooms="renew"]').disabled = C.picked.size !== 1;
    if (C.view === 'card') drawPreview();
  }

  async function roomsAct(what, btn) {
    if (C.busy) return;
    if (what === 'all') {
      C.picked = new Set(C.picked.size === C.data.rooms.length ? [] : C.data.rooms.map(r => r.id));
      paintRooms();
      return;
    }
    C.busy = true; // also while the question is open
    let restore = () => {};
    try {
      let call = () => API.hotelRoomCodes([...C.picked]);
      if (what === 'renew') {
        const room = C.data.rooms.find(r => C.picked.has(r.id));
        if (!await _rstAsk(`New QR code for room ${room.name}?`, 'The card in the room stops working. Print the new card and put it there.', 'Make new QR code')) return;
        call = () => API.hotelNewRoomCode(room.id);
      }
      showError('');
      restore = _rstPoBtnBusy(btn, 'Please wait...');
      const res = await call().catch(() => ({ status: 0 }));
      if (res.status !== 200) { showError(errorOf(res, 'This did not work. Try again.')); return; }
      const error = await window.HotelGuestPage.print([res.body.data].flat(), C.work, C.data);
      if (error) showError(error);
    } finally {
      restore();
      C.busy = false;
    }
  }

  // ── Preview ───────────────────────────────────────────────────────────────
  function changed() {
    markDirty();
    drawPreview();
  }

  function cardHtml() {
    const chosen = [...C.data.rooms].sort(byFloor).filter(r => C.picked.has(r.id)).slice(0, 4);
    const rooms = chosen.length ? chosen : [{ name: '101' }];
    return window.HotelGuestPage.cards(rooms.map(r => ({ name: r.name, url: 'Example. Print the card to get the QR code of the room.' })), C.work, C.data);
  }

  function drawPreview() {
    byId('hgp-chips').innerHTML = VIEWS.map(([k, l]) => `<button type="button" class="cdm-chip${k === C.view ? ' on' : ''}" data-view="${k}" aria-pressed="${k === C.view}">${l}</button>`).join('');
    clearTimeout(C.timer);
    const seq = ++C.seq;
    if (C.view === 'card') {
      paint(cardHtml());
      byId('hgp-note').textContent = 'The QR codes here are examples';
      return;
    }
    paint(null);
    byId('hgp-note').innerHTML = '<i class="fa fa-spinner fa-spin"></i> Updating...';
    C.timer = setTimeout(async () => {
      const res = await API.hotelGuestPagePreview({ ...body(), view: C.view, tab: C.part }).catch(() => ({ status: 0 }));
      if (seq !== C.seq || !isOpen()) return;
      if (res.status !== 200) {
        byId('hgp-note').textContent = errorOf(res, 'Could not load the preview. Check the internet.');
        return;
      }
      // A phone has no scroll bar
      paint(res.body.data.html.replace('</head>', '<style>::-webkit-scrollbar { width: 0; }</style></head>'));
      byId('hgp-note').textContent = isDirty() ? 'Showing your unsaved changes'
        : C.view === 'before' ? 'What everyone with the QR code sees' : 'Example. Click a button on the phone to open it';
    }, 250);
  }

  // html null = keep what is there, only fix the frame for the view
  function paint(html) {
    if (html !== null) C.pages[C.view] = html;
    paintInto(byId('hgp-stage'), html);
    const big = byId(BIG_ID)?.querySelector('.cdm-big-stage');
    if (big) paintInto(big, html);
  }

  function paintInto(stage, html) {
    let box = stage.querySelector('.mds-frame');
    if (box?.dataset.kind !== C.view) {
      stage.innerHTML = `<div class="mds-frame is-${C.view === 'card' ? 'print' : 'page'}" data-kind="${C.view}"><iframe title="Guest page preview" sandbox="allow-same-origin" tabindex="-1"></iframe></div>`;
      box = stage.firstElementChild;
      fitFrame(stage);
      html ??= C.pages[C.view] ?? null;
    }
    if (html === null) return;
    const frame = box.querySelector('iframe'), doc = frame.contentDocument;
    if (C.view !== 'card' && frame.dataset.ready && doc?.querySelector('main')) {
      // Same page, new look: swap it in place so it does not jump back to the top
      const next = new DOMParser().parseFromString(html, 'text/html');
      const top = doc.scrollingElement.scrollTop, font = d => d.querySelector('link[rel="stylesheet"]')?.href;
      if (font(doc) === font(next)) doc.querySelector('style').textContent = next.querySelector('style').textContent;
      else doc.head.innerHTML = next.head.innerHTML;
      doc.documentElement.removeAttribute('style'); // from photoMoved: the new page has these values
      doc.body.className = next.body.className;
      doc.body.innerHTML = next.body.innerHTML;
      doc.scrollingElement.scrollTop = top;
      return;
    }
    frame.onload = () => {
      frame.dataset.ready = '1';
      // Scripts do not run in there: a click opens the service by asking the server for the page with it
      frame.contentDocument.addEventListener('click', e => {
        const go = e.target.closest('[data-tab]')?.dataset.tab, shut = e.target.closest('[data-close]') || e.target.id === 'sheet';
        if (!go && !shut) return;
        C.part = go || null;
        drawPreview();
      });
      frame.contentDocument.addEventListener('submit', e => e.preventDefault());
    };
    frame.srcdoc = html;
    fitFrame(stage);
  }

  // Draw at the real width and scale down to the space there is
  function fitFrame(stage) {
    const box = stage.querySelector('.mds-frame');
    if (!box || !stage.clientWidth) return;
    const frame = box.querySelector('iframe'), big = stage.classList.contains('cdm-big-stage'), phone = C.view !== 'card';
    const [w, h] = phone ? PHONE : A4, border = phone ? 20 : 0, aside = stage.closest('.mds-aside');
    const room = big ? stage.clientHeight - 10 : aside.getBoundingClientRect().height - (stage.offsetTop - aside.offsetTop) - 20;
    const maxH = Math.max(320, Math.min(room, big ? 2000 : 660)) - border;
    const maxW = Math.min(stage.clientWidth, big ? 980 : phone ? 320 : 400) - border - 2;
    const k = phone ? Math.min(maxW / w, 1) : Math.min(maxW / w, maxH / h);
    const outH = Math.min(maxH, h * k);
    box.style.width = `${Math.floor(w * k) + border}px`;
    box.style.height = `${Math.floor(outH) + border}px`;
    frame.style.width = `${w}px`;
    frame.style.height = `${Math.ceil(outH / k)}px`;
    frame.style.transform = `scale(${k})`;
    frame.style.pointerEvents = phone ? 'auto' : 'none';
  }

  function openBig() {
    if (byId(BIG_ID)) return;
    const wrap = document.createElement('div');
    wrap.id = BIG_ID;
    wrap.className = 'cdm-big-wrap';
    wrap.innerHTML = `
      <div class="cdm-big-panel mds-big-panel" role="dialog" aria-label="Big preview">
        <div class="cdm-big-head">
          <div class="cdm-big-title" style="flex:1"><b><i class="fa fa-eye"></i> ${VIEWS.find(v => v[0] === C.view)[1]}</b><small>Guest Page</small></div>
          <button type="button" class="mac-close-btn" data-big-close title="Close (Esc)"><i class="fa fa-xmark"></i></button>
        </div>
        <div class="cdm-big-stage"></div>
      </div>`;
    document.body.appendChild(wrap);
    const stage = wrap.querySelector('.cdm-big-stage');
    paintInto(stage, null);
    C.bigObserver = new ResizeObserver(() => requestAnimationFrame(() => fitFrame(stage)));
    C.bigObserver.observe(stage);
    wrap.addEventListener('mousedown', e => { if (e.target === wrap) closeBig(); });
    wrap.querySelector('[data-big-close]').addEventListener('click', closeBig);
    C.bigKey = e => {
      if (e.key !== 'Escape') return;
      e.preventDefault();
      e.stopPropagation();
      closeBig();
    };
    document.addEventListener('keydown', C.bigKey, true);
    requestAnimationFrame(() => wrap.classList.add('in'));
  }

  function closeBig() {
    const wrap = byId(BIG_ID);
    if (!wrap) return;
    C.bigObserver.disconnect();
    document.removeEventListener('keydown', C.bigKey, true);
    wrap.remove();
  }

  // ── Save ──────────────────────────────────────────────────────────────────
  function markDirty() {
    const btn = byId('hgp-save');
    if (!btn) return;
    const dirty = isDirty(), foot = byId('hgp-foot-note');
    foot.classList.toggle('dirty', dirty);
    foot.innerHTML = dirty ? '<i class="fa fa-circle"></i> Unsaved changes <span class="mds-key"><kbd>Ctrl</kbd>+<kbd>S</kbd> to save</span>' : '<i class="fa fa-circle-check"></i> All changes saved';
    const [st, html] = C.saving ? ['saving', '<span class="bp-save-spin"></span> Saving...']
      : dirty ? ['ready', '<i class="fa fa-check"></i> Save changes']
        : C.flash ? ['saved', '<i class="fa fa-circle-check"></i> Saved'] : ['idle', '<i class="fa fa-check"></i> Saved'];
    btn.className = `po-btn-primary bp-save-btn is-${st}`;
    btn.innerHTML = html;
    btn.disabled = st !== 'ready';
    byId('hgp-title-sub').innerHTML = subTitle();
  }

  function showError(msg) {
    const a = byId('hgp-alert');
    if (!a) { if (msg) toast(msg, 'error'); return; }
    a.textContent = msg;
    a.style.display = msg ? '' : 'none';
    if (msg) byId('hgp-content').scrollTop = 0;
  }

  async function save() {
    if (C.saving) return false;
    // Typed, but Add was not clicked
    for (const service of ['requests', 'problems']) {
      const typed = byId('hgp-content')?.querySelector(`[data-own="${service}"]`);
      if (typed?.value.trim() && !addOwn(typed)) return false;
    }
    if (!isDirty()) return true;
    C.saving = true;
    clearTimeout(C.flashTimer);
    C.flash = false;
    showError('');
    markDirty();
    const sent = JSON.stringify(C.work);
    const res = await API.hotelSaveGuestPage(body()).catch(() => ({ status: 0 }));
    C.saving = false;
    if (res.status !== 200) {
      markDirty();
      showError(errorOf(res, 'Could not save the guest page. Try again.'));
      return false;
    }
    const after = C.work;
    take(res.body.data);
    if (JSON.stringify(after) !== sent) C.work = after; // changed while saving
    window.HotelGuestPage.watch(); // it may be on now
    C.flash = true;
    C.flashTimer = setTimeout(() => { C.flash = false; markDirty(); }, 2200);
    // While somebody types, only the footer changes: drawing the section again would take the cursor away
    if (byId('hgp-content')?.contains(document.activeElement) && document.activeElement.matches('input, textarea')) changed();
    else if (isOpen()) renderSection();
    return true;
  }

  // ── Wiring ────────────────────────────────────────────────────────────────
  // Delegated: the ribbon can be redrawn (ribbon customise)
  document.addEventListener('click', e => { if (e.target.closest('#rb-hotel-guest-page, #htl-guest-page')) open(); });
  document.addEventListener('keydown', e => {
    if (!(e.ctrlKey || e.metaKey) || e.key.toLowerCase() !== 's' || !isOpen() || !C.work || win().querySelector('.bp-sheet-wrap')) return;
    e.preventDefault();
    save();
  });

  return { open };
})();
