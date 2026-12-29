<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Pos\Services\SaleStockConsumptionService;
use Modules\Restaurant\Models\MenuItem;
use Modules\Restaurant\Models\Order;
use Modules\Restaurant\Models\OrderItem;
use Modules\Restaurant\Models\RestaurantTable;
use Modules\Pos\Models\Sale;
use Modules\Restaurant\Services\BillSplitService;
use Modules\Restaurant\Services\IngredientStockService;
use Modules\Restaurant\Services\MenuOptionService;
use Modules\Restaurant\Services\OrderService;
use Modules\Restaurant\Services\RestaurantSettingsService;
use Modules\Restaurant\Services\TableMoveService;
use Modules\Restaurant\Services\BillDiscountService;
use Modules\Restaurant\Services\TableStatusService;

// Restaurant orders: per-business order numbers, when a table is freed,
// stock going back on remove/cancel, and paying an order only once.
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
        $t->decimal('stock_quantity', 14, 3)->default(0);
        $t->boolean('has_variants')->default(false);
        $t->timestamps();
    });
    Schema::create('pos_sales', fn (Blueprint $t) => $t->id());
    Schema::create('restaurant_menu_items', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->string('name');
        $t->decimal('price', 12, 2)->default(0);
        $t->timestamps();
    });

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
    DB::table('businesses')->insert([
        ['id' => 1, 'user_id' => 1, 'name' => 'Cafe One'],
        ['id' => 2, 'user_id' => 1, 'name' => 'Cafe Two'],
    ]);
    DB::table('restaurant_tables')->insert(['id' => 5, 'business_id' => 1, 'name' => 'T5', 'status' => 'available']);
});

/** @param array{0?: float, 1?: list<array>} $charges service charge % and tax lines every new order gets */
function rstOrderService(?SaleStockConsumptionService $stock = null, ?IngredientStockService $ingredients = null, array $charges = []): OrderService
{
    $ingredients ??= tap(Mockery::mock(IngredientStockService::class), function ($m) {
        $m->shouldReceive('deductForOrder')->byDefault();
        $m->shouldReceive('restoreForOrder')->byDefault();
        $m->shouldReceive('wasteForOrder')->byDefault();
    });
    $settings = Mockery::mock(RestaurantSettingsService::class);
    $settings->shouldReceive('snapshotFor')->andReturn([
        'service_charge_percent' => $charges[0] ?? 0,
        'tax_lines'              => $charges[1] ?? [],
    ]);

    return new OrderService($stock ?? Mockery::mock(SaleStockConsumptionService::class), $ingredients, $settings, app(\Modules\Restaurant\Services\OutsourceStockService::class));
}

function rstPlace(OrderService $svc, int $businessId = 1, ?int $tableId = null, ?array $items = null): Order
{
    return $svc->create(Business::findOrFail($businessId), [
        'order_type' => $tableId ? 'dine_in' : 'takeaway',
        'table_id'   => $tableId,
        'items'      => $items ?? [['name' => 'Kottu', 'quantity' => 1, 'unit_price' => 900]],
    ]);
}

function rstTableStatus(): string
{
    return RestaurantTable::findOrFail(5)->status;
}

it('numbers orders per business, so two restaurants can both have order 001 today', function () {
    $svc = rstOrderService();

    $a = rstPlace($svc, 1);
    $b = rstPlace($svc, 2);
    $a2 = rstPlace($svc, 1);

    $prefix = 'ORD-' . date('ymd') . '-';
    expect($a->order_number)->toBe($prefix . '001')
        ->and($b->order_number)->toBe($prefix . '001')
        ->and($a2->order_number)->toBe($prefix . '002');
});

it('counts past 999 orders in a day', function () {
    $svc = rstOrderService();
    $prefix = 'ORD-' . date('ymd') . '-';
    foreach (['999', '1000'] as $n) {
        Order::create(['business_id' => 1, 'order_number' => $prefix . $n, 'order_type' => 'takeaway', 'status' => 'paid']);
    }

    expect(rstPlace($svc)->order_number)->toBe($prefix . '1001');
});

it('keeps the table occupied after serving until the bill is paid', function () {
    $svc = rstOrderService();
    $order = rstPlace($svc, 1, 5);
    expect(rstTableStatus())->toBe('occupied');

    foreach (['preparing', 'ready', 'served'] as $s) {
        expect($svc->transitionStatus($order, $s))->toBeTrue();
    }
    expect(rstTableStatus())->toBe('occupied');

    $svc->linkSale($order->fresh(), 1);
    expect(rstTableStatus())->toBe('available');
});

it('keeps the table occupied while another order on it is unpaid', function () {
    $svc = rstOrderService();
    $first = rstPlace($svc, 1, 5);
    rstPlace($svc, 1, 5);

    $svc->cancel($first);

    expect(rstTableStatus())->toBe('occupied');
});

it('puts packaged stock back batch by batch when a line is removed', function () {
    DB::table('products')->insert(['id' => 7, 'business_id' => 1, 'name' => 'Coke', 'stock_quantity' => 10]);
    $stock = Mockery::mock(SaleStockConsumptionService::class);
    $stock->shouldReceive('consumeFifo')->once()->andReturn([
        ['product_stock_layer_id' => 3, 'quantity' => 1.0],
        ['product_stock_layer_id' => 4, 'quantity' => 1.0],
    ]);
    $stock->shouldReceive('restoreSaleItem')->once()->withArgs(fn ($layer, $qty) => $layer === 3 && $qty === 1.0);
    $stock->shouldReceive('restoreSaleItem')->once()->withArgs(fn ($layer, $qty) => $layer === 4 && $qty === 1.0);
    $svc = rstOrderService($stock);

    $order = rstPlace($svc, 1, null, [
        ['name' => 'Coke', 'product_id' => 7, 'quantity' => 2, 'unit_price' => 200],
        ['name' => 'Kottu', 'quantity' => 1, 'unit_price' => 900],
    ]);
    $coke = $order->items()->where('product_id', 7)->firstOrFail();

    $svc->removeItem($order, $coke);

    expect($order->fresh()->total)->toEqual('900.00')
        ->and($order->fresh()->status)->toBe('pending');
});

