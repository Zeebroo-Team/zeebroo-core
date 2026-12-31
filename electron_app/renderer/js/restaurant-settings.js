'use strict';

// Restaurant billing settings: service charge % per order type, and which of
// the POS tax rules restaurant orders are taxed with. Narrow macOS-style sheet.
(() => {
  const ID = 'rst-settings-modal';
  const TYPES = [
    ['dine_in',  'Dine in',  'fa-table-cells-large'],
    ['takeaway', 'Takeaway', 'fa-bag-shopping'],
    ['delivery', 'Delivery', 'fa-motorcycle'],
    ['room_service', 'Room service', 'fa-bell-concierge'],
  ];
  const COPY_MODES = [
    ['ask',    'Ask each time'],
    ['always', 'Always print'],
    ['never',  'Never print'],
  ];
  const PRINT_MODES = [
    ['pos',     'Same as POS printer settings'],
    ['preview', 'Show preview first'],
    ['print',   'Print straight away'],
  ];
  const KITCHEN_MODES = [
    ['print',   'Print straight away'],
    ['preview', 'Show preview first'],
  ];
  let opening = false;

  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const num = v => (Math.round((parseFloat(v) || 0) * 100) / 100);

  function close() {
    const el = document.getElementById(ID);
    if (!el || el.style.display === 'none') return;
    el.classList.remove('mac-in');
    el.classList.add('mac-out');
    setTimeout(() => {
      if (!el.classList.contains('mac-out')) return;
      el.classList.remove('mac-out');
      el.style.display = 'none';
    }, 190);
  }

  function ruleLabel(r, currency) {
    return r.type === 'flat'
      ? `${esc(r.name)} <span class="rss-dim">${esc(currency)} ${num(r.value).toFixed(2)} per bill</span>`
      : `${esc(r.name)} <span class="rss-dim">${num(r.value)}%</span>`;
  }

  function render(data, currency) {
    const chosen = new Set(data.tax_rule_ids || []);
    const rules  = data.tax_rules || [];

    return `
      <div class="mac-titlebar">
        <div class="mac-title">
          <span class="mac-title-icon"><i class="fa fa-percent"></i></span>
          <div style="min-width:0"><div class="mac-title-main">Restaurant billing</div></div>
        </div>
        <div class="mac-win-btns" style="margin-left:auto">
          <button type="button" class="mac-close-btn mac-zoom-btn" data-mac-zoom title="Full screen"><i class="fa fa-expand"></i></button>
          <button type="button" class="mac-close-btn" data-rss-close title="Close (Esc)"><i class="fa fa-xmark"></i></button>
        </div>
      </div>
      <div class="mac-scroll rss-body">
        <div class="rss-alert mac-alert" id="rss-alert" style="display:none"></div>

        <div class="rss-group-title">Service charge</div>
        <div class="rss-group">
          ${TYPES.filter(([key]) => key !== 'room_service' || hasFeature('hotel_management')).map(([key, label, icon]) => `
            <label class="rss-row">
              <span class="rss-row-lbl"><i class="fa ${icon}"></i> ${label}</span>
              <span class="rss-pct">
                <input type="number" min="0" max="100" step="0.01" data-sc="${key}" value="${num(data.service_charge?.[key])}">
                <span>%</span>
              </span>
            </label>`).join('')}
        </div>

        <div class="rss-group-title">Tax</div>
        <div class="rss-group">
          ${rules.length
            ? rules.map(r => `
              <label class="rss-row rss-check">
                <span class="rss-row-lbl">${ruleLabel(r, currency)}</span>
                <input type="checkbox" data-tax="${esc(r.id)}"${chosen.has(r.id) ? ' checked' : ''}>
              </label>`).join('')
            : `<div class="rss-row rss-empty">No tax rules yet. Add them in POS settings under Tax.</div>`}
        </div>
        ${data.tax_follows_pos && rules.length
          ? '<p class="rss-note">Following your POS tax settings. Save here to choose the rules for restaurant orders yourself.</p>'
          : ''}

        <p class="rss-note">Applies to new orders. Open orders keep their rates.</p>

        <div class="rss-group-title">Printing</div>
        <div class="rss-group">
          <label class="rss-row">
            <span class="rss-row-lbl"><i class="fa fa-eye"></i> Bills and slips</span>
            <select class="rss-select" id="rss-bill-print">
              ${PRINT_MODES.map(([v, l]) => `<option value="${v}"${(data.bill_print || 'pos') === v ? ' selected' : ''}>${l}</option>`).join('')}
            </select>
          </label>
          <label class="rss-row">
            <span class="rss-row-lbl"><i class="fa fa-ticket"></i> Customer order slip</span>
            <select class="rss-select" id="rss-customer-copy">
              ${COPY_MODES.map(([v, l]) => `<option value="${v}"${(data.customer_copy || 'ask') === v ? ' selected' : ''}>${l}</option>`).join('')}
            </select>
          </label>
          <label class="rss-row">
            <span class="rss-row-lbl"><i class="fa fa-fire-burner"></i> Kitchen tickets</span>
            <select class="rss-select" id="rss-kitchen-print">
              ${KITCHEN_MODES.map(([v, l]) => `<option value="${v}"${(data.kitchen_print || 'print') === v ? ' selected' : ''}>${l}</option>`).join('')}
            </select>
          </label>
        </div>
        <p class="rss-note">The order slip shows the order number in large print and the items. It prints when the order is sent to the kitchen. After payment only the paid bill prints.</p>
      </div>
      <div class="po-aim-footer mac-footer">
        <button type="button" class="po-btn-ghost" data-rss-close>Cancel</button>
        <button type="button" class="po-btn-primary" id="rss-save"><i class="fa fa-check"></i> Save</button>
      </div>`;
  }

  async function save(el, currency) {
    const btn = el.querySelector('#rss-save');
    if (btn.disabled) return;
    const alertEl = el.querySelector('#rss-alert');
    alertEl.style.display = 'none';

    const service_charge = {};
    for (const inp of el.querySelectorAll('[data-sc]')) {
      const v = num(inp.value);
      if (v < 0 || v > 100) {
        alertEl.textContent = 'Service charge must be between 0 and 100%.';
        alertEl.style.display = '';
        inp.focus();
        return;
      }
      service_charge[inp.dataset.sc] = v;
    }
    const tax_rule_ids  = [...el.querySelectorAll('[data-tax]:checked')].map(c => c.dataset.tax);
    const customer_copy = el.querySelector('#rss-customer-copy')?.value || 'ask';
    const bill_print    = el.querySelector('#rss-bill-print')?.value || 'pos';
    const kitchen_print = el.querySelector('#rss-kitchen-print')?.value || 'print';

    btn.disabled = true;
    btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Saving';
    const res = await API.rstSaveSettings({ service_charge, tax_rule_ids, customer_copy, bill_print, kitchen_print });
    btn.disabled = false;
    btn.innerHTML = '<i class="fa fa-check"></i> Save';

    if (res.status !== 200) {
      alertEl.textContent = res.body?.message || 'Could not save the settings.';
      alertEl.style.display = '';
      return;
    }

    // The POS previews bills with these rates: make it reload them.
    if (typeof _rst !== 'undefined') {
      _rst.bootstrapLoaded = false;
      _rst.receipt = {
        ...(_rst.receipt || {}),
        customer_copy: res.body?.data?.customer_copy || customer_copy,
        bill_print:    res.body?.data?.bill_print    || bill_print,
        kitchen_print: res.body?.data?.kitchen_print || kitchen_print,
      };
    }
    toast('Restaurant billing saved', 'success');
    close();
  }

  async function open() {
    if (opening) return;
    opening = true;
    const res = await API.rstSettings();
    opening = false;
    if (res.status !== 200) {
      toast(res.body?.message || 'Could not load the restaurant settings', 'error');
      return;
    }
    const currency = (typeof _rst !== 'undefined' && _rst.currency) || '';

    let el = document.getElementById(ID);
    if (!el) {
      el = document.createElement('div');
      el.id = ID;
      el.className = 'modal-overlay mac-overlay';
      el.style.display = 'none';
      el.addEventListener('mousedown', e => { if (e.target === el) close(); });
      el.addEventListener('keydown', e => {
        if (e.key === 'Escape') { e.stopPropagation(); close(); }
        if (e.key === 'Enter' && e.target.tagName === 'INPUT') { e.preventDefault(); save(el, currency); }
      });
    }
    document.body.appendChild(el);
    el.innerHTML = `<div class="mac-window rss-window" tabindex="-1" data-mac-glide>${render(res.body?.data || {}, currency)}</div>`;
    window.SearchSelect?.enhanceAll(el);
    el.querySelectorAll('[data-rss-close]').forEach(b => b.addEventListener('click', close));
    el.querySelector('#rss-save').addEventListener('click', () => save(el, currency));

    el.classList.remove('mac-out');
    el.style.display = 'flex';
    el.classList.remove('mac-in');
    void el.offsetWidth;
    el.classList.add('mac-in');
    setTimeout(() => el.querySelector('[data-sc]')?.focus(), 40);
  }

  window.openRestaurantSettings = open;
})();
