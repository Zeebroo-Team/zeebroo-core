<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Hotel\Models\HotelStay;
use Modules\Pos\Http\Middleware\EnsureFeatureInPlan;
use Modules\Pos\Http\Middleware\EnsureSubscriptionSettled;

require_once __DIR__.'/../Support/pos_tables.php';

const HGP_API = '/api/v1/pos/hotel';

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
        $t->string('payment_type')->nullable();
        $t->string('payment_status')->nullable();
        $t->string('stripe_subscription_id')->nullable();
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
        'Hotel/database/migrations/2026_12_31_170000_add_kind_to_hotel_charge_items.php',
        'Hotel/database/migrations/2026_12_31_180000_create_hotel_guest_requests_table.php',
        'Hotel/database/migrations/2027_01_01_110000_add_item_to_hotel_guest_requests.php',
        'Hotel/database/migrations/2026_12_30_190000_create_hotel_room_problems_table.php',
        'Hotel/database/migrations/2026_12_31_220000_add_guest_page_to_hotel_guest_requests.php',
        'Hotel/database/migrations/2026_12_31_230000_add_food_to_hotel_guest_requests.php',
        'Hotel/database/migrations/2026_12_31_240000_add_tour_to_hotel_guest_requests.php',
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
    DB::table('hotel_charge_items')->insert([
        ['id' => 1, 'business_id' => 3, 'name' => 'Laundry', 'kind' => 'paid', 'price' => 500],
        ['id' => 2, 'business_id' => 3, 'name' => 'Towel', 'kind' => 'free', 'price' => 0],
        ['id' => 3, 'business_id' => 3, 'name' => 'Iron', 'kind' => 'lend', 'price' => 0],
        ['id' => 9, 'business_id' => 4, 'name' => 'Other hotel', 'kind' => 'paid', 'price' => 1],
    ]);
    $this->withoutMiddleware([EnsureSubscriptionSettled::class, EnsureFeatureInPlan::class]);
    $this->withHeader('X-Business-Id', '3');
    hgpActAs(1);
});

function hgpActAs(int $id): void
{
    $user = new User();
    $user->id = $id;
    test()->actingAs($user, 'sanctum');
}

/** Turn the page on. */
function hgpOn(array $over = []): array
{
    return test()->putJson(HGP_API.'/guest-page', $over + ['enabled' => true, 'requests' => true, 'problems' => true, 'item_ids' => [1, 2, 3],
        'wifi_name' => 'SeaView', 'wifi_password' => 'secret-wifi', 'breakfast' => '7 to 10 AM', 'phone' => '011 222', 'about' => null])->assertOk()->json('data');
}

/** Checked in for two nights. Returns the stay of the first room. */
function hgpStay(array $rooms = [1]): object
{
    $n = count($rooms);
    $id = test()->postJson(HGP_API.'/bookings', ['check_in' => '2026-12-30', 'check_out' => '2027-01-01', 'total' => 200 * $n,
        'lines' => [['room_type_id' => 1, 'rooms' => $n, 'guests' => $n]], 'guest' => ['name' => 'Nimal']])->assertCreated()->json('data.id');
    test()->postJson(HGP_API."/bookings/$id/check-in", ['rooms' => $rooms])->assertOk();

    return DB::table('hotel_stays')->where('booking_id', $id)->where('room_id', $rooms[0])->first();
}

function hgpUrl(int $room = 1): string
{
    return parse_url(test()->postJson(HGP_API.'/guest-page/codes', ['rooms' => [$room]])->assertOk()->json('data.0.url'), PHP_URL_PATH);
}

/** The phone of a guest that has been let in. */
function hgpPhone(object $stay): object
{
    return test()->withCredentials()->withCookie('hotel_stay', "{$stay->id}.{$stay->guest_code}");
}

function hgpWrong(object $stay): string
{
    return $stay->guest_code === '0000' ? '1111' : '0000';
}

it('is off until the hotel turns it on, and offers free items first', function () {
    $data = $this->getJson(HGP_API.'/guest-page')->assertOk()->json('data');
    expect($data['settings']['enabled'])->toBeFalse()->and($data['settings']['item_ids'])->toEqualCanonicalizing([2, 3]);
    $url = hgpUrl();
    $this->get($url)->assertNotFound()->assertSee('Page not available');
    hgpOn();
    $this->get($url)->assertOk()->assertSee('Room 101')->assertSee('7 to 10 AM')->assertDontSee('secret-wifi');
    $this->get('/room/'.str_repeat('a', 32))->assertNotFound();
});

