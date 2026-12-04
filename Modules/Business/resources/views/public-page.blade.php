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
    $pageIsDark = $page->background_color ? $isDark($page->background_color) : in_array($template, ['tech', 'bold', 'luxe', 'auto', 'cellar'], true);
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
        'chic'      => 'family=Old+Standard+TT:ital,wght@0,400;0,700;1,400;1,700&family=Mulish:wght@400;500;600;700',
        'agency'    => 'family=Rubik:wght@300;400;500;600;700;800',
        'kids'      => 'family=Lexend:wght@400;500;600;700;800',
        'interior'  => 'family=Saira+Condensed:wght@500;600;700&family=Poppins:wght@400;500;600',
        'handmade'  => 'family=Poppins:wght@400;500;600;700;800',
        'cellar'    => 'family=Cormorant+Garamond:ital,wght@0,500;0,600;1,400;1,500&family=Josefin+Sans:wght@100;300;400;600',
        'gallery'   => 'family=Montserrat:wght@400;500;600;700&family=Lora:ital@1',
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

    $navLabels = ['banners' => 'Offers', 'campaigns' => 'Campaigns', 'discounts' => 'Deals', 'products' => 'Products', 'about' => 'About', 'hours' => 'Hours', 'contact' => 'Contact', 'map' => 'Location', 'loyalty' => 'Member prices'];
    // Signed-in customer and their member (loyalty) prices - empty for visitors, previews and thumbnails
    $customer = $customer ?? null;
    $loyalty  = $loyalty ?? [];
    $account  = $account ?? null;
    $filled = [
        'banners'   => count($banners) > 0,
        'campaigns' => count($campaigns) > 0,
        'discounts' => count($discounts) > 0,
        'products'  => count($products) > 0,
        'about'     => filled($aboutHtml),
        'hours'     => filled($hoursHtml),
        'contact'   => $page->phone || $page->email || $page->whatsapp || $page->address || $social,
        'map'       => (bool) $mapEmbed,
        'loyalty'   => count($loyalty) > 0,
    ];
    $shown = array_values(array_filter($sections, fn ($k) => $filled[$k] ?? false));
    // Thumbnails render only the first blocks but keep the full menu, like the real page
    $navShown = isset($navSections) ? array_values(array_filter($navSections, fn ($k) => $filled[$k] ?? false)) : $shown;
    $navLinks = array_map(fn ($k) => ['#' . $k, $navLabels[$k]], array_slice($navShown, 0, 6));
    // Hours and contact sit side by side when both show one after the other.
    $paired = false;
    $cardCls = "cards cards-{$layout['card']} shape-{$layout['card_shape']} mcols-{$layout['card_cols']}";
    // Deals use the same cards, laid out as a grid, a swipe row or a spotlight
    $dealCls = $cardCls . ($layout['deals'] !== 'grid' ? " deals-{$layout['deals']}" : '');
    $socialLinks = function (string $cls = 'social') use ($social, $socialIcons) {
        $out = '';
        foreach ($social as $net => $url) {
            $out .= '<a href="' . e($url) . '" target="_blank" rel="noopener" aria-label="' . e(ucfirst($net)) . '"><i class="fa-brands ' . e($socialIcons[$net] ?? 'fa-link') . '"></i></a>';
        }
        return $out ? '<div class="' . $cls . '">' . $out . '</div>' : '';
    };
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

@if (! $only || $only === 'top' || $only === 'account')
  @include('business::public-page.header')
  @include('business::public-page.hero')
@endif

