<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Modules\Ecommerce\Models\Store;
use Modules\Ecommerce\Services\StoreService;

// Website builder: one variant per storefront part, saved in ecom_stores.layout.
beforeEach(function () {
    Schema::create('ecom_stores', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->string('name');
        $t->string('slug')->unique();
        $t->string('tagline')->nullable();
        $t->text('about')->nullable();
        $t->string('logo_url')->nullable();
        $t->string('banner_url')->nullable();
        $t->string('theme_color', 7)->nullable();
        $t->string('template', 30)->default('classic');
        $t->json('layout')->nullable();
        $t->json('sections')->nullable();
        $t->json('pages')->nullable();
        $t->json('chatbot')->nullable();
        $t->string('contact_email')->nullable();
        $t->string('contact_phone')->nullable();
        $t->string('whatsapp_number')->nullable();
        $t->boolean('whatsapp_chat')->default(true);
        $t->string('address')->nullable();
        $t->string('business_hours')->nullable();
        $t->string('map_url')->nullable();
        $t->string('currency')->nullable();
        $t->boolean('is_published')->default(false);
        $t->boolean('cod_enabled')->default(true);
        $t->boolean('bank_transfer_enabled')->default(false);
        $t->text('bank_transfer_details')->nullable();
        $t->decimal('shipping_flat_rate', 12, 2)->default(0);
        $t->decimal('free_shipping_over', 12, 2)->nullable();
        $t->decimal('min_order_amount', 12, 2)->nullable();
        $t->string('announcement')->nullable();
        $t->json('social_links')->nullable();
        $t->string('seo_title')->nullable();
        $t->string('seo_description')->nullable();
        $t->timestamps();
    });
});

function makeStore(array $attrs = []): Store
{
    return Store::create(array_merge([
        'business_id' => 1, 'name' => 'ABC Solution', 'slug' => 'abc-solution', 'template' => 'classic',
    ], $attrs));
}

it('every preset names a valid variant for every part', function () {
    expect(array_keys(Store::PRESETS))->toBe(array_keys(Store::TEMPLATES));
    foreach (Store::PRESETS as $layout) {
        expect(array_keys($layout))->toBe(array_keys(array_diff_key(Store::SECTIONS, array_flip(Store::EXTRA_PARTS))));
        foreach ($layout as $part => $variant) {
            expect(Store::SECTIONS[$part]['variants'])->toHaveKey($variant);
        }
    }
});

it('falls back to the template preset when no layout is saved', function () {
    expect(makeStore(['template' => 'bold'])->resolvedLayout())->toBe(Store::PRESETS['bold'] + ['loader' => 'none', 'motion' => 'none', 'chat' => 'none', 'info' => 'sidebar', 'contact' => 'cards', 'about' => 'side', 'faq' => 'accordion']);
});

it('keeps the loading screen and animations off until the owner picks them', function () {
    $store = makeStore(['template' => 'sleek', 'layout' => ['loader' => 'logo', 'motion' => 'rise']]);

    expect($store->resolvedLayout())->toMatchArray(['loader' => 'logo', 'motion' => 'rise'])
        ->and(makeStore(['slug' => 'other', 'layout' => ['motion' => 'spin']])->resolvedLayout()['motion'])->toBe('none');
});

it('fills unknown or missing parts from the preset', function () {
    $store = makeStore(['template' => 'minimal', 'layout' => ['header' => 'dark', 'card' => 'nope']]);

    expect($store->resolvedLayout())->toBe(['header' => 'dark'] + Store::PRESETS['minimal'] + ['loader' => 'none', 'motion' => 'none', 'chat' => 'none', 'info' => 'sidebar', 'contact' => 'cards', 'about' => 'side', 'faq' => 'accordion']);
});

it('merges a partial layout update with the current parts', function () {
    $store = makeStore(['template' => 'modern']);

    $store = app(StoreService::class)->update($store, ['layout' => ['footer' => 'dark', 'bogus' => 'x']]);

    expect($store->layout)->toBe(array_merge(Store::PRESETS['modern'], ['footer' => 'dark', 'loader' => 'none', 'motion' => 'none', 'chat' => 'none', 'info' => 'sidebar', 'contact' => 'cards', 'about' => 'side', 'faq' => 'accordion']))
        ->and($store->layout)->not->toHaveKey('bogus');
});

it('rejects variants that do not exist', function () {
    $rules = ['layout' => 'sometimes|array'] + collect(Store::SECTIONS)->mapWithKeys(fn ($def, $part) => [
        "layout.{$part}" => ['sometimes', 'string', Rule::in(array_keys($def['variants']))],
    ])->all();

    expect(Validator::make(['layout' => ['hero' => 'split']], $rules)->passes())->toBeTrue()
        ->and(Validator::make(['layout' => ['hero' => 'giant']], $rules)->fails())->toBeTrue();
});

