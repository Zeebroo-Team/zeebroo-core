/* ══════════════════════════════════════════════════════════════════════════
   Receipt Printer window - the bill / receipt printer settings of this
   computer, opened from Restaurant POS - Setup (and the gear in the print
   previews). Same settings as the Printer tab in Settings, which only shows
   when the POS feature is on, so restaurant-only users can set them here.

   Saved on this computer (electronAPI.setPrinterConfig), not on the server.
   All names start with rpw / _rpw to avoid clashes in the shared renderer scope.
   ══════════════════════════════════════════════════════════════════════════ */
(function () {
  'use strict';

  const ID = 'rpw-overlay';
  let _rpwOpening = false;
  let _rpwSaving  = false;

  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const hasPrinting = () => !!window.electronAPI?.getPrinterConfig;

  function _rpwClose() {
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

  function _rpwModeHint(mode) {
    return mode === 'html'
      ? 'Prints through the Windows printer driver, on the paper size set in the driver.'
      : 'Sends commands straight to the receipt printer. Fast, and no Windows print box.';
  }

  function _rpwPrinterOptions(printers, current) {
    const names = printers.map(p => p.name);
    const list  = [...printers];
    if (current && !names.includes(current)) list.unshift({ name: current, displayName: `${current} (not found)` });
    return '<option value="">No printer - ask each time</option>'
      + list.map(p => `<option value="${esc(p.name)}"${p.name === current ? ' selected' : ''}>${esc(p.displayName || p.name)}${p.isDefault ? ' (default)' : ''}</option>`).join('');
  }

  function _rpwRender(cfg, printers) {
    const mode = cfg.mode === 'html' ? 'html' : 'escpos';
    return `
      <div class="mac-titlebar">
        <div class="mac-title">
          <span class="mac-title-icon"><i class="fa fa-receipt"></i></span>
          <div style="min-width:0"><div class="mac-title-main">Receipt printer</div></div>
        </div>
        <div class="mac-win-btns" style="margin-left:auto">
          <button type="button" class="mac-close-btn mac-zoom-btn" data-mac-zoom title="Full screen"><i class="fa fa-expand"></i></button>
          <button type="button" class="mac-close-btn" data-rpw-close title="Close (Esc)"><i class="fa fa-xmark"></i></button>
        </div>
      </div>
      <div class="mac-scroll rss-body">
        <div class="rss-alert" id="rpw-alert" style="display:none"></div>
        ${hasPrinting() ? '' : '<div class="rss-alert">Printing works in the desktop app only.</div>'}

        <div class="rss-group-title">Printer</div>
        <div class="rss-group">
          <div class="rss-row">
            <span class="rss-row-lbl"><i class="fa fa-print"></i> Printer</span>
            <span class="rpw-ctrl">
              <select id="rpw-name">${_rpwPrinterOptions(printers, cfg.name || '')}</select>
              <button type="button" class="rpw-icon-btn" id="rpw-refresh" title="Look for printers again" aria-label="Look for printers again"><i class="fa fa-rotate"></i></button>
            </span>
          </div>
          <div class="rss-row">
            <span class="rss-row-lbl"><i class="fa fa-microchip"></i> Print mode</span>
            <span class="rpw-ctrl">
              <select id="rpw-mode">
                <option value="escpos"${mode === 'escpos' ? ' selected' : ''}>ESC/POS - receipt printers</option>
                <option value="html"${mode === 'html' ? ' selected' : ''}>HTML window - office printers</option>
              </select>
            </span>
          </div>
          <div class="rss-row">
            <span class="rss-row-lbl"><i class="fa fa-ruler-horizontal"></i> Paper width</span>
            <span class="rpo-seg" role="group" aria-label="Paper width">
              <button type="button" data-rpw-paper="58"${cfg.paperWidth === 58 ? ' class="is-on"' : ''}>58 mm</button>
              <button type="button" data-rpw-paper="80"${cfg.paperWidth !== 58 ? ' class="is-on"' : ''}>80 mm</button>
            </span>
          </div>
        </div>
        <p class="rss-note" id="rpw-hint">${esc(_rpwModeHint(mode))}</p>

        <div class="rss-group-title">When printing</div>
        <div class="rss-group">
          <label class="rss-row rss-check" id="rpw-silent-row">
            <span class="rss-row-lbl"><span><b class="rpw-b">Print without the Windows print box</b><small class="rpw-sub">HTML window mode only. ESC/POS never shows it.</small></span></span>
            <input type="checkbox" id="rpw-silent"${cfg.silent !== false ? ' checked' : ''}>
          </label>
          <label class="rss-row rss-check">
            <span class="rss-row-lbl"><span><b class="rpw-b">Show the receipt preview after a sale</b><small class="rpw-sub">Off: the bill prints straight away.</small></span></span>
            <input type="checkbox" id="rpw-preview"${cfg.showPreview !== false ? ' checked' : ''}>
          </label>
        </div>
        <p class="rss-note" id="rpw-status">${printers.length ? `${printers.length} printer${printers.length === 1 ? '' : 's'} found on this computer.` : 'No printers found - install the printer driver and plug it in.'} Saved on this computer only.</p>
      </div>
      <div class="po-aim-footer mac-footer">
        <button type="button" class="po-btn-ghost rpw-test" id="rpw-test"><i class="fa fa-print"></i> Test print</button>
        <button type="button" class="po-btn-ghost" data-rpw-close>Cancel</button>
        <button type="button" class="po-btn-primary" id="rpw-save"><i class="fa fa-check"></i> Save</button>
      </div>`;
  }

  function _rpwRead(el) {
    return {
      name:        el.querySelector('#rpw-name').value || '',
      mode:        el.querySelector('#rpw-mode').value === 'html' ? 'html' : 'escpos',
      paperWidth:  +el.querySelector('[data-rpw-paper].is-on')?.dataset.rpwPaper === 58 ? 58 : 80,
      silent:      el.querySelector('#rpw-silent').checked,
      showPreview: el.querySelector('#rpw-preview').checked,
    };
  }

  function _rpwSyncMode(el) {
    const mode = el.querySelector('#rpw-mode').value;
    el.querySelector('#rpw-hint').textContent = _rpwModeHint(mode);
    el.querySelector('#rpw-silent-row').classList.toggle('is-off', mode !== 'html');
  }

  function _rpwAlert(el, msg) {
    const a = el.querySelector('#rpw-alert');
    a.textContent = msg || '';
    a.style.display = msg ? '' : 'none';
  }

  function _rpwBind(el) {
    el.querySelectorAll('[data-rpw-close]').forEach(b => b.addEventListener('click', _rpwClose));
    el.querySelector('#rpw-mode').addEventListener('change', () => _rpwSyncMode(el));
    _rpwSyncMode(el);

    el.querySelectorAll('[data-rpw-paper]').forEach(b => b.addEventListener('click', () => {
      el.querySelectorAll('[data-rpw-paper]').forEach(x => x.classList.toggle('is-on', x === b));
    }));

    el.querySelector('#rpw-name').addEventListener('change', e => {
      const name = e.target.value;
      _rpwAlert(el, name && typeof _isVirtualPrinter === 'function' && _isVirtualPrinter(name)
        ? `"${name}" saves a file and asks for a file name every time. Pick your receipt printer for printing straight away.`
        : '');
    });

    el.querySelector('#rpw-refresh').addEventListener('click', async e => {
      const btn = e.currentTarget;
      if (btn.disabled || !hasPrinting()) return;
      btn.disabled = true;
      btn.querySelector('i').className = 'fa fa-rotate fa-spin';
      const sel = el.querySelector('#rpw-name');
      const printers = await window.electronAPI.getPrinters().catch(() => []);
      sel.innerHTML = _rpwPrinterOptions(printers, sel.value);
      el.querySelector('#rpw-status').textContent = `${printers.length} printer${printers.length === 1 ? '' : 's'} found on this computer. Saved on this computer only.`;
      btn.querySelector('i').className = 'fa fa-rotate';
      btn.disabled = false;
    });

    el.querySelector('#rpw-test').addEventListener('click', async e => {
      const btn = e.currentTarget;
      if (btn.disabled || !hasPrinting() || typeof _printerTestPrint !== 'function') return;
      btn.disabled = true;
      btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Test print';
      try { await _printerTestPrint(_rpwRead(el)); }
      catch (err) { toast(`Test print failed - ${err?.message || err}`, 'error'); }
      finally {
        btn.disabled = false;
        btn.innerHTML = '<i class="fa fa-print"></i> Test print';
      }
    });

    el.querySelector('#rpw-save').addEventListener('click', async e => {
      const btn = e.currentTarget;
      if (_rpwSaving || !hasPrinting()) return;
      _rpwSaving = true;
      btn.disabled = true;
      btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Saving';
      try {
        const old = await window.electronAPI.getPrinterConfig().catch(() => ({})) || {};
        await window.electronAPI.setPrinterConfig({ ...old, ..._rpwRead(el) });
        // Settings - Printer reloads from the saved config the next time its tab opens.
        if (typeof _psmPrinterLoaded !== 'undefined') _psmPrinterLoaded = false;
        toast('Receipt printer saved', 'success');
        _rpwClose();
      } catch (err) {
        _rpwAlert(el, `Not saved - ${err?.message || err}`);
      } finally {
        _rpwSaving = false;
        btn.disabled = false;
        btn.innerHTML = '<i class="fa fa-check"></i> Save';
      }
    });
  }

  async function openReceiptPrinterWindow() {
    if (_rpwOpening) return;
    _rpwOpening = true;
    let cfg = {}, printers = [];
    try {
      if (hasPrinting()) {
        [cfg, printers] = await Promise.all([
          window.electronAPI.getPrinterConfig().catch(() => ({})),
          window.electronAPI.getPrinters().catch(() => []),
        ]);
      }
    } finally {
      _rpwOpening = false;
    }

    let el = document.getElementById(ID);
    if (!el) {
      el = document.createElement('div');
      el.id = ID;
      el.className = 'modal-overlay mac-overlay';
      el.style.display = 'none';
      el.addEventListener('mousedown', e => { if (e.target === el) _rpwClose(); });
      el.addEventListener('keydown', e => { if (e.key === 'Escape') { e.stopPropagation(); _rpwClose(); } });
    }
    document.body.appendChild(el); // in front of whatever opened it
    el.innerHTML = `<div class="mac-window rss-window rpw-window" tabindex="-1" data-mac-glide>${_rpwRender(cfg || {}, printers || [])}</div>`;
    window.SearchSelect?.enhanceAll(el);
    _rpwBind(el);

    el.classList.remove('mac-out');
    el.style.display = 'flex';
    el.classList.remove('mac-in');
    void el.offsetWidth;
    el.classList.add('mac-in');
    setTimeout(() => el.querySelector('.mac-window')?.focus(), 40);
  }

  window.openReceiptPrinterWindow = openReceiptPrinterWindow;
})();