@if (! $only || $only === 'products')
<main class="wrap" id="main">
@foreach ($shown as $i => $key)
  @if ($key === 'banners')
    <section class="blk banners bn-{{ $layout['banners'] }}" id="banners">
      <div class="b-stage">
      <div class="b-track" @if ($layout['banners'] !== 'grid') id="b-track" @endif>
        @foreach ($banners as $bi => $b)
          @if (! empty($b['button_link']))
            <a class="banner" href="{{ $b['button_link'] }}" target="_blank" rel="noopener"><img src="{{ $b['image_url'] }}" alt="{{ $page->title }} offer {{ $bi + 1 }}" loading="{{ $bi === 0 ? 'eager' : 'lazy' }}"></a>
          @else
            <div class="banner"><img src="{{ $b['image_url'] }}" alt="{{ $page->title }} offer {{ $bi + 1 }}" loading="{{ $bi === 0 ? 'eager' : 'lazy' }}"></div>
          @endif
        @endforeach
      </div>
      @if (count($banners) > 1 && $layout['banners'] === 'peek')
        <button type="button" class="b-arrow b-prev" id="b-prev" aria-label="Previous banner"><i class="fa fa-chevron-left"></i></button>
        <button type="button" class="b-arrow b-next" id="b-next" aria-label="Next banner"><i class="fa fa-chevron-right"></i></button>
      @endif
      </div>
      @if (count($banners) > 1 && $layout['banners'] !== 'grid')
        <div class="b-dots" id="b-dots">@foreach ($banners as $bi => $b)<button type="button" aria-label="Banner {{ $bi + 1 }}" class="{{ $bi === 0 ? 'on' : '' }}"></button>@endforeach</div>
      @endif
    </section>

  @elseif ($key === 'campaigns')
    <section class="blk" id="campaigns">
      <div class="sec-head"><div><span class="eyebrow">Limited time</span><h2>Sale campaigns</h2><div class="sub">Offers running right now</div></div></div>
      <div class="camps cp-{{ $layout['campaigns'] }}">
        @foreach ($campaigns as $c)
          <article class="card camp{{ $c['image_url'] ? ' has-img' : '' }}">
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
      <div class="{{ $dealCls }}">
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
          @php
              // Products with variants: the card shows the lowest price ("From ..." when prices differ)
              // and one chip per variant; picking a chip shows that variant's price, photo and order link.
              $vars = $p['variants'] ?? [];
              $from = $vars
                  ? (count(array_unique(array_map(fn ($v) => (float) ($v['sale_price'] ?? $v['price']), $vars))) > 1 ? 'From ' : '')
                  : ($p['has_variants'] ? 'From ' : '');
          @endphp
          @include('business::public-page.product-card', ['item' => [
              'name'  => $p['name'],
              'desc'  => $p['description'],
              'image' => $p['image_url'],
              'icon'  => 'fa-box-open',
              'badge' => $p['discount_label'],
              'oos'   => ! $p['in_stock'] && ! ($p['has_variants'] && ! $vars),
              'price' => $from . $money($p['sale_price'] ?? $p['price']),
              'was'   => $p['sale_price'] !== null ? $money($p['price']) : null,
              'variants' => array_map(fn ($v) => [
                  'label' => $v['label'],
                  'price' => $money($v['sale_price'] ?? $v['price']),
                  'was'   => $v['sale_price'] !== null ? $money($v['price']) : null,
                  'oos'   => ! $v['in_stock'],
                  'image' => $v['image_url'] ?: $p['image_url'],
                  'opts'  => array_values($v['options'] ?? []),
              ], $vars),
              'groups' => $p['option_groups'] ?? [],
          ]])
        @endforeach
      </div>
    </section>

  @elseif ($key === 'loyalty')
    {{-- Member prices: only customers signed in on the page see this block --}}
    <section class="blk loyalty-blk" id="loyalty">
      <div class="sec-head"><div><span class="eyebrow"><i class="fa fa-crown"></i> Members only</span><h2>Your member prices</h2><div class="sub">Special prices for you, {{ \Illuminate\Support\Str::of($customer?->name)->trim()->explode(' ')->first() }}. Show your phone number at the counter.</div></div></div>
      <div class="{{ $cardCls }}">
        @foreach ($loyalty as $p)
          @include('business::public-page.product-card', ['item' => [
              'name'  => $p['name'],
              'desc'  => $p['description'],
              'image' => $p['image_url'],
              'icon'  => 'fa-crown',
              'badge' => $p['label'],
              'oos'   => ! $p['in_stock'] && ! $p['has_variants'],
              'price' => $p['is_free'] ? 'Free' : ($p['has_variants'] ? 'From ' : '') . $money($p['member_price']),
              'was'   => $p['member_price'] < $p['price'] ? $money($p['price']) : null,          ]])
        @endforeach
      </div>
    </section>

  @elseif ($key === 'about')
    <section class="blk ab-{{ $layout['about'] }}" id="about">
      <div class="sec-head"><div><span class="eyebrow">Our story</span><h2>About us</h2></div></div>
      @if ($layout['about'] === 'split')
        <div class="about-split">
          <div class="about-side">
            @if ($page->background_url)<img src="{{ $page->background_url }}" alt="{{ $page->title }}" loading="lazy">
            @else<span class="hero-brand">@if ($page->logo_url)<img src="{{ $page->logo_url }}" alt="{{ $page->title }} logo">@else{{ $initial }}@endif</span>@endif
          </div>
          <div class="card about rich">{!! $aboutHtml !!}</div>
        </div>
      @elseif ($layout['about'] === 'quote')
        <figure class="about-quote">
          <i class="fa fa-quote-left" aria-hidden="true"></i>
          <div class="rich">{!! $aboutHtml !!}</div>
          <figcaption>- {{ $page->title }}</figcaption>
        </figure>
      @elseif ($layout['about'] === 'band')
        <div class="about-band">
          <span class="about-badge">@if ($page->logo_url)<img src="{{ $page->logo_url }}" alt="{{ $page->title }} logo">@else{{ $initial }}@endif</span>
          <div class="rich">{!! $aboutHtml !!}</div>
        </div>
      @elseif ($layout['about'] === 'backdrop')
        <div class="about-backdrop">
          @if ($page->background_url)<img src="{{ $page->background_url }}" alt="" loading="lazy">@endif
          <div class="card about rich">{!! $aboutHtml !!}</div>
        </div>
      @elseif ($layout['about'] === 'magazine')
        <article class="about-mag">
          <div class="about-mag-pic">
            @if ($page->background_url)<img src="{{ $page->background_url }}" alt="{{ $page->title }}" loading="lazy">
            @else<span class="hero-brand">@if ($page->logo_url)<img src="{{ $page->logo_url }}" alt="{{ $page->title }} logo">@else{{ $initial }}@endif</span>@endif
          </div>
          <div class="rich">{!! $aboutHtml !!}</div>
        </article>
      @elseif ($layout['about'] === 'editorial')
        <div class="about-ed">
          <div class="about-ed-title">
            <span class="about-badge">@if ($page->logo_url)<img src="{{ $page->logo_url }}" alt="{{ $page->title }} logo">@else{{ $initial }}@endif</span>
            <h3>{{ $page->title }}</h3>
          </div>
          <div class="rich">{!! $aboutHtml !!}</div>
        </div>
      @elseif ($layout['about'] === 'plain')
        <div class="about-plain rich">{!! $aboutHtml !!}</div>
      @else
        <div class="card about rich">{!! $aboutHtml !!}</div>
      @endif
    </section>

  @elseif (($key === 'hours' || $key === 'contact') && ! $paired)
    @php
        $next = $shown[$i + 1] ?? null;
        $pair = ($key === 'hours' && $next === 'contact') || ($key === 'contact' && $next === 'hours');
        $paired = $pair;
        $blocks = $pair ? [$key, $next] : [$key];
    @endphp
    @php
        $cv = $layout['contact'];
        $withHours = in_array('hours', $blocks, true);
        $withContact = in_array('contact', $blocks, true);
    @endphp
    <section class="blk ct-{{ $cv }}" id="{{ $key }}">
      @if ($pair)<span id="{{ $next }}"></span>@endif
      <div class="sec-head"><div><span class="eyebrow">{{ $pair ? 'Visit' : ($key === 'hours' ? 'Hours' : 'Get in touch') }}</span><h2>{{ $pair ? 'Visit us' : ($key === 'hours' ? 'Opening hours' : 'Contact us') }}</h2></div></div>
      @if ($cv === 'tiles')
        @if ($withContact)
          <div class="ct-tiles">
            @if ($telHref)<a class="ct-tile" href="{{ $telHref }}"><i class="fa fa-phone"></i><span><b>Call us</b><small>{{ $page->phone }}</small></span></a>@endif
            @if ($waHref)<a class="ct-tile is-wa" href="{{ $waHref }}" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i><span><b>WhatsApp</b><small>{{ $page->whatsapp }}</small></span></a>@endif
            @if ($page->email)<a class="ct-tile" href="mailto:{{ $page->email }}"><i class="fa fa-envelope"></i><span><b>Email</b><small>{{ $page->email }}</small></span></a>@endif
            @if ($page->address || $mapOpen)
              <a class="ct-tile" @if ($mapOpen) href="{{ $mapOpen }}" target="_blank" rel="noopener" @endif><i class="fa fa-location-dot"></i><span><b>Visit us</b><small>{{ $page->address ?: 'Open in Google Maps' }}</small></span></a>
            @endif
            @if ($page->website)<a class="ct-tile" href="{{ $page->website }}" target="_blank" rel="noopener"><i class="fa fa-globe"></i><span><b>Website</b><small>{{ preg_replace('#^https?://#', '', $page->website) }}</small></span></a>@endif
          </div>
        @endif
        @if ($withHours || ($withContact && $social))
          <div class="ct-under">
            @if ($withHours)<div class="card info"><h3><i class="fa fa-clock"></i> Opening hours</h3><div class="hours rich">{!! $hoursHtml !!}</div></div>@endif
            @if ($withContact && $social)<div class="card info"><h3><i class="fa fa-heart"></i> Follow us</h3>{!! $socialLinks() !!}</div>@endif
          </div>
        @endif
      @elseif ($cv === 'panel')
        <div class="ct-panel{{ $pair ? '' : ' one' }}">
          @if ($withContact)
            <div>
              <h3><i class="fa fa-address-card"></i> Contact us</h3>
              <ul class="clist">
                @if ($page->phone)<li><i class="fa fa-phone"></i><a href="{{ $telHref }}">{{ $page->phone }}</a></li>@endif
                @if ($page->whatsapp)<li><i class="fa-brands fa-whatsapp"></i><a href="{{ $waHref }}" target="_blank" rel="noopener">{{ $page->whatsapp }}</a></li>@endif
                @if ($page->email)<li><i class="fa fa-envelope"></i><a href="mailto:{{ $page->email }}">{{ $page->email }}</a></li>@endif
                @if ($page->address)<li><i class="fa fa-location-dot"></i>@if ($mapOpen)<a href="{{ $mapOpen }}" target="_blank" rel="noopener">{{ $page->address }}</a>@else<span>{{ $page->address }}</span>@endif</li>@endif
                @if ($page->website)<li><i class="fa fa-globe"></i><a href="{{ $page->website }}" target="_blank" rel="noopener">{{ preg_replace('#^https?://#', '', $page->website) }}</a></li>@endif
              </ul>
              {!! $socialLinks() !!}
            </div>
          @endif
          @if ($withHours)
            <div><h3><i class="fa fa-clock"></i> Opening hours</h3><div class="hours rich">{!! $hoursHtml !!}</div></div>
          @endif
        </div>
      @else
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
      @endif
    </section>

  @elseif ($key === 'map')
    @php $mv = $layout['map']; @endphp
    <section class="blk mp-{{ $mv }}" id="map">
      <div class="sec-head"><div><span class="eyebrow">Location</span><h2>Find us</h2>@if ($page->address && $mv !== 'split')<div class="sub">{{ $page->address }}</div>@endif</div></div>
      @php
          $mapFrame = $thumb ? '<div class="map-ph"><i class="fa fa-map-location-dot"></i></div>'
              : '<iframe src="' . e($mapEmbed) . '" loading="lazy" referrerpolicy="no-referrer-when-downgrade" title="Map"></iframe>';
      @endphp
      @if ($mv === 'split')
        <div class="map-split">
          <div class="card map">{!! $mapFrame !!}</div>
          <div class="card info map-info">
            <h3><i class="fa fa-location-dot"></i> {{ $page->title }}</h3>
            <ul class="clist">
              @if ($page->address)<li><i class="fa fa-map-pin"></i><span>{{ $page->address }}</span></li>@endif
              @if ($page->phone)<li><i class="fa fa-phone"></i><a href="{{ $telHref }}">{{ $page->phone }}</a></li>@endif
              @if ($page->email)<li><i class="fa fa-envelope"></i><a href="mailto:{{ $page->email }}">{{ $page->email }}</a></li>@endif
            </ul>
            @if ($hoursHtml)<div class="map-hours"><b><i class="fa fa-clock"></i> Opening hours</b><div class="hours rich">{!! $hoursHtml !!}</div></div>@endif
            @if ($mapOpen)<a class="btn btn-p" href="{{ $mapOpen }}" target="_blank" rel="noopener"><i class="fa fa-diamond-turn-right"></i> Get directions</a>@endif
          </div>
        </div>
      @else
        <div class="card map">
          {!! $mapFrame !!}
          @if ($mapOpen)
            <div class="mbar"><span><i class="fa fa-location-dot" style="color:var(--p)"></i> {{ $page->title }}</span>
              <a class="btn btn-p" href="{{ $mapOpen }}" target="_blank" rel="noopener"><i class="fa fa-diamond-turn-right"></i> Open in Google Maps</a></div>
          @endif
        </div>
      @endif
    </section>
  @endif
