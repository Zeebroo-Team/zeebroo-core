<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Pos\Http\Middleware\EnsureFeatureInPlan;
use Modules\Pos\Http\Middleware\EnsureSubscriptionSettled;
use Modules\Purchase\Models\GoodsReceiveNote;
use Modules\Purchase\Models\Supplier;
use Modules\Purchase\Services\SupplierDetailService;

require_once __DIR__.'/../Support/pos_tables.php';

// Buying umbrellas and towels: GRNs of hotel items, returns to the supplier, and the report of items.

const HPU_API = '/api/v1/pos/hotel';

beforeEach(function () {
    $this->travelTo('2027-02-02 08:00:00');
    Schema::create('users', function (Blueprint $t) {
        $t->id();
        $t->string('name')->nullable();
        $t->string('email')->nullable();
        $t->string('password')->nullable();
        $t->timestamps();
    });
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
    hotelPosTables();
    Schema::disableForeignKeyConstraints();
    Schema::create('branches', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
    });
    Schema::create('products', fn (Blueprint $t) => $t->id());
    foreach (glob(base_path('Modules/Purchase/database/migrations/*.php')) as $file) {
        if (! str_contains($file, 'backfill') && ! str_contains($file, 'supplier_categor')) {
            (require $file)->up();
        }
    }
    foreach (glob(base_path('Modules/Budget/database/migrations/*_budget*.php')) as $file) {
        (require $file)->up();
    }
    (require base_path('Modules/Pos/database/migrations/2026_06_02_100000_create_pos_customers_table.php'))->up();
    foreach ([...glob(base_path('Modules/Hotel/database/migrations/2026_12_3*.php')), ...glob(base_path('Modules/Hotel/database/migrations/2027_*.php'))] as $file) {
        (require $file)->up();
    }

    DB::table('users')->insert([['id' => 1, 'name' => 'Nimal'], ['id' => 2, 'name' => 'Other'], ['id' => 5, 'name' => 'Kamal']]);
    DB::table('businesses')->insert([['id' => 3, 'user_id' => 1, 'name' => 'Sea View'], ['id' => 4, 'user_id' => 2, 'name' => 'Hill Top']]);
    DB::table('suppliers')->insert([['id' => 7, 'business_id' => 3, 'name' => 'Linen House'], ['id' => 8, 'business_id' => 4, 'name' => 'Foreign']]);
    DB::table('hotel_charge_items')->insert([
        ['id' => 1, 'business_id' => 3, 'name' => 'Umbrella', 'kind' => 'lend', 'price' => 1500, 'track_stock' => true, 'stock' => 1],
        ['id' => 2, 'business_id' => 3, 'name' => 'Towel', 'kind' => 'free', 'price' => 0, 'track_stock' => true, 'stock' => 0],
        ['id' => 3, 'business_id' => 3, 'name' => 'Laundry', 'kind' => 'paid', 'price' => 500, 'track_stock' => false, 'stock' => 0],
        ['id' => 9, 'business_id' => 4, 'name' => 'Other hotel', 'kind' => 'lend', 'price' => 1, 'track_stock' => true, 'stock' => 0],
    ]);
    $this->withoutMiddleware([EnsureSubscriptionSettled::class, EnsureFeatureInPlan::class]);
    $this->withHeader('X-Business-Id', '3');
    $this->actingAs(User::find(1), 'sanctum');
});

/** @param list<array{0: int, 1: int|float, 2: int|float}> $lines item, quantity, cost of one */
function hpuBuy(array $lines, array $over = []): \Illuminate\Testing\TestResponse
{
    return test()->postJson(HPU_API.'/purchases', $over + ['received_date' => '2027-02-02', 'payment_method' => 'cash',
        'items' => array_map(fn ($l) => ['item_id' => $l[0], 'quantity' => $l[1], 'unit_cost' => $l[2]], $lines)]);
}

function hpuStock(int $item): int
{
    return (int) DB::table('hotel_charge_items')->where('id', $item)->value('stock');
}

function hpuReport(string $view = '', string $from = '2027-02-01'): array
{
    return test()->getJson(HPU_API."/reports/items?from=$from&to=2027-02-02&view=$view&today=2027-02-02&tz=Asia/Colombo")->assertOk()->json('data');
}

