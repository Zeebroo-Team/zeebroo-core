<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Pos\Http\Middleware\EnsureFeatureInPlan;
use Modules\Business\Models\Business;
use Modules\Pos\Http\Middleware\EnsureSubscriptionSettled;
use Modules\Pos\Models\Sale;
use Modules\Pos\Services\PosCashDrawerService;
use Modules\Pos\Services\SaleReturnService;
use Modules\Pos\Services\SaleRevertService;
use Modules\Pos\Services\SaleService;

require_once __DIR__.'/../Support/pos_tables.php';

const HPY_API = '/api/v1/pos/hotel';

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
    $this->withoutMiddleware([EnsureSubscriptionSettled::class, EnsureFeatureInPlan::class]);
    $this->withHeader('X-Business-Id', '3');
    hpyActAs(1);
});

function hpyActAs(int $id): void
{
    $user = new User();
    $user->id = $id;
    test()->actingAs($user, 'sanctum');
}

/** A booking in doubles (100 a night) from today for two nights. Returns its id. */
function hpyBook(array $over = [], int $rooms = 1): int
{
    $data = $over + ['check_in' => '2026-12-30', 'check_out' => '2027-01-01', 'total' => 200 * $rooms,
        'lines' => [['room_type_id' => 1, 'rooms' => $rooms, 'guests' => $rooms]], 'guest' => ['name' => 'Nimal']];

    return test()->postJson(HPY_API.'/bookings', $data)->assertCreated()->json('data.id');
}

function hpyDo(int $id, string $what, array $body = [])
{
    return test()->postJson(HPY_API."/bookings/$id/$what", $body);
}

/** Checked in, two nights in one double: 200. */
function hpyStay(array $rooms = [1], array $over = []): int
{
    $id = hpyBook($over, count($rooms));
    hpyDo($id, 'check-in', ['rooms' => $rooms])->assertOk();

    return $id;
}

function hpyCharge(int $id, array $over = [])
{
    return hpyDo($id, 'charges', $over + ['name' => 'Laundry', 'price' => 12.5, 'quantity' => 2]);
}

function hpyPay(int $id, float $amount, float $seen, string $method = 'cash')
{
    return hpyDo($id, 'bill/payments', ['amount' => $amount, 'method' => $method, 'paid_total' => $seen]);
}

function hpyDrawer(?string $date = null): float
{
    return app(PosCashDrawerService::class)->todayStatus(Business::find(3), $date)['cash_sales'];
}

function hpySales(): array
{
    return DB::table('pos_sales')->where('status', 'completed')->pluck('total')->map(fn ($v) => (float) $v)->all();
}

/** A stay of 200 that is paid in cash and checked out. */
function hpyCheckedOut(): int
{
    $id = hpyStay();
    hpyDo($id, 'check-out', ['total' => 200, 'paid_total' => 0, 'paid_amount' => 200, 'paid_method' => 'cash'])->assertOk();

    return $id;
}

it('takes and gives back payments before check-out without making a sale', function () {
    $id = hpyStay(over: ['advance_amount' => 50, 'advance_method' => 'cash']);
    hpyPay($id, 30, 50, 'card')->assertOk()->assertJsonPath('data.booking.paid_total', 80);
    hpyPay($id, 30, 50, 'card')->assertJsonValidationErrors('paid_total'); // the same click sent twice
    hpyPay($id, 121, 80)->assertJsonValidationErrors('amount');
    hpyPay($id, 0, 80)->assertJsonValidationErrors('amount');
    $back = fn (float $amount, ?string $note = 'Wrong amount') => hpyDo($id, 'bill/give-back', ['amount' => $amount, 'method' => 'cash', 'note' => $note, 'paid_total' => 80]);
    $back(20, null)->assertJsonValidationErrors('note');
    $back(81)->assertJsonValidationErrors('amount');
    $bill = $back(20)->assertOk()->json('data');
    expect($bill['booking']['paid_total'])->toEqual(60)
        ->and(array_column($bill['payments'], 'amount'))->toEqual([50, 30, -20])
        ->and($bill['history'][0])->toMatchArray(['text' => 'Given back: 20.00 (Cash)', 'reason' => 'Wrong amount'])
        ->and(hpySales())->toBe([])->and(hpyDrawer())->toBe(30.0);
});

