<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Pos\Http\Middleware\EnsureFeatureInPlan;
use Modules\Pos\Http\Middleware\EnsureSubscriptionSettled;

require_once __DIR__.'/../Support/pos_tables.php';

const HFD_API = '/api/v1/pos/hotel';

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
    hfdActAs(1);
});

function hfdActAs(int $id): void
{
    $user = new User();
    $user->id = $id;
    test()->actingAs($user, 'sanctum');
}

/** A booking in doubles (100 a night) from today for two nights. Returns its id. */
function hfdBook(array $over = [], int $rooms = 1): int
{
    $data = $over + ['check_in' => '2026-12-30', 'check_out' => '2027-01-01', 'total' => 200 * $rooms,
        'lines' => [['room_type_id' => 1, 'rooms' => $rooms, 'guests' => $rooms]], 'guest' => ['name' => 'Nimal']];

    return test()->postJson(HFD_API.'/bookings', $data)->assertCreated()->json('data.id');
}

function hfdDo(int $id, string $what, array $body = [])
{
    return test()->postJson(HFD_API."/bookings/$id/$what", $body);
}

function hfdFree(string $in, string $out, int $type = 1): int
{
    return collect(test()->getJson(HFD_API."/availability?check_in=$in&check_out=$out")->json('data.types'))->firstWhere('id', $type)['free'];
}

it('checks a guest in and out', function () {
    $id = hfdBook(['advance_amount' => 50, 'advance_method' => 'cash']);
    expect($this->getJson(HFD_API.'/front-desk')->assertOk()->json('data.arrivals.*.id'))->toBe([$id]);

    hfdDo($id, 'check-in', ['rooms' => [1]])->assertOk()->assertJsonPath('data.status', 'checked_in')->assertJsonPath('data.stays.0.room_name', '101');
    $desk = $this->getJson(HFD_API.'/front-desk')->json('data');
    expect($desk['arrivals'])->toBe([])->and($desk['in_house'][0]['id'])->toBe($id);
    $room = $this->getJson(HFD_API.'/rooms')->json('data.0');
    expect($room['is_occupied'])->toBeTrue()->and($room['guest'])->toBe(['name' => 'Nimal', 'check_out' => '2027-01-01']);

    // An occupied room cannot be deleted, broken or booked away
    $this->deleteJson(HFD_API.'/rooms/1')->assertStatus(422);
    $this->patchJson(HFD_API.'/rooms/1/status', ['condition' => 'out_of_order'])->assertStatus(422);
    $this->patchJson(HFD_API."/bookings/$id/status", ['status' => 'cancelled'])->assertStatus(422);
    expect(hfdFree('2026-12-31', '2027-01-01'))->toBe(1);

    hfdDo($id, 'check-out', ['total' => 200, 'paid_total' => 50, 'paid_amount' => 151, 'paid_method' => 'card'])->assertJsonValidationErrors('paid_amount');
    hfdDo($id, 'check-out', ['total' => 200, 'paid_total' => 50, 'paid_amount' => 150])->assertJsonValidationErrors('paid_method');
    hfdDo($id, 'check-out', ['total' => 190, 'paid_total' => 50])->assertJsonValidationErrors('total');
    hfdDo($id, 'check-out', ['total' => 200, 'paid_total' => 50, 'paid_amount' => 150, 'paid_method' => 'card'])->assertOk()
        ->assertJsonPath('data.status', 'checked_out')->assertJsonPath('data.until', '2026-12-30');
    $room = $this->getJson(HFD_API.'/rooms')->json('data.0');
    expect([$room['is_occupied'], $room['condition']])->toBe([false, 'dirty'])
        ->and(hfdFree('2026-12-31', '2027-01-01'))->toBe(2) // left early: the night is free again
        ->and($this->getJson(HFD_API.'/bookings?view=past')->json('data.*.id'))->toBe([$id]);
    hfdDo($id, 'check-out', ['total' => 200, 'paid_total' => 200])->assertJsonValidationErrors('status');
});

it('checks the rooms given at check-in', function () {
    $id = hfdBook(rooms: 2);
    DB::table('hotel_rooms')->where('id', 2)->update(['condition' => 'dirty']);
    DB::table('hotel_rooms')->insert(['id' => 9, 'business_id' => 4, 'name' => '1', 'room_type_id' => 9]);

    foreach ([[1], [1, 1], [1, 3], [1, 9], [1, 2]] as $rooms) { // too few, twice, wrong type, other hotel, dirty
        hfdDo($id, 'check-in', ['rooms' => $rooms])->assertStatus(422);
    }
    expect(DB::table('hotel_stays')->count())->toBe(0);
    $this->patchJson(HFD_API.'/rooms/2/status', ['condition' => 'clean'])->assertOk();
    hfdDo($id, 'check-in', ['rooms' => [1, 2]])->assertOk();

    $later = hfdBook(['check_in' => '2027-01-05', 'check_out' => '2027-01-07']);
    hfdDo($later, 'check-in', ['rooms' => [1]])->assertJsonValidationErrors('status');
});

