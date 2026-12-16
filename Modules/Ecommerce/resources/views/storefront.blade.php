@php
    use Modules\Ecommerce\Models\Store;

    $currency = $store->currency ?: '';
    $title    = $store->seo_title ?: $store->name;
    // Website builder: one variant per part, each applied as a body class (hd-*, hero-*, sl-*, card-*, sp-*, pd-*, cart-*, co-*, ft-*).
    // Loading screen (ld-*) and animations (mo-*) are off unless the owner picked them.
    $L        = $layout + ['loader' => 'none', 'motion' => 'none', 'chat' => 'none', 'info' => 'sidebar', 'contact' => 'cards', 'about' => 'side', 'faq' => 'accordion'];
    $blocks   = collect($sections ?? Store::normalizeSections(Store::defaultSections()));
    $pages    = $pages ?? [];
    $socials  = $store->socialLinks();
    $wa       = $store->whatsappLink();
    // Chat box (Website Design → Chat box). When it is on it has WhatsApp inside, so the WhatsApp button steps aside.
    $chat     = $chatbot ?? $store->resolvedChatbot();
    // Contact page (Website Design → Contact page): details, map, branches and the contact form.
    $cp       = $contactPage ?? $store->resolvedContactPage();
    $chatOn   = $L['chat'] !== 'none';
    $waChat   = $wa && ($store->whatsapp_chat ?? true) && ! $chatOn;
    $colFoot  = in_array($L['footer'], ['columns', 'dark', 'brand'], true);
    $categories  = collect($categories ?? []);
    $brands      = collect($brands ?? []);
    $productList = collect($products);
    $hasDeals    = $productList->contains(fn ($p) => ($p['compare_at_price'] ?? 0) > $p['price']);

    // Top-level categories (tiles, menus), each with the photo of its first product and its subcategories.
    $tileCats = $categories->whereNull('parent_id');
    $catTiles = ($tileCats->isNotEmpty() ? $tileCats : $categories)->map(fn ($c) => [
        'id'       => $c['id'],
        'name'     => $c['name'],
        'image'    => $productList->first(fn ($p) => ! empty($p['image_url']) && collect($p['category_ids'] ?? [])->contains($c['id']))['image_url'] ?? null,
        'children' => $categories->where('parent_id', $c['id'])->values()->all(),
    ])->values();

    // Navbars with a category bar, and navbars with a strip on top (contact links, or the announcement).
    $catBar   = in_array($L['header'], ['market', 'store', 'pills'], true);
    $topBar   = in_array($L['header'], ['market', 'store', 'pills', 'promo'], true);
    // "Offer strip" shows the announcement inside its strip; "Category menu" shows it under the navbar.
    $announce = $store->announcement && $L['header'] !== 'promo' ? $store->announcement : null;
    $annBelow = $L['header'] === 'inline';
    // "Over the photo" navbar sits on the hero only when there is a full-width one.
    $overHero = $L['header'] === 'overlay' && $L['hero'] === 'full';

    // Blocks that also have their own page (#about, #contact, #faq), even when hidden on the homepage.
    $blockOf      = fn ($type) => $blocks->firstWhere('type', $type) ?? Store::blankBlock($type);
    $faqBlock     = $blockOf('faq');
    $hasFaq       = count($faqBlock['items'] ?? []) > 0;
    $aboutBlock   = $blockOf('about');
    $hasAboutPage = (bool) (($aboutBlock['text'] ?? null) ?: $store->about);

    $menu = array_filter([
        ['#shop', 'Shop', 'fa-bag-shopping'],
        $hasAboutPage ? ['#about', 'About', 'fa-store'] : null,
        $hasFaq ? ['#faq', 'FAQ', 'fa-circle-question'] : null,
        ['#contact', 'Contact', 'fa-envelope'],
        ['#track', 'Track order', 'fa-truck-fast'],
    ]);
    $helpLinks = array_merge(
        [['#contact', 'Contact us'], ['#track', 'Track your order']],
        $hasFaq ? [['#faq', 'FAQ']] : [],
        collect($pages)->map(fn ($pg, $k) => ['#page-' . $k, $pg['title']])->values()->all(),
    );
    // Side menu of the info pages (help centre): every page a customer may look for.
    $infoNav = array_merge(
        [['#contact', 'Contact us', 'fa-headset']],
        $hasAboutPage ? [['#about', 'About us', 'fa-store']] : [],
        $hasFaq ? [['#faq', 'FAQ', 'fa-circle-question']] : [],
        [['#track', 'Track your order', 'fa-truck-fast']],
        collect($pages)->map(fn ($pg, $k) => ['#page-' . $k, $pg['title'], [
            'shipping' => 'fa-truck', 'returns' => 'fa-rotate-left', 'privacy' => 'fa-user-shield', 'terms' => 'fa-scale-balanced',
        ][$k] ?? 'fa-file-lines'])->values()->all(),
    );

    // Web fonts used by some looks.
    $fonts = Store::FONTS;
    $socialName = fn ($net) => ['x-twitter' => 'X'][$net] ?? ucfirst($net);
    $tel = fn ($n) => preg_replace('/[^0-9+]/', '', (string) $n);
@endphp
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>{{ $title }}</title>
@if($store->seo_description)<meta name="description" content="{{ $store->seo_description }}">@endif
<meta property="og:title" content="{{ $title }}">
@if($store->seo_description)<meta property="og:description" content="{{ $store->seo_description }}">@endif
@if($store->banner_url)<meta property="og:image" content="{{ $store->banner_url }}">@endif
@if($store->logo_url)<link rel="icon" href="{{ $store->logo_url }}">@endif
<meta name="theme-color" content="{{ $store->theme_color ?: '#7c3aed' }}">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
@isset($fonts[$template])
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family={{ $fonts[$template] }}&display=swap">
@endisset
@include('ecommerce::partials.styles')
</head>
<body class="tpl-{{ $template }}{{ $overHero ? ' hd-over' : '' }} hd-{{ $L['header'] }} hero-{{ $L['hero'] }} sl-{{ $L['slide'] }} card-{{ $L['card'] }} sp-{{ $L['shop'] }} pd-{{ $L['product'] }} cart-{{ $L['cart'] }} co-{{ $L['checkout'] }} ft-{{ $L['footer'] }} ld-{{ $L['loader'] }} mo-{{ $L['motion'] }} chat-{{ $L['chat'] }} ip-{{ $L['info'] }} ct-{{ $L['contact'] }} ab-{{ $L['about'] }} fq-{{ $L['faq'] }}">

@if($store->is_published && in_array($L['loader'], ['spinner', 'logo', 'bar', 'dots'], true))
    {{-- Loading screen: hidden by the script once the page has loaded (and by CSS after a few seconds, just in case). --}}
    <div class="sf-loader" id="sf-loader" aria-hidden="true">
        @if($L['loader'] === 'bar')
            <span class="sf-loader-bar"></span>
        @elseif($L['loader'] === 'logo')
            @if($store->logo_url)<img class="sf-loader-logo" src="{{ $store->logo_url }}" alt="">@else<span class="sf-loader-name">{{ $store->name }}</span>@endif
        @elseif($L['loader'] === 'dots')
            <span class="sf-loader-dots"><i></i><i></i><i></i></span>
        @else
            <span class="sf-loader-spin"></span>
        @endif
    </div>
    {{-- Safety nets: lift the loading screen even if the page script below fails, and never show it without JS. --}}
    <script>setTimeout(function () { document.documentElement.classList.add('sf-loaded'); }, 3000);</script>
    <noscript><style>#sf-loader{display:none}</style></noscript>
@endif

@if(! $store->is_published)
    <div class="sf-main" style="text-align:center;padding-top:120px">
        @if($store->logo_url)<img src="{{ $store->logo_url }}" alt="" style="width:72px;height:72px;border-radius:16px;object-fit:cover">@endif
        <h1 style="margin:14px 0 6px">{{ $store->name }}</h1>
        <p style="color:var(--muted)">Our online store is opening soon. Please check back later.</p>
        @if($wa)<p><a class="sf-wa-btn" href="{{ $wa }}" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i> Chat with us on WhatsApp</a></p>@endif
    </div>
