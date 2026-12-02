<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\Account\Services\AccountService;
use Modules\Business\Models\Business;
use Modules\Pos\Models\Sale;
use Modules\Pos\Services\CouponService;
use Modules\Pos\Services\CustomerCreditService;
use Modules\Pos\Services\CustomerSubscriptionService;
use Modules\Pos\Services\GiftCardService;
use Modules\Pos\Services\PosNotificationService;
use Modules\Pos\Services\PosSettingsService;
use Modules\Pos\Services\ProductRentalService;
use Modules\Pos\Services\SalePaymentSettlementService;
use Modules\Pos\Services\SaleService;
use Modules\Pos\Services\SaleStockConsumptionService;
use Modules\Product\Services\ProductDiscountService;
use Modules\Product\Services\ProductPricingCandidatesService;
use Modules\Product\Services\SaleCampaignService;
use Modules\Service\Models\JobOrder;
use Modules\Service\Models\JobStatus;
use Modules\Service\Models\JobTemplate;
use Modules\Service\Services\JobOrderService;
use Modules\Service\Services\ServiceRequestService;

// Repair jobs: intake with an advance, statuses, and the hand-over sale that
// uses the advance up. Builds only the tables this flow touches.
beforeEach(function () {
    Schema::create('users', function (Blueprint $t) {
        $t->id();
        $t->string('name');
        $t->string('email')->unique();
        $t->string('password')->nullable();
        $t->timestamps();
    });
    Schema::create('businesses', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('user_id');
        $t->string('name');
        $t->timestamps();
    });
    // Eager-loaded by the sale (all empty here)
    foreach (['products', 'service_items', 'accounts'] as $table) {
        Schema::create($table, fn (Blueprint $t) => $t->id());
    }
    Schema::create('pos_customers', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->string('name');
        $t->string('phone')->nullable();
        $t->timestamps();
    });
    Schema::create('pos_sale_cheques', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('pos_sale_id');
        $t->string('status')->nullable();
        $t->timestamps();
    });
    Schema::create('pos_sales', function (Blueprint $t) {
        $t->id();
        foreach (['business_id', 'branch_id', 'pos_counter_id', 'user_id', 'credit_account_id', 'pos_customer_id', 'pos_coupon_id', 'pos_gift_card_id'] as $c) {
            $t->unsignedBigInteger($c)->nullable();
        }
        foreach (['sale_number', 'client_uuid', 'offline_ref', 'status', 'payment_method', 'channel', 'notes'] as $c) {
            $t->string($c)->nullable();
        }
        foreach (['subtotal', 'total', 'amount_paid', 'discount_percent', 'discount_amount', 'coupon_discount', 'gift_card_amount', 'job_advance_amount', 'amount_tendered', 'change_amount'] as $c) {
            $t->decimal($c, 14, 2)->nullable()->default(0);
        }
        $t->date('credit_due_date')->nullable();
        $t->dateTime('sold_at')->nullable();
        $t->boolean('is_settled')->default(true);
        $t->dateTime('settled_at')->nullable();
        $t->timestamps();
    });
    Schema::create('pos_sale_items', function (Blueprint $t) {
        $t->id();
        foreach (['pos_sale_id', 'product_id', 'service_item_id', 'job_order_id', 'product_stock_layer_id', 'sort_order', 'warranty_days'] as $c) {
            $t->unsignedBigInteger($c)->nullable();
        }
        foreach (['product_name', 'sku', 'selling_unit_label', 'warranty_type'] as $c) {
            $t->string($c)->nullable();
        }
        foreach (['selling_unit_factor', 'quantity', 'unit_cost', 'discount_amount', 'unit_sell_price', 'line_total'] as $c) {
            $t->decimal($c, 14, 3)->nullable();
        }
        $t->date('warranty_expires_at')->nullable();
        $t->json('custom_requirement_values')->nullable();
        $t->timestamps();
    });

    // The real job tables
    $migration = require base_path('Modules/Service/database/migrations/2026_12_02_100000_create_job_orders_tables.php');
    Schema::disableForeignKeyConstraints();
    $migration->up();
    (require base_path('Modules/Service/database/migrations/2026_12_02_100200_add_customer_email_to_job_orders.php'))->up();

    DB::table('users')->insert(['id' => 1, 'name' => 'Owner', 'email' => 'owner@example.test']);
    DB::table('businesses')->insert(['id' => 12, 'user_id' => 1, 'name' => 'Fix It']);
});

