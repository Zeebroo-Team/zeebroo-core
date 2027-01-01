/*
 * Repair / job orders (desktop app).
 *
 *  - Services → Jobs: every job with search (job no / customer / phone), status
 *    filters, quick status change and a detail window (price, cost, notes,
 *    advances, history, print ticket, collect at the POS).
 *  - Services → Job Types: predefined jobs (Laptop Repair, Phone Repair…) with
 *    their own intake fields, estimate, advance rule and status flow.
 *  - Services → Job Statuses: the shop's own workflow; behaviour comes from the
 *    flags (start here / ready at POS / closed / cancelled), never the name.
 *  - POS → Jobs (Alt+5): take a job in with an advance (prints a customer copy
 *    and a shop copy with the job number barcode), find jobs, and collect one:
 *    it goes into the cart and the advance comes off the bill at checkout.
 *
 * Server: /jobs/* (Modules/Service/routes/api.php). Hand-over is a normal
 * POST /online/checkout line { item_type: 'job', job_order_id }.
 *
 * Uses globals from app.js / api.js: API, $, $$, escHtml, toast, formatMoney,
 * appConfirm, activateTab, switchSvcView, switchPosMode, activeTab, renderCart,
 * renderPosTabBar, renderCartCustomer, state, _rcptMargins, _isVirtualPrinter,
 * _rcptLogoGap, _rcptLogoSize, currencyPosition, JsBarcode.
 */
