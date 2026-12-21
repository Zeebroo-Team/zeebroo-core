/* ══════════════════════════════════════════════════════════════════════════
   Restaurant - cancel an order.

   An order the kitchen has not started only needs a yes or no. Once cooking
   has started we ask if the food was already made: yes records its
   ingredients as waste, no leaves them in stock.

   window.rstCancelOrder(order) asks, cancels and prints an ORDER CANCELLED
   kitchen ticket. Resolves { kept: true }, { error } or { done: true }
   (cancelled now, or already closed on another screen: load the list again).
   ══════════════════════════════════════════════════════════════════════════ */
(function () {
  'use strict';

  let asking = null; // only one question at a time

  function ask(order) {
    if (asking) return asking;
    asking = (order.status === 'pending' ? askPending(order) : askFoodMade(order)).finally(() => { asking = null; });
    return asking;
  }

  async function askPending(order) {
    const ok = await appConfirm({
      minimal: true, danger: true,
      title: `Cancel order ${order.order_number}?`,
      message: 'The kitchen has not started it. Nothing is taken from your stock.',
      confirmText: 'Cancel order', cancelText: 'Keep order',
    });
    return ok ? { food_made: false } : null;
  }

  const option = (value, icon, name, sub) => `
    <button type="button" class="rcx-opt" role="radio" aria-checked="false" data-made="${value}">
      <span class="rcx-opt-icon"><i class="fa ${icon}"></i></span>
      <span class="rcx-opt-text"><b>${name}</b><small>${sub}</small></span>
      <span class="rcx-check"><i class="fa fa-check"></i></span>
    </button>`;

  function askFoodMade(order) {
    return new Promise(resolve => {
      const el = document.createElement('div');
      el.className = 'modal-overlay mac-overlay';
      el.innerHTML = `
        <div class="mac-window rcx-window" role="dialog" aria-modal="true" aria-labelledby="rcx-title">
          <div class="mac-titlebar">
            <div class="mac-title">
              <span class="mac-title-icon"><i class="fa fa-ban"></i></span>
              <div style="min-width:0">
                <div class="mac-title-main" id="rcx-title">Cancel order ${escHtml(order.order_number)}</div>
              </div>
            </div>
            <div class="mac-win-btns" style="margin-left:auto">
              <button type="button" class="mac-close-btn" data-mac-close title="Close (Esc)"><i class="fa fa-xmark"></i></button>
            </div>
          </div>
          <div class="mac-scroll">
            <h3 class="rcx-q">Was the food already made?</h3>
            <div class="rcx-opts" role="radiogroup" aria-label="Was the food already made?">
              ${option('1', 'fa-trash-can', 'Yes, it was made', 'The ingredients are recorded as waste')}
              ${option('0', 'fa-box-open', 'No, not yet', 'The ingredients stay in your stock')}
            </div>
          </div>
          <div class="po-aim-footer mac-footer">
            <button type="button" class="po-btn-ghost" data-keep>Keep order</button>
            <button type="button" class="po-btn-primary" data-go disabled>Cancel order</button>
          </div>
        </div>`;
      document.body.appendChild(el);

      const go   = el.querySelector('[data-go]');
      const opts = [...el.querySelectorAll('.rcx-opt')];
      let picked = null;
      let closed = false;

      const finish = result => {
        if (closed) return;
        closed = true;
        _rstPoWinHide(el);
        setTimeout(() => el.remove(), 220);
        resolve(result);
      };
      const submit = () => { if (picked !== null) finish({ food_made: picked }); };
      const pick = btn => {
        picked = btn.dataset.made === '1';
        opts.forEach(o => {
          o.classList.toggle('is-picked', o === btn);
          o.setAttribute('aria-checked', String(o === btn));
        });
        go.disabled = false;
      };

      opts.forEach(o => {
        o.addEventListener('click', () => pick(o));
        o.addEventListener('dblclick', submit);
      });
      go.addEventListener('click', submit);
      el.querySelector('[data-keep]').addEventListener('click', () => finish(null));
      el.querySelector('[data-mac-close]').addEventListener('click', () => finish(null));
      el.addEventListener('mousedown', e => { if (e.target === el) finish(null); });

      _rstPoWinShow(el);
      setTimeout(() => opts[0].focus(), 40);
    });
  }

  async function rstCancelOrder(shown) {
    // The kitchen or another till may have changed it since this window opened.
    // Offline (or if it can't be read) we go by what is on the screen.
    let order = shown;
    const now = await API.rstOrder(shown.id);
    if (now.status === 200 && !now.offline && now.body?.data) {
      order = now.body.data;
      if (!['pending', 'preparing', 'ready'].includes(order.status)) {
        toast(`Order ${order.order_number} is already ${order.status}.`, 'info');
        return { done: true };
      }
    }

    const answer = await ask(order);
    if (!answer) return { kept: true };

    const res = await API.rstOrderStatus(order.id, 'cancelled', answer);
    if (res.status !== 200) return { error: res.body?.error || res.body?.message || 'Could not cancel the order.' };

    toast(`Order ${order.order_number} cancelled`, 'success');
    // Not waited for: the order is cancelled whatever the printer does
    window.rstKitchenPrint?.(order, (order.items || []).filter(i => i.status !== 'served'), { cancelled: 'order' })
      ?.catch(err => toast(`Kitchen ticket not printed: ${err?.message || err}`, 'error'));
    return { done: true };
  }

  window.rstCancelOrder = rstCancelOrder;
})();
