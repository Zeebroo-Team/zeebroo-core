<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Pos\Http\Middleware\EnsureFeatureInPlan;
use Modules\Pos\Http\Middleware\EnsureSubscriptionSettled;

require_once __DIR__.'/../Support/pos_tables.php';

// A tour or taxi that a guest asks for with the QR code in the room, and the bill and hotel info on the same page.
const HGT_API = '/api/v1/pos/hotel';

beforeEach(function () {
    $this->travelTo('2026-12-30 08:00:00');
    Schema::create('businesses', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('user_id');
        $t->string('name');
        $t->boolean('has_unlimited_access')->default(true);
        $t->dateTime('trial_ends_at')->nullable();
        $t->timestamps();
    });
    Schema::create('payments', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        foreach (['payment_type', 'payment_status', 'stripe_subscription_id'] as $c) {
            $t->string($c)->nullable();
        }
        $t->dateTime('due_at')->nullable();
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
    Schema::create('products', fn (Blueprint $t) => $t->id());
    hotelPosTables();
    Schema::drop('restaurant_orders');
    Schema::disableForeignKeyConstraints();
    foreach (['Hotel/database/migrations/2026_12_3*', 'Pos/database/migrations/2026_06_02_100000_create_pos_customers_table',
        'Pos/database/migrations/2026_12_30_115000_*', 'Pos/database/migrations/2026_11_05_100000_*', 'CRM/database/migrations/2026_11_02_100000_*',
        'CRM/database/migrations/2026_11_05_100400_*', 'Restaurant/database/migrations/2026_06_*', 'Restaurant/database/migrations/2026_12_*'] as $pattern) {
        foreach (glob(base_path("Modules/$pattern.php")) ?: glob(base_path("Modules/$pattern")) as $file) {
            $migrations[basename($file)] = $file;
        }
    }
    // Ingredient purchasing needs suppliers and more, and SQLite cannot change an enum
    $migrations = array_filter($migrations, fn (string $f) => ! preg_match('/purchase|grn|served_to/', $f), ARRAY_FILTER_USE_KEY);
    ksort($migrations);
    foreach ($migrations as $file) {
        (require $file)->up();
    }

    DB::table('businesses')->insert([['id' => 3, 'user_id' => 1, 'name' => 'Sea View'], ['id' => 4, 'user_id' => 2, 'name' => 'Hill Top']]);
    DB::table('hotel_room_types')->insert(['id' => 1, 'business_id' => 3, 'name' => 'Double', 'max_guests' => 2, 'price_per_night' => 100]);
    DB::table('hotel_rooms')->insert([
        ['id' => 1, 'business_id' => 3, 'name' => '101', 'room_type_id' => 1],
        ['id' => 2, 'business_id' => 3, 'name' => '102', 'room_type_id' => 1],
    ]);
    $this->withoutMiddleware([EnsureSubscriptionSettled::class, EnsureFeatureInPlan::class]);
    $this->withHeader('X-Business-Id', '3');
    hgtActAs(1);
});

function hgtActAs(int $id): void
{
    $user = new User();
    $user->id = $id;
    test()->actingAs($user, 'sanctum');
}

/** The page is on, and a guest is in room 101 until 2 January. Returns [address of the page, stay, booking id]. */
function hgtGuest(array $over = [], array $booking = []): array
{
    test()->putJson(HGT_API.'/guest-page', $over + ['enabled' => true, 'requests' => true, 'problems' => true, 'tours' => true, 'bill' => true, 'item_ids' => []])->assertOk();
    $id = test()->postJson(HGT_API.'/bookings', $booking + ['check_in' => '2026-12-30', 'check_out' => '2027-01-02', 'total' => 300,
        'lines' => [['room_type_id' => 1, 'rooms' => 1, 'guests' => 2]], 'guest' => ['name' => 'Nimal']])->assertCreated()->json('data.id');
    test()->postJson(HGT_API."/bookings/$id/check-in", ['rooms' => array_slice([1, 2], 0, (int) DB::table('hotel_booking_lines')->where('booking_id', $id)->sum('rooms'))])->assertOk();
    $stay = DB::table('hotel_stays')->where('booking_id', $id)->orderBy('id')->first();
    test()->withCredentials()->withCookie('hotel_stay', "{$stay->id}.{$stay->guest_code}");

    return [parse_url(test()->postJson(HGT_API.'/guest-page/codes', ['rooms' => [1]])->json('data.0.url'), PHP_URL_PATH), $stay, $id];
}

