<?php

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Business\Models\Business;
use Modules\Business\Models\BusinessPublicPage;
use Modules\Business\Services\BusinessPublicPageService;
use Modules\Product\Models\Product;
use Modules\Product\Models\ProductDiscount;
use Modules\Product\Models\SaleCampaign;

// Business Profile: the public single page (/{slug}) managed from the desktop
// account menu. Builds only the tables it touches (the full migration set has
// MySQL-only statements that SQLite can't run).
beforeEach(function () {
    $files = [
        'database/migrations/0001_01_01_000000_create_users_table.php',
        'Modules/Business/database/migrations/2026_04_30_103500_create_businesses_table.php',
        'Modules/Business/database/migrations/2026_05_02_120000_create_branches_table.php',
        'Modules/Business/database/migrations/2026_05_03_120000_add_logo_path_to_businesses_table.php',
        'Modules/Business/database/migrations/2026_05_04_100000_add_brand_fields_to_businesses_table.php',
        'Modules/Settings/database/migrations/2026_04_30_181900_create_settings_table.php',
        'Modules/FileManager/database/migrations/2026_05_17_100000_create_file_manager_folders_table.php',
        'Modules/FileManager/database/migrations/2026_05_17_100100_create_file_manager_files_table.php',
        'Modules/Purchase/database/migrations/2026_05_21_100100_create_purchases_table.php',
        'Modules/Purchase/database/migrations/2026_05_21_100200_create_purchase_items_table.php',
        'Modules/Purchase/database/migrations/2026_05_23_100000_create_goods_receive_notes_table.php',
        'Modules/Purchase/database/migrations/2026_05_23_100100_create_goods_receive_note_items_table.php',
    ];
    foreach ($files as $file) {
        (require base_path($file))->up();
    }

    $productMigrations = glob(base_path('Modules/Product/database/migrations/*.php'));
    sort($productMigrations);
    foreach ($productMigrations as $file) {
        if (str_contains($file, 'stock_transfer_line_id')) {
            continue;
        }
        (require $file)->up();
    }

    (require base_path('Modules/Business/database/migrations/2026_12_03_100000_create_business_public_pages_table.php'))->up();
    (require base_path('Modules/Business/database/migrations/2026_12_03_110000_add_theme_colors_to_business_public_pages_table.php'))->up();
    (require base_path('Modules/Business/database/migrations/2026_12_03_120000_make_opening_hours_text_on_business_public_pages_table.php'))->up();
    (require base_path('Modules/Business/database/migrations/2026_12_04_100000_add_layout_to_business_public_pages_table.php'))->up();
});

function bppBusiness(string $name = 'Abc Solution'): Business
{
    $userId = DB::table('users')->insertGetId([
        'name' => 'Owner', 'email' => 'owner'.uniqid().'@example.test', 'password' => 'x',
    ]);
    $id = DB::table('businesses')->insertGetId(['user_id' => $userId, 'name' => $name, 'category' => 'retail']);

    return Business::findOrFail($id);
}

function bppProduct(Business $business, array $attrs = []): Product
{
    return Product::forceCreate(array_merge([
        'business_id' => $business->id, 'name' => 'Polo T-Shirt', 'sku' => uniqid(),
        'unit_price' => 1000, 'stock_quantity' => 5, 'is_active' => true,
    ], $attrs));
}

it('creates an unpublished page with every section on first open', function () {
    $page = app(BusinessPublicPageService::class)->forBusiness(bppBusiness());

    expect($page->slug)->toBe('abc-solution')
        ->and($page->title)->toBe('Abc Solution')
        ->and($page->is_published)->toBeFalse()
        ->and(collect($page->orderedSections())->pluck('key')->all())->toBe(array_keys(BusinessPublicPage::SECTIONS));

    // A second business with the same name gets its own address
    expect(app(BusinessPublicPageService::class)->forBusiness(bppBusiness())->slug)->toBe('abc-solution-2');
});

