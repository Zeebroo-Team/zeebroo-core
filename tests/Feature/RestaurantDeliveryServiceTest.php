<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Restaurant\Models\MenuItem;
use Modules\Restaurant\Models\Order;
use Modules\Restaurant\Services\DeliveryServiceCatalog;
use Modules\Restaurant\Services\OrderService;

// Delivery services (Own Delivery, Uber Eats, PickMe Food, added ones): the
// list, a dish's price through each of them, wholesale, and "paid by the app".
beforeEach(function () {
    Schema::create('businesses', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('user_id');
        $t->string('name');
        $t->timestamps();
    });
    foreach (['hr_employees', 'business_members'] as $name) {
        Schema::create($name, function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('business_id');
            $t->string('role')->nullable();
            $t->json('permissions')->nullable();
            $t->string('status')->nullable();
            $t->timestamps();
        });
    }
    Schema::create('file_manager_files', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->string('stored_path');
        $t->string('disk')->nullable();
        $t->timestamps();
    });
    Schema::create('pos_sales', fn (Blueprint $t) => $t->id());
    (require base_path('Modules/Settings/database/migrations/2026_04_30_181900_create_settings_table.php'))->up();

    Schema::disableForeignKeyConstraints();
    foreach ([
        '2026_06_18_400100_create_restaurant_menu_categories_table',
        '2026_06_18_400200_create_restaurant_menu_items_table',
        '2026_06_18_400300_create_restaurant_tables_table',
        '2026_06_18_400400_create_restaurant_orders_table',
        '2026_06_18_400500_create_restaurant_order_items_table',
        '2026_06_18_400600_create_restaurant_reservations_table',
        '2026_06_27_210000_add_product_id_to_restaurant_order_items',
        '2026_12_18_100000_scope_restaurant_order_numbers_and_store_stock_allocations',
        '2026_12_18_110000_add_delivery_details_to_restaurant_orders',
        '2026_12_18_120000_add_service_charge_and_tax_to_restaurant_orders',
        '2026_12_18_130000_add_options_to_restaurant_menu_and_order_items',
        '2026_12_18_140000_create_restaurant_order_payments_table',
        '2026_12_21_100000_create_restaurant_menus_tables',
        '2026_12_24_110000_add_food_cost_to_restaurant_order_items',
        '2026_12_24_120000_add_payment_method_to_restaurant_orders',
        '2026_12_24_130000_add_bill_order_id_to_restaurant_orders',
        '2026_12_24_150000_add_sold_out_to_restaurant_menu_items',
        '2026_12_24_170000_add_waiter_name_and_no_show_bookings',
        '2026_12_24_180000_add_discount_details_to_restaurant_orders',
        '2026_12_24_190000_add_combos_to_restaurant_menu_and_order_items',
        '2026_12_29_100000_add_delivery_services_to_restaurant',
        '2026_12_29_110000_add_outsourced_items_to_restaurant',
    ] as $m) {
        (require base_path("Modules/Restaurant/database/migrations/{$m}.php"))->up();
    }
    if (! Schema::hasColumn('restaurant_menu_items', 'file_manager_file_id')) {
        Schema::table('restaurant_menu_items', fn (Blueprint $t) => $t->unsignedBigInteger('file_manager_file_id')->nullable());
    }
    if (! Schema::hasTable('restaurant_menu_item_categories')) {
        Schema::create('restaurant_menu_item_categories', function (Blueprint $t) {
            $t->unsignedBigInteger('menu_item_id');
            $t->unsignedBigInteger('menu_category_id');
            $t->integer('sort_order')->default(0);
        });
    }

    DB::table('businesses')->insert([
        ['id' => 3, 'user_id' => 1, 'name' => 'Cafe'],
        ['id' => 4, 'user_id' => 2, 'name' => 'Other'],
    ]);
    DB::table('restaurant_menu_items')->insert([
        'id' => 1, 'business_id' => 3, 'name' => 'Rice', 'price' => 500, 'wholesale_price' => 450,
        'service_prices' => json_encode(['uber_eats' => ['price' => 700, 'wholesale' => 650], 'pickme_food' => ['price' => 600]]),
        'option_groups'  => json_encode([['id' => 'g', 'name' => 'Size', 'min' => 0, 'max' => 1, 'options' => [['id' => 'big', 'name' => 'Large', 'price' => 100]]]]),
    ]);
    DB::table('restaurant_menu_items')->insert(['id' => 2, 'business_id' => 3, 'name' => 'Tea', 'price' => 100]);

    $user = new User();
    $user->id = 1;
    $this->actingAs($user, 'sanctum');
    $this->withHeader('X-Business-Id', '3');
});

