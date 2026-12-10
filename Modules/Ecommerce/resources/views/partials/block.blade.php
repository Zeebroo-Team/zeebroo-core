{{--
  One homepage section (Store::BLOCKS). Also used for the #about / #contact / #faq pages.
  In: $b (normalized block), $store, $wa (wa.me link or null), $catTiles, $page (bool: shown as its own page).
  Product rows (featured / sale / new) are empty here and filled by the storefront script.
--}}
@php $page = $page ?? false; @endphp
@php $title = $b['title'] ?? null; @endphp
@switch($b['type'])

    @case('categories')
        @if(count($catTiles))
            <section class="sf-block sf-block-cats">
                @if($title || count($catTiles) > 12)<div class="sf-block-head"><h2>{{ $title }}</h2><a href="#shop" class="sf-block-more" data-fresh>View all <i class="fa fa-arrow-right"></i></a></div>@endif
                <div class="sf-cat-tiles">
                    @foreach(collect($catTiles)->take(12) as $c)
                        <a class="sf-cat-tile" href="#c-{{ $c['id'] }}" data-fresh>
                            <span class="sf-cat-tile-img">@if($c['image'])<img src="{{ $c['image'] }}" alt="" loading="lazy">@else<i class="fa fa-tag"></i>@endif</span>
                            <span class="sf-cat-tile-name">{{ $c['name'] }}</span>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif
        @break

    @case('brands')
        @if(count($brands ?? []))
            <section class="sf-block sf-block-brands">
                @if($title)<div class="sf-block-head"><h2>{{ $title }}</h2></div>@endif
                <div class="sf-brand-tiles">
                    @foreach(collect($brands)->take(18) as $br)
                        <a class="sf-brand-tile" href="#b-{{ $br['id'] }}" data-fresh><span>{{ $br['name'] }}</span></a>
                    @endforeach
                </div>
            </section>
        @endif
        @break

    @case('featured')
    @case('sale')
    @case('new')
    @case('products')
    @case('category')
        @php
            $catName  = $b['type'] === 'category' ? (collect($categories ?? [])->firstWhere('id', $b['category_id'] ?? 0)['name'] ?? null) : null;
            $rowItems = collect($productList ?? [])
                ->when($b['type'] === 'featured', fn ($c) => $c->filter(fn ($p) => $p['is_featured']))
                ->when($b['type'] === 'sale', fn ($c) => $c->filter(fn ($p) => ($p['compare_at_price'] ?? 0) > $p['price']))
                ->when($b['type'] === 'new', fn ($c) => $c->sortByDesc('id'))
                ->when($b['type'] === 'category', fn ($c) => $catName ? $c->filter(fn ($p) => collect($p['category_ids'] ?? [])->contains($b['category_id'])) : collect())
                ->take($b['limit'] ?? 8);
            $moreHref = $b['type'] === 'category' && $catName ? '#c-' . $b['category_id'] : '#shop';
        @endphp
        <section class="sf-block sf-row-block sf-row-{{ $b['type'] }}" data-row="{{ $b['type'] }}" data-limit="{{ $b['limit'] ?? 8 }}" @if($b['type'] === 'category') data-cat="{{ (int) ($b['category_id'] ?? 0) }}" @endif @if($rowItems->isEmpty()) hidden @endif>
            <div class="sf-block-head">
                <h2>@if($b['type'] === 'sale')<i class="fa fa-bolt sf-deal-ic"></i> @endif{{ $title ?: ($catName ?: \Modules\Ecommerce\Models\Store::BLOCKS[$b['type']]['name']) }}</h2>
                <a href="{{ $moreHref }}" class="sf-block-more" data-shop-all="{{ $b['type'] }}" data-fresh>{{ $b['type'] === 'sale' ? 'Shop all deals' : 'View all' }} <i class="fa fa-arrow-right"></i></a>
            </div>
            <div class="sf-grid sf-row" data-row-grid>@foreach($rowItems as $p)@include('ecommerce::partials.card', ['p' => $p])@endforeach</div>
        </section>
        @break

    @case('banner')
        <section class="sf-block sf-banner{{ $b['image_url'] ? ' has-img' : '' }}">
            @if($b['image_url'])<img src="{{ $b['image_url'] }}" alt="" loading="lazy">@endif
            <div class="sf-banner-txt">
                @if($title)<h2>{{ $title }}</h2>@endif
                @if($b['text'])<p>{{ $b['text'] }}</p>@endif
                @if($b['button_text'])
                    <a class="sf-slide-btn" href="{{ $b['button_link'] ?: '#shop' }}" @if($b['button_link']) target="_blank" rel="noopener" @endif>{{ $b['button_text'] }} <i class="fa fa-arrow-right"></i></a>
                @endif
            </div>
        </section>
        @break

    @case('features')
        @if(count($b['items'] ?? []))
            <section class="sf-block">
                @if($title)<div class="sf-block-head"><h2>{{ $title }}</h2></div>@endif
                <div class="sf-features">
                    @foreach($b['items'] as $f)
                        <div class="sf-feature"><span class="sf-feature-ic"><i class="fa {{ $f['icon'] }}"></i></span><div><b>{{ $f['title'] }}</b>@if($f['text'])<p>{{ $f['text'] }}</p>@endif</div></div>
                    @endforeach
                </div>
            </section>
        @endif
        @break

    @case('about')
        @php $aboutText = ($b['text'] ?? null) ?: $store->about; @endphp
        @if($aboutText || $page)
            <section class="sf-block sf-about-block{{ ($b['image_url'] ?? null) ? ' has-img' : '' }}">
                @if($b['image_url'] ?? null)<div class="sf-about-img"><img src="{{ $b['image_url'] }}" alt="" loading="lazy"></div>@endif
                <div class="sf-about-txt">
                    {{-- Logo above the story: shown by the "Centred story" About page layout (ab-centered) --}}
                    @if($page && $store->logo_url)<img class="sf-about-logo" src="{{ $store->logo_url }}" alt="">@endif
                    @if($page)<h1>{{ $title ?: 'About ' . $store->name }}</h1>@elseif($title)<h2>{{ $title }}</h2>@endif
                    @if($store->tagline)<p class="sf-about-tag">{{ $store->tagline }}</p>@endif
                    {{-- Rich text from the desktop editor, or plain text from Store Setup: both cleaned by RichText::toHtml --}}
                    @if($aboutText)<div class="sf-rich sf-about-body">{!! \Modules\Ecommerce\Support\RichText::toHtml($aboutText) !!}</div>@else<p class="sf-muted">-</p>@endif
                    @if(! $page)<a href="#about" class="sf-block-more">Read more <i class="fa fa-arrow-right"></i></a>@endif
                </div>
            </section>
        @endif
        @break

    @case('testimonials')
        @if(count($b['items'] ?? []))
            <section class="sf-block">
                @if($title)<div class="sf-block-head"><h2>{{ $title }}</h2></div>@endif
                <div class="sf-reviews">
                    @foreach($b['items'] as $r)
                        <figure class="sf-review">
                            <div class="sf-stars" aria-label="{{ $r['rating'] }} out of 5">@for($i = 1; $i <= 5; $i++)<i class="fa{{ $i <= $r['rating'] ? '' : '-regular' }} fa-star"></i>@endfor</div>
                            <blockquote>{{ $r['text'] }}</blockquote>
                            @if($r['name'])<figcaption>{{ $r['name'] }}</figcaption>@endif
                        </figure>
                    @endforeach
                </div>
            </section>
        @endif
        @break

    @case('faq')
        @if(count($b['items'] ?? []))
            <section class="sf-block sf-faq">
                @if($page)<h1>{{ $title ?: 'Frequently asked questions' }}</h1>@elseif($title)<div class="sf-block-head"><h2>{{ $title }}</h2></div>@endif
                @php
                    $faqOpen  = $page && (($L['faq'] ?? null) === 'cards'); /* FAQ page "Open cards": every answer shown */
                    $faqShown = $page ? $b['items'] : array_slice($b['items'], 0, $b['show'] ?? 5); /* homepage: the first few only */
                @endphp
                @foreach($faqShown as $qa)
                    <details class="sf-qa" @if($faqOpen) open @endif><summary>{{ $qa['q'] }}<i class="fa fa-chevron-down"></i></summary><p class="sf-pre">{{ $qa['a'] }}</p></details>
                @endforeach
                @if(! $page && count($b['items']) > count($faqShown))
                    <a href="#faq" class="sf-block-more sf-faq-more">See all {{ count($b['items']) }} questions <i class="fa fa-arrow-right"></i></a>
                @endif
            </section>
        @endif
        @break

    @case('whatsapp')
        @if($wa)
            <section class="sf-block sf-wa-cta">
                <i class="fa-brands fa-whatsapp sf-wa-cta-ic"></i>
                <div class="sf-wa-cta-txt">
                    @if($title)<h2>{{ $title }}</h2>@endif
                    @if($b['text'])<p>{{ $b['text'] }}</p>@endif
                </div>
                <a class="sf-wa-btn" href="{{ $store->whatsappLink('Hi ' . $store->name . ', I would like to place an order.') }}" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i> {{ $b['button_text'] ?: 'Chat on WhatsApp' }}</a>
            </section>
        @endif
        @break

    @case('contact')
        @php $mapLink = $store->map_url ?: ($store->address ? 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($store->address) : null); @endphp
        @if($store->contact_phone || $wa || $store->contact_email || $store->address || $store->business_hours || $page)
            <section class="sf-block sf-contact">
                @if($page)<h1>{{ $title ?: 'Contact us' }}</h1>@elseif($title)<div class="sf-block-head"><h2>{{ $title }}</h2></div>@endif
                <div class="sf-contact-grid">
                    @if($store->contact_phone)
                        <a class="sf-contact-card" href="tel:{{ preg_replace('/[^0-9+]/', '', $store->contact_phone) }}"><i class="fa fa-phone"></i><span><b>Call us</b>{{ $store->contact_phone }}</span></a>
                    @endif
                    @if($wa)
                        <a class="sf-contact-card wa" href="{{ $wa }}" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i><span><b>WhatsApp</b>{{ $store->whatsapp_number }}</span></a>
                    @endif
                    @if($store->contact_email)
                        <a class="sf-contact-card" href="mailto:{{ $store->contact_email }}"><i class="fa fa-envelope"></i><span><b>Email</b>{{ $store->contact_email }}</span></a>
                    @endif
                    @if($store->address)
                        <a class="sf-contact-card" href="{{ $mapLink }}" target="_blank" rel="noopener"><i class="fa fa-location-dot"></i><span><b>Visit us</b>{{ $store->address }}<em>Open in Maps <i class="fa fa-arrow-up-right-from-square"></i></em></span></a>
                    @elseif($store->map_url)
                        <a class="sf-contact-card" href="{{ $store->map_url }}" target="_blank" rel="noopener"><i class="fa fa-map-location-dot"></i><span><b>Find us</b><em>Open in Maps <i class="fa fa-arrow-up-right-from-square"></i></em></span></a>
                    @endif
                    @if($store->business_hours)
                        <div class="sf-contact-card"><i class="fa fa-clock"></i><span><b>Opening hours</b><span class="sf-pre">{{ $store->business_hours }}</span></span></div>
                    @endif
                </div>
                @if($page && ! $store->contact_phone && ! $wa && ! $store->contact_email && ! $store->address)
                    <p class="sf-muted">Contact details will appear here soon.</p>
                @endif
            </section>
        @endif
        @break

@endswitch
