/* ══════════════════════════════════════════════════════════════════════════
   Parts of the tab guides: what the text and picture files (js/sales-guide.js, ...) share.
   The window itself is js/restaurant-guide.js. It opens every guide registered with add().
   Styles: css/hotel-guide.css and css/tab-guides.css. Load before the guide files.
   ══════════════════════════════════════════════════════════════════════════ */
window.GuideParts = (() => {
  'use strict';

  const guides = {}; // ribbon tab name => { title, brandIcon, steps }

  const money = n => formatMoney(n, { currency: state.currency || '' });
  /** n days from today, as the lists show it. */
  const day = n => {
    const d = new Date();
    d.setDate(d.getDate() + n);
    return d.toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' });
  };

  // ── What this person can open ─────────────────────────────────────────────
  // Read from the page itself, so the guide always follows the features, settings and permissions.
  const hidden = el => el.style.display === 'none';
  const hasButton = id => { const b = document.getElementById(id); return !!b && !hidden(b) && !(b.closest('.ribbon-group') && hidden(b.closest('.ribbon-group'))); };
  const hasTab = selector => { const b = document.querySelector(selector); return !!b && !hidden(b); };

  // ── Parts of a step ───────────────────────────────────────────────────────
  const num = n => `<span class="hgd-n">${n}</span>`;
  const block = (title, sub, html) => `<div class="rgd-block"><div class="rgd-block-title">${title}</div>${sub ? `<p class="rgd-block-sub">${sub}</p>` : ''}${html}</div>`;
  /** A part of a real page, smaller. inert: nothing in it can be clicked. */
  const screen = (html, cls = '') => `<div class="tgd-screen ${cls}" inert><div class="hgd-zoom">${html}</div></div>`;
  /** What the numbers in a picture mean. */
  const parts = list => `<div class="rgd-parts">${list.map(([title, text], i) => `<div class="rgd-part"><span class="rgd-part-num">${i + 1}</span><div><b>${title}</b><span>${text}</span></div></div>`).join('')}</div>`;
  /** One small line: what comes after what. */
  const path = list => `<ol class="hgd-steps">${list.map(([icon, title, must]) => `<li${must ? ' class="is-must"' : ''}><i class="fa ${icon}"></i>${title}</li>`).join('')}</ol>`;
  const chips = list => `<div class="rgd-chips">${list.map(([icon, title, text]) => `<div class="rgd-chip"><i class="fa ${icon}"></i><div><b>${title}</b><span>${text}</span></div></div>`).join('')}</div>`;
  /** Label and value rows of an example. The last one is the result. */
  const sum = (title, rows) => `<div class="hgd-sum">${title ? `<div class="hgd-sum-title">${title}</div>` : ''}${rows.map(([label, value], i) => `<div class="hgd-row${i === rows.length - 1 ? ' is-strong' : ''}"><span>${label}</span><b>${value}</b></div>`).join('')}</div>`;

  /**
   * @param {string} tab the data-tab of the ribbon tab
   * @param {{title: string, brandIcon: string, steps: () => object[]}} guide steps() runs each time, so
   *   it follows the permissions. A step or item with show: false is left out.
   */
  function add(tab, { title, brandIcon, steps }) {
    guides[tab] = {
      title, brandIcon,
      get steps() {
        return steps().filter(s => s.show !== false)
          .map(s => ({ ...s, fold: true, items: s.items?.filter(i => i.show !== false) }))
          .map(s => ({ ...s, items: s.items?.length ? s.items : undefined }));
      },
    };
  }

  return { guides, add, money, day, hasButton, hasTab, num, block, screen, parts, path, chips, sum };
})();
