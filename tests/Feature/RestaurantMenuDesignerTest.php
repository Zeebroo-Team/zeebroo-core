<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Restaurant\Models\Menu;
use Modules\Restaurant\Services\MenuDesignService;
use Modules\Restaurant\Support\MenuDesignCatalog;

// Menu Designer: saving a look, the web address, and what customers see on the public page.
beforeEach(function () {
    Schema::create('businesses', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('user_id');
        $t->string('name');
        $t->string('logo_path')->nullable();
        $t->timestamps();
    });
    foreach (['hr_employees', 'business_members'] as $name) {
        Schema::create($name, function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('business_id');
            $t->string('status')->nullable();
            $t->timestamps();
        });
    }
    Schema::create('settings', function (Blueprint $t) {
        $t->id();
        $t->string('scope_type');
        $t->unsignedBigInteger('scope_id');
        $t->string('key');
        $t->text('value')->nullable();
        $t->string('value_type')->default('string');
        $t->timestamps();
    });
    foreach ([
        '2026_06_18_400100_create_restaurant_menu_categories_table',
        '2026_06_18_400200_create_restaurant_menu_items_table',
        '2026_06_27_200000_create_restaurant_menu_item_categories_table',
        '2026_12_21_100000_create_restaurant_menus_tables',
        '2026_12_24_100000_create_restaurant_menu_designs_table',
        '2026_12_24_150000_add_sold_out_to_restaurant_menu_items',
    ] as $m) {
        (require base_path("Modules/Restaurant/database/migrations/{$m}.php"))->up();
    }
    Schema::table('restaurant_menu_items', function (Blueprint $t) {
        $t->unsignedBigInteger('file_manager_file_id')->nullable();
        $t->json('option_groups')->nullable();
    });

    DB::table('businesses')->insert([
        ['id' => 3, 'user_id' => 1, 'name' => 'Sea Cafe'],
        ['id' => 4, 'user_id' => 2, 'name' => 'Other'],
    ]);
    DB::table('restaurant_menu_categories')->insert([
        ['id' => 1, 'business_id' => 3, 'name' => 'Mains'],
        ['id' => 2, 'business_id' => 3, 'name' => 'Drinks'],
    ]);
    $item = fn (int $id, string $name, float $price, array $over = []) => $over + [
        'id' => $id, 'business_id' => 3, 'name' => $name, 'price' => $price, 'description' => null,
        'is_available' => true, 'dietary_tags' => null, 'option_groups' => null,
    ];
    DB::table('restaurant_menu_items')->insert([
        $item(1, 'Rice', 500, ['description' => 'With <b>curry</b>', 'dietary_tags' => '["vegan"]']),
        $item(2, 'Tea', 100.5),
        $item(3, 'Prawns', 900, ['is_available' => false]),
        $item(4, 'Pizza', 0, ['option_groups' => json_encode([['id' => 'g', 'name' => 'Size', 'min' => 1, 'max' => 1, 'options' => [
            ['id' => 'l', 'name' => 'Large', 'price' => 2000], ['id' => 's', 'name' => 'Small', 'price' => 1200],
        ]]])]),
        $item(9, 'Foreign', 50, ['business_id' => 4]),
    ]);
    DB::table('restaurant_menu_item_categories')->insert([
        ['menu_item_id' => 1, 'menu_category_id' => 1], ['menu_item_id' => 2, 'menu_category_id' => 2],
    ]);
    $menu = ['business_id' => 3, 'order_types' => '["dine_in"]', 'is_active' => true, 'days' => null, 'start_time' => null, 'end_time' => null];
    DB::table('restaurant_menus')->insert([
        ['id' => 10, 'name' => 'Breakfast', 'start_time' => '07:00', 'end_time' => '11:00', 'sort_order' => 1] + $menu,
        ['id' => 11, 'name' => 'Dinner', 'start_time' => '18:00', 'end_time' => '02:00', 'sort_order' => 2] + $menu,
        ['id' => 20, 'name' => 'Theirs', 'business_id' => 4, 'sort_order' => 1] + $menu,
    ]);
    DB::table('restaurant_menu_entries')->insert([
        ['menu_id' => 10, 'menu_item_id' => 2, 'price' => 90, 'sort_order' => 0],
        ['menu_id' => 11, 'menu_item_id' => 1, 'price' => null, 'sort_order' => 0],
        ['menu_id' => 11, 'menu_item_id' => 3, 'price' => null, 'sort_order' => 1],
        ['menu_id' => 11, 'menu_item_id' => 4, 'price' => null, 'sort_order' => 2],
    ]);

    $user = new User();
    $user->id = 1;
    $user->is_active = true;
    $this->actingAs($user, 'sanctum');
    $this->withHeader('X-Business-Id', '3');
    $this->url = '/api/v1/pos/restaurant/menu-designer';
});

