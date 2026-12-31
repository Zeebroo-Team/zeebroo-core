<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Business\Models\Business;
use Modules\Hotel\Models\HotelBooking;
use Modules\Hotel\Services\HotelBillPdfService;
use Modules\Hotel\Services\HotelPaymentService;
use Modules\Pos\Http\Middleware\EnsureFeatureInPlan;
use Modules\Pos\Http\Middleware\EnsureSubscriptionSettled;
use Modules\Pos\Services\PosCashDrawerService;

require_once __DIR__.'/../Support/pos_tables.php';

const HCU_API = '/api/v1/pos/hotel';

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
    DB::table('hotel_room_types')->insert(['id' => 1, 'business_id' => 3, 'name' => 'Double', 'max_guests' => 2, 'price_per_night' => 15000]);
    DB::table('hotel_rooms')->insert(array_map(fn ($n) => ['id' => $n, 'business_id' => 3, 'name' => "10$n", 'room_type_id' => 1], [1, 2, 3]));
    DB::table('hotel_companies')->insert(['id' => 1, 'business_id' => 3, 'name' => 'Lanka Travels', 'pay_days' => 14]);
    $this->withoutMiddleware([EnsureSubscriptionSettled::class, EnsureFeatureInPlan::class]);
    $this->withHeader('X-Business-Id', '3');
    hcuActAs(1);
});

function hcuActAs(int $id): void
{
    $user = new User();
    $user->id = $id;
    $user->name = 'Kamal';
    test()->actingAs($user, 'sanctum');
}

function hcuRates(?float $usd = 299.5, ?float $eur = 320)
{
    return test()->putJson(HCU_API.'/currencies', ['rates' => ['USD' => $usd, 'EUR' => $eur]]);
}

/** Two nights: 30,000. At 299.5 that is 100.17 USD, which is worth 30,000.92. */
function hcuBody(array $over = []): array
{
    return $over + ['check_in' => '2026-12-30', 'check_out' => '2027-01-01', 'total' => 30000, 'lines' => [['room_type_id' => 1, 'rooms' => 1, 'guests' => 1]], 'guest' => ['name' => 'Nimal']];
}

function hcuStay(array $over = [], int $room = 1): int
{
    $id = test()->postJson(HCU_API.'/bookings', hcuBody($over))->assertCreated()->json('data.id');
    test()->postJson(HCU_API."/bookings/$id/check-in", ['rooms' => [$room]])->assertOk();

    return $id;
}

function hcuDo(int $id, string $what, array $body)
{
    return test()->postJson(HCU_API."/bookings/$id/$what", $body);
}

function hcuPay(int $id, float $amount, float $seen, ?string $currency = 'USD', ?float $rate = 299.5, string $method = 'cash')
{
    return hcuDo($id, 'bill/payments', ['amount' => $amount, 'method' => $method, 'paid_total' => $seen, 'currency' => $currency, 'rate' => $rate]);
}

function hcuBack(int $id, float $amount, float $seen, ?string $currency = 'USD')
{
    return hcuDo($id, 'bill/give-back', ['amount' => $amount, 'method' => 'cash', 'paid_total' => $seen, 'currency' => $currency, 'note' => 'Paid too much']);
}

function hcuDrawer(): array
{
    return app(PosCashDrawerService::class)->todayStatus(Business::find(3));
}

/** @return list<array{0: float, 1: ?string, 2: ?float, 3: ?float}> */
function hcuRows(int $id): array
{
    return DB::table('hotel_payments')->where('booking_id', $id)->orderBy('id')->get()
        ->map(fn ($p) => [(float) $p->amount, $p->currency, $p->foreign_amount === null ? null : (float) $p->foreign_amount, $p->rate === null ? null : (float) $p->rate])->all();
}

