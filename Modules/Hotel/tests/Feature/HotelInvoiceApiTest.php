<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Modules\Business\Models\Business;
use Modules\Hotel\Services\HotelBillPdfService;
use Modules\Hotel\Services\HotelCompanyService;
use Modules\Hotel\Services\HotelInvoiceService;
use Modules\Mail\Mail\ComposedMail;
use Modules\Mail\Services\BusinessMailerService;
use Modules\Pos\Http\Middleware\EnsureFeatureInPlan;
use Modules\Pos\Http\Middleware\EnsureSubscriptionSettled;
use Modules\Pos\Models\Customer;
use Modules\Pos\Services\PosCashDrawerService;

require_once __DIR__.'/../Support/pos_tables.php';

const HIN_API = '/api/v1/pos/hotel';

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
    hinActAs(1);
});

function hinActAs(int $id): void
{
    $user = new User();
    $user->id = $id;
    $user->name = 'Kamal';
    test()->actingAs($user, 'sanctum');
}

/** Two nights in a double: 200. */
function hinBody(string $billTo = 'all', ?int $company = 1, array $over = []): array
{
    return $over + ['check_in' => '2026-12-30', 'check_out' => '2027-01-01', 'total' => 200, 'lines' => [['room_type_id' => 1, 'rooms' => 1, 'guests' => 1]],
        'guest' => ['name' => 'Nimal'], 'company_id' => $company, 'bill_to' => $billTo];
}

function hinStay(string $billTo = 'all', ?int $company = 1, int $room = 1): int
{
    $id = test()->postJson(HIN_API.'/bookings', hinBody($billTo, $company))->assertCreated()->json('data.id');
    test()->postJson(HIN_API."/bookings/$id/check-in", ['rooms' => [$room]])->assertOk();

    return $id;
}

function hinOut(int $id, array $over = [])
{
    return test()->postJson(HIN_API."/bookings/$id/check-out", $over + ['total' => 200, 'company_total' => 200, 'paid_total' => 0]);
}

/** Checked out, 200 on the credit of the company. */
function hinOwed(int $room = 1, int $company = 1): int
{
    hinOut($id = hinStay('all', $company, $room))->assertOk();

    return $id;
}

function hinMake(float $total, int $company = 1, string $month = '2026-12')
{
    return test()->postJson(HIN_API.'/invoices', ['company_id' => $company, 'month' => $month, 'total' => $total]);
}

function hinPay(int $id, float $amount, float $left, string $method = 'cash')
{
    return test()->postJson(HIN_API."/invoices/$id/payments", ['amount' => $amount, 'left' => $left, 'method' => $method]);
}

it('puts the bill on the credit of the company at check-out', function () {
    $id = hinStay();
    $this->getJson(HIN_API."/bookings/$id/bill")->assertJsonPath('data.booking.company_total', 200)->assertJsonPath('data.booking.guest_total', 0);
    hinOut($id)->assertOk();

    $sale = DB::table('pos_sales')->first();
    $customer = DB::table('pos_customers')->where('name', 'Lanka Travels')->first();
    expect($sale->payment_method)->toBe('credit')->and((float) $sale->amount_paid)->toBe(0.0)->and((int) $sale->pos_customer_id)->toBe($customer->id)
        ->and($sale->credit_due_date)->toStartWith('2027-01-13')->and((float) $customer->credit_limit)->toBe(1000.0);
    $this->getJson(HIN_API.'/companies')->assertJsonPath('data.companies.1.owed', 200)->assertJsonPath('data.companies.0.owed', 0);

    // The next stay uses the same record
    hinOwed(2);
    expect(DB::table('pos_customers')->where('name', 'Lanka Travels')->count())->toBe(1);
});

