@php
    // One product in the chosen card style (BusinessPublicPage::PARTS['card'] variants).
    // $item: name, desc, image, icon, badge, oos, price, was, and for a product with variants:
    //   variants - label, price, was, oos, image, opts (values in group order)
    //   groups   - one row of choices per attribute (name, values), e.g. Color: Red Blue / Size: S M L
    // A product with variants keeps the card the same height as the others: it shows a short
    // summary ("2 colors · 5 sizes") and a "Choose options" button that opens a panel over the
    // card. Picking a value in every row selects that variant: its price, photo and order link.
    // Without groups (variants with mixed attributes) each variant is one chip.
    $vars   = $item['variants'] ?? [];
    $groups = $vars ? ($item['groups'] ?? []) : [];
    $order  = $orderLink($item['name'], $item['price']);
    $data   = array_map(function ($v) use ($item, $orderLink) {
        $o = $v['oos'] ? null : $orderLink($item['name'] . ' - ' . $v['label'], $v['price']);
        return ['o' => $v['opts'] ?? [], 'l' => $v['label'], 'p' => $v['price'], 'w' => $v['was'], 'x' => $v['oos'], 'i' => $v['image'], 'h' => $o['href'] ?? ''];
    }, $vars);
    $plural = fn (int $n, string $word) => $n . ' ' . ($n === 1 || str_ends_with($word, 's') ? $word : $word . 's');
    $summary = $groups && collect($groups)->every(fn ($g) => $g['name'])
        ? collect($groups)->map(fn ($g) => $plural(count($g['values']), mb_strtolower($g['name'])))->implode(' · ')
        : $plural(count($vars), 'option');
@endphp
<article class="pcard{{ $vars ? ' has-vars' : '' }}"@if ($vars) data-vars="{{ json_encode($data) }}"@endif>
  <div class="pc-img">
    @if ($item['image'])<img src="{{ $item['image'] }}" alt="{{ $item['name'] }}" loading="lazy">@else<i class="fa {{ $item['icon'] }}"></i>@endif
    @if ($item['badge'])<span class="pc-badge">{{ $item['badge'] }}</span>@endif
    @if ($item['oos'])<span class="pc-oos">Out of stock</span>@endif
  </div>
  <div class="pc-body">
    <h3 class="pc-name">{{ $item['name'] }}</h3>
    @if ($vars)
      <p class="pc-desc pc-vsum"><i class="fa fa-layer-group"></i> {{ $summary }}</p>
    @elseif ($item['desc'])
      <p class="pc-desc">{{ $item['desc'] }}</p>
    @endif
    <div class="pc-foot">
      <div class="price"><b>{{ $item['price'] }}</b>@if ($item['was'])<s>{{ $item['was'] }}</s>@endif</div>
      @if ($vars && $order && ! $item['oos'])
        <button type="button" class="pc-btn pc-choose" aria-expanded="false" aria-label="Choose options: {{ $item['name'] }}"><i class="fa fa-sliders"></i><span><span class="pc-l">Choose options</span><span class="pc-s">Options</span></span></button>
      @elseif ($order && ! $item['oos'])
        <a class="pc-btn" href="{{ $order['href'] }}"@if ($order['blank']) target="_blank" rel="noopener"@endif aria-label="{{ $order['label'] }}: {{ $item['name'] }}"><i class="{{ $order['icon'] }}"></i><span>{{ $order['label'] }}</span></a>
      @endif
    </div>
  </div>
  @if ($vars && $order && ! $item['oos'])
    <div class="pc-panel" role="dialog" aria-label="Options for {{ $item['name'] }}" hidden>
      <div class="pc-panel-head">
        <b>{{ $item['name'] }}</b>
        <button type="button" class="pc-panel-x" aria-label="Close"><i class="fa fa-xmark"></i></button>
      </div>
      <div class="pc-opts">
        @if ($groups)
          @foreach ($groups as $gi => $g)
            <div class="pc-og" role="group" aria-label="{{ $g['name'] ?: 'Option' }}">
              @if ($g['name'])<span class="pc-og-l">{{ $g['name'] }}</span>@endif
              <div class="pc-og-v">
                @foreach ($g['values'] as $val)
                  @php $any = collect($data)->contains(fn ($d) => ($d['o'][$gi] ?? null) === $val && ! $d['x']); @endphp
                  <button type="button" class="pc-var{{ $any ? '' : ' oos' }}" data-g="{{ $gi }}" data-v="{{ $val }}" aria-pressed="false">{{ $val }}</button>
                @endforeach
              </div>
            </div>
          @endforeach
        @else
          <div class="pc-og" role="group" aria-label="Options">
            <div class="pc-og-v">
              @foreach ($vars as $vi => $v)
                <button type="button" class="pc-var{{ $v['oos'] ? ' oos' : '' }}" data-i="{{ $vi }}" aria-pressed="false">{{ $v['label'] }}</button>
              @endforeach
            </div>
          </div>
        @endif
      </div>
      <div class="pc-panel-foot">
        <div class="price pc-panel-price"><b>{{ $item['price'] }}</b>@if ($item['was'])<s>{{ $item['was'] }}</s>@endif</div>
        <a class="pc-btn pc-order off" href="#" aria-disabled="true"@if ($order['blank']) target="_blank" rel="noopener"@endif data-label="{{ $order['label'] }}"><i class="{{ $order['icon'] }}"></i><span>{{ $groups ? 'Pick ' . ($groups[0]['name'] ? mb_strtolower($groups[0]['name']) : 'an option') : 'Pick an option' }}</span></a>
      </div>
    </div>
  @endif
</article>
