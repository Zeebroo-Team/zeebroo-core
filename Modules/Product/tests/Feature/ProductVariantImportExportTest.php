<?php

use Illuminate\Support\Facades\DB;
use Modules\Business\Models\Business;
use Modules\Pos\Services\PosProductExportService;
use Modules\Pos\Services\PosProductImportService;
use Modules\Product\Models\Product;
use Modules\Product\Models\ProductAttribute;
use Modules\Product\Models\ProductStockLayer;
use Modules\Product\Services\ProductAttributeService;
use Modules\Product\Services\ProductStockLayerService;
use Modules\Product\Services\ProductVariantService;

// Phase 2: CSV export / import of product variants.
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
            continue;
        }
        (require $file)->up();
    }
});

function ieBusiness(bool $variantsOn = true): Business
{
    $userId = DB::table('users')->insertGetId([
        'name' => 'Owner', 'email' => 'owner'.uniqid().'@example.test', 'password' => 'x',
    ]);
    $id = DB::table('businesses')->insertGetId(['user_id' => $userId, 'name' => 'Shop', 'category' => 'retail']);
    $business = Business::findOrFail($id);
    $business->setSetting(ProductVariantService::SETTING_KEY, $variantsOn);

    return $business;
}

function ieImport(Business $business, array $rows, array $branchIds = []): array
{
    return app(PosProductImportService::class)->import($business, $rows, $branchIds);
}

/** The export rows turned into import rows the way the desktop does it (export labels -> import keys). */
function ieExportAsImportRows(Business $business): array
{
    $rows = app(PosProductExportService::class)->rows($business, [], 1, 1000)['data'];

    return array_map(fn ($r) => array_filter([
        'name'            => $r['name'],
        'sku'             => $r['sku'],
        'unit_price'      => $r['selling_price'] ?? 0,
        'wholesale_price' => $r['wholesale_price'],
        'stock_quantity'  => $r['stock_quantity'],
        'category'        => $r['category'] ?: null,
        'description'     => $r['description'],
        'parent_sku'      => $r['parent_sku'],
        'variant_label'   => $r['variant_label'],
        'variant_options' => $r['variant_options'],
    ], fn ($v) => $v !== null), $rows);
}

function ieSnapshot(Business $business): array
{
    return Product::query()->where('business_id', $business->id)->orderBy('sku')->get()
        ->map(fn (Product $p) => [
            'name'      => $p->name,
            'sku'       => $p->sku,
            'price'     => (float) $p->unit_price,
            'stock'     => (float) $p->stock_quantity,
            'main'      => (bool) $p->has_variants,
            'parent'    => $p->parent?->sku,
            'label'     => $p->variant_label,
            // Batch number suffix (-01) follows the existing batch counter (not per
            // business), so only the barcode stem is compared.
            'batches'   => ProductStockLayer::where('product_id', $p->id)->pluck('batch_sku')
                ->map(fn ($b) => preg_replace('/-\d+$/', '', (string) $b))->all(),
        ])->all();
}

$variantRows = [
    ['name' => 'Polo T-Shirt', 'sku' => 'POLO', 'unit_price' => 1500, 'stock_quantity' => 0, 'category' => 'Clothing'],
    ['name' => 'Polo T-Shirt - Red / M', 'sku' => '', 'unit_price' => 1500, 'stock_quantity' => 10, 'parent_sku' => 'POLO', 'variant_options' => 'Color=Red;Size=M'],
    ['name' => 'Polo T-Shirt - Red / L', 'unit_price' => 1600, 'stock_quantity' => 4, 'parent_sku' => 'POLO', 'variant_options' => 'color=Red; size=L'],
    ['name' => 'Polo T-Shirt - Navy Blue / M', 'sku' => 'POLO-NB-M', 'unit_price' => 1500, 'parent_sku' => 'polo', 'variant_options' => 'Color=Navy Blue;Size=M'],
];