it('stops when the plan of the hotel has ended', function () {
    hgpOn();
    $url = hgpUrl();
    DB::table('businesses')->where('id', 3)->update(['trial_ends_at' => '2026-12-01 00:00:00']);
    $this->get($url)->assertNotFound();
    $this->getJson("$url/state")->assertNotFound();
});

it('keeps the QR code of a room until a new one is made', function () {
    hgpOn();
    $url = hgpUrl();
    expect(hgpUrl())->toBe($url)->and(hgpUrl(2))->not->toBe($url);
    $this->postJson(HGP_API.'/guest-page/rooms/1/new-qr')->assertOk();
    $this->get($url)->assertNotFound();
    $this->get(hgpUrl())->assertOk();
});

it('lets the guest in with the code, and answers the same for an empty room', function () {
    hgpOn();
    $empty = $this->postJson(hgpUrl(2).'/code', ['code' => '1234'])->assertUnprocessable()->json();
    $stay = hgpStay();
    $url = hgpUrl();
    expect($stay->guest_code)->toMatch('/^\d{4}$/')
        ->and($this->getJson("$url/state")->assertOk()->json('data'))->toBeNull()
        ->and($this->postJson("$url/code", ['code' => hgpWrong($stay)])->assertUnprocessable()->json())->toBe($empty);
    $res = $this->postJson("$url/code", ['code' => $stay->guest_code])->assertOk()->assertCookie('hotel_stay', "{$stay->id}.{$stay->guest_code}");
    expect($res->json('data.wifi.password'))->toBe('secret-wifi')->and($res->getContent())->not->toContain('Nimal');
    $cookie = $res->getCookie('hotel_stay', true);
    expect($cookie->isHttpOnly())->toBeTrue()->and($cookie->getPath())->toBe($url);
});

it('locks after five wrong codes, and a new code opens it again', function () {
    hgpOn();
    $stay = hgpStay();
    $url = hgpUrl();
    foreach (range(1, 5) as $i) {
        $this->postJson("$url/code", ['code' => hgpWrong($stay)])->assertUnprocessable();
    }
    expect($this->postJson("$url/code", ['code' => $stay->guest_code])->assertUnprocessable()->json('errors.code.0'))->toContain('Too many');
    $new = $this->postJson(HGP_API."/stays/{$stay->id}/guest-code")->assertOk()->json('data.guest_code');
    expect($new)->not->toBe($stay->guest_code);
    $this->postJson("$url/code", ['code' => $new])->assertOk();
    expect(hgpPhone($stay)->getJson("$url/state")->json('data'))->toBeNull(); // the old code, on another phone
});

it('sends a request to the front desk, which accepts it', function () {
    hgpOn();
    $stay = hgpStay();
    $url = hgpUrl();
    $this->postJson("$url/requests", ['items' => [['id' => 2, 'quantity' => 1]]])->assertForbidden();
    $sent = hgpPhone($stay)->postJson("$url/requests", ['items' => [['id' => 1, 'quantity' => 2]], 'note' => 'Before 6 PM'])->assertOk()->json('data.requests');
    expect($sent[0])->toMatchArray(['name' => 'Laundry x 2', 'status' => 'sent', 'note' => 'Before 6 PM']);

    $row = $this->getJson(HGP_API.'/requests')->assertOk()->json('data.waiting.0');
    expect($row)->toMatchArray(['room_name' => '101', 'name' => 'Laundry', 'quantity' => 2, 'price' => 500, 'from_guest' => true, 'is_new' => true, 'asked_by' => 'Guest']);
    expect($this->getJson(HGP_API.'/alerts/guest')->assertOk()->json('data'))->toBe(['enabled' => true, 'food' => 0, 'tours' => 0, 'news' => [['key' => "r{$row['id']}", 'kind' => 'request', 'room' => '101', 'text' => 'Laundry']]]);

    expect($this->postJson(HGP_API."/requests/{$row['id']}/accept")->assertOk()->json('data.waiting.0.is_new'))->toBeFalse();
    $this->postJson(HGP_API."/requests/{$row['id']}/accept")->assertUnprocessable();
    expect($this->getJson(HGP_API.'/alerts/guest')->json('data.news'))->toBe([])
        ->and(hgpPhone($stay)->getJson("$url/state")->json('data.requests.0.status'))->toBe('accepted');
    // Nothing is on the bill until it is done
    expect($this->getJson(HGP_API."/bookings/{$stay->booking_id}/bill")->json('data.charges'))->toBe([]);
    $this->postJson(HGP_API."/requests/{$row['id']}/finish")->assertOk();
    expect($this->getJson(HGP_API."/bookings/{$stay->booking_id}/bill")->json('data.charges.0.total'))->toEqual(1000)
        ->and(hgpPhone($stay)->getJson("$url/state")->json('data.requests.0.status'))->toBe('done');
});