it('saves the rates, and is off until then', function () {
    $this->getJson(HCU_API.'/rates')->assertOk()->assertJsonPath('data.currency.codes', ['USD', 'EUR'])->assertJsonPath('data.currency.rates', []);
    hcuRates(0)->assertJsonValidationErrors('rates.USD');
    hcuRates(-3)->assertJsonValidationErrors('rates.USD');
    hcuRates(299.5, null)->assertOk()->assertJsonPath('data.rates', ['USD' => 299.5]);
    $this->getJson(HCU_API.'/availability?check_in=2026-12-30&check_out=2027-01-01')->assertOk()->assertJsonPath('data.currencies', ['USD' => 299.5]);
    $this->getJson(HCU_API.'/bookings/'.hcuStay().'/bill')->assertJsonPath('data.booking.currencies.USD', 299.5)->assertJsonPath('data.booking.bill_currencies.USD', 299.5);

    // The hotel's own currency is never a foreign one
    Business::find(3)->setSetting('business.currency', 'usd');
    $this->getJson(HCU_API.'/rates')->assertJsonPath('data.currency.codes', ['EUR'])->assertJsonPath('data.currency.rates', []);
});

it('keeps the rates for people who can change prices', function () {
    DB::table('business_members')->insert(['user_id' => 7, 'business_id' => 3, 'role' => 'member', 'status' => 'active', 'permissions' => json_encode(['hotel_front_desk'])]);
    hcuActAs(7);
    hcuRates()->assertForbidden();
});

it('takes a payment in USD and keeps the amount, the rate and its worth', function () {
    hcuRates();
    $id = hcuStay();
    hcuPay($id, 40, 0)->assertOk()->assertJsonPath('data.booking.paid_total', 11980)->assertJsonPath('data.payments.0.foreign', ['currency' => 'USD', 'amount' => 40, 'rate' => 299.5, 'given' => null, 'change' => 0])
        ->assertJsonPath('data.booking.foreign_paid', [['currency' => 'USD', 'amount' => 40, 'value' => 11980, 'rate' => 299.5]])
        ->assertJsonPath('data.history.0.text', 'Paid: 11,980.00 (Cash, 40.00 USD at 299.50)');
    // 18,020 left is 60.17 USD, worth 18,020.92: it pays all that is left, not more
    hcuPay($id, 60.18, 11980)->assertJsonValidationErrors(['amount' => 'more than what is left']);
    hcuPay($id, 60.17, 11980)->assertOk()->assertJsonPath('data.booking.paid_total', 30000);
    hcuDo($id, 'check-out', ['total' => 30000, 'paid_total' => 30000])->assertOk();
    expect((float) DB::table('pos_sales')->value('amount_paid'))->toBe(30000.0);
});

it('refuses an old rate, a currency that is off and other currencies', function () {
    hcuRates(299.5, null);
    $id = hcuStay();
    hcuPay($id, 40, 0, 'USD', 290)->assertJsonValidationErrors(['rate' => 'USD rate was changed']);
    hcuPay($id, 40, 0, 'USD', null)->assertJsonValidationErrors('rate');
    hcuPay($id, 40, 0, 'EUR', 320)->assertJsonValidationErrors(['rate' => 'does not take EUR']);
    hcuPay($id, 40, 0, 'GBP', 380)->assertJsonValidationErrors('currency');
    expect(hcuRows($id))->toBe([]);
    hcuPay($id, 500, 0, null, null)->assertOk(); // an older app
    expect(hcuRows($id))->toBe([[500.0, null, null, null]]);
});

it('gives money back at the rate of the payment, also when the rate changed', function () {
    hcuRates();
    $id = hcuStay();
    hcuPay($id, 40, 0)->assertOk();
    hcuPay($id, 5000, 11980, null, null)->assertOk();
    hcuRates(310);
    hcuBack($id, 41, 16980)->assertJsonValidationErrors(['amount' => '40.00 USD']);
    hcuBack($id, 5, 16980, 'EUR')->assertJsonValidationErrors(['currency' => 'not paid in EUR']);
    hcuBack($id, 10, 16980)->assertOk()->assertJsonPath('data.booking.paid_total', 13985);
    hcuBack($id, 30, 13985)->assertOk()->assertJsonPath('data.booking.paid_total', 5000)->assertJsonPath('data.booking.foreign_paid', []);
    expect(hcuRows($id)[2])->toBe([-2995.0, 'USD', -10.0, 299.5])->and(hcuRows($id)[3])->toBe([-8985.0, 'USD', -30.0, 299.5]);
});

