<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Pos\Http\Middleware\EnsureFeatureInPlan;
use Modules\Pos\Http\Middleware\EnsureSubscriptionSettled;

require_once __DIR__.'/../Support/pos_tables.php';

// Hotel > Reports. Today is 2 February 2027; the hotel has 2 doubles and 1 family room.

beforeEach(function () {
    $this->travelTo('2027-02-02 08:00:00');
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
    Schema::disableForeignKeyConstraints();
    $files = ['Pos/database/migrations/2026_06_02_100000_create_pos_customers_table.php',
        ...array_map(fn ($f) => 'Hotel/database/migrations/'.basename($f), glob(base_path('Modules/Hotel/database/migrations/2026_12_30_*.php')))];
    foreach ($files as $file) {
        (require base_path("Modules/$file"))->up();
    }
    DB::table('businesses')->insert([['id' => 3, 'user_id' => 1, 'name' => 'Sea View'], ['id' => 4, 'user_id' => 2, 'name' => 'Hill Top']]);
    DB::table('hotel_room_types')->insert([
        ['id' => 1, 'business_id' => 3, 'name' => 'Double', 'max_guests' => 2, 'price_per_night' => 100],
        ['id' => 2, 'business_id' => 3, 'name' => 'Family', 'max_guests' => 4, 'price_per_night' => 200],
    ]);
    DB::table('hotel_rooms')->insert([
        ['id' => 1, 'business_id' => 3, 'name' => '101', 'room_type_id' => 1, 'condition' => 'clean'],
        ['id' => 2, 'business_id' => 3, 'name' => '102', 'room_type_id' => 1, 'condition' => 'out_of_order'],
        ['id' => 3, 'business_id' => 3, 'name' => '201', 'room_type_id' => 2, 'condition' => 'clean'],
    ]);
    $this->withoutMiddleware([EnsureSubscriptionSettled::class, EnsureFeatureInPlan::class]);
    $this->withHeader('X-Business-Id', '3');
    hreActAs(1);
});

function hreActAs(int $id): void
{
    $user = new User();
    $user->id = $id;
    test()->actingAs($user, 'sanctum');
}

/** One room of a type, checked out on the departure day unless told otherwise. */
function hreStay(string $in, string $out, float $total, array $over = [], int $type = 1, ?string $left = null): int
{
    static $number = 0;
    $over += ['status' => 'checked_out', 'business_id' => 3, 'package_total' => 0];
    $id = DB::table('hotel_bookings')->insertGetId($over + ['number' => ++$number, 'check_in' => $in, 'check_out' => $out, 'guest_name' => 'Nimal', 'total' => $total]);
    DB::table('hotel_booking_lines')->insert(['booking_id' => $id, 'room_type_id' => $type, 'type_name' => [1 => 'Double', 2 => 'Family'][$type] ?? 'Hut', 'rooms' => 1, 'guests' => 1, 'total' => $total - $over['package_total']]);
    if (in_array($over['status'], ['checked_in', 'checked_out'], true)) {
        DB::table('hotel_stays')->insert(['booking_id' => $id, 'room_id' => 1, 'room_type_id' => $type, 'room_name' => '101', 'arrived_on' => $in,
            'left_on' => $over['status'] === 'checked_in' ? null : ($left ?? $out)]);
    }

    return $id;
}

function hreReport(string $report, string $from, string $to, string $view = ''): array
{
    return test()->getJson("/api/v1/pos/hotel/reports/$report?from=$from&to=$to&view=$view&today=2027-02-02")->assertOk()->json('data');
}

