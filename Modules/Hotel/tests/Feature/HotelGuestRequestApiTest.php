<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Pos\Http\Middleware\EnsureFeatureInPlan;
use Modules\Pos\Http\Middleware\EnsureSubscriptionSettled;

require_once __DIR__.'/../Support/pos_tables.php';

const HGR_API = '/api/v1/pos/hotel';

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
        'Hotel/database/migrations/2026_12_30_180000_create_hotel_cleanings_table.php',
        'Hotel/database/migrations/2026_12_30_140000_create_hotel_bill_tables.php',
        'Hotel/database/migrations/2026_12_30_150000_create_hotel_payments_table.php',
        'Hotel/database/migrations/2026_12_31_150000_add_currency_to_hotel_payments.php',
        'Hotel/database/migrations/2026_12_31_160000_add_change_to_hotel_payments.php',
        'Hotel/database/migrations/2026_12_30_160000_add_service_charge_and_tax_to_hotel_bookings.php',
        'Hotel/database/migrations/2026_12_30_170000_create_hotel_restaurant_bills_table.php',
        'Hotel/database/migrations/2026_12_31_170000_add_kind_to_hotel_charge_items.php',
        'Hotel/database/migrations/2026_12_31_180000_create_hotel_guest_requests_table.php',
        'Hotel/database/migrations/2026_12_30_190000_create_hotel_room_problems_table.php',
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
    DB::table('hotel_charge_items')->insert([
        ['id' => 1, 'business_id' => 3, 'name' => 'Laundry', 'kind' => 'paid', 'price' => 500],
        ['id' => 2, 'business_id' => 3, 'name' => 'Towel', 'kind' => 'free', 'price' => 0],
        ['id' => 3, 'business_id' => 3, 'name' => 'Iron', 'kind' => 'lend', 'price' => 0],
        ['id' => 9, 'business_id' => 4, 'name' => 'Other hotel', 'kind' => 'paid', 'price' => 1],
    ]);
    $this->withoutMiddleware([EnsureSubscriptionSettled::class, EnsureFeatureInPlan::class]);
    $this->withHeader('X-Business-Id', '3');
    hgrActAs(1);
});

function hgrActAs(int $id): void
{
    $user = new User();
    $user->id = $id;
    test()->actingAs($user, 'sanctum');
}

/** A booking in doubles (100 a night) from today for two nights. Returns its id. */
function hgrBook(array $over = [], int $rooms = 1): int
{
    $data = $over + ['check_in' => '2026-12-30', 'check_out' => '2027-01-01', 'total' => 200 * $rooms,
        'lines' => [['room_type_id' => 1, 'rooms' => $rooms, 'guests' => $rooms]], 'guest' => ['name' => 'Nimal']];

    return test()->postJson(HGR_API.'/bookings', $data)->assertCreated()->json('data.id');
}

function hgrDo(int $id, string $what, array $body = [])
{
    return test()->postJson(HGR_API."/bookings/$id/$what", $body);
}

/** Checked in, two nights in one double: 200. */
function hgrStay(array $rooms = [1], array $over = []): int
{
    $id = hgrBook($over, count($rooms));
    hgrDo($id, 'check-in', ['rooms' => $rooms])->assertOk();

    return $id;
}

/** @param array<int, int> $items item id => quantity */
function hgrAsk(int $booking, array $items, array $over = [])
{
    return test()->postJson(HGR_API.'/requests', $over + [
        'stay_id' => DB::table('hotel_stays')->where('booking_id', $booking)->value('id'),
        'items'   => array_map(fn (int $id, int $n) => ['item_id' => $id, 'quantity' => $n], array_keys($items), $items),
    ]);
}

function hgrAct(int $id, string $what, array $body = [])
{
    return test()->postJson(HGR_API."/requests/$id/$what", $body);
}

function hgrBill(int $booking): array
{
    return test()->getJson(HGR_API."/bookings/$booking/bill")->assertOk()->json('data');
}

it('keeps every item of a call on its own, and charges only what is paid', function () {
    $id = hgrStay();
    $list = hgrAsk($id, [1 => 1, 2 => 2, 3 => 1], ['note' => 'Before 6 PM'])->assertOk()->json('data');
    [$laundry, $towel, $iron] = $list['waiting'];
    expect($laundry)->toMatchArray(['room_name' => '101', 'guest' => 'Nimal', 'guest_left' => false, 'name' => 'Laundry', 'kind' => 'paid', 'price' => 500, 'quantity' => 1, 'note' => 'Before 6 PM', 'charged' => null])
        ->and([$towel['quantity'], $iron['kind']])->toBe([2, 'lend'])
        ->and(array_column($list['rooms'], 'name'))->toBe(['101'])
        ->and(array_column($list['items'], 'name'))->toBe(['Iron', 'Laundry', 'Towel']);
    expect(hgrBill($id)['charges'])->toBe([]) // nothing before it is done
        ->and($this->getJson(HGR_API.'/alerts')->json('data.requests'))->toBe(['waiting' => 3]);

    $list = hgrAct($laundry['id'], 'finish')->assertOk()->json('data');
    hgrAct($towel['id'], 'finish')->assertOk();
    $bill = hgrBill($id);
    expect($list['done'][0])->toMatchArray(['name' => 'Laundry', 'status' => 'done', 'charged' => 500])
        ->and($bill['charges'])->toHaveCount(1)
        ->and($bill['charges'][0])->toMatchArray(['name' => 'Laundry', 'total' => 500, 'room_name' => '101', 'charged_on' => '2026-12-30'])
        ->and(array_column($bill['items'], 'name'))->toBe(['Laundry']); // a towel or an iron is not a charge

    hgrAct($laundry['id'], 'finish')->assertJsonValidationErrors('request'); // clicked on two PCs
    hgrAct($laundry['id'], 'cancel')->assertJsonValidationErrors('request');
    expect(hgrBill($id)['charges'])->toHaveCount(1);
});