it('splits the bill: rooms with their discount, service charge and tax to the company', function () {
    $id = hinStay('stay');
    DB::table('hotel_bookings')->where('id', $id)->update(['service_percent' => 10, 'tax_lines' => json_encode([['name' => 'VAT', 'type' => 'percent', 'value' => 5]])]);
    $this->postJson(HIN_API."/bookings/$id/charges", ['name' => 'Laundry', 'price' => 50, 'quantity' => 1])->assertOk();
    // 250 less 50 = 200; rooms 160 of it. 160 + 16 + 8.80 = 184.80, all: 200 + 20 + 11 = 231
    $this->putJson(HIN_API."/bookings/$id/discount", ['type' => 'amount', 'value' => 50, 'reason' => 'Regular'])->assertOk()
        ->assertJsonPath('data.booking.bill_total', 231)->assertJsonPath('data.booking.company_total', 184.8)->assertJsonPath('data.booking.guest_total', 46.2);

    $this->postJson(HIN_API."/bookings/$id/bill/payments", ['amount' => 47, 'method' => 'cash', 'paid_total' => 0])->assertJsonValidationErrors('amount');
    $out = ['total' => 231, 'company_total' => 184.8];
    hinOut($id, $out + ['credit' => true])->assertJsonValidationErrors(['paid_amount' => 'guest is not paid yet']);
    hinOut($id, $out + ['paid_amount' => 231, 'paid_method' => 'cash'])->assertJsonValidationErrors('paid_amount'); // an older app
    hinOut($id, ['company_total' => 0] + $out)->assertJsonValidationErrors('total');
    hinOut($id, $out + ['paid_amount' => 46.2, 'paid_method' => 'cash'])->assertOk();
    $sale = DB::table('pos_sales')->first();
    expect((float) $sale->total)->toBe(231.0)->and((float) $sale->amount_paid)->toBe(46.2)
        ->and(app(PosCashDrawerService::class)->todayStatus(Business::find(3))['cash_sales'])->toBe(46.2);
    expect(app(HotelBillPdfService::class)->html(Business::find(3), \Modules\Hotel\Models\HotelBooking::find($id)))->toContain('Lanka Travels pays')->toContain('184.80');
});

it('stops a check-out that goes over the credit limit', function () {
    DB::table('hotel_companies')->where('id', 1)->update(['credit_limit' => 300]);
    hinOwed();
    $second = hinStay('all', 1, 2);
    hinOut($second)->assertJsonValidationErrors(['pos_customer_id' => 'Credit limit exceeded for Lanka Travels']);
    expect(DB::table('hotel_bookings')->where('id', $second)->value('status'))->toBe('checked_in');

    // A higher limit on the company also counts in Customers
    $this->putJson(HIN_API.'/companies/1', ['name' => 'Lanka Travels', 'kind' => 'agent', 'is_active' => true, 'discount_percent' => 0, 'credit_limit' => 400, 'pay_days' => 14, 'prices' => []])
        ->assertOk()->assertJsonPath('data.credit_limit', 400);
    hinOut($second)->assertOk();
});

it('changes who pays while the bill is open', function () {
    $id = hinStay('guest');
    $url = HIN_API."/bookings/$id/bill-to";
    $this->putJson($url, ['bill_to' => 'nobody'])->assertJsonValidationErrors('bill_to');
    $this->putJson($url, ['bill_to' => 'stay'])->assertOk()->assertJsonPath('data.booking.bill_to', 'stay')->assertJsonPath('data.history.0.text', 'Lanka Travels pays rooms and package');
    $this->putJson($url, ['bill_to' => 'all'])->assertOk();
    hinOut($id)->assertOk();
    $this->putJson($url, ['bill_to' => 'guest'])->assertJsonValidationErrors('status');

    $alone = hinStay('guest', null, 2);
    $this->putJson(HIN_API."/bookings/$alone/bill-to", ['bill_to' => 'all'])->assertJsonValidationErrors('bill_to');
});

it('keeps who pays when an older app saves, and drops it with the company', function () {
    $this->postJson(HIN_API.'/bookings', hinBody('all', null))->assertCreated()->assertJsonPath('data.bill_to', 'guest');
    $id = $this->postJson(HIN_API.'/bookings', hinBody('stay'))->assertCreated()->json('data.id');
    $old = hinBody();
    unset($old['bill_to'], $old['company_id']);
    $this->putJson(HIN_API."/bookings/$id", $old)->assertOk()->assertJsonPath('data.bill_to', 'stay');
    $this->putJson(HIN_API."/bookings/$id", hinBody('stay', null))->assertOk()->assertJsonPath('data.bill_to', 'guest');
    $this->postJson(HIN_API.'/bookings', hinBody('all', 1, ['advance_amount' => 10, 'advance_method' => 'cash']))->assertJsonValidationErrors('advance_amount');
});