@endforeach

@if (! $shown)
  <section class="blk"><div class="card about" style="text-align:center;color:var(--muted)">More details coming soon.</div></section>
@endif
</main>
@endif

@if ($only === 'footer')
  {{-- Footer previews: a hint of page content above, so the footer reads as the bottom of a page --}}
  <div class="only-ph" aria-hidden="true"><div class="wrap"><i></i><i></i><i></i></div></div>
@endif
@if (! $only || $only === 'footer')
  @include('business::public-page.footer')
@endif

@if (($account !== null && ! $only && ! $thumb) || $only === 'account' || ($pageDemo ?? false))
  {{-- Editor page preview ($pageDemo): the window starts closed and opens from the header button --}}
  @include('business::public-page.account', ['acctPreview' => $only === 'account' || ($pageDemo ?? false), 'acctOpen' => $only === 'account'])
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
  document.documentElement.classList.add('js');
  // Close the phone menu after a link is tapped
  var toggle = document.getElementById('nav-t');
  document.querySelectorAll('.hdr-nav a').forEach(function (a) { a.addEventListener('click', function () { if (toggle) toggle.checked = false; }); });

  // "Over photo" header: see-through on the hero, solid once the page scrolls past the top
  var overHdr = document.querySelector('.site-hdr.hdr-overlay.is-sticky');
  if (overHdr) {
    var syncHdr = function () { overHdr.classList.toggle('is-scrolled', window.scrollY > 24); };
    window.addEventListener('scroll', syncHdr, { passive: true });
    syncHdr();
  }

  // Account window (#account): Esc closes it; it opens from the header button
  // (and with no JavaScript through the :target rule in the styles).
  var acct = document.getElementById('account');
  if (acct) {
    var closeAcct = function () { if (location.hash === '#account') history.replaceState(null, '', location.pathname + location.search); acct.classList.remove('open'); };
    var syncAcct = function () { acct.classList.toggle('open', location.hash === '#account'); document.body.classList.toggle('acct-lock', location.hash === '#account'); };
    window.addEventListener('hashchange', syncAcct);
    syncAcct();
    acct.querySelectorAll('[data-acct-close]').forEach(function (b) { b.addEventListener('click', function (e) { e.preventDefault(); closeAcct(); syncAcct(); }); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && acct.classList.contains('open')) { closeAcct(); syncAcct(); } });
    acct.querySelectorAll('[data-acct-pw]').forEach(function (b) {
      b.addEventListener('click', function () {
        var inp = b.parentNode.querySelector('input');
        inp.type = inp.type === 'password' ? 'text' : 'password';
        b.querySelector('i').className = inp.type === 'password' ? 'fa fa-eye' : 'fa fa-eye-slash';
      });
    });
  }

  // Variant choices: "Choose options" on a card opens a panel over it. With one row per
  // attribute (Color, Size) the customer picks a value in each row; values with nothing
  // in stock for the current picks are crossed out. A full pick shows that variant's
  // price and photo, and the panel's Order button names it in the message.
  // On phones the panel moves to <body> and opens as a sheet from the bottom of the screen.
  var openPanel = null, scrim = null, phone = window.matchMedia('(max-width: 860px)');
  function closePanel() {
    if (!openPanel) return;
    var p = openPanel; openPanel = null;
    p.classList.remove('open');
    if (p._choose) p._choose.setAttribute('aria-expanded', 'false');
    if (scrim) scrim.classList.remove('open');
    document.body.classList.remove('pc-lock');
    setTimeout(function () {
      if (p.classList.contains('open')) return;
      p.hidden = true;
      if (p.classList.contains('sheet')) { p.classList.remove('sheet'); p._card.appendChild(p); }
      if (scrim && !openPanel) scrim.hidden = true;
    }, 230);
  }
  function openPanelFor(p) {
    closePanel();
    if (phone.matches) {
      if (!scrim) { scrim = document.createElement('div'); scrim.className = 'pc-scrim'; scrim.hidden = true; scrim.addEventListener('click', closePanel); document.body.appendChild(scrim); }
      scrim.hidden = false;
      p.classList.add('sheet');
      document.body.appendChild(p);
      document.body.classList.add('pc-lock');
    }
    p.hidden = false;
    void p.offsetWidth;
    p.classList.add('open');
    if (scrim && phone.matches) scrim.classList.add('open');
    p._choose.setAttribute('aria-expanded', 'true');
    openPanel = p;
    var first = p.querySelector('.pc-var:not(.oos)'); if (first) first.focus({ preventScroll: true });
  }
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closePanel(); });
  document.addEventListener('click', function (e) { if (openPanel && !e.target.closest('.pcard.has-vars, .pc-panel, .pc-scrim')) closePanel(); });

  document.querySelectorAll('.pcard.has-vars').forEach(function (card) {
    var vars = []; try { vars = JSON.parse(card.getAttribute('data-vars') || '[]'); } catch (e) {}
    var panel = card.querySelector('.pc-panel'), choose = card.querySelector('.pc-choose');
    if (!panel || !choose) return;
    var priceEl = panel.querySelector('.pc-panel-price'), img = card.querySelector('.pc-img img'), btn = panel.querySelector('.pc-order');
    var label = btn.querySelector('span');
    var base = { price: priceEl.innerHTML, img: img ? img.getAttribute('src') : '', text: label.textContent };
    var chips = panel.querySelectorAll('.pc-var');
    var names = []; panel.querySelectorAll('.pc-og').forEach(function (g) { var l = g.querySelector('.pc-og-l'); names.push(l ? l.textContent.trim().toLowerCase() : 'an option'); });
    var grouped = !!panel.querySelector('.pc-var[data-g]');
    var groupCount = grouped ? names.length : 1;
    var sel = [], one = null;
    var esc = function (s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; };
    var fits = function (v, picks) { for (var g = 0; g < groupCount; g++) if (picks[g] != null && v.o[g] !== picks[g]) return false; return true; };

    function setBtn(href, text) {
      btn.classList.toggle('off', !href);
      btn.setAttribute('aria-disabled', href ? 'false' : 'true');
      btn.setAttribute('href', href || '#');
      label.textContent = text;
    }
    function show(v) {
      priceEl.innerHTML = v ? '<b>' + esc(v.p) + '</b>' + (v.w ? '<s>' + esc(v.w) + '</s>' : '') : base.price;
      if (v && !v.x) setBtn(v.h, btn.dataset.label);
      else if (v) setBtn('', 'Out of stock');
    }

    function refresh() {
      if (!grouped) {
        chips.forEach(function (x) { x.setAttribute('aria-pressed', +x.dataset.i === one ? 'true' : 'false'); });
        var v = one === null ? null : vars[one];
        if (img) img.setAttribute('src', v && v.i ? v.i : base.img);
        if (v) show(v); else { show(null); setBtn('', base.text); }
        return;
      }
      chips.forEach(function (c) {
        var g = +c.dataset.g, picks = sel.slice(); picks[g] = c.dataset.v;
        c.setAttribute('aria-pressed', sel[g] === c.dataset.v ? 'true' : 'false');
        c.classList.toggle('oos', !vars.some(function (v) { return !v.x && fits(v, picks); }));
      });
      var missing = -1; for (var g = 0; g < groupCount; g++) if (sel[g] == null) { missing = g; break; }
      var match = vars.filter(function (v) { return fits(v, sel); });
      var withImg = match.filter(function (v) { return v.i; })[0];
      if (img) img.setAttribute('src', withImg ? withImg.i : base.img);
      if (missing >= 0) { show(null); setBtn('', 'Pick ' + names[missing]); return; }
      if (match[0]) { show(match[0]); return; }
      show(null); setBtn('', 'Not available');
    }

    panel._card = card; panel._choose = choose;
    choose.addEventListener('click', function (e) {
      e.stopPropagation();
      if (openPanel === panel) closePanel(); else openPanelFor(panel);
    });
    panel.querySelector('.pc-panel-x').addEventListener('click', closePanel);
    chips.forEach(function (c) {
      c.addEventListener('click', function () {
        if (grouped) { var g = +c.dataset.g; sel[g] = sel[g] === c.dataset.v ? null : c.dataset.v; }
        else one = one === +c.dataset.i ? null : +c.dataset.i;
        refresh();
      });
    });
    btn.addEventListener('click', function (e) { if (btn.classList.contains('off')) e.preventDefault(); });
  });

  var track = document.getElementById('b-track'), dots = document.getElementById('b-dots');
  if (!track || !dots) return;
  // Works for the slideshow and the carousel (one banner at a time with side arrows)
  var btns = dots.querySelectorAll('button'), slides = track.children, n = btns.length, cur = 0, timer;
  function pos(i) { return slides[i].offsetLeft - slides[0].offsetLeft; }
  function go(i) { cur = (i + n) % n; track.scrollTo({ left: pos(cur), behavior: 'smooth' }); }
  function mark() {
    var best = 0;
    for (var i = 1; i < n; i++) if (Math.abs(pos(i) - track.scrollLeft) < Math.abs(pos(best) - track.scrollLeft)) best = i;
    cur = best; btns.forEach(function (b, i) { b.classList.toggle('on', i === cur); });
  }
  function auto() { clearInterval(timer); timer = setInterval(function () { go(cur + 1); }, 5000); }
  btns.forEach(function (b, i) { b.addEventListener('click', function () { go(i); auto(); }); });
  var prev = document.getElementById('b-prev'), next = document.getElementById('b-next');
  if (prev) prev.addEventListener('click', function () { go(cur - 1); auto(); });
  if (next) next.addEventListener('click', function () { go(cur + 1); auto(); });
  track.addEventListener('scroll', function () { window.requestAnimationFrame(mark); });
  auto();
})();
</script>
@endunless
</body>
</html>
