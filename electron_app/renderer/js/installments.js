/*
 * Pay as Installment products (desktop app).
 *
 *  - Product form: "Pay as Installment" switch on the Advanced tab shows the
 *    Installment tab right after Advanced.
 *  - Installment tab, left side: plans (daily / weekly / monthly / yearly and
 *    lengths like 6 and 12, every plan can be sold), an optional down payment
 *    paid at the sale, optional interest on the rest (percentage or flat), and
 *    optional customer details asked at the sale: a saved Custom Form Manager
 *    form (window.CustomForms) or fields set on this product.
 *    Right side: a live preview of each plan with its payment table.
 *
 * Server: is_installment + installment_settings on POST/PUT /products
 * (Modules/Pos/routes/api.php -> PosProductApiController), validated by
 * Modules/Product/app/Services/ProductInstallmentService.php. buildSchedule()
 * below must match ProductInstallmentService::schedule().
 *
 * Uses globals from app.js: $$, escHtml, formatMoney, toast, state.
 */
(function () {
  'use strict';

  const MAX_PLANS = 12;
  const MAX_INSTALLMENTS = 600;
  const DEFAULT_PLANS = [6, 12];

  const UNITS = {
    daily:   { one: 'day',   many: 'days',   per: 'day',   quick: [30, 60, 90] },
    weekly:  { one: 'week',  many: 'weeks',  per: 'week',  quick: [4, 8, 12, 24] },
    monthly: { one: 'month', many: 'months', per: 'month', quick: [3, 6, 12, 18, 24] },
    yearly:  { one: 'year',  many: 'years',  per: 'year',  quick: [1, 2, 3, 5] },
  };
  const DOWN_PRESETS = [10, 20, 25, 30, 50];
  const INTEREST_PRESETS = [1, 2.5, 5, 10];

  // Step 4 field types (same names as the Custom Form Manager, ProductInstallmentService::DETAIL_FIELD_TYPES)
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

  const S = {
    downType: 'percentage',
    interestType: 'percentage',
    interestBasis: 'plan',
    frequency: 'monthly',
    plans: [],        // sorted list of installment counts
    selected: null,   // plan shown in the preview
    touched: false,   // plans were set by the user or loaded, so no defaults
    detSource: 'form',  // customer details: 'form' (saved form) or 'fields' (own fields)
    detFormId: null,
    detFields: [],      // [{ _id, key, type, label, required, options: 'a, b' }]
    seq: 0,
    forms: null,        // saved forms from CustomForms.list(), null until loaded
    formsLoading: false,
    ddOpen: false,      // form dropdown open
    ddActive: 0,        // highlighted row in the form dropdown
  };

  // ── Helpers ───────────────────────────────────────────────────────────────
  const esc = s => (typeof escHtml === 'function' ? escHtml(s) : String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c])));
  const r2 = n => Math.round((Number(n) || 0) * 100) / 100;
  const num = n => (Number(n) || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const el = id => document.getElementById(id);
  const unit = () => UNITS[S.frequency] || UNITS.monthly;
  const currency = () => { try { return (typeof state !== 'undefined' && state.currency) || ''; } catch (_) { return ''; } };
  const cur = n => (currency() ? `${currency()} ${num(n)}` : num(n));
  const planLabel = n => `${n} ${n === 1 ? unit().one : unit().many}`;
  const trimNum = v => String(parseFloat(Number(v).toFixed(4)));

  // ── Styles ────────────────────────────────────────────────────────────────
  const css = `
  #product-modal .prod-modal-pane.inst-off,
  #product-modal.prod-view-single .prod-modal-pane.inst-off { display:none !important; }

  .inst-layout { display:grid; grid-template-columns:minmax(320px, 1fr) minmax(360px, 1fr); gap:32px; align-items:start; }
  @media (max-width: 1100px) { .inst-layout { grid-template-columns:1fr; } }
  .inst-setup { display:flex; flex-direction:column; min-width:0; }

  /* Each step is its own card with a number, so the sections read in order */
  .inst-setup { gap:12px; }
  .inst-intro { display:flex; gap:10px; align-items:flex-start; padding:10px 12px; border-radius:8px; background:color-mix(in srgb, var(--accent) 6%, transparent); color:var(--text-muted); font-size:12px; line-height:1.5; }
  .inst-intro i { color:var(--accent); margin-top:2px; }
  .inst-box { border:1px solid var(--border); border-radius:10px; background:var(--surface); padding:14px 16px; transition:border-color .15s; }
  .inst-box.on { border-color:color-mix(in srgb, var(--accent) 40%, var(--border)); }
  .inst-box-hd { display:flex; align-items:center; gap:12px; margin:0; }
  .inst-box-hd-sw { cursor:pointer; user-select:none; }
  .inst-ico { display:none; }
  .inst-step { width:24px; height:24px; border-radius:50%; flex-shrink:0; display:inline-flex; align-items:center; justify-content:center; font-size:12px; font-weight:700; background:color-mix(in srgb, var(--accent) 12%, transparent); color:var(--accent); }
  .inst-box-tt { flex:1; min-width:0; display:flex; flex-direction:column; }
  .inst-box-tt b { font-size:13.5px; font-weight:600; color:var(--text); }
  .inst-box-tt small { font-size:11.5px; color:var(--text-muted); margin-top:2px; }
  .inst-box-body { margin-top:14px; padding-top:14px; border-top:1px solid var(--border-light, var(--border)); }
  .inst-off-note { margin:10px 0 0 36px; font-size:12px; color:var(--text-muted); line-height:1.45; }
  .inst-box.on .inst-off-note { display:none; }
  .inst-box:not(.on) .inst-when-on { display:none; }

  .inst-sw-chk { display:none; }
  .inst-sw { width:38px; height:22px; border-radius:999px; background:var(--border); position:relative; flex-shrink:0; transition:background .15s; }
  .inst-sw::after { content:''; position:absolute; top:3px; left:3px; width:16px; height:16px; border-radius:50%; background:#fff; box-shadow:0 1px 2px rgba(0,0,0,.2); transition:transform .15s; }
  .inst-sw-chk:checked + .inst-sw { background:var(--accent); }
  .inst-sw-chk:checked + .inst-sw::after { transform:translateX(16px); }

  .inst-lbl { font-size:11.5px; font-weight:500; color:var(--text-muted); margin-bottom:6px; }
  .inst-hint { font-size:12px; color:var(--text-muted); margin-top:9px; line-height:1.45; }
  .inst-hint b { color:var(--text); }
  .inst-hint.err { color:var(--danger, #dc2626); font-weight:600; }
  .inst-amt.err, .inst-amt.err:focus-within { border-color:var(--danger, #dc2626); }

  .inst-seg { display:inline-flex; border-radius:8px; padding:2px; background:var(--bg); border:1px solid var(--border); }
  .inst-seg-full { display:flex; }
  .inst-seg-full button { flex:1; }
  .inst-seg button { border:none; background:transparent; color:var(--text-muted); font-size:12.5px; font-weight:500; padding:6px 10px; border-radius:6px; cursor:pointer; white-space:nowrap; }
  .inst-seg button:hover { color:var(--text); }
  .inst-seg button.on { background:var(--surface); color:var(--text); font-weight:600; box-shadow:0 1px 2px rgba(0,0,0,.08), 0 0 0 1px var(--border); }

  .inst-amt { display:flex; align-items:stretch; border:1px solid var(--border); border-radius:8px; overflow:hidden; background:var(--surface); max-width:240px; transition:border-color .15s; }
  .inst-amt:focus-within { border-color:var(--accent); }
  .inst-amt input { flex:1; min-width:0; border:none; outline:none; background:transparent; color:var(--text); padding:7px 10px; font-size:14px; font-weight:600; }
  .inst-amt input::-webkit-outer-spin-button, .inst-amt input::-webkit-inner-spin-button { -webkit-appearance:none; margin:0; }
  .inst-amt-sm { max-width:140px; }
  .inst-amt-sm input { font-size:12.5px; font-weight:500; padding:6px 10px; }
  .inst-amt-unit { display:flex; align-items:center; padding:0 10px; font-size:12px; color:var(--text-muted); }
  .inst-unit { display:flex; align-items:center; gap:2px; padding:3px; }
  .inst-unit button { border:none; background:transparent; color:var(--text-muted); font-size:12px; font-weight:600; padding:4px 8px; border-radius:5px; cursor:pointer; min-width:34px; }
  .inst-unit button:hover { color:var(--text); }
  .inst-unit button.on { background:color-mix(in srgb, var(--accent) 12%, transparent); color:var(--accent); }

  .inst-presets { display:flex; flex-wrap:wrap; gap:4px; margin-top:8px; }
  .inst-presets:empty { display:none; }
  .inst-presets button, .inst-plans button { border:1px solid var(--border); background:transparent; color:var(--text-muted); border-radius:6px; padding:4px 10px; font-size:12px; font-weight:500; cursor:pointer; display:inline-flex; align-items:center; gap:5px; }
  .inst-presets button:hover, .inst-plans button:hover { color:var(--text); border-color:color-mix(in srgb, var(--text) 25%, var(--border)); }
  .inst-presets button.on, .inst-plans button.on { border-color:var(--accent); background:color-mix(in srgb, var(--accent) 8%, transparent); color:var(--accent); font-weight:600; }
  .inst-plans { display:flex; flex-wrap:wrap; gap:6px; margin-bottom:10px; }
  .inst-plans button i { display:none; }
  .inst-plan-add { display:flex; align-items:center; gap:6px; }
  .inst-add-btn { border:none; background:transparent; color:var(--accent); border-radius:6px; padding:6px 8px; font-size:12px; font-weight:600; cursor:pointer; }
  .inst-add-btn:hover { background:color-mix(in srgb, var(--accent) 8%, transparent); }

  /* Preview: plain text, one accent, no gradient */
  .inst-preview { position:sticky; top:0; border:1px solid var(--border); border-radius:10px; background:var(--surface); overflow:hidden; min-width:0; }
  .inst-pv-hd { display:flex; align-items:center; justify-content:space-between; gap:10px; padding:12px 18px 0; font-size:12px; font-weight:500; color:var(--text-muted); }
  .inst-pv-hd i { display:none; }
  .inst-pv-price { font-weight:500; }
  .inst-pv-tabs { display:flex; gap:18px; padding:0 18px; border-bottom:1px solid var(--border); overflow-x:auto; margin-top:8px; }
  .inst-pv-tabs:empty { display:none; }
  .inst-pv-tab { flex:0 0 auto; border:none; border-bottom:2px solid transparent; background:transparent; padding:8px 0; margin-bottom:-1px; cursor:pointer; text-align:left; color:var(--text-muted); font:inherit; }
  .inst-pv-tab:hover { color:var(--text); }
  .inst-pv-tab.on { border-bottom-color:var(--accent); color:var(--text); }
  .inst-pv-tab span { display:block; font-size:12px; font-weight:600; }
  .inst-pv-tab b { display:block; font-size:11.5px; font-weight:500; margin-top:1px; opacity:.8; font-variant-numeric:tabular-nums; }
  .inst-pv-tab b small { font-size:11px !important; }

  .inst-hero { padding:18px 18px 4px; }
  .inst-hero-top { font-size:12px; color:var(--text-muted); }
  .inst-hero-amt { font-size:26px; font-weight:700; color:var(--text); margin:2px 0; letter-spacing:-.01em; font-variant-numeric:tabular-nums; }
  .inst-hero-amt small { font-size:13px; font-weight:500; color:var(--text-muted); }
  .inst-hero-sub { font-size:12px; color:var(--text-muted); }

  .inst-break { margin:10px 18px 0; font-size:12.5px; }
  .inst-break div { display:flex; justify-content:space-between; gap:10px; padding:4px 0; font-variant-numeric:tabular-nums; }
  .inst-break div span { color:var(--text-muted); }
  .inst-break div b { font-weight:500; color:var(--text); }
  .inst-break .total { border-top:1px solid var(--border); margin-top:6px; padding-top:9px; font-size:13.5px; }
  .inst-break .total span { color:var(--text); font-weight:600; }
  .inst-break .total b { font-weight:700; }

  .inst-sched-hd { display:flex; align-items:center; justify-content:space-between; margin:18px 18px 4px; font-size:12px; font-weight:600; color:var(--text); }
  .inst-sched-hd span + span { font-weight:400; color:var(--text-muted); }
  .inst-table-wrap { margin:0 18px 16px; overflow:auto; max-height:280px; }
  .inst-table { width:100%; border-collapse:collapse; font-size:12.5px; }
  .inst-table th { position:sticky; top:0; background:var(--surface); text-align:right; font-size:11px; font-weight:500; color:var(--text-muted); padding:7px 8px; z-index:1; white-space:nowrap; border-bottom:1px solid var(--border); }
  .inst-table th:first-child, .inst-table td:first-child { text-align:left; padding-left:0; }
  .inst-table th:last-child, .inst-table td:last-child { padding-right:0; }
  .inst-table td { padding:6px 8px; border-bottom:1px solid var(--border-light, var(--border)); text-align:right; color:var(--text); font-variant-numeric:tabular-nums; white-space:nowrap; }
  .inst-table td.pay { font-weight:600; }
  .inst-table tr.down td { color:var(--text-muted); }
  .inst-table tr.last td:last-child { color:var(--success, #16a34a); }
  .inst-table tfoot td { position:sticky; bottom:0; background:var(--surface); font-weight:600; border-bottom:none; border-top:1px solid var(--border); }

  .inst-empty { margin:18px; padding:28px 16px; text-align:center; color:var(--text-muted); font-size:12.5px; line-height:1.5; }
  .inst-empty i { display:block; font-size:18px; margin-bottom:8px; opacity:.5; }

  /* Step 4: customer details */
  .inst-seg button i { margin-right:4px; font-size:11px; opacity:.8; }
  .inst-dd { position:relative; }
  .inst-dd-btn { width:100%; display:flex; align-items:center; gap:12px; padding:9px 12px; border:1px solid var(--border); border-radius:8px; background:var(--bg); color:var(--text); text-align:left; cursor:pointer; font:inherit; }
  .inst-dd-btn:hover, .inst-dd.open .inst-dd-btn, .inst-dd-btn:focus-visible { border-color:var(--accent); outline:none; }
  .inst-dd-btn .ph { font-weight:500; color:var(--text-muted); }
  .inst-dd-caret { font-size:11px; color:var(--text-muted); transition:transform .15s; }
  .inst-dd.open .inst-dd-caret { transform:rotate(180deg); }
  .inst-dd-menu { display:none; position:absolute; left:0; right:0; top:calc(100% + 4px); z-index:20; border:1px solid var(--border); border-radius:10px; background:var(--surface); box-shadow:0 10px 28px rgba(0,0,0,.14); overflow:hidden; }
  .inst-dd.up .inst-dd-menu { top:auto; bottom:calc(100% + 4px); }
  .inst-dd.open .inst-dd-menu { display:block; }
  .inst-dd-search { display:flex; align-items:center; gap:8px; padding:8px 12px; border-bottom:1px solid var(--border); }
  .inst-dd-search i { font-size:12px; color:var(--text-muted); }
  .inst-dd-search input { flex:1; min-width:0; border:none; outline:none; background:transparent; color:var(--text); font-size:13px; padding:2px 0; }
  .inst-dd-list { max-height:240px; overflow-y:auto; padding:4px; }
  .inst-dd-item { width:100%; display:flex; align-items:center; gap:10px; padding:7px 10px; border:none; border-radius:6px; background:transparent; color:var(--text); text-align:left; cursor:pointer; font:inherit; }
  .inst-dd-item.act { background:color-mix(in srgb, var(--accent) 8%, transparent); }
  .inst-dd-item.sel b { color:var(--accent); }
  .inst-dd-item > i { color:var(--accent); font-size:12px; }
  .inst-dd-none { padding:16px 10px; text-align:center; font-size:12px; color:var(--text-muted); }
  .inst-form-card { display:flex; align-items:center; gap:12px; padding:10px 12px; border:1px solid var(--border); border-radius:8px; background:var(--bg); }
  .inst-form-ico { width:32px; height:32px; border-radius:8px; flex-shrink:0; display:inline-flex; align-items:center; justify-content:center; background:color-mix(in srgb, var(--accent) 12%, transparent); color:var(--accent); }
  .inst-form-tt { flex:1; min-width:0; display:flex; flex-direction:column; }
  .inst-form-tt b { font-size:13px; font-weight:600; color:var(--text); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
  .inst-form-tt small { font-size:11.5px; color:var(--text-muted); margin-top:1px; }
  .inst-form-tt small .fa-star { color:#f59e0b; font-size:10px; }
  .inst-form-btn { border:1px solid var(--border); background:var(--surface); color:var(--text); border-radius:6px; padding:5px 10px; font-size:12px; font-weight:500; cursor:pointer; white-space:nowrap; }
  .inst-form-btn:hover { border-color:var(--accent); color:var(--accent); }
  .inst-form-btn.primary { background:var(--accent); border-color:var(--accent); color:#fff; }
  .inst-form-btn.primary:hover { color:#fff; filter:brightness(1.05); }
  .inst-form-empty { display:flex; flex-direction:column; align-items:flex-start; gap:8px; padding:12px; border:1px dashed var(--border); border-radius:8px; font-size:12px; color:var(--text-muted); line-height:1.45; }
  .inst-form-empty div { display:flex; gap:6px; flex-wrap:wrap; }
  .inst-link { border:none; background:transparent; color:var(--accent); font-size:12px; font-weight:500; padding:0; cursor:pointer; }
  .inst-link:hover { text-decoration:underline; }

  .inst-fields { display:flex; flex-direction:column; gap:6px; margin-bottom:6px; }
  .inst-field { display:grid; grid-template-columns:120px 1fr auto 26px; gap:6px; align-items:center; }
  .inst-field select, .inst-field input[type=text] { width:100%; min-width:0; border:1px solid var(--border); border-radius:6px; background:var(--surface); color:var(--text); font-size:12.5px; padding:6px 8px; outline:none; }
  .inst-field select:focus, .inst-field input[type=text]:focus { border-color:var(--accent); }
  .inst-field .inst-opts { grid-column:2 / 4; }
  .inst-field .inst-opts.err { border-color:var(--danger, #dc2626); }
  .inst-req { display:inline-flex; align-items:center; gap:4px; font-size:11.5px; color:var(--text-muted); cursor:pointer; user-select:none; white-space:nowrap; }
  .inst-req input { margin:0; accent-color:var(--accent); }
  .inst-rm { width:26px; height:26px; border:none; border-radius:6px; background:transparent; color:var(--text-muted); cursor:pointer; }
  .inst-rm:hover { background:color-mix(in srgb, var(--danger, #dc2626) 10%, transparent); color:var(--danger, #dc2626); }
  .inst-fields-empty { font-size:12px; color:var(--text-muted); padding:10px 12px; border:1px dashed var(--border); border-radius:8px; line-height:1.5; }
  .inst-fields-empty div { display:flex; flex-wrap:wrap; gap:4px; margin-top:8px; }
  .inst-fields-empty button { border:1px solid var(--border); background:transparent; color:var(--text-muted); border-radius:6px; padding:3px 9px; font-size:11.5px; cursor:pointer; }
  .inst-fields-empty button:hover { color:var(--accent); border-color:var(--accent); }
  `;
  const styleEl = document.createElement('style');
  styleEl.textContent = css;
  document.head.appendChild(styleEl);

  // ── Form state ────────────────────────────────────────────────────────────
  function isOn() { return !!el('prod-f-installment')?.checked; }
  function downOn() { return !!el('prod-inst-down-on')?.checked; }
  function interestOn() { return !!el('prod-inst-interest-on')?.checked; }
  function detailsOn() { return !!el('prod-inst-details-on')?.checked; }

  const splitOptions = s => [...new Set(String(s || '').split(',').map(x => x.trim()).filter(Boolean))];

  function readDetails() {
    if (!detailsOn()) return { enabled: false, source: S.detSource, form_id: null, fields: [] };
    if (S.detSource === 'form') return { enabled: true, source: 'form', form_id: S.detFormId, fields: [] };
    return {
      enabled: true,
      source: 'fields',
      form_id: null,
      fields: S.detFields.filter(f => f.label.trim()).map(f => ({
        key: f.key || null,
        type: f.type,
        label: f.label.trim(),
        required: !!f.required,
        options: CHOICE_TYPES.includes(f.type) ? splitOptions(f.options) : [],
      })),
    };
  }

  function readSettings() {
    return {
      down_payment_enabled: downOn(),
      down_payment_type: S.downType,
      down_payment_value: parseFloat(el('prod-inst-down-value')?.value) || 0,
      interest_enabled: interestOn(),
      interest_type: S.interestType,
      interest_value: parseFloat(el('prod-inst-interest-value')?.value) || 0,
      interest_basis: S.interestBasis,
      frequency: S.frequency,
      plans: S.plans.map(n => ({ installments: n })),
      customer_details: readDetails(),
    };
  }

  function currentPrice() {
    if (window.Variants && typeof Variants.formActive === 'function' && Variants.formActive()) {
      const p = Variants.formMinPrice();
      return isNaN(p) ? 0 : p;
    }
    return parseFloat(el('prod-f-price')?.value) || 0;
  }

  /** Why the down payment cannot be used as entered, or '' when it is fine. */
  function downProblem(price, s) {
    if (!s.down_payment_enabled || !(s.down_payment_value > 0)) return '';
    if (s.down_payment_type === 'percentage' && s.down_payment_value >= 100) {
      return `A percentage must be less than 100. To enter an amount like ${trimNum(s.down_payment_value)}, switch to ${currency() || 'the amount'}.`;
    }
    if (s.down_payment_type === 'flat' && price > 0 && s.down_payment_value >= price) {
      return `The down payment must be less than the selling price (${cur(price)}).`;
    }
    return '';
  }

  // ── Math (must match ProductInstallmentService) ───────────────────────────
  /** Same rule as ProductInstallmentService::downPayment(). */
  function downPayment(price, s) {
    if (!s.down_payment_enabled) return 0;
    const amount = s.down_payment_type === 'flat' ? s.down_payment_value : price * s.down_payment_value / 100;
    return r2(Math.min(Math.max(0, amount), price));
  }

  /** Same rule as ProductInstallmentService::totalInterest() (on the financed part). */
  function totalInterest(financed, s, n) {
    if (!s.interest_enabled || n < 1) return 0;
    const once = s.interest_type === 'flat' ? s.interest_value : financed * s.interest_value / 100;
    return r2(s.interest_basis === 'installment' ? once * n : once);
  }

  /** Same rule as ProductInstallmentService::schedule(). */
  function buildSchedule(price, s, n) {
    n = Math.max(1, n | 0);
    price = r2(Math.max(0, price));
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

  // ── Rendering: left side ──────────────────────────────────────────────────
  function syncTab() {
    const on = isOn();
    const tab = el('prod-tab-installment');
    const pane = el('prod-inst-pane');
    // Settings → General can turn installments off for the whole business
    const allowed = typeof state === 'undefined' || state.installmentsEnabled !== false;
    if (tab) tab.style.display = on && allowed ? '' : 'none';
    if (pane) pane.classList.toggle('inst-off', !on);
    // Turned off while its tab is open: go back to Advanced
    if (!on && tab?.classList.contains('active')) {
      $$('#product-modal .prod-modal-tab').forEach(b => b.classList.toggle('active', b.dataset.tab === 'advanced'));
      $$('#product-modal .prod-modal-pane').forEach(p => p.classList.toggle('active', p.dataset.pane === 'advanced'));
    }
    // First time on for a product with no plans: start with 6 and 12 months
    if (on && !S.plans.length && !S.touched) {
      S.plans = DEFAULT_PLANS.slice();
      S.selected = S.plans[0];
    }
    if (on) render();
  }

  function renderPlans() {
    $$('#prod-inst-frequency button').forEach(b => b.classList.toggle('on', b.dataset.val === S.frequency));
    el('prod-inst-plan-unit').textContent = unit().many;
    const all = [...new Set([...unit().quick, ...S.plans])].sort((a, b) => a - b);
    el('prod-inst-plans').innerHTML = all.map(n => {
      const on = S.plans.includes(n);
      return `<button type="button" data-n="${n}" class="${on ? 'on' : ''}">${on ? '<i class="fa fa-check"></i>' : ''}${esc(planLabel(n))}</button>`;
    }).join('');
  }

  function renderPresets(boxId, presets, type, inputId) {
    const box = el(boxId);
    if (type !== 'percentage') { box.innerHTML = ''; return; }
    const val = parseFloat(el(inputId).value);
    box.innerHTML = presets.map(p => `<button type="button" data-v="${p}" class="${val === p ? 'on' : ''}">${p}%</button>`).join('');
  }

  function renderDown() {
    el('prod-inst-down-box').classList.toggle('on', downOn());
    $$('#prod-inst-down-type button').forEach(b => b.classList.toggle('on', b.dataset.val === S.downType));
    renderPresets('prod-inst-down-presets', DOWN_PRESETS, S.downType, 'prod-inst-down-value');
    const price = currentPrice();
    const s = readSettings();
    const problem = downProblem(price, s);
    const hint = el('prod-inst-down-hint');
    hint.classList.toggle('err', !!problem);
    el('prod-inst-down-value')?.closest('.inst-amt')?.classList.toggle('err', !!problem);
    if (problem) { hint.textContent = problem; return; }
    const down = downPayment(price, s);
    hint.innerHTML = price > 0 && down > 0
      ? `Customer pays <b>${esc(cur(down))}</b> at the sale. <b>${esc(cur(r2(price - down)))}</b> goes into installments.`
      : (S.downType === 'flat' ? 'Enter the amount paid at the sale.' : 'Enter the share of the selling price paid at the sale.');
  }

  function renderInterest() {
    el('prod-inst-interest-box').classList.toggle('on', interestOn());
    $$('#prod-inst-interest-type button').forEach(b => b.classList.toggle('on', b.dataset.val === S.interestType));
    $$('#prod-inst-interest-basis button').forEach(b => b.classList.toggle('on', b.dataset.val === S.interestBasis));
    renderPresets('prod-inst-interest-presets', INTEREST_PRESETS, S.interestType, 'prod-inst-interest-value');
    const of = downOn() ? 'the amount left after the down payment' : 'the selling price';
    const every = `every ${unit().per}ly payment`.replace('dayly', 'daily');
    el('prod-inst-interest-hint').textContent = S.interestType === 'flat'
      ? (S.interestBasis === 'installment' ? `This amount is added to ${every}.` : 'This amount is added once and spread over the payments.')
      : (S.interestBasis === 'installment' ? `This % of ${of} is added to ${every}.` : `This % of ${of} is added once and spread over the payments.`);
  }

  // ── Step 4: customer details ──────────────────────────────────────────────
  const fieldCount = f => (typeof f?.field_count === 'number'
    ? f.field_count
    : (f?.sections || []).reduce((n, s) => n + (s.fields || []).length, 0));

  async function loadForms(force = false) {
    if (!window.CustomForms?.list || S.formsLoading || (S.forms && !force)) return;
    S.formsLoading = true;
    try { S.forms = (await window.CustomForms.list()).filter(f => f.is_active !== false); } catch (_) { S.forms = S.forms || []; }
    S.formsLoading = false;
    if (isOn()) renderDetails();
  }

  function renderFormChoice() {
    const box = el('prod-inst-details-form');
    if (!window.CustomForms?.pick) {
      box.innerHTML = '<div class="inst-form-empty">Saved forms are not available in this version. Use "My own fields" instead.</div>';
      return;
    }
    if (S.forms === null) {
      box.innerHTML = '<div class="inst-form-empty"><span><i class="fa fa-spinner fa-spin"></i> Loading your forms...</span></div>';
      loadForms();
      return;
    }
    // Nothing chosen yet: start with the default installment form
    if (!S.detFormId) {
      const def = S.forms.find(x => x.purpose === 'installment' && x.is_default) || S.forms.find(x => x.purpose === 'installment');
      if (def) S.detFormId = def.id;
    }
    const f = S.forms.find(x => String(x.id) === String(S.detFormId));
    const lost = S.detFormId && !f ? '<b>The form chosen before was deleted.</b> Pick another one.' : '';
    if (S.forms.length) {
      // Open with a search typed in: only refresh the list, keep the search box and its focus
      if (S.ddOpen && box.querySelector('.inst-dd')) { renderDdList(); return; }
      S.ddOpen = false;
      box.innerHTML = `
        <div class="inst-dd" id="prod-inst-form-dd">
          <button type="button" class="inst-dd-btn" data-act="dd-toggle">
            <span class="inst-form-ico"><i class="fa fa-file-lines"></i></span>
            <span class="inst-form-tt">${f
              ? `<b>${esc(f.name)}</b><small>${fieldCount(f)} field${fieldCount(f) === 1 ? '' : 's'}${f.is_default ? ' - <i class="fa fa-star"></i> Default' : ''}</small>`
              : '<b class="ph">Choose a form...</b>'}</span>
            <i class="fa fa-chevron-down inst-dd-caret"></i>
          </button>
          <div class="inst-dd-menu">
            <div class="inst-dd-search"><i class="fa fa-magnifying-glass"></i><input type="text" placeholder="Search forms" autocomplete="off"></div>
            <div class="inst-dd-list"></div>
          </div>
        </div>
        ${lost ? `<div class="inst-hint err">${lost}</div>` : ''}
        <div style="margin-top:6px"><button type="button" class="inst-link" data-act="manage"><i class="fa fa-pen"></i> Edit forms in Custom Form Manager</button></div>`;
      return;
    }
    box.innerHTML = `<div class="inst-form-empty">${lost ? 'The form chosen before was deleted. ' : ''}You have no saved forms yet. Make one in Custom Form Manager (start from the installment application template), or use "My own fields".
          <div><button type="button" class="inst-form-btn primary" data-act="manage"><i class="fa fa-plus"></i> Make a form</button>
          <button type="button" class="inst-form-btn" data-act="refresh"><i class="fa fa-rotate"></i> Refresh</button></div></div>`;
  }

  // ── Searchable form dropdown ──────────────────────────────────────────────
  function ddMatches() {
    const q = (document.querySelector('#prod-inst-form-dd .inst-dd-search input')?.value || '').trim().toLowerCase();
    // Installment forms first, then the default ones, then by name
    return (S.forms || [])
      .filter(x => !q || String(x.name || '').toLowerCase().includes(q) || String(x.purpose || '').toLowerCase().includes(q))
      .sort((a, b) => (b.purpose === 'installment') - (a.purpose === 'installment') || b.is_default - a.is_default || String(a.name).localeCompare(String(b.name)));
  }

  function renderDdList() {
    const list = document.querySelector('#prod-inst-form-dd .inst-dd-list');
    if (!list) return;
    const items = ddMatches();
    S.ddActive = Math.min(Math.max(0, S.ddActive || 0), Math.max(0, items.length - 1));
    list.innerHTML = items.length
      ? items.map((x, i) => `
        <button type="button" class="inst-dd-item${String(x.id) === String(S.detFormId) ? ' sel' : ''}${i === S.ddActive ? ' act' : ''}" data-id="${esc(x.id)}">
          <span class="inst-form-tt"><b>${esc(x.name)}</b><small>${esc(x.purpose ? x.purpose.charAt(0).toUpperCase() + x.purpose.slice(1) : 'General')} - ${fieldCount(x)} field${fieldCount(x) === 1 ? '' : 's'}${x.is_default ? ' - <i class="fa fa-star"></i> Default' : ''}</small></span>
          ${String(x.id) === String(S.detFormId) ? '<i class="fa fa-check"></i>' : ''}
        </button>`).join('')
      : '<div class="inst-dd-none">No forms match your search</div>';
  }

  function ddOpen(open) {
    const dd = el('prod-inst-form-dd');
    if (!dd) { S.ddOpen = false; return; }
    S.ddOpen = open;
    dd.classList.toggle('open', open);
    if (!open) return;
    const input = dd.querySelector('.inst-dd-search input');
    input.value = '';
    S.ddActive = Math.max(0, ddMatches().findIndex(x => String(x.id) === String(S.detFormId)));
    renderDdList();
    // Open upward when there is no room below
    const r = dd.getBoundingClientRect();
    dd.classList.toggle('up', window.innerHeight - r.bottom < 300 && r.top > 300);
    input.focus();
    dd.querySelector('.inst-dd-item.act')?.scrollIntoView({ block: 'nearest' });
  }

  function ddChoose(id) {
    const f = (S.forms || []).find(x => String(x.id) === String(id));
    if (!f) return;
    S.detFormId = f.id;
    S.ddOpen = false;
    renderDetails();
    el('prod-inst-form-dd')?.querySelector('.inst-dd-btn')?.focus();
  }

  function renderFieldRows() {
    const list = el('prod-inst-fields-list');
    const fs = S.detFields;
    el('prod-inst-field-add').style.display = fs.length >= MAX_FIELDS ? 'none' : '';
    if (!fs.length) {
      list.innerHTML = `<div class="inst-fields-empty">No fields yet. Add text, dropdown, date or file upload fields, or start with:
        <div>${FIELD_SUGGESTIONS.map(([, l], i) => `<button type="button" data-sug="${i}"><i class="fa fa-plus"></i> ${esc(l)}</button>`).join('')}</div></div>`;
      return;
    }
    list.innerHTML = `<div class="inst-fields">${fs.map(f => `
      <div class="inst-field" data-id="${f._id}">
        <select data-k="type">${FIELD_TYPES.map(([v, l]) => `<option value="${v}"${v === f.type ? ' selected' : ''}>${esc(l)}</option>`).join('')}</select>
        <input type="text" data-k="label" maxlength="120" placeholder="Label, e.g. Full name" value="${esc(f.label)}">
        <label class="inst-req"><input type="checkbox" data-k="required"${f.required ? ' checked' : ''}> Required</label>
        <button type="button" class="inst-rm" data-act="rm" title="Remove"><i class="fa fa-xmark"></i></button>
        ${CHOICE_TYPES.includes(f.type) ? `<input type="text" class="inst-opts" data-k="options" placeholder="Choices, separated by commas, e.g. Married, Single" value="${esc(f.options)}">` : ''}
      </div>`).join('')}</div>`;
  }

  function renderDetails() {
    const on = detailsOn();
    el('prod-inst-details-box').classList.toggle('on', on);
    if (!on) return;
    $$('#prod-inst-details-source button').forEach(b => b.classList.toggle('on', b.dataset.val === S.detSource));
    const form = S.detSource === 'form';
    el('prod-inst-details-form').style.display = form ? '' : 'none';
    el('prod-inst-details-fields').style.display = form ? 'none' : '';
    if (form) renderFormChoice(); else renderFieldRows();
    el('prod-inst-details-hint').textContent = form
      ? 'The cashier fills in this form when selling the plan. Changes to the form in Custom Form Manager apply here too.'
      : 'These fields are asked only for this product. Use a saved form to share the same questions across products.';
  }

  /** Why step 4 cannot be saved as it is, or null. Marks the bad choices box. */
  function detailsProblem() {
    if (!detailsOn()) return null;
    if (S.detSource === 'form') {
      if (!S.detFormId) return 'Pick a saved form for the customer details, or turn customer details off';
      if (S.forms && !S.forms.some(f => String(f.id) === String(S.detFormId))) return 'The form chosen for the customer details was deleted. Pick another form';
      return null;
    }
    const named = S.detFields.filter(f => f.label.trim());
    if (!named.length) return 'Add at least one customer detail, or turn customer details off';
    const noChoices = named.find(f => CHOICE_TYPES.includes(f.type) && !splitOptions(f.options).length);
    if (noChoices) {
      setTimeout(() => {
        const input = document.querySelector(`#prod-inst-fields-list .inst-field[data-id="${noChoices._id}"] .inst-opts`);
        input?.classList.add('err');
        input?.focus();
      }, 30);
      return `Add the choices for "${noChoices.label.trim()}", separated by commas`;
    }
    return null;
  }

  function addField(type = 'text', label = '', required = false) {
    if (S.detFields.length >= MAX_FIELDS) { toast(`Up to ${MAX_FIELDS} fields`, 'error'); return; }
    S.detFields.push({ _id: ++S.seq, key: null, type, label, required, options: '' });
    renderFieldRows();
    if (!label) setTimeout(() => [...document.querySelectorAll('#prod-inst-fields-list input[data-k="label"]')].pop()?.focus(), 20);
  }

  // ── Rendering: right side (live preview) ──────────────────────────────────
  function renderPreview() {
    const price = currentPrice();
    const s = readSettings();
    const tabs = el('prod-inst-summary');
    const wrap = el('prod-inst-table-wrap');
    const u = unit();
    el('prod-inst-price-note').textContent = price > 0 ? `Selling price ${cur(price)}` : '';

    if (!(price > 0)) {
      tabs.innerHTML = '';
      wrap.innerHTML = '<div class="inst-empty"><i class="fa fa-tag"></i>Enter a selling price in Pricing &amp; Stock<br>to see what the customer pays.</div>';
      return;
    }
    if (!S.plans.length) {
      tabs.innerHTML = '';
      wrap.innerHTML = '<div class="inst-empty"><i class="fa fa-calendar-plus"></i>Pick a plan length on the left, for example 6 or 12 months.</div>';
      return;
    }
    if (downProblem(price, s)) {
      tabs.innerHTML = '';
      wrap.innerHTML = '<div class="inst-empty"><i class="fa fa-triangle-exclamation"></i>Fix the down payment on the left<br>to see what the customer pays.</div>';
      return;
    }
    if (!S.plans.includes(S.selected)) S.selected = S.plans[0];

    tabs.innerHTML = S.plans.map(n => {
      const sc = buildSchedule(price, s, n);
      return `<button type="button" class="inst-pv-tab${n === S.selected ? ' on' : ''}" data-plan="${n}">
        <span>${esc(planLabel(n))}</span><b>${esc(num(sc.per_installment))}<small style="font-weight:500;font-size:11px"> /${esc(u.per)}</small></b>
      </button>`;
    }).join('');

    const sc = buildSchedule(price, s, S.selected);
    const interestLabel = s.interest_enabled
      ? `Interest (${s.interest_type === 'flat' ? cur(s.interest_value) : `${trimNum(s.interest_value)}%`}${s.interest_basis === 'installment' ? ` per ${u.per}` : ''})`
      : 'Interest';

    const downRow = sc.down_payment > 0 ? `<tr class="down">
        <td>At sale (down payment)</td><td>${esc(num(sc.down_payment))}</td><td>-</td><td class="pay">${esc(num(sc.down_payment))}</td><td>${esc(num(r2(sc.total_payable - sc.down_payment)))}</td>
      </tr>` : '';
    const rows = downRow + sc.rows.map((r, i) => `<tr class="${i === sc.rows.length - 1 ? 'last' : ''}">
        <td>${esc(u.one.charAt(0).toUpperCase() + u.one.slice(1))} ${r.no}</td>
        <td>${esc(num(r.principal))}</td>
        <td>${esc(num(r.interest))}</td>
        <td class="pay">${esc(num(r.amount))}</td>
        <td>${r.balance > 0 ? esc(num(r.balance)) : '<i class="fa fa-circle-check"></i> Paid'}</td>
      </tr>`).join('');

    wrap.innerHTML = `
      <div class="inst-hero">
        <div class="inst-hero-top">${sc.down_payment > 0 ? `${esc(cur(sc.down_payment))} now, then` : 'Customer pays'}</div>
        <div class="inst-hero-amt">${esc(cur(sc.per_installment))} <small>/ ${esc(u.per)}</small></div>
        <div class="inst-hero-sub">for ${esc(planLabel(sc.installments))} - total ${esc(cur(sc.total_payable))}</div>
      </div>
      <div class="inst-break">
        <div><span>Selling price</span><b>${esc(num(sc.price))}</b></div>
        ${sc.down_payment > 0 ? `<div class="minus"><span>Down payment (at sale)</span><b>- ${esc(num(sc.down_payment))}</b></div>
        <div><span>Paid in installments</span><b>${esc(num(sc.financed))}</b></div>` : ''}
        <div class="plus"><span>${esc(interestLabel)}</span><b>${sc.total_interest > 0 ? `+ ${esc(num(sc.total_interest))}` : 'None'}</b></div>
        <div class="total"><span>Customer pays in total</span><b>${esc(cur(sc.total_payable))}</b></div>
      </div>
      <div class="inst-sched-hd"><span>Payment schedule</span><span>${sc.installments} payments${sc.down_payment > 0 ? ' + down payment' : ''}</span></div>
      <div class="inst-table-wrap">
        <table class="inst-table">
          <thead><tr><th>Due</th><th>Installment</th><th>Interest</th><th>Payment</th><th>Balance</th></tr></thead>
          <tbody>${rows}</tbody>
          <tfoot><tr><td>Total</td><td>${esc(num(sc.price))}</td><td>${esc(num(sc.total_interest))}</td><td>${esc(num(sc.total_payable))}</td><td></td></tr></tfoot>
        </table>
      </div>`;
  }

  function render() {
    $$('#prod-inst-pane .inst-cur').forEach(b => { b.textContent = currency() || 'Amt'; });
    renderPlans();
    renderDown();
    renderInterest();
    renderDetails();
    renderPreview();
  }

  function addPlan(n) {
    n = parseInt(n, 10);
    if (!(n >= 1 && n <= MAX_INSTALLMENTS)) { toast(`Enter a number of installments from 1 to ${MAX_INSTALLMENTS}`, 'error'); return false; }
    if (S.plans.includes(n)) { S.selected = n; render(); return true; }
    if (S.plans.length >= MAX_PLANS) { toast(`Up to ${MAX_PLANS} plans per product`, 'error'); return false; }
    S.plans = [...S.plans, n].sort((a, b) => a - b);
    S.selected = n;
    S.touched = true;
    render();
    return true;
  }

  function segClick(id, fn) {
    el(id)?.addEventListener('click', e => {
      const b = e.target.closest('button[data-val]');
      if (b) { fn(b.dataset.val); render(); }
    });
  }

  function presetClick(boxId, inputId) {
    el(boxId)?.addEventListener('click', e => {
      const b = e.target.closest('button[data-v]');
      if (!b) return;
      el(inputId).value = b.dataset.v;
      render();
    });
  }

  // ── Events ────────────────────────────────────────────────────────────────
  el('prod-f-installment')?.addEventListener('change', syncTab);

  segClick('prod-inst-frequency', v => { S.frequency = v; });
  el('prod-inst-plans')?.addEventListener('click', e => {
    const b = e.target.closest('button[data-n]');
    if (!b) return;
    const n = parseInt(b.dataset.n, 10);
    S.touched = true;
    if (S.plans.includes(n)) {
      S.plans = S.plans.filter(x => x !== n);
      render();
    } else {
      addPlan(n);
    }
  });
  const planInput = el('prod-inst-plan-input');
  const addFromInput = () => { if (planInput.value && addPlan(planInput.value)) planInput.value = ''; };
  el('prod-inst-plan-add')?.addEventListener('click', addFromInput);
  planInput?.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); addFromInput(); } });

  el('prod-inst-down-on')?.addEventListener('change', () => { render(); if (downOn()) el('prod-inst-down-value')?.focus(); });
  el('prod-inst-down-value')?.addEventListener('input', render);
  // Switching % <-> amount keeps the same down payment: 20% of 300,000 becomes 60,000 and back
  segClick('prod-inst-down-type', v => {
    if (v === S.downType) return;
    const input = el('prod-inst-down-value');
    const val = parseFloat(input?.value);
    const price = currentPrice();
    // Switching straight back (value not edited) restores what was typed, so 20000 stays 20000
    const swap = S.downSwap;
    if (input && swap && swap.to === S.downType && swap.from === v && input.value === swap.shown) {
      input.value = swap.typed;
      S.downSwap = null;
    } else if (input && val > 0 && price > 0) {
      let next = null;
      if (v === 'flat' && val < 100) next = trimNum(r2(price * val / 100));
      else if (v === 'percentage' && val < price) next = trimNum(val / price * 100);
      if (next !== null) {
        S.downSwap = { from: S.downType, to: v, typed: input.value, shown: next };
        input.value = next;
      }
    }
    S.downType = v;
  });
  presetClick('prod-inst-down-presets', 'prod-inst-down-value');

  el('prod-inst-interest-on')?.addEventListener('change', () => { render(); if (interestOn()) el('prod-inst-interest-value')?.focus(); });
  el('prod-inst-interest-value')?.addEventListener('input', render);
  segClick('prod-inst-interest-type', v => { S.interestType = v; });
  segClick('prod-inst-interest-basis', v => { S.interestBasis = v; });
  presetClick('prod-inst-interest-presets', 'prod-inst-interest-value');

  // Step 4: customer details
  el('prod-inst-details-on')?.addEventListener('change', () => {
    renderDetails();
  });
  segClick('prod-inst-details-source', v => { S.detSource = v; });
  el('prod-inst-details-form')?.addEventListener('click', e => {
    const b = e.target.closest('[data-act]');
    if (!b) return;
    if (b.dataset.act === 'manage') {
      window.CustomForms?.open?.();
    } else if (b.dataset.act === 'refresh') {
      S.forms = null;
      renderDetails();
    }
  });
  // Searchable form dropdown
  const formBox = el('prod-inst-details-form');
  formBox?.addEventListener('click', e => {
    if (e.target.closest('[data-act="dd-toggle"]')) { ddOpen(!S.ddOpen); return; }
    const item = e.target.closest('.inst-dd-item[data-id]');
    if (item) ddChoose(item.dataset.id);
  });
  formBox?.addEventListener('input', e => {
    if (!e.target.closest('.inst-dd-search')) return;
    S.ddActive = 0;
    renderDdList();
  });
  formBox?.addEventListener('keydown', e => {
    if (!S.ddOpen) {
      if (e.target.closest('.inst-dd-btn') && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) { e.preventDefault(); ddOpen(true); }
      return;
    }
    const items = ddMatches();
    if (e.key === 'Escape') {
      // Close only the dropdown, not the product window
      e.preventDefault(); e.stopPropagation();
      ddOpen(false);
      el('prod-inst-form-dd')?.querySelector('.inst-dd-btn')?.focus();
    } else if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      e.preventDefault();
      if (!items.length) return;
      S.ddActive = (S.ddActive + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
      renderDdList();
      document.querySelector('#prod-inst-form-dd .inst-dd-item.act')?.scrollIntoView({ block: 'nearest' });
    } else if (e.key === 'Enter') {
      e.preventDefault();
      if (items[S.ddActive]) ddChoose(items[S.ddActive].id);
    } else if (e.key === 'Tab') {
      ddOpen(false);
    }
  });
  document.addEventListener('mousedown', e => {
    if (S.ddOpen && !e.target.closest('#prod-inst-form-dd')) ddOpen(false);
  }, true);
  el('prod-inst-field-add')?.addEventListener('click', () => addField());
  const fieldsList = el('prod-inst-fields-list');
  const rowField = t => S.detFields.find(f => String(f._id) === t.closest('.inst-field')?.dataset.id);
  fieldsList?.addEventListener('click', e => {
    const sug = e.target.closest('button[data-sug]');
    if (sug) {
      const [type, label, req] = FIELD_SUGGESTIONS[+sug.dataset.sug];
      addField(type, label, req);
      return;
    }
    if (!e.target.closest('[data-act="rm"]')) return;
    const f = rowField(e.target);
    S.detFields = S.detFields.filter(x => x !== f);
    renderFieldRows();
  });
  fieldsList?.addEventListener('input', e => {
    const f = rowField(e.target);
    const k = e.target.dataset.k;
    if (!f || !k) return;
    if (k === 'label' || k === 'options') { f[k] = e.target.value; e.target.classList.remove('err'); }
  });
  fieldsList?.addEventListener('change', e => {
    const f = rowField(e.target);
    const k = e.target.dataset.k;
    if (!f || !k) return;
    if (k === 'required') f.required = e.target.checked;
    if (k === 'type') {
      f.type = e.target.value;
      renderFieldRows(); // shows or hides the choices box
      if (CHOICE_TYPES.includes(f.type)) fieldsList.querySelector(`.inst-field[data-id="${f._id}"] .inst-opts`)?.focus();
    }
  });
  // Forms edited in Custom Form Manager while the product is open: reload when the tab is shown again
  el('prod-tab-installment')?.addEventListener('click', () => { if (detailsOn() && S.detSource === 'form' && S.forms) loadForms(true); });

  el('prod-inst-summary')?.addEventListener('click', e => {
    const b = e.target.closest('.inst-pv-tab[data-plan]');
    if (!b) return;
    S.selected = parseInt(b.dataset.plan, 10);
    render();
  });
  // Price edits on Pricing & Stock, and opening the tab, refresh the preview
  el('prod-f-price')?.addEventListener('input', () => { if (isOn()) render(); });
  el('prod-tab-installment')?.addEventListener('click', render);

  // ── Public API (called from app.js _prodOpenModal / _prodSave) ────────────
  window.Installments = {
    buildSchedule,

    onProductModalOpen(p) {
      const loaded = !!(p && p.is_installment);
      const st = (loaded && p.installment_settings) || {};
      el('prod-f-installment').checked = loaded;
      el('prod-inst-down-on').checked = !!st.down_payment_enabled;
      el('prod-inst-down-value').value = st.down_payment_enabled && st.down_payment_value ? trimNum(st.down_payment_value) : '';
      el('prod-inst-interest-on').checked = !!st.interest_enabled;
      el('prod-inst-interest-value').value = st.interest_enabled && st.interest_value ? trimNum(st.interest_value) : '';
      el('prod-inst-plan-input').value = '';
      S.downType = st.down_payment_type === 'flat' ? 'flat' : 'percentage';
      S.interestType = st.interest_type === 'flat' ? 'flat' : 'percentage';
      S.interestBasis = st.interest_basis === 'installment' ? 'installment' : 'plan';
      S.frequency = UNITS[st.frequency] ? st.frequency : 'monthly';
      S.plans = Array.isArray(st.plans)
        ? [...new Set(st.plans.map(x => parseInt(x && typeof x === 'object' ? x.installments : x, 10)).filter(n => n >= 1))].sort((a, b) => a - b)
        : [];
      S.selected = S.plans[0] ?? null;
      S.touched = loaded;
      const cd = (st.customer_details && typeof st.customer_details === 'object') ? st.customer_details : {};
      el('prod-inst-details-on').checked = !!cd.enabled;
      S.detSource = cd.source === 'fields' ? 'fields' : 'form';
      S.detFormId = cd.form_id || null;
      S.detFields = (Array.isArray(cd.fields) ? cd.fields : []).map(f => ({
        _id: ++S.seq,
        key: f.key || null,
        type: FIELD_TYPES.some(([v]) => v === f.type) ? f.type : 'text',
        label: String(f.label || ''),
        required: !!f.required,
        options: Array.isArray(f.options) ? f.options.join(', ') : '',
      }));
      S.forms = null; // fetched again when step 4 is shown
      syncTab();
      render();
    },

    /** First problem that blocks saving, or null. Opens the tab when there is one. */
    formProblem() {
      if (!isOn()) return null;
      const s = readSettings();
      const price = currentPrice();
      let msg = null;
      if (!S.plans.length) msg = 'Pick at least one installment plan in the Installment tab';
      else if (s.down_payment_enabled && !(s.down_payment_value > 0)) msg = 'Enter the down payment, or turn the down payment off';
      else if (s.down_payment_enabled && s.down_payment_type === 'percentage' && s.down_payment_value >= 100) msg = 'The down payment percentage must be less than 100';
      else if (s.down_payment_enabled && s.down_payment_type === 'flat' && price > 0 && s.down_payment_value >= price) msg = 'The down payment must be less than the selling price';
      else if (s.interest_enabled && !(s.interest_value > 0)) msg = 'Enter the installment interest, or turn interest off';
      else if (s.interest_enabled && s.interest_type === 'percentage' && s.interest_value > 100) msg = 'The interest percentage cannot be more than 100';
      else msg = detailsProblem();
      if (msg) el('prod-tab-installment')?.click();
      return msg;
    },

    payload() {
      const on = isOn();
      return { is_installment: on, installment_settings: on ? readSettings() : null };
    },
  };
})();
