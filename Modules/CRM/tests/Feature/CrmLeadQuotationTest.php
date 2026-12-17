<?php

use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Business\Models\BusinessRole;
use Modules\CRM\Jobs\SendQuotationDispatchJob;
use Modules\CRM\Mail\QuotationApprovalRequestMail;
use Modules\CRM\Mail\QuotationMail;
use Modules\CRM\Models\Lead;
use Modules\CRM\Models\LeadStage;
use Modules\CRM\Services\CrmOrgService;
use Modules\CRM\Services\CrmSettingsService;
use Modules\CRM\Services\LeadAssignmentService;
use Modules\CRM\Services\LeadService;
use Modules\CRM\Services\LostReasonService;
use Modules\CRM\Services\QuotationDispatch\QuotationChannel;
use Modules\CRM\Services\QuotationDispatch\QuotationDispatcher;
use Modules\CRM\Services\Timeline\TimelineService;
use Modules\HRManagement\Models\Department;
use Modules\Pos\Http\Controllers\Api\PosCrmLeadQuotationApiController;
use Modules\Pos\Http\Controllers\Api\PosQuotationApiController;
use Modules\Pos\Http\Controllers\Api\PosQuotationSetupApiController;
use Modules\Sales\Models\Quotation;
use Modules\Sales\Models\QuotationApproval;
use Modules\Sales\Models\QuotationCustomerResponse;
use Modules\Sales\Models\QuotationDispatch;
use Modules\Sales\Models\QuotationRevisionRequest;
use Modules\Sales\Services\QuotationPrintService;
use Modules\Sales\Services\QuotationService;
use Modules\Sales\Services\QuotationTemplateService;
use Modules\Settings\Services\SettingsService;
use Symfony\Component\HttpKernel\Exception\HttpException;

/*
 * Business 7 "ABC Solar" (owner user 1):
 *   Sales (10)   head Nimal (2), staff Sunil (3) â€” assigned to the lead â€” and Priya (6)
 *   Marketing (11) Kamala (4) â€” the marketing intake
 *   Support (12) head Dinesh (8)
 *   Chen (5) is the CEO.
 * Products 1 "Solar panel" (stock 3 + 2 = 5) and 2 "Inverter" (no stock).
 * CRM, Sales (quotations) and Settings tables come from the real migrations.
 */
beforeEach(function () {
    Schema::create('users', function (Blueprint $t) {
        $t->id();
        $t->string('name');
        $t->string('email')->unique();
        $t->string('password')->nullable();
        $t->string('remember_token')->nullable();
        $t->timestamps();
    });
    Schema::create('businesses', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('user_id');
        $t->string('name');
        $t->string('logo_path')->nullable();
        $t->timestamps();
    });
    Schema::create('branches', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->string('name');
        $t->string('address')->nullable();
        $t->string('phone')->nullable();
        $t->timestamps();
    });
    Schema::create('business_roles', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->string('name');
        $t->string('slug');
        $t->string('color')->nullable();
        $t->string('description')->nullable();
        $t->json('permissions')->nullable();
        $t->boolean('is_system')->default(false);
        $t->integer('sort_order')->default(0);
        $t->timestamps();
    });
    Schema::create('business_members', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->unsignedBigInteger('user_id');
        $t->string('role');
        $t->json('permissions')->nullable();
        $t->string('status')->default('active');
        $t->timestamps();
    });
    Schema::create('hr_departments', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->string('name');
        $t->unsignedBigInteger('head_employee_id')->nullable();
        $t->unsignedBigInteger('co_head_employee_id')->nullable();
        $t->timestamps();
    });
    Schema::create('hr_job_titles', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->string('name');
        $t->timestamps();
    });
    Schema::create('hr_employees', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->unsignedBigInteger('user_id')->nullable();
        $t->unsignedBigInteger('department_id')->nullable();
        $t->unsignedBigInteger('job_title_id')->nullable();
        $t->string('full_name');
        $t->string('phone_number')->nullable();
        $t->timestamps();
    });
    Schema::create('pos_customers', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->string('name');
        $t->string('phone')->nullable();
        $t->string('normalized_phone', 32)->nullable();
        $t->string('email')->nullable();
        $t->text('address')->nullable();
        $t->text('notes')->nullable();
        $t->timestamps();
    });
    Schema::create('products', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->string('name');
        $t->string('sku')->nullable();
        $t->boolean('is_active')->default(true);
        $t->timestamps();
    });
    Schema::create('product_stock_layers', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->unsignedBigInteger('branch_id')->nullable();
        $t->unsignedBigInteger('product_id');
        $t->decimal('quantity_received', 14, 3);
        $t->decimal('quantity_remaining', 14, 3);
        $t->timestamps();
    });
    Schema::create('design_studio_designs', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->string('type')->nullable();
        $t->longText('canvas_json')->nullable();
        $t->unsignedBigInteger('quotation_id')->nullable();
        $t->string('proposal_group')->nullable();
        $t->timestamps();
    });
    // quotation_items.service_item_id points here
    Schema::create('service_items', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->string('name');
        $t->timestamps();
    });

    $modules = dirname(__DIR__, 3);
    foreach ([
        ...glob($modules . '/FileManager/database/migrations/*.php'),
        ...glob($modules . '/CRM/database/migrations/*.php'),
        $modules . '/Settings/database/migrations/2026_04_30_181900_create_settings_table.php',
        ...glob($modules . '/Sales/database/migrations/*quotation*.php'),
    ] as $file) {
        (require $file)->up();
    }

    DB::table('users')->insert(collect([1 => 'Owner', 2 => 'Nimal', 3 => 'Sunil', 4 => 'Kamala', 5 => 'Chen', 6 => 'Priya', 8 => 'Dinesh'])
        ->map(fn ($name, $id) => ['id' => $id, 'name' => $name, 'email' => strtolower($name) . '@example.com'])->values()->all());
    DB::table('businesses')->insert(['id' => 7, 'user_id' => 1, 'name' => 'ABC Solar']);
    DB::table('branches')->insert([['id' => 1, 'business_id' => 7, 'name' => 'Colombo'], ['id' => 2, 'business_id' => 7, 'name' => 'Kandy']]);
    BusinessRole::seedForBusiness(7);
    $crmKeys = json_encode(['crm_pipeline', 'crm_contacts', 'crm_tasks', 'crm_forms']);
    DB::table('business_members')->insert([
        ['business_id' => 7, 'user_id' => 2, 'role' => 'crm_department_head', 'permissions' => $crmKeys],
        ['business_id' => 7, 'user_id' => 3, 'role' => 'crm_staff',           'permissions' => $crmKeys],
        ['business_id' => 7, 'user_id' => 4, 'role' => 'crm_marketing',       'permissions' => $crmKeys],
        ['business_id' => 7, 'user_id' => 5, 'role' => 'crm_ceo',             'permissions' => $crmKeys],
        ['business_id' => 7, 'user_id' => 6, 'role' => 'crm_staff',           'permissions' => $crmKeys],
        ['business_id' => 7, 'user_id' => 8, 'role' => 'crm_department_head', 'permissions' => $crmKeys],
    ]);
    DB::table('hr_departments')->insert([
        ['id' => 10, 'business_id' => 7, 'name' => 'Sales',     'head_employee_id' => 100],
        ['id' => 11, 'business_id' => 7, 'name' => 'Marketing', 'head_employee_id' => null],
        ['id' => 12, 'business_id' => 7, 'name' => 'Support',   'head_employee_id' => 108],
    ]);
    DB::table('hr_employees')->insert([
        ['id' => 100, 'business_id' => 7, 'user_id' => 2, 'department_id' => 10, 'full_name' => 'Nimal Perera'],
        ['id' => 101, 'business_id' => 7, 'user_id' => 3, 'department_id' => 10, 'full_name' => 'Sunil Silva'],
        ['id' => 106, 'business_id' => 7, 'user_id' => 6, 'department_id' => 10, 'full_name' => 'Priya Jay'],
        ['id' => 103, 'business_id' => 7, 'user_id' => 4, 'department_id' => 11, 'full_name' => 'Kamala Fernando'],
        ['id' => 108, 'business_id' => 7, 'user_id' => 8, 'department_id' => 12, 'full_name' => 'Dinesh Kumar'],
    ]);
    DB::table('products')->insert([
        ['id' => 1, 'business_id' => 7, 'name' => 'Solar panel', 'sku' => 'SP-1'],
        ['id' => 2, 'business_id' => 7, 'name' => 'Inverter',    'sku' => 'INV-1'],
    ]);
    DB::table('product_stock_layers')->insert([
        ['business_id' => 7, 'branch_id' => 1, 'product_id' => 1, 'quantity_received' => 10, 'quantity_remaining' => 3],
        ['business_id' => 7, 'branch_id' => 2, 'product_id' => 1, 'quantity_received' => 5,  'quantity_remaining' => 2],
    ]);

    $this->business = Business::find(7);
    $org = app(CrmOrgService::class);
    $this->sales = $org->linkPipeline($this->business, Department::find(10), null);
    $org->linkPipeline($this->business, Department::find(11), null);
    $org->linkPipeline($this->business, Department::find(12), null);
    $org->saveSettings($this->business, Department::find(11), ['is_marketing_intake' => true]);

    $this->lead = app(LeadService::class)->create($this->sales, ['name' => 'Kasun', 'email' => 'kasun@example.com'], 1);
    $this->lead = app(LeadAssignmentService::class)->sync($this->lead, [3], null, 2);

    Storage::fake('local');
    Storage::fake('public');
});

// â”€â”€ Helpers â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

class CrmQuoteTestApi extends PosCrmLeadQuotationApiController
{
    protected function businessOrAbort(Request $request): Business
    {
        return Business::find(7);
    }
}

class CrmQuotePosTestApi extends PosQuotationApiController
{
    protected function businessOrAbort(Request $request): Business
    {
        return Business::find(7);
    }
}

class CrmQuoteSetupTestApi extends PosQuotationSetupApiController
{
    protected function businessOrAbort(Request $request): Business
    {
        return Business::find(7);
    }
}

/** Saves Quotation Setup through the API as the owner. */
function crmQuoteSetupSave(array $body): \Illuminate\Http\JsonResponse
{
    $request = Request::create('/api/v1/pos/quotation-setup', 'PUT', $body);
    $request->setUserResolver(fn () => User::find(1));

    return app(CrmQuoteSetupTestApi::class)->update($request);
}

/** Calls the lead quotation API as a user â€” a fresh controller each time, as each request gets. */
function crmQuote(string $method, int $userId, array $args = [], string $http = 'GET', array $body = [])
{
    $request = Request::create('/api/v1/pos/crm', $http, $body);
    $request->setUserResolver(fn () => User::find($userId));

    return app(CrmQuoteTestApi::class)->{$method}($request, ...$args);
}

function crmQuoteStatus(callable $call): int
{
    try {
        return $call()->getStatusCode();
    } catch (HttpResponseException $e) {
        return $e->getResponse()->getStatusCode();
    } catch (HttpException $e) {
        return $e->getStatusCode();
    } catch (ModelNotFoundException) {
        return 404;
    } catch (ValidationException) {
        return 422;
    }
}

function crmQuoteBody(?array $items = null, array $extra = []): array
{
    return [
        'quote_date' => '2026-11-05',
        'items'      => $items ?? [
            ['item_type' => 'product', 'product_id' => 1, 'description' => 'Solar panel', 'quantity' => 2, 'unit_price' => 100],
        ],
    ] + $extra;
}

/** A quotation on the test lead, made by Sunil through the API. */
function crmQuoteCreate(?array $items = null, array $extra = []): Quotation
{
    $res = crmQuote('store', 3, [test()->lead->id], 'POST', crmQuoteBody($items, $extra));

    return Quotation::findOrFail($res->getData(true)['data']['id']);
}

function crmQuoteLeadStatus(): ?string
{
    return Lead::with('stage')->find(test()->lead->id)->statusKey();
}

// â”€â”€ Totals â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

test('regression: a quotation without line discount / tax totals exactly as before', function () {
    $service = app(QuotationService::class);
    $items   = [
        ['item_type' => 'custom', 'description' => 'Install', 'quantity' => 2, 'unit_price' => 100],
        ['item_type' => 'custom', 'description' => 'Cable',   'quantity' => 1.5, 'unit_price' => 33.33],
    ];

    $q = $service->create($this->business, ['quote_date' => '2026-11-05', 'discount_amount' => 20, 'tax_amount' => 15], $items);

    // The original formula: subtotal = Î£ round(qty Ã— price, 2); total = subtotal âˆ’ discount + tax
    expect((float) $q->subtotal)->toBe(250.0)
        ->and((float) $q->discount_amount)->toBe(20.0)
        ->and((float) $q->tax_amount)->toBe(15.0)
        ->and((float) $q->total)->toBe(245.0)
        ->and($q->items->pluck('line_total')->map(fn ($v) => (float) $v)->all())->toBe([200.0, 50.0])
        ->and($q->items->pluck('discount_amount')->map(fn ($v) => (float) $v)->all())->toBe([0.0, 0.0])
        ->and($q->items->pluck('tax_amount')->map(fn ($v) => (float) $v)->all())->toBe([0.0, 0.0])
        ->and($q->quote_number)->toBe('QT-0001')
        ->and($q->version)->toBe(1)
        ->and($q->lead_id)->toBeNull();

    $q = $service->update($q, ['quote_date' => '2026-11-05', 'discount_amount' => 0, 'tax_amount' => 0], [$items[0]]);
    expect((float) $q->subtotal)->toBe(200.0)->and((float) $q->total)->toBe(200.0);

    // Non-lead quotations keep their old status rules: editable while sent, marked sent by hand
    $service->markSent($q);
    expect($q->fresh()->status)->toBe('sent')->and($q->fresh()->isEditable())->toBeTrue();
});

