{{--
    Public menu page (QR code), its preview in the desktop Menu Designer, and the printed menu.
    Data: MenuDesignService::viewData(). $mode: live | preview | print. No JavaScript: the
    desktop preview cannot run any, and the page opens faster without it.
--}}
@php
    $print = $mode === 'print';
    $a5    = $paper === 'a5';
    $rgba  = function (string $hex, float $a): string {
        [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x');
        return "rgba({$r}, {$g}, {$b}, {$a})";
    };
    $text   = $d['colors']['text'];
    $accent = $d['colors']['accent'];
    $panel  = $d['colors']['panel'];
    [$ar, $ag, $ab] = sscanf($accent, '#%02x%02x%02x');
    $onAccent = (0.299 * $ar + 0.587 * $ag + 0.114 * $ab) > 160 ? '#111111' : '#ffffff';
    $grid  = $d['items']['layout'] === 'grid';
    // Several menus: jump to a menu. One menu: jump to a category.
    $many  = count($sections) > 1;
    $nav   = ($many
        ? collect($sections)->reject(fn ($s) => $s['groups'] === [])->map(fn ($s, $i) => ['id' => "m{$i}", 'name' => $s['title']])
        : collect($sections[0]['groups'] ?? [])->map(fn ($g, $j) => ['id' => "c0-{$j}", 'name' => $g['name']])
    )->filter(fn ($n) => filled($n['name']))->values();
    $base  = $print ? ($a5 ? 11 : 13) : 16;
    $empty = collect($sections)->every(fn ($s) => $s['groups'] === []);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }}</title>
