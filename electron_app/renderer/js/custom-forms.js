/*
 * Custom Form Manager (account menu → Custom Form Manager).
 *
 * A macOS-style window (same look as Business Profile) where the business keeps
 * ready-made lists of details to ask: installment application (customer, NIC,
 * address, NIC copy, guarantors), repair job intake, customer KYC...
 *  - My forms: the business's own forms, one default per purpose
 *  - Template library: built-in forms to start from
 *  - Editor: the same field table as Services → Job Type → Details asked
 *    (type, label, required, move, remove), grouped in sections. A section can
 *    repeat (e.g. 1 to 2 guarantors).
 *
 * The forms are reused elsewhere, e.g. Job Type → Details asked → Use a saved form
 * (window.CustomForms.pick, used by jobs.js).
 *
 * Server: GET / POST /custom-forms, PUT / DELETE /custom-forms/{id},
 * POST /custom-forms/{id}/duplicate (Modules/Pos, PosCustomFormApiController).
 * The last list is kept on this PC so the forms can still be viewed offline.
 *
 * Uses globals from app.js / api.js: API, $, escHtml, toast, appConfirm, state, closeProfileMenu.
 */
(function () {
  'use strict';

  const MODAL_ID = 'cfm-modal';
  const clone = o => JSON.parse(JSON.stringify(o));
  const esc = s => escHtml(String(s ?? ''));
  const uid = p => p + Math.random().toString(36).slice(2, 10);
  const cacheKey = () => `zb_custom_forms_${(typeof state !== 'undefined' && state._bizId) || 'default'}`;
  const firstError = (res, fallback) => {
    const errors = res?.body?.errors;
    const first = errors ? Object.values(errors)[0] : null;
    return (Array.isArray(first) ? first[0] : first) || res?.body?.message || fallback;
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
    installment: 'Installment sales use the default installment form',
    job: 'Job types can copy it into Details asked',
    service: 'For service bookings',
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
  const guarantorSection = () => newSection('Guarantor', [
    newField('text', { label: 'Full name', required: true }),
    newField('nic', { label: 'NIC number', required: true }),
    newField('phone', { label: 'Mobile number', required: true }),
    newField('textarea', { label: 'Address', required: true }),
    newField('text', { label: 'Relationship to customer' }),
    newField('id_copy', { label: 'NIC copy', required: true }),
  ], { repeat: true, min: 1, max: 2, add_label: 'Add another guarantor' });

  // ── State ─────────────────────────────────────────────────────────────────
  const F = {
    data: null,          // { forms, presets, purposes, business, can_edit, limits }
    offline: false,
    view: 'forms',       // forms | templates | edit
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
  };

  const forms = () => F.data?.forms || [];
  const presets = () => F.data?.presets || [];
  const purposes = () => F.data?.purposes || [];
  const purposeLabel = k => purposes().find(p => p.key === k)?.label || 'General';
  const canEdit = () => !!F.data && F.data.can_edit !== false && !F.offline;
  const plural = (n, w) => `${n} ${w}${n === 1 ? '' : 's'}`;

  // ── Data ──────────────────────────────────────────────────────────────────
  async function load() {
    const res = await API.customForms().catch(() => ({ status: 0 }));
    if (res.status === 200 && res.body?.data) {
      F.data = res.body.data;
      F.offline = false;
      try { localStorage.setItem(cacheKey(), JSON.stringify(F.data)); } catch (_) { /* full */ }
      return true;
    }
    if (!F.data) {
      try { F.data = JSON.parse(localStorage.getItem(cacheKey()) || 'null'); } catch (_) { F.data = null; }
    }
    F.offline = true;
    return !!F.data;
  }

  const pickWork = f => ({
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
      el.className = 'modal-overlay mac-overlay';
      el.style.display = 'none';
      el.addEventListener('mousedown', e => { if (e.target === el) requestClose(); });
      document.body.appendChild(el);
    }
    return el;
  }
  const win = () => document.querySelector(`#${MODAL_ID} .mac-window`);
  const isOpen = () => {
    const el = document.getElementById(MODAL_ID);
    return !!el && el.style.display === 'flex' && !el.classList.contains('mac-out');
  };

  async function open() {
    if (typeof closeProfileMenu === 'function') closeProfileMenu();
    const el = overlay();
    el.innerHTML = `<div class="mac-window jt-window bp-window cfm-window">${titlebar()}
      <div class="bp-loading"><i class="fa fa-spinner fa-spin"></i><span>Loading your forms...</span></div></div>`;
    el.querySelector('[data-mac-close]').addEventListener('click', requestClose);
    el.classList.remove('mac-out');
    el.style.display = 'flex';
    el.classList.remove('mac-in');
    void el.offsetWidth;
    el.classList.add('mac-in');
    const ok = await load();
    if (!ok) {
      const w = win();
      if (!w) return;
      w.innerHTML = `${titlebar()}
        <div class="bp-loading bp-error"><i class="fa fa-wifi"></i>
          <span>Could not load your forms. Check your internet connection.</span>
          <button type="button" class="po-btn-primary" id="cfm-retry"><i class="fa fa-rotate"></i> Try again</button></div>`;
      w.querySelector('[data-mac-close]').addEventListener('click', requestClose);
      w.querySelector('#cfm-retry').addEventListener('click', open);
      return;
    }
    if (F.view === 'edit') {
      const f = forms().find(x => x.id === F.editId);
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
  }

  async function requestClose() {
    if (F.saving) return;
    if (!(await confirmLeave())) return;
    if (F.view === 'edit') F.view = 'forms';
    closeWindow();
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

  function askUnsaved() {
    const w = win();
    if (!w) return Promise.resolve('discard');
    w.querySelector('.bp-sheet-wrap')?.remove();
    return new Promise(resolve => {
      const wrap = document.createElement('div');
      wrap.className = 'bp-sheet-wrap';
      wrap.innerHTML = `
        <div class="bp-sheet" role="dialog" aria-modal="true">
          <span class="bp-sheet-icon"><i class="fa fa-floppy-disk"></i></span>
          <h4>Save your changes?</h4>
          <p>You changed "${esc(F.work?.name || 'this form')}" and have not saved it yet.</p>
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
        if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); done('cancel'); }
        else if (e.key === 'Enter') { e.preventDefault(); e.stopPropagation(); done('save'); }
      };
      wrap.addEventListener('mousedown', e => { if (e.target === wrap) done('cancel'); });
      wrap.querySelectorAll('[data-choice]').forEach(b => b.addEventListener('click', () => done(b.dataset.choice)));
      document.addEventListener('keydown', onKey, true);
      w.appendChild(wrap);
      setTimeout(() => wrap.querySelector('[data-choice="save"]')?.focus(), 30);
    });
  }

  function titlebar() {
    const n = forms().length;
    const sub = F.offline && F.data
      ? '<span class="bp-live-pill draft"><i class="fa fa-wifi"></i> Offline</span> showing the last saved copy'
      : F.data ? `<span class="bp-live-pill"><i class="fa fa-circle"></i> ${plural(n, 'form')}</span> details to ask for installments, jobs and customers`
        : 'Ready-made lists of details to ask';
    return `
      <div class="mac-titlebar">
        <div class="mac-title">
          <span class="mac-title-icon"><i class="fa fa-file-pen"></i></span>
          <div style="min-width:0">
            <div class="mac-title-main">Custom Form Manager</div>
            <div class="mac-title-sub" id="cfm-title-sub">${sub}</div>
          </div>
        </div>
        <div class="mac-win-btns" style="margin-left:auto">
          <button type="button" class="mac-close-btn" id="cfm-refresh-btn" title="Reload"><i class="fa fa-rotate"></i></button>
          <button type="button" class="mac-close-btn mac-zoom-btn" data-mac-zoom title="Full screen"><i class="fa fa-expand"></i></button>
          <button type="button" class="mac-close-btn" data-mac-close title="Close (Esc)"><i class="fa fa-xmark"></i></button>
        </div>
      </div>`;
  }

  function renderShell() {
    const w = win();
    if (!w) return;
    const zoomed = w.classList.contains('mac-zoomed');
    w.innerHTML = `${titlebar()}
      <div class="mac-split">
        <aside class="mac-sidebar crm-rep-side jt-side">
          <div class="crm-rep-side-scroll" id="cfm-side"></div>
        </aside>
        <div class="mac-detail jt-content bp-content cfm-content" id="cfm-content"></div>
      </div>
      <div class="po-aim-footer mac-footer jt-footer">
        <span class="jt-foot-note bp-foot-note" id="cfm-foot-note"></span>
        <button type="button" class="po-btn-ghost" data-cfm-cancel>Close</button>
        <button type="button" class="po-btn-primary bp-save-btn" id="cfm-save" title="Save (Ctrl+S)"><i class="fa fa-check"></i> Save form</button>
      </div>`;
    if (zoomed) {
      const zb = w.querySelector('[data-mac-zoom]');
      if (zb) { zb.title = 'Exit full screen'; zb.innerHTML = '<i class="fa fa-compress"></i>'; }
    }
    w.querySelectorAll('[data-mac-close], [data-cfm-cancel]').forEach(b => b.addEventListener('click', requestClose));
    w.querySelector('#cfm-save').addEventListener('click', save);
    w.querySelector('#cfm-refresh-btn').addEventListener('click', refresh);
    render();
  }

  async function refresh() {
    if (!(await confirmLeave())) return;
    document.getElementById('cfm-refresh-btn')?.querySelector('i')?.classList.add('fa-spin');
    await load();
    if (F.view === 'edit') {
      const f = forms().find(x => x.id === F.editId);
      if (f) applyForm(f); else F.view = 'forms';
    }
    renderShell();
  }

  function render() {
    renderSide();
    renderContent();
    const sub = document.getElementById('cfm-title-sub');
    if (sub) {
      const tmp = document.createElement('div');
      tmp.innerHTML = titlebar();
      sub.innerHTML = tmp.querySelector('#cfm-title-sub').innerHTML;
    }
    markDirty();
  }

  // ── Sidebar ───────────────────────────────────────────────────────────────
  // Which form each purpose uses by default - click a set one to open it.
  // In the sidebar; on a phone it sits under the list of forms instead (css/phone-dialogs.css).
  function defaultsCard() {
    const defRows = purposes().filter(p => p.key !== 'general').map(p => {
      const def = forms().find(f => f.purpose === p.key && f.is_default);
      return `<button type="button" class="cfm-def-row${def ? '' : ' unset'}" ${def ? `data-form="${def.id}"` : 'disabled'}
          title="${def ? 'Open this form' : `No default ${esc(p.label.toLowerCase())} form - use the star on a form to set one`}">
        <i class="fa ${PURPOSE_ICON[p.key] || 'fa-file-lines'}"></i>
        <span class="cfm-def-purpose">${esc(p.label)}</span>
        <span class="cfm-def-name">${def ? esc(def.name) : 'Not set'}</span>
      </button>`;
    }).join('');
    return `
      <div class="cfm-def-card">
        <div class="cfm-def-head"><i class="fa fa-star"></i> Default forms
          ${F.offline ? '<span class="cfm-def-off"><i class="fa fa-wifi"></i> Offline</span>' : ''}</div>
        ${defRows || '<div class="cfm-def-empty">No defaults yet</div>'}
      </div>`;
  }

  function renderSide() {
    const side = document.getElementById('cfm-side');
    if (!side) return;
    const scroll = side.scrollTop, scrollX = side.scrollLeft;
    const navBtn = (attr, icon, title, sub, active, extra = '') => `
      <button type="button" class="crm-rep-group-btn jt-nav-item${active ? ' active' : ''}" ${attr}>
        <i class="fa ${icon}"></i>
        <span style="min-width:0;flex:1">${title}<small>${sub}</small></span>${extra}
      </button>`;
    side.innerHTML = `
      ${defaultsCard()}
      <div class="crm-rep-side-title">Library</div>
      <div class="crm-rep-groups">
        ${navBtn('data-nav="forms"', 'fa-folder-open', 'My forms', 'Forms your team uses', F.view === 'forms', `<span class="bp-nav-badge cfm-nav-count">${forms().length}</span>`)}
        ${navBtn('data-nav="templates"', 'fa-wand-magic-sparkles', 'Template library', 'Installment, job, KYC and more', F.view === 'templates', `<span class="bp-nav-badge cfm-nav-count">${presets().length}</span>`)}
        ${navBtn('data-nav="guide"', 'fa-book-open', 'How it works', 'Short guide to forms', F.view === 'guide')}
      </div>
      ${canEdit() ? '<button type="button" class="cfm-side-new" data-act="new"><i class="fa fa-plus"></i> New blank form</button>' : ''}
      ${forms().length ? `<div class="crm-rep-side-title">Forms</div>
      <div class="crm-rep-groups">
        ${forms().map(f => {
          const editing = F.view === 'edit' && f.id === F.editId;
          return navBtn(`data-form="${f.id}"`, PURPOSE_ICON[f.purpose] || 'fa-file-lines',
            `<span class="cfm-side-name">${esc(editing ? (F.work.name || 'Untitled form') : f.name)}</span>`,
            `${esc(purposeLabel(f.purpose))} - ${plural(f.field_count, 'field')}`,
            editing,
            f.is_default ? '<i class="fa fa-star cfm-side-star" title="Default form"></i>' : (!f.is_active ? '<span class="cfm-side-off">Off</span>' : ''));
        }).join('')}
      </div>` : ''}`;
    side.scrollTop = scroll;
    // On a phone the menu is a strip that scrolls sideways: keep the chosen one in view
    side.scrollLeft = scrollX;
    const on = side.querySelector('.jt-nav-item.active');
    if (on && side.scrollWidth > side.clientWidth) {
      const a = on.getBoundingClientRect(), b = side.getBoundingClientRect();
      if (a.left < b.left || a.right > b.right) side.scrollLeft += a.left - b.left - 16;
    }
    side.querySelectorAll('[data-nav]').forEach(b => b.addEventListener('click', () => go(b.dataset.nav)));
    side.querySelectorAll('[data-form]').forEach(b => b.addEventListener('click', () => editForm(+b.dataset.form)));
    side.querySelector('[data-act="new"]')?.addEventListener('click', () => createForm());
  }

  async function go(view) {
    if (F.view === view) return;
    if (!(await confirmLeave())) return;
    F.view = view;
    render();
    document.getElementById('cfm-content').scrollTop = 0;
  }

  async function editForm(id) {
    if (F.view === 'edit' && F.editId === id) return;
    if (!(await confirmLeave())) return;
    const f = forms().find(x => x.id === id);
    if (!f) return;
    applyForm(f);
    F.view = 'edit';
    render();
    document.getElementById('cfm-content').scrollTop = 0;
  }

  // ── Content ───────────────────────────────────────────────────────────────
  function renderContent() {
    const content = document.getElementById('cfm-content');
    if (!content) return;
    if (F.filter !== 'all' && !forms().some(f => f.purpose === F.filter)) F.filter = 'all';
    const scroll = content.scrollTop;
    const body = F.view === 'edit' ? viewEditor() : F.view === 'templates' ? viewTemplates() : F.view === 'guide' ? viewGuide() : viewForms();
    // A fresh wrapper each time, so the delegated listeners are never added twice
    content.innerHTML = `<div class="cfm-view"><div class="svc-form-alert" id="cfm-alert" style="display:none"></div>${body}</div>`;
    const view = content.firstElementChild;
    if (F.view === 'edit') {
      bindEditor(view);
      content.scrollTop = scroll;
      if (F.focusField) {
        const input = view.querySelector(`.jt-field[data-fid="${F.focusField}"] .jt-f-label`);
        F.focusField = null;
        input?.focus();
      }
    } else {
      bindList(view);
    }
  }

  function secHead(icon, title, sub, extra = '') {
    return `
      <div class="jt-sec-head">
        <span class="jt-sec-icon"><i class="fa ${icon}"></i></span>
        <div style="flex:1;min-width:0"><h4>${title}</h4><p>${sub}</p></div>
        ${extra}
      </div>`;
  }

  const offlineNote = () => F.offline
    ? '<div class="cfm-note"><i class="fa fa-wifi"></i><span>You are offline. This is the last saved copy of your forms. Connect to the internet to create or change forms.</span></div>'
    : (!canEdit() ? '<div class="cfm-note"><i class="fa fa-lock"></i><span>You can view these forms. Ask the owner for the Manage custom forms permission to change them.</span></div>' : '');

  function chips(list, current, attr) {
    return `<div class="bp-tpl-filter">
      ${[['all', 'All', list.length], ...purposes().map(p => [p.key, p.label, list.filter(x => x.purpose === p.key).length])]
        .filter(([k, , n]) => k === 'all' || n > 0)
        .map(([k, l, n]) => `<button type="button" class="bp-tpl-chip${current === k ? ' on' : ''}" ${attr}="${k}">${esc(l)} <small>${n}</small></button>`).join('')}
    </div>`;
  }

  // The field names of a form as small chips: every section, its first few fields and "+N"
  function fieldChips(sections, perSection = 4) {
    const html = (sections || []).map(s => {
      const fs = (s.fields || []).filter(f => f.type !== 'heading');
      if (!fs.length) return '';
      const take = fs.slice(0, perSection);
      return `<div class="cfm-fsec"><b>${esc(s.title)}${s.repeat ? ` <span class="cfm-rep">x${s.min === s.max ? s.max : `${s.min}-${s.max}`}</span>` : ''}</b>
        <span>${take.map(f => `<span class="cfm-fchip${f.required ? ' req' : ''}">${esc(f.label)}</span>`).join('')}${fs.length > take.length ? `<span class="cfm-more">+${fs.length - take.length}</span>` : ''}</span></div>`;
    }).join('');
    return `<div class="cfm-fields">${html || '<small class="cfm-more">No fields yet</small>'}</div>`;
  }

  function viewForms() {
    const head = secHead('fa-folder-open', 'My forms',
      'Ready-made lists of details to ask. Use them in job types, installment sales and customer records.',
      canEdit() ? `<span class="cfm-head-btns">
        <button type="button" class="po-btn-ghost" data-act="templates"><i class="fa fa-wand-magic-sparkles"></i> From a template</button>
        <button type="button" class="po-btn-primary" data-act="new"><i class="fa fa-plus"></i> New form</button></span>` : '');
    if (!forms().length) {
      return `<section class="jt-sec">${head}${offlineNote()}
        <div class="cfm-empty">
          <span class="cfm-empty-ic"><i class="fa fa-file-circle-plus"></i></span>
          <h4>No forms yet</h4>
          <p>Start from a template like the installment application (customer, NIC, address, NIC copy and guarantors) or the repair job intake. You can change every field.</p>
          ${canEdit() ? `<div class="cfm-empty-btns">
            <button type="button" class="po-btn-primary" data-act="templates"><i class="fa fa-wand-magic-sparkles"></i> Browse templates</button>
            <button type="button" class="po-btn-ghost" data-act="new"><i class="fa fa-plus"></i> New form</button></div>` : ''}
        </div></section>`;
    }
    return `<section class="jt-sec">${head}${offlineNote()}
      <div class="cfm-toolbar">
        ${chips(forms(), F.filter, 'data-filter')}
        <label class="cfm-search"><i class="fa fa-magnifying-glass"></i><input type="search" id="cfm-search" placeholder="Search forms" value="${esc(F.search)}"></label>
      </div>
      <div class="cfm-grid" id="cfm-grid">${formCards()}</div>
    </section>
    <div class="cfm-def-phone">${defaultsCard()}</div>`;
  }

  // Numbered outline of a form: section name, "x1-2" when it repeats, field count
  function sectionSteps(sections) {
    const secs = (sections || [])
      .map(s => ({ s, n: (s.fields || []).filter(f => f.type !== 'heading').length }))
      .filter(x => x.n);
    if (!secs.length) return '<div class="cfm-tpl-steps cfm-steps-empty"><i class="fa fa-list-check"></i> No fields yet</div>';
    return `<ol class="cfm-tpl-steps">
      ${secs.map(({ s, n }, i) => `
        <li><span class="cfm-tpl-num">${i + 1}</span><span class="cfm-tpl-sec">${esc(s.title || 'Section')}${s.repeat ? ` <span class="cfm-rep">x${s.min === s.max ? s.max : `${s.min}-${s.max}`}</span>` : ''}</span><small>${plural(n, 'field')}</small></li>`).join('')}
    </ol>`;
  }

  function formCards() {
    const q = F.search.trim().toLowerCase();
    const list = forms().filter(f => (F.filter === 'all' || f.purpose === F.filter)
      && (!q || `${f.name} ${f.description || ''}`.toLowerCase().includes(q)));
    if (!list.length) return '<div class="cfm-none"><i class="fa fa-magnifying-glass"></i> No forms match.</div>';
    const edit = canEdit();
    return list.map(f => `
      <div class="cfm-card cfm-tpl cfm-mine${f.is_active ? '' : ' is-off'}" data-open="${f.id}">
        <div class="cfm-card-top">
          <span class="cfm-card-ic"><i class="fa ${PURPOSE_ICON[f.purpose] || 'fa-file-lines'}"></i></span>
          <div class="cfm-card-title">
            <b class="cfm-card-name">${esc(f.name)}</b>
            <div class="cfm-card-meta"><span class="cfm-pill">${esc(purposeLabel(f.purpose))}</span><span>${plural(f.field_count, 'field')}</span></div>
          </div>
          <span class="cfm-card-badges">
            ${f.is_default ? '<span class="cfm-badge added" title="Offered first for this purpose"><i class="fa fa-star"></i> Default</span>' : ''}
            ${f.is_active ? '' : '<span class="cfm-badge off" title="Kept but not offered">Off</span>'}
          </span>
        </div>
        <small class="cfm-card-desc">${esc(f.description || PURPOSE_HINT[f.purpose] || '')}</small>
        ${sectionSteps(f.sections)}
        <div class="cfm-card-acts">
          <button type="button" class="cfm-act-main cfm-tpl-use" data-card="edit" data-id="${f.id}"><i class="fa ${edit ? 'fa-pen' : 'fa-eye'}"></i> ${edit ? 'Edit fields' : 'Open'}</button>
          ${edit ? `
          <button type="button" class="cfm-icon-act" data-card="dup" data-id="${f.id}" title="Make a copy"><i class="fa fa-copy"></i></button>
          ${f.is_default || !f.is_active ? '' : `<button type="button" class="cfm-icon-act" data-card="default" data-id="${f.id}" title="Make this the default ${esc(purposeLabel(f.purpose).toLowerCase())} form"><i class="fa fa-star"></i></button>`}
          <button type="button" class="cfm-icon-act danger" data-card="delete" data-id="${f.id}" title="Delete"><i class="fa fa-trash"></i></button>` : ''}
        </div>
      </div>`).join('');
  }

  // Full field list of a template in a sheet over the window
  function previewTemplate(key) {
    const p = presets().find(x => x.key === key);
    const w = win();
    if (!p || !w) return;
    w.querySelector('.bp-sheet-wrap')?.remove();
    const wrap = document.createElement('div');
    wrap.className = 'bp-sheet-wrap';
    wrap.innerHTML = `
      <div class="bp-sheet cfm-peek" role="dialog" aria-modal="true">
        <div class="cfm-card-top">
          <span class="cfm-card-ic"><i class="fa ${esc(p.icon || 'fa-file-lines')}"></i></span>
          <div class="cfm-card-title">
            <b class="cfm-card-name">${esc(p.name)}</b>
            <div class="cfm-card-meta"><span class="cfm-pill">${esc(purposeLabel(p.purpose))}</span><span>${plural(p.field_count, 'field')}</span></div>
          </div>
          <button type="button" class="mac-close-btn" data-peek="close" title="Close (Esc)"><i class="fa fa-xmark"></i></button>
        </div>
        <small class="cfm-card-desc">${esc(p.description)}</small>
        <div class="cfm-peek-body">${fieldChips(p.sections, 99)}</div>
        <small class="cfm-peek-note"><i class="fa fa-circle-info"></i> Fields marked <b class="cfm-req-dot">*</b> must be filled in. You can change, add or remove any field after you use the template.</small>
        <div class="bp-sheet-btns">
          ${canEdit() ? `<button type="button" class="po-btn-primary" data-peek="use"><i class="fa fa-plus"></i> Use template</button>` : ''}
          <button type="button" class="po-btn-ghost" data-peek="close">Close</button>
        </div>
      </div>`;
    const done = () => { document.removeEventListener('keydown', onKey, true); wrap.remove(); };
    const onKey = e => { if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); done(); } };
    wrap.addEventListener('mousedown', e => { if (e.target === wrap) done(); });
    wrap.addEventListener('click', e => {
      const a = e.target.closest('[data-peek]')?.dataset.peek;
      if (a === 'close') done();
      if (a === 'use') { done(); createForm({ preset: p.key }); }
    });
    document.addEventListener('keydown', onKey, true);
    w.appendChild(wrap);
  }

  function viewTemplates() {
    const list = presets().filter(p => F.tplFilter === 'all' || p.purpose === F.tplFilter);
    return `<section class="jt-sec">
      ${secHead('fa-wand-magic-sparkles', 'Template library', 'Ready forms for installments, job orders and customers. Use one, then change any field.')}
      ${offlineNote()}
      ${chips(presets(), F.tplFilter, 'data-tfilter')}
      <div class="cfm-grid cfm-tpl-grid">
        ${list.map(p => {
          const added = forms().some(f => (f.name || '').trim().toLowerCase() === (p.name || '').trim().toLowerCase());
          return `
          <div class="cfm-card cfm-tpl">
            <div class="cfm-card-top">
              <span class="cfm-card-ic"><i class="fa ${esc(p.icon || 'fa-file-lines')}"></i></span>
              <div class="cfm-card-title">
                <b class="cfm-card-name">${esc(p.name)}</b>
                <div class="cfm-card-meta"><span class="cfm-pill">${esc(purposeLabel(p.purpose))}</span><span>${plural(p.field_count, 'field')}</span></div>
              </div>
              ${added ? '<span class="cfm-badge added"><i class="fa fa-check"></i> Added</span>' : ''}
            </div>
            <small class="cfm-card-desc">${esc(p.description)}</small>
            ${sectionSteps(p.sections)}
            <div class="cfm-card-acts">
              <button type="button" class="cfm-tpl-peek" data-tpl-peek="${esc(p.key)}"><i class="fa fa-eye"></i> Preview fields</button>
              ${canEdit() ? `<button type="button" class="cfm-act-main cfm-tpl-use" data-tpl-use="${esc(p.key)}"><i class="fa fa-plus"></i> Use template</button>` : ''}
            </div>
          </div>`;
        }).join('')}
      </div>
    </section>`;
  }

  // ── How it works: a short user manual inside the window ──────────────────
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
      <div class="cfg-card"><span class="cfm-card-ic"><i class="fa ${icon}"></i></span>
        <div><b>${title}</b><p>${body}</p></div></div>`;
    const step = (n, title, body, btn = '') => `
      <li class="cfg-step"><span class="cfm-tpl-num">${n}</span><div><b>${title}</b><p>${body}</p>${btn}</div></li>`;
    const guide = (icon, title, steps) => `
      <div class="cfg-guide">
        <div class="cfg-guide-head"><span class="cfm-card-ic"><i class="fa ${icon}"></i></span><b>${title}</b></div>
        <ol>${steps.map(s => `<li>${s}</li>`).join('')}</ol>
      </div>`;
    return `
      <section class="jt-sec cfg-hero">
        ${secHead('fa-book-open', 'How Custom Forms work', 'A form is a list of details your staff ask a customer. Make it once here, then use it everywhere.')}
        <p class="cfg-lead">Instead of typing the same questions again for every installment sale or repair job, you build a form (for example
          <b>Installment application</b>: customer details, NIC copy, income and guarantors) and pick it where you need it.</p>
        <ol class="cfg-steps">
          ${step(1, 'Start from a template or a blank form', 'Templates already have the usual fields for installments, repairs, bookings and customer KYC.',
            `<button type="button" class="cfm-guide-link" data-gnav="templates"><i class="fa fa-wand-magic-sparkles"></i> Open template library</button>`)}
          ${step(2, 'Change the fields to suit your shop', 'Rename, add, remove or reorder fields. Turn on Required for details that must be filled in.')}
          ${step(3, 'Save, then pick it where you need it', 'Choose the form in an installment product, a job type or a service. Mark one form as Default so it is chosen first.',
            `<button type="button" class="cfm-guide-link" data-gnav="forms"><i class="fa fa-folder-open"></i> Go to My forms</button>`)}
        </ol>
      </section>

      <section class="jt-sec">
        ${secHead('fa-circle-question', 'Why use Custom Forms', 'Ask the right questions every time, without extra work.')}
        <div class="cfg-grid">
          ${card('fa-clock', 'Save time', 'Build the questions once. Staff do not type the same list again for every sale or job.')}
          ${card('fa-list-check', 'Nothing is missed', 'Required fields must be filled in, so no NIC, phone number or guarantor is forgotten.')}
          ${card('fa-people-group', 'Same for every staff member', 'Every cashier and technician asks the same questions in the same order.')}
          ${card('fa-shield-halved', 'Safer installments', 'Keep NIC copies, income and guarantor details with each installment sale, ready when you need to follow up.')}
          ${card('fa-store', 'Made for your shop', 'Add only the details you care about. Change them any time as your business grows.')}
          ${card('fa-magnifying-glass', 'Easy to find later', 'Answers are saved with the sale, job or customer, so you can look them up any time.')}
        </div>
      </section>

      <section class="jt-sec">
        ${secHead('fa-person-chalkboard', 'Quick user guide', 'Follow these simple steps for the most common tasks.')}
        <div class="cfg-guides">
          ${guide('fa-file-circle-plus', 'Make your first form', [
            'Click <b>Template library</b> on the left.',
            'Pick a template, for example <b>Installment application</b>, and click <b>Use template</b>.',
            'Remove fields you do not need and add your own.',
            'Click <b>Save</b>.',
          ])}
          ${guide(PURPOSE_ICON.installment, 'Use a form in an installment sale', [
            'Open <b>Products</b> and edit the product.',
            'Go to the <b>Installment</b> tab.',
            'Under <b>Customer details</b>, choose your saved form.',
            'Save the product. The form is asked when you sell it on installment.',
          ])}
          ${guide(PURPOSE_ICON.job, 'Use a form in a repair job', [
            'Open <b>Services</b> and edit a job type.',
            'In <b>Details asked</b>, click <b>Use a saved form</b>.',
            'Pick the form and save the job type.',
            'The questions now show when staff create a job of that type.',
          ])}
          ${guide('fa-pen-to-square', 'Change a form later', [
            'Click <b>My forms</b> and open the form.',
            'Edit, add or remove fields.',
            'Press <kbd>Ctrl</kbd>+<kbd>S</kbd> or click <b>Save</b>.',
            'Installment products use the new version at once. Job types keep their copy until you pick the form again.',
          ])}
        </div>
      </section>

      <section class="jt-sec">
        ${secHead('fa-location-dot', 'Where your forms are used', 'Each form has a "Used for" type. It decides where the form is offered first.')}
        <div class="cfg-grid">
          ${card(PURPOSE_ICON.installment, 'Installment sales', 'Products - Installment tab - Customer details - Saved form. The default installment form is picked for you. The product stays linked to the form, so your changes here are used in new sales.')}
          ${card(PURPOSE_ICON.job, 'Job / repair', 'Services - Job type - Details asked - Use a saved form. The fields are copied into the job type. Later changes here do not change job types that already copied them.')}
          ${card(PURPOSE_ICON.service, 'Service booking', 'Service form - Use a saved form. The fields are copied. Photo and NIC copy fields are skipped because services do not take files.')}
          ${card(PURPOSE_ICON.customer, 'Customer', 'Keep your customer registration (KYC) checklist here: personal details, NIC and photo.')}
        </div>
      </section>

      <section class="jt-sec">
        ${secHead('fa-puzzle-piece', 'Parts of a form', 'What each setting in the form editor does.')}
        <div class="cfg-grid">
          ${card('fa-tag', 'Name and Used for', 'The name staff see when they pick a form. Used for sets where it is offered first.')}
          ${card('fa-star', 'Default', 'One form per type can be the default. It is chosen automatically, staff can still pick another.')}
          ${card('fa-toggle-on', 'Active', 'Switch a form off to hide it without deleting it. Off forms are kept and can be switched on again.')}
          ${card('fa-layer-group', 'Sections', 'Groups of fields with a title, like Customer, Device or Guarantor. Use the arrows to change the order.')}
          ${card('fa-users', 'Filled more than once', 'A section that repeats, like 1 to 2 guarantors. Set the lowest and highest count and the add button text.')}
          ${card('fa-asterisk', 'Required', 'Required fields are marked with * and must be filled in. Rows left without a label are removed when you save.')}
        </div>
      </section>

      <section class="jt-sec">
        ${secHead('fa-shapes', 'Field types', 'Pick the type that matches the answer. The right type gives staff the right input.')}
        <div class="cfg-types">
          ${TYPES.map(([k, l]) => `<div class="cfg-type"><b>${esc(l)}</b><span>${esc(TYPE_HELP[k] || '')}</span></div>`).join('')}
        </div>
      </section>

      <section class="jt-sec">
        ${secHead('fa-lightbulb', 'Good to know', 'Small things that save time.')}
        <ul class="cfg-tips">
          <li><i class="fa fa-copy"></i><span><b>Make a copy</b> of a form to try changes without touching the one your team uses.</span></li>
          <li><i class="fa fa-floppy-disk"></i><span>Press <kbd>Ctrl</kbd>+<kbd>S</kbd> to save while you edit. You are asked before unsaved changes are lost.</span></li>
          <li><i class="fa fa-trash"></i><span>Deleting a form does not change job types that already copied its fields. Installment products that used it ask you to pick another form.</span></li>
          <li><i class="fa fa-wifi"></i><span>Offline, you can still see the last saved copy of your forms. Connect to the internet to create or change them.</span></li>
          <li><i class="fa fa-lock"></i><span>Only staff with the Manage custom forms permission can change forms. Others can view them.</span></li>
        </ul>
      </section>`;
  }

  function bindList(view) {
    view.querySelectorAll('[data-act="new"]').forEach(b => b.addEventListener('click', () => createForm()));
    view.querySelectorAll('[data-act="templates"]').forEach(b => b.addEventListener('click', () => go('templates')));
    view.querySelectorAll('[data-filter]').forEach(b => b.addEventListener('click', () => { F.filter = b.dataset.filter; renderContent(); }));
    view.querySelectorAll('[data-tfilter]').forEach(b => b.addEventListener('click', () => { F.tplFilter = b.dataset.tfilter; renderContent(); }));
    view.querySelector('#cfm-search')?.addEventListener('input', e => {
      F.search = e.target.value;
      document.getElementById('cfm-grid').innerHTML = formCards();
    });
    view.addEventListener('click', e => {
      const btn = e.target.closest('[data-card]');
      if (btn) { e.stopPropagation(); cardAction(btn.dataset.card, +btn.dataset.id); return; }
      const use = e.target.closest('[data-tpl-use]');
      if (use) { createForm({ preset: use.dataset.tplUse }); return; }
      const peek = e.target.closest('[data-tpl-peek]');
      if (peek) { previewTemplate(peek.dataset.tplPeek); return; }
      const gnav = e.target.closest('[data-gnav]');
      if (gnav) { go(gnav.dataset.gnav); return; }
      const def = e.target.closest('[data-form]');
      if (def) { editForm(+def.dataset.form); return; }
      const card = e.target.closest('[data-open]');
      if (card) editForm(+card.dataset.open);
    });
  }

  async function cardAction(act, id) {
    const f = forms().find(x => x.id === id);
    if (!f) return;
    if (act === 'edit') return editForm(id);
    if (F.busy) return;
    if (act === 'dup') {
      await mutate(() => API.customFormDuplicate(id), 'Could not copy the form.');
    } else if (act === 'default') {
      await mutate(() => API.customFormUpdate(id, { is_default: true }), 'Could not change the default form.');
    } else if (act === 'delete') {
      const ok = await appConfirm({
        title: `Delete "${f.name}"?`,
        message: 'The form will be removed. Job types that already copied its fields keep them. This cannot be undone.',
        confirmText: '<i class="fa fa-trash"></i> Delete form',
        icon: 'fa-trash',
        danger: true,
      });
      if (ok) await mutate(() => API.customFormDelete(id), 'Could not delete the form.');
    }
  }

  // Runs a change on the server, then reloads the list
  async function mutate(call, fallback) {
    if (!canEdit()) { toast('Connect to the internet to change forms.', 'error'); return null; }
    F.busy = true;
    const res = await call().catch(() => ({ status: 0 }));
    F.busy = false;
    if (res.status >= 200 && res.status < 300) {
      if (res.offline) toast('No internet - saved on this PC. It uploads when the internet is back.', 'info');
      await load();
      if (isOpen()) render();
      return res.body?.data || true;
    }
    toast(res.status === 0 ? 'You are offline. Connect to the internet to change forms.' : firstError(res, fallback), 'error');
    return null;
  }

  async function createForm(body) {
    if (!(await confirmLeave())) return;
    const fresh = !body;
    const data = await mutate(() => API.customFormCreate(body || {
      name: 'Untitled form',
      purpose: F.filter !== 'all' ? F.filter : 'general',
      sections: [newSection('Details', [newField('text', { label: 'Full name', required: true })])],
    }), 'Could not create the form.');
    if (!data?.id) return;
    applyForm(data);
    F.view = 'edit';
    render();
    document.getElementById('cfm-content').scrollTop = 0;
    if (fresh) setTimeout(() => { const n = document.querySelector('#cfm-content [data-b="name"]'); n?.focus(); n?.select(); }, 60);
    else toast(`"${data.name}" added. Change any field, then save.`, 'info');
  }

  // ── Editor: field tables like Job Type → Details asked ───────────────────
  function viewEditor() {
    const w = F.work;
    const ro = canEdit() ? '' : ' disabled';
    const total = w.sections.reduce((n, s) => n + s.fields.length, 0);
    return `
      <div class="cfe-crumb">
        <button type="button" class="po-btn-ghost" data-act="back"><i class="fa fa-chevron-left"></i> My forms</button>
        <span>${plural(total, 'field')} in ${plural(w.sections.length, 'section')}</span>
        <button type="button" class="cfm-guide-link" data-act="guide" style="margin-left:auto"><i class="fa fa-book-open"></i> How it works</button>
      </div>
      ${offlineNote()}
      ${canEdit() ? `<div class="cfe-steps">
        <span class="cfe-step"><span class="cfm-tpl-num">1</span>Name it and pick where it is used</span>
        <i class="fa fa-chevron-right"></i>
        <span class="cfe-step"><span class="cfm-tpl-num">2</span>Add the details to ask, section by section</span>
        <i class="fa fa-chevron-right"></i>
        <span class="cfe-step"><span class="cfm-tpl-num">3</span>Save with the button below<span class="cfe-keys">&nbsp;or <kbd>Ctrl</kbd>+<kbd>S</kbd></span></span>
      </div>` : ''}
      <section class="jt-sec">
        ${secHead('fa-tag', 'Basics', 'The form name and where it is used.')}
        <div class="job-grid-3">
          <div class="svc-form-group">
            <label class="svc-form-label">Name <span class="job-req">*</span></label>
            <input type="text" class="svc-form-input" data-b="name" maxlength="120" placeholder="e.g. Installment application" value="${esc(w.name)}"${ro}>
            <small class="cfe-hint">Staff see this name when they pick a form.</small>
          </div>
          <div class="svc-form-group">
            <label class="svc-form-label">Description</label>
            <input type="text" class="svc-form-input" data-b="description" maxlength="255" placeholder="Short note for staff" value="${esc(w.description || '')}"${ro}>
            <small class="cfe-hint">Optional. When to use this form.</small>
          </div>
          <div class="svc-form-group">
            <label class="svc-form-label">Used for</label>
            <select class="svc-form-input" data-b="purpose"${ro}>${purposes().map(p => `<option value="${p.key}"${p.key === w.purpose ? ' selected' : ''}>${esc(p.label)}</option>`).join('')}</select>
            <small class="cfe-hint">${esc(PURPOSE_HINT[w.purpose] || '')}</small>
          </div>
        </div>
        <label class="jt-toggle-row">
          <span><b>Default ${esc(purposeLabel(w.purpose).toLowerCase())} form</b><small>Chosen first for ${esc(purposeLabel(w.purpose).toLowerCase())}. Staff can still pick another form.</small></span>
          <input type="checkbox" class="mac-switch" data-b="is_default"${w.is_default ? ' checked' : ''}${ro}>
        </label>
        <label class="jt-toggle-row">
          <span><b>Active</b><small>Switched off forms are kept but not offered.</small></span>
          <input type="checkbox" class="mac-switch" data-b="is_active"${w.is_active ? ' checked' : ''}${ro}>
        </label>
      </section>
      ${w.sections.map((s, i) => sectionHtml(s, i)).join('')}
      ${canEdit() ? `<div class="cfe-add-row">
        <button type="button" data-act="add-section"><i class="fa fa-plus"></i> Add section</button>
        <button type="button" data-act="add-guarantor"><i class="fa fa-user-shield"></i> Add guarantor section</button>
      </div>` : ''}`;
  }

  function sectionHtml(s, si) {
    const edit = canEdit();
    const ro = edit ? '' : ' disabled';
    const last = F.work.sections.length - 1;
    const types = f => {
      const list = TYPES.some(([v]) => v === f.type) ? TYPES : [...TYPES, [f.type, OLD_TYPES[f.type] || f.type]];
      return list.map(([v, l]) => `<option value="${v}"${f.type === v ? ' selected' : ''}>${l}</option>`).join('');
    };
    const rows = s.fields.length ? `
      <div class="jt-fields-table cfm-fields-table">
        <div class="jt-fields-head"><span>#</span><span>Type</span><span>Label</span><span class="c">Required</span><span></span></div>
        ${s.fields.map((f, i) => `
        <div class="jt-field" data-fid="${esc(f.id)}">
          <div class="jt-field-line">
            <span class="jt-field-no">${i + 1}</span>
            <select class="svc-form-input jt-f-type"${ro}>${types(f)}</select>
            <input type="text" class="svc-form-input jt-f-label" maxlength="160" placeholder="Label, e.g. NIC number" value="${esc(f.label)}"${ro}>
            <span class="jt-f-cap">Required</span><input type="checkbox" class="mac-switch jt-f-req c" title="Must be filled in"${f.required ? ' checked' : ''}${ro}>
            <div class="jt-field-actions">${edit ? `
              <button type="button" class="job-icon-btn" data-fact="up" title="Move up"${i === 0 ? ' disabled' : ''}><i class="fa fa-arrow-up"></i></button>
              <button type="button" class="job-icon-btn" data-fact="down" title="Move down"${i === s.fields.length - 1 ? ' disabled' : ''}><i class="fa fa-arrow-down"></i></button>
              <button type="button" class="job-icon-btn danger" data-fact="del" title="Remove"><i class="fa fa-trash"></i></button>` : ''}
            </div>
          </div>
          ${OPTION_TYPES.includes(f.type) ? `<input type="text" class="svc-form-input jt-f-options" placeholder="Options, comma separated (e.g. Parent, Spouse, Friend)" value="${esc((f.options || []).join(', '))}"${ro}>` : ''}
          ${f.type === 'id_copy' ? '<small class="cfm-type-note"><i class="fa fa-id-card"></i> Asks for a photo of the front and the back of the NIC.</small>' : ''}
        </div>`).join('')}
      </div>`
      : `<div class="jt-fields-empty"><i class="fa fa-list-check"></i><b>No fields yet</b><span>Add the details you want to ask in this section.</span></div>`;

    return `
      <section class="jt-sec cfe-sec" data-sid="${esc(s.id)}">
        <div class="jt-sec-head">
          <span class="jt-sec-icon"><i class="fa ${s.repeat ? 'fa-users' : 'fa-list-check'}"></i></span>
          <div style="flex:1;min-width:0">
            <input type="text" class="cfe-sec-title" data-s="title" maxlength="120" placeholder="Section title" value="${esc(s.title)}"${ro}>
            <p>${plural(s.fields.length, 'field')}${s.repeat ? ` - filled ${s.min === s.max ? s.max : `${s.min} to ${s.max}`} times` : ''}</p>
          </div>
          ${edit ? `<div class="jt-field-actions">
            <button type="button" class="job-icon-btn" data-sact="up" title="Move section up"${si === 0 ? ' disabled' : ''}><i class="fa fa-arrow-up"></i></button>
            <button type="button" class="job-icon-btn" data-sact="down" title="Move section down"${si === last ? ' disabled' : ''}><i class="fa fa-arrow-down"></i></button>
            <button type="button" class="job-icon-btn danger" data-sact="del" title="Remove section"><i class="fa fa-trash"></i></button>
          </div>
          <button type="button" class="po-btn-ghost" data-sact="add"><i class="fa fa-plus"></i> Add field</button>` : ''}
        </div>
        <label class="jt-toggle-row">
          <span><b>Can be filled more than once</b><small>For guarantors, family members or more than one device.</small></span>
          <input type="checkbox" class="mac-switch" data-s="repeat"${s.repeat ? ' checked' : ''}${ro}>
        </label>
        ${s.repeat ? `<div class="job-grid-3 cfe-repeat">
          <div class="svc-form-group"><label class="svc-form-label">At least</label><input type="number" class="svc-form-input" data-s="min" min="0" max="10" value="${s.min}"${ro}></div>
          <div class="svc-form-group"><label class="svc-form-label">At most</label><input type="number" class="svc-form-input" data-s="max" min="1" max="10" value="${s.max}"${ro}></div>
          <div class="svc-form-group"><label class="svc-form-label">Add button text</label><input type="text" class="svc-form-input" data-s="add_label" maxlength="60" placeholder="Add another guarantor" value="${esc(s.add_label || '')}"${ro}></div>
        </div>` : ''}
        ${rows}
        ${edit ? `<div class="cfe-quick">
          <span class="cfe-quick-label"><i class="fa fa-bolt"></i> Quick add</span>
          ${QUICK.map(([type, label, icon]) => `<button type="button" data-quick="${type}" data-qlabel="${esc(label)}"><i class="fa ${icon}"></i> ${esc(label || TYPE_LABEL[type])}</button>`).join('')}
        </div>` : ''}
      </section>`;
  }

  // One-click fields under each section: [type, label filled in, icon]
  const QUICK = [
    ['text', '', 'fa-font'], ['phone', 'Mobile number', 'fa-phone'], ['nic', 'NIC number', 'fa-id-badge'],
    ['textarea', 'Address', 'fa-location-dot'], ['date', 'Date', 'fa-calendar'], ['id_copy', 'NIC copy', 'fa-id-card'],
    ['file', 'Photo', 'fa-camera'], ['select', '', 'fa-list'],
  ];

  const findSec = sid => F.work.sections.find(s => s.id === sid);

  function bindEditor(view) {
    const nullIfEmpty = v => (v.trim() === '' ? null : v);
    view.querySelector('[data-act="back"]')?.addEventListener('click', () => go('forms'));

    view.addEventListener('input', e => {
      const t = e.target;
      if (t.dataset.b === 'name' || t.dataset.b === 'description') {
        F.work[t.dataset.b] = t.dataset.b === 'name' ? t.value : nullIfEmpty(t.value);
        if (t.dataset.b === 'name') renderSide();
        return markDirty();
      }
      const sec = t.closest('.cfe-sec') && findSec(t.closest('.cfe-sec').dataset.sid);
      if (!sec) return;
      if (t.dataset.s === 'title') { sec.title = t.value; return markDirty(); }
      if (t.dataset.s === 'add_label') { sec.add_label = nullIfEmpty(t.value); return markDirty(); }
      const f = t.closest('.jt-field') && sec.fields.find(x => x.id === t.closest('.jt-field').dataset.fid);
      if (!f) return;
      if (t.classList.contains('jt-f-label')) f.label = t.value;
      if (t.classList.contains('jt-f-options')) f.options = t.value.split(',').map(o => o.trim()).filter(Boolean);
      markDirty();
    });

    view.addEventListener('change', e => {
      const t = e.target;
      const w = F.work;
      if (t.dataset.b === 'purpose') { w.purpose = t.value; renderSide(); return rerender(); }
      if (t.dataset.b === 'is_default') { w.is_default = t.checked; if (t.checked) w.is_active = true; return rerender(); }
      if (t.dataset.b === 'is_active') { w.is_active = t.checked; if (!t.checked) w.is_default = false; return rerender(); }
      const sec = t.closest('.cfe-sec') && findSec(t.closest('.cfe-sec').dataset.sid);
      if (!sec) return;
      if (t.dataset.s === 'repeat') {
        sec.repeat = t.checked;
        if (t.checked) { sec.min = sec.min || 1; sec.max = Math.max(sec.max || 2, 2); sec.add_label = sec.add_label || 'Add another'; }
        return rerender();
      }
      if (t.dataset.s === 'min' || t.dataset.s === 'max') {
        const k = t.dataset.s;
        sec[k] = Math.max(k === 'min' ? 0 : 1, Math.min(10, parseInt(t.value, 10) || 0));
        if (sec.min > sec.max) { if (k === 'min') sec.max = sec.min; else sec.min = sec.max; }
        return rerender();
      }
      const f = t.closest('.jt-field') && sec.fields.find(x => x.id === t.closest('.jt-field').dataset.fid);
      if (!f) return;
      if (t.classList.contains('jt-f-req')) { f.required = t.checked; return markDirty(); }
      if (t.classList.contains('jt-f-type')) { changeType(f, t.value); rerender(); }
    });

    view.addEventListener('click', async e => {
      const act = e.target.closest('[data-act]')?.dataset.act;
      if (act === 'guide') { go('guide'); return; }
      const quick = e.target.closest('[data-quick]');
      if (quick) {
        if (F.work.sections.reduce((n, s) => n + s.fields.length, 0) >= (F.data.limits?.max_fields || 200)) { toast('A form can have up to 200 fields.', 'error'); return; }
        const sec = findSec(quick.closest('.cfe-sec').dataset.sid);
        const f = newField(quick.dataset.quick, { label: quick.dataset.qlabel || '' });
        sec.fields.push(f);
        F.focusField = f.id;
        rerender();
        return;
      }
      if (act === 'add-section' || act === 'add-guarantor') {
        if (F.work.sections.length >= (F.data.limits?.max_sections || 30)) { toast('A form can have up to 30 sections.', 'error'); return; }
        const sec = act === 'add-guarantor' ? guarantorSection() : newSection(`Section ${F.work.sections.length + 1}`);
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
      const si = secs.findIndex(s => s.id === e.target.closest('.cfe-sec').dataset.sid);
      const sec = secs[si];
      if (sBtn) {
        const a = sBtn.dataset.sact;
        if (a === 'add') {
          if (secs.reduce((n, s) => n + s.fields.length, 0) >= (F.data.limits?.max_fields || 200)) { toast('A form can have up to 200 fields.', 'error'); return; }
          const f = newField('text');
          sec.fields.push(f);
          F.focusField = f.id;
        } else if (a === 'up' && si > 0) {
          [secs[si - 1], secs[si]] = [secs[si], secs[si - 1]];
        } else if (a === 'down' && si < secs.length - 1) {
          [secs[si + 1], secs[si]] = [secs[si], secs[si + 1]];
        } else if (a === 'del') {
          if (sec.fields.length) {
            const ok = await appConfirm({
              title: `Remove "${sec.title || 'this section'}"?`,
              message: `The section and its ${plural(sec.fields.length, 'field')} will be removed from this form.`,
              confirmText: '<i class="fa fa-trash"></i> Remove section', icon: 'fa-trash', danger: true,
            });
            if (!ok) return;
          }
          secs.splice(si, 1);
          if (!secs.length) secs.push(newSection('Details'));
        }
        return rerender();
      }
      const fi = sec.fields.findIndex(f => f.id === fBtn.closest('.jt-field').dataset.fid);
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
        ? (F.offline ? '<i class="fa fa-wifi"></i> Offline - view only' : `<i class="fa fa-circle-info"></i> ${plural(forms().length, 'form')} - click one to change its fields`)
        : dirty ? '<i class="fa fa-circle"></i> Unsaved changes <kbd>Ctrl</kbd>+<kbd>S</kbd> to save'
          : '<i class="fa fa-circle-check"></i> All changes saved';
    }
    if (!btn) return;
    btn.style.display = editing && canEdit() ? '' : 'none';
    let st;
    let html;
    if (F.saving) { st = 'saving'; html = '<span class="bp-save-spin"></span> Saving...'; }
    else if (F.flash && !dirty) { st = 'saved'; html = '<i class="fa fa-circle-check"></i> Saved'; }
    else if (dirty) { st = 'ready'; html = '<i class="fa fa-check"></i> Save form'; }
    else { st = 'idle'; html = '<i class="fa fa-check"></i> Saved'; }
    btn.className = `po-btn-primary bp-save-btn is-${st}`;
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
    if (!canEdit()) { toast('Connect to the internet to save this form.', 'error'); return false; }
    if (!F.work.name.trim()) { showError('Give the form a name.'); return false; }
    const noOptions = F.work.sections.flatMap(s => s.fields).find(f => OPTION_TYPES.includes(f.type) && f.label.trim() && !(f.options || []).length);
    if (noOptions) { showError(`Add the options for "${noOptions.label}".`); return false; }
    // Rows left without a label are dropped, like in Job Type → Details asked
    F.work.sections.forEach(s => { s.fields = s.fields.filter(f => f.label.trim()); });
    F.saving = true;
    clearTimeout(F.flashTimer);
    F.flash = false;
    markDirty();
    const [res] = await Promise.all([API.customFormUpdate(F.editId, F.work).catch(() => ({ status: 0 })), new Promise(r => setTimeout(r, 400))]);
    F.saving = false;
    if (res.status === 200 && res.body?.data) {
      applyForm(res.body.data);
      if (res.offline) toast('No internet - form saved on this PC. It uploads when the internet is back.', 'info');
      F.flash = true;
      F.flashTimer = setTimeout(() => { F.flash = false; markDirty(); }, 2200);
      await load(); // other forms may have lost their default star
      if (isOpen() && F.view === 'edit') { renderSide(); rerender(); }
      return true;
    }
    markDirty();
    showError(res.status === 0 ? 'You are offline. Connect to the internet to save this form.' : firstError(res, 'Could not save the form.'));
    return false;
  }

  // ── Reuse in other places (Job Type → Details asked → Use a saved form) ──
  // Opens a small menu under `anchor` listing saved forms and templates.
  // Resolves with the chosen form ({ name, sections }) or null.
  // formsOnly: list only the business's saved forms (for places that link to a form by id).
  async function pick(anchor, { purpose = null, formsOnly = false } = {}) {
    document.querySelector('.cfm-pick')?.remove();
    const ok = await load();
    if (!ok) { toast('Could not load your forms. Check your internet connection.', 'error'); return null; }
    const mine = forms().filter(f => f.is_active)
      .sort((a, b) => (b.purpose === purpose) - (a.purpose === purpose) || b.is_default - a.is_default);
    const tpls = formsOnly ? [] : presets().slice().sort((a, b) => (b.purpose === purpose) - (a.purpose === purpose));
    const item = (kind, x) => `
      <button type="button" class="cfm-pick-item" data-kind="${kind}" data-key="${esc(kind === 'form' ? x.id : x.key)}">
        <i class="fa ${kind === 'form' ? (PURPOSE_ICON[x.purpose] || 'fa-file-lines') : (x.icon || 'fa-wand-magic-sparkles')}"></i>
        <span><b>${esc(x.name)}${x.is_default ? ' <i class="fa fa-star cfm-side-star"></i>' : ''}</b><small>${esc(purposeLabel(x.purpose))} - ${plural(x.field_count, 'field')}</small></span>
      </button>`;
    const menu = document.createElement('div');
    menu.className = 'cfm-pick';
    menu.innerHTML = `
      <div class="cfm-pick-title">Your forms</div>
      ${mine.map(f => item('form', f)).join('') || '<div class="cfm-pick-empty">No saved forms yet. Make them in Account menu > Custom Form Manager.</div>'}
      ${tpls.length ? `<div class="cfm-pick-title">Templates</div>${tpls.map(p => item('preset', p)).join('')}` : ''}`;
    document.body.appendChild(menu);
    const r = anchor.getBoundingClientRect();
    const mw = 320;
    menu.style.left = `${Math.max(8, Math.min(window.innerWidth - mw - 8, r.right - mw))}px`;
    const spaceBelow = window.innerHeight - r.bottom - 12;
    if (spaceBelow > 260) { menu.style.top = `${r.bottom + 6}px`; menu.style.maxHeight = `${spaceBelow}px`; }
    else { menu.style.bottom = `${window.innerHeight - r.top + 6}px`; menu.style.maxHeight = `${r.top - 12}px`; }

    return new Promise(resolve => {
      const done = val => {
        document.removeEventListener('mousedown', outside, true);
        document.removeEventListener('keydown', onKey, true);
        menu.remove();
        resolve(val);
      };
      const outside = e => { if (!menu.contains(e.target)) done(null); };
      const onKey = e => { if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); done(null); } };
      menu.addEventListener('click', e => {
        const b = e.target.closest('.cfm-pick-item');
        if (!b) return;
        const x = b.dataset.kind === 'form' ? forms().find(f => String(f.id) === b.dataset.key) : presets().find(p => p.key === b.dataset.key);
        done(x ? clone(x) : null);
      });
      setTimeout(() => {
        document.addEventListener('mousedown', outside, true);
        document.addEventListener('keydown', onKey, true);
      }, 0);
    });
  }

  // ── Wiring ────────────────────────────────────────────────────────────────
  document.getElementById('tpm-custom-forms')?.addEventListener('click', open);

  document.addEventListener('keydown', e => {
    if (!isOpen() || !(e.ctrlKey || e.metaKey) || e.key.toLowerCase() !== 's') return;
    if (document.querySelector(`#${MODAL_ID} .bp-sheet-wrap`) || $('#app-confirm-modal')?.style.display === 'flex') return;
    e.preventDefault();
    if (isDirty()) save();
  });

  // Saved forms (from the server, or the copy kept on this PC when offline).
  async function list() {
    await load();
    return clone(forms());
  }

  window.CustomForms = { open, pick, list };
})();
