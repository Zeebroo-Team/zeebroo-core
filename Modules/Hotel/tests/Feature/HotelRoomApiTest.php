<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Pos\Http\Middleware\EnsureFeatureInPlan;
use Modules\Pos\Http\Middleware\EnsureSubscriptionSettled;

require_once __DIR__.'/../Support/pos_tables.php';

const HTL_API = '/api/v1/pos/hotel';
const HTL_ROOMS = HTL_API.'/rooms';

beforeEach(function () {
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
    (require base_path('Modules/Hotel/database/migrations/2026_12_30_100000_create_hotel_rooms_table.php'))->up();
    htlRatesMigration()->up();
    (require base_path('Modules/Pos/database/migrations/2026_06_02_100000_create_pos_customers_table.php'))->up();
    (require base_path('Modules/Hotel/database/migrations/2026_12_30_120000_create_hotel_bookings_tables.php'))->up();
    (require base_path('Modules/Hotel/database/migrations/2026_12_30_220000_create_hotel_special_prices_table.php'))->up();
    (require base_path('Modules/Hotel/database/migrations/2026_12_30_230000_create_hotel_tours_tables.php'))->up();
    htlStaysMigration()->up();
    (require base_path('Modules/Hotel/database/migrations/2026_12_30_180000_create_hotel_cleanings_table.php'))->up();
    (require base_path('Modules/Hotel/database/migrations/2026_12_30_140000_create_hotel_bill_tables.php'))->up();
    (require base_path('Modules/Hotel/database/migrations/2026_12_31_170000_add_kind_to_hotel_charge_items.php'))->up();
    (require base_path('Modules/Hotel/database/migrations/2026_12_31_180000_create_hotel_guest_requests_table.php'))->up();
    (require base_path('Modules/Hotel/database/migrations/2027_01_01_100000_add_stock_to_hotel_charge_items.php'))->up();
    (require base_path('Modules/Hotel/database/migrations/2027_01_01_120000_add_cost_to_hotel_stock.php'))->up();
    (require base_path('Modules/Hotel/database/migrations/2027_01_01_110000_add_item_to_hotel_guest_requests.php'))->up();
    hotelPosTables();
    (require base_path('Modules/Hotel/database/migrations/2026_12_30_150000_create_hotel_payments_table.php'))->up();
    (require base_path('Modules/Hotel/database/migrations/2026_12_30_160000_add_service_charge_and_tax_to_hotel_bookings.php'))->up();
    (require base_path('Modules/Hotel/database/migrations/2026_12_31_190000_add_extra_guest_price_to_hotel.php'))->up();
    (require base_path('Modules/Hotel/database/migrations/2026_12_31_200000_add_rooms_added_during_a_hotel_stay.php'))->up();

    DB::table('businesses')->insert([
        ['id' => 3, 'user_id' => 1, 'name' => 'Sea View'],
        ['id' => 4, 'user_id' => 2, 'name' => 'Hill Top'],
    ]);
    DB::table('hotel_room_types')->insert([
        ['id' => 1, 'business_id' => 3, 'name' => 'Double', 'price_per_night' => 12000],
        ['id' => 2, 'business_id' => 3, 'name' => 'Suite', 'price_per_night' => 30000],
        ['id' => 9, 'business_id' => 4, 'name' => 'Double', 'price_per_night' => 5000],
    ]);
    // Billing and packages have their own tables and tests
    $this->withoutMiddleware([EnsureSubscriptionSettled::class, EnsureFeatureInPlan::class]);
    $this->withHeader('X-Business-Id', '3');
    htlActAs(1);
});

function htlActAs(int $id): void
{
    $user = new User();
    $user->id = $id;
    test()->actingAs($user, 'sanctum');
}

function htlRatesMigration(): object
{
    return require base_path('Modules/Hotel/database/migrations/2026_12_30_110000_add_hotel_room_types_and_rates.php');
}

function htlStaysMigration(): object
{
    return require base_path('Modules/Hotel/database/migrations/2026_12_30_130000_create_hotel_stays_table.php');
}