it('renders the storefront with every variant of every part', function () {
    foreach (Store::SECTIONS as $part => $def) {
        foreach (array_keys($def['variants']) as $variant) {
            $store  = makeStore(['slug' => "s-{$part}-{$variant}", 'is_published' => true, 'about' => 'We sell things.', 'social_links' => ['facebook' => 'https://facebook.com/x']]);
            $layout = array_merge(Store::PRESETS['classic'], [$part => $variant]);

            $html = view('ecommerce::storefront', [
                'store'      => $store,
                'template'   => 'classic',
                'layout'     => $layout,
                'products'   => collect([['id' => 1, 'title' => 'Mug', 'description' => 'Big', 'image_url' => null, 'price' => 10.0, 'compare_at_price' => null, 'is_featured' => false, 'in_stock' => true]]),
                'slides'     => collect(),
                'payMethods' => [['key' => 'cod', 'label' => 'Cash on delivery', 'online' => false]],
            ])->render();

            $prefix = ['header' => 'hd', 'hero' => 'hero', 'slide' => 'sl', 'card' => 'card', 'shop' => 'sp', 'product' => 'pd', 'cart' => 'cart', 'checkout' => 'co', 'footer' => 'ft', 'loader' => 'ld', 'motion' => 'mo', 'chat' => 'chat', 'info' => 'ip', 'contact' => 'ct', 'about' => 'ab', 'faq' => 'fq'][$part] ?? null;
            if (! $prefix) {
                continue; // parts drawn on other pages (order confirmation)
            }
            expect($html)->toContain("{$prefix}-{$variant}")
                ->and($html)->not->toContain('—');
        }
    }
});

// ── Homepage sections, contact details and policy pages ──────────────────────

function renderStorefront(Store $store, array $extra = []): string
{
    return view('ecommerce::storefront', array_merge([
        'store'      => $store,
        'template'   => $store->templateKey(),
        'layout'     => $store->resolvedLayout(),
        'products'   => collect([
            ['id' => 1, 'category_ids' => [7], 'title' => 'Mug', 'description' => 'Big', 'image_url' => null, 'price' => 10.0, 'compare_at_price' => 15.0, 'is_featured' => true, 'in_stock' => true],
            ['id' => 2, 'category_ids' => [], 'title' => 'Plate', 'description' => null, 'image_url' => null, 'price' => 5.0, 'compare_at_price' => null, 'is_featured' => false, 'in_stock' => false],
        ]),
        'categories' => collect([['id' => 7, 'name' => 'Kitchen', 'parent_id' => null], ['id' => 8, 'name' => 'Cups', 'parent_id' => 7]]),
        'brands'     => collect([['id' => 3, 'name' => 'Acme']]),
        'slides'     => collect(),
        'payMethods' => [['key' => 'cod', 'label' => 'Cash on delivery', 'online' => false]],
        'sections'   => $store->resolvedSections(),
        'pages'      => $store->filledPages(),
    ], $extra))->render();
}

it('gives every template a preset and the new looks render', function () {
    foreach (array_keys(Store::TEMPLATES) as $tpl) {
        $html = renderStorefront(makeStore(['slug' => "t-{$tpl}", 'template' => $tpl, 'is_published' => true]));
        expect($html)->toContain("tpl-{$tpl}")->and($html)->not->toContain('—');
    }
});

it('starts new stores with the default homepage and no longer forces the product grid', function () {
    $types = fn (array $list) => array_column($list, 'type');

    expect($types(makeStore()->resolvedSections()))->toBe(['features', 'categories', 'featured', 'sale', 'brands', 'products', 'about', 'contact'])
        ->and($types(Store::normalizeSections([['type' => 'faq']])))->toBe(['faq']);
});

it('keeps a picked category on category sections and allows several of them', function () {
    $out = Store::normalizeSections([
        ['type' => 'category', 'category_id' => '7', 'limit' => 4],
        ['type' => 'category', 'category_id' => 'abc'],
        ['type' => 'brands', 'title' => 'Top brands'],
    ]);

    expect(array_column($out, 'type'))->toBe(['category', 'category', 'brands'])
        ->and($out[0]['category_id'])->toBe(7)->and($out[0]['limit'])->toBe(4)
        ->and($out[1]['category_id'])->toBeNull()
        ->and($out[2]['title'])->toBe('Top brands');
});

