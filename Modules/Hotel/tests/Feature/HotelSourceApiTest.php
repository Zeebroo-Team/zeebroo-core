<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Business\Models\Business;
use Modules\Hotel\Services\HotelPaymentService;
use Modules\Pos\Http\Middleware\EnsureFeatureInPlan;
use Modules\Pos\Http\Middleware\EnsureSubscriptionSettled;
use Modules\Pos\Models\Sale;
use Modules\Pos\Services\PosCashDrawerService;

require_once __DIR__.'/../Support/pos_tables.php';

const HSR_API = '/api/v1/pos/hotel';

beforeEach(function () {
    $this->travelTo('2026-12-30 08:00:00');
    Schema::create('businesses', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('user_id');
        $t->string('name');
        $t->timestamps();
    });
    Schema::create('users', function (Blueprint $t) {
        $t->id();
        $t->string('name');
        $t->softDeletes();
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
    if (! Schema::hasColumn('pos_customers', 'credit_limit')) {
        Schema::table('pos_customers', fn (Blueprint $t) => $t->decimal('credit_limit', 14, 2)->nullable());
    }

    DB::table('users')->insert(['id' => 1, 'name' => 'Kamal']);
    DB::table('businesses')->insert([['id' => 3, 'user_id' => 1, 'name' => 'Sea View'], ['id' => 4, 'user_id' => 2, 'name' => 'Hill Top']]);
    DB::table('hotel_room_types')->insert(['id' => 1, 'business_id' => 3, 'name' => 'Double', 'max_guests' => 2, 'price_per_night' => 100]);
    DB::table('hotel_rooms')->insert(array_map(fn ($n) => ['id' => $n, 'business_id' => 3, 'name' => "10$n", 'room_type_id' => 1], [1, 2, 3]));
    DB::table('hotel_companies')->insert([
        ['id' => 1, 'business_id' => 3, 'name' => 'Lanka Travels', 'phone' => '011', 'email' => 'pay@lanka.example', 'credit_limit' => 1000, 'pay_days' => 14],
        ['id' => 2, 'business_id' => 3, 'name' => 'ABC', 'phone' => null, 'email' => null, 'credit_limit' => null, 'pay_days' => 30],
        ['id' => 9, 'business_id' => 4, 'name' => 'Other hotel', 'phone' => null, 'email' => null, 'credit_limit' => null, 'pay_days' => 30],
    ]);
    $this->withoutMiddleware([EnsureSubscriptionSettled::class, EnsureFeatureInPlan::class]);
    $this->withHeader('X-Business-Id', '3');
    hsrActAs(1);
});

function hsrActAs(int $id): void
{
    $user = new User();
    $user->id = $id;
    $user->name = 'Kamal';
    test()->actingAs($user, 'sanctum');
}

/** Two nights in one double: the hotel's own price is 200. */
function hsrBook(?array $source, array $over = [])
{
    return test()->postJson(HSR_API.'/bookings', $over + ['today' => '2026-12-30', 'check_in' => '2026-12-30', 'check_out' => '2027-01-01', 'total' => $source['price'] ?? 200,
        'lines' => [['room_type_id' => 1, 'rooms' => 1, 'guests' => 2]], 'guest' => ['name' => 'Nimal'], 'source' => $source]);
}

function hsrSource(float $paid = 0, array $over = []): array
{
    return $over + ['key' => 'booking_com', 'ref' => '4711', 'price' => 250, 'paid' => $paid];
}

function hsrIn(float $paid, array $over = []): int
{
    $id = hsrBook(hsrSource($paid), $over)->assertCreated()->json('data.id');
    hsrDo($id, 'check-in', ['rooms' => [1]])->assertOk();

    return $id;
}

function hsrDo(int $id, string $what, array $body = [])
{
    return test()->postJson(HSR_API."/bookings/$id/$what", $body + ['today' => '2026-12-30']);
}

/** 10% service charge, 5% tax and a fixed tax of 3. */
function hsrRates(): void
{
    DB::table('hotel_bookings')->update(['service_percent' => 10, 'tax_lines' => json_encode([['name' => 'VAT', 'type' => 'percent', 'value' => 5], ['name' => 'Levy', 'type' => 'flat', 'value' => 3]])]);
}

function hsrDrawer(): float
{
    return app(PosCashDrawerService::class)->todayStatus(Business::find(3), '2026-12-30')['cash_sales'];
}

it('uses the price of the website and keeps the own price', function () {
    $b = hsrBook(hsrSource(), ['package_id' => null])->assertCreated()->json('data');
    expect($b['source'])->toMatchArray(['key' => 'booking_com', 'name' => 'Booking.com', 'ref' => '4711'])
        ->and([$b['total'], $b['bill_total'], $b['guest_total'], $b['website_total']])->toEqual([250, 250, 250, 0])
        ->and([$b['lines'][0]['total'], $b['lines'][0]['own_total'], $b['lines'][0]['normal_total']])->toEqual([250, 200, 200]);

    // Back to direct: the own price again
    $this->putJson(HSR_API."/bookings/{$b['id']}/source", ['source' => ['key' => 'direct']])->assertOk()
        ->assertJsonPath('data.booking.source', null)->assertJsonPath('data.booking.total', 200)->assertJsonPath('data.booking.lines.0.own_total', null)
        ->assertJsonPath('data.history.0.text', 'Booked from: Direct');
});

it('shares the price over the rooms and the package to the cent', function () {
    DB::table('hotel_packages')->insert(['id' => 1, 'business_id' => 3, 'name' => 'Breakfast', 'price' => 10, 'charge_per' => 'person']);
    $b = hsrBook(hsrSource(0, ['price' => 100.01]), ['package_id' => 1])->assertCreated()->json('data');
    expect(round($b['lines'][0]['total'] + $b['package_total'], 2))->toEqual(100.01)->and($b['source']['own_package_total'])->toEqual(40)
        ->and([$b['lines'][0]['total'], $b['package_total']])->toEqual([83.34, 16.67]);
});

it('checks the source', function () {
    hsrBook(hsrSource(251))->assertJsonValidationErrors('source.paid');
    hsrBook(hsrSource(0, ['price' => 0]))->assertJsonValidationErrors('source.price');
    hsrBook(hsrSource(0, ['key' => 'nope']))->assertJsonValidationErrors('source.key');
    hsrBook(hsrSource(0, ['key' => 'other']))->assertJsonValidationErrors('source.name');
    hsrBook(hsrSource(), ['company_id' => 1])->assertJsonValidationErrors('source.key');
    hsrBook(hsrSource(), ['total' => 200])->assertJsonValidationErrors('total');
    hsrBook(hsrSource(200), ['advance_amount' => 51, 'advance_method' => 'cash'])->assertJsonValidationErrors('advance_amount');
    hsrBook(hsrSource(200), ['advance_amount' => 50, 'advance_method' => 'cash'])->assertCreated()->assertJsonPath('data.guest_total', 50);
    hsrBook(hsrSource(0, ['key' => 'other', 'name' => 'Vrbo']))->assertCreated()->assertJsonPath('data.source.name', 'Vrbo');
    hsrBook(null)->assertCreated()->assertJsonPath('data.source', null);
});

it('lets a guest who paid the website pay only the extras, and keeps that money out of the drawer', function () {
    $id = hsrIn(250);
    hsrRates();
    hsrDo($id, 'charges', ['name' => 'Laundry', 'price' => 100, 'quantity' => 1])->assertOk()
        ->assertJsonPath('data.booking.bill_total', 365.5) // 250 + 100 + 10 service + 5.5 VAT, no levy and nothing on the 250
        ->assertJsonPath('data.booking.website_total', 250)->assertJsonPath('data.booking.guest_total', 115.5);
    hsrDo($id, 'bill/payments', ['amount' => 116, 'method' => 'cash', 'paid_total' => 0])->assertJsonValidationErrors('amount');
    $out = ['total' => 365.5, 'website_total' => 250, 'paid_total' => 0, 'paid_amount' => 115.5, 'paid_method' => 'cash'];
    hsrDo($id, 'check-out', ['website_total' => 100] + $out)->assertJsonValidationErrors('total');
    hsrDo($id, 'check-out', $out)->assertOk();

    $sale = Sale::sole();
    expect([(float) $sale->total, (float) $sale->amount_paid, $sale->netPaymentAmount(), $sale->payment_method])->toBe([365.5, 365.5, 0.0, 'card'])
        ->and(hsrDrawer())->toBe(115.5)
        ->and(HotelPaymentService::methodsOfSales(Business::find(3), [$sale->id]))->toEqual([$sale->id => ['cash' => 115.5, 'website' => 250.0]]);

    $income = $this->getJson(HSR_API.'/reports/income?from=2026-12-30&to=2027-01-01&today=2027-01-01')->assertOk()->json('data.totals');
    expect([$income['rooms'], $income['charges'], $income['service'], $income['tax'], $income['total']])->toEqual([250, 100, 10, 5.5, 365.5]);
});

it('checks out with nothing to pay', function () {
    $id = hsrIn(250);
    hsrDo($id, 'check-out', ['total' => 250, 'website_total' => 250, 'paid_total' => 0])->assertOk()->assertJsonPath('data.paid_total', 0);
    expect(hsrDrawer())->toBe(0.0)->and(Sale::sole()->payment_method)->toBe('card')->and(DB::table('hotel_payments')->count())->toBe(0);
});

it('leaves the refund of a cancelled booking to the website', function () {
    $id = hsrBook(hsrSource(250))->assertCreated()->json('data.id');
    $this->patchJson(HSR_API."/bookings/$id/status", ['status' => 'cancelled', 'today' => '2026-12-30'])->assertOk()->assertJsonPath('data.website_total', 0);
    expect(DB::table('hotel_payments')->count())->toBe(0)->and(Sale::count())->toBe(0);
    $this->patchJson(HSR_API."/bookings/$id/status", ['status' => 'confirmed', 'today' => '2026-12-30'])->assertOk()->assertJsonPath('data.website_total', 250);
});

it('corrects what the website was paid after check-in, but not after check-out', function () {
    $id = hsrIn(0);
    $put = fn (float $paid) => $this->putJson(HSR_API."/bookings/$id/source", ['source' => hsrSource($paid)]);
    $put(100)->assertOk()->assertJsonPath('data.booking.guest_total', 150)->assertJsonPath('data.history.0.text', 'Booked from: Booking.com, price 250.00, paid there 100.00');
    $this->putJson(HSR_API."/bookings/$id/discount", ['type' => 'amount', 'value' => 151, 'reason' => 'x'])->assertJsonValidationErrors('value');
    $this->putJson(HSR_API."/bookings/$id/discount", ['type' => 'amount', 'value' => 150, 'reason' => 'x'])->assertOk()->assertJsonPath('data.booking.guest_total', 0);
    hsrDo($id, 'check-out', ['total' => 100, 'paid_total' => 0])->assertOk();
    $put(50)->assertJsonValidationErrors('status');
});

it('charges added nights at the own price and does not go below what was paid', function () {
    $id = hsrIn(250);
    hsrRates();
    $ask = fn (string $date) => $this->getJson(HSR_API."/bookings/$id/departure?check_out=$date&today=2026-12-30");
    $total = $ask('2027-01-02')->assertOk()->json('data.total');
    expect($total)->toEqual(365.5); // one more night: 100 + 10 service + 5.5 VAT
    $ask('2026-12-31')->assertJsonValidationErrors('check_out');
    $this->putJson(HSR_API."/bookings/$id/departure", ['check_out' => '2027-01-02', 'total' => $total, 'today' => '2026-12-30'])->assertOk()
        ->assertJsonPath('data.source.price', 365.5)->assertJsonPath('data.lines.0.own_total', 300)->assertJsonPath('data.guest_total', 115.5);
});

it('keeps the source when an older app changes the stay', function () {
    $id = hsrBook(hsrSource(100))->assertCreated()->json('data.id');
    $this->putJson(HSR_API."/bookings/$id", ['today' => '2026-12-30', 'check_in' => '2026-12-30', 'check_out' => '2027-01-02', 'total' => 250,
        'lines' => [['room_type_id' => 1, 'rooms' => 1, 'guests' => 2]], 'guest' => ['name' => 'Nimal']])->assertOk()
        ->assertJsonPath('data.source.paid', 100)->assertJsonPath('data.lines.0.own_total', 300)->assertJsonPath('data.total', 250);
});

it('finds bookings by source and website number', function () {
    hsrBook(hsrSource())->assertCreated();
    hsrBook(null)->assertCreated();
    $count = fn (string $query) => $this->getJson(HSR_API."/bookings?today=2026-12-30&$query")->assertOk()->json('meta.total');
    expect([$count('source=booking_com'), $count('source=direct'), $count('source=agoda'), $count('q=4711'), $count('')])->toBe([1, 1, 0, 1, 2]);
});

it('does not let the front desk alone set a website price', function () {
    $id = hsrBook(null)->assertCreated()->json('data.id');
    DB::table('business_members')->insert(['user_id' => 7, 'business_id' => 3, 'role' => 'staff', 'permissions' => json_encode(['hotel_front_desk']), 'status' => 'active']);
    hsrActAs(7);
    hsrBook(hsrSource())->assertForbidden();
    $this->putJson(HSR_API."/bookings/$id/source", ['source' => hsrSource()])->assertForbidden();
});

// ── Money that the websites owe ─────────────────────────────────────────────

function hsrOut(float $paid, array $over = [], int $room = 1): int
{
    $id = hsrBook(hsrSource($paid, $over))->assertCreated()->json('data.id');
    hsrDo($id, 'check-in', ['rooms' => [$room]])->assertOk();
    hsrDo($id, 'check-out', ['total' => 250, 'website_total' => $paid, 'paid_total' => 0, 'paid_amount' => 250 - $paid, 'paid_method' => 'cash'])->assertOk();

    return $id;
}

function hsrGot(array $ids, float $owed, float $amount, array $over = [])
{
    return test()->postJson(HSR_API.'/websites/payouts', $over + ['booking_ids' => $ids, 'owed' => $owed, 'amount' => $amount, 'method' => 'bank', 'paid_on' => '2026-12-30', 'today' => '2026-12-30']);
}

function hsrWaiting(): array
{
    return test()->getJson(HSR_API.'/websites')->assertOk()->json('data.waiting');
}

function hsrStatus(int $id, string $status, array $body = [])
{
    return test()->patchJson(HSR_API."/bookings/$id/status", $body + ['status' => $status, 'today' => '2026-12-30']);
}

it('lists what each website owes and saves what arrives with the commission', function () {
    $a = hsrOut(250);
    $b = hsrOut(100, ['ref' => null], 2);
    $c = hsrOut(250, ['key' => 'agoda'], 3);
    hsrBook(hsrSource(250), ['check_in' => '2027-02-01', 'check_out' => '2027-02-03'])->assertCreated(); // not finished yet
    expect(array_map(fn ($w) => [$w['name'], $w['total'], count($w['bookings'])], hsrWaiting()))->toEqual([['Booking.com', 350, 2], ['Agoda', 250, 1]]);

    hsrGot([$a, $b], 350, 351)->assertJsonValidationErrors('amount');
    hsrGot([$a, $b], 250, 200)->assertJsonValidationErrors('owed');
    hsrGot([$a, $c], 500, 400)->assertJsonValidationErrors('booking_ids');
    hsrGot([$a, $b], 350, 300, ['method' => 'cash'])->assertJsonValidationErrors('method');
    hsrGot([$a, $b], 350, 300, ['paid_on' => '2026-12-31'])->assertJsonValidationErrors('paid_on');
    $sales = Sale::sum('total');
    $drawer = hsrDrawer();
    $p = hsrGot([$a, $b], 350, 299.99, ['note' => 'December'])->assertCreated()->json('data');
    expect([$p['name'], $p['owed'], $p['amount'], $p['commission'], $p['bookings']])->toEqual(['Booking.com', 350, 299.99, 50.01, 2])
        ->and(array_column($p['lines'], 'received'))->toEqual([214.28, 85.71])
        ->and([Sale::sum('total'), hsrDrawer()])->toEqual([$sales, $drawer]) // the income was counted at check-out
        ->and(array_column(hsrWaiting(), 'name'))->toBe(['Agoda']);
    hsrGot([$a, $b], 350, 299.99)->assertJsonValidationErrors('owed'); // sent twice
    $this->getJson(HSR_API."/bookings/$a/bill")->assertOk()->assertJsonPath('data.history.0.text', 'Received from Booking.com: 214.28, commission 35.72');

    // The bill is locked until the payout is undone
    hsrDo($a, 'bill/reopen', ['reason' => 'x'])->assertJsonValidationErrors('status');
    $undo = fn () => $this->postJson(HSR_API."/websites/payouts/{$p['id']}/undo", ['reason' => 'Wrong amount']);
    expect($undo()->assertOk()->json('data.undo_reason'))->toBe('Wrong amount')->and(hsrWaiting()[0]['total'])->toEqual(350);
    $undo()->assertJsonValidationErrors('status');
    hsrDo($a, 'bill/reopen', ['reason' => 'x'])->assertOk();
    expect(hsrWaiting()[0]['total'])->toEqual(250) // 100 of Booking.com is now less than Agoda
        ->and(hsrWaiting()[1]['total'])->toEqual(100);
});

it('moves the deposit account when money arrives and when that is undone', function () {
    $this->mock(\Modules\Pos\Services\PosSettingsService::class, fn ($m) => $m->shouldReceive('forBusiness')->andReturn(['use_deposit_account' => true, 'default_deposit_account_id' => 1]));
    DB::table('accounts')->insert(['id' => 1, 'business_id' => 3, 'name' => 'Bank', 'current_balance' => 0]);
    $balance = fn () => (float) DB::table('accounts')->value('current_balance');
    $id = hsrOut(250);
    expect($balance())->toBe(0.0);
    $p = hsrGot([$id], 250, 200)->assertCreated()->json('data.id');
    expect($balance())->toBe(200.0);
    $this->postJson(HSR_API."/websites/payouts/$p/undo", ['reason' => 'x'])->assertOk();
    expect($balance())->toBe(0.0);
});

it('counts the money of a guest who did not come when the website still pays', function () {
    $id = hsrBook(hsrSource(200), ['advance_amount' => 50, 'advance_method' => 'cash'])->assertCreated()->json('data.id');
    hsrStatus($id, 'no_show', ['website_kept' => 201, 'advance' => 'keep', 'paid_total' => 50])->assertJsonValidationErrors('website_kept');
    hsrStatus($id, 'no_show', ['website_kept' => 150])->assertJsonValidationErrors('advance');
    hsrStatus($id, 'no_show', ['website_kept' => 150, 'advance' => 'give_back', 'advance_method' => 'cash', 'paid_total' => 50])->assertOk()
        ->assertJsonPath('data.website_total', 150)->assertJsonPath('data.paid_total', 0);
    $sale = Sale::sole();
    expect([(float) $sale->total, $sale->netPaymentAmount(), hsrDrawer()])->toBe([150.0, 0.0, 0.0])
        ->and(DB::table('pos_sale_items')->pluck('product_name')->all())->toBe(['Paid on Booking.com, guest did not come'])
        ->and(HotelPaymentService::methodsOfSales(Business::find(3), [$sale->id]))->toEqual([$sale->id => ['cash' => 0.0, 'website' => 150.0]])
        ->and(hsrWaiting()[0]['total'])->toEqual(150);

    // Restoring takes the income back, but not while the money is marked as received
    $p = hsrGot([$id], 150, 120)->assertCreated()->json('data.id');
    hsrStatus($id, 'confirmed')->assertJsonValidationErrors('status');
    $this->postJson(HSR_API."/websites/payouts/$p/undo", ['reason' => 'x'])->assertOk();
    hsrStatus($id, 'confirmed')->assertOk()->assertJsonPath('data.website_total', 200);
    expect(hsrWaiting())->toBe([])->and(Sale::where('status', Sale::STATUS_COMPLETED)->count())->toBe(0);
    // The advance and the website together in one sale
    hsrStatus($id, 'cancelled', ['website_kept' => 200])->assertOk();
    expect((float) Sale::where('status', Sale::STATUS_COMPLETED)->sole()->total)->toBe(200.0);
});

it('keeps the advance and the money of the website in one sale', function () {
    $id = hsrBook(hsrSource(200), ['advance_amount' => 50, 'advance_method' => 'cash'])->assertCreated()->json('data.id');
    hsrStatus($id, 'cancelled', ['website_kept' => 200, 'advance' => 'keep', 'paid_total' => 50])->assertOk();
    expect((float) Sale::sole()->total)->toBe(250.0)->and(DB::table('pos_sale_items')->count())->toBe(2)->and(hsrDrawer())->toBe(50.0);
    $kept = $this->getJson(HSR_API.'/reports/bookings?from=2026-12-30&to=2026-12-30&today=2026-12-30')->assertOk()->json('data.totals.kept');
    expect($kept)->toEqual(250);
});

it('reports income and commission by source', function () {
    $a = hsrOut(250);
    hsrOut(250, ['key' => 'agoda'], 2);
    $d = hsrBook(null)->assertCreated()->json('data.id');
    hsrDo($d, 'check-in', ['rooms' => [3]])->assertOk();
    hsrDo($d, 'check-out', ['total' => 200, 'paid_total' => 0, 'paid_amount' => 200, 'paid_method' => 'cash'])->assertOk();
    hsrGot([$a], 250, 212.5)->assertCreated();
    $report = fn (string $view) => $this->getJson(HSR_API."/reports/sources?view=$view&from=2026-12-30&to=2026-12-30&today=2026-12-30")->assertOk()->json('data');
    $rows = collect($report('source')['rows'])->keyBy('name');
    expect($rows['Booking.com'])->toEqual(['name' => 'Booking.com', 'bookings' => 1, 'nights' => 2, 'income' => 250, 'commission' => 37.5, 'net' => 212.5, 'waiting' => 0])
        ->and($rows['Agoda'])->toEqual(['name' => 'Agoda', 'bookings' => 1, 'nights' => 2, 'income' => 250, 'commission' => 0, 'net' => 250, 'waiting' => 250])
        ->and($rows['Direct']['income'])->toEqual(200)
        ->and($report('month')['totals'])->toEqual(['bookings' => 3, 'nights' => 6, 'income' => 700, 'commission' => 37.5, 'net' => 662.5, 'waiting' => 250])
        ->and(count($report('list')['rows']))->toBe(3);
});

it('keeps website money to staff who may see it, and to its own hotel', function () {
    $id = hsrOut(250);
    $p = hsrGot([$id], 250, 200)->assertCreated()->json('data.id');
    DB::table('hotel_website_payouts')->where('id', $p)->update(['business_id' => 4]);
    $this->getJson(HSR_API."/websites/payouts/$p")->assertNotFound();
    $this->postJson(HSR_API."/websites/payouts/$p/undo", ['reason' => 'x'])->assertNotFound();
    DB::table('business_members')->insert(['user_id' => 7, 'business_id' => 3, 'role' => 'staff', 'permissions' => json_encode(['hotel_bookings']), 'status' => 'active']);
    hsrActAs(7);
    $this->getJson(HSR_API.'/websites')->assertForbidden();
    hsrGot([$id], 250, 200)->assertForbidden();
});

it('shows the commission of the websites in expenses only while the hotel feature is on', function () {
    Schema::create('packages', fn (Blueprint $t) => $t->id());
    Schema::create('business_feature_overrides', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->string('feature_key');
        $t->boolean('enabled');
        $t->timestamps();
    });
    $websites = fn () => $this->getJson('/api/v1/pos/expenses/overview')->assertOk()->json('data.booking_websites');
    expect($websites())->toBeNull(); // no website is used
    $a = hsrOut(250);
    hsrOut(250, ['key' => 'agoda'], 2);
    hsrGot([$a], 250, 200)->assertCreated();
    expect($websites())->toEqual(['month' => 50, 'to_receive' => 250, 'websites' => [
        ['name' => 'Agoda', 'month' => 0, 'to_receive' => 250], ['name' => 'Booking.com', 'month' => 50, 'to_receive' => 0]]]);
    DB::table('business_feature_overrides')->insert(['business_id' => 3, 'feature_key' => 'hotel_management', 'enabled' => false]);
    expect($websites())->toBeNull();
});

