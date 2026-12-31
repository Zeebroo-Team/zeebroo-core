<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelBooking;
use Modules\Hotel\Services\HotelBillPdfService;
use Modules\Pos\Http\Middleware\EnsureFeatureInPlan;
use Modules\Pos\Http\Middleware\EnsureSubscriptionSettled;

require_once __DIR__.'/../Support/pos_tables.php';

const HSC_API = '/api/v1/pos/hotel';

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
    // Double: 1 guest in the price, 20 a night for the second. Family: everybody is in the price
    DB::table('hotel_room_types')->insert([
        ['id' => 1, 'business_id' => 3, 'name' => 'Double', 'max_guests' => 2, 'price_per_night' => 100, 'included_guests' => 1, 'extra_guest_price' => 20],
        ['id' => 2, 'business_id' => 3, 'name' => 'Family', 'max_guests' => 4, 'price_per_night' => 200, 'included_guests' => null, 'extra_guest_price' => null],
    ]);
    DB::table('hotel_rooms')->insert([
        ['id' => 1, 'business_id' => 3, 'name' => '101', 'room_type_id' => 1],
        ['id' => 2, 'business_id' => 3, 'name' => '102', 'room_type_id' => 1],
        ['id' => 3, 'business_id' => 3, 'name' => '201', 'room_type_id' => 2],
    ]);
    DB::table('hotel_packages')->insert(['id' => 1, 'business_id' => 3, 'name' => 'Breakfast', 'price' => 10, 'charge_per' => 'person']);
    $this->withoutMiddleware([EnsureSubscriptionSettled::class, EnsureFeatureInPlan::class]);
    $this->withHeader('X-Business-Id', '3');
    hscActAs(1);
});

function hscActAs(int $id): void
{
    $user = new User();
    $user->id = $id;
    $user->name = 'Kamal';
    test()->actingAs($user, 'sanctum');
}

/** Two nights in doubles from 30 December. */
function hscBody(array $over = [], int $rooms = 1, ?int $guests = null, ?bool $charge = null): array
{
    return $over + ['check_in' => '2026-12-30', 'check_out' => '2027-01-01', 'total' => 200 * $rooms, 'guest' => ['name' => 'Nimal'],
        'lines' => [['room_type_id' => 1, 'rooms' => $rooms, 'guests' => $guests ?? $rooms] + ($charge === null ? [] : ['charge_extra' => $charge])]];
}

/** A guest who is checked in. @return array<string, mixed> the booking */
function hscStay(array $body, array $rooms = [1]): array
{
    $id = test()->postJson(HSC_API.'/bookings', $body)->assertCreated()->json('data.id');

    return test()->postJson(HSC_API."/bookings/$id/check-in", ['rooms' => $rooms])->assertOk()->json('data');
}

function hscQuote(int $booking, array $guests, bool $charge = true)
{
    return test()->getJson(HSC_API."/bookings/$booking/guest-count?".http_build_query(['guests' => $guests, 'charge' => (int) $charge]));
}

function hscGuests(int $booking, int $guests, float $total, bool $charge = true)
{
    $line = DB::table('hotel_booking_lines')->where('booking_id', $booking)->value('id');

    return test()->putJson(HSC_API."/bookings/$booking/guest-count", ['guests' => [$line => $guests], 'charge' => $charge, 'total' => $total]);
}

it('charges extra guests in a new booking, or makes them free', function () {
    $this->postJson(HSC_API.'/bookings', hscBody(guests: 2, charge: true))->assertJsonValidationErrors('total');
    $this->postJson(HSC_API.'/bookings', hscBody(['total' => 240], guests: 2, charge: true))->assertCreated()
        ->assertJsonPath('data.lines.0.extra_per_night', 20)->assertJsonPath('data.lines.0.normal_total', 240);
    // Free, and an older app that does not know the charge
    foreach ([false, null] as $charge) {
        $free = $this->postJson(HSC_API.'/bookings', hscBody(['check_in' => '2027-01-05', 'check_out' => '2027-01-07'], guests: 2, charge: $charge))->assertCreated()->json('data');
    }
    $body = fn (float $total, ?bool $charge) => hscBody(['check_in' => '2027-01-05', 'check_out' => '2027-01-07', 'total' => $total], guests: 2, charge: $charge);
    $put = fn (array $b) => $this->putJson(HSC_API."/bookings/{$free['id']}", $b);
    DB::table('hotel_room_types')->where('id', 1)->update(['price_per_night' => 500]);
    $put($body(200, null))->assertOk(); // unchanged: keeps its price
    $put($body(200, false))->assertOk();
    $put($body(1040, true))->assertOk()->assertJsonPath('data.total', 1040);
    $put($body(1040, true))->assertOk();
});

