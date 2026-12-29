<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Business\Models\Business;
use Modules\Restaurant\Models\Ingredient;
use Modules\Restaurant\Models\Order;
use Modules\Restaurant\Models\OrderItem;
use Modules\Restaurant\Services\IngredientStockService;

// Restaurant > Reports: what counts as a sale, on which day, and what profit is made of.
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
    DB::table('restaurant_menu_items')->insert([
        ['id' => 1, 'business_id' => 3, 'menu_category_id' => 1, 'name' => 'Kottu', 'price' => 1000, 'is_available' => true],
        ['id' => 2, 'business_id' => 3, 'menu_category_id' => 1, 'name' => 'Soup', 'price' => 500, 'is_available' => true],
        ['id' => 3, 'business_id' => 3, 'menu_category_id' => 1, 'name' => 'Cake', 'price' => 300, 'is_available' => true],
    ]);
    // One Kottu: 2 x 100 of rice = 200
    DB::table('restaurant_ingredients')->insert(['id' => 1, 'business_id' => 3, 'name' => 'Rice', 'unit' => 'kg', 'quantity' => 50, 'low_stock_threshold' => 60, 'cost_per_unit' => 100]);
    DB::table('restaurant_recipe_ingredients')->insert(['menu_item_id' => 1, 'ingredient_id' => 1, 'quantity_required' => 2]);

    $user = new User();
    $user->id = 1;
    $this->actingAs($user, 'sanctum');
    $this->withHeader('X-Business-Id', '3');
});

/** A paid order. $lines: [menu item id, name, qty, unit price, saved food cost] */
function rrpOrder(string $soldAt, array $lines, array $order = [], array $sale = []): int
{
    static $n = 0;
    $n++;
    $subtotal = array_sum(array_map(fn ($l) => $l[2] * $l[3], $lines));
    $saleId   = DB::table('pos_sales')->insertGetId($sale + ['sold_at' => $soldAt]);
    $id       = DB::table('restaurant_orders')->insertGetId($order + [
        'business_id' => 3, 'sale_id' => $saleId, 'order_number' => "O{$n}", 'order_type' => 'dine_in', 'status' => 'paid',
        'subtotal' => $subtotal, 'total' => $subtotal, 'created_at' => $soldAt, 'updated_at' => $soldAt,
    ]);
    foreach ($lines as $l) {
        DB::table('restaurant_order_items')->insert([
            'order_id' => $id, 'menu_item_id' => $l[0], 'name' => $l[1], 'quantity' => $l[2], 'unit_price' => $l[3], 'food_cost' => $l[4] ?? null,
        ]);
    }

    return $id;
}

function rrpGet(string $report, array $params = []): array
{
    $q = http_build_query($params + ['from' => '2026-12-21', 'to' => '2026-12-21']);

    return test()->getJson("/api/v1/pos/restaurant/reports/{$report}?{$q}")->assertOk()->json('data');
}

function rrpTile(array $data, string $label): mixed
{
    return collect($data['tiles'])->firstWhere('label', $label)['value'];
}

it('counts only paid orders of this business, not cancelled, open or reverted ones', function () {
    rrpOrder('2026-12-21 08:00:00', [[1, 'Kottu', 1, 1000]], ['service_charge' => 100, 'tax_amount' => 50, 'total' => 1150]);
    rrpOrder('2026-12-21 08:00:00', [[1, 'Kottu', 1, 1000]], [], ['status' => 'void']);
    rrpOrder('2026-12-21 08:00:00', [[1, 'Kottu', 1, 1000]], ['status' => 'cancelled', 'sale_id' => null]);
    rrpOrder('2026-12-21 08:00:00', [[1, 'Kottu', 1, 1000]], ['status' => 'served', 'sale_id' => null]);
    rrpOrder('2026-12-21 08:00:00', [[1, 'Kottu', 1, 1000]], ['business_id' => 4]);

    $sales = rrpGet('sales');
    expect($sales['totals'])->toMatchArray(['orders' => 1, 'dishes' => 1000, 'service' => 100, 'tax' => 50, 'total' => 1150]);

    $overview = rrpGet('overview');
    expect(rrpTile($overview, 'Sales'))->toEqual(1150)
        ->and(rrpTile($overview, 'Open orders'))->toBe(1)
        ->and(rrpTile($overview, 'Low stock'))->toBe(1)
        ->and(rrpGet('sales', ['view' => 'cancelled'])['rows'])->toHaveCount(1);
});

