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
    pos: { q: '', status: 'ready', rows: [], counts: {} },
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

  function closeModal(id) {
    const el = document.getElementById(id);
    if (el) el.style.display = 'none';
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
      options: (f.options || []).join(', '), required: !!f.required,
    }));

    const el = modal('job-tpl-modal', `
      ${header('fa-clone', t ? 'Edit Job Type' : 'New Job Type')}
      <div class="svc-new-modal-body">
        <div class="svc-form-alert" id="jt-alert" style="display:none"></div>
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

        <div class="job-section-title">Pricing</div>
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

        <div class="job-section-title">Status flow</div>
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

        <div style="display:flex;align-items:center;justify-content:space-between">
          <div class="job-section-title" style="margin:0">Details asked at intake</div>
          <button type="button" class="job-btn sm" id="jt-add-field"><i class="fa fa-plus"></i> Add field</button>
        </div>
        <div class="job-help" style="margin-top:-8px">e.g. Brand, Model, Serial / IMEI, Password, Accessories received, Condition.</div>
        <div id="jt-fields" style="display:flex;flex-direction:column;gap:8px"></div>

        <label class="job-check" style="align-items:center">
          <input type="checkbox" id="jt-active"${t?.is_active === false ? '' : ' checked'}>
          <div><b>Active</b><small>Shown when taking a new job in.</small></div>
        </label>
      </div>
      <div class="svc-new-modal-footer">
        <button class="svc-form-btn svc-form-btn--ghost" data-close>Cancel</button>
        <button class="svc-form-btn svc-form-btn--primary" id="jt-save"><i class="fa fa-check"></i> ${t ? 'Save Job Type' : 'Create Job Type'}</button>
      </div>`, 'wide');

    const syncAdv = () => {
      const type = $('#jt-adv-type').value;
      $('#jt-adv-value').disabled = type === 'none';
      $('#jt-adv-label').textContent = type === 'percent' ? 'Advance %' : 'Advance amount';
    };
    $('#jt-adv-type').addEventListener('change', syncAdv);
    syncAdv();
    $('#jt-add-field').addEventListener('click', () => {
      J.tpl.fields.push({ _id: ++J.tpl.seq, key: '', label: '', type: 'text', options: '', required: false });
      renderTemplateFields();
      setTimeout(() => [...el.querySelectorAll('#jt-fields .jt-f-label')].pop()?.focus(), 30);
    });
    $('#jt-save').addEventListener('click', saveTemplate);
    renderTemplateFields();
    setTimeout(() => $('#jt-name')?.focus(), 40);
  }

  function renderTemplateFields() {
    const box = $('#jt-fields');
    if (!box) return;
    const fs = J.tpl.fields;
    if (!fs.length) {
      box.innerHTML = '<div class="job-help" style="text-align:center;padding:10px;border:1px dashed var(--border);border-radius:9px">No fields yet. Every job still has the customer, problem and notes.</div>';
      return;
    }
    const types = [['text', 'Text'], ['textarea', 'Long text'], ['select', 'Dropdown'], ['radio', 'Choice buttons'], ['number', 'Number'], ['date', 'Date'], ['checkbox', 'Yes / No']];
    box.innerHTML = fs.map((f, i) => `
      <div class="job-field-row" data-id="${f._id}">
        <div class="job-field-main">
          <select class="svc-form-input jt-f-type">${types.map(([v, l]) => `<option value="${v}"${f.type === v ? ' selected' : ''}>${l}</option>`).join('')}</select>
          <input type="text" class="svc-form-input jt-f-label" placeholder="Label, e.g. Serial / IMEI" value="${esc(f.label)}">
          <label class="job-field-req"><input type="checkbox" class="jt-f-req"${f.required ? ' checked' : ''}> Required</label>
          <button type="button" class="job-icon-btn jt-f-up" title="Move up"${i === 0 ? ' disabled' : ''}><i class="fa fa-arrow-up"></i></button>
          <button type="button" class="job-icon-btn jt-f-down" title="Move down"${i === fs.length - 1 ? ' disabled' : ''}><i class="fa fa-arrow-down"></i></button>
          <button type="button" class="job-icon-btn danger jt-f-del" title="Remove"><i class="fa fa-xmark"></i></button>
        </div>
        <input type="text" class="svc-form-input jt-f-options" placeholder="Options, comma separated (e.g. Charger, Bag, Battery)"
          style="display:${f.type === 'select' || f.type === 'radio' ? '' : 'none'}" value="${esc(f.options)}">
      </div>`).join('');

    box.querySelectorAll('.job-field-row').forEach(row => {
      const f = fs.find(x => x._id === Number(row.dataset.id));
      const idx = fs.indexOf(f);
      row.querySelector('.jt-f-type').addEventListener('change', e => { f.type = e.target.value; renderTemplateFields(); });
      row.querySelector('.jt-f-label').addEventListener('input', e => { f.label = e.target.value; });
      row.querySelector('.jt-f-req').addEventListener('change', e => { f.required = e.target.checked; });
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
    if (badField) { showAlert(alertEl, `Add the options for "${badField.label}".`); return; }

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
        key: f.key || undefined, label: f.label.trim(), type: f.type, required: f.required,
        options: (f.type === 'select' || f.type === 'radio') ? f.options.split(',').map(o => o.trim()).filter(Boolean) : [],
      })),
    };

    const btn = $('#jt-save');
    btn.disabled = true;
    const res = J.tpl.edit ? await API.updateJobTemplate(J.tpl.edit.id, body) : await API.createJobTemplate(body);
    btn.disabled = false;
    if (res.status !== 200 && res.status !== 201) { showAlert(alertEl, firstError(res, 'Could not save the job type')); return; }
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
    tbody.querySelectorAll('.jobst-edit').forEach(b => b.addEventListener('click', () => openStatusModal(statusById(b.dataset.id))));
    tbody.querySelectorAll('.jobst-del').forEach(b => b.addEventListener('click', async () => {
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
    const check = (id, on, title, help) => `<label class="job-check"><input type="checkbox" id="${id}"${on ? ' checked' : ''}><div><b>${title}</b><small>${help}</small></div></label>`;
    modal('job-status-modal', `
      ${header('fa-list-ol', s ? 'Edit Status' : 'New Status')}
      <div class="svc-new-modal-body">
        <div class="svc-form-alert" id="js-alert" style="display:none"></div>
        <div class="svc-form-group">
          <label class="svc-form-label">Name <span class="job-req">*</span></label>
          <input type="text" id="js-name" class="svc-form-input" placeholder="e.g. Waiting for Parts" value="${esc(s?.name || '')}">
        </div>
        <div class="svc-form-group">
          <label class="svc-form-label">Colour</label>
          <div class="job-swatches" id="js-swatches">
            ${STATUS_COLORS.map(c => `<span class="job-swatch${c === color ? ' active' : ''}" data-c="${c}" style="background:${c}"></span>`).join('')}
            <input type="color" id="js-color" value="${esc(color)}" style="width:34px;height:26px;border:none;background:none;cursor:pointer">
          </div>
        </div>
        ${check('js-initial', s?.is_initial, 'New jobs start here', 'Used when a job type does not choose its own start status.')}
        ${check('js-issue', s?.can_issue, 'Ready to collect at the POS', 'Jobs in this status show under "Ready to collect" and can be handed over and paid.')}
        ${check('js-closed', s?.is_closed, 'Closed', 'The job is finished (e.g. Delivered). It leaves the open job lists.')}
        ${check('js-cancelled', s?.is_cancelled, 'Cancelled', 'The job is not charged. Its advance can be refunded when moved here.')}
        ${check('js-active', s ? s.is_active : true, 'Active', 'Turned off statuses are hidden from the status lists.')}
      </div>
      <div class="svc-new-modal-footer">
        <button class="svc-form-btn svc-form-btn--ghost" data-close>Cancel</button>
        <button class="svc-form-btn svc-form-btn--primary" id="js-save"><i class="fa fa-check"></i> ${s ? 'Save Status' : 'Create Status'}</button>
      </div>`, 'narrow');

    $$('#js-swatches .job-swatch').forEach(sw => sw.addEventListener('click', () => {
      $$('#js-swatches .job-swatch').forEach(x => x.classList.toggle('active', x === sw));
      $('#js-color').value = sw.dataset.c;
    }));
    $('#js-color').addEventListener('input', () => $$('#js-swatches .job-swatch').forEach(x => x.classList.remove('active')));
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
      <div class="svc-new-modal-body">
        <div class="svc-form-alert" id="ji-alert" style="display:none"></div>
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

        <div class="job-section-title">Customer</div>
        <div class="job-cust-wrap" id="ji-cust-wrap">
          <div id="ji-cust-picked" style="display:none"></div>
          <input type="text" id="ji-cust-q" class="svc-form-input" placeholder="Search customers by name or phone…" autocomplete="off" style="width:100%">
          <div class="job-cust-results" id="ji-cust-results" style="display:none"></div>
        </div>
        <div class="job-grid-2">
          <div class="svc-form-group">
            <label class="svc-form-label">Name</label>
            <input type="text" id="ji-name" class="svc-form-input" placeholder="Customer name">
          </div>
          <div class="svc-form-group">
            <label class="svc-form-label">Phone</label>
            <input type="text" id="ji-phone" class="svc-form-input" placeholder="Mobile number">
          </div>
          <div class="svc-form-group" style="grid-column:1/-1">
            <label class="svc-form-label">Email <span class="job-sub">(optional)</span></label>
            <input type="email" id="ji-email" class="svc-form-input" placeholder="customer@example.com" maxlength="191">
          </div>
        </div>

        <div id="ji-fields-wrap">
          <div class="job-section-title" style="margin-bottom:8px">Item details</div>
          <div class="job-grid-2" id="ji-fields"></div>
        </div>

        <div class="svc-form-group">
          <label class="svc-form-label">Problem / customer request</label>
          <textarea id="ji-problem" class="svc-form-input svc-form-textarea" rows="2" placeholder="What the customer says is wrong, what to do"></textarea>
        </div>

        <div class="job-section-title">Estimate &amp; payment</div>
        <div class="job-grid-3">
          <div class="svc-form-group">
            <label class="svc-form-label">Estimate from</label>
            <input type="number" min="0" step="0.01" id="ji-est-min" class="svc-form-input" placeholder="e.g. 5000">
          </div>
          <div class="svc-form-group">
            <label class="svc-form-label">Estimate to</label>
            <input type="number" min="0" step="0.01" id="ji-est-max" class="svc-form-input" placeholder="e.g. 10000">
          </div>
          <div class="svc-form-group">
            <label class="svc-form-label">Promised by</label>
            <input type="date" id="ji-promised" class="svc-form-input">
          </div>
        </div>
        <div class="job-grid-3">
          <div class="svc-form-group">
            <label class="svc-form-label">Advance received</label>
            <input type="number" min="0" step="0.01" id="ji-advance" class="svc-form-input" placeholder="0.00">
          </div>
          <div class="svc-form-group">
            <label class="svc-form-label">Paid by</label>
            <div class="job-seg" id="ji-method">
              <button type="button" data-m="cash" class="active"><i class="fa fa-money-bill"></i> Cash</button>
              <button type="button" data-m="card"><i class="fa fa-credit-card"></i> Card</button>
            </div>
          </div>
          <div class="svc-form-group">
            <label class="svc-form-label">Selling price (if known)</label>
            <input type="number" min="0" step="0.01" id="ji-price" class="svc-form-input" placeholder="Set when finished">
          </div>
        </div>
        <label class="job-check" style="align-items:center">
          <input type="checkbox" id="ji-print" checked>
          <div><b>Print job tickets</b><small>A customer copy and a shop copy, each with the job number and barcode.</small></div>
        </label>
      </div>
      <div class="svc-new-modal-footer">
        <button class="svc-form-btn svc-form-btn--ghost" data-close>Cancel</button>
        <button class="svc-form-btn svc-form-btn--primary" id="ji-save"><i class="fa fa-check"></i> Create Job</button>
      </div>`);

    $('#ji-template').addEventListener('change', applyIntakeTemplate);
    $$('#ji-method button').forEach(b => b.addEventListener('click', () => {
      J.intake.method = b.dataset.m;
      $$('#ji-method button').forEach(x => x.classList.toggle('active', x === b));
    }));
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
      values.push({ key: f.key, label: f.label, type: f.type, value });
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
          : `<div class="job-cust-item" data-none><span>No customer found. Type the name and phone below for a walk-in customer.</span></div>`;
        box.style.display = '';
        box.querySelectorAll('.job-cust-item[data-id]').forEach(row => row.addEventListener('click', () => {
          const c = list.find(x => x.id === Number(row.dataset.id));
          if (c) pickCustomer(c);
        }));
        box.querySelector('[data-none]')?.addEventListener('click', () => { box.style.display = 'none'; $('#ji-name').value = q; $('#ji-phone').focus(); });
      }, 300);
    });
    input.addEventListener('blur', () => setTimeout(() => { box.style.display = 'none'; }, 200));
  }

  function pickCustomer(c) {
    J.intake.customer = c;
    $('#ji-name').value = c.name || '';
    $('#ji-phone').value = c.phone || '';
    $('#ji-email').value = c.email || '';
    $('#ji-cust-q').style.display = 'none';
    $('#ji-cust-results').style.display = 'none';
    const picked = $('#ji-cust-picked');
    picked.style.display = '';
    picked.className = 'job-cust-picked';
    picked.innerHTML = `<span><i class="fa fa-user"></i> <b>${esc(c.name)}</b> ${c.phone ? `· ${esc(c.phone)}` : ''}</span>
      <button type="button" class="job-icon-btn" id="ji-cust-clear" title="Change customer"><i class="fa fa-xmark"></i></button>`;
    $('#ji-cust-clear').addEventListener('click', () => {
      J.intake.customer = null;
      picked.style.display = 'none';
      $('#ji-cust-q').style.display = '';
      $('#ji-cust-q').value = '';
      $('#ji-cust-q').focus();
    });
  }

  async function saveIntake() {
    const alertEl = $('#ji-alert');
    const t = intakeTemplate();
    const name = $('#ji-name').value.trim();
    const phone = $('#ji-phone').value.trim();
    const email = $('#ji-email').value.trim();
    const title = $('#ji-title').value.trim();
    if (!J.intake.customer && !name && !phone) { showAlert(alertEl, 'Pick a customer, or enter the customer name or phone.'); $('#ji-cust-q').focus(); return; }
    if (email && !isEmail(email)) { showAlert(alertEl, 'Enter a valid email address, or leave it empty.'); $('#ji-email').focus(); return; }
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
      pos_customer_id: J.intake.customer?.id ?? null,
      customer_name: name || null,
      customer_phone: phone || null,
      customer_email: email || null,
      title,
      field_values: values,
      problem: $('#ji-problem').value.trim() || null,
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
    renderDetail();
  }

  function renderDetail() {
    const j = J.detail;
    if (!j) return;
    const issued = j.is_issued;
    const due = j.selling_price != null ? r2(Number(j.selling_price) - Number(j.advance_amount || 0)) : null;
    const fields = (j.field_values || []).filter(f => f.value !== '' && f.value != null);

    modal('job-detail-modal', `
      ${header('fa-toolbox', esc(j.job_number), ` <span style="margin-left:8px">${pill(j.status)}</span>${j.offline_ref && j.offline_ref !== j.job_number ? ` <span class="job-sub" style="margin-left:6px">Ticket ${esc(j.offline_ref)}</span>` : ''}`)}
      <div class="svc-new-modal-body">
        <div class="svc-form-alert" id="jd-alert" style="display:none"></div>
        ${issued ? `<div class="job-banner"><i class="fa fa-circle-check"></i> Handed over on sale ${esc(j.sale?.sale_number || '')} · ${fmtDate(j.issued_at, true)}</div>`
          : isReady(j) ? `<div class="job-banner info"><i class="fa fa-cart-shopping"></i> Ready to collect. Use "Collect at POS" to bill the customer.</div>` : ''}
        ${j.offline ? '<div class="job-banner warn"><i class="fa fa-cloud-arrow-up"></i> Saved on this PC. It uploads when the internet is back.</div>' : ''}
        <div class="job-detail-cols">
          <div style="display:flex;flex-direction:column;gap:12px">
            <div class="job-card-box">
              <div class="job-box-head">
                <div class="job-section-title" style="margin:0">Job details</div>
                <button class="job-btn sm" id="jd-edit-toggle">${J.detailEdit ? '<i class="fa fa-xmark"></i> Cancel edit' : '<i class="fa fa-pen"></i> Edit'}</button>
              </div>
              ${J.detailEdit ? `
              <div class="job-grid-2">
                <div class="svc-form-group">
                  <label class="svc-form-label">Customer name</label>
                  <input type="text" id="jd-e-name" class="svc-form-input" value="${esc(j.customer_name || '')}" maxlength="150">
                </div>
                <div class="svc-form-group">
                  <label class="svc-form-label">Phone</label>
                  <input type="text" id="jd-e-phone" class="svc-form-input" value="${esc(j.customer_phone || '')}" maxlength="40">
                </div>
              </div>
              <div class="svc-form-group">
                <label class="svc-form-label">Email <span class="job-sub">(optional)</span></label>
                <input type="email" id="jd-e-email" class="svc-form-input" value="${esc(j.customer_email || '')}" maxlength="191">
              </div>
              <div class="svc-form-group">
                <label class="svc-form-label">Job <span class="job-req">*</span></label>
                <input type="text" id="jd-e-title" class="svc-form-input" value="${esc(j.title || '')}" maxlength="191">
              </div>
              ${(j.field_values || []).length ? `<div class="job-grid-2">${(j.field_values || []).map((f, i) => `
                <div class="svc-form-group">
                  <label class="svc-form-label">${esc(f.label || f.key)}</label>
                  <input type="text" class="svc-form-input jd-e-field" data-i="${i}" value="${esc(f.value ?? '')}" maxlength="2000">
                </div>`).join('')}</div>` : ''}
              <div class="svc-form-group">
                <label class="svc-form-label">Problem / customer request</label>
                <textarea id="jd-e-problem" class="svc-form-input svc-form-textarea" rows="2">${esc(j.problem || '')}</textarea>
              </div>
              <div class="job-grid-2">
                <div class="svc-form-group">
                  <label class="svc-form-label">Estimate from</label>
                  <input type="number" min="0" step="0.01" id="jd-e-est-min" class="svc-form-input" value="${j.estimate_min ?? ''}">
                </div>
                <div class="svc-form-group">
                  <label class="svc-form-label">Estimate to</label>
                  <input type="number" min="0" step="0.01" id="jd-e-est-max" class="svc-form-input" value="${j.estimate_max ?? ''}">
                </div>
              </div>` : `
              <dl class="job-kv">
                <dt>Customer</dt><dd>${esc(j.customer_name || '-')}</dd>
                <dt>Phone</dt><dd>${esc(j.customer_phone || '-')}</dd>
                ${j.customer_email ? `<dt>Email</dt><dd>${esc(j.customer_email)}</dd>` : ''}
                <dt>Job</dt><dd>${esc(j.title)}${j.template_name ? ` <span class="job-sub">(${esc(j.template_name)})</span>` : ''}</dd>
                <dt>Received</dt><dd>${fmtDate(j.received_at, true)}${j.received_by ? ` · ${esc(j.received_by)}` : ''}</dd>
                ${fields.map(f => `<dt>${esc(f.label)}</dt><dd>${esc(f.value)}</dd>`).join('')}
                ${j.problem ? `<dt>Problem</dt><dd style="white-space:pre-wrap">${esc(j.problem)}</dd>` : ''}
              </dl>`}
            </div>
            <div class="job-grid-2">
              <div class="svc-form-group">
                <label class="svc-form-label">Promised by</label>
                <input type="date" id="jd-promised" class="svc-form-input" value="${ymd(j.promised_at)}">
              </div>
              <div class="svc-form-group">
                <label class="svc-form-label">Warranty (days)</label>
                <input type="number" min="0" id="jd-warranty" class="svc-form-input" value="${j.warranty_days ?? ''}" placeholder="None"${issued ? ' disabled' : ''}>
              </div>
            </div>
            <div class="svc-form-group">
              <label class="svc-form-label">Work notes (shop only)</label>
              <textarea id="jd-notes" class="svc-form-input svc-form-textarea" rows="3" placeholder="What was found, parts used…">${esc(j.notes || '')}</textarea>
            </div>
            ${issued ? '' : `
            <div class="job-card-box">
              <div class="job-section-title" style="margin:0">Change status</div>
              <div class="job-inline">
                <select id="jd-status" class="svc-form-input">${activeStatuses().map(s => `<option value="${s.id}"${s.id === j.job_status_id ? ' selected' : ''}>${esc(s.name)}</option>`).join('')}</select>
                <button class="job-btn" id="jd-status-btn"><i class="fa fa-arrows-rotate"></i> Update</button>
              </div>
              <input type="text" id="jd-status-note" class="svc-form-input" placeholder="Note (optional), e.g. replaced the screen - saved to History below">
            </div>`}
            <div class="job-card-box">
              <div class="job-section-title" style="margin:0">History</div>
              <div class="job-log">${(j.logs || []).slice().reverse().map(l => `
                <div class="job-log-item">
                  <div class="when">${fmtDate(l.at, true)}</div>
                  <div class="what">${l.from_name && l.to_name && l.from_name !== l.to_name ? `${esc(l.from_name)} <i class="fa fa-arrow-right" style="font-size:9px;color:var(--text-muted)"></i> ` : ''}<b>${esc(l.to_name || '-')}</b>
                    ${l.note || l.user ? `<small>${esc(l.note || '')}${l.note && l.user ? ' · ' : ''}${esc(l.user || '')}</small>` : ''}</div>
                </div>`).join('') || '<div class="job-help">No changes yet.</div>'}</div>
            </div>
          </div>

          <div style="display:flex;flex-direction:column;gap:12px">
            <div class="job-card-box">
              <div class="job-money-row"><span>Estimate</span><b>${estimateText(j.estimate_min, j.estimate_max)}</b></div>
              ${J.canSeeCost ? `
              <div class="svc-form-group">
                <label class="svc-form-label">Job cost (shop only)</label>
                <input type="number" min="0" step="0.01" id="jd-cost" class="svc-form-input" value="${j.cost_amount ?? ''}" placeholder="Parts + labour">
              </div>` : ''}
              <div class="svc-form-group">
                <label class="svc-form-label">Selling price <span class="job-req">*</span></label>
                <input type="number" min="0" step="0.01" id="jd-price" class="svc-form-input" value="${j.selling_price ?? ''}" placeholder="What the customer pays"${issued ? ' disabled' : ''}>
              </div>
              ${J.canSeeCost && j.cost_amount != null && j.selling_price != null ? `<div class="job-money-row"><span>Profit</span><b>${money(Number(j.selling_price) - Number(j.cost_amount))}</b></div>` : ''}
              <div class="job-money-row"><span>Advance held</span><b style="color:#16a34a">${money(j.advance_amount)}</b></div>
              <div class="job-money-row total"><span>${issued ? 'Paid on hand-over' : 'Balance to pay'}</span><span id="jd-due">${due == null ? 'Set the price' : money(Math.max(0, due))}</span></div>
              ${due != null && due < -0.005 && !issued ? `<div class="job-help">The advance is more than the price: ${money(-due)} is given back at the POS.</div>` : ''}
            </div>

            <div class="job-card-box">
              <div style="display:flex;justify-content:space-between;align-items:center">
                <div class="job-section-title" style="margin:0">Advance payments</div>
              </div>
              ${(j.payments || []).map(p => `<div class="job-pay-row">
                  <span>${fmtDate(p.paid_at, true)} · ${esc(p.payment_method)}${p.note ? `<div class="job-sub">${esc(p.note)}</div>` : ''}</span>
                  <b class="${p.type === 'refund' ? 'neg' : ''}">${p.type === 'refund' ? '-' : ''}${money(p.amount)}</b>
                </div>`).join('') || '<div class="job-help">No advance taken.</div>'}
              ${issued ? '' : `
              <div class="job-inline">
                <input type="number" min="0" step="0.01" id="jd-pay-amount" class="svc-form-input" placeholder="Amount">
                <div class="job-seg" id="jd-pay-method">
                  <button type="button" data-m="cash" class="active">Cash</button>
                  <button type="button" data-m="card">Card</button>
                </div>
              </div>
              <div class="job-inline">
                <button class="job-btn" id="jd-pay-add" style="flex:1;justify-content:center"><i class="fa fa-plus"></i> Take advance</button>
                ${Number(j.advance_amount) > 0 ? '<button class="job-btn danger" id="jd-pay-refund" style="flex:1;justify-content:center"><i class="fa fa-rotate-left"></i> Refund</button>' : ''}
              </div>`}
            </div>
          </div>
        </div>
      </div>
      <div class="svc-new-modal-footer">
        <button class="svc-form-btn svc-form-btn--ghost" id="jd-print"><i class="fa fa-print"></i> Print ticket</button>
        <span style="flex:1"></span>
        <button class="svc-form-btn svc-form-btn--ghost" data-close>Close</button>
        <button class="svc-form-btn ${issued ? 'svc-form-btn--primary' : 'svc-form-btn--ghost'}" id="jd-save"><i class="fa fa-floppy-disk"></i> Save changes</button>
        ${!issued ? `<button class="svc-form-btn svc-form-btn--primary" id="jd-collect"${inCart(j.id) ? ' disabled' : ''}><i class="fa fa-cart-plus"></i> ${inCart(j.id) ? 'In the cart' : 'Collect at POS'}</button>` : ''}
      </div>`, 'wide');

    J.payMethod = 'cash';
    $$('#jd-pay-method button').forEach(b => b.addEventListener('click', () => {
      J.payMethod = b.dataset.m;
      $$('#jd-pay-method button').forEach(x => x.classList.toggle('active', x === b));
    }));
    $('#jd-save')?.addEventListener('click', () => saveDetail());
    $('#jd-edit-toggle')?.addEventListener('click', () => {
      J.detailEdit = !J.detailEdit;
      keepDetailInputs();
      renderDetail();
      if (J.detailEdit) $('#jd-e-name')?.focus();
    });
    $('#jd-status-btn')?.addEventListener('click', async () => {
      const updated = await changeStatus(j, Number($('#jd-status').value), $('#jd-status-note').value.trim());
      if (updated) {
        J.detail = updated; renderDetail(); refreshVisible();
        $('.job-log')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }
    });
    $('#jd-pay-add')?.addEventListener('click', () => detailPayment('advance'));
    $('#jd-pay-refund')?.addEventListener('click', () => detailPayment('refund'));
    $('#jd-print')?.addEventListener('click', () => printTicket(j));
    $('#jd-collect')?.addEventListener('click', async () => {
      // Unsaved price edits first, so the cart uses the right price
      const priceInput = num($('#jd-price')?.value);
      if (J.detailEdit || priceInput !== (j.selling_price ?? null)) { const ok = await saveDetail({ quiet: true }); if (!ok) return; }
      if (await collect(J.detail, { goToPos: true })) closeModal('job-detail-modal');
    });
  }

  // Re-rendering the modal (Edit / Cancel edit) would wipe what was typed in the
  // always-visible inputs; carry those values over on the job object.
  function keepDetailInputs() {
    const j = J.detail;
    if (!j || !$('#jd-notes')) return;
    j.notes = $('#jd-notes').value;
    j.promised_at = $('#jd-promised').value || null;
    if (!j.is_issued) {
      j.selling_price = num($('#jd-price').value);
      j.warranty_days = num($('#jd-warranty').value);
    }
    if (J.canSeeCost && $('#jd-cost')) j.cost_amount = num($('#jd-cost').value);
  }

  async function saveDetail({ quiet = false } = {}) {
    const j = J.detail;
    const body = {
      notes: $('#jd-notes').value.trim() || null,
      promised_at: $('#jd-promised').value || null,
    };
    if (!j.is_issued) {
      body.selling_price = num($('#jd-price').value);
      body.warranty_days = num($('#jd-warranty').value);
    }
    if (J.canSeeCost && $('#jd-cost')) body.cost_amount = num($('#jd-cost').value);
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
        estimate_min: estMin,
        estimate_max: estMax,
        field_values: (j.field_values || []).map((f, i) => ({ ...f, value: $(`.jd-e-field[data-i="${i}"]`)?.value.trim() ?? f.value })),
      });
    }
    const res = await API.updateJobOrder(j.id, body);
    if (res.status !== 200) { showAlert($('#jd-alert'), firstError(res, 'Could not save the job')); return false; }
    J.detailEdit = false;
    J.detail = res.body?.data || { ...j, ...body };
    // A note typed in "Change status" goes in with Save too, so it is not lost.
    const statusNote = $('#jd-status-note')?.value.trim();
    if (statusNote) {
      const updated = await changeStatus(J.detail, Number($('#jd-status').value), statusNote);
      if (updated) J.detail = updated;
    }
    if (!quiet) {
      toast(res.offline ? 'Saved on this PC' : 'Job saved', res.offline ? 'info' : 'success');
      renderDetail();
      if (statusNote) $('.job-log')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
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
    if (res.body?.data?.payments) J.detail = res.body.data;
    else J.detail = { ...j, advance_amount: r2(Number(j.advance_amount) + (type === 'refund' ? -amount : amount)) };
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
      <div class="job-grid" id="jobs-pos-grid"></div>`;

    let timer = null;
    const input = $('#jobs-pos-q');
    input.addEventListener('input', () => {
      clearTimeout(timer);
      J.pos.q = input.value;
      timer = setTimeout(loadPosJobs, 300);
    });
    // Enter (or a barcode scanner) on one exact job number: straight into the cart
    input.addEventListener('keydown', async e => {
      if (e.key !== 'Enter') return;
      e.preventDefault();
      clearTimeout(timer);
      J.pos.q = input.value.trim();
      await loadPosJobs();
      const term = J.pos.q.toUpperCase();
      const exact = J.pos.rows.filter(j => [j.job_number, j.offline_ref].filter(Boolean).map(x => x.toUpperCase()).includes(term));
      const pick = exact.length === 1 ? exact[0] : (J.pos.rows.length === 1 ? J.pos.rows[0] : null);
      if (pick && !pick.is_issued) {
        if (await collect(pick)) { input.value = ''; J.pos.q = ''; loadPosJobs(); }
      }
    });
    $('#jobs-pos-new').addEventListener('click', () => openIntake({ from: 'pos' }));
    $('#jobs-pos-refresh').addEventListener('click', () => { J.setupAt = 0; loadPosJobs(); });
  }

  async function loadPosJobs() {
    posSkeleton();
    const grid = $('#jobs-pos-grid');
    if (!J.pos.rows.length) grid.innerHTML = '<div class="job-empty"><i class="fa fa-spinner fa-spin"></i></div>';
    await loadSetup();
    // Searching looks through every job, not just the selected chip
    const status = J.pos.q.trim() ? '' : J.pos.status;
    const res = await API.jobOrders(J.pos.q, status, 1);
    if (res.status !== 200) {
      grid.innerHTML = `<div class="job-empty" style="color:#ef4444"><i class="fa fa-circle-exclamation"></i>${esc(firstError(res, 'Failed to load jobs'))}</div>`;
      return;
    }
    J.pos.rows = res.body?.data || [];
    J.pos.counts = res.body?.counts || {};
    renderPosJobs();
    setStatus(`Jobs · ${J.pos.counts.ready || 0} ready to collect`);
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
    const fields = (job.field_values || []).filter(f => f.value !== '' && f.value != null);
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
    const fields = (job.field_values || []).filter(f => f.value !== '' && f.value != null);
    const due = job.selling_price != null ? r2(Number(job.selling_price) - Number(job.advance_amount || 0)) : null;
    const totals = [['Estimate', estimateText(job.estimate_min, job.estimate_max)]];
    if (job.selling_price != null) totals.push(['Price', Number(job.selling_price)]);
    totals.push(['Advance paid', Number(job.advance_amount || 0), true]);
    if (due != null && due > 0.005) totals.push(['Balance to pay', due]);
    const lines = [];
    if (job.problem) lines.push(`Problem: ${job.problem}`);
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
