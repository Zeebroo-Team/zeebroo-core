@php
    /** @var \Modules\Business\Models\BusinessPublicPage $page */
    // Parts (header, hero, product card, footer) and their options; see BusinessPublicPage::PARTS
    $layout = $layout ?? \Modules\Business\Models\BusinessPublicPage::cleanLayout([], $template);
    // Part previews render one slice of the page: 'top' (header + hero), 'products' or 'footer'
    $only = $only ?? null;
    $primary = $page->primary_color ?: '#2563eb';
    $accent  = $page->accent_color ?: '#f59e0b';
    // Optional page background / text colours. Cards, muted text and lines are
    // derived from them so any pair stays readable on every template.
    $isDark = function (?string $hex): bool {
        $hex = ltrim((string) $hex, '#');
        if (strlen($hex) !== 6) return false;
        [$r, $g, $b] = array_map(fn ($i) => hexdec(substr($hex, $i, 2)), [0, 2, 4]);
        return (0.299 * $r + 0.587 * $g + 0.114 * $b) < 140;
    };
    // Dark designs: a near-black main colour would vanish on the dark page, so lighten it
    $pageIsDark = $page->background_color ? $isDark($page->background_color) : in_array($template, ['tech', 'bold', 'luxe', 'auto'], true);
    if ($pageIsDark) {
        $hex = ltrim($primary, '#');
        if (strlen($hex) === 6) {
            [$r, $g, $b] = array_map(fn ($i) => hexdec(substr($hex, $i, 2)), [0, 2, 4]);
            if ((0.299 * $r + 0.587 * $g + 0.114 * $b) < 70) {
                $primary = sprintf('#%02x%02x%02x', ...array_map(fn ($c) => (int) round($c * .3 + 255 * .7), [$r, $g, $b]));
            }
        }
    }
    // Readable text on top of the main / highlight colour
    $onPrimary = $isDark($primary) ? '#ffffff' : '#111111';
    $onAccent  = $isDark($accent) ? '#ffffff' : '#111111';
    $customVars = '';
    if ($page->background_color) {
        $dark = $isDark($page->background_color);
        $text = $page->text_color ?: ($dark ? '#f4f4f5' : '#111827');
        $customVars = "--bg:{$page->background_color};--text:{$text};"
            . '--card:color-mix(in srgb,#fff ' . ($dark ? '7' : '70') . "%,{$page->background_color});"
            . '--muted:color-mix(in srgb,var(--text) 62%,var(--bg));--line:color-mix(in srgb,var(--text) 14%,var(--bg));'
            . ($dark ? '--shadow:0 0 0 1px var(--line);' : '');
    } elseif ($page->text_color) {
        $customVars = "--text:{$page->text_color};--muted:color-mix(in srgb,var(--text) 62%,var(--bg));";
    }
    // Web fonts per design (Google Fonts)
    $fonts = [
        'studio'    => 'family=Inter:wght@400;500;600;700',
        'minimal'   => 'family=Inter:wght@400;500;600',
        'tech'      => 'family=Inter:wght@400;500;600&family=Space+Grotesk:wght@500;600;700&family=JetBrains+Mono:wght@400;500;600',
        'modern'    => 'family=Plus+Jakarta+Sans:wght@400;500;600;700;800',
        'elegant'   => 'family=Cormorant+Garamond:ital,wght@0,400;0,500;0,600;1,400;1,500&family=Jost:wght@300;400;500',
        'bold'      => 'family=Archivo:wght@400;500;700;800;900',
        'fresh'     => 'family=Nunito:wght@400;600;700;800;900',
        'catalog'   => 'family=Inter:wght@400;500;600;700',
        'luxe'      => 'family=Playfair+Display:ital,wght@0,400;0,500;1,400&family=Jost:wght@300;400;500',
        'organic'   => 'family=Fraunces:opsz,wght@9..144,400;9..144,500;9..144,600&family=DM+Sans:wght@400;500;700',
        'boutique'  => 'family=DM+Serif+Display:ital@0;1&family=DM+Sans:wght@400;500;700',
        'market'    => 'family=Poppins:wght@400;500;600;700;800',
        'editorial' => 'family=Instrument+Serif:ital@0;1&family=Inter:wght@400;500;600',
        'pharmacy'  => 'family=Nunito+Sans:wght@400;600;700;800',
        'hardware'  => 'family=Barlow:wght@400;500;600&family=Barlow+Condensed:wght@600;700;800',
        'mobile'    => 'family=Manrope:wght@400;500;600;700;800',
        'electro'   => 'family=Inter:wght@400;500;600;700;800',
        'bistro'    => 'family=Lora:ital,wght@0,500;0,600;1,500;1,600&family=Work+Sans:wght@400;500;600',
        'auto'      => 'family=Rajdhani:wght@500;600;700&family=Inter:wght@400;500;600',
    ][$template] ?? null;
    // Thumbnail mode (editor previews): no map, scripts or floating buttons
    $thumb = $thumb ?? false;
    $money = function ($v) use ($currency) {
        $n = number_format((float) $v, 2);
        if (! $currency['code']) return $n;
        return $currency['position'] === 'before' ? $currency['code'] . ' ' . $n : $n . ' ' . $currency['code'];
    };
    $fmtDate = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('j M Y') : null;
    $waDigits = $page->whatsapp ? preg_replace('/\D+/', '', $page->whatsapp) : null;
    $waHref   = $waDigits ? "https://wa.me/{$waDigits}" : null;
    $telHref  = $page->phone ? 'tel:' . preg_replace('/[^\d+]/', '', $page->phone) : null;
    $social = array_filter((array) ($page->social_links ?? []));
    $socialIcons = ['facebook' => 'fa-facebook-f', 'instagram' => 'fa-instagram', 'tiktok' => 'fa-tiktok', 'youtube' => 'fa-youtube', 'x' => 'fa-x-twitter', 'linkedin' => 'fa-linkedin-in'];
    $title = $page->seo_title ?: $page->title;
    $desc  = $page->seo_description ?: ($page->tagline ?: \Illuminate\Support\Str::limit($aboutText, 160));
    $initial = mb_strtoupper(mb_substr((string) $page->title, 0, 1)) ?: '?';

    // Order button on a product: a WhatsApp message naming the product, or a call
    $orderLink = function (string $name, ?string $price) use ($waDigits, $telHref, $page, $layout) {
        if (! $layout['card_button']) return null;
        if ($waDigits) {
            $msg = "Hi {$page->title}, I would like to order: {$name}" . ($price ? " ({$price})" : '');
            return ['href' => "https://wa.me/{$waDigits}?text=" . rawurlencode($msg), 'icon' => 'fa-brands fa-whatsapp', 'label' => 'Order', 'blank' => true];
        }
        return $telHref ? ['href' => $telHref, 'icon' => 'fa fa-phone', 'label' => 'Call to order', 'blank' => false] : null;
    };

    $navLabels = ['banners' => 'Offers', 'campaigns' => 'Campaigns', 'discounts' => 'Deals', 'products' => 'Products', 'about' => 'About', 'hours' => 'Hours', 'contact' => 'Contact', 'map' => 'Location'];
    $filled = [
        'banners'   => count($banners) > 0,
        'campaigns' => count($campaigns) > 0,
        'discounts' => count($discounts) > 0,
        'products'  => count($products) > 0,
        'about'     => filled($aboutHtml),
        'hours'     => filled($hoursHtml),
        'contact'   => $page->phone || $page->email || $page->whatsapp || $page->address || $social,
        'map'       => (bool) $mapEmbed,
    ];
    $shown = array_values(array_filter($sections, fn ($k) => $filled[$k] ?? false));
    // Thumbnails render only the first blocks but keep the full menu, like the real page
    $navShown = isset($navSections) ? array_values(array_filter($navSections, fn ($k) => $filled[$k] ?? false)) : $shown;
    $navLinks = array_map(fn ($k) => ['#' . $k, $navLabels[$k]], array_slice($navShown, 0, 6));
    // Hours and contact sit side by side when both show one after the other.
    $paired = false;
    $cardCls = "cards cards-{$layout['card']} shape-{$layout['card_shape']} mcols-{$layout['card_cols']}";
    $abar = ! $only && $layout['mobile_bar'] && ($telHref || $waHref || $mapOpen);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>{{ $title }}</title>
