'use strict';

/*
 * Collecting installments (POS Lite). Needs js/installments.js first. Same rules as
 * the main desktop app (electron_app/renderer/js/installment-collect.js), online only:
 *
 *  InstallmentCollect.mountPos(el)          POS → Installments tab: search (plan no, customer,
 *                                           phone, product, bill no, scanned agreement), chips
 *                                           for due / overdue / active / completed, Pay.
 *  InstallmentCollect.openDetail(id)        Plan window: summary, schedule, payments with
 *                                           receipt reprint, customer details, agreement reprint.
 *  InstallmentCollect.openPay(id)           Payment window: any amount up to the balance. It
 *                                           clears the oldest unpaid installments first.
 *  InstallmentCollect.renderSalesSection(el) Sales → Installments: totals, filters, every plan.
 *  InstallmentCollect.printAgreement(plan) / printPayment(plan, payment)
 *
 * Server: GET /installments, GET /installments/{id}, POST /installments/{id}/payments.
 */
(function () {
  const I = window.Installments;
  if (!I) return;
  const { esc, r2, numOrNull, errMsg, uuid, money, unit, planLabel, fmtDate, pill, planPill, pct, meta } = I;

  const css = `
  .insc-bar { display:flex; align-items:center; gap:8px; }
  .insc-bar .ins-input { flex:1; height:38px; }
  .insc-grid { display:grid; grid-template-columns:repeat(auto-fill, minmax(250px, 1fr)); gap:10px; align-content:start; }
  .insc-card { border:1px solid var(--border, #e6e8ee); border-radius:12px; background:#fff; padding:12px 14px; display:flex; flex-direction:column; gap:7px; cursor:pointer; transition:border-color .12s, box-shadow .12s; }
  .insc-card:hover { border-color:var(--accent, #16a34a); box-shadow:0 4px 14px rgba(15,23,42,.06); }
  .insc-card.overdue { border-color:#fecaca; background:#fffafa; }
  .insc-card-top { display:flex; align-items:center; justify-content:space-between; gap:8px; }
  .insc-no { font-family:ui-monospace, Consolas, monospace; font-size:12px; font-weight:700; color:var(--muted, #6b7280); }
  .insc-title { font-weight:700; font-size:14px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
  .insc-sub { font-size:12px; color:var(--muted, #6b7280); display:flex; gap:10px; flex-wrap:wrap; }
  .insc-money { display:flex; justify-content:space-between; gap:8px; font-size:12.5px; }
  .insc-money b { font-variant-numeric:tabular-nums; }
  .insc-actions { display:flex; justify-content:flex-end; gap:6px; }
  .insc-empty { grid-column:1 / -1; padding:40px 10px; text-align:center; color:var(--muted, #6b7280); font-size:13px; }
  .insc-empty i { display:block; font-size:26px; margin-bottom:8px; opacity:.6; }
  .insc-pager { display:flex; justify-content:center; align-items:center; gap:8px; font-size:12.5px; color:var(--muted, #6b7280); padding:6px 0; }
  .insc-kpis { display:grid; grid-template-columns:repeat(4, 1fr); gap:8px; }
  .insc-kpi { border:1px solid var(--border, #e6e8ee); border-radius:10px; padding:9px 12px; display:flex; flex-direction:column; gap:2px; }
  .insc-kpi span { font-size:11.5px; color:var(--muted, #6b7280); }
  .insc-kpi b { font-size:16px; font-variant-numeric:tabular-nums; }
  .insc-kpi.good b { color:#16a34a; }
  .insc-kpi.accent b { color:var(--accent, #16a34a); }
  .insc-kpi.bad { border-color:#fecaca; background:#fef2f2; }
  .insc-kpi.bad b { color:#b91c1c; }
  .insc-kv { display:grid; grid-template-columns:140px 1fr; gap:5px 12px; font-size:13px; margin:0; }
  .insc-kv dt { color:var(--muted, #6b7280); }
  .insc-kv dd { margin:0; }
  .insc-quick { display:flex; flex-wrap:wrap; gap:6px; margin-bottom:6px; }
  .insc-quick button { border:1px solid var(--border, #d1d5db); background:#fff; border-radius:9px; padding:6px 11px; cursor:pointer; display:flex; flex-direction:column; align-items:flex-start; gap:1px; font-size:13px; color:var(--text, #1c2130); }
  .insc-quick button small { font-size:11px; color:var(--muted, #6b7280); }
  .insc-quick button.active { border-color:var(--accent, #16a34a); background:color-mix(in srgb, var(--accent, #16a34a) 8%, #fff); }
  .insc-cover { display:flex; justify-content:space-between; gap:10px; padding:7px 0; border-bottom:1px solid #f1f5f9; font-size:13px; }
  .insc-cover small { display:block; font-size:11.5px; color:var(--muted, #6b7280); }
  .insc-files { display:flex; flex-wrap:wrap; gap:6px; }
  .insc-files img { width:64px; height:64px; object-fit:cover; border-radius:8px; border:1px solid var(--border, #e6e8ee); }
  .insc-files a.doc { font-size:12.5px; }
  /* Sales → Installments */
  .insc-sal-table tr.overdue td { background:#fef2f2; }
  .insc-sal-table tr.overdue td:first-child { box-shadow:inset 3px 0 0 #ef4444; }
  `;
  const styleEl = document.createElement('style');
  styleEl.id = 'ins-collect-css';
  styleEl.textContent = css;
  document.head.appendChild(styleEl);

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

  const plural = (n, one, many, extra = {}) => t(n === 1 ? one : many, { n, ...extra });

  // ══ POS → Installments ═════════════════════════════════════════════════════
  const P = { el: null, q: '', status: 'due', page: 1, lastPage: 1, rows: [], counts: {}, timer: null, seq: 0 };
  const POS_PER_PAGE = 24;

  function mountPos(el) {
    if (!el) return;
    if (P.el !== el) {
      P.el = el;
      el.innerHTML = `
        <div class="insc-bar">
          <input type="text" class="ins-input" id="insc-q" placeholder="${esc(t('Search plan no, customer name or phone, product or bill no, or scan the agreement…'))}" autocomplete="off">
          <button type="button" class="ins-btn" id="insc-refresh" title="${esc(t('Refresh'))}"><i class="fa-solid fa-arrows-rotate"></i></button>
        </div>
        <div class="ins-chips" id="insc-chips" style="margin:10px 0"></div>
        <div class="insc-grid" id="insc-grid"></div>
        <div class="insc-pager" id="insc-pager"></div>`;
      const input = el.querySelector('#insc-q');
      input.addEventListener('input', () => {
        clearTimeout(P.timer);
        P.q = input.value;
        P.timer = setTimeout(() => { P.page = 1; loadPos(); }, 300);
      });
      // Enter / barcode scan on one plan: straight to the payment window
      input.addEventListener('keydown', async (e) => {
        if (e.key !== 'Enter') return;
        e.preventDefault();
        clearTimeout(P.timer);
        P.q = input.value.trim();
        P.page = 1;
        await loadPos();
        const term = P.q.toUpperCase();
        const exact = P.rows.filter((p) => String(p.plan_number).toUpperCase() === term);
        const pick = exact.length === 1 ? exact[0] : (P.rows.length === 1 ? P.rows[0] : null);
        if (pick) (pick.status === 'active' ? openPay(pick.id) : openDetail(pick.id));
      });
      el.querySelector('#insc-refresh').addEventListener('click', () => loadPos());
      el.querySelector('#insc-chips').addEventListener('click', (e) => {
        const c = e.target.closest('[data-status]');
        if (!c) return;
        P.status = c.dataset.status;
        P.q = '';
        P.page = 1;
        input.value = '';
        loadPos();
      });
      el.querySelector('#insc-grid').addEventListener('click', (e) => {
        const pay = e.target.closest('[data-pay]');
        if (pay) { openPay(Number(pay.dataset.pay)); return; }
        const card = e.target.closest('[data-id]');
        if (card) openDetail(Number(card.dataset.id));
      });
      el.querySelector('#insc-pager').addEventListener('click', (e) => {
        const b = e.target.closest('button[data-page]');
        if (!b || b.disabled) return;
        P.page = Number(b.dataset.page);
        loadPos().then(() => { P.el.scrollTop = 0; });
      });
    }
    loadPos();
    setTimeout(() => el.querySelector('#insc-q')?.focus(), 40);
  }

  async function loadPos() {
    const grid = P.el?.querySelector('#insc-grid');
    if (!grid) return;
    await I.loadSettings();
    const seq = ++P.seq;
    if (!P.rows.length) grid.innerHTML = `<div class="insc-empty"><i class="fa-solid fa-spinner fa-spin"></i></div>`;
    const status = P.q.trim() ? 'all' : P.status;
    const res = await API.installmentPlans({ q: P.q.trim(), status, page: P.page, per_page: POS_PER_PAGE }).catch(() => ({ status: 0 }));
    if (seq !== P.seq) return; // a newer search / chip / page click superseded this one
    if (res.status !== 200) {
      P.el.querySelector('#insc-pager').innerHTML = '';
      grid.innerHTML = `<div class="insc-empty" style="color:#dc2626"><i class="fa-solid fa-circle-exclamation"></i>${esc(res.status === 0 ? t('No internet connection. Installments need the internet.') : errMsg(res, 'Failed to load installments'))}</div>`;
      return;
    }
    P.rows = res.body?.data || [];
    P.counts = res.body?.counts || {};
    P.lastPage = res.body?.meta?.last_page || 1;
    P.page = res.body?.meta?.page || P.page;
    renderPos();
  }

  function renderPos() {
    const chips = P.el.querySelector('#insc-chips');
    const grid = P.el.querySelector('#insc-grid');
    const searching = !!P.q.trim();
    const n = P.counts;
    const chip = (key, label, icon = '') => `<button type="button" class="ins-chip${!searching && P.status === key ? ' active' : ''}${key === 'overdue' && n.overdue > 0 ? ' bad' : ''}" data-status="${key}">${icon ? `<i class="fa-solid ${icon}"></i>` : ''}${esc(t(label))}<span class="n">${n[key] || 0}</span></button>`;
    chips.innerHTML = [
      chip('due', 'Due now', 'fa-bell'),
      chip('overdue', 'Overdue', 'fa-triangle-exclamation'),
      chip('active', 'Active'),
      chip('completed', 'Completed'),
      chip('cancelled', 'Cancelled'),
      chip('all', 'All'),
    ].join('');

    const pager = P.el.querySelector('#insc-pager');
    pager.innerHTML = P.lastPage > 1 ? `
      <button type="button" class="ins-btn sm" data-page="${P.page - 1}"${P.page <= 1 ? ' disabled' : ''}><i class="fa-solid fa-chevron-left"></i></button>
      <span>${esc(t('Page {p} of {n}', { p: P.page, n: P.lastPage }))}</span>
      <button type="button" class="ins-btn sm" data-page="${P.page + 1}"${P.page >= P.lastPage ? ' disabled' : ''}><i class="fa-solid fa-chevron-right"></i></button>` : '';

    if (!P.rows.length) {
      grid.innerHTML = `<div class="insc-empty"><i class="fa-solid fa-calendar-check"></i>${esc(searching ? t('No plan matches that search.')
        : P.status === 'due' ? t('Nothing due in the next 7 days.')
        : P.status === 'overdue' ? t('No overdue installments.')
        : t('No installment plans here. Sell an installment product from the Products tab to start one.'))}</div>`;
      return;
    }
    grid.innerHTML = P.rows.map((p) => {
      const nd = p.next_due;
      const active = p.status === 'active';
      const overdue = active && p.is_overdue;
      return `<div class="insc-card${overdue ? ' overdue' : ''}" data-id="${p.id}">
        <div class="insc-card-top"><span class="insc-no">${esc(p.plan_number)}</span>${planPill(p)}</div>
        <div class="insc-title">${esc(p.product?.name || '-')}</div>
        <div class="insc-sub"><span><i class="fa-solid fa-user"></i> ${esc(p.customer?.name || '-')}</span>${p.customer?.phone ? `<span><i class="fa-solid fa-phone"></i> ${esc(p.customer.phone)}</span>` : ''}</div>
        <div class="ins-progress"><span style="width:${pct(p)}%"></span></div>
        <div class="insc-sub"><span>${esc(t('{a} of {b} paid', { a: p.paid_count, b: p.installments }))}</span><span>${money(p.per_installment)} / ${esc(t(unit(p.frequency).per))}</span></div>
        <div class="insc-money">
          ${!active ? `<span class="ins-muted">${esc(t(p.status === 'completed' ? 'Paid off' : 'Cancelled'))}</span>`
            : overdue ? `<span style="color:#dc2626">${esc(t('Overdue'))} <b>${money(p.overdue_amount)}</b></span>`
            : nd ? `<span class="ins-muted">${esc(t('Next {date}', { date: fmtDate(nd.due_date) }))} <b style="color:var(--text, #1c2130)">${money(nd.left)}</b></span>` : '<span></span>'}
          <span class="ins-muted">${esc(t('Balance'))} <b style="color:${overdue ? '#b91c1c' : 'var(--text, #1c2130)'}">${money(p.balance)}</b></span>
        </div>
        ${active ? `<div class="insc-actions"><button type="button" class="ins-btn sm primary" data-pay="${p.id}"><i class="fa-solid fa-hand-holding-dollar"></i> ${esc(t('Pay'))}</button></div>` : ''}
      </div>`;
    }).join('');
  }

  function refreshAll() {
    if (P.el?.isConnected && P.el.offsetParent !== null) loadPos();
    if (SAL.el?.isConnected) loadSales();
  }
  window.addEventListener('installments:changed', refreshAll);

  // ══ Plan window ════════════════════════════════════════════════════════════
  let D = null;

  async function openDetail(id, { done = false, plan = null } = {}) {
    await I.loadSettings();
    if (D) { D.win.close(); D = null; }
    const my = { id, plan, done, win: null };
    D = my;
    my.win = I.overlay({ icon: 'fa-calendar-days', title: esc(t('Installment plan')), size: 'wide', onDismiss: closeDetail });
    if (plan?.schedule) { renderDetail(); return; }
    await reloadDetail();
  }

  function closeDetail() {
    D?.win.close();
    D = null;
  }

  async function reloadDetail() {
    const my = D;
    if (!my) return;
    const res = await API.installmentPlan(my.id).catch(() => ({ status: 0 }));
    if (D !== my) return;
    if (res.status !== 200 || !res.body?.data) {
      my.win.render({ body: `<div class="ins-banner bad"><i class="fa-solid fa-circle-exclamation"></i><span>${esc(res.status === 0 ? t('No internet connection.') : errMsg(res, 'Could not load the plan.'))}</span></div>` });
      return;
    }
    my.plan = res.body.data;
    renderDetail();
  }

  function answerHtml(a) {
    const v = a.value;
    if (v === null || v === undefined || v === '' || (Array.isArray(v) && !v.length)) return '-';
    if (['file', 'id_copy', 'signature'].includes(a.type)) {
      const list = Array.isArray(v) ? v : [v];
      return `<div class="insc-files">${list.map((u) => (/\.(png|jpe?g|gif|webp|bmp)(\?|$)/i.test(u)
        ? `<a href="${esc(u)}" target="_blank" rel="noopener"><img src="${esc(u)}" alt=""></a>`
        : `<a class="doc" href="${esc(u)}" target="_blank" rel="noopener"><i class="fa-solid fa-file"></i> ${esc(decodeURIComponent(String(u).split('/').pop().split('?')[0]))}</a>`)).join('')}</div>`;
    }
    return esc(Array.isArray(v) ? v.join(', ') : v);
  }

  function renderDetail() {
    const p = D?.plan;
    if (!p) return;
    const u = unit(p.frequency);
    const active = p.status === 'active';
    const rows = p.schedule || [];
    const pays = p.payments || [];
    const details = p.customer_details?.sections || [];
    const hasInt = Number(p.interest_total) > 0;
    const soldAt = p.sale?.sold_at || p.created_at;

    D.win.render({
      title: `${esc(p.plan_number)} ${planPill(p)}`,
      sub: `${esc(p.customer?.name || '-')}${p.customer?.phone ? ` · ${esc(p.customer.phone)}` : ''} · ${esc(p.product?.name || '-')}`,
      body: `
        ${D.done ? `<div class="ins-banner"><i class="fa-solid fa-circle-check"></i><span>${esc(t('Sale complete on bill {no}.', { no: p.sale?.sale_number || '-' }))}${Number(p.down_payment) > 0 ? ` ${esc(t('Down payment {amount} received.', { amount: money(p.down_payment) }))}` : ''}</span></div>` : ''}
        ${p.status === 'cancelled' ? `<div class="ins-banner warn"><i class="fa-solid fa-ban"></i><span>${esc(t('Cancelled {date}. The bill was reverted, so nothing more is collected.', { date: fmtDate(p.cancelled_at, true) }))}</span></div>` : ''}
        ${p.status === 'completed' ? `<div class="ins-banner"><i class="fa-solid fa-circle-check"></i><span>${esc(t('Fully paid {date}.', { date: fmtDate(p.completed_at, true) }))}</span></div>` : ''}
        ${active && p.overdue_count > 0 ? `<div class="ins-banner bad"><i class="fa-solid fa-triangle-exclamation"></i><span>${esc(plural(p.overdue_count, '{n} installment overdue · {amount}', '{n} installments overdue · {amount}', { amount: money(p.overdue_amount) }))}</span></div>` : ''}

        <div class="insc-kpis">
          <div class="insc-kpi"><span>${esc(t('Total to pay'))}</span><b>${money(p.total_payable)}</b></div>
          <div class="insc-kpi good"><span>${esc(t('Paid'))}</span><b>${money(p.amount_paid)}</b></div>
          <div class="insc-kpi accent"><span>${esc(t('Balance'))}</span><b>${money(p.balance)}</b></div>
          <div class="insc-kpi${Number(p.overdue_amount) > 0 ? ' bad' : ''}"><span>${esc(t('Overdue'))}</span><b>${money(p.overdue_amount)}</b></div>
        </div>
        <div class="ins-progress"><span style="width:${pct(p)}%"></span></div>

        <div class="ins-grid2">
          <dl class="insc-kv">
            <dt>${esc(t('Product'))}</dt><dd>${esc(p.product?.name || '-')}${p.product?.sku ? ` <span class="ins-muted">(${esc(p.product.sku)})</span>` : ''}</dd>
            <dt>${esc(t('Price'))}</dt><dd>${money(p.price)}</dd>
            <dt>${esc(t('Down payment'))}</dt><dd>${Number(p.down_payment) > 0 ? money(p.down_payment) : '-'}</dd>
            <dt>${esc(t('Paid over time'))}</dt><dd>${money(p.financed)}</dd>
            <dt>${esc(t('Interest'))}</dt><dd>${hasInt ? money(p.interest_total) : '-'}</dd>
          </dl>
          <dl class="insc-kv">
            <dt>${esc(t('Bill No.'))}</dt><dd>${esc(p.sale?.sale_number || '-')}</dd>
            <dt>${esc(t('Plan'))}</dt><dd>${esc(planLabel(p.installments, p.frequency))} · ${esc(t(u.every).toLowerCase())}</dd>
            <dt>${esc(t('Per {unit}', { unit: t(u.per) }))}</dt><dd>${money(p.per_installment)}</dd>
            <dt>${esc(t('Sold'))}</dt><dd>${esc(fmtDate(soldAt, true))}${p.sold_by ? ` <span class="ins-muted">${esc(t('by {name}', { name: p.sold_by }))}</span>` : ''}</dd>
            <dt>${esc(t('Last due'))}</dt><dd>${esc(fmtDate(p.last_due_date))}</dd>
          </dl>
        </div>
        ${p.notes ? `<div class="ins-hint"><b>${esc(t('Notes'))}:</b> ${esc(p.notes)}</div>` : ''}

        <div class="ins-sec-title">${esc(t('Schedule'))}</div>
        <div class="ins-tbl-wrap" style="max-height:none">
          <table class="ins-tbl">
            <thead><tr><th>#</th><th>${esc(t('Due date'))}</th>${hasInt ? `<th class="r">${esc(t('Price part'))}</th><th class="r">${esc(t('Interest'))}</th>` : ''}<th class="r">${esc(t('Amount'))}</th><th class="r">${esc(t('Paid'))}</th><th class="r">${esc(t('Left'))}</th><th>${esc(t('Status'))}</th><th>${esc(t('Paid on'))}</th></tr></thead>
            <tbody>
              ${Number(p.down_payment) > 0 ? `<tr class="down"><td><i class="fa-solid fa-hand-holding-dollar"></i></td><td>${esc(fmtDate(soldAt))} <span class="ins-muted">${esc(t('down payment'))}</span></td>${hasInt ? `<td class="r">${money(p.down_payment)}</td><td class="r">-</td>` : ''}<td class="r">${money(p.down_payment)}</td><td class="r">${money(p.down_payment)}</td><td class="r">-</td><td>${pill('paid')}</td><td class="ins-muted">${esc(fmtDate(soldAt))}</td></tr>` : ''}
              ${rows.map((r) => `<tr class="${r.status === 'overdue' ? 'overdue' : r.status === 'paid' ? 'paid' : ''}">
                <td>${r.no}</td><td>${esc(fmtDate(r.due_date))}</td>
                ${hasInt ? `<td class="r">${money(r.principal)}</td><td class="r">${money(r.interest)}</td>` : ''}
                <td class="r"><b>${money(r.amount)}</b></td><td class="r">${Number(r.paid_amount) > 0 ? money(r.paid_amount) : '-'}</td>
                <td class="r">${Number(r.left) > 0 ? money(r.left) : '-'}</td>
                <td>${['completed', 'cancelled'].includes(r.status) ? pill(r.status === 'completed' ? 'paid' : 'cancelled') : pill(r.status)}</td>
                <td class="ins-muted">${r.paid_at ? esc(fmtDate(r.paid_at)) : ''}</td>
              </tr>`).join('')}
            </tbody>
          </table>
        </div>

        <div class="ins-sec-title">${esc(t('Payments'))}</div>
        ${pays.length ? `<div class="ins-tbl-wrap" style="max-height:none">
          <table class="ins-tbl">
            <thead><tr><th>${esc(t('Receipt'))}</th><th>${esc(t('Date'))}</th><th>${esc(t('For'))}</th><th>${esc(t('Method'))}</th><th class="r">${esc(t('Amount'))}</th><th class="r">${esc(t('Balance after'))}</th><th>${esc(t('Received by'))}</th><th></th></tr></thead>
            <tbody>${pays.map((x) => `<tr>
              <td><b>${esc(x.receipt_number)}</b></td>
              <td>${esc(fmtDate(x.paid_at, true))}</td>
              <td>${esc(x.kind === 'down_payment' ? t('Down payment') : (x.allocations || []).length ? t('Installment {list}', { list: (x.allocations || []).map((a) => a.no + (a.cleared ? '' : ` (${t('part')})`)).join(', ') }) : t('Installment'))}</td>
              <td>${esc(t(x.payment_method === 'card' ? 'Card' : 'Cash'))}</td>
              <td class="r"><b>${money(x.amount)}</b></td>
              <td class="r">${money(x.balance_after)}</td>
              <td class="ins-muted">${esc(x.received_by || '-')}</td>
              <td class="r"><button type="button" class="ins-icon-btn print" data-reprint="${x.id}" title="${esc(t('Print receipt'))}"><i class="fa-solid fa-print"></i></button></td>
            </tr>`).join('')}</tbody>
          </table>
        </div>` : `<div class="ins-hint">${esc(t('No payments yet.'))}</div>`}

        ${details.length ? `
          <div class="ins-sec-title">${esc(t('Customer details'))}${p.customer_details?.form_name ? ` <span style="text-transform:none;font-weight:500">· ${esc(p.customer_details.form_name)}</span>` : ''}</div>
          ${details.map((s) => (s.entries || []).map((entry, i) => `
            <div style="border:1px solid var(--border, #e6e8ee);border-radius:10px;padding:10px 12px">
              ${details.length > 1 || s.repeat ? `<div style="font-weight:700;font-size:13px;margin-bottom:6px">${esc(s.title)}${s.repeat ? ` ${i + 1}` : ''}</div>` : ''}
              <dl class="insc-kv" style="grid-template-columns:180px 1fr">${(entry || []).map((a) => `<dt>${esc(a.label)}</dt><dd>${answerHtml(a)}</dd>`).join('')}</dl>
            </div>`).join('')).join('')}` : ''}`,
      foot: `
        <button type="button" class="ins-btn" id="insc-d-print"><i class="fa-solid fa-print"></i> ${esc(t('Print agreement'))}</button>
        <span class="ins-grow"></span>
        <button type="button" class="ins-btn" data-act="dismiss">${esc(t('Close'))}</button>
        ${active && Number(p.balance) > 0 ? `<button type="button" class="ins-btn primary" id="insc-d-pay"><i class="fa-solid fa-hand-holding-dollar"></i> ${esc(t('Take payment'))}</button>` : ''}`,
    });
    D.win.q('#insc-d-print').addEventListener('click', () => printAgreement(p));
    D.win.q('#insc-d-pay')?.addEventListener('click', () => openPay(p.id, p));
    D.win.qa('[data-reprint]').forEach((b) => b.addEventListener('click', () => {
      const pay = pays.find((x) => x.id === Number(b.dataset.reprint));
      if (pay) printPayment(p, pay);
    }));
  }

  // ══ Payment window ═════════════════════════════════════════════════════════
  let Y = null;

  async function openPay(id, plan = null) {
    if (Y) return;
    await I.loadSettings();
    if (!plan?.schedule) {
      const res = await API.installmentPlan(id).catch(() => ({ status: 0 }));
      if (res.status !== 200 || !res.body?.data) { I.toast(res.status === 0 ? t('No internet connection. Payments need the internet.') : errMsg(res, 'Could not load the plan.'), 'error'); return; }
      plan = res.body.data;
    }
    if (plan.status !== 'active' || !(Number(plan.balance) > 0)) { openDetail(plan.id, { plan }); return; }
    const nextLeft = r2(plan.next_due?.left || 0);
    Y = {
      plan,
      amount: Number(plan.overdue_amount) > 0 ? r2(plan.overdue_amount) : (nextLeft || r2(plan.balance)),
      method: 'cash',
      tendered: '',
      note: '',
      print: true,
      uuid: uuid(),
      busy: false,
    };
    Y.win = I.overlay({
      icon: 'fa-hand-holding-dollar',
      title: esc(t('Take a payment')),
      size: 'mid',
      onDismiss: () => { Y?.win.close(); Y = null; },
      busy: () => !!Y?.busy,
    });
    renderPay(true);
  }

  function quickOptions(p) {
    const open = (p.schedule || []).filter((r) => Number(r.left) > 0.005);
    const opts = [];
    if (open[0]) opts.push([t('Next installment (#{n})', { n: open[0].no }), r2(open[0].left)]);
    if (Number(p.overdue_amount) > 0) opts.push([t('All overdue'), r2(p.overdue_amount)]);
    if (open.length > 2) opts.push([t('Next 2 installments'), r2(Number(open[0].left) + Number(open[1].left))]);
    opts.push([t('Full balance'), r2(p.balance)]);
    const seen = new Set();
    return opts.filter(([, v]) => v > 0 && !seen.has(v) && seen.add(v));
  }

  function renderPay(fresh) {
    const p = Y.plan;
    const u = unit(p.frequency);
    Y.win.render({
      sub: `${esc(p.plan_number)} · ${esc(p.customer?.name || '-')}`,
      body: `
        <div class="ins-err" id="insc-p-err"></div>
        <div style="display:grid;grid-template-columns:minmax(0,1.3fr) minmax(220px,1fr);gap:16px;align-items:start">
          <div style="display:flex;flex-direction:column;gap:12px;min-width:0">
            <div style="border:1px solid var(--border, #e6e8ee);border-radius:10px;padding:10px 12px;display:flex;flex-direction:column;gap:6px">
              <div style="display:flex;justify-content:space-between;gap:8px"><span><b>${esc(p.product?.name || '-')}</b> <span class="ins-muted">${esc(planLabel(p.installments, p.frequency))} · ${money(p.per_installment)} / ${esc(t(u.per))}</span></span>${planPill(p)}</div>
              <div class="ins-progress"><span style="width:${pct(p)}%"></span></div>
              <div style="display:flex;justify-content:space-between;gap:8px;font-size:12.5px"><span class="ins-muted">${esc(t('{a} of {b} paid', { a: p.paid_count, b: p.installments }))}${p.next_due ? ` · ${esc(t('next due {date}', { date: fmtDate(p.next_due.due_date) }))}` : ''}</span><span>${esc(t('Balance'))} <b>${money(p.balance)}</b></span></div>
            </div>
            <div>
              <label class="ins-label">${esc(t('Amount'))}</label>
              <div class="insc-quick" id="insc-p-quick">${quickOptions(p).map(([l, v]) => `<button type="button" data-v="${v}"><small>${esc(l)}</small><b>${money(v)}</b></button>`).join('')}</div>
              <input type="number" min="0" step="0.01" id="insc-p-amount" class="ins-input" style="height:42px;font-size:17px;font-weight:700" value="${Y.amount || ''}">
              <div class="ins-hint" style="margin-top:4px">${esc(t('Any amount up to the balance. More than one installment is fine: it clears the oldest unpaid ones first.'))}</div>
            </div>
            <div>
              <label class="ins-label">${esc(t('Payment method'))}</label>
              <div class="ins-seg" id="insc-p-method">
                <button type="button" data-m="cash" class="${Y.method === 'cash' ? 'active' : ''}"><i class="fa-solid fa-money-bill-wave"></i> ${esc(t('Cash'))}</button>
                <button type="button" data-m="card" class="${Y.method === 'card' ? 'active' : ''}"><i class="fa-solid fa-credit-card"></i> ${esc(t('Card'))}</button>
              </div>
            </div>
            ${Y.method === 'cash' ? `
            <div class="ins-grid2">
              <div><label class="ins-label">${esc(t('Amount received'))}</label><input type="number" min="0" step="0.01" id="insc-p-tendered" class="ins-input" value="${esc(Y.tendered)}" placeholder="${esc(t('Same as amount'))}"></div>
              <div><label class="ins-label">${esc(t('Change'))}</label><div class="ins-sum-row" id="insc-p-change" style="height:36px;align-items:center"></div></div>
            </div>` : ''}
            <div><label class="ins-label">${esc(t('Note'))} <span class="ins-muted" style="font-weight:400">(${esc(t('optional'))})</span></label>
              <input type="text" id="insc-p-note" class="ins-input" maxlength="500" value="${esc(Y.note)}"></div>
          </div>
          <div style="border:1px solid var(--border, #e6e8ee);border-radius:12px;padding:12px 14px">
            <div class="ins-sec-title" style="margin-bottom:6px">${esc(t('This payment covers'))}</div>
            <div id="insc-p-covers"></div>
          </div>
        </div>`,
      foot: `
        <label class="ins-hint" style="display:inline-flex;align-items:center;gap:6px;cursor:pointer"><input type="checkbox" id="insc-p-print"${Y.print ? ' checked' : ''} style="accent-color:var(--accent, #16a34a)"> ${esc(t('Print receipt'))}</label>
        <span class="ins-grow"></span>
        <button type="button" class="ins-btn" data-act="dismiss">${esc(t('Cancel'))}</button>
        <button type="button" class="ins-btn primary" id="insc-p-save"><i class="fa-solid fa-check"></i> ${esc(t('Take payment'))}</button>`,
    });
    const amount = Y.win.q('#insc-p-amount');
    amount.addEventListener('input', () => { Y.amount = numOrNull(amount.value) ?? 0; syncPay(); });
    Y.win.qa('#insc-p-quick [data-v]').forEach((b) => b.addEventListener('click', () => { Y.amount = Number(b.dataset.v); amount.value = Y.amount.toFixed(2); syncPay(); }));
    Y.win.qa('#insc-p-method [data-m]').forEach((b) => b.addEventListener('click', () => { Y.method = b.dataset.m; renderPay(false); }));
    Y.win.q('#insc-p-tendered')?.addEventListener('input', (e) => { Y.tendered = e.target.value; syncPay(); });
    Y.win.q('#insc-p-note').addEventListener('input', (e) => { Y.note = e.target.value; });
    Y.win.q('#insc-p-print').addEventListener('change', (e) => { Y.print = e.target.checked; });
    Y.win.qa('input').forEach((i) => i.addEventListener('keydown', (e) => { if (e.key === 'Enter') savePay(); }));
    Y.win.q('#insc-p-save').addEventListener('click', savePay);
    syncPay();
    if (fresh) setTimeout(() => { amount.focus(); amount.select(); }, 60);
  }

  function syncPay() {
    if (!Y) return;
    const p = Y.plan;
    const amt = r2(Y.amount);
    Y.win.qa('#insc-p-quick [data-v]').forEach((b) => b.classList.toggle('active', Number(b.dataset.v) === amt));
    const btn = Y.win.q('#insc-p-save');
    if (btn && !Y.busy) btn.innerHTML = `<i class="fa-solid fa-check"></i> ${esc(amt > 0 ? t('Take {amount}', { amount: money(amt) }) : t('Take payment'))}`;
    const ch = Y.win.q('#insc-p-change');
    if (ch) {
      const change = r2((numOrNull(Y.tendered) ?? amt) - amt);
      ch.innerHTML = change < 0 ? `<span style="color:#b91c1c">${esc(t('Still needed'))}</span><b style="color:#b91c1c">${money(-change)}</b>` : `<span></span><b>${money(change)}</b>`;
    }
    const box = Y.win.q('#insc-p-covers');
    if (!box) return;
    if (!(amt > 0)) { box.innerHTML = `<div class="ins-hint">${esc(t('Enter an amount.'))}</div>`; return; }
    if (amt > Number(p.balance) + 0.005) { box.innerHTML = `<div class="ins-hint" style="color:#dc2626"><i class="fa-solid fa-circle-exclamation"></i> ${esc(t('More than the balance ({amount}).', { amount: money(p.balance) }))}</div>`; return; }
    const parts = allocate(p.schedule || [], amt);
    const after = r2(Number(p.balance) - amt);
    box.innerHTML = parts.map((a) => `
      <div class="insc-cover">
        <span>${esc(t('Installment {n}', { n: a.no }))}<small>${esc(t('Due {date}', { date: fmtDate(a.due_date) }))}</small></span>
        <span style="text-align:right"><b>${money(a.amount)}</b><small>${a.cleared ? `<span style="color:#16a34a">${esc(t('Cleared'))}</span>` : esc(t('Part paid, {amount} left', { amount: money(a.open - a.amount) }))}</small></span>
      </div>`).join('') + `
      <div class="ins-sum" style="margin-top:8px">
        <div class="ins-sum-row"><span>${esc(t('Balance now'))}</span><b>${money(p.balance)}</b></div>
        <div class="ins-sum-row total"><span>${esc(t('Balance after'))}</span><b>${after > 0.005 ? money(after) : esc(t('Paid off'))}</b></div>
      </div>`;
  }

  async function savePay() {
    if (!Y || Y.busy) return;
    const my = Y;
    const p = Y.plan;
    const errEl = Y.win.q('#insc-p-err');
    I.showErr(errEl, '');
    const amt = r2(Y.amount);
    if (!(amt > 0)) return I.showErr(errEl, t('Enter the amount the customer pays.'));
    if (amt > Number(p.balance) + 0.005) return I.showErr(errEl, t('The most this plan takes is the balance, {amount}.', { amount: money(p.balance) }));
    let tendered = null;
    if (Y.method === 'cash') {
      tendered = numOrNull(Y.tendered) ?? amt;
      if (tendered + 0.005 < amt) return I.showErr(errEl, t('Amount received is less than the payment.'));
    }
    const btn = Y.win.q('#insc-p-save');
    Y.busy = true;
    btn.disabled = true;
    btn.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> ${esc(t('Saving…'))}`;
    const res = await API.installmentPay(p.id, {
      amount: amt, payment_method: Y.method, amount_tendered: tendered, notes: Y.note.trim() || null, client_uuid: Y.uuid,
    }).catch(() => ({ status: 0 }));
    if (Y !== my) return;
    Y.busy = false;
    btn.disabled = false;
    if (res.status !== 201 && res.status !== 200) {
      syncPay();
      return I.showErr(errEl, res.status === 0 ? t('No internet connection. Nothing was saved - try again.') : errMsg(res, 'Could not save the payment.'));
    }
    const plan = res.body?.data || p;
    const payment = res.body?.payment;
    const print = Y.print;
    Y.win.close();
    Y = null;
    I.toast(plan.status === 'completed'
      ? t('{amount} received on {no} - plan paid off', { amount: money(amt), no: plan.plan_number })
      : t('{amount} received on {no}', { amount: money(amt), no: plan.plan_number }), 'success');
    if (D?.id === plan.id) {
      if (plan.schedule) { D.plan = plan; D.done = false; renderDetail(); } else reloadDetail();
    }
    window.dispatchEvent(new CustomEvent('installments:changed'));
    if (print && payment) printPayment(plan, payment);
  }

  // ══ Printing ═══════════════════════════════════════════════════════════════
  async function printAgreement(plan) {
    // Lists send plans without the schedule
    if (!(plan.schedule || []).length && plan.id) {
      const res = await API.installmentPlan(plan.id).catch(() => null);
      if (res?.status === 200 && res.body?.data) plan = res.body.data;
    }
    const rows = plan.schedule || [];
    const inner = `
      ${I.rcptHead()}
      <hr>
      <div class="ins-p-title">${esc(t('INSTALLMENT AGREEMENT'))}</div>
      <div class="ins-p-no">${esc(plan.plan_number)}</div>
      <hr>
      ${meta(t('Date'), fmtDate(plan.sale?.sold_at || plan.created_at, true))}
      ${plan.sale?.sale_number ? meta(t('Bill No.'), plan.sale.sale_number) : ''}
      ${meta(t('Customer'), plan.customer?.name || '-')}
      ${plan.customer?.phone ? meta(t('Phone'), plan.customer.phone) : ''}
      ${meta(t('Product'), plan.product?.name || '-')}
      ${plan.product?.sku ? meta(t('SKU'), plan.product.sku) : ''}
      ${meta(t('Plan'), `${planLabel(plan.installments, plan.frequency)} (${t(unit(plan.frequency).every).toLowerCase()})`)}
      ${plan.sold_by ? meta(t('Sold by'), plan.sold_by) : ''}
      <hr>
      ${meta(t('Price'), money(plan.price))}
      ${Number(plan.interest_total) > 0 ? meta(t('Interest'), money(plan.interest_total)) : ''}
      ${meta(t('Total to pay'), money(plan.total_payable))}
      ${Number(plan.down_payment) > 0 ? meta(t('Down payment paid'), money(plan.down_payment)) : ''}
      ${Number(plan.amount_paid) > Number(plan.down_payment) + 0.005 ? meta(t('Paid so far'), money(plan.amount_paid)) : ''}
      <div class="rd-row rd-total"><span>${esc(t('Balance'))}</span><span>${esc(money(plan.balance))}</span></div>
      ${rows.length ? `<hr><div class="ins-p-title" style="font-size:11px">${esc(t('PAYMENT SCHEDULE'))}</div>
        ${rows.map((r) => meta(`${r.no}. ${fmtDate(r.due_date)}${r.status === 'paid' ? ` (${t('paid')})` : ''}`, money(r.amount))).join('')}` : ''}
      ${plan.notes ? `<hr><div class="rd-note">${esc(t('Notes'))}: ${esc(plan.notes)}</div>` : ''}
      <hr>
      <div class="rd-footer">${esc(t('Please pay each installment on or before its due date. Keep this agreement safe.'))}</div>
      <div class="ins-p-sign"><span>${esc(t('Customer signature'))}</span><span>${esc(t('Cashier'))}</span></div>`;
    return I.printDoc(`${t('Installment agreement')} ${plan.plan_number}`, inner);
  }

  function printPayment(plan, pay) {
    const isDown = pay.kind === 'down_payment';
    const allocs = pay.allocations || [];
    const inner = `
      ${I.rcptHead()}
      <hr>
      <div class="ins-p-title">${esc(isDown ? t('DOWN PAYMENT RECEIPT') : t('INSTALLMENT PAYMENT'))}</div>
      <div class="ins-p-no">${esc(pay.receipt_number)}</div>
      <hr>
      ${meta(t('Date'), fmtDate(pay.paid_at, true))}
      ${meta(t('Plan No.'), plan.plan_number)}
      ${plan.sale?.sale_number ? meta(t('Bill No.'), plan.sale.sale_number) : ''}
      ${meta(t('Customer'), plan.customer?.name || '-')}
      ${plan.customer?.phone ? meta(t('Phone'), plan.customer.phone) : ''}
      ${meta(t('Product'), plan.product?.name || '-')}
      ${allocs.length ? `<hr>${allocs.map((a) => meta(`${t('Installment {n}', { n: a.no })}${a.due_date ? ` (${fmtDate(a.due_date)})` : ''}${a.cleared ? '' : ` ${t('part')}`}`, money(a.amount))).join('')}` : ''}
      <hr>
      <div class="rd-row rd-total"><span>${esc(t('Amount paid'))}</span><span>${esc(money(pay.amount))}</span></div>
      ${meta(t('Method'), t(pay.payment_method === 'card' ? 'Card' : 'Cash'))}
      ${pay.amount_tendered != null && pay.payment_method !== 'card' ? `${meta(t('Received'), money(pay.amount_tendered))}${meta(t('Change'), money(pay.change_amount || 0))}` : ''}
      ${meta(t('Balance remaining'), money(pay.balance_after))}
      ${Number(pay.balance_after) <= 0.005 ? `<div class="rd-footer" style="font-weight:bold">${esc(t('Plan fully paid. Thank you!'))}</div>` : ''}
      ${pay.received_by ? meta(t('Received by'), pay.received_by) : ''}
      <hr>
      <div class="rd-footer">${esc(t('Thank you. Keep this receipt as proof of payment.'))}</div>`;
    return I.printDoc(`${t('Payment receipt')} ${pay.receipt_number}`, inner);
  }

  // ══ Sales → Installments ═══════════════════════════════════════════════════
  const SAL = { el: null, q: '', status: 'all', page: 1, lastPage: 1, seq: 0 };
  const SAL_PER_PAGE = 20;
  const SAL_CHIPS = [
    ['all', 'All', ''], ['overdue', 'Overdue', 'fa-triangle-exclamation'], ['due', 'Due in 7 days', 'fa-bell'],
    ['active', 'Active', ''], ['completed', 'Completed', ''], ['cancelled', 'Cancelled', ''],
  ];

  function renderSalesSection(el) {
    SAL.el = el;
    SAL.q = '';
    SAL.page = 1;
    el.innerHTML = `
      <div class="salm-toolbar">
        <div class="salm-search"><i class="fa-solid fa-magnifying-glass"></i><input id="insc-s-q" type="text" placeholder="${esc(t('Search plan no, customer, phone, product or bill no…'))}"></div>
        <button class="salm-icon-btn" id="insc-s-refresh"><i class="fa-solid fa-arrows-rotate"></i> ${esc(t('Refresh'))}</button>
      </div>
      <div class="ins-chips" id="insc-s-chips" style="margin:0 0 10px"></div>
      <div class="salm-kpi-bar" id="insc-s-kpi" style="display:none"></div>
      <div id="insc-s-body"><div class="salm-loading">${esc(t('Loading…'))}</div></div>
      <div class="insc-pager" id="insc-s-pager"></div>`;
    let timer = null;
    el.querySelector('#insc-s-q').addEventListener('input', (e) => {
      clearTimeout(timer);
      timer = setTimeout(() => { SAL.q = e.target.value.trim(); SAL.page = 1; loadSales(); }, 300);
    });
    el.querySelector('#insc-s-refresh').addEventListener('click', () => loadSales());
    el.querySelector('#insc-s-chips').addEventListener('click', (e) => {
      const b = e.target.closest('[data-status]');
      if (!b) return;
      SAL.status = b.dataset.status;
      SAL.page = 1;
      loadSales();
    });
    el.querySelector('#insc-s-pager').addEventListener('click', (e) => {
      const b = e.target.closest('button[data-page]');
      if (!b || b.disabled) return;
      SAL.page = Number(b.dataset.page);
      loadSales();
    });
    el.querySelector('#insc-s-body').addEventListener('click', (e) => {
      const pay = e.target.closest('[data-pay]');
      if (pay) { e.stopPropagation(); openPay(Number(pay.dataset.pay)); return; }
      const row = e.target.closest('tr[data-id]');
      if (row) openDetail(Number(row.dataset.id));
    });
    loadSales();
  }

  async function loadSales() {
    const body = SAL.el?.querySelector('#insc-s-body');
    if (!body) return;
    await I.loadSettings();
    const seq = ++SAL.seq;
    body.innerHTML = `<div class="salm-loading">${esc(t('Loading…'))}</div>`;
    const res = await API.installmentPlans({ q: SAL.q, status: SAL.status, page: SAL.page, per_page: SAL_PER_PAGE }).catch(() => ({ status: 0 }));
    if (seq !== SAL.seq || !SAL.el?.isConnected) return;
    if (res.status !== 200) {
      body.innerHTML = `<div class="salm-empty">${esc(res.status === 0 ? t('No internet connection.') : errMsg(res, 'Failed to load installments'))}</div>`;
      SAL.el.querySelector('#insc-s-pager').innerHTML = '';
      return;
    }
    const rows = res.body?.data || [];
    const counts = res.body?.counts || {};
    const summary = res.body?.summary;
    SAL.lastPage = res.body?.meta?.last_page || 1;
    SAL.page = res.body?.meta?.page || SAL.page;

    SAL.el.querySelector('#insc-s-chips').innerHTML = SAL_CHIPS.map(([key, label, icon]) => `
      <button type="button" class="ins-chip${SAL.status === key ? ' active' : ''}${key === 'overdue' && counts.overdue > 0 ? ' bad' : ''}" data-status="${key}">${icon ? `<i class="fa-solid ${icon}"></i>` : ''}${esc(t(label))}<span class="n">${counts[key] || 0}</span></button>`).join('');

    const kpi = SAL.el.querySelector('#insc-s-kpi');
    if (summary && counts.all) {
      kpi.style.display = '';
      kpi.innerHTML = `
        <div class="salm-kpi-item"><span class="salm-kpi-label">${esc(t('Plans'))}</span><span class="salm-kpi-val">${counts.all}</span></div>
        <div class="salm-kpi-item"><span class="salm-kpi-label">${esc(t('To collect'))}</span><span class="salm-kpi-val accent">${money(summary.outstanding)}</span></div>
        <div class="salm-kpi-item"><span class="salm-kpi-label">${esc(t('Overdue'))}</span><span class="salm-kpi-val salm-overdue-val">${money(summary.overdue)}</span></div>
        <div class="salm-kpi-item"><span class="salm-kpi-label">${esc(t('Collected'))}</span><span class="salm-kpi-val">${money(summary.collected)}</span></div>`;
    } else {
      kpi.style.display = 'none';
    }

    SAL.el.querySelector('#insc-s-pager').innerHTML = SAL.lastPage > 1 ? `
      <button type="button" class="ins-btn sm" data-page="${SAL.page - 1}"${SAL.page <= 1 ? ' disabled' : ''}><i class="fa-solid fa-chevron-left"></i></button>
      <span>${esc(t('Page {p} of {n}', { p: SAL.page, n: SAL.lastPage }))}</span>
      <button type="button" class="ins-btn sm" data-page="${SAL.page + 1}"${SAL.page >= SAL.lastPage ? ' disabled' : ''}><i class="fa-solid fa-chevron-right"></i></button>` : '';

    if (!rows.length) {
      body.innerHTML = `<div class="salm-empty">${esc(SAL.q ? t('No plan matches that search.')
        : SAL.status === 'overdue' ? t('No overdue installments. Everything is on time.')
        : SAL.status === 'due' ? t('Nothing due in the next 7 days.')
        : SAL.status === 'all' ? t('No installment plans yet. Plans sold at the POS show up here.')
        : t('No plans in this filter.'))}</div>`;
      return;
    }
    body.innerHTML = `<table class="salm-table insc-sal-table">
      <thead><tr>
        <th>${esc(t('Plan #'))}</th><th>${esc(t('Sold'))}</th><th>${esc(t('Customer'))}</th><th>${esc(t('Product'))}</th><th>${esc(t('Plan'))}</th>
        <th style="text-align:right">${esc(t('Total'))}</th><th style="text-align:right">${esc(t('Paid'))}</th><th style="text-align:right">${esc(t('Balance'))}</th><th>${esc(t('Next due'))}</th><th>${esc(t('Status'))}</th><th></th>
      </tr></thead>
      <tbody>${rows.map((p) => {
        const active = p.status === 'active';
        const overdue = active && p.is_overdue;
        const nextDue = !active || !p.next_due ? '-'
          : overdue ? `<span style="color:#b91c1c;font-weight:600">${esc(fmtDate(p.next_due.due_date))}</span><div class="ins-hint" style="color:#b91c1c">${esc(t('{amount} overdue', { amount: money(p.overdue_amount) }))}</div>`
          : `${esc(fmtDate(p.next_due.due_date))}<div class="ins-hint">${money(p.next_due.left)}</div>`;
        return `<tr data-id="${p.id}" class="${overdue ? 'overdue' : ''}" style="cursor:pointer">
          <td class="salm-ref">${esc(p.plan_number)}${p.sale?.sale_number ? `<div class="ins-hint">${esc(t('Bill {no}', { no: p.sale.sale_number }))}</div>` : ''}</td>
          <td class="salm-muted-cell">${esc(fmtDate(p.sale?.sold_at || p.created_at))}</td>
          <td>${esc(p.customer?.name || '-')}${p.customer?.phone ? `<div class="ins-hint">${esc(p.customer.phone)}</div>` : ''}</td>
          <td>${esc(p.product?.name || '-')}</td>
          <td class="salm-muted-cell">${p.installments} x ${money(p.per_installment)}<div class="ins-hint">${esc(t('{a} of {b} paid', { a: p.paid_count, b: p.installments }))}</div></td>
          <td class="salm-amt-cell">${money(p.total_payable)}</td>
          <td class="salm-amt-cell">${money(p.amount_paid)}</td>
          <td class="salm-amt-cell"><strong${overdue ? ' style="color:#b91c1c"' : ''}>${money(p.balance)}</strong></td>
          <td>${nextDue}</td>
          <td>${planPill(p)}</td>
          <td style="text-align:right">${active ? `<button type="button" class="salm-pay-btn" data-pay="${p.id}"><i class="fa-solid fa-hand-holding-dollar"></i> ${esc(t('Pay'))}</button>` : ''}</td>
        </tr>`;
      }).join('')}</tbody>
    </table>`;
  }

  window.InstallmentCollect = {
    mountPos,
    refreshPos: () => loadPos(),
    openDetail,
    openPay,
    printAgreement,
    printPayment,
    renderSalesSection,
    allocate,
  };
})();
