<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelBooking;
use Modules\Hotel\Services\HotelBillPdfService;
use Modules\Hotel\Services\HotelNotificationService;
use Modules\Hotel\Services\HotelPaymentService;
use Modules\Pos\Http\Middleware\EnsureFeatureInPlan;
use Modules\Pos\Http\Middleware\EnsureSubscriptionSettled;
use Modules\Pos\Services\PosNotificationService;

require_once __DIR__.'/../Support/pos_tables.php';

const HTO_API = '/api/v1/pos/hotel';
const HTO_URL = HTO_API.'/tours';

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
        ['id' => 9, 'business_id' => 4, 'name' => 'Double', 'max_guests' => 2, 'price_per_night' => 50],
    ]);
    DB::table('hotel_rooms')->insert([
        ['id' => 1, 'business_id' => 3, 'name' => '101', 'room_type_id' => 1],
        ['id' => 2, 'business_id' => 3, 'name' => '102', 'room_type_id' => 1],
    ]);
    $this->withoutMiddleware([EnsureSubscriptionSettled::class, EnsureFeatureInPlan::class]);
    $this->withHeader('X-Business-Id', '3');
    htoActAs(1);
});

function htoActAs(int $id): void
{
    $user = new User();
    $user->id = $id;
    $user->name = 'Kamal';
    test()->actingAs($user, 'sanctum');
}

function htoService(array $over = []): int
{
    return test()->postJson(HTO_URL.'/services', $over + ['name' => 'Airport taxi', 'kind' => 'taxi', 'company' => 'City Cabs', 'price' => 50,
        'charge_per' => 'trip', 'commission_type' => 'percent', 'commission_value' => 10])->assertCreated()->json('data.id');
}

/** A guest who is in room 101 for one night at 100, checked in. */
function htoGuest(bool $checkIn = true): int
{
    $id = test()->postJson(HTO_API.'/bookings', ['check_in' => '2026-12-30', 'check_out' => '2026-12-31', 'lines' => [['room_type_id' => 1, 'rooms' => 1, 'guests' => 2]],
        'package_id' => null, 'total' => 100, 'guest' => ['name' => 'Nimal', 'phone' => '0771'], 'advance_amount' => 0, 'advance_method' => null, 'notes' => null])->assertCreated()->json('data.id');
    if ($checkIn) {
        DB::table('hotel_bookings')->where('id', $id)->update(['status' => 'checked_in']);
        DB::table('hotel_stays')->insert(['booking_id' => $id, 'room_id' => 1, 'room_type_id' => 1, 'room_name' => '101', 'arrived_on' => '2026-12-30']);
    }

    return $id;
}

function htoDetails(array $over = []): array
{
    return $over + ['service_date' => '2026-12-30', 'service_time' => '14:30', 'people' => 2, 'pickup' => 'Lobby', 'driver' => null, 'notes' => null, 'price' => 50, 'pay_by' => 'room'];
}

function htoBook(int $booking, int $service, array $over = [])
{
    return test()->postJson(HTO_URL, htoDetails($over) + ['booking_id' => $booking, 'service_id' => $service]);
}

function htoStatus(int $tour, string $status, ?string $reason = null)
{
    return test()->postJson(HTO_URL."/$tour/status", ['status' => $status, 'reason' => $reason]);
}

function htoBill(int $booking): array
{
    return test()->getJson(HTO_API."/bookings/$booking/bill")->assertOk()->json('data');
}

it('works out the commission and keeps the rule a tour was booked with', function () {
    $guest = htoGuest();
    $percent = htoService();
    $person = htoService(['name' => 'City tour', 'kind' => 'tour', 'price' => 30, 'charge_per' => 'person', 'commission_type' => 'amount', 'commission_value' => 4]);
    $id = htoBook($guest, $percent)->assertCreated()->assertJsonPath('data.commission', 5)->assertJsonPath('data.booking.rooms', '101')->json('data.id');
    htoBook($guest, $person, ['people' => 3, 'price' => 90])->assertCreated()->assertJsonPath('data.commission', 12);
    htoBook($guest, $person, ['people' => 3, 'price' => 10])->assertCreated()->assertJsonPath('data.commission', 10); // never more than the price

    $this->putJson(HTO_URL."/services/$percent", ['name' => 'Taxi', 'kind' => 'taxi', 'company' => 'City Cabs', 'price' => 80, 'charge_per' => 'trip', 'commission_type' => 'percent', 'commission_value' => 50])->assertOk();
    $this->putJson(HTO_URL."/$id", htoDetails(['price' => 60]))->assertOk()->assertJsonPath('data.commission', 6)->assertJsonPath('data.name', 'Airport taxi');
    $this->deleteJson(HTO_URL."/services/$percent")->assertOk();
    expect($this->getJson(HTO_URL)->assertOk()->json('meta.counts'))->toBe(['booked' => 3, 'done' => 0, 'cancelled' => 0]);
});

