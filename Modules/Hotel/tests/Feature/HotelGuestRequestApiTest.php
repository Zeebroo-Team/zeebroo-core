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
        'Hotel/database/migrations/2026_12_31_170000_add_kind_to_hotel_charge_items.php',
        'Hotel/database/migrations/2026_12_31_180000_create_hotel_guest_requests_table.php',
        'Hotel/database/migrations/2027_01_01_110000_add_item_to_hotel_guest_requests.php',
        'Hotel/database/migrations/2026_12_30_190000_create_hotel_room_problems_table.php',
        'Hotel/database/migrations/2026_12_31_220000_add_guest_page_to_hotel_guest_requests.php',
        'Hotel/database/migrations/2026_12_31_230000_add_food_to_hotel_guest_requests.php',
        'Hotel/database/migrations/2026_12_31_240000_add_tour_to_hotel_guest_requests.php',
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

it('charges a borrowed item that is lost, only when the guest pays for it', function () {
    DB::table('hotel_charge_items')->where('id', 3)->update(['price' => 5000]);
    $id = hgrStay();
    $iron = hgrAsk($id, [3 => 3])->json('data.waiting.0');
    expect($iron['price'])->toEqual(5000)->and($iron['booking_id'])->toBe($id);
    hgrAct($iron['id'], 'lost', ['price' => 5000, 'quantity' => 1])->assertJsonValidationErrors('request'); // not given yet
    hgrAct($iron['id'], 'give')->assertOk();
    expect(hgrBill($id)['charges'])->toBe([]);
    hgrAct($iron['id'], 'lost', ['quantity' => 1])->assertJsonValidationErrors('price');
    hgrAct($iron['id'], 'lost', ['price' => 5000, 'quantity' => 4])->assertJsonValidationErrors('quantity');
    $list = hgrAct($iron['id'], 'lost', ['price' => 4000, 'quantity' => 2])->assertOk()->json('data');
    expect($list['given'])->toBe([])->and($list['done'][0])->toMatchArray(['status' => 'lost', 'charged' => 8000])
        ->and(hgrBill($id)['charges'][0])->toMatchArray(['name' => 'Iron (lost or damaged)', 'quantity' => 2, 'total' => 8000, 'room_name' => '101']);
    hgrAct($iron['id'], 'lost', ['price' => 1, 'quantity' => 1])->assertJsonValidationErrors('request');
    hgrAct($iron['id'], 'finish')->assertJsonValidationErrors('request');

    $free = hgrAsk($id, [3 => 1])->json('data.waiting.0.id');
    hgrAct($free, 'give')->assertOk();
    hgrAct($free, 'lost', ['price' => 0, 'quantity' => 1])->assertOk();
    expect(hgrBill($id)['charges'])->toHaveCount(1);
});

it('does not let a request be missed at check-out', function () {
    $id = hgrStay();
    [$iron, $towel] = hgrAsk($id, [3 => 1, 2 => 1])->json('data.waiting');
    hgrAct($iron['id'], 'give')->assertOk();
    $pay = ['total' => 200, 'paid_total' => 0, 'paid_amount' => 200, 'paid_method' => 'cash'];
    hgrDo($id, 'check-out', $pay + ['open_requests' => []])->assertJsonValidationErrors('requests');
    hgrDo($id, 'check-out', $pay + ['open_requests' => [$towel['id']]])->assertJsonValidationErrors('requests');
    expect(DB::table('hotel_bookings')->value('status'))->toBe('checked_in');
    hgrDo($id, 'check-out', $pay + ['open_requests' => [$iron['id'], $towel['id']]])->assertOk(); // seen, and checked out anyway

    // The bill is closed: only without a charge
    hgrAct($iron['id'], 'lost', ['price' => 50, 'quantity' => 1])->assertJsonValidationErrors('status');
    hgrAct($iron['id'], 'lost', ['price' => 0, 'quantity' => 1])->assertOk();
});

it('checks out as before for an older app', function () {
    $id = hgrStay();
    hgrAsk($id, [2 => 1])->assertOk();
    hgrDo($id, 'check-out', ['total' => 200, 'paid_total' => 0, 'paid_amount' => 200, 'paid_method' => 'cash'])->assertOk();
});

