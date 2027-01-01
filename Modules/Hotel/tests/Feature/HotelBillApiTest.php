<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Pos\Http\Middleware\EnsureFeatureInPlan;
use Modules\Pos\Http\Middleware\EnsureSubscriptionSettled;

require_once __DIR__.'/../Support/pos_tables.php';

const HBL_API = '/api/v1/pos/hotel';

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
    hotelPosTables();
    foreach ([
        'Hotel/database/migrations/2026_12_30_100000_create_hotel_rooms_table.php',
        'Hotel/database/migrations/2026_12_30_110000_add_hotel_room_types_and_rates.php',
        'Pos/database/migrations/2026_06_02_100000_create_pos_customers_table.php',
        'Pos/database/migrations/2026_12_30_115000_add_id_number_to_pos_customers_table.php',
        'Pos/database/migrations/2026_11_05_100000_add_normalized_phone_to_pos_customers_table.php', // filled by the CRM on save
        'CRM/database/migrations/2026_11_02_100000_create_crm_settings_table.php',
        'CRM/database/migrations/2026_11_05_100400_add_quotation_stock_check_to_crm_settings_table.php',
        'Hotel/database/migrations/2026_12_30_120000_create_hotel_bookings_tables.php',
        'Hotel/database/migrations/2026_12_31_100000_create_hotel_companies_tables.php',
        'Hotel/database/migrations/2026_12_31_110000_add_normal_total_to_hotel_booking_lines.php',
        'Hotel/database/migrations/2026_12_31_120000_create_hotel_invoices_tables.php',
        'Hotel/database/migrations/2026_12_31_130000_add_source_to_hotel_bookings.php',
        'Hotel/database/migrations/2026_12_31_140000_create_hotel_website_payouts_tables.php',
        'Hotel/database/migrations/2026_12_30_220000_create_hotel_special_prices_table.php',
        'Hotel/database/migrations/2026_12_30_230000_create_hotel_tours_tables.php',
        'Hotel/database/migrations/2026_12_30_130000_create_hotel_stays_table.php',
        'Hotel/database/migrations/2026_12_31_210000_add_guest_page_to_hotel_rooms.php',
        'Hotel/database/migrations/2026_12_31_190000_add_extra_guest_price_to_hotel.php',
        'Hotel/database/migrations/2026_12_31_200000_add_rooms_added_during_a_hotel_stay.php',
        'Hotel/database/migrations/2026_12_30_180000_create_hotel_cleanings_table.php',
        'Hotel/database/migrations/2026_12_30_140000_create_hotel_bill_tables.php',
        'Hotel/database/migrations/2027_01_01_100000_add_stock_to_hotel_charge_items.php',
        'Hotel/database/migrations/2027_01_01_120000_add_cost_to_hotel_stock.php',
        'Hotel/database/migrations/2026_12_30_150000_create_hotel_payments_table.php',
        'Hotel/database/migrations/2026_12_31_150000_add_currency_to_hotel_payments.php',
        'Hotel/database/migrations/2026_12_31_160000_add_change_to_hotel_payments.php',
        'Hotel/database/migrations/2026_12_30_160000_add_service_charge_and_tax_to_hotel_bookings.php',
        'Hotel/database/migrations/2026_12_30_170000_create_hotel_restaurant_bills_table.php',
    ] as $file) {
        (require base_path("Modules/$file"))->up();
    }

    DB::table('businesses')->insert([['id' => 3, 'user_id' => 1, 'name' => 'Sea View'], ['id' => 4, 'user_id' => 2, 'name' => 'Hill Top']]);
    DB::table('hotel_room_types')->insert([
        ['id' => 1, 'business_id' => 3, 'name' => 'Double', 'max_guests' => 2, 'price_per_night' => 100],
        ['id' => 2, 'business_id' => 3, 'name' => 'Family', 'max_guests' => 4, 'price_per_night' => 200],
        ['id' => 9, 'business_id' => 4, 'name' => 'Double', 'max_guests' => 2, 'price_per_night' => 50],
    ]);
    DB::table('hotel_rooms')->insert([
        ['id' => 1, 'business_id' => 3, 'name' => '101', 'room_type_id' => 1],
        ['id' => 2, 'business_id' => 3, 'name' => '102', 'room_type_id' => 1],
        ['id' => 3, 'business_id' => 3, 'name' => '201', 'room_type_id' => 2],
    ]);
    DB::table('hotel_packages')->insert([
        ['id' => 1, 'business_id' => 3, 'name' => 'Breakfast', 'price' => 10, 'charge_per' => 'person'],
        ['id' => 2, 'business_id' => 3, 'name' => 'Parking', 'price' => 5, 'charge_per' => 'room'],
    ]);
    $this->withoutMiddleware([EnsureSubscriptionSettled::class, EnsureFeatureInPlan::class]);
    $this->withHeader('X-Business-Id', '3');
    hblActAs(1);
});

