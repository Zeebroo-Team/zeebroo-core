'use strict';

// ── Touch POS tile layout ──────────────────────────────────────────────────
// With POS Layout = Touch (body.touch-layout, css/touch.css) the till turns into
// a tile screen: cart, customer card and totals on the left; category tiles,
// product tiles, action tiles and a Pay bar on the right.
//
// Every tile runs an action the till already has (the same functions the
// ribbon and cart buttons call), so there is nothing new on the server side.
// A tile's data-src names the button it stands in for: when permissions hide
// that button (applyFeatureVisibility sets display:none on it or its ribbon
// group), the tile is hidden too. Several selectors can be joined with "|".
//
// app.js calls window.tposRefresh() after anything the tiles show changes:
// the cart, the customer, held sales, quotation mode, permissions, layout.

(() => {
  const isTouch = () => document.body.classList.contains('touch-layout');

  // ── Actions ──
  const ACTIONS = {
    'customer':     () => openCustomerModal(),
    'add-customer': () => { openCustomerModal(); _showCustomerCreateForm(''); },
    'held':         () => openParkedSalesModal(),
    'return':       () => openRefundModal(),
    'recent':       () => { activateTab('sales'); $('#rb-sal-pos')?.click(); },
    'eod':          () => _eodOpen(),
    'gift-card':    () => openGiftCardCheckModal(),
    'coupon':       () => openCouponCheckModal(),
    'scan':         () => $('#rb-barcode')?.click(),
    'quote':        () => setPosQuoteMode(!state.posQuoteMode),
    'new-sale':     () => $('#rb-new-session')?.click(),
    'hold':         () => parkCurrentSale(),
    'discount':     () => withCartLine(openDiscountModal),
    'note':         () => withCartLine(openNoteModal),
    'last-receipt': () => showLastReceipt(),
    'invoice':      () => $('#pos-to-invoice')?.click(),
    'quotation':    () => $('#pos-to-quote')?.click(),
    'sales-order':  () => $('#pos-to-sales-order')?.click(),
    'refresh':      () => $('#rb-pos-refresh')?.click(),
    'add-product':  () => $('#rb-add-product')?.click(),
    'customers':    () => openCustomersModal(),
    'lock':         () => $('#rb-lock-register')?.click(),
    'clear':        () => clearSale(),
    'pay':          () => openCheckout(),
    'cust-profile': () => { const c = activeTab()?._customer; if (c) openCustomersModal(c.id); },
    'cust-purchases': () => { cust.showPurchases = !cust.showPurchases; renderCustomerCard(); },
    'cust-remove':  () => removeCustomer(),
  };

  // Discount and Note work on the selected cart line. Nothing selected yet:
  // take the line added last (the dialog title names the item).
  function withCartLine(open) {
    const tab = activeTab();
    if (!tab || !tab.cart.length) { toast('Add an item to the cart first', 'info'); return; }
    if (_ciSelKey === null || !tab.cart.some(i => i._key === _ciSelKey)) _ciSelect(tab.cart.length - 1);
    open();
  }

  function showLastReceipt() {
    if (!state._lastPosSale) { toast('No sale has been completed on this till yet', 'info'); return; }
    showReceiptModal(state._lastPosSale);
  }

  // The Clear sale tile is a large target, so it asks first when the cart has items.
  function clearSale() {
    const tab = activeTab();
    const count = tab ? tab.cart.reduce((s, i) => s + (Number(i.qty) || 0), 0) : 0;
    if (!count) { toast('Cart is already empty', 'info'); return; }
    if (!confirm(`Clear this sale? ${+count.toFixed(2)} item(s) will be removed from the cart.`)) return;
    clearCart();
  }

  function removeCustomer() {
    const tab = activeTab();
    if (!tab) return;
    tab._customer = null;
    renderCartCustomer();
    _applyCustomerPricing();
  }

  $('#pos-body')?.addEventListener('click', (e) => {
    const el = e.target.closest('[data-tpos]');
    if (!el || el.disabled) return;
    const run = ACTIONS[el.dataset.tpos];
    if (run) run();
  });

  // ── Permission mirroring ──
  function sourceHidden(sel) {
    const el = $(sel);
    if (!el) return false;
    if (el.style.display === 'none') return true;
    const group = el.closest('.ribbon-group');
    return !!(group && group.style.display === 'none');
  }

  function syncTiles() {
    $$('#pos-body [data-src]').forEach(tile => {
      const hidden = tile.dataset.src.split('|').some(sel => sourceHidden(sel.trim()));
      tile.style.display = hidden ? 'none' : '';
    });
  }

  // ── Customer card ──
  // Visits and credit come from GET /customers/{id} (sales_count, credit_*,
  // recent_sales), fetched once per assigned customer and only in Touch layout.
  let cust = { id: null, status: 'idle', data: null, showPurchases: false };

  async function loadCustomer(id) {
    cust = { id, status: 'loading', data: null, showPurchases: false };
    let res = null;
    try { res = await API.customer(id); } catch { res = null; }
    if (cust.id !== id) return;
    cust.status = res && res.status === 200 ? 'ok' : 'error';
    cust.data = res?.body?.data || null;
    renderCustomerCard();
  }

  const money = v => (v === null || v === undefined || v === '') ? '-' : (Number(v) || 0).toFixed(2);

  function initials(name) {
    const parts = String(name || '').trim().split(/\s+/).filter(Boolean);
    if (!parts.length) return '?';
    return ((parts[0][0] || '') + (parts.length > 1 ? parts[parts.length - 1][0] : '')).toUpperCase();
  }

  function renderCustomerCard() {
    const card  = $('#tpos-cust-card');
    const field = $('#tpos-cust-field');
    if (!card) return;
    const c = activeTab()?._customer || null;

    if (field) {
      field.classList.toggle('has-value', !!c);
      const text = $('#tpos-cust-field-text');
      if (text) text.textContent = c ? c.name : 'Customer';
    }

    if (!c) {
      if (cust.id !== null) cust = { id: null, status: 'idle', data: null, showPurchases: false };
      card.className = 'tpos-cust is-empty';
      card.innerHTML = `
        <div class="tpos-cust-top">
          <div class="tpos-cust-avatar"><i class="fa fa-user"></i></div>
          <div class="tpos-cust-id">
            <div class="tpos-cust-name">Walk-in customer</div>
            <div class="tpos-cust-sub">No customer on this sale</div>
          </div>
        </div>`;
      return;
    }

    if (cust.id !== c.id && isTouch()) loadCustomer(c.id);
    const mine = cust.id === c.id ? cust : null;
    const d = mine?.status === 'ok' ? mine.data : null;
    const loading = !mine || mine.status === 'loading';
    const stat = (v) => loading ? '<i class="fa fa-spinner fa-spin"></i>' : v;

    const sub = [
      c.phone ? escHtml(c.phone) : '',
      c.customer_type === 'wholesale' ? '<span class="tpos-cust-tag">Wholesale</span>' : '',
      d?.category_name ? escHtml(d.category_name) : '',
    ].filter(Boolean).join(' · ') || 'Customer';

    let purchases = '';
    if (mine?.showPurchases) {
      const sales = d?.recent_sales || [];
      purchases = `<div class="tpos-cust-purchases">${
        loading ? '<div class="tpos-cust-pempty"><i class="fa fa-spinner fa-spin"></i></div>'
        : mine.status === 'error' ? '<div class="tpos-cust-pempty">Could not load purchases</div>'
        : !sales.length ? '<div class="tpos-cust-pempty">No purchases yet</div>'
        : sales.map(s => `
          <div class="tpos-cust-prow">
            <span class="tpos-cust-pno">${escHtml(s.sale_number || `#${s.id}`)}</span>
            <span class="tpos-cust-pdate">${escHtml(String(s.sold_at || '').slice(0, 10))}</span>
            <span class="tpos-cust-ptotal">${money(s.total)}</span>
          </div>`).join('')
      }</div>`;
    }

    card.className = 'tpos-cust';
    card.innerHTML = `
      <div class="tpos-cust-top">
        <div class="tpos-cust-avatar">${escHtml(initials(c.name))}</div>
        <div class="tpos-cust-id">
          <div class="tpos-cust-name">${escHtml(c.name)}</div>
          <div class="tpos-cust-sub">${sub}</div>
        </div>
        <button type="button" class="tpos-cust-x" data-tpos="cust-remove" title="Remove customer from this sale"><i class="fa fa-xmark"></i></button>
      </div>
      <div class="tpos-cust-stats">
        <div><span>Visits</span><strong>${stat(d ? (d.sales_count ?? 0) : '-')}</strong></div>
        <div><span>Credit due</span><strong>${stat(money(d?.credit_outstanding))}</strong></div>
        <div><span>Credit left</span><strong>${stat(d && d.credit_limit === null ? 'No limit' : money(d?.credit_available))}</strong></div>
      </div>
      <div class="tpos-cust-btns">
        <button type="button" class="tpos-cust-btn tpos-cust-btn--card" data-tpos="cust-profile" title="Customer profile"><i class="fa fa-id-card"></i></button>
        <button type="button" class="tpos-cust-btn tpos-cust-btn--purch${mine?.showPurchases ? ' is-on' : ''}" data-tpos="cust-purchases">Purchases</button>
      </div>
      ${purchases}`;
  }

  // ── Pay bar, badges, quote mode ──
  function renderPayBar() {
    const tab  = activeTab();
    const cart = tab ? tab.cart : [];
    const total = cart.reduce((s, i) => s + (Number(i.price) || 0) * (Number(i.qty) || 0), 0);
    const pay = $('#tpos-pay');
    if (pay) pay.classList.toggle('is-empty', !cart.length);
    const amt = $('#tpos-pay-total');
    if (amt) amt.textContent = formatMoney(total);
    const label = $('#tpos-pay-label');
    if (label) label.textContent = state.posQuoteMode ? 'SAVE QUOTE' : 'PAY';

    const quote = $('#tpos-quote-tile');
    if (quote) {
      quote.classList.toggle('is-on', !!state.posQuoteMode);
      quote.querySelector('span').textContent = state.posQuoteMode ? 'Quote mode: on' : 'Quote mode';
    }

    const held = $('#tpos-held-badge');
    if (held) {
      const n = state.parkedSales?.length || 0;
      held.textContent = n;
      held.style.display = n ? '' : 'none';
    }
  }

  window.tposRefresh = function tposRefresh() {
    syncTiles();
    renderPayBar();
    renderCustomerCard();
  };

  window.tposRefresh();
})();