it('buys without a supplier: paid at once, in stock, and in Goods Receive', function () {
    $id = hpuBuy([[1, 5, 800], [2, 10, 250.5]])->assertCreated()->json('data.id');

    expect([hpuStock(1), hpuStock(2)])->toBe([6, 10]);
    $row = $this->getJson('/api/v1/pos/grns?kind=hotel')->assertOk()->assertJsonCount(1, 'data')->json('data.0');
    expect($row)->toMatchArray(['is_hotel' => true, 'is_outsourced' => false, 'supplier_name' => null, 'total' => 6505, 'payment_status' => 'paid_full', 'amount_outstanding' => 0]);
    $this->getJson('/api/v1/pos/grns?kind=product')->assertJsonCount(0, 'data');
    $this->getJson("/api/v1/pos/grns/$id")->assertOk()->assertJsonPath('data.items.0.product_name', 'Umbrella')->assertJsonPath('data.items.0.quantity_received', 5);

    $this->getJson(HPU_API.'/purchases')->assertOk()->assertJsonPath('meta.count', 1)->assertJsonPath('data.0.items.1', ['name' => 'Towel', 'quantity' => 10]);
    $this->getJson(HPU_API.'/purchases/items')->assertOk()->assertJsonCount(2, 'data.items') // Laundry has no stock
        ->assertJsonPath('data.items.1.last_cost', 800)->assertJsonPath('data.suppliers', [['id' => 7, 'name' => 'Linen House']]);
    $move = $this->getJson(HPU_API.'/charge-items/1/stock')->json('data.history.0');
    expect($move)->toMatchArray(['type' => 'buy', 'change' => 5, 'stock_after' => 6, 'by' => 'Nimal', 'reason' => $row['grn_number']]);

    // Nothing to send back to without a supplier
    $line = $this->getJson(HPU_API."/purchases/$id/returnable")->assertOk()->json('data.0');
    expect($line['returnable'])->toBe(0);
    $this->postJson(HPU_API."/purchases/$id/return", ['items' => [['id' => $line['id'], 'quantity' => 1]]])->assertJsonValidationErrors('items');
});

it('needs a supplier to pay later or only a part', function () {
    hpuBuy([[1, 5, 800]], ['payment_method' => 'credit'])->assertJsonValidationErrors('supplier_id');
    hpuBuy([[1, 5, 800]], ['payment_option' => 'partial', 'pay_amount' => 100])->assertJsonValidationErrors('supplier_id');
    hpuBuy([[1, 5, 800]], ['supplier_id' => 8])->assertJsonValidationErrors('supplier_id');
    expect(hpuStock(1))->toBe(1)->and(GoodsReceiveNote::count())->toBe(0);

    hpuBuy([[1, 5, 800]], ['payment_method' => 'credit', 'supplier_id' => 7])->assertCreated();
    hpuBuy([[1, 1, 800]], ['payment_option' => 'partial', 'pay_amount' => 300, 'supplier_id' => 7])->assertCreated();
    $this->getJson(HPU_API.'/purchases?payment=due')->assertJsonPath('meta.outstanding', 4500)->assertJsonPath('meta.count', 2);
    expect((float) app(SupplierDetailService::class)->summaryFor(Supplier::find(7))['outstanding_total'])->toBe(4500.0);

    hpuBuy([[2, 3, 0]])->assertCreated(); // a gift: nothing to pay, and no price to remember
    expect(hpuStock(2))->toBe(3)->and(DB::table('hotel_charge_items')->where('id', 2)->value('cost'))->toBeNull();
});

it('refuses wrong items and numbers', function () {
    hpuBuy([[1, 1.5, 800]])->assertJsonValidationErrors('items.0.quantity');
    hpuBuy([[1, 0, 800]])->assertJsonValidationErrors('items.0.quantity');
    hpuBuy([[1, 1, 800], [1, 2, 800]])->assertJsonValidationErrors('items.0.item_id');
    hpuBuy([[3, 1, 800]])->assertJsonValidationErrors('items'); // not tracked
    hpuBuy([[9, 1, 800]])->assertJsonValidationErrors('items'); // of another hotel
    hpuBuy([[1, 99999, 1]])->assertJsonValidationErrors('items'); // too many
    hpuBuy([])->assertJsonValidationErrors('items');
    expect(GoodsReceiveNote::count())->toBe(0);
});

it('sends bad items back to the supplier', function () {
    $id = hpuBuy([[1, 5, 800]], ['payment_method' => 'credit', 'supplier_id' => 7])->json('data.id');
    $this->postJson(HPU_API.'/charge-items/1/stock', ['type' => 'count', 'quantity' => 3])->assertOk();
    $line = $this->getJson(HPU_API."/purchases/$id/returnable")->assertOk()->json('data.0');
    expect($line)->toMatchArray(['received' => 5, 'returned' => 0, 'returnable' => 3]); // only what is in the hotel
    $back = fn (int|float $n) => test()->postJson(HPU_API."/purchases/$id/return", ['items' => [['id' => $line['id'], 'quantity' => $n]]]);

    $back(4)->assertJsonValidationErrors('items');
    $back(0.5)->assertJsonValidationErrors('items.0.quantity');
    $back(2)->assertOk()->assertJsonPath('data.outstanding', 2400)->assertJsonPath('data.returned_total', 1600);
    expect(hpuStock(1))->toBe(1);
    $this->getJson(HPU_API.'/charge-items/1/stock')->assertJsonPath('data.history.0.type', 'sent_back')->assertJsonPath('data.history.0.change', -2);

    $this->withHeader('X-Business-Id', '4')->actingAs(User::find(2), 'sanctum');
    $this->getJson(HPU_API."/purchases/$id/returnable")->assertNotFound();
    $back(1)->assertNotFound();
});