it('puts only room tours on the bill, without discount, service charge or tax', function () {
    $guest = htoGuest();
    $service = htoService();
    DB::table('hotel_bookings')->where('id', $guest)->update(['service_percent' => 10, 'discount_type' => 'percent', 'discount_value' => 50, 'discount_reason' => 'x']);
    $id = htoBook($guest, $service)->assertCreated()->json('data.id');
    htoBook($guest, $service, ['pay_by' => 'direct'])->assertCreated();

    $bill = htoBill($guest); // rooms 100 - 50, + 5 service, + 50 taxi
    expect($bill['booking'])->toMatchArray(['bill_total' => 105, 'tours_total' => 50])
        ->and($bill['tours'])->toHaveCount(1)->and($bill['tours'][0])->not->toHaveKey('commission')
        ->and(array_column($bill['history'], 'text'))->toBe(['Added Airport taxi, 30 Dec: 50.00']);

    htoStatus($id, 'cancelled')->assertJsonValidationErrors('reason');
    htoStatus($id, 'cancelled', 'Bad weather')->assertOk();
    expect(htoBill($guest)['booking']['bill_total'])->toEqual(55)->and(htoBill($guest)['history'][0])->toMatchArray(['text' => 'Removed Airport taxi, 30 Dec: 50.00', 'reason' => 'Bad weather']);
    htoStatus($id, 'done')->assertJsonValidationErrors('status');
});

it('sells the tour at check-out with only the commission as profit, and then locks the price', function () {
    $guest = htoGuest();
    $id = htoBook($guest, htoService())->json('data.id');
    $this->postJson(HTO_API."/bookings/$guest/check-out", ['total' => 150, 'paid_total' => 0, 'paid_amount' => 150, 'paid_method' => 'cash'])->assertOk();

    expect((float) DB::table('pos_sales')->value('total'))->toBe(150.0);
    $line = DB::table('pos_sale_items')->where('product_name', 'like', 'Airport taxi%')->first();
    expect([(float) $line->line_total, (float) $line->unit_cost])->toBe([50.0, 45.0]);
    expect(app(HotelBillPdfService::class)->html(Business::find(3), HotelBooking::with(HotelBooking::PARTS)->find($guest)))->toContain('Airport taxi')->toContain('Tours and taxis');

    // The taxi to the airport leaves after check-out
    $this->putJson(HTO_URL."/$id", htoDetails(['driver' => 'Sunil']))->assertOk();
    $this->putJson(HTO_URL."/$id", htoDetails(['price' => 60]))->assertJsonValidationErrors('status');
    htoStatus($id, 'cancelled', 'x')->assertJsonValidationErrors('status');
    htoStatus($id, 'done')->assertOk();
    htoBook($guest, DB::table('hotel_tour_services')->value('id'))->assertJsonValidationErrors('booking_id');
});

it('keeps the balance with a company', function () {
    $guest = htoGuest();
    $service = htoService();
    $room = htoBook($guest, $service)->json('data.id');
    $direct = htoBook($guest, $service, ['pay_by' => 'direct', 'price' => 200])->json('data.id');
    $company = DB::table('hotel_tour_companies')->value('id');
    $url = HTO_URL."/companies/$company";
    expect($this->getJson($url)->json('data.balance'))->toEqual(0); // nothing is done yet

    htoStatus($room, 'done')->assertOk();
    expect($this->getJson($url)->json('data'))->toMatchArray(['to_pay' => 45, 'to_get' => 0, 'balance' => 45]);
    htoStatus($direct, 'done')->assertOk();
    expect($this->getJson(HTO_URL.'/companies')->json('data.0'))->toMatchArray(['to_pay' => 45, 'to_get' => 20, 'balance' => 25, 'services' => 1]);

    $pay = ['direction' => 'paid', 'amount' => 30, 'method' => 'cash', 'note' => null, 'balance' => 25];
    $this->postJson("$url/payments", $pay)->assertOk()->assertJsonPath('data.balance', -5);
    $this->postJson("$url/payments", $pay)->assertJsonValidationErrors('balance'); // the same click sent twice
    expect(HotelPaymentService::cashForDate(Business::find(3), '2026-12-30'))->toBe(-30.0);
    $this->postJson("$url/payments", ['direction' => 'received', 'amount' => 5, 'balance' => -5] + $pay)->assertOk()->assertJsonPath('data.balance', 0);
    expect(HotelPaymentService::cashForDate(Business::find(3), '2026-12-30'))->toBe(-25.0);

    $this->deleteJson($url)->assertStatus(422);
    htoStatus($room, 'booked')->assertOk();
    expect($this->getJson($url)->json('data.to_pay'))->toEqual(0);
});