function htlRoom(array $over = []): array
{
    return $over + ['name' => '101', 'room_type_id' => 1, 'floor' => '1', 'notes' => null];
}

function htlSeason(array $over = []): array
{
    return $over + ['name' => 'December', 'start_date' => '2026-12-15', 'end_date' => '2027-01-05',
        'prices' => [['room_type_id' => 1, 'price_per_night' => 18000]]];
}

it('adds, lists, edits and deletes a room', function () {
    $id = $this->postJson(HTL_ROOMS, htlRoom())->assertCreated()
        ->assertJsonPath('data.condition', 'clean')->assertJsonPath('data.is_occupied', false)->json('data.id');
    $this->postJson(HTL_ROOMS, htlRoom(['name' => '20']))->assertCreated();

    expect($this->getJson(HTL_ROOMS)->assertOk()->json('data.*.name'))->toBe(['20', '101']);

    $this->putJson(HTL_ROOMS."/$id", htlRoom(['room_type_id' => 2]))->assertOk()->assertJsonPath('data.room_type_id', 2);
    $this->deleteJson(HTL_ROOMS."/$id")->assertOk();
    expect(DB::table('hotel_rooms')->pluck('name')->all())->toBe(['20']);
});

it('checks the room details', function () {
    $this->postJson(HTL_ROOMS, htlRoom())->assertCreated();
    $this->postJson(HTL_ROOMS, htlRoom())->assertJsonValidationErrors('name');
    // 9 is a type of another hotel
    $this->postJson(HTL_ROOMS, htlRoom(['name' => '102', 'room_type_id' => 9]))->assertJsonValidationErrors('room_type_id');
});

it('changes the housekeeping state of a room', function () {
    $id = $this->postJson(HTL_ROOMS, htlRoom())->json('data.id');
    $url = HTL_ROOMS."/$id/status";

    $this->patchJson($url, [])->assertStatus(422);
    $this->patchJson($url, ['condition' => 'gone'])->assertJsonValidationErrors('condition');
    $this->patchJson($url, ['condition' => 'out_of_order'])->assertOk()->assertJsonPath('data.condition', 'out_of_order');
    $this->patchJson($url, ['condition' => 'clean'])->assertOk()->assertJsonPath('data.is_occupied', false);
});

it('manages room types and keeps a type that has rooms', function () {
    $type = ['name' => 'Sea View', 'max_guests' => 3, 'price_per_night' => 20000.5];
    $id = $this->postJson(HTL_API.'/room-types', $type)->assertCreated()->assertJsonPath('data.price_per_night', 20000.5)->json('data.id');
    $this->postJson(HTL_API.'/room-types', $type)->assertJsonValidationErrors('name');
    $this->putJson(HTL_API."/room-types/$id", ['max_guests' => 0] + $type)->assertJsonValidationErrors('max_guests');
    $this->putJson(HTL_API."/room-types/$id", ['max_guests' => 4] + $type)->assertOk()->assertJsonPath('data.max_guests', 4);

    $this->postJson(HTL_ROOMS, htlRoom(['room_type_id' => $id]))->assertCreated();
    $this->deleteJson(HTL_API."/room-types/$id")->assertStatus(422);
    $this->deleteJson(HTL_API.'/room-types/2')->assertOk();
    expect($this->getJson(HTL_API.'/rates')->assertOk()->json('data.types.*.name'))->toBe(['Double', 'Sea View']);
});