function jobUser(): User
{
    return User::query()->findOrFail(1);
}

function jobBusiness(): Business
{
    return Business::query()->findOrFail(12);
}

/** No deposit account set: payments are recorded without ledger entries. */
function jobService(): JobOrderService
{
    $settings = Mockery::mock(PosSettingsService::class);
    $settings->shouldReceive('forBusiness')->andReturn(['default_deposit_account_id' => null]);

    return new JobOrderService(Mockery::mock(AccountService::class), $settings);
}

function jobSaleService(JobOrderService $jobs, SalePaymentSettlementService $payments, ?CustomerCreditService $credit = null): SaleService
{
    $settings = Mockery::mock(PosSettingsService::class);
    $settings->shouldReceive('forBusiness')->andReturn(['default_deposit_account_id' => 5, 'branch_stock_separate' => false]);
    $pricing = Mockery::mock(ProductPricingCandidatesService::class);
    $pricing->shouldReceive('activeForProducts')->andReturn(collect());
    $notifications = Mockery::mock(PosNotificationService::class);
    $notifications->shouldReceive('notifyLargeSale');
    $gift = Mockery::mock(GiftCardService::class);
    $gift->shouldReceive('refundForSale');
    $coupons = Mockery::mock(CouponService::class);
    $coupons->shouldReceive('reverseForSale');

    return new SaleService(
        Mockery::mock(SaleStockConsumptionService::class),
        $payments,
        Mockery::mock(ProductDiscountService::class),
        Mockery::mock(SaleCampaignService::class),
        $settings,
        Mockery::mock(ServiceRequestService::class),
        $notifications,
        Mockery::mock(CustomerSubscriptionService::class),
        Mockery::mock(ProductRentalService::class),
        $gift,
        $coupons,
        $credit ?? Mockery::mock(CustomerCreditService::class),
        $pricing,
        $jobs,
    );
}

function readyJob(JobOrderService $jobs, float $advance, float $price): JobOrder
{
    $job = $jobs->create(jobBusiness(), jobUser(), [
        'customer_name'  => 'Nimal',
        'customer_phone' => '077 123 4567',
        'title'          => 'Laptop Repair',
        'advance_amount' => $advance,
        'selling_price'  => $price,
        'cost_amount'    => 1500,
    ]);
    $ready = JobStatus::query()->where('business_id', 12)->where('name', 'Completed')->firstOrFail();

    return $jobs->changeStatus(jobBusiness(), $job, jobUser(), $ready->id);
}

test('a new business gets a starting workflow with exactly one start status', function () {
    $statuses = jobService()->statuses(jobBusiness());

    expect($statuses)->toHaveCount(8)
        ->and($statuses->where('is_initial', true))->toHaveCount(1)
        ->and($statuses->firstWhere('name', 'Cancelled')->is_cancelled)->toBeTrue()
        ->and($statuses->firstWhere('name', 'Completed')->can_issue)->toBeTrue();
});

test('making another status the start status clears the old one', function () {
    $jobs = jobService();
    $jobs->ensureDefaultStatuses(jobBusiness());

    $jobs->saveStatus(jobBusiness(), ['name' => 'Checked In', 'is_initial' => true]);

    expect(JobStatus::query()->where('is_initial', true)->pluck('name')->all())->toBe(['Checked In']);
});

