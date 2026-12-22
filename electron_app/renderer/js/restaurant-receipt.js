'use strict';

// Restaurant POS bills. They use the shared POS receipt layout (Receipt Layout
// Editor) and printer (paper size, margins). Bill Settings picks preview first,
// print straight away, or follow Settings - Printer.
//  - the paid bill after payment
//  - "Preview Bill" before payment, marked BILL - NOT PAID
//  - the order slip at Send to Kitchen and the customer copy after payment:
//    the order number in large print with the dishes (ask / always / never)
(() => {
  const r2  = v => Math.round((Number(v) || 0) * 100) / 100;
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const METHOD = { cash: 'Cash', card: 'Card', transfer: 'Transfer' };
  const sum = (list, f) => r2(list.reduce((s, o) => s + (Number(o[f]) || 0), 0));
  const nowStr = () => new Date().toLocaleString([], { dateStyle: 'short', timeStyle: 'short' });

  const live = orders => (orders || []).filter(o => o && o.status !== 'cancelled');

  /** Order numbers, table or order type, delivery details. */
  function details(orders, cust = {}) {
    const first    = orders[0] || {};
    const delivery = first.order_type === 'delivery';
    const place    = first.table?.name
      ? { placeLabel: 'Table', place: first.table.name }
      : { placeLabel: 'Type', place: first.type_label || (delivery ? 'Delivery' : 'Takeaway') };
    return {
      orderNumbers: [...new Set(orders.map(o => o.order_number).filter(Boolean))],
      ...place,
      phone:   delivery ? (cust.custPhone  || first.customer_phone   || '') : '',
      address: delivery ? (cust.delAddress || first.delivery_address || '') : '',
      rider:   delivery ? (first.rider_name || '') : '',
      discountFor: [...new Set(orders.filter(o => Number(o.discount_amount) > 0).map(o => o.discount_reason).filter(Boolean))].join(', '),
    };
  }

  /** Service charge, taxes and delivery fee, added up per label across the orders. */
  function chargeLines(orders) {
    const map = new Map();
    orders.forEach(o => (o.charge_lines || []).forEach(l => map.set(l.label, (map.get(l.label) || 0) + Number(l.amount || 0))));
    return [...map].map(([label, amount]) => ({ label, amount: r2(amount) }));
  }

  function dishName(name, options) {
    return options ? `${name} (${options})` : String(name || '');
  }

  function orderItems(orders) {
    const items = [];
    orders.forEach(o => (o.items || []).forEach(i => {
      if (i.status === 'cancelled') return;
      items.push({
        product_name:    dishName(i.name, i.options_label),
        quantity:        Number(i.quantity) || 0,
        unit_sell_price: Number(i.unit_price) || 0,
        line_total:      i.line_total != null ? Number(i.line_total) : r2((Number(i.quantity) || 0) * (Number(i.unit_price) || 0)),
      });
    }));
    return items;
  }

  /**
   * A sale object that buildReceiptHTML / the ESC/POS printer understand.
   * charges are positive lines (service charge, tax, fee); a negative one is a discount.
   */
  function makeSale({ orders, cust = {}, items, subtotal, discount = 0, charges = [], total, unpaid = false, title = '',
                      sale = null, method = 'cash', tendered = null, notes = '' }) {
    const first = orders[0] || {};
    const plus  = charges.filter(c => c.amount > 0);
    const minus = r2(charges.filter(c => c.amount < 0).reduce((s, c) => s - c.amount, 0));
    const paidCash = method === 'cash' && tendered != null;
    return {
      _restaurant:     { ...details(orders, cust), unpaid, title },
      sale_number:     sale?.sale_number || '',
      sold_at:         sale?.sold_at || new Date().toISOString(),
      customer_name:   cust.custName || first.customer_name || '',
      cashier:         sale?.cashier?.name ? { name: sale.cashier.name } : null,
      items,
      subtotal:        r2(subtotal),
      discount_amount: r2(discount + minus),
      _taxBreakdown:   plus.map(c => ({ name: c.label, type: 'flat', value: c.amount, amount: c.amount })),
      total:           r2(total),
      payment_method:       unpaid ? '' : method,
      payment_method_label: unpaid ? 'Not paid' : (METHOD[method] || method),
      amount_paid:     r2(total),
      amount_tendered: paidCash ? r2(tendered) : null,
      change_amount:   paidCash ? Math.max(0, r2(tendered - total)) : 0,
      notes,
    };
  }

  /** The whole bill of these orders, paid (sale given) or not. */
  function billSale(orders, opts = {}) {
    const list = live(orders);
    return makeSale({
      ...opts,
      orders:   list,
      items:    orderItems(list),
      subtotal: sum(list, 'subtotal'),
      discount: sum(list, 'discount_amount'),
      charges:  chargeLines(list),
      total:    sum(list, 'total'),
    });
  }

  // ── Customer copy / order slip ───────────────────────────────────────────
  // One small slip with the order number in large print and the dishes:
  //  kind 'order': printed at Send to Kitchen, not paid yet (the customer takes
  //                it to the table or keeps it to collect the order)
  //  kind 'paid':  printed after the whole bill is paid
  function slipData(orders, cust, { kind = 'paid', items = null, total = 0, method = '', added = false } = {}) {
    const list = live(orders);
    const d    = details(list, cust);
    const src  = items || list.flatMap(o => o.items || []);
    const lines = src
      .filter(i => i && i.status !== 'cancelled')
      .map(i => ({
        qty:   Number(i.quantity ?? i.qty) || 0,
        name:  dishName(i.name, i.options_label ?? i.optionsLabel),
        notes: i.notes || '',
      }));
    const paid  = kind === 'paid';
    return {
      ...d,
      kind,
      title:      paid ? 'CUSTOMER COPY' : (added ? 'ORDER SLIP - ADDED ITEMS' : 'ORDER SLIP'),
      number:     d.orderNumbers.join(', '),
      customer:   cust.custName || list[0]?.customer_name || '',
      lines,
      total:      r2(total),
      totalLabel: paid ? 'Total' : (added ? 'These items' : 'Total'),
      status:     paid ? (METHOD[method] ? `Paid by ${METHOD[method]}` : 'Paid') : 'Not paid yet',
      footer:     paid
        ? (d.placeLabel === 'Table' ? 'Thank you! Please come again.' : 'Please keep this slip to collect your order.')
        : (d.placeLabel === 'Table' ? 'Please keep this slip. Your order is on its way.' : 'Please keep this slip to collect your order.'),
    };
  }

  function slipInner(c) {
    const s = state.receiptSettings || {};
    const bizName = s.show_business_name !== false ? (state._bizName || '') : '';
    const addr = s.show_business_address && s.receipt_address_line
      ? s.receipt_address_line.split('\n').map(l => `<div class="rcpt-biz-sub">${esc(l)}</div>`).join('') : '';
    const logoGap   = _rcptLogoGap(s);
    const logoScale = _rcptLogoSize(s) / 100;
    const meta = (l, v) => `<div class="rcpt-meta"><span>${esc(l)}</span><span style="white-space:pre-line">${esc(v)}</span></div>`;
    return `
      ${s.receipt_logo_url ? `<div class="rcpt-logo-wrap" style="margin-bottom:${logoGap}mm;--rcpt-logo-scale:${logoScale}"><img class="rcpt-logo-img" src="${esc(s.receipt_logo_url)}" alt=""></div>` : ''}
      ${bizName ? `<div class="rcpt-biz-name">${esc(bizName)}</div>` : ''}
      ${addr}
      <hr class="rcpt-divider">
      <div class="rcpt-doc-title">${esc(c.title)}</div>
      <div class="rcpt-doc-title" style="font-weight:600;letter-spacing:0">Order No.</div>
      <div class="rcpt-big-number">${esc(c.number)}</div>
      <hr class="rcpt-divider">
      ${meta(c.placeLabel, c.place)}
      ${meta('Date', nowStr())}
      ${c.customer ? meta('Customer', c.customer) : ''}
      ${c.phone ? meta('Phone', c.phone) : ''}
      ${c.address ? meta('Deliver to', c.address) : ''}
      <hr class="rcpt-divider">
      ${c.lines.map(l => meta(l.name, `x${l.qty}`) + (l.notes ? `<div class="rcpt-meta" style="font-style:italic"><span>${esc(l.notes)}</span></div>` : '')).join('')}
      <hr class="rcpt-divider">
      <div class="rcpt-totals">
        ${c.total > 0 ? `<div class="rcpt-total-row grand"><span>${esc(c.totalLabel)}</span><span>${formatMoney(c.total)}</span></div>` : ''}
        <div class="rcpt-total-row"><span>${esc(c.status)}</span><span></span></div>
      </div>
      <div class="rcpt-thank" style="font-size:8.5pt;font-weight:600">${esc(c.footer)}</div>`;
  }

  const slipHtml = c => `<div class="rcpt-paper" data-lang="en">${slipInner(c)}</div>`;

  function slipEscpos(c) {
    const s = state.receiptSettings || {};
    const lines = [];
    c.lines.forEach(l => { lines.push(`${l.qty} x ${l.name}`); if (l.notes) lines.push(`   ${l.notes}`); });
    return {
      businessName: s.show_business_name !== false ? (state._bizName || '') : '',
      logoUrl:  s.receipt_logo_url || '',
      logoGap:  _rcptLogoGap(s),
      logoSize: _rcptLogoSize(s),
      address:  s.show_business_address ? (s.receipt_address_line || '') : '',
      header:   '',
      footer:   c.footer,
      currency: state.currency || '',
      currencyPosition: currencyPosition(),
      title:       c.title,
      bigNumber:   c.number,
      numberLabel: 'Order No.:',
      saleNumber:  c.number,
      date:        nowStr(),
      customer:    c.customer,
      extraRows: [
        [c.placeLabel, c.place],
        ...(c.phone ? [['Phone', c.phone]] : []),
        ...(c.address ? [['Deliver to', c.address]] : []),
      ],
      ticket: true,
      ticketLines: lines,
      ticketTotals: [...(c.total > 0 ? [[c.totalLabel, c.total, true]] : []), ['Status', c.status]],
    };
  }

  /**
   * Send a slip to the receipt printer. silent: no printer dialog (Print straight away).
   * pick: the printer chosen in the preview ('' = the Windows print dialog), or null for the saved one.
   */
  async function sendSlip(c, cfg, silent, pick = null) {
    const api = window.electronAPI;
    if (!api || !c.number) return null;
    const paperWidth = cfg?.paperWidth || 80;
    const margins    = _rcptMargins();
    const html       = slipHtml(c);
    try {
      let res;
      if (pick !== null && (!pick || pick !== cfg?.name)) {
        // Another printer than the saved receipt printer: print the page to it.
        // '' = the Windows print dialog, never the PDF preview (that would open a
        // second preview window on top of this one). A PDF / XPS "printer" keeps its own save dialog.
        res = await api.printReceiptThermal({ html, name: pick, silent: !!pick && !_isVirtualPrinter(pick), paperWidth, margins });
        if (res && !res.success && !res.cancelled) {
          toast(`Could not print on ${pick || 'the printer'} - ${res.error || 'print failed'}. Check it is on, or pick another printer.`, 'error');
        }
        return res;
      }
      if (cfg?.name && cfg.mode !== 'html' && !_isVirtualPrinter(cfg.name)) {
        res = await api.printReceiptEscpos({ receipt: slipEscpos(c), name: cfg.name, paperWidth, margins });
      } else if (cfg?.name) {
        res = await api.printReceiptThermal({ html, name: cfg.name, silent: !_isVirtualPrinter(cfg.name) && (pick !== null || silent || cfg.silent !== false), paperWidth, margins });
      } else if (silent) {
        // No receipt printer chosen: the Windows default printer, unless it only saves files
        const printers = await api.getPrinters().catch(() => []);
        const def      = printers.find(p => p.isDefault);
        if (!def || _isVirtualPrinter(def.name)) {
          toast('Slip not printed - choose your receipt printer in Settings - Printer.', 'warning');
          return null;
        }
        res = await api.printReceiptThermal({ html, name: '', silent: true, paperWidth, margins });
      } else {
        res = await api.previewReceiptPdf({ html, paperWidth, margins });
      }
      if (res && !res.success && !res.cancelled) {
        toast(cfg?.name
          ? `Could not print on ${cfg.name} - ${res.error || 'print failed'}. Check it is on, or pick another printer.`
          : (res.error || 'Could not print the slip'), 'error');
      }
      return res;
    } catch (err) {
      toast(`Slip not printed: ${err?.message || err}`, 'error');
      return null;
    }
  }

  // ── Preview or print straight away ───────────────────────────────────────
  /** Bill Settings: pos (follow Settings - Printer), preview, or print straight away. */
  async function printMode() {
    const cfg  = await window.electronAPI.getPrinterConfig().catch(() => null);
    const pick = (typeof _rst !== 'undefined' && _rst.receipt?.bill_print) || 'pos';
    const preview = pick === 'pos' ? cfg?.showPreview !== false : pick === 'preview';
    return { cfg, preview };
  }

  /** Resolves once the overlay is hidden (the cashier closed the preview). */
  function whenClosed(el) {
    if (!el || el.style.display === 'none') return Promise.resolve();
    return new Promise(resolve => {
      const obs = new MutationObserver(() => {
        if (el.style.display === 'none') { obs.disconnect(); resolve(); }
      });
      obs.observe(el, { attributes: true, attributeFilter: ['style'] });
    });
  }

  /** The bill: the receipt preview (with Print), or straight to the printer. Returns true when the preview is open. */
  async function showBill(sale) {
    const { cfg, preview } = await printMode();
    if (preview) { await showReceiptModal(sale); return true; }
    _receiptSale = sale;
    _applyReceipt($('#rcpt-paper'), $('#receipt-printable'), buildReceiptHTML(sale));
    await _rcptApplyPaperWidth($('#receipt-printable .rcpt-paper'));
    await _rcptPrint(cfg, { auto: true, sale });
    return false;
  }

  // ── Printer picker in the previews ─────────────────────────────────────────
  /**
   * Fill a <select> with this computer's printers plus "Choose in print dialog" ('').
   * selected: the printer to start on; falls back to the Windows default printer.
   */
  async function fillPrinterSelect(sel, selected) {
    const printers = await window.electronAPI?.getPrinters?.().catch(() => []) || [];
    const names = printers.map(p => p.name);
    let pick = selected && names.includes(selected) ? selected : '';
    if (selected && !pick) {
      // Saved printer no longer installed: still list it, so the cashier sees why.
      printers.unshift({ name: selected, displayName: `${selected} (not found)` });
      pick = selected;
    }
    if (!pick) pick = (printers.find(p => p.isDefault) || {}).name || '';
    sel.innerHTML = printers.map(p => `<option value="${esc(p.name)}">${esc(p.displayName || p.name)}${p.isDefault ? ' (default)' : ''}</option>`).join('')
      + '<option value="">Choose in print dialog...</option>';
    sel.value = pick;
  }

  // ── Print options (gear next to the printer picker) ────────────────────────
  /**
   * Add a gear to a preview's printer bar with copies, paper width, "print
   * straight away next time" and a link to Settings - Printer.
   *   copiesKey: localStorage key for the number of copies (kept per preview)
   *   paperEls:  () => the .rcpt-paper elements to resize when the width changes
   *   onPaper:   (width) => called after a new paper width is saved
   *   onSettings: () => called before Settings - Printer opens (close the preview)
   * Returns { copies() } - the number of copies to print (1 to 9).
   */
  function printOptions(bar, { copiesKey, paperEls = () => [], onPaper = () => {}, onSettings = () => {} }) {
    bar.querySelector('.rpo-gear')?.remove();
    bar.querySelector('.rpo-pop')?.remove();
    const readCopies = () => {
      let n = 1;
      try { n = parseInt(localStorage.getItem(copiesKey), 10) || 1; } catch (_) {}
      return Math.min(9, Math.max(1, n));
    };
    const gear = document.createElement('button');
    gear.type = 'button';
    gear.className = 'rpo-gear';
    gear.title = 'Print options';
    gear.setAttribute('aria-label', 'Print options');
    gear.setAttribute('aria-expanded', 'false');
    gear.innerHTML = '<i class="fa fa-gear"></i><span class="rpo-gear-badge" hidden></span>';
    const pop = document.createElement('div');
    pop.className = 'rpo-pop';
    pop.hidden = true;
    pop.innerHTML = `
      <div class="rpo-row">
        <span class="rpo-label">Copies</span>
        <div class="rpo-stepper">
          <button type="button" data-step="-1" aria-label="One copy less"><i class="fa fa-minus"></i></button>
          <span data-copies>1</span>
          <button type="button" data-step="1" aria-label="One copy more"><i class="fa fa-plus"></i></button>
        </div>
      </div>
      <div class="rpo-row">
        <span class="rpo-label">Paper width</span>
        <div class="rpo-seg" role="group" aria-label="Paper width">
          <button type="button" data-paper="58">58 mm</button>
          <button type="button" data-paper="80">80 mm</button>
        </div>
      </div>
      <label class="rpo-row rpo-check">
        <span class="rpo-label">Print straight away next time</span>
        <input type="checkbox" data-direct>
      </label>
      <div class="rpo-hint" data-direct-hint>Skips this preview. Turn it back on here or in Setup - Receipt printer.</div>
      <button type="button" class="rpo-link" data-settings><i class="fa fa-sliders"></i> All printer settings <i class="fa fa-chevron-right"></i></button>`;
    bar.append(gear, pop);

    const copiesEl = pop.querySelector('[data-copies]');
    const badge    = gear.querySelector('.rpo-gear-badge');
    const direct   = pop.querySelector('[data-direct]');
    const hint     = pop.querySelector('[data-direct-hint]');
    const showCopies = n => {
      copiesEl.textContent = n;
      badge.hidden = n < 2;
      badge.textContent = `x${n}`;
    };
    showCopies(readCopies());

    const load = async () => {
      const cfg = await window.electronAPI?.getPrinterConfig?.().catch(() => null) || {};
      const w = cfg.paperWidth === 58 ? '58' : '80';
      pop.querySelectorAll('[data-paper]').forEach(b => b.classList.toggle('is-on', b.dataset.paper === w));
      // Restaurant Bill Settings can force the preview on or off; then this switch has no say.
      const billPick = (typeof _rst !== 'undefined' && _rst.receipt?.bill_print) || 'pos';
      direct.disabled = billPick !== 'pos';
      direct.checked  = billPick === 'pos' ? cfg.showPreview === false : billPick !== 'preview';
      hint.textContent = billPick === 'pos'
        ? 'Skips this preview. Turn it back on here or in Setup - Receipt printer.'
        : 'Set in Restaurant - Bill Settings.';
    };

    const close = () => {
      pop.hidden = true;
      gear.setAttribute('aria-expanded', 'false');
      document.removeEventListener('mousedown', outside, true);
      document.removeEventListener('keydown', onKey, true);
    };
    const outside = e => { if (!pop.contains(e.target) && !gear.contains(e.target)) close(); };
    const onKey = e => { if (e.key === 'Escape') { e.stopPropagation(); e.preventDefault(); close(); } };
    gear.addEventListener('click', async () => {
      if (!pop.hidden) { close(); return; }
      await load();
      pop.hidden = false;
      gear.setAttribute('aria-expanded', 'true');
      document.addEventListener('mousedown', outside, true);
      document.addEventListener('keydown', onKey, true);
    });

    pop.querySelectorAll('[data-step]').forEach(b => b.addEventListener('click', () => {
      const n = Math.min(9, Math.max(1, readCopies() + Number(b.dataset.step)));
      try { localStorage.setItem(copiesKey, String(n)); } catch (_) {}
      showCopies(n);
    }));

    let saving = false;
    const saveCfg = async patch => {
      const cfg = await window.electronAPI.getPrinterConfig().catch(() => null);
      if (!cfg) throw new Error('printer settings not readable');
      await window.electronAPI.setPrinterConfig({ ...cfg, ...patch });
    };
    pop.querySelectorAll('[data-paper]').forEach(b => b.addEventListener('click', async () => {
      if (saving || b.classList.contains('is-on')) return;
      saving = true;
      const w = Number(b.dataset.paper);
      try {
        await saveCfg({ paperWidth: w });
        pop.querySelectorAll('[data-paper]').forEach(x => x.classList.toggle('is-on', x === b));
        paperEls().forEach(el => { if (el) el.dataset.paper = String(w); });
        onPaper(w);
      } catch (err) {
        toast(`Paper width not saved - ${err?.message || err}`, 'error');
      } finally { saving = false; }
    }));
    direct.addEventListener('change', async () => {
      try {
        await saveCfg({ showPreview: !direct.checked });
        toast(direct.checked ? 'Bills will print straight away next time.' : 'The preview will show before printing.', 'success');
      } catch (err) {
        direct.checked = !direct.checked;
        toast(`Not saved - ${err?.message || err}`, 'error');
      }
    });
    pop.querySelector('[data-settings]').addEventListener('click', () => {
      close();
      onSettings();
      // Not Settings - Printer: that tab is hidden when the POS feature is off.
      window.openReceiptPrinterWindow?.();
    });

    return { copies: readCopies, close };
  }

  const SLIP_PRINTER_KEY = 'rst.slipPrinter';

  function slipPreview(c, cfg) {
    const paper = cfg?.paperWidth === 58 ? '58' : '80';
    let el = document.getElementById('rst-slip-modal');
    if (!el) {
      el = document.createElement('div');
      el.id = 'rst-slip-modal';
      el.className = 'modal-overlay';
      el.addEventListener('mousedown', e => { if (e.target === el) el.style.display = 'none'; });
      document.body.appendChild(el);
    }
    el.innerHTML = `<div class="rcpt-shell">
      <div class="rcpt-toolbar">
        <span class="rcpt-toolbar-title"><i class="fa fa-ticket"></i> ${c.kind === 'paid' ? 'Customer copy' : 'Order slip'} · ${esc(c.number)}</span>
        <div class="rcpt-toolbar-actions">
          <button class="rcpt-btn-print" data-print><i class="fa fa-print"></i> Print</button>
          <button class="rcpt-btn-close" data-close><i class="fa fa-xmark"></i> Close</button>
        </div>
      </div>
      <div class="rcpt-printer-bar">
        <label for="rst-slip-printer-sel"><i class="fa fa-print"></i> Printer</label>
        <select id="rst-slip-printer-sel" data-printer><option value="">Loading printers...</option></select>
      </div>
      <div class="rcpt-preview-wrap"><div class="rcpt-paper" data-lang="en" data-paper="${paper}">${slipInner(c)}</div></div>
    </div>`;
    _rcptApplyMarginVars(el.querySelector('.rcpt-paper'));
    el.querySelector('[data-close]').addEventListener('click', () => { el.style.display = 'none'; });
    const sel = el.querySelector('[data-printer]');
    const btn = el.querySelector('[data-print]');
    // Start on the printer used last time here, else the receipt printer from Settings - Printer.
    let saved = null;
    try { saved = localStorage.getItem(SLIP_PRINTER_KEY); } catch (_) {}
    const ready = fillPrinterSelect(sel, saved || cfg?.name || '').then(() => { if (saved === '') sel.value = ''; });
    const opts = printOptions(el.querySelector('.rcpt-printer-bar'), {
      copiesKey:  'rst.slipCopies',
      paperEls:   () => [el.querySelector('.rcpt-paper')],
      onPaper:    w => { cfg = { ...(cfg || {}), paperWidth: w }; },
      onSettings: () => { el.style.display = 'none'; },
    });
    btn.addEventListener('click', async () => {
      if (btn.disabled) return;
      btn.disabled = true;
      btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Printing';
      opts.close();
      await ready;
      const pick = sel.value;
      try { localStorage.setItem(SLIP_PRINTER_KEY, pick); } catch (_) {}
      // The Windows print dialog has its own copies box, so it prints once from here.
      const copies = pick === '' ? 1 : opts.copies();
      let res = null;
      for (let i = 0; i < copies; i++) {
        res = await sendSlip(c, cfg, false, pick);
        if (!res?.success) break;
      }
      btn.disabled = false;
      btn.innerHTML = '<i class="fa fa-print"></i> Print';
      if (res?.success) el.style.display = 'none';
    });
    el.style.display = 'flex';
    return el;
  }

  /** A slip, shown first or printed straight away (Bill Settings). */
  async function showSlip(c, mode = null) {
    const { cfg, preview } = mode || await printMode();
    if (preview) slipPreview(c, cfg);
    else await sendSlip(c, cfg, true);
  }

  let asking = false;
  /** Bill Settings: ask (default), always or never. */
  async function wantsSlip(c) {
    const pick = (typeof _rst !== 'undefined' && _rst.receipt?.customer_copy) || 'ask';
    if (pick === 'never' || !c.number || !c.lines.length) return false;
    if (pick === 'always') return true;
    if (asking) return false;
    asking = true;
    try {
      const paid = c.kind === 'paid';
      return await appConfirm({
        minimal: true,
        title: paid ? 'Print customer copy?' : 'Print order slip?',
        message: paid
          ? `A slip with order number ${c.number} for the customer to keep.`
          : `Order ${c.number} with its items, for the customer to keep.`,
        confirmText: 'Print',
        cancelText: 'Skip',
      });
    } finally {
      asking = false;
    }
  }

  // ── Public ───────────────────────────────────────────────────────────────
  /**
   * After a payment: the paid bill, then the customer copy once the whole bill
   * is paid. Everything is read before the first await, so the caller may clear
   * the tab straight after calling this.
   *   sale: receipt sale from rstReceiptBillSale / rstReceiptPartSale
   *   copy: { orders, cust, total, method } when the bill is now fully paid
   */
  async function afterPayment(sale, copy = null) {
    const c = copy ? slipData(copy.orders, copy.cust || {}, { kind: 'paid', total: copy.total, method: copy.method }) : null;
    const slipToo = c ? await wantsSlip(c) : false;
    let previewOpen = false;
    try {
      previewOpen = await showBill(sale);
    } catch (err) {
      toast(`Bill not printed: ${err?.message || err}`, 'error');
    }
    if (!slipToo) return;
    // One window at a time: the copy's preview follows once the bill preview is closed.
    if (previewOpen) await whenClosed(document.getElementById('receipt-modal'));
    await showSlip(c);
  }

  /**
   * Send to Kitchen: the order slip with the order number and the dishes just
   * sent, for the customer to take to the table or keep to collect the order.
   */
  async function orderSlip(order, items, { added = false, cust = {} } = {}) {
    if (!order) return;
    const lines = (items || []).filter(i => i && i.status !== 'cancelled');
    const total = added
      ? lines.reduce((s, i) => s + (Number(i.line_total) || (Number(i.quantity) || 0) * (Number(i.unit_price) || 0)), 0)
      : Number(order.total) || 0;
    const c = slipData([order], cust, { kind: 'order', items: lines, total, added });
    if (await wantsSlip(c)) await showSlip(c);
  }

  /** Reprint the order slip of a tab's orders (all their dishes), no question asked. */
  function reprintSlip(orders, cust = {}) {
    const list = live(orders);
    if (!list.length) { toast('Nothing has been sent to the kitchen on this tab yet.', 'info'); return; }
    const paid = list.every(o => o.status === 'paid');
    showSlip(slipData(list, cust, { kind: paid ? 'paid' : 'order', total: sum(list, 'total') }));
  }

  /** The bill before payment, in the receipt preview (it has its own Print button). */
  function previewBill(orders, cust = {}) {
    const list = live(orders);
    if (!list.length) { toast('There is no bill on this tab yet.', 'info'); return; }
    const paid    = sum(list, 'paid_amount');
    const balance = sum(list.filter(o => o.status !== 'paid'), 'balance');
    const notes   = paid > 0.005
      ? `Paid so far: ${formatMoney(paid)}\nLeft to pay: ${formatMoney(balance)}`
      : '';
    showReceiptModal(billSale(list, { cust, unpaid: true, title: 'BILL - NOT PAID', notes }));
  }

  /** One part of a split bill: its own receipt lines. */
  function partSale(orders, { cust, items, charges = [], total, sale, method, tendered }) {
    const list = live(orders);
    const rows = items.map(i => ({
      product_name:    dishName(i.name, i.optionsLabel),
      quantity:        i.qty,
      unit_sell_price: Number(i.price) || 0,
      line_total:      r2(i.qty * (Number(i.price) || 0)),
    }));
    return makeSale({
      orders: list, cust, items: rows,
      subtotal: rows.reduce((s, i) => s + i.line_total, 0),
      charges, total, sale, method, tendered,
    });
  }

  window.rstReceiptBillSale     = billSale;
  window.rstReceiptPartSale     = partSale;
  window.rstReceiptAfterPayment = afterPayment;
  window.rstReceiptPreviewBill  = previewBill;
  window.rstReceiptOrderSlip    = orderSlip;
  window.rstReceiptReprintSlip  = reprintSlip;
  window.rstFillPrinterSelect   = fillPrinterSelect;
  window.rstPrintOptions        = printOptions;
})();