it('takes a written request, shows a declined one, and refuses what is not offered', function () {
    hgpOn(['item_ids' => [2]]);
    $stay = hgpStay();
    $url = hgpUrl();
    hgpPhone($stay)->postJson("$url/requests", ['items' => [['id' => 1, 'quantity' => 1]]])->assertUnprocessable(); // hidden by the hotel
    hgpPhone($stay)->postJson("$url/requests", ['items' => [['id' => 9, 'quantity' => 1]]])->assertUnprocessable(); // another hotel
    hgpPhone($stay)->postJson("$url/requests", ['items' => [], 'note' => ' '])->assertUnprocessable();
    hgpPhone($stay)->postJson("$url/requests", ['note' => 'Wake-up call at 6 AM'])->assertOk();
    $row = $this->getJson(HGP_API.'/requests')->json('data.waiting.0');
    expect($row)->toMatchArray(['name' => 'Other request', 'kind' => 'free', 'note' => 'Wake-up call at 6 AM']);
    $this->postJson(HGP_API."/requests/{$row['id']}/cancel")->assertOk();
    expect(hgpPhone($stay)->getJson("$url/state")->json('data.requests.0.status'))->toBe('declined');
});

it('offers only what is in stock', function () {
    DB::table('hotel_charge_items')->where('id', 2)->update(['track_stock' => true, 'stock' => 2]);
    DB::table('hotel_charge_items')->where('id', 3)->update(['track_stock' => true, 'stock' => 0]);
    hgpOn(['item_ids' => [1, 2, 3]]);
    $stay = hgpStay();
    $url = hgpUrl();
    $items = collect(hgpPhone($stay)->getJson("$url/state")->json('data.items'))->pluck('left', 'id')->all();
    expect([$items[1], $items[2], $items[3]])->toBe([null, 2, 0]);
    hgpPhone($stay)->postJson("$url/requests", ['items' => [['id' => 2, 'quantity' => 3]]])->assertJsonValidationErrors('items');
    hgpPhone($stay)->postJson("$url/requests", ['items' => [['id' => 3, 'quantity' => 1]]])->assertJsonValidationErrors('items');
    hgpPhone($stay)->postJson("$url/requests", ['items' => [['id' => 2, 'quantity' => 2]]])->assertOk();
});

it('stops a guest who sends too many requests', function () {
    hgpOn();
    $stay = hgpStay();
    $url = hgpUrl();
    foreach (range(1, 10) as $i) {
        hgpPhone($stay)->postJson("$url/requests", ['items' => [['id' => 2, 'quantity' => 1], ['id' => 3, 'quantity' => 1]]])->assertOk();
    }
    hgpPhone($stay)->postJson("$url/requests", ['note' => 'One more'])->assertUnprocessable();
});

it('puts a problem in Housekeeping, without the name of the guest', function () {
    hgpOn();
    $stay = hgpStay();
    $url = hgpUrl();
    hgpPhone($stay)->postJson("$url/problems", ['note' => 'AC not working'])->assertOk();
    $problem = $this->getJson(HGP_API.'/housekeeping/problems')->assertOk()->json('data.open.0');
    expect($problem)->toMatchArray(['room_name' => '101', 'note' => 'AC not working', 'reported_by' => 'Guest'])
        ->and($this->getJson(HGP_API.'/alerts/guest')->json('data.news.0.kind'))->toBe('problem');
    $this->postJson(HGP_API."/housekeeping/problems/{$problem['id']}/fix")->assertOk();
    expect(hgpPhone($stay)->getJson("$url/state")->json('data.problems.0.status'))->toBe('fixed');
});

