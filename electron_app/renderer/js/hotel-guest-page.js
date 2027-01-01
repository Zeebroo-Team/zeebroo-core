'use strict';

// Hotel: the guest page behind the QR code in a room. Here: the printed room cards, the 4-digit code of the guest,
// and the sound and pop-up when a guest sends something. The window with its design and settings: hotel-guest-designer.js.
// Server side: Modules/Hotel GuestPageApiController. The page itself: resources/views/guest-page.blade.php.
window.HotelGuestPage = (() => {
  const { errorOf } = window.HotelTab;

  // ── Printed cards ───────────────────────────────────────────────────────
  function qrSvg(url, card) {
    const { size, svg } = window.MenuDesigner.drawQr(url, { ...card, dot: 0.52 }); // a long address makes small dots: full ones scan better
    return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${size} ${size}">${svg}</svg>`;
  }

  // The shape of each template on paper. The page has the same ones in guest-page.blade.php (.t-key)
  const CARD_CSS = {
    classic: '.in{inset:4mm;border:4px double var(--a)}.top h1{color:var(--a)}',
    modern: '.in{inset:6mm;border-radius:6mm;background:var(--p)}.scan{padding:1.5mm 4mm;font-size:13px;white-space:nowrap;border-radius:99px;background:var(--a);color:var(--on)}',
    beach: '.in{padding-top:0}.top{width:calc(100% + 8mm);margin:0 -4mm 2mm;padding:5mm 8mm 7mm;background:var(--a);color:var(--on);border-radius:0 0 50% 50%/0 0 9mm 9mm}.top img{padding:1.5mm;border-radius:3mm;background:#fff}.in{justify-content:flex-start}',
    luxury: '.in{inset:5mm;border:1px solid var(--a)}.top span{color:var(--a);text-transform:uppercase;letter-spacing:.2em;font-size:11px}.top h1{font-size:32px;font-weight:500}.top h1::after{content:"";display:block;width:22mm;height:1px;margin:2mm auto 0;background:var(--a)}.scan{color:var(--a)}',
    nature: '.in{inset:6mm;border-radius:12mm 3mm;background:var(--p)}.qr{border-radius:6mm 2mm}.top h1,.scan{color:var(--a)}',
    heritage: '.in{inset:5mm;padding-top:9mm;border:2px solid var(--a);border-radius:45mm 45mm 2mm 2mm;outline:1px solid var(--a);outline-offset:-7px;background:var(--p)}.top h1,.scan{color:var(--a)}',
    night: '.in{inset:6mm;border-radius:4mm;border-top:2mm solid var(--a);background:var(--p)}',
    grand: '.in{inset:5mm;border:1px solid var(--a)}.cover{height:27mm}.pic .in{padding-top:29mm}.top span{color:var(--a);text-transform:uppercase;letter-spacing:.2em;font-size:11px}.top h1{font-size:28px;font-weight:500}.scan{color:var(--a)}',
    villa: '.in{background:var(--p)}.top h1,.scan{color:var(--a)}',
    forest: '.in{inset:6mm;border-radius:6mm;background:color-mix(in srgb,var(--p) 72%,transparent)}.scan{color:var(--a)}',
    ocean: '.in{background:var(--p)}.scan{padding:1.5mm 4mm;font-size:13px;white-space:nowrap;border-radius:99px;background:var(--a);color:var(--on)}',
    hills: '.in{background:var(--p)}.cover{inset:4mm 4mm auto;width:calc(100% - 8mm);border-radius:3mm}.pic .in{padding-top:39mm}.top h1,.scan{color:var(--a)}',
    safari: '.top h1{text-transform:uppercase}.top span,.scan{color:var(--a)}',
    mac: '.top img{max-height:10mm}.qr{width:50mm;height:50mm}.in{inset:6mm;padding-top:10mm;border-radius:4mm;background:radial-gradient(circle at 6mm 4mm,#ff5f57 1.3mm,transparent 1.4mm),radial-gradient(circle at 10.5mm 4mm,#febc2e 1.3mm,transparent 1.4mm),radial-gradient(circle at 15mm 4mm,#28c840 1.3mm,transparent 1.4mm),linear-gradient(rgba(0,0,0,.06),rgba(0,0,0,.06)) 0 0/100% 8mm no-repeat,var(--p)}',
    ios: '.in{inset:6mm;border-radius:9mm;background:var(--p)}.qr{border-radius:5mm}.scan{color:var(--a)}',
    zeebroo: '.in{padding-top:0;justify-content:flex-start;background:var(--p)}.top{width:calc(100% + 8mm);margin:0 -4mm 4mm;padding:5mm 6mm;color:var(--on);background:repeating-linear-gradient(115deg,rgba(255,255,255,.1) 0 4mm,transparent 4mm 10mm),var(--a)}.top img{padding:1.5mm;border-radius:3mm;background:#fff}.scan{color:var(--a)}',
    simple: '.top h1{font-size:30px;font-weight:800}.scan{padding:1.5mm 4mm;font-size:13px;white-space:nowrap;border-radius:3mm;background:var(--a);color:var(--on)}',
    decent: '.in{inset:5mm;border-top:2mm solid var(--a);border-radius:3mm;background:var(--p)}.top h1,.scan{color:var(--a)}',
    business: '.in{padding-top:0;justify-content:flex-start;background:var(--p)}.top{width:calc(100% + 8mm);margin:0 -4mm 4mm;padding:5mm 6mm;background:var(--a);color:var(--on)}.top img{padding:1.5mm;border-radius:2mm;background:#fff}',
    spa: '.in{inset:6mm;border-radius:14mm;background:var(--p)}.qr{border-radius:6mm}.top h1{font-size:31px;font-weight:500}.top h1,.scan{color:var(--a)}',
    minimal: '.in{align-items:flex-start;text-align:left}.top{align-items:flex-start;width:100%;padding-bottom:3mm;border-bottom:3px solid var(--t)}.top h1{font-size:38px;font-weight:800;letter-spacing:-.03em}.qr{margin-left:-4mm}',
  };

  /** The photo of a design, or null. page: it is behind the whole page. The same rules are in GuestPageCatalog::look(). */
  function photoOf(d, options) {
    const t = options.templates.find(x => x.key === d.template), { use } = d.photo;
    const url = use === 'none' ? null : use === 'own' ? d.header.cover_url : use === 'template' ? t.photo : options.photos.find(p => p.key === use).url;
    if (!url || (t.page && (d.background.type !== 'ready' || d.background.ready !== t.design.background.ready))) return null;
    return { url, page: t.page };
  }

  /** The background is the photo of the template itself: it is drawn apart, or left out. */
  const pageBlank = (d, options) => !!options.templates.find(t => t.key === d.template).page && photoOf({ ...d, photo: { ...d.photo, use: 'template' } }, options) !== null;

  /**
   * A4, four cards on a page, to cut out, in the design of the guest page.
   * rooms: [{ name, url }], page: the settings, data: { options, hotel } from the server.
   */
  function cards(rooms, page, { options, hotel }) {
    const s = state.receiptSettings || {}, geom = _isetupGeom({ paper: 'a4' });
    const d = page.card.style === 'plain' ? null : page.design, head = page.design?.header || { show_logo: true, show_name: true, name: '' };
    const can = [page.wifi_password || page.wifi_name ? 'Wi-Fi password' : '', page.food ? 'order food' : '', page.requests ? 'towels, laundry and more' : '', page.tours ? 'book a tour or taxi' : '', page.bill ? 'see your bill' : '', page.problems ? 'report a problem' : ''].filter(Boolean).join(', ');
    const photo = d?.background.type === 'image' && d.background.image_url;
    const pic = d && photoOf(d, options), cover = pic && !pic.page && pic.url, place = d && `style="object-position:${d.photo.x}% ${d.photo.y}%;transform:scale(${d.photo.zoom / 100});transform-origin:${d.photo.x}% ${d.photo.y}%"`;
    const bg = !d ? '' : `<div class="bg">${photo ? `<img src="${escAttr(photo)}" alt=""><i></i>`
      : pic?.page ? `<img src="${escAttr(pic.url)}" alt="" ${place}><i style="background:${pic.page};opacity:${Math.min(1, d.photo.shade / 50)}"></i><i style="background:#000;opacity:${Math.max(0, (d.photo.shade - 50) / 70)}"></i>` : ''}</div>`;
    const card = r => `<section${cover ? ' class="pic"' : ''}>${bg}<div class="in${can.length > 80 ? ' full' : ''}">${cover ? `<div class="cover"><img src="${escAttr(cover)}" alt="" ${place}></div>` : ''}<div class="top">${head.show_logo && s.receipt_logo_url ? `<img class="logo" src="${escAttr(s.receipt_logo_url)}" alt="">` : ''}${head.show_name ? `<span>${escHtml(head.name.trim() || hotel.name)}</span>` : ''}
      <h1${r.name.length > 9 ? ' class="long"' : ''}>Room ${escHtml(r.name)}</h1></div><div class="qr">${qrSvg(r.url, page.card)}</div><b class="scan">Scan with your phone camera</b><p>${escHtml(can ? can[0].toUpperCase() + can.slice(1) : 'Hotel information')}</p>
      <p class="code">Your 4-digit code: ask reception</p></div></section>`;
    const pages = [];
    for (let i = 0; i < rooms.length; i += 4) pages.push(`<div class="page">${rooms.slice(i, i + 4).map(card).join('')}</div>`);
    const font = d && options.fonts.find(f => f.key === d.font);
    const bright = hex => [[1, .299], [3, .587], [5, .114]].reduce((sum, [i, part]) => sum + parseInt(hex.slice(i, i + 2), 16) * part, 0); // 0 to 255
    const look = !d ? '' : `section{color:${d.colors.text};--t:${d.colors.text};--a:${d.colors.accent};--p:${d.colors.panel};--on:${bright(d.colors.accent) > 160 ? '#111' : '#fff'};font-family:"${font.body}","Segoe UI",Arial,sans-serif}
h1{font-family:"${font.head}",${font.kind}}.top,section p{color:inherit}
.bg,.bg img,.bg i{position:absolute;inset:0;width:100%;height:100%}.bg{overflow:hidden;background:${pageBlank(d, options) ? d.colors.panel : d.background.type === 'ready' ? options.backgrounds.find(x => x.key === d.background.ready).css : d.background.color}}.bg img{object-fit:cover}.bg i{background:${d.background.color};opacity:${d.background.shade / 100}}
.in{padding:4mm}.top{gap:4px;margin-bottom:2mm}.top img{max-height:12mm}.qr{margin-bottom:2mm;border-radius:3mm;overflow:hidden}${bright(d.colors.panel) < 110 ? '.top img{padding:1.5mm;border-radius:3mm;background:#fff}' : ''}.cover{position:absolute;inset:0 0 auto;width:100%;height:33mm;overflow:hidden}.cover img{display:block;width:100%;height:100%;object-fit:cover}.pic .in{justify-content:flex-start;padding-top:36mm}.pic .top .logo{display:none}.pic .qr{width:50mm;height:50mm}.in.full .qr{width:48mm;height:48mm}.pic .in.full .qr{width:46mm;height:46mm}${CARD_CSS[d.template]}`;
    return `<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Room QR codes</title>${font ? `<link rel="stylesheet" href="https://fonts.googleapis.com/css2?${escAttr(font.q)}&amp;display=swap">` : ''}<style>
@page{size:A4;margin:0}*{box-sizing:border-box;margin:0;padding:0}
body{width:${geom.wPx}px;background:#fff;color:#111827;font:13px/1.4 Inter,"Segoe UI",Arial,sans-serif;-webkit-print-color-adjust:exact;print-color-adjust:exact}
.page{display:grid;grid-template-columns:1fr 1fr;grid-template-rows:138mm 138mm;gap:5mm;padding:7mm;height:296mm;overflow:hidden;break-after:page}.page:last-child{break-after:auto}
section{position:relative;border:1px dashed #9ca3af;border-radius:4mm;overflow:hidden}
.in{position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:6mm;text-align:center;overflow:hidden}
.top{display:flex;flex-direction:column;align-items:center;gap:6px;margin-bottom:3mm;font-weight:600;color:#374151}.top img{max-width:38mm;max-height:15mm;object-fit:contain}
h1{font-size:26px;line-height:1.15;color:#111827;overflow-wrap:anywhere}section h1{color:inherit}.qr{flex:none;width:54mm;height:54mm;margin-bottom:3mm;background:#fff}.qr svg{display:block;width:100%;height:100%}
.scan{font-size:15px}section p{margin-top:4px;color:#4b5563}.code{padding-top:4px;font-weight:600}
${look}
.top h1.long{display:-webkit-box;max-width:100%;overflow:hidden;font-size:19px;letter-spacing:0;-webkit-box-orient:vertical;-webkit-line-clamp:2}</style></head><body>${pages.join('')}</body></html>`;
  }

  /** Returns what went wrong, or null. */
  async function print(rooms, page, data) {
    const geom = _isetupGeom({ paper: 'a4' });
    try {
      await window.electronAPI.openInvoicePrint({ html: cards(rooms, page, data), number: '', docLabel: 'Room QR codes', filename: rooms.length === 1 ? `QR code room ${rooms[0].name}` : 'Room QR codes', width: geom.wPx, height: geom.hPx });
      return null;
    } catch (err) { return `Could not print. ${err?.message || 'Try again.'}`; }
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
      if (!id || !_feat.applied) next = LIVE_MS; // not signed in yet, or the plan's features are still loading
      else if (!hasFeature('hotel_management')) { window.HotelFood.count(0); window.HotelTourAsk.count(0); }
      else if (['hotel_front_desk', 'hotel_housekeeping', 'rst_pos', 'hotel_tours'].some(hasMemberPerm)) {
        const res = await API.hotelGuestNews().catch(() => ({ status: 0 }));
        if (seq !== watchSeq) return;
        if (res.status !== 200 || res.offline) next = LIVE_MS * 3;
        else if (id !== state.config?.business_id) next = 0;
        else {
          window.HotelFood.count(res.body.data.food || 0);
          window.HotelTourAsk.count(res.body.data.tours || 0);
          if (res.body.data.enabled) { next = LIVE_MS; announce(id, res.body.data.news); }
        }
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
    fresh.slice(0, SHOW).forEach(n => toast(`Room ${n.room}: ${{ problem: 'problem - ', food: 'food order - ', tour: 'tour or taxi - ' }[n.kind] || ''}${n.text}`, 'info', () => show(n.kind, n.id)));
    if (fresh.length > SHOW) toast(`${fresh.length - SHOW} more from guests - click to see all`, 'info', () => show(fresh[SHOW].kind));
    window.HotelTab.refreshAlerts();
  }

  function show(kind, id = null) {
    if (kind === 'food') { window.HotelFood.open(id); return; }
    if (kind === 'tour') { window.HotelTourAsk.open(id); return; }
    window.HotelTab.go(kind === 'problem' ? 'housekeeping' : 'requests');
    if (kind === 'problem') $('#hhk-seg [data-part="problems"]').click();
  }

  // ── Wiring ──────────────────────────────────────────────────────────────
  timer = setTimeout(watch, 5000);

  return { tell, newCode, watch, cards, print, photoOf };
})();