it('uses the average of two rates, and never leaves a cent behind', function () {
    hcuRates();
    $id = hcuStay();
    hcuPay($id, 33.33, 0)->assertOk(); // 9,982.34
    hcuRates(310);
    hcuPay($id, 33.33, 9982.34, 'USD', 310)->assertOk(); // 10,332.30
    hcuBack($id, 66.66, 20314.64)->assertOk()->assertJsonPath('data.booking.paid_total', 0);
});

it('limits the USD to give back when some was given back in own currency', function () {
    hcuRates(300);
    $id = hcuStay();
    hcuPay($id, 50, 0, 'USD', 300)->assertOk();
    hcuBack($id, 12000, 15000, null)->assertOk()->assertJsonPath('data.booking.foreign_paid', [['currency' => 'USD', 'amount' => 10, 'value' => 3000, 'rate' => 300]]);
    hcuBack($id, 11, 3000)->assertJsonValidationErrors('amount');
    hcuBack($id, 10, 3000)->assertOk()->assertJsonPath('data.booking.paid_total', 0);
});

it('takes the advance in EUR', function () {
    hcuRates();
    $this->postJson(HCU_API.'/bookings', hcuBody(['advance_amount' => 93.76, 'advance_method' => 'card', 'advance_currency' => 'EUR', 'rate' => 320]))->assertJsonValidationErrors('advance_amount');
    $this->postJson(HCU_API.'/bookings', hcuBody(['advance_amount' => 20, 'advance_method' => 'card', 'advance_currency' => 'EUR', 'rate' => 321]))->assertJsonValidationErrors('rate');
    expect(HotelBooking::count())->toBe(0);
    $id = $this->postJson(HCU_API.'/bookings', hcuBody(['advance_amount' => 20, 'advance_method' => 'card', 'advance_currency' => 'EUR', 'rate' => 320]))->assertCreated()->assertJsonPath('data.paid_total', 6400)->json('data.id');
    expect(hcuRows($id))->toBe([[6400.0, 'EUR', 20.0, 320.0]])->and(hcuDrawer()['foreign_cash'])->toBe([]); // paid by card
});

it('checks a guest out in USD, exactly paid or with the rest on credit', function () {
    hcuRates();
    hcuDo(hcuStay(), 'check-out', ['total' => 30000, 'paid_total' => 0, 'paid_amount' => 100.17, 'paid_method' => 'cash', 'paid_currency' => 'USD', 'rate' => 299.5])->assertOk()->assertJsonPath('data.paid_total', 30000);
    $id = hcuStay([], 2);
    hcuDo($id, 'check-out', ['total' => 30000, 'paid_total' => 0, 'paid_amount' => 100, 'paid_method' => 'cash', 'paid_currency' => 'USD', 'rate' => 299.5])->assertJsonValidationErrors(['paid_amount' => '50.00 is not paid yet']);
    hcuDo($id, 'check-out', ['total' => 30000, 'paid_total' => 0, 'paid_amount' => 101, 'paid_method' => 'cash', 'paid_currency' => 'USD', 'rate' => 299.5])->assertJsonValidationErrors(['paid_amount' => 'cannot be more']);
    hcuDo($id, 'check-out', ['total' => 30000, 'paid_total' => 0, 'paid_amount' => 100, 'paid_method' => 'cash', 'paid_currency' => 'USD', 'rate' => 299.5, 'credit' => true])->assertOk();
    expect((float) DB::table('pos_sales')->orderByDesc('id')->value('amount_paid'))->toBe(29950.0);
});