it('moves the deposit account when a company is paid', function () {
    DB::table('accounts')->insert(['id' => 1, 'business_id' => 3, 'name' => 'Bank', 'current_balance' => 500]);
    $this->mock(\Modules\Pos\Services\PosSettingsService::class, fn ($m) => $m->shouldReceive('forBusiness')->andReturn(['use_deposit_account' => true, 'default_deposit_account_id' => 1]));
    htoService();
    $url = HTO_URL.'/companies/'.DB::table('hotel_tour_companies')->value('id').'/payments';
    $this->postJson($url, ['direction' => 'paid', 'amount' => 30, 'method' => 'bank', 'balance' => 0])->assertOk();
    expect((float) DB::table('accounts')->value('current_balance'))->toBe(470.0);
    $this->postJson($url, ['direction' => 'received', 'amount' => 10, 'method' => 'bank', 'balance' => -30])->assertOk();
    expect((float) DB::table('accounts')->value('current_balance'))->toBe(480.0);
    expect(json_decode(DB::table('ledger_transactions')->value('meta'), true))->toMatchArray(['direction' => 'expense', 'tour_company' => 'City Cabs']);
});

it('is done on its day only, and cancelled with the booking', function () {
    $guest = htoGuest(false);
    $id = htoBook($guest, htoService(), ['service_date' => '2026-12-31'])->json('data.id');
    htoStatus($id, 'done')->assertJsonValidationErrors('status');
    $this->patchJson(HTO_API."/bookings/$guest/status", ['status' => 'cancelled'])->assertOk();
    expect($this->getJson(HTO_URL.'?view=cancelled')->json('data.0'))->toMatchArray(['id' => $id, 'cancel_reason' => 'Booking cancelled']);
});

it('reports the commission of what is done', function () {
    $guest = htoGuest();
    $service = htoService();
    htoStatus(htoBook($guest, $service)->json('data.id'), 'done')->assertOk();
    htoStatus(htoBook($guest, $service, ['pay_by' => 'direct', 'price' => 200, 'service_date' => '2026-12-29'])->json('data.id'), 'done')->assertOk();
    htoBook($guest, $service)->assertCreated();

    $report = fn (string $key, string $view) => $this->getJson(HTO_API."/reports/$key?from=2026-12-01&to=2026-12-30&view=$view")->assertOk()->json('data');
    foreach (['month' => '2026-12', 'company' => 'City Cabs', 'service' => 'Airport taxi'] as $view => $name) {
        expect($report('tours', $view)['rows'])->toEqual([['name' => $name, 'count' => 2, 'price' => 250, 'company_part' => 225, 'commission' => 25]]);
    }
    expect($report('tours', 'list')['rows'])->toHaveCount(2);
    expect($report('income', 'month')['totals'])->toMatchArray(['rooms' => 100, 'tours' => 25, 'total' => 125]);
});

it('finds guests, and checks what is typed', function () {
    $guest = htoGuest();
    foreach (['nim', '101', 'BK-0001', '0771', ''] as $q) {
        expect($this->getJson(HTO_URL.'/guests?q='.$q)->assertOk()->json('data.*.id'))->toBe([$guest]);
    }
    expect($this->getJson(HTO_URL.'/guests?q=zzz')->json('data'))->toBe([]);
    $service = htoService();
    htoBook($guest, $service, ['people' => 0])->assertJsonValidationErrors('people');
    htoBook($guest, $service, ['service_time' => '25:00'])->assertJsonValidationErrors('service_time');
    htoBook($guest, 999)->assertJsonValidationErrors('service_id');
    $body = ['name' => 'X', 'kind' => 'tour', 'company' => 'Y', 'price' => 10, 'charge_per' => 'trip'];
    $this->postJson(HTO_URL.'/services', $body + ['commission_type' => 'percent', 'commission_value' => 101])->assertJsonValidationErrors('commission_value');
    $this->postJson(HTO_URL.'/services', $body + ['commission_type' => 'amount', 'commission_value' => 11])->assertJsonValidationErrors('commission_value');
});

