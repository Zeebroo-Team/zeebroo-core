'use strict';

/*
 * Installment sales (POS Lite) - shared core + the product form's Installment tab.
 * Same server and rules as the main desktop app (electron_app/renderer/js/installments.js).
 *
 *  - Maths: buildSchedule / dueDates are the same as ProductInstallmentService::schedule()
 *    and PosInstallmentService::dueDates(), so the POS shows what the server saves.
 *  - Product form: Advanced "Pay as Installment" switch shows an Installment tab
 *    (frequency, plans, down payment, interest, customer details, live preview).
 *    Saved as is_installment + installment_settings with the product.
 *  - Window shell (overlay), toast and thermal printing used by installment-sale.js
 *    and installment-collect.js.
 *
 * Server: PosInstallmentApiController (/installments), PosCustomFormApiController (/custom-forms).
 * Loaded by products.html, pos.html and dashboard.html. Uses globals: API, t, zeebrooConfirm.
 */
(function () {
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const r2 = (n) => Math.round((Number(n) || 0) * 100 + Number.EPSILON) / 100;
  const numOrNull = (v) => { if (v === '' || v == null) return null; const n = Number(v); return Number.isFinite(n) ? n : null; };
  const errMsg = (res, fallback) => {
    const errors = res?.body?.errors;
    const first = errors ? Object.values(errors).flat()[0] : null;
    return t(first || res?.body?.message || fallback);
  };
  const uuid = () => (crypto.randomUUID ? crypto.randomUUID() : 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
    const r = Math.random() * 16 | 0;
    return (c === 'x' ? r : (r & 0x3 | 0x8)).toString(16);
  }));

  // ── Settings (currency, receipt header, installments_enabled) ─────────────
  let settings = null;
  let settingsReq = null;
  async function loadSettings(force = false) {
    if (settings && !force) return settings;
    if (!settingsReq || force) {
      settingsReq = API.settingsGet().then((res) => {
        if (res?.status === 200) settings = res.body?.data || {};
        return settings || {};
      }).catch(() => settings || {}).finally(() => { settingsReq = null; });
    }
    return settingsReq;
  }
  const enabled = () => !settings || settings.installments_enabled !== false;

  function money(n) {
    const s = settings || {};
    const amount = (Number(n) || 0).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    const currency = (s.currency || 'LKR').toUpperCase();
    return s.currency_position === 'before' ? `${currency} ${amount}` : `${amount} ${currency}`;
  }

  const UNITS = {
    daily: { per: 'day', plural: 'days', every: 'Daily' },
    weekly: { per: 'week', plural: 'weeks', every: 'Weekly' },
    monthly: { per: 'month', plural: 'months', every: 'Monthly' },
    yearly: { per: 'year', plural: 'years', every: 'Yearly' },
  };
  const unit = (freq) => UNITS[freq] || UNITS.monthly;
  const planLabel = (n, freq) => {
    const u = unit(freq);
    return t(n === 1 ? `{n} ${u.per}` : `{n} ${u.plural}`, { n });
  };

  function toDate(v) {
    if (!v) return null;
    if (v instanceof Date) return v;
    const s = String(v);
    const d = /^\d{4}-\d{2}-\d{2}$/.test(s) ? new Date(`${s}T00:00:00`) : new Date(s);
    return isNaN(d.getTime()) ? null : d;
  }
  function fmtDate(v, withTime = false) {
    const d = toDate(v);
    if (!d) return '-';
    const loc = window.i18n?.locale || undefined;
    return withTime
      ? d.toLocaleString(loc, { month: 'short', day: 'numeric', year: 'numeric', hour: '2-digit', minute: '2-digit' })
      : d.toLocaleDateString(loc, { month: 'short', day: 'numeric', year: 'numeric' });
  }
  const ymd = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;

  // ── Maths (same as ProductInstallmentService) ─────────────────────────────
  function readSettings(raw) {
    const s = raw || {};
    return {
      down_payment_enabled: !!s.down_payment_enabled,
      down_payment_type: s.down_payment_type === 'flat' ? 'flat' : 'percentage',
      down_payment_value: Number(s.down_payment_value) || 0,
      interest_enabled: !!s.interest_enabled,
      interest_type: s.interest_type === 'flat' ? 'flat' : 'percentage',
      interest_value: Number(s.interest_value) || 0,
      interest_basis: s.interest_basis === 'installment' ? 'installment' : 'plan',
      frequency: UNITS[s.frequency] ? s.frequency : 'monthly',
      plans: Array.isArray(s.plans) ? s.plans : [],
      customer_details: s.customer_details || { enabled: false },
    };
  }

  function downPayment(price, s) {
    if (!s.down_payment_enabled) return 0;
    const amount = s.down_payment_type === 'flat' ? s.down_payment_value : price * s.down_payment_value / 100;
    return r2(Math.min(Math.max(0, amount), price));
  }

  function totalInterest(financed, s, n) {
    if (!s.interest_enabled || n < 1) return 0;
    const once = s.interest_type === 'flat' ? s.interest_value : financed * s.interest_value / 100;
    return r2(s.interest_basis === 'installment' ? once * n : once);
  }

  function buildSchedule(price, rawSettings, n) {
    const s = readSettings(rawSettings);
    n = Math.max(1, n | 0);
    price = r2(Math.max(0, Number(price) || 0));
    const down = downPayment(price, s);
    const financed = r2(price - down);
    const interest = totalInterest(financed, s, n);
    const total = r2(price + interest);
    const baseP = Math.floor(financed / n * 100 + 1e-6) / 100;
    const baseI = Math.floor(interest / n * 100 + 1e-6) / 100;
    const rows = [];
    let paid = down;
    for (let i = 1; i <= n; i++) {
      const last = i === n;
      const principal = last ? r2(financed - baseP * (n - 1)) : baseP;
      const int = last ? r2(interest - baseI * (n - 1)) : baseI;
      const amount = r2(principal + int);
      paid = r2(paid + amount);
      rows.push({ no: i, principal, interest: int, amount, balance: r2(Math.max(0, total - paid)) });
    }
    return { installments: n, price, down_payment: down, financed, total_interest: interest, total_payable: total, per_installment: rows[0].amount, rows };
  }

  // Same as PosInstallmentService::dueDates(): one period after the sale, no month overflow
  function dueDates(from, freq, n) {
    const y = from.getFullYear(), m = from.getMonth(), d = from.getDate();
    const out = [];
    for (let i = 1; i <= n; i++) {
      let dt;
      if (freq === 'daily') dt = new Date(y, m, d + i);
      else if (freq === 'weekly') dt = new Date(y, m, d + 7 * i);
      else {
        const ty = freq === 'yearly' ? y + i : y;
        const tm = freq === 'yearly' ? m : m + i;
        dt = new Date(ty, tm, Math.min(d, new Date(ty, tm + 1, 0).getDate()));
      }
      out.push(ymd(dt));
    }
    return out;
  }

  // The price the server sells at: the first batch with stock (else the first batch), else the product price
  function priceOf(p) {
    const layers = Array.isArray(p?.layers) ? p.layers : [];
    const layer = layers.find((l) => Number(l.quantity_remaining) > 0) || layers[0];
    const v = layer?.unit_sell_price ?? p?.unit_sell_price ?? p?.unit_price ?? p?.price;
    return r2(Number(v) || 0);
  }

  function plansOf(p) {
    const plans = Array.isArray(p?.installment_settings?.plans) ? p.installment_settings.plans : [];
    return [...new Set(plans.map((x) => Number(typeof x === 'object' ? x.installments : x) | 0).filter((n) => n >= 1))].sort((a, b) => a - b);
  }

  const sellable = (p) => !!(p && p.is_installment && enabled() && plansOf(p).length);

  // ── Styles (windows, product tab, POS list, Sales section) ───────────────
  const css = `
  /* Above the POS modals (50-70) and the Sales window (200-260), below the confirm dialog (300) */
  .ins-overlay { position:fixed; inset:0; z-index:270; display:flex; align-items:center; justify-content:center; padding:20px; background:rgba(15,23,42,.45); }
  .ins-shell { background:var(--card, #fff); color:var(--text, #1c2130); border-radius:14px; width:min(560px, 94vw); max-height:90vh; display:flex; flex-direction:column; box-shadow:0 20px 50px rgba(0,0,0,.25); overflow:hidden; transition:width .18s ease; }
  .ins-shell.wide { width:min(980px, 96vw); }
  .ins-shell.mid { width:min(760px, 96vw); }
  .ins-shell.narrow { width:min(440px, 94vw); }
  .ins-head { display:flex; align-items:center; gap:10px; padding:14px 18px; border-bottom:1px solid var(--border, #e6e8ee); }
  .ins-head-icon { width:32px; height:32px; border-radius:9px; display:flex; align-items:center; justify-content:center; background:color-mix(in srgb, var(--accent, #16a34a) 14%, #fff); color:var(--accent, #16a34a); flex-shrink:0; }
  .ins-head-text { min-width:0; display:flex; flex-direction:column; }
  .ins-head h3 { margin:0; font-size:15px; font-weight:700; display:flex; align-items:center; gap:8px; flex-wrap:wrap; }
  .ins-head small { font-size:12px; color:var(--muted, #6b7280); overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
  .ins-x { margin-left:auto; border:none; background:none; font-size:17px; color:var(--muted, #6b7280); cursor:pointer; width:30px; height:30px; border-radius:8px; flex-shrink:0; }
  .ins-x:hover { background:#f1f5f9; }
  .ins-body { padding:14px 18px; overflow:auto; display:flex; flex-direction:column; gap:12px; min-height:0; flex:1; }
  .ins-foot { display:flex; align-items:center; justify-content:flex-end; gap:8px; padding:12px 18px; border-top:1px solid var(--border, #e6e8ee); }
  .ins-foot .ins-grow { flex:1; }
  .ins-btn { display:inline-flex; align-items:center; justify-content:center; gap:6px; height:34px; padding:0 14px; border-radius:8px; border:1px solid var(--border, #e6e8ee); background:var(--card, #fff); color:var(--text, #1c2130); font-size:13px; font-weight:600; cursor:pointer; white-space:nowrap; }
  .ins-btn:hover { border-color:var(--accent, #16a34a); color:var(--accent, #16a34a); }
  .ins-btn.primary { background:var(--accent, #16a34a); border-color:var(--accent, #16a34a); color:#fff; }
  .ins-btn.primary:hover { filter:brightness(.95); color:#fff; }
  .ins-btn:disabled { opacity:.55; cursor:not-allowed; }
  .ins-btn.sm { height:28px; padding:0 10px; font-size:12px; }
  .ins-input { width:100%; box-sizing:border-box; height:36px; padding:0 11px; border:1px solid var(--border, #d1d5db); border-radius:8px; font-size:13.5px; background:#fff; color:var(--text, #1c2130); font-family:inherit; }
  textarea.ins-input { height:auto; padding:8px 11px; resize:vertical; }
  .ins-input:focus { outline:none; border-color:var(--accent, #16a34a); box-shadow:0 0 0 3px color-mix(in srgb, var(--accent, #16a34a) 15%, transparent); }
  .ins-label { display:block; font-size:12px; font-weight:600; color:var(--muted, #6b7280); margin-bottom:4px; }
  .ins-req { color:#dc2626; }
  .ins-hint { font-size:12px; color:var(--muted, #6b7280); line-height:1.5; }
  .ins-err { font-size:12.5px; color:#b91c1c; background:#fef2f2; border:1px solid #fecaca; border-radius:8px; padding:8px 11px; display:none; }
  .ins-banner { display:flex; gap:8px; align-items:flex-start; font-size:12.5px; border-radius:8px; padding:9px 12px; background:#ecfdf5; color:#065f46; border:1px solid #a7f3d0; }
  .ins-banner.warn { background:#fffbeb; color:#92400e; border-color:#fde68a; }
  .ins-banner.bad { background:#fef2f2; color:#b91c1c; border-color:#fecaca; }
  .ins-sec-title { font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:.04em; color:var(--muted, #6b7280); margin:2px 0 -4px; }
  .ins-grid2 { display:grid; grid-template-columns:1fr 1fr; gap:10px; }
  .ins-grid3 { display:grid; grid-template-columns:1fr 1fr 1fr; gap:10px; }
  .ins-seg { display:inline-flex; border:1px solid var(--border, #d1d5db); border-radius:8px; overflow:hidden; }
  .ins-seg button { border:0; background:#fff; padding:7px 14px; font-size:13px; cursor:pointer; color:var(--text, #1c2130); display:inline-flex; align-items:center; gap:6px; }
  .ins-seg button + button { border-left:1px solid var(--border, #d1d5db); }
  .ins-seg button.active { background:var(--accent, #16a34a); color:#fff; font-weight:600; }
  .ins-tbl-wrap { border:1px solid var(--border, #e6e8ee); border-radius:10px; overflow:auto; max-height:260px; }
  .ins-tbl { width:100%; border-collapse:collapse; font-size:12.5px; }
  .ins-tbl th { position:sticky; top:0; background:#f8fafc; text-align:left; font-weight:600; color:var(--muted, #6b7280); padding:7px 10px; border-bottom:1px solid var(--border, #e6e8ee); white-space:nowrap; }
  .ins-tbl td { padding:7px 10px; border-bottom:1px solid #f1f5f9; white-space:nowrap; }
  .ins-tbl tr:last-child td { border-bottom:0; }
  .ins-tbl .r { text-align:right; font-variant-numeric:tabular-nums; }
  .ins-tbl tr.down td { background:#f0fdf4; }
  .ins-tbl tr.overdue td { background:#fef2f2; }
  .ins-tbl tr.paid td { color:var(--muted, #6b7280); }
  .ins-muted { color:var(--muted, #6b7280); }
  .ins-sum { display:flex; flex-direction:column; gap:5px; }
  .ins-sum-row { display:flex; justify-content:space-between; gap:10px; font-size:13px; }
  .ins-sum-row span { color:var(--muted, #6b7280); }
  .ins-sum-row.total { border-top:1px solid var(--border, #e6e8ee); padding-top:6px; margin-top:2px; font-size:14px; }
  .ins-sum-row.total span { color:var(--text, #1c2130); font-weight:600; }
  .ins-st { display:inline-flex; align-items:center; font-size:11px; font-weight:600; border-radius:999px; padding:2px 8px; white-space:nowrap; color:var(--c); background:color-mix(in srgb, var(--c) 14%, #fff); }
  .ins-progress { height:6px; border-radius:999px; background:#e5e7eb; overflow:hidden; }
  .ins-progress span { display:block; height:100%; background:var(--accent, #16a34a); border-radius:999px; }
  .ins-chips { display:flex; flex-wrap:wrap; gap:6px; }
  .ins-chip { display:inline-flex; align-items:center; gap:6px; border:1px solid var(--border, #d1d5db); background:#fff; color:var(--text, #1c2130); border-radius:999px; padding:5px 12px; font-size:12.5px; cursor:pointer; }
  .ins-chip .n { min-width:18px; padding:0 6px; border-radius:999px; background:#f1f5f9; color:var(--muted, #6b7280); font-size:11px; font-weight:700; text-align:center; line-height:18px; }
  .ins-chip.active { border-color:var(--accent, #16a34a); background:color-mix(in srgb, var(--accent, #16a34a) 10%, #fff); color:var(--accent, #16a34a); font-weight:600; }
  .ins-chip.active .n { background:var(--accent, #16a34a); color:#fff; }
  .ins-chip.bad .n { background:#fee2e2; color:#b91c1c; }
  .ins-toast { position:fixed; left:50%; bottom:24px; transform:translateX(-50%); z-index:295; background:#1c2130; color:#fff; padding:10px 16px; border-radius:10px; font-size:13px; box-shadow:0 8px 24px rgba(0,0,0,.2); max-width:min(520px, 90vw); }
  .ins-toast.error { background:#dc2626; }
  .ins-toast.success { background:#15803d; }
  /* Choice: full payment or installments */
  .ins-choice { display:grid; grid-template-columns:1fr 1fr; gap:10px; }
  .ins-choice button { border:1.5px solid var(--border, #e6e8ee); background:#fff; border-radius:12px; padding:16px 12px; cursor:pointer; display:flex; flex-direction:column; align-items:center; gap:6px; color:var(--text, #1c2130); font-size:13px; }
  .ins-choice button i { font-size:22px; color:var(--accent, #16a34a); }
  .ins-choice button b { font-size:14px; }
  .ins-choice button small { color:var(--muted, #6b7280); font-size:12px; text-align:center; }
  .ins-choice button kbd { font-size:10.5px; border:1px solid var(--border, #d1d5db); border-radius:4px; padding:0 5px; color:var(--muted, #6b7280); }
  .ins-choice button:hover, .ins-choice button:focus { border-color:var(--accent, #16a34a); outline:none; background:color-mix(in srgb, var(--accent, #16a34a) 5%, #fff); }
  /* Product form tab */
  .ins-pf { display:flex; flex-direction:column; gap:14px; }
  .ins-pf-card { border:1px solid var(--border, #e6e8ee); border-radius:10px; padding:12px 14px; display:flex; flex-direction:column; gap:10px; }
  .ins-pf-card-head { display:flex; align-items:center; gap:10px; }
  .ins-pf-card-head b { font-size:13.5px; }
  .ins-pf-card-head .ins-hint { margin-left:auto; }
  .ins-pf-switch { display:inline-flex; align-items:center; gap:8px; font-size:13px; font-weight:600; cursor:pointer; }
  .ins-pf-switch input { width:16px; height:16px; accent-color:var(--accent, #16a34a); }
  .ins-plan-tags { display:flex; flex-wrap:wrap; gap:6px; }
  .ins-plan-tag { display:inline-flex; align-items:center; gap:4px; border:1px solid var(--accent, #16a34a); color:var(--accent, #16a34a); background:color-mix(in srgb, var(--accent, #16a34a) 8%, #fff); border-radius:999px; padding:3px 4px 3px 11px; font-size:12.5px; font-weight:600; }
  .ins-plan-tag button { border:0; background:transparent; color:inherit; cursor:pointer; padding:1px 5px; border-radius:999px; font-size:11px; }
  .ins-plan-tag button:hover { background:#fee2e2; color:#dc2626; }
  .ins-field-row { display:grid; grid-template-columns:1.6fr 1fr auto auto; gap:6px; align-items:center; }
  .ins-field-row .ins-opts { grid-column:1 / -1; }
  .ins-field-row label { font-size:12px; display:inline-flex; align-items:center; gap:4px; white-space:nowrap; }
  .ins-icon-btn { border:0; background:transparent; color:var(--muted, #6b7280); cursor:pointer; padding:5px 7px; border-radius:6px; }
  .ins-icon-btn:hover { background:#fee2e2; color:#dc2626; }
  .ins-icon-btn.print:hover { background:#f1f5f9; color:var(--accent, #16a34a); }
  .ins-preview { background:#f8fafc; border:1px dashed var(--border, #d1d5db); border-radius:10px; padding:12px 14px; }
  `;
  const styleEl = document.createElement('style');
  styleEl.id = 'ins-installments-css';
  styleEl.textContent = css;
  document.head.appendChild(styleEl);

  // ── Shared window pieces ──────────────────────────────────────────────────
  function toast(msg, type = '') {
    document.querySelector('.ins-toast')?.remove();
    const el = document.createElement('div');
    el.className = `ins-toast ${type}`;
    el.textContent = msg;
    document.body.appendChild(el);
    setTimeout(() => el.remove(), 3600);
  }

  function showErr(node, msg) {
    if (!node) return;
    node.textContent = msg || '';
    node.style.display = msg ? 'block' : 'none';
    if (msg) node.scrollIntoView({ block: 'nearest' });
  }

  /**
   * One window. Esc and the backdrop call onDismiss (unless busy() says no).
   * Esc is caught on window in the capture phase so the page underneath (POS,
   * Sales) does not also close. Only the top-most window answers.
   */
  function overlay({ icon, title, sub = '', size = '', onDismiss, busy = () => false }) {
    const el = document.createElement('div');
    el.className = 'ins-overlay';
    el.setAttribute('role', 'dialog');
    el.setAttribute('aria-modal', 'true');
    el.innerHTML = `<div class="ins-shell ${size}"></div>`;
    document.body.appendChild(el);
    const shell = el.firstElementChild;
    const returnFocusTo = document.activeElement;
    let closed = false;

    function onKey(e) {
      if (e.key !== 'Escape' || closed) return;
      if (document.querySelector('.zc-backdrop.open')) return;
      const all = document.querySelectorAll('.ins-overlay');
      if (all[all.length - 1] !== el) return;
      e.preventDefault();
      e.stopImmediatePropagation();
      if (!busy()) onDismiss();
    }
    window.addEventListener('keydown', onKey, true);
    el.addEventListener('mousedown', (e) => { if (e.target === el && !busy()) onDismiss(); });

    const win = {
      el,
      shell,
      q: (sel) => el.querySelector(sel),
      qa: (sel) => [...el.querySelectorAll(sel)],
      /** Replace the window's content. size: '', 'wide', 'mid', 'narrow'. */
      render({ icon: ic = icon, title: ti = title, sub: su = sub, body, foot = '', size: sz }) {
        if (sz !== undefined) shell.className = `ins-shell ${sz}`;
        shell.innerHTML = `
          <div class="ins-head">
            <span class="ins-head-icon"><i class="fa-solid ${ic}"></i></span>
            <div class="ins-head-text"><h3>${ti}</h3>${su ? `<small>${su}</small>` : ''}</div>
            <button class="ins-x" type="button" data-act="dismiss" aria-label="${esc(t('Close'))}"><i class="fa-solid fa-xmark"></i></button>
          </div>
          <div class="ins-body">${body}</div>
          ${foot ? `<div class="ins-foot">${foot}</div>` : ''}`;
        shell.querySelectorAll('[data-act="dismiss"]').forEach((b) => b.addEventListener('click', () => { if (!busy()) onDismiss(); }));
      },
      close() {
        if (closed) return;
        closed = true;
        window.removeEventListener('keydown', onKey, true);
        el.remove();
        if (returnFocusTo && returnFocusTo.focus && returnFocusTo.isConnected) returnFocusTo.focus();
      },
      get closed() { return closed; },
    };
    win.render({ body: `<div class="ins-hint" style="padding:30px;text-align:center"><i class="fa-solid fa-spinner fa-spin"></i> ${esc(t('Loading…'))}</div>` });
    return win;
  }

  const isOpen = () => !!document.querySelector('.ins-overlay');

  const STATUS = {
    active: ['Active', '#2563eb'], completed: ['Completed', '#16a34a'], cancelled: ['Cancelled', '#94a3b8'],
    paid: ['Paid', '#16a34a'], partial: ['Part paid', '#d97706'], due: ['Due', '#64748b'], overdue: ['Overdue', '#dc2626'],
  };
  const pill = (key) => { const [l, c] = STATUS[key] || [key, '#64748b']; return `<span class="ins-st" style="--c:${c}">${esc(t(l))}</span>`; };
  const planPill = (p) => (p.status === 'active' && p.is_overdue ? pill('overdue') : pill(p.status));
  const pct = (p) => (Number(p.total_payable) > 0 ? Math.min(100, Math.round(Number(p.amount_paid) / Number(p.total_payable) * 100)) : 0);

  // ── Thermal printing (HTML through the receipt printer; ReceiptPrinter in navbar.js) ──
  const meta = (l, v) => `<div class="rd-row"><span>${esc(l)}</span><span style="text-align:right">${esc(v)}</span></div>`;

  function rcptHead() {
    const s = settings || {};
    const RP = window.ReceiptPrinter;
    const logo = s.receipt_logo_url && RP
      ? `<div style="margin-bottom:${RP.logoGapFrom(s)}mm"><img src="${esc(s.receipt_logo_url)}" alt="" style="${RP.logoImgStyle(s.receipt_logo_size)};display:block;margin:0 auto"></div>` : '';
    return `<div class="rd-center">
      ${logo}
      ${s.show_business_name !== false && s.business_name ? `<div class="rd-business">${esc(s.business_name)}</div>` : ''}
      ${s.show_business_address && s.receipt_address_line ? `<div class="rd-meta">${esc(s.receipt_address_line)}</div>` : ''}
      ${s.receipt_header ? `<div class="rd-meta" style="font-style:italic">${esc(s.receipt_header)}</div>` : ''}
    </div>`;
  }

  async function printDoc(title, inner) {
    const RP = window.ReceiptPrinter;
    if (!RP || !window.electronAPI) { toast(t('Printing is not available here.'), 'error'); return false; }
    await loadSettings();
    const cfg = await window.electronAPI.getPrinterConfig().catch(() => null) || {};
    const html = `<!DOCTYPE html><html><head><meta charset="utf-8"><title>${esc(title)}</title><style>${RP.docStyles(cfg.paperWidth === 58 ? 58 : 80)}
      .ins-p-title { text-align:center; font-weight:bold; letter-spacing:.05em; }
      .ins-p-no { text-align:center; font-weight:bold; font-size:16px; margin:2px 0; }
      .ins-p-sign { margin-top:26px; display:flex; justify-content:space-between; gap:12px; font-size:10px; }
      .ins-p-sign span { flex:1; border-top:1px dotted #000; padding-top:3px; text-align:center; }
    </style></head><body>${inner}</body></html>`;
    const res = await RP.print({ html, cfg });
    if (!res.ok && !res.cancelled && res.message) toast(res.message, 'error');
    return res.ok;
  }

  // ══ Product form: Installment tab ══════════════════════════════════════════
  // Same layout as the main desktop app: setup steps on the left, live preview
  // of each plan with its payment schedule on the right.
  const QUICK_PLANS = { daily: [30, 60, 90], weekly: [4, 8, 12, 24], monthly: [3, 6, 12, 18, 24], yearly: [1, 2, 3, 5] };
  const DOWN_PRESETS = [10, 20, 25, 30, 50];
  const INTEREST_PRESETS = [1, 2.5, 5, 10];
  const FIELD_TYPES = [
    ['text', 'Text'], ['textarea', 'Long text'], ['select', 'Dropdown'], ['radio', 'Choice buttons'],
    ['number', 'Number'], ['amount', 'Amount'], ['date', 'Date'], ['yesno', 'Yes / No'],
    ['phone', 'Phone'], ['email', 'Email'], ['nic', 'NIC number'], ['file', 'File upload'],
  ];
  const CHOICE_TYPES = ['select', 'radio'];
  const MAX_FIELDS = 30;
  const FIELD_SUGGESTIONS = [
    ['text', 'Full name', true], ['nic', 'NIC number', true], ['phone', 'Mobile number', true],
    ['textarea', 'Address', true], ['file', 'NIC copy', false],
  ];

  const pfCss = `
  .ipf { display:grid; grid-template-columns:repeat(auto-fit, minmax(340px, 1fr)); gap:28px; align-items:start; }
  .ipf-setup { display:flex; flex-direction:column; gap:12px; min-width:0; }
  .ipf-intro { display:flex; gap:10px; align-items:flex-start; padding:10px 12px; border-radius:8px; background:color-mix(in srgb, var(--accent, #16a34a) 6%, #fff); color:var(--muted, #6b7280); font-size:12px; line-height:1.5; }
  .ipf-intro i { color:var(--accent, #16a34a); margin-top:2px; }
  .ipf-box { border:1px solid var(--border, #e6e8ee); border-radius:10px; background:var(--card, #fff); padding:14px 16px; transition:border-color .15s; }
  .ipf-box.on { border-color:color-mix(in srgb, var(--accent, #16a34a) 40%, var(--border, #e6e8ee)); }
  .ipf-box-hd { display:flex; align-items:center; gap:12px; margin:0; }
  .ipf-box-hd.sw { cursor:pointer; user-select:none; }
  .ipf-step { width:24px; height:24px; border-radius:50%; flex-shrink:0; display:inline-flex; align-items:center; justify-content:center; font-size:12px; font-weight:700; background:color-mix(in srgb, var(--accent, #16a34a) 12%, #fff); color:var(--accent, #16a34a); }
  .ipf-tt { flex:1; min-width:0; display:flex; flex-direction:column; }
  .ipf-tt b { font-size:13.5px; font-weight:600; color:var(--text, #1c2130); }
  .ipf-tt small { font-size:11.5px; color:var(--muted, #6b7280); margin-top:2px; }
  .ipf-box-body { margin-top:14px; padding-top:14px; border-top:1px solid var(--border, #e6e8ee); }
  .ipf-off-note { margin:10px 0 0 36px; font-size:12px; color:var(--muted, #6b7280); line-height:1.45; }
  .ipf-sw-chk { display:none; }
  .ipf-sw { width:38px; height:22px; border-radius:999px; background:var(--border, #d1d5db); position:relative; flex-shrink:0; transition:background .15s; }
  .ipf-sw::after { content:''; position:absolute; top:3px; left:3px; width:16px; height:16px; border-radius:50%; background:#fff; box-shadow:0 1px 2px rgba(0,0,0,.2); transition:transform .15s; }
  .ipf-sw-chk:checked + .ipf-sw { background:var(--accent, #16a34a); }
  .ipf-sw-chk:checked + .ipf-sw::after { transform:translateX(16px); }
  .ipf-lbl { font-size:11.5px; font-weight:500; color:var(--muted, #6b7280); margin-bottom:6px; }
  .ipf-hint { font-size:12px; color:var(--muted, #6b7280); margin-top:9px; line-height:1.45; }
  .ipf-hint b { color:var(--text, #1c2130); }
  .ipf-hint.err { color:var(--danger, #dc2626); font-weight:600; }
  .ipf-seg { display:inline-flex; border-radius:8px; padding:2px; background:var(--bg, #f3f4f6); border:1px solid var(--border, #e6e8ee); }
  .ipf-seg.full { display:flex; }
  .ipf-seg.full button { flex:1; }
  .ipf-seg button { border:none; background:transparent; color:var(--muted, #6b7280); font-size:12.5px; font-weight:500; padding:6px 10px; border-radius:6px; cursor:pointer; white-space:nowrap; }
  .ipf-seg button:hover { color:var(--text, #1c2130); }
  .ipf-seg button.on { background:var(--card, #fff); color:var(--text, #1c2130); font-weight:600; box-shadow:0 1px 2px rgba(0,0,0,.08), 0 0 0 1px var(--border, #e6e8ee); }
  .ipf-seg button i { margin-right:4px; font-size:11px; opacity:.8; }
  .ipf-amt { display:flex; align-items:stretch; border:1px solid var(--border, #d1d5db); border-radius:8px; overflow:hidden; background:var(--card, #fff); max-width:240px; transition:border-color .15s; }
  .ipf-amt:focus-within { border-color:var(--accent, #16a34a); }
  .ipf-amt.err, .ipf-amt.err:focus-within { border-color:var(--danger, #dc2626); }
  .ipf-amt input { flex:1; min-width:0; border:none; outline:none; background:transparent; color:var(--text, #1c2130); padding:7px 10px; font-size:14px; font-weight:600; font-family:inherit; }
  .ipf-amt input::-webkit-outer-spin-button, .ipf-amt input::-webkit-inner-spin-button { -webkit-appearance:none; margin:0; }
  .ipf-amt.sm { max-width:140px; }
  .ipf-amt.sm input { font-size:12.5px; font-weight:500; padding:6px 10px; }
  .ipf-amt-unit { display:flex; align-items:center; padding:0 10px; font-size:12px; color:var(--muted, #6b7280); }
  .ipf-unit { display:flex; align-items:center; gap:2px; padding:3px; }
  .ipf-unit button { border:none; background:transparent; color:var(--muted, #6b7280); font-size:12px; font-weight:600; padding:4px 8px; border-radius:5px; cursor:pointer; min-width:34px; }
  .ipf-unit button:hover { color:var(--text, #1c2130); }
  .ipf-unit button.on { background:color-mix(in srgb, var(--accent, #16a34a) 12%, #fff); color:var(--accent, #16a34a); }
  .ipf-presets { display:flex; flex-wrap:wrap; gap:4px; margin-top:8px; }
  .ipf-presets:empty { display:none; }
  .ipf-presets button, .ipf-plans button { border:1px solid var(--border, #d1d5db); background:transparent; color:var(--muted, #6b7280); border-radius:6px; padding:4px 10px; font-size:12px; font-weight:500; cursor:pointer; }
  .ipf-presets button:hover, .ipf-plans button:hover { color:var(--text, #1c2130); border-color:#9ca3af; }
  .ipf-presets button.on, .ipf-plans button.on { border-color:var(--accent, #16a34a); background:color-mix(in srgb, var(--accent, #16a34a) 8%, #fff); color:var(--accent, #16a34a); font-weight:600; }
  .ipf-plans { display:flex; flex-wrap:wrap; gap:6px; margin-bottom:10px; }
  .ipf-plan-add { display:flex; align-items:center; gap:6px; }
  .ipf-add { border:none; background:transparent; color:var(--accent, #16a34a); border-radius:6px; padding:6px 8px; font-size:12px; font-weight:600; cursor:pointer; }
  .ipf-add:hover { background:color-mix(in srgb, var(--accent, #16a34a) 8%, #fff); }
  .ipf-select { width:100%; height:38px; padding:0 10px; border:1px solid var(--border, #d1d5db); border-radius:8px; background:var(--card, #fff); color:var(--text, #1c2130); font-size:13px; font-family:inherit; }
  .ipf-select:focus { outline:none; border-color:var(--accent, #16a34a); }
  .ipf-link { border:none; background:transparent; color:var(--accent, #16a34a); font-size:12px; font-weight:500; padding:0; cursor:pointer; margin-top:6px; }
  .ipf-link:hover { text-decoration:underline; }
  .ipf-form-empty { display:flex; flex-direction:column; align-items:flex-start; gap:8px; padding:12px; border:1px dashed var(--border, #d1d5db); border-radius:8px; font-size:12px; color:var(--muted, #6b7280); line-height:1.45; }
  .ipf-fields { display:flex; flex-direction:column; gap:6px; margin-bottom:6px; }
  .ipf-field { display:grid; grid-template-columns:120px 1fr auto 26px; gap:6px; align-items:center; }
  .ipf-field select, .ipf-field input[type=text] { width:100%; min-width:0; box-sizing:border-box; border:1px solid var(--border, #d1d5db); border-radius:6px; background:var(--card, #fff); color:var(--text, #1c2130); font-size:12.5px; padding:6px 8px; outline:none; font-family:inherit; }
  .ipf-field select:focus, .ipf-field input[type=text]:focus { border-color:var(--accent, #16a34a); }
  .ipf-field .ipf-opts { grid-column:2 / 4; }
  .ipf-req { display:inline-flex; align-items:center; gap:4px; font-size:11.5px; color:var(--muted, #6b7280); cursor:pointer; user-select:none; white-space:nowrap; }
  .ipf-req input { margin:0; accent-color:var(--accent, #16a34a); }
  .ipf-rm { width:26px; height:26px; border:none; border-radius:6px; background:transparent; color:var(--muted, #6b7280); cursor:pointer; }
  .ipf-rm:hover { background:#fee2e2; color:var(--danger, #dc2626); }
  .ipf-fields-empty { font-size:12px; color:var(--muted, #6b7280); padding:10px 12px; border:1px dashed var(--border, #d1d5db); border-radius:8px; line-height:1.5; }
  .ipf-fields-empty div { display:flex; flex-wrap:wrap; gap:4px; margin-top:8px; }
  .ipf-fields-empty button { border:1px solid var(--border, #d1d5db); background:transparent; color:var(--muted, #6b7280); border-radius:6px; padding:3px 9px; font-size:11.5px; cursor:pointer; }
  .ipf-fields-empty button:hover { color:var(--accent, #16a34a); border-color:var(--accent, #16a34a); }
  /* Right: live preview */
  .ipf-preview { position:sticky; top:0; border:1px solid var(--border, #e6e8ee); border-radius:10px; background:var(--card, #fff); overflow:hidden; min-width:0; }
  .ipf-pv-hd { display:flex; align-items:center; justify-content:space-between; gap:10px; padding:12px 18px 0; font-size:12px; font-weight:500; color:var(--muted, #6b7280); }
  .ipf-pv-tabs { display:flex; gap:18px; padding:0 18px; border-bottom:1px solid var(--border, #e6e8ee); overflow-x:auto; margin-top:8px; }
  .ipf-pv-tabs:empty { display:none; }
  .ipf-pv-tab { flex:0 0 auto; border:none; border-bottom:2px solid transparent; background:transparent; padding:8px 0; margin-bottom:-1px; cursor:pointer; text-align:left; color:var(--muted, #6b7280); font:inherit; }
  .ipf-pv-tab:hover { color:var(--text, #1c2130); }
  .ipf-pv-tab.on { border-bottom-color:var(--accent, #16a34a); color:var(--text, #1c2130); }
  .ipf-pv-tab span { display:block; font-size:12px; font-weight:600; }
  .ipf-pv-tab b { display:block; font-size:11.5px; font-weight:500; margin-top:1px; opacity:.8; font-variant-numeric:tabular-nums; }
  .ipf-hero { padding:18px 18px 4px; }
  .ipf-hero-top { font-size:12px; color:var(--muted, #6b7280); }
  .ipf-hero-amt { font-size:26px; font-weight:700; color:var(--text, #1c2130); margin:2px 0; letter-spacing:-.01em; font-variant-numeric:tabular-nums; }
  .ipf-hero-amt small { font-size:13px; font-weight:500; color:var(--muted, #6b7280); }
  .ipf-hero-sub { font-size:12px; color:var(--muted, #6b7280); }
  .ipf-break { margin:10px 18px 0; font-size:12.5px; }
  .ipf-break div { display:flex; justify-content:space-between; gap:10px; padding:4px 0; font-variant-numeric:tabular-nums; }
  .ipf-break div span { color:var(--muted, #6b7280); }
  .ipf-break div b { font-weight:500; color:var(--text, #1c2130); }
  .ipf-break .total { border-top:1px solid var(--border, #e6e8ee); margin-top:6px; padding-top:9px; font-size:13.5px; }
  .ipf-break .total span { color:var(--text, #1c2130); font-weight:600; }
  .ipf-break .total b { font-weight:700; }
  .ipf-sched-hd { display:flex; align-items:center; justify-content:space-between; margin:18px 18px 4px; font-size:12px; font-weight:600; color:var(--text, #1c2130); }
  .ipf-sched-hd span + span { font-weight:400; color:var(--muted, #6b7280); }
  .ipf-table-wrap { margin:0 18px 16px; overflow:auto; max-height:280px; }
  .ipf-table { width:100%; border-collapse:collapse; font-size:12.5px; }
  .ipf-table th { position:sticky; top:0; background:var(--card, #fff); text-align:right; font-size:11px; font-weight:500; color:var(--muted, #6b7280); padding:7px 8px; z-index:1; white-space:nowrap; border-bottom:1px solid var(--border, #e6e8ee); }
  .ipf-table th:first-child, .ipf-table td:first-child { text-align:left; padding-left:0; }
  .ipf-table th:last-child, .ipf-table td:last-child { padding-right:0; }
  .ipf-table td { padding:6px 8px; border-bottom:1px solid #f1f5f9; text-align:right; color:var(--text, #1c2130); font-variant-numeric:tabular-nums; white-space:nowrap; }
  .ipf-table td.pay { font-weight:600; }
  .ipf-table tr.down td { color:var(--muted, #6b7280); }
  .ipf-table tr.last td:last-child { color:var(--success, #16a34a); }
  .ipf-table tfoot td { position:sticky; bottom:0; background:var(--card, #fff); font-weight:600; border-bottom:none; border-top:1px solid var(--border, #e6e8ee); }
  .ipf-empty { margin:18px; padding:28px 16px; text-align:center; color:var(--muted, #6b7280); font-size:12.5px; line-height:1.5; }
  .ipf-empty i { display:block; font-size:18px; margin-bottom:8px; opacity:.5; }
  `;
  const pfStyle = document.createElement('style');
  pfStyle.id = 'ins-product-form-css';
  pfStyle.textContent = pfCss;
  document.head.appendChild(pfStyle);

  const F = { on: false, s: null, forms: null, wired: false, selected: null, downSwap: null };

  function freshSettings() {
    return {
      down_payment_enabled: false, down_payment_type: 'percentage', down_payment_value: '',
      interest_enabled: false, interest_type: 'percentage', interest_value: '', interest_basis: 'plan',
      frequency: 'monthly', plans: [6, 12],
      customer_details: { enabled: false, source: 'form', form_id: null, fields: [] },
    };
  }

  const $id = (id) => document.getElementById(id);
  const tabBtn = () => document.querySelector('#product-tabs .modal-tab[data-tab="installment"]');
  const pane = () => document.querySelector('#product-modal .tab-pane[data-pane="installment"]');
  const num2 = (n) => (Number(n) || 0).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
  const trimNum = (v) => String(parseFloat(Number(v).toFixed(4)));
  const curCode = () => ((settings || {}).currency || 'LKR').toUpperCase();
  const ucFirst = (s) => s.charAt(0).toUpperCase() + s.slice(1);

  function syncTabVisible() {
    const show = F.on && enabled();
    const btn = tabBtn();
    const p = pane();
    if (btn) btn.style.display = show ? '' : 'none';
    if (p) p.style.display = show ? '' : 'none';
    const card = $id('prod-f-installment')?.closest('.prod-adv-card');
    if (card) card.style.display = enabled() || F.on ? '' : 'none';
    // Leaving the tab while it is open: go back to Advanced
    if (!show && btn?.classList.contains('active')) document.querySelector('#product-tabs .modal-tab[data-tab="advanced"]')?.click();
  }

  function formPrice() {
    const v = window.Variants && Variants.formActive() ? Variants.formMinPrice() : parseFloat($id('prod-f-price')?.value);
    return Number.isFinite(v) && v > 0 ? v : 0;
  }

  function settingsForMath() {
    const s = F.s;
    return {
      ...s,
      down_payment_value: Number(s.down_payment_value) || 0,
      interest_value: Number(s.interest_value) || 0,
    };
  }

  /** Why the down payment can not be used as entered, or ''. */
  function downProblem(price, s) {
    if (!s.down_payment_enabled || !(s.down_payment_value > 0)) return '';
    if (s.down_payment_type === 'percentage' && s.down_payment_value >= 100) {
      return t('A percentage must be less than 100. To enter an amount like {v}, switch to {cur}.', { v: trimNum(s.down_payment_value), cur: curCode() });
    }
    if (s.down_payment_type === 'flat' && price > 0 && s.down_payment_value >= price) {
      return t('The down payment must be less than the selling price ({price}).', { price: money(price) });
    }
    return '';
  }

  async function loadForms() {
    if (F.forms) return F.forms;
    const res = await API.customForms().catch(() => null);
    F.forms = res?.status === 200 ? (res.body?.data?.forms || []).filter((f) => f.is_active !== false) : [];
    return F.forms;
  }

  const seg = (key, items, current, full = true) => `
    <div class="ipf-seg${full ? ' full' : ''}" data-seg="${key}">
      ${items.map(([v, l, icon]) => `<button type="button" data-val="${v}" class="${current === v ? 'on' : ''}">${icon ? `<i class="fa-solid ${icon}"></i>` : ''}${esc(l)}</button>`).join('')}
    </div>`;

  const presets = (key, list, s) => (s[`${key}_type`] === 'percentage'
    ? list.map((p) => `<button type="button" data-preset="${key}" data-v="${p}" class="${Number(s[`${key}_value`]) === p ? 'on' : ''}">${p}%</button>`).join('')
    : '');

  function switchHead(n, f, on, title, sub) {
    return `
      <label class="ipf-box-hd sw">
        <span class="ipf-step">${n}</span>
        <span class="ipf-tt"><b>${esc(title)}</b><small>${esc(sub)}</small></span>
        <input type="checkbox" class="ipf-sw-chk" data-f="${f}"${on ? ' checked' : ''}>
        <span class="ipf-sw"></span>
      </label>`;
  }

  function amountBox(key, s) {
    return `
      <div class="ipf-amt">
        <input type="number" data-f="${key}_value" min="0" step="0.01" value="${esc(s[`${key}_value`])}" placeholder="0">
        <div class="ipf-unit" data-seg="${key}_type">
          <button type="button" data-val="percentage" class="${s[`${key}_type`] === 'percentage' ? 'on' : ''}">%</button>
          <button type="button" data-val="flat" class="${s[`${key}_type`] === 'flat' ? 'on' : ''}">${esc(curCode())}</button>
        </div>
      </div>`;
  }

  function detailsHtml() {
    const cd = F.s.customer_details;
    if (cd.source === 'form') {
      if (F.forms === null) return `<div class="ipf-form-empty"><span><i class="fa-solid fa-spinner fa-spin"></i> ${esc(t('Loading your forms...'))}</span></div>`;
      const forms = F.forms;
      if (!forms.length) {
        return `<div class="ipf-form-empty">${esc(t('You have no saved forms yet. Make one in Custom Forms (start from the installment application template), or use "My own fields".'))}
          <button type="button" class="ins-btn sm primary" data-act="manage-forms"><i class="fa-solid fa-plus"></i> ${esc(t('Make a form'))}</button></div>`;
      }
      const sorted = [...forms].sort((a, b) => (b.purpose === 'installment') - (a.purpose === 'installment') || !!b.is_default - !!a.is_default || String(a.name).localeCompare(String(b.name)));
      const lost = cd.form_id && !forms.some((f) => Number(f.id) === Number(cd.form_id));
      return `
        <select class="ipf-select" data-f="cd_form">
          <option value="">${esc(t('Choose a form...'))}</option>
          ${sorted.map((f) => `<option value="${f.id}"${Number(cd.form_id) === Number(f.id) ? ' selected' : ''}>${esc(f.name)}${f.is_default ? ` (${esc(t('Default'))})` : ''}${f.purpose && f.purpose !== 'installment' ? ` - ${esc(t(f.purpose_label || ucFirst(f.purpose)))}` : ''}</option>`).join('')}
        </select>
        ${lost ? `<div class="ipf-hint err">${esc(t('The form chosen before was deleted. Pick another one.'))}</div>` : ''}
        <button type="button" class="ipf-link" data-act="manage-forms"><i class="fa-solid fa-pen"></i> ${esc(t('Edit forms in Custom Forms'))}</button>`;
    }
    const fs = cd.fields;
    const list = fs.length
      ? `<div class="ipf-fields">${fs.map((f, i) => `
          <div class="ipf-field" data-field="${i}">
            <select data-ff="type">${FIELD_TYPES.map(([v, l]) => `<option value="${v}"${v === f.type ? ' selected' : ''}>${esc(t(l))}</option>`).join('')}</select>
            <input type="text" data-ff="label" maxlength="120" placeholder="${esc(t('Label, e.g. Full name'))}" value="${esc(f.label)}">
            <label class="ipf-req"><input type="checkbox" data-ff="required"${f.required ? ' checked' : ''}> ${esc(t('Required'))}</label>
            <button type="button" class="ipf-rm" data-field-rm="${i}" title="${esc(t('Remove'))}"><i class="fa-solid fa-xmark"></i></button>
            ${CHOICE_TYPES.includes(f.type) ? `<input type="text" class="ipf-opts" data-ff="options" placeholder="${esc(t('Choices, separated by commas, e.g. Married, Single'))}" value="${esc((f.options || []).join(', '))}">` : ''}
          </div>`).join('')}</div>`
      : `<div class="ipf-fields-empty">${esc(t('No fields yet. Add text, dropdown, date or file upload fields, or start with:'))}
          <div>${FIELD_SUGGESTIONS.map(([, l], i) => `<button type="button" data-sug="${i}"><i class="fa-solid fa-plus"></i> ${esc(t(l))}</button>`).join('')}</div></div>`;
    return `${list}${fs.length < MAX_FIELDS ? `<button type="button" class="ipf-add" data-act="field-add"><i class="fa-solid fa-plus"></i> ${esc(t('Add field'))}</button>` : ''}`;
  }

  function renderPane() {
    const p = pane();
    if (!p || !F.s) return;
    const s = F.s;
    const u = unit(s.frequency);
    const cd = s.customer_details;
    const allPlans = [...new Set([...(QUICK_PLANS[s.frequency] || []), ...s.plans])].sort((a, b) => a - b);

    p.innerHTML = `
      <div class="ipf">
        <div class="ipf-setup">
          <div class="ipf-intro"><i class="fa-solid fa-circle-info"></i><span>${esc(t('Set how this product can be sold on installments. At the POS the cashier picks one of the plans below, and the customer pays the down payment (if any) at the sale, then the rest in equal payments. The preview on the right shows exactly what the customer pays.'))}</span></div>

          <div class="ipf-box on">
            <div class="ipf-box-hd">
              <span class="ipf-step">1</span>
              <span class="ipf-tt"><b>${esc(t('Installment plans'))}</b><small>${esc(t('How often the customer pays, and for how long'))}</small></span>
            </div>
            <div class="ipf-box-body">
              <div class="ipf-lbl">${esc(t('Customer pays'))}</div>
              ${seg('frequency', Object.entries(UNITS).map(([k, v]) => [k, t(v.every)]), s.frequency)}
              <div class="ipf-lbl" style="margin-top:14px">${esc(t('Plan length'))}</div>
              <div class="ipf-plans">${allPlans.map((n) => `<button type="button" data-n="${n}" class="${s.plans.includes(n) ? 'on' : ''}">${esc(planLabel(n, s.frequency))}</button>`).join('')}</div>
              <div class="ipf-plan-add">
                <div class="ipf-amt sm">
                  <input type="number" data-f="plan-new" min="1" max="600" step="1" placeholder="${esc(t('Other'))}">
                  <span class="ipf-amt-unit">${esc(t(u.plural))}</span>
                </div>
                <button type="button" class="ipf-add" data-act="plan-add"><i class="fa-solid fa-plus"></i> ${esc(t('Add'))}</button>
              </div>
              <div class="ipf-hint">${esc(t('Pick one or more lengths. Each one becomes an option the cashier can choose when selling. Click a selected length again to remove it.'))}</div>
            </div>
          </div>

          <div class="ipf-box${s.down_payment_enabled ? ' on' : ''}">
            ${switchHead(2, 'down_payment_enabled', s.down_payment_enabled, t('Down payment'), t('Money the customer pays at the time of sale'))}
            ${s.down_payment_enabled ? `
            <div class="ipf-box-body">
              <div class="ipf-lbl">${esc(t('Enter a % of the selling price, or a fixed amount'))}</div>
              ${amountBox('down_payment', s)}
              <div class="ipf-presets" data-presets="down_payment">${presets('down_payment', DOWN_PRESETS, s)}</div>
              <div class="ipf-hint" id="ipf-down-hint"></div>
            </div>` : `<div class="ipf-off-note">${esc(t('Off - the customer pays nothing at the sale. The full selling price is split into installments.'))}</div>`}
          </div>

          <div class="ipf-box${s.interest_enabled ? ' on' : ''}">
            ${switchHead(3, 'interest_enabled', s.interest_enabled, t('Interest'), t('Extra charged for paying over time'))}
            ${s.interest_enabled ? `
            <div class="ipf-box-body">
              <div class="ipf-lbl">${esc(t('Enter a % of the amount paid in installments, or a fixed amount'))}</div>
              ${amountBox('interest', s)}
              <div class="ipf-presets" data-presets="interest">${presets('interest', INTEREST_PRESETS, s)}</div>
              <div class="ipf-lbl" style="margin-top:14px">${esc(t('Charge it'))}</div>
              ${seg('interest_basis', [['plan', t('Once for the plan')], ['installment', t('On every payment')]], s.interest_basis)}
              <div class="ipf-hint" id="ipf-interest-hint"></div>
            </div>` : `<div class="ipf-off-note">${esc(t('Off - no extra charge. The customer pays only the selling price in total.'))}</div>`}
          </div>

          <div class="ipf-box${cd.enabled ? ' on' : ''}">
            ${switchHead(4, 'cd_enabled', cd.enabled, t('Customer details'), t('What the cashier asks the customer when selling this plan'))}
            ${cd.enabled ? `
            <div class="ipf-box-body">
              <div class="ipf-lbl">${esc(t('Ask for'))}</div>
              ${seg('cd_source', [['form', t('A saved form'), 'fa-file-lines'], ['fields', t('My own fields'), 'fa-list-check']], cd.source)}
              <div style="margin-top:12px">${detailsHtml()}</div>
              <div class="ipf-hint">${esc(cd.source === 'form'
                ? t('The cashier fills in this form when selling the plan. Changes to the form in Custom Forms apply here too.')
                : t('These fields are asked only for this product. Use a saved form to share the same questions across products.'))}</div>
            </div>` : `<div class="ipf-off-note">${esc(t('Off - the cashier only picks the customer. No extra details are asked.'))}</div>`}
          </div>
        </div>

        <div class="ipf-preview">
          <div class="ipf-pv-hd"><span>${esc(t('Live preview'))}</span><span id="ipf-price-note"></span></div>
          <div class="ipf-pv-tabs" id="ipf-pv-tabs"></div>
          <div id="ipf-pv-body"></div>
        </div>
      </div>`;
    refreshLive();
  }

  /** Hints, preset highlights and the preview: everything that follows typed values. */
  function refreshLive() {
    if (!F.s) return;
    const s = settingsForMath();
    const price = formPrice();

    const downHint = $id('ipf-down-hint');
    if (downHint) {
      const problem = downProblem(price, s);
      downHint.classList.toggle('err', !!problem);
      pane()?.querySelector('[data-f="down_payment_value"]')?.closest('.ipf-amt')?.classList.toggle('err', !!problem);
      if (problem) downHint.textContent = problem;
      else {
        const down = buildSchedule(price || 0, s, 1).down_payment;
        downHint.innerHTML = price > 0 && down > 0
          ? esc(t('Customer pays {down} at the sale. {rest} goes into installments.', { down: '\u0001', rest: '\u0002' }))
            .replace('\u0001', `<b>${esc(money(down))}</b>`).replace('\u0002', `<b>${esc(money(r2(price - down)))}</b>`)
          : esc(s.down_payment_type === 'flat' ? t('Enter the amount paid at the sale.') : t('Enter the share of the selling price paid at the sale.'));
      }
    }

    const intHint = $id('ipf-interest-hint');
    if (intHint) {
      const of = s.down_payment_enabled ? t('the amount left after the down payment') : t('the selling price');
      const every = t(`every ${s.frequency === 'daily' ? 'daily' : `${unit(s.frequency).per}ly`} payment`);
      intHint.textContent = s.interest_type === 'flat'
        ? (s.interest_basis === 'installment' ? t('This amount is added to {every}.', { every }) : t('This amount is added once and spread over the payments.'))
        : (s.interest_basis === 'installment' ? t('This % of {of} is added to {every}.', { of, every }) : t('This % of {of} is added once and spread over the payments.', { of }));
    }

    pane()?.querySelectorAll('[data-preset]').forEach((b) => b.classList.toggle('on', Number(F.s[`${b.dataset.preset}_value`]) === Number(b.dataset.v)));
    renderPreview();
  }

  function renderPreview() {
    const tabs = $id('ipf-pv-tabs');
    const body = $id('ipf-pv-body');
    if (!tabs || !body || !F.s) return;
    const price = formPrice();
    const s = settingsForMath();
    const u = unit(s.frequency);
    const note = $id('ipf-price-note');
    if (note) note.textContent = price > 0 ? t('Selling price {price}', { price: money(price) }) : '';

    const empty = (icon, msg) => { tabs.innerHTML = ''; body.innerHTML = `<div class="ipf-empty"><i class="fa-solid ${icon}"></i>${esc(msg)}</div>`; };
    if (!(price > 0)) return empty('fa-tag', t('Enter a selling price in Pricing & Stock to see what the customer pays.'));
    if (!s.plans.length) return empty('fa-calendar-plus', t('Pick a plan length on the left, for example 6 or 12 months.'));
    if (downProblem(price, s)) return empty('fa-triangle-exclamation', t('Fix the down payment on the left to see what the customer pays.'));
    if (!s.plans.includes(F.selected)) F.selected = s.plans[0];

    tabs.innerHTML = s.plans.map((n) => {
      const sc = buildSchedule(price, s, n);
      return `<button type="button" class="ipf-pv-tab${n === F.selected ? ' on' : ''}" data-pv-plan="${n}">
        <span>${esc(planLabel(n, s.frequency))}</span><b>${esc(num2(sc.per_installment))}<small style="font-weight:500;font-size:11px"> /${esc(t(u.per))}</small></b>
      </button>`;
    }).join('');

    const sc = buildSchedule(price, s, F.selected);
    const rate = s.interest_type === 'flat' ? money(s.interest_value) : `${trimNum(s.interest_value)}%`;
    const interestLabel = s.interest_enabled
      ? `${t('Interest')} (${rate}${s.interest_basis === 'installment' ? ` ${t('per {unit}', { unit: t(u.per) })}` : ''})`
      : t('Interest');
    const downRow = sc.down_payment > 0 ? `<tr class="down">
        <td>${esc(t('At sale (down payment)'))}</td><td>${esc(num2(sc.down_payment))}</td><td>-</td><td class="pay">${esc(num2(sc.down_payment))}</td><td>${esc(num2(r2(sc.total_payable - sc.down_payment)))}</td>
      </tr>` : '';
    const rows = downRow + sc.rows.map((r, i) => `<tr class="${i === sc.rows.length - 1 ? 'last' : ''}">
        <td>${esc(t(ucFirst(u.per)))} ${r.no}</td>
        <td>${esc(num2(r.principal))}</td>
        <td>${esc(num2(r.interest))}</td>
        <td class="pay">${esc(num2(r.amount))}</td>
        <td>${r.balance > 0 ? esc(num2(r.balance)) : `<i class="fa-solid fa-circle-check"></i> ${esc(t('Paid'))}`}</td>
      </tr>`).join('');

    body.innerHTML = `
      <div class="ipf-hero">
        <div class="ipf-hero-top">${esc(sc.down_payment > 0 ? t('{down} now, then', { down: money(sc.down_payment) }) : t('Customer pays'))}</div>
        <div class="ipf-hero-amt">${esc(money(sc.per_installment))} <small>/ ${esc(t(u.per))}</small></div>
        <div class="ipf-hero-sub">${esc(t('for {plan} - total {total}', { plan: planLabel(sc.installments, s.frequency), total: money(sc.total_payable) }))}</div>
      </div>
      <div class="ipf-break">
        <div><span>${esc(t('Selling price'))}</span><b>${esc(num2(sc.price))}</b></div>
        ${sc.down_payment > 0 ? `<div><span>${esc(t('Down payment (at sale)'))}</span><b>- ${esc(num2(sc.down_payment))}</b></div>
        <div><span>${esc(t('Paid in installments'))}</span><b>${esc(num2(sc.financed))}</b></div>` : ''}
        <div><span>${esc(interestLabel)}</span><b>${sc.total_interest > 0 ? `+ ${esc(num2(sc.total_interest))}` : esc(t('None'))}</b></div>
        <div class="total"><span>${esc(t('Customer pays in total'))}</span><b>${esc(money(sc.total_payable))}</b></div>
      </div>
      <div class="ipf-sched-hd"><span>${esc(t('Payment schedule'))}</span><span>${esc(t(sc.down_payment > 0 ? '{n} payments + down payment' : '{n} payments', { n: sc.installments }))}</span></div>
      <div class="ipf-table-wrap">
        <table class="ipf-table">
          <thead><tr><th>${esc(t('Due'))}</th><th>${esc(t('Installment'))}</th><th>${esc(t('Interest'))}</th><th>${esc(t('Payment'))}</th><th>${esc(t('Balance'))}</th></tr></thead>
          <tbody>${rows}</tbody>
          <tfoot><tr><td>${esc(t('Total'))}</td><td>${esc(num2(sc.price))}</td><td>${esc(num2(sc.total_interest))}</td><td>${esc(num2(sc.total_payable))}</td><td></td></tr></tfoot>
        </table>
      </div>`;
  }

  function addPlan(n) {
    n = Math.round(Number(n));
    if (!(n >= 1 && n <= 600)) { toast(t('Enter a number of installments from 1 to 600.'), 'error'); return false; }
    if (F.s.plans.includes(n)) { F.selected = n; renderPane(); return true; }
    if (F.s.plans.length >= 12) { toast(t('Up to 12 plans per product.'), 'error'); return false; }
    F.s.plans = [...F.s.plans, n].sort((a, b) => a - b);
    F.selected = n;
    renderPane();
    return true;
  }

  // Switching % <-> amount keeps the same down payment: 20% of 300,000 becomes 60,000 and back
  function switchDownType(v) {
    const s = F.s;
    if (v === s.down_payment_type) return;
    const val = parseFloat(s.down_payment_value);
    const price = formPrice();
    const swap = F.downSwap;
    if (swap && swap.to === s.down_payment_type && swap.from === v && String(s.down_payment_value) === swap.shown) {
      s.down_payment_value = swap.typed; // switched straight back: restore what was typed
      F.downSwap = null;
    } else if (val > 0 && price > 0) {
      let next = null;
      if (v === 'flat' && val < 100) next = trimNum(r2(price * val / 100));
      else if (v === 'percentage' && val < price) next = trimNum(val / price * 100);
      if (next !== null) {
        F.downSwap = { from: s.down_payment_type, to: v, typed: String(s.down_payment_value), shown: next };
        s.down_payment_value = next;
      }
    }
    s.down_payment_type = v;
  }

  function wirePane() {
    const p = pane();
    if (!p || F.wired) return;
    F.wired = true;
    const onField = (e) => {
      const el = e.target;
      const s = F.s;
      if (!s) return;
      const row = el.closest('[data-field]');
      if (row && el.dataset.ff) {
        const field = s.customer_details.fields[Number(row.dataset.field)];
        if (!field) return;
        const k = el.dataset.ff;
        if (k === 'required') field.required = el.checked;
        else if (k === 'options') field.options = el.value.split(',').map((x) => x.trim()).filter(Boolean);
        else if (k === 'type') {
          field.type = el.value;
          if (e.type === 'change') {
            renderPane();
            if (CHOICE_TYPES.includes(field.type)) p.querySelector(`[data-field="${row.dataset.field}"] [data-ff="options"]`)?.focus();
          }
        } else field[k] = el.value;
        return;
      }
      const f = el.dataset.f;
      if (!f || f === 'plan-new') return;
      if (f === 'down_payment_enabled' || f === 'interest_enabled') {
        s[f] = el.checked;
        renderPane();
        if (el.checked) p.querySelector(`[data-f="${f.replace('_enabled', '')}_value"]`)?.focus();
        return;
      }
      if (f === 'down_payment_value' || f === 'interest_value') { s[f] = el.value; refreshLive(); return; }
      if (f === 'cd_enabled') {
        s.customer_details.enabled = el.checked;
        renderPane();
        if (el.checked && s.customer_details.source === 'form') ensureForms();
        return;
      }
      if (f === 'cd_form') s.customer_details.form_id = Number(el.value) || null;
    };
    p.addEventListener('change', onField);
    p.addEventListener('input', (e) => { if (e.target.matches('input[type=number], input[data-ff="label"], input[data-ff="options"]')) onField(e); });
    p.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' && e.target.dataset.f === 'plan-new') {
        e.preventDefault();
        if (e.target.value && addPlan(e.target.value)) setTimeout(() => p.querySelector('[data-f="plan-new"]')?.focus(), 0);
      }
    });
    p.addEventListener('click', (e) => {
      const s = F.s;
      if (!s) return;
      const b = e.target.closest('button');
      if (!b) return;
      const segBox = b.closest('[data-seg]');
      if (segBox && b.dataset.val) {
        const key = segBox.dataset.seg;
        const v = b.dataset.val;
        if (key === 'frequency') s.frequency = v;
        else if (key === 'down_payment_type') switchDownType(v);
        else if (key === 'interest_type') s.interest_type = v;
        else if (key === 'interest_basis') s.interest_basis = v;
        else if (key === 'cd_source') { s.customer_details.source = v; if (v === 'form') ensureForms(); }
        renderPane();
        return;
      }
      if (b.dataset.n) {
        const n = Number(b.dataset.n);
        if (s.plans.includes(n)) { s.plans = s.plans.filter((x) => x !== n); renderPane(); } else addPlan(n);
        return;
      }
      if (b.dataset.act === 'plan-add') {
        const inp = p.querySelector('[data-f="plan-new"]');
        if (inp?.value) addPlan(inp.value);
        return;
      }
      if (b.dataset.preset) { s[`${b.dataset.preset}_value`] = b.dataset.v; renderPane(); return; }
      if (b.dataset.pvPlan) { F.selected = Number(b.dataset.pvPlan); renderPreview(); return; }
      if (b.dataset.act === 'manage-forms') { openFormManager(); return; }
      if (b.dataset.act === 'field-add' || b.dataset.sug) {
        if (s.customer_details.fields.length >= MAX_FIELDS) { toast(t('Up to {n} fields.', { n: MAX_FIELDS }), 'error'); return; }
        const [type, label, required] = b.dataset.sug ? FIELD_SUGGESTIONS[Number(b.dataset.sug)] : ['text', '', false];
        s.customer_details.fields.push({ key: '', type, label: label ? t(label) : '', required, options: [] });
        renderPane();
        if (!label) [...p.querySelectorAll('[data-ff="label"]')].pop()?.focus();
        return;
      }
      if (b.dataset.fieldRm) { s.customer_details.fields.splice(Number(b.dataset.fieldRm), 1); renderPane(); }
    });
    // The preview follows the selling price on the Pricing tab, and variant prices when the tab opens
    $id('prod-f-price')?.addEventListener('input', () => { if (F.on) refreshLive(); });
    tabBtn()?.addEventListener('click', () => { if (F.on) refreshLive(); });
  }

  // Account menu → Custom Forms window (navbar.js loads js/custom-forms.js).
  // When it closes after a change, the form list is loaded again so new or renamed forms show.
  function openFormManager() {
    if (!window.openCustomForms) return;
    window.openCustomForms({
      onClose: async ({ changed }) => {
        if (!changed || !F.s) return;
        F.forms = null;
        renderPane();
        await loadForms();
        const cd = F.s?.customer_details;
        // The picked form was deleted or switched off: fall back to the default installment form
        if (cd?.form_id && !F.forms.some((f) => Number(f.id) === Number(cd.form_id))) cd.form_id = null;
        if (cd && !cd.form_id) {
          const def = F.forms.find((f) => f.purpose === 'installment' && f.is_default) || F.forms.find((f) => f.purpose === 'installment');
          if (def) cd.form_id = def.id;
        }
        renderPane();
      },
    });
  }

  async function ensureForms() {
    if (F.forms) return;
    await loadForms();
    const cd = F.s?.customer_details;
    // No form picked yet: the business's default installment form
    if (cd && !cd.form_id) {
      const def = F.forms.find((f) => f.purpose === 'installment' && f.is_default) || F.forms.find((f) => f.purpose === 'installment');
      if (def) cd.form_id = def.id;
    }
    renderPane();
  }

  /** Product modal opened (product = the product being edited, or null). */
  async function onProductModalOpen(product) {
    await loadSettings();
    const chk = $id('prod-f-installment');
    if (!chk) return;
    wirePane();
    F.forms = null;
    F.on = !!product?.is_installment;
    chk.checked = F.on;
    const raw = product?.is_installment ? (product.installment_settings || {}) : null;
    if (raw) {
      const s = readSettings(raw);
      F.s = {
        ...s,
        down_payment_value: s.down_payment_enabled ? s.down_payment_value : '',
        interest_value: s.interest_enabled ? s.interest_value : '',
        plans: plansOf(product),
        customer_details: {
          enabled: !!s.customer_details?.enabled,
          source: s.customer_details?.source === 'fields' ? 'fields' : 'form',
          form_id: s.customer_details?.form_id || null,
          fields: (s.customer_details?.fields || []).map((f) => ({ key: f.key || '', type: f.type || 'text', label: f.label || '', required: !!f.required, options: f.options || [] })),
        },
      };
    } else {
      F.s = freshSettings();
    }
    F.selected = F.s.plans[0] ?? null;
    F.downSwap = null;
    syncTabVisible();
    renderPane();
    if (F.on && F.s.customer_details.enabled && F.s.customer_details.source === 'form') ensureForms();
  }

  function onSwitch() {
    F.on = !!$id('prod-f-installment')?.checked;
    if (!F.s) F.s = freshSettings();
    syncTabVisible();
    renderPane();
    if (F.on) document.querySelector('#product-tabs .modal-tab[data-tab="installment"]')?.click();
  }
  document.addEventListener('change', (e) => { if (e.target?.id === 'prod-f-installment') onSwitch(); });

  const formActive = () => F.on;

  /** A message when the tab can not be saved as it is, else ''. */
  function formProblem() {
    if (!F.on) return '';
    const s = F.s;
    const price = formPrice();
    if (!s.plans.length) return t('Add at least one installment plan, for example 6 or 12.');
    if (s.down_payment_enabled) {
      const v = Number(s.down_payment_value);
      if (!(v > 0)) return t('Enter the down payment, or turn the down payment off.');
      if (s.down_payment_type === 'percentage' && v >= 100) return t('The down payment percentage must be less than 100.');
      if (s.down_payment_type === 'flat' && price > 0 && v >= price) return t('The down payment must be less than the selling price.');
    }
    if (s.interest_enabled) {
      const v = Number(s.interest_value);
      if (!(v > 0)) return t('Enter the interest, or turn interest off.');
      if (s.interest_type === 'percentage' && v > 100) return t('The interest percentage cannot be more than 100.');
    }
    const cd = s.customer_details;
    if (cd.enabled) {
      if (cd.source === 'form' && !cd.form_id) return t('Pick a saved form for the customer details, or turn customer details off.');
      if (cd.source === 'fields') {
        const fields = cd.fields.filter((f) => f.label.trim());
        if (!fields.length) return t('Add at least one customer detail, or turn customer details off.');
        const noChoices = fields.find((f) => ['select', 'radio'].includes(f.type) && !(f.options || []).length);
        if (noChoices) return t('Add the choices for "{label}".', { label: noChoices.label });
      }
    }
    return '';
  }

  /** is_installment + installment_settings for the product payload. */
  function payload() {
    if (!F.on) return { is_installment: false, installment_settings: null };
    const s = F.s;
    const cd = s.customer_details;
    return {
      is_installment: true,
      installment_settings: {
        down_payment_enabled: !!s.down_payment_enabled,
        down_payment_type: s.down_payment_type,
        down_payment_value: s.down_payment_enabled ? Number(s.down_payment_value) || 0 : 0,
        interest_enabled: !!s.interest_enabled,
        interest_type: s.interest_type,
        interest_value: s.interest_enabled ? Number(s.interest_value) || 0 : 0,
        interest_basis: s.interest_basis,
        frequency: s.frequency,
        plans: s.plans.map((n) => ({ installments: n })),
        customer_details: cd.enabled
          ? (cd.source === 'form'
            ? { enabled: true, source: 'form', form_id: cd.form_id }
            : { enabled: true, source: 'fields', fields: cd.fields.filter((f) => f.label.trim()).map((f) => ({ key: f.key || '', type: f.type, label: f.label.trim(), required: !!f.required, options: f.options || [] })) })
          : { enabled: false },
      },
    };
  }

  window.Installments = {
    // shared
    esc, r2, numOrNull, errMsg, uuid, money, unit, planLabel, fmtDate, toDate, ymd,
    readSettings, buildSchedule, dueDates, priceOf, plansOf, sellable,
    loadSettings, enabled, settings: () => settings || {},
    overlay, isOpen, toast, showErr, pill, planPill, pct, meta, rcptHead, printDoc,
    // product form
    onProductModalOpen, formActive, formProblem, payload,
  };
})();