it('closes the page of a guest after check-out and in the old room after a room change', function () {
    hgpOn();
    $stay = hgpStay();
    $old = hgpUrl();
    $this->postJson(HGP_API."/stays/{$stay->id}/move", ['room_id' => 2])->assertOk();
    expect(hgpPhone($stay)->getJson("$old/state")->json('data'))->toBeNull();
    $new = hgpUrl(2);
    $this->postJson("$new/code", ['code' => $stay->guest_code])->assertOk(); // the same code in the new room
    $bill = $this->getJson(HGP_API."/bookings/{$stay->booking_id}/bill")->json('data.booking');
    $this->postJson(HGP_API."/bookings/{$stay->booking_id}/check-out", ['total' => $bill['bill_total'], 'paid_total' => 0, 'paid_amount' => $bill['bill_total'], 'paid_method' => 'cash'])->assertOk();
    expect(hgpPhone($stay)->getJson("$new/state")->json('data'))->toBeNull();
    hgpPhone($stay)->postJson("$new/requests", ['note' => 'Hello'])->assertForbidden();
});

it('gives the next guest of the room another code than the last one', function () {
    hgpOn();
    $old = hgpStay();
    $url = hgpUrl();
    $bill = $this->getJson(HGP_API."/bookings/{$old->booking_id}/bill")->json('data.booking');
    $this->postJson(HGP_API."/bookings/{$old->booking_id}/check-out", ['total' => $bill['bill_total'], 'paid_total' => 0, 'paid_amount' => $bill['bill_total'], 'paid_method' => 'cash'])->assertOk();
    expect((new HotelStay(['room_id' => 1]))->usedCodes())->toBe([$old->guest_code]);
    DB::table('hotel_rooms')->where('id', 1)->update(['condition' => 'clean']);

    $new = hgpStay();
    expect($new->guest_code)->not->toBe($old->guest_code)
        ->and(hgpPhone($old)->getJson("$url/state")->json('data'))->toBeNull();
    $this->postJson("$url/code", ['code' => $old->guest_code])->assertUnprocessable();
    $this->postJson("$url/code", ['code' => $new->guest_code])->assertOk();
});

it('does not give the code of a guest who moved to the next guest of the old room', function () {
    hgpOn();
    $moved = hgpStay();
    $this->postJson(HGP_API."/stays/{$moved->id}/move", ['room_id' => 2])->assertOk();
    DB::table('hotel_rooms')->where('id', 1)->update(['condition' => 'clean']);
    $next = new HotelStay(['room_id' => 1, 'booking_id' => $moved->booking_id]);
    expect($next->usedCodes())->toBe([$moved->guest_code]); // while the guest is in the other room
    DB::table('hotel_stays')->where('id', $moved->id)->update(['left_on' => '2026-12-30']);
    expect($next->usedCodes())->toBe([$moved->guest_code]); // and after check-out from there

    expect(hgpStay()->guest_code)->not->toBe($moved->guest_code);
    $this->postJson(hgpUrl().'/code', ['code' => $moved->guest_code])->assertUnprocessable();
});

it('never makes a code that may not be used again', function () {
    $all = array_map(fn (int $n) => str_pad((string) $n, 4, '0', STR_PAD_LEFT), range(0, 9999));
    $free = array_splice($all, 40, 20);
    foreach (range(1, 5) as $i) {
        expect($free)->toContain(HotelStay::makeCode($all));
    }
});

it('shows the code at the front desk, one for every room', function () {
    hgpOn();
    hgpStay([1, 2]);
    $desk = $this->getJson(HGP_API.'/front-desk')->assertOk()->json('data');
    expect($desk['guest_page'])->toBeTrue()->and(array_filter(array_column($desk['in_house'][0]['stays'], 'guest_code')))->toHaveCount(2);
});

it('is only for staff with the permission, and only for their own hotel', function () {
    hgpOn();
    $stay = hgpStay();
    DB::table('business_members')->insert(['user_id' => 7, 'business_id' => 3, 'role' => 'staff', 'permissions' => json_encode(['hotel_housekeeping']), 'status' => 'active']);
    hgpActAs(7);
    $this->getJson(HGP_API.'/guest-page')->assertForbidden();
    $this->postJson(HGP_API."/stays/{$stay->id}/guest-code")->assertForbidden();
    hgpActAs(2);
    $this->withHeader('X-Business-Id', '4');
    $this->postJson(HGP_API."/stays/{$stay->id}/guest-code")->assertNotFound();
    $this->postJson(HGP_API.'/guest-page/rooms/1/new-qr')->assertNotFound();
    expect($this->postJson(HGP_API.'/guest-page/codes', ['rooms' => [1]])->assertOk()->json('data'))->toBe([]);
});

