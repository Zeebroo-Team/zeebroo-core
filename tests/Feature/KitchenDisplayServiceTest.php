<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Modules\Business\Models\Business;
use Modules\Restaurant\Services\KitchenDisplayService;
use Modules\Restaurant\Services\RestaurantSettingsService;

// Kitchen Display settings: defaults, cleaning on save, and which station makes an item.
beforeEach(function () {
    Schema::create('businesses', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('user_id');
        $t->string('name');
        $t->timestamps();
    });
    (require base_path('Modules/Settings/database/migrations/2026_04_30_181900_create_settings_table.php'))->up();
    Schema::create('restaurant_menu_categories', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->string('name');
        $t->timestamps();
    });
    Schema::create('restaurant_menu_items', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->unsignedBigInteger('menu_category_id')->nullable();
        $t->string('name');
        $t->timestamps();
    });
    DB::table('businesses')->insert(['id' => 3, 'user_id' => 1, 'name' => 'Cafe']);
    DB::table('restaurant_menu_categories')->insert([
        ['id' => 1, 'business_id' => 3, 'name' => 'Mains'],
        ['id' => 2, 'business_id' => 3, 'name' => 'Drinks'],
    ]);
    DB::table('restaurant_menu_items')->insert([
        ['id' => 10, 'business_id' => 3, 'menu_category_id' => 1, 'name' => 'Kottu'],
        ['id' => 11, 'business_id' => 3, 'menu_category_id' => 2, 'name' => 'Lime juice'],
        ['id' => 12, 'business_id' => 4, 'menu_category_id' => 2, 'name' => 'Someone else'],
    ]);
});

it('keeps the display as it was until the business saves its own settings', function () {
    $p = app(KitchenDisplayService::class)->payload(Business::findOrFail(3));

    expect($p['settings'])->toEqual(app(KitchenDisplayService::class)->defaults())
        ->and($p['settings']['timer'])->toBe(['enabled' => true, 'warn' => 8, 'urgent' => 15])
        ->and($p['stations'])->toBe([['id' => 'kitchen', 'name' => 'Kitchen']]);
});

it('cleans bad values and keeps red after yellow', function () {
    $svc = app(KitchenDisplayService::class);
    $biz = Business::findOrFail(3);

    $s = $svc->update($biz, [
        'theme'   => ['style' => 'neon', 'accent' => 'red', 'font_scale' => 900],
        'tickets' => ['size' => 'huge', 'sort' => 'oldest', 'show_customer' => false],
        'orders'  => ['types' => ['drive_thru'], 'show_ready' => false],
        'timer'   => ['warn' => 20, 'urgent' => 5],
        'refresh' => 1,
    ]);

    expect($s['theme'])->toBe(['style' => 'dark', 'accent' => '#f59e0b', 'font_scale' => 180])
        ->and($s['tickets']['size'])->toBe('medium')
        ->and($s['tickets']['sort'])->toBe('oldest')
        ->and($s['tickets']['show_customer'])->toBeFalse()
        ->and($s['orders'])->toBe(['types' => ['dine_in', 'takeaway', 'delivery', 'room_service'], 'show_ready' => false])
        ->and($s['timer'])->toBe(['enabled' => true, 'warn' => 20, 'urgent' => 21])
        ->and($s['refresh'])->toBe(5)
        ->and($svc->forBusiness($biz->fresh()))->toEqual($s);
});

it('replaces the order types and leaves sections that were not sent', function () {
    $svc = app(KitchenDisplayService::class);
    $biz = Business::findOrFail(3);
    $svc->update($biz, ['theme' => ['style' => 'light']]);

    $s = $svc->update($biz, ['orders' => ['types' => ['delivery']]]);

    expect($s['orders']['types'])->toBe(['delivery'])
        ->and($s['theme']['style'])->toBe('light');
});

it('keeps every theme template, and each one has its look and picker card', function () {
    $svc = app(KitchenDisplayService::class);
    $css = file_get_contents(base_path('electron_app/renderer/css/kitchen.css'));
    $js  = file_get_contents(base_path('electron_app/renderer/js/kitchen-display-manager.js'));

    foreach (KitchenDisplayService::STYLES as $style) {
        expect($svc->sanitize(['theme' => ['style' => $style]])['theme']['style'])->toBe($style)
            ->and($js)->toContain("['{$style}',");
        if ($style !== 'dark') { // the base look
            expect($css)->toContain(":root[data-style=\"{$style}\"] {\n  --bg:");
        }
    }
});

it('finds the station that makes an item', function () {
    $biz = Business::findOrFail(3);
    app(RestaurantSettingsService::class)->save($biz, ['stations' => [
        ['id' => 'kitchen', 'name' => 'Kitchen', 'category_ids' => []],
        ['id' => 'bar', 'name' => 'Bar', 'category_ids' => [2]],
    ]]);
    $svc = app(KitchenDisplayService::class);

    // Kottu is on no station's list: it falls to the first one.
    expect($svc->itemStations($biz, [10, 11, 12]))->toBe([11 => 'bar'])
        ->and($svc->firstStationId($biz))->toBe('kitchen');
});

it('has the routes the desktop app calls', function () {
    expect(Route::has('api.api.restaurant.kitchen-display.show'))->toBeTrue()
        ->and(Route::has('api.api.restaurant.kitchen-display.update'))->toBeTrue();
});