it('cleans saved sections: unknown types, duplicates, bad links and extra keys', function () {
    $out = Store::normalizeSections([
        ['type' => 'nope'],
        ['type' => 'banner', 'title' => '  Sale  ', 'button_link' => 'javascript:alert(1)', 'image_url' => 'https://x.test/a.jpg', 'evil' => 'x'],
        ['type' => 'banner', 'title' => 'Second banner'],
        ['type' => 'featured', 'limit' => 999],
        ['type' => 'featured'],
        ['type' => 'products', 'on' => false],
        ['type' => 'features', 'items' => [['icon' => 'fa-bomb', 'title' => 'Fast'], ['title' => ''], 'junk']],
        ['type' => 'testimonials', 'items' => [['name' => 'Ann', 'text' => 'Great', 'rating' => 9], ['name' => 'Empty']]],
        ['type' => 'faq', 'items' => [['q' => 'Open?', 'a' => 'Yes'], ['q' => 'No answer']]],
    ]);

    expect(array_column($out, 'type'))->toBe(['banner', 'banner', 'featured', 'products', 'features', 'testimonials', 'faq'])
        ->and($out[0]['title'])->toBe('Sale')
        ->and($out[0]['button_link'])->toBeNull()
        ->and($out[0]['image_url'])->toBe('https://x.test/a.jpg')
        ->and($out[0])->not->toHaveKey('evil')
        ->and($out[2]['limit'])->toBe(24)
        ->and($out[3]['on'])->toBeFalse()
        ->and($out[4]['items'])->toBe([['icon' => 'fa-star', 'title' => 'Fast', 'text' => null]])
        ->and($out[5]['items'])->toBe([['name' => 'Ann', 'text' => 'Great', 'rating' => 5]])
        ->and($out[6]['items'])->toBe([['q' => 'Open?', 'a' => 'Yes']]);
});

it('shows the first few FAQ questions on the homepage and all of them on the FAQ page', function () {
    $items = collect(range(1, 7))->map(fn ($n) => ['q' => "Question number $n?", 'a' => "Answer $n"])->all();

    expect(Store::normalizeSections([['type' => 'faq', 'items' => $items]])[0]['show'])->toBe(5)
        ->and(Store::normalizeSections([['type' => 'faq', 'show' => 99]])[0]['show'])->toBe(30);

    $html = renderStorefront(makeStore(['is_published' => true, 'sections' => [['type' => 'faq', 'show' => 3, 'items' => $items]]]));

    // 3 on the homepage + all 7 in the #faq page template
    expect(substr_count($html, 'Question number 1?'))->toBe(2)
        ->and(substr_count($html, 'Question number 7?'))->toBe(1)
        ->and($html)->toContain('See all 7 questions');
});

it('saves sections and policy pages through the store service', function () {
    $store = app(StoreService::class)->update(makeStore(), [
        'sections' => [['type' => 'faq', 'items' => [['q' => 'Q', 'a' => 'A']]]],
        'pages'    => ['returns' => '  7 day returns  ', 'privacy' => '', 'bogus' => 'x'],
    ]);

    expect(array_column($store->sections, 'type'))->toBe(['faq'])
        ->and($store->pages)->toBe(['returns' => '7 day returns'])
        ->and($store->filledPages())->toBe(['returns' => ['title' => 'Returns & refunds', 'body' => '<p>7 day returns</p>', 'custom' => false]]);

    // A partial pages update keeps the other pages.
    $store = app(StoreService::class)->update($store, ['pages' => ['terms' => 'Be nice']]);
    expect($store->pages)->toBe(['returns' => '7 day returns', 'terms' => 'Be nice']);
});

it('cleans rich text policy pages and escapes plain text ones', function () {
    $store = app(StoreService::class)->update(makeStore(), ['pages' => [
        'shipping' => '<h2>Delivery</h2><p><strong>Free</strong> over 5000<script>alert(1)</script></p><p><a href="javascript:alert(1)">x</a> <a href="https://a.test">map</a></p>',
        'privacy'  => '<p> </p><p><br></p>',
        'terms'    => "Line <1>\nLine 2\n\nPart 2",
    ]]);

    $pages = $store->filledPages();

    expect($store->pages)->not->toHaveKey('privacy')
        ->and($pages['shipping']['body'])->toContain('<h2>Delivery</h2>')->toContain('<strong>Free</strong>')
        ->toContain('href="https://a.test"')->not->toContain('script')->not->toContain('javascript')
        ->and($pages['terms']['body'])->toBe('<p>Line &lt;1&gt;<br>' . "\n" . 'Line 2</p><p>Part 2</p>');
});