it('makes one sale at check-out and counts the money once', function () {
    $id = hpyStay([1, 2], ['advance_amount' => 50, 'advance_method' => 'cash']); // 400
    $this->travelTo('2026-12-31 08:00:00');
    hpyCharge($id)->assertOk(); // 25
    $this->putJson(HPY_API."/bookings/$id/discount", ['type' => 'amount', 'value' => 25, 'reason' => 'x'])->assertOk();
    hpyDo($id, 'check-out', ['total' => 400, 'paid_total' => 0, 'paid_amount' => 350, 'paid_method' => 'cash'])->assertJsonValidationErrors('paid_total');
    $b = hpyDo($id, 'check-out', ['total' => 400, 'paid_total' => 50, 'paid_amount' => 350, 'paid_method' => 'cash'])->assertOk()->json('data');

    $sale = Sale::with('items')->sole();
    expect($b['sale_number'])->toBe($sale->sale_number)->and($b['paid_total'])->toEqual(400)
        ->and([(float) $sale->subtotal, (float) $sale->discount_amount, (float) $sale->total, (float) $sale->amount_paid, $sale->netPaymentAmount()])->toBe([425.0, 25.0, 400.0, 400.0, 0.0])
        ->and($sale->pos_customer_id)->toBe($b['guest']['customer_id'])->and($sale->notes)->toBe('Hotel booking BK-0001')
        ->and($sale->items->map(fn ($i) => [$i->product_name, (float) $i->quantity, (float) $i->unit_sell_price, (float) $i->line_total])->all())
        ->toBe([['Double, 2 nights', 2.0, 200.0, 400.0], ['Laundry', 2.0, 12.5, 25.0]])
        ->and(hpyDrawer('2026-12-30'))->toBe(50.0)->and(hpyDrawer('2026-12-31'))->toBe(350.0);
});

it('leaves a balance only as customer credit, within the limit', function () {
    if (! Schema::hasColumn('pos_customers', 'credit_limit')) {
        Schema::table('pos_customers', fn (Blueprint $t) => $t->decimal('credit_limit', 14, 2)->nullable());
    }
    $id = hpyStay();
    $out = ['total' => 200, 'paid_total' => 0, 'paid_amount' => 150, 'paid_method' => 'card'];
    hpyDo($id, 'check-out', $out)->assertJsonValidationErrors('paid_amount');
    DB::table('pos_customers')->update(['credit_limit' => 40]);
    hpyDo($id, 'check-out', $out + ['credit' => true])->assertJsonValidationErrors('pos_customer_id');
    expect(DB::table('hotel_payments')->count())->toBe(0); // nothing half saved
    DB::table('pos_customers')->update(['credit_limit' => 50]);
    hpyDo($id, 'check-out', $out + ['credit' => true])->assertOk();
    expect(Sale::sole()->payment_method)->toBe('credit')->and(Sale::sole()->creditDue())->toBe(50.0)->and(hpyDrawer())->toBe(0.0);

    // Part of the credit is paid from Customers: the bill cannot be opened again
    DB::table('pos_credit_payments')->insert(['pos_sale_id' => Sale::sole()->id]);
    hpyDo($id, 'bill/reopen', ['reason' => 'x'])->assertJsonValidationErrors('status');
    expect(hpySales())->toBe([200.0]);
});

it('gives back what was paid too much', function () {
    $id = hpyStay(over: ['advance_amount' => 200, 'advance_method' => 'cash']);
    $this->putJson(HPY_API."/bookings/$id/discount", ['type' => 'percent', 'value' => 10, 'reason' => 'x'])->assertOk();
    hpyDo($id, 'check-out', ['total' => 180, 'paid_total' => 200])->assertJsonValidationErrors('paid_method');
    hpyDo($id, 'check-out', ['total' => 180, 'paid_total' => 200, 'paid_method' => 'cash'])->assertOk()->assertJsonPath('data.paid_total', 180);
    expect(hpySales())->toBe([180.0])->and(hpyDrawer())->toBe(180.0);
});