it('puts a sale on the day and hour of the restaurant clock', function () {
    // 20:00 UTC on the 20th is 1:30 AM on the 21st in Colombo
    rrpOrder('2026-12-20 20:00:00', [[1, 'Kottu', 1, 1000]]);

    expect(rrpGet('sales', ['tz' => 'Asia/Colombo'])['totals']['orders'])->toBe(1)
        ->and(rrpGet('sales', ['tz' => 'UTC'])['totals']['orders'])->toBe(0)
        ->and(rrpGet('sales', ['tz' => 'Asia/Colombo', 'view' => 'hour'])['rows'][0]['name'])->toBe('1 AM');
});

it('uses the saved cost, estimates older lines, and keeps dishes with no recipe out of profit', function () {
    rrpOrder('2026-12-21 08:00:00', [[1, 'Kottu', 1, 1000, 150], [1, 'Kottu', 2, 1000], [2, 'Soup', 1, 500]]);

    $rows = collect(rrpGet('dishes')['rows'])->keyBy('name');
    // 150 saved + 2 x 200 estimated
    expect($rows['Kottu'])->toMatchArray(['quantity' => 3, 'sales' => 3000, 'cost' => 550, 'profit' => 2450, 'margin' => 81.7])
        ->and($rows['Soup']['profit'])->toBeNull();

    $overview = rrpGet('overview');
    expect(rrpTile($overview, 'Gross profit'))->toEqual(2450)
        ->and(rrpTile($overview, 'Food cost'))->toEqual(18.3)
        ->and($overview['description'])->toContain('85.7%')->toContain('estimated from today');
});

it('spreads a bill discount and costs packaged items from their stock batches', function () {
    $id = rrpOrder('2026-12-21 08:00:00', [[1, 'Kottu', 1, 1000, 200]], ['discount_amount' => 100, 'subtotal' => 1200, 'total' => 1100]);
    DB::table('restaurant_order_items')->insert([
        'order_id' => $id, 'product_id' => 7, 'name' => 'Cola', 'quantity' => 2, 'unit_price' => 100,
        'stock_allocations' => json_encode([['quantity' => 2, 'unit_cost' => 60]]),
    ]);

    $data = rrpGet('dishes');
    $rows = collect($data['rows'])->keyBy('name');
    expect($data['totals']['sales'])->toEqual(1100)
        ->and($rows['Cola'])->toMatchArray(['category' => 'Packaged items', 'cost' => 120]);
});

it('lists slow sellers with the ones nobody ordered first', function () {
    rrpOrder('2026-12-21 08:00:00', [[1, 'Kottu', 3, 1000], [2, 'Soup', 1, 500]]);

    expect(array_column(rrpGet('dishes', ['view' => 'slow'])['rows'], 'quantity', 'name'))->toBe(['Cake' => 0, 'Soup' => 1, 'Kottu' => 3]);
});

it('counts split bills part by part, also while the bill is still open', function () {
    rrpOrder('2026-12-21 08:00:00', [[1, 'Kottu', 1, 1000]]);
    $open = rrpOrder('2026-12-21 08:00:00', [[1, 'Kottu', 1, 1000]], ['status' => 'served', 'sale_id' => null]);
    $card = DB::table('pos_sales')->insertGetId(['sold_at' => '2026-12-21 09:00:00', 'payment_method' => 'card']);
    DB::table('restaurant_order_payments')->insert(['business_id' => 3, 'order_id' => $open, 'sale_id' => $card, 'amount' => 400, 'mode' => 'amount']);

    $data = rrpGet('payments');
    expect(array_column($data['rows'], 'amount', 'name'))->toEqual(['Cash' => 1000, 'Card or transfer' => 400])
        ->and(rrpGet('sales')['totals']['total'])->toEqual(1000);
});