test('line discount and tax, plus a header discount, recalculate every total', function () {
    $q = app(QuotationService::class)->create($this->business, ['quote_date' => '2026-11-05', 'discount_amount' => 10], [
        ['item_type' => 'product', 'product_id' => 1, 'description' => 'Solar panel', 'quantity' => 2, 'unit_price' => 100, 'discount_amount' => 20, 'tax_rate' => 10],
        ['item_type' => 'custom', 'description' => 'Labour', 'quantity' => 1, 'unit_price' => 50, 'tax_rate' => 0],
        ['item_type' => 'custom', 'description' => 'Too much off', 'quantity' => 1, 'unit_price' => 30, 'discount_amount' => 99],
    ]);

    $lines = $q->items;
    expect((float) $lines[0]->line_total)->toBe(180.0)     // 200 âˆ’ 20
        ->and((float) $lines[0]->tax_amount)->toBe(18.0)   // 10% of 180
        ->and((float) $lines[2]->discount_amount)->toBe(30.0) // capped at the line's gross
        ->and((float) $lines[2]->line_total)->toBe(0.0)
        ->and((float) $q->subtotal)->toBe(280.0)           // 200 + 50 + 30
        ->and((float) $q->discount_amount)->toBe(60.0)     // 20 + 30 + header 10
        ->and((float) $q->tax_amount)->toBe(18.0)
        ->and((float) $q->total)->toBe(238.0)              // 280 âˆ’ 60 + 18
        ->and(app(QuotationService::class)->headerAdjustments($q))->toBe(['discount_amount' => 10.0, 'tax_amount' => 0.0]);
});

// â”€â”€ Stock â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

test('each product line shows the stock in hand and warns when the quantity is more', function () {
    $q = crmQuoteCreate([
        ['item_type' => 'product', 'product_id' => 1, 'quantity' => 4, 'unit_price' => 100],
        ['item_type' => 'product', 'product_id' => 1, 'quantity' => 2, 'unit_price' => 100],
        ['item_type' => 'product', 'product_id' => 2, 'quantity' => 1, 'unit_price' => 900],
        ['item_type' => 'custom', 'description' => 'Labour', 'quantity' => 1, 'unit_price' => 50],
    ]);

    $stock = crmQuote('show', 3, [$this->lead->id, $q->id])->getData(true)['data']['stock'];

    expect($stock['mode'])->toBe('warn')
        ->and($stock['has_shortage'])->toBeTrue()
        ->and(collect($stock['lines'])->map(fn ($l) => [$l['index'], $l['requested'], $l['available'], $l['short']])->all())->toBe([
            [0, 6, 5, true],   // panels: 4 + 2 on two lines against 3 + 2 in stock
            [1, 6, 5, true],
            [2, 1, 0, true],   // inverter: nothing in stock
        ]);
});

test('the block setting refuses a quotation that asks for more than is in stock', function () {
    app(CrmSettingsService::class)->save($this->business, ['quotation_stock_check' => 'block']);

    $over = crmQuoteBody([['item_type' => 'product', 'product_id' => 1, 'quantity' => 6, 'unit_price' => 100]]);
    try {
        crmQuote('store', 3, [$this->lead->id], 'POST', $over);
        $this->fail('Expected a validation error.');
    } catch (ValidationException $e) {
        expect($e->errors())->toBe(['items.0.quantity' => ['Only 5 in stock (6 quoted).']]);
    }

    expect(Quotation::count())->toBe(0)
        ->and(crmQuoteStatus(fn () => crmQuote('store', 3, [$this->lead->id], 'POST', crmQuoteBody())))->toBe(201);
});

test('the stock check can be switched off', function () {
    app(CrmSettingsService::class)->save($this->business, ['quotation_stock_check' => 'off']);

    $res = crmQuote('stockCheck', 3, [$this->lead->id], 'POST', ['items' => [['item_type' => 'product', 'product_id' => 1, 'quantity' => 99]]]);

    // (prices: the standard prices for automatic pricing — none set in this catalog)
    expect($res->getData(true)['data'])->toBe(['mode' => 'off', 'has_shortage' => false, 'lines' => [], 'prices' => []]);
});

test('in branch mode the stock is that of the quotation\'s branch', function () {
    $check = fn (?int $branch) => crmQuote('stockCheck', 3, [$this->lead->id], 'POST', [
        'branch_id' => $branch, 'items' => [['item_type' => 'product', 'product_id' => 1, 'quantity' => 1]],
    ])->getData(true)['data']['lines'][0]['available'];

    expect($check(2))->toEqual(5);   // branch mode off: the whole business

    app(SettingsService::class)->set($this->business, 'business.multi_warehouse_branch', true);

    expect($check(2))->toEqual(2)
        ->and($check(1))->toEqual(3)
        ->and($check(null))->toEqual(5);
});

// â”€â”€ Creating from the lead â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

test('creating a quotation from the lead links it and moves the lead to Quotation Preparing', function () {
    $res = crmQuote('store', 3, [$this->lead->id], 'POST', crmQuoteBody());
    $q   = Quotation::sole();

    expect($res->getStatusCode())->toBe(201)
        ->and($q->lead_id)->toBe($this->lead->id)
        ->and($q->status)->toBe('draft')
        ->and($q->reference)->toBe('Kasun (Lead #' . $this->lead->id . ')')
        ->and($q->items->sole()->product_id)->toBe(1)
        ->and(crmQuoteLeadStatus())->toBe(LeadStage::STATUS_QUOTATION_PREPARING);

    $list = crmQuote('index', 2, [$this->lead->id])->getData(true);
    expect(array_column($list['data'], 'quote_number'))->toBe(['QT-0001'])
        ->and($list['meta']['can_approve'])->toBeTrue()
        ->and($list['meta']['can_create'])->toBeTrue();

    // The Sales quotation links back to its lead, and is edited from the lead only
    $pos = app(CrmQuotePosTestApi::class);
    $req = Request::create('/', 'GET');
    $req->setUserResolver(fn () => User::find(1));
    $detail = $pos->show($req, $q)->getData(true)['data'];
    expect($detail['lead'])->toBe(['id' => $this->lead->id, 'name' => 'Kasun', 'project_id' => $this->sales->id])
        ->and($detail['is_editable'])->toBeFalse()
        ->and($pos->update(Request::create('/', 'PATCH', crmQuoteBody())->setUserResolver(fn () => User::find(1)), $q)->getStatusCode())->toBe(422);
});

test('the customer address is filled from the lead\'s customer, can be changed, and carries to a new version', function () {
    $customerId = DB::table('pos_customers')->insertGetId(['business_id' => 7, 'name' => 'Kasun', 'address' => "12 Galle Rd\nColombo 03"]);
    $this->lead->update(['customer_id' => $customerId]);

    // The editor is offered the address on file
    expect(crmQuote('index', 3, [$this->lead->id])->getData(true)['meta']['lead']['customer_address'])->toBe("12 Galle Rd\nColombo 03");

    // Not sent → the customer's address; sent → what was typed
    expect(crmQuoteCreate()->customer_address)->toBe("12 Galle Rd\nColombo 03")
        ->and(crmQuoteCreate(null, ['customer_address' => 'Site: 4 Lake Rd, Kandy'])->customer_address)->toBe('Site: 4 Lake Rd, Kandy');

    $q = Quotation::where('customer_address', 'Site: 4 Lake Rd, Kandy')->sole();
    $detail = crmQuote('update', 3, [$this->lead->id, $q->id], 'PUT', crmQuoteBody(null, ['customer_address' => '5 Hill St, Kandy']))->getData(true)['data'];
    expect($detail['customer_address'])->toBe('5 Hill St, Kandy');

    // A new version keeps it
    $q->refresh()->update(['status' => Quotation::STATUS_REJECTED]);
    expect(app(QuotationService::class)->revise($q)->customer_address)->toBe('5 Hill St, Kandy');
});

test('the printed quotation is addressed to the lead until it has a customer', function () {
    $this->lead->update(['company' => 'Kasun Stores', 'phone' => '0771234567']);
    $q = crmQuoteCreate(null, ['customer_address' => "12 B\nMatara"]);

    expect(crmQuote('show', 3, [$this->lead->id, $q->id])->getData(true)['data']['bill_to'])->toBe([
        'name' => 'Kasun Stores', 'contact' => 'Kasun', 'address' => "12 B\nMatara", 'phone' => '0771234567', 'email' => 'kasun@example.com',
    ]);

    // Once it is the customer's, the customer's details win
    $customerId = DB::table('pos_customers')->insertGetId(['business_id' => 7, 'name' => 'Kasun Stores (Pvt) Ltd', 'phone' => '0112000000']);
    $q->update(['customer_id' => $customerId]);
    expect($q->fresh()->billTo())->toMatchArray(['name' => 'Kasun Stores (Pvt) Ltd', 'address' => "12 B\nMatara", 'phone' => '0112000000']);

    // No customer, no lead → walk-in
    expect((new Quotation)->billTo()['name'])->toBe('Walk-in Customer');
});

test('each line takes an optional note that is returned, editable, and carries to a new version', function () {
    $q = crmQuoteCreate([
        ['item_type' => 'product', 'product_id' => 1, 'description' => 'Solar panel', 'notes' => '  Black frame, deliver to site  ', 'quantity' => 1, 'unit_price' => 100],
        ['item_type' => 'custom', 'description' => 'Labour', 'quantity' => 1, 'unit_price' => 50],
    ]);

    $items = crmQuote('show', 3, [$this->lead->id, $q->id])->getData(true)['data']['items'];
    expect(array_column($items, 'notes'))->toBe(['Black frame, deliver to site', null]);

    $detail = crmQuote('update', 3, [$this->lead->id, $q->id], 'PUT', crmQuoteBody([
        ['item_type' => 'product', 'product_id' => 1, 'description' => 'Solar panel', 'notes' => 'Silver frame', 'quantity' => 1, 'unit_price' => 100],
    ]))->getData(true)['data'];
    expect($detail['items'][0]['notes'])->toBe('Silver frame');

    $q->refresh()->update(['status' => Quotation::STATUS_REJECTED]);
    expect(app(QuotationService::class)->revise($q)->items->sole()->notes)->toBe('Silver frame');

    expect(crmQuoteStatus(fn () => crmQuote('store', 3, [$this->lead->id], 'POST', crmQuoteBody([
        ['item_type' => 'custom', 'description' => 'X', 'notes' => str_repeat('a', 1001), 'quantity' => 1, 'unit_price' => 1],
    ]))))->toBe(422);
});

test('who may create a quotation on the lead', function (int $userId, int $status) {
    expect(crmQuoteStatus(fn () => crmQuote('store', $userId, [$this->lead->id], 'POST', crmQuoteBody())))->toBe($status);
})->with([
    'owner'                 => [1, 201],
    'the head'              => [2, 201],
    'the assigned staff'    => [3, 201],
    'staff not on the lead' => [6, 403],
    'the CEO (view only)'   => [5, 403],
    'another department'    => [8, 404],
]);

// â”€â”€ Approval â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

test('who may submit and who may approve', function () {
    $q = crmQuoteCreate();

    expect(crmQuoteStatus(fn () => crmQuote('submit', 6, [$this->lead->id, $q->id], 'POST')))->toBe(403)
        ->and(crmQuoteStatus(fn () => crmQuote('submit', 3, [$this->lead->id, $q->id], 'POST', ['comment' => 'Please check'])))->toBe(200)
        ->and($q->fresh()->status)->toBe('pending_approval')
        ->and($q->fresh()->submitted_by)->toBe(3)
        ->and(crmQuoteLeadStatus())->toBe(LeadStage::STATUS_PENDING_APPROVAL);

    foreach ([3 => 403, 6 => 403, 5 => 403, 8 => 404] as $userId => $status) {
        expect(crmQuoteStatus(fn () => crmQuote('approve', $userId, [$this->lead->id, $q->id], 'POST')))->toBe($status);
    }

    expect(crmQuoteStatus(fn () => crmQuote('approve', 2, [$this->lead->id, $q->id], 'POST', ['comment' => 'OK'])))->toBe(200);

    $q = $q->fresh();
    expect($q->status)->toBe('approved')
        ->and($q->approved_by)->toBe(2)
        ->and($q->approved_at)->not->toBeNull()
        ->and($q->approval_comment)->toBe('OK')
        ->and(QuotationApproval::where('quotation_id', $q->id)->orderBy('id')->pluck('action')->all())->toBe(['submitted', 'approved'])
        // The PDF of the approved version is rendered and stored
        ->and($q->pdf_path)->toBe('quotations/7/QT-0001.pdf')
        ->and(substr(Storage::disk('local')->get($q->pdf_path), 0, 4))->toBe('%PDF');
});

test('submitting offers the division and department heads and emails the ticked ones', function () {
    Mail::fake();
    // Lead in the "Rooftop" division of Sales, headed by Priya (6); Nimal (2) heads Sales
    DB::table('crm_divisions')->insert(['id' => 40, 'business_id' => 7, 'department_id' => 10, 'name' => 'Rooftop', 'head_user_id' => 6]);
    $this->lead->update(['division_id' => 40]);
    $q = crmQuoteCreate();

    $approvers = crmQuote('show', 3, [$this->lead->id, $q->id])->getData(true)['data']['approvers'];
    expect($approvers)->toBe([
        ['id' => 6, 'name' => 'Priya', 'email' => 'priya@example.com', 'role' => 'Division head'],
        ['id' => 2, 'name' => 'Nimal', 'email' => 'nimal@example.com', 'role' => 'Department head'],
    ]);

    // None ticked, or only someone who is not a head: refused
    expect(crmQuoteStatus(fn () => crmQuote('submit', 3, [$this->lead->id, $q->id], 'POST', ['approver_ids' => [5]])))->toBe(422)
        ->and($q->fresh()->status)->toBe('draft');

    $res = crmQuote('submit', 3, [$this->lead->id, $q->id], 'POST', ['approver_ids' => [2], 'comment' => 'Best price']);
    expect($res->getData(true)['emailed'])->toBe(['sent' => ['nimal@example.com'], 'failed' => []])
        ->and($res->getData(true)['data']['approvers'])->toBe([]);   // nothing to pick once submitted

    Mail::assertSent(QuotationApprovalRequestMail::class, 1);
    Mail::assertSent(QuotationApprovalRequestMail::class, fn ($m) => $m->hasTo('nimal@example.com')
        && $m->submission->comment === 'Best price'
        && str_contains($m->reviewUrl, '/crm/quotation-approval/' . $q->id . '/2/'));

    // The email carries the details to decide from the inbox
    Mail::assertSent(QuotationApprovalRequestMail::class, function ($m) use ($q) {
        $html = $m->render();
        expect($html)->toContain('Dear Nimal')
            ->toContain('As <strong>Department head</strong>')
            ->toContain('Prepared by')
            ->toContain('Department &amp; approvers')
            ->toContain('Rooftop')            // the division
            ->toContain('Priya')              // its head, listed though not emailed
            ->toContain('NOT SENT')
            ->toContain('Lead details')
            ->toContain('Lead ID')
            ->toContain('Best price')
            ->toContain($q->quote_number)
            ->toContain($this->lead->name)
            ->toContain('Items')
            ->toContain('Review &amp; approve or reject')
            ->not->toContain('Also sent to');

        return true;
    });
});

