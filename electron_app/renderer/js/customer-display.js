/*
 * Customer display (the second monitor that faces the customer).
 *
 * Gets everything from the POS window (js/customer-display-manager.js) through
 * main.js: { type: 'config' } the design, { type: 'cart' } the cashier's cart,
 * { type: 'sale' } a finished sale. Sends back { type: 'ready' } when loaded and,
 * in self order mode, { type: 'self-order' } with the order the customer placed.
 * From the Restaurant POS the cart carries `rst` (table or order number, charges),
 * { type: 'ready-order' } calls orders the kitchen has ready (takeaway, delivery, table) and
 * { type: 'notice' } shows a short note over the bill (a split part paid).
 *
 * Normal mode:      idle (slideshow / welcome) -> cart -> thank you -> next customer -> idle
 *                   order ready: full screen, or a bar over the bill while one is open
 * Self order mode:  start -> shop -> review -> order sent -> (paid at the till) thank you -> next -> start
 *
 * With ?preview=1 it runs inside the manager's preview frame: messages come by
 * postMessage and { type: 'show' } pins one screen.
 */
(function () {
  'use strict';

  const PREVIEW = new URLSearchParams(location.search).has('preview');
  const api = PREVIEW ? null : window.electronAPI;
  const $ = s => document.querySelector(s);
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  const D = {
    settings: null,
    business: {},
    media: {},          // web address -> copy on this PC (file://)
    phase: 'idle',      // see the header
    forced: null,       // preview: the screen the manager is showing
    cart: { items: [], count: 0, subtotal: 0, discount: 0, total: 0 },
    lastQty: {},        // cart key -> qty, to light up the line that changed
    sale: null,
    timer: null,        // thank you / next customer
    ready: [],          // Restaurant POS: takeaway orders being called { number, name }
    readyTimer: null,
    notice: null,       // short note over the cart, e.g. a split bill part paid
    noticeTimer: null,
    so: {
      products: [], categories: [], cat: 0, q: '', page: 1, more: false, loading: false, seq: 0,
      cart: [], name: '', orderNo: null, lastTouch: Date.now(), still: null, searchTimer: null,
    },
  };

  // ── Transport ─────────────────────────────────────────────────────────────
  function toPos(msg) {
    if (api?.cdToPos) api.cdToPos(msg);
    else if (PREVIEW && window.parent !== window) window.parent.postMessage({ __cdFromDisplay: true, msg }, '*');
  }

  function listen(cb) {
    if (api?.onCdMessage) api.onCdMessage(cb);
    window.addEventListener('message', e => { if (e.data && e.data.__cd) cb(e.data.msg); });
  }

  // ── Helpers ───────────────────────────────────────────────────────────────
  const S = () => D.settings;
  const mode = () => (S()?.mode === 'self_order' ? 'self_order' : 'normal');
  const src = url => (url ? (D.media[url] || url) : '');

  function money(v) {
    const n = (Number(v) || 0).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    const c = D.business.currency || '';
    if (!c) return n;
    return D.business.currency_position === 'before' ? `${c} ${n}` : `${n} ${c}`;
  }

  function bizName() {
    return S()?.theme?.business_name || D.business.name || '';
  }

  function logoHtml(cls = 'cd-logo') {
    const url = D.business.logo_url;
    if (!S()?.theme?.show_logo) return '';
    if (url) return `<img class="${cls}" src="${esc(src(url))}" alt="">`;
    const n = bizName();
    return n ? `<span class="${cls} cd-logo-letter">${esc(n.slice(0, 1).toUpperCase())}</span>` : '';
  }

  function clock() {
    return new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
  }

  function dateText() {
    return new Date().toLocaleDateString([], { weekday: 'long', day: 'numeric', month: 'long' });
  }

  // Keep in step with PosCustomerDisplayService::SCREEN_TEMPLATES / CART_STYLES
  const SCREEN_TEMPLATES = ['classic', 'minimal', 'split', 'card', 'bold', 'elegant', 'clock', 'spotlight', 'banner'];
  const CART_STYLES = ['standard', 'minimal', 'receipt', 'bold'];
  const IDLE_TEMPLATES = ['fullscreen', 'ticker', 'showcase', 'framed', 'brand', 'clock', 'minimal'];
  const IDLE_MEDIA = ['fullscreen', 'ticker', 'showcase', 'framed'];

  // Copyright (optional) and "Powered by Zeebroo" (always) on a slim bar at the bottom
  function renderCredit() {
    const el = $('#cd-credit');
    if (!el) return;
    const t = S().theme || {};
    const copy = t.copyright_text || (bizName() ? `© ${new Date().getFullYear()} ${bizName()}. All rights reserved.` : '');
    el.innerHTML = `
      <span class="cd-credit-copy">${t.show_copyright !== false && copy ? esc(copy) : ''}</span>
      <span class="cd-credit-by">Powered by <img src="img/logo.png" alt="Zeebroo"><em>zeebroo.com</em></span>`;
  }

  // Idle, full screen template: an optional badge or bar over the photos and videos
  function renderOverlay(tpl) {
    const el = $('#idle-overlay');
    const idle = S().idle || {};
    const kind = tpl === 'fullscreen' && (idle.overlay === 'badge' || idle.overlay === 'bar') ? idle.overlay : 'none';
    if (kind === 'none') { el.hidden = true; el.innerHTML = ''; return; }
    el.hidden = false;
    el.className = `cd-overlay ov-${kind}`;
    const logo = logoHtml();
    const text = idle.message ? `<span class="ov-text">${esc(idle.message)}</span>` : '';
    el.innerHTML = kind === 'badge'
      ? `<div class="ov-brand">${logo}<div><b>${esc(bizName())}</b>${text}</div></div><div class="ov-clock" data-clock>${clock()}</div>`
      : `<div class="ov-brand">${logo}<b>${esc(bizName())}</b></div>${text}<div class="ov-clock"><span data-clock>${clock()}</span><small data-date>${dateText()}</small></div>`;
  }

  function show(layerId) {
    document.querySelectorAll('.cd-layer').forEach(l => l.classList.toggle('on', l.id === layerId));
  }

  // ── Config ────────────────────────────────────────────────────────────────
  function applyConfig(msg) {
    const first = !D.settings;
    const prevMode = D.settings ? mode() : null;
    D.settings = msg.settings || D.settings;
    D.business = msg.business || D.business || {};
    D.media = msg.media || D.media || {};
    const t = S().theme || {};
    const windowed = new URLSearchParams(location.search).has('windowed');
    document.body.className = `theme-${t.style === 'light' ? 'light' : 'dark'}${PREVIEW ? ' is-preview' : ''}${windowed ? ' is-windowed' : ''}`;
    document.documentElement.style.setProperty('--accent', t.accent || '#2563eb');
    document.documentElement.style.setProperty('--scale', String((t.font_scale || 100) / 100));
    $('#cd-waiting')?.remove();
    renderCredit();

    cartSkeleton = ''; // rebuild with the new design
    idleSkeleton = '';
    if (first || prevMode !== mode()) {
      clearTimeout(D.timer);
      D.phase = mode() === 'self_order' ? 'so-start' : (D.cart.items.length ? 'cart' : 'idle');
      if (mode() === 'self_order' && !D.so.products.length) loadProducts(true);
    }
    route();
  }

  // ── Router ────────────────────────────────────────────────────────────────
  function route() {
    if (!D.settings) return;
    const p = D.forced || D.phase;
    if (p !== 'idle' && p !== 'so-start') idleSlides.stop();
    if (p !== 'cart') sideSlides.stop();

    if (p === 'idle' || p === 'so-start') renderIdle(p === 'so-start');
    else if (p === 'cart') renderCart();
    else if (p === 'welcome' || p === 'thanks' || p === 'next' || p === 'ready') renderScreen(p);
    else if (p.startsWith('so-')) renderSelfOrder(p);
    renderBanner();
  }

  function go(phase) {
    D.phase = phase;
    route();
  }

  // ── Screens: welcome / thank you / next customer ──────────────────────────
  // Order ready: "ORD-261224-005" is called as a big "005" with the full number under it
  // A dine in order is called by its table ("T3"); takeaway and delivery by number
  const SAMPLE_READY = [
    { type: 'takeaway', number: 'ORD-261224-012', name: 'Nimal' },
    { type: 'delivery', number: 'ORD-261224-013', rider: 'Kamal' },
    { type: 'dine_in', table: 'T3' },
  ];
  const shortNo = n => (String(n || '').match(/(\d+)$/) || [])[1] || String(n || '');
  const readyBig = o => (o.type === 'dine_in' ? o.table : o.number ? shortNo(o.number) : o.name) || '';
  const readyKey = o => (o.type === 'dine_in' ? `t:${o.table}` : o.number ? `n:${o.number}` : null);
  const READY_TAG = { takeaway: 'Takeaway', delivery: 'Delivery', dine_in: 'Table' };

  function readyHtml(list) {
    if (!list.length) return '';
    return `<div class="cd-sc-ready${list.length > 1 ? ' is-many' : ''}">${list.slice(0, 4).map(o => {
      const who = o.type === 'delivery' && o.rider ? `Rider: ${o.rider}` : (o.number ? o.name : null);
      return `
      <div class="cd-rdy rdy-${esc(o.type || 'takeaway')}">
        <em>${esc(READY_TAG[o.type] || 'Order')}</em>
        <b>${esc(readyBig(o))}</b>
        ${o.number ? `<small>${esc(o.number)}</small>` : ''}
        ${who ? `<span>${esc(who)}</span>` : ''}
      </div>`;
    }).join('')}</div>`;
  }

  function screenHtml(key, sale = D.sale) {
    const sc = S().screens?.[key] || {};
    const totals = key === 'ready'
      ? readyHtml(D.ready.length ? D.ready : (PREVIEW || D.forced === 'ready' ? SAMPLE_READY : []))
      : key === 'thanks' && sc.show_totals && sale
      ? `<div class="cd-sc-totals">
           <div><span>Total</span><b>${esc(money(sale.total))}</b></div>
           ${sale.paid != null ? `<div><span>Paid</span><b>${esc(money(sale.paid))}</b></div>` : ''}
           ${Number(sale.change) > 0 ? `<div class="chg"><span>Change</span><b>${esc(money(sale.change))}</b></div>` : ''}
           ${sale.number ? `<small>Bill #${esc(sale.number)}</small>` : ''}
         </div>` : '';
    if (sc.design === 'image' && sc.image_url) {
      return `<div class="cd-sc cd-sc-image"><img src="${esc(src(sc.image_url))}" alt="">${totals ? `<div class="cd-sc-float">${totals}</div>` : ''}</div>`;
    }
    const icon = { welcome: 'fa-hand-sparkles', thanks: 'fa-heart', next: 'fa-person-walking-arrow-right', ready: 'fa-bell-concierge' }[key];
    const kicker = { welcome: 'Hello there', thanks: 'Payment received', next: 'Now serving', ready: 'Order ready' }[key];
    const tpl = SCREEN_TEMPLATES.includes(sc.template) ? sc.template : 'classic';
    const logo = sc.show_logo ? logoHtml('cd-sc-logo') : '';
    const biz = sc.show_logo && bizName() ? esc(bizName()) : '';
    const title = sc.title ? `<h1>${esc(sc.title)}</h1>` : '';
    const msg = sc.message ? `<p>${esc(sc.message)}</p>` : '';
    const iconEl = `<i class="fa ${icon} cd-sc-icon"></i>`;
    const style = `--sc-bg:${esc(sc.bg_color || '#0f172a')};--sc-fg:${esc(sc.text_color || '#ffffff')}`;
    const wrap = body => `<div class="cd-sc cd-sc-template tp-${tpl}" style="${style}">${body}</div>`;

    switch (tpl) {
      // Plain colour, thin type, lots of space
      case 'minimal':
        return wrap(`
          <header class="tpm-top">
            <span class="tpm-brand">${logo}${biz ? `<span>${biz}</span>` : ''}</span>
            <span data-clock>${clock()}</span>
          </header>
          <div class="cd-sc-body tpm-body${totals ? ' has-tot' : ''}">
            <div class="tpm-words">
              <span class="tpm-rule"></span>
              ${title}${msg}
            </div>
            ${totals ? `<div class="tpm-side">${totals}</div>` : ''}
          </div>`);

      // Centred badge with soft rings, totals as tiles
      case 'spotlight':
        return wrap(`
          <div class="tpsp-rays"></div>
          <div class="cd-sc-body tpsp-body">
            <div class="tpsp-badge"><span class="tpsp-ring"></span><span class="tpsp-ring b"></span>${logo || iconEl}</div>
            ${biz ? `<div class="cd-sc-biz">${biz}</div>` : ''}
            ${title}${msg}${totals}
          </div>`);

      // Brand colour bar on top, words and tiles below
      case 'banner':
        return wrap(`
          <header class="tpbn-top">
            <span class="tpm-brand">${logo}${biz ? `<span>${biz}</span>` : ''}</span>
            <span data-clock>${clock()}</span>
          </header>
          <div class="cd-sc-body tpbn-body">
            <small class="tp-kicker">${esc(kicker)}</small>
            ${title}${msg}${totals}
          </div>`);

      // Brand panel on the left, words on the right
      case 'split':
        return wrap(`
          <aside class="tps-panel">
            <div class="tps-panel-in">${logo || iconEl}${biz ? `<b>${biz}</b>` : ''}</div>
          </aside>
          <div class="cd-sc-body tps-body">
            <small class="tp-kicker">${esc(kicker)}</small>
            ${title}${msg}${totals}
          </div>`);

      // Floating glass card on a soft gradient
      case 'card':
        return wrap(`
          <div class="tpc-orb a"></div><div class="tpc-orb b"></div>
          <div class="cd-sc-body tpc-card">
            <div class="tpc-badge">${logo || iconEl}</div>
            ${biz ? `<div class="cd-sc-biz">${biz}</div>` : ''}
            ${title}${msg}${totals}
          </div>`);

      // Huge type with a brand colour band
      case 'bold':
        return wrap(`
          <div class="tpb-band"></div>
          <i class="fa ${icon} tpb-mark"></i>
          <div class="cd-sc-body tpb-body">
            ${logo || biz ? `<div class="tpb-brand">${logo}${biz ? `<span>${biz}</span>` : ''}</div>` : ''}
            ${title}${msg}${totals}
          </div>`);

      // Framed, serif, quiet luxury
      case 'elegant':
        return wrap(`
          <div class="tpe-frame"></div>
          <div class="cd-sc-body tpe-body">
            ${logo}
            ${biz ? `<div class="tpe-biz"><span></span>${biz}<span></span></div>` : (!logo ? iconEl : '')}
            ${title}${msg}${totals}
          </div>`);

      // Big clock and date - good while idle
      case 'clock':
        return wrap(`
          <div class="cd-sc-glow"></div>
          <header class="tpm-top">
            <span class="tpm-brand">${logo}${biz ? `<span>${biz}</span>` : ''}</span>
            <span data-date>${dateText()}</span>
          </header>
          <div class="cd-sc-body tpk-body">
            <div class="tpk-time" data-clock>${clock()}</div>
            <div class="tpk-text">${title}${msg}</div>
            ${totals}
          </div>`);

      default:
        return wrap(`
          <div class="cd-sc-glow"></div>
          <div class="cd-sc-body">
            ${logo}
            ${biz ? `<div class="cd-sc-biz">${biz}</div>` : ''}
            ${!sc.show_logo ? iconEl : ''}
            ${title}${msg}${totals}
          </div>`);
    }
  }

  function renderScreen(key) {
    const el = $('#ly-screen');
    el.innerHTML = screenHtml(key, D.sale || (PREVIEW ? { total: 4687.5, paid: 5000, change: 312.5, number: '000128' } : null));
    show('ly-screen');
  }

  // After a sale: thank you, then next customer, then back to the start
  function onSale(sale) {
    D.sale = sale || null;
    D.so.cart = [];
    D.so.name = '';
    hideStill();
    clearTimeout(D.timer);
    const sc = S().screens || {};
    const home = mode() === 'self_order' ? 'so-start' : 'idle';
    const toNext = () => {
      if (sc.next?.enabled) { go('next'); D.timer = setTimeout(() => go(home), (sc.next.duration || 5) * 1000); }
      else go(home);
    };
    if (sc.thanks?.enabled) { go('thanks'); D.timer = setTimeout(toNext, (sc.thanks.duration || 6) * 1000); }
    else toNext();
  }

  // ── Restaurant POS: order ready, notes over the bill ──────────────────────
  // Full screen while nobody is being served; a bar on top of the bill while the
  // cashier takes the next order, so that guest still sees their items.
  function onReady(orders) {
    const sc = S().screens?.ready;
    if (!sc?.enabled || !Array.isArray(orders) || !orders.length) return;
    orders.forEach(o => {
      const call = { type: o.type || 'takeaway', number: o.number || null, name: o.name || null, table: o.table || null, rider: o.rider || null };
      const key = readyKey(call);
      D.ready = D.ready.filter(r => !key || readyKey(r) !== key);
      D.ready.push(call);
    });
    D.ready = D.ready.slice(-4);
    chime(sc);
    clearTimeout(D.readyTimer);
    D.readyTimer = setTimeout(readyDone, (sc.duration || 10) * 1000);
    if (D.phase === 'cart') { renderBanner(); return; }
    clearTimeout(D.timer);
    go('ready');
  }

  function readyDone() {
    D.ready = [];
    if (D.phase === 'ready') go(D.cart.items.length ? 'cart' : 'idle');
    else renderBanner();
  }

  function chime(sc) {
    if (PREVIEW || !sc.sound) return;
    try { const a = new Audio('sounds/bell_kitchen.mp3'); a.volume = .8; a.play().catch(() => {}); } catch (_) { /* no sound */ }
  }

  function onNotice(n) {
    if (!n) return;
    D.notice = n;
    clearTimeout(D.noticeTimer);
    D.noticeTimer = setTimeout(() => { D.notice = null; renderBanner(); }, 7000);
    renderBanner();
  }

  function renderBanner() {
    const el = $('#cd-banner');
    if (!el) return;
    const onCart = (D.forced || D.phase) === 'cart';
    const bars = [];
    if (onCart && D.ready.length) {
      const sc = S().screens?.ready || {};
      bars.push(`<div class="cd-bnr is-ready"><i class="fa fa-bell-concierge"></i>
        <span>${esc(sc.title || 'Your order is ready')}</span>
        ${D.ready.map(o => `<b>${o.type === 'dine_in' ? '<i class="fa fa-chair"></i> ' : o.type === 'delivery' ? '<i class="fa fa-motorcycle"></i> ' : ''}${esc(readyBig(o))}</b>`).join('')}</div>`);
    }
    if (onCart && D.notice?.kind === 'part') {
      bars.push(`<div class="cd-bnr is-part"><i class="fa fa-circle-check"></i>
        <span>Part paid ${esc(money(D.notice.paid))} - ${esc(money(D.notice.left))} left to pay</span></div>`);
    }
    el.hidden = !bars.length;
    el.innerHTML = bars.join('');
  }

  // ── Slideshow ─────────────────────────────────────────────────────────────
  class Slides {
    constructor(el) { this.el = el; this.items = []; this.opts = {}; this.i = -1; this.timer = null; this.running = false; this.sig = ''; }

    set(items, opts) {
      const sig = JSON.stringify([items.map(x => [x.id, x.url, x.type, x.duration, x.key]), opts, D.media]);
      if (sig === this.sig) return;
      this.sig = sig;
      this.items = items;
      this.opts = opts;
      this.i = -1;
      if (this.running) { this.el.innerHTML = ''; this.next(); }
    }

    start() { if (this.running) return; this.running = true; this.el.innerHTML = ''; this.i = -1; this.next(); }

    stop() {
      this.running = false;
      clearTimeout(this.timer);
      this.el.querySelectorAll('video').forEach(v => v.pause());
    }

    next() {
      clearTimeout(this.timer);
      if (!this.running) return;
      if (!this.items.length) { this.el.innerHTML = ''; return; }
      // One picture: nothing to change
      if (this.items.length === 1 && this.el.children.length && this.items[0].type !== 'video') return;
      this.i = (this.i + 1) % this.items.length;
      const it = this.items[this.i];
      const slide = document.createElement('div');
      slide.className = `cd-slide tr-${this.opts.transition || 'fade'}`;
      const later = (sec) => { this.timer = setTimeout(() => this.next(), sec * 1000); };

      if (it.type === 'video') {
        const v = document.createElement('video');
        v.src = src(it.url);
        v.muted = this.opts.mute !== false;
        v.playsInline = true;
        v.preload = 'auto';
        if (this.items.length === 1) v.loop = true;
        v.addEventListener('ended', () => this.next());
        v.addEventListener('error', () => later(1));
        slide.appendChild(v);
        v.play().catch(() => { v.muted = true; v.play().catch(() => later(2)); });
        later(15 * 60); // safety net for a video that never ends
      } else if (it.type === 'screen') {
        slide.innerHTML = screenHtml(it.key);
        later(it.duration || 8);
      } else if (it.type === 'brand') {
        slide.innerHTML = `<div class="idl-noimg">${logoHtml('cd-sc-logo')}<b>${esc(bizName())}</b></div>`;
        later(it.duration || 3600);
      } else {
        const img = document.createElement('img');
        img.src = src(it.url);
        img.alt = '';
        img.addEventListener('error', () => later(1));
        slide.appendChild(img);
        later(it.duration || this.opts.interval || 8);
      }

      const old = [...this.el.children];
      this.el.appendChild(slide);
      requestAnimationFrame(() => requestAnimationFrame(() => slide.classList.add('in')));
      setTimeout(() => old.forEach(o => { o.querySelectorAll('video').forEach(v => v.pause()); o.remove(); }), 900);
    }
  }

  const idleSlides = new Slides($('#idle-slides'));
  let sideSlides = new Slides(document.createElement('div'));

  function mediaItems() {
    return (S().slideshow?.items || []).filter(x => x.enabled !== false && x.url);
  }

  // ── Idle (normal) / start (self order) ────────────────────────────────────
  // fullscreen / ticker / showcase / framed play the photos and videos in [data-slot];
  // brand / clock / minimal are designed screens.
  let idleSkeleton = '';

  function idleBody(tpl, idle) {
    const biz = esc(bizName());
    const title = idle.title ? `<h1>${esc(idle.title)}</h1>` : '';
    const msg = idle.message ? `<p>${esc(idle.message)}</p>` : '';
    const media = '<div class="idl-media" data-slot></div>';
    switch (tpl) {
      case 'ticker': {
        const text = idle.message || idle.title || bizName();
        const dur = Math.max(16, Math.round(text.length * 0.4));
        return `${media}
          <div class="idl-tick">
            <div class="idl-tick-brand">${logoHtml()}<b>${biz}</b></div>
            <div class="idl-tick-run"><div class="idl-tick-track" style="--dur:${dur}s"><span>${esc(text)}</span><span aria-hidden="true">${esc(text)}</span></div></div>
            <div class="idl-tick-clock" data-clock>${clock()}</div>
          </div>`;
      }
      case 'showcase':
        return `${media}
          <aside class="idl-side">
            <div class="idl-side-top">${logoHtml('cd-sc-logo')}${biz ? `<b>${biz}</b>` : ''}</div>
            <div class="idl-side-mid"><span class="tpm-rule"></span>${title}${msg}</div>
            <div class="idl-side-clock"><span data-clock>${clock()}</span><small data-date>${dateText()}</small></div>
          </aside>`;
      case 'framed':
        return `
          <header class="idl-head">
            <span class="idl-head-brand">${logoHtml()}<b>${biz}</b></span>
            ${idle.title ? `<span class="idl-head-title">${esc(idle.title)}</span>` : '<span></span>'}
            <span class="idl-head-clock" data-clock>${clock()}</span>
          </header>
          <div class="idl-frame">${media}</div>
          ${idle.message ? `<footer class="idl-foot">${esc(idle.message)}</footer>` : ''}`;
      case 'brand':
        return `
          <div class="idl-mesh"><i></i><i></i><i></i></div>
          <div class="cd-sc-body idl-brand-body">
            ${logoHtml('cd-sc-logo')}
            ${biz ? `<div class="idl-brand-name">${biz}</div>` : ''}
            <span class="tpm-rule"></span>
            ${title}${msg}
          </div>
          <div class="idl-corner-clock"><span data-clock>${clock()}</span><small data-date>${dateText()}</small></div>`;
      case 'clock':
        return `
          <div class="cd-sc-glow"></div>
          <div class="cd-sc-body tpk-body">
            ${biz ? `<div class="idl-clock-brand">${logoHtml()}<b>${biz}</b></div>` : ''}
            <div class="tpk-time" data-clock>${clock()}</div>
            <div class="idl-clock-date" data-date>${dateText()}</div>
            ${title || msg ? `<div class="tpk-text">${title}${msg}</div>` : ''}
          </div>`;
      case 'minimal':
        return `
          <header class="tpm-top"><span class="tpm-brand">${logoHtml('cd-sc-logo')}</span><span data-clock>${clock()}</span></header>
          <div class="cd-sc-body idl-min-body">
            <span class="tpm-rule"></span>
            ${biz ? `<small class="tp-kicker">${biz}</small>` : ''}
            ${title}${msg}
          </div>`;
      default:
        return media;
    }
  }

  function renderIdle(selfOrder) {
    const ss = S().slideshow || {};
    const sc = S().screens || {};
    const idle = S().idle || {};
    const tpl = IDLE_TEMPLATES.includes(idle.template) ? idle.template : 'fullscreen';
    const withMedia = IDLE_MEDIA.includes(tpl);
    const stage = $('#idle-stage');
    const slidesEl = idleSlides.el;
    const key = JSON.stringify([tpl, idle, D.business.logo_url, bizName(), S().theme?.show_logo]);
    if (idleSkeleton !== key) {
      idleSkeleton = key;
      slidesEl.remove(); // kept alive (and playing) while the stage is redrawn
      stage.className = `cd-sc idl idl-${tpl}${withMedia ? '' : ' cd-sc-template'}`;
      stage.style.cssText = `--sc-bg:${idle.bg_color || '#0f172a'};--sc-fg:${idle.text_color || '#ffffff'}`;
      stage.innerHTML = idleBody(tpl, idle);
      stage.querySelector('[data-slot]')?.appendChild(slidesEl);
    }

    if (withMedia) {
      let items = ss.enabled ? mediaItems() : [];
      if (tpl === 'fullscreen' || tpl === 'ticker') {
        // Welcome plays after the photos and videos, so they show first
        if (sc.welcome?.enabled && (sc.welcome.in_slideshow || !items.length)) {
          items = [...items, { id: 'welcome', type: 'screen', key: 'welcome', duration: sc.welcome.duration || 8 }];
        }
        if (!items.length) items = [{ id: 'blank', type: 'screen', key: 'welcome', duration: 3600 }];
      } else if (!items.length) {
        items = [{ id: 'brand', type: 'brand', duration: 3600 }]; // no photos yet: logo on the brand colour
      }
      idleSlides.set(items, { interval: ss.interval, transition: ss.transition, mute: ss.mute });
      idleSlides.start();
    } else {
      idleSlides.stop();
    }
    renderOverlay(tpl);

    const start = $('#idle-start');
    if (selfOrder) {
      const so = S().self_order || {};
      start.hidden = false;
      start.innerHTML = `
        <button type="button" class="cd-start-btn" id="so-start-btn">
          <span class="cd-start-pulse"></span>
          <i class="fa fa-hand-pointer"></i>
          <b>${esc(so.title || 'Order here')}</b>
          <small>${esc(so.start_text || 'Touch the screen to start your order')}</small>
        </button>`;
    } else {
      start.hidden = true;
      start.innerHTML = '';
    }
    show('ly-idle');
  }

  // Self order: a touch anywhere on the start screen starts the order
  $('#ly-idle').addEventListener('click', () => {
    if (PREVIEW || mode() !== 'self_order' || (D.forced || D.phase) !== 'so-start') return;
    D.so.cart = [];
    D.so.name = '';
    D.so.lastTouch = Date.now();
    go('so-shop');
  });

  // ── Cart (normal mode) ────────────────────────────────────────────────────
  let cartSkeleton = '';

  function renderCart() {
    const c = S().cart || {};
    const style = CART_STYLES.includes(c.style) ? c.style : 'standard';
    const key = JSON.stringify([style, c.layout, c.side_media, c.header_text, c.footer_text, D.business.logo_url, bizName(), S().theme?.show_logo]);
    const el = $('#ly-cart');
    if (cartSkeleton !== key) {
      cartSkeleton = key;
      const split = c.layout !== 'full';
      el.innerHTML = `
        <div class="cd-cart ${split ? 'is-split' : 'is-full'} cs-${style}">
          <header class="cd-top">
            <div class="cd-brand">${logoHtml()}<span>${esc(bizName())}</span></div>
            <div class="cd-top-title">${esc(c.header_text || '')}</div>
            <div class="cd-top-clock" data-clock>${clock()}</div>
          </header>
          <div class="cd-cart-main">
            <div class="cd-lines-wrap">
              <div class="cd-lines-head"><span>Item</span><span>Qty</span><span>Price</span><span>Amount</span></div>
              <div class="cd-lines" id="cd-lines"></div>
            </div>
            ${split ? `
            <aside class="cd-side">
              ${c.side_media && mediaItems().length ? '<div class="cd-side-media" id="cd-side-media"></div>' : `<div class="cd-side-brand">${logoHtml('cd-side-logo')}<b>${esc(bizName())}</b></div>`}
              <div class="cd-totals" id="cd-totals"></div>
            </aside>` : ''}
          </div>
          ${split ? '' : '<div class="cd-totals cd-totals-bar" id="cd-totals"></div>'}
          ${c.footer_text ? `<footer class="cd-foot">${esc(c.footer_text)}</footer>` : ''}
        </div>`;
      const sm = $('#cd-side-media');
      sideSlides.stop();
      sideSlides = new Slides(sm || document.createElement('div'));
    }
    const ss = S().slideshow || {};
    if ($('#cd-side-media')) {
      sideSlides.set(mediaItems(), { interval: ss.interval, transition: ss.transition, mute: true });
      sideSlides.start();
    }
    fillCart();
    show('ly-cart');
  }

  function fillCart() {
    const c = S().cart || {};
    const cart = D.cart || { items: [] };
    const list = $('#cd-lines');
    if (!list) return;
    let changed = null;
    const nowQty = {};
    cart.items.forEach(i => {
      nowQty[i.key] = i.qty;
      if (D.lastQty[i.key] !== i.qty) changed = i.key;
    });
    D.lastQty = nowQty;

    // Restaurant POS bill (cart.rst): table or order number, kitchen steps, charges
    const rst = cart.rst || null;
    const ro = S().restaurant || {};
    const title = $('#ly-cart .cd-top-title');
    if (title) {
      const tag = rst?.label && ro.show_order_label !== false ? rst.label : '';
      title.innerHTML = `${esc(c.header_text || '')}${tag ? ` <span class="cd-top-tag">${esc(tag)}</span>` : ''}`;
    }
    const KITCHEN = { pending: ['fa-clock', 'Sent to kitchen'], preparing: ['fa-fire', 'Preparing'], ready: ['fa-bell-concierge', 'Ready'], served: ['fa-circle-check', 'Served'] };
    const kitchenTag = i => {
      const k = rst && ro.show_kitchen_status !== false ? KITCHEN[i.kitchen] : null;
      return k ? `<em class="cd-kt kt-${esc(i.kitchen)}"><i class="fa ${k[0]}"></i> ${k[1]}</em>` : '';
    };

    list.innerHTML = cart.items.length ? cart.items.map(i => `
      <div class="cd-line${i.key === changed ? ' flash' : ''}" data-key="${esc(i.key)}">
        <div class="cd-line-name">
          ${c.show_images ? (i.image ? `<img src="${esc(i.image)}" alt="">` : `<span class="cd-line-ph"><i class="fa ${rst ? 'fa-utensils' : 'fa-box'}"></i></span>`) : ''}
          <div>
            <b>${esc(i.name)}</b>
            ${i.variant ? `<small>${esc(i.variant)}</small>` : ''}
            ${i.note ? `<small class="note"><i class="fa fa-pen"></i> ${esc(i.note)}</small>` : ''}
            ${kitchenTag(i)}
            ${c.show_savings && i.base > i.price ? `<small class="save">You save ${esc(money((i.base - i.price) * i.qty))}</small>` : ''}
          </div>
        </div>
        <div class="cd-line-qty">${esc(+Number(i.qty).toFixed(3))}</div>
        <div class="cd-line-price">${c.show_savings && i.base > i.price ? `<s>${esc(money(i.base))}</s>` : ''}${esc(money(i.price))}</div>
        <div class="cd-line-amt">${esc(money(i.price * i.qty))}</div>
      </div>`).join('') : '<div class="cd-lines-empty"><i class="fa fa-basket-shopping"></i><span>Your items will show here</span></div>';

    const tot = $('#cd-totals');
    if (tot && rst) {
      const charges = ro.show_charges !== false ? (rst.charges || []) : [];
      const paid = (rst.charges || []).some(x => x.kind === 'paid');
      tot.innerHTML = `
        ${cart.customer ? `<div class="cd-tot-cust"><i class="fa fa-user"></i> ${esc(cart.customer)}</div>` : ''}
        <div class="cd-tot-row"><span>Items</span><b>${esc(+Number(cart.count || 0).toFixed(3))}</b></div>
        ${charges.length ? `<div class="cd-tot-row"><span>Subtotal</span><b>${esc(money(cart.subtotal))}</b></div>` : ''}
        ${charges.map(x => `<div class="cd-tot-row${x.kind === 'save' ? ' save' : ''}"><span>${esc(x.label)}</span><b>${x.amount < 0 ? '- ' : ''}${esc(money(Math.abs(x.amount)))}</b></div>`).join('')}
        <div class="cd-tot-grand"><span>${paid ? 'Left to pay' : 'Total'}</span><b>${esc(money(cart.total))}</b></div>`;
    } else if (tot) {
      tot.innerHTML = `
        ${cart.customer ? `<div class="cd-tot-cust"><i class="fa fa-user"></i> ${esc(cart.customer)}</div>` : ''}
        <div class="cd-tot-row"><span>Items</span><b>${esc(+Number(cart.count || 0).toFixed(3))}</b></div>
        ${cart.discount > 0 ? `<div class="cd-tot-row"><span>Subtotal</span><b>${esc(money(cart.subtotal))}</b></div>
          <div class="cd-tot-row save"><span>You save</span><b>- ${esc(money(cart.discount))}</b></div>` : ''}
        <div class="cd-tot-grand"><span>Total</span><b>${esc(money(cart.total))}</b></div>`;
    }
    if (changed) list.querySelector(`.cd-line[data-key="${CSS.escape(changed)}"]`)?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
  }

  function onCart(cart) {
    D.cart = cart || { items: [] };
    if (mode() !== 'normal') return;
    const has = D.cart.items.length > 0;
    if (has && D.phase !== 'cart') { clearTimeout(D.timer); go('cart'); return; }
    if (!has && D.phase === 'cart') { go('idle'); return; }
    if (D.phase === 'cart' && !D.forced) fillCart();
    else if (D.forced === 'cart') fillCart();
  }

  // ── Self order ────────────────────────────────────────────────────────────
  const so = () => S().self_order || {};
  const soTotal = () => D.so.cart.reduce((s, i) => s + i.price * i.qty, 0);
  const soCount = () => D.so.cart.reduce((s, i) => s + i.qty, 0);
  const priceOf = p => parseFloat(p.discounted_sell_price ?? p.unit_sell_price ?? p.price ?? 0) || 0;
  const baseOf = p => parseFloat(p.unit_sell_price ?? p.price ?? 0) || 0;
  const stockOf = p => (p.stock_quantity == null ? null : parseFloat(p.stock_quantity) || 0);

  // Only plain products a customer can add without the cashier: no options, set price, priced
  const sellable = p => !p.has_variants && !p.is_dynamic_pricing && !p.is_changeable_price && priceOf(p) > 0;

  async function loadProducts(reset) {
    if (!api?.apiRequest) return; // preview: the manager sends sample products
    const st = D.so;
    if (reset) { st.page = 1; st.products = []; }
    const seq = ++st.seq;
    st.loading = true;
    if (D.phase === 'so-shop') renderGrid();
    const allowed = so().category_ids || [];
    let cat = st.cat;
    if (allowed.length && !allowed.includes(cat)) cat = st.cat = allowed[0];
    const qs = new URLSearchParams({ q: st.q, category: cat || '', page: st.page, per_page: 48 });
    let res;
    try { res = await api.apiRequest('GET', `/online/bootstrap?${qs}`, null); } catch (_) { res = { status: 0 }; }
    if (seq !== st.seq) return;
    st.loading = false;
    if (res.status === 200) {
      const body = res.body?.data || res.body || {};
      const list = (body.products || []).filter(sellable);
      st.products = st.page === 1 ? list : st.products.concat(list);
      const meta = body.products_meta || {};
      st.more = (meta.current_page || st.page) < (meta.last_page || 1);
      if (Array.isArray(body.categories) && body.categories.length) st.categories = body.categories;
    }
    if ((D.forced || D.phase) === 'so-shop') { renderCats(); renderGrid(); }
  }

  function renderSelfOrder(p) {
    const el = $('#ly-so');
    if (p === 'so-shop') {
      if (!el.querySelector('.so-shop')) {
        el.innerHTML = `
          <div class="so-shop">
            <header class="cd-top">
              <div class="cd-brand">${logoHtml()}<span>${esc(bizName())}</span></div>
              <div class="so-search"><i class="fa fa-magnifying-glass"></i><input type="search" id="so-q" placeholder="Search products" autocomplete="off"></div>
              <button type="button" class="cd-btn cd-btn-ghost" id="so-cancel"><i class="fa fa-xmark"></i> Cancel</button>
            </header>
            <div class="so-body">
              <div class="so-left">
                <div class="so-cats" id="so-cats"></div>
                <div class="so-grid" id="so-grid"></div>
              </div>
              <aside class="so-cart">
                <h3><i class="fa fa-basket-shopping"></i> Your order <span id="so-count"></span></h3>
                <div class="so-cart-lines" id="so-lines"></div>
                <div class="so-cart-foot">
                  <div class="cd-tot-grand"><span>Total</span><b id="so-total"></b></div>
                  <button type="button" class="cd-btn cd-btn-primary cd-btn-xl" id="so-checkout"><i class="fa fa-check"></i> Checkout</button>
                </div>
              </aside>
            </div>
          </div>`;
        bindShop(el);
      }
      $('#so-q').value = D.so.q;
      renderCats();
      renderGrid();
      renderSoCart();
    } else if (p === 'so-review') {
      const s = so();
      el.innerHTML = `
        <div class="so-review">
          <div class="so-review-card">
            <h2><i class="fa fa-receipt"></i> Check your order</h2>
            <div class="so-review-lines">
              ${D.so.cart.map(i => `
                <div class="so-review-line"><span>${esc(+i.qty.toFixed(3))} x</span><b>${esc(i.name)}</b><em>${esc(money(i.price * i.qty))}</em></div>`).join('')}
            </div>
            <div class="cd-tot-grand"><span>Total</span><b>${esc(money(soTotal()))}</b></div>
            ${s.ask_name ? `
              <label class="so-name">
                <span>Your name${s.require_name ? '' : ' (optional)'}</span>
                <input type="text" id="so-name" maxlength="40" value="${esc(D.so.name)}" placeholder="So we can call you" autocomplete="off">
              </label>` : ''}
            <div class="so-review-btns">
              <button type="button" class="cd-btn cd-btn-ghost cd-btn-xl" id="so-back"><i class="fa fa-arrow-left"></i> Add more</button>
              <button type="button" class="cd-btn cd-btn-primary cd-btn-xl" id="so-place"><i class="fa fa-paper-plane"></i> Place order</button>
            </div>
          </div>
        </div>`;
      $('#so-back').addEventListener('click', () => go('so-shop'));
      $('#so-place').addEventListener('click', placeOrder);
      $('#so-name')?.addEventListener('input', e => { D.so.name = e.target.value; e.target.classList.remove('bad'); });
    } else if (p === 'so-placed') {
      const s = so();
      el.innerHTML = `
        <div class="so-placed">
          <div class="so-placed-check"><i class="fa fa-check"></i></div>
          <h1>${esc(s.placed_title || 'Order sent!')}</h1>
          <div class="so-placed-no"><small>Your order number</small><b>${esc(D.so.orderNo || 'S001')}</b></div>
          <p>${esc(s.placed_message || '')}</p>
          <div class="so-placed-total">Total to pay <b>${esc(money(D.so.placedTotal ?? soTotal()))}</b></div>
          <button type="button" class="cd-btn cd-btn-ghost" id="so-new"><i class="fa fa-plus"></i> Start a new order</button>
        </div>`;
      $('#so-new').addEventListener('click', () => go('so-start'));
    }
    show('ly-so');
  }

  function bindShop(el) {
    el.querySelector('#so-q').addEventListener('input', e => {
      clearTimeout(D.so.searchTimer);
      D.so.searchTimer = setTimeout(() => { D.so.q = e.target.value.trim(); loadProducts(true); }, 300);
    });
    el.querySelector('#so-cancel').addEventListener('click', () => {
      D.so.cart = [];
      go('so-start');
    });
    el.querySelector('#so-checkout').addEventListener('click', () => { if (D.so.cart.length) go('so-review'); });
    el.querySelector('#so-cats').addEventListener('click', e => {
      const b = e.target.closest('[data-cat]');
      if (!b) return;
      D.so.cat = Number(b.dataset.cat) || 0;
      D.so.q = '';
      $('#so-q').value = '';
      loadProducts(true);
      renderCats();
    });
    el.querySelector('#so-grid').addEventListener('click', e => {
      if (e.target.closest('#so-more')) { D.so.page++; loadProducts(false); return; }
      const card = e.target.closest('[data-pid]');
      if (!card || card.classList.contains('is-out')) return;
      const p = D.so.products.find(x => String(x.id) === card.dataset.pid);
      if (p) { addSo(p); card.classList.remove('pop'); void card.offsetWidth; card.classList.add('pop'); }
    });
    el.querySelector('#so-lines').addEventListener('click', e => {
      const b = e.target.closest('[data-act]');
      if (!b) return;
      const i = D.so.cart.find(x => String(x.id) === b.dataset.id);
      if (!i) return;
      if (b.dataset.act === 'inc') { if (i.stock == null || i.qty < i.stock) i.qty++; }
      if (b.dataset.act === 'dec') i.qty--;
      if (b.dataset.act === 'del' || i.qty <= 0) D.so.cart = D.so.cart.filter(x => x !== i);
      renderSoCart();
    });
  }

  function renderCats() {
    const box = $('#so-cats');
    if (!box) return;
    const allowed = so().category_ids || [];
    const cats = (D.so.categories || []).filter(c => !allowed.length || allowed.includes(Number(c.id)));
    box.innerHTML = (allowed.length ? '' : `<button type="button" class="so-cat${!D.so.cat ? ' on' : ''}" data-cat="0"><i class="fa fa-border-all"></i> All</button>`)
      + cats.map(c => `<button type="button" class="so-cat${Number(c.id) === D.so.cat ? ' on' : ''}" data-cat="${Number(c.id)}">${esc(c.name)}</button>`).join('');
  }

  function renderGrid() {
    const grid = $('#so-grid');
    if (!grid) return;
    const showOut = so().show_out_of_stock;
    const list = D.so.products.filter(p => showOut || stockOf(p) == null || stockOf(p) > 0);
    if (D.so.loading && !list.length) { grid.innerHTML = '<div class="so-empty"><i class="fa fa-spinner fa-spin"></i></div>'; return; }
    if (!list.length) { grid.innerHTML = '<div class="so-empty"><i class="fa fa-box-open"></i><span>No products found</span></div>'; return; }
    grid.innerHTML = list.map(p => {
      const out = stockOf(p) != null && stockOf(p) <= 0;
      const price = priceOf(p);
      const base = baseOf(p);
      const inCart = D.so.cart.find(i => i.id === p.id);
      return `
        <button type="button" class="so-card${out ? ' is-out' : ''}" data-pid="${esc(p.id)}">
          ${inCart ? `<span class="so-card-qty">${esc(inCart.qty)}</span>` : ''}
          <div class="so-card-img">${p.image_url ? `<img src="${esc(p.image_url)}" alt="" loading="lazy">` : '<i class="fa fa-box"></i>'}</div>
          <b>${esc(p.name)}</b>
          <div class="so-card-price">${base > price ? `<s>${esc(money(base))}</s>` : ''}<span>${esc(money(price))}</span></div>
          <span class="so-card-add">${out ? 'Out of stock' : '<i class="fa fa-plus"></i> Add'}</span>
        </button>`;
    }).join('') + (D.so.more ? `<button type="button" class="so-more" id="so-more">${D.so.loading ? '<i class="fa fa-spinner fa-spin"></i>' : 'Show more'}</button>` : '');
  }

  function addSo(p) {
    const stock = stockOf(p);
    const line = D.so.cart.find(i => i.id === p.id);
    if (line) {
      if (stock != null && line.qty >= stock) return;
      line.qty++;
    } else {
      D.so.cart.push({ id: p.id, name: p.name, price: priceOf(p), base: baseOf(p), image: p.image_url || null, qty: 1, stock, product: p });
    }
    renderSoCart(); // redraws the grid too (quantity badges)
  }

  function renderSoCart() {
    const lines = $('#so-lines');
    if (!lines) return;
    lines.innerHTML = D.so.cart.length ? D.so.cart.map(i => `
      <div class="so-line">
        ${i.image ? `<img src="${esc(i.image)}" alt="">` : '<span class="cd-line-ph"><i class="fa fa-box"></i></span>'}
        <div class="so-line-info"><b>${esc(i.name)}</b><small>${esc(money(i.price))}</small></div>
        <div class="so-qty">
          <button type="button" data-act="dec" data-id="${esc(i.id)}"><i class="fa fa-minus"></i></button>
          <span>${esc(i.qty)}</span>
          <button type="button" data-act="inc" data-id="${esc(i.id)}"${i.stock != null && i.qty >= i.stock ? ' disabled' : ''}><i class="fa fa-plus"></i></button>
        </div>
        <button type="button" class="so-del" data-act="del" data-id="${esc(i.id)}" aria-label="Remove"><i class="fa fa-trash"></i></button>
      </div>`).join('') : '<div class="so-cart-empty"><i class="fa fa-hand-pointer"></i><span>Tap a product to add it</span></div>';
    $('#so-total').textContent = money(soTotal());
    $('#so-count').textContent = soCount() ? `(${soCount()})` : '';
    $('#so-checkout').disabled = !D.so.cart.length;
    renderGrid();
  }

  function nextOrderNo() {
    const day = new Date().toISOString().slice(0, 10);
    let n = 1;
    try {
      const saved = JSON.parse(localStorage.getItem('cd_so_counter') || '{}');
      n = saved.day === day ? (saved.n || 0) + 1 : 1;
      localStorage.setItem('cd_so_counter', JSON.stringify({ day, n }));
    } catch (_) {}
    return 'S' + String(n).padStart(3, '0');
  }

  function placeOrder() {
    const s = so();
    const nameEl = $('#so-name');
    const name = (nameEl?.value || '').trim();
    if (s.ask_name && s.require_name && !name) { nameEl?.classList.add('bad'); nameEl?.focus(); return; }
    if (!D.so.cart.length) return;
    D.so.orderNo = nextOrderNo();
    D.so.placedTotal = soTotal();
    toPos({
      type: 'self-order',
      order: {
        no: D.so.orderNo,
        name: name || null,
        total: D.so.placedTotal,
        items: D.so.cart.map(i => ({ id: i.id, qty: i.qty, price: i.price, base: i.base, name: i.name, product: i.product })),
      },
    });
    D.so.cart = [];
    D.so.name = '';
    go('so-placed');
    clearTimeout(D.timer);
    D.timer = setTimeout(() => { if (D.phase === 'so-placed') go('so-start'); }, 3 * 60 * 1000);
  }

  // Nobody touched the screen for a while: ask, then clear the order
  function hideStill() {
    $('#cd-still').hidden = true;
    clearInterval(D.so.still);
    D.so.still = null;
  }

  function watchInactivity() {
    ['pointerdown', 'keydown', 'touchstart'].forEach(ev => document.addEventListener(ev, () => {
      D.so.lastTouch = Date.now();
      if (D.so.still) hideStill();
    }, { passive: true }));
    $('#cd-still-yes').addEventListener('click', hideStill);
    setInterval(() => {
      if (PREVIEW || !D.settings || mode() !== 'self_order' || D.so.still) return;
      if (D.phase !== 'so-shop' && D.phase !== 'so-review') return;
      const idle = (Date.now() - D.so.lastTouch) / 1000;
      if (idle < (so().inactivity_reset || 90)) return;
      if (!D.so.cart.length) { go('so-start'); return; }
      let left = 15;
      $('#cd-still-count').textContent = left;
      $('#cd-still').hidden = false;
      D.so.still = setInterval(() => {
        left--;
        $('#cd-still-count').textContent = left;
        if (left <= 0) { hideStill(); D.so.cart = []; go('so-start'); }
      }, 1000);
    }, 1000);
  }

  // ── Messages ──────────────────────────────────────────────────────────────
  listen(msg => {
    if (!msg || typeof msg !== 'object') return;
    switch (msg.type) {
      case 'config': applyConfig(msg); break;
      case 'cart': if (!D.settings) { D.cart = msg.cart || D.cart; break; } onCart(msg.cart); break;
      case 'sale': if (D.settings && mode() === 'normal') onSale(msg.sale); break;
      case 'ready-order': if (D.settings && mode() === 'normal') onReady(msg.orders); break;
      case 'notice': if (D.settings && mode() === 'normal') onNotice(msg.notice); break;
      case 'so-paid': if (D.settings && mode() === 'self_order') onSale(msg.sale); break;
      case 'show': D.forced = msg.screen || null; if (D.forced === 'so-shop' || D.forced === 'so-review') D.so.cart = msg.soCart || D.so.cart; route(); break;
      case 'products':
        D.so.products = (msg.products || []).filter(sellable);
        D.so.categories = msg.categories || [];
        if ((D.forced || D.phase) === 'so-shop') { renderCats(); renderGrid(); }
        break;
      case 'refresh-products': if (mode() === 'self_order') loadProducts(true); break;
      default: break;
    }
  });

  setInterval(() => {
    document.querySelectorAll('[data-clock]').forEach(el => { el.textContent = clock(); });
    document.querySelectorAll('[data-date]').forEach(el => { el.textContent = dateText(); });
  }, 15000);
  watchInactivity();
  toPos({ type: 'ready' });
})();