it('shows the payments of websites page by page', function () {
    foreach (range(1, 25) as $n) {
        DB::table('hotel_website_payouts')->insert(['business_id' => 3, 'source' => 'agoda', 'source_name' => $n === 1 ? 'Vrbo' : 'Agoda', 'owed' => 100, 'amount' => 90, 'method' => 'bank',
            'paid_at' => sprintf('2026-09-%02d 00:00:00', $n), 'note' => $n === 2 ? 'late' : null]);
    }
    DB::table('hotel_website_payouts')->insert(['business_id' => 4, 'source' => 'agoda', 'source_name' => 'Agoda', 'owed' => 1, 'amount' => 1, 'method' => 'bank', 'paid_at' => '2026-09-30 00:00:00']);
    $get = fn (string $query) => $this->getJson(HSR_API."/websites?per_page=20&$query")->assertOk()->json('data');

    expect($get('page=1')['payouts'][0]['paid_on'])->toBe('2026-09-25')
        ->and($get('page=2')['payouts'])->toHaveCount(5)
        ->and($get('page=2')['meta'])->toBe(['total' => 25, 'current_page' => 2, 'last_page' => 2, 'per_page' => 20])
        ->and($get('q=vrbo')['meta']['total'])->toBe(1)->and($get('q=late')['meta']['total'])->toBe(1)->and($get('q=25+sept+2026')['meta']['total'])->toBe(1);
    expect($this->getJson(HSR_API.'/websites')->json('data.payouts'))->toHaveCount(25);
});