@if ($desc)<meta name="description" content="{{ $desc }}">@endif
@if ($isPreview)<meta name="robots" content="noindex">@endif
<meta name="theme-color" content="{{ $primary }}">
<meta property="og:title" content="{{ $title }}">
@if ($desc)<meta property="og:description" content="{{ $desc }}">@endif
@if ($page->background_url ?: $page->logo_url)<meta property="og:image" content="{{ $page->background_url ?: $page->logo_url }}">@endif
@if ($page->logo_url)<link rel="icon" href="{{ $page->logo_url }}">@endif
@if ($fonts)
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?{{ $fonts }}&display=swap">
@endif
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
@include('business::public-page.styles')
</style>
</head>
<body class="tpl-{{ $template }}{{ $abar ? ' has-abar' : '' }}{{ $only ? ' only-' . $only : '' }}"@if ($customVars) style="{{ $customVars }}"@endif>

@if ($isPreview)
  <div class="preview-bar"><b>Preview</b> - {{ $page->is_published ? 'this is how your live page looks.' : 'your page is not published yet, so only you can see this.' }}</div>
@endif

@if (! $only || $only === 'top')
  @include('business::public-page.header')
  @include('business::public-page.hero')
@endif

@if (! $only || $only === 'products')
<main class="wrap" id="main">
@foreach ($shown as $i => $key)
  @if ($key === 'banners')
    <section class="blk banners" id="banners">
      <div class="b-track" id="b-track">
        @foreach ($banners as $bi => $b)
          @if (! empty($b['button_link']))
            <a class="banner" href="{{ $b['button_link'] }}" target="_blank" rel="noopener"><img src="{{ $b['image_url'] }}" alt="{{ $page->title }} offer {{ $bi + 1 }}" loading="{{ $bi === 0 ? 'eager' : 'lazy' }}"></a>
          @else
            <div class="banner"><img src="{{ $b['image_url'] }}" alt="{{ $page->title }} offer {{ $bi + 1 }}" loading="{{ $bi === 0 ? 'eager' : 'lazy' }}"></div>
          @endif
        @endforeach
      </div>
      @if (count($banners) > 1)
        <div class="b-dots" id="b-dots">@foreach ($banners as $bi => $b)<button type="button" aria-label="Banner {{ $bi + 1 }}" class="{{ $bi === 0 ? 'on' : '' }}"></button>@endforeach</div>
      @endif
    </section>

  @elseif ($key === 'campaigns')
    <section class="blk" id="campaigns">
      <div class="sec-head"><div><span class="eyebrow">Limited time</span><h2>Sale campaigns</h2><div class="sub">Offers running right now</div></div></div>
      <div class="camps">
        @foreach ($campaigns as $c)
          <article class="card camp">
            <div class="cimg">@if ($c['image_url'])<img src="{{ $c['image_url'] }}" alt="{{ $c['name'] }}">@else<i class="fa fa-bullhorn"></i>@endif</div>
            <div class="cbd">
              @if ($c['label'])<span class="pill">{{ $c['label'] }} on everything</span>@elseif ($c['item_count'])<span class="pill">{{ $c['item_count'] }} products on offer</span>@endif
              <h3>{{ $c['name'] }}</h3>
              @if ($c['description'])<div class="muted">{{ $c['description'] }}</div>@endif
              @if ($c['ends_at'])<div class="muted"><i class="fa fa-clock"></i> Ends {{ $fmtDate($c['ends_at']) }}</div>@endif
              @if ($c['items'])
                <div class="items">
                  @foreach ($c['items'] as $it)
                    <div class="citem">
                      @if ($it['image_url'])<img src="{{ $it['image_url'] }}" alt="">@else<span class="ci"><i class="fa fa-box"></i></span>@endif
                      <div style="min-width:0"><div class="n">{{ $it['name'] }}</div>
                        <div class="pr"><b>{{ $money($it['sale_price']) }}</b>@if ($it['sale_price'] < $it['price'])<s>{{ $money($it['price']) }}</s>@endif</div></div>
                    </div>
                  @endforeach
                </div>
              @endif
            </div>
          </article>
        @endforeach
      </div>
    </section>

  @elseif ($key === 'discounts')
    <section class="blk" id="discounts">
      <div class="sec-head"><div><span class="eyebrow">Deals</span><h2>Hot deals</h2><div class="sub">Products on discount right now</div></div></div>
      <div class="{{ $cardCls }}">
        @foreach ($discounts as $d)
          @include('business::public-page.product-card', ['item' => [
              'name'  => $d['product'],
              'desc'  => $d['ends_at'] ? 'Until ' . $fmtDate($d['ends_at']) : null,
              'image' => $d['image_url'],
              'icon'  => 'fa-tag',
              'badge' => $d['label'],
              'oos'   => false,
              'price' => $money($d['sale_price']),
              'was'   => $d['sale_price'] < $d['price'] ? $money($d['price']) : null,
          ]])
        @endforeach
      </div>
    </section>

  @elseif ($key === 'products')
    <section class="blk" id="products">
      <div class="sec-head"><div><span class="eyebrow">Shop</span><h2>Our products</h2><div class="sub">A few things we think you will love</div></div></div>
      <div class="{{ $cardCls }}">
        @foreach ($products as $p)
          @include('business::public-page.product-card', ['item' => [
              'name'  => $p['name'],
              'desc'  => $p['description'],
              'image' => $p['image_url'],
              'icon'  => 'fa-box-open',
              'badge' => $p['discount_label'],
              'oos'   => ! $p['in_stock'] && ! $p['has_variants'],
              'price' => $p['sale_price'] !== null ? $money($p['sale_price']) : ($p['has_variants'] ? 'From ' : '') . $money($p['price']),
              'was'   => $p['sale_price'] !== null ? $money($p['price']) : null,
          ]])
        @endforeach
      </div>
    </section>

  @elseif ($key === 'about')
    <section class="blk" id="about">
      <div class="sec-head"><div><span class="eyebrow">Our story</span><h2>About us</h2></div></div>
      <div class="card about rich">{!! $aboutHtml !!}</div>
    </section>

  @elseif (($key === 'hours' || $key === 'contact') && ! $paired)
    @php
        $next = $shown[$i + 1] ?? null;
        $pair = ($key === 'hours' && $next === 'contact') || ($key === 'contact' && $next === 'hours');
        $paired = $pair;
        $blocks = $pair ? [$key, $next] : [$key];
    @endphp
    <section class="blk" id="{{ $key }}">
      @if ($pair)<span id="{{ $next }}"></span>@endif
      <div class="sec-head"><div><span class="eyebrow">{{ $pair ? 'Visit' : ($key === 'hours' ? 'Hours' : 'Get in touch') }}</span><h2>{{ $pair ? 'Visit us' : ($key === 'hours' ? 'Opening hours' : 'Contact us') }}</h2></div></div>
      <div class="{{ $pair ? 'two' : '' }}">
        @foreach ($blocks as $blk)
          @if ($blk === 'hours')
            <div class="card info"><h3><i class="fa fa-clock"></i> Opening hours</h3><div class="hours rich">{!! $hoursHtml !!}</div></div>
          @else
            <div class="card info"><h3><i class="fa fa-address-card"></i> Contact us</h3>
              <ul class="clist">
                @if ($page->phone)<li><i class="fa fa-phone"></i><a href="{{ $telHref }}">{{ $page->phone }}</a></li>@endif
                @if ($page->whatsapp)<li><i class="fa-brands fa-whatsapp"></i><a href="{{ $waHref }}" target="_blank" rel="noopener">{{ $page->whatsapp }}</a></li>@endif
                @if ($page->email)<li><i class="fa fa-envelope"></i><a href="mailto:{{ $page->email }}">{{ $page->email }}</a></li>@endif
                @if ($page->address)<li><i class="fa fa-location-dot"></i>@if ($mapOpen)<a href="{{ $mapOpen }}" target="_blank" rel="noopener">{{ $page->address }}</a>@else<span>{{ $page->address }}</span>@endif</li>@endif
                @if ($page->website)<li><i class="fa fa-globe"></i><a href="{{ $page->website }}" target="_blank" rel="noopener">{{ preg_replace('#^https?://#', '', $page->website) }}</a></li>@endif
              </ul>
              @if ($social)
                <div class="social">@foreach ($social as $net => $url)<a href="{{ $url }}" target="_blank" rel="noopener" aria-label="{{ ucfirst($net) }}"><i class="fa-brands {{ $socialIcons[$net] ?? 'fa-link' }}"></i></a>@endforeach</div>
              @endif
            </div>
          @endif
        @endforeach
      </div>
    </section>

  @elseif ($key === 'map')
    <section class="blk" id="map">
      <div class="sec-head"><div><span class="eyebrow">Location</span><h2>Find us</h2>@if ($page->address)<div class="sub">{{ $page->address }}</div>@endif</div></div>
      <div class="card map">
        @if ($thumb)<div class="map-ph"><i class="fa fa-map-location-dot"></i></div>@else<iframe src="{{ $mapEmbed }}" loading="lazy" referrerpolicy="no-referrer-when-downgrade" title="Map"></iframe>@endif
        @if ($mapOpen)
          <div class="mbar"><span><i class="fa fa-location-dot" style="color:var(--p)"></i> {{ $page->title }}</span>
            <a class="btn btn-p" href="{{ $mapOpen }}" target="_blank" rel="noopener"><i class="fa fa-diamond-turn-right"></i> Open in Google Maps</a></div>
        @endif
      </div>
    </section>
  @endif
