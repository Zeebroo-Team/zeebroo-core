/* ══════════════════════════════════════════════════════════════════════════
   Restaurant POS - a discount on the whole bill.

   A % or an amount, always with a reason. The server shares it across the
   bill's orders; service charge and tax are worked out after it. A % also
   covers dishes sent later; an amount does not grow.

   window.RstDiscount
     of(cart, subtotal) the bill's discount for the cart preview
     open(btn)          the window, for the open tab
   Before the first send it is kept on the cart and goes with the order (offline
   too). Once sent, changing it needs internet. Needs the "Give discounts" permission. Not once part of the bill is paid.
   ══════════════════════════════════════════════════════════════════════════ */
(function () {
  'use strict';

  const REASONS = ['Regular customer', 'Birthday', 'Staff meal', 'Complaint', "Owner's guest"];
  const OTHER   = 'Other';
  const QUICK   = [5, 10, 15, 20];
  const ONLINE  = 'A discount needs an internet connection. Try again when you are back online.';
  const isDown  = res => res.offline || [0, 502, 503, 504].includes(res.status);
  const r2      = v => Math.round((Number(v) || 0) * 100) / 100;
  const open    = c => (c.orders || []).filter(o => !['paid', 'cancelled'].includes(o.status));
  const pctText = v => `${r2(v)}%`;

  let busy = false;

  /** The bill's discount: { amount, label, reason, type, value } or null. subtotal: every dish on the tab. */
  function of(c, subtotal) {
    const list = open(c).filter(o => o.discount_type);
    if (!list.length) return draft(c, subtotal);
    const pct = list.find(o => o.discount_type === 'percent');
    const amount = pct
      ? r2(subtotal * Number(pct.discount_value) / 100)                 // dishes sent later get it too
      : Math.min(subtotal, r2(list.reduce((s, o) => s + Number(o.discount_amount || 0), 0)));
    return {
      amount,
      type:   pct ? 'percent' : 'amount',
      value:  pct ? Number(pct.discount_value) : r2(list.reduce((s, o) => s + Number(o.discount_value || 0), 0)),
      label:  pct ? `Discount (${pctText(pct.discount_value)})` : 'Discount',
      reason: list[0].discount_reason || '',
      by:     list[0].discount_by || '',
    };
  }

  /** Picked before anything was sent: it goes with the first order. */
  function draft(c, subtotal) {
    const d = c.discount;
    if (!d || Object.values(c.cart).some(i => i.status === 'ordered')) return null;
    const pct = d.type === 'percent';
    return {
      amount: r2(pct ? subtotal * d.value / 100 : Math.min(subtotal, d.value)),
      type: d.type, value: d.value, reason: d.reason, by: '', draft: true,
      label: pct ? `Discount (${pctText(d.value)})` : 'Discount',
    };
  }

  /** For Send to Kitchen: the discount to send with a new order, or null. */
  function toSend(c) {
    return c.discount && !Object.values(c.cart).some(i => i.status === 'ordered') ? { ...c.discount } : null;
  }

  async function openWindow(btn) {
    if (busy) return;
    const tabKey = _rstPosTabKey(_rstPos.activeTab);
    const c      = _rstPosGetCart();
    const lines  = Object.values(c.cart).filter(i => i.status === 'ordered');
    const ids    = [...new Set(lines.map(i => i.orderId))];
    const fresh  = !ids.length; // nothing sent yet: kept here and sent with the order
    if (fresh && !Object.keys(c.cart).length) return;
    if (ids.some(id => !(id > 0))) {
      await appAlert({ title: 'Not uploaded yet', message: 'This order was taken offline. You can give a discount once it has uploaded.' });
      return;
    }
    if (c.paidAmount > 0) {
      await appAlert({ title: 'Part of this bill is paid', message: 'The discount cannot change once part of the bill is paid.' });
      return;
    }
    busy = true;
    try {
      const all  = fresh ? Object.values(c.cart) : lines;
      const sent = r2(all.reduce((s, i) => s + i.price * i.qty, 0));
      const done = await askWindow(tabKey, c, ids, sent, of(c, sent));
      if (!done) return;
      if (fresh) { _rstPosRenderCart(); toast(done.removed ? 'Discount removed' : 'Discount added. It is saved when you send the order.', 'success'); return; }
      window.RstOpenOrders.ordersChanged(tabKey, done.orders);
      toast(done.removed ? 'Discount removed' : 'Discount given', 'success');
    } finally {
      busy = false;
    }
  }

  function askWindow(tabKey, c, ids, subtotal, now) {
    return new Promise(resolve => {
      const money = v => formatMoney(v, { currency: _rstPos.currency });
      const type0 = _rstPosOrderType(tabKey);
      const el = document.createElement('div');
      el.className = 'modal-overlay mac-overlay';
      el.innerHTML = `
        <div class="mac-window rcx-window rdc-window" role="dialog" aria-modal="true" aria-labelledby="rdc-title">
          <div class="mac-titlebar">
            <div class="mac-title">
              <span class="mac-title-icon"><i class="fa fa-tag"></i></span>
              <div style="min-width:0"><div class="mac-title-main" id="rdc-title">${now ? 'Change the discount' : 'Give a discount'}</div></div>
            </div>
            <div class="mac-win-btns" style="margin-left:auto">
              <button type="button" class="mac-close-btn" data-close title="Close (Esc)"><i class="fa fa-xmark"></i></button>
            </div>
          </div>
          <div class="mac-scroll">
            <div class="rdc-seg" role="radiogroup" aria-label="Discount as">
              <button type="button" role="radio" data-type="percent">Percent</button>
              <button type="button" role="radio" data-type="amount">Amount</button>
            </div>
            <div class="rdc-value">
              <input type="number" min="0" step="any" inputmode="decimal" class="rst-pos-input" data-value aria-label="Discount">
              <span data-unit></span>
            </div>
            <div class="rdc-quick" data-quick>${QUICK.map(p => `<button type="button" class="rri-reason" data-quick-pct="${p}">${p}%</button>`).join('')}</div>
            <h3 class="rcx-q">Why?</h3>
            <div class="rri-reasons" role="radiogroup" aria-label="Why?">
              ${[...REASONS, OTHER].map(r => `<button type="button" class="rri-reason" role="radio" aria-checked="false" data-reason="${escHtml(r)}">${escHtml(r)}</button>`).join('')}
            </div>
            <input type="text" class="rst-pos-input rri-other" maxlength="200" placeholder="Type the reason" aria-label="Reason" style="display:none">
            <div class="rdc-sum">
              <div><span>Dishes</span><span>${money(subtotal)}</span></div>
              <div><span>Discount</span><span data-off>-</span></div>
              <div class="rdc-total"><span>New total</span><span data-total></span></div>
            </div>
            <div class="co-alert rri-error mac-alert" role="alert" style="display:none"></div>
          </div>
          <div class="po-aim-footer mac-footer">
            ${now ? '<button type="button" class="po-btn-ghost rdc-remove" data-remove>Remove discount</button>' : ''}
            <button type="button" class="po-btn-ghost" data-close>Cancel</button>
            <button type="button" class="po-btn-primary" data-go>Give discount</button>
          </div>
        </div>`;
      document.body.appendChild(el);

      const input = el.querySelector('[data-value]');
      const go    = el.querySelector('[data-go]');
      const error = el.querySelector('.rri-error');
      const other = el.querySelector('.rri-other');
      let type = now?.type || 'percent', reason = null, sending = false, closed = false;
      input.value = now ? r2(now.value) : '';
      if (now?.reason) {
        reason = REASONS.includes(now.reason) ? now.reason : OTHER;
        if (reason === OTHER) other.value = now.reason;
      }

      const why = () => (reason === OTHER ? other.value.trim() : reason);
      const off = () => {
        const v = Number(input.value) || 0;
        return r2(type === 'percent' ? subtotal * Math.min(v, 100) / 100 : Math.min(v, subtotal));
      };
      const problem = () => {
        const v = Number(input.value) || 0;
        if (!(v > 0)) return 'Enter the discount.';
        if (type === 'percent' && v > 100) return 'A discount can be at most 100%.';
        if (type === 'amount' && v > subtotal) return `The discount is more than the dishes (${money(subtotal)}).`;
        if (!why()) return 'Choose a reason.';
        return '';
      };

      function redraw() {
        el.querySelectorAll('[data-type]').forEach(b => {
          b.classList.toggle('is-on', b.dataset.type === type);
          b.setAttribute('aria-checked', String(b.dataset.type === type));
        });
        el.querySelectorAll('[data-reason]').forEach(b => {
          b.classList.toggle('is-picked', b.dataset.reason === reason);
          b.setAttribute('aria-checked', String(b.dataset.reason === reason));
        });
        el.querySelectorAll('[data-quick-pct]').forEach(b => b.classList.toggle('is-picked', type === 'percent' && Number(input.value) === Number(b.dataset.quickPct)));
        el.querySelector('[data-quick]').style.display = type === 'percent' ? '' : 'none';
        el.querySelector('[data-unit]').textContent = type === 'percent' ? '%' : (_rstPos.currency || '');
        other.style.display = reason === OTHER ? '' : 'none';
        const cut = off();
        const est = _rstEstimateCharges(subtotal, type0, c.scWaived, cut);
        el.querySelector('[data-off]').textContent = cut > 0 ? `-${money(cut)}` : '-';
        el.querySelector('[data-total]').textContent = money(Math.max(0, subtotal - cut) + est.service + est.tax);
        go.disabled = !!problem();
        go.title = problem();
      }

      const onKey = e => {
        if (e.key === 'Escape') { e.stopPropagation(); finish(null); }
        else if (e.key === 'Enter' && !e.isComposing && e.target.tagName === 'INPUT') { e.preventDefault(); send(false); }
      };
      function finish(result) {
        if (closed || (sending && !result)) return;
        closed = true;
        document.removeEventListener('keydown', onKey, true);
        _rstPoWinHide(el);
        setTimeout(() => el.remove(), 220);
        resolve(result);
      }

      async function send(remove) {
        if (sending || (!remove && problem())) return;
        sending = true;
        const btn  = remove ? el.querySelector('[data-remove]') : go;
        const text = btn.textContent;
        el.querySelectorAll('.mac-footer button').forEach(b => { b.disabled = true; });
        btn.innerHTML = `<i class="fa fa-spinner fa-spin"></i> ${remove ? 'Removing' : 'Saving'}`;
        error.style.display = 'none';
        if (!ids.length) { // nothing sent yet
          sending = false;
          c.discount = remove ? null : { type, value: Number(input.value), reason: why() };
          finish({ orders: [], removed: remove });
          return;
        }
        const release = window.RstOpenOrders.hold();
        const res = await API.rstBillDiscount(ids, remove ? { type: null } : { type, value: Number(input.value), reason: why() });
        release();
        sending = false;
        if (res.status === 200 && !res.offline) { finish({ orders: res.body.data || [], removed: remove }); return; }
        el.querySelectorAll('.mac-footer button').forEach(b => { b.disabled = false; });
        btn.textContent = text;
        error.textContent = isDown(res) ? ONLINE : Object.values(res.body?.errors || {}).flat()[0] || res.body?.message || 'Could not save the discount.';
        error.style.display = '';
        redraw();
        if (res.status === 422) window.RstOpenOrders.refresh(tabKey); // the bill may have changed
      }

      el.addEventListener('click', e => {
        if (sending) return;
        const t = e.target.closest('[data-type]'), q = e.target.closest('[data-quick-pct]'), r = e.target.closest('[data-reason]');
        if (t) { if (type !== t.dataset.type) { type = t.dataset.type; input.value = ''; } input.focus(); }
        else if (q) input.value = q.dataset.quickPct;
        else if (r) { reason = r.dataset.reason; if (reason === OTHER) setTimeout(() => other.focus(), 0); }
        else if (e.target.closest('[data-go]')) { send(false); return; }
        else if (e.target.closest('[data-remove]')) { send(true); return; }
        else if (e.target.closest('[data-close]')) { finish(null); return; }
        else return;
        redraw();
      });
      el.addEventListener('input', redraw);
      el.addEventListener('mousedown', e => { if (e.target === el) finish(null); });
      document.addEventListener('keydown', onKey, true);

      redraw();
      _rstPoWinShow(el);
      setTimeout(() => input.focus(), 40);
    });
  }

  document.addEventListener('click', e => {
    const btn = e.target.closest('#rst-pos-disc-btn');
    if (btn) openWindow(btn);
  });

  window.RstDiscount = { of, toSend, open: openWindow };
})();
