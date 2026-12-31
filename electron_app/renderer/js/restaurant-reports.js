'use strict';

// Restaurant > Reports: overview, sales, payments, best sellers, food cost, stock and wastage.
// Server side: Modules/Restaurant RestaurantReportApiController. The open page
// refreshes by itself; offline it shows the copy of these figures kept on this PC.
// The hotel reports (hotel-reports.js) are drawn with the same parts: see `parts` at the end.
window.RstReports = (() => {
  const LIVE_MS      = 15000;
  const LIVE_LONG_MS = 60000;  // periods over a month are heavier to add up
  const TZ = Intl.DateTimeFormat().resolvedOptions().timeZone || '';

  const st = {
    page: 'overview', views: {}, period: 'today', from: '', to: '', type: '',
    data: null, shown: '', loadedAt: 0, seq: 0, sort: null, tablePage: 1, timer: null, loading: false, stale: false,
  };

  // ── Dates ───────────────────────────────────────────────────────────────
  const pad = n => String(n).padStart(2, '0');
  const iso = d => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
  const daysAgo = n => { const d = new Date(); d.setDate(d.getDate() - n); return iso(d); };

  /** The dates to ask for. Worked out each time, so "Today" moves on at midnight. */
  function range() {
    const today = iso(new Date());
    switch (st.period) {
      case 'yesterday': return { from: daysAgo(1), to: daysAgo(1) };
      case '7':         return { from: daysAgo(6), to: today };
      case 'month':     return { from: `${today.slice(0, 8)}01`, to: today };
      case 'custom':    return { from: st.from, to: st.to };
      default:          return { from: today, to: today };
    }
  }

  const params = () => ({ ...range(), type: st.type, view: st.views[st.page] || '', tz: TZ });

  // ── Cells ───────────────────────────────────────────────────────────────
  const isNum = type => ['money', 'int', 'qty', 'pct'].includes(type);
  const parseDate = v => new Date(String(v).length === 10 ? `${v}T00:00:00` : String(v).replace(' ', 'T'));
  const fmtDay  = d => d.toLocaleDateString('en-US', { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' });
  const fmtTime = d => d.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' });

  function fmt(type, v) {
    if (v == null || v === '') return type === 'text' ? '' : '-';
    switch (type) {
      case 'money':    return formatMoney(v);
      case 'int':      return Number(v).toLocaleString();
      case 'qty':      return Number(v).toLocaleString(undefined, { maximumFractionDigits: 3 });
      case 'pct':      return `${Number(v).toLocaleString(undefined, { maximumFractionDigits: 1 })}%`;
      case 'date':     return fmtDay(parseDate(v));
      case 'month':    return parseDate(`${v}-01`).toLocaleDateString('en-US', { month: 'long', year: 'numeric' });
      case 'datetime': return `${fmtDay(parseDate(v))} ${fmtTime(parseDate(v))}`;
      default:         return String(v);
    }
  }

  const STATUS = {
    'OK': ['good', 'fa-circle-check'], 'High cost': ['bad', 'fa-triangle-exclamation'],
    'Out of stock': ['bad', 'fa-circle-xmark'], 'Low': ['warn', 'fa-triangle-exclamation'],
    'Some prices missing': ['warn', 'fa-circle-question'],
  };
  function statusPill(v) {
    const [tone, icon] = STATUS[v] || ['', 'fa-circle-question'];
    return `<span class="rrp-pill ${tone}"><i class="fa ${icon}"></i>${escHtml(v)}</span>`;
  }

  // ── Page parts ──────────────────────────────────────────────────────────
  /** `before`: the same figure in the period before, with an arrow up or down. */
  function beforeHtml(t) {
    if (t.before == null) return '';
    const diff = Number(t.value || 0) - Number(t.before);
    return `<small>${diff ? `<i class="fa ${diff > 0 ? 'fa-arrow-up up' : 'fa-arrow-down down'}"></i>` : ''}Before: ${escHtml(fmt(t.type, t.before))}</small>`;
  }

  function tilesHtml(d) {
    return `<div class="rrp-tiles">${d.tiles.map(t => `<div class="rrp-tile ${t.tone === 'bad' ? 'bad' : ''}">
      <span>${escHtml(t.label)}</span>
      <b>${t.tone === 'bad' ? '<i class="fa fa-triangle-exclamation"></i>' : ''}${escHtml(fmt(t.type, t.value))}</b>
      ${t.sub ? `<small>${escHtml(t.sub)}</small>` : ''}${beforeHtml(t)}</div>`).join('')}</div>`;
  }

  const tip = (label, value) => ` data-rrp-tip="${escAttr(`${label}: ${value}`)}"`;

  function chartHtml(c) {
    if (!c) return '';
    const top = Math.max(...c.points.map(p => Number(p.value) || 0));
    if (top <= 0) return '';
    const max = Math.max(top, c.max || 0); // c.max: a scale that does not shrink, like 100%
    const title = `<h4>${escHtml(c.title)}</h4>`;

    if (c.kind === 'time') {
      const axis = v => c.type === 'money' ? formatMoney(v, { decimals: 0 }) : fmt(c.type, v);
      const every = Math.ceil(c.points.length / 12); // about a dozen labels fit
      return `<section class="rrp-card">${title}<div class="rrp-plot">
        <div class="rrp-axis"><span>${escHtml(axis(max))}</span><span>${escHtml(axis(max / 2))}</span><span>0</span></div>
        <div class="rrp-cols ${c.points.length > 60 ? 'is-dense' : ''}">${c.points.map((p, i) => `<div class="rrp-col"${tip(p.label, fmt(c.type, p.value))}>
          <div class="rrp-col-area"><i style="height:${p.value ? Math.max(1, p.value / max * 100) : 0}%"></i></div>
          <span>${i % every === 0 ? escHtml(p.label) : ''}</span></div>`).join('')}</div>
      </div></section>`;
    }
    return `<section class="rrp-card">${title}<div class="rrp-bars">${c.points.map(p => barHtml(p.label, p.value / max, fmt(c.type, p.value))).join('')}</div></section>`;
  }

  function barHtml(label, share, value) {
    return `<div class="rrp-bar"${tip(label, value)}><span class="rrp-bar-name">${escHtml(label)}</span>
      <span class="rrp-bar-track"><i style="width:${Math.max(1, share * 100)}%"></i></span><span class="rrp-bar-val">${escHtml(value)}</span></div>`;
  }

  /** Overview: short lists that open the full page. */
  function panelsHtml(p) {
    const card = (title, page, body, empty) => `<section class="rrp-card"><h4>${title}<button type="button" data-rrp-go="${page}" title="Open the full report">See all</button></h4>
      ${body || `<p class="rrp-none">${empty}</p>`}</section>`;
    const most = Math.max(1, ...p.dishes.map(d => d.quantity));
    const list = rows => rows.length ? `<ul class="rrp-list">${rows.join('')}</ul>` : '';
    return `<div class="rrp-panels">
      ${card('Best sellers', 'dishes', p.dishes.length ? `<div class="rrp-bars">${p.dishes.map(d => barHtml(d.name, d.quantity / most, `${d.quantity} sold`)).join('')}</div>` : '', 'Nothing sold yet.')}
      ${card('Payments', 'payments', list(p.payments.map(x => `<li><span>${escHtml(x.name)}</span><b>${escHtml(fmt('money', x.amount))}</b></li>`)), 'No payments yet.')}
      ${card('Low stock', 'stock', list(p.low_stock.map(x => `<li><span>${escHtml(x.name)}</span><b>${escHtml(fmt('qty', x.quantity))} ${escHtml(x.unit)}</b></li>`)), 'All ingredients are above their low stock level.')}
      ${p.waste ? card('Wastage', 'wastage', wastePanelHtml(p.waste), 'Nothing was thrown away.') : ''}
    </div>`;
  }

  /** Overview > Wastage: the value, its share of dish sales and the biggest reasons. */
  function wastePanelHtml(w) {
    if (!w.entries) return '';
    const most = Math.max(0.01, ...w.reasons.map(r => r.value));
    return `<div class="rrp-waste-sum"><b>${escHtml(fmt('money', w.value))}</b>
        <span>${w.pct != null ? `${escHtml(fmt('pct', w.pct))} of dish sales · ` : ''}${escHtml(fmt('int', w.entries))} ${w.entries === 1 ? 'entry' : 'entries'}</span></div>
      ${w.reasons.length ? `<div class="rrp-bars">${w.reasons.map(r => barHtml(r.name, r.value / most, fmt('money', r.value))).join('')}</div>` : ''}`;
  }

  function sortedRows(d, by) {
    const col = by && d.columns.find(c => c.key === by.key);
    if (!col) return d.rows;
    const dir = by.dir === 'asc' ? 1 : -1;
    return [...d.rows].sort((a, b) => {
      const [x, y] = [a[col.key], b[col.key]];
      if (x == null || x === '') return 1;   // unknown always goes last
      if (y == null || y === '') return -1;
      return dir * (isNum(col.type) ? Number(x) - Number(y) : String(x).localeCompare(String(y), undefined, { numeric: true }));
    });
  }

  /** by: { key, dir } or null; empty: [title, hint] for a report without rows; page(rows): the sorted rows to show, all without it. */
  function tableHtml(d, by, empty, page = rows => rows) {
    if (!d.rows.length) {
      const [title, hint] = empty;
      return `<section class="rrp-card"><div class="rrp-empty"><i class="fa fa-chart-column"></i><b>${title}</b><span>${hint}</span></div></section>`;
    }
    const cls = c => isNum(c.type) ? ' class="r"' : '';
    const head = d.columns.map(c => {
      const on = by?.key === c.key;
      return `<th${cls(c)} aria-sort="${on ? (by.dir === 'asc' ? 'ascending' : 'descending') : 'none'}"><button type="button" data-rrp-sort="${escAttr(c.key)}">${escHtml(c.label)}<i class="fa ${on ? (by.dir === 'asc' ? 'fa-arrow-up' : 'fa-arrow-down') : 'fa-sort'}"></i></button></th>`;
    }).join('');
    const body = page(sortedRows(d, by)).map(r => `<tr>${d.columns.map(c => `<td${cls(c)}>${c.key === 'status' ? statusPill(r.status) : escHtml(fmt(c.type, r[c.key]))}</td>`).join('')}</tr>`).join('');
    const foot = d.columns.map((c, i) => `<td${cls(c)}>${i === 0 ? 'Total' : (d.totals[c.key] != null ? escHtml(fmt(c.type, d.totals[c.key])) : '')}</td>`).join('');
    return `<section class="rrp-card rrp-table-card"><table class="rrp-table"><thead><tr>${head}</tr></thead><tbody>${body}</tbody><tfoot><tr>${foot}</tr></tfoot></table></section>`;
  }

  function emptyText() {
    const view = st.data?.view;
    if (st.page === 'stock' && view === 'waste') return ['No waste recorded', 'Click Waste next to an ingredient when food is thrown away.'];
    if (st.page === 'stock' && view === 'counts') return ['Nothing missing or extra', 'Click Stock Count in the Ingredients tab to compare your real stock with the system.'];
    if (st.page === 'stock') return view === 'low' ? ['Nothing is running low', 'Every ingredient is above its low stock level.'] : ['No ingredients yet', 'Add ingredients in the Ingredients tab to follow stock here.'];
    if (st.page === 'wastage') return ['No waste in this period', 'Record waste in the Wastage tab. Cancelled orders and removed dishes whose food was made show here too.'];
    if (st.page === 'food-cost') {
      if (view === 'high') return ['No high cost dishes', 'Every dish with a known cost is within your limit.'];
      if (view === 'missing') return ['Every dish has a cost', 'All recipes and ingredient prices are filled in.'];
      return ['No menu items yet', 'Add dishes in the Menu Items tab first.'];
    }
    if (view === 'removed') return ['No removed items', 'No dish was taken off an order in this period.'];
    if (view === 'cancelled') return ['No cancelled orders', 'Nothing was cancelled in this period.'];
    return ['No sales in this period', 'Orders show here once they are paid. Try a longer period.'];
  }

  /** The next sort after a click on a heading: numbers start from the biggest, names from A. */
  function nextSort(d, by, key) {
    const first = isNum(d.columns.find(c => c.key === key).type) ? 'desc' : 'asc';
    return { key, dir: by?.key === key ? (by.dir === 'asc' ? 'desc' : 'asc') : first };
  }

  function render() {
    const d = st.data;
    const views = d.views.length > 1 ? `<div class="rrp-views" role="tablist">${d.views.map(v =>
      `<button type="button" role="tab" aria-selected="${v.key === d.view}" class="rst-status-tab${v.key === d.view ? ' active' : ''}" data-rrp-view="${escAttr(v.key)}">${escHtml(v.label)}</button>`).join('')}
      ${d.target != null ? `<label class="rrp-target">Flag dishes above <input type="number" id="rrp-target" min="1" max="100" step="1" value="${escAttr(String(d.target))}"> % food cost</label>` : ''}</div>` : '';
    const { meta } = HotelPager.slice(d.rows, st.tablePage); // the totals and the downloads always have every row
    st.tablePage = meta.current_page;
    $('#rrp-body').innerHTML = views + tilesHtml(d)
      + (d.description ? `<p class="rrp-note"><i class="fa fa-circle-info"></i>${escHtml(d.description)}</p>` : '')
      + chartHtml(d.chart) + (d.panels ? panelsHtml(d.panels) : '') + tableHtml(d, st.sort, emptyText(), rows => HotelPager.slice(rows, st.tablePage).rows)
      + (meta.total > 20 ? `<div class="htl-pager" id="rrp-pager">${HotelPager.html(meta, ['row', 'rows'])}</div>` : '');
    hideTip();
  }

  function message(icon, title, text, retry = false) {
    st.data = null;
    st.shown = '';
    $('#rrp-body').innerHTML = `<div class="rrp-empty"><i class="fa ${icon}"></i><b>${escHtml(title)}</b><span>${escHtml(text)}</span>
      ${retry ? '<button type="button" class="rsv-btn" data-rrp-retry>Try again</button>' : ''}</div>`;
  }

  /** "Live - updated 4:41 PM", or whose figures these are when offline. */
  function paintStatus() {
    const at = st.data ? new Date(st.data.generated_at) : null;
    const when = at ? (iso(at) === iso(new Date()) ? fmtTime(at) : `${fmtDay(at)} ${fmtTime(at)}`) : '';
    const el = $('#rrp-live');
    el.classList.toggle('is-off', st.stale);
    el.innerHTML = !at ? '' : st.stale
      ? `<i class="fa fa-cloud-arrow-down"></i> Not live - figures from ${escHtml(when)}`
      : `<i class="fa fa-circle"></i> Live - updated ${escHtml(when)}`;
    $('#rrp-download').disabled = !st.data || st.stale;
  }

  function paintToolbar() {
    $$('#rrp-pages [data-rrp-page]').forEach(b => {
      b.classList.toggle('active', b.dataset.rrpPage === st.page);
      b.setAttribute('aria-selected', String(b.dataset.rrpPage === st.page));
    });
    $('#rrp-period').value = st.period;
    $('#rrp-custom').style.display = st.period === 'custom' ? '' : 'none';
    $('#rrp-from').value = st.from;
    $('#rrp-to').value   = st.to;
    $('#rrp-type').value = st.type;
    $('#rrp-type').hidden = st.page === 'stock'; // stock is not split by order type
  }

  // ── Loading ─────────────────────────────────────────────────────────────
  /** quiet: the automatic refresh, which must not disturb what is on screen. */
  async function load(quiet = false) {
    const seq = ++st.seq;
    const p = params();
    if (!quiet) {
      paintToolbar();
      if (p.from > p.to) return message('fa-calendar-xmark', 'Check the dates', 'The first date is after the last date.');
      if (st.data) $('#rrp-body').classList.add('is-loading');
      else $('#rrp-body').innerHTML = '<div class="finance-loading"><i class="fa fa-spinner fa-spin"></i> Loading…</div>';
    }

    st.loading = true;
    const res = await API.rstReport(st.page, p).catch(() => ({ status: 0 }));
    if (seq !== st.seq) return; // another page or filter was picked meanwhile
    st.loading  = false;
    st.loadedAt = Date.now();
    $('#rrp-body').classList.remove('is-loading');

    const data = res.status === 200 ? res.body?.data : null;
    if (!Array.isArray(data?.columns)) {
      const offline = [0, 502, 503, 504].includes(res.status) || !!res.offline;
      if (quiet && st.data) { st.stale = true; paintStatus(); return; } // keep the last figures on screen
      if (offline) message('fa-wifi', 'You are offline', 'These figures are not saved on this computer yet. They load when you are back online.', true);
      else message('fa-triangle-exclamation', 'Could not load this report', Object.values(res.body?.errors || {}).flat()[0] || res.body?.message || 'Please try again.', true);
      paintStatus();
      return;
    }

    st.data  = data;
    st.stale = !!res.offline;
    paintStatus();
    // Redraw only when a figure changed, and never while the limit is being typed
    const key = JSON.stringify({ ...data, generated_at: '' });
    if (quiet && (key === st.shown || document.activeElement?.id === 'rrp-target')) return;
    st.shown = key;
    render();
  }

  const isOpen = () => $('#panel-restaurant').classList.contains('active') && $('#rst-reports-view').style.display !== 'none';

  function tick() {
    if (!isOpen()) return stop();
    if (document.hidden || st.loading) return;
    const { from, to } = range();
    const long = (new Date(to) - new Date(from)) / 86400000 > 31;
    if (Date.now() - st.loadedAt >= (long ? LIVE_LONG_MS : LIVE_MS) - 500) load(true);
  }

  function stop() {
    clearInterval(st.timer);
    st.timer = null;
  }

  /** Show the Reports tab, on the page that was open last. */
  function open() {
    load();
    stop();
    st.timer = setInterval(tick, LIVE_MS);
  }

  function setPage(page) {
    st.page = page;
    st.sort = null;
    st.tablePage = 1;
    st.data = null;
    load();
    $('#rrp-body').scrollTop = 0;
  }

  // ── Actions ─────────────────────────────────────────────────────────────
  async function saveTarget(input) {
    const target = Number(input.value);
    if (!(target >= 1 && target <= 100)) {
      toast('Enter a limit between 1 and 100', 'error');
      input.value = st.data.target;
      return;
    }
    if (target === st.data.target) return;
    const res = await API.rstReportTarget(target).catch(() => ({ status: 0 }));
    if (res.status !== 200) {
      toast(res.body?.message || 'Could not save the limit', 'error');
      input.value = st.data?.target ?? target;
      return;
    }
    load();
  }

  function menu(show) {
    $('#rrp-dl-menu').hidden = !show;
    $('#rrp-download').setAttribute('aria-expanded', String(show));
  }

  async function download(format) {
    menu(false);
    const p = params();
    const btn = $('#rrp-download');
    const html = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Download';
    const name = `restaurant-${st.page}${p.view ? `-${p.view}` : ''}-${p.from}-to-${p.to}.${format}`;
    const res = await window.electronAPI.downloadFile(API.rstReportExportPath(st.page, format, p), name).catch(() => null);
    btn.innerHTML = html;
    btn.disabled = !st.data || st.stale;
    if (res?.canceled) return;
    if (res?.status !== 200) { toast(res?.message || 'Download failed', 'error'); return; }
    toast(`Saved ${name} - click to show in folder`, 'info', () => window.electronAPI.showInFolder(res.savedPath));
  }

  // ── Chart tooltip ───────────────────────────────────────────────────────
  const hideTip = () => { $('#rrp-tip').hidden = true; };
  function moveTip(e, el = $('#rrp-tip')) {
    const mark = e.target.closest('[data-rrp-tip]');
    if (!mark) { el.hidden = true; return; }
    el.textContent = mark.dataset.rrpTip;
    el.hidden = false;
    el.style.left = `${Math.min(e.clientX + 12, window.innerWidth - el.offsetWidth - 8)}px`;
    el.style.top  = `${Math.max(8, e.clientY - el.offsetHeight - 10)}px`;
  }

  // ── Events ──────────────────────────────────────────────────────────────
  $('#rrp-pages').addEventListener('click', e => {
    const b = e.target.closest('[data-rrp-page]');
    if (b && b.dataset.rrpPage !== st.page) setPage(b.dataset.rrpPage);
  });
  window.SearchSelect?.enhance($('#rrp-period'), { search: false });
  $('#rrp-period').addEventListener('change', e => {
    // Custom starts from the dates on screen
    if (e.target.value === 'custom') Object.assign(st, range());
    st.period = e.target.value;
    st.tablePage = 1;
    load();
  });
  ['from', 'to'].forEach(k => $(`#rrp-${k}`).addEventListener('change', e => {
    if (!e.target.value) { e.target.value = st[k]; return; }
    st[k] = e.target.value;
    st.tablePage = 1;
    load();
  }));
  window.SearchSelect?.enhance($('#rrp-type'), { search: false });
  $('#rrp-type').addEventListener('change', e => { st.type = e.target.value; st.tablePage = 1; load(); });

  const body = $('#rrp-body');
  body.addEventListener('click', e => {
    const view = e.target.closest('[data-rrp-view]');
    if (view) { st.views[st.page] = view.dataset.rrpView; st.sort = null; st.tablePage = 1; load(); return; }
    const go = e.target.closest('[data-rrp-go]');
    if (go) { setPage(go.dataset.rrpGo); return; }
    if (e.target.closest('[data-rrp-retry]')) { load(); return; }
    const sort = e.target.closest('[data-rrp-sort]');
    if (sort) {
      st.sort = nextSort(st.data, st.sort, sort.dataset.rrpSort);
      st.tablePage = 1;
      render();
    }
  });
  HotelPager.mount(body, page => {
    st.tablePage = page;
    render();
    $('#rrp-pager .is-on')?.focus({ preventScroll: true });
  });
  body.addEventListener('change', e => { if (e.target.id === 'rrp-target') saveTarget(e.target); });
  body.addEventListener('keydown', e => { if (e.target.id === 'rrp-target' && e.key === 'Enter') e.target.blur(); });
  body.addEventListener('mousemove', e => moveTip(e));
  body.addEventListener('mouseleave', hideTip);
  body.addEventListener('scroll', hideTip);

  $('#rrp-download').addEventListener('click', () => menu($('#rrp-dl-menu').hidden));
  $('#rrp-dl-menu').addEventListener('click', e => {
    const b = e.target.closest('[data-rrp-format]');
    if (b) download(b.dataset.rrpFormat);
  });
  document.addEventListener('click', e => { if (!e.target.closest('.rrp-dl')) menu(false); });
  document.addEventListener('keydown', e => { if (e.key === 'Escape') menu(false); });

  // Ribbon > Reports: the pages are the tabs inside
  $('#rb-rst-reports')?.addEventListener('click', () => { activateTab('restaurant'); switchRstView('reports'); });

  return { open, parts: { fmt, fmtTime, fmtDay, tilesHtml, chartHtml, barHtml, tableHtml, nextSort, moveTip } };
})();