function hgtService(array $over = []): int
{
    return test()->postJson(HGT_API.'/tours/services', $over + ['name' => 'City tour', 'kind' => 'tour', 'company' => 'City Cabs', 'price' => 50,
        'charge_per' => 'person', 'commission_type' => 'percent', 'commission_value' => 10])->assertCreated()->json('data.id');
}

function hgtAsk(string $url, int $service, array $over = [])
{
    return test()->postJson("$url/tours", $over + ['service_id' => $service, 'date' => '2026-12-31', 'time' => '09:00', 'people' => 2, 'price' => 100, 'pickup' => 'Lobby', 'note' => null]);
}

function hgtWaiting(): array
{
    return test()->getJson(HGT_API.'/tour-requests')->assertOk()->json('data.waiting');
}

it('shows the services and the days until the guest leaves, without the provider and commission', function () {
    $tour = hgtService();
    hgtService(['name' => 'Bad taxi', 'company' => 'Bad Cabs']);
    DB::table('hotel_tour_companies')->where('name', 'Bad Cabs')->update(['status' => 'blocked']);
    [$url] = hgtGuest();

    $res = $this->getJson("$url/tours")->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    expect($res->json('data.services'))->toEqual([['id' => $tour, 'name' => 'City tour', 'price' => 50, 'per_person' => true]])
        ->and(array_column($res->json('data.days'), 'value'))->toBe(['2026-12-30', '2026-12-31', '2027-01-01', '2027-01-02'])
        ->and($res->json('data.days.0.label'))->toBe('Today, 30 Dec')->and($res->json('data.days.2.label'))->toBe('Fri 1 Jan')->and($res->json('data.people'))->toBe(2)
        ->and($res->getContent())->not->toContain('City Cabs')->not->toContain('commission');
});

it('books a tour only after the staff accept it', function () {
    $service = hgtService();
    [$url, , $booking] = hgtGuest();

    $mine = hgtAsk($url, $service, ['note' => 'Child seat'])->assertOk()->json('data.requests.0');
    expect($mine)->toMatchArray(['name' => 'City tour', 'status' => 'sent', 'note' => 'Child seat', 'price' => null, 'tour' => ['Thu 31 Dec at 9:00 AM', '2 people', 'Pickup: Lobby', 'Price: 100.00']])
        ->and(DB::table('hotel_tours')->count())->toBe(0);
    hgtAsk($url, $service, ['note' => 'Child seat'])->assertOk(); // tapped twice
    expect(DB::table('hotel_guest_requests')->count())->toBe(1);

    $news = $this->getJson(HGT_API.'/alerts/guest')->assertOk()->json('data');
    expect($news['tours'])->toBe(1)->and($news['news'])->toHaveCount(1)
        ->and($news['news'][0])->toMatchArray(['kind' => 'tour', 'room' => '101', 'text' => 'City tour, Thu 31 Dec at 9:00 AM']);
    $row = hgtWaiting()[0];
    expect($row)->toMatchArray(['guest' => 'Nimal', 'room_name' => '101', 'company' => 'City Cabs', 'service_date' => '2026-12-31', 'service_time' => '09:00', 'people' => 2, 'price' => 100])
        ->and($this->getJson(HGT_API.'/requests')->json('data.waiting.0.tour.0'))->toBe('Thu 31 Dec at 9:00 AM');

    $this->postJson(HGT_API."/tour-requests/{$row['id']}/accept", ['price' => 120, 'pay_by' => 'room'])->assertOk()->assertJsonPath('data.waiting', []);
    $tour = DB::table('hotel_tours')->first();
    expect((float) $tour->price)->toBe(120.0)->and((float) $tour->commission)->toBe(12.0)->and($tour->notes)->toBe('Child seat')->and($tour->pickup)->toBe('Lobby')
        ->and((int) $tour->booking_id)->toBe($booking)->and($tour->status)->toBe('booked')
        ->and((float) $this->getJson(HGT_API."/bookings/$booking/bill")->json('data.booking.tours_total'))->toBe(120.0);
    $this->postJson(HGT_API."/tour-requests/{$row['id']}/accept", ['price' => 120, 'pay_by' => 'room'])->assertJsonValidationErrors(['request' => 'accepted already']);
    expect(DB::table('hotel_tours')->count())->toBe(1);

    // The guest sees the answer, the driver, and when it is over
    DB::table('hotel_tours')->update(['driver' => 'Kamal', 'vehicle_number' => 'CAB-1', 'service_time' => '10:30']);
    $mine = $this->getJson("$url/state")->json('data.requests.0');
    expect($mine['status'])->toBe('booked')->and($mine['tour'])->toBe(['Thu 31 Dec at 10:30 AM', '2 people', 'Pickup: Lobby', 'Price: 120.00 - goes on your bill', 'Driver: Kamal, CAB-1']);
    DB::table('hotel_tours')->update(['status' => 'cancelled']);
    expect($this->getJson("$url/state")->json('data.requests.0.status'))->toBe('cancelled');
});

