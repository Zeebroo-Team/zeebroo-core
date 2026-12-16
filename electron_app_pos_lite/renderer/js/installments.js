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
  const QUICK_PLANS = { daily: [7, 14, 30, 60], weekly: [4, 8, 12, 26], monthly: [3, 6, 12, 18, 24], yearly: [2, 3, 5] };
  const FIELD_TYPES = [
    ['text', 'Text'], ['textarea', 'Long text'], ['phone', 'Phone'], ['email', 'Email'], ['nic', 'NIC / ID number'],
    ['number', 'Number'], ['amount', 'Amount'], ['date', 'Date'], ['select', 'Dropdown'], ['radio', 'Choice'],
    ['yesno', 'Yes / No'], ['file', 'File / photo'],
  ];
  const STARTER_FIELDS = [
    { key: 'nic', type: 'nic', label: 'NIC number', required: true, options: [] },
    { key: 'address', type: 'textarea', label: 'Address', required: true, options: [] },
    { key: 'guarantor_name', type: 'text', label: 'Guarantor name', required: false, options: [] },
    { key: 'guarantor_phone', type: 'phone', label: 'Guarantor phone', required: false, options: [] },
  ];

  const F = { on: false, s: null, forms: null, wired: false };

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

  async function loadForms() {
    if (F.forms) return F.forms;
    const res = await API.customForms().catch(() => null);
    F.forms = res?.status === 200 ? (res.body?.data?.forms || []).filter((f) => f.is_active !== false) : [];
    return F.forms;
  }

  function renderPane() {
    const p = pane();
    if (!p || !F.s) return;
    const s = F.s;
    const u = unit(s.frequency);
    const cd = s.customer_details;
    const forms = F.forms || [];
    const formOpts = forms.length
      ? forms.map((f) => `<option value="${f.id}"${Number(cd.form_id) === Number(f.id) ? ' selected' : ''}>${esc(f.name)}${f.purpose === 'installment' ? '' : ` (${esc(t(f.purpose_label || f.purpose || ''))})`}</option>`).join('')
      : '';

    p.innerHTML = `
      <div class="ins-pf">
        <div class="ins-hint"><i class="fa-solid fa-circle-info"></i> ${esc(t('At the POS this product can be sold in installments. The cashier picks one of the plans below.'))}</div>

        <div class="ins-pf-card">
          <div class="ins-pf-card-head"><b>${esc(t('Plans'))}</b></div>
          <div class="ins-grid2">
            <div>
              <label class="ins-label">${esc(t('Pay every'))}</label>
              <select class="ins-input" data-f="frequency">
                ${Object.entries(UNITS).map(([k, v]) => `<option value="${k}"${s.frequency === k ? ' selected' : ''}>${esc(t(v.every))}</option>`).join('')}
              </select>
            </div>
            <div>
              <label class="ins-label">${esc(t('Add a plan (number of {unit})', { unit: t(u.plural) }))}</label>
              <div style="display:flex;gap:6px">
                <input type="number" class="ins-input" data-f="plan-new" min="1" max="600" step="1" placeholder="${esc(t('e.g. 12'))}">
                <button type="button" class="ins-btn" data-act="plan-add"><i class="fa-solid fa-plus"></i> ${esc(t('Add'))}</button>
              </div>
            </div>
          </div>
          <div class="ins-plan-tags">
            ${s.plans.length ? s.plans.map((n) => `<span class="ins-plan-tag">${esc(planLabel(n, s.frequency))}<button type="button" data-plan-rm="${n}" title="${esc(t('Remove'))}"><i class="fa-solid fa-xmark"></i></button></span>`).join('')
              : `<span class="ins-hint">${esc(t('No plans yet. Add at least one.'))}</span>`}
          </div>
          <div class="ins-chips">
            <span class="ins-hint" style="align-self:center">${esc(t('Quick add:'))}</span>
            ${(QUICK_PLANS[s.frequency] || []).filter((n) => !s.plans.includes(n)).map((n) => `<button type="button" class="ins-chip" data-plan-quick="${n}">+ ${esc(planLabel(n, s.frequency))}</button>`).join('')}
          </div>
        </div>

        <div class="ins-pf-card">
          <div class="ins-pf-card-head">
            <label class="ins-pf-switch"><input type="checkbox" data-f="down_payment_enabled"${s.down_payment_enabled ? ' checked' : ''}> ${esc(t('Down payment'))}</label>
            <span class="ins-hint">${esc(t('Paid at the sale'))}</span>
          </div>
          ${s.down_payment_enabled ? `
          <div class="ins-grid2">
            <div><label class="ins-label">${esc(t('Type'))}</label>
              <select class="ins-input" data-f="down_payment_type">
                <option value="percentage"${s.down_payment_type === 'percentage' ? ' selected' : ''}>${esc(t('Percent of the price'))}</option>
                <option value="flat"${s.down_payment_type === 'flat' ? ' selected' : ''}>${esc(t('Fixed amount'))}</option>
              </select></div>
            <div><label class="ins-label">${esc(s.down_payment_type === 'flat' ? t('Amount') : t('Percent'))}</label>
              <input type="number" class="ins-input" data-f="down_payment_value" min="0" step="0.01" value="${esc(s.down_payment_value)}" placeholder="${s.down_payment_type === 'flat' ? '0.00' : '20'}"></div>
          </div>` : ''}
        </div>

        <div class="ins-pf-card">
          <div class="ins-pf-card-head">
            <label class="ins-pf-switch"><input type="checkbox" data-f="interest_enabled"${s.interest_enabled ? ' checked' : ''}> ${esc(t('Interest'))}</label>
            <span class="ins-hint">${esc(t('Added on the amount paid over time'))}</span>
          </div>
          ${s.interest_enabled ? `
          <div class="ins-grid3">
            <div><label class="ins-label">${esc(t('Type'))}</label>
              <select class="ins-input" data-f="interest_type">
                <option value="percentage"${s.interest_type === 'percentage' ? ' selected' : ''}>${esc(t('Percent'))}</option>
                <option value="flat"${s.interest_type === 'flat' ? ' selected' : ''}>${esc(t('Fixed amount'))}</option>
              </select></div>
            <div><label class="ins-label">${esc(s.interest_type === 'flat' ? t('Amount') : t('Percent'))}</label>
              <input type="number" class="ins-input" data-f="interest_value" min="0" step="0.01" value="${esc(s.interest_value)}" placeholder="${s.interest_type === 'flat' ? '0.00' : '10'}"></div>
            <div><label class="ins-label">${esc(t('Charged'))}</label>
              <select class="ins-input" data-f="interest_basis">
                <option value="plan"${s.interest_basis === 'plan' ? ' selected' : ''}>${esc(t('Once for the whole plan'))}</option>
                <option value="installment"${s.interest_basis === 'installment' ? ' selected' : ''}>${esc(t('On every installment'))}</option>
              </select></div>
          </div>` : ''}
        </div>

        <div class="ins-pf-card">
          <div class="ins-pf-card-head">
            <label class="ins-pf-switch"><input type="checkbox" data-f="cd_enabled"${cd.enabled ? ' checked' : ''}> ${esc(t('Customer details'))}</label>
            <span class="ins-hint">${esc(t('Asked when the product is sold'))}</span>
          </div>
          ${cd.enabled ? `
          <div class="ins-seg">
            <button type="button" data-cd-source="form" class="${cd.source === 'form' ? 'active' : ''}"><i class="fa-solid fa-file-lines"></i> ${esc(t('A saved form'))}</button>
            <button type="button" data-cd-source="fields" class="${cd.source === 'fields' ? 'active' : ''}"><i class="fa-solid fa-list"></i> ${esc(t('Own fields'))}</button>
          </div>
          ${cd.source === 'form' ? (F.forms === null
            ? `<div class="ins-hint"><i class="fa-solid fa-spinner fa-spin"></i> ${esc(t('Loading forms…'))}</div>`
            : forms.length ? `<div><label class="ins-label">${esc(t('Form'))}</label>
                <select class="ins-input" data-f="cd_form"><option value="">${esc(t('Select a form…'))}</option>${formOpts}</select></div>
                <div class="ins-hint">${esc(t('Forms are made in the Zeebroo desktop app (account menu, Custom Forms).'))}</div>`
            : `<div class="ins-banner warn"><i class="fa-solid fa-circle-info"></i><span>${esc(t('No saved forms yet. Make one in the Zeebroo desktop app, or use Own fields.'))}</span></div>`)
          : `
          <div style="display:flex;flex-direction:column;gap:8px">
            ${cd.fields.map((f, i) => `
              <div class="ins-field-row" data-field="${i}">
                <input class="ins-input" data-ff="label" value="${esc(f.label)}" placeholder="${esc(t('Label, e.g. NIC number'))}">
                <select class="ins-input" data-ff="type">${FIELD_TYPES.map(([k, l]) => `<option value="${k}"${f.type === k ? ' selected' : ''}>${esc(t(l))}</option>`).join('')}</select>
                <label><input type="checkbox" data-ff="required"${f.required ? ' checked' : ''}> ${esc(t('Required'))}</label>
                <button type="button" class="ins-icon-btn" data-field-rm="${i}" title="${esc(t('Remove'))}"><i class="fa-solid fa-trash"></i></button>
                ${['select', 'radio'].includes(f.type) ? `<input class="ins-input ins-opts" data-ff="options" value="${esc((f.options || []).join(', '))}" placeholder="${esc(t('Choices, separated by commas'))}">` : ''}
              </div>`).join('')}
            <div style="display:flex;gap:6px;flex-wrap:wrap">
              <button type="button" class="ins-btn sm" data-act="field-add"><i class="fa-solid fa-plus"></i> ${esc(t('Add field'))}</button>
              ${!cd.fields.length ? `<button type="button" class="ins-btn sm" data-act="field-starter"><i class="fa-solid fa-wand-magic-sparkles"></i> ${esc(t('Start with NIC, address and guarantor'))}</button>` : ''}
            </div>
          </div>`}` : ''}
        </div>

        <div class="ins-preview" id="ins-pf-preview"></div>
      </div>`;
    renderPreview();
  }

  function renderPreview() {
    const box = $id('ins-pf-preview');
    if (!box || !F.s) return;
    const price = formPrice();
    const s = F.s;
    if (!(price > 0)) { box.innerHTML = `<div class="ins-hint">${esc(t('Enter the selling price on the Pricing & Stock tab to see what customers pay.'))}</div>`; return; }
    if (!s.plans.length) { box.innerHTML = `<div class="ins-hint">${esc(t('Add a plan to see what customers pay.'))}</div>`; return; }
    const u = unit(s.frequency);
    const rows = s.plans.map((n) => {
      const sc = buildSchedule(price, settingsForMath(), n);
      return `<tr><td><b>${esc(planLabel(n, s.frequency))}</b></td><td class="r">${sc.down_payment > 0 ? money(sc.down_payment) : '-'}</td><td class="r"><b>${money(sc.per_installment)}</b> <span class="ins-muted">/ ${esc(t(u.per))}</span></td><td class="r">${sc.total_interest > 0 ? money(sc.total_interest) : '-'}</td><td class="r">${money(sc.total_payable)}</td></tr>`;
    }).join('');
    box.innerHTML = `
      <div class="ins-sec-title" style="margin-bottom:8px">${esc(t('Preview at {price}', { price: money(price) }))}</div>
      <div class="ins-tbl-wrap" style="max-height:none;background:#fff">
        <table class="ins-tbl"><thead><tr><th>${esc(t('Plan'))}</th><th class="r">${esc(t('Down payment'))}</th><th class="r">${esc(t('Each payment'))}</th><th class="r">${esc(t('Interest'))}</th><th class="r">${esc(t('Total to pay'))}</th></tr></thead>
        <tbody>${rows}</tbody></table>
      </div>`;
  }

  function addPlan(n) {
    n = Math.round(Number(n));
    if (!(n >= 1 && n <= 600)) { toast(t('A plan is 1 to 600 installments.'), 'error'); return; }
    if (F.s.plans.includes(n)) return;
    if (F.s.plans.length >= 12) { toast(t('Up to 12 plans per product.'), 'error'); return; }
    F.s.plans = [...F.s.plans, n].sort((a, b) => a - b);
    renderPane();
  }

  function wirePane() {
    const p = pane();
    if (!p || F.wired) return;
    F.wired = true;
    const onField = (e) => {
      const el = e.target;
      const s = F.s;
      if (!s) return;
      const f = el.dataset.f;
      const row = el.closest('[data-field]');
      if (row && el.dataset.ff) {
        const field = s.customer_details.fields[Number(row.dataset.field)];
        if (!field) return;
        const k = el.dataset.ff;
        if (k === 'required') field.required = el.checked;
        else if (k === 'options') field.options = el.value.split(',').map((x) => x.trim()).filter(Boolean);
        else if (k === 'type') { field.type = el.value; if (e.type === 'change') renderPane(); }
        else field[k] = el.value;
        return;
      }
      if (!f) return;
      if (f === 'frequency') { s.frequency = el.value; renderPane(); return; }
      if (f === 'plan-new') return;
      if (f === 'down_payment_enabled' || f === 'interest_enabled') { s[f] = el.checked; renderPane(); return; }
      if (f === 'down_payment_type' || f === 'interest_type') { s[f] = el.value; renderPane(); return; }
      if (f === 'interest_basis') { s[f] = el.value; renderPreview(); return; }
      if (f === 'down_payment_value' || f === 'interest_value') { s[f] = el.value; renderPreview(); return; }
      if (f === 'cd_enabled') {
        s.customer_details.enabled = el.checked;
        renderPane();
        if (el.checked && s.customer_details.source === 'form') ensureForms();
        return;
      }
      if (f === 'cd_form') { s.customer_details.form_id = Number(el.value) || null; }
    };
    p.addEventListener('change', onField);
    p.addEventListener('input', (e) => { if (e.target.matches('input[type=number], input[data-ff="label"], input[data-ff="options"]')) onField(e); });
    p.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' && e.target.dataset.f === 'plan-new') { e.preventDefault(); addPlan(e.target.value); setTimeout(() => p.querySelector('[data-f="plan-new"]')?.focus(), 0); }
    });
    p.addEventListener('click', (e) => {
      const s = F.s;
      if (!s) return;
      const b = e.target.closest('button');
      if (!b) return;
      if (b.dataset.act === 'plan-add') { addPlan(p.querySelector('[data-f="plan-new"]').value); return; }
      if (b.dataset.planQuick) { addPlan(b.dataset.planQuick); return; }
      if (b.dataset.planRm) { s.plans = s.plans.filter((n) => n !== Number(b.dataset.planRm)); renderPane(); return; }
      if (b.dataset.cdSource) { s.customer_details.source = b.dataset.cdSource; renderPane(); if (b.dataset.cdSource === 'form') ensureForms(); return; }
      if (b.dataset.act === 'field-add') { s.customer_details.fields.push({ key: '', type: 'text', label: '', required: false, options: [] }); renderPane(); p.querySelector(`[data-field="${s.customer_details.fields.length - 1}"] [data-ff="label"]`)?.focus(); return; }
      if (b.dataset.act === 'field-starter') { s.customer_details.fields = STARTER_FIELDS.map((f) => ({ ...f, label: t(f.label) })); renderPane(); return; }
      if (b.dataset.fieldRm) { s.customer_details.fields.splice(Number(b.dataset.fieldRm), 1); renderPane(); }
    });
    // The preview follows the selling price on the Pricing tab
    $id('prod-f-price')?.addEventListener('input', renderPreview);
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