it('keeps the details of a company and checks them', function () {
    $body = ['name' => 'Safe Tours', 'phone' => '0112', 'contact_person' => 'Ruwan', 'emergency_phone' => '0779', 'whatsapp' => '0778', 'email' => 'a@safe.test', 'address' => 'Galle',
        'registration_number' => 'PV1', 'licence_number' => 'L1', 'licence_expires_on' => '2027-01-15', 'insurance_company' => 'Good Cover', 'insurance_number' => 'P1',
        'insurance_expires_on' => '2026-12-01', 'bank_details' => 'Bank 123', 'notes' => 'Ask for Ruwan', 'status' => 'approved'];
    $id = $this->postJson(HTO_URL.'/companies', $body)->assertCreated()->json('data.id');
    expect($this->getJson(HTO_URL."/companies/$id")->json('data'))->toMatchArray($body + ['services' => 0, 'balance' => 0, 'payments' => []])
        ->and($this->getJson(HTO_URL.'/companies')->json('data.0'))->toMatchArray($body);

    $this->postJson(HTO_URL.'/companies', $body)->assertJsonValidationErrors('name');
    $this->putJson(HTO_URL."/companies/$id", ['phone' => null, 'email' => 'x', 'licence_expires_on' => '15/01/2027', 'status' => 'good'] + $body)
        ->assertJsonValidationErrors(['phone', 'email', 'licence_expires_on', 'status']);
    $this->putJson(HTO_URL."/companies/$id", ['notes' => null, 'licence_expires_on' => null] + $body)->assertOk()->assertJsonPath('data.notes', null)->assertJsonPath('data.licence_expires_on', null);
    $this->withHeader('X-Business-Id', '4');
    htoActAs(2);
    $this->putJson(HTO_URL."/companies/$id", $body)->assertNotFound();
    $this->postJson(HTO_URL.'/companies', $body)->assertCreated(); // the same name in another hotel
});

it('does not book a blocked company, but only warns about expired papers', function () {
    $guest = htoGuest();
    $service = htoService();
    expect($this->getJson(HTO_URL.'/services')->json('data.services.0.safety.status'))->toBe('unchecked');
    DB::table('hotel_tour_companies')->update(['emergency_phone' => '0779', 'licence_expires_on' => '2020-01-01']);
    $id = htoBook($guest, $service, ['driver' => 'Sunil', 'driver_phone' => '0755', 'vehicle_number' => 'CAB-1234'])->assertCreated()
        ->assertJsonPath('data.safety.licence_expires_on', '2020-01-01')->assertJsonPath('data.safety.emergency_phone', '0779')->json('data.id');
    foreach (['0755', 'cab-12'] as $q) {
        expect($this->getJson(HTO_URL.'?q='.$q)->json('data.*.id'))->toBe([$id]);
    }

    DB::table('hotel_tour_companies')->update(['status' => 'blocked']);
    htoBook($guest, $service)->assertJsonValidationErrors('service_id');
    $this->putJson(HTO_URL."/$id", htoDetails(['driver_phone' => '0766']))->assertOk()->assertJsonPath('data.driver_phone', '0766'); // what is booked stays
    htoStatus($id, 'done')->assertOk();
});

it('keeps each hotel to its own desk and needs its own permission', function () {
    $service = htoService();
    $id = htoBook(htoGuest(), $service)->json('data.id');
    $company = DB::table('hotel_tour_companies')->value('id');

    DB::table('business_members')->insert(['user_id' => 8, 'business_id' => 3, 'role' => 'staff', 'status' => 'active', 'permissions' => json_encode(['hotel_bookings', 'hotel_front_desk'])]);
    htoActAs(8);
    foreach (['', '/guests', '/services', '/companies'] as $path) {
        $this->getJson(HTO_URL.$path)->assertForbidden();
    }

    $this->withHeader('X-Business-Id', '4');
    htoActAs(2);
    htoStatus($id, 'done')->assertNotFound();
    $this->putJson(HTO_URL."/$id", htoDetails())->assertNotFound();
    $this->deleteJson(HTO_URL."/services/$service")->assertNotFound();
    $this->getJson(HTO_URL."/companies/$company")->assertNotFound();
    expect($this->getJson(HTO_URL)->json('data'))->toBe([]);
});

it('saves a company payment once when it is sent twice', function () {
    (require base_path('Modules/Pos/database/migrations/2026_11_02_100000_create_pos_idempotency_keys_table.php'))->up();
    htoService();
    $url = HTO_URL.'/companies/'.DB::table('hotel_tour_companies')->value('id').'/payments';
    $pay = ['direction' => 'paid', 'amount' => 30, 'method' => 'cash', 'balance' => 0];
    $first = $this->withHeader('Idempotency-Key', 'pay-1')->postJson($url, $pay)->assertOk();
    $again = $this->withHeader('Idempotency-Key', 'pay-1')->postJson($url, $pay)->assertOk()->assertHeader('Idempotent-Replayed', 'true');
    expect($again->json())->toBe($first->json())->and(DB::table('hotel_tour_payments')->count())->toBe(1);

    // A real second payment has its own key
    $this->withHeader('Idempotency-Key', 'pay-2')->postJson($url, ['balance' => -30] + $pay)->assertOk();
    expect(DB::table('hotel_tour_payments')->count())->toBe(2);
});