it('cleans products, sections and banners on save and stamps the first publish', function () {
    $svc   = app(BusinessPublicPageService::class);
    $biz   = bppBusiness();
    $other = bppBusiness('Other');
    $mine  = bppProduct($biz);
    $theirs = bppProduct($other);
    $page  = $svc->forBusiness($biz);

    $page = $svc->update($page, [
        'product_ids'  => [$theirs->id, $mine->id, $mine->id],
        'sections'     => [['key' => 'map', 'visible' => false], ['key' => 'bogus', 'visible' => true], ['key' => 'products', 'visible' => true]],
        'banners'      => [['image_url' => 'https://cdn.example.com/xmas.jpg', 'button_link' => 'https://example.com/sale'], ['title' => 'No picture']],
        'is_published' => true,
    ]);

    expect($page->product_ids)->toBe([$mine->id])
        ->and(array_slice($page->sections, 0, 2))->toBe([['key' => 'map', 'visible' => false], ['key' => 'products', 'visible' => true]])
        ->and(count($page->sections))->toBe(count(BusinessPublicPage::SECTIONS))
        ->and($page->banners[0]['id'])->toMatch('/^[A-Za-z0-9]{10}$/')
        ->and($page->banners)->toHaveCount(1)
        ->and($page->banners[0]['image_url'])->toBe('https://cdn.example.com/xmas.jpg')
        ->and($page->banners[0])->not->toHaveKey('title')
        ->and($page->published_at)->not->toBeNull();
});

it('shows every running discount by default and only the picked ones after a selection', function () {
    $svc  = app(BusinessPublicPageService::class);
    $biz  = bppBusiness();
    $prod = bppProduct($biz);
    $live = ProductDiscount::create(['business_id' => $biz->id, 'product_id' => $prod->id, 'name' => 'Half off', 'discount_type' => 'percentage', 'discount_value' => 50, 'is_active' => true]);
    ProductDiscount::create(['business_id' => $biz->id, 'product_id' => $prod->id, 'name' => 'Old', 'discount_type' => 'flat', 'discount_value' => 10, 'is_active' => true, 'ends_at' => Carbon::yesterday()]);
    $page = $svc->forBusiness($biz);

    $all = $svc->discounts($page);
    expect($all)->toHaveCount(1)
        ->and($all[0]['id'])->toBe($live->id)
        ->and($all[0]['sale_price'])->toBe(500.0)
        ->and($all[0]['label'])->toBe('50% OFF')
        ->and($all[0]['visible'])->toBeTrue();

    $page = $svc->update($page, ['discount_ids' => []]);
    expect($svc->discounts($page)[0]['visible'])->toBeFalse();

    // The picked product shows its discounted price
    $page = $svc->update($page, ['product_ids' => [$prod->id]]);
    expect($svc->selectedProducts($page)[0])->toMatchArray(['sale_price' => 500.0, 'discount_label' => '50% OFF']);
});

it('lists only campaigns running today', function () {
    $svc = app(BusinessPublicPageService::class);
    $biz = bppBusiness();
    SaleCampaign::create(['business_id' => $biz->id, 'name' => 'Christmas', 'mode' => 'storewide', 'discount_type' => 'percentage', 'discount_value' => 20, 'is_long_term' => true, 'is_active' => true]);
    SaleCampaign::create(['business_id' => $biz->id, 'name' => 'Ended', 'mode' => 'storewide', 'discount_type' => 'percentage', 'discount_value' => 20, 'starts_at' => Carbon::today()->subDays(10), 'ends_at' => Carbon::yesterday(), 'is_active' => true]);

    $rows = $svc->campaigns($svc->forBusiness($biz));
    expect($rows)->toHaveCount(1)
        ->and($rows[0]['name'])->toBe('Christmas')
        ->and($rows[0]['label'])->toBe('20% OFF');
});

it('builds an embeddable map from a pasted Google Maps link or the address', function () {
    $svc  = app(BusinessPublicPageService::class);
    $page = $svc->forBusiness(bppBusiness());

    $page->map_url = 'https://www.google.com/maps/place/Galle+Face/@6.9271,79.8445,17z/data=!3m1';
    expect($svc->mapEmbedUrl($page))->toBe('https://maps.google.com/maps?q=6.9271%2C79.8445&z=16&output=embed');

    $page->map_url = 'https://maps.app.goo.gl/AbCdEf';
    $page->address = '12 Main Street, Colombo';
    expect($svc->mapEmbedUrl($page))->toContain('q=12%20Main%20Street%2C%20Colombo')
        ->and($svc->mapOpenUrl($page))->toBe('https://maps.app.goo.gl/AbCdEf');
});

it('serves the published page publicly and hides it while unpublished', function () {
    $svc  = app(BusinessPublicPageService::class);
    $biz  = bppBusiness();
    $page = $svc->forBusiness($biz);

    $this->get('/'.$page->slug)->assertNotFound();

    $svc->update($page, [
        'is_published' => true,
        'tagline'      => 'Best deals in town',
        'phone'        => '+94 77 123 4567',
        'banners'      => [['image_url' => 'https://cdn.example.com/xmas.jpg', 'button_link' => 'https://example.com/sale']],
    ]);

    $this->get('/'.$page->slug)
        ->assertOk()
        ->assertSee('Abc Solution')
        ->assertSee('Best deals in town')
        ->assertSee('https://cdn.example.com/xmas.jpg', false)
        ->assertSee('href="https://example.com/sale"', false)
        ->assertSee('tel:+94771234567', false);

    expect($page->fresh()->view_count)->toBe(1);
});