it('cleans rich text bank details and shows them at checkout', function () {
    $store = app(StoreService::class)->update(makeStore(['is_published' => true, 'bank_transfer_enabled' => true]), [
        'bank_transfer_details' => '<p><strong>DFCC Bank</strong></p><ul><li>Acc: 2006563738</li><li>Matara</li></ul><script>alert(1)</script>',
    ]);

    expect($store->bank_transfer_details)->toContain('<strong>DFCC Bank</strong>')->toContain('<li>Matara</li>')->not->toContain('script');

    $html = renderStorefront($store);
    expect($html)->toContain('id="sf-bank-pick"')->toContain(trim(json_encode('<strong>DFCC Bank', JSON_HEX_TAG), '"'))->not->toContain('alert(1)');

    // Old plain text values still show line by line; an empty editor saves nothing.
    expect(\Modules\Ecommerce\Support\RichText::toHtml("DFCC Bank\n2006563738"))->toBe("<p>DFCC Bank<br>\n2006563738</p>")
        ->and(app(StoreService::class)->update($store, ['bank_transfer_details' => '<p><br></p>'])->bank_transfer_details)->toBeNull();
});

it('builds WhatsApp links from the number', function () {
    expect(makeStore(['whatsapp_number' => '+94 77 123-4567'])->whatsappLink('Hi there'))->toBe('https://wa.me/94771234567?text=Hi%20there')
        ->and(makeStore(['slug' => 'no-wa', 'whatsapp_number' => '12'])->whatsappLink())->toBeNull();
});

it('renders every section type, contact details, pages and the WhatsApp button', function () {
    $sections = collect(Store::BLOCKS)->keys()->map(fn ($t) => Store::blankBlock($t))->all();
    $sections[array_search('testimonials', array_keys(Store::BLOCKS))]['items'] = [['name' => 'Ann', 'text' => 'Lovely shop', 'rating' => 4]];
    $sections[array_search('faq', array_keys(Store::BLOCKS))]['items'] = [['q' => 'Do you deliver?', 'a' => 'Yes, island-wide.']];

    $store = makeStore([
        'is_published'    => true,
        'about'           => 'Family shop since 1990.',
        'contact_phone'   => '011 234 5678',
        'whatsapp_number' => '+94771234567',
        'business_hours'  => 'Mon - Sat: 9 - 6',
        'address'         => '1 Main St, Colombo',
        'sections'        => $sections,
        'pages'           => ['returns' => 'Return within 7 days.'],
        'social_links'    => ['x-twitter' => 'https://x.com/abc', 'evil' => 'https://evil.test'],
        'layout'          => ['header' => 'links', 'card' => 'list', 'footer' => 'brand'],
    ]);
    $html = renderStorefront($store);

    expect($html)
        ->toContain('Shop by category')->toContain('href="#c-7"')
        ->toContain('data-row="featured"')->toContain('data-row="sale"')->toContain('data-row="new"')
        ->toContain('data-row="products"')->toContain('data-row="category"')
        ->toContain('Shop by brand')->toContain('href="#b-3"')
        ->toContain('Big weekend sale')
        ->toContain('Fast delivery')
        ->toContain('Family shop since 1990.')
        ->toContain('Lovely shop')
        ->toContain('Do you deliver?')
        ->toContain('Chat on WhatsApp')
        ->toContain('Mon - Sat: 9 - 6')
        ->toContain('https://wa.me/94771234567')
        ->toContain('class="sf-wa-float"')
        ->toContain('id="sf-pg-page-returns"')->toContain('Returns &amp; refunds')
        ->toContain('id="sf-pg-faq"')->toContain('id="sf-pg-about"')->toContain('id="sf-pg-contact"')
        ->toContain('fa-x-twitter')->not->toContain('evil.test')
        ->toContain('hd-links')->toContain('card-list')->toContain('ft-brand')
        ->not->toContain('—');
});

it('hides sections that are turned off and the chat button when disabled', function () {
    $store = makeStore([
        'is_published'    => true,
        'whatsapp_number' => '+94771234567',
        'whatsapp_chat'   => false,
        'sections'        => [['type' => 'banner', 'on' => false, 'title' => 'Hidden promo'], ['type' => 'products']],
    ]);
    $html = renderStorefront($store);

    expect($html)->not->toContain('Hidden promo')->and($html)->not->toContain('class="sf-wa-float"');
});

// ── Live preview in the desktop Website Design window ────────────────────────