it('shows card and transfer apart once the order says how it was paid', function () {
    rrpOrder('2026-12-21 08:00:00', [[1, 'Kottu', 1, 1000]], ['payment_method' => 'card'], ['payment_method' => 'card']);
    rrpOrder('2026-12-21 08:00:00', [[2, 'Soup', 1, 500]], ['payment_method' => 'transfer'], ['payment_method' => 'card']);
    rrpOrder('2026-12-21 08:00:00', [[3, 'Cake', 1, 300]], [], ['payment_method' => 'card']); // before it was recorded

    expect(array_column(rrpGet('payments')['rows'], 'amount', 'name'))
        ->toEqual(['Card' => 1000, 'Transfer' => 500, 'Card or transfer' => 300]);
});

/** [stock left, used, wasted] of the rice */
function rrpRice(): array
{
    $row = rrpGet('stock', ['from' => now()->subDay()->toDateString(), 'to' => now()->addDay()->toDateString()])['rows'][0];

    return [(float) $row['quantity'], (float) $row['used'], (float) $row['wasted']];
}

it('puts back only what was really taken when stock ran short', function () {
    $stock = app(IngredientStockService::class);
    $order = Order::findOrFail(rrpOrder('2026-12-21 08:00:00', [[1, 'Kottu', 30, 1000]])); // needs 60, has 50

    $stock->deductForOrder($order);
    expect(rrpRice())->toBe([0.0, 50.0, 0.0]);

    $stock->restoreForOrder($order);
    expect(rrpRice())->toBe([50.0, 0.0, 0.0]);
});

it('records made food as waste, served or not', function () {
    $stock  = app(IngredientStockService::class);
    $served = Order::findOrFail(rrpOrder('2026-12-21 08:00:00', [[1, 'Kottu', 3, 1000]]));
    $stock->deductForOrder($served);
    $stock->restoreForOrder($served, true);
    expect(rrpRice())->toBe([44.0, 0.0, 6.0]);

    $stock->wasteForOrder(Order::findOrFail(rrpOrder('2026-12-21 08:00:00', [[1, 'Kottu', 1, 1000], [1, 'Kottu', 1, 1000]])));
    expect(rrpRice())->toBe([40.0, 0.0, 10.0])
        ->and(DB::table('restaurant_stock_transactions')->where('type', 'waste')->count())->toBe(2);
});

it('flags dishes over the food cost limit, which can be changed', function () {
    $status = fn () => array_column(rrpGet('food-cost')['rows'], 'status', 'name');
    expect($status())->toMatchArray(['Kottu' => 'OK', 'Soup' => 'No recipe']);

    $this->putJson('/api/v1/pos/restaurant/reports/food-cost-target', ['target' => 0])->assertStatus(422);
    $this->putJson('/api/v1/pos/restaurant/reports/food-cost-target', ['target' => 15])->assertOk();
    expect($status()['Kottu'])->toBe('High cost');
});

it('nets stock put back by a cancelled order off what was used', function () {
    $tx = fn ($type, $qty, $ref = null) => DB::table('restaurant_stock_transactions')->insert([
        'ingredient_id' => 1, 'business_id' => 3, 'type' => $type, 'quantity_change' => $qty, 'quantity_after' => 0,
        'reference_type' => $ref, 'created_at' => '2026-12-21 08:00:00',
    ]);
    $tx('deduction', -6, Order::class);
    $tx('adjustment', 2, Order::class);
    $tx('adjustment', 9);
    $tx('waste', -1);
    $tx('purchase', 20);

    expect(rrpGet('stock')['rows'][0])->toMatchArray([
        'status' => 'Low', 'value' => 5000, 'used' => 4, 'used_value' => 400, 'bought' => 20, 'wasted' => 1,
    ]);
});

