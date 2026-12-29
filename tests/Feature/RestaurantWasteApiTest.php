<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Restaurant\Models\Order;
use Modules\Restaurant\Models\OrderItem;
use Modules\Restaurant\Services\IngredientStockService;
use Modules\Restaurant\Services\OrderService;

// Restaurant > Wastage: one entry per event, filters, and the details window.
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
    Schema::create('products', fn (Blueprint $t) => $t->id());
    Schema::create('pos_sales', function (Blueprint $t) {
        $t->id();
        $t->string('status')->default('completed');
        $t->string('payment_method')->default('cash');
        $t->timestamp('sold_at');
    });

    (require base_path('Modules/Settings/database/migrations/2026_04_30_181900_create_settings_table.php'))->up();

    Schema::disableForeignKeyConstraints();
    foreach ([
        '2026_06_18_400100_create_restaurant_menu_categories_table',
        '2026_06_18_400200_create_restaurant_menu_items_table',
        '2026_06_18_400300_create_restaurant_tables_table',
        '2026_06_18_400400_create_restaurant_orders_table',
        '2026_06_18_400500_create_restaurant_order_items_table',
        '2026_06_18_400600_create_restaurant_reservations_table',
        '2026_06_27_100000_create_restaurant_ingredients_table',
        '2026_06_27_100100_create_restaurant_recipe_ingredients_table',
        '2026_06_27_100200_create_restaurant_stock_transactions_table',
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
        '2026_12_24_160000_add_waste_reasons_and_stock_counts',
        '2026_12_24_170000_add_waiter_name_and_no_show_bookings',
        '2026_12_24_180000_add_discount_details_to_restaurant_orders',
        '2026_12_24_190000_add_combos_to_restaurant_menu_and_order_items',
        '2026_12_29_100000_add_delivery_services_to_restaurant',
        '2026_12_29_110000_add_outsourced_items_to_restaurant',
        '2026_12_29_120000_add_expiry_to_restaurant_ingredients',
    ] as $m) {
        (require base_path("Modules/Restaurant/database/migrations/{$m}.php"))->up();
    }

    DB::table('businesses')->insert([
        ['id' => 3, 'user_id' => 1, 'name' => 'Cafe'],
        ['id' => 4, 'user_id' => 2, 'name' => 'Other'],
    ]);
    DB::table('restaurant_menu_categories')->insert(['id' => 1, 'business_id' => 3, 'name' => 'Mains']);
    DB::table('restaurant_menu_items')->insert(['id' => 1, 'business_id' => 3, 'menu_category_id' => 1, 'name' => 'Kottu', 'price' => 1000, 'is_available' => true]);
    DB::table('restaurant_tables')->insert(['id' => 1, 'business_id' => 3, 'name' => 'T1', 'capacity' => 4, 'status' => 'occupied']);
    DB::table('restaurant_ingredients')->insert([
        ['id' => 1, 'business_id' => 3, 'name' => 'Rice', 'unit' => 'kg', 'quantity' => 50, 'cost_per_unit' => 100],
        ['id' => 2, 'business_id' => 3, 'name' => 'Egg', 'unit' => 'pcs', 'quantity' => 30, 'cost_per_unit' => 40],
    ]);
    // One Kottu: 2 kg rice + 1 egg = 240
    DB::table('restaurant_recipe_ingredients')->insert([
        ['menu_item_id' => 1, 'ingredient_id' => 1, 'quantity_required' => 2],
        ['menu_item_id' => 1, 'ingredient_id' => 2, 'quantity_required' => 1],
    ]);

    $user = new User();
    $user->id = 1;
    $user->name = 'Nimal';
    $this->actingAs($user, 'sanctum');
    $this->withHeader('X-Business-Id', '3');
});

