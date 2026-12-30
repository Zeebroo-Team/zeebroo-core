<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Hotel\Services\HotelEmptyNightService;
use Modules\Pos\Http\Middleware\EnsureFeatureInPlan;
use Modules\Pos\Http\Middleware\EnsureSubscriptionSettled;

require_once __DIR__.'/../Support/pos_tables.php';

const HEN_API = '/api/v1/pos/hotel';
const HEN_URL = HEN_API.'/empty-nights';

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
        'Pos/database/migrations/2026_06_02_100000_create_pos_customers_table.php',
        'Pos/database/migrations/2026_12_30_115000_add_id_number_to_pos_customers_table.php',
        'Pos/database/migrations/2026_11_05_100000_add_normalized_phone_to_pos_customers_table.php',
        'CRM/database/migrations/2026_11_02_100000_create_crm_settings_table.php',
        'CRM/database/migrations/2026_11_05_100400_add_quotation_stock_check_to_crm_settings_table.php',
        ...array_map(fn ($f) => 'Hotel/database/migrations/'.basename($f), glob(base_path('Modules/Hotel/database/migrations/2026_12_30_*.php'))),
    ] as $file) {
        (require base_path("Modules/$file"))->up();
    }

    DB::table('businesses')->insert([['id' => 3, 'user_id' => 1, 'name' => 'Sea View'], ['id' => 4, 'user_id' => 2, 'name' => 'Hill Top']]);
    DB::table('hotel_room_types')->insert([
        ['id' => 1, 'business_id' => 3, 'name' => 'Double', 'max_guests' => 2, 'price_per_night' => 100],
        ['id' => 9, 'business_id' => 4, 'name' => 'Double', 'max_guests' => 2, 'price_per_night' => 50],
    ]);
    DB::table('hotel_rooms')->insert([
        ['id' => 1, 'business_id' => 3, 'name' => '101', 'room_type_id' => 1],
        ['id' => 2, 'business_id' => 3, 'name' => '102', 'room_type_id' => 1],
    ]);
    $this->withoutMiddleware([EnsureSubscriptionSettled::class, EnsureFeatureInPlan::class]);
    $this->withHeader('X-Business-Id', '3');
    henActAs(1);
});

function henActAs(int $id): void
{
    $user = new User();
    $user->id = $id;
    test()->actingAs($user, 'sanctum');
}

function henBook(string $in, string $out, float $total, int $rooms = 1)
{
    return test()->postJson(HEN_API.'/bookings', ['check_in' => $in, 'check_out' => $out, 'lines' => [['room_type_id' => 1, 'rooms' => $rooms, 'guests' => $rooms]],
        'package_id' => null, 'total' => $total, 'guest' => ['name' => 'Nimal', 'phone' => '0771'], 'advance_amount' => 0, 'advance_method' => null, 'notes' => null]);
}

/** @return list<array> from, to, free, normal, special, suggested */
function henGaps(int $days = 14): array
{
    return array_map(fn (array $g) => [$g['from'], $g['to'], $g['free'], $g['normal'], $g['special'], $g['suggested']],
        test()->getJson(HEN_URL."?days=$days")->assertOk()->json('data.gaps'));
}

it('groups empty nights and skips full ones', function () {
    henBook('2027-01-01', '2027-01-03', 400, 2)->assertCreated(); // full
    henBook('2027-01-04', '2027-01-05', 100)->assertCreated();    // half empty

    expect(henGaps(7))->toEqual([
        ['2026-12-30', '2026-12-31', 2, 100, null, 70],
        ['2027-01-03', '2027-01-03', 2, 100, null, 80],
        ['2027-01-04', '2027-01-04', 1, 100, null, 90],
        ['2027-01-05', '2027-01-05', 2, 100, null, 80],
    ]);
});

it('suggests less for later nights and fuller hotels, and never below the lowest price', function () {
    $s = app(HotelEmptyNightService::class);
    expect($s->suggest(100, 4, 4, 0, 30, 0))->toBe(70.0)
        ->and($s->suggest(100, 4, 4, 10, 30, 0))->toBe(85.0)
        ->and($s->suggest(100, 4, 4, 50, 30, 0))->toBe(95.0)
        ->and($s->suggest(100, 1, 4, 10, 30, 0))->toBeNull() // filling well
        ->and($s->suggest(100, 0, 4, 0, 30, 0))->toBeNull()
        ->and($s->suggest(100, 4, 4, 0, 30, 88))->toBe(88.0)
        ->and($s->suggest(100, 4, 4, 0, 30, 100))->toBeNull()
        ->and($s->suggest(0, 4, 4, 0, 30, 0))->toBeNull();
});