it('serves an order of only Inventory products straight away, nothing waits for the kitchen', function () {
    DB::table('products')->insert(['id' => 7, 'business_id' => 1, 'name' => 'Coke', 'stock_quantity' => 10]);
    $stock = Mockery::mock(SaleStockConsumptionService::class);
    $stock->shouldReceive('consumeFifo')->once()->andReturn([['product_stock_layer_id' => 3, 'quantity' => 2.0]]);
    $svc = rstOrderService($stock);

    $order = rstPlace($svc, 1, null, [['name' => 'Coke', 'product_id' => 7, 'quantity' => 2, 'unit_price' => 200]]);

    expect($order->fresh()->status)->toBe('served')
        ->and($order->items()->first()->status)->toBe('served')
        ->and($order->fresh()->total)->toEqual('400.00');
});

it('keeps an order with food and a product waiting for the kitchen', function () {
    DB::table('products')->insert(['id' => 7, 'business_id' => 1, 'name' => 'Coke', 'stock_quantity' => 10]);
    $stock = Mockery::mock(SaleStockConsumptionService::class);
    $stock->shouldReceive('consumeFifo')->once()->andReturn([['product_stock_layer_id' => 3, 'quantity' => 1.0]]);
    $svc = rstOrderService($stock);

    $order = rstPlace($svc, 1, null, [
        ['name' => 'Chicken Kottu', 'quantity' => 1, 'unit_price' => 900],
        ['name' => 'Coke', 'product_id' => 7, 'quantity' => 1, 'unit_price' => 200],
    ]);

    expect($order->fresh()->status)->toBe('pending')
        ->and($order->items()->where('product_id', 7)->first()->status)->toBe('served')
        ->and($order->fresh()->total)->toEqual('1100.00');
});

it('cancels an order left with no lines instead of deleting it', function () {
    $svc = rstOrderService();
    $order = rstPlace($svc, 1, 5);

    $svc->removeItem($order, $order->items()->firstOrFail());

    expect(Order::find($order->id)?->status)->toBe('cancelled')
        ->and(rstTableStatus())->toBe('available');
});

it('asks what happens to the ingredients of a cancelled order', function (array $steps, ?bool $foodMade, ?bool $restoreAsWaste, bool $waste) {
    $ingredients = Mockery::mock(IngredientStockService::class);
    $ingredients->shouldReceive('deductForOrder');
    $ingredients->shouldReceive('restoreForOrder')->times($restoreAsWaste === null ? 0 : 1)
        ->withArgs(fn ($o, $asWaste) => $asWaste === $restoreAsWaste);
    $ingredients->shouldReceive('wasteForOrder')->times($waste ? 1 : 0);
    $svc = rstOrderService(null, $ingredients);

    $order = rstPlace($svc);
    foreach ($steps as $s) {
        $svc->transitionStatus($order->fresh(), $s);
    }

    expect($svc->transitionStatus($order->fresh(), 'cancelled', $foodMade))->toBeTrue()
        ->and($order->fresh()->status)->toBe('cancelled');
})->with([
    'not started'                  => [[], false, null, false],
    'started, made'                => [['preparing'], true, null, true],
    'started, not made'            => [['preparing'], false, null, false],
    'started, nobody asked'        => [['preparing'], null, null, false],
    'ready, nobody asked'          => [['preparing', 'ready'], null, null, true],
    'served, made'                 => [['preparing', 'ready', 'served'], true, true, false],
    'served, not made'             => [['preparing', 'ready', 'served'], false, false, false],
]);

it('counts a button pressed on two screens only once', function () {
    $ingredients = Mockery::mock(IngredientStockService::class);
    $ingredients->shouldReceive('deductForOrder')->once();
    $svc   = rstOrderService(null, $ingredients);
    $order = rstPlace($svc);
    $order->update(['status' => 'ready']);
    [$tillA, $tillB] = [$order->fresh(), $order->fresh()];

    expect($svc->transitionStatus($tillA, 'served'))->toBeTrue()
        ->and($svc->transitionStatus($tillB, 'served'))->toBeFalse();
});

it('will not take payment for a paid or cancelled order', function () {
    $svc = rstOrderService();
    $user = User::findOrFail(1);
    $biz = Business::findOrFail(1);

    $paid = rstPlace($svc);
    $paid->update(['status' => 'paid', 'sale_id' => 1]);
    $cancelled = rstPlace($svc);
    $svc->cancel($cancelled);

    expect(fn () => $svc->complete($paid, $biz, $user, 'cash'))->toThrow(ValidationException::class)
        ->and(fn () => $svc->complete($cancelled->fresh(), $biz, $user, 'cash'))->toThrow(ValidationException::class);
});

it('adds the delivery fee to a delivery order total and keeps the address', function () {
    $order = rstOrderService()->create(Business::findOrFail(1), [
        'order_type'       => 'delivery',
        'delivery_address' => " 12 Lake Rd\nKandy ",
        'delivery_fee'     => 250,
        'rider_name'       => 'Nimal',
        'items'            => [['name' => 'Kottu', 'quantity' => 2, 'unit_price' => 900]],
    ]);

    expect($order->fresh()->total)->toEqual('2050.00')
        ->and($order->fresh()->delivery_address)->toBe("12 Lake Rd\nKandy")
        ->and($order->fresh()->rider_name)->toBe('Nimal');
});

