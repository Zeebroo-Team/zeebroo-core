<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Business\Models\Business;
use Modules\Pos\Http\Middleware\EnsureFeatureInPlan;
use Modules\Pos\Http\Middleware\EnsureSubscriptionSettled;
use Modules\Pos\Services\PosCashDrawerService;

require_once __DIR__.'/../Support/pos_tables.php';

// Restaurant bills charged to a hotel room: from the restaurant till to the sale at check-out.
const HRB_HOTEL = '/api/v1/pos/hotel';
const HRB_RST = '/api/v1/pos/restaurant';

beforeEach(function () {
    $this->travelTo('2026-12-30 08:00:00');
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
    hotelPosTables();
    Schema::disableForeignKeyConstraints();
    foreach (['Hotel/database/migrations/2026_12_30_*', 'Pos/database/migrations/2026_06_02_100000_create_pos_customers_table',
        'Pos/database/migrations/2026_12_30_115000_*', 'Pos/database/migrations/2026_11_05_100000_*', 'CRM/database/migrations/2026_11_02_100000_*',
        'CRM/database/migrations/2026_11_05_100400_*', 'Restaurant/database/migrations/2026_06_*', 'Restaurant/database/migrations/2026_12_*'] as $pattern) {
        foreach (glob(base_path("Modules/$pattern.php")) ?: glob(base_path("Modules/$pattern")) as $file) {
            $migrations[basename($file)] = $file;
        }
    }
    // Ingredient purchasing needs suppliers and more, and SQLite cannot change an enum
    $migrations = array_filter($migrations, fn (string $f) => ! preg_match('/purchase|grn|served_to/', $f), ARRAY_FILTER_USE_KEY);
    ksort($migrations);
    foreach ($migrations as $file) {
        (require $file)->up();
    }

    DB::table('businesses')->insert([['id' => 3, 'user_id' => 1, 'name' => 'Sea View'], ['id' => 4, 'user_id' => 2, 'name' => 'Hill Top']]);
    DB::table('hotel_room_types')->insert(['id' => 1, 'business_id' => 3, 'name' => 'Double', 'max_guests' => 2, 'price_per_night' => 100]);
    DB::table('hotel_rooms')->insert([
        ['id' => 1, 'business_id' => 3, 'name' => '101', 'room_type_id' => 1],
        ['id' => 2, 'business_id' => 3, 'name' => '102', 'room_type_id' => 1],
    ]);
    DB::table('restaurant_tables')->insert(['id' => 5, 'business_id' => 3, 'name' => 'T5', 'status' => 'available']);
    // One Kottu costs 2 x 10 of rice = 20
    DB::table('restaurant_menu_items')->insert(['id' => 1, 'business_id' => 3, 'name' => 'Kottu', 'price' => 50, 'is_available' => true]);
    DB::table('restaurant_ingredients')->insert(['id' => 1, 'business_id' => 3, 'name' => 'Rice', 'unit' => 'kg', 'quantity' => 50, 'low_stock_threshold' => 1, 'cost_per_unit' => 10]);
    DB::table('restaurant_recipe_ingredients')->insert(['menu_item_id' => 1, 'ingredient_id' => 1, 'quantity_required' => 2]);

    $this->withoutMiddleware([EnsureSubscriptionSettled::class, EnsureFeatureInPlan::class]);
    $this->withHeader('X-Business-Id', '3');
    $user = new User();
    $user->id = 1;
    $this->actingAs($user, 'sanctum');
});

/** A guest in a double for two nights: 200. Returns [booking id, stay id]. */
function hrbStay(int $room = 1, string $guest = 'Nimal'): array
{
    $id = test()->postJson(HRB_HOTEL.'/bookings', ['check_in' => '2026-12-30', 'check_out' => '2027-01-01', 'total' => 200,
        'lines' => [['room_type_id' => 1, 'rooms' => 1, 'guests' => 1]], 'guest' => ['name' => $guest]])->assertCreated()->json('data.id');
    $stay = test()->postJson(HRB_HOTEL."/bookings/$id/check-in", ['rooms' => [$room]])->assertOk()->json('data.stays.0.id');

    return [$id, $stay];
}