it('shows company money in expenses, finance and the cash drawer only while the hotel feature is on', function () {
    Schema::create('packages', fn (Blueprint $t) => $t->id());
    Schema::create('business_feature_overrides', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->string('feature_key');
        $t->boolean('enabled');
        $t->timestamps();
    });
    $guest = htoGuest();
    $service = htoService();
    htoStatus(htoBook($guest, $service, ['price' => 100])->json('data.id'), 'done')->assertOk(); // the company gets 90
    $url = HTO_URL.'/companies/'.DB::table('hotel_tour_companies')->value('id').'/payments';
    $this->postJson($url, ['direction' => 'paid', 'amount' => 30, 'method' => 'cash', 'balance' => 90])->assertOk();
    $this->postJson($url, ['direction' => 'paid', 'amount' => 20, 'method' => 'bank', 'balance' => 60])->assertOk();
    $this->postJson($url, ['direction' => 'received', 'amount' => 5, 'method' => 'cash', 'balance' => 40])->assertOk();
    DB::table('hotel_tour_payments')->insert(['business_id' => 3, 'company_id' => 1, 'amount' => -7, 'method' => 'bank', 'paid_at' => '2026-11-10 10:00:00']);

    $expenses = fn () => $this->getJson('/api/v1/pos/expenses/overview')->assertOk()->json('data');
    $drawer = fn () => app(\Modules\Pos\Services\PosCashDrawerService::class)->todayStatus(Business::find(3), '2026-12-30');
    $income = fn () => (new ReflectionMethod(\Modules\Pos\Services\FinanceFlowService::class, 'income'))
        ->invoke(app(\Modules\Pos\Services\FinanceFlowService::class), Business::find(3), ['total' => 100]);

    $data = $expenses();
    expect($data['tour_companies'])->toMatchArray(['paid_month' => 50, 'to_pay' => 52])
        ->and($data['tour_companies']['companies'])->toHaveCount(1)
        ->and($data['recent_payments'])->toHaveCount(2)
        ->and($data['recent_payments'][0])->toMatchArray(['source_title' => 'City Cabs', 'source_label' => 'Service provider · Bank transfer', 'amount' => 20])
        ->and($drawer())->toMatchArray(['tour_cash' => ['paid' => 30.0, 'received' => 5.0], 'cash_sales' => -25.0]);
    expect($income())->toMatchArray(['month_total' => 105.0, 'tours' => ['total' => 5.0, 'count' => 1]])
        ->and($income()['year'])->toMatchArray(['total' => 12.0, 'tours' => ['total' => 12.0, 'count' => 2]]);

    // Switched off: nothing is shown, but the cash in the drawer stays right
    DB::table('business_feature_overrides')->insert(['business_id' => 3, 'feature_key' => 'hotel_management', 'enabled' => false]);
    expect($expenses())->toMatchArray(['tour_companies' => null, 'recent_payments' => []])
        ->and($drawer())->toMatchArray(['tour_cash' => null, 'cash_sales' => -25.0])
        ->and($income())->toMatchArray(['tours' => null, 'month_total' => 100.0]);
});

it('shows the payments of a company page by page', function () {
    $company = DB::table('hotel_tour_companies')->insertGetId(['business_id' => 3, 'name' => 'City Cabs', 'phone' => '077', 'status' => 'approved']);
    $other = DB::table('hotel_tour_companies')->insertGetId(['business_id' => 4, 'name' => 'Not mine', 'phone' => '077', 'status' => 'approved']);
    foreach (range(1, 23) as $n) {
        DB::table('hotel_tour_payments')->insert(['business_id' => 3, 'company_id' => $company, 'amount' => $n, 'method' => 'cash', 'paid_at' => now()]);
    }
    $meta = ['total' => 23, 'current_page' => 1, 'last_page' => 2, 'per_page' => 20];
    expect($this->getJson(HTO_API."/tours/companies/$company")->assertOk()->json('data'))->payments->toHaveCount(20)->payments_meta->toBe($meta);
    $second = $this->getJson(HTO_API."/tours/companies/$company/payments?per_page=20&page=2")->assertOk();
    expect(array_column($second->json('data'), 'amount'))->toEqual([3, 2, 1])->and($second->json('meta.current_page'))->toBe(2);
    $this->getJson(HTO_API."/tours/companies/$other/payments?per_page=20")->assertNotFound();
});