it('ignores delivery details sent with a takeaway order', function () {
    $order = rstOrderService()->create(Business::findOrFail(1), [
        'order_type'       => 'takeaway',
        'delivery_address' => 'Somewhere',
        'delivery_fee'     => 250,
        'items'            => [['name' => 'Kottu', 'quantity' => 1, 'unit_price' => 900]],
    ]);

    expect($order->fresh()->total)->toEqual('900.00')
        ->and($order->fresh()->delivery_address)->toBeNull();
});

it('updates the fee on an unpaid delivery and recalculates the total', function () {
    $svc = rstOrderService();
    $order = $svc->create(Business::findOrFail(1), [
        'order_type'       => 'delivery',
        'delivery_address' => '12 Lake Rd',
        'delivery_fee'     => 250,
        'items'            => [['name' => 'Kottu', 'quantity' => 1, 'unit_price' => 900]],
    ]);

    $svc->updateDelivery($order, ['delivery_fee' => 400, 'rider_name' => 'Kamal']);

    expect($order->fresh()->total)->toEqual('1300.00')
        ->and($order->fresh()->delivery_address)->toBe('12 Lake Rd')
        ->and($order->fresh()->rider_name)->toBe('Kamal');

    $order->update(['status' => 'paid']);
    expect(fn () => $svc->updateDelivery($order->fresh(), ['delivery_fee' => 0]))->toThrow(ValidationException::class);
});

it('adds service charge, then tax on subtotal plus service charge, then the untaxed delivery fee', function () {
    $svc = rstOrderService(null, null, [10, [
        ['name' => 'VAT', 'type' => 'percentage', 'value' => 18, 'amount' => 0],
        ['name' => 'Bag', 'type' => 'flat', 'value' => 20, 'amount' => 0],
    ]]);

    $order = $svc->create(Business::findOrFail(1), [
        'order_type'       => 'delivery',
        'delivery_address' => '12 Lake Rd',
        'delivery_fee'     => 250,
        'items'            => [['name' => 'Kottu', 'quantity' => 2, 'unit_price' => 500]],
    ])->fresh();

    // 1000 + 100 service + 198 VAT (18% of 1100) + 20 flat + 250 fee
    expect($order->service_charge)->toEqual('100.00')
        ->and($order->tax_amount)->toEqual('218.00')
        ->and($order->total)->toEqual('1568.00')
        ->and($svc->chargeLines($order))->toBe([
            ['Service charge (10%)', 100.0],
            ['VAT (18%)', 198.0],
            ['Bag', 20.0],
            ['Delivery fee', 250.0],
        ]);
});

it('keeps the rate the order was placed with and reprices when items are added', function () {
    $svc = rstOrderService(null, null, [10, []]);
    $order = rstPlace($svc); // 900

    $svc->addItem($order->fresh(), ['name' => 'Tea', 'quantity' => 1, 'unit_price' => 100]);

    expect($order->fresh()->service_charge)->toEqual('100.00')
        ->and($order->fresh()->total)->toEqual('1100.00');
});

it('can take the service charge off one bill and put it back', function () {
    $svc = rstOrderService(null, null, [10, [['name' => 'VAT', 'type' => 'percentage', 'value' => 10, 'amount' => 0]]]);
    $order = rstPlace($svc); // 900 + 90 + 99 = 1089

    $svc->setServiceChargeWaived($order, true);
    expect($order->fresh()->total)->toEqual('990.00'); // 900 + 90 VAT

    $svc->setServiceChargeWaived($order->fresh(), false);
    expect($order->fresh()->total)->toEqual('1089.00');
});

/** A pizza with "Size" (required, pick 1) and "Extras" (up to 2). */
function rstPizza(int $businessId = 1): MenuItem
{
    return MenuItem::forceCreate([
        'business_id'   => $businessId,
        'name'          => 'Pizza',
        'price'         => 1000,
        'option_groups' => [
            ['id' => 'size', 'name' => 'Size', 'min' => 1, 'max' => 1, 'options' => [
                ['id' => 'reg', 'name' => 'Regular', 'price' => 0],
                ['id' => 'lg', 'name' => 'Large', 'price' => 400],
            ]],
            ['id' => 'extra', 'name' => 'Extras', 'min' => 0, 'max' => 2, 'options' => [
                ['id' => 'cheese', 'name' => 'Extra cheese', 'price' => 150],
                ['id' => 'olive', 'name' => 'Olives', 'price' => 100],
                ['id' => 'egg', 'name' => 'Egg', 'price' => 80],
            ]],
        ],
    ]);
}

function rstPizzaLine(MenuItem $pizza, array $optionIds): array
{
    return ['menu_item_id' => $pizza->id, 'name' => 'Pizza', 'quantity' => 2, 'unit_price' => 1000, 'option_ids' => $optionIds];
}

it('prices a dish with its options and keeps what was picked', function () {
    $pizza = rstPizza();
    $order = rstPlace(rstOrderService(), 1, null, [rstPizzaLine($pizza, ['lg', 'cheese'])]);
    $item = $order->items()->firstOrFail();

    expect($item->unit_price)->toEqual('1550.00')
        ->and($order->fresh()->total)->toEqual('3100.00')
        ->and($item->options)->toEqual([
            ['group' => 'Size', 'name' => 'Large', 'price' => 400.0],
            ['group' => 'Extras', 'name' => 'Extra cheese', 'price' => 150.0],
        ])
        ->and($item->displayName())->toBe('Pizza (Large, Extra cheese)');
});

