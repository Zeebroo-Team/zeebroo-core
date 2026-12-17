/*
 * Collecting installments (desktop app). Needs js/installment-sale.js first.
 *
 *  - POS → Installments (Alt+6): find plans (plan no, customer, phone, product,
 *    bill no), chips for due / overdue / active / completed, take a payment.
 *  - Plan window: summary, schedule with paid / part paid / overdue, payment
 *    history with receipt reprint, customer details, agreement reprint.
 *  - Payment window: any amount up to the balance. More than one installment
 *    is fine: the money clears the oldest unpaid installments first and the
 *    rest goes to the next ones. Prints a payment receipt.
 *  - Sales → Installments: totals, filters and every plan in a table.
 *
 * Server: GET /installments, GET /installments/{id},
 * POST /installments/{id}/payments (PosInstallmentApiController).
 */
(function () {
  'use strict';

  const H = window.InstallmentSale?._;
  if (!H) return;
  const { esc, r2, money, unit, planLabel, numOrNull, uuid, firstError, fmtDate, macModal, closeModal, titlebar, secHead, printDoc, meta, rcptHead, escposBase, barcodeSvg } = H;

  const C = {
    pos: { q: '', status: 'due', page: 1, lastPage: 1, rows: [], counts: {} },
    sal: { q: '', status: 'all', page: 1, lastPage: 1, rows: [], timer: null },
    detail: null,
    pay: null,
  };

  const STATUS = {
    active: ['Active', '#3b82f6'], completed: ['Completed', '#16a34a'], cancelled: ['Cancelled', '#94a3b8'],
    paid: ['Paid', '#16a34a'], partial: ['Part paid', '#f59e0b'], due: ['Due', '#64748b'], overdue: ['Overdue', '#ef4444'],
    offline: ['Not uploaded', '#f97316'],
  };
  const pill = key => { const [l, c] = STATUS[key] || [key, '#64748b']; return `<span class="isl-st" style="--c:${c}">${esc(l)}</span>`; };
  // The connection state the status bar shows (app.js, _offline)
  const isOffline = () => typeof _offline !== 'undefined' && !!_offline && _offline.online === false;
  // Sold while offline: on this PC only until it uploads
  const planPill = p => (p.status === 'active' && p.is_overdue ? pill('overdue') : pill(p.status)) + (p.offline ? ` ${pill('offline')}` : '');
  const pct = p => Number(p.total_payable) > 0 ? Math.min(100, Math.round(Number(p.amount_paid) / Number(p.total_payable) * 100)) : 0;

  /** Same rule as PosInstallmentService::allocate(). */
  function allocate(rows, amount) {
    let left = r2(amount);
    const out = [];
    for (const row of rows) {
      if (left <= 0.005) break;
      const open = r2(Number(row.amount) - Number(row.paid_amount || 0));
      if (open <= 0.005) continue;
      const share = r2(Math.min(open, left));
      left = r2(left - share);
      out.push({ no: row.no, due_date: row.due_date, amount: share, open, cleared: share + 0.005 >= open });
    }
    return out;
  }

  function changed() {
    if (state.posMode === 'installments' && $('#pos-installments-section')?.style.display !== 'none') loadPos();
    if ($('#sal-installments-view')?.style.display === 'flex') loadSales();
  }
  window.addEventListener('installments:changed', changed);

  // ══ POS → Installments ═════════════════════════════════════════════════════
  function posSkeleton() {
    const el = $('#pos-installments-section');
    if (!el || el.dataset.ready) return;
    el.dataset.ready = '1';
    el.innerHTML = `
      <div class="job-pos-bar">
        <i class="fa fa-magnifying-glass" style="color:var(--text-muted)"></i>
        <input type="text" id="inst-pos-q" placeholder="Search plan no, customer name or phone, product or bill no, or scan the agreement barcode…" autocomplete="off">
        <button class="sb-icon-btn" id="inst-pos-refresh" title="Refresh"><i class="fa fa-arrows-rotate"></i></button>
      </div>
      <div class="job-chipbar" id="inst-pos-chips"></div>
      <div class="job-grid" id="inst-pos-grid"></div>
      <div id="inst-pos-pagination"></div>`;
    let timer = null;
    const input = $('#inst-pos-q');
    input.addEventListener('input', () => {
      clearTimeout(timer);
      C.pos.q = input.value;
      timer = setTimeout(() => { C.pos.page = 1; loadPos(); }, 300);
    });
    // Enter / barcode scan on one plan: straight to the payment window
    input.addEventListener('keydown', async e => {
      if (e.key !== 'Enter') return;
      e.preventDefault();
      clearTimeout(timer);
      C.pos.q = input.value.trim();
      C.pos.page = 1;
      await loadPos();
      const term = C.pos.q.toUpperCase();
      const exact = C.pos.rows.filter(p => p.plan_number.toUpperCase() === term);
      const pick = exact.length === 1 ? exact[0] : (C.pos.rows.length === 1 ? C.pos.rows[0] : null);
      if (pick) (pick.status === 'active' ? openPay(pick.id) : openDetail(pick.id));
    });
    $('#inst-pos-refresh').addEventListener('click', loadPos);
  }

  const POS_PER_PAGE = 20;
  let posSeq = 0;
  async function loadPos() {
    posSkeleton();
    const grid = $('#inst-pos-grid');
    if (!grid) return;
    const seq = ++posSeq;
    if (!C.pos.rows.length) grid.innerHTML = '<div class="job-empty"><i class="fa fa-spinner fa-spin"></i></div>';
    const status = C.pos.q.trim() ? 'all' : C.pos.status;
    const res = await API.installmentPlans({ q: C.pos.q.trim(), status, page: C.pos.page, per_page: POS_PER_PAGE }).catch(() => ({ status: 0 }));
    // A newer search / chip / page click superseded this request
    if (seq !== posSeq) return;
    if (res.status !== 200) {
      $('#inst-pos-pagination').innerHTML = '';
      grid.innerHTML = `<div class="job-empty" style="color:#ef4444"><i class="fa fa-circle-exclamation"></i>${res.status === 0 ? 'No internet connection, and the installment plans are not on this PC yet.' : esc(firstError(res, 'Failed to load installments'))}</div>`;
      return;
    }
    C.pos.rows = res.body?.data || [];
    C.pos.counts = res.body?.counts || {};
    C.pos.lastPage = res.body?.meta?.last_page || 1;
    C.pos.page = res.body?.meta?.page || C.pos.page;
    setTabCount(C.pos.counts.overdue);
    renderPos();
    if (typeof window.buildModePagination === 'function') {
      window.buildModePagination('#inst-pos-pagination', { current_page: C.pos.page, last_page: C.pos.lastPage }, p => {
        C.pos.page = p;
        loadPos().then(() => { const g = $('#inst-pos-grid'); if (g) g.scrollTop = 0; });
      });
    }
    setStatus(`Installments · ${C.pos.counts.due || 0} due now · ${C.pos.counts.overdue || 0} overdue`);
  }

  function renderPos() {
    const chips = $('#inst-pos-chips');
    const grid = $('#inst-pos-grid');
    if (!chips || !grid) return;
    const searching = !!C.pos.q.trim();
    const n = C.pos.counts;
    const chip = (key, label) => `<button class="job-chip${!searching && C.pos.status === key ? ' active' : ''}" data-status="${key}">${label}<span class="job-chip-n">${n[key] || 0}</span></button>`;
    chips.innerHTML = [
      chip('due', '<i class="fa fa-bell"></i> Due now'),
      chip('overdue', '<i class="fa fa-triangle-exclamation"></i> Overdue'),
      chip('active', 'Active'),
      chip('completed', 'Completed'),
      chip('cancelled', 'Cancelled'),
      chip('all', 'All'),
    ].join('');
    chips.querySelectorAll('.job-chip').forEach(c => c.addEventListener('click', () => {
      C.pos.status = c.dataset.status;
      C.pos.q = '';
      C.pos.page = 1;
      $('#inst-pos-q').value = '';
      loadPos();
    }));

    if (!C.pos.rows.length) {
      grid.innerHTML = `<div class="job-empty"><i class="fa fa-calendar-check"></i>${searching ? 'No plan matches that search.'
        : C.pos.status === 'due' ? 'Nothing due in the next 7 days.'
        : C.pos.status === 'overdue' ? 'No overdue installments.'
        : 'No installment plans here. Sell an installment product from Products to start one.'}</div>`;
      return;
    }

    grid.innerHTML = C.pos.rows.map(p => {
      const nd = p.next_due;
      const active = p.status === 'active';
      const overdue = active && p.is_overdue;
      return `<div class="job-card isl-card${overdue ? ' overdue' : ''}" data-id="${p.id}">
        <div class="job-card-top"><span class="job-card-no">${esc(p.plan_number)}</span>${planPill(p)}</div>
        <div class="job-card-title">${esc(p.product?.name || '-')}</div>
        <div class="job-card-cust"><span><i class="fa fa-user"></i> ${esc(p.customer?.name || '-')}</span>${p.customer?.phone ? `<span><i class="fa fa-phone"></i> ${esc(p.customer.phone)}</span>` : ''}</div>
        <div class="isl-progress${p.status === 'completed' ? ' done' : ''}"><span style="width:${pct(p)}%"></span></div>
        <div class="job-card-meta"><span>${p.paid_count} of ${p.installments} paid</span><span>· ${money(p.per_installment)} a ${unit(p.frequency).per}</span></div>
        <div class="job-card-money">
          ${!active ? `<span>${p.status === 'completed' ? 'Paid off' : 'Cancelled'}</span>`
            : overdue ? `<span style="color:#dc2626">Overdue <b style="color:#dc2626">${money(p.overdue_amount)}</b></span>`
            : nd ? `<span>Next ${fmtDate(nd.due_date)} <b>${money(nd.left)}</b></span>` : '<span></span>'}
          <span>Balance <span class="due${overdue ? ' bad' : ''}">${money(p.balance)}</span></span>
        </div>
        <div class="job-card-actions">
          <button class="job-btn sm" data-view="${p.id}"><i class="fa fa-eye"></i> View</button>
          ${active ? `<button class="job-btn sm success" data-pay="${p.id}"><i class="fa fa-hand-holding-dollar"></i> Pay</button>` : ''}
        </div>
      </div>`;
    }).join('');

    grid.querySelectorAll('.job-card').forEach(card => card.addEventListener('click', e => {
      if (e.target.closest('button')) return;
      openDetail(Number(card.dataset.id));
    }));
    grid.querySelectorAll('[data-view]').forEach(b => b.addEventListener('click', () => openDetail(Number(b.dataset.view))));
    grid.querySelectorAll('[data-pay]').forEach(b => b.addEventListener('click', () => openPay(Number(b.dataset.pay))));
  }

  // ══ Plan window ════════════════════════════════════════════════════════════
  async function openDetail(id, { done = false, plan = null } = {}) {
    C.detail = { id, plan, done };
    if (plan?.schedule) { renderDetail(true); return; }
    macModal('isl-detail-modal', `
      ${titlebar('fa-calendar-days', 'Installment plan', 'Loading…')}
      <div class="isl-loading" style="padding:40px;text-align:center"><i class="fa fa-spinner fa-spin"></i> Loading…</div>`,
    'jt-window isl-detail-window', { onClose: () => { C.detail = null; } });
    await reloadDetail();
  }

  async function reloadDetail() {
    const D = C.detail;
    if (!D) return;
    const res = await API.installmentPlan(D.id).catch(() => ({ status: 0 }));
    if (C.detail !== D) return;
    if (res.status !== 200 || !res.body?.data) {
      const box = $('#isl-detail-modal .isl-loading');
      if (box) box.innerHTML = `<span style="color:#ef4444"><i class="fa fa-circle-exclamation"></i> ${res.status === 0 ? 'No internet connection.' : esc(firstError(res, 'Could not load the plan.'))}</span>`;
      return;
    }
    D.plan = res.body.data;
    renderDetail(false);
  }

  function navItem(sec, icon, title, sub) {
    return `<button type="button" class="crm-rep-group-btn jt-nav-item" data-sec="${sec}"><i class="fa ${icon}"></i><span style="min-width:0">${title}<small>${sub}</small></span></button>`;
  }

  function answerHtml(a) {
    const v = a.value;
    if (v === null || v === undefined || v === '' || (Array.isArray(v) && !v.length)) return '-';
    if (['file', 'id_copy', 'signature'].includes(a.type)) {
      const list = Array.isArray(v) ? v : [v];
      return `<div class="isl-files-view">${list.map(u => /\.(png|jpe?g|gif|webp|bmp)(\?|$)/i.test(u)
        ? `<a href="${esc(u)}" target="_blank" rel="noopener"><img src="${esc(u)}" alt=""></a>`
        : `<a class="doc" href="${esc(u)}" target="_blank" rel="noopener"><i class="fa fa-file"></i> ${esc(decodeURIComponent(u.split('/').pop().split('?')[0]))}</a>`).join('')}</div>`;
    }
    return esc(Array.isArray(v) ? v.join(', ') : v);
  }

  function renderDetail(fresh) {
    const D = C.detail;
    const p = D?.plan;
    if (!p) return;
    const u = unit(p.frequency);
    const active = p.status === 'active';
    const rows = p.schedule || [];
    const pays = p.payments || [];
    const details = p.customer_details?.sections || [];
    const nd = p.next_due;
    const hasInterest = Number(p.interest_total) > 0;

    const html = `
      ${titlebar('fa-calendar-days', `${esc(p.plan_number)} ${planPill(p)}`, `${esc(p.customer?.name || '-')} · ${esc(p.product?.name || '-')}`)}
      <div class="mac-split">
        <aside class="mac-sidebar crm-rep-side jt-side">
          <div class="crm-rep-side-scroll">
            <div class="jd-summary">
              <div class="jd-sum-cust"><i class="fa fa-user"></i><span><b>${esc(p.customer?.name || '-')}</b><small>${esc(p.customer?.phone || 'No phone')}</small></span></div>
              <div class="jd-sum-row"><span>Plan</span><b>${esc(planLabel(p.installments, p.frequency))}</b></div>
              <div class="jd-sum-row"><span>Per ${u.per}</span><b>${money(p.per_installment)}</b></div>
              <div class="jd-sum-row"><span>Paid</span><b>${p.paid_count} of ${p.installments}</b></div>
              <div class="isl-progress${p.status === 'completed' ? ' done' : ''}"><span style="width:${pct(p)}%"></span></div>
              ${active && nd ? `<div class="jd-sum-row"><span>Next due</span><b>${fmtDate(nd.due_date)}</b></div>` : ''}
              <div class="jd-sum-due"><span>${active ? 'Balance' : p.status === 'completed' ? 'Paid off' : 'Cancelled'}</span><b>${money(p.balance)}</b>
                <small>${money(p.amount_paid)} paid of ${money(p.total_payable)}</small></div>
            </div>
            <div class="crm-rep-side-title">Go to</div>
            <div class="crm-rep-groups">
              ${navItem('overview', 'fa-circle-info', 'Overview', `Total ${money(p.total_payable)}`)}
              ${navItem('schedule', 'fa-calendar-days', 'Schedule', `${p.paid_count} of ${p.installments} paid`)}
              ${navItem('payments', 'fa-receipt', 'Payments', `${pays.length} payment${pays.length === 1 ? '' : 's'}`)}
              ${details.length ? navItem('details', 'fa-id-card', 'Customer details', esc(p.customer_details?.form_name || 'Taken at the sale')) : ''}
            </div>
          </div>
        </aside>
        <div class="mac-detail jt-content" id="isl-d-content">
          ${D.done ? `<div class="job-banner"><i class="fa fa-circle-check"></i> Sale complete on bill ${esc(p.sale?.sale_number || '')}.${Number(p.down_payment) > 0 ? ` Down payment ${money(p.down_payment)} received.` : ''}</div>` : ''}
          ${p.offline ? `<div class="job-banner warn"><i class="fa fa-cloud-arrow-up"></i> Sold while offline and not uploaded yet. ${esc(p.plan_number)} is the number on the printed agreement - the plan also gets an INS number once it uploads, and both find it.</div>` : ''}
          ${p.status === 'cancelled' ? `<div class="job-banner warn"><i class="fa fa-ban"></i> Cancelled ${fmtDate(p.cancelled_at, true)}. The bill was reverted, so nothing more is collected.</div>` : ''}
          ${p.status === 'completed' ? `<div class="job-banner"><i class="fa fa-circle-check"></i> Fully paid ${fmtDate(p.completed_at, true)}.</div>` : ''}
          ${active && p.overdue_count > 0 ? `<div class="job-banner warn" style="background:#fee2e2;color:#b91c1c"><i class="fa fa-triangle-exclamation"></i> ${p.overdue_count} installment${p.overdue_count === 1 ? '' : 's'} overdue · ${money(p.overdue_amount)}</div>` : ''}

          <section class="jt-sec" data-sec="overview">
            ${secHead('fa-circle-info', 'Overview', `Sold ${fmtDate(p.sale?.sold_at || p.created_at, true)}${p.sold_by ? ` by ${esc(p.sold_by)}` : ''}`)}
            <div class="isl-kpis">
              <div class="isl-kpi"><span>Total to pay</span><b>${money(p.total_payable)}</b></div>
              <div class="isl-kpi good"><span>Paid</span><b>${money(p.amount_paid)}</b></div>
              <div class="isl-kpi accent"><span>Balance</span><b>${money(p.balance)}</b></div>
              <div class="isl-kpi${p.overdue_amount > 0 ? ' bad' : ''}"><span>Overdue</span><b>${money(p.overdue_amount)}</b></div>
            </div>
            <div class="jd-kv-grid">
              <dl class="job-kv">
                <dt>Product</dt><dd>${esc(p.product?.name || '-')}${p.product?.sku ? ` <span class="job-sub">(${esc(p.product.sku)})</span>` : ''}</dd>
                <dt>Price</dt><dd>${money(p.price)}</dd>
                <dt>Down payment</dt><dd>${Number(p.down_payment) > 0 ? money(p.down_payment) : '-'}</dd>
                <dt>Paid over time</dt><dd>${money(p.financed)}</dd>
                <dt>Interest</dt><dd>${hasInterest ? money(p.interest_total) : '-'}</dd>
              </dl>
              <dl class="job-kv">
                <dt>Bill No.</dt><dd>${esc(p.sale?.sale_number || '-')}</dd>
                <dt>Plan</dt><dd>${esc(planLabel(p.installments, p.frequency))} · ${u.every.toLowerCase()}</dd>
                <dt>Per ${u.per}</dt><dd>${money(p.per_installment)}</dd>
                <dt>First due</dt><dd>${fmtDate(p.first_due_date)}</dd>
                <dt>Last due</dt><dd>${fmtDate(p.last_due_date)}</dd>
              </dl>
            </div>
            ${p.notes ? `<div class="jd-note"><span>Notes</span><p>${esc(p.notes)}</p></div>` : ''}
          </section>

          <section class="jt-sec" data-sec="schedule">
            ${secHead('fa-calendar-days', 'Schedule', 'How the total is divided. Payments clear the oldest installment first.')}
            <div class="isl-tbl-wrap" style="max-height:none">
              <table class="isl-tbl">
                <thead><tr><th>#</th><th>Due date</th>${hasInterest ? '<th class="r">Price part</th><th class="r">Interest</th>' : ''}<th class="r">Amount</th><th class="r">Paid</th><th class="r">Left</th><th>Status</th><th>Paid on</th></tr></thead>
                <tbody>
                  ${Number(p.down_payment) > 0 ? `<tr class="isl-row-down"><td><i class="fa fa-hand-holding-dollar"></i></td><td>${fmtDate(p.sale?.sold_at || p.created_at)} <span class="isl-muted">down payment</span></td>${hasInterest ? `<td class="r">${money(p.down_payment)}</td><td class="r">-</td>` : ''}<td class="r">${money(p.down_payment)}</td><td class="r">${money(p.down_payment)}</td><td class="r">-</td><td>${pill('paid')}</td><td class="isl-muted">${fmtDate(p.sale?.sold_at || p.created_at)}</td></tr>` : ''}
                  ${rows.map(r => `<tr class="${r.status === 'overdue' ? 'isl-row-overdue' : r.status === 'paid' ? 'isl-row-paid' : ''}">
                    <td>${r.no}</td><td>${fmtDate(r.due_date)}</td>
                    ${hasInterest ? `<td class="r">${money(r.principal)}</td><td class="r">${money(r.interest)}</td>` : ''}
                    <td class="r"><b>${money(r.amount)}</b></td><td class="r">${Number(r.paid_amount) > 0 ? money(r.paid_amount) : '-'}</td>
                    <td class="r">${Number(r.left) > 0 ? money(r.left) : '-'}</td>
                    <td>${['completed', 'cancelled'].includes(r.status) ? pill(r.status === 'completed' ? 'paid' : 'cancelled') : pill(r.status)}</td>
                    <td class="isl-muted">${r.paid_at ? fmtDate(r.paid_at) : ''}</td>
                  </tr>`).join('')}
                </tbody>
              </table>
            </div>
          </section>

          <section class="jt-sec" data-sec="payments">
            ${secHead('fa-receipt', 'Payments', 'Every payment received on this plan. Click the printer to reprint a receipt.')}
            ${pays.length ? `<div class="isl-tbl-wrap" style="max-height:none">
              <table class="isl-tbl">
                <thead><tr><th>Receipt</th><th>Date</th><th>For</th><th>Method</th><th class="r">Amount</th><th class="r">Balance after</th><th>Received by</th><th></th></tr></thead>
                <tbody>${pays.map(x => `<tr>
                  <td><b>${esc(x.receipt_number)}</b></td>
                  <td>${fmtDate(x.paid_at, true)}</td>
                  <td>${x.kind === 'down_payment' ? 'Down payment' : (x.allocations || []).length ? `Installment ${(x.allocations || []).map(a => a.no + (a.cleared ? '' : ' (part)')).join(', ')}` : 'Installment'}</td>
                  <td>${esc(x.payment_method === 'card' ? 'Card' : 'Cash')}</td>
                  <td class="r"><b>${money(x.amount)}</b></td>
                  <td class="r">${money(x.balance_after)}</td>
                  <td class="isl-muted">${esc(x.received_by || '-')}</td>
                  <td class="r"><button type="button" class="isl-icon-btn" data-reprint="${x.id}" title="Print receipt"><i class="fa fa-print"></i></button></td>
                </tr>`).join('')}</tbody>
              </table>
            </div>` : '<div class="isl-muted">No payments yet.</div>'}
          </section>

          ${details.length ? `<section class="jt-sec" data-sec="details">
            ${secHead('fa-id-card', 'Customer details', esc(p.customer_details?.form_name ? `From the form "${p.customer_details.form_name}"` : 'Taken at the sale'))}
            ${details.map(s => (s.entries || []).map((entry, i) => `
              <div class="isl-dsec">
                ${details.length > 1 || s.repeat ? `<div class="isl-dsec-title">${esc(s.title)}${s.repeat ? ` ${i + 1}` : ''}</div>` : ''}
                <dl class="job-kv" style="grid-template-columns:180px 1fr">${(entry || []).map(a => `<dt>${esc(a.label)}</dt><dd>${answerHtml(a)}</dd>`).join('')}</dl>
              </div>`).join('')).join('')}
          </section>` : ''}
        </div>
      </div>
      <div class="po-aim-footer mac-footer jt-footer">
        <button type="button" class="po-btn-ghost" id="isl-d-print"><i class="fa fa-print"></i> Print agreement</button>
        ${p.sale?.id ? '<button type="button" class="po-btn-ghost" id="isl-d-sale"><i class="fa fa-file-invoice"></i> Open bill</button>' : ''}
        <span style="flex:1"></span>
        <button type="button" class="po-btn-ghost" data-mac-cancel>Close</button>
        ${active && Number(p.balance) > 0 ? '<button type="button" class="po-btn-primary" id="isl-d-pay"><i class="fa fa-hand-holding-dollar"></i> Take payment</button>' : ''}
      </div>`;

    const el = macModal('isl-detail-modal', html, 'jt-window isl-detail-window', fresh ? { onClose: () => { C.detail = null; } } : { animate: false });
    const content = $('#isl-d-content');
    const navBtns = [...el.querySelectorAll('.jt-nav-item')];
    navBtns.forEach(b => b.addEventListener('click', () => {
      const t = content.querySelector(`.jt-sec[data-sec="${b.dataset.sec}"]`);
      if (t) content.scrollTo({ top: t.offsetTop - 12, behavior: 'smooth' });
      navBtns.forEach(x => x.classList.toggle('active', x === b));
    }));
    navBtns[0]?.classList.add('active');
    $('#isl-d-print').addEventListener('click', () => window.InstallmentSale.printAgreement(p));
    $('#isl-d-pay')?.addEventListener('click', () => openPay(p.id, p));
    $('#isl-d-sale')?.addEventListener('click', () => openBill(p.sale.id));
    el.querySelectorAll('[data-reprint]').forEach(b => b.addEventListener('click', () => {
      const pay = pays.find(x => x.id === Number(b.dataset.reprint));
      if (pay) printPayment(p, pay);
    }));
  }

  function openBill(saleId) {
    closeModal('isl-detail-modal');
    if (typeof activateTab === 'function') activateTab('sales');
    $$('#panel-sales [id^="sal-"][id$="-view"]').forEach(v => { if (v.id !== 'sal-detail-view') v.style.display = 'none'; });
    if (typeof _salSelectSale === 'function') _salSelectSale(saleId);
  }

  // ══ Payment window ═════════════════════════════════════════════════════════
  async function openPay(id, plan = null) {
    if (!plan?.schedule) {
      const res = await API.installmentPlan(id).catch(() => ({ status: 0 }));
      if (res.status !== 200 || !res.body?.data) { toast(res.status === 0 ? 'No internet connection. Payments need the server.' : firstError(res, 'Could not load the plan.'), 'error'); return; }
      plan = res.body.data;
    }
    if (plan.status !== 'active' || !(Number(plan.balance) > 0)) { openDetail(plan.id, { plan }); return; }
    const nextLeft = r2(plan.next_due?.left || 0);
    C.pay = {
      plan,
      amount: plan.overdue_amount > 0 ? r2(plan.overdue_amount) : (nextLeft || r2(plan.balance)),
      method: 'cash',
      tendered: '',
      note: '',
      uuid: uuid(),
      busy: false,
    };
    renderPay(true);
  }

  function quickOptions(p) {
    const open = (p.schedule || []).filter(r => Number(r.left) > 0.005);
    const opts = [];
    if (open[0]) opts.push([`Next installment (#${open[0].no})`, r2(open[0].left)]);
    if (Number(p.overdue_amount) > 0) opts.push(['All overdue', r2(p.overdue_amount)]);
    if (open.length > 2) opts.push(['Next 2 installments', r2(Number(open[0].left) + Number(open[1].left))]);
    opts.push(['Full balance', r2(p.balance)]);
    const seen = new Set();
    return opts.filter(([, v]) => v > 0 && !seen.has(v) && seen.add(v));
  }

  function renderPay(fresh) {
    const P = C.pay;
    if (!P) return;
    const p = P.plan;
    const u = unit(p.frequency);
    const html = `
      ${titlebar('fa-hand-holding-dollar', 'Take a payment', `${esc(p.plan_number)} · ${esc(p.customer?.name || '-')}`, { zoom: false })}
      <div class="isl-pay-body">
        <div class="isl-pay-main mac-scroll">
          <div class="svc-form-alert" id="isl-p-alert" style="display:none"></div>
          ${isOffline() ? `<div class="job-banner warn" style="margin-bottom:12px"><i class="fa fa-wifi"></i><span><b>You are offline.</b> The balance is this PC's copy. If another till takes a payment on this plan before this one uploads, the server may refuse one of them - check Offline &amp; Sync History if that happens.</span></div>` : ''}
          <div class="isl-pay-plan">
            <div class="isl-pay-plan-top"><span><b>${esc(p.product?.name || '-')}</b> <span class="isl-muted">${esc(planLabel(p.installments, p.frequency))} · ${money(p.per_installment)} a ${u.per}</span></span>${planPill(p)}</div>
            <div class="isl-progress"><span style="width:${pct(p)}%"></span></div>
            <div class="isl-pay-plan-top"><span class="isl-muted">${p.paid_count} of ${p.installments} paid${p.next_due ? ` · next due ${fmtDate(p.next_due.due_date)}` : ''}</span><span>Balance <b>${money(p.balance)}</b></span></div>
          </div>
          <div class="svc-form-group">
            <label class="svc-form-label">Amount</label>
            <div class="isl-quick" id="isl-p-quick">${quickOptions(p).map(([l, v]) => `<button type="button" data-v="${v}"><small>${esc(l)}</small><b>${money(v)}</b></button>`).join('')}</div>
            <input type="number" min="0" step="0.01" id="isl-p-amount" class="svc-form-input isl-amount" value="${P.amount || ''}">
            <div class="job-help">Any amount up to the balance. More than one installment is fine: it clears the oldest unpaid ones first.</div>
          </div>
          <div class="svc-form-group">
            <label class="svc-form-label">Payment method</label>
            <div class="job-seg" id="isl-p-method">
              <button type="button" data-m="cash" class="${P.method === 'cash' ? 'active' : ''}"><i class="fa fa-money-bill-wave"></i> Cash</button>
              <button type="button" data-m="card" class="${P.method === 'card' ? 'active' : ''}"><i class="fa fa-credit-card"></i> Card</button>
            </div>
          </div>
          ${P.method === 'cash' ? `
          <div class="job-grid-2">
            <div class="svc-form-group"><label class="svc-form-label">Amount received</label>
              <input type="number" min="0" step="0.01" id="isl-p-tendered" class="svc-form-input" value="${esc(P.tendered)}" placeholder="Same as amount"></div>
            <div class="svc-form-group"><label class="svc-form-label">Change</label><div class="isl-change" id="isl-p-change" style="height:34px;align-items:center"></div></div>
          </div>` : ''}
          <div class="svc-form-group"><label class="svc-form-label">Note <span class="job-sub">(optional)</span></label>
            <input type="text" id="isl-p-note" class="svc-form-input" maxlength="500" value="${esc(P.note)}"></div>
        </div>
        <aside class="isl-pay-side">
          <div class="isl-sum-title">This payment covers</div>
          <div class="isl-covers" id="isl-p-covers"></div>
        </aside>
      </div>
      <div class="po-aim-footer mac-footer jt-footer">
        <label class="ji-print"><input type="checkbox" id="isl-p-print" checked> Print receipt</label>
        <button type="button" class="po-btn-ghost" data-mac-cancel>Cancel</button>
        <button type="button" class="po-btn-primary" id="isl-p-save"><i class="fa fa-check"></i> Take payment</button>
      </div>`;
    macModal('isl-pay-modal', html, 'jt-window isl-pay-window', fresh ? { onClose: () => { C.pay = null; } } : { animate: false });

    const amount = $('#isl-p-amount');
    amount.addEventListener('input', () => { P.amount = numOrNull(amount.value) ?? 0; syncPay(); });
    $$('#isl-p-quick [data-v]').forEach(b => b.addEventListener('click', () => { P.amount = Number(b.dataset.v); amount.value = P.amount.toFixed(2); syncPay(); }));
    $$('#isl-p-method [data-m]').forEach(b => b.addEventListener('click', () => { P.method = b.dataset.m; renderPay(false); }));
    $('#isl-p-tendered')?.addEventListener('input', e => { P.tendered = e.target.value; syncPay(); });
    $('#isl-p-note').addEventListener('input', e => { P.note = e.target.value; });
    $$('#isl-pay-modal input').forEach(i => i.addEventListener('keydown', e => { if (e.key === 'Enter') savePay(); }));
    $('#isl-p-save').addEventListener('click', savePay);
    syncPay();
    if (fresh) setTimeout(() => { amount.focus(); amount.select(); }, 60);
  }

  function syncPay() {
    const P = C.pay;
    if (!P) return;
    const p = P.plan;
    const amt = r2(P.amount);
    $$('#isl-p-quick [data-v]').forEach(b => b.classList.toggle('active', Number(b.dataset.v) === amt));
    const btn = $('#isl-p-save');
    if (btn) btn.innerHTML = `<i class="fa fa-check"></i> Take ${amt > 0 ? money(amt) : 'payment'}`;

    const ch = $('#isl-p-change');
    if (ch) {
      const change = r2((numOrNull(P.tendered) ?? amt) - amt);
      ch.classList.toggle('bad', change < 0);
      ch.innerHTML = change < 0 ? `<span>Still needed</span><b>${money(-change)}</b>` : `<span></span><b>${money(change)}</b>`;
    }

    const box = $('#isl-p-covers');
    if (!box) return;
    if (!(amt > 0)) { box.innerHTML = '<div class="isl-cover-empty">Enter an amount.</div>'; return; }
    if (amt > Number(p.balance) + 0.005) { box.innerHTML = `<div class="isl-cover-empty" style="color:#dc2626"><i class="fa fa-circle-exclamation"></i> More than the balance (${money(p.balance)}).</div>`; return; }
    const parts = allocate(p.schedule || [], amt);
    const after = r2(Number(p.balance) - amt);
    box.innerHTML = parts.map(a => `
      <div class="isl-cover">
        <span>Installment ${a.no}<small>Due ${fmtDate(a.due_date)}</small></span>
        <span style="text-align:right"><b>${money(a.amount)}</b><small>${a.cleared ? '<span style="color:#16a34a">Cleared</span>' : `Part paid, ${money(a.open - a.amount)} left`}</small></span>
      </div>`).join('') + `
      <div class="isl-sum-rows" style="margin-top:6px">
        <div class="isl-sum-row"><span>Balance now</span><b>${money(p.balance)}</b></div>
        <div class="isl-sum-row total"><span>Balance after</span><b>${after > 0.005 ? money(after) : 'Paid off'}</b></div>
      </div>`;
  }

  async function savePay() {
    const P = C.pay;
    if (!P || P.busy) return;
    const p = P.plan;
    const alertEl = $('#isl-p-alert');
    alertEl.style.display = 'none';
    const amt = r2(P.amount);
    if (!(amt > 0)) return showAlert(alertEl, 'Enter the amount the customer pays.');
    if (amt > Number(p.balance) + 0.005) return showAlert(alertEl, `The most this plan takes is the balance, ${money(p.balance)}.`);
    let tendered = null;
    if (P.method === 'cash') {
      tendered = numOrNull(P.tendered) ?? amt;
      if (tendered + 0.005 < amt) return showAlert(alertEl, 'Amount received is less than the payment.');
    }
    const btn = $('#isl-p-save');
    P.busy = true;
    btn.disabled = true;
    btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Saving…';
    const res = await API.installmentPay(p.id, {
      amount: amt, payment_method: P.method, amount_tendered: tendered, notes: P.note.trim() || null, client_uuid: P.uuid,
    }).catch(() => ({ status: 0 }));
    if (C.pay !== P) return;
    P.busy = false;
    btn.disabled = false;
    if (res.status !== 201 && res.status !== 200) {
      syncPay();
      return showAlert(alertEl, res.status === 0 ? 'No internet connection. Nothing was saved - try again.' : firstError(res, 'Could not save the payment.'));
    }
    const plan = res.body?.data || p;
    const payment = res.body?.payment;
    const print = $('#isl-p-print')?.checked;
    closeModal('isl-pay-modal');
    toast(`${money(amt)} received on ${plan.plan_number}${plan.status === 'completed' ? ' - plan paid off' : ''}${res.offline ? ' (saved on this PC, uploads when the internet is back)' : ''}`, 'success', () => openDetail(plan.id));
    if (C.detail?.id === plan.id) {
      if (plan.schedule) { C.detail.plan = plan; renderDetail(false); } else reloadDetail();
    }
    window.dispatchEvent(new CustomEvent('installments:changed'));
    if (print && payment) printPayment(plan, payment);
  }

  // ── Payment receipt ───────────────────────────────────────────────────────
  const PAY_FOOT = 'Thank you. Keep this receipt as proof of payment.';

  function paymentInner(plan, pay) {
    const isDown = pay.kind === 'down_payment';
    const allocs = pay.allocations || [];
    return `
      ${rcptHead()}
      <hr class="rcpt-divider">
      <div style="text-align:center;font-weight:700;font-size:9pt;letter-spacing:.06em">${isDown ? 'DOWN PAYMENT RECEIPT' : 'INSTALLMENT PAYMENT'}</div>
      <div style="text-align:center;font-weight:700;font-size:15pt;margin:2px 0">${esc(pay.receipt_number)}</div>
      ${barcodeSvg(pay.receipt_number)}
      <hr class="rcpt-divider">
      ${meta('Date', fmtDate(pay.paid_at, true))}
      ${meta('Plan No.', plan.plan_number)}
      ${plan.sale?.sale_number ? meta('Bill No.', plan.sale.sale_number) : ''}
      ${meta('Customer', plan.customer?.name || '-')}
      ${plan.customer?.phone ? meta('Phone', plan.customer.phone) : ''}
      ${meta('Product', plan.product?.name || '-')}
      ${allocs.length ? `<hr class="rcpt-divider">${allocs.map(a => meta(`Installment ${a.no}${a.due_date ? ` (${fmtDate(a.due_date)})` : ''}${a.cleared ? '' : ' part'}`, formatMoney(a.amount))).join('')}` : ''}
      <hr class="rcpt-divider">
      <div class="rcpt-totals">
        <div class="rcpt-total-row grand"><span>Amount paid</span><span>${formatMoney(pay.amount)}</span></div>
        <div class="rcpt-total-row"><span>Method</span><span>${pay.payment_method === 'card' ? 'Card' : 'Cash'}</span></div>
        ${pay.amount_tendered != null && pay.payment_method !== 'card' ? `<div class="rcpt-total-row"><span>Received</span><span>${formatMoney(pay.amount_tendered)}</span></div>
        <div class="rcpt-total-row"><span>Change</span><span>${formatMoney(pay.change_amount || 0)}</span></div>` : ''}
        <div class="rcpt-total-row"><span>Balance remaining</span><span>${formatMoney(pay.balance_after)}</span></div>
      </div>
      ${Number(pay.balance_after) <= 0.005 ? '<div class="rcpt-note" style="font-style:normal;text-align:center"><b>Plan fully paid. Thank you!</b></div>' : ''}
      ${pay.received_by ? meta('Received by', pay.received_by) : ''}
      <div class="rcpt-thank" style="font-size:8.5pt;font-weight:600">${PAY_FOOT}</div>`;
  }

  function paymentEscpos(plan, pay) {
    const isDown = pay.kind === 'down_payment';
    const totals = [['Amount paid', Number(pay.amount), true], ['Method', pay.payment_method === 'card' ? 'Card' : 'Cash']];
    if (pay.amount_tendered != null && pay.payment_method !== 'card') {
      totals.push(['Received', Number(pay.amount_tendered)], ['Change', Number(pay.change_amount || 0)]);
    }
    totals.push(['Balance remaining', Number(pay.balance_after)]);
    return {
      ...escposBase(PAY_FOOT),
      title: isDown ? 'DOWN PAYMENT RECEIPT' : 'INSTALLMENT PAYMENT',
      numberLabel: 'Receipt No.:',
      saleNumber: pay.receipt_number,
      date: fmtDate(pay.paid_at, true),
      customer: plan.customer?.name || '',
      cashier: pay.received_by || '',
      extraRows: [
        ['Plan No.', plan.plan_number],
        ...(plan.sale?.sale_number ? [['Bill No.', plan.sale.sale_number]] : []),
        ...(plan.customer?.phone ? [['Phone', plan.customer.phone]] : []),
        ['Product', plan.product?.name || '-'],
        ...(pay.allocations || []).map(a => [`Installment ${a.no}${a.cleared ? '' : ' part'}`, formatMoney(a.amount)]),
      ],
      ticketLines: Number(pay.balance_after) <= 0.005 ? ['Plan fully paid. Thank you!'] : [],
      ticketTotals: totals,
      barcode: pay.receipt_number,
    };
  }

  function printPayment(plan, pay) {
    return printDoc(`Payment receipt · ${pay.receipt_number}`, [{ inner: paymentInner(plan, pay), escpos: paymentEscpos(plan, pay) }]);
  }

  // ══ Sales → Installments ═══════════════════════════════════════════════════
  function setTabCount(n) {
    const el = $('#sinst-tab-count');
    if (!el) return;
    el.textContent = n > 0 ? String(n) : '';
    el.style.display = n > 0 ? '' : 'none';
    el.title = n > 0 ? `${n} plan${n === 1 ? '' : 's'} overdue` : '';
  }

  const SAL_PER_PAGE = 20;
  const SAL_CHIPS = [
    ['all', 'All', ''],
    ['overdue', 'Overdue', 'fa-triangle-exclamation'],
    ['due', 'Due in 7 days', 'fa-bell'],
    ['active', 'Active', ''],
    ['completed', 'Completed', ''],
    ['cancelled', 'Cancelled', ''],
  ];

  // Sales view styles (overdue rows, filter chips, page numbers)
  (function salStyles() {
    if (document.getElementById('sinst-styles')) return;
    const s = document.createElement('style');
    s.id = 'sinst-styles';
    s.textContent = `
      .sinst-chips { display:flex; flex-wrap:wrap; gap:6px; margin-left:10px; }
      .sinst-chip { display:inline-flex; align-items:center; gap:6px; border:1px solid var(--border); background:var(--surface); color:var(--text-muted); border-radius:999px; padding:5px 12px; font-size:12.5px; font-weight:500; cursor:pointer; }
      .sinst-chip:hover { color:var(--text); border-color:color-mix(in srgb, var(--text) 25%, var(--border)); }
      .sinst-chip.active { border-color:var(--accent); background:color-mix(in srgb, var(--accent) 10%, transparent); color:var(--accent); font-weight:600; }
      .sinst-chip .n { min-width:20px; padding:0 6px; border-radius:999px; background:var(--bg); color:var(--text-muted); font-size:11px; font-weight:700; text-align:center; line-height:18px; }
      .sinst-chip.active .n { background:var(--accent); color:#fff; }
      .sinst-chip.bad .n { background:#fee2e2; color:#b91c1c; }
      .sinst-chip.bad.active { border-color:#ef4444; background:#fef2f2; color:#b91c1c; }
      .sinst-chip.bad.active .n { background:#ef4444; color:#fff; }
      #sinst-kpi { display:flex; align-items:stretch; padding:6px 8px; gap:4px; }
      .sinst-stat { flex:1 1 0; min-width:0; display:flex; flex-direction:column; gap:1px; padding:6px 12px; border-radius:6px; position:relative; }
      .sinst-stat + .sinst-stat::before { content:''; position:absolute; left:-2px; top:8px; bottom:8px; width:1px; background:var(--border); }
      .sinst-stat .k { font-size:11px; font-weight:500; color:var(--text-muted); white-space:nowrap; }
      .sinst-stat .v { font-size:15px; font-weight:700; color:var(--text); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; font-variant-numeric:tabular-nums; }
      .sinst-stat .v small { font-size:11px; font-weight:500; color:var(--text-muted); margin-left:6px; }
      .sinst-stat .v.accent { color:var(--accent); }
      .sinst-stat .v.neg { color:#ef4444; }
      .sinst-stat .v.warn { color:#d97706; }
      .sinst-stat .v.pos { color:#16a34a; }
      .sinst-kpi-click { cursor:pointer; }
      .sinst-kpi-click:hover { background:color-mix(in srgb, var(--accent) 6%, transparent); }
      .sal-tbl tr.sinst-overdue td { background:#fef2f2; }
      .sal-tbl tr.sinst-overdue:hover td { background:#fee2e2; }
      .sal-tbl tr.sinst-overdue td:first-child { box-shadow:inset 3px 0 0 #ef4444; }
      .sinst-late { display:inline-flex; align-items:center; gap:4px; margin-top:3px; padding:1px 7px; border-radius:999px; background:#fee2e2; color:#b91c1c; font-size:11px; font-weight:600; }
      .sinst-pager { margin-left:auto; display:flex; gap:4px; align-items:center; }
      .sinst-pager button { min-width:30px; height:28px; padding:0 8px; border:1px solid var(--border); border-radius:6px; background:var(--surface); color:var(--text); font-size:12.5px; cursor:pointer; }
      .sinst-pager button:hover:not(:disabled) { border-color:var(--accent); color:var(--accent); }
      .sinst-pager button.on { background:var(--accent); border-color:var(--accent); color:#fff; font-weight:600; }
      .sinst-pager button:disabled { opacity:.45; cursor:default; }
      .sinst-pager .gap { padding:0 4px; color:var(--text-muted); }`;
    document.head.appendChild(s);
  })();

  const daysLate = date => {
    if (!date) return 0;
    const d = new Date(`${String(date).slice(0, 10)}T00:00:00`);
    const t = new Date(); t.setHours(0, 0, 0, 0);
    return Math.max(0, Math.round((t - d) / 86400000));
  };

  /** Page numbers with gaps: 1 ... 4 5 6 ... 12 */
  function pageList(cur, last) {
    const set = new Set([1, last, cur - 1, cur, cur + 1].filter(n => n >= 1 && n <= last));
    const out = [];
    let prev = 0;
    [...set].sort((a, b) => a - b).forEach(n => { if (n - prev > 1) out.push(null); out.push(n); prev = n; });
    return out;
  }

  let salSeq = 0;
  let salDateBar = null;   // shared Sales date bar (mountSalDateBar in app.js)
  async function loadSales() {
    const body = $('#sinst-body');
    if (!body) return;
    const seq = ++salSeq;
    body.innerHTML = '<div class="finance-loading"><i class="fa fa-spinner fa-spin"></i> Loading…</div>';
    const params = { q: C.sal.q, status: C.sal.status, page: C.sal.page, per_page: SAL_PER_PAGE };
    // Sales → Installments date bar (date the plan was sold); left out on All time
    const range = salDateBar?.range();
    if (range?.from) params.date_from = range.from;
    if (range?.to) params.date_to = range.to;
    const res = await API.installmentPlans(params).catch(() => ({ status: 0 }));
    if (seq !== salSeq) return;
    if (res.status !== 200) {
      body.innerHTML = `<div class="finance-loading"><i class="fa fa-circle-exclamation" style="color:#ef4444"></i> ${res.status === 0 ? 'No internet connection.' : 'Failed to load installments'}</div>`;
      $('#sinst-count').textContent = '-';
      $('#sinst-pager').innerHTML = '';
      return;
    }
    C.sal.rows = res.body?.data || [];
    C.sal.lastPage = res.body?.meta?.last_page || 1;
    C.sal.page = res.body?.meta?.page || C.sal.page;
    // Page past the end (plans finished or filter changed): go to the last page
    if (!C.sal.rows.length && C.sal.page > C.sal.lastPage && C.sal.lastPage >= 1 && res.body?.meta?.total) {
      C.sal.page = C.sal.lastPage;
      return loadSales();
    }
    // The tab badge counts every overdue plan, so a date range must not shrink it
    if (!params.date_from && !params.date_to) setTabCount(res.body?.counts?.overdue || 0);
    renderSales(res.body?.summary, res.body?.meta, res.body?.counts || {});
  }

  function setSalStatus(status) {
    C.sal.status = status;
    C.sal.page = 1;
    loadSales();
  }

  function renderChips(counts) {
    const box = $('#sinst-chips');
    if (!box) return;
    box.innerHTML = SAL_CHIPS.map(([key, label, icon]) => `
      <button type="button" class="sinst-chip${C.sal.status === key ? ' active' : ''}${key === 'overdue' && counts.overdue > 0 ? ' bad' : ''}" data-status="${key}">
        ${icon ? `<i class="fa ${icon}"></i>` : ''}${esc(label)}<span class="n">${counts[key] || 0}</span>
      </button>`).join('');
  }

  function renderPager(meta) {
    const pager = $('#sinst-pager');
    const last = C.sal.lastPage;
    const cur = C.sal.page;
    if (last <= 1) { pager.innerHTML = ''; return; }
    pager.innerHTML = `
      <button type="button" data-page="${cur - 1}" ${cur <= 1 ? 'disabled' : ''} title="Previous page"><i class="fa fa-chevron-left"></i></button>
      ${pageList(cur, last).map(n => n === null ? '<span class="gap">...</span>'
        : `<button type="button" data-page="${n}" class="${n === cur ? 'on' : ''}">${n}</button>`).join('')}
      <button type="button" data-page="${cur + 1}" ${cur >= last ? 'disabled' : ''} title="Next page"><i class="fa fa-chevron-right"></i></button>`;
  }

  function renderSales(summary, meta, counts) {
    renderChips(counts);
    const kpi = $('#sinst-kpi');
    if (summary && counts.all) {
      kpi.style.display = '';
      const od = counts.overdue || 0;
      const due = counts.due || 0;
      const stat = (status, label, val, sub, tone = '') => `
        <div class="sinst-stat${status ? ' sinst-kpi-click' : ''}"${status ? ` data-status="${status}"` : ''}>
          <span class="k">${label}</span>
          <span class="v ${tone}">${val}${sub ? `<small>${sub}</small>` : ''}</span>
        </div>`;
      kpi.innerHTML =
        stat('all', 'Plans', counts.all,
          `${counts.active || 0} active · ${counts.completed || 0} done${counts.cancelled ? ` · ${counts.cancelled} cancelled` : ''}`) +
        stat('active', 'To collect', money(summary.outstanding), `${summary.active} active`, 'accent') +
        stat('overdue', 'Overdue', money(summary.overdue), `${od} plan${od === 1 ? '' : 's'}`, od ? 'neg' : '') +
        stat('due', 'Due in 7 days', due, `plan${due === 1 ? '' : 's'}`, due ? 'warn' : '') +
        stat('', 'Collected', money(summary.collected), '', 'pos');
    } else {
      kpi.style.display = 'none';
    }

    const total = meta?.total ?? C.sal.rows.length;
    const from = meta?.from ?? (total ? (C.sal.page - 1) * SAL_PER_PAGE + 1 : 0);
    const to = meta?.to ?? (from ? from + C.sal.rows.length - 1 : 0);
    $('#sinst-count').textContent = total
      ? `Showing ${from} to ${to} of ${total} plan${total !== 1 ? 's' : ''}`
      : 'No plans';
    renderPager(meta);

    const body = $('#sinst-body');
    if (!C.sal.rows.length) {
      body.innerHTML = `<div class="finance-loading">${C.sal.q ? 'No plan matches that search.'
        : C.sal.status === 'overdue' ? 'No overdue installments. Everything is on time.'
        : C.sal.status === 'due' ? 'Nothing due in the next 7 days.'
        : C.sal.status === 'all' ? 'No installment plans found. Plans sold at the POS show up here.'
        : 'No plans in this filter.'}</div>`;
      return;
    }
    body.innerHTML = `<table class="sal-tbl">
      <thead><tr>
        <th>Plan #</th><th>Sold</th><th>Customer</th><th>Product</th><th>Plan</th>
        <th style="text-align:right">Total</th><th style="text-align:right">Paid</th><th style="text-align:right">Balance</th><th>Next due</th><th>Status</th><th></th>
      </tr></thead>
      <tbody>${C.sal.rows.map(p => {
        const active = p.status === 'active';
        const overdue = active && p.is_overdue;
        const late = overdue ? daysLate(p.next_due?.due_date) : 0;
        const nextDue = !active || !p.next_due ? '-'
          : overdue ? `<span style="color:#b91c1c;font-weight:600">${fmtDate(p.next_due.due_date)}</span>
              <div class="schq-sub" style="color:#b91c1c">${money(p.overdue_amount)} overdue${p.overdue_count > 1 ? ` (${p.overdue_count} installments)` : ''}</div>
              <span class="sinst-late"><i class="fa fa-clock"></i> ${late} day${late === 1 ? '' : 's'} late</span>`
          : `${fmtDate(p.next_due.due_date)}<div class="schq-sub">${money(p.next_due.left)}</div>`;
        return `<tr data-id="${p.id}" class="${overdue ? 'sinst-overdue' : ''}" style="cursor:pointer">
        <td class="td-ref"><i class="fa ${overdue ? 'fa-triangle-exclamation' : 'fa-calendar-days'}" style="margin-right:6px;${overdue ? 'color:#ef4444' : 'opacity:.55'}"></i>${esc(p.plan_number)}${p.sale?.sale_number ? `<div class="schq-sub">Bill ${esc(p.sale.sale_number)}</div>` : ''}</td>
        <td class="td-muted">${fmtDate(p.sale?.sold_at || p.created_at)}</td>
        <td class="td-muted">${esc(p.customer?.name || '-')}${p.customer?.phone ? `<div class="schq-sub">${esc(p.customer.phone)}</div>` : ''}</td>
        <td>${esc(p.product?.name || '-')}</td>
        <td class="td-muted">${p.installments} x ${money(p.per_installment)}<div class="schq-sub">${p.paid_count} of ${p.installments} paid</div></td>
        <td class="td-amt">${money(p.total_payable)}</td>
        <td class="td-amt">${money(p.amount_paid)}</td>
        <td class="td-amt"><b${overdue ? ' style="color:#b91c1c"' : ''}>${money(p.balance)}</b></td>
        <td class="td-muted">${nextDue}</td>
        <td>${planPill(p)}</td>
        <td>${active ? `<button class="po-btn-ghost" data-pay="${p.id}"><i class="fa fa-hand-holding-dollar"></i> Pay</button>` : ''}</td>
      </tr>`;
      }).join('')}</tbody>
    </table>`;
    body.querySelectorAll('tr[data-id]').forEach(row => row.addEventListener('click', e => {
      if (e.target.closest('button')) return;
      openDetail(Number(row.dataset.id));
    }));
    body.querySelectorAll('[data-pay]').forEach(b => b.addEventListener('click', () => openPay(Number(b.dataset.pay))));
  }

  // Sales view controls (static markup in index.html)
  (function wireSales() {
    const q = $('#sinst-search');
    if (!q) return;
    q.addEventListener('input', () => {
      clearTimeout(C.sal.timer);
      C.sal.timer = setTimeout(() => { C.sal.q = q.value.trim(); C.sal.page = 1; loadSales(); }, 300);
    });
    $('#sinst-chips')?.addEventListener('click', e => {
      const b = e.target.closest('[data-status]');
      if (b) setSalStatus(b.dataset.status);
    });
    $('#sinst-kpi')?.addEventListener('click', e => {
      const b = e.target.closest('[data-status]');
      if (b) setSalStatus(b.dataset.status);
    });
    $('#sinst-pager')?.addEventListener('click', e => {
      const b = e.target.closest('button[data-page]');
      if (!b || b.disabled) return;
      const n = Number(b.dataset.page);
      if (!(n >= 1 && n <= C.sal.lastPage) || n === C.sal.page) return;
      C.sal.page = n;
      loadSales().then(() => { const w = $('#sinst-body'); if (w) w.scrollTop = 0; });
    });
    $('#sinst-refresh')?.addEventListener('click', loadSales);
    if ($('#sinst-datebar') && typeof mountSalDateBar === 'function') {
      salDateBar = mountSalDateBar($('#sinst-datebar'), { key: 'installments', onChange: () => { C.sal.page = 1; loadSales(); } });
    }
  })();

  Object.assign(window.InstallmentSale, {
    openDetail,
    openPay,
    showPos: () => { loadPos(); setTimeout(() => $('#inst-pos-q')?.focus(), 40); },
    showSalesView: loadSales,
  });
})();
