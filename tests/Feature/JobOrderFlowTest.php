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
    foreach (['service_items', 'accounts'] as $table) {
        Schema::create($table, fn (Blueprint $t) => $t->id());
    }
    // Parts used on a job's bill
    Schema::create('products', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id')->nullable();
        $t->string('name')->nullable();
        $t->string('sku')->nullable();
        $t->decimal('stock_quantity', 14, 3)->default(0);
        $t->decimal('cost_price', 14, 2)->nullable();
        $t->boolean('has_warranty')->default(false);
        $t->string('warranty_duration')->nullable();
        foreach (['is_rental', 'is_subscription', 'has_variants'] as $c) {
            $t->boolean($c)->default(false);
        }
        $t->timestamps();
    });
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
    (require base_path('Modules/Service/database/migrations/2026_12_03_100000_add_remark_to_job_orders.php'))->up();
    (require base_path('Modules/Service/database/migrations/2026_12_03_110000_create_job_order_lines_table.php'))->up();
    (require base_path('Modules/Service/database/migrations/2026_12_03_120000_add_take_stock_now_to_job_order_lines.php'))->up();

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
function jobService(?SaleStockConsumptionService $stock = null): JobOrderService
{
    $settings = Mockery::mock(PosSettingsService::class);
    $settings->shouldReceive('forBusiness')->andReturn(['default_deposit_account_id' => null, 'branch_stock_separate' => false]);

    return new JobOrderService(Mockery::mock(AccountService::class), $settings, $stock ?? Mockery::mock(SaleStockConsumptionService::class));
}

function jobSaleService(JobOrderService $jobs, SalePaymentSettlementService $payments, ?CustomerCreditService $credit = null, ?SaleStockConsumptionService $stock = null): SaleService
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
        $stock ?? Mockery::mock(SaleStockConsumptionService::class),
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

// ── Billing lines ───────────────────────────────────────────────────────────
// A laptop comes in for a board repair. The board is fine but the hard disk is
// dead: a new disk is fitted from stock, the OS is installed free and the
// board is cleaned (typed line).

function boardRepairBill(JobTemplate $board, JobTemplate $os): array
{
    return [
        ['uid' => 'l-board', 'line_type' => 'job_type', 'job_template_id' => $board->id, 'description' => 'Laptop board repair', 'quantity' => 1, 'unit_price' => 0, 'is_free' => true],
        ['uid' => 'l-hdd', 'line_type' => 'product', 'product_id' => 70, 'description' => 'HDD 1TB', 'quantity' => 1, 'unit_price' => 12000],
        ['uid' => 'l-os', 'line_type' => 'job_type', 'job_template_id' => $os->id, 'description' => 'OS installation', 'quantity' => 1, 'unit_price' => 2500, 'is_free' => true],
        ['uid' => 'l-clean', 'line_type' => 'manual', 'description' => 'Board cleaning', 'quantity' => 1, 'unit_price' => 1000, 'discount_percent' => 10, 'unit_cost' => 100],
    ];
}

function billSetup(): array
{
    DB::table('products')->insert(['id' => 70, 'business_id' => 12, 'name' => 'HDD 1TB', 'sku' => 'HDD-1T', 'stock_quantity' => 5, 'has_warranty' => true, 'warranty_duration' => '1 year']);
    $board = JobTemplate::query()->create(['business_id' => 12, 'name' => 'Laptop board repair', 'default_price' => 8000, 'default_cost' => 2000]);
    $os    = JobTemplate::query()->create(['business_id' => 12, 'name' => 'OS installation', 'default_price' => 2500, 'default_cost' => 0, 'warranty_days' => 30]);

    return [$board, $os];
}

function stockTakingOneDisk(): SaleStockConsumptionService
{
    $stock = Mockery::mock(SaleStockConsumptionService::class);
    $stock->shouldReceive('consumeFifo')->once()
        ->withArgs(fn ($product, $qty) => (int) $product->id === 70 && $qty === 1.0)
        ->andReturn([['product_stock_layer_id' => 9, 'quantity' => 1.0, 'unit_cost' => 9000.0, 'unit_sell_price' => 12000.0]]);

    return $stock;
}