it('opens a closed bill again and makes a new sale', function () {
    $id = hpyCheckedOut();
    hpyDo($id, 'bill/reopen')->assertJsonValidationErrors('reason');
    $bill = hpyDo($id, 'bill/reopen', ['reason' => 'Forgot the minibar'])->assertOk()->json('data');
    expect($bill['open'])->toBeTrue()->and($bill['booking'])->toMatchArray(['status' => 'checked_out', 'bill_reopened' => true, 'sale_number' => null])
        ->and($bill['booking']['paid_total'])->toEqual(200)
        ->and(hpySales())->toBe([])->and(hpyDrawer())->toBe(200.0) // the cash is still in the drawer
        ->and((float) DB::table('pos_sale_reverts')->value('amount_refunded'))->toBe(0.0);
    hpyDo($id, 'bill/reopen', ['reason' => 'x'])->assertJsonValidationErrors('status');

    hpyCharge($id)->assertOk();
    $close = ['total' => 225, 'paid_total' => 200, 'paid_amount' => 25, 'paid_method' => 'card'];
    hpyDo($id, 'bill/close', $close)->assertOk()->assertJsonPath('data.open', false);
    hpyDo($id, 'bill/close', $close)->assertJsonValidationErrors('status');
    expect(hpySales())->toBe([225.0])->and(hpyDrawer())->toBe(200.0);
    hpyDo(hpyBook(['guest' => ['name' => 'B']]), 'bill/close', ['total' => 200, 'paid_total' => 0])->assertJsonValidationErrors('status');
});

it('does not let the POS change a hotel sale', function () {
    hpyCheckedOut();
    $sale = Sale::sole();
    $business = Business::find(3);
    foreach ([
        fn () => app(SaleRevertService::class)->revert($sale, $business, auth()->user(), 'duplicate', null),
        fn () => app(SaleService::class)->void($sale, $business),
        fn () => app(SaleReturnService::class)->processReturn($sale, $business, auth()->user(), [], 'cash', null, null),
    ] as $change) {
        expect($change)->toThrow(Illuminate\Validation\ValidationException::class, 'hotel booking BK-0001');
    }
    expect(hpySales())->toBe([200.0]);
});

it('gives back or keeps the advance of a cancelled booking', function () {
    $status = fn (int $id, string $to, array $more = []) => test()->patchJson(HPY_API."/bookings/$id/status", ['status' => $to] + $more);
    $a = hpyBook(['advance_amount' => 50, 'advance_method' => 'cash']);
    $status($a, 'cancelled')->assertJsonValidationErrors('advance');
    $status($a, 'cancelled', ['advance' => 'give_back', 'paid_total' => 50])->assertJsonValidationErrors('advance_method');
    $status($a, 'cancelled', ['advance' => 'give_back', 'advance_method' => 'cash', 'paid_total' => 50])->assertOk()->assertJsonPath('data.paid_total', 0);
    expect(hpySales())->toBe([])->and(hpyDrawer())->toBe(0.0);

    $b = hpyBook(['advance_amount' => 80, 'advance_method' => 'card', 'guest' => ['name' => 'Kamal']]);
    $status($b, 'no_show', ['advance' => 'keep', 'paid_total' => 80])->assertOk()->assertJsonPath('data.paid_total', 80);
    expect(hpySales())->toBe([80.0])->and(DB::table('pos_sale_items')->value('product_name'))->toBe('Advance kept');

    // Restored: the money is an advance again, and is income once at check-out
    $status($b, 'confirmed')->assertOk()->assertJsonPath('data.paid_total', 80)->assertJsonPath('data.sale_number', null);
    expect(hpySales())->toBe([]);
    hpyDo($b, 'check-in', ['rooms' => [1]])->assertOk();
    hpyDo($b, 'check-out', ['total' => 200, 'paid_total' => 80, 'paid_amount' => 120, 'paid_method' => 'card'])->assertOk();
    expect(hpySales())->toBe([200.0]);
});

it('moves the deposit account once, only when the hotel uses one', function () {
    DB::table('accounts')->insert(['id' => 7, 'business_id' => 3, 'name' => 'Bank', 'current_balance' => 1000]);
    $settings = Mockery::mock(Modules\Pos\Services\PosSettingsService::class);
    $settings->shouldReceive('forBusiness')->andReturn(['use_deposit_account' => true, 'default_deposit_account_id' => 7]);
    app()->instance(Modules\Pos\Services\PosSettingsService::class, $settings);
    $id = hpyStay(over: ['advance_amount' => 50, 'advance_method' => 'bank']);
    $balance = fn () => (float) DB::table('accounts')->value('current_balance');
    expect($balance())->toBe(1050.0);
    hpyDo($id, 'bill/give-back', ['amount' => 10, 'method' => 'cash', 'note' => 'x', 'paid_total' => 50])->assertOk();
    hpyDo($id, 'check-out', ['total' => 200, 'paid_total' => 40, 'paid_amount' => 160, 'paid_method' => 'cash'])->assertOk();
    expect($balance())->toBe(1200.0)->and(DB::table('ledger_transactions')->count())->toBe(3);
    hpyDo($id, 'bill/reopen', ['reason' => 'x'])->assertOk();
    expect($balance())->toBe(1200.0);
});