it('saves the food cost when stock is used, so a later price change leaves it alone', function () {
    $id = rrpOrder('2026-12-21 08:00:00', [[1, 'Kottu', 3, 1000], [2, 'Soup', 1, 500]]);
    app(IngredientStockService::class)->deductForOrder(Order::findOrFail($id));
    Ingredient::findOrFail(1)->update(['cost_per_unit' => 400]);

    expect((float) OrderItem::where('menu_item_id', 1)->value('food_cost'))->toBe(600.0)
        ->and(OrderItem::where('menu_item_id', 2)->value('food_cost'))->toBeNull()
        ->and(collect(rrpGet('dishes')['rows'])->firstWhere('name', 'Kottu')['cost'])->toEqual(600);
});

it('downloads every report as PDF and CSV', function () {
    rrpOrder('2026-12-21 08:00:00', [[1, 'Kottu', 1, 1000]]);
    foreach (['overview', 'sales', 'payments', 'dishes', 'food-cost', 'stock'] as $r) {
        $q = '?from=2026-12-21&to=2026-12-21';
        $this->get("/api/v1/pos/restaurant/reports/{$r}/csv{$q}")->assertOk();
        $pdf = $this->get("/api/v1/pos/restaurant/reports/{$r}/pdf{$q}")->assertOk();
        expect(substr($pdf->getContent(), 0, 4))->toBe('%PDF')
            ->and($pdf->headers->get('Content-Disposition'))->toContain("restaurant-{$r}");
    }
});

it('needs a valid period and the reports permission', function () {
    $this->getJson('/api/v1/pos/restaurant/reports/sales?from=2024-01-01&to=2026-12-21')->assertStatus(422);
    $this->getJson('/api/v1/pos/restaurant/reports/nope?from=2026-12-21&to=2026-12-21')->assertNotFound();

    $staff = new User();
    $staff->id = 8;
    $this->actingAs($staff, 'sanctum');
    $url = '/api/v1/pos/restaurant/reports/sales?from=2026-12-21&to=2026-12-21';
    DB::table('business_members')->insert(['user_id' => 8, 'business_id' => 3, 'role' => 'staff', 'permissions' => json_encode(['rst_orders']), 'status' => 'active']);
    $this->getJson($url)->assertForbidden();
    DB::table('business_members')->update(['permissions' => json_encode(['rst_reports'])]);
    $this->getJson($url)->assertOk();
});

it('puts back or wastes the ingredients of a dish removed from a served order, once', function () {
    $stock = app(IngredientStockService::class);
    $order = Order::findOrFail(rrpOrder('2026-12-21 08:00:00', [[1, 'Kottu', 3, 1000], [1, 'Kottu', 1, 1000]], ['status' => 'served', 'sale_id' => null]));
    $svc   = app(\Modules\Restaurant\Services\OrderService::class);
    $stock->deductForOrder($order); // 4 x 2
    $item = $order->items()->firstOrFail();
    expect(rrpRice())->toBe([42.0, 8.0, 0.0]);

    $svc->removeItem($order, $item, ['quantity' => 1, 'food_made' => false]);
    expect(rrpRice())->toBe([44.0, 6.0, 0.0])->and((float) $item->fresh()->food_cost)->toBe(400.0);

    $svc->removeItem($order, $item, ['quantity' => 1, 'food_made' => true]);
    expect(rrpRice())->toBe([44.0, 4.0, 2.0]);

    // Cancelling the rest gives back only what is left on the order.
    $svc->cancel($order, false);
    expect(rrpRice())->toBe([48.0, 0.0, 2.0]);
});

it('gives a removed dish its share when stock ran short', function () {
    $stock = app(IngredientStockService::class);
    $order = Order::findOrFail(rrpOrder('2026-12-21 08:00:00', [[1, 'Kottu', 50, 1000]], ['status' => 'served', 'sale_id' => null])); // needs 100, has 50
    $stock->deductForOrder($order);

    app(\Modules\Restaurant\Services\OrderService::class)->removeItem($order, $order->items()->firstOrFail(), ['quantity' => 10, 'food_made' => false]);

    expect(rrpRice())->toBe([10.0, 40.0, 0.0]);
});