it('keeps the price off the bill when the guest pays the provider, and books nothing when declined', function () {
    $service = hgtService();
    [$url, , $booking] = hgtGuest();
    hgtAsk($url, $service)->assertOk();
    hgtAsk($url, $service, ['time' => '11:00'])->assertOk();
    [$first, $second] = array_column(hgtWaiting(), 'id');

    $this->postJson(HGT_API."/tour-requests/$first/accept", ['price' => 100, 'pay_by' => 'direct'])->assertOk();
    $this->postJson(HGT_API."/tour-requests/$second/decline")->assertOk();
    $this->postJson(HGT_API."/tour-requests/$second/accept", ['price' => 1, 'pay_by' => 'room'])->assertJsonValidationErrors(['request' => 'declined already']);
    $mine = collect($this->getJson("$url/state")->json('data.requests'))->keyBy('id');
    expect($mine[$first]['tour'])->toContain('Price: 100.00 - pay the driver or guide')->and($mine[$second]['status'])->toBe('declined')
        ->and(DB::table('hotel_tours')->count())->toBe(1)->and((float) $this->getJson(HGT_API."/bookings/$booking/bill")->json('data.booking.tours_total'))->toBe(0.0);
});

it('refuses a wrong day, time, price or service', function () {
    $service = hgtService();
    [$url] = hgtGuest();
    hgtAsk($url, $service, ['date' => '2027-01-03'])->assertJsonValidationErrors('date');
    hgtAsk($url, $service, ['date' => '2026-12-29'])->assertJsonValidationErrors('time');
    hgtAsk($url, $service, ['date' => '2026-12-30', 'time' => '07:00'])->assertJsonValidationErrors('time');
    hgtAsk($url, $service, ['price' => 1])->assertJsonValidationErrors('price');
    hgtAsk($url, $service, ['people' => 51])->assertJsonValidationErrors('people');
    DB::table('hotel_tour_services')->insert(['id' => 99, 'business_id' => 4, 'company_id' => 1, 'name' => 'Other hotel', 'kind' => 'taxi', 'price' => 100]);
    hgtAsk($url, 99)->assertJsonValidationErrors('service_id');
    expect(DB::table('hotel_guest_requests')->count())->toBe(0);

    foreach (['09:00', '10:00', '11:00'] as $time) {
        hgtAsk($url, $service, ['time' => $time])->assertOk();
    }
    hgtAsk($url, $service, ['time' => '12:00'])->assertJsonValidationErrors('service_id');

    // The provider was blocked, the day passed, or the guest left, after the guest asked
    $id = hgtWaiting()[0]['id'];
    $accept = fn () => $this->postJson(HGT_API."/tour-requests/$id/accept", ['price' => 100, 'pay_by' => 'room']);
    DB::table('hotel_tour_companies')->update(['status' => 'blocked']);
    $accept()->assertJsonValidationErrors(['request' => 'blocked']);
    DB::table('hotel_tour_companies')->update(['status' => 'approved']);
    DB::table('hotel_bookings')->update(['status' => 'checked_out']);
    $accept()->assertJsonValidationErrors(['request' => 'left']);
    DB::table('hotel_bookings')->update(['status' => 'checked_in']);
    $this->travelTo('2027-01-01 08:00:00');
    $accept()->assertJsonValidationErrors(['request' => 'passed']);
    DB::table('hotel_tour_services')->delete();
    expect(hgtWaiting()[0]['company'])->toBeNull();
    expect(DB::table('hotel_tours')->count())->toBe(0);
});