it('shows in the sales report how hotel guests paid', function () {
    $id = hpyStay();
    hpyPay($id, 60, 0, 'bank')->assertOk();
    hpyDo($id, 'check-out', ['total' => 200, 'paid_total' => 60, 'paid_amount' => 140, 'paid_method' => 'cash'])->assertOk();
    Schema::drop('pos_sale_returns'); // no returns in this report
    $day = Illuminate\Support\Carbon::today();
    $report = app(Modules\Pos\Services\SalesReportService::class)->build(Business::find(3), ['from' => $day, 'to' => $day, 'branch' => null, 'counter' => null,
        'group_by' => null, 'txn_source' => null, 'txn_status' => null, 'q' => null, 'page' => 1, 'per_page' => 10]);
    expect(array_column($report['by_payment'], 'total', 'label'))->toEqual(['Hotel - cash' => 140, 'Hotel - bank transfer' => 60]);
    expect(Modules\Hotel\Services\HotelPaymentService::methodsOfSales(Business::find(3), [Sale::sole()->id]))->toEqual([Sale::sole()->id => ['bank' => 60, 'cash' => 140]])
        ->and(Modules\Hotel\Services\HotelPaymentService::methodsOfSales(Business::find(4), [Sale::sole()->id]))->toBe([]);
});

it('needs a permission to open a closed bill', function () {
    $id = hpyCheckedOut();
    DB::table('business_members')->insert(['id' => 1, 'user_id' => 5, 'business_id' => 3, 'role' => 'staff', 'permissions' => '["hotel_front_desk"]', 'status' => 'active']);
    hpyActAs(5);
    hpyDo($id, 'bill/reopen', ['reason' => 'x'])->assertForbidden();
    DB::table('business_members')->update(['permissions' => '["hotel_front_desk","hotel_reopen_bill"]']);
    hpyDo($id, 'bill/reopen', ['reason' => 'x'])->assertOk();
    $this->withHeader('X-Business-Id', '4');
    hpyActAs(2);
    foreach (['payments', 'give-back'] as $path) {
        hpyDo($id, "bill/$path", ['amount' => 1, 'method' => 'cash', 'note' => 'x', 'paid_total' => 200])->assertNotFound();
    }
    hpyDo($id, 'bill/reopen', ['reason' => 'x'])->assertNotFound();
});

it('moves the old advance and check-out notes to payments that do not touch the drawer', function () {
    $migration = require base_path('Modules/Hotel/database/migrations/2026_12_30_150000_create_hotel_payments_table.php');
    $id = hpyBook();
    $migration->down();
    DB::table('hotel_bookings')->update(['advance_amount' => 50, 'advance_method' => 'cash', 'paid_amount' => 150, 'paid_method' => 'card']);
    $migration->up();
    $bill = $this->getJson(HPY_API."/bookings/$id/bill")->assertOk()->json('data');
    expect($bill['booking']['paid_total'])->toEqual(200)->and(array_column($bill['payments'], 'note'))->toBe(['Advance', 'Paid at check-out'])
        ->and(hpyDrawer())->toBe(0.0);
    $migration->down();
    expect((float) DB::table('hotel_bookings')->value('advance_amount'))->toBe(200.0);
});

// ── Service charge and tax ──────────────────────────────────────────────────

/** 10% service charge and 18% VAT, and a flat tax that is set up but not chosen. */
function hpyBilling(array $over = [])
{
    Business::find(3)->setSetting('tax.rules', [['id' => 'vat', 'name' => 'VAT', 'type' => 'percentage', 'value' => 18], ['id' => 'city', 'name' => 'City tax', 'type' => 'flat', 'value' => 5]]);

    return test()->putJson(HPY_API.'/billing', $over + ['service_percent' => 10, 'tax_rule_ids' => ['vat'], 'tax_number' => 'VAT 123', 'note' => 'Come again']);
}

