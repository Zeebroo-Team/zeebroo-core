@php
    // Hero part: split / centered / cover / boxed / banner / circle / curve / playful /
    // showroom / frame / poster / fullscreen (BusinessPublicPage::PARTS)
    $hv = $layout['hero'];
    $photo = $page->background_url;
    $photoBg = $photo && in_array($hv, ['cover', 'boxed', 'fullscreen'], true);
    $offerCount = count($discounts) + count($campaigns);
    $offerHref = in_array('campaigns', $navShown, true) ? '#campaigns' : (in_array('discounts', $navShown, true) ? '#discounts' : null);
    $shopKey = collect(['products', 'discounts', 'campaigns', 'banners'])->first(fn ($k) => in_array($k, $navShown, true));
    // Side / wide picture: the background photo, else a collage of product photos, else the logo on a colour block
    $collage = collect($products)->pluck('image_url')->merge(collect($discounts)->pluck('image_url'))->filter()->unique()->take(4)->values()->all();
    $media = null;
    if (in_array($hv, ['split', 'circle', 'curve', 'showroom', 'frame'], true)) {
        $media = $photo ? 'photo' : (count($collage) >= 2 ? 'collage' : 'brand');
    } elseif ($hv === 'centered') {
        $media = $photo ? 'photo' : (count($collage) >= 2 ? 'collage' : null);
    } elseif ($hv === 'playful') {
        // A round collage reads best here, so product photos come before the background photo
        $media = count($collage) >= 2 ? 'collage' : ($photo ? 'photo' : 'brand');
    } elseif ($hv === 'poster') {
        // One tall picture in the middle: the photo, else the first product photo, else the logo
        $media = $photo || $collage ? 'photo' : 'brand';
        $photo = $photo ?: ($collage[0] ?? null);
    }
    // Headline split into its lead and last word, for the styles that colour one part
    $words = preg_split('/\s+/u', trim((string) $page->title)) ?: [];
    $tLast = count($words) > 1 ? array_pop($words) : null;
    $tLead = $tLast !== null ? implode(' ', $words) : (string) $page->title;
    // Big letters: the outline name shrinks as it gets longer, so it stays on one or two lines
    $bigFs = round(max(6, min(19, 105 / max(1, mb_strlen((string) $page->title)))), 2);
    // Facts as tick chips (Playful) and as the poster's side note
    $facts = array_values(array_filter([
        $offerCount ? $offerCount . ' ' . ($offerCount === 1 ? 'offer' : 'offers') . ' now' : null,
        $page->phone ? 'Call ' . $page->phone : null,
        $page->address ? \Illuminate\Support\Str::limit($page->address, 34) : null,
    ]));
    $twoTone = in_array($hv, ['playful', 'frame', 'curve'], true) && $tLast !== null;
