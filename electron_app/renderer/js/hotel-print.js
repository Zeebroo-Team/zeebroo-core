'use strict';

// Hotel: the printed guest bill, as an A4 page (print window or PDF) or on the receipt printer,
// and the registration card that the guest signs at check-in (A4).
// Takes the bill as BillApiController sends it. Load after hotel-bookings.js; used by hotel-bill.js.
window.HotelPrint = (() => {
  const { plural, nightsBetween, niceDate, today, errorOf } = window.HotelTab;
  const { balanceOf, METHODS, roomsText, stayItems, addOnItems } = window.HotelBookings;
  const Currency = window.HotelCurrency;
  const SHORT = { day: 'numeric', month: 'short' };
  const DEFAULT_NOTE = 'Thank you for staying with us.';

  const minus = v => `- ${formatMoney(v)}`;
  const qty = n => String(Math.round(n * 100) / 100);
  const guestsOf = b => b.lines.reduce((n, l) => n + l.guests, 0);

  /** Everything that is on the bill, once for both papers. dishes: every dish of a restaurant order, or only its total. */
  function content({ booking: b, charges, restaurant, tours, payments, open, printed }, { dishes = true, currency = '' } = {}) {
    const rates = b.bill_currencies;
    const money = v => Currency.show(v, currency, rates), less = v => `- ${money(v)}`;
    const due = balanceOf(b);
    return {
      money, rate: currency ? Currency.rateText(currency, rates) : '', // on a bill in USD or EUR
      title: open ? 'GUEST BILL - NOT FINAL' : 'GUEST BILL',
      facts: [
        ['Booking', b.reference], ['Bill number', b.sale_number], ['Printed', new Date().toLocaleString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' })],
      ],
      stay: [
        ['Arrival', niceDate(b.check_in)], ['Departure', niceDate(b.check_out)], [b.stays.length > 1 ? 'Rooms' : 'Room', roomsText(b)], ['Guests', String(guestsOf(b))],
      ],
      guest: [['Phone', b.guest.phone], ['Email', b.guest.email], ['ID or passport', b.guest.id_number]],
      items: [
        ...stayItems(b, money),
        ...charges.map(c => ({ name: c.name, note: [niceDate(c.charged_on, SHORT), c.room_name && `Room ${c.room_name}`].filter(Boolean).join(', '), qty: c.quantity, total: c.total })),
        ...tours.map(t => ({ name: t.name, note: niceDate(t.service_date, SHORT), qty: 1, total: t.price })),
      ],
      sums: [
        ...(b.discount || b.add_ons.length || b.restaurant_total || b.tours_total ? [['Subtotal', money(b.total + b.charges_total)]] : []),
        ...(b.discount ? [[`Discount${b.discount.type === 'percent' ? ` (${qty(b.discount.value)}%)` : ''}`, less(b.discount.amount)]] : []),
        ...addOnItems(b, money).map(a => [a.name, money(a.amount), a.how]),
        ...(restaurant.length ? [['Restaurant', money(b.restaurant_total)]] : []),
        ...(tours.length ? [['Tours and taxis', money(b.tours_total)]] : []),
      ],
      meals: restaurant.map(r => ({
        name: r.name, note: [r.table, r.room_name && `Room ${r.room_name}`, niceDate(r.charged_on, SHORT)].filter(Boolean).join(', '), total: money(r.amount),
        dishes: dishes ? r.dishes.map(d => ({ name: d.name, qty: d.quantity, total: money(d.total) })) : [],
        sums: [...(r.discount ? [['Discount', less(r.discount)]] : []), ...r.charges.map(x => [x.name, money(x.amount)])],
      })),
      total: money(b.bill_total),
      payments: [...(b.company_total > 0 ? [[`${b.company.name} pays`, less(b.company_total)]] : []), ...(b.website_total > 0 ? [[`Paid to ${b.source.name}`, less(b.website_total)]] : []), ...payments.map(p => [`${p.amount < 0 ? 'Given back' : 'Paid'}, ${p.at ? `${niceDateOf(p.at)}, ` : ''}${METHODS[p.method] || 'Other'}${p.foreign ? `, ${Currency.paidText(p.foreign)}` : ''}`, p.amount < 0 ? `+ ${money(-p.amount)}` : less(p.amount)])],
      balance: [due > 0 && b.sale_number ? 'On customer credit' : due < 0 ? 'To give back' : 'To pay', money(Math.abs(due))],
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

  const factsHtml = (title, rows, first = '') => `<div><h2>${title}</h2>${first}${filled(rows).map(([k, v]) => `<p><span>${k}</span>${escHtml(v)}</p>`).join('')}</div>`;

  /** An A4 page with the letterhead or the business name on top. b: the booking. */
  async function sheet(b, { title, facts, body, label }) {
    const s = state.receiptSettings || {};
    const geom = _isetupGeom({ paper: 'a4' });
    const banner = await letterhead(geom);
    const accent = /^#[0-9a-f]{3,8}$/i.test(_isetupGetCfg().color) ? _isetupGetCfg().color : '#1d4ed8';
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
.sum{display:flex;justify-content:space-between;gap:16px;padding:5px 6px}.sum span{color:#6b7280}.sum small{display:block;font-size:10.5px}.sum b{font-weight:500;white-space:nowrap}
.sum.big{margin:4px 0;padding:9px 6px;border-top:2px solid ${accent};font-size:15px}.sum.big span,.sum.big b,.sum.last span,.sum.last b{color:#111827;font-weight:700}
.sum.last{border-top:1px solid #9ca3af}
.sign{display:flex;justify-content:space-between;gap:60px;margin-top:64px}.sign div{flex:1;padding-top:6px;border-top:1px solid #9ca3af;text-align:center;color:#6b7280}
footer{margin:28px 0 8px;text-align:center;color:#6b7280}
.blank{display:flex;align-items:flex-end;padding:9px 0 3px;border-bottom:1px solid #9ca3af}.blank span{flex:0 0 130px;color:#6b7280}.blank b{min-width:0;overflow-wrap:anywhere;font-weight:600}
.two{display:grid;grid-template-columns:1fr 1fr;gap:0 28px;margin-bottom:20px}.two h2{grid-column:1/-1;margin:0}
.rules{margin-top:4px;padding:10px 12px;border:1px solid #d1d5db;border-radius:6px;white-space:pre-line}
</style></head><body>${banner}<div class="page">
<header>${banner ? '' : `<div>${s.receipt_logo_url ? `<img class="logo" src="${escAttr(s.receipt_logo_url)}" alt="">` : ''}
  <div class="biz">${escHtml(s.business_name || state._bizName || '')}</div><div class="addr">${escHtml(s.receipt_address_line || '')}</div></div>`}
  <div class="doc"><h1>${title}</h1>${filled(facts).map(([k, v]) => `<p><span>${k}</span>${escHtml(v)}</p>`).join('')}</div></header>
${body}</div></body></html>`;
    return { html, number: b.reference, docLabel: label, filename: `${label} ${b.reference}`, width: geom.wPx, height: geom.hPx };
  }

  async function a4(bill, options) {
    const c = content(bill, options), b = bill.booking;
    const sum = ([k, v, how], cls = '') => `<div class="sum ${cls}"><span>${escHtml(k)}${how ? `<small>${escHtml(how)}</small>` : ''}</span><b>${escHtml(v)}</b></div>`;
    // A restaurant order: its dishes and own charges, then its total. Or one line, without the dishes
    const cells = (name, n, amount) => `<td>${name}</td><td class="n">${n}</td><td class="n">${escHtml(amount)}</td>`;
    const meal = m => {
      const head = `${escHtml(m.name)}<small>${escHtml(m.note)}</small>`;
      return !m.dishes.length ? `<tr>${cells(head, '1', m.total)}</tr>`
        : `<tr class="meal"><td colspan="3">${head}</td></tr>${m.dishes.map(d => `<tr class="dish">${cells(escHtml(d.name), qty(d.qty), d.total)}</tr>`).join('')}
          ${m.sums.map(([k, v]) => `<tr class="dish">${cells(escHtml(k), '', v)}</tr>`).join('')}<tr class="meal-total">${cells('Order total', '', m.total)}</tr>`;
    };
    const table = (title, rows) => `<table><thead><tr><th>${title}</th><th class="n">Quantity</th><th class="n">Amount</th></tr></thead><tbody>${rows}</tbody></table>`;
    return sheet(b, {
      title: c.title, facts: [...c.facts, ['Tax number', c.taxNumber], ['Rate', c.rate]], label: 'Bill',
      body: `<div class="cols">${factsHtml('Guest', c.guest, `<p class="name">${escHtml(b.guest.name)}</p>`)}${factsHtml('Stay', c.stay)}</div>
${table('Description', c.items.map(i => `<tr><td>${escHtml(i.name)}${i.how || i.note ? `<small>${escHtml(i.how || i.note)}</small>` : ''}</td><td class="n">${qty(i.qty)}</td><td class="n">${escHtml(c.money(i.total))}</td></tr>`).join(''))}${c.meals.length ? table('Restaurant', c.meals.map(meal).join('')) : ''}
<div class="sums">${c.sums.map(r => sum(r)).join('')}${sum(['Total', c.total], 'big')}${c.payments.map(r => sum(r)).join('')}${sum(c.balance, 'last')}</div>
<div class="sign"><div>Guest signature</div><div>For the hotel</div></div>
<footer>${escHtml(c.note)}</footer>`,
    });
  }

  /** For the guest to fill in and sign. rooms: the names chosen at check-in, before they are saved. */
  async function card(b, rooms = null) {
    const res = await API.hotelMessages(b.id);
    if (res.status !== 200) throw new Error(errorOf(res, 'Could not load the hotel details.'));
    const { house } = res.body.data;
    const time = t => t ? new Date(`2000-01-01T${t}`).toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' }) : '';
    const blank = (label, value = '') => `<div class="blank"><span>${label}</span><b>${escHtml(value || '')}</b></div>`;
    const guests = guestsOf(b), due = balanceOf(b), names = rooms?.length ? rooms.join(', ') : b.stays.length ? roomsText(b) : '';
    await window.electronAPI.openInvoicePrint(await sheet(b, {
      title: 'REGISTRATION CARD', facts: [['Booking', b.reference], ['Printed', niceDate(today())]], label: 'Registration card',
      body: `<div class="cols">${factsHtml('Stay', [['Arrival', niceDate(b.check_in)], ['Departure', niceDate(b.check_out)], ['Nights', String(nightsBetween(b.check_in, b.check_out))],
          ['Check-in from', time(house.check_in_time)], ['Check-out until', time(house.check_out_time)]])}
        ${factsHtml('Room', [['Room', names || '____________'], ['Room type', b.lines.map(l => `${l.rooms} x ${l.type_name}`).join(', ')], ['Package', b.package_name], ['Guests', String(guests)],
          ['Guest page code', house.guest_page ? b.stays.map(s => s.guest_code && (b.stays.length > 1 ? `${s.room_name}: ${s.guest_code}` : s.guest_code)).filter(Boolean).join(', ') : ''],
          ['Booked from', b.source && [b.source.name, b.source.ref].filter(Boolean).join(', ')], ['Total', b.guest_total + b.website_total > 0 ? formatMoney(b.guest_total + b.website_total) : ''], ['Paid by', b.company_total > 0 ? `${b.company.name}${b.guest_total > 0 ? ' (rooms and package)' : ''}` : ''], [b.website_total > 0 ? 'Paid there' : '', b.website_total > 0 ? formatMoney(b.website_total) : ''], ['Paid', b.paid_total ? formatMoney(b.paid_total) : ''], ['To pay', due > 0 ? formatMoney(due) : '']])}</div>
        <div class="two"><h2>Guest</h2>${blank('Name', b.guest.name)}${blank('ID or passport', b.guest.id_number)}${blank('Phone', b.guest.phone)}${blank('Email', b.guest.email)}
          ${blank('Nationality', b.guest.nationality)}${blank('Date of birth', b.guest.birth_date && niceDate(b.guest.birth_date))}${blank('Address', b.guest.address)}${blank('Vehicle number', b.vehicle_number)}</div>
        ${guests > 1 ? `<div class="two"><h2>Other guests</h2>${Array.from({ length: Math.min(guests - 1, 10) }, () => blank('Name') + blank('ID or passport')).join('')}</div>` : ''}
        ${house.rules ? `<h2>Hotel rules</h2><div class="rules">${escHtml(house.rules)}</div>` : ''}
        <div class="sign"><div>Guest signature</div><div>Date</div><div>For the hotel</div></div>`,
    }));
  }

  /** The print window: it can print, save a PDF and share. */
  const printA4 = async (bill, options) => window.electronAPI.openInvoicePrint(await a4(bill, options));

  const savePdf = async (bill, options) => saveDoc(await a4(bill, options));

  async function saveDoc(doc) {
    const api = window.electronAPI;
    // In a browser the print dialog saves the PDF
    const res = api.saveDocPdf ? await api.saveDocPdf(doc) : await api.saveHtmlPdf({ html: doc.html, filename: `${doc.filename}.pdf` });
    if (res?.success) { if (api.saveDocPdf) toast('PDF saved - click to show it in its folder', 'success', () => api.showInFolder(res.path)); }
    else if (!res?.canceled) toast(res?.error || 'Could not save the PDF', 'error');
  }

  /** A company invoice, as InvoiceApiController sends it. as: 'print' or 'pdf'. */
  async function invoice(i, as) {
    const c = i.contact, period = niceDate(`${i.month}-01`, { month: 'long', year: 'numeric' });
    const sum = (k, v, cls = '') => `<div class="sum ${cls}"><span>${k}</span><b>${escHtml(v)}</b></div>`;
    const doc = await sheet(i, {
      title: 'INVOICE', facts: [['Invoice', i.reference], ['Tax number', i.printed?.tax_number]], label: 'Invoice',
      body: `<div class="cols">${factsHtml('Invoice to', [['Contact', c.contact_person], ['Address', c.address], ['Phone', c.phone], ['Email', c.email], ['Tax number', c.tax_number]], `<p class="name">${escHtml(c.name)}</p>`)}
          ${factsHtml('Details', [['For', period], ['Date', niceDate(i.issued_on)], ['Pay before', niceDate(i.due_on)]])}</div>
        <table><thead><tr><th>Guest</th><th>Booking</th><th>Stay</th><th>Room</th><th class="n">Amount</th></tr></thead><tbody>${i.lines.map(l => `<tr><td>${escHtml(l.guest)}${l.covers === 'stay' ? '<small>Rooms and package</small>' : ''}</td>
          <td>${l.booking}</td><td>${niceDate(l.check_in, SHORT)} - ${niceDate(l.check_out, SHORT)}</td><td>${escHtml(l.rooms)}</td><td class="n">${escHtml(formatMoney(l.amount))}</td></tr>`).join('')}</tbody></table>
        <div class="sums">${sum('Total', formatMoney(i.total), 'big')}${i.paid > 0 ? sum('Paid', minus(i.paid)) + sum('To pay', formatMoney(i.left), 'last') : ''}</div>
        <div class="sign"><div>Received by</div><div>For the hotel</div></div>
        <footer>${escHtml(i.printed?.note || 'Thank you for your business.')}</footer>`,
    });
    await (as === 'pdf' ? saveDoc(doc) : window.electronAPI.openInvoicePrint(doc));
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
    const width = cfg?.paperWidth === 58 ? 30 : 44;
    const facts = filled([['Tax No.', c.taxNumber], ['Bill No.', b.sale_number], ...c.stay, ['Phone', b.guest.phone], ['Rate', c.rate]]);
    // The calculation goes on its own line under the name
    const how = text => text ? wrap(text, width - 4).split('\n').map(l => [`  ${l}`, '']) : [];
    const items = c.items.flatMap(i => [[i.qty === 1 ? i.name : `${qty(i.qty)} x ${i.name}`, c.money(i.total)], ...how(i.how)]);
    const sums = c.sums.flatMap(([k, v, text]) => [[k, v], ...how(text)]);
    // Dishes one by one: the name of the order, what is in it, its total. Without dishes: one row
    const meals = c.meals.flatMap(m => m.dishes.length
      ? [[m.name, ''], ...m.dishes.map(d => [`  ${d.qty} x ${d.name}`, d.total]), ...m.sums.map(([k, v]) => [`  ${k}`, v]), ['  Order total', m.total]]
      : [[m.name, m.total]]);
    const row = ([k, v], cls = '') => `<div class="rcpt-total-row ${cls}"><span${/^ /.test(k) ? ' style="padding-left:3mm"' : ''}>${escHtml(k)}</span><span style="white-space:nowrap;padding-left:8px">${escHtml(v)}</span></div>`;
    const line = '<hr class="rcpt-divider">';
    const inner = `${rcptHead()}${line}<div style="text-align:center;font-weight:700">${c.title}</div>${line}
      ${[['Booking', b.reference], ['Printed', c.facts[2][1]], ['Guest', b.guest.name], ...facts].map(([k, v]) => meta(k, v)).join('')}${line}
      <div class="rcpt-totals">${items.map(r => row(r)).join('')}${meals.length ? line + meals.map(r => row(r)).join('') + line : ''}${sums.map(r => row(r)).join('')}${row(['Total', c.total], 'grand')}${c.payments.map(r => row(r)).join('')}${row(c.balance, 'grand')}</div>
      <div class="rcpt-thank">${escHtml(c.note)}</div>`;
    const escpos = {
      ...escposBase(wrap(c.note, width)), title: c.title, numberLabel: 'Booking:', saleNumber: b.reference, date: c.facts[2][1], customer: b.guest.name,
      extraRows: facts, ticketLines: [], ticketTotals: [...items, ...meals, ...sums, ['Total', c.total, true], ...c.payments, [...c.balance, true]],
    };
    await printDoc(`Bill · ${b.reference}`, [{ inner, escpos }]);
  }

  return { a4: printA4, receipt: printReceipt, pdf: savePdf, card, invoice };
})();