it('saves seasonal prices and refuses overlapping seasons', function () {
    $url = HTL_API.'/seasons';
    $id = $this->postJson($url, htlSeason())->assertCreated()->assertJsonPath('data.end_date', '2027-01-05')->json('data.id');

    // Shares only the last night
    $this->postJson($url, htlSeason(['name' => 'January', 'start_date' => '2027-01-05', 'end_date' => '2027-01-20']))->assertJsonValidationErrors('start_date');
    $this->postJson($url, htlSeason(['name' => 'January', 'start_date' => '2027-01-06', 'end_date' => '2027-01-20']))->assertCreated();
    $this->postJson($url, htlSeason(['start_date' => '2027-03-02', 'end_date' => '2027-03-01']))->assertJsonValidationErrors('end_date');
    $this->postJson($url, htlSeason(['start_date' => '2027-03-01', 'end_date' => '2027-03-02', 'prices' => []]))->assertJsonValidationErrors('prices');

    // Its own dates are not a clash, and the prices are replaced
    $this->putJson("$url/$id", htlSeason(['prices' => [['room_type_id' => 2, 'price_per_night' => 40000]]]))->assertOk();
    expect($this->getJson(HTL_API.'/rates')->json('data.seasons.0.prices'))->toEqual([['room_type_id' => 2, 'price_per_night' => 40000]]);

    $this->deleteJson("$url/$id")->assertOk();
    expect(DB::table('hotel_season_prices')->count())->toBe(1);
});

it('manages packages', function () {
    $url = HTL_API.'/packages';
    $package = ['name' => 'Bed & Breakfast', 'price' => 1500, 'charge_per' => 'person'];
    $id = $this->postJson($url, $package)->assertCreated()->json('data.id');
    $this->postJson($url, $package)->assertJsonValidationErrors('name');
    $this->putJson("$url/$id", ['charge_per' => 'week'] + $package)->assertJsonValidationErrors('charge_per');
    $this->putJson("$url/$id", ['charge_per' => 'room'] + $package)->assertOk()->assertJsonPath('data.charge_per', 'room');
    $this->deleteJson("$url/$id")->assertOk();
    expect(DB::table('hotel_packages')->count())->toBe(0);
});

it('keeps each business to its own rooms and rates', function () {
    DB::table('hotel_rooms')->insert(['id' => 50, 'business_id' => 4, 'name' => '101']);
    DB::table('hotel_seasons')->insert(['id' => 60, 'business_id' => 4, 'name' => 'x', 'start_date' => '2026-12-15', 'end_date' => '2026-12-20']);
    DB::table('hotel_packages')->insert(['id' => 70, 'business_id' => 4, 'name' => 'x']);

    $this->postJson(HTL_ROOMS, htlRoom())->assertCreated(); // same number, other hotel
    $this->postJson(HTL_API.'/seasons', htlSeason())->assertCreated(); // same dates, other hotel
    expect($this->getJson(HTL_ROOMS)->json('data'))->toHaveCount(1);
    $rates = $this->getJson(HTL_API.'/rates')->json('data');
    expect([count($rates['types']), count($rates['seasons']), count($rates['packages'])])->toBe([2, 1, 0]);

    $this->putJson(HTL_ROOMS.'/50', htlRoom(['name' => 'x']))->assertNotFound();
    $this->patchJson(HTL_ROOMS.'/50/status', ['condition' => 'dirty'])->assertNotFound();
    foreach (['rooms/50', 'room-types/9', 'seasons/60', 'packages/70'] as $path) {
        $this->deleteJson(HTL_API."/$path")->assertNotFound();
    }
});

it('needs the rooms permission for staff', function () {
    DB::table('business_members')->insert(['user_id' => 8, 'business_id' => 3, 'role' => 'staff', 'status' => 'active', 'permissions' => json_encode(['pos_checkout'])]);
    htlActAs(8);
    $this->getJson(HTL_ROOMS)->assertForbidden();
    $this->getJson(HTL_API.'/rates')->assertForbidden();
    $this->postJson(HTL_ROOMS, htlRoom())->assertForbidden();
    $this->postJson(HTL_API.'/seasons', htlSeason())->assertForbidden();

    DB::table('business_members')->update(['permissions' => json_encode(['hotel_rooms'])]);
    $this->getJson(HTL_ROOMS)->assertOk();
});

