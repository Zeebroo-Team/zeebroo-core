/**
 * In-app calendar and time popup for the date and time fields of the hotel windows.
 *
 * The field stays a normal <input type="date|time">: typing, min/max, .value and the
 * input/change events work as before. Only the browser's own popup is replaced.
 * Phones, Safari and Firefox keep their own picker (it cannot be replaced there).
 * Styles: css/date-time-popup.css
 */
(() => {
  if (!/Chrome\//.test(navigator.userAgent) || /Android/.test(navigator.userAgent)) return;
  document.documentElement.classList.add('has-dtp'); // hides the browser's own button

  const FIELDS = ['hbk', 'hfd', 'hto', 'hms', 'htl', 'hwp', 'hpc'].flatMap(id => ['date', 'time'].map(t => `#${id}-modal input[type="${t}"]`)).join(',');
  const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
  const DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
  const ICON_WIDTH = 34;
  const H12 = new Intl.DateTimeFormat(undefined, { hour: 'numeric' }).resolvedOptions().hour12;

  let pop = null;    // the open popup
  let input = null;  // the field it belongs to
  let view = 'days'; // days | months | years
  let cursor = null; // the day the arrow keys are on; its month is the one shown
  let half = 0;      // 0 = AM, 1 = PM

  const pad = n => String(n).padStart(2, '0');
  const iso = d => `${String(d.getFullYear()).padStart(4, '0')}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
  const parse = s => { const [y, m, d] = s.split('-').map(Number); return new Date(y, m - 1, d); };
  /** Same day in another month, or the last day when that month is shorter. */
  const addMonths = (d, n) => {
    const first = new Date(d.getFullYear(), d.getMonth() + n, 1);
    return new Date(first.getFullYear(), first.getMonth(), Math.min(d.getDate(), new Date(first.getFullYear(), first.getMonth() + 1, 0).getDate()));
  };
  /** Compares only as much as both sides have, so it works for days, months and years. */
  const allowed = s => (!input.min || s >= input.min.slice(0, s.length)) && (!input.max || s <= input.max.slice(0, s.length));
  const clamp = d => { const s = iso(d); return input.min && s < input.min ? parse(input.min) : input.max && s > input.max ? parse(input.max) : d; };
  const required = () => input.id === 'hfd-date' || /\*\s*$/.test(input.closest('label')?.textContent.trim() ?? '');

  const cell = (act, value, text, { on, now, dim, off, cursor: cur, label } = {}) =>
    `<button type="button" tabindex="-1" class="dtp-cell${on ? ' is-on' : ''}${now ? ' is-now' : ''}${dim ? ' is-dim' : ''}${cur ? ' is-cursor' : ''}" data-${act}="${value}" aria-pressed="${!!on}"${label ? ` aria-label="${label}"` : ''}${off ? ' disabled' : ''}>${text}</button>`;
  const link = (act, text, off = false) => `<button type="button" tabindex="-1" class="dtp-link" data-do="${act}"${off ? ' disabled' : ''}>${text}</button>`;

  function dateHtml() {
    const y = cursor.getFullYear(), m = cursor.getMonth(), today = iso(new Date()), value = input.value;
    const from = y - (y % 12);
    let grid;
    if (view === 'days') {
      const start = new Date(y, m, 1 - new Date(y, m, 1).getDay());
      grid = `<div class="dtp-grid is-days">${DAYS.map(d => `<span class="dtp-dow" aria-hidden="true">${d.slice(0, 2)}</span>`).join('')}${Array.from({ length: 42 }, (_, i) => {
        const d = new Date(start.getFullYear(), start.getMonth(), start.getDate() + i), s = iso(d);
        return cell('day', s, d.getDate(), { on: s === value, now: s === today, dim: d.getMonth() !== m, off: !allowed(s), cursor: s === iso(cursor),
          label: `${DAYS[d.getDay()]} ${d.getDate()} ${MONTHS[d.getMonth()]} ${d.getFullYear()}` });
      }).join('')}</div>`;
    } else if (view === 'months') {
      grid = `<div class="dtp-grid is-big">${MONTHS.map((name, i) => { const s = `${y}-${pad(i + 1)}`; return cell('month', i, name.slice(0, 3), { on: value.startsWith(s), now: today.startsWith(s), off: !allowed(s), label: `${name} ${y}` }); }).join('')}</div>`;
    } else {
      grid = `<div class="dtp-grid is-big">${Array.from({ length: 12 }, (_, i) => { const s = String(from + i); return cell('year', s, s, { on: value.startsWith(s), now: today.startsWith(s), off: !allowed(s) }); }).join('')}</div>`;
    }
    const title = view === 'days' ? `${MONTHS[m]} ${y}` : view === 'months' ? y : `${from} - ${from + 11}`;
    return `<div class="dtp-head">
        <button type="button" tabindex="-1" class="dtp-title" data-do="zoom"${view === 'years' ? ' disabled' : ' title="Choose month and year"'}>${title}${view === 'years' ? '' : '<i class="fa fa-chevron-down"></i>'}</button>
        <button type="button" tabindex="-1" class="dtp-nav" data-do="prev" aria-label="Previous"><i class="fa fa-chevron-left"></i></button>
        <button type="button" tabindex="-1" class="dtp-nav" data-do="next" aria-label="Next"><i class="fa fa-chevron-right"></i></button>
      </div>${grid}
      <div class="dtp-foot">${required() ? '<span></span>' : link('clear', 'Clear', !value)}${link('today', 'Today', !allowed(today))}</div>`;
  }

  function timeHtml() {
    const [h, min] = input.value ? input.value.split(':').map(Number) : [null, null];
    if (h !== null) half = h >= 12 ? 1 : 0;
    const hours = H12 ? Array.from({ length: 12 }, (_, i) => i + half * 12) : Array.from({ length: 24 }, (_, i) => i);
    return `<div class="dtp-head"><span class="dtp-label">Hour</span>${H12 ? `<div class="dtp-seg">${['AM', 'PM'].map((t, i) => `<button type="button" tabindex="-1" class="${half === i ? 'is-on' : ''}" data-half="${i}" aria-pressed="${half === i}">${t}</button>`).join('')}</div>` : ''}</div>
      <div class="dtp-grid is-time">${hours.map(x => cell('hour', x, H12 ? x % 12 || 12 : pad(x), { on: x === h })).join('')}</div>
      <div class="dtp-head"><span class="dtp-label">Minutes</span></div>
      <div class="dtp-grid is-time">${Array.from({ length: 12 }, (_, i) => cell('minute', i * 5, pad(i * 5), { on: i * 5 === min, off: h === null })).join('')}</div>
      <div class="dtp-foot">${required() ? '<span></span>' : link('clear', 'Clear', !input.value)}${link('now', 'Now')}${link('done', 'Done')}</div>`;
  }

  function draw() {
    pop.innerHTML = input.type === 'date' ? dateHtml() : timeHtml();
    const r = input.getBoundingClientRect(), gap = 6;
    const below = innerHeight - r.bottom - gap;
    const up = below < pop.offsetHeight + 8 && r.top > below;
    pop.classList.toggle('is-up', up);
    pop.style.top = `${Math.max(8, Math.min(innerHeight - pop.offsetHeight - 8, up ? r.top - gap - pop.offsetHeight : r.bottom + gap))}px`;
    pop.style.left = `${Math.max(8, Math.min(innerWidth - pop.offsetWidth - 8, r.left))}px`;
  }

  /** Show what was typed in the field. A year that is still being typed is left alone. */
  function readField() {
    if (input.type === 'date' && input.value >= '1000') { cursor = parse(input.value); view = 'days'; }
  }

  function open(el) {
    close();
    input = el;
    view = 'days';
    half = 0;
    cursor = clamp(new Date());
    readField();
    pop = document.createElement('div');
    pop.className = `dtp-pop ${el.type === 'date' ? 'is-date' : 'is-clock'}`;
    pop.setAttribute('role', 'dialog');
    pop.setAttribute('aria-label', el.type === 'date' ? 'Choose a date' : 'Choose a time');
    pop.addEventListener('mousedown', e => e.preventDefault()); // the field keeps the focus
    pop.addEventListener('click', onPick);
    document.body.append(pop);
    el.focus();
    draw();
  }

  function close() {
    pop?.remove();
    pop = input = null;
  }

  /** Change the field the way the browser's own popup does. */
  function setValue(value, keepOpen = false) {
    const el = input;
    if (!keepOpen) close();
    if (el.value === value) return;
    el.value = value;
    el.dispatchEvent(new Event('input', { bubbles: true }));
    el.dispatchEvent(new Event('change', { bubbles: true }));
    if (pop && !el.isConnected) close(); // the window was drawn again
  }

  function move(n) {
    cursor = addMonths(cursor, n * { days: 1, months: 12, years: 144 }[view]);
  }

  function onPick(e) {
    const b = e.target.closest('button');
    if (!b) return;
    const { day, month, year, hour, minute, half: part, do: act } = b.dataset;
    const [h, m] = input.value ? input.value.split(':').map(Number) : [null, 0];
    if (day) return setValue(day);
    if (act === 'clear') return setValue('');
    if (act === 'today') return setValue(iso(new Date()));
    if (act === 'now') { const d = new Date(); return setValue(`${pad(d.getHours())}:${pad(d.getMinutes())}`); }
    if (act === 'done') return close();
    if (act === 'zoom') view = view === 'days' ? 'months' : 'years';
    else if (act === 'prev') move(-1);
    else if (act === 'next') move(1);
    else if (month) { cursor = addMonths(cursor, Number(month) - cursor.getMonth()); view = 'days'; }
    else if (year) { cursor = addMonths(cursor, (Number(year) - cursor.getFullYear()) * 12); view = 'months'; }
    else if (hour) setValue(`${pad(hour)}:${pad(m)}`, true);
    else if (minute) setValue(`${pad(h)}:${pad(minute)}`, true);
    else if (part) { half = Number(part); if (h !== null) setValue(`${pad(h % 12 + half * 12)}:${pad(m)}`, true); }
    if (pop) draw();
  }

  document.addEventListener('click', e => {
    if (!e.target.matches?.(FIELDS) || e.target.disabled || e.target.readOnly) return;
    const el = e.target, r = el.getBoundingClientRect();
    // A click on the label also sends a click here, but without a position on the field
    const onIcon = e.clientX >= r.right - ICON_WIDTH && e.clientX <= r.right && e.clientY >= r.top && e.clientY <= r.bottom;
    if (!onIcon && e.pointerType !== 'touch') return;
    e.preventDefault();
    if (el === input) close(); else open(el);
  });

  document.addEventListener('pointerdown', e => {
    if (pop && !pop.contains(e.target) && e.target !== input) close();
  }, true);

  // On window, so Esc closes only the popup and not the window behind it
  window.addEventListener('keydown', e => {
    const stop = () => { e.preventDefault(); e.stopImmediatePropagation(); };
    if (!pop) {
      const opens = e.key === 'F4' && !e.altKey || e.key === ' ' || (e.altKey && ['ArrowDown', 'ArrowUp'].includes(e.key));
      if (opens && e.target.matches?.(FIELDS) && !e.target.disabled && !e.target.readOnly) { stop(); open(e.target); }
      return;
    }
    if (e.key === 'Tab') return close();
    if (['Escape', 'F4', ' '].includes(e.key)) { stop(); return close(); }
    if (input.type === 'time') { if (e.key === 'Enter') { stop(); close(); } return; }
    if (e.key === 'Enter') { stop(); if (view === 'days' && allowed(iso(cursor))) setValue(iso(cursor)); return; }
    const step = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 }[e.key];
    if (step) cursor = clamp(new Date(cursor.getFullYear(), cursor.getMonth(), cursor.getDate() + step));
    else if (e.key === 'PageUp') cursor = clamp(addMonths(cursor, -1));
    else if (e.key === 'PageDown') cursor = clamp(addMonths(cursor, 1));
    else return; // digits are typed in the field
    stop();
    view = 'days';
    draw();
  }, true);

  document.addEventListener('input', e => { if (pop && e.target === input) { readField(); draw(); } });
  document.addEventListener('scroll', e => { if (pop && !pop.contains(e.target)) close(); }, true);
  window.addEventListener('resize', close);
})();