it('previews an unsaved design without saving it, even while the store is offline', function () {
    $this->mock(\Modules\Ecommerce\Services\ListingService::class)->shouldReceive('storefront')->andReturn(new \Illuminate\Database\Eloquent\Collection());
    $this->mock(\Modules\Ecommerce\Services\SlideService::class)->shouldReceive('list')->andReturn(collect());
    $this->mock(\Modules\Ecommerce\Services\OrderService::class)->shouldReceive('allowedMethods')->andReturn(['cod']);

    $store = makeStore(['is_published' => false, 'theme_color' => '#111111']);
    $store->setRelation('business', new \Modules\Business\Models\Business());

    $html = app(\Modules\Ecommerce\Services\StorefrontService::class)->previewHtml($store, [
        'template'    => 'luxury',
        'theme_color' => '#ff0000',
        'layout'      => ['footer' => 'brand'],
        'sections'    => [['type' => 'faq', 'title' => 'Draft FAQ', 'items' => [['q' => 'Draft question?', 'a' => 'Yes']]]],
    ]);

    expect($html)->toContain('tpl-luxury')->toContain('ft-brand')->toContain('--accent:#ff0000')
        ->toContain('Draft question?')
        ->not->toContain('opening soon');

    $fresh = $store->fresh();
    expect($fresh->template)->toBe('classic')
        ->and($fresh->theme_color)->toBe('#111111')
        ->and($fresh->sections)->toBeNull()
        ->and($fresh->is_published)->toBeFalse();
});

it('renders product cards on the server', function () {
    $html = renderStorefront(makeStore(['is_published' => true, 'sections' => [['type' => 'featured'], ['type' => 'products']]]));

    expect($html)->toContain('data-add="1"')->toContain('-33%')->toContain('Sold out')->toContain('data-row="products"');
});

it('renders the Marketplace and Hardware navbars with a category menu and the hero category list', function () {
    foreach (['market', 'bold'] as $tpl) {
        $html = renderStorefront(makeStore(['slug' => "nav-{$tpl}", 'template' => $tpl, 'is_published' => true, 'contact_phone' => '011 222 3333']));

        expect($html)->toContain('class="sf-catbar"')->toContain('All categories')
            ->toContain('class="sf-mega-sub"')->toContain('href="#c-8"')       // subcategory in the menu
            ->toContain('class="sf-topbar"')->toContain('011 222 3333')
            ->toContain('sf-hero-cats')->toContain('Deals')
            ->toContain('sp-sidebar')->toContain('pd-full')
            ->not->toContain('—');
    }
});

it('ships the shop page, product page and search in the storefront script', function () {
    $html = renderStorefront(makeStore(['is_published' => true]));

    expect($html)->toContain('function shopHtml()')->toContain('function productHtml(p)')
        ->toContain('id="sf-search"')->toContain('id="sf-suggest"')
        ->toContain('"Acme"');
});

it('renders a category section with only that category\'s products', function () {
    $html = renderStorefront(makeStore(['is_published' => true, 'sections' => [['type' => 'category', 'category_id' => 7]]]));

    expect($html)->toContain('data-cat="7"')->toContain('<h2>Kitchen</h2>')->toContain('data-add="1"')->not->toContain('data-add="2"');
});

// ── The store's own pages ────────────────────────────────────────────────────

it('saves the store\'s own pages with unique web addresses and keeps policy pages', function () {
    $store = app(StoreService::class)->update(makeStore(), ['pages' => [
        'returns' => '<p>7 days</p>',
        'custom'  => [
            ['title' => 'Warranty', 'body' => '<p>One year<script>x</script></p>'],
            ['title' => 'Warranty', 'body' => '<p>Second</p>'],
            ['title' => 'Terms', 'body' => '<p>Clash</p>'],            // id may not reuse a policy key
            ['title' => '   ', 'body' => '<p>No title</p>'],             // dropped
        ],
    ]]);

    $own = $store->customPages();
    expect(array_column($own, 'id'))->toBe(['warranty', 'warranty-2', 'terms-2'])
        ->and($own[0]['body'])->not->toContain('script');

    // Keeps its id when renamed; empty pages stay saved but are hidden on the website.
    $store = app(StoreService::class)->update($store, ['pages' => ['custom' => [
        ['id' => 'warranty', 'title' => 'Warranty & repairs', 'body' => '<p>One year</p>'],
        ['title' => 'Draft', 'body' => ''],
    ]]]);
    expect(array_column($store->customPages(), 'id'))->toBe(['warranty', 'draft'])
        ->and(array_keys($store->filledPages()))->toBe(['returns', 'warranty'])
        ->and($store->filledPages()['warranty'])->toMatchArray(['title' => 'Warranty & repairs', 'custom' => true]);
});

it('shows own pages, the help menu, policy text on products and the checkout agreement', function () {
    $store = makeStore(['is_published' => true, 'pages' => [
        'shipping' => '<p>Island-wide delivery</p>',
        'terms'    => '<p>Be nice</p>',
        'custom'   => [['id' => 'warranty', 'title' => 'Warranty', 'body' => '<p>One year on laptops</p>']],
    ]]);
    $html = renderStorefront($store);

    expect($html)->toContain('id="sf-pg-page-warranty"')->toContain('One year on laptops')
        ->toContain('href="#page-warranty"')
        ->toContain('id="sf-pg-nav"')->toContain('Help &amp; information')
        ->toContain('id="sf-pd-policy-shipping"')->toContain('Island-wide delivery')
        ->toContain('By placing your order you agree')
        ->not->toContain('—');
});

