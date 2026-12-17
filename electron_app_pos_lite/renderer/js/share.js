'use strict';

/*
 * Share as QR / WhatsApp (POS Lite). Needs js/qrcode.js (MIT, Kazuhiko Arase) first.
 *
 *  ReceiptQR      QR code printed on POS bills - same settings and rules as the full
 *                 desktop app (receipt_qr_enabled / _source / _custom_url / _mode / _size,
 *                 links from receipt_qr_links). html(qr) for the HTML bill, escpos(qr)
 *                 for main.js _escposQr (the module grid as a '0'/'1' string).
 *  Share.phone()  A customer phone as a WhatsApp number: a leading 0 becomes 94 (Sri Lanka).
 *  Share.whatsapp(phone, text)   Opens WhatsApp (wa.me) with the text, to that number if known.
 *  Share.billText(bill)          A POS bill as WhatsApp text (bold total, items, paid, change).
 *  Share.invoice(inv, opts)      Invoice share window: public link + its QR code, Copy,
 *                                WhatsApp, Email, Save PDF, Mark as sent.
 *
 * Server: POST /invoices/{id}/enable-share (PosInvoiceApiController), GET /customers/{id}.
 * Loaded by pos.html and dashboard.html; navbar.js loads it on demand for the Receipt Layout Editor.
 */