function rwgOrder(int $qty = 1, array $order = []): Order
{
    static $n = 0;
    $n++;
    $id = DB::table('restaurant_orders')->insertGetId($order + [
        'business_id' => 3, 'order_number' => "ORD-{$n}", 'order_type' => 'dine_in', 'table_id' => 1, 'status' => 'ready',
        'subtotal' => 1000 * $qty, 'total' => 1000 * $qty, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('restaurant_order_items')->insert(['order_id' => $id, 'menu_item_id' => 1, 'name' => 'Kottu', 'quantity' => $qty, 'unit_price' => 1000]);

    return Order::findOrFail($id);
}

function rwgList(array $params = []): array
{
    $q = http_build_query($params + ['from' => now()->toDateString(), 'to' => now()->toDateString()]);

    return test()->getJson("/api/v1/pos/restaurant/waste?{$q}")->assertOk()->json();
}

function rwgByHand(float $qty, string $reason, int $ingredient = 1): void
{
    test()->postJson("/api/v1/pos/restaurant/ingredients/{$ingredient}/waste", ['quantity' => $qty, 'reason' => $reason, 'client_ref' => (string) Str::uuid()])->assertOk();
}

it('lists waste by hand and a cancelled order as one entry each', function () {
    rwgByHand(1.5, 'Expired');
    $order = rwgOrder(2);
    app(OrderService::class)->cancel($order, true); // 4 kg rice + 2 eggs

    $list = rwgList();
    expect($list['data'])->toHaveCount(2)
        ->and($list['data'][0])->toMatchArray(['source' => 'cancelled', 'title' => "Order {$order->order_number}", 'reason' => 'Order cancelled', 'count' => 2, 'value' => 480, 'table' => 'T1'])
        ->and($list['data'][1])->toMatchArray(['source' => 'manual', 'title' => 'Rice', 'reason' => 'Expired', 'quantity' => 1.5, 'unit' => 'kg', 'value' => 150, 'by' => 'Nimal'])
        ->and($list['tiles'])->toMatchArray(['value' => 630, 'entries' => 2])
        ->and($list['tiles']['top_reason'])->toEqual(['name' => 'Order cancelled', 'value' => 480])
        ->and($list['tiles']['top_ingredient'])->toEqual(['name' => 'Rice', 'value' => 550])
        ->and($list['reasons'])->toEqual(['Expired', 'Order cancelled']);
});

it('filters by source, reason, search and dates', function () {
    rwgByHand(1, 'Expired');
    rwgByHand(2, 'Spoiled', 2);
    $order = rwgOrder();
    app(IngredientStockService::class)->wasteForOrder($order);

    expect(rwgList(['source' => 'manual'])['data'])->toHaveCount(2)
        ->and(rwgList(['reason' => 'Spoiled'])['data'][0]['title'])->toBe('Egg')
        ->and(rwgList(['q' => 'egg'])['meta']['total'])->toBe(2) // the egg entry and the order that used eggs
        ->and(rwgList(['q' => $order->order_number])['data'][0]['source'])->toBe('cancelled')
        ->and(rwgList(['from' => now()->subDays(2)->toDateString(), 'to' => now()->subDay()->toDateString()])['data'])->toBe([])
        // The reason list stays whole while one is picked
        ->and(rwgList(['reason' => 'Spoiled'])['reasons'])->toHaveCount(3);
});

it('shows one entry in full, with the dish removed and who removed it', function () {
    $order = rwgOrder(3);
    $item  = OrderItem::where('order_id', $order->id)->firstOrFail();
    app(OrderService::class)->removeItem($order, $item, ['quantity' => 1, 'reason' => 'Customer changed mind', 'food_made' => true]);

    $entry = rwgList()['data'][0];
    expect($entry)->toMatchArray(['source' => 'removed', 'title' => '1 x Kottu', 'reason' => 'Customer changed mind', 'value' => 240]);

    $full = $this->getJson("/api/v1/pos/restaurant/waste/{$entry['id']}")->assertOk()->json('data');
    expect($full['lines'])->toHaveCount(2)
        ->and($full['lines'][0])->toMatchArray(['name' => 'Rice', 'quantity' => 2, 'unit_cost' => 100, 'value' => 200])
        ->and($full['order'])->toMatchArray(['number' => $order->order_number, 'type_label' => 'Dine in', 'table' => 'T1'])
        ->and($full['dishes'])->toEqual([['name' => 'Kottu', 'quantity' => 1, 'reason' => 'Customer changed mind']]);
});

it('keeps other businesses and other stock moves out, and needs the ingredients permission', function () {
    rwgByHand(1, 'Expired');
    $id = (int) DB::table('restaurant_stock_transactions')->value('id');
    app(IngredientStockService::class)->addStock(\Modules\Restaurant\Models\Ingredient::findOrFail(1), 5);
    $purchase = (int) DB::table('restaurant_stock_transactions')->where('type', 'purchase')->value('id');

    $this->getJson("/api/v1/pos/restaurant/waste/{$purchase}")->assertNotFound();
    $this->withHeader('X-Business-Id', '4');
    DB::table('businesses')->where('id', 4)->update(['user_id' => 1]);
    $this->getJson("/api/v1/pos/restaurant/waste/{$id}")->assertNotFound();
    expect(rwgList()['data'])->toBe([]);
});
