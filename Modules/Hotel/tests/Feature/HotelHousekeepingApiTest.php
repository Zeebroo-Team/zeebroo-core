<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Pos\Http\Middleware\EnsureFeatureInPlan;
use Modules\Pos\Http\Middleware\EnsureSubscriptionSettled;

require_once __DIR__.'/../Support/pos_tables.php';

const HHK_API = '/api/v1/pos/hotel';

beforeEach(function () {
    $this->travelTo('2026-12-30 08:00:00');
    Schema::create('users', function (Blueprint $t) {
        $t->id();
        $t->string('name');
        $t->timestamps();
        $t->softDeletes();
    });
    Schema::create('businesses', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('user_id');
        $t->string('name');
        $t->json('settings')->nullable();
        $t->timestamps();
    });
    Schema::create('hr_employees', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('user_id')->nullable();
        $t->unsignedBigInteger('business_id');
        $t->string('full_name')->nullable();
        $t->timestamps();
        $t->softDeletes();
    });
    Schema::create('business_members', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('user_id')->nullable();
        $t->unsignedBigInteger('business_id');
        $t->string('role')->nullable();
        $t->json('permissions')->nullable();
        $t->string('status')->nullable();
        $t->timestamp('deactivated_at')->nullable();
        $t->timestamps();
        $t->softDeletes();
    });
    hotelPosTables();
    foreach ([
        'Hotel/database/migrations/2026_12_30_100000_create_hotel_rooms_table.php',
        'Hotel/database/migrations/2026_12_30_110000_add_hotel_room_types_and_rates.php',
        'Pos/database/migrations/2026_06_02_100000_create_pos_customers_table.php',
        'Pos/database/migrations/2026_12_30_115000_add_id_number_to_pos_customers_table.php',
        'Pos/database/migrations/2026_11_05_100000_add_normalized_phone_to_pos_customers_table.php',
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
        'Hotel/database/migrations/2026_12_30_140000_create_hotel_bill_tables.php',
        'Hotel/database/migrations/2027_01_01_100000_add_stock_to_hotel_charge_items.php',
        'Hotel/database/migrations/2027_01_01_120000_add_cost_to_hotel_stock.php',
        'Hotel/database/migrations/2026_12_30_150000_create_hotel_payments_table.php',
        'Hotel/database/migrations/2026_12_31_150000_add_currency_to_hotel_payments.php',
        'Hotel/database/migrations/2026_12_31_160000_add_change_to_hotel_payments.php',
        'Hotel/database/migrations/2026_12_30_160000_add_service_charge_and_tax_to_hotel_bookings.php',
        'Hotel/database/migrations/2026_12_30_170000_create_hotel_restaurant_bills_table.php',
        'Hotel/database/migrations/2026_12_30_180000_create_hotel_cleanings_table.php',
        'Hotel/database/migrations/2026_12_30_190000_create_hotel_room_problems_table.php',
        'Hotel/database/migrations/2026_12_31_170000_add_kind_to_hotel_charge_items.php',
        'Hotel/database/migrations/2026_12_31_180000_create_hotel_guest_requests_table.php',
        'Hotel/database/migrations/2027_01_01_110000_add_item_to_hotel_guest_requests.php',
        'Hotel/database/migrations/2026_12_31_220000_add_guest_page_to_hotel_guest_requests.php',
        'Hotel/database/migrations/2026_12_31_230000_add_food_to_hotel_guest_requests.php',
        'Hotel/database/migrations/2026_12_31_240000_add_tour_to_hotel_guest_requests.php',
    ] as $file) {
        (require base_path("Modules/$file"))->up();
    }

    DB::table('users')->insert([['id' => 1, 'name' => 'Owner'], ['id' => 2, 'name' => 'Other'], ['id' => 5, 'name' => 'Kamal'], ['id' => 6, 'name' => 'Old Staff']]);
    DB::table('businesses')->insert([['id' => 3, 'user_id' => 1, 'name' => 'Sea View'], ['id' => 4, 'user_id' => 2, 'name' => 'Hill Top']]);
    DB::table('hr_employees')->insert([['business_id' => 3, 'full_name' => 'Sunil'], ['business_id' => 3, 'full_name' => 'kamal'], ['business_id' => 4, 'full_name' => 'Hidden']]);
    DB::table('business_members')->insert([
        ['user_id' => 5, 'business_id' => 3, 'role' => 'cashier', 'permissions' => json_encode(['hotel_housekeeping']), 'status' => 'active', 'deactivated_at' => null],
        ['user_id' => 6, 'business_id' => 3, 'role' => 'cashier', 'permissions' => json_encode(['hotel_front_desk']), 'status' => 'active', 'deactivated_at' => '2026-12-01 00:00:00'],
    ]);
    DB::table('hotel_room_types')->insert([
        ['id' => 1, 'business_id' => 3, 'name' => 'Double', 'max_guests' => 2, 'price_per_night' => 100],
        ['id' => 2, 'business_id' => 3, 'name' => 'Family', 'max_guests' => 4, 'price_per_night' => 200],
    ]);
    DB::table('hotel_rooms')->insert([
        ['id' => 1, 'business_id' => 3, 'name' => '101', 'room_type_id' => 1, 'condition' => 'clean'],
        ['id' => 2, 'business_id' => 3, 'name' => '102', 'room_type_id' => 1, 'condition' => 'dirty'],
        ['id' => 3, 'business_id' => 3, 'name' => '201', 'room_type_id' => 2, 'condition' => 'dirty'],
        ['id' => 4, 'business_id' => 3, 'name' => '202', 'room_type_id' => 2, 'condition' => 'out_of_order'],
        ['id' => 9, 'business_id' => 4, 'name' => '1', 'room_type_id' => null, 'condition' => 'dirty'],
    ]);
    $this->withoutMiddleware([EnsureSubscriptionSettled::class, EnsureFeatureInPlan::class]);
    $this->withHeader('X-Business-Id', '3');
    hhkActAs(1);
});

