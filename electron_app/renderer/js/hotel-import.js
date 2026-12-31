'use strict';

// Hotel > Reservations > Import: bookings from a CSV or Excel file. One window: choose the file,
// match its rooms to the room types, check every row, done. The rows stay here between the steps.
// Server side: Modules/Hotel BookingImportApiController. Load after hotel-bookings.js.
window.HotelImport = (() => {
  const { errorOf, plural, today, addDays, nightsBetween, niceDate, twoLines, pickers } = window.HotelTab;
  // The columns of the sample file and of the list of skipped rows. The server knows them by these names:
  // HotelBookingImportService::COLUMNS
  const COLUMNS = { guest_name: 'Guest name', check_in: 'Arrival', check_out: 'Departure', room: 'Room type', rooms: 'Number of rooms', guests: 'Number of guests',
    package: 'Package', phone: 'Phone', email: 'Email', id_number: 'ID or passport', nationality: 'Nationality', source: 'Booked from', ref: 'Website booking number',
    price: 'Website price', paid: 'Paid on website', notes: 'Notes', status: 'Status' };
  const BATCH = 25; // HotelBookingImportService::BATCH
  const MAX_MB = 2;
  // status of a row => [colour, words]
  const STATUS = { ready: ['ready', 'Ready'], same: ['dirty', 'Looks the same'], added: ['past', 'Already added'], skipped: ['past', 'Skipped'], problem: ['ooo', 'Problem'], done: ['ready', 'Added'] };
  const FILTERS = [['all', 'All', () => true], ['ready', 'Ready', p => p.status === 'ready'], ['same', 'Looks the same', p => p.status === 'same'],
    ['problem', 'Problem', p => p.status === 'problem'], ['out', 'Not needed', p => ['added', 'skipped'].includes(p.status)]];

  const win = $('#him-window');
  let w = null;
  let busy = false;

  const fresh = () => ({ step: 'file', file: '', read: null, order: null, plans: [], filter: 'all', accepted: new Set(), queue: null, results: [] });
  const btn = (act, text, cls = 'po-btn-ghost', off = false) => `<button type="button" class="${cls}" data-him-act="${act}"${off ? ' disabled' : ''}>${text}</button>`;
  const left = 'po-btn-ghost him-left';
  const matched = () => w.read.rooms.every(r => r.type_id || r.skip) && (w.read.date_order || w.order);
  const typeName = id => w.read.types.find(t => t.id === id)?.name || '';
  const toAdd = () => w.plans.filter(p => p.status === 'ready' || (p.status === 'same' && w.accepted.has(p.line)));

  /** 02/01/2027 read both ways, to choose from. */
  function dateWays(text) {
    const [a, b, y] = text.split(/[/\- ]/).map(Number);
    const say = (d, m) => niceDate(`${y < 100 ? 2000 + y : y}-${String(m).padStart(2, '0')}-${String(d).padStart(2, '0')}`, { day: 'numeric', month: 'long', year: 'numeric' });
    return [['dmy', say(a, b)], ['mdy', say(b, a)]];
  }

  const HOW = { same: 'Same name', room: 'Your room number', saved: 'As last time', skip: 'As last time' };
  function roomHtml(r, i) {
    const note = r.how ? HOW[r.how] : r.suggestion && !r.type_id && !r.skip ? `<button type="button" class="hbk-link" data-him-use="${i}">Use ${escHtml(typeName(r.suggestion))}?</button>` : '';
    return `<tr><td class="him-name">${twoLines(r.name, plural(r.count, 'booking'))}</td><td class="him-arrow"><i class="fa fa-arrow-right"></i></td>
      <td><select class="po-field-input" id="him-room-${i}" data-him-room="${i}" aria-label="Your room type for ${escAttr(r.name)}"><option value="">Choose...</option>
        ${w.read.types.map(t => `<option value="${t.id}"${t.id === r.type_id ? ' selected' : ''}>${escHtml(t.name)}</option>`).join('')}
        <option value="skip"${r.skip ? ' selected' : ''}>Skip these bookings</option></select></td>
      <td class="him-how">${note}</td></tr>`;
  }

  function planHtml(p) {
    const [tone, words] = STATUS[p.status], short = { day: 'numeric', month: 'short', year: 'numeric' };
    const stay = p.check_in && p.check_out ? twoLines(`${niceDate(p.check_in, short)} - ${niceDate(p.check_out, short)}`, p.check_out > p.check_in ? plural(nightsBetween(p.check_in, p.check_out), 'night') : '') : '<span class="htl-none">-</span>';
    const guests = p.guests ? `${plural(p.guests, 'guest')}${p.guests_assumed ? ' (not in the file)' : ''}` : '';
    const paid = p.paid > 0 ? `Paid there ${formatMoney(p.paid)}` : p.source ? 'Pays at the hotel' : '';
    return `<tr><td class="him-line">${p.line}</td><td>${twoLines(p.guest_name || '-', [p.source, p.ref].filter(Boolean).join(' · '))}</td><td class="him-stay">${stay}</td>
      <td>${p.type_name ? twoLines(`${p.rooms} x ${p.type_name}`, [guests, p.package_name].filter(Boolean).join(' · ')) : '<span class="htl-none">-</span>'}</td>
      <td class="num">${p.total === undefined ? '<span class="htl-none">-</span>' : twoLines(formatMoney(p.total), paid)}</td>
      <td class="him-status"><span class="htl-pill is-${tone}">${words}</span>${p.reason ? `<small>${escHtml(p.reason)}</small>` : ''}
        ${p.status === 'same' && w.step === 'check' ? `<label class="him-accept"><input type="checkbox" data-him-accept="${p.line}"${w.accepted.has(p.line) ? ' checked' : ''}> Add it anyway</label>` : ''}</td></tr>`;
  }
  const planTable = rows => `<table class="rst-pow-table him-table"><thead><tr><th>Row</th><th>Guest</th><th>Stay</th><th>Room</th><th class="num">Total</th><th>Status</th></tr></thead><tbody>${rows.map(planHtml).join('')}</tbody></table>`;

  const STEPS = {
    file: {
      size: '', title: 'Import Bookings',
      html: () => `<button type="button" class="him-drop" data-him-act="pick"><i class="fa fa-file-arrow-up"></i><b>Drop your file here, or click to choose</b><small>CSV or Excel, up to 500 bookings</small></button>
        <div class="hbk-group">${[['Needed', 'Guest name, arrival, departure, room type'], ['Can be empty', 'Phone, email, rooms, guests, package, notes'], ['From a website', 'Booked from, booking number, price, amount paid there']]
          .map(([label, text]) => `<div class="hbk-sum-row"><span>${label}</span><b>${text}</b></div>`).join('')}</div>
        <p class="htl-hint">Download the sample file and fill it in, one row for each booking. Nothing is saved until you have checked the list.</p>`,
      footer: () => btn('sample', 'Download sample', left) + btn('close', 'Cancel') + btn('pick', 'Choose file', 'po-btn-primary'),
    },

    rooms: {
      size: 'is-wide', title: 'Match Rooms',
      html: () => {
        const { rooms, rows, ignored, date_order, date_example } = w.read;
        return `<p class="htl-hint">${escHtml(w.file)} has ${plural(rows.length, 'booking')}. Choose your room type for each room name in the file.</p>
          ${date_order ? '' : `<div class="hbk-head" id="him-date-head">Which date is ${escHtml(date_example)}?</div><div class="htl-seg hbl-seg" role="group" aria-labelledby="him-date-head">${dateWays(date_example).map(([key, text]) =>
            `<button type="button" class="htl-seg-btn${w.order === key ? ' active' : ''}" aria-pressed="${w.order === key}" data-him-order="${key}">${text}</button>`).join('')}</div>`}
          ${rooms.length ? `<table class="rst-pow-table him-rooms"><thead><tr><th>Room in the file</th><th></th><th>Your room type</th><th></th></tr></thead><tbody>${rooms.map(roomHtml).join('')}</tbody></table>`
            : '<p class="htl-hint">The Room type column is empty.</p>'}
          <p class="htl-hint">Your choices are kept for the next file. A room number is written in the notes; you choose the room at check-in.${ignored.length ? ` Columns that are not used: ${escHtml(ignored.join(', '))}.` : ''}</p>`;
      },
      footer: () => btn('back', 'Back') + btn('check', 'Continue', 'po-btn-primary', !matched()),
    },

    check: {
      size: 'him-list', title: 'Check Bookings',
      html: () => {
        const only = FILTERS.find(([key]) => key === w.filter)[2];
        return `<div class="htl-chips him-filters">${FILTERS.map(([key, text, test]) => [key, text, w.plans.filter(test).length]).filter(([key, , n]) => key === 'all' || n)
          .map(([key, text, n]) => `<button type="button" class="htl-chip${key === w.filter ? ' is-on' : ''}" aria-pressed="${key === w.filter}" data-him-filter="${key}">${text} ${n}</button>`).join('')}</div>
          ${planTable(w.plans.filter(only))}`;
      },
      footer: () => {
        const n = w.queue ? w.queue.length : toAdd().length;
        return `<span class="hbk-info">${w.queue ? `${plural(w.results.filter(p => p.status === 'done').length, 'booking')} added so far` : n < w.plans.length ? `${w.plans.length - n} will not be added` : ''}</span>`
          + (w.queue ? '' : btn('back', 'Back')) + btn('save', w.queue ? 'Try again' : `Add ${plural(n, 'booking')}`, 'po-btn-primary', !n);
      },
    },

    done: {
      size: 'is-wide', title: 'Import Finished',
      html: () => {
        const n = w.results.filter(p => p.status === 'done').length, rest = notAdded();
        return `<div class="hbk-sum-top"><span class="htl-card-ico"><i class="fa ${n ? 'fa-check' : 'fa-circle-info'}"></i></span><div class="hbk-sum-name">${n ? `${plural(n, 'booking')} added` : 'No bookings were added'}</div>
          <div class="hbl-sub">${rest.length ? `${plural(rest.length, 'row')} not added` : 'All rows are in Reservations'}</div></div>
          ${rest.length ? `<div class="hbk-group">${rest.map(p => `<div class="hbk-sum-row him-rest"><span>Row ${p.line} · ${escHtml(p.guest_name || '-')}</span><b>${escHtml(p.reason || STATUS[p.status][1])}</b></div>`).join('')}</div>
            <p class="htl-hint">Download these rows, correct them and upload that file.</p>` : ''}`;
      },
      footer: () => (notAdded().length ? btn('rest', 'Download these rows', left) : '') + btn('close', 'Done', 'po-btn-primary'),
    },
  };

  function draw(step, slide = '') {
    const s = STEPS[step];
    const change = () => {
      w.step = step;
      const zoomed = win.classList.contains('mac-zoomed'); // full screen stays on from step to step
      win.className = `mac-window rst-pow-window hbk-window ${s.size}${zoomed ? ' mac-zoomed' : ''}`;
      $('#him-title').textContent = s.title;
      const box = $('#him-form');
      box.className = '';
      box.innerHTML = s.html();
      pickers(box);
      void box.offsetWidth; // restart the slide
      box.className = slide;
      drawFooter();
      showError('');
    };
    if (slide) { window.SearchSelect?.closeAll(); macGlideSize(win, change); win.querySelector('.mac-scroll').scrollTop = 0; } else change();
  }
  const drawFooter = () => { $('#him-footer').innerHTML = STEPS[w.step].footer(); };

  function showError(msg) {
    const el = $('#him-err');
    el.textContent = msg || '';
    el.style.display = msg ? '' : 'none';
    if (msg) el.scrollIntoView({ block: 'nearest' });
  }

  /** Run a request with a spinner in the button and the window locked. Null when it failed. */
  async function working(text, task) {
    const button = $('#him-footer .po-btn-primary');
    const restore = _rstPoBtnBusy(button, text);
    busy = true;
    win.classList.add('is-busy');
    let res;
    try { res = await task(button); } catch { res = { status: 0 }; } finally { busy = false; win.classList.remove('is-busy'); restore(); }
    if (res.status === 200) return res.body.data;
    showError(errorOf(res, 'Could not do this. Try again.'));
    return null;
  }

  // ── Steps ───────────────────────────────────────────────────────────────
  const base64 = file => new Promise((resolve, reject) => {
    const reader = new FileReader();
    reader.onload = () => resolve(String(reader.result).split(',')[1] || '');
    reader.onerror = () => reject(reader.error);
    reader.readAsDataURL(file);
  });

  async function readFile(file) {
    if (!file || busy || w.step !== 'file') return;
    showError('');
    if (!/\.(csv|txt|tsv|xlsx|xls)$/i.test(file.name)) return showError('Choose a CSV or Excel file.');
    if (file.size > MAX_MB * 1024 * 1024) return showError(`The file is bigger than ${MAX_MB} MB. Split it into smaller files.`);
    let content;
    try { content = await base64(file); } catch { return showError('The file could not be opened. Close it in Excel and try again.'); }
    const data = await working('Reading...', () => API.hotelImportRead({ name: file.name, content }));
    if (!data) return;
    data.rooms.forEach(r => { r.skip = r.how === 'skip'; });
    Object.assign(w, { file: file.name, read: data, order: data.date_order });
    draw('rooms', 'htl-slide-next');
  }

  const body = rows => ({ rows, rooms: w.read.rooms.map(r => ({ name: r.name, type_id: r.skip ? null : r.type_id })), date_order: w.order, today: today() });

  async function check() {
    showError('');
    const data = await working('Checking...', () => API.hotelImportCheck(body(w.read.rows)));
    if (!data) return;
    Object.assign(w, { plans: data, filter: 'all', accepted: new Set(), queue: null, results: [] });
    draw('check', 'htl-slide-next');
  }

  /** A few rows at a time. When the connection is lost, "Try again" goes on with the rows that are left. */
  async function save() {
    showError('');
    if (!w.queue) {
      const seen = new Map(w.plans.map(p => [p.line, p.total]));
      const rows = new Map(w.read.rows.map(r => [r.line, r]));
      // The accepted ones last, so they never take the room of a row that was promised one
      w.queue = toAdd().sort((a, b) => (a.status === 'same') - (b.status === 'same')).map(p => ({ ...rows.get(p.line), seen: seen.get(p.line), accept: p.status === 'same' }));
    }
    const total = w.queue.length + w.results.length;
    const finished = await working('Adding...', async button => {
      while (w.queue.length) {
        button.innerHTML = `<i class="fa fa-spinner fa-spin"></i> Adding ${w.results.length + 1} of ${total}...`;
        const res = await API.hotelImportSave(body(w.queue.slice(0, BATCH)));
        if (res.status !== 200) return res;
        w.results.push(...res.body.data);
        w.queue.splice(0, BATCH);
      }
      return { status: 200, body: { data: true } };
    });
    if (w.results.some(p => p.status === 'done')) window.HotelTab.refresh();
    if (!finished) { drawFooter(); return; }
    w.queue = null;
    draw('done', 'htl-slide-next');
  }

  /** The rows that did not become a booking, in the order of the file. */
  function notAdded() {
    const tried = new Map(w.results.map(p => [p.line, p]));
    return w.plans.map(p => tried.get(p.line) || p).filter(p => p.status !== 'done');
  }

  // ── Files to download ───────────────────────────────────────────────────
  function csvCell(v) {
    let s = String(v ?? '');
    if (/^[=@\t]/.test(s) || /^[+-](?![\d\s().-]*$)/.test(s)) s = `'${s}`; // never a formula in Excel; +94 77... stays a phone number
    return /[",\r\n]/.test(s) || s !== s.trim() ? `"${s.replace(/"/g, '""')}"` : s;
  }
  function download(name, rows) {
    // BOM so Excel opens Sinhala and Tamil names correctly
    const url = URL.createObjectURL(new Blob([`\ufeff${rows.map(r => r.map(csvCell).join(',')).join('\r\n')}\r\n`], { type: 'text/csv;charset=utf-8' }));
    const a = document.createElement('a');
    a.href = url;
    a.download = name;
    a.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
  }

  function sample() {
    const { status, ...columns } = COLUMNS;
    const row = values => Object.keys(columns).map(k => values[k] ?? '');
    const from = addDays(today(), 30);
    download('hotel-bookings-sample.csv', [Object.values(columns),
      row({ guest_name: 'Example Guest One', check_in: from, check_out: addDays(from, 2), room: 'Deluxe', rooms: 1, guests: 2, phone: '+94 77 123 4567', email: 'guest@example.com', nationality: 'Sri Lankan', notes: 'Example - delete this row' }),
      row({ guest_name: 'Example Guest Two', check_in: from, check_out: addDays(from, 1), room: 'Twin', rooms: 1, guests: 2, source: 'Booking.com', ref: '1234567890', price: 15000, paid: 15000, notes: 'Example - delete this row' })]);
  }

  function downloadRest() {
    const rows = new Map(w.read.rows.map(r => [r.line, r]));
    const keys = Object.keys(COLUMNS).filter(k => k !== 'status' || w.read.rows.some(r => r.status));
    download('hotel-bookings-not-added.csv', [[...keys.map(k => COLUMNS[k]), 'Reason'],
      ...notAdded().map(p => [...keys.map(k => (['check_in', 'check_out'].includes(k) && p[k]) || rows.get(p.line)[k]), p.reason || STATUS[p.status][1]])]);
  }

  // ── Opening and closing ─────────────────────────────────────────────────
  function open() {
    const m = $('#him-modal');
    if (busy || (m.style.display !== 'none' && !m.classList.contains('mac-out'))) return;
    w = fresh();
    draw('file');
    _rstPoWinShow(m);
  }
  function close() {
    if (!busy) _rstPoWinHide($('#him-modal'));
  }

  // ── Wiring ──────────────────────────────────────────────────────────────
  function act(button) {
    if (!button || button.disabled || busy) return;
    ({
      close, check, save, sample, rest: downloadRest,
      pick: () => { $('#him-file').value = ''; $('#him-file').click(); }, // emptied, so the same file can be chosen again
      back: () => draw(w.step === 'check' ? 'rooms' : 'file', 'htl-slide-back'),
    })[button.dataset.himAct]?.();
  }
  $('#him-close').addEventListener('click', close);
  $('#him-footer').addEventListener('click', e => act(e.target.closest('[data-him-act]')));
  $('#him-file').addEventListener('change', e => readFile(e.target.files[0]));

  const modal = $('#him-modal');
  modal.addEventListener('mousedown', e => { if (e.target === modal && ['file', 'done'].includes(w.step)) close(); }); // else the matching would be lost
  // A file dropped beside the box must not open in place of the app
  ['dragover', 'dragleave', 'drop'].forEach(type => modal.addEventListener(type, e => {
    e.preventDefault();
    $('#him-form .him-drop')?.classList.toggle('is-over', type === 'dragover' && !busy);
    if (type === 'drop') readFile(e.dataTransfer?.files[0]);
  }));

  const form = $('#him-form');
  form.addEventListener('click', e => {
    if (busy) return;
    const t = sel => e.target.closest(sel);
    if (t('[data-him-act]')) act(t('[data-him-act]'));
    else if (t('[data-him-order]')) {
      w.order = t('[data-him-order]').dataset.himOrder;
      draw('rooms');
      form.querySelector('[data-him-order].active')?.focus({ preventScroll: true });
    } else if (t('[data-him-use]')) {
      const r = w.read.rooms[Number(t('[data-him-use]').dataset.himUse)];
      r.type_id = r.suggestion;
      draw('rooms');
    } else if (t('[data-him-filter]')) {
      w.filter = t('[data-him-filter]').dataset.himFilter;
      macGlideSize(win, () => draw('check'));
      form.querySelector('[data-him-filter].is-on')?.focus({ preventScroll: true });
    }
  });
  form.addEventListener('change', e => {
    if (busy) return;
    if (e.target.matches('[data-him-room]')) {
      const r = w.read.rooms[Number(e.target.dataset.himRoom)];
      r.skip = e.target.value === 'skip';
      r.type_id = Number(e.target.value) || null;
      r.how = null;
      e.target.closest('tr').querySelector('.him-how').textContent = '';
      showError('');
      drawFooter();
    } else if (e.target.matches('[data-him-accept]')) {
      w.accepted[e.target.checked ? 'add' : 'delete'](Number(e.target.dataset.himAccept));
      drawFooter();
    }
  });
  $('#hbk-import').addEventListener('click', open);
  $('#rb-hotel-import')?.addEventListener('click', () => { window.HotelTab.go('bookings'); open(); });

  return { open };
})();