test('the bill takes the part from stock once and prices the job from its lines', function () {
    [$board, $os] = billSetup();
    $jobs = jobService(stockTakingOneDisk());
    $job  = $jobs->create(jobBusiness(), jobUser(), ['customer_name' => 'Chamara', 'job_template_id' => $board->id]);

    $job = $jobs->update(jobBusiness(), $job, ['lines' => boardRepairBill($board, $os)]);
    // Saved again (an offline save replayed): the disk is not taken twice
    $job = $jobs->update(jobBusiness(), $job, ['lines' => boardRepairBill($board, $os)]);

    $lines = $job->lines->keyBy('uid');
    expect($job->lines)->toHaveCount(4)
        ->and((float) $job->selling_price)->toBe(12900.0)          // 12000 disk + 900 cleaning; board and OS free
        ->and((float) $job->cost_amount)->toBe(11100.0)            // 2000 board + 9000 disk + 0 OS + 100 cleaning
        ->and((float) $lines['l-hdd']->unit_cost)->toBe(9000.0)
        ->and($lines['l-hdd']->warranty)->toBe('1 year')          // the product's warranty
        ->and($lines['l-os']->warranty)->toBe('30 days')          // the job type's warranty
        ->and((float) $lines['l-os']->line_total)->toBe(0.0)
        ->and((float) $lines['l-clean']->line_total)->toBe(900.0);
});

test('taking a part off the bill puts it back into stock', function () {
    [$board, $os] = billSetup();
    $stock = stockTakingOneDisk();
    $stock->shouldReceive('restoreSaleItem')->once()->withArgs(fn ($layerId, $qty, $product) => $layerId === 9 && $qty === 1.0 && (int) $product->id === 70);
    $jobs = jobService($stock);
    $job  = $jobs->create(jobBusiness(), jobUser(), ['customer_name' => 'Chamara']);

    $job = $jobs->update(jobBusiness(), $job, ['lines' => boardRepairBill($board, $os)]);
    $job = $jobs->update(jobBusiness(), $job, ['lines' => array_values(array_filter(boardRepairBill($board, $os), fn ($l) => $l['uid'] !== 'l-hdd'))]);

    expect($job->lines)->toHaveCount(3)
        ->and((float) $job->selling_price)->toBe(900.0);
});

test('the hand-over sale has a line for each part and job on the bill', function () {
    [$board, $os] = billSetup();
    $jobs = jobService(stockTakingOneDisk());
    $job  = $jobs->create(jobBusiness(), jobUser(), ['customer_name' => 'Chamara', 'advance_amount' => 2000]);
    $job  = $jobs->update(jobBusiness(), $job, ['lines' => boardRepairBill($board, $os)]);
    $ready = JobStatus::query()->where('business_id', 12)->where('name', 'Completed')->firstOrFail();
    $job  = $jobs->changeStatus(jobBusiness(), $job, jobUser(), $ready->id);

    $payments = Mockery::mock(SalePaymentSettlementService::class);
    $payments->shouldReceive('settle')->once()->withArgs(fn ($sale, $b, $u, $acct, $amount) => $amount === 10900.0);
    // The SaleService's own stock mock has no expectations: the disk is not taken again.
    $pos  = jobSaleService($jobs, $payments);
    $sale = $pos->checkout(jobBusiness(), jobUser(), [['item_type' => 'job', 'job_order_id' => $job->id, 'quantity' => 1]], 'cash', null, null, null, amountTendered: 10900);

    $items = $sale->items->keyBy('product_name');
    expect($sale->items)->toHaveCount(4)
        ->and((float) $sale->total)->toBe(12900.0)
        ->and((int) $items['HDD 1TB']->product_id)->toBe(70)
        ->and($items['HDD 1TB']->warranty_type)->toBe('date')
        ->and($items['HDD 1TB']->sku)->toBe('HDD-1T')
        ->and((float) $items['OS installation (Free)']->line_total)->toBe(0.0)
        ->and($sale->items->pluck('job_order_id')->unique()->all())->toBe([$job->id]);

    // Voiding the sale: the job is back in the shop and the disk stays in the laptop
    $pos->void($sale, jobBusiness());
    expect($job->refresh()->pos_sale_id)->toBeNull();
});