it('lists removed dishes with the reason and who did it', function () {
    $id = rrpOrder('2026-12-21 08:00:00', [], ['status' => 'preparing', 'sale_id' => null]);
    DB::table('restaurant_item_removals')->insert(['business_id' => 3, 'order_id' => $id, 'name' => 'Kottu', 'quantity' => 2, 'unit_price' => 1000,
        'order_status' => 'preparing', 'food_made' => true, 'reason' => 'Took too long', 'removed_by_name' => 'Nimal', 'created_at' => '2026-12-21 08:30:00']);

    $data = rrpGet('sales', ['view' => 'removed']);

    expect($data['rows'])->toHaveCount(1)
        ->and($data['rows'][0])->toMatchArray(['name' => 'Kottu', 'quantity' => 2, 'value' => 2000, 'reason' => 'Took too long', 'made' => 'Yes', 'by' => 'Nimal'])
        ->and(rrpTile($data, 'Already made'))->toBe(2);
});

// ── Waste entered by hand, and stock counts ─────────────────────────────────
function rrpUrl(string $path): string
{
    return "/api/v1/pos/restaurant{$path}";
}

function rrpWaste(float $qty, string $reason = 'Expired', ?string $ref = null): \Illuminate\Testing\TestResponse
{
    return test()->postJson(rrpUrl('/ingredients/1/waste'), ['quantity' => $qty, 'reason' => $reason, 'client_ref' => $ref ?? (string) \Illuminate\Support\Str::uuid()]);
}

function rrpCount(float $counted, int $secondsAgo = 0, ?string $ref = null): \Illuminate\Testing\TestResponse
{
    return test()->postJson(rrpUrl('/stock-counts'), ['client_ref' => $ref ?? (string) \Illuminate\Support\Str::uuid(), 'notes' => 'Freezer', 'items' => [
        ['ingredient_id' => 1, 'counted' => $counted, 'seconds_ago' => $secondsAgo],
    ]]);
}

function rrpToday(string $view): array
{
    return rrpGet('stock', ['view' => $view, 'from' => now()->subDay()->toDateString(), 'to' => now()->addDay()->toDateString()]);
}

it('records waste once, with its reason and the price of the day', function () {
    $ref = (string) \Illuminate\Support\Str::uuid();
    rrpWaste(2.5, 'Expired', $ref)->assertOk()->assertJsonPath('data.quantity', 47.5);
    rrpWaste(2.5, 'Expired', $ref)->assertOk()->assertJsonPath('data.quantity', 47.5); // the same save sent again
    rrpWaste(1, 'Dropped or spilled')->assertOk();
    DB::table('restaurant_ingredients')->where('id', 1)->update(['cost_per_unit' => 999]);

    $report = rrpToday('waste');
    expect($report['rows'])->toHaveCount(2)
        ->and($report['rows'][1])->toMatchArray(['name' => 'Rice', 'quantity' => 2.5, 'unit' => 'kg', 'value' => 250, 'reason' => 'Expired'])
        ->and($report['totals']['value'])->toEqual(350)
        ->and($report['chart']['points'][0])->toEqual(['label' => 'Expired', 'value' => 250])
        ->and(rrpToday('all')['rows'][0]['wasted_value'])->toEqual(350);
});

it('refuses more waste than there is, no reason, and another business', function () {
    rrpWaste(50.5)->assertStatus(422)->assertJsonValidationErrors('quantity');
    rrpWaste(1, '')->assertStatus(422)->assertJsonValidationErrors('reason');
    DB::table('restaurant_ingredients')->where('id', 1)->update(['business_id' => 4]);
    rrpWaste(1)->assertNotFound();
    rrpCount(1)->assertStatus(422)->assertJsonValidationErrors('items.0.ingredient_id');
    expect(DB::table('restaurant_stock_transactions')->count())->toBe(0);
});

it('names cancelled food in the waste report', function () {
    app(IngredientStockService::class)->wasteForOrder(Order::findOrFail(rrpOrder('2026-12-21 08:00:00', [[1, 'Kottu', 1, 1000]])));
    expect(rrpToday('waste')['rows'][0]['reason'])->toBe('Cancelled or removed dish');
});

