/*
 * Business Profile (account menu → Business Profile).
 *
 * A macOS-style editor for the business's public single page (/{slug}):
 *  - Branding: page name, tagline, about, logo and background photo
 *  - Design: page template and brand colours
 *  - Customise parts: swap the header, hero and footer styles, and the style of each
 *    page block (banners, campaigns, deals, product cards, about, contact, map)
 *    one by one (with options), live previews on desktop and phone
 *  - Page layout: drag the blocks into order and switch each one on or off
 *  - Products: pick which products show, drag to reorder
 *  - Discounts / Sale campaigns: show all running ones or pick which
 *  - Banners: uploaded offer pictures (optional link and date window)
 *  - Contact, social links, opening hours
 *  - Location: address and a Google Maps share link
 *  - Publish & share: publish switch, web address, QR code (PNG / poster), SEO
 *  - Customers: switch customer sign up / sign in on the page (member prices for
 *    signed-in customers), and work through the complaints they send
 *    (new -> in progress -> resolved / closed, with a reply the customer sees)
 *
 * Server: GET/PATCH /business-profile, GET /business-profile/products,
 * GET /business-profile/template-previews, GET /business-profile/part-previews,
 * GET /business-profile/complaints, PATCH /business-profile/complaints/{id}
 * (Modules/Business/routes/api.php). Images upload through the File Manager.
 *
 * Uses globals from app.js / api.js: API, $, escHtml, toast, formatMoney,
 * appConfirm, qrcode (js/qrcode.js).
 */