function htoNewBooking(array $tours, array $over = [])
{
    return test()->postJson(HTO_API.'/bookings', $over + ['check_in' => '2026-12-30', 'check_out' => '2026-12-31', 'lines' => [['room_type_id' => 1, 'rooms' => 1, 'guests' => 2]],
        'package_id' => null, 'total' => 100, 'guest' => ['name' => 'Ruwan', 'phone' => '0772'], 'advance_amount' => 0, 'advance_method' => null, 'notes' => null, 'tours' => $tours]);
}

it('books a room and its taxis in one call', function () {
    $service = htoService();
    $tour = fn (array $over = []) => htoDetails($over) + ['service_id' => $service];
    $booking = htoNewBooking([$tour(), $tour(['service_date' => '2026-12-31', 'pay_by' => 'direct', 'price' => 70])], ['bill_total' => 150, 'advance_amount' => 140, 'advance_method' => 'cash'])
        ->assertCreated()->assertJsonPath('data.tours_total', 50)->assertJsonPath('data.bill_total', 150)->assertJsonPath('data.guest_total', 150)->assertJsonPath('data.paid_total', 140)->json('data.id');

    $list = $this->getJson(HTO_URL."/booking/$booking")->assertOk()->json('data');
    expect(array_column($list, 'pay_by'))->toBe(['room', 'direct'])->and($list[0]['commission'])->toEqual(5)->and($list[0]['booking']['id'])->toBe($booking)
        ->and(DB::table('hotel_bill_events')->where('booking_id', $booking)->where('text', 'like', 'Added Airport taxi%')->count())->toBe(1);

    htoStatus($list[1]['id'], 'cancelled', 'Changed plans')->assertOk();
    expect($this->getJson(HTO_URL."/booking/$booking")->json('data'))->toHaveCount(1);
});

it('saves nothing when a taxi of a new booking cannot be booked', function () {
    $service = htoService();
    $tour = htoDetails() + ['service_id' => $service];
    htoNewBooking([['service_id' => 999] + $tour])->assertUnprocessable()->assertJsonValidationErrors('service_id');
    htoNewBooking([['people' => 0] + $tour])->assertUnprocessable()->assertJsonValidationErrors('tours.0.people');
    htoNewBooking([['service_date' => 'x'] + $tour])->assertUnprocessable()->assertJsonPath('errors', ['tours.0.service_date' => ['Check the date.']]);
    htoNewBooking([$tour], ['bill_total' => 100])->assertUnprocessable()->assertJsonValidationErrors('total');
    htoNewBooking([$tour], ['advance_amount' => 151, 'advance_method' => 'cash'])->assertUnprocessable()->assertJsonValidationErrors('advance_amount');
    DB::table('hotel_tour_companies')->update(['status' => 'blocked']);
    htoNewBooking([$tour])->assertUnprocessable()->assertJsonValidationErrors('service_id');
    expect(DB::table('hotel_bookings')->count())->toBe(0)->and(DB::table('hotel_tours')->count())->toBe(0)->and(DB::table('pos_customers')->count())->toBe(0);
});

it('needs the tours permission to book a taxi with a room', function () {
    $tour = htoDetails() + ['service_id' => htoService()];
    DB::table('business_members')->insert(['user_id' => 8, 'business_id' => 3, 'role' => 'staff', 'status' => 'active', 'permissions' => json_encode(['hotel_bookings'])]);
    htoActAs(8);
    htoNewBooking([$tour])->assertForbidden();
    $id = htoNewBooking([])->assertCreated()->json('data.id');
    $this->getJson(HTO_URL."/booking/$id")->assertForbidden();
    $this->withHeader('X-Business-Id', '4');
    htoActAs(2);
    $this->getJson(HTO_URL."/booking/$id")->assertNotFound();
});

// ── Alerts in the bell ──────────────────────────────────────────────────────
function htoAlertTables(): void
{
    foreach (glob(base_path('Modules/Pos/database/migrations/*_pos_notifications_table.php')) as $file) {
        (require $file)->up();
    }
    Schema::create('automation_flows', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->string('trigger_type');
        $t->boolean('is_active');
    });
    // The plan of the business is not part of these tests
    Schema::table('businesses', fn (Blueprint $t) => $t->boolean('has_unlimited_access')->default(true));
}

/** What the alert sync finds now, by type. Colombo is 5:30 ahead of the server. */
function htoAlerts(?string $tz = 'Asia/Colombo'): array
{
    Cache::forget('hotel_notif_synced_3');
    app(HotelNotificationService::class)->sync(Business::findOrFail(3), $tz);

    return DB::table('pos_notifications')->where('business_id', 3)->whereNull('dismissed_at')->orderBy('id')->get()->groupBy('type')->map(fn ($g) => $g->pluck('title')->all())->all();
}