it('gives every industry template a suggested brand colour, icon and industry', function () {
    foreach (Store::TEMPLATES as $key => $t) {
        expect($t['color'])->toMatch('/^#[0-9a-f]{6}$/i')
            ->and($t['icon'])->toStartWith('fa-')
            ->and($t['industry'])->not->toBeEmpty();
    }
});

it('renders the offer strip, category pills, category menu and over-the-photo navbars', function () {
    $promo = renderStorefront(makeStore(['slug' => 'n-promo', 'template' => 'classic', 'is_published' => true, 'announcement' => 'Free delivery this week']));
    expect($promo)->toContain('hd-promo')->toContain('sf-topbar-offer')->toContain('Free delivery this week')
        ->toContain('Categories')->not->toContain('class="sf-announce"');

    $pills = renderStorefront(makeStore(['slug' => 'n-pills', 'template' => 'fresh', 'is_published' => true]));
    expect($pills)->toContain('hd-pills')->toContain('Welcome to ABC Solution')->toContain('class="sf-catbar"')->toContain('All offers');

    $inline = renderStorefront(makeStore(['slug' => 'n-inline', 'template' => 'tech', 'is_published' => true, 'announcement' => 'No.1 IT partner']));
    expect($inline)->toContain('class="sf-nav-cats"')->toContain('class="sf-nc-sub"')->toContain('href="#c-8"')
        ->toContain('sf-announce-below')->toContain('No.1 IT partner');

    $over = renderStorefront(makeStore(['slug' => 'n-over', 'template' => 'fashion', 'is_published' => true]));
    expect($over)->toContain('class="tpl-fashion hd-over hd-overlay hero-full');

    $notOver = renderStorefront(makeStore(['slug' => 'n-over2', 'template' => 'fashion', 'is_published' => true, 'layout' => ['hero' => 'boxed']]));
    expect($notOver)->toContain('class="tpl-fashion hd-overlay hero-boxed');
});

it('renders the deal ribbon, savings line, stock label and short description on cards', function () {
    $html = renderStorefront(makeStore(['is_published' => true, 'template' => 'fresh', 'sections' => [['type' => 'products']]]));

    expect($html)->toContain('card-deal')->toContain('class="sf-ribbon">33%<small>OFF</small>')
        ->toContain('Save 5.00')->toContain('sf-stock-pill no')->toContain('<p class="sf-card-desc">Big</p>');
});

it('picks a readable text colour for light brand colours', function () {
    expect(renderStorefront(makeStore(['slug' => 'c-lime', 'is_published' => true, 'theme_color' => '#c6f135'])))->toContain('--on-accent:#111827')
        ->and(renderStorefront(makeStore(['slug' => 'c-blue', 'is_published' => true, 'theme_color' => '#0b8fd1'])))->toContain('--on-accent:#fff');
});

it('offers style templates (modern, minimal, professional) apart from the shop templates', function () {
    $styles = collect(Store::TEMPLATES)->where('group', 'style')->keys()->all();

    expect($styles)->toContain('sleek', 'clean', 'pro', 'editorial', 'nordic', 'noir', 'vibrant')
        ->and(collect(Store::TEMPLATES)->where('group', '!=', 'style')->count())->toBeGreaterThan(15);
});

// ── Chat box ─────────────────────────────────────────────────────────────────

it('keeps the chat box off until the owner picks a design, and presets leave it alone', function () {
    $store = makeStore(['template' => 'sleek']);
    expect($store->resolvedLayout()['chat'])->toBe('none');

    $store = app(StoreService::class)->update($store, ['layout' => ['chat' => 'card']]);
    $store = app(StoreService::class)->update($store, ['layout' => Store::PRESETS['noir']]);
    expect($store->resolvedLayout()['chat'])->toBe('card');
});

it('cleans chat box settings and keeps the rest on a partial update', function () {
    $store = makeStore();
    expect($store->resolvedChatbot())->toBe(Store::CHAT_DEFAULTS);

    $store = app(StoreService::class)->update($store, ['chatbot' => [
        'name'      => '  Ruwan  ',
        'avatar'    => 'fa-not-an-icon',
        'greeting'  => '0',
        'position'  => 'middle',
        'questions' => [
            ['q' => 'Do you open on Poya days?', 'a' => 'Yes, from 9 to 1.'],
            ['q' => 'No answer', 'a' => ''],
            'junk',
        ],
        'bogus'     => 'x',
    ]]);
    $chat = $store->resolvedChatbot();

    expect($chat['name'])->toBe('Ruwan')
        ->and($chat['avatar'])->toBe('logo')
        ->and($chat['greeting'])->toBeFalse()
        ->and($chat['position'])->toBe('right')
        ->and($chat['questions'])->toBe([['q' => 'Do you open on Poya days?', 'a' => 'Yes, from 9 to 1.']])
        ->and($store->chatbot)->not->toHaveKey('bogus');

    $store = app(StoreService::class)->update($store, ['chatbot' => ['position' => 'left']]);
    expect($store->resolvedChatbot())->toMatchArray(['name' => 'Ruwan', 'position' => 'left', 'greeting' => false]);
});

