{{-- The page behind the QR code in a hotel room (GuestPageController). One file without libraries: guests open it on slow Wi-Fi. --}}
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="format-detection" content="telephone=no">
<title>{{ $info ? $info['hotel'].' - Room '.$info['room'] : 'Page not available' }}</title>
<style>
:root{--bg:#f2f2f7;--card:#fff;--text:#1c1c1e;--muted:#6c6c72;--line:#e3e3e8;--accent:#0067d6;--ok:#1f7a38;--warn:#a15c00;--bad:#c4271c;color-scheme:light dark}
@media (prefers-color-scheme:dark){:root{--bg:#000;--card:#1c1c1e;--text:#f5f5f7;--muted:#a1a1a8;--line:#38383c;--accent:#4aa3ff;--ok:#4cd06f;--warn:#ffb340;--bad:#ff6b60}}
*{box-sizing:border-box;margin:0}
[hidden]{display:none!important}
body{background:var(--bg);color:var(--text);font:16px/1.45 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif;-webkit-text-size-adjust:100%}
main{max-width:520px;margin:0 auto;padding:28px 16px calc(40px + env(safe-area-inset-bottom))}
header{text-align:center;margin-bottom:22px}
header img{display:block;max-width:150px;max-height:72px;margin:0 auto 12px;object-fit:contain}
header p{color:var(--muted)}h1{font-size:28px;line-height:1.2;letter-spacing:-.02em}
h2{font-size:17px;margin:26px 4px 8px}
.card{background:var(--card);border-radius:14px;overflow:hidden}
.pad{padding:18px 16px}
.row{display:flex;align-items:center;justify-content:space-between;gap:14px;padding:12px 16px;min-height:52px}
.row+.row{border-top:1px solid var(--line)}
.row>div:first-child{min-width:0}.row b{font-weight:600;overflow-wrap:anywhere}.row small{display:block;color:var(--muted);font-size:14px;overflow-wrap:anywhere}
.row .k{color:var(--muted);flex-shrink:0}.row .v{text-align:right;overflow-wrap:anywhere;min-width:0}
.text{white-space:pre-line;overflow-wrap:anywhere}
button,.btn{font:inherit;font-weight:600;border:0;border-radius:12px;min-height:48px;padding:12px 18px;cursor:pointer;text-decoration:none;text-align:center}
.main{display:block;width:100%;background:var(--accent);color:#fff;margin-top:12px}
@media (prefers-color-scheme:dark){.main{color:#001c38}}
button:disabled{opacity:.5;cursor:default}
:focus-visible{outline:3px solid var(--accent);outline-offset:2px}
.tabs{display:grid;grid-auto-flow:column;grid-auto-columns:1fr;gap:8px;margin-top:18px}
.tabs button{background:var(--card);color:var(--text);font-size:15px;padding:12px 6px;line-height:1.25}
.tabs button[aria-pressed=true]{background:var(--accent);color:#fff}
@media (prefers-color-scheme:dark){.tabs button[aria-pressed=true]{color:#001c38}}
.panel{margin-top:14px}
.step{display:flex;align-items:center;gap:4px;flex-shrink:0}
.step button{width:44px;height:44px;min-height:0;padding:0;border-radius:50%;background:var(--bg);color:var(--accent);font-size:22px;line-height:1}
.step output{min-width:26px;text-align:center;font-weight:600}
textarea,input{width:100%;font:inherit;color:inherit;background:var(--card);border:1px solid var(--line);border-radius:12px;padding:12px 14px}
textarea{margin-top:12px;min-height:84px;resize:vertical}
#code{margin-top:14px;text-align:center;font-size:30px;letter-spacing:.4em;padding-left:calc(14px + .4em);background:var(--bg)}
.msg{margin-top:12px;padding:12px 14px;border-radius:12px;background:var(--card);font-weight:500}
.msg.bad{color:var(--bad)}.msg.ok{color:var(--ok)}
.hint{color:var(--muted);font-size:14px;margin:10px 4px 0}
.st{flex-shrink:0;font-size:14px;font-weight:600;color:var(--muted)}.st.ok{color:var(--ok)}.st.warn{color:var(--warn)}.st.bad{color:var(--bad)}
.copy{min-height:44px;padding:8px 14px;background:var(--bg);color:var(--accent)}
.call{display:block;margin-top:22px;background:var(--card);color:var(--accent)}
</style>
</head>
<body>
<main>
@if (! $info)
  <header><h1>Page not available</h1><p style="margin-top:8px">Please call or visit reception.</p></header>
@else
  <header>
    @if ($info['logo'])<img src="{{ $info['logo'] }}" alt="">@endif
    <p>{{ $info['hotel'] }}</p>
    <h1>Room {{ $info['room'] }}</h1>
    <p id="leaves" hidden></p>
  </header>

  <form class="card pad" id="lock" hidden>
    <label for="code"><b>Enter your 4-digit code</b><br><span style="color:var(--muted)">Reception gave it to you at check-in. With it you can send requests and see the Wi-Fi password.</span></label>
    <input id="code" inputmode="numeric" pattern="[0-9]*" maxlength="4" autocomplete="off" required>
    <button class="main" id="enter">Continue</button>
  </form>
  <div id="msg" class="msg" role="status" hidden></div>

  <div id="open" hidden>
    <div class="card" id="wifi" hidden></div>
    <div class="tabs" id="tabs" role="group" aria-label="What do you need?">
      <button type="button" data-tab="ask">Ask for something</button>
      <button type="button" data-tab="problem">Report a problem</button>
    </div>
    <form class="panel" id="ask" hidden>
      <div class="card" id="items"></div>
      <textarea id="note" maxlength="300" aria-label="Note" placeholder="Something else, or a note. For example: wake-up call at 6 AM"></textarea>
      <button class="main">Send to reception</button>
      <p class="hint" id="cost" hidden></p>
    </form>
    <form class="panel" id="problem" hidden>
      <textarea id="wrong" maxlength="300" aria-label="What is wrong?" placeholder="What is wrong? For example: the air conditioner does not work" style="margin-top:0"></textarea>
      <button class="main">Report the problem</button>
    </form>
    <section id="mine" hidden><h2>Your requests</h2><div class="card" id="list"></div></section>
  </div>

  @if ($info['breakfast'] || $info['check_in'] || $info['check_out'] || $info['about'] || $info['rules'])
  <h2>Hotel information</h2>
  <div class="card">
    @foreach (['Breakfast' => $info['breakfast'], 'Check-in from' => $info['check_in'], 'Check-out until' => $info['check_out']] as $label => $value)
      @if ($value)<div class="row"><span class="k">{{ $label }}</span><span class="v">{{ $value }}</span></div>@endif
    @endforeach
    @foreach (['Good to know' => $info['about'], 'Hotel rules' => $info['rules']] as $label => $value)
      @if ($value)<div class="row"><div><b>{{ $label }}</b><div class="text">{{ $value }}</div></div></div>@endif
    @endforeach
  </div>
  @endif
  @if ($info['phone'])<a class="btn call" href="tel:{{ preg_replace('/[^0-9+*#]/', '', $info['phone']) }}">Call reception: {{ $info['phone'] }}</a>@endif
@endif
</main>
@if ($info)
<noscript><p class="msg" style="text-align:center">Turn on JavaScript to send a request, or call reception.</p></noscript>
<script>
(() => {
  'use strict';
  const BASE = @json($base);
  const $ = id => document.getElementById(id);
  const LIVE_MS = 20000;
  const STATUS = {
    sent: ['warn', 'Sent'], accepted: ['ok', 'Accepted'], given: ['ok', 'With you'], done: ['ok', 'Done'], fixed: ['ok', 'Fixed'], declined: ['bad', 'Not possible'],
  };
  const qty = {};
  let data = null, tab = null, busy = false, shown = '', seq = 0;

  /** Build an element. Text is always set as text, never as HTML. */
  function el(tag, attrs = {}, ...kids) {
    const n = document.createElement(tag);
    Object.entries(attrs).forEach(([k, v]) => { if (v !== false && v != null) n.setAttribute(k, v === true ? '' : v); });
    n.append(...kids.filter(k => k != null && k !== ''));
    return n;
  }

  async function call(path, body) {
    try {
      const res = await fetch(BASE + path, {
        method: body ? 'POST' : 'GET', credentials: 'same-origin', cache: 'no-store',
        headers: { Accept: 'application/json', ...(body ? { 'Content-Type': 'application/json' } : {}) }, body: body ? JSON.stringify(body) : undefined,
      });
      return { status: res.status, body: await res.json().catch(() => ({})) };
    } catch { return { status: 0, body: {} }; }
  }

  const errorOf = res => res.status === 0 ? 'No connection. Check the internet and try again.'
    : res.status === 429 ? 'Too many tries. Wait a minute and try again.'
    : res.status === 422 ? Object.values(res.body.errors || {}).flat()[0] || 'Check what you entered.'
    : 'This did not work. Please call reception.';

  function say(text, tone = '') {
    $('msg').hidden = !text;
    $('msg').className = `msg ${tone}`;
    $('msg').textContent = text;
    if (text) $('msg').scrollIntoView({ block: 'nearest' });
  }

  function show(next) {
    const first = data === null;
    data = next;
    $('lock').hidden = !!data;
    $('open').hidden = !data;
    $('leaves').hidden = !data;
    if (!data) { shown = ''; return; }
    const key = JSON.stringify(data);
    if (key === shown) return;
    shown = key;
    $('leaves').textContent = `Your stay is until ${data.leaves}`;
    paintWifi();
    $('tabs').hidden = !(data.can.requests && data.can.problems);
    if (first || !tab || !data.can[tab === 'ask' ? 'requests' : 'problems']) tab = data.can.requests ? 'ask' : data.can.problems ? 'problem' : null;
    paintTab();
    paintItems();
    paintMine();
  }

  function paintTab() {
    $('ask').hidden = tab !== 'ask';
    $('problem').hidden = tab !== 'problem';
    document.querySelectorAll('[data-tab]').forEach(b => b.setAttribute('aria-pressed', b.dataset.tab === tab));
  }

  function paintWifi() {
    const { wifi } = data;
    $('wifi').hidden = !wifi;
    if (!wifi) return;
    const rows = [];
    if (wifi.name) rows.push(el('div', { class: 'row' }, el('span', { class: 'k' }, 'Wi-Fi'), el('b', { class: 'v' }, wifi.name)));
    if (wifi.password) {
      const row = el('div', { class: 'row' }, el('div', {}, el('small', {}, 'Password'), el('b', {}, wifi.password)));
      if (navigator.clipboard) { // only on a secure page
        const copy = el('button', { type: 'button', class: 'copy' }, 'Copy');
        copy.addEventListener('click', () => navigator.clipboard.writeText(wifi.password).then(() => { copy.textContent = 'Copied'; setTimeout(() => { copy.textContent = 'Copy'; }, 2000); }, () => {}));
        row.append(copy);
      }
      rows.push(row);
    }
    $('wifi').replaceChildren(...rows);
  }

  function paintItems() {
    Object.keys(qty).forEach(id => { if (!data.items.some(i => String(i.id) === id)) delete qty[id]; });
    $('items').hidden = !data.items.length;
    $('items').replaceChildren(...data.items.map(i => {
      const text = i.kind === 'paid' ? (i.price ? `${i.price} - goes on your bill` : 'Free') : i.kind === 'lend' ? `Free - please give it back${i.price ? `. If lost: ${i.price}` : ''}` : 'Free';
      const out = el('output', { 'aria-label': `${i.name}: how many` }, String(qty[i.id] || 0));
      const less = el('button', { type: 'button', 'aria-label': `Less ${i.name}`, disabled: !qty[i.id] }, '-');
      const more = el('button', { type: 'button', 'aria-label': `More ${i.name}` }, '+');
      const add = by => {
        qty[i.id] = Math.min(20, Math.max(0, (qty[i.id] || 0) + by));
        out.textContent = qty[i.id];
        less.disabled = !qty[i.id];
        more.disabled = qty[i.id] >= 20;
        say('');
      };
      less.addEventListener('click', () => add(-1));
      more.addEventListener('click', () => add(1));
      return el('div', { class: 'row' }, el('div', {}, el('b', {}, i.name), el('small', {}, text)), el('div', { class: 'step' }, less, out, more));
    }));
    $('cost').hidden = !(data.extra_tax && data.items.some(i => i.kind === 'paid' && i.price));
    $('cost').textContent = 'Service charge and tax may be added to prices.';
  }

  function paintMine() {
    const time = iso => iso ? new Date(iso).toLocaleString([], { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' }) : '';
    const rows = [
      ...data.requests.map(r => ({ ...r, title: r.name, small: [r.note, r.price && `${r.price} on your bill`, r.status === 'declined' && 'Please call reception'] })),
      ...data.problems.map(p => ({ ...p, title: 'Problem', small: [p.note] })),
    ].sort((a, b) => String(b.at).localeCompare(String(a.at)));
    $('mine').hidden = !rows.length;
    $('list').replaceChildren(...rows.map(r => el('div', { class: 'row' },
      el('div', {}, el('b', {}, r.title), ...r.small.filter(Boolean).map(t => el('small', {}, t)), el('small', {}, time(r.at))),
      el('span', { class: `st ${STATUS[r.status][0]}` }, STATUS[r.status][1]))));
  }

  /** quiet: the automatic refresh. */
  async function load(quiet = false) {
    const mine = ++seq;
    const res = await call('/state');
    if (mine !== seq || busy) return;
    if (res.status === 200) {
      const wasIn = !!data;
      show(res.body.data);
      if (wasIn && !data) say('Your code has changed or your stay has ended. Ask reception for the new code.');
    } else if (res.status === 404) location.reload(); // the page was turned off
    else if (!quiet) { show(null); say(errorOf(res), 'bad'); }
  }

  async function send(form, path, body, done) {
    if (busy) return;
    busy = true;
    seq++; // an answer that is still on its way is old now
    const btn = form.querySelector('.main'), was = btn.textContent;
    btn.disabled = true;
    btn.textContent = 'Please wait...';
    say('');
    const res = await call(path, body);
    busy = false;
    btn.disabled = false;
    btn.textContent = was;
    if (res.status === 200) { done(); show(res.body.data); return; }
    if (res.status === 403) { show(null); say('Your code has changed or your stay has ended. Ask reception for the new code.', 'bad'); return; }
    say(errorOf(res), 'bad');
  }

  $('code').addEventListener('input', e => { e.target.value = e.target.value.replace(/\D/g, ''); say(''); });
  $('lock').addEventListener('submit', e => {
    e.preventDefault();
    if ($('code').value.length !== 4) return say('Enter the 4 numbers of your code.', 'bad');
    send(e.target, '/code', { code: $('code').value }, () => { $('code').value = ''; });
  });
  $('tabs').addEventListener('click', e => { const b = e.target.closest('[data-tab]'); if (b) { tab = b.dataset.tab; say(''); paintTab(); } });
  $('ask').addEventListener('submit', e => {
    e.preventDefault();
    const items = Object.entries(qty).filter(([, n]) => n > 0).map(([id, n]) => ({ id: Number(id), quantity: n })), note = $('note').value.trim();
    if (!items.length && !note) return say(data.items.length ? 'Tap + next to what you need, or write it down.' : 'Write what you need.', 'bad');
    send(e.target, '/requests', { items, note: note || null }, () => {
      Object.keys(qty).forEach(id => delete qty[id]);
      $('note').value = '';
      shown = '';
      say('Sent. Reception will answer soon - you can see it below.', 'ok');
    });
  });
  $('problem').addEventListener('submit', e => {
    e.preventDefault();
    const note = $('wrong').value.trim();
    if (!note) return say('Write what is wrong.', 'bad');
    send(e.target, '/problems', { note }, () => { $('wrong').value = ''; say('Thank you. The hotel team has your report.', 'ok'); });
  });

  setInterval(() => { if (data && !busy && !document.hidden) load(true); }, LIVE_MS);
  document.addEventListener('visibilitychange', () => { if (data && !busy && !document.hidden) load(true); });
  load();
})();
</script>
@endif
</body>
</html>