it('gives back in USD at check-out when the guest paid too much', function () {
    hcuRates(300);
    $id = hcuStay();
    hcuPay($id, 100, 0, 'USD', 300)->assertOk();
    $this->putJson(HCU_API."/bookings/$id/discount", ['type' => 'amount', 'value' => 4000, 'reason' => 'Regular'])->assertOk();
    hcuRates(310);
    hcuDo($id, 'check-out', ['total' => 26000, 'paid_total' => 30000, 'paid_method' => 'cash', 'paid_currency' => 'USD'])->assertOk()->assertJsonPath('data.paid_total', 26000);
    expect(hcuRows($id)[1])->toBe([-4000.0, 'USD', -13.33, 300.0])->and((float) DB::table('pos_sales')->value('total'))->toBe(26000.0);
});

it('gives everything back when a booking is cancelled: the USD in USD, the rest in own currency', function () {
    hcuRates();
    $id = $this->postJson(HCU_API.'/bookings', hcuBody(['advance_amount' => 40, 'advance_method' => 'cash', 'advance_currency' => 'USD', 'rate' => 299.5]))->json('data.id');
    hcuPay($id, 1000, 11980, null, null)->assertOk();
    $this->patchJson(HCU_API."/bookings/$id/status", ['status' => 'cancelled', 'advance' => 'give_back', 'advance_method' => 'cash', 'advance_currency' => 'USD', 'paid_total' => 12980])->assertOk()->assertJsonPath('data.paid_total', 0);
    expect(array_slice(hcuRows($id), 2))->toBe([[-11980.0, 'USD', -40.0, 299.5], [-1000.0, null, null, null]])
        ->and(hcuDrawer()['cash_sales'])->toBe(0.0)->and(DB::table('pos_sales')->count())->toBe(0);
});

it('lists USD and EUR notes apart from the own cash in the drawer', function () {
    hcuRates();
    $id = hcuStay();
    hcuPay($id, 40, 0)->assertOk();
    hcuPay($id, 5, 11980, 'EUR', 320)->assertOk();
    hcuPay($id, 10, 13580, 'USD', 299.5, 'card')->assertOk();
    hcuPay($id, 700, 16575, null, null)->assertOk();
    hcuBack($id, 15, 17275)->assertOk();
    $drawer = hcuDrawer();
    expect($drawer['cash_sales'])->toBe(700.0)->and($drawer['hotel_cash'])->toBe(700.0)
        ->and($drawer['foreign_cash'])->toBe([['currency' => 'USD', 'amount' => 25.0, 'value' => 7487.5], ['currency' => 'EUR', 'amount' => 5.0, 'value' => 1600.0]])
        ->and(HotelPaymentService::foreignCashForDate(Business::find(4), '2026-12-30'))->toBe([]);
});

it('shows the amount in USD on the emailed bill and in the payments report, and keeps the rate of a finished bill', function () {
    hcuRates();
    $id = hcuStay();
    $report = fn () => $this->getJson(HCU_API.'/reports/payments?from=2026-12-30&to=2026-12-30&view=list&today=2026-12-30')->assertOk()->json('data');
    hcuPay($id, 1000, 0, null, null)->assertOk();
    expect(array_column($report()['columns'], 'key'))->not->toContain('foreign')->and($report()['rows'][0])->not->toHaveKey('foreign');
    hcuPay($id, 40, 1000)->assertOk();
    expect($report()['rows'][1]['foreign'])->toBe('40.00 USD at 299.50')->and((float) $report()['totals']['amount'])->toBe(12980.0)
        ->and(app(HotelBillPdfService::class)->html(Business::find(3), HotelBooking::find($id)))->toContain('Paid, Cash, 40.00 USD at 299.50');

    hcuDo($id, 'check-out', ['total' => 30000, 'paid_total' => 12980, 'paid_amount' => 17020, 'paid_method' => 'cash'])->assertOk();
    hcuRates(310);
    $this->getJson(HCU_API."/bookings/$id/bill")->assertJsonPath('data.booking.currencies.USD', 310)->assertJsonPath('data.booking.bill_currencies.USD', 299.5)->assertJsonPath('data.booking.bill_currencies.EUR', 320);
});