const RDS_URL = '/api/v1/pos/restaurant/delivery-services';

/** Place an order for one Rice and return its JSON. */
function rdsOrder(array $over = [], array $line = []): array
{
    return test()->postJson('/api/v1/pos/restaurant/orders', $over + [
        'order_type' => 'delivery',
        'items'      => [$line + ['menu_item_id' => 1, 'name' => 'Rice', 'quantity' => 1, 'unit_price' => 500, 'option_ids' => []]],
    ])->assertCreated()->json('data');
}

it('starts with own delivery, Uber Eats and PickMe Food all on', function () {
    $rows = $this->getJson(RDS_URL)->assertOk()->json('data');

    expect(array_column($rows, 'name'))->toBe(['Own Delivery', 'Uber Eats', 'PickMe Food'])
        ->and(array_column($rows, 'is_active'))->toBe([true, true, true])
        ->and(array_column($rows, 'is_default'))->toBe([true, false, false]);
});

it('adds, renames, switches off and deletes services', function () {
    DB::table('file_manager_files')->insert(['id' => 8, 'business_id' => 3, 'stored_path' => 'a.png']);
    $rows = $this->putJson(RDS_URL, ['default_id' => 'pickme_food', 'services' => [
        ['id' => 'own', 'name' => 'Hacked', 'is_active' => false],
        ['id' => 'pickme_food', 'name' => 'PickMe Food', 'is_active' => true],
        ['id' => 'made-up', 'name' => 'Bolt', 'is_active' => true, 'file_manager_file_id' => 8],
    ]])->assertOk()->json('data');

    // A built-in keeps its name; one that was left out is still there; an unknown id is replaced
    expect(array_column($rows, 'name'))->toBe(['Own Delivery', 'PickMe Food', 'Bolt', 'Uber Eats'])
        ->and($rows[0]['is_active'])->toBeFalse()
        ->and($rows[1]['is_default'])->toBeTrue()
        ->and($rows[2]['id'])->not->toBe('made-up')
        ->and($rows[2]['image_url'])->not->toBeNull();

    $kept = array_values(array_filter($rows, fn ($r) => $r['name'] !== 'Bolt'));
    $rows = $this->putJson(RDS_URL, ['services' => $kept])->assertOk()->json('data');
    expect(array_column($rows, 'name'))->not->toContain('Bolt');
});

it('refuses a list that cannot work', function (array $services) {
    $this->putJson(RDS_URL, ['services' => $services])->assertStatus(422);
    expect(app(DeliveryServiceCatalog::class)->all(Business::find(3)))->toHaveCount(3);
})->with([
    'all off'        => [[['id' => 'own', 'name' => 'x', 'is_active' => false], ['id' => 'uber_eats', 'name' => 'x', 'is_active' => false], ['id' => 'pickme_food', 'name' => 'x', 'is_active' => false]]],
    'same name'      => [[['name' => 'uber eats', 'is_active' => true], ['id' => 'uber_eats', 'name' => 'x', 'is_active' => true]]],
    'no name'        => [[['name' => ' ', 'is_active' => true]]],
    'foreign image'  => [[['name' => 'Bolt', 'is_active' => true, 'file_manager_file_id' => 99]]],
]);

it('refuses a name a left-out built-in service has', function () {
    $this->putJson(RDS_URL, ['services' => [['name' => 'Uber Eats', 'is_active' => true]]])->assertStatus(422);
});

it('saves and clears the prices of a dish', function () {
    $body = ['name' => 'Rice', 'price' => 500, 'wholesale_price' => 400, 'service_prices' => [
        'uber_eats' => ['price' => 720, 'wholesale' => null], 'own' => ['price' => null], 'nobody' => ['price' => 5],
    ]];
    $this->putJson('/api/v1/pos/restaurant/menu-items/1', $body)->assertOk()
        ->assertJsonPath('data.wholesale_price', 400)
        ->assertJsonPath('data.service_prices', ['uber_eats' => ['price' => 720]]);

    // An older app that does not know these prices leaves them alone
    $this->putJson('/api/v1/pos/restaurant/menu-items/1', ['name' => 'Rice', 'price' => 510])->assertOk()
        ->assertJsonPath('data.wholesale_price', 400);

    $this->putJson('/api/v1/pos/restaurant/menu-items/1', ['name' => 'Rice', 'price' => 510, 'wholesale_price' => null, 'service_prices' => []])->assertOk();
    expect(MenuItem::find(1)->only(['wholesale_price', 'service_prices']))->toBe(['wholesale_price' => null, 'service_prices' => null]);

    $this->putJson('/api/v1/pos/restaurant/menu-items/1', ['name' => 'Rice', 'price' => 510, 'service_prices' => ['own' => ['price' => 0]]])->assertStatus(422);
});