<meta name="description" content="{{ $d['header']['welcome'] ?: "Menu of {$name}" }}">
<meta name="theme-color" content="{{ $panel }}">
<meta property="og:title" content="{{ $title }}">
@if ($cover ?? $logo)<meta property="og:image" content="{{ $cover ?? $logo }}">@endif
@if ($logo)<link rel="icon" href="{{ $logo }}">@endif
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?{{ $font['q'] }}&display=swap">
<style>
@if ($print)
@page { size: {{ $a5 ? '559px 794px' : '794px 1123px' }}; margin: 0; }
@endif
*, *::before, *::after { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
html { font-size: {{ round($base * $d['text_scale'] / 100, 2) }}px; scroll-behavior: smooth; -webkit-text-size-adjust: 100%; }
body {
  margin: 0; color: {{ $text }}; background: {{ $panel }}; line-height: 1.5;
  font-family: "{{ $font['body'] }}", "Segoe UI", Roboto, "Noto Sans", "Noto Sans Sinhala", "Noto Sans Tamil", sans-serif;
  overflow-wrap: anywhere;
}
h1, h2, h3, p, ul { margin: 0; padding: 0; }
h1, h2, h3 { font-family: "{{ $font['head'] }}", "Noto Sans Sinhala", "Noto Sans Tamil", {{ $font['kind'] }}; line-height: 1.2; }
.bg { position: fixed; inset: 0; z-index: -1; overflow: hidden; background: {{ $bgCss }}; }
.bg img { width: 100%; height: 100%; object-fit: cover; display: block; }
.bg i { position: absolute; inset: 0; background: {{ $d['background']['color'] }}; opacity: {{ $d['background']['shade'] / 100 }}; }

.wrap { max-width: 800px; margin: 0 auto; padding: 0 1rem 3rem; }
.cover { display: block; width: 100%; height: 12.5rem; object-fit: cover; }
.cover + .wrap .logo { margin-top: -3rem; position: relative; }
header { padding-top: 1.75rem; text-align: center; }
.cover + .wrap header { padding-top: 0; }
.cover + .wrap header:not(.has-logo) { padding-top: 1.5rem; }
.logo { display: block; width: 6rem; height: 6rem; margin: 0 auto .9rem; object-fit: contain; border-radius: 1.25rem; background: #fff; padding: .35rem; box-shadow: 0 .4rem 1.2rem rgba(0,0,0,.16); }
h1 { font-size: 2.1rem; font-weight: 700; }
.welcome { margin: .5rem auto 0; max-width: 34rem; font-size: 1.02rem; opacity: .85; white-space: pre-line; }

nav { position: sticky; top: 0; z-index: 5; display: flex; gap: .45rem; overflow-x: auto; margin: 1.25rem -1rem 0; padding: .6rem 1rem; background: {{ $rgba($panel, .94) }}; box-shadow: 0 1px 0 {{ $rgba($text, .12) }}; scrollbar-width: none; }
nav::-webkit-scrollbar { display: none; }
nav a { flex: none; padding: .4rem .9rem; border-radius: 99px; font-size: .86rem; font-weight: 600; text-decoration: none; color: {{ $text }}; background: {{ $rgba($text, .08) }}; }

.menu { margin-top: 1.75rem; scroll-margin-top: 4.2rem; }
.menu-head { text-align: center; margin-bottom: 1rem; }
.menu-head h2 { font-size: 1.6rem; }
.menu-head p { font-size: .92rem; opacity: .8; }
.menu-head .when { font-weight: 600; opacity: 1; color: {{ $accent }}; margin-top: .15rem; }

.group { margin-bottom: 1.25rem; padding: 1.2rem 1.15rem; border-radius: 1rem; background: {{ $panel }}; scroll-margin-top: 4.2rem; }
.group h3 { margin-bottom: .75rem; font-size: 1.3rem; color: {{ $accent }}; }
.items { list-style: none; }
.it { display: flex; gap: .9rem; align-items: flex-start; padding: .75rem 0; }
.it + .it { border-top: 1px solid {{ $rgba($text, .12) }}; }
.it img { width: 4.9rem; height: 4.9rem; flex: none; object-fit: cover; border-radius: .7rem; }
.it-b { flex: 1; min-width: 0; }
.it-r { display: flex; align-items: baseline; gap: .6rem; }
.it-n { flex: 0 1 auto; font-weight: 600; font-size: 1.04rem; line-height: 1.35; }
.it-d { flex: 1 1 .5rem; }
.it-p { flex: none; font-weight: 700; color: {{ $accent }}; white-space: nowrap; }
.it-t { margin-top: .15rem; font-size: .9rem; line-height: 1.45; opacity: .78; white-space: pre-line; }
.tags { display: flex; flex-wrap: wrap; gap: .3rem; margin-top: .4rem; }
.tags span { padding: .08rem .5rem; border-radius: 99px; font-size: .72rem; font-weight: 600; border: 1px solid {{ $rgba($text, .28) }}; }
.sold .it-n, .sold .it-p, .sold .it-t, .sold img { opacity: .5; }
.tags .out { border-color: transparent; background: {{ $text }}; color: {{ $panel }}; }

/* Grid: cards with the photo on top */
.is-grid .items { display: grid; grid-template-columns: 1fr 1fr; gap: .8rem; }
.is-grid .it { flex-direction: column; gap: 0; padding: 0; border: 1px solid {{ $rgba($text, .12) }}; border-radius: .9rem; overflow: hidden; align-items: stretch; }
.is-grid .it img { width: 100%; height: auto; aspect-ratio: 4 / 3; border-radius: 0; }
.is-grid .it-b { padding: .65rem .75rem .8rem; }
.is-grid .it-r { flex-direction: column; gap: .05rem; }
.is-grid .it-d { display: none; }
@media (min-width: 700px) { .is-grid .items { grid-template-columns: repeat(3, 1fr); } }

.notice { margin: 2.5rem auto; padding: 1.75rem 1.25rem; max-width: 30rem; text-align: center; border-radius: 1rem; background: {{ $panel }}; }
.notice h2 { font-size: 1.35rem; margin-bottom: .5rem; }

.foot { margin-top: 2rem; padding: 1.1rem 1.15rem; text-align: center; font-size: .84rem; line-height: 1.6; border-radius: 1rem; background: {{ $panel }}; }
.foot a { color: {{ $accent }}; font-weight: 700; text-decoration: none; }
.foot a:hover, .foot a:focus-visible { text-decoration: underline; }

/* ── Templates ───────────────────────────────────────────────────── */
.t-classic .group { border: 1px solid {{ $rgba($accent, .45) }}; outline: 1px solid {{ $rgba($accent, .25) }}; outline-offset: -6px; border-radius: 4px; padding: 1.5rem 1.35rem; }
.t-classic .group h3 { text-align: center; font-size: 1.45rem; }
.t-classic .group h3::after { content: ""; display: block; width: 3.2rem; height: 2px; margin: .45rem auto 0; background: {{ $accent }}; }
.t-classic:not(.is-grid) .it + .it { border-top: 0; }
.t-classic:not(.is-grid) .it { padding: .5rem 0; }
.t-classic .it-d { border-bottom: 2px dotted {{ $rgba($text, .35) }}; transform: translateY(-.25rem); }

.t-modern .group { background: transparent; padding: 0; }
.t-modern .group h3 { color: {{ $text }}; font-size: 1.35rem; }
.t-modern .it { background: {{ $panel }}; box-shadow: 0 .25rem 1rem {{ $rgba($text, .07) }}; }
.t-modern:not(.is-grid) .it { padding: .8rem; border: 0; border-radius: .9rem; margin-bottom: .6rem; }

.t-dark .group { border: 1px solid {{ $rgba($text, .08) }}; }
.t-dark .group h3 { padding-left: .7rem; border-left: 4px solid {{ $accent }}; color: {{ $text }}; }

.t-cafe .group { border-radius: 1.6rem; box-shadow: 0 .3rem 1.1rem {{ $rgba($text, .09) }}; }
.t-cafe .it + .it { border-top-style: dashed; }
.t-cafe.is-grid .it { border-style: solid; border-radius: 1.2rem; }
.t-cafe .it img { border-radius: 50%; }
.t-cafe.is-grid .it img { border-radius: 0; }

.t-fine h1, .t-fine .menu-head h2 { font-weight: 600; letter-spacing: .04em; }
.t-fine h1 { font-size: 2.6rem; }
.t-fine header::after { content: ""; display: block; width: 7rem; height: 1px; margin: 1.1rem auto 0; background: {{ $accent }}; }
.t-fine .group { background: {{ $rgba($panel, .72) }}; border-radius: 0; border-top: 1px solid {{ $rgba($accent, .5) }}; border-bottom: 1px solid {{ $rgba($accent, .5) }}; }
.t-fine .group h3 { text-align: center; text-transform: uppercase; letter-spacing: .2em; font-size: 1.2rem; font-weight: 600; }
.t-fine .it-n { font-family: "{{ $font['head'] }}", {{ $font['kind'] }}; font-size: 1.25rem; }
.t-fine .it + .it { border-top: 0; }
.t-fine .it img { border-radius: 0; }
.t-fine .logo { border-radius: 50%; }

.t-street h1 { font-size: 2.7rem; text-transform: uppercase; }
.t-street .group { border: 3px solid {{ $text }}; border-radius: .4rem; box-shadow: .35rem .35rem 0 {{ $text }}; }
.t-street .group h3 { display: inline-block; padding: .2rem .8rem .25rem; text-transform: uppercase; background: {{ $accent }}; color: {{ $onAccent }}; transform: rotate(-1.5deg); }
.t-street .it-n { text-transform: uppercase; font-weight: 700; }
.t-street.is-grid .it { border: 2px solid {{ $text }}; border-radius: .3rem; }

.t-seafood .group { border-radius: 1.4rem; box-shadow: 0 .3rem 1.2rem {{ $rgba($text, .1) }}; }
.t-seafood .group h3 { display: table; padding: .3rem 1.1rem; border-radius: 99px; background: {{ $accent }}; color: {{ $onAccent }}; font-size: 1.1rem; font-weight: 800; }
.t-seafood .logo { border-radius: 50%; }

.t-minimal header { text-align: left; }
.t-minimal .logo { margin-left: 0; box-shadow: none; padding: 0; border-radius: .5rem; background: transparent; }
.t-minimal .welcome { margin-left: 0; }
.t-minimal .menu-head { text-align: left; }
.t-minimal .group { background: transparent; padding: 0; border-radius: 0; }
.t-minimal .group h3 { font-size: .85rem; text-transform: uppercase; letter-spacing: .12em; padding-bottom: .5rem; margin-bottom: 0; border-bottom: 2px solid {{ $accent }}; }
.t-minimal.is-grid .group h3 { margin-bottom: .8rem; }
.t-minimal .it img { border-radius: .3rem; }
.t-minimal.is-grid .it img { border-radius: 0; }

@if ($print)
/* ── Paper ───────────────────────────────────────────────────────── */
/* The empty table head and foot repeat on every sheet: they are the top and bottom margins. */
.sheet { width: 100%; border-collapse: collapse; }
.sheet td { padding: 0; }
.sheet .gap { height: {{ $a5 ? 26 : 36 }}px; }
.wrap { max-width: none; padding: 0 {{ $a5 ? 28 : 44 }}px; }
.cover { height: {{ $a5 ? 150 : 210 }}px; }
.menu { margin-top: 1.2rem; }
.group { margin-bottom: 1rem; box-decoration-break: clone; -webkit-box-decoration-break: clone; }
.it, .menu-head { break-inside: avoid; }
.group h3, .menu-head { break-after: avoid; }
.it img { width: 3.6rem; height: 3.6rem; }
@unless ($grid || $a5)
.items { display: grid; grid-template-columns: 1fr 1fr; column-gap: 2rem; align-items: start; }
.it + .it { border-top: 0; }
.it { padding: .45rem 0; }
@endunless
.is-grid .items { grid-template-columns: repeat({{ $a5 ? 2 : 3 }}, 1fr); }
@endif
</style>
</head>
<body class="t-{{ $d['template'] }} {{ $grid ? 'is-grid' : 'is-list' }}">
<div class="bg">@if ($bgImage)<img src="{{ $bgImage }}" alt=""><i></i>@endif</div>
@if ($cover)<img class="cover" src="{{ $cover }}" alt="">@endif
<div class="wrap">
@if ($print)<table class="sheet"><thead><tr><td><div class="gap"></div></td></tr></thead><tfoot><tr><td><div class="gap"></div></td></tr></tfoot><tbody><tr><td>@endif
  <header class="{{ $logo ? 'has-logo' : '' }}">
    @if ($logo)<img class="logo" src="{{ $logo }}" alt="{{ $name }}">@endif
    @if ($d['header']['show_name'])<h1>{{ $name }}</h1>@endif
    @if ($d['header']['welcome'] !== '')<p class="welcome">{{ $d['header']['welcome'] }}</p>@endif
  </header>

  @if (! $print && $nav->count() > ($many ? 1 : 2))
  <nav aria-label="Categories">@foreach ($nav as $n)<a href="#{{ $n['id'] }}">{{ $n['name'] }}</a>@endforeach</nav>
  @endif

  @if ($notice)
  <div class="notice">
    <h2>{{ $notice['title'] }}</h2>
    @foreach ($notice['lines'] as $line)<p>{{ $line }}</p>@endforeach
  </div>
  @elseif ($empty)
  <div class="notice"><h2>There are no items on this menu yet.</h2></div>
  @endif

  @foreach ($sections as $i => $s)
  @continue($s['groups'] === [])
  <main class="menu" id="m{{ $i }}">
    @if ($s['title'])
    <div class="menu-head">
      <h2>{{ $s['title'] }}</h2>
      @if ($s['text'])<p>{{ $s['text'] }}</p>@endif
      @if ($s['when'])<p class="when">{{ $s['when'] }}</p>@endif
    </div>
    @endif
    @foreach ($s['groups'] as $j => $g)
    <section class="group" id="c{{ $i }}-{{ $j }}">
      @if ($g['name'])<h3>{{ $g['name'] }}</h3>@endif
      <ul class="items">
        @foreach ($g['items'] as $it)
        <li class="it{{ $it['sold'] ? ' sold' : '' }}">
          @if ($it['image'])<img src="{{ $it['image'] }}" alt=""{!! $mode === 'live' ? ' loading="lazy"' : '' !!}>@endif
          <div class="it-b">
            <div class="it-r"><span class="it-n">{{ $it['name'] }}</span><span class="it-d"></span>@if ($it['price'])<span class="it-p">{{ $it['price'] }}</span>@endif</div>
            @if ($it['text'] !== '')<p class="it-t">{{ $it['text'] }}</p>@endif
            @if ($it['tags'] || $it['sold'])
            <div class="tags">@if ($it['sold'])<span class="out">Sold out</span>@endif @foreach ($it['tags'] as $t)<span>{{ $t }}</span>@endforeach</div>
            @endif
          </div>
        </li>
        @endforeach
      </ul>
    </section>
    @endforeach
  </main>
  @endforeach

  @unless ($print)
  <footer class="foot">
    <p>&copy; {{ now()->year }} {{ $name }}. All rights reserved.</p>
    <p>Powered by <a href="https://zeebroo.com/" target="_blank" rel="noopener">Zeebroo</a></p>
  </footer>
  @endunless
@if ($print)</td></tr></tbody></table>@endif
</div>
</body>
</html>