function billTakingDiskAtSale(JobTemplate $board, JobTemplate $os): array
{
    return array_map(fn ($l) => $l['uid'] === 'l-hdd' ? $l + ['take_stock_now' => false] : $l, boardRepairBill($board, $os));
}

test('a part left to be taken at the sale stays in stock until the job is sold', function () {
    [$board, $os] = billSetup();
    DB::table('products')->where('id', 70)->update(['cost_price' => 8500]);
    // The job's own stock service must not be asked for the disk at all
    $jobs = jobService(Mockery::mock(SaleStockConsumptionService::class));
    $job  = $jobs->create(jobBusiness(), jobUser(), ['customer_name' => 'Chamara']);
    $job  = $jobs->update(jobBusiness(), $job, ['lines' => billTakingDiskAtSale($board, $os)]);

    $hdd = $job->lines->keyBy('uid')['l-hdd'];
    expect($hdd->take_stock_now)->toBeFalse()
        ->and($hdd->stock_allocations)->toBeNull()
        ->and((float) $hdd->unit_cost)->toBe(8500.0); // the product's cost price until the sale
});

test('the hand-over sale takes a part that was left to be taken at the sale', function () {
    [$board, $os] = billSetup();
    $stock = stockTakingOneDisk(); // shared by the job and the sale: the disk is taken exactly once
    $jobs  = jobService($stock);
    $job   = $jobs->create(jobBusiness(), jobUser(), ['customer_name' => 'Chamara']);
    $job   = $jobs->update(jobBusiness(), $job, ['lines' => billTakingDiskAtSale($board, $os)]);

    $payments = Mockery::mock(SalePaymentSettlementService::class);
    $payments->shouldReceive('settle');
    $sale = jobSaleService($jobs, $payments, null, $stock)
        ->checkout(jobBusiness(), jobUser(), [['item_type' => 'job', 'job_order_id' => $job->id, 'quantity' => 1]], 'cash', null, null, null, amountTendered: 12900);

    $hdd = $job->refresh()->lines()->where('uid', 'l-hdd')->first();
    expect($hdd->take_stock_now)->toBeTrue()
        ->and($hdd->stock_allocations)->toHaveCount(1)
        ->and((float) $sale->items->firstWhere('product_name', 'HDD 1TB')->unit_cost)->toBe(9000.0)
        ->and((int) $sale->items->firstWhere('product_name', 'HDD 1TB')->product_stock_layer_id)->toBe(9);
});

test('switching a taken part to "take at sale" puts it back into stock', function () {
    [$board, $os] = billSetup();
    $stock = stockTakingOneDisk();
    $stock->shouldReceive('restoreSaleItem')->once()->withArgs(fn ($layerId, $qty) => $layerId === 9 && $qty === 1.0);
    $jobs = jobService($stock);
    $job  = $jobs->create(jobBusiness(), jobUser(), ['customer_name' => 'Chamara']);

    $job = $jobs->update(jobBusiness(), $job, ['lines' => boardRepairBill($board, $os)]);
    $job = $jobs->update(jobBusiness(), $job, ['lines' => billTakingDiskAtSale($board, $os)]);

    expect($job->lines->keyBy('uid')['l-hdd']->stock_allocations)->toBeNull();
});

test('a handed-over job bill cannot change', function () {
    [$board, $os] = billSetup();
    $jobs = jobService(); // refused before any stock moves
    $job  = readyJob($jobs, advance: 0, price: 1000);
    $payments = Mockery::mock(SalePaymentSettlementService::class);
    $payments->shouldReceive('settle');
    jobSaleService($jobs, $payments)->checkout(jobBusiness(), jobUser(), [['item_type' => 'job', 'job_order_id' => $job->id, 'quantity' => 1]], 'cash', null, null, null);

    $jobs->update(jobBusiness(), $job->refresh(), ['lines' => boardRepairBill($board, $os)]);
})->throws(ValidationException::class, 'can no longer change');