@endforeach

@if (! $shown)
  <section class="blk"><div class="card about" style="text-align:center;color:var(--muted)">More details coming soon.</div></section>
@endif
</main>
@endif

@if (! $only || $only === 'footer')
  @include('business::public-page.footer')
@endif

@if ($abar)
  <nav class="abar" aria-label="Quick actions">
    @if ($telHref)<a class="call" href="{{ $telHref }}"><i class="fa fa-phone"></i> Call</a>@endif
    @if ($waHref)<a class="wa" href="{{ $waHref }}" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i> WhatsApp</a>@endif
    @if ($mapOpen)<a href="{{ $mapOpen }}" target="_blank" rel="noopener"><i class="fa fa-diamond-turn-right"></i> Directions</a>@endif
  </nav>
@endif

@if ($waDigits && ! $thumb)
  <a class="fab" href="{{ $waHref }}" target="_blank" rel="noopener" aria-label="Chat on WhatsApp"><i class="fa-brands fa-whatsapp"></i></a>
@endif

@unless ($thumb)
<script>
(function () {
  // Close the phone menu after a link is tapped
  var toggle = document.getElementById('nav-t');
  document.querySelectorAll('.hdr-nav a').forEach(function (a) { a.addEventListener('click', function () { if (toggle) toggle.checked = false; }); });

  var track = document.getElementById('b-track'), dots = document.getElementById('b-dots');
  if (!track || !dots) return;
  var btns = dots.querySelectorAll('button'), n = btns.length, cur = 0, timer;
  function go(i) { cur = (i + n) % n; track.scrollTo({ left: track.clientWidth * cur + 16 * cur, behavior: 'smooth' }); }
  function mark() { cur = Math.round(track.scrollLeft / (track.clientWidth + 16)); btns.forEach(function (b, i) { b.classList.toggle('on', i === cur); }); }
  function auto() { clearInterval(timer); timer = setInterval(function () { go(cur + 1); }, 5000); }
  btns.forEach(function (b, i) { b.addEventListener('click', function () { go(i); auto(); }); });
  track.addEventListener('scroll', function () { window.requestAnimationFrame(mark); });
  auto();
})();
</script>
@endunless
</body>
</html>
