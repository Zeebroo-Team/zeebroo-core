{{-- The page behind the QR code in a hotel room (GuestPageController). One file without libraries: guests open it on slow Wi-Fi.
     The Guest Page Designer in the desktop app shows the same file: $preview is before or after (the code), with
     examples in $sample. Scripts do not run there, so this file writes the examples itself. --}}
@php
  $preview ??= null;
  $look = $info['look'] ?? null;
  $after = $preview === 'after';
  $hasInfo = $info && ($info['breakfast'] || $info['check_in'] || $info['check_out'] || $info['about'] || $info['rules']);
  // tab: [what the hotel turned on, text]. Hotel info has no switch: everybody sees it, also before the code
  $tabs = ['ask' => ['requests', 'Ask for something'], 'food' => ['food', 'Order food'], 'tour' => ['tours', 'Book a tour or taxi'],
    'bill' => ['bill', 'My bill'], 'problem' => ['problems', 'Report a problem'], 'info' => [null, 'Hotel info']];
  if (! $hasInfo) { unset($tabs['info']); }
  $on = $after ? array_keys(array_filter($tabs, fn ($t) => ! $t[0] || ! empty($sample['can'][$t[0]]))) : [];
  $open = in_array($sample['tab'] ?? null, $on, true) ? $sample['tab'] : ($on[0] ?? null); // the tab on screen in the preview
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="format-detection" content="telephone=no">
<title>{{ $info ? $info['hotel'].' - Room '.$info['room'] : 'Page not available' }}</title>
@if ($look)
<meta name="theme-color" content="{{ $look['vars']['card'] }}">
{{-- On a phone the page does not wait for the font --}}
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?{{ $look['font']['q'] }}&display=swap"@if (! $preview) media="print" onload="this.media='all'"@endif>
@endif
<style>
:root{--bg:#f2f2f7;--card:#fff;--text:#1c1c1e;--muted:#6c6c72;--line:#e3e3e8;--accent:#0067d6;--ok:#1f7a38;--warn:#a15c00;--bad:#c4271c;--on:#fff;--soft:#f2f2f7;--s:1;color-scheme:light dark}
@media (prefers-color-scheme:dark){:root{--bg:#000;--card:#1c1c1e;--text:#f5f5f7;--muted:#a1a1a8;--line:#38383c;--accent:#4aa3ff;--ok:#4cd06f;--warn:#ffb340;--bad:#ff6b60;--on:#001c38;--soft:#000}}
*{box-sizing:border-box;margin:0}
[hidden]{display:none!important}
body{background:var(--bg);color:var(--text);font:calc(16px*var(--s))/1.45 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif;-webkit-text-size-adjust:100%}
main{max-width:520px;margin:0 auto;padding:28px 16px calc(40px + env(safe-area-inset-bottom))}
header{text-align:center;margin-bottom:22px}
header img{display:block;max-width:150px;max-height:72px;margin:0 auto 12px;object-fit:contain}
header p{color:var(--muted)}h1{font-size:calc(28px*var(--s));line-height:1.2;letter-spacing:-.02em}
h2{font-size:calc(17px*var(--s));margin:26px 4px 8px}
.card{background:var(--card);border-radius:14px;overflow:hidden}
.pad{padding:18px 16px}
.row{display:flex;align-items:center;justify-content:space-between;gap:14px;padding:12px 16px;min-height:52px}
.row+.row{border-top:1px solid var(--line)}
.row>div:first-child{min-width:0}.row b{font-weight:600;overflow-wrap:anywhere}.row small{display:block;color:var(--muted);font-size:calc(14px*var(--s));overflow-wrap:anywhere}
.row .k{color:var(--muted);flex-shrink:0}.row .v{text-align:right;overflow-wrap:anywhere;min-width:0}
.text{white-space:pre-line;overflow-wrap:anywhere}
button,.btn{font:inherit;font-weight:600;border:0;border-radius:12px;min-height:48px;padding:12px 18px;cursor:pointer;text-decoration:none;text-align:center}
.main{display:block;width:100%;background:var(--accent);color:var(--on);margin-top:12px}
button:disabled{opacity:.5;cursor:default}
:focus-visible{outline:3px solid var(--accent);outline-offset:2px}
.tabs{display:flex;flex-wrap:wrap;gap:8px;margin-top:18px}
.tabs button{flex:1 1 29%;min-width:0;background:var(--card);color:var(--text);font-size:calc(15px*var(--s));padding:12px 6px;line-height:1.25}
.tabs button[aria-pressed=true]{background:var(--accent);color:var(--on)}
.tabs[data-n="4"] button{flex-basis:40%}
.panel{margin-top:14px}
.step{display:flex;align-items:center;gap:4px;flex-shrink:0}
.step button{width:44px;height:44px;min-height:0;padding:0;border-radius:50%;background:var(--soft);color:var(--accent);font-size:calc(22px*var(--s));line-height:1}
.step output{min-width:26px;text-align:center;font-weight:600}
textarea,input{width:100%;font:inherit;color:inherit;background:var(--card);border:1px solid var(--line);border-radius:12px;padding:12px 14px}
textarea{margin-top:12px;min-height:84px;resize:vertical}
#code{margin-top:14px;text-align:center;font-size:calc(30px*var(--s));letter-spacing:.4em;padding-left:calc(14px + .4em);background:var(--soft)}
.msg{margin-top:12px;padding:12px 14px;border-radius:12px;background:var(--card);font-weight:500}
.msg.bad{color:var(--bad)}.msg.ok{color:var(--ok)}
.hint{color:var(--muted);font-size:calc(14px*var(--s));margin:10px 4px 0}
.st{flex-shrink:0;font-size:calc(14px*var(--s));font-weight:600;color:var(--muted)}.st.ok{color:var(--ok)}.st.warn{color:var(--warn)}.st.bad{color:var(--bad)}
.copy{min-height:44px;padding:8px 14px;background:var(--soft);color:var(--accent)}
.call{display:block;margin-top:22px;background:var(--card);color:var(--accent)}
@if ($look)
:root{@foreach ($look['vars'] as $k => $val)--{{ $k }}:{{ $val }};@endforeach--rad:14px;--btn:12px;--cb:0 solid transparent;--cs:none;color-scheme:{{ $look['dark'] ? 'dark' : 'light' }}}
body{background:var(--card);font-family:"{{ $look['font']['body'] }}","Segoe UI",Roboto,"Noto Sans","Noto Sans Sinhala","Noto Sans Tamil",Arial,sans-serif}
h1,h2{font-family:"{{ $look['font']['head'] }}","Noto Sans Sinhala","Noto Sans Tamil",{{ $look['font']['kind'] }};letter-spacing:0;overflow-wrap:anywhere}
h1{font-size:calc(32px*var(--s))}h2{font-size:calc(20px*var(--s))}
.bg{position:fixed;inset:0;z-index:-1;overflow:hidden;background:{!! $look['bg'] !!}}
.bg img{display:block;width:100%;height:100%;object-fit:cover}.bg i{position:absolute;inset:0;background:{{ $look['shade']['color'] }};opacity:{{ $look['shade']['part'] }}}
.cover{display:block;width:100%;height:200px;object-fit:cover}
.card{border-radius:var(--rad);border:var(--cb);box-shadow:var(--cs)}
button,.btn{border-radius:var(--btn)}textarea,input{border-radius:var(--btn)}.msg{border-radius:var(--rad)}
.welcome{margin-top:6px;white-space:pre-line}
/* Items as tiles */
.grid #items{display:grid;grid-template-columns:1fr 1fr;gap:10px;background:none;border:0;box-shadow:none;border-radius:0;overflow:visible}
.grid #items .row{flex-direction:column;align-items:stretch;gap:10px;padding:14px 8px 8px;background:var(--card);border-radius:var(--rad);border:var(--cb);box-shadow:var(--cs);text-align:center}
.grid #items .step{justify-content:space-between}
@if ($look['dark'])header img{padding:10px;border-radius:14px;background:#fff}@endif{{-- most logos are made for white paper --}}

@switch($look['key'])
@case('classic')
:root{--rad:8px;--btn:8px;--cb:1px solid var(--line)}
header{padding-bottom:18px;border-bottom:4px double var(--accent)}h1,h2{color:var(--accent)}h2{text-align:center}
@break
@case('modern')
:root{--rad:18px;--btn:99px;--cs:0 6px 22px rgba(15,23,42,.08)}
header{display:flex;align-items:center;gap:16px;padding:18px;text-align:left;background:var(--card);border-radius:22px;box-shadow:var(--cs)}
header img{width:64px;height:64px;margin:0;flex-shrink:0}h1{font-size:calc(26px*var(--s))}textarea{border-radius:var(--rad)}
@break
@case('beach')
:root{--rad:22px;--btn:99px;--cs:0 4px 16px rgba(11,60,73,.1)}
header{margin:-28px -16px 26px;padding:30px 20px 46px;background:var(--accent);color:var(--on);border-radius:0 0 50% 50%/0 0 44px 44px}
header p{color:inherit}header img{padding:8px;border-radius:18px;background:#fff}textarea{border-radius:var(--rad)}
@break
@case('luxury')
:root{--rad:2px;--btn:2px;--cb:1px solid color-mix(in srgb,var(--accent) 45%,transparent)}
header{padding:14px 0 22px}header .hotel{color:var(--accent);text-transform:uppercase;letter-spacing:.22em;font-size:calc(13px*var(--s))}
h1{font-size:calc(44px*var(--s));font-weight:500}h1::after{content:"";display:block;width:90px;height:1px;margin:14px auto;background:var(--accent)}
h2{text-align:center;color:var(--accent);font-weight:500;font-size:calc(25px*var(--s))}
.tabs{gap:0;border-bottom:1px solid var(--line)}.tabs button,.tabs button[aria-pressed=true]{background:none;color:var(--text)}.tabs button[aria-pressed=true]{color:var(--accent);box-shadow:inset 0 -2px var(--accent)}
.main,.call{text-transform:uppercase;letter-spacing:.08em;font-size:calc(14px*var(--s))}.call{border:var(--cb)}
@break
@case('nature')
:root{--rad:22px 6px;--btn:16px 4px;--cb:1px solid var(--line)}
header{display:flex;align-items:center;gap:16px;text-align:left}header img{width:76px;height:76px;margin:0;padding:8px;flex-shrink:0;border-radius:50%;background:#fff}
h1,h2{color:var(--accent)}h2{padding-left:12px;border-left:4px solid var(--accent)}
@break
@case('heritage')
:root{--rad:6px;--btn:6px;--cb:1px solid var(--line)}
header{padding:52px 34px 24px;background:var(--card);border:2px solid var(--accent);border-radius:190px 190px 8px 8px;outline:1px solid var(--accent);outline-offset:-9px}
.cover+main{padding-top:0}.cover+main header{position:relative;margin-top:-56px}
h1{color:var(--accent)}h2{display:flex;align-items:center;gap:12px}h2::after{content:"";flex:1;height:1px;background:var(--accent)}.card{border-top:3px solid var(--accent)}
.grid #items .row{border-top:3px solid var(--accent)}
@break
@case('night')
:root{--rad:12px;--btn:10px}
header{text-align:left}header img{margin:0 0 14px}h1{font-size:calc(30px*var(--s))}
h2{font-size:calc(13px*var(--s));text-transform:uppercase;letter-spacing:.08em;font-weight:600}
.tabs{gap:4px;padding:4px;border-radius:14px;background:var(--card)}.tabs button{background:none}
@break
@case('minimal')
:root{--rad:0;--btn:0}
header{text-align:left;margin-bottom:28px}header img{margin:0 0 18px}h1{font-size:calc(46px*var(--s));font-weight:800;letter-spacing:-.03em;line-height:1.05}
.card{border-top:2px solid var(--text)}.row{padding-inline:4px}.pad{padding-inline:0}
.tabs{gap:4px 20px}.tabs button,.tabs button[aria-pressed=true]{flex:0 0 auto;background:none;color:var(--muted);padding:12px 0}.tabs button[aria-pressed=true]{color:var(--text);box-shadow:inset 0 -3px var(--accent)}
.grid #items .row{border:1px solid var(--line);padding-inline:8px}.call{border:2px solid var(--accent)}.msg{border:1px solid var(--line)}
@break
@endswitch
@endif
</style>
</head>
<body class="{{ $look ? 't-'.$look['key'].($look['grid'] ? ' grid' : '') : '' }}">
@if ($look)
<div class="bg">@if ($look['photo'])<img src="{{ $look['photo'] }}" alt=""><i></i>@endif</div>
@if ($look['cover'])<img class="cover" src="{{ $look['cover'] }}" alt="">@endif
@endif
<main>
@if (! $info)
  <header><h1>Page not available</h1><p style="margin-top:8px">Please call or visit reception.</p></header>
@else
  <header>
    @if ($info['logo'])<img src="{{ $info['logo'] }}" alt="">@endif
    <div>
      @if ($info['show_name'])<p class="hotel">{{ $info['hotel'] }}</p>@endif
      <h1>Room {{ $info['room'] }}</h1>
      @if ($info['welcome'])<p class="welcome">{{ $info['welcome'] }}</p>@endif
      <p id="leaves"@if (! $after) hidden @endif>@if ($after)Your stay is until {{ $sample['leaves'] }}@endif</p>
    </div>
  </header>

  <form class="card pad" id="lock"@if ($preview !== 'before') hidden @endif>
    <label for="code"><b>Enter your 4-digit code</b><br><span style="color:var(--muted)">Reception gave it to you at check-in. With it you can send requests and see the Wi-Fi password.</span></label>
    <input id="code" inputmode="numeric" pattern="[0-9]*" maxlength="4" autocomplete="off" required>
    <button class="main" id="enter">Continue</button>
  </form>
  <div id="msg" class="msg" role="status" hidden></div>

  <div id="open"@if (! $after) hidden @endif>
    <div class="card" id="wifi"@if (! $after || ! $sample['wifi']) hidden @endif>
      @if ($after) @foreach ($sample['wifi'] as $label => $value)<div class="row"><span class="k">{{ $label }}</span><b class="v">{{ $value }}</b></div>@endforeach @endif
    </div>
    <div class="tabs" id="tabs" data-n="{{ count($on) }}"@if ($after && count($on) < 2) hidden @endif role="group" aria-label="What do you need?">
      @foreach ($tabs as $key => [, $text])<button type="button" data-tab="{{ $key }}"@if ($after && ! in_array($key, $on, true)) hidden @elseif ($open === $key) aria-pressed="true"@endif>{{ $text }}</button>
      @endforeach
    </div>
    <form class="panel" id="ask"@if ($open !== 'ask') hidden @endif>
      <div class="card" id="items"@if ($after && ! $sample['items']) hidden @endif>
        @if ($after) @foreach ($sample['items'] as $i)
        <div class="row"><div><b>{{ $i['name'] }}</b><small>{{ match (true) { $i['kind'] === 'lend' => 'Free - please give it back'.($i['price'] ? ". If lost: {$i['price']}" : ''), (bool) $i['price'] => "{$i['price']} - goes on your bill", default => 'Free' } }}</small></div>
          <div class="step"><button type="button" disabled>-</button><output>0</output><button type="button">+</button></div></div>
        @endforeach @endif
      </div>
      <textarea id="note" maxlength="300" aria-label="Note" placeholder="Something else, or a note. For example: wake-up call at 6 AM"></textarea>
      <button class="main">Send to reception</button>
      <p class="hint" id="cost" hidden></p>
    </form>
    {{-- In the preview only the open tab is needed --}}
    @foreach (['food', 'tour', 'bill'] as $key) @if (! $preview || $open === $key)@include("hotel::guest-page-$key", ['open' => $open === $key])@endif @endforeach

    <form class="panel" id="problem"@if ($open !== 'problem') hidden @endif>
      <textarea id="wrong" maxlength="300" aria-label="What is wrong?" placeholder="What is wrong? For example: the air conditioner does not work" style="margin-top:0"></textarea>
      <button class="main">Report the problem</button>
    </form>
    <section id="mine"@if (! $after || ! $sample['mine'] || in_array($open, ['bill', 'info'], true)) hidden @endif><h2>Your requests</h2><div class="card" id="list">
      @if ($after) @foreach ($sample['mine'] as $m)<div class="row"><div><b>{{ $m['name'] }}</b><small>Example</small></div><span class="st {{ $m['tone'] }}">{{ $m['status'] }}</span></div>@endforeach @endif
    </div></section>
  </div>

  @if ($hasInfo)
  <section id="info"@if ($after && $open !== 'info') hidden @endif>
  <h2>Hotel information</h2>
  <div class="card">
    @foreach (['Breakfast' => $info['breakfast'], 'Check-in from' => $info['check_in'], 'Check-out until' => $info['check_out']] as $label => $value)
      @if ($value)<div class="row"><span class="k">{{ $label }}</span><span class="v">{{ $value }}</span></div>@endif
    @endforeach
    @foreach (['Good to know' => $info['about'], 'Hotel rules' => $info['rules']] as $label => $value)
      @if ($value)<div class="row"><div><b>{{ $label }}</b><div class="text">{{ $value }}</div></div></div>@endif
    @endforeach
  </div>
  </section>
  @endif
  @if ($info['phone'])<a class="btn call"@if (! $preview) href="tel:{{ preg_replace('/[^0-9+*#]/', '', $info['phone']) }}"@endif>Call reception: {{ $info['phone'] }}</a>@endif
@endif
</main>
@if ($info && ! $preview)
<noscript><p class="msg" style="text-align:center">Turn on JavaScript to send a request, or call reception.</p></noscript>
<script>
(() => {
  'use strict';
  const BASE = @json($base);
  const $ = id => document.getElementById(id);
  const LIVE_MS = 20000;
  const STATUS = {
    sent: ['warn', 'Sent'], accepted: ['ok', 'Accepted'], given: ['ok', 'With you'], done: ['ok', 'Done'], fixed: ['ok', 'Fixed'],
    preparing: ['ok', 'Cooking'], ready: ['ok', 'On the way'], declined: ['bad', 'Not possible'],
    booked: ['ok', 'Booked'], cancelled: ['bad', 'Cancelled'],
  };
  const TABS = {!! json_encode(array_map(fn ($t) => $t[0], $tabs)) !!}; // tab: what the hotel turned on
  const qty = {};
  let data = null, tab = null, busy = false, shown = '', seq = 0, hide = null;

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
    // These parts are long: there the message stays on screen for a moment, and the page does not jump
    const floats = !!data && (tab === 'food' || tab === 'tour');
    $('msg').className = `msg ${tone}${floats ? ' float' : ''}`;
    $('msg').textContent = text;
    clearTimeout(hide);
    if (text && floats) hide = setTimeout(() => say(''), 6000);
    else if (text) $('msg').scrollIntoView({ block: 'nearest' });
  }

  function show(next) {
    const first = data === null;
    data = next;
    $('lock').hidden = !!data;
    $('open').hidden = !data;
    if (!data && $('info')) $('info').hidden = false; // without the code there are no tabs
    $('leaves').hidden = !data;
    if (!data) { shown = ''; Bill.clear(); return; }
    const key = JSON.stringify(data);
    if (key === shown) return;
    shown = key;
    $('leaves').textContent = `Your stay is until ${data.leaves}`;
    paintWifi();
    const open = Object.keys(TABS).filter(t => !TABS[t] || data.can[TABS[t]]);
    $('tabs').hidden = open.length < 2;
    $('tabs').dataset.n = open.length;
    document.querySelectorAll('[data-tab]').forEach(b => { b.hidden = !open.includes(b.dataset.tab); });
    if (first || !open.includes(tab)) tab = open[0] ?? null;
    paintItems();
    paintTab();
  }

  function paintTab() {
    Object.keys(TABS).forEach(t => { $(t).hidden = t !== tab; });
    ({ food: Food, tour: Tour, bill: Bill })[tab]?.open();
    document.querySelectorAll('[data-tab]').forEach(b => b.setAttribute('aria-pressed', b.dataset.tab === tab));
    paintMine();
  }

  /** What to show when a part could not be loaded. */
  function retry(res, again) {
    const btn = el('button', { type: 'button', class: 'main' }, 'Try again');
    btn.addEventListener('click', () => again());
    return [el('div', { class: 'pad' }, el('p', {}, errorOf(res)), btn)];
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
      ...data.requests.map(r => ({ ...r, title: r.name, small: [...(r.food || []), ...(r.tour || []), r.note, r.price && (r.food ? `Total: ${r.price}` : `${r.price} on your bill`), ['declined', 'cancelled'].includes(r.status) && 'Please call reception'] })),
      ...data.problems.map(p => ({ ...p, title: 'Problem', small: [p.note] })),
    ].sort((a, b) => String(b.at).localeCompare(String(a.at)));
    $('mine').hidden = !rows.length || tab === 'bill' || tab === 'info';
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
      if (data && tab === 'bill') Bill.open(); // something may have come on it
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

@include('hotel::guest-page-food-script')
@include('hotel::guest-page-tour-script')
@include('hotel::guest-page-bill-script')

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
