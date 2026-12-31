'use strict';

// Restaurant > Wastage: everything thrown away - by hand, cancelled orders whose
// food was made, dishes removed after they were cooked, and outsourced items
// that expired. Click an entry for
// the full details. Server side: Modules/Restaurant WasteApiController.
// Online only: the stock is shared by every till.
window.RstWaste = (() => {
  const TZ = Intl.DateTimeFormat().resolvedOptions().timeZone || '';
  const ONLINE = 'Wastage needs an internet connection. Try again when you are back online.';

  const st = { period: 'today', from: '', to: '', source: '', reason: '', q: '', page: 1, seq: 0, timer: null, opening: false };

  const $v = sel => document.querySelector(`#rst-waste-view ${sel}`);

  // ── Dates ───────────────────────────────────────────────────────────────
  const pad = n => String(n).padStart(2, '0');
  const iso = d => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
  const daysAgo = n => { const d = new Date(); d.setDate(d.getDate() - n); return iso(d); };

  /** Worked out each time, so "Today" moves on at midnight. */
  function range() {
    const now = new Date(), today = iso(now);
    switch (st.period) {
      case 'yesterday': return { from: daysAgo(1), to: daysAgo(1) };
      case '7':         return { from: daysAgo(6), to: today };
      case '30':        return { from: daysAgo(29), to: today };
      case 'month':     return { from: `${today.slice(0, 8)}01`, to: today };
      case 'last-month': {
        const first = new Date(now.getFullYear(), now.getMonth() - 1, 1);
        const last  = new Date(now.getFullYear(), now.getMonth(), 0);
        return { from: iso(first), to: iso(last) };
      }
      case 'custom':    return { from: st.from, to: st.to };
      default:          return { from: today, to: today };
    }
  }

  // ── Formatting ──────────────────────────────────────────────────────────
  const money = n => formatMoney(n, { currency: _rst.currency });
  const qty   = n => Number(n).toLocaleString(undefined, { maximumFractionDigits: 3 });
  const parse = v => new Date(String(v).replace(' ', 'T'));
  const fmtWhen = v => {
    const d = parse(v);
    return `${d.toLocaleDateString('en-US', { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' })}, ${d.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' })}`;
  };
  function fmtAgo(v) {
    const d = parse(v), mins = Math.round((Date.now() - d.getTime()) / 60000);
    if (mins < 1)  return 'Just now';
    if (mins < 60) return `${mins}m ago`;
    if (mins < 24 * 60) return `${Math.round(mins / 60)}h ago`;
    return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
  }

  const SOURCE_ICON = { manual: 'fa-trash-can', cancelled: 'fa-ban', removed: 'fa-utensils', expired: 'fa-calendar-xmark' };
  const isOffline = res => res.offline || [0, 502, 503, 504].includes(res.status);

  // ── List ────────────────────────────────────────────────────────────────
  async function load(page = st.page) {
    st.page = page;
    const r = range();
    const area = $v('#rwg-list');
    if (!area) return;
    if (st.period === 'custom' && (!r.from || !r.to)) {
      area.innerHTML = '<div class="placeholder-panel"><i class="fa fa-calendar-days"></i><p>Pick the first and last day</p></div>';
      return;
    }
    if (r.from > r.to) {
      area.innerHTML = '<div class="placeholder-panel"><i class="fa fa-calendar-days"></i><p>The first day is after the last day</p></div>';
      return;
    }

    const seq = ++st.seq;
    if (!area.children.length || area.querySelector('.placeholder-panel')) {
      area.innerHTML = '<div class="finance-loading"><i class="fa fa-spinner fa-spin"></i> Loading wastage...</div>';
    }
    const res = await API.rstWasteList({ ...r, tz: TZ, source: st.source, reason: st.reason, q: st.q, page: st.page });
    if (seq !== st.seq) return; // a newer filter was picked meanwhile

    if (res.status !== 200) {
      const msg = isOffline(res) ? ONLINE
        : res.status === 403 ? 'You do not have permission to see wastage. Ask the owner to change your role.'
        : Object.values(res.body?.errors || {}).flat()[0] || 'Could not load wastage.';
      area.innerHTML = `<div class="placeholder-panel"><i class="fa fa-${isOffline(res) ? 'wifi' : 'circle-exclamation'}"></i><p>${escHtml(msg)}</p></div>`;
      $v('#rwg-tiles').innerHTML = '';
      $v('#rwg-footer').textContent = '';
      return;
    }
    render(res.body);
  }

  function render(d) {
    fillReasons(d.reasons || []);
    const t = d.tiles;
    $v('#rwg-tiles').innerHTML = `
      <div class="rwg-tile is-main"><span>Wasted value</span><b>${escHtml(money(t.value))}</b></div>
      <div class="rwg-tile"><span>Entries</span><b>${Number(t.entries).toLocaleString()}</b></div>
      <div class="rwg-tile"><span>Biggest reason</span><b title="${escAttr(t.top_reason?.name || '')}">${escHtml(t.top_reason?.name || '-')}</b>${t.top_reason ? `<small>${escHtml(money(t.top_reason.value))}</small>` : ''}</div>
      <div class="rwg-tile"><span>Most wasted</span><b title="${escAttr(t.top_ingredient?.name || '')}">${escHtml(t.top_ingredient?.name || '-')}</b>${t.top_ingredient ? `<small>${escHtml(money(t.top_ingredient.value))}</small>` : ''}</div>`;

    const area = $v('#rwg-list');
    const filtered = st.source || st.reason || st.q;
    if (!d.data.length) {
      area.innerHTML = `<div class="placeholder-panel"><i class="fa fa-recycle"></i><p>${filtered ? 'Nothing matches these filters' : 'Nothing was thrown away in this period'}</p></div>`;
    } else {
      area.innerHTML = d.data.map(e => {
        const meta = e.source === 'manual' || e.source === 'expired'
          ? `<span class="rwg-amt">${escHtml(qty(e.quantity))} ${escHtml(e.unit)}</span>`
          : `<span class="rwg-amt">${e.count} item${e.count === 1 ? '' : 's'}</span>${e.order_number && e.source === 'removed' ? `<span class="rwg-ord">${escHtml(e.order_number)}</span>` : ''}${e.table ? `<span class="rwg-ord"><i class="fa fa-table-cells-large"></i> ${escHtml(e.table)}</span>` : ''}`;
        return `
          <button type="button" class="rwg-row" data-id="${e.id}">
            <span class="rwg-ico is-${e.source}"><i class="fa ${SOURCE_ICON[e.source]}"></i></span>
            <span class="rwg-main">
              <span class="rwg-title">${escHtml(e.title)}</span>
              <span class="rwg-sub">${meta}</span>
            </span>
            <span class="rwg-src">${escHtml(e.source_label)}</span>
            <span class="rwg-reason" title="${escAttr(e.reason)}">${escHtml(e.reason)}</span>
            <span class="rwg-by">${e.by ? `<i class="fa fa-user"></i> ${escHtml(e.by)}` : ''}</span>
            <span class="rwg-value">${escHtml(money(e.value))}</span>
            <span class="rwg-time" title="${escAttr(fmtWhen(e.at))}">${escHtml(fmtAgo(e.at))}</span>
          </button>`;
      }).join('');
    }

    const m = d.meta;
    $v('#rwg-footer').innerHTML = `<span>${m.total} entr${m.total === 1 ? 'y' : 'ies'} · Page ${m.page} of ${m.pages}</span>${m.pages > 1 ? `
      <span class="rwg-pager">
        <button type="button" class="rwg-page" data-page="${m.page - 1}" ${m.page <= 1 ? 'disabled' : ''} aria-label="Previous page"><i class="fa fa-chevron-left"></i></button>
        <button type="button" class="rwg-page" data-page="${m.page + 1}" ${m.page >= m.pages ? 'disabled' : ''} aria-label="Next page"><i class="fa fa-chevron-right"></i></button>
      </span>` : ''}`;
  }

  /** The reasons used in this period. One picked stays in the list even when nothing has it now. */
  function fillReasons(reasons) {
    const sel = $v('#rwg-reason');
    const list = st.reason && !reasons.includes(st.reason) ? [st.reason, ...reasons] : reasons;
    sel.innerHTML = '<option value="">All reasons</option>' + list.map(r => `<option value="${escAttr(r)}">${escHtml(r)}</option>`).join('');
    sel.value = st.reason;
  }

  // ── Details ─────────────────────────────────────────────────────────────
  async function openEntry(row) {
    if (st.opening) return;
    st.opening = true;
    row.classList.add('is-loading');
    const time = row.querySelector('.rwg-time');
    const was = time.innerHTML;
    time.innerHTML = '<i class="fa fa-spinner fa-spin"></i>';
    const res = await API.rstWasteEntry(row.dataset.id, TZ);
    row.classList.remove('is-loading');
    time.innerHTML = was;
    if (res.status !== 200) {
      st.opening = false;
      toast(isOffline(res) ? ONLINE : 'Could not open this entry.', 'error');
      return;
    }
    showEntry(res.body.data);
  }

  function showEntry(e) {
    const canOpenOrder = e.order && ['rst_orders', 'rst_pos', 'rst_kitchen'].some(hasMemberPerm);
    const rows = [
      ['What happened', e.source_label],
      ['Reason', e.reason],
      e.notes ? ['Note', e.notes] : null,
      e.order ? ['Order', `${e.order.number} · ${e.order.type_label}`] : null,
      e.order?.table ? ['Table', e.order.table] : null,
      e.order?.customer ? ['Customer', e.order.customer] : null,
      ['Entered by', e.by || '-'],
      ['When', fmtWhen(e.at)],
    ].filter(Boolean);

    const dishes = e.dishes?.length ? `
      <h4 class="rwg-h">${e.source === 'cancelled' ? 'Dishes on the order' : 'Dish removed'}</h4>
      <div class="rwg-group">${e.dishes.map(d => `<div class="rwg-kv"><span>${escHtml(d.name)}</span><b>${d.quantity ? `${d.quantity} x` : ''}</b></div>`).join('')}</div>` : '';

    const anyOld = e.lines.some(l => l.cost_is_today);
    const lines = `
      <h4 class="rwg-h">What was thrown away</h4>
      <div class="rwg-table-wrap"><table class="rwg-table">
        <thead><tr><th>Item</th><th class="r">Quantity</th><th class="r">Cost per unit</th><th class="r">Value</th><th class="r">Stock after</th></tr></thead>
        <tbody>${e.lines.map(l => `<tr>
          <td>${escHtml(l.name)}</td>
          <td class="r">${escHtml(qty(l.quantity))} ${escHtml(l.unit)}</td>
          <td class="r">${l.unit_cost > 0 ? escHtml(money(l.unit_cost)) + (l.cost_is_today ? '*' : '') : '-'}</td>
          <td class="r"><b>${escHtml(money(l.value))}</b></td>
          <td class="r">${escHtml(qty(l.stock_after))} ${escHtml(l.unit)}</td>
        </tr>`).join('')}</tbody>
        ${e.lines.length > 1 ? `<tfoot><tr><td colspan="3">Total</td><td class="r"><b>${escHtml(money(e.value))}</b></td><td></td></tr></tfoot>` : ''}
      </table></div>
      ${anyOld ? '<p class="rwg-hint">* No price was saved on that day, so today\'s price is used.</p>' : ''}`;

    const el = document.createElement('div');
    el.className = 'modal-overlay mac-overlay';
    el.innerHTML = `
      <div class="mac-window rwg-window" role="dialog" aria-modal="true" aria-labelledby="rwg-win-title">
        <div class="mac-titlebar">
          <div class="mac-title">
            <span class="mac-title-icon"><i class="fa fa-recycle"></i></span>
            <div style="min-width:0"><div class="mac-title-main" id="rwg-win-title">Wastage details</div><div class="mac-title-sub">${escHtml(fmtWhen(e.at))}</div></div>
          </div>
          <div class="mac-win-btns" style="margin-left:auto">
            <button type="button" class="mac-close-btn" data-close title="Close (Esc)"><i class="fa fa-xmark"></i></button>
          </div>
        </div>
        <div class="mac-scroll">
          <div class="rwg-hero">
            <span class="rwg-hero-ico is-${e.source}"><i class="fa ${SOURCE_ICON[e.source]}"></i></span>
            <div class="rwg-hero-name">${escHtml(e.title)}</div>
            <div class="rwg-hero-value">${escHtml(money(e.value))}</div>
          </div>
          <div class="rwg-group">${rows.map(([k, v]) => `<div class="rwg-kv"><span>${escHtml(k)}</span><b>${escHtml(v)}</b></div>`).join('')}</div>
          ${dishes}
          ${lines}
        </div>
        <div class="mac-footer">
          ${canOpenOrder ? '<button type="button" class="po-btn-ghost" data-order><i class="fa fa-receipt"></i> Open order</button>' : ''}
          <button type="button" class="po-btn-primary" data-close>Close</button>
        </div>
      </div>`;
    document.body.appendChild(el);

    const close = () => {
      document.removeEventListener('keydown', onKey, true);
      st.opening = false;
      _rstPoWinHide(el);
      setTimeout(() => el.remove(), 220);
    };
    const onKey = ev => { if (ev.key === 'Escape') { ev.stopPropagation(); close(); } };
    document.addEventListener('keydown', onKey, true);
    el.addEventListener('mousedown', ev => { if (ev.target === el) close(); });
    el.addEventListener('click', async ev => {
      if (ev.target.closest('[data-close]')) { close(); return; }
      const btn = ev.target.closest('[data-order]');
      if (!btn || btn.disabled) return;
      btn.disabled = true;
      const html = btn.innerHTML;
      btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Opening';
      const res = await API.rstOrder(e.order.id);
      btn.disabled = false;
      btn.innerHTML = html;
      if (res.status !== 200 || !res.body?.data) { toast(isOffline(res) ? ONLINE : 'Could not open the order.', 'error'); return; }
      close();
      rstOpenDetail(res.body.data);
    });
    _rstPoWinShow(el);
    setTimeout(() => el.querySelector('.po-btn-primary')?.focus(), 60);
  }

  // ── Wiring ──────────────────────────────────────────────────────────────
  function bind() {
    const view = document.getElementById('rst-waste-view');
    if (!view || view.dataset.bound) return;
    view.dataset.bound = '1';

    $v('#rwg-periods').addEventListener('click', e => {
      const b = e.target.closest('[data-period]');
      if (!b) return;
      st.period = b.dataset.period;
      $v('#rwg-periods').querySelectorAll('[data-period]').forEach(x => {
        x.classList.toggle('active', x === b);
        x.setAttribute('aria-checked', String(x === b));
      });
      $v('#rwg-custom').style.display = st.period === 'custom' ? '' : 'none';
      if (st.period === 'custom' && !st.from) {
        st.from = daysAgo(6); st.to = iso(new Date());
        $v('#rwg-from').value = st.from; $v('#rwg-to').value = st.to;
      }
      load(1);
    });
    ['#rwg-from', '#rwg-to'].forEach(id => $v(id).addEventListener('change', () => {
      st.from = $v('#rwg-from').value; st.to = $v('#rwg-to').value;
      load(1);
    }));
    ['#rwg-source', '#rwg-reason'].forEach(id => window.SearchSelect?.enhance($v(id), { searchText: 'Search reasons...', emptyText: 'No reasons found' }));
    $v('#rwg-source').addEventListener('change', e => { st.source = e.target.value; load(1); });
    $v('#rwg-reason').addEventListener('change', e => { st.reason = e.target.value; load(1); });
    $v('#rwg-search').addEventListener('input', e => {
      clearTimeout(st.timer);
      st.timer = setTimeout(() => { st.q = e.target.value.trim(); load(1); }, 300);
    });
    $v('#rwg-record').addEventListener('click', () => window.RstStock?.waste(null, () => load()));
    $v('#rwg-list').addEventListener('click', e => {
      const row = e.target.closest('.rwg-row');
      if (row) openEntry(row);
    });
    $v('#rwg-footer').addEventListener('click', e => {
      const b = e.target.closest('[data-page]');
      if (b && !b.disabled) { load(Number(b.dataset.page)); $v('.finance-cards-wrap').scrollTop = 0; }
    });
  }

  function open() {
    bind();
    load(st.page);
  }

  document.getElementById('rb-rst-waste')?.addEventListener('click', () => { activateTab('restaurant'); switchRstView('waste'); });

  return { open, load };
})();