function hblActAs(int $id): void
{
    $user = new User();
    $user->id = $id;
    test()->actingAs($user, 'sanctum');
}

/** A booking in doubles (100 a night) from today for two nights. Returns its id. */
function hblBook(array $over = [], int $rooms = 1): int
{
    $data = $over + ['check_in' => '2026-12-30', 'check_out' => '2027-01-01', 'total' => 200 * $rooms,
        'lines' => [['room_type_id' => 1, 'rooms' => $rooms, 'guests' => $rooms]], 'guest' => ['name' => 'Nimal']];

    return test()->postJson(HBL_API.'/bookings', $data)->assertCreated()->json('data.id');
}

function hblDo(int $id, string $what, array $body = [])
{
    return test()->postJson(HBL_API."/bookings/$id/$what", $body);
}

/** Checked in, two nights in one double: 200. */
function hblStay(array $rooms = [1], array $over = []): int
{
    $id = hblBook($over, count($rooms));
    hblDo($id, 'check-in', ['rooms' => $rooms])->assertOk();

    return $id;
}

function hblCharge(int $id, array $over = [])
{
    return hblDo($id, 'charges', $over + ['name' => 'Laundry', 'price' => 12.5, 'quantity' => 2]);
}

it('adds extra charges to the bill and takes them off with a reason', function () {
    DB::table('hotel_charge_items')->insert([['business_id' => 3, 'name' => 'Laundry', 'price' => 12.5], ['business_id' => 4, 'name' => 'Other hotel', 'price' => 1]]);
    $id = hblStay();
    $bill = hblCharge($id)->assertOk()->json('data');
    expect($bill['charges'][0])->toMatchArray(['name' => 'Laundry', 'price' => 12.5, 'quantity' => 2, 'total' => 25, 'room_name' => '101', 'charged_on' => '2026-12-30'])
        ->and([$bill['booking']['total'], $bill['booking']['charges_total'], $bill['booking']['bill_total']])->toEqual([200, 25, 225])
        ->and(array_column($bill['items'], 'name'))->toBe(['Laundry']);

    foreach ([['name' => ''], ['price' => -1], ['price' => 1.234], ['quantity' => 0]] as $bad) {
        hblCharge($id, $bad)->assertJsonValidationErrors(array_key_first($bad));
    }

    // The lists show the same totals
    expect($this->getJson(HBL_API.'/front-desk')->json('data.in_house.0.bill_total'))->toEqual(225)
        ->and($this->getJson(HBL_API.'/bookings')->json('data.0.bill_total'))->toEqual(225);

    $charge = $bill['charges'][0]['id'];
    hblDo($id, "charges/$charge/remove")->assertJsonValidationErrors('reason');
    $bill = hblDo($id, "charges/$charge/remove", ['reason' => 'Entered by mistake'])->assertOk()->json('data');
    expect($bill['charges'])->toBe([])->and($bill['booking']['bill_total'])->toEqual(200)
        ->and(array_column($bill['history'], 'text'))->toBe(['Removed Laundry: 25.00', 'Added Laundry: 25.00'])
        ->and($bill['history'][0]['reason'])->toBe('Entered by mistake');
    hblDo($id, "charges/$charge/remove", ['reason' => 'Again'])->assertJsonValidationErrors('charge');
});

it('puts a charge on one of the rooms or on the whole booking', function () {
    $id = hblStay([1, 2]);
    $stays = $this->getJson(HBL_API."/bookings/$id/bill")->json('data.booking.stays');
    hblCharge($id, ['stay_id' => $stays[1]['id']])->assertOk();
    hblCharge($id)->assertOk();
    hblCharge($id, ['stay_id' => 999])->assertJsonValidationErrors('stay_id');
    expect($this->getJson(HBL_API."/bookings/$id/bill")->json('data.charges.*.room_name'))->toBe(['102', null]);

    // Another room may be given at the next check-in
    hblDo($id, 'undo-check-in')->assertOk();
    expect($this->getJson(HBL_API."/bookings/$id/bill")->json('data.charges.*.room_name'))->toBe([null, null]);
});