it('adds a guest from today on, charged or free', function () {
    $id = hscStay(hscBody(['package_id' => 1, 'total' => 220]))['id'];
    $this->travelTo('2026-12-31 08:00:00'); // one of two nights is left
    $line = DB::table('hotel_booking_lines')->value('id');

    hscQuote($id, [])->assertOk()->assertJsonPath('data.total', 220)->assertJsonPath('data.nights', 1)->assertJsonPath('data.lines.0.max', 2);
    hscQuote($id, [$line => 2])->assertJsonPath('data.total', 250)->assertJsonPath('data.extra', 20); // 20 + breakfast 10
    hscQuote($id, [$line => 2], false)->assertJsonPath('data.total', 230);
    hscQuote($id, [$line => 3])->assertJsonValidationErrors('guests');
    expect((float) DB::table('hotel_bookings')->value('total'))->toBe(220.0);

    hscGuests($id, 2, 240)->assertJsonValidationErrors('total');
    hscGuests($id, 2, 250)->assertOk()->assertJsonPath('data.lines.0.guests', 2)->assertJsonPath('data.lines.0.extra_per_night', 20);
    expect(DB::table('hotel_bill_events')->latest('id')->first())->text->toBe('Guests changed from 1 to 2, stay price 220.00 to 250.00')->user_name->toBe('Kamal');

    // One more night: 100 + 20 + 2 breakfasts
    expect($this->getJson(HSC_API."/bookings/$id/departure?check_out=2027-01-02")->json('data.total'))->toEqual(390);
    // The guest left again
    hscGuests($id, 1, 220)->assertOk()->assertJsonPath('data.lines.0.extra_per_night', 0);
    hscGuests($id, 2, 230, false)->assertOk()->assertJsonPath('data.lines.0.extra_per_night', 0);
});

it('changes the guests without a price when no nights are left', function () {
    $id = hscStay(hscBody())['id'];
    $this->travelTo('2027-01-01 08:00:00');
    hscGuests($id, 2, 200)->assertOk()->assertJsonPath('data.total', 200)->assertJsonPath('data.lines.0.guests', 2);
});

it('moves a guest at the same price or at the price of the new room', function () {
    $b = hscStay(hscBody(['total' => 240], guests: 2, charge: true));
    $url = HSC_API."/stays/{$b['stays'][0]['id']}/move";
    $this->travelTo('2026-12-31 08:00:00');
    $clean = fn () => DB::table('hotel_rooms')->update(['condition' => 'clean']);

    $this->getJson("$url?room_id=2")->assertOk()->assertJsonPath('data.total', 240); // same type
    // Tonight 200 in place of 100 + 20
    $this->getJson("$url?room_id=3")->assertJsonPath('data.total', 320);
    $this->postJson($url, ['room_id' => 3, 'charge' => true])->assertJsonValidationErrors('total');
    $this->postJson($url, ['room_id' => 3, 'charge' => true, 'total' => 300])->assertJsonValidationErrors('total');
    $this->postJson($url, ['room_id' => 3])->assertOk()->assertJsonPath('data.total', 240)->assertJsonPath('data.lines.0.type_name', 'Double');
    // The family room holds 4, also while the price is that of a double
    hscQuote($b['id'], [])->assertJsonPath('data.lines.0.max', 4);

    // Back to a double: the guest pays for a double already, so nothing changes
    $clean();
    $this->getJson("$url?room_id=1")->assertJsonPath('data.total', 240);
    $this->postJson($url, ['room_id' => 1])->assertOk();
    $clean();
    $this->postJson($url, ['room_id' => 3, 'charge' => true, 'total' => 320])->assertOk()->assertJsonPath('data.total', 320)
        ->assertJsonPath('data.lines.0.type_name', 'Family')->assertJsonPath('data.lines.0.extra_per_night', 0)->assertJsonCount(1, 'data.lines');
    expect($this->getJson(HSC_API."/bookings/{$b['id']}/departure?check_out=2027-01-02")->json('data.total'))->toEqual(520); // added nights cost the new price
});

