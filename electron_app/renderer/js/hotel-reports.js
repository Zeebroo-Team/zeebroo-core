'use strict';

// Hotel > Reports: overview, occupancy, income, room types, payments, bookings, discounts, tours, booking sources and items.
// Server side: Modules/Hotel ReportApiController. Tiles, charts and tables are the ones of restaurant-reports.js.
window.HotelReports = (() => {
  const { fmt, fmtTime, fmtDay, tilesHtml, chartHtml, barHtml, tableHtml, nextSort, moveTip } = window.RstReports.parts;
  const { today, addDays, errorOf, plural } = window.HotelTab;
  const Pager = window.HotelPager;
  const LIVE_MS = 60000;
  const TZ = Intl.DateTimeFormat().resolvedOptions().timeZone || '';

  const st = { page: 'overview', views: {}, period: 'month', from: '', to: '', data: null, shown: '', seq: 0, sort: null, tablePage: 1, timer: null, loading: false, stale: false, saving: false };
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

  const params = () => ({ ...range(), view: st.views[st.page] || '', today: today(), tz: TZ });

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

  const EMPTY = {
    payments: ['No payments in this period', 'Payments show here on the day the money was taken.'],
    'payments:owed': ['Every bill is paid', 'No guest has to pay anything now.'],
    'bookings:new': ['No new bookings in this period', 'Try a longer period.'],
    'bookings:closed': ['No cancelled bookings or no-shows', 'Nothing was cancelled in this period.'],
    tours: ['No tours or taxis in this period', 'They show here when they are marked as done in Tours & Taxi.'],
    items: ['No items bought or lost in this period', 'Items show here when they are bought, lost, removed or counted.'],
    sources: ['No finished bookings in this period', 'Bookings show here after check-out.'],
    discounts: ['No discounts in this period', 'Discounts given on hotel bills show here.'],
  };
  const emptyText = d => EMPTY[`${d.report}:${d.view}`] || EMPTY[d.report] || ['Nothing to show yet', 'Add your rooms and room types in Rooms & Rates first.'];

  function render() {
    const d = st.data;
    const views = d.views.length > 1 ? `<div class="rrp-views" role="tablist">${d.views.map(v =>
      `<button type="button" role="tab" aria-selected="${v.key === d.view}" class="rst-status-tab${v.key === d.view ? ' active' : ''}" data-hre-view="${escAttr(v.key)}">${escHtml(v.label)}</button>`).join('')}</div>` : '';
    const { meta } = Pager.slice(d.rows, st.tablePage); // the totals and the downloads always have every row
    st.tablePage = meta.current_page;
    body.innerHTML = views + tilesHtml(d) + `<p class="rrp-note"><i class="fa fa-circle-info"></i>${escHtml(d.description)}</p>`
      + chartHtml(d.chart) + (d.panels ? panelsHtml(d.panels) : '')
      + tableHtml(d, st.sort, emptyText(d), rows => Pager.slice(rows, st.tablePage).rows)
      + (meta.total > 20 ? `<div class="htl-pager" id="hre-pager">${Pager.html(meta, ['row', 'rows'])}</div>` : '');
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
    st.stale = stale;
    paintDownload();
  }

  const paintDownload = () => { $('#hre-download').disabled = !st.data || st.stale || st.saving; };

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
    const res = await API.hotelReport(st.page, params()).catch(() => ({ status: 0 }));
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
    Object.assign(st, { data: null, shown: '', sort: null, tablePage: 1, loading: false });
    body.innerHTML = '';
    body.classList.remove('is-loading');
    paintStatus();
  }

  function setPage(page) {
    Object.assign(st, { page, sort: null, tablePage: 1, data: null });
    paintDownload();
    load();
    body.scrollTop = 0;
  }

  // ── Download ────────────────────────────────────────────────────────────
  function menu(show) {
    $('#hre-dl-menu').hidden = !show;
    $('#hre-download').setAttribute('aria-expanded', String(show));
  }

  async function download(format) {
    menu(false);
    const p = params();
    const btn = $('#hre-download');
    const html = btn.innerHTML;
    const name = `hotel-${st.page}${st.data.views.length > 1 ? `-${st.data.view}` : ''}-${p.from}-to-${p.to}.${format}`;
    st.saving = true;
    paintDownload();
    btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Download';
    const res = await window.electronAPI.downloadFile(API.hotelReportFilePath(st.page, format, p), name).catch(() => null);
    btn.innerHTML = html;
    st.saving = false;
    paintDownload();
    if (res?.canceled) return;
    if (res?.status !== 200) { toast(res?.message || 'Download failed', 'error'); return; }
    toast(`Saved ${name} - click to show in folder`, 'info', () => window.electronAPI.showInFolder(res.savedPath));
  }

  $('#hre-download').addEventListener('click', () => menu($('#hre-dl-menu').hidden));
  $('#hre-dl-menu').addEventListener('click', e => {
    const b = e.target.closest('[data-hre-format]');
    if (b) download(b.dataset.hreFormat);
  });
  document.addEventListener('click', e => { if (!e.target.closest('#hre-dl')) menu(false); });
  document.addEventListener('keydown', e => { if (e.key === 'Escape') menu(false); });

  // ── Events ──────────────────────────────────────────────────────────────
  $('#hre-pages').addEventListener('click', e => {
    const b = e.target.closest('[data-hre-page]');
    if (b && b.dataset.hrePage !== st.page) setPage(b.dataset.hrePage);
  });
  window.SearchSelect?.enhance($('#hre-period'), { search: false });
  $('#hre-period').addEventListener('change', e => {
    if (e.target.value === 'custom') Object.assign(st, range()); // start from the dates on screen
    st.period = e.target.value;
    st.tablePage = 1;
    load();
  });
  ['from', 'to'].forEach(k => $(`#hre-${k}`).addEventListener('change', e => {
    if (!e.target.value) { e.target.value = st[k]; return; }
    st[k] = e.target.value;
    st.tablePage = 1;
    load();
  }));
  body.addEventListener('click', e => {
    const view = e.target.closest('[data-hre-view]');
    if (view) { st.views[st.page] = view.dataset.hreView; st.sort = null; st.tablePage = 1; load(); return; }
    const go = e.target.closest('[data-hre-go]');
    if (go) { setPage(go.dataset.hreGo); return; }
    if (e.target.closest('[data-hre-retry]')) { load(); return; }
    const sort = e.target.closest('[data-rrp-sort]');
    if (sort) { st.sort = nextSort(st.data, st.sort, sort.dataset.rrpSort); st.tablePage = 1; render(); }
  });
  Pager.mount(body, page => {
    st.tablePage = page;
    render();
    $('#hre-pager .is-on')?.focus({ preventScroll: true });
  });
  body.addEventListener('mousemove', e => moveTip(e, $('#hre-tip')));
  ['mouseleave', 'scroll'].forEach(type => body.addEventListener(type, () => { $('#hre-tip').hidden = true; }));

  return { load: () => load(), reset };
})();
