<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AutomationEditor\Services\AutomationRunnerService;
use Modules\Business\Models\Business;
use Modules\Product\Models\Product;
use Modules\Sales\Models\Invoice;
use Modules\Sales\Models\SalesOrder;
use Modules\Sales\Services\InvoiceService;
use Modules\Sales\Services\SalesOrderService;

// A sales order takes its stock out when it is confirmed. Paying the invoice made from
// it must not take the same stock out a second time.
beforeEach(function () {
    Schema::disableForeignKeyConstraints();

    $files = [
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
    ];
    $productMigrations = glob(base_path('Modules/Product/database/migrations/*.php'));
    sort($productMigrations);
    foreach ($files as $file) {
        (require base_path($file))->up();
    }
    foreach ($productMigrations as $file) {
        if (! str_contains($file, 'stock_transfer_line_id')) { // needs the stock transfer tables
            (require $file)->up();
        }
    }
    foreach (glob(base_path('Modules/Sales/database/migrations/*.php')) as $file) {
        if (preg_match('/invoice|sales_order/', basename($file))) {
            (require $file)->up();
        }
    }

    $this->mock(AutomationRunnerService::class)->shouldReceive('dispatch')->andReturnNull();

    $userId = DB::table('users')->insertGetId(['name' => 'Owner', 'email' => 'owner@example.test', 'password' => 'x']);
    $this->business = Business::findOrFail(
        DB::table('businesses')->insertGetId(['user_id' => $userId, 'name' => 'Shop', 'category' => 'retail'])
    );
    $this->product = Product::forceCreate([
        'business_id' => $this->business->id, 'name' => 'Chair', 'unit_price' => 1000, 'stock_quantity' => 20, 'is_active' => true,
    ]);

    $this->line = fn (float $qty) => [[
        'item_type' => 'product', 'product_id' => $this->product->id, 'description' => 'Chair', 'quantity' => $qty, 'unit_price' => 1000,
    ]];
    $this->stock = fn () => (float) $this->product->fresh()->stock_quantity;
    $this->confirmedInvoice = function (float $qty): Invoice {
        $orders = app(SalesOrderService::class);
        $order  = $orders->confirm($orders->create($this->business, ['order_date' => '2026-12-31'], ($this->line)($qty)));

        return Invoice::findOrFail($order->invoice_id);
    };
});

test('paying the invoice of a confirmed order does not take the stock again', function () {
    $invoice = ($this->confirmedInvoice)(3);
    expect(($this->stock)())->toBe(17.0);

    $paid = app(InvoiceService::class)->markPaid($invoice);

    expect($paid->fresh()->status)->toBe(Invoice::STATUS_PAID)
        ->and(($this->stock)())->toBe(17.0);
});

test('an order can still be paid when it used the last of the stock', function () {
    $invoice = ($this->confirmedInvoice)(20);

    app(InvoiceService::class)->markPaid($invoice);

    expect(($this->stock)())->toBe(0.0);
});

test('changing the quantity on an unpaid order invoice moves stock by the change only', function () {
    $invoice = ($this->confirmedInvoice)(3);
    $service = app(InvoiceService::class);

    $invoice = $service->update($invoice, ['issue_date' => '2026-12-31'], ($this->line)(5));
    expect(($this->stock)())->toBe(15.0);

    $invoice = $service->update($invoice, ['issue_date' => '2026-12-31'], ($this->line)(2));
    expect(($this->stock)())->toBe(18.0);

    $service->markPaid($invoice);
    expect(($this->stock)())->toBe(18.0);
});

test('a normal invoice still takes its stock once, when it is paid', function () {
    $service = app(InvoiceService::class);
    $invoice = $service->create($this->business, ['issue_date' => '2026-12-31'], ($this->line)(4));
    expect(($this->stock)())->toBe(20.0);

    $invoice = $service->update($invoice, ['issue_date' => '2026-12-31'], ($this->line)(6));
    expect(($this->stock)())->toBe(20.0);

    $service->markPaid($invoice);
    expect(($this->stock)())->toBe(14.0);
});
