/* ══════════════════════════════════════════════════════════════════════════
   Restaurant - the waiter of an order (POS panel and New Order window).

   A new order starts with the person signed in; another name can be picked.
   On a table whose dishes are already sent, picking a name hands the whole
   bill over. The names come with the menu (orders/bootstrap: waiters).
   ══════════════════════════════════════════════════════════════════════════ */
(function () {
  'use strict';

  const OPTS = { search: true, searchText: 'Search staff…', emptyText: 'No staff found', placeholder: 'Waiter' };
  const me   = () => (state._userName || '').trim();
  let saving = false;

  /** picked '' = the person signed in; unknown: an order that was sent without a name. */
  function fill(sel, picked, unknown = false) {
    if (!sel) return;
    const value = picked || (unknown ? '' : me());
    const names = new Map();
    [value, me(), ..._rst.waiters].forEach(n => { if (n && !names.has(n.toLowerCase())) names.set(n.toLowerCase(), n); });
    const list = [...names.values()].sort((a, b) => a.localeCompare(b));
    // Redrawn often: leave it alone when nothing changed, so an open list stays
    const key = JSON.stringify([value, list]);
    if (sel._rwt !== key || sel.value !== value) {
      sel._rwt = key;
      sel.innerHTML = (value ? '' : '<option value="">Not recorded</option>') + list.map(n => `<option value="${escHtml(n)}">${escHtml(n)}</option>`).join('');
      sel.value = value;
    }
    window.SearchSelect?.enhance(sel, OPTS);
  }

  const sentLines = c => Object.values(c.cart).filter(i => i.status === 'ordered' && i.orderId);

  function fillPos() {
    const c = _rstPosGetCart();
    fill($('#rst-pos-waiter'), c.waiter, sentLines(c).length > 0);
  }

  /** Another name was picked: orders already sent on this bill get it too. */
  async function changed() {
    const sel = $('#rst-pos-waiter');
    const c   = _rstPosGetCart();
    if (saving) { fillPos(); return; }
    const before = c.waiter;
    const name   = sel.value;
    if (!name || name === before) return;
    c.waiter = name;

    const ids = [...new Set(sentLines(c).map(i => i.orderId))].filter(id => !c.closed[id]);
    if (!ids.length) return;
    saving = true;
    const release = window.RstOpenOrders.hold();
    try {
      for (const id of ids) {
        const res = await API.rstOrderWaiter(id, name);
        if (res.status !== 200) {
          c.waiter = before;
          fillPos();
          toast(res.body?.message || 'Could not change the waiter', 'error');
          return;
        }
      }
      c.saved.waiter = name;
      [...c.orders, ...Object.values(_rstPos.activeOrders)].forEach(o => { if (o && ids.includes(o.id)) o.waiter_name = name; });
    } finally {
      saving = false;
      release();
    }
  }

  $('#rst-pos-waiter')?.addEventListener('change', changed);

  window.RstWaiter = { me, fill, fillPos };
})();
