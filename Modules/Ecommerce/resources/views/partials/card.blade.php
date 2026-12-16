{{--
  One product card, rendered on the server so products show before the script runs
  (and in the desktop Website Design preview, where scripts are off). Keep in step with
  cardHtml() in storefront.blade.php, which re-renders the grid once the page is live.
  In: $p (product array), $L (layout), $currency.
--}}
@php
    $hasPage = $L['product'] !== 'off';
    $cmp     = $p['compare_at_price'] ?? null;
    $off     = $cmp && $cmp > $p['price'] ? (int) round((1 - $p['price'] / $cmp) * 100) : 0;
    $fmt     = fn ($n) => ($currency ? $currency . ' ' : '') . number_format((float) $n, 2, '.', '');
    $desc    = trim(preg_replace('/\s+/', ' ', (string) ($p['description'] ?? '')));
    $desc    = mb_strlen($desc) > 80 ? rtrim(mb_substr($desc, 0, 80)) . '...' : $desc;
    $hasOpts = ! empty($p['variants']);
    $from    = $hasOpts && ($p['price_max'] ?? 0) > $p['price'] ? 'From ' : '';
    $open    = $hasPage ? ' data-open="' . e($p['id']) . '" role="link" tabindex="0"' : '';
@endphp
<article class="sf-card{{ $hasPage ? ' clickable' : '' }}">
    <div class="sf-card-img"{!! $open !!}>
        @if($p['image_url'])<img src="{{ $p['image_url'] }}" alt="{{ $p['title'] }}" loading="lazy">@else<i class="fa fa-image"></i>@endif
        <span class="sf-badges">@if($off)<span class="sf-badge sale">-{{ $off }}%</span>@endif @if($p['is_featured'])<span class="sf-badge">Featured</span>@endif @unless($p['in_stock'])<span class="sf-badge out">Sold out</span>@endunless</span>
        @if($off)<span class="sf-ribbon">{{ $off }}%<small>OFF</small></span>@endif
        <span class="sf-stock-pill{{ $p['in_stock'] ? '' : ' no' }}">{{ $p['in_stock'] ? 'In stock' : 'Out of stock' }}</span>
    </div>
    <button type="button" class="sf-wish" data-wish="{{ $p['id'] }}" aria-label="Save to wishlist" aria-pressed="false"><i class="fa-regular fa-heart"></i></button>
    <div class="sf-card-body">
        @if(! empty($p['brand']))<div class="sf-card-brand">{{ $p['brand']['name'] }}</div>@endif
        <div class="sf-card-title"{!! $open !!}>{{ $p['title'] }}</div>
        @if($desc !== '')<p class="sf-card-desc">{{ $desc }}</p>@endif
        <div class="sf-price">{{ $from }}{{ $fmt($p['price']) }}@if($off)<s>{{ $fmt($cmp) }}</s><em class="sf-off">-{{ $off }}%</em>@endif</div>
        @if($off)<div class="sf-save">Save {{ $fmt($cmp - $p['price']) }}</div>@endif
        @if($hasOpts)
        <button class="sf-add" data-open="{{ $p['id'] }}" @unless($p['in_stock']) disabled @endunless aria-label="Choose options for {{ $p['title'] }}">@if($p['in_stock'])<i class="fa fa-sliders"></i><span> Choose options</span>@else<span>Out of stock</span>@endif</button>
        @else
        <button class="sf-add" data-add="{{ $p['id'] }}" @unless($p['in_stock']) disabled @endunless aria-label="Add {{ $p['title'] }} to cart">@if($p['in_stock'])<i class="fa fa-plus"></i><span> Add to cart</span>@else<span>Out of stock</span>@endif</button>
        @endif
    </div>
</article>