it('charges nothing on top until the bill settings are saved, and only on new bookings', function () {
    $this->getJson(HPY_API.'/rates')->assertOk()->assertJsonPath('data.billing.service_percent', 0)->assertJsonPath('data.billing.tax_rule_ids', []);
    $old = hpyBook();
    hpyBilling(['service_percent' => 101])->assertJsonValidationErrors('service_percent');
    hpyBilling()->assertOk()->assertJsonPath('data.tax_rule_ids', ['vat'])->assertJsonCount(2, 'data.tax_rules');
    $this->getJson(HPY_API.'/availability?check_in=2026-12-30&check_out=2027-01-01')->assertOk()
        ->assertJsonPath('data.rates', ['service_percent' => 10, 'tax_lines' => [['name' => 'VAT', 'type' => 'percentage', 'value' => 18]]]);

    $new = hpyBook(); // 200 + 20 service + 39.60 VAT
    $this->getJson(HPY_API."/bookings/$old/bill")->assertJsonPath('data.booking.bill_total', 200)->assertJsonPath('data.booking.add_ons', []);
    $this->getJson(HPY_API."/bookings/$new/bill")->assertJsonPath('data.booking.bill_total', 259.6)
        ->assertJsonPath('data.booking.add_ons', [['name' => 'Service charge (10%)', 'amount' => 20], ['name' => 'VAT (18%)', 'amount' => 39.6]])
        ->assertJsonPath('data.printed', ['tax_number' => 'VAT 123', 'note' => 'Come again']);

    hpyBilling(['service_percent' => 0, 'tax_rule_ids' => ['vat', 'city', 'gone']])->assertJsonPath('data.tax_rule_ids', ['vat', 'city']);
    $this->getJson(HPY_API."/bookings/$new/bill")->assertJsonPath('data.booking.bill_total', 259.6); // the agreed rates stay
    expect($this->getJson(HPY_API.'/bookings/'.hpyBook(['check_in' => '2027-02-01', 'check_out' => '2027-02-03']).'/bill')->json('data.booking.bill_total'))->toEqual(241); // 200 + 36 + 5
});

it('takes an advance up to the full price, and notices rates that changed meanwhile', function () {
    hpyBilling();
    $data = ['check_in' => '2026-12-30', 'check_out' => '2027-01-01', 'total' => 200, 'lines' => [['room_type_id' => 1, 'rooms' => 1, 'guests' => 1]],
        'guest' => ['name' => 'Nimal'], 'advance_method' => 'cash'];
    $this->postJson(HPY_API.'/bookings', $data + ['bill_total' => 200])->assertJsonValidationErrors('total');
    $this->postJson(HPY_API.'/bookings', $data + ['advance_amount' => 259.61])->assertJsonValidationErrors('advance_amount');
    $this->postJson(HPY_API.'/bookings', $data + ['bill_total' => 259.6, 'advance_amount' => 259.6])->assertCreated()->assertJsonPath('data.paid_total', 259.6);
});

it('adds service charge after the discount and tax after both, and puts them on the sale', function () {
    hpyBilling();
    $id = hpyStay();
    hpyCharge($id)->assertOk(); // 25
    $this->putJson(HPY_API."/bookings/$id/discount", ['type' => 'amount', 'value' => 25, 'reason' => 'x'])->assertOk()->assertJsonPath('data.booking.bill_total', 259.6);
    hpyDo($id, 'check-out', ['total' => 200, 'paid_total' => 0, 'paid_amount' => 200, 'paid_method' => 'cash'])->assertJsonValidationErrors('total');
    hpyDo($id, 'check-out', ['total' => 259.6, 'paid_total' => 0, 'paid_amount' => 259.6, 'paid_method' => 'cash'])->assertOk();
    $sale = Sale::with('items')->sole();
    expect([(float) $sale->subtotal, (float) $sale->discount_amount, (float) $sale->total, (float) $sale->amount_paid])->toBe([284.6, 25.0, 259.6, 259.6])
        ->and($sale->items->map(fn ($i) => [$i->product_name, (float) $i->line_total])->all())
        ->toBe([['Double, 2 nights', 200.0], ['Laundry', 25.0], ['Service charge (10%)', 20.0], ['VAT (18%)', 39.6]])
        ->and(hpyDrawer())->toBe(259.6);
});

it('lets only staff who manage rooms and rates change the bill settings', function () {
    DB::table('business_members')->insert(['user_id' => 7, 'business_id' => 3, 'role' => 'staff', 'status' => 'active', 'permissions' => json_encode(['hotel_front_desk', 'hotel_bookings'])]);
    hpyActAs(7);
    hpyBilling()->assertForbidden();
});