it('moves one of two rooms to a line of its own and back', function () {
    $b = hscStay(hscBody(['total' => 440], 2, 3, true), [1, 2]);
    $url = HSC_API."/stays/{$b['stays'][0]['id']}/move";
    $this->postJson($url, ['room_id' => 3, 'charge' => true, 'total' => 640])->assertOk();
    $lines = DB::table('hotel_booking_lines')->orderBy('room_type_id')->get();
    expect($lines->pluck('rooms')->all())->toBe([1, 1])->and($lines->pluck('guests')->all())->toBe([2, 1])
        ->and($lines->sum('total'))->toEqual(640)->and((float) $lines[0]->extra_per_night)->toBe(20.0);

    DB::table('hotel_rooms')->update(['condition' => 'clean']);
    $this->postJson($url, ['room_id' => 1, 'charge' => true, 'total' => 440])->assertOk()->assertJsonCount(1, 'data.lines')
        ->assertJsonPath('data.lines.0.rooms', 2)->assertJsonPath('data.lines.0.guests', 3)->assertJsonPath('data.lines.0.total', 440);
});

it('keeps a guest checked in before the update on the booked price', function () {
    $b = hscStay(hscBody());
    DB::table('hotel_stays')->update(['price_type_id' => null, 'room_type_id' => 2, 'room_id' => 3]); // moved earlier at the same price
    $this->getJson(HSC_API."/stays/{$b['stays'][0]['id']}/move?room_id=2")->assertOk()->assertJsonPath('data.total', 200);
    hscQuote($b['id'], [])->assertJsonPath('data.lines.0.max', 4);
});

it('adds the hotel price to a website booking and never goes below what was paid there', function () {
    $b = hscStay(hscBody(['total' => 180, 'source' => ['key' => 'agoda', 'price' => 180, 'paid' => 180]]));
    hscGuests($b['id'], 2, 220)->assertOk()->assertJsonPath('data.source.price', 220)->assertJsonPath('data.website_total', 180)->assertJsonPath('data.guest_total', 40);
    hscGuests($b['id'], 1, 180)->assertOk()->assertJsonPath('data.guest_total', 0);
});

it('uses the price of the company in the new room', function () {
    $company = DB::table('hotel_companies')->insertGetId(['business_id' => 3, 'name' => 'Lanka Travels', 'kind' => 'agent', 'discount_percent' => 10, 'is_active' => true]);
    $b = hscStay(hscBody(['total' => 180, 'company_id' => $company, 'bill_to' => 'stay']));
    $this->getJson(HSC_API."/stays/{$b['stays'][0]['id']}/move?room_id=3")->assertOk()->assertJsonPath('data.total', 360);
});

it('is for the front desk of the same hotel, while the guest is in', function () {
    $b = hscStay(hscBody());
    $waiting = $this->postJson(HSC_API.'/bookings', hscBody())->json('data.id');
    hscQuote($waiting, [])->assertJsonValidationErrors('status');
    hscGuests($waiting, 2, 240)->assertJsonValidationErrors('status');

    DB::table('business_members')->insert(['user_id' => 8, 'business_id' => 3, 'role' => 'staff', 'status' => 'active', 'permissions' => json_encode(['hotel_bookings'])]);
    hscActAs(8);
    hscQuote($b['id'], [])->assertForbidden();
    hscActAs(2);
    $this->withHeader('X-Business-Id', '4');
    hscQuote($b['id'], [])->assertNotFound();
    $this->getJson(HSC_API."/stays/{$b['stays'][0]['id']}/move?room_id=3")->assertNotFound();
});

it('saves the extra guest price on a room type', function () {
    $body = ['name' => 'Suite', 'max_guests' => 3, 'price_per_night' => 300];
    $this->postJson(HSC_API.'/room-types', $body + ['included_guests' => 4, 'extra_guest_price' => 5])->assertJsonValidationErrors('included_guests');
    $id = $this->postJson(HSC_API.'/room-types', $body + ['included_guests' => 2, 'extra_guest_price' => 50])->assertCreated()->assertJsonPath('data.extra_guest_price', 50)->json('data.id');
    $this->putJson(HSC_API."/room-types/$id", $body)->assertOk()->assertJsonPath('data.included_guests', 2); // an older app keeps it
    $this->putJson(HSC_API."/room-types/$id", $body + ['included_guests' => null, 'extra_guest_price' => null])->assertOk()->assertJsonPath('data.extra_guest_price', null);
});