it('refuses a dish when a required choice is missing, too many are picked, or an option is unknown', function () {
    $pizza = rstPizza();
    $svc = rstOrderService();

    foreach ([['cheese'], ['reg', 'cheese', 'olive', 'egg'], ['reg', 'gone']] as $ids) {
        expect(fn () => rstPlace($svc, 1, null, [rstPizzaLine($pizza, $ids)]))->toThrow(ValidationException::class);
    }
    expect(Order::count())->toBe(0);
});

it('does not read another business menu when checking options', function () {
    $pizza = rstPizza(2);
    $order = rstPlace(rstOrderService(), 1, null, [rstPizzaLine($pizza, ['lg'])]);

    expect($order->items()->firstOrFail()->unit_price)->toEqual('1000.00')
        ->and($order->items()->firstOrFail()->options)->toBeNull();
});

it('skips the option check for a client that sends no option ids', function () {
    $pizza = rstPizza();
    $line = rstPizzaLine($pizza, []);
    unset($line['option_ids']);

    expect(rstPlace(rstOrderService(), 1, null, [$line])->total)->toEqual('2000.00');
});

it('cleans option groups from the menu editor', function () {
    $groups = (new MenuOptionService())->sanitize([
        ['name' => '  Size ', 'min' => 5, 'max' => 9, 'options' => [
            ['id' => 'a<b>', 'name' => 'Small', 'price' => '-50'],
            ['name' => '   ', 'price' => 10],
            ['name' => 'Large', 'price' => 299.999],
        ]],
        ['name' => 'Empty', 'options' => [['name' => '']]],
        ['name' => '', 'options' => [['name' => 'Orphan']]],
    ]);

    expect($groups)->toHaveCount(1)
        ->and($groups[0]['name'])->toBe('Size')
        ->and($groups[0]['max'])->toBe(2)          // only 2 choices left
        ->and($groups[0]['min'])->toBe(2)
        ->and($groups[0]['options'][0]['id'])->toBe('ab')
        ->and($groups[0]['options'][0]['price'])->toBe(-50.0)
        ->and($groups[0]['options'][1]['price'])->toBe(300.0)
        ->and($groups[0]['options'][1]['id'])->not->toBe('');
});

/**
 * Split bills, with the POS sale itself stubbed: each recorded sale lands in
 * $sales as [total, lines].
 *
 * @return array{0: OrderService, 1: BillSplitService}
 */
function rstSplitServices(array &$sales, array $charges = []): array
{
    $ingredients = tap(Mockery::mock(IngredientStockService::class), function ($m) {
        $m->shouldReceive('deductForOrder')->byDefault();
        $m->shouldReceive('restoreForOrder')->byDefault();
        $m->shouldReceive('wasteForOrder')->byDefault();
    });
    $settings = Mockery::mock(RestaurantSettingsService::class);
    $settings->shouldReceive('snapshotFor')->andReturn([
        'service_charge_percent' => $charges[0] ?? 0,
        'tax_lines'              => $charges[1] ?? [],
    ]);

    $orders = Mockery::mock(OrderService::class, [Mockery::mock(SaleStockConsumptionService::class), $ingredients, $settings, app(\Modules\Restaurant\Services\OutsourceStockService::class)])
        ->makePartial();
    $orders->shouldReceive('recordSale')->andReturnUsing(function (...$args) use (&$sales) {
        // Keep [name, qty, unit price, line total]; the 5th value (cost) has its own tests.
        $sales[] = ['total' => $args[5], 'lines' => array_map(fn (array $l) => array_slice($l, 0, 4), $args[7])];
        $sale = new Sale();
        $sale->id = count($sales);

        return $sale;
    });

    return [$orders, new BillSplitService($orders)];
}

function rstPay(BillSplitService $split, array $orderIds, array $part): array
{
    return $split->payPart(Business::findOrFail(1), User::findOrFail(1), $orderIds, $part, 'cash');
}

it('splits a bill evenly and frees the table only when the last share is paid', function () {
    $sales = [];
    [$orders, $split] = rstSplitServices($sales);
    $order = rstPlace($orders, 1, 5, [['name' => 'Kottu', 'quantity' => 1, 'unit_price' => 1000]]);

    $first = rstPay($split, [$order->id], ['mode' => 'amount', 'amount' => 333.33]);
    rstPay($split, [$order->id], ['mode' => 'amount', 'amount' => 333.33]);

    expect($first['balance'])->toEqual(666.67)
        ->and($order->fresh()->status)->toBe('pending')
        ->and(rstTableStatus())->toBe('occupied');

    expect(fn () => rstPay($split, [$order->id], ['mode' => 'amount', 'amount' => 400]))
        ->toThrow(ValidationException::class);

    $last = rstPay($split, [$order->id], ['mode' => 'amount', 'amount' => 333.34]);

    expect($last['closed_order_ids'])->toBe([$order->id])
        ->and($order->fresh()->status)->toBe('paid')
        ->and(rstTableStatus())->toBe('available')
        ->and(array_column($sales, 'total'))->toBe([333.33, 333.33, 333.34]);
});