/** The body of a preview or a save, as the desktop window sends it. */
function hgpDraft(array $over = []): array
{
    return $over + ['enabled' => true, 'requests' => true, 'problems' => true, 'item_ids' => [1, 2], 'wifi_name' => 'SeaView', 'wifi_password' => 'secret-wifi',
        'breakfast' => null, 'phone' => '011 222', 'about' => null];
}

it('keeps the standard look until a template is saved, and an older app does not remove it', function () {
    hgpOn();
    $url = hgpUrl();
    expect($this->getJson(HGP_API.'/guest-page')->json('data.settings.design'))->toBeNull();
    $this->get($url)->assertOk()->assertDontSee('class="bg"', false);

    hgpOn(['design' => ['template' => 'luxury', 'header' => ['name' => 'Sea View Resort', 'welcome' => 'Welcome <b>home</b>']]]);
    $this->get($url)->assertOk()->assertSee('t-luxury', false)->assertSee('Sea View Resort')->assertSee('Welcome &lt;b&gt;home', false)->assertDontSee('secret-wifi');
    expect(hgpOn()['settings']['design']['template'])->toBe('luxury')              // no design sent
        ->and(hgpOn(['design' => null])['settings']['design'])->toBeNull();        // back to the standard look
});

it('draws every template before and after the code, without a real guest', function (string $template) {
    hgpStay();
    foreach (['before', 'after'] as $view) {
        $html = $this->postJson(HGP_API.'/guest-page/preview', hgpDraft(['view' => $view, 'design' => ['template' => $template]]))->assertOk()->json('data.html');
        expect($html)->toContain("t-$template")->toContain('Room 101')->not->toContain('<script')->not->toContain('Nimal')->not->toContain('href="tel:');
        expect(str_contains($html, 'secret-wifi'))->toBe($view === 'after')->and(str_contains($html, 'Laundry'))->toBe($view === 'after');
    }
    expect($this->getJson(HGP_API.'/guest-page')->json('data.settings'))->toMatchArray(['enabled' => false, 'design' => null]); // nothing was saved
})->with(array_keys(\Modules\Hotel\Support\GuestPageCatalog::TEMPLATES));

it('has the pictures of every template, and a photo of the hotel takes the place of the example', function () {
    $options = \Modules\Hotel\Support\GuestPageCatalog::options();
    $files = collect($options['templates'])->flatMap(fn (array $t) => [$t['thumb'], $t['photo']])->push($options['standard_thumb'])->filter();
    expect($files)->toHaveCount(count($options['templates']) + 1 + 6);
    $files->each(fn (string $url) => expect(public_path(ltrim(parse_url($url, PHP_URL_PATH), '/')))->toBeFile());
    expect(collect($options['templates'])->flatMap(fn (array $t) => $t['in'])->unique()->sort()->values()->all())->toBe(collect($options['groups'])->pluck('key')->sort()->values()->all());

    $html = fn (array $header) => $this->postJson(HGP_API.'/guest-page/preview', hgpDraft(['view' => 'before', 'design' => ['template' => 'villa', 'header' => $header]]))->assertOk()->json('data.html');
    expect($html([]))->toContain('hotel-guest/villa.webp')
        ->and($html(['cover_url' => 'https://cdn.example/own.jpg']))->toContain('https://cdn.example/own.jpg')->not->toContain('villa.webp');
});

