'use strict';

// Hotel: payments in USD and EUR. Prices, bills and reports stay in the hotel's own currency; a
// payment keeps the foreign amount and the rate too. Nothing shows until a rate is saved in Rooms & Rates.
// The server works out the same amounts: Modules/Hotel HotelCurrencyService.
// Load after hotel-tab.js and before hotel-bookings.js.
window.HotelCurrency = (() => {
  const r2 = v => Math.round((Number(v) || 0) * 100 + 1e-7) / 100;
  const own = () => state.currency || 'Own currency';
  /** A rate has at least 2 decimals, and more when it needs them. */
  const rateNo = r => { const [, dec = ''] = String(Math.round(r * 10000) / 10000).split('.'); return Number(r).toFixed(Math.max(2, dec.length)); };
  const amount = (v, currency) => formatMoney(v, currency ? { currency } : {});
  /** 40.00 USD at 299.50 */
  const paidText = p => p ? `${amount(Math.abs(p.amount), p.currency)} at ${rateNo(p.rate)}` : '';
  /** 100.00 USD given, 12000.00 LKR change */
  const changeText = p => p?.change > 0 ? `${amount(p.given, p.currency)} given, ${formatMoney(p.change)} change` : '';
  const BIGGEST_NOTE = { USD: 100, EUR: 500 }; // a whole note more than needed is a typing mistake
  const rateText = (currency, rates) => `1 ${currency} = ${amount(1, '').replace('1.00', rateNo(rates[currency]))}`;
  /** An amount of the bill, shown in another currency. */
  const show = (v, currency, rates) => currency ? amount(r2(v / rates[currency]), currency) : formatMoney(v);

  // ── The choice next to an amount ────────────────────────────────────────
  // o: { field, due, rates } to take money; { field, tooMuch, held } to give a typed amount back;
  // { refund, held } to give all of an amount back. held: foreign_paid of the booking.
  const choices = o => o.held ? o.held.map(h => h.currency) : Object.keys(o.rates || {});
  const heldIn = (o, currency) => o.held.find(h => h.currency === currency);

  /** What a typed foreign amount is worth. The whole of what is left is never exact to the cent, so it counts as all of it. */
  function worth(o, currency, typed) {
    if (!currency) return typed;
    if (!o.held) return o.due > 0 && r2(o.due / o.rates[currency]) === typed ? o.due : r2(typed * o.rates[currency]);
    const h = heldIn(o, currency);
    if (typed === h.amount) return h.value;
    if (o.tooMuch > 0 && r2(o.tooMuch / h.rate) === typed) return Math.min(o.tooMuch, h.value);
    return typed > h.amount ? r2(typed * h.rate) : Math.min(r2(typed * h.rate), h.value);
  }

  /** The foreign amount for an amount in own currency. */
  function inForeign(o, currency, value) {
    if (!o.held) return r2(value / o.rates[currency]);
    const h = heldIn(o, currency);
    return value >= h.value ? h.amount : r2(value / h.rate);
  }

  function note(o, currency, typed) {
    if (!currency) return '';
    if (o.refund) {
      const h = heldIn(o, currency), rest = r2(o.refund - Math.min(o.refund, h.value));
      return `Give back ${amount(inForeign(o, currency, o.refund), currency)}${rest > 0 ? ` and ${formatMoney(rest)}` : ''}. The guest paid at ${rateNo(h.rate)}.`;
    }
    const rate = o.held ? `The guest paid at ${rateNo(heldIn(o, currency).rate)}.` : `${rateText(currency, o.rates)}.`;
    return `${rate}${typed > 0 ? ` This is ${formatMoney(worth(o, currency, typed))}.` : ''}`;
  }

  /** The buttons, and a line under them with the rate. '' when there is nothing to choose. */
  function html(o, currency = '', typed = 0) {
    const list = choices(o);
    if (!list.length) return '';
    // Money goes back in the currency it came in, when that covers all of it
    const on = list.includes(currency) ? currency : o.refund && o.held[0].value >= o.refund ? list[0] : '';
    return `<div class="hcu" data-hcu="${escAttr(JSON.stringify({ ...o, on }))}"><div class="htl-seg hbl-seg" role="group" aria-label="Currency">${['', ...list].map(c =>
      `<button type="button" class="htl-seg-btn${c === on ? ' active' : ''}" aria-pressed="${c === on}" data-cur="${c}">${escHtml(c || own())}</button>`).join('')}</div>
      <p class="htl-hint hcu-note" role="status">${escHtml(note(o, on, typed))}</p></div>`;
  }

  /**
   * For a guest who hands over a bigger note: shows for USD and EUR cash only, and says how much
   * change to give. Put it after the amount. method: selector of the payment method.
   */
  const givenHtml = (method, value = '') => `<div class="hcu-given" data-hcu-given="${escAttr(method)}" style="display:none">
      <label class="mac-field"><span></span><input type="number" class="po-field-input" data-given min="0" step="0.01" placeholder="Only if it is more than the amount" value="${escAttr(value || '')}" data-wheel-blur></label>
      <p class="hbl-credit" role="status" style="display:none"></p></div>`;

  /** The notes and the change. Empty while the field is hidden. */
  function givenIn(root, o, typed) {
    const none = { given: null, change: null, givenProblem: '', canChange: false };
    const box = root.querySelector('[data-hcu-given]');
    if (!box || !o.on || o.held || root.querySelector(box.dataset.hcuGiven)?.value !== 'cash') return none;
    const given = r2(box.querySelector('[data-given]').value);
    if (!given) return { ...none, canChange: true };
    const more = r2(given - typed);
    const givenProblem = given < 0 || more < 0 ? 'The guest gives less than the amount. Check both amounts.' : !(typed > 0) ? 'Enter the amount that the guest pays.'
      : more >= BIGGEST_NOTE[o.on] ? 'The guest gives too much for this amount. Check both amounts.' : '';
    return { given, change: givenProblem || !more ? 0 : Math.max(0, r2(given * o.rates[o.on] - worth(o, o.on, typed))), givenProblem, canChange: true };
  }

  /**
   * What is typed and chosen. amount: as typed, value: in own currency.
   * due: when it changed since the buttons were drawn.
   */
  function read(root, field = '', due = null) {
    const el = root.querySelector('[data-hcu]');
    const typed = Number(field && root.querySelector(field)?.value) || 0; // no field: all of an amount goes back
    if (!el) return { currency: null, rate: null, amount: typed, value: typed, text: '', given: null, change: null, givenProblem: '', canChange: false };
    const o = JSON.parse(el.dataset.hcu);
    if (due !== null && due !== o.due) { o.due = due; el.dataset.hcu = JSON.stringify(o); }
    const rate = !o.on ? null : o.held ? heldIn(o, o.on).rate : o.rates[o.on];
    return { currency: o.on || null, rate, amount: typed, value: worth(o, o.on, typed), text: o.on ? paidText({ amount: typed, currency: o.on, rate }) : '',
      ...givenIn(root, o, typed), most: o.held && o.on ? heldIn(o, o.on).amount : null };
  }

  const refresh = el => {
    const o = JSON.parse(el.dataset.hcu);
    const root = el.closest('.mac-window');
    const typed = Number(o.field && root.querySelector(o.field)?.value) || 0;
    el.querySelector('.hcu-note').textContent = note(o, o.on, typed);
    const box = root.querySelector('[data-hcu-given]');
    if (!box) return;
    const { canChange, change } = givenIn(root, o, typed), line = box.querySelector('p');
    box.style.display = canChange ? '' : 'none';
    box.querySelector('label span').textContent = `${o.on} the guest gives`;
    line.textContent = change > 0 ? `Give ${formatMoney(change)} change` : '';
    line.style.display = change > 0 ? '' : 'none';
  };

  document.addEventListener('click', e => {
    const btn = e.target.closest?.('[data-hcu] [data-cur]');
    if (!btn || btn.closest('[inert]')) return;
    const el = btn.closest('[data-hcu]');
    const o = JSON.parse(el.dataset.hcu), to = btn.dataset.cur;
    if (to === o.on) return;
    const input = o.field && el.closest('.mac-window').querySelector(o.field);
    if (Number(input?.value) > 0) { // the same money in the other currency
      const value = worth(o, o.on, Number(input.value));
      input.value = (to ? inForeign(o, to, value) : value).toFixed(2);
    }
    el.dataset.hcu = JSON.stringify({ ...o, on: to });
    const given = el.closest('.mac-window').querySelector('[data-given]');
    if (given) given.value = ''; // other notes
    el.querySelectorAll('[data-cur]').forEach(b => { b.classList.toggle('active', b === btn); b.setAttribute('aria-pressed', b === btn); });
    (input || el).dispatchEvent(new Event('input', { bubbles: true })); // the window shows the new sums
    refresh(el);
  });
  document.addEventListener('input', e => {
    const el = e.target.closest?.('.mac-window')?.querySelector('[data-hcu]');
    if (el) refresh(el);
  });

  /** After a window was drawn with a currency chosen already. */
  const ready = root => { const el = root.querySelector('[data-hcu]'); if (el) refresh(el); };

  /** Added to a message that the amount is too high: the bigger note has its own field. */
  const noteHint = paid => paid.canChange ? ` If the guest gives a bigger note, enter it under "${paid.currency} the guest gives".` : '';

  /** Buttons to show a bill in another currency. */
  const viewHtml = (currency, rates) => !Object.keys(rates || {}).length ? '' : `<div class="hcu-view"><div class="htl-seg" role="group" aria-label="Show the bill in">${['', ...Object.keys(rates)].map(c =>
    `<button type="button" class="htl-seg-btn${c === currency ? ' active' : ''}" aria-pressed="${c === currency}" data-show="${c}">${escHtml(c || own())}</button>`).join('')}</div>${currency ? `<span>${escHtml(rateText(currency, rates))}</span>` : ''}</div>`;

  return { html, givenHtml, ready, noteHint, changeText, read, show, viewHtml, rateText, paidText, own };
})();
