<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Business\Models\Business;
use Modules\Product\Models\Product;
use Modules\Product\Models\ProductStockLayer;
use Modules\Product\Services\ProductService;

// Builds only the tables a product save and the stock-batch reconcile touch.
beforeEach(function () {
    Schema::create('businesses', function (Blueprint $t) {
        $t->id();
        $t->string('name')->nullable();
        $t->timestamps();
    });
    Schema::create('products', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->unsignedBigInteger('branch_id')->nullable();
        $t->string('name');
        $t->string('sku')->nullable();
        $t->decimal('unit_price', 12, 2)->nullable();
        $t->decimal('cost_price', 12, 2)->nullable();
        $t->decimal('stock_quantity', 12, 3)->default(0);
        $t->boolean('is_active')->default(true);
        $t->boolean('is_bundle')->default(false);
        $t->boolean('is_dynamic_pricing')->default(false);
        $t->boolean('dynamic_price_qty_linked')->default(false);
        $t->unsignedBigInteger('product_unit_id')->nullable();
        $t->unsignedBigInteger('file_manager_file_id')->nullable();
        $t->timestamps();
    });
    Schema::create('product_stock_layers', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->unsignedBigInteger('branch_id')->nullable();
        $t->unsignedBigInteger('product_id');
        $t->unsignedBigInteger('goods_receive_note_item_id')->nullable();
        $t->unsignedBigInteger('stock_transfer_line_id')->nullable();
        $t->decimal('quantity_received', 12, 3)->default(0);
        $t->decimal('quantity_remaining', 12, 3)->default(0);
        $t->decimal('unit_cost', 12, 2)->default(0);
        $t->decimal('selling_unit_price', 12, 2)->nullable();
        $t->string('batch_sku')->nullable();
        $t->date('received_at')->nullable();
        $t->timestamps();
    });
    Schema::create('goods_receive_note_items', function (Blueprint $t) {
        $t->id();
        $t->decimal('selling_unit_price', 12, 2)->nullable();
        $t->timestamps();
    });
    Schema::create('product_categories', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('parent_id')->nullable();
        $t->integer('sort_order')->default(0);
        $t->string('name');
    });
    Schema::create('product_brands', function (Blueprint $t) {
        $t->id();
        $t->string('name');
    });
    Schema::create('product_images', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('product_id');
        $t->integer('sort_order')->default(0);
    });
    Schema::create('product_bundle_items', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('bundle_product_id');
        $t->integer('sort_order')->default(0);
    });
    Schema::create('product_product_category', function (Blueprint $t) {
        $t->unsignedBigInteger('product_id');
        $t->unsignedBigInteger('product_category_id');
        $t->timestamps();
    });
    Schema::create('product_product_brand', function (Blueprint $t) {
        $t->unsignedBigInteger('product_id');
        $t->unsignedBigInteger('product_brand_id');
        $t->timestamps();
    });

    Schema::create('product_stock_adjustments', function (Blueprint $t) {
        $t->id();
        $t->unsignedBigInteger('business_id');
        $t->unsignedBigInteger('product_id');
        $t->unsignedBigInteger('branch_id')->nullable();
        $t->unsignedBigInteger('user_id')->nullable();
        $t->string('source', 20)->default('product_edit');
        $t->unsignedBigInteger('stock_audit_id')->nullable();
        $t->decimal('quantity_before', 14, 3);
        $t->decimal('quantity_after', 14, 3);
        $t->decimal('quantity_change', 14, 3);
        $t->string('reason', 255)->nullable();
        $t->json('layer_changes')->nullable();
        $t->timestamps();
    });

    DB::table('businesses')->insert(['id' => 84, 'name' => 'Shop']);
});

function stockProduct(float $stock): Product
{
    return Product::query()->forceCreate(['business_id' => 84, 'name' => 'Coolant 4L', 'unit_price' => 2150, 'stock_quantity' => $stock])->fresh();
}

function stockBatch(Product $product, float $remaining, string $receivedAt = '2026-10-28', ?int $grnItemId = null): ProductStockLayer
{
    return ProductStockLayer::query()->forceCreate([
        'business_id' => 84,
        'product_id' => $product->id,
        'goods_receive_note_item_id' => $grnItemId,
        'quantity_received' => $remaining,
        'quantity_remaining' => $remaining,
        'selling_unit_price' => 2150,
        'received_at' => $receivedAt,
    ]);
}

function sellableQty(Product $product): float
{
    return (float) ProductStockLayer::query()->where('product_id', $product->id)->sum('quantity_remaining');
}

test('raising stock on a product with GRN batches adds a batch for the difference', function () {
    $product = stockProduct(4);
    $grnItemId = DB::table('goods_receive_note_items')->insertGetId(['selling_unit_price' => 2150]);
    stockBatch($product, 4, '2026-10-28', $grnItemId);

    app(ProductService::class)->update($product, ['stock_quantity' => 500]);

    expect((float) $product->fresh()->stock_quantity)->toBe(500.0)
        ->and(sellableQty($product))->toBe(500.0)
        ->and(ProductStockLayer::query()->where('product_id', $product->id)->count())->toBe(2)
        ->and((float) ProductStockLayer::query()->latest('id')->value('selling_unit_price'))->toBe(2150.0);
});