it('tells about new bookings right away, and who made them', function () {
    htoAlertTables();
    $service = htoService();
    $booking = htoNewBooking([htoDetails() + ['service_id' => $service]])->assertCreated()->json('data.id');
    htoBook($booking, $service, ['pickup' => 'Airport'])->assertCreated();

    $list = app(PosNotificationService::class)->list(Business::findOrFail(3), userId: 1)['data'];
    $room = collect($list)->firstWhere('type', 'hotel_booking_new');
    $tours = collect($list)->where('type', 'hotel_tour_new');
    expect($list)->toHaveCount(3)->and($room['message'])->toContain('Ruwan', '30 Dec - 31 Dec', '1 x Double', 'BK-')->and($room['payload']['booking_id'])->toBe($booking)
        ->and($room['mine'])->toBeTrue()->and($tours)->toHaveCount(2)->and($tours->pluck('message')->join('|'))->toContain('Pickup: Airport', '2:30 PM');
});

it('warns about a trip in the hour before it, by the clock of the hotel', function () {
    htoAlertTables();
    $id = htoBook(htoGuest(), htoService(), ['service_time' => '14:30', 'driver' => 'Sunil'])->json('data.id');
    $soon = fn (?string $tz = 'Asia/Colombo') => htoAlerts($tz)['hotel_tour_soon'] ?? [];

    $this->travelTo('2026-12-30 07:55:00'); // 13:25 in Colombo
    expect($soon())->toBe([]);
    $this->travelTo('2026-12-30 08:05:00'); // 13:35
    expect($soon(null))->toBe([])->and($soon())->toBe(['Airport taxi at 2:30 PM'])->and($soon())->toHaveCount(1);
    DB::table('pos_notifications')->where('type', 'hotel_tour_soon')->update(['dismissed_at' => now()]);
    expect($soon())->toBe([]); // dismissed stays away
    $this->putJson(HTO_URL."/$id", htoDetails(['service_time' => '14:20', 'driver' => 'Sunil']))->assertOk();
    expect($soon())->toBe(['Airport taxi at 2:20 PM']); // another time is news
    htoStatus($id, 'done')->assertOk();
    expect($soon())->toBe([]);
});

it('warns about a missing driver and a trip that is not marked as done', function () {
    htoAlertTables();
    $service = htoService();
    $id = htoBook(htoGuest(), $service, ['service_date' => '2027-01-01'])->json('data.id');
    expect(htoAlerts())->not->toHaveKey('hotel_tour_no_driver');
    $this->travelTo('2026-12-31 06:00:00');
    expect(htoAlerts()['hotel_tour_no_driver'])->toBe(['No driver for Airport taxi']);
    $this->putJson(HTO_URL."/$id", htoDetails(['service_date' => '2027-01-01', 'driver_phone' => '077']))->assertOk();
    expect(htoAlerts())->not->toHaveKey('hotel_tour_no_driver');
    $this->travelTo('2027-01-02 06:00:00');
    expect(htoAlerts()['hotel_tour_not_done'])->toBe(['Airport taxi is not marked as done']);
    htoStatus($id, 'done')->assertOk();
    expect(htoAlerts())->not->toHaveKey('hotel_tour_not_done');
});

it('warns about guests who are late to arrive or to leave', function () {
    htoAlertTables();
    $late = htoGuest(false);
    DB::table('hotel_bookings')->where('id', $late)->update(['check_out' => '2027-01-02']);
    expect(htoAlerts())->not->toHaveKeys(['hotel_arrival_late', 'hotel_checkout_late']);
    $this->travelTo('2026-12-30 19:00:00'); // 31 Dec in Colombo already
    expect(htoAlerts()['hotel_arrival_late'])->toBe(['Nimal has not arrived']);
    DB::table('hotel_bookings')->where('id', $late)->update(['status' => 'checked_in', 'check_out' => '2026-12-30']);
    expect(htoAlerts())->not->toHaveKey('hotel_arrival_late')->toHaveKey('hotel_checkout_late', ['Nimal should have left']);
    DB::table('hotel_bookings')->where('id', $late)->update(['status' => 'checked_out']);
    expect(htoAlerts())->not->toHaveKey('hotel_checkout_late');
});

it('shows staff only the alerts of the parts they can open', function () {
    htoAlertTables();
    htoNewBooking([htoDetails() + ['service_id' => htoService()]])->assertCreated();
    foreach ([8 => ['hotel_tours'], 9 => ['hotel_bookings'], 10 => ['pos_sales']] as $user => $permissions) {
        DB::table('business_members')->insert(['user_id' => $user, 'business_id' => 3, 'role' => 'staff', 'status' => 'active', 'permissions' => json_encode($permissions)]);
    }
    $service = app(PosNotificationService::class);
    $hotel = Business::findOrFail(3);
    $types = fn (int $user) => array_column($service->list($hotel, userId: $user)['data'], 'type');
    expect($types(8))->toBe(['hotel_tour_new'])->and($types(9))->toBe(['hotel_booking_new'])->and($types(10))->toBe([])->and($types(1))->toHaveCount(2)
        ->and($service->list($hotel, userId: 10)['unread_count'])->toBe(0);
    $service->clearAll($hotel, 8);
    expect($types(1))->toBe(['hotel_booking_new']); // the others keep theirs
});

