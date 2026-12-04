<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Business\Models\Business;
use Modules\Pos\Services\PosCatalogService;
use Modules\Pos\Services\SaleStockConsumptionService;
use Modules\Product\Models\Product;
use Modules\Product\Models\ProductCategory;
use Modules\Product\Models\ProductStockLayer;
use Modules\Product\Services\ProductAttributeService;
use Modules\Product\Services\ProductStockLayerService;
use Modules\Product\Services\ProductVariantService;

// Only the tables this feature touches: the full migration set has MySQL-only
// statements that SQLite (the test DB) can't run.
beforeEach(function () {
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
    foreach ($files as $file) {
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

function variantTestBusiness(bool $enabled = true): Business
{
    // Raw inserts: the models' events reach tables this test doesn't create.
    $userId = DB::table('users')->insertGetId([
        'name'     => 'Owner',
        'email'    => 'owner'.uniqid().'@example.test',
        'password' => 'x',
    ]);
    $id = DB::table('businesses')->insertGetId(['user_id' => $userId, 'name' => 'Shop', 'category' => 'retail']);
    $business = Business::findOrFail($id);
    $business->setSetting(ProductVariantService::SETTING_KEY, $enabled);

    return $business;
}

function variantTestProduct(Business $business, array $attrs = []): Product
{
    return Product::forceCreate(array_merge([
        'business_id'    => $business->id,
        'name'           => 'Polo T-Shirt',
        'sku'            => '123',
        'unit_price'     => 1500,
        'stock_quantity' => 0,
        'is_active'      => true,
    ], $attrs));
}

/** Color (Red, Blue) and Size (M, L) attributes. */
function variantTestAttributes(Business $business): array
{
    $service = app(ProductAttributeService::class);
    $color = $service->create($business, ['name' => 'Color', 'values' => [['name' => 'Red'], ['name' => 'Blue']]]);
    $size = $service->create($business, ['name' => 'Size', 'values' => [['name' => 'M'], ['name' => 'L']]]);

    return [
        'color' => $color,
        'size'  => $size,
        'red'   => $color->values->firstWhere('name', 'Red'),
        'blue'  => $color->values->firstWhere('name', 'Blue'),
        'm'     => $size->values->firstWhere('name', 'M'),
        'l'     => $size->values->firstWhere('name', 'L'),
    ];
}

test('the variant migrations roll back cleanly and keep existing products', function () {
    $business = variantTestBusiness();
    $existing = variantTestProduct($business, ['name' => 'Kettle', 'sku' => 'KET']);

    foreach ([
        '2026_12_01_100200_create_product_variant_values_table.php',
        '2026_12_01_100100_add_variant_columns_to_products_table.php',
        '2026_12_01_100000_create_product_attributes_table.php',
    ] as $file) {
        (require base_path('Modules/Product/database/migrations/'.$file))->down();
    }

    expect(\Illuminate\Support\Facades\Schema::hasColumn('products', 'parent_product_id'))->toBeFalse()
        ->and(\Illuminate\Support\Facades\Schema::hasTable('product_attributes'))->toBeFalse()
        ->and(DB::table('products')->where('id', $existing->id)->value('sku'))->toBe('KET');
});

test('codes are generated from names and stay unique', function () {
    $service = app(ProductAttributeService::class);

    expect($service->generateCode('Red'))->toBe('RED')
        ->and($service->generateCode('Blue'))->toBe('BLU')
        ->and($service->generateCode('M'))->toBe('M')
        ->and($service->generateCode('Extra Large'))->toBe('EL')
        ->and($service->generateCode('1 Gang'))->toBe('1G')
        ->and($service->generateCode('Blue', ['BLU']))->toBe('BLU2');
});

test('variants are created with SKU, name, opening stock batch and the main product categories', function () {
    $business = variantTestBusiness();
    $a = variantTestAttributes($business);
    $polo = variantTestProduct($business);
    $category = ProductCategory::forceCreate(['business_id' => $business->id, 'name' => 'Clothing', 'is_active' => true]);
    $polo->categories()->sync([$category->id]);

    $variants = app(ProductVariantService::class)->sync($business, $polo, [$a['color']->id, $a['size']->id], [
        ['value_ids' => [$a['red']->id, $a['m']->id], 'unit_price' => 1500, 'cost_price' => 900, 'opening_quantity' => 10],
        ['value_ids' => [$a['l']->id, $a['blue']->id], 'unit_price' => 1600],
    ]);

    $redM = $variants->firstWhere('variant_label', 'Red / M');
    $blueL = $variants->firstWhere('variant_label', 'Blue / L');

    expect($variants)->toHaveCount(2)
        ->and($redM->name)->toBe('Polo T-Shirt - Red / M')
        ->and($redM->sku)->toBe('123-RED-M')
        ->and($blueL->sku)->toBe('123-BLU-L') // values are ordered by attribute, not by input
        ->and((float) $redM->stock_quantity)->toBe(10.0)
        ->and($redM->categories()->pluck('product_categories.id')->all())->toBe([$category->id])
        ->and(ProductStockLayer::where('product_id', $redM->id)->value('batch_sku'))->toBe('123-RED-M-01');

    $polo->refresh();
    expect($polo->has_variants)->toBeTrue()
        ->and((float) $polo->stock_quantity)->toBe(0.0)
        ->and($polo->variant_attribute_ids)->toBe([$a['color']->id, $a['size']->id]);

    // Saving again updates the same rows (no duplicates) and keeps the SKU
    app(ProductVariantService::class)->sync($business, $polo, [$a['color']->id, $a['size']->id], [
        ['value_ids' => [$a['red']->id, $a['m']->id], 'unit_price' => 1550],
    ]);
    expect($polo->variants()->count())->toBe(2)
        ->and((float) $redM->fresh()->unit_price)->toBe(1550.0)
        ->and($redM->fresh()->sku)->toBe('123-RED-M');
});

test('older apps get the flat list, the desktop gets main products with variant stock', function () {
    $business = variantTestBusiness();
    $a = variantTestAttributes($business);
    $plain = variantTestProduct($business, ['name' => 'Adapter', 'sku' => 'ADP', 'stock_quantity' => 0]);
    $polo = variantTestProduct($business);
    app(ProductVariantService::class)->sync($business, $polo, [$a['color']->id], [
        ['value_ids' => [$a['red']->id], 'unit_price' => 1500, 'opening_quantity' => 4],
        ['value_ids' => [$a['blue']->id], 'unit_price' => 1800, 'opening_quantity' => 3],
    ]);

    $catalog = app(PosCatalogService::class);

    $flat = collect($catalog->productCardsForPos($business)['data']);
    expect($flat->pluck('name')->sort()->values()->all())
        ->toBe(['Adapter', 'Polo T-Shirt - Blue', 'Polo T-Shirt - Red']);

    $grouped = collect($catalog->productCardsForPos($business, variantMode: PosCatalogService::VARIANTS_GROUP)['data'])->keyBy('name');
    expect($grouped->keys()->sort()->values()->all())->toBe(['Adapter', 'Polo T-Shirt'])
        ->and($grouped['Polo T-Shirt']['has_variants'])->toBeTrue()
        ->and($grouped['Polo T-Shirt']['variant_count'])->toBe(2)
        ->and($grouped['Polo T-Shirt']['stock_quantity'])->toBe(7.0)
        ->and($grouped['Polo T-Shirt']['price_min'])->toBe(1500.0)
        ->and($grouped['Polo T-Shirt']['price_max'])->toBe(1800.0)
        ->and($grouped['Adapter']['has_variants'])->toBeFalse();

    // A variant's SKU / name finds its main product in grouped search
    $found = collect($catalog->productCardsForPos($business, '123-BLU', variantMode: PosCatalogService::VARIANTS_GROUP)['data']);
    expect($found->pluck('name')->all())->toBe(['Polo T-Shirt']);

    // In-stock filter uses the variants' stock for the main product
    $inStock = collect($catalog->productCardsForPos($business, stockStatus: 'in_stock', variantMode: PosCatalogService::VARIANTS_GROUP)['data']);
    expect($inStock->pluck('name')->all())->toBe(['Polo T-Shirt']);

    $children = collect($catalog->productCardsForPos($business, parentId: $polo->id)['data']);
    expect($children->pluck('variant_label')->sort()->values()->all())->toBe(['Blue', 'Red']);
});

test('variant SKUs never clash with another product or a batch barcode', function () {
    $business = variantTestBusiness();
    $a = variantTestAttributes($business);
    variantTestProduct($business, ['name' => 'Other', 'sku' => '123-RED']);
    $polo = variantTestProduct($business);

    expect(fn () => app(ProductVariantService::class)->sync($business, $polo, [$a['color']->id], [
        ['value_ids' => [$a['red']->id], 'unit_price' => 1500],
    ]))->toThrow(ValidationException::class);

    // Batch barcode of another product
    $other = variantTestProduct($business, ['name' => 'Cap', 'sku' => 'CAP']);
    ProductStockLayer::forceCreate([
        'business_id' => $business->id, 'product_id' => $other->id, 'batch_sku' => '123-BLU',
        'quantity_received' => 1, 'quantity_remaining' => 1, 'unit_cost' => 1,
    ]);
    expect(fn () => app(ProductVariantService::class)->sync($business, $polo, [$a['color']->id], [
        ['value_ids' => [$a['blue']->id], 'unit_price' => 1500],
    ]))->toThrow(ValidationException::class);

    expect($polo->fresh()->has_variants)->toBeFalse()
        ->and(Product::where('parent_product_id', $polo->id)->count())->toBe(0);
});

test('a product that still has stock cannot be turned into a main product', function () {
    $business = variantTestBusiness();
    $a = variantTestAttributes($business);
    $polo = variantTestProduct($business);
    app(ProductStockLayerService::class)->createManualLayer($business, $polo, 5, 100, 150);

    expect(fn () => app(ProductVariantService::class)->sync($business, $polo, [$a['color']->id], [
        ['value_ids' => [$a['red']->id], 'unit_price' => 1500],
    ]))->toThrow(ValidationException::class, 'still has stock');
});

test('variants are refused while the setting is off', function () {
    $business = variantTestBusiness(false);
    $a = variantTestAttributes($business);
    $polo = variantTestProduct($business);

    expect(fn () => app(ProductVariantService::class)->sync($business, $polo, [$a['color']->id], [
        ['value_ids' => [$a['red']->id], 'unit_price' => 1500],
    ]))->toThrow(ValidationException::class, 'turned off');
});

test('a main product never takes stock and cannot be sold', function () {
    $business = variantTestBusiness();
    $a = variantTestAttributes($business);
    $polo = variantTestProduct($business);
    app(ProductVariantService::class)->sync($business, $polo, [$a['color']->id], [
        ['value_ids' => [$a['red']->id], 'unit_price' => 1500, 'opening_quantity' => 2],
    ]);
    $polo->refresh();

    expect(fn () => app(ProductStockLayerService::class)->createManualLayer($business, $polo, 5, 100, 150))
        ->toThrow(ValidationException::class);
    expect(fn () => app(SaleStockConsumptionService::class)->consumeFifo($polo, 1))
        ->toThrow(ValidationException::class, 'Choose a variant');

    // The variant itself sells normally from its batch
    $red = $polo->variants()->first();
    $allocations = app(SaleStockConsumptionService::class)->consumeFifo($red, 1);
    expect($allocations)->toHaveCount(1)
        ->and((float) $red->fresh()->stock_quantity)->toBe(1.0);
});

test('deleting is refused when it would remove history', function () {
    $business = variantTestBusiness();
    $a = variantTestAttributes($business);
    $polo = variantTestProduct($business);
    $service = app(ProductVariantService::class);
    $service->sync($business, $polo, [$a['color']->id], [
        ['value_ids' => [$a['red']->id], 'unit_price' => 1500, 'opening_quantity' => 2],
        ['value_ids' => [$a['blue']->id], 'unit_price' => 1500],
    ]);

    $red = $polo->variants()->where('variant_label', 'Red')->first();
    $blue = $polo->variants()->where('variant_label', 'Blue')->first();

    expect(fn () => $service->deleteVariant($red))->toThrow(ValidationException::class);

    $service->deleteVariant($blue);
    expect(Product::find($blue->id))->toBeNull()
        ->and($polo->fresh()->has_variants)->toBeTrue();

    // The database itself refuses to delete a main product that has variants
    expect(fn () => $polo->delete())->toThrow(\Illuminate\Database\QueryException::class);
});

test('a value used by a variant keeps its code and cannot be removed', function () {
    $business = variantTestBusiness();
    $a = variantTestAttributes($business);
    $polo = variantTestProduct($business);
    app(ProductVariantService::class)->sync($business, $polo, [$a['color']->id], [
        ['value_ids' => [$a['red']->id], 'unit_price' => 1500],
    ]);
    $service = app(ProductAttributeService::class);

    // Renaming is fine, changing the code is not
    $service->update($business, $a['color'], ['values' => [
        ['id' => $a['red']->id, 'name' => 'Maroon'],
        ['id' => $a['blue']->id, 'name' => 'Blue'],
    ]]);
    expect($a['red']->fresh()->name)->toBe('Maroon')->and($a['red']->fresh()->code)->toBe('RED');

    expect(fn () => $service->update($business, $a['color'], ['values' => [
        ['id' => $a['red']->id, 'name' => 'Maroon', 'code' => 'MAR'],
        ['id' => $a['blue']->id, 'name' => 'Blue'],
    ]]))->toThrow(ValidationException::class);

    expect(fn () => $service->update($business, $a['color'], ['values' => [
        ['id' => $a['blue']->id, 'name' => 'Blue'],
    ]]))->toThrow(ValidationException::class);

    expect(fn () => $service->delete($a['color']))->toThrow(ValidationException::class);
});

test('each variant keeps its own loyalty prices', function () {
    $business = variantTestBusiness();
    $a = variantTestAttributes($business);
    $polo = variantTestProduct($business, ['loyalty_redeemable' => true]);
    $service = app(ProductVariantService::class);

    $variants = $service->sync($business, $polo, [$a['color']->id], [
        ['value_ids' => [$a['red']->id], 'unit_price' => 1500, 'loyalty_price' => 1400, 'loyalty_wholesale_price' => 1300],
        ['value_ids' => [$a['blue']->id], 'unit_price' => 1800, 'loyalty_price' => null],
    ]);
    $red = $variants->firstWhere('variant_label', 'Red');
    $blue = $variants->firstWhere('variant_label', 'Blue');

    expect((float) $red->loyalty_price)->toBe(1400.0)
        ->and((float) $red->loyalty_wholesale_price)->toBe(1300.0)
        ->and($blue->loyalty_price)->toBeNull()
        ->and($service->formatVariant($red)['loyalty_price'])->toBe(1400.0);

    // A save that does not send loyalty prices (older app) leaves them alone
    $service->sync($business, $polo, [$a['color']->id], [
        ['value_ids' => [$a['red']->id], 'unit_price' => 1550],
    ]);
    expect((float) $red->fresh()->loyalty_price)->toBe(1400.0);

    // The POS card of the variant carries its loyalty price
    $card = collect(app(PosCatalogService::class)->productCardsForPos($business)['data'])->firstWhere('id', $red->id);
    expect($card['loyalty_price'])->toBe(1400.0);
});

test('variant loyalty prices are dropped when the main product charges no loyalty price', function (array $parent) {
    $business = variantTestBusiness();
    $a = variantTestAttributes($business);
    $polo = variantTestProduct($business, $parent);

    $variants = app(ProductVariantService::class)->sync($business, $polo, [$a['color']->id], [
        ['value_ids' => [$a['red']->id], 'unit_price' => 1500, 'loyalty_price' => 1400],
    ]);

    expect($variants->first()->loyalty_price)->toBeNull();
})->with([
    'loyalty off'  => [['loyalty_redeemable' => false]],
    'free offer'   => [['loyalty_redeemable' => true, 'loyalty_offer_type' => 'free']],
    'not for sale' => [['loyalty_redeemable' => true, 'loyalty_offer_type' => 'not_for_sale']],
]);

test('turning loyalty off on the main product clears its variants loyalty prices', function () {
    $business = variantTestBusiness();
    $a = variantTestAttributes($business);
    $polo = variantTestProduct($business, ['loyalty_redeemable' => true]);
    $service = app(ProductVariantService::class);
    $red = $service->sync($business, $polo, [$a['color']->id], [
        ['value_ids' => [$a['red']->id], 'unit_price' => 1500, 'loyalty_price' => 1400],
    ])->first();

    $polo->refresh()->forceFill(['loyalty_redeemable' => false])->save();
    $service->propagateFromParent($polo);

    expect($red->fresh()->loyalty_price)->toBeNull()
        ->and($red->fresh()->loyalty_redeemable)->toBeFalse();
});

test('a negative variant loyalty price is rejected', function () {
    $business = variantTestBusiness();
    $a = variantTestAttributes($business);
    $polo = variantTestProduct($business, ['loyalty_redeemable' => true]);

    app(ProductVariantService::class)->sync($business, $polo, [$a['color']->id], [
        ['value_ids' => [$a['red']->id], 'unit_price' => 1500, 'loyalty_price' => -5],
    ]);
})->throws(ValidationException::class);