/** Opens a page like a customer: not signed in. */
function mdsVisit(\Tests\TestCase $test, string $path): \Illuminate\Testing\TestResponse
{
    $user = auth('sanctum')->user();
    app('auth')->forgetGuards();
    $response = $test->get($path);
    $test->actingAs($user, 'sanctum');

    return $response;
}

afterEach(fn () => Carbon::setTestNow());

it('offers the main menu and every menu, with ready designs', function () {
    $this->getJson($this->url)->assertOk()
        ->assertJsonPath('data.targets.*.name', ['Main menu', 'Breakfast', 'Dinner'])
        ->assertJsonPath('data.targets.*.slug', ['sea-cafe', 'sea-cafe-breakfast', 'sea-cafe-dinner'])
        ->assertJsonPath('data.targets.0.is_public', false)
        ->assertJsonCount(8, 'data.options.templates')
        ->assertJsonPath('data.base_url', url('/menu') . '/');
    expect(DB::table('restaurant_menu_designs')->count())->toBe(0); // looking changes nothing
});

it('saves a design and cleans what does not belong in it', function () {
    $this->putJson($this->url, ['slug' => 'my-sea', 'is_public' => true, 'design' => [
        'template' => 'seafood', 'font' => 'nope', 'text_scale' => 999,
        'colors' => ['text' => 'red;}</style>', 'accent' => '#ABCDEF'],
        'background' => ['type' => 'image', 'image_url' => 'javascript:alert(1)', 'shade' => 200],
        'header' => ['welcome' => ' Hello '], 'qr' => ['text' => ''],
    ]])->assertOk()
        ->assertJsonPath('data.targets.0.slug', 'my-sea')
        ->assertJsonPath('data.targets.0.design.font', 'nunito')
        ->assertJsonPath('data.targets.0.design.text_scale', 140)
        ->assertJsonPath('data.targets.0.design.colors.text', '#0b3c49')
        ->assertJsonPath('data.targets.0.design.colors.accent', '#abcdef')
        ->assertJsonPath('data.targets.0.design.background.image_url', '')
        ->assertJsonPath('data.targets.0.design.background.shade', 90)
        ->assertJsonPath('data.targets.0.design.header.welcome', 'Hello')
        ->assertJsonPath('data.targets.0.design.qr.text', '');

    // Saving again changes the same row
    $this->putJson($this->url, ['is_public' => false])->assertOk()->assertJsonPath('data.targets.0.slug', 'my-sea');
    expect(DB::table('restaurant_menu_designs')->count())->toBe(1);
});

it('refuses a bad or taken web address, and menus of another business', function () {
    foreach (['ab', 'Has Space', 'a--b', '../x', ''] as $slug) {
        $this->putJson($this->url, ['slug' => $slug])->assertStatus(422);
    }
    $this->putJson($this->url, ['slug' => 'my-sea'])->assertOk();
    $this->putJson($this->url, ['menu_id' => 10, 'slug' => 'my-sea'])->assertStatus(422)
        ->assertJsonPath('errors.slug.0', 'That web address is already used. Try another one.');
    $this->putJson($this->url, ['menu_id' => 20, 'slug' => 'steal'])->assertNotFound();
    $this->postJson("{$this->url}/preview", ['menu_id' => 20])->assertNotFound();
});

it('gives a menu the look of the main menu until it has its own', function () {
    $this->putJson($this->url, ['design' => ['template' => 'fine']])->assertOk();
    $this->putJson($this->url, ['menu_id' => 11, 'slug' => 'dinner', 'is_public' => true, 'design' => null])->assertOk()
        ->assertJsonPath('data.targets.2.design', null);
    mdsVisit($this, '/menu/dinner')->assertOk()->assertSee('class="t-fine', false);

    $this->putJson($this->url, ['menu_id' => 11, 'design' => ['template' => 'street']])->assertOk();
    mdsVisit($this, '/menu/dinner')->assertSee('class="t-street', false);
});

