<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Pos\Models\SaleItem;
use Modules\Pos\Models\StockTransferLine;
use Modules\Product\Models\Product;
use Modules\Product\Models\ProductSerial;
use Modules\Product\Services\ProductSerialService;
use Modules\Sales\Models\Invoice;

// Serial number tracking. Only the tables this feature touches: the full
// migration set has MySQL-only statements that SQLite (the test DB) can't run.
beforeEach(function () {
    foreach ([
        'database/migrations/0001_01_01_000000_create_users_table.php',
        'Modules/Business/database/migrations/2026_04_30_103500_create_businesses_table.php',
        'Modules/Business/database/migrations/2026_05_02_120000_create_branches_table.php',
        'Modules/Settings/database/migrations/2026_04_30_181900_create_settings_table.php',
        'Modules/FileManager/database/migrations/2026_05_17_100000_create_file_manager_folders_table.php',
        'Modules/FileManager/database/migrations/2026_05_17_100100_create_file_manager_files_table.php',
        'Modules/Purchase/database/migrations/2026_05_21_100100_create_purchases_table.php',
        'Modules/Purchase/database/migrations/2026_05_21_100200_create_purchase_items_table.php',
        'Modules/Purchase/database/migrations/2026_05_23_100000_create_goods_receive_notes_table.php',
        'Modules/Purchase/database/migrations/2026_05_23_100100_create_goods_receive_note_items_table.php',
    ] as $file) {
        (require base_path($file))->up();
    }

    $productMigrations = glob(base_path('Modules/Product/database/migrations/*.php'));
    sort($productMigrations);
    foreach ($productMigrations as $file) {
        if (str_contains($file, 'stock_transfer_line_id')) {
            continue; // needs the stock transfer tables
        }
        (require $file)->up();
    }

    // The sale / invoice / transfer columns this feature reads and writes
    Schema::create('pos_customers', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->string('name');
        $t->string('phone')->nullable();
        $t->timestamps();
    });
    Schema::create('pos_sales', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->unsignedBigInteger('branch_id')->nullable();
        $t->unsignedBigInteger('pos_customer_id')->nullable();
        $t->string('sale_number')->nullable();
        $t->dateTime('sold_at')->nullable();
        $t->timestamps();
    });
    Schema::create('pos_sale_items', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('pos_sale_id');
        $t->unsignedBigInteger('product_id')->nullable();
        $t->unsignedBigInteger('product_stock_layer_id')->nullable();
        $t->string('product_name')->nullable();
        $t->decimal('quantity', 14, 3)->default(1);
        $t->string('warranty_type')->nullable();
        $t->unsignedInteger('warranty_days')->nullable();
        $t->date('warranty_expires_at')->nullable();
        $t->timestamps();
    });
    (require base_path('Modules/Pos/database/migrations/2026_12_14_100200_add_serial_number_to_pos_sale_items_table.php'))->up();
    Schema::create('invoices', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->unsignedBigInteger('branch_id')->nullable();
        $t->unsignedBigInteger('customer_id')->nullable();
        $t->string('invoice_number')->nullable();
        $t->string('status')->nullable();
        $t->date('issue_date')->nullable();
        $t->timestamps();
    });
    Schema::create('invoice_items', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('invoice_id');
        $t->unsignedBigInteger('product_id')->nullable();
        $t->string('description')->nullable();
        $t->decimal('quantity', 12, 3)->default(1);
        $t->string('warranty_type')->nullable();
        $t->date('warranty_date')->nullable();
        $t->timestamps();
    });
    (require base_path('Modules/Sales/database/migrations/2026_12_14_100300_add_serial_number_to_invoice_items_table.php'))->up();
    Schema::create('stock_transfer_lines', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('stock_transfer_id')->nullable();
        $t->unsignedBigInteger('product_id')->nullable();
        $t->decimal('quantity', 14, 3)->default(0);
        $t->timestamps();
    });
    (require base_path('Modules/Pos/database/migrations/2026_12_14_100500_add_serial_numbers_to_stock_transfer_lines_table.php'))->up();
});

function serialBusiness(): Business
{
    // Raw inserts: the models' events reach tables this test doesn't create.
    $userId = DB::table('users')->insertGetId(['name' => 'Owner', 'email' => 'o'.uniqid().'@example.test', 'password' => 'x']);
    $id = DB::table('businesses')->insertGetId(['user_id' => $userId, 'name' => 'Shop', 'category' => 'retail']);

    return Business::findOrFail($id);
}