it('shares a stay between the months it is in, to the cent, and adds up to the bill', function () {
    // 3 nights of 100 with breakfast of 10 a night, laundry of 25 on 31 Jan and lunch of 40 on 1 Feb
    $id = hreStay('2027-01-30', '2027-02-02', 330, ['package_total' => 30, 'package_name' => 'Breakfast', 'discount_type' => 'percent', 'discount_value' => 10,
        'service_percent' => 10, 'tax_lines' => json_encode([['name' => 'VAT', 'type' => 'percentage', 'value' => 18], ['name' => 'City tax', 'type' => 'flat', 'value' => 5]])]);
    DB::table('hotel_booking_charges')->insert(['booking_id' => $id, 'name' => 'Laundry', 'price' => 25, 'quantity' => 1, 'total' => 25, 'charged_on' => '2027-01-31']);
    DB::table('hotel_restaurant_bills')->insert(['booking_id' => $id, 'restaurant_order_id' => 1, 'order_number' => 'A1', 'amount' => 40, 'charged_on' => '2027-02-01', 'charged_at' => '2027-02-01 12:00:00']);
    $bill = Modules\Hotel\Models\HotelBooking::find($id)->bill();

    $r = hreReport('income', '2027-01-01', '2027-02-02', 'month');
    expect(array_column($r['rows'], 'rooms', 'name'))->toEqual(['2027-01' => 200, '2027-02' => 100])
        ->and(array_column($r['rows'], 'packages'))->toEqual([20, 10])
        ->and(array_column($r['rows'], 'charges'))->toEqual([25, 0])
        ->and(array_column($r['rows'], 'restaurant'))->toEqual([0, 40])
        ->and(array_column($r['rows'], 'discount'))->toEqual([-24.5, -11])
        ->and($r['totals'])->toMatchArray(['rooms' => 300, 'packages' => 30, 'charges' => 25, 'restaurant' => 40, 'discount' => -35.5, 'service' => 31.95])
        ->and($r['totals']['total'])->toEqual($bill['total'])
        ->and(round(array_sum(array_column($r['rows'], 'total')), 2))->toEqual($bill['total']);

    $days = hreReport('income', '2027-01-30', '2027-02-02');
    expect(array_column($days['rows'], 'rooms'))->toEqual([100, 100, 100, 0])
        ->and($days['rows'][0]['name'])->toBe('2027-01-30')
        ->and($days['chart']['points'][0]['label'])->toBe('30 Jan')
        ->and(hreReport('room-types', '2027-01-30', '2027-02-02')['totals'])->toMatchArray(['nights' => 3, 'income' => 270, 'average' => 90]); // after the discount
});

it('counts full and empty rooms, with an out of order room as a room', function () {
    hreStay('2027-02-01', '2027-02-03', 200, ['status' => 'checked_in']); // the night of 3 Feb has not come
    hreStay('2027-02-01', '2027-02-02', 200, [], 2);
    hreStay('2027-02-01', '2027-02-05', 400, ['status' => 'confirmed']);
    hreStay('2027-02-01', '2027-02-05', 400, ['status' => 'no_show']);
    hreStay('2027-02-01', '2027-02-05', 400, ['business_id' => 4]);

    $r = hreReport('occupancy', '2027-01-31', '2027-02-28');
    expect($r['rows'])->toEqual([
        ['name' => '2027-01-31', 'available' => 3, 'full' => 0, 'empty' => 3, 'pct' => 0],
        ['name' => '2027-02-01', 'available' => 3, 'full' => 2, 'empty' => 1, 'pct' => 66.7],
        ['name' => '2027-02-02', 'available' => 3, 'full' => 1, 'empty' => 2, 'pct' => 33.3],
    ])->and($r['totals'])->toEqual(['available' => 9, 'full' => 3, 'empty' => 6, 'pct' => 33.3])
        ->and($r['tiles'][3])->toMatchArray(['value' => '1 Feb 2027', 'sub' => '2 of 3 rooms']);
    expect(hreReport('occupancy', '2027-02-01', '2027-02-02', 'type')['rows'])->toEqual([
        ['name' => 'Double', 'available' => 4, 'full' => 2, 'empty' => 2, 'pct' => 50],
        ['name' => 'Family', 'available' => 2, 'full' => 1, 'empty' => 1, 'pct' => 50],
    ]);
});

