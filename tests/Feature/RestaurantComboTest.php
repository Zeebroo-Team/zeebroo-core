<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Business\Models\Business;
use Modules\Pos\Services\SaleStockConsumptionService;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Modules\Pos\Models\Sale;
use Modules\Restaurant\Models\MenuItem;
use Modules\Restaurant\Models\Order;
use Modules\Restaurant\Models\OrderItem;
use Modules\Restaurant\Services\BillSplitService;
use Modules\Restaurant\Services\IngredientStockService;
use Modules\Restaurant\Services\MenuComboService;
use Modules\Restaurant\Services\KitchenDisplayService;
use Modules\Restaurant\Services\OrderService;
use Modules\Restaurant\Services\RestaurantSettingsService;
use Modules\Restaurant\Services\StationStatusService;

// Combos / set meals: picked dishes as their own lines, priced on the combo line.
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
        '2026_12_24_140000_create_restaurant_item_removals_table',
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

function cmbOrders(?IngredientStockService $ingredients = null, array &$sales = []): OrderService
{
    $ingredients ??= tap(Mockery::mock(IngredientStockService::class), function ($m) {
        $m->shouldReceive('deductForOrder')->byDefault();
        $m->shouldReceive('restoreForItem')->byDefault();
        $m->shouldReceive('wasteForItem')->byDefault();
    });
    $settings = Mockery::mock(RestaurantSettingsService::class);
    $settings->shouldReceive('snapshotFor')->andReturn(['service_charge_percent' => 0, 'tax_lines' => []]);
    $orders = Mockery::mock(OrderService::class, [Mockery::mock(SaleStockConsumptionService::class), $ingredients, $settings, app(\Modules\Restaurant\Services\OutsourceStockService::class)])->makePartial();
    $orders->shouldReceive('recordSale')->andReturnUsing(function (...$args) use (&$sales) {
        // Keep [name, qty, unit price, line total]; the 5th value (cost) is not what these tests check.
        $sales[] = ['total' => $args[5], 'lines' => array_map(fn (array $l) => array_slice($l, 0, 4), $args[7])];
        $sale = new Sale();
        $sale->id = count($sales);

        return $sale;
    });
    // The sale is stubbed, so there are no sale lines to put costs on.
    $orders->shouldReceive('fillFoodCosts')->byDefault();

    return $orders;
}

/** Lunch Set (id 20): Main = Kottu or Cake, Drink = Lime juice (+50); Water set (21): only lime juice */
function cmbMenu(): void
{
    $svc = app(MenuComboService::class);
    $biz = Business::findOrFail(1);
    DB::table('restaurant_menu_items')->insert([
        ['id' => 20, 'business_id' => 1, 'menu_category_id' => 3, 'name' => 'Lunch Set', 'price' => 1200],
        ['id' => 21, 'business_id' => 1, 'menu_category_id' => 3, 'name' => 'Juice Set', 'price' => 300],
    ]);
    MenuItem::find(20)->update(['combo_groups' => $svc->sanitize($biz, MenuItem::find(20), [
        ['id' => 'main', 'name' => 'Main', 'choices' => [['menu_item_id' => 10], ['menu_item_id' => 12]]],
        ['id' => 'drink', 'name' => '', 'choices' => [['menu_item_id' => 11, 'price' => 50]]],
    ])]);
    MenuItem::find(21)->update(['combo_groups' => [['id' => 'd', 'name' => 'Drink', 'choices' => [['menu_item_id' => 11, 'price' => 0]]]]]);
}

function cmbPlace(OrderService $orders, array $picks = [['group_id' => 'main', 'menu_item_id' => 10]], int $qty = 1): Order
{
    return $orders->create(Business::findOrFail(1), [
        'order_type' => 'takeaway',
        'items'      => [['menu_item_id' => 20, 'name' => 'Lunch Set', 'quantity' => $qty, 'unit_price' => 1200, 'combo_picks' => $picks]],
    ]);
}