it('books rooms, services, a taxi and a discount in one go', function () {
    DB::table('hotel_charge_items')->insert([
        ['id' => 1, 'business_id' => 3, 'name' => 'Laundry', 'price' => 10, 'kind' => 'paid'],
        ['id' => 2, 'business_id' => 3, 'name' => 'Iron', 'price' => 40, 'kind' => 'lend'],
        ['id' => 3, 'business_id' => 4, 'name' => 'Other hotel', 'price' => 10, 'kind' => 'paid'],
    ]);
    DB::table('hotel_tour_companies')->insert(['id' => 50, 'business_id' => 3, 'name' => 'Price Cabs', 'status' => 'approved']);
    DB::table('hotel_tour_services')->insert(['id' => 50, 'business_id' => 3, 'company_id' => 50, 'name' => 'Airport', 'kind' => 'taxi', 'price' => 50, 'charge_per' => 'trip', 'commission_type' => 'percent', 'commission_value' => 10]);
    $url = HTO_API.'/bookings';
    $body = fn (array $over = []) => $over + [
        'check_in' => '2027-01-10', 'check_out' => '2027-01-12', 'lines' => [['room_type_id' => 1, 'rooms' => 1, 'guests' => 2]], 'package_id' => null, 'total' => 200,
        'guest' => ['name' => 'Caller', 'phone' => '0775'], 'charges' => [['item_id' => 1, 'quantity' => 2]],
        'discount' => ['type' => 'percent', 'value' => 10, 'reason' => 'Asked on the phone'],
        'tours' => [['service_id' => 50, 'service_date' => '2027-01-10', 'people' => 2, 'price' => 50, 'pay_by' => 'room']],
        'bill_total' => 248, // (200 + 20) less 10%, and the taxi without a discount
    ];
    $before = [DB::table('hotel_bookings')->count(), DB::table('pos_customers')->count()];

    // Nothing is saved when one part is wrong
    $this->postJson($url, $body(['bill_total' => 230]))->assertJsonValidationErrors('total');
    $this->postJson($url, $body(['charges' => [['item_id' => 2, 'quantity' => 1]]]))->assertJsonValidationErrors('charges');
    $this->postJson($url, $body(['charges' => [['item_id' => 3, 'quantity' => 1]]]))->assertJsonValidationErrors('charges');
    $this->postJson($url, $body(['discount' => ['type' => 'amount', 'value' => 221, 'reason' => 'x']]))->assertJsonValidationErrors('value');
    $this->postJson($url, $body(['discount' => ['type' => 'percent', 'value' => 10]]))->assertJsonValidationErrors('discount.reason');
    expect([DB::table('hotel_bookings')->count(), DB::table('pos_customers')->count()])->toBe($before)->and(DB::table('hotel_booking_charges')->count())->toBe(0);

    // A discount needs its own permission; the same booking without it is fine
    DB::table('business_members')->insert(['user_id' => 77, 'business_id' => 3, 'role' => 'staff', 'status' => 'active', 'permissions' => json_encode(['hotel_bookings', 'hotel_tours'])]);
    $user = new User();
    $user->id = 77;
    $this->actingAs($user, 'sanctum')->postJson($url, $body())->assertForbidden();
    expect(DB::table('hotel_bookings')->count())->toBe($before[0]);
    $this->postJson($url, $body(['discount' => null, 'bill_total' => 270]))->assertCreated()->assertJsonPath('data.bill_total', 270);

    DB::table('business_members')->where('user_id', 77)->update(['permissions' => json_encode(['hotel_bookings', 'hotel_tours', 'hotel_discount'])]);
    $made = $this->postJson($url, $body())->assertCreated()->json('data');
    expect($made)->toMatchArray(['bill_total' => 248, 'charges_total' => 20, 'tours_total' => 50])->and($made['discount']['amount'])->toEqual(22);
    $bill = $this->getJson("$url/{$made['id']}/bill")->assertOk()->json('data');
    expect($bill['booking']['bill_total'])->toEqual(248)
        ->and(DB::table('hotel_bill_events')->where('booking_id', $made['id'])->orderBy('id')->pluck('text')->take(2)->all())->toBe(['Added Laundry: 20.00', 'Discount: 10%']);
});