it('splits by item across two orders with each its share of the service charge', function () {
    $sales = [];
    [$orders, $split] = rstSplitServices($sales, [10, []]);
    $a = rstPlace($orders, 1, 5, [['name' => 'Kottu', 'quantity' => 2, 'unit_price' => 500]]); // 1100
    $b = rstPlace($orders, 1, 5, [['name' => 'Tea', 'quantity' => 2, 'unit_price' => 100]]);   // 220
    $kottu = $a->items()->firstOrFail()->id;
    $tea   = $b->items()->firstOrFail()->id;

    $part = rstPay($split, [$a->id, $b->id], ['mode' => 'items', 'items' => [
        ['order_item_id' => $kottu, 'quantity' => 1],
        ['order_item_id' => $tea, 'quantity' => 1],
    ]]);

    expect($part['amount'])->toEqual(660.0)          // 550 + 110
        ->and($part['balance'])->toEqual(660.0)
        ->and($sales[0]['lines'])->toBe([
            ['Kottu', 1, 500.0, 500.0],
            ['Service charge, tax and fees (share)', 1, 50.0, 50.0],
            ['Tea', 1, 100.0, 100.0],
            ['Service charge, tax and fees (share)', 1, 10.0, 10.0],
        ]);

    // The same dish can't be paid twice.
    expect(fn () => rstPay($split, [$a->id, $b->id], ['mode' => 'items', 'items' => [['order_item_id' => $kottu, 'quantity' => 2]]]))
        ->toThrow(ValidationException::class);

    $rest = rstPay($split, [$a->id, $b->id], ['mode' => 'items', 'items' => [
        ['order_item_id' => $kottu, 'quantity' => 1],
        ['order_item_id' => $tea, 'quantity' => 1],
    ]]);

    expect($rest['closed_order_ids'])->toBe([$a->id, $b->id])
        ->and($rest['balance'])->toEqual(0.0)
        ->and(rstTableStatus())->toBe('available');
});

it('leaves no cent behind when item shares round', function () {
    $sales = [];
    [$orders, $split] = rstSplitServices($sales, [10, [['name' => 'VAT', 'type' => 'percentage', 'value' => 18, 'amount' => 0]]]);
    $order = rstPlace($orders, 1, null, [['name' => 'Bun', 'quantity' => 3, 'unit_price' => 33.33]]);
    $bun = $order->items()->firstOrFail()->id;

    foreach ([1, 1, 1] as $qty) {
        rstPay($split, [$order->id], ['mode' => 'items', 'items' => [['order_item_id' => $bun, 'quantity' => $qty]]]);
    }

    expect(round(array_sum(array_column($sales, 'total')), 2))->toEqual((float) $order->fresh()->total)
        ->and($order->fresh()->status)->toBe('paid');
});

it('locks the bill once a part is paid', function () {
    $sales = [];
    [$orders, $split] = rstSplitServices($sales, [10, []]);
    $order = rstPlace($orders, 1, 5, [
        ['name' => 'Kottu', 'quantity' => 1, 'unit_price' => 900],
        ['name' => 'Tea', 'quantity' => 1, 'unit_price' => 100],
    ]);

    rstPay($split, [$order->id], ['mode' => 'amount', 'amount' => 500]);
    $order = $order->fresh();

    expect(fn () => $orders->removeItem($order, $order->items()->firstOrFail()))->toThrow(ValidationException::class)
        ->and(fn () => $orders->cancel($order))->toThrow(ValidationException::class)
        ->and(fn () => $orders->setServiceChargeWaived($order, true))->toThrow(ValidationException::class)
        ->and(fn () => $orders->complete($order, Business::findOrFail(1), User::findOrFail(1), 'cash'))->toThrow(ValidationException::class)
        // Split evenly: the rest can't switch to items.
        ->and(fn () => rstPay($split, [$order->id], ['mode' => 'items', 'items' => [['order_item_id' => $order->items()->firstOrFail()->id, 'quantity' => 1]]]))
        ->toThrow(ValidationException::class);

    // Adding a dish after a part is paid is fine: it goes on the balance.
    $orders->addItem($order, ['name' => 'Cake', 'quantity' => 1, 'unit_price' => 200]);
    expect($order->fresh()->load('payments')->balance())->toEqual(820.0); // 1320 - 500
});

it('does not take part payments for another business orders', function () {
    $sales = [];
    [$orders, $split] = rstSplitServices($sales);
    $theirs = rstPlace($orders, 2);

    expect(fn () => rstPay($split, [$theirs->id], ['mode' => 'amount', 'amount' => 100]))
        ->toThrow(ValidationException::class);
});

it('kitchen clear moves finished orders to served and cancels unfinished ones', function () {
    $svc = rstOrderService();
    $done = rstPlace($svc, 1, 5);
    OrderItem::where('order_id', $done->id)->update(['status' => 'served']);
    $unfinished = rstPlace($svc);

    $svc->clearFromKitchen($done);
    $svc->clearFromKitchen($unfinished);

    expect($done->fresh()->status)->toBe('served')
        ->and(rstTableStatus())->toBe('occupied')
        ->and($unfinished->fresh()->status)->toBe('cancelled');
});

it('charges the menu price plus options when a line is sold from a menu', function () {
    (require base_path('Modules/Restaurant/database/migrations/2026_12_21_100000_create_restaurant_menus_tables.php'))->up();
    $item = MenuItem::create(['business_id' => 1, 'name' => 'Rice', 'price' => 500, 'option_groups' => [
        ['id' => 'g', 'name' => 'Size', 'min' => 0, 'max' => 1, 'options' => [['id' => 'l', 'name' => 'Large', 'price' => 50]]],
    ]]);
    $menu = \Modules\Restaurant\Models\Menu::create(['business_id' => 1, 'name' => 'Delivery', 'order_types' => ['delivery']]);
    $menu->items()->sync([$item->id => ['price' => 650, 'sort_order' => 0]]);

    $order = rstOrderService()->create(Business::find(1), ['order_type' => 'delivery', 'items' => [[
        'menu_item_id' => $item->id, 'menu_id' => $menu->id, 'name' => 'Rice', 'quantity' => 2, 'unit_price' => 1, 'option_ids' => ['l'],
    ]]]);

    expect((float) $order->items()->first()->unit_price)->toBe(700.0)
        ->and((float) $order->fresh()->total)->toBe(1400.0);
});

