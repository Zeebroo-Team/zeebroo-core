'use strict';

// Hotel > Overview > guests window: write one email to the chosen guests, send it to each of them on
// its own (nobody sees the address of another guest), and show who got it. The window belongs to
// js/hotel-overview.js. Server side: MessageApiController::notice. Load before hotel-overview.js.
window.HotelGuestMail = (() => {
  const { errorOf, plural } = window.HotelTab;
  const WORDS = { name: 'Guest name', room: 'Room number' }; // the same as HotelMessageService::NOTICE_WORDS
  const NO_ANSWER = [0, 502, 503, 504]; // the internet or the server is away
  const STOP_AT = [401, 402, 403, 429];  // the next guest gets the same answer
  const box = $('#htv-mail'), footer = $('#htv-footer'), err = $('#htv-err');
  // { step: write | send, rows: [{ guest, to, state, error }], subject, text, field, sending, stop, onBack, onDone, onSaved }
  let m = null;

  const firstText = () => `Hello {name},\n\n\n\n${state._bizName || ''}`.trimEnd();
  const btn = (act, text, cls = 'po-btn-ghost') => `<button type="button" class="${cls}" data-mail="${act}">${text}</button>`;
  const rooms = g => g.rooms.length ? `${g.rooms.length === 1 ? 'Room' : 'Rooms'} ${g.rooms.map(r => r.name).join(', ')}` : g.reference;
  const count = s => m.rows.filter(r => r.state === s).length;
  const withEmail = () => m.rows.filter(r => r.to);

  function showError(text) {
    err.textContent = text || '';
    err.style.display = text ? '' : 'none';
    if (text) err.scrollIntoView({ block: 'nearest' });
  }

  // ── Write ───────────────────────────────────────────────────────────────
  function writeHtml() {
    return `<div class="htm-cols"><section><div class="hbk-head">To</div><div class="hbk-group">${m.rows.map(({ guest: g, to }) => `<label class="htm-to"><span><b title="${escAttr(g.name)}">${escHtml(g.name)}</b><small>${escHtml(rooms(g))}</small></span>
        <input type="email" class="po-field-input" data-to="${g.booking_id}" maxlength="191" autocomplete="off" placeholder="No email - add it here" value="${escAttr(to)}"></label>`).join('')}</div>
        <p class="htl-hint">Each guest gets a separate email. A new address is saved on the guest when the email is sent. Leave it empty to skip the guest.</p></section>
      <section class="htm-text"><label class="mac-field">Subject<input type="text" class="po-field-input" id="htm-subject" maxlength="200" value="${escAttr(m.subject)}"></label>
        <label class="mac-field">Message<textarea class="po-field-input" id="htm-text" rows="13" maxlength="5000">${escHtml(m.text)}</textarea></label>
        <div class="htl-chips hms-words">${Object.entries(WORDS).map(([k, name]) => `<button type="button" class="htl-chip" data-word="${k}" title="Add {${k}} where the cursor is">${name}</button>`).join('')}</div>
        <p class="htl-hint">{name} and {room} are filled in for each guest.</p></section></div>`;
  }

  function paintWriteFooter() {
    const n = withEmail().length, skipped = m.rows.length - n;
    footer.innerHTML = `<span class="hbk-info">${skipped ? `${plural(skipped, 'guest')} without email will be skipped` : ''}</span>${btn('back', 'Back')}${btn('send', n ? `Send to ${plural(n, 'guest')}` : 'Send', 'po-btn-primary')}`;
    footer.querySelector('[data-mail="send"]').disabled = !n;
  }

  // ── Sending and result ──────────────────────────────────────────────────
  const STATES = {
    waiting: ['fa-clock', 'Waiting'], sending: ['fa-spinner fa-spin', 'Sending...'], sent: ['fa-circle-check', 'Sent'],
    failed: ['fa-circle-exclamation', 'Not sent'], skipped: ['fa-circle-minus', 'Skipped, no email'],
  };
  const lineHtml = r => `<i class="fa ${STATES[r.state][0]}"></i><div class="htl-info"><b>${escHtml(r.guest.name)}</b><small>${escHtml([rooms(r.guest), r.to].filter(Boolean).join(' · '))}</small>${r.error ? `<small class="hms-bad">${escHtml(r.error)}</small>` : ''}</div><span>${STATES[r.state][1]}</span>`;

  function paintProgress() {
    const total = withEmail().length, sent = count('sent');
    $('#htm-count').textContent = m.sending ? `Sending ${Math.min(sent + count('failed') + 1, total)} of ${total}` : sent === total ? `The email was sent to ${plural(sent, 'guest')}` : `Sent to ${sent} of ${plural(total, 'guest')}`;
    $('#htm-bar').style.width = `${total ? (sent + count('failed')) / total * 100 : 0}%`;
  }

  function paintLine(r) {
    const el = box.querySelector(`[data-line="${r.guest.booking_id}"]`);
    if (!el) return;
    el.className = `htm-line is-${r.state}`;
    el.innerHTML = lineHtml(r);
    if (r.state === 'sending') el.scrollIntoView({ block: 'nearest' });
  }

  function paintSendFooter() {
    const left = count('waiting') + count('failed');
    footer.innerHTML = `<span class="hbk-info"></span>${m.sending ? btn('stop', 'Stop')
      : left ? `${btn('change', 'Change')}${btn('done', 'Close')}${btn('send', 'Send again', 'po-btn-primary')}` : btn('done', 'Done', 'po-btn-primary')}`;
  }

  function draw(step, slide = '') {
    m.step = step;
    $('#htv-title').textContent = step === 'write' ? `Email to ${plural(m.rows.length, 'guest')}` : 'Sending the Email';
    showError('');
    box.className = '';
    box.innerHTML = step === 'write' ? writeHtml() : `<div class="htm-send"><div class="htm-count" id="htm-count" role="status"></div><div class="htm-bar"><i id="htm-bar"></i></div>
      <div class="hbk-group">${m.rows.map(r => `<div class="htm-line is-${r.state}" data-line="${r.guest.booking_id}">${lineHtml(r)}</div>`).join('')}</div></div>`;
    void box.offsetWidth; // restart the slide
    box.className = slide;
    box.parentElement.scrollTop = 0;
    if (step === 'write') paintWriteFooter(); else { paintProgress(); paintSendFooter(); }
  }

  function checked() {
    if (!m.subject) return 'Enter the subject.';
    if (!m.text.trim()) return 'Write the message.';
    const wrong = [...`${m.subject} ${m.text}`.matchAll(/\{([a-z_]+)\}/gi)].find(([, word]) => !WORDS[word]);
    if (wrong) return `${wrong[0]} is not a word that can be filled in. Use {name} or {room}.`;
    const bad = [...box.querySelectorAll('[data-to]')].find(i => !i.checkValidity());
    if (bad) { bad.focus(); return `Check the email address of ${m.rows.find(r => r.guest.booking_id === Number(bad.dataset.to)).guest.name}.`; }
    return '';
  }

  /** One guest after the other, only those who did not get it yet. */
  async function send() {
    if (m.sending) return;
    if (m.step === 'write') {
      const problem = checked();
      if (problem) return showError(problem);
    }
    const mine = m;
    mine.rows.forEach(r => { if (r.state !== 'sent') Object.assign(r, { state: r.to ? 'waiting' : 'skipped', error: '' }); });
    Object.assign(mine, { sending: true, stop: false });
    draw('send', mine.step === 'write' ? 'htl-slide-next' : '');
    let halt = '';
    for (const r of mine.rows.filter(x => x.state === 'waiting')) {
      if (mine.stop) break;
      r.state = 'sending';
      if (m === mine) { paintLine(r); paintProgress(); }
      const res = await API.hotelNotice(r.guest.booking_id, { to: r.to, subject: mine.subject, text: mine.text.trim() }).catch(() => ({ status: 0 }));
      const result = res.body?.data?.result;
      const away = res.offline || NO_ANSWER.includes(res.status);
      if (res.status === 200 && result?.status === 'sent') {
        r.state = 'sent';
        mine.onSaved(r.guest.booking_id, r.to);
      } else {
        r.state = 'failed';
        r.error = away ? 'No answer from the server, so it is not sure if this email was sent.' : result?.error || errorOf(res, 'The email could not be sent.');
      }
      if (m === mine) { paintLine(r); paintProgress(); }
      if (away) halt = 'The internet or the server is not available. Try again when it is back.';
      else if (res.status === 429) halt = 'Too many emails in a short time. Wait a minute, then click Send again.';
      else if (STOP_AT.includes(res.status)) halt = r.error;
      if (halt) break;
    }
    mine.sending = false;
    if (m !== mine) return;
    $('#htv-title').textContent = count('sent') === withEmail().length ? 'Email Sent' : 'Email Not Sent to Everybody';
    paintProgress();
    paintSendFooter();
    showError(halt);
  }

  // ── Events ──────────────────────────────────────────────────────────────
  footer.addEventListener('click', e => {
    const act = e.target.closest('[data-mail]')?.dataset.mail;
    if (!act || !m) return;
    if (act === 'send') send();
    else if (act === 'stop') { m.stop = true; e.target.closest('button').disabled = true; $('#htm-count').textContent = 'Stopping after this email...'; }
    else if (act === 'change') { m.rows = m.rows.filter(r => r.state !== 'sent'); draw('write', 'htl-slide-back'); }
    else if (act === 'back') m.onBack({ subject: m.subject, text: m.text });
    else if (act === 'done') m.onDone();
  });
  box.addEventListener('input', e => {
    showError('');
    if (e.target.dataset.to) { m.rows.find(r => r.guest.booking_id === Number(e.target.dataset.to)).to = e.target.value.trim(); paintWriteFooter(); }
    else if (e.target.id === 'htm-subject') m.subject = e.target.value.trim();
    else if (e.target.id === 'htm-text') m.text = e.target.value;
  });
  box.addEventListener('focusin', e => { if (e.target.matches('#htm-subject, #htm-text')) m.field = e.target; });
  box.addEventListener('click', e => {
    const word = e.target.closest('[data-word]')?.dataset.word;
    if (!word) return;
    const field = m.field?.isConnected ? m.field : $('#htm-text');
    field.setRangeText(`{${word}}`, field.selectionStart, field.selectionEnd, 'end');
    field.dispatchEvent(new Event('input', { bubbles: true }));
    field.focus();
  });

  /** draft: what was written before going back to the guests. */
  function start(guests, draft, { onBack, onDone, onSaved }) {
    m = { rows: guests.map(guest => ({ guest, to: guest.email || '', state: 'waiting', error: '' })), subject: draft?.subject || '', text: draft?.text ?? firstText(), sending: false, onBack, onDone, onSaved };
    draw('write', 'htl-slide-next');
    const at = 'Hello {name},\n\n'.length;
    if (m.text === firstText()) $('#htm-text').setSelectionRange(at, at); // where the message goes
  }
  /** The window closes. What is being sent now is finished, the rest is not sent. */
  function end() { if (m) m.stop = true; m = null; }

  return { start, end, sending: () => !!m?.sending, unsaved: () => m?.step === 'write' && (!!m.subject || m.text !== firstText()) };
})();
