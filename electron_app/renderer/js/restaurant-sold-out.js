/* ══════════════════════════════════════════════════════════════════════════
   Restaurant - dishes that ran out.

   A sold out dish stays on the POS, grey, until it comes back: by itself at
   5:00 AM ("Today only") or when someone puts it back. Not the same as
   switching it off in Menu Items, which hides it.

   Used by the main window and by the Kitchen Display (kitchen.html), so it
   relies on nothing from app.js.

   window.RstSoldOut
       load()          read what is sold out now
       tick()          same, for a timer; also notices a dish coming back at 5
       isSold(id)      is this dish sold out right now?
       put(id, sold)   change one dish; resolves an error message or null
       open(search)    the window with every dish
       count()         how many are sold out
       stockOf(id)     what is left of an outsourced dish, undefined when not counted
   A 'rst-sold-out' event on window says that something changed.
   Changes need internet: the other tills have to be told.
   ══════════════════════════════════════════════════════════════════════════ */
(function () {
  'use strict';

  const BACK_HOUR = 5; // after closing, also for places open past midnight
  const OFFLINE   = 'This needs an internet connection, so the other tills and the kitchen know too.';

  let sold    = new Map(); // dish id -> when it comes back (ms), or null
  let shown   = '';        // what the last event told
  let stock   = {};        // outsourced dishes that are counted: dish id -> what is left
  let version = 0;         // counts changes made here, to drop answers from before them
  let win     = null;

  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  async function request(method, path, body = null) {
    try { return await window.electronAPI.apiRequest(method, `/restaurant/sold-out${path}`, body); }
    catch { return { status: 0, body: null }; }
  }

  // ── What is sold out ─────────────────────────────────────────────────────
  const isSold = id => sold.has(id) && (sold.get(id) === null || sold.get(id) > Date.now());
  const ids    = () => [...sold.keys()].filter(isSold);

  function take(rows) {
    sold = new Map((rows || []).map(r => [r.id, r.until ? new Date(r.until).getTime() : null]));
    announce();
  }

  function announce() {
    const now = ids().map(id => `${id}:${sold.get(id)}`).sort().join();
    if (now === shown) return;
    shown = now;
    win?.render();
    window.dispatchEvent(new CustomEvent('rst-sold-out'));
  }

  async function load() {
    const at  = version;
    const res = await request('GET', '');
    // Offline this is the last list this PC saw: still better than nothing
    if (res.status === 200 && res.body?.stock) {
      const changed = JSON.stringify(stock) !== JSON.stringify(res.body.stock);
      stock = res.body.stock;
      if (changed) window.dispatchEvent(new CustomEvent('rst-sold-out')); // the cards show what is left
    }
    if (at === version && res.status === 200 && Array.isArray(res.body?.data)) take(res.body.data);
  }

  function tick() {
    announce();
    return load();
  }

  /** The next 5 AM. In the hour before it, the one after: it would be back at once. */
  function backTime(now = new Date()) {
    const d = new Date(now);
    d.setHours(BACK_HOUR, 0, 0, 0);
    while (d - now < 3600e3) d.setDate(d.getDate() + 1);
    return d;
  }

  async function put(id, soldOut, untilPutBack = false) {
    version++;
    const res = await request('PUT', `/${id}`, { sold_out: soldOut, until: soldOut && !untilPutBack ? backTime().toISOString() : null });
    version++;
    if (res.status === 200 && !res.offline && Array.isArray(res.body?.data)) { take(res.body.data); return null; }
    if (res.offline || [0, 502, 503, 504].includes(res.status)) return OFFLINE;
    return Object.values(res.body?.errors || {}).flat()[0] || res.body?.message || 'Could not save it. Try again.';
  }

  function backText(id) {
    const until = sold.get(id);
    if (!until) return 'Until you put it back';
    const d    = new Date(until);
    const day  = d.toDateString() === new Date().toDateString() ? 'today' : 'tomorrow';
    return `Back ${day} at ${d.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' })}`;
  }

  // ── The window ───────────────────────────────────────────────────────────
  function open(search = '') {
    if (win) return;
    const el = document.createElement('div');
    el.className = 'modal-overlay mac-overlay rso-overlay';
    el.innerHTML = `
      <div class="mac-window rso-window" role="dialog" aria-modal="true" aria-labelledby="rso-title" data-mac-glide>
        <div class="mac-titlebar">
          <div class="mac-title">
            <span class="mac-title-icon"><i class="fa fa-ban"></i></span>
            <div style="min-width:0"><div class="mac-title-main" id="rso-title">Sold out</div><div class="mac-title-sub" data-count></div></div>
          </div>
          <div class="mac-win-btns" style="margin-left:auto">
            ${typeof macGlideSize === 'function' ? '<button type="button" class="mac-close-btn mac-zoom-btn" data-mac-zoom title="Full screen"><i class="fa fa-expand"></i></button>' : ''}
            <button type="button" class="mac-close-btn" data-close title="Close (Esc)"><i class="fa fa-xmark"></i></button>
          </div>
        </div>
        <div class="rso-tools">
          <label class="rso-search"><i class="fa fa-magnifying-glass"></i><input type="text" placeholder="Search dishes..." aria-label="Search dishes"></label>
          <div class="rso-for"><span>Sold out for</span>
            <div class="rso-seg" role="radiogroup" aria-label="Sold out for">
              <button type="button" role="radio" data-for="day">Today only</button>
              <button type="button" role="radio" data-for="back">Until I put it back</button>
            </div>
          </div>
        </div>
        <div class="mac-scroll rso-scroll">
          <div class="rso-error mac-alert" role="alert" style="display:none"></div>
          <div data-list><div class="rso-empty"><i class="fa fa-spinner fa-spin"></i> Loading dishes...</div></div>
        </div>
        <div class="po-aim-footer mac-footer"><button type="button" class="po-btn-primary" data-close>Done</button></div>
      </div>`;
    document.body.appendChild(el);

    const list  = el.querySelector('[data-list]');
    const error = el.querySelector('.rso-error');
    const input = el.querySelector('input');
    const saving = new Set();
    let dishes = null;
    let untilPutBack = false;
    input.value = search;

    const say = msg => { error.textContent = msg || ''; error.style.display = msg ? '' : 'none'; };

    const rowHtml = d => {
      const out  = isSold(d.id);
      const busy = saving.has(d.id);
      return `<div class="rso-row${out ? ' is-out' : ''}">
        <span class="rso-name">${esc(d.name)}<small>${esc(out ? backText(d.id) : d.category || '')}</small></span>
        <button type="button" class="rso-btn" data-id="${d.id}" data-to="${out ? 0 : 1}"${busy ? ' disabled' : ''} aria-label="${esc(d.name)}: ${out ? 'put back on sale' : 'mark sold out'}">${
          busy ? '<i class="fa fa-spinner fa-spin"></i>' : out ? 'Put back on sale' : 'Sold out'}</button>
      </div>`;
    };
    const section = (title, rows) => (rows.length ? `<h3 class="rso-head">${title}</h3><div class="rso-list">${rows.map(rowHtml).join('')}</div>` : '');

    function render() {
      const n = ids().length;
      el.querySelector('[data-count]').textContent = n ? `${n} ${n === 1 ? 'dish' : 'dishes'} sold out now` : 'Everything is on sale';
      el.querySelectorAll('[data-for]').forEach(b => {
        const on = (b.dataset.for === 'back') === untilPutBack;
        b.classList.toggle('is-on', on);
        b.setAttribute('aria-checked', String(on));
      });
      if (!dishes) return;
      const q    = input.value.trim().toLowerCase();
      const hits = dishes.filter(d => !q || d.name.toLowerCase().includes(q));
      const focused = list.contains(document.activeElement) ? document.activeElement.dataset.id : null;
      list.innerHTML = section('Sold out now', hits.filter(d => isSold(d.id))) + section('On sale', hits.filter(d => !isSold(d.id)))
        || `<div class="rso-empty">${q ? 'No dish with that name.' : 'No dishes on your menu yet.'}</div>`;
      if (focused) list.querySelector(`[data-id="${focused}"]`)?.focus({ preventScroll: true });
    }

    async function change(btn) {
      const id = Number(btn.dataset.id);
      if (saving.has(id)) return;
      saving.add(id);
      say('');
      render();
      const msg = await put(id, btn.dataset.to === '1', untilPutBack);
      saving.delete(id);
      if (win?.el !== el) return;
      say(msg);
      render();
    }

    const onKey = e => { if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(); } };
    function close() {
      if (win?.el !== el) return;
      win = null;
      document.removeEventListener('keydown', onKey, true);
      el.classList.remove('mac-in');
      el.classList.add('mac-out');
      setTimeout(() => el.remove(), 175);
    }

    el.addEventListener('click', e => {
      const btn = e.target.closest('[data-id]');
      const seg = e.target.closest('[data-for]');
      if (btn) change(btn);
      else if (seg) { untilPutBack = seg.dataset.for === 'back'; render(); }
      else if (e.target.closest('[data-close]')) close();
    });
    el.addEventListener('mousedown', e => { if (e.target === el) close(); });
    input.addEventListener('input', render);
    document.addEventListener('keydown', onKey, true);

    win = { el, render };
    el.style.display = 'flex';
    el.classList.add('mac-in');
    render();
    setTimeout(() => input.focus(), 40);

    Promise.all([request('GET', '/dishes'), load()]).then(([res]) => {
      if (win?.el !== el) return;
      if (res.status === 200 && Array.isArray(res.body?.data)) { dishes = res.body.data; render(); return; }
      list.innerHTML = '';
      say(res.offline || [0, 502, 503, 504].includes(res.status) ? OFFLINE : res.body?.message || 'Could not load your dishes.');
    });
  }

  window.RstSoldOut = { load, tick, isSold, put, open, count: () => ids().length, stockOf: id => stock[id] };
})();
