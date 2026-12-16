'use strict';

// Printable document pages - invoices, quotations, purchase orders and GRNs.
// window.DocPrint.{invoice, quotation, purchaseOrder, grn}(record) builds the
// page and opens a print preview with Close / Save PDF / Print.
//
// Invoices and quotations print with the same 5 templates as Settings →
// Invoice Setup (window.InvoiceTemplates, js/navbar.js): invoices with the
// Invoice Setup (online/invoice-setup), quotations with Quotation Setup
// (/quotation-setup) and quotation wording. A "Custom HTML" template prints
// from the business's own layout, and the custom data blocks (bank details,
// terms...) are added to every layout (window.InvoiceTemplates.finish).
// Purchase orders and GRNs use their own clean A4 layout, like the full
// desktop app's print-po.html / print-grn.html (no letterhead in Lite).
//
// Printing and PDF go through the existing main.js handlers (print-html,
// save-html-as-pdf). The printed page is in English, like the invoice
// templates; only the preview window's own text is translated.
(function () {
  // ── Small helpers ───────────────────────────────────────────────────────
  function esc(s) {
    return (s ?? '').toString().replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  }
  const nl2br = (s) => esc(s).replace(/\r?\n/g, '<br>');

  function moneyFn(settings) {
    const cur = (settings.currency || 'LKR').toUpperCase();
    const before = settings.currency_position === 'before';
    return (n) => {
      const v = (Number(n) || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
      return before ? `${cur} ${v}` : `${v} ${cur}`;
    };
  }

  function fmtDate(d) {
    if (!d) return '-';
    const x = new Date(String(d).length === 10 ? `${d}T00:00:00` : d);
    if (isNaN(x.getTime())) return '-';
    return x.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
  }

  function fmtQty(q) {
    const n = Number(q) || 0;
    return n % 1 === 0 ? String(n) : n.toFixed(3).replace(/\.?0+$/, '');
  }

  const STATUS_COLOR = {
    paid: '#15803d', accepted: '#15803d', received: '#15803d', approved: '#15803d', paid_full: '#15803d',
    sent: '#2563eb', ordered: '#2563eb',
    overdue: '#dc2626', rejected: '#dc2626', cancelled: '#dc2626', void: '#dc2626',
    partially_received: '#d97706', paid_partial: '#d97706', expired: '#d97706', pending: '#d97706',
    draft: '#64748b', unpaid: '#64748b',
  };

  async function loadSettings() {
    const res = await API.settingsGet().catch(() => ({ status: 0 }));
    return res.status === 200 ? (res.body?.data || {}) : {};
  }

  // ── Invoice / quotation via the Invoice Setup templates ─────────────────
  // setup: Invoice Setup shape { template, accent_color, paper_size, orientation, margin_*, header_layout }
  function buildFromTemplate(setup, settings, doc, { quotation = false } = {}) {
    const IT = window.InvoiceTemplates;
    if (!IT) throw new Error(t('The print templates did not load. Restart the app and try again.'));
    const money = moneyFn(settings);

    const template = IT.builders[setup.template] ? setup.template : 'classic';
    const accent = setup.accent_color || IT.byId(template).accent;
    const paper = ['a4', 'a5', 'letter', 'legal'].includes(setup.paper_size) ? setup.paper_size : 'a4';
    const geom = IT.geom(paper, setup.orientation === 'landscape' ? 'landscape' : 'portrait');
    const num = (v, d) => (Number.isFinite(Number(v)) && v !== null && v !== '' ? Number(v) : d);
    const mg = { top: num(setup.margin_top, 20), bot: num(setup.margin_bottom, 20), left: num(setup.margin_left, 15), right: num(setup.margin_right, 15) };
    const headerLayout = quotation ? '' : (['num-left', 'num-right', 'num-center'].includes(setup.header_layout) ? setup.header_layout : 'num-left');

    const items = (doc.items || []).map((it) => ({
      name: esc(it.description || it.product_name || 'Item'),
      desc: esc([it.serial_number ? `S/N ${it.serial_number}` : null].filter(Boolean).join(' · ')),
      qty: esc(fmtQty(it.quantity)),
      price: esc(money(it.unit_price)),
      total: esc(money(it.line_total)),
    }));

    const totalsLines = [{ label: 'Subtotal', value: esc(money(doc.subtotal)) }];
    if (Number(doc.discount_amount) > 0.004) totalsLines.push({ label: 'Discount', value: '−' + esc(money(doc.discount_amount)), color: '#ef4444' });
    if (Number(doc.tax_amount) > 0.004) totalsLines.push({ label: 'Tax', value: '+' + esc(money(doc.tax_amount)) });

    const billLines = [doc.customer_address, doc.customer_phone, doc.customer_email].filter(Boolean).map(nl2br).join('<br>');
    const ctx = {
      a: accent,
      mg,
      biz: settings.business_name || '',
      addr: settings.receipt_address_line || '',
      bizContact: '',
      geomW: geom.wPx,
      geomMinH: `min-height:${geom.hPx}px;`,
      hdrCss: IT.hdrCss(headerLayout) + IT.pageAtCss(geom),
      invoiceNumber: esc(doc.number),
      issueDate: esc(fmtDate(doc.issueDate)),
      dueDate: esc(fmtDate(doc.dueDate)),
      statusLabel: esc(doc.statusLabel || ''),
      statusColor: STATUS_COLOR[doc.status] || '#64748b',
      billToName: esc(doc.customer_name || 'Walk-in Customer'),
      billToLines: billLines,
      items,
      totalsLines,
      grandLabel: quotation ? 'Quote Total' : 'Total',
      grandValue: esc(money(doc.total)),
      notesHtml: doc.notes ? nl2br(doc.notes) : '',
      footerRight: '',
    };

    let html = IT.builders[template](ctx);
    if (quotation && IT.quoteWording) html = IT.quoteWording(html);

    // A "Custom HTML" layout gets the document as plain data; then the custom
    // data blocks (bank details, terms...) go on either layout.
    if (IT.finish) {
      const inv = {
        kind: quotation ? 'quotation' : 'invoice',
        invoice_number: doc.number || '',
        issue_date: doc.issueDate || '',
        due_date: doc.dueDate || '',
        reference: doc.reference || '',
        status: doc.status || '',
        status_label: doc.statusLabel || '',
        customer_name: doc.customer_name || 'Walk-in Customer',
        customer_address: doc.customer_address || '',
        customer_phone: doc.customer_phone || '',
        customer_email: doc.customer_email || '',
        notes: doc.notes || '',
        items: (doc.items || []).map((it) => {
          const qty = Number(it.quantity) || 0;
          const unit = Number(it.unit_price) || 0;
          const line = Number(it.line_total);
          const disc = it.discount_amount != null ? Number(it.discount_amount) || 0 : (Number.isFinite(line) ? Math.max(0, qty * unit - line) : 0);
          return {
            description: [it.description || it.product_name || 'Item', it.serial_number ? `S/N ${it.serial_number}` : ''].filter(Boolean).join('\n'),
            quantity: qty,
            unit_price: unit,
            discount_amount: disc,
            tax_rate: it.tax_rate ?? it.tax_pct,
            tax_amount: it.tax_amount != null ? it.tax_amount : (it.tax_rate == null && it.tax_pct == null ? 0 : undefined),
            notes: it.notes || '',
          };
        }),
        subtotal: doc.subtotal, discount_amount: doc.discount_amount, tax_amount: doc.tax_amount, total: doc.total,
      };
      const biz = {
        name: settings.business_name || '',
        address: settings.receipt_address_line || '',
        logoUrl: settings.business_logo_url || settings.receipt_logo_url || '',
        currency: (settings.currency || '').toUpperCase(),
      };
      html = IT.finish(setup, html, inv, biz);
    }
    return { html, width: geom.wPx, height: geom.hPx };
  }

  async function invoice(inv) {
    const [settings, setupRes] = await Promise.all([loadSettings(), API.invoiceSetupGet().catch(() => ({ status: 0 }))]);
    const setup = setupRes.status === 200 ? (setupRes.body?.data || {}) : {};
    const built = buildFromTemplate(setup, settings, {
      number: inv.invoice_number,
      issueDate: inv.issue_date,
      dueDate: inv.due_date,
      status: inv.is_overdue && inv.status !== 'paid' ? 'overdue' : inv.status,
      statusLabel: inv.is_overdue && inv.status !== 'paid' ? 'Overdue' : (inv.status_label || inv.status),
      customer_name: inv.customer_name,
      items: inv.items,
      subtotal: inv.subtotal, discount_amount: inv.discount_amount, tax_amount: inv.tax_amount, total: inv.total,
      notes: inv.notes,
    });
    openPreview({ ...built, title: t('Invoice {n}', { n: inv.invoice_number }), filename: `Invoice ${inv.invoice_number}` });
  }

  async function quotation(q) {
    const [settings, setupRes] = await Promise.all([loadSettings(), API.quotationSetupGet().catch(() => ({ status: 0 }))]);
    const s = setupRes.status === 200 ? (setupRes.body?.data || {}) : {};
    // Quotation Setup keeps the full app's quotation_* names
    const setup = {
      template: s.template,
      accent_color: s.color || '',
      paper_size: s.paper, orientation: s.orientation,
      margin_top: s.mg_top, margin_bottom: s.mg_bot, margin_left: s.mg_left, margin_right: s.mg_right,
      custom_html: s.custom_html || '', custom_blocks: s.custom_blocks || [],
    };
    const built = buildFromTemplate(setup, settings, {
      number: q.quote_number,
      issueDate: q.quote_date,
      dueDate: q.expiry_date,
      status: q.status,
      statusLabel: q.status_label || q.status,
      customer_name: q.customer_name,
      customer_address: q.customer_address, customer_phone: q.customer_phone, customer_email: q.customer_email,
      items: q.items,
      subtotal: q.subtotal, discount_amount: q.discount_amount, tax_amount: q.tax_amount, total: q.total,
      notes: q.notes,
    }, { quotation: true });
    openPreview({ ...built, title: t('Quotation {n}', { n: q.quote_number }), filename: `Quotation ${q.quote_number}` });
  }

  // ── Purchase order / GRN: own A4 layout ─────────────────────────────────
  const A4 = { wPx: Math.round(210 * 96 / 25.4), hPx: Math.round(297 * 96 / 25.4) };

  function stockDocShell(settings, { title, number, statusHtml, infoLeft, infoRight, body }) {
    const logo = settings.business_logo_url || settings.receipt_logo_url || '';
    return `<!DOCTYPE html><html><head><meta charset="UTF-8"><title>${esc(title)} ${esc(number)}</title><style>
@page{size:210mm 297mm;margin:0}
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
body{font-family:Inter,'Segoe UI',Arial,sans-serif;font-size:12px;color:#0f172a;background:#fff;-webkit-print-color-adjust:exact;print-color-adjust:exact}
.pg{width:${A4.wPx}px;min-height:${A4.hPx}px;padding:16mm 15mm}
.top{display:flex;justify-content:space-between;align-items:flex-start;gap:24px;padding-bottom:16px;border-bottom:2.5px solid #0f172a;margin-bottom:20px}
.biz{display:flex;align-items:center;gap:12px}
.biz img{max-height:54px;max-width:140px;object-fit:contain}
.bn{font-size:19px;font-weight:800}.ba{font-size:10.5px;color:#64748b;margin-top:4px;line-height:1.5;white-space:pre-line}
.doc{text-align:right}
.dt{font-size:22px;font-weight:900;text-transform:uppercase;letter-spacing:.04em}
.dn{font-size:13px;color:#475569;margin-top:4px;font-weight:700}
.badges{margin-top:8px;display:flex;gap:6px;justify-content:flex-end;flex-wrap:wrap}
.badge{display:inline-block;padding:3px 10px;border-radius:999px;font-size:10px;font-weight:800;text-transform:uppercase;letter-spacing:.06em;color:#fff}
.info{display:grid;grid-template-columns:1fr 1fr;gap:28px;margin-bottom:22px}
.lbl{font-size:9px;font-weight:800;text-transform:uppercase;letter-spacing:.12em;color:#94a3b8;margin-bottom:6px}
.sn{font-size:14px;font-weight:800}.sl{font-size:11px;color:#475569;margin-top:3px;line-height:1.55}
.mr{display:flex;justify-content:space-between;gap:12px;padding:5px 0;border-bottom:1px solid #f1f5f9;font-size:11.5px}
.mr span{color:#64748b}.mr strong{font-weight:700;text-align:right}
table{width:100%;border-collapse:collapse;margin-bottom:16px}
thead th{background:#f1f5f9;font-size:9.5px;font-weight:800;text-transform:uppercase;letter-spacing:.08em;color:#475569;padding:9px 8px;text-align:left;border-bottom:1.5px solid #cbd5e1}
tbody td{padding:9px 8px;border-bottom:1px solid #e2e8f0;font-size:11.5px;vertical-align:top}
tbody tr{page-break-inside:avoid}
.r{text-align:right}.c{text-align:center}.b{font-weight:700}.m{color:#64748b}.s{display:block;font-size:10px;color:#94a3b8;margin-top:2px}
.tw{display:flex;justify-content:flex-end;margin-bottom:18px}
.tt{min-width:260px}
.tr{display:flex;justify-content:space-between;padding:6px 0;font-size:12px;border-bottom:1px solid #f1f5f9}
.tr.g{font-size:15px;font-weight:900;border-top:2px solid #0f172a;border-bottom:0;margin-top:4px;padding-top:9px}
.sec{font-size:9.5px;font-weight:800;text-transform:uppercase;letter-spacing:.12em;color:#94a3b8;margin:4px 0 8px}
.notes{border:1px solid #e2e8f0;background:#f8fafc;border-radius:6px;padding:10px 12px;font-size:11.5px;color:#334155;line-height:1.55;white-space:pre-line;margin-bottom:18px}
.sig{display:grid;grid-template-columns:1fr 1fr;gap:60px;margin-top:56px;page-break-inside:avoid}
.sig div{border-top:1px solid #94a3b8;padding-top:6px;font-size:10.5px;color:#64748b;text-align:center}
.ft{margin-top:28px;font-size:9.5px;color:#94a3b8;text-align:center}
</style></head><body><div class="pg">
<div class="top">
  <div class="biz">${logo ? `<img src="${esc(logo)}" alt="">` : ''}<div><div class="bn">${esc(settings.business_name || '')}</div>${settings.receipt_address_line ? `<div class="ba">${esc(settings.receipt_address_line)}</div>` : ''}</div></div>
  <div class="doc"><div class="dt">${esc(title)}</div><div class="dn">${esc(number)}</div><div class="badges">${statusHtml}</div></div>
</div>
<div class="info"><div>${infoLeft}</div><div>${infoRight}</div></div>
${body}
<div class="ft">${esc(title)} ${esc(number)} · ${esc(settings.business_name || '')} · Printed ${esc(fmtDate(new Date().toISOString()))}</div>
</div></body></html>`;
  }

  const badge = (status, label) => (label ? `<span class="badge" style="background:${STATUS_COLOR[status] || '#64748b'}">${esc(label)}</span>` : '');
  const metaRow = (label, value) => `<div class="mr"><span>${esc(label)}</span><strong>${value}</strong></div>`;

  async function purchaseOrder(po) {
    const settings = await loadSettings();
    const money = moneyFn(settings);
    const rows = (po.items || []).map((it, i) => `<tr>
      <td class="c m">${i + 1}</td>
      <td class="b">${esc(it.product_name || '-')}</td>
      <td class="m">${esc(it.sku || '-')}</td>
      <td class="r">${esc(fmtQty(it.quantity))}</td>
      <td class="r">${esc(money(it.unit_cost))}</td>
      <td class="r b">${esc(money(it.line_total))}</td></tr>`).join('')
      || '<tr><td colspan="6" class="c m">No items</td></tr>';

    const html = stockDocShell(settings, {
      title: 'Purchase Order',
      number: po.po_number,
      statusHtml: badge(po.status, po.status_label || po.status),
      infoLeft: `<div class="lbl">Supplier</div><div class="sn">${esc(po.supplier_name || 'No supplier')}</div>${po.branch_name ? `<div class="sl">Deliver to: ${esc(po.branch_name)}</div>` : ''}`,
      infoRight: metaRow('Order date', esc(fmtDate(po.purchase_date)))
        + metaRow('Expected delivery', esc(fmtDate(po.expected_delivery_date)))
        + metaRow('Items', esc(String((po.items || []).length))),
      body: `
        <table>
          <thead><tr><th class="c" style="width:32px">#</th><th>Product</th><th style="width:110px">SKU</th><th class="r" style="width:64px">Qty</th><th class="r" style="width:110px">Unit cost</th><th class="r" style="width:120px">Total</th></tr></thead>
          <tbody>${rows}</tbody>
        </table>
        <div class="tw"><div class="tt">
          <div class="tr"><span>Subtotal</span><span>${esc(money(po.subtotal ?? po.total))}</span></div>
          <div class="tr g"><span>Total</span><span>${esc(money(po.total))}</span></div>
        </div></div>
        ${po.notes ? `<div class="sec">Notes</div><div class="notes">${esc(po.notes)}</div>` : ''}
        <div class="sig"><div>Prepared by</div><div>Authorised by</div></div>`,
    });
    openPreview({ html, width: A4.wPx, height: A4.hPx, title: t('Purchase Order {n}', { n: po.po_number }), filename: `Purchase Order ${po.po_number}` });
  }

  async function grn(g) {
    const settings = await loadSettings();
    const money = moneyFn(settings);
    const rows = (g.items || []).map((it, i) => {
      const serials = (it.serial_numbers || []).filter(Boolean);
      const disc = it.discount_percent ? ` · ${fmtQty(it.discount_percent)}% off` : '';
      return `<tr>
      <td class="c m">${i + 1}</td>
      <td class="b">${esc(it.product_name || '-')}${serials.length ? `<span class="s">S/N: ${esc(serials.join(', '))}</span>` : ''}</td>
      <td class="m">${esc(it.sku || '-')}</td>
      <td class="r">${esc(fmtQty(it.quantity_received))}${it.uom ? ` <span class="m">${esc(it.uom)}</span>` : ''}</td>
      <td class="r">${esc(money(it.unit_cost))}${disc ? `<span class="s">${esc(disc.slice(3))}</span>` : ''}</td>
      <td class="r b">${esc(money(it.line_total))}</td></tr>`;
    }).join('') || '<tr><td colspan="6" class="c m">No items</td></tr>';

    const payments = (g.payments || []).map((p) => `<tr>
      <td>${esc(fmtDate(p.date))}</td>
      <td>${esc(p.account || (p.is_expense ? 'Business expense' : 'Payment'))}</td>
      <td class="r b">${esc(money(p.amount))}</td></tr>`).join('');

    const supplierLines = [g.supplier_contact_name, g.supplier_phone, g.supplier_email].filter(Boolean).map(esc).join('<br>');
    const html = stockDocShell(settings, {
      title: 'Goods Receive Note',
      number: g.grn_number,
      statusHtml: badge(g.approval_status, g.approval_status_label) + badge(g.payment_status, g.payment_status_label),
      infoLeft: `<div class="lbl">Supplier</div><div class="sn">${esc(g.supplier_name || 'No supplier')}</div>${supplierLines ? `<div class="sl">${supplierLines}</div>` : ''}`,
      infoRight: metaRow('Received date', esc(fmtDate(g.received_date)))
        + (g.po_number ? metaRow('Purchase order', esc(g.po_number)) : '')
        + (g.reference ? metaRow('Reference', esc(g.reference)) : '')
        + (g.payment_due_date ? metaRow('Payment due', esc(fmtDate(g.payment_due_date))) : ''),
      body: `
        <table>
          <thead><tr><th class="c" style="width:32px">#</th><th>Product</th><th style="width:110px">SKU</th><th class="r" style="width:80px">Received</th><th class="r" style="width:110px">Unit cost</th><th class="r" style="width:120px">Total</th></tr></thead>
          <tbody>${rows}</tbody>
        </table>
        <div class="tw"><div class="tt">
          <div class="tr"><span>Subtotal</span><span>${esc(money(g.subtotal ?? g.total))}</span></div>
          <div class="tr g"><span>Total</span><span>${esc(money(g.total))}</span></div>
          <div class="tr"><span>Amount paid</span><span>${esc(money(g.amount_paid))}</span></div>
          <div class="tr"><span class="b">Outstanding</span><span class="b">${esc(money(g.amount_outstanding))}</span></div>
        </div></div>
        ${payments ? `<div class="sec">Payments</div><table><thead><tr><th style="width:120px">Date</th><th>Paid from</th><th class="r" style="width:120px">Amount</th></tr></thead><tbody>${payments}</tbody></table>` : ''}
        ${g.notes ? `<div class="sec">Notes</div><div class="notes">${esc(g.notes)}</div>` : ''}
        <div class="sig"><div>Received by</div><div>Checked by</div></div>`,
    });
    openPreview({ html, width: A4.wPx, height: A4.hPx, title: t('GRN {n}', { n: g.grn_number }), filename: `GRN ${g.grn_number}` });
  }

  // ── Print preview window ────────────────────────────────────────────────
  function openPreview({ html, width, height, title, filename }) {
    document.getElementById('dpp-backdrop')?.remove();
    const returnFocusTo = document.activeElement;

    const el = document.createElement('div');
    el.className = 'dpp-backdrop';
    el.id = 'dpp-backdrop';
    el.setAttribute('role', 'dialog');
    el.setAttribute('aria-modal', 'true');
    el.setAttribute('aria-labelledby', 'dpp-title');
    el.innerHTML = `
      <div class="dpp-card">
        <div class="dpp-head">
          <span class="dpp-head-icon"><i class="fa-solid fa-print"></i></span>
          <div class="dpp-head-text"><h2 id="dpp-title">${esc(title)}</h2><p>${t('Print preview')}</p></div>
          <button class="salm-modal-close" type="button" id="dpp-x" aria-label="${t('Close')}"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div class="dpp-body" id="dpp-body"><div class="dpp-sheet" id="dpp-sheet"><iframe id="dpp-frame" scrolling="no" title="${esc(title)}"></iframe></div></div>
        <div class="dpp-foot">
          <button class="salm-btn-ghost" type="button" id="dpp-close">${t('Close')}</button>
          <button class="salm-btn-ghost" type="button" id="dpp-pdf"><i class="fa-solid fa-file-pdf"></i> ${t('Save PDF')}</button>
          <button class="salm-btn-primary" type="button" id="dpp-print"><i class="fa-solid fa-print"></i> ${t('Print')}</button>
        </div>
      </div>
      <div class="salm-toast" id="dpp-toast"></div>`;
    document.body.appendChild(el);

    const frame = el.querySelector('#dpp-frame');
    const sheet = el.querySelector('#dpp-sheet');
    const body = el.querySelector('#dpp-body');
    let pageH = height;

    // Scale the page to the window width; grow it for multi-page documents
    function layout() {
      const scale = Math.min(1, (body.clientWidth - 48) / width);
      frame.style.width = `${width}px`;
      frame.style.height = `${pageH}px`;
      frame.style.transform = `scale(${scale})`;
      sheet.style.width = `${Math.round(width * scale)}px`;
      sheet.style.height = `${Math.round(pageH * scale)}px`;
    }
    frame.addEventListener('load', () => {
      try { pageH = Math.max(height, frame.contentDocument.documentElement.scrollHeight); } catch (_) { /* keep page height */ }
      layout();
    });
    frame.srcdoc = html;
    layout();

    const toastEl = el.querySelector('#dpp-toast');
    function toast(msg, type) {
      toastEl.textContent = msg;
      toastEl.className = `salm-toast show ${type || ''}`;
      clearTimeout(toast._t);
      toast._t = setTimeout(() => { toastEl.className = 'salm-toast'; }, 3500);
    }

    function close() {
      el.id = ''; // other dialogs check for #dpp-backdrop; it is gone from now on
      document.removeEventListener('keydown', onKey, true);
      window.removeEventListener('resize', layout);
      el.classList.remove('open');
      setTimeout(() => el.remove(), 200);
      if (returnFocusTo && returnFocusTo.focus) returnFocusTo.focus();
    }
    function onKey(e) {
      if (e.key !== 'Escape') return;
      e.preventDefault();
      e.stopPropagation();
      close();
    }

    let busy = false;
    async function run(btn, work) {
      if (busy) return;
      busy = true;
      const original = btn.innerHTML;
      btn.disabled = true;
      btn.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> ${btn.textContent.trim()}`;
      try { await work(); } catch (err) { toast(err.message || t('Something went wrong.'), 'error'); }
      btn.disabled = false;
      btn.innerHTML = original;
      busy = false;
    }

    el.querySelector('#dpp-print').addEventListener('click', (e) => run(e.currentTarget, () => window.electronAPI.printHtml(html)));
    el.querySelector('#dpp-pdf').addEventListener('click', (e) => run(e.currentTarget, async () => {
      const res = await window.electronAPI.savePdf(html, `${filename}.pdf`);
      if (res.status === 200) toast(t('Saved to {path}', { path: res.savedPath }), 'success');
      else if (!res.canceled) toast(res.message || t('Could not save PDF.'), 'error');
    }));
    el.querySelector('#dpp-close').addEventListener('click', close);
    el.querySelector('#dpp-x').addEventListener('click', close);
    el.addEventListener('mousedown', (e) => { if (e.target === el) close(); });
    document.addEventListener('keydown', onKey, true);
    window.addEventListener('resize', layout);
    requestAnimationFrame(() => el.classList.add('open'));
    setTimeout(() => el.querySelector('#dpp-print')?.focus(), 60);
  }

  // Runs a builder with a spinner on the button that was clicked.
  // Usage: DocPrint.withButton(btn, () => DocPrint.invoice(inv), showToast)
  async function withButton(btn, work, onError) {
    if (!btn || btn.disabled) return;
    const original = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> ${t('Print')}`;
    try { await work(); } catch (err) { if (onError) onError(err.message || t('Could not prepare the page.'), 'error'); }
    btn.disabled = false;
    btn.innerHTML = original;
  }

  window.DocPrint = { invoice, quotation, purchaseOrder, grn, withButton };
})();