it('lets the hotel choose and adjust the photo of a template', function () {
    $html = fn (string $template, array $photo, array $over = []) => $this->postJson(HGP_API.'/guest-page/preview', hgpDraft(['view' => 'after', 'design' => $over + ['template' => $template, 'photo' => $photo]]))->assertOk()->json('data.html');
    expect($html('ocean', ['use' => 'hills', 'x' => 20, 'y' => 80, 'zoom' => 150, 'height' => 'large', 'shade' => 70]))->toContain('hotel-guest/hills.webp')->not->toContain('ocean.webp')
        ->toContain('--px:20%;--py:80%;--pz:1.5;--pd:0.7;--ph:1.35;')
        ->and($html('ocean', ['use' => 'none']))->not->toContain('.webp')->toContain('Room 101')
        ->and($html('modern', []))->not->toContain('.webp')->and($html('modern', ['use' => 'villa']))->toContain('villa.webp');

    // Forest has it behind the whole page, until another background is chosen
    $own = ['header' => ['cover_url' => 'https://cdn.example/own.jpg']];
    expect($html('forest', []))->toContain('<img class="ph" src="'.asset('images/hotel-guest/forest.webp'))->not->toContain('class="cover')
        ->and($html('forest', ['use' => 'own'], $own))->toContain('own.jpg')->not->toContain('forest.webp')
        ->and($html('forest', ['use' => 'none']))->not->toContain('.webp')
        ->and($html('forest', [], ['background' => ['type' => 'ready', 'ready' => 'night']] + $own + ['x' => 1]))->toContain('own.jpg')
        ->and($html('forest', [], ['background' => ['type' => 'color', 'color' => '#112233']]))->not->toContain('.webp');

    $clean = fn (array $d) => hgpOn(['design' => $d + ['template' => 'grand']])['settings']['design']['photo'];
    expect($clean(['photo' => ['use' => '../x', 'x' => 500, 'zoom' => 1, 'height' => 'x;}', 'shade' => 'a']]))->toBe(['use' => 'template', 'x' => 100, 'y' => 50, 'zoom' => 100, 'height' => 'medium', 'shade' => 50])
        ->and($clean(['photo' => ['use' => 'own']])['use'])->toBe('template') // there is no own photo
        ->and($clean($own)['use'])->toBe('own'); // saved before the photo could be adjusted
});

it('keeps only safe values in a design', function () {
    $design = hgpOn(['design' => [
        'template' => 'nope', 'font' => 'x"}', 'text_scale' => 900, 'colors' => ['text' => 'red;}</style>', 'accent' => '#ABCDEF'], 'extra' => 1,
        'background' => ['type' => 'image', 'image_url' => 'javascript:alert(1)', 'color' => 'url(x)'], 'header' => ['cover_url' => '//evil.example/x.png', 'name' => ['a']],
    ]])['settings']['design'];
    expect($design)->toMatchArray(['template' => 'modern', 'font' => 'poppins', 'text_scale' => 140])->not->toHaveKey('extra')
        ->and($design['colors'])->toBe(['text' => '#111827', 'accent' => '#abcdef', 'panel' => '#ffffff'])
        ->and($design['background'])->toMatchArray(['image_url' => '', 'color' => '#ffffff'])
        ->and($design['header'])->toMatchArray(['cover_url' => '', 'name' => '']);
});

it('shows the preview only to staff who may change the page', function () {
    DB::table('business_members')->insert(['user_id' => 7, 'business_id' => 3, 'role' => 'staff', 'permissions' => json_encode(['hotel_front_desk']), 'status' => 'active']);
    hgpActAs(7);
    $this->postJson(HGP_API.'/guest-page/preview', hgpDraft(['view' => 'after']))->assertForbidden();
});

it('saves the look of the room card, also with the standard look, and only safe values', function () {
    expect(hgpOn()['settings']['card'])->toBe(['style' => 'design', 'color' => '#111111', 'shape' => 'square']);
    $card = ['style' => 'plain', 'color' => '#1e3a8a', 'shape' => 'dots'];
    expect(hgpOn(['card' => $card])['settings'])->toMatchArray(['card' => $card, 'design' => null])
        ->and(hgpOn()['settings']['card'])->toBe($card) // an older app sends no card
        ->and(hgpOn(['card' => ['style' => 'x', 'color' => 'red;}', 'shape' => ['a']]])['settings']['card'])->toBe(['style' => 'design', 'color' => '#111111', 'shape' => 'square']);
});

