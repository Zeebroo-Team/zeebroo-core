'use strict';

// Hotel: messages to the guest of a booking, by email (sent by the server) or WhatsApp (opens with
// the text ready), and the settings of their texts. One window: write, sent, settings.
// Server side: Modules/Hotel MessageApiController. Load after hotel-bookings.js.
window.HotelMessages = (() => {
  const { errorOf, today, nightsBetween } = window.HotelTab;
  const MAX_LINK = 2000; // Windows does not open longer links
  const win = $('#hms-window');
  let w = null; // { step, booking, data, kind, channel, to, drafts, onClose, offer, sent, conf, tab, field }
  let busy = false;

  const val = id => $(id)?.value.trim() ?? '';
  const when = at => new Date(at).toLocaleString('en-GB', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
  const btn = (act, text, cls = 'po-btn-ghost') => `<button type="button" class="${cls}" data-hms-act="${act}">${text}</button>`;
  const CHANNEL = { email: 'Email', whatsapp: 'WhatsApp' };
  const STATUS = { sent: 'sent', opened: 'opened', failed: 'not sent' };

  /** One line about the last message, for the booking window. */
  const lastText = history => history.length ? `${history[0].name}: ${CHANNEL[history[0].channel]} ${STATUS[history[0].status]}, ${when(history[0].at)}` : 'Nothing sent yet';

  const message = () => w.data.messages.find(m => m.kind === w.kind);
  const draft = () => w.drafts[w.kind] ??= { subject: message().subject, text: message().text };
  const lastOf = kind => w.data.history.find(h => h.kind === kind && h.status !== 'failed');

  /** The message that is most likely wanted now. */
  function suggest() {
    const kinds = w.data.messages.map(m => m.kind);
    if (w.booking.status !== 'confirmed' || !lastOf('confirmation')) return kinds[0] ?? null;
    return nightsBetween(today(), w.booking.check_in) <= 1 ? 'reminder' : 'changed';
  }

  const top = (icon, name, small) => `<div class="hbk-sum-top"><span class="htl-card-ico"><i class="fa ${icon}"></i></span>
    <div class="hbk-sum-name">${escHtml(name)}</div>${small ? `<div class="hbl-sub">${escHtml(small)}</div>` : ''}</div>`;

  function historyHtml() {
    const { history } = w.data;
    return history.length ? `<details class="hbl-history"${history[0].status === 'failed' || !w.kind ? ' open' : ''}><summary>Sent before</summary><div class="hbk-group">${history.map(h => `<div class="hbk-sum-row hbl-charge"><div class="htl-info"><div>${escHtml(h.name)}</div>
      <small>${escHtml([h.to, h.by, when(h.at)].filter(Boolean).join(' · '))}</small>${h.error ? `<small class="hms-bad">${escHtml(h.error)}</small>` : ''}</div>
      <b${h.status === 'failed' ? ' class="hms-bad"' : ''}>${CHANNEL[h.channel]} ${STATUS[h.status]}</b></div>`).join('')}</div></details>` : '';
  }

  // ── Steps ───────────────────────────────────────────────────────────────
  const STEPS = {
    write: {
      get size() { return w.kind ? 'is-booking' : 'is-view'; }, title: () => w.offer ? 'Send the Confirmation?' : `Message to ${w.booking.guest.name}`,
      html: () => {
        if (!w.kind) return `${top('fa-envelope', w.booking.guest.name, 'There is no message for this booking.')}${historyHtml()}`;
        const { messages } = w.data, email = w.channel === 'email';
        // Who gets it on the left, what it says on the right
        return `<div class="hbk-cols"><div>${messages.length > 1 && !w.offer ? `<div class="hbk-packs" role="radiogroup" aria-label="Message">${messages.map(m => {
            const on = m.kind === w.kind, last = lastOf(m.kind);
            return `<button type="button" class="hbk-pack${on ? ' is-on' : ''}" role="radio" aria-checked="${on}" data-kind="${m.kind}"><i class="fa ${on ? 'fa-circle-check' : 'fa-circle'}"></i>
              <b>${escHtml(m.name)}</b><small>${last ? `${last.status === 'sent' ? 'Sent' : 'Opened'} ${escHtml(when(last.at))}` : 'Not sent yet'}</small></button>`;
          }).join('')}</div>` : ''}
          <div class="htl-seg hbl-seg" role="group" aria-label="Send by">${Object.entries(CHANNEL).map(([k, name]) => `<button type="button" class="htl-seg-btn${k === w.channel ? ' active' : ''}" aria-pressed="${k === w.channel}" data-channel="${k}">
            <i class="${k === 'email' ? 'fa fa-envelope' : 'fab fa-whatsapp'}"></i> ${name}</button>`).join('')}</div>
          <div class="rst-pow-grid hms-fields">
            <label class="mac-field rst-pow-full">${email ? 'Email address' : 'Phone number'}<input type="${email ? 'email' : 'tel'}" class="po-field-input" id="hms-to" maxlength="${email ? 191 : 40}" autocomplete="off" placeholder="${email ? 'guest@example.com' : 'e.g. 077 123 4567'}" value="${escAttr(w.to[w.channel])}"></label></div>
          ${message().has_bill ? `<p class="htl-hint"><i class="fa fa-paperclip"></i> ${email ? `The bill goes with the email as a PDF.` : 'WhatsApp gets only the text. The bill PDF goes by email.'}</p>` : ''}
          ${!w.data[email ? 'email' : 'phone'] ? `<p class="htl-hint">This guest has no ${email ? 'email address' : 'phone number'} yet. What you type is saved on the guest.</p>` : ''}</div>
          <div class="rst-pow-grid hms-fields">
            ${email ? `<label class="mac-field rst-pow-full">Subject<input type="text" class="po-field-input" id="hms-subject" maxlength="200" value="${escAttr(draft().subject)}"></label>` : ''}
            <label class="mac-field rst-pow-full">Message<textarea class="po-field-input" id="hms-text" rows="11" maxlength="5000">${escHtml(draft().text)}</textarea></label></div></div>
          ${historyHtml()}`;
      },
      footer: () => !w.kind ? btn('close', 'Close', 'po-btn-primary') : (hasMemberPerm('hotel_rooms') && !w.offer ? btn('settings', 'Edit texts') : '')
        + btn('close', w.offer ? 'Not now' : 'Cancel') + btn('send', w.channel === 'email' ? 'Send email' : 'Open WhatsApp', 'po-btn-primary'),
    },

    sent: {
      size: 'is-narrow', title: () => w.sent.channel === 'email' ? 'Email Sent' : 'WhatsApp',
      html: () => w.sent.channel === 'email' ? `${top('fa-check', 'The email is sent', w.sent.to)}<p class="htl-hint hms-mid">You can see it on the booking, under Messages.</p>`
        : `${top('fa-check', 'WhatsApp is open', w.sent.to)}<p class="htl-hint hms-mid">${w.sent.long ? 'This message is too long for the link, so it is copied. Paste it in the chat, then press send.' : 'The message is ready in the chat. Press send there.'}</p>`,
      footer: () => (w.sent.channel === 'whatsapp' ? btn('again', 'Open again') : '') + btn('close', 'Done', 'po-btn-primary'),
    },

    settings: {
      size: 'is-booking', title: () => 'Message Settings',
      html: () => {
        const c = w.conf, tab = (key, name) => `<button type="button" class="htl-chip${w.tab === key ? ' is-on' : ''}" aria-pressed="${w.tab === key}" data-tab="${key}">${escHtml(name)}</button>`;
        const t = c.texts[w.tab];
        return `<div class="htl-chips hms-tabs">${tab('house', 'Hotel details')}${Object.entries(c.names).map(([k, n]) => tab(k, n)).join('')}</div>
          <div class="hbk-cols">${w.tab === 'house' ? `<div><div class="rst-pow-grid hms-fields">
              <label class="mac-field">Check-in from<input type="time" class="po-field-input" id="hms-in" value="${escAttr(c.check_in_time ?? '')}"></label>
              <label class="mac-field">Check-out until<input type="time" class="po-field-input" id="hms-out" value="${escAttr(c.check_out_time ?? '')}"></label></div>
              <p class="htl-hint">These are used in the messages and on the registration card. What you leave empty is left out.</p></div>
              <div class="rst-pow-grid hms-fields">
              <label class="mac-field rst-pow-full">Hotel rules<textarea class="po-field-input" id="hms-rules" rows="7" maxlength="2000" placeholder="No smoking in the rooms. Quiet time is from 10 PM...">${escHtml(c.rules ?? '')}</textarea></label></div>`
            : `<div class="rst-pow-grid hms-fields"><label class="mac-field rst-pow-full">Subject of the email<input type="text" class="po-field-input" id="hms-subject" maxlength="150" value="${escAttr(t.subject)}"></label>
              <label class="mac-field rst-pow-full">Message<textarea class="po-field-input" id="hms-text" rows="11" maxlength="3000">${escHtml(t.text)}</textarea></label></div>
              <div><div class="hbk-head hms-words-head">Click to add</div><div class="htl-chips hms-words">${Object.entries(c.words).map(([k, n]) => `<button type="button" class="htl-chip" data-word="${k}" title="{${k}}">${escHtml(n)}</button>`).join('')}</div>
              <p class="htl-hint">Words in {brackets} are filled in for each booking. A line is left out when its word is empty.</p></div>`}</div>`;
      },
      footer: () => (w.tab !== 'house' ? btn('first', 'Use first text') : '') + (w.booking ? btn('back', 'Back') : btn('close', 'Cancel')) + btn('save', 'Save', 'po-btn-primary'),
    },
  };

  function draw(step, slide = '') {
    const s = STEPS[step];
    const change = () => {
      w.step = step;
      const zoomed = win.classList.contains('mac-zoomed'); // full screen stays on from step to step
      win.className = `mac-window rst-pow-window hbk-window ${s.size}${zoomed ? ' mac-zoomed' : ''}`;
      $('#hms-title').textContent = s.title();
      const box = $('#hms-form');
      box.className = '';
      box.innerHTML = s.html();
      void box.offsetWidth; // restart the slide
      box.className = slide;
      $('#hms-footer').innerHTML = `<span class="hbk-info"></span>${s.footer()}`;
      showError('');
    };
    if (slide) { macGlideSize(win, change); win.querySelector('.mac-scroll').scrollTop = 0; } else change();
  }

  function showError(msg) {
    const el = $('#hms-err');
    el.textContent = msg || '';
    el.style.display = msg ? '' : 'none';
    if (msg) el.scrollIntoView({ block: 'nearest' });
  }

  /** Keep what is typed, so changing the message or the tab loses nothing. */
  function capture() {
    if (w.step === 'write' && w.kind) {
      w.to[w.channel] = val('#hms-to');
      if ($('#hms-subject')) draft().subject = val('#hms-subject');
      draft().text = $('#hms-text').value;
    } else if (w.step === 'settings' && w.tab === 'house') {
      Object.assign(w.conf, { check_in_time: val('#hms-in') || null, check_out_time: val('#hms-out') || null, rules: val('#hms-rules') || null });
    } else if (w.step === 'settings') w.conf.texts[w.tab] = { subject: val('#hms-subject'), text: $('#hms-text').value };
  }

  /** Run a request with a spinner in the clicked button and the window locked. */
  async function working(button, text, task) {
    busy = true;
    const icon = button?.querySelector(':scope > i.fa');
    const was = icon?.className;
    const restore = button && !icon ? _rstPoBtnBusy(button, text) : null;
    if (icon) icon.className = 'fa fa-spinner fa-spin';
    try { return await task(); } catch { return { status: 0 }; } finally {
      busy = false;
      restore?.();
      if (icon) icon.className = was;
    }
  }

  function setData(data) {
    w.data = data;
    Object.assign(w.booking.guest, { email: data.email, phone: data.phone });
  }

  // ── Sending ─────────────────────────────────────────────────────────────
  async function send(button) {
    capture();
    const { kind, channel } = w, to = w.to[channel], { subject, text } = draft();
    if (!to) return showError(channel === 'email' ? 'Enter the email address.' : 'Enter the phone number.');
    if (channel === 'email' && !$('#hms-to').checkValidity()) return showError('Check the email address.');
    if (channel === 'email' && !subject) return showError('Enter the subject.');
    if (!text.trim()) return showError('Write the message.');
    const res = await working(button, channel === 'email' ? 'Sending...' : 'Opening...', () =>
      API.hotelSendMessage(w.booking.id, { kind, channel, to, subject: channel === 'email' ? subject : null, text: text.trim() }));
    if (res.status !== 200) return showError(errorOf(res, 'Could not send the message. Try again.'));
    const { result, whatsapp, ...data } = res.body.data;
    setData(data);
    if (result.status === 'failed') {
      draw('write');
      return showError(`The email was not sent. ${result.error}`);
    }
    w.sent = { channel, to };
    if (channel === 'whatsapp') openWhatsapp(whatsapp, text.trim());
    draw('sent', 'htl-slide-next');
  }

  function openWhatsapp(number, text) {
    let link = `https://wa.me/${number}?text=${encodeURIComponent(text)}`;
    if (link.length > MAX_LINK) {
      w.sent.long = true;
      link = `https://wa.me/${number}`;
      Promise.resolve(copyToClipboard(text)).catch(() => toast('Could not copy the message. Copy it by hand.', 'error'));
    }
    w.sent.again = () => window.electronAPI.openExternal(link);
    w.sent.again();
  }

  // ── Settings ────────────────────────────────────────────────────────────
  async function loadSettings(button) {
    const res = await working(button, 'Loading...', () => API.hotelMessageSettings());
    if (res.status === 200) return res.body.data;
    toast(errorOf(res, 'Could not load the message settings'), 'error');
    return null;
  }

  async function saveSettings(button) {
    capture();
    const { check_in_time, check_out_time, rules, texts } = w.conf;
    const res = await working(button, 'Saving...', () => API.hotelSaveMessageSettings({ check_in_time, check_out_time, rules, texts }));
    if (res.status !== 200) {
      const kind = Object.keys(res.body?.errors || {})[0]?.split('.')[1];
      if (kind && w.conf.texts[kind] && kind !== w.tab) { w.tab = kind; draw('settings'); } // show the text that is wrong
      return showError(errorOf(res, 'Could not save. Try again.'));
    }
    if (w.booking) backToWrite(button); else close();
  }

  /** From the settings: the messages again, with the new texts. */
  async function backToWrite(button) {
    const res = await working(button, 'Loading...', () => API.hotelMessages(w.booking.id));
    if (res.status !== 200) return showError(errorOf(res, 'Could not load the messages. Try again.'));
    setData(res.body.data);
    w.drafts = {};
    draw('write', 'htl-slide-back');
  }

  /** Put a word where the cursor is, in the subject or the message. */
  function addWord(word) {
    const field = w.field?.isConnected ? w.field : $('#hms-text');
    field.setRangeText(`{${word}}`, field.selectionStart, field.selectionEnd, 'end');
    field.focus();
  }

  // ── Opening and closing ─────────────────────────────────────────────────
  /** kind: start with this message. offer: right after a booking is made. onClose gets the booking. */
  async function open(booking, { btn: from = null, kind = null, offer = false, onClose = null } = {}) {
    if (busy || !booking) return false;
    const res = await working(from, 'Loading...', () => API.hotelMessages(booking.id));
    if (res.status !== 200) {
      if (!offer) toast(errorOf(res, 'Could not load the messages'), 'error');
      return false;
    }
    w = { booking, drafts: {}, offer, onClose, data: null };
    setData(res.body.data);
    w.to = { email: w.data.email || '', whatsapp: w.data.phone || '' };
    w.channel = !w.to.email && w.to.whatsapp ? 'whatsapp' : 'email';
    w.kind = w.data.messages.some(m => m.kind === kind) ? kind : suggest();
    draw('write');
    _rstPoWinShow($('#hms-modal'));
    return true;
  }

  /** After a new booking: only when the guest can be reached. */
  const offerFor = booking => { if (booking.guest.email || booking.guest.phone) open(booking, { kind: 'confirmation', offer: true }); };

  async function settings(from) {
    if (busy) return;
    const conf = await loadSettings(from);
    if (!conf) return;
    w = { booking: null, conf, tab: 'house' };
    draw('settings');
    _rstPoWinShow($('#hms-modal'));
  }

  function close() {
    if (busy || !w) return;
    _rstPoWinHide($('#hms-modal'));
    const { onClose, booking } = w;
    w.onClose = null; // once, also when Esc is pressed twice
    onClose?.(booking);
  }

  // ── Wiring ──────────────────────────────────────────────────────────────
  $('#hms-close').addEventListener('click', close);
  $('#hms-modal').addEventListener('mousedown', e => { if (e.target.id === 'hms-modal' && w.step === 'sent') close(); }); // else a typed text would be lost
  $('#hms-footer').addEventListener('click', async e => {
    const b = e.target.closest('[data-hms-act]');
    if (!b || busy) return;
    const act = b.dataset.hmsAct;
    if (act === 'close') close();
    else if (act === 'send') send(b);
    else if (act === 'again') w.sent.again();
    else if (act === 'save') saveSettings(b);
    else if (act === 'back') draw('write', 'htl-slide-back');
    else if (act === 'first') {
      w.conf.texts[w.tab] = { ...w.conf.first[w.tab] };
      draw('settings');
    } else if (act === 'settings') {
      capture();
      const conf = await loadSettings(b);
      if (!conf) return;
      Object.assign(w, { conf, tab: w.kind });
      draw('settings', 'htl-slide-next');
    }
  });
  const form = $('#hms-form');
  form.addEventListener('click', e => {
    if (busy) return;
    const hit = key => e.target.closest(`[data-${key}]`)?.dataset[key];
    if (hit('word')) { addWord(hit('word')); return; }
    const change = { kind: hit('kind'), channel: hit('channel'), tab: hit('tab') };
    const key = Object.keys(change).find(k => change[k]);
    if (!key || w[key] === change[key]) return;
    capture();
    macGlideSize(win, () => { w[key] = change[key]; draw(w.step); });
    form.querySelector(`[data-${key}="${change[key]}"]`)?.focus({ preventScroll: true });
  });
  form.addEventListener('focusin', e => { if (e.target.matches('#hms-subject, #hms-text')) w.field = e.target; });
  form.addEventListener('input', () => showError(''));
  $('#htl-messages').addEventListener('click', e => settings(e.currentTarget));
  $('#rb-hotel-messages')?.addEventListener('click', e => settings(e.currentTarget));

  return { open, offer: offerFor, settings, lastText };
})();
