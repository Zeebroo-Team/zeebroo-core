{{-- "All categories" button with a hover menu (subcategories fly out). In: $catTiles, $label. Used by the category bar and the "Offer strip" navbar. --}}
<div class="sf-allcats">
    <button type="button" class="sf-allcats-btn"><i class="fa fa-bars"></i> {{ $label }} <i class="fa fa-chevron-down"></i></button>
    <div class="sf-mega">
        @forelse($catTiles as $c)
            <div class="sf-mega-item">
                <a href="#c-{{ $c['id'] }}" data-fresh><span>{{ $c['name'] }}</span>@if($c['children'])<i class="fa fa-chevron-right"></i>@endif</a>
                @if($c['children'])
                    <div class="sf-mega-sub">
                        <a class="sf-mega-sub-head" href="#c-{{ $c['id'] }}" data-fresh>{{ $c['name'] }}</a>
                        @foreach($c['children'] as $k)<a href="#c-{{ $k['id'] }}" data-fresh>{{ $k['name'] }}</a>@endforeach
                    </div>
                @endif
            </div>
        @empty
            <div class="sf-mega-item"><a href="#shop" data-fresh><span>All products</span></a></div>
        @endforelse
        @if(count($catTiles))<a class="sf-mega-all" href="#shop" data-fresh>All products <i class="fa fa-arrow-right"></i></a>@endif
    </div>
</div>