it('lets only the front desk and the tour desk answer', function () {
    $service = hgtService();
    [$url] = hgtGuest();
    hgtAsk($url, $service)->assertOk();
    $id = hgtWaiting()[0]['id'];
    foreach ([20 => 'hotel_tours', 21 => 'hotel_front_desk', 22 => 'hotel_housekeeping'] as $user => $permission) {
        DB::table('business_members')->insert(['user_id' => $user, 'business_id' => 3, 'permissions' => json_encode([$permission]), 'status' => 'active']);
    }
    hgtActAs(22);
    $this->getJson(HGT_API.'/tour-requests')->assertForbidden();
    expect($this->getJson(HGT_API.'/alerts/guest')->assertOk()->json('data.tours'))->toBe(0);
    hgtActAs(21);
    $this->getJson(HGT_API.'/tour-requests')->assertOk();
    hgtActAs(20);
    expect($this->getJson(HGT_API.'/alerts/guest')->assertOk()->json('data.tours'))->toBe(1);
    $this->postJson(HGT_API."/tour-requests/$id/decline")->assertOk();
});

it('accepts a tour from an older app in Guest Requests, and never finishes it there', function () {
    $service = hgtService();
    [$url] = hgtGuest();
    hgtAsk($url, $service)->assertOk();
    $id = hgtWaiting()[0]['id'];
    $this->postJson(HGT_API."/requests/$id/finish")->assertJsonValidationErrors('request');
    $this->postJson(HGT_API."/requests/$id/accept")->assertOk();
    expect(DB::table('hotel_tours')->value('pay_by'))->toBe('room')->and((float) DB::table('hotel_tours')->value('price'))->toBe(100.0);
});

it('shows the same bill as the desk, and only after the code', function () {
    [$url, , $booking] = hgtGuest();
    $this->postJson(HGT_API."/bookings/$booking/charges", ['name' => 'Laundry', 'price' => 20, 'quantity' => 2])->assertOk();
    $this->postJson(HGT_API."/bookings/$booking/bill/payments", ['amount' => 100, 'method' => 'cash', 'paid_total' => 0])->assertOk();

    $res = $this->getJson("$url/bill")->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    expect($res->json('data.rooms'))->toBeNull()
        ->and($res->json('data.lines.0.amount'))->toBe('300.00')
        ->and($res->json('data.lines.1'))->toBe(['name' => 'Laundry x 2', 'text' => '30 Dec', 'amount' => '40.00'])
        ->and($res->json('data.sums'))->toBe([['name' => 'Total', 'amount' => '340.00', 'strong' => true], ['name' => 'Paid, Cash, 30 Dec', 'amount' => '- 100.00', 'strong' => false]])
        ->and($res->json('data.due'))->toBe(['name' => 'To pay', 'amount' => '240.00'])
        ->and($res->getContent())->not->toContain('Nimal');

    $this->withCookie('hotel_stay', '1.0000')->getJson("$url/bill")->assertForbidden();
});

