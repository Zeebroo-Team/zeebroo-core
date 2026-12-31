'use strict';

// macOS look for the hover texts of the Hotel, Restaurant and Restaurant POS tabs. Everything with a title attribute in
// their ribbon, pages and windows gets it, also what is drawn later. Styles: css/hover-tip.css.
(() => {
  const TABS = ['hotel', 'restaurant', 'rst-pos'];
  const PAGES = TABS.map(t => `.ribbon-page[data-page="${t}"], #panel-${t}`).join(', ');
  // A window belongs to the tab it was opened from
  const inScope = target => !!target.closest?.(PAGES) || (!!target.closest?.('.modal-overlay') && TABS.includes(_activeTab()));
  const DELAY = 500;  // rest on it first, like macOS
  const WARM = 400;   // moving on to the next button: no wait
  const GAP = 6, EDGE = 8, WIDE = 200;

  const tip = document.createElement('div');
  tip.className = 'mac-tip';
  tip.setAttribute('aria-hidden', 'true'); // screen readers use the title or the aria-label
  document.body.appendChild(tip);

  let el = null, text = '', timer = 0, hiddenAt = -Infinity, x = 0;

  /** The title only repeats words that are already fully on screen. */
  function repeats() {
    if (el.textContent.trim() !== text || !el.clientWidth) return false;
    if (parseFloat(getComputedStyle(el).fontSize) === 0) return false; // the status colours, when only the dots fit
    return el.scrollWidth <= el.clientWidth && el.scrollHeight <= el.clientHeight + 2;
  }

  function show() {
    if (!el?.isConnected || repeats()) return;
    const r = el.getBoundingClientRect();
    if (!r.width) return;
    tip.textContent = text;
    const w = tip.offsetWidth, h = tip.offsetHeight;
    const middle = r.width > WIDE ? x : r.left + r.width / 2; // a wide cell: at the pointer
    const below = r.bottom + GAP + h <= window.innerHeight - EDGE;
    tip.style.left = `${Math.round(Math.max(EDGE, Math.min(middle - w / 2, window.innerWidth - w - EDGE)))}px`;
    tip.style.top = `${Math.round(below ? r.bottom + GAP : Math.max(EDGE, r.top - GAP - h))}px`;
    tip.classList.add('is-on');
  }

  function hide() {
    clearTimeout(timer);
    if (!tip.classList.contains('is-on')) return;
    tip.classList.remove('is-on');
    hiddenAt = performance.now();
  }

  function leave() {
    hide();
    // Give the title back, unless the page changed or removed it in the meantime
    if (el?.getAttribute('title') === '') el.title = text;
    el = null;
  }

  document.addEventListener('pointerover', e => {
    if (e.pointerType === 'touch') return;
    x = e.clientX;
    const next = inScope(e.target) ? e.target.closest('[title]') : null;
    if (next === el) return;
    leave();
    if (!next?.title.trim()) return;
    el = next;
    text = next.title.trim();
    next.title = ''; // an empty title keeps the browser's own box away
    timer = setTimeout(show, performance.now() - hiddenAt < WARM ? 0 : DELAY);
  });
  document.addEventListener('pointermove', e => {
    x = e.clientX;
    if (el?.title) { text = el.title; el.title = ''; } // the page gave it a new text meanwhile
  }, { passive: true });
  document.documentElement.addEventListener('pointerleave', leave);
  window.addEventListener('blur', leave);
  ['pointerdown', 'keydown', 'wheel'].forEach(type => document.addEventListener(type, hide, { capture: true, passive: true }));
  document.addEventListener('scroll', hide, { capture: true, passive: true });
})();