test('an import without variant columns behaves exactly as before', function () {
    $business = ieBusiness();
    \Modules\Product\Models\Product::forceCreate(['business_id' => $business->id, 'name' => 'Old', 'sku' => 'DUP', 'unit_price' => 1, 'is_active' => true]);

    $result = ieImport($business, [
        ['name' => 'Kettle', 'sku' => 'KET', 'unit_price' => 2500, 'stock_quantity' => 3, 'category' => 'Kitchen', 'brand' => 'Acme', 'wholesale_price' => 2000],
        ['name' => 'Duplicate', 'sku' => 'DUP', 'unit_price' => 10],
        ['name' => 'Mug', 'unit_price' => 300],
    ]);

    expect($result)->toBe([
        'imported' => 2,
        'skipped'  => 1,
        'errors'   => [['row' => 2, 'name' => 'Duplicate', 'message' => 'This SKU is already used by another product.']],
    ]);

    $kettle = Product::where('sku', 'KET')->first();
    expect((float) $kettle->stock_quantity)->toBe(3.0)
        ->and((float) $kettle->wholesale_price)->toBe(2000.0)
        ->and($kettle->categories()->pluck('name')->all())->toBe(['Kitchen'])
        ->and($kettle->brands()->pluck('name')->all())->toBe(['Acme'])
        ->and($kettle->parent_product_id)->toBeNull()
        ->and($kettle->has_variants)->toBeFalse()
        ->and(ProductAttribute::count())->toBe(0);
});

test('variant rows create the main product and its variants through sync', function () use ($variantRows) {
    $business = ieBusiness();
    // An attribute already in the library is matched case-insensitively
    app(ProductAttributeService::class)->create($business, ['name' => 'COLOR', 'values' => [['name' => 'red', 'code' => 'RD']]]);

    $result = ieImport($business, $variantRows);
    expect($result)->toBe(['imported' => 4, 'skipped' => 0, 'errors' => []]);

    $polo = Product::where('sku', 'POLO')->first();
    $variants = $polo->variants()->get()->keyBy('variant_label');
    expect($polo->has_variants)->toBeTrue()
        ->and((float) $polo->stock_quantity)->toBe(0.0)
        ->and($variants->keys()->sort()->values()->all())->toBe(['Navy Blue / M', 'red / L', 'red / M'])
        ->and($variants['red / M']->sku)->toBe('POLO-RD-M')
        ->and($variants['red / M']->name)->toBe('Polo T-Shirt - red / M')
        ->and((float) $variants['red / M']->stock_quantity)->toBe(10.0)
        ->and(ProductStockLayer::where('product_id', $variants['red / M']->id)->value('batch_sku'))->toBe('POLO-RD-M-01')
        ->and((float) $variants['red / L']->unit_price)->toBe(1600.0)
        ->and($variants['Navy Blue / M']->sku)->toBe('POLO-NB-M')
        ->and($variants['red / M']->categories()->pluck('name')->all())->toBe(['Clothing'])
        ->and(ProductAttribute::count())->toBe(2)
        ->and(ProductAttribute::where('name', 'Size')->first()->values()->pluck('code')->sort()->values()->all())->toBe(['L', 'M']);

    // Importing the same file again updates the same variants, never duplicates them
    $again = ieImport($business, $variantRows);
    expect($again['errors'])->toBe([])
        ->and($polo->variants()->count())->toBe(3)
        ->and((float) $variants['red / M']->fresh()->stock_quantity)->toBe(10.0); // stock only for new variants
});