test('extra heads from Org Structure are offered as approvers, unless their CRM permissions forbid approving', function () {
    // Kamala (4) is added as a second head of Sales
    app(\Modules\CRM\Services\CrmOrgService::class)->saveMember(\Modules\Business\Models\Business::find(7), \Modules\HRManagement\Models\Department::find(10), 4, 'head');
    $q = crmQuoteCreate();
    $approverIds = fn () => array_column(app(\Modules\CRM\Services\QuotationApprovalService::class)->approvers($this->lead->fresh()), 'id');

    expect($approverIds())->toBe([2, 4]);

    // "Approve quotations" switched off for Nimal: off the list, and his emailed link stops working
    app(\Modules\CRM\Services\CrmPermissionService::class)->saveForUser(\Modules\Business\Models\Business::find(7), 2, ['quotations_approve' => false], []);
    expect($approverIds())->toBe([4]);

    // Removed from the department again: Kamala is no longer an approver
    \Modules\CRM\Models\DepartmentMember::query()->delete();
    expect($approverIds())->toBe([]);
});

test('a head approves from the email link without signing in; the first decision wins', function () {
    Mail::fake();
    DB::table('crm_divisions')->insert(['id' => 40, 'business_id' => 7, 'department_id' => 10, 'name' => 'Rooftop', 'head_user_id' => 6]);
    $this->lead->update(['division_id' => 40]);
    $q = crmQuoteCreate();
    crmQuote('submit', 3, [$this->lead->id, $q->id], 'POST');   // both heads emailed

    $urls = [];
    Mail::assertSent(QuotationApprovalRequestMail::class, function ($m) use (&$urls) {
        $urls[$m->to[0]['address']] = $m->reviewUrl;

        return true;
    });
    expect(array_keys($urls))->toEqualCanonicalizing(['priya@example.com', 'nimal@example.com']);

    // The page opens from the link; a tampered link does not
    $this->get($urls['priya@example.com'])->assertOk()->assertSee('QT-0001')->assertSee('Approve quotation')
        ->assertSee('Prepared by')->assertSee('Rooftop')->assertSee('Lead details')->assertSee('Deciding as');
    $this->get(str_replace('/6/', '/2/', $urls['priya@example.com']))->assertForbidden();

    // Rejecting needs a reason
    $this->post($urls['priya@example.com'], ['decision' => 'reject'])->assertSessionHasErrors('comment');

    $this->post($urls['priya@example.com'], ['decision' => 'approve', 'comment' => 'Fine'])->assertRedirect();
    $q = $q->fresh();
    expect($q->status)->toBe('approved')
        ->and($q->approved_by)->toBe(6)
        ->and($q->approval_comment)->toBe('Fine');

    // Nimal's link now only says what happened
    $this->get($urls['nimal@example.com'])->assertOk()->assertSee('Already approved by Priya');
    $this->post($urls['nimal@example.com'], ['decision' => 'reject', 'comment' => 'No'])->assertSessionHasErrors('decision');
    expect($q->fresh()->status)->toBe('approved');
});

test('an old approval link stops working once the quotation is submitted again', function () {
    Mail::fake();
    $q = crmQuoteCreate();
    crmQuote('submit', 3, [$this->lead->id, $q->id], 'POST');
    $first = null;
    Mail::assertSent(QuotationApprovalRequestMail::class, function ($m) use (&$first) { $first = $m->reviewUrl; return true; });

    crmQuote('returnForChanges', 2, [$this->lead->id, $q->id], 'POST', ['comment' => 'Fix the price']);
    Mail::fake();
    crmQuote('submit', 3, [$this->lead->id, $q->id], 'POST');

    // The new email shows why it came back
    Mail::assertSent(QuotationApprovalRequestMail::class, fn ($m) => str_contains($m->render(), 'Approval history')
        && str_contains($m->render(), 'Fix the price'));

    $this->get($first)->assertOk()->assertSee('submitted again');
    $this->post($first, ['decision' => 'approve'])->assertSessionHasErrors('decision');
    expect($q->fresh()->status)->toBe('pending_approval');
});

test('an admin may approve too', function () {
    $q = crmQuoteCreate();
    crmQuote('submit', 3, [$this->lead->id, $q->id], 'POST');

    expect(crmQuoteStatus(fn () => crmQuote('approve', 1, [$this->lead->id, $q->id], 'POST')))->toBe(200);
});

test('returned with comments â†’ the staff edit and resubmit', function () {
    $q = crmQuoteCreate();
    crmQuote('submit', 3, [$this->lead->id, $q->id], 'POST');

    expect(crmQuoteStatus(fn () => crmQuote('returnForChanges', 2, [$this->lead->id, $q->id], 'POST')))->toBe(422);   // a comment is required
    crmQuote('returnForChanges', 2, [$this->lead->id, $q->id], 'POST', ['comment' => 'Discount too high']);

    expect($q->fresh()->status)->toBe('returned')
        ->and($q->fresh()->approval_comment)->toBe('Discount too high')
        ->and(crmQuoteLeadStatus())->toBe(LeadStage::STATUS_QUOTATION_PREPARING);

    $edited = crmQuoteBody([['item_type' => 'product', 'product_id' => 1, 'quantity' => 2, 'unit_price' => 100, 'discount_amount' => 5]]);
    expect(crmQuoteStatus(fn () => crmQuote('update', 3, [$this->lead->id, $q->id], 'PUT', $edited)))->toBe(200)
        ->and((float) $q->fresh()->total)->toBe(195.0)
        ->and(crmQuoteStatus(fn () => crmQuote('submit', 3, [$this->lead->id, $q->id], 'POST')))->toBe(200)
        ->and(crmQuoteLeadStatus())->toBe(LeadStage::STATUS_PENDING_APPROVAL);

    // Waiting for approval: no more edits
    expect(crmQuoteStatus(fn () => crmQuote('update', 3, [$this->lead->id, $q->id], 'PUT', $edited)))->toBe(422);
});

test('rejected â†’ locked; a new version carries the lines over', function () {
    $q = crmQuoteCreate();
    crmQuote('submit', 3, [$this->lead->id, $q->id], 'POST');
    crmQuote('reject', 2, [$this->lead->id, $q->id], 'POST', ['comment' => 'Wrong product']);

    expect($q->fresh()->status)->toBe('rejected')
        ->and(crmQuoteStatus(fn () => crmQuote('update', 3, [$this->lead->id, $q->id], 'PUT', crmQuoteBody())))->toBe(422)
        ->and(crmQuoteStatus(fn () => crmQuote('submit', 3, [$this->lead->id, $q->id], 'POST')))->toBe(422);

    $v2 = Quotation::findOrFail(crmQuote('revise', 2, [$this->lead->id, $q->id], 'POST')->getData(true)['data']['id']);

    expect($v2->quote_number)->toBe('QT-0001-v2')
        ->and($v2->version)->toBe(2)
        ->and($v2->parent_quotation_id)->toBe($q->id)
        ->and($v2->status)->toBe('draft')
        ->and($v2->lead_id)->toBe($this->lead->id)
        ->and($v2->items->sole()->product_id)->toBe(1)
        ->and((float) $v2->total)->toBe((float) $q->total)
        // Numbering carries on from the first version, not the revision
        ->and(crmQuoteCreate()->quote_number)->toBe('QT-0002');
});

test('only quotations waiting for approval can be decided', function () {
    $q = crmQuoteCreate();

    expect(crmQuoteStatus(fn () => crmQuote('approve', 2, [$this->lead->id, $q->id], 'POST')))->toBe(422)
        ->and(crmQuoteStatus(fn () => crmQuote('reject', 2, [$this->lead->id, $q->id], 'POST', ['comment' => 'x'])))->toBe(422);
});

test('the approvals inbox lists what each head has to decide', function () {
    $q = crmQuoteCreate();
    crmQuoteCreate();                                   // a draft â€” not in the inbox
    crmQuote('submit', 3, [$this->lead->id, $q->id], 'POST');

    $inbox = function (int $userId) {
        $request = Request::create('/', 'GET');
        $request->setUserResolver(fn () => User::find($userId));

        return array_column(app(CrmQuoteTestApi::class)->inbox($request)->getData(true)['data'], 'id');
    };

    expect($inbox(2))->toBe([$q->id])
        ->and($inbox(1))->toBe([$q->id])
        ->and($inbox(3))->toBe([])
        ->and($inbox(8))->toBe([]);
});

// â”€â”€ Sending â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

test('an unapproved lead quotation cannot be sent', function () {
    $q = crmQuoteCreate();
    $send = ['to' => 'kasun@example.com', 'subject' => 'Quote', 'message' => 'Hi'];

    expect(crmQuoteStatus(fn () => crmQuote('send', 3, [$this->lead->id, $q->id], 'POST', $send)))->toBe(422);

    crmQuote('submit', 3, [$this->lead->id, $q->id], 'POST');
    expect(crmQuoteStatus(fn () => crmQuote('send', 3, [$this->lead->id, $q->id], 'POST', $send)))->toBe(422)
        ->and(fn () => app(QuotationService::class)->markSent($q->fresh()))->toThrow(ValidationException::class)
        ->and(QuotationDispatch::count())->toBe(0)
        ->and($q->fresh()->status)->toBe('pending_approval');
});

test('sending queues the email with the PDF attached; on success the quotation and lead are marked sent', function () {
    Queue::fake();
    $q = crmQuoteCreate();
    crmQuote('submit', 3, [$this->lead->id, $q->id], 'POST');
    crmQuote('approve', 2, [$this->lead->id, $q->id], 'POST');

    $detail = crmQuote('show', 3, [$this->lead->id, $q->id])->getData(true)['data'];
    expect($detail['can']['send'])->toBeTrue()
        ->and($detail['send_defaults']['to'])->toBe('kasun@example.com')
        ->and($detail['send_defaults']['subject'])->toBe('Quotation QT-0001 from ABC Solar')
        ->and(collect($detail['send_defaults']['cc_options'])->firstWhere('kind', 'customer')['email'])->toBe('kasun@example.com')
        ->and(collect($detail['send_defaults']['cc_options'])->where('kind', 'member'))->not->toBeEmpty();

    $res = crmQuote('send', 3, [$this->lead->id, $q->id], 'POST', [
        'to' => 'kasun@example.com', 'cc' => ['nimal@example.com'], 'subject' => 'Your quotation', 'message' => "Dear Kasun,\nAttached.",
    ]);

    $dispatch = QuotationDispatch::sole();
    expect($res->getStatusCode())->toBe(200)
        ->and($dispatch->status)->toBe('queued')
        ->and($dispatch->channel)->toBe('email')
        ->and($dispatch->cc)->toBe(['nimal@example.com'])
        ->and($dispatch->file_path)->toBe('quotations/7/QT-0001.pdf')
        ->and($dispatch->sent_by)->toBe(3)
        ->and($q->fresh()->status)->toBe('approved');   // not sent until the job ran
    Queue::assertPushed(SendQuotationDispatchJob::class, fn ($job) => $job->dispatchId === $dispatch->id);

    Mail::fake();
    (new SendQuotationDispatchJob($dispatch->id))->handle(app(QuotationDispatcher::class));

    Mail::assertSent(QuotationMail::class, function (QuotationMail $mail) {
        $attachments = $mail->attachments();
        $pdf         = $attachments[0] ?? null;

        return $mail->hasTo('kasun@example.com')
            && $mail->hasCc('nimal@example.com')
            && $mail->hasSubject('Your quotation')
            && count($attachments) === 1
            && $pdf->as === 'QT-0001.pdf'
            && $pdf->mime === 'application/pdf'
            && $mail->pdfPath === 'quotations/7/QT-0001.pdf'
            && Storage::disk('local')->exists($mail->pdfPath);
    });

    $q = $q->fresh();
    expect($dispatch->fresh()->status)->toBe('sent')
        ->and($dispatch->fresh()->sent_at)->not->toBeNull()
        ->and($q->status)->toBe('sent')
        ->and($q->sent_at)->not->toBeNull()
        ->and($q->sent_via)->toBe('email')
        ->and(crmQuoteLeadStatus())->toBe(LeadStage::STATUS_QUOTATION_SENT);
});

test('a failed send is recorded and leaves the quotation approved', function () {
    app(QuotationDispatcher::class)->extend(new class implements QuotationChannel {
        public function key(): string { return 'email'; }
        public function label(): string { return 'Email'; }
        public function recipientRules(): array { return ['required', 'email']; }
        public function send(QuotationDispatch $dispatch, Quotation $quotation): void
        {
            throw new RuntimeException('SMTP said no');
        }
    });
    $q = crmQuoteCreate();
    crmQuote('submit', 3, [$this->lead->id, $q->id], 'POST');
    crmQuote('approve', 2, [$this->lead->id, $q->id], 'POST');

    // The sync queue runs the job straight away
    $res = crmQuote('send', 3, [$this->lead->id, $q->id], 'POST', ['to' => 'kasun@example.com', 'subject' => 'Q', 'message' => 'Hi']);

    expect($res->getStatusCode())->toBe(422)
        ->and(QuotationDispatch::sole()->status)->toBe('failed')
        ->and(QuotationDispatch::sole()->error)->toBe('SMTP said no')
        ->and($q->fresh()->status)->toBe('approved')
        ->and(crmQuoteLeadStatus())->toBe(LeadStage::STATUS_PENDING_APPROVAL);
});

