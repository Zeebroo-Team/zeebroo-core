// ── SearchSelect: searchable dropdown that wraps a native <select> ─────────
// The native <select> stays in the DOM (hidden) and remains the source of truth:
// existing code can keep reading/writing .value, replacing .innerHTML and
// listening for 'change'. The custom trigger + popover mirror it.
//
//   SearchSelect.enhance(selectEl, { placeholder, search: 'auto' | true | false, searchText, emptyText, minWidth })
//   SearchSelect.enhanceAll(root)
//   SearchSelect.closeAll()
(function () {
  const VALUE = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value');
  const INDEX = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'selectedIndex');
  const SEARCH_MIN = 8; // show the search box when there are at least this many options
  let current = null;   // the instance whose popover is open

  const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  function highlight(text, q) {
    if (!q) return esc(text);
    const i = text.toLowerCase().indexOf(q);
    if (i < 0) return esc(text);
    return esc(text.slice(0, i)) + '<mark>' + esc(text.slice(i, i + q.length)) + '</mark>' + esc(text.slice(i + q.length));
  }

  function enhance(sel, opts = {}) {
    if (!sel || sel._ss) return sel?._ss;

    const wrap = document.createElement('div');
    wrap.className = 'ss';
    sel.parentNode.insertBefore(wrap, sel);
    wrap.appendChild(sel);
    sel.classList.add('ss-native');
    sel.tabIndex = -1;
    sel.setAttribute('aria-hidden', 'true');

    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'ss-trigger';
    btn.setAttribute('aria-haspopup', 'listbox');
    btn.setAttribute('aria-expanded', 'false');
    btn.innerHTML = '<span class="ss-value"></span><i class="fa fa-chevron-down ss-caret" aria-hidden="true"></i>';
    wrap.appendChild(btn);
    if (sel.id) {
      btn.id = sel.id + '-ss';
      document.querySelectorAll(`label[for="${sel.id}"]`).forEach(l => { l.htmlFor = btn.id; });
    }

    const inst = { sel, wrap, btn, pop: null, open, close, refresh };
    sel._ss = inst;

    // Programmatic .value / .selectedIndex writes don't fire events: hook them so the label follows
    Object.defineProperty(sel, 'value', {
      configurable: true,
      get() { return VALUE.get.call(this); },
      set(v) { VALUE.set.call(this, v); refresh(); },
    });
    Object.defineProperty(sel, 'selectedIndex', {
      configurable: true,
      get() { return INDEX.get.call(this); },
      set(v) { INDEX.set.call(this, v); refresh(); },
    });
    new MutationObserver(refresh).observe(sel, { childList: true, subtree: true, attributes: true, attributeFilter: ['disabled'] });
    sel.addEventListener('change', refresh);
    sel.addEventListener('focus', () => btn.focus({ preventScroll: true })); // a click on a <label> around the select lands here

    btn.addEventListener('click', () => (inst.pop ? close() : open()));
    btn.addEventListener('keydown', e => {
      if (['ArrowDown', 'ArrowUp', 'Enter', ' '].includes(e.key)) { e.preventDefault(); open(); }
      else if (e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) { e.preventDefault(); open(e.key); }
    });

    refresh();
    return inst;

    function refresh() {
      const o = sel.selectedOptions[0];
      const txt = o ? o.textContent.trim() : '';
      btn.querySelector('.ss-value').textContent = txt || opts.placeholder || 'Select…';
      btn.classList.toggle('is-placeholder', !o || o.value === '');
      btn.disabled = sel.disabled;
    }

    function open(initialQuery) {
      if (sel.disabled) return;
      if (current && current !== inst) current.close(false);
      if (inst.pop) return;

      const optCount = sel.options.length;
      const withSearch = opts.search === true || (opts.search !== false && optCount >= SEARCH_MIN);

      const pop = document.createElement('div');
      pop.className = 'ss-pop';
      pop.tabIndex = -1;
      pop.innerHTML =
        (withSearch
          ? `<div class="ss-search">
               <i class="fa fa-magnifying-glass" aria-hidden="true"></i>
               <input type="text" class="ss-input" placeholder="${esc(opts.searchText || 'Search…')}" autocomplete="off" spellcheck="false" aria-label="Search options">
               <button type="button" class="ss-x" title="Close" aria-label="Close"><i class="fa fa-xmark"></i></button>
             </div>`
          : '') +
        '<div class="ss-list" role="listbox"></div><div class="ss-empty" style="display:none">' + esc(opts.emptyText || 'No matches found') + '</div>';
      document.body.appendChild(pop);
      inst.pop = pop;
      current = inst;
      btn.classList.add('is-open');
      btn.setAttribute('aria-expanded', 'true');

      const list  = pop.querySelector('.ss-list');
      const empty = pop.querySelector('.ss-empty');
      const input = pop.querySelector('.ss-input');
      const xBtn  = pop.querySelector('.ss-x');
      let items = [];      // rendered, selectable item elements
      let active = -1;

      function render(q) {
        q = (q || '').trim().toLowerCase();
        let html = '';
        let shown = 0;
        const addOpt = (o, idx) => {
          if (o.style.display === 'none') return ''; // hidden in the native list too, e.g. an option of a feature that is off
          const text = o.textContent.trim();
          const keep = 'keep' in o.dataset; // <option data-keep>: stays in the list while searching, e.g. "+ New..."
          if (q && !keep && !text.toLowerCase().includes(q) && !o.value.toLowerCase().includes(q)) return '';
          if (!q || !keep) shown++;
          const cls = ['ss-item'];
          if (o.selected) cls.push('is-selected');
          if (o.disabled) cls.push('is-disabled');
          if (o.value === '') cls.push('is-placeholder');
          if (o.dataset.warn) cls.push('is-warn'); // <option data-warn="1">: shown in red, e.g. a table in use
          return `<div class="${cls.join(' ')}" role="option" data-idx="${idx}" aria-selected="${o.selected}">
                    <span class="ss-item-text">${highlight(text, q)}</span>
                    ${o.selected ? '<i class="fa fa-check ss-check" aria-hidden="true"></i>' : ''}
                  </div>`;
        };
        let idx = 0;
        [...sel.children].forEach(node => {
          if (node.tagName === 'OPTGROUP') {
            let inner = '';
            [...node.children].forEach(o => { inner += addOpt(o, idx++); });
            if (inner) html += `<div class="ss-group">${esc(node.label)}</div>` + inner;
          } else if (node.tagName === 'OPTION') {
            // Hide the empty "Select…" placeholder while searching
            if (q && node.value === '') { idx++; return; }
            html += addOpt(node, idx++);
          }
        });
        list.innerHTML = html;
        empty.style.display = shown ? 'none' : '';
        items = [...list.querySelectorAll('.ss-item:not(.is-disabled)')];
        const selIdx = items.findIndex(el => el.classList.contains('is-selected'));
        setActive(q ? 0 : Math.max(selIdx, 0), !q);
        if (xBtn) {
          const hasQ = !!input.value;
          xBtn.title = hasQ ? 'Clear search' : 'Close';
          xBtn.setAttribute('aria-label', xBtn.title);
        }
      }

      function setActive(i, center) {
        if (!items.length) { active = -1; return; }
        active = Math.max(0, Math.min(items.length - 1, i));
        items.forEach((el, n) => el.classList.toggle('is-active', n === active));
        items[active].scrollIntoView({ block: center ? 'center' : 'nearest' });
      }

      function choose(el) {
        if (!el) return;
        const o = sel.options[Number(el.dataset.idx)];
        if (!o || o.disabled) return;
        const changed = o.value !== VALUE.get.call(sel);
        VALUE.set.call(sel, o.value);
        refresh();
        close();
        if (changed) {
          sel.dispatchEvent(new Event('input', { bubbles: true }));
          sel.dispatchEvent(new Event('change', { bubbles: true }));
        }
      }

      function position() {
        const r = btn.getBoundingClientRect();
        const vh = window.innerHeight, vw = window.innerWidth;
        const width = Math.max(r.width, opts.minWidth || 240);
        const below = vh - r.bottom - 12;
        const above = r.top - 12;
        const openUp = below < 240 && above > below;
        const maxH = Math.min(380, openUp ? above : below);
        pop.style.width = width + 'px';
        pop.style.left = Math.min(r.left, vw - width - 8) + 'px';
        pop.style.maxHeight = maxH + 'px';
        if (openUp) { pop.style.top = ''; pop.style.bottom = (vh - r.top + 6) + 'px'; pop.classList.add('is-up'); }
        else        { pop.style.bottom = ''; pop.style.top = (r.bottom + 6) + 'px'; pop.classList.remove('is-up'); }
      }

      list.addEventListener('mousedown', e => e.preventDefault()); // keep focus in the search box
      list.addEventListener('click', e => choose(e.target.closest('.ss-item:not(.is-disabled)')));
      list.addEventListener('mousemove', e => {
        const el = e.target.closest('.ss-item:not(.is-disabled)');
        const i = items.indexOf(el);
        if (i >= 0 && i !== active) { active = i; items.forEach((it, n) => it.classList.toggle('is-active', n === i)); }
      });
      if (input) input.addEventListener('input', () => render(input.value));
      if (xBtn) xBtn.addEventListener('click', () => {
        if (input.value) { input.value = ''; render(''); input.focus(); }
        else close();
      });

      pop.addEventListener('keydown', e => {
        if (e.key === 'ArrowDown') { e.preventDefault(); setActive(active + 1); }
        else if (e.key === 'ArrowUp') { e.preventDefault(); setActive(active - 1); }
        else if (e.key === 'Home' && !input) { e.preventDefault(); setActive(0); }
        else if (e.key === 'End' && !input) { e.preventDefault(); setActive(items.length - 1); }
        else if (e.key === 'Enter') { e.preventDefault(); choose(items[active]); }
        else if (e.key === 'Escape') {
          e.preventDefault(); e.stopPropagation(); // don't let Esc also close the dialog behind
          if (input && input.value) { input.value = ''; render(''); }
          else close();
        }
        else if (e.key === 'Tab') { close(false); }
      });

      position();
      render('');
      if (input) {
        if (initialQuery) { input.value = initialQuery; render(initialQuery); }
        input.focus();
      } else {
        pop.focus();
      }

      inst._onDoc = e => { if (!pop.contains(e.target) && !wrap.contains(e.target)) close(false); };
      inst._onScroll = e => { if (!pop.contains(e.target)) close(false); };
      inst._onResize = () => close(false);
      document.addEventListener('mousedown', inst._onDoc, true);
      document.addEventListener('scroll', inst._onScroll, true);
      window.addEventListener('resize', inst._onResize);
    }

    function close(refocus = true) {
      if (!inst.pop) return;
      document.removeEventListener('mousedown', inst._onDoc, true);
      document.removeEventListener('scroll', inst._onScroll, true);
      window.removeEventListener('resize', inst._onResize);
      inst.pop.remove();
      inst.pop = null;
      if (current === inst) current = null;
      btn.classList.remove('is-open');
      btn.setAttribute('aria-expanded', 'false');
      if (refocus) btn.focus();
    }
  }

  window.SearchSelect = {
    enhance,
    /** Every <select> in a window. A long list also gets a search box. */
    enhanceAll(root) { root?.querySelectorAll('select').forEach(el => enhance(el, { searchText: 'Search...' })); },
    closeAll() { current?.close(false); },
    isOpen() { return !!current; },
  };
})();