it('adds the stock only after approval', function () {
    DB::table('grn_permission_settings')->insert(['business_id' => 3, 'approval_mode' => 'approval_processing']);
    $id = hpuBuy([[1, 5, 800]], ['payment_method' => 'credit', 'supplier_id' => 7])->assertCreated()->assertJsonPath('data.approval_status', 'pending')->json('data.id');
    expect(hpuStock(1))->toBe(1);
    $this->postJson("/api/v1/pos/grns/$id/approve")->assertOk();
    expect(hpuStock(1))->toBe(6);
});

it('is only for staff who manage the rooms and rates', function () {
    DB::table('business_members')->insert(['user_id' => 5, 'business_id' => 3, 'role' => 'staff', 'status' => 'active', 'permissions' => json_encode(['hotel_front_desk'])]);
    $this->actingAs(User::find(5), 'sanctum');
    $this->getJson(HPU_API.'/purchases')->assertForbidden();
    hpuBuy([[1, 1, 1]])->assertForbidden();
});

it('reports what was bought, lost and removed, and what guests paid', function () {
    DB::table('hotel_stock_moves')->insert(['business_id' => 3, 'item_id' => 1, 'item_name' => 'Umbrella', 'type' => 'remove', 'change' => -1, 'quantity' => 1, 'stock_after' => 1, 'reason' => 'Old one', 'created_at' => '2027-01-20 08:00:00']);
    $grn = hpuBuy([[1, 5, 800], [2, 10, 250]], ['payment_method' => 'credit', 'supplier_id' => 7])->json('data.id');
    $towels = $this->getJson(HPU_API."/purchases/$grn/returnable")->json('data.1.id');
    $this->postJson(HPU_API."/purchases/$grn/return", ['items' => [['id' => $towels, 'quantity' => 2]]])->assertOk();
    $change = fn (int $item, string $type, int $n) => test()->postJson(HPU_API."/charge-items/$item/stock", ['type' => $type, 'quantity' => $n, 'reason' => 'Damaged'])->assertOk();
    $change(2, 'remove', 3);
    $change(2, 'count', 4);
    $change(1, 'count', hpuStock(1)); // right, so it is not in the report

    // A guest borrows two umbrellas and loses both
    DB::table('hotel_bookings')->insert(['id' => 1, 'business_id' => 3, 'number' => 1, 'check_in' => '2027-02-01', 'check_out' => '2027-02-04', 'guest_name' => 'Ama', 'total' => 300, 'status' => 'checked_in']);
    DB::table('hotel_stays')->insert(['id' => 1, 'booking_id' => 1, 'room_id' => 1, 'room_type_id' => 1, 'room_name' => '101', 'arrived_on' => '2027-02-01']);
    $ask = $this->postJson(HPU_API.'/requests', ['stay_id' => 1, 'items' => [['item_id' => 1, 'quantity' => 2]], 'today' => '2027-02-02'])->assertSuccessful()->json('data.waiting.0.id');
    $this->postJson(HPU_API."/requests/$ask/give")->assertOk();
    $this->postJson(HPU_API."/requests/$ask/lost", ['price' => 1500, 'quantity' => 2, 'today' => '2027-02-02'])->assertOk();

    $report = hpuReport();
    expect($report['rows'])->toEqual([
        ['name' => 'Towel', 'bought' => 8, 'spent' => 2000, 'lost' => 0, 'removed' => 3, 'missing' => 1, 'cost' => 1000, 'paid' => 0],
        ['name' => 'Umbrella', 'bought' => 5, 'spent' => 4000, 'lost' => 2, 'removed' => 0, 'missing' => 0, 'cost' => 1600, 'paid' => 3000],
    ])->and($report['totals'])->toEqual(['bought' => 13, 'spent' => 6000, 'lost' => 2, 'removed' => 3, 'missing' => 1, 'cost' => 2600, 'paid' => 3000]);

    $list = hpuReport('list');
    expect(array_map(fn ($r) => [$r['item'], $r['what'], $r['number'], $r['value'], $r['paid']], $list['rows']))->toEqual([
        ['Umbrella', 'Bought', 5, 4000, 0], ['Towel', 'Bought', 10, 2500, 0], ['Towel', 'Sent back', 2, -500, 0], ['Towel', 'Removed', 3, 750, 0],
        ['Towel', 'Missing in count', 1, 250, 0], ['Umbrella', 'Lost by a guest', 2, 1600, 3000],
    ])->and(last($list['rows'])['note'])->toBe('Room 101');

    // Taken off the bill later: the guest did not pay after all. An item that is deleted stays in the report
    $charge = DB::table('hotel_booking_charges')->value('id');
    $this->postJson(HPU_API."/bookings/1/charges/$charge/remove", ['reason' => 'Found it'])->assertOk();
    DB::table('hotel_charge_items')->where('id', 2)->delete();
    expect(hpuReport()['totals'])->toEqual(['paid' => 0] + $report['totals']);
    // Before the first purchase the price was not known, so the price of today is used
    expect(hpuReport('', '2027-01-01')['rows'][1])->toMatchArray(['removed' => 1, 'cost' => 2400]);
    foreach (['pdf', 'csv'] as $format) {
        $this->get(HPU_API."/reports/items/$format?from=2027-02-01&to=2027-02-02&view=list&today=2027-02-02")->assertOk();
    }
});