it('makes a monthly invoice of the stays that are not invoiced yet', function () {
    hinOwed(1);
    hinOwed(2);
    hinOwed(3, 2); // another company
    hinActAs(1);
    $ready = $this->getJson(HIN_API.'/invoices')->assertOk()->json('data.ready');
    expect(array_column($ready, 'total', 'company'))->toEqual(['ABC' => 200, 'Lanka Travels' => 400])
        ->and($ready[1]['month'])->toBe('2026-12')->and(array_column($ready[1]['stays'], 'rooms'))->toBe(['101', '102']);

    hinMake(200)->assertJsonValidationErrors('total');
    hinMake(400)->assertCreated()->assertJsonPath('data.reference', 'INV-0001')->assertJsonPath('data.total', 400)->assertJsonPath('data.left', 400)
        ->assertJsonPath('data.status', 'unpaid')->assertJsonPath('data.due_on', '2027-01-13')->assertJsonCount(2, 'data.lines')->assertJsonPath('data.by', 'Kamal');
    hinMake(400)->assertJsonValidationErrors(['total' => 'on an invoice already']);
    hinMake(200, 9)->assertNotFound();
    hinMake(200, 2)->assertCreated()->assertJsonPath('data.reference', 'INV-0002');
    $this->getJson(HIN_API.'/invoices')->assertJsonPath('data.ready', [])->assertJsonPath('data.invoices.*.reference', ['INV-0002', 'INV-0001']);

    // A guest who leaves later in the month goes on a new invoice
    DB::table('hotel_rooms')->update(['condition' => 'clean']);
    hinOwed(1);
    hinMake(200)->assertCreated()->assertJsonPath('data.reference', 'INV-0003')->assertJsonCount(1, 'data.lines');
});

it('takes part and full payments of an invoice', function () {
    hinOwed(1);
    hinOwed(2);
    $id = hinMake(400)->json('data.id');
    hinPay($id, 401, 400)->assertJsonValidationErrors('amount');
    hinPay($id, 250, 400)->assertOk()->assertJsonPath('data.paid', 250)->assertJsonPath('data.left', 150)->assertJsonPath('data.status', 'part')
        ->assertJsonPath('data.payments.0.amount', 250)->assertJsonPath('data.payments.0.by', 'Kamal');
    hinPay($id, 100, 400)->assertJsonValidationErrors('left'); // the same screen twice
    // Cash is in the drawer today, a bank transfer is not
    expect(app(PosCashDrawerService::class)->todayStatus(Business::find(3))['cash_sales'])->toBe(250.0);

    $this->travelTo('2027-01-20 08:00:00');
    $this->getJson(HIN_API."/invoices/$id")->assertJsonPath('data.status', 'overdue');
    hinPay($id, 150, 150, 'bank')->assertOk()->assertJsonPath('data.status', 'paid')->assertJsonCount(2, 'data.payments');
    expect((float) DB::table('pos_sales')->sum('amount_paid'))->toBe(400.0)
        ->and(app(PosCashDrawerService::class)->todayStatus(Business::find(3))['cash_sales'])->toBe(0.0);
    $this->getJson(HIN_API.'/companies')->assertJsonPath('data.companies.1.owed', 0);
});

it('cancels an unpaid invoice, and only then opens the bill again', function () {
    $booking = hinOwed();
    $id = hinMake(200)->json('data.id');
    $reopen = fn () => $this->postJson(HIN_API."/bookings/$booking/bill/reopen", ['reason' => 'Wrong price']);
    $reopen()->assertJsonValidationErrors(['status' => 'INV-0001']);
    $this->postJson(HIN_API."/invoices/$id/cancel", [])->assertJsonValidationErrors('reason');
    $this->postJson(HIN_API."/invoices/$id/cancel", ['reason' => 'Wrong stay'])->assertOk()->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.left', 0);
    hinPay($id, 10, 0)->assertJsonValidationErrors('status');
    $this->getJson(HIN_API.'/invoices')->assertJsonCount(1, 'data.ready');

    $reopen()->assertOk();
    $this->getJson(HIN_API.'/invoices')->assertJsonCount(0, 'data.ready');
    $this->postJson(HIN_API."/bookings/$booking/bill/close", ['total' => 200, 'company_total' => 200, 'paid_total' => 0])->assertOk();
    $again = hinMake(200)->assertCreated()->assertJsonPath('data.reference', 'INV-0002')->json('data.id');
    hinPay($again, 50, 200)->assertOk();
    $this->postJson(HIN_API."/invoices/$again/cancel", ['reason' => 'Test'])->assertJsonValidationErrors(['reason' => 'has paid part']);
});

