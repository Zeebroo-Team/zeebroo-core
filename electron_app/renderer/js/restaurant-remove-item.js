/* ══════════════════════════════════════════════════════════════════════════
   Restaurant - take a dish off an order the kitchen already has.

   Not started yet: a plain yes or no (or how many, when there is more than
   one). Once cooking has started we also ask why, and if the food was already
   made: yes records its ingredients as waste. The kitchen gets a CANCELLED
   ticket.

   window.RstRemoveItem.start(orderId, itemId, btn, onDone)
       onDone(order) gets the order as the server has it afterwards, or null
       when it changed on another screen and has to be loaded again.
   Needs internet: the server checks what the kitchen and other tills did.
   ══════════════════════════════════════════════════════════════════════════ */
(function () {
  'use strict';

  const REASONS = ['Wrong item entered', 'Customer changed their mind', 'Out of stock', 'Took too long', 'Problem with the food'];
  const OTHER   = 'Other';
  const ONLINE  = 'Removing a dish the kitchen already has needs an internet connection. Try again when you are back online.';

  let busy = false; // only one removal at a time

  /** May this dish be taken off here? The server checks again. */
  const allowed = (orderId, itemId, paidAmount) =>
    orderId > 0 && itemId > 0 && !(paidAmount > 0) && hasMemberPerm('rst_orders');

  async function start(orderId, itemId, btn, onDone) {
    if (busy) return;
    busy = true;
    const label = btn.innerHTML;
    btn.disabled  = true;
    btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i>';
    try {
      // The kitchen may have started it since this screen was drawn
      const res = await API.rstOrder(orderId);
      if (res.offline || res.status !== 200) {
        await appAlert({ title: 'Cannot remove it now', message: res.offline || [0, 502, 503, 504].includes(res.status) ? ONLINE : (res.body?.message || 'Could not load the order.') });
        return;
      }
      const order = res.body.data;
      const item  = (order.items || []).find(i => i.id === itemId);
      if (!item || ['paid', 'cancelled'].includes(order.status)) {
        toast(item ? `This order is already ${order.status}.` : 'This dish was already removed.', 'info');
        onDone(null);
        return;
      }
      if (order.paid_amount > 0) {
        await appAlert({ title: 'Part of this bill is paid', message: 'Dishes cannot be removed once part of the bill is paid.' });
        return;
      }

      // An Inventory product (a soda bottle) is never cooked: no reason to ask
      const started = !item.product_id && !item.no_kitchen && (order.status !== 'pending' || (item.status || 'pending') !== 'pending');
      const done = started || item.quantity > 1
        ? await askWindow(order, item, started)
        : await askConfirm(order, item);
      if (!done) return;

      toast(done.order.status === 'cancelled' ? 'That was the last dish, so the order is cancelled.' : `${done.quantity} x ${item.name} removed`, 'success');
      onDone(done.order);
      window.RstSoldOut.load(); // an outsourced dish may be back in stock
      window.rstKitchenPrint?.(order, [{ ...item, quantity: done.quantity, status: 'pending' }], { cancelled: true })
        ?.catch(err => toast(`Kitchen ticket not printed: ${err?.message || err}`, 'error'));
    } finally {
      busy = false;
      btn.disabled  = false;
      btn.innerHTML = label;
    }
  }

  async function send(order, item, body) {
    const release = window.RstOpenOrders.hold();
    const res = await API.rstRemoveItem(order.id, item.id, body);
    release();
    if (res.status === 200 && !res.offline) return { order: res.body.data, quantity: body.quantity };
    return {
      started: !!(res.body?.errors?.reason || res.body?.errors?.food_made),
      error: res.offline || [0, 502, 503, 504].includes(res.status) ? ONLINE
        : (res.body?.errors ? Object.values(res.body.errors).flat()[0] : res.body?.message) || 'Could not remove it.',
    };
  }

  async function askConfirm(order, item) {
    const ok = await appConfirm({
      minimal: true, danger: true,
      title: `Remove ${item.name}?`,
      message: item.no_kitchen ? 'It goes back into stock. If it was thrown away, record it in Wastage too.' : item.product_id ? 'It goes back into stock.' : 'The kitchen has not started it. A CANCELLED ticket is printed for them.',
      confirmText: 'Remove', cancelText: 'Keep it',
    });
    if (!ok) return null;
    const res = await send(order, item, { quantity: 1 });
    if (res.order) return res;
    if (res.started) return askWindow(order, item, true); // started while we were asking
    await appAlert({ title: 'Not removed', message: res.error });
    return null;
  }

  const madeOption = (value, icon, name, sub) => `
    <button type="button" class="rcx-opt" role="radio" aria-checked="false" data-made="${value}">
      <span class="rcx-opt-icon"><i class="fa ${icon}"></i></span>
      <span class="rcx-opt-text"><b>${name}</b><small>${sub}</small></span>
      <span class="rcx-check"><i class="fa fa-check"></i></span>
    </button>`;

  const whyHtml = () => `
    <h3 class="rcx-q">Why is it removed?</h3>
    <div class="rri-reasons" role="radiogroup" aria-label="Why is it removed?">
      ${[...REASONS, OTHER].map(r => `<button type="button" class="rri-reason" role="radio" aria-checked="false" data-reason="${escHtml(r)}">${escHtml(r)}</button>`).join('')}
    </div>
    <input type="text" class="rst-pos-input rri-other" maxlength="200" placeholder="Type the reason" aria-label="Reason" style="display:none">
    <h3 class="rcx-q">Was the food already made?</h3>
    <div class="rcx-opts" role="radiogroup" aria-label="Was the food already made?">
      ${madeOption('1', 'fa-trash-can', 'Yes, it was made', 'The ingredients are recorded as waste')}
      ${madeOption('0', 'fa-box-open', 'No, not yet', 'The ingredients stay in your stock')}
    </div>`;

  /** Quantity, and once cooking has started the reason too. Resolves { order, quantity } or null. */
  function askWindow(order, item, started) {
    return new Promise(resolve => {
      const max = item.quantity;
      const el  = document.createElement('div');
      el.className = 'modal-overlay mac-overlay';
      el.innerHTML = `
        <div class="mac-window rcx-window rri-window" role="dialog" aria-modal="true" aria-labelledby="rri-title">
          <div class="mac-titlebar">
            <div class="mac-title">
              <span class="mac-title-icon"><i class="fa fa-ban"></i></span>
              <div style="min-width:0"><div class="mac-title-main" id="rri-title">Remove ${escHtml(item.name)}</div></div>
            </div>
            <div class="mac-win-btns" style="margin-left:auto">
              <button type="button" class="mac-close-btn" data-close title="Close (Esc)"><i class="fa fa-xmark"></i></button>
            </div>
          </div>
          <div class="mac-scroll">
            ${max > 1 ? `
              <div class="rri-qty">
                <span>How many to remove<small>${max} on order ${escHtml(order.order_number)}</small></span>
                <span class="rst-pay-stepper">
                  <button type="button" data-step="-1" aria-label="Less"><i class="fa fa-minus"></i></button>
                  <strong data-qty aria-live="polite">1</strong>
                  <button type="button" data-step="1" aria-label="More"><i class="fa fa-plus"></i></button>
                </span>
              </div>` : ''}
            <div data-why>${started ? whyHtml() : ''}</div>
            <div class="co-alert rri-error mac-alert" role="alert" style="display:none"></div>
          </div>
          <div class="po-aim-footer mac-footer">
            <button type="button" class="po-btn-ghost" data-keep>Keep it</button>
            <button type="button" class="po-btn-primary" data-go></button>
          </div>
        </div>`;
      document.body.appendChild(el);

      const go    = el.querySelector('[data-go]');
      const error = el.querySelector('.rri-error');
      let qty = 1, reason = null, made = null, sending = false, closed = false;

      const other  = () => el.querySelector('.rri-other');
      const why    = () => (reason === OTHER ? other().value.trim() : reason);
      const ready  = () => !started || (!!why() && made !== null);
      const redraw = () => {
        const n = el.querySelector('[data-qty]');
        if (n) {
          n.textContent = qty;
          el.querySelector('[data-step="-1"]').disabled = qty <= 1;
          el.querySelector('[data-step="1"]').disabled  = qty >= max;
        }
        go.textContent = max > 1 ? `Remove ${qty}` : 'Remove';
        go.disabled = !ready();
      };
      const onKey = e => { if (e.key === 'Escape') { e.stopPropagation(); finish(null); } };
      function finish(result) {
        if (closed || (sending && !result)) return;
        closed = true;
        document.removeEventListener('keydown', onKey, true);
        _rstPoWinHide(el);
        setTimeout(() => el.remove(), 220);
        resolve(result);
      }
      const pick = (sel, btn) => el.querySelectorAll(sel).forEach(o => {
        o.classList.toggle('is-picked', o === btn);
        o.setAttribute('aria-checked', String(o === btn));
      });
      async function submit() {
        if (sending || !ready()) return;
        sending = true;
        go.disabled  = true;
        go.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Removing';
        error.style.display = 'none';
        const res = await send(order, item, started ? { quantity: qty, reason: why(), food_made: made } : { quantity: qty });
        sending = false;
        if (res.order) { finish(res); return; }
        if (res.started && !started) {
          started = true; // cooking started while this window was open
          el.querySelector('[data-why]').innerHTML = whyHtml();
        }
        error.textContent = res.error;
        error.style.display = '';
        redraw();
      }

      el.addEventListener('click', e => {
        if (sending) return;
        const step = e.target.closest('[data-step]');
        const r    = e.target.closest('[data-reason]');
        const m    = e.target.closest('[data-made]');
        if (step) qty = Math.min(max, Math.max(1, qty + Number(step.dataset.step)));
        else if (r) {
          reason = r.dataset.reason;
          pick('[data-reason]', r);
          other().style.display = reason === OTHER ? '' : 'none';
          if (reason === OTHER) other().focus();
        } else if (m) {
          made = m.dataset.made === '1';
          pick('[data-made]', m);
        } else if (e.target.closest('[data-go]')) { submit(); return; }
        else if (e.target.closest('[data-keep], [data-close]')) { finish(null); return; }
        else return;
        redraw();
      });
      el.addEventListener('dblclick', e => { if (e.target.closest('[data-made]')) submit(); });
      el.addEventListener('input', redraw);
      el.addEventListener('mousedown', e => { if (e.target === el) finish(null); });
      document.addEventListener('keydown', onKey, true);

      redraw();
      _rstPoWinShow(el);
      setTimeout(() => (el.querySelector('[data-reason], [data-step="1"]') || go).focus(), 40);
    });
  }

  window.RstRemoveItem = { start, allowed };
})();