test('re-importing an export creates identical variants', function () {
    $source = ieBusiness();
    $color = app(ProductAttributeService::class)->create($source, ['name' => 'Color', 'values' => [['name' => 'Red'], ['name' => 'Blue']]]);
    $size = app(ProductAttributeService::class)->create($source, ['name' => 'Size', 'values' => [['name' => 'M'], ['name' => 'L']]]);
    $polo = Product::forceCreate(['business_id' => $source->id, 'name' => 'Polo T-Shirt', 'sku' => '123', 'unit_price' => 1500, 'is_active' => true]);
    app(ProductVariantService::class)->sync($source, $polo, [$size->id, $color->id], [
        ['value_ids' => [$color->values[0]->id, $size->values[0]->id], 'unit_price' => 1500, 'opening_quantity' => 5],
        ['value_ids' => [$color->values[1]->id, $size->values[1]->id], 'unit_price' => 1700, 'opening_quantity' => 2],
    ]);
    $cap = Product::forceCreate(['business_id' => $source->id, 'name' => 'Cap', 'sku' => 'CAP', 'unit_price' => 300, 'is_active' => true]);
    app(ProductStockLayerService::class)->createManualLayer($source, $cap, 7, 100, 300);

    $rows = ieExportAsImportRows($source);
    $byName = collect($rows)->keyBy('name');
    expect($byName['Polo T-Shirt - M / Red']['variant_options'])->toBe('Size=M;Color=Red') // attribute order kept
        ->and($byName['Polo T-Shirt - M / Red']['parent_sku'])->toBe('123')
        ->and($byName['Polo T-Shirt'])->not->toHaveKey('parent_sku');

    $target = ieBusiness();
    $result = ieImport($target, $rows);
    expect($result['errors'])->toBe([])
        ->and($result['imported'])->toBe(4)
        ->and(ieSnapshot($target))->toBe(ieSnapshot($source));
});

test('variant rows are skipped with a clear error while variants are turned off', function () use ($variantRows) {
    $business = ieBusiness(false);
    $result = ieImport($business, [...$variantRows, ['name' => 'Mug', 'unit_price' => 300]]);

    expect($result['imported'])->toBe(1)
        ->and($result['skipped'])->toBe(4)
        ->and($result['errors'][0]['message'])->toContain('turned off')
        ->and(Product::where('sku', 'POLO')->exists())->toBeFalse()
        ->and(Product::where('name', 'Mug')->exists())->toBeTrue();
});

test('a main product that still has stock cannot get variants by import', function () {
    $business = ieBusiness();
    $polo = Product::forceCreate(['business_id' => $business->id, 'name' => 'Polo', 'sku' => 'POLO', 'unit_price' => 1500, 'is_active' => true]);
    app(ProductStockLayerService::class)->createManualLayer($business, $polo, 3, 100, 1500);

    $result = ieImport($business, [
        ['name' => 'Polo - Red', 'unit_price' => 1500, 'parent_sku' => 'POLO', 'variant_options' => 'Color=Red'],
    ]);
    expect($result['imported'])->toBe(0)
        ->and($result['errors'][0]['message'])->toContain('still has stock')
        ->and($polo->fresh()->has_variants)->toBeFalse()
        ->and(ProductAttribute::count())->toBe(0); // rolled back, nothing left behind

    // A main row in the file with stock is refused too
    $file = ieImport($business, [
        ['name' => 'Hat', 'sku' => 'HAT', 'unit_price' => 100, 'stock_quantity' => 5],
        ['name' => 'Hat - Red', 'unit_price' => 100, 'parent_sku' => 'HAT', 'variant_options' => 'Color=Red'],
    ]);
    expect($file['errors'][0]['row'])->toBe(1)
        ->and($file['errors'][0]['message'])->toContain('holds no stock')
        ->and(Product::where('sku', 'HAT')->exists())->toBeFalse();
});

test('a variant SKU clash rejects the whole product and leaves nothing behind', function () use ($variantRows) {
    $business = ieBusiness();
    Product::forceCreate(['business_id' => $business->id, 'name' => 'Other', 'sku' => 'POLO-NB-M', 'unit_price' => 1, 'is_active' => true]);

    $result = ieImport($business, $variantRows);
    $errors = collect($result['errors'])->keyBy('row');

    expect($result['imported'])->toBe(0)
        ->and($result['skipped'])->toBe(4)
        ->and($errors[4]['message'])->toContain('already used')
        ->and($errors[2]['message'])->toContain('another row of this product')
        ->and(Product::where('sku', 'POLO')->exists())->toBeFalse()
        ->and(Product::whereNotNull('parent_product_id')->count())->toBe(0)
        ->and(ProductAttribute::count())->toBe(0);
});