/** A takeaway (or other type) order added to the bill of another one. */
function rstFollowUp(OrderService $svc, int $billOrderId, string $type = 'takeaway', int $businessId = 1): Order
{
    return $svc->create(Business::findOrFail($businessId), [
        'order_type'    => $type,
        'bill_order_id' => $billOrderId,
        'items'         => [['name' => 'Tea', 'quantity' => 1, 'unit_price' => 100]],
    ]);
}

it('puts follow-up orders on the first order\'s bill, whichever order they were added to', function () {
    $svc    = rstOrderService();
    $first  = rstPlace($svc);
    $second = rstFollowUp($svc, $first->id);
    $third  = rstFollowUp($svc, $second->id);
    $other  = rstPlace($svc);

    expect($first->fresh()->bill_order_id)->toBeNull()
        ->and((int) $second->fresh()->bill_order_id)->toBe($first->id)
        ->and((int) $third->fresh()->bill_order_id)->toBe($first->id)
        ->and($other->fresh()->bill_order_id)->toBeNull()
        ->and(Order::onBill($first->id)->orderBy('id')->pluck('id')->all())->toBe([$first->id, $second->id, $third->id]);

    // The first order is cancelled, the bill goes on with the others.
    $svc->cancel($first);
    expect((int) rstFollowUp($svc, $third->id)->bill_order_id)->toBe($first->id);
});

it('gives a follow-up order its own bill when the first one is closed, of another type or not ours', function () {
    $svc       = rstOrderService();
    $cancelled = rstPlace($svc);
    $svc->cancel($cancelled);
    $open   = rstPlace($svc);
    $theirs = rstPlace($svc, 2);

    expect(rstFollowUp($svc, $cancelled->id)->bill_order_id)->toBeNull()
        ->and(rstFollowUp($svc, $open->id, 'delivery')->bill_order_id)->toBeNull()
        ->and(rstFollowUp($svc, $theirs->id)->bill_order_id)->toBeNull();
});

it('pays a takeaway bill of two orders together', function () {
    $sales = [];
    [$orders, $split] = rstSplitServices($sales);
    $first  = rstPlace($orders);
    $second = rstFollowUp($orders, $first->id);

    $half = rstPay($split, [$first->id, $second->id], ['mode' => 'amount', 'amount' => 500]);
    $rest = rstPay($split, [$first->id, $second->id], ['mode' => 'amount', 'amount' => 500]);

    expect($half['balance'])->toEqual(500.0)
        ->and($rest['balance'])->toEqual(0.0)
        ->and($first->fresh()->status)->toBe('paid')
        ->and($second->fresh()->status)->toBe('paid');
});

it('removes some of a dish and keeps who, when and why', function () {
    $ingredients = Mockery::mock(IngredientStockService::class);
    $ingredients->shouldReceive('wasteForItem')->once()->withArgs(fn ($o, $i, $qty) => $qty === 2);
    $svc   = rstOrderService(null, $ingredients, [10]);
    $order = rstPlace($svc, 1, null, [['name' => 'Kottu', 'quantity' => 3, 'unit_price' => 900]]);
    $svc->transitionStatus($order, 'preparing');
    $item = $order->items()->firstOrFail();

    $svc->removeItem($order, $item, ['quantity' => 2, 'reason' => 'Took too long', 'food_made' => true, 'by' => User::findOrFail(1), 'require_reason' => true]);

    expect($item->fresh()->quantity)->toBe(1)
        ->and($order->fresh()->total)->toEqual('990.00')
        ->and($order->fresh()->status)->toBe('preparing')
        ->and((array) DB::table('restaurant_item_removals')->first(['name', 'quantity', 'order_status', 'food_made', 'reason', 'removed_by_id', 'removed_by_name']))
        ->toEqual(['name' => 'Kottu', 'quantity' => 2, 'order_status' => 'preparing', 'food_made' => 1, 'reason' => 'Took too long', 'removed_by_id' => 1, 'removed_by_name' => 'Owner']);
});

it('asks for a reason only once the kitchen has started', function () {
    $svc   = rstOrderService();
    $order = rstPlace($svc, 1, null, [['name' => 'Kottu', 'quantity' => 3, 'unit_price' => 900]]);
    $item  = $order->items()->firstOrFail();
    $svc->removeItem($order, $item, ['quantity' => 1, 'require_reason' => true]);
    expect($item->fresh()->quantity)->toBe(2);

    $svc->transitionStatus($order, 'preparing');
    foreach ([['reason' => null, 'food_made' => true], ['reason' => 'x', 'food_made' => null]] as $answers) {
        expect(fn () => $svc->removeItem($order, $item, $answers + ['quantity' => 1, 'require_reason' => true]))->toThrow(ValidationException::class);
    }
    expect(fn () => $svc->removeItem($order, $item, ['quantity' => 3]))->toThrow(ValidationException::class, 'Only 2 x Kottu')
        ->and($item->fresh()->quantity)->toBe(2)
        ->and(DB::table('restaurant_item_removals')->count())->toBe(1);
});

it('will not remove a dish twice, or once any part of the bill is paid', function () {
    $sales = [];
    [$orders, $split] = rstSplitServices($sales);
    $first  = rstPlace($orders, 1, null, [['name' => 'Tea', 'quantity' => 1, 'unit_price' => 100], ['name' => 'Cake', 'quantity' => 1, 'unit_price' => 50]]);
    $second = rstFollowUp($orders, $first->id);
    $tea    = $first->items()->where('name', 'Tea')->firstOrFail();
    $orders->removeItem($first, $tea);
    expect(fn () => $orders->removeItem($first, $tea))->toThrow(ValidationException::class, 'already removed');

    rstPay($split, [$first->id, $second->id], ['mode' => 'amount', 'amount' => 50]); // closes the first order
    expect($first->fresh()->status)->toBe('paid')
        ->and(fn () => $orders->removeItem($second, $second->items()->firstOrFail()))->toThrow(ValidationException::class, 'already paid');
});

