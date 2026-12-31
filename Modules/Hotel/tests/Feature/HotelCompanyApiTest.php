<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Pos\Http\Middleware\EnsureFeatureInPlan;
use Modules\Pos\Http\Middleware\EnsureSubscriptionSettled;

require_once __DIR__.'/../Support/pos_tables.php';

const HCO_API = '/api/v1/pos/hotel';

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
        ...array_map(fn ($f) => 'Hotel/database/migrations/'.basename($f), glob(base_path('Modules/Hotel/database/migrations/2026_12_3*.php'))),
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
        ['id' => 3, 'business_id' => 3, 'name' => '201', 'room_type_id' => 2],
    ]);
    $this->withoutMiddleware([EnsureSubscriptionSettled::class, EnsureFeatureInPlan::class]);
    $this->withHeader('X-Business-Id', '3');
    hcoActAs(1);
});

function hcoActAs(int $id): void
{
    $user = new User();
    $user->id = $id;
    test()->actingAs($user, 'sanctum');
}

/** 10% off every room, and a Family room for 150. */
function hcoBody(array $over = []): array
{
    return $over + ['name' => 'Lanka Travels', 'kind' => 'agent', 'is_active' => true, 'discount_percent' => 10, 'credit_limit' => null, 'pay_days' => 30,
        'prices' => [['room_type_id' => 2, 'price_per_night' => 150]]];
}

function hcoAdd(array $over = []): int
{
    return test()->postJson(HCO_API.'/companies', hcoBody($over))->assertCreated()->json('data.id');
}

/** Stay price per room type for the nights of 10 and 11 January. */
function hcoPrices(array $params): array
{
    return test()->getJson(HCO_API.'/availability?'.http_build_query($params + ['check_in' => '2027-01-10', 'check_out' => '2027-01-12']))
        ->assertOk()->collect('data.types')->pluck('stay_price', 'id')->all();
}

function hcoBook(?int $company, float $total, array $over = []): array
{
    return $over + ['check_in' => '2027-01-10', 'check_out' => '2027-01-12', 'lines' => [['room_type_id' => 1, 'rooms' => 1, 'guests' => 2]], 'company_id' => $company,
        'package_id' => null, 'total' => $total, 'guest' => ['name' => 'Nimal', 'phone' => '0771'], 'advance_amount' => 0, 'advance_method' => null, 'notes' => null];
}

it('adds, changes and deletes a company with its prices', function () {
    $id = hcoAdd(['credit_limit' => 5000]);
    $this->getJson(HCO_API.'/companies')->assertOk()
        ->assertJsonPath('data.companies.0.name', 'Lanka Travels')
        ->assertJsonPath('data.companies.0.credit_limit', 5000)
        ->assertJsonPath('data.companies.0.prices', [['room_type_id' => 2, 'price_per_night' => 150]])
        ->assertJsonPath('data.types.*.name', ['Double', 'Family']);

    $this->putJson(HCO_API."/companies/$id", hcoBody(['prices' => [], 'discount_percent' => 5]))->assertOk()
        ->assertJsonPath('data.prices', [])->assertJsonPath('data.discount_percent', 5)->assertJsonPath('data.credit_limit', null);
    $this->deleteJson(HCO_API."/companies/$id")->assertOk();
    expect(DB::table('hotel_companies')->count())->toBe(0);
});

it('refuses wrong company details', function () {
    hcoAdd();
    $this->postJson(HCO_API.'/companies', hcoBody())->assertJsonValidationErrors(['name' => 'already have an agent or company']);
    $this->postJson(HCO_API.'/companies', hcoBody(['name' => 'B', 'discount_percent' => 101]))->assertJsonValidationErrors('discount_percent');
    $this->postJson(HCO_API.'/companies', hcoBody(['name' => 'B', 'prices' => [['room_type_id' => 2, 'price_per_night' => 0]]]))->assertJsonValidationErrors('prices.0.price_per_night');
    // The room type of another hotel
    $this->postJson(HCO_API.'/companies', hcoBody(['name' => 'B', 'prices' => [['room_type_id' => 9, 'price_per_night' => 10]]]))->assertJsonValidationErrors('prices.0.room_type_id');
});