@endphp
<section class="hero hero-{{ $hv }} hero-h-{{ $layout['hero_height'] }}{{ $photoBg ? ' has-photo' : '' }}" id="top"@if ($hv === 'poster') style="--big-fs:{{ $bigFs }}vw"@endif>
  @if ($photoBg && $hv !== 'boxed')<div class="hero-bg" style="background-image:url('{{ $photo }}')"></div>@endif
  @if ($hv === 'poster')<div class="hero-big" aria-hidden="true">{{ $page->title }}</div>@endif
  @if ($hv === 'playful')
    <div class="hero-deco" aria-hidden="true"><i class="fa fa-star d1"></i><i class="fa fa-heart d2"></i><i class="fa fa-gift d3"></i><i class="fa fa-bag-shopping d4"></i></div>
  @endif
  <div class="wrap hero-in">
    @if ($hv === 'boxed')<div class="hero-box">@if ($photo)<div class="hero-bg" style="background-image:url('{{ $photo }}')"></div>@endif @endif
    <div class="hero-copy">
      @if ($hv === 'fullscreen' && $page->tagline)<p class="hero-pre">{{ \Illuminate\Support\Str::limit($page->tagline, 60) }}</p>@endif
      @if ($offerCount && $offerHref && $hv !== 'playful')<a class="hero-kicker" href="{{ $offerHref }}"><i class="fa fa-bolt"></i> {{ $offerCount }} {{ $offerCount === 1 ? 'offer' : 'offers' }} running now</a>@endif
      @if ($twoTone)
        <h1><span class="h1-lead">{{ $tLead }}</span> <span class="h1-hl">{{ $tLast }}</span></h1>
      @elseif ($hv === 'poster')
        <h1 class="hero-poster-title">{{ $page->title }}</h1>
      @else
        <h1>{{ $page->title }}</h1>
      @endif
      @if ($page->tagline && $hv !== 'fullscreen')<p class="hero-tag">{{ $page->tagline }}</p>@endif
      @if ($hv === 'playful' && $facts)
        <ul class="hero-chips">@foreach ($facts as $f)<li><i class="fa fa-circle-check"></i>{{ $f }}</li>@endforeach</ul>
      @endif
      @if ($layout['hero_buttons'] && ($shopKey || $waHref || $telHref))
        <div class="hero-btns">
          @if ($shopKey)<a class="btn btn-hero" href="#{{ $shopKey }}">{{ $shopKey === 'products' ? 'Shop now' : 'See our offers' }} <i class="fa fa-arrow-right"></i></a>@endif
          @if ($waHref)<a class="btn btn-wa" href="{{ $waHref }}" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i> WhatsApp us</a>@endif
          @if ($telHref && (! $waHref || ! $shopKey))<a class="btn btn-o" href="{{ $telHref }}"><i class="fa fa-phone"></i> Call us</a>@endif
        </div>
      @endif
      @if (! in_array($hv, ['banner', 'playful', 'poster', 'fullscreen'], true) && ($page->address || $page->phone))
        <ul class="hero-facts">
          @if ($page->address)<li><i class="fa fa-location-dot"></i>{{ \Illuminate\Support\Str::limit($page->address, 70) }}</li>@endif
          @if ($page->phone)<li><i class="fa fa-phone"></i>{{ $page->phone }}</li>@endif
        </ul>
      @endif
      @if ($hv === 'curve' && $social)
        <div class="hero-social">@foreach ($social as $net => $url)<a href="{{ $url }}" target="_blank" rel="noopener" aria-label="{{ ucfirst($net) }}"><i class="fa-brands {{ $socialIcons[$net] ?? 'fa-link' }}"></i></a>@endforeach</div>
      @endif
      @if ($hv === 'frame')<span class="hero-dots" aria-hidden="true"></span>@endif
    </div>
    @if ($hv === 'boxed')</div>@endif
    @if ($media)
      @php
        $mediaHtml = match ($media) {
            'photo'   => '<img src="' . e($photo) . '" alt="' . e($page->title) . '" loading="eager">',
            'collage' => collect($collage)->map(fn ($src) => '<span><img src="' . e($src) . '" alt="" loading="lazy"></span>')->implode(''),
            default   => '<span class="hero-brand">' . ($page->logo_url ? '<img src="' . e($page->logo_url) . '" alt="' . e($page->title) . ' logo">' : e($initial)) . '</span>',
        };
        // The newer styles put the picture on a shape (circle, curve, ring, offset block)
        $art = in_array($hv, ['circle', 'curve', 'playful', 'frame', 'poster', 'showroom'], true);
      @endphp
      @if ($art)
        <div class="hero-art">
          @if ($hv === 'circle')<span class="art-disc" aria-hidden="true"></span>@endif
          @if ($hv === 'curve')<span class="art-ring r1" aria-hidden="true"></span><span class="art-ring r2" aria-hidden="true"></span>@endif
          @if ($hv === 'playful')<span class="art-arc" aria-hidden="true"></span>@endif
          @if ($hv === 'frame')<span class="art-block" aria-hidden="true"></span>@endif
          <div class="hero-media is-{{ $media }}">{!! $mediaHtml !!}</div>
          @if ($hv === 'poster' && $facts)<ul class="art-note">@foreach ($facts as $f)<li>{{ $f }}</li>@endforeach</ul>@endif
        </div>
      @else
        <div class="hero-media is-{{ $media }}">{!! $mediaHtml !!}</div>
      @endif
    @endif
  </div>
  @if ($hv === 'fullscreen')<a class="hero-down" href="#main" aria-label="Scroll down"><i class="fa fa-chevron-down"></i></a>@endif
</section>
