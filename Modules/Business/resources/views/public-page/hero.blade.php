@php
    // Hero part: split / centered / cover / boxed / banner (BusinessPublicPage::PARTS)
    $hv = $layout['hero'];
    $photo = $page->background_url;
    $photoBg = $photo && in_array($hv, ['cover', 'boxed'], true);
    $offerCount = count($discounts) + count($campaigns);
    $offerHref = in_array('campaigns', $navShown, true) ? '#campaigns' : (in_array('discounts', $navShown, true) ? '#discounts' : null);
    $shopKey = collect(['products', 'discounts', 'campaigns', 'banners'])->first(fn ($k) => in_array($k, $navShown, true));
    // Side / wide picture: the background photo, else a collage of product photos, else the logo on a colour block
    $collage = collect($products)->pluck('image_url')->merge(collect($discounts)->pluck('image_url'))->filter()->unique()->take(4)->values()->all();
    $media = null;
    if ($hv === 'split') {
        $media = $photo ? 'photo' : (count($collage) >= 2 ? 'collage' : 'brand');
    } elseif ($hv === 'centered') {
        $media = $photo ? 'photo' : (count($collage) >= 2 ? 'collage' : null);
    }
@endphp
<section class="hero hero-{{ $hv }} hero-h-{{ $layout['hero_height'] }}{{ $photoBg ? ' has-photo' : '' }}" id="top">
  @if ($photoBg && $hv !== 'boxed')<div class="hero-bg" style="background-image:url('{{ $photo }}')"></div>@endif
  <div class="wrap hero-in">
    @if ($hv === 'boxed')<div class="hero-box">@if ($photo)<div class="hero-bg" style="background-image:url('{{ $photo }}')"></div>@endif @endif
    <div class="hero-copy">
      @if ($offerCount && $offerHref)<a class="hero-kicker" href="{{ $offerHref }}"><i class="fa fa-bolt"></i> {{ $offerCount }} {{ $offerCount === 1 ? 'offer' : 'offers' }} running now</a>@endif
      <h1>{{ $page->title }}</h1>
      @if ($page->tagline)<p class="hero-tag">{{ $page->tagline }}</p>@endif
      @if ($layout['hero_buttons'] && ($shopKey || $waHref || $telHref))
        <div class="hero-btns">
          @if ($shopKey)<a class="btn btn-hero" href="#{{ $shopKey }}">{{ $shopKey === 'products' ? 'Shop now' : 'See our offers' }} <i class="fa fa-arrow-right"></i></a>@endif
          @if ($waHref)<a class="btn btn-wa" href="{{ $waHref }}" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i> WhatsApp us</a>@endif
          @if ($telHref && (! $waHref || ! $shopKey))<a class="btn btn-o" href="{{ $telHref }}"><i class="fa fa-phone"></i> Call us</a>@endif
        </div>
      @endif
      @if ($hv !== 'banner' && ($page->address || $page->phone))
        <ul class="hero-facts">
          @if ($page->address)<li><i class="fa fa-location-dot"></i>{{ \Illuminate\Support\Str::limit($page->address, 70) }}</li>@endif
          @if ($page->phone)<li><i class="fa fa-phone"></i>{{ $page->phone }}</li>@endif
        </ul>
      @endif
    </div>
    @if ($hv === 'boxed')</div>@endif
    @if ($media)
      <div class="hero-media is-{{ $media }}">
        @if ($media === 'photo')
          <img src="{{ $photo }}" alt="{{ $page->title }}" loading="eager">
        @elseif ($media === 'collage')
          @foreach ($collage as $src)<span><img src="{{ $src }}" alt="" loading="lazy"></span>@endforeach
        @else
          <span class="hero-brand">@if ($page->logo_url)<img src="{{ $page->logo_url }}" alt="{{ $page->title }} logo">@else{{ $initial }}@endif</span>
        @endif
      </div>
    @endif
  </div>
</section>
