'use strict';

// Inventory > Print Setup: how purchase orders and GRNs print.
//
// The window is the Invoice Setup window (app.js, _isetup*) opened with kind 'po' or 'grn'.
// This file holds what is different for purchases: the saved setups, the switch between the
// two documents, the Show / hide list, the sample data and the page itself.
//
// A document whose setup was never saved still prints from print-po.html / print-grn.html,
// so nobody's prints change until they save a design here.
const PurchasePrint = (() => {
  const KINDS = {
    po: {
      doc: 'Purchase Order', icon: 'fa-file-invoice', accent: '#0ea5e9', dateLabel: 'Order date',
      show: [['sku', 'SKU'], ['prices', 'Prices and totals'], ['delivery', 'Expected delivery'], ['reference', 'Reference'], ['notes', 'Notes']],
      intro: 'Add order terms, a note or signatures to every purchase order.',
      signs: ['Prepared By', 'Approved By'],
      terms: { name: 'Order terms', sub: 'Delivery, rules', title: 'Order Terms', html: '<ul><li>Please write the purchase order number on your invoice and delivery note.</li><li>Tell us before the delivery if an item is not available.</li></ul>' },
    },
    grn: {
      doc: 'Goods Receive Note', icon: 'fa-truck-ramp-box', accent: '#10b981', dateLabel: 'Received date',
      show: [['sku', 'SKU'], ['prices', 'Prices and totals'], ['payments', 'Payments'], ['expenses', 'Extra expenses'], ['reference', 'PO number and reference'], ['notes', 'Notes']],
      intro: 'Add a receiving note or signatures to every GRN.',
      signs: ['Received By', 'Checked By'],
      terms: { name: 'Receiving note', sub: 'Condition, checks', title: 'Receiving Note', html: '<p>The goods above were counted and received in good condition.</p>' },
    },
  };
  const isKind = k => Object.prototype.hasOwnProperty.call(KINDS, k);

  // ── Saved setups ─────────────────────────────────────────────────────────
  // The server copy belongs to the business. The copy in this computer's config is for
  // printing offline, tagged with its business so another business never prints with it.
  async function pull() {
    const bizId = state.config?.business_id ?? null;
    let res = null;
    try { res = await API.purchasePrintSetup(); } catch (_) { /* offline */ }
    if (res?.status === 200 && res.body?.data?.po) return remember(res.body.data, bizId);
    if (state.config?.purchase_print_setup && state.config.purchase_print_setup.business_id !== bizId) return remember(null, bizId);
  }

  async function remember(data, bizId = state.config?.business_id ?? null) {
    const update = { purchase_print_setup: data ? { business_id: bizId, po: data.po, grn: data.grn } : null };
    if (state.config) Object.assign(state.config, update);
    await window.electronAPI.setConfig(update);
  }

  const stored = kind => state.config?.purchase_print_setup?.[kind] || null;

  // Server shape → the shape the Invoice Setup code works with
  function toCfg(kind, s) {
    const d = s || {};
    const show = {};
    KINDS[kind].show.forEach(([k]) => { show[k] = d.show?.[k] !== false; });
    return {
      template:    d.template || 'current',
      color:       d.color || '',
      printer:     d.paper === 'a5' ? 'laser_a5' : 'laser_a4',
      paper:       d.paper || 'a4',
      orientation: d.orientation || 'portrait',
      mgTop: d.mg_top ?? 14, mgBot: d.mg_bot ?? 14, mgLeft: d.mg_left ?? 14, mgRight: d.mg_right ?? 14,
      hdrLayout:   d.hdr_layout || 'num-left',
      logoPos:     d.logo_pos || 'header',
      lhEnabled:   d.lh_enabled !== false,
      customHtml:  d.custom_html || '',
      customBlocks: Array.isArray(d.custom_blocks) ? d.custom_blocks : [],
      show,
    };
  }

  // ── Templates ────────────────────────────────────────────────────────────
  function templates(kind) {
    const a = KINDS[kind].accent;
    return [
      { id: 'current', name: 'Current design', desc: `The ${kind === 'po' ? 'purchase order' : 'GRN'} design you print now`, swatch: a, accent: a },
      ...INV_TEMPLATES,
    ];
  }

  function resolveTpl(kind, id, color) {
    const list = templates(kind);
    const t = list.find(x => x.id === id) || list[0];
    return color ? { ...t, accent: color } : t;
  }

  // ── Document data ────────────────────────────────────────────────────────
  // One neutral shape for both documents; every string in it is already escaped.
  const num = v => parseFloat(v) || 0;
  const qtyText = v => { const q = num(v); return q % 1 === 0 ? String(Math.round(q)) : q.toFixed(3).replace(/\.?0+$/, ''); };
  const niceDate = v => (v ? escHtml(_icdFmtDate(v)) : '-');

  function readDoc(kind, d, cfg, cols) {
    const show  = cfg.show;
    const money = v => escHtml(formatMoney(num(v)));
    const items = d.items || [];
    const grn   = kind === 'grn';
    const sku   = show.sku && items.some(it => it.sku);
    const qtyOf = it => (grn ? it.quantity_received : it.quantity);

    // [header, width (empty = the rest), class, cell]
    const columns = [
      ['#', 28, 'n', (it, i) => i + 1],
      ['Product', '', 'b', it => escHtml(it.product_name || '-')],
      sku && ['SKU', 90, 'm', it => escHtml(it.sku || '-')],
      ['Qty', 52, 'r', it => qtyText(qtyOf(it))],
      grn && cols['unit-in-case'] && ['Unit/Case', 58, 'r', it => escHtml(String(it.units_per_case ?? '-'))],
      grn && cols.uom && ['UOM', 50, '', it => escHtml(it.uom || '-')],
      show.prices && ['Unit Cost', 92, 'r', it => money(it.unit_cost)],
      show.prices && grn && cols.discount && ['Disc %', 52, 'r', it => (num(it.discount_percent) > 0 ? `${num(it.discount_percent)}%` : '-')],
    ].filter(Boolean);
    if (show.prices && grn && cols['net-gross']) {
      const gross = it => num(it.quantity_received) * num(it.unit_cost);
      columns.push(['Gross', 92, 'r', it => money(gross(it))]);
      columns.push(['Net', 92, 'r b', it => money(gross(it) * (1 - num(it.discount_percent) / 100))]);
    } else if (show.prices) {
      columns.push(['Total', 98, 'r b', it => money(it.line_total)]);
    }

    const totals = []; // [label, value, colour]
    let grand, after = [];
    if (!show.prices) {
      grand = ['Total Quantity', qtyText(items.reduce((s, it) => s + num(qtyOf(it)), 0))];
    } else {
      const sub = num(d.subtotal || d.total);
      const exp = grn ? (d.expense_lines || []) : [];
      // With the expenses hidden, a subtotal that does not add up to the total only confuses
      if (!exp.length || show.expenses) totals.push(['Subtotal', money(sub)]);
      if (show.expenses) {
        exp.forEach(e => {
          const pct = e.type === 'pct';
          totals.push([`${escHtml(e.name)}${pct ? ` (${num(e.value)}%)` : ''}`, `+${money(pct ? sub * num(e.value) / 100 : e.value)}`]);
        });
      }
      if (grn && num(d.returned_total) > 0) totals.push(['Returned to supplier', `-${money(d.returned_total)}`, '#ef4444']);
      grand = ['Total', money(d.total)];
      if (grn && show.payments && d.payment_method !== 'credit') {
        after.push(['Amount Paid', money(d.amount_paid), '#15803d']);
        if (num(d.amount_outstanding) > 0) after.push(['Outstanding', money(d.amount_outstanding), '#b91c1c']);
      }
    }

    const party = [];
    let meta, status, statusLabel, date;
    if (grn) {
      status = d.payment_method === 'credit' ? 'credit' : (d.payment_status || 'unpaid');
      statusLabel = d.payment_status_label || status;
      date = d.received_date;
      [d.supplier_contact_name, d.supplier_phone, d.supplier_email].forEach(v => { if (v) party.push(escHtml(v)); });
      if (show.reference && d.po_number) party.push(`PO: ${escHtml(d.po_number)}`);
      if (show.reference && d.reference) party.push(`Ref: ${escHtml(d.reference)}`);
      meta = [['Received Date', niceDate(date)]];
      if (show.prices && show.payments) {
        const method = String(d.payment_method || '-').replace(/\b\w/g, c => c.toUpperCase());
        meta.push(['Payment Method', escHtml(method)], ['Payment Status', escHtml(statusLabel), 'status']);
        if (d.payment_method === 'credit' && d.payment_terms_days) meta.push(['Payment Terms', `${escHtml(String(d.payment_terms_days))} days`]);
        if (d.payment_method === 'credit' && d.payment_due_date) meta.push(['Due Date', niceDate(d.payment_due_date)]);
      } else {
        status = statusLabel = ''; // the status of a GRN is about its payment
      }
    } else {
      status = d.status || 'draft';
      statusLabel = d.status_label || status;
      date = d.purchase_date;
      if (show.reference && d.reference) party.push(`Ref: ${escHtml(d.reference)}`);
      meta = [['Order Date', niceDate(date)]];
      if (show.delivery) meta.push(['Expected Delivery', niceDate(d.expected_delivery_date)]);
      meta.push(['Status', escHtml(statusLabel), 'status']);
    }

    return {
      doc: KINDS[kind].doc,
      number: escHtml((grn ? d.grn_number : d.po_number) || ''),
      rawDate: date,
      date: niceDate(date),
      status, statusLabel: escHtml(statusLabel),
      party: { name: escHtml(d.supplier_name || 'No supplier'), lines: party },
      meta, columns, items, totals, grand, after,
      payments: grn && show.prices && show.payments
        ? (d.payments || []).map(p => [niceDate(p.date), escHtml(p.account || (p.is_expense ? 'Business Expense' : '-')), money(p.amount)]) : [],
      notes: show.notes && d.notes ? escHtml(d.notes) : '',
    };
  }

  const STATUS_COLORS = { // [text, tint]
    draft: ['#475569', '#f1f5f9'], ordered: ['#1d4ed8', '#dbeafe'], partially_received: ['#b45309', '#fef3c7'],
    received: ['#15803d', '#dcfce7'], cancelled: ['#b91c1c', '#fee2e2'],
    paid_full: ['#15803d', '#dcfce7'], partial: ['#b45309', '#fef3c7'], unpaid: ['#b91c1c', '#fee2e2'], credit: ['#6d28d9', '#ede9fe'],
  };
  const statusColor = s => STATUS_COLORS[s] || ['#64748b', '#f1f5f9'];

  // ── The page ─────────────────────────────────────────────────────────────
  // Header class names (.top .banner .topbar .hdr-top / .it .in) and the order table → totals
  // → .ft are what _isetupHdrCss and _icdInject (Extra Sections) look for. Keep them.
  const BASE_CSS = `*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
body{font-family:Inter,Arial,sans-serif;font-size:12px;color:#0f172a;background:#fff}
.pg{position:relative;z-index:0}
table{width:100%;border-collapse:collapse;margin-bottom:20px}
thead th{font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;text-align:left;padding:8px 9px}
tbody td{font-size:11px;padding:8px 9px;border-bottom:1px solid #e2e8f0;overflow-wrap:anywhere}
tr{page-break-inside:avoid;break-inside:avoid}
th.r,td.r{text-align:right}td.r{white-space:nowrap}th.n,td.n{text-align:center}td.n,td.m{color:#94a3b8;font-size:10px}td.b{font-weight:700}
.lb{font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:.1em;color:#94a3b8;margin-bottom:5px}
.pn{font-size:14px;font-weight:800}.pl{font-size:11px;color:#64748b;margin-top:3px;line-height:1.45}
.bot{display:grid;grid-template-columns:1fr 44%;gap:20px;page-break-inside:avoid;break-inside:avoid}
.nt{font-size:11px;color:#64748b;line-height:1.55;white-space:pre-wrap;overflow-wrap:anywhere}
.nb{padding:12px 13px;border:1px solid #e2e8f0;border-radius:6px;background:#f8fafc;align-self:start}
.tr{display:flex;justify-content:space-between;gap:12px;font-size:11px;padding:5px 0;border-bottom:1px solid #f1f5f9;color:#475569}
.tr:last-child{border-bottom:none}
.dr{display:flex;justify-content:space-between;gap:16px;font-size:11px;padding:5px 0;border-bottom:1px dashed #e2e8f0}
.dr:last-child{border-bottom:none}.dk{color:#94a3b8}.dv{font-weight:700}
.meta{display:grid;grid-template-columns:1fr 230px;gap:24px;margin-bottom:22px}
.pay{margin-top:18px;page-break-inside:avoid;break-inside:avoid}.pay table{margin-bottom:0}
.pay thead th{background:#f8fafc !important;color:#475569 !important;border-bottom:1px solid #e2e8f0 !important;padding:6px 9px}
.ft{margin-top:22px;padding-top:10px;border-top:1px solid #e2e8f0;display:flex;justify-content:space-between;font-size:10px;color:#94a3b8}
`;

  function buildDoc(kind, d, cfg, lhData, cols) {
    if (cfg.template === 'custom' && (cfg.customHtml || '').trim()) return _qtplRender(cfg.customHtml, tplData(kind, d, cfg), cfg);
    const tpl  = resolveTpl(kind, cfg.template, cfg.color);
    const a    = tpl.accent;
    const v    = readDoc(kind, d, cfg, cols || {});
    const geom = _isetupGeom(cfg);
    const small = geom.wPx < 650; // A5 portrait
    let mg = { top: cfg.mgTop, bot: cfg.mgBot, left: cfg.mgLeft, right: cfg.mgRight };
    const biz  = escHtml(state.receiptSettings?.business_name || 'Your Business');
    const addr = escHtml(state.receiptSettings?.receipt_address_line || '');

    // Letterhead: the current design keeps it behind the whole page, as it prints today;
    // the others put its top part above the document, like invoices do.
    const lhUrl  = lhData && typeof lhData === 'object' ? lhData.dataUrl : lhData;
    const behind = !!lhUrl && tpl.id === 'current' && cfg.logoPos === 'header';
    const lh = behind ? { banner: '', corner: '' } : _isetupLhHtml(lhUrl, lhData?.contentHeight || 0, cfg.logoPos, geom, mg);
    if (lh.banner) mg = _isetupMgUnderBanner(mg);
    const px = mm => mm * INV_MM_PX;
    const padTop = behind ? Math.max(px(mg.top), Math.round(geom.hPx * 0.18)) : px(mg.top);
    const padBot = behind ? Math.max(px(mg.bot), Math.round(geom.hPx * 0.09)) : px(mg.bot);
    const pad  = `padding:${padTop}px ${mg.right}mm ${padBot}px ${mg.left}mm`;
    const side = `padding-left:${mg.left}mm;padding-right:${mg.right}mm`;
    const minH = lh.banner ? '' : `min-height:${geom.hPx - 2}px;`;
    const bizHtml = (n, i) => (lh.banner ? '' : `<div class="${n}">${biz}</div><div class="${i}">${addr}</div>`);

    // Many GRN columns on a narrow page: tighter cells, so the product name keeps its room
    const tight = v.columns.length > 7 && geom.wPx < 1000;
    const colW  = w => Math.round(w * (tight ? (small ? 0.6 : 0.74) : small ? 0.82 : 1));
    const th = v.columns.map(([h, w, c]) => `<th class="${c.split(' ')[0] === 'b' ? '' : c.split(' ')[0]}"${w ? ` style="width:${colW(w)}px"` : ''}>${h}</th>`).join('');
    const trs = v.items.map((it, i) => `<tr>${v.columns.map(([, , c, cell]) => `<td class="${c}">${cell(it, i)}</td>`).join('')}</tr>`).join('\n')
      || `<tr><td colspan="${v.columns.length}" style="text-align:center;color:#94a3b8">No items</td></tr>`;
    const table = `<table><thead><tr>${th}</tr></thead><tbody>\n${trs}\n</tbody></table>`;

    const line = ([l, val, c]) => `<div class="tr"${c ? ` style="color:${c}"` : ''}><span>${l}</span><span>${val}</span></div>`;
    const totals = `${v.totals.map(line).join('')}<div class="tr gr"><span>${v.grand[0]}</span><span>${v.grand[1]}</span></div>${v.after.map(line).join('')}`;
    const notes  = v.notes ? `<div class="nb"><div class="lb">Notes</div><div class="nt">${v.notes}</div></div>` : '<div></div>';
    const bottom = `<div class="bot">${notes}<div class="tc">${totals}</div></div>`;
    const pays   = v.payments.length ? `<div class="pay"><div class="lb">Payment History</div><table><thead><tr><th>Date</th><th>Account</th><th class="r">Amount</th></tr></thead><tbody>${
      v.payments.map(p => `<tr><td>${p[0]}</td><td>${p[1]}</td><td class="r b">${p[2]}</td></tr>`).join('')}</tbody></table></div>` : '';
    const party  = `<div class="lb">Supplier</div><div class="pn">${v.party.name}</div>${v.party.lines.map(l => `<div class="pl">${l}</div>`).join('')}`;
    const [sText, sTint] = statusColor(v.status);
    const metaVal = m => (m[2] === 'status' ? `<span style="color:${sText}">${m[1]}</span>` : m[1]);
    const metaRows = v.meta.map(m => `<div class="dr"><span class="dk">${m[0]}</span><span class="dv">${metaVal(m)}</span></div>`).join('');
    const foot = `<div class="ft"><span>${v.number} · ${v.doc}</span><span>${biz}</span></div>`;

    const page = (css, body) => `<!DOCTYPE html><html><head><meta charset="UTF-8"><title>${v.doc} ${v.number}</title><style>
${BASE_CSS}.pg{width:${geom.wPx}px}
${css}
${small ? '.meta{grid-template-columns:1fr 175px;gap:14px}.bot{grid-template-columns:1fr 50%;gap:12px}thead th,tbody td{padding-left:5px;padding-right:5px}' : ''}
${tight ? `thead th{font-size:${small ? 6.5 : 8}px;letter-spacing:.02em}tbody td{font-size:${small ? 7.5 : 9.5}px}thead th,tbody td{padding-left:${small ? 2 : 4}px;padding-right:${small ? 2 : 4}px}` : ''}
${_isetupHdrCss(cfg.hdrLayout)}${_isetupPageAtCss(geom)}</style></head><body>${lh.banner}<div class="pg">${lh.corner}
${body}
</div></body></html>`;

    if (tpl.id === 'classic') {
      return page(`.pg{${pad}}
.top{display:flex;justify-content:space-between;align-items:flex-start;gap:24px;padding-bottom:18px;border-bottom:2.5px solid ${a};margin-bottom:22px}
.bn{font-size:20px;font-weight:900;color:${a}}.bi{font-size:10px;color:#64748b;margin-top:5px;line-height:1.6}
.it{font-size:${small ? 17 : 25}px;font-weight:900;text-transform:uppercase;color:${a};text-align:right;line-height:1.15}
.in{font-size:12px;color:#64748b;text-align:right;margin-top:4px}
thead th{background:${a};color:#fff}tbody tr:nth-child(even) td{background:#f8fafc}
.gr{font-size:15px;font-weight:900;color:#0f172a;border-top:2.5px solid ${a};margin-top:4px;padding-top:9px}.gr span:last-child{color:${a}}`,
      `<div class="top"><div>${bizHtml('bn', 'bi')}</div><div><div class="it">${v.doc}</div><div class="in">${v.number} · ${v.date}</div></div></div>
<div class="meta"><div>${party}</div><div>${metaRows}</div></div>
${table}
${bottom}
${pays}
${foot}`);
    }

    if (tpl.id === 'bold') {
      return page(`.pg{${minH}display:flex;flex-direction:column}
.banner{background:${a};padding-top:26px;padding-bottom:24px;${side};display:flex;justify-content:space-between;align-items:flex-end;gap:24px}
.b-biz{font-size:20px;font-weight:900;color:#fff}.b-addr{font-size:10px;color:rgba(255,255,255,.75);margin-top:4px;line-height:1.5}
.b-num{font-size:${small ? 20 : 30}px;font-weight:900;color:#fff;letter-spacing:-.02em;line-height:1.05;text-align:right}
.b-lbl{font-size:10px;color:rgba(255,255,255,.75);text-transform:uppercase;letter-spacing:.15em;font-weight:700;margin-bottom:4px;text-align:right}
.body{padding-top:22px;padding-bottom:${mg.bot}mm;${side};flex:1}
.cards{display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-bottom:20px}.card{padding:12px 15px;border:1.5px solid #e2e8f0;border-radius:7px}
thead th{color:#64748b;border-bottom:2px solid ${a}}
.nb,.tc{border:1.5px solid #e2e8f0;border-radius:7px}.tc{overflow:hidden;align-self:start}.tc .tr{padding:8px 13px}
.gr{background:${a};font-weight:900;font-size:14px;color:#fff}`,
      `<div class="banner"><div>${bizHtml('b-biz', 'b-addr')}</div><div><div class="b-lbl">${v.doc}</div><div class="b-num">${v.number}</div></div></div>
<div class="body">
<div class="cards"><div class="card">${party}</div><div class="card"><div class="lb">${kind === 'po' ? 'Order' : 'Receipt'} Details</div>${metaRows}</div></div>
${table}
${bottom}
${pays}
</div>`);
    }

    if (tpl.id === 'minimal') {
      // The default grey only tints the rule; a colour the user picked also colours the title
      return page(`.pg{${pad}}
.top{display:flex;justify-content:space-between;align-items:flex-start;gap:24px;margin-bottom:22px}
.bn{font-size:18px;font-weight:700;font-family:Georgia,serif}.bi{font-size:10px;color:#6b7280;margin-top:5px;line-height:1.7}
.inv-word{font-size:${small ? 20 : 30}px;font-weight:700;font-family:Georgia,serif;color:${cfg.color ? a : '#9ca3af'};line-height:1.1;text-align:right;letter-spacing:-.01em}
.inv-ref{font-size:11px;color:#6b7280;text-align:right;margin-top:5px}
.rule{height:1.5px;background:${a};margin-bottom:20px}
.pn{font-family:Georgia,serif;font-size:15px;font-weight:700}.dr{border-bottom:none;padding:3px 0}
thead th{color:#9ca3af;font-size:8px;letter-spacing:.14em;border-bottom:1.5px solid ${a};padding-left:4px;padding-right:4px}tbody td{padding-left:4px;padding-right:4px}
.nb{border:none;border-top:1px solid #e5e7eb;border-radius:0;background:none;padding:10px 0 0}.tr{border-bottom:none}
.gr{font-size:16px;font-weight:700;font-family:Georgia,serif;color:#1a1a1a;border-top:1.5px solid ${a};margin-top:4px;padding-top:8px}`,
      `<div class="top"><div>${bizHtml('bn', 'bi')}</div><div><div class="inv-word">${v.doc}</div><div class="inv-ref">${v.number} / ${v.date}</div></div></div>
<div class="rule"></div>
<div class="meta"><div>${party}</div><div>${metaRows}</div></div>
${table}
${bottom}
${pays}
${foot}`);
    }

    if (tpl.id === 'compact') {
      return page(`.pg{${pad}}
.topbar{background:${a};border-radius:9px;padding:14px 18px;display:flex;justify-content:space-between;align-items:center;gap:24px;margin-bottom:16px}
.tb-biz{font-size:18px;font-weight:900;color:#fff}.tb-addr{font-size:10px;color:rgba(255,255,255,.75);margin-top:3px}
.tb-il{font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:.1em;color:rgba(255,255,255,.75);margin-bottom:3px;text-align:right}
.tb-in{font-size:${small ? 16 : 21}px;font-weight:900;color:#fff;text-align:right}
.grid4{display:grid;grid-template-columns:repeat(${small ? 2 : 3},1fr);gap:10px;margin-bottom:18px}
.gc{padding:10px 12px;border:1.5px solid #e2e8f0;border-radius:7px;border-left:3px solid ${a}}.gc.w{grid-column:1/-1}
.gc .lb{font-size:8px;margin-bottom:4px}.gcv{font-size:12px;font-weight:800}
thead th{color:${a};border-bottom:2px solid ${a};background:${a}14}tbody tr:nth-child(even) td{background:${a}08}
.nb,.tc{border:1.5px solid #e2e8f0;border-radius:7px}.tc{overflow:hidden;align-self:start}.tc .tr{padding:8px 12px}
.gr{background:${a};font-weight:900;font-size:14px;color:#fff}`,
      `<div class="topbar"><div>${bizHtml('tb-biz', 'tb-addr')}</div><div><div class="tb-il">${v.doc}</div><div class="tb-in">${v.number}</div></div></div>
<div class="grid4"><div class="gc w">${party}</div>${v.meta.map(m => `<div class="gc"><div class="lb">${m[0]}</div><div class="gcv">${metaVal(m)}</div></div>`).join('')}</div>
${table}
${bottom}
${pays}
${foot}`);
    }

    if (tpl.id === 'executive') {
      const dk = '#0f172a';
      return page(`.pg{${minH}display:flex;flex-direction:column}
.hdr{background:${dk};padding-top:28px;padding-bottom:24px;${side}}
.hdr-top{display:flex;justify-content:space-between;align-items:flex-start;gap:24px;margin-bottom:18px}
.biz-n{font-size:21px;font-weight:900;color:#fff}.biz-i{font-size:10px;color:rgba(255,255,255,.5);margin-top:5px;line-height:1.7}
.il{font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:.15em;color:${a};margin-bottom:5px;text-align:right}
.in{font-size:${small ? 18 : 26}px;font-weight:900;color:#fff;text-align:right}
.hdr-rule{height:1px;background:${a};opacity:.45;margin-bottom:16px}.hdr-meta{display:flex;flex-wrap:wrap;gap:10px 24px}
.hm{border-left:2px solid ${a};padding-left:12px}.hml{font-size:8px;font-weight:700;text-transform:uppercase;letter-spacing:.12em;color:rgba(255,255,255,.5);margin-bottom:3px}
.hmv{font-size:12px;font-weight:700;color:#fff}
.body{flex:1;padding-top:22px;padding-bottom:${mg.bot}mm;${side}}
.bt{margin-bottom:20px;padding:12px 15px;border:1px solid #e2e8f0;border-radius:6px;border-left:3px solid ${a}}
thead th{background:${dk};color:${a}}tbody tr:nth-child(even) td{background:#f8fafc}
.gr{font-size:15px;font-weight:900;color:${dk};border-top:2.5px solid ${a};margin-top:4px;padding-top:9px}`,
      `<div class="hdr"><div class="hdr-top"><div>${bizHtml('biz-n', 'biz-i')}</div><div><div class="il">${v.doc}</div><div class="in">${v.number}</div></div></div>
<div class="hdr-rule"></div><div class="hdr-meta">${v.meta.map(m => `<div class="hm"><div class="hml">${m[0]}</div><div class="hmv">${m[1]}</div></div>`).join('')}</div></div>
<div class="body">
<div class="bt">${party}</div>
${table}
${bottom}
${pays}
${foot}
</div>`);
    }

    // Current design: print-po.html / print-grn.html, with the options applied
    const badge = v.statusLabel ? `<span class="c-badge" style="color:${sText};background:${sTint}">${v.statusLabel}</span>` : '';
    const info = kind === 'po'
      ? `<div class="meta"><div>${party}</div><div>${metaRows}</div></div>`
      : `<div class="c-two"><div class="c-box">${party}</div><div class="c-box" style="text-align:right"><div class="lb">Received By</div><div class="pn">${biz}</div><div class="pl">${addr}</div></div></div>
<div class="c-grid">${v.meta.map(m => `<div class="c-cell"><div class="lb">${m[0]}</div><b>${m[1]}</b></div>`).join('')}</div>`;
    const dir = { 'num-right': 'row-reverse', 'num-center': 'column' }[cfg.hdrLayout] || 'row';
    return page(`.pg{${pad}${behind ? `;min-height:${geom.hPx - 2}px` : ''}}
.c-lh{position:absolute;top:0;left:0;width:${geom.wPx}px;height:${geom.hPx}px;z-index:-1;object-fit:fill}
.top{display:flex;flex-direction:${dir} !important;justify-content:space-between !important;align-items:${dir === 'column' ? 'center' : 'flex-start'};gap:8px !important;margin-bottom:22px;padding-bottom:16px;border-bottom:2px solid ${a}}
.c-num{font-size:22px;font-weight:800;color:${a};line-height:1.1}.c-type{font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.12em;color:#94a3b8;margin-top:4px}
.c-id{text-align:${{ row: 'left', 'row-reverse': 'right', column: 'center' }[dir]}}
.c-badge{font-size:10px;font-weight:700;padding:5px 12px;border-radius:6px;text-transform:uppercase;letter-spacing:.06em;margin-top:4px}
.meta{grid-template-columns:1fr 1fr}
.c-two{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:16px}.c-box{background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;padding:12px 14px}
.c-grid{display:grid;grid-template-columns:repeat(${Math.min(3, v.meta.length)},1fr);background:${a}0f;border:1px solid ${a}33;border-radius:6px;margin-bottom:18px}
.c-cell{padding:9px 12px;font-size:10px}.c-cell .lb{font-size:8px;color:${a};margin-bottom:3px}
thead th{color:#475569;background:${a}12}th,td{border:1px solid #e2e8f0 !important}tbody tr:nth-child(even) td{background:#f8fafc}
.nb{border:none;background:none;padding:0}
.gr{font-size:15px;font-weight:800;color:#0f172a;border-top:2px solid ${a};margin-top:4px;padding-top:10px}.gr span:last-child{color:${a}}`,
    `${behind ? `<img class="c-lh" src="${lhUrl}" alt="">` : ''}<div class="top"><div class="c-id"><div class="c-num">${v.number}</div><div class="c-type">${v.doc}</div></div>${badge}</div>
${info}
<div class="lb">${kind === 'po' ? 'Line Items' : 'Items Received'}</div>
${table}
${bottom}
${pays}`);
  }

  // ── Custom HTML ──────────────────────────────────────────────────────────
  // The engine is the one of Invoice Setup (app.js, _qtpl*); here are the fields of a
  // purchase order and a GRN. What is off in "Show on Print" arrives empty, so a custom
  // layout never prints prices the user has hidden.
  const MAX_HTML_BYTES = 64000; // PurchasePrintSetupService::MAX_HTML_BYTES

  function tplData(kind, d, cfg) {
    const show = cfg.show, grn = kind === 'grn', s = state.receiptSettings || {};
    const pay  = grn && show.prices && show.payments;
    const text = v => (v == null ? '' : String(v));
    const date = v => (v ? _icdFmtDate(v) : '');
    const amount = v => (show.prices ? _qtplNum(v) : '');
    const geom = _isetupGeom(cfg);
    const rows = d.items || [];
    const qtyOf = it => num(grn ? it.quantity_received : it.quantity);
    const sub = num(d.subtotal || d.total);
    const expenses = (grn && show.prices && show.expenses ? d.expense_lines || [] : []).map(e => {
      const pct = e.type === 'pct';
      return { name: text(e.name), rate: pct ? `${num(e.value)}%` : '', amount: _qtplNum(pct ? sub * num(e.value) / 100 : e.value) };
    });
    const payments = (pay ? d.payments || [] : []).map(p => ({
      date: date(p.date), account: text(p.account || (p.is_expense ? 'Business Expense' : '')), amount: _qtplNum(p.amount),
    }));
    const doc = KINDS[kind].doc;
    return {
      doc_title: doc, doc_title_upper: doc.toUpperCase(),
      is_purchase_order: !grn, is_grn: grn,
      number: text(grn ? d.grn_number : d.po_number),
      date: date(grn ? d.received_date : d.purchase_date),
      expected_delivery: !grn && show.delivery ? date(d.expected_delivery_date) : '',
      status: grn ? '' : text(d.status_label || d.status),
      reference: show.reference ? text(d.reference) : '',
      po_number: grn && show.reference ? text(d.po_number) : '',
      notes: show.notes ? text(d.notes) : '',
      supplier_name: text(d.supplier_name), supplier_contact: text(d.supplier_contact_name),
      supplier_address: text(d.supplier_address), supplier_phone: text(d.supplier_phone), supplier_email: text(d.supplier_email),
      business_name: s.business_name || 'Your Business', business_address: s.receipt_address_line || '',
      logo_url: s.business_logo_url || s.receipt_logo_url || '',
      accent: resolveTpl(kind, 'custom', cfg.color).accent,
      currency: state.currency || '',
      show_prices: show.prices, show_sku: show.sku,
      items: rows.map((it, i) => {
        const qty = qtyOf(it), gross = qty * num(it.unit_cost), disc = grn ? num(it.discount_percent) : 0;
        return {
          no: i + 1, no_padded: String(i + 1).padStart(2, '0'),
          name: text(it.product_name), sku: show.sku ? text(it.sku) : '', qty: qtyText(qty),
          uom: text(it.uom), units_per_case: text(it.units_per_case),
          unit_cost: amount(it.unit_cost), gross: amount(gross), net: amount(gross * (1 - disc / 100)),
          discount: show.prices && disc > 0 ? `${disc}%` : '', total: amount(it.line_total),
        };
      }),
      total_qty: qtyText(rows.reduce((t, it) => t + qtyOf(it), 0)),
      subtotal: amount(sub), total: amount(d.total),
      expenses, has_expenses: expenses.length > 0,
      returned: grn && show.prices && num(d.returned_total) > 0 ? _qtplNum(d.returned_total) : '',
      payment_method: pay ? text(d.payment_method).replace(/\b\w/g, c => c.toUpperCase()) : '',
      payment_status: pay ? text(d.payment_status_label || d.payment_status) : '',
      payment_terms: pay && d.payment_method === 'credit' && d.payment_terms_days ? `${d.payment_terms_days} days` : '',
      payment_due_date: pay && d.payment_method === 'credit' ? date(d.payment_due_date) : '',
      amount_paid: pay ? _qtplNum(d.amount_paid) : '',
      outstanding: pay && num(d.amount_outstanding) > 0 ? _qtplNum(d.amount_outstanding) : '',
      payments, has_payments: payments.length > 0,
      page_width_mm: geom.wMm, page_height_mm: geom.hMm || '',
      mg_top: cfg.mgTop, mg_bottom: cfg.mgBot, mg_left: cfg.mgLeft, mg_right: cfg.mgRight,
    };
  }

  // The editor's "Insert field" menu; a key starting with __ inserts a whole block (BLOCKS)
  function fields(kind) {
    const grn = kind === 'grn';
    return [
      { group: 'Document', items: [
        ['doc_title', 'Document name'], ['doc_title_upper', 'Document name in capitals'], ['number', grn ? 'GRN number' : 'PO number'],
        ['date', grn ? 'Received date' : 'Order date'],
        ...(grn ? [['po_number', 'PO number']] : [['expected_delivery', 'Expected delivery'], ['status', 'Status']]),
        ['reference', 'Reference'], ['notes', 'Notes'],
      ] },
      { group: 'Supplier', items: [
        ['supplier_name', 'Name'], ['supplier_contact', 'Contact person'], ['supplier_address', 'Address'], ['supplier_phone', 'Phone'], ['supplier_email', 'Email'],
      ] },
      { group: 'Business', items: [
        ['business_name', 'Business name'], ['business_address', 'Address'], ['logo_url', 'Logo image URL'], ['accent', 'Accent colour'],
      ] },
      { group: 'Totals', items: [
        ['total_qty', 'Total quantity'], ['subtotal', 'Subtotal'], ['total', 'Grand total'], ['currency', 'Currency'],
        ...(grn ? [['__expenses', '↳ Extra expenses block'], ['returned', 'Returned to supplier']] : []),
      ] },
      ...(grn ? [{ group: 'Payment', items: [
        ['__payments', '↳ Payment history table'], ['payment_method', 'Payment method'], ['payment_status', 'Payment status'], ['payment_terms', 'Credit days'],
        ['payment_due_date', 'Due date'], ['amount_paid', 'Amount paid'], ['outstanding', 'Outstanding'],
      ] }] : []),
      { group: 'Line items - inside {{#items}}', items: [
        ['no', 'Line no.'], ['no_padded', 'Line no. (01)'], ['name', 'Product name'], ['sku', 'SKU'], ['qty', 'Quantity'], ['unit_cost', 'Unit cost'],
        ...(grn ? [['uom', 'UOM'], ['units_per_case', 'Unit/Case'], ['discount', 'Discount %'], ['gross', 'Before discount'], ['net', 'After discount']] : []),
        ['total', 'Line total'],
      ] },
    ];
  }

  const BLOCKS = {
    __items: '{{#items}}\n<tr><td>{{no}}</td><td>{{name}}</td><td>{{sku}}</td><td>{{qty}}</td><td>{{unit_cost}}</td><td>{{total}}</td></tr>\n{{/items}}',
    __expenses: '{{#expenses}}\n<div>{{name}} {{rate}}: {{amount}}</div>\n{{/expenses}}',
    __payments: '{{#has_payments}}\n<table>\n  <tr><th>Date</th><th>Account</th><th>Amount</th></tr>\n  {{#payments}}<tr><td>{{date}}</td><td>{{account}}</td><td>{{amount}}</td></tr>{{/payments}}\n</table>\n{{/has_payments}}',
  };
  const fieldBlock = (kind, key) => (isKind(kind) ? BLOCKS[key] || null : null);

  // The layout behind "Start from a layout": plain, complete and easy to change
  function starter(kind) {
    if (!isKind(kind)) return null;
    const grn = kind === 'grn', [sign1, sign2] = KINDS[kind].signs;
    const row = (key, label) => `{{#${key}}}<tr><td>${label}</td><td class="r">{{${key}}}</td></tr>{{/${key}}}`;
    return `<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<style>
  *{box-sizing:border-box;margin:0;padding:0}
  body{font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:1.5;color:#111;background:#fff}
  .page{padding:{{mg_top}}mm {{mg_right}}mm {{mg_bottom}}mm {{mg_left}}mm}
  .head{width:100%;border-bottom:2px solid {{accent}};margin-bottom:6mm}
  .head td{vertical-align:top;padding-bottom:4mm}
  h1{color:{{accent}};font-size:22px;line-height:1.2}
  .r{text-align:right}
  .items{width:100%;border-collapse:collapse;margin-top:6mm}
  .items th,.items td{border:1px solid #ccc;padding:6px 8px}
  .items th{background:{{accent}};color:#fff;text-align:left}
  .items th.r{text-align:right}
  .items tr{page-break-inside:avoid}
  .totals{width:50%;margin:4mm 0 0 auto;border-collapse:collapse}
  .totals td{padding:3px 8px}
  .totals .grand td{border-top:2px solid {{accent}};font-weight:bold;font-size:14px}
  .sign{width:100%;margin-top:22mm}
  .sign td{width:50%;text-align:center}
  .sign span{display:inline-block;width:70%;border-top:1px solid #444;padding-top:2mm}
</style>
</head>
<body>
<div class="page">
  <table class="head"><tr>
    <td>{{#logo_url}}<img src="{{logo_url}}" alt="" style="height:56px"><br>{{/logo_url}}<b>{{business_name}}</b><br>{{business_address}}</td>
    <td class="r"><h1>{{doc_title_upper}}</h1><b>{{number}}</b><br>{{date}}</td>
  </tr></table>

  <p><b>Supplier:</b> {{supplier_name}}
  {{#supplier_contact}}<br>{{supplier_contact}}{{/supplier_contact}}
  {{#supplier_address}}<br>{{supplier_address}}{{/supplier_address}}
  {{#supplier_phone}}<br>{{supplier_phone}}{{/supplier_phone}}</p>
  ${grn ? '{{#po_number}}<p><b>PO number:</b> {{po_number}}</p>{{/po_number}}' : '{{#expected_delivery}}<p><b>Expected delivery:</b> {{expected_delivery}}</p>{{/expected_delivery}}'}
  {{#reference}}<p><b>Reference:</b> {{reference}}</p>{{/reference}}

  <table class="items">
    <thead><tr><th>#</th><th>Product</th>{{#show_sku}}<th>SKU</th>{{/show_sku}}<th class="r">Qty</th>{{#show_prices}}<th class="r">Unit Cost</th><th class="r">Total</th>{{/show_prices}}</tr></thead>
    <tbody>
      {{#items}}<tr><td>{{no}}</td><td><b>{{name}}</b></td>{{#show_sku}}<td>{{sku}}</td>{{/show_sku}}<td class="r">{{qty}}</td>{{#show_prices}}<td class="r">{{unit_cost}}</td><td class="r">{{total}}</td>{{/show_prices}}</tr>
      {{/items}}
    </tbody>
  </table>

  <table class="totals">
    {{^show_prices}}<tr class="grand"><td>Total Quantity</td><td class="r">{{total_qty}}</td></tr>{{/show_prices}}
    {{#show_prices}}
    ${grn ? `{{#has_expenses}}<tr><td>Subtotal</td><td class="r">{{subtotal}}</td></tr>{{/has_expenses}}
    {{#expenses}}<tr><td>{{name}} {{rate}}</td><td class="r">{{amount}}</td></tr>{{/expenses}}
    ${row('returned', 'Returned to supplier')}
    ` : ''}<tr class="grand"><td>Total</td><td class="r">{{currency}} {{total}}</td></tr>
    ${grn ? `${row('amount_paid', 'Amount Paid')}
    ${row('outstanding', 'Outstanding')}
    ` : ''}{{/show_prices}}
  </table>

  {{#notes}}<p style="margin-top:6mm"><b>Notes:</b><br>{{notes}}</p>{{/notes}}

  <table class="sign"><tr><td><span>${sign1}</span></td><td><span>${sign2}</span></td></tr></table>
</div>
</body>
</html>
`;
  }

  // ── Sample documents for the preview ─────────────────────────────────────
  function sample(kind) {
    const items = [
      ['A4 Copy Paper 80gsm', 'ST-7001', 40, 1050, 'Pack', 5, 0],
      ['Ballpoint Pen Blue', 'ST-2040', 120, 45, 'Pcs', 12, 5],
      ['Stapler Medium', 'ST-3110', 10, 850, 'Pcs', 1, 0],
      ['Whiteboard Marker Set', 'ST-4405', 24, 620, 'Set', 4, 0],
    ].map(([product_name, sku, q, unit_cost, uom, units_per_case, discount_percent]) => ({
      product_name, sku, quantity: q, quantity_received: q, unit_cost, uom, units_per_case, discount_percent,
      line_total: q * unit_cost * (1 - (kind === 'grn' ? discount_percent : 0) / 100),
    }));
    const subtotal = items.reduce((s, it) => s + it.line_total, 0);
    const common = { items, subtotal, supplier_name: 'Lanka Stationery Supplies', supplier_contact_name: 'Nimal Perera', supplier_phone: '011 234 5678', supplier_email: 'sales@example.com', supplier_address: 'No. 45, Main Street\nColombo 03', reference: 'REF-118' };
    if (kind === 'po') {
      return { ...common, po_number: 'PO-0024', status: 'ordered', status_label: 'Ordered', purchase_date: '2026-08-01', expected_delivery_date: '2026-08-08', total: subtotal, notes: 'Please deliver before noon.' };
    }
    return {
      ...common, grn_number: 'GRN-0024', po_number: 'PO-0024', received_date: '2026-08-08',
      payment_method: 'cash', payment_status: 'partial', payment_status_label: 'Partial',
      expense_lines: [{ name: 'Transport', type: 'flat', value: 1500 }],
      total: subtotal + 1500, amount_paid: 50000, amount_outstanding: subtotal + 1500 - 50000,
      payments: [{ date: '2026-08-08', account: 'Main Cash', amount: 50000 }],
      notes: 'One box was opened and checked.',
    };
  }

  // ── Printing ─────────────────────────────────────────────────────────────
  // Prints with the saved design. False when this document has none: the caller then
  // prints the original way.
  async function print(kind, doc) {
    await pull();
    const saved = stored(kind);
    if (!saved?.saved) return false;
    const cfg  = toCfg(kind, saved);
    const full = cfg.lhEnabled ? await _fetchLetterhead() : null;
    const lh   = full?.canvas_json
      ? await window.electronAPI.renderCanvasToDataUrl(full.canvas_json, full.width || 794, full.height || 1123) : null;
    let html = buildDoc(kind, doc, cfg, lh, _grnLineItems);
    if (cfg.customBlocks.length) {
      html = _icdInject(html, cfg.customBlocks, {
        accent: resolveTpl(kind, cfg.template, cfg.color).accent,
        mg: { left: cfg.mgLeft, right: cfg.mgRight },
        date: kind === 'po' ? doc.purchase_date : doc.received_date,
      });
    }
    const geom   = _isetupGeom(cfg);
    const number = (kind === 'po' ? doc.po_number : doc.grn_number) || '';
    const label  = KINDS[kind].doc;
    await window.electronAPI.openInvoicePrint({
      html, number, docLabel: label, filename: number ? `${label} ${number}` : label,
      status: kind === 'po' ? (doc.status || '') : '', statusLabel: kind === 'po' ? (doc.status_label || '') : '',
      width: geom.wPx, height: geom.hPx,
    });
    return true;
  }

  // ── The setup window ─────────────────────────────────────────────────────
  let drafts = {};   // kind → cfg as edited in this window
  let show   = {};   // the Show / hide switches of the open kind
  let kinds  = ['po', 'grn'];
  let opening = false, saving = false;

  async function open() {
    if (opening) return;
    opening = true;
    try {
      await pull();
      drafts = {};
      Object.keys(KINDS).forEach(k => { drafts[k] = toCfg(k, stored(k)); });
      const can = { po: _invPoAccess().inventory, grn: hasMemberPerm('inv_btn_grn') };
      kinds = Object.keys(KINDS).filter(k => can[k]);
      if (!kinds.length) kinds = Object.keys(KINDS);
      const onGrn = document.querySelector('.inv-subnav-btn.active')?.dataset.invView === 'grn';
      await openInvoiceSetup(onGrn && kinds.includes('grn') ? 'grn' : kinds[0]);
    } finally { opening = false; }
  }

  // Values read from the window (server names) ↔ the draft of a kind
  const toBody = values => {
    const { printer, ...rest } = values;
    return { ...rest, show: { ...show } };
  };

  function keepDraft(values) {
    const kind = _isetupKind;
    drafts[kind] = toCfg(kind, toBody(values));
    // Without the Design Studio the letterhead switch is hidden and off: keep what was saved
    if (!hasFeature('social_media_campaign')) drafts[kind].lhEnabled = toCfg(kind, stored(kind)).lhEnabled;
  }

  async function switchTo(kind) {
    if (kind === _isetupKind || saving || !isKind(kind)) return;
    keepDraft(_isetupReadValues());
    await openInvoiceSetup(kind);
  }

  // What a draft sends to the server; also how two versions are compared
  const bodyOf = (kind, cfg) => ({
    template: cfg.template, color: cfg.color || '', paper: cfg.paper, orientation: cfg.orientation,
    mg_top: cfg.mgTop, mg_bot: cfg.mgBot, mg_left: cfg.mgLeft, mg_right: cfg.mgRight,
    hdr_layout: cfg.hdrLayout, logo_pos: cfg.logoPos, lh_enabled: cfg.lhEnabled, show: cfg.show,
    custom_html: cfg.customHtml || '',
    custom_blocks: cfg.customBlocks.map(_icdNormalize).filter(_icdHasContent),
  });

  async function save(values) {
    if (saving) return;
    const now = _isetupKind;
    keepDraft(values);
    const body = {};
    kinds.forEach(k => {
      const b = bodyOf(k, drafts[k]);
      // The open document is always saved, so choosing the current design can be saved too
      if (k === now || JSON.stringify(b) !== JSON.stringify(bodyOf(k, toCfg(k, stored(k))))) body[k] = b;
    });
    for (const [k, b] of Object.entries(body)) {
      const name = k === 'po' ? 'purchase order' : 'GRN';
      if (b.template === 'custom' && !b.custom_html.trim()) {
        toast(`The custom HTML of the ${name} is empty. Upload an .html file, write one with Edit HTML, or choose another template.`, 'error'); return;
      }
      if (new Blob([b.custom_html]).size > MAX_HTML_BYTES) {
        toast(`The custom HTML of the ${name} is too long. Link images from File Manager instead of putting them inside the HTML.`, 'error'); return;
      }
    }
    const bad = Object.values(body).flatMap(b => b.custom_blocks).find(b => b.html.length > ICD_MAX_HTML);
    if (bad) { toast(`The section "${bad.title || 'Text note'}" is too long. Shorten it and save again.`, 'error'); return; }
    if (Object.values(body).some(b => JSON.stringify(b.custom_blocks).length > ICD_MAX_BLOCKS_JSON)) {
      toast('The signature images take too much space. Remove one, or use fewer signature blocks.', 'error'); return;
    }

    saving = true;
    const btn = $('#isetup-save'), old = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Saving...';
    try {
      let res = null;
      try { res = await API.savePurchasePrintSetup(body); } catch (_) { /* offline */ }
      if (res?.status !== 200 || !res.body?.data?.po) {
        const why = !res?.status || res.offline || [502, 503, 504].includes(res.status)
          ? 'You need internet to save the print setup.' : (res.body?.message || 'Please try again.');
        toast(`Not saved. ${why}`, 'error');
        return;
      }
      await remember(res.body.data);
      toast(Object.keys(body).length > 1 ? 'Purchase order and GRN print setup saved' : `${now === 'po' ? 'Purchase order' : 'GRN'} print setup saved`, 'success');
      $('#isetup-modal').style.display = 'none';
    } finally {
      saving = false;
      btn.disabled = false;
      btn.innerHTML = old;
    }
  }

  function renderShow() {
    const box = $('#isetup-show-list');
    if (!box) return;
    box.innerHTML = KINDS[_isetupKind].show.map(([k, label]) => {
      const off = !show.prices && (k === 'payments' || k === 'expenses'); // both are amounts
      return `<label class="isetup-toggle-row isetup-show-row${off ? ' is-off' : ''}"><span>${label}</span><input type="checkbox" data-pps-show="${k}"${show[k] && !off ? ' checked' : ''}${off ? ' disabled' : ''}></label>`;
    }).join('');
  }

  // Called each time the setup window opens, for invoices and quotations too
  function syncWindow(kind) {
    const on = isKind(kind);
    const seg = $('#isetup-kind-seg'), box = $('#isetup-show-box');
    if (seg) {
      seg.style.display = on && kinds.length > 1 ? '' : 'none';
      seg.querySelectorAll('[data-pps-kind]').forEach(b => {
        b.classList.toggle('on', b.dataset.ppsKind === kind);
        b.setAttribute('aria-pressed', b.dataset.ppsKind === kind ? 'true' : 'false');
      });
    }
    if (box) box.style.display = on ? '' : 'none';
    const intro = document.querySelector('.isetup-cd-intro');
    if (intro) intro.textContent = on ? KINDS[kind].intro : 'Add bank details, payment terms or a signature to every invoice.';
    // A supplier document has no "where to pay", and its terms are about the order
    const tile = p => document.querySelector(`#isetup-cd-tiles [data-cd-preset="${p}"]`);
    if (tile('bank')) tile('bank').style.display = on ? 'none' : '';
    const t = tile('terms');
    if (t) {
      t.querySelector('.isetup-cd-tile-name').textContent = on ? KINDS[kind].terms.name : 'Payment terms';
      t.querySelector('.isetup-cd-tile-sub').textContent  = on ? KINDS[kind].terms.sub : 'Due dates, rules';
    }
    if (!on) return;
    show = { ...drafts[kind].show };
    renderShow();
  }

  // The Extra Sections tiles start with purchase wording; null = use the invoice preset
  function preset(kind, name) {
    if (!isKind(kind)) return null;
    const k = KINDS[kind];
    if (name === 'terms') return { title: k.terms.title, html: k.terms.html, pos: 'bottom', style: 'plain', width: 100 };
    if (name === 'sign') {
      return { kind: 'sign', title: '', pos: 'bottom', style: 'plain', width: 100, sig_layout: 'two', sig_label: k.signs[0], sig_label2: k.signs[1], sig_date: 'blank' };
    }
    return null;
  }

  $('#rb-inv-print-setup')?.addEventListener('click', open);
  $('#isetup-kind-seg')?.addEventListener('click', e => {
    const b = e.target.closest('[data-pps-kind]');
    if (b) switchTo(b.dataset.ppsKind);
  });
  $('#isetup-show-list')?.addEventListener('change', e => {
    const k = e.target.dataset.ppsShow;
    if (!k) return;
    show[k] = e.target.checked;
    if (k === 'prices') renderShow();
    _isetupUpdatePreview(true);
  });

  return {
    isKind, templates, resolveTpl, print, save, syncWindow, preset, fields, fieldBlock, starter,
    cfg: kind => drafts[kind] || toCfg(kind, stored(kind)),
    title: kind => KINDS[kind].doc, icon: kind => KINDS[kind].icon, dateLabel: kind => KINDS[kind].dateLabel,
    preview: (kind, cfg, lh) => buildDoc(kind, sample(kind), { ...cfg, show }, lh, _grnLineItems),
    _build: buildDoc, _sample: sample, _toCfg: toCfg,
  };
})();