function hscRoom(int $booking, array $body, bool $save = true)
{
    $url = HSC_API."/bookings/$booking/rooms";

    return $save ? test()->postJson($url, $body) : test()->getJson("$url?".http_build_query(array_map(fn ($v) => is_bool($v) ? (int) $v : $v, $body)));
}

it('adds a room from today on the same bill', function () {
    $id = hscStay(hscBody(['check_out' => '2027-01-03', 'total' => 440, 'package_id' => 1]))['id']; // 4 nights: 100 + breakfast 10
    $this->travelTo('2027-01-01 08:00:00'); // two are left

    // 2 x (200 + breakfast for 3)
    hscRoom($id, ['room_id' => 3, 'guests' => 3], false)->assertOk()->assertJsonPath('data', ['total' => 900, 'nights' => 2, 'extra' => 0, 'max' => 4]);
    hscRoom($id, ['room_id' => 3, 'guests' => 5], false)->assertJsonValidationErrors('guests');
    hscRoom($id, ['room_id' => 1, 'guests' => 1, 'total' => 660])->assertStatus(422); // the guest is in it
    hscRoom($id, ['room_id' => 3, 'guests' => 3, 'total' => 800])->assertJsonValidationErrors('total');
    expect(DB::table('hotel_stays')->count())->toBe(1);

    hscRoom($id, ['room_id' => 3, 'guests' => 3, 'total' => 900])->assertOk()->assertJsonCount(2, 'data.lines')->assertJsonCount(2, 'data.stays')->assertJsonPath('data.package_total', 100);
    expect(DB::table('hotel_bill_events')->latest('id')->value('text'))->toBe('Room 201 added for 3 guests, stay price 440.00 to 900.00')
        ->and($this->getJson(HSC_API.'/rooms')->json('data.2.is_occupied'))->toBeTrue();

    // One night less takes off that night: 100 + 200 + 4 breakfasts, not a quarter of the whole price
    $url = HSC_API."/bookings/$id/departure";
    expect($this->getJson("$url?check_out=2027-01-02")->json('data.total'))->toEqual(560);
    // One more night and back again
    $this->putJson($url, ['check_out' => '2027-01-04', 'total' => 1240])->assertOk();
    $this->putJson($url, ['check_out' => '2027-01-03', 'total' => 900])->assertOk();

    // The nights before today were one room
    $this->travelTo('2027-01-02 08:00:00');
    $calendar = $this->getJson(HSC_API.'/calendar?from=2026-12-30&days=4')->json('data.types');
    expect(collect($calendar)->firstWhere('id', 2)['free'])->toBe([1, 1, 0, 0]);
    $this->postJson(HSC_API."/bookings/$id/check-out", ['total' => 900, 'paid_total' => 0, 'paid_amount' => 900, 'paid_method' => 'cash'])->assertOk();
    expect(DB::table('hotel_stays')->whereNull('left_on')->count())->toBe(0);
});

it('counts an added room in the reports from its first night', function () {
    $id = hscStay(hscBody())['id'];
    $this->travelTo('2026-12-31 08:00:00');
    hscRoom($id, ['room_id' => 2, 'guests' => 2, 'charge' => true, 'total' => 320])->assertOk()->assertJsonCount(1, 'data.lines')
        ->assertJsonPath('data.lines.0.rooms', 2)->assertJsonPath('data.lines.0.guests', 3)->assertJsonPath('data.lines.0.extra_per_night', 20);
    $report = $this->getJson(HSC_API.'/reports/room-types?from=2026-12-30&to=2026-12-31')->assertOk()->json('data');
    expect($report['totals']['nights'])->toBe(3);
});

it('adds an extra guest in the new room for free', function () {
    $id = hscStay(hscBody())['id'];
    hscRoom($id, ['room_id' => 2, 'guests' => 2, 'charge' => true], false)->assertJsonPath('data.total', 440)->assertJsonPath('data.extra', 20);
    hscRoom($id, ['room_id' => 2, 'guests' => 2, 'charge' => false, 'total' => 400])->assertOk()->assertJsonPath('data.lines.0.extra_per_night', 0);
});