test('intake numbers jobs in order and holds the advance', function () {
    $jobs = jobService();
    $template = JobTemplate::query()->create([
        'business_id' => 12, 'name' => 'Phone Repair', 'estimate_min' => 5000, 'estimate_max' => 10000,
        'advance_type' => 'percent', 'advance_value' => 20, 'default_price' => 8000,
        'fields' => [['key' => 'imei', 'label' => 'IMEI', 'type' => 'text', 'options' => [], 'required' => true]],
    ]);
    expect($template->suggestedAdvance())->toBe(2000.0);

    $first  = $jobs->create(jobBusiness(), jobUser(), ['customer_phone' => '0771234567', 'job_template_id' => $template->id, 'advance_amount' => 2000,
        'field_values' => [['key' => 'imei', 'label' => 'IMEI', 'type' => 'text', 'value' => '3519']]]);
    $second = $jobs->create(jobBusiness(), jobUser(), ['customer_name' => 'Kamal']);

    expect($first->job_number)->toBe('JOB-00001')
        ->and($second->job_number)->toBe('JOB-00002')
        ->and((float) $first->advance_amount)->toBe(2000.0)
        ->and((float) $first->selling_price)->toBe(8000.0)       // from the template
        ->and($first->title)->toBe('Phone Repair')
        ->and($first->status->is_initial)->toBeTrue()
        ->and($first->field_values[0]['value'])->toBe('3519')
        ->and($first->payments)->toHaveCount(1)
        ->and($jobs->cashForDate(jobBusiness(), now()->toDateString()))->toBe(2000.0);
});

test('an offline intake uploaded twice is the same job', function () {
    $jobs = jobService();
    $a = $jobs->create(jobBusiness(), jobUser(), ['customer_name' => 'Ruwan', 'offline_ref' => 'OFF-JOB-7K2Q', 'advance_amount' => 500]);
    $b = $jobs->create(jobBusiness(), jobUser(), ['customer_name' => 'Ruwan', 'offline_ref' => 'OFF-JOB-7K2Q', 'advance_amount' => 500]);

    expect($b->id)->toBe($a->id)
        ->and(JobOrder::query()->count())->toBe(1)
        ->and($jobs->cashForDate(jobBusiness(), now()->toDateString()))->toBe(500.0);
});

test('a job needs a customer, picked or typed', function () {
    jobService()->create(jobBusiness(), jobUser(), ['title' => 'Laptop']);
})->throws(ValidationException::class);

test('search finds a phone number typed with spaces', function () {
    $jobs = jobService();
    $jobs->create(jobBusiness(), jobUser(), ['customer_name' => 'Nimal', 'customer_phone' => '0771234567']);
    $jobs->create(jobBusiness(), jobUser(), ['customer_name' => 'Sunil', 'customer_phone' => '0719999999']);

    $hits = $jobs->list(jobBusiness(), ['q' => '077 123'])['rows'];

    expect($hits->pluck('customer_name')->all())->toBe(['Nimal']);
});

test('the ready filter lists only jobs waiting to be collected', function () {
    $jobs = jobService();
    $ready = readyJob($jobs, advance: 0, price: 1000);
    $jobs->create(jobBusiness(), jobUser(), ['customer_name' => 'Still in repair']);

    $result = $jobs->list(jobBusiness(), ['status' => 'ready']);

    expect($result['rows']->pluck('id')->all())->toBe([$ready->id])
        ->and($result['counts']['ready'])->toBe(1)
        ->and($result['counts']['open'])->toBe(2)
        ->and($result['counts']['all'])->toBe(2);
});

test('cancelling a job can give its advance back', function () {
    $jobs = jobService();
    $job = $jobs->create(jobBusiness(), jobUser(), ['customer_name' => 'Nimal', 'advance_amount' => 3000]);
    $cancelled = JobStatus::query()->where('is_cancelled', true)->firstOrFail();

    $job = $jobs->changeStatus(jobBusiness(), $job, jobUser(), $cancelled->id, 'Customer changed mind', refundAdvance: true);

    expect((float) $job->advance_amount)->toBe(0.0)
        ->and($job->logs->last()->to_name)->toBe('Cancelled')
        ->and($jobs->cashForDate(jobBusiness(), now()->toDateString()))->toBe(0.0);
});

