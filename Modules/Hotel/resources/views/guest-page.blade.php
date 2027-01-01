{{-- The page behind the QR code in a hotel room (GuestPageController). One file without libraries: guests open it on slow Wi-Fi.
     The Guest Page Designer in the desktop app shows the same file: $preview is before or after (the code), with
     examples in $sample. Scripts do not run there, so this file writes the examples itself. --}}
@php
  $preview ??= null;
  $look = $info['look'] ?? null;
  $after = $preview === 'after';
  $hasInfo = $info && ($info['breakfast'] || $info['check_in'] || $info['check_out'] || $info['about'] || $info['rules']);
  // After the code: a home screen with one button for each service, which opens in a window over the page.
  // service: [what the hotel turned on, text, small text]. Hotel info has no switch: everybody sees it, also before the code
  $tabs = ['ask' => ['requests', 'Ask for something', 'Send it to reception'], 'food' => ['food', 'Order food', 'Brought to your room'], 'tour' => ['tours', 'Book a tour or taxi', 'We arrange it for you'],
    'bill' => ['bill', 'My bill', 'See it until now'], 'problem' => ['problems', 'Report a problem', 'We come and fix it'], 'info' => [null, 'Hotel info', 'Times, rules and more']];
  if (! $hasInfo) { unset($tabs['info']); }
  $on = $after ? array_keys(array_filter($tabs, fn ($t) => ! $t[0] || ! empty($sample['can'][$t[0]]))) : [];
  $open = in_array($sample['tab'] ?? null, [...$on, 'mine'], true) && $after ? $sample['tab'] : null; // the window that is open in the preview
  $mine = $after ? $sample['mine'] : [];
  $waiting = count(array_filter($mine, fn ($m) => in_array($m['status'], ['Sent', 'Accepted'], true)));
  $icon = fn (string $key) => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="'.[
    'ask' => 'M4 17h16M5 17a7 7 0 0 1 14 0M12 10V7M10 7h4M3 20h18', 'food' => 'M7 3v18M4 3v4a3 3 0 0 0 6 0V3M17 21V3c-2 1-3 4-3 7v3h3',
    'tour' => 'M5 13l1.6-4.6A2 2 0 0 1 8.5 7h7a2 2 0 0 1 1.9 1.4L19 13M3 17v-2a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v2zM6 17v2M18 17v2M7 15h.01M17 15h.01', 'bill' => 'M6 3h12v18l-3-2-3 2-3-2-3 2zM9 8h6M9 12h6',
    'problem' => 'M14.7 6.3a4 4 0 0 0-5.2 5.2L4 17l3 3 5.5-5.5a4 4 0 0 0 5.2-5.2L15 12l-3-3z', 'info' => 'M12 3a9 9 0 1 0 0 18a9 9 0 0 0 0-18zM12 11v5M12 8h.01',
    'wifi' => 'M5 12.5a10 10 0 0 1 14 0M8 15.8a6 6 0 0 1 8 0M12 19h.01M2 9.2a14.5 14.5 0 0 1 20 0', 'phone' => 'M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a1 1 0 0 1-1 1A16 16 0 0 1 4 5a1 1 0 0 1 1-1z', 'close' => 'M6 6l12 12M18 6L6 18',
    'back' => 'M15 5l-7 7 7 7', 'home' => 'M4 11l8-7 8 7v8a1 1 0 0 1-1 1h-4v-6H9v6H5a1 1 0 0 1-1-1z', 'mine' => 'M9 6h11M9 12h11M9 18h11M4 6h.01M4 12h.01M4 18h.01',
  ][$key].'"/></svg>';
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
:root{--bg:#f2f2f7;--card:#fff;--text:#1c1c1e;--muted:#6c6c72;--line:#e3e3e8;--accent:#0067d6;--ok:#1f7a38;--warn:#a15c00;--bad:#c4271c;--on:#fff;--soft:#f2f2f7;--s:1;--top:28px;--short:1;color-scheme:light dark}
@media (prefers-color-scheme:dark){:root{--bg:#000;--card:#1c1c1e;--text:#f5f5f7;--muted:#a1a1a8;--line:#38383c;--accent:#4aa3ff;--ok:#4cd06f;--warn:#ffb340;--bad:#ff6b60;--on:#001c38;--soft:#000}}
*{box-sizing:border-box;margin:0}
[hidden]{display:none!important}
body{background:var(--bg);color:var(--text);font:calc(16px*var(--s))/1.45 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif;-webkit-text-size-adjust:100%}
main{max-width:520px;margin:0 auto;padding:var(--top) 16px calc(40px + env(safe-area-inset-bottom))}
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
.ic{display:grid;place-items:center;flex:none;width:44px;height:44px;border-radius:12px;background:var(--soft);color:var(--accent)}.ic svg{width:24px;height:24px}
#wifi{display:flex;align-items:center;gap:2px;padding-left:16px}#wifirows{flex:1;min-width:0}#wifi .row{min-height:44px;padding-block:9px}
.tiles{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-top:14px}
.tile{display:flex;flex-direction:column;align-items:flex-start;gap:10px;min-width:0;padding:16px 14px;text-align:left;border-radius:14px;background:var(--card);color:var(--text);line-height:1.25}
.tile>span:last-child{min-width:0;overflow-wrap:anywhere}.tile b{display:block;font-weight:600}.tile small{display:block;margin-top:3px;font-weight:400;font-size:calc(13.5px*var(--s));color:var(--muted)}
.tile:active{transform:scale(.98)}
/* A service, over the page. On a wide screen it is a window in the middle */
.sheet{position:fixed;inset:0 0 var(--nav,0px);z-index:5;display:flex;align-items:flex-end;justify-content:center;background:rgba(0,0,0,.45)}
.win{display:flex;flex-direction:column;width:100%;max-width:560px;max-height:calc(92vh - var(--nav,0px));max-height:calc(92dvh - var(--nav,0px));border-radius:22px 22px 0 0;background:var(--soft);outline:0;overflow:hidden;box-shadow:0 -6px 40px rgba(0,0,0,.25)}
.bar{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:14px 12px 10px 20px;border-bottom:1px solid var(--line)}.bar h2{margin:0;font-size:calc(20px*var(--s))}
.bar button{display:grid;place-items:center;flex:none;width:44px;height:44px;min-height:0;padding:0;border-radius:50%;background:var(--card);color:var(--text)}.bar svg{width:20px;height:20px}
.body{overflow-y:auto;overscroll-behavior:contain;padding:0 16px calc(20px + env(safe-area-inset-bottom))}.win #info>h2,.win #mine>h2{display:none}.win #info,.win #mine{margin-top:14px}
#ask>.main,#problem>.main,#basket>.main,#tripform>.main,#gobasket{position:sticky;bottom:-8px;z-index:1;box-shadow:0 0 0 12px var(--soft)}
html.lock{overflow:hidden}
@media (min-width:700px){main{max-width:620px}.tiles{grid-template-columns:repeat(3,1fr)}.tiles[data-n="2"],.tiles[data-n="4"]{grid-template-columns:1fr 1fr}.sheet{align-items:center;padding:24px}.sheet .win{max-height:86vh;border-radius:18px}}
@if (! $preview)
@media (prefers-reduced-motion:no-preference){.sheet{animation:fade .18s}.win{animation:up .28s cubic-bezier(.2,.8,.2,1)}@keyframes fade{from{opacity:0}}@keyframes up{from{transform:translateY(60px);opacity:0}}}
@endif
.panel{margin-top:14px}
.step{display:flex;align-items:center;gap:4px;flex-shrink:0}
.step button{width:44px;height:44px;min-height:0;padding:0;border-radius:50%;background:var(--soft);color:var(--accent);font-size:calc(22px*var(--s));line-height:1}
.step output{min-width:26px;text-align:center;font-weight:600}
textarea,input{width:100%;font:inherit;color:inherit;background:var(--card);border:1px solid var(--line);border-radius:12px;padding:12px 14px}
textarea{margin-top:12px;min-height:84px;resize:vertical}textarea:first-child{margin-top:0}
/* The code: one invisible field over four boxes, so the keyboard, paste and screen readers work as usual */
.pin{position:relative;display:grid;grid-template-columns:repeat(4,1fr);gap:10px;max-width:320px;margin:16px auto 0}
.pin i{display:grid;place-items:center;height:calc(64px*var(--s));border:2px solid var(--line);border-radius:12px;background:var(--soft);font-style:normal;font-weight:700;font-size:calc(30px*var(--s))}
.pin:focus-within i.now{border-color:var(--accent)}#code{position:absolute;inset:0;height:100%;padding:0;opacity:0;cursor:pointer}
.msg{margin-top:12px;padding:12px 14px;border-radius:12px;background:var(--card);font-weight:500}
.msg.bad{color:var(--bad)}.msg.ok{color:var(--ok)}
.hint{color:var(--muted);font-size:calc(14px*var(--s));margin:10px 4px 0}
.st{flex-shrink:0;font-size:calc(14px*var(--s));font-weight:600;color:var(--muted)}.st.ok{color:var(--ok)}.st.warn{color:var(--warn)}.st.bad{color:var(--bad)}
.copy{min-height:44px;padding:8px 14px;background:var(--soft);color:var(--accent)}
.msg.float{position:fixed;left:16px;right:16px;top:calc(12px + env(safe-area-inset-top));z-index:6;max-width:488px;margin:0 auto;border:1px solid var(--line);box-shadow:0 8px 30px rgba(0,0,0,.28)}
.more{display:block;width:100%;background:none;color:var(--accent)}
.call{display:flex;align-items:center;justify-content:center;gap:10px;margin-top:22px;background:var(--card);color:var(--accent)}.call svg{width:20px;height:20px}
/* Small buttons to tap in place of typing, and the groups of the menu */
.chip{flex:none;min-height:42px;padding:8px 15px;border:1px solid var(--line);border-radius:99px;background:var(--card);color:var(--text);font-weight:500;font-size:calc(15px*var(--s));line-height:1.2}.chip.on{background:var(--accent);border-color:var(--accent);color:var(--on)}
.quick{display:flex;flex-wrap:wrap;gap:8px;margin-top:14px}.quick:first-child{margin-top:0}
#back{display:none}
#latest{display:none}#nav{display:none}
/* Most guests have a phone: a short top, and a bar under the thumb */
@media (max-width:699.98px){
:root{--top:18px;--short:.62}
body.in{--nav:calc(60px + env(safe-area-inset-bottom))}body.in main{padding-bottom:calc(20px + var(--nav))}body.in .call,#open>#mine{display:none}body.in .body{padding-bottom:20px}
header{margin-bottom:16px}header img{max-height:56px;margin-bottom:8px}
.tiles{gap:10px;margin-top:10px}.tile{gap:8px;padding:12px}.tile .ic{width:38px;height:38px}
#latest{display:flex;width:100%;min-height:56px;margin-bottom:10px;padding:9px 16px;color:var(--text);text-align:left;font-weight:400;line-height:1.3}
#nav{position:fixed;inset:auto 0 0;z-index:6;display:flex;height:var(--nav);padding:0 8px env(safe-area-inset-bottom);background:var(--card);border-top:1px solid var(--line)}
#nav>*{position:relative;flex:1;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:3px;min-width:0;min-height:0;padding:0;border-radius:10px;background:none;color:var(--muted);font-size:calc(12.5px*var(--s));font-weight:600;line-height:1.1;text-decoration:none;text-transform:none;letter-spacing:0}
#nav svg{width:24px;height:24px}#nav .on{color:var(--accent)}#nav :focus-visible{outline-offset:-3px}
/* A service fills the screen: Back is on the left, and it can be pulled down to close */
.sheet .win{max-width:none;height:100%;max-height:none;border-radius:0;box-shadow:none}.win .body{flex:1}
.bar{position:relative;justify-content:flex-start;gap:4px;padding:calc(14px + env(safe-area-inset-top)) 16px 8px 8px;touch-action:none}.bar::before{content:"";position:absolute;top:calc(6px + env(safe-area-inset-top));left:calc(50% - 18px);width:36px;height:4px;border-radius:2px;background:var(--muted);opacity:.45}
#close{display:none}.bar #back{display:grid;background:none;color:var(--accent)}.bar #back svg{width:26px;height:26px}
#count{position:absolute;top:5px;left:calc(50% + 6px);min-width:18px;padding:2px 5px;border-radius:9px;background:#c4271c;color:#fff;font-size:12px;line-height:14px;text-align:center}
}
@if ($look)
@include('hotel::guest-page-templates')
@endif
</style>
</head>
<body class="{{ $look ? 't-'.$look['key'].($look['grid'] ? ' grid' : '') : '' }}{{ $after ? ' in' : '' }}">
@if ($look)
<div class="bg">@if ($look['photo'])<img src="{{ $look['photo'] }}" alt=""><i></i>@elseif ($look['behind'])<img class="ph" src="{{ $look['behind'] }}" alt=""><i class="tint"></i><i class="dim"></i>@endif</div>
@if ($look['cover'])<div class="cover{{ $info && $look['over'] ? ' over' : '' }}"><img class="ph" src="{{ $look['cover'] }}" alt="">@if ($info && $look['over'])@include('hotel::guest-page-header')@endif</div>@endif
@endif
<main>
@if (! $info)
  <header><h1>Page not available</h1><p style="margin-top:8px">Please call or visit reception.</p></header>
@else
  @if (! $look || ! $look['cover'] || ! $look['over'])@include('hotel::guest-page-header')@endif

  <form class="card pad" id="lock"@if ($preview !== 'before') hidden @endif>
    <label for="code"><b>Enter your 4-digit code</b><br><span style="color:var(--muted)">Reception gave it to you at check-in. With it you can send requests and see the Wi-Fi password.</span></label>
    <div class="pin"><input id="code" inputmode="numeric" pattern="[0-9]*" maxlength="4" autocomplete="off"><i class="now" aria-hidden="true"></i><i aria-hidden="true"></i><i aria-hidden="true"></i><i aria-hidden="true"></i></div>
    <button class="main" id="enter">Continue</button>
  </form>
  <div id="msg" class="msg" role="status" hidden></div>

  <div id="open"@if (! $after) hidden @endif>
    {{-- On a phone: the newest request. The whole list opens in a window --}}
    <button type="button" class="card row" id="latest" data-tab="mine"@if (! $mine) hidden @endif>@if ($mine)<div><small>Your request</small><b>{{ $mine[0]['name'] }}</b></div><span class="st {{ $mine[0]['tone'] }}">{{ $mine[0]['status'] }}</span>@endif</button>
    <div class="card" id="wifi"@if (! $after || ! $sample['wifi']) hidden @endif>
      <span class="ic">{!! $icon('wifi') !!}</span><div id="wifirows">
      @if ($after) @foreach ($sample['wifi'] as $label => $value)<div class="row"><span class="k">{{ $label }}</span><b class="v">{{ $value }}</b></div>@endforeach @endif
      </div>
    </div>
    <div class="tiles" id="tabs" data-n="{{ count($on) }}" role="group" aria-label="What do you need?">
      @foreach ($tabs as $key => [, $text, $small])<button type="button" class="tile" data-tab="{{ $key }}"@if ($after && ! in_array($key, $on, true)) hidden @endif><span class="ic">{!! $icon($key) !!}</span><span><b>{{ $text }}</b><small>{{ $small }}</small></span></button>
      @endforeach
    </div>
    @if ($open !== 'mine')@include('hotel::guest-page-mine')@endif
  </div>

  @if ($hasInfo && ! $after)@include('hotel::guest-page-info')@endif
  @if ($info['phone'])<a class="btn call"@if (! $preview) href="tel:{{ preg_replace('/[^0-9+*#]/', '', $info['phone']) }}"@endif>{!! $icon('phone') !!}<span>Call reception: {{ $info['phone'] }}</span></a>@endif
@endif
</main>
@if ($info)
<div id="sheet" class="sheet"@if (! $open) hidden @endif>
  <div class="win" id="win" role="dialog" aria-labelledby="title" tabindex="-1">
    <div class="bar" id="bar"><button type="button" id="back" data-close aria-label="Back">{!! $icon('back') !!}</button><h2 id="title">{{ $open === 'mine' ? 'My requests' : ($open ? $tabs[$open][1] : '') }}</h2><button type="button" id="close" data-close aria-label="Close">{!! $icon('close') !!}</button></div>
    <div class="body" id="body">
    <form class="panel" id="ask"@if ($open !== 'ask') hidden @endif>
      <div class="card" id="items"@if ($after && ! $sample['items']) hidden @endif>
        @if ($after) @foreach ($sample['items'] as $i)
        <div class="row"><div><b>{{ $i['name'] }}</b><small>{{ match (true) { $i['kind'] === 'lend' => 'Free - please give it back'.($i['price'] ? ". If lost: {$i['price']}" : ''), (bool) $i['price'] => "{$i['price']} - goes on your bill", default => 'Free' } }}</small></div>
          @if ($i['left'] === 0)<small>Not available</small>@else<div class="step"><button type="button" disabled>-</button><output>0</output><button type="button">+</button></div>@endif</div>
        @endforeach @endif
      </div>
      @if ($info['quick']['ask'])
      <div class="quick" data-for="note" role="group" aria-label="Quick requests">
        @foreach ($info['quick']['ask'] as $label => $text)<button type="button" class="chip" data-text="{{ $text }}" aria-pressed="false">{{ $label }}</button>@endforeach

      </div>
      @endif
      <textarea id="note" maxlength="300" aria-label="Note" placeholder="Something else, or a note. For example: wake-up call at 6 AM"></textarea>
      <button class="main" id="send">Send to reception</button>
      <p class="hint" id="cost" hidden></p>
    </form>
    {{-- In the preview only the open tab is needed --}}
    @foreach (['food', 'tour', 'bill'] as $key) @if (! $preview || $open === $key)@include("hotel::guest-page-$key", ['open' => $open === $key])@endif @endforeach

    <form class="panel" id="problem"@if ($open !== 'problem') hidden @endif>
      @if ($info['quick']['problem'])
      <div class="quick" data-for="wrong" role="group" aria-label="Common problems">
        @foreach ($info['quick']['problem'] as $label => $text)<button type="button" class="chip" data-text="{{ $text }}" aria-pressed="false">{{ $label }}</button>@endforeach

      </div>
      @endif
      <textarea id="wrong" maxlength="300" aria-label="What is wrong?" placeholder="What is wrong? For example: the door does not lock"></textarea>
      <button class="main">Report the problem</button>
    </form>
    @if ($hasInfo && $after)@include('hotel::guest-page-info')@endif
    @if ($open === 'mine')@include('hotel::guest-page-mine')@endif
    </div>
  </div>
</div>
{{-- Only on a phone --}}
<nav id="nav" aria-label="Main"@if (! $after) hidden @endif>
  <button type="button" id="navhome" data-close class="{{ $open === 'mine' ? '' : 'on' }}">{!! $icon('home') !!}<span>Home</span></button>
  <button type="button" id="navmine" data-tab="mine" class="{{ $open === 'mine' ? 'on' : '' }}">{!! $icon('mine') !!}<span>My requests</span><span id="count"@if (! $waiting) hidden @endif>{{ $waiting }}</span></button>
  @if ($info['phone'])<a @if (! $preview) href="tel:{{ preg_replace('/[^0-9+*#]/', '', $info['phone']) }}"@endif aria-label="Call reception">{!! $icon('phone') !!}<span>Call</span></a>@endif
</nav>
@endif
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
  const TITLES = {!! json_encode(array_map(fn ($t) => $t[1], $tabs) + ['mine' => 'My requests']) !!};
  const PHONE = matchMedia('(max-width:699.98px)');
  const WAITING = ['sent', 'accepted', 'preparing', 'ready']; // not finished yet
  const DAY_MS = 86400000;
  const FEW = 4; // requests on the home screen, until the guest wants to see all
  let data = null, tab = null, all = false, busy = false, shown = '', seq = 0, hide = null;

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
    const floats = !!data; // after the code it stays on top of the screen, also over an open window
    if (floats) document.body.append($('msg')); else $('lock').after($('msg'));
    $('msg').hidden = !text;
    $('msg').className = `msg ${tone}${floats ? ' float' : ''}`;
    $('msg').textContent = text;
    clearTimeout(hide);
    if (text && floats) hide = setTimeout(() => say(''), 6000);
    else if (text) $('msg').scrollIntoView({ block: 'nearest' });
  }

  function show(next) {
    data = next;
    $('lock').hidden = !!data;
    $('open').hidden = !data;
    $('leaves').hidden = !data;
    $('nav').hidden = !data;
    document.body.classList.toggle('in', !!data);
    const info = $('info'); // without the code it is on the page
    if (info && !!data !== $('body').contains(info)) { if (data) $('body').append(info); else $('open').after(info); }
    if (!data) { go(null); if (info) info.hidden = false; shown = ''; Bill.clear(); return; }
    const key = JSON.stringify(data);
    if (key === shown) return;
    shown = key;
    $('leaves').textContent = `Your stay is until ${data.leaves}`;
    paintWifi();
    const open = Object.keys(TABS).filter(t => !TABS[t] || data.can[TABS[t]]);
    $('tabs').dataset.n = open.length;
    document.querySelectorAll('#tabs [data-tab]').forEach(b => { b.hidden = !open.includes(b.dataset.tab); });
    if (tab && tab !== 'mine' && !open.includes(tab)) go(null); // the hotel turned it off
    paintItems();
    paintTab();
  }

  /** Open a service over the page, or close it with null. The Back button of the phone closes it too. */
  function go(next, fromBack = false) {
    if (next === tab) return;
    const was = tab;
    tab = next;
    if (next && !was) history.pushState({ sheet: 1 }, '');
    else if (!next && !fromBack) history.back();
    paintTab();
    if (next) { $('body').scrollTop = 0; $('win').focus(); } else (was === 'mine' ? $('navmine') : document.querySelector(`#tabs [data-tab="${was}"]`)).focus({ preventScroll: true });
  }

  function paintTab() {
    Object.keys(TABS).forEach(t => { $(t).hidden = t !== tab; });
    ({ food: Food, tour: Tour, bill: Bill })[tab]?.open();
    const list = tab === 'mine' ? $('body') : $('open'); // one list: on the page, or on a phone in a window
    if ($('mine').parentElement !== list) list.append($('mine'));
    $('navhome').classList.toggle('on', tab !== 'mine');
    $('navmine').classList.toggle('on', tab === 'mine');
    $('sheet').hidden = !tab;
    $('title').textContent = TITLES[tab] || '';
    document.querySelector('main').inert = !!tab;
    document.documentElement.classList.toggle('lock', !!tab);
    if (data) paintMine();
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
    $('wifirows').replaceChildren(...rows);
  }

  function paintItems() {
    Object.keys(qty).forEach(id => { if (!data.items.some(i => String(i.id) === id)) delete qty[id]; });
    $('items').hidden = !data.items.length;
    $('items').replaceChildren(...data.items.map(i => {
      const most = i.left ?? 20; // what the hotel has now
      if (qty[i.id] > most) qty[i.id] = most;
      const text = i.kind === 'paid' ? (i.price ? `${i.price} - goes on your bill` : 'Free') : i.kind === 'lend' ? `Free - please give it back${i.price ? `. If lost: ${i.price}` : ''}` : 'Free';
      const out = el('output', { 'aria-label': `${i.name}: how many` }, String(qty[i.id] || 0));
      const less = el('button', { type: 'button', 'aria-label': `Less ${i.name}`, disabled: !qty[i.id] }, '-');
      const more = el('button', { type: 'button', 'aria-label': `More ${i.name}`, disabled: (qty[i.id] || 0) >= most }, '+');
      const add = by => {
        qty[i.id] = Math.min(most, Math.max(0, (qty[i.id] || 0) + by));
        out.textContent = qty[i.id];
        paintCount();
        less.disabled = !qty[i.id];
        more.disabled = qty[i.id] >= most;
        say('');
      };
      less.addEventListener('click', () => add(-1));
      more.addEventListener('click', () => add(1));
      return el('div', { class: 'row' }, el('div', {}, el('b', {}, i.name), el('small', {}, text)), most ? el('div', { class: 'step' }, less, out, more) : el('small', {}, 'Not available'));
    }));
    paintCount();
    $('cost').hidden = !(data.extra_tax && data.items.some(i => i.kind === 'paid' && i.price));
    $('cost').textContent = 'Service charge and tax may be added to prices.';
  }

  function paintCount() {
    const n = Object.values(qty).reduce((a, b) => a + b, 0);
    $('send').textContent = `Send to reception${n ? ` (${n})` : ''}`;
  }

  function paintMine() {
    const time = iso => iso ? new Date(iso).toLocaleString([], { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' }) : '';
    const rows = [
      ...data.requests.map(r => ({ ...r, title: r.name, small: [...(r.food || []), ...(r.tour || []), r.note, r.price && (r.food ? `Total: ${r.price}` : `${r.price} on your bill`), ['declined', 'cancelled'].includes(r.status) && 'Please call reception'] })),
      ...data.problems.map(p => ({ ...p, title: 'Problem', small: [p.note] })),
    ].sort((a, b) => String(b.at).localeCompare(String(a.at)));
    const waiting = rows.filter(r => WAITING.includes(r.status));
    const last = waiting[0] || rows.find(r => Date.now() - new Date(r.at) < DAY_MS);
    $('count').hidden = !waiting.length;
    $('count').textContent = waiting.length;
    $('latest').hidden = !last;
    if (last) $('latest').replaceChildren(el('div', {}, el('small', {}, 'Your request'), el('b', {}, last.title)), el('span', { class: `st ${STATUS[last.status][0]}` }, STATUS[last.status][1]));
    $('mine').hidden = !rows.length && tab !== 'mine';
    if (!rows.length) { $('list').replaceChildren(el('p', { class: 'pad' }, 'Nothing yet. What you ask for shows here, with the answer.')); return; }
    const more = el('button', { type: 'button', class: 'more' }, `Show all ${rows.length}`);
    more.addEventListener('click', () => { all = true; paintMine(); });
    $('list').replaceChildren(...rows.slice(0, all ? rows.length : FEW).map(r => el('div', { class: 'row' },
      el('div', {}, el('b', {}, r.title), ...r.small.filter(Boolean).map(t => el('small', {}, t)), el('small', {}, time(r.at))),
      el('span', { class: `st ${STATUS[r.status][0]}` }, STATUS[r.status][1]))), ...(all || rows.length <= FEW ? [] : [more]));
  }

  // ── Quick buttons: they write in the text box below them, and take it out again ──
  const QUICK = [...document.querySelectorAll('.quick')].map(box => {
    const field = $(box.dataset.for), chips = [...box.children];
    const parts = () => field.value.split(',').map(t => t.trim()).filter(Boolean);
    // Which button wrote this part. The guest may have added to it, such as a time. The longest one wins: Towel, Towel for the pool
    const from = part => chips.map(c => c.dataset.text).filter(t => part === t || part.startsWith(`${t} `)).sort((a, b) => b.length - a.length)[0];
    const has = text => parts().some(p => from(p) === text);
    const paint = () => chips.forEach(c => { const on = has(c.dataset.text); c.classList.toggle('on', on); c.setAttribute('aria-pressed', on); });
    chips.forEach(c => c.addEventListener('click', () => {
      const { text } = c.dataset, next = (has(text) ? parts().filter(p => from(p) !== text) : [...parts(), text]).join(', ');
      if (next.length > field.maxLength) return say('The note is full.', 'bad');
      say('');
      field.value = next;
      if (has(text) && text.endsWith(' at')) { field.value += ' '; field.focus(); field.setSelectionRange(field.value.length, field.value.length); } // the guest writes the time
      paint();
    }));
    field.addEventListener('input', paint);
    return paint;
  });

  /** On a phone: pull a service down to close it. From the bar, or from the page in it when that is at the top. */
  function pull() {
    const CLOSE_PX = 110, SLOP_PX = 8;
    const win = $('win');
    let from = null, by = 0;
    const end = close => {
      if (!from) return;
      const moved = from.on;
      from = null;
      win.style.transition = moved ? 'transform .2s' : '';
      win.style.transform = '';
      if (moved && close && by > CLOSE_PX) { win.style.transition = ''; say(''); go(null); }
      by = 0;
    };
    win.addEventListener('touchstart', e => {
      if (from) { end(false); return; } // a second finger
      if (!PHONE.matches || e.touches.length > 1 || e.target.closest('textarea,input,select,.cats')) return;
      if (!$('bar').contains(e.target) && $('body').scrollTop > 0) return;
      from = { x: e.touches[0].clientX, y: e.touches[0].clientY, on: false };
      by = 0;
    }, { passive: true });
    win.addEventListener('touchmove', e => {
      if (!from) return;
      const x = e.touches[0].clientX - from.x;
      by = e.touches[0].clientY - from.y;
      if (!from.on) {
        if (Math.abs(x) < SLOP_PX && Math.abs(by) < SLOP_PX) return;
        if (by <= Math.abs(x)) { from = null; return; } // up or sideways: normal scrolling
        from.on = true;
        win.style.transition = 'none';
      }
      if (e.cancelable) e.preventDefault();
      win.style.transform = `translateY(${Math.max(0, by)}px)`;
    }, { passive: false });
    win.addEventListener('touchend', () => end(true));
    win.addEventListener('touchcancel', () => end(false));
  }
  pull();

  /** The numbers of the code in their boxes. */
  function paintPin() {
    const code = $('code').value;
    document.querySelectorAll('.pin i').forEach((box, i) => { box.textContent = code[i] || ''; box.classList.toggle('now', i === Math.min(code.length, 3)); });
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
    if (res.status === 200) {
      const wasIn = !!data;
      done();
      if (wasIn) go(null); // back to the home screen, where the answer will come
      show(res.body.data);
      if (wasIn && PHONE.matches) scrollTo(0, 0); // the newest request is there
      else if (wasIn) $('mine').scrollIntoView({ block: 'nearest' });
      return 200;
    }
    if (res.status === 403) { show(null); say('Your code has changed or your stay has ended. Ask reception for the new code.', 'bad'); return 403; }
    say(errorOf(res), 'bad');
    return res.status;
  }

@include('hotel::guest-page-food-script')
@include('hotel::guest-page-tour-script')
@include('hotel::guest-page-bill-script')

  $('code').addEventListener('input', e => { e.target.value = e.target.value.replace(/\D/g, ''); paintPin(); say(''); if (e.target.value.length === 4) $('enter').click(); });
  history.scrollRestoration = 'manual'; // Back closes a window, the page stays where it is
  paintPin(); // the browser may have kept the numbers
  $('lock').addEventListener('submit', async e => {
    e.preventDefault();
    if ($('code').value.length !== 4) return say('Enter the 4 numbers of your code.', 'bad');
    const clear = () => { $('code').value = ''; paintPin(); };
    if (await send(e.target, '/code', { code: $('code').value }, () => { clear(); $('code').blur(); }) === 422) { clear(); $('code').focus(); }
  });
  document.addEventListener('click', e => { const b = e.target.closest('[data-tab]'); if (b) { say(''); go(b.dataset.tab); } });
  $('navhome').addEventListener('click', () => { say(''); if (tab) go(null); scrollTo({ top: 0, behavior: 'smooth' }); });
  PHONE.addEventListener('change', () => { if (tab === 'mine' && !PHONE.matches) go(null); });
  ['close', 'back'].forEach(id => $(id).addEventListener('click', () => { say(''); go(null); }));
  $('msg').addEventListener('click', () => say(''));
  $('sheet').addEventListener('mousedown', e => { if (e.target === $('sheet')) go(null); });
  addEventListener('keydown', e => { if (e.key === 'Escape' && tab) go(null); });
  addEventListener('popstate', () => go(null, true));
  $('ask').addEventListener('submit', e => {
    e.preventDefault();
    const items = Object.entries(qty).filter(([, n]) => n > 0).map(([id, n]) => ({ id: Number(id), quantity: n })), note = $('note').value.trim();
    if (/wake-up call at\s*(,|$)/i.test(note)) { $('note').focus(); return say('Write the time of the wake-up call.', 'bad'); }
    if (!items.length && !note) return say(data.items.length ? 'Tap + next to what you need, or write it down.' : 'Write what you need.', 'bad');
    send(e.target, '/requests', { items, note: note || null }, () => {
      Object.keys(qty).forEach(id => delete qty[id]);
      $('note').value = '';
      QUICK.forEach(paint => paint());
      shown = '';
      say('Sent. You see the answer in My requests.', 'ok');
    });
  });
  $('problem').addEventListener('submit', e => {
    e.preventDefault();
    const note = $('wrong').value.trim();
    if (!note) return say('Write what is wrong.', 'bad');
    send(e.target, '/problems', { note }, () => { $('wrong').value = ''; QUICK.forEach(paint => paint()); say('Thank you. The hotel team has your report.', 'ok'); });
  });

  setInterval(() => { if (data && !busy && !document.hidden) load(true); }, LIVE_MS);
  document.addEventListener('visibilitychange', () => { if (data && !busy && !document.hidden) load(true); });
  load();
})();
</script>
@endif
</body>
</html>
