'use strict';

// Hotel > Housekeeping > History: every finished cleaning, and the totals per cleaner. Needs the
// hotel_rooms permission. Server side: Modules/Hotel HousekeepingApiController::history.
window.HotelCleaningHistory = (() => {
  const { errorOf, plural, today, addDays, niceDate } = window.HotelTab;
  const st = { list: 'rows', period: '7', from: '', to: '', q: '', page: 1, rows: [], meta: null, seq: 0, typing: null };

  const clock = iso => iso ? new Date(iso).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' }) : '-';
  const length = m => m === null ? '-' : m < 60 ? `${m} min` : `${Math.floor(m / 60)} h${m % 60 ? ` ${m % 60} min` : ''}`;

  /** Worked out each time, so "Today" moves on at midnight. */
  function range() {
    const now = today(), month = `${now.slice(0, 8)}01`, last = addDays(month, -1);
    switch (st.period) {
      case 'today':      return { from: now, to: now };
      case '30':         return { from: addDays(now, -29), to: now };
      case 'month':      return { from: month, to: now };
      case 'last_month': return { from: `${last.slice(0, 8)}01`, to: last };
      case 'custom':     return { from: st.from, to: st.to };
      default:           return { from: addDays(now, -6), to: now };
    }
  }

  const message = (icon, title, text, retry) => {
    $('#hch-list').innerHTML = `<div class="finance-empty"><div class="finance-empty-icon"><i class="fa ${icon}"></i></div><p>${escHtml(title)}</p>
      ${text ? `<span>${escHtml(text)}</span>` : ''}${retry ? '<button type="button" class="htl-btn" data-hch-retry>Try again</button>' : ''}</div>`;
  };

  async function load(quiet = false) {
    const seq = ++st.seq;
    const dates = range();
    paintBar();
    if (!dates.from || !dates.to || dates.from > dates.to) {
      st.meta = null;
      paintBar();
      return message('fa-calendar-xmark', 'Check the dates', 'The first date is after the last date.');
    }
    if (!quiet && !st.meta) $('#hch-list').innerHTML = '<div class="finance-loading"><i class="fa fa-spinner fa-spin"></i> Loading...</div>';
    const res = await API.hotelCleaningHistory({ ...dates, q: st.q, page: st.page }).catch(() => ({ status: 0 }));
    if (seq !== st.seq) return;
    if (res.status !== 200 || !res.body?.meta) {
      if (quiet && st.meta) return;
      st.meta = null;
      paintBar();
      return message('fa-triangle-exclamation', errorOf(res, 'Could not load the history'), '', true);
    }
    st.rows = res.body.data;
    st.meta = res.body.meta;
    render();
  }

  function reset() {
    st.seq++;
    clearTimeout(st.typing);
    Object.assign(st, { list: 'rows', period: '7', q: '', page: 1, rows: [], meta: null });
    $('#hch-search').value = '';
    $('#hch-list').innerHTML = '';
    paintBar();
  }

  function paintBar() {
    $('#hch-period').value = st.period;
    $('#hch-custom').hidden = st.period !== 'custom';
    $$('#hch-tabs [data-list]').forEach(b => {
      const on = b.dataset.list === st.list;
      b.classList.toggle('active', on);
      b.setAttribute('aria-pressed', String(on));
    });
    $('#hch-tabs [data-list="rows"] .rst-tab-cnt').textContent = st.meta?.total || '';
    $('#hch-tabs [data-list="cleaners"] .rst-tab-cnt').textContent = st.meta?.cleaners.length || '';
    $('#hch-count').textContent = st.meta ? `${plural(st.meta.total, 'room')} cleaned` : '';
    $('#hch-pager').style.display = st.list === 'rows' && st.meta?.last_page > 1 ? '' : 'none';
    $('#hch-pager [data-step="-1"]').disabled = st.page <= 1;
    $('#hch-pager [data-step="1"]').disabled = st.page >= (st.meta?.last_page || 1);
  }

  function render() {
    paintBar();
    if (!st.meta.total) return message('fa-clock-rotate-left', st.q ? 'Nothing found' : 'No rooms cleaned in this period', st.q ? 'Try another room or name.' : 'Rooms show here after somebody clicks Clean.');
    const table = (heads, rows) => `<div class="htl-rooms"><table class="htl-table hch-table"><thead><tr>${heads.map(h => `<th${h.startsWith('#') ? ' class="num"' : ''}>${h.replace('#', '')}</th>`).join('')}</tr></thead><tbody>${rows.join('')}</tbody></table></div>`;
    $('#hch-list').innerHTML = st.list === 'rows'
      ? table(['Date', 'Room', 'Work', 'Cleaner', 'Started', 'Done', '#Time', 'Marked clean by'], st.rows.map(r => `<tr><td>${escHtml(niceDate(r.day))}</td><td><b>${escHtml(r.room_name)}</b></td>
          <td>${r.kind === 'daily' ? 'Daily clean' : 'Dirty room'}</td><td>${escHtml(r.staff || '-')}</td><td>${escHtml(clock(r.started_at))}</td><td>${escHtml(clock(r.done_at))}</td><td class="num">${length(r.minutes)}</td><td>${escHtml(r.done_by || '-')}</td></tr>`))
      : `${table(['Cleaner', '#Rooms cleaned', '#Dirty rooms', '#Daily cleans', '#Average time'], st.meta.cleaners.map(c => `<tr><td>${c.name ? `<button type="button" class="hhk-link hch-name" data-name="${escAttr(c.name)}" title="Show the rooms">${escHtml(c.name)}</button>` : 'Not known'}</td>
          <td class="num"><b>${c.rooms}</b></td><td class="num">${c.dirty}</td><td class="num">${c.daily}</td><td class="num">${length(c.minutes)}</td></tr>`))}
        <p class="hpb-more">Average time is from Start cleaning to Clean. Cleanings that took over 4 hours or were never started are not counted.</p>`;
  }

  // ── Wiring ──────────────────────────────────────────────────────────────
  const first = () => { st.page = 1; load(); };
  $('#hch-tabs').addEventListener('click', e => {
    const tab = e.target.closest('[data-list]');
    if (!tab) return;
    st.list = tab.dataset.list;
    if (st.meta) render(); else paintBar();
  });
  window.SearchSelect?.enhance($('#hch-period'), { search: false });
  $('#hch-period').addEventListener('change', e => {
    if (e.target.value === 'custom') { // start from the dates on screen
      Object.assign(st, range());
      $('#hch-from').value = st.from;
      $('#hch-to').value = st.to;
    }
    st.period = e.target.value;
    first();
  });
  $('#hch-custom').addEventListener('change', () => { st.from = $('#hch-from').value; st.to = $('#hch-to').value; first(); });
  $('#hch-search').addEventListener('input', e => {
    clearTimeout(st.typing);
    st.typing = setTimeout(() => { st.q = e.target.value.trim(); first(); }, 300);
  });
  $('#hch-pager').addEventListener('click', e => {
    const b = e.target.closest('[data-step]');
    if (b) { st.page += Number(b.dataset.step); load(); }
  });
  $('#hch-list').addEventListener('click', e => {
    if (e.target.closest('[data-hch-retry]')) { load(); return; }
    const name = e.target.closest('[data-name]')?.dataset.name;
    if (!name) return;
    st.q = $('#hch-search').value = name;
    st.list = 'rows';
    first();
  });

  return { load, reset };
})();
