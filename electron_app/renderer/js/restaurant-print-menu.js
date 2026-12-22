/* ══════════════════════════════════════════════════════════════════════════
   Restaurant POS print menus - macOS-style pop-up menus.

   - Print:       bill, order number slip and kitchen ticket of the open order.
                  Opened from the ribbon or the printer icon in the order panel.
   - Setup:       service charge and tax, receipt design, kitchen printers.

   The printing itself lives in app.js (_rstPosPreviewBill, _rstPosReprintSlip,
   _rstPosReprintTickets). All names here start with rstpm / _rstpm to avoid
   clashes in the shared renderer scope.
   ══════════════════════════════════════════════════════════════════════════ */
(function () {
  'use strict';

  const PRINT_TRIGGERS = ['rb-rst-pos-print', 'rst-pos-print-btn'];
  const NOTHING_SENT   = 'Send the order to the kitchen first, then you can print';

  const MENUS = {
    print: {
      label: 'Print',
      items: [
        { icon: 'fa-file-invoice', name: 'Bill for customer',    sub: 'Check or print before payment',       run: () => _rstPosPreviewBill() },
        { icon: 'fa-hashtag',      name: 'Order number slip',    sub: 'Customer uses it to collect the food', run: () => _rstPosReprintSlip() },
        { sep: true },
        { icon: 'fa-fire-burner',  name: 'Kitchen ticket again', sub: 'If the kitchen printer jammed',       run: () => _rstPosReprintTickets() },
      ],
    },
    setup: {
      label: 'Print Setup',
      items: [
        { icon: 'fa-percent',   name: 'Service charge and tax', sub: 'Also the slip and preview options', run: () => window.openRestaurantSettings?.() },
        { icon: 'fa-pen-ruler', name: 'Receipt design',         sub: 'Logo, text and paper size',         run: () => showReceiptEditor() },
        { icon: 'fa-receipt',   name: 'Receipt printer',        sub: 'Printer, paper width and preview',  run: () => window.openReceiptPrinterWindow?.() },
        { sep: true },
        { icon: 'fa-print',     name: 'Kitchen printers',       sub: 'Choose a printer for each station', run: () => window.openKitchenPrinters?.() },
      ],
    },
  };

  let _rstpmOpen = null; // { el, trigger, kind }

  function _rstpmSentCount() {
    return Object.values(_rstPosGetCart().cart).filter(i => i.status === 'ordered' && i.orderId).length;
  }

  // Printing needs an order the kitchen already has. Called on every cart render.
  function rstPrintMenuSync() {
    const canPrint = _rstpmSentCount() > 0;
    PRINT_TRIGGERS.forEach(id => {
      const btn = document.getElementById(id);
      if (!btn) return;
      btn.disabled = !canPrint;
      btn.title = canPrint ? 'Print the bill, order slip or kitchen ticket' : NOTHING_SENT;
    });
    if (!canPrint && _rstpmOpen?.kind === 'print') _rstpmClose();
  }

  function _rstpmClose(refocus) {
    const open = _rstpmOpen;
    if (!open) return;
    _rstpmOpen = null;
    open.trigger.classList.remove('rstpm-on');
    open.trigger.setAttribute('aria-expanded', 'false');
    document.removeEventListener('pointerdown', _rstpmOutside, true);
    document.removeEventListener('keydown', _rstpmKeys, true);
    window.removeEventListener('resize', _rstpmDismiss);
    window.removeEventListener('blur', _rstpmDismiss);
    open.el.classList.remove('is-in');
    setTimeout(() => open.el.remove(), 140);
    if (refocus) open.trigger.focus({ preventScroll: true });
  }

  function _rstpmDismiss() { _rstpmClose(); }

  function _rstpmOutside(e) {
    // The trigger's own click closes it, so it does not close and open again
    if (_rstpmOpen.el.contains(e.target) || _rstpmOpen.trigger.contains(e.target)) return;
    _rstpmClose();
  }

  function _rstpmKeys(e) {
    const rows = [..._rstpmOpen.el.querySelectorAll('.rstpm-item')];
    const at   = rows.indexOf(document.activeElement);
    const to   = { ArrowDown: at + 1, ArrowUp: at < 0 ? rows.length - 1 : at - 1, Home: 0, End: rows.length - 1 }[e.key];
    if (to !== undefined) rows[(to + rows.length) % rows.length].focus();
    else if (e.key === 'Escape') _rstpmClose(true);
    else if (e.key === 'Tab') { _rstpmClose(true); return; }
    else return;
    e.preventDefault();
    e.stopPropagation();
  }

  // Runs a menu item with a spinner on the button the menu came from.
  async function _rstpmRun(item, trigger) {
    const icon = trigger.querySelector('i');
    const was  = icon.className;
    const spin = setTimeout(() => { icon.className = 'fa fa-spinner fa-spin'; }, 150);
    trigger.classList.add('rstpm-busy');
    try { await item.run(); }
    finally {
      clearTimeout(spin);
      icon.className = was;
      trigger.classList.remove('rstpm-busy');
    }
  }

  function _rstpmShow(kind, trigger, byKeyboard) {
    const same = _rstpmOpen?.trigger === trigger;
    _rstpmClose();
    if (same) return;

    const menu = MENUS[kind];
    const el = document.createElement('div');
    el.className = 'rstpm-menu';
    el.setAttribute('role', 'menu');
    el.setAttribute('aria-label', menu.label);

    const head = document.createElement('div');
    head.className = 'rstpm-head';
    if (kind === 'print') {
      const n = _rstpmSentCount();
      const name = document.getElementById('rst-pos-hdr-name')?.textContent.trim() || 'Open order';
      head.textContent = `${name} - ${n} item${n === 1 ? '' : 's'} sent`;
    } else {
      head.textContent = menu.label;
    }
    el.appendChild(head);

    menu.items.forEach(item => {
      if (item.sep) {
        const sep = document.createElement('div');
        sep.className = 'rstpm-sep';
        sep.setAttribute('role', 'separator');
        el.appendChild(sep);
        return;
      }
      const row = document.createElement('button');
      row.type = 'button';
      row.className = 'rstpm-item';
      row.setAttribute('role', 'menuitem');
      row.innerHTML = `<span class="rstpm-icon"><i class="fa ${item.icon}"></i></span>
        <span class="rstpm-text"><b>${item.name}</b><small>${item.sub}</small></span>`;
      // One highlight, like macOS: the mouse and the arrow keys move the same one
      row.addEventListener('mousemove', () => { if (document.activeElement !== row) row.focus({ preventScroll: true }); });
      row.addEventListener('mouseleave', () => row.blur());
      row.addEventListener('click', () => { _rstpmClose(); _rstpmRun(item, trigger); });
      el.appendChild(row);
    });
    document.body.appendChild(el);

    // Under the button (under the whole ribbon for ribbon buttons, so the group
    // names stay readable), kept inside the window. Grows out of the button.
    const r      = trigger.getBoundingClientRect();
    const bottom = trigger.closest('#ribbon')?.getBoundingClientRect().bottom ?? r.bottom;
    const left = Math.max(8, Math.min(r.left, window.innerWidth - el.offsetWidth - 8));
    el.style.left = `${left}px`;
    el.style.top  = `${Math.max(8, Math.min(bottom + 6, window.innerHeight - el.offsetHeight - 8))}px`;
    el.style.transformOrigin = `${r.left + r.width / 2 - left}px 0`;

    _rstpmOpen = { el, trigger, kind };
    trigger.classList.add('rstpm-on');
    trigger.setAttribute('aria-expanded', 'true');
    document.addEventListener('pointerdown', _rstpmOutside, true);
    document.addEventListener('keydown', _rstpmKeys, true);
    window.addEventListener('resize', _rstpmDismiss);
    window.addEventListener('blur', _rstpmDismiss);

    void el.offsetWidth;
    el.classList.add('is-in');
    if (byKeyboard) el.querySelector('.rstpm-item').focus({ preventScroll: true });
  }

  // Delegated, so the buttons survive ribbon rebuilds. detail 0 = pressed with the keyboard.
  document.addEventListener('click', e => {
    const btn = e.target.closest('#rb-rst-pos-print, #rst-pos-print-btn, #rb-rst-pos-print-setup');
    if (!btn || btn.disabled || btn.classList.contains('rstpm-busy')) return;
    _rstpmShow(btn.id === 'rb-rst-pos-print-setup' ? 'setup' : 'print', btn, e.detail === 0);
  });

  window.rstPrintMenuSync = rstPrintMenuSync;
})();