function hhkActAs(int $id): void
{
    test()->actingAs(User::findOrFail($id), 'sanctum');
}

function hhkBook(string $in, string $out, int $type = 1): int
{
    return test()->postJson(HHK_API.'/bookings', ['check_in' => $in, 'check_out' => $out, 'total' => 100 * $type * (strtotime($out) - strtotime($in)) / 86400,
        'lines' => [['room_type_id' => $type, 'rooms' => 1, 'guests' => 1]], 'guest' => ['name' => 'Nimal']])->assertCreated()->json('data.id');
}

/** room name => group, or another field */
function hhkList(string $field = 'group'): array
{
    return collect(test()->getJson(HHK_API.'/housekeeping')->assertOk()->json('data.rooms'))->pluck($field, 'name')->all();
}

function hhkDo(int $room, string $what)
{
    return test()->postJson(HHK_API."/housekeeping/$room/$what");
}

it('puts rooms in the right group', function () {
    expect(hhkList())->toBe(['102' => 'to_clean', '201' => 'to_clean']);

    // 101 is clean, so one arriving double needs nothing; the second one does. The family room is needed at once
    hhkBook('2026-12-30', '2027-01-02');
    expect(hhkList()['102'])->toBe('to_clean');
    hhkBook('2026-12-30', '2026-12-31');
    hhkBook('2026-12-31', '2027-01-01', 2);
    expect(hhkList())->toBe(['102' => 'first', '201' => 'to_clean'])->and(hhkList('reason')['102'])->toBe('Guest arriving today');
    $this->travelTo('2026-12-31 08:00:00');
    expect(hhkList()['201'])->toBe('first');
});