function serialProduct(Business $business, array $attrs = []): Product
{
    return Product::forceCreate(array_merge([
        'business_id'    => $business->id,
        'name'           => 'Wireless Mouse',
        'sku'            => 'MS-'.uniqid(),
        'unit_price'     => 2500,
        'stock_quantity' => 2,
        'is_active'      => true,
        'track_serial'   => true,
    ], $attrs));
}

function serialSaleItem(Business $business, Product $product, string $saleNumber = 'POS-0001', array $item = []): SaleItem
{
    $customerId = DB::table('pos_customers')->insertGetId(['business_id' => $business->id, 'name' => 'Nimal', 'phone' => '0771234567']);
    $saleId = DB::table('pos_sales')->insertGetId([
        'business_id' => $business->id, 'sale_number' => $saleNumber, 'pos_customer_id' => $customerId, 'sold_at' => now(),
    ]);

    return SaleItem::query()->create(array_merge([
        'pos_sale_id'  => $saleId,
        'product_id'   => $product->id,
        'product_name' => $product->name,
        'quantity'     => 1,
    ], $item))->load('sale');
}

function serialInvoice(Business $business, array $lines, string $number = 'INV-0001'): Invoice
{
    $id = DB::table('invoices')->insertGetId(['business_id' => $business->id, 'invoice_number' => $number, 'status' => 'paid', 'issue_date' => now()->toDateString()]);
    foreach ($lines as $line) {
        DB::table('invoice_items')->insert(array_merge(['invoice_id' => $id, 'quantity' => 1], $line));
    }

    return Invoice::query()->findOrFail($id);
}

function serials(): ProductSerialService
{
    return app(ProductSerialService::class);
}

test('serial lists are trimmed, upper-cased and refuse a serial entered twice', function () {
    expect(serials()->parseList(" ab-12 \n cd 34,,ef56 "))->toBe(['AB-12', 'CD 34', 'EF56'])
        ->and(serials()->parseList(['x1', '', null, 'x2']))->toBe(['X1', 'X2']);

    serials()->parseList(['AB-1', 'ab-1 ']);
})->throws(ValidationException::class, 'Serial number AB-1 is entered twice.');

test('two mice of the same product can never share a serial, another product can', function () {
    $business = serialBusiness();
    $mouse    = serialProduct($business);
    $keyboard = serialProduct($business, ['name' => 'Keyboard']);

    serials()->addToStock($mouse, ['MS-1001', 'MS-1002']);
    serials()->addToStock($keyboard, ['MS-1001']);

    expect(ProductSerial::query()->where('product_id', $mouse->id)->pluck('serial_number')->all())->toBe(['MS-1001', 'MS-1002'])
        ->and(ProductSerial::query()->where('product_id', $mouse->id)->pluck('status')->unique()->all())->toBe(['in_stock']);

    serials()->addToStock($mouse, ['MS-1002']);
})->throws(ValidationException::class, 'Serial number MS-1002 is already recorded for Wireless Mouse.');

test('serials can only be recorded for a product that tracks them', function () {
    $business = serialBusiness();
    serials()->addToStock(serialProduct($business, ['track_serial' => false]), ['X1']);
})->throws(ValidationException::class, 'Turn on Serial Number Tracking for Wireless Mouse first.');

test('selling an in-stock serial marks it sold, and a return puts it back', function () {
    $business = serialBusiness();
    $product  = serialProduct($business);
    serials()->addToStock($product, ['MS-1001']);

    $item = serialSaleItem($business, $product, 'POS-0001', ['serial_number' => 'MS-1001']);
    expect(serials()->claimForSaleItem($item, $product, 'ms-1001', null, offline: false))->toBeTrue();

    $row = ProductSerial::query()->where('serial_number', 'MS-1001')->first();
    expect($row->status)->toBe('sold')
        ->and($row->pos_sale_item_id)->toBe($item->id);

    serials()->releaseSaleItem($item);
    expect($row->fresh()->status)->toBe('in_stock')
        ->and($row->fresh()->pos_sale_item_id)->toBeNull();
});

