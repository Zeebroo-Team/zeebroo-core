'use strict';

// Hotel: the guest page behind the QR code in a room. One window: what is on the page, then the QR codes to print.
// Also tells the staff, with a sound, when a guest sends something from the page.
// Server side: Modules/Hotel GuestPageApiController. The page itself: resources/views/guest-page.blade.php.
window.HotelGuestPage = (() => {
  const { errorOf, plural, byFloor, floorLabel } = window.HotelTab;
  const KINDS = { paid: i => i.price > 0 ? `${formatMoney(i.price)}, goes on the bill` : 'Free', free: () => 'Free', lend: () => 'The guest gives it back' };
  let w = null; // { step, settings, items, rooms, picked: Set of room ids }
  let busy = false;

  // ── Window ──────────────────────────────────────────────────────────────
  const button = (act, text, main) => `<button type="button" class="${main ? 'po-btn-primary' : 'po-btn-ghost'}" data-hgp="${act}">${text}</button>`;
  const check = (key, on, name, small = '') => `<label class="rss-row rss-check"><span class="htl-info"><b>${escHtml(name)}</b>${small ? `<small>${escHtml(small)}</small>` : ''}</span><input type="checkbox" ${key}${on ? ' checked' : ''}></label>`;
  const text = (key, label, max, hint) => `<label class="mac-field">${label}<input type="text" class="po-field-input" data-text="${key}" maxlength="${max}" autocomplete="off" placeholder="${hint}" value="${escAttr(w.settings[key] ?? '')}"></label>`;

  const tiles = () => [...w.rooms].sort(byFloor).map(r => {
    const on = w.picked.has(r.id);
    return `<button type="button" class="hbk-pack${on ? ' is-on' : ''}" aria-pressed="${on}" data-room="${r.id}"><i class="fa ${on ? 'fa-circle-check' : 'fa-circle'}"></i><b>${escHtml(r.name)}</b><small>${escHtml(floorLabel(r) || 'Room')}</small></button>`;
  }).join('');

  const STEPS = {
    settings: {
      title: 'Guest Page',
      html: () => {
        const s = w.settings;
        return `<div class="rss-group">${check('data-set="enabled"', s.enabled, 'Guest page is on', 'Guests scan the QR code in their room to open it')}</div>
          <div class="rss-group-title">What guests can do</div>
          <div class="rss-group">${check('data-set="requests"', s.requests, 'Ask for something', 'Comes to Guest Requests. You accept or decline it')}
            ${check('data-set="problems"', s.problems, 'Report a problem', 'Comes to Housekeeping, under Problems')}</div>
          <div id="hgp-items"${s.requests ? '' : ' hidden'}><div class="rss-group-title">What guests can ask for</div>
            <div class="rss-group hgp-items">${w.items.map(i => check(`data-item="${i.id}"`, s.item_ids.includes(i.id), i.name, KINDS[i.kind](i))).join('')
              || '<div class="rss-row rss-empty">No items yet. Add them in Rooms &amp; Rates, under Services &amp; Items.</div>'}</div></div>
          <div class="rss-group-title">Shown after the guest enters the code</div>
          <div class="rst-pow-grid">${text('wifi_name', 'Wi-Fi name', 80, 'e.g. SeaView Guest')}${text('wifi_password', 'Wi-Fi password', 80, 'Leave empty when there is none')}</div>
          <div class="rss-group-title">Shown to everyone who scans the QR code</div>
          <div class="rst-pow-grid">${text('phone', 'Reception phone', 40, 'e.g. 011 234 5678')}${text('breakfast', 'Breakfast', 120, 'e.g. 7 to 10 AM, ground floor')}
            <label class="mac-field rst-pow-full">Other information<textarea class="po-field-input" data-text="about" rows="2" maxlength="1000" placeholder="Pool hours, parking...">${escHtml(s.about ?? '')}</textarea></label></div>
          <p class="htl-hint">Check-in and check-out times and hotel rules come from Message settings.</p>`;
      },
      foot: () => button('close', 'Cancel') + button('codes', 'QR codes') + button('save', 'Save', true),
    },
    codes: {
      title: 'QR Codes',
      html: () => `<p class="htl-hint hgp-lead">Print a card for each room. The QR code stays the same for every guest. The 4-digit code changes at each check-in.</p>
        ${w.settings.enabled ? '' : '<p class="htl-hint hgp-lead"><i class="fa fa-triangle-exclamation"></i> The guest page is off now. Guests cannot open it until you turn it on.</p>'}
        <div class="hgp-head"><div class="hbk-head" id="hgp-count"></div><button type="button" class="htl-btn" data-hgp="all" id="hgp-all" title="Choose every room, or none"></button></div>
        <div class="hbk-packs hpb-packs" id="hgp-rooms">${tiles()}</div>`,
      foot: () => button('back', 'Back') + '<button type="button" class="po-btn-ghost" data-hgp="renew" id="hgp-renew" title="The old QR code of this room stops working">New QR code</button>' + button('print', 'Print', true),
      ready: () => paintPicked(),
    },
  };

  function paintPicked() {
    $('#hgp-count').textContent = `${plural(w.picked.size, 'room')} chosen`;
    $('#hgp-all').textContent = w.picked.size === w.rooms.length ? 'Choose none' : 'Choose all';
    $('#hgp-renew').style.display = w.picked.size === 1 ? '' : 'none';
    $('#hgp-footer .po-btn-primary').disabled = !w.picked.size;
  }

  function draw(slide = '') {
    const step = STEPS[w.step];
    $('#hgp-title').textContent = step.title;
    $('#hgp-form').className = slide;
    $('#hgp-form').innerHTML = step.html();
    $('#hgp-footer').innerHTML = step.foot();
    step.ready?.();
    showError('');
  }

  function go(step, slide) {
    w.step = step;
    macGlideSize($('#hgp-window'), () => draw(slide));
  }

  function showError(msg) {
    $('#hgp-err').textContent = msg;
    $('#hgp-err').style.display = msg ? '' : 'none';
    if (msg) $('#hgp-err').scrollIntoView({ block: 'nearest' });
  }

  async function open(btn) {
    if (busy) return;
    busy = true;
    const icon = btn.querySelector('i'), was = icon.className;
    icon.className = 'fa fa-spinner fa-spin';
    const res = await API.hotelGuestPage().catch(() => ({ status: 0 }));
    busy = false;
    icon.className = was;
    if (res.status !== 200 || res.offline) { toast(errorOf(res, 'Could not load the guest page'), 'error'); return; }
    const { settings, items, rooms } = res.body.data;
    w = { step: 'settings', settings, saved: JSON.stringify(settings), items, rooms, picked: new Set(rooms.map(r => r.id)) };
    draw();
    _rstPoWinShow($('#hgp-modal'));
  }

  function close() {
    if (busy) return;
    _rstPoWinHide($('#hgp-modal'));
    w = null;
  }

  /** What is on screen goes into w.settings, so it is still there after Back. */
  function read() {
    const s = w.settings;
    $$('#hgp-form [data-set]').forEach(i => { s[i.dataset.set] = i.checked; });
    $$('#hgp-form [data-text]').forEach(i => { s[i.dataset.text] = i.value.trim() || null; });
    s.item_ids = [...$$('#hgp-form [data-item]:checked')].map(i => Number(i.dataset.item));
  }

  /** Runs one call from the window, with a spinner in its button. Null: it failed and the error is on screen. */
  async function send(btn, label, call) {
    busy = true;
    showError('');
    const restore = _rstPoBtnBusy(btn, label);
    let res;
    try { res = await call(); } catch { res = { status: 0 }; } finally { busy = false; restore(); }
    if (res.status === 200) return res.body.data;
    showError(errorOf(res, 'This did not work. Try again.'));
    return null;
  }

  async function save(btn) {
    read();
    const data = await send(btn, 'Saving...', () => API.hotelSaveGuestPage(w.settings));
    if (!data) return false;
    w.settings = data.settings;
    w.saved = JSON.stringify(data.settings);
    watch(); // it may be on now
    return true;
  }

  async function act(what, btn) {
    if (busy || !w) return;
    if (what === 'close') close();
    else if (what === 'save') { if (await save(btn)) close(); }
    else if (what === 'codes') {
      if (!w.rooms.length) return showError('Add a room first, in Rooms & Rates.');
      read();
      if (JSON.stringify(w.settings) !== w.saved && !await save(btn)) return; // nothing typed gets lost
      go('codes', 'htl-slide-next');
    } else if (what === 'back') go('settings', 'htl-slide-back');
    else if (what === 'all') {
      w.picked = new Set(w.picked.size === w.rooms.length ? [] : w.rooms.map(r => r.id));
      $('#hgp-rooms').innerHTML = tiles();
      paintPicked();
    } else if (what === 'print') {
      const rooms = await send(btn, 'Printing...', () => API.hotelRoomCodes([...w.picked]));
      if (rooms) await print(rooms);
    } else if (what === 'renew') {
      const room = w.rooms.find(r => w.picked.has(r.id));
      if (!await _rstAsk(`New QR code for room ${room.name}?`, 'The card in the room stops working. Print the new card and put it there.', 'Make new QR code')) return;
      const data = await send(btn, 'Please wait...', () => API.hotelNewRoomCode(room.id));
      if (data) await print([data]);
    }
  }

  // ── Printed cards ───────────────────────────────────────────────────────
  function qrSvg(url) {
    const qr = qrcode(0, 'M');
    qr.addData(url);
    qr.make();
    return qr.createSvgTag({ cellSize: 4, margin: 0, scalable: true });
  }

  /** A4, four cards on a page, to cut out. */
  async function print(rooms) {
    const s = state.receiptSettings || {}, geom = _isetupGeom({ paper: 'a4' });
    const can = [w.settings.wifi_password || w.settings.wifi_name ? 'Wi-Fi password' : '', w.settings.requests ? 'towels, laundry and more' : '', w.settings.problems ? 'report a problem' : ''].filter(Boolean).join(', ');
    const card = r => `<section><div class="hotel">${s.receipt_logo_url ? `<img src="${escAttr(s.receipt_logo_url)}" alt="">` : ''}<span>${escHtml(s.business_name || state._bizName || '')}</span></div>
      <h1>Room ${escHtml(r.name)}</h1><div class="qr">${qrSvg(r.url)}</div><b>Scan with your phone camera</b><p>${escHtml(can ? can[0].toUpperCase() + can.slice(1) : 'Hotel information')}</p>
      <p class="code">Your 4-digit code: ask reception</p></section>`;
    const pages = [];
    for (let i = 0; i < rooms.length; i += 4) pages.push(`<div class="page">${rooms.slice(i, i + 4).map(card).join('')}</div>`);
    const html = `<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Room QR codes</title><style>
@page{size:A4;margin:0}*{box-sizing:border-box;margin:0;padding:0}
body{width:${geom.wPx}px;background:#fff;color:#111827;font:13px/1.4 Inter,"Segoe UI",Arial,sans-serif;-webkit-print-color-adjust:exact;print-color-adjust:exact}
.page{display:grid;grid-template-columns:1fr 1fr;grid-template-rows:138mm 138mm;gap:5mm;padding:7mm;height:296mm;overflow:hidden;break-after:page}.page:last-child{break-after:auto}
section{display:flex;flex-direction:column;align-items:center;justify-content:center;padding:6mm;border:1px dashed #9ca3af;border-radius:4mm;text-align:center;overflow:hidden}
.hotel{display:flex;flex-direction:column;align-items:center;gap:6px;font-weight:600;color:#374151}.hotel img{max-width:38mm;max-height:15mm;object-fit:contain}
h1{margin:3mm 0;font-size:26px;line-height:1.15;overflow-wrap:anywhere}.qr{width:52mm;height:52mm;margin-bottom:4mm}.qr svg{display:block;width:100%;height:100%}
section>b{font-size:15px}section p{margin-top:4px;color:#4b5563}.code{padding-top:4px;font-weight:600}
</style></head><body>${pages.join('')}</body></html>`;
    try {
      await window.electronAPI.openInvoicePrint({ html, number: '', docLabel: 'Room QR codes', filename: rooms.length === 1 ? `QR code room ${rooms[0].name}` : 'Room QR codes', width: geom.wPx, height: geom.hPx });
    } catch (err) { showError(`Could not print. ${err?.message || 'Try again.'}`); }
  }

  // ── The code of the guest (Front Desk) ──────────────────────────────────
  /** Shown once after check-in: the guest needs it to use the page. */
  const tell = stays => appAlert({ title: stays.length === 1 ? `Guest page code: ${stays[0].guest_code}` : 'Guest page codes', icon: 'fa-qrcode', okText: 'OK',
    message: `${stays.length === 1 ? `Room ${stays[0].room_name}.` : `${stays.map(s => `Room ${s.room_name}: ${s.guest_code}`).join(', ')}.`} Give it to the guest to use the QR code in the room. You also find it on the card under In house.` });

  /** True when the code was changed. */
  async function newCode(stay) {
    if (!await _rstAsk(`New code for room ${stay.room_name}?`, `The code ${stay.guest_code} stops working on every phone. Give the new code to the guest.`, 'Make new code')) return false;
    const res = await API.hotelNewGuestCode(stay.id).catch(() => ({ status: 0 }));
    if (res.status !== 200) { toast(errorOf(res, 'Could not make a new code'), 'error'); return false; }
    await tell([res.body.data]);
    return true;
  }

  // ── A guest sent something ──────────────────────────────────────────────
  const LIVE_MS = 20000, IDLE_MS = 5 * 60 * 1000; // idle: this hotel does not use the page
  const SEEN = 'hotel_guest_page_seen', KEEP = 300, SHOW = 3;
  let timer = null, watchSeq = 0;

  const seen = () => { try { return JSON.parse(localStorage.getItem(SEEN)) || []; } catch { return []; } };

  async function watch() {
    clearTimeout(timer);
    const seq = ++watchSeq;
    let next = IDLE_MS;
    try {
      const id = state.config?.business_id;
      if (!id) next = LIVE_MS; // not signed in yet
      else if (hasFeature('hotel_management') && ['hotel_front_desk', 'hotel_housekeeping'].some(hasMemberPerm)) {
        const res = await API.hotelGuestNews().catch(() => ({ status: 0 }));
        if (seq !== watchSeq) return;
        if (res.status !== 200 || res.offline) next = LIVE_MS * 3;
        else if (id !== state.config?.business_id) next = 0;
        else if (res.body.data.enabled) { next = LIVE_MS; announce(id, res.body.data.news); }
      }
    } finally { if (seq === watchSeq) timer = setTimeout(watch, next); }
  }

  /** Each one rings and pops up once on this PC. The red number stays until it is accepted. */
  function announce(id, news) {
    const old = seen(), keyOf = n => `${id}:${n.key}`;
    const fresh = news.filter(n => !old.includes(keyOf(n)));
    if (!fresh.length) return;
    localStorage.setItem(SEEN, JSON.stringify([...old, ...fresh.map(keyOf)].slice(-KEEP)));
    try { const a = new Audio('sounds/bell_kitchen.mp3'); a.volume = .7; a.play().catch(() => {}); } catch { /* no sound */ }
    fresh.slice(0, SHOW).forEach(n => toast(`Room ${n.room}: ${n.kind === 'problem' ? 'problem - ' : ''}${n.text}`, 'info', () => show(n.kind)));
    if (fresh.length > SHOW) toast(`${fresh.length - SHOW} more from guests - click to see all`, 'info', () => show(fresh[SHOW].kind));
    window.HotelTab.refreshAlerts();
  }

  function show(kind) {
    window.HotelTab.go(kind === 'problem' ? 'housekeeping' : 'requests');
    if (kind === 'problem') $('#hhk-seg [data-part="problems"]').click();
  }

  // ── Wiring ──────────────────────────────────────────────────────────────
  $('#htl-guest-page').addEventListener('click', e => open(e.currentTarget));
  $('#rb-hotel-guest-page')?.addEventListener('click', e => open(e.currentTarget));
  $('#hgp-close').addEventListener('click', close);
  $('#hgp-modal').addEventListener('mousedown', e => { if (e.target.id === 'hgp-modal') close(); });
  $('#hgp-window').addEventListener('click', e => {
    const b = e.target.closest('[data-hgp]'), tile = e.target.closest('[data-room]');
    if (b) act(b.dataset.hgp, b);
    else if (tile && !busy) {
      const id = Number(tile.dataset.room);
      if (!w.picked.delete(id)) w.picked.add(id);
      $('#hgp-rooms').innerHTML = tiles();
      $(`#hgp-rooms [data-room="${id}"]`).focus({ preventScroll: true });
      paintPicked();
    }
  });
  $('#hgp-form').addEventListener('change', e => { if (e.target.dataset.set === 'requests') $('#hgp-items').hidden = !e.target.checked; });
  timer = setTimeout(watch, 5000);

  return { tell, newCode, watch };
})();