test('the lead timeline shows the quotation, its approval steps and the send', function () {
    $q = crmQuoteCreate();
    crmQuote('submit', 3, [$this->lead->id, $q->id], 'POST', ['comment' => 'Ready']);
    crmQuote('returnForChanges', 2, [$this->lead->id, $q->id], 'POST', ['comment' => 'Fix the price']);

    $entries = collect(app(TimelineService::class)->forLead($this->lead, ['quotation']));

    expect($entries->pluck('title')->sort()->values()->all())->toBe([
        'QT-0001: returned for changes',
        'QT-0001: submitted for approval',
        'Quotation QT-0001 created',
    ])
        ->and($entries->firstWhere('title', 'QT-0001: returned for changes')['body'])->toBe('Fix the price')
        ->and($entries->firstWhere('title', 'QT-0001: returned for changes')['user']['name'])->toBe('Nimal')
        ->and(collect(app(TimelineService::class)->types())->pluck('key'))->toContain('quotation');
});

test('the PDF can be downloaded by anyone who sees the lead', function () {
    $q = crmQuoteCreate();

    $res = crmQuote('pdf', 6, [$this->lead->id, $q->id]);

    expect($res->getStatusCode())->toBe(200)
        ->and($res->headers->get('content-type'))->toBe('application/pdf')
        ->and(Storage::disk(QuotationPrintService::disk())->exists($q->fresh()->pdf_path))->toBeTrue()
        ->and(crmQuoteStatus(fn () => crmQuote('pdf', 8, [$this->lead->id, $q->id])))->toBe(404);
});

// ── Quotation Setup → Custom HTML ──────────────────────────────────────────

test('quotations keep the built-in PDF layout until Quotation Setup picks custom HTML', function () {
    $templates = app(QuotationTemplateService::class);

    expect($templates->usesCustomHtml($this->business))->toBeFalse()
        ->and($templates->get($this->business)['template'])->toBe('classic');

    // Custom with no HTML yet still falls back to the built-in layout
    crmQuoteSetupSave(['template' => 'custom', 'custom_html' => '']);
    expect($templates->usesCustomHtml($this->business))->toBeFalse()
        ->and(crmQuoteStatus(fn () => crmQuoteSetupSave(['template' => 'fancy'])))->toBe(422)
        ->and(crmQuoteStatus(fn () => crmQuoteSetupSave(['custom_html' => str_repeat('x', QuotationTemplateService::MAX_HTML + 1)])))->toBe(422);
});

test('the CRM quotation PDF is rendered from the Quotation Setup custom HTML', function () {
    $q = crmQuoteCreate([
        ['item_type' => 'product', 'product_id' => 1, 'description' => "Solar panel\nWarranty: 2 years", 'quantity' => 2, 'unit_price' => 100, 'discount_amount' => 20, 'tax_rate' => 18],
    ], ['reference' => 'RFQ-9']);

    $res = crmQuoteSetupSave([
        'template'    => 'custom',
        'color'       => '#123456',
        'paper'       => 'a5',
        'custom_html' => '<html><head><style>h1{color:{{accent}}}</style></head><body onload="x()">'
            . '<h1>{{doc_title_upper}} {{number}}</h1><p>{{business_name}} / Ref {{reference}}</p>'
            . '{{#items}}<div class="row">{{no_padded}}|{{name}}|{{details}}|{{qty}}|{{unit_price}}|{{net}}|{{tax_rate}}%|{{tax}}|{{total}}</div>{{/items}}'
            . '{{^notes}}<i>no notes</i>{{/notes}}<p>Total {{total}}</p><script>alert(1)</script></body></html>',
    ]);
    expect($res->getStatusCode())->toBe(200)
        ->and($res->getData(true)['data']['template'])->toBe('custom');

    $html = app(QuotationTemplateService::class)->render($this->business, $q->fresh());

    expect($html)->toContain('<h1>QUOTATION QT-0001</h1>')
        ->toContain('ABC Solar / Ref RFQ-9')
        ->toContain('<div class="row">01|Solar panel|Warranty: 2 years|2|100.00|180.00|18%|32.40|212.40</div>')
        ->toContain('<i>no notes</i>')
        ->toContain('h1{color:#123456}')
        ->toContain('@page{size:148mm 210mm;margin:0}')
        ->not->toContain('<script')
        ->not->toContain('onload');

    $pdf = crmQuote('pdf', 3, [$this->lead->id, $q->id]);
    expect($pdf->getStatusCode())->toBe(200)
        ->and(Storage::disk(QuotationPrintService::disk())->exists($q->fresh()->pdf_path))->toBeTrue();
});

test('custom HTML images from the business File Manager are embedded for the PDF', function () {
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
    Storage::disk('public')->put('file-manager/7/brands.png', $png);
    Storage::disk('public')->put('file-manager/8/other.png', $png);
    $q = crmQuoteCreate();

    crmQuoteSetupSave([
        'template'    => 'custom',
        'custom_html' => '<img src="https://pos.example.com/storage/file-manager/7/brands.png">'
            . '<img src="https://pos.example.com/storage/file-manager/8/other.png">'
            . '<img src="https://cdn.example.com/x.png">',
    ]);
    $html = app(QuotationTemplateService::class)->render($this->business, $q->fresh());

    expect($html)->toContain('<img src="data:image/png;base64,')
        // another business's file and outside links are left alone
        ->toContain('/storage/file-manager/8/other.png')
        ->toContain('https://cdn.example.com/x.png');
});

// ── Quotation Setup → Custom Data blocks ───────────────────────────────────

test('custom data blocks are saved cleaned and returned with the setup', function () {
    $res = crmQuoteSetupSave(['custom_blocks' => [
        ['id' => 'bank', 'title' => 'Bank <b>Details</b>', 'html' => '<p onclick="x()">Acc <strong>123</strong></p><script>alert(1)</script><a href="javascript:x()">bad</a><a href="https://pay.example.com">pay</a><img src=x>', 'pos' => 'after-totals', 'style' => 'box', 'border' => false, 'width' => 55],
        ['id' => 'empty', 'title' => '', 'html' => '<p> </p>'],
    ]]);

    $blocks = $res->getData(true)['data']['custom_blocks'];
    expect($res->getStatusCode())->toBe(200)
        ->and($blocks)->toHaveCount(1)
        ->and($blocks[0]['title'])->toBe('Bank Details')
        ->and($blocks[0]['html'])->toBe('<p>Acc <strong>123</strong></p><a>bad</a><a href="https://pay.example.com">pay</a>')
        ->and($blocks[0]['border'])->toBeFalse()
        ->and($blocks[0]['width'])->toBe(55)
        ->and(crmQuoteStatus(fn () => crmQuoteSetupSave(['custom_blocks' => [['pos' => 'sideways']]])))->toBe(422)
        ->and(crmQuoteStatus(fn () => crmQuoteSetupSave(['custom_blocks' => [['html' => str_repeat('x', QuotationTemplateService::MAX_BLOCK_HTML + 1)]]])))->toBe(422);
});

test('custom data blocks print in the built-in quotation layout and its PDF', function () {
    $q = crmQuoteCreate();
    crmQuoteSetupSave(['custom_blocks' => [
        ['title' => 'Bank Details', 'html' => '<p>Acc 123</p>', 'pos' => 'after-totals'],
        ['title' => 'Hidden', 'html' => '<p>secret</p>', 'pos' => 'bottom', 'show' => false],
    ]]);

    $html = view('sales::quotations.print', app(QuotationPrintService::class)->viewData($this->business, $q->fresh()))->render();

    expect($html)->toContain('.icd-blk{')
        ->toContain('Bank Details')
        ->not->toContain('secret')
        // below the totals, before the footer
        ->and(strpos($html, 'Bank Details'))->toBeGreaterThan(strpos($html, 'Quote Total'))
        ->and(strpos($html, 'Bank Details'))->toBeLessThan(strpos($html, 'class="qt-footer"'));

    $pdf = crmQuote('pdf', 3, [$this->lead->id, $q->id]);
    expect($pdf->getStatusCode())->toBe(200);
});

test('signature blocks print the uploaded signature, labels and the quotation date', function () {
    $png = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
    $q   = crmQuoteCreate();
    $q->forceFill(['quote_date' => '2026-03-05'])->save();
    crmQuoteSetupSave(['custom_blocks' => [
        ['kind' => 'sign', 'sig_img' => $png, 'sig_name' => 'A. Perera <b>x</b>', 'pos' => 'bottom'],
    ]]);

    $html = view('sales::quotations.print', app(QuotationPrintService::class)->viewData($this->business, $q->fresh()))->render();

    expect($html)->toContain('<table class="icd-sg">')
        ->toContain('src="' . $png . '"')
        ->toContain('Authorised Signature')
        ->toContain('A. Perera x')
        // side by side: the quotation's date above the "Date" label
        ->toContain('05 Mar 2026')
        ->and(crmQuote('pdf', 3, [$this->lead->id, $q->id])->getStatusCode())->toBe(200);

    // Custom HTML layouts get it too; a blank date prints a line to fill in, not the date
    crmQuoteSetupSave([
        'template'      => 'custom',
        'custom_html'   => '<html><head></head><body><p>END</p></body></html>',
        'custom_blocks' => [['kind' => 'sign', 'sig_date' => 'blank', 'sig_layout' => 'two', 'pos' => 'bottom']],
    ]);
    $custom = app(QuotationTemplateService::class)->render($this->business, $q->fresh());

    expect($custom)->toContain('Received By')
        ->toContain('class="icd-sg-dl"')
        ->not->toContain('05 Mar 2026');
});

test('signature blocks keep only PNG / JPEG images and refuse blocks too large to store', function () {
    $res = crmQuoteSetupSave(['custom_blocks' => [
        ['kind' => 'sign', 'sig_img' => 'data:image/svg+xml;base64,PHN2Zz4=', 'sig_label' => '', 'sig_h' => 30],
    ]]);
    $b = $res->getData(true)['data']['custom_blocks'][0];

    expect($b['kind'])->toBe('sign')
        ->and($b['sig_img'])->toBe('')
        // emptied on purpose stays empty; missing gets the default
        ->and($b['sig_label'])->toBe('')
        ->and($b['sig_label2'])->toBe('Received By')
        ->and($b['sig_date'])->toBe('auto')
        ->and($b['sig_h'])->toBe(30);

    $big   = 'data:image/png;base64,' . str_repeat('A', QuotationTemplateService::MAX_SIGN_IMG - 30);
    $three = array_fill(0, 3, ['kind' => 'sign', 'sig_img' => $big, 'sig_img2' => $big]);
    expect(crmQuoteSetupSave(['custom_blocks' => $three])->getStatusCode())->toBe(422)
        ->and(crmQuoteStatus(fn () => crmQuoteSetupSave(['custom_blocks' => [['kind' => 'sign', 'sig_img' => $big . str_repeat('A', 100)]]])))->toBe(422)
        ->and(crmQuoteStatus(fn () => crmQuoteSetupSave(['custom_blocks' => [['kind' => 'sign', 'sig_layout' => 'diagonal']]])))->toBe(422);
});

test('custom data blocks are placed around the tables of a custom HTML quotation', function () {
    $q = crmQuoteCreate();
    crmQuoteSetupSave([
        'template'      => 'custom',
        'custom_html'   => '<html><head></head><body><h1>HEAD</h1><table><tr><td><table><tr><td>inner</td></tr></table></td></tr></table><p>MID</p><table><tr><td>TOTALS</td></tr></table><p>END</p></body></html>',
        'custom_blocks' => [
            ['title' => 'TOPBLK', 'pos' => 'after-header'],
            ['title' => 'BEFOREBLK', 'pos' => 'before-items'],
            ['title' => 'AFTERITEMSBLK', 'pos' => 'after-items'],
            ['title' => 'TOTALSBLK', 'pos' => 'after-totals'],
            ['title' => 'BOTTOMBLK', 'pos' => 'bottom'],
            ['title' => 'FREEBLK', 'pos' => 'free', 'x' => 20, 'y' => 30, 'width' => 50],
        ],
    ]);

    $html = app(QuotationTemplateService::class)->render($this->business, $q->fresh());
    $at   = fn (string $s) => strpos($html, $s);

    expect($html)->toContain('</style></head>')
        ->toContain('left:20mm;top:30mm;width:90mm;')
        ->and($at('TOPBLK'))->toBeLessThan($at('HEAD'))
        ->and($at('BEFOREBLK'))->toBeGreaterThan($at('HEAD'))
        ->and($at('BEFOREBLK'))->toBeLessThan($at('inner'))
        // after the whole first table, not its nested one
        ->and($at('AFTERITEMSBLK'))->toBeGreaterThan($at('inner'))
        ->and($at('AFTERITEMSBLK'))->toBeLessThan($at('MID'))
        ->and($at('TOTALSBLK'))->toBeGreaterThan($at('TOTALS'))
        ->and($at('TOTALSBLK'))->toBeLessThan($at('END'))
        ->and($at('BOTTOMBLK'))->toBeGreaterThan($at('END'))
        ->and($at('FREEBLK'))->toBeGreaterThan($at('BOTTOMBLK'));
});

test('a free block pinned to a spot is drawn in that spot, from the spot', function () {
    $q = crmQuoteCreate();
    crmQuoteSetupSave([
        'template'      => 'custom',
        'custom_html'   => '<html><head></head><body><h1>HEAD</h1><table><tr><td>ITEMS</td></tr></table><p>END</p></body></html>',
        'custom_blocks' => [
            ['title' => 'BANKBLK', 'pos' => 'after-totals'],
            ['title' => 'SIGNBLK', 'pos' => 'free', 'anchor' => 'after-totals', 'x' => 100, 'y' => 4, 'width' => 40],
        ],
    ]);

    $html = app(QuotationTemplateService::class)->render($this->business, $q->fresh());
    $at   = fn (string $s) => strpos($html, $s);

    expect($html)->toContain('<div class="icd-pin"><div class="icd-blk icd-free" style="font-size:11px;text-align:left;left:100mm;top:4mm;width:40%;">')
        ->and($at('SIGNBLK'))->toBeGreaterThan($at('ITEMS'))
        ->and($at('SIGNBLK'))->toBeLessThan($at('BANKBLK'))
        ->and($at('BANKBLK'))->toBeLessThan($at('END'))
        ->and(crmQuoteStatus(fn () => crmQuoteSetupSave(['custom_blocks' => [['pos' => 'free', 'anchor' => 'sideways']]])))->toBe(422);
});