(function () {
  'use strict';

  const MODAL_ID = 'bp-modal';

  const S = {
    page: null,        // working copy of the page
    saved: null,       // JSON of the last saved page (dirty check)
    products: [],      // picked products, in order
    discounts: [],
    campaigns: [],
    discAuto: true,    // discount_ids === null → every running discount shows
    campAuto: true,
    options: { templates: [], sections: [], parts: [], max_banners: 10, max_products: 60 },
    qr: { color: 'dark', size: 1024 },
    tab: 'branding',   // the section shown on the right (sidebar picks it)
    partTab: 'header', // the part shown in Customise parts
    device: 'desktop', // previews shown as on a computer or a phone
    pageDevice: 'phone', // the whole-page preview beside Customise parts: phone or laptop
    saving: false,
    flash: false,      // show the green "Saved" state on the save button
    flashTimer: null,
    searchSeq: 0,
    customers: { accounts: 0, complaints: {} }, // account count + complaints per status (from the server)
    // Complaints tab: list, or one complaint (`current`) with its customer (`cust`, per complaint id)
    cmp: { list: null, filter: 'open', loading: false, seq: 0, busy: {}, current: null, idx: 0, drafts: {}, editing: {}, cust: {}, thread: {}, timer: null, pendingOpen: null, histTab: 'sales', histOpen: false, saleOpen: {} },
    acct: { list: null, q: '', loading: false, seq: 0, timer: null }, // Customer accounts tab: account holders
  };

  // ── Helpers ───────────────────────────────────────────────────────────────
  const esc = s => escHtml(s ?? '');
  const clone = o => JSON.parse(JSON.stringify(o));
  const strOrNull = v => { v = (v ?? '').toString().trim(); return v === '' ? null : v; };
  const withScheme = v => { v = strOrNull(v); return v && !/^https?:\/\//i.test(v) ? `https://${v}` : v; };
  const money = v => (v === null || v === undefined || v === '') ? '-' : formatMoney(v);
  const newId = () => Math.random().toString(36).slice(2, 12).padEnd(10, '0');
  const SLUG_RE = /^[a-z0-9]+(?:-[a-z0-9]+)*$/;
  const MAP_RE = /^https:\/\/([a-z0-9-]+\.)*(google\.[a-z.]+|goo\.gl|maps\.app\.goo\.gl)\//i;

  function firstError(res, fallback) {
    const errors = res?.body?.errors;
    const first = errors ? Object.values(errors)[0] : null;
    return (Array.isArray(first) ? first[0] : first) || res?.body?.message || fallback;
  }

  function openExternal(url) {
    if (!url) return;
    if (window.electronAPI?.openExternal) window.electronAPI.openExternal(url);
    else window.open(url, '_blank');
  }

  async function copyText(text) {
    try {
      if (window.electronAPI?.copyToClipboard) await window.electronAPI.copyToClipboard(text);
      else await navigator.clipboard.writeText(text);
      toast('Link copied.', 'info');
    } catch { toast('Could not copy the link.', 'error'); }
  }

  // ── Rich text editor (About us, opening hours) ────────────────────────────
  // A small contenteditable editor. The value is stored as basic HTML (bold,
  // italic, underline, headings, lists, links); the server sanitises it again.
  const RTE_TOOLS = [
    ['bold', 'fa-bold', 'Bold (Ctrl+B)'],
    ['italic', 'fa-italic', 'Italic (Ctrl+I)'],
    ['underline', 'fa-underline', 'Underline (Ctrl+U)'],
    ['strikeThrough', 'fa-strikethrough', 'Strikethrough'],
    '|',
    ['h3', 'fa-heading', 'Heading'],
    ['insertUnorderedList', 'fa-list-ul', 'Bulleted list'],
    ['insertOrderedList', 'fa-list-ol', 'Numbered list'],
    ['blockquote', 'fa-quote-left', 'Quote'],
    '|',
    ['link', 'fa-link', 'Add link (Ctrl+K)'],
    ['unlink', 'fa-link-slash', 'Remove link'],
    '|',
    ['removeFormat', 'fa-eraser', 'Clear formatting'],
    ['undo', 'fa-rotate-left', 'Undo (Ctrl+Z)'],
    ['redo', 'fa-rotate-right', 'Redo (Ctrl+Y)'],
  ];
  const RTE_STATE_CMDS = ['bold', 'italic', 'underline', 'strikeThrough', 'insertUnorderedList', 'insertOrderedList'];
  const RTE_TAGS = {
    P: 'p', BR: 'br', B: 'strong', STRONG: 'strong', I: 'em', EM: 'em', U: 'u', S: 's', STRIKE: 's', DEL: 's',
    H1: 'h3', H2: 'h3', H3: 'h3', H4: 'h4', H5: 'h4', H6: 'h4', UL: 'ul', OL: 'ol', LI: 'li', BLOCKQUOTE: 'blockquote', A: 'a',
  };
  const RTE_DROP = new Set(['SCRIPT', 'STYLE', 'TEMPLATE', 'IFRAME', 'OBJECT', 'EMBED', 'HEAD', 'META', 'LINK', 'TITLE', 'NOSCRIPT', 'SVG', 'IMG', 'VIDEO', 'AUDIO', 'CANVAS']);
  const RTE_BLOCKS = 'p,div,ul,ol,li,h1,h2,h3,h4,h5,h6,blockquote,table';
  const isRichHtml = v => /<\/?(p|br|b|strong|i|em|u|s|strike|del|h[1-6]|ul|ol|li|blockquote|a|div|span)\b[^>]*>/i.test(v || '');

  function rteHref(raw) {
    let v = (raw || '').trim();
    if (!v) return null;
    if (/^(https?:|mailto:|tel:)/i.test(v)) return v;
    if (/^[^\s@/]+@[^\s@/]+\.[^\s@/]+$/.test(v)) return `mailto:${v}`;
    if (/^\+?[\d\s()-]{6,}$/.test(v)) return `tel:${v.replace(/[^\d+]/g, '')}`;
    if (/^[a-z][a-z0-9+.-]*:/i.test(v)) return null; // javascript:, data:, file: ...
    return `https://${v.replace(/^\/+/, '')}`;
  }

  /** Keep only the allowed tags (pasted Word / web content, stored values). Output is safe to innerHTML. */
  function rteClean(html) {
    const tpl = document.createElement('template');
    tpl.innerHTML = html || '';
    const walk = node => {
      let out = '';
      node.childNodes.forEach(n => {
        if (n.nodeType === Node.TEXT_NODE) { out += esc(n.nodeValue); return; }
        if (n.nodeType !== Node.ELEMENT_NODE || RTE_DROP.has(n.tagName.toUpperCase())) return;
        const name = n.tagName.toUpperCase();
        let inner = walk(n);
        if (name === 'BR') { out += '<br>'; return; }
        if (name === 'DIV') { out += n.querySelector(RTE_BLOCKS) ? inner : `<p>${inner}</p>`; return; }
        if (name === 'A') { const href = rteHref(n.getAttribute('href')); out += href ? `<a href="${esc(href)}">${inner}</a>` : inner; return; }
        // Pasted spans carry their formatting as inline styles (Google Docs, web pages).
        const st = n.style || {};
        if (name === 'SPAN' || name === 'FONT') {
          if (/^(bold|[6-9]00)$/.test(st.fontWeight || '')) inner = `<strong>${inner}</strong>`;
          if (st.fontStyle === 'italic') inner = `<em>${inner}</em>`;
          if (/underline/.test(st.textDecoration || st.textDecorationLine || '')) inner = `<u>${inner}</u>`;
          if (/line-through/.test(st.textDecoration || st.textDecorationLine || '')) inner = `<s>${inner}</s>`;
        }
        // Google Docs wraps the whole paste in <b style="font-weight:normal">.
        if (name === 'B' && /^(normal|[1-4]00)$/.test(st.fontWeight || '')) { out += inner; return; }
        const tag = RTE_TAGS[name];
        out += tag ? `<${tag}>${inner}</${tag}>` : inner;
      });
      return out;
    };
    return walk(tpl.content).replace(/<(p|h3|h4|li|blockquote|strong|em|u|s)>(\s|&nbsp;)*<\/\1>/g, '');
  }

  /** Plain text (old values, pasted text) as paragraphs and line breaks. */
  const rteFromText = text => (text || '').replace(/\r/g, '').split(/\n{2,}/)
    .filter(s => s.trim() !== '').map(s => `<p>${esc(s.trim()).replace(/\n/g, '<br>')}</p>`).join('');

  const rteHtml = v => !v ? '' : (isRichHtml(v) ? rteClean(v) : rteFromText(v));
  const rteTextLen = body => (body.innerText || '').replace(/\s+/g, ' ').trim().length;

  function richField(key, label, placeholder, max, help = '') {
    return `
        <div class="svc-form-group">
          <label class="svc-form-label">${label}</label>
          <div class="bp-rte" data-bp-rte="${key}" data-max="${max}">
            <div class="bp-rte-bar" role="toolbar" aria-label="${esc(label)} formatting">
              ${RTE_TOOLS.map(t => t === '|' ? '<span class="bp-rte-sep"></span>'
                : `<button type="button" class="bp-rte-btn" data-cmd="${t[0]}" title="${t[2]}" aria-label="${t[2]}"><i class="fa ${t[1]}"></i></button>`).join('')}
            </div>
            <div class="bp-rte-link" hidden>
              <i class="fa fa-link"></i>
              <input type="text" class="svc-form-input" placeholder="https://..., email or phone number" spellcheck="false">
              <button type="button" class="po-btn-primary" data-rte-link="apply">Apply</button>
              <button type="button" class="po-btn-ghost" data-rte-link="cancel">Cancel</button>
            </div>
            <div class="bp-rte-body" contenteditable="true" role="textbox" aria-multiline="true" spellcheck="true" data-placeholder="${esc(placeholder)}">${rteHtml(S.page[key])}</div>
            <div class="bp-rte-foot">
              <small class="bp-help">${help}</small>
              <span class="bp-rte-count"></span>
            </div>
          </div>
        </div>`;
  }

  function bindRichEditors(el) {
    el.querySelectorAll('[data-bp-rte]').forEach(box => {
      const key = box.dataset.bpRte;
      const max = +box.dataset.max || 0;
      const body = box.querySelector('.bp-rte-body');
      const linkRow = box.querySelector('.bp-rte-link');
      const linkInput = linkRow.querySelector('input');
      const counter = box.querySelector('.bp-rte-count');
      let savedRange = null;

      const count = () => {
        const n = rteTextLen(body);
        counter.textContent = `${n.toLocaleString()} / ${max.toLocaleString()}`;
        counter.classList.toggle('over', n > max);
        box.classList.toggle('empty', n === 0 && !body.querySelector('li'));
      };
      const store = () => {
        S.page[key] = rteTextLen(body) === 0 && !body.querySelector('li') ? null : rteClean(body.innerHTML);
        count();
        refreshRteState();
      };
      const exec = (cmd, val = null) => { body.focus(); document.execCommand(cmd, false, val); store(); markDirty(); };
      const block = tag => exec('formatBlock', (document.queryCommandValue('formatBlock') || '').toLowerCase() === tag ? 'p' : tag);
      const anchorAtCaret = () => {
        const sel = window.getSelection();
        const n = sel && sel.rangeCount ? sel.getRangeAt(0).commonAncestorContainer : null;
        const a = n && (n.nodeType === 1 ? n : n.parentElement)?.closest('a');
        return a && body.contains(a) ? a : null;
      };

      const openLink = () => {
        const sel = window.getSelection();
        if (!sel.rangeCount || !body.contains(sel.anchorNode)) { body.focus(); }
        savedRange = sel.rangeCount ? sel.getRangeAt(0).cloneRange() : null;
        linkInput.value = anchorAtCaret()?.getAttribute('href')?.replace(/^(mailto:|tel:)/, '') || '';
        linkRow.hidden = false;
        linkInput.focus();
        linkInput.select();
      };
      const closeLink = () => { linkRow.hidden = true; body.focus(); if (savedRange) { const s = window.getSelection(); s.removeAllRanges(); s.addRange(savedRange); } };
      const applyLink = () => {
        const href = rteHref(linkInput.value);
        if (linkInput.value.trim() && !href) { toast('Use a web address, email or phone number.', 'error'); return; }
        closeLink();
        if (!href) { exec('unlink'); return; }
        const a = anchorAtCaret();
        if (a && window.getSelection().isCollapsed) { a.setAttribute('href', href); store(); markDirty(); return; }
        if (window.getSelection().isCollapsed) exec('insertHTML', `<a href="${esc(href)}">${esc(linkInput.value.trim())}</a>&nbsp;`);
        else exec('createLink', href);
      };

      // Toolbar: mousedown keeps the text selection in the editor.
      box.querySelectorAll('.bp-rte-btn').forEach(b => {
        b.addEventListener('mousedown', e => e.preventDefault());
        b.addEventListener('click', () => {
          const cmd = b.dataset.cmd;
          if (cmd === 'link') openLink();
          else if (cmd === 'h3' || cmd === 'blockquote') block(cmd);
          else if (cmd === 'removeFormat') { exec('removeFormat'); if (/^(h3|h4|blockquote)$/.test((document.queryCommandValue('formatBlock') || '').toLowerCase())) exec('formatBlock', 'p'); }
          else exec(cmd);
        });
      });
      linkRow.querySelector('[data-rte-link="apply"]').addEventListener('click', applyLink);
      linkRow.querySelector('[data-rte-link="cancel"]').addEventListener('click', closeLink);
      linkInput.addEventListener('keydown', e => {
        if (e.key === 'Enter') { e.preventDefault(); applyLink(); }
        if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); closeLink(); }
      });

      body.addEventListener('focus', () => document.execCommand('defaultParagraphSeparator', false, 'p'));
      body.addEventListener('input', () => { store(); });
      body.addEventListener('keydown', e => {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); openLink(); }
      });
      body.addEventListener('paste', e => {
        e.preventDefault();
        const html = e.clipboardData.getData('text/html');
        const text = e.clipboardData.getData('text/plain');
        if (html) exec('insertHTML', rteClean(html.replace(/<!--[\s\S]*?-->/g, '')));
        else if (/\n/.test(text)) exec('insertHTML', rteFromText(text));
        else exec('insertText', text);
      });
      body.addEventListener('drop', e => { if (e.dataTransfer?.files?.length) e.preventDefault(); });
      // Links open in the browser, not inside the app window.
      body.addEventListener('click', e => {
        const a = e.target.closest('a');
        if (a && (e.ctrlKey || e.metaKey)) { e.preventDefault(); openExternal(a.href); }
      });

      count();
    });
  }

  /** Highlight the toolbar buttons that match the formatting at the caret. */
  function refreshRteState() {
    const sel = window.getSelection();
    document.querySelectorAll('.bp-rte').forEach(box => {
      const body = box.querySelector('.bp-rte-body');
      const inside = sel && sel.rangeCount && body.contains(sel.anchorNode);
      const blockTag = inside ? (document.queryCommandValue('formatBlock') || '').toLowerCase() : '';
      box.classList.toggle('focus', !!inside);
      box.querySelectorAll('.bp-rte-btn').forEach(b => {
        const cmd = b.dataset.cmd;
        let on = false;
        if (inside) {
          if (RTE_STATE_CMDS.includes(cmd)) on = document.queryCommandState(cmd);
          else if (cmd === 'h3' || cmd === 'blockquote') on = blockTag === cmd;
          else if (cmd === 'link') { const n = sel.anchorNode; on = !!(n && (n.nodeType === 1 ? n : n.parentElement)?.closest('a')); }
        }
        b.classList.toggle('on', on);
      });
    });
  }
  document.addEventListener('selectionchange', () => { if (isOpen()) refreshRteState(); });

  const sectionMeta = key =>S.options.sections.find(s => s.key === key) || { name: key, icon: 'fa-square', description: '' };

  // ── Window shell ──────────────────────────────────────────────────────────
  function overlay() {
    let el = document.getElementById(MODAL_ID);
    if (!el) {
      el = document.createElement('div');
      el.id = MODAL_ID;
      el.className = 'modal-overlay mac-overlay';
      el.style.display = 'none';
      el.addEventListener('mousedown', e => { if (e.target === el) requestClose(); });
      document.body.appendChild(el);
    }
    return el;
  }

  const isOpen = () => {
    const el = document.getElementById(MODAL_ID);
    return !!el && el.style.display === 'flex' && !el.classList.contains('mac-out');
  };

  function showWindow(html) {
    const el = overlay();
    const wasOpen = isOpen();
    let win = el.querySelector('.mac-window');
    if (wasOpen && win) {
      // Already on screen: swap the contents only. Replacing the .mac-window element
      // would replay its open animation, so the window looked like it closed and reopened.
      const zoomed = win.classList.contains('mac-zoomed');
      win.innerHTML = html;
      if (zoomed) {
        const zb = win.querySelector('[data-mac-zoom]');
        if (zb) { zb.title = 'Exit full screen'; zb.innerHTML = '<i class="fa fa-compress"></i>'; }
      }
    } else {
      el.innerHTML = `<div class="mac-window jt-window bp-window">${html}</div>`;
      win = el.querySelector('.mac-window');
    }
    win.querySelectorAll('[data-mac-close], [data-bp-cancel]').forEach(b => b.addEventListener('click', requestClose));
    if (!wasOpen) {
      el.classList.remove('mac-out');
      el.style.display = 'flex';
      el.classList.remove('mac-in');
      void el.offsetWidth;
      el.classList.add('mac-in');
      document.body.classList.add('bp-open');
    }
    return el;
  }

  function closeWindow() {
    const el = document.getElementById(MODAL_ID);
    if (!el || el.style.display === 'none') return;
    clearTimeout(S.flashTimer);
    S.flash = false;
    el.classList.remove('mac-in');
    el.classList.add('mac-out');
    document.body.classList.remove('bp-open');
    setTimeout(() => {
      if (!el.classList.contains('mac-out')) return;
      el.classList.remove('mac-out');
      el.style.display = 'none';
    }, 190);
  }

  async function requestClose() {
    if (S.saving) return;
    if (isDirty()) {
      const choice = await askUnsaved();
      if (choice === 'cancel') return;
      if (choice === 'save' && !(await save())) return;
    }
    closeWindow();
  }

  // In-window sheet: Save and close / Discard / Keep editing
  function askUnsaved() {
    const win = document.querySelector(`#${MODAL_ID} .mac-window`);
    if (!win) return Promise.resolve('discard');
    win.querySelector('.bp-sheet-wrap')?.remove();
    return new Promise(resolve => {
      const wrap = document.createElement('div');
      wrap.className = 'bp-sheet-wrap';
      wrap.innerHTML = `
        <div class="bp-sheet" role="dialog" aria-modal="true">
          <span class="bp-sheet-icon"><i class="fa fa-floppy-disk"></i></span>
          <h4>Save your changes?</h4>
          <p>You have changes to your business profile that are not saved yet.</p>
          <div class="bp-sheet-btns">
            <button type="button" class="po-btn-primary bp-btn-green" data-choice="save"><i class="fa fa-check"></i> Save and close</button>
            <button type="button" class="po-btn-ghost bp-danger-ghost" data-choice="discard"><i class="fa fa-trash"></i> Discard changes</button>
            <button type="button" class="po-btn-ghost" data-choice="cancel">Keep editing</button>
          </div>
        </div>`;
      const done = choice => {
        document.removeEventListener('keydown', onKey, true);
        wrap.classList.add('out');
        setTimeout(() => wrap.remove(), 140);
        resolve(choice);
      };
      const onKey = e => {
        if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); done('cancel'); }
        else if (e.key === 'Enter') { e.preventDefault(); e.stopPropagation(); done('save'); }
      };
      wrap.addEventListener('mousedown', e => { if (e.target === wrap) done('cancel'); });
      wrap.querySelectorAll('[data-choice]').forEach(b => b.addEventListener('click', () => done(b.dataset.choice)));
      document.addEventListener('keydown', onKey, true);
      win.appendChild(wrap);
      setTimeout(() => wrap.querySelector('[data-choice="save"]')?.focus(), 30);
    });
  }

  function titlebar(sub) {
    return `
      <div class="mac-titlebar">
        <div class="mac-title">
          <span class="mac-title-icon"><i class="fa fa-id-card"></i></span>
          <div style="min-width:0">
            <div class="mac-title-main">Business Profile</div>
            <div class="mac-title-sub" id="bp-title-sub">${sub}</div>
          </div>
        </div>
        <div class="mac-win-btns" style="margin-left:auto">
          <button type="button" class="mac-close-btn" id="bp-preview-btn" title="Preview the page in your browser"><i class="fa fa-eye"></i></button>
          <button type="button" class="mac-close-btn" id="bp-refresh-btn" title="Reload"><i class="fa fa-rotate"></i></button>
          <button type="button" class="mac-close-btn mac-zoom-btn" data-mac-zoom title="Full screen"><i class="fa fa-expand"></i></button>
          <button type="button" class="mac-close-btn" data-mac-close title="Close (Esc)"><i class="fa fa-xmark"></i></button>
        </div>
      </div>`;
  }

  // ── Open / load ───────────────────────────────────────────────────────────
  async function open(tab) {
    $('#tb-profile-menu')?.classList.remove('open');
    if (typeof tab === 'string' && NAV_FLAT.some(n => n[0] === tab)) S.tab = tab;
    showWindow(`${titlebar('Loading...')}
      <div class="bp-loading"><i class="fa fa-spinner fa-spin"></i><span>Loading your business profile...</span></div>`);
    await load();
  }

  async function load() {
    S.cmp.list = null; // complaints load fresh when their tab opens
    S.cmp.loading = false;
    S.cmp.current = null;
    S.cmp.cust = {};
    S.cmp.busy = {};
    S.cmp.thread = {}; // conversations reload too
    S.acct.list = null; // account holders load fresh too
    S.acct.loading = false;
    const res = await API.businessProfile();
    if (res.status !== 200 || !res.body?.data) {
      showWindow(`${titlebar('Could not load')}
        <div class="bp-loading bp-error">
          <i class="fa fa-cloud-exclamation"></i>
          <span>${esc(res.status === 0 ? 'You are offline. The business profile needs an internet connection.' : firstError(res, 'Could not load the business profile.'))}</span>
          <button type="button" class="po-btn-ghost" id="bp-retry"><i class="fa fa-rotate"></i> Try again</button>
        </div>`);
      $('#bp-retry')?.addEventListener('click', open);
      return;
    }
    applyData(res.body.data);
    render();
  }

  function applyData(d) {
    S.page = clone(d.page);
    // Banners are uploaded pictures only; older text-only banners are dropped.
    S.page.banners = (S.page.banners || []).filter(b => b.image_url).map(b => ({ ...b }));
    S.page.social_links = Array.isArray(S.page.social_links) ? {} : (S.page.social_links || {});
    S.page.layout = S.page.layout && !Array.isArray(S.page.layout) ? { ...S.page.layout } : {};
    S.products = d.products || [];
    S.discounts = d.discounts || [];
    S.campaigns = d.campaigns || [];
    S.discAuto = d.page.discount_ids === null || d.page.discount_ids === undefined;
    S.campAuto = d.page.campaign_ids === null || d.page.campaign_ids === undefined;
    S.options = d.options || S.options;
    S.customers = d.customers || S.customers;
    S.page.customer_accounts = d.page.customer_accounts !== false;
    S.saved = JSON.stringify(buildBody());
    syncPill();
  }

  // ── Dirty tracking ────────────────────────────────────────────────────────
  function isDirty() {
    if (!S.page || !S.saved) return false;
    try { return JSON.stringify(buildBody()) !== S.saved; } catch { return true; }
  }

  function markDirty() {
    const note = $('#bp-foot-note');
    if (!note) return;
    const dirty = isDirty();
    note.classList.toggle('dirty', dirty);
    note.innerHTML = dirty
      ? '<i class="fa fa-circle"></i> Unsaved changes<span class="bp-save-keys"> <kbd>Ctrl</kbd>+<kbd>S</kbd> to save</span>'
      : `<i class="fa fa-circle-check"></i> All changes saved${S.page?.is_published ? ' - your page is live' : ''}`;
    syncSaveBtn(dirty);
  }

  // Save button states: idle (nothing to save) / ready / saving (green, animated) / saved (green tick)
  function syncSaveBtn(dirty = isDirty()) {
    const btn = $('#bp-save');
    if (!btn) return;
    let state, html;
    if (S.saving) { state = 'saving'; html = '<span class="bp-save-spin"></span> Saving...'; }
    else if (S.flash && !dirty) { state = 'saved'; html = '<i class="fa fa-circle-check"></i> Saved'; }
    else if (dirty) { state = 'ready'; html = '<i class="fa fa-check"></i> Save changes'; }
    else { state = 'idle'; html = '<i class="fa fa-check"></i> Saved'; }
    if (btn.dataset.state === state) return;
    btn.dataset.state = state;
    btn.className = `po-btn-primary bp-save-btn is-${state}`;
    btn.innerHTML = html;
    btn.disabled = state !== 'ready';
  }

  // ── Main render ───────────────────────────────────────────────────────────
  // Sidebar groups → one section shown at a time on the right.
  const NAV = [
    ['Look', [
      ['branding', 'fa-image', 'Branding', 'Name, logo and background', () => secBranding()],
      ['design', 'fa-palette', 'Template & colours', 'Page design and brand colours', () => secDesign()],
      ['parts', 'fa-puzzle-piece', 'Customise parts', 'Header, footer and block styles', () => secParts()],
    ]],
    ['Content', [
      ['layout', 'fa-layer-group', 'Page layout', 'What shows and in which order', () => secLayout()],
      ['banners', 'fa-rectangle-ad', 'Offer banners', 'Season and sale banners', () => secBanners()],
      ['products', 'fa-box-open', 'Products', 'Products you pick to show', () => secProducts()],
      ['discounts', 'fa-tags', 'Discounts', 'Discounted products shown', () => secDiscounts()],
      ['campaigns', 'fa-bullhorn', 'Sale campaigns', 'Running campaigns shown', () => secCampaigns()],
    ]],
    ['Customers', [
      ['customers', 'fa-user-group', 'Customer accounts', 'Sign up, sign in, member prices', () => secCustomers()],
      ['complaints', 'fa-comment-dots', 'Complaints', 'What customers reported', () => secComplaints()],
    ]],
    ['Reach', [
      ['contact', 'fa-address-card', 'Contact us', 'Phone, email, social, hours', () => secContact()],
      ['location', 'fa-map-location-dot', 'Location', 'Address and Google Maps link', () => secLocation()],
      ['share', 'fa-qrcode', 'Publish & QR code', 'Go live, share and download', () => secShare()],
    ]],
  ];
  const NAV_FLAT = NAV.flatMap(([, items]) => items);

  function goTab(sec) {
    if (!NAV_FLAT.some(n => n[0] === sec)) return;
    const changed = S.tab !== sec;
    S.tab = sec;
    render();
    if (changed) { const c = $('#bp-content'); if (c) c.scrollTop = 0; }
  }

  function tabPager() {
    const i = NAV_FLAT.findIndex(n => n[0] === S.tab);
    const prev = NAV_FLAT[i - 1];
    const next = NAV_FLAT[i + 1];
    return `
      <div class="bp-pager">
        ${prev ? `<button type="button" class="po-btn-ghost" data-bp-tab="${prev[0]}"><i class="fa fa-chevron-left"></i> ${prev[2]}</button>` : '<span></span>'}
        ${next ? `<button type="button" class="po-btn-ghost" data-bp-tab="${next[0]}">${next[2]} <i class="fa fa-chevron-right"></i></button>` : ''}
      </div>`;
  }

  function render() {
    const p = S.page;
    const scroll = $('#bp-content')?.scrollTop || 0;
    // The sidebar is redrawn too - remember where it was so picking a tab low in the list doesn't jump it back to the top
    const sideScroll = document.querySelector('.bp-window .crm-rep-side-scroll')?.scrollTop || 0;
    const current = NAV_FLAT.find(n => n[0] === S.tab) || NAV_FLAT[0];
    S.tab = current[0];
    const el = showWindow(`${titlebar(subtitle())}
      <div class="mac-split">
        <aside class="mac-sidebar crm-rep-side jt-side">
          <div class="crm-rep-side-scroll">
            <div class="bp-side-card">
              <div class="bp-side-logo">${p.logo_url ? `<img src="${esc(p.logo_url)}" alt="">` : `<span>${esc((p.title || '?').slice(0, 1).toUpperCase())}</span>`}</div>
              <div style="min-width:0">
                <b>${esc(p.title || 'Your business')}</b>
                <small><span class="bp-dot ${p.is_published ? 'on' : ''}"></span>${p.is_published ? 'Published' : 'Draft - not public yet'}</small>
              </div>
            </div>
            ${NAV.map(([group, items]) => `
            <div class="crm-rep-side-title">${group}</div>
            <div class="crm-rep-groups">
              ${items.map(([sec, icon, title, sub]) => navItem(sec, icon, title, sub, sec === S.tab)).join('')}
            </div>`).join('')}
          </div>
        </aside>
        <div class="mac-detail jt-content bp-content" id="bp-content">
          <div class="svc-form-alert" id="bp-alert" style="display:none"></div>
          ${current[4]()}
          ${tabPager()}
        </div>
      </div>
      <div class="po-aim-footer mac-footer jt-footer">
        <span class="jt-foot-note bp-foot-note" id="bp-foot-note"></span>
        <button type="button" class="po-btn-ghost" data-bp-cancel>Close</button>
        <button type="button" class="po-btn-primary bp-save-btn" id="bp-save" title="Save (Ctrl+S)"><i class="fa fa-check"></i> Save changes</button>
      </div>`);

    bindAll(el);
    el.querySelectorAll('.jt-nav-item, [data-bp-tab]').forEach(b => b.addEventListener('click', () => {
      // "Change style" on a Page layout row opens Customise parts on that block's part
      if (b.dataset.bpPartGo) S.partTab = b.dataset.bpPartGo;
      goTab(b.dataset.sec || b.dataset.bpTab);
    }));
    $('#bp-content').scrollTop = scroll;
    const side = el.querySelector('.crm-rep-side-scroll');
    if (side) {
      side.scrollTop = sideScroll;
      // Pager buttons can pick a tab that is off screen in the sidebar - bring it into view without jumping
      side.querySelector('.jt-nav-item.active')?.scrollIntoView({ block: 'nearest', inline: 'center' }); // on phones the tabs are a sideways strip
    }
    markDirty();
    mountLivePreviews(el);
  }

  function subtitle() {
    const p = S.page;
    return `${p.is_published ? '<span class="bp-live-pill"><i class="fa fa-circle"></i> Live</span>' : '<span class="bp-live-pill draft">Draft</span>'} ${esc((p.url || '').replace(/^https?:\/\//, ''))}`;
  }

  function navItem(sec, icon, title, sub, active = false) {
    // Complaints that still need the owner show as a count on their tab
    const open = sec === 'complaints' ? (S.customers.complaints?.open || 0) : 0;
    return `
      <button type="button" class="crm-rep-group-btn jt-nav-item${active ? ' active' : ''}" data-sec="${sec}">
        <i class="fa ${icon}"></i>
        <span style="min-width:0;flex:1">${title}<small>${sub}</small></span>
        ${open ? `<span class="bp-nav-badge" title="${open} open">${open > 99 ? '99+' : open}</span>` : ''}
      </button>`;
  }

  function secHead(icon, title, sub, extra = '') {
    return `
      <div class="jt-sec-head">
        <span class="jt-sec-icon"><i class="fa ${icon}"></i></span>
        <div style="flex:1;min-width:0"><h4>${title}</h4><p>${sub}</p></div>
        ${extra}
      </div>`;
  }

  // ── Sections: Branding ────────────────────────────────────────────────────
  function imagePicker(kind, url, label, hint) {
    return `
      <div class="bp-img-pick ${kind === 'background' ? 'wide' : ''}">
        <div class="bp-img-box" id="bp-${kind}-box">
          ${url ? `<img src="${esc(url)}" alt="">` : `<span><i class="fa ${kind === 'logo' ? 'fa-store' : 'fa-panorama'}"></i>${hint}</span>`}
        </div>
        <div class="bp-img-actions">
          <b>${label}</b>
          <small>${kind === 'logo' ? 'Square PNG or JPG, at least 256 x 256.' : 'Wide photo of your shop or products, at least 1600 x 600.'}</small>
          <span>
            <button type="button" class="po-btn-ghost" data-bp-upload="${kind}"><i class="fa fa-upload"></i> ${url ? 'Change' : 'Upload'}</button>
            ${url ? `<button type="button" class="po-btn-ghost bp-danger-ghost" data-bp-remove="${kind}"><i class="fa fa-trash"></i> Remove</button>` : ''}
          </span>
        </div>
      </div>`;
  }

  function secBranding() {
    const p = S.page;
    return `
      <section class="jt-sec" data-sec="branding">
        ${secHead('fa-image', 'Branding', 'How your business is introduced at the top of the page.')}
        <div class="job-grid-2">
          ${imagePicker('logo', p.logo_url, 'Logo', 'No logo')}
          ${imagePicker('background', p.background_url, 'Background photo', 'No photo - your brand colour is used')}
        </div>
        <div class="job-grid-2">
          <div class="svc-form-group">
            <label class="svc-form-label">Business name on the page <span class="job-req">*</span></label>
            <input type="text" class="svc-form-input" data-bp="title" maxlength="150" value="${esc(p.title)}">
          </div>
          <div class="svc-form-group">
            <label class="svc-form-label">Tagline</label>
            <input type="text" class="svc-form-input" data-bp="tagline" maxlength="200" placeholder="e.g. Quality clothing for the whole family" value="${esc(p.tagline)}">
          </div>
        </div>
        ${richField('about', 'About us', 'Tell customers who you are, what you sell and why they should visit.', 5000,
          '<i class="fa fa-circle-info"></i> Select text and use the toolbar to make it bold, add headings, lists or links.')}
      </section>`;
  }

  // ── Sections: Design ──────────────────────────────────────────────────────
  // Colour slots on the page. `auto` slots may be left empty: the template's own colour is used.
  const COLOR_SLOTS = [
    { key: 'primary_color', name: 'Main colour', hint: 'Header, headings and prices', def: '#2563eb' },
    { key: 'accent_color', name: 'Highlight colour', hint: 'Buttons, badges and accents', def: '#f59e0b' },
    { key: 'background_color', name: 'Page background', hint: 'Behind all the blocks', auto: true },
    { key: 'text_color', name: 'Text colour', hint: 'Headings and body text', auto: true },
  ];

  // Palette: one row of greys, then light → dark rows of 12 hues.
  const PALETTE = [
    ['#ffffff', '#f8fafc', '#f1f5f9', '#e2e8f0', '#cbd5e1', '#94a3b8', '#64748b', '#475569', '#334155', '#1e293b', '#0f172a', '#000000'],
    ['#fecaca', '#fed7aa', '#fde68a', '#fef08a', '#d9f99d', '#bbf7d0', '#99f6e4', '#a5f3fc', '#bfdbfe', '#c7d2fe', '#ddd6fe', '#fbcfe8'],
    ['#f87171', '#fb923c', '#fbbf24', '#facc15', '#a3e635', '#4ade80', '#2dd4bf', '#22d3ee', '#60a5fa', '#818cf8', '#a78bfa', '#f472b6'],
    ['#dc2626', '#ea580c', '#d97706', '#ca8a04', '#65a30d', '#16a34a', '#0d9488', '#0891b2', '#2563eb', '#4f46e5', '#7c3aed', '#db2777'],
    ['#991b1b', '#9a3412', '#92400e', '#854d0e', '#3f6212', '#166534', '#115e59', '#155e75', '#1e40af', '#3730a3', '#5b21b6', '#9d174d'],
  ];

  // Ready-made colour sets: main, highlight, background, text (null = template default)
  const THEMES = [
    ['Ocean', '#2563eb', '#f59e0b', null, null],
    ['Forest', '#166534', '#a3e635', '#f6faf4', '#14281d'],
    ['Sunset', '#ea580c', '#db2777', '#fff7ed', '#431407'],
    ['Royal', '#4f46e5', '#fbbf24', '#f5f3ff', '#1e1b4b'],
    ['Midnight', '#6366f1', '#22d3ee', '#0f172a', '#e2e8f0'],
    ['Rose', '#be185d', '#fb7185', '#fff1f2', '#4c0519'],
    ['Earth', '#92400e', '#65a30d', '#faf7f2', '#292524'],
    ['Mint', '#0d9488', '#f97316', '#f0fdfa', '#134e4a'],
    ['Mono', '#111827', '#6b7280', '#ffffff', '#111827'],
    ['Night market', '#f59e0b', '#ef4444', '#18181b', '#fafafa'],
  ];

  // Each template's own page background / text, for the preview when those are on Auto
  const TPL_COLORS = {
    studio: ['#ffffff', '#1d1d1f'], minimal: ['#ffffff', '#111111'], tech: ['#07090e', '#e6ebf2'],
    modern: ['#f6f7fb', '#0f172a'], elegant: ['#f8f4ee', '#2a2420'], bold: ['#0a0a0a', '#fafafa'],
    fresh: ['#fff8ee', '#1f2937'], catalog: ['#f4f5f7', '#111827'], luxe: ['#0c0b0a', '#f3ede2'],
    organic: ['#f3efe6', '#2f3a2f'], boutique: ['#fbf6f3', '#1c1917'], market: ['#f3f4f6', '#111827'],
    editorial: ['#f7f5f0', '#141414'], pharmacy: ['#f3f8fb', '#0f2a3d'], hardware: ['#f1f0ed', '#1a1a1a'],
    mobile: ['#f4f5fb', '#0b1020'], electro: ['#eef2f7', '#0f172a'], bistro: ['#f6efe3', '#2b1d14'],
    auto: ['#0f1115', '#e8eaee'], chic: ['#ffffff', '#111111'], agency: ['#ffffff', '#1f1f2e'],
    kids: ['#fffdf8', '#1d1b33'], interior: ['#ffffff', '#1b1b1b'], handmade: ['#ffffff', '#1f2340'],
    cellar: ['#0e0e10', '#efe9e1'], gallery: ['#ffffff', '#161616'],
  };

  const HEX_RE = /^#[0-9a-f]{6}$/i;
  const isDarkHex = hex => {
    const h = (hex || '').replace('#', '');
    if (h.length !== 6) return false;
    const [r, g, b] = [0, 2, 4].map(i => parseInt(h.slice(i, i + 2), 16));
    return (0.299 * r + 0.587 * g + 0.114 * b) < 140;
  };

  // The colours the page will actually use (same rules as public-page.blade.php)
  function effColors() {
    const p = S.page;
    const [tBg, tText] = TPL_COLORS[p.template] || TPL_COLORS.modern;
    const bg = p.background_color || tBg;
    const text = p.text_color || (p.background_color ? (isDarkHex(bg) ? '#f4f4f5' : '#111827') : tText);
    return { primary: p.primary_color || '#2563eb', accent: p.accent_color || '#f59e0b', bg, text };
  }

  function colorVars() {
    const c = effColors();
    return `--bp-primary:${c.primary};--bp-accent:${c.accent};--bp-bg:${c.bg};--bp-text:${c.text}`;
  }

  // ── Live previews ─────────────────────────────────────────────────────────
  // Each card shows the real page, rendered by the server with the editor's current
  // (even unsaved) design, scaled down - so the thumbnail is exactly what visitors see.
  // Kinds: 'tpl' (every template), 'header' / 'hero' / 'card' / 'footer' (every
  // variant of that part) and 'page' (the whole page, for the phone preview).
  const LIVE = { cache: {}, ro: null, io: null };
  const LIVE_W = { desktop: 1280, phone: 390 }; // page widths the previews are rendered at
  const LIVE_FIELDS = ['primary_color', 'accent_color', 'background_color', 'text_color', 'title', 'tagline', 'logo_url', 'background_url'];
  // Every swappable part the server offers (header, hero, footer and the block parts)
  const partKeys = () => (S.options.parts || []).map(pt => pt.key);

  // `device` fixes the width (the phone preview); otherwise the Desktop / Phone switch decides
  function liveBox(kind, variant, device = '') {
    return `
      <div class="bp-live" data-bp-live="${esc(kind)}" data-bp-variant="${esc(variant)}"${device ? ` data-device="${device}"` : ''} aria-hidden="true">
        <div class="bp-live-skel"><i class="fa fa-spinner fa-spin"></i></div>
      </div>`;
  }

  const boxDevice = box => box.dataset.device || S.device;

  // Page blocks (campaigns, deals, about...) show at a narrower desktop width - still above the
  // phone breakpoint (860px) - so their content is bigger and fills the small card evenly
  const LIVE_BLOCK_W = 960;
  function liveWidth(box) {
    const device = boxDevice(box);
    if (device === 'phone') return LIVE_W.phone;
    const pt = (S.options.parts || []).find(x => x.key === box.dataset.bpLive);
    return pt && pt.group === 'blocks' ? LIVE_BLOCK_W : LIVE_W.desktop;
  }

  function liveParams(kind) {
    const p = S.page;
    const params = Object.fromEntries(LIVE_FIELDS.map(k => [k, p[k] || '']));
    const layout = { ...(p.layout || {}) };
    // Template thumbnails show each template's own parts - only the options apply
    if (kind === 'tpl') partKeys().forEach(k => delete layout[k]);
    else { params.part = kind; params.template = p.template; }
    params.layout = JSON.stringify(layout);
    return params;
  }

  function sizeLiveFrame(box, frame) {
    const w = box.clientWidth, h = box.clientHeight;
    if (!w) return;
    const W = liveWidth(box);
    const scale = w / W;
    frame.style.width = `${W}px`;
    frame.style.height = `${Math.ceil(h / scale)}px`;
    frame.style.transform = `scale(${scale})`;
  }

  // Put the preview page into one card. Shown at once - pictures fill in as they arrive.
  function paintLive(box) {
    const c = LIVE.cache[box.dataset.bpLive];
    const html = c?.pages?.[box.dataset.bpVariant];
    const ver = `${c?.key}|${boxDevice(box)}`;
    if (!html || box.dataset.ver === ver || !box.isConnected) return;
    box.dataset.ver = ver;
    box.classList.remove('err');
    const old = [...box.querySelectorAll('.bp-live-frame')];
    const frame = document.createElement('iframe');
    frame.className = 'bp-live-frame on';
    frame.setAttribute('sandbox', '');          // no scripts, no leaving the page
    frame.setAttribute('tabindex', '-1');
    // In a srcdoc frame "#account" / "#products" would resolve against the app's own URL and
    // load the app inside the frame - this base keeps them as jumps within the preview, so the
    // menu links and the Sign in button work (CSS :target, no scripts needed).
    frame.srcdoc = html.replace(/<head([^>]*)>/i, '<head$1><base href="about:srcdoc">');
    box.appendChild(frame);
    sizeLiveFrame(box, frame);
    LIVE.ro.observe(box);
    // Keep the older preview underneath for a moment so a colour change does not flash
    setTimeout(() => { old.forEach(f => f.remove()); box.querySelector('.bp-live-skel')?.remove(); }, old.length ? 300 : 150);
  }

  function fillLive(boxes) {
    if (!LIVE.ro) {
      LIVE.ro = new ResizeObserver(entries => entries.forEach(e => {
        e.target.querySelectorAll('.bp-live-frame').forEach(f => sizeLiveFrame(e.target, f));
      }));
    }
    // Only cards on screen (or about to be) get a page - the rest wait until scrolled to
    if (!LIVE.io) {
      LIVE.io = new IntersectionObserver(entries => entries.forEach(e => {
        if (e.isIntersecting) paintLive(e.target);
      }), { rootMargin: '300px 0px' });
    }
    boxes.forEach(box => {
      if (!LIVE.cache[box.dataset.bpLive]?.pages) return;
      LIVE.io.unobserve(box);
      LIVE.io.observe(box); // fires right away for visible cards
    });
  }

  function mountLivePreviews(root) {
    const boxes = [...root.querySelectorAll('[data-bp-live]')];
    if (!boxes.length || !S.page) return;
    LIVE.io?.disconnect(); // the window was redrawn - the old cards are gone
    fillLive(boxes); // show the last previews straight away
    [...new Set(boxes.map(b => b.dataset.bpLive))].forEach(loadLive);
  }

  function loadLive(kind) {
    const c = LIVE.cache[kind] || (LIVE.cache[kind] = { key: null, pages: null, pending: null, timer: null });
    const params = liveParams(kind);
    const key = JSON.stringify(params);
    if ((c.key === key && c.pages) || c.pending === key) return;
    clearTimeout(c.timer);
    // Short wait so quick colour clicks only fetch once
    c.timer = setTimeout(async () => {
      c.pending = key;
      const res = await (kind === 'tpl' ? API.businessProfileTemplatePreviews(params) : API.businessProfilePartPreviews(params));
      if (c.pending !== key) return; // a newer request is on its way
      c.pending = null;
      const live = [...document.querySelectorAll(`[data-bp-live="${kind}"]`)];
      if (res.status !== 200 || !res.body?.data?.pages) {
        live.forEach(b => {
          if (b.querySelector('.bp-live-frame')) return;
          b.classList.add('err');
          const s = b.querySelector('.bp-live-skel');
          if (s) s.innerHTML = '<i class="fa fa-image"></i><span>Preview not available</span>';
        });
        return;
      }
      c.key = key;
      c.pages = res.body.data.pages;
      fillLive(live);
    }, c.pages ? 350 : 0);
  }

  function deviceSwitch() {
    return `
      <div class="crm-rep-ranges bp-seg bp-device" role="group" aria-label="Preview on">
        <button type="button" data-bp-device="desktop" class="${S.device === 'desktop' ? 'active' : ''}"><i class="fa fa-desktop"></i> Desktop</button>
        <button type="button" data-bp-device="phone" class="${S.device === 'phone' ? 'active' : ''}"><i class="fa fa-mobile-screen"></i> Phone</button>
      </div>`;
  }

  // The whole page beside Customise parts, in a phone or a laptop frame
  function pagePreview() {
    const laptop = S.pageDevice === 'laptop';
    const seg = `
      <div class="crm-rep-ranges bp-seg bp-page-device" role="group" aria-label="Page preview on">
        <button type="button" data-bp-page-device="phone" class="${laptop ? '' : 'active'}"><i class="fa fa-mobile-screen"></i> Phone</button>
        <button type="button" data-bp-page-device="laptop" class="${laptop ? 'active' : ''}"><i class="fa fa-laptop"></i> Laptop</button>
      </div>`;
    if (laptop) {
      return `
        <aside class="bp-phone bp-laptop" aria-label="Laptop preview">
          ${seg}
          <div class="bp-laptop-lid">
            <span class="bp-laptop-cam"></span>
            ${liveBox('page', 'page', 'desktop')}
          </div>
          <div class="bp-laptop-base"><span></span></div>
          <small><i class="fa fa-laptop"></i> How your page looks on a laptop or desktop. Scroll inside it to see the whole page.</small>
        </aside>`;
    }
    return `
      <aside class="bp-phone" aria-label="Phone preview">
        ${seg}
        <div class="bp-phone-frame">
          <span class="bp-phone-notch"></span>
          ${liveBox('page', 'page', 'phone')}
        </div>
        <small><i class="fa fa-mobile-screen"></i> How your page looks on a phone. Scroll inside it and tap the menu.</small>
      </aside>`;
  }

  function colorSlot(slot) {
    const val = S.page[slot.key] || null;
    const shown = val || slot.def || null;
    return `
      <div class="bp-cslot" data-slot="${slot.key}">
        <button type="button" class="bp-cslot-btn" data-bp-cslot="${slot.key}">
          <span class="bp-cslot-sw${shown ? '' : ' auto'}" style="${shown ? `--c:${esc(shown)}` : ''}"></span>
          <span class="bp-cslot-txt"><b>${slot.name}</b><small>${shown ? esc(shown.toUpperCase()) : 'Auto - from template'}</small></span>
          <i class="fa fa-chevron-down"></i>
        </button>
        <div class="bp-cpop">
          <div class="bp-cpop-head"><b>${slot.name}</b><small>${slot.hint}</small></div>
          <div class="bp-cpop-grid">
            ${PALETTE.map(row => row.map(hex => `<button type="button" class="bp-csw${val && val.toLowerCase() === hex ? ' on' : ''}" data-bp-cset="${slot.key}" data-hex="${hex}" style="--c:${hex}" title="${hex.toUpperCase()}"></button>`).join('')).join('')}
          </div>
          <div class="bp-cpop-foot">
            <label class="bp-cpop-custom" title="Pick any colour">
              <input type="color" data-bp-cnative="${slot.key}" value="${esc(shown || '#ffffff')}">
              <i class="fa fa-eye-dropper"></i> More colours
            </label>
            <input type="text" class="svc-form-input bp-cpop-hex" data-bp-chex="${slot.key}" maxlength="7" spellcheck="false" placeholder="#RRGGBB" value="${esc((val || '').toUpperCase())}">
            ${slot.auto ? `<button type="button" class="po-btn-ghost bp-cpop-auto${val ? '' : ' on'}" data-bp-cauto="${slot.key}" title="Use the template's own colour">Auto</button>` : ''}
          </div>
        </div>
      </div>`;
  }

  function colorPreview() {
    const p = S.page;
    return `
      <div class="bp-cprev" aria-hidden="true">
        <div class="bp-cprev-hero">
          <span class="bp-cprev-logo">${p.logo_url ? `<img src="${esc(p.logo_url)}" alt="">` : esc((p.title || '?').slice(0, 1).toUpperCase())}</span>
          <span><b>${esc(p.title || 'Your business')}</b><small>${esc(p.tagline || 'Your tagline here')}</small></span>
        </div>
        <div class="bp-cprev-body">
          <b class="bp-cprev-h">Our products</b>
          <div class="bp-cprev-cards">
            ${['Item one', 'Item two', 'Item three'].map((n, i) => `
              <span class="bp-cprev-card"><i></i><em>${n}</em><strong>${i === 1 ? '<s>1,500</s> ' : ''}1,250</strong></span>`).join('')}
          </div>
          <span class="bp-cprev-btn">Call us</span>
        </div>
      </div>`;
  }

  function secDesign() {
    const p = S.page;
    const themeOn = t => (p.primary_color || '').toLowerCase() === t[1] && (p.accent_color || '').toLowerCase() === t[2]
      && (p.background_color || null) === t[3] && (p.text_color || null) === t[4];
    return `
      <section class="jt-sec bp-design" data-sec="design" style="${colorVars()}">
        ${secHead('fa-palette', 'Page template', 'Pick a page design. You can switch any time - your content stays the same. Then fine-tune each part in Customise parts.', deviceSwitch())}
        ${(S.options.industries || []).length ? `
        <div class="bp-tpl-filter" role="tablist">
          ${[{ key: 'all', name: 'All designs' }, ...S.options.industries].map(ind => {
            const n = ind.key === 'all' ? S.options.templates.length : S.options.templates.filter(t => (t.for || []).includes(ind.key)).length;
            return `<button type="button" class="bp-tpl-chip${(S.tplFilter || 'all') === ind.key ? ' on' : ''}" data-bp-tplfilter="${esc(ind.key)}">${esc(ind.name)} <small>${n}</small></button>`;
          }).join('')}
        </div>` : ''}
        <div class="bp-tpl-grid is-${S.device}${p.background_color ? ' custom-bg' : ''}">
          ${S.options.templates.filter(t => (S.tplFilter || 'all') === 'all' || (t.for || []).includes(S.tplFilter)).map(t => `
            <button type="button" class="bp-tpl${p.template === t.key ? ' active' : ''}" data-bp-template="${esc(t.key)}">
              ${liveBox('tpl', t.key)}
              <b>${esc(t.name)}${p.template === t.key ? ' <i class="fa fa-circle-check"></i>' : ''}</b>
              <small>${esc(t.description)}</small>
            </button>`).join('')}
        </div>
      </section>

      <section class="jt-sec bp-design" data-sec="design-colors" style="${colorVars()}">
        ${secHead('fa-droplet', 'Colours', 'Pick from the palette, or tap More colours for any shade. Background and text can stay on Auto to use the template colours.')}
        <div class="bp-colors-wrap">
          <div class="bp-colors-left">
            <div class="bp-cslots">${COLOR_SLOTS.map(colorSlot).join('')}</div>
            <div class="svc-form-label">Colour themes</div>
            <div class="bp-themes">
              ${THEMES.map(t => `
                <button type="button" class="bp-theme${themeOn(t) ? ' on' : ''}" data-bp-theme="${esc(t[0])}"
                  style="--t-p:${t[1]};--t-a:${t[2]};--t-bg:${t[3] || '#f5f6fa'};--t-tx:${t[4] || '#111827'}">
                  <span class="bp-theme-art"><i></i><i></i><em>Aa</em></span>
                  <small>${esc(t[0])}</small>
                </button>`).join('')}
            </div>
          </div>
          <div class="bp-colors-right">
            <div class="svc-form-label">Preview</div>
            ${colorPreview()}
          </div>
        </div>
      </section>`;
  }

  // ── Sections: Customise parts (header, hero, product cards, footer) ──────
  const tplParts = key => (S.options.templates.find(t => t.key === key) || {}).parts || {};
  const partMeta = key => (S.options.parts || []).find(x => x.key === key);

  // The part / option value in effect: the owner's choice, else the template's part, else the option default
  function layoutVal(key, def) {
    const v = (S.page.layout || {})[key];
    if (v !== undefined && v !== null) return v;
    const pt = partMeta(key);
    if (pt) return tplParts(S.page.template)[key] ?? pt.default ?? def;
    return def;
  }

  // The part that styles a page block (e.g. discounts -> Deals), for the Page layout rows
  const partForSection = key => (S.options.parts || []).find(pt => (pt.sections || []).includes(key));

  function partTabBtn(pt, active) {
    const v = (pt.variants || []).find(x => x.key === layoutVal(pt.key));
    return `
      <button type="button" role="tab" class="bp-part-tab${pt.key === active ? ' on' : ''}" data-bp-part="${esc(pt.key)}">
        <i class="fa ${esc(pt.icon)}"></i>
        <span><b>${esc(pt.name)}</b><small>${esc(v ? v.name : '')}</small></span>
      </button>`;
  }

  function partOption(o) {
    const val = layoutVal(o.key, o.default);
    if (o.type === 'bool') {
      return `
        <label class="jt-toggle-row bp-opt">
          <span><b>${esc(o.name)}</b></span>
          <input type="checkbox" class="mac-switch" data-bp-opt="${esc(o.key)}"${val ? ' checked' : ''}>
        </label>`;
    }
    return `
      <div class="jt-toggle-row bp-opt">
        <span><b>${esc(o.name)}</b></span>
        <div class="crm-rep-ranges bp-seg" role="group" aria-label="${esc(o.name)}">
          ${(o.choices || []).map(c => `<button type="button" data-bp-opt-set="${esc(o.key)}" data-val="${esc(c.key)}" class="${String(val) === c.key ? 'active' : ''}">${esc(c.name)}</button>`).join('')}
        </div>
      </div>`;
  }

  function secParts() {
    const parts = S.options.parts || [];
    if (!parts.length) {
      return `<section class="jt-sec" data-sec="parts">${secHead('fa-puzzle-piece', 'Customise parts', 'Update the server to customise the parts of your page.')}</section>`;
    }
    const part = partMeta(S.partTab) || parts[0];
    S.partTab = part.key;
    const current = layoutVal(part.key);
    const tplDefault = tplParts(S.page.template)[part.key];
    const custom = parts.some(pt => layoutVal(pt.key) !== (tplParts(S.page.template)[pt.key] ?? pt.default));
    // Older servers send no groups - then every part shows in one row
    const groups = [['frame', 'Top and bottom of the page'], ['blocks', 'Page blocks'], ['account', 'Customer sign in']]
      .map(([g, label]) => [label, parts.filter(pt => (pt.group || 'frame') === g)])
      .filter(([, list]) => list.length);
    const tplName = (S.options.templates.find(t => t.key === S.page.template) || {}).name || 'template';
    return `
      <section class="jt-sec bp-parts" data-sec="parts">
        ${secHead('fa-puzzle-piece', 'Customise parts', `Pick a style for each part of your page. Your ${esc(tplName)} colours and fonts stay the same, and every style works on phones.`,
          custom ? `<button type="button" class="po-btn-ghost" id="bp-parts-reset" title="Use the parts of the ${esc(tplName)} template again"><i class="fa fa-rotate-left"></i> Template parts</button>` : '')}
        <div class="bp-parts-wrap is-${S.pageDevice}">
          <div class="bp-parts-main">
            ${groups.map(([label, list]) => `
              <div class="bp-part-group">
                ${groups.length > 1 ? `<div class="bp-part-group-label">${esc(label)}</div>` : ''}
                <div class="bp-part-tabs" role="tablist">${list.map(pt => partTabBtn(pt, part.key)).join('')}</div>
              </div>`).join('')}
            <div class="bp-part-bar">
              <span class="bp-help"><i class="fa fa-circle-info"></i> ${esc(part.description)} - tap a style to use it.</span>
              ${deviceSwitch()}
            </div>
            <div class="bp-var-grid is-${S.device}" data-part="${esc(part.key)}">
              ${(part.variants || []).map(v => `
                <button type="button" class="bp-tpl bp-var${current === v.key ? ' active' : ''}" data-bp-variant-pick="${esc(v.key)}">
                  ${liveBox(part.key, v.key)}
                  <b>${esc(v.name)}${current === v.key ? ' <i class="fa fa-circle-check"></i>' : ''}${tplDefault === v.key ? ' <span class="bp-var-tag">Template</span>' : ''}</b>
                  <small>${esc(v.description)}</small>
                </button>`).join('')}
            </div>
            ${(part.options || []).length ? `
              <div class="svc-form-label bp-opts-label">${esc(part.name)} options</div>
              <div class="bp-part-opts">${part.options.map(partOption).join('')}</div>` : ''}
          </div>
          ${pagePreview()}
        </div>
      </section>`;
  }

  // ── Sections: Layout (drag & drop blocks) ─────────────────────────────────
  function secLayout() {
    const rows = S.page.sections || [];
    return `
      <section class="jt-sec" data-sec="layout">
        ${secHead('fa-layer-group', 'Page layout', 'Drag the blocks or use the arrows to change the order, and switch off anything you do not want to show. Your logo and name always come first.')}
        <div class="bp-sort-list" id="bp-sections">
          <div class="bp-sort-row fixed">
            <span class="bp-grip"><i class="fa fa-lock"></i></span>
            <span class="bp-row-icon"><i class="fa fa-heading"></i></span>
            <span class="bp-row-text"><b>Header and hero</b><small>Logo, menu, name, tagline and background photo</small></span>
            <button type="button" class="po-btn-ghost bp-row-link" data-bp-tab="parts" data-bp-part-go="header"><i class="fa fa-puzzle-piece"></i> Change style</button>
            <span class="bp-row-tag">Always first</span>
          </div>
          ${rows.map((s, i) => {
            const m = sectionMeta(s.key);
            const pt = partForSection(s.key);
            const v = pt && (pt.variants || []).find(x => x.key === layoutVal(pt.key));
            return `
              <div class="bp-sort-row${s.visible ? '' : ' off'}" draggable="true" data-idx="${i}">
                <span class="bp-grip" title="Drag to reorder"><i class="fa fa-grip-vertical"></i></span>
                <span class="bp-row-icon"><i class="fa ${esc(m.icon)}"></i></span>
                <span class="bp-row-text"><b>${esc(m.name)}</b><small>${esc(m.description)}</small></span>
                ${pt ? `<button type="button" class="po-btn-ghost bp-row-link" data-bp-tab="parts" data-bp-part-go="${esc(pt.key)}" title="Change how this block looks"><i class="fa fa-puzzle-piece"></i> ${esc(v ? v.name : 'Style')}</button>` : ''}
                <span class="bp-row-move">
                  <button type="button" class="job-icon-btn" data-bp-sec-move="${i}:-1" title="Move up"${i === 0 ? ' disabled' : ''}><i class="fa fa-chevron-up"></i></button>
                  <button type="button" class="job-icon-btn" data-bp-sec-move="${i}:1" title="Move down"${i === rows.length - 1 ? ' disabled' : ''}><i class="fa fa-chevron-down"></i></button>
                </span>
                <input type="checkbox" class="mac-switch" data-bp-sec-vis="${i}" title="Show on the page"${s.visible ? ' checked' : ''}>
              </div>`;
          }).join('')}
        </div>
      </section>`;
  }

  // ── Sections: Banners ─────────────────────────────────────────────────────
  function bannerState(b) {
    const today = new Date().toISOString().slice(0, 10);
    if (!b.is_active) return ['off', 'Hidden'];
    if (b.starts_at && b.starts_at > today) return ['soon', `Starts ${b.starts_at}`];
    if (b.ends_at && b.ends_at < today) return ['ended', 'Ended'];
    return ['live', b.ends_at ? `Live until ${b.ends_at}` : 'Live'];
  }

  function secBanners() {
    const list = (S.page.banners || []);
    const max = S.options.max_banners;
    const full = list.length >= max;
    return `
      <section class="jt-sec" data-sec="banners">
        ${secHead('fa-rectangle-ad', 'Offer banners', `Upload your own offer or sale pictures. They show as a slideshow on your page. Up to ${max} banners.`)}
        <button type="button" class="bp-banner-drop" id="bp-banner-add"${full ? ' disabled' : ''}>
          <i class="fa fa-cloud-arrow-up"></i>
          <b>${full ? `You have reached ${max} banners` : 'Upload banner image'}</b>
          <span>PNG, JPG or WEBP. Best size 1600 x 600 pixels (wide picture).</span>
        </button>
        ${list.length ? `<div class="bp-banner-list" id="bp-banners">${list.map((b, i) => bannerCard(b, i, list.length)).join('')}</div>` : ''}
      </section>`;
  }

  function bannerCard(b, i, count) {
    const [cls, label] = bannerState(b);
    return `
      <div class="bp-banner" draggable="true" data-idx="${i}" data-bid="${esc(b.id)}">
        <div class="bp-banner-top">
          <span class="bp-grip" title="Drag to reorder"><i class="fa fa-grip-vertical"></i></span>
          <div class="bp-banner-prev">${b.image_url ? `<img src="${esc(b.image_url)}" alt="">` : '<i class="fa fa-image"></i>'}</div>
          <div class="bp-banner-side">
            <span class="bp-state ${cls}">${esc(label)}</span>
            <span class="bp-banner-tools">
              <button type="button" class="job-icon-btn" data-bp-banner-move="${i}:-1" title="Move up"${i === 0 ? ' disabled' : ''}><i class="fa fa-chevron-up"></i></button>
              <button type="button" class="job-icon-btn" data-bp-banner-move="${i}:1" title="Move down"${i === count - 1 ? ' disabled' : ''}><i class="fa fa-chevron-down"></i></button>
              <button type="button" class="job-icon-btn" data-bp-banner-img="${i}" title="Change image"><i class="fa fa-arrows-rotate"></i></button>
              <button type="button" class="job-icon-btn danger" data-bp-banner-del="${i}" title="Delete banner"><i class="fa fa-trash"></i></button>
            </span>
            <label class="bp-mini-switch" title="Show this banner"><input type="checkbox" class="mac-switch" data-bp-banner="${i}" data-f="is_active"${b.is_active ? ' checked' : ''}> Show</label>
          </div>
        </div>
        <div class="bp-banner-edit">
          <div class="job-grid-3">
            <div class="svc-form-group">
              <label class="svc-form-label">Link when tapped (optional)</label>
              <input type="text" class="svc-form-input" data-bp-banner="${i}" data-f="button_link" maxlength="500" placeholder="e.g. https://wa.me/94771234567" value="${esc(b.button_link || '')}">
            </div>
            <div class="svc-form-group">
              <label class="svc-form-label">Show from</label>
              <input type="date" class="svc-form-input" data-bp-banner="${i}" data-f="starts_at" value="${esc(b.starts_at || '')}">
            </div>
            <div class="svc-form-group">
              <label class="svc-form-label">Show until</label>
              <input type="date" class="svc-form-input" data-bp-banner="${i}" data-f="ends_at" value="${esc(b.ends_at || '')}">
            </div>
          </div>
        </div>
      </div>`;
  }

  // ── Sections: Products ────────────────────────────────────────────────────
  // "1,500.00" or "1,500.00 - 2,200.00" for a product whose variants have different prices
  const priceText = pr => {
    const max = Number(pr.price_max ?? pr.price);
    return pr.variants?.length && max > Number(pr.price) ? `${money(pr.price)} - ${money(max)}` : money(pr.price);
  };

  // Up to `limit` variant chips (out of stock ones struck through) and a "+N more" chip
  function variantChips(pr, limit = 4) {
    const vs = pr.variants || [];
    if (!vs.length) return '';
    const shown = vs.slice(0, limit).map(v => `<span class="bp-vchip${v.in_stock ? '' : ' oos'}" title="${esc(v.label)}${v.in_stock ? '' : ' - out of stock'}">${esc(v.label)}</span>`).join('');
    return `<span class="bp-vchips">${shown}${vs.length > limit ? `<span class="bp-vchip more">+${vs.length - limit} more</span>` : ''}</span>`;
  }

  function productRow(pr, i, count) {
    const sale = pr.sale_price !== null && pr.sale_price !== undefined && Number(pr.sale_price) < Number(pr.price);
    const nv = pr.variants?.length || 0;
    return `
      <div class="bp-sort-row bp-prod" draggable="true" data-idx="${i}">
        <span class="bp-grip" title="Drag to reorder"><i class="fa fa-grip-vertical"></i></span>
        <span class="bp-thumb">${pr.image_url ? `<img src="${esc(pr.image_url)}" alt="">` : '<i class="fa fa-box"></i>'}</span>
        <span class="bp-row-text">
          <b>${esc(pr.name)}</b>
          <small>${pr.sku ? `${esc(pr.sku)} · ` : ''}${sale ? `<s>${priceText(pr)}</s> <span class="bp-sale">${nv > 1 ? 'From ' : ''}${money(pr.sale_price)}</span>` : priceText(pr)}${pr.in_stock === false ? ` · <span class="bp-out">${nv ? 'All options out of stock' : 'Out of stock'}</span>` : ''}</small>
          ${nv ? variantChips(pr) : ''}
        </span>
        ${nv ? `<span class="bp-row-tag var" title="Customers pick an option on your page"><i class="fa fa-layer-group"></i> ${nv} ${nv === 1 ? 'option' : 'options'}</span>` : ''}
        ${sale && pr.discount_label ? `<span class="bp-row-tag sale">${esc(pr.discount_label)}</span>` : ''}
        <span class="bp-row-move">
          <button type="button" class="job-icon-btn" data-bp-prod-move="${i}:-1" title="Move up"${i === 0 ? ' disabled' : ''}><i class="fa fa-chevron-up"></i></button>
          <button type="button" class="job-icon-btn" data-bp-prod-move="${i}:1" title="Move down"${i === count - 1 ? ' disabled' : ''}><i class="fa fa-chevron-down"></i></button>
          <button type="button" class="job-icon-btn danger" data-bp-prod-del="${i}" title="Remove from the page"><i class="fa fa-xmark"></i></button>
        </span>
      </div>`;
  }

  function secProducts() {
    const max = S.options.max_products;
    return `
      <section class="jt-sec" data-sec="products">
        ${secHead('fa-box-open', 'Products', `Choose which products appear on your page and put them in order. Up to ${max} products.`, `<span class="bp-count">${S.products.length} / ${max}</span>`)}
        ${S.products.length ? `
          <div class="bp-prod-bar">
            <button type="button" class="po-btn-primary" data-bp-prod-pick${S.products.length >= max ? ' disabled title="You have reached the limit"' : ''}><i class="fa fa-plus"></i> Add products</button>
            <span class="bp-help"><i class="fa fa-hand-pointer"></i> Drag rows or use the arrows to change the order on your page. Products with options show them as choices.</span>
          </div>
          <div class="bp-sort-list" id="bp-products">${S.products.map((pr, i) => productRow(pr, i, S.products.length)).join('')}</div>`
          : `<button type="button" class="bp-banner-drop bp-prod-drop" data-bp-prod-pick>
              <i class="fa fa-boxes-stacked"></i>
              <b>Add products to your page</b>
              <span>Browse your items, tick the ones you want and add them in one go. Sizes and colours show as options.</span>
            </button>`}
      </section>`;
  }

  // ── Sections: Discounts / Campaigns ───────────────────────────────────────
  function pickList(kind, items, auto) {
    if (!items.length) {
      return kind === 'disc'
        ? `<div class="jt-fields-empty"><i class="fa fa-tags"></i><b>No discounts running today</b><span>Add product discounts in Inventory and they can show here.</span></div>`
        : `<div class="jt-fields-empty"><i class="fa fa-bullhorn"></i><b>No sale campaigns running today</b><span>Create a sale campaign in Inventory and it can show here.</span></div>`;
    }
    return `
      <div class="bp-pick-grid${auto ? ' auto' : ''}">
        ${items.map(it => {
          const sub = kind === 'disc'
            ? `<s>${money(it.price)}</s> <span class="bp-sale">${money(it.sale_price)}</span>${it.ends_at ? ` · until ${esc(it.ends_at)}` : ''}`
            : `${it.mode === 'storewide' ? 'Storewide' : `${it.item_count || 0} products`}${it.ends_at ? ` · until ${esc(it.ends_at)}` : ''}`;
          const tag = it.label ? `<span class="bp-row-tag sale">${esc(it.label)}</span>` : '';
          const title = kind === 'disc' ? (it.product || it.name) : it.name;
          return `
            <label class="bp-pick${it.visible || auto ? ' on' : ''}">
              <input type="checkbox" class="mac-switch" data-bp-${kind}="${it.id}"${it.visible || auto ? ' checked' : ''}${auto ? ' disabled' : ''}>
              <span class="bp-thumb">${it.image_url ? `<img src="${esc(it.image_url)}" alt="">` : `<i class="fa ${kind === 'disc' ? 'fa-tag' : 'fa-bullhorn'}"></i>`}</span>
              <span class="bp-row-text"><b>${esc(title)}</b><small>${sub}</small></span>
              ${tag}
            </label>`;
        }).join('')}
      </div>`;
  }

  function secDiscounts() {
    return `
      <section class="jt-sec" data-sec="discounts">
        ${secHead('fa-tags', 'Discounted products', 'Products with a discount running today. Show them all, or pick which ones appear.')}
        <label class="jt-toggle-row">
          <span><b>Show every running discount</b><small>New discounts appear on the page automatically. Switch off to choose by hand.</small></span>
          <input type="checkbox" class="mac-switch" id="bp-disc-auto"${S.discAuto ? ' checked' : ''}>
        </label>
        ${pickList('disc', S.discounts, S.discAuto)}
      </section>`;
  }

  function secCampaigns() {
    return `
      <section class="jt-sec" data-sec="campaigns">
        ${secHead('fa-bullhorn', 'Sale campaigns', 'Sale campaigns running today, with their products and prices.')}
        <label class="jt-toggle-row">
          <span><b>Show every running campaign</b><small>New campaigns appear on the page automatically. Switch off to choose by hand.</small></span>
          <input type="checkbox" class="mac-switch" id="bp-camp-auto"${S.campAuto ? ' checked' : ''}>
        </label>
        ${pickList('camp', S.campaigns, S.campAuto)}
      </section>`;
  }

  // ── Sections: Customer accounts ───────────────────────────────────────────
  function secCustomers() {
    const p = S.page;
    const on = p.customer_accounts !== false;
    const loyaltyRow = (p.sections || []).find(s => s.key === 'loyalty');
    const c = S.customers.complaints || {};
    if (S.acct.list === null && !S.acct.loading) { S.acct.loading = true; setTimeout(loadAccounts, 0); }
    return `
      <section class="jt-sec" data-sec="customers">
        ${secHead('fa-user-group', 'Customer accounts', 'Customers sign up on your page with their name, phone number and a password. Signed-in customers see their member prices and can send you complaints.')}
        <label class="jt-toggle-row bp-publish${on ? ' on' : ''}">
          <span><b>${on ? 'Customers can sign up and sign in' : 'Customer sign in is off'}</b><small>${on ? 'A Sign in button shows in the header of your page.' : 'Switch on to add a Sign in button to your page header.'}</small></span>
          <input type="checkbox" class="mac-switch" data-bp="customer_accounts"${on ? ' checked' : ''}>
        </label>
        <div class="bp-cust-stats">
          <div class="bp-cust-stat"><i class="fa fa-user-check"></i><b>${Number(S.customers.accounts || 0).toLocaleString()}</b><small>With an account</small></div>
          <button type="button" class="bp-cust-stat" data-bp-tab="complaints"><i class="fa fa-comment-dots"></i><b>${Number(c.open || 0).toLocaleString()}</b><small>Open complaints</small></button>
          <div class="bp-cust-stat"><i class="fa fa-circle-check"></i><b>${Number(c.resolved || 0).toLocaleString()}</b><small>Resolved</small></div>
        </div>
        <div class="bp-acct">
          <div class="bp-acct-head">
            <b>Customers with an account</b>
            <div class="mac-search bp-search bp-acct-search"><i class="fa fa-magnifying-glass"></i><input type="search" id="bp-acct-q" placeholder="Search name, phone or email" autocomplete="off" value="${esc(S.acct.q)}"></div>
            <button type="button" class="po-btn-ghost" id="bp-acct-reload" title="Reload the list"><i class="fa fa-rotate"></i></button>
          </div>
          <div id="bp-acct-list">${acctListHtml()}</div>
        </div>
        <div class="bp-cust-info">
          ${partMeta('account') ? (() => {
            const pt = partMeta('account');
            const v = (pt.variants || []).find(x => x.key === layoutVal('account'));
            return `<div><span class="bp-row-icon"><i class="fa fa-right-to-bracket"></i></span><span class="bp-row-text"><b>Sign in window style</b><small>How the sign in and create account window looks${v ? ` - now ${esc(v.name)}` : ''}.</small></span>
              <button type="button" class="po-btn-ghost bp-row-link" data-bp-tab="parts" data-bp-part-go="account"><i class="fa fa-puzzle-piece"></i> Change style</button></div>`;
          })() : ''}
          <div><span class="bp-row-icon"><i class="fa fa-crown"></i></span><span class="bp-row-text"><b>Member prices</b><small>Products marked as loyalty products in Inventory show with their loyalty price, only to signed-in customers.${loyaltyRow && !loyaltyRow.visible ? ' <span class="bp-out">The Member prices block is switched off in Page layout.</span>' : ''}</small></span>
            <button type="button" class="po-btn-ghost bp-row-link" data-bp-tab="layout"><i class="fa fa-layer-group"></i> Page layout</button></div>
          <div><span class="bp-row-icon"><i class="fa fa-address-book"></i></span><span class="bp-row-text"><b>One customer list</b><small>Accounts are your POS customers. A customer who already shops with you signs up with the same phone number and keeps their history.</small></span></div>
          <div><span class="bp-row-icon"><i class="fa fa-key"></i></span><span class="bp-row-text"><b>Profile and password</b><small>Customers update their name, phone number and password themselves from the account window on your page.</small></span></div>
        </div>
      </section>`;
  }

  // Account holders list (Customer accounts tab). Edit opens the customer in the main Customers window.
  function acctListHtml() {
    if (S.acct.list === null) return '<div class="bp-loading bp-cmp-loading"><i class="fa fa-spinner fa-spin"></i><span>Loading customers...</span></div>';
    if (!S.acct.list.length) {
      return S.acct.q
        ? '<div class="jt-fields-empty"><i class="fa fa-magnifying-glass"></i><b>No match</b><span>No customer with an account matches your search.</span></div>'
        : '<div class="jt-fields-empty"><i class="fa fa-user-plus"></i><b>No accounts yet</b><span>Customers who sign up on your page, or get a login password in Customers, show here.</span></div>';
    }
    const joined = iso => { const d = new Date(iso); return !iso || isNaN(d) ? '' : d.toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' }); };
    return `<div class="bp-acct-list">${S.acct.list.map(x => `
      <div class="bp-acct-row">
        <span class="bp-cmp-av">${esc((x.name || '?').slice(0, 1).toUpperCase())}</span>
        <span class="bp-row-text">
          <b>${esc(x.name || 'Customer')}${x.customer_type === 'wholesale' ? ' <span class="bp-acct-tag">Wholesale</span>' : ''}</b>
          <small>${[x.phone, x.email].filter(Boolean).map(esc).join(' · ') || '-'}</small>
        </span>
        <span class="bp-acct-meta">
          ${x.open_complaints ? `<button type="button" class="bp-acct-cmp" data-bp-tab="complaints" title="Open complaints"><i class="fa fa-comment-dots"></i> ${x.open_complaints}</button>` : ''}
          <small>${x.created_at ? `Joined ${esc(joined(x.created_at))}` : ''}</small>
        </span>
        <button type="button" class="po-btn-ghost bp-row-link" data-bp-acct-edit="${x.id}" title="Edit in Customers"><i class="fa fa-pen"></i> Edit</button>
      </div>`).join('')}
    </div>${S.acct.list.length >= 100 ? '<small class="bp-help">Showing the newest 100. Search to find others.</small>' : ''}`;
  }

  async function loadAccounts() {
    const seq = ++S.acct.seq;
    S.acct.loading = true;
    const res = await API.businessProfileCustomers(S.acct.q);
    if (seq !== S.acct.seq) return;
    S.acct.loading = false;
    if (res.status === 200 && Array.isArray(res.body?.data)) {
      S.acct.list = res.body.data;
      if (typeof res.body.total === 'number') S.customers.accounts = res.body.total;
    } else {
      S.acct.list = [];
      toast(res.status === 0 ? 'You are offline. The customer list needs an internet connection.' : firstError(res, 'Could not load the customers.'), 'error');
    }
    if (isOpen() && S.tab === 'customers') render();
  }

  /** Open the customer's edit form in the main Customers window, on top of this one. Reload the list when it closes. */
  function editAccount(id) {
    if (typeof window.openCustomersModal !== 'function') return;
    const z = (parseInt(getComputedStyle(overlay()).zIndex, 10) || 1000) + 1;
    window.openCustomersModal(id, { edit: true, zIndex: z });
    const cm = document.getElementById('customers-modal');
    if (!cm) return;
    const obs = new MutationObserver(() => {
      if (cm.style.display !== 'none') return;
      obs.disconnect();
      if (isOpen() && S.tab === 'customers') { S.acct.list = null; S.acct.loading = false; render(); }
    });
    obs.observe(cm, { attributes: true, attributeFilter: ['style'] });
  }

  function bindAccounts(el) {
    const q = el.querySelector('#bp-acct-q');
    if (q) {
      q.addEventListener('input', () => {
        clearTimeout(S.acct.timer);
        S.acct.timer = setTimeout(async () => {
          S.acct.q = q.value.trim();
          await loadAccounts();
          const again = document.getElementById('bp-acct-q');
          if (again) { again.focus(); again.setSelectionRange(again.value.length, again.value.length); }
        }, 300);
      });
    }
    el.querySelector('#bp-acct-reload')?.addEventListener('click', () => { S.acct.list = null; S.acct.loading = false; render(); });
    el.querySelectorAll('[data-bp-acct-edit]').forEach(b => b.addEventListener('click', () => editAccount(+b.dataset.bpAcctEdit)));
  }

  // ── Sections: Complaints (live - changes save straight away) ──────────────
  // A list first; clicking a complaint opens its own page with the conversation,
  // the next sensible actions, and the customer (details, complaints, POS purchases).
  const CMP_FILTERS = [['open', 'To do', 'fa-inbox'], ['done', 'Done', 'fa-circle-check'], ['all', 'All', 'fa-list']];
  const CMP_STATUS_CLS = { new: 'new', in_progress: 'prog', resolved: 'done', closed: 'closed' };
  const CMP_OPEN = ['new', 'in_progress'];
  const PAY_LABEL = { cash: 'Cash', card: 'Card', credit: 'Credit', cheque: 'Cheque' };
  const fmtWhen = iso => { if (!iso) return ''; const d = new Date(iso); return isNaN(d) ? '' : d.toLocaleString(undefined, { day: 'numeric', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit' }); };
  const fmtDay = iso => { if (!iso) return ''; const d = new Date(iso); return isNaN(d) ? '' : d.toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' }); };
  const fmtAgo = iso => {
    const d = new Date(iso); if (!iso || isNaN(d)) return '';
    const m = Math.round((Date.now() - d) / 60000);
    if (m < 1) return 'just now';
    if (m < 60) return `${m} min ago`;
    if (m < 1440) return `${Math.round(m / 60)} h ago`;
    if (m < 10080) { const n = Math.round(m / 1440); return n === 1 ? 'yesterday' : `${n} days ago`; }
    return fmtDay(iso);
  };
  const cmpFirst = x => esc(((x.customer || {}).name || 'the customer').split(' ')[0]);
  const cmpPill = x => `<span class="bp-cmp-st ${CMP_STATUS_CLS[x.status] || ''}">${esc(x.status_label || x.status)}</span>`;
  const cmpAv = (name, cls = '') => `<span class="bp-cmp-av ${cls}">${esc((name || '?').slice(0, 1).toUpperCase())}</span>`;

  function secComplaints() {
    if (S.cmp.list === null && !S.cmp.loading) { S.cmp.loading = true; setTimeout(loadComplaints, 0); }
    const cur = S.cmp.current;
    return `
      <section class="jt-sec" data-sec="complaints">
        ${cur ? '' : secHead('fa-comment-dots', 'Complaints', 'Click a complaint to open it, reply to the customer and mark it resolved. The customer sees the status and your reply when they sign in to your page.',
          '<button type="button" class="po-btn-ghost" id="bp-cmp-reload" title="Check for new complaints"><i class="fa fa-rotate"></i> Refresh</button>')}
        ${!cur && S.page.customer_accounts === false ? '<div class="bp-cmp-warn"><i class="fa fa-circle-info"></i> Customer sign in is off, so customers cannot send new complaints. <button type="button" class="po-btn-ghost" data-bp-tab="customers">Turn it on</button></div>' : ''}
        <div id="bp-cmp-list">${complaintsHtml()}</div>
      </section>`;
  }

  function complaintsHtml() {
    if (S.cmp.current) return complaintDetail(S.cmp.current);
    const c = S.customers.complaints || {};
    const filters = `
      <div class="crm-rep-ranges bp-seg bp-cmp-filters" role="group" aria-label="Show complaints">
        ${CMP_FILTERS.map(([k, label, ic]) => `<button type="button" data-bp-cmp-filter="${k}" class="${S.cmp.filter === k ? 'active' : ''}"><i class="fa ${ic}"></i> ${label}${c[k] ? ` <span>${c[k]}</span>` : ''}</button>`).join('')}
      </div>`;
    if (S.cmp.list === null) return `${filters}<div class="bp-loading bp-cmp-loading"><i class="fa fa-spinner fa-spin"></i><span>Loading complaints...</span></div>`;
    if (!S.cmp.list.length) {
      const msg = S.cmp.filter === 'open' ? ['All caught up', 'No complaints waiting for you. New ones from your page appear here.']
        : S.cmp.filter === 'done' ? ['Nothing done yet', 'Complaints you resolve or close move here.']
          : ['No complaints yet', 'When a signed-in customer sends a complaint from your page, it shows here.'];
      return `${filters}<div class="jt-fields-empty"><i class="fa fa-face-smile"></i><b>${msg[0]}</b><span>${msg[1]}</span></div>`;
    }
    return `${filters}<div class="bp-cmp-list">${S.cmp.list.map(complaintRow).join('')}</div>`;
  }

  function complaintRow(x) {
    const cust = x.customer || {};
    const unread = +x.unread || 0;
    const last = String(x.last_message || x.message || '').replace(/\s+/g, ' ');
    const when = x.last_message_at || x.created_at;
    return `
      <button type="button" class="bp-cmp${unread ? ' unread' : ''}" data-bp-cmp-open="${x.id}">
        ${cmpAv(cust.name)}
        <span class="bp-cmp-sum">
          <span class="bp-cmp-line"><b>${esc(x.subject)}</b><small class="${unread ? 'bp-cmp-new' : ''}" title="${esc(fmtWhen(when))}">${esc(fmtAgo(when))}</small></span>
          <span class="bp-cmp-line bp-cmp-sub">
            <span class="bp-cmp-prev"><span class="bp-cmp-who">${esc(cust.name || 'Customer')}:</span> ${x.last_sender === 'business' ? '<i class="fa fa-check-double bp-cmp-tick" title="You"></i> You: ' : ''}${esc(last)}</span>
            ${cmpPill(x)}
            ${unread ? `<span class="bp-cmp-unread" title="${unread} unread">${unread > 99 ? '99+' : unread}</span>` : ''}
          </span>
        </span>
        <i class="fa fa-chevron-right bp-cmp-chev"></i>
      </button>`;
  }

  // ── One complaint ─────────────────────────────────────────────────────────
  function complaintDetail(x) {
    const busy = !!S.cmp.busy[x.id];
    const list = S.cmp.list || [];
    const pos = list.findIndex(r => r.id === x.id);
    const prev = pos > 0 ? list[pos - 1] : null;
    const next = pos >= 0 ? list[pos + 1] : list[Math.min(S.cmp.idx, list.length - 1)];
    const steps = [['new', 'Received'], ['in_progress', 'Working on it'], ['resolved', 'Resolved']];
    const at = x.status === 'closed' ? -1 : steps.findIndex(s => s[0] === x.status);
    const active = CMP_OPEN.includes(x.status);
    const dis = busy ? ' disabled' : '';

    return `
      <div class="bp-cmpd-bar">
        <button type="button" class="po-btn-ghost" data-bp-cmp-back><i class="fa fa-chevron-left"></i> All complaints</button>
        <span class="bp-cmpd-nav">
          ${pos >= 0 ? `<small>${pos + 1} of ${list.length}</small>` : ''}
          <button type="button" class="po-btn-ghost bp-cmpd-arrow" data-bp-cmp-go="${prev ? prev.id : ''}"${prev ? '' : ' disabled'} title="Previous complaint"><i class="fa fa-chevron-up"></i></button>
          <button type="button" class="po-btn-ghost bp-cmpd-arrow" data-bp-cmp-go="${next ? next.id : ''}"${next ? '' : ' disabled'} title="Next complaint"><i class="fa fa-chevron-down"></i></button>
        </span>
      </div>
      <div class="bp-cmpd">
        <div class="bp-cmpd-main${busy ? ' busy' : ''}" data-cmp="${x.id}">
          <div class="bp-cmpd-head">
            <div>
              <h3>${esc(x.subject)}</h3>
              <small>Sent ${esc(fmtWhen(x.created_at))}</small>
            </div>
            <div class="bp-cmpd-acts">
              ${cmpPill(x)}
              ${active
                ? `<button type="button" class="bp-cmp-link" data-bp-cmp-act="close"${dis} title="Close without fixing (e.g. spam or not your shop)"><i class="fa fa-ban"></i> Close</button>
                   <button type="button" class="po-btn-primary bp-cmp-resolve" data-bp-cmp-act="resolve"${dis}><i class="fa fa-check"></i> Mark resolved</button>`
                : `<button type="button" class="po-btn-ghost" data-bp-cmp-act="reopen"${dis}><i class="fa fa-rotate-left"></i> Reopen</button>`}
            </div>
          </div>
          ${x.status === 'closed'
            ? '<div class="bp-cmpd-closed"><i class="fa fa-ban"></i> Closed without a fix. The customer can still write - that reopens it.</div>'
            : `<ol class="bp-cmpd-steps">${steps.map(([k, label], i) => `<li class="${i < at ? 'done' : i === at ? 'now' : ''}"><span>${i < at || (i === at && k === 'resolved') ? '<i class="fa fa-check"></i>' : i + 1}</span>${label}</li>`).join('')}</ol>`}
          ${complaintChat(x)}
        </div>
        ${customerPanel(x)}
      </div>
      ${S.cmp.histOpen ? customerHistory(x) : ''}
      ${!active && next && S.cmp.filter === 'open' ? `
        <button type="button" class="bp-cmpd-next" data-bp-cmp-go="${next.id}"><i class="fa fa-arrow-right"></i> Next complaint: <b>${esc(next.subject)}</b></button>` : ''}`;
  }

  // ── Chat: the whole conversation, newest at the bottom ────────────────────
  const fmtTime = iso => { const d = new Date(iso); return isNaN(d) ? '' : d.toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' }); };
  const dayLabel = iso => {
    const d = new Date(iso); if (isNaN(d)) return '';
    const today = new Date(); const y = new Date(); y.setDate(today.getDate() - 1);
    if (d.toDateString() === today.toDateString()) return 'Today';
    if (d.toDateString() === y.toDateString()) return 'Yesterday';
    return fmtDay(iso);
  };

  /** Bubbles for messages; `prevAt` is the message before them, so day separators are not repeated. */
  function chatBubbles(x, msgs, prevAt) {
    let lastDay = prevAt ? new Date(prevAt).toDateString() : '';
    return msgs.map(m => {
      const day = new Date(m.created_at).toDateString();
      const sep = day !== lastDay ? `<div class="bp-chat-day"><span>${esc(dayLabel(m.created_at))}</span></div>` : '';
      lastDay = day;
      const me = m.sender === 'business';
      return `${sep}<div class="bp-chat-msg ${me ? 'me' : 'them'}" data-msg="${m.id}">
          <p>${esc(m.body)}</p>
          <small>${esc(fmtTime(m.created_at))}${me ? ' <i class="fa fa-check-double"></i>' : ''}</small>
        </div>`;
    }).join('');
  }

  function complaintChat(x) {
    const t = S.cmp.thread[x.id];
    const draft = S.cmp.drafts[x.id] ?? '';
    let body;
    if (!t || !t.loaded) body = t && t.error
      ? '<div class="bp-chat-note">Could not load the messages. <button type="button" class="bp-cmp-link" data-bp-chat-retry>Try again</button></div>'
      : '<div class="bp-chat-note"><i class="fa fa-spinner fa-spin"></i> Loading messages...</div>';
    else body = chatBubbles(x, t.msgs, null);

    return `
      <div class="bp-chat">
        <div class="bp-chat-scroll" data-bp-chat>${body}</div>
        <div class="bp-chat-bar">
          <textarea rows="1" maxlength="2000" data-bp-cmp-reply placeholder="Message ${cmpFirst(x)}..."${t && t.sending ? ' disabled' : ''}>${esc(draft)}</textarea>
          <button type="button" class="bp-chat-send" data-bp-chat-send title="Send (Enter)"${draft.trim() && !(t && t.sending) ? '' : ' disabled'}><i class="fa ${t && t.sending ? 'fa-spinner fa-spin' : 'fa-paper-plane'}"></i></button>
        </div>
        <small class="bp-help bp-chat-help"><i class="fa fa-eye"></i> ${cmpFirst(x)} sees your messages on your page and can write back. Enter sends, Shift + Enter adds a new line.</small>
      </div>`;
  }

  // ── The customer behind the complaint ─────────────────────────────────────
  function customerPanel(x) {
    const d = S.cmp.cust[x.id];
    const base = x.customer || {};
    if (d === undefined) setTimeout(() => loadComplaintCustomer(x.id), 0);
    const cu = (d && d.customer) || base;
    const st = d && d.stats;
    const stat = (v, label, cls = '') => `<div class="bp-cmpc-stat ${cls}"><b>${v}</b><small>${label}</small></div>`;

    return `
      <aside class="bp-cmpc">
        <div class="bp-cmpc-who">
          ${cmpAv(cu.name, 'lg')}
          <div>
            <b>${esc(cu.name || 'Customer')}</b>
            <small>${d && cu.has_account ? '<i class="fa fa-circle-check"></i> Page account' : 'Customer'}${cu.category ? ` · ${esc(cu.category)}` : ''}</small>
          </div>
        </div>
        <div class="bp-cmpc-lines">
          ${cu.phone ? `<a href="#" data-bp-cmp-call="${esc(cu.phone)}" title="Call"><i class="fa fa-phone"></i> ${esc(cu.phone)}</a>` : ''}
          ${cu.email ? `<span><i class="fa fa-envelope"></i> ${esc(cu.email)}</span>` : ''}
          ${cu.address ? `<span><i class="fa fa-location-dot"></i> ${esc(cu.address)}</span>` : ''}
          ${cu.member_since ? `<span><i class="fa fa-calendar"></i> Customer since ${esc(fmtDay(cu.member_since))}</span>` : ''}
        </div>
        ${d === 'loading' || d === undefined ? '<div class="bp-cmpc-load"><i class="fa fa-spinner fa-spin"></i> Loading customer...</div>'
          : d === 'error' ? '<div class="bp-cmpc-load">Could not load this customer. <button type="button" class="bp-cmp-link" data-bp-cmp-cust-retry>Try again</button></div>'
          : `
        <div class="bp-cmpc-stats">
          ${stat(st.sales_count.toLocaleString(), 'Purchases')}
          ${stat(esc(money(st.total_spent)), 'Total spent')}
          ${stat(st.complaints_count.toLocaleString(), st.complaints_count === 1 ? 'Complaint' : 'Complaints', st.complaints_count > 1 ? 'warn' : '')}
          ${stat(st.outstanding > 0 ? esc(money(st.outstanding)) : '-', 'Credit due', st.outstanding > 0 ? 'bad' : '')}
        </div>
        ${st.last_sale_at ? `<small class="bp-help"><i class="fa fa-bag-shopping"></i> Last purchase ${esc(fmtAgo(st.last_sale_at))}</small>` : '<small class="bp-help"><i class="fa fa-bag-shopping"></i> No purchases yet</small>'}
        ${!d.customer.exists ? '<small class="bp-help"><i class="fa fa-circle-info"></i> This customer was removed from your customer list.</small>' : ''}
        <button type="button" class="po-btn-ghost bp-cmpc-more" data-bp-cmp-hist>
          <i class="fa ${S.cmp.histOpen ? 'fa-chevron-up' : 'fa-clock-rotate-left'}"></i> ${S.cmp.histOpen ? 'Hide history' : 'View purchases and complaints'}
        </button>`}
      </aside>`;
  }

  function customerHistory(x) {
    const d = S.cmp.cust[x.id];
    if (!d || typeof d !== 'object') return '';
    const tab = S.cmp.histTab;
    const tabs = [['sales', 'fa-receipt', 'Purchases', d.sales.length], ['complaints', 'fa-comment-dots', 'Complaints', d.complaints.length]];
    let body;
    if (tab === 'sales') {
      body = !d.sales.length
        ? '<div class="jt-fields-empty"><i class="fa fa-receipt"></i><b>No purchases yet</b><span>POS sales to this customer show here.</span></div>'
        : `<div class="bp-cmph-list">${d.sales.map(s => {
          const open = !!S.cmp.saleOpen[s.id];
          const due = s.payment_method === 'credit' && s.status === 'completed' ? s.total - s.amount_paid : 0;
          const names = s.items.map(i => i.name).filter(Boolean);
          return `
            <div class="bp-cmph-sale${s.status === 'void' ? ' void' : ''}${open ? ' open' : ''}">
              <button type="button" class="bp-cmph-row" data-bp-cmp-sale="${s.id}">
                <span class="bp-cmph-ic"><i class="fa fa-receipt"></i></span>
                <span class="bp-cmp-sum">
                  <span class="bp-cmp-line"><b>${esc(s.sale_number || `Sale #${s.id}`)}</b><span class="bp-cmph-amt">${esc(money(s.total))}</span></span>
                  <span class="bp-cmp-line bp-cmp-sub">
                    <span class="bp-cmp-prev">${esc(fmtWhen(s.sold_at))} · ${esc(PAY_LABEL[s.payment_method] || s.payment_method || '')}${s.branch ? ` · ${esc(s.branch)}` : ''}${names.length ? ` · ${esc(names.slice(0, 3).join(', '))}${names.length > 3 ? ` +${names.length - 3}` : ''}` : ''}</span>
                    ${s.status === 'void' ? '<span class="bp-cmp-st closed">Void</span>' : due > 0 ? `<span class="bp-cmp-st prog">Due ${esc(money(due))}</span>` : ''}
                  </span>
                </span>
                <i class="fa fa-chevron-down bp-cmp-chev"></i>
              </button>
              ${open ? `
              <table class="bp-cmph-items">
                <thead><tr><th>Item</th><th>Qty</th><th>Price</th><th>Total</th></tr></thead>
                <tbody>${s.items.map(i => `<tr><td>${esc(i.name)}</td><td>${esc(String(+i.quantity))}${i.unit ? ` ${esc(i.unit)}` : ''}</td><td>${esc(money(i.unit_price))}</td><td>${esc(money(i.line_total))}</td></tr>`).join('') || '<tr><td colspan="4">-</td></tr>'}</tbody>
                <tfoot><tr><td colspan="3">Paid ${esc(money(s.amount_paid))}</td><td>${esc(money(s.total))}</td></tr></tfoot>
              </table>` : ''}
            </div>`;
        }).join('')}</div>${d.sales.length >= 30 ? '<small class="bp-help">Showing the latest 30 purchases.</small>' : ''}`;
    } else {
      body = `<div class="bp-cmp-list">${d.complaints.map(c => `
        <button type="button" class="bp-cmp${c.id === x.id ? ' current' : ''}" data-bp-cmp-pick="${c.id}"${c.id === x.id ? ' disabled' : ''}>
          <span class="bp-cmph-ic"><i class="fa fa-comment-dots"></i></span>
          <span class="bp-cmp-sum">
            <span class="bp-cmp-line"><b>${esc(c.subject)}</b><small>${esc(fmtDay(c.created_at))}</small></span>
            <span class="bp-cmp-line bp-cmp-sub">
              <span class="bp-cmp-prev">${c.id === x.id ? 'This complaint' : esc(String(c.message || '').replace(/\s+/g, ' '))}</span>
              ${c.reply ? '<span class="bp-cmp-replied"><i class="fa fa-reply"></i> Replied</span>' : ''}
              ${cmpPill(c)}
            </span>
          </span>
          ${c.id === x.id ? '' : '<i class="fa fa-chevron-right bp-cmp-chev"></i>'}
        </button>`).join('')}</div>`;
    }
    return `
      <div class="bp-cmph">
        <div class="bp-cmph-head">
          <b><i class="fa fa-clock-rotate-left"></i> ${esc((d.customer.name || 'Customer').split(' ')[0])}'s history</b>
          <div class="crm-rep-ranges bp-seg" role="group">
            ${tabs.map(([k, ic, label, n]) => `<button type="button" data-bp-cmp-htab="${k}" class="${tab === k ? 'active' : ''}"><i class="fa ${ic}"></i> ${label} <span>${n}</span></button>`).join('')}
          </div>
        </div>
        ${body}
      </div>`;
  }

  async function loadComplaintCustomer(id) {
    if (S.cmp.cust[id] === 'loading') return;
    S.cmp.cust[id] = 'loading';
    const res = await API.businessProfileComplaintCustomer(id);
    if (res.status === 200 && res.body?.data) S.cmp.cust[id] = res.body.data;
    else {
      S.cmp.cust[id] = 'error';
      if (res.status === 0) toast('You are offline. Customer details need an internet connection.', 'error');
    }
    if (isOpen() && S.tab === 'complaints' && S.cmp.current?.id === id) paintComplaints();
  }

  function openComplaint(row) {
    if (!row) return;
    const list = S.cmp.list || [];
    S.cmp.current = row;
    S.cmp.idx = Math.max(0, list.findIndex(r => r.id === row.id));
    S.cmp.saleOpen = {};
    // Opening a complaint from another one keeps the customer already loaded
    const prevCust = Object.values(S.cmp.cust).find(c => c && typeof c === 'object' && c.complaints.some(k => k.id === row.id));
    if (prevCust && S.cmp.cust[row.id] === undefined) S.cmp.cust[row.id] = prevCust;
    paintComplaints();
    $('#bp-cmp-list')?.scrollIntoView({ block: 'start', behavior: 'smooth' });
    $('#bp-cmp-list [data-bp-cmp-reply]')?.focus({ preventScroll: true });
    loadThread(row.id);
    startCmpPoll();
  }

  /** Update a complaint everywhere it shows (list, open complaint, customer history). */
  function cmpMerge(row) {
    if (!row) return;
    const i = (S.cmp.list || []).findIndex(r => r.id === row.id);
    if (i >= 0) S.cmp.list[i] = row;
    if (S.cmp.current?.id === row.id) S.cmp.current = row;
    Object.values(S.cmp.cust).forEach(c => {
      if (!c || typeof c !== 'object') return;
      const k = c.complaints.findIndex(r => r.id === row.id);
      if (k >= 0) c.complaints[k] = row;
    });
  }

  /** Load the conversation (all of it, or only what is new) and mark it read. */
  async function loadThread(id, quiet = false) {
    const t = S.cmp.thread[id] || (S.cmp.thread[id] = { msgs: [], loaded: false });
    if (t.loading) return;
    t.loading = true;
    const after = t.loaded && t.msgs.length ? t.msgs[t.msgs.length - 1].id : 0;
    const res = await API.businessProfileComplaintMessages(id, t.loaded ? after : 0);
    t.loading = false;
    if (res.status !== 200 || !Array.isArray(res.body?.data)) {
      if (!t.loaded) { t.error = true; if (S.cmp.current?.id === id) paintComplaints(); }
      return;
    }
    t.error = false;
    const before = S.cmp.current?.status;
    const fresh = res.body.data.filter(m => !t.msgs.some(o => o.id === m.id));
    const firstLoad = !t.loaded;
    if (firstLoad) t.msgs = res.body.data; else t.msgs.push(...fresh);
    t.loaded = true;
    const countsBefore = JSON.stringify(S.customers.complaints || {});
    if (res.body.counts) S.customers.complaints = res.body.counts;
    cmpMerge(res.body.complaint);
    if (!isOpen() || S.tab !== 'complaints' || S.cmp.current?.id !== id) return;
    // The customer writing on a finished complaint reopens it: redraw the header and steps
    if (firstLoad || (res.body.complaint && res.body.complaint.status !== before)) { paintComplaints(); return; }
    if (fresh.length) appendBubbles(id, fresh);
    // Sidebar badge and filter counts follow the read marks
    if (countsBefore !== JSON.stringify(S.customers.complaints || {})) refreshCmpBadge();
  }

  function appendBubbles(id, msgs) {
    const box = $('#bp-cmp-list [data-bp-chat]');
    const t = S.cmp.thread[id];
    if (!box || !t) return;
    const nearBottom = box.scrollHeight - box.scrollTop - box.clientHeight < 80;
    const prevAt = t.msgs.length > msgs.length ? t.msgs[t.msgs.length - msgs.length - 1].created_at : null;
    box.insertAdjacentHTML('beforeend', chatBubbles(S.cmp.current, msgs, prevAt));
    if (nearBottom || msgs.some(m => m.sender === 'business')) box.scrollTop = box.scrollHeight;
  }

  async function sendChat(id) {
    const ta = $('#bp-cmp-list [data-bp-cmp-reply]');
    const body = (ta?.value || '').trim();
    const t = S.cmp.thread[id];
    if (!body || !t || t.sending) return;
    t.sending = true;
    const btn = $('#bp-cmp-list [data-bp-chat-send]');
    if (btn) { btn.disabled = true; btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i>'; }
    const res = await API.businessProfileComplaintSend(id, body);
    t.sending = false;
    if ((res.status === 201 || res.status === 200) && res.body?.data) {
      delete S.cmp.drafts[id];
      const before = S.cmp.current?.status;
      if (!t.msgs.some(m => m.id === res.body.data.id)) t.msgs.push(res.body.data);
      if (res.body.counts) S.customers.complaints = res.body.counts;
      cmpMerge(res.body.complaint);
      if (res.body.complaint && res.body.complaint.status !== before) { render(); return; } // new -> in progress
      if (ta) { ta.value = ''; ta.style.height = ''; ta.focus(); }
      if (btn) btn.innerHTML = '<i class="fa fa-paper-plane"></i>';
      appendBubbles(id, [res.body.data]);
      return;
    }
    if (btn) { btn.disabled = false; btn.innerHTML = '<i class="fa fa-paper-plane"></i>'; }
    toast(res.status === 0 ? 'You are offline. Connect to the internet to send messages.' : firstError(res, 'Could not send the message.'), 'error');
  }

  /** Sidebar badge (open complaints) without redrawing the window. */
  function refreshCmpBadge() {
    const n = S.customers.complaints?.open || 0;
    document.querySelectorAll('.jt-nav-item[data-sec="complaints"]').forEach(btn => {
      btn.querySelector('.bp-nav-badge')?.remove();
      if (n) btn.insertAdjacentHTML('beforeend', `<span class="bp-nav-badge" title="${n} open">${n > 99 ? '99+' : n}</span>`);
    });
  }

  // While the window shows complaints, keep them live: the open chat checks for new
  // messages every few seconds, the list for new complaints every half minute.
  const CMP_POLL_MS = 5000;
  function startCmpPoll() {
    if (S.cmp.timer) return;
    let tick = 0;
    S.cmp.timer = setInterval(() => {
      if (!isOpen()) { clearInterval(S.cmp.timer); S.cmp.timer = null; return; }
      if (S.tab !== 'complaints' || document.hidden) return;
      tick++;
      if (S.cmp.current) loadThread(S.cmp.current.id, true);
      else if (tick % 6 === 0 && S.cmp.list !== null && !S.cmp.loading) loadComplaints(true);
    }, CMP_POLL_MS);
  }

  async function loadComplaints(quiet = false) {
    const seq = ++S.cmp.seq;
    S.cmp.loading = true;
    const res = await API.businessProfileComplaints(S.cmp.filter);
    if (seq !== S.cmp.seq) return;
    S.cmp.loading = false;
    if (res.status === 200 && Array.isArray(res.body?.data)) {
      const same = quiet && JSON.stringify(S.cmp.list) === JSON.stringify(res.body.data);
      S.cmp.list = res.body.data;
      if (res.body.counts) S.customers.complaints = res.body.counts;
      // Keep the open complaint fresh after a refresh
      if (S.cmp.current) S.cmp.current = S.cmp.list.find(r => r.id === S.cmp.current.id) || S.cmp.current;
      if (same) return;
    } else {
      if (quiet) return;
      S.cmp.list = [];
      toast(res.status === 0 ? 'You are offline. Complaints need an internet connection.' : firstError(res, 'Could not load the complaints.'), 'error');
    }
    startCmpPoll();
    // Opened from a notification: go straight to that complaint
    const want = S.cmp.pendingOpen;
    if (want) {
      S.cmp.pendingOpen = null;
      let row = S.cmp.list.find(r => r.id === want);
      if (!row) {
        const r = await API.businessProfileComplaintMessages(want, 0);
        if (r.status === 200 && r.body?.complaint) {
          row = r.body.complaint;
          S.cmp.thread[want] = { msgs: r.body.data, loaded: true };
        }
      }
      if (row && isOpen() && S.tab === 'complaints') { render(); openComplaint(row); return; }
    }
    if (!isOpen() || S.tab !== 'complaints') return;
    if (quiet && !S.cmp.current) { paintComplaints(); refreshCmpBadge(); return; }
    render();
  }

  async function updateComplaint(id, body, okMsg) {
    if (S.cmp.busy[id]) return;
    S.cmp.busy[id] = true;
    paintComplaints();
    const res = await API.businessProfileComplaintUpdate(id, body);
    delete S.cmp.busy[id];
    if (res.status === 200 && res.body?.data) {
      const row = res.body.data;
      if (res.body.counts) S.customers.complaints = res.body.counts;
      if (S.cmp.current?.id === id) S.cmp.current = row;
      const i = S.cmp.list.findIndex(x => x.id === id);
      // A complaint that no longer matches the filter (e.g. resolved while on To do) leaves the list
      const keep = S.cmp.filter === 'all' || S.cmp.filter === row.status
        || (S.cmp.filter === 'open' && CMP_OPEN.includes(row.status))
        || (S.cmp.filter === 'done' && !CMP_OPEN.includes(row.status));
      if (i >= 0) { if (keep) S.cmp.list[i] = row; else { S.cmp.list.splice(i, 1); S.cmp.idx = i; } }
      // The customer's complaint history shows the new status too
      Object.values(S.cmp.cust).forEach(c => {
        if (!c || typeof c !== 'object') return;
        const k = c.complaints.findIndex(r => r.id === id);
        if (k >= 0) { c.complaints[k] = row; c.stats.open_complaints = c.complaints.filter(r => CMP_OPEN.includes(r.status)).length; }
      });
      toast(okMsg, 'info');
      render(); // filter counts and sidebar badge; drafts live in S.cmp.drafts
      return;
    }
    paintComplaints();
    toast(res.status === 0 ? 'You are offline. Connect to the internet to update complaints.' : firstError(res, 'Could not update the complaint.'), 'error');
  }

  /** Redraw only the complaints area. */
  function paintComplaints() {
    const box = $('#bp-cmp-list');
    if (!box) return;
    // The section head (title, Refresh) shows only on the list, so switching views redraws the section
    const head = !!box.closest('[data-sec="complaints"]')?.querySelector('#bp-cmp-reload');
    if (head === !!S.cmp.current) { render(); return; }
    box.innerHTML = complaintsHtml();
    bindComplaints(box);
  }

  function bindComplaints(root) {
    const findRow = id => (S.cmp.list || []).find(r => r.id === id)
      || Object.values(S.cmp.cust).reduce((f, c) => f || (c && typeof c === 'object' ? c.complaints.find(r => r.id === id) : null), null);

    // List
    root.querySelectorAll('[data-bp-cmp-filter]').forEach(b => b.addEventListener('click', () => {
      if (S.cmp.filter === b.dataset.bpCmpFilter) return;
      S.cmp.filter = b.dataset.bpCmpFilter;
      S.cmp.list = null;
      S.cmp.loading = false; // a load still running for the old filter is ignored (seq)
      render();
    }));
    root.querySelectorAll('[data-bp-cmp-open]').forEach(b => b.addEventListener('click', () => openComplaint(findRow(+b.dataset.bpCmpOpen))));

    // Detail: navigation
    root.querySelector('[data-bp-cmp-back]')?.addEventListener('click', () => { S.cmp.current = null; render(); });
    root.querySelectorAll('[data-bp-cmp-go]').forEach(b => b.addEventListener('click', () => { if (b.dataset.bpCmpGo) openComplaint(findRow(+b.dataset.bpCmpGo)); }));
    root.querySelectorAll('[data-bp-cmp-pick]').forEach(b => b.addEventListener('click', () => openComplaint(findRow(+b.dataset.bpCmpPick))));

    // Detail: customer panel and history
    root.querySelector('[data-bp-cmp-hist]')?.addEventListener('click', () => {
      S.cmp.histOpen = !S.cmp.histOpen;
      paintComplaints();
      if (S.cmp.histOpen) $('#bp-cmp-list .bp-cmph')?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    });
    root.querySelector('[data-bp-cmp-cust-retry]')?.addEventListener('click', () => {
      if (S.cmp.current) { delete S.cmp.cust[S.cmp.current.id]; paintComplaints(); }
    });
    root.querySelectorAll('[data-bp-cmp-htab]').forEach(b => b.addEventListener('click', () => { S.cmp.histTab = b.dataset.bpCmpHtab; paintComplaints(); }));
    root.querySelectorAll('[data-bp-cmp-sale]').forEach(b => b.addEventListener('click', () => {
      const id = b.dataset.bpCmpSale;
      S.cmp.saleOpen[id] = !S.cmp.saleOpen[id];
      paintComplaints();
    }));
    root.querySelectorAll('[data-bp-cmp-call]').forEach(a => a.addEventListener('click', e => {
      e.preventDefault();
      openExternal(`tel:${e.currentTarget.dataset.bpCmpCall.replace(/[^\d+]/g, '')}`);
    }));

    // Detail: chat and status
    const card = root.querySelector('.bp-cmpd-main[data-cmp]');
    if (!card) return;
    const id = +card.dataset.cmp;
    const chat = card.querySelector('[data-bp-chat]');
    if (chat) chat.scrollTop = chat.scrollHeight;
    card.querySelector('[data-bp-chat-retry]')?.addEventListener('click', () => {
      if (S.cmp.thread[id]) S.cmp.thread[id].error = false;
      paintComplaints();
      loadThread(id);
    });

    const ta = card.querySelector('[data-bp-cmp-reply]');
    const send = card.querySelector('[data-bp-chat-send]');
    const grow = () => { ta.style.height = 'auto'; ta.style.height = Math.min(ta.scrollHeight, 140) + 'px'; };
    if (ta) {
      grow();
      ta.addEventListener('input', () => {
        S.cmp.drafts[id] = ta.value;
        if (send && !S.cmp.thread[id]?.sending) send.disabled = !ta.value.trim();
        grow();
      });
      ta.addEventListener('keydown', e => {
        if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); sendChat(id); }
      });
    }
    send?.addEventListener('click', () => sendChat(id));

    card.querySelectorAll('[data-bp-cmp-act]').forEach(b => b.addEventListener('click', () => {
      switch (b.dataset.bpCmpAct) {
        case 'resolve': updateComplaint(id, { status: 'resolved' }, 'Marked resolved.'); return;
        case 'close':   updateComplaint(id, { status: 'closed' }, 'Complaint closed.'); return;
        case 'reopen':  updateComplaint(id, { status: 'in_progress' }, 'Complaint reopened.');
      }
    }));
  }

  // ── Sections: Contact ─────────────────────────────────────────────────────
  const SOCIALS = [
    ['facebook', 'fa-brands fa-facebook', 'Facebook', 'facebook.com/yourpage'],
    ['instagram', 'fa-brands fa-instagram', 'Instagram', 'instagram.com/yourshop'],
    ['tiktok', 'fa-brands fa-tiktok', 'TikTok', 'tiktok.com/@yourshop'],
    ['youtube', 'fa-brands fa-youtube', 'YouTube', 'youtube.com/@yourchannel'],
    ['x', 'fa-brands fa-x-twitter', 'X', 'x.com/yourshop'],
    ['linkedin', 'fa-brands fa-linkedin', 'LinkedIn', 'linkedin.com/company/you'],
  ];

  function field(key, label, ph, type = 'text', max = 150) {
    return `
      <div class="svc-form-group">
        <label class="svc-form-label">${label}</label>
        <input type="${type}" class="svc-form-input" data-bp="${key}" maxlength="${max}" placeholder="${esc(ph)}" value="${esc(S.page[key])}">
      </div>`;
  }

  function secContact() {
    const s = S.page.social_links || {};
    return `
      <section class="jt-sec" data-sec="contact">
        ${secHead('fa-address-card', 'Contact us', 'How customers reach you. Phone and WhatsApp become tap-to-call and tap-to-chat buttons on phones.')}
        <div class="job-grid-2">
          ${field('phone', 'Phone', 'e.g. 077 123 4567', 'tel', 40)}
          ${field('whatsapp', 'WhatsApp number', 'e.g. +94 77 123 4567', 'tel', 40)}
          ${field('email', 'Email', 'e.g. hello@yourshop.lk', 'email', 150)}
          ${field('website', 'Website', 'e.g. www.yourshop.lk', 'text', 300)}
        </div>
        ${richField('opening_hours', 'Opening hours', 'Mon - Sat: 9.00 am - 8.00 pm, Sunday: 10.00 am - 4.00 pm', 1000,
          '<i class="fa fa-circle-info"></i> Tip: make the days bold, or use a bulleted list for each day.')}
        <div class="svc-form-label" style="margin-top:2px">Social media</div>
        <div class="bp-social-grid">
          ${SOCIALS.map(([k, icon, name, ph]) => `
            <label class="bp-social"><i class="${icon}" title="${name}"></i><input type="text" class="svc-form-input" data-bp-social="${k}" maxlength="300" placeholder="${ph}" value="${esc(s[k])}"></label>`).join('')}
        </div>
      </section>`;
  }

  // ── Sections: Location ────────────────────────────────────────────────────
  function secLocation() {
    const p = S.page;
    return `
      <section class="jt-sec" data-sec="location">
        ${secHead('fa-map-location-dot', 'Location', 'Your address and a Google Maps link, so customers can get directions to your shop in one tap.')}
        <div class="svc-form-group">
          <label class="svc-form-label">Address</label>
          <textarea class="svc-form-input" data-bp="address" rows="2" maxlength="500" placeholder="e.g. No. 12, Main Street, Kandy">${esc(p.address)}</textarea>
        </div>
        <div class="svc-form-group">
          <label class="svc-form-label">Google Maps link</label>
          <div class="bp-inline">
            <input type="text" class="svc-form-input" data-bp="map_url" maxlength="1000" placeholder="https://maps.app.goo.gl/..." value="${esc(p.map_url)}">
            <button type="button" class="po-btn-ghost" id="bp-map-find" title="Open Google Maps to find your shop"><i class="fa fa-magnifying-glass-location"></i> Find on Google Maps</button>
          </div>
          <small class="bp-help"><i class="fa fa-circle-info"></i> In Google Maps, find your shop, tap <b>Share</b> and <b>Copy link</b>, then paste it here.</small>
        </div>
        ${mapCard()}
      </section>`;
  }

  function mapCard() {
    const p = S.page;
    const has = !!(p.map_url || p.address);
    return `
        <div class="bp-map-card${has ? '' : ' empty'}">
          <span class="bp-map-pin"><i class="fa fa-location-dot"></i></span>
          <span class="bp-row-text">
            <b>${esc(p.title || 'Your shop')}</b>
            <small>${has ? esc(p.address || 'Location from your Google Maps link') : 'Add an address or a Google Maps link to show the map on your page.'}</small>
          </span>
          ${has ? `<button type="button" class="po-btn-ghost" id="bp-map-test"><i class="fa fa-arrow-up-right-from-square"></i> Open in Google Maps</button>` : ''}
        </div>`;
  }

  // ── Sections: Publish & share ─────────────────────────────────────────────
  function secShare() {
    const p = S.page;
    const base = (p.url || '').replace(/[^/]+$/, '');
    return `
      <section class="jt-sec" data-sec="share">
        ${secHead('fa-qrcode', 'Publish & QR code', 'Put your page online, share the link and print the QR code at your counter, on receipts or on flyers.')}
        <label class="jt-toggle-row bp-publish${p.is_published ? ' on' : ''}">
          <span><b>${p.is_published ? 'Your page is published' : 'Publish your page'}</b><small>${p.is_published ? `Anyone with the link can see it.${p.view_count ? ` ${Number(p.view_count).toLocaleString()} visits so far.` : ''}` : 'Only you can see it in Preview until you publish.'}</small></span>
          <input type="checkbox" class="mac-switch" data-bp="is_published"${p.is_published ? ' checked' : ''}>
        </label>
        <div class="svc-form-group">
          <label class="svc-form-label">Web address</label>
          <div class="bp-inline">
            <span class="bp-url-field"><span class="bp-url-base"><bdi>${esc(base.replace(/^https?:\/\//, ''))}</bdi></span><input type="text" data-bp="slug" maxlength="70" value="${esc(p.slug)}" spellcheck="false"></span>
            <button type="button" class="po-btn-ghost" id="bp-copy-url" title="Copy link"><i class="fa fa-copy"></i> Copy</button>
            <button type="button" class="po-btn-ghost" id="bp-open-url" title="Open the public page"><i class="fa fa-arrow-up-right-from-square"></i> Open</button>
          </div>
          <small class="bp-help"><i class="fa fa-circle-info"></i> Lowercase letters, numbers and dashes. Changing it breaks QR codes you already printed.</small>
        </div>

        <div class="bp-qr">
          <div class="bp-qr-art"><canvas id="bp-qr-canvas" width="220" height="220"></canvas></div>
          <div class="bp-qr-side">
            <b>QR code for your page</b>
            <small>Customers scan it with their phone camera to open your page.${p.is_published ? '' : ' <span class="bp-out">Publish the page first, or the code opens a page that is not live yet.</span>'}</small>
            <div class="bp-qr-opts">
              <div class="crm-rep-ranges bp-seg" role="group" aria-label="QR colour">
                <button type="button" data-bp-qr-color="dark" class="${S.qr.color === 'dark' ? 'active' : ''}">Black</button>
                <button type="button" data-bp-qr-color="brand" class="${S.qr.color === 'brand' ? 'active' : ''}">Brand colour</button>
              </div>
              <select class="svc-form-input bp-qr-size" id="bp-qr-size" title="Image size">
                ${[512, 1024, 2048].map(n => `<option value="${n}"${S.qr.size === n ? ' selected' : ''}>${n} x ${n} px</option>`).join('')}
              </select>
            </div>
            <span class="bp-qr-btns">
              <button type="button" class="po-btn-primary" id="bp-qr-png"><i class="fa fa-download"></i> Download QR (PNG)</button>
              <button type="button" class="po-btn-ghost" id="bp-qr-poster"><i class="fa fa-image"></i> Download poster (PNG)</button>
            </span>
          </div>
        </div>

        <div class="svc-form-label" style="margin-top:2px">Search engines and link previews</div>
        <div class="job-grid-2">
          ${field('seo_title', 'Title shown in Google', p.title || 'Your business name', 'text', 160)}
          ${field('seo_description', 'Description', 'One or two sentences about your business', 'text', 320)}
        </div>
      </section>`;
  }

  // ── Binding ───────────────────────────────────────────────────────────────
  function bindAll(el) {
    const p = S.page;

    $('#bp-preview-btn')?.addEventListener('click', preview);
    $('#bp-refresh-btn')?.addEventListener('click', async () => {
      if (isDirty() && !(await appConfirm({ title: 'Reload?', message: 'Your unsaved changes will be lost.', confirmText: 'Reload', icon: 'fa-rotate', danger: true }))) return;
      load();
    });
    $('#bp-save')?.addEventListener('click', save);

    // Plain fields
    el.querySelectorAll('[data-bp]').forEach(inp => {
      const key = inp.dataset.bp;
      const evt = inp.type === 'checkbox' || inp.type === 'color' ? 'change' : 'input';
      inp.addEventListener(evt, () => {
        p[key] = inp.type === 'checkbox' ? inp.checked : inp.value;
        if (key === 'slug') { inp.value = inp.value.toLowerCase().replace(/[^a-z0-9-]/g, '-'); p.slug = inp.value; drawQrPreview(); }
        if (key === 'primary_color' || key === 'accent_color' || key === 'is_published' || key === 'customer_accounts') { render(); return; }
        markDirty();
      });
      if (inp.type === 'color') inp.addEventListener('input', () => {
        p[key] = inp.value;
        const small = inp.closest('.bp-color-field')?.querySelector('small');
        if (small) small.textContent = inp.value;
        markDirty();
      });
    });
    el.querySelectorAll('[data-bp="map_url"], [data-bp="address"], [data-bp="title"]').forEach(inp => inp.addEventListener('change', () => {
      const card = el.querySelector('.bp-map-card');
      if (card) card.outerHTML = mapCard();
      $('#bp-map-test')?.addEventListener('click', openMap);
    }));

    el.querySelectorAll('[data-bp-social]').forEach(inp => inp.addEventListener('input', () => {
      p.social_links = p.social_links || {};
      p.social_links[inp.dataset.bpSocial] = inp.value;
      markDirty();
    }));

    // Images
    el.querySelectorAll('[data-bp-upload]').forEach(b => b.addEventListener('click', () => uploadInto(b, url => { p[`${b.dataset.bpUpload}_url`] = url; render(); })));
    el.querySelectorAll('[data-bp-remove]').forEach(b => b.addEventListener('click', () => { p[`${b.dataset.bpRemove}_url`] = null; render(); }));

    // Design: a template brings its own parts (the part options stay)
    el.querySelectorAll('[data-bp-template]').forEach(b => b.addEventListener('click', () => {
      p.template = b.dataset.bpTemplate;
      p.layout = { ...(p.layout || {}), ...tplParts(p.template) };
      render();
    }));
    bindColors(el);

    // Customise parts
    el.querySelectorAll('[data-bp-device]').forEach(b => b.addEventListener('click', () => {
      if (S.device === b.dataset.bpDevice) return;
      S.device = b.dataset.bpDevice;
      render();
    }));
    el.querySelectorAll('[data-bp-page-device]').forEach(b => b.addEventListener('click', () => {
      if (S.pageDevice === b.dataset.bpPageDevice) return;
      S.pageDevice = b.dataset.bpPageDevice;
      render();
    }));
    el.querySelectorAll('[data-bp-part]').forEach(b => b.addEventListener('click', () => { S.partTab = b.dataset.bpPart; render(); }));
    el.querySelectorAll('[data-bp-variant-pick]').forEach(b => b.addEventListener('click', () => {
      p.layout = { ...(p.layout || {}), [S.partTab]: b.dataset.bpVariantPick };
      render();
    }));
    el.querySelectorAll('[data-bp-opt]').forEach(c => c.addEventListener('change', () => {
      p.layout = { ...(p.layout || {}), [c.dataset.bpOpt]: c.checked };
      render();
    }));
    el.querySelectorAll('[data-bp-opt-set]').forEach(b => b.addEventListener('click', () => {
      p.layout = { ...(p.layout || {}), [b.dataset.bpOptSet]: b.dataset.val };
      render();
    }));
    $('#bp-parts-reset')?.addEventListener('click', () => {
      p.layout = { ...(p.layout || {}), ...tplParts(p.template) };
      render();
    });

    // Layout
    el.querySelectorAll('[data-bp-sec-vis]').forEach(c => c.addEventListener('change', () => {
      p.sections[+c.dataset.bpSecVis].visible = c.checked;
      c.closest('.bp-sort-row').classList.toggle('off', !c.checked);
      markDirty();
    }));
    el.querySelectorAll('[data-bp-sec-move]').forEach(b => b.addEventListener('click', () => {
      const [i, d] = b.dataset.bpSecMove.split(':').map(Number);
      move(p.sections, i, i + d); render();
    }));
    makeSortable($('#bp-sections'), p.sections);

    // Banners
    $('#bp-banner-add')?.addEventListener('click', e => addBanner(e.currentTarget));
    el.querySelectorAll('[data-bp-banner-del]').forEach(b => b.addEventListener('click', async () => {
      if (!(await appConfirm({ title: 'Delete banner?', message: 'This banner will be removed from your page.', confirmText: '<i class="fa fa-trash"></i> Delete', icon: 'fa-trash', danger: true }))) return;
      p.banners.splice(+b.dataset.bpBannerDel, 1);
      render();
    }));
    el.querySelectorAll('[data-bp-banner-move]').forEach(b => b.addEventListener('click', () => {
      const [i, d] = b.dataset.bpBannerMove.split(':').map(Number);
      move(p.banners, i, i + d); render();
    }));
    el.querySelectorAll('[data-bp-banner]').forEach(inp => {
      const evt = inp.type === 'checkbox' ? 'change' : 'input';
      inp.addEventListener(evt, () => {
        const ban = p.banners[+inp.dataset.bpBanner];
        const f = inp.dataset.f;
        ban[f] = inp.type === 'checkbox' ? inp.checked : (inp.value === '' && (f === 'starts_at' || f === 'ends_at') ? null : inp.value);
        refreshBannerPreview(inp.closest('.bp-banner'), ban);
        markDirty();
      });
    });
    el.querySelectorAll('[data-bp-banner-img]').forEach(b => b.addEventListener('click', () => uploadInto(b, url => { p.banners[+b.dataset.bpBannerImg].image_url = url; render(); })));
    makeSortable($('#bp-banners'), p.banners, '.bp-banner');

    // Products
    el.querySelectorAll('[data-bp-prod-pick]').forEach(b => b.addEventListener('click', openProductPicker));
    bindProductRows();

    // Discounts / campaigns
    $('#bp-disc-auto')?.addEventListener('change', e => {
      S.discAuto = e.target.checked;
      if (!S.discAuto) S.discounts.forEach(d => { d.visible = true; });
      render();
    });
    $('#bp-camp-auto')?.addEventListener('change', e => {
      S.campAuto = e.target.checked;
      if (!S.campAuto) S.campaigns.forEach(c => { c.visible = true; });
      render();
    });
    el.querySelectorAll('[data-bp-disc]').forEach(c => c.addEventListener('change', () => {
      const d = S.discounts.find(x => x.id === +c.dataset.bpDisc);
      if (d) d.visible = c.checked;
      c.closest('.bp-pick').classList.toggle('on', c.checked);
      markDirty();
    }));
    el.querySelectorAll('[data-bp-camp]').forEach(c => c.addEventListener('change', () => {
      const x = S.campaigns.find(y => y.id === +c.dataset.bpCamp);
      if (x) x.visible = c.checked;
      c.closest('.bp-pick').classList.toggle('on', c.checked);
      markDirty();
    }));

    // Location
    $('#bp-map-find')?.addEventListener('click', () => {
      const q = strOrNull(p.address) || strOrNull(p.title) || '';
      openExternal(`https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(q)}`);
    });
    $('#bp-map-test')?.addEventListener('click', openMap);

    // Share
    $('#bp-copy-url')?.addEventListener('click', () => copyText(pageUrl()));
    $('#bp-open-url')?.addEventListener('click', () => (p.is_published ? openExternal(pageUrl()) : preview()));
    el.querySelectorAll('[data-bp-qr-color]').forEach(b => b.addEventListener('click', () => {
      S.qr.color = b.dataset.bpQrColor;
      el.querySelectorAll('[data-bp-qr-color]').forEach(x => x.classList.toggle('active', x === b));
      drawQrPreview();
    }));
    $('#bp-qr-size')?.addEventListener('change', e => { S.qr.size = +e.target.value; });
    $('#bp-qr-png')?.addEventListener('click', downloadQr);
    $('#bp-qr-poster')?.addEventListener('click', downloadPoster);
    drawQrPreview();

    // Complaints
    $('#bp-cmp-reload')?.addEventListener('click', () => { S.cmp.list = null; S.cmp.loading = false; S.cmp.cust = {}; render(); });
    const cmpBox = $('#bp-cmp-list');
    if (cmpBox) bindComplaints(cmpBox);
    bindAccounts(el);

    bindRichEditors(el);

    // Any other edit refreshes the unsaved note
    el.querySelector('#bp-content')?.addEventListener('input', markDirty);
  }

  // ── Colour picker ─────────────────────────────────────────────────────────
  // Live update while dragging the system colour picker or typing a hex code,
  // without rebuilding the window (that would close the open palette).
  function liveColor(el, key, hex) {
    S.page[key] = hex;
    el.querySelectorAll('.bp-design').forEach(s => { s.style.cssText = colorVars(); });
    const slot = el.querySelector(`.bp-cslot[data-slot="${key}"]`);
    if (slot) {
      const sw = slot.querySelector('.bp-cslot-sw');
      sw.classList.remove('auto');
      sw.style.setProperty('--c', hex);
      slot.querySelector('.bp-cslot-txt small').textContent = hex.toUpperCase();
      slot.querySelectorAll('.bp-csw').forEach(b => b.classList.toggle('on', b.dataset.hex === hex.toLowerCase()));
      slot.querySelector('.bp-cpop-auto')?.classList.remove('on');
    }
    markDirty();
  }

  function bindColors(el) {
    el.querySelectorAll('[data-bp-cslot]').forEach(b => b.addEventListener('click', () => {
      const slot = b.closest('.bp-cslot');
      const opening = !slot.classList.contains('open');
      el.querySelectorAll('.bp-cslot.open').forEach(s => s.classList.remove('open'));
      slot.classList.toggle('open', opening);
    }));
    el.querySelectorAll('[data-bp-tplfilter]').forEach(b => b.addEventListener('click', () => {
      S.tplFilter = b.dataset.bpTplfilter;
      render();
    }));
    el.querySelectorAll('[data-bp-cset]').forEach(b => b.addEventListener('click', () => {
      S.page[b.dataset.bpCset] = b.dataset.hex;
      render();
    }));
    el.querySelectorAll('[data-bp-cauto]').forEach(b => b.addEventListener('click', () => {
      S.page[b.dataset.bpCauto] = null;
      render();
    }));
    el.querySelectorAll('[data-bp-cnative]').forEach(inp => {
      inp.addEventListener('input', () => liveColor(el, inp.dataset.bpCnative, inp.value));
      inp.addEventListener('change', () => { S.page[inp.dataset.bpCnative] = inp.value; render(); });
    });
    el.querySelectorAll('[data-bp-chex]').forEach(inp => {
      const read = () => {
        let v = inp.value.trim();
        if (v && v[0] !== '#') v = `#${v}`;
        return HEX_RE.test(v) ? v.toLowerCase() : null;
      };
      inp.addEventListener('input', () => {
        const v = read();
        inp.classList.toggle('bad', !!inp.value.trim() && !v);
        if (v) liveColor(el, inp.dataset.bpChex, v);
      });
      inp.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); if (read()) render(); } });
    });
    el.querySelectorAll('[data-bp-theme]').forEach(b => b.addEventListener('click', () => {
      const t = THEMES.find(x => x[0] === b.dataset.bpTheme);
      if (!t) return;
      [, S.page.primary_color, S.page.accent_color, S.page.background_color, S.page.text_color] = t;
      render();
    }));
  }

  document.addEventListener('mousedown', e => {
    if (e.target.closest('.bp-cslot')) return;
    document.querySelectorAll(`#${MODAL_ID} .bp-cslot.open`).forEach(s => s.classList.remove('open'));
  });

  function openMap() {
    const p = S.page;
    const url = strOrNull(p.map_url) || (strOrNull(p.address) ? `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(p.address)}` : null);
    openExternal(url);
  }

  function refreshBannerPreview(card, ban) {
    const st = card?.querySelector('.bp-state');
    if (st) { const [cls, label] = bannerState(ban); st.className = `bp-state ${cls}`; st.textContent = label; }
  }

  // Pick an image, upload it, and add it as a new banner at the top.
  function addBanner(btn) {
    const p = S.page;
    if (p.banners.length >= S.options.max_banners) { toast(`You can have up to ${S.options.max_banners} banners.`, 'error'); return; }
    uploadInto(btn, url => {
      const b = { id: newId(), image_url: url, button_link: null, starts_at: null, ends_at: null, is_active: true };
      p.banners.unshift(b);
      render();
      setTimeout(() => document.querySelector(`.bp-banner[data-bid="${b.id}"]`)?.scrollIntoView({ behavior: 'smooth', block: 'center' }), 40);
    });
  }

  function move(arr, from, to) {
    if (to < 0 || to >= arr.length || from === to) return;
    const [x] = arr.splice(from, 1);
    arr.splice(to, 0, x);
  }

  // HTML5 drag & drop reordering for a list of [draggable][data-idx] rows.
  function makeSortable(container, arr, rowSel = '.bp-sort-row[draggable="true"]') {
    if (!container) return;
    let from = null;
    container.querySelectorAll(rowSel).forEach(row => {
      row.addEventListener('dragstart', e => {
        if (e.target.closest('input, textarea, select, button') && e.target !== row) { e.preventDefault(); return; }
        from = +row.dataset.idx;
        row.classList.add('dragging');
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', String(from));
      });
      row.addEventListener('dragend', () => {
        row.classList.remove('dragging');
        container.querySelectorAll('.drop-before, .drop-after').forEach(r => r.classList.remove('drop-before', 'drop-after'));
      });
      row.addEventListener('dragover', e => {
        if (from === null) return;
        e.preventDefault();
        const r = row.getBoundingClientRect();
        const after = e.clientY > r.top + r.height / 2;
        container.querySelectorAll('.drop-before, .drop-after').forEach(x => x.classList.remove('drop-before', 'drop-after'));
        if (+row.dataset.idx !== from) row.classList.add(after ? 'drop-after' : 'drop-before');
      });
      row.addEventListener('drop', e => {
        if (from === null) return;
        e.preventDefault();
        const r = row.getBoundingClientRect();
        const after = e.clientY > r.top + r.height / 2;
        let to = +row.dataset.idx + (after ? 1 : 0);
        if (from < to) to--;
        const f = from;
        from = null;
        if (to !== f) { move(arr, f, to); render(); }
      });
    });
  }

  // ── Uploads ───────────────────────────────────────────────────────────────
  async function uploadInto(btn, done) {
    const pick = await window.electronAPI.showOpenDialog({
      title: 'Choose an image',
      filters: [{ name: 'Images', extensions: ['png', 'jpg', 'jpeg', 'webp', 'gif'] }],
      properties: ['openFile'],
    });
    if (pick?.canceled || !pick?.filePaths?.length) return;
    const html = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Uploading...';
    const res = await window.electronAPI.apiUpload(API.fileManagerUploadPath(), pick.filePaths[0]);
    btn.disabled = false;
    btn.innerHTML = html;
    if (res.status === 201 && res.body?.data?.length) done(res.body.data[0].url);
    else toast(firstError(res, 'Upload failed.'), 'error');
  }

  // ── Product picker (in-window sheet) ──────────────────────────────────────
  // Browse and search products as tiles, tick several, then add them in one go.
  // Ticked = on the page: unticking a product that is already shown removes it.
  const PICK_FILTERS = [['all', 'All'], ['stock', 'In stock'], ['variants', 'With options']];

  function openProductPicker() {
    const win = document.querySelector(`#${MODAL_ID} .mac-window`);
    if (!win) return;
    win.querySelector('.bp-sheet-wrap')?.remove();
    const max = S.options.max_products;
    const P = {
      q: '', filter: 'all', rows: null, seq: 0, timer: null,
      picked: new Map(S.products.map(p => [p.id, p])),   // id => product, insertion order kept
    };
    const wrap = document.createElement('div');
    wrap.className = 'bp-sheet-wrap';
    wrap.innerHTML = `
      <div class="bp-picker" role="dialog" aria-modal="true" aria-label="Add products">
        <div class="bp-picker-head">
          <span class="bp-sheet-icon bp-picker-icon"><i class="fa fa-boxes-stacked"></i></span>
          <div class="bp-row-text"><b>Add products</b><small>Tick the products you want on your page. Up to ${max} products.</small></div>
          <button type="button" class="mac-close-btn" data-pk-close title="Close (Esc)"><i class="fa fa-xmark"></i></button>
        </div>
        <div class="bp-picker-tools">
          <div class="mac-search bp-search"><i class="fa fa-magnifying-glass"></i><input type="search" data-pk-q placeholder="Search by name or SKU" autocomplete="off"></div>
          <div class="crm-rep-ranges bp-seg" role="group" aria-label="Show">
            ${PICK_FILTERS.map(([k, l]) => `<button type="button" data-pk-filter="${k}" class="${k === 'all' ? 'active' : ''}">${l}</button>`).join('')}
          </div>
        </div>
        <div class="bp-picker-grid" data-pk-grid></div>
        <div class="bp-picker-foot">
          <span class="bp-picker-sum" data-pk-sum></span>
          <button type="button" class="po-btn-ghost" data-pk-close>Cancel</button>
          <button type="button" class="po-btn-primary" data-pk-done></button>
        </div>
      </div>`;

    const grid = wrap.querySelector('[data-pk-grid]');
    const input = wrap.querySelector('[data-pk-q]');

    const visibleRows = () => (P.rows || []).filter(r =>
      P.filter === 'stock' ? r.in_stock !== false : P.filter === 'variants' ? (r.variants?.length || 0) > 0 : true);

    const tile = r => {
      const on = P.picked.has(r.id);
      const nv = r.variants?.length || 0;
      const sale = r.sale_price !== null && r.sale_price !== undefined && Number(r.sale_price) < Number(r.price);
      return `
        <button type="button" class="bp-ptile${on ? ' on' : ''}${r.in_stock === false ? ' oos' : ''}" data-pk-id="${r.id}" aria-pressed="${on}">
          <span class="bp-ptile-check"><i class="fa fa-check"></i></span>
          <span class="bp-ptile-img">${r.image_url ? `<img src="${esc(r.image_url)}" alt="" loading="lazy">` : '<i class="fa fa-box"></i>'}
            ${nv ? `<span class="bp-ptile-tag"><i class="fa fa-layer-group"></i> ${nv} ${nv === 1 ? 'option' : 'options'}</span>` : ''}
          </span>
          <span class="bp-ptile-body">
            <b title="${esc(r.name)}">${esc(r.name)}</b>
            <small>${r.sku ? esc(r.sku) : '&nbsp;'}</small>
            <span class="bp-ptile-price">${sale ? `<span class="bp-sale">${money(r.sale_price)}</span> <s>${money(r.price)}</s>` : priceText(r)}</span>
            ${nv ? variantChips(r, 3) : ''}
            ${r.in_stock === false ? `<span class="bp-out bp-ptile-stock">${nv ? 'All options out of stock' : 'Out of stock'}</span>` : ''}
          </span>
        </button>`;
    };

    const paintGrid = () => {
      if (P.rows === null) {
        grid.innerHTML = '<div class="bp-res-empty bp-picker-empty"><i class="fa fa-spinner fa-spin"></i> Loading your products...</div>';
        return;
      }
      if (P.rows === false) {
        grid.innerHTML = `<div class="bp-res-empty bp-picker-empty"><i class="fa fa-triangle-exclamation"></i> ${esc(P.error)}</div>`;
        return;
      }
      const rows = visibleRows();
      grid.innerHTML = rows.length ? rows.map(tile).join('')
        : `<div class="bp-res-empty bp-picker-empty"><i class="fa fa-box-open"></i> No products found${P.q ? ` for "${esc(P.q)}"` : ''}${P.filter !== 'all' ? ' with this filter' : ''}.</div>`;
    };

    const paintFoot = () => {
      const ids = [...P.picked.keys()];
      const before = new Set(S.products.map(p => p.id));
      const add = ids.filter(id => !before.has(id)).length;
      const remove = [...before].filter(id => !P.picked.has(id)).length;
      const over = ids.length > max;
      wrap.querySelector('[data-pk-sum]').innerHTML = over
        ? `<span class="bp-out"><i class="fa fa-circle-exclamation"></i> ${ids.length} ticked - you can show up to ${max}. Untick ${ids.length - max}.</span>`
        : `<b>${ids.length}</b> / ${max} on your page${add ? ` · <span class="bp-sale">+${add} new</span>` : ''}${remove ? ` · <span class="bp-out">${remove} to remove</span>` : ''}`;
      const done = wrap.querySelector('[data-pk-done]');
      done.disabled = over || (!add && !remove);
      done.innerHTML = add && !remove ? `<i class="fa fa-plus"></i> Add ${add} ${add === 1 ? 'product' : 'products'}`
        : `<i class="fa fa-check"></i> ${add || remove ? 'Update page products' : 'Done'}`;
    };

    const load = async () => {
      const seq = ++P.seq;
      P.rows = null;
      paintGrid();
      const res = await API.businessProfileProducts(P.q);
      if (seq !== P.seq) return;
      if (res.status === 200) {
        P.rows = res.body?.data || [];
        // Keep fresh details (price, stock, options) for products already on the page
        P.rows.forEach(r => { if (P.picked.has(r.id)) P.picked.set(r.id, r); });
      } else {
        P.rows = false;
        P.error = res.status === 0 ? 'You are offline. Adding products needs an internet connection.' : firstError(res, 'Could not load your products.');
      }
      paintGrid();
    };

    const close = () => {
      document.removeEventListener('keydown', onKey, true);
      clearTimeout(P.timer);
      wrap.classList.add('out');
      setTimeout(() => wrap.remove(), 140);
    };

    const apply = () => {
      const fresh = P.picked;
      // Products already shown keep their place; new ones go to the end in the order ticked
      const kept = S.products.filter(p => fresh.has(p.id)).map(p => fresh.get(p.id));
      const keptIds = new Set(kept.map(p => p.id));
      const added = [...fresh.values()].filter(p => !keptIds.has(p.id));
      S.products = kept.concat(added).slice(0, max);
      close();
      render();
      markDirty();
      if (added.length) toast(`${added.length} ${added.length === 1 ? 'product' : 'products'} added. Save to update your page.`, 'success');
    };

    const onKey = e => {
      if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(); }
    };

    grid.addEventListener('click', e => {
      const t = e.target.closest('[data-pk-id]');
      if (!t) return;
      const id = +t.dataset.pkId;
      if (P.picked.has(id)) {
        P.picked.delete(id);
      } else {
        const r = (P.rows || []).find(x => x.id === id);
        if (!r) return;
        if (P.picked.size >= max) { toast(`You can show up to ${max} products.`, 'error'); return; }
        P.picked.set(id, r);
      }
      const on = P.picked.has(id);
      t.classList.toggle('on', on);
      t.setAttribute('aria-pressed', String(on));
      paintFoot();
    });
    input.addEventListener('input', () => {
      clearTimeout(P.timer);
      P.timer = setTimeout(() => { P.q = input.value.trim(); load(); }, 250);
    });
    wrap.querySelectorAll('[data-pk-filter]').forEach(b => b.addEventListener('click', () => {
      P.filter = b.dataset.pkFilter;
      wrap.querySelectorAll('[data-pk-filter]').forEach(x => x.classList.toggle('active', x === b));
      paintGrid();
    }));
    wrap.querySelectorAll('[data-pk-close]').forEach(b => b.addEventListener('click', close));
    wrap.querySelector('[data-pk-done]').addEventListener('click', apply);
    wrap.addEventListener('mousedown', e => { if (e.target === wrap) close(); });
    document.addEventListener('keydown', onKey, true);

    win.appendChild(wrap);
    paintFoot();
    load();
    setTimeout(() => input.focus(), 30);
  }

  function bindProductRows() {
    const list = $('#bp-products');
    if (!list) return;
    list.querySelectorAll('[data-bp-prod-del]').forEach(b => b.addEventListener('click', () => { S.products.splice(+b.dataset.bpProdDel, 1); render(); }));
    list.querySelectorAll('[data-bp-prod-move]').forEach(b => b.addEventListener('click', () => {
      const [i, d] = b.dataset.bpProdMove.split(':').map(Number);
      move(S.products, i, i + d); render();
    }));
    makeSortable(list, S.products);
  }

  // ── QR code ───────────────────────────────────────────────────────────────
  function pageUrl() {
    const p = S.page;
    return (p.url || '').replace(/[^/]+$/, '') + (p.slug || '');
  }

  function qrColor() {
    if (S.qr.color !== 'brand') return '#111111';
    // A very light brand colour would not scan - fall back to black
    const hex = (S.page.primary_color || '#111111').replace('#', '');
    const [r, g, b] = [0, 2, 4].map(i => parseInt(hex.slice(i, i + 2), 16));
    return (0.299 * r + 0.587 * g + 0.114 * b) > 170 ? '#111111' : `#${hex}`;
  }

  function qrMatrix(text) {
    const qr = qrcode(0, 'M');
    qr.addData(text);
    qr.make();
    return qr;
  }

  // Draw the code into ctx at (x, y), size px square, with a 4-module quiet zone.
  function drawQr(ctx, qr, x, y, size, color) {
    const n = qr.getModuleCount();
    const cell = size / (n + 8);
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(x, y, size, size);
    ctx.fillStyle = color;
    for (let r = 0; r < n; r++) {
      for (let c = 0; c < n; c++) {
        if (qr.isDark(r, c)) ctx.fillRect(Math.floor(x + (c + 4) * cell), Math.floor(y + (r + 4) * cell), Math.ceil(cell), Math.ceil(cell));
      }
    }
  }

  function drawQrPreview() {
    const cv = $('#bp-qr-canvas');
    if (!cv || typeof qrcode !== 'function') return;
    const ctx = cv.getContext('2d');
    ctx.clearRect(0, 0, cv.width, cv.height);
    if (!SLUG_RE.test(S.page.slug || '')) return;
    drawQr(ctx, qrMatrix(pageUrl()), 0, 0, cv.width, qrColor());
  }

  function fileBase() {
    return `${S.page.slug || 'business'}-qr`;
  }

  function downloadCanvas(cv, name) {
    const a = document.createElement('a');
    a.href = cv.toDataURL('image/png');
    a.download = name;
    document.body.appendChild(a);
    a.click();
    a.remove();
  }

  function guardQr() {
    if (!SLUG_RE.test(S.page.slug || '')) { toast('Fix the web address first.', 'error'); return false; }
    if (S.saved && JSON.parse(S.saved).slug !== S.page.slug) { toast('Save your new web address first, so the QR code opens the right page.', 'error'); return false; }
    return true;
  }

  function downloadQr() {
    if (!guardQr()) return;
    const size = S.qr.size;
    const cv = document.createElement('canvas');
    cv.width = cv.height = size;
    drawQr(cv.getContext('2d'), qrMatrix(pageUrl()), 0, 0, size, qrColor());
    downloadCanvas(cv, `${fileBase()}.png`);
  }

  function loadImage(url) {
    return new Promise(resolve => {
      if (!url) { resolve(null); return; }
      const img = new Image();
      img.crossOrigin = 'anonymous';
      img.onload = () => resolve(img);
      img.onerror = () => resolve(null);
      img.src = url;
    });
  }

  function roundRect(ctx, x, y, w, h, r) {
    ctx.beginPath();
    ctx.moveTo(x + r, y);
    ctx.arcTo(x + w, y, x + w, y + h, r);
    ctx.arcTo(x + w, y + h, x, y + h, r);
    ctx.arcTo(x, y + h, x, y, r);
    ctx.arcTo(x, y, x + w, y, r);
    ctx.closePath();
  }

  function fitText(ctx, text, maxW, startPx, weight = 700) {
    let px = startPx;
    do { ctx.font = `${weight} ${px}px -apple-system, "Segoe UI", Roboto, sans-serif`; px -= 2; } while (ctx.measureText(text).width > maxW && px > 14);
  }

  // A4-ratio poster: brand header with logo + name, big QR, call to action and the link.
  async function downloadPoster() {
    if (!guardQr()) return;
    const btn = $('#bp-qr-poster');
    btn.disabled = true;
    try {
      const logo = await loadImage(S.page.logo_url);
      try {
        downloadCanvas(paintPoster(logo), `${S.page.slug || 'business'}-poster.png`);
      } catch {
        // The logo's host does not allow exporting it from a canvas: leave it out
        downloadCanvas(paintPoster(null), `${S.page.slug || 'business'}-poster.png`);
        if (logo) toast('Your logo could not be added to the poster, so it was left out.', 'info');
      }
    } finally {
      btn.disabled = false;
    }
  }

  function paintPoster(logo) {
    const p = S.page;
    const W = 1240, H = 1754;
    const cv = document.createElement('canvas');
    cv.width = W; cv.height = H;
    const ctx = cv.getContext('2d');
    const primary = p.primary_color || '#2563eb';
    const accent = p.accent_color || '#f59e0b';

    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, W, H);
    const g = ctx.createLinearGradient(0, 0, W, 520);
    g.addColorStop(0, primary);
    g.addColorStop(1, accent);
    ctx.fillStyle = g;
    ctx.fillRect(0, 0, W, 520);

    let textTop = 250;
    if (logo) {
      const s = 180;
      ctx.save();
      roundRect(ctx, W / 2 - s / 2 - 10, 70, s + 20, s + 20, 36);
      ctx.fillStyle = '#ffffff';
      ctx.fill();
      roundRect(ctx, W / 2 - s / 2, 80, s, s, 28);
      ctx.clip();
      const k = Math.min(s / logo.width, s / logo.height);
      ctx.drawImage(logo, W / 2 - (logo.width * k) / 2, 80 + s / 2 - (logo.height * k) / 2, logo.width * k, logo.height * k);
      ctx.restore();
      textTop = 350;
    }

    ctx.fillStyle = '#ffffff';
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    fitText(ctx, p.title || 'Our shop', W - 160, 76);
    ctx.fillText(p.title || 'Our shop', W / 2, textTop + 20);
    if (p.tagline) {
      fitText(ctx, p.tagline, W - 200, 36, 500);
      ctx.globalAlpha = 0.9;
      ctx.fillText(p.tagline, W / 2, textTop + 100);
      ctx.globalAlpha = 1;
    }

    // QR card
    const qs = 760, qx = (W - qs) / 2, qy = 600;
    ctx.save();
    ctx.shadowColor = 'rgba(0,0,0,.14)';
    ctx.shadowBlur = 40;
    ctx.shadowOffsetY = 12;
    roundRect(ctx, qx - 30, qy - 30, qs + 60, qs + 60, 40);
    ctx.fillStyle = '#ffffff';
    ctx.fill();
    ctx.restore();
    drawQr(ctx, qrMatrix(pageUrl()), qx, qy, qs, qrColor());

    ctx.fillStyle = '#111827';
    fitText(ctx, 'Scan to see our offers', W - 160, 64);
    ctx.fillText('Scan to see our offers', W / 2, 1480);
    ctx.fillStyle = '#6b7280';
    fitText(ctx, 'Products, discounts, location and contact details', W - 160, 32, 500);
    ctx.fillText('Products, discounts, location and contact details', W / 2, 1550);
    ctx.fillStyle = primary;
    fitText(ctx, pageUrl().replace(/^https?:\/\//, ''), W - 160, 34, 600);
    ctx.fillText(pageUrl().replace(/^https?:\/\//, ''), W / 2, 1640);

    return cv;
  }

  // ── Save ──────────────────────────────────────────────────────────────────
  function buildBody() {
    const p = S.page;
    const social = {};
    Object.entries(p.social_links || {}).forEach(([k, v]) => { const u = withScheme(v); if (u) social[k] = u; });
    return {
      slug: (p.slug || '').trim(),
      title: (p.title || '').trim(),
      tagline: strOrNull(p.tagline),
      about: strOrNull(p.about),
      logo_url: p.logo_url || null,
      background_url: p.background_url || null,
      template: p.template,
      primary_color: p.primary_color,
      accent_color: p.accent_color,
      background_color: p.background_color || null,
      text_color: p.text_color || null,
      layout: { ...(p.layout || {}) },
      sections: (p.sections || []).map(s => ({ key: s.key, visible: !!s.visible })),
      product_ids: S.products.map(x => x.id),
      discount_ids: S.discAuto ? null : S.discounts.filter(d => d.visible).map(d => d.id),
      campaign_ids: S.campAuto ? null : S.campaigns.filter(c => c.visible).map(c => c.id),
      banners: (p.banners || []).map(b => ({
        id: b.id, image_url: b.image_url, button_link: withScheme(b.button_link),
        starts_at: b.starts_at || null, ends_at: b.ends_at || null, is_active: !!b.is_active,
      })),
      phone: strOrNull(p.phone),
      whatsapp: strOrNull(p.whatsapp),
      email: strOrNull(p.email),
      website: withScheme(p.website),
      address: strOrNull(p.address),
      opening_hours: strOrNull(p.opening_hours),
      map_url: strOrNull(p.map_url),
      social_links: social,
      seo_title: strOrNull(p.seo_title),
      seo_description: strOrNull(p.seo_description),
      is_published: !!p.is_published,
      customer_accounts: p.customer_accounts !== false,
    };
  }

  function showError(msg, sec) {
    // Open the tab with the problem, then show the message at its top
    if (sec && sec !== S.tab && $('#bp-content')) goTab(sec);
    const a = $('#bp-alert');
    if (!a) { toast(msg, 'error'); return; }
    a.textContent = msg;
    a.style.display = '';
    $('#bp-content').scrollTo({ top: 0, behavior: 'smooth' });
  }

  function validate(body) {
    if (!body.title) return ['Enter the business name shown on the page.', 'branding'];
    if (!SLUG_RE.test(body.slug)) return ['The web address may only contain lowercase letters, numbers and single dashes.', 'share'];
    if (body.map_url && !MAP_RE.test(body.map_url)) return ['Paste a Google Maps link (google.com/maps or maps.app.goo.gl).', 'location'];
    if (body.email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(body.email)) return ['Enter a valid email address.', 'contact'];
    const bad = body.banners.findIndex(b => !b.image_url);
    if (bad >= 0) return [`Banner ${bad + 1} needs an image.`, 'banners'];
    const badDate = body.banners.findIndex(b => b.starts_at && b.ends_at && b.ends_at < b.starts_at);
    if (badDate >= 0) return [`Banner ${badDate + 1}: the end date must be on or after the start date.`, 'banners'];
    return null;
  }

  const ERR_SECTION = [
    [/^(title|tagline|about|logo_url|background_url)/, 'branding'], [/^(template|primary_color|accent_color|background_color|text_color)/, 'design'],
    [/^layout/, 'parts'], [/^sections/, 'layout'], [/^banners/, 'banners'], [/^product_ids/, 'products'], [/^discount_ids/, 'discounts'],
    [/^campaign_ids/, 'campaigns'], [/^(phone|whatsapp|email|website|opening_hours|social_links)/, 'contact'],
    [/^(address|map_url)/, 'location'], [/^(slug|seo_|is_published)/, 'share'], [/^customer_accounts/, 'customers'],
  ];

  async function save() {
    if (S.saving) return;
    const body = buildBody();
    const bad = validate(body);
    if (bad) { showError(bad[0], bad[1]); return; }
    $('#bp-alert')?.style.setProperty('display', 'none');
    clearTimeout(S.flashTimer);
    S.flash = false;
    S.saving = true;
    syncSaveBtn();
    const wasPublished = JSON.parse(S.saved || '{}').is_published;
    // Keep the saving animation on screen long enough to be seen on a fast connection
    const [res] = await Promise.all([API.businessProfileUpdate(body), new Promise(r => setTimeout(r, 500))]);
    S.saving = false;
    if (res.status >= 200 && res.status < 300 && res.body?.data) {
      applyData(res.body.data);
      S.flash = true;
      if (isOpen()) render();
      S.flashTimer = setTimeout(() => { S.flash = false; syncSaveBtn(); }, 2200);
      if (body.is_published && !wasPublished) toast('Your page is live. Share the link or download the QR code.', 'info');
      return true;
    }
    syncSaveBtn();
    const key = Object.keys(res.body?.errors || {})[0] || '';
    const sec = (ERR_SECTION.find(([re]) => re.test(key)) || [])[1];
    showError(res.status === 0 ? 'You are offline. Connect to the internet to save your business profile.' : firstError(res, 'Could not save the business profile.'), sec);
    return false;
  }

  async function preview() {
    if (isDirty()) {
      const ok = await appConfirm({ title: 'Save and preview?', message: 'Preview shows the saved page. Save your changes first?', confirmText: '<i class="fa fa-check"></i> Save and preview', icon: 'fa-eye' });
      if (!ok || !(await save())) return;
    }
    openExternal(S.page.preview_url || pageUrl());
  }

  // ── Account menu pill: Live / Draft (filled once the profile has been opened) ──
  function syncPill() {
    const pill = $('#tpm-bp-pill');
    if (!pill || !S.page) return;
    pill.textContent = S.page.is_published ? 'Live' : 'Draft';
    pill.className = `tpm-bp-pill ${S.page.is_published ? 'live' : 'draft'}`;
  }

  // ── Entry point ───────────────────────────────────────────────────────────
  document.getElementById('tpm-business-profile')?.addEventListener('click', open);

  // Ctrl+S / Cmd+S saves while the editor is the open window
  document.addEventListener('keydown', e => {
    if (!(e.ctrlKey || e.metaKey) || e.key.toLowerCase() !== 's' || !isOpen() || !S.page) return;
    if (document.querySelector(`#${MODAL_ID} .bp-sheet-wrap`) || $('#app-confirm-modal')?.style.display === 'flex') return;
    e.preventDefault();
    if (isDirty()) save();
  });
  window.openBusinessProfile = open;
})();
