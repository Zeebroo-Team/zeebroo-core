'use strict';

// Hotel > Empty nights: nights with free rooms, a suggested lower price for them, and the special
// prices in use. One window: list, price, settings. New bookings get a special price by themselves.
// Server side: Modules/Hotel EmptyNightApiController. Load after hotel-rooms.js.
window.HotelEmptyNights = (() => {
  const { errorOf, plural, today, nightsBetween, niceDate } = window.HotelTab;
  const win = $('#hen-window');
  const w = { step: 'list', days: 14, data: null, picked: null };
  let busy = false;

  const btn = (act, text, cls = 'po-btn-ghost', off = false) => `<button type="button" class="${cls}" data-hen-act="${act}"${off ? ' disabled' : ''}>${text}</button>`;
  const keyOf = g => `${g.room_type_id}|${g.from}`;
  const picked = () => w.data.gaps.find(g => keyOf(g) === w.picked);
  const percentOff = (g, price) => Math.round((1 - price / g.normal) * 100);
  const minOf = g => w.data.types.find(t => t.id === g.room_type_id)?.min_price ?? 0;

  function datesOf(g) {
    const short = { weekday: 'short', day: 'numeric', month: 'short' };
    return g.from === g.to ? niceDate(g.from, short) : `${niceDate(g.from, short)} - ${niceDate(g.to, short)}`;
  }
  function awayOf(g) {
    const n = nightsBetween(today(), g.from);
    return n <= 0 ? 'tonight' : n === 1 ? 'tomorrow' : `in ${n} days`;
  }
  const freeOf = g => g.free ? `${g.free} of ${plural(g.rooms, 'room')} free` : 'Full';

  /** Why there is no suggestion for these nights. */
  function whyNot(g) {
    if (!g.free) return 'Full';
    return minOf(g) >= g.normal ? 'At lowest price' : 'No discount needed yet';
  }

  function gapHtml(g) {
    const on = keyOf(g) === w.picked;
    const price = g.special ?? g.suggested;
    return `<button type="button" class="hbk-pack hen-gap${on ? ' is-on' : ''}" role="radio" aria-checked="${on}" data-gap="${keyOf(g)}"><i class="fa ${on ? 'fa-circle-check' : 'fa-circle'}"></i>
      <span class="htl-info"><b>${escHtml(datesOf(g))}</b><small>${escHtml(`${plural(g.nights, 'night')} · ${freeOf(g)} · ${awayOf(g)}`)}</small></span>
      <span class="hen-price">${price === null ? `<b>${escHtml(formatMoney(g.normal))}</b><small>${whyNot(g)}</small>`
        : `<b>${escHtml(formatMoney(price))}</b><small${g.special !== null ? ' class="hen-set"' : ''}>${g.special !== null ? 'Special price' : 'Suggested'}, ${percentOff(g, price)}% off</small>`}</span></button>`;
  }

  const STEPS = {
    list: {
      size: 'is-wide', title: 'Empty Nights',
      html: () => {
        const { types, gaps } = w.data;
        const groups = types.map(t => [t, gaps.filter(g => g.room_type_id === t.id)]).filter(([, rows]) => rows.length);
        return `<div class="htl-seg hbl-seg" role="group" aria-label="Days to check">${[14, 30, 60].map(n => `<button type="button" class="htl-seg-btn${n === w.days ? ' active' : ''}" aria-pressed="${n === w.days}" data-days="${n}">Next ${n} days</button>`).join('')}</div>
          <div role="radiogroup" aria-label="Empty nights">${groups.map(([t, rows]) => `<div class="hbk-head">${escHtml(t.name)}</div><div class="hen-gaps">${rows.map(gapHtml).join('')}</div>`).join('')
            || `<p class="htl-hint hen-none">${types.length ? 'No empty nights. Every room is booked.' : 'No rooms yet. Add your rooms in Rooms &amp; Rates first.'}</p>`}</div>`;
      },
      footer: () => btn('settings', 'Settings', 'po-btn-ghost hen-left', !w.data.types.length) + btn('close', 'Close') + btn('price', 'Continue', 'po-btn-primary', !picked()),
    },

    price: {
      size: 'is-narrow', title: 'Special Price', focus: '#hen-price',
      html: () => {
        const g = picked(), min = minOf(g);
        const line = (label, value) => `<div class="hbk-sum-row"><span>${label}</span><b>${escHtml(value)}</b></div>`;
        return `<div class="hbk-sum-top"><span class="htl-card-ico"><i class="fa fa-tag"></i></span>
            <div class="hbk-sum-name">${escHtml(g.name)}</div><div class="hbl-sub">${escHtml(datesOf(g))}</div></div>
          <div class="hbk-group">${line('Nights', String(g.nights))}${line('Free', freeOf(g))}${line('Normal price', formatMoney(g.normal))}
            ${g.suggested !== null ? line('Suggested', `${formatMoney(g.suggested)} (${percentOff(g, g.suggested)}% off)`) : ''}
            ${min ? line('Lowest price', formatMoney(min)) : ''}
            ${g.special !== null ? line('Special price now', formatMoney(g.special)) + (g.set_by ? line('Set by', g.set_by) : '') : ''}</div>
          <label class="mac-field">Special price per night<input type="number" class="po-field-input" id="hen-price" min="0" step="0.01" placeholder="0.00" value="${escAttr(g.special ?? g.suggested ?? '')}" data-wheel-blur></label>
          <p class="htl-hint">For new bookings. Bookings you already have keep their price.</p>`;
      },
      footer: () => (picked().special !== null ? btn('remove', 'Remove price', 'po-btn-ghost hbk-danger hen-left') : '') + btn('back', 'Back') + btn('save', 'Use this price', 'po-btn-primary'),
    },

    settings: {
      size: 'is-view', title: 'Empty Night Settings', focus: '#hen-max',
      html: () => `<div class="rss-group"><label class="rss-row"><span class="rss-row-lbl">Biggest discount</span>
          <span class="rss-pct"><input type="number" id="hen-max" min="5" max="90" step="1" value="${escAttr(w.data.max_percent)}" data-wheel-blur><span>%</span></span></label></div>
        <p class="htl-hint">The suggestion gets closer to this when more rooms are empty and the night is near.</p>
        <table class="rst-pow-table"><thead><tr><th>Room type</th><th class="num">Normal price</th><th class="num">Lowest price</th></tr></thead><tbody>
        ${w.data.types.map(t => `<tr><td>${escHtml(t.name)}</td><td class="num">${escHtml(formatMoney(t.price))}</td><td class="htl-season-price">
          <input type="number" class="po-field-input" data-min="${t.id}" min="0" step="0.01" placeholder="None" aria-label="Lowest price for ${escAttr(t.name)}" value="${escAttr(t.min_price ?? '')}" data-wheel-blur></td></tr>`).join('')}</tbody></table>
        <p class="htl-hint">A special price cannot go below the lowest price.</p>`,
      footer: () => btn('back', 'Back') + btn('save-settings', 'Save', 'po-btn-primary'),
    },
  };

  function draw(step, slide = '') {
    const s = STEPS[step];
    const change = () => {
      w.step = step;
      const zoomed = win.classList.contains('mac-zoomed'); // full screen stays on from step to step
      win.className = `mac-window rst-pow-window hbk-window ${s.size}${zoomed ? ' mac-zoomed' : ''}`;
      $('#hen-title').textContent = s.title;
      const box = $('#hen-form');
      box.className = '';
      box.innerHTML = s.html();
      void box.offsetWidth; // restart the slide
      box.className = slide;
      $('#hen-footer').innerHTML = s.footer();
      showError('');
    };
    if (slide) { macGlideSize(win, change); win.querySelector('.mac-scroll').scrollTop = 0; } else change();
    if (s.focus) setTimeout(() => $(s.focus)?.focus({ preventScroll: true }), 60);
  }

  function showError(msg) {
    const el = $('#hen-err');
    el.textContent = msg || '';
    el.style.display = msg ? '' : 'none';
    if (msg) el.scrollIntoView({ block: 'nearest' });
  }

  /** Run a request with a spinner in the clicked button and the window locked. Null when it failed. */
  async function working(button, text, task, failed) {
    busy = true;
    const icon = button.querySelector('i.fa');
    const was = icon?.className;
    const restore = icon ? null : _rstPoBtnBusy(button, text);
    if (icon) icon.className = 'fa fa-spinner fa-spin';
    let res;
    try { res = await task(); } catch { res = { status: 0 }; } finally {
      busy = false;
      restore?.();
      if (icon) icon.className = was;
    }
    if (res.status === 200) return res.body.data;
    failed(errorOf(res, 'Could not do this. Try again.'));
    return null;
  }

  function setData(data) {
    w.data = data;
    if (!picked()) w.picked = null;
  }

  // ── Actions ─────────────────────────────────────────────────────────────
  async function open(button) {
    if (busy) return;
    w.picked = null;
    const data = await working(button, 'Loading...', () => API.hotelEmptyNights(w.days, today()), msg => toast(msg, 'error'));
    if (!data) return;
    setData(data);
    draw('list');
    _rstPoWinShow($('#hen-modal'));
  }

  function close() {
    if (!busy) _rstPoWinHide($('#hen-modal'));
  }

  async function showDays(button) {
    const days = Number(button.dataset.days);
    if (days === w.days) return;
    const data = await working(button, 'Loading...', () => API.hotelEmptyNights(days, today()), showError);
    if (!data) return;
    w.days = days;
    macGlideSize(win, () => { setData(data); draw('list'); });
  }

  /** Save or remove the price of the chosen nights, then back to the fresh list. */
  async function change(button, text, price) {
    const g = picked();
    const body = { room_type_id: g.room_type_id, from: g.from, to: g.to, days: w.days, today: today() };
    const data = await working(button, text, () => price === null ? API.hotelRemoveSpecialPrice(body) : API.hotelSetSpecialPrice({ ...body, price }), showError);
    if (!data) return;
    w.picked = null;
    setData(data);
    draw('list', 'htl-slide-back');
    toast(price === null ? 'Back to the normal price' : 'Special price saved', 'success');
    window.HotelTab.refresh(); // the calendar and tonight's prices behind the window
  }

  function savePrice(button) {
    const g = picked(), price = Number($('#hen-price').value);
    if (!(price > 0)) return showError('Enter the special price.');
    if (price >= g.normal) return showError(`The special price must be lower than the normal price of ${formatMoney(g.normal)}.`);
    if (price < minOf(g)) return showError(`The lowest price for ${g.name} is ${formatMoney(minOf(g))}. You can change it in the settings.`);
    change(button, 'Saving...', price);
  }

  async function saveSettings(button) {
    const max = Number($('#hen-max').value);
    if (!(max >= 5 && max <= 90)) return showError('The biggest discount must be from 5 to 90%.');
    const inputs = [...$$('#hen-form [data-min]')];
    if (inputs.some(i => Number(i.value) < 0)) return showError('A price cannot be below zero.');
    const data = await working(button, 'Saving...', () => API.hotelSaveEmptyNightSettings({ max_percent: max, days: w.days, today: today(),
      min_prices: inputs.map(i => ({ room_type_id: Number(i.dataset.min), price: i.value === '' ? null : Number(i.value) })) }), showError);
    if (!data) return;
    setData(data);
    draw('list', 'htl-slide-back');
  }

  function act(button) {
    if (!button || button.disabled || busy) return;
    ({
      close, back: () => draw('list', 'htl-slide-back'),
      price: () => draw('price', 'htl-slide-next'), settings: () => draw('settings', 'htl-slide-next'),
      save: () => savePrice(button), remove: () => change(button, 'Removing...', null), 'save-settings': () => saveSettings(button),
    })[button.dataset.henAct]?.();
  }

  // ── Wiring ──────────────────────────────────────────────────────────────
  $('#hen-close').addEventListener('click', close);
  $('#hen-modal').addEventListener('mousedown', e => { if (e.target.id === 'hen-modal' && w.step === 'list') close(); }); // else a typed price would be lost
  $('#hen-footer').addEventListener('click', e => act(e.target.closest('[data-hen-act]')));
  const form = $('#hen-form');
  form.addEventListener('click', e => {
    if (busy) return;
    const days = e.target.closest('[data-days]');
    if (days) { showDays(days); return; }
    const key = e.target.closest('[data-gap]')?.dataset.gap;
    if (!key || key === w.picked) return;
    w.picked = key;
    // Only the marks change: a new list would break a double click
    form.querySelectorAll('[data-gap]').forEach(b => {
      const on = b.dataset.gap === key;
      b.classList.toggle('is-on', on);
      b.setAttribute('aria-checked', on);
      b.querySelector('i').className = `fa ${on ? 'fa-circle-check' : 'fa-circle'}`;
    });
    $('#hen-footer [data-hen-act="price"]').disabled = false;
  });
  form.addEventListener('dblclick', e => { if (e.target.closest('[data-gap]') && !busy && picked()) draw('price', 'htl-slide-next'); });
  form.addEventListener('input', () => showError(''));
  form.addEventListener('keydown', e => {
    if (e.key !== 'Enter' || e.target.tagName !== 'INPUT') return;
    e.preventDefault();
    act($('#hen-footer .po-btn-primary'));
  });
  $('#htl-empty').addEventListener('click', e => open(e.currentTarget));
  $('#rb-hotel-empty')?.addEventListener('click', e => open(e.currentTarget));

  return { open };
})();