it('puts back only the removed part of packaged stock, batch by batch', function () {
    DB::table('products')->insert(['id' => 7, 'business_id' => 1, 'name' => 'Coke', 'stock_quantity' => 10]);
    $stock = Mockery::mock(SaleStockConsumptionService::class);
    $stock->shouldReceive('consumeFifo')->once()->andReturn([['product_stock_layer_id' => 3, 'quantity' => 1.0], ['product_stock_layer_id' => 4, 'quantity' => 2.0]]);
    $back = [];
    $stock->shouldReceive('restoreSaleItem')->andReturnUsing(function ($layer, $qty) use (&$back) { $back[] = [$layer, $qty]; });
    $svc   = rstOrderService($stock);
    $order = rstPlace($svc, 1, null, [['name' => 'Coke', 'product_id' => 7, 'quantity' => 3, 'unit_price' => 200]]);
    $coke  = $order->items()->firstOrFail();

    $svc->removeItem($order, $coke, ['quantity' => 2]);
    expect($back)->toBe([[3, 1.0], [4, 1.0]]);

    $svc->removeItem($order, $coke);
    expect($back)->toBe([[3, 1.0], [4, 1.0], [4, 1.0]])
        ->and($order->fresh()->status)->toBe('cancelled');
});

it('moves the delivery fee to the next order when the first one is cancelled', function () {
    $svc   = rstOrderService();
    $first = $svc->create(Business::findOrFail(1), ['order_type' => 'delivery', 'delivery_fee' => 250, 'items' => [['name' => 'Kottu', 'quantity' => 1, 'unit_price' => 900]]]);
    $next  = rstFollowUp($svc, $first->id, 'delivery');

    $svc->removeItem($first, $first->items()->firstOrFail());

    expect($first->fresh()->status)->toBe('cancelled')
        ->and($next->fresh()->total)->toEqual('350.00');
});

it('finishes the booking when the guests pay, but keeps their table when only an order is cancelled', function () {
    $svc    = rstOrderService();
    $guests = \Modules\Restaurant\Models\Reservation::create([
        'business_id' => 1, 'table_id' => 5, 'customer_name' => 'Nimal', 'party_size' => 2, 'reserved_at' => now(), 'status' => 'seated',
    ]);

    $svc->cancel(rstPlace($svc, 1, 5));
    expect(rstTableStatus())->toBe('occupied')->and($guests->fresh()->status)->toBe('seated');

    [$a, $b] = [rstPlace($svc, 1, 5), rstPlace($svc, 1, 5)];
    $svc->markPaid($a, 1);
    expect(rstTableStatus())->toBe('occupied')->and($guests->fresh()->status)->toBe('seated');
    $svc->markPaid($b, 1);
    expect(rstTableStatus())->toBe('available')->and($guests->fresh()->status)->toBe('completed');
});

function rstMove(OrderService $svc, int $from, int $to, bool $merge = false)
{
    return (new TableMoveService($svc, new TableStatusService()))
        ->move(RestaurantTable::findOrFail($from), RestaurantTable::findOrFail($to), $merge);
}

it('moves every unpaid order and the seated booking to a free table', function () {
    $svc = rstOrderService();
    DB::table('restaurant_tables')->insert(['id' => 6, 'business_id' => 1, 'name' => 'T6', 'status' => 'available']);
    $guests = \Modules\Restaurant\Models\Reservation::create([
        'business_id' => 1, 'table_id' => 5, 'customer_name' => 'Nimal', 'party_size' => 2, 'reserved_at' => now(), 'status' => 'seated',
    ]);
    $old = rstPlace($svc, 1, 5);
    $old->update(['status' => 'paid']); // the guests before them
    [$a, $b] = [rstPlace($svc, 1, 5), rstPlace($svc, 1, 5)];

    expect(rstMove($svc, 5, 6)->modelKeys())->toBe([$a->id, $b->id])
        ->and([$a->fresh()->table_id, $b->fresh()->table_id, $old->fresh()->table_id])->toEqual([6, 6, 5])
        ->and(rstTableStatus())->toBe('available')
        ->and(RestaurantTable::find(6)->status)->toBe('occupied')
        ->and($guests->fresh()->table_id)->toEqual(6);

    $svc->markPaid($a->fresh(), 1);
    $svc->markPaid($b->fresh(), 1);
    expect(RestaurantTable::find(6)->status)->toBe('available')->and($guests->fresh()->status)->toBe('completed');
});

it('merges two tables, and the bill they join decides about the service charge', function () {
    $svc = rstOrderService(charges: [10, []]);
    DB::table('restaurant_tables')->insert(['id' => 6, 'business_id' => 1, 'name' => 'T6', 'status' => 'available']);
    [$a, $b] = [rstPlace($svc, 1, 5), rstPlace($svc, 1, 6)];
    $svc->setServiceChargeWaived($b, true);

    rstMove($svc, 5, 6, true);
    expect($a->fresh()->table_id)->toEqual(6)
        ->and($a->fresh()->total)->toEqual('900.00')
        ->and(Order::where('table_id', 6)->count())->toBe(2)
        ->and(rstTableStatus())->toBe('available');
});

