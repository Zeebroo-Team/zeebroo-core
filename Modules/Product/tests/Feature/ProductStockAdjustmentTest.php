<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Product\Models\Product;
use Modules\Product\Models\ProductStockAdjustment;
use Modules\Product\Models\ProductStockLayer;
use Modules\Product\Services\ProductService;
use Modules\Product\Services\ProductStockAdjustmentService;

// Stock counts typed on the product: the batches follow and every change is
// logged. Only the tables this touches: the full migration set has MySQL-only
// statements that SQLite (the test DB) can't run.
beforeEach(function () {
    // purchases.supplier_id points here; SQLite needs the table to insert a purchase
    Schema::create('suppliers', function (Blueprint $t) {
        $t->id();
        $t->string('name')->nullable();
    });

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
});

function adjBusiness(): array
{
    $userId = DB::table('users')->insertGetId(['name' => 'Owner', 'email' => 'o'.uniqid().'@example.test', 'password' => 'x']);
    $id = DB::table('businesses')->insertGetId(['user_id' => $userId, 'name' => 'Shop', 'category' => 'retail']);

    return [Business::findOrFail($id), $userId];
}

/** A product with one GRN batch: 100 received, $remaining left. */
function adjProductWithGrn(Business $business, float $remaining): array
{
    $product = Product::forceCreate([
        'business_id' => $business->id,
        'name' => 'Ensure Vanilla 400g',
        'sku' => 'EN-'.uniqid(),
        'unit_price' => 3000,
        'cost_price' => 1000,
        'stock_quantity' => $remaining,
        'is_active' => true,
        'is_bundle' => false,
    ]);

    $purchaseId = DB::table('purchases')->insertGetId(['business_id' => $business->id, 'purchase_date' => now()->toDateString()]);
    $purchaseItemId = DB::table('purchase_items')->insertGetId(['purchase_id' => $purchaseId, 'product_id' => $product->id, 'quantity' => 100]);
    $grnId = DB::table('goods_receive_notes')->insertGetId([
        'business_id' => $business->id, 'purchase_id' => $purchaseId, 'grn_number' => 'GRN-0016', 'received_date' => now()->toDateString(),
    ]);
    $grnItemId = DB::table('goods_receive_note_items')->insertGetId([
        'goods_receive_note_id' => $grnId, 'purchase_item_id' => $purchaseItemId, 'product_id' => $product->id, 'quantity_received' => 100, 'unit_cost' => 1000,
    ]);

    $layer = ProductStockLayer::query()->create([
        'business_id' => $business->id,
        'product_id' => $product->id,
        'goods_receive_note_item_id' => $grnItemId,
        'quantity_received' => 100,
        'quantity_remaining' => $remaining,
        'unit_cost' => 1000,
        'selling_unit_price' => 3000,
        'received_at' => now()->subDays(10)->toDateString(),
    ]);

    return [$product, $layer];
}

test('lowering the count draws from the GRN batch and logs who, why and which batch', function () {
    [$business, $userId] = adjBusiness();
    [$product, $layer] = adjProductWithGrn($business, 65);

    app(ProductService::class)->update($product, [
        'stock_quantity' => 1,
        'stock_quantity_expected' => 65,
        'stock_adjustment_reason' => 'Damaged in storage',
        'stock_adjusted_by' => $userId,
    ]);

    expect((float) $product->fresh()->stock_quantity)->toBe(1.0)
        ->and((float) $layer->fresh()->quantity_remaining)->toBe(1.0)
        // A GRN batch keeps what was received: 1 / 100
        ->and((float) $layer->fresh()->quantity_received)->toBe(100.0);

    $adj = ProductStockAdjustment::query()->sole();
    expect($adj->source)->toBe('product_edit')
        ->and((float) $adj->quantity_before)->toBe(65.0)
        ->and((float) $adj->quantity_after)->toBe(1.0)
        ->and((float) $adj->quantity_change)->toBe(-64.0)
        ->and($adj->reason)->toBe('Damaged in storage')
        ->and((int) $adj->user_id)->toBe($userId)
        ->and($adj->layer_changes)->toBe([['layer_id' => $layer->id, 'before' => 65, 'after' => 1]]);

    $history = app(ProductStockAdjustmentService::class)->historyFor($business->id, [$product->id]);
    expect($history)->toHaveCount(1)
        ->and($history[0]['user_name'])->toBe('Owner')
        ->and($history[0]['layers'][0]['label'])->toBe('GRN-0016')
        ->and($history[0]['layers'][0]['source_type'])->toBe('grn');
});

test('raising the count adds a manual batch instead of growing the GRN', function () {
    [$business, $userId] = adjBusiness();
    [$product, $layer] = adjProductWithGrn($business, 5);

    app(ProductService::class)->update($product, ['stock_quantity' => 8, 'stock_quantity_expected' => 5, 'stock_adjusted_by' => $userId]);

    expect((float) $layer->fresh()->quantity_remaining)->toBe(5.0);
    $manual = ProductStockLayer::query()->whereNull('goods_receive_note_item_id')->sole();
    expect((float) $manual->quantity_remaining)->toBe(3.0);

    $adj = ProductStockAdjustment::query()->sole();
    expect((float) $adj->quantity_change)->toBe(3.0)
        ->and($adj->layer_changes)->toBe([['layer_id' => $manual->id, 'before' => 0, 'after' => 3]]);
});

test('a count opened before a sale is refused instead of undoing the sale', function () {
    [$business, $userId] = adjBusiness();
    [$product, $layer] = adjProductWithGrn($business, 64); // the form opened at 65, then 1 was sold

    try {
        app(ProductService::class)->update($product, ['name' => 'Renamed', 'stock_quantity' => 65, 'stock_quantity_expected' => 65, 'stock_adjusted_by' => $userId]);
        $this->fail('Expected a validation error');
    } catch (ValidationException $e) {
        expect($e->errors()['stock_quantity'][0])->toContain('Stock changed from 65 to 64');
    }

    // Nothing saved: not the stock, not the other fields
    expect((float) $layer->fresh()->quantity_remaining)->toBe(64.0)
        ->and($product->fresh()->name)->toBe('Ensure Vanilla 400g')
        ->and(ProductStockAdjustment::query()->count())->toBe(0);
});

test('saving other fields without a stock count leaves stock and the log alone', function () {
    [$business] = adjBusiness();
    [$product, $layer] = adjProductWithGrn($business, 65);

    app(ProductService::class)->update($product, ['name' => 'Renamed']);

    expect((float) $product->fresh()->stock_quantity)->toBe(65.0)
        ->and((float) $layer->fresh()->quantity_remaining)->toBe(65.0)
        ->and(ProductStockAdjustment::query()->count())->toBe(0);
});