it('hides what a company pays from the guest', function () {
    $company = DB::table('hotel_companies')->insertGetId(['business_id' => 3, 'name' => 'Lanka Travels', 'kind' => 'agent', 'is_active' => true]);
    [$url, , $booking] = hgtGuest([], ['lines' => [['room_type_id' => 1, 'rooms' => 2, 'guests' => 4]], 'total' => 600]);
    DB::table('hotel_bookings')->where('id', $booking)->update(['company_id' => $company, 'bill_to' => 'stay', 'service_percent' => 10]);
    $this->postJson(HGT_API."/bookings/$booking/charges", ['name' => 'Laundry', 'price' => 20, 'quantity' => 1])->assertOk();

    $bill = $this->getJson("$url/bill")->assertOk()->json('data');
    expect($bill['rooms'])->toBe('One bill for rooms 101 and 102')->and($bill['lines'][0])->toBe(['name' => 'Rooms', 'text' => null, 'amount' => null])
        ->and($bill['lines'][1]['amount'])->toBe('20.00')->and($bill['due'])->toBe(['name' => 'To pay', 'amount' => '22.00'])
        ->and($bill['sums'])->toBe([['name' => 'Service charge and tax', 'amount' => '2.00', 'strong' => false], ['name' => 'Your part', 'amount' => '22.00', 'strong' => true]])
        ->and(json_encode($bill))->not->toContain('600')->not->toContain('Lanka');

    DB::table('hotel_bookings')->where('id', $booking)->update(['bill_to' => 'all']);
    $bill = $this->getJson("$url/bill")->assertOk()->json('data');
    expect(array_filter(array_column($bill['lines'], 'amount')))->toBe([])->and($bill['sums'])->toBe([])->and($bill['due']['amount'])->toBe('0.00');
});

it('is off until the hotel turns it on', function () {
    $service = hgtService();
    [$url] = hgtGuest(['tours' => false, 'bill' => false]);
    expect($this->getJson("$url/state")->json('data.can'))->toMatchArray(['tours' => false, 'bill' => false]);
    $this->getJson("$url/tours")->assertUnprocessable();
    $this->getJson("$url/bill")->assertUnprocessable();
    hgtAsk($url, $service)->assertUnprocessable();
    $body = ['enabled' => true, 'requests' => true, 'problems' => true, 'item_ids' => []];
    $this->putJson(HGT_API.'/guest-page', $body + ['tours' => true, 'bill' => true])->assertJsonPath('data.settings.tours', true)->assertJsonPath('data.has_tours', true);
    $this->putJson(HGT_API.'/guest-page', $body)->assertJsonPath('data.settings.bill', true); // an older app does not know it
    DB::table('hotel_tour_services')->delete();
    expect($this->getJson("$url/state")->json('data.can.tours'))->toBeFalse(); // nothing to choose
});

it('shows each part in the preview, and hotel info to everybody', function () {
    hgtService(['price' => 77]);
    [$url] = hgtGuest(['breakfast' => '7 to 10 AM']);
    $page = $this->get($url)->assertOk()->getContent();
    expect($page)->toContain('Hotel info')->toContain('7 to 10 AM')->toContain('Book a tour or taxi')->toContain('My bill')->not->toContain('@json');

    $show = fn (?string $tab, array $over = []) => $this->postJson(HGT_API.'/guest-page/preview', $over + ['view' => 'after', 'tab' => $tab, 'enabled' => true, 'requests' => true,
        'problems' => true, 'tours' => true, 'bill' => true, 'item_ids' => [], 'breakfast' => '7 to 10 AM'])->assertOk()->json('data.html');
    expect($show('tour'))->toContain('77.00 per person')->toMatch('/id="tour">/')->toMatch('/id="ask" hidden/')->not->toContain('<script>')
        ->and($show('bill'))->toContain('To pay')->toMatch('/id="bill">/')->and($show('info'))->toMatch('/id="info">/')
        ->and($show('bill', ['bill' => false]))->toMatch('/id="sheet" class="sheet" hidden/')->not->toContain('To pay') // turned off: the home screen
        ->and($show(null))->toMatch('/id="info" hidden/')->toMatch('/id="sheet" class="sheet" hidden/');
});