it('shows finished requests page by page, and searches all of them', function () {
    $id = hgrStay();
    foreach (range(1, 121) as $n) {
        DB::table('hotel_guest_requests')->insert(['business_id' => 3, 'booking_id' => $id, 'room_name' => $n === 1 ? '305' : '101', 'name' => $n === 2 ? 'Wool blanket' : 'Towel', 'kind' => 'free',
            'note' => $n === 3 ? 'pool' : null, 'status' => 'done', 'closed_at' => now()->subMinutes(200 - $n)]);
    }
    $get = fn (string $query) => $this->getJson(HGR_API."/requests?per_page=20&$query")->assertOk()->json('data');
    $last = $get('page=7');
    expect(array_column($last['done'], 'room_name'))->toBe(['305'])->and($last['done_meta'])->toBe(['total' => 121, 'current_page' => 7, 'last_page' => 7, 'per_page' => 20])
        ->and($get('page=9')['done_meta']['current_page'])->toBe(7);
    foreach (['305' => 1, 'wool' => 1, 'POOL' => 1, 'nimal' => 121, 'nothing' => 0] as $q => $found) {
        expect($get("q=$q")['done_meta']['total'])->toBe($found);
    }

    // The answer to a click keeps the page, and the search does not touch the open ones
    $towel = hgrAsk($id, [2 => 1], ['per_page' => 20, 'page' => 2, 'q' => 'pool'])->assertOk()->json('data');
    expect($towel['waiting'])->toHaveCount(1)->and($towel['done_meta']['total'])->toBe(1);
    $after = hgrAct($towel['waiting'][0]['id'], 'finish', ['per_page' => 20, 'page' => 2])->assertOk()->json('data');
    expect($after['done_meta'])->toMatchArray(['total' => 122, 'current_page' => 2]);
    expect($this->getJson(HGR_API.'/requests')->json('data.done'))->toHaveCount(100); // an older app
});

// ── Stock ───────────────────────────────────────────────────────────────────

/** Track the stock of an item from now on. */
function hgrTrack(int $item, array $over = []): void
{
    $now = (array) DB::table('hotel_charge_items')->find($item);
    test()->putJson(HGR_API."/charge-items/$item", $over + ['name' => $now['name'], 'kind' => $now['kind'], 'price' => $now['price'], 'track_stock' => true, 'stock' => 5])->assertOk();
}

function hgrStock(int $item): array
{
    return test()->getJson(HGR_API."/charge-items/$item/stock")->assertOk()->json('data');
}

/** In the hotel, and with guests. */
function hgrCount(int $item): array
{
    return array_values(array_intersect_key(hgrStock($item)['item'], ['stock' => 1, 'with_guests' => 1]));
}

it('follows a borrowed item from the shelf to the guest and back, or lost', function () {
    hgrTrack(3, ['low_stock' => 2]);
    $id = hgrStay();
    $iron = hgrAsk($id, [3 => 3])->json('data.waiting.0');
    expect($iron['stock'])->toBe(5)->and(hgrCount(3))->toBe([5, 0]); // only asked
    hgrAct($iron['id'], 'give')->assertOk();
    expect(hgrCount(3))->toBe([2, 3])->and(hgrStock(3)['item']['is_low'])->toBeTrue();
    hgrAct($iron['id'], 'lost', ['price' => 1500, 'quantity' => 1])->assertOk(); // the other two are back
    expect(hgrCount(3))->toBe([4, 0])->and(hgrBill($id)['charges'][0]['from_stock'])->toBeFalse();

    $again = hgrAsk($id, [3 => 1])->json('data.waiting.0.id');
    hgrAct($again, 'give')->assertOk();
    hgrAct($again, 'finish')->assertOk();
    expect(hgrCount(3))->toBe([4, 0])
        ->and(array_map(fn ($m) => [$m['type'], $m['change'], $m['quantity'], $m['stock_after'], $m['room_name']], array_reverse(hgrStock(3)['history'])))->toBe([
            ['start', 5, 5, 5, null], ['give', -3, 3, 2, '101'], ['lost', 0, 1, 2, '101'], ['return', 2, 2, 4, '101'], ['give', -1, 1, 3, '101'], ['return', 1, 1, 4, '101'],
        ]);
});