it('corrects stock to what was counted and reports the difference', function () {
    rrpCount(47)->assertCreated()->assertJsonPath('data', fn ($d) => $d['counted'] === 1 && $d['different'] === 1 && $d['missing_value'] == 300 && $d['extra_value'] == 0);
    expect((float) Ingredient::find(1)->quantity)->toBe(47.0);
    rrpCount(47)->assertCreated()->assertJsonPath('data.different', 0);

    $report = rrpToday('counts');
    expect($report['rows'])->toHaveCount(1)
        ->and($report['rows'][0])->toMatchArray(['name' => 'Rice', 'expected' => 50, 'counted' => 47, 'difference' => -3, 'value' => -300, 'notes' => 'Freezer'])
        ->and(rrpTile($report, 'Counts'))->toBe(2)
        ->and(rrpToday('all')['rows'][0]['used'])->toEqual(0); // missing is not used
    $this->getJson(rrpUrl('/ingredients/1/transactions'))->assertOk()->assertJsonPath('data.0.type_label', 'Stock count');
});

it('keeps what was sold and bought after a number was typed', function () {
    // Typed 10 minutes ago: 50 in the system, 48 really there. Since then 5 used and 20 bought.
    foreach ([['deduction', -5, 45, 300], ['purchase', 20, 65, 200], ['deduction', -7, 57, 900]] as [$type, $change, $after, $ago]) {
        DB::table('restaurant_stock_transactions')->insert(['ingredient_id' => 1, 'business_id' => 3, 'type' => $type, 'quantity_change' => $change, 'quantity_after' => $after, 'created_at' => now()->subSeconds($ago)]);
    }
    DB::table('restaurant_ingredients')->where('id', 1)->update(['quantity' => 65]);
    rrpCount(48, 600)->assertCreated();

    expect((float) Ingredient::find(1)->quantity)->toBe(63.0)
        ->and(rrpToday('counts')['rows'][0])->toMatchArray(['expected' => 50, 'counted' => 48, 'difference' => -2]);
});

it('does not take a missing amount off twice', function () {
    $ref = (string) \Illuminate\Support\Str::uuid();
    rrpCount(47, 60, $ref)->assertCreated();
    rrpCount(47, 90, $ref)->assertCreated();   // sent again: the answer got lost
    rrpCount(47, 120)->assertCreated();        // counted at the same time on another till
    expect((float) Ingredient::find(1)->quantity)->toBe(47.0)
        ->and(DB::table('restaurant_stock_counts')->count())->toBe(2)
        ->and(DB::table('restaurant_stock_transactions')->count())->toBe(1);
});

it('lists the discounts with the reason and who gave them', function () {
    rrpOrder('2026-12-21 08:00:00', [[1, 'Kottu', 2, 500]], ['discount_amount' => 100, 'discount_type' => 'percent', 'discount_value' => 10, 'discount_reason' => 'Birthday', 'discount_by_name' => 'Kamal', 'total' => 900]);
    rrpOrder('2026-12-21 09:00:00', [[1, 'Kottu', 1, 500]], ['discount_amount' => 50, 'discount_type' => 'amount', 'discount_value' => 50, 'discount_reason' => 'Complaint', 'total' => 450]);
    rrpOrder('2026-12-21 10:00:00', [[1, 'Kottu', 1, 500]]);

    $data = rrpGet('sales', ['view' => 'discounts']);
    expect(array_map(fn ($r) => [$r['kind'], $r['reason'], $r['by'], $r['discount']], $data['rows']))
        ->toEqual([['Amount', 'Complaint', '-', 50.0], ['10%', 'Birthday', 'Kamal', 100.0]])
        ->and($data['totals']['discount'])->toEqual(150.0)
        ->and(rrpTile($data, 'Of dish sales'))->toEqual(10.0)
        ->and(rrpTile(rrpGet('sales'), 'Discounts'))->toEqual(150.0);
});
