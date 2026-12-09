'use strict';

// ── Shared rich text editor ─────────────────────────────────────────────────
// RichText.mount(textarea, { max, placeholder }) hides the textarea and shows a
// contenteditable editor (bold, italic, underline, headings, lists, quote,
// divider, links) in its place. The textarea keeps the value as basic HTML, so
// code that reads or writes textarea.value keeps working; call
// RichText.refresh(textarea) after setting the value from code.
// The server cleans the HTML again (HTMLPurifier). Styles: .bp-rte in
// css/business-profile.css.
const RichText = (() => {
  const TOOLS = [
    ['bold', 'fa-bold', 'Bold (Ctrl+B)'],
    ['italic', 'fa-italic', 'Italic (Ctrl+I)'],
    ['underline', 'fa-underline', 'Underline (Ctrl+U)'],
    ['strikeThrough', 'fa-strikethrough', 'Strikethrough'],
    '|',
    ['h2', 'fa-heading', 'Heading'],
    ['h3', 'fa-font', 'Subheading'],
    ['insertUnorderedList', 'fa-list-ul', 'Bulleted list'],
    ['insertOrderedList', 'fa-list-ol', 'Numbered list'],
    ['blockquote', 'fa-quote-left', 'Quote'],
    ['insertHorizontalRule', 'fa-minus', 'Divider line'],
    '|',
    ['link', 'fa-link', 'Add link (Ctrl+K)'],
    ['unlink', 'fa-link-slash', 'Remove link'],
    '|',
    ['removeFormat', 'fa-eraser', 'Clear formatting'],
    ['undo', 'fa-rotate-left', 'Undo (Ctrl+Z)'],
    ['redo', 'fa-rotate-right', 'Redo (Ctrl+Y)'],
  ];
  const STATE_CMDS = ['bold', 'italic', 'underline', 'strikeThrough', 'insertUnorderedList', 'insertOrderedList'];
  const BLOCK_CMDS = ['h2', 'h3', 'blockquote'];
  const TAGS = {
    P: 'p', BR: 'br', HR: 'hr', B: 'strong', STRONG: 'strong', I: 'em', EM: 'em', U: 'u', S: 's', STRIKE: 's', DEL: 's',
    H1: 'h2', H2: 'h2', H3: 'h3', H4: 'h3', H5: 'h3', H6: 'h3', UL: 'ul', OL: 'ol', LI: 'li', BLOCKQUOTE: 'blockquote', A: 'a',
  };
  const DROP = new Set(['SCRIPT', 'STYLE', 'TEMPLATE', 'IFRAME', 'OBJECT', 'EMBED', 'HEAD', 'META', 'LINK', 'TITLE', 'NOSCRIPT', 'SVG', 'IMG', 'VIDEO', 'AUDIO', 'CANVAS']);
  const BLOCKS = 'p,div,ul,ol,li,h1,h2,h3,h4,h5,h6,blockquote,table';

  const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const isHtml = v => /<\/?(p|br|hr|b|strong|i|em|u|s|strike|del|h[1-6]|ul|ol|li|blockquote|a|div|span)\b[^>]*>/i.test(v || '');

  function href(raw) {
    const v = (raw || '').trim();
    if (!v) return null;
    if (/^(https?:|mailto:|tel:)/i.test(v)) return v;
    if (/^[^\s@/]+@[^\s@/]+\.[^\s@/]+$/.test(v)) return `mailto:${v}`;
    if (/^\+?[\d\s()-]{6,}$/.test(v)) return `tel:${v.replace(/[^\d+]/g, '')}`;
    if (/^[a-z][a-z0-9+.-]*:/i.test(v)) return null; // javascript:, data:, file: ...
    return `https://${v.replace(/^\/+/, '')}`;
  }

  /** Keep only the allowed tags (pasted Word / web content, stored values). Output is safe to innerHTML. */
  function clean(html) {
    const tpl = document.createElement('template');
    tpl.innerHTML = html || '';
    const walk = node => {
      let out = '';
      node.childNodes.forEach(n => {
        if (n.nodeType === Node.TEXT_NODE) { out += esc(n.nodeValue); return; }
        if (n.nodeType !== Node.ELEMENT_NODE || DROP.has(n.tagName.toUpperCase())) return;
        const name = n.tagName.toUpperCase();
        let inner = walk(n);
        if (name === 'BR' || name === 'HR') { out += `<${TAGS[name]}>`; return; }
        if (name === 'DIV') { out += n.querySelector(BLOCKS) ? inner : `<p>${inner}</p>`; return; }
        if (name === 'A') { const h = href(n.getAttribute('href')); out += h ? `<a href="${esc(h)}">${inner}</a>` : inner; return; }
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
        const tag = TAGS[name];
        out += tag ? `<${tag}>${inner}</${tag}>` : inner;
      });
      return out;
    };
    return walk(tpl.content).replace(/<(p|h2|h3|li|blockquote|strong|em|u|s)>(\s|&nbsp;)*<\/\1>/g, '');
  }

  /** Plain text (old values, pasted text) as paragraphs and line breaks. */
  const fromText = text => (text || '').replace(/\r/g, '').split(/\n{2,}/)
    .filter(p => p.trim() !== '').map(p => `<p>${esc(p.trim()).replace(/\n/g, '<br>')}</p>`).join('');

  const toEditor = v => !v ? '' : (isHtml(v) ? clean(v) : fromText(v));
  const textLen = body => (body.innerText || '').replace(/\s+/g, ' ').trim().length;
  const hasContent = body => textLen(body) > 0 || !!body.querySelector('li,hr');

  function mount(ta, opts = {}) {
    if (!ta || ta._rte) return;
    const max = opts.max || 0;
    const box = document.createElement('div');
    box.className = 'bp-rte rte-mounted';
    box.innerHTML = `
      <div class="bp-rte-bar" role="toolbar" aria-label="Formatting">
        ${TOOLS.map(t => t === '|' ? '<span class="bp-rte-sep"></span>'
          : `<button type="button" class="bp-rte-btn" data-cmd="${t[0]}" title="${t[2]}" aria-label="${t[2]}"><i class="fa ${t[1]}"></i></button>`).join('')}
      </div>
      <div class="bp-rte-link" hidden>
        <i class="fa fa-link"></i>
        <input type="text" class="po-field-input" placeholder="https://..., email or phone number" spellcheck="false">
        <button type="button" class="po-btn-primary" data-rte-link="apply">Apply</button>
        <button type="button" class="po-btn-ghost" data-rte-link="cancel">Cancel</button>
      </div>
      <div class="bp-rte-body" contenteditable="true" role="textbox" aria-multiline="true" spellcheck="true"></div>
      <div class="bp-rte-foot"><span class="bp-rte-count"></span></div>`;
    ta.hidden = true;
    ta.style.display = 'none';
    ta.after(box);

    const body = box.querySelector('.bp-rte-body');
    const linkRow = box.querySelector('.bp-rte-link');
    const linkInput = linkRow.querySelector('input');
    const counter = box.querySelector('.bp-rte-count');
    body.dataset.placeholder = opts.placeholder ?? ta.placeholder ?? '';
    if (ta.id) body.setAttribute('aria-label', document.querySelector(`label[for="${ta.id}"]`)?.textContent || '');
    let savedRange = null;

    const count = () => {
      const n = textLen(body);
      counter.textContent = max ? `${n.toLocaleString()} / ${max.toLocaleString()}` : '';
      counter.classList.toggle('over', !!max && n > max);
      box.classList.toggle('empty', !hasContent(body));
    };
    // Write the editor back into the textarea (runs before the input event bubbles up).
    const store = () => { ta.value = hasContent(body) ? clean(body.innerHTML) : ''; count(); refreshState(); };
    const exec = (cmd, val = null) => {
      body.focus();
      document.execCommand(cmd, false, val);
      store();
      body.dispatchEvent(new Event('input', { bubbles: true }));
    };
    const block = tag => exec('formatBlock', (document.queryCommandValue('formatBlock') || '').toLowerCase() === tag ? 'p' : tag);
    const anchorAtCaret = () => {
      const sel = window.getSelection();
      const n = sel && sel.rangeCount ? sel.getRangeAt(0).commonAncestorContainer : null;
      const a = n && (n.nodeType === 1 ? n : n.parentElement)?.closest('a');
      return a && body.contains(a) ? a : null;
    };

    const openLink = () => {
      const sel = window.getSelection();
      if (!sel.rangeCount || !body.contains(sel.anchorNode)) body.focus();
      savedRange = sel.rangeCount ? sel.getRangeAt(0).cloneRange() : null;
      linkInput.value = anchorAtCaret()?.getAttribute('href')?.replace(/^(mailto:|tel:)/, '') || '';
      linkRow.hidden = false;
      linkInput.focus();
      linkInput.select();
    };
    const closeLink = () => {
      linkRow.hidden = true;
      body.focus();
      if (savedRange) { const sel = window.getSelection(); sel.removeAllRanges(); sel.addRange(savedRange); }
    };
    const applyLink = () => {
      const h = href(linkInput.value);
      if (linkInput.value.trim() && !h) { window.toast?.('Use a web address, email or phone number.', 'error'); return; }
      closeLink();
      if (!h) { exec('unlink'); return; }
      const a = anchorAtCaret();
      if (a && window.getSelection().isCollapsed) { a.setAttribute('href', h); body.dispatchEvent(new Event('input', { bubbles: true })); return; }
      if (window.getSelection().isCollapsed) exec('insertHTML', `<a href="${esc(h)}">${esc(linkInput.value.trim())}</a>&nbsp;`);
      else exec('createLink', h);
    };

    // Toolbar: mousedown keeps the text selection in the editor.
    box.querySelectorAll('.bp-rte-btn').forEach(b => {
      b.addEventListener('mousedown', e => e.preventDefault());
      b.addEventListener('click', () => {
        const cmd = b.dataset.cmd;
        if (cmd === 'link') openLink();
        else if (BLOCK_CMDS.includes(cmd)) block(cmd);
        else if (cmd === 'removeFormat') {
          exec('removeFormat');
          if (BLOCK_CMDS.includes((document.queryCommandValue('formatBlock') || '').toLowerCase())) exec('formatBlock', 'p');
        } else exec(cmd);
      });
    });
    linkRow.querySelector('[data-rte-link="apply"]').addEventListener('click', applyLink);
    linkRow.querySelector('[data-rte-link="cancel"]').addEventListener('click', closeLink);
    linkInput.addEventListener('keydown', e => {
      if (e.key === 'Enter') { e.preventDefault(); applyLink(); }
      if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); closeLink(); }
    });

    body.addEventListener('focus', () => document.execCommand('defaultParagraphSeparator', false, 'p'));
    body.addEventListener('input', store);
    body.addEventListener('keydown', e => {
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); openLink(); }
    });
    body.addEventListener('paste', e => {
      e.preventDefault();
      const html = e.clipboardData.getData('text/html');
      const text = e.clipboardData.getData('text/plain');
      if (html) exec('insertHTML', clean(html.replace(/<!--[\s\S]*?-->/g, '')));
      else if (/\n/.test(text)) exec('insertHTML', fromText(text));
      else exec('insertText', text);
    });
    body.addEventListener('drop', e => { if (e.dataTransfer?.files?.length) e.preventDefault(); });
    // Ctrl+click opens a link in the browser, not inside the app window.
    body.addEventListener('click', e => {
      const a = e.target.closest('a');
      if (!a) return;
      e.preventDefault();
      if ((e.ctrlKey || e.metaKey) && /^https?:/i.test(a.href)) {
        if (window.electronAPI?.openExternal) window.electronAPI.openExternal(a.href);
        else window.open(a.href, '_blank');
      }
    });

    ta._rte = { body, count, refresh: () => { body.innerHTML = toEditor(ta.value); count(); } };
    ta._rte.refresh();
  }

  /** Reload the editor from its textarea's value (after setting it from code). */
  const refresh = ta => ta?._rte?.refresh();

  /** Put new content in the editor as if the user typed it (marks the form as changed). */
  function set(ta, html) {
    if (!ta?._rte) return;
    ta.value = clean(html);
    ta._rte.refresh();
    ta._rte.body.dispatchEvent(new Event('input', { bubbles: true }));
  }

  /** True when the editor has no text. */
  const isEmpty = ta => !ta?._rte || !hasContent(ta._rte.body);

  /** Highlight the toolbar buttons that match the formatting at the caret. */
  function refreshState() {
    const sel = window.getSelection();
    document.querySelectorAll('.rte-mounted').forEach(box => {
      const body = box.querySelector('.bp-rte-body');
      const inside = !!(sel && sel.rangeCount && body.contains(sel.anchorNode));
      const blockTag = inside ? (document.queryCommandValue('formatBlock') || '').toLowerCase() : '';
      box.classList.toggle('focus', inside);
      box.querySelectorAll('.bp-rte-btn').forEach(b => {
        const cmd = b.dataset.cmd;
        let on = false;
        if (inside) {
          if (STATE_CMDS.includes(cmd)) on = document.queryCommandState(cmd);
          else if (BLOCK_CMDS.includes(cmd)) on = blockTag === cmd;
          else if (cmd === 'link') { const n = sel.anchorNode; on = !!(n && (n.nodeType === 1 ? n : n.parentElement)?.closest('a')); }
        }
        b.classList.toggle('on', on);
      });
    });
  }
  document.addEventListener('selectionchange', refreshState);

  return { mount, refresh, set, isEmpty, clean, fromText };
})();