test('the hand-over sale charges the full price but only takes the balance', function () {
    $jobs = jobService();
    $job  = readyJob($jobs, advance: 3000, price: 8000);

    $payments = Mockery::mock(SalePaymentSettlementService::class);
    // Only the 5000 balance is new money; the 3000 advance was banked at intake.
    $payments->shouldReceive('settle')->once()->withArgs(fn ($sale, $b, $u, $acct, $amount, $method) => $amount === 5000.0 && $method === 'cash');

    $sale = jobSaleService($jobs, $payments)->checkout(
        jobBusiness(), jobUser(),
        [['item_type' => 'job', 'job_order_id' => $job->id, 'quantity' => 1]],
        'cash', null, null, null, amountTendered: 5000,
    );

    $job->refresh();
    expect((float) $sale->total)->toBe(8000.0)
        ->and((float) $sale->job_advance_amount)->toBe(3000.0)
        ->and($sale->netPaymentAmount())->toBe(5000.0)
        ->and($sale->items->first()->job_order_id)->toBe($job->id)
        ->and((float) $sale->items->first()->unit_cost)->toBe(1500.0)
        ->and($job->pos_sale_id)->toBe($sale->id)
        ->and($job->status->name)->toBe('Delivered');
});

test('a job cannot be handed over twice', function () {
    $jobs = jobService();
    $job  = readyJob($jobs, advance: 0, price: 2000);
    $payments = Mockery::mock(SalePaymentSettlementService::class);
    $payments->shouldReceive('settle');
    $pos = jobSaleService($jobs, $payments);

    $pos->checkout(jobBusiness(), jobUser(), [['item_type' => 'job', 'job_order_id' => $job->id, 'quantity' => 1]], 'cash', null, null, null);
    $pos->checkout(jobBusiness(), jobUser(), [['item_type' => 'job', 'job_order_id' => $job->id, 'quantity' => 1]], 'cash', null, null, null);
})->throws(ValidationException::class, 'already handed over');

test('an advance bigger than the bill is handed back', function () {
    $jobs = jobService();
    $job  = readyJob($jobs, advance: 3000, price: 2500);

    $payments = Mockery::mock(SalePaymentSettlementService::class);
    $payments->shouldNotReceive('settle'); // nothing new to bank

    $sale = jobSaleService($jobs, $payments)->checkout(
        jobBusiness(), jobUser(),
        [['item_type' => 'job', 'job_order_id' => $job->id, 'quantity' => 1]],
        'cash', null, null, null, amountTendered: 0,
    );

    expect((float) $sale->job_advance_amount)->toBe(2500.0)
        ->and((float) $job->refresh()->advance_amount)->toBe(2500.0)
        // 3000 in at intake, 500 back out at hand-over
        ->and($jobs->cashForDate(jobBusiness(), now()->toDateString()))->toBe(2500.0);
});

test('a credit hand-over only puts the balance on the customer account', function () {
    $jobs = jobService();
    $job  = readyJob($jobs, advance: 3000, price: 8000);
    $payments = Mockery::mock(SalePaymentSettlementService::class);
    $payments->shouldNotReceive('settle');
    // The credit limit is checked against the balance, not the full price
    $credit = Mockery::mock(CustomerCreditService::class);
    $credit->shouldReceive('assertWithinLimit')->once()->withArgs(fn ($b, $cid, $due) => $due === 5000.0);

    DB::table('pos_customers')->insert(['id' => 40, 'business_id' => 12, 'name' => 'Nimal']);
    $sale = jobSaleService($jobs, $payments, $credit)->checkout(
        jobBusiness(), jobUser(),
        [['item_type' => 'job', 'job_order_id' => $job->id, 'quantity' => 1]],
        'credit', null, null, null, customerId: 40,
    );

    expect($sale->creditDue())->toBe(5000.0);
});

test('voiding the hand-over sale puts the job back, still holding its advance', function () {
    $jobs = jobService();
    $job  = readyJob($jobs, advance: 3000, price: 8000);
    $payments = Mockery::mock(SalePaymentSettlementService::class);
    $payments->shouldReceive('settle');
    $pos = jobSaleService($jobs, $payments);

    $sale = $pos->checkout(jobBusiness(), jobUser(), [['item_type' => 'job', 'job_order_id' => $job->id, 'quantity' => 1]], 'cash', null, null, null, amountTendered: 5000);
    $pos->void($sale, jobBusiness());

    $job->refresh();
    expect($job->pos_sale_id)->toBeNull()
        ->and($job->status->name)->toBe('Completed')
        ->and((float) $job->advance_amount)->toBe(3000.0);
});
