<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Business\Models\Business;
use Modules\Pos\Services\SaleStockConsumptionService;
use Modules\Restaurant\Models\Order;
use Modules\Restaurant\Models\OrderItem;
use Modules\Restaurant\Services\IngredientStockService;
use Modules\Restaurant\Services\KitchenDisplayService;
use Modules\Restaurant\Services\OrderService;
use Modules\Restaurant\Services\RestaurantSettingsService;
use Modules\Restaurant\Services\StationStatusService;

// Kitchen stations: each one moves its own dishes, the order follows all of them.
beforeEach(function () {
    Schema::create('users', function (Blueprint $t) {
        $t->id();
        $t->string('name');
        $t->string('email')->unique();
        $t->string('password')->nullable();
        $t->timestamps();
    });
    Schema::create('businesses', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('user_id');
        $t->string('name');
        $t->timestamps();
    });
    Schema::create('products', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id')->nullable();
        $t->string('name')->nullable();
        $t->timestamps();
    });
    Schema::create('pos_sales', fn (Blueprint $t) => $t->id());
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
        $t->decimal('price', 12, 2)->default(0);
        $t->timestamps();
    });
    (require base_path('Modules/Settings/database/migrations/2026_04_30_181900_create_settings_table.php'))->up();

    Schema::disableForeignKeyConstraints();
    foreach ([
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
        '2026_12_24_110000_add_food_cost_to_restaurant_order_items',
        '2026_12_24_120000_add_payment_method_to_restaurant_orders',
        '2026_12_24_130000_add_bill_order_id_to_restaurant_orders',
        '2026_12_24_170000_add_waiter_name_and_no_show_bookings',
        '2026_12_24_180000_add_discount_details_to_restaurant_orders',
        '2026_12_24_190000_add_combos_to_restaurant_menu_and_order_items',
        '2026_12_29_100000_add_delivery_services_to_restaurant',
        '2026_12_29_110000_add_outsourced_items_to_restaurant',
    ] as $m) {
        (require base_path("Modules/Restaurant/database/migrations/{$m}.php"))->up();
    }

    DB::table('users')->insert(['id' => 1, 'name' => 'Owner', 'email' => 'owner@example.test']);
    DB::table('businesses')->insert(['id' => 1, 'user_id' => 1, 'name' => 'Cafe']);
    DB::table('restaurant_menu_categories')->insert([
        ['id' => 1, 'business_id' => 1, 'name' => 'Mains'],
        ['id' => 2, 'business_id' => 1, 'name' => 'Drinks'],
        ['id' => 3, 'business_id' => 1, 'name' => 'Cakes'],
    ]);
    DB::table('restaurant_menu_items')->insert([
        ['id' => 10, 'business_id' => 1, 'menu_category_id' => 1, 'name' => 'Kottu'],
        ['id' => 11, 'business_id' => 1, 'menu_category_id' => 2, 'name' => 'Lime juice'],
        ['id' => 12, 'business_id' => 1, 'menu_category_id' => 3, 'name' => 'Cake'],
    ]);
    // Cakes are on no station: they belong to the first one, the grill
    Business::findOrFail(1)->setSetting(RestaurantSettingsService::KEY_STATIONS, [
        ['id' => 'grill', 'name' => 'Grill', 'category_ids' => [1]],
        ['id' => 'bar',   'name' => 'Bar',   'category_ids' => [2]],
    ]);
});

function stsOrders(?IngredientStockService $ingredients = null): OrderService
{
    $ingredients ??= tap(Mockery::mock(IngredientStockService::class), function ($m) {
        $m->shouldReceive('deductForOrder')->byDefault();
    });
    $settings = Mockery::mock(RestaurantSettingsService::class);
    $settings->shouldReceive('snapshotFor')->andReturn(['service_charge_percent' => 0, 'tax_lines' => []]);

    return new OrderService(Mockery::mock(SaleStockConsumptionService::class), $ingredients, $settings, app(\Modules\Restaurant\Services\OutsourceStockService::class));
}

function stsStations(OrderService $orders): StationStatusService
{
    return new StationStatusService($orders, app(KitchenDisplayService::class));
}

/** Kottu (grill), lime juice (bar) and cake (no station, so the grill) */
function stsPlace(OrderService $orders): Order
{
    return $orders->create(Business::findOrFail(1), [
        'order_type' => 'takeaway',
        'items'      => [
            ['menu_item_id' => 10, 'name' => 'Kottu',      'quantity' => 1, 'unit_price' => 900],
            ['menu_item_id' => 11, 'name' => 'Lime juice', 'quantity' => 2, 'unit_price' => 300],
            ['menu_item_id' => 12, 'name' => 'Cake',       'quantity' => 1, 'unit_price' => 400],
        ],
    ]);
}