test('the new migrations roll back and run again on SQLite', function () {
    $modules = dirname(__DIR__, 3);
    $files   = [
        ...glob($modules . '/Sales/database/migrations/2026_11_05_*.php'),
        $modules . '/CRM/database/migrations/2026_11_05_100400_add_quotation_stock_check_to_crm_settings_table.php',
    ];

    foreach (array_reverse($files) as $file) {
        (require $file)->down();
    }
    expect(Schema::hasColumn('quotations', 'lead_id'))->toBeFalse()
        ->and(Schema::hasTable('quotation_approvals'))->toBeFalse();

    foreach ($files as $file) {
        (require $file)->up();
    }
    expect(Schema::hasColumns('quotations', ['lead_id', 'version', 'parent_quotation_id', 'submitted_by', 'approved_by', 'approved_at', 'pdf_path', 'sent_at', 'sent_via', 'approval_comment']))->toBeTrue()
        ->and(Schema::hasColumns('quotation_items', ['discount_amount', 'tax_rate', 'tax_amount']))->toBeTrue()
        ->and(Schema::hasTable('quotation_dispatches'))->toBeTrue();
});

test('the Sales quotation API keeps a lead quotation\'s approval history: no delete once submitted', function () {
    $q   = crmQuoteCreate();
    $pos = app(CrmQuotePosTestApi::class);
    $del = fn () => $pos->destroy(Request::create('/', 'DELETE')->setUserResolver(fn () => User::find(1)), $q->fresh());

    crmQuote('submit', 3, [$this->lead->id, $q->id], 'POST');
    expect($del()->getStatusCode())->toBe(422)
        ->and(Quotation::find($q->id))->not->toBeNull();

    $draft = crmQuoteCreate();
    expect($pos->destroy(Request::create('/', 'DELETE')->setUserResolver(fn () => User::find(1)), $draft)->getStatusCode())->toBe(200);
});

// â”€â”€ Negotiation: customer responses, versions, discount limit â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

/** Set the Sales department's discount (%) and quotation value approval limits (null = none set). */
function crmQuoteSetLimit(?float $percent, ?float $value = null): void
{
    app(CrmOrgService::class)->saveSettings(test()->business, Department::find(10), [
        'discount_approval_limit_percent' => $percent,
        'quotation_value_approval_limit'  => $value,
    ]);
}

/** A quotation on the test lead taken through approval and sent (the job runs synchronously). */
function crmQuoteSent(?array $items = null, array $extra = []): Quotation
{
    Mail::fake();
    $q = crmQuoteCreate($items, $extra);
    crmQuote('submit', 3, [test()->lead->id, $q->id], 'POST');
    crmQuote('approve', 2, [test()->lead->id, $q->id], 'POST');
    crmQuote('send', 3, [test()->lead->id, $q->id], 'POST', ['to' => 'kasun@example.com', 'subject' => 'Quote', 'message' => 'Hi']);

    return $q->fresh();
}

test('a discount request moves the lead to Negotiation and keeps the quotation sent', function () {
    $q = crmQuoteSent();
    expect($q->status)->toBe('sent');

    $res = crmQuote('respond', 3, [$this->lead->id, $q->id], 'POST', ['response' => 'discount_request', 'requested_discount' => 12.5, 'notes' => 'Competitor is cheaper']);

    $row = QuotationCustomerResponse::sole();
    expect($res->getStatusCode())->toBe(200)
        ->and($row->response)->toBe('discount_request')
        ->and((float) $row->requested_discount)->toBe(12.5)
        ->and($row->recorded_by)->toBe(3)
        ->and($row->version)->toBe(1)
        ->and($q->fresh()->status)->toBe('sent')
        ->and(crmQuoteLeadStatus())->toBe(LeadStage::STATUS_NEGOTIATION)
        ->and($res->getData(true)['data']['responses'][0]['requested_discount'])->toBe(12.5)
        // A discount request needs the %
        ->and(crmQuoteStatus(fn () => crmQuote('respond', 3, [$this->lead->id, $q->id], 'POST', ['response' => 'discount_request'])))->toBe(422);
});

test('the customer accepting wins the lead; rejecting loses it with a lost reason', function () {
    $q = crmQuoteSent();
    crmQuote('respond', 3, [$this->lead->id, $q->id], 'POST', ['response' => 'accept']);

    expect($q->fresh()->status)->toBe('accepted')
        ->and(crmQuoteLeadStatus())->toBe(LeadStage::STATUS_WON)
        ->and(crmQuoteStatus(fn () => crmQuote('respond', 3, [$this->lead->id, $q->id], 'POST', ['response' => 'reject'])))->toBe(422)
        ->and(crmQuoteStatus(fn () => crmQuote('revise', 2, [$this->lead->id, $q->id], 'POST')))->toBe(422);

    // A second lead whose customer says no
    $this->lead = app(LeadAssignmentService::class)->sync(app(LeadService::class)->create($this->sales, ['name' => 'Ruwan', 'email' => 'ruwan@example.com'], 1), [3], null, 2);
    $q2 = crmQuoteSent();

    expect(crmQuoteStatus(fn () => crmQuote('respond', 3, [$this->lead->id, $q2->id], 'POST', ['response' => 'reject'])))->toBe(422)
        ->and($q2->fresh()->status)->toBe('sent')                 // nothing saved without the lost reason
        ->and(QuotationCustomerResponse::where('quotation_id', $q2->id)->count())->toBe(0);

    $reason = app(LostReasonService::class)->listForBusiness($this->business)->first();
    crmQuote('respond', 3, [$this->lead->id, $q2->id], 'POST', ['response' => 'reject', 'lost_reason_id' => $reason->id, 'notes' => 'Too expensive']);

    $lead = Lead::with('stage')->find($this->lead->id);
    expect($q2->fresh()->status)->toBe('rejected')
        ->and($lead->statusKey())->toBe(LeadStage::STATUS_LOST)
        ->and($lead->lost_reason_id)->toBe($reason->id);
});

test('only a sent quotation gets a response, and only from the staff on the lead', function () {
    $draft = crmQuoteCreate();
    expect(crmQuoteStatus(fn () => crmQuote('respond', 3, [$this->lead->id, $draft->id], 'POST', ['response' => 'accept'])))->toBe(422);

    $q = crmQuoteSent();
    expect(crmQuoteStatus(fn () => crmQuote('respond', 8, [$this->lead->id, $q->id], 'POST', ['response' => 'accept'])))->toBe(404)
        ->and(crmQuoteStatus(fn () => crmQuote('respond', 4, [$this->lead->id, $q->id], 'POST', ['response' => 'accept'])))->toBeIn([403, 404])
        ->and(QuotationCustomerResponse::count())->toBe(0);
});

test('a revised version is n+1, numbered with a suffix, and the old one is superseded', function () {
    $q = crmQuoteSent();
    crmQuote('respond', 3, [$this->lead->id, $q->id], 'POST', ['response' => 'discount_request', 'requested_discount' => 10]);

    $v2 = Quotation::findOrFail(crmQuote('revise', 2, [$this->lead->id, $q->id], 'POST')->getData(true)['data']['id']);
    expect($v2->quote_number)->toBe('QT-0001-v2')
        ->and($v2->version)->toBe(2)
        ->and($v2->parent_quotation_id)->toBe($q->id)
        ->and($v2->status)->toBe('draft')
        ->and($q->fresh()->status)->toBe('superseded')
        ->and(crmQuoteLeadStatus())->toBe(LeadStage::STATUS_QUOTATION_PREPARING);

    // v2 â†’ v3 carries on the numbering from the first version
    crmQuote('submit', 3, [$this->lead->id, $v2->id], 'POST');
    crmQuote('approve', 2, [$this->lead->id, $v2->id], 'POST');
    $v3 = Quotation::findOrFail(crmQuote('revise', 2, [$this->lead->id, $v2->id], 'POST')->getData(true)['data']['id']);

    expect($v3->quote_number)->toBe('QT-0001-v3')
        ->and($v3->version)->toBe(3)
        ->and($v3->parent_quotation_id)->toBe($v2->id)
        ->and($v2->fresh()->status)->toBe('superseded');

    $versions = crmQuote('versions', 3, [$this->lead->id, $v2->id])->getData(true)['data'];
    expect(array_column($versions, 'quote_number'))->toBe(['QT-0001', 'QT-0001-v2', 'QT-0001-v3'])
        ->and(array_column($versions, 'is_current'))->toBe([false, true, false])
        ->and($versions[0]['diff'])->toBeNull()
        ->and($versions[0]['responses'][0]['response'])->toBe('discount_request')
        ->and($versions[1]['diff']['from']['version'])->toBe(1);
});

test('a superseded version is read-only', function () {
    $q  = crmQuoteSent();
    $v2 = Quotation::findOrFail(crmQuote('revise', 2, [$this->lead->id, $q->id], 'POST')->getData(true)['data']['id']);
    $q  = $q->fresh();
    $send = ['to' => 'kasun@example.com', 'subject' => 'Quote', 'message' => 'Hi'];

    $detail = crmQuote('show', 3, [$this->lead->id, $q->id])->getData(true)['data'];
    expect($q->isEditable())->toBeFalse()
        ->and($detail['status_label'])->toBe('Superseded')
        ->and($detail['superseded_by']['id'])->toBe($v2->id)
        ->and(array_filter($detail['can']))->toBe([])
        ->and(crmQuoteStatus(fn () => crmQuote('update', 3, [$this->lead->id, $q->id], 'PUT', crmQuoteBody())))->toBe(422)
        ->and(crmQuoteStatus(fn () => crmQuote('submit', 3, [$this->lead->id, $q->id], 'POST')))->toBe(422)
        ->and(crmQuoteStatus(fn () => crmQuote('approve', 2, [$this->lead->id, $q->id], 'POST')))->toBe(422)
        ->and(crmQuoteStatus(fn () => crmQuote('send', 3, [$this->lead->id, $q->id], 'POST', $send)))->toBe(422)
        ->and(crmQuoteStatus(fn () => crmQuote('respond', 3, [$this->lead->id, $q->id], 'POST', ['response' => 'accept'])))->toBe(422)
        ->and(crmQuoteStatus(fn () => crmQuote('revise', 2, [$this->lead->id, $q->id], 'POST')))->toBe(422)
        ->and(fn () => app(QuotationService::class)->delete($q))->toThrow(ValidationException::class)
        ->and(app(QuotationService::class)->markAccepted($q)->fresh()->status)->toBe('superseded')
        ->and(Quotation::where('lead_id', $this->lead->id)->count())->toBe(2)
        // Still readable: the PDF of what the customer got
        ->and(crmQuoteStatus(fn () => crmQuote('pdf', 3, [$this->lead->id, $q->id])))->toBe(200);
});

test('the diff between versions lists added, removed and changed lines and the totals', function () {
    $q = crmQuoteSent([
        ['item_type' => 'product', 'product_id' => 1, 'description' => 'Solar panel', 'quantity' => 2, 'unit_price' => 100],
        ['item_type' => 'custom', 'description' => 'Install', 'quantity' => 1, 'unit_price' => 50],
    ]);
    $v2 = Quotation::findOrFail(crmQuote('revise', 2, [$this->lead->id, $q->id], 'POST')->getData(true)['data']['id']);
    crmQuote('update', 3, [$this->lead->id, $v2->id], 'PUT', crmQuoteBody([
        ['item_type' => 'product', 'product_id' => 1, 'description' => 'Solar panel', 'quantity' => 2, 'unit_price' => 100, 'discount_amount' => 20],
        ['item_type' => 'custom', 'description' => 'Cable', 'quantity' => 1, 'unit_price' => 10],
    ], ['notes' => 'Best price']));

    $diff  = crmQuote('diff', 3, [$this->lead->id, $v2->id])->getData(true)['data'];
    $byKey = collect($diff['lines'])->keyBy('key');

    expect($diff['from']['quote_number'])->toBe('QT-0001')
        ->and($diff['to']['quote_number'])->toBe('QT-0001-v2')
        ->and($diff['changed'])->toBeTrue()
        ->and($byKey['product:1']['status'])->toBe('changed')
        ->and($byKey['product:1']['changes'])->toBe(['discount_amount', 'line_total'])
        ->and($byKey['custom:cable']['status'])->toBe('added')
        ->and($byKey['custom:install']['status'])->toBe('removed')
        ->and($diff['totals']['subtotal'])->toEqual(['from' => 250.0, 'to' => 210.0, 'delta' => -40.0])
        ->and($diff['totals']['discount_amount'])->toEqual(['from' => 0.0, 'to' => 20.0, 'delta' => 20.0])
        ->and($diff['totals']['total'])->toEqual(['from' => 250.0, 'to' => 190.0, 'delta' => -60.0])
        ->and($diff['totals']['discount_percent']['to'])->toBe(9.52)
        ->and(collect($diff['header'])->firstWhere('field', 'notes'))->toBe(['field' => 'notes', 'from' => null, 'to' => 'Best price'])
        // The first version has nothing to compare with
        ->and(crmQuoteStatus(fn () => crmQuote('diff', 3, [$this->lead->id, $q->id])))->toBe(422);
});

test('with no value limit set, every quotation needs the head\'s approval, whatever the discount', function () {
    Queue::fake();
    crmQuoteSetLimit(10);
    $send = ['to' => 'kasun@example.com', 'subject' => 'Quote', 'message' => 'Hi'];

    // The list hands the limit to the editor for its live warning
    expect(crmQuote('index', 3, [$this->lead->id])->getData(true)['meta']['discount_limit'])->toEqual(10.0);

    // 5% off â€” within the 10% limit, still not sendable before approval
    $within = crmQuoteCreate(null, ['discount_amount' => 10]);
    $detail = crmQuote('show', 3, [$this->lead->id, $within->id])->getData(true)['data'];
    expect($detail['discount'])->toEqual(['percent' => 5.0, 'price_cut' => 0.0, 'effective_percent' => 5.0, 'limit' => 10.0, 'over_limit' => false])
        ->and($detail['can']['send'])->toBeFalse()
        ->and($detail['can']['submit'])->toBeTrue()
        ->and(crmQuoteStatus(fn () => crmQuote('send', 3, [$this->lead->id, $within->id], 'POST', $send)))->toBe(422)
        ->and($within->fresh()->status)->toBe('draft')
        ->and(QuotationDispatch::where('quotation_id', $within->id)->count())->toBe(0);

    // 15% off â€” flagged as over the limit for the head
    $over = crmQuoteCreate(null, ['discount_amount' => 30]);
    expect(crmQuote('show', 3, [$this->lead->id, $over->id])->getData(true)['data']['discount']['over_limit'])->toBeTrue();

    crmQuote('submit', 3, [$this->lead->id, $within->id], 'POST');
    crmQuote('approve', 2, [$this->lead->id, $within->id], 'POST');
    expect(crmQuote('send', 3, [$this->lead->id, $within->id], 'POST', $send)->getStatusCode())->toBe(200);
});

