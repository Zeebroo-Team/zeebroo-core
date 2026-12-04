@php
    // Footer part: columns / cta / centered / simple / card / tiles / statement (BusinessPublicPage::PARTS)
    $fv = $layout['footer'];
    $showSocial  = $layout['footer_social'] && $social;
    $showContact = $layout['footer_contact'];
    $hasContact  = $page->phone || $page->email || $page->address || $page->website || $page->whatsapp;
    $socialRow = function () use ($social, $socialIcons) {
        $out = '';
        foreach ($social as $net => $url) {
            $out .= '<a href="' . e($url) . '" target="_blank" rel="noopener" aria-label="' . e(ucfirst($net)) . '"><i class="fa-brands ' . e($socialIcons[$net] ?? 'fa-link') . '"></i></a>';
        }
        return '<div class="ftr-social">' . $out . '</div>';
    };
@endphp
<footer class="site-ftr ftr-{{ $fv }}">
  @if ($fv === 'cta')
    <div class="wrap ftr-band">
      <div class="ftr-band-text">
        <h3>{{ $page->address ? 'Visit us today' : 'Get in touch' }}</h3>
        <p>@if ($showContact && $page->address){{ $page->address }}@else We are happy to help - call or message us any time.@endif</p>
      </div>
      @if ($telHref || $waHref || $mapOpen)
        <div class="ftr-band-btns">
          @if ($telHref)<a class="btn btn-a" href="{{ $telHref }}"><i class="fa fa-phone"></i> Call us</a>@endif
          @if ($waHref)<a class="btn btn-wa" href="{{ $waHref }}" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i> WhatsApp</a>@endif
          @if ($mapOpen)<a class="btn btn-o" href="{{ $mapOpen }}" target="_blank" rel="noopener"><i class="fa fa-diamond-turn-right"></i> Directions</a>@endif
        </div>
      @endif
    </div>
  @elseif ($fv === 'columns')
    <div class="wrap ftr-grid">
      <div class="ftr-brand">
        <a class="brand" href="#top">@if ($page->logo_url)<img class="brand-logo" src="{{ $page->logo_url }}" alt="">@else<span class="brand-mark">{{ $initial }}</span>@endif<span class="brand-name">{{ $page->title }}</span></a>
        @if ($page->tagline)<p>{{ $page->tagline }}</p>@endif
        @if ($showSocial){!! $socialRow() !!}@endif
      </div>
      @if ($navLinks)
        <div class="ftr-col"><h4>Explore</h4><ul class="ftr-links">@foreach ($navLinks as [$href, $label])<li><a href="{{ $href }}">{{ $label }}</a></li>@endforeach</ul></div>
      @endif
      @if ($showContact && $hasContact)
        <div class="ftr-col"><h4>Contact</h4>
          <ul class="ftr-links ftr-contact">
            @if ($page->phone)<li><i class="fa fa-phone"></i><a href="{{ $telHref }}">{{ $page->phone }}</a></li>@endif
            @if ($page->whatsapp)<li><i class="fa-brands fa-whatsapp"></i><a href="{{ $waHref }}" target="_blank" rel="noopener">{{ $page->whatsapp }}</a></li>@endif
            @if ($page->email)<li><i class="fa fa-envelope"></i><a href="mailto:{{ $page->email }}">{{ $page->email }}</a></li>@endif
            @if ($page->address)<li><i class="fa fa-location-dot"></i>@if ($mapOpen)<a href="{{ $mapOpen }}" target="_blank" rel="noopener">{{ $page->address }}</a>@else<span>{{ $page->address }}</span>@endif</li>@endif
          </ul>
        </div>
      @endif
      @if ($showContact && $hoursHtml)
        <div class="ftr-col"><h4>Opening hours</h4><div class="rich ftr-hours">{!! $hoursHtml !!}</div></div>
      @endif
    </div>
  @elseif ($fv === 'centered')
    <div class="wrap ftr-center">
      <a class="brand" href="#top">@if ($page->logo_url)<img class="brand-logo" src="{{ $page->logo_url }}" alt="">@else<span class="brand-mark">{{ $initial }}</span>@endif<span class="brand-name">{{ $page->title }}</span></a>
      @if ($navLinks)<nav class="ftr-nav" aria-label="Footer menu">@foreach ($navLinks as [$href, $label])<a href="{{ $href }}">{{ $label }}</a>@endforeach</nav>@endif
      @if ($showContact && ($page->phone || $page->email))
        <div class="ftr-line">
          @if ($page->phone)<a href="{{ $telHref }}"><i class="fa fa-phone"></i> {{ $page->phone }}</a>@endif
          @if ($page->email)<a href="mailto:{{ $page->email }}"><i class="fa fa-envelope"></i> {{ $page->email }}</a>@endif
        </div>
      @endif
      @if ($showSocial){!! $socialRow() !!}@endif
    </div>
  @elseif ($fv === 'card')
    <div class="wrap">
      <div class="ftr-panel">
        <div class="ftr-panel-main">
          <a class="brand" href="#top">@if ($page->logo_url)<img class="brand-logo" src="{{ $page->logo_url }}" alt="">@else<span class="brand-mark">{{ $initial }}</span>@endif<span class="brand-name">{{ $page->title }}</span></a>
          @if ($page->tagline)<p>{{ $page->tagline }}</p>@endif
          @if ($showContact && ($telHref || $waHref))
            <div class="ftr-band-btns">
              @if ($telHref)<a class="btn btn-light" href="{{ $telHref }}"><i class="fa fa-phone"></i> Call us</a>@endif
              @if ($waHref)<a class="btn btn-wa" href="{{ $waHref }}" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i> WhatsApp</a>@endif
            </div>
          @endif
        </div>
        <div class="ftr-panel-side">
          @if ($navLinks)<nav class="ftr-panel-nav" aria-label="Footer menu">@foreach ($navLinks as [$href, $label])<a href="{{ $href }}">{{ $label }}</a>@endforeach</nav>@endif
          @if ($showContact && ($page->email || $page->address))
            <ul class="ftr-links ftr-contact">
              @if ($page->email)<li><i class="fa fa-envelope"></i><a href="mailto:{{ $page->email }}">{{ $page->email }}</a></li>@endif
              @if ($page->address)<li><i class="fa fa-location-dot"></i>@if ($mapOpen)<a href="{{ $mapOpen }}" target="_blank" rel="noopener">{{ $page->address }}</a>@else<span>{{ $page->address }}</span>@endif</li>@endif
            </ul>
          @endif
          @if ($showSocial){!! $socialRow() !!}@endif
        </div>
      </div>
    </div>
  @elseif ($fv === 'tiles')
    @php
        $tiles = $showContact ? array_values(array_filter([
            $telHref ? [$telHref, 'fa fa-phone', 'Call us', $page->phone, false] : null,
            $waHref ? [$waHref, 'fa-brands fa-whatsapp', 'WhatsApp', $page->whatsapp, true] : null,
            $page->email ? ['mailto:' . $page->email, 'fa fa-envelope', 'Email', $page->email, false] : null,
            ($page->address || $mapOpen) ? [$mapOpen, 'fa fa-location-dot', 'Visit us', $page->address ?: 'Get directions', true] : null,
        ])) : [];
    @endphp
    <div class="wrap ftr-tiles-wrap">
      <div class="ftr-tiles-head">
        <a class="brand" href="#top">@if ($page->logo_url)<img class="brand-logo" src="{{ $page->logo_url }}" alt="">@else<span class="brand-mark">{{ $initial }}</span>@endif<span class="brand-name">{{ $page->title }}</span></a>
        @if ($navLinks)<nav class="ftr-nav" aria-label="Footer menu">@foreach ($navLinks as [$href, $label])<a href="{{ $href }}">{{ $label }}</a>@endforeach</nav>@endif
      </div>
      @if ($tiles)
        <div class="ftr-tiles">
          @foreach ($tiles as [$href, $icon, $label, $value, $blank])
            <a class="ftr-tile" @if ($href) href="{{ $href }}" @endif @if ($blank) target="_blank" rel="noopener" @endif>
              <i class="{{ $icon }}"></i><span><b>{{ $label }}</b><small>{{ $value }}</small></span>
            </a>
          @endforeach
        </div>
      @endif
    </div>
  @elseif ($fv === 'statement')
    @php $nameLen = max(6, mb_strlen((string) $page->title)); @endphp
    <div class="wrap">
      <div class="ftr-stmt-top">
        @if ($navLinks)<nav class="ftr-nav" aria-label="Footer menu">@foreach ($navLinks as [$href, $label])<a href="{{ $href }}">{{ $label }}</a>@endforeach</nav>@endif
        @if ($showContact && ($page->phone || $page->email))
          <div class="ftr-line">
            @if ($page->phone)<a href="{{ $telHref }}"><i class="fa fa-phone"></i> {{ $page->phone }}</a>@endif
            @if ($page->email)<a href="mailto:{{ $page->email }}"><i class="fa fa-envelope"></i> {{ $page->email }}</a>@endif
          </div>
        @endif
      </div>
      <div class="ftr-stmt-name" style="font-size:min(190px,{{ round(150 / $nameLen, 2) }}vw)">{{ $page->title }}</div>
    </div>
  @endif
  <div class="wrap ftr-bottom">
    <span>&copy; {{ now()->year }} {{ $page->title }}</span>
    @if ($showSocial && in_array($fv, ['simple', 'cta', 'tiles', 'statement'], true)){!! $socialRow() !!}@endif
    <span class="pw">Powered by Zeebroo</span>
  </div>
</footer>