(function () {
  'use strict';

  const J = {
    statuses: [],
    templates: [],
    setupAt: 0,
    canSeeCost: false,
    svc: { q: '', status: 'open', page: 1, rows: [], counts: {}, meta: { total: 0, page: 1, last_page: 1 } },
    pos: { q: '', status: 'ready', page: 1, rows: [], counts: {}, meta: { total: 0, page: 1, last_page: 1 } },
    tpl: { q: '', edit: null, fields: [], seq: 0 },
    statusEdit: null,
    intake: { from: 'services', customer: null, method: 'cash' },
    detail: null,
    payMethod: 'cash',
  };

  const STATUS_COLORS = ['#64748b', '#f59e0b', '#3b82f6', '#8b5cf6', '#10b981', '#0f766e', '#ef4444', '#94a3b8', '#ec4899', '#0ea5e9'];

  // ── Helpers ───────────────────────────────────────────────────────────────
  const esc = s => escHtml(s ?? '');
  const num = v => (v === '' || v === null || v === undefined || isNaN(parseFloat(v))) ? null : parseFloat(v);
  const r2 = n => Math.round((Number(n) || 0) * 100) / 100;
  const isEmail = v => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v);
  const money = v => (v === null || v === undefined || v === '') ? '-' : formatMoney(v);

  function firstError(res, fallback) {
    const errors = res?.body?.errors;
    const first = errors ? Object.values(errors)[0] : null;
    return (Array.isArray(first) ? first[0] : first) || res?.body?.message || fallback;
  }

  function fmtDate(iso, withTime = false) {
    if (!iso) return '-';
    const d = new Date(iso);
    if (isNaN(d)) return '-';
    return withTime
      ? d.toLocaleString([], { dateStyle: 'medium', timeStyle: 'short' })
      : d.toLocaleDateString([], { day: 'numeric', month: 'short', year: 'numeric' });
  }

  function ymd(iso) {
    if (!iso) return '';
    const d = new Date(iso);
    if (isNaN(d)) return '';
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
  }

  function pill(status) {
    if (!status) return '<span class="job-pill">No status</span>';
    return `<span class="job-pill" style="--c:${esc(status.color || '#64748b')}">${esc(status.name)}</span>`;
  }

  function estimateText(min, max) {
    if (min == null && max == null) return '-';
    if (min != null && max != null && Number(min) !== Number(max)) return `${money(min)} - ${money(max)}`;
    return money(max ?? min);
  }

  function isReady(job) {
    return !!job && !job.is_issued && !!job.status?.can_issue;
  }

  function inCart(jobId) {
    return (activeTab()?.cart || []).some(i => i._type === 'job' && i.id === jobId);
  }

  function modal(id, html, cls = '') {
    let el = document.getElementById(id);
    if (!el) {
      el = document.createElement('div');
      el.id = id;
      el.className = 'modal-overlay';
      el.style.display = 'none';
      el.addEventListener('mousedown', e => { if (e.target === el) el.style.display = 'none'; });
      document.body.appendChild(el);
    }
    el.innerHTML = `<div class="svc-new-modal-box job-modal-box ${cls}">${html}</div>`;
    el.style.display = 'flex';
    el.querySelectorAll('[data-close]').forEach(b => b.addEventListener('click', () => { el.style.display = 'none'; }));
    return el;
  }

  // macOS-style window (same shell as CRM Reports): zooms in on open, fades and
  // shrinks away on close. Esc and the full-screen button are handled globally
  // for every .mac-overlay in app.js.
  function macModal(id, html, cls = '', { animate = true } = {}) {
    let el = document.getElementById(id);
    if (!el) {
      el = document.createElement('div');
      el.id = id;
      el.className = 'modal-overlay mac-overlay';
      el.style.display = 'none';
      el.addEventListener('mousedown', e => { if (e.target === el) closeModal(id); });
      document.body.appendChild(el);
    }
    const isOpen = el.style.display !== 'none' && !el.classList.contains('mac-out');
    const bindClose = () => el.querySelectorAll('[data-mac-close], [data-mac-cancel]').forEach(b => b.addEventListener('click', () => closeModal(id)));
    const win = el.querySelector('.mac-window');
    if (!animate && isOpen && win) {
      // Re-render in place: keep the same window element so the open animation
      // does not replay (it looked like the modal closed and opened again) and
      // a full-screen window stays full screen.
      const zoomed = win.classList.contains('mac-zoomed');
      win.className = `mac-window ${cls}${zoomed ? ' mac-zoomed' : ''}`;
      win.innerHTML = html;
      if (zoomed) {
        const zb = win.querySelector('[data-mac-zoom]');
        if (zb) { zb.title = 'Exit full screen'; zb.innerHTML = '<i class="fa fa-compress"></i>'; }
      }
      bindClose();
      return el;
    }
    el.innerHTML = `<div class="mac-window ${cls}">${html}</div>`;
    bindClose();
    el.classList.remove('mac-out');
    el.style.display = 'flex';
    el.classList.remove('mac-in');
    void el.offsetWidth; // restart the open animation when reopened
    el.classList.add('mac-in');
    return el;
  }

  function closeModal(id) {
    const el = document.getElementById(id);
    if (!el || el.style.display === 'none') return;
    if (!el.classList.contains('mac-overlay')) { el.style.display = 'none'; return; }
    el.classList.remove('mac-in');
    el.classList.add('mac-out');
    setTimeout(() => {
      if (!el.classList.contains('mac-out')) return; // reopened meanwhile
      el.classList.remove('mac-out');
      el.style.display = 'none';
    }, 190);
  }

  // Left nav item + section heading shared by the mac-style editors
  function macNavItem(sec, icon, title, sub, { active = false, subId = '' } = {}) {
    return `
      <button type="button" class="crm-rep-group-btn jt-nav-item${active ? ' active' : ''}" data-sec="${sec}">
        <i class="fa ${icon}"></i>
        <span style="min-width:0">${title}<small${subId ? ` id="${subId}"` : ''}>${sub}</small></span>
      </button>`;
  }

  function macSecHead(icon, title, sub, extra = '') {
    return `
      <div class="jt-sec-head">
        <span class="jt-sec-icon"><i class="fa ${icon}"></i></span>
        <div style="flex:1;min-width:0"><h4>${title}</h4><p>${sub}</p></div>
        ${extra}
      </div>`;
  }

  // Left nav jumps to a section; the active item follows the scroll.
  function bindSectionNav(el, content) {
    const navBtns = [...el.querySelectorAll('.jt-nav-item')];
    let shown = null;
    const setActive = sec => {
      navBtns.forEach(b => b.classList.toggle('active', b.dataset.sec === sec));
      // On a phone the sections are one swipe row: keep the current one in sight
      const btn = navBtns.find(b => b.dataset.sec === sec);
      if (sec === shown || !btn || !PHONE_SCREEN.matches) return;
      shown = sec;
      let bar = btn.parentElement;
      while (bar && bar !== el && bar.scrollWidth <= bar.clientWidth + 1) bar = bar.parentElement;
      if (!bar || bar === el) return;
      const at = btn.getBoundingClientRect(), box = bar.getBoundingClientRect();
      bar.scrollLeft += at.left - box.left - (box.width - at.width) / 2;
    };
    navBtns.forEach(b => b.addEventListener('click', () => {
      const target = content.querySelector(`.jt-sec[data-sec="${b.dataset.sec}"]`);
      if (target) content.scrollTo({ top: target.offsetTop - 12, behavior: 'smooth' });
      setActive(b.dataset.sec);
    }));
    const sync = () => {
      const secs = [...content.querySelectorAll('.jt-sec')];
      const atEnd = content.scrollTop + content.clientHeight >= content.scrollHeight - 4;
      const top = content.scrollTop + 40;
      const current = atEnd ? secs[secs.length - 1] : secs.filter(s => s.offsetTop <= top).pop() || secs[0];
      if (current) setActive(current.dataset.sec);
    };
    content.addEventListener('scroll', sync);
    return sync;
  }

  function header(icon, title, sub = '') {
    return `<div class="svc-new-modal-header">
      <div class="svc-new-modal-title"><i class="fa ${icon}"></i> ${title}${sub}</div>
      <button class="svc-new-modal-close" data-close><i class="fa fa-xmark"></i></button>
    </div>`;
  }

  // ── Setup (statuses + job types) ──────────────────────────────────────────
  async function loadSetup(force = false) {
    if (!force && J.setupAt && Date.now() - J.setupAt < 60000) return;
    const [s, t] = await Promise.all([API.jobStatuses(), API.jobTemplates()]);
    if (s.status === 200) J.statuses = s.body?.data || [];
    if (t.status === 200) J.templates = t.body?.data || [];
    if (s.status === 200 && t.status === 200) J.setupAt = Date.now();
  }

  const activeStatuses = () => J.statuses.filter(s => s.is_active);
  const statusById = id => J.statuses.find(s => s.id === Number(id)) || null;

  // ── Status change (shared by the list, the detail window and the POS) ────
  async function changeStatus(job, statusId, note = '') {
    const status = statusById(statusId);
    if (!status) return null;
    const sameStatus = Number(status.id) === Number(job.job_status_id);
    // Same status with no note: nothing to do. With a note, it is added to the history.
    if (sameStatus && !note) { toast(`Job is already ${status.name}. Pick another status or type a note.`, 'info'); return null; }
    let refund = false;
    if (!sameStatus && status.is_cancelled && Number(job.advance_amount) > 0.005) {
      refund = await appConfirm({
        title: 'Give the advance back?',
        message: `Job ${job.job_number} holds an advance of ${formatMoney(job.advance_amount)}. Refund it to the customer in cash now? Choose "Keep advance" to cancel the job and refund later.`,
        confirmText: '<i class="fa fa-rotate-left"></i> Refund advance',
        cancelText: 'Keep advance',
        icon: 'fa-hand-holding-dollar',
      });
    }
    const res = await API.changeJobOrderStatus(job.id, { job_status_id: status.id, note: note || undefined, refund_advance: refund || undefined });
    if (res.status !== 200) { toast(firstError(res, 'Could not change the status'), 'error'); return null; }
    toast(sameStatus ? 'Note added' : (res.body?.message || `Job is now ${status.name}`), res.offline ? 'info' : 'success');
    return res.body?.data || null;
  }

  // ══ Services → Jobs ════════════════════════════════════════════════════════
  function svcJobsSkeleton() {
    const el = $('#svc-jobs-view');
    if (!el || el.dataset.ready) return;
    el.dataset.ready = '1';
    el.innerHTML = `
      <div class="po-toolbar">
        <div class="po-search-wrap">
          <i class="fa fa-magnifying-glass"></i>
          <input type="text" id="jobs-q" placeholder="Search job no, customer name or phone…" autocomplete="off">
        </div>
        <button class="po-add-btn cat-add-btn" id="jobs-new-btn"><i class="fa fa-plus"></i> New Job</button>
      </div>
      <div class="job-chipbar" id="jobs-chips"></div>
      <div class="cat-body">
        <table class="po-table job-table">
          <thead><tr>
            <th>Job #</th><th>Customer</th><th>Job</th><th>Status</th><th>Received</th>
            <th>Promised</th><th class="num">Advance</th><th class="num">Price</th><th style="text-align:center">Actions</th>
          </tr></thead>
          <tbody id="jobs-tbody"><tr><td colspan="9" class="inv-loading"><i class="fa fa-spinner fa-spin"></i> Loading…</td></tr></tbody>
        </table>
        <div class="po-footer" style="display:flex;align-items:center">
          <span id="jobs-count">-</span>
          <span class="job-pager">
            <button class="cat-action-btn" id="jobs-prev"><i class="fa fa-chevron-left"></i></button>
            <span id="jobs-page" style="font-size:11px;color:var(--text-muted)"></span>
            <button class="cat-action-btn" id="jobs-next"><i class="fa fa-chevron-right"></i></button>
          </span>
        </div>
      </div>`;

    let timer = null;
    $('#jobs-q').addEventListener('input', e => {
      clearTimeout(timer);
      J.svc.q = e.target.value;
      timer = setTimeout(() => { J.svc.page = 1; loadSvcJobs(); }, 350);
    });
    $('#jobs-new-btn').addEventListener('click', () => openIntake({ from: 'services' }));
    $('#jobs-prev').addEventListener('click', () => { if (J.svc.page > 1) { J.svc.page -= 1; loadSvcJobs(); } });
    $('#jobs-next').addEventListener('click', () => { if (J.svc.page < J.svc.meta.last_page) { J.svc.page += 1; loadSvcJobs(); } });
  }

  function chipsHtml(counts, current) {
    const chip = (key, label, n, color) => `<button class="job-chip${String(current) === String(key) ? ' active' : ''}" data-status="${esc(key)}">
        ${color ? `<span class="job-dot" style="background:${esc(color)}"></span>` : ''}${label}<span class="job-chip-n">${n || 0}</span></button>`;
    return [
      chip('ready', '<i class="fa fa-circle-check"></i> Ready to collect', counts.ready),
      chip('open', 'Open', counts.open),
      chip('', 'All', counts.all),
      ...activeStatuses().map(s => chip(String(s.id), esc(s.name), counts[String(s.id)], s.color)),
    ].join('');
  }

  async function loadSvcJobs() {
    svcJobsSkeleton();
    const tbody = $('#jobs-tbody');
    tbody.innerHTML = `<tr><td colspan="9" class="inv-loading"><i class="fa fa-spinner fa-spin"></i> Loading…</td></tr>`;
    await loadSetup();
    const res = await API.jobOrders(J.svc.q, J.svc.status, J.svc.page);
    if (res.status !== 200) {
      tbody.innerHTML = `<tr><td colspan="9" class="inv-loading" style="color:#ef4444"><i class="fa fa-triangle-exclamation"></i> ${esc(firstError(res, 'Failed to load jobs'))}</td></tr>`;
      return;
    }
    J.svc.rows = res.body?.data || [];
    J.svc.counts = res.body?.counts || {};
    J.svc.meta = res.body?.meta || { total: J.svc.rows.length, page: 1, last_page: 1 };
    if (res.body?.can_see_cost !== undefined) J.canSeeCost = !!res.body.can_see_cost;
    renderSvcJobs();
  }

  function renderSvcJobs() {
    const chips = $('#jobs-chips');
    chips.innerHTML = chipsHtml(J.svc.counts, J.svc.status);
    chips.querySelectorAll('.job-chip').forEach(c => c.addEventListener('click', () => {
      J.svc.status = c.dataset.status;
      J.svc.page = 1;
      loadSvcJobs();
    }));

    const { total = 0, page = 1, last_page = 1 } = J.svc.meta;
    $('#jobs-count').textContent = `${total} job${total === 1 ? '' : 's'}`;
    $('#jobs-page').textContent = last_page > 1 ? `Page ${page} of ${last_page}` : '';
    $('#jobs-prev').disabled = page <= 1;
    $('#jobs-next').disabled = page >= last_page;

    const tbody = $('#jobs-tbody');
    if (!J.svc.rows.length) {
      tbody.innerHTML = `<tr><td colspan="9" class="inv-loading" style="color:var(--text-muted)"><i class="fa fa-inbox"></i> ${J.svc.q ? 'No matching jobs' : 'No jobs here yet'}</td></tr>`;
      return;
    }

    const opts = cur => activeStatuses().map(s => `<option value="${s.id}"${s.id === cur ? ' selected' : ''}>${esc(s.name)}</option>`).join('');
    tbody.innerHTML = J.svc.rows.map(j => `
      <tr class="job-row" data-id="${j.id}">
        <td><span class="job-no">${esc(j.job_number)}</span>${j.offline ? ' <span class="job-offline-tag">Not uploaded</span>' : ''}</td>
        <td><strong>${esc(j.customer_name || '-')}</strong><div class="job-sub">${esc(j.customer_phone || '')}</div></td>
        <td>${esc(j.title)}<div class="job-sub">${esc(j.template_name || '')}</div></td>
        <td>${pill(j.status)}${j.is_issued ? `<div class="job-sub">Sale ${esc(j.sale?.sale_number || '')}</div>` : ''}</td>
        <td>${fmtDate(j.received_at)}</td>
        <td>${j.promised_at ? fmtDate(j.promised_at) : '-'}</td>
        <td class="num">${Number(j.advance_amount) > 0 ? money(j.advance_amount) : '-'}</td>
        <td class="num">${money(j.selling_price)}</td>
        <td style="text-align:center" class="job-actions-cell">
          <div style="display:flex;justify-content:center;gap:6px;align-items:center">
            ${j.is_issued ? '' : `<select class="job-status-select" data-id="${j.id}" title="Change status">${opts(j.job_status_id)}</select>`}
            ${isReady(j) ? `<button class="cat-action-btn job-collect" data-id="${j.id}" title="Collect at the POS"><i class="fa fa-cart-plus"></i></button>` : ''}
            <button class="cat-action-btn job-view-btn" data-id="${j.id}"><i class="fa fa-eye"></i> View</button>
          </div>
        </td>
      </tr>`).join('');

    tbody.querySelectorAll('.job-row').forEach(tr => tr.addEventListener('click', e => {
      if (e.target.closest('.job-actions-cell')) return;
      openDetail(Number(tr.dataset.id));
    }));
    tbody.querySelectorAll('.job-view-btn').forEach(b => b.addEventListener('click', () => openDetail(Number(b.dataset.id))));
    tbody.querySelectorAll('.job-collect').forEach(b => b.addEventListener('click', () => {
      const job = J.svc.rows.find(x => x.id === Number(b.dataset.id));
      if (job) collect(job, { goToPos: true });
    }));
    tbody.querySelectorAll('.job-status-select').forEach(sel => sel.addEventListener('change', async () => {
      const job = J.svc.rows.find(x => x.id === Number(sel.dataset.id));
      if (!job) return;
      sel.disabled = true;
      const updated = await changeStatus(job, Number(sel.value));
      sel.disabled = false;
      if (!updated) { sel.value = job.job_status_id; return; }
      loadSvcJobs();
    }));
  }

  // ══ Services → Job Types ═══════════════════════════════════════════════════
  function svcTemplatesSkeleton() {
    const el = $('#svc-job-templates-view');
    if (!el || el.dataset.ready) return;
    el.dataset.ready = '1';
    el.innerHTML = `
      <div class="po-toolbar">
        <div class="po-search-wrap">
          <i class="fa fa-magnifying-glass"></i>
          <input type="text" id="jobtpl-q" placeholder="Search job types…" autocomplete="off">
        </div>
        <span class="job-hint">Predefined jobs like Laptop Repair or Phone Repair, with the details to ask when the job comes in.</span>
        <button class="po-add-btn cat-add-btn" id="jobtpl-new-btn"><i class="fa fa-plus"></i> New Job Type</button>
      </div>
      <div class="cat-body">
        <table class="po-table job-table">
          <thead><tr>
            <th>Job type</th><th>Intake details</th><th>Estimate</th><th>Advance</th><th class="num">Price</th>
            <th>Status flow</th><th style="text-align:center">Status</th><th class="num">Jobs</th><th style="text-align:center">Actions</th>
          </tr></thead>
          <tbody id="jobtpl-tbody"></tbody>
        </table>
        <div class="po-footer"><span id="jobtpl-count">-</span></div>
      </div>`;
    $('#jobtpl-q').addEventListener('input', e => { J.tpl.q = e.target.value; renderTemplates(); });
    $('#jobtpl-new-btn').addEventListener('click', () => openTemplateModal(null));
  }

  async function loadTemplates() {
    svcTemplatesSkeleton();
    $('#jobtpl-tbody').innerHTML = `<tr><td colspan="9" class="inv-loading"><i class="fa fa-spinner fa-spin"></i> Loading…</td></tr>`;
    await loadSetup(true);
    renderTemplates();
  }

  function advanceText(t) {
    if (t.advance_type === 'fixed') return money(t.advance_value);
    if (t.advance_type === 'percent') return `${Number(t.advance_value)}% of estimate`;
    return '-';
  }

  function renderTemplates() {
    const tbody = $('#jobtpl-tbody');
    if (!tbody) return;
    const q = J.tpl.q.trim().toLowerCase();
    const list = J.templates.filter(t => !q || `${t.name} ${t.description || ''}`.toLowerCase().includes(q));
    $('#jobtpl-count').textContent = `${list.length} job type${list.length === 1 ? '' : 's'}`;
    if (!list.length) {
      tbody.innerHTML = `<tr><td colspan="9" class="inv-loading" style="color:var(--text-muted)"><i class="fa fa-clone"></i> ${J.templates.length ? 'No matching job types' : 'No job types yet. Add one, e.g. Laptop Repair.'}</td></tr>`;
      return;
    }
    tbody.innerHTML = list.map(t => `
      <tr>
        <td><strong>${esc(t.name)}</strong>${t.description ? `<div class="job-sub">${esc(t.description)}</div>` : ''}</td>
        <td>${(t.fields || []).length
          ? `${t.fields.length} field${t.fields.length === 1 ? '' : 's'}<div class="job-sub">${esc(t.fields.slice(0, 3).map(f => f.label).join(', '))}${t.fields.length > 3 ? '…' : ''}</div>`
          : '<span style="color:var(--text-muted)">-</span>'}</td>
        <td>${estimateText(t.estimate_min, t.estimate_max)}</td>
        <td>${advanceText(t)}</td>
        <td class="num">${money(t.default_price)}</td>
        <td style="font-size:11px">${t.initial_status ? pill(t.initial_status) : '<span class="job-sub">Default start</span>'}
          <i class="fa fa-arrow-right" style="color:var(--text-muted);margin:0 4px"></i>
          ${t.issue_status ? pill(t.issue_status) : '<span class="job-sub">First closed status</span>'}</td>
        <td style="text-align:center"><span class="cat-status-badge ${t.is_active ? 'cat-status-active' : 'cat-status-inactive'}">${t.is_active ? 'Active' : 'Inactive'}</span></td>
        <td class="num" style="color:var(--text-muted)">${t.jobs_count || 0}</td>
        <td style="text-align:center">
          <div style="display:flex;justify-content:center;gap:6px">
            <button class="cat-action-btn jobtpl-edit" data-id="${t.id}"><i class="fa fa-pen"></i> Edit</button>
            <button class="cat-action-btn danger jobtpl-del" data-id="${t.id}" title="Delete"><i class="fa fa-trash"></i></button>
          </div>
        </td>
      </tr>`).join('');
    tbody.querySelectorAll('.jobtpl-edit').forEach(b => b.addEventListener('click', () => openTemplateModal(J.templates.find(t => t.id === Number(b.dataset.id)))));
    tbody.querySelectorAll('.jobtpl-del').forEach(b => b.addEventListener('click', () => deleteTemplate(J.templates.find(t => t.id === Number(b.dataset.id)))));
  }

  async function deleteTemplate(t) {
    if (!t) return;
    const ok = await appConfirm({
      title: `Delete "${t.name}"?`,
      message: t.jobs_count ? `${t.jobs_count} job(s) used it. They keep all their details.` : 'This cannot be undone.',
      confirmText: '<i class="fa fa-trash"></i> Delete', danger: true, icon: 'fa-trash',
    });
    if (!ok) return;
    const res = await API.deleteJobTemplate(t.id);
    if (res.status !== 200) { toast(firstError(res, 'Could not delete the job type'), 'error'); return; }
    toast('Job type deleted', 'success');
    loadTemplates();
  }

  function statusOptions(selected, emptyLabel) {
    return `<option value="">${emptyLabel}</option>` + J.statuses.map(s =>
      `<option value="${s.id}"${Number(selected) === s.id ? ' selected' : ''}>${esc(s.name)}${s.is_active ? '' : ' (off)'}</option>`).join('');
  }

  async function openTemplateModal(t) {
    await loadSetup();
    J.tpl.edit = t || null;
    J.tpl.fields = (t?.fields || []).map(f => ({
      _id: ++J.tpl.seq, key: f.key, label: f.label, type: f.type || 'text',
      options: (f.options || []).join(', '), required: !!f.required, print: f.print !== false,
    }));

    const navItem = (sec, icon, title, sub) => macNavItem(sec, icon, title, sub,
      { active: sec === 'basics', subId: sec === 'fields' ? 'jt-nav-fields-sub' : '' });
    const secHead = macSecHead;

    const el = macModal('job-tpl-modal', `
      <div class="mac-titlebar">
        <div class="mac-title">
          <span class="mac-title-icon"><i class="fa fa-clone"></i></span>
          <div style="min-width:0">
            <div class="mac-title-main">${t ? 'Edit Job Type' : 'New Job Type'}</div>
            <div class="mac-title-sub">${t ? esc(t.name || '') : 'Set the pricing, status flow and what to ask at intake'}</div>
          </div>
        </div>
        <div class="mac-win-btns" style="margin-left:auto">
          <button type="button" class="mac-close-btn mac-zoom-btn" data-mac-zoom title="Full screen"><i class="fa fa-expand"></i></button>
          <button type="button" class="mac-close-btn" data-mac-close title="Close (Esc)"><i class="fa fa-xmark"></i></button>
        </div>
      </div>
      <div class="mac-split">
        <aside class="mac-sidebar crm-rep-side jt-side">
          <div class="crm-rep-side-scroll">
            <div class="crm-rep-side-title">Job type</div>
            <div class="crm-rep-groups">
              ${navItem('basics', 'fa-tag', 'Basics', 'Name, description and status')}
              ${navItem('pricing', 'fa-coins', 'Pricing', 'Estimate, price and advance')}
              ${navItem('flow', 'fa-diagram-project', 'Status flow', 'Start, after sale and warranty')}
            </div>
            <div class="crm-rep-side-title">Intake</div>
            <div class="crm-rep-groups">
              ${navItem('fields', 'fa-list-check', 'Details asked', '')}
            </div>
          </div>
        </aside>
        <div class="mac-detail jt-content" id="jt-content">
        <div class="svc-form-alert" id="jt-alert" style="display:none"></div>

        <section class="jt-sec" data-sec="basics">
        ${secHead('fa-tag', 'Basics', 'What staff see when they pick this job type.')}
        <div class="job-grid-2">
          <div class="svc-form-group">
            <label class="svc-form-label">Name <span class="job-req">*</span></label>
            <input type="text" id="jt-name" class="svc-form-input" placeholder="e.g. Laptop Repair" value="${esc(t?.name || '')}">
          </div>
          <div class="svc-form-group">
            <label class="svc-form-label">Description</label>
            <input type="text" id="jt-desc" class="svc-form-input" placeholder="Short note for staff" value="${esc(t?.description || '')}">
          </div>
        </div>
        <label class="jt-toggle-row">
          <span><b>Active</b><small>Shown when taking a new job in.</small></span>
          <input type="checkbox" class="mac-switch" id="jt-active"${t?.is_active === false ? '' : ' checked'}>
        </label>
        </section>

        <section class="jt-sec" data-sec="pricing">
        ${secHead('fa-coins', 'Pricing', 'Filled in for each new job. Staff can still change them per job.')}
        <div class="job-grid-3">
          <div class="svc-form-group">
            <label class="svc-form-label">Estimate from</label>
            <input type="number" min="0" step="0.01" id="jt-est-min" class="svc-form-input" placeholder="e.g. 5000" value="${t?.estimate_min ?? ''}">
          </div>
          <div class="svc-form-group">
            <label class="svc-form-label">Estimate to</label>
            <input type="number" min="0" step="0.01" id="jt-est-max" class="svc-form-input" placeholder="e.g. 10000" value="${t?.estimate_max ?? ''}">
          </div>
          <div class="svc-form-group">
            <label class="svc-form-label">Usual selling price</label>
            <input type="number" min="0" step="0.01" id="jt-price" class="svc-form-input" placeholder="Set later per job" value="${t?.default_price ?? ''}">
          </div>
        </div>
        <div class="job-grid-3">
          <div class="svc-form-group">
            <label class="svc-form-label">Advance</label>
            <select id="jt-adv-type" class="svc-form-input">
              <option value="none"${(t?.advance_type || 'none') === 'none' ? ' selected' : ''}>No advance</option>
              <option value="fixed"${t?.advance_type === 'fixed' ? ' selected' : ''}>Fixed amount</option>
              <option value="percent"${t?.advance_type === 'percent' ? ' selected' : ''}>% of the highest estimate</option>
            </select>
          </div>
          <div class="svc-form-group">
            <label class="svc-form-label" id="jt-adv-label">Advance value</label>
            <input type="number" min="0" step="0.01" id="jt-adv-value" class="svc-form-input" value="${t?.advance_value ?? ''}">
          </div>
          <div class="svc-form-group">
            <label class="svc-form-label">Usual job cost</label>
            <input type="number" min="0" step="0.01" id="jt-cost" class="svc-form-input" placeholder="Parts + labour" value="${t?.default_cost ?? ''}">
          </div>
        </div>
        </section>

        <section class="jt-sec" data-sec="flow">
        ${secHead('fa-diagram-project', 'Status flow', 'Where a job starts, and where it moves once it is sold at the POS.')}
        <div class="job-grid-3">
          <div class="svc-form-group">
            <label class="svc-form-label">New jobs start in</label>
            <select id="jt-initial" class="svc-form-input">${statusOptions(t?.initial_status_id, 'The default start status')}</select>
          </div>
          <div class="svc-form-group">
            <label class="svc-form-label">After the POS sale, move to</label>
            <select id="jt-issue" class="svc-form-input">${statusOptions(t?.issue_status_id, 'The first closed status')}</select>
          </div>
          <div class="svc-form-group">
            <label class="svc-form-label">Warranty (days)</label>
            <input type="number" min="0" step="1" id="jt-warranty" class="svc-form-input" placeholder="None" value="${t?.warranty_days ?? ''}">
          </div>
        </div>
        </section>

        <section class="jt-sec" data-sec="fields">
        <div class="jt-sec-head">
          <span class="jt-sec-icon"><i class="fa fa-list-check"></i></span>
          <div style="flex:1"><h4>Details asked at intake</h4><p>e.g. Brand, Model, Serial / IMEI, Password, Accessories received, Condition.</p></div>
          ${window.CustomForms?.pick ? '<button type="button" class="po-btn-ghost" id="jt-use-form" title="Copy the fields of a form from the Custom Form Manager"><i class="fa fa-file-import"></i> Use a saved form</button>' : ''}
          <button type="button" class="po-btn-ghost" id="jt-add-field"><i class="fa fa-plus"></i> Add field</button>
        </div>
        <div id="jt-fields"></div>
        </section>
        </div>
      </div>
      <div class="po-aim-footer mac-footer jt-footer">
        <span class="jt-foot-note"><i class="fa fa-circle-info"></i> Changes apply to new jobs. Jobs already taken in keep their details.</span>
        <button type="button" class="po-btn-ghost" data-mac-cancel>Cancel</button>
        <button type="button" class="po-btn-primary" id="jt-save"><i class="fa fa-check"></i> ${t ? 'Save Job Type' : 'Create Job Type'}</button>
      </div>`, 'jt-window');

    bindSectionNav(el, $('#jt-content'));

    const syncAdv = () => {
      const type = $('#jt-adv-type').value;
      $('#jt-adv-value').disabled = type === 'none';
      $('#jt-adv-label').textContent = type === 'percent' ? 'Advance %' : 'Advance amount';
    };
    $('#jt-adv-type').addEventListener('change', syncAdv);
    syncAdv();
    $('#jt-add-field').addEventListener('click', addTemplateField);
    $('#jt-use-form')?.addEventListener('click', e => useSavedForm(e.currentTarget));
    $('#jt-save').addEventListener('click', saveTemplate);
    renderTemplateFields();
    setTimeout(() => $('#jt-name')?.focus(), 40);
  }

  // Copies the fields of a Custom Form Manager form (js/custom-forms.js) into the intake table.
  // Intake takes text, long text, dropdown, choice buttons, number, date and yes / no:
  // NIC, phone and email become text, amount becomes number. Photo / NIC copy fields are skipped.
  const FORM_TYPE_TO_JOB = {
    text: 'text', textarea: 'textarea', select: 'select', radio: 'radio', number: 'number', date: 'date',
    amount: 'number', yesno: 'checkbox', phone: 'text', email: 'text', nic: 'text', checkbox: 'text',
  };
  const MAX_JOB_FIELDS = 40;

  async function useSavedForm(btn) {
    const form = await window.CustomForms.pick(btn, { purpose: 'job' });
    if (!form) return;
    const fs = J.tpl.fields;
    const taken = new Set(fs.map(f => f.label.trim().toLowerCase()).filter(Boolean));
    const sections = (form.sections || []).filter(s => (s.fields || []).length);
    let added = 0;
    let skipped = 0;
    let full = false;
    sections.forEach(s => {
      (s.fields || []).forEach(f => {
        const type = FORM_TYPE_TO_JOB[f.type];
        if (!type || !String(f.label || '').trim()) { if (f.type !== 'heading') skipped++; return; }
        // Same label twice (e.g. customer and guarantor "Full name"): name it after its section
        let label = f.label.trim();
        if (taken.has(label.toLowerCase())) label = `${s.title} - ${label}`;
        if (taken.has(label.toLowerCase())) return;
        if (fs.length >= MAX_JOB_FIELDS) { full = true; return; }
        taken.add(label.toLowerCase());
        const options = type === 'select' || type === 'radio' ? (f.options || []).join(', ') : '';
        fs.push({ _id: ++J.tpl.seq, key: '', label, type, options, required: !!f.required, print: true });
        added++;
      });
    });
    renderTemplateFields();
    if (!added) { toast(full ? `A job type can ask up to ${MAX_JOB_FIELDS} details.` : 'Every field of that form is already here.', 'info'); return; }
    const notes = [];
    if (skipped) notes.push(`${skipped} photo / NIC copy field${skipped === 1 ? ' was' : 's were'} skipped (job details take text only)`);
    if (full) notes.push(`the list is full at ${MAX_JOB_FIELDS}`);
    toast(`Added ${added} field${added === 1 ? '' : 's'} from "${form.name}"${notes.length ? ` - ${notes.join(', ')}` : ''}. Remove any you do not need.`, 'info');
    setTimeout(() => $('#jt-fields .jt-field:last-child')?.scrollIntoView({ behavior: 'smooth', block: 'nearest' }), 30);
  }

  function addTemplateField() {
    J.tpl.fields.push({ _id: ++J.tpl.seq, key: '', label: '', type: 'text', options: '', required: false, print: true });
    J.tpl.justAdded = J.tpl.seq;
    renderTemplateFields();
    setTimeout(() => [...document.querySelectorAll('#jt-fields .jt-f-label')].pop()?.focus(), 30);
  }

  function renderTemplateFields() {
    const box = $('#jt-fields');
    if (!box) return;
    const fs = J.tpl.fields;
    const sub = $('#jt-nav-fields-sub');
    if (sub) {
      const printed = fs.filter(f => f.print).length;
      sub.textContent = fs.length ? `${fs.length} field${fs.length === 1 ? '' : 's'} - ${printed} on the bill` : 'No fields yet';
    }
    // With no fields the chooser below asks how to start, so the header buttons stay hidden
    const useBtn = $('#jt-use-form');
    const addBtn = $('#jt-add-field');
    if (useBtn) useBtn.style.display = fs.length ? '' : 'none';
    if (addBtn) addBtn.style.display = fs.length ? '' : 'none';
    if (!fs.length) {
      const canPick = !!window.CustomForms?.pick;
      box.innerHTML = `<div class="jt-fields-choose">
        <div class="jt-fields-choose-title">How do you want to set the details asked?</div>
        <div class="jt-fields-choose-sub">Every job still has the customer, problem and notes. Add fields for anything else you ask at the counter.</div>
        <div class="jt-fields-choose-grid">
          ${canPick ? `<button type="button" class="jt-choice" data-jt-choice="form">
            <span class="jt-choice-icon"><i class="fa fa-file-import"></i></span>
            <b>Use a saved form</b>
            <small>Pick a form from the Custom Form Manager or a template. You can change the fields after.</small>
          </button>` : ''}
          <button type="button" class="jt-choice" data-jt-choice="new">
            <span class="jt-choice-icon"><i class="fa fa-plus"></i></span>
            <b>Add fields yourself</b>
            <small>Start empty and add each detail staff should ask at intake.</small>
          </button>
        </div>
      </div>`;
      box.querySelector('[data-jt-choice="form"]')?.addEventListener('click', e => useSavedForm(e.currentTarget));
      box.querySelector('[data-jt-choice="new"]')?.addEventListener('click', addTemplateField);
      return;
    }
    const types = [['text', 'Text'], ['textarea', 'Long text'], ['select', 'Dropdown'], ['radio', 'Choice buttons'], ['number', 'Number'], ['date', 'Date'], ['checkbox', 'Yes / No']];
    box.innerHTML = `
      <div class="jt-fields-table">
        <div class="jt-fields-head">
          <span>#</span><span>Type</span><span>Label</span>
          <span class="c">Required</span>
          <span class="c" title="Show this detail on the printed job ticket">Print on bill</span>
          <span></span>
        </div>
        ${fs.map((f, i) => `
        <div class="jt-field${f._id === J.tpl.justAdded ? ' jt-new' : ''}" data-id="${f._id}">
          <div class="jt-field-line">
            <span class="jt-field-no">${i + 1}</span>
            <select class="svc-form-input jt-f-type">${types.map(([v, l]) => `<option value="${v}"${f.type === v ? ' selected' : ''}>${l}</option>`).join('')}</select>
            <input type="text" class="svc-form-input jt-f-label" placeholder="Label, e.g. Serial / IMEI" value="${esc(f.label)}">
            <span class="jt-f-cap">Required</span><input type="checkbox" class="mac-switch jt-f-req c" title="Staff must fill this in"${f.required ? ' checked' : ''}>
            <span class="jt-f-cap">Print on bill</span><input type="checkbox" class="mac-switch jt-f-print c" title="Show this detail on the printed job ticket"${f.print ? ' checked' : ''}>
            <div class="jt-field-actions">
              <button type="button" class="job-icon-btn jt-f-up" title="Move up"${i === 0 ? ' disabled' : ''}><i class="fa fa-arrow-up"></i></button>
              <button type="button" class="job-icon-btn jt-f-down" title="Move down"${i === fs.length - 1 ? ' disabled' : ''}><i class="fa fa-arrow-down"></i></button>
              <button type="button" class="job-icon-btn danger jt-f-del" title="Remove"><i class="fa fa-trash"></i></button>
            </div>
          </div>
          <input type="text" class="svc-form-input jt-f-options" placeholder="Options, comma separated (e.g. Charger, Bag, Battery)"
            style="display:${f.type === 'select' || f.type === 'radio' ? '' : 'none'}" value="${esc(f.options)}">
        </div>`).join('')}
      </div>`;

    J.tpl.justAdded = null;
    box.querySelectorAll('.jt-field').forEach(row => {
      const f = fs.find(x => x._id === Number(row.dataset.id));
      const idx = fs.indexOf(f);
      row.querySelector('.jt-f-type').addEventListener('change', e => { f.type = e.target.value; renderTemplateFields(); });
      row.querySelector('.jt-f-label').addEventListener('input', e => { f.label = e.target.value; });
      row.querySelector('.jt-f-req').addEventListener('change', e => { f.required = e.target.checked; });
      row.querySelector('.jt-f-print').addEventListener('change', e => {
        f.print = e.target.checked;
        const s = $('#jt-nav-fields-sub');
        if (s) s.textContent = `${fs.length} field${fs.length === 1 ? '' : 's'} - ${fs.filter(x => x.print).length} on the bill`;
      });
      row.querySelector('.jt-f-options').addEventListener('input', e => { f.options = e.target.value; });
      row.querySelector('.jt-f-del').addEventListener('click', () => { fs.splice(idx, 1); renderTemplateFields(); });
      row.querySelector('.jt-f-up').addEventListener('click', () => { if (idx > 0) { [fs[idx - 1], fs[idx]] = [fs[idx], fs[idx - 1]]; renderTemplateFields(); } });
      row.querySelector('.jt-f-down').addEventListener('click', () => { if (idx < fs.length - 1) { [fs[idx + 1], fs[idx]] = [fs[idx], fs[idx + 1]]; renderTemplateFields(); } });
    });
  }

  async function saveTemplate() {
    const alertEl = $('#jt-alert');
    const name = $('#jt-name').value.trim();
    if (!name) { showAlert(alertEl, 'Enter a name for the job type.'); $('#jt-name').focus(); return; }
    const badField = J.tpl.fields.find(f => (f.type === 'select' || f.type === 'radio') && f.label.trim() && !f.options.trim());
    if (badField) {
      showAlert(alertEl, `Add the options for "${badField.label}".`);
      $('#jt-content')?.scrollTo({ top: 0, behavior: 'smooth' });
      return;
    }

    const body = {
      name,
      description: $('#jt-desc').value.trim() || null,
      estimate_min: num($('#jt-est-min').value),
      estimate_max: num($('#jt-est-max').value),
      default_price: num($('#jt-price').value),
      default_cost: num($('#jt-cost').value),
      advance_type: $('#jt-adv-type').value,
      advance_value: num($('#jt-adv-value').value) ?? 0,
      initial_status_id: num($('#jt-initial').value),
      issue_status_id: num($('#jt-issue').value),
      warranty_days: num($('#jt-warranty').value),
      is_active: $('#jt-active').checked,
      fields: J.tpl.fields.filter(f => f.label.trim()).map(f => ({
        key: f.key || undefined, label: f.label.trim(), type: f.type, required: f.required, print: f.print,
        options: (f.type === 'select' || f.type === 'radio') ? f.options.split(',').map(o => o.trim()).filter(Boolean) : [],
      })),
    };

    const btn = $('#jt-save');
    btn.disabled = true;
    const res = J.tpl.edit ? await API.updateJobTemplate(J.tpl.edit.id, body) : await API.createJobTemplate(body);
    btn.disabled = false;
    if (res.status !== 200 && res.status !== 201) {
      showAlert(alertEl, firstError(res, 'Could not save the job type'));
      $('#jt-content')?.scrollTo({ top: 0, behavior: 'smooth' });
      return;
    }
    closeModal('job-tpl-modal');
    toast(res.body?.message || 'Job type saved', res.offline ? 'info' : 'success');
    J.setupAt = 0;
    loadTemplates();
  }

  // ══ Services → Job Statuses ════════════════════════════════════════════════
  function svcStatusesSkeleton() {
    const el = $('#svc-job-statuses-view');
    if (!el || el.dataset.ready) return;
    el.dataset.ready = '1';
    el.innerHTML = `
      <div class="po-toolbar">
        <span class="job-hint" style="padding-left:4px">Your job workflow, in order. Rename them freely: what each status does comes from its settings.</span>
        <button class="po-add-btn cat-add-btn" id="jobst-new-btn" style="margin-left:auto"><i class="fa fa-plus"></i> New Status</button>
      </div>
      <div class="jobst-flow" id="jobst-flow" style="display:none"></div>
      <div class="cat-body">
        <table class="po-table job-table jobst-table">
          <thead><tr>
            <th style="width:120px">Order</th><th style="width:26%">Status</th><th>What it does</th>
            <th style="width:90px;text-align:center">Active</th><th class="num" style="width:70px">Jobs</th><th style="width:150px;text-align:right">Actions</th>
          </tr></thead>
          <tbody id="jobst-tbody"></tbody>
        </table>
        <div class="po-footer"><span id="jobst-count">-</span></div>
      </div>`;
    $('#jobst-new-btn').addEventListener('click', () => openStatusModal(null));
  }

  async function loadStatuses() {
    svcStatusesSkeleton();
    $('#jobst-tbody').innerHTML = `<tr><td colspan="6" class="inv-loading"><i class="fa fa-spinner fa-spin"></i> Loading…</td></tr>`;
    await loadSetup(true);
    renderStatuses();
  }

  function flagsHtml(s) {
    const out = [];
    if (s.is_initial) out.push('<span class="job-flag start">New jobs start here</span>');
    if (s.can_issue) out.push('<span class="job-flag ready">Ready to collect at POS</span>');
    if (s.is_cancelled) out.push('<span class="job-flag cancel">Cancelled</span>');
    else if (s.is_closed) out.push('<span class="job-flag closed">Closed</span>');
    if (!out.length) out.push('<span class="job-flag">In progress</span>');
    return out.join('');
  }

  function renderStatuses() {
    const tbody = $('#jobst-tbody');
    if (!tbody) return;
    const list = J.statuses;
    $('#jobst-count').textContent = `${list.length} status${list.length === 1 ? '' : 'es'}`;

    // The workflow at a glance: active statuses in order, joined by arrows
    const flow = $('#jobst-flow');
    if (flow) {
      const on = list.filter(s => s.is_active);
      flow.innerHTML = on.length
        ? `<span class="jobst-flow-label">Flow</span>${on.map(s => pill(s)).join('<i class="fa fa-chevron-right jobst-flow-arrow"></i>')}`
        : '';
      flow.style.display = on.length ? '' : 'none';
    }

    tbody.innerHTML = list.map((s, i) => `
      <tr class="${s.is_active ? '' : 'jobst-off'}">
        <td>
          <div class="jobst-order">
            <span class="jobst-step">${i + 1}</span>
            <span class="jobst-move">
              <button class="job-icon-btn jobst-up" data-i="${i}" title="Move up"${i === 0 ? ' disabled' : ''}><i class="fa fa-chevron-up"></i></button>
              <button class="job-icon-btn jobst-down" data-i="${i}" title="Move down"${i === list.length - 1 ? ' disabled' : ''}><i class="fa fa-chevron-down"></i></button>
            </span>
          </div>
        </td>
        <td>${pill(s)}</td>
        <td>${flagsHtml(s)}</td>
        <td style="text-align:center"><span class="cat-status-badge ${s.is_active ? 'cat-status-active' : 'cat-status-inactive'}">${s.is_active ? 'Active' : 'Off'}</span></td>
        <td class="num"><span class="jobst-count${s.jobs_count ? ' has' : ''}">${s.jobs_count || 0}</span></td>
        <td style="text-align:right">
          <div style="display:inline-flex;gap:6px">
            <button class="cat-action-btn jobst-edit" data-id="${s.id}"><i class="fa fa-pen"></i> Edit</button>
            <button class="cat-action-btn danger jobst-del" data-id="${s.id}" title="Delete"><i class="fa fa-trash"></i></button>
          </div>
        </td>
      </tr>`).join('');

    const move = async (i, d) => {
      const ids = list.map(s => s.id);
      [ids[i], ids[i + d]] = [ids[i + d], ids[i]];
      const res = await API.reorderJobStatuses(ids);
      if (res.status !== 200) { toast(firstError(res, 'Could not save the order'), 'error'); return; }
      J.statuses = res.body?.data || J.statuses;
      renderStatuses();
    };
    tbody.querySelectorAll('.jobst-up').forEach(b => b.addEventListener('click', () => move(Number(b.dataset.i), -1)));
    tbody.querySelectorAll('.jobst-down').forEach(b => b.addEventListener('click', () => move(Number(b.dataset.i), 1)));
    tbody.querySelectorAll('.jobst-edit').forEach(b => b.addEventListener('click', () => openStatusModal(statusById(b.dataset.id))));    tbody.querySelectorAll('.jobst-del').forEach(b => b.addEventListener('click', async () => {
      const s = statusById(b.dataset.id);
      if (!s) return;
      if (s.jobs_count) {
        toast(`${s.jobs_count} job(s) use "${s.name}". Move them first, or turn the status off instead.`, 'error');
        return;
      }
      const ok = await appConfirm({ title: `Delete "${s.name}"?`, message: 'This cannot be undone.', confirmText: '<i class="fa fa-trash"></i> Delete', danger: true, icon: 'fa-trash' });
      if (!ok) return;
      const res = await API.deleteJobStatus(s.id);
      if (res.status !== 200) { toast(firstError(res, 'Could not delete the status'), 'error'); return; }
      toast('Status deleted', 'success');
      loadStatuses();
    }));
  }

  function openStatusModal(s) {
    J.statusEdit = s || null;
    const color = s?.color || STATUS_COLORS[J.statuses.length % STATUS_COLORS.length];
    // System Settings style row: icon, title + help, switch on the right
    const row = (id, on, icon, tone, title, help) => `
      <label class="jst-row">
        <span class="jst-row-icon ${tone}"><i class="fa ${icon}"></i></span>
        <span class="jst-row-text"><b>${title}</b><small>${help}</small></span>
        <input type="checkbox" class="mac-switch" id="${id}"${on ? ' checked' : ''}>
      </label>`;

    macModal('job-status-modal', `
      <div class="mac-titlebar">
        <div class="mac-title">
          <span class="mac-title-icon"><i class="fa fa-list-ol"></i></span>
          <div style="min-width:0">
            <div class="mac-title-main">${s ? 'Edit Status' : 'New Status'}</div>
            <div class="mac-title-sub">${s ? esc(s.name || '') : 'A step in your repair job workflow'}</div>
          </div>
        </div>
        <div class="mac-win-btns" style="margin-left:auto">
          <button type="button" class="mac-close-btn" data-mac-close title="Close (Esc)"><i class="fa fa-xmark"></i></button>
        </div>
      </div>
      <div class="mac-scroll jst-body">
        <div class="svc-form-alert" id="js-alert" style="display:none"></div>

        <div class="jst-preview">
          <span class="jst-preview-label">Preview</span>
          <span class="job-pill jst-preview-pill" id="js-preview" style="--c:${esc(color)}">${esc(s?.name || 'New status')}</span>
        </div>

        <div class="jt-sec">
          <div class="svc-form-group">
            <label class="svc-form-label">Name <span class="job-req">*</span></label>
            <input type="text" id="js-name" class="svc-form-input" placeholder="e.g. Waiting for Parts" value="${esc(s?.name || '')}">
          </div>
          <div class="svc-form-group">
            <label class="svc-form-label">Colour</label>
            <div class="job-swatches jst-swatches" id="js-swatches">
              ${STATUS_COLORS.map(c => `<button type="button" class="job-swatch${c === color ? ' active' : ''}" data-c="${c}" style="--sw:${c}" title="${c}"></button>`).join('')}
              <label class="jst-custom-color" title="Pick any colour">
                <input type="color" id="js-color" value="${esc(color)}">
                <i class="fa fa-eye-dropper"></i>
              </label>
            </div>
          </div>
        </div>

        <div class="jst-group-title">What it does</div>
        <div class="jst-group">
          ${row('js-initial', s?.is_initial, 'fa-flag', 'blue', 'New jobs start here', 'Used when a job type does not choose its own start status.')}
          ${row('js-issue', s?.can_issue, 'fa-cash-register', 'green', 'Ready to collect at the POS', 'Jobs in this status show under "Ready to collect" and can be handed over and paid.')}
          ${row('js-closed', s?.is_closed, 'fa-circle-check', 'teal', 'Closed', 'The job is finished (e.g. Delivered). It leaves the open job lists.')}
          ${row('js-cancelled', s?.is_cancelled, 'fa-ban', 'red', 'Cancelled', 'The job is not charged. Its advance can be refunded when moved here.')}
        </div>

        <div class="jst-group">
          ${row('js-active', s ? s.is_active : true, 'fa-power-off', 'gray', 'Active', 'Turned off statuses are hidden from the status lists.')}
        </div>
      </div>
      <div class="po-aim-footer mac-footer jt-footer">
        <button type="button" class="po-btn-ghost" data-mac-cancel>Cancel</button>
        <button type="button" class="po-btn-primary" id="js-save"><i class="fa fa-check"></i> ${s ? 'Save Status' : 'Create Status'}</button>
      </div>`, 'jt-window jst-window');

    // Live preview of the pill as it will look in the lists
    const syncPreview = () => {
      const pv = $('#js-preview');
      if (!pv) return;
      pv.textContent = $('#js-name').value.trim() || 'New status';
      pv.style.setProperty('--c', $('#js-color').value);
    };
    $('#js-name').addEventListener('input', syncPreview);
    $$('#js-swatches .job-swatch').forEach(sw => sw.addEventListener('click', () => {
      $$('#js-swatches .job-swatch').forEach(x => x.classList.toggle('active', x === sw));
      $('#js-color').value = sw.dataset.c;
      syncPreview();
    }));
    $('#js-color').addEventListener('input', () => {
      $$('#js-swatches .job-swatch').forEach(x => x.classList.remove('active'));
      syncPreview();
    });
    // Cancelled is always closed and never ready at the POS
    $('#js-cancelled').addEventListener('change', e => {
      if (e.target.checked) { $('#js-closed').checked = true; $('#js-issue').checked = false; $('#js-initial').checked = false; }
    });
    $('#js-save').addEventListener('click', saveStatus);
    setTimeout(() => $('#js-name')?.focus(), 40);
  }

  async function saveStatus() {
    const name = $('#js-name').value.trim();
    if (!name) { showAlert($('#js-alert'), 'Enter a name for the status.'); return; }
    const body = {
      name,
      color: $('#js-color').value,
      is_initial: $('#js-initial').checked,
      can_issue: $('#js-issue').checked,
      is_closed: $('#js-closed').checked,
      is_cancelled: $('#js-cancelled').checked,
      is_active: $('#js-active').checked,
    };
    const btn = $('#js-save');
    btn.disabled = true;
    const res = J.statusEdit ? await API.updateJobStatus(J.statusEdit.id, body) : await API.createJobStatus(body);
    btn.disabled = false;
    if (res.status !== 200 && res.status !== 201) { showAlert($('#js-alert'), firstError(res, 'Could not save the status')); return; }
    closeModal('job-status-modal');
    toast(res.body?.message || 'Status saved', res.offline ? 'info' : 'success');
    J.setupAt = 0;
    loadStatuses();
  }

  // ══ Intake (new job) ═══════════════════════════════════════════════════════
  async function openIntake({ from = 'services' } = {}) {
    await loadSetup();
    J.intake = { from, customer: null, method: 'cash' };
    const posCustomer = from === 'pos' ? activeTab()?._customer : null;
    const templates = J.templates.filter(t => t.is_active);

    modal('job-intake-modal', `
      ${header('fa-toolbox', 'New Job')}
      <div class="svc-new-modal-body ji-body">
        <div class="svc-form-alert" id="ji-alert" style="display:none"></div>
        <div class="ji-cols">
          <div class="ji-main">
            <div class="job-grid-2">
              <div class="svc-form-group">
                <label class="svc-form-label">Job type</label>
                <select id="ji-template" class="svc-form-input">
                  ${templates.map(t => `<option value="${t.id}">${esc(t.name)}</option>`).join('')}
                  <option value="">Other (no job type)</option>
                </select>
                ${templates.length ? '' : '<div class="job-help">Tip: add job types under Services → Job Types to ask the right details every time.</div>'}
              </div>
              <div class="svc-form-group">
                <label class="svc-form-label">Item / job title <span class="job-req">*</span></label>
                <input type="text" id="ji-title" class="svc-form-input" placeholder="e.g. Dell Inspiron 15 - no power">
              </div>
            </div>

            <div class="svc-form-group">
              <label class="svc-form-label">Customer</label>
              <div class="job-cust-wrap" id="ji-cust-wrap">
                <div id="ji-cust-picked" style="display:none"></div>
                <div id="ji-cust-search" class="ji-cust-search">
                  <input type="text" id="ji-cust-q" class="svc-form-input" placeholder="Search by name or phone…" autocomplete="off">
                  <button type="button" class="ji-link-btn" id="ji-cust-new"><i class="fa fa-plus"></i> New customer</button>
                </div>
                <div class="job-cust-results" id="ji-cust-results" style="display:none"></div>
              </div>
            </div>

            <div id="ji-fields-wrap" class="ji-block">
              <div class="ji-sec">Item details</div>
              <div class="job-grid-2" id="ji-fields"></div>
            </div>

            <div class="job-grid-2 ji-block">
              <div class="svc-form-group">
                <label class="svc-form-label">Problem / customer request</label>
                <textarea id="ji-problem" class="svc-form-input svc-form-textarea" rows="3" placeholder="What the customer says is wrong, what to do"></textarea>
              </div>
              <div class="svc-form-group">
                <label class="svc-form-label">Remark</label>
                <textarea id="ji-remark" class="svc-form-input svc-form-textarea" rows="3" placeholder="Item condition, e.g. screen cracked, scratches"></textarea>
              </div>
            </div>
          </div>

          <aside class="ji-side">
            <div class="ji-sec">Estimate &amp; payment</div>
            <div class="job-grid-2">
              <div class="svc-form-group">
                <label class="svc-form-label">Estimate from</label>
                <input type="number" min="0" step="0.01" id="ji-est-min" class="svc-form-input" placeholder="0.00">
              </div>
              <div class="svc-form-group">
                <label class="svc-form-label">Estimate to</label>
                <input type="number" min="0" step="0.01" id="ji-est-max" class="svc-form-input" placeholder="0.00">
              </div>
            </div>
            <div class="svc-form-group">
              <label class="svc-form-label">Selling price (if known)</label>
              <input type="number" min="0" step="0.01" id="ji-price" class="svc-form-input" placeholder="Set when finished">
            </div>
            <div class="svc-form-group">
              <label class="svc-form-label">Promised by</label>
              <input type="date" id="ji-promised" class="svc-form-input">
            </div>
            <div class="ji-divider"></div>
            <div class="svc-form-group">
              <label class="svc-form-label">Advance received</label>
              <input type="number" min="0" step="0.01" id="ji-advance" class="svc-form-input" placeholder="0.00">
            </div>
            <div class="job-seg" id="ji-method">
              <button type="button" data-m="cash" class="active"><i class="fa fa-money-bill"></i> Cash</button>
              <button type="button" data-m="card"><i class="fa fa-credit-card"></i> Card</button>
            </div>
          </aside>
        </div>
      </div>
      <div class="svc-new-modal-footer ji-footer">
        <label class="ji-print" title="A customer copy and a shop copy, each with the job number and barcode">
          <input type="checkbox" id="ji-print" checked> Print job tickets
        </label>
        <button class="svc-form-btn svc-form-btn--ghost" data-close>Cancel</button>
        <button class="svc-form-btn svc-form-btn--primary" id="ji-save"><i class="fa fa-check"></i> Create Job</button>
      </div>`, 'intake');

    $('#ji-template').addEventListener('change', applyIntakeTemplate);
    $$('#ji-method button').forEach(b => b.addEventListener('click', () => {
      J.intake.method = b.dataset.m;
      $$('#ji-method button').forEach(x => x.classList.toggle('active', x === b));
    }));
    $('#ji-cust-new').addEventListener('click', () => openNewCustomer(''));
    wireCustomerSearch();
    $('#ji-save').addEventListener('click', saveIntake);
    applyIntakeTemplate();
    if (posCustomer?.id) pickCustomer(posCustomer);
    setTimeout(() => (posCustomer ? $('#ji-title') : $('#ji-cust-q'))?.focus(), 50);
  }

  function intakeTemplate() {
    return J.templates.find(t => t.id === Number($('#ji-template')?.value)) || null;
  }

  function applyIntakeTemplate() {
    const t = intakeTemplate();
    // The job type's name fills the title, unless the cashier already typed one
    const titleEl = $('#ji-title');
    if (!titleEl.value.trim() || titleEl.value === J.intake.autoTitle) {
      titleEl.value = t?.name || '';
      J.intake.autoTitle = titleEl.value;
    }
    $('#ji-est-min').value = t?.estimate_min ?? '';
    $('#ji-est-max').value = t?.estimate_max ?? '';
    $('#ji-price').value = t?.default_price ?? '';
    $('#ji-advance').value = t && t.suggested_advance > 0 ? t.suggested_advance : '';

    const fields = t?.fields || [];
    $('#ji-fields-wrap').style.display = fields.length ? '' : 'none';
    $('#ji-fields').innerHTML = fields.map(f => {
      const key = esc(f.key);
      const label = `${esc(f.label)}${f.required ? ' <span class="job-req">*</span>' : ''}`;
      const wide = f.type === 'textarea' ? ' style="grid-column:1/-1"' : '';
      let input;
      if (f.type === 'textarea') input = `<textarea class="svc-form-input svc-form-textarea ji-f" data-key="${key}" rows="2"></textarea>`;
      else if (f.type === 'select') input = `<select class="svc-form-input ji-f" data-key="${key}"><option value="">Select…</option>${(f.options || []).map(o => `<option>${esc(o)}</option>`).join('')}</select>`;
      else if (f.type === 'radio') input = `<div style="display:flex;gap:12px;flex-wrap:wrap">${(f.options || []).map(o => `<label style="font-size:12.5px;display:flex;gap:5px;align-items:center"><input type="radio" name="ji_${key}" class="ji-f-radio" data-key="${key}" value="${esc(o)}"> ${esc(o)}</label>`).join('')}</div>`;
      else if (f.type === 'checkbox') input = `<label style="font-size:12.5px;display:flex;gap:6px;align-items:center"><input type="checkbox" class="ji-f-check" data-key="${key}"> Yes</label>`;
      else input = `<input type="${f.type === 'number' ? 'number' : f.type === 'date' ? 'date' : 'text'}" class="svc-form-input ji-f" data-key="${key}">`;
      return `<div class="svc-form-group"${wide}><label class="svc-form-label">${label}</label>${input}</div>`;
    }).join('');
  }

  function intakeValues() {
    const t = intakeTemplate();
    const values = [];
    const missing = [];
    for (const f of t?.fields || []) {
      let value = '';
      if (f.type === 'checkbox') value = $(`#ji-fields .ji-f-check[data-key="${CSS.escape(f.key)}"]`)?.checked ? 'Yes' : 'No';
      else if (f.type === 'radio') value = $(`#ji-fields input[name="ji_${CSS.escape(f.key)}"]:checked`)?.value || '';
      else value = ($(`#ji-fields .ji-f[data-key="${CSS.escape(f.key)}"]`)?.value || '').trim();
      if (f.required && f.type !== 'checkbox' && !value) missing.push(f.label);
      values.push({ key: f.key, label: f.label, type: f.type, value, print: f.print !== false });
    }
    return { values, missing };
  }

  function wireCustomerSearch() {
    const input = $('#ji-cust-q');
    const box = $('#ji-cust-results');
    let timer = null;
    input.addEventListener('input', () => {
      clearTimeout(timer);
      const q = input.value.trim();
      if (q.length < 2) { box.style.display = 'none'; return; }
      timer = setTimeout(async () => {
        const res = await API.customers(q, 1);
        const list = (res.status === 200 ? (res.body?.data || []) : []).slice(0, 8);
        box.innerHTML = list.length
          ? list.map(c => `<div class="job-cust-item" data-id="${c.id}"><b>${esc(c.name)}</b><span>${esc(c.phone || '')}</span></div>`).join('')
          : `<div class="job-cust-item" data-none><span><i class="fa fa-user-plus"></i> No customer found. Click to add "${esc(q)}" as a new customer.</span></div>`;
        box.style.display = '';
        box.querySelectorAll('.job-cust-item[data-id]').forEach(row => row.addEventListener('click', () => {
          const c = list.find(x => x.id === Number(row.dataset.id));
          if (c) pickCustomer(c);
        }));
        box.querySelector('[data-none]')?.addEventListener('click', () => {
          box.style.display = 'none';
          openNewCustomer(q);
        });
      }, 300);
    });
    input.addEventListener('blur', () => setTimeout(() => { box.style.display = 'none'; }, 200));
  }

  // Minimal job-only "New customer" modal. Saves to the customers list, then
  // picks the customer for the job. Stacks above the intake modal (created
  // later in the DOM) and leaves the cart's customer alone. Phone / email /
  // address follow the shop's "require" settings so the server accepts it.
  async function openNewCustomer(prefill = '') {
    const sRes = await API.settingsGet().catch(() => null);
    const s = sRes?.body?.data || {};
    const req = { phone: !!s.customer_require_phone, email: !!s.customer_require_email, address: !!s.customer_require_address };
    const isPhone = /^[\d\s+()-]+$/.test(prefill);
    const star = '<span class="job-req">*</span>';
    const opt = '<span class="job-sub">(optional)</span>';

    modal('job-newcust-modal', `
      ${header('fa-user-plus', 'New Customer')}
      <div class="svc-new-modal-body">
        <div class="svc-form-alert" id="jnc-alert" style="display:none"></div>
        <div class="svc-form-group">
          <label class="svc-form-label">Name ${star}</label>
          <input type="text" id="jnc-name" class="svc-form-input" maxlength="150" value="${isPhone ? '' : esc(prefill)}" placeholder="Customer name">
        </div>
        <div class="svc-form-group">
          <label class="svc-form-label">Phone ${req.phone ? star : opt}</label>
          <input type="text" id="jnc-phone" class="svc-form-input" maxlength="40" value="${isPhone ? esc(prefill) : ''}" placeholder="Mobile number">
        </div>
        <div class="svc-form-group">
          <label class="svc-form-label">Email ${req.email ? star : opt}</label>
          <input type="email" id="jnc-email" class="svc-form-input" maxlength="191" placeholder="customer@example.com">
        </div>
        ${req.address ? `
        <div class="svc-form-group">
          <label class="svc-form-label">Address ${star}</label>
          <input type="text" id="jnc-address" class="svc-form-input" maxlength="255" placeholder="Address">
        </div>` : ''}
      </div>
      <div class="svc-new-modal-footer">
        <button class="svc-form-btn svc-form-btn--ghost" data-close>Cancel</button>
        <button class="svc-form-btn svc-form-btn--primary" id="jnc-save"><i class="fa fa-check"></i> Save Customer</button>
      </div>`, 'narrow');

    const save = async () => {
      const alertEl = $('#jnc-alert');
      const name = $('#jnc-name').value.trim();
      const phone = $('#jnc-phone').value.trim();
      const email = $('#jnc-email').value.trim();
      const address = $('#jnc-address')?.value.trim() || '';
      if (!name) { showAlert(alertEl, 'Enter the customer name.'); $('#jnc-name').focus(); return; }
      if (req.phone && !phone) { showAlert(alertEl, 'Enter the phone number.'); $('#jnc-phone').focus(); return; }
      if (req.email && !email) { showAlert(alertEl, 'Enter the email address.'); $('#jnc-email').focus(); return; }
      if (email && !isEmail(email)) { showAlert(alertEl, 'Enter a valid email address.'); $('#jnc-email').focus(); return; }
      if (req.address && !address) { showAlert(alertEl, 'Enter the address.'); $('#jnc-address').focus(); return; }

      const btn = $('#jnc-save');
      btn.disabled = true;
      btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Saving…';
      const res = await API.createCustomer({ name, phone: phone || null, email: email || null, address: address || null, customer_type: 'retail' });
      btn.disabled = false;
      btn.innerHTML = '<i class="fa fa-check"></i> Save Customer';
      const c = res.body?.data;
      if ((res.status !== 201 && res.status !== 200) || !c) { showAlert(alertEl, firstError(res, 'Could not save the customer')); return; }
      closeModal('job-newcust-modal');
      toast(`Customer "${c.name}" added`, 'success');
      pickCustomer(c);
    };

    $('#jnc-save').addEventListener('click', save);
    $$('#job-newcust-modal input').forEach(i => i.addEventListener('keydown', e => { if (e.key === 'Enter') save(); }));
    setTimeout(() => (isPhone ? $('#jnc-name') : prefill ? $('#jnc-phone') : $('#jnc-name'))?.focus(), 40);
  }

  function clearPickedCustomer(focus = true) {
    J.intake.customer = null;
    const picked = $('#ji-cust-picked');
    picked.style.display = 'none';
    picked.innerHTML = '';
    $('#ji-cust-search').style.display = 'flex';
    $('#ji-cust-q').value = '';
    $('#ji-cust-results').style.display = 'none';
    if (focus) $('#ji-cust-q').focus();
  }

  function pickCustomer(c) {
    J.intake.customer = c;
    $('#ji-cust-search').style.display = 'none';
    $('#ji-cust-results').style.display = 'none';
    const picked = $('#ji-cust-picked');
    picked.style.display = '';
    picked.className = 'job-cust-picked';
    const row = (icon, val) => val ? `<span style="display:inline-flex;gap:6px;align-items:center"><i class="fa ${icon}" style="opacity:.7"></i> ${esc(val)}</span>` : '';
    picked.innerHTML = `<div style="display:flex;flex-direction:column;gap:4px;min-width:0">
        <span><i class="fa fa-user"></i> <b>${esc(c.name || '-')}</b></span>
        <div style="display:flex;gap:14px;flex-wrap:wrap;color:var(--text-muted)">
          ${row('fa-phone', c.phone) || '<span>No phone</span>'}
          ${row('fa-envelope', c.email)}
        </div>
      </div>
      <button type="button" class="job-icon-btn" id="ji-cust-clear" title="Change customer"><i class="fa fa-xmark"></i></button>`;
    $('#ji-cust-clear').addEventListener('click', () => clearPickedCustomer(true));
  }

  async function saveIntake() {
    const alertEl = $('#ji-alert');
    const t = intakeTemplate();
    const picked = J.intake.customer;
    const name = (picked?.name || '').trim();
    const phone = (picked?.phone || '').trim();
    const email = (picked?.email || '').trim();
    const title = $('#ji-title').value.trim();
    if (!picked) { showAlert(alertEl, 'Search and pick a customer, or click "New customer" to add one.'); $('#ji-cust-q').focus(); return; }
    if (!title) { showAlert(alertEl, 'Enter what the job is for, e.g. the device.'); $('#ji-title').focus(); return; }
    const { values, missing } = intakeValues();
    if (missing.length) { showAlert(alertEl, `Fill in: ${missing.join(', ')}.`); return; }
    const estMin = num($('#ji-est-min').value);
    const estMax = num($('#ji-est-max').value);
    if (estMin != null && estMax != null && estMin > estMax) { showAlert(alertEl, 'The "estimate to" must be at least the "estimate from".'); return; }
    const advance = num($('#ji-advance').value) ?? 0;
    const promised = $('#ji-promised').value;

    const body = {
      job_template_id: t?.id ?? null,
      pos_customer_id: picked?.id ?? null,
      customer_name: name || null,
      customer_phone: phone || null,
      customer_email: email || null,
      title,
      field_values: values,
      problem: $('#ji-problem').value.trim() || null,
      remark: $('#ji-remark').value.trim() || null,
      estimate_min: estMin,
      estimate_max: estMax,
      promised_at: promised || null,
      selling_price: num($('#ji-price').value),
      advance_amount: advance > 0 ? r2(advance) : 0,
      advance_method: J.intake.method,
    };
    const wantPrint = !!$('#ji-print')?.checked;

    const btn = $('#ji-save');
    btn.disabled = true;
    btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Saving…';
    const res = await API.createJobOrder(body);
    btn.disabled = false;
    btn.innerHTML = '<i class="fa fa-check"></i> Create Job';
    if (res.status !== 201 && res.status !== 200) { showAlert(alertEl, firstError(res, 'Could not create the job')); return; }

    const job = res.body?.data;
    closeModal('job-intake-modal');
    toast(res.offline ? `Saved offline as ${job?.job_number || 'a new job'}. It uploads when the internet is back.` : (res.body?.message || 'Job created'), res.offline ? 'info' : 'success');
    refreshVisible();
    if (job && wantPrint) await printTicket(job);
  }

  // ══ Job detail ═════════════════════════════════════════════════════════════
  async function openDetail(id) {
    await loadSetup();
    const res = await API.jobOrder(id);
    if (res.status !== 200) { toast(firstError(res, 'Could not open the job'), 'error'); return; }
    if (res.body?.can_see_cost !== undefined) J.canSeeCost = !!res.body.can_see_cost;
    J.detail = res.body?.data;
    J.detailEdit = false;
    J.detailDirty = false;
    J.bill = billFromJob(J.detail);
    J.billDirty = false;
    renderDetail({ animate: true });
  }

  // ── Billing lines (job types, parts from stock, typed lines) ─────────────
  const LINE_TYPES = {
    job_type: { icon: 'fa-toolbox', label: 'Job type' },
    product:  { icon: 'fa-box', label: 'Part from stock' },
    manual:   { icon: 'fa-pen', label: 'Custom' },
  };
  const newUid = () => (window.crypto?.randomUUID ? crypto.randomUUID() : `l${Date.now()}${Math.random().toString(36).slice(2, 10)}`);

  // The job's bill. A job saved before billing lines existed shows its price as
  // the first line, so saving the bill keeps what was there.
  function billFromJob(j) {
    if (!j) return [];
    const lines = (j.lines || []).map(l => ({ ...l }));
    if (lines.length) return lines;
    if (j.is_issued && j.selling_price == null) return [];
    return [{
      uid: newUid(),
      line_type: j.job_template_id ? 'job_type' : 'manual',
      job_template_id: j.job_template_id || null,
      product_id: null,
      description: j.title || j.template_name || 'Job',
      quantity: 1,
      unit_price: j.selling_price ?? null,
      discount_percent: 0,
      is_free: false,
      unit_cost: j.cost_amount ?? null,
      warranty: null,
    }];
  }

  const lineList = l => r2(Number(l.quantity || 0) * Number(l.unit_price || 0));
  const lineTotal = l => l.is_free ? 0 : r2(lineList(l) * (1 - Math.min(100, Math.max(0, Number(l.discount_percent) || 0)) / 100));
  const linePriced = l => l.is_free || (l.unit_price !== null && l.unit_price !== '' && l.unit_price !== undefined);

  function billTotals() {
    const lines = J.bill || [];
    const costed = lines.filter(l => l.unit_cost != null && l.unit_cost !== '');
    return {
      total: r2(lines.reduce((a, l) => a + lineTotal(l), 0)),
      free: r2(lines.filter(l => l.is_free).reduce((a, l) => a + lineList(l), 0)),
      cost: costed.length ? r2(costed.reduce((a, l) => a + Number(l.unit_cost) * Number(l.quantity || 0), 0)) : null,
      missing: lines.some(l => !linePriced(l)),
    };
  }

  // What the customer pays: the bill once every line has a price.
  function billPrice() {
    const j = J.detail;
    if (!J.bill?.length) return j?.selling_price ?? null;
    const t = billTotals();
    return t.missing ? null : t.total;
  }

  const wtyChip = w => w ? `<span class="jd-chip green jb-wty-chip"><i class="fa fa-shield-halved"></i> ${esc(/lifetime/i.test(w) ? 'Lifetime warranty' : `${w} warranty`)}</span>` : '';

  function billRowHtml(l, i, issued) {
    const t = LINE_TYPES[l.line_type] || LINE_TYPES.manual;
    const isPart = l.line_type === 'product';
    const stock = isPart && l.stock_quantity != null ? Number(l.stock_quantity) : null;
    const totalCell = l.is_free
      ? `<span class="jb-free-tag">FREE</span>${lineList(l) > 0 ? `<s>${money(lineList(l))}</s>` : ''}`
      : (linePriced(l) ? money(lineTotal(l)) : '<span class="job-sub">-</span>');
    const typeTag = `<span class="jb-type jb-type-${esc(l.line_type)}" title="${t.label}"><i class="fa ${t.icon}"></i></span>`;
    const costText = J.canSeeCost && l.unit_cost != null && l.unit_cost !== '' ? `<span class="jb-meta-txt">Cost ${money(l.unit_cost)}</span>` : '';

    if (issued) {
      return `<tr class="jb-row${l.is_free ? ' is-free' : ''}">
        <td><div class="jb-desc-main">${typeTag}<div class="jb-desc-txt"><b>${esc(l.description)}</b>
          <div class="jb-meta"><span class="jb-meta-txt">${t.label}${l.sku ? ` · ${esc(l.sku)}` : ''}</span>${wtyChip(l.warranty)}${costText}</div></div></div></td>
        <td class="num">${Number(l.quantity)}</td>
        <td class="num">${money(l.unit_price)}</td>
        <td class="num">${Number(l.discount_percent) ? `${Number(l.discount_percent)}%` : '-'}</td>
        <td class="jb-c-free">${l.is_free ? '<i class="fa fa-check" style="color:#16a34a"></i>' : ''}</td>
        <td class="num jb-total">${totalCell}</td>
      </tr>`;
    }

    return `<tr class="jb-row${l.is_free ? ' is-free' : ''}" data-i="${i}">
      <td class="jb-desc">
        <div class="jb-desc-main">${typeTag}
          ${isPart
            ? `<div class="jb-desc-txt"><b>${esc(l.description)}</b></div>`
            : `<input type="text" class="svc-form-input jb-in jb-search" data-f="description" value="${esc(l.description || '')}" maxlength="255" autocomplete="off"
                 placeholder="${l._mode === 'product' ? 'Search products in stock…' : l._mode === 'job_type' ? 'Search job types…' : 'Type what was done, or search job types and products…'}">`}
        </div>
        <div class="jb-meta">
          <span class="jb-meta-txt">${t.label}${l.sku ? ` · ${esc(l.sku)}` : ''}</span>
          ${stock != null ? `<span class="jd-chip${stock <= 0 ? ' red' : ''}">${l.stock_taken ? 'Left in stock' : 'In stock'}: ${stock}</span>` : ''}
          ${isPart ? `<label class="jb-take${l.take_stock_now !== false ? ' on' : ''}" title="${l.take_stock_now !== false
              ? 'Ticked: the part comes out of stock when you save (it is fitted now). Untick to take it only when the job is sold at the POS.'
              : 'Not ticked: the part stays in stock until the job is sold at the POS. Tick to take it out when you save.'}">
              <input type="checkbox" class="jb-take-in"${l.take_stock_now !== false ? ' checked' : ''}>
              <span>${l.take_stock_now !== false ? (l.stock_taken ? 'Taken from stock' : 'Take from stock now') : 'Take at sale'}</span>
            </label>` : ''}
          <label class="jb-wty${l.warranty ? ' on' : ''}" title="Warranty, e.g. 6 months, 1 year, Lifetime">
            <i class="fa fa-shield-halved"></i><input type="text" class="jb-in" data-f="warranty" value="${esc(l.warranty || '')}" placeholder="Add warranty" maxlength="120">
          </label>
          ${J.canSeeCost ? (isPart ? costText || '<span class="jb-meta-txt">Cost from stock</span>'
            : `<label class="jb-cost">Cost <input type="number" min="0" step="0.01" class="jb-in" data-f="unit_cost" value="${l.unit_cost ?? ''}" placeholder="0.00"></label>`) : ''}
        </div>
        <div class="jb-drop" hidden></div>
      </td>
      <td class="num"><input type="number" class="svc-form-input jb-in jb-num" data-f="quantity" min="0" step="any" value="${l.quantity ?? 1}"></td>
      <td class="num"><input type="number" class="svc-form-input jb-in jb-num" data-f="unit_price" min="0" step="0.01" value="${l.unit_price ?? ''}" placeholder="0.00"${l.is_free ? ' disabled' : ''}></td>
      <td class="num"><input type="number" class="svc-form-input jb-in jb-num" data-f="discount_percent" min="0" max="100" step="any" value="${Number(l.discount_percent) || ''}" placeholder="0"${l.is_free ? ' disabled' : ''}></td>
      <td class="jb-c-free"><button type="button" class="jb-free${l.is_free ? ' on' : ''}" data-act="free" title="Give this line free of charge">${l.is_free ? '<i class="fa fa-check"></i> Free' : 'Free'}</button></td>
      <td class="num jb-total">${totalCell}</td>
      <td class="jb-c-x"><button type="button" class="jb-x" data-act="remove" title="${isPart && l.stock_taken ? 'Remove (the part goes back into stock when you save)' : 'Remove'}"><i class="fa fa-xmark"></i></button></td>
    </tr>`;
  }

  function billBodyHtml(issued) {
    const lines = J.bill || [];
    if (!lines.length) return `<tr><td colspan="${issued ? 6 : 7}" class="jb-empty">${issued ? 'No lines.' : 'Nothing on the bill yet. Add a job type, a part or a custom line.'}</td></tr>`;
    return lines.map((l, i) => billRowHtml(l, i, issued)).join('');
  }

  function billSumHtml() {
    const j = J.detail;
    const issued = j.is_issued;
    const t = billTotals();
    const price = billPrice();
    const due = price != null ? r2(price - Number(j.advance_amount || 0)) : null;
    const dueText = due == null ? 'Set the price' : money(Math.max(0, due));
    return `
      ${t.free > 0 ? `<div class="job-money-row"><span>Given free</span><b class="jb-free-val">${money(t.free)}</b></div>` : ''}
      <div class="job-money-row"><span>Bill total</span><b>${price != null ? money(price) : '-'}</b></div>
      <div class="job-money-row"><span>Advance paid</span><b style="color:#16a34a">- ${money(j.advance_amount)}</b></div>
      <div class="job-money-row total"><span>${issued ? 'Paid on hand-over' : 'Balance to pay'}</span><span>${dueText}</span></div>
      ${J.canSeeCost && t.cost != null && price != null ? `<div class="job-money-row jd-profit"><span>Profit (cost ${money(t.cost)})</span><b>${money(price - t.cost)}</b></div>` : ''}
      ${t.missing && !issued ? '<div class="job-help">Enter a price for every line, or mark it Free.</div>' : ''}
      ${due != null && due < -0.005 && !issued ? `<div class="job-help">The advance is more than the bill: ${money(-due)} is given back at the POS.</div>` : ''}`;
  }

  // Totals, the sidebar and one row's total after an edit, without re-rendering the inputs.
  function refreshBill(rowIndex = null) {
    const sum = $('#jb-sum');
    if (sum) sum.innerHTML = billSumHtml();
    const price = billPrice();
    const due = price != null ? r2(price - Number(J.detail.advance_amount || 0)) : null;
    const dueText = due == null ? 'Set the price' : money(Math.max(0, due));
    if ($('#jd-side-due')) $('#jd-side-due').textContent = dueText;
    if ($('#jd-nav-money')) $('#jd-nav-money').textContent = due == null ? 'Price not set' : `${J.detail.is_issued ? 'Paid' : 'Balance'} ${dueText}`;
    if (rowIndex != null) {
      const row = document.querySelector(`#jb-body .jb-row[data-i="${rowIndex}"]`);
      const l = J.bill[rowIndex];
      if (row && l) {
        const totalCell = row.querySelector('.jb-total');
        totalCell.innerHTML = l.is_free
          ? `<span class="jb-free-tag">FREE</span>${lineList(l) > 0 ? `<s>${money(lineList(l))}</s>` : ''}`
          : (linePriced(l) ? money(lineTotal(l)) : '<span class="job-sub">-</span>');
        row.querySelector('.jb-wty')?.classList.toggle('on', !!l.warranty);
      }
    }
  }

  function markBillDirty() {
    J.billDirty = true;
    J.detailDirty = true;
    if ($('#jd-dirty')) $('#jd-dirty').style.visibility = '';
    const s = $('#jd-save');
    if (s) { s.classList.add('po-btn-primary'); s.classList.remove('po-btn-ghost'); }
  }

  function renderBillBody(focusIndex = null) {
    const body = $('#jb-body');
    if (!body) return;
    body.innerHTML = billBodyHtml(J.detail.is_issued);
    refreshBill();
    if (focusIndex != null) {
      const input = body.querySelector(`.jb-row[data-i="${focusIndex}"] .jb-search`) || body.querySelector(`.jb-row[data-i="${focusIndex}"] [data-f="quantity"]`);
      if (input) { input.focus(); if (input.classList.contains('jb-search')) openBillSearch(focusIndex, input.value); }
    }
  }

  // Search under a line's description: job types (from the setup) and products in stock.
  let billSearchSeq = 0;
  let billSearchTimer = null;
  function closeBillSearch() {
    $$('#jb-body .jb-drop').forEach(d => { d.hidden = true; d.innerHTML = ''; });
    J.billDrop = null;
  }

  function openBillSearch(i, term) {
    const l = J.bill[i];
    const row = document.querySelector(`#jb-body .jb-row[data-i="${i}"]`);
    const drop = row?.querySelector('.jb-drop');
    if (!l || !drop || l.line_type === 'product') return;
    const mode = l._mode || 'all';
    const q = String(term || '').trim().toLowerCase();
    const tpls = mode === 'product' ? [] : J.templates
      .filter(t => t.is_active && (!q || t.name.toLowerCase().includes(q)))
      .slice(0, mode === 'job_type' ? 12 : 5)
      .map(t => ({ kind: 'tpl', t }));

    const paint = (prods, loading) => {
      if (J.billDrop?.i !== i) return;
      const items = [...tpls, ...prods];
      J.billDrop.items = items;
      if (J.billDrop.pos >= items.length) J.billDrop.pos = items.length - 1;
      const head = (txt) => `<div class="jb-drop-head">${txt}</div>`;
      let html = '';
      if (tpls.length) html += head('Job types') + tpls.map((it, k) => `
        <button type="button" class="jb-drop-item${J.billDrop.pos === k ? ' active' : ''}" data-k="${k}">
          <i class="fa fa-toolbox"></i>
          <span class="jb-drop-name">${esc(it.t.name)}${it.t.warranty_days ? ` ${wtyChip(`${it.t.warranty_days} days`)}` : ''}</span>
          <span class="jb-drop-price">${it.t.default_price != null ? money(it.t.default_price) : ''}</span>
        </button>`).join('');
      if (prods.length) html += head('Products in stock') + prods.map((it, n) => {
        const k = tpls.length + n;
        const p = it.p;
        const stock = Number(p.stock_quantity) || 0;
        return `<button type="button" class="jb-drop-item${J.billDrop.pos === k ? ' active' : ''}" data-k="${k}">
          <i class="fa fa-box"></i>
          <span class="jb-drop-name">${esc(p.name)}${p.sku ? ` <small>${esc(p.sku)}</small>` : ''}
            ${p.has_warranty ? wtyChip(p.warranty_duration || 'Lifetime') : ''}
            <span class="jd-chip${stock <= 0 ? ' red' : ''}">${stock <= 0 ? 'Out of stock' : `${stock} in stock`}</span></span>
          <span class="jb-drop-price">${money(p.discounted_sell_price ?? p.unit_sell_price ?? 0)}</span>
        </button>`;
      }).join('');
      if (loading) html += '<div class="jb-drop-note"><i class="fa fa-spinner fa-spin"></i> Searching products…</div>';
      if (!html) {
        html = `<div class="jb-drop-note">${mode === 'product' ? (q ? 'No product found.' : 'Type a product name, SKU or barcode.') : q ? 'No match. Keep typing to add it as a custom line.' : 'No job types yet.'}</div>`;
      }
      drop.innerHTML = html;
      drop.hidden = false;
      drop.querySelectorAll('.jb-drop-item').forEach(b => b.addEventListener('mousedown', e => {
        e.preventDefault(); // keep focus until the pick is done
        pickBillItem(i, J.billDrop.items[Number(b.dataset.k)]);
      }));
    };

    if (J.billDrop?.i !== i) J.billDrop = { i, items: [], pos: -1 };
    const wantProducts = mode !== 'job_type' && q.length >= (mode === 'product' ? 1 : 2);
    paint([], wantProducts);
    clearTimeout(billSearchTimer);
    if (!wantProducts) return;
    const seq = ++billSearchSeq;
    billSearchTimer = setTimeout(async () => {
      const res = await API.productSearch(term.trim(), 8).catch(() => null);
      if (seq !== billSearchSeq) return;
      const rows = res?.status === 200 ? (res.body?.data || res.body?.products || []) : [];
      paint(rows.filter(p => !p.has_variants && !p.is_rental && !p.is_subscription).map(p => ({ kind: 'prod', p })), false);
    }, 250);
  }

  function pickBillItem(i, it) {
    const l = J.bill[i];
    if (!l || !it) return;
    if (it.kind === 'tpl') {
      const t = it.t;
      J.bill[i] = {
        ...l, _mode: undefined, line_type: 'job_type', job_template_id: t.id, product_id: null, sku: null, stock_quantity: null,
        description: t.name,
        unit_price: t.default_price ?? l.unit_price ?? null,
        unit_cost: J.canSeeCost ? (t.default_cost ?? null) : l.unit_cost,
        warranty: t.warranty_days ? `${t.warranty_days} days` : null,
      };
    } else {
      const p = it.p;
      const stock = Number(p.stock_quantity) || 0;
      // The same part already on the bill: one more of it
      const same = J.bill.findIndex((x, k) => k !== i && x.line_type === 'product' && Number(x.product_id) === Number(p.id));
      const onBill = same >= 0 && !J.bill[same].id ? Number(J.bill[same].quantity || 0) : 0;
      if (stock - onBill < 1) { toast(`${p.name} is out of stock.`, 'error'); return; }
      const takeNow = localStorage.getItem('jobs.takeStockNow') !== '0'; // the last choice made
      if (same >= 0) {
        J.bill[same].quantity = r2(Number(J.bill[same].quantity || 0) + 1);
        J.bill.splice(i, 1);
        closeBillSearch(); markBillDirty(); renderBillBody();
        toast(`${p.name} is already on the bill: quantity is now ${J.bill[same > i ? same - 1 : same].quantity}`, 'info');
        return;
      }
      J.bill[i] = {
        ...l, _mode: undefined, line_type: 'product', product_id: p.id, job_template_id: null,
        description: p.name, sku: p.sku || null, stock_quantity: stock, take_stock_now: takeNow, stock_taken: false,
        unit_price: p.discounted_sell_price ?? p.unit_sell_price ?? 0,
        unit_cost: null,
        warranty: p.has_warranty ? (p.warranty_duration || 'Lifetime') : null,
      };
    }
    closeBillSearch();
    markBillDirty();
    renderBillBody();
    // Straight to the quantity of what was picked
    document.querySelector(`#jb-body .jb-row[data-i="${i}"] [data-f="quantity"]`)?.select();
  }

  function bindBill() {
    const body = $('#jb-body');
    if (!body || J.detail.is_issued) return;
    const rowIndex = el => Number(el.closest('.jb-row')?.dataset.i);

    // "Take from stock now" on a part: now (when saved) or at the POS sale
    body.addEventListener('change', e => {
      const box = e.target.closest('.jb-take-in');
      if (!box) return;
      const i = rowIndex(box);
      const l = J.bill[i];
      if (!l) return;
      l.take_stock_now = box.checked;
      localStorage.setItem('jobs.takeStockNow', box.checked ? '1' : '0');
      if (l.stock_taken && !box.checked) toast(`${l.description} goes back into stock when you save. It is taken when the job is sold.`, 'info');
      markBillDirty();
      renderBillBody();
    });
    body.addEventListener('input', e => {
      const input = e.target.closest('.jb-in');
      if (!input) return;
      const i = rowIndex(input);
      const l = J.bill[i];
      if (!l) return;
      const f = input.dataset.f;
      l[f] = ['quantity', 'unit_price', 'discount_percent', 'unit_cost'].includes(f) ? num(input.value) : input.value;
      if (f === 'discount_percent' && l[f] != null) l[f] = Math.min(100, Math.max(0, l[f]));
      markBillDirty();
      refreshBill(i);
      if (f === 'description') openBillSearch(i, input.value);
    });
    body.addEventListener('focusin', e => {
      const input = e.target.closest('.jb-search');
      if (input && (input.value.trim() || J.bill[rowIndex(input)]?._mode)) openBillSearch(rowIndex(input), input.value);
    });
    body.addEventListener('focusout', e => {
      if (e.target.closest('.jb-search')) setTimeout(() => { if (!document.activeElement?.closest?.('.jb-drop')) closeBillSearch(); }, 120);
    });
    body.addEventListener('keydown', e => {
      const input = e.target.closest('.jb-search');
      if (!input || !J.billDrop || J.billDrop.i !== rowIndex(input)) return;
      const d = J.billDrop;
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        if (!d.items.length) return;
        d.pos = e.key === 'ArrowDown' ? Math.min(d.items.length - 1, d.pos + 1) : Math.max(0, d.pos - 1);
        input.closest('.jb-row').querySelectorAll('.jb-drop-item').forEach(b => b.classList.toggle('active', Number(b.dataset.k) === d.pos));
      } else if (e.key === 'Enter') {
        e.preventDefault();
        if (d.pos >= 0 && d.items[d.pos]) pickBillItem(d.i, d.items[d.pos]);
        else { closeBillSearch(); input.closest('.jb-row').querySelector('[data-f="unit_price"]')?.focus(); }
      } else if (e.key === 'Escape') {
        e.stopPropagation();
        closeBillSearch();
      }
    });
    body.addEventListener('click', e => {
      const btn = e.target.closest('[data-act]');
      if (!btn) return;
      const i = rowIndex(btn);
      const l = J.bill[i];
      if (!l) return;
      if (btn.dataset.act === 'free') {
        l.is_free = !l.is_free;
      } else if (btn.dataset.act === 'remove') {
        J.bill.splice(i, 1);
        if (l.line_type === 'product' && l.stock_taken) toast(`${l.description} goes back into stock when you save.`, 'info');
      }
      closeBillSearch();
      markBillDirty();
      renderBillBody();
    });
    $$('.jb-add').forEach(b => b.addEventListener('click', () => {
      const mode = b.dataset.mode;
      // Reuse an empty line at the end instead of piling up blank ones
      const last = J.bill[J.bill.length - 1];
      if (last && last.line_type !== 'product' && !String(last.description || '').trim() && !linePriced(last)) {
        last._mode = mode;
        renderBillBody(J.bill.length - 1);
        return;
      }
      J.bill.push({
        uid: newUid(), line_type: 'manual', job_template_id: null, product_id: null, description: '',
        quantity: 1, unit_price: null, discount_percent: 0, is_free: false, unit_cost: null, warranty: null, _mode: mode,
      });
      renderBillBody(J.bill.length - 1);
    }));
  }

  // The bill as the server takes it (null when nothing on it changed).
  function billPayload() {
    if (!J.billDirty) return null;
    // Blank lines left at the end are simply dropped
    J.bill = J.bill.filter(l => l.line_type === 'product' || String(l.description || '').trim() || linePriced(l));
    for (const l of J.bill) {
      const name = String(l.description || '').trim();
      if (!name) return { error: 'Every line on the bill needs a description.' };
      if (!(Number(l.quantity) > 0)) return { error: `Enter the quantity of "${name}".` };
      if (!linePriced(l)) return { error: `Enter the price of "${name}", or mark it Free.` };
    }
    const lines = J.bill.map(l => {
      const out = {
        uid: l.uid, line_type: l.line_type, job_template_id: l.job_template_id || null, product_id: l.product_id || null,
        description: String(l.description).trim(), quantity: Number(l.quantity), unit_price: l.is_free ? Number(l.unit_price || 0) : Number(l.unit_price),
        discount_percent: Number(l.discount_percent) || 0, is_free: !!l.is_free, warranty: (l.warranty || '').trim() || null,
        take_stock_now: l.line_type === 'product' ? l.take_stock_now !== false : undefined,
        // Shown on the copy kept on this PC while offline (the server works these out itself)
        line_total: lineTotal(l), sku: l.sku || null, stock_quantity: l.stock_quantity ?? null,
      };
      if (J.canSeeCost && l.line_type !== 'product') out.unit_cost = l.unit_cost != null && l.unit_cost !== '' ? Number(l.unit_cost) : null;
      return out;
    });
    const t = billTotals();
    return { lines, selling_price: lines.length ? t.total : null, cost_amount: J.canSeeCost && lines.length ? t.cost : undefined };
  }

  function renderDetail({ animate = false } = {}) {
    const j = J.detail;
    if (!j) return;
    const issued = j.is_issued;
    if (!J.bill) J.bill = billFromJob(j);
    const price = billPrice();
    const due = price != null ? r2(price - Number(j.advance_amount || 0)) : null;
    const fields = (j.field_values || []).filter(f => f.value !== '' && f.value != null);
    const logs = (j.logs || []).slice().reverse();
    const payments = j.payments || [];
    const plural = (n, w) => `${n} ${w}${n === 1 ? '' : 's'}`;
    const dueText = due == null ? 'Set the price' : money(Math.max(0, due));
    const keepScroll = animate ? 0 : ($('#jd-content')?.scrollTop || 0);
    const navItem = (sec, icon, title, sub, subId = '') => macNavItem(sec, icon, title, sub, { active: sec === 'details', subId });
    const dayDiff = iso => {
      const a = new Date(); a.setHours(0, 0, 0, 0);
      const b = new Date(iso); b.setHours(0, 0, 0, 0);
      return Math.round((b - a) / 864e5);
    };

    // Promised date hint: due today / in N days / overdue
    let dueChip = '';
    if (!issued && j.promised_at && !j.status?.is_cancelled) {
      const n = dayDiff(j.promised_at);
      dueChip = n < 0 ? `<span class="jd-chip red">Overdue ${plural(-n, 'day')}</span>`
        : n === 0 ? '<span class="jd-chip amber">Due today</span>'
        : `<span class="jd-chip">${n === 1 ? 'Due tomorrow' : `Due in ${n} days`}</span>`;
    }
    // Warranty end once handed over
    let warrantyRow = '';
    if (issued && Number(j.warranty_days) > 0 && j.issued_at) {
      const end = new Date(j.issued_at); end.setDate(end.getDate() + Number(j.warranty_days));
      const left = dayDiff(end);
      warrantyRow = `<div class="jd-sum-row"><span>Warranty</span><b>${fmtDate(end)} ${left < 0 ? '<span class="jd-chip red">Ended</span>' : `<span class="jd-chip green">${plural(left, 'day')} left</span>`}</b></div>`;
    }

    // Status steps: the normal flow in order; cancelled statuses sit apart
    const flow = activeStatuses().filter(s => !s.is_cancelled);
    const cancelStatus = activeStatuses().find(s => s.is_cancelled);
    const curIdx = flow.findIndex(s => s.id === j.job_status_id);
    J.pickStatus = j.job_status_id;

    const el = macModal('job-detail-modal', `
      <div class="mac-titlebar">
        <div class="mac-title">
          <span class="mac-title-icon"><i class="fa fa-toolbox"></i></span>
          <div style="min-width:0">
            <div class="mac-title-main">${esc(j.job_number)} <span class="jd-title-pill">${pill(j.status)}</span>${j.offline_ref && j.offline_ref !== j.job_number ? ` <span class="job-sub">Ticket ${esc(j.offline_ref)}</span>` : ''}</div>
            <div class="mac-title-sub">${esc(j.customer_name || '-')} · ${esc(j.title || '')}${j.template_name ? ` (${esc(j.template_name)})` : ''}</div>
          </div>
        </div>
        <div class="mac-win-btns" style="margin-left:auto">
          <button type="button" class="mac-close-btn mac-zoom-btn" data-mac-zoom title="Full screen"><i class="fa fa-expand"></i></button>
          <button type="button" class="mac-close-btn" data-mac-close title="Close (Esc)"><i class="fa fa-xmark"></i></button>
        </div>
      </div>
      <div class="mac-split">
        <aside class="mac-sidebar crm-rep-side jt-side">
          <div class="crm-rep-side-scroll">
            <div class="jd-summary">
              <div class="jd-sum-cust"><i class="fa fa-user"></i><span><b>${esc(j.customer_name || '-')}</b><small>${esc(j.customer_phone || 'No phone')}</small></span></div>
              <div class="jd-sum-row"><span>Status</span>${pill(j.status)}</div>
              ${issued ? '' : `<div class="jd-sum-row"><span>Promised</span><b>${j.promised_at ? fmtDate(j.promised_at) : '-'}</b></div>
              ${dueChip ? `<div class="jd-sum-row" style="justify-content:flex-end">${dueChip}</div>` : ''}`}
              ${warrantyRow}
              <div class="jd-sum-due"><span>${issued ? 'Paid on hand-over' : 'Balance to pay'}</span><b id="jd-side-due">${dueText}</b>
                ${Number(j.advance_amount) > 0 ? `<small>${money(j.advance_amount)} advance already paid</small>` : ''}</div>
            </div>
            <div class="crm-rep-side-title">Go to</div>
            <div class="crm-rep-groups">
              ${navItem('details', 'fa-circle-info', 'Details', 'Customer, item and problem')}
              ${navItem('progress', 'fa-list-check', 'Progress', issued ? `Done · ${plural(logs.length, 'update')}` : `Now: ${esc(j.status?.name || '-')}`)}
              ${navItem('money', 'fa-file-invoice-dollar', 'Billing', due == null ? 'Price not set' : `${issued ? 'Paid' : 'Balance'} ${dueText}`, 'jd-nav-money')}
              ${navItem('notes', 'fa-calendar-check', 'Date and notes', 'Promised date, warranty, notes')}
            </div>
          </div>
        </aside>
        <div class="mac-detail jt-content" id="jd-content">
        <div class="svc-form-alert" id="jd-alert" style="display:none"></div>
        ${issued ? `<div class="job-banner"><i class="fa fa-circle-check"></i> Handed over on sale ${esc(j.sale?.sale_number || '')} · ${fmtDate(j.issued_at, true)}</div>`
          : isReady(j) ? `<div class="job-banner info"><i class="fa fa-cart-shopping"></i> Ready to collect. Click "Collect at POS" below to bill the customer.</div>` : ''}
        ${j.offline ? '<div class="job-banner warn"><i class="fa fa-cloud-arrow-up"></i> Saved on this PC. It uploads when the internet is back.</div>' : ''}

        <section class="jt-sec" data-sec="details">
        ${macSecHead('fa-circle-info', 'Job details', J.detailEdit ? 'Fix a typo or add what was missed at intake.' : 'Taken in at the counter.',
          `<button type="button" class="po-btn-ghost" id="jd-edit-toggle">${J.detailEdit ? '<i class="fa fa-xmark"></i> Cancel edit' : '<i class="fa fa-pen"></i> Edit'}</button>`)}
        ${J.detailEdit ? `
        <div class="job-grid-3">
          <div class="svc-form-group">
            <label class="svc-form-label">Customer name</label>
            <input type="text" id="jd-e-name" class="svc-form-input" value="${esc(j.customer_name || '')}" maxlength="150">
          </div>
          <div class="svc-form-group">
            <label class="svc-form-label">Phone</label>
            <input type="text" id="jd-e-phone" class="svc-form-input" value="${esc(j.customer_phone || '')}" maxlength="40">
          </div>
          <div class="svc-form-group">
            <label class="svc-form-label">Email <span class="job-sub">(optional)</span></label>
            <input type="email" id="jd-e-email" class="svc-form-input" value="${esc(j.customer_email || '')}" maxlength="191">
          </div>
        </div>
        <div class="svc-form-group">
          <label class="svc-form-label">Job <span class="job-req">*</span></label>
          <input type="text" id="jd-e-title" class="svc-form-input" value="${esc(j.title || '')}" maxlength="191">
        </div>
        ${(j.field_values || []).length ? `<div class="job-grid-3">${(j.field_values || []).map((f, i) => `
          <div class="svc-form-group">
            <label class="svc-form-label">${esc(f.label || f.key)}</label>
            <input type="text" class="svc-form-input jd-e-field" data-i="${i}" value="${esc(f.value ?? '')}" maxlength="2000">
          </div>`).join('')}</div>` : ''}
        <div class="job-grid-2">
          <div class="svc-form-group">
            <label class="svc-form-label">Problem / customer request</label>
            <textarea id="jd-e-problem" class="svc-form-input svc-form-textarea" rows="3">${esc(j.problem || '')}</textarea>
          </div>
          <div class="svc-form-group">
            <label class="svc-form-label">Remark</label>
            <textarea id="jd-e-remark" class="svc-form-input svc-form-textarea" rows="3" placeholder="Item condition, e.g. screen cracked">${esc(j.remark || '')}</textarea>
          </div>
        </div>
        <div class="job-grid-3">
          <div class="svc-form-group">
            <label class="svc-form-label">Estimate from</label>
            <input type="number" min="0" step="0.01" id="jd-e-est-min" class="svc-form-input" value="${j.estimate_min ?? ''}">
          </div>
          <div class="svc-form-group">
            <label class="svc-form-label">Estimate to</label>
            <input type="number" min="0" step="0.01" id="jd-e-est-max" class="svc-form-input" value="${j.estimate_max ?? ''}">
          </div>
        </div>` : `
        <div class="jd-kv-grid">
          <dl class="job-kv">
            <dt>Customer</dt><dd>${esc(j.customer_name || '-')}</dd>
            <dt>Phone</dt><dd>${esc(j.customer_phone || '-')}</dd>
            ${j.customer_email ? `<dt>Email</dt><dd>${esc(j.customer_email)}</dd>` : ''}
            <dt>Received</dt><dd>${fmtDate(j.received_at, true)}${j.received_by ? ` · ${esc(j.received_by)}` : ''}</dd>
          </dl>
          <dl class="job-kv">
            <dt>Job</dt><dd>${esc(j.title)}${j.template_name ? ` <span class="job-sub">(${esc(j.template_name)})</span>` : ''}</dd>
            ${fields.map(f => `<dt>${esc(f.label)}</dt><dd>${esc(f.value)}</dd>`).join('')}
            <dt>Estimate</dt><dd>${estimateText(j.estimate_min, j.estimate_max)}</dd>
          </dl>
        </div>
        ${j.problem || j.remark ? `<div class="job-grid-2">
          ${j.problem ? `<div class="jd-note"><span>Problem</span><p>${esc(j.problem)}</p></div>` : ''}
          ${j.remark ? `<div class="jd-note"><span>Remark</span><p>${esc(j.remark)}</p></div>` : ''}
        </div>` : ''}`}
        </section>

        <section class="jt-sec" data-sec="progress">
        ${macSecHead('fa-list-check', 'Progress', issued ? 'Every status change and note on this job.' : 'Click the next step, add a note if you like, then press Update.')}
        ${issued ? '' : `
        <div class="jd-steps">${flow.map((s, i) => {
          const state = j.status?.is_cancelled ? '' : i < curIdx ? 'done' : i === curIdx ? 'current' : '';
          return `<button type="button" class="jd-step ${state}" data-id="${s.id}" style="--c:${esc(s.color || '#64748b')}" title="Move to ${esc(s.name)}">
            <span class="jd-step-dot">${state === 'done' ? '<i class="fa fa-check"></i>' : i + 1}</span>
            <span class="jd-step-name">${esc(s.name)}</span>
          </button>`;
        }).join('')}</div>
        <div class="jd-status-line">
          <input type="text" id="jd-status-note" class="svc-form-input" placeholder="Note (optional), e.g. replaced the screen">
          <button type="button" class="po-btn-primary" id="jd-status-btn"><i class="fa fa-plus"></i> Add note</button>
          ${cancelStatus && !j.status?.is_cancelled ? '<button type="button" class="po-btn-ghost jd-danger" id="jd-cancel-job"><i class="fa fa-ban"></i> Cancel job</button>' : ''}
        </div>`}
        <div class="jd-timeline">${logs.map((l, i) => `
          <div class="jd-tl-item${i >= 4 ? ' jd-tl-more' : ''}"${i >= 4 ? ' hidden' : ''}>
            <span class="jd-tl-dot${i === 0 ? ' first' : ''}"></span>
            <div class="jd-tl-body">
              <div class="jd-tl-what">${l.from_name && l.to_name && l.from_name !== l.to_name ? `${esc(l.from_name)} <i class="fa fa-arrow-right"></i> ` : ''}<b>${esc(l.to_name || '-')}</b></div>
              ${l.note ? `<div class="jd-tl-note">${esc(l.note)}</div>` : ''}
              <div class="jd-tl-when">${fmtDate(l.at, true)}${l.user ? ` · ${esc(l.user)}` : ''}</div>
            </div>
          </div>`).join('') || '<div class="job-help">No changes yet.</div>'}
          ${logs.length > 4 ? `<button type="button" class="jd-link" id="jd-tl-toggle">Show all ${logs.length} updates</button>` : ''}
        </div>
        </section>

        <section class="jt-sec" data-sec="money">
        ${macSecHead('fa-file-invoice-dollar', 'Billing', issued ? 'What the customer paid for.' : `Job types done, parts from stock and anything else. Estimate given: ${estimateText(j.estimate_min, j.estimate_max)}`)}
        <div class="jb-wrap">
          <table class="jb-table">
            <thead><tr>
              <th>Description</th><th class="num jb-c-qty">Qty</th><th class="num jb-c-price">Unit price</th>
              <th class="num jb-c-disc">Disc %</th><th class="jb-c-free">Free</th><th class="num jb-c-total">Total</th>${issued ? '' : '<th class="jb-c-x"></th>'}
            </tr></thead>
            <tbody id="jb-body">${billBodyHtml(issued)}</tbody>
          </table>
          ${issued ? '' : `
          <div class="jb-add-bar">
            <button type="button" class="jd-link jb-add" data-mode="all"><i class="fa fa-plus"></i> Add line</button>
            <button type="button" class="jd-link jb-add" data-mode="job_type"><i class="fa fa-toolbox"></i> Job type</button>
            <button type="button" class="jd-link jb-add" data-mode="product"><i class="fa fa-box"></i> Product from stock</button>
            <span class="jb-hint"><i class="fa fa-circle-info"></i> Ticked parts come out of stock when you save, the rest when the job is sold. Removing a part puts it back.</span>
          </div>`}
        </div>
        <div class="jd-money-cols">
          <div class="jd-money-col">
            <div class="jd-money" id="jb-sum">${billSumHtml()}</div>
          </div>
          <div class="jd-money-col">
            <div class="svc-form-label">Advance payments</div>
            <div class="jd-pay-list">${payments.map(p => `<div class="job-pay-row">
                <span><i class="fa ${p.type === 'refund' ? 'fa-rotate-left' : p.payment_method === 'card' ? 'fa-credit-card' : 'fa-money-bill'}"></i> ${fmtDate(p.paid_at, true)} · ${esc(p.payment_method)}${p.note ? `<div class="job-sub">${esc(p.note)}</div>` : ''}</span>
                <b class="${p.type === 'refund' ? 'neg' : ''}">${p.type === 'refund' ? '-' : ''}${money(p.amount)}</b>
              </div>`).join('') || '<div class="job-help">No advance taken yet.</div>'}</div>
            ${issued ? '' : `
            <div class="jd-pay-line">
              <input type="number" min="0" step="0.01" id="jd-pay-amount" class="svc-form-input" placeholder="Amount">
              <div class="job-seg" id="jd-pay-method">
                <button type="button" data-m="cash" class="active">Cash</button>
                <button type="button" data-m="card">Card</button>
              </div>
            </div>
            <div class="jd-pay-btns">
              <button type="button" class="po-btn-ghost" id="jd-pay-add"><i class="fa fa-plus"></i> Take advance</button>
              ${Number(j.advance_amount) > 0 ? '<button type="button" class="po-btn-ghost jd-danger" id="jd-pay-refund"><i class="fa fa-rotate-left"></i> Refund</button>' : ''}
            </div>`}
          </div>
        </div>
        </section>

        <section class="jt-sec" data-sec="notes">
        ${macSecHead('fa-calendar-check', 'Date and notes', 'When it is due back, and what was done. Notes stay in the shop.')}
        <div class="job-grid-3">
          <div class="svc-form-group">
            <label class="svc-form-label">Promised by ${dueChip}</label>
            <input type="date" id="jd-promised" class="svc-form-input" value="${ymd(j.promised_at)}">
          </div>
          <div class="svc-form-group">
            <label class="svc-form-label">Job warranty (days)</label>
            <input type="number" min="0" id="jd-warranty" class="svc-form-input" value="${j.warranty_days ?? ''}" placeholder="None"${issued ? ' disabled' : ''}>
            <div class="job-help">For the work done. Parts keep their own warranty on the bill.</div>
          </div>
        </div>
        <div class="svc-form-group">
          <label class="svc-form-label">Work notes (shop only)</label>
          <textarea id="jd-notes" class="svc-form-input svc-form-textarea" rows="3" placeholder="What was found, parts used…">${esc(j.notes || '')}</textarea>
        </div>
        </section>
        </div>
      </div>
      <div class="po-aim-footer mac-footer jt-footer">
        <button type="button" class="po-btn-ghost" id="jd-print"><i class="fa fa-print"></i> Print ticket</button>
        <span class="jt-foot-note" id="jd-dirty"${J.detailDirty ? '' : ' style="visibility:hidden"'}><i class="fa fa-circle" style="font-size:7px;color:#f59e0b"></i> Unsaved changes</span>
        <button type="button" class="po-btn-ghost" data-mac-cancel>Close</button>
        <button type="button" class="${issued || J.detailDirty ? 'po-btn-primary' : 'po-btn-ghost'}" id="jd-save"><i class="fa fa-floppy-disk"></i> Save changes</button>
        ${!issued ? `<button type="button" class="po-btn-primary" id="jd-collect"${inCart(j.id) ? ' disabled' : ''}><i class="fa fa-cart-plus"></i> ${inCart(j.id) ? 'In the cart' : 'Collect at POS'}</button>` : ''}
      </div>`, 'jt-window jd-window', { animate });

    const content = $('#jd-content');
    const syncNav = bindSectionNav(el, content);
    if (keepScroll) { content.scrollTop = keepScroll; syncNav(); }

    // Anything typed in the saved fields lights up "Save changes"
    const markDirty = e => {
      if (!e.target.closest('#jd-promised, #jd-warranty, #jd-notes, [id^="jd-e-"], .jd-e-field')) return;
      J.detailDirty = true;
      $('#jd-dirty').style.visibility = '';
      const s = $('#jd-save');
      s.classList.add('po-btn-primary'); s.classList.remove('po-btn-ghost');
    };
    content.addEventListener('input', markDirty);
    content.addEventListener('change', markDirty);
    bindBill();

    // Status steps: pick one, the button says what will happen
    const statusBtn = $('#jd-status-btn');
    const syncStatusBtn = () => {
      if (!statusBtn) return;
      const s = statusById(J.pickStatus);
      const same = Number(J.pickStatus) === Number(j.job_status_id);
      statusBtn.innerHTML = same ? '<i class="fa fa-plus"></i> Add note' : `<i class="fa fa-arrow-right"></i> Move to ${esc(s?.name || '')}`;
      $$('.jd-step').forEach(b => b.classList.toggle('picked', !same && Number(b.dataset.id) === Number(J.pickStatus)));
    };
    $$('.jd-step').forEach(b => b.addEventListener('click', () => {
      J.pickStatus = Number(J.pickStatus) === Number(b.dataset.id) ? j.job_status_id : Number(b.dataset.id);
      syncStatusBtn();
      $('#jd-status-note')?.focus();
    }));
    const applyStatus = async statusId => {
      const updated = await changeStatus(j, statusId, $('#jd-status-note')?.value.trim() || '');
      if (updated) {
        J.detail = withKeptInputs(updated);
        renderDetail(); refreshVisible();
      }
    };
    statusBtn?.addEventListener('click', () => applyStatus(Number(J.pickStatus)));
    $('#jd-status-note')?.addEventListener('keydown', e => { if (e.key === 'Enter') applyStatus(Number(J.pickStatus)); });
    $('#jd-cancel-job')?.addEventListener('click', async () => {
      const ok = await appConfirm({ title: `Cancel ${j.job_number}?`, message: 'The job is not charged. Add a note above first if you want to say why.', confirmText: '<i class="fa fa-ban"></i> Cancel job', cancelText: 'Keep job', danger: true, icon: 'fa-ban' });
      if (ok) applyStatus(cancelStatus.id);
    });
    $('#jd-tl-toggle')?.addEventListener('click', e => {
      const more = $$('.jd-tl-more');
      const show = more[0]?.hidden;
      more.forEach(x => { x.hidden = !show; });
      e.target.textContent = show ? 'Show less' : `Show all ${logs.length} updates`;
    });

    J.payMethod = 'cash';
    $$('#jd-pay-method button').forEach(b => b.addEventListener('click', () => {
      J.payMethod = b.dataset.m;
      $$('#jd-pay-method button').forEach(x => x.classList.toggle('active', x === b));
    }));
    $('#jd-pay-amount')?.addEventListener('keydown', e => { if (e.key === 'Enter') detailPayment('advance'); });
    $('#jd-save')?.addEventListener('click', async () => {
      if (J.saving) return;
      J.saving = true;
      setSaveBtn('saving');
      try {
        const ok = await saveDetail();
        setSaveBtn(ok ? 'saved' : 'idle');
      } catch (e) {
        setSaveBtn('idle');
        throw e;
      } finally {
        J.saving = false;
      }
    });
    $('#jd-edit-toggle')?.addEventListener('click', () => {
      J.detailEdit = !J.detailEdit;
      keepDetailInputs();
      renderDetail();
      if (J.detailEdit) $('#jd-e-name')?.focus();
    });
    $('#jd-pay-add')?.addEventListener('click', () => detailPayment('advance'));
    $('#jd-pay-refund')?.addEventListener('click', () => detailPayment('refund'));
    $('#jd-print')?.addEventListener('click', () => printTicket(j));
    $('#jd-collect')?.addEventListener('click', async () => {
      // Unsaved bill edits first, so the cart uses the right price
      if (J.detailEdit || J.billDirty) { const ok = await saveDetail({ quiet: true }); if (!ok) return; }
      if (await collect(J.detail, { goToPos: true })) closeModal('job-detail-modal');
    });
  }

  // A fresh job from the server, keeping what was typed but not saved yet
  function withKeptInputs(updated) {
    keepDetailInputs();
    const k = J.detail;
    // The bill being edited stays as it is (J.bill); a clean one follows the server.
    if (!J.billDirty) J.bill = billFromJob(updated);
    return { ...updated, notes: k.notes, promised_at: k.promised_at, warranty_days: k.warranty_days };
  }

  // Re-rendering the modal (Edit / Cancel edit) would wipe what was typed in the
  // always-visible inputs; carry those values over on the job object.
  function keepDetailInputs() {
    const j = J.detail;
    if (!j || !$('#jd-notes')) return;
    j.notes = $('#jd-notes').value;
    j.promised_at = $('#jd-promised').value || null;
    if (!j.is_issued) j.warranty_days = num($('#jd-warranty').value);
  }

  // "Save changes" button feedback: green spinner while saving, a green tick
  // when done, then back to normal.
  function setSaveBtn(state) {
    const b = $('#jd-save');
    if (!b) return;
    clearTimeout(J.saveBtnTimer);
    b.classList.remove('jd-saving', 'jd-saved');
    const idleHtml = '<i class="fa fa-floppy-disk"></i> Save changes';
    if (state === 'saving') {
      b.disabled = true;
      b.classList.add('jd-saving');
      b.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Saving...';
    } else if (state === 'saved') {
      b.disabled = false;
      b.classList.add('jd-saved');
      b.innerHTML = '<i class="fa fa-check jd-saved-tick"></i> Saved';
      J.saveBtnTimer = setTimeout(() => {
        if (!b.isConnected || !b.classList.contains('jd-saved')) return;
        b.classList.remove('jd-saved');
        b.innerHTML = idleHtml;
      }, 1800);
    } else {
      b.disabled = false;
      b.innerHTML = idleHtml;
    }
  }

  async function saveDetail({ quiet = false } = {}) {
    const j = J.detail;
    const body = {
      notes: $('#jd-notes').value.trim() || null,
      promised_at: $('#jd-promised').value || null,
    };
    if (!j.is_issued) {
      body.warranty_days = num($('#jd-warranty').value);
      const bill = billPayload();
      if (bill?.error) {
        showAlert($('#jd-alert'), bill.error);
        renderBillBody();
        $('#jd-content')?.scrollTo({ top: ($('.jt-sec[data-sec="money"]')?.offsetTop || 0) - 12, behavior: 'smooth' });
        return false;
      }
      if (bill) Object.assign(body, bill);
    }
    if (J.detailEdit) {
      const title = $('#jd-e-title').value.trim();
      if (!title) { showAlert($('#jd-alert'), 'Enter what the job is.'); $('#jd-e-title').focus(); return false; }
      const estMin = num($('#jd-e-est-min').value);
      const estMax = num($('#jd-e-est-max').value);
      if (estMin != null && estMax != null && estMax < estMin) { showAlert($('#jd-alert'), 'Estimate to cannot be less than estimate from.'); $('#jd-e-est-max').focus(); return false; }
      const editEmail = $('#jd-e-email').value.trim();
      if (editEmail && !isEmail(editEmail)) { showAlert($('#jd-alert'), 'Enter a valid email address, or leave it empty.'); $('#jd-e-email').focus(); return false; }
      Object.assign(body, {
        customer_name: $('#jd-e-name').value.trim() || null,
        customer_phone: $('#jd-e-phone').value.trim() || null,
        customer_email: editEmail || null,
        title,
        problem: $('#jd-e-problem').value.trim() || null,
        remark: $('#jd-e-remark').value.trim() || null,
        estimate_min: estMin,
        estimate_max: estMax,
        field_values: (j.field_values || []).map((f, i) => ({ ...f, value: $(`.jd-e-field[data-i="${i}"]`)?.value.trim() ?? f.value })),
      });
    }
    const res = await API.updateJobOrder(j.id, body);
    if (res.status !== 200) { showAlert($('#jd-alert'), firstError(res, 'Could not save the job')); return false; }
    J.detailEdit = false;
    J.detailDirty = false;
    J.detail = res.body?.data || { ...j, ...body };
    J.billDirty = false;
    J.bill = billFromJob(J.detail);
    // A note typed in "Progress" goes in with Save too, so it is not lost.
    const statusNote = $('#jd-status-note')?.value.trim();
    if (statusNote) {
      const updated = await changeStatus(J.detail, Number(J.pickStatus || J.detail.job_status_id), statusNote);
      if (updated) J.detail = updated;
    }
    if (!quiet) {
      // Online saves show on the button itself; offline still needs saying.
      if (res.offline) toast('Saved on this PC', 'info');
      renderDetail();
    }
    refreshVisible();
    return true;
  }

  async function detailPayment(type) {
    const j = J.detail;
    const amount = num($('#jd-pay-amount').value);
    if (!amount || amount <= 0) { showAlert($('#jd-alert'), 'Enter the amount.'); $('#jd-pay-amount').focus(); return; }
    if (type === 'refund' && amount > Number(j.advance_amount) + 0.005) { showAlert($('#jd-alert'), `Only ${formatMoney(j.advance_amount)} is held for this job.`); return; }
    if (type === 'refund') {
      const ok = await appConfirm({ title: 'Refund advance?', message: `Give ${formatMoney(amount)} back to ${j.customer_name || 'the customer'} (${J.payMethod})?`, confirmText: '<i class="fa fa-rotate-left"></i> Refund', icon: 'fa-hand-holding-dollar' });
      if (!ok) return;
    }
    const res = await API.addJobOrderPayment(j.id, { type, amount: r2(amount), payment_method: J.payMethod });
    if (res.status !== 201 && res.status !== 200) { showAlert($('#jd-alert'), firstError(res, 'Could not save the payment')); return; }
    toast(res.body?.message || 'Saved', res.offline ? 'info' : 'success');
    if (res.body?.data?.payments) J.detail = withKeptInputs(res.body.data);
    else J.detail = withKeptInputs({ ...j, advance_amount: r2(Number(j.advance_amount) + (type === 'refund' ? -amount : amount)) });
    renderDetail();
    refreshVisible();
  }

  // ══ Collect at the POS ═════════════════════════════════════════════════════
  async function collect(job, { goToPos = false } = {}) {
    if (!job) return false;
    if (job.is_issued) { toast(`Job ${job.job_number} was already handed over.`, 'error'); return false; }
    if (job.status?.is_cancelled) { toast(`Job ${job.job_number} is cancelled.`, 'error'); return false; }
    if (job.selling_price == null) {
      toast(`Set the selling price of ${job.job_number} first.`, 'error');
      if (J.detail?.id !== job.id) openDetail(job.id);
      return false;
    }
    if (!job.status?.can_issue) {
      const ok = await appConfirm({
        title: 'Job is not marked ready',
        message: `${job.job_number} is "${job.status?.name || 'no status'}". Hand it over and bill it anyway?`,
        confirmText: '<i class="fa fa-cart-plus"></i> Collect anyway', icon: 'fa-triangle-exclamation',
      });
      if (!ok) return false;
    }

    if (goToPos) { activateTab('pos'); if (state.posMode !== 'jobs') switchPosMode('jobs'); }
    const tab = activeTab();
    if (!tab) return false;
    if (inCart(job.id)) { toast(`${job.job_number} is already in the cart`, 'info'); return true; }

    // The bill lines show one by one under the job number (list rows carry no lines)
    let lines = Array.isArray(job.lines) ? job.lines : null;
    if (!lines) {
      const res = await API.jobOrder(job.id).catch(() => null);
      lines = res?.status === 200 ? (res.body?.data?.lines || []) : [];
    }
    if (inCart(job.id)) return true; // added while the lines were loading

    const price = r2(job.selling_price);
    tab.cart.push({
      id: job.id,
      name: `${job.job_number} - ${job.title}`,
      price, qty: 1,
      _key: `job:${job.id}`,
      _basePrice: price,
      _discountPct: null, _note: null,
      _type: 'job',
      _sku: job.job_number,
      _jobNumber: job.job_number,
      _jobTitle: job.title,
      _jobLines: cartJobLines(lines, job),
      _jobAdvance: Number(job.advance_amount) || 0,
      layerId: null, layerLabel: null, stock: null,
      warrantyType: null, warrantyDate: null,
      customRequirementValues: null,
    });

    // The job's customer goes on the bill when none is picked yet
    if (!tab._customer && job.pos_customer_id) {
      const res = await API.customer(job.pos_customer_id).catch(() => null);
      tab._customer = res?.status === 200 && res.body?.data
        ? res.body.data
        : { id: job.pos_customer_id, name: job.customer_name, phone: job.customer_phone };
      if (typeof renderCartCustomer === 'function') renderCartCustomer();
    }

    try { _beep.currentTime = 0; _beep.play().catch(() => {}); } catch (_) { /* no sound */ }
    renderCart();
    renderPosTabBar();
    renderPosJobs();
    const balance = r2(price - (Number(job.advance_amount) || 0));
    toast(`${job.job_number} added · ${balance >= 0 ? `balance ${formatMoney(balance)}` : `give back ${formatMoney(-balance)}`}`, 'info');
    return true;
  }

  // What the cart shows under the job number: each bill line with its own price.
  // A job billed before lines existed shows as one line at its price.
  function cartJobLines(lines, job) {
    const rows = (lines || []).map(l => {
      const qty = Number(l.quantity) || 1;
      const unit = Number(l.unit_price) || 0;
      const total = l.line_total != null ? Number(l.line_total) : (l.is_free ? 0 : r2(qty * unit * (1 - (Number(l.discount_percent) || 0) / 100)));
      return {
        description: l.description, type: l.line_type, qty, unit,
        discount: Number(l.discount_percent) || 0, free: !!l.is_free, total: r2(total), warranty: l.warranty || null,
      };
    });
    return rows.length ? rows : [{ description: job.title || 'Job', type: 'job_type', qty: 1, unit: r2(job.selling_price), discount: 0, free: false, total: r2(job.selling_price), warranty: job.warranty_days ? `${job.warranty_days} days` : null }];
  }

  // Cart block for a job: the job number on top, then its lines (used by app.js renderCart)
  function cartJobHtml(item, idx) {
    const icon = { job_type: 'fa-toolbox', product: 'fa-box', manual: 'fa-pen' };
    // A job put in a held cart before lines were shown: one line at its price
    const lines = item._jobLines?.length ? item._jobLines
      : [{ description: item._jobTitle || item.name, type: 'job_type', qty: 1, unit: Number(item.price) || 0, discount: 0, free: false, total: Number(item.price) || 0, warranty: null }];
    const qtyTxt = q => (q % 1 === 0 ? String(q) : q.toFixed(2));
    const advance = Number(item._jobAdvance) || 0;
    const disc = Number(item._discountPct) || 0;
    const total = r2(Number(item.price) * (1 - disc / 100));
    const balance = r2(total - advance);
    return `
      <div class="cij-head">
        <span class="cij-no"><i class="fa fa-toolbox"></i> ${esc(item._jobNumber || item._sku || 'Job')}</span>
        <span class="cij-title">${esc(item._jobTitle || '')}</span>
        <button class="ci-remove" data-action="remove" data-idx="${idx}" title="Take the job off the bill"><i class="fa fa-xmark"></i></button>
      </div>
      <div class="cij-lines">${lines.map(l => `
        <div class="cij-line${l.free ? ' is-free' : ''}">
          <i class="fa ${icon[l.type] || 'fa-pen'} cij-ico"></i>
          <div class="cij-desc">
            <span class="cij-name">${esc(l.description)}</span>
            <span class="cij-sub">${qtyTxt(l.qty)} × ${l.unit.toFixed(2)}${l.discount ? ` · -${l.discount}%` : ''}</span>
            ${l.warranty ? `<span class="cij-wty"><i class="fa fa-shield-halved"></i> ${esc(/lifetime/i.test(l.warranty) ? 'Lifetime' : l.warranty)}</span>` : ''}
          </div>
          <span class="cij-total">${l.free ? '<b class="cij-free">FREE</b>' : l.total.toFixed(2)}</span>
        </div>`).join('')}
      </div>
      <div class="cij-foot">
        ${disc ? `<span class="ci-badge ci-badge--discount"><i class="fa fa-tag"></i> ${disc}%</span>` : ''}
        ${advance > 0 ? `<span>Advance <b class="cij-adv">- ${advance.toFixed(2)}</b></span>` : ''}
        <span class="cij-bal">${balance >= 0 ? 'Balance' : 'Give back'} <b>${Math.abs(balance).toFixed(2)}</b></span>
      </div>`;
  }
  window.JobsCart = { html: cartJobHtml };

  // ══ POS → Jobs ═════════════════════════════════════════════════════════════
  function posSkeleton() {
    const el = $('#pos-jobs-section');
    if (!el || el.dataset.ready) return;
    el.dataset.ready = '1';
    el.innerHTML = `
      <div class="job-pos-bar">
        <i class="fa fa-magnifying-glass" style="color:var(--text-muted)"></i>
        <input type="text" id="jobs-pos-q" placeholder="Search job no, phone or name, or scan the ticket barcode…" autocomplete="off">
        <button class="job-btn primary" id="jobs-pos-new"><i class="fa fa-plus"></i> New Job</button>
        <button class="sb-icon-btn" id="jobs-pos-refresh" title="Refresh"><i class="fa fa-arrows-rotate"></i></button>
      </div>
      <div class="job-chipbar" id="jobs-pos-chips"></div>
      <div class="job-grid" id="jobs-pos-grid"></div>
      <div id="jobs-pos-pagination"></div>`;

    let timer = null;
    const input = $('#jobs-pos-q');
    input.addEventListener('input', () => {
      clearTimeout(timer);
      J.pos.q = input.value;
      timer = setTimeout(() => { J.pos.page = 1; loadPosJobs(); }, 300);
    });
    // Enter (or a barcode scanner) on one exact job number: straight into the cart
    input.addEventListener('keydown', async e => {
      if (e.key !== 'Enter') return;
      e.preventDefault();
      clearTimeout(timer);
      J.pos.q = input.value.trim();
      J.pos.page = 1;
      await loadPosJobs();
      const term = J.pos.q.toUpperCase();
      const exact = J.pos.rows.filter(j => [j.job_number, j.offline_ref].filter(Boolean).map(x => x.toUpperCase()).includes(term));
      const pick = exact.length === 1 ? exact[0] : (J.pos.rows.length === 1 ? J.pos.rows[0] : null);
      if (pick && !pick.is_issued) {
        if (await collect(pick)) { input.value = ''; J.pos.q = ''; J.pos.page = 1; loadPosJobs(); }
      }
    });
    $('#jobs-pos-new').addEventListener('click', () => openIntake({ from: 'pos' }));
    $('#jobs-pos-refresh').addEventListener('click', () => { J.setupAt = 0; loadPosJobs(); });
  }

  const POS_JOBS_PER_PAGE = 20;
  let posJobsSeq = 0;
  async function loadPosJobs() {
    posSkeleton();
    const seq = ++posJobsSeq;
    const grid = $('#jobs-pos-grid');
    if (!J.pos.rows.length) grid.innerHTML = '<div class="job-empty"><i class="fa fa-spinner fa-spin"></i></div>';
    await loadSetup();
    // Searching looks through every job, not just the selected chip
    const status = J.pos.q.trim() ? '' : J.pos.status;
    const res = await API.jobOrders(J.pos.q, status, J.pos.page, POS_JOBS_PER_PAGE);
    // A newer search / chip / page click superseded this request
    if (seq !== posJobsSeq) return;
    if (res.status !== 200) {
      $('#jobs-pos-pagination').innerHTML = '';
      grid.innerHTML = `<div class="job-empty" style="color:#ef4444"><i class="fa fa-circle-exclamation"></i>${esc(firstError(res, 'Failed to load jobs'))}</div>`;
      return;
    }
    J.pos.rows = res.body?.data || [];
    J.pos.counts = res.body?.counts || {};
    J.pos.meta = res.body?.meta || { total: J.pos.rows.length, page: 1, last_page: 1 };
    J.pos.page = J.pos.meta.page || 1;
    renderPosJobs();
    renderPosPager();
    setStatus(`Jobs · ${J.pos.counts.ready || 0} ready to collect`);
  }

  function renderPosPager() {
    const { page = 1, last_page = 1 } = J.pos.meta || {};
    if (typeof window.buildModePagination !== 'function') return;
    window.buildModePagination('#jobs-pos-pagination', { current_page: page, last_page }, p => {
      J.pos.page = p;
      loadPosJobs().then(() => { const g = $('#jobs-pos-grid'); if (g) g.scrollTop = 0; });
    });
  }

  function renderPosJobs() {
    const chips = $('#jobs-pos-chips');
    const grid = $('#jobs-pos-grid');
    if (!chips || !grid) return;
    const searching = !!J.pos.q.trim();
    chips.innerHTML = chipsHtml(J.pos.counts, searching ? '__none' : J.pos.status);
    chips.querySelectorAll('.job-chip').forEach(c => c.addEventListener('click', () => {
      J.pos.status = c.dataset.status;
      J.pos.q = '';
      J.pos.page = 1;
      $('#jobs-pos-q').value = '';
      loadPosJobs();
    }));

    if (!J.pos.rows.length) {
      grid.innerHTML = `<div class="job-empty"><i class="fa fa-toolbox"></i>${searching ? 'No job matches that search.' : J.pos.status === 'ready' ? 'No jobs are ready to collect.' : 'No jobs here.'}
        <div style="margin-top:12px"><button class="job-btn primary" id="jobs-pos-empty-new"><i class="fa fa-plus"></i> Take a new job in</button></div></div>`;
      $('#jobs-pos-empty-new')?.addEventListener('click', () => openIntake({ from: 'pos' }));
      return;
    }

    grid.innerHTML = J.pos.rows.map(j => {
      const due = j.selling_price != null ? r2(Number(j.selling_price) - Number(j.advance_amount || 0)) : null;
      const ready = isReady(j);
      const added = inCart(j.id);
      return `<div class="job-card${added ? ' in-cart' : ''}" data-id="${j.id}">
        <div class="job-card-top"><span class="job-card-no">${esc(j.job_number)}</span>${pill(j.status)}</div>
        <div class="job-card-title">${esc(j.title)}</div>
        <div class="job-card-cust"><span><i class="fa fa-user"></i> ${esc(j.customer_name || '-')}</span>${j.customer_phone ? `<span><i class="fa fa-phone"></i> ${esc(j.customer_phone)}</span>` : ''}</div>
        <div class="job-card-meta"><span>In ${fmtDate(j.received_at)}</span>${j.promised_at ? `<span>· Due ${fmtDate(j.promised_at)}</span>` : ''}${j.offline ? '<span class="job-offline-tag">Not uploaded</span>' : ''}</div>
        <div class="job-card-money">
          <span>Advance <b>${money(j.advance_amount)}</b></span>
          ${j.is_issued ? `<span>Sale <b>${esc(j.sale?.sale_number || '')}</b></span>`
            : due == null ? '<span style="color:#b45309">Price not set</span>'
            : `<span>${due >= 0 ? 'Balance' : 'Give back'} <span class="due">${money(Math.abs(due))}</span></span>`}
        </div>
        <div class="job-card-actions">
          <button class="job-btn sm jp-view" data-id="${j.id}"><i class="fa fa-eye"></i> View</button>
          ${!j.is_issued ? `<button class="job-btn sm ${ready ? 'success' : ''} jp-collect" data-id="${j.id}"${added ? ' disabled' : ''}><i class="fa fa-cart-plus"></i> ${added ? 'In cart' : 'Collect'}</button>` : ''}
        </div>
      </div>`;
    }).join('');

    grid.querySelectorAll('.job-card').forEach(card => card.addEventListener('click', e => {
      if (e.target.closest('button')) return;
      openDetail(Number(card.dataset.id));
    }));
    grid.querySelectorAll('.jp-view').forEach(b => b.addEventListener('click', () => openDetail(Number(b.dataset.id))));
    grid.querySelectorAll('.jp-collect').forEach(b => b.addEventListener('click', () => {
      const job = J.pos.rows.find(x => x.id === Number(b.dataset.id));
      if (job) collect(job);
    }));
  }

  // ══ Job ticket printing ════════════════════════════════════════════════════
  const COPY_CUSTOMER = 'CUSTOMER COPY';
  const COPY_SHOP = 'SHOP COPY';

  function ticketBarcodeSvg(text) {
    try {
      if (typeof JsBarcode !== 'function') return '';
      const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
      JsBarcode(svg, text, { format: 'CODE128', width: 1.6, height: 42, displayValue: false, margin: 0 });
      svg.setAttribute('style', 'display:block;margin:4px auto 0;max-width:100%');
      return svg.outerHTML;
    } catch (_) {
      return '';
    }
  }

  // Intake details marked "Print on bill" on the job type. Jobs saved before the
  // flag existed have no `print` key and keep printing every detail.
  function ticketFields(job) {
    return (job.field_values || []).filter(f => f.print !== false && f.value !== '' && f.value != null);
  }

  // Same layout as the sale receipt (Receipt Layout Editor): logo + size + gap,
  // business name, address and header text.
  function ticketInner(job, copy) {
    const s = state.receiptSettings || {};
    const bizName = s.show_business_name !== false ? (state._bizName || '') : '';
    const addr = s.show_business_address && s.receipt_address_line
      ? s.receipt_address_line.split('\n').map(l => `<div class="rcpt-biz-sub">${esc(l)}</div>`).join('') : '';
    const logoGap = typeof _rcptLogoGap === 'function' ? _rcptLogoGap(s) : 2;
    const logoScale = (typeof _rcptLogoSize === 'function' ? _rcptLogoSize(s) : 100) / 100;
    const meta = (l, v) => `<div class="rcpt-meta"><span>${esc(l)}</span><span>${esc(v)}</span></div>`;
    const fields = ticketFields(job);
    const due = job.selling_price != null ? r2(Number(job.selling_price) - Number(job.advance_amount || 0)) : null;
    const isShop = copy === COPY_SHOP;

    return `
      ${s.receipt_logo_url ? `<div class="rcpt-logo-wrap" style="margin-bottom:${logoGap}mm;--rcpt-logo-scale:${logoScale}"><img class="rcpt-logo-img" src="${esc(s.receipt_logo_url)}" alt=""></div>` : ''}
      ${bizName ? `<div class="rcpt-biz-name">${esc(bizName)}</div>` : ''}
      ${addr}
      ${s.receipt_header ? `<div class="rcpt-biz-sub">${esc(s.receipt_header)}</div>` : ''}
      <hr class="rcpt-divider">
      <div style="text-align:center;font-weight:700;font-size:9pt;letter-spacing:.06em">JOB TICKET - ${copy}</div>
      <div style="text-align:center;font-weight:700;font-size:16pt;margin:2px 0">${esc(job.job_number)}</div>
      ${ticketBarcodeSvg(job.job_number)}
      <hr class="rcpt-divider">
      ${meta('Received', fmtDate(job.received_at, true))}
      ${job.promised_at ? meta('Ready by', fmtDate(job.promised_at)) : ''}
      ${meta('Customer', job.customer_name || '-')}
      ${job.customer_phone ? meta('Phone', job.customer_phone) : ''}
      ${meta('Job', job.title)}
      ${job.template_name && job.template_name !== job.title ? meta('Type', job.template_name) : ''}
      ${fields.map(f => meta(f.label, f.value)).join('')}
      ${job.problem ? `<div class="rcpt-note" style="font-style:normal"><b>Problem:</b> ${esc(job.problem)}</div>` : ''}
      ${job.remark ? `<div class="rcpt-note" style="font-style:normal"><b>Remark:</b> ${esc(job.remark)}</div>` : ''}
      ${isShop && job.notes ? `<div class="rcpt-note"><b>Notes:</b> ${esc(job.notes)}</div>` : ''}
      <hr class="rcpt-divider">
      <div class="rcpt-totals">
        <div class="rcpt-total-row"><span>Estimate</span><span>${estimateText(job.estimate_min, job.estimate_max)}</span></div>
        ${job.selling_price != null ? `<div class="rcpt-total-row"><span>Price</span><span>${formatMoney(job.selling_price)}</span></div>` : ''}
        <div class="rcpt-total-row grand"><span>Advance paid</span><span>${formatMoney(job.advance_amount || 0)}</span></div>
        ${due != null && due > 0.005 ? `<div class="rcpt-total-row"><span>Balance to pay</span><span>${formatMoney(due)}</span></div>` : ''}
      </div>
      ${job.received_by ? meta('Received by', job.received_by) : ''}
      <div class="rcpt-thank" style="font-size:8.5pt;font-weight:600">${isShop
        ? 'Keep this copy with the item.'
        : 'Please bring this ticket when you collect your item.'}</div>`;
  }

  function ticketHtml(job, copy) {
    return `<div class="rcpt-paper" data-lang="en">${ticketInner(job, copy)}</div>`;
  }

  function ticketEscpos(job, copy) {
    const s = state.receiptSettings || {};
    const isShop = copy === COPY_SHOP;
    const fields = ticketFields(job);
    const due = job.selling_price != null ? r2(Number(job.selling_price) - Number(job.advance_amount || 0)) : null;
    const totals = [['Estimate', estimateText(job.estimate_min, job.estimate_max)]];
    if (job.selling_price != null) totals.push(['Price', Number(job.selling_price)]);
    totals.push(['Advance paid', Number(job.advance_amount || 0), true]);
    if (due != null && due > 0.005) totals.push(['Balance to pay', due]);
    const lines = [];
    if (job.problem) lines.push(`Problem: ${job.problem}`);
    if (job.remark) lines.push(`Remark: ${job.remark}`);
    if (isShop && job.notes) lines.push(`Notes: ${job.notes}`);

    return {
      businessName: s.show_business_name !== false ? (state._bizName || '') : '',
      logoUrl: s.receipt_logo_url || '',
      logoGap: typeof _rcptLogoGap === 'function' ? _rcptLogoGap(s) : 2,
      logoSize: typeof _rcptLogoSize === 'function' ? _rcptLogoSize(s) : 100,
      address: s.show_business_address ? (s.receipt_address_line || '') : '',
      header: s.receipt_header || '',
      footer: isShop ? 'Keep this copy with the item.' : 'Please bring this ticket to collect.',
      currency: state.currency || '',
      currencyPosition: typeof currencyPosition === 'function' ? currencyPosition() : 'after',
      title: `JOB TICKET - ${copy}`,
      numberLabel: 'Job No.:',
      saleNumber: job.job_number,
      date: fmtDate(job.received_at, true),
      customer: job.customer_name || '',
      cashier: job.received_by || '',
      extraRows: [
        ...(job.customer_phone ? [['Phone', job.customer_phone]] : []),
        ['Job', job.title],
        ...(job.promised_at ? [['Ready by', fmtDate(job.promised_at)]] : []),
        ...fields.map(f => [f.label, f.value]),
      ],
      ticket: true,
      ticketLines: lines,
      ticketTotals: totals,
      barcode: job.job_number,
    };
  }

  // Settings → Printer decides: silent print on → straight to the printer;
  // silent print off (or no printer chosen) → the ticket is shown first.
  async function printTicket(job, copies = [COPY_CUSTOMER, COPY_SHOP]) {
    if (!job) return;
    const api = window.electronAPI;
    if (!api) return;
    const cfg = await api.getPrinterConfig().catch(() => null);
    if (!cfg?.name || cfg.silent === false) { showTicketPreview(job, copies, cfg); return; }
    await sendTicket(job, copies, cfg);
  }

  function showTicketPreview(job, copies, cfg) {
    const paper = cfg?.paperWidth === 58 ? '58' : '80';
    let el = document.getElementById('job-ticket-modal');
    if (!el) {
      el = document.createElement('div');
      el.id = 'job-ticket-modal';
      el.className = 'modal-overlay';
      el.addEventListener('mousedown', e => { if (e.target === el) el.style.display = 'none'; });
      document.body.appendChild(el);
    }
    const papers = copies.map(c => `<div class="rcpt-paper job-ticket-paper" data-lang="en" data-paper="${paper}">${ticketInner(job, c)}</div>`)
      .join('<div class="job-ticket-cut"><i class="fa fa-scissors"></i> cut here</div>');
    el.innerHTML = `<div class="rcpt-shell job-ticket-shell">
      <div class="rcpt-toolbar">
        <span class="rcpt-toolbar-title"><i class="fa fa-toolbox"></i> Job ticket · ${esc(job.job_number)}</span>
        <div class="rcpt-toolbar-actions">
          ${copies.length > 1 ? `
          <button class="rcpt-btn-close" data-copy="${COPY_CUSTOMER}"><i class="fa fa-user"></i> Customer copy</button>
          <button class="rcpt-btn-close" data-copy="${COPY_SHOP}"><i class="fa fa-store"></i> Shop copy</button>` : ''}
          <button class="rcpt-btn-print" data-copy="all"><i class="fa fa-print"></i> Print${copies.length > 1 ? ' both' : ''}</button>
          <button class="rcpt-btn-close" data-close><i class="fa fa-xmark"></i> Close</button>
        </div>
      </div>
      <div class="rcpt-preview-wrap job-ticket-wrap">${papers}</div>
    </div>`;
    if (typeof _rcptApplyMarginVars === 'function') el.querySelectorAll('.job-ticket-paper').forEach(p => _rcptApplyMarginVars(p));
    el.querySelector('[data-close]').addEventListener('click', () => { el.style.display = 'none'; });
    el.querySelectorAll('[data-copy]').forEach(b => b.addEventListener('click', async () => {
      const pick = b.dataset.copy === 'all' ? copies : [b.dataset.copy];
      b.disabled = true;
      await sendTicket(job, pick, cfg);
      b.disabled = false;
    }));
    el.style.display = 'flex';
  }

  async function sendTicket(job, copies, cfg) {
    const api = window.electronAPI;
    const paperWidth = cfg?.paperWidth || 80;
    const margins = typeof _rcptMargins === 'function' ? _rcptMargins() : {};
    const virtual = typeof _isVirtualPrinter === 'function' ? _isVirtualPrinter(cfg?.name) : false;
    try {
      if (cfg?.name && cfg?.mode !== 'html' && !virtual) {
        for (const copy of copies) {
          const res = await api.printReceiptEscpos({ receipt: ticketEscpos(job, copy), name: cfg.name, paperWidth, margins });
          if (res && !res.success) { toast(res.error || 'Print failed', 'error'); return; }
        }
      } else if (cfg?.name) {
        // One print job per copy so the printer auto-cuts between them. The system
        // dialog (silent off) is shown for the first copy only; the rest follow
        // silently to the same printer once the cashier has confirmed.
        for (let i = 0; i < copies.length; i++) {
          const silent = i > 0 ? true : cfg.silent !== false;
          const res = await api.printReceiptThermal({ html: ticketHtml(job, copies[i]), name: cfg.name, silent, paperWidth, margins });
          if (res?.cancelled) return;
          if (res && !res.success) { toast(res.error || 'Print failed', 'error'); return; }
        }
      } else {
        // No printer set: one preview with both copies (it has its own Print button)
        const html = copies.map(c => ticketHtml(job, c)).join('<div style="border-top:1px dashed #000;margin:14px 0 10px;text-align:center;font-size:8pt">cut here</div>');
        const res = await api.previewReceiptPdf({ html, paperWidth, margins });
        if (res && !res.success) toast(res.error || 'Could not open the print preview', 'error');
      }
    } catch (err) {
      toast(`Print failed: ${err?.message || err}`, 'error');
    }
  }

  // ══ Wiring ═════════════════════════════════════════════════════════════════
  function refreshVisible() {
    if ($('#svc-jobs-view')?.style.display === 'flex') loadSvcJobs();
    if (state.posMode === 'jobs' && $('#pos-jobs-section')?.style.display !== 'none') loadPosJobs();
  }

  function showSvcView(view) {
    if (view === 'jobs') loadSvcJobs();
    if (view === 'job-templates') loadTemplates();
    if (view === 'job-statuses') loadStatuses();
  }

  const goSvc = view => () => { activateTab('services'); switchSvcView(view); };
  $('#rb-svc-new-job')?.addEventListener('click', () => openIntake({ from: 'services' }));
  $('#rb-svc-jobs')?.addEventListener('click', goSvc('jobs'));
  $('#rb-svc-job-templates')?.addEventListener('click', goSvc('job-templates'));
  $('#rb-svc-job-statuses')?.addEventListener('click', goSvc('job-statuses'));

  window.Jobs = {
    showSvcView,
    showPos: () => { loadPosJobs(); setTimeout(() => $('#jobs-pos-q')?.focus(), 40); },
    // Called after a checkout with job lines: they are handed over now
    afterSale: () => { J.pos.rows = []; refreshVisible(); },
    openIntake,
    openDetail,
    printTicket,
  };
})();
