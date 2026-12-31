'use strict';

// Hotel > Companies: travel agents and companies that send guests, with their own room prices.
// The company of a booking is chosen in hotel-bookings.js. Server side: Modules/Hotel CompanyApiController.
window.HotelCompanies = (() => {
  const Pager = window.HotelPager;
  const { errorOf } = window.HotelTab;
  const KINDS = { agent: 'Travel agent', company: 'Company' };
  const st = { rows: [], types: [], q: '', page: 1, loaded: false, seq: 0 };
  const list = $('#hco-list');
  const form = $('#hco-form');
  let item = null; // the company in the window, null for a new one
  let busy = false;
  let part = 'companies'; // or a list of another file
  const others = { invoices: () => window.HotelInvoices, websites: () => window.HotelWebsites };

  const r2 = v => Math.round((Number(v) + Number.EPSILON) * 100) / 100;
  const val = id => $(id).value.trim();
  const count = (n, one, many) => `${n} ${n === 1 ? one : many}`;

  // ── List ────────────────────────────────────────────────────────────────
  /** Companies, their invoices or the websites, whichever is on screen. */
  const load = () => others[part] ? others[part]().load() : loadCompanies();

  function showPart(name) {
    part = name;
    $$('#hco-seg [data-hco-part]').forEach(b => { const on = b.dataset.hcoPart === part; b.classList.toggle('active', on); b.setAttribute('aria-pressed', on); });
    $$('#hotel-companies-view [data-part]').forEach(el => { el.style.display = el.dataset.part === part ? '' : 'none'; });
  }

  async function loadCompanies() {
    const seq = ++st.seq;
    if (!st.loaded) list.innerHTML = '<div class="finance-loading"><i class="fa fa-spinner fa-spin"></i> Loading agents and companies...</div>';
    const res = await API.hotelCompanies().catch(() => ({ status: 0 }));
    if (seq !== st.seq) return;
    st.loaded = res.status === 200;
    if (!st.loaded) {
      Pager.paint($('#hco-pager'), null);
      list.innerHTML = `<div class="finance-empty"><div class="finance-empty-icon"><i class="fa fa-triangle-exclamation"></i></div>
        <p>${escHtml(errorOf(res, 'Could not load the agents and companies'))}</p><button type="button" class="htl-btn" data-retry>Try again</button></div>`;
      return;
    }
    Object.assign(st, { rows: res.body.data.companies, types: res.body.data.types });
    render();
  }

  function reset() {
    Object.assign(st, { rows: [], types: [], q: '', page: 1, loaded: false });
    st.seq++;
    $('#hco-search').value = '';
    list.innerHTML = '';
    showPart('companies');
    Object.values(others).forEach(other => other().reset());
  }

  const cardRow = (label, value) => `<div class="htl-card-row"><span>${escHtml(label)}</span><b>${escHtml(value)}</b></div>`;

  function cardHtml(c) {
    const fixed = c.prices.length;
    return `<div class="htl-card" data-id="${c.id}" role="button" tabindex="0"><div class="htl-card-top"><span class="htl-card-ico"><i class="fa fa-building"></i></span>
        <div class="htl-info"><div class="htl-card-name" title="${escAttr(c.name)}">${escHtml(c.name)}</div><div class="htl-card-sub">${escHtml([KINDS[c.kind], c.phone].filter(Boolean).join(' · '))}</div></div>
        <button type="button" class="htl-btn is-icon is-danger" data-delete title="Delete" aria-label="Delete ${escAttr(c.name)}"><i class="fa fa-trash"></i></button></div>
      <div class="htl-card-group">${c.discount_percent || !fixed ? cardRow('Discount', c.discount_percent ? `${c.discount_percent}%` : 'None') : ''}${fixed ? cardRow('Fixed prices', count(fixed, 'room type', 'room types')) : ''}
        ${cardRow('Bookings', String(c.bookings))}${c.owed > 0 ? cardRow('To pay', formatMoney(c.owed)) : ''}${c.is_active ? '' : '<div class="htl-card-row"><span>Status</span><span class="htl-pill is-past">Not used</span></div>'}</div></div>`;
  }

  function render() {
    const q = st.q.toLowerCase();
    const found = st.rows.filter(c => !q || [c.name, c.contact_person, c.phone, c.email].some(v => String(v ?? '').toLowerCase().includes(q)));
    const { rows, meta } = Pager.slice(found, st.page);
    st.page = meta.current_page;
    Pager.paint($('#hco-pager'), meta, ['agent or company', 'agents and companies']);
    const [title, text] = q ? ['Nothing found', 'Try another name or phone number.'] : ['No agents or companies yet', 'Add the travel agents and companies that send you guests.'];
    list.innerHTML = rows.length ? `<p class="htl-hint">Travel agents and offices that send guests to you. They pay you.</p><div class="htl-cards">${rows.map(cardHtml).join('')}</div>`
      : `<div class="finance-empty"><div class="finance-empty-icon"><i class="fa fa-building"></i></div><p>${title}</p><span>${text}</span></div>`;
  }

  // ── Window ──────────────────────────────────────────────────────────────
  const req = label => `<span>${label} <span class="mac-required">*</span></span>`;
  const field = (label, id, attrs, value = '', full = false) => `<label class="mac-field${full ? ' rst-pow-full' : ''}">${label}<input class="po-field-input" id="hco-${id}" ${attrs} value="${escAttr(value ?? '')}"></label>`;
  const select = (label, id, options, value) => `<div class="mac-field"><label for="hco-${id}">${label}</label><select class="po-field-input" id="hco-${id}">${Object.entries(options).map(([k, v]) => `<option value="${k}"${k === value ? ' selected' : ''}>${v}</option>`).join('')}</select></div>`;
  const number = 'type="number" min="0" step="0.01" data-wheel-blur';

  function formHtml() {
    const c = item || { kind: 'agent', is_active: true, prices: [], pay_days: 30 };
    const fixed = id => c.prices.find(p => p.room_type_id === id)?.price_per_night;
    return `<div class="hbk-cols"><div><div class="hbk-head">Contact</div><div class="rst-pow-grid hms-fields">
        ${field(req('Name'), 'name', 'type="text" maxlength="100"', c.name, true)}
        ${select('Type', 'kind', KINDS, c.kind)}${select('Status', 'active', { yes: 'In use', no: 'Not used' }, c.is_active ? 'yes' : 'no')}
        ${field('Contact person', 'contact', 'type="text" maxlength="100"', c.contact_person)}${field('Phone', 'phone', 'type="tel" maxlength="40"', c.phone)}
        ${field('Email', 'email', 'type="email" maxlength="150"', c.email)}${field('Tax number', 'tax', 'type="text" maxlength="60"', c.tax_number)}
        ${field('Address', 'address', 'type="text" maxlength="255"', c.address, true)}${field('Notes', 'notes', 'type="text" maxlength="500"', c.notes, true)}</div></div>
      <div><div class="hbk-head">Room prices</div><div class="rst-pow-grid hms-fields">${field('Discount on all rooms (%)', 'percent', `${number} max="100" placeholder="0"`, c.discount_percent || '', true)}</div>
        ${st.types.length ? `<div class="hbk-head">Fixed price per night</div><div class="hbk-group hco-prices">${st.types.map(t => `<label class="hco-price"><span>${escHtml(t.name)}<small>Normal price ${escHtml(formatMoney(t.price))}</small></span>
          <input class="po-field-input" ${number} data-type="${t.id}" value="${escAttr(fixed(t.id) ?? '')}"></label>`).join('')}</div>` : ''}
        <p class="htl-hint">A fixed price is used instead of the discount, and is the same in every season. Leave it empty to use the discount.</p>
        <div class="hbk-head">Credit</div><div class="rst-pow-grid hms-fields">${field('Credit limit', 'limit', `${number} placeholder="No limit"`, c.credit_limit ?? '')}${field('Days to pay', 'days', 'type="number" min="0" max="365" step="1" data-wheel-blur', c.pay_days)}</div>
        <p class="htl-hint">A guest cannot check out on the credit of the company when it goes over the limit.</p></div></div>
      ${item?.bookings ? '<p class="htl-hint">Bookings you already have keep their price.</p>' : ''}`;
  }

  /** An empty price shows what the discount makes of it. */
  function showDiscount() {
    const percent = Math.min(100, Math.max(0, Number($('#hco-percent').value) || 0));
    form.querySelectorAll('[data-type]').forEach(el => {
      el.placeholder = r2(st.types.find(t => t.id === Number(el.dataset.type)).price * (1 - percent / 100)).toFixed(2);
    });
  }

  function showError(msg) {
    const el = $('#hco-err');
    el.textContent = msg || '';
    el.style.display = msg ? '' : 'none';
    if (msg) el.scrollIntoView({ block: 'nearest' });
  }

  function openWin(company) {
    if (busy || !st.loaded) return;
    item = company;
    $('#hco-title').textContent = item ? 'Edit Agent or Company' : 'Add Agent or Company';
    form.innerHTML = formHtml();
    window.HotelTab.pickers(form);
    showDiscount();
    showError('');
    _rstPoWinShow($('#hco-modal'));
    setTimeout(() => $('#hco-name')?.focus({ preventScroll: true }), 60);
  }

  const close = () => { if (!busy) _rstPoWinHide($('#hco-modal')); };

  async function save() {
    if (busy) return;
    const inputs = [...form.querySelectorAll('[data-type]')];
    const percent = Number(val('#hco-percent') || 0), limit = val('#hco-limit'), days = Number(val('#hco-days') || NaN);
    const problem = !val('#hco-name') ? 'Enter the name.'
      : !$('#hco-email').checkValidity() ? 'Check the email address.'
      : [...form.querySelectorAll('input[type="number"]')].some(el => el.validity.badInput) ? 'Check the numbers.'
      : !(percent >= 0 && percent <= 100) ? 'The discount must be from 0 to 100%.'
      : inputs.some(el => el.value !== '' && !(Number(el.value) > 0)) ? 'A fixed price must be more than zero. Leave it empty to use the discount.'
      : limit !== '' && !(Number(limit) >= 0) ? 'The credit limit cannot be below zero.'
      : !(Number.isInteger(days) && days >= 0 && days <= 365) ? 'Enter the days to pay, from 0 to 365.' : '';
    if (problem) { showError(problem); return; }
    const body = {
      name: val('#hco-name'), kind: val('#hco-kind'), is_active: val('#hco-active') === 'yes', contact_person: val('#hco-contact') || null, phone: val('#hco-phone') || null,
      email: val('#hco-email') || null, tax_number: val('#hco-tax') || null, address: val('#hco-address') || null, notes: val('#hco-notes') || null,
      discount_percent: r2(percent), credit_limit: limit === '' ? null : r2(limit), pay_days: days,
      prices: inputs.filter(el => el.value !== '').map(el => ({ room_type_id: Number(el.dataset.type), price_per_night: r2(el.value) })),
    };
    showError('');
    busy = true;
    const done = _rstPoBtnBusy($('#hco-save'), 'Saving...');
    let res;
    try { res = await (item ? API.hotelUpdateCompany(item.id, body) : API.hotelCreateCompany(body)); } catch { res = { status: 0 }; } finally { busy = false; done(); }
    if (res.status !== 200 && res.status !== 201) { showError(errorOf(res, 'Could not save this. Try again.')); return; }
    close();
    toast(item ? `${KINDS[body.kind]} saved` : `${KINDS[body.kind]} added`, 'success');
    load();
  }

  async function remove(company, button) {
    if (busy || !await _rstAsk(`Delete ${company.name}?`, 'This cannot be undone.', 'Delete')) return;
    busy = true;
    const icon = button.querySelector('i'), was = icon.className;
    icon.className = 'fa fa-spinner fa-spin';
    let res;
    try { res = await API.hotelDeleteCompany(company.id); } catch { res = { status: 0 }; } finally { busy = false; icon.className = was; }
    if (res.status === 200) load(); else toast(errorOf(res, 'Could not delete this. Try again.'), 'error');
  }

  // ── Wiring ──────────────────────────────────────────────────────────────
  const rowOf = el => st.rows.find(c => c.id === Number(el.closest('[data-id]')?.dataset.id));
  $('#hco-seg').addEventListener('click', e => { const b = e.target.closest('[data-hco-part]'); if (b && b.dataset.hcoPart !== part) { showPart(b.dataset.hcoPart); load(); } });
  $('#hco-search').addEventListener('input', e => { st.q = e.target.value.trim(); st.page = 1; if (st.loaded) render(); });
  Pager.mount($('#hco-pager'), page => { st.page = page; render(); }, list);
  $('#hco-add').addEventListener('click', () => openWin(null));
  list.addEventListener('click', e => {
    if (e.target.closest('[data-retry]')) { load(); return; }
    const company = rowOf(e.target), del = e.target.closest('[data-delete]');
    if (company) del ? remove(company, del) : openWin(company);
  });
  list.addEventListener('keydown', e => { if (['Enter', ' '].includes(e.key) && e.target.matches('[data-id]')) { e.preventDefault(); openWin(rowOf(e.target)); } });
  $('#hco-close').addEventListener('click', close);
  $('#hco-cancel').addEventListener('click', close);
  $('#hco-save').addEventListener('click', save);
  form.addEventListener('input', e => { showError(''); if (e.target.id === 'hco-percent') showDiscount(); });
  form.addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.tagName === 'INPUT') { e.preventDefault(); save(); } });
  $('#rb-hotel-companies')?.addEventListener('click', () => window.HotelTab.go('companies'));

  return { load, reset };
})();