it('lists guests who stay another night until the room is done', function () {
    $id = hhkBook('2026-12-30', '2027-01-02');
    $this->postJson(HHK_API."/bookings/$id/check-in", ['rooms' => [1]])->assertOk();
    expect(hhkList())->not->toHaveKey('101'); // came today

    $this->travelTo('2026-12-31 08:00:00');
    expect(hhkList()['101'])->toBe('daily');
    $this->postJson(HHK_API.'/housekeeping/assign', ['rooms' => [1], 'staff' => 'Sunil'])->assertOk();
    hhkDo(1, 'finish')->assertOk();
    expect(hhkList()['101'])->toBe('done')->and(hhkList('staff')['101'])->toBe('Sunil');
    hhkDo(1, 'undo')->assertOk();
    expect(hhkList()['101'])->toBe('daily')->and(DB::table('hotel_rooms')->find(1)->condition)->toBe('clean');

    // Given to Sunil but not done: tomorrow it starts again with nobody
    $this->travelTo('2027-01-01 08:00:00');
    expect(hhkList()['101'])->toBe('daily')->and(hhkList('staff')['101'])->toBeNull();
    $this->postJson(HHK_API.'/housekeeping/assign', ['rooms' => [1], 'staff' => 'Kamal'])->assertOk();
    expect(DB::table('hotel_cleanings')->count())->toBe(1);

    $this->putJson(HHK_API.'/housekeeping/settings', ['daily' => false])->assertOk()->assertJsonPath('data.daily', false);
    expect(hhkList())->not->toHaveKey('101');
    $this->putJson(HHK_API.'/housekeeping/settings', ['daily' => true])->assertOk();

    // The guest leaves early: Kamal keeps the room, now as a dirty one
    $this->postJson(HHK_API."/bookings/$id/check-out", ['total' => 300, 'paid_total' => 0, 'paid_amount' => 300, 'paid_method' => 'cash'])->assertOk();
    expect(hhkList()['101'])->toBe('to_clean')->and(hhkList('reason')['101'])->toBe('Checked out today')->and(hhkList('staff')['101'])->toBe('Kamal');
    hhkDo(1, 'finish')->assertOk();
    expect(DB::table('hotel_cleanings')->where('room_id', 1)->get(['kind', 'staff_name', 'done_by'])->map(fn ($r) => (array) $r)->all())
        ->toBe([['kind' => 'dirty', 'staff_name' => 'Kamal', 'done_by' => 'Owner']]);
});

it('gives rooms to a cleaner, starts, finishes and undoes', function () {
    $this->postJson(HHK_API.'/housekeeping/assign', ['rooms' => [1, 2, 3, 9], 'staff' => 'Sunil'])->assertOk();
    expect(hhkList('staff'))->toBe(['102' => 'Sunil', '201' => 'Sunil'])->and(DB::table('hotel_cleanings')->count())->toBe(2);
    $this->postJson(HHK_API.'/housekeeping/assign', ['rooms' => [3], 'staff' => null])->assertOk();
    expect(hhkList('staff')['201'])->toBeNull();
    $this->postJson(HHK_API.'/housekeeping/assign', ['rooms' => [1], 'staff' => 'Sunil'])->assertStatus(422); // clean

    hhkActAs(5);
    hhkDo(3, 'start')->assertOk(); // nobody had it
    hhkDo(3, 'start')->assertStatus(422);
    expect(hhkList('staff')['201'])->toBe('Kamal')->and(hhkList('started_at')['201'])->not->toBeNull();

    hhkActAs(1);
    $desk = fn () => collect($this->getJson(HHK_API.'/front-desk/rooms')->assertOk()->json('data'))->pluck('cleaning_by', 'name')->all();
    expect($desk())->toMatchArray(['102' => null, '201' => 'Kamal']);
    hhkDo(3, 'finish')->assertOk();
    hhkDo(3, 'finish')->assertOk(); // two devices
    expect(DB::table('hotel_rooms')->find(3)->condition)->toBe('clean')->and($desk()['201'])->toBeNull()
        ->and(hhkList()['201'])->toBe('done')->and(DB::table('hotel_cleanings')->where('room_id', 3)->count())->toBe(1);

    hhkDo(3, 'undo')->assertOk();
    expect(hhkList()['201'])->toBe('to_clean')->and(DB::table('hotel_rooms')->find(3)->condition)->toBe('dirty');

    // Not after a guest moved in
    hhkDo(3, 'finish')->assertOk();
    $id = hhkBook('2026-12-30', '2026-12-31', 2);
    $this->postJson(HHK_API."/bookings/$id/check-in", ['rooms' => [3]])->assertOk();
    hhkDo(3, 'undo')->assertStatus(422);
    hhkDo(4, 'finish')->assertStatus(422); // out of order
});