it('lives at the site root without shadowing app routes', function () {
    $svc  = app(BusinessPublicPageService::class);
    $page = $svc->forBusiness(bppBusiness());

    expect($page->publicUrl())->toBe(url('/'.$page->slug))
        ->and($svc->isReservedSlug('login'))->toBeTrue()
        ->and($svc->isReservedSlug('business'))->toBeTrue()
        ->and($svc->isReservedSlug('abc-solution'))->toBeFalse()
        ->and($svc->uniqueSlug('Login'))->toBe('login-2');

    // App routes still win over the root-level page route
    $this->get('/login')->assertOk();
});

it('renders the page background and text colours on any template', function () {
    $svc  = app(BusinessPublicPageService::class);
    $page = $svc->forBusiness(bppBusiness());

    $svc->update($page, ['is_published' => true, 'template' => 'tech', 'background_color' => '#0f172a', 'text_color' => null]);

    $this->get('/'.$page->slug)
        ->assertOk()
        ->assertSee('tpl-tech', false)
        ->assertSee('--bg:#0f172a;--text:#f4f4f5;', false);

    expect(array_keys(BusinessPublicPage::TEMPLATES))->toContain('studio', 'minimal', 'tech', 'modern', 'elegant', 'bold', 'fresh', 'catalog');
});

it('shows pages saved with a retired template in its replacement design', function () {
    $svc  = app(BusinessPublicPageService::class);
    $page = $svc->forBusiness(bppBusiness());
    $page->forceFill(['template' => 'glass', 'is_published' => true])->save();

    expect($page->fresh()->templateKey())->toBe('studio');

    $this->get('/'.$page->slug)->assertOk()->assertSee('tpl-studio', false);
});

it('renders every template for the picker with unsaved colours and nothing saved', function () {
    $svc  = app(BusinessPublicPageService::class);
    $page = $svc->forBusiness(bppBusiness());
    $page->forceFill(['address' => '1 Main Street', 'primary_color' => '#2563eb'])->save();

    $pages = $svc->templatePreviews($page, ['primary_color' => '#16a34a', 'title' => 'Draft Name', 'background_color' => '']);

    expect(array_keys($pages))->toBe(array_keys(BusinessPublicPage::TEMPLATES));
    foreach ($pages as $key => $html) {
        expect($html)->toContain("tpl-{$key}")->toContain('--p:#16a34a')->toContain('Draft Name')
            ->not->toContain('<iframe')->not->toContain('<script');
    }
    expect($page->fresh()->primary_color)->toBe('#2563eb')
        ->and($page->fresh()->title)->not->toBe('Draft Name');
});

it('uses the template parts until the owner picks their own, and cleans the layout', function () {
    $svc  = app(BusinessPublicPageService::class);
    $page = $svc->forBusiness(bppBusiness());
    $page = $svc->update($page, ['template' => 'market']);

    // No layout saved: the template's own parts with default options
    expect($page->layout())->toMatchArray(BusinessPublicPage::TEMPLATES['market']['parts'] + ['card_cols' => '2', 'mobile_bar' => true]);

    $page = $svc->update($page, ['layout' => [
        'header' => 'minimal', 'hero' => 'bogus', 'card' => 'list',
        'hero_height' => 'large', 'card_cols' => '1', 'mobile_bar' => false, 'junk' => 'x',
    ]]);

    expect($page->layout)->toMatchArray([
        'header' => 'minimal', 'hero' => 'banner', 'card' => 'list', 'footer' => 'columns',
        'hero_height' => 'large', 'card_cols' => '1', 'mobile_bar' => false, 'header_sticky' => true,
    ])->and($page->layout)->not->toHaveKey('junk');
});

it('renders the chosen parts and options on the public page', function () {
    $svc  = app(BusinessPublicPageService::class);
    $biz  = bppBusiness();
    $prod = bppProduct($biz, ['name' => 'Gaming Mouse']);
    $page = $svc->forBusiness($biz);

    $svc->update($page, [
        'is_published' => true,
        'whatsapp'     => '+94 77 123 4567',
        'product_ids'  => [$prod->id],
        'layout'       => ['header' => 'store', 'hero' => 'boxed', 'card' => 'overlay', 'footer' => 'cta', 'card_cols' => '1'],
    ]);

    $this->get('/'.$page->slug)
        ->assertOk()
        ->assertSee('hdr-store', false)
        ->assertSee('hero-boxed', false)
        ->assertSee('cards-overlay', false)
        ->assertSee('mcols-1', false)
        ->assertSee('ftr-cta', false)
        ->assertSee('class="abar"', false)
        // WhatsApp order link names the product
        ->assertSee('https://wa.me/94771234567?text=Hi%20Abc%20Solution%2C%20I%20would%20like%20to%20order%3A%20Gaming%20Mouse', false);

    $svc->update($page, ['layout' => ['card_button' => false, 'mobile_bar' => false]]);

    $this->get('/'.$page->slug)->assertOk()
        ->assertDontSee('class="pc-btn"', false)
        ->assertDontSee('class="abar"', false);
});