it('has the business and the room in the web address, and old cards keep working', function () {
    hgpOn();
    $url = hgpUrl();
    expect($url)->toMatch('#^/sea-view/hotel/101/[a-z0-9]{8}$#');
    $this->get('/room/'.DB::table('hotel_rooms')->where('id', 1)->value('qr_token'))->assertRedirect($url); // the first printed cards

    DB::table('business_public_pages')->insert(['business_id' => 3, 'slug' => 'sea-view-resort']);
    DB::table('hotel_rooms')->where('id', 1)->update(['name' => 'Garden Villa']);
    $new = '/sea-view-resort/hotel/garden-villa/'.substr($url, -8);
    expect(hgpUrl())->toBe($new);
    $this->get($url)->assertRedirect($new);
    $this->get($new)->assertOk()->assertSee('Room Garden Villa');
    $this->get('/sea-view-resort/hotel/garden-villa')->assertNotFound();          // no key
    $this->get('/sea-view-resort/hotel/garden-villa/aaaaaaaa')->assertNotFound(); // a guess
});

it('shows only the quick buttons the hotel chose', function () {
    hgpOn();
    $url = hgpUrl();
    $saved = fn () => $this->getJson(HGP_API.'/guest-page')->json('data.settings.quick');
    $all = array_column($this->getJson(HGP_API.'/guest-page')->json('data.options.quick'), 'key');
    expect($saved())->toBe($all)->toContain('late_out', 'noise'); // never chosen: all of them
    $this->get($url)->assertOk()->assertSee('data-text="Late check-out"', false)->assertSee('data-text="Too much noise"', false);

    $this->putJson(HGP_API.'/guest-page', hgpDraft(['quick' => ['hot_water', 'wake_up', 'unknown']]))->assertOk()->assertJsonPath('data.settings.quick', ['wake_up', 'hot_water']);
    $this->get($url)->assertOk()->assertSee('data-text="Wake-up call at"', false)->assertSee('data-text="No hot water"', false)
        ->assertDontSee('Late check-out')->assertDontSee('Too much noise');
    $this->putJson(HGP_API.'/guest-page', hgpDraft())->assertOk();
    expect($saved())->toBe(['wake_up', 'hot_water']); // an older app does not send them

    $html = $this->postJson(HGP_API.'/guest-page/preview', hgpDraft(['view' => 'after', 'tab' => 'ask', 'quick' => ['tv']]))->assertOk()->json('data.html');
    expect($html)->toContain('data-text="TV not working"')->not->toContain('data-for="note"');

    $this->putJson(HGP_API.'/guest-page', hgpDraft(['quick' => []]))->assertOk();
    expect($saved())->toBe([]);
    $this->get($url)->assertOk()->assertDontSee('class="quick"', false);
});

it('shows the quick buttons the hotel wrote itself', function () {
    hgpOn();
    $url = hgpUrl();
    $own = fn () => $this->getJson(HGP_API.'/guest-page')->json('data.settings.quick_own');
    expect($own())->toBe(['requests' => [], 'problems' => []]);

    $this->putJson(HGP_API.'/guest-page', hgpDraft(['quick' => ['clean'], 'quick_own' => ['requests' => ['Extra pillow', ' extra  PILLOW ', 'Tea, coffee', ' '], 'problems' => ['Door <b>stuck</b>']]]))->assertOk();
    expect($own())->toBe(['requests' => ['Extra pillow', 'Tea coffee'], 'problems' => ['Door <b>stuck</b>']]);
    $this->get($url)->assertOk()->assertSeeInOrder(['data-text="Clean my room"', 'data-text="Extra pillow"', 'data-text="Tea coffee"', 'data-text="Door &lt;b&gt;stuck&lt;/b&gt;"'], false)->assertDontSee('<b>stuck', false);

    $this->putJson(HGP_API.'/guest-page', hgpDraft())->assertOk(); // an older app does not send them
    expect($own()['requests'])->toBe(['Extra pillow', 'Tea coffee']);
    $this->putJson(HGP_API.'/guest-page', hgpDraft(['quick_own' => ['requests' => array_map(fn (int $i) => "Button $i", range(1, 9))]]))->assertUnprocessable();
    $this->putJson(HGP_API.'/guest-page', hgpDraft(['quick_own' => ['problems' => [str_repeat('a', 41)]]]))->assertUnprocessable();

    $html = $this->postJson(HGP_API.'/guest-page/preview', hgpDraft(['view' => 'after', 'tab' => 'problem', 'quick' => [], 'quick_own' => ['requests' => [], 'problems' => ['Broken chair']]]))->assertOk()->json('data.html');
    expect($html)->toContain('data-text="Broken chair"')->not->toContain('data-for="note"');
});