it('records a room marked clean at the front desk and forgets rooms that are out of order', function () {
    $this->patchJson(HHK_API.'/rooms/2/status', ['condition' => 'clean'])->assertOk();
    expect(hhkList()['102'])->toBe('done')->and(hhkList('staff')['102'])->toBe('Owner');

    hhkDo(3, 'start')->assertOk();
    $this->patchJson(HHK_API.'/rooms/3/status', ['condition' => 'out_of_order'])->assertOk();
    $this->patchJson(HHK_API.'/rooms/3/status', ['condition' => 'clean'])->assertOk();
    $this->patchJson(HHK_API.'/rooms/3/status', ['condition' => 'dirty'])->assertOk();
    expect(hhkList('staff')['201'])->toBeNull()->and(DB::table('hotel_cleanings')->where('room_id', 3)->count())->toBe(0);
});

it('lets a cleaner see only this list', function () {
    $id = hhkBook('2026-12-30', '2027-01-02');
    $this->postJson(HHK_API."/bookings/$id/check-in", ['rooms' => [1]])->assertOk();
    $this->travelTo('2026-12-31 08:00:00');
    hhkActAs(5);
    $res = $this->getJson(HHK_API.'/housekeeping')->assertOk();
    expect($res->getContent())->not->toContain('Nimal')->not->toContain('price')
        ->and($res->json('data.me'))->toBe('Kamal')
        ->and(array_map('mb_strtolower', $res->json('data.staff')))->toBe(['kamal', 'owner', 'sunil']);
    foreach (['/rooms', '/front-desk', '/front-desk/rooms', '/bookings'] as $url) {
        $this->getJson(HHK_API.$url)->assertForbidden();
    }
    $this->putJson(HHK_API.'/housekeeping/settings', ['daily' => false])->assertForbidden();
    $this->patchJson(HHK_API.'/rooms/2/status', ['condition' => 'clean'])->assertForbidden();
    hhkDo(9, 'finish')->assertNotFound(); // another business
});

