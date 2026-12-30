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
        'Hotel/database/migrations/2026_12_30_130000_create_hotel_stays_table.php',
        'Hotel/database/migrations/2026_12_30_140000_create_hotel_bill_tables.php',
        'Hotel/database/migrations/2026_12_30_150000_create_hotel_payments_table.php',
        'Hotel/database/migrations/2026_12_30_160000_add_service_charge_and_tax_to_hotel_bookings.php',
        'Hotel/database/migrations/2026_12_30_170000_create_hotel_restaurant_bills_table.php',
        'Hotel/database/migrations/2026_12_30_180000_create_hotel_cleanings_table.php',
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