test('within both limits a quotation is issued without the head and can be sent', function () {
    Queue::fake();
    Mail::fake();
    crmQuoteSetLimit(10, 100000);
    $send = ['to' => 'kasun@example.com', 'subject' => 'Quote', 'message' => 'Hi'];

    expect(crmQuote('index', 3, [$this->lead->id])->getData(true)['meta']['value_limit'])->toEqual(100000.0);

    // 5% off, a small total
    $q      = crmQuoteCreate(null, ['discount_amount' => 10]);
    $detail = crmQuote('show', 3, [$this->lead->id, $q->id])->getData(true)['data'];
    expect($detail['approval']['required'])->toBeFalse()
        ->and($detail['approval']['reasons'])->toBe([])
        ->and($detail['approvers'])->toBe([]);

    // No approver ticked — none is needed
    $res = crmQuote('submit', 3, [$this->lead->id, $q->id], 'POST', ['approver_ids' => []]);
    expect($res->getStatusCode())->toBe(200)
        ->and($res->getData(true)['data']['within_limits'])->toBeTrue()
        ->and($q->fresh()->status)->toBe('approved')
        ->and($q->fresh()->approved_by)->toBeNull()
        ->and(QuotationApproval::where('quotation_id', $q->id)->pluck('action')->all())->toBe([QuotationApproval::ACTION_WITHIN_LIMIT])
        ->and(crmQuoteLeadStatus())->not->toBe(LeadStage::STATUS_PENDING_APPROVAL);
    Mail::assertNothingQueued();
    Mail::assertNothingSent();

    expect(crmQuote('send', 3, [$this->lead->id, $q->id], 'POST', $send)->getStatusCode())->toBe(200);
});

test('a total over the value limit needs the head\'s approval', function () {
    Queue::fake();
    crmQuoteSetLimit(10, 100);   // the 2 × 100 quotation is over 100

    $q      = crmQuoteCreate();
    $detail = crmQuote('show', 3, [$this->lead->id, $q->id])->getData(true)['data'];
    expect($detail['approval']['required'])->toBeTrue()
        ->and($detail['approval']['value']['over_limit'])->toBeTrue()
        ->and($detail['approval']['reasons'][0])->toContain('over the 100.00 limit');

    crmQuote('submit', 3, [$this->lead->id, $q->id], 'POST');
    expect($q->fresh()->status)->toBe('pending_approval')
        ->and(crmQuoteLeadStatus())->toBe(LeadStage::STATUS_PENDING_APPROVAL);
});

test('a discount over the limit needs the head\'s approval even under the value limit', function () {
    Queue::fake();
    crmQuoteSetLimit(10, 100000);

    $q = crmQuoteCreate(null, ['discount_amount' => 30]);   // 15%
    crmQuote('submit', 3, [$this->lead->id, $q->id], 'POST');
    expect($q->fresh()->status)->toBe('pending_approval');
});

test('a revised version needs approval again', function () {
    Queue::fake();
    $send = ['to' => 'kasun@example.com', 'subject' => 'Quote', 'message' => 'Hi'];

    $q = crmQuoteCreate();
    expect(crmQuoteStatus(fn () => crmQuote('send', 3, [$this->lead->id, $q->id], 'POST', $send)))->toBe(422);

    crmQuoteSetLimit(10);
    crmQuote('submit', 3, [$this->lead->id, $q->id], 'POST');
    crmQuote('approve', 2, [$this->lead->id, $q->id], 'POST');
    crmQuote('send', 3, [$this->lead->id, $q->id], 'POST', $send);
    Mail::fake();
    (new SendQuotationDispatchJob(QuotationDispatch::sole()->id))->handle(app(QuotationDispatcher::class));
    crmQuote('respond', 3, [$this->lead->id, $q->id], 'POST', ['response' => 'discount_request', 'requested_discount' => 20]);

    // The customer wants 20%; the staff give 20% in v2 â†’ over the 10% limit
    $v2 = Quotation::findOrFail(crmQuote('revise', 2, [$this->lead->id, $q->id], 'POST')->getData(true)['data']['id']);
    crmQuote('update', 3, [$this->lead->id, $v2->id], 'PUT', crmQuoteBody(null, ['discount_amount' => 40]));

    expect(crmQuoteStatus(fn () => crmQuote('send', 3, [$this->lead->id, $v2->id], 'POST', $send)))->toBe(422)
        ->and(crmQuote('submit', 3, [$this->lead->id, $v2->id], 'POST')->getStatusCode())->toBe(200)
        ->and(crmQuoteLeadStatus())->toBe(LeadStage::STATUS_PENDING_APPROVAL);
});

test('the customer window shows every version of a quotation', function () {
    $customerId = DB::table('pos_customers')->insertGetId(['business_id' => 7, 'name' => 'Kasun']);
    $q  = crmQuoteSent(null, ['customer_id' => $customerId]);
    $v2 = Quotation::findOrFail(crmQuote('revise', 2, [$this->lead->id, $q->id], 'POST')->getData(true)['data']['id']);

    $versions = crmQuote('customerVersions', 3, [$customerId, $q->id])->getData(true)['data'];
    expect(array_column($versions, 'id'))->toBe([$q->id, $v2->id])
        ->and($versions[1]['diff']['changed'])->toBeFalse()
        ->and(crmQuoteStatus(fn () => crmQuote('customerVersions', 3, [$customerId + 1, $q->id])))->toBe(404);
});

test('customer responses show in the lead timeline', function () {
    $q = crmQuoteSent();
    crmQuote('respond', 3, [$this->lead->id, $q->id], 'POST', ['response' => 'discount_request', 'requested_discount' => 7.5, 'notes' => 'Can you do better?']);

    $titles = collect(app(TimelineService::class)->forLead(Lead::find($this->lead->id)))->pluck('title')->all();
    expect($titles)->toContain('QT-0001: customer asked for a discount of 7.5%');
});

test('the customer responses migration rolls back and runs again', function () {
    $file = dirname(__DIR__, 3) . '/Sales/database/migrations/2026_11_06_100000_create_quotation_customer_responses_table.php';
    (require $file)->down();
    expect(Schema::hasTable('quotation_customer_responses'))->toBeFalse();
    (require $file)->up();
    expect(Schema::hasColumns('quotation_customer_responses', ['quotation_id', 'version', 'response', 'requested_discount', 'notes', 'recorded_by']))->toBeTrue();
});

// ── Automatic pricing ────────────────────────────────────────────────────

/** The catalog's standard price for the Solar panel (1) is 150; the Inverter (2) has none. */
function crmQuoteStubStandardPrices(): void
{
    app()->instance(\Modules\Pos\Services\CrmQuotationCatalogService::class, new class(app(\Modules\Pos\Services\PosCatalogService::class)) extends \Modules\Pos\Services\CrmQuotationCatalogService {
        public function standardPrices(Business $business, array $productIds, ?int $branchId = null): array
        {
            return array_intersect_key([1 => 150.0], array_flip(array_map('intval', $productIds)));
        }
    });
}

it('saves the standard price with each product line and shows a changed price to the approver', function () {
    crmQuoteStubStandardPrices();
    $q = crmQuoteCreate([
        ['item_type' => 'product', 'product_id' => 1, 'description' => 'Solar panel', 'quantity' => 1, 'unit_price' => 120],
        ['item_type' => 'product', 'product_id' => 2, 'description' => 'Inverter',    'quantity' => 1, 'unit_price' => 80],
        ['item_type' => 'custom',  'description' => 'Installation', 'quantity' => 1, 'unit_price' => 50],
    ]);

    $items = $q->items()->orderBy('sort_order')->get();
    expect((float) $items[0]->unit_price)->toBe(120.0)
        ->and((float) $items[0]->list_price)->toBe(150.0)
        ->and($items[1]->list_price)->toBeNull()   // no standard price → typed in, not a change
        ->and($items[2]->list_price)->toBeNull();

    $detail = crmQuote('show', 2, [test()->lead->id, $q->id])->getData(true)['data'];
    expect($detail['items'][0]['price_changed'])->toBeTrue()
        ->and($detail['price_changes'])->toHaveCount(1)
        ->and($detail['price_changes'][0]['list_price'])->toEqual(150)
        ->and($detail['price_changes'][0]['unit_price'])->toEqual(120)
        ->and($detail['price_changes'][0]['change_percent'])->toEqual(-20);
});

it('counts a price lowered below the standard price toward the discount limit', function () {
    Queue::fake();
    Mail::fake();
    crmQuoteStubStandardPrices();   // Solar panel standard price 150
    crmQuoteSetLimit(10, 100000);

    // 150 → 120 with no discount at all: 20% off the standard price
    $q      = crmQuoteCreate([['item_type' => 'product', 'product_id' => 1, 'description' => 'Solar panel', 'quantity' => 2, 'unit_price' => 120]]);
    $detail = crmQuote('show', 3, [$this->lead->id, $q->id])->getData(true)['data'];

    expect($detail['discount']['percent'])->toEqual(0)
        ->and($detail['discount']['price_cut'])->toEqual(60)
        ->and($detail['discount']['effective_percent'])->toEqual(20)
        ->and($detail['discount']['over_limit'])->toBeTrue()
        ->and($detail['approval']['required'])->toBeTrue()
        ->and($detail['approval']['reasons'][0])->toContain('prices lowered below the catalog price');

    crmQuote('submit', 3, [$this->lead->id, $q->id], 'POST');
    expect($q->fresh()->status)->toBe('pending_approval')
        ->and(crmQuoteStatus(fn () => crmQuote('send', 3, [$this->lead->id, $q->id], 'POST', ['to' => 'kasun@example.com', 'subject' => 'Quote', 'message' => 'Hi'])))->toBe(422);
});

it('adds price cuts and discounts together against the limit', function () {
    Queue::fake();
    crmQuoteStubStandardPrices();
    crmQuoteSetLimit(10, 100000);

    // 150 → 141 (6%) plus a 9 discount on the 141: (9 + 9) / 150 = 12% — each alone is under 10%
    $q      = crmQuoteCreate([['item_type' => 'product', 'product_id' => 1, 'description' => 'Solar panel', 'quantity' => 1, 'unit_price' => 141]], ['discount_amount' => 9]);
    $detail = crmQuote('show', 3, [$this->lead->id, $q->id])->getData(true)['data'];

    expect($detail['discount']['effective_percent'])->toEqual(12)
        ->and($detail['approval']['required'])->toBeTrue();
});

it('issues a small price cut within the limit without the head', function () {
    Queue::fake();
    Mail::fake();
    crmQuoteStubStandardPrices();
    crmQuoteSetLimit(10, 100000);

    // 150 → 140 on a 200 quotation at standard prices: 5% off
    $q = crmQuoteCreate([
        ['item_type' => 'product', 'product_id' => 1, 'description' => 'Solar panel', 'quantity' => 1, 'unit_price' => 140],
        ['item_type' => 'custom',  'description' => 'Installation', 'quantity' => 1, 'unit_price' => 50],
    ]);
    $detail = crmQuote('show', 3, [$this->lead->id, $q->id])->getData(true)['data'];
    expect($detail['discount']['price_cut'])->toEqual(10)
        ->and($detail['approval']['required'])->toBeFalse();

    crmQuote('submit', 3, [$this->lead->id, $q->id], 'POST', ['approver_ids' => []]);
    expect($q->fresh()->status)->toBe('approved');
});

it('does not count a price raised above the standard price as a discount', function () {
    crmQuoteStubStandardPrices();
    crmQuoteSetLimit(10, 100000);

    $q = crmQuoteCreate([['item_type' => 'product', 'product_id' => 1, 'description' => 'Solar panel', 'quantity' => 1, 'unit_price' => 200]]);
    expect($q->fresh()->priceCutAmount())->toBe(0.0)
        ->and($q->fresh()->effectiveDiscountPercent())->toBe(0.0);
});

it('fills in and locks the standard price for users who may not change prices', function () {
    crmQuoteStubStandardPrices();
    app(\Modules\CRM\Services\CrmPermissionService::class)->saveForUser($this->business, 3, ['quotations_price_edit' => false], []);

    expect(crmQuote('index', 3, [$this->lead->id])->getData(true)['meta']['can_change_price'])->toBeFalse()
        ->and(crmQuote('index', 2, [$this->lead->id])->getData(true)['meta']['can_change_price'])->toBeTrue();

    $q = crmQuoteCreate([['item_type' => 'product', 'product_id' => 1, 'description' => 'Solar panel', 'quantity' => 2, 'unit_price' => 1]]);
    $item = $q->items()->first();

    expect((float) $item->unit_price)->toBe(150.0)
        ->and((float) $q->fresh()->total)->toBe(300.0)
        ->and($item->isPriceChanged())->toBeFalse();
});

it('returns the standard prices with the stock check', function () {
    crmQuoteStubStandardPrices();
    $data = crmQuote('stockCheck', 3, [$this->lead->id], 'POST', ['items' => [
        ['item_type' => 'product', 'product_id' => 1, 'quantity' => 1],
        ['item_type' => 'product', 'product_id' => 2, 'quantity' => 1],
    ]])->getData(true)['data'];

    expect($data['prices'])->toBe(['1' => 150]);
});

it('keeps the standard price when a quotation is revised', function () {
    crmQuoteStubStandardPrices();
    $q = crmQuoteCreate([['item_type' => 'product', 'product_id' => 1, 'description' => 'Solar panel', 'quantity' => 1, 'unit_price' => 140]]);
    $q->update(['status' => Quotation::STATUS_APPROVED]);

    $revision = app(QuotationService::class)->revise($q->fresh());

    expect((float) $revision->items()->first()->list_price)->toBe(150.0)
        ->and($revision->items()->first()->isPriceChanged())->toBeTrue();
});