it('reports a problem, blocks the room and brings it back', function () {
    $url = HHK_API.'/housekeeping/problems';
    hhkActAs(5);
    $this->postJson($url, ['room_id' => 1, 'note' => ' '])->assertJsonValidationErrors('note');
    $this->postJson($url, ['room_id' => 9, 'note' => 'Not mine'])->assertNotFound();
    $this->postJson($url, ['room_id' => 2, 'note' => 'Tap leaks'])->assertOk()->assertJsonPath('data.open.0.reported_by', 'Kamal');
    expect(hhkList('problems')['102'])->toBe(['Tap leaks'])->and(DB::table('hotel_rooms')->find(2)->condition)->toBe('dirty');

    $open = $this->postJson($url, ['room_id' => 1, 'note' => 'No water', 'out_of_order' => true])->assertOk()->json('data.open');
    expect(array_column($open, 'note'))->toBe(['Tap leaks', 'No water'])->and($open[1]['is_out_of_order'])->toBeTrue()
        ->and($this->getJson(HHK_API.'/housekeeping')->json('data.open_problems'))->toBe(2);

    // Not out of order: no question. Out of order: the room needs a new state
    $this->postJson("$url/{$open[0]['id']}/fix", ['fix_note' => 'New washer'])->assertOk()->assertJsonPath('data.fixed.0.fix_note', 'New washer');
    expect(DB::table('hotel_rooms')->find(2)->condition)->toBe('dirty');
    $this->postJson("$url/{$open[0]['id']}/fix")->assertStatus(422);
    $this->postJson("$url/{$open[1]['id']}/fix")->assertStatus(422);
    $this->postJson("$url/{$open[1]['id']}/fix", ['condition' => 'dirty'])->assertOk()->assertJsonCount(0, 'data.open');
    expect(hhkList()['101'])->toBe('to_clean');
    $this->postJson("$url/{$open[1]['id']}/reopen")->assertOk()->assertJsonPath('data.open.0.fixed_by', null);

    // A guest is in the room: nothing is saved when it cannot be blocked
    hhkActAs(1);
    hhkDo(1, 'finish')->assertOk();
    $id = hhkBook('2026-12-30', '2026-12-31');
    $this->postJson(HHK_API."/bookings/$id/check-in", ['rooms' => [1]])->assertOk();
    $this->postJson($url, ['room_id' => 1, 'note' => 'TV broken', 'out_of_order' => true])->assertStatus(422);
    expect(DB::table('hotel_room_problems')->count())->toBe(2);
    expect($this->postJson($url, ['room_id' => 1, 'note' => 'TV broken'])->assertOk()->getContent())->not->toContain('Nimal');

    DB::table('hotel_room_problems')->insert(['id' => 90, 'business_id' => 4, 'room_id' => 9, 'room_name' => '1', 'note' => 'Secret']);
    $this->postJson("$url/90/fix")->assertNotFound();
    expect($this->getJson($url)->getContent())->not->toContain('Secret');
});

it('shows who cleaned what, for the person who manages the rooms', function () {
    $line = fn (string $room, string $kind, string $day, ?string $staff, ?int $minutes, int $business = 3) => ['business_id' => $business, 'room_name' => $room, 'kind' => $kind,
        'day' => $day, 'staff_name' => $staff, 'started_at' => $minutes === null ? null : "$day 08:00:00", 'done_at' => date('Y-m-d H:i:s', strtotime("$day 08:00:00") + ($minutes ?? 0) * 60), 'done_by' => 'Owner'];
    DB::table('hotel_cleanings')->insert([
        $line('101', 'dirty', '2026-12-01', 'Kamal', 30), $line('102', 'daily', '2026-12-02', 'kamal', 20), $line('103', 'daily', '2026-12-03', 'Kamal', 900),
        $line('101', 'dirty', '2026-12-03', 'Sunil', null), $line('101', 'dirty', '2026-11-30', 'Sunil', 10), $line('1', 'dirty', '2026-12-02', 'Hidden', 10, 4),
    ]);
    DB::table('hotel_cleanings')->insert(['done_at' => null] + $line('104', 'dirty', '2026-12-02', 'Kamal', 5));

    $get = fn (string $q = '') => $this->getJson(HHK_API."/housekeeping/history?from=2026-12-01&to=2026-12-31&q=$q");
    $res = $get()->assertOk();
    expect($res->json('data.*.day'))->toBe(['2026-12-03', '2026-12-03', '2026-12-02', '2026-12-01'])->and($res->json('data.0.minutes'))->toBe(900)
        ->and($res->json('meta.cleaners'))->toBe([
            ['name' => 'Kamal', 'rooms' => 3, 'dirty' => 1, 'daily' => 2, 'minutes' => 25],
            ['name' => 'Sunil', 'rooms' => 1, 'dirty' => 1, 'daily' => 0, 'minutes' => null],
        ]);
    expect($get('sun')->json('meta.total'))->toBe(1)->and($get('101')->json('meta.total'))->toBe(2);
    $this->getJson(HHK_API.'/housekeeping/history?from=2024-01-01&to=2026-12-31')->assertStatus(422);
    hhkActAs(5);
    $get()->assertForbidden();
});

