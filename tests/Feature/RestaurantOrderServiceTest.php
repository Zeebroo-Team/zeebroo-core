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
use Modules\Restaurant\Services\IngredientStockService;
use Modules\Restaurant\Services\MenuOptionService;
use Modules\Restaurant\Services\OrderService;
use Modules\Restaurant\Services\RestaurantSettingsService;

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
        '2026_06_27_210000_add_product_id_to_restaurant_order_items',
        '2026_12_18_100000_scope_restaurant_order_numbers_and_store_stock_allocations',
        '2026_12_18_110000_add_delivery_details_to_restaurant_orders',
        '2026_12_18_120000_add_service_charge_and_tax_to_restaurant_orders',
        '2026_12_18_130000_add_options_to_restaurant_menu_and_order_items',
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
    });
    $settings = Mockery::mock(RestaurantSettingsService::class);
    $settings->shouldReceive('snapshotFor')->andReturn([
        'service_charge_percent' => $charges[0] ?? 0,
        'tax_lines'              => $charges[1] ?? [],
    ]);

    return new OrderService($stock ?? Mockery::mock(SaleStockConsumptionService::class), $ingredients, $settings);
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

it('cancels an order left with no lines instead of deleting it', function () {
    $svc = rstOrderService();
    $order = rstPlace($svc, 1, 5);

    $svc->removeItem($order, $order->items()->firstOrFail());

    expect(Order::find($order->id)?->status)->toBe('cancelled')
        ->and(rstTableStatus())->toBe('available');
});

it('gives ingredients back when a served order is cancelled', function () {
    $ingredients = Mockery::mock(IngredientStockService::class);
    $ingredients->shouldReceive('deductForOrder')->once();
    $ingredients->shouldReceive('restoreForOrder')->once();
    $svc = rstOrderService(null, $ingredients);

    $order = rstPlace($svc);
    foreach (['preparing', 'ready', 'served', 'cancelled'] as $s) {
        $svc->transitionStatus($order->fresh(), $s);
    }

    expect($order->fresh()->status)->toBe('cancelled');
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