(function () {
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const tr = (k, p) => (typeof t === 'function' ? t(k, p) : k.replace(/\{(\w+)\}/g, (_, n) => (p && n in p ? p[n] : `{${n}}`)));

  // ══ QR codes ═══════════════════════════════════════════════════════════════
  const cache = new Map();
  function matrix(text) {
    if (cache.has(text)) return cache.get(text);
    let qr = null;
    try {
      if (typeof qrcode === 'function') {
        qr = qrcode(0, 'M');
        qr.addData(text);
        qr.make();
      }
    } catch (_) { qr = null; }
    if (cache.size > 20) cache.clear();
    cache.set(text, qr);
    return qr;
  }

  /** PNG data URL (2-module quiet zone, sharp pixels). px: pixels per module. */
  function qrDataUrl(text, px = 6) {
    const qr = matrix(String(text || ''));
    if (!qr) return '';
    const n = qr.getModuleCount();
    const q = 2;
    const cv = document.createElement('canvas');
    cv.width = cv.height = (n + q * 2) * px;
    const ctx = cv.getContext('2d');
    ctx.fillStyle = '#fff';
    ctx.fillRect(0, 0, cv.width, cv.height);
    ctx.fillStyle = '#000';
    for (let r = 0; r < n; r++) for (let c = 0; c < n; c++) {
      if (qr.isDark(r, c)) ctx.fillRect((c + q) * px, (r + q) * px, px, px);
    }
    return cv.toDataURL('image/png');
  }

  // ── Receipt QR (same rules as the full desktop app) ────────────────────────
  function normUrl(v) {
    let url = String(v || '').trim();
    if (!url) return '';
    if (!/^https?:\/\//i.test(url)) url = 'https://' + url.replace(/^\/+/, '');
    try {
      const u = new URL(url);
      return u.hostname.includes('.') || u.hostname === 'localhost' ? url.slice(0, 500) : '';
    } catch (_) { return ''; }
  }
  const shortUrl = (url) => String(url || '').replace(/^https?:\/\//i, '').replace(/\/$/, '');
  const sizeFrom = (s = {}) => {
    const v = parseFloat(s.receipt_qr_size);
    return Number.isFinite(v) ? Math.round(Math.min(200, Math.max(50, v))) : 100;
  };

  /**
   * o: the saved settings, or the layout editor's values over them. links: receipt_qr_links
   * from the settings. Returns { url, showUrl, sizePct } or null when nothing prints.
   */
  function resolve(o = {}, links = o.receipt_qr_links || {}) {
    if (!o.receipt_qr_enabled) return null;
    const src = o.receipt_qr_source || 'profile';
    let url = '';
    if (src === 'custom') url = normUrl(o.receipt_qr_custom_url);
    else if (src === 'ecommerce') url = links.ecommerce_enabled ? (links.ecommerce_url || '') : '';
    else url = links.profile_url || '';
    if (!url) return null;
    return { url, showUrl: (o.receipt_qr_mode || 'qr_url') === 'qr_url', sizePct: sizeFrom(o) };
  }

  // ≈26 mm wide on 80 mm paper at 100 %
  function qrHtml(qr) {
    const src = qr ? qrDataUrl(qr.url) : '';
    if (!src) return '';
    const mm = Math.round(26 * (qr.sizePct || 100) / 100);
    return `<div style="text-align:center;margin:8px 0 2px">
      <img src="${src}" alt="QR code" style="width:${mm}mm;max-width:100%;height:auto;image-rendering:pixelated;display:block;margin:0 auto">
      ${qr.showUrl ? `<div style="font-size:9px;margin-top:2px;word-break:break-all">${esc(shortUrl(qr.url))}</div>` : ''}
    </div>`;
  }

  function qrEscpos(qr) {
    const m = qr ? matrix(qr.url) : null;
    if (!m) return null;
    const n = m.getModuleCount();
    let dark = '';
    for (let r = 0; r < n; r++) for (let c = 0; c < n; c++) dark += m.isDark(r, c) ? '1' : '0';
    return { size: n, dark, text: qr.showUrl ? shortUrl(qr.url) : '', sizePct: qr.sizePct || 100 };
  }

  window.ReceiptQR = { resolve, html: qrHtml, escpos: qrEscpos, dataUrl: qrDataUrl, normUrl, shortUrl, sizeFrom };

  // ══ WhatsApp / email ═══════════════════════════════════════════════════════
  /** WhatsApp number (digits, country code first) or '' when it can not be one. */
  function phone(raw) {
    let s = String(raw || '').trim();
    if (!s) return '';
    const plus = s.startsWith('+');
    s = s.replace(/\D/g, '');
    if (!plus) {
      if (s.startsWith('00')) s = s.slice(2);
      else if (s.startsWith('0')) s = '94' + s.slice(1);        // 0771234567 → 94771234567
      else if (s.length === 9 && s.startsWith('7')) s = '94' + s; // 771234567  → 94771234567
    }
    return s.length >= 8 && s.length <= 15 ? s : '';
  }

  function openUrl(url) {
    if (window.electronAPI?.openExternal) return window.electronAPI.openExternal(url);
    window.open(url, '_blank');
    return null;
  }

  function whatsapp(rawPhone, text) {
    const num = phone(rawPhone);
    return openUrl(`https://wa.me/${num}?text=${encodeURIComponent(text || '')}`);
  }

  function email(to, subject, body) {
    return openUrl(`mailto:${encodeURIComponent(to || '')}?subject=${encodeURIComponent(subject || '')}&body=${encodeURIComponent(body || '')}`);
  }

  async function copy(text) {
    try { await navigator.clipboard.writeText(text); return true; } catch (_) { return false; }
  }

  /**
   * A POS bill as WhatsApp text. bill: { businessName, saleNumber, date, customerName,
   * items: [{ name, qty, line, serial }], subtotal, discount, coupon, total, paidLabel,
   * paid, tendered, change, footer }, money: amount → text.
   */
  function billText(bill, money) {
    const m = (n) => money(Number(n) || 0);
    const qty = (n) => { const v = Number(n) || 0; return Number.isInteger(v) ? String(v) : String(Math.round(v * 1000) / 1000); };
    const out = [];
    if (bill.businessName) out.push(`*${bill.businessName}*`);
    out.push(`${tr('Bill')}: ${bill.saleNumber || '-'}`);
    if (bill.date) out.push(`${tr('Date')}: ${bill.date}`);
    if (bill.customerName) out.push(`${tr('Customer')}: ${bill.customerName}`);
    out.push('');
    for (const it of bill.items || []) {
      out.push(`${it.name} x${qty(it.qty)} - ${m(it.line)}`);
      if (it.serial) out.push(`  S/N: ${it.serial}`);
    }
    out.push('');
    if (Number(bill.subtotal) && Math.abs(Number(bill.subtotal) - Number(bill.total)) > 0.005) out.push(`${tr('Subtotal')}: ${m(bill.subtotal)}`);
    if (Number(bill.discount) > 0.005) out.push(`${tr('Discount')}: -${m(bill.discount)}`);
    if (Number(bill.coupon) > 0.005) out.push(`${tr('Coupon')}: -${m(bill.coupon)}`);
    out.push(`*${tr('Total')}: ${m(bill.total)}*`);
    if (bill.tendered != null) out.push(`${tr('Cash received')}: ${m(bill.tendered)}`);
    else if (bill.paid != null) out.push(`${tr('Paid')}${bill.paidLabel ? ` (${bill.paidLabel})` : ''}: ${m(bill.paid)}`);
    if (Number(bill.change) > 0.005) out.push(`${tr('Change')}: ${m(bill.change)}`);
    if (bill.footer) { out.push(''); out.push(bill.footer); }
    return out.join('\n');
  }

  // ══ Invoice share window ═══════════════════════════════════════════════════
  const css = `
  /* Above the Sales window (200-260), below the confirm dialog (300) */
  .shr-overlay { position:fixed; inset:0; z-index:285; display:flex; align-items:center; justify-content:center; padding:20px; background:rgba(15,23,42,.45); }
  .shr-shell { background:var(--card, #fff); color:var(--text, #1c2130); border-radius:14px; width:min(460px, 94vw); max-height:90vh; display:flex; flex-direction:column; box-shadow:0 20px 50px rgba(0,0,0,.25); overflow:hidden; }
  .shr-head { display:flex; align-items:center; gap:10px; padding:14px 18px; border-bottom:1px solid var(--border, #e6e8ee); }
  .shr-head-icon { width:32px; height:32px; border-radius:9px; display:flex; align-items:center; justify-content:center; background:color-mix(in srgb, var(--accent, #16a34a) 14%, #fff); color:var(--accent, #16a34a); flex-shrink:0; }
  .shr-head h3 { margin:0; font-size:15px; font-weight:700; }
  .shr-head small { display:block; font-size:12px; color:var(--muted, #6b7280); }
  .shr-x { margin-left:auto; border:none; background:none; font-size:17px; color:var(--muted, #6b7280); cursor:pointer; width:30px; height:30px; border-radius:8px; }
  .shr-x:hover { background:#f1f5f9; }
  .shr-body { padding:16px 18px; overflow:auto; display:flex; flex-direction:column; gap:12px; align-items:stretch; }
  .shr-qr { align-self:center; width:180px; height:180px; border:1px solid var(--border, #e6e8ee); border-radius:12px; display:flex; align-items:center; justify-content:center; background:#fff; color:var(--muted, #6b7280); font-size:12.5px; text-align:center; padding:8px; }
  .shr-qr img { width:100%; height:100%; image-rendering:pixelated; }
  .shr-hint { font-size:12px; color:var(--muted, #6b7280); text-align:center; line-height:1.5; }
  .shr-link { display:flex; gap:6px; }
  .shr-link input { flex:1; min-width:0; height:36px; padding:0 10px; border:1px solid var(--border, #d1d5db); border-radius:8px; font-size:12.5px; background:#f8fafc; color:var(--text, #1c2130); }
  .shr-grid { display:grid; grid-template-columns:repeat(3, 1fr); gap:8px; }
  .shr-btn { display:inline-flex; align-items:center; justify-content:center; gap:6px; height:36px; padding:0 12px; border-radius:8px; border:1px solid var(--border, #e6e8ee); background:#fff; color:var(--text, #1c2130); font-size:13px; font-weight:600; cursor:pointer; white-space:nowrap; }
  .shr-btn:hover:not(:disabled) { border-color:var(--accent, #16a34a); color:var(--accent, #16a34a); }
  .shr-btn:disabled { opacity:.5; cursor:not-allowed; }
  .shr-btn.wa { background:#25d366; border-color:#25d366; color:#fff; }
  .shr-btn.wa:hover:not(:disabled) { filter:brightness(.95); color:#fff; }
  .shr-btn.primary { background:var(--accent, #16a34a); border-color:var(--accent, #16a34a); color:#fff; }
  .shr-btn.primary:hover:not(:disabled) { filter:brightness(.95); color:#fff; }
  .shr-phone { font-size:12px; color:var(--muted, #6b7280); text-align:center; }
  .shr-err { font-size:12.5px; color:#b91c1c; background:#fef2f2; border:1px solid #fecaca; border-radius:8px; padding:8px 11px; }
  .shr-foot { display:flex; justify-content:flex-end; gap:8px; padding:12px 18px; border-top:1px solid var(--border, #e6e8ee); }
  `;
  if (!document.getElementById('shr-share-css')) {
    const s = document.createElement('style');
    s.id = 'shr-share-css';
    s.textContent = css;
    document.head.appendChild(s);
  }

  const isOpen = () => !!document.querySelector('.shr-overlay');

  /**
   * opts: { businessName, toast(msg, type), onPdf(), onSent() } - onPdf saves / prints the
   * invoice (js/doc-print.js), onSent marks it sent and refreshes the list.
   */
  function invoice(inv, opts = {}) {
    if (isOpen()) return;
    const toast = opts.toast || (() => {});
    let shareUrl = inv.share_url || null;
    let custPhone = '';
    let custEmail = '';
    let busy = false;

    const el = document.createElement('div');
    el.className = 'shr-overlay';
    el.setAttribute('role', 'dialog');
    el.setAttribute('aria-modal', 'true');
    el.innerHTML = `
      <div class="shr-shell">
        <div class="shr-head">
          <span class="shr-head-icon"><i class="fa-solid fa-share-nodes"></i></span>
          <div><h3>${esc(tr('Share invoice'))}</h3><small>${esc(inv.invoice_number)}${inv.customer_name ? ` · ${esc(inv.customer_name)}` : ''}</small></div>
          <button class="shr-x" type="button" data-act="close" aria-label="${esc(tr('Close'))}"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div class="shr-body">
          <div class="shr-qr" data-r="qr"><span><i class="fa-solid fa-spinner fa-spin"></i> ${esc(tr('Getting the link…'))}</span></div>
          <div class="shr-hint">${esc(tr('The customer can scan this with a phone camera to open the invoice.'))}</div>
          <div class="shr-link">
            <input type="text" readonly data-r="url" value="${esc(shareUrl || '')}" placeholder="${esc(tr('Getting the link…'))}">
            <button type="button" class="shr-btn" data-act="copy" disabled><i class="fa-solid fa-copy"></i> ${esc(tr('Copy'))}</button>
          </div>
          <div class="shr-grid">
            <button type="button" class="shr-btn wa" data-act="wa" disabled><i class="fa-brands fa-whatsapp"></i> WhatsApp</button>
            <button type="button" class="shr-btn" data-act="email" disabled><i class="fa-solid fa-envelope"></i> ${esc(tr('Email'))}</button>
            <button type="button" class="shr-btn" data-act="pdf"${opts.onPdf ? '' : ' disabled'}><i class="fa-solid fa-file-pdf"></i> PDF</button>
          </div>
          <div class="shr-phone" data-r="phone"></div>
          <div class="shr-hint"><i class="fa-solid fa-circle-info"></i> ${esc(tr('Anyone with this link can view the invoice without signing in.'))}</div>
        </div>
        <div class="shr-foot">
          <button type="button" class="shr-btn" data-act="close">${esc(tr('Close'))}</button>
          ${inv.status === 'draft' && opts.onSent ? `<button type="button" class="shr-btn primary" data-act="sent"><i class="fa-solid fa-paper-plane"></i> ${esc(tr('Mark as Sent'))}</button>` : ''}
        </div>
      </div>`;
    document.body.appendChild(el);
    const q = (sel) => el.querySelector(sel);
    const returnFocusTo = document.activeElement;

    function close() {
      if (busy) return;
      window.removeEventListener('keydown', onKey, true);
      el.remove();
      if (returnFocusTo?.focus && returnFocusTo.isConnected) returnFocusTo.focus();
    }
    function onKey(e) {
      if (e.key !== 'Escape') return;
      if (document.querySelector('.zc-backdrop.open')) return;
      e.preventDefault();
      e.stopImmediatePropagation();
      close();
    }
    window.addEventListener('keydown', onKey, true);
    el.addEventListener('mousedown', (e) => { if (e.target === el) close(); });

    const message = () => tr('Hi{name}, please find your invoice {no} here: {url}', {
      name: inv.customer_name ? ` ${inv.customer_name}` : '',
      no: inv.invoice_number,
      url: shareUrl,
    }) + (opts.businessName ? `\n\n${tr('Thank you')} - ${opts.businessName}` : '');

    function showLink() {
      const src = qrDataUrl(shareUrl, 6);
      q('[data-r="qr"]').innerHTML = src ? `<img src="${src}" alt="QR code">` : `<span>${esc(tr('Could not make the QR code.'))}</span>`;
      q('[data-r="url"]').value = shareUrl;
      el.querySelectorAll('[data-act="copy"], [data-act="wa"], [data-act="email"]').forEach((b) => { b.disabled = false; });
    }

    async function load() {
      if (!shareUrl) {
        const res = await API.invoiceEnableShare(inv.id).catch(() => ({ status: 0 }));
        if (!el.isConnected) return;
        if (res.status !== 200 || !res.body?.share_url) {
          q('[data-r="qr"]').innerHTML = `<span style="color:#b91c1c"><i class="fa-solid fa-triangle-exclamation"></i><br>${esc(res.status === 0 ? tr('No internet connection.') : tr('Could not get the share link.'))}</span>`;
          q('[data-r="url"]').placeholder = '';
          return;
        }
        shareUrl = res.body.share_url;
      }
      showLink();
    }

    async function loadCustomer() {
      if (!inv.customer_id) return;
      const res = await API.customer(inv.customer_id).catch(() => null);
      if (!el.isConnected || res?.status !== 200) return;
      const c = res.body?.data || {};
      custPhone = c.phone || '';
      custEmail = c.email || '';
      const num = phone(custPhone);
      q('[data-r="phone"]').innerHTML = num
        ? `<i class="fa-brands fa-whatsapp"></i> ${esc(tr('WhatsApp opens the chat with {phone}', { phone: `+${num}` }))}`
        : esc(tr('No phone number for this customer - WhatsApp asks who to send it to.'));
    }

    el.addEventListener('click', async (e) => {
      const b = e.target.closest('[data-act]');
      if (!b || b.disabled) return;
      const act = b.dataset.act;
      if (act === 'close') { close(); return; }
      if (act === 'copy') {
        if (await copy(shareUrl)) {
          b.innerHTML = `<i class="fa-solid fa-check"></i> ${esc(tr('Copied'))}`;
          setTimeout(() => { if (b.isConnected) b.innerHTML = `<i class="fa-solid fa-copy"></i> ${esc(tr('Copy'))}`; }, 1800);
        } else toast(tr('Could not copy to the clipboard.'), 'error');
        return;
      }
      if (act === 'wa') { whatsapp(custPhone, message()); return; }
      if (act === 'email') {
        email(custEmail, tr('Invoice {no}', { no: inv.invoice_number }), `${message()}\n`);
        return;
      }
      if (act === 'pdf' && opts.onPdf) { opts.onPdf(b); return; }
      if (act === 'sent' && opts.onSent) {
        busy = true;
        b.disabled = true;
        b.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> ${esc(tr('Saving…'))}`;
        const ok = await opts.onSent();
        busy = false;
        if (ok) close();
        else { b.disabled = false; b.innerHTML = `<i class="fa-solid fa-paper-plane"></i> ${esc(tr('Mark as Sent'))}`; }
      }
    });

    load();
    loadCustomer();
  }

  window.Share = { phone, whatsapp, email, copy, billText, invoice, isOpen, qrDataUrl };
})();
