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

function hrePay(int $booking, float $amount, string $method, string $at, array $over = []): void
{
    DB::table('hotel_payments')->insert($over + ['booking_id' => $booking, 'amount' => $amount, 'method' => $method, 'paid_at' => $at, 'user_name' => 'Kamal']);
}

it('counts payments on the hotel\'s own day, by method and one by one', function () {
    $a = hreStay('2027-01-30', '2027-02-01', 200);
    $b = hreStay('2027-02-01', '2027-02-04', 300, ['status' => 'checked_in', 'guest_phone' => '0771234567']);
    hrePay($a, 200, 'cash', '2027-01-31 19:00:00'); // 1 Feb, 00:30 in Colombo
    hrePay($b, 150, 'card', '2027-02-01 05:00:00', ['note' => 'Advance']);
    hrePay($b, -50, 'cash', '2027-02-02 05:00:00');
    hrePay($b, 999, 'cash', '2027-01-31 18:00:00'); // still 31 Jan
    DB::table('hotel_payments')->where('amount', 999)->update(['amount' => 1]);
    hrePay(hreStay('2027-02-01', '2027-02-02', 100, ['business_id' => 4]), 100, 'cash', '2027-02-01 05:00:00');

    $r = fn (string $view) => test()->getJson("/api/v1/pos/hotel/reports/payments?from=2027-02-01&to=2027-02-28&view=$view&today=2027-02-02&tz=Asia/Colombo")->assertOk()->json('data');
    expect($r('method')['rows'])->toEqual([
        ['name' => 'Cash', 'count' => 2, 'taken' => 200, 'given_back' => -50, 'net' => 150],
        ['name' => 'Card', 'count' => 1, 'taken' => 150, 'given_back' => 0, 'net' => 150],
    ])->and(array_column($r('method')['tiles'], 'value'))->toEqual([300, 350, -50, 199])
        ->and($r('day')['rows'][0])->toEqual(['name' => '2027-02-01', 'cash' => 200, 'card' => 150, 'bank' => 0, 'other' => 0, 'taken' => 350, 'given_back' => 0, 'net' => 350])
        ->and($r('day')['rows'])->toHaveCount(2)
        ->and($r('list')['rows'][0])->toMatchArray(['at' => '2027-02-01 00:30:00', 'guest' => 'Nimal', 'method' => 'Cash', 'by' => 'Kamal', 'amount' => 200])
        ->and($r('list')['totals'])->toEqual(['amount' => 300])
        ->and($r('owed')['rows'])->toHaveCount(1)
        ->and($r('owed')['rows'][0])->toMatchArray(['phone' => '0771234567', 'state' => 'In the hotel', 'total' => 300, 'paid' => 101, 'left' => 199])
        ->and($r('owed')['filter_line'])->toBe('Now, 2 Feb 2027');
});

it('counts new, cancelled and no-show bookings and the advances that were kept', function () {
    hreStay('2027-03-01', '2027-03-03', 200, ['status' => 'confirmed', 'created_at' => '2027-02-01 09:00:00', 'updated_at' => '2027-02-01 09:00:00']);
    $kept = hreStay('2027-02-01', '2027-02-03', 200, ['status' => 'no_show', 'created_at' => '2027-01-15 09:00:00', 'updated_at' => '2027-02-02 05:00:00', 'pos_sale_id' => 1]);
    hrePay($kept, 80, 'cash', '2027-01-15 09:00:00');
    $back = hreStay('2027-02-10', '2027-02-12', 200, ['status' => 'cancelled', 'created_at' => '2027-02-01 10:00:00', 'updated_at' => '2027-02-02 06:00:00']);
    hrePay($back, 60, 'cash', '2027-02-01 10:00:00');
    hrePay($back, -60, 'cash', '2027-02-02 06:00:00');

    $r = hreReport('bookings', '2027-02-01', '2027-02-02');
    expect($r['rows'])->toEqual([
        ['name' => '2027-02-01', 'new' => 2, 'cancelled' => 0, 'no_show' => 0, 'kept' => 0],
        ['name' => '2027-02-02', 'new' => 0, 'cancelled' => 1, 'no_show' => 1, 'kept' => 80],
    ])->and($r['totals'])->toEqual(['new' => 2, 'cancelled' => 1, 'no_show' => 1, 'kept' => 80])
        ->and(array_column(hreReport('bookings', '2027-01-01', '2027-02-02', 'month')['rows'], 'new', 'name'))->toEqual(['2027-01' => 1, '2027-02' => 2])
        ->and(array_column(hreReport('bookings', '2027-02-01', '2027-02-02', 'new')['rows'], 'state'))->toBe(['Confirmed', 'Cancelled'])
        ->and(array_column(hreReport('bookings', '2027-02-01', '2027-02-02', 'closed')['rows'], 'kept', 'state'))->toEqual(['No-show' => 80, 'Cancelled' => 0]);
});