it('renders the chat box with contact details and hides the WhatsApp button while it is on', function () {
    $store = makeStore([
        'is_published' => true, 'whatsapp_number' => '+94 77 123 4567', 'contact_phone' => '0112345678',
        'business_hours' => 'Mon - Sat, 9am - 6pm', 'layout' => ['chat' => 'bubble'],
        'chatbot' => ['name' => 'Ruwan', 'position' => 'left', 'button_text' => 'Ask us', 'questions' => [['q' => 'Gift wrap?', 'a' => 'Yes, free.']]],
    ]);
    $html = renderStorefront($store, ['chatbot' => $store->resolvedChatbot()]);

    expect($html)->toContain('chat-bubble')
        ->toContain('id="sf-chat"')
        ->toContain('pos-left')
        ->toContain('Ask us')
        ->toContain('Gift wrap?')
        ->toContain('Mon - Sat, 9am - 6pm')
        ->not->toContain('class="sf-wa-float"')
        ->not->toContain('—');

    $off = renderStorefront(makeStore(['slug' => 'off', 'is_published' => true, 'whatsapp_number' => '+94 77 123 4567']));
    expect($off)->not->toContain('id="sf-chat"')->toContain('class="sf-wa-float"');
});

it('accepts chat box settings in the design rules and rejects bad ones', function () {
    $rules = (new ReflectionMethod(\Modules\Ecommerce\Http\Controllers\Api\EcommerceApiController::class, 'designRules'))->invoke(null);

    expect(Validator::make(['chatbot' => ['avatar' => 'fa-robot', 'position' => 'left', 'questions' => [['q' => 'Hi?', 'a' => 'Hello']]]], $rules)->passes())->toBeTrue()
        ->and(Validator::make(['chatbot' => ['avatar' => 'fa-bomb']], $rules)->fails())->toBeTrue()
        ->and(Validator::make(['chatbot' => ['questions' => array_fill(0, Store::MAX_CHAT_QUESTIONS + 1, ['q' => 'a', 'a' => 'b'])]], $rules)->fails())->toBeTrue();
});

it('cleans the chat button icon, sizes, shape and colours', function () {
    $ok = Store::normalizeChatbot(['icon' => 'fa-robot', 'button_size' => 'lg', 'button_shape' => 'square', 'window_size' => 'sm', 'window_shape' => 'square', 'color' => '#FFD700', 'icon_color' => '#111111']);
    expect($ok)->toMatchArray(['icon' => 'fa-robot', 'button_size' => 'lg', 'button_shape' => 'square', 'window_size' => 'sm', 'window_shape' => 'square', 'color' => '#ffd700', 'icon_color' => '#111111']);

    $bad = Store::normalizeChatbot(['icon' => 'fa-skull', 'button_size' => 'xl', 'button_shape' => 'star', 'window_size' => 'huge', 'window_shape' => 'blob', 'color' => 'red', 'icon_color' => '#12']);
    expect($bad)->toMatchArray(['icon' => 'fa-comments', 'button_size' => 'md', 'button_shape' => 'circle', 'window_size' => 'md', 'window_shape' => 'rounded', 'color' => null, 'icon_color' => null]);
});

it('puts the chat colours, sizes and icon on the chat box, with readable text on light colours', function () {
    $store = makeStore([
        'is_published' => true, 'layout' => ['chat' => 'messenger'],
        'chatbot' => ['icon' => 'fa-headset', 'button_size' => 'lg', 'button_shape' => 'rounded', 'window_size' => 'sm', 'window_shape' => 'square', 'color' => '#ffd700', 'icon_color' => '#0000ff'],
    ]);
    $html = renderStorefront($store, ['chatbot' => $store->resolvedChatbot()]);

    expect($html)->toContain('chat-messenger')
        ->toContain('btn-lg shape-rounded win-sm box-square')
        ->toContain('--cc:#ffd700;--cc-on:#111827;--cc-icx:#0000ff')
        ->toContain('fa fa-headset ic-open');

    // No colour picked: the look's brand colour, no icon override.
    $plain = makeStore(['slug' => 'plain', 'is_published' => true, 'layout' => ['chat' => 'dark']]);
    expect(renderStorefront($plain, ['chatbot' => $plain->resolvedChatbot()]))
        ->toContain('--cc:var(--accent);--cc-on:var(--on-accent)')->not->toContain(';--cc-icx:');
});

