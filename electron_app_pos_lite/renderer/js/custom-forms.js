/*
 * Custom Forms (account menu → Custom Forms). POS Lite port of the full desktop
 * app's Custom Form Manager (electron_app/renderer/js/custom-forms.js).
 *
 * A macOS-style window where the business keeps ready-made lists of details to
 * ask: installment application (customer, NIC, address, NIC copy, guarantors),
 * repair job intake, customer KYC...
 *  - My forms: the business's own forms, one default per purpose
 *  - Template library: built-in forms to start from
 *  - Editor: a field table (type, label, required, move, remove) grouped in
 *    sections. A section can repeat (e.g. 1 to 2 guarantors).
 *
 * In Lite the forms are used by installment products (Products → Installment tab
 * → Customer details → A saved form, js/installments.js).
 *
 * Server: GET / POST /custom-forms, PUT / DELETE /custom-forms/{id},
 * POST /custom-forms/{id}/duplicate (Modules/Pos, PosCustomFormApiController).
 * Online only: without internet the last list loaded on this PC is shown read-only.
 *
 * Loaded on demand by navbar.js (window.openCustomForms). Uses globals: API, t, zeebrooConfirm.
 * Styles: css/custom-forms.css.
 */
(function () {
  'use strict';

  if (window.CustomForms) return;

  const MODAL_ID = 'cfm-modal';
  const clone = (o) => JSON.parse(JSON.stringify(o));
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const tt = (s, p) => esc(t(s, p));
  const uid = (p) => p + Math.random().toString(36).slice(2, 10);
  let bizId = 'default';
  const cacheKey = () => `pos_lite_custom_forms_${bizId}`;
  const firstError = (res, fallback) => {
    const errors = res?.body?.errors;
    const first = errors ? Object.values(errors)[0] : null;
    return t((Array.isArray(first) ? first[0] : first) || res?.body?.message || fallback);
  };

  // Field types offered in the table. Older types (tick boxes, signature, heading) stay
  // selectable on fields that already use them so nothing is lost.
  const TYPES = [
    ['text', 'Text'], ['textarea', 'Long text'], ['select', 'Dropdown'], ['radio', 'Choice buttons'],
    ['number', 'Number'], ['amount', 'Amount'], ['date', 'Date'], ['yesno', 'Yes / No'],
    ['phone', 'Phone'], ['email', 'Email'], ['nic', 'NIC number'], ['id_copy', 'NIC copy (front + back)'], ['file', 'File / photo'],
  ];
  const OLD_TYPES = { checkbox: 'Tick boxes', signature: 'Signature', heading: 'Heading' };
  const OPTION_TYPES = ['select', 'radio', 'checkbox'];
  const TYPE_LABEL = Object.fromEntries([...TYPES, ...Object.entries(OLD_TYPES)]);

  const PURPOSE_ICON = {
    installment: 'fa-hand-holding-dollar', job: 'fa-screwdriver-wrench', service: 'fa-calendar-check',
    customer: 'fa-user', general: 'fa-file-lines',
  };
  const PURPOSE_HINT = {
    installment: 'Installment products use the default installment form',
    job: 'Used by job types in the Zeebroo desktop app',
    service: 'For service bookings in the Zeebroo desktop app',
    customer: 'Used when you register a customer',
    general: 'Any other form',
  };

  const newField = (type = 'text', over = {}) => {
    const f = { id: uid('f'), key: null, type, label: '', placeholder: null, help: null, required: false, width: 'half' };
    if (OPTION_TYPES.includes(type)) f.options = [];
    if (type === 'file') { f.accept = 'any'; f.multiple = false; }
    if (type === 'nic') f.nic_check = true;
    return Object.assign(f, over);
  };
  const newSection = (title, fields = [], over = {}) => ({
    id: uid('s'), title, description: null, repeat: false, min: 1, max: 1, add_label: null, fields, ...over,
  });
  const guarantorSection = () => newSection(t('Guarantor'), [
    newField('text', { label: t('Full name'), required: true }),
    newField('nic', { label: t('NIC number'), required: true }),
    newField('phone', { label: t('Mobile number'), required: true }),
    newField('textarea', { label: t('Address'), required: true }),
    newField('text', { label: t('Relationship to customer') }),
    newField('id_copy', { label: t('NIC copy'), required: true }),
  ], { repeat: true, min: 1, max: 2, add_label: t('Add another guarantor') });

  // ── State ─────────────────────────────────────────────────────────────────
  const F = {
    data: null,          // { forms, presets, purposes, business, can_edit, limits }
    offline: false,
    view: 'forms',       // forms | templates | guide | edit
    filter: 'all',
    tplFilter: 'all',
    search: '',
    editId: null,
    work: null,          // working copy of the form being edited
    saved: '',
    saving: false,
    flash: false,
    flashTimer: null,
    busy: false,
    focusField: null,    // field id to focus after the next render
    onClose: null,       // callback from the opener (installments.js reloads its form list)
    changed: false,      // something was saved while the window was open
    returnFocusTo: null,
  };

  const forms = () => F.data?.forms || [];
  const presets = () => F.data?.presets || [];
  const purposes = () => F.data?.purposes || [];
  const purposeLabel = (k) => t(purposes().find((p) => p.key === k)?.label || 'General');
  const canEdit = () => !!F.data && F.data.can_edit !== false && !F.offline;
  const plural = (n, one, many) => t(n === 1 ? one : many, { n });
  const nFields = (n) => plural(n, '{n} field', '{n} fields');
  const nForms = (n) => plural(n, '{n} form', '{n} forms');
  const nSections = (n) => plural(n, '{n} section', '{n} sections');

  // ── Toast ─────────────────────────────────────────────────────────────────
  function toast(msg, type = '') {
    document.querySelector('.cfm-toast')?.remove();
    const el = document.createElement('div');
    el.className = `cfm-toast ${type}`;
    el.textContent = msg;
    document.body.appendChild(el);
    setTimeout(() => el.remove(), 3600);
  }

  // ── Data ──────────────────────────────────────────────────────────────────
  async function load() {
    const res = await API.customForms().catch(() => ({ status: 0 }));
    if (res?.status === 200 && res.body?.data) {
      F.data = res.body.data;
      F.offline = false;
      try { localStorage.setItem(cacheKey(), JSON.stringify(F.data)); } catch (_) { /* storage full */ }
      return true;
    }
    if (!F.data) {
      try { F.data = JSON.parse(localStorage.getItem(cacheKey()) || 'null'); } catch (_) { F.data = null; }
    }
    F.offline = true;
    return !!F.data;
  }

  const pickWork = (f) => ({
    name: f.name || '',
    description: f.description || null,
    purpose: f.purpose || 'general',
    is_active: f.is_active !== false,
    is_default: !!f.is_default,
    settings: clone(f.settings || {}),
    sections: clone(f.sections || []),
  });
  function applyForm(f) {
    F.editId = f.id;
    F.work = pickWork(f);
    F.saved = JSON.stringify(F.work);
  }
  const isDirty = () => F.view === 'edit' && !!F.work && JSON.stringify(F.work) !== F.saved;

  // ── Window ────────────────────────────────────────────────────────────────
  function overlay() {
    let el = document.getElementById(MODAL_ID);
    if (!el) {
      el = document.createElement('div');
      el.id = MODAL_ID;
      el.className = 'mac-overlay cfm-overlay';
      el.style.display = 'none';
      el.setAttribute('role', 'dialog');
      el.setAttribute('aria-modal', 'true');
      el.addEventListener('mousedown', (e) => { if (e.target === el) requestClose(); });
      document.body.appendChild(el);
    }
    return el;
  }
  const win = () => document.querySelector(`#${MODAL_ID} .mac-window`);
  const isOpen = () => {
    const el = document.getElementById(MODAL_ID);
    return !!el && el.style.display === 'flex' && !el.classList.contains('mac-out');
  };

  async function open(opts = {}) {
    if (typeof opts.onClose === 'function') F.onClose = opts.onClose;
    if (isOpen()) return;
    F.changed = false;
    F.returnFocusTo = document.activeElement;
    try {
      const cfg = await window.electronAPI.getConfig();
      if (cfg?.business_id) bizId = cfg.business_id;
    } catch (_) { /* keep default key */ }
    const el = overlay();
    el.innerHTML = `<div class="mac-window cfm-window">${titlebar()}
      <div class="cfm-loading"><i class="fa-solid fa-spinner fa-spin"></i><span>${tt('Loading your forms...')}</span></div></div>`;
    el.querySelector('[data-mac-close]').addEventListener('click', requestClose);
    el.classList.remove('mac-out');
    el.style.display = 'flex';
    el.classList.remove('mac-in');
    void el.offsetWidth;
    el.classList.add('mac-in');
    const ok = await load();
    if (!isOpen()) return;
    if (!ok) {
      const w = win();
      if (!w) return;
      w.innerHTML = `${titlebar()}
        <div class="cfm-loading cfm-load-error"><i class="fa-solid fa-wifi"></i>
          <span>${tt('Could not load your forms. Check your internet connection.')}</span>
          <button type="button" class="cfm-btn primary" id="cfm-retry"><i class="fa-solid fa-rotate"></i> ${tt('Try again')}</button></div>`;
      w.querySelector('[data-mac-close]').addEventListener('click', requestClose);
      w.querySelector('#cfm-retry').addEventListener('click', async () => {
        w.querySelector('#cfm-retry').innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> ${tt('Try again')}`;
        if (await load()) renderShell();
        else w.querySelector('#cfm-retry').innerHTML = `<i class="fa-solid fa-rotate"></i> ${tt('Try again')}`;
      });
      return;
    }
    if (F.view === 'edit') {
      const f = forms().find((x) => x.id === F.editId);
      if (f) applyForm(f); else F.view = 'forms';
    }
    renderShell();
  }

  function closeWindow() {
    const el = document.getElementById(MODAL_ID);
    if (!el || el.style.display === 'none') return;
    clearTimeout(F.flashTimer);
    F.flash = false;
    el.classList.remove('mac-in');
    el.classList.add('mac-out');
    setTimeout(() => {
      if (!el.classList.contains('mac-out')) return;
      el.classList.remove('mac-out');
      el.style.display = 'none';
      el.innerHTML = '';
    }, 190);
    const cb = F.onClose;
    F.onClose = null;
    if (cb) { try { cb({ changed: F.changed, forms: clone(forms()) }); } catch (_) { /* opener gone */ } }
    F.returnFocusTo?.focus?.();
  }

  let closing = false;
  async function requestClose() {
    if (F.saving || closing) return;
    closing = true;
    try {
      if (!(await confirmLeave())) return;
      if (F.view === 'edit') F.view = 'forms';
      closeWindow();
    } finally {
      closing = false;
    }
  }

  // Resolves true when it is fine to leave the form being edited
  async function confirmLeave() {
    if (!isDirty()) return true;
    const choice = await askUnsaved();
    if (choice === 'cancel') return false;
    if (choice === 'save') return save();
    F.work = JSON.parse(F.saved);
    return true;
  }

  function sheet(html, cls = '') {
    const w = win();
    if (!w) return null;
    w.querySelector('.cfm-sheet-wrap')?.remove();
    const wrap = document.createElement('div');
    wrap.className = 'cfm-sheet-wrap';
    wrap.innerHTML = `<div class="cfm-sheet ${cls}" role="dialog" aria-modal="true">${html}</div>`;
    w.appendChild(wrap);
    return wrap;
  }

  function askUnsaved() {
    return new Promise((resolve) => {
      const wrap = sheet(`
        <span class="cfm-sheet-icon"><i class="fa-solid fa-floppy-disk"></i></span>
        <h4>${tt('Save your changes?')}</h4>
        <p>${tt('You changed "{name}" and have not saved it yet.', { name: F.work?.name || t('this form') })}</p>
        <div class="cfm-sheet-btns">
          <button type="button" class="cfm-btn danger-ghost" data-choice="discard">${tt('Discard changes')}</button>
          <button type="button" class="cfm-btn" data-choice="cancel">${tt('Keep editing')}</button>
          <button type="button" class="cfm-btn primary" data-choice="save">${tt('Save')}</button>
        </div>`);
      if (!wrap) { resolve('discard'); return; }
      const done = (choice) => {
        document.removeEventListener('keydown', onKey, true);
        wrap.remove();
        resolve(choice);
      };
      const onKey = (e) => {
        if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); done('cancel'); }
        else if (e.key === 'Enter') { e.preventDefault(); e.stopPropagation(); done('save'); }
      };
      wrap.addEventListener('mousedown', (e) => { if (e.target === wrap) done('cancel'); });
      wrap.querySelectorAll('[data-choice]').forEach((b) => b.addEventListener('click', () => done(b.dataset.choice)));
      document.addEventListener('keydown', onKey, true);
      setTimeout(() => wrap.querySelector('[data-choice="save"]')?.focus(), 30);
    });
  }

  function titleSub() {
    if (F.offline && F.data) return `<span class="cfm-live-pill off"><i class="fa-solid fa-wifi"></i> ${tt('Offline')}</span> ${tt('showing the last saved copy')}`;
    if (F.data) return `<span class="cfm-live-pill"><i class="fa-solid fa-circle"></i> ${esc(nForms(forms().length))}</span> ${tt('details to ask for installments and customers')}`;
    return tt('Ready-made lists of details to ask');
  }

  function titlebar() {
    return `
      <div class="mac-titlebar">
        <div class="mac-title">
          <span class="mac-title-icon"><i class="fa-solid fa-file-pen"></i></span>
          <div class="mac-title-text">
            <div class="mac-title-main">${tt('Custom Forms')}</div>
            <div class="mac-title-sub" id="cfm-title-sub">${titleSub()}</div>
          </div>
        </div>
        <div class="mac-win-btns">
          <button type="button" class="mac-btn" id="cfm-refresh-btn" title="${tt('Reload')}"><i class="fa-solid fa-rotate"></i></button>
          <button type="button" class="mac-btn" data-mac-close title="${tt('Close (Esc)')}"><i class="fa-solid fa-xmark"></i></button>
        </div>
      </div>`;
  }

  function renderShell() {
    const w = win();
    if (!w) return;
    w.innerHTML = `${titlebar()}
      <div class="cfm-split">
        <aside class="cfm-side" id="cfm-side"></aside>
        <div class="mac-scroll cfm-content" id="cfm-content"></div>
      </div>
      <div class="mac-footer">
        <span class="cfm-foot-note" id="cfm-foot-note"></span>
        <button type="button" class="cfm-btn" data-cfm-cancel>${tt('Close')}</button>
        <button type="button" class="cfm-btn primary cfm-save-btn" id="cfm-save" title="${tt('Save (Ctrl+S)')}"><i class="fa-solid fa-check"></i> ${tt('Save form')}</button>
      </div>`;
    w.querySelectorAll('[data-mac-close], [data-cfm-cancel]').forEach((b) => b.addEventListener('click', requestClose));
    w.querySelector('#cfm-save').addEventListener('click', save);
    w.querySelector('#cfm-refresh-btn').addEventListener('click', refresh);
    render();
  }

  async function refresh() {
    if (!(await confirmLeave())) return;
    document.getElementById('cfm-refresh-btn')?.querySelector('i')?.classList.add('fa-spin');
    await load();
    if (F.view === 'edit') {
      const f = forms().find((x) => x.id === F.editId);
      if (f) applyForm(f); else F.view = 'forms';
    }
    renderShell();
  }

  function render() {
    renderSide();
    renderContent();
    const sub = document.getElementById('cfm-title-sub');
    if (sub) sub.innerHTML = titleSub();
    markDirty();
  }

  // ── Sidebar ───────────────────────────────────────────────────────────────
  function renderSide() {
    const side = document.getElementById('cfm-side');
    if (!side) return;
    const scroll = side.scrollTop;
    const navBtn = (attr, icon, title, sub, active, extra = '') => `
      <button type="button" class="cfm-nav${active ? ' active' : ''}" ${attr}>
        <i class="fa-solid ${icon}"></i>
        <span class="cfm-nav-text">${title}<small>${sub}</small></span>${extra}
      </button>`;
    // Which form each purpose uses by default - click a set one to open it
    const defRows = purposes().filter((p) => p.key !== 'general').map((p) => {
      const def = forms().find((f) => f.purpose === p.key && f.is_default);
      return `<button type="button" class="cfm-def-row${def ? '' : ' unset'}" ${def ? `data-form="${def.id}"` : 'disabled'}
          title="${def ? tt('Open this form') : tt('No default form - use the star on a form to set one')}">
        <i class="fa-solid ${PURPOSE_ICON[p.key] || 'fa-file-lines'}"></i>
        <span class="cfm-def-purpose">${tt(p.label)}</span>
        <span class="cfm-def-name">${def ? esc(def.name) : tt('Not set')}</span>
      </button>`;
    }).join('');
    side.innerHTML = `
      <div class="cfm-def-card">
        <div class="cfm-def-head"><i class="fa-solid fa-star"></i> ${tt('Default forms')}
          ${F.offline ? `<span class="cfm-def-off"><i class="fa-solid fa-wifi"></i> ${tt('Offline')}</span>` : ''}</div>
        ${defRows || `<div class="cfm-def-empty">${tt('No defaults yet')}</div>`}
      </div>
      <div class="cfm-side-title">${tt('Library')}</div>
      <div class="cfm-nav-group">
        ${navBtn('data-nav="forms"', 'fa-folder-open', tt('My forms'), tt('Forms your team uses'), F.view === 'forms', `<span class="cfm-nav-count">${forms().length}</span>`)}
        ${navBtn('data-nav="templates"', 'fa-wand-magic-sparkles', tt('Template library'), tt('Installment, job, KYC and more'), F.view === 'templates', `<span class="cfm-nav-count">${presets().length}</span>`)}
        ${navBtn('data-nav="guide"', 'fa-book-open', tt('How it works'), tt('Short guide to forms'), F.view === 'guide')}
      </div>
      ${canEdit() ? `<button type="button" class="cfm-side-new" data-act="new"><i class="fa-solid fa-plus"></i> ${tt('New blank form')}</button>` : ''}
      ${forms().length ? `<div class="cfm-side-title">${tt('Forms')}</div>
      <div class="cfm-nav-group">
        ${forms().map((f) => {
          const editing = F.view === 'edit' && f.id === F.editId;
          return navBtn(`data-form="${f.id}"`, PURPOSE_ICON[f.purpose] || 'fa-file-lines',
            `<span class="cfm-side-name">${esc(editing ? (F.work.name || t('Untitled form')) : f.name)}</span>`,
            `${esc(purposeLabel(f.purpose))} - ${esc(nFields(f.field_count))}`,
            editing,
            f.is_default ? `<i class="fa-solid fa-star cfm-side-star" title="${tt('Default form')}"></i>` : (!f.is_active ? `<span class="cfm-side-off">${tt('Off')}</span>` : ''));
        }).join('')}
      </div>` : ''}`;
    side.scrollTop = scroll;
    side.querySelectorAll('[data-nav]').forEach((b) => b.addEventListener('click', () => go(b.dataset.nav)));
    side.querySelectorAll('[data-form]').forEach((b) => b.addEventListener('click', () => editForm(+b.dataset.form)));
    side.querySelector('[data-act="new"]')?.addEventListener('click', () => createForm());
  }

  async function go(view) {
    if (F.view === view) return;
    if (!(await confirmLeave())) return;
    F.view = view;
    render();
    const c = document.getElementById('cfm-content');
    if (c) c.scrollTop = 0;
  }

  async function editForm(id) {
    if (F.view === 'edit' && F.editId === id) return;
    if (!(await confirmLeave())) return;
    const f = forms().find((x) => x.id === id);
    if (!f) return;
    applyForm(f);
    F.view = 'edit';
    render();
    const c = document.getElementById('cfm-content');
    if (c) c.scrollTop = 0;
  }

  // ── Content ───────────────────────────────────────────────────────────────
  function renderContent() {
    const content = document.getElementById('cfm-content');
    if (!content) return;
    if (F.filter !== 'all' && !forms().some((f) => f.purpose === F.filter)) F.filter = 'all';
    const scroll = content.scrollTop;
    const body = F.view === 'edit' ? viewEditor() : F.view === 'templates' ? viewTemplates() : F.view === 'guide' ? viewGuide() : viewForms();
    // A fresh wrapper each time, so the delegated listeners are never added twice
    content.innerHTML = `<div class="cfm-view"><div class="cfm-alert" id="cfm-alert" style="display:none"></div>${body}</div>`;
    const view = content.firstElementChild;
    if (F.view === 'edit') {
      bindEditor(view);
      content.scrollTop = scroll;
      if (F.focusField) {
        const input = view.querySelector(`.cfm-field[data-fid="${F.focusField}"] .cfm-f-label`);
        F.focusField = null;
        input?.focus();
      }
    } else {
      bindList(view);
    }
  }

  function secHead(icon, title, sub, extra = '') {
    return `
      <div class="cfm-sec-head">
        <span class="cfm-sec-icon"><i class="fa-solid ${icon}"></i></span>
        <div class="cfm-sec-text"><h4>${title}</h4><p>${sub}</p></div>
        ${extra}
      </div>`;
  }

  const offlineNote = () => (F.offline
    ? `<div class="cfm-note"><i class="fa-solid fa-wifi"></i><span>${tt('You are offline. This is the last saved copy of your forms. Connect to the internet to create or change forms.')}</span></div>`
    : (!canEdit() ? `<div class="cfm-note"><i class="fa-solid fa-lock"></i><span>${tt('You can view these forms. Ask the owner for the Manage custom forms permission to change them.')}</span></div>` : ''));

  function chips(list, current, attr) {
    return `<div class="cfm-chips">
      ${[['all', 'All', list.length], ...purposes().map((p) => [p.key, p.label, list.filter((x) => x.purpose === p.key).length])]
        .filter(([k, , n]) => k === 'all' || n > 0)
        .map(([k, l, n]) => `<button type="button" class="cfm-chip${current === k ? ' on' : ''}" ${attr}="${k}">${tt(l)} <small>${n}</small></button>`).join('')}
    </div>`;
  }

  // The field names of a form as small chips: every section and its fields
  function fieldChips(sections) {
    const html = (sections || []).map((s) => {
      const fs = (s.fields || []).filter((f) => f.type !== 'heading');
      if (!fs.length) return '';
      return `<div class="cfm-fsec"><b>${esc(s.title)}${s.repeat ? ` <span class="cfm-rep">x${s.min === s.max ? s.max : `${s.min}-${s.max}`}</span>` : ''}</b>
        <span>${fs.map((f) => `<span class="cfm-fchip${f.required ? ' req' : ''}">${esc(f.label)}</span>`).join('')}</span></div>`;
    }).join('');
    return `<div class="cfm-fields">${html || `<small class="cfm-more">${tt('No fields yet')}</small>`}</div>`;
  }

  function viewForms() {
    const head = secHead('fa-folder-open', tt('My forms'),
      tt('Ready-made lists of details to ask. Use them in installment products and customer records.'),
      canEdit() ? `<span class="cfm-head-btns">
        <button type="button" class="cfm-btn" data-act="templates"><i class="fa-solid fa-wand-magic-sparkles"></i> ${tt('From a template')}</button>
        <button type="button" class="cfm-btn primary" data-act="new"><i class="fa-solid fa-plus"></i> ${tt('New form')}</button></span>` : '');
    if (!forms().length) {
      return `<section class="cfm-sec">${head}${offlineNote()}
        <div class="cfm-empty">
          <span class="cfm-empty-ic"><i class="fa-solid fa-file-circle-plus"></i></span>
          <h4>${tt('No forms yet')}</h4>
          <p>${tt('Start from a template like the installment application (customer, NIC, address, NIC copy and guarantors). You can change every field.')}</p>
          ${canEdit() ? `<div class="cfm-empty-btns">
            <button type="button" class="cfm-btn" data-act="new"><i class="fa-solid fa-plus"></i> ${tt('New form')}</button>
            <button type="button" class="cfm-btn primary" data-act="templates"><i class="fa-solid fa-wand-magic-sparkles"></i> ${tt('Browse templates')}</button></div>` : ''}
        </div></section>`;
    }
    return `<section class="cfm-sec">${head}${offlineNote()}
      <div class="cfm-toolbar">
        ${chips(forms(), F.filter, 'data-filter')}
        <label class="cfm-search"><i class="fa-solid fa-magnifying-glass"></i><input type="search" id="cfm-search" placeholder="${tt('Search forms')}" value="${esc(F.search)}"></label>
      </div>
      <div class="cfm-grid" id="cfm-grid">${formCards()}</div>
    </section>`;
  }

  // Numbered outline of a form: section name, "x1-2" when it repeats, field count
  function sectionSteps(sections) {
    const secs = (sections || [])
      .map((s) => ({ s, n: (s.fields || []).filter((f) => f.type !== 'heading').length }))
      .filter((x) => x.n);
    if (!secs.length) return `<div class="cfm-tpl-steps cfm-steps-empty"><i class="fa-solid fa-list-check"></i> ${tt('No fields yet')}</div>`;
    return `<ol class="cfm-tpl-steps">
      ${secs.map(({ s, n }, i) => `
        <li><span class="cfm-num">${i + 1}</span><span class="cfm-tpl-sec">${esc(s.title || t('Section'))}${s.repeat ? ` <span class="cfm-rep">x${s.min === s.max ? s.max : `${s.min}-${s.max}`}</span>` : ''}</span><small>${esc(nFields(n))}</small></li>`).join('')}
    </ol>`;
  }

  function formCards() {
    const q = F.search.trim().toLowerCase();
    const list = forms().filter((f) => (F.filter === 'all' || f.purpose === F.filter)
      && (!q || `${f.name} ${f.description || ''}`.toLowerCase().includes(q)));
    if (!list.length) return `<div class="cfm-none"><i class="fa-solid fa-magnifying-glass"></i> ${tt('No forms match.')}</div>`;
    const edit = canEdit();
    return list.map((f) => `
      <div class="cfm-card cfm-mine${f.is_active ? '' : ' is-off'}" data-open="${f.id}">
        <div class="cfm-card-top">
          <span class="cfm-card-ic"><i class="fa-solid ${PURPOSE_ICON[f.purpose] || 'fa-file-lines'}"></i></span>
          <div class="cfm-card-title">
            <b class="cfm-card-name">${esc(f.name)}</b>
            <div class="cfm-card-meta"><span class="cfm-pill">${esc(purposeLabel(f.purpose))}</span><span>${esc(nFields(f.field_count))}</span></div>
          </div>
          <span class="cfm-card-badges">
            ${f.is_default ? `<span class="cfm-badge added" title="${tt('Offered first for this purpose')}"><i class="fa-solid fa-star"></i> ${tt('Default')}</span>` : ''}
            ${f.is_active ? '' : `<span class="cfm-badge off" title="${tt('Kept but not offered')}">${tt('Off')}</span>`}
          </span>
        </div>
        <small class="cfm-card-desc">${esc(f.description || t(PURPOSE_HINT[f.purpose] || ''))}</small>
        ${sectionSteps(f.sections)}
        <div class="cfm-card-acts">
          <button type="button" class="cfm-act-main" data-card="edit" data-id="${f.id}"><i class="fa-solid ${edit ? 'fa-pen' : 'fa-eye'}"></i> ${edit ? tt('Edit fields') : tt('Open')}</button>
          ${edit ? `
          <button type="button" class="cfm-icon-act" data-card="dup" data-id="${f.id}" title="${tt('Make a copy')}"><i class="fa-solid fa-copy"></i></button>
          ${f.is_default || !f.is_active ? '' : `<button type="button" class="cfm-icon-act" data-card="default" data-id="${f.id}" title="${tt('Make this the default {purpose} form', { purpose: purposeLabel(f.purpose).toLowerCase() })}"><i class="fa-solid fa-star"></i></button>`}
          <button type="button" class="cfm-icon-act danger" data-card="delete" data-id="${f.id}" title="${tt('Delete')}"><i class="fa-solid fa-trash"></i></button>` : ''}
        </div>
      </div>`).join('');
  }

  // Full field list of a template in a sheet over the window
  function previewTemplate(key) {
    const p = presets().find((x) => x.key === key);
    if (!p) return;
    const wrap = sheet(`
      <div class="cfm-card-top">
        <span class="cfm-card-ic"><i class="fa-solid ${esc(p.icon || 'fa-file-lines')}"></i></span>
        <div class="cfm-card-title">
          <b class="cfm-card-name">${esc(p.name)}</b>
          <div class="cfm-card-meta"><span class="cfm-pill">${esc(purposeLabel(p.purpose))}</span><span>${esc(nFields(p.field_count))}</span></div>
        </div>
        <button type="button" class="mac-btn" data-peek="close" title="${tt('Close (Esc)')}"><i class="fa-solid fa-xmark"></i></button>
      </div>
      <small class="cfm-card-desc">${esc(p.description)}</small>
      <div class="cfm-peek-body">${fieldChips(p.sections)}</div>
      <small class="cfm-peek-note"><i class="fa-solid fa-circle-info"></i> ${tt('Fields marked * must be filled in. You can change, add or remove any field after you use the template.')}</small>
      <div class="cfm-sheet-btns">
        <button type="button" class="cfm-btn" data-peek="close">${tt('Close')}</button>
        ${canEdit() ? `<button type="button" class="cfm-btn primary" data-peek="use"><i class="fa-solid fa-plus"></i> ${tt('Use template')}</button>` : ''}
      </div>`, 'cfm-peek');
    if (!wrap) return;
    const done = () => { document.removeEventListener('keydown', onKey, true); wrap.remove(); };
    const onKey = (e) => { if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); done(); } };
    wrap.addEventListener('mousedown', (e) => { if (e.target === wrap) done(); });
    wrap.addEventListener('click', (e) => {
      const a = e.target.closest('[data-peek]')?.dataset.peek;
      if (a === 'close') done();
      if (a === 'use') { done(); createForm({ preset: p.key }); }
    });
    document.addEventListener('keydown', onKey, true);
  }

  function viewTemplates() {
    const list = presets().filter((p) => F.tplFilter === 'all' || p.purpose === F.tplFilter);
    return `<section class="cfm-sec">
      ${secHead('fa-wand-magic-sparkles', tt('Template library'), tt('Ready forms for installments, job orders and customers. Use one, then change any field.'))}
      ${offlineNote()}
      ${chips(presets(), F.tplFilter, 'data-tfilter')}
      <div class="cfm-grid">
        ${list.map((p) => {
          const added = forms().some((f) => (f.name || '').trim().toLowerCase() === (p.name || '').trim().toLowerCase());
          return `
          <div class="cfm-card cfm-tpl">
            <div class="cfm-card-top">
              <span class="cfm-card-ic"><i class="fa-solid ${esc(p.icon || 'fa-file-lines')}"></i></span>
              <div class="cfm-card-title">
                <b class="cfm-card-name">${esc(p.name)}</b>
                <div class="cfm-card-meta"><span class="cfm-pill">${esc(purposeLabel(p.purpose))}</span><span>${esc(nFields(p.field_count))}</span></div>
              </div>
              ${added ? `<span class="cfm-badge added"><i class="fa-solid fa-check"></i> ${tt('Added')}</span>` : ''}
            </div>
            <small class="cfm-card-desc">${esc(p.description)}</small>
            ${sectionSteps(p.sections)}
            <div class="cfm-card-acts">
              <button type="button" class="cfm-tpl-peek" data-tpl-peek="${esc(p.key)}"><i class="fa-solid fa-eye"></i> ${tt('Preview fields')}</button>
              ${canEdit() ? `<button type="button" class="cfm-act-main cfm-tpl-use" data-tpl-use="${esc(p.key)}"><i class="fa-solid fa-plus"></i> ${tt('Use template')}</button>` : ''}
            </div>
          </div>`;
        }).join('')}
      </div>
    </section>`;
  }

  // ── How it works: a short user guide inside the window ──────────────────
  const TYPE_HELP = {
    text: 'One line of text, like a name or a workplace.',
    textarea: 'Several lines, like an address or a fault description.',
    select: 'Pick one option from a list you write.',
    radio: 'Pick one option, shown as buttons.',
    number: 'Whole or decimal numbers, like a quantity.',
    amount: 'Money, like monthly income or estimated cost.',
    date: 'A date picker, like date of birth.',
    yesno: 'A simple Yes or No, like "Under warranty".',
    phone: 'A phone number.',
    email: 'An email address.',
    nic: 'A Sri Lankan NIC number. The format is checked.',
    id_copy: 'Photos of the front and the back of the NIC.',
    file: 'Any photo or file, like proof of address.',
  };

  function viewGuide() {
    const card = (icon, title, body) => `
      <div class="cfg-card"><span class="cfm-card-ic"><i class="fa-solid ${icon}"></i></span>
        <div><b>${tt(title)}</b><p>${tt(body)}</p></div></div>`;
    const step = (n, title, body, btn = '') => `
      <li class="cfg-step"><span class="cfm-num">${n}</span><div><b>${tt(title)}</b><p>${tt(body)}</p>${btn}</div></li>`;
    const guide = (icon, title, steps) => `
      <div class="cfg-guide">
        <div class="cfg-guide-head"><span class="cfm-card-ic"><i class="fa-solid ${icon}"></i></span><b>${tt(title)}</b></div>
        <ol>${steps.map((s) => `<li>${tt(s)}</li>`).join('')}</ol>
      </div>`;
    return `
      <section class="cfm-sec">
        ${secHead('fa-book-open', tt('How Custom Forms work'), tt('A form is a list of details your staff ask a customer. Make it once here, then use it everywhere.'))}
        <p class="cfg-lead">${tt('Instead of typing the same questions again for every installment sale, you build a form (for example Installment application: customer details, NIC copy, income and guarantors) and pick it where you need it.')}</p>
        <ol class="cfg-steps">
          ${step(1, 'Start from a template or a blank form', 'Templates already have the usual fields for installments, repairs, bookings and customer KYC.',
            `<button type="button" class="cfm-guide-link" data-gnav="templates"><i class="fa-solid fa-wand-magic-sparkles"></i> ${tt('Open template library')}</button>`)}
          ${step(2, 'Change the fields to suit your shop', 'Rename, add, remove or reorder fields. Turn on Required for details that must be filled in.')}
          ${step(3, 'Save, then pick it where you need it', 'Choose the form in an installment product. Mark one form as Default so it is chosen first.',
            `<button type="button" class="cfm-guide-link" data-gnav="forms"><i class="fa-solid fa-folder-open"></i> ${tt('Go to My forms')}</button>`)}
        </ol>
      </section>

      <section class="cfm-sec">
        ${secHead('fa-circle-question', tt('Why use Custom Forms'), tt('Ask the right questions every time, without extra work.'))}
        <div class="cfg-grid">
          ${card('fa-clock', 'Save time', 'Build the questions once. Staff do not type the same list again for every sale.')}
          ${card('fa-list-check', 'Nothing is missed', 'Required fields must be filled in, so no NIC, phone number or guarantor is forgotten.')}
          ${card('fa-people-group', 'Same for every staff member', 'Every cashier asks the same questions in the same order.')}
          ${card('fa-shield-halved', 'Safer installments', 'Keep NIC copies, income and guarantor details with each installment sale, ready when you need to follow up.')}
        </div>
      </section>

      <section class="cfm-sec">
        ${secHead('fa-person-chalkboard', tt('Quick user guide'), tt('Follow these simple steps for the most common tasks.'))}
        <div class="cfg-guides">
          ${guide('fa-file-circle-plus', 'Make your first form', [
            'Click Template library on the left.',
            'Pick a template, for example Installment application, and click Use template.',
            'Remove fields you do not need and add your own.',
            'Click Save form.',
          ])}
          ${guide(PURPOSE_ICON.installment, 'Use a form in an installment sale', [
            'Open Products and edit the product.',
            'In Advanced, switch on Pay as Installment, then open the Installment tab.',
            'Under Customer details, choose A saved form and pick your form.',
            'Save the product. The form is asked when you sell it on installment.',
          ])}
          ${guide('fa-pen-to-square', 'Change a form later', [
            'Click My forms and open the form.',
            'Edit, add or remove fields.',
            'Press Ctrl+S or click Save form.',
            'Installment products use the new version at once.',
          ])}
        </div>
      </section>

      <section class="cfm-sec">
        ${secHead('fa-location-dot', tt('Where your forms are used'), tt('Each form has a "Used for" type. It decides where the form is offered first.'))}
        <div class="cfg-grid">
          ${card(PURPOSE_ICON.installment, 'Installment sales', 'Products - Installment tab - Customer details - A saved form. The default installment form is picked for you.')}
          ${card(PURPOSE_ICON.customer, 'Customer', 'Keep your customer registration (KYC) checklist here: personal details, NIC and photo.')}
          ${card(PURPOSE_ICON.job, 'Job / repair and service booking', 'Used by job types and services in the Zeebroo desktop app. The forms are shared, so you can make them here too.')}
        </div>
      </section>

      <section class="cfm-sec">
        ${secHead('fa-puzzle-piece', tt('Parts of a form'), tt('What each setting in the form editor does.'))}
        <div class="cfg-grid">
          ${card('fa-tag', 'Name and Used for', 'The name staff see when they pick a form. Used for sets where it is offered first.')}
          ${card('fa-star', 'Default', 'One form per type can be the default. It is chosen automatically, staff can still pick another.')}
          ${card('fa-toggle-on', 'Active', 'Switch a form off to hide it without deleting it. Off forms are kept and can be switched on again.')}
          ${card('fa-layer-group', 'Sections', 'Groups of fields with a title, like Customer or Guarantor. Use the arrows to change the order.')}
          ${card('fa-users', 'Filled more than once', 'A section that repeats, like 1 to 2 guarantors. Set the lowest and highest count and the add button text.')}
          ${card('fa-asterisk', 'Required', 'Required fields are marked with * and must be filled in. Rows left without a label are removed when you save.')}
        </div>
      </section>

      <section class="cfm-sec">
        ${secHead('fa-shapes', tt('Field types'), tt('Pick the type that matches the answer. The right type gives staff the right input.'))}
        <div class="cfg-types">
          ${TYPES.map(([k, l]) => `<div class="cfg-type"><b>${tt(l)}</b><span>${tt(TYPE_HELP[k] || '')}</span></div>`).join('')}
        </div>
      </section>

      <section class="cfm-sec">
        ${secHead('fa-lightbulb', tt('Good to know'), tt('Small things that save time.'))}
        <ul class="cfg-tips">
          <li><i class="fa-solid fa-copy"></i><span>${tt('Make a copy of a form to try changes without touching the one your team uses.')}</span></li>
          <li><i class="fa-solid fa-floppy-disk"></i><span>${tt('Press Ctrl+S to save while you edit. You are asked before unsaved changes are lost.')}</span></li>
          <li><i class="fa-solid fa-trash"></i><span>${tt('Installment products that used a deleted form ask you to pick another form.')}</span></li>
          <li><i class="fa-solid fa-wifi"></i><span>${tt('Offline, you can still see the last saved copy of your forms. Connect to the internet to create or change them.')}</span></li>
        </ul>
      </section>`;
  }

  function bindList(view) {
    view.querySelectorAll('[data-act="new"]').forEach((b) => b.addEventListener('click', () => createForm()));
    view.querySelectorAll('[data-act="templates"]').forEach((b) => b.addEventListener('click', () => go('templates')));
    view.querySelectorAll('[data-filter]').forEach((b) => b.addEventListener('click', () => { F.filter = b.dataset.filter; renderContent(); }));
    view.querySelectorAll('[data-tfilter]').forEach((b) => b.addEventListener('click', () => { F.tplFilter = b.dataset.tfilter; renderContent(); }));
    view.querySelector('#cfm-search')?.addEventListener('input', (e) => {
      F.search = e.target.value;
      document.getElementById('cfm-grid').innerHTML = formCards();
    });
    view.addEventListener('click', (e) => {
      const btn = e.target.closest('[data-card]');
      if (btn) { e.stopPropagation(); cardAction(btn.dataset.card, +btn.dataset.id); return; }
      const use = e.target.closest('[data-tpl-use]');
      if (use) { createForm({ preset: use.dataset.tplUse }, use); return; }
      const peek = e.target.closest('[data-tpl-peek]');
      if (peek) { previewTemplate(peek.dataset.tplPeek); return; }
      const gnav = e.target.closest('[data-gnav]');
      if (gnav) { go(gnav.dataset.gnav); return; }
      const card = e.target.closest('[data-open]');
      if (card) editForm(+card.dataset.open);
    });
  }

  async function cardAction(act, id) {
    const f = forms().find((x) => x.id === id);
    if (!f) return;
    if (act === 'edit') return editForm(id);
    if (F.busy) return;
    if (act === 'dup') {
      await mutate(() => API.customFormDuplicate(id), 'Could not copy the form.');
    } else if (act === 'default') {
      await mutate(() => API.customFormUpdate(id, { is_default: true }), 'Could not change the default form.');
    } else if (act === 'delete') {
      F.busy = true;
      const ok = await zeebrooConfirm(t('The form will be removed. Installment products that use it ask you to pick another form. This cannot be undone.'), {
        title: t('Delete "{name}"?', { name: f.name }), okText: t('Delete form'), tone: 'danger',
      });
      F.busy = false;
      if (ok) await mutate(() => API.customFormDelete(id), 'Could not delete the form.');
    }
  }

  // Runs a change on the server, then reloads the list
  async function mutate(call, fallback) {
    if (!canEdit()) { toast(t('Connect to the internet to change forms.'), 'error'); return null; }
    F.busy = true;
    const res = await call().catch(() => ({ status: 0 }));
    F.busy = false;
    if (res?.status >= 200 && res.status < 300) {
      F.changed = true;
      await load();
      if (isOpen()) render();
      return res.body?.data || true;
    }
    toast(!res?.status ? t('You are offline. Connect to the internet to change forms.') : firstError(res, fallback), 'error');
    return null;
  }

  async function createForm(body, btn) {
    if (F.busy || !(await confirmLeave())) return;
    const fresh = !body;
    const oldHtml = btn?.innerHTML;
    if (btn) { btn.disabled = true; btn.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> ${btn.textContent.trim()}`; }
    const data = await mutate(() => API.customFormCreate(body || {
      name: t('Untitled form'),
      purpose: F.filter !== 'all' ? F.filter : 'general',
      sections: [newSection(t('Details'), [newField('text', { label: t('Full name'), required: true })])],
    }), 'Could not create the form.');
    if (btn && btn.isConnected) { btn.disabled = false; btn.innerHTML = oldHtml; }
    if (!data?.id) return;
    applyForm(data);
    F.view = 'edit';
    render();
    document.getElementById('cfm-content').scrollTop = 0;
    if (fresh) setTimeout(() => { const n = document.querySelector('#cfm-content [data-b="name"]'); n?.focus(); n?.select(); }, 60);
    else toast(t('"{name}" added. Change any field, then save.', { name: data.name }));
  }

  // ── Editor: field tables grouped in sections ─────────────────────────────
  function viewEditor() {
    const w = F.work;
    const ro = canEdit() ? '' : ' disabled';
    const total = w.sections.reduce((n, s) => n + s.fields.length, 0);
    return `
      <div class="cfe-crumb">
        <button type="button" class="cfm-btn" data-act="back"><i class="fa-solid fa-chevron-left"></i> ${tt('My forms')}</button>
        <span>${tt('{fields} in {sections}', { fields: nFields(total), sections: nSections(w.sections.length) })}</span>
        <button type="button" class="cfm-guide-link" data-act="guide"><i class="fa-solid fa-book-open"></i> ${tt('How it works')}</button>
      </div>
      ${offlineNote()}
      ${canEdit() ? `<div class="cfe-steps">
        <span class="cfe-step"><span class="cfm-num">1</span>${tt('Name it and pick where it is used')}</span>
        <i class="fa-solid fa-chevron-right"></i>
        <span class="cfe-step"><span class="cfm-num">2</span>${tt('Add the details to ask, section by section')}</span>
        <i class="fa-solid fa-chevron-right"></i>
        <span class="cfe-step"><span class="cfm-num">3</span>${tt('Save with the button below or Ctrl+S')}</span>
      </div>` : ''}
      <section class="cfm-sec">
        ${secHead('fa-tag', tt('Basics'), tt('The form name and where it is used.'))}
        <div class="cfm-grid3">
          <div class="cfm-group">
            <label class="cfm-label">${tt('Name')} <span class="cfm-req">*</span></label>
            <input type="text" class="cfm-input" data-b="name" maxlength="120" placeholder="${tt('e.g. Installment application')}" value="${esc(w.name)}"${ro}>
            <small class="cfe-hint">${tt('Staff see this name when they pick a form.')}</small>
          </div>
          <div class="cfm-group">
            <label class="cfm-label">${tt('Description')}</label>
            <input type="text" class="cfm-input" data-b="description" maxlength="255" placeholder="${tt('Short note for staff')}" value="${esc(w.description || '')}"${ro}>
            <small class="cfe-hint">${tt('Optional. When to use this form.')}</small>
          </div>
          <div class="cfm-group">
            <label class="cfm-label">${tt('Used for')}</label>
            <select class="cfm-input" data-b="purpose"${ro}>${purposes().map((p) => `<option value="${p.key}"${p.key === w.purpose ? ' selected' : ''}>${tt(p.label)}</option>`).join('')}</select>
            <small class="cfe-hint">${tt(PURPOSE_HINT[w.purpose] || '')}</small>
          </div>
        </div>
        <label class="cfm-toggle-row">
          <span><b>${tt('Default {purpose} form', { purpose: purposeLabel(w.purpose).toLowerCase() })}</b><small>${tt('Chosen first for {purpose}. Staff can still pick another form.', { purpose: purposeLabel(w.purpose).toLowerCase() })}</small></span>
          <input type="checkbox" class="cfm-switch" data-b="is_default"${w.is_default ? ' checked' : ''}${ro}>
        </label>
        <label class="cfm-toggle-row">
          <span><b>${tt('Active')}</b><small>${tt('Switched off forms are kept but not offered.')}</small></span>
          <input type="checkbox" class="cfm-switch" data-b="is_active"${w.is_active ? ' checked' : ''}${ro}>
        </label>
      </section>
      ${w.sections.map((s, i) => sectionHtml(s, i)).join('')}
      ${canEdit() ? `<div class="cfe-add-row">
        <button type="button" data-act="add-section"><i class="fa-solid fa-plus"></i> ${tt('Add section')}</button>
        <button type="button" data-act="add-guarantor"><i class="fa-solid fa-user-shield"></i> ${tt('Add guarantor section')}</button>
      </div>` : ''}`;
  }

  function sectionHtml(s, si) {
    const edit = canEdit();
    const ro = edit ? '' : ' disabled';
    const last = F.work.sections.length - 1;
    const types = (f) => {
      const list = TYPES.some(([v]) => v === f.type) ? TYPES : [...TYPES, [f.type, OLD_TYPES[f.type] || f.type]];
      return list.map(([v, l]) => `<option value="${v}"${f.type === v ? ' selected' : ''}>${tt(l)}</option>`).join('');
    };
    const repeatSub = s.repeat ? ` - ${tt('filled {count} times', { count: s.min === s.max ? s.max : t('{min} to {max}', { min: s.min, max: s.max }) })}` : '';
    const rows = s.fields.length ? `
      <div class="cfm-ftable">
        <div class="cfm-fhead"><span>#</span><span>${tt('Type')}</span><span>${tt('Label')}</span><span class="c">${tt('Required')}</span><span></span></div>
        ${s.fields.map((f, i) => `
        <div class="cfm-field" data-fid="${esc(f.id)}">
          <div class="cfm-fline">
            <span class="cfm-fno">${i + 1}</span>
            <select class="cfm-input cfm-f-type"${ro}>${types(f)}</select>
            <input type="text" class="cfm-input cfm-f-label" maxlength="160" placeholder="${tt('Label, e.g. NIC number')}" value="${esc(f.label)}"${ro}>
            <span class="c"><input type="checkbox" class="cfm-switch cfm-f-req" title="${tt('Must be filled in')}"${f.required ? ' checked' : ''}${ro}></span>
            <div class="cfm-row-acts">${edit ? `
              <button type="button" class="cfm-icon-btn" data-fact="up" title="${tt('Move up')}"${i === 0 ? ' disabled' : ''}><i class="fa-solid fa-arrow-up"></i></button>
              <button type="button" class="cfm-icon-btn" data-fact="down" title="${tt('Move down')}"${i === s.fields.length - 1 ? ' disabled' : ''}><i class="fa-solid fa-arrow-down"></i></button>
              <button type="button" class="cfm-icon-btn danger" data-fact="del" title="${tt('Remove')}"><i class="fa-solid fa-trash"></i></button>` : ''}
            </div>
          </div>
          ${OPTION_TYPES.includes(f.type) ? `<input type="text" class="cfm-input cfm-f-options" placeholder="${tt('Options, comma separated (e.g. Parent, Spouse, Friend)')}" value="${esc((f.options || []).join(', '))}"${ro}>` : ''}
          ${f.type === 'id_copy' ? `<small class="cfm-type-note"><i class="fa-solid fa-id-card"></i> ${tt('Asks for a photo of the front and the back of the NIC.')}</small>` : ''}
        </div>`).join('')}
      </div>`
      : `<div class="cfm-fempty"><i class="fa-solid fa-list-check"></i><b>${tt('No fields yet')}</b><span>${tt('Add the details you want to ask in this section.')}</span></div>`;

    return `
      <section class="cfm-sec cfe-sec" data-sid="${esc(s.id)}">
        <div class="cfm-sec-head">
          <span class="cfm-sec-icon"><i class="fa-solid ${s.repeat ? 'fa-users' : 'fa-list-check'}"></i></span>
          <div class="cfm-sec-text">
            <input type="text" class="cfe-sec-title" data-s="title" maxlength="120" placeholder="${tt('Section title')}" value="${esc(s.title)}"${ro}>
            <p>${esc(nFields(s.fields.length))}${repeatSub}</p>
          </div>
          ${edit ? `<div class="cfm-row-acts">
            <button type="button" class="cfm-icon-btn" data-sact="up" title="${tt('Move section up')}"${si === 0 ? ' disabled' : ''}><i class="fa-solid fa-arrow-up"></i></button>
            <button type="button" class="cfm-icon-btn" data-sact="down" title="${tt('Move section down')}"${si === last ? ' disabled' : ''}><i class="fa-solid fa-arrow-down"></i></button>
            <button type="button" class="cfm-icon-btn danger" data-sact="del" title="${tt('Remove section')}"><i class="fa-solid fa-trash"></i></button>
          </div>
          <button type="button" class="cfm-btn" data-sact="add"><i class="fa-solid fa-plus"></i> ${tt('Add field')}</button>` : ''}
        </div>
        <label class="cfm-toggle-row">
          <span><b>${tt('Can be filled more than once')}</b><small>${tt('For guarantors, family members or more than one device.')}</small></span>
          <input type="checkbox" class="cfm-switch" data-s="repeat"${s.repeat ? ' checked' : ''}${ro}>
        </label>
        ${s.repeat ? `<div class="cfm-grid3 cfe-repeat">
          <div class="cfm-group"><label class="cfm-label">${tt('At least')}</label><input type="number" class="cfm-input" data-s="min" min="0" max="10" value="${s.min}"${ro}></div>
          <div class="cfm-group"><label class="cfm-label">${tt('At most')}</label><input type="number" class="cfm-input" data-s="max" min="1" max="10" value="${s.max}"${ro}></div>
          <div class="cfm-group"><label class="cfm-label">${tt('Add button text')}</label><input type="text" class="cfm-input" data-s="add_label" maxlength="60" placeholder="${tt('Add another guarantor')}" value="${esc(s.add_label || '')}"${ro}></div>
        </div>` : ''}
        ${rows}
        ${edit ? `<div class="cfe-quick">
          <span class="cfe-quick-label"><i class="fa-solid fa-bolt"></i> ${tt('Quick add')}</span>
          ${QUICK.map(([type, label, icon]) => `<button type="button" data-quick="${type}" data-qlabel="${label ? tt(label) : ''}"><i class="fa-solid ${icon}"></i> ${tt(label || TYPE_LABEL[type])}</button>`).join('')}
        </div>` : ''}
      </section>`;
  }

  // One-click fields under each section: [type, label filled in, icon]
  const QUICK = [
    ['text', '', 'fa-font'], ['phone', 'Mobile number', 'fa-phone'], ['nic', 'NIC number', 'fa-id-badge'],
    ['textarea', 'Address', 'fa-location-dot'], ['date', 'Date', 'fa-calendar'], ['id_copy', 'NIC copy', 'fa-id-card'],
    ['file', 'Photo', 'fa-camera'], ['select', '', 'fa-list'],
  ];

  const findSec = (sid) => F.work.sections.find((s) => s.id === sid);
  const maxFields = () => F.data.limits?.max_fields || 200;
  const maxSections = () => F.data.limits?.max_sections || 30;
  const fieldTotal = () => F.work.sections.reduce((n, s) => n + s.fields.length, 0);

  function bindEditor(view) {
    const nullIfEmpty = (v) => (v.trim() === '' ? null : v);
    view.querySelector('[data-act="back"]')?.addEventListener('click', () => go('forms'));

    view.addEventListener('input', (e) => {
      const el = e.target;
      if (el.dataset.b === 'name' || el.dataset.b === 'description') {
        F.work[el.dataset.b] = el.dataset.b === 'name' ? el.value : nullIfEmpty(el.value);
        if (el.dataset.b === 'name') renderSide();
        return markDirty();
      }
      const sec = el.closest('.cfe-sec') && findSec(el.closest('.cfe-sec').dataset.sid);
      if (!sec) return;
      if (el.dataset.s === 'title') { sec.title = el.value; return markDirty(); }
      if (el.dataset.s === 'add_label') { sec.add_label = nullIfEmpty(el.value); return markDirty(); }
      const f = el.closest('.cfm-field') && sec.fields.find((x) => x.id === el.closest('.cfm-field').dataset.fid);
      if (!f) return;
      if (el.classList.contains('cfm-f-label')) f.label = el.value;
      if (el.classList.contains('cfm-f-options')) f.options = el.value.split(',').map((o) => o.trim()).filter(Boolean);
      markDirty();
    });

    view.addEventListener('change', (e) => {
      const el = e.target;
      const w = F.work;
      if (el.dataset.b === 'purpose') { w.purpose = el.value; renderSide(); return rerender(); }
      if (el.dataset.b === 'is_default') { w.is_default = el.checked; if (el.checked) w.is_active = true; return rerender(); }
      if (el.dataset.b === 'is_active') { w.is_active = el.checked; if (!el.checked) w.is_default = false; return rerender(); }
      const sec = el.closest('.cfe-sec') && findSec(el.closest('.cfe-sec').dataset.sid);
      if (!sec) return;
      if (el.dataset.s === 'repeat') {
        sec.repeat = el.checked;
        if (el.checked) { sec.min = sec.min || 1; sec.max = Math.max(sec.max || 2, 2); sec.add_label = sec.add_label || t('Add another'); }
        return rerender();
      }
      if (el.dataset.s === 'min' || el.dataset.s === 'max') {
        const k = el.dataset.s;
        sec[k] = Math.max(k === 'min' ? 0 : 1, Math.min(10, parseInt(el.value, 10) || 0));
        if (sec.min > sec.max) { if (k === 'min') sec.max = sec.min; else sec.min = sec.max; }
        return rerender();
      }
      const f = el.closest('.cfm-field') && sec.fields.find((x) => x.id === el.closest('.cfm-field').dataset.fid);
      if (!f) return;
      if (el.classList.contains('cfm-f-req')) { f.required = el.checked; return markDirty(); }
      if (el.classList.contains('cfm-f-type')) { changeType(f, el.value); rerender(); }
    });

    view.addEventListener('click', async (e) => {
      const act = e.target.closest('[data-act]')?.dataset.act;
      if (act === 'guide') { go('guide'); return; }
      const quick = e.target.closest('[data-quick]');
      if (quick) {
        if (fieldTotal() >= maxFields()) { toast(t('A form can have up to {n} fields.', { n: maxFields() }), 'error'); return; }
        const sec = findSec(quick.closest('.cfe-sec').dataset.sid);
        const f = newField(quick.dataset.quick, { label: quick.dataset.qlabel || '' });
        sec.fields.push(f);
        F.focusField = f.id;
        rerender();
        return;
      }
      if (act === 'add-section' || act === 'add-guarantor') {
        if (F.work.sections.length >= maxSections()) { toast(t('A form can have up to {n} sections.', { n: maxSections() }), 'error'); return; }
        const sec = act === 'add-guarantor' ? guarantorSection() : newSection(t('Section {n}', { n: F.work.sections.length + 1 }));
        F.work.sections.push(sec);
        rerender();
        setTimeout(() => {
          const el = document.querySelector(`#cfm-content .cfe-sec[data-sid="${sec.id}"]`);
          el?.scrollIntoView({ behavior: 'smooth', block: 'start' });
          if (act === 'add-section') el?.querySelector('.cfe-sec-title')?.select();
        }, 30);
        return;
      }
      const sBtn = e.target.closest('[data-sact]');
      const fBtn = e.target.closest('[data-fact]');
      if (!sBtn && !fBtn) return;
      const secs = F.work.sections;
      const si = secs.findIndex((s) => s.id === e.target.closest('.cfe-sec').dataset.sid);
      const sec = secs[si];
      if (!sec) return;
      if (sBtn) {
        const a = sBtn.dataset.sact;
        if (a === 'add') {
          if (fieldTotal() >= maxFields()) { toast(t('A form can have up to {n} fields.', { n: maxFields() }), 'error'); return; }
          const f = newField('text');
          sec.fields.push(f);
          F.focusField = f.id;
        } else if (a === 'up' && si > 0) {
          [secs[si - 1], secs[si]] = [secs[si], secs[si - 1]];
        } else if (a === 'down' && si < secs.length - 1) {
          [secs[si + 1], secs[si]] = [secs[si], secs[si + 1]];
        } else if (a === 'del') {
          if (sec.fields.length) {
            if (F.busy) return;
            F.busy = true;
            const ok = await zeebrooConfirm(t('The section and its {fields} will be removed from this form.', { fields: nFields(sec.fields.length) }), {
              title: t('Remove "{name}"?', { name: sec.title || t('this section') }), okText: t('Remove section'), tone: 'danger',
            });
            F.busy = false;
            if (!ok) return;
          }
          const i = secs.indexOf(sec);
          if (i >= 0) secs.splice(i, 1);
          if (!secs.length) secs.push(newSection(t('Details')));
        }
        return rerender();
      }
      const fi = sec.fields.findIndex((f) => f.id === fBtn.closest('.cfm-field').dataset.fid);
      const a = fBtn.dataset.fact;
      if (a === 'up' && fi > 0) [sec.fields[fi - 1], sec.fields[fi]] = [sec.fields[fi], sec.fields[fi - 1]];
      if (a === 'down' && fi < sec.fields.length - 1) [sec.fields[fi + 1], sec.fields[fi]] = [sec.fields[fi], sec.fields[fi + 1]];
      if (a === 'del') sec.fields.splice(fi, 1);
      rerender();
    });
  }

  function changeType(f, type) {
    f.type = type;
    if (OPTION_TYPES.includes(type)) f.options = f.options || [];
    else delete f.options;
    if (type === 'file') { f.accept = f.accept || 'any'; f.multiple = !!f.multiple; } else { delete f.accept; delete f.multiple; }
    if (type === 'nic') f.nic_check = f.nic_check !== false; else delete f.nic_check;
  }

  function rerender() {
    renderContent();
    markDirty();
  }

  // ── Save ──────────────────────────────────────────────────────────────────
  function markDirty() {
    const note = document.getElementById('cfm-foot-note');
    const btn = document.getElementById('cfm-save');
    const editing = F.view === 'edit';
    const dirty = isDirty();
    if (note) {
      note.classList.toggle('dirty', dirty);
      note.innerHTML = !editing
        ? (F.offline ? `<i class="fa-solid fa-wifi"></i> ${tt('Offline - view only')}` : `<i class="fa-solid fa-circle-info"></i> ${tt('{forms} - click one to change its fields', { forms: nForms(forms().length) })}`)
        : dirty ? `<i class="fa-solid fa-circle"></i> ${tt('Unsaved changes - Ctrl+S to save')}`
          : `<i class="fa-solid fa-circle-check"></i> ${tt('All changes saved')}`;
    }
    if (!btn) return;
    btn.style.display = editing && canEdit() ? '' : 'none';
    let st;
    let html;
    if (F.saving) { st = 'saving'; html = `<i class="fa-solid fa-spinner fa-spin"></i> ${tt('Saving...')}`; }
    else if (F.flash && !dirty) { st = 'saved'; html = `<i class="fa-solid fa-circle-check"></i> ${tt('Saved')}`; }
    else if (dirty) { st = 'ready'; html = `<i class="fa-solid fa-check"></i> ${tt('Save form')}`; }
    else { st = 'idle'; html = `<i class="fa-solid fa-check"></i> ${tt('Saved')}`; }
    btn.className = `cfm-btn primary cfm-save-btn is-${st}`;
    btn.innerHTML = html;
    btn.disabled = st !== 'ready';
  }

  function showError(msg) {
    const a = document.getElementById('cfm-alert');
    if (!a) { toast(msg, 'error'); return; }
    a.textContent = msg;
    a.style.display = '';
    document.getElementById('cfm-content').scrollTop = 0;
  }

  async function save() {
    if (F.saving || !isDirty()) return true;
    if (!canEdit()) { toast(t('Connect to the internet to save this form.'), 'error'); return false; }
    if (!F.work.name.trim()) { showError(t('Give the form a name.')); return false; }
    const noOptions = F.work.sections.flatMap((s) => s.fields).find((f) => OPTION_TYPES.includes(f.type) && f.label.trim() && !(f.options || []).length);
    if (noOptions) { showError(t('Add the options for "{label}".', { label: noOptions.label })); return false; }
    // Rows left without a label are dropped
    F.work.sections.forEach((s) => { s.fields = s.fields.filter((f) => f.label.trim()); });
    F.saving = true;
    clearTimeout(F.flashTimer);
    F.flash = false;
    markDirty();
    const [res] = await Promise.all([API.customFormUpdate(F.editId, F.work).catch(() => ({ status: 0 })), new Promise((r) => setTimeout(r, 400))]);
    F.saving = false;
    if (res?.status === 200 && res.body?.data) {
      F.changed = true;
      applyForm(res.body.data);
      F.flash = true;
      F.flashTimer = setTimeout(() => { F.flash = false; markDirty(); }, 2200);
      await load(); // other forms may have lost their default star
      if (isOpen() && F.view === 'edit') { renderSide(); rerender(); }
      return true;
    }
    markDirty();
    showError(!res?.status ? t('You are offline. Connect to the internet to save this form.') : firstError(res, 'Could not save the form.'));
    return false;
  }

  // ── Keys ──────────────────────────────────────────────────────────────────
  // On window in the capture phase, so the page underneath (POS, product modal) does not also react.
  window.addEventListener('keydown', (e) => {
    if (!isOpen()) return;
    // A sheet or a confirm dialog on top answers its own keys
    if (document.querySelector(`#${MODAL_ID} .cfm-sheet-wrap`) || document.querySelector('.zc-backdrop')) return;
    if (e.key === 'Escape') {
      e.preventDefault();
      e.stopImmediatePropagation();
      requestClose();
      return;
    }
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
      e.preventDefault();
      e.stopImmediatePropagation();
      if (isDirty()) save();
    }
  }, true);

  // Saved forms (from the server, or the copy kept on this PC when offline).
  async function list() {
    await load();
    return clone(forms());
  }

  window.CustomForms = { open, list };
})();