it('prices an order by its delivery service and price type', function (array $order, float $price) {
    expect((float) rdsOrder($order)['items'][0]['unit_price'])->toBe($price);
})->with([
    'own delivery'          => [['delivery_service' => 'own'], 500.0],
    'uber'                  => [['delivery_service' => 'uber_eats'], 700.0],
    'uber wholesale'        => [['delivery_service' => 'uber_eats', 'price_type' => 'wholesale'], 650.0],
    'pickme wholesale'      => [['delivery_service' => 'pickme_food', 'price_type' => 'wholesale'], 600.0],
    'own wholesale'         => [['delivery_service' => 'own', 'price_type' => 'wholesale'], 450.0],
    'takeaway wholesale'    => [['order_type' => 'takeaway', 'price_type' => 'wholesale'], 450.0],
    'takeaway, no service'  => [['order_type' => 'takeaway', 'delivery_service' => 'uber_eats'], 500.0],
    'older till'            => [[], 500.0],
]);

it('adds options on top of the service price, also for dishes added later', function () {
    $o = rdsOrder(['delivery_service' => 'uber_eats', 'delivery_ref' => ' A-12 '], ['option_ids' => ['big']]);
    expect((float) $o['items'][0]['unit_price'])->toBe(800.0)
        ->and($o['delivery_ref'])->toBe('A-12')
        ->and($o['type_label'])->toBe('Delivery - Uber Eats');

    $this->postJson("/api/v1/pos/restaurant/orders/{$o['id']}/items", ['items' => [
        ['menu_item_id' => 1, 'name' => 'Rice', 'quantity' => 1, 'unit_price' => 500],
        ['menu_item_id' => 2, 'name' => 'Tea', 'quantity' => 1, 'unit_price' => 100],
    ]])->assertOk();
    expect((float) Order::find($o['id'])->subtotal)->toBe(1600.0);
});

it('beats the price of a running menu, but only where the dish has its own', function () {
    DB::table('restaurant_menus')->insert(['id' => 9, 'business_id' => 3, 'name' => 'Delivery', 'order_types' => json_encode(['delivery']), 'is_active' => true]);
    Modules\Restaurant\Models\Menu::find(9)->items()->sync([1 => ['price' => 550, 'sort_order' => 0]]);

    expect((float) rdsOrder(['delivery_service' => 'uber_eats'], ['menu_id' => 9])['items'][0]['unit_price'])->toBe(700.0)
        ->and((float) rdsOrder(['delivery_service' => 'own'], ['menu_id' => 9])['items'][0]['unit_price'])->toBe(550.0);
});

it('keeps an order that waited offline while its service was deleted', function () {
    $o = rdsOrder(['delivery_service' => 'gone', 'delivery_service_name' => 'Bolt'], ['unit_price' => 640]);

    expect($o['delivery_service_name'])->toBe('Bolt')->and((float) $o['items'][0]['unit_price'])->toBe(640.0);
});

it('lets only an app order be paid by the app', function () {
    $svc = app(OrderService::class);
    $uber = Order::find(rdsOrder(['delivery_service' => 'uber_eats'])['id']);
    $own  = Order::find(rdsOrder(['delivery_service' => 'own'])['id']);

    $svc->assertMethodFits($uber, 'app');
    $svc->assertMethodFits($own, 'cash');
    expect(fn () => $svc->assertMethodFits($own, 'app'))->toThrow(ValidationException::class);
    $this->postJson("/api/v1/pos/restaurant/orders/{$own->id}/complete", ['payment_method' => 'app'])->assertStatus(422);
});

it('gives the till the services and the prices', function () {
    DB::table('restaurant_menu_categories')->insert(['id' => 1, 'business_id' => 3, 'name' => 'Mains']);
    DB::table('restaurant_menu_items')->update(['menu_category_id' => 1, 'is_available' => true]);
    DB::table('restaurant_menu_item_categories')->insert([['menu_item_id' => 1, 'menu_category_id' => 1]]);

    $d = $this->getJson('/api/v1/pos/restaurant/orders/bootstrap')->assertOk()->json('data');
    $rice = collect($d['categories'][0]['items'])->firstWhere('id', 1);
    expect($d['delivery_services'])->toHaveCount(3)
        ->and($rice['wholesale_price'])->toEqual(450)
        ->and($rice['service_prices']['uber_eats']['price'])->toEqual(700);
});