function stsItems(Order $order): array
{
    return OrderItem::where('order_id', $order->id)->orderBy('id')->pluck('status', 'name')->all();
}

it('lets each station move its own dishes, and the order is ready only when every station is', function () {
    $orders   = stsOrders();
    $stations = stsStations($orders);
    $biz      = Business::findOrFail(1);
    $order    = stsPlace($orders);

    expect($stations->set($biz, $order, 'grill', 'preparing'))->toBeTrue()
        ->and($order->fresh()->status)->toBe('preparing')
        ->and(stsItems($order))->toBe(['Kottu' => 'preparing', 'Lime juice' => 'pending', 'Cake' => 'preparing']);

    expect($stations->set($biz, $order, 'grill', 'ready'))->toBeTrue()
        ->and($order->fresh()->status)->toBe('preparing');

    $stations->set($biz, $order, 'bar', 'preparing');
    $stations->set($biz, $order, 'bar', 'ready');

    expect($order->fresh()->status)->toBe('ready')
        ->and(stsItems($order))->toBe(['Kottu' => 'ready', 'Lime juice' => 'ready', 'Cake' => 'ready']);
});

it('serves the order and takes the ingredients once, when the last station served its part', function () {
    $ingredients = Mockery::mock(IngredientStockService::class);
    $ingredients->shouldReceive('deductForOrder')->once();
    $orders   = stsOrders($ingredients);
    $stations = stsStations($orders);
    $biz      = Business::findOrFail(1);
    $order    = stsPlace($orders);

    foreach (['preparing', 'ready', 'served'] as $step) {
        $stations->set($biz, $order, 'grill', $step);
    }
    expect($order->fresh()->status)->toBe('preparing');

    foreach (['preparing', 'ready', 'served'] as $step) {
        $stations->set($biz, $order, 'bar', $step);
    }
    expect($order->fresh()->status)->toBe('served');
});

it('takes only the next step, so a button pressed on two screens counts once', function () {
    $orders   = stsOrders();
    $stations = stsStations($orders);
    $biz      = Business::findOrFail(1);
    $order    = stsPlace($orders);

    expect($stations->set($biz, $order, 'bar', 'ready'))->toBeFalse()         // skips preparing
        ->and($stations->set($biz, $order, 'bar', 'preparing'))->toBeTrue()
        ->and($stations->set($biz, $order, 'bar', 'preparing'))->toBeFalse()  // the other screen
        ->and($stations->set($biz, $order, 'pastry', 'preparing'))->toBeFalse() // nothing there
        ->and($stations->set($biz, $order, 'bar', 'pending'))->toBeFalse();
});

it('leaves out packaged products and removed dishes, and refuses closed orders', function () {
    $orders   = stsOrders();
    $stations = stsStations($orders);
    $biz      = Business::findOrFail(1);
    $order    = stsPlace($orders);
    // A bottle of water from stock is served at once; the cake was taken off
    OrderItem::create(['order_id' => $order->id, 'product_id' => 7, 'name' => 'Water', 'quantity' => 1, 'unit_price' => 100, 'status' => 'served']);
    OrderItem::where('order_id', $order->id)->where('name', 'Cake')->update(['status' => 'cancelled']);

    $orders->followItems($order);
    expect($order->fresh()->status)->toBe('pending');

    foreach (['grill', 'bar'] as $station) {
        $stations->set($biz, $order, $station, 'preparing');
        $stations->set($biz, $order, $station, 'ready');
    }
    expect($order->fresh()->status)->toBe('ready')
        ->and(stsItems($order)['Cake'])->toBe('cancelled');

    $order->update(['status' => 'cancelled']);
    expect($stations->set($biz, $order, 'grill', 'served'))->toBeFalse();
});

it('moves every dish along when the whole order is moved on', function () {
    $orders = stsOrders();
    $order  = stsPlace($orders);
    OrderItem::where('order_id', $order->id)->where('name', 'Cake')->update(['status' => 'cancelled']);

    $orders->transitionStatus($order, 'preparing');
    $orders->transitionStatus($order->fresh(), 'ready');

    expect(stsItems($order))->toBe(['Kottu' => 'ready', 'Lime juice' => 'ready', 'Cake' => 'cancelled']);
});
