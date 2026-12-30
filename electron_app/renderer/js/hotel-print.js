'use strict';

// Hotel: the printed guest bill, as an A4 page (print window or PDF) or on the receipt printer.
// Takes the bill as BillApiController sends it. Load after hotel-bookings.js; used by hotel-bill.js.
window.HotelPrint = (() => {
  const { plural, nightsBetween, niceDate } = window.HotelTab;
  const { balanceOf, METHODS, roomsText } = window.HotelBookings;
  const SHORT = { day: 'numeric', month: 'short' };
  const DEFAULT_NOTE = 'Thank you for staying with us.';

  const minus = v => `- ${formatMoney(v)}`;
  const qty = n => String(Math.round(n * 100) / 100);
  const guestsOf = b => b.lines.reduce((n, l) => n + l.guests, 0);

  /** Everything that is on the bill, once for both papers. dishes: every dish of a restaurant order, or only its total. */
  function content({ booking: b, charges, restaurant, payments, open, printed }, { dishes = true } = {}) {
    const nights = plural(nightsBetween(b.check_in, b.check_out), 'night');
    const due = balanceOf(b);
    return {
      title: open ? 'GUEST BILL - NOT FINAL' : 'GUEST BILL',
      facts: [
        ['Booking', b.reference], ['Bill number', b.sale_number], ['Printed', new Date().toLocaleString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' })],
      ],
      stay: [
        ['Arrival', niceDate(b.check_in)], ['Departure', niceDate(b.check_out)], [b.stays.length > 1 ? 'Rooms' : 'Room', roomsText(b)], ['Guests', String(guestsOf(b))],
      ],
      guest: [['Phone', b.guest.phone], ['Email', b.guest.email], ['ID or passport', b.guest.id_number]],
      items: [
        ...b.lines.map(l => ({ name: `${l.type_name}, ${nights}`, qty: l.rooms, total: l.total })),
        ...(b.package_name ? [{ name: b.package_name, qty: 1, total: b.package_total }] : []),
        ...charges.map(c => ({ name: c.name, note: [niceDate(c.charged_on, SHORT), c.room_name && `Room ${c.room_name}`].filter(Boolean).join(', '), qty: c.quantity, total: c.total })),
      ],
      sums: [
        ...(b.discount || b.add_ons.length || b.restaurant_total ? [['Subtotal', formatMoney(b.total + b.charges_total)]] : []),
        ...(b.discount ? [[`Discount${b.discount.type === 'percent' ? ` (${qty(b.discount.value)}%)` : ''}`, minus(b.discount.amount)]] : []),
        ...b.add_ons.map(a => [a.name, formatMoney(a.amount)]),
        ...(restaurant.length ? [['Restaurant', formatMoney(b.restaurant_total)]] : []),
      ],
      meals: restaurant.map(r => ({
        name: r.name, note: [r.table, r.room_name && `Room ${r.room_name}`, niceDate(r.charged_on, SHORT)].filter(Boolean).join(', '), total: formatMoney(r.amount),
        dishes: dishes ? r.dishes.map(d => ({ name: d.name, qty: d.quantity, total: formatMoney(d.total) })) : [],
        sums: [...(r.discount ? [['Discount', minus(r.discount)]] : []), ...r.charges.map(x => [x.name, formatMoney(x.amount)])],
      })),
      total: formatMoney(b.bill_total),
      payments: payments.map(p => [`${p.amount < 0 ? 'Given back' : 'Paid'}, ${p.at ? `${niceDateOf(p.at)}, ` : ''}${METHODS[p.method] || 'Other'}`, p.amount < 0 ? `+ ${formatMoney(-p.amount)}` : minus(p.amount)]),
      balance: [due > 0 && b.sale_number ? 'On customer credit' : due < 0 ? 'To give back' : 'To pay', formatMoney(Math.abs(due))],
      taxNumber: printed?.tax_number || '',
      note: printed?.note || DEFAULT_NOTE,
    };
  }
  const niceDateOf = at => new Date(at).toLocaleDateString('en-GB', SHORT);
  const filled = rows => rows.filter(([, v]) => v);

  // ── A4 ──────────────────────────────────────────────────────────────────
  /** The business letterhead, when invoices use it too. Without it: logo, name and address. */
  async function letterhead(geom) {
    const cfg = _isetupGetCfg();
    if (!cfg.lhEnabled) return '';
    try {
      const full = await _fetchLetterhead();
      if (!full?.canvas_json) return '';
      const image = await window.electronAPI.renderCanvasToDataUrl(full.canvas_json, full.width || 794, full.height || 1123);
      return _isetupLhHtml(image?.dataUrl || image, image?.contentHeight || 0, 'header', geom, {}).banner;
    } catch (_) {
      return ''; // the bill still prints
    }
  }

  async function a4(bill, options) {
    const c = content(bill, options), b = bill.booking, s = state.receiptSettings || {};
    const geom = _isetupGeom({ paper: 'a4' });
    const banner = await letterhead(geom);
    const accent = /^#[0-9a-f]{3,8}$/i.test(_isetupGetCfg().color) ? _isetupGetCfg().color : '#1d4ed8';
    const facts = (title, rows, first = '') => `<div><h2>${title}</h2>${first}${filled(rows).map(([k, v]) => `<p><span>${k}</span>${escHtml(v)}</p>`).join('')}</div>`;
    const sum = ([k, v], cls = '') => `<div class="sum ${cls}"><span>${escHtml(k)}</span><b>${escHtml(v)}</b></div>`;
    // A restaurant order: its dishes and own charges, then its total. Or one line, without the dishes
    const cells = (name, n, amount) => `<td>${name}</td><td class="n">${n}</td><td class="n">${escHtml(amount)}</td>`;
    const meal = m => {
      const head = `${escHtml(m.name)}<small>${escHtml(m.note)}</small>`;
      return !m.dishes.length ? `<tr>${cells(head, '1', m.total)}</tr>`
        : `<tr class="meal"><td colspan="3">${head}</td></tr>${m.dishes.map(d => `<tr class="dish">${cells(escHtml(d.name), qty(d.qty), d.total)}</tr>`).join('')}
          ${m.sums.map(([k, v]) => `<tr class="dish">${cells(escHtml(k), '', v)}</tr>`).join('')}<tr class="meal-total">${cells('Order total', '', m.total)}</tr>`;
    };
    const table = (title, rows) => `<table><thead><tr><th>${title}</th><th class="n">Quantity</th><th class="n">Amount</th></tr></thead><tbody>${rows}</tbody></table>`;
    const html = `<!DOCTYPE html><html><head><meta charset="UTF-8"><title>${escHtml(b.reference)}</title><style>
@page{size:A4;margin:14mm 0}@page:first{margin-top:0}
*{box-sizing:border-box;margin:0;padding:0}
body{width:${geom.wPx}px;background:#fff;color:#1f2937;font:12px/1.5 Inter,"Segoe UI",Arial,sans-serif;-webkit-print-color-adjust:exact;print-color-adjust:exact}
.page{padding:${banner ? 6 : 16}mm 16mm 0}
header{display:flex;justify-content:space-between;align-items:flex-start;gap:24px;padding-bottom:16px;border-bottom:2px solid ${accent}}
.logo{display:block;max-width:190px;max-height:70px;margin-bottom:8px}
.biz{font-size:18px;font-weight:700}.addr{white-space:pre-line;color:#6b7280}
.doc{margin-left:auto;text-align:right}.doc h1{font-size:19px;letter-spacing:.04em;color:${accent};white-space:nowrap}.doc p span{margin-right:8px;color:#6b7280}
.cols{display:grid;grid-template-columns:1fr 1fr;gap:28px;margin:20px 0}
h2{margin-bottom:4px;font-size:10px;letter-spacing:.08em;text-transform:uppercase;color:#6b7280}
.cols p span{display:inline-block;width:100px;color:#6b7280}.name{font-size:15px;font-weight:700}
table{width:100%;border-collapse:collapse}
th{padding:8px 6px;font-size:10px;letter-spacing:.06em;text-transform:uppercase;text-align:left;color:#6b7280;border-bottom:1px solid #9ca3af}
td{padding:8px 6px;border-bottom:1px solid #e5e7eb;vertical-align:top}td small{display:block;color:#6b7280;font-size:10.5px}
.n{text-align:right;white-space:nowrap}tr,.sum,footer,.sign{break-inside:avoid}
th.n{width:21%}table+table{margin-top:18px}.meal td{border-bottom:0;padding-bottom:2px;break-after:avoid}.dish td{padding:3px 6px;border-bottom:0;color:#4b5563}.dish td:first-child{padding-left:18px}
.meal-total td{padding:4px 6px 9px;font-weight:600}.meal-total td:first-child{padding-left:18px}.meal-total{break-before:avoid}
.sums{width:320px;margin:12px 0 0 auto;break-inside:avoid}
.sum{display:flex;justify-content:space-between;gap:16px;padding:5px 6px}.sum span{color:#6b7280}.sum b{font-weight:500;white-space:nowrap}
.sum.big{margin:4px 0;padding:9px 6px;border-top:2px solid ${accent};font-size:15px}.sum.big span,.sum.big b,.sum.last span,.sum.last b{color:#111827;font-weight:700}
.sum.last{border-top:1px solid #9ca3af}
.sign{display:flex;justify-content:space-between;gap:60px;margin-top:64px}.sign div{flex:1;padding-top:6px;border-top:1px solid #9ca3af;text-align:center;color:#6b7280}
footer{margin:28px 0 8px;text-align:center;color:#6b7280}
</style></head><body>${banner}<div class="page">
<header>${banner ? '' : `<div>${s.receipt_logo_url ? `<img class="logo" src="${escAttr(s.receipt_logo_url)}" alt="">` : ''}
  <div class="biz">${escHtml(s.business_name || state._bizName || '')}</div><div class="addr">${escHtml(s.receipt_address_line || '')}</div></div>`}
  <div class="doc"><h1>${c.title}</h1>${filled([...c.facts, ['Tax number', c.taxNumber]]).map(([k, v]) => `<p><span>${k}</span>${escHtml(v)}</p>`).join('')}</div></header>
<div class="cols">${facts('Guest', c.guest, `<p class="name">${escHtml(b.guest.name)}</p>`)}${facts('Stay', c.stay)}</div>
${table('Description', c.items.map(i => `<tr><td>${escHtml(i.name)}${i.note ? `<small>${escHtml(i.note)}</small>` : ''}</td><td class="n">${qty(i.qty)}</td><td class="n">${escHtml(formatMoney(i.total))}</td></tr>`).join(''))}${c.meals.length ? table('Restaurant', c.meals.map(meal).join('')) : ''}
<div class="sums">${c.sums.map(r => sum(r)).join('')}${sum(['Total', c.total], 'big')}${c.payments.map(r => sum(r)).join('')}${sum(c.balance, 'last')}</div>
<div class="sign"><div>Guest signature</div><div>For the hotel</div></div>
<footer>${escHtml(c.note)}</footer></div></body></html>`;
    return { html, number: b.reference, docLabel: 'Bill', filename: `Bill ${b.reference}`, width: geom.wPx, height: geom.hPx };
  }

  /** The print window: it can print, save a PDF and share. */
  const printA4 = async (bill, options) => window.electronAPI.openInvoicePrint(await a4(bill, options));

  async function savePdf(bill, options) {
    const doc = await a4(bill, options), api = window.electronAPI;
    // In a browser the print dialog saves the PDF
    const res = api.saveDocPdf ? await api.saveDocPdf(doc) : await api.saveHtmlPdf({ html: doc.html, filename: `${doc.filename}.pdf` });
    if (res?.success) { if (api.saveDocPdf) toast('PDF saved - click to show it in its folder', 'success', () => api.showInFolder(res.path)); }
    else if (!res?.canceled) toast(res?.error || 'Could not save the PDF', 'error');
  }

  // ── Receipt ─────────────────────────────────────────────────────────────
  /** Split at spaces: a receipt line has a fixed number of letters. */
  const wrap = (text, width) => text.split(/\s+/).reduce((lines, word) => {
    const last = lines[lines.length - 1];
    if (`${last} ${word}`.trim().length <= width) lines[lines.length - 1] = `${last} ${word}`.trim(); else lines.push(word);
    return lines;
  }, ['']).join('\n');

  async function printReceipt(bill, options) {
    const { printDoc, meta, rcptHead, escposBase } = window.InstallmentSale._;
    const c = content(bill, options), b = bill.booking;
    const cfg = await window.electronAPI.getPrinterConfig().catch(() => null);
    const facts = filled([['Tax No.', c.taxNumber], ['Bill No.', b.sale_number], ...c.stay, ['Phone', b.guest.phone]]);
    const items = c.items.map(i => [i.qty === 1 ? i.name : `${qty(i.qty)} x ${i.name}`, formatMoney(i.total)]);
    // Dishes one by one: the name of the order, what is in it, its total. Without dishes: one row
    const meals = c.meals.flatMap(m => m.dishes.length
      ? [[m.name, ''], ...m.dishes.map(d => [`  ${d.qty} x ${d.name}`, d.total]), ...m.sums.map(([k, v]) => [`  ${k}`, v]), ['  Order total', m.total]]
      : [[m.name, m.total]]);
    const row = ([k, v], cls = '') => `<div class="rcpt-total-row ${cls}"><span${/^ /.test(k) ? ' style="padding-left:3mm"' : ''}>${escHtml(k)}</span><span style="white-space:nowrap;padding-left:8px">${escHtml(v)}</span></div>`;
    const line = '<hr class="rcpt-divider">';
    const inner = `${rcptHead()}${line}<div style="text-align:center;font-weight:700">${c.title}</div>${line}
      ${[['Booking', b.reference], ['Printed', c.facts[2][1]], ['Guest', b.guest.name], ...facts].map(([k, v]) => meta(k, v)).join('')}${line}
      <div class="rcpt-totals">${items.map(r => row(r)).join('')}${meals.length ? line + meals.map(r => row(r)).join('') + line : ''}${c.sums.map(r => row(r)).join('')}${row(['Total', c.total], 'grand')}${c.payments.map(r => row(r)).join('')}${row(c.balance, 'grand')}</div>
      <div class="rcpt-thank">${escHtml(c.note)}</div>`;
    const escpos = {
      ...escposBase(wrap(c.note, cfg?.paperWidth === 58 ? 30 : 44)), title: c.title, numberLabel: 'Booking:', saleNumber: b.reference, date: c.facts[2][1], customer: b.guest.name,
      extraRows: facts, ticketLines: [], ticketTotals: [...items, ...meals, ...c.sums, ['Total', c.total, true], ...c.payments, [...c.balance, true]],
    };
    await printDoc(`Bill · ${b.reference}`, [{ inner, escpos }]);
  }

  return { a4: printA4, receipt: printReceipt, pdf: savePdf };
})();
