'use strict';

// Restaurant kitchen tickets.
//
// Stations (Kitchen, Bar, Dessert...) are business settings on the server, each
// with the menu categories it makes. Which printer a station prints to is a
// per-computer choice kept by the main process (electronAPI.getKitchenPrinters).
//
//   window.rstKitchenPrint(order, items, { reprint, added, cancelled })
//       Splits the items by station and prints one ticket per station, one
//       after another. A computer with no kitchen printer chosen prints nothing.
//   window.openKitchenPrinters()
//       The settings sheet: stations, their categories, and this computer's printers.
(() => {
  const ID = 'rst-kitchen-printers-modal';
  const DEFAULT_STATIONS = [{ id: 'kitchen', name: 'Kitchen', category_ids: [] }];

  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const newId = () => 's' + Date.now().toString(36) + Math.random().toString(36).slice(2, 8);
  const hasPrinting = () => !!window.electronAPI?.printKitchenTicket;

  // ── Which station makes which item ─────────────────────────────────────────
  async function ensureMenu() {
    if (typeof _rst === 'undefined') return;
    if (_rst.bootstrapLoaded && _rst.stations) return;
    const res = await API.rstBootstrap();
    if (res.status !== 200) return;
    const d = res.body?.data || {};
    _rst.menuCats = d.categories || _rst.menuCats || [];
    _rstTakeMenus(d);
    _rst.tables   = d.tables || _rst.tables || [];
    _rst.charges  = d.charges || _rst.charges || null;
    _rst.stations = d.stations || null;
    _rst.receipt  = d.receipt  || _rst.receipt || null;
    if (d.currency) _rst.currency = d.currency;
    _rst.bootstrapLoaded = true;
  }

  function stationIndex() {
    const stations = (typeof _rst !== 'undefined' && _rst.stations?.length) ? _rst.stations : DEFAULT_STATIONS;
    const byCat = {};
    stations.forEach(s => (s.category_ids || []).forEach(c => { if (!byCat[c]) byCat[c] = s; }));
    const byItem = {};
    ((typeof _rst !== 'undefined' && _rst.menuCats) || []).forEach(c => {
      const s = byCat[c.id];
      if (s) (c.items || []).forEach(i => { if (!byItem[i.id]) byItem[i.id] = s; });
    });
    // Items in no assigned category (and custom lines) go to the first station.
    return { stations, first: stations[0], byItem };
  }

  function orderTitle(order) {
    if (order.order_type === 'delivery') {
      const app = window.RstDelivery?.appOf([order]);
      return app ? `${app.toUpperCase()}${order.delivery_ref ? ` ${order.delivery_ref}` : ''}` : 'DELIVERY';
    }
    if (order.order_type === 'takeaway') return 'TAKEAWAY';
    if (order.order_type === 'room_service') return `ROOM SERVICE - ${window.RstRoomService.nameOf(order.room_name || '')}`;
    return order.table?.name ? `Table: ${order.table.name}` : 'Dine in';
  }

  function nowTime() {
    return new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
  }

  // ── Print ──────────────────────────────────────────────────────────────────
  /**
   * order: { order_number, order_type, table: {name}, customer_name, notes }
   * items: [{ menu_item_id, name, quantity, options_label, notes, status }]
   */
  /** Bill Settings: kitchen tickets print straight away (default) or show a preview first. */
  const wantsPreview = () => (typeof _rst !== 'undefined' && _rst.receipt?.kitchen_print) === 'preview';

  /** One ticket per station that has items: [{ station, printer, ticket }], in station order. */
  function ticketJobs(order, items, printers, { reprint, added, cancelled, moved }) {
    const { stations, first, byItem } = stationIndex();
    const groups = new Map();
    // A combo is printed as its dishes, each on its own station's ticket
    const flat = (items || []).flatMap(it => {
      const parts = it?.combo_items || it?.comboItems;
      if (!parts?.length) return [it];
      return parts.map(p => ({ ...p, quantity: p.quantity ?? it.quantity ?? it.qty ?? 1, status: it.status, notes: [it.name, p.notes || it.notes].filter(Boolean).join(' - ') }));
    });
    for (const it of flat) {
      if (!it || it.status === 'cancelled') continue;
      if (it.product_id || it.productId || it.no_kitchen) continue; // an Inventory product or ready-made dish: nothing to make
      const st = (it.menu_item_id && byItem[it.menu_item_id]) || first;
      if (!groups.has(st.id)) groups.set(st.id, []);
      groups.get(st.id).push({
        qty:     it.quantity ?? it.qty ?? 1,
        name:    it.name,
        options: it.options_label || it.optionsLabel || '',
        notes:   it.notes || '',
      });
    }
    const time = nowTime();
    return stations.filter(st => groups.has(st.id)).map(st => ({
      station: st,
      printer: printers[st.id]?.name ? printers[st.id] : null,
      ticket: {
        station:     st.name,
        title:       moved ? `${moved.from} is now ${moved.to}` : orderTitle(order),
        orderNumber: order.order_number || '',
        time,
        customer:    order.customer_name || '',
        note:        order.notes || '',
        reprint, added, cancelled,
        moved:       !!moved,
        // The kitchen has these dishes on an earlier ticket: listing them again could get them made twice
        items:       moved ? [] : groups.get(st.id),
      },
    }));
  }

  /** The ticket as a receipt-sized page (inline styles, so it prints the same as it previews). */
  function ticketHtml(t, paper = 80) {
    const fmtQty = q => { const n = parseFloat(q) || 0; return n % 1 === 0 ? String(Math.round(n)) : n.toFixed(2); };
    const rule = '<hr style="border:none;border-top:1px dashed #000;margin:5px 0">';
    const whole = t.cancelled === 'order';
    const flag = t.reprint ? '** REPRINT **' : (t.added ? '** ADDED ITEMS **' : '');
    return `<div class="rcpt-paper" data-lang="en" data-paper="${paper === 58 ? '58' : '80'}" style="font-family:'Courier New',monospace;color:#000">
      <div style="text-align:center;font-weight:800;font-size:15pt;letter-spacing:.04em">${esc(String(t.station || 'Kitchen').toUpperCase())}</div>
      ${t.cancelled ? `<div style="text-align:center;font-weight:800;font-size:${whole ? 13 : 15}pt;border:2px solid #000;margin:3px 0">${whole ? 'ORDER CANCELLED' : 'CANCELLED'}</div><div style="text-align:center;font-size:8.5pt;font-weight:700">${whole ? 'Do not make or serve' : 'Do not make these'}</div>` : ''}
      ${t.moved ? '<div style="text-align:center;font-weight:800;font-size:13pt;border:2px solid #000;margin:3px 0">TABLE CHANGED</div>' : ''}
      ${flag ? `<div style="text-align:center;font-size:8.5pt;font-weight:700">${flag}</div>` : ''}
      <hr style="border:none;border-top:2px solid #000;margin:5px 0">
      <div style="font-weight:800;font-size:12pt">${esc(t.title)}</div>
      <div style="display:flex;justify-content:space-between;gap:6px;font-size:9pt"><span>Order: ${esc(t.orderNumber)}</span><span>${esc(t.time)}</span></div>
      ${t.customer ? `<div style="font-size:9pt">Customer: ${esc(t.customer)}</div>` : ''}
      ${t.moved ? '' : rule}
      ${t.items.map(i => `
        <div style="font-weight:800;font-size:11pt;margin-top:3px">${fmtQty(i.qty)} x ${esc(i.name)}</div>
        ${i.options ? `<div style="font-size:9pt;padding-left:14px">+ ${esc(i.options)}</div>` : ''}
        ${i.notes ? `<div style="font-size:9pt;font-weight:700;padding-left:14px">* ${esc(i.notes)}</div>` : ''}`).join('')}
      ${t.note ? `${rule}<div style="font-size:9pt">Note: ${esc(t.note)}</div>` : ''}
      ${rule}
    </div>`;
  }

  /**
   * Print the tickets, one after another (the print helper names its temp files by time).
   * askNoPrinter: a station with no kitchen printer opens the print dialog (from the
   * preview); otherwise it is skipped with a warning.
   * Returns true when nothing failed.
   */
  async function sendJobs(jobs, { reprint = false, askNoPrinter = false } = {}) {
    const missing = [], failed = [];
    let printed = 0, cancelled = 0;
    for (const j of jobs) {
      let res;
      if (j.pick !== undefined && j.pick !== j.printer?.name) {
        // Picked in the preview: another printer than the station's kitchen printer,
        // or '' for the print dialog. A PDF / XPS "printer" keeps its save dialog.
        const virtual = /pdf|xps|onenote|fax/i.test(j.pick);
        res = await window.electronAPI.printReceiptThermal({
          html: ticketHtml(j.ticket, j.printer?.paperWidth), name: j.pick, silent: !!j.pick && !virtual,
          paperWidth: j.printer?.paperWidth === 58 ? 58 : 80,
          margins: typeof _rcptMargins === 'function' ? _rcptMargins() : {},
        });
        if (res?.cancelled) { cancelled++; continue; }
      } else if (j.printer) {
        res = await window.electronAPI.printKitchenTicket({ name: j.printer.name, paperWidth: j.printer.paperWidth, ticket: j.ticket });
      } else if (askNoPrinter) {
        res = await window.electronAPI.printReceiptThermal({
          html: ticketHtml(j.ticket), name: '', silent: false, paperWidth: 80,
          margins: typeof _rcptMargins === 'function' ? _rcptMargins() : {},
        });
        if (res?.cancelled) { cancelled++; continue; }
      } else {
        missing.push(j.station.name);
        continue;
      }
      if (res?.success) printed++;
      else failed.push(`${j.station.name}: ${res?.error || 'printer did not respond'}`);
    }

    if (failed.length) toast(`Kitchen ticket not printed - ${failed.join('; ')}`, 'error');
    if (missing.length) toast(`No ticket for ${missing.join(', ')} - no printer chosen on this computer.`, 'warning');
    if ((reprint || askNoPrinter) && printed && !failed.length) {
      toast(printed > 1 ? `${printed} tickets printed` : 'Ticket printed', 'success');
    }
    // Every print dialog cancelled: nothing printed, so the preview stays open
    if (cancelled && !printed && !failed.length) return false;
    return !failed.length;
  }

  // ── Preview ────────────────────────────────────────────────────────────────
  const PREVIEW_ID = 'rst-kitchen-preview';

  /** The tickets in the receipt preview window. Resolves once it is closed. */
  function showPreview(jobs, { reprint = false } = {}) {
    let el = document.getElementById(PREVIEW_ID);
    if (!el) {
      el = document.createElement('div');
      el.id = PREVIEW_ID;
      el.className = 'modal-overlay';
      document.body.appendChild(el);
    }
    const t0 = jobs[0].ticket;
    el.innerHTML = `<div class="rcpt-shell">
      <div class="rcpt-toolbar">
        <span class="rcpt-toolbar-title"><i class="fa fa-utensils"></i> Kitchen ${jobs.length > 1 ? 'tickets' : 'ticket'} · ${esc(t0.orderNumber)}</span>
        <div class="rcpt-toolbar-actions">
          <button class="rcpt-btn-print" data-print><i class="fa fa-print"></i> Print</button>
          <button class="rcpt-btn-close" data-close><i class="fa fa-xmark"></i> Close</button>
        </div>
      </div>
      <div class="rcpt-preview-wrap rkp-preview-wrap">
        ${jobs.map((j, idx) => `
          <label class="rkp-preview-label">
            <span><i class="fa fa-print"></i> ${esc(j.station.name)}</span>
            <select data-job-printer="${idx}"><option value="">Loading printers...</option></select>
          </label>
          ${ticketHtml(j.ticket, j.printer?.paperWidth)}`).join('')}
      </div>
    </div>`;

    return new Promise(resolve => {
      const close = () => {
        el.style.display = 'none';
        el.onmousedown = null;
        resolve();
      };
      el.onmousedown = e => { if (e.target === el) close(); };
      el.querySelector('[data-close]').addEventListener('click', close);
      // Each station starts on its kitchen printer (Kitchen Printers), else the Windows default.
      const sels  = [...el.querySelectorAll('[data-job-printer]')];
      window.SearchSelect?.enhanceAll(el);
      const ready = Promise.all(sels.map(s => {
        const j = jobs[+s.dataset.jobPrinter];
        return window.rstFillPrinterSelect
          ? window.rstFillPrinterSelect(s, j.printer?.name || '')
          : Promise.resolve();
      }));
      const btn = el.querySelector('[data-print]');
      btn.addEventListener('click', async () => {
        if (btn.disabled) return;
        btn.disabled = true;
        btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Printing';
        await ready;
        const picked = jobs.map((j, idx) => {
          const s = sels[idx];
          return s && window.rstFillPrinterSelect ? { ...j, pick: s.value } : j;
        });
        const ok = await sendJobs(picked, { reprint, askNoPrinter: true });
        btn.disabled = false;
        btn.innerHTML = '<i class="fa fa-print"></i> Print';
        if (ok) close();
      });
      el.style.display = 'flex';
    });
  }

  // ── Print ──────────────────────────────────────────────────────────────────
  /**
   * order: { order_number, order_type, table: {name}, customer_name, notes }
   * items: [{ menu_item_id, name, quantity, options_label, notes, status }]
   * cancelled: true = these dishes were taken off, 'order' = the whole order was cancelled.
   * moved: { from, to } = these dishes go to another table now (the ticket does not list them).
   * With the preview on, resolves once the preview is closed.
   */
  async function printTickets(order, items, { reprint = false, added = false, cancelled = false, moved = null } = {}) {
    if (!hasPrinting()) {
      if (reprint) toast('Kitchen tickets print from the desktop app only.', 'warning');
      return;
    }
    await ensureMenu();
    const preview  = wantsPreview();
    const printers = (await window.electronAPI.getKitchenPrinters()) || {};
    if (!preview && !Object.keys(printers).length) {
      // Kitchen printing is off on this computer: nothing to say on a normal send.
      if (reprint) toast('No kitchen printer is set up on this computer. Choose one in Kitchen Printers.', 'warning');
      return;
    }

    const jobs = ticketJobs(order, items, printers, { reprint, added, cancelled, moved });
    if (!jobs.length) return;
    if (preview) return showPreview(jobs, { reprint });
    await sendJobs(jobs, { reprint });
  }

  // ── Settings sheet ─────────────────────────────────────────────────────────
  let opening = false;
  const sheet = { stations: [], printers: {}, cats: [], devices: [] };

  function close() {
    const el = document.getElementById(ID);
    if (!el || el.style.display === 'none') return;
    el.classList.remove('mac-in');
    el.classList.add('mac-out');
    setTimeout(() => {
      if (!el.classList.contains('mac-out')) return;
      el.classList.remove('mac-out');
      el.style.display = 'none';
    }, 190);
  }

  function stationHtml(s, idx) {
    const p = sheet.printers[s.id] || {};
    const owner = {};
    sheet.stations.forEach(o => (o.category_ids || []).forEach(c => { if (!owner[c]) owner[c] = o.id; }));
    const devices = sheet.devices.some(d => d.name === p.name) || !p.name
      ? sheet.devices
      : sheet.devices.concat([{ name: p.name, displayName: `${p.name} (not found)` }]);

    return `
      <div class="rss-group rkp-station" data-sidx="${idx}">
        <div class="rss-row">
          <input type="text" class="rkp-name" data-sidx="${idx}" value="${esc(s.name)}" placeholder="Station name, e.g. Bar" maxlength="40">
          ${sheet.stations.length > 1
            ? `<button type="button" class="rkp-icon-btn" data-rkp-remove="${idx}" title="Remove station"><i class="fa fa-trash"></i></button>`
            : ''}
        </div>
        <div class="rss-row">
          <span class="rss-row-lbl"><i class="fa fa-print"></i> Printer</span>
          <span class="rkp-printer">
            <select data-rkp-printer="${idx}">
              <option value="">Not printed on this computer</option>
              ${devices.map(d => `<option value="${esc(d.name)}"${d.name === p.name ? ' selected' : ''}>${esc(d.displayName || d.name)}</option>`).join('')}
            </select>
            <select data-rkp-paper="${idx}" title="Paper width">
              <option value="80"${p.paperWidth !== 58 ? ' selected' : ''}>80 mm</option>
              <option value="58"${p.paperWidth === 58 ? ' selected' : ''}>58 mm</option>
            </select>
            <button type="button" class="rkp-test" data-rkp-test="${idx}"${p.name ? '' : ' disabled'}>Test</button>
          </span>
        </div>
        <div class="rss-row rkp-cats-row">
          <span class="rss-row-lbl"><i class="fa fa-tags"></i> Makes</span>
          <span class="rkp-cats">
            ${sheet.cats.length
              ? sheet.cats.map(c => {
                  const on    = owner[c.id] === s.id;
                  const other = owner[c.id] && !on;
                  return `<button type="button" class="rkp-chip${on ? ' on' : ''}${other ? ' other' : ''}" data-rkp-cat="${c.id}" data-sidx="${idx}">${esc(c.name)}</button>`;
                }).join('')
              : '<span class="rss-dim">No menu categories yet.</span>'}
          </span>
        </div>
        ${idx === 0 ? '<div class="rkp-first-note">Also gets items from categories no station makes.</div>' : ''}
      </div>`;
  }

  function renderBody(el) {
    el.querySelector('#rkp-stations').innerHTML = sheet.stations.map(stationHtml).join('');
    window.SearchSelect?.enhanceAll(el.querySelector('#rkp-stations'));
  }

  function render() {
    return `
      <div class="mac-titlebar">
        <div class="mac-title">
          <span class="mac-title-icon"><i class="fa fa-print"></i></span>
          <div style="min-width:0"><div class="mac-title-main">Kitchen printers</div></div>
        </div>
        <div class="mac-win-btns" style="margin-left:auto">
          <button type="button" class="mac-close-btn mac-zoom-btn" data-mac-zoom title="Full screen"><i class="fa fa-expand"></i></button>
          <button type="button" class="mac-close-btn" data-rkp-close title="Close (Esc)"><i class="fa fa-xmark"></i></button>
        </div>
      </div>
      <div class="mac-scroll rss-body">
        <div class="rss-alert mac-alert" id="rkp-alert" style="display:none"></div>
        ${hasPrinting() ? '' : '<div class="rss-alert">Printing works in the desktop app only.</div>'}
        <div id="rkp-stations"></div>
        <button type="button" class="rkp-add" id="rkp-add"><i class="fa fa-plus"></i> Add station</button>
        <p class="rss-note">When an order goes to the kitchen, each station prints a ticket with only its items. Printers are saved on this computer only.</p>
      </div>
      <div class="po-aim-footer mac-footer">
        <button type="button" class="po-btn-ghost" data-rkp-close>Cancel</button>
        <button type="button" class="po-btn-primary" id="rkp-save"><i class="fa fa-check"></i> Save</button>
      </div>`;
  }

  function bind(el) {
    el.querySelectorAll('[data-rkp-close]').forEach(b => b.addEventListener('click', close));
    el.querySelector('#rkp-save').addEventListener('click', () => save(el));
    el.querySelector('#rkp-add').addEventListener('click', () => {
      sheet.stations.push({ id: newId(), name: '', category_ids: [] });
      renderBody(el);
      const names = el.querySelectorAll('.rkp-name');
      names[names.length - 1]?.focus();
    });

    const body = el.querySelector('#rkp-stations');
    body.addEventListener('input', e => {
      const t = e.target;
      if (t.classList.contains('rkp-name')) sheet.stations[+t.dataset.sidx].name = t.value;
    });
    body.addEventListener('change', e => {
      const t = e.target;
      if (t.dataset.rkpPrinter != null || t.dataset.rkpPaper != null) {
        const idx = +(t.dataset.rkpPrinter ?? t.dataset.rkpPaper);
        const s   = sheet.stations[idx];
        const name  = el.querySelector(`[data-rkp-printer="${idx}"]`).value;
        const paper = +el.querySelector(`[data-rkp-paper="${idx}"]`).value === 58 ? 58 : 80;
        if (name) sheet.printers[s.id] = { name, paperWidth: paper };
        else delete sheet.printers[s.id];
        const test = el.querySelector(`[data-rkp-test="${idx}"]`);
        if (test) test.disabled = !name;
      }
    });
    body.addEventListener('click', async e => {
      const chip = e.target.closest('[data-rkp-cat]');
      if (chip) {
        const cid = +chip.dataset.rkpCat;
        const s   = sheet.stations[+chip.dataset.sidx];
        const had = (s.category_ids || []).includes(cid);
        // A category is made at one station: picking it here takes it off the others.
        sheet.stations.forEach(o => { o.category_ids = (o.category_ids || []).filter(c => c !== cid); });
        if (!had) s.category_ids.push(cid);
        renderBody(el);
        return;
      }
      const rm = e.target.closest('[data-rkp-remove]');
      if (rm) {
        const [gone] = sheet.stations.splice(+rm.dataset.rkpRemove, 1);
        if (gone) delete sheet.printers[gone.id];
        renderBody(el);
        return;
      }
      const test = e.target.closest('[data-rkp-test]');
      if (test && !test.disabled) {
        const s = sheet.stations[+test.dataset.rkpTest];
        const p = sheet.printers[s.id];
        if (!p) return;
        test.disabled = true;
        test.innerHTML = '<i class="fa fa-spinner fa-spin"></i>';
        const res = await window.electronAPI.printKitchenTicket({
          name: p.name, paperWidth: p.paperWidth,
          ticket: {
            station: s.name || 'Kitchen', title: 'Test ticket', orderNumber: 'TEST', time: nowTime(),
            items: [{ qty: 1, name: 'Test item', options: 'Large', notes: 'Printer works' }],
          },
        });
        test.disabled = false;
        test.textContent = 'Test';
        toast(res?.success ? 'Test ticket sent' : `Test failed - ${res?.error || 'printer did not respond'}`, res?.success ? 'success' : 'error');
      }
    });
  }

  async function save(el) {
    const btn = el.querySelector('#rkp-save');
    if (btn.disabled) return;
    const alertEl = el.querySelector('#rkp-alert');
    alertEl.style.display = 'none';

    const stations = sheet.stations.map(s => ({ id: s.id, name: (s.name || '').trim(), category_ids: s.category_ids || [] }));
    const blank = stations.findIndex(s => !s.name);
    if (blank >= 0) {
      alertEl.textContent = 'Give every station a name.';
      alertEl.style.display = '';
      el.querySelectorAll('.rkp-name')[blank]?.focus();
      return;
    }

    btn.disabled = true;
    btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Saving';
    const res = await API.rstSaveSettings({ stations });
    if (res.status !== 200) {
      btn.disabled = false;
      btn.innerHTML = '<i class="fa fa-check"></i> Save';
      alertEl.textContent = res.body?.errors ? Object.values(res.body.errors).flat()[0] : (res.body?.message || 'Could not save the stations.');
      alertEl.style.display = '';
      return;
    }

    const saved = res.body?.data?.stations || stations;
    const keep  = new Set(saved.map(s => s.id));
    const map   = {};
    Object.entries(sheet.printers).forEach(([id, p]) => { if (keep.has(id)) map[id] = p; });
    if (hasPrinting()) await window.electronAPI.setKitchenPrinters(map);
    if (typeof _rst !== 'undefined') _rst.stations = saved;
    window.KitchenDisplay?.stationsChanged(saved);

    btn.disabled = false;
    btn.innerHTML = '<i class="fa fa-check"></i> Save';
    toast('Kitchen printers saved', 'success');
    close();
  }

  async function open() {
    if (opening) return;
    opening = true;
    try {
      const [setRes, catRes, printers, devices] = await Promise.all([
        API.rstSettings(),
        API.rstMenuCats(''),
        hasPrinting() ? window.electronAPI.getKitchenPrinters() : {},
        hasPrinting() ? window.electronAPI.getPrinters() : [],
      ]);
      if (setRes.status !== 200) {
        toast(setRes.body?.message || 'Could not load the restaurant settings', 'error');
        return;
      }
      sheet.stations = (setRes.body?.data?.stations || DEFAULT_STATIONS).map(s => ({
        id: s.id, name: s.name, category_ids: [...(s.category_ids || [])],
      }));
      sheet.cats     = catRes.status === 200 ? (catRes.body?.data || []).map(c => ({ id: c.id, name: c.name })) : [];
      sheet.printers = { ...(printers || {}) };
      sheet.devices  = devices || [];
    } finally {
      opening = false;
    }

    let el = document.getElementById(ID);
    if (!el) {
      el = document.createElement('div');
      el.id = ID;
      el.className = 'modal-overlay mac-overlay';
      el.style.display = 'none';
      el.addEventListener('mousedown', e => { if (e.target === el) close(); });
      el.addEventListener('keydown', e => { if (e.key === 'Escape') { e.stopPropagation(); close(); } });
      document.body.appendChild(el);
    }
    document.body.appendChild(el); // in front of Kitchen Display Settings, which can open it
    el.innerHTML = `<div class="mac-window rss-window rkp-window" tabindex="-1" data-mac-glide>${render()}</div>`;
    renderBody(el);
    bind(el);

    el.classList.remove('mac-out');
    el.style.display = 'flex';
    el.classList.remove('mac-in');
    void el.offsetWidth;
    el.classList.add('mac-in');
    setTimeout(() => el.querySelector('.mac-window')?.focus(), 40);
  }

  window.rstKitchenPrint     = printTickets;
  window.openKitchenPrinters = open;
})();