it('charges the real price and quantity, and nothing when it is free this time', function () {
    $id = hgrStay();
    [$a, $b] = [...hgrAsk($id, [1 => 1])->json('data.waiting'), ...array_slice(hgrAsk($id, [1 => 1])->json('data.waiting'), 1)];
    foreach ([['price' => -1], ['price' => 1.234], ['quantity' => 0]] as $bad) {
        hgrAct($a['id'], 'finish', $bad)->assertStatus(422);
    }
    hgrAct($a['id'], 'finish', ['price' => 120.5, 'quantity' => 4])->assertOk();
    hgrAct($b['id'], 'finish', ['price' => 0])->assertOk();
    $bill = hgrBill($id);
    expect(array_column($bill['charges'], 'total'))->toEqual([482]);
});

it('knows what the guest must give back', function () {
    $id = hgrStay();
    [$iron, $towel] = hgrAsk($id, [3 => 1, 2 => 1])->json('data.waiting');
    hgrAct($iron['id'], 'finish')->assertJsonValidationErrors('request'); // not given yet
    hgrAct($towel['id'], 'give')->assertJsonValidationErrors('request');
    $list = hgrAct($iron['id'], 'give')->assertOk()->json('data');
    expect(array_column($list['given'], 'name'))->toBe(['Iron'])->and($list['given'][0]['given_at'])->not->toBeNull();
    hgrAct($iron['id'], 'give')->assertJsonValidationErrors('request');
    hgrAct($iron['id'], 'cancel')->assertJsonValidationErrors('request');

    $list = hgrAct($iron['id'], 'finish')->assertOk()->json('data');
    expect($list['given'])->toBe([])->and($list['done'][0])->toMatchArray(['name' => 'Iron', 'status' => 'done', 'charged' => null])
        ->and(hgrBill($id)['charges'])->toBe([]);
});

it('never charges a cancelled request', function () {
    $id = hgrStay();
    $request = hgrAsk($id, [1 => 1])->json('data.waiting.0');
    expect(hgrAct($request['id'], 'cancel')->assertOk()->json('data.done.0.status'))->toBe('cancelled');
    hgrAct($request['id'], 'finish')->assertJsonValidationErrors('request');
    expect(hgrBill($id)['charges'])->toBe([]);
});

it('follows the guest to another room', function () {
    $id = hgrStay();
    $list = hgrAsk($id, [1 => 1, 2 => 1])->json('data.waiting');
    hgrAct($list[1]['id'], 'finish')->assertOk();
    $stay = DB::table('hotel_stays')->where('booking_id', $id)->value('id');
    $this->postJson(HGR_API."/stays/$stay/move", ['room_id' => 2])->assertOk();
    $now = $this->getJson(HGR_API.'/requests')->json('data');
    expect([$now['waiting'][0]['room_name'], $now['done'][0]['room_name']])->toBe(['102', '101']);
    hgrAct($list[0]['id'], 'finish')->assertOk();
    expect(hgrBill($id)['charges'][0]['room_name'])->toBe('102');
});

it('keeps the request when the bill is closed, and still takes the iron back', function () {
    $id = hgrStay();
    [$laundry, $iron] = hgrAsk($id, [1 => 1, 3 => 1])->json('data.waiting');
    hgrAct($iron['id'], 'give')->assertOk();
    DB::table('hotel_bookings')->where('id', $id)->update(['status' => 'checked_out']);
    DB::table('hotel_stays')->where('booking_id', $id)->update(['left_on' => '2026-12-30']);

    hgrAct($laundry['id'], 'finish')->assertJsonValidationErrors('status');
    $list = $this->getJson(HGR_API.'/requests')->json('data');
    expect($list['waiting'][0])->toMatchArray(['status' => 'waiting', 'guest_left' => true])->and($list['rooms'])->toBe([]);
    hgrAct($iron['id'], 'finish')->assertOk();
    hgrAct($laundry['id'], 'cancel')->assertOk();
    hgrAsk($id, [2 => 1])->assertJsonValidationErrors('stay_id');
});

it('checks what is asked, and keeps hotels and staff apart', function () {
    $id = hgrStay();
    hgrAsk($id, [])->assertJsonValidationErrors('items');
    hgrAsk($id, [9 => 1])->assertJsonValidationErrors('items'); // an item of another hotel
    hgrAsk($id, [1 => 0])->assertStatus(422);
    hgrAsk($id, [1 => 1, 9 => 1])->assertStatus(422);
    expect(DB::table('hotel_guest_requests')->count())->toBe(0); // all or nothing
    $request = hgrAsk($id, [1 => 1])->json('data.waiting.0.id');
    $stay = DB::table('hotel_stays')->value('id');

    $this->withHeader('X-Business-Id', '4');
    hgrActAs(2);
    expect($this->getJson(HGR_API.'/requests')->assertOk()->json('data.waiting'))->toBe([]);
    hgrAct($request, 'finish')->assertNotFound();
    hgrAsk($id, [9 => 1], ['stay_id' => $stay])->assertNotFound();

    $this->withHeader('X-Business-Id', '3');
    DB::table('business_members')->insert(['user_id' => 5, 'business_id' => 3, 'role' => 'cashier', 'permissions' => json_encode(['hotel_housekeeping']), 'status' => 'active']);
    hgrActAs(5);
    $this->getJson(HGR_API.'/requests')->assertForbidden();
    DB::table('business_members')->update(['permissions' => json_encode(['hotel_front_desk'])]);
    $this->getJson(HGR_API.'/requests')->assertOk();
});