it('keeps the About us text as cleaned rich text and cuts banner text to 1000', function () {
    $out = Store::normalizeSections([
        ['type' => 'about', 'text' => '<p>We are <strong>local</strong><script>alert(1)</script></p><ul><li>Fast</li></ul>'],
        ['type' => 'banner', 'text' => str_repeat('a', 1500)],
        ['type' => 'about', 'text' => 'second about is dropped'],
    ]);

    expect($out[0]['text'])->toContain('<strong>local</strong>')->toContain('<li>Fast</li>')->not->toContain('script')
        ->and(mb_strlen($out[1]['text']))->toBe(1000)
        ->and($out)->toHaveCount(2);
    expect(Store::normalizeSections([['type' => 'about', 'text' => '<p> </p>']])[0]['text'])->toBeNull();
});

describe('Write with AI', function () {
    beforeEach(function () {
        Schema::create('ecom_listings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('business_id');
            $t->unsignedBigInteger('product_id')->nullable();
            $t->boolean('is_published')->default(true);
            $t->string('title')->nullable();
            $t->integer('sort_order')->default(0);
            $t->timestamps();
        });
    });

    $reply = fn (string $json) => ['successful' => true, 'status' => 200, 'json' => ['candidates' => [['content' => ['parts' => [['text' => $json]]]]]]];

    it('returns cleaned rich text for the About us story', function () use ($reply) {
        $gemini = Mockery::mock(\Modules\Pos\Services\PosGeminiClient::class);
        $gemini->shouldReceive('generate')->once()->andReturn($reply('{"text":"<p>Hello — friends</p><script>x</script>"}'));

        $out = (new \Modules\Ecommerce\Services\StoreCopyAiService($gemini))->write(makeStore(), ['kind' => 'about']);

        expect($out['text'])->toBe('<p>Hello - friends</p>');
    });

    it('returns question and answer items for a list', function () use ($reply) {
        $gemini = Mockery::mock(\Modules\Pos\Services\PosGeminiClient::class);
        $gemini->shouldReceive('generate')->once()->andReturn($reply('```json' . "\n" . '{"items":[{"q":"Do you deliver?","a":"Yes."},{"q":"","a":"no question"}]}' . "\n```"));

        $out = (new \Modules\Ecommerce\Services\StoreCopyAiService($gemini))->write(makeStore(), ['kind' => 'faq_list']);

        expect($out['items'])->toBe([['q' => 'Do you deliver?', 'a' => 'Yes.']]);
    });

    it('needs a question before suggesting an answer, and reports a missing API key', function () {
        $gemini = Mockery::mock(\Modules\Pos\Services\PosGeminiClient::class);
        $gemini->shouldReceive('generate')->once()->andReturn(['successful' => false, 'status' => 0, 'json' => null]);
        $svc   = new \Modules\Ecommerce\Services\StoreCopyAiService($gemini);
        $store = makeStore();

        expect($svc->write($store, ['kind' => 'faq_answer', 'question' => ' '])['status'])->toBe(422)
            ->and($svc->write($store, ['kind' => 'banner']))->toMatchArray(['status' => 422, 'error' => 'AI writing is not set up on the server yet.']);
    });
});

it('writes a store page from its title and the delivery details', function () {
    Schema::create('ecom_listings', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->unsignedBigInteger('product_id')->nullable();
        $t->boolean('is_published')->default(true);
        $t->string('title')->nullable();
        $t->integer('sort_order')->default(0);
        $t->timestamps();
    });
    $prompt = null;
    $gemini = Mockery::mock(\Modules\Pos\Services\PosGeminiClient::class);
    $gemini->shouldReceive('generate')->once()->andReturnUsing(function ($body) use (&$prompt) {
        $prompt = $body['contents'][0]['parts'][0]['text'];

        return ['successful' => true, 'status' => 200, 'json' => ['candidates' => [['content' => ['parts' => [['text' => '{"text":"<h2>Where we deliver</h2><p>Island-wide.</p>"}']]]]]]];
    });
    $svc   = new \Modules\Ecommerce\Services\StoreCopyAiService($gemini);
    $store = makeStore(['shipping_flat_rate' => 250, 'currency' => 'LKR', 'contact_phone' => '0771234567']);

    expect($svc->write($store, ['kind' => 'page'])['status'])->toBe(422);
    expect($svc->write($store, ['kind' => 'page', 'title' => 'Shipping & delivery'])['text'])->toBe('<h2>Where we deliver</h2><p>Island-wide.</p>')
        ->and($prompt)->toContain('Page title: Shipping & delivery')->toContain('250.00 LKR per order')->toContain('Phone: 0771234567');
});