it('shows company prices, with the lower empty night price first', function () {
    $id = hcoAdd();
    expect(hcoPrices([]))->toEqual([1 => 200, 2 => 400])
        ->and(hcoPrices(['company_id' => $id]))->toEqual([1 => 180, 2 => 300]);

    // The discount follows the season; the fixed price does not
    DB::table('hotel_seasons')->insert(['id' => 1, 'business_id' => 3, 'name' => 'Peak', 'start_date' => '2027-01-11', 'end_date' => '2027-01-20']);
    DB::table('hotel_season_prices')->insert([['season_id' => 1, 'room_type_id' => 1, 'price_per_night' => 140], ['season_id' => 1, 'room_type_id' => 2, 'price_per_night' => 300]]);
    expect(hcoPrices(['company_id' => $id]))->toEqual([1 => 90 + 126, 2 => 300]);

    // 95 is lower than normal but not lower than 90; 120 is lower than the fixed 150
    DB::table('hotel_special_prices')->insert([
        ['business_id' => 3, 'room_type_id' => 1, 'night' => '2027-01-10', 'price' => 95],
        ['business_id' => 3, 'room_type_id' => 2, 'night' => '2027-01-10', 'price' => 120],
    ]);
    expect(hcoPrices(['company_id' => $id]))->toEqual([1 => 216, 2 => 270])
        ->and(hcoPrices([]))->toEqual([1 => 95 + 140, 2 => 120 + 300]);
});

it('books at the company price and keeps it when the prices change later', function () {
    $id = hcoAdd();
    $this->postJson(HCO_API.'/bookings', hcoBook($id, 200))->assertJsonValidationErrors('total'); // the normal price
    $booking = $this->postJson(HCO_API.'/bookings', hcoBook($id, 180))->assertCreated()->assertJsonPath('data.company', ['id' => $id, 'name' => 'Lanka Travels'])->json('data.id');

    $this->putJson(HCO_API."/companies/$id", hcoBody(['discount_percent' => 50]))->assertOk();
    $this->putJson(HCO_API."/bookings/$booking", hcoBook($id, 180, ['notes' => 'Late']))->assertOk()->assertJsonPath('data.total', 180);
    // An older app does not send the company: it stays, and so does the price
    $old = hcoBook($id, 180);
    unset($old['company_id']);
    $this->putJson(HCO_API."/bookings/$booking", $old)->assertOk()->assertJsonPath('data.company.id', $id);
    expect(hcoPrices(['except' => $booking])[1])->toEqual(100);

    // Without the company the stay costs the normal price
    $this->putJson(HCO_API."/bookings/$booking", hcoBook(null, 180))->assertJsonValidationErrors('total');
    $this->putJson(HCO_API."/bookings/$booking", hcoBook(null, 200))->assertOk()->assertJsonPath('data.company', null);
});

it('finds bookings by company and charges added nights at the company price', function () {
    $id = hcoAdd();
    $booking = $this->postJson(HCO_API.'/bookings', hcoBook($id, 90, ['check_in' => '2026-12-30', 'check_out' => '2026-12-31']))->assertCreated()->json('data.id');
    expect($this->getJson(HCO_API.'/bookings?q=lanka')->json('meta.total'))->toBe(1)
        ->and($this->getJson(HCO_API.'/bookings?q=other')->json('meta.total'))->toBe(0);

    $this->postJson(HCO_API."/bookings/$booking/check-in", ['rooms' => [1]])->assertOk();
    $this->getJson(HCO_API."/bookings/$booking/departure?check_out=2027-01-01")->assertOk()->assertJsonPath('data.total', 180);
    $this->putJson(HCO_API."/bookings/$booking/departure", ['check_out' => '2027-01-01', 'total' => 180])->assertOk()->assertJsonPath('data.total', 180);
});