test('bad option text and a missing main product are reported per row', function () {
    $business = ieBusiness();
    $result = ieImport($business, [
        ['name' => 'A', 'unit_price' => 1, 'parent_sku' => 'NOPE', 'variant_options' => 'Color=Red'],
        ['name' => 'B', 'unit_price' => 1, 'parent_sku' => 'X', 'variant_options' => 'Red'],
        ['name' => 'X', 'sku' => 'X', 'unit_price' => 1],
        ['name' => 'C', 'unit_price' => 1, 'parent_sku' => 'Y', 'variant_options' => 'A=1;B=2;C=3;D=4;E=5;F=6'],
        ['name' => 'Y', 'sku' => 'Y', 'unit_price' => 1],
    ]);
    $errors = collect($result['errors'])->keyBy('row');

    expect($result['imported'])->toBe(0)
        ->and($errors[1]['message'])->toContain('was not found')
        ->and($errors[2]['message'])->toContain('Name=Value')
        ->and($errors[3]['message'])->toContain('another row of this product')
        ->and($errors[4]['message'])->toContain('at most 5')
        ->and(Product::count())->toBe(0);
});

test('an optional cost price is saved on plain products and variants', function () {
    $business = ieBusiness();
    $result = ieImport($business, [
        ['name' => 'Kettle', 'sku' => 'KET', 'unit_price' => 2500, 'cost_price' => 1800, 'stock_quantity' => 2],
        ['name' => 'Mug', 'sku' => 'MUG', 'unit_price' => 300, 'cost_price' => ''],
        ['name' => 'Polo', 'sku' => 'POLO', 'unit_price' => 3000, 'stock_quantity' => 0],
        ['name' => 'Polo - Red / S', 'unit_price' => 3000, 'cost_price' => 2000, 'stock_quantity' => 5, 'parent_sku' => 'POLO', 'variant_options' => 'Color=Red;Size=S'],
        ['name' => 'Polo - Red / M', 'unit_price' => 3100, 'stock_quantity' => 5, 'parent_sku' => 'POLO', 'variant_options' => 'Color=Red;Size=M'],
    ]);

    expect($result['skipped'])->toBe(0)
        ->and((float) Product::where('sku', 'KET')->value('cost_price'))->toBe(1800.0)
        ->and(Product::where('sku', 'MUG')->value('cost_price'))->toBeNull()
        ->and((float) ProductStockLayer::where('product_id', Product::where('sku', 'KET')->value('id'))->value('unit_cost'))->toBe(1800.0);

    $variants = Product::whereNotNull('parent_product_id')->orderBy('unit_price')->get();
    expect((float) $variants[0]->cost_price)->toBe(2000.0)
        ->and($variants[1]->cost_price)->toBeNull();
});