it('shows a published menu without sign-in, and nothing before it is published', function () {
    $this->putJson($this->url, ['menu_id' => 11, 'slug' => 'dinner'])->assertOk();
    mdsVisit($this, '/menu/dinner')->assertNotFound();
    DB::table('restaurant_menu_designs')->update(['is_public' => true]);

    mdsVisit($this, '/menu/dinner')->assertOk()
        ->assertSee('Every day, 6:00 PM - 2:00 AM')
        ->assertSeeInOrder(['Mains', 'Rice', '500', 'More', 'Prawns', '900', 'Sold out', 'Pizza', 'From 1,200'])
        ->assertSee('With &lt;b&gt;curry&lt;/b&gt;', false) // typed text is never HTML
        ->assertSee('Vegan')->assertDontSee('Foreign');

    // A new price shows without saving the design again
    DB::table('restaurant_menu_items')->where('id', 1)->update(['price' => 550]);
    mdsVisit($this, '/menu/dinner')->assertSee('550');

    DB::table('restaurant_menus')->where('id', 11)->update(['is_active' => false]);
    mdsVisit($this, '/menu/dinner')->assertOk()->assertSee('not available right now')->assertDontSee('Prawns');
});

it('credits Zeebroo at the bottom of the public page, not on paper', function () {
    $this->putJson($this->url, ['is_public' => true, 'slug' => 'sea'])->assertOk();
    mdsVisit($this, '/menu/sea')->assertOk()->assertSee('All rights reserved.')->assertSee('href="https://zeebroo.com/"', false);

    $html = $this->postJson("{$this->url}/preview", ['view' => 'print', 'paper' => 'a4'])->assertOk()->getContent();
    expect($html)->not->toContain('All rights reserved.');
});

it('hides what the design hides', function () {
    $html = fn (array $items) => $this->postJson("{$this->url}/preview", ['menu_id' => 11, 'design' => ['items' => $items]])
        ->assertOk()->json('data.html');

    expect($html([]))->toContain('Sold out', 'Vegan', 'curry', '500')
        ->and($html(['sold_out' => false]))->not->toContain('Prawns')
        ->and($html(['prices' => false]))->not->toContain('it-p">')
        ->and($html(['tags' => false]))->not->toContain('<span>Vegan</span>')
        ->and($html(['descriptions' => false]))->not->toContain('curry');
});

it('shows the menus running now on the main link, on the restaurant clock', function () {
    $this->putJson($this->url, ['slug' => 'sea', 'is_public' => true, 'timezone' => 'Asia/Colombo'])->assertOk();

    Carbon::setTestNow('2026-12-21 02:00:00'); // UTC, 7:30 AM in Colombo
    mdsVisit($this, '/menu/sea')->assertOk()->assertSee('Tea')->assertSee('90')->assertDontSee('Rice');
    Carbon::setTestNow('2026-12-21 20:00:00'); // 1:30 AM, dinner is still on
    mdsVisit($this, '/menu/sea')->assertSee('Rice')->assertDontSee('>Tea<', false);
    Carbon::setTestNow('2026-12-21 08:00:00'); // 1:30 PM, between the two
    mdsVisit($this, '/menu/sea')->assertSee('We are not serving right now.')->assertSee('Breakfast: Every day, 7:00 AM - 11:00 AM');

    // The preview and the printed menu do not depend on the time
    $this->postJson("{$this->url}/preview", ['view' => 'print', 'paper' => 'a5'])->assertOk()
        ->assertJsonPath('data.html', fn ($h) => str_contains($h, 'Rice') && str_contains($h, 'Tea')
            && str_contains($h, '559px 794px') && ! str_contains($h, 'class="out"'));
    expect($this->postJson("{$this->url}/preview")->json('data.html'))->toContain('Rice', 'Tea');
});

it('lists every dish on the main link when there are no menus', function () {
    Menu::query()->delete();
    $this->putJson($this->url, ['slug' => 'sea', 'is_public' => true])->assertOk();
    mdsVisit($this, '/menu/sea')->assertSeeInOrder(['Mains', 'Rice'])->assertSee('Tea')->assertDontSee('Foreign');
});