it('gives a discount with a reason', function () {
    $id = hblStay();
    $discount = fn (array $body) => test()->putJson(HBL_API."/bookings/$id/discount", $body);
    $discount(['type' => 'percent', 'value' => 10])->assertJsonValidationErrors('reason');
    $discount(['type' => 'percent', 'value' => 101, 'reason' => 'x'])->assertJsonValidationErrors('value');
    $discount(['type' => 'amount', 'value' => 200.01, 'reason' => 'x'])->assertJsonValidationErrors('value');

    $discount(['type' => 'percent', 'value' => 10, 'reason' => 'Regular guest'])->assertOk()->assertJsonPath('data.booking.bill_total', 180);
    $b = hblCharge($id)->json('data.booking'); // a percent follows the bill
    expect($b['discount'])->toEqual(['type' => 'percent', 'value' => 10, 'amount' => 22.5, 'reason' => 'Regular guest', 'by' => null])
        ->and($b['bill_total'])->toEqual(202.5);

    // An amount stays the same, and never takes the bill below zero
    $charge = $discount(['type' => 'amount', 'value' => 220, 'reason' => 'Complaint'])->assertOk()->assertJsonPath('data.booking.bill_total', 5)->json('data.charges.0.id');
    hblDo($id, "charges/$charge/remove", ['reason' => 'x'])->assertJsonPath('data.booking.bill_total', 0);

    $bill = $this->deleteJson(HBL_API."/bookings/$id/discount")->assertOk()->json('data');
    expect($bill['booking']['discount'])->toBeNull()->and($bill['history'][0]['text'])->toBe('Discount removed')->and($bill['history'][4]['text'])->toBe('Discount: 10%');
});

it('checks out with the whole bill and then locks it', function () {
    $id = hblStay(over: ['advance_amount' => 50, 'advance_method' => 'cash']);
    $charge = hblCharge($id, ['price' => 100, 'quantity' => 1])->json('data.charges.0.id');
    $this->putJson(HBL_API."/bookings/$id/discount", ['type' => 'percent', 'value' => 10, 'reason' => 'x'])->assertOk(); // 270
    hblDo($id, 'check-out', ['total' => 200, 'paid_total' => 50])->assertJsonValidationErrors('total');
    hblDo($id, 'check-out', ['total' => 270, 'paid_total' => 50, 'paid_amount' => 221, 'paid_method' => 'card'])->assertJsonValidationErrors('paid_amount');
    hblDo($id, 'check-out', ['total' => 270, 'paid_total' => 50, 'paid_amount' => 220, 'paid_method' => 'card'])->assertOk();

    hblCharge($id)->assertJsonValidationErrors('status');
    hblDo($id, "charges/$charge/remove", ['reason' => 'x'])->assertJsonValidationErrors('status');
    $this->deleteJson(HBL_API."/bookings/$id/discount")->assertJsonValidationErrors('status');
    expect($this->getJson(HBL_API."/bookings/$id/bill")->assertOk()->json('data.open'))->toBeFalse();
});

it('keeps bills to the hotel and to staff with permission', function () {
    $id = hblStay();
    $charge = hblCharge($id)->json('data.charges.0.id');
    $other = hblBook(['guest' => ['name' => 'Kamal']]);
    hblDo($other, "charges/$charge/remove", ['reason' => 'x'])->assertJsonValidationErrors('charge'); // another booking's charge

    DB::table('business_members')->insert(['id' => 1, 'user_id' => 5, 'business_id' => 3, 'role' => 'staff', 'permissions' => '["hotel_front_desk"]', 'status' => 'active']);
    hblActAs(5);
    hblCharge($id)->assertOk();
    $body = ['type' => 'percent', 'value' => 5, 'reason' => 'x'];
    $this->putJson(HBL_API."/bookings/$id/discount", $body)->assertForbidden();
    $this->deleteJson(HBL_API."/bookings/$id/discount")->assertForbidden();
    DB::table('business_members')->update(['permissions' => '["hotel_front_desk","hotel_discount"]']);
    $this->putJson(HBL_API."/bookings/$id/discount", $body)->assertOk();
    DB::table('business_members')->update(['permissions' => '["hotel_rooms","hotel_discount"]']);
    $this->getJson(HBL_API."/bookings/$id/bill")->assertForbidden();
    $this->putJson(HBL_API."/bookings/$id/discount", $body)->assertForbidden();

    $this->withHeader('X-Business-Id', '4');
    hblActAs(2);
    $this->getJson(HBL_API."/bookings/$id/bill")->assertNotFound();
    hblCharge($id)->assertNotFound();
});