/** Kottu at 50 each. The restaurant adds its own 10% service charge at a table, so two cost 110. */
function hrbOrder(array $over = [], int $quantity = 2): int
{
    return test()->postJson(HRB_RST.'/orders', $over + ['order_type' => 'dine_in', 'table_id' => 5,
        'items' => [['menu_item_id' => 1, 'name' => 'Kottu', 'quantity' => $quantity, 'unit_price' => 50]]])->assertSuccessful()->json('data.id');
}

function hrbCharge(array $orders, int $stay, float $total)
{
    return test()->postJson(HRB_RST.'/orders/charge-to-room', ['order_ids' => $orders, 'stay_id' => $stay, 'total' => $total, 'today' => '2026-12-30']);
}

function hrbBill(int $booking): array
{
    return test()->getJson(HRB_HOTEL."/bookings/$booking/bill")->assertOk()->json('data');
}

function hrbRemove(int $booking, array $body = ['reason' => 'Wrong room'])
{
    return test()->postJson(HRB_HOTEL."/bookings/$booking/restaurant-bills/".hrbBill($booking)['restaurant'][0]['id'].'/remove', $body);
}

it('lists only rooms with a guest in them, with nothing but the room and the name', function () {
    [$id, $stay] = hrbStay();
    $this->getJson(HRB_RST.'/rooms')->assertOk()->assertExactJson(['data' => [['stay_id' => $stay, 'room_name' => '101', 'guest' => 'Nimal']]]);
    $this->postJson(HRB_HOTEL."/bookings/$id/check-out", ['total' => 200, 'paid_total' => 0, 'paid_amount' => 200, 'paid_method' => 'cash'])->assertOk();
    $this->getJson(HRB_RST.'/rooms')->assertExactJson(['data' => []]);
    hrbCharge([hrbOrder()], $stay, 100)->assertJsonValidationErrors('stay_id'); // the guest left meanwhile
});

it('charges a table to a room without a sale or cash, and frees the table', function () {
    [$id, $stay] = hrbStay();
    $a = hrbOrder();
    $b = hrbOrder(quantity: 1);
    hrbCharge([$a, $b], $stay, 100)->assertJsonValidationErrors('total'); // another till added dishes
    hrbCharge([$a, $b], $stay, 165)->assertOk()->assertJsonPath('data.room_name', '101');
    hrbCharge([$a, $b], $stay, 165)->assertJsonValidationErrors('order'); // the same click sent twice

    expect(DB::table('restaurant_orders')->pluck('payment_method', 'status')->all())->toBe(['paid' => 'room'])
        ->and(DB::table('restaurant_tables')->value('status'))->toBe('available')
        ->and((float) DB::table('restaurant_ingredients')->value('quantity'))->toBe(44.0)
        ->and(DB::table('pos_sales')->count())->toBe(0)
        ->and(app(PosCashDrawerService::class)->todayStatus(Business::find(3), '2026-12-30')['cash_sales'])->toEqual(0);

    $bill = hrbBill($id);
    expect($bill['restaurant'])->toHaveCount(2)
        ->and($bill['restaurant'][0]['charged_at'])->toStartWith('2026-12-30T08:00:00')
        ->and($bill['restaurant'][0])->toMatchArray(['amount' => 110, 'room_name' => '101', 'table' => 'T5', 'charges' => [['name' => 'Service charge (10%)', 'amount' => 10]],
            'dishes' => [['name' => 'Kottu', 'quantity' => 2, 'total' => 100]]])
        ->and($bill['booking'])->toMatchArray(['total' => 200, 'restaurant_total' => 165, 'bill_total' => 365]);
});

it('keeps hotel discount, service charge and tax away from the restaurant order', function () {
    [$id, $stay] = hrbStay();
    DB::table('hotel_bookings')->update(['service_percent' => 10, 'tax_lines' => json_encode([['name' => 'VAT', 'type' => 'percent', 'value' => 20]])]);
    hrbCharge([hrbOrder()], $stay, 110)->assertOk();
    $this->putJson(HRB_HOTEL."/bookings/$id/discount", ['type' => 'percent', 'value' => 50, 'reason' => 'Regular'])->assertOk()
        ->assertJsonPath('data.booking.discount.amount', 100)
        ->assertJsonPath('data.booking.bill_total', 242); // 100 + 10 + 22, and the 110 as it is
});

