@php
    // One product in the chosen card style (classic / minimal / overlay / compact / list).
    // $item: name, desc, image, icon, badge, oos, price, was
    $order = $orderLink($item['name'], $item['price']);
@endphp
<article class="pcard">
  <div class="pc-img">
    @if ($item['image'])<img src="{{ $item['image'] }}" alt="{{ $item['name'] }}" loading="lazy">@else<i class="fa {{ $item['icon'] }}"></i>@endif
    @if ($item['badge'])<span class="pc-badge">{{ $item['badge'] }}</span>@endif
    @if ($item['oos'])<span class="pc-oos">Out of stock</span>@endif
  </div>
  <div class="pc-body">
    <h3 class="pc-name">{{ $item['name'] }}</h3>
    @if ($item['desc'])<p class="pc-desc">{{ $item['desc'] }}</p>@endif
    <div class="pc-foot">
      <div class="price"><b>{{ $item['price'] }}</b>@if ($item['was'])<s>{{ $item['was'] }}</s>@endif</div>
      @if ($order && ! $item['oos'])
        <a class="pc-btn" href="{{ $order['href'] }}"@if ($order['blank']) target="_blank" rel="noopener"@endif aria-label="{{ $order['label'] }}: {{ $item['name'] }}"><i class="{{ $order['icon'] }}"></i><span>{{ $order['label'] }}</span></a>
      @endif
    </div>
  </div>
</article>
