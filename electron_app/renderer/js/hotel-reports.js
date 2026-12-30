'use strict';

// Hotel > Reports: overview, occupancy, income and room types. Server side: Modules/Hotel
// ReportApiController. Tiles, charts and tables are the ones of restaurant-reports.js.
window.HotelReports = (() => {
  const { fmt, fmtTime, fmtDay, tilesHtml, chartHtml, barHtml, tableHtml, nextSort, moveTip } = window.RstReports.parts;
  const { today, addDays, errorOf, plural } = window.HotelTab;
  const LIVE_MS = 60000;

  const st = { page: 'overview', views: {}, period: 'month', from: '', to: '', data: null, shown: '', seq: 0, sort: null, timer: null, loading: false };
  const body = $('#hre-body');

  /** Worked out each time, so "Today" moves on at midnight. */
  function range() {
    const now = today();
    const month = `${now.slice(0, 8)}01`;
    const lastMonth = addDays(month, -1);
    switch (st.period) {
      case 'today':      return { from: now, to: now };
      case '7':          return { from: addDays(now, -6), to: now };
      case '30':         return { from: addDays(now, -29), to: now };
      case 'last_month': return { from: `${lastMonth.slice(0, 8)}01`, to: lastMonth };
      case 'year':       return { from: `${now.slice(0, 5)}01-01`, to: now };
      case 'custom':     return { from: st.from, to: st.to };
      default:           return { from: month, to: now };
    }
  }

  // ── Drawing ─────────────────────────────────────────────────────────────
  /** Overview: short lists that open the full page. */
  function panelsHtml(p) {
    const card = (title, page, html, empty) => `<section class="rrp-card"><h4>${title}<button type="button" data-hre-go="${page}">See all</button></h4>
      ${html || `<p class="rrp-none">${empty}</p>`}</section>`;
    const most = Math.max(1, ...p.types.map(t => t.nights));
    return `<div class="rrp-panels">
      ${card('Where the income comes from', 'income', p.income.length ? `<ul class="rrp-list">${p.income.map(x =>
        `<li><span>${escHtml(x.name)}</span><b>${escHtml(fmt('money', x.amount))}</b></li>`).join('')}</ul>` : '', 'No income in this period.')}
      ${card('Nights sold by room type', 'room-types', p.types.length ? `<div class="rrp-bars">${p.types.map(t =>
        barHtml(t.name, t.nights / most, plural(t.nights, 'night'))).join('')}</div>` : '', 'No nights in this period.')}
    </div>`;
  }

  function render() {
    const d = st.data;
    const views = d.views.length > 1 ? `<div class="rrp-views" role="tablist">${d.views.map(v =>
      `<button type="button" role="tab" aria-selected="${v.key === d.view}" class="rst-status-tab${v.key === d.view ? ' active' : ''}" data-hre-view="${escAttr(v.key)}">${escHtml(v.label)}</button>`).join('')}</div>` : '';
    body.innerHTML = views + tilesHtml(d) + `<p class="rrp-note"><i class="fa fa-circle-info"></i>${escHtml(d.description)}</p>`
      + chartHtml(d.chart) + (d.panels ? panelsHtml(d.panels) : '')
      + tableHtml(d, st.sort, ['Nothing to show yet', 'Add your rooms and room types in Rooms & Rates first.']);
    $('#hre-tip').hidden = true;
  }

  function message(icon, title, text, retry = false) {
    st.data = null;
    st.shown = '';
    body.innerHTML = `<div class="rrp-empty"><i class="fa ${icon}"></i><b>${escHtml(title)}</b><span>${escHtml(text)}</span>
      ${retry ? '<button type="button" class="rsv-btn" data-hre-retry>Try again</button>' : ''}</div>`;
    paintStatus();
  }

  /** "Updated 4:41 PM", or whose figures these are when offline. */
  function paintStatus(stale = false) {
    const el = $('#hre-live');
    const at = st.data ? new Date(st.data.generated_at) : null;
    const when = !at ? '' : at.toDateString() === new Date().toDateString() ? fmtTime(at) : `${fmtDay(at)} ${fmtTime(at)}`;
    el.classList.toggle('is-off', stale);
    el.innerHTML = !at ? '' : stale ? `<i class="fa fa-cloud-arrow-down"></i> Not live - figures from ${escHtml(when)}`
      : `<i class="fa fa-circle"></i> Updated ${escHtml(when)}`;
  }

  function paintToolbar() {
    $$('#hre-pages [data-hre-page]').forEach(b => {
      b.classList.toggle('active', b.dataset.hrePage === st.page);
      b.setAttribute('aria-selected', String(b.dataset.hrePage === st.page));
    });
    $('#hre-period').value = st.period;
    $('#hre-custom').hidden = st.period !== 'custom';
    ['from', 'to'].forEach(k => { $(`#hre-${k}`).value = st[k]; $(`#hre-${k}`).max = today(); });
  }

  // ── Loading ─────────────────────────────────────────────────────────────
  /** quiet: the automatic refresh, which must not disturb what is on screen. */
  async function load(quiet = false) {
    const seq = ++st.seq;
    const dates = range();
    if (!quiet) {
      paintToolbar();
      clearInterval(st.timer);
      st.timer = setInterval(tick, LIVE_MS);
      if (dates.from > dates.to) return message('fa-calendar-xmark', 'Check the dates', 'The first date is after the last date.');
      if (st.data) body.classList.add('is-loading');
      else body.innerHTML = '<div class="finance-loading"><i class="fa fa-spinner fa-spin"></i> Loading...</div>';
    }

    st.loading = true;
    const res = await API.hotelReport(st.page, { ...dates, view: st.views[st.page] || '', today: today() }).catch(() => ({ status: 0 }));
    if (seq !== st.seq) return; // another page or period was picked meanwhile
    st.loading = false;
    body.classList.remove('is-loading');

    const data = res.status === 200 ? res.body?.data : null;
    if (!Array.isArray(data?.columns)) {
      if (quiet && st.data) return paintStatus(true); // keep the last figures on screen
      return message('fa-triangle-exclamation', 'Could not load this report', errorOf(res, 'Please try again.'), true);
    }
    st.data = data;
    paintStatus(!!res.offline);
    const key = JSON.stringify({ ...data, generated_at: '' });
    if (quiet && key === st.shown) return; // redraw only when a figure changed
    st.shown = key;
    render();
  }

  function tick() {
    if (!$('#panel-hotel').classList.contains('active') || $('#hotel-reports-view').style.display === 'none') {
      clearInterval(st.timer);
      return;
    }
    if (!document.hidden && !st.loading) load(true);
  }

  /** Another business: forget its figures. */
  function reset() {
    st.seq++;
    clearInterval(st.timer);
    Object.assign(st, { data: null, shown: '', sort: null, loading: false });
    body.innerHTML = '';
    body.classList.remove('is-loading');
    paintStatus();
  }

  function setPage(page) {
    Object.assign(st, { page, sort: null, data: null });
    load();
    body.scrollTop = 0;
  }

  // ── Events ──────────────────────────────────────────────────────────────
  $('#hre-pages').addEventListener('click', e => {
    const b = e.target.closest('[data-hre-page]');
    if (b && b.dataset.hrePage !== st.page) setPage(b.dataset.hrePage);
  });
  $('#hre-period').addEventListener('change', e => {
    if (e.target.value === 'custom') Object.assign(st, range()); // start from the dates on screen
    st.period = e.target.value;
    load();
  });
  ['from', 'to'].forEach(k => $(`#hre-${k}`).addEventListener('change', e => {
    if (!e.target.value) { e.target.value = st[k]; return; }
    st[k] = e.target.value;
    load();
  }));
  body.addEventListener('click', e => {
    const view = e.target.closest('[data-hre-view]');
    if (view) { st.views[st.page] = view.dataset.hreView; st.sort = null; load(); return; }
    const go = e.target.closest('[data-hre-go]');
    if (go) { setPage(go.dataset.hreGo); return; }
    if (e.target.closest('[data-hre-retry]')) { load(); return; }
    const sort = e.target.closest('[data-rrp-sort]');
    if (sort) { st.sort = nextSort(st.data, st.sort, sort.dataset.rrpSort); render(); }
  });
  body.addEventListener('mousemove', e => moveTip(e, $('#hre-tip')));
  ['mouseleave', 'scroll'].forEach(type => body.addEventListener(type, () => { $('#hre-tip').hidden = true; }));

  return { load: () => load(), reset };
})();