it('undoes a check-in on the same day only', function () {
    $id = hfdBook();
    hfdDo($id, 'check-in', ['rooms' => [1]])->assertOk();
    hfdDo($id, 'undo-check-in')->assertOk()->assertJsonPath('data.status', 'confirmed')->assertJsonPath('data.stays', []);
    hfdDo($id, 'check-in', ['rooms' => [1]])->assertOk();
    $this->travelTo('2026-12-31 08:00:00');
    hfdDo($id, 'undo-check-in')->assertStatus(422);
});

it('moves a guest and counts the room really used', function () {
    $id = hfdBook();
    $stay = hfdDo($id, 'check-in', ['rooms' => [1]])->json('data.stays.0.id');
    $move = fn (int $room) => $this->postJson(HFD_API."/stays/$stay/move", ['room_id' => $room]);

    $move(1)->assertStatus(422); // the same room
    $move(3)->assertOk()->assertJsonPath('data.stays.0.room_name', '201')->assertJsonPath('data.total', 200);
    expect(DB::table('hotel_rooms')->where('id', 1)->value('condition'))->toBe('dirty')
        ->and(hfdFree('2026-12-30', '2027-01-01', 1))->toBe(2)->and(hfdFree('2026-12-30', '2027-01-01', 2))->toBe(0);

    // The only family room is booked for tomorrow night: a guest cannot be moved into it
    $move(2)->assertOk();
    DB::table('hotel_rooms')->update(['condition' => 'clean']);
    hfdBook(['check_in' => '2026-12-31', 'lines' => [['room_type_id' => 2, 'rooms' => 1, 'guests' => 1]]]);
    $move(3)->assertJsonValidationErrors('lines');
});

it('changes the departure date and its price', function () {
    $id = hfdBook(['package_id' => 1, 'total' => 220]);
    hfdDo($id, 'check-in', ['rooms' => [1]])->assertOk();
    DB::table('hotel_room_types')->where('id', 1)->update(['price_per_night' => 130]);
    $url = HFD_API."/bookings/$id/departure";

    // One more night: 130 at the new price + 10 breakfast. The first two keep theirs.
    expect($this->getJson("$url?check_out=2027-01-02")->assertOk()->json('data.total'))->toEqual(360);
    $this->putJson($url, ['check_out' => '2027-01-02', 'total' => 350])->assertJsonValidationErrors('total');
    $this->putJson($url, ['check_out' => '2027-01-02', 'total' => 360])->assertOk()->assertJsonPath('data.check_out', '2027-01-02');
    // One night of three
    $this->putJson($url, ['check_out' => '2026-12-31', 'total' => 120])->assertOk();
    $this->getJson("$url?check_out=2026-12-30")->assertJsonValidationErrors('check_out');

    hfdBook(['check_in' => '2027-01-02', 'check_out' => '2027-01-03', 'total' => 260], 2);
    $this->getJson("$url?check_out=2027-01-02")->assertOk();
    $this->getJson("$url?check_out=2027-01-03")->assertJsonValidationErrors('lines');
});

it('keeps the room of a guest who stays too long', function () {
    $id = hfdBook();
    hfdDo($id, 'check-in', ['rooms' => [1]])->assertOk();
    $this->travelTo('2027-01-03 08:00:00');
    expect(hfdFree('2027-01-03', '2027-01-04'))->toBe(1)->and(hfdFree('2027-01-04', '2027-01-05'))->toBe(2);
    $cal = $this->getJson(HFD_API.'/calendar?from=2027-01-03&days=2')->json('data');
    expect($cal['bookings'][0]['until'])->toBe('2027-01-04')->and($cal['types'][0]['free'])->toBe([1, 2]);
    // The two extra nights and tonight are charged
    expect($this->getJson(HFD_API."/bookings/$id/departure?check_out=2027-01-04")->json('data.total'))->toEqual(500);
});

