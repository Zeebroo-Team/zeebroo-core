/*
 * Menu Designer (Restaurant ribbon, and Design on each menu in Restaurant > Menus).
 *
 * Designs the public menu page customers open from a QR code, the QR code itself,
 * a table card and the printed menu. Same window as Kitchen Display Settings:
 * sections on the left, options in the middle, a live preview on the right.
 *
 * Server: Modules/Restaurant MenuDesignApiController. It draws the phone page and the
 * printed menu (public-menu.blade.php), so the preview is the real page. The QR code
 * and the table card are drawn here.
 *
 * Shares the cdm- / bp- / jt- styles with customer-display-manager.js.
 * Uses globals from app.js / api.js / qrcode.js: API, escHtml, toast, appConfirm, openImgPicker, qrcode.
 */
window.MenuDesigner = (() => {
  'use strict';

  const MODAL_ID = 'mds-modal';
  const BIG_ID = 'mds-big';
  const E = window.electronAPI || {};
  const SLUG_RE = /^[a-z0-9]+(-[a-z0-9]+)*$/;
  // Preview sizes in CSS px: a phone, and paper at 96 dpi (same as @page in public-menu.blade.php)
  const PAPER = { a4: [794, 1123], a5: [559, 794], card: [397, 559] };
  const PHONE_W = 390;

  const NAV = [
    ['Look', [
      ['template', 'fa-swatchbook', 'Template', 'Ready designs to start from'],
      ['background', 'fa-image', 'Background', 'Ready, colour or your photo'],
      ['colors', 'fa-palette', 'Colours & text', 'Colours, font, text size'],
    ]],
    ['Content', [
      ['header', 'fa-heading', 'Header', 'Logo, name, welcome text'],
      ['items', 'fa-utensils', 'Items', 'Photos, prices, sold out'],
    ]],
    ['Share', [
      ['publish', 'fa-globe', 'Publish', 'Public page and web address'],
      ['qr', 'fa-qrcode', 'QR code', 'Colour, shape, download'],
      ['print', 'fa-print', 'Print', 'Table card and printed menu'],
    ]],
  ];
  const NAV_FLAT = NAV.flatMap(([, items]) => items);
  const VIEWS = [['page', 'Phone'], ['print', 'Printed menu'], ['qr', 'QR code'], ['card', 'Table card']];

  const clone = o => JSON.parse(JSON.stringify(o));
  const esc = s => escHtml(String(s ?? ''));
  const byId = id => document.getElementById(id);
  const win = () => document.querySelector(`#${MODAL_ID} .mac-window`);

  const C = {
    data: null,      // server payload
    menuId: null,    // null = main menu
    live: null,      // saved { slug, is_public, design }, design null = same look as the main menu
    work: null,      // working copy
    tab: 'template',
    view: 'page',
    paper: 'a4',
    pages: {},       // last HTML drawn per view
    seq: 0,
    timer: null,
    saving: false,
    busy: false,     // a download is running
    flash: false,
    flashTimer: null,
    bigObserver: null,
    bigKey: null,
  };

  const isOpen = () => {
    const el = byId(MODAL_ID);
    return !!el && el.style.display === 'flex' && !el.classList.contains('mac-out');
  };
  const isDirty = () => !!C.work && JSON.stringify(C.work) !== JSON.stringify(C.live);
  const target = () => C.data.targets.find(t => t.menu_id === C.menuId);
  const isMain = () => C.menuId === null;
  const design = () => C.work.design || C.data.main_design;
  const firstError = (res, fallback) => Object.values(res?.body?.errors || {}).flat()[0] || res?.body?.message || fallback;

  // ── Data ──────────────────────────────────────────────────────────────────
  async function load() {
    const res = await API.rstMenuDesigner().catch(() => ({ status: 0 }));
    if (res.status !== 200 || !res.body?.data) return firstError(res, 'Could not load the Menu Designer. Check the internet and try again.');
    C.data = res.body.data;
    return null;
  }

  function takeTarget(menuId) {
    C.menuId = C.data.targets.some(t => t.menu_id === menuId) ? menuId : null;
    const t = target();
    C.live = { slug: t.slug, is_public: t.is_public, design: t.design || (isMain() ? C.data.main_design : null) };
    C.live = clone(C.live);
    C.work = clone(C.live);
  }

  // ── Window ────────────────────────────────────────────────────────────────
  async function open(menuId = null) {
    if (isOpen()) return;
    C.tab = 'template';
    C.view = 'page';
    C.pages = {};
    let el = byId(MODAL_ID);
    if (!el) {
      el = document.createElement('div');
      el.id = MODAL_ID;
      el.className = 'modal-overlay mac-overlay';
      el.addEventListener('mousedown', e => { if (e.target === el) requestClose(); });
      document.body.appendChild(el);
    }
    C.work = null;
    el.innerHTML = `<div class="mac-window jt-window bp-window cdm-window mds-window">${titlebar()}
      <div class="bp-loading"><i class="fa fa-spinner fa-spin"></i><span>Loading the Menu Designer...</span></div></div>`;
    el.querySelector('[data-mac-close]').addEventListener('click', requestClose);
    el.classList.remove('mac-out', 'mac-in');
    el.style.display = 'flex';
    void el.offsetWidth;
    el.classList.add('mac-in');

    const error = await load();
    if (!isOpen()) return; // closed while loading
    if (error) {
      win().querySelector('.bp-loading').innerHTML = `<i class="fa fa-triangle-exclamation"></i><span>${esc(error)}</span>
        <button type="button" class="po-btn-ghost" data-retry>Try again</button>`;
      win().querySelector('[data-retry]').addEventListener('click', () => { byId(MODAL_ID).style.display = 'none'; open(menuId); });
      return;
    }
    takeTarget(menuId);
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

  // false = stay on this design
  async function settleChanges() {
    if (!isDirty()) return true;
    const choice = await askUnsaved();
    if (choice === 'cancel') return false;
    if (choice === 'save') return save();
    C.work = clone(C.live);
    return true;
  }

  async function requestClose() {
    if (C.saving || win()?.querySelector('.bp-sheet-wrap')) return;
    if (await settleChanges()) closeWindow();
  }

  function askUnsaved() {
    return new Promise(resolve => {
      const wrap = document.createElement('div');
      wrap.className = 'bp-sheet-wrap';
      wrap.innerHTML = `
        <div class="bp-sheet" role="dialog" aria-modal="true">
          <span class="bp-sheet-icon"><i class="fa fa-floppy-disk"></i></span>
          <h4>Save your changes?</h4>
          <p>You changed the design of ${esc(target().name)} and have not saved it yet.</p>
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

  const subTitle = () => {
    if (!C.work) return 'Online menu, QR code and printed menu';
    return C.live.is_public
      ? '<span class="bp-live-pill"><i class="fa fa-circle"></i> Public</span> customers can open this menu'
      : '<span class="bp-live-pill draft">Not public</span> only you can see this menu page';
  };

  function titlebar() {
    return `
      <div class="mac-titlebar">
        <div class="mac-title">
          <span class="mac-title-icon"><i class="fa fa-palette"></i></span>
          <div style="min-width:0">
            <div class="mac-title-main">Menu Designer</div>
            <div class="mac-title-sub" id="mds-title-sub">${subTitle()}</div>
          </div>
        </div>
        <div class="mac-win-btns" style="margin-left:auto">
          <button type="button" class="mac-close-btn mac-zoom-btn" data-mac-zoom title="Full screen"><i class="fa fa-expand"></i></button>
          <button type="button" class="mac-close-btn" data-mac-close title="Close (Esc)"><i class="fa fa-xmark"></i></button>
        </div>
      </div>`;
  }

  // The frame is drawn once; sections swap inside it so the preview keeps its place
  function renderShell() {
    const w = win();
    w.innerHTML = `${titlebar()}
      <div class="mac-split">
        <aside class="mac-sidebar crm-rep-side jt-side">
          <div class="crm-rep-side-scroll" id="mds-side"></div>
        </aside>
        <div class="cdm-main">
          <div class="mac-detail jt-content bp-content cdm-content" id="mds-content"></div>
          <aside class="cdm-aside mds-aside">
            <div class="cdm-prev-head">
              <div class="cdm-prev-head-row">
                <b><i class="fa fa-eye"></i> Live preview</b>
                <button type="button" class="cdm-prev-big-btn" id="mds-prev-big"><i class="fa fa-up-right-and-down-left-from-center"></i> Big preview</button>
              </div>
              <small id="mds-note"></small>
            </div>
            <div class="cdm-prev-chips" id="mds-chips"></div>
            <div class="mds-stage" id="mds-stage"></div>
          </aside>
        </div>
      </div>
      <div class="po-aim-footer mac-footer jt-footer">
        <span class="jt-foot-note bp-foot-note" id="mds-foot-note"></span>
        <button type="button" class="po-btn-ghost" data-mds-cancel>Close</button>
        <button type="button" class="po-btn-primary bp-save-btn" id="mds-save" title="Save (Ctrl+S)"></button>
      </div>`;
    if (w.classList.contains('mac-zoomed')) {
      const zb = w.querySelector('[data-mac-zoom]');
      zb.title = 'Exit full screen';
      zb.innerHTML = '<i class="fa fa-compress"></i>';
    }
    w.querySelectorAll('[data-mac-close], [data-mds-cancel]').forEach(b => b.addEventListener('click', requestClose));
    byId('mds-save').addEventListener('click', save);
    byId('mds-prev-big').addEventListener('click', openBig);
    new ResizeObserver(() => requestAnimationFrame(() => { if (byId('mds-stage')) fitFrame(byId('mds-stage')); })).observe(w.querySelector('.mds-aside'));
    byId('mds-chips').addEventListener('click', e => {
      const v = e.target.closest('[data-view]')?.dataset.view;
      if (v) showView(v);
    });
    renderSection();
  }

  function goTo(tab) {
    if (C.tab === tab) return;
    C.tab = tab;
    if (tab === 'qr') C.view = 'qr';
    else if (tab === 'print') C.view = 'print';
    else C.view = 'page';
    renderSection();
    byId('mds-content').scrollTop = 0;
  }

  async function switchTarget(value) {
    const id = value === '' ? null : Number(value);
    if (C.saving || !(await settleChanges())) { renderSection(); return; }
    takeTarget(id);
    C.pages = {};
    renderSection();
  }

  function renderSection() {
    const content = byId('mds-content');
    if (!content) return;
    byId('mds-side').innerHTML = `
      <div class="mds-target">
        <label for="mds-target">Menu to design</label>
        <select id="mds-target" class="svc-form-input">
          ${C.data.targets.map(t => `<option value="${t.menu_id ?? ''}"${t.menu_id === C.menuId ? ' selected' : ''}>${esc(t.name)}${t.is_active ? '' : ' (off)'}</option>`).join('')}
        </select>
        <small>${isMain() ? 'One link that always shows the menus running now.' : `A link that shows only ${esc(target().name)}.`}</small>
      </div>
      <div class="mds-nav">${NAV.map(([group, items]) => `
        <div class="crm-rep-side-title">${group}</div>
        <div class="crm-rep-groups">
          ${items.map(([sec, icon, title, sub]) => `
            <button type="button" class="crm-rep-group-btn jt-nav-item${sec === C.tab ? ' active' : ''}" data-go="${sec}">
              <i class="fa ${icon}"></i>
              <span style="min-width:0;flex:1">${title}<small>${sub}</small></span>
            </button>`).join('')}
        </div>`).join('')}</div>`;
    window.SearchSelect?.enhanceAll(byId('mds-side'));
    byId('mds-target').addEventListener('change', e => switchTarget(e.target.value));

    const nav = byId('mds-side').querySelector('.mds-nav'), here = nav.querySelector('.active');
    nav.scrollLeft = here.offsetLeft - (nav.clientWidth - here.offsetWidth) / 2; // on a small screen the menu is a row
    win().querySelector('.mds-aside').classList.toggle('has-views', C.tab === 'print'); // there the small screen keeps the choice of preview

    const sections = { template: secTemplate, background: secBackground, colors: secColors, header: secHeader, items: secItems, publish: secPublish, qr: secQr, print: secPrint };
    const scroll = content.scrollTop;
    content.innerHTML = `<div class="svc-form-alert mac-alert" id="mds-alert" style="display:none"></div>${sections[C.tab]()}${pager()}`;
    content.scrollTop = scroll;
    bind(content);
    win().querySelectorAll('[data-go]').forEach(b => b.addEventListener('click', () => goTo(b.dataset.go)));
    changed();
  }

  function pager() {
    const i = NAV_FLAT.findIndex(n => n[0] === C.tab);
    const prev = NAV_FLAT[i - 1];
    const next = NAV_FLAT[i + 1];
    return `
      <div class="bp-pager">
        ${prev ? `<button type="button" class="po-btn-ghost" data-go="${prev[0]}"><i class="fa fa-chevron-left"></i> ${prev[2]}</button>` : '<span></span>'}
        ${next ? `<button type="button" class="po-btn-ghost" data-go="${next[0]}">${next[2]} <i class="fa fa-chevron-right"></i></button>` : ''}
      </div>`;
  }

  // ── Fields. data-k: a dotted path into the design ─────────────────────────
  const get = path => path.split('.').reduce((o, k) => o[k], design());
  // A menu that follows the main menu gets a look of its own with its first change
  function own() {
    if (!C.work.design) C.work.design = clone(C.data.main_design);
    return C.work.design;
  }
  function set(path, val) {
    const keys = path.split('.');
    const last = keys.pop();
    keys.reduce((o, k) => o[k], own())[last] = val;
  }

  const secHead = (icon, title, sub) => `
    <div class="jt-sec-head">
      <span class="jt-sec-icon"><i class="fa ${icon}"></i></span>
      <div style="flex:1;min-width:0"><h4>${title}</h4><p>${sub}</p></div>
    </div>`;
  const switchRow = (attr, on, title, sub = '') => `
    <label class="jt-toggle-row cdm-toggle">
      <span><b>${title}</b>${sub ? `<small>${sub}</small>` : ''}</span>
      <input type="checkbox" class="mac-switch" ${attr}${on ? ' checked' : ''}>
    </label>`;
  const toggle = (path, title, sub) => switchRow(`data-k="${path}"`, get(path), title, sub);
  const seg = (path, label, choices) => `
    <div class="jt-toggle-row cdm-toggle">
      <span><b>${label}</b></span>
      <div class="crm-rep-ranges bp-seg" role="group" aria-label="${esc(label)}">
        ${choices.map(([v, l]) => `<button type="button" data-seg="${path}" data-val="${v}" class="${get(path) === v ? 'active' : ''}">${l}</button>`).join('')}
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
        <div class="bp-img-box">${url ? `<img src="${esc(url)}" alt="">` : `<span><i class="fa ${icon}"></i>No photo yet</span>`}</div>
        <div class="bp-img-actions">
          <b>${title}</b><small>${help}</small>
          <span>
            <button type="button" class="po-btn-ghost" data-img="${path}"><i class="fa fa-upload"></i> ${url ? 'Change' : 'Choose photo'}</button>
            ${url ? `<button type="button" class="po-btn-ghost bp-danger-ghost" data-img-clear="${path}"><i class="fa fa-trash"></i> Remove</button>` : ''}
          </span>
        </div>
      </div>`;
  };
  const note = (html, cls = '') => `<div class="cdm-note ${cls}"><i class="fa ${cls === 'ok' ? 'fa-circle-check' : 'fa-circle-info'}"></i><span>${html}</span></div>`;

  const LIGHT_TEXT = '#f5f1e8';
  const DARK_TEXT = '#1f2937';
  const ACCENTS = ['#8c2f1b', '#dc2626', '#ea580c', '#f59e0b', '#c9a45c', '#16a34a', '#0b7285', '#2563eb', '#7c3aed', '#db2777', '#111111'];

  // WCAG brightness and contrast
  function luminance(hex) {
    const [r, g, b] = [1, 3, 5].map(i => parseInt(hex.slice(i, i + 2), 16) / 255)
      .map(v => (v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4));
    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
  }
  function contrast(a, b) {
    const [x, y] = [luminance(a), luminance(b)].sort((p, q) => q - p);
    return (x + 0.05) / (y + 0.05);
  }
  const readyBg = key => C.data.options.backgrounds.find(b => b.key === key);

  function colorWarning() {
    const d = design();
    if (contrast(d.colors.text, d.colors.panel) < 3) return 'The text and the item card have almost the same colour, so the menu is hard to read. Change one of them.';
    if (contrast(d.colors.accent, d.colors.panel) < 2) return 'The main colour is hard to read on the item card. Change one of them.';
    const behind = d.background.type === 'ready' ? (readyBg(d.background.ready).dark ? '#1a1a1a' : '#f2efe8') : d.background.color;
    if (contrast(d.colors.text, behind) < 3) return 'The text colour is hard to read on this background. Change the text colour or the background.';
    return '';
  }
  const warningHtml = () => `<div data-color-warning>${colorWarning() ? note(esc(colorWarning())) : ''}</div>`;

  // ── Sections ──────────────────────────────────────────────────────────────
  function secTemplate() {
    return `
      <section class="jt-sec">
        ${secHead('fa-swatchbook', 'Template', 'Pick a design to start from. You can change every part of it after.')}
        ${isMain() ? '' : switchRow('data-follow', !C.work.design, 'Same look as the main menu', 'Turn off, or change anything here, to give this menu its own look.')}
        <div class="cdm-tps mds-tps">
          ${C.data.options.templates.map(t => {
            const d = t.design;
            return `
            <button type="button" class="cdm-tp${design().template === t.key ? ' on' : ''}" data-tpl="${t.key}" aria-pressed="${design().template === t.key}">
              <span class="mds-art${d.items.layout === 'grid' ? ' grid' : ''}" style="background:${esc(readyBg(d.background.ready).css)};--p:${d.colors.panel};--t:${d.colors.text};--a:${d.colors.accent}">
                <em></em><u><i></i><i></i><i></i><i></i></u>
              </span>
              <b>${esc(t.name)}</b><small>${esc(t.hint)}</small>
            </button>`;
          }).join('')}
        </div>
        <small class="bp-help">Changing the template keeps your logo, texts, photos and QR code.</small>
      </section>`;
  }

  function secBackground() {
    const type = get('background.type');
    return `
      <section class="jt-sec">
        ${secHead('fa-image', 'Background', 'What is behind the menu.')}
        ${seg('background.type', 'Use', [['ready', 'Ready background'], ['color', 'Plain colour'], ['image', 'My photo']])}
        ${type === 'ready' ? `
          <div class="mds-bgs">
            ${C.data.options.backgrounds.map(b => `
              <button type="button" class="mds-bg${get('background.ready') === b.key ? ' on' : ''}" data-bg="${b.key}" aria-pressed="${get('background.ready') === b.key}">
                <span style="background:${esc(b.css)}"></span><b>${esc(b.name)}</b>
              </button>`).join('')}
          </div>` : ''}
        ${type === 'color' ? color('background.color', 'Background colour', ['#ffffff', '#faf7f0', '#f1f5f9', '#fde68a', '#fecaca', '#bbf7d0', '#1e293b', '#111111']) : ''}
        ${type === 'image' ? `
          ${imagePick('background.image_url', 'Background photo', 'A tall photo works best, 1080 x 1920 or larger.', 'fa-image')}
          ${range('background.shade', 'Shade over the photo', 0, 90, 5)}
          <small class="bp-help">More shade makes the text easier to read.</small>
          ${color('background.color', 'Shade colour', ['#000000', '#1c1917', '#1e293b', '#ffffff', '#faf7f0'])}` : ''}
        ${warningHtml()}
      </section>`;
  }

  function secColors() {
    return `
      <section class="jt-sec">
        ${secHead('fa-palette', 'Colours & text', 'Used on the phone page, the printed menu and the table card.')}
        ${color('colors.accent', 'Main colour (category names and prices)', ACCENTS)}
        ${color('colors.text', 'Text', ['#111111', '#1f2937', '#3b2f24', '#0b3c49', '#f5f1e8', '#ffffff'])}
        ${color('colors.panel', 'Item card', ['#ffffff', '#fffdf7', '#fff8e1', '#f1f5f9', '#23272e', '#141821'])}
        ${warningHtml()}
        <div class="svc-form-group">
          <label class="svc-form-label">Font</label>
          <div class="cdm-cats">
            ${C.data.options.fonts.map(f => `<button type="button" class="cdm-cat${get('font') === f.key ? ' on' : ''}" data-font="${f.key}" aria-pressed="${get('font') === f.key}">${esc(f.name)}</button>`).join('')}
          </div>
        </div>
        ${range('text_scale', 'Text size', 80, 140, 5)}
      </section>`;
  }

  function secHeader() {
    const r = C.data.restaurant;
    return `
      <section class="jt-sec">
        ${secHead('fa-heading', 'Header', 'The top of the menu.')}
        <div class="cdm-group">
          ${toggle('header.show_logo', 'Logo', r.logo_url ? '' : 'You have no logo yet. Add one in Business Settings.')}
          ${toggle('header.show_name', 'Restaurant name')}
        </div>
        ${get('header.show_name') ? `
          <div class="svc-form-group">
            <label class="svc-form-label" for="mds-name">Name on the menu</label>
            <input type="text" class="svc-form-input" id="mds-name" data-k="header.name" maxlength="80" value="${esc(get('header.name'))}" placeholder="${esc(r.name)}">
          </div>` : ''}
        <div class="svc-form-group">
          <label class="svc-form-label" for="mds-welcome">Welcome text</label>
          <textarea class="svc-form-input" id="mds-welcome" data-k="header.welcome" rows="3" maxlength="300" placeholder="Fresh food, made for you">${esc(get('header.welcome'))}</textarea>
        </div>
        ${imagePick('header.cover_url', 'Cover photo', 'A wide photo across the top, 1600 x 600 is best. Optional.', 'fa-panorama')}
      </section>`;
  }

  function secItems() {
    return `
      <section class="jt-sec">
        ${secHead('fa-utensils', 'Items', 'What each dish shows. Dishes and prices come from your menus.')}
        ${seg('items.layout', 'Show items as', [['list', 'List'], ['grid', 'Grid']])}
        <div class="cdm-group">
          ${toggle('items.photos', 'Photos', 'Only dishes that have a photo in Menu Items.')}
          ${toggle('items.prices', 'Prices')}
          ${toggle('items.descriptions', 'Descriptions')}
          ${toggle('items.tags', 'Dietary tags', 'Vegan, halal, spicy and so on.')}
          ${toggle('items.sold_out', 'Sold out items', 'On: they stay on the menu, marked Sold out. Off: they are hidden.')}
        </div>
      </section>`;
  }

  const slugOk = () => SLUG_RE.test(C.work.slug) && C.work.slug.length >= 3;
  const pageUrl = () => C.data.base_url + C.work.slug;

  // Who can reach the server's address
  function reachNote() {
    const host = new URL(C.data.base_url).hostname;
    if (/^(localhost|127\.|\[?::1)/.test(host)) return 'This address works only on this computer, because your server runs here. Customers can open the menu once your server is on the internet.';
    if (/^(10\.|192\.168\.|172\.(1[6-9]|2\d|3[01])\.)|\.local$/.test(host) || !host.includes('.')) return 'This address works only for phones on your own Wi-Fi. For everyone else, your server must be on the internet.';
    return '';
  }

  function secPublish() {
    const on = C.work.is_public;
    return `
      <section class="jt-sec">
        ${secHead('fa-globe', 'Publish', 'Customers open the menu in their browser. No app and no sign-in, and they can only look.')}
        ${switchRow('data-public', on, 'Public page', on ? 'Anyone with the link or the QR code can open it.' : 'Off: the link and the QR code show nothing.')}
        <div class="svc-form-group">
          <label class="svc-form-label" for="mds-slug">Web address</label>
          <div class="bp-inline">
            <span class="bp-url-field"><span class="bp-url-base"><bdi>${esc(C.data.base_url.replace(/^https?:\/\//, ''))}</bdi></span><input type="text" id="mds-slug" maxlength="70" value="${esc(C.work.slug)}" spellcheck="false"></span>
            <button type="button" class="po-btn-ghost" data-link="copy"><i class="fa fa-copy"></i> Copy</button>
            <button type="button" class="po-btn-ghost" data-link="open"><i class="fa fa-arrow-up-right-from-square"></i> Open</button>
          </div>
          <small class="bp-help"><i class="fa fa-circle-info"></i> Small letters, numbers and hyphens. Changing it stops QR codes you already printed.</small>
        </div>
        ${reachNote() ? note(esc(reachNote())) : ''}
        ${note('New dishes, prices and sold out items show on the page by themselves. You do not need a new QR code.', 'ok')}
      </section>`;
  }

  function secQr() {
    const hasLogo = !!C.data.restaurant.logo_data;
    return `
      <section class="jt-sec">
        ${secHead('fa-qrcode', 'QR code', `Opens ${isMain() ? 'the menus running now' : esc(target().name)} on the customer's phone.`)}
        ${color('qr.color', 'Colour', ['#111111', '#1e3a8a', '#0b5d3b', '#7f1d1d', '#5b21b6', '#7c2d12'])}
        <div data-qr-warning>${qrWarning()}</div>
        ${seg('qr.shape', 'Shape', [['square', 'Square'], ['rounded', 'Rounded'], ['dots', 'Dots']])}
        <div class="cdm-group">
          ${hasLogo ? toggle('qr.logo', 'Logo in the middle') : switchRow('disabled', false, 'Logo in the middle', C.data.restaurant.logo_url ? 'This logo cannot be used here. Upload it again in Business Settings as a PNG or JPG under 3 MB.' : 'Upload a logo in Business Settings to use it here.')}
          ${toggle('qr.show_url', 'Web address under the code', 'For customers who cannot scan.')}
        </div>
        <div class="svc-form-group">
          <label class="svc-form-label" for="mds-qr-text">Text under the code</label>
          <input type="text" class="svc-form-input" id="mds-qr-text" data-k="qr.text" maxlength="60" value="${esc(get('qr.text'))}" placeholder="No text">
        </div>
        <div class="mds-dl">
          <div><b>Download the QR code</b><small>PNG for WhatsApp, Facebook or your own design. PDF for a print shop.</small></div>
          <button type="button" class="po-btn-ghost" data-dl="qr-png"><i class="fa fa-file-image"></i> PNG</button>
          <button type="button" class="po-btn-ghost" data-dl="qr-pdf"><i class="fa fa-file-pdf"></i> PDF</button>
        </div>
      </section>`;
  }

  function secPrint() {
    return `
      <section class="jt-sec">
        ${secHead('fa-print', 'Print', 'Ready to print, in the same design.')}
        <div class="mds-dl">
          <div><b>Table card</b><small>QR code with your logo and text. A6 size, for every table.</small></div>
          <button type="button" class="po-btn-ghost" data-show="card"><i class="fa fa-eye"></i> Show</button>
          <button type="button" class="po-btn-ghost" data-dl="card-jpg"><i class="fa fa-file-image"></i> JPG</button>
          <button type="button" class="po-btn-ghost" data-dl="card"><i class="fa fa-file-pdf"></i> PDF</button>
        </div>
        <div class="mds-dl">
          <div><b>Printed menu</b><small>The full menu with every dish. ${isMain() ? 'Has every menu that is turned on.' : ''} Print it again when prices change.</small></div>
          <div class="crm-rep-ranges bp-seg" role="group" aria-label="Paper size">
            ${[['a4', 'A4'], ['a5', 'A5']].map(([v, l]) => `<button type="button" data-paper="${v}" class="${C.paper === v ? 'active' : ''}">${l}</button>`).join('')}
          </div>
          <button type="button" class="po-btn-ghost" data-dl="menu"><i class="fa fa-file-pdf"></i> PDF</button>
        </div>
      </section>`;
  }

  // ── Events ────────────────────────────────────────────────────────────────
  function bind(el) {
    const on = (sel, type, fn) => el.querySelectorAll(sel).forEach(x => x.addEventListener(type, () => fn(x)));

    on('input[data-k], textarea[data-k]', 'input', inp => {
      const val = inp.type === 'checkbox' ? inp.checked : inp.type === 'range' ? Number(inp.value) : inp.value;
      set(inp.dataset.k, val);
      if (inp.dataset.k === 'header.show_name') { renderSection(); return; }
      if (inp.type === 'range') inp.parentElement.querySelector('output').textContent = `${inp.value}%`;
      if (inp.type === 'color') colorChanged(el, inp.dataset.k);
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
    on('[data-follow]', 'change', inp => {
      C.work.design = inp.checked ? null : clone(C.live.design || C.data.main_design);
      renderSection();
    });
    on('[data-bg]', 'click', b => { pickReadyBg(b.dataset.bg); renderSection(); });
    on('[data-img]', 'click', b => openImgPicker((_id, url) => {
      if (!url || !isOpen()) return;
      set(b.dataset.img, url);
      renderSection();
    }));
    on('[data-img-clear]', 'click', b => { set(b.dataset.imgClear, ''); renderSection(); });

    on('[data-public]', 'change', inp => { C.work.is_public = inp.checked; renderSection(); });
    on('#mds-slug', 'input', inp => {
      const clean = inp.value.toLowerCase().replace(/[\s_]+/g, '-').replace(/[^a-z0-9-]/g, '');
      if (clean !== inp.value) inp.value = clean;
      C.work.slug = clean;
      changed();
    });
    on('[data-link]', 'click', b => useLink(b.dataset.link, b));
    on('[data-show]', 'click', b => showView(b.dataset.show));
    on('[data-paper]', 'click', b => { C.paper = b.dataset.paper; C.view = 'print'; renderSection(); });
    on('[data-dl]', 'click', b => download(b.dataset.dl, b));
  }

  function colorChanged(el, path) {
    el.querySelectorAll(`[data-swatch="${path}"]`).forEach(s => s.classList.toggle('on', s.dataset.val === get(path)));
    const warn = el.querySelector('[data-color-warning]');
    if (warn) warn.outerHTML = warningHtml();
    const qr = el.querySelector('[data-qr-warning]');
    if (qr) qr.innerHTML = qrWarning();
  }

  function applyTemplate(key) {
    const next = clone(C.data.options.templates.find(t => t.key === key).design);
    const cur = design();
    C.work.design = {
      ...next,
      background: { ...next.background, image_url: cur.background.image_url, shade: cur.background.shade },
      text_scale: cur.text_scale,
      header: clone(cur.header),
      items: { ...clone(cur.items), layout: next.items.layout },
      qr: clone(cur.qr),
    };
  }

  // Dark text on a dark background cannot be read, so the colours follow when it flips
  function pickReadyBg(key) {
    set('background.ready', key);
    const dark = readyBg(key).dark;
    if (dark === luminance(get('colors.text')) > 0.4) return;
    set('colors.text', dark ? LIGHT_TEXT : DARK_TEXT);
    set('colors.panel', dark ? '#23272e' : '#ffffff');
    if (contrast(get('colors.accent'), get('colors.panel')) < 3) set('colors.accent', dark ? '#f59e0b' : '#8c2f1b');
  }

  // The link and the QR code point at the saved address
  function linkReady() {
    if (!slugOk()) { showError('Use at least 3 small letters, numbers and single hyphens in the web address.'); return false; }
    if (!target().saved || C.work.slug !== C.live.slug) { toast('Save your changes first, so the link opens this menu.', 'info'); return false; }
    return true;
  }

  // The button itself turns into a green "Copied" for a moment
  function showCopied(btn) {
    clearTimeout(btn._copied);
    btn.style.minWidth = `${btn.offsetWidth}px`; // the buttons beside it must not move
    btn.classList.add('mds-copied');
    btn.innerHTML = '<i class="fa fa-check"></i> Copied';
    btn._copied = setTimeout(() => {
      btn.classList.remove('mds-copied');
      btn.innerHTML = '<i class="fa fa-copy"></i> Copy';
      btn.style.minWidth = '';
    }, 1600);
  }

  async function useLink(action, btn) {
    if (!linkReady()) return;
    if (action === 'copy') {
      try { await copyToClipboard(pageUrl()); showCopied(btn); } catch { toast('Could not copy the link.', 'error'); }
      return;
    }
    if (!C.live.is_public) { toast('Turn on Public page and save first.', 'info'); return; }
    E.openExternal?.(pageUrl());
  }

  // ── QR code (SVG, so it stays sharp at any size) ──────────────────────────
  const tooLight = ink => contrast(ink, '#ffffff') < 3; // does not scan on white
  const qrWarning = () => (tooLight(get('qr.color')) ? note('This colour is too light to scan, so the code is drawn in black.') : '');
  const qrLogo = () => (get('qr.logo') ? C.data.restaurant.logo_data : null);

  // One module per unit, with the 4-module quiet zone around it. Also draws the room cards (hotel-guest-page.js)
  function drawQr(text, { color: wanted, shape, logo = null, dot = 0.44 }) {
    const qr = qrcode(0, logo ? 'H' : 'M'); // a logo covers some of the code, so it needs more repair data
    qr.addData(text);
    qr.make();
    const n = qr.getModuleCount();
    const size = n + 8;
    const ink = tooLight(wanted) ? '#111111' : wanted;
    const hole = logo ? Math.round(n * 0.23) | 1 : 0;
    const from = (n - hole) / 2;
    const covered = (r, c) => hole && r >= from && r < from + hole && c >= from && c < from + hole;
    const inEye = (r, c) => (r < 7 && (c < 7 || c >= n - 7)) || (r >= n - 7 && c < 7);
    const dark = (r, c) => r >= 0 && c >= 0 && r < n && c < n && qr.isDark(r, c) && !covered(r, c);

    let path = '';
    for (let r = 0; r < n; r += 1) {
      for (let c = 0; c < n; c += 1) {
        if (!dark(r, c)) continue;
        const x = c + 4, y = r + 4;
        if (shape === 'square') { path += `M${x} ${y}h1v1h-1z`; continue; }
        if (inEye(r, c)) continue;
        if (shape === 'dots') { path += `M${x + 0.5 - dot} ${y + 0.5}a${dot} ${dot} 0 1 0 ${dot * 2} 0a${dot} ${dot} 0 1 0 ${-dot * 2} 0z`; continue; }
        // Rounded: only corners without a neighbour
        const [t, b, l, ri] = [dark(r - 1, c), dark(r + 1, c), dark(r, c - 1), dark(r, c + 1)];
        const k = open_ => (open_ ? 0.5 : 0);
        const [tl, tr, br, bl] = [k(!t && !l), k(!t && !ri), k(!b && !ri), k(!b && !l)];
        path += `M${x + tl} ${y}H${x + 1 - tr}a${tr} ${tr} 0 0 1 ${tr} ${tr}V${y + 1 - br}a${br} ${br} 0 0 1 ${-br} ${br}H${x + bl}a${bl} ${bl} 0 0 1 ${-bl} ${-bl}V${y + tl}a${tl} ${tl} 0 0 1 ${tl} ${-tl}z`;
      }
    }
    const eyes = shape === 'square' ? '' : [[4, 4], [n - 3, 4], [4, n - 3]].map(([x, y]) => `
      <rect x="${x + 0.5}" y="${y + 0.5}" width="6" height="6" rx="1.7" fill="none" stroke="${ink}" stroke-width="1"/>
      <rect x="${x + 2}" y="${y + 2}" width="3" height="3" rx=".9" fill="${ink}"/>`).join('');
    const at = from + 4;
    return {
      size,
      svg: `<rect width="${size}" height="${size}" fill="#fff"/><path d="${path}" fill="${ink}"${shape === 'square' ? ' shape-rendering="crispEdges"' : ''}/>${eyes}
        ${logo ? `<image href="${logo}" x="${at + 0.4}" y="${at + 0.4}" width="${hole - 0.8}" height="${hole - 0.8}" preserveAspectRatio="xMidYMid meet"/>` : ''}`,
    };
  }

  const qrSvgBody = text => drawQr(text, { color: get('qr.color'), shape: get('qr.shape'), logo: qrLogo() });

  const qrSvg = () => {
    const { size, svg } = qrSvgBody(pageUrl());
    return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${size} ${size}">${svg}</svg>`;
  };

  const FONT = '"Segoe UI", system-ui, -apple-system, Roboto, sans-serif';
  // Largest size up to max at which the text fits the width
  function fitSize(text, weight, width, max) {
    const ctx = document.createElement('canvas').getContext('2d');
    ctx.font = `${weight} 100px ${FONT}`;
    return Math.min(max, (width / Math.max(1, ctx.measureText(text).width)) * 100);
  }
  const plainUrl = () => pageUrl().replace(/^https?:\/\//, '');

  // The code with its text and web address: 600 wide, as tall as needed
  function qrSheet() {
    const W = 600;
    const { size, svg } = qrSvgBody(pageUrl());
    const pad = (4 / size) * W; // the text lines up with the edge of the code
    const { text, show_url: showUrl } = get('qr');
    const label = text.trim();
    let y = W;
    let extra = '';
    if (label) {
      const px = fitSize(label, 700, W - pad * 2, 46);
      extra += `<text x="300" y="${y + px * 0.75}" font-size="${px}" font-weight="700" fill="#111">${esc(label)}</text>`;
      y += px * 1.3;
    }
    if (showUrl) {
      const px = fitSize(plainUrl(), 400, W - pad * 2, 26);
      extra += `<text x="300" y="${y + px * 0.8}" font-size="${px}" fill="#555">${esc(plainUrl())}</text>`;
      y += px * 1.3;
    }
    const H = Math.ceil(extra ? y + 26 : W);
    return {
      W, H,
      svg: `<svg xmlns="http://www.w3.org/2000/svg" width="${W}" height="${H}" viewBox="0 0 ${W} ${H}"><rect width="${W}" height="${H}" fill="#fff"/>
        <svg width="${W}" height="${W}" viewBox="0 0 ${size} ${size}">${svg}</svg>
        <g text-anchor="middle" font-family="${esc(FONT)}">${extra}</g></svg>`,
    };
  }

  const sheetHtml = (w, h, css, body, head = '') => `<!DOCTYPE html><html><head><meta charset="utf-8">${head}<style>
    @page { size: ${w}px ${h}px; margin: 0; } * { box-sizing: border-box; } html, body { margin: 0; } svg { display: block; } ${css}</style></head><body>${body}</body></html>`;

  // ── Table card (A6) ───────────────────────────────────────────────────────
  function cardHtml() {
    const d = design();
    const r = C.data.restaurant;
    const [w, h] = PAPER.card;
    const f = C.data.options.fonts.find(x => x.key === d.font);
    const photo = d.background.type === 'image' && d.background.image_url;
    const bg = d.background.type === 'ready' ? readyBg(d.background.ready).css : d.background.color;
    const label = d.qr.text.trim();
    return sheetHtml(w, h, `
      body { width: ${w}px; height: ${h}px; position: relative; overflow: hidden; color: ${d.colors.text}; font-family: "${f.body}", "Segoe UI", sans-serif; }
      .bg, .bg img, .bg i { position: absolute; inset: 0; width: 100%; height: 100%; } .bg img { object-fit: cover; }
      .in { position: absolute; inset: 16px; padding: 14px 18px; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 12px; text-align: center; border: 2px solid ${d.colors.accent}; border-radius: 14px; }
      .logo { width: 74px; height: 74px; object-fit: contain; background: #fff; border-radius: 16px; padding: 5px; }
      h1, h2 { margin: 0; font-family: "${f.head}", "Segoe UI", ${f.kind}; line-height: 1.2; overflow-wrap: anywhere; } h1 { font-size: 25px; } h2 { font-size: 21px; }
      .qr { width: 218px; padding: 4px; background: #fff; border-radius: 16px; overflow: hidden; border: 3px solid ${d.colors.accent}; }
      p { margin: 0; font-size: 12px; overflow-wrap: anywhere; }`, `
      <div class="bg" style="background:${esc(bg)}">${photo ? `<img src="${esc(photo)}" alt=""><i style="background:${d.background.color};opacity:${d.background.shade / 100}"></i>` : ''}</div>
      <div class="in">
        ${d.header.show_logo && r.logo_url ? `<img class="logo" src="${esc(r.logo_url)}" alt="">` : ''}
        ${d.header.show_name ? `<h1>${esc(d.header.name.trim() || r.name)}</h1>` : ''}
        <div class="qr">${qrSvg()}</div>
        ${label ? `<h2>${esc(label)}</h2>` : ''}
        ${d.qr.show_url ? `<p>${esc(plainUrl())}</p>` : ''}
      </div>`,
    `<link rel="stylesheet" href="https://fonts.googleapis.com/css2?${esc(f.q)}&amp;display=swap">`);
  }

  // ── Downloads ─────────────────────────────────────────────────────────────
  async function download(kind, btn) {
    if (C.busy) return;
    if (kind !== 'menu') {
      if (!linkReady()) return;
      if (!C.live.is_public && !(await appConfirm({
        minimal: true, title: 'This menu is not public yet',
        message: 'The QR code opens nothing until you turn on Public page in Publish and save.',
        confirmText: 'Download anyway', cancelText: 'Cancel',
      }))) return;
    }
    C.busy = true;
    const label = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Preparing...';
    try {
      const base = `${C.work.slug || 'menu'}`;
      if (kind === 'qr-png') await savePng(qrSheet(), `${base}-qr.png`);
      else if (kind === 'qr-pdf') {
        const s = qrSheet();
        await savePdf(sheetHtml(s.W, s.H, '', s.svg), `${base}-qr`, s.W, s.H);
      } else if (kind === 'card-jpg') await saveJpg(cardHtml(), `${base}-table-card`, ...PAPER.card);
      else if (kind === 'card') await savePdf(cardHtml(), `${base}-table-card`, ...PAPER.card);
      else {
        const res = await askPage('print');
        if (res.status !== 200) { toast(firstError(res, 'Could not prepare the printed menu.'), 'error'); return; }
        await savePdf(res.body.data.html, `${base}-menu-${C.paper}`, ...PAPER[C.paper]);
      }
    } catch (err) {
      console.error(err);
      toast('Could not create the file. Try again.', 'error');
    } finally {
      C.busy = false;
      btn.disabled = false;
      btn.innerHTML = label;
    }
  }

  async function savePdf(html, name, width, height) {
    const res = await E.saveDocPdf({ html, filename: `${name}.pdf`, width, height });
    if (res?.success) toast('PDF saved.', 'success');
    else if (!res?.canceled) toast(res?.error || 'Could not save the PDF.', 'error');
  }

  async function saveJpg(html, name, width, height) {
    const res = await E.saveDocJpg({ html, filename: `${name}.jpg`, width, height });
    if (res?.success) toast('JPG saved.', 'success');
    else if (!res?.canceled) toast(res?.error || 'Could not save the JPG.', 'error');
  }

  async function savePng({ svg, W, H }, name) {
    const img = new Image();
    img.src = `data:image/svg+xml;charset=utf-8,${encodeURIComponent(svg)}`;
    await img.decode();
    const cv = document.createElement('canvas');
    const k = 3; // 1800 px wide
    cv.width = W * k;
    cv.height = H * k;
    cv.getContext('2d').drawImage(img, 0, 0, cv.width, cv.height);
    const a = document.createElement('a');
    a.href = cv.toDataURL('image/png');
    a.download = name;
    document.body.appendChild(a);
    a.click();
    a.remove();
  }

  // ── Preview ───────────────────────────────────────────────────────────────
  const askPage = view => API.rstMenuDesignerPreview({ menu_id: C.menuId, design: C.work.design, view, paper: C.paper }).catch(() => ({ status: 0 }));

  function changed() {
    markDirty();
    drawPreview();
  }

  function showView(view) {
    C.view = view;
    drawPreview();
  }

  function frameSize() {
    if (C.view === 'page') return [PHONE_W, 800];
    if (C.view === 'card') return PAPER.card;
    if (C.view === 'print') return PAPER[C.paper];
    const s = qrSheet();
    return [s.W, s.H];
  }

  function drawPreview() {
    byId('mds-chips').innerHTML = VIEWS.map(([k, l]) => `<button type="button" class="cdm-chip${k === C.view ? ' on' : ''}" data-view="${k}">${l}</button>`).join('');
    clearTimeout(C.timer);
    const seq = ++C.seq;
    if (C.view === 'qr' || C.view === 'card') {
      const s = C.view === 'qr' ? qrSheet() : null;
      paint(s ? sheetHtml(s.W, s.H, '', s.svg) : cardHtml());
      byId('mds-note').textContent = isDirty() ? 'Showing your unsaved changes' : 'Ready to download';
      return;
    }
    paint(null);
    byId('mds-note').innerHTML = '<i class="fa fa-spinner fa-spin"></i> Updating...';
    C.timer = setTimeout(async () => {
      const res = await askPage(C.view);
      if (seq !== C.seq || !isOpen()) return;
      if (res.status !== 200) {
        byId('mds-note').textContent = firstError(res, 'Could not load the preview. Check the internet.');
        return;
      }
      // A phone has no scroll bar
      paint(res.body.data.html.replace('</head>', '<style>::-webkit-scrollbar { width: 0; }</style></head>'));
      byId('mds-note').textContent = isDirty() ? 'Showing your unsaved changes'
        : C.view === 'print' ? 'What you print' : isMain() ? 'With the menus running now, or all of them when none is' : 'What customers see';
    }, 250);
  }

  const viewKey = () => (C.view === 'print' ? `print-${C.paper}` : C.view);

  // html null = keep what is there, only fix the frame for the view
  function paint(html) {
    if (html !== null) C.pages[viewKey()] = html;
    paintInto(byId('mds-stage'), html);
    const big = byId(BIG_ID)?.querySelector('.cdm-big-stage');
    if (big) paintInto(big, html);
  }

  function paintInto(stage, html) {
    const kind = viewKey();
    let box = stage.querySelector('.mds-frame');
    if (box?.dataset.kind !== kind) {
      stage.innerHTML = `<div class="mds-frame is-${C.view}" data-kind="${kind}"><iframe title="Menu preview" sandbox="allow-same-origin" tabindex="-1"></iframe></div>`;
      box = stage.firstElementChild;
      fitFrame(stage);
      html ??= C.pages[kind] ?? null;
    }
    if (html === null) return;
    const frame = box.querySelector('iframe');
    const doc = frame.contentDocument;
    if (doc?.querySelector('.wrap') && frame.dataset.ready && html.includes('class="wrap"')) {
      // Same page, new look: swap it in place so it does not jump back to the top
      const next = new DOMParser().parseFromString(html, 'text/html');
      const top = doc.scrollingElement.scrollTop;
      const oldFont = doc.querySelector('link[rel="stylesheet"]')?.href;
      const newFont = next.querySelector('link[rel="stylesheet"]')?.href;
      if (oldFont === newFont) doc.querySelector('style').textContent = next.querySelector('style').textContent;
      else doc.head.innerHTML = next.head.innerHTML;
      doc.body.className = next.body.className;
      doc.body.innerHTML = next.body.innerHTML;
      doc.scrollingElement.scrollTop = top;
      return;
    }
    frame.onload = () => { frame.dataset.ready = '1'; };
    frame.srcdoc = html;
    fitFrame(stage);
  }

  // Draw at the real width and scale down to the space there is
  function fitFrame(stage) {
    const box = stage.querySelector('.mds-frame');
    if (!box || !stage.clientWidth) return;
    const frame = box.querySelector('iframe');
    const big = stage.classList.contains('cdm-big-stage');
    const [w, h] = frameSize();
    const scroll = C.view === 'page' || C.view === 'print';
    const border = C.view === 'page' ? 20 : 0;
    const aside = stage.closest('.mds-aside');
    const room = big ? stage.clientHeight - 10
      : aside.getBoundingClientRect().height - (stage.offsetTop - aside.offsetTop) - 20;
    const maxH = Math.max(320, Math.min(room, big ? 2000 : 660)) - border;
    const maxW = Math.min(stage.clientWidth, big ? 980 : C.view === 'page' ? 320 : 400) - border - 2;
    let k = maxW / w;
    if (!scroll) k = Math.min(k, maxH / h);
    if (C.view === 'page') k = Math.min(k, 1);
    const outH = Math.min(maxH, h * k);
    box.style.width = `${Math.floor(w * k) + border}px`;
    box.style.height = `${Math.floor(outH) + border}px`;
    frame.style.width = `${w}px`;
    frame.style.height = `${Math.ceil(outH / k)}px`;
    frame.style.transform = `scale(${k})`;
    frame.style.pointerEvents = scroll ? 'auto' : 'none';
  }

  function openBig() {
    if (byId(BIG_ID)) return;
    const wrap = document.createElement('div');
    wrap.id = BIG_ID;
    wrap.className = 'cdm-big-wrap';
    wrap.innerHTML = `
      <div class="cdm-big-panel mds-big-panel" role="dialog" aria-label="Big preview">
        <div class="cdm-big-head">
          <div class="cdm-big-title" style="flex:1"><b><i class="fa fa-eye"></i> ${esc(VIEWS.find(v => v[0] === C.view)[1])}</b><small>${esc(target().name)}</small></div>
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
    const btn = byId('mds-save');
    if (!btn) return;
    const dirty = isDirty();
    const foot = byId('mds-foot-note');
    foot.classList.toggle('dirty', dirty);
    foot.innerHTML = dirty
      ? '<i class="fa fa-circle"></i> Unsaved changes <span class="mds-key"><kbd>Ctrl</kbd>+<kbd>S</kbd> to save</span>'
      : target().saved ? '<i class="fa fa-circle-check"></i> All changes saved' : '';
    // A menu opened for the first time can be saved as it is
    const ready = dirty || !target().saved;
    const [st, html] = C.saving ? ['saving', '<span class="bp-save-spin"></span> Saving...']
      : ready ? ['ready', '<i class="fa fa-check"></i> Save changes']
        : C.flash ? ['saved', '<i class="fa fa-circle-check"></i> Saved']
          : ['idle', '<i class="fa fa-check"></i> Saved'];
    btn.className = `po-btn-primary bp-save-btn is-${st}`;
    btn.innerHTML = html;
    btn.disabled = st !== 'ready';
    byId('mds-title-sub').innerHTML = subTitle();
  }

  function showError(msg) {
    const a = byId('mds-alert');
    if (!a) { toast(msg, 'error'); return; }
    a.textContent = msg;
    a.style.display = '';
    byId('mds-content').scrollTop = 0;
  }

  async function save() {
    if (C.saving) return false;
    if (!isDirty() && target().saved) return true;
    if (!slugOk()) {
      goTo('publish');
      showError('Use at least 3 small letters, numbers and single hyphens in the web address.');
      return false;
    }
    C.saving = true; // also stops a second save while the question is open
    if (target().saved && C.live.is_public && C.work.slug !== C.live.slug && !(await appConfirm({
      minimal: true, danger: true, title: 'Change the web address?',
      message: 'QR codes and links you already shared for this menu stop working. You will need to print them again.',
      confirmText: 'Change address', cancelText: 'Cancel',
    }))) {
      C.saving = false;
      return false;
    }
    clearTimeout(C.flashTimer);
    C.flash = false;
    markDirty();
    const sent = clone(C.work);
    const res = await API.rstMenuDesignerSave({
      ...sent, menu_id: C.menuId, timezone: Intl.DateTimeFormat().resolvedOptions().timeZone,
    }).catch(() => ({ status: 0 }));
    C.saving = false;
    if (res.status !== 200) {
      markDirty();
      if (res.body?.errors?.slug) goTo('publish');
      showError(res.status === 0 ? 'You are offline. Connect to the internet to save the menu design.' : firstError(res, 'Could not save the menu design.'));
      return false;
    }
    const after = clone(C.work);
    C.data = res.body.data;
    takeTarget(C.menuId);
    if (JSON.stringify(after) !== JSON.stringify(sent)) C.work = after; // changed while saving
    C.flash = true;
    C.flashTimer = setTimeout(() => { C.flash = false; markDirty(); }, 2200);
    if (isOpen()) renderSection();
    return true;
  }

  // ── Wiring ────────────────────────────────────────────────────────────────
  // Delegated: the ribbon can be redrawn (ribbon customise)
  document.addEventListener('click', e => {
    if (e.target.closest('#rb-rst-menu-designer')) open();
  });
  document.addEventListener('keydown', e => {
    if (!(e.ctrlKey || e.metaKey) || e.key.toLowerCase() !== 's' || !isOpen() || !C.work) return;
    if (win().querySelector('.bp-sheet-wrap')) return;
    e.preventDefault();
    save();
  });

  return { open, drawQr, tooLight };
})();