test('the rows the "Products with variants" tab sends import as one product with variants', function () {
    $business = ieBusiness();
    // What the desktop builds from: product_name,product_sku,Color,Size,sku,cost,price,stock
    $result = ieImport($business, [
        ['name' => 'Polo T-Shirt', 'sku' => 'PLO-67677', 'unit_price' => 3000, 'stock_quantity' => 0, 'category' => 'Clothing', 'brand' => 'Acme'],
        ['name' => 'Polo T-Shirt - Red / S', 'unit_price' => 3000, 'cost_price' => 2000, 'wholesale_price' => 2500, 'stock_quantity' => 10, 'parent_sku' => 'PLO-67677', 'variant_options' => 'Color=Red;Size=S'],
        ['name' => 'Polo T-Shirt - Red / M', 'unit_price' => 3100, 'cost_price' => 2100, 'stock_quantity' => 10, 'parent_sku' => 'PLO-67677', 'variant_options' => 'Color=Red;Size=M'],
        ['name' => 'Polo T-Shirt - Blue / S', 'sku' => 'PLO-67677-BLU-S', 'unit_price' => 3200, 'stock_quantity' => 8, 'parent_sku' => 'PLO-67677', 'variant_options' => 'Color=Blue;Size=S'],
    ]);

    expect($result)->toBe(['imported' => 4, 'skipped' => 0, 'errors' => []]);

    $main = Product::where('sku', 'PLO-67677')->first();
    $variants = Product::where('parent_product_id', $main->id)->orderBy('unit_price')->get();
    expect($main->has_variants)->toBeTrue()
        ->and($variants)->toHaveCount(3)
        ->and($variants[0]->sku)->toStartWith('PLO-67677-')
        ->and((float) $variants[0]->cost_price)->toBe(2000.0)
        ->and((float) $variants[0]->stock_quantity)->toBe(10.0)
        ->and($variants[2]->sku)->toBe('PLO-67677-BLU-S')
        ->and($variants[2]->cost_price)->toBeNull();
});

test('a product with 5 options imports, next to a normal product in the same file', function () {
    $business = ieBusiness();
    $opts = 'Processor=Core i5;RAM=8GB;Storage=512GB SSD;Screen=FHD;Color=Silver';
    $result = ieImport($business, [
        ['name' => 'ProBook 15', 'sku' => 'LAP-2001', 'unit_price' => 195000, 'stock_quantity' => 0],
        ['name' => 'ProBook 15 - a', 'unit_price' => 195000, 'stock_quantity' => 3, 'parent_sku' => 'LAP-2001', 'variant_options' => $opts],
        ['name' => 'ProBook 15 - b', 'unit_price' => 212000, 'stock_quantity' => 2, 'parent_sku' => 'LAP-2001', 'variant_options' => str_replace('8GB', '16GB', $opts)],
        ['name' => 'USB-C Charger', 'sku' => 'ACC-4001', 'unit_price' => 3500, 'stock_quantity' => 30],
    ]);

    $main = Product::where('sku', 'LAP-2001')->first();
    expect($result)->toBe(['imported' => 4, 'skipped' => 0, 'errors' => []])
        ->and($main->has_variants)->toBeTrue()
        ->and(Product::where('parent_product_id', $main->id)->count())->toBe(2)
        ->and(Product::where('sku', 'ACC-4001')->whereNull('parent_product_id')->exists())->toBeTrue();
});

test('the import preview check lists existing SKUs with their variant options', function () {
    $business = ieBusiness();
    ieImport($business, [
        ['name' => 'Tee', 'sku' => 'TEE', 'unit_price' => 100, 'stock_quantity' => 0],
        ['name' => 'Tee - Red / S', 'unit_price' => 100, 'stock_quantity' => 2, 'parent_sku' => 'TEE', 'variant_options' => 'Color=Red;Size=S'],
        ['name' => 'Kettle', 'sku' => 'KET', 'unit_price' => 50, 'stock_quantity' => 3],
    ]);

    $found = app(PosProductImportService::class)->existingSkus($business, ['tee', 'KET', 'TEE-RED-S', 'NOPE', '', null]);

    expect(array_keys($found))->toEqualCanonicalizing(['tee', 'ket', 'tee-red-s'])
        ->and($found['tee']['kind'])->toBe('main')
        ->and($found['tee']['variants'])->toBe([['sku' => 'TEE-RED-S', 'options' => ['color' => 'red', 'size' => 's']]])
        ->and($found['ket']['kind'])->toBe('product')
        ->and($found['ket']['has_stock'])->toBeTrue()
        ->and($found['tee-red-s']['kind'])->toBe('variant');
});