it('lists each discount once, on the day it was last changed', function () {
    $off = ['discount_type' => 'percent', 'discount_value' => 10, 'discount_reason' => 'Regular guest', 'discount_by' => 'Kamal'];
    $a = hreStay('2027-01-20', '2027-01-22', 200, $off);
    $b = hreStay('2027-02-01', '2027-02-04', 300, ['status' => 'checked_in', 'discount_type' => 'amount', 'discount_value' => 60] + $off);
    $removed = hreStay('2027-02-01', '2027-02-04', 300, ['status' => 'checked_in']);
    $cancelled = hreStay('2027-02-01', '2027-02-04', 300, ['status' => 'cancelled'] + $off);
    foreach ([[$a, '2027-01-21'], [$b, '2027-01-25'], [$b, '2027-02-01'], [$removed, '2027-02-01'], [$cancelled, '2027-02-01']] as [$id, $day]) {
        DB::table('hotel_bill_events')->insert(['booking_id' => $id, 'text' => 'Discount: 10%', 'created_at' => "$day 08:00:00"]);
    }
    DB::table('hotel_bill_events')->insert(['booking_id' => $b, 'text' => 'Paid: 10.00', 'created_at' => '2027-02-02 08:00:00']);

    $r = hreReport('discounts', '2027-02-01', '2027-02-02');
    expect($r['rows'])->toHaveCount(1)
        ->and($r['rows'][0])->toMatchArray(['at' => '2027-02-01 08:00:00', 'guest' => 'Nimal', 'bill' => 300, 'percent' => 20, 'amount' => 60, 'reason' => 'Regular guest', 'by' => 'Kamal'])
        ->and(hreReport('discounts', '2027-01-01', '2027-02-02')['totals'])->toEqual(['bill' => 500, 'percent' => 16, 'amount' => 80])
        ->and($r['chart']['points'])->toEqual([['label' => 'Kamal', 'value' => 60]]);
});

it('downloads every view as PDF and CSV, only with the permission', function () {
    $id = hreStay('2027-02-01', '2027-02-04', 300, ['status' => 'checked_in', 'guest_name' => 'Zoë, "VIP"', 'created_at' => '2027-02-01 09:00:00']);
    hrePay($id, 100, 'cash', '2027-02-01 10:00:00');
    foreach (['overview', 'occupancy', 'income', 'room-types', 'payments', 'bookings', 'discounts'] as $report) {
        foreach (hreReport($report, '2027-02-01', '2027-02-02')['views'] as ['key' => $view]) {
            $q = "?from=2027-02-01&to=2027-02-02&view=$view&today=2027-02-02";
            $pdf = $this->get("/api/v1/pos/hotel/reports/$report/pdf$q")->assertOk();
            expect(substr($pdf->getContent(), 0, 4))->toBe('%PDF')->and($pdf->headers->get('Content-Disposition'))->toContain("hotel-$report");
            $csv = $this->get("/api/v1/pos/hotel/reports/$report/csv$q")->assertOk()->streamedContent();
            if ("$report.$view" === 'payments.list') {
                expect($csv)->toContain('"Zoë, ""VIP"""')->toContain('Total,,,,,,100');
            }
        }
    }
    $this->get('/api/v1/pos/hotel/reports/income/xls?from=2027-02-01&to=2027-02-02')->assertNotFound();
    hreActAs(7);
    DB::table('business_members')->insert(['user_id' => 7, 'business_id' => 3, 'status' => 'active', 'role' => 'staff', 'permissions' => '["hotel_front_desk"]']);
    $this->getJson('/api/v1/pos/hotel/reports/income/csv?from=2027-02-01&to=2027-02-02')->assertForbidden();
});