it('puts the order in the check-out sale with its food cost, and counts the cash then', function () {
    [$id, $stay] = hrbStay();
    $order = hrbOrder();
    $number = DB::table('restaurant_orders')->value('order_number');
    hrbCharge([$order], $stay, 110)->assertOk();
    $report = fn (string $day) => $this->getJson(HRB_RST."/reports/payments?from=$day&to=$day")->assertOk()->json('data.rows');
    expect($report('2026-12-30')[0])->toMatchArray(['name' => 'Room', 'amount' => 110]);

    $this->travelTo('2027-01-01 08:00:00');
    $this->postJson(HRB_HOTEL."/bookings/$id/check-out", ['total' => 200, 'paid_total' => 0, 'paid_amount' => 200, 'paid_method' => 'cash'])->assertJsonValidationErrors('total');
    $this->postJson(HRB_HOTEL."/bookings/$id/check-out", ['total' => 310, 'paid_total' => 0, 'paid_amount' => 310, 'paid_method' => 'cash'])->assertOk();

    $line = DB::table('pos_sale_items')->where('product_name', "Restaurant order $number")->first();
    expect((float) DB::table('pos_sales')->value('total'))->toBe(310.0)
        ->and((float) $line->line_total)->toBe(110.0)->and((float) $line->unit_cost)->toBe(40.0)
        ->and(app(PosCashDrawerService::class)->todayStatus(Business::find(3), '2027-01-01')['cash_sales'])->toEqual(310)
        ->and($report('2026-12-30')[0])->toMatchArray(['name' => 'Room', 'amount' => 110]) // still the day it was eaten
        ->and($report('2027-01-01'))->toBe([]);
    hrbRemove($id)->assertJsonValidationErrors('status'); // the bill is closed
});

it('makes the order unpaid again when it was charged to the wrong room', function () {
    [$id, $stay] = hrbStay();
    [$other, $right] = hrbStay(2, 'Kamala');
    $order = hrbOrder();
    hrbCharge([$order], $stay, 110)->assertOk();
    $this->postJson(HRB_HOTEL."/bookings/$id/undo-check-in")->assertJsonValidationErrors('status');
    hrbRemove($id, [])->assertJsonValidationErrors('reason');
    hrbRemove($id)->assertOk()->assertJsonPath('data.booking.bill_total', 200)->assertJsonPath('data.restaurant', [])->assertJsonPath('data.history.0.reason', 'Wrong room');

    $row = DB::table('restaurant_orders')->first();
    expect([$row->status, $row->payment_method, $row->table_id])->toBe(['served', null, 5])
        ->and(DB::table('restaurant_tables')->value('status'))->toBe('occupied');
    hrbCharge([$order], $right, 110)->assertOk();
    expect((float) DB::table('restaurant_ingredients')->value('quantity'))->toBe(46.0) // taken once
        ->and(hrbBill($other)['booking']['bill_total'])->toEqual(310);
    $this->postJson(HRB_HOTEL."/bookings/$id/undo-check-in")->assertOk();
});

it('does not put a reopened order on a table with new guests', function () {
    [$id, $stay] = hrbStay();
    hrbCharge([hrbOrder()], $stay, 110)->assertOk();
    $this->travel(10)->minutes();
    $new = hrbOrder();
    hrbRemove($id)->assertOk();
    expect(DB::table('restaurant_orders')->where('table_id', 5)->pluck('id')->all())->toBe([$new]);
});

it('refuses deliveries, split bills, and orders and rooms of another business', function () {
    [, $stay] = hrbStay();
    $delivery = hrbOrder(['order_type' => 'delivery', 'table_id' => null, 'customer_phone' => '0771234567', 'delivery_address' => 'Beach Road']);
    hrbCharge([$delivery], $stay, 100)->assertJsonValidationErrors('order');

    $split = hrbOrder();
    DB::table('restaurant_order_payments')->insert(['business_id' => 3, 'order_id' => $split, 'sale_id' => 1, 'amount' => 10, 'mode' => 'amount']);
    hrbCharge([$split], $stay, 100)->assertJsonValidationErrors('order');

    $order = hrbOrder(['order_type' => 'takeaway', 'table_id' => null]);
    DB::table('hotel_bookings')->update(['business_id' => 4]);
    hrbCharge([$order], $stay, 100)->assertJsonValidationErrors('stay_id');
    DB::table('restaurant_orders')->update(['business_id' => 4]);
    hrbCharge([$order], $stay, 100)->assertJsonValidationErrors('order');
    expect(DB::table('hotel_restaurant_bills')->count())->toBe(0);
});