// ── Revision control ─────────────────────────────────────────────────────

test('staff cannot change an issued quotation directly — only through a revision request', function () {
    $q = crmQuoteSent();

    expect(crmQuoteStatus(fn () => crmQuote('update', 3, [$this->lead->id, $q->id], 'PUT', crmQuoteBody())))->toBe(422)
        ->and(crmQuoteStatus(fn () => crmQuote('revise', 3, [$this->lead->id, $q->id], 'POST')))->toBe(403)
        ->and(Quotation::where('lead_id', $this->lead->id)->count())->toBe(1);

    $detail = crmQuote('show', 3, [$this->lead->id, $q->id])->getData(true)['data'];
    expect($detail['is_locked'])->toBeTrue()
        ->and($detail['can']['edit'])->toBeFalse()
        ->and($detail['can']['revise'])->toBeFalse()
        ->and($detail['can']['request_revision'])->toBeTrue()
        ->and($detail['revision_auto_approve'])->toBeFalse();
});

test('a revision request waits for the head, who approves it into a new version', function () {
    $q = crmQuoteSent();

    $res = crmQuote('requestRevision', 3, [$this->lead->id, $q->id], 'POST', ['reason' => 'Customer wants 2 more panels']);
    $req = QuotationRevisionRequest::sole();
    expect($res->getStatusCode())->toBe(201)
        ->and($res->getData(true)['approved'])->toBeFalse()
        ->and($req->status)->toBe('pending')
        ->and($req->requested_by)->toBe(3)
        ->and($req->version)->toBe(1)
        ->and($q->fresh()->status)->toBe('sent')             // untouched until the head decides
        ->and(Quotation::where('lead_id', $this->lead->id)->count())->toBe(1)
        ->and($res->getData(true)['data']['pending_revision']['reason'])->toBe('Customer wants 2 more panels')
        ->and($res->getData(true)['data']['can']['request_revision'])->toBeFalse()   // one at a time
        ->and(crmQuoteStatus(fn () => crmQuote('requestRevision', 3, [$this->lead->id, $q->id], 'POST', ['reason' => 'Again'])))->toBe(422)
        // Staff cannot decide their own request
        ->and(crmQuoteStatus(fn () => crmQuote('approveRevision', 3, [$this->lead->id, $q->id, $req->id], 'POST')))->toBe(403);

    // The head sees it in the inbox; the staff do not
    expect(array_column(crmQuote('revisionInbox', 2)->getData(true)['data'], 'id'))->toBe([$req->id])
        ->and(crmQuote('revisionInbox', 3)->getData(true)['data'])->toBe([]);

    $res = crmQuote('approveRevision', 2, [$this->lead->id, $q->id, $req->id], 'POST', ['comment' => 'OK, keep the discount']);
    $v2  = Quotation::findOrFail($res->getData(true)['data']['id']);
    $req = $req->fresh();

    expect($v2->quote_number)->toBe('QT-0001-v2')
        ->and($v2->status)->toBe('draft')
        ->and($v2->parent_quotation_id)->toBe($q->id)
        ->and($q->fresh()->status)->toBe('superseded')        // the original is kept, read-only
        ->and($req->status)->toBe('approved')
        ->and($req->decided_by)->toBe(2)
        ->and($req->decision_comment)->toBe('OK, keep the discount')
        ->and($req->revision_id)->toBe($v2->id)
        ->and($req->revised_by)->toBeNull()
        ->and(crmQuoteLeadStatus())->toBe(LeadStage::STATUS_QUOTATION_PREPARING)
        ->and(crmQuote('revisionInbox', 2)->getData(true)['data'])->toBe([]);

    // Whoever makes the changes in the new version is recorded
    crmQuote('update', 3, [$this->lead->id, $v2->id], 'PUT', crmQuoteBody([
        ['item_type' => 'product', 'product_id' => 1, 'description' => 'Solar panel', 'quantity' => 4, 'unit_price' => 100],
    ]));
    expect($req->fresh()->revised_by)->toBe(3)
        ->and($req->fresh()->revised_at)->not->toBeNull();

    // The version history says who asked, who approved and who changed each revision
    $versions = crmQuote('versions', 3, [$this->lead->id, $v2->id])->getData(true)['data'];
    expect($versions[0]['revision'])->toBeNull()
        ->and($versions[1]['revision']['requested_by']['id'])->toBe(3)
        ->and($versions[1]['revision']['decided_by']['id'])->toBe(2)
        ->and($versions[1]['revision']['revised_by']['id'])->toBe(3)
        ->and($versions[1]['revision']['reason'])->toBe('Customer wants 2 more panels');

    $detail = crmQuote('show', 3, [$this->lead->id, $v2->id])->getData(true)['data'];
    expect($detail['revision_of']['id'])->toBe($req->id)
        ->and(crmQuote('show', 3, [$this->lead->id, $q->id])->getData(true)['data']['revision_requests'][0]['status'])->toBe('approved');
});

test('the head can reject a revision request with a reason; the quotation stays as it is', function () {
    $q   = crmQuoteSent();
    crmQuote('requestRevision', 3, [$this->lead->id, $q->id], 'POST', ['reason' => 'Lower the price']);
    $req = QuotationRevisionRequest::sole();

    expect(crmQuoteStatus(fn () => crmQuote('rejectRevision', 2, [$this->lead->id, $q->id, $req->id], 'POST')))->toBe(422);

    crmQuote('rejectRevision', 2, [$this->lead->id, $q->id, $req->id], 'POST', ['comment' => 'Price is already at the floor']);

    expect($req->fresh()->status)->toBe('rejected')
        ->and($req->fresh()->decided_by)->toBe(2)
        ->and($q->fresh()->status)->toBe('sent')
        ->and(Quotation::where('lead_id', $this->lead->id)->count())->toBe(1)
        // Decided once only
        ->and(crmQuoteStatus(fn () => crmQuote('approveRevision', 2, [$this->lead->id, $q->id, $req->id], 'POST')))->toBe(422)
        // …and a new request can be made after a rejection
        ->and(crmQuoteStatus(fn () => crmQuote('requestRevision', 3, [$this->lead->id, $q->id], 'POST', ['reason' => 'Customer insists'])))->toBe(201);
});

test('a revision request needs a reason, an issued quotation and can be withdrawn by the requester', function () {
    $draft = crmQuoteCreate();
    expect(crmQuoteStatus(fn () => crmQuote('requestRevision', 3, [$this->lead->id, $draft->id], 'POST', ['reason' => 'x'])))->toBe(422);

    $q = crmQuoteSent();
    expect(crmQuoteStatus(fn () => crmQuote('requestRevision', 3, [$this->lead->id, $q->id], 'POST', ['reason' => '  '])))->toBe(422)
        ->and(QuotationRevisionRequest::count())->toBe(0);

    crmQuote('requestRevision', 3, [$this->lead->id, $q->id], 'POST', ['reason' => 'Wrong model']);
    $req = QuotationRevisionRequest::sole();
    crmQuote('cancelRevision', 3, [$this->lead->id, $q->id, $req->id], 'POST');

    expect($req->fresh()->status)->toBe('cancelled')
        ->and($q->fresh()->status)->toBe('sent');
});

test('a head asking for a revision gets the new version at once, recorded as approved by them', function () {
    $q   = crmQuoteSent();
    $res = crmQuote('requestRevision', 2, [$this->lead->id, $q->id], 'POST', ['reason' => 'Add installation']);
    $req = QuotationRevisionRequest::sole();

    expect($res->getStatusCode())->toBe(201)
        ->and($res->getData(true)['approved'])->toBeTrue()
        ->and($res->getData(true)['data']['quote_number'])->toBe('QT-0001-v2')
        ->and($req->status)->toBe('approved')
        ->and($req->requested_by)->toBe(2)
        ->and($req->decided_by)->toBe(2)
        ->and($q->fresh()->status)->toBe('superseded');
});
// ── Prepared by ───────────────────────────────────────────────────────────

test('a new quotation is prepared by the signed-in user, from their CRM profile', function () {
    // Nothing saved: the HR record's full name (no job title / phone on file)
    DB::table('hr_employees')->where('business_id', $this->business->id)->where('user_id', 3)->update(['full_name' => 'Sunil Fernando']);
    $res = crmQuote('index', 3, [$this->lead->id]);
    expect($res->getData(true)['meta']['prepared_by'])->toBe(['name' => 'Sunil Fernando', 'designation' => null, 'phone' => null]);

    // Their own CRM profile wins
    app(\Modules\CRM\Services\CrmProfileService::class)->save($this->business->id, 3, ['designation' => 'Sales Executive', 'phone' => '077 123 4567']);
    $q = crmQuoteCreate();

    expect($q->prepared_by)->toBe(3)
        ->and($q->preparedByDetails())->toBe(['name' => 'Sunil Fernando', 'designation' => 'Sales Executive', 'phone' => '077 123 4567'])
        ->and(crmQuote('show', 3, [$this->lead->id, $q->id])->getData(true)['data']['prepared_by'])
        ->toBe(['name' => 'Sunil Fernando', 'designation' => 'Sales Executive', 'phone' => '077 123 4567']);

    // A later profile change does not rewrite the quotation
    app(\Modules\CRM\Services\CrmProfileService::class)->save($this->business->id, 3, ['designation' => 'Sales Manager']);
    expect($q->fresh()->prepared_by_designation)->toBe('Sales Executive');
});

test('the editor can change "Prepared by" and keep it as the CRM profile', function () {
    $q = crmQuoteCreate(null, ['prepared_by_name' => 'S. Fernando', 'prepared_by_designation' => 'Engineer', 'prepared_by_phone' => '011 222 3333']);
    expect($q->preparedByDetails())->toBe(['name' => 'S. Fernando', 'designation' => 'Engineer', 'phone' => '011 222 3333']);

    // Not remembered: the profile is unchanged
    expect(crmQuote('index', 3, [$this->lead->id])->getData(true)['meta']['prepared_by']['designation'])->toBeNull();

    // Saving without the fields keeps them; an empty name falls back to the preparer's profile
    crmQuote('update', 3, [$this->lead->id, $q->id], 'PUT', crmQuoteBody());
    expect($q->fresh()->prepared_by_designation)->toBe('Engineer');
    crmQuote('update', 3, [$this->lead->id, $q->id], 'PUT', crmQuoteBody(null, ['prepared_by_name' => '', 'prepared_by_designation' => 'Lead Engineer', 'remember_prepared_by' => true]));
    expect($q->fresh()->prepared_by_name)->toBe('Sunil Silva')
        ->and(crmQuote('index', 3, [$this->lead->id])->getData(true)['meta']['prepared_by'])
        ->toBe(['name' => 'Sunil Silva', 'designation' => 'Lead Engineer', 'phone' => null]);
});

test('"Prepared by" prints on the PDF and in custom HTML templates', function () {
    $q = crmQuoteCreate(null, ['prepared_by_designation' => 'Sales Executive', 'prepared_by_phone' => '077 123 4567']);

    $html = view('sales::quotations.print', app(QuotationPrintService::class)->viewData($this->business, $q->fresh()) + ['pdf' => true, 'logoSrc' => null])->render();
    expect($html)->toContain('Prepared By')->toContain('Sunil')->toContain('Sales Executive')->toContain('Tel: 077 123 4567');

    crmQuoteSetupSave(['template' => 'custom', 'custom_html' => '{{#has_prepared_by}}<p>{{prepared_by_name}}|{{prepared_by_designation}}|{{prepared_by_phone}}</p>{{/has_prepared_by}}']);
    expect(app(QuotationTemplateService::class)->render($this->business, $q->fresh()))->toContain('<p>Sunil Silva|Sales Executive|077 123 4567</p>');

    // A new version keeps who prepared it
    $q->update(['status' => Quotation::STATUS_APPROVED]);
    $v2 = app(QuotationService::class)->revise($q->fresh());
    expect($v2->preparedByDetails())->toBe(['name' => 'Sunil Silva', 'designation' => 'Sales Executive', 'phone' => '077 123 4567']);
});