it('counts what is waiting, for the red numbers on the tabs', function () {
    $alerts = fn () => $this->getJson(HHK_API.'/alerts')->assertOk()->json('data');
    $booking = fn (string $status, string $in, string $out, int $business = 3) => ['business_id' => $business, 'number' => random_int(1, 999999), 'status' => $status,
        'check_in' => $in, 'check_out' => $out, 'guest_name' => 'Nimal', 'total' => 100];
    DB::table('hotel_bookings')->insert([
        $booking('confirmed', '2026-12-30', '2027-01-01'), $booking('confirmed', '2026-12-29', '2026-12-31'), $booking('confirmed', '2026-12-29', '2026-12-30'), // today, late, late and leaves today
        $booking('confirmed', '2026-12-20', '2026-12-22'), $booking('confirmed', '2026-12-31', '2027-01-02'), // long over, tomorrow
        $booking('checked_in', '2026-12-28', '2026-12-30'), $booking('checked_in', '2026-12-27', '2026-12-29'), $booking('checked_in', '2026-12-29', '2027-01-02'),
        $booking('cancelled', '2026-12-29', '2026-12-31'), $booking('confirmed', '2026-12-29', '2026-12-31', 4),
    ]);
    DB::table('hotel_room_problems')->insert([
        ['business_id' => 3, 'room_id' => 1, 'room_name' => '101', 'note' => 'Tap leaks', 'fixed_at' => null], ['business_id' => 3, 'room_id' => 1, 'room_name' => '101', 'note' => 'Lamp', 'fixed_at' => '2026-12-29 10:00:00'],
        ['business_id' => 4, 'room_id' => 9, 'room_name' => '1', 'note' => 'Door', 'fixed_at' => null],
    ]);
    expect($alerts())->toBe(['desk' => ['check_in' => 2, 'check_out' => 2], 'bookings' => ['late' => 2], 'housekeeping' => ['to_clean' => 2, 'problems' => 1], 'requests' => ['waiting' => 0]]);
    expect($this->getJson(HHK_API.'/front-desk')->json('data.arrivals'))->toHaveCount(2);

    hhkDo(2, 'finish')->assertOk();
    expect($alerts()['housekeeping']['to_clean'])->toBe(1);

    hhkActAs(5); // only housekeeping
    expect($alerts())->toBe(['housekeeping' => ['to_clean' => 1, 'problems' => 1]]);
    DB::table('business_members')->where('user_id', 5)->update(['permissions' => json_encode(['hotel_rooms'])]);
    $this->getJson(HHK_API.'/alerts')->assertForbidden();
});

it('shows fixed problems page by page', function () {
    foreach (range(1, 121) as $n) {
        DB::table('hotel_room_problems')->insert(['business_id' => 3, 'room_id' => 1, 'room_name' => '101', 'note' => "Problem $n", 'fixed_at' => now()->subMinutes(200 - $n)]);
    }
    $url = HHK_API.'/housekeeping/problems';
    $last = $this->getJson("$url?per_page=20&page=7")->assertOk()->json('data');
    expect(array_column($last['fixed'], 'note'))->toBe(['Problem 1'])->and($last['fixed_meta'])->toBe(['total' => 121, 'current_page' => 7, 'last_page' => 7, 'per_page' => 20]);

    // Open again: page 7 is gone, so the answer is page 6
    $after = $this->postJson("$url/{$last['fixed'][0]['id']}/reopen", ['per_page' => 20, 'page' => 7])->assertOk()->json('data');
    expect($after['fixed_meta']['current_page'])->toBe(6)->and($after['fixed'])->toHaveCount(20)->and($after['open'])->toHaveCount(1);
    expect($this->getJson($url)->json('data.fixed'))->toHaveCount(100); // an older app
});