test('a serial that was never recorded can still be sold (stock from before tracking)', function () {
    $business = serialBusiness();
    $product  = serialProduct($business);
    $item     = serialSaleItem($business, $product, 'POS-0001', ['serial_number' => 'OLD-77']);

    serials()->claimForSaleItem($item, $product, 'OLD-77', null, offline: false);

    $row = ProductSerial::query()->where('serial_number', 'OLD-77')->first();
    expect($row->status)->toBe('sold')
        ->and($row->source)->toBe('sale');
});

test('online, a serial already sold is refused with the bill it was sold on', function () {
    $business = serialBusiness();
    $product  = serialProduct($business);
    $first    = serialSaleItem($business, $product, 'POS-0001', ['serial_number' => 'MS-1001']);
    serials()->claimForSaleItem($first, $product, 'MS-1001', null, offline: false);

    $second = serialSaleItem($business, $product, 'POS-0002', ['serial_number' => 'MS-1001']);
    serials()->claimForSaleItem($second, $product, 'MS-1001', null, offline: false);
})->throws(ValidationException::class, 'Serial number MS-1001 of Wireless Mouse is already sold on POS-0001.');

test('an offline sale of a serial already sold is saved and flagged, and a manager can fix it', function () {
    $business = serialBusiness();
    $product  = serialProduct($business);
    serials()->addToStock($product, ['MS-1001', 'MS-1002']);
    $first = serialSaleItem($business, $product, 'POS-0001', ['serial_number' => 'MS-1001']);
    serials()->claimForSaleItem($first, $product, 'MS-1001', null, offline: false);

    $offline = serialSaleItem($business, $product, 'POS-0002', ['serial_number' => 'MS-1001']);
    expect(serials()->claimForSaleItem($offline, $product, 'MS-1001', null, offline: true))->toBeFalse()
        ->and($offline->fresh()->serial_conflict)->toBeTrue()
        ->and(serials()->conflicts($business)->pluck('id')->all())->toBe([$offline->id]);

    // The unit really sold was MS-1002
    $fixed = serials()->resolveConflict($offline->fresh(), 'ms-1002');
    expect($fixed->serial_number)->toBe('MS-1002')
        ->and($fixed->serial_conflict)->toBeFalse()
        ->and(ProductSerial::query()->where('serial_number', 'MS-1002')->value('pos_sale_item_id'))->toBe($offline->id)
        ->and(serials()->conflicts($business))->toHaveCount(0);
});

test('reverting a bill puts all its serials back in stock', function () {
    $business = serialBusiness();
    $product  = serialProduct($business);
    serials()->addToStock($product, ['A1', 'A2']);
    $a = serialSaleItem($business, $product, 'POS-0001', ['serial_number' => 'A1']);
    serials()->claimForSaleItem($a, $product, 'A1', null, offline: false);
    $b = SaleItem::query()->create(['pos_sale_id' => $a->pos_sale_id, 'product_id' => $product->id, 'product_name' => 'x', 'quantity' => 1, 'serial_number' => 'A2'])->load('sale');
    serials()->claimForSaleItem($b, $product, 'A2', null, offline: false);

    serials()->releaseForSale($a->sale);

    expect(ProductSerial::query()->pluck('status')->unique()->all())->toBe(['in_stock']);
});

test('a paid invoice sells the serials on its lines and releases ones taken off', function () {
    $business = serialBusiness();
    $product  = serialProduct($business);
    serials()->addToStock($product, ['S1', 'S2']);

    $invoice = serialInvoice($business, [
        ['product_id' => $product->id, 'serial_number' => 'S1'],
        ['product_id' => $product->id, 'serial_number' => 'S2'],
    ]);
    serials()->syncInvoice($invoice);
    expect(ProductSerial::query()->where('invoice_id', $invoice->id)->count())->toBe(2);

    // S2 taken off the invoice
    DB::table('invoice_items')->where('serial_number', 'S2')->delete();
    serials()->syncInvoice($invoice);

    expect(ProductSerial::query()->where('serial_number', 'S1')->value('status'))->toBe('sold')
        ->and(ProductSerial::query()->where('serial_number', 'S2')->value('status'))->toBe('in_stock');
});

