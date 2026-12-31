<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Business\Models\Business;
use Modules\Pos\Services\PosSettingsService;
use Modules\Restaurant\Services\RestaurantSettingsService;

// Restaurant billing settings: defaults, saving, and the snapshot a new order takes.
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

    DB::table('businesses')->insert(['id' => 3, 'user_id' => 1, 'name' => 'Cafe']);
    DB::table('restaurant_menu_categories')->insert([
        ['id' => 1, 'business_id' => 3, 'name' => 'Mains'],
        ['id' => 2, 'business_id' => 3, 'name' => 'Drinks'],
        ['id' => 9, 'business_id' => 4, 'name' => 'Someone else'],
    ]);
    Business::findOrFail(3)->setSetting(PosSettingsService::KEY_TAX_RULES, [
        ['id' => 'vat', 'name' => 'VAT', 'type' => 'percentage', 'value' => 18],
        ['id' => 'bag', 'name' => 'Bag', 'type' => 'flat', 'value' => 20],
    ]);
});

it('charges 10% service on dine-in only until the business sets its own rates', function () {
    $s = app(RestaurantSettingsService::class)->get(Business::findOrFail(3));

    expect($s['service_charge'])->toBe(['dine_in' => 10.0, 'takeaway' => 0.0, 'delivery' => 0.0, 'room_service' => 0.0])
        ->and($s['tax_rule_ids'])->toBe([])
        ->and(array_column($s['tax_rules'], 'id'))->toBe(['vat', 'bag']);
});

it('saves rates within 0-100 and keeps only tax rules that exist', function () {
    $svc = app(RestaurantSettingsService::class);
    $biz = Business::findOrFail(3);

    $s = $svc->save($biz, [
        'service_charge' => ['dine_in' => 12.5, 'takeaway' => 150, 'delivery' => -3],
        'tax_rule_ids'   => ['vat', 'deleted-rule'],
    ]);

    expect($s['service_charge'])->toBe(['dine_in' => 12.5, 'takeaway' => 100.0, 'delivery' => 0.0, 'room_service' => 0.0])
        ->and($s['tax_rule_ids'])->toBe(['vat']);

    expect($svc->snapshotFor($biz, 'dine_in'))->toBe([
        'service_charge_percent' => 12.5,
        'tax_lines'              => [['name' => 'VAT', 'type' => 'percentage', 'value' => 18.0, 'amount' => 0.0]],
    ]);
});

it('uses every POS tax rule while POS tax is on and Billing was never saved', function () {
    $svc = app(RestaurantSettingsService::class);
    $biz = Business::findOrFail(3);
    $biz->setSetting(PosSettingsService::KEY_TAX_ENABLED, true);

    expect($svc->get($biz)['tax_rule_ids'])->toBe(['vat', 'bag'])
        ->and($svc->get($biz)['tax_follows_pos'])->toBeTrue();

    // Once Billing is saved, its choice wins, even an empty one.
    $svc->save($biz, ['tax_rule_ids' => []]);
    expect($svc->get($biz)['tax_rule_ids'])->toBe([])
        ->and($svc->get($biz)['tax_follows_pos'])->toBeFalse();
});

it('has one Kitchen station until the business sets up its own', function () {
    expect(app(RestaurantSettingsService::class)->stations(Business::findOrFail(3)))
        ->toBe([['id' => 'kitchen', 'name' => 'Kitchen', 'category_ids' => []]]);
});

it('saves stations with each of the business categories on one station only', function () {
    $svc = app(RestaurantSettingsService::class);
    $biz = Business::findOrFail(3);

    $s = $svc->save($biz, ['stations' => [
        ['id' => 'kitchen', 'name' => ' Kitchen ', 'category_ids' => [1, 9]],
        ['id' => 'kitchen', 'name' => 'Bar', 'category_ids' => [2, 1]],
        ['id' => 'x', 'name' => '   ', 'category_ids' => []],
    ]])['stations'];

    expect($s)->toHaveCount(2)
        ->and($s[0])->toBe(['id' => 'kitchen', 'name' => 'Kitchen', 'category_ids' => [1]])
        ->and($s[1]['name'])->toBe('Bar')
        ->and($s[1]['id'])->not->toBe('kitchen')   // duplicate id replaced
        ->and($s[1]['category_ids'])->toBe([2]);   // Mains already on Kitchen

    // Removing them all falls back to the single Kitchen station.
    expect($svc->save($biz, ['stations' => []])['stations'][0]['id'])->toBe('kitchen');
});

it('asks about the customer copy until the business picks always or never', function () {
    $svc = app(RestaurantSettingsService::class);
    $biz = Business::findOrFail(3);

    expect($svc->get($biz)['customer_copy'])->toBe('ask');

    expect($svc->save($biz, ['customer_copy' => 'always'])['customer_copy'])->toBe('always')
        ->and($svc->customerCopy($biz))->toBe('always');

    // Anything unknown goes back to asking.
    expect($svc->save($biz, ['customer_copy' => 'sometimes'])['customer_copy'])->toBe('ask');
});

it('prints bills like the POS until the business picks preview or straight to the printer', function () {
    $svc = app(RestaurantSettingsService::class);
    $biz = Business::findOrFail(3);

    expect($svc->get($biz)['bill_print'])->toBe('pos');

    expect($svc->save($biz, ['bill_print' => 'print'])['bill_print'])->toBe('print')
        ->and($svc->billPrint($biz))->toBe('print')
        ->and($svc->save($biz, ['bill_print' => 'loud'])['bill_print'])->toBe('pos');
});

it('prints kitchen tickets straight away until the business picks a preview', function () {
    $svc = app(RestaurantSettingsService::class);
    $biz = Business::findOrFail(3);

    expect($svc->get($biz)['kitchen_print'])->toBe('print');

    expect($svc->save($biz, ['kitchen_print' => 'preview'])['kitchen_print'])->toBe('preview')
        ->and($svc->kitchenPrint($biz))->toBe('preview')
        ->and($svc->save($biz, ['kitchen_print' => 'loud'])['kitchen_print'])->toBe('print');
});