it('works with a company that pays the rooms and a guest who paid on a website', function () {
    hcuRates(300);
    $id = hcuStay(['company_id' => 1, 'bill_to' => 'stay']);
    hcuDo($id, 'charges', ['name' => 'Laundry', 'price' => 1000, 'quantity' => 1])->assertOk();
    hcuPay($id, 3.34, 0, 'USD', 300)->assertJsonValidationErrors('amount');
    hcuDo($id, 'check-out', ['total' => 31000, 'company_total' => 30000, 'paid_total' => 0, 'paid_amount' => 3.33, 'paid_method' => 'cash', 'paid_currency' => 'USD', 'rate' => 300])->assertOk();
    expect((float) DB::table('pos_sales')->value('amount_paid'))->toBe(1000.0);

    $web = hcuStay(['source' => ['key' => 'booking_com', 'price' => 32000, 'paid' => 20000], 'total' => 32000], 2);
    hcuDo($web, 'check-out', ['total' => 32000, 'website_total' => 20000, 'paid_total' => 0, 'paid_amount' => 40, 'paid_method' => 'cash', 'paid_currency' => 'USD', 'rate' => 300])->assertOk()->assertJsonPath('data.paid_total', 12000);
});

it('works in the cash drawer before the migration was run', function () {
    hcuPay(hcuStay(), 500, 0, null, null)->assertOk();
    Schema::table('hotel_payments', fn (Blueprint $t) => $t->dropColumn(['foreign_given', 'change_amount']));
    expect(hcuDrawer()['cash_sales'])->toBe(500.0)->and(hcuDrawer()['foreign_change'])->toBe(0.0);
    Schema::table('hotel_payments', fn (Blueprint $t) => $t->dropColumn(['currency', 'foreign_amount', 'rate']));
    expect(hcuDrawer()['cash_sales'])->toBe(500.0)->and(hcuDrawer()['foreign_cash'])->toBe([]);
});

/** 18,000 is left, which is 60 USD at 300. The guest hands over $given. */
function hcuGive(int $id, float $given, ?float $change, array $over = [])
{
    return hcuDo($id, 'bill/payments', $over + ['amount' => 60, 'currency' => 'USD', 'rate' => 300, 'method' => 'cash', 'paid_total' => 12000, 'given' => $given, 'change' => $change]);
}

it('gives change in own currency for a bigger note', function () {
    hcuRates(300);
    $id = hcuStay();
    hcuPay($id, 12000, 0, null, null)->assertOk();
    hcuGive($id, 100, 12000)->assertOk()->assertJsonPath('data.booking.paid_total', 30000)->assertJsonPath('data.booking.guest_total', 30000)
        ->assertJsonPath('data.payments.1.amount', 18000)->assertJsonPath('data.payments.1.foreign', ['currency' => 'USD', 'amount' => 60, 'rate' => 300, 'given' => 100, 'change' => 12000])
        ->assertJsonPath('data.history.0.text', 'Paid: 18,000.00 (Cash, 60.00 USD at 300.00): 100.00 USD given, 12,000.00 change')
        // Only 60 USD was paid, so only 60 USD can go back
        ->assertJsonPath('data.booking.foreign_paid', [['currency' => 'USD', 'amount' => 60, 'value' => 18000, 'rate' => 300]]);

    // 12,000 came in and went out again as change
    expect(hcuDrawer())->toMatchArray(['cash_sales' => 0.0, 'foreign_change' => 12000.0, 'foreign_cash' => [['currency' => 'USD', 'amount' => 100.0, 'value' => 30000.0]]]);

    hcuDo($id, 'check-out', ['total' => 30000, 'paid_total' => 30000])->assertOk();
    $sale = DB::table('pos_sales')->first();
    expect((float) $sale->total)->toBe(30000.0)->and((float) $sale->amount_paid)->toBe(30000.0)->and(hcuDrawer()['cash_sales'])->toBe(0.0);
});