test('invoice lines with a serial must be one unit and not sold elsewhere', function () {
    $business = serialBusiness();
    $product  = serialProduct($business);

    expect(fn () => serials()->assertInvoiceLines($business, [
        ['product_id' => $product->id, 'quantity' => 2, 'serial_number' => 'S1'],
    ]))->toThrow(ValidationException::class, 'must have quantity 1');

    expect(fn () => serials()->assertInvoiceLines($business, [
        ['product_id' => $product->id, 'quantity' => 1, 'serial_number' => 'S1'],
        ['product_id' => $product->id, 'quantity' => 1, 'serial_number' => 'S1'],
    ]))->toThrow(ValidationException::class, 'is on the invoice twice');

    $item = serialSaleItem($business, $product, 'POS-0009', ['serial_number' => 'S1']);
    serials()->claimForSaleItem($item, $product, 'S1', null, offline: false);

    expect(fn () => serials()->assertInvoiceLines($business, [
        ['product_id' => $product->id, 'quantity' => 1, 'serial_number' => 'S1'],
    ]))->toThrow(ValidationException::class, 'already sold on POS-0009');
});

test('a branch transfer moves serials and a cancelled one leaves them where they were', function () {
    $business = serialBusiness();
    $product  = serialProduct($business);
    $from = DB::table('branches')->insertGetId(['business_id' => $business->id, 'name' => 'Main']);
    $to   = DB::table('branches')->insertGetId(['business_id' => $business->id, 'name' => 'Kandy']);
    serials()->addToStock($product, ['T1', 'T2', 'T3'], ['branch_id' => $from]);

    $line = StockTransferLine::query()->create(['product_id' => $product->id, 'quantity' => 2]);

    expect(fn () => serials()->reserveForTransfer($line, $product, ['T1'], $from))
        ->toThrow(ValidationException::class, 'Pick 2 serial numbers');

    serials()->reserveForTransfer($line, $product, ['T1', 'T2'], $from);
    expect(ProductSerial::query()->where('status', 'in_transit')->count())->toBe(2);

    // In transit: cannot be sold online
    expect(fn () => serials()->assertSellable($product, 'T1'))
        ->toThrow(ValidationException::class, 'on the way to another branch');

    serials()->receiveTransfer($line, $to, null);
    expect(ProductSerial::query()->where('branch_id', $to)->where('status', 'in_stock')->pluck('serial_number')->sort()->values()->all())->toBe(['T1', 'T2']);

    $back = StockTransferLine::query()->create(['product_id' => $product->id, 'quantity' => 1]);
    serials()->reserveForTransfer($back, $product, ['T3'], $from);
    serials()->cancelTransfer($back);
    expect(ProductSerial::query()->where('serial_number', 'T3')->first())
        ->status->toBe('in_stock')
        ->branch_id->toBe($from);
});

test('the lookup shows who bought a serial, on which bill, and the warranty left', function () {
    $business = serialBusiness();
    $product  = serialProduct($business);
    $item = serialSaleItem($business, $product, 'POS-0042', [
        'serial_number'       => 'LK-555',
        'warranty_type'       => 'date',
        'warranty_expires_at' => now()->addDays(30)->toDateString(),
    ]);
    serials()->claimForSaleItem($item, $product, 'LK-555', null, offline: false);

    $found = serials()->lookup($business, 'lk-5');
    expect($found)->toHaveCount(1);

    $row = serials()->format($found->first(), withHistory: true);
    expect($row['sale_number'])->toBe('POS-0042')
        ->and($row['customer_name'])->toBe('Nimal')
        ->and($row['status_label'])->toBe('Sold')
        ->and($row['warranty_days_left'])->toBe(30);
});

test('serials for a batch cover only its units that have none yet', function () {
    $business = serialBusiness();
    $product  = serialProduct($business, ['stock_quantity' => 3]);
    $layerId  = DB::table('product_stock_layers')->insertGetId([
        'business_id' => $business->id, 'product_id' => $product->id,
        'quantity_received' => 3, 'quantity_remaining' => 3, 'unit_cost' => 1000,
    ]);

    serials()->addToBatch($product, ['MS-1', 'MS-2'], $layerId);

    expect(ProductSerial::query()->where('product_stock_layer_id', $layerId)->count())->toBe(2)
        ->and(serials()->format(ProductSerial::query()->where('serial_number', 'MS-1')->first())['product_stock_layer_id'])->toBe($layerId);

    // Only one unit of the batch is left without a serial
    serials()->addToBatch($product, ['MS-3', 'MS-4'], $layerId);
})->throws(ValidationException::class, 'This batch has only 1 unit without a serial number.');