it('draws every template on the page and on paper', function () {
    foreach (array_keys(MenuDesignCatalog::TEMPLATES) as $key) {
        foreach (['page', 'print'] as $view) {
            $this->postJson("{$this->url}/preview", ['design' => ['template' => $key], 'view' => $view])
                ->assertOk()->assertJsonPath('data.html', fn ($h) => str_contains($h, "class=\"t-{$key}") && ! str_contains($h, '—'));
        }
    }
});

it('runs menus by the same rule as the till', function () {
    $menu = fn (array $o) => new Menu($o + ['is_active' => true, 'days' => null, 'start_time' => '07:00', 'end_time' => '11:00']);
    $on   = fn (array $o, string $at) => MenuDesignService::isRunning($menu($o), Carbon::parse($at));
    $night = ['days' => [7], 'start_time' => '18:00', 'end_time' => '02:00']; // 2026-12-21 is a Monday

    expect($on([], '2026-12-21 07:00'))->toBeTrue()
        ->and($on([], '2026-12-21 11:00'))->toBeFalse()
        ->and($on(['is_active' => false], '2026-12-21 08:00'))->toBeFalse()
        ->and($on(['days' => [2]], '2026-12-21 08:00'))->toBeFalse()
        ->and($on($night, '2026-12-21 01:59'))->toBeTrue()
        ->and($on($night, '2026-12-21 02:00'))->toBeFalse()
        ->and($on($night, '2026-12-21 19:00'))->toBeFalse()
        ->and($on($night, '2026-12-20 18:00'))->toBeTrue()
        ->and(MenuDesignService::whenText($menu(['days' => [1, 2, 3, 5, 7]])))->toBe('Mon - Wed, Fri, Sun, 7:00 AM - 11:00 AM');
});

it('sends the uploaded logo itself for the QR code', function () {
    Storage::fake('public');
    Storage::disk('public')->put('logos/a.png', 'PNGDATA');
    DB::table('businesses')->where('id', 3)->update(['logo_path' => 'logos/a.png']);
    $this->getJson($this->url)->assertJsonPath('data.restaurant.logo_data', 'data:image/png;base64,' . base64_encode('PNGDATA'));

    // Logos picked in the file manager or uploaded in Business Settings use the media addresses
    Storage::disk('public')->put('business-files/3/root/b.png', 'FILE');
    Storage::disk('public')->put('business-logos/3/c.png', 'LOGO');
    Storage::disk('public')->put('business-files/4/root/d.png', 'OTHER');
    foreach ([
        'business-file/3/business-files/3/root/b.png' => 'data:image/png;base64,' . base64_encode('FILE'),
        'business-logos/3/c.png'                      => 'data:image/png;base64,' . base64_encode('LOGO'),
        'business-file/3/business-files/4/root/d.png' => null,
        'business-file/4/business-files/4/root/d.png' => null,
    ] as $path => $data) {
        DB::table('settings')->where('key', 'business.logo_url')->delete();
        DB::table('settings')->insert(['scope_type' => \Modules\Business\Models\Business::class, 'scope_id' => 3, 'key' => 'business.logo_url', 'value' => "http://localhost:8000/api/v1/pos/media/{$path}"]);
        \Illuminate\Support\Facades\Cache::flush();
        $this->getJson($this->url)->assertJsonPath('data.restaurant.logo_data', $data);
    }
    DB::table('settings')->where('key', 'business.logo_url')->delete();
    \Illuminate\Support\Facades\Cache::flush();

    DB::table('businesses')->where('id', 3)->update(['logo_path' => '../../.env']);
    $this->getJson($this->url)->assertJsonPath('data.restaurant.logo_data', null);
});

it('marks or hides a dish that ran out online, but never on paper', function () {
    DB::table('restaurant_menu_items')->where('id', 1)->update(['sold_out_at' => now()]);
    $html = fn (string $view, bool $show) => $this->postJson("{$this->url}/preview", ['menu_id' => 11, 'view' => $view, 'paper' => 'a4', 'design' => ['items' => ['sold_out' => $show]]])->assertOk()->json('data.html');

    expect(substr_count($html('page', true), 'class="it sold"'))->toBe(2)   // Rice, and Prawns which is switched off
        ->and($html('page', false))->not->toContain('Rice')
        ->and($html('print', true))->toContain('Rice')->not->toContain('class="it sold"')
        ->and($html('print', false))->toContain('Rice');

    DB::table('restaurant_menu_items')->where('id', 1)->update(['sold_out_until' => now()->subMinute()]);
    expect($html('page', false))->toContain('Rice');
});