it('emails the invoice as a PDF', function () {
    Mail::fake();
    $booking = hinOwed(1, 2);
    $id = hinMake(200, 2)->assertJsonPath('data.email.to', null)->json('data.id');
    $body = ['to' => 'accounts@abc.example', 'subject' => 'Invoice', 'text' => 'Hello'];
    $this->postJson(HIN_API."/invoices/$id/email", ['to' => 'wrong'] + $body)->assertJsonValidationErrors('to');
    $this->postJson(HIN_API."/invoices/$id/email", $body)->assertOk()->assertJsonPath('data.sent_to', 'accounts@abc.example')->assertJsonPath('data.contact.email', 'accounts@abc.example');
    Mail::assertSent(ComposedMail::class, 1);

    $invoice = \Modules\Hotel\Models\HotelInvoice::find($id);
    $html = app(HotelBillPdfService::class)->invoiceHtml(Business::find(3), app(HotelInvoiceService::class)->details(Business::find(3), $invoice, '2026-12-30'));
    expect($html)->toContain('INV-0001')->toContain('BK-0001')->toContain('Nimal')->toContain('200.00')->not->toContain('—');
});

it('says why an email was not sent', function () {
    // 422, because the app takes a 5xx for no internet
    $this->mock(BusinessMailerService::class)->shouldReceive('send')->andReturn(['success' => false, 'error' => 'Wrong password']);
    hinOwed();
    $id = hinMake(200)->json('data.id');
    $this->postJson(HIN_API."/invoices/$id/email", ['to' => 'a@b.example', 'subject' => 'Invoice', 'text' => 'Hello'])->assertJsonValidationErrors(['to' => 'Wrong password']);
    $this->getJson(HIN_API."/invoices/$id")->assertJsonPath('data.sent_at', null);
});

it('keeps the company in Customers and names it in the report', function () {
    hinOwed();
    expect(fn () => HotelCompanyService::ensureNotCompany(Customer::where('name', 'Lanka Travels')->first()))->toThrow('company in the Hotel tab');
    HotelCompanyService::ensureNotCompany(Customer::where('name', 'Nimal')->first());
    $owed = app(\Modules\Hotel\Services\HotelActivityReportService::class)->owed(Business::find(3));
    expect($owed[0]['state'])->toBe('Company credit')->and($owed[0]['left'])->toEqual(200);
});

it('counts unpaid credit in Finance and the Sales Report until it is paid', function () {
    Schema::drop('pos_sale_returns'); // no returns in this report
    $finance = fn () => (new ReflectionMethod(\Modules\Pos\Services\FinanceFlowService::class, 'income'))
        ->invoke(app(\Modules\Pos\Services\FinanceFlowService::class), Business::find(3), ['total' => 0]);
    $day = \Illuminate\Support\Carbon::today();
    $filter = ['from' => $day, 'to' => $day->copy()->endOfDay(), 'branch' => null, 'counter' => null, 'group_by' => null, 'txn_source' => null, 'txn_status' => null, 'q' => null, 'page' => 1, 'per_page' => 10];
    $report = fn () => app(\Modules\Pos\Services\SalesReportService::class)->build(Business::find(3), $filter)['summary'];
    $check = function (float $owed, int $count, float $income) use ($finance, $report) {
        expect($finance()['credits'])->toMatchArray(['owed' => $owed, 'count' => $count])->and($finance()['to_collect'])->toBe($owed)
            ->and($finance()['year']['pos_total'])->toBe($income)->and($report()['credit_outstanding'])->toBe($owed);
    };

    hinOwed();
    $check(200.0, 1, 200.0);
    $id = hinMake(200)->json('data.id');
    $check(200.0, 1, 200.0);
    hinPay($id, 50, 200)->assertOk();
    $check(150.0, 1, 200.0);
    hinPay($id, 150, 150)->assertOk();
    $check(0.0, 0, 200.0);

    // An ordinary credit sale of the POS, a cancelled one and one of another business
    $sale = ['business_id' => 3, 'user_id' => 1, 'status' => 'completed', 'payment_method' => 'credit', 'channel' => 'retail', 'total' => 80, 'amount_paid' => 30, 'is_settled' => 1, 'sold_at' => now()];
    DB::table('pos_sales')->insert([$sale, ['status' => 'void'] + $sale, ['business_id' => 4] + $sale]);
    $check(50.0, 1, 280.0);
});