it('previews every variant of a part, and the whole page, with unsaved choices', function () {
    $svc  = app(BusinessPublicPageService::class);
    $page = $svc->forBusiness(bppBusiness());

    foreach (['header', 'hero', 'card', 'footer'] as $part) {
        $pages = $svc->partPreviews($page, $part, ['template' => 'luxe', 'primary_color' => '#16a34a']);

        expect(array_keys($pages))->toBe(array_keys(BusinessPublicPage::PARTS[$part]['variants']));
        foreach ($pages as $html) {
            expect($html)->toContain('tpl-luxe')->toContain('--p:#16a34a')->not->toContain('<script')
                ->not->toContain('body.tpl-studio');
        }
    }

    // No products picked yet: the card previews fall back to samples
    expect($svc->partPreviews($page, 'card')['list'])->toContain('cards-list')->toContain('Sample product');

    $one = $svc->partPreviews($page, 'page', ['layout' => ['footer' => 'simple']]);
    expect(array_keys($one))->toBe(['page'])->and($one['page'])->toContain('ftr-simple');

    expect($page->fresh()->template)->not->toBe('luxe');
});

it('serves part previews to the desktop editor', function () {
    $svc  = app(BusinessPublicPageService::class);
    $biz  = bppBusiness();
    $page = $svc->forBusiness($biz);

    $request = \Illuminate\Http\Request::create('/api/v1/pos/business-profile/part-previews', 'GET', [
        'part' => 'footer', 'template' => 'tech', 'layout' => json_encode(['footer_social' => false]),
    ]);

    // Skip the auth / permission plumbing: resolve straight to the business
    $mock = Mockery::mock(\Modules\Business\Http\Controllers\Api\BusinessPublicPageApiController::class, [$svc])
        ->makePartial()->shouldAllowMockingProtectedMethods();
    $mock->shouldReceive('businessOrAbort')->andReturn($biz);
    $mock->shouldReceive('abortUnlessPerm')->andReturnNull();

    $data = $mock->partPreviews($request)->getData(true)['data']['pages'];
    expect(array_keys($data))->toBe(array_keys(BusinessPublicPage::PARTS['footer']['variants']))
        ->and($data['columns'])->toContain('tpl-tech');
});

it('keeps safe formatting in rich text fields and strips the rest', function () {
    $svc  = app(BusinessPublicPageService::class);
    $page = $svc->forBusiness(bppBusiness());

    $svc->update($page, [
        'is_published'  => true,
        'about'         => '<h3>Our story</h3><p>We fix <strong>laptops</strong> &amp; <em>phones</em>'
            .'<script>alert(1)</script><a href="javascript:alert(1)">bad</a> <a href="https://example.com">site</a></p>'
            .'<ul><li onclick="x()">Repairs</li></ul><img src="x" onerror="alert(1)">',
        'opening_hours' => '<p><b>Mon - Sat:</b> 9 am - 8 pm</p>',
    ]);

    $about = $page->fresh()->about;
    expect($about)->toContain('<h3>Our story</h3>', '<strong>laptops</strong>', '<em>phones</em>', '<li>Repairs</li>', 'href="https://example.com"')
        ->not->toContain('<script', 'javascript:', 'onclick', '<img', 'onerror');

    $this->get('/'.$page->slug)
        ->assertOk()
        ->assertSee('<strong>laptops</strong>', false)
        ->assertSee('<b>Mon - Sat:</b>', false)
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertSee('<meta name="description" content="Our story We fix laptops &amp; phones', false);
});

it('turns plain text written before the editor into paragraphs', function () {
    $svc = app(BusinessPublicPageService::class);

    expect($svc->richHtml("Line one
Line <two>

Second para"))
        ->toBe('<p>Line one<br />Line &lt;two&gt;</p><p>Second para</p>')
        ->and($svc->richHtml('<p>  </p><p><br></p>'))->toBeNull()
        ->and($svc->plainText('<p>A&amp;B</p><ul><li>x</li></ul>'))->toBe('A&B x');
});