it('moves old rooms to room types without losing a price', function () {
    DB::table('hotel_room_types')->delete();
    foreach (['160000_add_service_charge_and_tax_to_hotel_bookings', '150000_create_hotel_payments_table', '140000_create_hotel_bill_tables'] as $later) {
        (require base_path("Modules/Hotel/database/migrations/2026_12_30_$later.php"))->down();
    }
    htlStaysMigration()->down();
    htlRatesMigration()->down();
    $old = fn (string $name, float $price, string $status, int $business = 3) => ['business_id' => $business, 'name' => $name,
        'type' => 'double', 'max_guests' => 2, 'price_per_night' => $price, 'status' => $status];
    DB::table('hotel_rooms')->insert([$old('1', 100, 'occupied'), $old('2', 150, 'cleaning'), $old('3', 150, 'maintenance'), $old('1', 90, 'available', 4)]);

    htlRatesMigration()->up();

    $rows = DB::table('hotel_rooms as r')->join('hotel_room_types as t', 't.id', '=', 'r.room_type_id')->orderBy('r.id')
        ->get(['t.name', 't.business_id', 't.price_per_night as price', 'r.is_occupied', 'r.condition'])
        ->map(fn ($r) => [$r->name, (int) $r->business_id, (float) $r->price, (bool) $r->is_occupied, $r->condition])->all();
    expect($rows)->toBe([
        ['Double 2', 3, 100.0, true, 'clean'],
        ['Double', 3, 150.0, false, 'dirty'],
        ['Double', 3, 150.0, false, 'out_of_order'],
        ['Double', 4, 90.0, false, 'clean'],
    ]);
});

it('keeps a price list of extra charges', function () {
    $id = $this->postJson(HTL_API.'/charge-items', ['name' => 'Laundry', 'price' => 500])->assertCreated()->json('data.id');
    $this->postJson(HTL_API.'/charge-items', ['name' => 'Laundry', 'price' => 600])->assertJsonValidationErrors('name');
    $this->postJson(HTL_API.'/charge-items', ['name' => 'Minibar', 'price' => -1])->assertJsonValidationErrors('price');
    $this->putJson(HTL_API."/charge-items/$id", ['name' => 'Laundry', 'price' => 650])->assertOk();
    expect($this->getJson(HTL_API.'/rates')->json('data.extras'))->toEqual([['id' => $id, 'name' => 'Laundry', 'kind' => 'paid', 'price' => 650, 'track_stock' => false, 'stock' => null, 'low_stock' => null, 'is_low' => false, 'with_guests' => 0]]);

    // A towel is free. The price of an iron is what a lost one costs, and it can be left out
    $iron = $this->postJson(HTL_API.'/charge-items', ['name' => 'Iron', 'kind' => 'lend', 'price' => 99])->assertCreated()->json('data');
    expect([$iron['kind'], $iron['price']])->toEqual(['lend', 99]);
    $this->postJson(HTL_API.'/charge-items', ['name' => 'Adapter', 'kind' => 'lend'])->assertCreated()->assertJsonPath('data.price', 0);
    $this->postJson(HTL_API.'/charge-items', ['name' => 'Towel', 'kind' => 'free', 'price' => 5])->assertCreated()->assertJsonPath('data.price', 0);
    $this->postJson(HTL_API.'/charge-items', ['name' => 'Soap', 'kind' => 'gift', 'price' => 1])->assertJsonValidationErrors('kind');
    $this->postJson(HTL_API.'/charge-items', ['name' => 'Soap', 'kind' => 'paid'])->assertJsonValidationErrors('price');
    $this->putJson(HTL_API."/charge-items/{$iron['id']}", ['name' => 'Steam iron', 'price' => 5])->assertOk()->assertJsonPath('data.kind', 'lend'); // an older app

    $this->withHeader('X-Business-Id', '4');
    htlActAs(2);
    $this->putJson(HTL_API."/charge-items/$id", ['name' => 'X', 'price' => 1])->assertNotFound();
    $this->deleteJson(HTL_API."/charge-items/$id")->assertNotFound();
    $this->withHeader('X-Business-Id', '3');
    htlActAs(1);
    $this->deleteJson(HTL_API."/charge-items/$id")->assertOk();
});