it('takes free items and paid items out of the stock once', function () {
    hgrTrack(1);
    hgrTrack(2);
    $id = hgrStay();
    [$drink, $towel, $gift] = [...hgrAsk($id, [1 => 2, 2 => 1])->json('data.waiting'), ...array_slice(hgrAsk($id, [1 => 1])->json('data.waiting'), 2)];
    hgrAct($towel['id'], 'finish')->assertOk();
    hgrAct($drink['id'], 'finish')->assertOk();
    hgrAct($gift['id'], 'finish', ['price' => 0])->assertOk(); // free this time, but it is gone too
    expect([hgrCount(1), hgrCount(2)])->toBe([[2, 0], [4, 0]]);

    // Put on the bill by hand, and removed again: back in the stock, or used
    $add = fn () => $this->postJson(HGR_API."/bookings/$id/charges", ['name' => 'laundry', 'price' => 500, 'quantity' => 1])->assertOk()->json('data.charges');
    $charge = last($add());
    expect($charge['from_stock'])->toBeTrue()->and(hgrCount(1))->toBe([1, 0]);
    $this->postJson(HGR_API."/bookings/$id/charges/{$charge['id']}/remove", ['reason' => 'Mistake'])->assertOk();
    expect(hgrCount(1))->toBe([2, 0]);
    $this->postJson(HGR_API."/bookings/$id/charges/".last($add())['id'].'/remove', ['reason' => 'Complaint', 'restock' => false])->assertOk();
    expect(hgrCount(1))->toBe([1, 0]);
});

it('takes the items of a booking at check-in, once', function () {
    hgrTrack(1);
    $id = hgrBook();
    $this->postJson(HGR_API."/bookings/$id/charges", ['name' => 'Laundry', 'price' => 500, 'quantity' => 2])->assertOk();
    expect(hgrCount(1))->toBe([5, 0]);
    hgrDo($id, 'check-in', ['rooms' => [1]])->assertOk();
    expect(hgrCount(1))->toBe([3, 0]);
    hgrDo($id, 'undo-check-in')->assertOk();
    hgrDo($id, 'check-in', ['rooms' => [2]])->assertOk();
    expect(hgrCount(1))->toBe([3, 0]);
});

it('never stops the front desk, and never goes below zero', function () {
    hgrTrack(3, ['stock' => 0]);
    $id = hgrStay();
    $iron = hgrAsk($id, [3 => 1])->assertOk()->json('data.waiting.0.id');
    hgrAct($iron, 'give')->assertOk();
    expect(hgrCount(3))->toBe([0, 1]);
    hgrAct($iron, 'finish')->assertOk();
    expect(hgrCount(3))->toBe([1, 0]);
});

it('adds, removes and counts stock by hand', function () {
    $url = HGR_API.'/charge-items/3/stock';
    $this->postJson($url, ['type' => 'add', 'quantity' => 5])->assertJsonValidationErrors('quantity'); // not tracked
    $this->putJson(HGR_API.'/charge-items/3', ['name' => 'Iron', 'kind' => 'lend', 'track_stock' => true])->assertJsonValidationErrors('stock');
    hgrTrack(3);
    $this->postJson($url, ['type' => 'add', 'quantity' => 2])->assertOk()->assertJsonPath('data.item.stock', 7);
    $this->postJson($url, ['type' => 'remove', 'quantity' => 1])->assertJsonValidationErrors('reason');
    $this->postJson($url, ['type' => 'remove', 'quantity' => 8, 'reason' => 'Damaged'])->assertJsonValidationErrors('quantity');
    $this->postJson($url, ['type' => 'remove', 'quantity' => 1, 'reason' => 'Damaged'])->assertOk()->assertJsonPath('data.item.stock', 6);
    $this->postJson($url, ['type' => 'count', 'quantity' => 4])->assertOk()->assertJsonPath('data.item.stock', 4)->assertJsonPath('data.history.0.change', -2);
    $this->postJson($url, ['type' => 'give', 'quantity' => 1])->assertJsonValidationErrors('type');
    hgrTrack(3, ['stock' => 99]); // tracked already: saving the form does not change the number
    expect(hgrCount(3))->toBe([4, 0]);
    $this->putJson(HGR_API.'/charge-items/3', ['name' => 'Iron', 'price' => 1])->assertOk()->assertJsonPath('data.track_stock', true); // an older app

    $this->withHeader('X-Business-Id', '4');
    hgrActAs(2);
    $this->getJson($url)->assertNotFound();
    $this->postJson($url, ['type' => 'add', 'quantity' => 1])->assertNotFound();
});

it('links the requests that are open when the stock is added', function () {
    $id = hgrStay();
    $iron = hgrAsk($id, [3 => 1])->json('data.waiting.0.id');
    hgrAct($iron, 'give')->assertOk();
    $migration = require base_path('Modules/Hotel/database/migrations/2027_01_01_110000_add_item_to_hotel_guest_requests.php');
    $migration->down();
    $migration->up();
    hgrTrack(3, ['stock' => 4]);
    expect(hgrCount(3))->toBe([4, 1]);
    hgrAct($iron, 'finish')->assertOk();
    expect(hgrCount(3))->toBe([5, 0]);
});