it('keeps only this business dishes in a combo, never the combo itself or another combo', function () {
    DB::table('restaurant_menu_items')->insert([
        ['id' => 30, 'business_id' => 2, 'menu_category_id' => null, 'name' => 'Not ours', 'price' => 1],
        ['id' => 31, 'business_id' => 1, 'menu_category_id' => null, 'name' => 'Other set', 'price' => 1],
    ]);
    MenuItem::find(31)->update(['combo_groups' => [['id' => 'x', 'name' => 'X', 'choices' => [['menu_item_id' => 10, 'price' => 0]]]]]);
    DB::table('restaurant_menu_items')->insert(['id' => 20, 'business_id' => 1, 'menu_category_id' => 3, 'name' => 'Lunch Set', 'price' => 1200]);

    $groups = app(MenuComboService::class)->sanitize(Business::findOrFail(1), MenuItem::find(20), [
        ['name' => 'Main', 'choices' => [['menu_item_id' => 10, 'price' => -5], ['menu_item_id' => 10], ['menu_item_id' => 30], ['menu_item_id' => 31], ['menu_item_id' => 20]]],
        ['name' => '', 'choices' => [['menu_item_id' => 11, 'price' => 50]]],
        ['name' => 'Empty', 'choices' => [['menu_item_id' => 30]]],
    ]);

    expect($groups)->toHaveCount(2)
        ->and($groups[0]['choices'])->toBe([['menu_item_id' => 10, 'price' => 0.0]])
        ->and($groups[1]['name'])->toBe('Lime juice')
        ->and($groups[1]['choices'])->toBe([['menu_item_id' => 11, 'price' => 50.0]]);
});

it('sells a combo at its price plus extras, with the picked dishes as their own lines', function () {
    cmbMenu();
    $order = cmbPlace(cmbOrders(), qty: 2);
    $lines = OrderItem::where('order_id', $order->id)->orderBy('id')->get();

    expect($lines->map(fn ($l) => [$l->name, $l->quantity, (float) $l->unit_price, $l->combo_parent_id])->all())->toBe([
        ['Lunch Set', 2, 1250.0, null],
        ['Kottu', 2, 0.0, $lines[0]->id],
        ['Lime juice', 2, 0.0, $lines[0]->id],
    ])->and($lines[0]->displayName())->toBe('Lunch Set (Kottu, Lime juice)')
        ->and((float) $order->fresh()->subtotal)->toEqual(2500.0);
});

it('asks for a pick in every group with a choice, and refuses a dish not in the group', function () {
    cmbMenu();
    $orders = cmbOrders();

    expect(fn () => cmbPlace($orders, []))->toThrow(ValidationException::class, 'Choose a Main for Lunch Set.')
        ->and(fn () => cmbPlace($orders, [['group_id' => 'main', 'menu_item_id' => 11]]))->toThrow(ValidationException::class, 'were changed on the menu');
});

it('sends each dish of a combo to its own station, and the combo shows the slowest', function () {
    cmbMenu();
    $orders   = cmbOrders();
    $stations = new StationStatusService($orders, app(KitchenDisplayService::class));
    $biz      = Business::findOrFail(1);
    $order    = cmbPlace($orders);
    $combo    = OrderItem::where('order_id', $order->id)->whereNull('combo_parent_id')->first();

    foreach (['preparing', 'ready'] as $step) {
        expect($stations->set($biz, $order, 'grill', $step))->toBeTrue(); // the kottu
    }
    expect($order->fresh()->status)->toBe('preparing')->and($combo->fresh()->status)->toBe('preparing');

    foreach (['preparing', 'ready'] as $step) {
        $stations->set($biz, $order, 'bar', $step); // the lime juice
    }
    expect($order->fresh()->status)->toBe('ready')->and($combo->fresh()->status)->toBe('ready');
});

it('puts a combo on the sale as one line and splits it as one', function () {
    cmbMenu();
    $sales  = [];
    $orders = cmbOrders(null, $sales);
    $order  = cmbPlace($orders);
    $orders->complete($order->fresh(), Business::findOrFail(1), User::findOrFail(1), 'cash');

    expect($sales[0]['lines'])->toBe([['Lunch Set (Kottu, Lime juice)', 1, 1250.0, 1250.0]]);

    $other = cmbPlace($orders);
    $kottu = OrderItem::where('order_id', $other->id)->where('name', 'Kottu')->first();
    expect(fn () => (new BillSplitService($orders))->payPart(Business::findOrFail(1), User::findOrFail(1), [$other->id], ['mode' => 'items', 'items' => [['order_item_id' => $kottu->id, 'quantity' => 1]]], 'cash'))
        ->toThrow(ValidationException::class, 'not on the bill');
});

