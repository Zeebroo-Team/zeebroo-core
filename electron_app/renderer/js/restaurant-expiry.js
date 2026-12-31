'use strict';

// Expiry dates of ingredients (Inventory > Ingredients): the Expires column, the
// "Expiring soon" filter and the window with the dates of what is in stock.
// Server side: Modules/Restaurant IngredientExpiryService.
// Dates are shared by every till, so changing them needs internet. Stock In does not.
window.RstExpiry = (() => {
  const { shell, iso, addDays, errorOf } = window.RstOutsource.ui;
  const { qty, niceDay } = window.RstOutsource;
  const WARN_DAYS = 2; // the same as on the server

  let today = iso(new Date()); // the restaurant's day, which ends at 5 AM: the server says which one it is
  const setToday = day => { if (day) today = day; };

  /** '' while it is far away, else expired / today / soon */
  function stateOf(day) {
    if (!day) return '';
    if (day < today) return 'expired';
    if (day === today) return 'today';
    return day <= addDays(today, WARN_DAYS) ? 'soon' : '';
  }

  const words = day => ({ expired: `Expired ${niceDay(day)}`, today: 'Expires today' }[stateOf(day)] || niceDay(day));
  const isSoon = ing => !!stateOf(ing.batches?.[0]?.expires_on);

  /** The last day by the ingredient's own setting; '' when it has none or that day is over. */
  function defaultDay(ing, from) {
    if (ing?.expiry_days == null) return '';
    const day = addDays(from || today, ing.expiry_days);
    return day < today ? '' : day;
  }

  /** The Expires cell of the list. */
  function cell(ing) {
    const list = ing.batches || [];
    if (!list.length) {
      return ing.quantity > 0
        ? `<button type="button" class="rex-day is-none" data-action="expiry" data-id="${ing.id}" title="This stock has no expiry date">Set date</button>`
        : '<span class="rex-dash">-</span>';
    }
    const day = list[0].expires_on;
    return `<button type="button" class="rex-day ${stateOf(day) ? `is-${stateOf(day)}` : ''}" data-action="expiry" data-id="${ing.id}" title="${escAttr(`${qty(list[0].quantity)} ${ing.unit} - click to see every date`)}">${escHtml(words(day))}${list.length > 1 ? `<small>+${list.length - 1}</small>` : ''}</button>`;
  }

  // ── The dates of one ingredient ──────────────────────────────────────────
  let isOpen = false;

  function open(ing, onChange) {
    if (isOpen) return;
    isOpen = true;
    let saving = false;
    const close = () => { if (saving) return; isOpen = false; win.remove(); };
    const list    = ing.batches || [];
    const undated = Math.max(0, Math.round((ing.quantity - list.reduce((a, b) => a + b.quantity, 0)) * 1000) / 1000);

    const win = shell('ros-window rex-window', 'fa-calendar-day', `${ing.name} - expiry dates`, `
      <div class="rss-alert mac-alert" role="alert" data-alert style="display:none"></div>
      ${list.length ? `<div class="rss-group-title">In stock, first to expire first</div>
      <div class="rss-group">${list.map(b => `
        <div class="rss-row" data-batch="${b.id}">
          <span class="rex-what"><b>${escHtml(`${qty(b.quantity)} ${ing.unit}`)}</b><small>Received ${escHtml(niceDay(b.received_on))}${b.grn_number ? ` - ${escHtml(b.grn_number)}` : ''}</small></span>
          ${stateOf(b.expires_on) ? `<span class="rex-tag is-${stateOf(b.expires_on)}">${{ expired: 'Expired', today: 'Today', soon: 'Soon' }[stateOf(b.expires_on)]}</span>` : ''}
          ${stateOf(b.expires_on) === 'expired'
            ? `<span class="rex-old">${escHtml(niceDay(b.expires_on))}</span><button type="button" class="po-btn-ghost" data-waste="${b.id}"><i class="fa fa-trash-can"></i> Move to Wastage</button>`
            : `<input type="date" class="rss-select" min="${today}" value="${b.expires_on}" aria-label="Last day">`}
        </div>`).join('')}</div>` : ''}
      ${undated > 0 ? `<div class="rss-group-title">Without a date</div>
      <div class="rss-group"><div class="rss-row">
        <span class="rex-qty"><input type="number" class="rss-select" data-qty min="0" max="${undated}" step="any" value="${undated}" aria-label="How much" data-wheel-blur> of ${escHtml(`${qty(undated)} ${ing.unit}`)}</span>
        <input type="date" class="rss-select" data-new min="${today}" aria-label="Last day"></div></div>` : ''}
      ${!list.length && undated <= 0 ? '<div class="ros-hint">There is none in stock. Set the date when you add stock.</div>' : ''}
      <p class="rss-note">Cooking uses what expires first. ${ing.auto_waste_expired
        ? 'After its last day it moves to Wastage by itself.'
        : 'After its last day it stays in stock until you move it to Wastage. You get a notification.'} You can change that with Edit.</p>`,
      `<button type="button" class="po-btn-ghost" data-close>Cancel</button>
       <button type="button" class="po-btn-primary" data-save disabled><i class="fa fa-check"></i> Save</button>`, close);
    const { el } = win;
    const body = el.querySelector('.ros-body'), save = el.querySelector('[data-save]'), alertEl = el.querySelector('[data-alert]');
    const say = msg => { alertEl.textContent = msg || ''; alertEl.style.display = msg ? '' : 'none'; };
    const newDay = body.querySelector('[data-new]'), newQty = body.querySelector('[data-qty]');

    const changes = () => list.map(b => ({ b, input: body.querySelector(`[data-batch="${b.id}"] input`) }))
      .filter(x => x.input && x.input.value !== x.b.expires_on).map(x => ({ batch_id: x.b.id, expires_on: x.input.value || null }));
    body.addEventListener('input', () => { say(''); save.disabled = !changes().length && !newDay?.value; });

    async function send(btn, text, call, message) {
      if (saving) return;
      say('');
      saving = true;
      const done = _rstPoBtnBusy(btn, text);
      const res = await call();
      saving = false;
      done();
      if (res.status !== 200 || res.offline) { say(errorOf(res, 'Could not save. Try again.')); return; }
      close();
      toast(message, 'success');
      onChange?.();
    }

    save.addEventListener('click', () => {
      const n = Number(newQty?.value);
      if (newDay?.value && !(n >= 0.001 && n <= undated)) return say(`Enter how much gets this date, up to ${qty(undated)} ${ing.unit}.`);
      send(save, 'Saving', () => API.rstIngredientExpiry(ing.id, {
        dates: changes(), undated: newDay?.value ? { quantity: n, expires_on: newDay.value } : null,
      }), 'Expiry dates saved');
    });
    body.addEventListener('click', e => {
      const btn = e.target.closest('[data-waste]');
      if (btn) send(btn, 'Moving', () => API.rstIngredientExpiryWaste(ing.id, Number(btn.dataset.waste)), `Expired ${ing.name} moved to Wastage`);
    });
  }

  return { setToday, isSoon, defaultDay, cell, open };
})();