it('needs the companies permission and stays inside the hotel', function () {
    hinOwed();
    $id = hinMake(200)->json('data.id');
    DB::table('business_members')->insert(['user_id' => 5, 'business_id' => 3, 'role' => 'staff', 'permissions' => json_encode(['hotel_bookings']), 'status' => 'active']);
    hinActAs(5);
    $this->getJson(HIN_API.'/invoices')->assertForbidden();
    hinPay($id, 10, 200)->assertForbidden();
    hinActAs(2);
    $this->withHeader('X-Business-Id', '4')->getJson(HIN_API."/invoices/$id")->assertNotFound();
});

it('shows invoices page by page, with the numbers of every tab', function () {
    hinOwed();
    $open = hinMake(200)->assertCreated()->json('data.id');
    // 45 older ones without a stay count as paid; the last two are cancelled
    foreach (range(1, 45) as $n) {
        DB::table('hotel_invoices')->insert(['business_id' => 3, 'company_id' => 2, 'number' => 100 + $n, 'month' => '2023-03', 'issued_on' => '2023-04-01', 'due_on' => '2023-05-01',
            'total' => 10, 'cancelled_at' => $n > 43 ? now() : null]);
    }
    DB::table('hotel_invoices')->insert(['business_id' => 4, 'company_id' => 9, 'number' => 1, 'month' => '2026-12', 'issued_on' => '2026-12-30', 'due_on' => '2027-01-30', 'total' => 10]);
    $get = fn (string $query) => $this->getJson(HIN_API."/invoices?per_page=20&$query")->assertOk()->json('data');

    $first = $get('page=1');
    expect($first['invoices'])->toHaveCount(20)->and($first['invoices'][0]['reference'])->toBe('INV-0145')
        ->and($first['meta'])->toEqual(['total' => 46, 'current_page' => 1, 'last_page' => 3, 'per_page' => 20, 'left' => 200,
            'counts' => ['all' => 46, 'open' => 1, 'overdue' => 0, 'paid' => 43, 'cancelled' => 2]]);
    expect($get('page=3')['invoices'])->toHaveCount(6)
        ->and($get('page=9')['meta']['current_page'])->toBe(3) // the last page became empty
        ->and(array_column($get('tab=open')['invoices'], 'id'))->toBe([$open])
        ->and($get('tab=paid')['meta'])->toMatchArray(['total' => 43, 'left' => 0]);

    // The search looks in every page
    expect($get('q=lanka')['meta']['counts'])->toBe(['all' => 1, 'open' => 1, 'overdue' => 0, 'paid' => 0, 'cancelled' => 0])
        ->and($get('q=march+2023')['meta']['total'])->toBe(45)->and($get('q=inv-0144')['meta']['total'])->toBe(1)->and($get('q=nothing')['invoices'])->toBe([]);
    $this->travelTo('2027-03-01 08:00:00');
    expect($get('tab=overdue')['meta'])->toMatchArray(['total' => 1, 'left' => 200]);

    // An older app still gets the short list without pages
    $old = $this->getJson(HIN_API.'/invoices')->assertOk()->json('data');
    expect($old['invoices'])->toHaveCount(1)->and($old)->not->toHaveKey('meta');
    $this->getJson(HIN_API.'/invoices?per_page=5000')->assertJsonValidationErrors('per_page');
    $this->getJson(HIN_API.'/invoices?per_page=20&tab=x')->assertJsonValidationErrors('tab');
});