it('does not add a room that is booked, dirty, or on the last day', function () {
    $id = hscStay(hscBody())['id'];
    DB::table('hotel_rooms')->where('id', 2)->update(['condition' => 'dirty']);
    hscRoom($id, ['room_id' => 2, 'guests' => 1, 'total' => 400])->assertJsonValidationErrors('rooms');
    $this->postJson(HSC_API.'/bookings', ['check_in' => '2026-12-31', 'lines' => [['room_type_id' => 2, 'rooms' => 1, 'guests' => 1]]] + hscBody())->assertCreated();
    hscRoom($id, ['room_id' => 3, 'guests' => 1], false)->assertJsonValidationErrors('lines');

    hscActAs(2);
    $this->withHeader('X-Business-Id', '4');
    hscRoom($id, ['room_id' => 3, 'guests' => 1], false)->assertNotFound();
    hscActAs(1);
    $this->withHeader('X-Business-Id', '3');
    $this->travelTo('2027-01-01 08:00:00');
    hscRoom($id, ['room_id' => 3, 'guests' => 1], false)->assertJsonValidationErrors('rooms');
});

it('takes off the right price when a guest was added and the stay gets shorter', function () {
    $id = hscStay(hscBody(['check_out' => '2027-01-03', 'total' => 400]))['id'];
    $this->travelTo('2027-01-01 08:00:00');
    hscGuests($id, 2, 440)->assertOk();
    expect($this->getJson(HSC_API."/bookings/$id/departure?check_out=2027-01-02")->json('data.total'))->toEqual(320);
});

it('adds a room to a website booking at the hotel price', function () {
    $id = hscStay(hscBody(['total' => 180, 'source' => ['key' => 'agoda', 'price' => 180, 'paid' => 180]]))['id'];
    hscRoom($id, ['room_id' => 2, 'guests' => 1, 'total' => 380])->assertOk()->assertJsonPath('data.website_total', 180)->assertJsonPath('data.guest_total', 200);
    $this->putJson(HSC_API."/bookings/$id/departure", ['check_out' => '2026-12-31', 'total' => 180])->assertOk()->assertJsonPath('data.guest_total', 0);
});

it('tells how the price is made up', function () {
    $id = $this->postJson(HSC_API.'/bookings', hscBody(['total' => 280, 'package_id' => 1], guests: 2, charge: true))->assertCreated()
        ->assertJsonPath('data.lines.0.extra_guests', 1)->assertJsonPath('data.lines.0.is_changed', false)->assertJsonPath('data.package_per', 'person')->json('data.id');
    $this->postJson(HSC_API."/bookings/$id/check-in", ['rooms' => [1]])->assertOk();
    hscGuests($id, 1, 220)->assertOk()->assertJsonPath('data.lines.0.is_changed', true)->assertJsonPath('data.package_per', null);

    // The price of an extra guest was changed after the booking
    DB::table('hotel_booking_lines')->update(['guests' => 2, 'extra_per_night' => 20]);
    DB::table('hotel_room_types')->where('id', 1)->update(['extra_guest_price' => 30]);
    $this->getJson(HSC_API."/bookings/$id")->assertJsonPath('data.lines.0.extra_guests', null)->assertJsonPath('data.lines.0.extra_per_night', 20);
});

it('shows the calculation on the emailed bill', function () {
    $id = $this->postJson(HSC_API.'/bookings', hscBody(['total' => 280, 'package_id' => 1], guests: 2, charge: true))->assertCreated()->json('data.id');
    DB::table('hotel_bookings')->update(['service_percent' => 10, 'tax_lines' => json_encode([['name' => 'VAT', 'type' => 'percent', 'value' => 18], ['name' => 'City tax', 'type' => 'flat', 'value' => 5]])]);
    $html = fn () => app(HotelBillPdfService::class)->html(Business::find(3), HotelBooking::with(HotelBooking::PARTS)->find($id));
    expect($html())->toContain('1 room x 2 nights x 100.00 on average')->toContain('Extra guests')->toContain('1 x 2 nights x 20.00')->toContain('2 guests x 2 nights x 10.00')
        ->toContain('10% of 280.00')->toContain('18% of 308.00')->toContain('City tax');

    // Changed during the stay: the nights do not all cost the same
    $this->postJson(HSC_API."/bookings/$id/check-in", ['rooms' => [1]])->assertOk();
    $this->travelTo('2026-12-31 08:00:00');
    hscGuests($id, 1, 250)->assertOk();
    expect($html())->not->toContain('on average')->not->toContain('guests x')->toContain('220.00')->toContain('10% of 250.00');
});
