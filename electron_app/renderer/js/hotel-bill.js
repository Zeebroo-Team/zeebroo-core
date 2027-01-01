'use strict';

// Hotel: the guest's bill. Rooms, package, extra charges, restaurant orders, discount, payments and what is left to pay, with
// the history of changes. Opened from the front desk, a booking and check-out.
// Server side: Modules/Hotel BillApiController. Load after hotel-bookings.js.
window.HotelBill = (() => {
  const { errorOf, plural, today, niceDate } = window.HotelTab;
  const { balanceOf, METHODS, roomsText, stayRows, BILL_TO, payerRow } = window.HotelBookings;
  const Currency = window.HotelCurrency;
  const SHORT = { day: 'numeric', month: 'short' };
  const win = $('#hbl-window');
  let w = null;    // { bill, step, onClose, charge, meal, type, paper, dishes, show, left }
  let busy = false;

  const r2 = v => Math.round((Number(v) || 0) * 100) / 100;
  const val = id => $(id)?.value.trim() ?? '';
  const pct = v => `${r2(v)}%`;
  const row = (label, value, cls = '') => `<div class="hbk-sum-row ${cls}"><span>${escHtml(label)}</span><b>${escHtml(value)}</b></div>`;
  const top = (icon, name, big, small = '') => `<div class="hbk-sum-top"><span class="htl-card-ico"><i class="fa ${icon}"></i></span>
    <div class="hbk-sum-name">${escHtml(name)}</div><div class="hbk-sum-price">${escHtml(big)}</div>${small ? `<div class="hbl-sub">${escHtml(small)}</div>` : ''}</div>`;
  const req = label => `<span>${label} <span class="mac-required">*</span></span>`;
  /** A reason to type, with common ones to click. */
  const reasonHtml = (value, ideas) => `<label class="mac-field">${req('Reason')}<input type="text" class="po-field-input" id="hbl-reason" maxlength="200" value="${escAttr(value)}"></label>
    <div class="htl-chips hbl-chips">${ideas.map(r => `<button type="button" class="htl-chip" data-reason="${escAttr(r)}">${escHtml(r)}</button>`).join('')}</div>`;
  const subtotal = () => r2(w.bill.booking.total + w.bill.booking.charges_total);

  /** Where and when the guest ate. */
  const mealInfo = m => [m.table, m.room_name && `Room ${m.room_name}`, niceDate(m.charged_on, SHORT)].filter(Boolean).join(' · ');

  const tourInfo = t => [niceDate(t.service_date, SHORT), t.service_time, plural(t.people, 'person').replace('persons', 'people')].filter(Boolean).join(' · ');

  const methodOptions = Object.entries(METHODS).map(([k, v]) => `<option value="${k}">${v}</option>`).join('');
  const when = at => at ? new Date(at).toLocaleString('en-GB', { ...SHORT, hour: '2-digit', minute: '2-digit' }) : '';

  /** The last payment that finishes a bill, at check-out and for a bill that was opened again. */
  const settle = {
    /** id: of the dropdown, another one in each window. */
    html: (b, id) => {
      const due = balanceOf(b);
      const note = '<p class="hbl-credit" data-settle="credit" role="status"></p>';
      return due > 0 ? `${Currency.html({ field: '[data-settle="paid"]', due, rates: b.currencies })}<div class="rst-pow-grid"><label class="mac-field">Paid now<input type="number" class="po-field-input" data-settle="paid" min="0" step="0.01" value="${due.toFixed(2)}" data-wheel-blur></label>
          <div class="mac-field"><label for="${id}">Paid by</label><select class="po-field-input" id="${id}" data-settle="method">${methodOptions}</select></div></div>${Currency.givenHtml('[data-settle="method"]')}${note}`
        : due < 0 ? `<div class="mac-field hfd-date"><label for="${id}">Given back by</label><select class="po-field-input" id="${id}" data-settle="method">${methodOptions}</select></div>${Currency.html({ refund: -due, held: b.foreign_paid || [] })}${b.company_total > 0 ? note : ''}` : b.company_total > 0 ? note : '';
    },
    typed: root => Currency.read(root, '[data-settle="paid"]'),
    paid: root => settle.typed(root).value, // in own currency
    /** Says what stays unpaid and where it goes, before anything is saved. */
    live: (root, b) => {
      const note = root.querySelector('[data-settle="credit"]');
      if (!note) return;
      if (b.company_total > 0) {
        note.textContent = `${formatMoney(b.company_total)} goes on the credit of ${b.company.name}.`;
        return;
      }
      const left = r2(balanceOf(b) - settle.paid(root));
      note.textContent = left > 0 ? `${formatMoney(left)} is not paid. It goes on the customer credit of ${b.guest.name}.` : '';
      note.style.display = left > 0 ? '' : 'none';
    },
    check: (root, b) => settle.paid(root) < 0 ? 'The payment cannot be below zero.'
      : settle.paid(root) > Math.max(0, balanceOf(b)) ? `The payment cannot be more than what is left to pay.${Currency.noteHint(settle.typed(root))}`
      : settle.typed(root).givenProblem ? settle.typed(root).givenProblem
      : b.company_total > 0 && r2(balanceOf(b) - settle.paid(root)) > 0 ? 'The guest has to pay this part in full now. Only the company pays later.' : '',
    body: (root, b) => {
      const typed = settle.typed(root), paid = typed.value, due = balanceOf(b);
      return { today: today(), total: b.bill_total, company_total: b.company_total ?? 0, website_total: b.website_total ?? 0, paid_total: b.paid_total, paid_amount: typed.amount, paid_currency: typed.currency, rate: typed.rate, given: typed.given, change: typed.change, credit: !(b.company_total > 0) && r2(due - paid) > 0,
        paid_method: paid || due < 0 ? root.querySelector('[data-settle="method"]').value : null };
    },
  };

  /** Who pays, with the name of the company. */
  const payerText = (billTo, b) => BILL_TO[billTo || 'guest'].replace('Company', () => b.company.name);

  // ── Steps ───────────────────────────────────────────────────────────────
  const STEPS = {
    bill: {
      title: () => `Bill ${w.bill.booking.reference}`, size: 'is-booking',
      html: () => {
        const { booking: b, charges, restaurant, tours, payments, history, open } = w.bill;
        const due = balanceOf(b), closed = ['cancelled', 'no_show'].includes(b.status);
        const rooms = b.stays.length ? `${b.stays.length === 1 ? 'Room' : 'Rooms'} ${roomsText(b)} · ` : '';
        return `${top('fa-receipt', b.guest.name, shown(b.bill_total), `${rooms}${niceDate(b.check_in, SHORT)} - ${niceDate(b.check_out, SHORT)}${b.source ? ` · ${b.source.name}` : ''}${b.sale_number ? ` · ${b.sale_number}` : ''}`)}${Currency.viewHtml(w.show, b.bill_currencies)}
          <div class="hbk-cols"><div><div class="hbk-group">${stayRows(b, shown)}</div>
          <div class="hbk-head">Extra charges</div>
          <div class="hbk-group">${charges.map(c => `<div class="hbk-sum-row hbl-charge"><div class="htl-info"><div>${escHtml(c.name)}</div>
            <small>${escHtml([c.quantity === 1 ? '' : `${c.quantity} x ${shown(c.price)}`, c.room_name ? `Room ${c.room_name}` : '', niceDate(c.charged_on, SHORT)].filter(Boolean).join(' · '))}</small></div>
            <b>${escHtml(shown(c.total))}</b>${open ? `<button type="button" class="hbl-remove" data-remove="${c.id}" title="Remove" aria-label="Remove ${escAttr(c.name)}"><i class="fa fa-circle-minus"></i></button>` : ''}</div>`).join('')
            || '<div class="hbk-sum-row"><span>None yet</span></div>'}</div>
          ${restaurant.length ? `<div class="hbk-head">Restaurant</div><div class="hbk-group">${restaurant.map(r => `<button type="button" class="hbk-sum-row hbl-charge hbl-meal" data-meal="${r.id}"><span class="htl-info"><span>${escHtml(r.name)}</span>
            <small>${escHtml(mealInfo(r))}</small></span><b>${escHtml(shown(r.amount))}</b><i class="fa fa-chevron-right"></i></button>`).join('')}</div>` : ''}
          ${tours.length ? `<div class="hbk-head">Tours and taxis</div><div class="hbk-group">${tours.map(t => `<div class="hbk-sum-row hbl-charge"><div class="htl-info"><div>${escHtml(t.name)}</div>
            <small>${escHtml(tourInfo(t))}</small></div><b>${escHtml(shown(t.price))}</b></div>`).join('')}</div>${open ? '<p class="htl-hint">Change or cancel these in Tours &amp; Taxi.</p>' : ''}` : ''}</div>
          <div><div class="hbk-group">${charges.length || b.discount || b.add_ons.length || restaurant.length || tours.length ? row('Subtotal', shown(subtotal())) : ''}
            ${b.discount ? row(`Discount${b.discount.type === 'percent' ? ` (${pct(b.discount.value)})` : ''} · ${b.discount.reason}`, `- ${shown(b.discount.amount)}`) : ''}
            ${b.add_ons.map(a => row(a.name, shown(a.amount))).join('')}
            ${restaurant.length ? row('Restaurant', shown(b.restaurant_total)) : ''}
            ${tours.length ? row('Tours and taxis', shown(b.tours_total)) : ''}
            ${row('Total', shown(b.bill_total), 'is-strong')}${payerRow(b, b.company, shown)}
            </div>
          ${b.company && open ? `<div class="hbk-group"><button type="button" class="hbk-sum-row hbl-charge hbl-meal" data-payer><span class="htl-info"><span>Who pays</span><small>${escHtml(payerText(b.bill_to, b))}</small></span><i class="fa fa-chevron-right"></i></button></div>` : ''}
          ${payments.length ? '<div class="hbk-head">Payments</div>' : ''}
          <div class="hbk-group">${payments.map(p => `<div class="hbk-sum-row hbl-charge"><div class="htl-info"><div>${p.amount < 0 ? 'Given back' : 'Paid'} (${METHODS[p.method] || 'Other'})</div>
            <small>${escHtml([Currency.paidText(p.foreign), Currency.changeText(p.foreign), p.note, p.by, when(p.at)].filter(Boolean).join(' · '))}</small></div><b>${p.amount < 0 ? '+' : '-'} ${escHtml(shown(Math.abs(p.amount)))}</b></div>`).join('')}
            ${closed ? row(b.sale_number && b.paid_total > 0 ? 'Advance kept' : 'Paid', shown(b.paid_total), 'is-strong') : row(due > 0 && b.sale_number ? 'On customer credit' : due < 0 ? 'To give back' : 'To pay', shown(Math.abs(due)), 'is-strong')}</div>
          ${open ? '' : `<p class="htl-hint">${closed ? 'This booking is closed' : 'The guest is checked out'}, so the bill cannot change.</p>`}
          ${b.bill_reopened ? '<p class="htl-hint">This bill was opened again. Make your changes, then click Finish bill to save it as a sale.</p>' : ''}</div></div>
          ${history.length ? `<details class="hbl-history"><summary>History</summary><div class="hbk-group">${history.map(h => `<div class="hbk-sum-row hbl-charge"><div class="htl-info"><div>${escHtml(h.text)}</div>
            <small>${escHtml([h.reason, h.by, when(h.at)].filter(Boolean).join(' · '))}</small></div></div>`).join('')}</div></details>` : ''}`;
      },
      footer: () => {
        const { open, booking: b } = w.bill;
        if (!open && b.status !== 'checked_out') return btn('close', 'Close', 'po-btn-primary');
        if (!open) return (hasMemberPerm('hotel_reopen_bill') ? btn('reopen', 'Open again') : '') + btn('close', 'Close') + btn('print', 'Print', 'po-btn-primary');
        const again = b.bill_reopened;
        return btn('print', 'Print') + (hasMemberPerm('hotel_discount') ? btn('discount', 'Discount') : '') + btn('charge', 'Add charge')
          + (again || balanceOf(b) > 0 || b.paid_total > 0 ? btn('pay', 'Payment', again ? undefined : 'po-btn-primary') : '') + (again ? btn('finish', 'Finish bill', 'po-btn-primary') : '');
      },
    },

    charge: {
      title: () => 'Add Charge', focus: () => w.bill.items.length ? '' : '#hbl-name',
      html: () => {
        const { items, booking: b } = w.bill;
        return `${items.length ? `<div class="hbk-head">Price list</div><div class="hbk-packs hbl-items">${items.map(i => `<button type="button" class="hbk-pack" aria-pressed="false" data-item="${i.id}">
            <i class="fa fa-circle"></i><b>${escHtml(i.name)}</b><small>${escHtml(formatMoney(i.price) + (i.stock == null ? '' : i.stock > 0 ? ` - ${i.stock} left` : ' - none left'))}</small></button>`).join('')}</div>` : ''}
          <div class="rst-pow-grid"><label class="mac-field rst-pow-full">${req(items.length ? 'Charge, or type another one' : 'Charge')}<input type="text" class="po-field-input" id="hbl-name" maxlength="80" autocomplete="off" placeholder="Laundry, minibar, airport pickup..."></label>
          <label class="mac-field">${req('Price')}<input type="number" class="po-field-input" id="hbl-price" min="0" step="0.01" placeholder="0.00" data-wheel-blur></label>
          <label class="mac-field">${req('Quantity')}<input type="number" class="po-field-input" id="hbl-qty" min="0.01" step="any" value="1" data-wheel-blur></label>
          ${b.stays.length > 1 ? `<div class="mac-field rst-pow-full"><label for="hbl-stay">For</label><select class="po-field-input" id="hbl-stay"><option value="">The whole booking</option>${b.stays.map(s => `<option value="${s.id}">Room ${escHtml(s.room_name)}</option>`).join('')}</select></div>` : ''}</div>
          ${items.length ? '' : '<p class="htl-hint">Add charges you use often in Rooms &amp; Rates, Services &amp; Items. You can then pick them here.</p>'}`;
      },
      live: () => {
        const name = val('#hbl-name').toLowerCase();
        $$('#hbl-form [data-item]').forEach(t => {
          const on = w.bill.items.find(i => i.id === Number(t.dataset.item)).name.toLowerCase() === name;
          t.classList.toggle('is-on', on);
          t.setAttribute('aria-pressed', on);
          t.querySelector('i').className = `fa ${on ? 'fa-circle-check' : 'fa-circle'}`;
        });
        const total = r2(val('#hbl-price') * val('#hbl-qty'));
        $('#hbl-info').textContent = total > 0 ? `Total ${formatMoney(total)}` : '';
      },
      footer: () => btn('back', 'Back') + btn('save', 'Add to bill', 'po-btn-primary'),
      check: () => !val('#hbl-name') ? 'Choose or type a charge.' : val('#hbl-price') === '' || val('#hbl-price') < 0 ? 'Enter the price. Use 0 when it is free.'
        : !(val('#hbl-qty') > 0) ? 'Enter the quantity.' : '',
      send: b => API.hotelAddCharge(b.id, { name: val('#hbl-name'), price: Number(val('#hbl-price')), quantity: Number(val('#hbl-qty')), stay_id: Number(val('#hbl-stay')) || null, today: today() }),
      done: () => 'Charge added',
    },

    remove: {
      title: () => 'Remove Charge', size: 'is-narrow', focus: () => '#hbl-reason',
      html: () => top('fa-circle-minus', w.charge.name, formatMoney(w.charge.total)) + reasonHtml('', ['Entered by mistake', 'Guest did not use it', 'Complaint'])
        + (w.charge.from_stock ? '<div class="rss-group"><label class="rss-row rss-check"><span class="rss-row-lbl">Put it back in the stock</span><input type="checkbox" id="hbl-restock" checked></label></div>' : '')
        + '<p class="htl-hint">The reason is kept in the bill history.</p>',
      footer: () => btn('back', 'Back') + btn('save', 'Remove', 'po-btn-primary'),
      check: () => val('#hbl-reason') ? '' : 'Enter a reason.',
      send: b => API.hotelRemoveCharge(b.id, w.charge.id, { reason: val('#hbl-reason'), today: today(), ...(w.charge.from_stock ? { restock: $('#hbl-restock').checked } : {}) }),
      done: () => 'Charge removed',
    },

    meal: {
      title: () => w.meal.name, size: 'is-narrow',
      html: () => {
        const m = w.meal;
        return `${top('fa-utensils', m.name, formatMoney(m.amount), mealInfo(m))}
          ${m.dishes.length ? `<div class="hbk-group">${m.dishes.map(d => row(`${d.quantity} x ${d.name}`, formatMoney(d.total))).join('')}</div>` : '<p class="htl-hint">The dishes of this order are not saved any more.</p>'}
          <div class="hbk-group">${m.discount ? row('Discount', `- ${formatMoney(m.discount)}`) : ''}${m.charges.map(c => row(c.name, formatMoney(c.amount))).join('')}
            ${row('Total', formatMoney(m.amount), 'is-strong')}</div>${m.by ? `<p class="htl-hint">Charged by ${escHtml(m.by)}.</p>` : ''}`;
      },
      footer: () => (w.bill.open ? btn('remove_meal', 'Remove from bill', 'po-btn-ghost hbk-danger') : '') + btn('slip', 'Print slip') + btn('back', 'Back', 'po-btn-primary'),
    },

    remove_meal: {
      title: () => 'Remove Restaurant Order', size: 'is-narrow', focus: () => '#hbl-reason',
      html: () => top('fa-circle-minus', w.meal.name, formatMoney(w.meal.amount), mealInfo(w.meal)) + reasonHtml('', ['Wrong room', 'Guest paid in the restaurant', 'Entered by mistake'])
        + '<p class="htl-hint">The order is unpaid again. Take the payment in Restaurant, Orders.</p>',
      footer: () => btn('back', 'Back') + btn('save', 'Remove', 'po-btn-primary'),
      check: () => val('#hbl-reason') ? '' : 'Enter a reason.',
      send: b => API.hotelRemoveMeal(b.id, w.meal.id, { reason: val('#hbl-reason'), today: today() }),
      done: () => 'Removed. The order is unpaid again.',
    },

    discount: {
      title: () => 'Discount', size: 'is-narrow', focus: () => '#hbl-value',
      html: () => {
        const d = w.bill.booking.discount;
        return `<div class="htl-seg hbl-seg" role="group" aria-label="Discount as">${[['percent', 'Percent'], ['amount', 'Amount']].map(([k, v]) => `<button type="button" class="htl-seg-btn" data-type="${k}">${v}</button>`).join('')}</div>
          <label class="mac-field"><span id="hbl-value-label"></span><input type="number" class="po-field-input" id="hbl-value" min="0" step="0.01" value="${escAttr(d?.value ?? '')}" data-wheel-blur></label>
          <div class="htl-chips hbl-chips" id="hbl-quick">${[5, 10, 15, 20].map(n => `<button type="button" class="htl-chip" data-pct="${n}">${n}%</button>`).join('')}</div>
          ${reasonHtml(d?.reason ?? '', ['Regular guest', 'Long stay', 'Complaint', "Owner's guest"])}
          <div class="hbk-group">${row('Bill before discount', formatMoney(subtotal()))}${row('Discount', '-', 'hbl-off')}${row(w.bill.booking.add_ons.length ? 'New total with service and tax' : 'New total', '', 'is-strong hbl-new')}</div>
          ${w.bill.restaurant.length || w.bill.tours.length ? '<p class="htl-hint">Restaurant orders, tours and taxis do not get this discount.</p>' : ''}
          <p class="htl-hint" id="hbl-note"></p>`;
      },
      live: () => {
        const percent = w.type === 'percent';
        $$('#hbl-form [data-type]').forEach(t => { t.classList.toggle('active', t.dataset.type === w.type); t.setAttribute('aria-pressed', t.dataset.type === w.type); });
        $('#hbl-value-label').innerHTML = req(percent ? 'Percent' : 'Amount');
        $('#hbl-quick').style.display = percent ? '' : 'none';
        $('#hbl-note').textContent = percent ? 'Charges added later get the same percent off.' : 'The amount stays the same when more charges are added.';
        const off = typedOff();
        $('#hbl-form .hbl-off b').textContent = off > 0 ? `- ${formatMoney(off)}` : '-';
        $('#hbl-form .hbl-new b').textContent = formatMoney(r2(window.HotelSource.sums(w.bill.booking, Math.min(subtotal(), Math.max(0, off)), w.bill.booking.rates, !!w.bill.booking.source).sum + w.bill.booking.restaurant_total + w.bill.booking.tours_total));
      },
      footer: () => (w.bill.booking.discount ? btn('no_discount', 'Remove discount', 'po-btn-ghost hbk-danger') : '') + btn('back', 'Back') + btn('save', 'Save', 'po-btn-primary'),
      check: () => !(val('#hbl-value') > 0) ? 'Enter the discount.' : w.type === 'percent' && val('#hbl-value') > 100 ? 'The discount cannot be more than 100%.'
        : typedOff() > subtotal() ? 'The discount cannot be more than the bill.' : val('#hbl-reason') ? '' : 'Enter a reason.',
      send: b => API.hotelSetDiscount(b.id, { type: w.type, value: Number(val('#hbl-value')), reason: val('#hbl-reason'), today: today() }),
      done: () => 'Discount saved',
    },

    payer: {
      title: () => 'Who Pays', size: 'is-narrow',
      html: () => {
        const b = w.bill.booking;
        const card = (key, text) => `<button type="button" class="hbk-pack${w.payer === key ? ' is-on' : ''}" role="radio" aria-checked="${w.payer === key}" data-bill-to="${key}">
          <i class="fa ${w.payer === key ? 'fa-circle-check' : 'fa-circle'}"></i><b>${escHtml(payerText(key, b))}</b><small>${text}</small></button>`;
        return `<div class="hbk-packs hin-picks" role="radiogroup" aria-label="Who pays">${card('guest', 'At check-out')}${card('stay', 'The guest pays the extras')}${card('all', 'Rooms and all extras')}</div>
          <p class="htl-hint">The part of the company goes on its credit at check-out. You can then put it on an invoice in Agents & Companies.</p>`;
      },
      footer: () => btn('back', 'Back') + btn('save', 'Save', 'po-btn-primary'),
      check: () => '',
      send: b => API.hotelBillTo(b.id, { bill_to: w.payer, today: today() }),
      done: () => 'Saved',
    },

    pay: {
      title: () => 'Payment', size: 'is-narrow', focus: () => '#hbl-amount',
      html: () => {
        const b = w.bill.booking;
        const take = w.type === 'take';
        return `${b.paid_total > 0 ? `<div class="htl-seg hbl-seg" role="group" aria-label="Payment">${[['take', 'Take payment'], ['back', 'Give back']].map(([k, v]) => `<button type="button" class="htl-seg-btn${k === w.type ? ' active' : ''}" aria-pressed="${k === w.type}" data-type="${k}">${v}</button>`).join('')}</div>` : ''}
          <div class="hbk-group">${row('Total', formatMoney(b.bill_total))}${payerRow(b)}${row('Paid', formatMoney(b.paid_total))}${row(balanceOf(b) < 0 ? 'To give back' : 'To pay', formatMoney(Math.abs(balanceOf(b))), 'is-strong')}</div>
          ${Currency.html(take ? { field: '#hbl-amount', due: limit(), rates: b.currencies } : { field: '#hbl-amount', tooMuch: Math.max(0, -balanceOf(b)), held: b.foreign_paid || [] })}
          <div class="rst-pow-grid"><label class="mac-field">${req('Amount')}<input type="number" class="po-field-input" id="hbl-amount" min="0" step="0.01" value="${limit() > 0 && (take || balanceOf(b) < 0) ? Math.min(limit(), Math.abs(balanceOf(b))).toFixed(2) : ''}" placeholder="0.00" data-wheel-blur></label>
            <div class="mac-field"><label for="hbl-method">${take ? 'Paid by' : 'Given back by'}</label><select class="po-field-input" id="hbl-method">${methodOptions}</select></div></div>${take ? Currency.givenHtml('#hbl-method') : ''}
          ${take ? '<label class="mac-field hfd-date">Note<input type="text" class="po-field-input" id="hbl-reason" maxlength="200" placeholder="Optional"></label>' : reasonHtml('', ['Paid too much', 'Entered by mistake', 'Complaint'])}`;
      },
      footer: () => btn('back', 'Back') + btn('save', w.type === 'take' ? 'Take payment' : 'Give back', 'po-btn-primary'),
      check: () => !(val('#hbl-amount') > 0) ? 'Enter the amount.' : typedPay().most !== null && typedPay().amount > typedPay().most ? `The guest has paid ${formatMoney(typedPay().most, { currency: typedPay().currency })}. You cannot give back more than that.`
        : typedPay().value > limit() ? (w.type === 'take' ? `The payment cannot be more than what is left to pay.${Currency.noteHint(typedPay())}` : 'You cannot give back more than the guest has paid.')
        : typedPay().givenProblem ? typedPay().givenProblem
        : w.type === 'back' && !val('#hbl-reason') ? 'Enter a reason.' : '',
      send: b => API.hotelBillDo(b.id, w.type === 'take' ? 'payments' : 'give-back',
        { amount: typedPay().amount, currency: typedPay().currency, rate: typedPay().rate, given: typedPay().given, change: typedPay().change, method: val('#hbl-method'), note: val('#hbl-reason') || null, paid_total: b.paid_total, today: today() }),
      done: () => w.type === 'take' ? 'Payment saved' : 'Money given back',
    },

    reopen: {
      title: () => 'Open Bill Again', size: 'is-narrow', focus: () => '#hbl-reason',
      html: () => top('fa-lock-open', w.bill.booking.guest.name, formatMoney(w.bill.booking.bill_total)) + reasonHtml('', ['Missing charge', 'Wrong price', 'Wrong payment method'])
        + `<p class="htl-hint">${w.bill.booking.sale_number ? `Sale ${escHtml(w.bill.booking.sale_number)} is cancelled and a new one is made when you finish the bill.` : 'A sale is made when you finish the bill.'} The payments stay on the bill.</p>`,
      footer: () => btn('back', 'Back') + btn('save', 'Open again', 'po-btn-primary'),
      check: () => val('#hbl-reason') ? '' : 'Enter a reason.',
      send: b => API.hotelBillDo(b.id, 'reopen', { reason: val('#hbl-reason'), today: today() }),
      done: () => 'The bill is open again',
    },

    finish: {
      title: () => 'Finish Bill', size: 'is-narrow',
      html: () => {
        const b = w.bill.booking, due = balanceOf(b);
        return `${top('fa-receipt', b.guest.name, formatMoney(Math.abs(due)))}<div class="hbk-group">${row('Total', formatMoney(b.bill_total))}${payerRow(b)}${row('Paid', `- ${formatMoney(b.paid_total)}`)}
          ${row(due < 0 ? 'To give back' : 'To pay', formatMoney(Math.abs(due)), 'is-strong')}</div>${settle.html(b, 'hbl-settle')}<p class="htl-hint">The bill is saved as a new sale with today's date.</p>`;
      },
      live: () => settle.live($('#hbl-form'), w.bill.booking),
      footer: () => btn('back', 'Back') + btn('save', 'Finish bill', 'po-btn-primary'),
      check: () => settle.check($('#hbl-form'), w.bill.booking),
      send: b => API.hotelBillDo(b.id, 'close', settle.body($('#hbl-form'), b)),
      done: () => 'The bill is finished',
    },

    print: {
      title: () => 'Print Bill', size: 'is-narrow',
      html: () => {
        const { booking: b, open, restaurant } = w.bill;
        return `${top('fa-print', b.guest.name, shown(b.bill_total), b.sale_number || b.reference)}${Currency.viewHtml(w.show, b.bill_currencies)}
          <div class="hbk-packs" role="radiogroup" aria-label="Paper">${[['a4', 'A4 page', 'Print, PDF or share'], ['receipt', 'Receipt', 'Receipt printer']].map(([k, name, text]) => `<button type="button" class="hbk-pack${k === w.paper ? ' is-on' : ''}" role="radio" aria-checked="${k === w.paper}" data-paper="${k}">
            <i class="fa ${k === w.paper ? 'fa-circle-check' : 'fa-circle'}"></i><b>${name}</b><small>${text}</small></button>`).join('')}</div>
          ${restaurant.length ? `<div class="hbk-head">Restaurant orders</div><div class="htl-seg hbl-seg" role="group" aria-label="Restaurant orders">${[[true, 'Every dish'], [false, 'Only the total']].map(([on, text]) => `<button type="button" class="htl-seg-btn${on === w.dishes ? ' active' : ''}" aria-pressed="${on === w.dishes}" data-dishes="${on}">${text}</button>`).join('')}</div>` : ''}
          ${open ? '<p class="htl-hint">The bill can still change, so it is printed as not final.</p>' : ''}`;
      },
      footer: () => (w.left ? btn('close', 'Not now') : btn('back', 'Back')) + (w.paper === 'a4' ? btn('pdf', 'Save PDF') : '') + (!w.bill.open && w.bill.booking.status === 'checked_out' ? btn('message', 'Send') : '') + btn('do_print', 'Print', 'po-btn-primary'),
    },
  };
  const typedPay = () => ({ most: null, ...Currency.read($('#hbl-form'), '#hbl-amount') });
  /** Bill amounts in the currency that was chosen to look at. */
  const shown = v => Currency.show(v, w.show, w.bill.booking.bill_currencies);
  /** The most that can be taken, or given back. */
  const limit = () => w.type === 'take' ? Math.max(0, balanceOf(w.bill.booking)) : w.bill.booking.paid_total;
  const btn = (act, text, cls = 'po-btn-ghost') => `<button type="button" class="${cls}" data-hbl-act="${act}">${text}</button>`;
  /** What the typed discount takes off. */
  const typedOff = () => r2(w.type === 'percent' ? subtotal() * val('#hbl-value') / 100 : val('#hbl-value'));

  function draw(step, slide = '') {
    const s = STEPS[step];
    if (w.show && !w.bill.booking.bill_currencies?.[w.show]) w.show = ''; // the rate was removed meanwhile
    const change = () => {
      w.step = step;
      const zoomed = win.classList.contains('mac-zoomed'); // full screen stays on from step to step
      win.className = `mac-window rst-pow-window hbk-window ${s.size || ''}${zoomed ? ' mac-zoomed' : ''}`;
      $('#hbl-title').textContent = s.title();
      const box = $('#hbl-form');
      box.className = '';
      box.innerHTML = s.html();
      window.HotelTab.pickers(box);
      void box.offsetWidth; // restart the slide
      box.className = slide;
      $('#hbl-footer').innerHTML = `<span class="hbk-info" id="hbl-info" aria-live="polite"></span>${s.footer()}`;
      s.live?.();
      showError('');
    };
    if (slide) { macGlideSize(win, change); win.querySelector('.mac-scroll').scrollTop = 0; } else change();
    const focus = s.focus?.();
    if (focus) setTimeout(() => $(focus)?.focus({ preventScroll: true }), 60);
  }

  function showError(msg) {
    const el = $('#hbl-err');
    el.textContent = msg || '';
    el.style.display = msg ? '' : 'none';
    if (msg) el.scrollIntoView({ block: 'nearest' });
  }

  /** Send a change; the answer is the new bill. */
  async function send(button, task, done) {
    busy = true;
    const restore = _rstPoBtnBusy(button, 'Saving...');
    let res;
    try { res = await task(); } finally { busy = false; restore(); }
    if (res.body?.errors?.paid_total || res.body?.errors?.total || res.body?.errors?.rate) { // changed on another PC, or this payment was saved before the connection dropped
      const fresh = await API.hotelBill(w.bill.booking.id, today());
      if (fresh.status === 200) {
        w.bill = fresh.body.data;
        draw('bill', 'htl-slide-back');
        showError(errorOf(res));
        window.HotelTab.refresh();
        return;
      }
    }
    if (res.status !== 200) return showError(errorOf(res, 'Could not save. Try again.'));
    w.bill = res.body.data;
    draw('bill', 'htl-slide-back');
    toast(done, 'success');
    window.HotelTab.refresh();
  }

  const PAPER_KEY = 'zb_hotel_bill_paper'; // the paper this computer used last
  const DISHES_KEY = 'zb_hotel_bill_dishes'; // and if it printed the dishes
  const lastDishes = () => { try { return localStorage.getItem(DISHES_KEY) !== '0'; } catch (_) { return true; } };
  const lastPaper = () => { try { return localStorage.getItem(PAPER_KEY) === 'receipt' ? 'receipt' : 'a4'; } catch (_) { return 'a4'; } };

  /** Print, or save as a PDF. The window stays open for another copy. */
  async function print(button, as) {
    if (busy) return;
    busy = true;
    const restore = _rstPoBtnBusy(button, as === 'pdf' ? 'Saving...' : 'Printing...');
    try {
      if (as !== 'pdf') { try { localStorage.setItem(PAPER_KEY, as); } catch (_) {} }
      if (w.bill.restaurant.length) { try { localStorage.setItem(DISHES_KEY, w.dishes ? '1' : '0'); } catch (_) {} }
      await window.HotelPrint[as](w.bill, { dishes: w.dishes, currency: w.show });
    } catch (err) {
      showError(`Could not ${as === 'pdf' ? 'save' : 'print'} the bill. ${err?.message || 'Try again.'}`);
    } finally { busy = false; restore(); }
  }

  /** Send the bill to the guest: the message window takes the place of this one. */
  async function message(button) {
    if (!await window.HotelMessages.open(w.bill.booking, { btn: button, kind: 'bill', onClose: w.onClose })) return;
    w.onClose = null; // the message window goes back instead
    close();
  }

  function save() {
    const s = STEPS[w.step];
    if (busy || !s.send) return;
    const problem = s.check();
    showError(problem);
    if (!problem) send($('#hbl-footer [data-hbl-act="save"]'), () => s.send(w.bill.booking), s.done());
  }

  // ── Opening and closing ─────────────────────────────────────────────────
  /** btn shows a spinner while the bill loads. onClose gets the booking as it is then. print: start at printing. */
  async function open(booking, { btn: from = null, onClose = null, print: toPrint = false } = {}) {
    if (busy || !booking) return false;
    busy = true;
    const icon = from?.querySelector('i');
    const was = icon?.className;
    const restore = from && !icon ? _rstPoBtnBusy(from, 'Loading...') : null;
    if (icon) icon.className = 'fa fa-spinner fa-spin';
    let res;
    try { res = await API.hotelBill(booking.id, today()); } finally {
      busy = false;
      restore?.();
      if (icon) icon.className = was;
    }
    if (res.status !== 200) { toast(errorOf(res, 'Could not load the bill'), 'error'); return false; }
    w = { bill: res.body.data, step: 'bill', onClose, charge: null, meal: null, type: 'percent', paper: lastPaper(), dishes: lastDishes(), show: '', left: toPrint };
    draw(toPrint ? 'print' : 'bill');
    _rstPoWinShow($('#hbl-modal'));
    return true;
  }

  function close() {
    if (busy) return;
    _rstPoWinHide($('#hbl-modal'));
    const { onClose, bill } = w;
    w.onClose = null; // once, also when Esc is pressed twice
    onClose?.(bill.booking);
  }

  // ── Wiring ──────────────────────────────────────────────────────────────
  $('#hbl-close').addEventListener('click', close);
  // Something half typed is not lost by a click beside the window
  $('#hbl-modal').addEventListener('mousedown', e => { if (e.target.id === 'hbl-modal' && ['bill', 'meal', 'print'].includes(w.step)) close(); });
  $('#hbl-footer').addEventListener('click', e => {
    const b = e.target.closest('[data-hbl-act]');
    if (!b || busy) return;
    const act = b.dataset.hblAct;
    if (act === 'close') close();
    else if (act === 'save') save();
    else if (act === 'do_print') print(b, w.paper);
    else if (act === 'pdf') print(b, 'pdf');
    else if (act === 'message') message(b);
    else if (act === 'slip') window.rstReceiptRoomSlipCopy(w.meal, w.bill.booking.guest.name);
    else if (act === 'back') draw('bill', 'htl-slide-back');
    else if (act === 'no_discount') send(b, () => API.hotelRemoveDiscount(w.bill.booking.id, today()), 'Discount removed');
    else {
      if (act === 'discount') w.type = w.bill.booking.discount?.type || 'percent';
      if (act === 'pay') w.type = balanceOf(w.bill.booking) > 0 ? 'take' : 'back';
      draw(act, 'htl-slide-next');
    }
  });
  const form = $('#hbl-form');
  form.addEventListener('click', e => {
    if (busy) return;
    const hit = key => e.target.closest(`[data-${key}]`)?.getAttribute(`data-${key}`);
    if (e.target.closest('[data-payer]')) {
      w.payer = w.bill.booking.bill_to || 'guest';
      draw('payer', 'htl-slide-next');
    } else if (hit('bill-to')) {
      w.payer = hit('bill-to');
      draw('payer');
      form.querySelector('.hbk-pack.is-on').focus({ preventScroll: true });
      return;
    } else if (hit('remove')) {
      w.charge = w.bill.charges.find(c => c.id === Number(hit('remove')));
      draw('remove', 'htl-slide-next');
    } else if (hit('meal')) {
      w.meal = w.bill.restaurant.find(m => m.id === Number(hit('meal')));
      draw('meal', 'htl-slide-next');
    } else if (hit('item')) {
      const item = w.bill.items.find(i => i.id === Number(hit('item')));
      $('#hbl-name').value = item.name;
      $('#hbl-price').value = item.price;
    } else if (hit('show') !== undefined && hit('show') !== null) {
      w.show = hit('show');
      draw(w.step);
      form.querySelector('[data-show].active').focus({ preventScroll: true });
      return;
    } else if (hit('paper')) {
      w.paper = hit('paper');
      draw('print');
      form.querySelector('.hbk-pack.is-on').focus({ preventScroll: true });
      return;
    } else if (hit('dishes')) {
      w.dishes = hit('dishes') === 'true';
      draw('print');
      form.querySelector('[data-dishes].active').focus({ preventScroll: true });
      return;
    } else if (hit('reason')) $('#hbl-reason').value = hit('reason');
    else if (hit('pct')) $('#hbl-value').value = hit('pct');
    else if (hit('type') && w.step === 'pay') {
      w.type = hit('type');
      macGlideSize(win, () => draw('pay'));
      return;
    } else if (hit('type')) {
      if (hit('type') !== w.type) $('#hbl-value').value = ''; // 10% is not 10 rupees
      w.type = hit('type');
      $('#hbl-value').focus();
    } else return;
    showError('');
    STEPS[w.step].live?.();
  });
  form.addEventListener('dblclick', e => { if (e.target.closest('[data-item], [data-bill-to]')) save(); else if (e.target.closest('[data-paper]')) print($('#hbl-footer [data-hbl-act="do_print"]'), w.paper); });
  form.addEventListener('input', () => { showError(''); STEPS[w.step].live?.(); });
  form.addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.tagName === 'INPUT') { e.preventDefault(); save(); } });

  return { open, settle };
})();
