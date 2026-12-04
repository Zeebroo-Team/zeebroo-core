@php
    // Header part: classic / centered / store / minimal / floating / colour / pill / tabs /
    // overlay / capsule / blocks / leaf / brand (BusinessPublicPage::PARTS)
    $hdr = $layout['header'];
    // Over photo: the bar sits on the hero, so its text follows the hero - light on the
    // dark heroes, the page text on the boxed one (the box starts under the bar)
    $overCls = '';
    if ($hdr === 'overlay') {
        $overCls = in_array($layout['hero'], ['cover', 'banner', 'poster', 'fullscreen'], true) ? ' on-dark'
            : ($layout['hero'] === 'boxed' ? ' on-page' : '');
    }
    $cta = null;
    if ($layout['header_cta']) {
        $cta = $waHref ? ['href' => $waHref, 'icon' => 'fa-brands fa-whatsapp', 'label' => 'WhatsApp', 'cls' => 'btn-wa', 'blank' => true]
            : ($telHref ? ['href' => $telHref, 'icon' => 'fa fa-phone', 'label' => 'Call us', 'cls' => 'btn-p', 'blank' => false] : null);
    }
    // The store header shows both buttons when it has both
    $cta2 = $hdr === 'store' && $cta && $waHref && $telHref ? ['href' => $telHref, 'icon' => 'fa fa-phone', 'label' => 'Call us', 'cls' => 'btn-p', 'blank' => false] : null;
    $hasTop = $hdr === 'store' && ($page->phone || $page->email || $page->address || $social);
    // Customer sign in / account button - on every header style. Thumbnails and the
    // signed preview show it too (inert), so the owner sees where it sits.
    $acctOn   = (bool) ($page->customer_accounts ?? false);
    $acctLive = ($account ?? null) !== null;
    $me       = $customer ?? null;
    $meFirst  = $me ? (\Illuminate\Support\Str::of($me->name)->trim()->explode(' ')->first() ?: $me->name) : null;
@endphp
<header class="site-hdr hdr-{{ $hdr }}{{ $overCls }}{{ $layout['header_sticky'] ? ' is-sticky' : '' }}">
  @if ($hasTop)
    <div class="hdr-top"><div class="wrap">
      @if ($page->phone)<a href="{{ $telHref }}"><i class="fa fa-phone"></i> {{ $page->phone }}</a>@endif
      @if ($page->email)<a class="hide-m" href="mailto:{{ $page->email }}"><i class="fa fa-envelope"></i> {{ $page->email }}</a>@endif
      @if ($page->address)<span class="hide-m"><i class="fa fa-location-dot"></i> {{ \Illuminate\Support\Str::limit($page->address, 60) }}</span>@endif
      @if ($social)<span class="hdr-top-social">@foreach ($social as $net => $url)<a href="{{ $url }}" target="_blank" rel="noopener" aria-label="{{ ucfirst($net) }}"><i class="fa-brands {{ $socialIcons[$net] ?? 'fa-link' }}"></i></a>@endforeach</span>@endif
    </div></div>
  @endif
  <div class="wrap hdr-in">
    @if ($hdr === 'centered')
      <div class="hdr-side">
        @if ($page->phone)<a href="{{ $telHref }}"><i class="fa fa-phone"></i> {{ $page->phone }}</a>
        @elseif ($page->email)<a href="mailto:{{ $page->email }}"><i class="fa fa-envelope"></i> {{ $page->email }}</a>@endif
      </div>
    @endif
    <a class="brand" href="#top" aria-label="{{ $page->title }}">
      @if ($page->logo_url)<img class="brand-logo" src="{{ $page->logo_url }}" alt="{{ $page->title }} logo">@else<span class="brand-mark">{{ $initial }}</span>@endif
      @if ($hdr === 'brand' && $page->tagline)
        <span class="brand-txt"><span class="brand-name">{{ $page->title }}</span><small class="brand-sub">{{ \Illuminate\Support\Str::limit($page->tagline, 42) }}</small></span>
      @else
        <span class="brand-name">{{ $page->title }}</span>
      @endif
    </a>
    @if ($navLinks)
      <input type="checkbox" id="nav-t" class="nav-t" aria-hidden="true" tabindex="-1">
      <nav class="hdr-nav" aria-label="Menu">
        @foreach ($navLinks as [$href, $label])<a href="{{ $href }}">{{ $label }}</a>@endforeach
        @if ($telHref || $waHref)
          <span class="nav-cta">
            @if ($telHref)<a class="btn btn-p" href="{{ $telHref }}"><i class="fa fa-phone"></i> Call us</a>@endif
            @if ($waHref)<a class="btn btn-wa" href="{{ $waHref }}" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i> WhatsApp</a>@endif
          </span>
        @endif
      </nav>
    @endif
    @if ($cta || $acctOn)
      <div class="hdr-act">
        @if ($acctOn)
          <a class="btn btn-sm btn-o acct-btn{{ $me ? ' is-in' : '' }}" href="#account"@unless ($acctLive) aria-disabled="true" tabindex="-1"@endunless aria-label="{{ $me ? 'My account' : 'Sign in' }}" title="{{ $me ? 'My account' : 'Sign in or create an account' }}">
            @if ($me)<b class="acct-av">{{ mb_strtoupper(mb_substr($me->name, 0, 1)) }}</b><span>{{ \Illuminate\Support\Str::limit($meFirst, 14) }}</span>@else<i class="fa fa-user"></i><span>Sign in</span>@endif
          </a>
        @endif
        @if ($cta && $cta2)<a class="btn btn-sm btn-o hide-m" href="{{ $cta2['href'] }}" aria-label="{{ $cta2['label'] }}"><i class="{{ $cta2['icon'] }}"></i><span>{{ $cta2['label'] }}</span></a>@endif
        @if ($cta)<a class="btn btn-sm {{ $cta['cls'] }}" href="{{ $cta['href'] }}"@if ($cta['blank']) target="_blank" rel="noopener"@endif aria-label="{{ $cta['label'] }}"><i class="{{ $cta['icon'] }}"></i><span>{{ $cta['label'] }}</span></a>@endif
      </div>
    @endif
    @if ($navLinks)<label for="nav-t" class="nav-btn" aria-label="Menu"><span></span></label>@endif
  </div>
</header>
