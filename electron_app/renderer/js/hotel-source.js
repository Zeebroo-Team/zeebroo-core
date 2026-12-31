'use strict';

// Hotel: where a guest booked (directly, Booking.com, Agoda...), the price there and what the guest
// paid there already. The fields and sums for the booking window and the bill; the same rules as
// HotelSourceService and HotelBooking on the server. Load after hotel-tab.js, before hotel-bookings.js.
window.HotelSource = (() => {
  const { addOns } = window.HotelTab;
  // The same list as HotelBooking::SOURCES
  const LIST = { direct: 'Direct', booking_com: 'Booking.com', agoda: 'Agoda', airbnb: 'Airbnb', expedia: 'Expedia / Hotels.com', trip_com: 'Trip.com', hostelworld: 'Hostelworld', other: 'Other' };
  const r2 = v => Math.round((v + Number.EPSILON) * 100) / 100;

  // What is chosen: { key, name, ref, price, pay, paid }. price null: not typed, so the hotel's own price
  const blank = () => ({ key: 'direct', name: '', ref: '', price: null, pay: 'hotel', paid: 0 });
  /** The choice of a saved booking. */
  const of = b => !b.source ? blank() : { key: b.source.key, name: b.source.key === 'other' ? b.source.name : '', ref: b.source.ref || '', price: b.source.price, paid: b.source.paid,
    pay: b.source.paid <= 0 ? 'hotel' : b.source.paid >= b.source.price ? 'website' : 'part' };

  const isWeb = s => s.key !== 'direct';
  const nameOf = s => (s.key === 'other' && s.name) || (s.key === 'other' ? 'the website' : LIST[s.key]);
  /** own: the hotel's own price of the stay with service charge and tax. */
  const priceOf = (s, own) => s.price ?? own;
  const paidOf = (s, own) => !isWeb(s) || s.pay === 'hotel' ? 0 : s.pay === 'website' ? priceOf(s, own) : s.paid;

  /** Share an amount by weight, in whole cents that add up to it. */
  function share(amount, weights) {
    const all = weights.reduce((n, v) => n + v, 0);
    let seen = 0, given = 0;
    return weights.map(v => {
      seen += v;
      const part = r2(r2(amount * seen / all) - given);
      given = r2(given + part);
      return part;
    });
  }

  /** The rooms and package at the price of the website instead of the hotel's own. */
  function withPrice(p, price) {
    const own = [...p.lines.map(l => l.total), p.package_total];
    const parts = share(price, own.some(v => v > 0) ? own : [...p.lines.map(l => l.rooms), 0]);
    return { ...p, lines: p.lines.map((l, i) => ({ ...l, total: parts[i], own_total: l.total })), package_total: parts[parts.length - 1], total: price };
  }

  /**
   * Service charge and taxes after a discount of `off`, and the bill without restaurant orders and tours.
   * A website price has them in it already, so only the extra charges get them.
   */
  function sums({ total, charges_total = 0 }, off, rates, web) {
    const subtotal = r2(total + charges_total), base = r2(subtotal - off);
    const add_ons = web ? addOns(subtotal > 0 ? r2(charges_total - off * charges_total / subtotal) : 0, { ...rates, tax_lines: (rates?.tax_lines || []).filter(t => t.type !== 'flat') }) : addOns(base, rates);
    return { add_ons, sum: r2(base + add_ons.reduce((n, l) => n + l.amount, 0)) };
  }

  const req = label => `<span>${label} <span class="mac-required">*</span></span>`;
  const options = (list, on) => Object.entries(list).map(([k, v]) => `<option value="${k}"${k === on ? ' selected' : ''}>${v}</option>`).join('');

  function fieldsHtml(s, own) {
    const web = isWeb(s);
    return `<div class="mac-field rst-pow-full"><label for="hbk-src">Booked from</label><select class="po-field-input" id="hbk-src">${options(LIST, s.key)}</select></div>
      ${s.key === 'other' ? `<label class="mac-field rst-pow-full">${req('Website or place')}<input type="text" class="po-field-input" id="hbk-src-name" maxlength="60" value="${escAttr(s.name)}"></label>` : ''}
      ${web ? `<label class="mac-field">Their booking number<input type="text" class="po-field-input" id="hbk-src-ref" maxlength="60" placeholder="Optional" value="${escAttr(s.ref)}"></label>
        <label class="mac-field">${req('Price on the website')}<input type="number" class="po-field-input" id="hbk-src-price" min="0" step="0.01" value="${escAttr(priceOf(s, own))}" data-wheel-blur></label>
        <p class="htl-hint rst-pow-full hbk-src-own">With service charge and tax. Your own price is ${escHtml(formatMoney(own))}.</p>
        <div class="mac-field${s.pay === 'part' ? '' : ' rst-pow-full'}"><label for="hbk-src-pay">Payment</label><select class="po-field-input" id="hbk-src-pay">${options({ hotel: 'Guest pays at the hotel', website: 'Already paid there', part: 'Part paid there' }, s.pay)}</select></div>
        ${s.pay === 'part' ? `<label class="mac-field">${req('Paid on the website')}<input type="number" class="po-field-input" id="hbk-src-paid" min="0" step="0.01" placeholder="0.00" value="${escAttr(s.paid || '')}" data-wheel-blur></label>` : ''}` : ''}`;
  }

  /** Read the fields that are on screen into s. */
  function capture(s, own) {
    const el = id => $(`#hbk-src${id}`);
    if (!el('')) return;
    s.key = el('').value;
    if (el('-name')) s.name = el('-name').value.trim();
    if (el('-ref')) s.ref = el('-ref').value.trim();
    if (el('-price')) {
      const typed = r2(Number(el('-price').value) || 0);
      if (s.price !== null || typed !== own) s.price = typed; // left as it was: it follows the own price
    }
    if (el('-pay')) s.pay = el('-pay').value;
    if (el('-paid')) s.paid = r2(Number(el('-paid').value) || 0);
  }

  const problem = (s, own) => !isWeb(s) ? '' : s.key === 'other' && !s.name ? 'Enter where the guest booked.'
    : !(priceOf(s, own) > 0) ? 'Enter the price on the website.'
    : s.pay === 'part' && !(s.paid > 0) ? 'Enter the amount paid on the website.'
    : paidOf(s, own) > priceOf(s, own) ? 'The amount paid on the website cannot be more than the price there.' : '';

  /** What the server gets. */
  const body = (s, own) => isWeb(s) ? { key: s.key, name: s.key === 'other' ? s.name : null, ref: s.ref || null, price: priceOf(s, own), paid: paidOf(s, own) } : { key: 'direct' };

  return { LIST, blank, of, isWeb, nameOf, priceOf, paidOf, withPrice, sums, fieldsHtml, capture, problem, body };
})();