it('refuses wrong change and typing mistakes, and saves nothing then', function () {
    hcuRates(300);
    $id = hcuStay();
    hcuPay($id, 12000, 0, null, null)->assertOk();
    hcuGive($id, 100, 11000)->assertJsonValidationErrors(['given' => 'change is not right']);
    hcuGive($id, 100, null)->assertJsonValidationErrors('given');
    hcuGive($id, 50, 0)->assertJsonValidationErrors(['given' => 'less than the amount']);
    hcuGive($id, 160, 30000)->assertJsonValidationErrors(['given' => 'too much']);
    hcuGive($id, 18000, 5382000)->assertJsonValidationErrors('given'); // rupees typed as USD
    hcuGive($id, 100, 12000, ['method' => 'card'])->assertJsonValidationErrors(['given' => 'cash payment']);
    hcuGive($id, 100, 12000, ['currency' => null, 'amount' => 18000])->assertJsonValidationErrors('given');
    hcuGive($id, 100, 12000, ['amount' => 100])->assertJsonValidationErrors('amount');
    expect(hcuRows($id))->toHaveCount(1)->and(hcuDrawer()['cash_sales'])->toBe(12000.0);
    hcuGive($id, 60, 0)->assertOk()->assertJsonPath('data.payments.1.foreign.given', null); // the exact amount
});

it('sends the same payment twice only once', function () {
    hcuRates(300);
    $id = hcuStay();
    hcuPay($id, 12000, 0, null, null)->assertOk();
    hcuGive($id, 100, 12000, ['amount' => 50, 'change' => 15000])->assertOk();
    hcuGive($id, 100, 12000, ['amount' => 50, 'change' => 15000])->assertJsonValidationErrors('paid_total');
    expect(hcuDrawer()['foreign_change'])->toBe(15000.0);
});

it('gives change at check-out, for an advance, and with a rate that does not divide evenly', function () {
    hcuRates(); // 299.5: 30,000 is 100.17 USD
    $out = ['total' => 30000, 'paid_total' => 0, 'paid_amount' => 100.17, 'paid_method' => 'cash', 'paid_currency' => 'USD', 'rate' => 299.5, 'given' => 120];
    hcuDo($id = hcuStay(), 'check-out', $out + ['change' => 5939.08])->assertJsonValidationErrors('given');
    hcuDo($id, 'check-out', $out + ['change' => 5940])->assertOk()->assertJsonPath('data.paid_total', 30000); // 120 x 299.5 = 35,940
    hcuDo($two = hcuStay([], 2), 'check-out', ['paid_amount' => 0, 'credit' => true, 'change' => 0] + $out)->assertJsonValidationErrors('given'); // notes, but nothing paid
    expect(HotelBooking::find($two)->status)->toBe('checked_in');

    $id = $this->postJson(HCU_API.'/bookings', hcuBody(['advance_amount' => 40, 'advance_method' => 'cash', 'advance_currency' => 'USD', 'rate' => 299.5, 'given' => 50, 'change' => 2995]))->assertCreated()->assertJsonPath('data.paid_total', 11980)->json('data.id');
    expect(hcuDrawer())->toMatchArray(['foreign_change' => 8935.0, 'cash_sales' => -8935.0]);

    // Cancelled: the 40 USD that were paid go back, and 10 USD stay for the change
    $this->patchJson(HCU_API."/bookings/$id/status", ['status' => 'cancelled', 'advance' => 'give_back', 'advance_method' => 'cash', 'advance_currency' => 'USD', 'paid_total' => 11980])->assertOk()->assertJsonPath('data.paid_total', 0);
    expect(hcuDrawer()['foreign_cash'])->toBe([['currency' => 'USD', 'amount' => 130.0, 'value' => 38935.0]])->and(hcuDrawer()['cash_sales'])->toBe(-8935.0);
});