test('"Approved by" prints the approving head\'s name, designation, mobile and signature', function () {
    \Illuminate\Support\Facades\Storage::fake('local');
    // 1×1 transparent PNG
    $png  = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
    $file = fn () => \Illuminate\Http\UploadedFile::fake()->createWithContent('signature.png', $png);
    $profiles = app(\Modules\CRM\Services\CrmProfileService::class);
    $profiles->save($this->business->id, 2, ['name' => 'Brundha Priyadharshini', 'designation' => 'Head of Measuring Instruments', 'phone' => '0770104623']);
    $q = crmQuoteCreate();

    // Not approved by a head yet (or issued within limits) → no "Approved by"
    expect($q->approvedByDetails())->toBeNull();
    $q->update(['status' => Quotation::STATUS_APPROVED, 'approved_by' => null, 'approved_at' => now()]);
    expect($q->fresh()->approvedByDetails())->toBeNull();

    // The head uploads their signature (multipart "files[]", as the desktop sends it)
    $request = Request::create('/api/v1/pos/crm', 'POST', [], [], ['files' => [$file()]]);
    $request->setUserResolver(fn () => User::find(2));
    $uri = app(CrmQuoteTestApi::class)->uploadSignature($request)->getData(true)['data']['signature'];
    expect($uri)->toStartWith('data:image/png;base64,')
        ->and(crmQuote('index', 2, [$this->lead->id])->getData(true)['meta']['my_signature'])->toBe($uri);

    $q->update(['approved_by' => 2]);
    $expected = ['name' => 'Brundha Priyadharshini', 'designation' => 'Head of Measuring Instruments', 'phone' => '0770104623', 'signature' => $uri];
    expect($q->fresh()->approvedByDetails())->toBe($expected)
        ->and(crmQuote('show', 3, [$this->lead->id, $q->id])->getData(true)['data']['approved_by_print'])->toBe($expected)
        // "Prepared by" stays without a signature
        ->and(crmQuote('show', 3, [$this->lead->id, $q->id])->getData(true)['data']['prepared_by'])->not->toHaveKey('signature');

    // Default PDF and custom templates
    $html = view('sales::quotations.print', app(QuotationPrintService::class)->viewData($this->business, $q->fresh()) + ['pdf' => true, 'logoSrc' => null])->render();
    expect($html)->toContain('Approved By')->toContain($uri)->toContain('Head of Measuring Instruments')->toContain('Mobile: 0770104623');
    crmQuoteSetupSave(['template' => 'custom', 'custom_html' => '{{#has_approved_by}}{{#has_approved_by_signature}}<img src="{{approved_by_signature}}">{{/has_approved_by_signature}}<p>{{approved_by_name}}|{{approved_by_designation}}|{{approved_by_phone}}</p>{{/has_approved_by}}']);
    expect(app(QuotationTemplateService::class)->render($this->business, $q->fresh()))
        ->toContain('<img src="' . $uri . '">')
        ->toContain('<p>Brundha Priyadharshini|Head of Measuring Instruments|0770104623</p>');

    // A custom template with only "Prepared by" gets "Approved By" added right after it
    crmQuoteSetupSave(['template' => 'custom', 'custom_html' => '<div class="sign">{{#has_prepared_by}}<i>Prepared By:</i> {{prepared_by_name}}{{/has_prepared_by}}</div><footer>LOGOS</footer>']);
    $out = app(QuotationTemplateService::class)->render($this->business, $q->fresh());
    expect($out)->toContain('Approved By:')->toContain('Brundha Priyadharshini<br>Head of Measuring Instruments<br>Mobile: 0770104623')->toContain($uri)
        ->and(strpos($out, 'Approved By:'))->toBeGreaterThan(strpos($out, 'Prepared By:'))->toBeLessThan(strpos($out, 'LOGOS'));

    // Replacing keeps one file; removing drops the image but keeps the details
    $signatures = fn () => \Modules\FileManager\Models\FileManagerFile::query()->where('managed_by', 'crm-signature');
    $profiles->saveSignature($this->business->id, 2, $file());
    expect($signatures()->count())->toBe(1)
        ->and(\Illuminate\Support\Facades\Storage::disk('local')->exists($signatures()->value('stored_path')))->toBeTrue();

    $del = Request::create('/api/v1/pos/crm', 'DELETE');
    $del->setUserResolver(fn () => User::find(2));
    app(CrmQuoteTestApi::class)->deleteSignature($del);
    expect($q->fresh()->approvedByDetails()['signature'])->toBeNull()
        ->and($signatures()->count())->toBe(0)
        ->and(\Illuminate\Support\Facades\Storage::disk('local')->allFiles())->toBe([])
        ->and(app(QuotationTemplateService::class)->render($this->business, $q->fresh()))->not->toContain('<img')->toContain('Brundha Priyadharshini');
});

test('My Profile: name and mobile are saved onto the HR record and the login; a custom designation stays CRM-only', function () {
    $put = fn (array $body) => crmQuote('updateProfile', 2, [], 'PUT', $body)->getData(true)['data'];
    $emp = fn () => DB::table('hr_employees')->where('id', 100)->first();

    expect(crmQuote('profile', 2)->getData(true)['data'])->toMatchArray(['name' => 'Nimal Perera', 'designation' => null, 'phone' => null, 'signature' => null]);

    $saved = $put(['name' => 'Brundha', 'designation' => 'Head of Measuring Instruments', 'phone' => '0770104623']);
    expect($saved)->toMatchArray(['name' => 'Brundha', 'designation' => 'Head of Measuring Instruments', 'phone' => '0770104623'])
        ->and($saved['saved'])->toBe(['name' => null, 'designation' => 'Head of Measuring Instruments', 'phone' => null])
        ->and($emp()->full_name)->toBe('Brundha')
        ->and($emp()->phone_number)->toBe('0770104623')
        ->and($emp()->job_title_id)->toBeNull()
        ->and(User::find(2)->name)->toBe('Brundha');

    // Empty keeps what HR has (HR is not blanked from the CRM)
    expect($put(['name' => '', 'phone' => null]))->toMatchArray(['name' => 'Brundha', 'designation' => 'Head of Measuring Instruments', 'phone' => '0770104623'])
        ->and(crmQuoteStatus(fn () => crmQuote('updateProfile', 2, [], 'PUT', ['phone' => str_repeat('9', 41)])))->toBe(422);
});

test('the profile is linked to the HR record: a value equal to HR keeps following HR', function () {
    $p = crmQuote('profile', 2)->getData(true)['data'];
    expect($p['employee'])->not->toBeNull()
        ->and($p['login_name'])->toBe('Nimal');
    $emp = \Modules\HRManagement\Models\Employee::query()->where('user_id', 2)->firstOrFail();
    $heads = collect($p['employee']['leads'])->where('role', 'head')->pluck('department')->all();
    expect($heads)->toBe(\Modules\HRManagement\Models\Department::query()->where('head_employee_id', $emp->id)->orderBy('name')->pluck('name')->all());

    // Saving the HR name as-is is not an override…
    $saved = crmQuote('updateProfile', 2, [], 'PUT', ['name' => 'Nimal Perera'])->getData(true)['data'];
    expect($saved['saved']['name'])->toBeNull()->and($saved['name'])->toBe('Nimal Perera');

    // …so an HR rename flows through to the quotation profile
    $emp->update(['full_name' => 'Nimal K. Perera']);
    expect(crmQuote('profile', 2)->getData(true)['data']['name'])->toBe('Nimal K. Perera');

    // A different value is written to HR and the login — one name everywhere
    $saved = crmQuote('updateProfile', 2, [], 'PUT', ['name' => 'N. Perera'])->getData(true)['data'];
    expect($saved['saved']['name'])->toBeNull()
        ->and($emp->fresh()->full_name)->toBe('N. Perera')
        ->and(User::find(2)->name)->toBe('N. Perera');

    // …and a rename in HR → Employees reaches the login (Settings → Users) and the profile
    app(\Modules\HRManagement\Services\EmployeeService::class)->updateField($emp->fresh(), 'full_name', ['full_name' => 'Nimal Perera']);
    expect(User::find(2)->name)->toBe('Nimal Perera')
        ->and(crmQuote('profile', 2)->getData(true)['data']['name'])->toBe('Nimal Perera');
});

test('the designation dropdown offers the HR positions; picking the HR position keeps following HR', function () {
    DB::table('hr_job_titles')->insert([
        ['id' => 1, 'business_id' => 7, 'name' => 'Sales Manager'],
        ['id' => 2, 'business_id' => 7, 'name' => 'Accountant'],
        ['id' => 3, 'business_id' => 7, 'name' => 'Unspecified'],
        ['id' => 4, 'business_id' => 99, 'name' => 'Other business'],
    ]);
    DB::table('hr_employees')->where('id', 100)->update(['job_title_id' => 1]);

    $p = crmQuote('profile', 2)->getData(true)['data'];
    expect($p['positions'])->toBe(['Accountant', 'Sales Manager'])
        ->and($p['designation'])->toBe('Sales Manager')
        ->and($p['employee']['job_title'])->toBe('Sales Manager')
        ->and(crmQuote('index', 3, [$this->lead->id])->getData(true)['meta']['positions'])->toBe(['Accountant', 'Sales Manager']);

    // Picking the HR position is "follow HR"; another HR position moves them to it in HR
    expect(crmQuote('updateProfile', 2, [], 'PUT', ['designation' => 'Sales Manager'])->getData(true)['data']['saved']['designation'])->toBeNull();
    $p = crmQuote('updateProfile', 2, [], 'PUT', ['designation' => 'accountant'])->getData(true)['data'];
    expect($p['designation'])->toBe('Accountant')
        ->and($p['saved']['designation'])->toBeNull()
        ->and($p['employee']['job_title'])->toBe('Accountant')
        ->and((int) DB::table('hr_employees')->where('id', 100)->value('job_title_id'))->toBe(2);
});

test('an admin sees every person\'s profile and updates anyone\'s profile and signature', function () {
    Storage::fake('local');
    Storage::fake('public');
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
    DB::table('users')->insert(['id' => 50, 'name' => 'Outsider', 'email' => 'outsider@example.com']);

    // Everyone of the business is listed (owner + members), not outsiders; "me" is flagged
    $list = collect(crmQuote('profiles', 1)->getData(true)['data']);
    expect($list->pluck('user_id')->sort()->values()->all())->toBe([1, 2, 3, 4, 5, 6, 8])
        ->and($list->firstWhere('user_id', 1)['is_me'])->toBeTrue()
        ->and($list->firstWhere('user_id', 2)['is_me'])->toBeFalse()
        ->and($list->firstWhere('user_id', 2)['has_signature'])->toBeFalse();

    // The admin edits Nimal's profile — it is what Nimal sees as "My profile"
    $saved = crmQuote('updateUserProfile', 1, [2], 'PUT', ['designation' => 'Head of Sales', 'phone' => '0771234567'])->getData(true)['data'];
    expect($saved)->toMatchArray(['user_id' => 2, 'designation' => 'Head of Sales', 'phone' => '0771234567'])
        ->and(crmQuote('profile', 2)->getData(true)['data'])->toMatchArray(['designation' => 'Head of Sales', 'phone' => '0771234567'])
        ->and(crmQuote('userProfile', 1, [2])->getData(true)['data'])->toMatchArray(['user_id' => 2, 'designation' => 'Head of Sales']);

    // …and uploads / removes Nimal's signature
    $up = Request::create('/api/v1/pos/crm/profiles/2/signature', 'POST', [], [], ['signature' => \Illuminate\Http\UploadedFile::fake()->createWithContent('sig.png', $png)]);
    $up->setUserResolver(fn () => User::find(1));
    expect(app(CrmQuoteTestApi::class)->uploadUserSignature($up, 2)->getData(true)['data']['signature'])->toStartWith('data:image/png;base64,')
        ->and(crmQuote('profile', 2)->getData(true)['data']['signature'])->toStartWith('data:image/png;base64,')
        ->and(collect(crmQuote('profiles', 1)->getData(true)['data'])->firstWhere('user_id', 2)['has_signature'])->toBeTrue()
        ->and(crmQuote('profile', 1)->getData(true)['data']['signature'])->toBeNull();
    crmQuote('deleteUserSignature', 1, [2], 'DELETE');
    expect(crmQuote('profile', 2)->getData(true)['data']['signature'])->toBeNull();

    // Non-admins (a head, staff) can't; someone outside the business is not found
    expect(crmQuoteStatus(fn () => crmQuote('profiles', 2)))->toBe(403)
        ->and(crmQuoteStatus(fn () => crmQuote('userProfile', 3, [2])))->toBe(403)
        ->and(crmQuoteStatus(fn () => crmQuote('updateUserProfile', 2, [3], 'PUT', ['name' => 'X'])))->toBe(403)
        ->and(crmQuoteStatus(fn () => crmQuote('deleteUserSignature', 3, [2], 'DELETE')))->toBe(403)
        ->and(crmQuoteStatus(fn () => crmQuote('userProfile', 1, [50])))->toBe(404)
        ->and(crmQuoteStatus(fn () => crmQuote('updateUserProfile', 1, [50], 'PUT', ['name' => 'X'])))->toBe(404);
});

test('signatures sit in the file manager\'s "CRM / Signatures", seen and opened by admins only', function () {
    Storage::fake('local');
    Storage::fake('public');
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
    app(\Modules\CRM\Services\CrmProfileService::class)->saveSignature(7, 2, \Illuminate\Http\UploadedFile::fake()->createWithContent('sig.png', $png));

    $fm   = app(\Modules\FileManager\Services\FileManagerService::class);
    $biz  = Business::find(7);
    $sigFolder = $fm->adminOnlyFolderId($biz);
    $crmFolder = \Modules\FileManager\Models\FileManagerFolder::query()->where('business_id', 7)->whereNull('parent_id')->where('name', 'CRM')->value('id');
    $api  = new class(app(\Modules\FileManager\Services\FileManagerService::class)) extends \Modules\Pos\Http\Controllers\Api\PosFileManagerApiController {
        protected function businessOrAbort(Request $request): Business { return Business::find(7); }
    };
    $browse = function (int $userId, ?int $folder, bool $imagesOnly = false) use ($api) {
        $r = Request::create('/api/v1/pos/online/file-manager', 'GET', array_filter(['folder' => $folder, 'images_only' => $imagesOnly ? 1 : null]));
        $r->setUserResolver(fn () => User::find($userId));

        return $api->browse($r)->getData(true);
    };

    expect($sigFolder)->not->toBeNull()
        ->and($fm->isBusinessAdmin($biz, 1))->toBeTrue()
        ->and($fm->isBusinessAdmin($biz, 3))->toBeFalse();

    // Staff: the folder is not listed, cannot be opened, and pickers never offer the image
    expect(collect($browse(3, $crmFolder)['folders'])->pluck('name')->all())->not->toContain('Signatures')
        ->and(crmQuoteStatus(fn () => $browse(3, $sigFolder)))->toBe(404)
        ->and($fm->listImagesForBusiness($biz))->toHaveCount(0);

    // Admin (the owner): sees it, the image comes inline (no reusable URL); still not in image pickers
    $files = $browse(1, $sigFolder)['files'];
    expect(collect($browse(1, $crmFolder)['folders'])->pluck('name')->all())->toContain('Signatures')
        ->and($files)->toHaveCount(1)
        ->and($files[0]['url'])->toStartWith('data:image/png;base64,')
        ->and($files[0]['managed'])->toBeTrue()
        ->and($browse(1, $sigFolder, true)['files'])->toBe([]);

    // Staff can't upload into it or delete it
    $up = Request::create('/api/v1/pos/online/file-manager/upload', 'POST', ['folder_id' => $sigFolder], [], ['files' => [\Illuminate\Http\UploadedFile::fake()->createWithContent('x.png', $png)]]);
    $up->setUserResolver(fn () => User::find(3));
    $rmFolder = Request::create('/x', 'DELETE');
    $rmFolder->setUserResolver(fn () => User::find(1));
    expect(crmQuoteStatus(fn () => $api->upload($up)))->toBe(404)
        ->and(crmQuoteStatus(fn () => $api->destroyFolder($rmFolder, \Modules\FileManager\Models\FileManagerFolder::find($sigFolder))))->toBe(403)
        ->and(crmQuoteStatus(fn () => $api->destroy($rmFolder, \Modules\FileManager\Models\FileManagerFile::query()->where('managed_by', 'crm-signature')->first())))->toBe(403);
});