it('needs the front desk permission and lets it book walk-in guests only', function () {
    $id = hfdBook();
    $staff = fn (array $p) => DB::table('business_members')->updateOrInsert(['user_id' => 8], ['business_id' => 3, 'role' => 'staff', 'status' => 'active', 'permissions' => json_encode($p)]);
    $staff(['hotel_bookings', 'hotel_rooms']);
    hfdActAs(8);
    $this->getJson(HFD_API.'/front-desk')->assertForbidden();
    hfdDo($id, 'check-in', ['rooms' => [1]])->assertForbidden();

    $staff(['hotel_front_desk']);
    $this->getJson(HFD_API.'/front-desk/rooms')->assertOk();
    hfdBook();
    $this->postJson(HFD_API.'/bookings', ['check_in' => '2026-12-31', 'check_out' => '2027-01-01', 'total' => 100,
        'lines' => [['room_type_id' => 1, 'rooms' => 1, 'guests' => 1]], 'guest' => ['name' => 'A']])->assertForbidden();
    $this->getJson(HFD_API.'/bookings')->assertForbidden();

    $stay = hfdDo($id, 'check-in', ['rooms' => [1]])->assertOk()->json('data.stays.0.id');
    hfdActAs(2);
    $this->withHeader('X-Business-Id', '4');
    hfdDo($id, 'check-out', ['total' => 200, 'paid_total' => 0])->assertNotFound();
    $this->postJson(HFD_API."/stays/$stay/move", ['room_id' => 2])->assertNotFound();
});

it('shows the hotel right now in the overview', function () {
    foreach (['2026_12_31_170000_add_kind_to_hotel_charge_items', '2026_12_31_180000_create_hotel_guest_requests_table', '2027_01_01_110000_add_item_to_hotel_guest_requests', '2026_12_30_190000_create_hotel_room_problems_table'] as $file) {
        (require base_path("Modules/Hotel/database/migrations/$file.php"))->up();
    }
    $overview = fn () => $this->getJson(HFD_API.'/overview?today=2026-12-30')->assertOk()->json('data');
    expect($overview()['guests'])->toBe(['people' => 0, 'bookings' => 0])->and($overview()['desk']['guests'])->toBe([]);

    // Two doubles with 3 guests: nobody knows who sleeps where. The family room is its own booking.
    $group = hfdBook(['lines' => [['room_type_id' => 1, 'rooms' => 2, 'guests' => 3]], 'total' => 400, 'guest' => ['name' => 'Nimal', 'phone' => '0771234567', 'email' => 'nimal@example.com']], 2);
    $family = hfdBook(['lines' => [['room_type_id' => 2, 'rooms' => 1, 'guests' => 4]], 'total' => 400, 'guest' => ['name' => 'Kamal']]);
    expect($overview()['moves'])->toMatchArray(['check_in' => 2, 'check_out' => 0, 'leaving' => []])
        ->and(array_column($overview()['moves']['arriving'], 'name'))->toBe(['Kamal', 'Nimal'])
        ->and($overview()['moves']['arriving'][1]['rooms'])->toBe('2 x Double');
    hfdDo($group, 'check-in', ['rooms' => [1, 2]])->assertOk();

    $data = $overview();
    expect($data['rooms'])->toBe(['total' => 3, 'occupied' => 2, 'free' => 1, 'ready' => 1, 'out_of_order' => 0])
        ->and($data['guests'])->toBe(['people' => 3, 'bookings' => 1])
        ->and($data['moves']['leaving'][0]['rooms'])->toBe('Room 101, 102')
        ->and((float) $data['desk']['to_pay'])->toBe(400.0)
        ->and($data['desk']['guests'][0])->toMatchArray(['name' => 'Nimal', 'email' => 'nimal@example.com', 'phone' => '0771234567', 'guests' => 3,
            'rooms' => [['room_id' => 1, 'name' => '101', 'guests' => null], ['room_id' => 2, 'name' => '102', 'guests' => null]]])
        ->and(array_column($data['desk']['rooms'], 'booking_id'))->toBe([$group, $group, null]);

    hfdDo($family, 'check-in', ['rooms' => [3]])->assertOk();
    expect(collect($overview()['desk']['guests'])->firstWhere('name', 'Kamal')['rooms'][0]['guests'])->toBe(4);

    // Staff only get the parts they may open: no names for cleaners
    DB::table('business_members')->insert(['user_id' => 7, 'business_id' => 3, 'role' => 'staff', 'status' => 'active', 'permissions' => json_encode(['hotel_housekeeping'])]);
    hfdActAs(7);
    expect(array_keys($overview()))->toBe(['rooms', 'guests', 'housekeeping']);
    DB::table('business_members')->where('user_id', 7)->update(['permissions' => json_encode(['hotel_bookings'])]);
    expect(array_keys($overview()))->toBe(['rooms', 'guests', 'moves']);
    DB::table('business_members')->where('user_id', 7)->update(['permissions' => json_encode(['hotel_reports'])]);
    $this->getJson(HFD_API.'/overview')->assertForbidden();
});
