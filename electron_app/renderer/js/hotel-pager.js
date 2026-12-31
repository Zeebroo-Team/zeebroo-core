'use strict';

// The page bar under the hotel and restaurant lists: "1-20 of 57 reservations", rows per page and page numbers.
// Styles: css/hotel-pager.css. The server gives { total, current_page, last_page, per_page }, see
// HotelApiController::pageMeta and PagesLists::pageMeta in Restaurant. Load before app.js.
window.HotelPager = (() => {
  const SIZES = [20, 50, 100]; // the server accepts only these
  const KEY = 'hotel.perPage';
  let size = SIZES[0];
  try { const kept = Number(localStorage.getItem(KEY)); if (SIZES.includes(kept)) size = kept; } catch { /* storage is blocked */ }

  /** First, last and the pages around the open one; null is a gap. */
  function numbers(page, last) {
    const shown = [...new Set([1, page - 1, page, page + 1, last])].filter(n => n >= 1 && n <= last).sort((a, b) => a - b);
    return shown.flatMap((n, i) => i && n - shown[i - 1] > 1 ? [null, n] : [n]);
  }

  /** words: [one, many]. extra: text after the count. fixed: no choice of rows per page. */
  function html(meta, words, { extra = '', fixed = false } = {}) {
    const { total, current_page: page, last_page: last, per_page: per } = meta;
    const from = (page - 1) * per + 1, to = Math.min(total, page * per);
    const range = last > 1 ? `${from === to ? from : `${from}-${to}`} of ` : '';
    const text = [total ? `${range}${total} ${words[total === 1 ? 0 : 1]}` : '', extra].filter(Boolean).join(' · ');
    const step = (to, name, icon) => `<button type="button" data-page="${to}" title="${name}" aria-label="${name}"${to < 1 || to > last ? ' disabled' : ''}><i class="fa ${icon}"></i></button>`;
    return `<span class="htl-pager-count">${escHtml(text)}</span>
      ${last > 1 ? `<nav class="htl-pager-nav" aria-label="Pages">${step(page - 1, 'Previous page', 'fa-chevron-left')}${numbers(page, last).map(n => n === null ? '<span>...</span>'
        : `<button type="button" data-page="${n}"${n === page ? ' class="is-on" aria-current="page"' : ''} aria-label="Page ${n}">${n}</button>`).join('')}${step(page + 1, 'Next page', 'fa-chevron-right')}</nav>` : ''}
      ${!fixed && total > SIZES[0] ? `<label class="htl-pager-size">Show <select data-page-size>${SIZES.map(n => `<option value="${n}"${n === size ? ' selected' : ''}>${n}</option>`).join('')}</select></label>` : ''}`;
  }

  /** Draw the bar. Without meta it is empty. */
  function paint(el, meta, words, options) {
    const inside = el.contains(document.activeElement); // keep the place of somebody who uses the keyboard
    el.innerHTML = meta ? html(meta, words, options) : '';
    if (inside) el.querySelector('.is-on')?.focus({ preventScroll: true });
  }

  /** onPage(page) runs after a click. list: goes back to its top. el can also be a box that holds a bar. */
  function mount(el, onPage, list = null) {
    const go = page => {
      if (list) list.parentElement.scrollTop = 0;
      onPage(page);
    };
    el.addEventListener('click', e => {
      const b = e.target.closest('[data-page]');
      if (b && !b.disabled && !b.classList.contains('is-on')) go(Number(b.dataset.page));
    });
    el.addEventListener('change', e => {
      if (!e.target.matches('[data-page-size]')) return;
      size = Number(e.target.value);
      try { localStorage.setItem(KEY, size); } catch { /* storage is blocked */ }
      go(1);
    });
  }

  /** One page of rows that are all here already. A page that is gone becomes the last one. */
  function slice(rows, page) {
    const last = Math.max(1, Math.ceil(rows.length / size));
    const at = Math.min(Math.max(1, page), last);
    return { rows: rows.slice((at - 1) * size, at * size), meta: { total: rows.length, current_page: at, last_page: last, per_page: size } };
  }

  /** The meta of an answer with this many rows. One kept on this PC by an older app has no per_page. */
  function read(meta, count) {
    const { total = count, current_page: page = 1, last_page: last = 1, per_page: per } = meta || {};
    return { total, current_page: page, last_page: last, per_page: per || (page < last ? count : Math.ceil(total / last)) || size };
  }

  /** A list without pages: only the count. */
  const all = total => ({ total, current_page: 1, last_page: 1, per_page: total });

  return { html, paint, mount, slice, read, all, size: () => size };
})();