@else
    @if($announce && ! $annBelow)<div class="sf-announce">{{ $announce }}</div>@endif

    {{-- Strip above the navbar: contact links (Marketplace / Store), a welcome line (Category pills) or the announcement (Offer strip) --}}
    @if($topBar)
        <div class="sf-topbar">
            <div class="sf-topbar-in">
                <span class="sf-topbar-info">
                    @if($L['header'] === 'pills')
                        <span>Welcome to {{ $store->name }}{{ $store->tagline ? ' - ' . $store->tagline : '' }}</span>
                    @else
                        @if($store->contact_phone)<a href="tel:{{ $tel($store->contact_phone) }}"><i class="fa fa-phone"></i> {{ $store->contact_phone }}</a>@endif
                        @if($store->contact_email && $L['header'] !== 'promo')<a href="mailto:{{ $store->contact_email }}"><i class="fa fa-envelope"></i> {{ $store->contact_email }}</a>@endif
                        @if(! $store->contact_phone && ! $store->contact_email && $store->tagline && $L['header'] !== 'promo')<span>{{ $store->tagline }}</span>@endif
                    @endif
                </span>
                @if($L['header'] === 'promo')
                    <span class="sf-topbar-offer">{{ $store->announcement ?: ($store->tagline ?: 'Welcome to ' . $store->name) }} <a href="#shop" data-fresh @if($hasDeals) data-shop-all="sale" @endif>Shop now</a></span>
                @endif
                <nav class="sf-topbar-links" aria-label="Help">
                    <a href="#track"><i class="fa fa-truck-fast"></i> Track order</a>
                    @if($hasDeals && $L['header'] === 'pills')<a href="#shop" data-fresh data-shop-all="sale"><i class="fa fa-tags"></i> All offers</a>@endif
                    <a href="#contact"><i class="fa fa-headset"></i> Help</a>
                    @if($wa && $L['header'] !== 'pills')<a href="{{ $wa }}" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i> WhatsApp</a>@endif
                </nav>
            </div>
        </div>
    @endif

    {{-- ── Navbar ── --}}
    <header class="sf-head">
        <div class="sf-head-in">
            <button class="sf-icon-btn sf-menu-btn" id="sf-menu-open" type="button" aria-label="Menu"><i class="fa fa-bars"></i></button>
            <a class="sf-brand" href="#" data-home>
                @if($store->logo_url)<img src="{{ $store->logo_url }}" alt="">@endif
                <span>{{ $store->name }}</span>
            </a>
            @if($L['header'] === 'promo')@include('ecommerce::partials.allcats', ['label' => 'Categories'])@endif
            @if($L['header'] === 'inline')
                {{-- Category menu: categories right in the navbar, subcategories on hover --}}
                <nav class="sf-nav-cats" aria-label="Categories">
                    @foreach($catTiles->take(7) as $c)
                        <div class="sf-nc">
                            <a href="#c-{{ $c['id'] }}" data-fresh>{{ $c['name'] }}@if($c['children']) <i class="fa fa-chevron-down"></i>@endif</a>
                            @if($c['children'])
                                <div class="sf-nc-sub">@foreach($c['children'] as $k)<a href="#c-{{ $k['id'] }}" data-fresh>{{ $k['name'] }}</a>@endforeach</div>
                            @endif
                        </div>
                    @endforeach
                    @if($catTiles->count() > 7 || $catTiles->isEmpty())<div class="sf-nc"><a href="#shop" data-fresh>{{ $catTiles->isEmpty() ? 'Shop' : 'More' }} <i class="fa fa-chevron-right"></i></a></div>@endif
                </nav>
            @endif
            <nav class="sf-nav" aria-label="Main">
                @foreach($menu as [$href, $label])<a href="{{ $href }}" @if($href === '#shop') data-fresh @endif>{{ $label }}</a>@endforeach
            </nav>
            <form class="sf-search" id="sf-search" role="search" autocomplete="off">
                <i class="fa fa-magnifying-glass"></i>
                <input type="search" id="sf-q" placeholder="Search products, brands and categories..." aria-label="Search products">
                <button type="submit" class="sf-search-go" aria-label="Search"><i class="fa fa-magnifying-glass"></i><span> Search</span></button>
                <div class="sf-suggest" id="sf-suggest" hidden></div>
            </form>
            <div class="sf-head-icons">
                <a class="sf-icon-btn sf-head-track" href="#track" aria-label="Track order"><i class="fa fa-truck-fast"></i><small>Track</small></a>
                <a class="sf-icon-btn" href="#wishlist" aria-label="Wishlist"><i class="fa-regular fa-heart"></i><small>Wishlist</small><span class="sf-dot-n" id="sf-wcount" hidden>0</span></a>
                <button class="sf-cart-btn" id="sf-cart-open" type="button" aria-label="Cart">
                    <i class="fa fa-bag-shopping"></i><span class="lbl">Cart</span><span class="sf-cart-count" id="sf-count">0</span>
                </button>
            </div>
        </div>
        @if($catBar)
            <nav class="sf-catbar" aria-label="Categories">
                <div class="sf-catbar-in">
                    @include('ecommerce::partials.allcats', ['label' => 'All categories'])
                    <div class="sf-catbar-links">
                        @foreach($catTiles->take(8) as $c)<a href="#c-{{ $c['id'] }}" data-fresh>{{ $c['name'] }}@if($c['children'] && $L['header'] === 'pills') <i class="fa fa-chevron-down"></i>@endif</a>@endforeach
                    </div>
                    @if($hasDeals)<a class="sf-catbar-deal" href="#shop" data-fresh data-shop-all="sale"><i class="fa fa-bolt"></i> Deals</a>@endif
                </div>
            </nav>
        @endif
    </header>
    @if($announce && $annBelow)<div class="sf-announce sf-announce-below"><i class="fa fa-fire"></i> {{ $announce }}</div>@endif

    {{-- Side menu (mobile, and navbars without inline links) --}}
    <div class="sf-menu-bg" id="sf-menu-bg"></div>
    <aside class="sf-menu" aria-label="Menu">
        <div class="sf-drawer-head"><span>{{ $store->name }}</span><button class="sf-x" id="sf-menu-close" type="button" aria-label="Close">&times;</button></div>
        <nav class="sf-menu-body">
            <a href="#" data-home><i class="fa fa-house"></i> Home</a>
            @foreach($menu as [$href, $label, $icon])<a href="{{ $href }}" @if($href === '#shop') data-fresh @endif><i class="fa {{ $icon }}"></i> {{ $label }}</a>@endforeach
            <a href="#wishlist"><i class="fa fa-heart"></i> Wishlist</a>
            @if($catTiles->isNotEmpty())
                <div class="sf-menu-title">Categories</div>
                @foreach($catTiles->take(16) as $c)<a href="#c-{{ $c['id'] }}" data-fresh><i class="fa fa-tag"></i> {{ $c['name'] }}</a>@endforeach
            @endif
            @if($pages)
                <div class="sf-menu-title">Help</div>
                @foreach($pages as $k => $pg)<a href="#page-{{ $k }}"><i class="fa fa-file-lines"></i> {{ $pg['title'] }}</a>@endforeach
            @endif
            @if($wa)<a class="sf-menu-wa" href="{{ $wa }}" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i> Chat on WhatsApp</a>@endif
        </nav>
    </aside>

    {{-- ── Hero ── --}}
    @if($L['hero'] !== 'none')
        <section class="sf-hero">
            @if($L['hero'] === 'compact')
                <div class="sf-hero-compact">
                    <h1>{{ $store->name }}</h1>
                    @if($store->tagline)<p>{{ $store->tagline }}</p>@endif
                    <a class="sf-slide-btn" href="#shop" data-fresh>Shop now <i class="fa fa-arrow-right"></i></a>
                </div>
            @elseif($L['hero'] === 'split')
                <div class="sf-hero-split">
                    <div class="sf-hero-copy">
                        <h1>{{ $store->name }}</h1>
                        @if($store->tagline)<p>{{ $store->tagline }}</p>@endif
                        <a class="sf-slide-btn" href="#shop" data-fresh>Shop now <i class="fa fa-arrow-right"></i></a>
                    </div>
                    <div class="sf-hero-media">@include('ecommerce::partials.hero-media', ['plain' => true])</div>
                </div>
            @elseif($L['hero'] === 'sidebar')
                <div class="sf-hero-side{{ $catTiles->isEmpty() ? ' no-cats' : '' }}">
                    @if($catTiles->isNotEmpty())
                        <nav class="sf-hero-cats" aria-label="Categories">
                            <div class="sf-hero-cats-title"><i class="fa fa-bars"></i> Categories</div>
                            @foreach($catTiles->take(10) as $c)<a href="#c-{{ $c['id'] }}" data-fresh><span>{{ $c['name'] }}</span><i class="fa fa-chevron-right"></i></a>@endforeach
                            <a href="#shop" class="more" data-fresh>All products <i class="fa fa-arrow-right"></i></a>
                        </nav>
                    @endif
                    <div class="sf-hero-media">@include('ecommerce::partials.hero-media', ['plain' => false])</div>
                </div>
            @else
                @include('ecommerce::partials.hero-media', ['plain' => false])
            @endif
        </section>
    @endif

    {{-- ── Homepage sections (Website Design → Homepage sections) ── --}}
    <main class="sf-main" id="sf-home">
        @foreach($blocks as $b)
            @if($b['on'])@include('ecommerce::partials.block', ['b' => $b, 'page' => false])@endif
        @endforeach
        @if($blocks->where('on', true)->whereIn('type', ['featured', 'sale', 'new', 'products', 'category'])->isEmpty() && $productList->isNotEmpty())
            <div class="sf-home-shop"><a class="sf-slide-btn" href="#shop" data-fresh>Browse all {{ $productList->count() }} products <i class="fa fa-arrow-right"></i></a></div>
        @endif
    </main>

    {{-- Full-page views: shop, product, checkout, wishlist, order tracking, info pages --}}
    <section class="sf-view" id="sf-view" hidden></section>

    {{-- Info pages, shown by the router (#about, #contact, #faq, #page-*) --}}
    <template id="sf-pg-contact">@include('ecommerce::partials.contact-page', ['cp' => $cp, 'cBlock' => $blockOf('contact')])</template>
    @if($hasAboutPage)<template id="sf-pg-about">@include('ecommerce::partials.block', ['b' => $aboutBlock, 'page' => true])</template>@endif
    @if($hasFaq)<template id="sf-pg-faq">@include('ecommerce::partials.block', ['b' => $faqBlock, 'page' => true])</template>@endif
    @foreach($pages as $k => $pg)
        <template id="sf-pg-page-{{ $k }}"><article class="sf-block sf-doc"><h1>{{ $pg['title'] }}</h1><div class="sf-rich">{!! $pg['body'] !!}</div></article></template>{{-- body is cleaned by RichText::toHtml --}}
    @endforeach
    <template id="sf-pg-nav">
        <div class="sf-info-nav-title">Help &amp; information</div>
        @foreach($infoNav as [$href, $label, $icon])<a href="{{ $href }}"><i class="fa {{ $icon }}"></i> {{ $label }}</a>@endforeach
        @if($wa)<a class="sf-info-wa" href="{{ $wa }}" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i> Chat on WhatsApp</a>@endif
    </template>
    {{-- Shipping / returns text for the product page's "Delivery & returns" tab --}}
    @foreach(collect($pages)->only(['shipping', 'returns']) as $k => $pg)
        <template id="sf-pd-policy-{{ $k }}"><details class="sf-qa sf-pd-policy"><summary>{{ $pg['title'] }}<i class="fa fa-chevron-down"></i></summary><div class="sf-rich">{!! $pg['body'] !!}</div></details></template>
    @endforeach

    {{-- ── Footer ── --}}
    @if($colFoot)
        <footer class="sf-foot sf-foot-cols">
            <div class="sf-foot-in">
                <div>
                    <div class="sf-brand">@if($store->logo_url)<img src="{{ $store->logo_url }}" alt="">@endif<span>{{ $store->name }}</span></div>
                    @if($store->about || $store->tagline)<p>{{ \Illuminate\Support\Str::limit($store->about ?: $store->tagline, 200) }}</p>@endif
                    <div class="sf-foot-social">
                        @foreach($socials as $net => $link)<a href="{{ $link }}" target="_blank" rel="noopener" aria-label="{{ $socialName($net) }}"><i class="fa-brands fa-{{ $net }}"></i></a>@endforeach
                        @if($wa)<a href="{{ $wa }}" target="_blank" rel="noopener" aria-label="WhatsApp"><i class="fa-brands fa-whatsapp"></i></a>@endif
                    </div>
                </div>
                <div>
                    <h4>Shop</h4>
                    <a href="#shop" data-fresh>All products</a>
                    @foreach($catTiles->take(5) as $c)<a href="#c-{{ $c['id'] }}" data-fresh>{{ $c['name'] }}</a>@endforeach
                    <a href="#wishlist">Wishlist</a>
                </div>
                <div>
                    <h4>Help</h4>
                    @foreach($helpLinks as [$href, $label])<a href="{{ $href }}">{{ $label }}</a>@endforeach
                    @if($hasAboutPage)<a href="#about">About us</a>@endif
                </div>
                <div>
                    <h4>Contact</h4>
                    @if($store->contact_phone)<div><i class="fa fa-phone"></i> <a href="tel:{{ $tel($store->contact_phone) }}">{{ $store->contact_phone }}</a></div>@endif
                    @if($wa)<div><i class="fa-brands fa-whatsapp"></i> <a href="{{ $wa }}" target="_blank" rel="noopener">{{ $store->whatsapp_number }}</a></div>@endif
                    @if($store->contact_email)<div><i class="fa fa-envelope"></i> <a href="mailto:{{ $store->contact_email }}">{{ $store->contact_email }}</a></div>@endif
                    @if($store->address)<div><i class="fa fa-location-dot"></i> {{ $store->address }}</div>@endif
                    @if($store->business_hours)<div><i class="fa fa-clock"></i> <span class="sf-pre">{{ $store->business_hours }}</span></div>@endif
                    @if(! $store->contact_phone && ! $wa && ! $store->contact_email && ! $store->address)<div>-</div>@endif
                </div>
            </div>
            <div class="sf-foot-copy">&copy; {{ date('Y') }} {{ $store->name }}. All rights reserved.</div>
        </footer>
    @else
        <footer class="sf-foot">
            <nav class="sf-foot-links">@foreach($helpLinks as [$href, $label])<a href="{{ $href }}">{{ $label }}</a>@endforeach</nav>
            <div class="sf-foot-social">
                @foreach($socials as $net => $link)<a href="{{ $link }}" target="_blank" rel="noopener" aria-label="{{ $socialName($net) }}"><i class="fa-brands fa-{{ $net }}"></i></a>@endforeach
                @if($wa)<a href="{{ $wa }}" target="_blank" rel="noopener" aria-label="WhatsApp"><i class="fa-brands fa-whatsapp"></i></a>@endif
            </div>
            <div>&copy; {{ date('Y') }} {{ $store->name }}</div>
        </footer>
    @endif

    @if($waChat)
        <a class="sf-wa-float" href="{{ $store->whatsappLink('Hi ' . $store->name . '!') }}" target="_blank" rel="noopener" aria-label="Chat on WhatsApp"><i class="fa-brands fa-whatsapp"></i></a>
    @endif

    @if($chatOn)
        @php
            $chatName = $chat['name'] ?: $store->name;
            // Everything the chat helper answers from: the owner's questions, the FAQ section and Store Setup.
            $chatCfg = [
                'name'        => $chatName,
                'welcome'     => $chat['welcome'],
                'greeting'    => $chat['greeting'],
                'teaser'      => $chat['teaser'],
                'showContact' => $chat['show_contact'],
                'smart'       => $chat['smart'],
                'products'    => $chat['products'],
                'fallback'    => $chat['fallback'],
                'questions'   => $chat['questions'],
                'faq'         => $chat['use_faq'] ? array_values($faqBlock['items'] ?? []) : [],
                'contact'     => [
                    'phone'   => $store->contact_phone,
                    'tel'     => $store->contact_phone ? $tel($store->contact_phone) : null,
                    'wa'      => $wa ? $store->whatsappLink('Hi ' . $store->name . '!') : null,
                    'waNo'    => $store->whatsapp_number,
                    'email'   => $store->contact_email,
                    'address' => $store->address,
                    'hours'   => $store->business_hours,
                    'map'     => $store->map_url,
                ],
            ];
        @endphp
        {{-- Chat box: button, greeting bubble and chat window. The script below fills the messages. --}}
        @php
            // Chat colour: the owner's pick, or the look's brand colour. Text and icons on it stay readable.
            $chatVars = '--cc:' . ($chat['color'] ?: 'var(--accent)')
                . ';--cc-on:' . ($chat['color'] ? Store::readableOn($chat['color']) : 'var(--on-accent)')
                . ($chat['icon_color'] ? ';--cc-icx:' . $chat['icon_color'] : '');
        @endphp
        <div class="sf-chat pos-{{ $chat['position'] }} btn-{{ $chat['button_size'] }} shape-{{ $chat['button_shape'] }} win-{{ $chat['window_size'] }} box-{{ $chat['window_shape'] ?? 'rounded' }}" id="sf-chat" style="{{ $chatVars }}">
            <div class="sf-chat-win" id="sf-chat-win" role="dialog" aria-label="Chat with {{ $chatName }}">
                <header class="sf-chat-head">
                    <span class="sf-chat-av">
                        @if($chat['avatar'] === 'logo' && $store->logo_url)<img src="{{ $store->logo_url }}" alt="">@else<i class="fa {{ $chat['avatar'] === 'logo' ? 'fa-headset' : $chat['avatar'] }}"></i>@endif
                    </span>
                    <div class="sf-chat-who"><b>{{ $chatName }}</b><small><i></i> Online - we reply right away</small></div>
                    <button class="sf-chat-x" id="sf-chat-x" type="button" aria-label="Close chat">&times;</button>
                    <div class="sf-chat-hello" id="sf-chat-hello"></div>
                </header>
                <div class="sf-chat-body" id="sf-chat-body" aria-live="polite"></div>
                <div class="sf-chat-sugg" id="sf-chat-sugg" aria-label="Suggested questions"></div>
                <form class="sf-chat-form" id="sf-chat-form" autocomplete="off">
                    <input type="text" id="sf-chat-in" maxlength="300" placeholder="Type your question..." aria-label="Your question">
                    <button type="submit" aria-label="Send"><i class="fa fa-paper-plane"></i></button>
                </form>
            </div>
            <button class="sf-chat-btn" id="sf-chat-btn" type="button" aria-expanded="false" aria-controls="sf-chat-win" aria-label="Chat with us">
                <i class="fa {{ $chat['icon'] }} ic-open"></i><i class="fa fa-xmark ic-x"></i><span class="sf-chat-lbl">{{ $chat['button_text'] }}</span><i class="sf-chat-ping"></i>
            </button>
        </div>
    @endif

    {{-- Cart panel: side cart, mini cart or popup cart (Website Design → Cart); also holds the "Side drawer" checkout --}}
    <div class="sf-drawer-bg" id="sf-bg"></div>
    <aside class="sf-drawer" aria-label="Cart">
        <div class="sf-drawer-head">
            <span class="sf-drawer-ttl"><i class="fa fa-bag-shopping"></i> <span id="sf-drawer-title">Your cart</span> <small id="sf-drawer-n"></small></span>
            <button class="sf-x" id="sf-close" type="button" aria-label="Close">&times;</button>
        </div>
        <div class="sf-drawer-body" id="sf-drawer-body"></div>
        <div class="sf-drawer-foot" id="sf-drawer-foot" hidden></div>
    </aside>

    {{-- Popup used by the "Quick view" product page and the "Popup" checkout --}}
    <div class="sf-modal-bg" id="sf-mbg"></div>
    <div class="sf-modal" id="sf-modal" role="dialog" aria-modal="true">
        <button class="sf-x sf-modal-x" id="sf-mclose" type="button" aria-label="Close">&times;</button>
        <div class="sf-modal-body" id="sf-modal-body"></div>
    </div>

    <div class="sf-toast" id="sf-toast" role="status"></div>

    <script>
    (function () {
      'use strict';
      const PRODUCTS = @json($productList->values());
      const CATS     = @json($categories->values());
      const BRANDS   = @json($brands->values());
      const CUR      = @json($currency);
      // flat = island-wide fee; local = fee for the shop's own towns (only when towns are set).
      const SHIP     = {flat: {{ (float) $store->shipping_flat_rate }}, local: {{ (float) $store->local_shipping_rate }}, towns: @json($store->shopTowns()), freeOver: @json($store->free_shipping_over !== null ? (float) $store->free_shipping_over : null)};
      const MIN      = @json($store->min_order_amount !== null ? (float) $store->min_order_amount : null);
      const PAY      = @json($payMethods);
      // Extra checkout fields added by the store owner (Store Setup > Checkout fields).
      const XFIELDS  = @json($store->checkoutFields());
      const BANK     = @json(\Modules\Ecommerce\Support\RichText::toHtml($store->bank_transfer_details)); // cleaned HTML, safe to insert
      const CHECKOUT = @json(route('ecommerce.storefront.checkout', ['slug' => $store->slug]));
      const CONTACT  = @json(route('ecommerce.storefront.contact', ['slug' => $store->slug]));
      const TRACK    = @json(route('ecommerce.storefront.track', ['slug' => $store->slug]));
      const LAYOUT   = @json($L);
      // Website Design preview (desktop builder): sample cart, no saving, the builder picks the page.
      const PREVIEW  = @json(! empty($preview));
      const STORE    = @json($store->name);
      const PHONE    = @json($store->contact_phone);
      const POLICY   = @json(collect($pages)->map(fn ($pg) => $pg['title']));
      const TITLE    = @json($title);
      const WA       = @json($wa);
      const CHAT     = @json($chatOn ? $chatCfg : null);
      const KEY      = 'sf-cart-' + @json($store->slug);
      const WKEY     = 'sf-wish-' + @json($store->slug);
      const SKEY     = 'sf-seen-' + @json($store->slug);
      const PER_PAGE = 24;
      const byId     = Object.fromEntries(PRODUCTS.map(p => [p.id, p]));
      const catById  = Object.fromEntries(CATS.map(c => [c.id, c]));
      const brandById = Object.fromEntries(BRANDS.map(b => [b.id, b]));
      const $  = s => document.querySelector(s);
      const $$ = s => [...document.querySelectorAll(s)];
      const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
      const money = n => (CUR ? CUR + ' ' : '') + (Number(n) || 0).toFixed(2);
      const HAS_PAGE = LAYOUT.product !== 'off';
      const waLink = text => WA ? WA + '?text=' + encodeURIComponent(text) : null;
      const productUrl = p => location.origin + location.pathname + '#p-' + p.id;
      const discount = p => p.compare_at_price && p.compare_at_price > p.price ? Math.round((1 - p.price / p.compare_at_price) * 100) : 0;
      const shortText = t => { t = String(t).replace(/\s+/g, ' ').trim(); return t.length > 80 ? t.slice(0, 80).trim() + '...' : t; };
      // Products with variants (Size, Color...) are one card; the customer picks the option on the product page.
      const hasOpts = p => !!(p && p.variants && p.variants.length);
      const fromTxt = p => hasOpts(p) && p.price_max > p.price ? 'From ' : '';
      // Cart keys: "listingId", or "listingId:variantId" for a chosen option (Blue / M).
      const keyOf = (pid, vid) => vid ? pid + ':' + vid : String(pid);
      function lineOf(key) {
        const [pid, vid] = String(key).split(':');
        const p = byId[pid];
        if (!p) return null;
        if (!hasOpts(p)) return vid ? null : { key, p, v: null, title: p.title, label: '', price: p.price, compare_at_price: p.compare_at_price, image_url: p.image_url };
        const v = p.variants.find(x => String(x.id) === vid);
        if (!v) return null;
        return { key, p, v, title: p.title + ' - ' + v.label, label: v.label, price: v.price, compare_at_price: v.compare_at_price, image_url: v.image_url || p.image_url };
      }
      const plural = (n, w) => n + ' ' + w + (n === 1 ? '' : 's');

      function toast(msg) {
        const t = $('#sf-toast');
        t.textContent = msg; t.classList.add('on');
        clearTimeout(toast.t); toast.t = setTimeout(() => t.classList.remove('on'), 2200);
      }

      // ── Loading screen (ld-*): shown for at least a moment, hidden once the page has loaded
      // (at most 0.6s after this script runs, so slow photos and fonts never hold the customer back).
      // A tiny script next to the loader and CSS hide it after 3s even if this script fails.
      const ROOT = document.documentElement;
      const OVERLAY_LOADER = ['spinner', 'logo', 'bar', 'dots'].includes(LAYOUT.loader);
      let loadedRun = false;
      function pageLoaded() {
        if (loadedRun) return;
        loadedRun = true;
        setTimeout(() => {
          ROOT.classList.add('sf-loaded');
          if (rvIo) $$('[data-rv]').forEach(el => rvIo.observe(el)); // animations start as the screen lifts
        }, Math.max(0, 500 - performance.now()));
      }
      if (document.readyState === 'complete') setTimeout(pageLoaded); else window.addEventListener('load', pageLoaded);
      setTimeout(pageLoaded, 600);

      // ── Animations (mo-*): sections and cards fade / rise / zoom / slide in as they scroll into view.
      // New content that appears in view later (wishlist heart, filter change) just shows, so it does not blink;
      // only the first load and page changes animate what is already on screen.
      const MOTION = ['fade', 'rise', 'zoom', 'slide'].includes(LAYOUT.motion)
        && 'IntersectionObserver' in window && !matchMedia('(prefers-reduced-motion: reduce)').matches;
      const RV_SEL = '.sf-hero, .sf-block, .sf-row-block, .sf-related, .sf-card, .sf-foot, .sf-view > *';
      let rvFreshUntil = Date.now() + 1000;
      const rvIo = MOTION ? new IntersectionObserver(entries => {
        entries.filter(en => en.isIntersecting)
          .sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top || a.boundingClientRect.left - b.boundingClientRect.left)
          .forEach((en, i) => {
            const el = en.target, delay = Math.min(i, 8) * 70;
            rvIo.unobserve(el);
            el.style.transitionDelay = delay + 'ms';
            el.classList.add('rv-in');
            // Done: back to its own styles (hover effects on cards keep working).
            setTimeout(() => { el.removeAttribute('data-rv'); el.classList.remove('rv-in'); el.style.transitionDelay = ''; el.setAttribute('data-rvd', ''); }, 750 + delay);
          });
      }, { rootMargin: '0px 0px -6% 0px' }) : null;
      function markReveal() {
        if (!rvIo) return;
        const fresh = Date.now() < rvFreshUntil;
        const waiting = OVERLAY_LOADER && !ROOT.classList.contains('sf-loaded');
        const marked = [];
        $$(RV_SEL).forEach(el => {
          if (el.hasAttribute('data-rv') || el.hasAttribute('data-rvd') || el.closest('.sf-drawer, .sf-modal-body')) return;
          if (!fresh) {
            const r = el.getBoundingClientRect();
            if (r.top < innerHeight && r.bottom > 0) { el.setAttribute('data-rvd', ''); return; }
          }
          marked.push(el);
        });
        if (!marked.length) return;
        // Hide them without a fade-out first, then let them animate in.
        ROOT.classList.add('rv-reset');
        marked.forEach(el => el.setAttribute('data-rv', ''));
        void document.body.offsetWidth;
        ROOT.classList.remove('rv-reset');
        if (!waiting) marked.forEach(el => rvIo.observe(el));
      }
      if (rvIo) {
        let rvQ = 0;
        new MutationObserver(() => { if (!rvQ) rvQ = requestAnimationFrame(() => { rvQ = 0; markReveal(); }); })
          .observe(document.body, { childList: true, subtree: true });
        window.addEventListener('hashchange', () => { rvFreshUntil = Date.now() + 600; });
      }

      // ── Slider ──
      (function slider() {
        const root = $('#sf-slider');
        if (!root) return;
        const slides = [...root.querySelectorAll('.sf-slide')];
        const dots   = [...root.querySelectorAll('.sf-dots button')];
        if (slides.length < 2) return;
        let i = 0, timer;
        const go = n => {
          i = (n + slides.length) % slides.length;
          slides.forEach((s, k) => { s.classList.toggle('on', k === i); s.setAttribute('aria-hidden', k === i ? 'false' : 'true'); });
          dots.forEach((d, k) => d.classList.toggle('on', k === i));
        };
        const play = () => { clearInterval(timer); timer = setInterval(() => go(i + 1), 5000); };
        root.querySelector('.prev').addEventListener('click', () => { go(i - 1); play(); });
        root.querySelector('.next').addEventListener('click', () => { go(i + 1); play(); });
        dots.forEach((d, k) => d.addEventListener('click', () => { go(k); play(); }));
        root.addEventListener('mouseenter', () => clearInterval(timer));
        root.addEventListener('mouseleave', play);
        play();
      })();

      // ── Cart, wishlist and recently viewed (kept in this browser) ──
      const load = (k, d) => { if (PREVIEW) return d; try { return JSON.parse(localStorage.getItem(k) || 'null') ?? d; } catch (_) { return d; } };
      let cart = load(KEY, {});
      // Preview: a sample cart so the cart and checkout pages show what customers will see.
      if (PREVIEW) PRODUCTS.filter(p => p.in_stock).slice(0, 2).forEach((p, k) => { cart[keyOf(p.id, hasOpts(p) ? p.variants.find(v => v.in_stock)?.id : 0)] = k + 1; });
      if (typeof cart !== 'object' || Array.isArray(cart)) cart = {};
      Object.keys(cart).forEach(k => { if (!lineOf(k)) delete cart[k]; }); // drop items (or options) no longer listed
      let wish = load(WKEY, []);
      if (!Array.isArray(wish)) wish = [];
      wish = wish.map(String).filter(id => byId[id]);
      let seen = load(SKEY, []);
      if (!Array.isArray(seen)) seen = [];
      seen = seen.map(String).filter(id => byId[id]);
      const save = () => { if (!PREVIEW) try { localStorage.setItem(KEY, JSON.stringify(cart)); localStorage.setItem(WKEY, JSON.stringify(wish)); localStorage.setItem(SKEY, JSON.stringify(seen)); } catch (_) {} renderCounts(); };
      const isWished = id => wish.includes(String(id));

      function renderCounts() {
        $('#sf-count').textContent = Object.values(cart).reduce((a, b) => a + b, 0);
        const w = $('#sf-wcount');
        w.textContent = wish.length; w.hidden = !wish.length;
      }

      const priceHtml = p => `${fromTxt(p)}${money(p.price)}${discount(p) ? `<s>${money(p.compare_at_price)}</s>` : ''}`;

      // ── Product card (shop grid, homepage rows, related products, wishlist) ──
      // Keep in step with partials/card.blade.php (server-rendered copy).
      function cardHtml(p) {
        const open = HAS_PAGE ? ` data-open="${p.id}" role="link" tabindex="0"` : '';
        const off  = discount(p);
        const w    = isWished(p.id);
        return `
          <article class="sf-card${HAS_PAGE ? ' clickable' : ''}">
            <div class="sf-card-img"${open}>
              ${p.image_url ? `<img src="${esc(p.image_url)}" alt="${esc(p.title)}" loading="lazy">` : '<i class="fa fa-image"></i>'}
              <span class="sf-badges">${off ? `<span class="sf-badge sale">-${off}%</span>` : ''}${p.is_featured ? '<span class="sf-badge">Featured</span>' : ''}${p.in_stock ? '' : '<span class="sf-badge out">Sold out</span>'}</span>
              ${off ? `<span class="sf-ribbon">${off}%<small>OFF</small></span>` : ''}
              <span class="sf-stock-pill${p.in_stock ? '' : ' no'}">${p.in_stock ? 'In stock' : 'Out of stock'}</span>
            </div>
            <button type="button" class="sf-wish${w ? ' on' : ''}" data-wish="${p.id}" aria-label="${w ? 'Remove from' : 'Save to'} wishlist" aria-pressed="${w}"><i class="fa${w ? '' : '-regular'} fa-heart"></i></button>
            <div class="sf-card-body">
              ${p.brand ? `<div class="sf-card-brand">${esc(p.brand.name)}</div>` : ''}
              <div class="sf-card-title"${open}>${esc(p.title)}</div>
              ${p.description ? `<p class="sf-card-desc">${esc(shortText(p.description))}</p>` : ''}
              <div class="sf-price">${priceHtml(p)}${off ? `<em class="sf-off">-${off}%</em>` : ''}</div>
              ${off ? `<div class="sf-save">Save ${money(p.compare_at_price - p.price)}</div>` : ''}
              ${hasOpts(p)
                ? `<button class="sf-add" data-open="${p.id}" ${p.in_stock ? '' : 'disabled'} aria-label="Choose options for ${esc(p.title)}">${p.in_stock ? '<i class="fa fa-sliders"></i><span> Choose options</span>' : '<span>Out of stock</span>'}</button>`
                : `<button class="sf-add" data-add="${p.id}" ${p.in_stock ? '' : 'disabled'} aria-label="Add ${esc(p.title)} to cart">${p.in_stock ? '<i class="fa fa-plus"></i><span> Add to cart</span>' : '<span>Out of stock</span>'}</button>`}
            </div>
          </article>`;
      }

      // ── Homepage product rows (Featured / On sale / New arrivals / More products / Category) ──
      const ROWS = {
        featured: () => PRODUCTS.filter(p => p.is_featured),
        sale:     () => PRODUCTS.filter(p => discount(p) > 0),
        new:      () => [...PRODUCTS].sort((a, b) => b.id - a.id),
        products: () => PRODUCTS,
        category: sec => PRODUCTS.filter(p => (p.category_ids || []).includes(Number(sec.dataset.cat))),
      };
      function fillRows() {
        $$('[data-row]').forEach(sec => {
          const list = (ROWS[sec.dataset.row]?.(sec) || []).slice(0, Number(sec.dataset.limit) || 8);
          sec.hidden = !list.length;
          sec.querySelector('[data-row-grid]').innerHTML = list.map(cardHtml).join('');
        });
      }

      // ── Shop page: categories, brands, price, stock, search, sort, pages ──
      const blankFilters = () => ({ cat: 0, brands: [], q: '', sort: '', stock: false, sale: false, featured: false, min: null, max: null, page: 1 });
      const f = Object.assign(blankFilters(), { view: load('sf-view', 'grid') === 'list' ? 'list' : 'grid' });
      function resetFilters() {
        Object.assign(f, blankFilters());
        $('#sf-q').value = '';
      }
      const SORTS = {
        'new':        (a, b) => b.id - a.id,
        'price-asc':  (a, b) => a.price - b.price,
        'price-desc': (a, b) => b.price - a.price,
        'name':       (a, b) => a.title.localeCompare(b.title),
        'discount':   (a, b) => discount(b) - discount(a),
      };
      const SORT_LABELS = [['', 'Best match'], ['new', 'Newest first'], ['price-asc', 'Price: low to high'], ['price-desc', 'Price: high to low'], ['discount', 'Biggest discount'], ['name', 'Name: A to Z']];
      const roots   = CATS.filter(c => !c.parent_id || !catById[c.parent_id]);
      const kidsOf  = id => CATS.filter(c => c.parent_id === id);
      const catCount = id => PRODUCTS.filter(p => (p.category_ids || []).includes(id)).length;
      const matchQ  = (p, q) => [p.title, p.description, p.brand?.name, p.sku].some(v => (v || '').toLowerCase().includes(q));

      function shopList() {
        const q = f.q.toLowerCase();
        const list = PRODUCTS.filter(p => (!f.cat || (p.category_ids || []).includes(f.cat))
          && (!f.brands.length || (p.brand && f.brands.includes(p.brand.id)))
          && (!q || matchQ(p, q))
          && (!f.stock || p.in_stock)
          && (!f.sale || discount(p) > 0)
          && (!f.featured || p.is_featured)
          && (f.min === null || p.price >= f.min)
          && (f.max === null || p.price <= f.max));
        return SORTS[f.sort] ? [...list].sort(SORTS[f.sort]) : list;
      }

      // Active filters as removable chips (not the category: that is the page itself).
      function chips() {
        const out = [];
        if (f.q) out.push(['q', `"${esc(f.q)}"`]);
        f.brands.forEach(id => brandById[id] && out.push(['brand:' + id, esc(brandById[id].name)]));
        if (f.min !== null || f.max !== null) out.push(['price', `${f.min !== null ? money(f.min) : money(0)} - ${f.max !== null ? money(f.max) : 'any'}`]);
        if (f.stock) out.push(['stock', 'In stock']);
        if (f.sale) out.push(['sale', 'On sale']);
        if (f.featured) out.push(['featured', 'Featured']);
        return out;
      }

      function filtersHtml() {
        const link = (c, sub) => `<a href="#c-${c.id}" class="sf-fcat${sub ? ' sub' : ''}${f.cat === c.id ? ' on' : ''}"><span>${esc(c.name)}</span><em>${catCount(c.id)}</em></a>`;
        const open = c => f.cat === c.id || kidsOf(c.id).some(k => k.id === f.cat);
        return `
          <div class="sf-filters-head"><b><i class="fa fa-sliders"></i> Filters</b><button type="button" class="sf-x" data-filters-close aria-label="Close">&times;</button></div>
          ${CATS.length ? `<div class="sf-fgroup"><h4>Categories</h4>
            <a href="#shop" class="sf-fcat${f.cat ? '' : ' on'}"><span>All products</span><em>${PRODUCTS.length}</em></a>
            ${roots.map(c => link(c) + (open(c) ? kidsOf(c.id).map(k => link(k, true)).join('') : '')).join('')}
          </div>` : ''}
          ${BRANDS.length ? `<div class="sf-fgroup"><h4>Brand</h4><div class="sf-fscroll">${BRANDS.map(b => `<label class="sf-chk"><input type="checkbox" data-f-brand="${b.id}" ${f.brands.includes(b.id) ? 'checked' : ''}> ${esc(b.name)}</label>`).join('')}</div></div>` : ''}
          <div class="sf-fgroup"><h4>Price${CUR ? ` (${esc(CUR)})` : ''}</h4>
            <form class="sf-price-f" id="sf-price-f">
              <input type="number" name="min" min="0" step="any" placeholder="Min" value="${f.min ?? ''}" aria-label="Lowest price">
              <span>-</span>
              <input type="number" name="max" min="0" step="any" placeholder="Max" value="${f.max ?? ''}" aria-label="Highest price">
              <button type="submit" aria-label="Apply price"><i class="fa fa-chevron-right"></i></button>
            </form>
          </div>
          <div class="sf-fgroup"><h4>Show only</h4>
            <label class="sf-chk"><input type="checkbox" data-f="stock" ${f.stock ? 'checked' : ''}> In stock</label>
            <label class="sf-chk"><input type="checkbox" data-f="sale" ${f.sale ? 'checked' : ''}> On sale</label>
            <label class="sf-chk"><input type="checkbox" data-f="featured" ${f.featured ? 'checked' : ''}> Featured</label>
          </div>
          ${chips().length || f.cat ? '<button type="button" class="sf-ghost sf-fclear" data-clear-filters><i class="fa fa-rotate-left"></i> Clear all filters</button>' : ''}`;
      }

      function pagerHtml(pages) {
        const nums = [...new Set([1, f.page - 1, f.page, f.page + 1, pages])].filter(n => n >= 1 && n <= pages).sort((a, b) => a - b);
        let prev = 0, html = '';
        nums.forEach(n => { if (n - prev > 1) html += '<span>...</span>'; html += `<button type="button" data-page="${n}" class="${n === f.page ? 'on' : ''}" aria-label="Page ${n}">${n}</button>`; prev = n; });
        return `<nav class="sf-pager" aria-label="Pages">
          <button type="button" data-page="${f.page - 1}" ${f.page === 1 ? 'disabled' : ''} aria-label="Previous page"><i class="fa fa-chevron-left"></i></button>${html}
          <button type="button" data-page="${f.page + 1}" ${f.page === pages ? 'disabled' : ''} aria-label="Next page"><i class="fa fa-chevron-right"></i></button></nav>`;
      }

      function crumbsHtml(parts) {
        return `<nav class="sf-crumbs" aria-label="Breadcrumb"><a href="#" data-home><i class="fa fa-house"></i> Home</a>${parts.map(([href, label]) => `<i class="fa fa-chevron-right"></i>${href ? `<a href="${href}">${esc(label)}</a>` : `<span>${esc(label)}</span>`}`).join('')}</nav>`;
      }

      function shopHtml() {
        const list  = shopList();
        const pages = Math.max(1, Math.ceil(list.length / PER_PAGE));
        f.page = Math.min(Math.max(1, f.page), pages);
        const shown  = list.slice((f.page - 1) * PER_PAGE, f.page * PER_PAGE);
        const cat    = catById[f.cat];
        const parent = cat?.parent_id ? catById[cat.parent_id] : null;
        const title  = f.q ? `Results for "${f.q}"` : cat ? cat.name : f.sale ? 'Deals' : f.featured ? 'Featured products' : 'All products';
        const ch     = chips();
        const crumbs = [['#shop', 'Shop']].concat(parent ? [['#c-' + parent.id, parent.name]] : [], cat ? [[null, cat.name]] : []);
        const top    = LAYOUT.shop === 'top' && CATS.length ? `
          <nav class="sf-cats" aria-label="Categories">
            <a href="#shop" class="sf-cat${f.cat ? '' : ' active'}">All</a>
            ${(parent ? kidsOf(parent.id) : cat && kidsOf(cat.id).length ? kidsOf(cat.id) : roots).map(c => `<a href="#c-${c.id}" class="sf-cat${f.cat === c.id ? ' active' : ''}">${esc(c.name)}</a>`).join('')}
          </nav>` : '';
        return `
          ${crumbsHtml(crumbs)}
          <div class="sf-shop-page">
            <aside class="sf-filters" id="sf-filters" aria-label="Filters">${filtersHtml()}</aside>
            <section class="sf-shop-main">
              <div class="sf-shop-head"><h1>${esc(title)}</h1><span class="sf-muted" id="sf-result">${plural(list.length, 'product')}</span></div>
              ${top}
              <div class="sf-toolbar">
                <button type="button" class="sf-ghost sf-filters-btn" data-filters-open><i class="fa fa-sliders"></i> Filters${ch.length ? ` (${ch.length})` : ''}</button>
                <div class="sf-chips">${ch.map(([k, label]) => `<button type="button" class="sf-chip" data-unfilter="${k}">${label} <i class="fa fa-xmark"></i></button>`).join('')}</div>
                <label class="sf-sort-l">Sort by <select id="sf-sort" aria-label="Sort products">${SORT_LABELS.map(([v, l]) => `<option value="${v}" ${f.sort === v ? 'selected' : ''}>${l}</option>`).join('')}</select></label>
                <div class="sf-viewtog" role="group" aria-label="View">
                  <button type="button" data-view="grid" class="${f.view === 'grid' ? 'on' : ''}" aria-label="Grid view"><i class="fa fa-grip"></i></button>
                  <button type="button" data-view="list" class="${f.view === 'list' ? 'on' : ''}" aria-label="List view"><i class="fa fa-list"></i></button>
                </div>
              </div>
              ${shown.length
                ? `<div class="sf-grid sf-shop-grid${f.view === 'list' ? ' as-list' : ''}">${shown.map(cardHtml).join('')}</div>`
                : `<div class="sf-empty"><i class="fa fa-magnifying-glass sf-empty-ic"></i><br>No products match.<br><a href="#" data-clear-filters>Clear filters</a></div>`}
              ${pages > 1 ? pagerHtml(pages) : ''}
            </section>
          </div>`;
      }
      function rerenderShop(toTop) {
        if (current?.kind !== 'shop') return;
        current.render();
        if (toTop) $('.sf-shop-page')?.scrollIntoView({ block: 'start', behavior: 'smooth' });
      }

      // ── Header search with suggestions ──
      const sgBox = $('#sf-suggest');
      const closeSuggest = () => { sgBox.hidden = true; };
      function suggest(raw) {
        const q = raw.trim().toLowerCase();
        if (!q) { closeSuggest(); return; }
        const cats  = CATS.filter(c => c.name.toLowerCase().includes(q)).slice(0, 3);
        const prods = PRODUCTS.filter(p => matchQ(p, q)).slice(0, 6);
        const item  = p => `${p.image_url ? `<img src="${esc(p.image_url)}" alt="">` : '<i class="fa fa-image"></i>'}<span>${esc(p.title)}</span><b>${money(p.price)}</b>`;
        sgBox.innerHTML = cats.map(c => `<a href="#c-${c.id}" class="sf-sg-cat" data-fresh><i class="fa fa-folder-open"></i> ${esc(c.name)} <small>Category</small></a>`).join('')
          + prods.map(p => HAS_PAGE ? `<a href="#p-${p.id}" class="sf-sg-item">${item(p)}</a>` : `<button type="button" class="sf-sg-item" data-sg-q="${esc(p.title)}">${item(p)}</button>`).join('')
          + (cats.length || prods.length ? '' : '<div class="sf-sg-none">No matching products</div>')
          + `<button type="submit" class="sf-sg-all">See all results for "${esc(raw.trim())}" <i class="fa fa-arrow-right"></i></button>`;
        sgBox.hidden = false;
      }
      function runSearch(q) {
        resetFilters();
        f.q = q.trim();
        $('#sf-q').value = f.q;
        closeSuggest();
        $('#sf-q').blur();
        if (location.hash === '#shop') route(); else location.hash = 'shop';
      }

      // ── Cart (side / mini / popup panel, or the #cart page) + checkout ──
      const itemCount = () => Object.values(cart).reduce((a, b) => a + b, 0);
      // Delivery by town: the shop's towns pay SHIP.local, every other town SHIP.flat.
      // Matching mirrors Store::townKey() on the server, which has the final say.
      const ZONED   = SHIP.towns.length > 0;
      const townKey = s => String(s ?? '').toLowerCase().replace(/[^\p{L}\p{N}]+/gu, '');
      const isLocal = town => townKey(town) !== '' && SHIP.towns.some(x => townKey(x) === townKey(town));
      const fee     = n => n ? money(n) : 'Free';
      let shipTown  = (() => { try { return localStorage.getItem('sf-town') || ''; } catch (_) { return ''; } })();

      // shipping is null while the fee depends on a town the customer has not entered yet.
      function totals() {
        const subtotal = Object.entries(cart).reduce((s, [k, q]) => s + lineOf(k).price * q, 0);
        const saved    = Object.entries(cart).reduce((s, [k, q]) => { const l = lineOf(k); return s + (discount(l) ? (l.compare_at_price - l.price) * q : 0); }, 0);
        let shipping, zone = null;
        if (SHIP.freeOver && subtotal >= SHIP.freeOver) shipping = 0;
        else if (!ZONED || SHIP.flat === SHIP.local) shipping = SHIP.flat;
        else if (!townKey(shipTown)) shipping = null;
        else { zone = isLocal(shipTown) ? 'local' : 'island'; shipping = zone === 'local' ? SHIP.local : SHIP.flat; }
        return { subtotal, saved, shipping, zone, total: subtotal + (shipping || 0) };
      }

      // Re-rendering a container must not wipe what the customer already typed.
      function keepForm(root, render) {
        const old = root.querySelector('form[data-keep]');
        const vals = old ? Object.fromEntries(new FormData(old).entries()) : null;
        render();
        const fm = root.querySelector('form[data-keep]');
        if (!vals || !fm) return;
        Object.entries(vals).forEach(([k, v]) => {
          fm.querySelectorAll(`[name="${k}"]`).forEach(el => { if (el.type === 'radio' || el.type === 'checkbox') el.checked = el.value === v; else el.value = v; });
        });
      }

      // One cart item: photo, name, unit price, quantity stepper (minus at 1 removes), Remove and line total.
      function lineHtml(id) {
        const l = lineOf(id), p = l.p, q = cart[id];
        const name = HAS_PAGE || l.v ? `<a href="#p-${p.id}">${esc(p.title)}</a>` : esc(p.title);
        return `
          <div class="sf-line">
            <div class="sf-line-img">${l.image_url ? `<img src="${esc(l.image_url)}" alt="" loading="lazy">` : '<i class="fa fa-image"></i>'}</div>
            <div class="sf-line-info">
              <div class="sf-line-name">${name}${l.label ? `<div class="sf-muted" style="font-size:12px;font-weight:500">${esc(l.label)}</div>` : ''}</div>
              <div class="sf-line-unit">${money(l.price)}${discount(l) ? ` <s>${money(l.compare_at_price)}</s>` : ''}${p.brand ? ` <span>| ${esc(p.brand.name)}</span>` : ''}</div>
              <div class="sf-line-ctl">
                <div class="sf-qty"><button type="button" data-dec="${id}" aria-label="${q === 1 ? 'Remove' : 'Less'}"><i class="fa fa-minus"></i></button><span>${q}</span><button type="button" data-inc="${id}" aria-label="More" ${q >= 99 ? 'disabled' : ''}><i class="fa fa-plus"></i></button></div>
                <button type="button" class="sf-line-rm" data-rm="${id}" aria-label="Remove ${esc(p.title)}"><i class="fa fa-trash-can"></i><span> Remove</span></button>
              </div>
            </div>
            <strong class="sf-line-total">${money(l.price * q)}</strong>
          </div>`;
      }
      const linesHtml = () => `<div class="sf-lines">${Object.keys(cart).map(lineHtml).join('')}</div>`;

      // "Add X more for free delivery" with a progress bar.
      function freeBarHtml(t) {
        if (!SHIP.freeOver || !(SHIP.flat || (ZONED && SHIP.local))) return '';
        const left = SHIP.freeOver - t.subtotal;
        return `
          <div class="sf-free${left <= 0 ? ' done' : ''}">
            <div class="sf-free-txt"><i class="fa ${left <= 0 ? 'fa-circle-check' : 'fa-truck-fast'}"></i> ${left > 0 ? `Add <b>${money(left)}</b> more for <b>free delivery</b>` : 'Your order gets <b>free delivery</b>'}</div>
            <div class="sf-free-bar"><span style="width:${Math.min(100, t.subtotal / SHIP.freeOver * 100)}%"></span></div>
          </div>`;
      }

      const totalsHtml = t => `
        <div class="sf-totals">
          <div class="sf-sum"><span>Subtotal</span><span>${money(t.subtotal)}</span></div>
          ${t.saved ? `<div class="sf-sum sf-saved"><span>You save</span><span>- ${money(t.saved)}</span></div>` : ''}
          <div class="sf-sum"><span>Delivery${t.zone === 'local' ? ` <small class="sf-muted">(${esc(shipTown.trim())})</small>` : t.zone === 'island' ? ' <small class="sf-muted">(island-wide)</small>' : ''}</span><span>${t.shipping === null ? '<small class="sf-muted">Enter your town</small>' : fee(t.shipping)}</span></div>
          <div class="sf-sum total"><span>Total</span><span>${money(t.total)}</span></div>
        </div>`;

      // Delivery charges by town, shown under the checkout's Town field.
      const townHint = () => ZONED && SHIP.flat !== SHIP.local
        ? `<small class="sf-muted" style="display:block;margin-top:4px">Delivery in ${esc(SHIP.towns.join(', '))}: ${fee(SHIP.local)}. Other towns (island-wide): ${fee(SHIP.flat)}.${SHIP.freeOver ? ` Free on orders over ${money(SHIP.freeOver)}.` : ''}</small>`
        : '';
      const placeLabel = t => 'Place order · ' + money(t.total);

      // The customer typed a town: refresh delivery and totals in place (keeps focus in the field).
      function townChanged(v) {
        shipTown = v;
        try { localStorage.setItem('sf-town', v); } catch (_) {}
        const t = totals();
        $$('.sf-totals').forEach(el => { el.outerHTML = totalsHtml(t); });
        const btn = $('#sf-form button[type=submit]');
        if (btn && !btn.disabled) btn.textContent = placeLabel(t);
      }

      // One extra checkout field. Named cf_{key}; submit() sends them together as `custom`.
      function xFieldHtml(f) {
        const n = 'cf_' + f.key, req = f.required ? ' required' : '', star = f.required ? ' *' : '';
        const ph = f.placeholder ? ` placeholder="${esc(f.placeholder)}"` : '';
        if (f.type === 'checkbox') return `<div><label class="sf-xcheck"><input type="checkbox" name="${n}" value="1"${req}> ${esc(f.label)}${star}</label></div>`;
        let input;
        if (f.type === 'textarea')    input = `<textarea name="${n}" rows="2" maxlength="2000"${req}${ph}></textarea>`;
        else if (f.type === 'select') input = `<select name="${n}"${req}><option value="">${esc(f.placeholder || 'Choose...')}</option>${f.options.map(o => `<option value="${esc(o)}">${esc(o)}</option>`).join('')}</select>`;
        else                          input = `<input name="${n}" type="${f.type === 'number' ? 'number' : f.type === 'date' ? 'date' : 'text'}"${f.type === 'number' ? ' step="any"' : ' maxlength="255"'}${req}${ph}>`;
        return `<div><label>${esc(f.label)}${star}</label>${input}</div>`;
      }

      // Bank details under the payment options while "Bank transfer" is picked.
      const bankBox = key => BANK && PAY.some(p => p.key === 'bank_transfer')
        ? `<div class="sf-bank-pick" id="sf-bank-pick"${key === 'bank_transfer' ? '' : ' hidden'}><p><i class="fa fa-building-columns"></i> Transfer the total to:</p><div class="sf-rich">${BANK}</div><p>Use your order number as the payment reference. You will see it after you place the order.</p></div>`
        : '';

      function formHtml(t) {
        const belowMin = MIN && t.subtotal < MIN;
        if (!PAY.length) return `<p class="sf-msg" style="display:block">Checkout is currently unavailable.${WA ? ` <a href="${esc(waLink('Hi ' + STORE + ', I would like to place an order.'))}" target="_blank" rel="noopener">Order on WhatsApp instead</a>.` : ''}</p>`;
        return `
          <form class="sf-form" id="sf-form" data-keep>
            <div><label>Full name *</label><input name="name" required maxlength="150" autocomplete="name"></div>
            <div class="sf-form-2">
              <div><label>Phone *</label><input name="phone" required maxlength="40" autocomplete="tel" inputmode="tel"></div>
              <div><label>Email</label><input name="email" type="email" maxlength="150" autocomplete="email"></div>
            </div>
            <div><label>Delivery address *</label><textarea name="address" rows="2" required maxlength="500" autocomplete="street-address"></textarea></div>
            <div><label>Town *</label><input name="city" required maxlength="120" autocomplete="address-level2" list="sf-towns" value="${esc(shipTown)}" placeholder="Your nearest town">
              ${ZONED ? `<datalist id="sf-towns">${SHIP.towns.map(x => `<option value="${esc(x)}">`).join('')}</datalist>` : ''}${townHint()}</div>
            ${XFIELDS.map(xFieldHtml).join('')}
            <div><label>Order notes</label><textarea name="notes" rows="2" maxlength="1000"></textarea></div>
            <div><label>Payment</label><div class="sf-pay">${PAY.map((p, k) => `<label><input type="radio" name="payment_method" value="${p.key}" ${k === 0 ? 'checked' : ''}> <i class="fa ${p.online ? 'fa-credit-card' : (p.key === 'cod' ? 'fa-money-bill-wave' : 'fa-building-columns')}"></i> ${esc(p.label)}</label>`).join('')}</div>${bankBox(PAY[0]?.key)}</div>
            <div class="sf-msg" id="sf-msg"></div>
            <button class="sf-primary" type="submit" ${belowMin ? 'disabled' : ''}>${belowMin ? 'Minimum order ' + money(MIN) : placeLabel(t)}</button>
            ${POLICY.terms || POLICY.returns ? `<p class="sf-agree">By placing your order you agree to our ${[POLICY.terms && '<a href="#page-terms">Terms &amp; conditions</a>', POLICY.returns && '<a href="#page-returns">Returns policy</a>'].filter(Boolean).join(' and ')}.</p>` : ''}
          </form>`;
      }

      const emptyCart = `
        <div class="sf-cart-empty">
          <span class="sf-cart-empty-ic"><i class="fa fa-bag-shopping"></i></span>
          <h3>Your cart is empty</h3>
          <p>Looks like you have not added anything yet.</p>
          <a class="sf-primary" href="#shop" data-fresh>Start shopping</a>
        </div>`;

      // Cart panel (side / mini / popup). A "Side drawer" checkout keeps the form in it;
      // otherwise its fixed footer has the totals and the Checkout button.
      function renderDrawer() {
        const body = $('#sf-drawer-body'), foot = $('#sf-drawer-foot');
        const n = itemCount();
        $('#sf-drawer-title').textContent = 'Your cart';
        $('#sf-drawer-n').textContent = n ? '(' + plural(n, 'item') + ')' : '';
        if (!n) { body.innerHTML = emptyCart; foot.hidden = true; foot.innerHTML = ''; return; }
        const t = totals();
        if (LAYOUT.checkout === 'drawer') {
          foot.hidden = true; foot.innerHTML = '';
          keepForm(body, () => { body.innerHTML = freeBarHtml(t) + linesHtml() + totalsHtml(t) + formHtml(t); });
          return;
        }
        body.innerHTML = freeBarHtml(t) + linesHtml();
        foot.hidden = false;
        foot.innerHTML = `
          <div class="sf-sum sf-foot-sub"><span>Subtotal</span><b>${money(t.subtotal)}</b></div>
          ${t.saved ? `<div class="sf-sum sf-saved"><span>You save</span><span>${money(t.saved)}</span></div>` : ''}
          <p class="sf-foot-note">${t.shipping === null ? 'Delivery is worked out from your town at checkout.' : t.shipping ? `Delivery ${money(t.shipping)} is added at checkout.` : '<i class="fa fa-truck-fast"></i> Free delivery on this order.'}</p>
          <button class="sf-primary" type="button" data-go-checkout><i class="fa fa-lock"></i> Checkout · ${money(t.total)}</button>
          <div class="sf-drawer-links"><a href="#cart">View cart</a><button type="button" data-close-cart>Continue shopping</button></div>`;
      }

      // Products to suggest on the cart page: same categories as the cart first.
      function cartSuggest() {
        const inCart = new Set(Object.keys(cart).map(k => k.split(':')[0]));
        const cats = new Set([...inCart].flatMap(id => byId[id].category_ids || []));
        const pool = PRODUCTS.filter(p => !inCart.has(String(p.id)) && p.in_stock);
        const near = pool.filter(p => (p.category_ids || []).some(c => cats.has(c)));
        return [...near, ...pool.filter(p => !near.includes(p))].slice(0, 8);
      }

      // Full shopping cart page (#cart).
      function cartPageHtml() {
        const n = itemCount();
        const head = crumbsHtml([[null, 'Shopping cart']]);
        if (!n) return `${head}<div class="sf-cartpg-empty">${emptyCart}</div>${row('Popular right now', PRODUCTS.filter(p => p.in_stock).slice(0, 8))}`;
        const t = totals();
        const belowMin = MIN && t.subtotal < MIN;
        const cod = PAY.some(x => x.key === 'cod');
        return `
          ${head}
          <div class="sf-cartpg-head"><h1 class="sf-view-title">Shopping cart</h1><span class="sf-muted">${plural(n, 'item')}</span></div>
          <div class="sf-cartpg">
            <section class="sf-cartpg-main">
              ${freeBarHtml(t)}
              <div class="sf-cartpg-cols" aria-hidden="true"><span>Product</span><span>Total</span></div>
              ${linesHtml()}
              <div class="sf-cartpg-actions">
                <a class="sf-ghost" href="#shop" data-fresh><i class="fa fa-arrow-left"></i> Continue shopping</a>
                <button type="button" class="sf-ghost sf-ghost-danger" data-clear-cart><i class="fa fa-trash-can"></i> Clear cart</button>
              </div>
            </section>
            <aside class="sf-cartpg-sum">
              <h3>Order summary</h3>
              ${totalsHtml(t)}
              ${belowMin ? `<p class="sf-msg" style="display:block">The minimum order is ${money(MIN)}. Add ${money(MIN - t.subtotal)} more to check out.</p>` : ''}
              <button class="sf-primary" type="button" data-go-checkout ${belowMin ? 'disabled' : ''}><i class="fa fa-lock"></i> Proceed to checkout</button>
              ${WA ? '<button class="sf-wa-btn" type="button" data-wa-cart><i class="fa-brands fa-whatsapp"></i> Order on WhatsApp</button>' : ''}
              <ul class="sf-cartpg-trust">
                <li><i class="fa fa-shield-halved"></i> Safe and secure checkout</li>
                ${cod ? '<li><i class="fa fa-money-bill-wave"></i> Cash on delivery available</li>' : ''}
                ${POLICY.returns ? '<li><i class="fa fa-rotate-left"></i> <a href="#page-returns">Easy returns</a></li>' : ''}
              </ul>
            </aside>
          </div>
          ${row('You may also like', cartSuggest())}`;
      }

      // The cart button: the cart page, or the cart panel.
      function openCart() {
        if (LAYOUT.cart !== 'page') { openDrawer(); return; }
        closeMenu();
        if (location.hash === '#cart') route(); else location.hash = 'cart';
      }
      function openDrawer() {
        closeMenu(); renderDrawer();
        // Mini cart hangs just under the navbar's cart button.
        if (LAYOUT.cart === 'mini') {
          const r = $('#sf-cart-open').getBoundingClientRect();
          const top = Math.max(8, Math.min(r.bottom + 12, innerHeight / 3));
          $('.sf-drawer').style.top = top + 'px';
          $('.sf-drawer').style.maxHeight = Math.max(260, innerHeight - top - 16) + 'px';
        }
        document.body.classList.add('sf-open');
      }
      function closeCart() { document.body.classList.remove('sf-open'); }
      function openMenu() { document.body.classList.add('sf-menu-on'); }
      function closeMenu() { document.body.classList.remove('sf-menu-on', 'sf-filters-on'); }

      function checkoutHtml() {
        if (!Object.keys(cart).length) return `<div class="sf-co-empty">${emptyCart}</div>`;
        const t = totals();
        return `
          ${LAYOUT.checkout === 'page' ? '<a class="sf-back" href="#shop"><i class="fa fa-arrow-left"></i> Continue shopping</a>' : ''}
          <div class="sf-co" data-co-root>
            <div class="sf-co-main"><h2>Checkout</h2><p class="sf-co-sub">Enter your delivery details to place the order.</p>${formHtml(t)}</div>
            <aside class="sf-co-sum"><h3>Order summary</h3>${linesHtml()}${totalsHtml(t)}</aside>
          </div>`;
      }

      // ── Product page ──
      let pq = 1;
      function similar(p) {
        const cats = p.category_ids || [];
        const same = PRODUCTS.filter(x => x.id !== p.id && (x.category_ids || []).some(c => cats.includes(c)));
        const rest = PRODUCTS.filter(x => x.id !== p.id && !same.includes(x));
        return [...same, ...rest].slice(0, 8);
      }
      const row = (title, list) => list.length ? `<section class="sf-related"><h3>${title}</h3><div class="sf-grid sf-row">${list.map(cardHtml).join('')}</div></section>` : '';

      // ── Product options (products with variants) ──
      let psel = {}; // chosen value per option on the product page: {attrId: valueId}
      const matchV = (p, sel) => p.variants.find(v => p.options.every(o => String(v.values[o.id]) === String(sel[o.id])));
      function pickDefault(p) {
        const v = p.variants.find(x => x.in_stock) || p.variants[0];
        psel = Object.fromEntries(p.options.map(o => [o.id, v.values[o.id]]));
      }
      // Clicking a value keeps it; when that combination is not sold, the closest variant
      // (most other options kept, in stock first) fills in the rest.
      function chooseOpt(p, attrId, valId) {
        const want = { ...psel, [attrId]: valId };
        let v = matchV(p, want);
        if (!v) {
          const score = x => p.options.filter(o => String(x.values[o.id]) === String(want[o.id])).length * 2 + (x.in_stock ? 1 : 0);
          v = p.variants.filter(x => String(x.values[attrId]) === String(valId)).sort((a, b) => score(b) - score(a))[0];
        }
        if (v) psel = Object.fromEntries(p.options.map(o => [o.id, v.values[o.id]]));
      }
      function optsHtml(p) {
        return `<div class="sf-opts">${p.options.map(o => {
          const cur = o.values.find(x => String(x.id) === String(psel[o.id]));
          return `<div class="sf-opt">
            <div class="sf-opt-h">Select ${esc(o.name)}${cur ? `<b>${esc(cur.name)}</b>` : ''}</div>
            <div class="sf-opt-vals" role="radiogroup" aria-label="${esc(o.name)}">${o.values.map(val => {
              const m   = matchV(p, { ...psel, [o.id]: val.id });
              const on  = !!cur && cur.id === val.id;
              const cls = ['sf-opt-v', on ? 'on' : '', val.image ? 'img' : '', !m ? 'na' : (!m.in_stock ? 'out' : '')].filter(Boolean).join(' ');
              const tip = !m ? val.name + ' - with other options' : !m.in_stock ? val.name + ' - out of stock' : val.name;
              return `<button type="button" class="${cls}" data-opt="${o.id}:${val.id}" role="radio" aria-checked="${on}" title="${esc(tip)}">${val.image ? `<img src="${esc(val.image)}" alt="${esc(val.name)}">` : esc(val.name)}</button>`;
            }).join('')}</div>
          </div>`;
        }).join('')}</div>`;
      }

      function productHtml(p) {
        const w     = isWished(p.id);
        // With variants the page shows the chosen option's price, photo, SKU and stock.
        const v     = hasOpts(p) ? matchV(p, psel) : null;
        const s     = v ? lineOf(keyOf(p.id, v.id)) : p;
        const inStock = v ? v.in_stock : p.in_stock;
        const cartKey = keyOf(p.id, v?.id);
        const off   = discount(s);
        const url   = productUrl(p);
        let imgs    = p.images?.length ? p.images : (p.image_url ? [p.image_url] : []);
        if (v?.image_url) imgs = [v.image_url, ...imgs.filter(x => x !== v.image_url)];
        const cats  = (p.category_ids || []).map(id => catById[id]).filter(Boolean);
        const main  = cats.find(c => !c.parent_id) || cats[0];
        const sub   = cats.find(c => c.parent_id && (!main || c.parent_id === main.id));
        const cod   = PAY.some(x => x.key === 'cod');
        const recent = seen.filter(id => id !== String(p.id)).map(id => byId[id]).filter(Boolean).slice(0, 8);
        const crumbs = [].concat(main ? [['#c-' + main.id, main.name]] : [['#shop', 'Shop']], sub ? [['#c-' + sub.id, sub.name]] : [], [[null, p.title]]);
        const specs = [
          ['Brand', p.brand ? esc(p.brand.name) : null],
          ['Category', cats.map(c => esc(c.name)).join(', ') || null],
          ['SKU', (v?.sku || p.sku) ? esc(v?.sku || p.sku) : null],
          ['Warranty', p.warranty ? esc(p.warranty) : null],
          ['Availability', inStock ? 'In stock' : 'Out of stock'],
        ].filter(r => r[1]);
        const delivery = `
          <div class="sf-pd-perk"><i class="fa fa-truck-fast"></i><span><b>Delivery</b>${ZONED && SHIP.flat !== SHIP.local ? `${esc(SHIP.towns.join(', '))}: ${fee(SHIP.local)} · Island-wide: ${fee(SHIP.flat)}` : (SHIP.flat ? 'Delivery fee ' + money(SHIP.flat) : 'Free delivery')}${SHIP.freeOver && (SHIP.flat || (ZONED && SHIP.local)) ? `<small>Free on orders over ${money(SHIP.freeOver)}</small>` : ''}</span></div>
          ${cod ? '<div class="sf-pd-perk"><i class="fa fa-money-bill-wave"></i><span><b>Cash on delivery</b>Pay when your order arrives</span></div>' : ''}
          <div class="sf-pd-perk"><i class="fa fa-shield-halved"></i><span><b>Warranty</b>${p.warranty ? esc(p.warranty) : 'No warranty'}</span></div>
          ${POLICY.returns ? '<div class="sf-pd-perk"><i class="fa fa-rotate-left"></i><span><b>Returns</b><a href="#page-returns">Read our returns policy</a></span></div>' : ''}`;
        return `
          ${LAYOUT.product !== 'popup' ? crumbsHtml(crumbs) : ''}
          <div class="sf-pd">
            <div class="sf-pd-gallery">
              <div class="sf-pd-img">${imgs.length ? `<img id="sf-pd-main" src="${esc(imgs[0])}" alt="${esc(p.title)}">` : '<i class="fa fa-image"></i>'}
                ${off ? `<span class="sf-badge sale sf-pd-off">-${off}%</span>` : ''}</div>
              ${imgs.length > 1 ? `<div class="sf-pd-thumbs">${imgs.map((src, k) => `<button type="button" data-pimg="${esc(src)}" class="${k === 0 ? 'on' : ''}" aria-label="Photo ${k + 1}"><img src="${esc(src)}" alt="" loading="lazy"></button>`).join('')}</div>` : ''}
            </div>
            <div class="sf-pd-info">
              <div class="sf-pd-tags">${p.is_featured ? '<span class="sf-pd-tag">Featured</span>' : ''}${off ? `<span class="sf-pd-tag sale">Save ${off}%</span>` : ''}</div>
              <h1>${esc(p.title)}</h1>
              ${(() => { const sku = v?.sku || p.sku; return p.brand || sku ? `<div class="sf-pd-meta">${p.brand ? `Brand: <a href="#b-${p.brand.id}" data-fresh>${esc(p.brand.name)}</a>` : ''}${p.brand && sku ? '<span>|</span>' : ''}${sku ? `SKU: ${esc(sku)}` : ''}</div>` : ''; })()}
              <div class="sf-pd-pricebox">
                <div class="sf-price sf-pd-price">${money(s.price)}</div>
                ${off ? `<div class="sf-pd-was"><s>${money(s.compare_at_price)}</s> <em class="sf-off">-${off}%</em></div>` : ''}
              </div>
              <div class="sf-pd-stock ${inStock ? 'ok' : 'no'}"><i class="fa ${inStock ? 'fa-circle-check' : 'fa-circle-xmark'}"></i> ${inStock ? 'In stock' : (v && p.in_stock ? 'This option is out of stock' : 'Out of stock')}</div>
              ${p.description ? `<p class="sf-pd-short">${esc(p.description.length > 220 ? p.description.slice(0, 220).trim() + '...' : p.description)}</p>` : ''}
              ${hasOpts(p) ? optsHtml(p) : ''}
              ${p.in_stock ? `
              <div class="sf-pd-buy">
                <div class="sf-qty sf-qty-lg"><button type="button" data-pq="-1" aria-label="Less">−</button><span id="sf-pq">${pq}</span><button type="button" data-pq="1" aria-label="More">+</button></div>
                <button class="sf-primary sf-buy-now" type="button" data-buy="${cartKey}" ${inStock ? '' : 'disabled'}><i class="fa fa-bolt"></i> Buy now</button>
                <button class="sf-primary sf-add-big" type="button" data-addq="${cartKey}" ${inStock ? '' : 'disabled'}><i class="fa fa-bag-shopping"></i> Add to cart</button>
              </div>` : ''}
              ${WA ? `<button class="sf-wa-btn sf-pd-wa" type="button" data-wa-order="${p.id}"><i class="fa-brands fa-whatsapp"></i> ${inStock ? 'Order on WhatsApp' : 'Ask about this product'}</button>` : ''}
              <div class="sf-pd-actions">
                <button type="button" class="sf-ghost${w ? ' on' : ''}" data-wish="${p.id}"><i class="fa${w ? '' : '-regular'} fa-heart"></i> ${w ? 'Saved' : 'Save'}</button>
                <span class="sf-share">Share
                  <a href="https://wa.me/?text=${encodeURIComponent(p.title + ' ' + url)}" target="_blank" rel="noopener" aria-label="Share on WhatsApp"><i class="fa-brands fa-whatsapp"></i></a>
                  <a href="https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(url)}" target="_blank" rel="noopener" aria-label="Share on Facebook"><i class="fa-brands fa-facebook"></i></a>
                  <button type="button" data-copy-link="${esc(url)}" aria-label="Copy link"><i class="fa fa-link"></i></button>
                </span>
              </div>
            </div>
            <aside class="sf-pd-side">
              <div class="sf-pd-box">${delivery}</div>
              <div class="sf-pd-box sf-pd-seller">
                <small>Sold by</small><b>${esc(STORE)}</b>
                <div class="sf-pd-seller-links">
                  ${WA ? `<a href="${esc(waLink('Hi ' + STORE + ', I have a question about ' + p.title + '\n' + url))}" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i> Chat</a>` : ''}
                  ${PHONE ? `<a href="tel:${esc(PHONE.replace(/[^0-9+]/g, ''))}"><i class="fa fa-phone"></i> Call</a>` : ''}
                  <a href="#contact"><i class="fa fa-store"></i> Contact</a>
                </div>
              </div>
            </aside>
          </div>
          <div class="sf-pd-tabs">
            <div class="sf-tabs" role="tablist">
              <button type="button" role="tab" data-ptab="desc" class="on">Description</button>
              <button type="button" role="tab" data-ptab="specs">Specifications</button>
              <button type="button" role="tab" data-ptab="ship">Delivery &amp; returns</button>
            </div>
            <div class="sf-tab-panel on" data-ppanel="desc">${p.description ? `<p class="sf-pre">${esc(p.description)}</p>` : '<p class="sf-muted">No description for this product yet.</p>'}</div>
            <div class="sf-tab-panel" data-ppanel="specs"><table class="sf-specs">${specs.map(([k, v]) => `<tr><th>${k}</th><td>${v}</td></tr>`).join('')}</table></div>
            <div class="sf-tab-panel" data-ppanel="ship"><div class="sf-pd-perks-wide">${delivery}</div>
              ${['shipping', 'returns'].map(k => document.getElementById('sf-pd-policy-' + k)?.innerHTML || '').join('')}
              ${Object.keys(POLICY).length ? `<p class="sf-muted sf-pd-policy-links">${Object.entries(POLICY).map(([k, t]) => `<a href="#page-${k}">${esc(t)}</a>`).join(' · ')}</p>` : ''}</div>
          </div>
          ${row('Similar products', similar(p))}
          ${row('Recently viewed', recent)}`;
      }

      // ── Wishlist page ──
      function wishlistHtml() {
        const list = wish.map(id => byId[id]).filter(Boolean);
        return `
          ${crumbsHtml([[null, 'Wishlist']])}
          <h1 class="sf-view-title"><i class="fa fa-heart" style="color:var(--accent)"></i> Your wishlist</h1>
          ${list.length ? `<div class="sf-grid">${list.map(cardHtml).join('')}</div>`
            : '<div class="sf-empty">Nothing saved yet. Tap the <i class="fa-regular fa-heart"></i> on a product to keep it here.<br><a href="#shop">Browse products</a></div>'}`;
      }

      // ── Order tracking page ──
      const STEPS = [['pending', 'Order placed', 'fa-receipt'], ['confirmed', 'Confirmed', 'fa-circle-check'], ['processing', 'Packing', 'fa-box'], ['shipped', 'On the way', 'fa-truck-fast'], ['delivered', 'Delivered', 'fa-house-circle-check']];
      let trackResult = '';
      function trackHtml() {
        return `
          ${crumbsHtml([[null, 'Track your order']])}
          <div class="sf-track">
            <h1 class="sf-view-title">Track your order</h1>
            <p class="sf-muted">Enter your order number and the phone number you used at checkout.</p>
            <form class="sf-form sf-track-form" id="sf-track-form" data-keep>
              <div class="sf-form-2">
                <div><label>Order number *</label><input name="order_no" required maxlength="40" placeholder="e.g. WEB-00012"></div>
                <div><label>Phone *</label><input name="phone" required maxlength="40" inputmode="tel" autocomplete="tel"></div>
              </div>
              <div class="sf-msg" id="sf-track-msg"></div>
              <button class="sf-primary" type="submit"><i class="fa fa-magnifying-glass"></i> Track order</button>
            </form>
            <div id="sf-track-out">${trackResult}</div>
          </div>`;
      }
      function trackResultHtml(o) {
        const at = STEPS.findIndex(s => s[0] === o.status);
        return `
          <div class="sf-track-card">
            <div class="sf-track-head"><b>Order ${esc(o.order_no)}</b><span>${o.placed_at ? esc(new Date(o.placed_at).toLocaleDateString()) : ''}</span></div>
            ${o.status === 'cancelled'
              ? '<div class="sf-msg" style="display:block"><i class="fa fa-ban"></i> This order was cancelled.</div>'
              : `<ol class="sf-steps">${STEPS.map((s, k) => `<li class="${k <= at ? 'done' : ''}${k === at ? ' now' : ''}"><i class="fa ${s[2]}"></i><span>${s[1]}</span></li>`).join('')}</ol>`}
            ${o.tracking_no ? `<p>Tracking number: <b>${esc(o.tracking_no)}</b></p>` : ''}
            <div class="sf-track-items">${o.items.map(i => `<div class="sf-sum"><span>${esc(i.quantity)} x ${esc(i.name)}</span><span>${money(i.line_total)}</span></div>`).join('')}
              <div class="sf-sum total"><span>Total</span><span>${money(o.total)}</span></div>
              <div class="sf-muted" style="font-size:13px">Payment: ${esc(o.payment_method)} (${o.payment_status === 'paid' ? 'paid' : 'not paid yet'})</div>
            </div>
          </div>`;
      }
      async function submitTrack(form) {
        const btn = form.querySelector('button[type=submit]');
        const msg = form.querySelector('#sf-track-msg');
        btn.disabled = true; msg.style.display = 'none';
        try {
          const res  = await fetch(TRACK, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content }, body: JSON.stringify(Object.fromEntries(new FormData(form).entries())) });
          const body = await res.json().catch(() => ({}));
          if (res.status === 429) throw new Error('Too many tries. Please wait a minute and try again.');
          if (res.status !== 200) throw new Error((body.errors && Object.values(body.errors)[0][0]) || body.message || 'Could not find that order.');
          trackResult = trackResultHtml(body.data);
          $('#sf-track-out').innerHTML = trackResult;
        } catch (e) {
          trackResult = '';
          $('#sf-track-out').innerHTML = '';
          msg.textContent = e.message; msg.style.display = 'block';
        }
        btn.disabled = false;
      }

      // ── Router: #shop, #c-12 category, #b-3 brand, #p-12 product, #cart, #checkout, #wishlist, #track, #about / #contact / #faq / #page-* ──
      const view  = $('#sf-view');
      const modal = { root: $('#sf-modal'), body: $('#sf-modal-body') };
      let current = null; // { kind, render }

      function show(kind, html, asPopup) {
        closeCart();
        if (asPopup) {
          modal.root.className = 'sf-modal kind-' + kind;
          keepForm(modal.body, () => { modal.body.innerHTML = html; });
          document.body.classList.add('sf-modal-on');
          document.body.classList.remove('sf-paged');
          view.hidden = true;
        } else {
          const same = current?.kind === kind && current?.same;
          view.className = 'sf-view kind-' + kind;
          keepForm(view, () => { view.innerHTML = html; });
          view.hidden = false;
          document.body.classList.add('sf-paged');
          document.body.classList.remove('sf-modal-on');
          if (!same) window.scrollTo(0, 0);
        }
      }

      function hideViews() {
        current = null;
        view.hidden = true; view.innerHTML = '';
        modal.body.innerHTML = '';
        document.body.classList.remove('sf-paged', 'sf-modal-on');
      }

      function setView(kind, render, extra) {
        current = { kind, render, ...extra };
        current.same = false;
        render();
        current.same = true; // later re-renders (cart / wishlist / filter changes) keep the scroll position
      }

      function openShop() {
        setView('shop', () => show('shop', shopHtml(), false));
        const cat = catById[f.cat];
        document.title = (f.q ? 'Search: ' + f.q : cat ? cat.name : 'Shop') + ' - ' + STORE;
      }

      // Info pages (#contact, #about, #faq, #page-*) in the help pages layout (Website Design → Help pages layout):
      // a side menu of every page, tabs across the top, or the page on its own. Returns false when there is no such page.
      function openInfo(h) {
        const tpl = /^#[a-z0-9-]+$/.test(h) && h !== '#nav' ? document.getElementById('sf-pg-' + h.slice(1)) : null;
        if (!tpl) return false;
        const label = tpl.content.querySelector('h1')?.textContent?.trim();
        const mode  = LAYOUT.info || 'sidebar';
        setView('page', () => {
          const nav = mode === 'plain' ? '' : `<nav class="sf-info-nav" aria-label="Help pages">${$('#sf-pg-nav').innerHTML}</nav>`;
          show('page', crumbsHtml([[null, label || '']]) + `<div class="sf-info ip-${esc(mode)}">${nav}<div class="sf-info-body">${tpl.innerHTML}</div></div>`, false);
          view.querySelectorAll('.sf-info-nav a').forEach(a => a.classList.toggle('on', a.getAttribute('href') === h));
          view.querySelector('.sf-info-nav a.on')?.scrollIntoView?.({ block: 'nearest', inline: 'center' });
        });
        if (label) document.title = label + ' - ' + STORE;
        return true;
      }

      // ── Contact form (Contact us page): checked here, then sent to the store's Messages inbox ──
      async function submitContact(form) {
        const box  = form.closest('.sf-cform-wrap');
        const msg  = form.querySelector('.sf-cform-msg');
        const btn  = form.querySelector('button[type=submit]');
        const say  = t => { msg.textContent = t || ''; msg.style.display = t ? 'block' : 'none'; };
        const mark = (key, t) => {
          const cell = form.querySelector(`[data-cf="${CSS.escape(key)}"]`);
          if (!cell) return;
          cell.classList.toggle('bad', !!t);
          const s = cell.querySelector('.sf-cf-err');
          if (s) s.textContent = t || '';
        };
        form.querySelectorAll('[data-cf]').forEach(c => mark(c.dataset.cf, ''));
        say('');
        // Browser checks first (required, email, number...), shown under each field.
        let first = null;
        form.querySelectorAll('[data-cf] input, [data-cf] textarea, [data-cf] select').forEach(el => {
          if (el.checkValidity()) return;
          mark(el.closest('[data-cf]').dataset.cf, el.type === 'checkbox' ? 'Please tick this box.' : el.validity.valueMissing ? 'Please fill this in.' : 'Please check this.');
          first = first || el;
        });
        if (first) { first.focus(); return; }

        const fields = {};
        form.querySelectorAll('[data-cf] [name]').forEach(el => { fields[el.name] = el.type === 'checkbox' ? (el.checked ? '1' : '') : el.value; });
        const body = { fields, branch: form.elements.__branch?.value || null, website: form.elements.__website?.value || null };
        const done = text => {
          form.hidden = true;
          const ok = box.querySelector('.sf-cform-done');
          if (text) ok.querySelector('.sf-cform-done-txt').textContent = text;
          ok.hidden = false;
          ok.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        };
        if (PREVIEW) { done(); return; } // Website Design preview: nothing is sent
        btn.disabled = true;
        try {
          const res = await fetch(CONTACT, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content }, body: JSON.stringify(body) });
          const out = await res.json().catch(() => ({}));
          if (res.ok) { form.reset(); done(out.data?.message); return; }
          if (res.status === 429) { say('You have sent a few messages already. Please wait a minute and try again.'); return; }
          const errs = out.errors || {};
          let any = false;
          Object.entries(errs).forEach(([k, v]) => { if (k.startsWith('fields.')) { mark(k.slice(7), v[0]); any = true; } });
          say(any ? 'Please check the highlighted fields.' : (Object.values(errs)[0]?.[0] || out.message || 'Could not send your message. Please try again.'));
        } catch (_) {
          say('Could not send your message. Check your internet connection and try again.');
        } finally {
          btn.disabled = false;
        }
      }

      function route() {
        const h = location.hash;
        document.title = TITLE;
        closeSuggest();
        closeMenu();
        // Close the "All categories" menu (it opens on hover / focus) until the pointer leaves it.
        if (document.activeElement?.closest?.('.sf-allcats, .sf-catbar, .sf-nav-cats')) document.activeElement.blur();
        $('.sf-allcats')?.classList.add('closed');
        const m = h.match(/^#p-(\d+)$/);
        // A product with options always gets its page (as a popup when product pages are off): it is where the option is chosen.
        if (m && byId[m[1]] && (HAS_PAGE || hasOpts(byId[m[1]]))) {
          const p = byId[m[1]];
          if (current?.kind !== 'product' || current.id !== p.id) {
            pq = 1;
            if (hasOpts(p)) pickDefault(p);
            seen = [String(p.id), ...seen.filter(id => id !== String(p.id))].slice(0, 12);
            save();
          }
          setView('product', () => show('product', productHtml(p), LAYOUT.product === 'popup' || !HAS_PAGE), { id: p.id });
          document.title = p.title + ' - ' + STORE;
          return;
        }
        if (h === '#shop') { f.cat = 0; openShop(); return; }
        const c = h.match(/^#c-(\d+)$/);
        if (c) { f.cat = catById[c[1]] ? Number(c[1]) : 0; f.page = 1; openShop(); return; }
        const b = h.match(/^#b-(\d+)$/);
        if (b) { f.cat = 0; f.brands = brandById[b[1]] ? [Number(b[1])] : []; history.replaceState(null, '', '#shop'); openShop(); return; }
        if (h === '#checkout' && LAYOUT.checkout !== 'drawer') {
          setView('checkout', () => show('checkout', checkoutHtml(), LAYOUT.checkout === 'popup'));
          return;
        }
        if (h === '#checkout') { history.replaceState(null, '', location.pathname + location.search); hideViews(); openDrawer(); return; }
        if (h === '#cart')     { setView('cart', () => show('cart', cartPageHtml(), false)); document.title = 'Shopping cart - ' + STORE; return; }
        if (h === '#wishlist') { setView('wishlist', () => show('wishlist', wishlistHtml(), false)); document.title = 'Wishlist - ' + STORE; return; }
        if (h === '#track')    { setView('track', () => show('track', trackHtml(), false)); document.title = 'Track your order - ' + STORE; return; }
        if (openInfo(h)) return;
        hideViews();
      }

      function goHome() {
        if (location.hash) history.replaceState(null, '', location.pathname + location.search);
        route();
      }

      // Cart changed: refresh whatever shows it.
      function refreshCart() {
        if (document.body.classList.contains('sf-open')) renderDrawer();
        if (current?.kind === 'checkout' || current?.kind === 'cart') current.render();
      }
      // Wishlist changed: re-draw every card (hearts).
      function renderAllCards() {
        fillRows();
        if (current && ['wishlist', 'product', 'shop', 'cart'].includes(current.kind)) current.render();
      }

      // PayHere expects a regular browser form POST to its checkout page.
      function postForm(action, fields) {
        const fm = document.createElement('form');
        fm.method = 'POST'; fm.action = action; fm.style.display = 'none';
        Object.entries(fields).forEach(([k, v]) => { const i = document.createElement('input'); i.type = 'hidden'; i.name = k; i.value = v ?? ''; fm.appendChild(i); });
        document.body.appendChild(fm); fm.submit();
      }

      async function submit(form) {
        const btn = form.querySelector('button[type=submit]');
        const msg = form.querySelector('#sf-msg');
        if (PREVIEW) { msg.textContent = 'This is a preview - orders cannot be placed here.'; msg.style.display = 'block'; return; }
        const fd  = Object.fromEntries(new FormData(form).entries());
        fd.custom = {};
        Object.keys(fd).filter(k => k.startsWith('cf_')).forEach(k => { fd.custom[k.slice(3)] = fd[k]; delete fd[k]; });
        fd.items  = Object.entries(cart).map(([k, q]) => { const [lid, vid] = k.split(':'); return { listing_id: Number(lid), variant_id: vid ? Number(vid) : null, quantity: q }; });
        const lines = Object.entries(cart).map(([k, q]) => `${q} x ${lineOf(k).title}`).join('\n');
        btn.disabled = true; msg.style.display = 'none';
        try {
          const res  = await fetch(CHECKOUT, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content }, body: JSON.stringify(fd) });
          const body = await res.json().catch(() => ({}));
          if (res.status !== 201) {
            const first = body.errors ? Object.values(body.errors)[0][0] : null;
            throw new Error(first || body.message || 'Could not place your order.');
          }
          cart = {}; save();
          const pay = body.data.payment;
          if (pay?.redirect_url) { btn.textContent = 'Redirecting to secure payment...'; location.href = pay.redirect_url; return; }
          if (pay?.form)         { btn.textContent = 'Redirecting to secure payment...'; postForm(pay.form.action, pay.form.fields); return; }
          // Go to the order confirmation page (designed in Website Design > Order confirmation).
          if (body.data.order_url) { btn.textContent = 'Order placed - opening your receipt...'; location.href = body.data.order_url; return; }
          const waMsg = waLink(`Hi ${STORE}, I just placed order ${body.data.order_no} (total ${money(body.data.total)}).\n${lines}\nName: ${fd.name}`);
          const done = `<div class="sf-done"><i class="fa fa-circle-check"></i>
            <h3>Thank you!</h3><p>Your order <strong>${esc(body.data.order_no)}</strong> has been received.<br>Total: <strong>${money(body.data.total)}</strong></p>
            ${body.data.payment_method === 'bank_transfer' && BANK ? `<p style="font-size:13px;color:var(--muted)">Please transfer the total to:</p><div class="sf-bank sf-rich">${BANK}</div><p style="font-size:13px;color:var(--muted)">Use your order number as the payment reference.</p>` : '<p style="color:var(--muted);font-size:14px">We will contact you to confirm delivery.</p>'}
            <a class="sf-primary" href="${esc(body.data.order_url)}">View order</a>
            ${waMsg ? `<a class="sf-wa-btn" style="width:100%;margin-top:8px" href="${esc(waMsg)}" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i> Send order details on WhatsApp</a>` : ''}
            <p style="font-size:12px;color:var(--muted);margin-top:12px">Keep your order number to <a href="#track">track your order</a>.</p>
          </div>`;
          const root = form.closest('[data-co-root]');
          if (root) { current = null; root.innerHTML = done; return; }
          $('#sf-drawer-title').textContent = 'Order placed';
          $('#sf-drawer-n').textContent = '';
          $('#sf-drawer-body').innerHTML = done;
        } catch (e) {
          msg.textContent = e.message; msg.style.display = 'block'; btn.disabled = false;
        }
      }

      const addToCart = (id, qty) => { cart[id] = Math.min(99, (cart[id] || 0) + qty); save(); refreshCart(); };
      function removeFromCart(id) {
        if (!cart[id]) return;
        delete cart[id];
        save(); refreshCart();
        toast('Removed from cart');
      }
      function goCheckout() {
        if (LAYOUT.checkout === 'drawer') { if (LAYOUT.product === 'popup') goHome(); openDrawer(); return; }
        closeCart();
        if (location.hash === '#checkout') route(); else location.hash = 'checkout';
      }
      function toggleWish(id) {
        id = String(id);
        const on = !isWished(id);
        wish = on ? [...wish, id] : wish.filter(x => x !== id);
        save();
        toast(on ? 'Saved to your wishlist' : 'Removed from your wishlist');
        renderAllCards();
      }
      // Remove one active filter chip on the shop page.
      function unfilter(k) {
        if (k === 'q') { f.q = ''; $('#sf-q').value = ''; }
        else if (k.startsWith('brand:')) f.brands = f.brands.filter(id => id !== Number(k.slice(6)));
        else if (k === 'price') { f.min = null; f.max = null; }
        else f[k] = false;
        f.page = 1;
        rerenderShop();
      }

      document.addEventListener('click', e => {
        const t = e.target;
        // Contact form: "Send another message" shows the (cleared) form again.
        const again = t.closest('[data-cform-again]');
        if (again) {
          const box = again.closest('.sf-cform-wrap');
          box.querySelector('.sf-cform-done').hidden = true;
          box.querySelector('.sf-cform').hidden = false;
          return;
        }
        // Links into the shop from outside it (menus, tiles, "View all") start from a clean set of filters.
        const fresh = t.closest('[data-fresh]');
        if (fresh) {
          resetFilters();
          const k = fresh.dataset.shopAll;
          if (k === 'sale') f.sale = true;
          if (k === 'featured') f.featured = true;
          if (k === 'new') f.sort = 'new';
        }
        const add = t.closest('[data-add]');
        if (add) { addToCart(add.dataset.add, 1); add.innerHTML = '<i class="fa fa-check"></i><span> Added</span>'; toast('Added to cart'); setTimeout(renderAllCards, 900); return; }
        const wb = t.closest('[data-wish]');
        if (wb) { e.preventDefault(); toggleWish(wb.dataset.wish); return; }
        const openEl = t.closest('[data-open]');
        if (openEl) { location.hash = 'p-' + openEl.dataset.open; return; }
        const opt = t.closest('[data-opt]');
        if (opt) {
          const p = byId[current?.id];
          if (p && hasOpts(p)) { const [a, b] = opt.dataset.opt.split(':'); chooseOpt(p, a, b); current.render(); }
          return;
        }
        const pqb = t.closest('[data-pq]');
        if (pqb) { pq = Math.max(1, Math.min(99, pq + Number(pqb.dataset.pq))); $('#sf-pq').textContent = pq; return; }
        const addq = t.closest('[data-addq]');
        if (addq) {
          addToCart(addq.dataset.addq, pq);
          addq.innerHTML = '<i class="fa fa-check"></i> Added to cart';
          toast('Added to cart');
          // A cart page would take the customer away from the product, so only the panels open here.
          if (LAYOUT.cart !== 'page') setTimeout(() => { if (LAYOUT.product === 'popup') goHome(); openDrawer(); }, 500);
          return;
        }
        const buy = t.closest('[data-buy]');
        if (buy) { addToCart(buy.dataset.buy, pq); goCheckout(); return; }
        const thumb = t.closest('[data-pimg]');
        if (thumb) {
          const img = thumb.closest('.sf-pd-gallery')?.querySelector('#sf-pd-main');
          if (img) img.src = thumb.dataset.pimg;
          thumb.parentElement.querySelectorAll('button').forEach(b => b.classList.toggle('on', b === thumb));
          return;
        }
        const tab = t.closest('[data-ptab]');
        if (tab) {
          const root = tab.closest('.sf-pd-tabs');
          root.querySelectorAll('[data-ptab]').forEach(b => b.classList.toggle('on', b === tab));
          root.querySelectorAll('[data-ppanel]').forEach(pn => pn.classList.toggle('on', pn.dataset.ppanel === tab.dataset.ptab));
          return;
        }
        const wo = t.closest('[data-wa-order]');
        if (wo) {
          const p = byId[wo.dataset.waOrder];
          const v = hasOpts(p) ? matchV(p, psel) : null;
          const l = v ? lineOf(keyOf(p.id, v.id)) : lineOf(p.id);
          const text = (v ? v.in_stock : p.in_stock)
            ? `Hi ${STORE}, I would like to order:\n${pq} x ${l.title} (${money(l.price)} each)\n${productUrl(p)}`
            : `Hi ${STORE}, is this available?\n${l.title}\n${productUrl(p)}`;
          window.open(waLink(text), '_blank', 'noopener');
          return;
        }
        const cp = t.closest('[data-copy-link]');
        if (cp) { navigator.clipboard?.writeText(cp.dataset.copyLink).then(() => toast('Link copied'), () => toast(cp.dataset.copyLink)); return; }
        // Shop page tools
        const pg = t.closest('[data-page]');
        if (pg) { f.page = Number(pg.dataset.page); rerenderShop(true); return; }
        const vw = t.closest('[data-view]');
        if (vw) { f.view = vw.dataset.view; try { localStorage.setItem('sf-view', JSON.stringify(f.view)); } catch (_) {} rerenderShop(); return; }
        const un = t.closest('[data-unfilter]');
        if (un) { unfilter(un.dataset.unfilter); return; }
        if (t.closest('[data-filters-open]')) { document.body.classList.add('sf-filters-on'); return; }
        if (t.closest('[data-filters-close]')) { document.body.classList.remove('sf-filters-on'); return; }
        if (t.closest('[data-clear-filters]')) {
          e.preventDefault();
          resetFilters();
          document.body.classList.remove('sf-filters-on');
          if (location.hash === '#shop') rerenderShop(); else location.hash = 'shop';
          return;
        }
        const sgq = t.closest('[data-sg-q]');
        if (sgq) { runSearch(sgq.dataset.sgQ); return; }
        if (t.closest('[data-go-checkout]')) { goCheckout(); return; }
        if (t.closest('[data-close-cart]')) { closeCart(); return; }
        const rm = t.closest('[data-rm]');
        if (rm) { removeFromCart(rm.dataset.rm); return; }
        if (t.closest('[data-clear-cart]')) {
          if (confirm('Remove all items from your cart?')) { cart = {}; save(); refreshCart(); toast('Your cart is empty now'); }
          return;
        }
        if (t.closest('[data-wa-cart]')) {
          const tt = totals();
          const lines = Object.entries(cart).map(([k, q]) => `${q} x ${lineOf(k).title} (${money(lineOf(k).price * q)})`).join('\n');
          window.open(waLink(`Hi ${STORE}, I would like to order:\n${lines}\nTotal: ${money(tt.total)}`), '_blank', 'noopener');
          return;
        }
        if (t.closest('[data-home]')) { e.preventDefault(); closeCart(); closeMenu(); goHome(); window.scrollTo({ top: 0, behavior: 'smooth' }); return; }
        const link = t.closest('a[href^="#"]');
        if (link && link.getAttribute('href') === location.hash) { e.preventDefault(); closeCart(); route(); return; } // same hash: no hashchange event
        if (link) { closeCart(); closeMenu(); return; }
        if (!t.closest('#sf-search')) closeSuggest();
        const inc = t.closest('[data-inc]');
        if (inc) { cart[inc.dataset.inc] = Math.min(99, cart[inc.dataset.inc] + 1); save(); refreshCart(); return; }
        const dec = t.closest('[data-dec]');
        if (dec) { const id = dec.dataset.dec; if (cart[id] <= 1) { removeFromCart(id); return; } cart[id]--; save(); refreshCart(); }
      });
      document.addEventListener('keydown', e => {
        if (e.key === 'Enter' && e.target.matches?.('[data-open]')) { location.hash = 'p-' + e.target.dataset.open; return; }
        if (e.key === 'Escape') {
          closeSuggest();
          if (document.body.classList.contains('sf-modal-on')) goHome(); else { closeCart(); closeMenu(); }
        }
      });
      document.addEventListener('submit', e => {
        const id = e.target.id;
        if (id === 'sf-form')       { e.preventDefault(); submit(e.target); }
        if (id === 'sf-track-form') { e.preventDefault(); submitTrack(e.target); }
        if (e.target.classList?.contains('sf-cform')) { e.preventDefault(); submitContact(e.target); }
        if (id === 'sf-search')     { e.preventDefault(); runSearch($('#sf-q').value); }
        if (id === 'sf-price-f') {
          e.preventDefault();
          const num = v => v === '' || isNaN(Number(v)) ? null : Math.max(0, Number(v));
          const fd = new FormData(e.target);
          f.min = num(fd.get('min')); f.max = num(fd.get('max'));
          if (f.min !== null && f.max !== null && f.min > f.max) [f.min, f.max] = [f.max, f.min];
          f.page = 1;
          rerenderShop();
        }
      });
      document.addEventListener('change', e => {
        const t = e.target;
        if (t.name === 'payment_method' && t.closest('#sf-form')) { const b = $('#sf-bank-pick'); if (b) b.hidden = t.value !== 'bank_transfer'; return; }
        if (t.id === 'sf-sort') { f.sort = t.value; f.page = 1; rerenderShop(); return; }
        if (t.dataset.f) { f[t.dataset.f] = t.checked; f.page = 1; rerenderShop(); return; }
        if (t.dataset.fBrand) {
          const id = Number(t.dataset.fBrand);
          f.brands = t.checked ? [...f.brands, id] : f.brands.filter(x => x !== id);
          f.page = 1;
          rerenderShop();
        }
      });
      $('#sf-cart-open').addEventListener('click', openCart);
      $('#sf-close').addEventListener('click', closeCart);
      $('#sf-bg').addEventListener('click', closeCart);
      $('#sf-menu-open').addEventListener('click', openMenu);
      $('#sf-menu-close').addEventListener('click', closeMenu);
      $('#sf-menu-bg').addEventListener('click', closeMenu);
      $('#sf-mclose').addEventListener('click', goHome);
      $('#sf-mbg').addEventListener('click', goHome);
      // Typing shows suggestions; on the shop page the results update as you type.
      document.addEventListener('input', e => {
        if (e.target.name === 'city' && e.target.closest('#sf-form')) townChanged(e.target.value);
      });
      $('#sf-q').addEventListener('input', e => {
        suggest(e.target.value);
        if (current?.kind === 'shop') { f.q = e.target.value.trim(); f.page = 1; rerenderShop(); }
      });
      $('#sf-q').addEventListener('focus', e => { if (e.target.value.trim()) suggest(e.target.value); });
      $('.sf-allcats')?.addEventListener('mouseleave', e => e.currentTarget.classList.remove('closed'));
      $('.sf-allcats-btn')?.addEventListener('click', e => e.currentTarget.parentElement.classList.remove('closed'));
      window.addEventListener('hashchange', route);

      // Website Design preview: the builder posts the part being edited and the preview shows
      // the page it lives on (shop, product, cart, checkout) or scrolls to it on the homepage.
      // Views are opened directly (no hash / history changes inside the sandboxed srcdoc frame).
      function previewGo(part) {
        closeCart(); closeMenu(); closeSuggest();
        if (part !== 'chat' && chatEl?.classList.contains('open')) chatOpen(false);
        const first = PRODUCTS[0];
        const home = sel => {
          hideViews();
          const el = sel && document.querySelector(sel);
          if (el) el.scrollIntoView({ block: 'start' }); else window.scrollTo(0, 0);
        };
        if (part === 'shop') { resetFilters(); openShop(); return; }
        if (part === 'product' && HAS_PAGE && first) {
          pq = 1;
          if (hasOpts(first)) pickDefault(first);
          setView('product', () => show('product', productHtml(first), LAYOUT.product === 'popup'), { id: first.id });
          return;
        }
        if (part === 'cart') {
          if (LAYOUT.cart === 'page') { setView('cart', () => show('cart', cartPageHtml(), false)); return; }
          home(); openDrawer(); return;
        }
        if (part === 'checkout') {
          if (LAYOUT.checkout === 'drawer') { home(); openDrawer(); return; }
          setView('checkout', () => show('checkout', checkoutHtml(), LAYOUT.checkout === 'popup'));
          return;
        }
        if (part === 'loader' || part === 'motion') document.getElementById('sf-pv-quiet')?.remove();
        if (part === 'loader') { home(); replayLoader(); return; }
        if (part === 'motion') { home(); replayMotion(); return; }
        if (part === 'footer') { home('.sf-foot'); return; }
        if (part === 'chat') { home(); chatOpen(true); return; }
        // Page parts: show that page (About / FAQ fall back to Contact until they have content).
        if (['info', 'contact', 'about', 'faq'].includes(part)) {
          const want = part === 'info' ? '#contact' : '#' + part;
          openInfo(document.getElementById('sf-pg-' + want.slice(1)) ? want : '#contact');
          return;
        }
        if (part === 'card' || part === 'blocks') { home(part === 'card' ? '.sf-card' : '.sf-block, .sf-row-block'); return; }
        home();
      }
      // Preview: play the loading screen again so the owner sees it.
      function replayLoader() {
        ROOT.classList.remove('sf-loaded');
        const ld = $('#sf-loader');
        if (ld) ld.replaceWith(ld.cloneNode(true)); // restarts its CSS animations
        if (LAYOUT.loader === 'fade') { document.body.style.animation = 'none'; void document.body.offsetWidth; document.body.style.animation = ''; }
        setTimeout(() => { ROOT.classList.add('sf-loaded'); if (rvIo) $$('[data-rv]').forEach(el => rvIo.observe(el)); }, 1400);
      }
      // Preview: run the animations again from the top of the page.
      function replayMotion() {
        if (!rvIo) return;
        $$('[data-rv], [data-rvd]').forEach(el => { rvIo.unobserve(el); el.removeAttribute('data-rv'); el.removeAttribute('data-rvd'); el.classList.remove('rv-in'); el.style.transitionDelay = ''; });
        rvFreshUntil = Date.now() + 1000;
        markReveal();
      }
      if (PREVIEW) {
        window.addEventListener('message', e => {
          if (e.source !== window.parent || !e.data || typeof e.data.sfPreview !== 'string') return;
          previewGo(e.data.sfPreview);
        });
      }

      // ── Chat box (chat-*): greets the customer by the time of day, suggests questions and answers
      // them from the owner's questions, the FAQ section, Store Setup (delivery, payment, hours,
      // location, tracking, returns) and the product list. All in the page - nothing is sent anywhere.
      const chatEl = $('#sf-chat');
      let chatStarted = false;
      let chatIntro = () => {}; // set below when the chat box is on
      function chatOpen(on) {
        if (!chatEl) return;
        chatEl.classList.toggle('open', on);
        chatEl.classList.remove('ping');
        $('#sf-chat-btn').setAttribute('aria-expanded', String(on));
        chatEl.querySelector('.sf-chat-teaser')?.remove();
        chatSeen();
        if (on && !chatStarted) { chatStarted = true; chatIntro(); }
        if (on && !PREVIEW && matchMedia('(min-width:561px)').matches) setTimeout(() => $('#sf-chat-in')?.focus(), 200);
      }
      const chatSeen = () => { if (!PREVIEW) try { sessionStorage.setItem(KEY.replace('sf-cart-', 'sf-chat-'), '1'); } catch (_) {} };
      const chatWasSeen = () => { try { return !!sessionStorage.getItem(KEY.replace('sf-cart-', 'sf-chat-')); } catch (_) { return false; } };

      if (CHAT && chatEl) (function () {
        const C = CHAT.contact || {};
        const body = $('#sf-chat-body');
        const MSG_AV = document.body.classList.contains('chat-messenger') ? chatEl.querySelector('.sf-chat-av')?.innerHTML || '' : '';
        const hour = new Date().getHours();
        const daypart = hour >= 5 && hour < 12 ? 'Good morning' : hour >= 12 && hour < 17 ? 'Good afternoon' : 'Good evening';
        const hello = (CHAT.greeting ? daypart : 'Hi there') + '!';
        const textHtml = t => esc(t).split(/\n{2,}/).map(p => '<p>' + p.replace(/\n/g, '<br>').replace(/(https?:\/\/[^\s<]+)/g, '<a href="$1" target="_blank" rel="noopener">$1</a>') + '</p>').join('');
        const hasContact = !!(C.phone || C.wa || C.email || C.address || C.hours);
        const act = (href, label, icon, cls = '', blank = false) => `<a class="sf-chat-act ${cls}" href="${esc(href)}"${blank ? ' target="_blank" rel="noopener"' : ''}><i class="${icon}"></i> ${esc(label)}</a>`;

        function contactHtml() {
          const rows = [];
          if (C.tel)   rows.push(`<a href="tel:${esc(C.tel)}"><i class="fa fa-phone"></i><span><b>Call us</b>${esc(C.phone)}</span></a>`);
          if (C.wa)    rows.push(`<a href="${esc(C.wa)}" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i><span><b>WhatsApp</b>${esc(C.waNo)}</span></a>`);
          if (C.email) rows.push(`<a href="mailto:${esc(C.email)}"><i class="fa fa-envelope"></i><span><b>Email</b>${esc(C.email)}</span></a>`);
          if (C.address) rows.push(C.map
            ? `<a href="${esc(C.map)}" target="_blank" rel="noopener"><i class="fa fa-location-dot"></i><span><b>Visit us</b>${esc(C.address)}</span></a>`
            : `<div><i class="fa fa-location-dot"></i><span><b>Visit us</b>${esc(C.address)}</span></div>`);
          if (C.hours) rows.push(`<div><i class="fa fa-clock"></i><span><b>Opening hours</b>${esc(C.hours)}</span></div>`);
          return rows.length ? `<div class="sf-chat-contact">${rows.join('')}</div>` : '';
        }

        // ── What the helper knows. Each entry: q (shown as a suggestion), a() (the answer as HTML),
        // and the words it is found by (its question, plus key words for the automatic answers).
        const STOP = new Set('a an the is are am was do does did can could i im you your we us our my me to of for in on at it its this that and or with what whats how much many please pls any have has there be will would should about from by get got tell know want need just so if some'.split(' '));
        const stem = w => w.length > 4 ? w.replace(/(ings|ing|ies|es|ed|s)$/, '') : w;
        const toks = t => String(t || '').toLowerCase().replace(/[^\p{L}\p{N}\s]/gu, ' ').split(/\s+/).filter(w => w && !STOP.has(w)).map(stem);
        const KB = [];
        const add = (q, a, words = '', weight = 1, extra = null) => KB.push({ q, a, weight, extra, t: new Set(toks(q + ' ' + words)), ta: new Set(typeof a === 'string' ? toks(a) : []) });

        (CHAT.questions || []).forEach(x => add(x.q, x.a, '', 1.15));
        (CHAT.faq || []).forEach(x => add(x.q, x.a, '', 1));

        if (CHAT.smart) {
          const shipHtml = () => {
            const out = [];
            if (SHIP.towns.length) out.push(`Delivery to ${esc(SHIP.towns.join(', '))} is <b>${SHIP.local > 0 ? money(SHIP.local) : 'free'}</b>. Everywhere else it is <b>${SHIP.flat > 0 ? money(SHIP.flat) : 'free'}</b>.`);
            else out.push(SHIP.flat > 0 ? `Delivery is <b>${money(SHIP.flat)}</b> per order.` : 'Delivery is <b>free</b>.');
            if (SHIP.freeOver) out.push(`Free delivery on orders over <b>${money(SHIP.freeOver)}</b>.`);
            if (MIN) out.push(`The minimum order is <b>${money(MIN)}</b>.`);
            return '<p>' + out.join(' ') + '</p>' + (POLICY.shipping ? `<div class="sf-chat-acts">${act('#page-shipping', 'Delivery details', 'fa fa-truck', 'alt')}</div>` : '');
          };
          add('How much is delivery?', shipHtml, 'delivery deliver shipping ship courier postage charge fee cost send dispatch free minimum island');
          if (PAY.length) add('How can I pay?', () => `<p>You can pay by:</p><ul>${PAY.map(p => `<li>${esc(p.label)}</li>`).join('')}</ul>`, 'pay payment card cash cod bank transfer visa master online method credit debit delivery');
          if (C.hours) add('What are your opening hours?', () => `<p>We are open <b>${esc(C.hours)}</b>.</p>`, 'open opening hour time close closing today weekend sunday saturday holiday');
          if (C.address || C.map) add('Where are you located?', () => (C.address ? `<p>You can find us at <b>${esc(C.address)}</b>.</p>` : '<p>Here is how to find us.</p>')
            + (C.map ? `<div class="sf-chat-acts">${act(C.map, 'Open in Maps', 'fa fa-map-location-dot', '', true)}</div>` : ''), 'where location locate address shop visit map direction branch outlet near');
          add('How do I track my order?', () => `<p>Open <b>Track order</b> and enter your order number and phone number to see where your order is.</p><div class="sf-chat-acts">${act('#track', 'Track my order', 'fa fa-truck-fast')}</div>`, 'track tracking order status where parcel package arrive receive delivered late');
          if (POLICY.returns) add('Can I return an item?', () => `<p>Yes - here is our ${esc(POLICY.returns.toLowerCase())} policy.</p><div class="sf-chat-acts">${act('#page-returns', POLICY.returns, 'fa fa-rotate-left', 'alt')}</div>`, 'return refund exchange replace replacement damage damaged wrong broken warranty');
        }
        if (hasContact) add('How can I contact you?', () => '<p>Here is how to reach us:</p>' + contactHtml(), 'contact call phone number email mail whatsapp talk speak human person agent reach support someone', 1, 'contact');

        // Best match for a typed question: shared words (and close word forms) with each entry.
        const overlap = (qt, set) => qt.reduce((n, w) => n + (set.has(w) ? 1 : w.length >= 4 && [...set].some(e => e.length >= 4 && (e.startsWith(w) || w.startsWith(e))) ? .6 : 0), 0);
        function bestEntry(qt) {
          let best = null, top = 0;
          KB.forEach(e => {
            const s = (overlap(qt, e.t) + overlap(qt, e.ta) * .25) * e.weight;
            if (s > top) { top = s; best = e; }
          });
          return best && top >= 1 && top / qt.length >= .34 ? best : null;
        }
        const catName = Object.fromEntries(CATS.map(c => [c.id, c.name]));
        const prodToks = PRODUCTS.map(p => new Set(toks([p.title, p.brand?.name, ...(p.category_ids || []).map(id => catName[id])].join(' '))));
        function findProducts(qt) {
          const need = Math.max(1, qt.length * .5);
          return PRODUCTS.map((p, i) => [p, overlap(qt, prodToks[i])])
            .filter(([, s]) => s >= need).sort((a, b) => b[1] - a[1] || b[0].in_stock - a[0].in_stock).slice(0, 3).map(([p]) => p);
        }
        const prodHtml = list => `<div class="sf-chat-prods">${list.map(p => `
          <a class="sf-chat-prod" href="${HAS_PAGE ? '#p-' + p.id : '#shop'}">
            <span class="sf-chat-prod-img"${p.image_url ? ` style="background-image:url('${esc(p.image_url).replace(/'/g, '%27')}')"` : ''}>${p.image_url ? '' : '<i class="fa fa-image"></i>'}</span>
            <span><b>${esc(p.title)}</b><small>${money(p.price)} <em>- ${p.in_stock ? 'In stock' : 'Out of stock'}</em></small></span>
          </a>`).join('')}</div>`;

        // ── Messages
        function say(html, who = 'bot') {
          const m = document.createElement('div');
          m.className = 'sf-chat-msg ' + who;
          m.innerHTML = html;
          // Messenger design: the helper's picture beside each answer.
          if (who === 'bot' && MSG_AV) m.insertAdjacentHTML('afterbegin', `<span class="sf-chat-mav">${MSG_AV}</span>`);
          body.appendChild(m);
          body.scrollTop = body.scrollHeight;
          return m;
        }
        function reply(html, then) {
          const t = say('<span class="sf-chat-typing"><i></i><i></i><i></i></span>');
          t.style.padding = '0';
          setTimeout(() => { t.style.padding = ''; t.innerHTML = (MSG_AV ? `<span class="sf-chat-mav">${MSG_AV}</span>` : '') + html; body.scrollTop = body.scrollHeight; then?.(); }, PREVIEW ? 250 : 550 + Math.min(600, html.length));
        }

        // Suggested questions: the owner's first, then the automatic ones, then the FAQ.
        let asked = new Set();
        function suggestions(n) { return KB.filter(e => !asked.has(e)).slice(0, n); }
        function renderChips() {
          $('#sf-chat-sugg').innerHTML = suggestions(8).map(e => `<button type="button" class="sf-chat-chip" title="${esc(e.q)}" data-chat-q="${KB.indexOf(e)}">${esc(e.q)}</button>`).join('');
        }
        const answerOf = e => typeof e.a === 'function' ? e.a() : textHtml(e.a);

        chatIntro = function () {
          const welcome = CHAT.welcome ? textHtml(CHAT.welcome) : '';
          if (document.body.classList.contains('chat-card')) {
            // Welcome card: the greeting and contact buttons sit in the header, the questions as cards.
            const acts = [C.wa && act(C.wa, 'WhatsApp', 'fa-brands fa-whatsapp', '', true), C.tel && act('tel:' + C.tel, 'Call', 'fa fa-phone'), C.email && act('mailto:' + C.email, 'Email', 'fa fa-envelope')].filter(Boolean);
            $('#sf-chat-hello').innerHTML = `<b>${esc(hello)} &#128075;</b>${welcome ? `<p>${esc(CHAT.welcome)}</p>` : ''}${CHAT.showContact && acts.length ? `<div class="sf-chat-acts">${acts.join('')}</div>` : ''}`;
            const list = suggestions(5);
            if (list.length) {
              const cards = document.createElement('div');
              cards.className = 'sf-chat-qcards';
              cards.innerHTML = '<b>Popular questions</b>' + list.map(e => `<button type="button" class="sf-chat-qcard" data-chat-q="${KB.indexOf(e)}">${esc(e.q)}<i class="fa fa-chevron-right"></i></button>`).join('');
              body.appendChild(cards);
            }
            if (CHAT.showContact && (C.hours || C.address)) say(`<p>${C.hours ? `We are open <b>${esc(C.hours)}</b>.` : ''} ${C.address ? `Find us at ${esc(C.address)}.` : ''}</p>`);
            renderChips();
            return;
          }
          say(`<p><b>${esc(hello)}</b> Welcome to ${esc(STORE)}. &#128075;</p>${welcome}`);
          if (CHAT.showContact && hasContact) setTimeout(() => say('<p>You can also reach us directly:</p>' + contactHtml()), PREVIEW ? 0 : 350);
          renderChips();
        };

        function ask(text, entry) {
          text = String(text || '').trim();
          if (!text) return;
          say(textHtml(text), 'me');
          $('#sf-chat-body .sf-chat-qcards')?.remove();
          if (entry) { asked.add(entry); reply(answerOf(entry), renderChips); return; }

          const qt = toks(text);
          const raw = text.toLowerCase();
          if (/^(hi+|hello|hey|hai|good (morning|afternoon|evening)|ayubowan|vanakkam)\b/.test(raw) && qt.length <= 3) {
            reply(`<p>${esc(hello)} How can we help you today?</p>`, renderChips); return;
          }
          if (/\b(thanks?|thank you|thx|ty)\b/.test(raw) && qt.length <= 4) { reply('<p>You are welcome! Anything else we can help with?</p>', renderChips); return; }
          if (!qt.length) { reply('<p>Could you tell me a little more? You can also pick a question below.</p>', renderChips); return; }

          const e = bestEntry(qt);
          const found = CHAT.products ? findProducts(qt) : [];
          let html = '';
          if (e) { asked.add(e); html = answerOf(e); }
          if (found.length) html += (e ? '<p>I also found these:</p>' : `<p>Here ${found.length === 1 ? 'is what' : 'are the products'} I found:</p>`) + prodHtml(found);
          if (!html) {
            html = textHtml(CHAT.fallback || 'Sorry, I do not have an answer for that yet.')
              + (hasContact ? contactHtml() : '')
              + (CHAT.products && PRODUCTS.length ? `<div class="sf-chat-acts">${act('#shop', 'Browse all products', 'fa fa-bag-shopping', 'alt')}</div>` : '');
          }
          reply(html, renderChips);
        }

        // ── Events
        $('#sf-chat-btn').addEventListener('click', () => chatOpen(!chatEl.classList.contains('open')));
        $('#sf-chat-x').addEventListener('click', () => chatOpen(false));
        $('#sf-chat-form').addEventListener('submit', ev => { ev.preventDefault(); const i = $('#sf-chat-in'); ask(i.value); i.value = ''; });
        chatEl.addEventListener('click', ev => {
          const q = ev.target.closest('[data-chat-q]');
          if (q) { const entry = KB[Number(q.dataset.chatQ)]; if (entry) ask(entry.q, entry); return; }
          // A link to a page of the shop: show it, and on phones close the chat so the page is visible.
          const a = ev.target.closest('.sf-chat-body a[href^="#"], .sf-chat-hello a[href^="#"]');
          if (a && !matchMedia('(min-width:561px)').matches) chatOpen(false);
        });
        document.addEventListener('keydown', ev => { if (ev.key === 'Escape' && chatEl.classList.contains('open')) chatOpen(false); });

        // Greeting bubble next to the button after a few seconds (once per visit).
        if (CHAT.teaser && !PREVIEW && !chatWasSeen()) setTimeout(() => {
          if (chatEl.classList.contains('open') || chatStarted) return;
          const t = document.createElement('div');
          t.className = 'sf-chat-teaser';
          t.setAttribute('role', 'status');
          t.innerHTML = `<b>${esc(hello)} &#128075;</b>Need help? Ask us anything.<button type="button" class="sf-chat-tx" aria-label="Hide">&times;</button>`;
          t.addEventListener('click', ev => { if (ev.target.closest('.sf-chat-tx')) { t.remove(); chatSeen(); return; } chatOpen(true); });
          chatEl.insertBefore(t, $('#sf-chat-btn'));
          chatEl.classList.add('ping');
        }, 4000);
      })();

      fillRows(); renderCounts();
      const startPart = PREVIEW ? document.querySelector('meta[name="sf-preview-part"]')?.content : null;
      if (startPart) previewGo(startPart); else route();
      markReveal();
    })();
    </script>
@endif
</body>
</html>