it('refuses a move that no longer fits what is on the tables', function () {
    $svc = rstOrderService();
    DB::table('restaurant_tables')->insert([
        ['id' => 6, 'business_id' => 1, 'name' => 'T6', 'status' => 'available'],
        ['id' => 7, 'business_id' => 1, 'name' => 'T7', 'status' => 'inactive'],
    ]);
    $no = fn (int $from, int $to, bool $merge, string $why) => expect(fn () => rstMove($svc, $from, $to, $merge))->toThrow(ValidationException::class, $why);

    $no(5, 6, false, 'has no open order');
    $a = rstPlace($svc, 1, 5);
    $no(5, 5, false, 'Choose another table');
    $no(5, 7, false, 'is not in use');
    $no(5, 6, true, 'is free now');
    $b = rstPlace($svc, 1, 6);
    $no(5, 6, false, 'was taken a moment ago');

    // Part of either bill paid
    foreach ([[$a, 'T5'], [$b, 'T6']] as [$order, $name]) {
        DB::table('restaurant_order_payments')->delete();
        DB::table('restaurant_order_payments')->insert(['business_id' => 1, 'order_id' => $order->id, 'sale_id' => 1, 'mode' => 'amount', 'amount' => 100]);
        $no(5, 6, true, "Part of the bill of {$name}");
    }
    expect($a->fresh()->table_id)->toEqual(5);
});

function rstDiscount(OrderService $svc, array $orders, ?array $discount): \Illuminate\Support\Collection
{
    return (new BillDiscountService($svc))->apply(Business::findOrFail(1), array_map(fn ($o) => $o->id, $orders), $discount, User::findOrFail(1));
}

it('takes a % off the whole bill before the service charge and tax, and keeps it for dishes sent later', function () {
    $svc = rstOrderService(charges: [10, [['name' => 'VAT', 'type' => 'percent', 'value' => 18]]]);
    $a   = rstPlace($svc, 1, 5, [['name' => 'Kottu', 'quantity' => 1, 'unit_price' => 1000]]);
    $b   = rstPlace($svc, 1, 5, [['name' => 'Tea', 'quantity' => 2, 'unit_price' => 250]]);

    rstDiscount($svc, [$a, $b], ['type' => 'percent', 'value' => 10, 'reason' => 'Birthday']);
    $a->refresh();
    // 1000 - 100 = 900; service 90; VAT 18% of 990 = 178.20
    expect([$a->discount_amount, $a->service_charge, $a->tax_amount, $a->total])->toEqual(['100.00', '90.00', '178.20', '1168.20'])
        ->and($b->fresh()->discount_amount)->toEqual('50.00')
        ->and([$a->discount_reason, $a->discount_by_name])->toBe(['Birthday', 'Owner'])
        ->and($svc->discountLabel($a))->toBe('Discount (10%) - Birthday');

    $c = rstPlace($svc, 1, 5, [['name' => 'Cake', 'quantity' => 1, 'unit_price' => 400]]);
    expect([$c->fresh()->discount_amount, $c->fresh()->discount_reason])->toEqual(['40.00', 'Birthday']);
    expect(rstPlace($svc, 1, null)->fresh()->discount_amount)->toEqual('0.00'); // another bill

    $svc->addItem($a, ['name' => 'Soup', 'quantity' => 1, 'unit_price' => 500]);
    expect($a->fresh()->discount_amount)->toEqual('150.00');

    rstDiscount($svc, [$a, $b, $c], null);
    expect([$a->fresh()->discount_amount, $a->fresh()->discount_type, $a->fresh()->total])->toEqual(['0.00', null, '1947.00']);
});

it('shares an amount across the orders of the bill, never more than the dishes', function () {
    $svc = rstOrderService();
    $a   = rstPlace($svc, 1, 5, [['name' => 'Kottu', 'quantity' => 1, 'unit_price' => 1000]]);
    $b   = rstPlace($svc, 1, 5, [['name' => 'Rice', 'quantity' => 1, 'unit_price' => 500]]);

    rstDiscount($svc, [$a, $b], ['type' => 'amount', 'value' => 100, 'reason' => 'Complaint']);
    expect([$a->fresh()->discount_amount, $b->fresh()->discount_amount])->toEqual(['66.67', '33.33'])
        ->and($a->fresh()->total + $b->fresh()->total)->toEqual(1400.0);
    // An amount is not given again to dishes sent later
    expect(rstPlace($svc, 1, 5)->fresh()->discount_amount)->toEqual('0.00');

    $no = fn (?array $d, array $orders, string $why) => expect(fn () => rstDiscount($svc, $orders, $d))->toThrow(ValidationException::class, $why);
    $no(['type' => 'amount', 'value' => 1600, 'reason' => 'x'], [$a, $b], 'more than the dishes');
    $no(['type' => 'percent', 'value' => 120, 'reason' => 'x'], [$a], 'at most 100%');
    $b->update(['status' => 'paid']);
    $no(['type' => 'percent', 'value' => 5, 'reason' => 'x'], [$a, $b], 'changed on another screen');
    DB::table('restaurant_order_payments')->insert(['business_id' => 1, 'order_id' => $a->id, 'sale_id' => 1, 'mode' => 'amount', 'amount' => 100]);
    $no(['type' => 'percent', 'value' => 5, 'reason' => 'x'], [$a], 'already paid');
});

it('puts the discount on the sale as its own line, so the sale adds up', function () {
    $sales = [];
    [$orders] = rstSplitServices($sales, [10, []]);
    $order = rstPlace($orders, 1, 5, [['name' => 'Kottu', 'quantity' => 2, 'unit_price' => 500]]);
    rstDiscount($orders, [$order], ['type' => 'amount', 'value' => 200, 'reason' => 'Staff meal']);

    $orders->complete($order->fresh(), Business::findOrFail(1), User::findOrFail(1), 'cash');
    $lines = $sales[0]['lines'];
    expect($sales[0]['total'])->toEqual(880.0)
        ->and($lines[1])->toEqual(['Discount - Staff meal', 1, -200.0, -200.0])
        ->and(round(array_sum(array_column($lines, 3)), 2))->toEqual(880.0);
});