it('keeps a company that has bookings and hides one that is not used', function () {
    $id = hcoAdd();
    $booking = $this->postJson(HCO_API.'/bookings', hcoBook($id, 180))->assertCreated()->json('data.id');
    $this->deleteJson(HCO_API."/companies/$id")->assertJsonValidationErrors(['company' => 'has bookings']);

    $this->putJson(HCO_API."/companies/$id", hcoBody(['is_active' => false]))->assertOk();
    $dates = 'check_in=2027-02-10&check_out=2027-02-12';
    expect($this->getJson(HCO_API."/availability?$dates")->json('data.companies'))->toBe([])
        ->and($this->getJson(HCO_API."/availability?$dates&except=$booking")->json('data.companies.*.id'))->toBe([$id]);
    $this->postJson(HCO_API.'/bookings', hcoBook($id, 180, ['check_in' => '2027-02-10', 'check_out' => '2027-02-12']))->assertJsonValidationErrors('company_id');
    // Its own booking can still move to other dates at the company price
    $this->putJson(HCO_API."/bookings/$booking", hcoBook($id, 180, ['check_in' => '2027-02-10', 'check_out' => '2027-02-12']))->assertOk()->assertJsonPath('data.company.id', $id);
});

it('keeps companies apart per hotel and needs the permission', function () {
    $id = hcoAdd();
    DB::table('business_members')->insert(['user_id' => 7, 'business_id' => 3, 'role' => 'staff', 'status' => 'active', 'permissions' => '["hotel_bookings"]']);
    hcoActAs(7);
    $this->getJson(HCO_API.'/companies')->assertForbidden();
    expect(hcoPrices(['company_id' => $id])[1])->toEqual(180); // booking for a company needs no extra permission
    DB::table('business_members')->update(['permissions' => '["hotel_companies"]']);
    $this->getJson(HCO_API.'/companies')->assertOk();

    hcoActAs(2);
    $this->withHeader('X-Business-Id', '4');
    $this->getJson(HCO_API.'/companies')->assertOk()->assertJsonPath('data.companies', []);
    $this->putJson(HCO_API."/companies/$id", hcoBody(['prices' => []]))->assertNotFound();
    $this->deleteJson(HCO_API."/companies/$id")->assertNotFound();
    $this->postJson(HCO_API.'/bookings', hcoBook($id, 90, ['lines' => [['room_type_id' => 9, 'rooms' => 1, 'guests' => 2]]]))->assertJsonValidationErrors('company_id');
});

it('keeps the normal price beside the company price', function () {
    $company = hcoAdd();
    $dates = ['check_in' => '2026-12-30', 'check_out' => '2027-01-01'];
    $this->getJson(HCO_API."/availability?company_id=$company&".http_build_query($dates))
        ->assertJsonPath('data.types.0.stay_price', 180)->assertJsonPath('data.types.0.normal_price', 200);
    $id = $this->postJson(HCO_API.'/bookings', hcoBook($company, 180, $dates))->assertCreated()
        ->assertJsonPath('data.lines.0.total', 180)->assertJsonPath('data.lines.0.normal_total', 200)->json('data.id');

    $this->postJson(HCO_API."/bookings/$id/check-in", ['rooms' => [1]])->assertOk();
    $move = fn (string $to, float $total) => $this->putJson(HCO_API."/bookings/$id/departure", ['check_out' => $to, 'total' => $total])->assertOk();
    $move('2027-01-02', 270)->assertJsonPath('data.lines.0.normal_total', 300);
    $move('2026-12-31', 90)->assertJsonPath('data.lines.0.normal_total', 100);

    DB::table('hotel_booking_lines')->update(['normal_total' => null]); // booked before the normal price was saved
    $move('2027-01-01', 180)->assertJsonPath('data.lines.0.normal_total', null);
});