test('lowering stock draws the difference from the oldest batches first', function () {
    $product = stockProduct(30);
    $old = stockBatch($product, 10, '2026-10-01');
    $new = stockBatch($product, 20, '2026-10-20');

    app(ProductService::class)->update($product, ['stock_quantity' => 15]);

    expect((float) $old->fresh()->quantity_remaining)->toBe(0.0)
        ->and((float) $new->fresh()->quantity_remaining)->toBe(15.0)
        ->and(sellableQty($product))->toBe(15.0);
});

test('lowering stock corrects the opening batch count instead of showing it partly used', function () {
    $product = stockProduct(30);
    $opening = stockBatch($product, 30);

    app(ProductService::class)->update($product, ['stock_quantity' => 20]);

    $opening->refresh();
    expect((float) $opening->quantity_remaining)->toBe(20.0)
        ->and((float) $opening->quantity_received)->toBe(20.0);
});

test('lowering stock leaves the received count of a GRN batch alone', function () {
    $product = stockProduct(30);
    $grnItemId = DB::table('goods_receive_note_items')->insertGetId(['selling_unit_price' => 2150]);
    $grn = stockBatch($product, 30, '2026-10-28', $grnItemId);

    app(ProductService::class)->update($product, ['stock_quantity' => 20]);

    $grn->refresh();
    expect((float) $grn->quantity_remaining)->toBe(20.0)
        ->and((float) $grn->quantity_received)->toBe(30.0);
});

test('raising stock grows the opening batch on the same price', function () {
    $product = stockProduct(20);
    $opening = stockBatch($product, 20);

    app(ProductService::class)->update($product, ['stock_quantity' => 30]);

    $opening->refresh();
    expect(ProductStockLayer::query()->where('product_id', $product->id)->count())->toBe(1)
        ->and((float) $opening->quantity_remaining)->toBe(30.0)
        ->and((float) $opening->quantity_received)->toBe(30.0);
});

test('raising stock adds a new batch when the opening batch is on another price', function () {
    $product = stockProduct(20);
    $opening = stockBatch($product, 20);
    $opening->forceFill(['selling_unit_price' => 1999])->save();

    app(ProductService::class)->update($product, ['stock_quantity' => 30]);

    expect(ProductStockLayer::query()->where('product_id', $product->id)->count())->toBe(2)
        ->and((float) $opening->fresh()->quantity_received)->toBe(20.0)
        ->and(sellableQty($product))->toBe(30.0);
});

test('with stock per branch, raising stock adds to that branch and moves the total by the difference', function () {
    $product = stockProduct(50); // 0 left in branch 7, 50 in branch 9
    $sold = stockBatch($product, 0);
    $sold->forceFill(['branch_id' => 7, 'quantity_received' => 200, 'unit_cost' => 0])->save();
    stockBatch($product, 50)->forceFill(['branch_id' => 9])->save();
    $product->forceFill(['cost_price' => 200])->save();

    app(ProductService::class)->update($product, ['stock_quantity' => 100], 7);

    $branch7 = ProductStockLayer::query()->where('product_id', $product->id)->where('branch_id', 7);
    expect((float) $branch7->sum('quantity_remaining'))->toBe(100.0)
        ->and(ProductStockLayer::query()->whereNull('branch_id')->count())->toBe(0)
        ->and((float) $product->fresh()->stock_quantity)->toBe(150.0);
});

test('with stock per branch, lowering stock only draws from that branch', function () {
    $product = stockProduct(80);
    $mine = stockBatch($product, 30);
    $mine->forceFill(['branch_id' => 7])->save();
    $other = stockBatch($product, 50);
    $other->forceFill(['branch_id' => 9])->save();

    app(ProductService::class)->update($product, ['stock_quantity' => 10], 7);

    expect((float) $mine->fresh()->quantity_remaining)->toBe(10.0)
        ->and((float) $other->fresh()->quantity_remaining)->toBe(50.0)
        ->and((float) $product->fresh()->stock_quantity)->toBe(60.0);
});

test('a product without batches is left without batches', function () {
    $product = stockProduct(4);

    app(ProductService::class)->update($product, ['stock_quantity' => 500]);

    expect((float) $product->fresh()->stock_quantity)->toBe(500.0)
        ->and(ProductStockLayer::query()->count())->toBe(0);
});

test('saving without changing stock leaves batches alone', function () {
    $product = stockProduct(500);
    stockBatch($product, 4);

    app(ProductService::class)->update($product, ['name' => 'Coolant 4L (blue)']);

    expect(sellableQty($product))->toBe(4.0);
});