it('takes a combo off as a whole, never one of its dishes', function () {
    cmbMenu();
    $orders = cmbOrders();
    $order  = cmbPlace($orders, qty: 2);
    $combo  = OrderItem::where('order_id', $order->id)->whereNull('combo_parent_id')->first();
    $kottu  = OrderItem::where('order_id', $order->id)->where('name', 'Kottu')->first();

    expect(fn () => $orders->removeItem($order, $kottu, ['quantity' => 1]))->toThrow(ValidationException::class, 'part of a combo');

    $orders->removeItem($order->fresh(), $combo, ['quantity' => 1]);
    expect(OrderItem::where('order_id', $order->id)->orderBy('id')->pluck('quantity', 'name')->all())
        ->toBe(['Lunch Set' => 1, 'Kottu' => 1, 'Lime juice' => 1]);

    $orders->removeItem($order->fresh(), $combo->fresh());
    expect(OrderItem::where('order_id', $order->id)->count())->toBe(0)
        ->and($order->fresh()->status)->toBe('cancelled');
});

it('lists a combo with its dishes for the till and the kitchen', function () {
    cmbMenu();
    $order = cmbPlace(cmbOrders());
    DB::table('business_members')->insert(['user_id' => 1, 'business_id' => 1, 'role' => 'owner', 'status' => 'active']);
    test()->actingAs(User::findOrFail(1), 'sanctum');

    $res = test()->withHeader('X-Business-Id', '1')->getJson('/api/v1/pos/restaurant/orders?status=open&stations=1')->assertOk();
    $item = $res->json('data.0.items');

    expect($item)->toHaveCount(1)
        ->and($item[0]['options_label'])->toBe('Kottu, Lime juice')
        ->and(array_map(fn ($p) => [$p['name'], $p['station_id']], $item[0]['combo_items']))->toBe([['Kottu', 'grill'], ['Lime juice', 'bar']]);
});

it('costs a combo what its picked dishes cost, and counts it once in the reports', function () {
    foreach (['2026_06_27_100000_create_restaurant_ingredients_table', '2026_06_27_100100_create_restaurant_recipe_ingredients_table', '2026_06_27_100200_create_restaurant_stock_transactions_table', '2026_12_29_120000_add_expiry_to_restaurant_ingredients', '2026_12_24_160000_add_waste_reasons_and_stock_counts'] as $m) {
        (require base_path("Modules/Restaurant/database/migrations/{$m}.php"))->up();
    }
    cmbMenu();
    DB::table('restaurant_ingredients')->insert([
        ['id' => 1, 'business_id' => 1, 'name' => 'Rice', 'unit' => 'kg', 'quantity' => 10, 'cost_per_unit' => 300],
        ['id' => 2, 'business_id' => 1, 'name' => 'Lime', 'unit' => 'pcs', 'quantity' => 10, 'cost_per_unit' => 20],
    ]);
    DB::table('restaurant_recipe_ingredients')->insert([
        ['menu_item_id' => 10, 'ingredient_id' => 1, 'quantity_required' => 0.5],
        ['menu_item_id' => 11, 'ingredient_id' => 2, 'quantity_required' => 2],
    ]);
    $settings = Mockery::mock(RestaurantSettingsService::class);
    $settings->shouldReceive('snapshotFor')->andReturn(['service_charge_percent' => 0, 'tax_lines' => []]);
    $orders = new OrderService(Mockery::mock(SaleStockConsumptionService::class), app(IngredientStockService::class), $settings, app(\Modules\Restaurant\Services\OutsourceStockService::class));
    $order  = cmbPlace($orders, qty: 2);

    $orders->transitionStatus($order, 'preparing');
    $orders->transitionStatus($order->fresh(), 'ready');
    $orders->transitionStatus($order->fresh(), 'served');

    expect(OrderItem::where('order_id', $order->id)->orderBy('id')->pluck('food_cost', 'name')->map(fn ($c) => (float) $c)->all())
        ->toBe(['Lunch Set' => 380.0, 'Kottu' => 300.0, 'Lime juice' => 80.0])
        ->and(DB::table('restaurant_ingredients')->pluck('quantity', 'name')->map(fn ($q) => (float) $q)->all())
        ->toBe(['Rice' => 9.0, 'Lime' => 6.0]);
});
