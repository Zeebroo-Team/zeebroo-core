/* ══════════════════════════════════════════════════════════════════════════
   Restaurant POS - guests change tables.

   One window for both: pick a free table to move there, or a table with guests
   to put both on one bill. The kitchen gets a TABLE CHANGED ticket when it
   still has dishes to bring. Dishes typed but not sent yet go along.

   Needs internet: the server checks what the other tills did. Not possible once
   a part of either bill is paid.
   ══════════════════════════════════════════════════════════════════════════ */
(function () {
  'use strict';

  const ONLINE = 'Moving a table needs an internet connection. Try again when you are back online.';
  const isDown = res => res.offline || [0, 502, 503, 504].includes(res.status);
  const isOpen = o => !['paid', 'cancelled'].includes(o.status);

  let busy = false; // one window at a time

  /** Unpaid orders per table id, as the server has them now. Null when that can't be read. */
  async function readBills() {
    const [res] = await Promise.all([API.rstDineInBills(), window.RstBookings.load()]);
    if (res.status !== 200 || res.offline) return { error: isDown(res) ? ONLINE : (res.body?.message || 'Could not load the open orders.') };
    const bills = {};
    (res.body?.data || []).forEach(o => {
      if (!o.table || !isOpen(o)) return;
      const b = bills[o.table.id] ||= { orders: 0, due: 0, paid: 0 };
      b.orders++;
      b.due  += Number(o.balance) || 0;
      b.paid += Number(o.paid_amount) || 0;
    });
    return { bills };
  }

  async function start(btn) {
    const from = _rst.tables.find(t => String(t.id) === _rstPosTabKey(_rstPos.activeTab));
    if (busy || !from) return;
    const cart = _rstPosGetCart(from.id);
    if (Object.values(cart.cart).some(i => i.status === 'ordered' && i.orderId < 0)) {
      await appAlert({ title: 'Not uploaded yet', message: 'This order was taken offline. You can move it once it has uploaded.' });
      return;
    }

    busy = true;
    const label = btn.innerHTML;
    btn.disabled  = true;
    btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i>';
    try {
      const { bills, error } = await readBills();
      if (error) { await appAlert({ title: 'Cannot move it now', message: error }); return; }
      if (!bills[from.id]) { window.RstOpenOrders.loadTable(from.id); return; } // paid or moved on another till
      if (cart.paidAmount > 0 || bills[from.id].paid > 0) {
        await appAlert({ title: 'Part of this bill is paid', message: 'The table cannot be moved or merged once part of the bill is paid.' });
        return;
      }
      if (_rst.tables.filter(t => t.status !== 'inactive').length < 2) {
        await appAlert({ title: 'No other table', message: 'Add another table first, in Restaurant > Tables.' });
        return;
      }
      const done = await askWindow(from, bills);
      if (done) finish(from, done);
    } finally {
      busy = false;
      btn.disabled  = false;
      btn.innerHTML = label;
    }
  }

  // ── The window ───────────────────────────────────────────────────────────
  const money = v => formatMoney(v, { currency: _rstPos.currency });
  const seats = t => `${t.capacity} ${Number(t.capacity) === 1 ? 'seat' : 'seats'}`;

  function cardHtml(t, bills, picked) {
    const bill    = bills[t.id];
    const booked  = window.RstBookings.label(t);
    const partly  = bill?.paid > 0;
    const sub     = partly ? 'Part of the bill is paid' : bill ? money(bill.due) : t.taken ? 'No order yet' : booked ? `Reserved ${booked}` : t.capacity ? seats(t) : 'Free';
    const state   = t.taken ? 'occupied' : booked ? 'reserved' : 'available';
    return `
      <button type="button" class="rtm-card${picked === t.id ? ' is-picked' : ''}" role="radio" aria-checked="${picked === t.id}" data-table="${t.id}"${partly ? ' disabled' : ''}>
        <span class="rtm-name"><span class="rst-tbl-dot ${state}"></span><b>${escHtml(t.name)}</b></span>
        <small title="${escHtml(sub)}">${escHtml(sub)}</small>
        <span class="rcx-check"><i class="fa fa-check"></i></span>
      </button>`;
  }

  /** Resolves with the server's answer, or null when nothing was changed. */
  function askWindow(from, bills) {
    return new Promise(resolve => {
      const el = document.createElement('div');
      el.className = 'modal-overlay mac-overlay';
      el.innerHTML = `
        <div class="mac-window rcx-window rtm-window" role="dialog" aria-modal="true" aria-labelledby="rtm-title" data-mac-glide>
          <div class="mac-titlebar">
            <div class="mac-title">
              <span class="mac-title-icon"><i class="fa fa-right-left"></i></span>
              <div style="min-width:0"><div class="mac-title-main" id="rtm-title">Move ${escHtml(from.name)}</div></div>
            </div>
            <div class="mac-win-btns" style="margin-left:auto">
              <button type="button" class="mac-close-btn mac-zoom-btn" data-mac-zoom title="Full screen"><i class="fa fa-expand"></i></button>
              <button type="button" class="mac-close-btn" data-close title="Close (Esc)"><i class="fa fa-xmark"></i></button>
            </div>
          </div>
          <div class="mac-scroll" data-list></div>
          <div class="rtm-note" data-note role="status"></div>
          <div class="po-aim-footer mac-footer">
            <button type="button" class="po-btn-ghost" data-close>Cancel</button>
            <button type="button" class="po-btn-primary" data-go></button>
          </div>
        </div>`;
      document.body.appendChild(el);

      const go   = el.querySelector('[data-go]');
      const note = el.querySelector('[data-note]');
      let picked = null, tables = [], sending = false, closed = false;

      const chosen = () => tables.find(t => t.id === picked) || null;

      function drawList() {
        tables = _rst.tables.filter(t => t.id !== from.id && t.status !== 'inactive')
          .map(t => ({ ...t, taken: !!bills[t.id] || window.RstBookings.status(t) === 'occupied' }))
          .sort((a, b) => String(a.name).localeCompare(String(b.name), undefined, { numeric: true }));
        const group = (title, list) => (list.length
          ? `<h3 class="rtm-head">${title}</h3><div class="rtm-grid" role="radiogroup" aria-label="${title}">${list.map(t => cardHtml(t, bills, picked)).join('')}</div>` : '');
        el.querySelector('[data-list]').innerHTML =
          group('Move to a free table', tables.filter(t => !t.taken)) + group('Share one bill with', tables.filter(t => t.taken));
      }

      function drawFooter(error = '') {
        const t = chosen();
        const booked = t && window.RstBookings.label(t);
        go.disabled    = !t;
        go.textContent = !t ? 'Move' : t.taken ? `Merge with ${t.name}` : `Move to ${t.name}`;
        note.classList.toggle('mac-alert-line', !!error);
        note.textContent = error || (!t ? ''
          : t.taken ? `${from.name} and ${t.name} pay one bill${bills[t.id] ? ` of ${money(bills[from.id].due + bills[t.id].due)}` : ''}. This cannot be undone.`
          : booked ? `${t.name} is reserved: ${booked}.` : '');
        note.style.display = note.textContent ? '' : 'none';
      }

      function pick(id) {
        picked = id;
        el.querySelectorAll('[data-table]').forEach(c => {
          const on = Number(c.dataset.table) === id;
          c.classList.toggle('is-picked', on);
          c.setAttribute('aria-checked', String(on));
        });
        drawFooter();
      }

      const onKey = e => { if (e.key === 'Escape') { e.stopPropagation(); close(null); } };
      function close(result) {
        if (closed || (sending && !result)) return;
        closed = true;
        document.removeEventListener('keydown', onKey, true);
        _rstPoWinHide(el);
        setTimeout(() => el.remove(), 220);
        resolve(result);
      }

      async function submit() {
        const t = chosen();
        if (sending || !t) return;
        sending = true;
        go.disabled  = true;
        go.innerHTML = `<i class="fa fa-spinner fa-spin"></i> ${t.taken ? 'Merging' : 'Moving'}`;
        const release = window.RstOpenOrders.hold();
        const res = await API.rstMoveTable(from.id, t.id, t.taken);
        release();
        if (res.status === 200 && !res.offline) { sending = false; close({ ...res.body.data, merged: t.taken }); return; }

        // Another till may have changed the tables: show them as they are now
        const fresh = isDown(res) ? {} : await readBills();
        sending = false;
        if (fresh.bills) {
          bills = fresh.bills;
          if (!bills[from.id]) { // nothing left to move
            close(null);
            window.RstOpenOrders.loadTable(from.id);
            return;
          }
          picked = null;
          drawList();
        }
        drawFooter(isDown(res) ? ONLINE : Object.values(res.body?.errors || {}).flat()[0] || res.body?.message || 'Could not move the table.');
      }

      el.addEventListener('click', e => {
        if (sending) return;
        const card = e.target.closest('[data-table]');
        if (card) pick(Number(card.dataset.table));
        else if (e.target.closest('[data-go]')) submit();
        else if (e.target.closest('[data-close]')) close(null);
      });
      el.addEventListener('dblclick', e => { if (e.target.closest('[data-table]')) submit(); });
      el.addEventListener('mousedown', e => { if (e.target === el) close(null); });
      document.addEventListener('keydown', onKey, true);

      drawList();
      drawFooter();
      _rstPoWinShow(el);
      setTimeout(() => el.querySelector('[data-table]:not([disabled])')?.focus(), 40);
    });
  }

  // ── Afterwards ───────────────────────────────────────────────────────────
  function finish(from, { from: left, to, orders, merged }) {
    const key  = String(from.id);
    const old  = _rstPosGetCart(key);
    const cart = _rstPosGetCart(to.id);
    const typed = Object.entries(old.cart).filter(([, i]) => i.status === 'new');
    typed.forEach(([k, i]) => {
      delete old.cart[k];
      cart.cart[cart.cart[k] ? `${k}_${Date.now()}` : k] = i;
    });
    // The same details as on the order that moved, unless the other table has its own
    ['custName', 'custPhone'].forEach(f => { cart[f] ||= old[f]; });
    const wasHere = _rstPosTabKey(_rstPos.activeTab) === key;
    _rstPosFinishBill(key);

    [[left.id, left.status], [to.id, to.status]].forEach(([id, status]) => {
      [..._rst.tables, ..._rstTbl.tables].filter(t => t.id === id).forEach(t => { t.status = status; });
    });
    if (wasHere) _rstPosSwitchTab(to.id); // reads the bill of that table
    else window.RstOpenOrders.loadTable(to.id);
    _rstPosRenderTabBar();
    toast(merged ? `${left.name} and ${to.name} are on one bill now` : `${left.name} moved to ${to.name}`, 'success');

    // Only the stations that still have something to bring
    const waiting = orders.filter(o => o.status !== 'served')
      .flatMap(o => o.items.filter(i => !['served', 'cancelled'].includes(i.status)));
    if (waiting.length) {
      const order = { ...orders[0], notes: '', order_number: orders.filter(o => o.status !== 'served').map(o => o.order_number).join(', ') };
      window.rstKitchenPrint?.(order, waiting, { moved: { from: left.name, to: to.name } })
        ?.catch(err => toast(`Kitchen ticket not printed: ${err?.message || err}`, 'error'));
    }
  }

  $('#rst-pos-move-btn')?.addEventListener('click', e => start(e.currentTarget));
})();