it('keeps the full price of a guest who left early or on the same day, and counts one who stayed longer', function () {
    hreStay('2027-01-10', '2027-01-14', 400, [], 1, '2027-01-12');
    hreStay('2027-01-20', '2027-01-21', 100, [], 1, '2027-01-20');
    $r = hreReport('income', '2027-01-10', '2027-01-20');
    $byDay = array_column($r['rows'], 'rooms', 'name');
    expect([$byDay['2027-01-10'], $byDay['2027-01-11'], $byDay['2027-01-12'], $byDay['2027-01-20']])->toEqual([100, 300, 0, 100])
        ->and(hreReport('occupancy', '2027-01-10', '2027-01-20')['totals']['full'])->toBe(2);

    hreStay('2027-01-30', '2027-01-31', 100, ['status' => 'checked_in']); // should have left on 31 Jan
    expect(hreReport('occupancy', '2027-01-30', '2027-02-02')['totals']['full'])->toBe(4)
        ->and(hreReport('income', '2027-01-30', '2027-02-02')['totals']['rooms'])->toEqual(100);
});

it('compares the overview with the days before and shows what is still to collect', function () {
    hreStay('2027-01-30', '2027-01-31', 80);
    $in = hreStay('2027-02-01', '2027-02-04', 300, ['status' => 'checked_in']);
    DB::table('hotel_payments')->insert(['booking_id' => $in, 'amount' => 100, 'method' => 'cash', 'paid_at' => '2027-02-01 10:00:00']);
    $sale = DB::table('pos_sales')->insertGetId(['business_id' => 3, 'payment_method' => 'credit', 'status' => 'completed', 'total' => 90, 'amount_paid' => 40]);
    hreStay('2026-06-01', '2026-06-02', 90, ['pos_sale_id' => $sale]);

    $r = hreReport('overview', '2027-02-01', '2027-02-02');
    expect(array_column($r['tiles'], 'value', 'label'))->toEqual(['Rooms full' => 33.3, 'Income' => 200, 'Average room price' => 100, 'Still to collect' => 250])
        ->and(array_column($r['tiles'], 'before'))->toEqual([16.7, 80, 80])
        ->and($r['tiles'][3]['sub'])->toBe('now, from 2 guests')
        ->and($r['description'])->toContain('30 Jan 2027 - 31 Jan 2027')
        ->and($r['panels'])->toEqual(['income' => [['name' => 'Rooms', 'amount' => 200]], 'types' => [['name' => 'Double', 'nights' => 2]]])
        ->and(hreReport('overview', '2026-06-01', '2027-02-02')['rows'][0]['name'])->toBe('2026-06'); // long periods by month
});

it('lists room types without guests and deleted ones', function () {
    hreStay('2027-01-05', '2027-01-07', 500, [], 1);
    DB::table('hotel_booking_lines')->update(['room_type_id' => null, 'type_name' => 'Hut']);
    $r = hreReport('room-types', '2027-01-01', '2027-01-31');
    expect($r['rows'])->toEqual([
        ['name' => 'Hut (deleted)', 'rooms' => 0, 'nights' => 2, 'income' => 500, 'average' => 250, 'share' => 100],
        ['name' => 'Double', 'rooms' => 2, 'nights' => 0, 'income' => 0, 'average' => null, 'share' => 0],
        ['name' => 'Family', 'rooms' => 1, 'nights' => 0, 'income' => 0, 'average' => null, 'share' => 0],
    ]);
});

it('works for a hotel without rooms, checks the dates and needs its own permission', function () {
    $url = '/api/v1/pos/hotel/reports/';
    $this->getJson($url.'overview?from=2027-02-10&to=2027-02-12')->assertJsonValidationErrors('from');
    $this->getJson($url.'overview?from=2025-01-01&to=2027-02-02')->assertJsonValidationErrors('to');
    $this->getJson($url.'profit?from=2027-02-01&to=2027-02-02')->assertNotFound();

    hreActAs(7);
    DB::table('business_members')->insert(['user_id' => 7, 'business_id' => 3, 'status' => 'active', 'role' => 'staff', 'permissions' => '["hotel_front_desk","hotel_rooms"]']);
    $this->getJson($url.'overview?from=2027-02-01&to=2027-02-02')->assertForbidden();
    DB::table('business_members')->update(['permissions' => '["hotel_reports"]']);
    DB::table('hotel_rooms')->delete();
    DB::table('hotel_room_types')->delete();
    foreach (['overview', 'occupancy', 'income', 'room-types'] as $report) {
        $this->getJson($url.$report.'?from=2027-02-01&to=2027-02-02')->assertOk();
    }
});