it('charges the special price on new bookings only', function () {
    $old = henBook('2027-01-05', '2027-01-07', 200)->assertCreated()->json('data');
    $this->postJson(HEN_URL, ['room_type_id' => 1, 'from' => '2027-01-05', 'to' => '2027-01-05', 'price' => 75.5])->assertOk();

    // The night before and the departure day keep the normal price
    $type = $this->getJson(HEN_API.'/availability?check_in=2027-01-04&check_out=2027-01-07')->assertOk()->json('data.types.0');
    expect([$type['stay_price'], $type['is_special']])->toEqual([275.5, true]);
    henBook('2027-01-05', '2027-01-07', 200)->assertJsonValidationErrors('total');
    henBook('2027-01-05', '2027-01-07', 175.5)->assertCreated();
    expect((float) DB::table('hotel_bookings')->where('id', $old['id'])->value('total'))->toBe(200.0);

    // Full now, but still listed so the price can be removed
    expect(collect(henGaps())->firstWhere(0, '2027-01-05'))->toEqual(['2027-01-05', '2027-01-05', 0, 100, 75.5, null]);
    expect($this->getJson(HEN_API.'/calendar?from=2027-01-04&days=3')->assertOk()->json('data.types.0.special'))->toEqual([null, 75.5, null]);
});

it('changes and removes a special price', function () {
    $nights = ['room_type_id' => 1, 'from' => '2026-12-30', 'to' => '2027-01-02'];
    $this->postJson(HEN_URL, $nights + ['price' => 80])->assertOk();
    $this->postJson(HEN_URL, $nights + ['price' => 70])->assertOk()->assertJsonPath('data.gaps.0.special', 70);
    expect(DB::table('hotel_special_prices')->count())->toBe(4);
    expect($this->getJson(HEN_API.'/rates')->json('data.tonight'))->toEqual([['room_type_id' => 1, 'price' => 70]]);

    $this->postJson(HEN_URL.'/remove', ['to' => '2026-12-31'] + $nights)->assertOk()->assertJsonPath('data.gaps.0.special', null);
    expect(DB::table('hotel_special_prices')->count())->toBe(2);
});

it('checks the price and the dates', function () {
    $body = ['room_type_id' => 1, 'from' => '2027-01-05', 'to' => '2027-01-06', 'price' => 80];
    $this->postJson(HEN_URL, ['price' => 100] + $body)->assertJsonValidationErrors('price');
    $this->postJson(HEN_URL, ['price' => 0] + $body)->assertJsonValidationErrors('price');
    $this->postJson(HEN_URL, ['from' => '2026-12-29'] + $body)->assertJsonValidationErrors('from');
    $this->postJson(HEN_URL, ['to' => '2027-01-04'] + $body)->assertJsonValidationErrors('to');
    $this->postJson(HEN_URL, ['to' => '2027-06-01'] + $body)->assertJsonValidationErrors('to');

    $this->putJson(HEN_URL.'/settings', ['max_percent' => 95, 'min_prices' => []])->assertJsonValidationErrors('max_percent');
    $this->putJson(HEN_URL.'/settings', ['max_percent' => 50, 'min_prices' => [['room_type_id' => 9, 'price' => 10]]])->assertJsonValidationErrors('min_prices.0.room_type_id');
    $this->putJson(HEN_URL.'/settings', ['max_percent' => 50, 'min_prices' => [['room_type_id' => 1, 'price' => 85]]])->assertOk()
        ->assertJsonPath('data.max_percent', 50)->assertJsonPath('data.types.0.min_price', 85)->assertJsonPath('data.gaps.0.suggested', 85);
    $this->postJson(HEN_URL, $body)->assertJsonValidationErrors('price');
    $this->postJson(HEN_URL, ['price' => 85] + $body)->assertOk();
});

it('ignores a special price that is not below the season price', function () {
    $this->postJson(HEN_URL, ['room_type_id' => 1, 'from' => '2027-01-05', 'to' => '2027-01-05', 'price' => 80])->assertOk();
    $this->postJson(HEN_API.'/seasons', ['name' => 'Low', 'start_date' => '2027-01-01', 'end_date' => '2027-01-31', 'prices' => [['room_type_id' => 1, 'price_per_night' => 60]]])->assertCreated();
    expect($this->getJson(HEN_API.'/availability?check_in=2027-01-05&check_out=2027-01-06')->json('data.types.0'))
        ->toMatchArray(['stay_price' => 60, 'is_special' => false]);
});

it('keeps each hotel to its own prices and needs the rooms permission', function () {
    $body = ['room_type_id' => 9, 'from' => '2027-01-05', 'to' => '2027-01-05', 'price' => 10];
    $this->postJson(HEN_URL, $body)->assertJsonValidationErrors('room_type_id');
    $this->postJson(HEN_URL.'/remove', $body)->assertNotFound();

    DB::table('business_members')->insert(['user_id' => 8, 'business_id' => 3, 'role' => 'staff', 'status' => 'active', 'permissions' => json_encode(['hotel_bookings'])]);
    henActAs(8);
    $this->getJson(HEN_URL)->assertForbidden();
    $this->postJson(HEN_URL, ['room_type_id' => 1] + $body)->assertForbidden();
    $this->putJson(HEN_URL.'/settings', ['max_percent' => 50, 'min_prices' => []])->assertForbidden();
});
